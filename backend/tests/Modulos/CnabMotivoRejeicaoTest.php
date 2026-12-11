<?php

namespace Tests\Modulos;

use App\Core\Database;
use App\Modulos\Cnab\Bb\Layout\ParserCnab240Bb;
use App\Modulos\Cnab\Bb\Services\CnabConciliacaoService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Rejeição do BB no retorno CNAB 240: a pendência diz o motivo em texto, não só o número.
 * Caminho real: arquivo de retorno → ParserCnab240Bb → CnabConciliacaoService → cnab_inconsistencias.
 */
final class CnabMotivoRejeicaoTest extends TestCase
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
        $pdo->exec("CREATE TABLE cnab_titulos (id INTEGER PRIMARY KEY, carteira_id INT, origem_tipo TEXT, origem_id INT, valor_nominal REAL,
            status_bancario TEXT, status_financeiro TEXT, registrado_em TEXT, pdf_liberado INT)");
        $pdo->exec("CREATE TABLE cnab_eventos (id INTEGER PRIMARY KEY, titulo_id INT, retorno_item_id INT, tipo TEXT, identidade_evento TEXT,
            valor TEXT, dados_json TEXT, aplicado INT)");
        $pdo->exec("CREATE TABLE cnab_retorno_itens (id INTEGER PRIMARY KEY, status_item TEXT)");
        $pdo->exec("CREATE TABLE cnab_inconsistencias (id INTEGER PRIMARY KEY, retorno_item_id INT, titulo_id INT, tipo TEXT, severidade TEXT, mensagem TEXT)");
        $pdo->exec("CREATE TABLE cnab_carteiras (id INTEGER PRIMARY KEY, ambiente_operacional TEXT)");
        $pdo->exec("INSERT INTO cnab_titulos (id, carteira_id, origem_tipo, origem_id, valor_nominal, status_bancario) VALUES (1, 1, 'parcela', 10, 350, 'enviado')");
        $this->db = Database::createFromPdo($pdo);
        Database::setCurrentInstance($this->db);
    }

    protected function tearDown(): void
    {
        Database::setCurrentInstance(null);
    }

    /** (a) Entrada rejeitada com dois motivos: CPF do pagador e CEP. */
    public function testEntradaRejeitadaDizOMotivoEmTexto(): void
    {
        $msg = $this->aplicar('03', '4648');
        $this->assertSame(
            'Entrada rejeitada pelo BB. Motivo: 46 - tipo ou número de inscrição (CPF/CNPJ) do pagador inválido; 48 - CEP inválido. Corrija o cadastro e emita um novo título para a parcela.',
            $msg
        );
        $this->assertSame('rejeitado', $this->db->fetch('SELECT status_bancario FROM cnab_titulos WHERE id = 1')['status_bancario']);
    }

    /** (b) Instrução rejeitada (26) deixa de ser "ocorrência desconhecida"; código fora da tabela não some. */
    public function testInstrucaoRejeitadaTambemDizOMotivo(): void
    {
        $msg = $this->aplicar('26', '2977');
        $this->assertSame(
            'Instrução rejeitada pelo BB. Motivo: 29 - valor do desconto maior ou igual ao valor do título; 77 - código fora da tabela (ver manual CNAB 240 do BB)',
            $msg
        );
    }

    /** (c) Movimento que não é rejeição continua pedindo revisão sem traduzir o código como rejeição. */
    public function testOutroMovimentoNaoUsaATabelaDeRejeicao(): void
    {
        $this->assertSame('Ocorrência desconhecida aguardando revisão.', $this->aplicar('15', '46'));
    }

    private function aplicar(string $movimento, string $motivo): string
    {
        $r = (new ParserCnab240Bb())->interpretar($this->retorno($movimento, $motivo));
        $this->assertTrue($r['ok'], implode('; ', $r['erros']));
        $item = $r['itens'][0] + ['id' => 1, 'titulo_id' => 1];
        $this->db->insert('INSERT INTO cnab_retorno_itens (id, status_item) VALUES (1, ?)', ['pendente']);
        (new CnabConciliacaoService($this->db))->aplicarItem($item, null);
        return (string) $this->db->fetch('SELECT mensagem FROM cnab_inconsistencias ORDER BY id DESC LIMIT 1')['mensagem'];
    }

    private function retorno(string $movimento, string $motivo): string
    {
        $header = str_pad('00100000' . str_repeat(' ', 9) . '2' . '12345678000199' . '001234567', 240);
        $t = '0010001' . '3' . '00001' . 'T' . ' ' . $movimento
            . str_pad('', 20) . str_pad('12345670000000042', 20) . '7' . str_pad('P42', 15) . '10012027' . '000000000035000';
        $t = str_pad(str_pad($t, 198) . '000000000000250' . str_pad($motivo, 10, '0', STR_PAD_RIGHT), 240);
        $u = str_pad('0010001' . '3' . '00002' . 'U' . ' ' . $movimento . str_repeat('0', 90) . str_repeat('0', 30) . '10012027' . '11012027', 240);
        $trailer = str_pad('00199999' . str_repeat(' ', 9) . '000001' . '000004', 240);
        return $header . "\r\n" . $t . "\r\n" . $u . "\r\n" . $trailer . "\r\n";
    }
}
