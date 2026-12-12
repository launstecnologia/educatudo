<?php

namespace App\Modulos\Fechamento\Services;

/**
 * Decisão 30 (Item 2, volta 5): o status do período por matéria, numa fonte só.
 *
 * O nome de cada matéria no período é o mesmo que o fechamento mostra (decisão 23):
 * chaveNoPeriodo() da situação calculada e rotuloDoResultado() com os nomes da regra.
 * Quem lê daqui:
 * - a peça "Situação" de um período no boletim (coluna), na ficha, no app e no boletim gerado;
 * - o campo "Situação no período" do Layout de documentos ({{situacao_periodo_html}}).
 *
 * Só leitura: usa ResultadoHomologacaoService::previewAluno, não grava nada.
 */
class SituacaoNoPeriodo
{
    public const CAMPO = 'situacao_periodo_html';

    /** @var array<string, array<string, array{materia_id:int,materia_nome:string,chave:string,nome:string}>> */
    private array $cache = [];
    private ?ResultadoHomologacaoService $fechamento;

    public function __construct(?ResultadoHomologacaoService $fechamento = null)
    {
        $this->fechamento = $fechamento;
    }

    /**
     * A regra, sem banco: das matérias de uma linha do fechamento, o nome de cada uma no período.
     * Matéria sem resultado no período (sem nota, coberta pela mãe, pendência) fica de fora.
     *
     * @param array<string,mixed> $linha linha de ResultadoHomologacaoService (componentes, regra)
     * @return array<string, array{materia_id:int,materia_nome:string,chave:string,nome:string}> chave = id ou nome
     */
    public static function daLinha(array $linha, string $tipo, int $numero): array
    {
        $regra = is_array($linha['regra'] ?? null) ? $linha['regra'] : null;
        $out = [];
        foreach ((array) ($linha['componentes'] ?? []) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $codigo = (string) ($c['situacao'] ?? '');
            $chave = ResultadoHomologacaoService::chaveNoPeriodo($codigo, $tipo, $numero);
            if ($chave === null) {
                continue;
            }
            $id = (int) ($c['materia_id'] ?? 0);
            $nome = trim((string) ($c['materia_nome'] ?? ''));
            $item = [
                'materia_id' => $id,
                'materia_nome' => $nome,
                'chave' => $chave,
                'nome' => ResultadoHomologacaoService::rotuloDoResultado($codigo, (string) ($c['rotulo'] ?? ''), $tipo, $numero, $regra),
            ];
            if ($id > 0) {
                $out['id:' . $id] = $item;
            }
            if ($nome !== '') {
                $out['nome:' . mb_strtolower($nome, 'UTF-8')] = $item;
            }
        }

        return $out;
    }

    /** O item de uma matéria (por id ou, sem id, pelo nome). @param array<string,array<string,mixed>> $situacoes */
    public static function daMateria(array $situacoes, int $materiaId, string $materiaNome = ''): ?array
    {
        if ($materiaId > 0 && isset($situacoes['id:' . $materiaId])) {
            return $situacoes['id:' . $materiaId];
        }
        $nome = mb_strtolower(trim($materiaNome), 'UTF-8');

        return $nome !== '' ? ($situacoes['nome:' . $nome] ?? null) : null;
    }

    /**
     * O campo "Situação no período": para o período, as matérias abaixo da média e as que atingiram
     * a média após recuperação, com os nomes da regra. Sem nenhuma das duas, uma linha dizendo isso.
     *
     * @param array<int, array{nome:string, situacoes:array<string,array<string,mixed>>}> $periodos número => nome do período e situações
     * @return list<string>
     */
    public static function linhasDoCampo(array $periodos): array
    {
        $out = [];
        foreach ($periodos as $p) {
            $grupos = ['abaixo_media_periodo' => [], 'atingiu_media_apos_recuperacao' => []];
            $nomes = [];
            $vistas = [];
            foreach ((array) ($p['situacoes'] ?? []) as $item) {
                $materia = (string) ($item['materia_nome'] ?? '');
                $chave = (string) ($item['chave'] ?? '');
                if ($materia === '' || isset($vistas[$materia]) || !isset($grupos[$chave])) {
                    $vistas[$materia] = true;
                    continue;
                }
                $vistas[$materia] = true;
                $grupos[$chave][] = $materia;
                $nomes[$chave] = (string) ($item['nome'] ?? '');
            }
            if ($vistas === []) {
                continue;
            }
            $partes = [];
            foreach ($grupos as $chave => $materias) {
                if ($materias !== []) {
                    $partes[] = $nomes[$chave] . ': ' . implode(', ', $materias) . '.';
                }
            }
            $out[] = (string) $p['nome'] . ' · ' . ($partes === [] ? 'todas as matérias atingiram a média no período.' : implode(' ', $partes));
        }

        return $out;
    }

    /** O HTML do campo, para o documento. @param list<string> $linhas */
    public static function htmlDoCampo(array $linhas): string
    {
        if ($linhas === []) {
            return '';
        }
        $html = '<div class="situacao-periodo">';
        foreach ($linhas as $l) {
            $html .= '<p style="margin:2px 0">' . htmlspecialchars($l, ENT_QUOTES, 'UTF-8') . '</p>';
        }

        return $html . '</div>';
    }

    /**
     * As situações de um aluno no período, pelo cálculo do fechamento (com cache por chamada).
     *
     * @return array<string, array{materia_id:int,materia_nome:string,chave:string,nome:string}>
     */
    public function doAluno(int $alunoId, int $turmaId, int $ano, string $tipo, int $numero): array
    {
        if ($alunoId <= 0 || $turmaId <= 0 || $ano <= 0 || $numero <= 0 || $tipo === 'ano') {
            return [];
        }
        $k = implode('|', [$alunoId, $turmaId, $ano, $tipo, $numero]);
        if (!isset($this->cache[$k])) {
            try {
                $this->fechamento ??= new ResultadoHomologacaoService();
                $linha = $this->fechamento->previewAluno($turmaId, $ano, $tipo, $numero, $alunoId);
                $this->cache[$k] = is_array($linha) ? self::daLinha($linha, $tipo, $numero) : [];
            } catch (\Throwable $e) {
                $this->cache[$k] = [];
            }
        }

        return $this->cache[$k];
    }

    /**
     * Os períodos de um aluno no ano, para o campo do documento: só os que já têm resultado.
     * $soPeriodo > 0 limita ao período do documento.
     *
     * @return list<string>
     */
    public function linhasDoAluno(int $alunoId, int $turmaId, int $ano, int $soPeriodo = 0): array
    {
        $info = \App\Core\PeriodoLetivo::doAno($ano);
        $tipo = (string) ($info['tipo'] ?? 'bimestre');
        $periodos = [];
        foreach ((array) ($info['rotulos'] ?? []) as $n => $rotulo) {
            $n = (int) $n;
            if ($soPeriodo > 0 && $n !== $soPeriodo) {
                continue;
            }
            $situacoes = $this->doAluno($alunoId, $turmaId, $ano, $tipo, $n);
            if ($situacoes !== []) {
                $periodos[$n] = ['nome' => (string) $rotulo, 'situacoes' => $situacoes];
            }
        }

        return self::linhasDoCampo($periodos);
    }
}
