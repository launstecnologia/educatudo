<?php

use App\Core\MysqlProvisioningService as Migrations;
use App\Modulos\EducaMail\Services\CampanhaService;
use App\Modulos\EducaMail\Services\ConfiguracaoEscolaService;
use App\Modulos\EducaMail\Services\Contexto;
use App\Modulos\EducaMail\Services\DescadastroService;
use App\Modulos\EducaMail\Services\EducaMailService;
use App\Modulos\EducaMail\Services\FilaService;
use App\Modulos\EducaMail\Services\LogsOciService;
use App\Modulos\EducaMail\Services\QuotaService;
use App\Modulos\EducaMail\Services\SupressaoService;
use App\Modulos\EducaMail\Suporte\Cofre;
use App\Modulos\EducaMail\Transporte\FabricaTransporte;
use App\Modulos\EducaMail\Transporte\MensagemPronta;
use App\Modulos\EducaMail\Transporte\ResultadoTransporte;
use App\Modulos\EducaMail\Transporte\TransporteEmail;
use PHPUnit\Framework\TestCase;

/**
 * Integração com MySQL descartável (Compose local): EDUCAMAIL_MYSQL_TESTE=1 EDUCAMAIL_SENHA_TESTE=<senha root>.
 * Cria master + duas escolas, aplica as migrations reais pelo MysqlProvisioningService e desfaz tudo no fim.
 */
final class EducaMailMysqlTest extends TestCase
{
    private const MIG = '2026_12_06_educamail';

    private PDO $servidor;
    private array $bases = [];
    private array $pdo = [];
    private TransporteRoteirizado $transporte;

