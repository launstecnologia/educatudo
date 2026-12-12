<?php

namespace App\Modulos\Fechamento\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\PeriodoLetivo;

/**
 * Data de corte do lançamento (decisões 24 e 28 do Item 2, 11/12/2026).
 *
 * - O prazo do período vem de PeriodoLetivo::prazo() (gravado pela escola, ou fim + 7 dias;
 *   "sem corte" para os períodos anteriores ao deploy).
 * - Até o corte (inclusive o dia), o lançamento de nota, chamada e falta do período é aceito.
 * - Depois do corte, o lançamento é BLOQUEADO (o que já foi lançado conta). Só uma exceção por
 *   turma e matéria, com prazo e motivo, libera; o "Desbloquear edição" não fura o corte.
 * - A homologação continua congelando o período pela trava própria (FechamentoService).
 *
 * Todo caminho que grava nota, chamada ou falta do período chama assertDentroDoPrazo().
 */
class PrazoLancamentoService
{
    public const PERMISSAO_EXCECAO = 'liberar_lancamento';

    private ?Database $db;
    /** @var null|callable(int,int):array{data:?string,origem:string,padrao:string,fim:string} */
    private $prazo;
    /** @var null|callable(int,int,int,int,string):?array<string,mixed> */
    private $excecao;
    /** @var null|callable(int):int matéria → id da matéria-mãe (0 se não tem) */
    private $mae;
    private static ?bool $tabelaExiste = null;

    public function __construct(?Database $db = null, ?callable $prazo = null, ?callable $excecao = null, ?callable $mae = null)
    {
        $this->db = $db;
        $this->prazo = $prazo;
        $this->excecao = $excecao;
        $this->mae = $mae;
    }

    /**
     * A regra, sem banco: aberto se o período não tem corte, se hoje é até o corte (inclusive), ou
     * se há exceção vigente até hoje (inclusive).
     *
     * @param array{data:?string} $prazo
     */
    public static function aberto(array $prazo, ?string $excecaoAte, string $hoje): bool
    {
        if (($prazo['data'] ?? null) === null || $hoje <= (string) $prazo['data']) {
            return true;
        }

        return $excecaoAte !== null && $excecaoAte !== '' && $hoje <= $excecaoAte;
    }

    /**
     * @return array{aberto:bool,prazo:?string,origem:string,excecao:?array<string,mixed>,periodo:int,mensagem:string}
     */
    public function situacao(int $turmaId, int $materiaId, int $ano, int $periodo, ?string $hoje = null): array
    {
        $hoje = $hoje ?? date('Y-m-d');
        // Escola sem o padrão Educa: PeriodoLetivo::prazo devolve "sem corte" e tudo fica aberto.
        $prazo = $this->prazo !== null ? ($this->prazo)($ano, $periodo) : PeriodoLetivo::prazo($ano, $periodo);
        $excecao = null;
        if ($prazo['data'] !== null && $hoje > (string) $prazo['data']) {
            $excecao = $this->excecaoVigente($turmaId, $materiaId, $ano, $periodo, $hoje);
            // Ajuste 5: a exceção dada à matéria-mãe vale para as filhas, onde a nota é lançada.
            $mae = $excecao === null ? $this->materiaMae($materiaId) : 0;
            if ($mae > 0) {
                $excecao = $this->excecaoVigente($turmaId, $mae, $ano, $periodo, $hoje);
            }
        }
        $aberto = self::aberto($prazo, $excecao['ate'] ?? null, $hoje);

        return [
            'aberto' => $aberto,
            'prazo' => $prazo['data'],
            'origem' => $prazo['origem'],
            'excecao' => $excecao,
            'periodo' => $periodo,
            'mensagem' => $aberto ? '' : self::mensagemBloqueio($ano, $periodo, (string) $prazo['data']),
        ];
    }

