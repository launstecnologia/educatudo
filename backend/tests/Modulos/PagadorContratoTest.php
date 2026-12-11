<?php

namespace Tests\Modulos;

use App\Core\Database;
use App\Modulos\Cnab\Bb\Services\CnabTituloService;
use App\Modulos\Financeiro\Models\FinanceContract;
use App\Modulos\Financeiro\Services\PagadorContrato;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Responsável financeiro do contrato: a mesma regra para criar e para corrigir.
 */
final class PagadorContratoTest extends TestCase
{
    public function testRegraDoDocumentoNomeEEmail(): void
    {
        $ok = PagadorContrato::normalizar(['responsavel_nome' => ' Ana ', 'responsavel_cpf' => '529.982.247-25', 'responsavel_email' => 'a@x.com']);
        $this->assertSame(['Ana', '52998224725', 'a@x.com', null], array_values($ok));
        $this->assertSame('11222333000181', PagadorContrato::normalizar(['responsavel_nome' => 'Empresa', 'responsavel_cpf' => '11.222.333/0001-81'])['responsavel_cpf']);
        $this->assertNull(PagadorContrato::normalizar(['responsavel_nome' => 'Sem doc', 'responsavel_cpf' => ''])['responsavel_cpf'], 'CPF continua opcional.');

        foreach ([
            [['responsavel_nome' => 'Ana', 'responsavel_cpf' => '420.000.008-30'], 'CPF/CNPJ do responsável financeiro inválido (42000000830)'],
            [['responsavel_nome' => '', 'responsavel_cpf' => '52998224725'], 'Informe o nome'],
            [['responsavel_nome' => 'Ana', 'responsavel_email' => 'sem-arroba'], 'E-mail'],
        ] as [$entrada, $motivo]) {
            try {
                PagadorContrato::normalizar($entrada);
                $this->fail('Aceitou: ' . json_encode($entrada));
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString($motivo, $e->getMessage());
            }
        }
    }

    public function testContratoComCpfErradoCorrigidoPassaNaChecagemDoBoleto(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite indisponível.');
        }
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('CREATE TABLE finance_contracts (id INTEGER PRIMARY KEY, aluno_id INT, responsavel_id INT, responsavel_nome TEXT,
            responsavel_cpf TEXT, responsavel_email TEXT, responsavel_telefone TEXT, status TEXT)');
        $pdo->exec('CREATE TABLE finance_installments (id INTEGER PRIMARY KEY, contract_id INT, status TEXT, valor_cobrado TEXT, data_vencimento TEXT)');
        $pdo->exec('CREATE TABLE alunos (id INTEGER PRIMARY KEY, nome TEXT)');
        $pdo->exec('CREATE TABLE cnab_titulos (id INTEGER PRIMARY KEY, origem_tipo TEXT, origem_id INT, status_bancario TEXT, nosso_numero TEXT)');
        $pdo->exec('CREATE TABLE bancario_titulos (id INTEGER PRIMARY KEY, origem_tipo TEXT, origem_id INT, ambiente TEXT, status TEXT, nosso_numero TEXT)');
        $pdo->exec('CREATE TABLE finance_config (id INTEGER PRIMARY KEY)');
        $pdo->exec("INSERT INTO finance_contracts VALUES (1, 1, 0, 'Ana', '42000000830', NULL, NULL, 'ativo')");
        $pdo->exec("INSERT INTO alunos VALUES (1, 'Aluno')");
        $pdo->exec("INSERT INTO finance_installments VALUES (30, 1, 'pendente', '450.00', '2027-04-10')");
        Database::setCurrentInstance(Database::createFromPdo($pdo));
        try {
            $servico = new CnabTituloService();
            try {
                $servico->dadosCobranca(30);
                $this->fail('Boleto com CPF errado.');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('inválido no contrato (42000000830)', $e->getMessage());
            }

            (new FinanceContract())->update(1, PagadorContrato::normalizar(['responsavel_nome' => 'Ana', 'responsavel_cpf' => '529.982.247-25']));

            try {
                $servico->dadosCobranca(30);
                $this->fail('Sem endereço no cadastro, o boleto ainda para — mas não no documento.');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Endereço do responsável incompleto', $e->getMessage());
            }
            $this->assertSame('52998224725', $servico->dadosDaParcela(30)['documento']);
        } finally {
            Database::setCurrentInstance(null);
        }
    }
}
