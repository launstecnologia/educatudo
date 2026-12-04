<?php

namespace App\Modulos\Bancario\Repositorios;

final class FilaMemoria implements FilaArmazenamentoInterface
{
    /** @var array<int,array<string,mixed>> */
    public array $jobs = [];

    private int $seq = 1;

    public function inserir(array $job): int
    {
        $id = $this->seq++;
        $job['id'] = $id;
        $job['tentativas'] = $job['tentativas'] ?? 0;
        $job['status'] = $job['status'] ?? 'pendente';
        $this->jobs[$id] = $job;
        return $id;
    }

    public function buscar(int $id): ?array
    {
        return $this->jobs[$id] ?? null;
    }

    public function reivindicar(string $trabalhador, string $agora, string $leaseAte): ?array
    {
        foreach ($this->jobs as $id => $job) {
            if ($job['status'] !== 'pendente') {
                continue;
            }
            if ((string) $job['disponivel_em'] > $agora) {
                continue;
            }
            $job['status'] = 'processando';
            $job['lease_ate'] = $leaseAte;
            $job['trabalhador'] = $trabalhador;
            $job['tentativas'] = (int) $job['tentativas'] + 1;
            $this->jobs[$id] = $job;
            return $job;
        }
        return null;
    }

    public function salvar(array $job): void
    {
        $this->jobs[(int) $job['id']] = $job;
    }

    public function listarExpirados(string $agora): array
    {
        $lista = [];
        foreach ($this->jobs as $job) {
            if ($job['status'] === 'processando' && $job['lease_ate'] !== null && (string) $job['lease_ate'] < $agora) {
                $lista[] = $job;
            }
        }
        return $lista;
    }
}