    /**
     * Trava única de prazo. Lança \RuntimeException com a mensagem para a tela.
     * $periodo <= 0: o período é o da data informada ($dataDoLancamento, ex.: a data da aula).
     */
    public function assertDentroDoPrazo(int $turmaId, int $materiaId, int $ano, int $periodo, ?string $dataDoLancamento = null, ?string $hoje = null): void
    {
        if ($ano <= 0) {
            return;
        }
        if ($periodo <= 0) {
            if ($dataDoLancamento === null || $dataDoLancamento === '') {
                return;
            }
            $periodo = PeriodoLetivo::numeroDaData($ano, substr($dataDoLancamento, 0, 10));
        }
        if ($periodo <= 0) {
            return;
        }
        $s = $this->situacao($turmaId, $materiaId, $ano, $periodo, $hoje);
        if (!$s['aberto']) {
            throw new \RuntimeException($s['mensagem']);
        }
    }

    /**
     * Texto do prazo para as telas de lançamento (decisão 24). Null quando não há período.
     * $periodo <= 0 usa a data ($data, ex.: a data da aula).
     *
     * @return array{texto:string,tom:string}|null tom: info, alerta (2 dias ou menos), encerrado, sem_corte
     */
    public static function avisoDoPrazo(int $ano, int $periodo, ?string $data = null, ?string $hoje = null): ?array
    {
        if ($ano <= 0 || !\App\Core\PadraoEduca::ativo()) {
            // Escola sem o padrão Educa: as telas de lançamento ficam como eram, sem a faixa do prazo.
            return null;
        }
        if ($periodo <= 0 && $data !== null && $data !== '') {
            $periodo = PeriodoLetivo::numeroDaData($ano, substr($data, 0, 10));
        }
        $tipo = (string) (PeriodoLetivo::doAno($ano)['tipo'] ?? PeriodoLetivo::tipoPadrao());
        if ($periodo < 1 || $periodo > PeriodoLetivo::quantidade($tipo)) {
            return null;
        }
        $hoje = $hoje ?? date('Y-m-d');
        $prazo = PeriodoLetivo::prazo($ano, $periodo);
        $nome = ResultadoHomologacaoService::rotuloDoPeriodo($tipo, $periodo) . ' de ' . $ano;
        if ($prazo['data'] === null) {
            return ['texto' => $nome . ': sem corte de lançamento.', 'tom' => 'sem_corte'];
        }
        $data = date('d/m/Y', strtotime((string) $prazo['data']));
        if ($hoje > (string) $prazo['data']) {
            return ['texto' => 'O prazo de lançamento do ' . $nome . ' terminou em ' . $data . '. Para lançar, a coordenação registra uma exceção da turma e matéria.', 'tom' => 'encerrado'];
        }
        $dias = (int) round((strtotime((string) $prazo['data']) - strtotime($hoje)) / 86400);

        return [
            'texto' => 'Prazo de lançamento do ' . $nome . ': ' . $data . ($dias === 0 ? ' (hoje)' : ' (faltam ' . $dias . ' dia' . ($dias === 1 ? '' : 's') . ')') . '.',
            'tom' => $dias <= 2 ? 'alerta' : 'info',
        ];
    }

    public static function mensagemBloqueio(int $ano, int $periodo, string $prazo): string
    {
        $tipo = (string) (PeriodoLetivo::doAno($ano)['tipo'] ?? PeriodoLetivo::tipoPadrao());

        return 'O prazo de lançamento do ' . ResultadoHomologacaoService::rotuloDoPeriodo($tipo, $periodo) . ' de ' . $ano
            . ' terminou em ' . date('d/m/Y', strtotime($prazo)) . '. O que já foi lançado conta; para lançar agora, '
            . 'peça à coordenação uma exceção para esta turma e matéria.';
    }

