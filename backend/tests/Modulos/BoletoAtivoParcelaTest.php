<?php

namespace Tests\Modulos;

use App\Core\Database;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\Simulado\ProvedorSimulado;
use App\Modulos\Bancario\Repositorios\NucleoMemoria;
use App\Modulos\Bancario\Servicos\EmissorTitulo;
use App\Modulos\Bancario\Servicos\RegistroProvedores;
use App\Modulos\Cnab\Bb\Services\CnabTituloService;
use App\Modulos\Financeiro\Services\BoletoAtivoParcela;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Uma parcela tem um boleto ativo só, somando o CNAB e a API do banco em produção.
 */
final class BoletoAtivoParcelaTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite indisponível.');
        }
        $this->pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('CREATE TABLE cnab_titulos (id INTEGER PRIMARY KEY, origem_tipo TEXT, origem_id INT, status_bancario TEXT, nosso_numero TEXT)');
        $this->pdo->exec('CREATE TABLE bancario_titulos (id INTEGER PRIMARY KEY, origem_tipo TEXT, origem_id INT, ambiente TEXT, status TEXT, nosso_numero TEXT)');
        $this->pdo->exec('CREATE TABLE finance_contracts (id INTEGER PRIMARY KEY, aluno_id INT, responsavel_id INT, responsavel_nome TEXT,
            responsavel_cpf TEXT, responsavel_email TEXT)');
        $this->pdo->exec('CREATE TABLE finance_installments (id INTEGER PRIMARY KEY, contract_id INT, status TEXT)');
        $this->pdo->exec('CREATE TABLE alunos (id INTEGER PRIMARY KEY, nome TEXT)');
        Database::setCurrentInstance(Database::createFromPdo($this->pdo));
    }

    protected function tearDown(): void
    {
        Database::setCurrentInstance(null);
    }

    public function testConsideraOsDoisCanaisEIgnoraTesteECancelado(): void
    {
        $regra = new BoletoAtivoParcela($this->pdo);
        $this->pdo->exec("INSERT INTO cnab_titulos VALUES (1, 'parcela', 10, 'registrado', '31285570000000010')");
        $this->pdo->exec("INSERT INTO cnab_titulos VALUES (2, 'parcela', 11, 'cancelado', 'x'), (3, 'parcela', 11, 'rejeitado', 'y')");
        $this->pdo->exec("INSERT INTO bancario_titulos VALUES (1, 'parcela', 12, 'producao', 'emitido', '00031285570000000012')");
        $this->pdo->exec("INSERT INTO bancario_titulos VALUES (2, 'parcela', 13, 'sandbox', 'emitido', 'z'), (3, 'parcela', 14, 'producao', 'cancelado', 'w')");
        $this->pdo->exec("INSERT INTO bancario_titulos VALUES (4, 'cobranca', 15, 'producao', 'emitido', 'p')");

        $this->assertSame('cnab', $regra->existente(10)['canal']);
        $this->assertNull($regra->existente(11), 'CNAB cancelado/rejeitado libera');
        $this->assertSame('api', $regra->existente(12)['canal']);
        $this->assertNull($regra->existente(13), 'teste no sandbox não segura a parcela');
        $this->assertNull($regra->existente(14), 'API cancelada libera');
        $this->assertNull($regra->existente(15), 'pedido do EducaShop não é parcela');
        $this->assertNull($regra->existente(10, 'cnab'));
        $this->assertStringContainsString('pela API do banco', BoletoAtivoParcela::motivo($regra->existente(12)));
    }

    public function testCnabNaoCriaTituloQuandoAApiJaEmitiuEmProducao(): void
    {
        $this->pdo->exec("INSERT INTO finance_contracts VALUES (1, 1, 1, 'Responsável', '52998224725', 'r@x.com')");
        $this->pdo->exec("INSERT INTO alunos VALUES (1, 'Aluno')");
        $this->pdo->exec("INSERT INTO finance_installments VALUES (20, 1, 'pendente')");
        $this->pdo->exec("INSERT INTO bancario_titulos VALUES (1, 'parcela', 20, 'producao', 'emitido', '00031285570000000020')");

        try {
            (new CnabTituloService())->criarDeParcela(['id' => 1], 20);
            $this->fail('CNAB criou segundo boleto para a parcela.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Já existe boleto ativo pela API do banco', $e->getMessage());
        }
    }

    public function testLeituraDaParcelaParaOPdfNaoPassaPelaTravaDeEmissao(): void
    {
        $this->pdo->exec('ALTER TABLE finance_installments ADD COLUMN valor_cobrado TEXT');
        $this->pdo->exec('ALTER TABLE finance_installments ADD COLUMN data_vencimento TEXT');
        $this->pdo->exec('CREATE TABLE finance_config (id INTEGER PRIMARY KEY, juros_mensal REAL, multa_atraso REAL)');
        $this->pdo->exec("INSERT INTO finance_contracts VALUES (1, 1, 0, 'Responsável', '52998224725', 'r@x.com')");
        $this->pdo->exec("INSERT INTO alunos VALUES (1, 'Aluno')");
        $this->pdo->exec("INSERT INTO finance_installments VALUES (21, 1, 'pendente', '450.00', '2027-04-10'), (22, 1, 'pago', '450.00', '2027-05-10')");
        $this->pdo->exec("INSERT INTO bancario_titulos VALUES (1, 'parcela', 21, 'producao', 'emitido', '00031285570000000021')");
        $servico = new CnabTituloService();

        foreach ([21 => 'Já existe boleto ativo pela API do banco', 22 => 'Parcela não está aberta'] as $parcela => $motivo) {
            try {
                $servico->dadosCobranca($parcela);
                $this->fail('Emissão passou pela trava.');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString($motivo, $e->getMessage());
            }
            $dados = $servico->dadosDaParcela($parcela);
            $this->assertSame(['Responsável', '52998224725', 'Aluno'], [$dados['nome'], $dados['documento'], $dados['parcela']['aluno_nome']]);
        }
    }

    public function testCandidatasMostramBoletoAtivoDosDoisCanais(): void
    {
        foreach (['num_parcela INT', 'categoria TEXT', 'descricao TEXT', 'valor_cobrado TEXT', 'valor_nominal TEXT', 'valor_desconto TEXT', 'data_vencimento TEXT'] as $col) {
            $this->pdo->exec('ALTER TABLE finance_installments ADD COLUMN ' . $col);
        }
        $this->pdo->exec('ALTER TABLE finance_contracts ADD COLUMN status TEXT');
        $this->pdo->exec("INSERT INTO finance_contracts VALUES (1, 1, 0, 'Resp', '52998224725', 'r@x.com', 'ativo')");
        $this->pdo->exec("INSERT INTO alunos VALUES (1, 'Aluno')");
        foreach ([40, 41, 42, 43] as $i => $id) {
            $this->pdo->exec("INSERT INTO finance_installments (id, contract_id, status, num_parcela, valor_cobrado, data_vencimento) VALUES ($id, 1, 'pendente', " . ($i + 1) . ", '100.00', '2027-03-1$i')");
        }
        $this->pdo->exec("INSERT INTO cnab_titulos VALUES (1, 'parcela', 41, 'registrado', '1')");
        $this->pdo->exec("INSERT INTO bancario_titulos VALUES (1, 'parcela', 42, 'sandbox', 'emitido', '2'), (2, 'parcela', 43, 'producao', 'cancelado', '3')");

        $lista = (new CnabTituloService())->listarCandidatos(['vencimento_de' => '2027-03-01', 'vencimento_ate' => '2027-03-31']);
        $porId = array_column($lista, null, 'id');
        $this->assertNull($porId[40]['titulo_existente_id']);
        $this->assertNull($porId[40]['titulo_api_id']);
        $this->assertSame(1, (int) $porId[41]['titulo_existente_id']);
        $this->assertSame(1, (int) $porId[42]['titulo_api_id'], 'Boleto da API conta, até o de teste, para a lista não emitir de novo.');
        $this->assertNull($porId[43]['titulo_api_id'], 'Boleto baixado libera a parcela.');
    }

    public function testApiEmProducaoNaoEmiteQuandoOCnabJaTemBoletoMasSandboxEmite(): void
    {
        $nucleo = new NucleoMemoria();
        $nucleo->boletosForaDaApi['parcela|30'] = ['canal' => 'cnab', 'id' => 5, 'nosso_numero' => '31285570000000030'];
        $provedor = new ProvedorSimulado();
        $registro = new RegistroProvedores();
        $registro->registrar($provedor);
        $emissor = new EmissorTitulo($nucleo, $registro);
        $pedido = new PedidoEmissao('parcela', 30, 1, 'boleto', '450.00', '0.00', '0.00', '0.00', '2027-04-10', 'mensalidade', 'sucesso');

        try {
            $emissor->emitir($this->contexto(AmbienteBancario::Producao), $pedido);
            $this->fail('API emitiu com boleto CNAB ativo.');
        } catch (BancarioException $e) {
            $this->assertSame('boleto_em_outro_canal', $e->codigo);
            $this->assertStringContainsString('pelo arquivo CNAB', $e->getMessage());
        }
        $this->assertSame(0, $provedor->chamadasRegistro);

        $this->assertSame('emitido', $emissor->emitir($this->contexto(AmbienteBancario::Sandbox), $pedido)->situacao);
    }

    private function contexto(AmbienteBancario $ambiente): ContextoIntegracao
    {
        return new ContextoIntegracao('escola-teste', 7, '11111111-1111-1111-1111-111111111111', $ambiente, 1, 'simulado');
    }
}
