<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Repositorios\OutboxArmazenamentoInterface;

/**
 * Reserva a intenção para um trabalhador. Não transmite e não cria outra referência.
 */
final class ConsumidorOutboxFiscal
{
    public function __construct(private readonly OutboxArmazenamentoInterface $outbox)
    {
    }

    /** @return array<string,mixed>|null */
    public function reservar(string $trabalhador, \DateTimeImmutable $agora, int $leaseSegundos = 30): ?array
    {
        $lease = $agora->modify('+' . $leaseSegundos . ' seconds')->format('Y-m-d H:i:s');
        return $this->outbox->reivindicar($trabalhador, $agora->format('Y-m-d H:i:s'), $lease);
    }

    public function recuperar(\DateTimeImmutable $agora): int
    {
        return $this->outbox->recuperarExpirados($agora->format('Y-m-d H:i:s'));
    }
}
