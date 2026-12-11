<?php

use App\Core\Database;
use App\Core\Logger;
use App\Middleware\AuditMiddleware;
use PHPUnit\Framework\TestCase;

/**
 * Trilha de auditoria (logs_auditoria): continua registrando toda ação, mas
 *  - arquivo em base64 no corpo (foto da redação, até 24 MB por linha no XDQ) vira resumo
 *    com tipo, tamanho e sha256;
 *  - sinais automáticos da tela (presença do aluno, heartbeat do jogo) não entram.
 * Nada do que já está gravado é alterado.
 */
final class AuditoriaSemArquivosTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::connect('sqlite::memory:') : new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('CREATE TABLE logs_auditoria (id INTEGER PRIMARY KEY, user_id INTEGER, user_role TEXT, ip_address TEXT,
            action TEXT, resource_accessed TEXT, request_payload TEXT, created_at TEXT)');
        $agora = fn () => date('Y-m-d H:i:s');
        if ($this->pdo instanceof \Pdo\Sqlite) {
            $this->pdo->createFunction('NOW', $agora, 0);
        } else {
            $this->pdo->sqliteCreateFunction('NOW', $agora, 0);
        }
        Database::setCurrentInstance(Database::createFromPdo($this->pdo));
    }

    protected function tearDown(): void
    {
        Database::setCurrentInstance(null);
    }

    private function jpeg(int $bytes): string
    {
        return "\xFF\xD8\xFF\xE0" . str_repeat("\x11\x22\x33", intdiv($bytes, 3));
    }

    /** (a) Caso do XDQ: redação com foto JPEG em base64; texto e título continuam inteiros. */
    public function testRedacaoGuardaTextoEResumeAFoto(): void
    {
        $foto = $this->jpeg(300000);
        $texto = "Segundo a Constituição, a educação é direito de todos.\nParágrafo 2: ...";
        Logger::logAudit('CREATE_JORNADA-REDACAO', '/jornada-redacao/51', [
            '_token' => 'abc',
            'essay_title' => 'Minha redação',
            'content_text' => $texto,
            'content_image_mime' => 'image/jpeg',
            'content_image_base64' => base64_encode($foto),
        ], 7, 'aluno', '10.0.0.1');

        $row = $this->pdo->query('SELECT * FROM logs_auditoria')->fetch();
        $p = json_decode($row['request_payload'], true);
        $this->assertSame('CREATE_JORNADA-REDACAO', $row['action']);
        $this->assertSame('/jornada-redacao/51', $row['resource_accessed']);
        $this->assertSame('Minha redação', $p['essay_title']);
        $this->assertSame($texto, $p['content_text']);
        $this->assertSame('[REDACTED]', $p['_token']);
        $this->assertSame([
            'arquivo_omitido_do_log' => true,
            'tipo' => 'image/jpeg',
            'bytes' => strlen($foto),
            'sha256' => hash('sha256', $foto),
        ], $p['content_image_base64']);
        $this->assertLessThan(2000, strlen($row['request_payload']));
    }

    /** (b) Regra geral: PNG, data URI, aninhado, quebras de linha; textos e valores curtos ficam. */
    public function testRegraGeralDoResumo(): void
    {
        $png = "\x89PNG\r\n\x1a\n" . str_repeat('x', 5000);
        $pdf = '%PDF-1.4' . str_repeat('y', 5000);
        $entrada = [
            'image_base64' => base64_encode($png),
            'anexos' => [['arquivo' => 'data:application/pdf;base64,' . chunk_split(base64_encode($pdf), 76, "\r\n")]],
            'resposta' => str_repeat('O aluno respondeu corretamente a questão. ', 100),   // texto longo
            'hash_curto' => base64_encode('abc'),                                           // base64 curto
            'json' => json_encode(array_fill(0, 200, ['a' => 1])),                          // JSON longo
            'nota' => 7.5,
            'lista' => [1, 2, 3],
        ];
        $saida = Logger::resumirArquivosNoPayload($entrada);

        $this->assertSame('image/png', $saida['image_base64']['tipo']);
        $this->assertSame(strlen($png), $saida['image_base64']['bytes']);
        $this->assertSame('application/pdf', $saida['anexos'][0]['arquivo']['tipo']);
        $this->assertSame(hash('sha256', $pdf), $saida['anexos'][0]['arquivo']['sha256']);
        foreach (['resposta', 'hash_curto', 'json', 'nota', 'lista'] as $k) {
            $this->assertSame($entrada[$k], $saida[$k], $k);
        }
    }

    /** Toda ação continua registrada; só os sinais automáticos (caminho exato) ficam de fora. */
    public function testSinaisAutomaticosForaDaAuditoriaEAcoesDentro(): void
    {
        $mw = (new ReflectionClass(AuditMiddleware::class))->newInstanceWithoutConstructor();
        $deveLogar = new ReflectionMethod($mw, 'shouldLogRequest');

        $this->assertFalse($deveLogar->invoke($mw, 'POST', '/api/aluno/presenca'));
        $this->assertFalse($deveLogar->invoke($mw, 'POST', '/api/aluno/presenca/'));
        $this->assertFalse($deveLogar->invoke($mw, 'POST', '/jogo-milhao/heartbeat'));

        foreach (['/jornadas/salvar-tempo-etapa', '/mural-recados/marcar-visto', '/jornadas/responder-exercicio-modulo',
                     '/api/aluno/presenca-extra', '/login', '/admin/students/5/edit'] as $rota) {
            $this->assertTrue($deveLogar->invoke($mw, 'POST', $rota), $rota);
        }
        $this->assertTrue($deveLogar->invoke($mw, 'GET', '/admin/students'));
        $this->assertFalse($deveLogar->invoke($mw, 'GET', '/aluno/dashboard'));
    }
}
