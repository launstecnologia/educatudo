<?php

namespace App\Infra\Services;

/**
 * Agendamento dos crons gerenciados pelo Master (tabela cron_jobs no banco master).
 *
 * Quem executa é o cron/executar_agendados.php. Este serviço só lê/grava o estado.
 * A trava por job é um flock em arquivo: não depende da conexão com o banco.
 */
final class CronJobService
{
    private const EXPRESSAO_MAX = 60;

    /** @var \PDO|null */
    private static $pdo = null;

    /** @var array<int, resource> */
    private static array $travas = [];

    /** @var array<int, string> dono da trava compartilhada, por job */
    private static array $donos = [];

    /** Prazo da trava compartilhada; o executor renova a cada TRAVA_RENOVAR_SEG enquanto o job roda. */
    public const TRAVA_TTL_SEG = 120;
    public const TRAVA_RENOVAR_SEG = 30;

    /** Pasta das travas locais (flock). Só o teste troca, para simular outra máquina. */
    private static ?string $pastaTravas = null;

    /** Trava compartilhada entre as VMs. Padrão: Redis. O teste troca por um falso em memória. */
    private static ?object $travaCompartilhada = null;

    public static function definirPastaDeTravas(?string $pasta): void
    {
        self::$pastaTravas = $pasta;
    }

    /**
     * @param object|null $trava objeto com disponivel(), gravarSeAusente(chave, dono, ttl),
     *                           renovarSeDono(chave, dono, ttl) e apagarSeDono(chave, dono); null volta ao Redis
     */
    public static function definirTravaCompartilhada(?object $trava): void
    {
        self::$travaCompartilhada = $trava;
    }

    private static function travaCompartilhada(): object
    {
        if (self::$travaCompartilhada === null) {
            self::$travaCompartilhada = new class {
                public function disponivel(): bool { return \App\Core\RedisCache::disponivel(); }
                public function gravarSeAusente(string $k, string $d, int $ttl): bool { return \App\Core\RedisCache::gravarSeAusente($k, $d, $ttl); }
                public function renovarSeDono(string $k, string $d, int $ttl): bool { return \App\Core\RedisCache::renovarSeDono($k, $d, $ttl); }
                public function apagarSeDono(string $k, string $d): bool { return \App\Core\RedisCache::apagarSeDono($k, $d); }
            };
        }
        return self::$travaCompartilhada;
    }

    private static function chaveTrava(int $id): string
    {
        return 'cron_trava_job_' . $id;
    }

    public static function pdo(): ?\PDO
    {
        if (self::$pdo instanceof \PDO) {
            return self::$pdo;
        }
        try {
            self::$pdo = \App\Core\Database::createMasterPdo();
        } catch (\Throwable $e) {
            error_log('[CronJobService] falha ao conectar master: ' . $e->getMessage());
            self::$pdo = null;
        }
        return self::$pdo;
    }

    /**
     * Abre uma conexão nova com o master (usado quando o MySQL derrubou a anterior).
     */
    public static function reconectar(): ?\PDO
    {
        self::$pdo = null;
        return self::pdo();
    }

