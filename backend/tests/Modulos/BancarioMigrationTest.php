<?php

namespace Tests\Modulos;

use App\Modulos\Bancario\Repositorios\FilaPdo;
use App\Modulos\Bancario\Servicos\FilaBancaria;
use App\Modulos\Bancario\Servicos\ResolvedorMapaMaster;
use PHPUnit\Framework\TestCase;

/**
 * Aplica as migrations em bancos locais descartáveis (127.0.0.1:3307) e remove ao final.
 * Não usa o banco da aplicação.
 */
final class BancarioMigrationTest extends TestCase
{
    private ?\mysqli $admin = null;

    /** @var list<string> */
    private array $bancos = [];

    protected function tearDown(): void
    {
        if ($this->admin instanceof \mysqli) {
            foreach ($this->bancos as $banco) {
                $this->admin->query('DROP DATABASE IF EXISTS `' . $banco . '`');
            }
            $this->admin->close();
        }
    }

    public function testMigrationsTenantEMasterComRollbackEIsolamento(): void
    {
        $this->admin = @new \mysqli('127.0.0.1', 'root', 'root', '', 3307);
        if ($this->admin->connect_errno) {
            $this->fail('MySQL local indisponível: ' . $this->admin->connect_error);
        }

        $sufixo = 'fase02_' . getmypid();
        $escolaA = 'educatudo_bancario_' . $sufixo . '_a';
        $escolaB = 'educatudo_bancario_' . $sufixo . '_b';
        $master = 'educatudo_bancario_' . $sufixo . '_master';
        $this->bancos = [$escolaA, $escolaB, $master];
        foreach ($this->bancos as $banco) {
            $this->assertTrue($this->admin->query('CREATE DATABASE `' . $banco . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'));
        }

        $raiz = dirname(__DIR__, 2) . '/database/migrations';
        $this->aplicarNoBanco($escolaA, $raiz . '/2026_12_04_bancario_nucleo.sql');
        $this->aplicarNoBanco($escolaB, $raiz . '/2026_12_04_bancario_nucleo.sql');
        $this->aplicarNoBanco($master, $raiz . '/2026_12_04_bancario_nucleo_master.sql');
        $this->aplicarNoBanco($master, $raiz . '/2026_12_05_bancario_asaas_catalogo_master.sql');

        $pdoA = $this->pdo($escolaA);
        $pdoB = $this->pdo($escolaB);
        $pdoM = $this->pdo($master);

        $colunas = $pdoA->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'bancario_%' AND COLUMN_NAME = 'escola_id'"
        )->fetchAll();
        $this->assertSame([], $colunas);

        $segredoMaster = $pdoM->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'bancario_%'
               AND COLUMN_NAME IN ('ciphertext','client_secret','senha_ciphertext')"
        )->fetchAll();
        $this->assertSame([], $segredoMaster);

        $conta = $pdoA->prepare(
            'INSERT INTO bancario_contas (provedor_codigo, documento_beneficiario, agencia, numero_conta)
             VALUES (:provedor, :doc, :agencia, :conta)'
        );
        $conta->execute(['provedor' => 'banco_do_brasil', 'doc' => '12345678000199', 'agencia' => '1234', 'conta' => '000123']);
        $contaId = (int) $pdoA->lastInsertId();
        $this->integracao($pdoA, $contaId, 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa', 'sandbox');
        $id1 = (int) $pdoA->lastInsertId();
        $this->integracao($pdoA, $contaId, 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb', 'sandbox');
        $id2 = (int) $pdoA->lastInsertId();
        $this->integracao($pdoA, $contaId, 'cccccccc-cccc-cccc-cccc-cccccccccccc', 'homologacao');
        $idH = (int) $pdoA->lastInsertId();

        $this->titulo($pdoA, $id1, 'sandbox', '0000000000000000000000000000000000000000000000000000000000000001');
        try {
            $this->titulo($pdoA, $id2, 'sandbox', '0000000000000000000000000000000000000000000000000000000000000002');
            $this->fail('Dois títulos ativos na mesma origem.');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('1062', $e->getCode() . ' ' . $e->getMessage());
        }
        $this->titulo($pdoA, $idH, 'homologacao', '0000000000000000000000000000000000000000000000000000000000000003');
        $this->assertSame(2, (int) $pdoA->query('SELECT COUNT(*) FROM bancario_titulos')->fetchColumn());
        $this->assertSame(0, (int) $pdoB->query('SELECT COUNT(*) FROM bancario_titulos')->fetchColumn());

        $mapa = $pdoM->prepare(
            'INSERT INTO bancario_mapa_integracoes (uuid, escola_id, ambiente, provedor_codigo)
             VALUES (:uuid, :escola, :ambiente, :provedor)'
        );
        $mapa->execute([
            'uuid' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
            'escola' => 11,
            'ambiente' => 'sandbox',
            'provedor' => 'banco_do_brasil',
        ]);
        $mapa->execute([
            'uuid' => 'dddddddd-dddd-dddd-dddd-dddddddddddd',
            'escola' => 22,
            'ambiente' => 'sandbox',
            'provedor' => 'banco_do_brasil',
        ]);
        $resolvedor = new ResolvedorMapaMaster($pdoM);
        $this->assertSame(11, $resolvedor->escolaIdPorUuid('aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa'));
        $this->assertSame(22, $resolvedor->escolaIdPorUuid('dddddddd-dddd-dddd-dddd-dddddddddddd'));
        $asaas = $pdoM->query("SELECT habilitado, versao_contrato FROM bancario_provedores WHERE codigo = 'asaas'")->fetch();
        $this->assertSame(1, (int) $asaas['habilitado']);
        $this->assertSame('escola', $asaas['versao_contrato']);

        $fila = new FilaBancaria(new FilaPdo($pdoA));
        $agora = new \DateTimeImmutable('2026-12-04 12:00:00');
        $jobId = $fila->enfileirar($id1, 'sandbox', 'emitir', ['client_secret' => 'segredo'], $agora->format('Y-m-d H:i:s'), 2);
        $bruto = $pdoA->query('SELECT payload FROM bancario_fila WHERE id = ' . $jobId)->fetchColumn();
        $this->assertStringContainsString('[redigido]', (string) $bruto);
        $this->assertStringNotContainsString('segredo', (string) $bruto);
        $this->assertNotNull($fila->reservar('worker-a', $agora, 10));
        $this->assertSame(1, $fila->recuperarExpirados($agora->modify('+11 seconds')));

        $this->aplicarNoBanco($escolaA, $raiz . '/2026_12_04_bancario_nucleo_rollback.sql');
        $this->aplicarNoBanco($master, $raiz . '/2026_12_05_bancario_asaas_catalogo_master_rollback.sql');
        $this->aplicarNoBanco($master, $raiz . '/2026_12_04_bancario_nucleo_master_rollback.sql');
        $restouA = $pdoA->query("SHOW TABLES LIKE 'bancario\\_%'")->fetchAll();
        $restouM = $pdoM->query("SHOW TABLES LIKE 'bancario\\_%'")->fetchAll();
        $this->assertSame([], $restouA);
        $this->assertSame([], $restouM);
    }

    public function testContaECarteiraPassamAUsarAUnidadeSemPerderOBeneficiario(): void
    {
        $this->admin = @new \mysqli('127.0.0.1', 'root', 'root', '', 3307);
        if ($this->admin->connect_errno) {
            $this->fail('MySQL local indisponível: ' . $this->admin->connect_error);
        }
        $banco = 'educatudo_bancario_unidade_' . getmypid();
        $this->bancos = [$banco];
        $this->assertTrue($this->admin->query('CREATE DATABASE `' . $banco . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'));
        $pdo = $this->pdo($banco);
        $pdo->exec(
            "CREATE TABLE unidades (
                id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                nome VARCHAR(150) NOT NULL,
                razao_social VARCHAR(200) NULL,
                cnpj VARCHAR(20) NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec("INSERT INTO unidades (nome, razao_social, cnpj) VALUES ('Sede', 'Escola Exemplo LTDA', '12.345.678/0001-99')");

        $raiz = dirname(__DIR__, 2) . '/database/migrations';
        $this->aplicarNoBanco($banco, $raiz . '/2026_12_04_bancario_nucleo.sql');
        $this->aplicarNoBanco($banco, $raiz . '/2026_12_05_cnab_bb_carteiras.sql');
        $antiga = $pdo->prepare(
            'INSERT INTO bancario_contas (provedor_codigo, documento_beneficiario, agencia, numero_conta)
             VALUES (:p, :d, :a, :c)'
        );
        $antiga->execute(['p' => 'asaas', 'd' => '12345678000199', 'a' => '0001', 'c' => '1']);
        $contaAntiga = (int) $pdo->lastInsertId();

        $this->aplicarNoBanco($banco, $raiz . '/2026_12_06_bancario_contas_unidade.sql');
        $this->aplicarNoBanco($banco, $raiz . '/2026_12_06_bancario_contas_unidade.sql');

        $this->assertSame(
            '12345678000199',
            $pdo->query('SELECT documento_beneficiario FROM bancario_contas WHERE id = ' . $contaAntiga)->fetchColumn()
        );
        $nova = $pdo->prepare(
            'INSERT INTO bancario_contas (unidade_id, provedor_codigo, documento_beneficiario, agencia, numero_conta, tipo_conta)
             VALUES (1, :p, NULL, :a, :c, :t)'
        );
        $nova->execute(['p' => 'banco_do_brasil', 'a' => '1234', 'c' => '99', 't' => 'corrente']);
        $contaNova = (int) $pdo->lastInsertId();
        try {
            $pdo->exec("INSERT INTO bancario_contas (unidade_id, provedor_codigo, agencia, numero_conta) VALUES (999, 'asaas', '1', '2')");
            $this->fail('Unidade inexistente deveria violar a FK.');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('1452', $e->getCode() . ' ' . $e->getMessage());
        }
        try {
            $pdo->exec('DELETE FROM unidades WHERE id = 1');
            $this->fail('Unidade com conta não pode sumir.');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('1451', $e->getCode() . ' ' . $e->getMessage());
        }
        $carteiraUnidade = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cnab_carteiras' AND COLUMN_NAME = 'unidade_id'"
        )->fetchColumn();
        $this->assertSame(1, (int) $carteiraUnidade);

        $this->aplicarNoBanco($banco, $raiz . '/2026_12_06_bancario_contas_unidade_rollback.sql');
        $this->assertSame(
            '12345678000199',
            $pdo->query('SELECT documento_beneficiario FROM bancario_contas WHERE id = ' . $contaNova)->fetchColumn()
        );
        $semColuna = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('bancario_contas','cnab_carteiras') AND COLUMN_NAME = 'unidade_id'"
        )->fetchColumn();
        $this->assertSame(0, (int) $semColuna);

        $this->aplicarNoBanco($banco, $raiz . '/2026_12_05_cnab_bb_carteiras_rollback.sql');
        $this->aplicarNoBanco($banco, $raiz . '/2026_12_04_bancario_nucleo_rollback.sql');
        $this->assertSame([], $pdo->query("SHOW TABLES LIKE 'bancario\\_%'")->fetchAll());
    }

    private function aplicarNoBanco(string $banco, string $arquivo): void
    {
        $db = @new \mysqli('127.0.0.1', 'root', 'root', $banco, 3307);
        $this->assertSame(0, $db->connect_errno, (string) $db->connect_error);
        $sql = file_get_contents($arquivo);
        $this->assertIsString($sql);
        if (!$db->multi_query($sql)) {
            $this->fail($db->error);
        }
        do {
            if ($resultado = $db->store_result()) {
                $resultado->free();
            }
            if ($db->errno) {
                $this->fail($arquivo . ': ' . $db->error);
            }
        } while ($db->more_results() && $db->next_result());
        if ($db->errno) {
            $this->fail($arquivo . ': ' . $db->error);
        }
        $db->close();
    }

    private function pdo(string $banco): \PDO
    {
        return new \PDO(
            'mysql:host=127.0.0.1;port=3307;dbname=' . $banco . ';charset=utf8mb4',
            'root',
            'root',
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
    }

    private function integracao(\PDO $pdo, int $contaId, string $uuid, string $ambiente): void
    {
        $st = $pdo->prepare(
            'INSERT INTO bancario_integracoes (uuid, conta_id, provedor_codigo, nome, ambiente)
             VALUES (:uuid, :conta, :provedor, :nome, :ambiente)'
        );
        $st->execute([
            'uuid' => $uuid,
            'conta' => $contaId,
            'provedor' => 'banco_do_brasil',
            'nome' => 'Conta ' . $ambiente,
            'ambiente' => $ambiente,
        ]);
    }

    private function titulo(\PDO $pdo, int $integracaoId, string $ambiente, string $idExterno): void
    {
        $st = $pdo->prepare(
            'INSERT INTO bancario_titulos
                (integracao_id, ambiente, origem_tipo, origem_id, versao, metodo, id_externo, valor_original, data_vencimento, status)
             VALUES
                (:integracao, :ambiente, :origem, :origem_id, 1, :metodo, :externo, :valor, :vencimento, :status)'
        );
        $st->execute([
            'integracao' => $integracaoId,
            'ambiente' => $ambiente,
            'origem' => 'parcela',
            'origem_id' => 30,
            'metodo' => 'boleto',
            'externo' => $idExterno,
            'valor' => '1500.00',
            'vencimento' => '2026-12-20',
            'status' => 'emitido',
        ]);
    }
}
