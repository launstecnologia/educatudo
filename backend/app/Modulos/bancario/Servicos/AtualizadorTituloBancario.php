<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Contracts\LiquidacaoFinanceiraInterface;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\DetalheBoletoConsultado;
use App\Modulos\Bancario\DTO\ResultadoOperacao;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\NucleoBancarioInterface;

/**
 * Atualiza um título pela situação que o banco devolve na consulta (GET /boletos/{id}).
 * É o único lugar que transforma a situação do banco em situação do título e, em produção,
 * quita a parcela. O botão Atualizar, a consulta periódica e o webhook usam este serviço.
 * O corpo de um webhook nunca quita nada sozinho: vale o que a consulta devolver.
 */
final class AtualizadorTituloBancario
{
    /** Estados de codigoEstadoTituloCobranca que indicam pagamento integral. */
    public const LIQUIDADOS = [6, 10, 11, 12, 16];
    public const PARCIAIS = [18, 19];
    public const BAIXADO = 7;

    private const NOMES = [
        1 => 'normal', 2 => 'movimento cartório', 3 => 'em cartório', 4 => 'ocorrência de cartório',
        5 => 'protestado eletrônico', 6 => 'liquidado', 7 => 'baixado', 8 => 'pendência de cartório',
        9 => 'protestado manual', 10 => 'baixado/pago em cartório', 11 => 'liquidado/protestado',
        12 => 'liquidado/pago em cartório', 13 => 'protestado aguardando baixa', 14 => 'em liquidação',
        15 => 'agendado', 16 => 'creditado', 17 => 'pago em cheque, aguardando liquidação',
        18 => 'pago parcialmente', 19 => 'pago parcialmente creditado', 21 => 'agendado compe',
        80 => 'em processamento',
    ];

    public function __construct(
        private readonly NucleoBancarioInterface $nucleo,
        private readonly LiquidacaoFinanceiraInterface $liquidacao,
        private readonly MaquinaEstadoTitulo $maquina = new MaquinaEstadoTitulo()
    ) {
    }

    public static function nomeEstado(?int $estado): string
    {
        if ($estado === null) {
            return 'sem situação';
        }
        return $estado . ' - ' . (self::NOMES[$estado] ?? 'código não documentado');
    }

    /** @param array<string,mixed> $titulo */
    public function atualizar(ContextoIntegracao $contexto, array $titulo, ProvedorCobrancaBancoDoBrasil $provedor): ResultadoOperacao
    {
        $nosso = (string) ($titulo['nosso_numero'] ?? '');
        if (!preg_match('/^\d{20}$/', $nosso)) {
            return new ResultadoOperacao('sem_resposta', (int) $titulo['id'], (string) $titulo['status'], false, false, 'consulta_sem_identificador');
        }
        return $this->aplicar($contexto, $titulo, $provedor->detalhar($contexto, $nosso));
    }

    /** @param array<string,mixed> $titulo */
    public function aplicar(ContextoIntegracao $contexto, array $titulo, DetalheBoletoConsultado $detalhe): ResultadoOperacao
    {
        $id = (int) $titulo['id'];
        $status = (string) $titulo['status'];
        if (!$detalhe->encontrado || $detalhe->tipoErro !== null) {
            return new ResultadoOperacao('sem_resposta', $id, $status, false, false, $detalhe->tipoErro ?? 'nao_encontrado');
        }
        $estado = $detalhe->codigoEstadoTituloCobranca;
        $valorPago = $detalhe->valorPagoSacado !== null ? DinheiroBancario::normalizar($detalhe->valorPagoSacado) : null;
        $pago = $valorPago !== null && DinheiroBancario::centavos($valorPago) > 0;
        $this->nucleo->atualizarTitulo($id, ['status' => $status, 'status_provedor' => self::nomeEstado($estado)]);

        // Boleto já baixado (ou expirado) no sistema: a consulta não o reabre. Se o banco ainda o mostra em aberto,
        // a baixa não chegou lá; se mostra pago, o dinheiro entrou num boleto baixado e fica pendência para conferir
        // (a parcela pode já ter outro boleto, então nada é quitado sozinho).
        if (in_array($status, ['cancelado', 'expirado'], true) && $estado !== self::BAIXADO) {
            if ($pago) {
                $this->conciliacao($titulo, 'pago_apos_baixa', 'estado_consulta=' . $estado . ' valor_pago=' . $valorPago);
                return new ResultadoOperacao('pago_apos_baixa', $id, $status, false, false, 'pago_apos_baixa');
            }
            return new ResultadoOperacao('baixa_pendente', $id, $status, false, false);
        }

        if (in_array($estado, self::LIQUIDADOS, true) && $pago) {
            if (in_array($status, ['pago', 'liquidado'], true)) {
                return new ResultadoOperacao('ja_pago', $id, $status, false, false);
            }
            $proximo = $this->transicionar($titulo, 'pago', 'pagamento');
            if ($proximo !== 'pago') {
                return new ResultadoOperacao('ignorado', $id, $proximo, false, false, 'regressao_estado');
            }
            $this->nucleo->atualizarTitulo($id, ['status' => 'pago', 'valor_pago' => $valorPago, 'pago_em' => $detalhe->dataPagamento]);
            return new ResultadoOperacao('pago', $id, 'pago', false, $this->quitar($contexto, $titulo, (string) $valorPago, $detalhe->dataPagamento));
        }
        if (in_array($estado, self::PARCIAIS, true) && $pago) {
            $proximo = $this->transicionar($titulo, 'parcialmente_pago', 'pagamento_parcial');
            if ($proximo === 'parcialmente_pago' && $status !== 'parcialmente_pago') {
                $this->conciliacao($titulo, 'pagamento_parcial', 'estado_consulta=' . $estado . ' valor_pago=' . $valorPago);
            }
            return new ResultadoOperacao('parcial', $id, $proximo, false, false, 'pagamento_parcial');
        }
        if ($estado === self::BAIXADO && !$pago) {
            $proximo = $this->transicionar($titulo, 'cancelado', 'cancelamento');
            return new ResultadoOperacao('cancelado', $id, $proximo, false, false);
        }
        // Registrado e em aberto: confirma o registro que tinha ficado sem resposta.
        $proximo = $status;
        if ($proximo === 'pendente') {
            $proximo = $this->transicionar($titulo, 'processando', 'consulta');
        }
        if (in_array($proximo, ['processando', 'desconhecido'], true)) {
            $proximo = $this->transicionar(['status' => $proximo] + $titulo, 'emitido', 'consulta');
        }
        // O banco gravou o que mandamos? Diferença vira pendência (uma só por diferença) e aviso para a escola.
        $diferencas = self::divergencias($titulo, $detalhe->registrado);
        $conferidos = array_keys($detalhe->registrado);
        if ($diferencas !== []) {
            $this->conciliacao($titulo, 'valores_divergentes', implode('; ', $diferencas));
            return new ResultadoOperacao('em_aberto', $id, $proximo, false, false, 'valores_divergentes: ' . implode('; ', $diferencas), $conferidos);
        }
        return new ResultadoOperacao('em_aberto', $id, $proximo, false, false, null, $conferidos);
    }

