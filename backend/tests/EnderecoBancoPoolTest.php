<?php

use App\Core\Database;
use PHPUnit\Framework\TestCase;

/**
 * Pool de conexões (ProxySQL): uma função só decide o endereço do MySQL
 * para o master, as escolas e os crons.
 */
class EnderecoBancoPoolTest extends TestCase
{
    private array $antes = [];

    protected function setUp(): void
    {
        foreach (['DB_HOST', 'DB_PORT', 'DB_POOL_HOST', 'DB_POOL_PORT', 'DB_POOL_ORIGENS'] as $k) {
            $this->antes[$k] = getenv($k);
            putenv($k);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->antes as $k => $v) {
            putenv($v === false ? $k : "$k=$v");
        }
    }

    private function semEnvDoArquivo(): void
    {
        $cfg = Database::getConfigFromEnv();
        if (($cfg['host'] ?? '') !== '' && getenv('DB_HOST') === false && ($cfg['host'] ?? '') !== '10.0.3.202') {
            $this->markTestSkipped('O .env local define DB_HOST; o teste usa as variáveis de ambiente.');
        }
    }

    public function testSemPoolNadaMuda(): void
    {
        putenv('DB_HOST=10.0.3.202');
        $this->semEnvDoArquivo();
        $this->assertSame(['10.0.3.202', 3306], Database::enderecoDeConexao('10.0.3.202', 3306));
    }

    public function testComPoolOMysqlPrincipalVaiPeloProxysql(): void
    {
        putenv('DB_HOST=10.0.3.202');
        putenv('DB_POOL_HOST=proxysql');
        $this->semEnvDoArquivo();
        // Master (DB_HOST) e escola gravada com o mesmo host: os dois passam pelo pool.
        $this->assertSame(['proxysql', 6033], Database::enderecoDeConexao('10.0.3.202', 3306));
    }

    public function testOutroHostOuOutraPortaSegueDireto(): void
    {
        putenv('DB_HOST=10.0.3.202');
        putenv('DB_POOL_HOST=proxysql');
        putenv('DB_POOL_PORT=6034');
        $this->semEnvDoArquivo();
        $this->assertSame(['10.9.9.9', 3306], Database::enderecoDeConexao('10.9.9.9', 3306));
        $this->assertSame(['10.0.3.202', 3307], Database::enderecoDeConexao('10.0.3.202', 3307));
        $this->assertSame(['proxysql', 6034], Database::enderecoDeConexao('10.0.3.202', 3306));
    }

    public function testOrigensExtrasDoPool(): void
    {
        putenv('DB_HOST=10.0.3.202');
        putenv('DB_POOL_HOST=proxysql');
        putenv('DB_POOL_ORIGENS=mysql.interno, 10.0.3.50');
        $this->semEnvDoArquivo();
        $this->assertSame(['proxysql', 6033], Database::enderecoDeConexao('10.0.3.50', 3306));
        $this->assertSame(['proxysql', 6033], Database::enderecoDeConexao('mysql.interno', 3306));
    }

    /** Varredura: os caminhos que abrem conexão em toda página e nos crons usam a mesma função. */
    public function testConexoesDoDiaADiaUsamAFuncaoUnica(): void
    {
        $base = dirname(__DIR__) . '/app/Core/';
        $esperado = [
            'Database.php' => 2,                 // master (bootstrap) e instância única
            'DatabaseManager.php' => 1,          // escolas
            'MasterTenantConnection.php' => 1,   // master lendo escola
            'cron_multi_tenant_helper.php' => 1, // crons
        ];
        foreach ($esperado as $arq => $min) {
            $codigo = (string) file_get_contents($base . $arq);
            $usos = substr_count($codigo, 'enderecoDeConexao(') - ($arq === 'Database.php' ? 1 : 0);
            $this->assertGreaterThanOrEqual($min, $usos, "$arq não passa pela função única de endereço do banco");
        }
    }
}
