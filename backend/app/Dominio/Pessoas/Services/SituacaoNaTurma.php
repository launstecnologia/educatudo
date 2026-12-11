<?php

namespace App\Dominio\Pessoas\Services;

use App\Core\Database;

/**
 * Item 7: situação do aluno na turma numa data. Uma fonte só, lida pela lista de chamada,
 * diário, faltas por evento, notas, fechamento, conselho e frequência.
 *
 * - Quem sai continua na turma, com a sigla do motivo e a data real da saída (decisões 12 e 14).
 * - O que tem data até a saída é editável; depois dela, travado (decisão 13).
 * - Cada motivo tem um destino fixo no Censo Escolar (decisão 16). A escola muda nome e sigla,
 *   nunca o destino.
 */
class SituacaoNaTurma
{
    public const CENSO_TRANSFERIDO = 'transferido';
    public const CENSO_DEIXOU = 'deixou_de_frequentar';
    public const CENSO_FALECIDO = 'falecido';
    public const CENSO_NAO_MOVIMENTO = 'nao_movimento';

    /** Destinos no Censo (INEP) que uma sigla pode ter. */
    public const DESTINOS_CENSO = [
        self::CENSO_TRANSFERIDO => 'Transferido',
        self::CENSO_DEIXOU => 'Deixou de frequentar',
        self::CENSO_FALECIDO => 'Falecido',
        self::CENSO_NAO_MOVIMENTO => 'Não é movimento no Censo',
    ];

    /** Padrão Educa: motivo → sigla, nome e destino no Censo (decisões 12 e 16). */
    public const MOTIVOS = [
        'transferencia' => ['sigla' => 'TR', 'nome' => 'Transferência', 'censo' => self::CENSO_TRANSFERIDO],
        'remanejamento' => ['sigla' => 'RM', 'nome' => 'Remanejamento', 'censo' => self::CENSO_NAO_MOVIMENTO],
        'abandono' => ['sigla' => 'AB', 'nome' => 'Abandono/evasão', 'censo' => self::CENSO_DEIXOU],
        'desistencia' => ['sigla' => 'DS', 'nome' => 'Desistência', 'censo' => self::CENSO_DEIXOU],
        'cancelamento' => ['sigla' => 'CA', 'nome' => 'Cancelamento', 'censo' => self::CENSO_DEIXOU],
        'falecimento' => ['sigla' => 'FA', 'nome' => 'Falecimento', 'censo' => self::CENSO_FALECIDO],
        'nao_compareceu' => ['sigla' => 'NC', 'nome' => 'Não compareceu', 'censo' => self::CENSO_NAO_MOVIMENTO],
    ];

    /**
     * Situação do resultado do ano por motivo de saída (fechamento): transferido e remanejado
     * dão "Transferido"; abandono, desistência e cancelamento, "Desistente" (decisão 10);
     * falecimento, "Falecido"; não compareceu, "Não compareceu". Todos sem cálculo e fora das
     * pendências.
     */
    public const SITUACAO_DO_RESULTADO = [
        self::NAO_INFORMADO => 'saida_sem_motivo',
        'transferencia' => 'transferido',
        'remanejamento' => 'transferido',
        'abandono' => 'desistente',
        'desistencia' => 'desistente',
        'cancelamento' => 'desistente',
        'falecimento' => 'falecido',
        'nao_compareceu' => 'nao_compareceu',
    ];

    /**
     * Situação do resultado de quem saiu, pelo motivo. Sem motivo conhecido: "Saída sem motivo
     * informado" (fora do cálculo e da fila, com pendência). Nunca "Transferido" por padrão.
     */
    public static function situacaoDoResultado(?string $motivo): string
    {
        return self::SITUACAO_DO_RESULTADO[(string) $motivo] ?? 'saida_sem_motivo';
    }

    /**
     * Saída sem motivo em lugar nenhum (decisão 18 / correção 1 do parecer): sigla "—", sem
     * destino no Censo, com pendência para a escola escolher. Nunca TR por padrão.
     */
    public const NAO_INFORMADO = 'nao_informado';
    public const SIGLA_NAO_INFORMADO = '—';

