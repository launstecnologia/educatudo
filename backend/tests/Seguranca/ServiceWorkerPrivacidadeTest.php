<?php

use PHPUnit\Framework\TestCase;

/**
 * Portal do aluno não pode cachear páginas autenticadas com dados pessoais
 * (notas/boletim) nem manter o cache após logout / Voltar ao admin.
 */
final class ServiceWorkerPrivacidadeTest extends TestCase
{
    private function path(string $relativo): string
    {
        return dirname(__DIR__, 2) . '/' . ltrim($relativo, '/');
    }

    public function testNotasBoletinsEhPaginaPrivada(): void
    {
        $src = file_get_contents($this->path('public/service-worker.js'));
        $this->assertNotFalse($src);
        $this->assertStringContainsString("'/notas-boletins'", $src);
        $this->assertMatchesRegularExpression(
            '/function isPrivatePage\([\s\S]*notas-boletins/',
            $src
        );
    }

    public function testNaoCacheiaRespostaHtml(): void
    {
        $src = file_get_contents($this->path('public/service-worker.js'));
        $this->assertNotFalse($src);
        $this->assertMatchesRegularExpression(
            '/text\/html|content-type.*html/i',
            $src
        );
    }

    public function testLogoutEVoltarAoAdminLimpamCache(): void
    {
        $register = file_get_contents($this->path('public/static/js/csp-service-worker-register.js'));
        $this->assertNotFalse($register);
        $this->assertStringContainsString('CLEAR_AUTH_CACHES', $register);
        $this->assertMatchesRegularExpression('/logout/i', $register);
        $this->assertStringContainsString('?v=8', $register);
    }

    public function testServiceWorkerNaoTemCacheLongoNoBootstrap(): void
    {
        $src = file_get_contents($this->path('bootstrap/app.php'));
        $this->assertNotFalse($src);
        $this->assertMatchesRegularExpression(
            "/path === 'service-worker\\.js'[\s\S]*Cache-Control: no-cache/",
            $src
        );
    }
}
