<?php

namespace Tests;

use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use PHPUnit\Framework\TestCase;

/**
 * Item 0-C (volta, 10/12/2026): componente ativo da matriz sem nota no ano.
 *
 * Regra: todo componente ativo sem nota no ano entra em "Notas incompletas: <componentes>".
 * Ficam fora o componente dispensado e o aluno transferido, "Não compareceu" ou
 * "Deixou de frequentar". A lista sai de uma função só (componentesSemNota), que a
 * pendência da prévia e a contagem do painel leem.
 *
 * O esperado vem do oráculo: teste-0c-2019.csv (aluno de teste 6781, só notas de origem,
 * sem nota em Gramática, Leitura e Literatura e Produção de Texto).
 */
class ComponenteSemNotaFechamentoTest extends TestCase
{
    private string $oraculo;

    protected function setUp(): void
    {
        $dir = Oraculo::dir();
        if ($dir === null) {
            self::markTestSkipped('Oráculo não encontrado (defina EDUCA_ORACULO ou clone educa-especificacoes ao lado).');
        }
        $this->oraculo = $dir;
    }

    /**
     * Roda o oráculo e devolve [componente => NF ou null] e a lista "sem nota em ..." do aviso.
     *
     * @return array{nf:array<string,?float>,sem_nota:list<string>,preliminar:string}
     */
    private function oraculo(string $regra, string $notas): array
    {
        $cmd = sprintf(
            'cd %s && python3 -I oraculo.py --regra %s --notas %s 2>&1',
            escapeshellarg($this->oraculo),
            escapeshellarg($regra),
            escapeshellarg($notas)
        );
        $saida = (string) shell_exec($cmd);
        $nf = [];
        foreach (explode("\n", $saida) as $l) {
            $c = array_map('trim', explode('|', $l));
            if (count($c) < 12 || $c[1] === 'Componente' || str_starts_with($c[1], '---')) {
                continue;
            }
            $v = trim($c[8], '* ');
            $nf[$c[1]] = $v === '—' ? null : (float) str_replace(',', '.', $v);
        }
        $semNota = [];
        if (preg_match('/Notas incompletas: sem nota em ([^.]+)\./u', $saida, $m)) {
            $semNota = array_map('trim', explode(',', $m[1]));
        }
        preg_match('/Preliminar do ano: ([^*]+)\*\*/u', $saida, $p);

        return ['nf' => $nf, 'sem_nota' => $semNota, 'preliminar' => trim($p[1] ?? '')];
    }

    /**
     * Linha da prévia como o fechamento a monta (só as chaves que a regra lê).
     *
     * @param array<string,?float> $nf
     * @param array<string,string> $especialPorComponente
     */
    private function linha(array $nf, array $especialPorComponente = [], bool $transferido = false): array
    {
        $componentes = [];
        foreach ($nf as $nome => $media) {
            $componentes[] = [
                'materia_nome' => $nome,
                'media' => $media,
                'media_final' => $media,
                'situacao_especial' => $especialPorComponente[$nome] ?? null,
            ];
        }

        return ['aluno' => ['transferido' => $transferido], 'componentes' => $componentes];
    }

    /** (a) O caso da 145: o 6781 sem nota nas 3 partes de Língua Portuguesa. */
    public function testAlunoDeTesteDa145SemNotaNasPartes(): void
    {
        $o = $this->oraculo('regra-2019.json', 'teste-0c-2019.csv');
        self::assertSame('Notas incompletas', $o['preliminar']);
        self::assertSame(
            ['Gramática', 'Leitura e Literatura', 'Produção de Texto'],
            $o['sem_nota']
        );

        $faltam = ResultadoHomologacaoService::componentesSemNota($this->linha($o['nf']));
        self::assertSame($o['sem_nota'], $faltam);
    }

    /** (c) Com todas as notas, nada falta (Kamila 2019, oráculo). */
    public function testAlunoComTodasAsNotasNaoTemComponenteSemNota(): void
    {
        $o = $this->oraculo('regra-2019.json', 'kamila-2019.csv');
        self::assertSame([], $o['sem_nota']);
        self::assertNotSame([], $o['nf']);
        self::assertSame([], ResultadoHomologacaoService::componentesSemNota($this->linha($o['nf'])));
    }

