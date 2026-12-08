<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Uma fonte de métricas do mapa de infraestrutura (/master/infraestrutura).
 *
 * Cada coletor devolve o formato de ResultadoColeta. O MapaInfraestruturaService
 * guarda o último resultado no Redis e só chama coletar() de novo depois de
 * intervaloSegundos(), com trava para que dois masters olhando o mapa não
 * dupliquem a chamada (importante para Cloudflare e OCI, que têm limite de taxa).
 */
interface ColetorInfraestrutura
{
    /** Chave estável (vira chave do Redis e id da fonte no JSON do mapa). */
    public function chave(): string;

    /** Intervalo mínimo entre duas coletas reais. */
    public function intervaloSegundos(): int;

    /**
     * @param array<string,mixed>|null $anterior último resultado desta fonte (com 'bruto' e 'coletado_em'),
     *                                           usado para calcular taxas a partir de contadores
     * @return array<string,mixed> ver ResultadoColeta
     */
    public function coletar(?array $anterior): array;
}
