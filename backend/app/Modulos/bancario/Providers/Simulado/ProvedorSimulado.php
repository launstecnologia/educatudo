<?php

namespace App\Modulos\Bancario\Providers\Simulado;

use App\Modulos\Bancario\Contracts\AutenticacaoBancariaInterface;
use App\Modulos\Bancario\Contracts\ProvedorBancarioInterface;
use App\Modulos\Bancario\Contracts\ProvedorBolePixInterface;
use App\Modulos\Bancario\Contracts\ProvedorBoletoInterface;
use App\Modulos\Bancario\Contracts\ProvedorConciliacaoInterface;
use App\Modulos\Bancario\Contracts\ProvedorDevolucaoInterface;
use App\Modulos\Bancario\Contracts\ProvedorPixInterface;
use App\Modulos\Bancario\Contracts\ProvedorWebhookInterface;
use App\Modulos\Bancario\DTO\CapacidadesProvedor;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * Provedor interno da Fase 02. Não fala com o Banco do Brasil e não produz payload oficial.
 * Indisponível em produção.
 */
final class ProvedorSimulado implements
    ProvedorBancarioInterface,
    AutenticacaoBancariaInterface,
    ProvedorBoletoInterface,
    ProvedorBolePixInterface,
    ProvedorPixInterface,
    ProvedorWebhookInterface,
    ProvedorConciliacaoInterface,
    ProvedorDevolucaoInterface
{
    /** @var array<string,ResultadoProvedor> */
    private array $registrados = [];

    public int $chamadasRegistro = 0;

    public function codigo(): string
    {
        return 'simulado';
    }

    public function capacidades(AmbienteBancario $ambiente): CapacidadesProvedor
    {
        $this->bloquearProducao($ambiente);
        return new CapacidadesProvedor(true, true, true, true, true, true, false);
    }

    public function esquemaConfiguracao(): array
    {
        return [
            ['nome' => 'cenario', 'tipo' => 'texto', 'segredo' => false, 'obrigatorio' => false],
        ];
    }

    public function validarConfiguracao(array $configuracao): array
    {
        return [];
    }

    public function testarConexao(ContextoIntegracao $contexto, array $configuracao): ResultadoProvedor
    {
        $this->bloquearProducao($contexto->ambiente);
        if (($configuracao['cenario'] ?? '') === 'falha_credencial') {
            return new ResultadoProvedor(false, 'credencial', false);
        }
        return new ResultadoProvedor(true, null, false, null, null, null, null, null, null, 'conexao_ok');
    }

    public function urlDoToken(AmbienteBancario $ambiente): string
    {
        $this->bloquearProducao($ambiente);
        return 'simulado://token/' . $ambiente->value;
    }

    public function escopos(AmbienteBancario $ambiente): array
    {
        $this->bloquearProducao($ambiente);
        return ['simulado.leitura'];
    }

    public function registrarBoleto(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia): ResultadoProvedor
    {
        return $this->registrar($contexto, $pedido, $chaveIdempotencia, false);
    }

    public function registrarBolePix(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia): ResultadoProvedor
    {
        return $this->registrar($contexto, $pedido, $chaveIdempotencia, true);
    }

    public function criarPixImediato(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia): ResultadoProvedor
    {
        $this->capacidades($contexto->ambiente)->exigir('pix_imediato');
        return $this->registrar($contexto, $pedido, $chaveIdempotencia, false);
    }

    public function criarPixComVencimento(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia): ResultadoProvedor
    {
        $this->capacidades($contexto->ambiente)->exigir('pix_vencimento');
        return $this->registrar($contexto, $pedido, $chaveIdempotencia, false);
    }

    public function consultarBoleto(ContextoIntegracao $contexto, string $chaveIdempotencia): ResultadoProvedor
    {
        return $this->consultarPorIdempotencia($contexto, $chaveIdempotencia);
    }

    public function alterarBoleto(ContextoIntegracao $contexto, string $idExterno): ResultadoProvedor
    {
        $this->bloquearProducao($contexto->ambiente);
        return new ResultadoProvedor(true, null, true, $idExterno, null, null, null, null, null, 'alterado');
    }

    public function baixarBoleto(ContextoIntegracao $contexto, string $idExterno): ResultadoProvedor
    {
        $this->bloquearProducao($contexto->ambiente);
        return new ResultadoProvedor(true, null, true, $idExterno, null, null, null, null, null, 'baixado');
    }

    public function cancelarPix(ContextoIntegracao $contexto, string $idExterno): ResultadoProvedor
    {
        $this->bloquearProducao($contexto->ambiente);
        return new ResultadoProvedor(true, null, true, $idExterno, null, null, null, null, null, 'pix_cancelado');
    }

    public function consultarPorIdempotencia(ContextoIntegracao $contexto, string $chaveIdempotencia): ResultadoProvedor
    {
        $this->bloquearProducao($contexto->ambiente);
        return $this->registrados[$this->chave($contexto, $chaveIdempotencia)]
            ?? new ResultadoProvedor(false, 'nao_encontrado', false);
    }

    public function solicitarDevolucao(ContextoIntegracao $contexto, string $chaveIdempotencia, string $valor): ResultadoProvedor
    {
        $this->capacidades($contexto->ambiente)->exigir('devolucao');
        return new ResultadoProvedor(true, null, true, 'dev-' . $chaveIdempotencia, null, null, null, null, null, 'solicitada');
    }

    public function validarWebhook(array $cabecalhos, string $corpo): bool
    {
        throw new BancarioException(
            'comunicacao_indisponivel',
            'Webhook do provedor simulado não está exposto nesta fase.'
        );
    }

    public function interpretarWebhook(string $corpo): array
    {
        throw new BancarioException(
            'comunicacao_indisponivel',
            'Webhook do provedor simulado não está exposto nesta fase.'
        );
    }

    public function pixAutomatico(): void
    {
        throw new BancarioException('operacao_nao_suportada', 'Pix Automático está fora do MVP.');
    }

    private function registrar(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia, bool $bolepix): ResultadoProvedor
    {
        $this->bloquearProducao($contexto->ambiente);
        $this->chamadasRegistro++;
        $cenario = $pedido->cenario ?? 'sucesso';
        $chave = $this->chave($contexto, $chaveIdempotencia);

        if ($cenario === 'falha_credencial') {
            return new ResultadoProvedor(false, 'credencial', false);
        }
        if ($cenario === 'rate_limit') {
            return new ResultadoProvedor(false, 'rate_limit', false, null, null, null, null, null, 30);
        }
        if ($cenario === 'timeout_antes') {
            return new ResultadoProvedor(false, 'timeout_antes', false);
        }

        $id = 'sim-' . substr(hash('sha256', $chave), 0, 20);
        $pix = $bolepix || str_starts_with($pedido->metodo, 'pix') ? '00020126580014BR.GOV.BCB.PIX' : null;
        $resultado = new ResultadoProvedor(
            $cenario !== 'timeout_depois',
            $cenario === 'timeout_depois' ? 'timeout_depois' : null,
            true,
            $id,
            '000' . str_pad((string) $pedido->origemId, 10, '0', STR_PAD_LEFT),
            '34191.79001 01043.510047 91020.150008 4 84410000015000',
            '34191844100000150001790010104351004791020150008',
            $pix,
            null,
            'NORMAL'
        );
        $this->registrados[$chave] = new ResultadoProvedor(true, null, true, $id, $resultado->nossoNumero, $resultado->linhaDigitavel, $resultado->codigoBarras, $pix, null, 'NORMAL');
        return $resultado;
    }

    private function chave(ContextoIntegracao $contexto, string $chaveIdempotencia): string
    {
        return $contexto->tenantRef . '|' . $contexto->integracaoId . '|' . $contexto->ambiente->value . '|' . $chaveIdempotencia;
    }

    private function bloquearProducao(AmbienteBancario $ambiente): void
    {
        if ($ambiente === AmbienteBancario::Producao) {
            throw new BancarioException('simulado_proibido_em_producao', 'Provedor simulado não opera em produção.');
        }
    }
}
