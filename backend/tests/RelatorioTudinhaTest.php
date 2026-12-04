<?php

use App\Modulos\Provas\Services\Assistente\RelatorioTudinha;
use App\Painel\Admin\Services\RelatorioCompletoArquivo;
use PHPUnit\Framework\TestCase;

final class RelatorioTudinhaTest extends TestCase
{
    public function testExportaIndicadoresDetalhesEMedias(): void
    {
        $r = RelatorioTudinha::montar(['ano_letivo'=>['ano'=>2026], 'turma'=>['nome'=>'6º A'],
            'fonte'=>'Fechamento', 'indicadores'=>['Aprovados'=>17], 'colunas'=>['Aluno','Situação'],
            'linhas'=>[['Vitória','Aprovada']], 'medias'=>[['materia_nome'=>'Arte','media'=>6.83,'total'=>20]]]);
        self::assertSame(['Aprovados','17'], $r['abas'][0]['linhas'][2]);
        self::assertSame(['Arte','6.83',20], $r['abas'][2]['linhas'][0]);
        $gerador = new RelatorioCompletoArquivo();
        self::assertStringStartsWith('%PDF', $gerador->pdf($r));
        self::assertStringStartsWith('PK', $gerador->excel($r));
    }
}
