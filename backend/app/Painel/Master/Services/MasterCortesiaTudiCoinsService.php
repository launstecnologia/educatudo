<?php
/**
 * Cortesias de TudiCoins concedidas pelo Master a uma escola.
 *
 * Dois tipos:
 *  - bonus:         TudiCoins extras por carteira alvo, com janela de validade. Vivem em lotes no tenant
 *                   (carteira_cortesia_lotes), são consumidos antes da cota e do saldo comprado e não são
 *                   apagados pela renovação mensal.
 *  - modulo_gratis: itens de IA sem débito durante a janela (tudicoins_cortesias_modulo, lida pelo CreditosService).
 *
 * O registro de auditoria fica no master (escolas_creditos_cortesias); os efeitos ficam no banco da escola.
 */

namespace App\Painel\Master\Services;

use App\Core\CreditosDecimalHelper;
use App\Core\CreditosModuleRegistry;
use App\Core\Database;

final class MasterCortesiaTudiCoinsService
{
    public const TIPOS = ['bonus', 'modulo_gratis'];
    public const ALVOS_BONUS = ['escola', 'aluno', 'professor', 'admin'];
    public const ALVOS_MODULO = ['todos', 'aluno', 'professor', 'admin'];
    public const MAX_DIAS = 366;
    public const VALOR_MAX = 10000000.0;

