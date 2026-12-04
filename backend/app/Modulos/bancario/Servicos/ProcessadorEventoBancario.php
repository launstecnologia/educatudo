<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\EventoNormalizado;
use App\Modulos\Bancario\DTO\ResultadoOperacao;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Repositorios\NucleoBancarioInterface;

/**
 * Deduplica, preserva fora de ordem e manda divergência para conciliação.
 * Não quita recebível, pedido, estoque ou ledger.
 */
final class ProcessadorEventoBancario
{
    public function __construct(
        private readonly NucleoBancarioInterface $nucleo,
        private readonly MaquinaEstadoTitulo $maquina,
        private readonly BaixaRecebivelService $baixa
    ) {
    }

    public function aplicar(ContextoIntegracao $contexto, EventoNormalizado $evento, bool $autenticado, array $titulo): ResultadoOperacao
    {
        if ($evento->chaveDedup === '') {
            throw new BancarioException('evento_invalido', 'Evento sem chave de deduplicação.');
        }
        $novo = $this->nucleo->registrarEventoWebhook([
            'integracao_id' => $contexto->integracaoId,
            'ambiente' => $contexto->ambiente->value,
            'chave_dedup' => $evento->chaveDedup,
            'payload_hash' => hash('sha256', $evento->chaveDedup . '|' . (string) $evento->valor),
            'autenticado' => $autenticado ? 1 : 0,
            'status' => $autenticado ? 'recebido' : 'nao_autenticado',
            'tentativas' => 1,
        ]);
        if (!$novo) {
            return new ResultadoOperacao('duplicado', (int) $titulo['id'], (string) $titulo['status'], false, false, 'duplicado');
        }
        if (!$autenticado) {
            return new ResultadoOperacao('nao_autenticado', (int) $titulo['id'], (string) $titulo['status'], false, false, 'nao_autenticado');
        }
        if ((int) $titulo['integracao_id'] !== $contexto->integracaoId) {
            throw new BancarioException('titulo_de_outra_integracao', 'Evento não pode trocar a integração do título.');
        }

        $valorEvento = $evento->valor ?? (string) $titulo['valor_original'];
        if (!DinheiroBancario::iguais($valorEvento, (string) $titulo['valor_original'])) {
            $this->nucleo->registrarConciliacao([
                'titulo_id' => $titulo['id'],
                'origem_tipo' => $titulo['origem_tipo'],
                'origem_id' => $titulo['origem_id'],
                'tipo_divergencia' => 'valor',
                'evidencia' => 'valor_evento=' . $valorEvento . ';valor_titulo=' . $titulo['valor_original'],
            ]);
            return new ResultadoOperacao('divergencia', (int) $titulo['id'], (string) $titulo['status'], false, false, 'valor');
        }

        if ($evento->tipo === 'pagamento' && in_array($titulo['status'], ['pago', 'liquidado'], true)) {
            $this->nucleo->registrarConciliacao([
                'titulo_id' => $titulo['id'],
                'origem_tipo' => $titulo['origem_tipo'],
                'origem_id' => $titulo['origem_id'],
                'tipo_divergencia' => 'pagamento_duplicado',
                'evidencia' => 'titulo_ja_' . $titulo['status'],
            ]);
            return new ResultadoOperacao('duplicado', (int) $titulo['id'], (string) $titulo['status'], false, false, 'pagamento_duplicado');
        }

        $sugerido = $evento->statusSugerido ?? (string) $titulo['status'];
        try {
            $proximo = $this->maquina->transicionar((string) $titulo['status'], $sugerido);
        } catch (BancarioException $e) {
            if ($e->codigo !== 'regressao_estado') {
                throw $e;
            }
            $this->nucleo->registrarEventoTitulo([
                'titulo_id' => $titulo['id'],
                'evento' => 'ignorado_regressao',
                'status_anterior' => $titulo['status'],
                'status_novo' => $titulo['status'],
            ]);
            return new ResultadoOperacao('ignorado', (int) $titulo['id'], (string) $titulo['status'], false, false, 'regressao_estado');
        }

        $this->nucleo->atualizarTitulo((int) $titulo['id'], ['status' => $proximo]);
        $this->nucleo->registrarEventoTitulo([
            'titulo_id' => $titulo['id'],
            'evento' => $evento->tipo,
            'status_anterior' => $titulo['status'],
            'status_novo' => $proximo,
        ]);
        if ($evento->idTransacaoExterna !== null) {
            try {
                $this->nucleo->registrarTransacao([
                    'integracao_id' => $contexto->integracaoId,
                    'ambiente' => $contexto->ambiente->value,
                    'id_transacao_externa' => $evento->idTransacaoExterna,
                    'titulo_id' => $titulo['id'],
                    'valor_bruto' => $valorEvento,
                    'tarifa' => '0.00',
                    'valor_liquido' => $valorEvento,
                    'data_pagamento' => null,
                    'status' => 'registrada',
                ]);
            } catch (BancarioException $e) {
                if ($e->codigo !== 'transacao_duplicada') {
                    throw $e;
                }
            }
        }

        $avaliacao = $this->baixa->avaliar($contexto->ambiente, (string) $titulo['valor_original'], $valorEvento, false);
        return new ResultadoOperacao($proximo, (int) $titulo['id'], $proximo, false, $avaliacao->quitouRecebivel, $avaliacao->codigoErro);
    }
}
