<?php
/**
 * Retenção do EducaMail: minimiza corpo de mensagens críticas, exclui mensagens além da retenção da escola,
 * limpa supressões temporárias vencidas, contadores de quota antigos e eventos OCI já conciliados (> 90 dias).
 *
 * Cron (diário, madrugada):
 * 30 3 * * * /usr/bin/php /caminho/backend/cron/educamail_retencao.php >> /caminho/backend/storage/logs/cron_educamail.log 2>&1
 */

use App\Modulos\EducaMail\Services\ConfiguracaoMasterService;
use App\Modulos\EducaMail\Services\QuotaService;
use App\Modulos\EducaMail\Services\RetencaoService;
use App\Modulos\EducaMail\Suporte\Sanitizador;

require __DIR__ . '/educamail_comum.php';

try {
    if (!educamail_instalado() || !educamail_lock('retencao')) {
        exit(0);
    }
    $master = educamail_master();
    $padrao = (int) ((new ConfiguracaoMasterService($master))->provedor()['retencao_dias_padrao'] ?? 180);
    $escolas = $master->query('SELECT c.escola_id, c.retencao_dias FROM educamail_escolas c JOIN escolas e ON e.id = c.escola_id')->fetchAll(PDO::FETCH_ASSOC);
    $total = ['corpos' => 0, 'mensagens' => 0, 'anexos' => 0, 'supressoes' => 0];
    foreach ($escolas as $e) {
        try {
            $r = (new RetencaoService(educamail_contexto((int) $e['escola_id'])))->executar((int) ($e['retencao_dias'] ?: $padrao));
            foreach ($r as $k => $v) {
                $total[$k] += $v;
            }
        } catch (\Throwable $ex) {
            educamail_log('retencao', 'escola ' . (int) $e['escola_id'] . ': ' . get_class($ex));
        }
    }
    (new QuotaService($master))->limparAntigos();
    $eventos = $master->exec('DELETE FROM educamail_eventos_oci WHERE conciliado = 1 AND recebido_em < DATE_SUB(NOW(), INTERVAL 90 DAY)');
    $institucionais = $master->prepare('DELETE FROM educamail_envios_institucionais WHERE criado_em < DATE_SUB(NOW(), INTERVAL :d DAY)');
    $institucionais->execute([':d' => max(30, $padrao)]);

    educamail_log('retencao', sprintf(
        'escolas=%d corpos_minimizados=%d mensagens_excluidas=%d anexos=%d supressoes_vencidas=%d eventos_oci=%d institucionais=%d',
        count($escolas), $total['corpos'], $total['mensagens'], $total['anexos'], $total['supressoes'], (int) $eventos, $institucionais->rowCount()
    ));
} catch (\Throwable $e) {
    educamail_log('retencao', 'FATAL: ' . get_class($e) . ' ' . Sanitizador::erro($e->getMessage(), 200));
    exit(1);
}
exit(0);
