<?php

use App\Dominio\Escola\Services\UnidadeContextoRegras;
use PHPUnit\Framework\TestCase;

final class UnidadeContextoRegrasTest extends TestCase
{
    /** @return list<array{id:int,nome:string}> */
    private function escolas(): array
    {
        return [
            ['id' => 1, 'nome' => 'Boa Viagem'],
            ['id' => 2, 'nome' => 'Paiva'],
        ];
    }

    public function testEscolaComUmaUnidadeNaoFiltra(): void
    {
        $estado = UnidadeContextoRegras::resolver(
            [['id' => 1, 'nome' => 'Matriz']],
            [1],
            'coordenador',
            2
        );

        $this->assertFalse($estado['mostrar']);
        $this->assertFalse($estado['varias']);
        $this->assertNull($estado['ids_filtro']);
        $this->assertSame(0, $estado['ativa']);
    }

    public function testDiretorVeTodasEPodeMarcarUma(): void
    {
        $todas = UnidadeContextoRegras::resolver($this->escolas(), [1], 'diretor', 0);
        $this->assertTrue($todas['mostrar']);
        $this->assertTrue($todas['todas']);
        $this->assertNull($todas['ids_filtro']);

        $uma = UnidadeContextoRegras::resolver($this->escolas(), [], 'dev', 2);
        $this->assertSame(2, $uma['ativa']);
        $this->assertSame([2], $uma['ids_filtro']);
        $this->assertFalse($uma['todas']);
    }

    public function testCoordenadorSemMarcaVeAEscolaInteira(): void
    {
        $estado = UnidadeContextoRegras::resolver($this->escolas(), [], 'coordenador', 0);

        $this->assertTrue($estado['mostrar']);
        $this->assertNull($estado['ids_filtro']);
        $this->assertCount(2, $estado['opcoes']);
    }

    public function testCoordenadorDeUmaUnidadeNaoTroca(): void
    {
        $estado = UnidadeContextoRegras::resolver($this->escolas(), [2], 'secretaria', 1);

        $this->assertFalse($estado['mostrar']);
        $this->assertSame(2, $estado['fixa']);
        $this->assertSame(2, $estado['ativa']);
        $this->assertSame([2], $estado['ids_filtro']);
    }

    public function testCoordenadorDeDuasEmTresVeSoAsSuas(): void
    {
        $escolas = [
            ['id' => 1, 'nome' => 'Boa Viagem'],
            ['id' => 2, 'nome' => 'Paiva'],
            ['id' => 3, 'nome' => 'Centro'],
        ];
        $todas = UnidadeContextoRegras::resolver($escolas, [1, 2], 'coordenador', 0);
        $this->assertSame([1, 2], $todas['ids_filtro']);
        $this->assertTrue($todas['mostrar']);
        $this->assertSame([1, 2], array_column($todas['opcoes'], 'id'));

        $paiva = UnidadeContextoRegras::resolver($escolas, [1, 2], 'coordenador', 2);
        $this->assertSame([2], $paiva['ids_filtro']);
        $this->assertSame([1, 2], $paiva['ids_acesso']);

        $centro = UnidadeContextoRegras::resolver($escolas, [1, 2], 'coordenador', 3);
        $this->assertSame([1, 2], $centro['ids_filtro']);
        $this->assertSame(0, $centro['ativa']);
    }

    public function testGravarNaoEscalaQuemEstaPreso(): void
    {
        $this->assertSame([], UnidadeContextoRegras::unidadesParaGravar('diretor', [1], null, [1, 2]));
        $this->assertSame([1], UnidadeContextoRegras::unidadesParaGravar('coordenador', [1], null, [1, 2]));
        $this->assertSame([], UnidadeContextoRegras::unidadesParaGravar('coordenador', [], null, [1, 2]));
        $this->assertSame([2], UnidadeContextoRegras::unidadesParaGravar('coordenador', [1, 9], [2], [1, 2]));
        $this->assertSame([1, 2], UnidadeContextoRegras::unidadesParaGravar('secretaria', [], [1, 2], [1, 2, 3]));
    }

    public function testUnidadeDaTurmaRespeitaQuemPodeVer(): void
    {
        $this->assertSame(1, UnidadeContextoRegras::unidadeParaTurma([1], null, 0, 0, 0, 0));
        $this->assertSame(2, UnidadeContextoRegras::unidadeParaTurma([1, 2], [2], 2, 2, 1, 0));
        $this->assertSame(1, UnidadeContextoRegras::unidadeParaTurma([1, 2], null, 0, 0, 1, 2));
        $this->assertSame(2, UnidadeContextoRegras::unidadeParaTurma([1, 2], null, 0, 0, 0, 2));
        $this->assertSame(0, UnidadeContextoRegras::unidadeParaTurma([1, 2], null, 0, 0, 0, 0));
    }

    public function testFragmento(): void
    {
        $this->assertSame('', UnidadeContextoRegras::fragmento(null, 't', 'uc')['sql']);
        $this->assertSame('1=0', UnidadeContextoRegras::fragmento([], 't', 'uc')['sql']);
        $frag = UnidadeContextoRegras::fragmento([2, 2, 0, 4], 't', 'uc');
        $this->assertSame('t.unidade_id IN (:uc_0, :uc_1)', $frag['sql']);
        $this->assertSame(['uc_0' => 2, 'uc_1' => 4], $frag['params']);
        $this->assertSame('', UnidadeContextoRegras::fragmento([1], 't;drop', 'uc')['sql']);
    }
}
