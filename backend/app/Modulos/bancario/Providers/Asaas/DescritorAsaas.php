<?php

namespace App\Modulos\Bancario\Providers\Asaas;

use App\Modulos\Bancario\Contracts\ProvedorBancarioInterface;
use App\Modulos\Bancario\DTO\CapacidadesProvedor;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * Asaas como banco escolhido pela escola.
 * Guarda a chave da própria escola. Não chama a API nesta fase e não usa o Asaas do master.
 */
final class DescritorAsaas implements ProvedorBancarioInterface
{
    public function codigo(): string
    {
        return 'asaas';
    }

    public function capacidades(AmbienteBancario $ambiente): CapacidadesProvedor
    {
        return new CapacidadesProvedor(false, false, false, false, false, false, false);
    }

    public function esquemaConfiguracao(): array
    {
        return [
            [
                'nome' => 'api_key',
                'tipo' => 'texto',
                'segredo' => true,
                'obrigatorio' => true,
                'ajuda' => 'Chave da conta Asaas da escola. Não é a chave de faturamento da plataforma.',
            ],
        ];
    }

    public function validarConfiguracao(array $configuracao): array
    {
        $erros = [];
        if (trim((string) ($configuracao['api_key'] ?? '')) === '') {
            $erros[] = 'api_key';
        }
        return $erros;
    }

    public function testarConexao(ContextoIntegracao $contexto, array $configuracao): ResultadoProvedor
    {
        throw new BancarioException(
            'comunicacao_indisponivel',
            'A conexão com o Asaas da escola fica para a fase do adaptador. Nenhuma cobrança foi emitida.'
        );
    }
}
