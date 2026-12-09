<?php

use App\Painel\Master\Services\Infraestrutura\PainelCorrecoesService as P;
use PHPUnit\Framework\TestCase;

final class InfraestruturaPainelCorrecoesTest extends TestCase
{
    public function testJuntaAvisosEPropostasComStatusEmPortugues(): void
    {
        $vigia = ['avisos' => [
            ['t' => 100, 'tipo' => 'problema', 'id' => 'cloudflare', 'titulo' => 'Cloudflare', 'status' => 'alerta', 'texto' => 'API falhou', 'enviado' => true],
            ['t' => 200, 'tipo' => 'resolvido', 'id' => 'cloudflare', 'titulo' => 'Cloudflare', 'status' => 'ok', 'texto' => '', 'enviado' => false],
        ]];
        $corr = ['publicado_em' => 1000, 'historico' => ['l1', '', 'l2'], 'propostas' => [
            ['id' => 1, 'tipo' => 'erro', 'titulo' => 'Nome da escola', 'escola' => 'Colégio Educa', 'status' => 'no_ar',
                'criado_em' => '2026-12-09T12:29:32-03:00', 'deploy_em' => '2026-12-09T15:40:00-03:00', 'commit' => '594acbf9abc'],
            ['id' => 2, 'tipo' => 'migration', 'titulo' => 'Migrations', 'status' => 'pendente', 'commit' => 'não é sha'],
        ]];
        $r = P::montar($vigia, $corr, 2000);

        $this->assertSame([200, 100], array_column($r['avisos'], 't')); // mais recente primeiro
        $this->assertFalse($r['avisos'][0]['enviado']);
        $this->assertSame(['aguardando' => 1, 'em_andamento' => 1, 'resolvidas' => 0, 'problemas' => 0], $r['correcoes']['resumo']);
        $this->assertSame([2, 1], array_column($r['correcoes']['itens'], 'id'));
        $this->assertSame(['migration', 'Aguardando seu ok', 'alerta', null], [$r['correcoes']['itens'][0]['tipo'], $r['correcoes']['itens'][0]['status_rotulo'], $r['correcoes']['itens'][0]['status_classe'], $r['correcoes']['itens'][0]['commit']]);
        $this->assertSame(['codigo', 'No ar · conferindo', '594acbf9'], [$r['correcoes']['itens'][1]['tipo'], $r['correcoes']['itens'][1]['status_rotulo'], $r['correcoes']['itens'][1]['commit']]);
        $this->assertSame(strtotime('2026-12-09T15:40:00-03:00'), $r['correcoes']['itens'][1]['deploy_em']);
        $this->assertSame(['l2', 'l1'], $r['correcoes']['historico']);
        $this->assertFalse($r['correcoes']['atrasado']);
    }

    public function testSemArquivosNaoQuebraEAvisaRotinaAtrasada(): void
    {
        $r = P::montar([], [], 1000);
        $this->assertSame([], $r['avisos']);
        $this->assertSame([], $r['correcoes']['itens']);
        $this->assertNull($r['correcoes']['publicado_em']);

        $this->assertTrue(P::montar([], ['publicado_em' => 1000], 1000 + 3 * 86400)['correcoes']['atrasado']);
        $this->assertSame([], P::ler('/caminho/que/nao/existe', 1000)['avisos']);
    }
}
