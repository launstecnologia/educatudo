<?php

namespace Tests\Infra;

use App\Infra\Services\CronExpressao;
use PHPUnit\Framework\TestCase;

final class CronExpressaoTest extends TestCase
{
    private function sp(string $quando): \DateTimeImmutable
    {
        return new \DateTimeImmutable($quando, new \DateTimeZone(CronExpressao::FUSO));
    }

    public function testValidaExpressoesComuns(): void
    {
        foreach (['* * * * *', '0 9 * * *', '*/15 6-20 * * 1-6', '0,15,30,45 * * * *', '0 0,6,12,18 * * *', '5 0 * * *', '0 1 1 * *', '0 * * * *', '30 3 * * *'] as $expr) {
            $this->assertNull(CronExpressao::validar($expr), $expr);
        }
    }

    public function testRejeitaExpressoesInvalidas(): void
    {
        $this->assertNotNull(CronExpressao::validar(''));
        $this->assertNotNull(CronExpressao::validar('* * *'), 'poucos campos');
        $this->assertNotNull(CronExpressao::validar('* * * * * *'), 'campos demais');
        $this->assertNotNull(CronExpressao::validar('60 * * * *'), 'minuto fora do intervalo');
        $this->assertNotNull(CronExpressao::validar('* 24 * * *'), 'hora fora do intervalo');
        $this->assertNotNull(CronExpressao::validar('* * 0 * *'), 'dia zero');
        $this->assertNotNull(CronExpressao::validar('* * * 13 *'), 'mês fora do intervalo');
        $this->assertNotNull(CronExpressao::validar('5-1 * * * *'), 'intervalo ao contrário');
        $this->assertNotNull(CronExpressao::validar('*/0 * * * *'), 'passo zero');
        $this->assertNotNull(CronExpressao::validar('abc * * * *'), 'texto');
    }

    public function testCasaMinutoEHoraNoFusoDeSaoPaulo(): void
    {
        $cron = new CronExpressao('0 9 * * *');
        // Domingo, 06/12/2026.
        $this->assertTrue($cron->casa($this->sp('2026-12-06 09:00:00')));
        $this->assertFalse($cron->casa($this->sp('2026-12-06 09:01:00')));
        $this->assertFalse($cron->casa($this->sp('2026-12-06 08:00:00')));
        // 12:00 UTC = 09:00 em São Paulo (sem horário de verão).
        $this->assertTrue($cron->casa(new \DateTimeImmutable('2026-12-06 12:00:00', new \DateTimeZone('UTC'))));
    }

    public function testDiaDaSemanaComSeteComoDomingo(): void
    {
        $domingo = $this->sp('2026-12-06 09:00:00');
        $this->assertTrue((new CronExpressao('0 9 * * 7'))->casa($domingo));
        $this->assertTrue((new CronExpressao('0 9 * * 0'))->casa($domingo));
        $this->assertFalse((new CronExpressao('0 9 * * 1-6'))->casa($domingo));
        $this->assertTrue((new CronExpressao('0 9 * * 1-6'))->casa($this->sp('2026-12-07 09:00:00')), 'segunda');
    }

    public function testDiaDoMesOuDiaDaSemanaQuandoAmbosRestritos(): void
    {
        // Como no cron: 13 do mês OU sexta-feira.
        $cron = new CronExpressao('0 0 13 * 5');
        $this->assertTrue($cron->casa($this->sp('2026-12-11 00:00:00')), 'sexta 11');
        $this->assertTrue($cron->casa($this->sp('2026-12-13 00:00:00')), 'dia 13');
        $this->assertFalse($cron->casa($this->sp('2026-12-12 00:00:00')), 'sábado 12');
    }

    public function testProximaExecucao(): void
    {
        $cron = new CronExpressao('0 9 * * *');
        $this->assertSame('2026-12-06 09:00:00', $cron->proxima($this->sp('2026-12-06 08:59:10'))?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-07 09:00:00', $cron->proxima($this->sp('2026-12-06 09:00:30'))?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-07 09:00:00', $cron->proxima($this->sp('2026-12-06 23:59:00'))?->format('Y-m-d H:i:s'));
    }

    public function testProximaRespeitaDiasDaSemanaEPassos(): void
    {
        // Seg-sáb, de 15 em 15 min, das 6h às 20h. Domingo 12:00 → segunda 06:00.
        $cron = new CronExpressao('*/15 6-20 * * 1-6');
        $this->assertSame('2026-12-07 06:00:00', $cron->proxima($this->sp('2026-12-06 12:00:00'))?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-07 06:15:00', $cron->proxima($this->sp('2026-12-07 06:00:00'))?->format('Y-m-d H:i:s'));
    }

    public function testProximaNuncaCasaRetornaNulo(): void
    {
        $this->assertNull((new CronExpressao('30 3 31 2 *'))->proxima($this->sp('2026-12-06 00:00:00')));
    }

    public function testDescreveOsPadroesComuns(): void
    {
        $casos = [
            '* * * * *' => 'A cada minuto',
            '*/15 * * * *' => 'A cada 15 min',
            '0 * * * *' => 'De hora em hora, no minuto 0',
            '30 3 * * *' => 'Todo dia às 03:30',
            '0 9 * * *' => 'Todo dia às 09:00',
            '0 8 * * 1-5' => 'Dias úteis às 08:00',
            '0 9 * * 1' => 'Toda segunda-feira às 09:00',
            '0 9 * * 6' => 'Todo sábado às 09:00',
            '0 9 * * 0' => 'Todo domingo às 09:00',
            '0 9 * * 7' => 'Todo domingo às 09:00',
            '0 6 1 * *' => 'Todo dia 1 do mês às 06:00',
            '  0   9  * * *  ' => 'Todo dia às 09:00',
        ];
        foreach ($casos as $expr => $esperado) {
            $this->assertSame($esperado, CronExpressao::descrever($expr), $expr);
        }
    }

    public function testDescreveRetornaNuloParaComplexasOuInvalidas(): void
    {
        foreach (['0,15,30,45 * * * *', '0 0,12 * * *', '*/15 6-20 * * 1-6', '0 9 * * 1,3', '', '99 * * * *'] as $expr) {
            $this->assertNull(CronExpressao::descrever($expr), $expr);
        }
    }
}
