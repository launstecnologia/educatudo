<?php

namespace Tests\Modulos;

use App\Core\Database;
use App\Modulos\Bancario\Servicos\LiquidacaoParcelaFinanceira;
use App\Modulos\Cnab\Bb\Services\CnabConciliacaoService;
use App\Modulos\Financeiro\Services\BaixaParcelaService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Baixa manual, retorno CNAB e API bancária quitam a parcela pelo mesmo serviço
 * e deixam a parcela e o pagamento iguais.
 */
final class BaixaParcelaFonteUnicaTest extends TestCase
{
    private Database $db;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite indisponível.');
        }
        $pdo = class_exists(\Pdo\Sqlite::class) ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $agora = static fn () => date('Y-m-d H:i:s');
        $pdo instanceof \Pdo\Sqlite ? $pdo->createFunction('NOW', $agora, 0) : $pdo->sqliteCreateFunction('NOW', $agora, 0);
        $pdo->exec("CREATE TABLE finance_installments (id INTEGER PRIMARY KEY, contract_id INT, status TEXT, valor_cobrado REAL,
            valor_pago REAL, data_pagamento TEXT, updated_at TEXT)");
        $pdo->exec("CREATE TABLE finance_payments (id INTEGER PRIMARY KEY, installment_id INT UNIQUE, valor TEXT, data_pagamento TEXT,
            forma_pagamento TEXT, referencia TEXT, observacoes TEXT, registrado_por INT)");
        $pdo->exec("CREATE TABLE finance_audit (id INTEGER PRIMARY KEY, entidade TEXT, entidade_id INT, acao TEXT, dados_antes TEXT,
            dados_depois TEXT, usuario_id INT, usuario_nome TEXT, ip TEXT)");
        $pdo->exec("CREATE TABLE cnab_titulos (id INTEGER PRIMARY KEY, carteira_id INT, origem_tipo TEXT, origem_id INT, valor_nominal REAL,
            valor_desconto REAL, valor_abatimento REAL, status_bancario TEXT, status_financeiro TEXT, liquidado_em TEXT, registrado_em TEXT, pdf_liberado INT)");
        $pdo->exec("CREATE TABLE cnab_eventos (id INTEGER PRIMARY KEY, titulo_id INT, retorno_item_id INT, tipo TEXT, identidade_evento TEXT,
            valor TEXT, dados_json TEXT, aplicado INT)");
        $pdo->exec("CREATE TABLE cnab_retorno_itens (id INTEGER PRIMARY KEY, status_item TEXT)");
        $pdo->exec("CREATE TABLE cnab_inconsistencias (id INTEGER PRIMARY KEY, retorno_item_id INT, titulo_id INT, tipo TEXT, severidade TEXT, mensagem TEXT)");
        $pdo->exec("CREATE TABLE cnab_carteiras (id INTEGER PRIMARY KEY, ambiente_operacional TEXT)");
        $this->db = Database::createFromPdo($pdo);
        Database::setCurrentInstance($this->db);
    }

    protected function tearDown(): void
    {
        Database::setCurrentInstance(null);
    }

    public function testRetornoCnabQuitaParcelaPeloServicoUnico(): void
    {
        $this->parcela(10, 'pendente', 350.00);
        $this->tituloCnab(1, 10, 350.00);

        $this->assertSame('aplicado', $this->liquidarCnab(1, 1, '350.00', '2027-01-10'));

        $parcela = $this->linha('SELECT status, valor_pago, data_pagamento FROM finance_installments WHERE id = 10');
        $this->assertSame(['pago', 350.0, '2027-01-10'], [$parcela['status'], (float) $parcela['valor_pago'], $parcela['data_pagamento']]);
        $pagamento = $this->linha('SELECT forma_pagamento, referencia, valor FROM finance_payments WHERE installment_id = 10');
        $this->assertSame(['boleto', 'CNAB:ev-1', '350.00'], [$pagamento['forma_pagamento'], $pagamento['referencia'], $pagamento['valor']]);
        $this->assertSame('baixa_cnab', $this->linha('SELECT acao FROM finance_audit WHERE entidade_id = 10')['acao']);
        $this->assertSame('liquidado', $this->linha('SELECT status_bancario FROM cnab_titulos WHERE id = 1')['status_bancario']);
    }

    public function testOsTresCanaisDeixamParcelaEPagamentoIguais(): void
    {
        // Parcela vencida (não só pendente), outro valor e outra data.
        foreach ([21, 22, 23] as $id) {
            $this->parcela($id, 'vencido', 812.45);
        }
        $this->tituloCnab(2, 22, 812.45);

        (new BaixaParcelaService($this->db))->baixar(21, '812.45', '2027-03-05', 'boleto', 'REF', null, null, 'manual');
        $this->liquidarCnab(2, 2, '812.45', '2027-03-05');
        $situacao = (new LiquidacaoParcelaFinanceira($this->db))->quitar('parcela', 23, '812.45', 'boleto', '2027-03-05', 'API:1');

        $this->assertSame('baixada', $situacao);
        $estados = [];
        foreach ([21, 22, 23] as $id) {
            $p = $this->linha("SELECT status, valor_pago, data_pagamento FROM finance_installments WHERE id = $id");
            $f = $this->linha("SELECT valor, data_pagamento, forma_pagamento FROM finance_payments WHERE installment_id = $id");
            $estados[] = [$p['status'], (float) $p['valor_pago'], $p['data_pagamento'], $f['valor'], $f['data_pagamento'], $f['forma_pagamento']];
        }
        $this->assertSame($estados[0], $estados[1]);
        $this->assertSame($estados[0], $estados[2]);
        $this->assertSame(['pago', 812.45, '2027-03-05', '812.45', '2027-03-05', 'boleto'], $estados[0]);
    }

    public function testParcelaJaPagaNaoGanhaSegundoPagamentoEmNenhumCanal(): void
    {
        $this->parcela(30, 'pendente', 100.00);
        $this->tituloCnab(3, 30, 100.00);
        $servico = new BaixaParcelaService($this->db);

        $this->assertSame('baixada', $servico->baixar(30, '100.00', '2027-02-01', 'dinheiro', null, 'caixa', ['id' => 7], 'manual')['situacao']);
        $this->assertSame('ja_paga', $servico->baixar(30, '100.00', '2027-02-02', 'pix')['situacao']);
        $this->assertSame('ja_paga', (new LiquidacaoParcelaFinanceira($this->db))->quitar('parcela', 30, '100.00', 'boleto', '2027-02-03'));
        $this->liquidarCnab(3, 3, '100.00', '2027-02-04');

        $this->assertSame(1, (int) $this->linha('SELECT COUNT(*) AS n FROM finance_payments WHERE installment_id = 30')['n']);
        $this->assertSame('dinheiro', $this->linha('SELECT forma_pagamento FROM finance_payments WHERE installment_id = 30')['forma_pagamento']);
        $this->assertSame('2027-02-01', $this->linha('SELECT data_pagamento FROM finance_installments WHERE id = 30')['data_pagamento']);
        $this->assertSame('pagamento_duplicado', $this->linha('SELECT tipo FROM cnab_inconsistencias WHERE titulo_id = 3')['tipo']);
    }

    public function testParcelaInexistenteViraPendenciaNoCnabEFormaInvalidaViraOutro(): void
    {
        $this->tituloCnab(4, 999, 50.00);
        $this->liquidarCnab(4, 4, '50.00', '2027-02-04');
        $this->assertSame('parcela_nao_encontrada', $this->linha('SELECT tipo FROM cnab_inconsistencias WHERE titulo_id = 4')['tipo']);

        $this->parcela(40, 'pendente', 10.00);
        (new BaixaParcelaService($this->db))->baixar(40, '10,00', '2027-02-05', 'cheque');
        $this->assertSame(['outro', '10.00'], array_values($this->linha('SELECT forma_pagamento, valor FROM finance_payments WHERE installment_id = 40')));
    }

    private function liquidarCnab(int $itemId, int $tituloId, string $valor, string $data): string
    {
        $this->db->insert('INSERT INTO cnab_retorno_itens (id, status_item) VALUES (?, ?)', [$itemId, 'pendente']);
        return (new CnabConciliacaoService($this->db))->aplicarItem([
            'id' => $itemId,
            'titulo_id' => $tituloId,
            'tipo_evento' => 'liquidacao',
            'identidade_evento' => 'ev-' . $itemId,
            'valor_pago' => $valor,
            'data_ocorrencia' => $data,
        ], null);
    }

    private function parcela(int $id, string $status, float $valor): void
    {
        $this->db->insert('INSERT INTO finance_installments (id, contract_id, status, valor_cobrado) VALUES (?,?,?,?)', [$id, 1, $status, $valor]);
    }

    private function tituloCnab(int $id, int $parcelaId, float $valor): void
    {
        $this->db->insert(
            "INSERT INTO cnab_titulos (id, carteira_id, origem_tipo, origem_id, valor_nominal, valor_desconto, valor_abatimento, status_bancario, status_financeiro)
             VALUES (?, 1, 'parcela', ?, ?, 0, 0, 'registrado', 'aberto')",
            [$id, $parcelaId, $valor]
        );
    }

    /** @return array<string,mixed> */
    private function linha(string $sql): array
    {
        return $this->db->fetch($sql) ?: [];
    }
}
