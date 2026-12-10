<?php

use App\Painel\Master\Services\Infraestrutura\VigiaLogs as V;
use PHPUnit\Framework\TestCase;

final class InfraestruturaVigiaLogsTest extends TestCase
{
    private const ESCOLAS = ['educa_002_colag' => 'COLAG'];

    private static function app(string $nivel, string $msg, string $uri = '/notas-boletins', string $data = '2026-12-09 12:04:39'): string
    {
        return "{$nivel} [{$data}] [database]\nMessage: {$msg}\n\nException: PDOException\nStack Trace:\n#0 x\nRequest URI: {$uri}?a=1\nRequest Method: GET\n"
            . str_repeat('-', 80) . "\n\n";
    }

    private static function tabela(string $banco = 'educa_002_colag', string $t = 'carteira_cortesia_lotes'): string
    {
        return "Erro na execução da query: SQLSTATE[42S02]: Base table or view not found: 1146 Table '{$banco}.{$t}' doesn't exist";
    }

    private static function t(string $quando): int
    {
        return (new DateTimeImmutable($quando, new DateTimeZone('America/Sao_Paulo')))->getTimestamp();
    }

    public function testParseAppPegaNivelMensagemTelaEDia(): void
    {
        $e = V::parseApp(self::app('ERROR', self::tabela()) . self::app('WARNING', 'ignorar') . self::app('CRITICAL', 'Banco fora'));
        $this->assertCount(2, $e);
        $this->assertSame(['app', 'ERROR', '20261209', '/notas-boletins'], [$e[0]['fonte'], $e[0]['nivel'], $e[0]['dia'], $e[0]['uri']]);
        $this->assertSame('GRAVE', $e[1]['nivel']);
        $this->assertSame('educa_002_colag', V::banco($e[0]['msg']));
    }

    public function testParsePhpSoFatalEErros(): void
    {
        $e = V::parsePhp(implode("\n", [
            '[08-Dec-2026 19:59:16 UTC] PHP Fatal error:  Uncaught Error: Failed opening required \'/x.php\'',
            '[08-Dec-2026 19:59:17 UTC] PHP Warning:  Undefined index',
            '[08-Dec-2026 19:09:04 America/Sao_Paulo] Erro ao buscar OpenAI key do banco: tabela não existe',
            '[08-Dec-2026 19:09:05 America/Sao_Paulo] Google Vision retornou 954 caracteres',
        ]));
        $this->assertCount(2, $e);
        $this->assertSame(['GRAVE', '20261208'], [$e[0]['nivel'], $e[0]['dia']]);
        $this->assertSame('ERROR', $e[1]['nivel']);
    }

    public function testPrimeiraLeituraAprendeSemAvisarEErroConhecidoNaoViraNovo(): void
    {
        $agora = self::t('2026-12-09 15:00');
        $r = V::avaliar(V::parseApp(self::app('ERROR', self::tabela(), '/x', '2026-12-08 10:00:00')), [], $agora, self::ESCOLAS, true);
        $this->assertSame([], $r['eventos']);

        $r = V::avaliar(V::parseApp(self::app('ERROR', self::tabela())), $r['estado'], $agora + 60, self::ESCOLAS);
        $this->assertSame([], $r['eventos']);
    }

    public function testErroNovoAvisaComEscolaETelaEUmaVezSo(): void
    {
        $agora = self::t('2026-12-09 15:00');
        $msg = self::tabela('educa_002_colag', 'eventos_avaliativos');
        $r = V::avaliar(V::parseApp(self::app('ERROR', $msg, '/admin/avaliacoes')), [], $agora, self::ESCOLAS);
        $this->assertCount(1, $r['eventos']);
        $e = $r['eventos'][0];
        $this->assertSame('Erro novo · COLAG', $e['titulo']);
        $this->assertStringContainsString('1 vez nos últimos 10 min · tela /admin/avaliacoes', $e['texto']);
        $this->assertStringContainsString('tabela eventos_avaliativos não existe no banco educa_002_colag (migration pendente?)', $e['texto']);

        $r = V::avaliar(V::parseApp(self::app('ERROR', $msg)), $r['estado'], $agora + 60, self::ESCOLAS);
        $this->assertSame([], $r['eventos']);
    }

    public function testDisparadaQuandoPassaDe30Em10MinEDoNormal(): void
    {
        $agora = self::t('2026-12-09 15:00');
        // histórico: ~140 por dia nos 7 dias anteriores (≈1 a cada 10 min)
        $historico = '';
        for ($d = 2; $d <= 8; $d++) {
            $historico .= str_repeat(self::app('ERROR', self::tabela(), '/x', sprintf('2026-12-%02d 10:00:00', $d)), 140);
        }
        $r = V::avaliar(V::parseApp($historico), [], $agora, self::ESCOLAS, true);

        $r = V::avaliar(V::parseApp(str_repeat(self::app('ERROR', self::tabela()), 20)), $r['estado'], $agora, self::ESCOLAS);
        $this->assertSame([], $r['eventos']);
        $r = V::avaliar(V::parseApp(str_repeat(self::app('ERROR', self::tabela()), 15)), $r['estado'], $agora + 300, self::ESCOLAS);
        $this->assertCount(1, $r['eventos']);
        $this->assertSame('Erro disparando · COLAG', $r['eventos'][0]['titulo']);
        $this->assertStringContainsString('35 vezes nos últimos 10 min (normal: ~1)', $r['eventos'][0]['texto']);
    }

