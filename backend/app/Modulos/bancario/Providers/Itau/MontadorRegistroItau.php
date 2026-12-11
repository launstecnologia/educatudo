<?php

namespace App\Modulos\Bancario\Providers\Itau;

use App\Modulos\Bancario\DTO\PagadorBoleto;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Servicos\DinheiroBancario;

/**
 * Corpo de registro do boleto no Itaú (boletos v2). Boleto sem Pix vai embrulhado em "data" e com valores
 * de 17 dígitos (centavos, sem ponto); boleto com Pix (bolecode) vai sem embrulho e com valores decimais.
 *
 * Códigos de multa (01 = valor fixo) e juros (93 = valor por dia): conferir no primeiro teste de sandbox.
 */
final class MontadorRegistroItau
{
    /** @param array<string,string> $configuracao @return array<string,mixed> */
    public function montar(PedidoEmissao $pedido, PagadorBoleto $pagador, array $configuracao, bool $pix, string $nossoNumero, string $hoje): array
    {
        $idBeneficiario = self::idBeneficiario($configuracao);
        $valor = DinheiroBancario::normalizar($pedido->valorOriginal);
        if (DinheiroBancario::centavos($valor) <= 0) {
            throw new BancarioException('valor_invalido', 'O valor do boleto precisa ser maior que zero.');
        }
        $documento = preg_replace('/\D+/', '', $pagador->numeroInscricao) ?? '';
        if (!in_array(strlen($documento), [11, 14], true)) {
            throw new BancarioException('pagador_invalido', 'CPF ou CNPJ do pagador inválido.');
        }
        $chavePix = trim((string) ($configuracao['chavePix'] ?? ''));
        if ($pix && $chavePix === '') {
            throw new BancarioException('configuracao_incompleta', 'Boleto com Pix no Itaú precisa da chave Pix da conta (campo Chave Pix da integração).');
        }
        $dinheiro = fn (string $v): string => $pix ? DinheiroBancario::normalizar($v) : self::legado($v);

        $individual = [
            'numero_nosso_numero' => $nossoNumero,
            'data_vencimento' => $pedido->dataVencimento,
            'valor_titulo' => $dinheiro($valor),
            'texto_seu_numero' => substr($pedido->origemTipo, 0, 1) . $pedido->origemId . '-' . $pedido->versao,
        ];
        $dado = [
            'descricao_instrumento_cobranca' => $pix ? 'boleto_pix' : 'boleto',
            'tipo_boleto' => 'a vista',
            'codigo_carteira' => self::carteira($configuracao),
            'codigo_especie' => preg_match('/^\d{2}$/', (string) ($configuracao['codigoEspecie'] ?? '')) ? (string) $configuracao['codigoEspecie'] : '01',
            'data_emissao' => $hoje,
            'desconto_expresso' => false,
            'pagador' => $this->pagador($pagador, $documento),
            'dados_individuais_boleto' => [$individual],
        ];
        if ($pix) {
            $dado['valor_total_titulo'] = $dinheiro($valor);
        }

        if (DinheiroBancario::centavos($pedido->valorDesconto) > 0) {
            $dado['desconto'] = [
                'codigo_tipo_desconto' => '01',
                'descontos' => [[
                    'data_desconto' => $pedido->dataLimiteDesconto ?? $pedido->dataVencimento,
                    'valor_desconto' => $dinheiro($pedido->valorDesconto),
                ]],
            ];
        }
        $dias = 1;
        if ($pedido->dataInicioEncargos !== null) {
            $dias = max(1, (int) (new \DateTimeImmutable($pedido->dataVencimento))->diff(new \DateTimeImmutable($pedido->dataInicioEncargos))->format('%r%a'));
        }
        if (DinheiroBancario::centavos($pedido->valorMulta) > 0) {
            $dado['multa'] = ['codigo_tipo_multa' => '01', 'quantidade_dias_multa' => $dias, 'valor_multa' => $dinheiro($pedido->valorMulta)];
        }
        if (DinheiroBancario::centavos($pedido->valorJuros) > 0) {
            $dado['juros'] = ['codigo_tipo_juros' => '93', 'quantidade_dias_juros' => $dias, 'valor_juros' => $dinheiro($pedido->valorJuros)];
        }

        $corpo = [
            'etapa_processo_boleto' => 'efetivacao',
            'codigo_canal_operacao' => 'API',
            'beneficiario' => ['id_beneficiario' => $idBeneficiario],
            'dado_boleto' => $dado,
        ];
        if ($pix) {
            $corpo['dados_qrcode'] = ['chave' => $chavePix];
            return $corpo;
        }
        return ['data' => $corpo];
    }

    /** Agência + conta + dígito, só números, como o Itaú identifica o beneficiário. */
    public static function idBeneficiario(array $configuracao): string
    {
        $id = preg_replace('/\D+/', '', (string) ($configuracao['idBeneficiario'] ?? '')) ?? '';
        if (strlen($id) < 8 || strlen($id) > 15) {
            throw new BancarioException('configuracao_incompleta', 'Informe o ID do beneficiário do Itaú (agência, conta e dígito, só números).');
        }
        return $id;
    }

    public static function carteira(array $configuracao): string
    {
        $carteira = preg_replace('/\D+/', '', (string) ($configuracao['codigoCarteira'] ?? '')) ?? '';
        return $carteira !== '' ? str_pad(substr($carteira, 0, 3), 3, '0', STR_PAD_LEFT) : '109';
    }

    /** 123.45 → 00000000000012345 (17 dígitos, o formato do boleto sem Pix). */
    public static function legado(string $valor): string
    {
        return str_pad((string) DinheiroBancario::centavos(DinheiroBancario::normalizar($valor)), 17, '0', STR_PAD_LEFT);
    }

    /** @return array<string,mixed> */
    private function pagador(PagadorBoleto $pagador, string $documento): array
    {
        $cnpj = strlen($documento) === 14;
        $nome = trim((string) ($pagador->nome ?? ''));
        $saida = [
            'pessoa' => [
                'nome_pessoa' => mb_substr($nome !== '' ? $nome : 'PAGADOR', 0, 50),
                'tipo_pessoa' => $cnpj
                    ? ['codigo_tipo_pessoa' => 'J', 'numero_cadastro_nacional_pessoa_juridica' => $documento]
                    : ['codigo_tipo_pessoa' => 'F', 'numero_cadastro_pessoa_fisica' => $documento],
            ],
        ];
        $e = $pagador->endereco;
        $endereco = array_filter([
            'nome_logradouro' => mb_substr(trim((string) ($e['endereco'] ?? '')), 0, 45),
            'nome_bairro' => mb_substr(trim((string) ($e['bairro'] ?? '')), 0, 15),
            'nome_cidade' => mb_substr(trim((string) ($e['cidade'] ?? '')), 0, 20),
            'sigla_UF' => strtoupper(trim((string) ($e['uf'] ?? ''))),
            'numero_CEP' => preg_replace('/\D+/', '', (string) ($e['cep'] ?? '')) ?? '',
        ], static fn (string $v): bool => $v !== '');
        if ($endereco !== []) {
            $saida['endereco'] = $endereco;
        }
        return $saida;
    }
}