    /**
     * Diferenças entre o título (o que mandamos) e o que o banco gravou. Só compara o que o banco devolveu.
     *
     * @param array<string,mixed> $titulo
     * @param array<string,string> $registrado
     * @return list<string>
     */
    public static function divergencias(array $titulo, array $registrado): array
    {
        $nomes = ['valor_original' => 'valor', 'valor_desconto' => 'desconto', 'valor_multa' => 'multa', 'valor_juros' => 'juros ao dia'];
        $saida = [];
        foreach ($nomes as $campo => $nome) {
            if (!array_key_exists($campo, $registrado)) {
                continue;
            }
            // Coluna DECIMAL(…,2) ou vazia (sem desconto): sempre duas casas antes de comparar.
            $nosso = DinheiroBancario::normalizar(number_format((float) ($titulo[$campo] ?? 0), 2, '.', ''));
            $banco = DinheiroBancario::normalizar($registrado[$campo]);
            if (DinheiroBancario::centavos($nosso) !== DinheiroBancario::centavos($banco)) {
                $saida[] = $nome . ' enviado R$ ' . $nosso . ', no banco R$ ' . $banco;
            }
        }
        if (isset($registrado['data_vencimento'])) {
            $nosso = substr((string) ($titulo['data_vencimento'] ?? ''), 0, 10);
            if ($nosso !== $registrado['data_vencimento']) {
                $saida[] = 'vencimento enviado ' . $nosso . ', no banco ' . $registrado['data_vencimento'];
            }
        }
        return $saida;
    }

    /** @param array<string,mixed> $titulo */
    private function quitar(ContextoIntegracao $contexto, array $titulo, string $valor, ?string $data): bool
    {
        // Sandbox e homologação nunca quitam mensalidade de verdade.
        if (!$contexto->ambiente->quitaRecebivelReal()) {
            return false;
        }
        if ((string) $titulo['origem_tipo'] !== 'parcela') {
            $this->conciliacao($titulo, 'origem_sem_baixa', 'origem ' . $titulo['origem_tipo'] . ' ainda sem baixa automática');
            return false;
        }
        $resultado = $this->liquidacao->quitar(
            'parcela',
            (int) $titulo['origem_id'],
            $valor,
            'boleto',
            $data ?? date('Y-m-d'),
            'BB:' . $titulo['nosso_numero']
        );
        if ($resultado !== 'baixada') {
            $this->conciliacao($titulo, $resultado === 'ja_paga' ? 'pagamento_duplicado' : 'parcela_nao_encontrada', 'baixa=' . $resultado);
            return false;
        }
        return true;
    }

    /** @param array<string,mixed> $titulo */
    private function transicionar(array $titulo, string $novo, string $evento): string
    {
        $atual = (string) $titulo['status'];
        try {
            $proximo = $this->maquina->transicionar($atual, $novo);
        } catch (BancarioException $e) {
            if ($e->codigo !== 'regressao_estado') {
                throw $e;
            }
            $this->nucleo->registrarEventoTitulo([
                'titulo_id' => $titulo['id'],
                'evento' => 'ignorado_regressao',
                'status_anterior' => $atual,
                'status_novo' => $atual,
            ]);
            return $atual;
        }
        if ($proximo !== $atual) {
            $this->nucleo->atualizarTitulo((int) $titulo['id'], ['status' => $proximo]);
            $this->nucleo->registrarEventoTitulo([
                'titulo_id' => $titulo['id'],
                'evento' => $evento,
                'status_anterior' => $atual,
                'status_novo' => $proximo,
            ]);
        }
        return $proximo;
    }

    /** @param array<string,mixed> $titulo */
    private function conciliacao(array $titulo, string $tipo, string $evidencia): void
    {
        $this->nucleo->registrarConciliacao([
            'titulo_id' => $titulo['id'],
            'origem_tipo' => $titulo['origem_tipo'],
            'origem_id' => $titulo['origem_id'],
            'tipo_divergencia' => $tipo,
            'evidencia' => substr($evidencia, 0, 500),
        ]);
    }
}
