<?php

declare(strict_types=1);

use App\Modulos\Fechamento\Services\ImpressaoLoteFechamentoService;
use App\Modulos\ModelosDocumentos\Services\AtaCompletaTurmaService;
use PHPUnit\Framework\TestCase;

/**
 * A ata completa da turma (e a do itinerário) é o modelo de ata do Colag, que está fora do
 * projeto. Nas outras escolas ela não aparece em tela, lote nem editor, e não é emitida:
 * o documento oficial da turma é a Ata de Resultados Finais (consolidado final).
 *
 * Roda em processo separado porque TENANT_SLUG é constante.
 */
final class AtaCompletaSoNoColagTest extends TestCase
{
    /** @runInSeparateProcess @preserveGlobalState disabled */
    public function testEscolaQueNaoEColagNaoTemAAtaCompleta(): void
    {
        define('TENANT_SLUG', 'escola-modelo');

        self::assertFalse(AtaCompletaTurmaService::disponivel());
        self::assertArrayNotHasKey('ata_completa', ImpressaoLoteFechamentoService::documentosDaEscola());
        self::assertArrayHasKey('resultado', ImpressaoLoteFechamentoService::documentosDaEscola());
        self::assertSame(['ficha', 'historico', 'resultado'], ImpressaoLoteFechamentoService::pacoteDaEscola());

        $this->expectException(\RuntimeException::class);
        AtaCompletaTurmaService::exigirDisponivel();
    }

    /** @runInSeparateProcess @preserveGlobalState disabled */
    public function testColagContinuaComAAtaCompleta(): void
    {
        define('TENANT_SLUG', 'colag');

        self::assertTrue(AtaCompletaTurmaService::disponivel());
        self::assertSame(['ficha', 'historico', 'resultado', 'ata_completa'], ImpressaoLoteFechamentoService::pacoteDaEscola());
        AtaCompletaTurmaService::exigirDisponivel();
    }
}