    public function testGraveSempreAvisaERuidoFicaDeFora(): void
    {
        $agora = self::t('2026-12-09 15:00');
        $texto = self::app('ERROR', '[CSRF] validação falhou') . self::app('ERROR', 'Rota não encontrada: /wp-login.php');
        $r = V::avaliar(V::parseApp($texto), [], $agora, self::ESCOLAS);
        $this->assertSame([], $r['eventos']);

        $r = V::avaliar(V::parsePhp("[09-Dec-2026 18:00:00 UTC] PHP Fatal error:  Uncaught Error: Failed opening required '/a.php'"), $r['estado'], $agora, self::ESCOLAS);
        $this->assertSame(['Erro grave · sistema', 'critico'], [$r['eventos'][0]['titulo'], $r['eventos'][0]['status']]);
    }

    public function testArquivoGiradoRecomecaDoZeroESoLeEntradaCompleta(): void
    {
        $dir = sys_get_temp_dir() . '/vigia_logs_' . uniqid();
        mkdir($dir);
        $arq = $dir . '/app.log';
        file_put_contents($arq, self::app('ERROR', 'a'));
        $l = V::lerNovos(['app' => $arq], []);
        $this->assertTrue($l['inicio']);
        $this->assertCount(1, $l['entradas']);

        file_put_contents($arq, self::app('ERROR', 'b') . "ERROR [2026-12-09 12:00:00] [x]\nMessage: incompleta", FILE_APPEND);
        $l = V::lerNovos(['app' => $arq], $l['posicoes']);
        $this->assertSame(['b'], array_column($l['entradas'], 'msg'));

        file_put_contents($arq, self::app('ERROR', 'c')); // girou: arquivo menor
        $l = V::lerNovos(['app' => $arq], $l['posicoes']);
        $this->assertSame(['c'], array_column($l['entradas'], 'msg'));
        array_map('unlink', glob($dir . '/*'));
        rmdir($dir);
    }

    public function test5xxAvisaComCodigosEUmaVezPorHora(): void
    {
        $r = V::avaliar5xx(['502' => 15, '500' => 3], [], 1000);
        $this->assertSame([], $r['eventos']);
        $r = V::avaliar5xx(['502' => 25, '500' => 3], [], 1000);
        $this->assertStringContainsString('28 respostas de erro nos últimos 10 min (502: 25 · 500: 3)', $r['eventos'][0]['texto']);
        $this->assertStringContainsString('Nginx não está conseguindo falar com o PHP', $r['eventos'][0]['texto']);
        $this->assertSame([], V::avaliar5xx(['502' => 40], $r['estado'], 2000)['eventos']);
    }

    public function testResumoTrazTop3DeOntem(): void
    {
        $agora = self::t('2026-12-09 08:00');
        $texto = str_repeat(self::app('ERROR', self::tabela(), '/x', '2026-12-08 10:00:00'), 5)
            . self::app('ERROR', 'Falha ao enviar e-mail', '/x', '2026-12-08 11:00:00');
        $r = V::avaliar(V::parseApp($texto), [], $agora, self::ESCOLAS, true);
        $res = V::resumo($r['estado'], $agora, self::ESCOLAS);
        $this->assertStringStartsWith('Erros ontem: 6 · mais comuns:', $res);
        $this->assertStringContainsString('5× COLAG · tabela carteira_cortesia_lotes não existe no banco educa_002_colag', $res);
        $this->assertStringContainsString('1× sistema · Falha ao enviar e-mail', $res);
    }

    public function testIgnoraErroDeScriptRodadoAMao(): void
    {
        $app = "ERROR [2026-12-10 01:09:20] [database]\nMessage: Erro na execução da query: SQLSTATE[42S22]: Unknown column 'expressao'\n\nStack Trace:\n#0 /var/www/html/app/Core/Database.php(458): PDOStatement->execute()\n#2 Standard input code(19): App\\Core\\Database->fetchAll('SELECT')\n#3 {main}\n"
            . "ERROR [2026-12-10 01:10:00] [database]\nMessage: Erro de verdade\n#0 /var/www/html/index.php(10): x()\n";
        $this->assertSame(['Erro de verdade'], array_column(App\Painel\Master\Services\Infraestrutura\VigiaLogs::parseApp($app), 'msg'));

        $php = "[10-Dec-2026 01:09:20 UTC] PHP Fatal error:  Uncaught Exception: coluna in /var/www/html/app/Core/Database.php:485\nStack trace:\n#0 /var/www/html/app/Core/Database.php(503): q()\n#1 Standard input code(19): f()\n#2 {main}\n  thrown in x on line 485\n"
            . "[10-Dec-2026 01:11:00 UTC] PHP Fatal error:  Uncaught Error: real in /var/www/html/a.php:1\nStack trace:\n#0 {main}\n";
        $r = App\Painel\Master\Services\Infraestrutura\VigiaLogs::parsePhp($php);
        $this->assertCount(1, $r);
        $this->assertStringContainsString('real', $r[0]['msg']);
    }
}
