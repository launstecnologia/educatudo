<?php

namespace Tests;

use App\Modulos\ModelosDocumentos\Services\HistoricoEscolarService;
use PHPUnit\Framework\TestCase;

/**
 * Parecer do Item 1, ponto 6: o histórico imprime a nota final e a situação do fechamento
 * (ResultadoHomologacaoService::payloadAluno), como a ficha. Não refaz a conta pelas colunas
 * do boletim gerado, que ignorava a recuperação dos períodos e a RF.
 */
class HistoricoNotaDoFechamentoTest extends TestCase
{
    /** (a) Kamila 2019, turma aberta, conselho "aprovado pelo conselho": 16 notas do oráculo. */
    public function testKamilaAnoAbertoImprimeANotaFinalDoFechamento(): void
    {
        $oraculo = Oraculo::dir();
        if ($oraculo === null || !is_file($oraculo . '/kamila-2019.csv')) {
            $this->markTestSkipped('oráculo da Kamila não encontrado');
        }
        $esperado = $this->oraculoKamila($oraculo);
        $this->assertCount(16, $esperado);
        $this->assertSame('7,20', $esperado['História']['nf'], 'rascunho v1 mostrou 5,9');

        $componentes = [];
        foreach ($esperado as $nome => $e) {
            $componentes[] = [
                'materia_id' => count($componentes) + 1,
                'materia_nome' => $nome,
                'media' => (float) str_replace(',', '.', $e['ma']),
                'media_final' => (float) str_replace(',', '.', $e['nf']),
                'situacao' => $e['codigo'],
                'carga_horaria' => 80,
            ];
        }
        $itens = HistoricoEscolarService::itensDoFechamento([
            '_homologado' => false,
            'situacao' => 'aprovado_conselho',
            'componentes' => $componentes,
        ], '2019', '2º Ano EM', 1);

        $this->assertCount(16, $itens);
        foreach ($itens as $item) {
            $nf = (float) str_replace(',', '.', $esperado[$item['componente']]['nf']);
            $this->assertSame(number_format($nf, 1, ',', '.'), $item['resultado_valor'], $item['componente']);
            $this->assertSame('Cursando', $item['_resultado_ano'], 'sem homologação, o ano fica Cursando');
            $this->assertSame('2019', $item['ano_letivo']);
            $this->assertSame(80, $item['carga_horaria']);
        }
    }

    /** (b) Bimestral homologado com RF que sobe a nota: a NF do snapshot, resultado oficial. */
    public function testBimestralHomologadoComRf(): void
    {
        $itens = HistoricoEscolarService::itensDoFechamento([
            '_homologado' => true,
            'status' => 'homologado',
            'situacao' => 'aprovado_conselho',
            'componentes' => [
                ['materia_id' => 7, 'materia_nome' => 'Ciências', 'media' => 5.2, 'media_final' => 6.1, 'situacao' => 'aprovado_recuperacao', 'frequencia_percentual' => 91.5],
                ['materia_id' => 8, 'materia_nome' => 'Inglês', 'media' => 5.4, 'media_final' => 5.4, 'situacao' => 'aprovado_conselho'],
                ['materia_id' => 0, 'materia_nome' => '', 'media_final' => 9.0],
            ],
        ], '2025', '8º Ano', 2);

        $this->assertSame(['Ciências', 'Inglês'], array_column($itens, 'componente'));
        $this->assertSame('6,10', $itens[0]['resultado_valor']);
        $this->assertSame('5,40', $itens[1]['resultado_valor']);
        $this->assertSame(91.5, $itens[0]['frequencia_percentual']);
        $this->assertSame('Aprovado', $itens[0]['_resultado_ano'], 'conselho: nome oficial');
    }

    /** @return array<string,array{ma:string,nf:string,codigo:string}> */
    private function oraculoKamila(string $dir): array
    {
        $cmd = ['python3', '-I', $dir . '/oraculo.py', '--regra', $dir . '/regra-2019.json',
            '--notas', $dir . '/kamila-2019.csv', '--conselho', $dir . '/conselho-kamila-2019.csv'];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir);
        $this->assertIsResource($proc);
        $md = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($proc));
        $codigos = [
            'Aprovado' => 'aprovado',
            'Aprovado após recuperação' => 'aprovado_recuperacao',
        ];
        $out = [];
        foreach (explode("\n", $md) as $linha) {
            $c = array_map('trim', explode('|', $linha));
            if (count($c) < 12 || $c[1] === 'Componente' || str_starts_with($c[1], '---')) {
                continue;
            }
            $situacao = $c[11];
            $codigo = str_starts_with($situacao, 'Aprovado pelo Conselho') ? 'aprovado_conselho' : ($codigos[$situacao] ?? 'reprovado_rendimento');
            $out[$c[1]] = ['ma' => $c[5], 'nf' => trim($c[8], '*'), 'codigo' => $codigo];
        }

        return $out;
    }
}