    /**
     * Situação já registrada (resultado do ano da turma) → motivo. Vale para a saída antiga, que
     * não tem motivo gravado.
     */
    public const MOTIVO_DA_SITUACAO = [
        'desistente' => 'desistencia',
        'cancelado' => 'cancelamento',
        'cancelada' => 'cancelamento',
        'evadido' => 'abandono',
        'evadida' => 'abandono',
        'abandono' => 'abandono',
        'deixou_de_frequentar' => 'abandono',
        'transferido' => 'transferencia',
        'transferencia' => 'transferencia',
        'falecido' => 'falecimento',
        'nao_compareceu' => 'nao_compareceu',
    ];

    /** Motivo de inativação do cadastro (histórico do aluno ou o campo antigo) → motivo de saída. */
    public const MOTIVO_DA_INATIVACAO = [
        'TRANSFERENCIA' => 'transferencia',
        'EVASAO' => 'abandono',
        'ADMINISTRATIVO' => 'cancelamento',
        'FALECIMENTO' => 'falecimento',
        'DESISTENCIA' => 'desistencia',
        'ABANDONO' => 'abandono',
        'CANCELAMENTO' => 'cancelamento',
        'REMANEJAMENTO' => 'remanejamento',
        'NAO_COMPARECEU' => 'nao_compareceu',
    ];

    /**
     * O "reason" antigo do histórico do aluno, derivado do motivo da saída (correção 3): um campo
     * só na tela; o histórico e quem ainda lê o reason recebem o motivo em maiúsculas.
     */
    public static function reasonDoMotivo(string $motivo): string
    {
        $motivo = strtolower(trim($motivo));

        return $motivo === 'transferencia' ? 'TRANSFERENCIA' : substr(strtoupper($motivo), 0, 30);
    }

    private ?Database $db;
    /** @var array<string,array{sigla:string,nome:string,censo:string}>|null */
    private ?array $motivos = null;

    public function __construct(?Database $db = null)
    {
        $this->db = $db;
    }

    private function db(): Database
    {
        return $this->db ??= Database::getInstance();
    }

    // ── Regras puras ────────────────────────────────────────────────────────

    /**
     * Motivo de uma matrícula encerrada, nesta ordem (decisão 18):
     * 1. o motivo gravado (`motivo_saida`);
     * 2. a situação já registrada: o resultado do ano na turma (`situacao_registrada`), o motivo
     *    da inativação no histórico do aluno (`motivo_inativacao`) e o status "transferido";
     * 3. sem nada: "motivo não informado". Nunca TR por padrão.
     *
     * A data de saída é o fato: matrícula com saída (e não concluída) saiu, mesmo com o status
     * ainda "ativa".
     *
     * @param array<string,mixed> $m matrícula (status, data_saida, motivo_saida, situacao_registrada, motivo_inativacao)
     */
    public static function motivoDaMatricula(array $m): ?string
    {
        $motivo = strtolower(trim((string) ($m['motivo_saida'] ?? '')));
        if ($motivo !== '') {
            return $motivo;
        }
        $status = strtolower(trim((string) ($m['status'] ?? $m['matricula_status'] ?? '')));
        $saida = trim((string) ($m['data_saida'] ?? ''));
        if ($status === 'concluido' || ($saida === '' && !isset(self::MOTIVO_DA_SITUACAO[$status]))) {
            return null;
        }
        $situacao = strtolower(trim((string) ($m['situacao_registrada'] ?? '')));
        if (isset(self::MOTIVO_DA_SITUACAO[$situacao])) {
            return self::MOTIVO_DA_SITUACAO[$situacao];
        }
        $inativacao = strtoupper(trim((string) ($m['motivo_inativacao'] ?? '')));
        if (isset(self::MOTIVO_DA_INATIVACAO[$inativacao])) {
            return self::MOTIVO_DA_INATIVACAO[$inativacao];
        }
        // O status da matrícula também é situação registrada (transferido, cancelada, desistente...).
        if (isset(self::MOTIVO_DA_SITUACAO[$status])) {
            return self::MOTIVO_DA_SITUACAO[$status];
        }

        return self::NAO_INFORMADO;
    }

