<?php

namespace App\Modulos\Bancario\Servicos;

use App\Core\Database;
use App\Core\MasterTenantConnection;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\RespostaWebhook;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Repositorios\FilaPdo;
use App\Modulos\Bancario\Repositorios\NucleoWebhookPdo;

/**
 * O UUID só escolhe a escola. Sem o certificado mTLS verificado, o corpo continua sendo só um sinal.
 */
final class EntradaHttpWebhook
{
    public function receber(string $provedor, string $uuid, string $corpo, bool $mtls): RespostaWebhook
    {
        if ($provedor !== 'banco-do-brasil' || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid)) {
            return new RespostaWebhook(404, false, 'mapa_ausente');
        }
        try {
            $master = $GLOBALS['_educatudo_master_pdo'] ?? Database::createMasterPdo();
            $escolaId = (new ResolvedorMapaMaster($master))->escolaIdPorUuid($uuid);
            if (defined('TENANT_ID') && (int) TENANT_ID !== $escolaId) {
                return new RespostaWebhook(404, false, 'mapa_ausente');
            }
            $pdo = $this->pdoDaEscola($escolaId);
            if (!$pdo instanceof \PDO) {
                return new RespostaWebhook(503, false, 'tenant_indisponivel');
            }
            $st = $pdo->prepare(
                'SELECT id, provedor_codigo, ambiente, versao_credencial
                 FROM bancario_integracoes WHERE uuid = :uuid LIMIT 1'
            );
            $st->execute(['uuid' => $uuid]);
            $linha = $st->fetch(\PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            return new RespostaWebhook(404, false, 'mapa_ausente');
        }
        if (!is_array($linha) || (string) $linha['provedor_codigo'] !== 'banco_do_brasil') {
            return new RespostaWebhook(404, false, 'mapa_ausente');
        }
        $contexto = new ContextoIntegracao(
            $this->tenantRef($escolaId),
            (int) $linha['id'],
            $uuid,
            AmbienteBancario::deTexto((string) $linha['ambiente']),
            (int) $linha['versao_credencial'],
            'banco_do_brasil'
        );
        $conciliador = new ConciliadorWebhookBancoDoBrasil(
            new NucleoWebhookPdo($pdo),
            new FilaBancaria(new FilaPdo($pdo)),
            new ContadorTaxaPdo($pdo),
            new BaixaRecebivelService(new LiquidacaoBloqueada())
        );
        return $conciliador->receber($contexto, $corpo, $mtls);
    }

    private function pdoDaEscola(int $escolaId): ?\PDO
    {
        if (defined('TENANT_ID') && (int) TENANT_ID === $escolaId) {
            return Database::getInstance()->getPdo();
        }
        $aberto = MasterTenantConnection::getPdoAndEscola($escolaId);
        return is_array($aberto) ? $aberto['pdo'] : null;
    }

    private function tenantRef(int $escolaId): string
    {
        if (defined('TENANT_SLUG') && trim((string) TENANT_SLUG) !== '') {
            return trim((string) TENANT_SLUG);
        }
        return 't' . $escolaId;
    }
}
