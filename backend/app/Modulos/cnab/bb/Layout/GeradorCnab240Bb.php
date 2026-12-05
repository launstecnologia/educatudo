<?php

namespace App\Modulos\Cnab\Bb\Layout;

use App\Modulos\Cnab\Bb\Util\CnabCampo;
use App\Modulos\Cnab\Bb\Util\CnabDigito;
use App\Modulos\Cnab\Bb\Util\CnabFatorVencimento;

/**
 * Gerador CNAB 240 cobrança BB (FEBRABAN + uso BB).
 * Conferir manual oficial + hash antes de produção.
 */
final class GeradorCnab240Bb
{
    /**
     * @param array<string,mixed> $carteira
     * @param list<array<string,mixed>> $titulos
     * @return array{conteudo:string,hash_sha256:string,total_registros:int,total_titulos:int,avisos:list<string>}
     */
    public function gerar(array $carteira, array $titulos, int $sequenciaArquivo): array
    {
        if ($titulos === []) {
            throw new \InvalidArgumentException('Remessa sem títulos.');
        }
        $linhas = [];
        $linhas[] = $this->headerArquivo($carteira, $sequenciaArquivo);
        $linhas[] = $this->headerLote($carteira, 1);

        $seqLote = 1;
        $somaValores = 0.0;
        foreach ($titulos as $t) {
            $linhas[] = $this->segmentoP($carteira, $t, 1, $seqLote);
            $seqLote++;
            $linhas[] = $this->segmentoQ($t, 1, $seqLote);
            $seqLote++;
            $somaValores += (float) $t['valor_nominal'];
        }

        // Header lote + segmentos + trailer lote.
        $qtdRegistrosLote = 2 + (count($titulos) * 2);
        $linhas[] = $this->trailerLote(1, $qtdRegistrosLote, count($titulos), $somaValores);
        $linhas[] = $this->trailerArquivo(1, count($linhas) + 1);

        $conteudo = implode("\r\n", $linhas) . "\r\n";
        return [
            'conteudo' => $conteudo,
            'hash_sha256' => hash('sha256', $conteudo),
            'total_registros' => count($linhas),
            'total_titulos' => count($titulos),
            'avisos' => [
                'Layout baseado em FEBRABAN/BB; validar no Validador BB antes da homologação.',
            ],
        ];
    }

    /** @param array<string,mixed> $carteira */
    private function headerArquivo(array $carteira, int $seq): string
    {
        $doc = preg_replace('/\D+/', '', (string) $carteira['documento_beneficiario']) ?? '';
        $tipoInsc = strlen($doc) > 11 ? '2' : '1';
        $r = new RegistroCnab();
        $r->add('001')->add('0000')->add('0')->blank(9)
            ->add($tipoInsc)->num($doc, 14)
            ->add($this->codigoConvenioBb($carteira)) // 20 pos. (33-52)
            ->num((string) $carteira['agencia'], 5)
            ->alpha((string) ($carteira['digito_agencia'] ?? ' '), 1)
            ->num((string) $carteira['numero_conta'], 12)
            ->alpha((string) ($carteira['digito_conta'] ?? ' '), 1)
            ->add(' ')
            ->alphaFit((string) $carteira['nome_beneficiario'], 30)
            ->alpha('BANCO DO BRASIL S.A.', 30)
            ->blank(10)
            ->add('1')
            ->add(date('dmY'))->add(date('His'))
            ->num($seq, 6)
            ->add('084')
            ->zero(5)
            ->blank(20)
            ->alphaFit((string) ($carteira['nome'] ?? 'EDUCATUDO'), 20)
            ->blank(29);
        return $r->build();
    }

    /** @param array<string,mixed> $carteira */
    private function headerLote(array $carteira, int $lote): string
    {
        $doc = preg_replace('/\D+/', '', (string) $carteira['documento_beneficiario']) ?? '';
        $tipoInsc = strlen($doc) > 11 ? '2' : '1';
        $r = new RegistroCnab();
        // Forma de lançamento (12-13) em branco na cobrança BB.
        $r->add('001')->num($lote, 4)->add('1')->add('R')->add('01')->blank(2)->add('042')->add(' ')
            ->add($tipoInsc)->num($doc, 15)
            ->add($this->codigoConvenioBb($carteira)) // 20 pos. (34-53)
            ->num((string) $carteira['agencia'], 5)
            ->alpha((string) ($carteira['digito_agencia'] ?? ' '), 1)
            ->num((string) $carteira['numero_conta'], 12)
            ->alpha((string) ($carteira['digito_conta'] ?? ' '), 1)
            ->add(' ')
            ->alphaFit((string) $carteira['nome_beneficiario'], 30)
            ->blank(40)->blank(40)
            ->num(0, 8)
            ->add(date('dmY'))
            ->zero(8)
            ->blank(33);
        return $r->build();
    }

