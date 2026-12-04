<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\FilaPdo;
use App\Modulos\Bancario\Repositorios\NucleoWebhookPdo;
use App\Modulos\Bancario\Seguranca\CofreBancario;

/**
 * Processa a fila de sinais só no sandbox. Homologação e produção não abrem HTTP.
 */
final class ProcessadorFilaWebhook
{
    public function processarSandbox(\PDO $tenant, ?int $escolaId, int $limite = 10): int
    {
        $tenantRef = $this->tenantRef($escolaId);
        $fila = new FilaBancaria(new FilaPdo($tenant));
        $conciliador = new ConciliadorWebhookBancoDoBrasil(
            new NucleoWebhookPdo($tenant),
            $fila,
            new ContadorTaxaPdo($tenant),
            new BaixaRecebivelService(new LiquidacaoBloqueada())
        );
        $processados = 0;
        for ($i = 0; $i < $limite; $i++) {
            $job = $this->reivindicar($tenant);
            if ($job === null) {
                break;
            }
            try {
                $provedor = (new MontadorProvedorCobrancaSandbox())->montar($tenant, (int) $job['integracao_id'], $tenantRef);
                if (!$provedor instanceof ProvedorCobrancaBancoDoBrasil) {
                    $fila->concluir((int) $job['id']);
                    continue;
                }
                $contexto = $this->contexto($tenant, (int) $job['integracao_id'], $tenantRef);
                $conciliador->processar($contexto, is_array($job['payload']) ? $job['payload'] : [], $provedor);
                $fila->concluir((int) $job['id']);
                $processados++;
            } catch (\Throwable) {
                $fila->falhar((int) $job['id'], 'Falha ao consultar o sandbox.', new \DateTimeImmutable('now'));
            }
        }
        return $processados;
    }

    /** @return array<string,mixed>|null */
    private function reivindicar(\PDO $pdo): ?array
    {
        $agora = (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $lease = (new \DateTimeImmutable('now'))->modify('+30 seconds')->format('Y-m-d H:i:s');
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                "SELECT id FROM bancario_fila
                 WHERE status = 'pendente' AND tipo = 'webhook_baixa' AND ambiente = 'sandbox'
                   AND disponivel_em <= :agora
                 ORDER BY id
                 LIMIT 1
                 FOR UPDATE"
            );
            $st->execute(['agora' => $agora]);
            $id = $st->fetchColumn();
            if ($id === false) {
                $pdo->commit();
                return null;
            }
            $up = $pdo->prepare(
                "UPDATE bancario_fila
                 SET status = 'processando', lease_ate = :lease, trabalhador = 'webhook-sandbox',
                     tentativas = tentativas + 1
                 WHERE id = :id AND status = 'pendente'"
            );
            $up->execute(['lease' => $lease, 'id' => (int) $id]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return (new FilaPdo($pdo))->buscar((int) $id);
    }

    private function contexto(\PDO $tenant, int $integracaoId, string $tenantRef): ContextoIntegracao
    {
        $st = $tenant->prepare(
            'SELECT id, uuid, ambiente, versao_credencial, provedor_codigo
             FROM bancario_integracoes WHERE id = :id'
        );
        $st->bindValue(':id', $integracaoId, \PDO::PARAM_INT);
        $st->execute();
        $linha = $st->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($linha) || (string) $linha['provedor_codigo'] !== 'banco_do_brasil') {
            throw new BancarioException('mapa_ausente', 'Integração do webhook não é Banco do Brasil.');
        }
        return new ContextoIntegracao(
            $tenantRef,
            (int) $linha['id'],
            (string) $linha['uuid'],
            AmbienteBancario::deTexto((string) $linha['ambiente']),
            (int) $linha['versao_credencial'],
            'banco_do_brasil'
        );
    }

    private function tenantRef(?int $escolaId): string
    {
        if ($escolaId === null) {
            return CofreBancario::referenciaTenant();
        }
        $master = $GLOBALS['_educatudo_master_pdo'] ?? null;
        if ($master instanceof \PDO) {
            $st = $master->prepare('SELECT slug FROM escolas WHERE id = :id');
            $st->bindValue(':id', $escolaId, \PDO::PARAM_INT);
            $st->execute();
            $slug = $st->fetchColumn();
            if (is_string($slug) && trim($slug) !== '') {
                return trim($slug);
            }
        }
        return 't' . $escolaId;
    }
}
