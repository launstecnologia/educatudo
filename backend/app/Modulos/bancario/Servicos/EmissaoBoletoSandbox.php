<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\DTO\ResultadoOperacao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\NucleoBancarioInterface;

/**
 * Emite boleto ou BolePix só no sandbox. Não quita recebível, pedido ou estoque.
 */
final class EmissaoBoletoSandbox
{
    public function emitir(
        NucleoBancarioInterface $nucleo,
        ProvedorCobrancaBancoDoBrasil $provedor,
        ContextoIntegracao $contexto,
        PedidoEmissao $pedido
    ): ResultadoOperacao {
        if ($contexto->ambiente !== AmbienteBancario::Sandbox || $contexto->provedorCodigo !== 'banco_do_brasil') {
            throw new BancarioException('oauth_apenas_sandbox', 'Boleto e BolePix nesta fase só registram no sandbox. Nenhuma cobrança de produção foi emitida.');
        }
        if (!in_array($pedido->metodo, ['boleto', 'bolepix'], true)) {
            throw new BancarioException('operacao_nao_suportada', 'Esta fase registra boleto ou BolePix.');
        }
        if (!$provedor->temPagador()) {
            throw new BancarioException('pagador_invalido', 'O registro precisa do pagador.');
        }
        $registro = new RegistroProvedores();
        $registro->registrar($provedor);
        return (new EmissorTitulo($nucleo, $registro))->emitir($contexto, $pedido);
    }

    public function consultar(
        NucleoBancarioInterface $nucleo,
        ProvedorCobrancaBancoDoBrasil $provedor,
        ContextoIntegracao $contexto,
        PedidoEmissao $pedido
    ): ResultadoOperacao {
        if ($contexto->ambiente !== AmbienteBancario::Sandbox || $contexto->provedorCodigo !== 'banco_do_brasil') {
            throw new BancarioException('oauth_apenas_sandbox', 'A consulta desta fase só roda no sandbox. Nenhuma cobrança de produção foi consultada.');
        }
        $registro = new RegistroProvedores();
        $registro->registrar($provedor);
        return (new EmissorTitulo($nucleo, $registro))->consultar($contexto, $pedido);
    }
}