    /** O que tem data depois da saída fica travado (decisão 13). */
    public static function travadoNaData(?string $dataSaida, string $data): bool
    {
        $dataSaida = trim((string) $dataSaida);

        return $dataSaida !== '' && $data !== '' && substr($data, 0, 10) > substr($dataSaida, 0, 10);
    }

    /** Período inteiro depois da saída: nada a lançar nele. */
    public static function travadoNoPeriodo(?string $dataSaida, string $inicioDoPeriodo): bool
    {
        return self::travadoNaData($dataSaida, $inicioDoPeriodo);
    }

    /** Aula antes da entrada: o aluno ainda não era da turma. */
    public static function antesDaEntrada(?string $dataEntrada, string $data): bool
    {
        $dataEntrada = trim((string) $dataEntrada);

        return $dataEntrada !== '' && $data !== '' && substr($data, 0, 10) < substr($dataEntrada, 0, 10);
    }

    /** "TR 15/05" */
    public static function rotulo(string $sigla, ?string $dataSaida): string
    {
        $sigla = trim($sigla);
        $data = trim((string) $dataSaida);
        if ($sigla === '') {
            return '';
        }
        if ($data === '' || strlen($data) < 10) {
            return $sigla;
        }

        return $sigla . ' ' . substr($data, 8, 2) . '/' . substr($data, 5, 2);
    }

    /**
     * Situação de uma matrícula numa data (função pura).
     *
     * @param array<string,mixed>|null $m matrícula do aluno na turma (ou null: sem matrícula)
     * @param array<string,array{sigla:string,nome:string,censo:string}> $motivos
     * @return array{saiu:bool,motivo:?string,sigla:string,rotulo:string,data_entrada:?string,data_saida:?string,travado:bool,antes_da_entrada:bool,censo:?string}
     */
    public static function linha(?array $m, string $data, array $motivos = self::MOTIVOS): array
    {
        $entrada = $m !== null && trim((string) ($m['data_entrada'] ?? '')) !== '' ? substr((string) $m['data_entrada'], 0, 10) : null;
        $saida = $m !== null && trim((string) ($m['data_saida'] ?? '')) !== '' ? substr((string) $m['data_saida'], 0, 10) : null;
        $status = strtolower(trim((string) ($m['status'] ?? '')));
        $motivo = $m !== null && $status !== 'concluido' ? self::motivoDaMatricula($m) : null;
        $saiu = $motivo !== null && $saida !== null;
        $def = $saiu ? ($motivos[$motivo] ?? self::MOTIVOS[$motivo] ?? null) : null;
        if ($saiu && $motivo === self::NAO_INFORMADO) {
            $def = ['sigla' => self::SIGLA_NAO_INFORMADO, 'nome' => 'Motivo não informado', 'censo' => null];
        }
        $sigla = $def['sigla'] ?? ($saiu ? strtoupper(substr($motivo, 0, 2)) : '');

        return [
            'saiu' => $saiu,
            'motivo' => $saiu ? $motivo : null,
            'sigla' => $sigla,
            'rotulo' => $saiu ? self::rotulo($sigla, $saida) : '',
            'data_entrada' => $entrada,
            'data_saida' => $saida,
            'travado' => $saiu && $data !== '' && self::travadoNaData($saida, $data),
            'antes_da_entrada' => self::antesDaEntrada($entrada, $data),
            'censo' => $def['censo'] ?? null,
        ];
    }

    /** "TR 15/05 · Nome" (nome de quem saiu, na lista, diário, faltas e notas). */
    public static function nomeComSigla(string $nome, string $rotulo): string
    {
        $nome = trim($nome);
        $rotulo = trim($rotulo);
        if ($rotulo === '' || $nome === '') {
            return $nome;
        }
        $sigla = strtok($rotulo, ' ');
        if ($sigla !== false && preg_match('/^' . preg_quote($sigla, '/') . '\b/u', $nome)) {
            return $nome;
        }

        return $rotulo . ' · ' . $nome;
    }

