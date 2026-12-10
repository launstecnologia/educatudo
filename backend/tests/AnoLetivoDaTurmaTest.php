<?php

namespace Tests;

use App\Modulos\Fechamento\Services\AnoLetivoDaTurma;
use PHPUnit\Framework\TestCase;

/**
 * Link "Ficha Individual" do prontuário (e boletim oficial, ata, documentos) sem ano_letivo:
 * o controller caía no ano corrente e a turma de 2019 dava "Não foi possível montar a ficha".
 * Regra: ano informado na URL vale; sem ele, o ano da turma; sem turma, o ano corrente.
 */
class AnoLetivoDaTurmaTest extends TestCase
{
    /** (a) Kamila, turma 145 (2019), link sem ano: usa 2019, não 2026. */
    public function testSemAnoNaUrlUsaOAnoDaTurma(): void
    {
        $this->assertSame(2019, AnoLetivoDaTurma::escolher(null, 2019, 2026));
        $this->assertSame(2019, AnoLetivoDaTurma::escolher('', 2019, 2026));
    }

    /** (b) Ano informado vale (outro ano, turma de 2020); sem turma, ano corrente. */
    public function testAnoInformadoValeESemTurmaUsaOAtual(): void
    {
        $this->assertSame(2024, AnoLetivoDaTurma::escolher('2024', 2020, 2026));
        $this->assertSame(2026, AnoLetivoDaTurma::escolher(null, null, 2026));
        $this->assertSame(2026, AnoLetivoDaTurma::escolher('0', 0, 2026));
    }
}
