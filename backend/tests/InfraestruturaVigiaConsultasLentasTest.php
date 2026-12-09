<?php

use App\Painel\Master\Services\Infraestrutura\VigiaConsultasLentas as V;
use PHPUnit\Framework\TestCase;

final class InfraestruturaVigiaConsultasLentasTest extends TestCase
{
    private const T0 = 1796700000;
    private const ESCOLAS = ['educa_002_colag' => 'COLAG'];

    private static function linha(string $schema, string $sql, int $vezes, float $totalSeg, int $lidas = 0, string $digest = 'd1'): array
    {
        return ['SCHEMA_NAME' => $schema, 'DIGEST' => $digest, 'DIGEST_TEXT' => $sql, 'COUNT_STAR' => $vezes,
            'SUM_TIMER_WAIT' => $totalSeg * 1e12, 'SUM_ROWS_EXAMINED' => $lidas, 'SUM_ROWS_SENT' => $vezes * 10,
            'SUM_ROWS_AFFECTED' => 0, 'SUM_NO_INDEX_USED' => $vezes, 'SUM_NO_GOOD_INDEX_USED' => 0, 'SUM_CREATED_TMP_DISK_TABLES' => 0];
    }

    public function testPrimeiraLeituraSoAprende(): void
    {
        $r = V::avaliar([self::linha('educa_002_colag', 'SELECT * FROM jornadas WHERE x = ?', 10, 50)], [], self::T0, self::ESCOLAS);
        $this->assertSame([], $r['eventos']);
        $this->assertArrayHasKey('educa_002_colag|d1', $r['estado']['digests']);
    }

    public function testAvisaComNomeDaEscolaQuandoMediaDoIntervaloPassaDe2s(): void
    {
        $sql = 'SELECT * FROM jornadas WHERE x = ?';
        $r = V::avaliar([self::linha('educa_002_colag', $sql, 100, 10)], [], self::T0, self::ESCOLAS);
        // 12 execuções novas somando 30 s → 2,5 s de média no intervalo (o acumulado seria ~0,36 s)
        $r = V::avaliar([self::linha('educa_002_colag', $sql, 112, 40, 600000)], $r['estado'], self::T0 + 600, self::ESCOLAS);

        $this->assertCount(1, $r['eventos']);
        $e = $r['eventos'][0];
        $this->assertSame('Consulta lenta · COLAG', $e['titulo']);
        $this->assertStringContainsString('2,5 s em média · 12 vezes nos últimos 10 min', $e['texto']);
        $this->assertStringContainsString('Banco: educa_002_colag', $e['texto']);
        $this->assertStringContainsString('Dica:', $e['texto']);

        // Mesma consulta lenta de novo 10 min depois: não repete (só depois de 6 h).
        $r = V::avaliar([self::linha('educa_002_colag', $sql, 124, 70)], $r['estado'], self::T0 + 1200, self::ESCOLAS);
        $this->assertSame([], $r['eventos']);
    }

    public function testIntervaloRapidoNaoAvisa(): void
    {
        $sql = 'SELECT * FROM jornadas WHERE x = ?';
        $r = V::avaliar([self::linha('educa_002_colag', $sql, 100, 300)], [], self::T0, self::ESCOLAS);
        // acumulado é 3 s/vez, mas as 50 novas levaram 0,1 s cada
        $r = V::avaliar([self::linha('educa_002_colag', $sql, 150, 305)], $r['estado'], self::T0 + 600, self::ESCOLAS);
        $this->assertSame([], $r['eventos']);
    }

    public function testBackupFicaDeFora(): void
    {
        $sql = 'SELECT SQL_NO_CACHE * FROM `logs_auditoria`';
        $r = V::avaliar([self::linha('educa_003_xdq', $sql, 7, 1000)], [], self::T0, self::ESCOLAS);
        $r = V::avaliar([self::linha('educa_003_xdq', $sql, 8, 1300)], $r['estado'], self::T0 + 600, self::ESCOLAS);
        $this->assertSame([], $r['eventos']);
    }

    public function testNoMaximoTresAvisosMaisResumo(): void
    {
        $antes = $depois = [];
        for ($i = 1; $i <= 5; $i++) {
            $antes[] = self::linha('educa_002_colag', "SELECT * FROM t{$i} WHERE x = ?", 1, 1, 0, "d{$i}");
            $depois[] = self::linha('educa_002_colag', "SELECT * FROM t{$i} WHERE x = ?", 3, 1 + 3 * $i, 0, "d{$i}");
        }
        $r = V::avaliar($antes, [], self::T0, self::ESCOLAS);
        $r = V::avaliar($depois, $r['estado'], self::T0 + 600, self::ESCOLAS);
        $this->assertCount(4, $r['eventos']);
        $this->assertSame('Mais consultas lentas', $r['eventos'][3]['titulo']);
        $this->assertStringContainsString('t5', $r['eventos'][0]['texto']); // a que mais pesou vem primeiro
    }
}
