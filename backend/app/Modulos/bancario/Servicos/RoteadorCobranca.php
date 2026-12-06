<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\DTO\RotaResolvida;
use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * Escolhe a integração por finalidade, categoria, unidade, modalidade, ambiente e vigência.
 * Empate de especificidade e prioridade é rejeitado. Não há fallback para o Asaas.
 */
final class RoteadorCobranca
{
    /**
     * @param (\Closure(int,int):bool)|null $mesmaPessoaJuridica compara a unidade da conta com a da cobrança
     */
    public function __construct(private readonly ?\Closure $mesmaPessoaJuridica = null)
    {
    }

    /**
     * @param list<array<string,mixed>> $rotas
     */
    public function resolver(array $rotas, PedidoEmissao $pedido, string $ambiente, string $provedorDaIntegracao): RotaResolvida
    {
        $candidatas = [];
        foreach ($rotas as $rota) {
            if ((int) ($rota['ativo'] ?? 0) !== 1) {
                continue;
            }
            if ((string) ($rota['ambiente'] ?? '') !== $ambiente) {
                continue;
            }
            if ((string) ($rota['finalidade'] ?? '') !== $pedido->finalidade) {
                continue;
            }
            if ((string) ($rota['modalidade'] ?? '') !== $pedido->modalidade) {
                continue;
            }
            if (!$this->vigente($rota, $pedido->dataReferencia)) {
                continue;
            }
            $categoria = $rota['categoria'] ?? null;
            if ($categoria !== null && $categoria !== $pedido->categoria) {
                continue;
            }
            $unidade = $rota['unidade_id'] ?? null;
            if ($unidade !== null && (int) $unidade !== (int) $pedido->unidadeId) {
                continue;
            }
            if (!$this->contaCompativel($rota, $pedido)) {
                continue;
            }
            $especificidade = ($categoria !== null ? 2 : 0) + ($unidade !== null ? 2 : 0);
            $candidatas[] = ['rota' => $rota, 'especificidade' => $especificidade];
        }

        if ($candidatas === []) {
            throw new BancarioException('rota_nao_encontrada', 'Nenhuma rota bancária para esta finalidade.');
        }

        $max = max(array_column($candidatas, 'especificidade'));
        $filtradas = array_values(array_filter(
            $candidatas,
            static fn (array $item): bool => $item['especificidade'] === $max
        ));
        $prioridade = min(array_map(static fn (array $item): int => (int) $item['rota']['prioridade'], $filtradas));
        $finais = array_values(array_filter(
            $filtradas,
            static fn (array $item): bool => (int) $item['rota']['prioridade'] === $prioridade
        ));
        if (count($finais) !== 1) {
            throw new BancarioException('roteamento_ambiguo', 'Há mais de uma rota com a mesma prioridade.');
        }
        $escolhida = $finais[0]['rota'];
        return new RotaResolvida(
            (int) $escolhida['integracao_id'],
            (string) ($escolhida['provedor_codigo'] ?? $provedorDaIntegracao),
            $ambiente,
            $prioridade
        );
    }

    /** @param array<string,mixed> $rota */
    private function contaCompativel(array $rota, PedidoEmissao $pedido): bool
    {
        $contaUnidade = (int) ($rota['conta_unidade_id'] ?? 0);
        $pedidoUnidade = (int) ($pedido->unidadeId ?? 0);
        if ($contaUnidade <= 0 || $pedidoUnidade <= 0 || $contaUnidade === $pedidoUnidade) {
            return true;
        }
        return $this->mesmaPessoaJuridica !== null && ($this->mesmaPessoaJuridica)($contaUnidade, $pedidoUnidade);
    }

    /** @param array<string,mixed> $rota */
    private function vigente(array $rota, string $data): bool
    {
        $inicio = (string) ($rota['vigencia_inicio'] ?? '');
        $fim = $rota['vigencia_fim'] ?? null;
        if ($inicio !== '' && $data < $inicio) {
            return false;
        }
        if (is_string($fim) && $fim !== '' && $data > $fim) {
            return false;
        }
        return true;
    }
}