    /** @return array<string,mixed>|null */
    public function excecaoVigente(int $turmaId, int $materiaId, int $ano, int $periodo, string $hoje): ?array
    {
        if ($this->excecao !== null) {
            return ($this->excecao)($turmaId, $materiaId, $ano, $periodo, $hoje);
        }
        if (!$this->temTabela()) {
            return null;
        }
        $row = $this->db()->fetch(
            'SELECT * FROM lancamento_excecoes
             WHERE turma_id = :t AND materia_id = :m AND ano_letivo = :a AND periodo_numero = :p
               AND revogado_em IS NULL AND ate >= :hoje
             ORDER BY ate DESC, id DESC LIMIT 1',
            ['t' => $turmaId, 'm' => $materiaId, 'a' => $ano, 'p' => $periodo, 'hoje' => $hoje]
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** Ajuste 5: a matéria-mãe (materias.pai_id) de uma matéria, ou 0. */
    public function materiaMae(int $materiaId): int
    {
        if ($this->mae !== null) {
            return (int) ($this->mae)($materiaId);
        }
        if ($materiaId <= 0) {
            return 0;
        }
        try {
            $row = $this->db()->fetch('SELECT pai_id FROM materias WHERE id = :id', ['id' => $materiaId]);
        } catch (\Throwable $e) {
            return 0; // schema sem pai_id
        }

        return is_array($row) ? max(0, (int) ($row['pai_id'] ?? 0)) : 0;
    }

    /** Ajuste 5: as filhas de uma matéria-mãe, para o formulário de exceção. @return list<array{id:int,nome:string}> */
    public function filhasDaMateria(int $maeId): array
    {
        if ($maeId <= 0) {
            return [];
        }
        try {
            $rows = $this->db()->fetchAll('SELECT id, nome FROM materias WHERE pai_id = :id ORDER BY nome ASC', ['id' => $maeId]);
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows ?: [] as $r) {
            $out[] = ['id' => (int) $r['id'], 'nome' => trim((string) ($r['nome'] ?? ''))];
        }

        return $out;
    }

    /**
     * Valida a exceção antes de gravar. Motivo obrigatório; prazo de hoje em diante.
     *
     * @param array<string,mixed> $dados
     */
    /**
     * Ajuste 2: as matérias de cada turma, pela matriz da turma (componentesDaTurma: matriz
     * curricular, ou a grade quando não há matriz), sem repetição. Fonte da lista do formulário
     * e da conferência ao gravar.
     *
     * @param list<array<string,mixed>> $turmas
     * @param callable(int):list<array<string,mixed>> $componentes turma → linhas com materia_id e componente_nome
     * @param null|callable(int):list<array{id:int,nome:string}> $filhas mãe → filhas (ajuste 5: recuadas abaixo da mãe)
     * @return array<int, list<array{id:int,nome:string,mae_id?:int}>>
     */
    public static function materiasPorTurma(array $turmas, callable $componentes, ?callable $filhas = null): array
    {
        $out = [];
        foreach ($turmas as $t) {
            $turmaId = (int) ($t['id'] ?? 0);
            if ($turmaId <= 0) {
                continue;
            }
            $vistas = [];
            foreach ($componentes($turmaId) as $c) {
                $id = (int) ($c['materia_id'] ?? 0);
                if ($id <= 0 || isset($vistas[$id])) {
                    continue;
                }
                $vistas[$id] = ['id' => $id, 'nome' => trim((string) ($c['componente_nome'] ?? $c['materia_nome'] ?? ''))];
            }
            $lista = array_values($vistas);
            usort($lista, static fn (array $a, array $b): int => strcasecmp($a['nome'], $b['nome']));
            if ($filhas !== null) {
                $comFilhas = [];
                foreach ($lista as $m) {
                    $comFilhas[] = $m;
                    foreach ($filhas($m['id']) as $f) {
                        $fid = (int) ($f['id'] ?? 0);
                        if ($fid > 0 && !isset($vistas[$fid])) {
                            $comFilhas[] = ['id' => $fid, 'nome' => (string) ($f['nome'] ?? ''), 'mae_id' => $m['id']];
                        }
                    }
                }
                $lista = $comFilhas;
            }
            $out[$turmaId] = $lista;
        }

        return $out;
    }

    /** @param array<int, list<array{id:int,nome:string}>> $porTurma */
    public static function materiaDaTurma(array $porTurma, int $turmaId, int $materiaId): bool
    {
        foreach ($porTurma[$turmaId] ?? [] as $m) {
            if ((int) $m['id'] === $materiaId) {
                return true;
            }
        }

        return false;
    }

    public static function validarExcecao(array $dados, string $hoje): ?string
    {
        foreach (['turma_id' => 'a turma', 'materia_id' => 'a matéria', 'ano_letivo' => 'o ano', 'periodo_numero' => 'o período'] as $campo => $nome) {
            if ((int) ($dados[$campo] ?? 0) <= 0) {
                return 'Informe ' . $nome . '.';
            }
        }
        $ate = (string) ($dados['ate'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate)) {
            return 'Informe até quando a exceção vale.';
        }
        if ($ate < $hoje) {
            return 'A exceção precisa valer de hoje em diante.';
        }
        if (trim((string) ($dados['motivo'] ?? '')) === '') {
            return 'O motivo é obrigatório.';
        }

        return null;
    }

    /** @param array<string,mixed> $dados */
    public function criarExcecao(array $dados, int $usuarioId, ?string $hoje = null): array
    {
        $erro = self::validarExcecao($dados, $hoje ?? date('Y-m-d'));
        if ($erro !== null) {
            return ['success' => false, 'message' => $erro];
        }
        if (!$this->temTabela()) {
            return ['success' => false, 'message' => 'Aplique a migração 2026_12_17_data_de_corte.sql.'];
        }
        $this->db()->query(
            'INSERT INTO lancamento_excecoes (turma_id, materia_id, ano_letivo, periodo_numero, ate, motivo, criado_por)
             VALUES (:t, :m, :a, :p, :ate, :motivo, :u)',
            [
                't' => (int) $dados['turma_id'], 'm' => (int) $dados['materia_id'], 'a' => (int) $dados['ano_letivo'],
                'p' => (int) $dados['periodo_numero'], 'ate' => (string) $dados['ate'], 'motivo' => trim((string) $dados['motivo']), 'u' => $usuarioId,
            ]
        );
        Logger::info(sprintf(
            'Exceção de lançamento: turma %d, matéria %d, %d/%d, até %s, por %d. Motivo: %s',
            (int) $dados['turma_id'], (int) $dados['materia_id'], (int) $dados['periodo_numero'], (int) $dados['ano_letivo'],
            (string) $dados['ate'], $usuarioId, trim((string) $dados['motivo'])
        ));

        return ['success' => true, 'message' => 'Exceção gravada.'];
    }

    public function revogarExcecao(int $id, int $usuarioId): void
    {
        if (!$this->temTabela()) {
            return;
        }
        $this->db()->query(
            'UPDATE lancamento_excecoes SET revogado_por = :u, revogado_em = NOW() WHERE id = :id AND revogado_em IS NULL',
            ['u' => $usuarioId, 'id' => $id]
        );
        Logger::info('Exceção de lançamento ' . $id . ' revogada por ' . $usuarioId);
    }

    /** @return list<array<string,mixed>> */
    public function excecoesDoAno(int $ano): array
    {
        if (!$this->temTabela()) {
            return [];
        }

        return $this->db()->fetchAll(
            'SELECT e.*, t.nome AS turma_nome, m.nome AS materia_nome
             FROM lancamento_excecoes e
             LEFT JOIN turmas t ON t.id = e.turma_id
             LEFT JOIN materias m ON m.id = e.materia_id
             WHERE e.ano_letivo = :a
             ORDER BY e.criado_em DESC, e.id DESC',
            ['a' => $ano]
        ) ?: [];
    }

    private function db(): Database
    {
        return $this->db ??= Database::getInstance();
    }

    private function temTabela(): bool
    {
        if (self::$tabelaExiste === null) {
            try {
                self::$tabelaExiste = (bool) $this->db()->fetch("SHOW TABLES LIKE 'lancamento_excecoes'");
            } catch (\Throwable $e) {
                self::$tabelaExiste = false;
            }
        }

        return self::$tabelaExiste;
    }
}
