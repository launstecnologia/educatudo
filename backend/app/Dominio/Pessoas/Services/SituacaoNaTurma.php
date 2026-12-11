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
        'transferencia' => 'transferido',
        'remanejamento' => 'transferido',
        'abandono' => 'desistente',
        'desistencia' => 'desistente',
        'cancelamento' => 'desistente',
        'falecimento' => 'falecido',
        'nao_compareceu' => 'nao_compareceu',
    ];

    /** Situação do resultado por motivo; sem motivo gravado (saída antes do Item 7): transferido. */
    public static function situacaoDoResultado(?string $motivo): string
    {
        return self::SITUACAO_DO_RESULTADO[(string) $motivo] ?? 'transferido';
    }

    /** Motivo de inativação do cadastro (tela do aluno) → motivo de saída padrão. */
    public const MOTIVO_DA_INATIVACAO = [
        'TRANSFERENCIA' => 'transferencia',
        'EVASAO' => 'abandono',
        'ADMINISTRATIVO' => 'cancelamento',
    ];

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
     * Motivo de uma matrícula encerrada. Registro antigo, sem motivo gravado, fica como
     * aparecia antes do Item 7: transferência ("TR").
     *
     * @param array<string,mixed> $m matrícula (status, data_saida, motivo_saida)
     */
    public static function motivoDaMatricula(array $m): ?string
    {
        $motivo = strtolower(trim((string) ($m['motivo_saida'] ?? '')));
        if ($motivo !== '') {
            return $motivo;
        }
        $status = strtolower(trim((string) ($m['status'] ?? $m['matricula_status'] ?? '')));
        $saida = trim((string) ($m['data_saida'] ?? ''));
        // A data de saída é o fato: matrícula com saída (e não concluída) saiu, mesmo com o
        // status ainda "ativa" (dado antigo inconsistente, visto em produção em 11/12).
        if ($status === 'transferido' || ($saida !== '' && $status !== 'concluido')) {
            return 'transferencia';
        }

        return null;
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
                'SELECT m.aluno_id, m.status, m.data_entrada, m.data_saida, ' . $this->sqlMotivo('m') . ' AS motivo_saida
                 FROM matricula m WHERE m.turma_id = :t ORDER BY m.id ASC',
                ['t' => $turmaId]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[situacao-na-turma] daTurma: ' . $e->getMessage());
            return [];
        }
        $motivos = $this->motivos();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['aluno_id']] = self::linha($r, $data, $motivos);
        }

        return $out;
    }

    /** @return array<string,mixed> */
    public function doAluno(int $alunoId, int $turmaId, string $data = ''): array
    {
        return $this->daTurma($turmaId, $data)[$alunoId] ?? self::linha(null, $data);
    }
}
