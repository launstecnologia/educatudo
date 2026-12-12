<?php

namespace Tests;

use App\Modulos\Fechamento\Services\PrazoLancamentoService;
use PHPUnit\Framework\TestCase;

/**
 * Item 2, volta 5, ajuste 5 (parecer de 11/12/2026): a exceção de prazo dada à matéria-mãe
 * (ex.: Língua Portuguesa) libera também as filhas, onde as notas são lançadas (decisões 8 e 9).
 *
 * Regra geral: a exceção vale para a matéria lançada ou para a mãe dela (materias.pai_id). Uma
 * exceção numa filha vale só para ela. O formulário mostra as filhas, recuadas, abaixo da mãe.
 *
 * Cenário (a): 145, Língua Portuguesa (1) com Gramática (149), Produção de Texto (150) e Leitura e
 * Literatura (151), depois do corte de 2019. Cenário (b): outra família (Ciências 40 → Física 41,
 * Química 42) num período bimestral, e uma matéria sem mãe.
 */
class ExcecaoMateriaMaeTest extends TestCase
{
    private const CORTE = ['data' => '2019-12-20', 'origem' => 'escola', 'padrao' => '', 'fim' => '2019-12-13'];
    private const MAES = [149 => 1, 150 => 1, 151 => 1, 41 => 40, 42 => 40];

    /** @param list<array{t:int,m:int,p:int}> $excecoes */
    private function servico(array $excecoes): PrazoLancamentoService
    {
        return new PrazoLancamentoService(
            null,
            static fn (): array => self::CORTE,
            static function (int $t, int $m, int $a, int $p) use ($excecoes): ?array {
                foreach ($excecoes as $e) {
                    if ($e['t'] === $t && $e['m'] === $m && $e['p'] === $p) {
                        return ['materia_id' => $m, 'ate' => '2030-12-31'];
                    }
                }
                return null;
            },
            static fn (int $materiaId): int => self::MAES[$materiaId] ?? 0
        );
    }

    public function testExcecaoNaMaeLiberaAsFilhas(): void
    {
        $svc = $this->servico([['t' => 145, 'm' => 1, 'p' => 3]]);
        foreach ([149, 150, 151] as $filha) {
            $s = $svc->situacao(145, $filha, 2019, 3, '2020-01-10');
            self::assertTrue($s['aberto'], "filha $filha");
            self::assertSame(1, (int) $s['excecao']['materia_id'], 'a exceção usada é a da mãe');
        }
        self::assertTrue($svc->situacao(145, 1, 2019, 3, '2020-01-10')['aberto'], 'a mãe também');
        self::assertFalse($svc->situacao(146, 149, 2019, 3, '2020-01-10')['aberto'], 'outra turma, não');
        self::assertFalse($svc->situacao(145, 149, 2019, 2, '2020-01-10')['aberto'], 'outro período, não');
    }

    public function testExcecaoNumaFilhaNaoLiberaAsIrmas(): void
    {
        $svc = $this->servico([['t' => 145, 'm' => 149, 'p' => 3]]);
        self::assertTrue($svc->situacao(145, 149, 2019, 3, '2020-01-10')['aberto']);
        self::assertFalse($svc->situacao(145, 150, 2019, 3, '2020-01-10')['aberto'], 'Produção de Texto segue travada');
        self::assertFalse($svc->situacao(145, 1, 2019, 3, '2020-01-10')['aberto'], 'a filha não libera a mãe');
    }

    public function testOutraFamiliaBimestralEMateriaSemMae(): void
    {
        $svc = $this->servico([['t' => 201, 'm' => 40, 'p' => 4]]);
        self::assertTrue($svc->situacao(201, 41, 2027, 4, '2027-12-28')['aberto']);
        self::assertTrue($svc->situacao(201, 42, 2027, 4, '2027-12-28')['aberto']);
        self::assertFalse($svc->situacao(201, 7, 2027, 4, '2027-12-28')['aberto'], 'matéria sem mãe, sem exceção própria');
    }

    /** O formulário lista as filhas recuadas logo abaixo da mãe, e elas valem na conferência ao gravar. */
    public function testFormularioListaAsFilhasAbaixoDaMae(): void
    {
        $porTurma = PrazoLancamentoService::materiasPorTurma(
            [['id' => 145]],
            static fn (): array => [
                ['materia_id' => 1, 'componente_nome' => 'Língua Portuguesa'],
                ['materia_id' => 5, 'componente_nome' => 'Arte'],
                ['materia_id' => 30, 'componente_nome' => 'Matemática'],
            ],
            static fn (int $mae): array => $mae === 1
                ? [['id' => 149, 'nome' => 'Gramática'], ['id' => 151, 'nome' => 'Leitura e Literatura'], ['id' => 150, 'nome' => 'Produção de Texto']]
                : []
        );
        self::assertSame([
            ['id' => 5, 'nome' => 'Arte'],
            ['id' => 1, 'nome' => 'Língua Portuguesa'],
            ['id' => 149, 'nome' => 'Gramática', 'mae_id' => 1],
            ['id' => 151, 'nome' => 'Leitura e Literatura', 'mae_id' => 1],
            ['id' => 150, 'nome' => 'Produção de Texto', 'mae_id' => 1],
            ['id' => 30, 'nome' => 'Matemática'],
        ], $porTurma[145]);
        self::assertTrue(PrazoLancamentoService::materiaDaTurma($porTurma, 145, 150), 'a filha pode receber exceção própria');
    }
}