    /** Sem comunicação automática à família (decisão 16): falecimento. */
    public static function semComunicacaoAFamilia(?string $motivo): bool
    {
        return $motivo !== null && (self::MOTIVOS[$motivo]['censo'] ?? null) === self::CENSO_FALECIDO;
    }

    /**
     * Valida a tabela da escola: sigla e nome editáveis; destino no Censo fixo nos motivos do
     * padrão e obrigatório (da lista) nos motivos novos.
     *
     * @param array<string,array{sigla?:string,nome?:string,censo?:string}> $daEscola
     * @return array<string,array{sigla:string,nome:string,censo:string}>
     */
    public static function mesclarMotivos(array $daEscola): array
    {
        $out = self::MOTIVOS;
        foreach ($daEscola as $motivo => $def) {
            $motivo = strtolower(trim((string) $motivo));
            if ($motivo === '' || !is_array($def)) {
                continue;
            }
            $sigla = strtoupper(trim((string) ($def['sigla'] ?? '')));
            $nome = trim((string) ($def['nome'] ?? ''));
            if (isset(self::MOTIVOS[$motivo])) {
                $out[$motivo] = [
                    'sigla' => $sigla !== '' ? $sigla : self::MOTIVOS[$motivo]['sigla'],
                    'nome' => $nome !== '' ? $nome : self::MOTIVOS[$motivo]['nome'],
                    'censo' => self::MOTIVOS[$motivo]['censo'],
                ];
                continue;
            }
            $censo = (string) ($def['censo'] ?? '');
            if ($sigla === '' || !isset(self::DESTINOS_CENSO[$censo])) {
                continue;
            }
            $out[$motivo] = ['sigla' => $sigla, 'nome' => $nome !== '' ? $nome : $sigla, 'censo' => $censo];
        }

        return $out;
    }

    // ── Leitura do banco ────────────────────────────────────────────────────

    /** @return array<string,array{sigla:string,nome:string,censo:string}> */
    /**
     * Decisão 16: nada automático para a família de aluno com saída de destino "Falecido" no
     * Censo (FA ou sigla da escola com esse destino): aviso, boletim, cobrança, lembrete.
     * Devolve o trecho SQL " AND NOT EXISTS (...)" para a coluna do aluno; vazio sem a coluna.
     */
    public function sqlSemComunicacaoAFamilia(string $colunaAluno): string
    {
        if (!$this->temColuna() || preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)?$/i', $colunaAluno) !== 1) {
            return '';
        }
        $motivos = [];
        foreach ($this->motivos() as $motivo => $m) {
            if (($m['censo'] ?? '') === self::CENSO_FALECIDO && preg_match('/^[a-z0-9_]+$/', (string) $motivo) === 1) {
                $motivos[] = "'" . $motivo . "'";
            }
        }
        if ($motivos === []) {
            return '';
        }

