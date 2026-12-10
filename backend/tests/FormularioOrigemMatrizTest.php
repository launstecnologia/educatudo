<?php

namespace Tests;

use App\Modulos\VidaEscolar\Models\VidaEscolar;
use App\Modulos\VidaEscolar\Services\VidaEscolarService;
use PHPUnit\Framework\TestCase;

/**
 * Item 0-C (volta, 10/12/2026): o formulário "Chegou no meio do ano" segue a matriz da turma,
 * com a matéria-mãe antes das partes. Antes, ele mostrava as linhas do boletim, que juntam as
 * partes na área: na 145 aparecia só "Língua Portuguesa", sem Gramática, Leitura e Produção.
 */
class FormularioOrigemMatrizTest extends TestCase
{
    public function testMatrizComPartesMostraAMaeEAsPartes(): void
    {
        $matriz = [
            ['materia_id' => 11, 'componente_nome' => 'História'],
            ['materia_id' => 21, 'componente_nome' => 'Gramática'],
            ['materia_id' => 22, 'componente_nome' => 'Leitura e Literatura'],
            ['materia_id' => 23, 'componente_nome' => 'Produção de Texto'],
            ['materia_id' => 12, 'componente_nome' => 'Matemática'],
        ];
        $linhas = VidaEscolarService::linhasComMaes($matriz, [21 => 20, 22 => 20, 23 => 20], [20 => 'Língua Portuguesa']);

        self::assertSame(
            ['História', 'Língua Portuguesa', 'Gramática', 'Leitura e Literatura', 'Produção de Texto', 'Matemática'],
            array_column($linhas, 'nome')
        );
        self::assertTrue($linhas[1]['mae']);
        self::assertSame(20, $linhas[1]['id']);
        self::assertSame([20, 20, 20], array_column(array_slice($linhas, 2, 3), 'pai'));
    }

    /** Escola sem partes (Escola Modelo): a lista é a matriz, sem nenhuma mãe. */
    public function testMatrizSemPartesFicaComoEsta(): void
    {
        $matriz = [
            ['materia_id' => 101, 'componente_nome' => 'Biologia'],
            ['materia_id' => 102, 'componente_nome' => 'Educação Física'],
        ];
        $linhas = VidaEscolarService::linhasComMaes($matriz, [], []);
        self::assertSame(['Biologia', 'Educação Física'], array_column($linhas, 'nome'));
        self::assertSame([false, false], array_column($linhas, 'mae'));
    }

    /**
     * Na tela da 145 o formulário ainda mostrava só "Língua Portuguesa": a matriz era lida
     * pelos componentes oficiais, que já juntam as partes na mãe. O formulário lê a matriz
     * sem esse agrupamento, com o pai_id do cadastro.
     */
    public function testFormularioLeAMatrizSemAgruparAsPartes(): void
    {
        $model = $this->createMock(VidaEscolar::class);
        $model->method('componentesDaMatrizComPartes')->with(145)->willReturn([
            ['materia_id' => 21, 'componente_nome' => 'Gramática', 'pai_id' => 20, 'pai_nome' => 'Língua Portuguesa'],
            ['materia_id' => 22, 'componente_nome' => 'Leitura e Literatura', 'pai_id' => 20, 'pai_nome' => 'Língua Portuguesa'],
            ['materia_id' => 23, 'componente_nome' => 'Produção de Texto', 'pai_id' => 20, 'pai_nome' => 'Língua Portuguesa'],
            ['materia_id' => 12, 'componente_nome' => 'Matemática', 'pai_id' => 0, 'pai_nome' => ''],
        ]);
        $ref = new \ReflectionClass(VidaEscolarService::class);
        $svc = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('model')->setValue($svc, $model);
        $linhas = $svc->componentesDoFormularioDeOrigem(145);

        self::assertSame(
            ['Língua Portuguesa', 'Gramática', 'Leitura e Literatura', 'Produção de Texto', 'Matemática'],
            array_column($linhas, 'nome')
        );
        self::assertSame([true, false, false, false, false], array_column($linhas, 'mae'));
    }
}
