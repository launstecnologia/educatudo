<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Financeiro\Services\BoletoAtivoParcela;
use App\Modulos\Bancario\Contracts\ProvedorBolePixInterface;
use App\Modulos\Bancario\Contracts\ProvedorBoletoInterface;
use App\Modulos\Bancario\Contracts\ProvedorPixInterface;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\DTO\ResultadoOperacao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Repositorios\NucleoBancarioInterface;

/**
 * Reserva a operação e o título antes de chamar o provedor.
 * Timeout depois do registro vira desconhecido e não reemite.
 */
final class EmissorTitulo
{
    public function __construct(
        private readonly NucleoBancarioInterface $nucleo,
        private readonly RegistroProvedores $registro
    ) {
    }

    public function emitir(ContextoIntegracao $contexto, PedidoEmissao $pedido): ResultadoOperacao
    {
        // Em produção a parcela não pode ter boleto ativo em outro canal (CNAB) ao mesmo tempo.
        if ($contexto->ambiente->quitaRecebivelReal()) {
            $outro = $this->nucleo->boletoAtivoForaDaApi($pedido->origemTipo, $pedido->origemId);
            if ($outro !== null) {
                throw new BancarioException('boleto_em_outro_canal', BoletoAtivoParcela::motivo($outro));
            }
        }

        DinheiroBancario::normalizar($pedido->valorOriginal);
        DinheiroBancario::normalizar($pedido->valorDesconto);
        $provedor = $this->registro->obter($contexto->provedorCodigo, $contexto->ambiente);
        $operacao = 'emitir_' . $pedido->metodo;
        $ativo = $this->nucleo->tituloAtivo($pedido->origemTipo, $pedido->origemId, $contexto->ambiente->value);
        if ($ativo !== null) {
            if ((int) $ativo['integracao_id'] !== $contexto->integracaoId) {
                throw new BancarioException('titulo_de_outra_integracao', 'O título ativo permanece na integração original.');
            }
            if ($ativo['status'] === 'desconhecido') {
                throw new BancarioException('consulta_obrigatoria', 'Timeout após registro exige consulta antes de nova emissão.');
            }
            return new ResultadoOperacao('reutilizado', (int) $ativo['id'], (string) $ativo['status'], true, false);
        }

        $chave = implode('|', [
            $contexto->integracaoId,
            $contexto->ambiente->value,
            $pedido->origemTipo,
            $pedido->origemId,
            $pedido->versao,
            $operacao,
        ]);
        $row = $this->nucleo->reservarOperacao([
            'integracao_id' => $contexto->integracaoId,
            'ambiente' => $contexto->ambiente->value,
            'origem_tipo' => $pedido->origemTipo,
            'origem_id' => $pedido->origemId,
            'versao' => $pedido->versao,
            'operacao' => $operacao,
            'chave_idempotencia' => $chave,
            'status' => 'reservada',
            'titulo_id' => null,
        ]);
        if ($row['status'] === 'desconhecido') {
            throw new BancarioException('consulta_obrigatoria', 'Timeout após registro exige consulta antes de nova emissão.');
        }
        if ($row['status'] === 'falha_configuracao') {
            throw new BancarioException('falha_configuracao', 'Falha de credencial não é reprocessada automaticamente.');
        }
        if ($row['status'] === 'concluida' && !empty($row['titulo_id'])) {
            $titulo = $this->nucleo->titulo((int) $row['titulo_id']);
            return new ResultadoOperacao('reutilizado', (int) $row['titulo_id'], $titulo['status'] ?? null, true, false);
        }
        if (!in_array($row['status'], ['reservada', 'falha'], true)) {
            throw new BancarioException('operacao_em_andamento', 'Operação já reservada.');
        }

        $tituloId = $this->nucleo->inserirTitulo([
            'integracao_id' => $contexto->integracaoId,
            'ambiente' => $contexto->ambiente->value,
            'origem_tipo' => $pedido->origemTipo,
            'origem_id' => $pedido->origemId,
            'versao' => $pedido->versao,
            'metodo' => $pedido->metodo,
            'id_externo' => null,
            'nosso_numero' => null,
            'seu_numero' => str_pad((string) $row['id'], 10, '0', STR_PAD_LEFT),
            'valor_original' => $pedido->valorOriginal,
            'valor_desconto' => $pedido->valorDesconto,
            'valor_multa' => $pedido->valorMulta,
            'valor_juros' => $pedido->valorJuros,
            'data_vencimento' => $pedido->dataVencimento,
            'status' => 'processando',
            'snapshot_regras' => json_encode([
                'valor_original' => $pedido->valorOriginal,
                'valor_desconto' => $pedido->valorDesconto,
                'valor_multa' => $pedido->valorMulta,
                'valor_juros' => $pedido->valorJuros,
                'beneficiario' => $pedido->beneficiario,
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $this->nucleo->atualizarOperacao((int) $row['id'], ['titulo_id' => $tituloId, 'status' => 'enviada']);

        $resultado = $this->despachar($provedor, $contexto, $pedido, $chave);
        return $this->aplicarResultado((int) $row['id'], $tituloId, $resultado);
    }

    public function consultar(ContextoIntegracao $contexto, PedidoEmissao $pedido): ResultadoOperacao
    {
        $provedor = $this->registro->obter($contexto->provedorCodigo, $contexto->ambiente);
        if (!$provedor instanceof ProvedorBoletoInterface) {
            throw new BancarioException('comunicacao_indisponivel', 'Consulta bancária real não está disponível nesta fase.');
        }
        $operacao = 'emitir_' . $pedido->metodo;
        $row = $this->nucleo->operacao(
            $contexto->integracaoId,
            $contexto->ambiente->value,
            $pedido->origemTipo,
            $pedido->origemId,
            $pedido->versao,
            $operacao
        );
        if ($row === null || empty($row['titulo_id'])) {
            throw new BancarioException('operacao_ausente', 'Não há operação para consultar.');
        }
        $chave = (string) $row['chave_idempotencia'];
        $antes = $this->nucleo->titulo((int) $row['titulo_id']);
        $identificador = $chave;
        // Bancos por API consultam pelo nosso número reservado no registro.
        $porApi = $provedor instanceof \App\Modulos\Bancario\Contracts\ProvedorCobrancaApi;
        if ($porApi) {
            $identificador = (string) ($antes['nosso_numero'] ?? '');
            if (!$provedor->nossoNumeroValido($identificador)) {
                throw new BancarioException('consulta_sem_identificador', 'A consulta precisa do nosso número já reservado.');
            }
        }
        $resultado = $provedor->consultarBoleto($contexto, $identificador);
        if (!$resultado->registrado) {
            if ($porApi && $resultado->tipoErro === 'nao_encontrado') {
                $this->nucleo->atualizarTitulo((int) $row['titulo_id'], ['status' => 'falhou']);
                $this->nucleo->atualizarOperacao((int) $row['id'], ['status' => 'falha']);
                return new ResultadoOperacao('nao_encontrado', (int) $row['titulo_id'], 'falhou', false, false, 'nao_encontrado');
            }
            return new ResultadoOperacao('nao_encontrado', (int) $row['titulo_id'], $antes['status'] ?? null, false, false, 'nao_encontrado');
        }
        // A consulta confirma o registro; não desfaz pagamento ou baixa que o título já tenha.
        $statusAntes = (string) ($antes['status'] ?? '');
        $status = in_array($statusAntes, ['pendente', 'processando', 'desconhecido', 'falhou', ''], true) ? 'emitido' : $statusAntes;
        $this->nucleo->atualizarTitulo((int) $row['titulo_id'], [
            'status' => $status,
            'id_externo' => $resultado->idExterno,
            'nosso_numero' => $resultado->nossoNumero,
            'linha_digitavel' => $resultado->linhaDigitavel,
            'codigo_barras' => $resultado->codigoBarras,
            'pix_copia_cola' => $resultado->pixCopiaCola,
            'status_provedor' => $resultado->statusProvedor,
        ]);
        $this->nucleo->atualizarOperacao((int) $row['id'], ['status' => 'concluida']);
        return new ResultadoOperacao('consultado', (int) $row['titulo_id'], $status, false, false);
    }

    private function despachar(object $provedor, ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chave): ResultadoProvedor
    {
        if ($pedido->metodo === 'boleto' && $provedor instanceof ProvedorBoletoInterface) {
            $provedorCap = $this->registro->obter($contexto->provedorCodigo, $contexto->ambiente);
            $provedorCap->capacidades($contexto->ambiente)->exigir('boleto');
            return $provedor->registrarBoleto($contexto, $pedido, $chave);
        }
        if ($pedido->metodo === 'bolepix' && $provedor instanceof ProvedorBolePixInterface) {
            $this->registro->obter($contexto->provedorCodigo, $contexto->ambiente)->capacidades($contexto->ambiente)->exigir('bolepix');
            return $provedor->registrarBolePix($contexto, $pedido, $chave);
        }
        if ($pedido->metodo === 'pix_imediato' && $provedor instanceof ProvedorPixInterface) {
            $this->registro->obter($contexto->provedorCodigo, $contexto->ambiente)->capacidades($contexto->ambiente)->exigir('pix_imediato');
            return $provedor->criarPixImediato($contexto, $pedido, $chave);
        }
        if ($pedido->metodo === 'pix_vencimento' && $provedor instanceof ProvedorPixInterface) {
            $this->registro->obter($contexto->provedorCodigo, $contexto->ambiente)->capacidades($contexto->ambiente)->exigir('pix_vencimento');
            return $provedor->criarPixComVencimento($contexto, $pedido, $chave);
        }
        throw new BancarioException('comunicacao_indisponivel', 'O adaptador não comunica esta modalidade nesta fase.');
    }

    private function aplicarResultado(int $operacaoId, int $tituloId, ResultadoProvedor $resultado): ResultadoOperacao
    {
        if ($resultado->tipoErro === 'timeout_antes') {
            $this->nucleo->atualizarTitulo($tituloId, ['status' => 'falhou']);
            $this->nucleo->atualizarOperacao($operacaoId, ['status' => 'falha']);
            return new ResultadoOperacao('falha', $tituloId, 'falhou', false, false, 'timeout_antes');
        }
        if ($resultado->tipoErro === 'timeout_depois' || $resultado->tipoErro === 'registro_incerto') {
            $this->nucleo->atualizarTitulo($tituloId, [
                'status' => 'desconhecido',
                'id_externo' => $resultado->idExterno,
                'nosso_numero' => $resultado->nossoNumero,
            ]);
            $this->nucleo->atualizarOperacao($operacaoId, ['status' => 'desconhecido']);
            return new ResultadoOperacao('desconhecido', $tituloId, 'desconhecido', false, false, $resultado->tipoErro);
        }
        if ($resultado->tipoErro === 'credencial') {
            $this->nucleo->atualizarTitulo($tituloId, ['status' => 'falhou']);
            $this->nucleo->atualizarOperacao($operacaoId, ['status' => 'falha_configuracao']);
            return new ResultadoOperacao('falha', $tituloId, 'falhou', false, false, 'credencial');
        }
        if ($resultado->tipoErro === 'rate_limit') {
            $this->nucleo->atualizarTitulo($tituloId, ['status' => 'falhou']);
            $this->nucleo->atualizarOperacao($operacaoId, ['status' => 'falha']);
            return new ResultadoOperacao('falha', $tituloId, 'falhou', false, false, 'rate_limit');
        }
        if (!$resultado->ok || !$resultado->registrado) {
            $this->nucleo->atualizarTitulo($tituloId, ['status' => 'falhou']);
            $this->nucleo->atualizarOperacao($operacaoId, ['status' => 'falha']);
            return new ResultadoOperacao('falha', $tituloId, 'falhou', false, false, $resultado->tipoErro);
        }
        $this->nucleo->atualizarTitulo($tituloId, [
            'status' => 'emitido',
            'id_externo' => $resultado->idExterno,
            'nosso_numero' => $resultado->nossoNumero,
            'linha_digitavel' => $resultado->linhaDigitavel,
            'codigo_barras' => $resultado->codigoBarras,
            'pix_copia_cola' => $resultado->pixCopiaCola,
            'status_provedor' => $resultado->statusProvedor,
        ]);
        $this->nucleo->atualizarOperacao($operacaoId, ['status' => 'concluida']);
        return new ResultadoOperacao('emitido', $tituloId, 'emitido', false, false);
    }
}