    public static function masterDisponivel(): bool
    {
        try {
            Database::getInstance()->fetch('SELECT 1 FROM escolas_creditos_cortesias LIMIT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function tenantDisponivel(?\PDO $pdo): bool
    {
        if ($pdo === null) {
            return false;
        }
        try {
            $pdo->query('SELECT 1 FROM carteira_cortesia_lotes LIMIT 1');
            $pdo->query('SELECT 1 FROM tudicoins_cortesias_modulo LIMIT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Cortesias da escola (mais novas primeiro) com situação calculada e, nos bônus, o uso real no banco da escola.
     *
     * @return list<array<string,mixed>>
     */
    public static function listar(int $escolaId, ?\PDO $tenant, int $limite = 100): array
    {
        $limite = max(1, min(300, $limite));
        $rows = Database::getInstance()->fetchAll(
            'SELECT * FROM escolas_creditos_cortesias WHERE escola_id = ? ORDER BY id DESC LIMIT ' . $limite,
            [$escolaId]
        );
        if ($rows === []) {
            return [];
        }

        $stats = [];
        $idsBonus = [];
        foreach ($rows as $r) {
            if (($r['tipo'] ?? '') === 'bonus') {
                $idsBonus[] = (int) $r['id'];
            }
        }
        if ($tenant !== null && $idsBonus !== []) {
            try {
                $in = implode(',', array_fill(0, count($idsBonus), '?'));
                $st = $tenant->prepare(
                    "SELECT cortesia_id,
                            COUNT(*) AS carteiras,
                            SUM(valor_inicial) AS concedido,
                            SUM(valor_inicial - valor_restante) AS consumido,
                            SUM(CASE WHEN cancelado = 0 AND expira_em <= NOW() THEN valor_restante ELSE 0 END) AS expirado,
                            SUM(CASE WHEN cancelado = 1 THEN valor_restante ELSE 0 END) AS cancelado_valor,
                            SUM(CASE WHEN cancelado = 0 AND inicio_em > NOW() THEN valor_restante ELSE 0 END) AS aguardando,
                            SUM(CASE WHEN cancelado = 0 AND inicio_em <= NOW() AND expira_em > NOW() THEN valor_restante ELSE 0 END) AS disponivel
                     FROM carteira_cortesia_lotes
                     WHERE cortesia_id IN ($in)
                     GROUP BY cortesia_id"
                );
                $st->execute($idsBonus);
                foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $s) {
                    $stats[(int) $s['cortesia_id']] = $s;
                }
            } catch (\Throwable $e) {
                $stats = [];
            }
        }

        $agora = time();
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $ini = strtotime((string) $r['inicio_em']) ?: 0;
            $fim = strtotime((string) $r['fim_em']) ?: 0;
            if (($r['status'] ?? '') === 'cancelada') {
                $situacao = 'cancelada';
            } elseif ($agora < $ini) {
                $situacao = 'agendada';
            } elseif ($agora >= $fim) {
                $situacao = 'encerrada';
            } else {
                $situacao = 'ativa';
            }
            $r['situacao'] = $situacao;
            $r['modulos'] = self::parseModulos($r['modulo_keys'] ?? null);
            $r['uso'] = $stats[$id] ?? null;
            $out[] = $r;
        }
        return $out;
    }

    /**
     * Cria a cortesia: grava a auditoria no master e aplica no banco da escola (tudo ou nada).
     *
     * @param array<string,mixed> $dados tipo, alvo, valor, modulos[], inicio_em, fim_em, motivo
     * @throws \InvalidArgumentException dados inválidos
     */
    public static function criar(int $escolaId, \PDO $tenant, array $dados, string $por, bool $modoPool): int
    {
        $tipo = (string) ($dados['tipo'] ?? '');
        if (!in_array($tipo, self::TIPOS, true)) {
            throw new \InvalidArgumentException('Escolha o tipo da cortesia.');
        }
        $alvo = (string) ($dados['alvo'] ?? '');
        $permitidos = $tipo === 'bonus' ? self::ALVOS_BONUS : self::ALVOS_MODULO;
        if (!in_array($alvo, $permitidos, true)) {
            throw new \InvalidArgumentException('Escolha em quem a cortesia vale.');
        }

        [$inicio, $fim] = self::lerJanela((string) ($dados['inicio_em'] ?? ''), (string) ($dados['fim_em'] ?? ''));

        $motivo = trim((string) ($dados['motivo'] ?? ''));
        if (mb_strlen($motivo) > 255) {
            throw new \InvalidArgumentException('O motivo aceita até 255 caracteres.');
        }

        $valor = null;
        $modulos = [];
        if ($tipo === 'bonus') {
            $valor = round(CreditosDecimalHelper::parsePost($dados['valor'] ?? 0), CreditosDecimalHelper::SCALE);
            if ($valor <= 0 || $valor > self::VALOR_MAX) {
                throw new \InvalidArgumentException('Informe um valor de TudiCoins maior que zero.');
            }
            if ($modoPool && $alvo !== 'escola') {
                throw new \InvalidArgumentException(
                    'Esta escola paga o consumo de todos (carteira da escola). Dê a cortesia para "Escola", '
                    . 'senão o bônus dos usuários nunca seria usado.'
                );
            }
        } else {
            $brutas = $dados['modulos'] ?? [];
            $brutas = is_array($brutas) ? $brutas : [];
            $validas = CreditosModuleRegistry::getModuleKeys();
            foreach ($brutas as $k) {
                $k = trim((string) $k);
                if ($k !== '' && in_array($k, $validas, true)) {
                    $modulos[$k] = $k;
                }
            }
            $modulos = array_values($modulos);
        }

        $db = Database::getInstance();
        $cortesiaId = (int) $db->insert(
            'INSERT INTO escolas_creditos_cortesias
                (escola_id, tipo, alvo, valor, modulo_keys, inicio_em, fim_em, motivo, criado_por)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $escolaId,
                $tipo,
                $alvo,
                $valor,
                $modulos !== [] ? implode(',', $modulos) : null,
                $inicio,
                $fim,
                $motivo !== '' ? $motivo : null,
                $por,
            ]
        );

        $afetados = 0;
        $totalConcedido = 0.0;
        try {
            $tenant->beginTransaction();
            if ($tipo === 'bonus') {
                $ids = self::idsAlvo($tenant, $alvo);
                if ($ids === []) {
                    throw new \InvalidArgumentException('Nenhum usuário ativo para receber a cortesia.');
                }
                $insLote = $tenant->prepare(
                    'INSERT INTO carteira_cortesia_lotes
                        (cortesia_id, user_type, user_id, valor_inicial, valor_restante, inicio_em, expira_em)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $insMov = $tenant->prepare(
                    "INSERT INTO carteira_movimentacoes
                        (user_type, user_id, tipo, saldo_origem, valor, modulo_key, referencia_id, observacao)
                     VALUES (?, ?, 'cortesia', 'escola', ?, NULL, ?, ?)"
                );
                $obs = sprintf(
                    'Cortesia Master #%d: %s TudiCoins válidos de %s a %s.%s',
                    $cortesiaId,
                    CreditosDecimalHelper::formatNumero($valor, 2),
                    date('d/m/Y H:i', strtotime($inicio)),
                    date('d/m/Y H:i', strtotime($fim)),
                    $motivo !== '' ? ' Motivo: ' . $motivo : ''
                );
                foreach ($ids as $uid) {
                    $insLote->execute([$cortesiaId, $alvo, $uid, $valor, $valor, $inicio, $fim]);
                    $insMov->execute([$alvo, $uid, $valor, 'cortesia:' . $cortesiaId, $obs]);
                    $afetados++;
                }
                $totalConcedido = round($valor * $afetados, CreditosDecimalHelper::SCALE);
            } else {
                $tenant->prepare(
                    'INSERT INTO tudicoins_cortesias_modulo (cortesia_id, alvo, modulo_keys, inicio_em, fim_em)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([$cortesiaId, $alvo, $modulos !== [] ? implode(',', $modulos) : null, $inicio, $fim]);
            }
            $tenant->commit();
        } catch (\Throwable $e) {
            if ($tenant->inTransaction()) {
                $tenant->rollBack();
            }
            $db->query('DELETE FROM escolas_creditos_cortesias WHERE id = ?', [$cortesiaId]);
            throw $e;
        }

        $db->query(
            'UPDATE escolas_creditos_cortesias SET usuarios_afetados = ?, total_concedido = ? WHERE id = ?',
            [$afetados, $totalConcedido, $cortesiaId]
        );
        return $cortesiaId;
    }

    /**
     * Cancela: o bônus ainda não consumido deixa de valer e o módulo volta a cobrar.
     *
     * @throws \InvalidArgumentException cortesia inexistente ou já cancelada
     */
    public static function cancelar(int $escolaId, int $cortesiaId, \PDO $tenant, string $por): void
    {
        $db = Database::getInstance();
        $row = $db->fetch(
            'SELECT id, status FROM escolas_creditos_cortesias WHERE id = ? AND escola_id = ?',
            [$cortesiaId, $escolaId]
        );
        if (!$row) {
            throw new \InvalidArgumentException('Cortesia não encontrada.');
        }
        if (($row['status'] ?? '') === 'cancelada') {
            throw new \InvalidArgumentException('Esta cortesia já foi cancelada.');
        }

        // Primeiro o efeito na escola (tudo ou nada); só depois o master. Repetir o cancelamento é seguro.
        try {
            $tenant->beginTransaction();
            $tenant->prepare('UPDATE carteira_cortesia_lotes SET cancelado = 1 WHERE cortesia_id = ?')->execute([$cortesiaId]);
            $tenant->prepare('UPDATE tudicoins_cortesias_modulo SET cancelada = 1 WHERE cortesia_id = ?')->execute([$cortesiaId]);
            $tenant->commit();
        } catch (\Throwable $e) {
            if ($tenant->inTransaction()) {
                $tenant->rollBack();
            }
            throw $e;
        }
        $db->query(
            "UPDATE escolas_creditos_cortesias SET status = 'cancelada', cancelada_em = NOW(), cancelada_por = ? WHERE id = ?",
            [$por, $cortesiaId]
        );
    }

    /** @return list<string> */
    public static function parseModulos(?string $csv): array
    {
        if ($csv === null || trim($csv) === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $csv))));
    }

    /**
     * @return array{0:string,1:string} [inicio, fim] em Y-m-d H:i:s
     * @throws \InvalidArgumentException
     */
    private static function lerJanela(string $inicioRaw, string $fimRaw): array
    {
        $tz = new \DateTimeZone('America/Sao_Paulo');
        $agora = new \DateTimeImmutable('now', $tz);
        $inicio = $agora;
        if (trim($inicioRaw) !== '') {
            $inicio = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', trim($inicioRaw), $tz) ?: null;
            if ($inicio === null) {
                throw new \InvalidArgumentException('Data de início inválida.');
            }
        }
        $fim = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', trim($fimRaw), $tz) ?: null;
        if ($fim === null) {
            throw new \InvalidArgumentException('Informe até quando a cortesia vale.');
        }
        if ($fim <= $agora) {
            throw new \InvalidArgumentException('O fim da cortesia precisa estar no futuro.');
        }
        if ($fim <= $inicio) {
            throw new \InvalidArgumentException('O fim precisa ser depois do início.');
        }
        $limite = $agora->modify('+' . self::MAX_DIAS . ' days');
        if ($fim > $limite || $inicio > $limite) {
            throw new \InvalidArgumentException('A cortesia pode durar no máximo ' . self::MAX_DIAS . ' dias a partir de hoje.');
        }
        return [$inicio->format('Y-m-d H:i:s'), $fim->format('Y-m-d H:i:s')];
    }

    /** @return list<int> */
    private static function idsAlvo(\PDO $tenant, string $alvo): array
    {
        switch ($alvo) {
            case 'escola':
                return [CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID];
            case 'aluno':
                $sql = 'SELECT id FROM alunos WHERE ativo = 1';
                break;
            case 'professor':
                $sql = 'SELECT id FROM professores WHERE ativo = 1';
                break;
            case 'admin':
                $sql = "SELECT id FROM usuarios WHERE ativo = 1 AND tipo IN ('admin','admin_escola')";
                break;
            default:
                return [];
        }
        return array_map('intval', $tenant->query($sql)->fetchAll(\PDO::FETCH_COLUMN));
    }
}
