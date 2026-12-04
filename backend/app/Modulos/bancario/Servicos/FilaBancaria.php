<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Repositorios\FilaArmazenamentoInterface;
use App\Modulos\Bancario\Seguranca\SanitizadorBancario;

/**
 * Fila persistente própria. Não usa AIJobService.
 * Lease, retomada de lease expirado, backoff e DLQ.
 */
final class FilaBancaria
{
    public function __construct(private readonly FilaArmazenamentoInterface $armazenamento)
    {
    }

    /** @param array<string,mixed> $payload */
    public function enfileirar(int $integracaoId, string $ambiente, string $tipo, array $payload, string $disponivelEm, int $maxTentativas = 5): int
    {
        return $this->armazenamento->inserir([
            'integracao_id' => $integracaoId,
            'ambiente' => $ambiente,
            'tipo' => $tipo,
            'payload' => $payload,
            'status' => 'pendente',
            'tentativas' => 0,
            'max_tentativas' => $maxTentativas,
            'disponivel_em' => $disponivelEm,
            'lease_ate' => null,
            'trabalhador' => null,
            'ultimo_erro' => null,
        ]);
    }

    /** @return array<string,mixed>|null */
    public function reservar(string $trabalhador, \DateTimeImmutable $agora, int $leaseSegundos = 30): ?array
    {
        $lease = $agora->modify('+' . $leaseSegundos . ' seconds')->format('Y-m-d H:i:s');
        return $this->armazenamento->reivindicar($trabalhador, $agora->format('Y-m-d H:i:s'), $lease);
    }

    public function concluir(int $id): void
    {
        $job = $this->exigir($id);
        $job['status'] = 'concluido';
        $job['lease_ate'] = null;
        $job['trabalhador'] = null;
        $this->armazenamento->salvar($job);
    }

    public function falhar(int $id, string $erro, \DateTimeImmutable $agora): void
    {
        $job = $this->exigir($id);
        $job['ultimo_erro'] = SanitizadorBancario::limparTexto($erro);
        $job['lease_ate'] = null;
        $job['trabalhador'] = null;
        if ((int) $job['tentativas'] >= (int) $job['max_tentativas']) {
            $job['status'] = 'dlq';
        } else {
            $job['status'] = 'pendente';
            $espera = min(300, 2 ** (int) $job['tentativas']);
            $job['disponivel_em'] = $agora->modify('+' . $espera . ' seconds')->format('Y-m-d H:i:s');
        }
        $this->armazenamento->salvar($job);
    }

    public function recuperarExpirados(\DateTimeImmutable $agora): int
    {
        $agoraTxt = $agora->format('Y-m-d H:i:s');
        $n = 0;
        foreach ($this->armazenamento->listarExpirados($agoraTxt) as $job) {
            $job['lease_ate'] = null;
            $job['trabalhador'] = null;
            if ((int) $job['tentativas'] >= (int) $job['max_tentativas']) {
                $job['status'] = 'dlq';
            } else {
                $job['status'] = 'pendente';
                $job['disponivel_em'] = $agoraTxt;
            }
            $this->armazenamento->salvar($job);
            $n++;
        }
        return $n;
    }

    /** @return array<string,mixed> */
    private function exigir(int $id): array
    {
        $job = $this->armazenamento->buscar($id);
        if ($job === null) {
            throw new \RuntimeException('Job bancário inexistente.');
        }
        return $job;
    }
}
