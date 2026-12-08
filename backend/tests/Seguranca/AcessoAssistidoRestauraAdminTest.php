<?php

use PHPUnit\Framework\TestCase;

/**
 * Admin "Acessar como aluno" deve guardar a sessão de origem e
 * "Voltar ao admin" deve restaurá-la em vez de só destruir a sessão.
 */
final class AcessoAssistidoRestauraAdminTest extends TestCase
{
    private function path(string $relativo): string
    {
        return dirname(__DIR__, 2) . '/' . ltrim($relativo, '/');
    }

    public function testEntrarComoGuardaSessaoDeOrigemDoAdmin(): void
    {
        $src = file_get_contents($this->path('app/Painel/Auth/Controllers/AuthController.php'));
        $this->assertNotFalse($src);
        $this->assertStringContainsString('acesso_assistido_origem', $src);
        $this->assertMatchesRegularExpression(
            '/function entrarComo\(\)[\s\S]*acesso_assistido_origem/',
            $src
        );
    }

    public function testLogoutRestauraOrigemQuandoAcessoAssistido(): void
    {
        $src = file_get_contents($this->path('app/Painel/Auth/Controllers/AuthController.php'));
        $this->assertNotFalse($src);
        $this->assertMatchesRegularExpression(
            '/function logout\(\)[\s\S]*acesso_assistido_origem[\s\S]*admin\/dashboard/',
            $src
        );
        $this->assertStringContainsString("tipo = 'admin_escola' AND ativo = 1", $src);
        $this->assertStringContainsString('voltar_acesso_assistido', $src);
    }

    public function testBannerVoltarAoAdminUsaLogoutEExigeOrigem(): void
    {
        $src = file_get_contents($this->path('app/Views/layouts/student.php'));
        $this->assertNotFalse($src);
        $this->assertStringContainsString('Voltar ao admin', $src);
        $this->assertStringContainsString('/logout?portal=aluno', $src);
        $this->assertStringContainsString('acesso_assistido_origem', $src);
    }
}
