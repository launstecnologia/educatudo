<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteFocusMemoria;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoPdo;
use App\Modulos\EducaFiscal\Repositorios\EmpresaFiscalPdo;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalPdo;
use App\Modulos\EducaFiscal\Repositorios\OutboxPdo;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\CadastroEmpresaFocus;
use App\Modulos\EducaFiscal\Servicos\ConsumidorOutboxFiscal;
use App\Modulos\EducaFiscal\Servicos\IntencaoFiscalService;
use PHPUnit\Framework\TestCase;

/**
 * Aplica a migration em bancos locais descartáveis (127.0.0.1:3307) e remove ao final.
 * Não usa o banco da aplicação.
 */
final class EducaFiscalMigrationTest extends TestCase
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

    public function testIsolamentoUnicidadeEDoisConsumidores(): void
    {
        $this->admin = @new \mysqli('127.0.0.1', 'root', 'root', '', 3307);
        if ($this->admin->connect_errno) {
            $this->fail('MySQL local indisponível: ' . $this->admin->connect_error);
        }

        $sufixo = 'fiscal_' . getmypid();
        $escolaA = 'educatudo_fiscal_' . $sufixo . '_a';
        $escolaB = 'educatudo_fiscal_' . $sufixo . '_b';
        $this->bancos = [$escolaA, $escolaB];
        foreach ($this->bancos as $banco) {
            $this->assertTrue($this->admin->query('CREATE DATABASE `' . $banco . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'));
        }

        $raiz = dirname(__DIR__, 2) . '/database/migrations';
        // Produção aplica as duas, nesta ordem: a segunda acrescenta aluno_id em fiscal_documentos.
        foreach ([$escolaA, $escolaB] as $banco) {
            $this->aplicarNoBanco($banco, $raiz . '/2026_12_04_educa_fiscal_fundacao.sql');
            $this->aplicarNoBanco($banco, $raiz . '/2026_12_04_educa_fiscal_fundacao_aluno.sql');
        }
        $pdoA = $this->pdo($escolaA);
        $pdoB = $this->pdo($escolaB);

        $colunas = $pdoA->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'fiscal_%' AND COLUMN_NAME IN ('escola_id','tenant_id')"
        )->fetchAll();
        $this->assertSame([], $colunas);

        $empresaA = $this->empresa($pdoA, '12345678000199');
        $integracaoA = $this->integracao($pdoA, $empresaA, 'homologacao');
        $servico = new IntencaoFiscalService(new ArmazenamentoIntencaoPdo($pdoA));
        $pedido = [
            'empresa_id' => $empresaA,
            'integracao_id' => $integracaoA,
            'ambiente' => 'homologacao',
            'tipo' => 'nfse',
            'referencia' => 'MENSAL1',
            'chave_negocio' => 'parcela-30-2026-12',
            'competencia' => '2026-12',
            'total' => '1500.00',
            'base_tributavel' => '1500.00',
            'snapshot' => ['cpf' => '12345678901', 'descricao' => 'Mensalidade'],
            'agora' => '2026-12-04 12:00:00',
        ];
        $doc = $servico->registrar($pedido);
        $deNovo = $servico->registrar(array_merge($pedido, ['referencia' => 'MENSAL2']));
        $this->assertSame((int) $doc['id'], (int) $deNovo['id']);
        $this->assertSame('MENSAL1', $deNovo['referencia']);
        $this->assertSame(1, (int) $pdoA->query('SELECT COUNT(*) FROM fiscal_documentos')->fetchColumn());
        $this->assertSame(0, (int) $pdoB->query('SELECT COUNT(*) FROM fiscal_documentos')->fetchColumn());
        $fila = (string) $pdoA->query('SELECT payload FROM fiscal_outbox LIMIT 1')->fetchColumn();
        $this->assertStringNotContainsString('12345678901', $fila);

        $empresaB = $this->empresa($pdoB, '12345678000199');
        $integracaoB = $this->integracao($pdoB, $empresaB, 'homologacao');
        $noOutroBanco = (new IntencaoFiscalService(new ArmazenamentoIntencaoPdo($pdoB)))->registrar(array_merge($pedido, [
            'empresa_id' => $empresaB,
            'integracao_id' => $integracaoB,
        ]));
        $this->assertSame('MENSAL1', $noOutroBanco['referencia']);
        $this->assertSame(1, (int) $pdoA->query('SELECT COUNT(*) FROM fiscal_documentos')->fetchColumn());
        $this->assertSame(1, (int) $pdoB->query('SELECT COUNT(*) FROM fiscal_documentos')->fetchColumn());

        $pdoTrava = $this->pdo($escolaA);
        $pdoTrava->beginTransaction();
        $pdoTrava->query("SELECT id FROM fiscal_outbox WHERE status = 'pendente' LIMIT 1 FOR UPDATE");
        $segundo = (new ConsumidorOutboxFiscal(new OutboxPdo($pdoA)))->reservar(
            'worker-b',
            new \DateTimeImmutable('2026-12-04 12:00:00')
        );
        $this->assertNull($segundo);
        $pdoTrava->rollBack();

        $primeiro = (new ConsumidorOutboxFiscal(new OutboxPdo($pdoA)))->reservar(
            'worker-a',
            new \DateTimeImmutable('2026-12-04 12:00:00')
        );
        $this->assertNotNull($primeiro);
        $this->assertSame('MENSAL1', $primeiro['payload']['referencia']);
        $repetido = (new ConsumidorOutboxFiscal(new OutboxPdo($pdoA)))->reservar(
            'worker-b',
            new \DateTimeImmutable('2026-12-04 12:00:00')
        );
        $this->assertNull($repetido);

        $this->aplicarNoBanco($escolaA, $raiz . '/2026_12_04_educa_fiscal_fundacao_aluno_rollback.sql');
        $this->aplicarNoBanco($escolaA, $raiz . '/2026_12_04_educa_fiscal_fundacao_rollback.sql');
        $restou = $pdoA->query("SHOW TABLES LIKE 'fiscal\\_%'")->fetchAll();
        $this->assertSame([], $restou);
    }

    public function testDryRunGravaEmpresaNoBancoSemTokenEmClaro(): void
    {
        $this->admin = @new \mysqli('127.0.0.1', 'root', 'root', '', 3307);
        if ($this->admin->connect_errno) {
            $this->fail('MySQL local indisponível: ' . $this->admin->connect_error);
        }
        $banco = 'educatudo_fiscal_dry_' . getmypid();
        $this->bancos = [$banco];
        $this->assertTrue($this->admin->query('CREATE DATABASE `' . $banco . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'));
        $raiz = dirname(__DIR__, 2) . '/database/migrations';
        $this->aplicarNoBanco($banco, $raiz . '/2026_12_04_educa_fiscal_fundacao.sql');
        $pdo = $this->pdo($banco);

        $transporte = new TransporteFocusMemoria();
        $transporte->respostas[] = [
            'status' => 200,
            'bruto' => '{"id":77,"token_producao":"tok-prod-secreto","habilita_nfse":true,"certificado_valido_ate":"2027-06-01 00:00:00"}',
        ];
        $cadastro = new CadastroEmpresaFocus(
            new ClienteFocus($transporte),
            new EmpresaFiscalPdo($pdo),
            new CofreFiscal(['v1' => 'chave-fiscal'], 'v1')
        );
        $pfx = base64_encode('certificado-a1');
        $resultado = $cadastro->simular('escola-a', 'token-master', [
            'nome' => 'Escola Exemplo',
            'cnpj' => '12345678000199',
            'habilita_nfse' => true,
            'arquivo_certificado_base64' => $pfx,
            'senha_certificado' => 'segredo-cert',
        ]);
        $this->assertSame('https://api.focusnfe.com.br/v2/empresas?dry_run=1', $transporte->enviados[0]['url']);
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM fiscal_empresas')->fetchColumn());
        $this->assertSame(0, (int) $pdo->query('SELECT habilitada FROM fiscal_integracoes')->fetchColumn());
        $this->assertNull($pdo->query('SELECT provedor_empresa_id FROM fiscal_integracoes')->fetchColumn());
        $config = (string) $pdo->query('SELECT config_json FROM fiscal_configuracoes')->fetchColumn();
        $this->assertStringNotContainsString('tok-prod-secreto', $config);
        $this->assertStringNotContainsString('segredo-cert', $config);
        $this->assertStringNotContainsString($pfx, $config);
        $linha = $pdo->query('SELECT integracao_id, key_id, nonce, tag, ciphertext, aad FROM fiscal_credenciais')->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($linha);
        $this->assertNotSame('segredo-cert', $linha['ciphertext']);
        $cofre = new CofreFiscal(['v1' => 'chave-fiscal'], 'v1');
        $this->assertSame('segredo-cert', $cofre->decifrar([
            'key_id' => $linha['key_id'],
            'nonce' => $linha['nonce'],
            'tag' => $linha['tag'],
            'ciphertext' => $linha['ciphertext'],
            'aad' => $linha['aad'],
        ], $linha['aad']));
        $this->assertSame(hash('sha256', 'certificado-a1'), $pdo->query('SELECT fingerprint FROM fiscal_certificados')->fetchColumn());
        $this->assertSame(1, $resultado['empresa_id']);
    }

    public function testWebhookRepetidoNaoDuplicaLinha(): void
    {
        $this->admin = @new \mysqli('127.0.0.1', 'root', 'root', '', 3307);
        if ($this->admin->connect_errno) {
            $this->fail('MySQL local indisponível: ' . $this->admin->connect_error);
        }
        $banco = 'educatudo_fiscal_hook_' . getmypid();
        $this->bancos = [$banco];
        $this->assertTrue($this->admin->query('CREATE DATABASE `' . $banco . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'));
        $raiz = dirname(__DIR__, 2) . '/database/migrations';
        $this->aplicarNoBanco($banco, $raiz . '/2026_12_04_educa_fiscal_fundacao.sql');
        $pdo = $this->pdo($banco);
        $empresa = $this->empresa($pdo, '12345678000199');
        $integracao = $this->integracao($pdo, $empresa, 'homologacao');
        $repo = new WebhookFiscalPdo($pdo);
        $payload = ['ref' => 'MENSAL1', 'status' => 'autorizado', 'cpf' => '[redigido]'];
        $this->assertSame('novo', $repo->registrar($integracao, 'MENSAL1:autorizado', $payload, '2026-12-04 15:00:00'));
        $this->assertSame('duplicado', $repo->registrar($integracao, 'MENSAL1:autorizado', $payload, '2026-12-04 15:00:01'));
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM fiscal_webhook_eventos')->fetchColumn());
        $pendentes = $repo->pendentes(10);
        $this->assertCount(1, $pendentes);
        $this->assertStringNotContainsString('12345678901', (string) json_encode($pendentes));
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

    private function empresa(\PDO $pdo, string $cnpj): int
    {
        $st = $pdo->prepare('INSERT INTO fiscal_empresas (cnpj, razao_social) VALUES (:cnpj, :razao)');
        $st->execute(['cnpj' => $cnpj, 'razao' => 'Escola Exemplo']);
        return (int) $pdo->lastInsertId();
    }

    private function integracao(\PDO $pdo, int $empresaId, string $ambiente): int
    {
        $st = $pdo->prepare(
            'INSERT INTO fiscal_integracoes (empresa_id, provedor, ambiente, habilitada)
             VALUES (:empresa, :provedor, :ambiente, 0)'
        );
        $st->execute([
            'empresa' => $empresaId,
            'provedor' => 'focus_nfe',
            'ambiente' => $ambiente,
        ]);
        return (int) $pdo->lastInsertId();
    }
}