    /**
     * Confirma que a conexão continua viva. Reconecta se o MySQL tiver fechado a sessão.
     */
    public static function manterConexao(): bool
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return false;
        }
        try {
            $pdo->query('SELECT 1');
            return true;
        } catch (\Throwable $e) {
            return self::reconectar() !== null;
        }
    }

    /**
     * Horário atual no fuso do sistema, em formato DATETIME. Não usa NOW() do MySQL,
     * porque o fuso do servidor de banco pode diferir do PHP.
     */
    private static function agora(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone(CronExpressao::FUSO)))->format('Y-m-d H:i:s');
    }

    public static function disponivel(): bool
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return false;
        }
        try {
            $pdo->query('SELECT 1 FROM cron_jobs LIMIT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listar(?\DateTimeImmutable $agora = null): array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return [];
        }
        $fuso = new \DateTimeZone(CronExpressao::FUSO);
        $agora = $agora ?? new \DateTimeImmutable('now', $fuso);
        $linhas = $pdo->query('SELECT * FROM cron_jobs ORDER BY nome ASC')->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        foreach ($linhas as &$linha) {
            $linha['id'] = (int) $linha['id'];
            $linha['ativo'] = (int) $linha['ativo'] === 1;
            $linha['timeout_min'] = (int) $linha['timeout_min'];
            $linha['proxima'] = null;
            $linha['expressao_erro'] = null;

            if (trim((string) ($linha['expressao'] ?? '')) !== '') {
                try {
                    $proxima = (new CronExpressao((string) $linha['expressao']))->proxima($agora);
                    $linha['proxima'] = $proxima?->format('Y-m-d H:i:s');
                } catch (\InvalidArgumentException $e) {
                    $linha['expressao_erro'] = $e->getMessage();
                }
            }

            // Minutos desde o pedido de "Executar agora" que ainda não foi consumido pelo dispatcher.
            $linha['pedido_pendente_min'] = null;
            if (!empty($linha['solicitado_em'])) {
                $pedido = new \DateTimeImmutable((string) $linha['solicitado_em'], $fuso);
                $linha['pedido_pendente_min'] = max(0, intdiv($agora->getTimestamp() - $pedido->getTimestamp(), 60));
            }

            $linha['rodando_ha_muito'] = ($linha['ultimo_status'] ?? null) === 'rodando'
                && !empty($linha['ultimo_inicio'])
                && (new \DateTimeImmutable((string) $linha['ultimo_inicio'], $fuso))->getTimestamp()
                    < $agora->getTimestamp() - ($linha['timeout_min'] + 5) * 60;
        }
        unset($linha);

        return $linhas;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function buscar(int $id): ?array
    {
        $pdo = self::pdo();
        if (!$pdo || $id < 1) {
            return null;
        }
        $st = $pdo->prepare('SELECT * FROM cron_jobs WHERE id = :id LIMIT 1');
        $st->execute(['id' => $id]);
        $linha = $st->fetch(\PDO::FETCH_ASSOC);
        return $linha ?: null;
    }

    /**
     * Grava expressão e timeout. Retorna mensagem de erro ou null se salvou.
     */
    public static function salvar(int $id, string $expressao, int $timeoutMin): ?string
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return 'Banco master indisponível.';
        }
        if (self::buscar($id) === null) {
            return 'Cron não encontrado.';
        }

        $erro = null;
        $expressaoSalvar = self::expressaoParaSalvar($expressao, $erro);
        if ($erro !== null) {
            return $erro;
        }

        $timeoutMin = max(1, min(1440, $timeoutMin));

        $st = $pdo->prepare(
            'UPDATE cron_jobs SET expressao = :expressao, timeout_min = :timeout WHERE id = :id'
        );
        $st->execute([
            'expressao' => $expressaoSalvar,
            'timeout' => $timeoutMin,
            'id' => $id,
        ]);
        return null;
    }

    /**
     * Normaliza e valida a expressão. Vazia vira null (o script só roda por "Executar agora").
     * Em caso de erro, devolve null e preenche $erro.
     */
    private static function expressaoParaSalvar(string $expressao, ?string &$erro): ?string
    {
        $expressao = trim(preg_replace('/\s+/', ' ', $expressao) ?? '');
        if ($expressao === '') {
            return null;
        }
        if (mb_strlen($expressao) > self::EXPRESSAO_MAX) {
            $erro = 'A expressão pode ter no máximo ' . self::EXPRESSAO_MAX . ' caracteres.';
            return null;
        }
        $erro = CronExpressao::validar($expressao);
        return $erro === null ? $expressao : null;
    }

    /** Scripts de infraestrutura que nunca aparecem como opção de agendamento. */
    private const SCRIPTS_OCULTOS = ['index.php', 'executar_agendados.php', 'restore.php'];

    private static function pastaCron(): string
    {
        return dirname(__DIR__, 3) . '/cron';
    }

    /**
     * Scripts de backend/cron que ainda não têm agendamento cadastrado.
     *
     * @return array<int, string>
     */
    public static function scriptsDisponiveis(): array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return [];
        }
        $cadastrados = $pdo->query('SELECT script FROM cron_jobs')->fetchAll(\PDO::FETCH_COLUMN) ?: [];

        $disponiveis = [];
        foreach (glob(self::pastaCron() . '/*.php') ?: [] as $caminho) {
            $nome = basename($caminho);
            if (in_array($nome, self::SCRIPTS_OCULTOS, true) || in_array($nome, $cadastrados, true)) {
                continue;
            }
            $disponiveis[] = $nome;
        }
        sort($disponiveis);
        return $disponiveis;
    }

    /**
     * Cadastra um script de cron. Entra desligado, a menos que $ligar seja true.
     * Retorna mensagem de erro ou null se cadastrou.
     */
    public static function adicionar(
        string $script,
        string $nome,
        string $descricao,
        string $expressao,
        int $timeoutMin,
        bool $ligar
    ): ?string {
        $pdo = self::pdo();
        if (!$pdo) {
            return 'Banco master indisponível.';
        }

        $script = trim($script);
        if (!preg_match('/^[a-z0-9_]+\.php$/', $script) || in_array($script, self::SCRIPTS_OCULTOS, true)) {
            return 'Script inválido.';
        }
        if (!is_file(self::pastaCron() . '/' . $script)) {
            return 'O arquivo ' . $script . ' não existe em backend/cron.';
        }

        $nome = trim($nome);
        if ($nome === '' || mb_strlen($nome) > 120) {
            return 'Informe um nome com até 120 caracteres.';
        }
        $descricao = trim($descricao);
        if (mb_strlen($descricao) > 255) {
            return 'A descrição pode ter no máximo 255 caracteres.';
        }

        $erro = null;
        $expressaoSalvar = self::expressaoParaSalvar($expressao, $erro);
        if ($erro !== null) {
            return $erro;
        }

        $st = $pdo->prepare('SELECT 1 FROM cron_jobs WHERE script = :script LIMIT 1');
        $st->execute(['script' => $script]);
        if ($st->fetchColumn() !== false) {
            return 'Esse script já tem agendamento cadastrado.';
        }

        $st = $pdo->prepare(
            'INSERT INTO cron_jobs (script, nome, descricao, expressao, ativo, timeout_min)
             VALUES (:script, :nome, :descricao, :expressao, :ativo, :timeout)'
        );
        $st->execute([
            'script' => $script,
            'nome' => $nome,
            'descricao' => $descricao !== '' ? $descricao : null,
            'expressao' => $expressaoSalvar,
            'ativo' => $ligar ? 1 : 0,
            'timeout' => max(1, min(1440, $timeoutMin)),
        ]);
        return null;
    }

    /**
     * Remove o agendamento. O arquivo do script continua no servidor.
     * Não remove enquanto o script estiver rodando: usa a mesma trava do dispatcher.
     * Retorna mensagem de erro ou null se removeu.
     */
    public static function excluir(int $id): ?string
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return 'Banco master indisponível.';
        }
        if (self::buscar($id) === null) {
            return 'Cron não encontrado.';
        }
        if (!self::tentarTrava($id)) {
            return 'Este cron está rodando agora. Exclua depois que terminar.';
        }
        try {
            $pdo->prepare('DELETE FROM cron_jobs WHERE id = :id')->execute(['id' => $id]);
        } finally {
            self::liberarTrava($id);
        }
        return null;
    }

    public static function alternarAtivo(int $id): bool
    {
        $pdo = self::pdo();
        if (!$pdo || self::buscar($id) === null) {
            return false;
        }
        // Desligar também descarta pedido pendente, para não disparar sozinho ao religar.
        // A atribuição de solicitado_em vem ANTES de ativo: o MySQL avalia SET da esquerda para a direita.
        $st = $pdo->prepare(
            'UPDATE cron_jobs
             SET solicitado_em = CASE WHEN ativo = 1 THEN NULL ELSE solicitado_em END,
                 ativo = 1 - ativo
             WHERE id = :id'
        );
        $st->execute(['id' => $id]);
        return $st->rowCount() > 0;
    }

    /**
     * Pede execução manual. O dispatcher pega no próximo minuto, se o cron estiver ligado.
     */
    public static function solicitarExecucao(int $id): bool
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return false;
        }
        $st = $pdo->prepare(
            'UPDATE cron_jobs SET solicitado_em = :agora WHERE id = :id AND ativo = 1'
        );
        $st->execute(['agora' => self::agora(), 'id' => $id]);
        return $st->rowCount() > 0;
    }

    /**
     * Jobs que devem ser disparados neste minuto: ligados e (pedidos manualmente
     * ou com expressão que casa com o minuto atual).
     *
     * @return array<int, array{id:int, script:string, motivo:string}>
     */
    public static function paraDisparar(\DateTimeImmutable $agora): array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return [];
        }
        $linhas = $pdo->query(
            'SELECT id, script, expressao, solicitado_em FROM cron_jobs WHERE ativo = 1'
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $fila = [];
        foreach ($linhas as $linha) {
            if (!empty($linha['solicitado_em'])) {
                $fila[] = ['id' => (int) $linha['id'], 'script' => (string) $linha['script'], 'motivo' => 'manual'];
                continue;
            }
            $expressao = trim((string) ($linha['expressao'] ?? ''));
            if ($expressao === '' || CronExpressao::validar($expressao) !== null) {
                continue;
            }
            if ((new CronExpressao($expressao))->casa($agora)) {
                $fila[] = ['id' => (int) $linha['id'], 'script' => (string) $linha['script'], 'motivo' => 'agendado'];
            }
        }
        return $fila;
    }

    /**
     * Consome o pedido manual no momento do disparo: um pedido nunca vira dois disparos.
     */
    public static function consumirSolicitacao(int $id): void
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return;
        }
        $pdo->prepare('UPDATE cron_jobs SET solicitado_em = NULL WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * Remove pedidos de jobs desligados (eles não devem disparar quando forem religados).
     */
    public static function descartarSolicitacoesDesligadas(): void
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return;
        }
        $pdo->exec('UPDATE cron_jobs SET solicitado_em = NULL WHERE ativo = 0 AND solicitado_em IS NOT NULL');
    }

    /**
     * Trava por job: impede duas execuções simultâneas do mesmo script, na mesma VM e entre VMs.
     *
     * 1) flock em arquivo: o sistema libera quando o processo termina, mesmo se ele morrer.
     * 2) trava compartilhada no Redis (SET NX com prazo), que todas as VMs enxergam. O executor
     *    renova o prazo enquanto o job roda; se a VM morrer, a trava vence sozinha em TRAVA_TTL_SEG.
     * Sem Redis (uma VM só, dev), vale só o flock, como antes.
     */
    public static function tentarTrava(int $id): bool
    {
        if (isset(self::$travas[$id])) {
            return true;
        }
        $dir = self::$pastaTravas ?? dirname(__DIR__, 3) . '/storage/cron_locks';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $arquivo = fopen($dir . '/job_' . $id . '.lock', 'c');
        if ($arquivo === false) {
            return false;
        }
        if (!flock($arquivo, LOCK_EX | LOCK_NB)) {
            fclose($arquivo);
            return false;
        }

        $compartilhada = self::travaCompartilhada();
        if ($compartilhada->disponivel()) {
            $dono = (gethostname() ?: 'vm') . ':' . getmypid() . ':' . bin2hex(random_bytes(4));
            if (!$compartilhada->gravarSeAusente(self::chaveTrava($id), $dono, self::TRAVA_TTL_SEG)) {
                // Outra VM está rodando este job.
                flock($arquivo, LOCK_UN);
                fclose($arquivo);
                return false;
            }
            self::$donos[$id] = $dono;
        }

        self::$travas[$id] = $arquivo;
        return true;
    }

    /** Renova o prazo da trava compartilhada enquanto o job roda. False se a trava não é mais deste processo. */
    public static function renovarTrava(int $id): bool
    {
        if (!isset(self::$donos[$id])) {
            return isset(self::$travas[$id]);
        }
        return self::travaCompartilhada()->renovarSeDono(self::chaveTrava($id), self::$donos[$id], self::TRAVA_TTL_SEG);
    }

    public static function liberarTrava(int $id): void
    {
        if (isset(self::$donos[$id])) {
            self::travaCompartilhada()->apagarSeDono(self::chaveTrava($id), self::$donos[$id]);
            unset(self::$donos[$id]);
        }
        if (!isset(self::$travas[$id])) {
            return;
        }
        flock(self::$travas[$id], LOCK_UN);
        fclose(self::$travas[$id]);
        unset(self::$travas[$id]);
    }

    public static function marcarInicio(int $id): void
    {
        self::executarComReconexao(
            'UPDATE cron_jobs SET ultimo_inicio = :agora, ultimo_fim = NULL, ultimo_status = \'rodando\', ultimo_codigo_saida = NULL, solicitado_em = NULL WHERE id = :id',
            ['agora' => self::agora(), 'id' => $id]
        );
    }

    public static function marcarFim(int $id, string $status, ?int $codigoSaida): void
    {
        if (!in_array($status, ['ok', 'erro', 'timeout'], true)) {
            $status = 'erro';
        }
        self::executarComReconexao(
            'UPDATE cron_jobs SET ultimo_fim = :agora, ultimo_status = :status, ultimo_codigo_saida = :codigo WHERE id = :id',
            ['agora' => self::agora(), 'status' => $status, 'codigo' => $codigoSaida, 'id' => $id]
        );
    }

    /** Quantas execuções guardar por cron. Mais antigas são apagadas. */
    private const HISTORICO_MANTER = 200;

    /**
     * Abre uma linha no histórico para este disparo. Retorna o id, ou null se o histórico
     * não estiver disponível. O job roda mesmo assim: o histórico nunca bloqueia a execução.
     */
    public static function iniciarExecucao(int $id, string $motivo): ?int
    {
        $pdo = self::pdo();
        $job = self::buscar($id);
        if (!$pdo || $job === null) {
            return null;
        }
        try {
            $pdo->prepare(
                'INSERT INTO cron_jobs_execucoes (cron_job_id, script, motivo, inicio, status)
                 VALUES (:id, :script, :motivo, :inicio, \'rodando\')'
            )->execute([
                'id' => $id,
                'script' => (string) $job['script'],
                'motivo' => $motivo === 'manual' ? 'manual' : 'agendado',
                'inicio' => self::agora(),
            ]);
            $execucaoId = (int) $pdo->lastInsertId();
            self::podarHistorico($id);
            return $execucaoId;
        } catch (\PDOException $e) {
            error_log('[CronJobService] histórico indisponível: ' . $e->getMessage());
            return null;
        }
    }

    public static function finalizarExecucao(?int $execucaoId, string $status, ?int $codigoSaida): void
    {
        $pdo = self::pdo();
        if ($execucaoId === null || !$pdo) {
            return;
        }
        if (!in_array($status, ['ok', 'erro', 'timeout'], true)) {
            $status = 'erro';
        }
        try {
            $pdo->prepare(
                'UPDATE cron_jobs_execucoes SET fim = :fim, status = :status, codigo_saida = :codigo WHERE id = :id'
            )->execute([
                'fim' => self::agora(),
                'status' => $status,
                'codigo' => $codigoSaida,
                'id' => $execucaoId,
            ]);
        } catch (\PDOException $e) {
            error_log('[CronJobService] histórico não finalizado: ' . $e->getMessage());
        }
    }

    /** Apaga o que passa do limite de execuções guardadas para este cron. */
    private static function podarHistorico(int $id): void
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return;
        }
        $st = $pdo->prepare('SELECT id FROM cron_jobs_execucoes WHERE cron_job_id = :id ORDER BY id DESC LIMIT 1 OFFSET :manter');
        $st->bindValue('id', $id, \PDO::PARAM_INT);
        $st->bindValue('manter', self::HISTORICO_MANTER, \PDO::PARAM_INT);
        $st->execute();
        $corte = $st->fetchColumn();
        if ($corte !== false) {
            $pdo->prepare('DELETE FROM cron_jobs_execucoes WHERE cron_job_id = :id AND id <= :corte')
                ->execute(['id' => $id, 'corte' => (int) $corte]);
        }
    }

    /**
     * Últimas execuções do cron, da mais recente para a mais antiga.
     * Retorna null se a tabela de histórico ainda não existe (migration não aplicada).
     *
     * @return array<int, array<string, mixed>>|null
     */
    public static function historico(int $id, int $limite = 30): ?array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return null;
        }
        try {
            $st = $pdo->prepare('SELECT * FROM cron_jobs_execucoes WHERE cron_job_id = :id ORDER BY id DESC LIMIT :limite');
            $st->bindValue('id', $id, \PDO::PARAM_INT);
            $st->bindValue('limite', $limite, \PDO::PARAM_INT);
            $st->execute();
            return $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\PDOException $e) {
            return null;
        }
    }

    /** Caminho do log que o dispatcher grava para o script (saída do processo). */
    public static function caminhoLog(string $script): ?string
    {
        if (!preg_match('/^[a-z0-9_]+\.php$/', $script)) {
            return null;
        }
        return dirname(__DIR__, 3) . '/storage/logs/cron_' . basename($script, '.php') . '.log';
    }

    /**
     * Últimas linhas do log do script. Lê só o final do arquivo, para não pesar com logs grandes.
     *
     * @return array{existe: bool, linhas: array<int, string>, caminho: ?string}
     */
    public static function lerLog(string $script, int $linhas = 200): array
    {
        $caminho = self::caminhoLog($script);
        $vazio = ['existe' => false, 'linhas' => [], 'caminho' => $caminho];
        if ($caminho === null || !is_file($caminho)) {
            return $vazio;
        }
        $tamanho = (int) filesize($caminho);
        $janela = 256 * 1024;
        $arquivo = fopen($caminho, 'rb');
        if ($arquivo === false) {
            return $vazio;
        }
        if ($tamanho > $janela) {
            fseek($arquivo, -$janela, SEEK_END);
        }
        $conteudo = (string) stream_get_contents($arquivo);
        fclose($arquivo);

        $todas = preg_split('/\r\n|\r|\n/', $conteudo) ?: [];
        if ($tamanho > $janela) {
            array_shift($todas); // a primeira linha pode ter ficado cortada
        }
        while ($todas !== [] && end($todas) === '') {
            array_pop($todas);
        }
        return ['existe' => true, 'linhas' => array_slice($todas, -$linhas), 'caminho' => $caminho];
    }

    /**
     * Executa uma escrita de estado; se a conexão caiu durante um job longo, reconecta e tenta de novo.
     *
     * @param array<string, mixed> $parametros
     */
    private static function executarComReconexao(string $sql, array $parametros): void
    {
        for ($tentativa = 1; $tentativa <= 2; $tentativa++) {
            $pdo = self::pdo();
            if (!$pdo) {
                return;
            }
            try {
                $pdo->prepare($sql)->execute($parametros);
                return;
            } catch (\PDOException $e) {
                error_log('[CronJobService] escrita de estado falhou (tentativa ' . $tentativa . '): ' . $e->getMessage());
                self::reconectar();
            }
        }
    }
}
