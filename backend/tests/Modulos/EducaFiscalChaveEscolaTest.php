<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\FocusRevendaConfig;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Chave do cofre fiscal derivada da MASTER_ENCRYPTION_KEY, uma por escola.
 */
final class EducaFiscalChaveEscolaTest extends TestCase
{
    private const MESTRA = 'chave-mestra-de-teste-0123456789';

    protected function tearDown(): void
    {
        putenv('FISCAL_ENCRYPTION_KEY');
        unset($_ENV['FISCAL_ENCRYPTION_KEY']);
    }

    public function testCadaEscolaTemSuaChaveEDeterministica(): void
    {
        $a = CofreFiscal::chaveDaEscola('escola-a', self::MESTRA);
        $this->assertSame(32, strlen($a));
        $this->assertSame($a, CofreFiscal::chaveDaEscola('escola-a', self::MESTRA), 'Mesma escola, mesma chave (web e cron).');
        $this->assertNotSame($a, CofreFiscal::chaveDaEscola('escola-b', self::MESTRA));
        $this->assertNotSame($a, CofreFiscal::chaveDaEscola('escola-a', self::MESTRA . 'x'));
        $this->assertNotSame(self::MESTRA, $a);
    }

    public function testEscolaNaoAbreSegredoDeOutraMesmoComOMesmoCarimbo(): void
    {
        $cofreA = new CofreFiscal(['v2' => CofreFiscal::chaveDaEscola('escola-a', self::MESTRA)], 'v2');
        $cofreB = new CofreFiscal(['v2' => CofreFiscal::chaveDaEscola('escola-b', self::MESTRA)], 'v2');
        $aad = CofreFiscal::aad('escola-a', 1, 'homologacao', 'token');
        $pacote = $cofreA->cifrar('token-da-escola-a', $aad);

        $this->assertSame('token-da-escola-a', $cofreA->decifrar($pacote, $aad));
        try {
            $cofreB->decifrar($pacote, $aad);
            $this->fail('Escola B abriu o segredo da escola A.');
        } catch (FiscalException $e) {
            $this->assertSame('cofre_adulterado', $e->codigo);
        }
    }

    public function testDoAmbienteUsaChaveDerivadaEAbreSegredoLegadoV1(): void
    {
        $legado = new CofreFiscal(['v1' => 'chave-fiscal-antiga'], 'v1');
        $aad = CofreFiscal::aad('escola-a', 1, 'producao', 'token');
        $antigo = $legado->cifrar('token-antigo', $aad);

        putenv('FISCAL_ENCRYPTION_KEY=chave-fiscal-antiga');
        $cofre = CofreFiscal::doAmbiente('escola-a');
        $this->assertSame('token-antigo', $cofre->decifrar($antigo, $aad), 'Segredo v1 continua legível.');
        $novo = $cofre->cifrar('token-novo', $aad);
        $this->assertSame('v2', $novo['key_id'], 'Gravações novas usam a chave da escola.');

        putenv('FISCAL_ENCRYPTION_KEY');
        $semLegada = CofreFiscal::doAmbiente('escola-a');
        $this->assertSame('token-novo', $semLegada->decifrar($novo, $aad), 'v2 não depende de FISCAL_ENCRYPTION_KEY.');
        $this->assertNotSame(
            'token-novo',
            (static function () use ($novo, $aad) {
                try {
                    return CofreFiscal::doAmbiente('escola-b')->decifrar($novo, $aad);
                } catch (FiscalException) {
                    return null;
                }
            })()
        );
    }

    public function testEscolaVaziaRecusada(): void
    {
        $this->expectException(FiscalException::class);
        CofreFiscal::chaveDaEscola('', self::MESTRA);
    }

    public function testTokenDeRevendaSemTabelaVoltaVazioSemQuebrar(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $this->assertSame('', FocusRevendaConfig::token($pdo));
        $estado = FocusRevendaConfig::estado($pdo);
        $this->assertFalse($estado['tabela']);
        $this->assertFalse($estado['configurado']);
    }
}