    /** (d) Componente dispensado não conta como faltando. */
    public function testComponenteDispensadoNaoEntraNaConta(): void
    {
        $nf = ['História' => 7.0, 'Educação Física' => null, 'Arte' => null];
        $faltam = ResultadoHomologacaoService::componentesSemNota(
            $this->linha($nf, ['Educação Física' => 'dispensado'])
        );
        self::assertSame(['Arte'], $faltam);
    }

    /** Transferido, "Não compareceu" e "Deixou de frequentar" não têm componente faltando. */
    public function testSituacoesSemCalculoNaoTemPendenciaDeComponente(): void
    {
        $nf = ['História' => null, 'Arte' => null];
        self::assertSame([], ResultadoHomologacaoService::componentesSemNota($this->linha($nf, [], true)));
        foreach (['nao_compareceu', 'deixou_de_frequentar', 'transferido'] as $esp) {
            $linha = $this->linha($nf, ['História' => $esp, 'Arte' => $esp]);
            self::assertSame([], ResultadoHomologacaoService::componentesSemNota($linha), $esp);
        }
    }

    /**
     * Matrícula desistente/cancelada/evadida: o mesmo caso de "Deixou de frequentar" (proposta
     * do Lucas na contagem de 10/12, à espera da confirmação do Matheus). Parte coberta pela
     * nota de origem da matéria-mãe também não falta (decisão 9).
     */
    public function testDesistenteEParteCobertaPelaMaeNaoFaltam(): void
    {
        $linha = $this->linha(['História' => null, 'Arte' => null]);
        $linha['situacao'] = 'desistente';
        self::assertSame([], ResultadoHomologacaoService::componentesSemNota($linha));

        $linha = $this->linha(['Língua Portuguesa' => 7.0, 'Gramática' => null, 'Arte' => null]);
        $linha['componentes'][1]['coberta_pela_mae'] = 'Língua Portuguesa';
        self::assertSame(['Arte'], ResultadoHomologacaoService::componentesSemNota($linha));
    }

    /**
     * (b) Escola Modelo (outra escola, outra regra): a Ana Beatriz com todas as notas e depois
     * sem as notas de um componente. O oráculo diz qual falta; a função tem que dizer o mesmo.
     */
    public function testEscolaModeloComUmComponenteVazio(): void
    {
        $orig = $this->oraculo . '/escola-modelo/notas-alunos.csv';
        $linhas = file($orig, FILE_IGNORE_NEW_LINES) ?: [];
        $cab = array_shift($linhas);
        $ana = array_values(array_filter($linhas, static fn ($l) => str_starts_with($l, '01 Ana Beatriz,')));
        self::assertNotSame([], $ana);

        $completa = tempnam(sys_get_temp_dir(), 'em-ana');
        file_put_contents($completa, $cab . "\n" . implode("\n", $ana) . "\n");
        $o = $this->oraculo('escola-modelo/regra-escola-modelo.json', $completa);
        self::assertSame([], $o['sem_nota']);
        self::assertSame([], ResultadoHomologacaoService::componentesSemNota($this->linha($o['nf'])));

        // Tira as notas de Biologia: a linha fica no boletim, sem nenhum valor.
        $semBiologia = array_map(static function (string $l): string {
            $c = str_getcsv($l, ",", "\"", "\\");
            if (($c[1] ?? '') === 'Biologia') {
                return implode(',', [$c[0], $c[1], $c[2], $c[3], '', '', '', '', $c[8] ?? '', $c[9] ?? '']);
            }
            return $l;
        }, $ana);
        $vazia = tempnam(sys_get_temp_dir(), 'em-ana');
        file_put_contents($vazia, $cab . "\n" . implode("\n", $semBiologia) . "\n");
        $o = $this->oraculo('escola-modelo/regra-escola-modelo.json', $vazia);
        self::assertSame('Notas incompletas', $o['preliminar']);
        self::assertSame(['Biologia'], $o['sem_nota']);
        self::assertSame($o['sem_nota'], ResultadoHomologacaoService::componentesSemNota($this->linha($o['nf'])));
        @unlink($completa);
        @unlink($vazia);
    }
}
