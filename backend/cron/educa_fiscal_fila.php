<?php

/**
 * Fila do Educa Fiscal. Recupera lease, aplica webhook já gravado, consulta a mesma
 * referência e emite NFS-e, NF-e ou NFC-e já enfileirada.
 *
 *   php backend/cron/educa_fiscal_fila.php
 */

date_default_timezone_set('America/Sao_Paulo');

$autoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

require_once __DIR__ . '/../app/Core/cron_multi_tenant_helper.php';

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;
use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoPdo;
use App\Modulos\EducaFiscal\Repositorios\OutboxPdo;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalPdo;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Servicos\ConsumidorOutboxFiscal;
use App\Modulos\EducaFiscal\Servicos\EmissorNfceFiscal;
use App\Modulos\EducaFiscal\Servicos\EmissorNfeFiscal;
use App\Modulos\EducaFiscal\Servicos\EmissorServicoFiscal;
use App\Modulos\EducaFiscal\Servicos\IntencaoFiscalService;
use App\Modulos\EducaFiscal\Servicos\ProcessadorWebhookFiscal;
use App\Modulos\EducaFiscal\Servicos\ReconciliadorDocumentosFiscal;

CronMultiTenantHelper::run(function (?int $escolaId) {
    $db = \Database::getInstance();
    $tabela = $db->fetch(
        'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        ['fiscal_webhook_eventos']
    );
    if (!$tabela) {
        return 0;
    }
    $pdo = $db->getPdo();
    $agora = new \DateTimeImmutable('now');
    $texto = $agora->format('Y-m-d H:i:s');
    $repo = new WebhookFiscalPdo($pdo);
    $outbox = new OutboxPdo($pdo);
    $feitos = 0;
    $feitos += fiscalEtapa($escolaId, 'webhooks', fn () => (new ProcessadorWebhookFiscal($repo))->processar($texto));
    $feitos += fiscalEtapa($escolaId, 'leases', fn () => (new ConsumidorOutboxFiscal($outbox))->recuperar($agora));

    // Sem cofre (MASTER_ENCRYPTION_KEY) nada fala com a Focus: registra e para aqui.
    $contexto = fiscalEtapa($escolaId, 'cofre', function () use ($escolaId) {
        $tenant = fiscalTenantRef($escolaId);
        return [CofreFiscal::doAmbiente($tenant), $tenant];
    }, null);
    if (!is_array($contexto)) {
        return $feitos;
    }
    [$cofre, $tenant] = $contexto;
    $cliente = new ClienteFocus(new TransporteCurlFocus());
    $intencoes = new IntencaoFiscalService(new ArmazenamentoIntencaoPdo($pdo));

    // Cada etapa isolada: falha em uma não impede as outras nem some sem registro.
    $etapas = [
        'consulta' => [new ReconciliadorDocumentosFiscal($repo, $outbox, $cliente, $cofre, $tenant), 'consultarPendentes', 20],
        'nfse' => [new EmissorServicoFiscal($repo, $outbox, $cliente, $cofre, $tenant), 'emitirUma', 5],
        'nfe' => [new EmissorNfeFiscal($repo, $outbox, $intencoes, $cliente, $cofre, $tenant), 'emitirUma', 5],
        'nfce' => [new EmissorNfceFiscal($repo, $outbox, $intencoes, $cliente, $cofre, $tenant), 'emitirUma', 5],
    ];
    foreach ($etapas as $nome => [$servico, $metodo, $limite]) {
        $feitos += fiscalEtapa($escolaId, $nome, function () use ($servico, $metodo, $limite, $agora) {
            $n = 0;
            for ($i = 0; $i < $limite; $i++) {
                $um = $servico->{$metodo}('cron-fiscal', $agora);
                if ($um === 0) {
                    break;
                }
                $n += $um;
            }
            return $n;
        });
    }
    return $feitos;
});

function fiscalTenantRef(?int $escolaId): string
{
    $atual = CofreFiscal::referenciaTenant();
    if ($atual !== 'local' || $escolaId === null || $escolaId <= 0) {
        return $atual;
    }
    $master = \Database::createMasterPdo();
    $st = $master->prepare('SELECT slug FROM escolas WHERE id = :id LIMIT 1');
    $st->execute(['id' => $escolaId]);
    $slug = trim((string) $st->fetchColumn());
    return $slug !== '' ? $slug : $atual;
}

/**
 * Roda uma etapa e registra a falha sem token nem corpo da nota (só classe, código e mensagem curta).
 *
 * @return mixed
 */
function fiscalEtapa(?int $escolaId, string $etapa, callable $fn, mixed $padrao = 0): mixed
{
    try {
        return $fn();
    } catch (\Throwable $e) {
        $codigo = $e instanceof FiscalException ? $e->codigo : get_class($e);
        $msg = sprintf(
            '[educa_fiscal_fila] escola=%s etapa=%s erro=%s msg=%s',
            $escolaId === null ? '-' : (string) $escolaId,
            $etapa,
            $codigo,
            substr(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '', 0, 200)
        );
        error_log($msg);
        if (class_exists(\App\Core\Logger::class)) {
            \App\Core\Logger::error($msg, ['etapa' => $etapa, 'codigo' => $codigo], 'educa_fiscal');
        }
        return $padrao;
    }
}
