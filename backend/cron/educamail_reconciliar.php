<?php
/**
 * Reconciliação do EducaMail (a OCI não tem webhook de entrega):
 *  1. verifica DNS/OCI dos domínios com verificação vencida (backoff no DominioService);
 *  2. sincroniza approved senders ainda não ACTIVE;
 *  3. avança escolas em "pendente DNS"/"verificando";
 *  4. coleta eventos do OCI Logging (janela com sobreposição, dedupe por id) e concilia em cada escola;
 *  5. importa a lista de supressão da OCI (a cada hora).
 *
 * Cron (a cada 5 minutos):
 *   0-59/5 * * * * /usr/bin/php /caminho/backend/cron/educamail_reconciliar.php >> /caminho/backend/storage/logs/cron_educamail_saida.log 2>&1
 */

use App\Modulos\EducaMail\Services\ConfiguracaoEscolaService;
use App\Modulos\EducaMail\Services\ConfiguracaoMasterService;
use App\Modulos\EducaMail\Services\DominioService;
use App\Modulos\EducaMail\Services\LogsOciService;
use App\Modulos\EducaMail\Suporte\Sanitizador;

require __DIR__ . '/educamail_comum.php';

$erroCurto = static fn(\Throwable $e) => get_class($e) . ' ' . Sanitizador::erro($e->getMessage(), 200);

try {
    if (!educamail_instalado() || !educamail_lock('reconciliar')) {
        exit(0);
    }
    $master = educamail_master();
    $cfg = new ConfiguracaoMasterService($master);
    $provedor = $cfg->provedor();
    $resumo = [];

    if ($cfg->credencialOci() !== null) {
        $dominios = DominioService::criar($master);
        $verificados = 0;
        foreach ($dominios->pendentesDeVerificacao(20) as $id) {
            try {
                $dominios->verificar($id);
                $verificados++;
            } catch (\Throwable $e) {
                educamail_log('reconciliar', 'domínio #' . $id . ': ' . $erroCurto($e));
            }
        }
        $resumo[] = 'dominios=' . $verificados;

        $remetentes = $master->query("SELECT email, dominio_id, escola_id FROM educamail_remetentes_aprovados
                WHERE oci_estado IS NULL OR oci_estado NOT IN ('ACTIVE', 'DELETED') ORDER BY atualizado_em LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($remetentes as $r) {
            try {
                $dominios->garantirRemetente((string) $r['email'], (int) $r['dominio_id'], $r['escola_id'] === null ? null : (int) $r['escola_id']);
            } catch (\Throwable $e) {
                educamail_log('reconciliar', 'remetente do domínio #' . (int) $r['dominio_id'] . ': ' . $erroCurto($e));
            }
        }
        $resumo[] = 'remetentes=' . count($remetentes);

        $escolas = $master->query("SELECT c.escola_id FROM educamail_escolas c JOIN escolas e ON e.id = c.escola_id AND e.ativo = 1
                WHERE c.habilitado = 1 AND c.estado IN ('pendente_dns', 'verificando')")->fetchAll(PDO::FETCH_COLUMN);
        $avancadas = 0;
        foreach ($escolas as $escolaId) {
            try {
                if ((new ConfiguracaoEscolaService(educamail_contexto((int) $escolaId)))->reconciliar() !== null) {
                    $avancadas++;
                }
            } catch (\Throwable $e) {
                educamail_log('reconciliar', 'escola ' . (int) $escolaId . ': ' . $erroCurto($e));
            }
        }
        $resumo[] = 'escolas_avancadas=' . $avancadas . '/' . count($escolas);
    }

    $logs = new LogsOciService($master);
    if ((int) ($provedor['logs_habilitados'] ?? 0) === 1 && $cfg->ativo()) {
        try {
            $r = $logs->coletar($cfg->clienteLogs(), (string) $provedor['compartimento_ocid']);
            $resumo[] = 'eventos=' . $r['eventos'] . ' novos=' . $r['novos'];
        } catch (\Throwable $e) {
            educamail_log('reconciliar', 'coleta OCI Logging: ' . $erroCurto($e));
        }
    }
    $conciliados = 0;
    foreach ($logs->escolasPendentes() as $escolaId) {
        try {
            $conciliados += $logs->conciliarEscola(educamail_contexto($escolaId));
        } catch (\Throwable $e) {
            educamail_log('reconciliar', 'conciliação escola ' . $escolaId . ': ' . $erroCurto($e));
        }
    }
    $resumo[] = 'conciliados=' . $conciliados;

    if ($cfg->ativo()) {
        $ultima = $master->query("SELECT ultima_execucao_em FROM educamail_checkpoints WHERE fonte = 'oci_supressoes'")->fetchColumn();
        if (!$ultima || strtotime((string) $ultima) < time() - 3600) {
            try {
                $resumo[] = 'supressoes_oci=' . $logs->importarSupressoes($cfg->clienteEmail());
            } catch (\Throwable $e) {
                educamail_log('reconciliar', 'supressões OCI: ' . $erroCurto($e));
            }
        }
    }

    educamail_log('reconciliar', implode(' ', $resumo));
} catch (\Throwable $e) {
    educamail_log('reconciliar', 'FATAL: ' . $erroCurto($e));
    exit(1);
}
exit(0);
