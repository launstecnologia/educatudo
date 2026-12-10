<?php

namespace Tests\Modulos;

use App\Modulos\Bancario\Catalogo\ContratosBancoDoBrasil;
use PHPUnit\Framework\TestCase;

/**
 * Em produção o container PHP monta só backend/ em /var/www/html.
 * Um contrato fora dessa pasta some no servidor ("OpenAPI oficial não encontrada").
 */
final class BancarioContratoNoBackendTest extends TestCase
{
    public function testContratosOficiaisFicamDentroDoBackend(): void
    {
        $backend = realpath(dirname(__DIR__, 2));
        foreach (['cobrancas', 'pix'] as $produto) {
            $caminho = ContratosBancoDoBrasil::caminho($produto);
            $this->assertFileExists($caminho, $produto);
            $this->assertStringStartsWith($backend . DIRECTORY_SEPARATOR, realpath($caminho), $produto);
            $this->assertNotEmpty(ContratosBancoDoBrasil::documento($produto)['paths'] ?? [], $produto);
        }
    }
}
