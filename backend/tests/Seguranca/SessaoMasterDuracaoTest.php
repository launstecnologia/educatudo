<?php

use App\Core\SessaoMaster;
use PHPUnit\Framework\TestCase;

/**
 * A sessão autenticada do master dura 1 dia desde a última requisição.
 * Aluno, professor e admin da escola não entram nessa regra.
 */
final class SessaoMasterDuracaoTest extends TestCase
{
    public function testDuracaoEUmDia(): void
    {
        $this->assertSame(86400, SessaoMaster::DURACAO_SEGUNDOS);
    }

    public function testTrintaMinutosAindaVale(): void
    {
        $agora = 1_700_000_000;
        $sessao = [
            'master_user_id' => 7,
            'master_user_email' => 'lucas@educatudo.com',
            'master_atividade_em' => $agora - 1800,
        ];

        $this->assertTrue(SessaoMaster::renovar($sessao, $agora));
        $this->assertSame(7, $sessao['master_user_id']);
        $this->assertSame($agora, $sessao['master_atividade_em']);
    }

    public function testVinteTresHorasAindaVale(): void
    {
        $agora = 1_700_000_000;
        $sessao = [
            'master_user_id' => 3,
            'master_atividade_em' => $agora - (23 * 3600),
        ];

        $this->assertTrue(SessaoMaster::renovar($sessao, $agora));
        $this->assertSame(3, $sessao['master_user_id']);
    }

    public function testPassouDeUmDiaEncerraSoOMaster(): void
    {
        $agora = 1_700_000_000;
        $sessao = [
            'master_user_id' => 7,
            'master_user_email' => 'lucas@educatudo.com',
            'master_user_nome' => 'Lucas',
            'master_user_avatar' => '',
            'master_atividade_em' => $agora - SessaoMaster::DURACAO_SEGUNDOS - 1,
            'csrf_token' => 'continua',
        ];

        $this->assertFalse(SessaoMaster::renovar($sessao, $agora));
        $this->assertArrayNotHasKey('master_user_id', $sessao);
        $this->assertArrayNotHasKey('master_user_email', $sessao);
        $this->assertArrayNotHasKey('master_user_nome', $sessao);
        $this->assertArrayNotHasKey('master_atividade_em', $sessao);
        $this->assertSame('continua', $sessao['csrf_token']);
    }

    public function testSessaoDeEscolaNaoMuda(): void
    {
        $agora = 1_700_000_000;
        $sessao = [
            'user_id' => 15,
            'user_type' => 'aluno',
            'last_activity' => $agora - 1800,
        ];

        $this->assertFalse(SessaoMaster::renovar($sessao, $agora));
        $this->assertSame(15, $sessao['user_id']);
        $this->assertSame($agora - 1800, $sessao['last_activity']);
        $this->assertArrayNotHasKey('master_atividade_em', $sessao);
    }

    public function testSessaoAntigaSemCarimboNaoCaiNoDeploy(): void
    {
        $agora = 1_700_000_000;
        $sessao = ['master_user_id' => 4];

        $this->assertTrue(SessaoMaster::renovar($sessao, $agora));
        $this->assertSame(4, $sessao['master_user_id']);
        $this->assertSame($agora, $sessao['master_atividade_em']);
    }

    public function testArmazenamentoPassaAGuardarUmDia(): void
    {
        $this->assertSame(86400, SessaoMaster::duracaoArmazenamento(1440));
    }

    public function testArmazenamentoJaMaiorNaoEncolhe(): void
    {
        $this->assertSame(90000, SessaoMaster::duracaoArmazenamento(90000));
    }

    public function testCookieCompartilhadoNaoViraUmDia(): void
    {
        $bootstrap = file_get_contents(dirname(__DIR__, 2) . '/bootstrap/app.php');
        $auth = file_get_contents(dirname(__DIR__, 2) . '/app/Painel/Master/Controllers/MasterAuthController.php');
        $classe = file_get_contents(dirname(__DIR__, 2) . '/app/Core/SessaoMaster.php');
        $this->assertNotFalse($bootstrap);
        $this->assertNotFalse($auth);
        $this->assertNotFalse($classe);
        $this->assertStringContainsString("'lifetime' => 0", $bootstrap);
        $this->assertStringNotContainsString('renovarCookie', $bootstrap);
        $this->assertStringNotContainsString('renovarCookie', $auth);
        $this->assertStringNotContainsString('renovarCookie', $classe);
        $this->assertStringContainsString('SessaoMaster::prolongarArmazenamento', $bootstrap);
        $this->assertStringContainsString('SessaoMaster::prolongarArmazenamento', $auth);
        $this->assertStringContainsString('SessaoMaster::limpar', $auth);
        $posRenovar = strpos($bootstrap, 'SessaoMaster::renovar');
        $posProlongar = strpos($bootstrap, 'SessaoMaster::prolongarArmazenamento');
        $posStart = strpos($bootstrap, '@session_start()');
        $this->assertNotFalse($posRenovar);
        $this->assertNotFalse($posProlongar);
        $this->assertNotFalse($posStart);
        $this->assertLessThan($posRenovar, $posStart);
        $this->assertLessThan($posProlongar, $posRenovar);
    }
}
