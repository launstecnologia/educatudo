<?php

use App\Painel\Master\Services\Infraestrutura\VigiaInfraestrutura;
use PHPUnit\Framework\TestCase;

final class InfraestruturaVigiaTest extends TestCase
{
    private const T0 = 1796700000; // horário fixo; resumo diário desligado nos testes

    private static function snap(array $status, ?float $origem = 50.0): array
    {
        $nos = [];
        foreach ($status as $id => $st) {
            $nos[$id] = ['id' => $id, 'titulo' => ucfirst($id), 'status' => $st, 'resumo' => 'resumo ' . $id];
        }
        return ['nos' => $nos, 'cards' => ['origem_min' => $origem, 'pecas' => ['ok' => 3]]];
    }

    /** Roda o vigia em sequência, um minuto por retrato, e devolve os eventos de cada rodada. */
    private static function rodar(array $retratos, array &$estado = []): array
    {
        $saida = [];
        foreach ($retratos as $i => $snap) {
            $r = VigiaInfraestrutura::avaliar($snap, $estado, self::T0 + 60 * $i, ['resumo_hora' => null]);
            $estado = $r['estado'];
            $saida[] = array_map(static fn ($e) => $e['tipo'] . ':' . $e['id'], $r['eventos']);
        }
        return $saida;
    }

    public function testSoAvisaDepoisDeDuasLeiturasSeguidas(): void
    {
        $eventos = self::rodar([
            self::snap(['php' => 'ok']),
            self::snap(['php' => 'critico']),
            self::snap(['php' => 'ok']),       // oscilou: não avisa
            self::snap(['php' => 'critico']),
            self::snap(['php' => 'critico']),  // confirmou
            self::snap(['php' => 'critico']),  // já avisado
        ]);
        $this->assertSame([[], [], [], [], ['problema:php'], []], $eventos);
    }

    public function testAvisaPioraEResolvidoComDuracao(): void
    {
        $estado = [];
        $eventos = self::rodar([
            self::snap(['mysql' => 'alerta']),
            self::snap(['mysql' => 'alerta']),
            self::snap(['mysql' => 'critico']),
            self::snap(['mysql' => 'critico']),
            self::snap(['mysql' => 'ok']),
            self::snap(['mysql' => 'ok']),
        ], $estado);
        $this->assertSame([[], ['problema:mysql'], [], ['piorou:mysql'], [], ['resolvido:mysql']], $eventos);
        $this->assertSame('ok', $estado['nos']['mysql']['notificado']);
    }

    public function testSemLeituraNaoAvisaNemResolve(): void
    {
        $eventos = self::rodar([
            self::snap(['oci' => 'critico']),
            self::snap(['oci' => 'critico']),
            self::snap(['oci' => 'sem_dados']),
            self::snap(['oci' => 'sem_dados']),
            self::snap(['oci' => 'sem_dados']),
        ]);
        $this->assertSame([[], ['problema:oci'], [], [], []], $eventos);
    }

    public function testLembreteDeHoraEmHoraEnquantoCritico(): void
    {
        $estado = [];
        $snap = self::snap(['backup_banco' => 'critico']);
        self::rodar([$snap, $snap], $estado);
        $r = VigiaInfraestrutura::avaliar($snap, $estado, self::T0 + 60 + 1800, ['resumo_hora' => null]);
        $this->assertSame([], $r['eventos']);
        $r = VigiaInfraestrutura::avaliar($snap, $r['estado'], self::T0 + 60 + 3600, ['resumo_hora' => null]);
        $this->assertSame('lembrete', $r['eventos'][0]['tipo']);
    }

    public function testPicoDeTrafegoNaoViraMediaEVoltaAoNormal(): void
    {
        $retratos = array_fill(0, 10, self::snap(['nginx' => 'ok'], 60.0));
        $retratos[] = self::snap(['nginx' => 'ok'], 900.0);
        $retratos[] = self::snap(['nginx' => 'ok'], 950.0);
        $retratos[] = self::snap(['nginx' => 'ok'], 70.0);
        $retratos[] = self::snap(['nginx' => 'ok'], 65.0);
        $retratos[] = self::snap(['nginx' => 'ok'], 60.0);
        $estado = [];
        $eventos = self::rodar($retratos, $estado);
        $this->assertSame(['problema:trafego'], $eventos[11]);
        $this->assertSame(['resolvido:trafego'], $eventos[14]);
        $this->assertLessThan(70, $estado['trafego']['media']);
    }

    public function testFecharAbaDePollingNaoViraQuedaDeTrafego(): void
    {
        // Cenário de 08/12 19h: ~33/min na origem, quase tudo polling do EducaConnect; a aba fecha e sobra 2/min.
        $comPolling = self::snap(['nginx' => 'ok'], 33.0);
        $comPolling['cards']['origem_real_min'] = 3.0;
        $semAba = self::snap(['nginx' => 'ok'], 2.0);
        $semAba['cards']['origem_real_min'] = 2.0;
        $eventos = self::rodar(array_merge(array_fill(0, 30, $comPolling), array_fill(0, 5, $semAba)));
        $this->assertSame([], array_merge(...$eventos));
    }

    public function testQuedaRealDosVisitantesContinuaAvisando(): void
    {
        $normal = self::snap(['nginx' => 'ok'], 80.0);
        $normal['cards']['origem_real_min'] = 60.0;
        $caiu = self::snap(['nginx' => 'ok'], 20.0);
        $caiu['cards']['origem_real_min'] = 1.0;
        $eventos = self::rodar(array_merge(array_fill(0, 10, $normal), array_fill(0, 2, $caiu)));
        $this->assertSame(['problema:trafego'], $eventos[11]);
    }

    public function testResumoDiarioUmaVezPorDia(): void
    {
        $snap = self::snap(['php' => 'ok']);
        $oitoDaManha = (new DateTimeImmutable('2026-12-09 08:00:00', new DateTimeZone('America/Sao_Paulo')))->getTimestamp();
        $r = VigiaInfraestrutura::avaliar($snap, [], $oitoDaManha - 60, ['resumo_hora' => 8]);
        $this->assertSame([], $r['eventos']);
        $r = VigiaInfraestrutura::avaliar($snap, $r['estado'], $oitoDaManha, ['resumo_hora' => 8]);
        $this->assertSame('resumo', $r['eventos'][0]['tipo']);
        $r = VigiaInfraestrutura::avaliar($snap, $r['estado'], $oitoDaManha + 3600, ['resumo_hora' => 8]);
        $this->assertSame([], $r['eventos']);
    }

    public function testMensagemTemIconesAnaliseELink(): void
    {
        $texto = VigiaInfraestrutura::mensagem([
            ['tipo' => 'problema', 'id' => 'php', 'titulo' => 'PHP-FPM', 'status' => 'critico', 'texto' => '50 ocupados de 50'],
            ['tipo' => 'resolvido', 'id' => 'redis', 'titulo' => 'Redis', 'status' => 'ok', 'texto' => '', 'duracao' => 720],
        ], 'Fila do PHP lotou.', 'https://master.exemplo/master/infraestrutura');
        $this->assertStringStartsWith('🔴 EducaTudo · infraestrutura', $texto);
        $this->assertStringContainsString('⚠️ Problema: PHP-FPM [crítico]', $texto);
        $this->assertStringContainsString('✅ Resolvido: Redis (ficou 12 min)', $texto);
        $this->assertStringContainsString('🤖 Análise: Fila do PHP lotou.', $texto);
        $this->assertStringEndsWith('https://master.exemplo/master/infraestrutura', $texto);
    }
}
