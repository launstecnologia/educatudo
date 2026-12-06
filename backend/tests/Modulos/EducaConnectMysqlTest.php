<?php

use App\Core\MysqlProvisioningService as Migrations;
use App\Modulos\EducaConnect\Services\RecepcaoService;
use PHPUnit\Framework\TestCase;

final class EducaConnectMysqlTest extends TestCase
{
    public function testDuasEscolasComMesmoContatoEReentrega(): void
    {
        if (getenv('EDUCACONNECT_MYSQL_TESTE') !== '1') {
            self::markTestSkipped('Requer MySQL descartável do Compose local.');
        }
        $prefixo = 'teste_ec_' . bin2hex(random_bytes(6));
        $servidor = new PDO('mysql:host=mysql', 'root', getenv('EDUCACONNECT_SENHA_TESTE'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $bases = [];
        $conexoes = [];
        $nome = '2026_12_04_educaconnect';
        try {
            foreach (['master','a','b'] as $papel) {
                $base = $prefixo . '_' . $papel;
                $servidor->exec("CREATE DATABASE `$base`");
                $bases[] = $base;
                $conexoes[$papel] = new PDO("mysql:host=mysql;dbname=$base", 'root', getenv('EDUCACONNECT_SENHA_TESTE'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            }
            $master = $conexoes['master'];
            $master->exec('CREATE TABLE migrations_escolas (escola_id INT, migration_name VARCHAR(255), PRIMARY KEY(escola_id,migration_name))');
            Migrations::runMasterMigrationsSelected($master, [$nome . '_master.sql']);
            foreach (['a'=>1,'b'=>2] as $papel => $id) {
                Migrations::runTenantMigrationsSelected($master, $conexoes[$papel], $id, [$nome . '.sql', '2026_12_05_educaconnect_transferencias.sql']);
            }
            $entrada = ['id'=>'wamid.X', 'from'=>'55110000', 'timestamp'=>'1780000000', 'type'=>'text', 'text'=>['body'=>'Teste fictício']];
            RecepcaoService::receberMensagem($conexoes['a'], '123', $entrada);
            RecepcaoService::receberMensagem($conexoes['a'], '123', $entrada);
            self::assertEquals(1, $conexoes['a']->query('SELECT COUNT(*) FROM ec_mensagens')->fetchColumn());
            self::assertEquals(0, $conexoes['b']->query('SELECT COUNT(*) FROM ec_mensagens')->fetchColumn());
            $entrada['id'] = 'wamid.x';
            RecepcaoService::receberMensagem($conexoes['a'], '123', $entrada);
            self::assertEquals(2, $conexoes['a']->query('SELECT COUNT(*) FROM ec_mensagens')->fetchColumn());
            $tenant = $conexoes['a'];
            $tenant->exec("CREATE TABLE usuarios (id INT PRIMARY KEY, ativo INT, tipo VARCHAR(20),perfil_admin VARCHAR(20),permissoes_admin_json TEXT)");
            $tenant->exec("INSERT INTO usuarios VALUES (7,1,'admin_escola','diretor',NULL)");
            $tenant->exec("INSERT INTO ec_departamentos (nome) VALUES ('Secretaria')");
            $tenant->exec('INSERT INTO ec_equipe VALUES (1,7),(1,8)');
            $tenant->exec('UPDATE ec_conversas SET departamento_id=1,ultima_entrada=UTC_TIMESTAMP()');
            $respostas = new \App\Modulos\EducaConnect\Services\RespostaService($tenant);
            self::assertFalse($respostas->assumir(1, 9));
            self::assertTrue($respostas->assumir(1, 7));
            self::assertFalse($respostas->assumir(1, 8));
            $chave = bin2hex(random_bytes(16));
            self::assertFalse($respostas->enfileirar(1, 8, 'Olá!', $chave));
            self::assertTrue($respostas->enfileirar(1, 7, 'Olá!', $chave));
            self::assertTrue($respostas->enfileirar(1, 7, 'Olá!', $chave));
            self::assertEquals(1, $tenant->query("SELECT COUNT(*) FROM ec_mensagens WHERE direcao='saida'")->fetchColumn());
            $simulador = new class implements \App\Modulos\EducaConnect\Services\EnvioMetaInterface {
                public function enviarTexto(string $numero, string $token, string $destino, string $texto, string $referencia): array
                {
                    return ['estado' => 'accepted', 'id' => 'wamid.saida'];
                }
            };
            self::assertTrue($respostas->despachar('123', 'ficticio', $simulador));
            self::assertFalse($respostas->despachar('123', 'ficticio', $simulador));
            self::assertSame('accepted', $tenant->query("SELECT estado FROM ec_mensagens WHERE id_meta='wamid.saida'")->fetchColumn());
            $tenant->exec('UPDATE ec_conversas SET ultima_entrada=UTC_TIMESTAMP()-INTERVAL 24 HOUR');
            self::assertFalse($respostas->enfileirar(1, 7, 'Janela encerrada', bin2hex(random_bytes(16))));
            $tenant->exec("INSERT INTO ec_departamentos (nome) VALUES ('Financeiro')");
            self::assertFalse($respostas->transferir(1, 9, 2, 1, 'Solicitação'));
            self::assertTrue($respostas->transferir(1, 7, 2, 1, 'Solicitação'));
            self::assertFalse($respostas->transferir(1, 7, 2, 1, 'Repetição'));
            self::assertSame('Solicitação', $tenant->query('SELECT motivo FROM ec_transferencias')->fetchColumn());
            $tenant->exec('INSERT INTO ec_equipe VALUES (2,8)');
            self::assertTrue($respostas->assumir(1, 8));
            self::assertFalse($respostas->concluir(1, 7, 3));
            self::assertTrue($respostas->concluir(1, 8, 3));
            self::assertFalse($respostas->assumir(1, 8));
            $nova = $entrada;
            $nova['id'] = 'wamid.nova';
            $nova['timestamp'] = time();
            RecepcaoService::receberMensagem($tenant, '123', $nova);
            self::assertSame('aguardando', $tenant->query('SELECT estado FROM ec_conversas WHERE id=1')->fetchColumn());
            $master->exec('CREATE TABLE escolas (id INT PRIMARY KEY,ativo INT)');
            $master->exec('INSERT INTO escolas VALUES (1,1),(2,1)');
            foreach (['a','b'] as $papel) {
                $conexoes[$papel]->exec('CREATE TABLE config_layout (config_key VARCHAR(80),config_value VARCHAR(20))');
                $conexoes[$papel]->exec("INSERT INTO config_layout VALUES ('module_educaconnect','1')");
            }
            $gerenciador = new class($conexoes) extends \App\Core\DatabaseManager {
                public function __construct(private array $bases) {}
                public function getConnectionForTenant(int $escolaId): \App\Core\Database
                {
                    return \App\Core\Database::createFromPdo($this->bases[[1 => 'a', 2 => 'b'][$escolaId]]);
                }
            };
            $vinculos = new \App\Modulos\EducaConnect\Services\VinculoService($master);
            self::assertTrue($vinculos->vincular(1, '801', '123', 'credencial-escola-a'));
            self::assertTrue($vinculos->vincular(2, '802', '456', 'credencial-escola-b'));
            self::assertFalse($vinculos->vincular(2, '801', '789', 'conflito'));
            self::assertFalse($vinculos->vincular(2, '803', '123', 'conflito'));
            self::assertEquals(0, $master->query("SELECT COUNT(*) FROM ec_ativos WHERE identificador IN ('789','803')")->fetchColumn());
            $cifra = $master->query("SELECT credencial_cifrada FROM ec_ativos WHERE identificador='123'")->fetchColumn();
            self::assertSame('credencial-escola-a', \App\Modulos\EducaConnect\Services\IntegracaoMetaService::decifrar($cifra));
            $lote = ['object' => 'whatsapp_business_account', 'entry' => []];
            foreach ([['802','456'],['801','456'],['801','999']] as [$conta,$numero]) {
                $lote['entry'][] = ['id' => $conta, 'changes' => [['field' => 'messages', 'value' => [
                    'metadata' => ['phone_number_id' => $numero], 'messages' => [$entrada],
                ]]]];
            }
            $this->entregarPorHttp($bases[0], $lote);
            self::assertEquals(3, $master->query('SELECT COUNT(*) FROM ec_eventos_recebidos')->fetchColumn());
            $consumidor = new RecepcaoService($master, $gerenciador);
            for ($i = 0; $i < 3; ++$i) {
                self::assertTrue($consumidor->processarProximo());
            }
            self::assertFalse($consumidor->processarProximo());
            self::assertEquals(2, $master->query("SELECT COUNT(*) FROM ec_eventos_recebidos WHERE estado='quarentena'")->fetchColumn());
            self::assertEquals(1, $conexoes['b']->query("SELECT COUNT(*) FROM ec_mensagens WHERE numero_meta='456'")->fetchColumn());
            self::assertEquals(0, $conexoes['a']->query("SELECT COUNT(*) FROM ec_mensagens WHERE numero_meta='456'")->fetchColumn());
            foreach ($conexoes as $papel => $pdo) {
                if ($papel !== 'master') {
                    $reverter = dirname(__DIR__, 2) . '/database/migrations/2026_12_05_educaconnect_transferencias_rollback.sql';
                    foreach (Migrations::splitSqlStatements(file_get_contents($reverter)) as $sql) {
                        $pdo->exec($sql);
                    }
                }
                $arquivo = $nome . ($papel === 'master' ? '_master' : '') . '_rollback.sql';
                foreach (Migrations::splitSqlStatements(file_get_contents(dirname(__DIR__, 2) . '/database/migrations/' . $arquivo)) as $sql) {
                    $pdo->exec($sql);
                }
                self::assertEmpty($pdo->query("SHOW TABLES LIKE 'ec_%'")->fetchAll());
            }
        } finally {
            foreach ($bases as $base) {
                $servidor->exec("DROP DATABASE `$base`");
            }
        }
    }
    private function entregarPorHttp(string $base, array $lote): void
    {
        $pasta = sys_get_temp_dir() . '/educaconnect_' . bin2hex(random_bytes(8));
        mkdir($pasta, 0700);
        $servidor = null;
        try {
            $autoload = var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true);
            file_put_contents($pasta . '/config', "DB_HOST=mysql\nDB_NAME=$base\nDB_USER=root\nDB_PASS=" . getenv('EDUCACONNECT_SENHA_TESTE'));
            file_put_contents($pasta . '/rota.php', "<?php require $autoload; define('ENV_FILE_PATH', __DIR__.'/config'); " .
                '$controller = new \App\Modulos\EducaConnect\Controllers\RetornoMetaController(); ' .
                '$_SERVER["REQUEST_METHOD"] === "GET" ? $controller->verificar() : $controller->receber();');
            $socket = stream_socket_server('tcp://127.0.0.1:0');
            $endereco = stream_socket_get_name($socket, false);
            fclose($socket);
            $servidor = proc_open([PHP_BINARY, '-S', $endereco, $pasta . '/rota.php'], [
                0 => ['file','/dev/null','r'], 1 => ['file','/dev/null','w'], 2 => ['file','/dev/null','w'],
            ], $pipes, $pasta, array_merge(getenv(), [
                'EDUCACONNECT_TOKEN_VERIFICACAO' => 'verificador-ficticio',
                'EDUCACONNECT_APP_SECRET' => 'app-ficticio',
            ]));
            $url = "http://$endereco/api/webhooks/educaconnect";
            $cliente = curl_init($url . '?hub.mode=subscribe&hub.verify_token=verificador-ficticio&hub.challenge=1234');
            curl_setopt_array($cliente, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3]);
            for ($i = 0; $i < 40; ++$i) {
                $corpo = curl_exec($cliente);
                if ($corpo !== false) {
                    break;
                }
                usleep(25000);
            }
            self::assertSame('1234', $corpo);
            self::assertSame(200, curl_getinfo($cliente, CURLINFO_RESPONSE_CODE));
            $json = json_encode($lote, JSON_THROW_ON_ERROR);
            curl_setopt_array($cliente, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json]);
            foreach (['invalida' => 403, 'valida' => 200, 'reentrega' => 200] as $tentativa => $esperado) {
                $chave = $tentativa === 'invalida' ? 'incorreta' : 'app-ficticio';
                curl_setopt($cliente, CURLOPT_HTTPHEADER, [
                    'Content-Type: application/json', 'X-Hub-Signature-256: sha256=' . hash_hmac('sha256', $json, $chave),
                ]);
                curl_exec($cliente);
                self::assertSame($esperado, curl_getinfo($cliente, CURLINFO_RESPONSE_CODE));
            }
            curl_close($cliente);
        } finally {
            if (is_resource($servidor)) {
                proc_terminate($servidor);
                proc_close($servidor);
            }
            foreach (['config','rota.php'] as $arquivo) {
                if (is_file($pasta . '/' . $arquivo)) {
                    unlink($pasta . '/' . $arquivo);
                }
            }
            rmdir($pasta);
        }
    }

}
