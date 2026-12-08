<?php

use App\Painel\Master\Services\Infraestrutura\ColetorBackupBanco;
use App\Painel\Master\Services\Infraestrutura\ResultadoColeta;
use PHPUnit\Framework\TestCase;

final class InfraestruturaColetorBackupBancoTest extends TestCase
{
    private const SUCESSO = <<<LOG
2026-12-08 05:00:01 UTC | INICIO: 2026-12-08T05-00-01Z-1
2026-12-08 05:00:01 UTC | DESTINO: s3://bucket/backups/2026-12-08T05-00-01Z-1/
2026-12-08 05:00:01 UTC | TOTAL DE BANCOS: 2
2026-12-08 05:00:01 UTC | INICIANDO: educa_003_xdq
2026-12-08 05:04:52 UTC | UPLOAD CONCLUIDO: educa_003_xdq
2026-12-08 05:06:01 UTC | VALIDADO: educa_003_xdq | Bytes: 4007466500 | Duracao: 360s
2026-12-08 05:06:01 UTC | INICIANDO: educa_master
2026-12-08 05:07:21 UTC | UPLOAD CONCLUIDO: educa_master
2026-12-08 05:08:00 UTC | VALIDADO: educa_master | Bytes: 1000 | Duracao: 119s
2026-12-08 05:08:56 UTC | RESUMO: 2 sucessos, 0 falhas
2026-12-08 05:08:56 UTC | STATUS FINAL: SUCESSO
LOG;

    private static function ts(string $utc): int
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->getTimestamp();
    }

    public function testUltimoBackupComSucessoFicaOk(): void
    {
        $r = ColetorBackupBanco::interpretar(self::SUCESSO, self::ts('2026-12-08 18:00:00'));
        $this->assertSame(ResultadoColeta::OK, $r['status']);
        $this->assertFalse($r['metricas']['rodando']);
        $this->assertSame(2, $r['metricas']['feitos']);
        $this->assertStringContainsString('2/2 bancos', $r['resumo']);
    }

    public function testBackupRodandoMostraBancoAtualEProgresso(): void
    {
        $log = implode("\n", array_slice(explode("\n", self::SUCESSO), 0, 7)) . "\n";
        $r = ColetorBackupBanco::interpretar($log, self::ts('2026-12-08 05:07:00'));
        $this->assertSame(ResultadoColeta::OK, $r['status']);
        $this->assertTrue($r['metricas']['rodando']);
        $this->assertSame('educa_master', $r['metricas']['banco_atual']);
        $this->assertSame('rodando · 1/2 · educa_master', $r['resumo']);
        $this->assertSame([['Progresso', 1, 2, '']], $r['barras']);
    }

    public function testBackupSemAvancoViraAlerta(): void
    {
        $log = implode("\n", array_slice(explode("\n", self::SUCESSO), 0, 7));
        $r = ColetorBackupBanco::interpretar($log, self::ts('2026-12-08 06:00:00'));
        $this->assertSame(ResultadoColeta::ALERTA, $r['status']);
        $this->assertNotNull($r['mensagem']);
    }

    public function testFalhaNoUltimoBackupViraCritico(): void
    {
        $log = str_replace(
            ["2026-12-08 05:08:00 UTC | VALIDADO: educa_master | Bytes: 1000 | Duracao: 119s", 'STATUS FINAL: SUCESSO'],
            ['2026-12-08 05:08:00 UTC | FALHA NA INTEGRIDADE GZIP: educa_master', 'STATUS FINAL: INCOMPLETO'],
            self::SUCESSO
        );
        $r = ColetorBackupBanco::interpretar($log, self::ts('2026-12-08 06:00:00'));
        $this->assertSame(ResultadoColeta::CRITICO, $r['status']);
        $this->assertStringContainsString('educa_master', (string) $r['mensagem']);
    }

    public function testSemBackupHaMaisDeUmDiaViraCritico(): void
    {
        $r = ColetorBackupBanco::interpretar(self::SUCESSO, self::ts('2026-12-09 09:00:00'));
        $this->assertSame(ResultadoColeta::CRITICO, $r['status']);
    }

    public function testProximaExecucaoEhCincoDaManhaUtc(): void
    {
        $this->assertSame(self::ts('2026-12-09 05:00:00'), ColetorBackupBanco::proximaExecucao(self::ts('2026-12-08 18:00:00')));
        $this->assertSame(self::ts('2026-12-08 05:00:00'), ColetorBackupBanco::proximaExecucao(self::ts('2026-12-08 04:59:00')));
    }
}
