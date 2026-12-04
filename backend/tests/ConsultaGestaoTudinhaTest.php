<?php

use App\Modulos\Provas\Services\Assistente\ConsultaGestao;
use PHPUnit\Framework\TestCase;

final class ConsultaGestaoTudinhaTest extends TestCase
{
    public function testHomologacaoAlteraSoFinalAnual(): void
    {
        $q = ['colunas'=>[
            ['nome'=>'MF','codigo'=>'b1','layout_group'=>'b1'],
            ['nome'=>'MF','codigo'=>'fim','layout_group'=>'final'],
        ],'linhas'=>[['materia_id'=>21,'notas'=>['fim'=>2,'b1'=>3]]]];
        $oficial = ['turma_id'=>1,'rotulo'=>'Reprovado','frequencia_percentual'=>null];
        foreach ([4,0,null] as $valor) {
            $r = ConsultaGestao::conciliar($q,$oficial,[['materia_id'=>21,'media_final'=>$valor]]);
            self::assertSame($valor === null ? null : (float)$valor,$r['linhas'][0]['notas']['fim']);
            self::assertSame(3,$r['linhas'][0]['notas']['b1']);
            self::assertNull($r['homologacao']['frequencia_percentual']);
        }
    }

    public function testTurmasHomonimasERecuperacao(): void
    {
        $dados = [];
        foreach (['aprovado','aprovado_recuperacao','reprovado_rendimento','transferido'] as $i=>$s) {
            $dados[] = ['turma_id'=>$i%2,'nome'=>'6º A','rotulo'=>$s,'situacao'=>$s];
        }
        $escola = ConsultaGestao::resumir($dados,false,'todos');
        self::assertCount(2,$escola['linhas']);
        self::assertSame(2,$escola['indicadores']['Aprovados']);
        self::assertSame(1,$escola['indicadores']['Após recuperação']);
        self::assertSame(1,$escola['indicadores']['Outros']);
        self::assertSame('50,0%',$escola['indicadores']['Taxa de aprovação']);
        self::assertCount(1,ConsultaGestao::resumir($dados,true,'recuperacao')['linhas']);
        self::assertCount(1,ConsultaGestao::resumir($dados,true,'reprovados')['linhas']);
    }

    public function testAgrupaHorariosSemPerderPendencias(): void
    {
        $a = ['turma_id'=>1,'professor_id'=>2,'materia_id'=>3,'aulas_previstas'=>10,'minutos_previstos'=>500,'aulas_ministradas'=>5,'pendentes_vencidas'=>3,'situacao'=>'atraso'];
        $r = ConsultaGestao::diarios([$a,$a,['professor_id'=>4]+$a]);
        self::assertCount(2,$r);
        self::assertSame(6,$r[0]['pendentes_vencidas']);
        self::assertSame(1000,$r[0]['minutos_previstos']);
        self::assertEquals(50,$r[0]['percentual']);
        self::assertFalse(ConsultaGestao::permite([], 'alunos'));
    }
}
