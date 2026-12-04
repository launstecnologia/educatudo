<?php

namespace App\Modulos\Bancario\Providers\BancoDoBrasil;

use App\Modulos\Bancario\DTO\PagadorBoleto;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Servicos\DinheiroBancario;

/**
 * Monta RequisicaoRegistroBoletos só com campos do contrato.
 * Não envia jurosMora nem multa: no OpenAPI a descrição desses campos não corresponde ao nome.
 */
final class MontadorRegistroBoleto
{
    /**
     * @param array{numeroConvenio:string,numeroCarteira?:string,numeroVariacaoCarteira?:string} $configuracao
     * @return array{corpo:array<string,mixed>,decimais:list<string>}
     */
    public function montar(PedidoEmissao $pedido, PagadorBoleto $pagador, array $configuracao, bool $bolepix): array
    {
        $convenio = $this->inteiro((string) ($configuracao['numeroConvenio'] ?? ''), 'numeroConvenio', 1, 9999999);
        $vencimento = $this->dataContrato($pedido->dataVencimento);
        $valor = DinheiroBancario::normalizar($pedido->valorOriginal);
        if (DinheiroBancario::centavos($valor) <= 0) {
            throw new BancarioException('valor_invalido', 'valorOriginal precisa ser maior que zero.');
        }
        if (!in_array($pagador->tipoInscricao, [1, 2], true)) {
            throw new BancarioException('pagador_invalido', 'tipoInscricao do pagador é 1 (CPF) ou 2 (CNPJ).');
        }
        $inscricao = trim($pagador->numeroInscricao);
        if ($inscricao === '') {
            throw new BancarioException('pagador_invalido', 'numeroInscricao do pagador é obrigatório.');
        }

        $corpo = [
            'numeroConvenio' => $convenio,
            'dataVencimento' => $vencimento,
            'valorOriginal' => $valor,
            'indicadorPix' => $bolepix ? 'S' : 'N',
            'numeroTituloCliente' => $this->nossoNumero($convenio, $pedido),
            'pagador' => [
                'tipoInscricao' => $pagador->tipoInscricao,
                'numeroInscricao' => $inscricao,
            ],
        ];
        if ($pagador->nome !== null && trim($pagador->nome) !== '') {
            $corpo['pagador']['nome'] = trim($pagador->nome);
        }
        $carteira = trim((string) ($configuracao['numeroCarteira'] ?? ''));
        if ($carteira !== '') {
            $corpo['numeroCarteira'] = $this->inteiro($carteira, 'numeroCarteira', 0, 999);
        }
        $variacao = trim((string) ($configuracao['numeroVariacaoCarteira'] ?? ''));
        if ($variacao !== '') {
            $corpo['numeroVariacaoCarteira'] = $this->inteiro($variacao, 'numeroVariacaoCarteira', 0, 999);
        }

        $decimais = ['valorOriginal'];
        $desconto = DinheiroBancario::centavos($pedido->valorDesconto);
        if ($desconto > 0) {
            $corpo['desconto'] = [
                'tipoPrimeiroDesconto' => 1,
                'valorPrimeiroDesconto' => DinheiroBancario::normalizar($pedido->valorDesconto),
                'dataPrimeiroDesconto' => $vencimento,
            ];
            $decimais[] = 'desconto.valorPrimeiroDesconto';
        }

        return ['corpo' => $corpo, 'decimais' => $decimais];
    }

    /** @param array<string,mixed> $dados @param list<string> $decimais */
    public function json(array $dados, array $decimais): string
    {
        $json = $this->codificar($dados, '', $decimais);
        if (!is_string($json)) {
            throw new BancarioException('payload_invalido', 'Não foi possível montar o JSON do boleto.');
        }
        return $json;
    }

    private function nossoNumero(int $convenio, PedidoEmissao $pedido): string
    {
        if ($pedido->versao < 1 || $pedido->origemId < 1) {
            throw new BancarioException('nosso_numero', 'Origem do título inválida para o nosso número.');
        }
        $sequencia = $pedido->versao * 1000000000 + $pedido->origemId;
        if ($sequencia > 9999999999) {
            throw new BancarioException('nosso_numero', 'A origem não cabe nos 10 dígitos do numeroTituloCliente.');
        }
        $numero = '000' . str_pad((string) $convenio, 7, '0', STR_PAD_LEFT) . str_pad((string) $sequencia, 10, '0', STR_PAD_LEFT);
        if (strlen($numero) !== 20) {
            throw new BancarioException('nosso_numero', 'numeroTituloCliente precisa ter 20 dígitos.');
        }
        return $numero;
    }

    private function dataContrato(string $iso): string
    {
        $data = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
        if ($data === false || $data->format('Y-m-d') !== $iso) {
            throw new BancarioException('data_invalida', 'dataVencimento deve estar em AAAA-MM-DD.');
        }
        return $data->format('d.m.Y');
    }

    private function inteiro(string $valor, string $campo, int $minimo, int $maximo): int
    {
        if (!preg_match('/^\d+$/', $valor)) {
            throw new BancarioException('configuracao_incompleta', $campo . ' precisa ser numérico.');
        }
        $numero = (int) $valor;
        if ($numero < $minimo || $numero > $maximo) {
            throw new BancarioException('configuracao_incompleta', $campo . ' está fora do intervalo do contrato.');
        }
        return $numero;
    }

    /** @param list<string> $decimais */
    private function codificar(mixed $valor, string $caminho, array $decimais): string
    {
        if (is_array($valor)) {
            $partes = [];
            $lista = array_is_list($valor);
            foreach ($valor as $chave => $item) {
                $filho = $caminho === '' ? (string) $chave : $caminho . '.' . $chave;
                $codificado = $this->codificar($item, $lista ? $caminho : $filho, $decimais);
                $partes[] = $lista ? $codificado : json_encode((string) $chave) . ':' . $codificado;
            }
            return $lista ? '[' . implode(',', $partes) . ']' : '{' . implode(',', $partes) . '}';
        }
        if (is_int($valor)) {
            return (string) $valor;
        }
        if (is_string($valor) && in_array($caminho, $decimais, true)) {
            DinheiroBancario::normalizar($valor);
            return $valor;
        }
        $json = json_encode($valor, JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            throw new BancarioException('payload_invalido', 'Campo do boleto não serializável.');
        }
        return $json;
    }
}