    /**
     * Campo "Código do Convênio no Banco" — 20 posições (manual BB CNAB 240).
     * convênio(9) + cobr. cedente(4=0014) + carteira(2) + variação(3) + brancos(2).
     *
     * @param array<string,mixed> $carteira
     */
    private function codigoConvenioBb(array $carteira): string
    {
        $convenio = CnabCampo::num((string) $carteira['convenio'], 9);
        $carteiraCob = CnabCampo::num((string) $carteira['carteira_cobranca'], 2);
        $variacao = CnabCampo::num((string) ($carteira['variacao'] ?? '0'), 3);
        return $convenio . '0014' . $carteiraCob . $variacao . '  ';
    }

    /** Data de emissão do título: nunca posterior ao vencimento (regra BB). */
    private function dataEmissaoTitulo(string $dataVencimento): string
    {
        $hoje = date('Y-m-d');
        $venc = date('Y-m-d', strtotime($dataVencimento));
        $emissao = ($venc < $hoje) ? $venc : $hoje;
        return date('dmY', strtotime($emissao));
    }

    /** @param array<string,mixed> $carteira @param array<string,mixed> $t */
    private function segmentoP(array $carteira, array $t, int $lote, int $seq): string
    {
        $cart = CnabCampo::num((string) $carteira['carteira_cobranca'], 2);
        $nn = CnabCampo::num((string) $t['nosso_numero'], 11);
        $idTitulo = CnabCampo::alpha($cart . $nn, 20);
        $emissao = substr((string) ($carteira['codigo_emissao'] ?? '2') . '2', -1);
        $dist = substr((string) ($carteira['codigo_distribuicao'] ?? '2') . '2', -1);
        $temJuros = (float) ($t['valor_juros_dia'] ?? 0) > 0;
        $temDesc = (float) ($t['valor_desconto'] ?? 0) > 0;

        // FEBRABAN Segmento P — tamanhos somam 240.
        $r = new RegistroCnab();
        $r->add('001') // 3
            ->num($lote, 4) // 4
            ->add('3') // 1
            ->num($seq, 5) // 5
            ->add('P') // 1
            ->add(' ') // 1
            ->add('01') // 2
            ->num((string) $carteira['agencia'], 5)
            ->alpha((string) ($carteira['digito_agencia'] ?? ' '), 1)
            ->num((string) $carteira['numero_conta'], 12)
            ->alpha((string) ($carteira['digito_conta'] ?? ' '), 1)
            ->add(' ')
            ->add($idTitulo) // 20
            ->add('1') // carteira
            ->add('1') // cadastro
            ->add('1') // tipo doc
            ->add($emissao)
            ->add($dist)
            ->alpha((string) $t['seu_numero'], 15)
            ->add(date('dmY', strtotime((string) $t['data_vencimento']))) // 8
            ->money($t['valor_nominal'], 15)
            ->zero(5)->add('0') // agência cobradora + DV
            ->add('02')->add('N') // espécie + aceite
            ->add($this->dataEmissaoTitulo((string) $t['data_vencimento']))
            ->add($temJuros ? '1' : '3')
            ->zero(8) // data juros
            ->money($t['valor_juros_dia'] ?? 0, 15)
            ->add($temDesc ? '1' : '0')
            ->add($temDesc && !empty($t['data_desconto']) ? date('dmY', strtotime((string) $t['data_desconto'])) : '00000000')
            ->money($t['valor_desconto'] ?? 0, 15)
            ->money(0, 15) // IOF
            ->money($t['valor_abatimento'] ?? 0, 15)
            ->alpha((string) $t['seu_numero'], 25)
            ->add('3')->zero(2) // protesto
            ->add('0')->zero(3) // baixa/devolução
            ->add('09') // moeda
            ->zero(10); // número contrato
        return $r->build();
    }

