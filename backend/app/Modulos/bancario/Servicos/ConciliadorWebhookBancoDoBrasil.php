<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Contracts\ContadorTaxaWebhook;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\DetalheBoletoConsultado;
use App\Modulos\Bancario\DTO\RespostaWebhook;
use App\Modulos\Bancario\DTO\ResultadoOperacao;
use App\Modulos\Bancario\DTO\SinalBaixa;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\NucleoBancarioInterface;

/**
 * Persiste o sinal, consulta o sandbox e só então muda o título.
 * Não quita parcela, pedido, estoque ou ledger.
 */
final class ConciliadorWebhookBancoDoBrasil
{
    public function __construct(
        private readonly NucleoBancarioInterface $nucleo,
        private readonly FilaBancaria $fila,
        private readonly ContadorTaxaWebhook $taxa,
        private readonly BaixaRecebivelService $baixa,
        private readonly MaquinaEstadoTitulo $maquina = new MaquinaEstadoTitulo(),
        private ?AtualizadorTituloBancario $atualizador = null
    ) {
        $this->atualizador ??= new AtualizadorTituloBancario($nucleo, new LiquidacaoBloqueada(), $maquina);
    }

    public function receber(ContextoIntegracao $contexto, string $corpo, bool $mtls): RespostaWebhook
    {
        if (strlen($corpo) > 65536) {
            return new RespostaWebhook(413, false, 'corpo_grande');
        }
        if (!$this->taxa->permitir($contexto->integracaoId)) {
            return new RespostaWebhook(429, false, 'taxa');
        }
        try {
            $sinal = (new InterpretadorWebhookBaixa())->ler($corpo);
        } catch (BancarioException) {
            return new RespostaWebhook(400, false, 'evento_invalido');
        }
        $novo = $this->nucleo->registrarEventoWebhook([
            'integracao_id' => $contexto->integracaoId,
            'ambiente' => $contexto->ambiente->value,
            'chave_dedup' => $sinal->chaveDedup,
            'payload_hash' => $sinal->payloadHash,
            'autenticado' => $mtls ? 1 : 0,
            'status' => 'sinal',
            'tentativas' => 1,
        ]);
        if (!$novo) {
            return new RespostaWebhook(200, true, 'duplicado');
        }
        if ($contexto->ambiente !== AmbienteBancario::Sandbox || $contexto->provedorCodigo !== 'banco_do_brasil') {
            return new RespostaWebhook(200, true, 'fora_do_sandbox');
        }
        if ($sinal->nossoNumero === null || $sinal->codigoEstado === null) {
            return new RespostaWebhook(200, true, 'incompleto');
        }
        $this->fila->enfileirar($contexto->integracaoId, $contexto->ambiente->value, 'webhook_baixa', [
            'chave_dedup' => $sinal->chaveDedup,
            'nosso_numero' => $sinal->nossoNumero,
            'codigo_estado' => $sinal->codigoEstado,
            'valor_pago' => $sinal->valorPago,
            'data_liquidacao' => $sinal->dataLiquidacao,
            'numero_operacao' => $sinal->numeroOperacao,
        ], (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s'));
        return new RespostaWebhook(200, true, 'enfileirado');
    }

    /** @param array<string,mixed> $payload */
    public function processar(ContextoIntegracao $contexto, array $payload, ProvedorCobrancaBancoDoBrasil $provedor): ResultadoOperacao
    {
        if ($contexto->ambiente !== AmbienteBancario::Sandbox || $contexto->provedorCodigo !== 'banco_do_brasil') {
            return new ResultadoOperacao('bloqueado', null, null, false, false, 'ambiente_nao_quita');
        }
        $nosso = (string) ($payload['nosso_numero'] ?? '');
        if (!preg_match('/^\d{20}$/', $nosso)) {
            return new ResultadoOperacao('nao_identificado', null, null, false, false, 'nao_identificado');
        }
        $titulos = $this->nucleo->titulosPorNossoNumero($contexto->integracaoId, $contexto->ambiente->value, $nosso);
        if (count($titulos) !== 1) {
            if (count($titulos) > 1) {
                $this->nucleo->registrarConciliacao([
                    'titulo_id' => $titulos[0]['id'],
                    'origem_tipo' => $titulos[0]['origem_tipo'],
                    'origem_id' => $titulos[0]['origem_id'],
                    'tipo_divergencia' => 'titulo_ambiguo',
                    'evidencia' => 'nosso_numero duplicado na integração',
                ]);
            }
            return new ResultadoOperacao('nao_identificado', null, null, false, false, count($titulos) > 1 ? 'titulo_ambiguo' : 'nao_identificado');
        }
        $titulo = $titulos[0];
        $detalhe = $provedor->detalhar($contexto, $nosso);
        $sinal = new SinalBaixa(
            (string) ($payload['chave_dedup'] ?? ''),
            '',
            $nosso,
            isset($payload['codigo_estado']) ? (int) $payload['codigo_estado'] : null,
            isset($payload['valor_pago']) && is_string($payload['valor_pago']) ? $payload['valor_pago'] : null,
            isset($payload['data_liquidacao']) && is_string($payload['data_liquidacao']) ? $payload['data_liquidacao'] : null,
            isset($payload['numero_operacao']) && is_string($payload['numero_operacao']) ? $payload['numero_operacao'] : null
        );
        $resultado = $this->aplicar($contexto, $titulo, $sinal, $detalhe);
        $avaliacao = $this->baixa->avaliar(
            $contexto->ambiente,
            (string) $titulo['valor_original'],
            $detalhe->valorPagoSacado ?? (string) $titulo['valor_original'],
            in_array($titulo['status'], ['pago', 'liquidado'], true)
        );
        return new ResultadoOperacao(
            $resultado->situacao,
            $resultado->tituloId,
            $resultado->statusTitulo,
            false,
            $avaliacao->quitouRecebivel,
            $resultado->codigoErro
        );
    }

    /** @param array<string,mixed> $titulo */
    private function aplicar(ContextoIntegracao $contexto, array $titulo, SinalBaixa $sinal, DetalheBoletoConsultado $detalhe): ResultadoOperacao
    {
        if (!$detalhe->encontrado || $detalhe->tipoErro !== null) {
            return $this->divergencia($titulo, 'sinal_nao_confirmado', 'consulta=' . ($detalhe->tipoErro ?? 'sem_pagamento'));
        }
        if ($sinal->valorPago !== null && $detalhe->valorPagoSacado !== null && !DinheiroBancario::iguais($sinal->valorPago, $detalhe->valorPagoSacado)) {
            return $this->divergencia($titulo, 'valor', 'webhook_e_consulta_divergem');
        }
        $pago = $detalhe->valorPagoSacado !== null && DinheiroBancario::centavos($detalhe->valorPagoSacado) > 0;
        $estado = $detalhe->codigoEstadoTituloCobranca;
        $sinalPagamento = in_array($sinal->codigoEstado, [1, 2], true) && $pago;
        $confirmado = ($sinalPagamento && (in_array($estado, AtualizadorTituloBancario::PARCIAIS, true) || in_array($estado, AtualizadorTituloBancario::LIQUIDADOS, true)))
            || ($sinal->codigoEstado === 10 && $estado === AtualizadorTituloBancario::BAIXADO && !$pago);
        if ($confirmado) {
            if ($sinalPagamento && in_array($estado, AtualizadorTituloBancario::LIQUIDADOS, true) && in_array($titulo['status'], ['pago', 'liquidado'], true)) {
                return $this->divergencia($titulo, 'pagamento_duplicado', 'titulo_ja_' . $titulo['status']);
            }
            // A mudança do título sai da mesma regra do botão Atualizar e da consulta periódica.
            $resultado = $this->atualizador->aplicar($contexto, $titulo, $detalhe);
            if ($resultado->statusTitulo === (string) $titulo['status']) {
                return new ResultadoOperacao('ignorado', (int) $titulo['id'], $resultado->statusTitulo, false, false, 'regressao_estado');
            }
            if ($resultado->situacao === 'pago') {
                $this->registrarTransacao($contexto, $titulo, $sinal, (string) $detalhe->valorPagoSacado);
            }
            return $resultado;
        }
        return $this->divergencia($titulo, 'sinal_nao_confirmado', 'estado_consulta=' . (string) $estado);
    }

    /** @param array<string,mixed> $titulo */
    private function divergencia(array $titulo, string $tipo, string $evidencia): ResultadoOperacao
    {
        $this->nucleo->registrarConciliacao([
            'titulo_id' => $titulo['id'],
            'origem_tipo' => $titulo['origem_tipo'],
            'origem_id' => $titulo['origem_id'],
            'tipo_divergencia' => $tipo,
            'evidencia' => substr($evidencia, 0, 500),
        ]);
        $situacao = $tipo === 'pagamento_duplicado' ? 'duplicado' : ($tipo === 'valor' ? 'divergencia' : 'nao_confirmado');
        return new ResultadoOperacao($situacao, (int) $titulo['id'], (string) $titulo['status'], false, false, $tipo);
    }

    /** @param array<string,mixed> $titulo */
    private function registrarTransacao(ContextoIntegracao $contexto, array $titulo, SinalBaixa $sinal, string $valor): void
    {
        if ($sinal->dataLiquidacao === null) {
            return;
        }
        $idExterno = $sinal->numeroOperacao ?? $sinal->nossoNumero;
        if ($idExterno === null || $idExterno === '') {
            return;
        }
        try {
            $this->nucleo->registrarTransacao([
                'integracao_id' => $contexto->integracaoId,
                'ambiente' => $contexto->ambiente->value,
                'id_transacao_externa' => $idExterno,
                'titulo_id' => $titulo['id'],
                'valor_bruto' => $valor,
                'tarifa' => '0.00',
                'valor_liquido' => $valor,
                'data_pagamento' => $sinal->dataLiquidacao,
                'status' => 'registrada',
            ]);
        } catch (BancarioException $e) {
            if ($e->codigo !== 'transacao_duplicada') {
                throw $e;
            }
        }
    }
}
