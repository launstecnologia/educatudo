<?php

require_once dirname(__DIR__) . '/app/Painel/Master/Services/Infraestrutura/ColetorInfraestrutura.php';
require_once dirname(__DIR__) . '/app/Painel/Master/Services/Infraestrutura/ColetorCloudflare.php';

use App\Painel\Master\Services\Infraestrutura\ColetorCloudflare;
use PHPUnit\Framework\TestCase;

class InfraestruturaColetorCloudflareTest extends TestCase
{
    public function testDatasetForaDoPlanoNaoEhFalha(): void
    {
        $erro = "zone 'abc123' does not have access to the path. Refer to this page for more details about access controls";
        [$limitacoes, $falhas] = ColetorCloudflare::separarLimitacoesDoPlano([$erro, $erro]);

        $this->assertCount(2, $limitacoes);
        $this->assertSame([], $falhas);
    }

    public function testFalhasReaisContinuamComoFalha(): void
    {
        [$limitacoes, $falhas] = ColetorCloudflare::separarLimitacoesDoPlano([
            'rede: Could not resolve host',
            'HTTP 403',
            'Invalid API Token',
            "zone 'abc123' does not have access to the path.",
        ]);

        $this->assertSame(["zone 'abc123' does not have access to the path."], $limitacoes);
        $this->assertSame(['rede: Could not resolve host', 'HTTP 403', 'Invalid API Token'], $falhas);
    }

    public function testSemErros(): void
    {
        $this->assertSame([[], []], ColetorCloudflare::separarLimitacoesDoPlano([]));
    }
}