    /** @param array<string,mixed> $t */
    private function segmentoQ(array $t, int $lote, int $seq): string
    {
        $doc = preg_replace('/\D+/', '', (string) $t['pagador_documento']) ?? '';
        $tipo = ((int) ($t['pagador_tipo_doc'] ?? 1)) === 2 || strlen($doc) > 11 ? '2' : '1';
        $r = new RegistroCnab();
        $r->add('001')->num($lote, 4)->add('3')->num($seq, 5)->add('Q')->add(' ')->add('01')
            ->add($tipo)->num($doc, 15)
            ->alphaFit((string) $t['pagador_nome'], 40)
            ->alphaFit((string) ($t['pagador_logradouro'] ?? 'NAO INFORMADO'), 40)
            ->alphaFit((string) ($t['pagador_bairro'] ?? 'CENTRO'), 15)
            ->num((string) ($t['pagador_cep'] ?? '00000000'), 8)
            ->alphaFit((string) ($t['pagador_cidade'] ?? 'CIDADE'), 15)
            ->alpha((string) ($t['pagador_uf'] ?? 'SP'), 2)
            ->add('0')->zero(15)->blank(40)->add('000')->blank(28);
        return $r->build();
    }

    private function trailerLote(int $lote, int $qtdRegistros, int $qtdTitulos, float $soma): string
    {
        $r = new RegistroCnab();
        $r->add('001')->num($lote, 4)->add('5')->blank(9)
            ->num($qtdRegistros, 6)
            ->num($qtdTitulos, 6)
            ->money($soma, 17)
            ->zero(6)->zero(17)->zero(6)->zero(17)->zero(6)->zero(17)
            ->blank(8)->blank(117);
        return $r->build();
    }

    private function trailerArquivo(int $qtdLotes, int $qtdRegistros): string
    {
        $r = new RegistroCnab();
        $r->add('001')->add('9999')->add('9')->blank(9)
            ->num($qtdLotes, 6)
            ->num($qtdRegistros, 6)
            ->zero(6)
            ->blank(205);
        return $r->build();
    }

    /**
     * @param array<string,mixed> $carteira
     * @param array<string,mixed> $titulo
     * @return array{codigo_barras:string,linha_digitavel:string,campo_livre:string}
     */
    public function montarBoleto(array $carteira, array $titulo): array
    {
        $convenio = preg_replace('/\D+/', '', (string) $carteira['convenio']) ?? '';
        $nn = CnabCampo::num((string) $titulo['nosso_numero'], 10);
        if (strlen($convenio) === 7) {
            $livreSemDv = $convenio . $nn;
            $dvLivre = (string) CnabDigito::modulo11Bb($livreSemDv);
            $campoLivre = $livreSemDv . $dvLivre . '0000000'; // 7+10+1+7 = 25
        } else {
            $campoLivre = CnabCampo::num($convenio . $nn, 25);
        }
        if (strlen($campoLivre) !== 25) {
            throw new \InvalidArgumentException('Campo livre deve ter 25 dígitos.');
        }

        $fator = CnabFatorVencimento::de((string) $titulo['data_vencimento']);
        $valor = CnabCampo::dinheiro($titulo['valor_nominal'], 10);
        $semDv = '0019' . $fator . $valor . $campoLivre;
        $dv = (string) CnabDigito::modulo11CodigoBarras($semDv);
        $barras = substr($semDv, 0, 4) . $dv . substr($semDv, 4);

        $campo1 = substr($barras, 0, 4) . substr($barras, 19, 5);
        $campo1 .= (string) CnabDigito::modulo10($campo1);
        $campo2 = substr($barras, 24, 10) . (string) CnabDigito::modulo10(substr($barras, 24, 10));
        $campo3 = substr($barras, 34, 10) . (string) CnabDigito::modulo10(substr($barras, 34, 10));
        $campo4 = $dv;
        $campo5 = substr($barras, 5, 14);

        $linha =
            substr($campo1, 0, 5) . '.' . substr($campo1, 5) . ' ' .
            substr($campo2, 0, 5) . '.' . substr($campo2, 5) . ' ' .
            substr($campo3, 0, 5) . '.' . substr($campo3, 5) . ' ' .
            $campo4 . ' ' .
            $campo5;

        return [
            'codigo_barras' => $barras,
            'linha_digitavel' => $linha,
            'campo_livre' => $campoLivre,
        ];
    }
}
