<?php

namespace Tests\Modulos;

use App\Modulos\Financeiro\Services\NossoNumeroConvenio;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Mesmo convênio, dois canais: o nosso número usado pela API não sai de novo pelo CNAB, e vice-versa.
 */
final class NossoNumeroConvenioTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite indisponível.');
        }
        $this->pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('CREATE TABLE cnab_carteiras (id INTEGER PRIMARY KEY, convenio TEXT)');
        $this->pdo->exec('CREATE TABLE cnab_titulos (id INTEGER PRIMARY KEY, carteira_id INT, nosso_numero TEXT)');
        $this->pdo->exec('CREATE TABLE bancario_titulos (id INTEGER PRIMARY KEY, ambiente TEXT, nosso_numero TEXT)');
        // Convênio com formatação diferente nos dois cadastros.
        $this->pdo->exec("INSERT INTO cnab_carteiras VALUES (1, '3.128.557'), (2, '1234567')");
        $this->pdo->exec("INSERT INTO cnab_titulos VALUES (1, 1, '9000000001'), (2, 2, '9000000002')");
        $this->pdo->exec("INSERT INTO bancario_titulos VALUES (1, 'producao', '00031285579000000002'), (2, 'sandbox', '00031285579000000003')");
    }

    public function testEnxergaOsDoisCanaisNoMesmoConvenio(): void
    {
        $uso = new NossoNumeroConvenio($this->pdo);
        $this->assertSame('cnab', $uso->emUso('3128557', 9000000001));
        $this->assertSame('api', $uso->emUso('03128557', 9000000002));
        $this->assertNull($uso->emUso('3128557', 9000000003), 'título de sandbox não ocupa o convênio real');
        $this->assertNull($uso->emUso('1234567', 9000000001), 'outro convênio é outra numeração');
        $this->assertNull($uso->emUso('3128557', 9000000001, 'cnab'));
        $this->assertSame('cnab', $uso->emUso('1234567', 9000000002, 'api'));
    }

    public function testCnabPulaNumeroQueAApiJaUsou(): void
    {
        $sequencia = 9000000002;
        $reservados = [];
        $numero = (new NossoNumeroConvenio($this->pdo))->proximoLivre('3128557', 'cnab', function () use (&$sequencia, &$reservados): int {
            $reservados[] = $sequencia;
            return $sequencia++;
        });
        $this->assertSame(9000000003, $numero);
        $this->assertSame([9000000002, 9000000003], $reservados);
    }

    public function testSequenciaTodaOcupadaParaComMensagem(): void
    {
        $this->expectException(\RuntimeException::class);
        (new NossoNumeroConvenio($this->pdo))->proximoLivre('3128557', 'cnab', static fn (): int => 9000000002, 5);
    }
}