    protected function setUp(): void
    {
        if (getenv('EDUCAMAIL_MYSQL_TESTE') !== '1') {
            self::markTestSkipped('Requer MySQL descartável do Compose local (EDUCAMAIL_MYSQL_TESTE=1).');
        }
        Cofre::definirChaveParaTeste(str_repeat('t', 32));
        date_default_timezone_set('America/Sao_Paulo');
        $prefixo = 'teste_em_' . bin2hex(random_bytes(5));
        $this->servidor = new PDO('mysql:host=mysql', 'root', (string) getenv('EDUCAMAIL_SENHA_TESTE'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (['master', 'a', 'b'] as $papel) {
            $base = $prefixo . '_' . $papel;
            $this->servidor->exec("CREATE DATABASE `$base`");
            $this->bases[$papel] = $base;
            $this->pdo[$papel] = self::conectar($base);
        }
        $m = $this->pdo['master'];
        $m->exec('CREATE TABLE migrations_escolas (escola_id INT, migration_name VARCHAR(255), PRIMARY KEY(escola_id, migration_name))');
        $m->exec('CREATE TABLE escolas (id INT PRIMARY KEY, nome VARCHAR(255), slug VARCHAR(100), ativo INT DEFAULT 1)');
        $m->exec("INSERT INTO escolas VALUES (1, 'Escola A', 'escola-a', 1), (2, 'Escola B', 'escola-b', 1)");
        Migrations::runMasterMigrationsSelected($m, [self::MIG . '_master.sql']);
        Migrations::runTenantMigrationsSelected($m, $this->pdo['a'], 1, [self::MIG . '.sql']);
        Migrations::runTenantMigrationsSelected($m, $this->pdo['b'], 2, [self::MIG . '.sql']);

        $m->exec("UPDATE educamail_provedor SET estado = 'ativo', remetente_institucional = 'nao-responda@plataforma.exemplo', limite_global_minuto = 1000 WHERE id = 1");
        $m->exec("INSERT INTO educamail_escolas (escola_id, habilitado, url_publica) VALUES (1, 1, 'https://a.exemplo'), (2, 1, 'https://b.exemplo')");
        $m->exec("INSERT INTO educamail_dominios (id, escola_id, dominio, tipo, estado) VALUES (1, 1, 'a.exemplo', 'proprio', 'ativo'), (2, 2, 'b.exemplo', 'proprio', 'ativo')");
        $m->exec("INSERT INTO educamail_remetentes_aprovados (dominio_id, escola_id, email, oci_estado) VALUES (1, 1, 'contato@a.exemplo', 'ACTIVE'), (2, 2, 'contato@b.exemplo', 'ACTIVE')");
        foreach (['a', 'b'] as $papel) {
            $this->pdo[$papel]->exec("UPDATE educamail_config SET modalidade = 'dominio_proprio', estado = 'ativo', dominio = '$papel.exemplo' WHERE id = 1");
            $this->pdo[$papel]->exec("UPDATE educamail_remetentes SET email = 'contato@$papel.exemplo', nome = 'Escola " . strtoupper($papel) . "' WHERE departamento = 'geral'");
        }
        Contexto::definirMasterPdo($m);
        $this->transporte = new TransporteRoteirizado();
        FabricaTransporte::definirParaTeste($this->transporte);
    }

    protected function tearDown(): void
    {
        FabricaTransporte::definirParaTeste(null);
        Contexto::definirMasterPdo(null);
        Cofre::definirChaveParaTeste(null);
        foreach ($this->bases as $base) {
            $this->servidor->exec("DROP DATABASE IF EXISTS `$base`");
        }
    }

    private static function conectar(string $base): PDO
    {
        $pdo = new PDO("mysql:host=mysql;dbname=$base;charset=utf8mb4", 'root', (string) getenv('EDUCAMAIL_SENHA_TESTE'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("SET time_zone = '-03:00'");
        return $pdo;
    }

    private function ctx(string $papel = 'a'): Contexto
    {
        return new Contexto($papel === 'a' ? 1 : 2, $this->pdo[$papel], $this->pdo['master']);
    }

    private function valor(string $papel, string $sql): mixed
    {
        return $this->pdo[$papel]->query($sql)->fetchColumn();
    }

    private function pedido(array $extra = []): array
    {
        return $extra + ['modulo' => 'financeiro', 'evento' => 'cobranca', 'categoria' => 'transacional', 'departamento' => 'financeiro',
            'para' => 'pai@exemplo.com', 'assunto' => 'Boleto', 'html' => '<p>Olá</p>', 'chave_idempotencia' => 'boleto-1'];
    }

    public function testIdempotenciaEnvioEIsolamentoPorEscola(): void
    {
        $servico = new EducaMailService($this->ctx());
        $r1 = $servico->enfileirar($this->pedido());
        $r2 = $servico->enfileirar($this->pedido());
        self::assertSame($r1[0]['id'], $r2[0]['id']);
        self::assertTrue($r2[0]['duplicada']);
        self::assertEquals(1, $this->valor('a', 'SELECT COUNT(*) FROM educamail_mensagens'));
        self::assertEquals(0, $this->valor('b', 'SELECT COUNT(*) FROM educamail_mensagens'));
        self::assertSame('Olá', $this->valor('a', 'SELECT corpo_texto FROM educamail_mensagens'));

        $this->transporte->roteiro = [ResultadoTransporte::aceito('env-1')];
        $stats = (new FilaService($this->ctx()))->processar();
        self::assertSame(1, $stats['aceitas']);
        $m = $this->pdo['a']->query('SELECT * FROM educamail_mensagens')->fetch();
        self::assertSame('accepted', $m['estado']);
        self::assertSame('env-1', $m['id_provedor']);
        self::assertSame('contato@a.exemplo', $m['remetente_email']);
        self::assertSame(['escola' => 1, 'mensagem' => (int) $m['id']], FilaService::lerMessageId($m['message_id_header']));
        self::assertSame('Escola A', $this->transporte->enviadas[0]->deNome);
        self::assertSame([], $this->transporte->enviadas[0]->cabecalhos, 'transacional sem List-Unsubscribe');
        self::assertEquals(1, $this->valor('master', "SELECT aceitos FROM educamail_uso_diario WHERE escola_id = 1 AND categoria = 'transacional'"));
        self::assertEquals(0, (new FilaService($this->ctx('b')))->processar()['processadas']);
    }

    public function testRetryDlqIncertoLeaseEExpiracao(): void
    {
        $servico = new EducaMailService($this->ctx());
        $id = $servico->enfileirar($this->pedido(['chave_idempotencia' => 'r1']))[0]['id'];
        $this->pdo['a']->exec("UPDATE educamail_mensagens SET max_tentativas = 2 WHERE id = $id");
        $fila = new FilaService($this->ctx());

        $this->transporte->roteiro = [ResultadoTransporte::transitorio('503')];
        $fila->processar();
        $m = $this->pdo['a']->query("SELECT estado, tentativas, disponivel_em > NOW() AS futuro FROM educamail_mensagens WHERE id = $id")->fetch();
        self::assertSame(['estado' => 'deferred', 'tentativas' => 1, 'futuro' => 1], array_map(fn($v) => is_numeric($v) ? (int) $v : $v, $m));
        self::assertEquals(0, $this->valor('master', "SELECT reservados FROM educamail_uso_diario WHERE escola_id = 1 AND categoria = 'transacional'"), 'falha transitória devolve a quota');

        $this->pdo['a']->exec("UPDATE educamail_mensagens SET disponivel_em = NOW() WHERE id = $id");
        $this->transporte->roteiro = [ResultadoTransporte::transitorio('503')];
        $fila->processar();
        self::assertSame(['failed', 1], array_values(array_map(fn($v) => is_numeric($v) ? (int) $v : $v, $this->pdo['a']->query("SELECT estado, na_dlq FROM educamail_mensagens WHERE id = $id")->fetch())));

        $fila->reprocessar($id, 9);
        self::assertSame('queued', $this->valor('a', "SELECT estado FROM educamail_mensagens WHERE id = $id"));

        $this->transporte->roteiro = [ResultadoTransporte::incerto('timeout após envio')];
        $fila->processar();
        self::assertSame('unknown', $this->valor('a', "SELECT estado FROM educamail_mensagens WHERE id = $id"));
        try {
            $fila->reprocessar($id, 9);
            self::fail('unknown sem confirmação');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $id2 = $servico->enfileirar($this->pedido(['chave_idempotencia' => 'r2']))[0]['id'];
        $id3 = $servico->enfileirar($this->pedido(['chave_idempotencia' => 'r3']))[0]['id'];
        $this->pdo['a']->exec("UPDATE educamail_mensagens SET estado = 'processing', fase = 'submetendo', bloqueado_ate = NOW() - INTERVAL 1 MINUTE WHERE id = $id2");
        $this->pdo['a']->exec("UPDATE educamail_mensagens SET estado = 'processing', fase = 'preparando', bloqueado_ate = NOW() - INTERVAL 1 MINUTE WHERE id = $id3");
        $fila->recuperarLeases();
        self::assertSame('unknown', $this->valor('a', "SELECT estado FROM educamail_mensagens WHERE id = $id2"), 'lease vencida durante submissão nunca é reenviada às cegas');
        self::assertSame('deferred', $this->valor('a', "SELECT estado FROM educamail_mensagens WHERE id = $id3"));

        $otp = $servico->enfileirar($this->pedido(['chave_idempotencia' => 'otp', 'categoria' => 'critica', 'expira_em' => date('Y-m-d H:i:s', time() - 60)]))[0]['id'];
        $fila->expirar();
        self::assertSame('failed', $this->valor('a', "SELECT estado FROM educamail_mensagens WHERE id = $otp"));
        self::assertSame('failed', $this->valor('a', "SELECT estado FROM educamail_destinatarios WHERE mensagem_id = $otp"));
    }

    public function testQuotaAdiaSemGastarTentativaESuspensaoComFallbackCritico(): void
    {
        $this->pdo['master']->exec('UPDATE educamail_escolas SET limite_diario_transacional = 1 WHERE escola_id = 1');
        $servico = new EducaMailService($this->ctx());
        $servico->enfileirar($this->pedido(['chave_idempotencia' => 'q1']));
        $id2 = $servico->enfileirar($this->pedido(['chave_idempotencia' => 'q2']))[0]['id'];
        $this->transporte->roteiro = [ResultadoTransporte::aceito('x')];
        (new FilaService($this->ctx()))->processar();
        $m = $this->pdo['a']->query("SELECT estado, tentativas, erro_sanitizado FROM educamail_mensagens WHERE id = $id2")->fetch();
        self::assertSame('deferred', $m['estado']);
        self::assertEquals(0, $m['tentativas']);
        self::assertStringContainsString('limite_diario', $m['erro_sanitizado']);

        $this->pdo['master']->exec("UPDATE educamail_escolas SET suspenso = 1, motivo_suspensao = 'abuso' WHERE escola_id = 1");
        $this->pdo['master']->exec("INSERT INTO educamail_remetentes_aprovados (dominio_id, email, oci_estado) VALUES (1, 'nao-responda@plataforma.exemplo', 'ACTIVE')");
        $transacional = $servico->enfileirar($this->pedido(['chave_idempotencia' => 's1', 'categoria' => 'transacional']))[0]['id'];
        $critica = $servico->enfileirar($this->pedido(['chave_idempotencia' => 's2', 'categoria' => 'critica']))[0]['id'];
        $this->transporte->roteiro = [ResultadoTransporte::aceito('y')];
        (new FilaService($this->ctx()))->processar();
        self::assertSame('deferred', $this->valor('a', "SELECT estado FROM educamail_mensagens WHERE id = $transacional"));
        $c = $this->pdo['a']->query("SELECT estado, remetente_email, provedor FROM educamail_mensagens WHERE id = $critica")->fetch();
        self::assertSame(['accepted', 'nao-responda@plataforma.exemplo', 'teste_institucional'], array_values($c));
    }

    public function testQuotaAtomicaComProcessosConcorrentes(): void
    {
        $this->pdo['master']->exec('UPDATE educamail_escolas SET limite_diario_transacional = 15, limite_por_minuto = 1000 WHERE escola_id = 1');
        $script = sys_get_temp_dir() . '/educamail_quota_' . bin2hex(random_bytes(4)) . '.php';
        $autoload = var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true);
        $base = var_export($this->bases['master'], true);
        file_put_contents($script, "<?php require $autoload;\n\$pdo = new PDO('mysql:host=mysql;dbname=' . $base, 'root', getenv('EDUCAMAIL_SENHA_TESTE'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);\n"
            . "\$q = new \\App\\Modulos\\EducaMail\\Services\\QuotaService(\$pdo); \$c = \$pdo->query('SELECT * FROM educamail_escolas WHERE escola_id = 1')->fetch(); \$p = \$pdo->query('SELECT * FROM educamail_provedor')->fetch(); \$ok = 0;\n"
            . "for (\$i = 0; \$i < 10; \$i++) { for (\$t = 0; \$t < 5; \$t++) { try { \$ok += \$q->reservar(1, 'transacional', \$c, \$p) === null ? 1 : 0; break; } catch (PDOException \$e) { if (\$e->getCode() !== '40001') throw \$e; usleep(2000); } } }\necho \$ok;");
        $processos = [];
        try {
            for ($i = 0; $i < 4; $i++) {
                $processos[] = proc_open([PHP_BINARY, $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                $saidas[$i] = $pipes;
            }
            $total = 0;
            foreach ($processos as $i => $p) {
                $out = stream_get_contents($saidas[$i][1]);
                $err = stream_get_contents($saidas[$i][2]);
                proc_close($p);
                self::assertSame('', $err);
                $total += (int) $out;
            }
        } finally {
            @unlink($script);
        }
        self::assertSame(15, $total, '40 tentativas concorrentes, limite 15');
        self::assertEquals(15, $this->valor('master', "SELECT reservados FROM educamail_uso_diario WHERE escola_id = 1 AND categoria = 'transacional'"));
    }

    public function testSupressaoLogsForaDeOrdemDedupeEIsolamento(): void
    {
        $ctx = $this->ctx();
        (new SupressaoService($ctx))->registrar('ruim@exemplo.com', 'hard_bounce', 'todos', 'teste');
        $r = (new EducaMailService($ctx))->enfileirar($this->pedido(['para' => 'ruim@exemplo.com', 'chave_idempotencia' => 'sup']));
        self::assertSame('suppressed', $r[0]['estado']);

        (new SupressaoService($ctx))->registrar('soft@exemplo.com', 'soft_bounce', 'todos', 'teste');
        self::assertNull((new SupressaoService($ctx))->motivo('soft@exemplo.com', 'transacional'), 'um soft bounce não suprime');
        (new SupressaoService($ctx))->registrar('soft@exemplo.com', 'soft_bounce', 'todos', 'teste');
        (new SupressaoService($ctx))->registrar('soft@exemplo.com', 'soft_bounce', 'todos', 'teste');
        self::assertSame('soft_bounce', (new SupressaoService($ctx))->motivo('soft@exemplo.com', 'transacional'));

        $id = (new EducaMailService($ctx))->enfileirar($this->pedido(['chave_idempotencia' => 'log']))[0]['id'];
        $this->transporte->roteiro = [ResultadoTransporte::aceito('e')];
        (new FilaService($ctx))->processar();
        $mid = (string) $this->valor('a', "SELECT message_id_header FROM educamail_mensagens WHERE id = $id");
        $logs = new LogsOciService($this->pdo['master']);
        $relay = ['id' => 'ev-relay', 'time' => '2026-12-06T12:00:05Z', 'type' => 'com.oraclecloud.emaildelivery.emaildomain.outboundrelayed',
            'data' => ['action' => 'relay', 'messageId' => $mid, 'recipient' => 'pai@exemplo.com']];
        $accept = ['logContent' => ['id' => 'ev-accept', 'time' => '2026-12-06T12:00:00Z', 'type' => 'com.oraclecloud.emaildelivery.emaildomain.outboundaccepted',
            'data' => ['action' => 'accept', 'messageId' => $mid, 'recipient' => 'pai@exemplo.com']]];
        self::assertTrue($logs->registrar($relay));
        self::assertFalse($logs->registrar($relay), 'dedupe pelo id do evento');
        self::assertTrue($logs->registrar($accept));
        $forjado = ['id' => 'ev-forjado', 'data' => ['action' => 'bounce', 'errorType' => 'hard', 'messageId' => str_replace('em-1-', 'em-2-', $mid), 'recipient' => 'pai@exemplo.com']];
        self::assertTrue($logs->registrar($forjado));
        self::assertEquals(1, $this->valor('master', "SELECT conciliado FROM educamail_eventos_oci WHERE evento_id = 'ev-forjado'"), 'Message-ID com HMAC inválido não aponta para escola');
        self::assertSame([1], $logs->escolasPendentes());
        self::assertSame(2, $logs->conciliarEscola($ctx));
        self::assertSame('relayed', $this->valor('a', "SELECT estado FROM educamail_mensagens WHERE id = $id"), 'accept atrasado não regride relay');
        self::assertEquals(2, $this->valor('a', "SELECT COUNT(*) FROM educamail_eventos WHERE mensagem_id = $id AND origem = 'oci_logs'"));

        $bounce = ['id' => 'ev-bounce', 'time' => '2026-12-06T12:01:00Z', 'data' => ['action' => 'bounce', 'errorType' => 'hard', 'messageId' => $mid, 'recipient' => 'pai@exemplo.com', 'bounceCode' => '5.1.1']];
        $logs->registrar($bounce);
        $logs->conciliarEscola($ctx);
        self::assertSame('bounced', $this->valor('a', "SELECT estado FROM educamail_mensagens WHERE id = $id"));
        self::assertSame('hard_bounce', (new SupressaoService($ctx))->motivo('pai@exemplo.com', 'critica'));
        self::assertEquals(1, $this->valor('master', "SELECT COUNT(*) FROM educamail_supressoes_globais WHERE email = 'pai@exemplo.com'"));
        self::assertEquals(0, $this->valor('b', 'SELECT COUNT(*) FROM educamail_eventos'));
        self::assertEquals(0, $this->valor('b', 'SELECT COUNT(*) FROM educamail_supressoes'));

        $idB = (new EducaMailService($this->ctx('b')))->enfileirar($this->pedido(['para' => 'outro@exemplo.com', 'chave_idempotencia' => 'b1']))[0]['id'];
        $falsoParaB = ['id' => 'ev-b', 'data' => ['action' => 'relay', 'messageId' => FilaService::messageId(2, $idB, 'b.exemplo')]];
        $logs->registrar($falsoParaB);
        $logs->conciliarEscola($this->ctx('b'));
        self::assertSame('queued', $this->valor('b', "SELECT estado FROM educamail_mensagens WHERE id = $idB"), 'evento cujo Message-ID não bate com a mensagem gravada é ignorado');
    }

    public function testCampanhaAprovacaoPausaRetomadaEDescadastro(): void
    {
        $t = $this->pdo['a'];
        $t->exec('CREATE TABLE usuarios (id INT PRIMARY KEY, nome VARCHAR(255), email VARCHAR(255), ativo TINYINT(1))');
        $t->exec("INSERT INTO usuarios VALUES (1, 'Ana', 'ana@exemplo.com', 1), (2, 'Bia', 'bia@exemplo.com', 1), (3, 'Cid', 'cid@exemplo.com', 1)");
        (new SupressaoService($this->ctx()))->registrar('cid@exemplo.com', 'manual', 'todos', 'teste');
        $campanhas = new CampanhaService($this->ctx());
        $id = $campanhas->salvar(null, ['nome' => 'Festa junina', 'assunto' => 'Convite', 'html' => '<p>Venha!</p><script>x</script>', 'publicos' => ['administradores'], 'base_legal' => 'legitimo_interesse'], 1);
        self::assertStringNotContainsString('script', (string) $this->valor('a', "SELECT html FROM educamail_campanhas WHERE id = $id"));
        self::assertSame(['total' => 3, 'elegiveis' => 2, 'excluidos' => ['manual' => 1]], $campanhas->previa($id));
        $campanhas->solicitarAprovacao($id, 1);
        try {
            $campanhas->aprovar($id, 1, false);
            self::fail('autor aprovou a própria campanha');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        $campanhas->salvar($id, ['nome' => 'Festa junina', 'assunto' => 'Convite!', 'html' => '<p>Venha!</p>', 'publicos' => ['administradores'], 'base_legal' => 'legitimo_interesse'], 2);
        $campanhas->solicitarAprovacao($id, 2);
        try {
            $campanhas->aprovar($id, 2, false);
            self::fail('quem editou por último aprovou o próprio conteúdo');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        $campanhas->aprovar($id, 3, false);
        $campanhas->agendar($id, date('Y-m-d H:i:s'), 2);
        self::assertSame(['iniciadas' => 1, 'enfileiradas' => 1, 'concluidas' => 0], $campanhas->processar(1));
        $campanhas->pausar($id, 2);
        self::assertEquals(0, $this->valor('a', "SELECT COUNT(*) FROM educamail_mensagens WHERE campanha_id = $id AND estado = 'queued'"));
        self::assertEquals(2, $this->valor('a', "SELECT COUNT(*) FROM educamail_campanha_destinatarios WHERE campanha_id = $id AND estado = 'pendente'"));
        $campanhas->retomar($id, 2);
        self::assertSame(2, $campanhas->processar(10)['enfileiradas']);

        $this->transporte->roteiro = [ResultadoTransporte::aceito('c1'), ResultadoTransporte::aceito('c2')];
        (new FilaService($this->ctx()))->processar();
        $enviada = $this->transporte->enviadas[0];
        self::assertStringStartsWith('<https://a.exemplo/educamail/descadastro/', $enviada->cabecalhos['List-Unsubscribe']);
        self::assertSame('List-Unsubscribe=One-Click', $enviada->cabecalhos['List-Unsubscribe-Post']);
        self::assertStringContainsString('Descadastrar', $enviada->html);
        self::assertSame(1, $campanhas->processar()['concluidas']);

        preg_match('#descadastro/([^>]+)>#', $enviada->cabecalhos['List-Unsubscribe'], $m);
        $alvo = DescadastroService::validar($m[1]);
        self::assertSame(1, $alvo['escola']);
        self::assertNotNull(DescadastroService::aplicar($t, $alvo['mensagem'], 'one_click'));
        DescadastroService::aplicar($t, $alvo['mensagem'], 'one_click');
        self::assertEquals(1, $this->valor('a', 'SELECT COUNT(*) FROM educamail_descadastros'));
        $email = (string) $this->valor('a', 'SELECT email FROM educamail_descadastros');
        self::assertSame('descadastro', (new SupressaoService($this->ctx()))->motivo($email, 'marketing'));
        self::assertNull((new SupressaoService($this->ctx()))->motivo($email, 'transacional'), 'descadastro de marketing não bloqueia transacional');
        $rel = $campanhas->relatorio($id);
        self::assertEquals(2, $rel['mensagens']['accepted']);
        self::assertEquals(1, $rel['mensagens']['cancelled'], 'só o lote enfileirado antes da pausa');
        self::assertEquals(1, $rel['exclusoes']['manual']);
    }

    public function testConfiguracaoExigeTesteAntesDeAtivarERollback(): void
    {
        $this->pdo['a']->exec("UPDATE educamail_config SET estado = 'pronto_teste', ultimo_teste_ok = NULL WHERE id = 1");
        $cfg = new ConfiguracaoEscolaService($this->ctx());
        try {
            $cfg->ativar(1);
            self::fail('ativou sem teste');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        $this->transporte->roteiro = [ResultadoTransporte::aceito('teste')];
        $r = (new \App\Modulos\EducaMail\Services\TesteEnvioService($this->ctx()))->executar('diretor@exemplo.com', 1);
        self::assertTrue($r['ok'], $r['mensagem']);
        $cfg->ativar(1);
        self::assertSame('ativo', $cfg->config()['estado']);
        self::assertSame('ativo', $this->valor('master', 'SELECT estado FROM educamail_escolas WHERE escola_id = 1'));
        self::assertTrue(\App\Modulos\EducaMail\Services\RoteadorLegado::configAtiva($this->pdo['a']));

        foreach (['master' => '_master_rollback.sql', 'a' => '_rollback.sql', 'b' => '_rollback.sql'] as $papel => $sufixo) {
            foreach (Migrations::splitSqlStatements(file_get_contents(dirname(__DIR__, 2) . '/database/migrations/' . self::MIG . $sufixo)) as $sql) {
                $this->pdo[$papel]->exec($sql);
            }
            self::assertEmpty($this->pdo[$papel]->query("SHOW TABLES LIKE 'educamail_%'")->fetchAll(), $papel);
        }
        self::assertFalse(\App\Modulos\EducaMail\Services\RoteadorLegado::configAtiva($this->pdo['a']), 'sem tabelas o legado segue');
    }

    public function testDesativarDrenaFilaEEscolaDesabilitadaNoMasterNaoDesvia(): void
    {
        $roteador = \App\Modulos\EducaMail\Services\RoteadorLegado::class;
        $m = $this->pdo['master'];
        self::assertTrue($roteador::habilitadoNoMaster($m, 1));
        $id = (new EducaMailService($this->ctx()))->enfileirar($this->pedido(['chave_idempotencia' => 'd1']))[0]['id'];
        $this->pdo['a']->exec("UPDATE educamail_config SET ativado_em = NOW() WHERE id = 1");
        (new ConfiguracaoEscolaService($this->ctx()))->desativar(1);
        self::assertFalse($roteador::configAtiva($this->pdo['a']), 'novos e-mails voltam ao legado');

        $this->transporte->roteiro = [ResultadoTransporte::aceito('d')];
        (new FilaService($this->ctx()))->processar();
        self::assertSame('accepted', $this->valor('a', "SELECT estado FROM educamail_mensagens WHERE id = $id"), 'o que já estava na fila sai');
        $this->pdo['a']->exec("UPDATE educamail_mensagens SET provedor = 'oci_https_institucional' WHERE id = $id");
        self::assertSame('oci_https_institucional', $this->valor('a', "SELECT provedor FROM educamail_mensagens WHERE id = $id"));

        $m->exec('UPDATE educamail_escolas SET habilitado = 0 WHERE escola_id = 1');
        self::assertFalse($roteador::habilitadoNoMaster($m, 1), 'sem liberação da plataforma o legado não desvia para a fila');
        self::assertFalse($roteador::habilitadoNoMaster($m, 99));
    }

    public function testViewsDaEscolaRenderizamComDadosReais(): void
    {
        if (!defined('URL')) {
            define('URL', 'https://a.exemplo');
        }
        $t = $this->pdo['a'];
        $t->exec('CREATE TABLE usuarios (id INT PRIMARY KEY, nome VARCHAR(255), email VARCHAR(255), ativo TINYINT(1))');
        $t->exec('CREATE TABLE turmas (id INT PRIMARY KEY, nome VARCHAR(255), ano_letivo INT, ativo TINYINT(1))');
        $t->exec("INSERT INTO usuarios VALUES (1, 'Ana', 'ana@exemplo.com', 1)");
        $t->exec("INSERT INTO turmas VALUES (1, '6º A', 2026, 1)");
        $ctx = $this->ctx();
        $id = (new EducaMailService($ctx))->enfileirar($this->pedido())[0]['id'];
        $this->transporte->roteiro = [ResultadoTransporte::aceito('env-1')];
        (new FilaService($ctx))->processar();
        $supressoes = new SupressaoService($ctx);
        $supressoes->registrar('bounce@exemplo.com', 'hard_bounce', 'todos', 'oci_logs');
        \App\Modulos\EducaMail\Services\AuditoriaService::escola($t, 1, 'teste', 'detalhe');
        $campanhas = new CampanhaService($ctx);
        $cid = $campanhas->salvar(null, ['nome' => 'Aviso', 'assunto' => 'Oi', 'html' => '<p>Oi</p>', 'publicos' => ['administradores'], 'base_legal' => 'legitimo_interesse'], 1);
        $historico = new \App\Modulos\EducaMail\Services\HistoricoService($t);
        $modelos = new \App\Modulos\EducaMail\Services\ModeloService($t);
        $pag = ['total' => 1, 'per_page' => 10, 'page' => 1, 'total_pages' => 1];
        $comum = ['csrf_token' => 'tk', 'em_flash' => ['status' => 'success', 'mensagem' => 'Salvo'], 'em_pode' => array_fill_keys(['configurar', 'consultar', 'supressoes', 'modelos', 'campanhas'], true), 'user' => ['nome' => 'Ana']];
        $campanha = $campanhas->obter($cid);
        $casos = [
            'configuracao' => ['painel' => (new ConfiguracaoEscolaService($ctx))->painel(), 'pode_alterar' => true, 'email_usuario' => 'ana@exemplo.com'],
            'modelos/index' => ['modelos' => array_map(fn($k) => $modelos->efetivo($k), array_keys(\App\Modulos\EducaMail\Services\ModeloService::padroes()))],
            'modelos/editar' => ['modelo' => $modelos->efetivo('auth.recuperacao_senha'), 'versoes' => $modelos->versoes('auth.recuperacao_senha'), 'pode_alterar' => true,
                'previa' => $modelos->previa('auth.recuperacao_senha', 'Escola A'), 'pode_testar' => true, 'email_usuario' => 'ana@exemplo.com'],
            'historico/index' => ['filtros' => [], 'mensagens' => $historico->listar([], 1, 10), 'pagination' => $pag, 'resumo' => $historico->resumo(), 'pode_exportar' => true],
            'historico/detalhe' => ['mensagem' => $historico->detalhe($id), 'pode_reprocessar' => true],
            'historico/auditoria' => ['registros' => \App\Modulos\EducaMail\Services\AuditoriaService::listarEscola($t, 1, 10), 'pagination' => $pag],
            'supressoes' => ['lista' => 'supressoes', 'busca' => '', 'linhas' => $supressoes->listar('supressoes', '', 1, 10), 'pagination' => $pag, 'pode_alterar' => true],
            'campanhas/index' => ['campanhas' => $campanhas->listar(1, 10), 'pagination' => $pag, 'pode_cadastrar' => true],
            'campanhas/formulario' => ['campanha' => $campanha, 'segmento' => json_decode((string) $campanha['segmento_json'], true), 'turmas' => $campanhas->turmas()],
            'campanhas/detalhe' => ['campanha' => $campanha, 'segmento' => json_decode((string) $campanha['segmento_json'], true), 'previa' => $campanhas->previa($cid), 'erro_previa' => null,
                'relatorio' => $campanhas->relatorio($cid), 'pode_alterar' => true, 'pode_aprovar' => true, 'email_usuario' => 'ana@exemplo.com'],
        ];
        $dir = dirname(__DIR__, 2) . '/app/Modulos/educamail/Views/admin/educamail/';
        set_error_handler(static function (int $n, string $s, string $f, int $l): bool {
            throw new ErrorException($s . ' @ ' . basename($f) . ':' . $l);
        });
        try {
            foreach ($casos as $view => $dados) {
                $html = (static function (string $__arquivo, array $__dados): string {
                    extract($__dados);
                    ob_start();
                    try {
                        include $__arquivo;
                    } finally {
                        $saida = (string) ob_get_clean();
                    }
                    return $saida;
                })($dir . $view . '.php', $dados + $comum + ['em_aba' => explode('/', $view)[0], 'page_title' => 'EducaMail']);
                self::assertStringContainsString('</', $html, $view);
                self::assertStringNotContainsString('<script>x', $html, $view);
            }
        } finally {
            restore_error_handler();
        }
    }

    public function testPreviaDeModeloELimiteDeEnviosDeTeste(): void
    {
        $modelos = new \App\Modulos\EducaMail\Services\ModeloService($this->pdo['a']);
        $p = $modelos->previa('auth.recuperacao_senha', 'Escola <A>');
        self::assertSame('Recuperação de senha — Escola <A>', $p['assunto']);
        self::assertStringContainsString('Escola &lt;A&gt;', $p['html']);
        self::assertStringContainsString('https://exemplo.invalid/link_url', $p['html']);

        for ($i = 0; $i < \App\Modulos\EducaMail\Services\EducaMailService::LIMITE_TESTES_HORA; $i++) {
            \App\Modulos\EducaMail\Services\ModeloService::enviarTeste($this->ctx(), 'auth.recuperacao_senha', 'ana@exemplo.com', 1);
        }
        try {
            \App\Modulos\EducaMail\Services\ModeloService::enviarTeste($this->ctx(), 'auth.recuperacao_senha', 'ana@exemplo.com', 1);
            self::fail('passou do limite de testes');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Limite', $e->getMessage());
        }
        self::assertEquals(0, $this->valor('b', 'SELECT COUNT(*) FROM educamail_mensagens'), 'limite e fila são por escola');
    }

    public function testDistribuidorNaoDeixaEscolaGrandeBloquearAsOutras(): void
    {
        for ($i = 0; $i < 12; $i++) {
            (new EducaMailService($this->ctx('a')))->enfileirar($this->pedido(['chave_idempotencia' => 'a' . $i]));
        }
        for ($i = 0; $i < 3; $i++) {
            (new EducaMailService($this->ctx('b')))->enfileirar($this->pedido(['chave_idempotencia' => 'b' . $i]));
        }
        $this->transporte->roteiro = array_map(static fn($i) => ResultadoTransporte::aceito('env-' . $i), range(1, 15));
        $r = (new \App\Modulos\EducaMail\Services\DistribuidorFilaService())->executar(
            [['escola_id' => 1, 'peso' => 1], ['escola_id' => 2, 'peso' => 2]],
            fn(int $escola) => $this->ctx($escola === 1 ? 'a' : 'b'),
            30,
            null,
            false
        );
        self::assertSame(15, $r['aceitas']);
        $ordem = implode('', array_map(static fn($m) => $m->de === 'contato@a.exemplo' ? 'a' : 'b', $this->transporte->enviadas));
        self::assertSame('aaaaabbbaaaaaaa', $ordem, 'a escola B sai na primeira rodada, antes do restante da fila da A');
        self::assertEquals(0, $this->valor('a', "SELECT COUNT(*) FROM educamail_mensagens WHERE estado <> 'accepted'"));
    }

    public function testRetencaoMinimizaCriticosExcluiAntigasEPreservaAnexoCompartilhado(): void
    {
        $servico = new EducaMailService($this->ctx());
        $critica = $servico->enfileirar($this->pedido(['chave_idempotencia' => 'c1', 'categoria' => 'critica', 'html' => '<p>Código 123456</p>']))[0]['id'];
        $antiga = $servico->enfileirar($this->pedido(['chave_idempotencia' => 'c2']))[0]['id'];
        $recente = $servico->enfileirar($this->pedido(['chave_idempotencia' => 'c3']))[0]['id'];
        $dlq = $servico->enfileirar($this->pedido(['chave_idempotencia' => 'c4']))[0]['id'];
        $a = $this->pdo['a'];
        $a->exec("UPDATE educamail_mensagens SET estado = 'accepted', atualizado_em = NOW() - INTERVAL 2 DAY WHERE id = $critica");
        $a->exec("UPDATE educamail_mensagens SET estado = 'accepted', criado_em = NOW() - INTERVAL 400 DAY WHERE id = $antiga");
        $a->exec("UPDATE educamail_mensagens SET estado = 'failed', na_dlq = 1, criado_em = NOW() - INTERVAL 400 DAY WHERE id = $dlq");

        $rel = 'teste-retencao-' . bin2hex(random_bytes(4)) . '/anexo.bin';
        $arquivo = EducaMailService::diretorioAnexos() . '/' . $rel;
        @mkdir(dirname($arquivo), 0750, true);
        file_put_contents($arquivo, 'x');
        try {
            $ins = $a->prepare("INSERT INTO educamail_anexos (mensagem_id, nome, mime, tamanho, caminho_relativo, sha256) VALUES (:m, 'a.txt', 'text/plain', 1, :c, :h)");
            foreach ([$antiga, $recente] as $m) {
                $ins->execute([':m' => $m, ':c' => $rel, ':h' => str_repeat('0', 64)]);
            }
            $a->exec("INSERT INTO educamail_supressoes (email, motivo, escopo, origem, expira_em) VALUES ('soft@exemplo.com', 'soft_bounce', 'todos', 'oci_logs', NOW() - INTERVAL 1 HOUR)");

            $r = (new \App\Modulos\EducaMail\Services\RetencaoService($this->ctx()))->executar(180);
            self::assertSame(['corpos' => 1, 'mensagens' => 2, 'anexos' => 0, 'supressoes' => 1], $r);
            self::assertNull($this->valor('a', "SELECT corpo_html FROM educamail_mensagens WHERE id = $critica"), 'código não fica guardado');
            self::assertFileExists($arquivo, 'anexo ainda usado por outra mensagem');
            self::assertEquals(0, $this->valor('a', "SELECT COUNT(*) FROM educamail_mensagens WHERE id = $dlq"), 'DLQ também sai depois da retenção');
            self::assertEquals(0, $this->valor('b', 'SELECT COUNT(*) FROM educamail_mensagens'));

            $a->exec("UPDATE educamail_mensagens SET estado = 'accepted', criado_em = NOW() - INTERVAL 400 DAY WHERE id = $recente");
            $r = (new \App\Modulos\EducaMail\Services\RetencaoService($this->ctx()))->executar(180);
            self::assertSame(1, $r['mensagens']);
            self::assertSame(1, $r['anexos']);
            self::assertFileDoesNotExist($arquivo);
        } finally {
            @unlink($arquivo);
            @rmdir(dirname($arquivo));
        }
    }
}

final class TransporteRoteirizado implements TransporteEmail
{
    /** @var list<ResultadoTransporte> */
    public array $roteiro = [];
    /** @var list<MensagemPronta> */
    public array $enviadas = [];

    public function nome(): string
    {
        return 'teste';
    }

    public function enviar(MensagemPronta $mensagem): ResultadoTransporte
    {
        $this->enviadas[] = $mensagem;
        return array_shift($this->roteiro) ?? ResultadoTransporte::transitorio('roteiro vazio');
    }
}
