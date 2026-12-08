<?php

use App\Painel\Master\Services\Infraestrutura\ConsultasLentasService;
use PHPUnit\Framework\TestCase;

final class InfraestruturaConsultasLentasTest extends TestCase
{
    public function testOrigemSeparaBackupMonitoramentoEApp(): void
    {
        $this->assertSame('backup', ConsultasLentasService::origem('SELECT SQL_NO_CACHE * FROM `logs_auditoria`', 'educa_003_xdq'));
        $this->assertSame('monitoramento', ConsultasLentasService::origem('SELECT `ROUND` ( ... ) FROM `performance_schema` . `global_status` WHERE x = ?', ''));
        $this->assertSame('monitoramento', ConsultasLentasService::origem('SELECT `metric` FROM `mysql_option` . `option_usage_view`', ''));
        $this->assertSame('monitoramento', ConsultasLentasService::origem('SHOW VARIABLES LIKE ?', ''));
        $this->assertSame('app', ConsultasLentasService::origem('SHOW TABLES LIKE ?', 'educa_002_colag'));
        $this->assertSame('app', ConsultasLentasService::origem('SELECT * FROM `alunos` WHERE `id` = ?', 'educa_002_colag'));
    }

    public function testItemConverteTemposEDaDicas(): void
    {
        $c = ConsultasLentasService::item([
            'SCHEMA_NAME' => 'educa_002_colag', 'DIGEST' => 'abc',
            'DIGEST_TEXT' => "SELECT `j` . * , ( SELECT COUNT ( * ) FROM `jornadas_modulos` `jm` WHERE `jm` . `jornada_id` = `j` . `id` ) FROM `jornadas` `j`",
            'COUNT_STAR' => 484, 'SUM_TIMER_WAIT' => 114.2e12, 'AVG_TIMER_WAIT' => 236e9, 'MAX_TIMER_WAIT' => 1390e9,
            'SUM_ROWS_EXAMINED' => 484 * 5000, 'SUM_ROWS_SENT' => 484 * 46, 'SUM_ROWS_AFFECTED' => 0,
            'SUM_NO_INDEX_USED' => 288, 'SUM_NO_GOOD_INDEX_USED' => 0, 'SUM_CREATED_TMP_DISK_TABLES' => 3, 'SUM_SORT_MERGE_PASSES' => 0,
            'FIRST_SEEN' => '2026-12-03 01:00:00', 'LAST_SEEN' => '2026-12-08 18:00:00',
        ]);
        $this->assertSame('app', $c['origem']);
        $this->assertSame(114.2, $c['total_s']);
        $this->assertSame(236.0, $c['media_ms']);
        $this->assertSame(60, $c['sem_indice_pct']);
        $dicas = implode(' | ', $c['dicas']);
        $this->assertStringContainsString('falta índice', $dicas);
        $this->assertStringContainsString('subconsulta COUNT', $dicas);
        $this->assertStringContainsString('tabela temporária em disco', $dicas);
    }

    public function testDicaDeCacheSoParaLeituraFrequente(): void
    {
        $base = ['DIGEST' => 'x', 'SUM_TIMER_WAIT' => 1e12, 'AVG_TIMER_WAIT' => 1e9, 'MAX_TIMER_WAIT' => 2e9, 'SUM_ROWS_EXAMINED' => 0,
            'SUM_ROWS_SENT' => 0, 'SUM_ROWS_AFFECTED' => 0, 'SUM_NO_INDEX_USED' => 0, 'SUM_NO_GOOD_INDEX_USED' => 0,
            'SUM_CREATED_TMP_DISK_TABLES' => 0, 'SUM_SORT_MERGE_PASSES' => 0, 'SCHEMA_NAME' => 'educa_master', 'COUNT_STAR' => 90000];
        $leitura = ConsultasLentasService::item($base + ['DIGEST_TEXT' => 'SELECT COUNT ( * ) FROM `information_schema` . `tables` WHERE `table_schema` = SCHEMA ( )']);
        $insert = ConsultasLentasService::item($base + ['DIGEST_TEXT' => 'INSERT INTO `cron_execucoes_escolas` ( `a` ) VALUES (...)']);
        $this->assertStringContainsString('cache', implode(' ', $leitura['dicas']));
        $this->assertSame([], $insert['dicas']);
    }
}