        return ' AND NOT EXISTS (SELECT 1 FROM matricula m_fa WHERE m_fa.aluno_id = ' . $colunaAluno
            . ' AND m_fa.motivo_saida IN (' . implode(',', $motivos) . '))';
    }

    public function motivos(): array
    {
        if ($this->motivos !== null) {
            return $this->motivos;
        }
        $daEscola = [];
        try {
            if ($this->db()->tableExists('escola_motivos_saida')) {
                foreach ($this->db()->fetchAll('SELECT motivo, sigla, nome, censo FROM escola_motivos_saida') ?: [] as $r) {
                    $daEscola[(string) $r['motivo']] = $r;
                }
            }
        } catch (\Throwable $e) {
            error_log('[situacao-na-turma] motivos: ' . $e->getMessage());
        }

        return $this->motivos = self::mesclarMotivos($daEscola);
    }

    /**
     * Grava a tabela de motivos da escola (nome e sigla; destino no Censo só em motivo novo).
     *
     * @param array<string,array{sigla?:string,nome?:string,censo?:string}> $daEscola
     */
    public function salvarMotivos(array $daEscola): void
    {
        $mesclado = self::mesclarMotivos($daEscola);
        foreach ($mesclado as $motivo => $def) {
            $this->db()->query('DELETE FROM escola_motivos_saida WHERE motivo = :m', ['m' => $motivo]);
            $this->db()->query(
                'INSERT INTO escola_motivos_saida (motivo, sigla, nome, censo) VALUES (:m, :s, :n, :c)',
                ['m' => $motivo, 's' => $def['sigla'], 'n' => $def['nome'], 'c' => $def['censo']]
            );
        }
        $this->motivos = null;
    }

    /** @var array<string,bool> */
    private array $colunas = [];

    private function temColuna(string $tabela = 'matricula', string $coluna = 'motivo_saida'): bool
    {
        $k = $tabela . '.' . $coluna;
        if (!array_key_exists($k, $this->colunas)) {
            try {
                // Funciona no MySQL e no SQLite dos testes: a consulta falha se a coluna não existe.
                $this->db()->fetchAll("SELECT {$coluna} FROM {$tabela} LIMIT 1");
                $this->colunas[$k] = true;
            } catch (\Throwable $e) {
                $this->colunas[$k] = false;
            }
        }

        return $this->colunas[$k];
    }

    /** Fragmento SELECT do motivo (a coluna nasce no Item 7). */
    public function sqlMotivo(string $alias = 'm'): string
    {
        return $this->temColuna('matricula', 'motivo_saida') ? "{$alias}.motivo_saida" : 'NULL';
    }

    /**
     * Status e motivo de uma matrícula encerrada na tela (decisão 18). "conclusao" encerra sem
     * motivo de saída; um motivo da tabela de siglas fecha como saída ("transferido", o status de
     * quem saiu da turma) com o motivo. Sem motivo, recusa: não existe saída sem motivo.
     *
     * @param array<string,mixed> $motivos tabela de siglas da escola
     * @return array{status:string,motivo:?string}
     */
    public static function encerramentoDaMatricula(string $motivo, array $motivos, string $statusConclusao): array
    {
        $motivo = strtolower(trim($motivo));
        if ($motivo === 'conclusao') {
            return ['status' => $statusConclusao, 'motivo' => null];
        }
        if ($motivo === '' || !isset($motivos[$motivo])) {
            throw new \InvalidArgumentException('Escolha o motivo da saída (ou Conclusão do ano).');
        }

        return ['status' => 'transferido', 'motivo' => $motivo];
    }

    /**
     * A escola escolhe o motivo de uma saída sem motivo (decisão 18). Recusa motivo fora da tabela
     * de siglas, matrícula de outra turma, matrícula que não saiu e saída que já tem motivo.
     */
    public function escolherMotivoDaSaida(int $turmaId, int $matriculaId, string $motivo): void
    {
        if (!isset($this->motivos()[$motivo])) {
            throw new \InvalidArgumentException('Escolha um motivo da tabela de siglas.');
        }
        if (!$this->temColuna('matricula', 'motivo_saida')) {
            throw new \InvalidArgumentException('O banco desta escola ainda não tem o motivo da saída.');
        }
        $m = $this->db()->fetch(
            'SELECT id, status, data_saida, motivo_saida FROM matricula WHERE id = :id AND turma_id = :t',
            ['id' => $matriculaId, 't' => $turmaId]
        );
        if (!$m || self::motivoDaMatricula(['status' => $m['status'], 'data_saida' => $m['data_saida']]) === null) {
            throw new \InvalidArgumentException('Matrícula não encontrada nesta turma ou sem saída.');
        }
        if (trim((string) ($m['motivo_saida'] ?? '')) !== '') {
            throw new \InvalidArgumentException('Esta saída já tem motivo.');
        }
        $this->gravarMotivo($matriculaId, $motivo);
    }

    /** Grava o motivo da saída numa matrícula encerrada (a coluna nasce no Item 7). */
    public function gravarMotivo(int $matriculaId, string $motivo): void
    {
        if ($matriculaId <= 0 || !$this->temColuna('matricula', 'motivo_saida')) {
            return;
        }
        $this->db()->query('UPDATE matricula SET motivo_saida = :m WHERE id = :id', ['m' => $motivo, 'id' => $matriculaId]);
    }

    /**
     * Matrículas da turma (uma por aluno, a mais recente), com a situação na data.
     *
     * @return array<int,array<string,mixed>> aluno_id → linha()
     */
    public function daTurma(int $turmaId, string $data = ''): array
    {
        if ($turmaId <= 0) {
            return [];
        }
        try {
            if (!$this->db()->tableExists('matricula')) {
                return [];
            }
            $rows = $this->db()->fetchAll(
                'SELECT m.id AS matricula_id, m.aluno_id, m.turma_id, m.status, m.data_entrada, m.data_saida, ' . $this->sqlMotivo('m') . ' AS motivo_saida
                 FROM matricula m WHERE m.turma_id = :t ORDER BY m.id ASC',
                ['t' => $turmaId]
            ) ?: [];
            $rows = $this->comSituacaoRegistrada($rows);
        } catch (\Throwable $e) {
            error_log('[situacao-na-turma] daTurma: ' . $e->getMessage());
            return [];
        }
        $motivos = $this->motivos();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['aluno_id']] = self::linha($r, $data, $motivos) + ['matricula_id' => (int) ($r['matricula_id'] ?? 0)];
        }

        return $out;
    }

    /**
     * Turma com o resultado do ano homologado: o que já saiu nela não muda sem retificação
     * (decisão 18). Uma fonte só para a lista, o fechamento e o conselho.
     */
    public function turmaHomologada(int $turmaId): bool
    {
        try {
            if ($turmaId <= 0 || !$this->db()->tableExists('resultado_academico')) {
                return false;
            }

            return (bool) $this->db()->fetch(
                "SELECT 1 AS h FROM resultado_academico WHERE turma_id = :t AND periodo_tipo = 'ano' AND status = 'homologado' LIMIT 1",
                ['t' => $turmaId]
            );
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Decisão 18: no fechamento e no conselho, a saída vale pela data (mesmo com a matrícula
     * ainda "ativa", dado antigo) só em turma não homologada. Devolve a condição SQL a somar ao
     * "saiu" da turma, ou "0" quando a turma está homologada.
     */
    public function sqlSaiuPelaData(int $turmaId, string $alias = 'm'): string
    {
        if ($this->turmaHomologada($turmaId)) {
            return '0';
        }

        return "({$alias}.data_saida IS NOT NULL AND {$alias}.data_saida <= CURRENT_DATE AND {$alias}.status <> 'concluido')";
    }

    /** @var array<int,array<int,array<string,mixed>>> cache da requisição: turma → aluno → linha */
    private static array $cacheDaTurma = [];

    /** Sigla de quem saiu da turma (null se não saiu), com cache por requisição. */
    public static function siglaNaTurma(int $turmaId, int $alunoId): ?string
    {
        if (!isset(self::$cacheDaTurma[$turmaId])) {
            try {
                self::$cacheDaTurma[$turmaId] = (new self())->daTurma($turmaId);
            } catch (\Throwable $e) {
                self::$cacheDaTurma[$turmaId] = [];
            }
        }
        $l = self::$cacheDaTurma[$turmaId][$alunoId] ?? null;

        return is_array($l) && !empty($l['saiu']) && (string) $l['sigla'] !== '' ? (string) $l['sigla'] : null;
    }

    /**
     * Saídas do ano sem motivo em lugar nenhum ("motivo não informado"): pendência na
     * Conformidade, e o Censo (Situação do Aluno) não sai enquanto houver alguma (decisão 18).
     *
     * @return list<array{matricula_id:int,aluno_id:int,aluno_nome:string,turma_id:int,turma_nome:string,data_saida:?string}>
     */
    public function saidasSemMotivo(int $ano): array
    {
        try {
            if ($ano <= 0 || !$this->db()->tableExists('matricula')) {
                return [];
            }
            $rows = $this->db()->fetchAll(
                "SELECT m.id AS matricula_id, m.aluno_id, m.turma_id, m.status, m.data_entrada, m.data_saida, "
                . $this->sqlMotivo('m') . " AS motivo_saida, a.nome AS aluno_nome, t.nome AS turma_nome
                 FROM matricula m
                 INNER JOIN turmas t ON t.id = m.turma_id
                 INNER JOIN alunos a ON a.id = m.aluno_id
                 WHERE t.ano_letivo = :ano AND m.status <> 'concluido'
                   AND (m.data_saida IS NOT NULL OR m.status = 'transferido')
                 ORDER BY t.nome, a.nome",
                ['ano' => $ano]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[situacao-na-turma] saidasSemMotivo: ' . $e->getMessage());
            return [];
        }
        $out = [];
        foreach ($this->comSituacaoRegistrada($rows) as $r) {
            if (trim((string) ($r['motivo_saida'] ?? '')) !== '' || self::motivoDaMatricula($r) !== self::NAO_INFORMADO) {
                continue;
            }
            $out[] = [
                'matricula_id' => (int) $r['matricula_id'],
                'aluno_id' => (int) $r['aluno_id'],
                'aluno_nome' => (string) $r['aluno_nome'],
                'turma_id' => (int) $r['turma_id'],
                'turma_nome' => (string) $r['turma_nome'],
                'data_saida' => $r['data_saida'] !== null ? substr((string) $r['data_saida'], 0, 10) : null,
            ];
        }

        return $out;
    }

    /**
     * Acrescenta às matrículas encerradas sem motivo gravado a situação já registrada: o resultado
     * do ano na turma e o último motivo de inativação do aluno (decisão 18). As linhas precisam
     * de aluno_id (ou id) e turma_id.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    public function comSituacaoRegistrada(array $rows): array
    {
        $precisam = [];
        foreach ($rows as $r) {
            $sem = trim((string) ($r['motivo_saida'] ?? '')) === '';
            $saiu = trim((string) ($r['data_saida'] ?? '')) !== '' || strtolower((string) ($r['status'] ?? '')) === 'transferido';
            if ($sem && $saiu) {
                $precisam[(int) ($r['aluno_id'] ?? $r['id'] ?? 0)] = true;
            }
        }
        unset($precisam[0]);
        if ($precisam === []) {
            return $rows;
        }
        $ids = implode(',', array_map('intval', array_keys($precisam)));
        $situacoes = [];
        $inativacoes = [];
        try {
            if ($this->db()->tableExists('resultado_academico')) {
                foreach ($this->db()->fetchAll(
                    "SELECT aluno_id, turma_id, situacao FROM resultado_academico
                     WHERE periodo_tipo = 'ano' AND aluno_id IN ({$ids})"
                ) ?: [] as $x) {
                    $situacoes[(int) $x['aluno_id'] . '|' . (int) $x['turma_id']] = (string) $x['situacao'];
                }
            }
            if ($this->db()->tableExists('alunos_historico_status')) {
                foreach ($this->db()->fetchAll(
                    "SELECT student_id, reason FROM alunos_historico_status
                     WHERE student_id IN ({$ids}) AND UPPER(new_status) = 'INACTIVE' ORDER BY id ASC"
                ) ?: [] as $x) {
                    $inativacoes[(int) $x['student_id']] = (string) $x['reason'];
                }
            }
        } catch (\Throwable $e) {
            error_log('[situacao-na-turma] situação registrada: ' . $e->getMessage());
        }
        foreach ($rows as $i => $r) {
            $aid = (int) ($r['aluno_id'] ?? $r['id'] ?? 0);
            if (!isset($precisam[$aid])) {
                continue;
            }
            $rows[$i]['situacao_registrada'] = $situacoes[$aid . '|' . (int) ($r['turma_id'] ?? 0)] ?? null;
            $rows[$i]['motivo_inativacao'] = $inativacoes[$aid] ?? null;
        }

        return $rows;
    }

    /** @return array<string,mixed> */
    public function doAluno(int $alunoId, int $turmaId, string $data = ''): array
    {
        return $this->daTurma($turmaId, $data)[$alunoId] ?? self::linha(null, $data);
    }
}
