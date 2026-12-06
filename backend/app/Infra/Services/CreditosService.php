<?php
/**
 * EducaTudo - Serviço de créditos e carteira (tenant).
 * Usa config_layout (LayoutHelper) para creditos_habilitado, credito_modulo_*, credito_custo_*.
 */

namespace App\Infra\Services;


if (!class_exists('App\\Services\\CreditosService', false)) {
class CreditosService
{
    private $db;

    public function __construct()
    {
        $this->db = \App\Core\Database::getInstance();
    }

    public function isCreditosHabilitado(): bool
    {
        $v = \App\Core\LayoutHelper::get('creditos_habilitado', '0');
        return $v === '1' || $v === 1 || $v === true;
    }

    /** Consumo do aluno/professor/admin debita a carteira institucional da escola. */
    public function isModoPoolEscola(): bool
    {
        $v = \App\Core\LayoutHelper::get('creditos_modo_pool_escola', '0');
        return $v === '1' || $v === 1 || $v === true;
    }

    public function moduloCobraCredito(string $moduloKey): bool
    {
        if (!\App\Core\CreditosModuleRegistry::isValid($moduloKey)) {
            return false;
        }
        $v = \App\Core\LayoutHelper::get('credito_modulo_' . $moduloKey, '0');
        return $v === '1' || $v === 1 || $v === true;
    }

    /** Cobra TudiCoins neste item agora: o módulo cobra e não há cortesia (módulo grátis) aberta para este perfil. */
    private function moduloDebita(string $moduloKey, string $userType): bool
    {
        return $this->moduloCobraCredito($moduloKey) && !$this->cortesiaModuloAtiva($moduloKey, $userType);
    }

    /**
     * Cortesia de módulo grátis aberta (tabela tenant `tudicoins_cortesias_modulo`, janela inicio_em/fim_em).
     * Sem a tabela (migration pendente) devolve false e o item segue cobrando normalmente.
     */
    public function cortesiaModuloAtiva(string $moduloKey, string $userType): bool
    {
        $perfil = $userType === 'admin_escola' ? 'admin' : $userType;
        foreach ($this->janelasModuloGratis() as $janela) {
            if ($janela['alvo'] !== 'todos' && $janela['alvo'] !== $perfil) {
                continue;
            }
            if ($janela['modulos'] === [] || in_array($moduloKey, $janela['modulos'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Janelas de módulo grátis abertas agora, com cache curto por escola (a cada 30 s relê o banco).
     *
     * @return list<array{alvo:string,modulos:list<string>}>
     */
    private function janelasModuloGratis(): array
    {
        static $cache = [];
        try {
            $schemaRow = $this->db->fetch('SELECT DATABASE() AS db_name');
            $chave = trim((string) ($schemaRow['db_name'] ?? ''));
        } catch (\Throwable $e) {
            $chave = '';
        }
        $chave .= '|' . intdiv(time(), 30);
        if (isset($cache[$chave])) {
            return $cache[$chave];
        }
        $cache = [];
        $janelas = [];
        try {
            $rows = $this->db->fetchAll(
                "SELECT alvo, modulo_keys
                 FROM tudicoins_cortesias_modulo
                 WHERE cancelada = 0 AND inicio_em <= NOW() AND fim_em > NOW()"
            );
            foreach ($rows as $r) {
                $modulos = array_values(array_filter(array_map('trim', explode(',', (string) ($r['modulo_keys'] ?? '')))));
                $janelas[] = ['alvo' => (string) ($r['alvo'] ?? 'todos'), 'modulos' => $modulos];
            }
        } catch (\Throwable $e) {
            $janelas = [];
        }
        $cache[$chave] = $janelas;
        return $janelas;
    }

    /**
     * Lotes de bônus (cortesia) dentro da janela de validade, do que vence primeiro ao que vence depois.
     * Sem a tabela (migration pendente) devolve lista vazia.
     *
     * @return list<array{id:int,valor_restante:float}>
     */
    private function lotesCortesiaAtivos(string $userType, int $userId, bool $paraUpdate = false): array
    {
        try {
            $rows = $this->db->fetchAll(
                "SELECT id, valor_restante
                 FROM carteira_cortesia_lotes
                 WHERE user_type = :ut AND user_id = :uid
                   AND cancelado = 0 AND valor_restante > 0
                   AND inicio_em <= NOW() AND expira_em > NOW()
                 ORDER BY expira_em ASC, id ASC" . ($paraUpdate ? ' FOR UPDATE' : ''),
                ['ut' => $userType, 'uid' => $userId]
            );
        } catch (\Throwable $e) {
            // Só tabela ausente (migration pendente) vira "sem lotes"; trava/deadlock precisa subir
            // para a transação do débito não seguir sem a linha bloqueada.
            if ($paraUpdate && stripos($e->getMessage(), '42S02') === false && stripos($e->getMessage(), "doesn't exist") === false) {
                throw $e;
            }
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) $r['id'],
                'valor_restante' => \App\Core\CreditosDecimalHelper::fromScalar($r['valor_restante'] ?? 0, 0.0),
            ];
        }
        return $out;
    }

    /** @param list<array{id:int,valor_restante:float}> $lotes */
    private function somaLotesCortesia(array $lotes): float
    {
        $soma = 0.0;
        foreach ($lotes as $l) {
            $soma += $l['valor_restante'];
        }
        return round($soma, \App\Core\CreditosDecimalHelper::SCALE);
    }

    /** @param list<array{id:int,valor_restante:float}> $lotes */
    private function debitarLotesCortesia(array $lotes, float $valor): void
    {
        $falta = round($valor, \App\Core\CreditosDecimalHelper::SCALE);
        foreach ($lotes as $lote) {
            if ($falta <= 0.00009) {
                break;
            }
            $tira = round(min($lote['valor_restante'], $falta), \App\Core\CreditosDecimalHelper::SCALE);
            if ($tira <= 0) {
                continue;
            }
            $this->db->query(
                "UPDATE carteira_cortesia_lotes SET valor_restante = GREATEST(0, valor_restante - :tira) WHERE id = :id",
                ['tira' => $tira, 'id' => $lote['id']]
            );
            $falta = round($falta - $tira, \App\Core\CreditosDecimalHelper::SCALE);
        }
    }

    /**
     * Resolve quem paga o débito desta ação.
     * @return array{0:string,1:int} [userType, userId]
     */
    private function resolverPagador(string $userType, int $userId, string $moduloKey): array
    {
        if (\App\Core\CreditosModuleRegistry::getPagador($moduloKey) === 'escola') {
            return ['escola', \App\Core\CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID];
        }
        if ($this->isModoPoolEscola() && in_array($userType, ['aluno', 'professor', 'admin'], true)) {
            return ['escola', \App\Core\CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID];
        }
        return [$userType, $userId];
    }

    /**
     * Mapeia o tipo de sessão/cadastro para o user_type da carteira TudiCoins.
     */
    public static function tipoCarteiraDoUsuario(string $tipoUsuario): string
    {
        $t = strtolower(trim($tipoUsuario));
        if ($t === 'aluno') {
            return 'aluno';
        }
        if ($t === 'professor') {
            return 'professor';
        }
        if ($t === 'admin' || $t === 'admin_escola') {
            return 'admin';
        }
        if ($t === 'escola') {
            return 'escola';
        }
        throw new \InvalidArgumentException('Tipo de usuário sem carteira TudiCoins.');
    }

    public function getCustoModulo(string $moduloKey): float
    {
        $c = \App\Core\LayoutHelper::get('credito_custo_' . $moduloKey, '');
        if ($c !== '' && is_numeric($c)) {
            $n = (float) $c;
            return $n >= 0 ? round($n, \App\Core\CreditosDecimalHelper::SCALE) : 1.0;
        }
        return 1.0;
    }

    public function getSaldo(string $userType, int $userId): float
    {
        $wallet = $this->getWalletSaldos($userType, $userId);
        return $wallet['saldo_total'];
    }

    /**
     * `saldo_total` soma cota da escola, saldo comprado e bônus de cortesia dentro da validade.
     *
     * @return array{saldo_total:float,saldo_escola:float,saldo_comprado:float,saldo_cortesia:float}
     */
    public function getWalletSaldos(string $userType, int $userId): array
    {
        $this->assertUserType($userType, true);
        $this->ensureWalletSchema();

        $saldoCortesia = $this->somaLotesCortesia($this->lotesCortesiaAtivos($userType, $userId));

        $row = $this->db->fetch(
            "SELECT saldo, saldo_escola, saldo_comprado
             FROM carteira_usuarios
             WHERE user_type = :ut AND user_id = :uid",
            ['ut' => $userType, 'uid' => $userId]
        );

        if ($row === null) {
            $this->db->insert(
                "INSERT INTO carteira_usuarios (user_type, user_id, saldo, saldo_escola, saldo_comprado)
                 VALUES (:ut, :uid, 0, 0, 0)",
                ['ut' => $userType, 'uid' => $userId]
            );
            return [
                'saldo_total' => $saldoCortesia,
                'saldo_escola' => 0.0,
                'saldo_comprado' => 0.0,
                'saldo_cortesia' => $saldoCortesia,
            ];
        }

        $saldoEscola = \App\Core\CreditosDecimalHelper::fromScalar($row['saldo_escola'] ?? 0, 0.0);
        $saldoComprado = \App\Core\CreditosDecimalHelper::fromScalar($row['saldo_comprado'] ?? 0, 0.0);
        $saldoBase = round($saldoEscola + $saldoComprado, \App\Core\CreditosDecimalHelper::SCALE);
        $saldoAtual = \App\Core\CreditosDecimalHelper::fromScalar($row['saldo'] ?? 0, 0.0);

        // A coluna `saldo` guarda só cota + comprado; o bônus de cortesia vive nos lotes.
        if (abs($saldoAtual - $saldoBase) > 0.00009) {
            $this->syncWalletSaldos($userType, $userId, $saldoEscola, $saldoComprado);
        }

        return [
            'saldo_total' => round($saldoBase + $saldoCortesia, \App\Core\CreditosDecimalHelper::SCALE),
            'saldo_escola' => $saldoEscola,
            'saldo_comprado' => $saldoComprado,
            'saldo_cortesia' => $saldoCortesia,
        ];
    }

    public function podeConsumir(string $userType, int $userId, string $moduloKey): bool
    {
        if (!\App\Core\CreditosModuleRegistry::isValid($moduloKey)) {
            return true;
        }
        // TudiCoins off: ações de IA não rodam.
        if (!$this->isCreditosHabilitado()) {
            return false;
        }
        if (!$this->moduloDebita($moduloKey, $userType)) {
            return true; // sistema on, mas este item não cobra (ou está em cortesia) → libera sem debitar
        }
        $custo = $this->getCustoModulo($moduloKey);
        if ($custo <= 0) {
            return true;
        }
        [$payType, $payId] = $this->resolverPagador($userType, $userId, $moduloKey);
        return round($this->getSaldo($payType, $payId), \App\Core\CreditosDecimalHelper::SCALE) + 1e-9 >= round($custo, \App\Core\CreditosDecimalHelper::SCALE);
    }

    public function consumir(string $userType, int $userId, string $moduloKey, $referenciaId = null): void
    {
        if (!\App\Core\CreditosModuleRegistry::isValid($moduloKey)) {
            return;
        }
        if (!$this->isCreditosHabilitado()) {
            throw new \Exception('TudiCoins desabilitado para esta escola. Ações com IA não estão disponíveis.');
        }
        if (!$this->moduloDebita($moduloKey, $userType)) {
            return;
        }
        $custo = $this->getCustoModulo($moduloKey);
        if ($custo <= 0) {
            return;
        }
        $this->consumirValor($userType, $userId, $moduloKey, $custo, $referenciaId);
    }

    /**
     * Debita um valor fracionado de TudiCoins (ex.: 0,46 por uso parcial de tokens).
     */
    public function consumirValor(
        string $userType,
        int $userId,
        string $moduloKey,
        float $valor,
        $referenciaId = null
    ): void {
        $this->assertUserType($userType, true);
        if (!\App\Core\CreditosModuleRegistry::isValid($moduloKey)) {
            return;
        }
        if (!$this->isCreditosHabilitado()) {
            throw new \Exception('TudiCoins desabilitado para esta escola. Ações com IA não estão disponíveis.');
        }
        if (!$this->moduloDebita($moduloKey, $userType)) {
            return;
        }
        $custo = round(max(0.0, $valor), \App\Core\CreditosDecimalHelper::SCALE);
        if ($custo <= 0) {
            return;
        }

        [$payType, $payId] = $this->resolverPagador($userType, $userId, $moduloKey);
        $this->ensureWalletSchema();

        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }
        try {
            $row = $this->db->fetch(
                "SELECT saldo, saldo_escola, saldo_comprado
                 FROM carteira_usuarios
                 WHERE user_type = :ut AND user_id = :uid
                 FOR UPDATE",
                ['ut' => $payType, 'uid' => $payId]
            );
            if ($row === null) {
                $this->db->insert(
                    "INSERT INTO carteira_usuarios (user_type, user_id, saldo, saldo_escola, saldo_comprado)
                     VALUES (:ut, :uid, 0, 0, 0)",
                    ['ut' => $payType, 'uid' => $payId]
                );
                $row = [
                    'saldo' => 0,
                    'saldo_escola' => 0,
                    'saldo_comprado' => 0,
                ];
            }

            $saldoEscola = \App\Core\CreditosDecimalHelper::fromScalar($row['saldo_escola'] ?? 0, 0.0);
            $saldoComprado = \App\Core\CreditosDecimalHelper::fromScalar($row['saldo_comprado'] ?? 0, 0.0);
            $lotesCortesia = $this->lotesCortesiaAtivos($payType, $payId, true);
            $saldoCortesia = $this->somaLotesCortesia($lotesCortesia);
            $saldoTotal = round($saldoEscola + $saldoComprado + $saldoCortesia, \App\Core\CreditosDecimalHelper::SCALE);
            if (round($saldoTotal, \App\Core\CreditosDecimalHelper::SCALE) + 1e-9 < round($custo, \App\Core\CreditosDecimalHelper::SCALE)) {
                throw new \Exception('TudiCoins insuficientes. Compre mais ou aguarde a recarga mensal.');
            }

            // Ordem de débito: bônus de cortesia (vence primeiro) → cota da escola → saldo comprado.
            $consumirCortesia = min($saldoCortesia, $custo);
            $restante = round($custo - $consumirCortesia, \App\Core\CreditosDecimalHelper::SCALE);
            $consumirEscola = min($saldoEscola, $restante);
            $restante = round($restante - $consumirEscola, \App\Core\CreditosDecimalHelper::SCALE);
            $consumirComprado = $restante > 0 ? min($saldoComprado, $restante) : 0.0;

            if ($consumirCortesia > 0.00009) {
                $this->debitarLotesCortesia($lotesCortesia, $consumirCortesia);
            }
            $novoSaldoEscola = round($saldoEscola - $consumirEscola, \App\Core\CreditosDecimalHelper::SCALE);
            $novoSaldoComprado = round($saldoComprado - $consumirComprado, \App\Core\CreditosDecimalHelper::SCALE);
            $this->syncWalletSaldos($payType, $payId, $novoSaldoEscola, $novoSaldoComprado);

            // Cortesia é dinheiro da escola: no extrato conta como origem "escola".
            $parteEscola = round($consumirEscola + $consumirCortesia, \App\Core\CreditosDecimalHelper::SCALE);
            $origem = 'misto';
            if ($consumirComprado <= 0.00009) {
                $origem = 'escola';
            } elseif ($parteEscola <= 0.00009) {
                $origem = 'comprado';
            }

            $observacao = $consumirCortesia > 0.00009
                ? 'Inclui ' . \App\Core\CreditosDecimalHelper::formatDisplay($consumirCortesia) . ' TudiCoins de cortesia.'
                : null;

            $ref = $referenciaId !== null ? (string) $referenciaId : null;
            $paramsMov = [
                'ut' => $payType,
                'uid' => $payId,
                'origem' => $origem,
                'valor' => -$custo,
                'mk' => $moduloKey,
                'ref' => $ref,
            ];
            if ($observacao !== null) {
                // Só quando houve cortesia (tabela de lotes existe, logo a migration 054 também).
                $paramsMov['obs'] = $observacao;
                $this->db->insert(
                    "INSERT INTO carteira_movimentacoes (user_type, user_id, tipo, saldo_origem, valor, modulo_key, referencia_id, observacao)
                     VALUES (:ut, :uid, 'consumo', :origem, :valor, :mk, :ref, :obs)",
                    $paramsMov
                );
            } else {
                $this->db->insert(
                    "INSERT INTO carteira_movimentacoes (user_type, user_id, tipo, saldo_origem, valor, modulo_key, referencia_id)
                     VALUES (:ut, :uid, 'consumo', :origem, :valor, :mk, :ref)",
                    $paramsMov
                );
            }

            if ($ownTx) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx && $this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function podeConsumirValor(string $userType, int $userId, string $moduloKey, float $valor): bool
    {
        if (!\App\Core\CreditosModuleRegistry::isValid($moduloKey)) {
            return true;
        }
        if (!$this->isCreditosHabilitado()) {
            return false;
        }
        if (!$this->moduloDebita($moduloKey, $userType)) {
            return true;
        }
        $custo = round(max(0.0, $valor), \App\Core\CreditosDecimalHelper::SCALE);
        if ($custo <= 0) {
            return true;
        }
        [$payType, $payId] = $this->resolverPagador($userType, $userId, $moduloKey);
        return round($this->getSaldo($payType, $payId), \App\Core\CreditosDecimalHelper::SCALE) + 1e-9
            >= round($custo, \App\Core\CreditosDecimalHelper::SCALE);
    }

    /** Atalho: debita sempre a carteira institucional da escola. */
    public function consumirEscola(string $moduloKey, $referenciaId = null): void
    {
        $this->consumir('escola', \App\Core\CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID, $moduloKey, $referenciaId);
    }

    public function consumirEscolaValor(string $moduloKey, float $valor, $referenciaId = null): void
    {
        $this->consumirValor(
            'escola',
            \App\Core\CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID,
            $moduloKey,
            $valor,
            $referenciaId
        );
    }

    /**
     * Converte uso LLM (tokens/custo USD) em TudiCoins fracionados.
     * Preferência: custo USD real; senão estima pelo modelo; senão fração por tokens do período.
     *
     * @param array{prompt_tokens?:int,completion_tokens?:int,total_tokens?:int,modelo?:string,cost_usd?:float}|null $uso
     */
    public function creditosPorUsoLlm(?array $uso): float
    {
        $uso = is_array($uso) ? $uso : [];
        $prompt = max(0, (int) ($uso['prompt_tokens'] ?? 0));
        $completion = max(0, (int) ($uso['completion_tokens'] ?? 0));
        $total = max(0, (int) ($uso['total_tokens'] ?? ($prompt + $completion)));
        $modelo = trim((string) ($uso['modelo'] ?? 'gpt-4o-mini'));
        $custoUsd = isset($uso['cost_usd']) && is_numeric($uso['cost_usd'])
            ? max(0.0, (float) $uso['cost_usd'])
            : null;

        $cotacao = \App\Services\MasterLlmCustosService::cotacaoUsdBrl(null);
        $alvoBrl = \App\Services\MasterLlmCustosService::custoAlvoBrlPorCredito();

        if ($custoUsd === null || $custoUsd <= 0) {
            if ($prompt > 0 || $completion > 0) {
                $custoUsd = \App\Services\MasterLlmCustosService::estimarCustoUsd($modelo, $prompt, $completion);
            } else {
                $custoUsd = 0.0;
            }
        }

        $custoBrl = round($custoUsd * $cotacao, 6);
        $porCusto = \App\Core\CreditosDecimalHelper::creditosPorCustoLlmBrl($custoBrl, $alvoBrl);
        if ($porCusto > 0) {
            return $porCusto;
        }

        // Sem custo conhecido: se houver tokens_alvo no mix recente, usa fração por tokens.
        // Sem isso, não debita por uso (caller pode cair no custo fixo do catálogo).
        return 0.0;
    }

    public function adicionarCreditosEscola(float $valor, string $tipo, $referenciaId = null): void
    {
        $this->adicionarCreditos('escola', \App\Core\CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID, $valor, $tipo, null, $referenciaId);
    }

    public function consumirPrimeiroModuloDisponivel(string $userType, int $userId, array $moduloKeys, $referenciaId): ?string
    {
        $this->assertUserType($userType, true);
        if (!$this->isCreditosHabilitado()) {
            throw new \Exception('TudiCoins desabilitado para esta escola. Ações com IA não estão disponíveis.');
        }
        foreach ($moduloKeys as $mk) {
            if (!\App\Core\CreditosModuleRegistry::isValid($mk)) {
                continue;
            }
            if (!$this->moduloDebita($mk, $userType)) {
                continue;
            }
            $custo = $this->getCustoModulo($mk);
            if ($custo <= 0) {
                continue;
            }
            $this->consumir($userType, $userId, $mk, $referenciaId);
            return $mk;
        }
        return null;
    }

    public function estornar(int $movimentacaoId): void
    {
        $mov = $this->db->fetch(
            "SELECT id, user_type, user_id, valor, modulo_key, referencia_id, saldo_origem
             FROM carteira_movimentacoes
             WHERE id = :id AND tipo = 'consumo' AND valor < 0",
            ['id' => $movimentacaoId]
        );
        if (!$mov) {
            throw new \Exception('Movimentação de consumo não encontrada para estorno.');
        }

        $valorEstorno = round(abs((float) $mov['valor']), \App\Core\CreditosDecimalHelper::SCALE);
        $wallet = $this->getWalletSaldos($mov['user_type'], (int) $mov['user_id']);
        $saldoEscola = $wallet['saldo_escola'];
        $saldoComprado = $wallet['saldo_comprado'];
        $origem = (string) ($mov['saldo_origem'] ?? 'misto');

        if ($origem === 'comprado') {
            $saldoComprado = round($saldoComprado + $valorEstorno, \App\Core\CreditosDecimalHelper::SCALE);
        } else {
            $saldoEscola = round($saldoEscola + $valorEstorno, \App\Core\CreditosDecimalHelper::SCALE);
        }

        $this->syncWalletSaldos($mov['user_type'], (int) $mov['user_id'], $saldoEscola, $saldoComprado);
        $this->db->insert(
            "INSERT INTO carteira_movimentacoes (user_type, user_id, tipo, saldo_origem, valor, modulo_key, referencia_id)
             VALUES (:ut, :uid, 'estorno', :origem, :valor, :mk, :ref)",
            [
                'ut' => $mov['user_type'],
                'uid' => $mov['user_id'],
                'origem' => $origem,
                'valor' => $valorEstorno,
                'mk' => $mov['modulo_key'],
                'ref' => $mov['referencia_id'],
            ]
        );
    }

    public function estornarPorReferencia(string $moduloKey, $referenciaId): void
    {
        $ref = (string) $referenciaId;
        $mov = $this->db->fetch(
            "SELECT id FROM carteira_movimentacoes
             WHERE tipo = 'consumo' AND modulo_key = :mk AND referencia_id = :ref
             ORDER BY id DESC LIMIT 1",
            ['mk' => $moduloKey, 'ref' => $ref]
        );
        if ($mov) {
            $this->estornar((int) $mov['id']);
        }
    }

    public function adicionarCreditos(
        string $userType,
        int $userId,
        float $valor,
        string $tipo,
        ?string $moduloKey = null,
        $referenciaId = null
    ): void {
        $this->assertUserType($userType, true);
        $tiposValidos = ['recarga_mensal', 'cortesia', 'compra', 'recarga_plano', 'recarga_inicial'];
        if (!in_array($tipo, $tiposValidos, true)) {
            throw new \InvalidArgumentException('Tipo de movimentação inválido para adicionar créditos.');
        }
        $valor = round($valor, \App\Core\CreditosDecimalHelper::SCALE);
        if ($valor <= 0) {
            return;
        }

        $this->ensureWalletSchema();
        $origem = in_array($tipo, ['compra', 'recarga_plano'], true) ? 'comprado' : 'escola';
        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }
        try {
            $row = $this->db->fetch(
                "SELECT saldo_escola, saldo_comprado
                 FROM carteira_usuarios
                 WHERE user_type = :ut AND user_id = :uid
                 FOR UPDATE",
                ['ut' => $userType, 'uid' => $userId]
            );
            if ($row === null) {
                $this->db->insert(
                    "INSERT INTO carteira_usuarios (user_type, user_id, saldo, saldo_escola, saldo_comprado)
                     VALUES (:ut, :uid, 0, 0, 0)",
                    ['ut' => $userType, 'uid' => $userId]
                );
                $saldoEscola = 0.0;
                $saldoComprado = 0.0;
            } else {
                $saldoEscola = \App\Core\CreditosDecimalHelper::fromScalar($row['saldo_escola'] ?? 0, 0.0);
                $saldoComprado = \App\Core\CreditosDecimalHelper::fromScalar($row['saldo_comprado'] ?? 0, 0.0);
            }

            if ($origem === 'comprado') {
                $saldoComprado = round($saldoComprado + $valor, \App\Core\CreditosDecimalHelper::SCALE);
            } else {
                $saldoEscola = round($saldoEscola + $valor, \App\Core\CreditosDecimalHelper::SCALE);
            }

            $this->syncWalletSaldos($userType, $userId, $saldoEscola, $saldoComprado);

            $ref = $referenciaId !== null ? (string) $referenciaId : null;
            $this->db->insert(
                "INSERT INTO carteira_movimentacoes (user_type, user_id, tipo, saldo_origem, valor, modulo_key, referencia_id)
                 VALUES (:ut, :uid, :tipo, :origem, :valor, :mk, :ref)",
                [
                    'ut' => $userType,
                    'uid' => $userId,
                    'tipo' => $tipo,
                    'origem' => $origem,
                    'valor' => $valor,
                    'mk' => $moduloKey,
                    'ref' => $ref,
                ]
            );

            if ($ownTx) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx && $this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function aplicarRecargaInicialSeAplicavel(string $userType, int $userId): void
    {
        $this->assertUserType($userType);
        if (!$this->isCreditosHabilitado()) {
            return;
        }
        $keyPorTipo = [
            'aluno' => 'creditos_mensal_aluno',
            'professor' => 'creditos_mensal_professor',
            'admin' => 'creditos_mensal_admin',
        ];
        $key = $keyPorTipo[$userType] ?? '';
        if ($key === '') {
            return;
        }
        $raw = \App\Core\LayoutHelper::get($key, 0);
        $valor = is_numeric($raw) ? round((float) $raw, \App\Core\CreditosDecimalHelper::SCALE) : 0.0;
        if ($valor <= 0) {
            return;
        }
        $wallet = $this->getWalletSaldos($userType, $userId);
        // Bônus de cortesia não conta: a recarga inicial segue a regra de cota + comprado.
        if (round($wallet['saldo_escola'] + $wallet['saldo_comprado'], \App\Core\CreditosDecimalHelper::SCALE) > 0) {
            return;
        }
        $jaRecebeu = $this->db->fetch(
            "SELECT id FROM carteira_movimentacoes
             WHERE user_type = :ut AND user_id = :uid AND tipo = 'recarga_inicial'
             LIMIT 1",
            ['ut' => $userType, 'uid' => $userId]
        );
        if ($jaRecebeu !== null) {
            return;
        }
        $this->adicionarCreditos($userType, $userId, $valor, 'recarga_inicial', null, null);
    }

    public function getMovimentacoes(string $userType, int $userId, int $limit = 50, int $offset = 0): array
    {
        return $this->getMovimentacoesFiltradas($userType, $userId, $limit, $offset, null, null, null, null);
    }

    public function getMovimentacoesFiltradas(
        string $userType,
        int $userId,
        int $limit = 50,
        int $offset = 0,
        ?string $tipo = null,
        ?string $moduloKey = null,
        ?string $dataIni = null,
        ?string $dataFim = null
    ): array {
        $this->assertUserType($userType, true);
        $this->ensureWalletSchema();
        $sql = "SELECT id, tipo, saldo_origem, valor, modulo_key, referencia_id, observacao, created_at
                FROM carteira_movimentacoes
                WHERE user_type = :ut AND user_id = :uid";
        $params = ['ut' => $userType, 'uid' => $userId];
        if ($tipo !== null && $tipo !== '') {
            $sql .= " AND tipo = :tipo";
            $params['tipo'] = $tipo;
        }
        if ($moduloKey !== null && $moduloKey !== '') {
            $sql .= " AND modulo_key = :mk";
            $params['mk'] = $moduloKey;
        }
        if ($dataIni !== null && $dataIni !== '') {
            $sql .= " AND DATE(created_at) >= :dini";
            $params['dini'] = $dataIni;
        }
        if ($dataFim !== null && $dataFim !== '') {
            $sql .= " AND DATE(created_at) <= :dfim";
            $params['dfim'] = $dataFim;
        }
        $sql .= " ORDER BY created_at DESC LIMIT " . (int) $limit . " OFFSET " . (int) $offset;
        return $this->db->fetchAll($sql, $params);
    }

    public function countMovimentacoesFiltradas(
        string $userType,
        int $userId,
        ?string $tipo = null,
        ?string $moduloKey = null,
        ?string $dataIni = null,
        ?string $dataFim = null
    ): int {
        $this->assertUserType($userType, true);
        $this->ensureWalletSchema();
        $sql = "SELECT COUNT(*) AS total
                FROM carteira_movimentacoes
                WHERE user_type = :ut AND user_id = :uid";
        $params = ['ut' => $userType, 'uid' => $userId];
        if ($tipo !== null && $tipo !== '') {
            $sql .= " AND tipo = :tipo";
            $params['tipo'] = $tipo;
        }
        if ($moduloKey !== null && $moduloKey !== '') {
            $sql .= " AND modulo_key = :mk";
            $params['mk'] = $moduloKey;
        }
        if ($dataIni !== null && $dataIni !== '') {
            $sql .= " AND DATE(created_at) >= :dini";
            $params['dini'] = $dataIni;
        }
        if ($dataFim !== null && $dataFim !== '') {
            $sql .= " AND DATE(created_at) <= :dfim";
            $params['dfim'] = $dataFim;
        }
        $row = $this->db->fetch($sql, $params);

        return (int) ($row['total'] ?? 0);
    }

    public function listarTabelaPrecosModulos(): array
    {
        $out = [];
        foreach (\App\Core\CreditosModuleRegistry::getModuleKeys() as $key) {
            $out[] = [
                'modulo_key' => $key,
                'label' => \App\Core\CreditosModuleRegistry::getLabel($key),
                'grupo' => \App\Core\CreditosModuleRegistry::getGrupo($key),
                'cobra' => $this->moduloCobraCredito($key),
                'custo' => $this->getCustoModulo($key),
            ];
        }
        return $out;
    }

    private function syncWalletSaldos(string $userType, int $userId, float $saldoEscola, float $saldoComprado): void
    {
        $this->ensureWalletSchema();
        $saldoEscola = round(max(0.0, $saldoEscola), \App\Core\CreditosDecimalHelper::SCALE);
        $saldoComprado = round(max(0.0, $saldoComprado), \App\Core\CreditosDecimalHelper::SCALE);
        $saldoTotal = round($saldoEscola + $saldoComprado, \App\Core\CreditosDecimalHelper::SCALE);
        $this->db->query(
            "INSERT INTO carteira_usuarios (user_type, user_id, saldo, saldo_escola, saldo_comprado)
             VALUES (:ut, :uid, :saldo_total, :saldo_escola, :saldo_comprado)
             ON DUPLICATE KEY UPDATE
                saldo = VALUES(saldo),
                saldo_escola = VALUES(saldo_escola),
                saldo_comprado = VALUES(saldo_comprado),
                updated_at = NOW()",
            [
                'saldo_total' => $saldoTotal,
                'saldo_escola' => $saldoEscola,
                'saldo_comprado' => $saldoComprado,
                'ut' => $userType,
                'uid' => $userId,
            ]
        );
    }

    private function ensureWalletSchema(): void
    {
        static $checkedSchemas = [];
        try {
            $schemaRow = $this->db->fetch('SELECT DATABASE() AS db_name');
            $schemaKey = trim((string) ($schemaRow['db_name'] ?? ''));
        } catch (\Throwable $e) {
            $schemaKey = '';
        }
        if ($schemaKey !== '' && isset($checkedSchemas[$schemaKey])) {
            return;
        }
        if ($schemaKey !== '') {
            $checkedSchemas[$schemaKey] = true;
        }

        try {
            $saldoEscolaCol = $this->db->fetch(
                "SELECT COLUMN_NAME
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'carteira_usuarios'
                   AND COLUMN_NAME = 'saldo_escola'
                 LIMIT 1"
            );
            if (!$saldoEscolaCol) {
                $this->db->query(
                    "ALTER TABLE carteira_usuarios
                     ADD COLUMN saldo_escola DECIMAL(14,4) NOT NULL DEFAULT 0.0000 AFTER saldo"
                );
                $this->db->query("UPDATE carteira_usuarios SET saldo_escola = COALESCE(saldo, 0)");
            }
        } catch (\Throwable $e) {
        }

        try {
            $saldoCompradoCol = $this->db->fetch(
                "SELECT COLUMN_NAME
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'carteira_usuarios'
                   AND COLUMN_NAME = 'saldo_comprado'
                 LIMIT 1"
            );
            if (!$saldoCompradoCol) {
                $this->db->query(
                    "ALTER TABLE carteira_usuarios
                     ADD COLUMN saldo_comprado DECIMAL(14,4) NOT NULL DEFAULT 0.0000 AFTER saldo_escola"
                );
            }
        } catch (\Throwable $e) {
        }

        try {
            $origemCol = $this->db->fetch(
                "SELECT COLUMN_NAME
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'carteira_movimentacoes'
                   AND COLUMN_NAME = 'saldo_origem'
                 LIMIT 1"
            );
            if (!$origemCol) {
                $this->db->query(
                    "ALTER TABLE carteira_movimentacoes
                     ADD COLUMN saldo_origem ENUM('escola','comprado','misto') NULL DEFAULT NULL AFTER tipo"
                );
                $this->db->query(
                    "UPDATE carteira_movimentacoes
                     SET saldo_origem = CASE
                        WHEN tipo IN ('compra', 'recarga_plano') THEN 'comprado'
                        WHEN tipo IN ('recarga_mensal', 'recarga_inicial', 'cortesia') THEN 'escola'
                        WHEN tipo IN ('consumo', 'estorno') THEN 'misto'
                        ELSE NULL
                     END
                     WHERE saldo_origem IS NULL"
                );
            }
        } catch (\Throwable $e) {
        }

        try {
            $enumRow = $this->db->fetch(
                "SELECT COLUMN_TYPE
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'carteira_usuarios'
                   AND COLUMN_NAME = 'user_type'
                 LIMIT 1"
            );
            $colType = strtolower((string) ($enumRow['COLUMN_TYPE'] ?? ''));
            if ($colType !== '' && (strpos($colType, "'escola'") === false || strpos($colType, "'admin'") === false)) {
                $this->db->query(
                    "ALTER TABLE carteira_usuarios
                     MODIFY COLUMN user_type ENUM('aluno','professor','escola','admin') NOT NULL"
                );
                $this->db->query(
                    "ALTER TABLE carteira_movimentacoes
                     MODIFY COLUMN user_type ENUM('aluno','professor','escola','admin') NOT NULL"
                );
            }
            $existe = $this->db->fetch(
                "SELECT id FROM carteira_usuarios WHERE user_type = 'escola' AND user_id = :uid LIMIT 1",
                ['uid' => \App\Core\CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID]
            );
            if (!$existe) {
                $this->db->insert(
                    "INSERT INTO carteira_usuarios (user_type, user_id, saldo, saldo_escola, saldo_comprado)
                     VALUES ('escola', :uid, 0, 0, 0)",
                    ['uid' => \App\Core\CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID]
                );
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * @param bool $allowEscola permite user_type=escola (carteira institucional)
     */
    private function assertUserType(string $userType, bool $allowEscola = false): void
    {
        $ok = in_array($userType, ['aluno', 'professor', 'admin'], true)
            || ($allowEscola && $userType === 'escola');
        if (!$ok) {
            throw new \InvalidArgumentException(
                'userType deve ser aluno, professor, admin' . ($allowEscola ? ' ou escola' : '') . '.'
            );
        }
    }
}
}

if (!class_exists('CreditosService', false) && class_exists(__NAMESPACE__ . '\\CreditosService', false)) {
    class_alias(__NAMESPACE__ . '\\CreditosService', 'CreditosService');
}
