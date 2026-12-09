<?php

namespace App\Modulos\Cnab\Bb\Layout;

use App\Modulos\Cnab\Bb\Util\CnabBoletoCodigo;
use App\Modulos\Cnab\Bb\Util\CnabCampo;
use App\Modulos\Cnab\Bb\Util\CnabDigito;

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
        $somaCentavos = 0;
        foreach ($titulos as $t) {
            $linhas[] = $this->segmentoP($carteira, $t, 1, $seqLote);
            $seqLote++;
            $linhas[] = $this->segmentoQ($t, 1, $seqLote);
            $seqLote++;
            if ($this->temMulta($t)) {
                $linhas[] = $this->segmentoR($t, 1, $seqLote);
                $seqLote++;
            }
            $somaCentavos += (int) CnabCampo::dinheiro($t['valor_nominal'], 15);
        }
        $somaValores = $somaCentavos / 100;

        // Header lote + segmentos (P, Q e R quando houver) + trailer lote.
        $qtdRegistrosLote = 2 + ($seqLote - 1);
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
        $doc = CnabDigito::normalizarDocumento((string) $carteira['documento_beneficiario']);
        $tipoInsc = CnabDigito::ehCnpj($doc) ? '2' : '1';
        $r = new RegistroCnab();
        $r->add('001')->add('0000')->add('0')->blank(9)
            ->add($tipoInsc)->add(CnabCampo::inscricao($doc, 14)) // alfanumérico (CNPJ novo)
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
            ->blank(20) // 172-191: reservado banco
            ->blank(20) // 192-211: reservado empresa (manual BB: brancos ou zeros)
            ->blank(29);
        return $r->build();
    }

    /** @param array<string,mixed> $carteira */
    private function headerLote(array $carteira, int $lote): string
    {
        $doc = CnabDigito::normalizarDocumento((string) $carteira['documento_beneficiario']);
        $tipoInsc = CnabDigito::ehCnpj($doc) ? '2' : '1';
        $r = new RegistroCnab();
        // Forma de lançamento (12-13) em branco na cobrança BB. Versão do lote 043 acompanha o 084 do header de arquivo.
        $r->add('001')->num($lote, 4)->add('1')->add('R')->add('01')->blank(2)->add('043')->add(' ')
            ->add($tipoInsc)->add(CnabCampo::inscricao($doc, 15))
            ->add($this->codigoConvenioBb($carteira, true)) // 20 pos. (34-53); 52-53 = TS em homologação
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
    private function codigoConvenioBb(array $carteira, bool $headerLote = false): string
    {
        $convenio = CnabCampo::num((string) $carteira['convenio'], 9);
        $carteiraCob = CnabCampo::num((string) $carteira['carteira_cobranca'], 2);
        $variacao = CnabCampo::num((string) ($carteira['variacao'] ?? '0'), 3);
        // Manual BB, campo 11.1 (BB5): "TS" no header de lote marca remessa de teste. O BB devolve um retorno
        // de teste e não registra os boletos. Exige o intercâmbio da empresa em situação TESTE na agência.
        $final = $headerLote && self::ehArquivoTeste($carteira) ? 'TS' : '  ';
        return $convenio . '0014' . $carteiraCob . $variacao . $final;
    }

    /** Carteira em ambiente de homologação gera remessa de teste (TS). @param array<string,mixed> $carteira */
    public static function ehArquivoTeste(array $carteira): bool
    {
        return ($carteira['ambiente_operacional'] ?? 'producao') === 'homologacao';
    }

    /**
     * Data de multa/juros aceita pelo BB: o dia seguinte ao vencimento ou antes (manual BB 15.3R e 28.3P:
     * a multa aceita a data do vencimento ou o dia seguinte; não há carência de juros).
     */
    private function dataEncargo(?string $data, string $vencimento): string
    {
        $limite = date('Y-m-d', strtotime($vencimento . ' +1 day'));
        $d = $data ? date('Y-m-d', strtotime($data)) : $limite;
        return date('dmY', strtotime(min($d, $limite)));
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
        // Mesmo nosso número do código de barras (convênio 7: 17 dígitos; convênio 4/6: 11 + DV).
        $idTitulo = CnabBoletoCodigo::nossoNumeroRemessa($carteira, $t);
        $codigoCarteira = $this->codigoCarteira($carteira);
        $emissao = substr((string) ($carteira['codigo_emissao'] ?? '2') . '2', -1);
        $dist = substr((string) ($carteira['codigo_distribuicao'] ?? '2') . '2', -1);
        $temJuros = (int) CnabCampo::dinheiro($t['valor_juros_dia'] ?? 0, 15) > 0;
        $temDesc = (int) CnabCampo::dinheiro($t['valor_desconto'] ?? 0, 15) > 0;
        if ($temDesc && empty($t['data_desconto'])) {
            throw new \InvalidArgumentException("Título {$t['seu_numero']}: desconto sem data limite.");
        }
        $dataJuros = $temJuros
            ? $this->dataEncargo(!empty($t['data_juros']) ? (string) $t['data_juros'] : null, (string) $t['data_vencimento'])
            : '00000000';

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
            ->add($codigoCarteira) // 58: código da carteira (7 = carteira 17 simples)
            ->add('1') // cadastro
            ->add('1') // tipo doc
            ->add($emissao)
            ->add($dist)
            ->alpha((string) $t['seu_numero'], 15)
            ->add(date('dmY', strtotime((string) $t['data_vencimento']))) // 8
            ->money($t['valor_nominal'], 15)
            ->zero(5)->add(' ') // agência cobradora (zeros) + DV (manual BB 23.3P: branco)
            ->add('02')->add('N') // espécie + aceite
            ->add($this->dataEmissaoTitulo((string) $t['data_vencimento']))
            ->add($temJuros ? '1' : '3') // 1 = valor por dia; 3 = isento
            ->add($dataJuros)
            ->money($t['valor_juros_dia'] ?? 0, 15)
            ->add($temDesc ? '1' : '0')
            ->add($temDesc && !empty($t['data_desconto']) ? date('dmY', strtotime((string) $t['data_desconto'])) : '00000000')
            ->money($t['valor_desconto'] ?? 0, 15)
            ->money(0, 15) // IOF
            ->money($t['valor_abatimento'] ?? 0, 15)
            ->alpha((string) $t['seu_numero'], 25)
            ->add('3')->zero(2) // protesto
            ->add('0')->zero(3) // baixa/devolução
            ->add('00') // moeda: zeros para Real (manual BB 40.3P só trata 02 e 14)
            ->zero(10); // número contrato
        return $r->build();
    }

    /** @param array<string,mixed> $t */
    private function segmentoQ(array $t, int $lote, int $seq): string
    {
        $doc = CnabDigito::normalizarDocumento((string) $t['pagador_documento']);
        $tipo = ((int) ($t['pagador_tipo_doc'] ?? 1)) === 2 || CnabDigito::ehCnpj($doc) ? '2' : '1';
        // Títulos criados antes da validação podem ter documento errado: não deixa ir ao banco.
        if (!CnabDigito::documentoValido($doc)) {
            throw new \InvalidArgumentException("Título {$t['seu_numero']}: CPF/CNPJ do pagador inválido ({$doc}).");
        }
        $endereco = self::enderecoPagador($t);
        if ($endereco['faltando'] !== []) {
            throw new \InvalidArgumentException(
                "Título {$t['seu_numero']}: endereço do pagador incompleto (" . implode(', ', $endereco['faltando']) . ').'
            );
        }
        $r = new RegistroCnab();
        $r->add('001')->num($lote, 4)->add('3')->num($seq, 5)->add('Q')->add(' ')->add('01')
            ->add($tipo)->add(CnabCampo::inscricao($doc, 15))
            ->alphaFit((string) $t['pagador_nome'], 40)
            ->alphaFit($endereco['logradouro'], 40)
            ->alphaFit($endereco['bairro'] !== '' ? $endereco['bairro'] : 'NAO INFORMADO', 15)
            ->num($endereco['cep'], 8)
            ->alphaFit($endereco['cidade'], 15)
            ->alpha($endereco['uf'], 2)
            ->add('0')->zero(15)->blank(40)->add('000')->blank(28);
        return $r->build();
    }

    /**
     * Segmento R (FEBRABAN): multa. Só vai quando o título tem multa.
     * Multa como valor fixo (código 1), a partir de data_multa ou do dia seguinte ao vencimento.
     *
     * @param array<string,mixed> $t
     */
    private function segmentoR(array $t, int $lote, int $seq): string
    {
        $dataMulta = $this->dataEncargo(!empty($t['data_multa']) ? (string) $t['data_multa'] : null, (string) $t['data_vencimento']);
        $r = new RegistroCnab();
        $r->add('001')->num($lote, 4)->add('3')->num($seq, 5)->add('R')->add(' ')->add('01') // 1-17
            ->add('0')->zero(8)->zero(15) // 18-41: desconto 2
            ->add('0')->zero(8)->zero(15) // 42-65: desconto 3
            ->add('1') // 66: multa em valor fixo
            ->add($dataMulta) // 67-74
            ->money($t['valor_multa'], 15) // 75-89
            ->blank(10) // 90-99: informação ao pagador
            ->blank(40)->blank(40) // 100-179: mensagens 3 e 4
            ->blank(20) // 180-199
            ->zero(8) // 200-207: ocorrência do pagador
            ->zero(3)->zero(5)->blank(1)->zero(12)->blank(1)->blank(1) // 208-230: débito automático (não usado)
            ->add('0') // 231: aviso de débito automático (manual BB 28.3R: zeros)
            ->blank(9); // 232-240
        return $r->build();
    }

    /** @param array<string,mixed> $t */
    private function temMulta(array $t): bool
    {
        return (int) CnabCampo::dinheiro($t['valor_multa'] ?? 0, 15) > 0;
    }

    /**
     * Posição 58 do Segmento P. Manual BB: 7 = carteira 17 (cobrança simples); 1 = cobrança simples nas demais.
     * O campo "Modalidade" da carteira, quando for um dígito, tem prioridade (orientação do gerente BB).
     *
     * @param array<string,mixed> $carteira
     */
    private function codigoCarteira(array $carteira): string
    {
        $modalidade = trim((string) ($carteira['modalidade'] ?? ''));
        if (preg_match('/^[1-9]$/', $modalidade)) {
            return $modalidade;
        }
        $cart = CnabCampo::num((string) $carteira['carteira_cobranca'], 2);
        return $cart === '17' ? '7' : '1';
    }

    /**
     * Endereço do pagador normalizado para o Segmento Q. O BB recusa CEP inválido; não inventamos endereço.
     *
     * @param array<string,mixed> $t
     * @return array{logradouro:string,bairro:string,cep:string,cidade:string,uf:string,faltando:list<string>}
     */
    public static function enderecoPagador(array $t): array
    {
        $cep = preg_replace('/\D+/', '', (string) ($t['pagador_cep'] ?? '')) ?? '';
        $uf = strtoupper(trim((string) ($t['pagador_uf'] ?? '')));
        $e = [
            'logradouro' => trim((string) ($t['pagador_logradouro'] ?? '')),
            'bairro' => trim((string) ($t['pagador_bairro'] ?? '')),
            'cep' => $cep,
            'cidade' => trim((string) ($t['pagador_cidade'] ?? '')),
            'uf' => $uf,
            'faltando' => [],
        ];
        if ($e['logradouro'] === '') {
            $e['faltando'][] = 'logradouro';
        }
        if (strlen($cep) !== 8 || $cep === '00000000') {
            $e['faltando'][] = 'CEP';
        }
        if ($e['cidade'] === '') {
            $e['faltando'][] = 'cidade';
        }
        if (!preg_match('/^[A-Z]{2}$/', $uf)) {
            $e['faltando'][] = 'UF';
        }
        return $e;
    }

    private function trailerLote(int $lote, int $qtdRegistros, int $qtdTitulos, float $soma): string
    {
        $r = new RegistroCnab();
        $r->add('001')->num($lote, 4)->add('5')->blank(9)
            ->num($qtdRegistros, 6)
            ->blank(217); // 24-240: manual BB 06.5 (totais por carteira não são usados na remessa)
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
     * @return array{codigo_barras:string,linha_digitavel:string,campo_livre:string,nosso_numero_impresso:string,sequencial:string}
     */
    public function montarBoleto(array $carteira, array $titulo): array
    {
        $b = \App\Modulos\Cnab\Bb\Util\CnabBoletoCodigo::montar($carteira, $titulo);
        return [
            'codigo_barras' => $b['codigo_barras'],
            'linha_digitavel' => $b['linha_digitavel'],
            'campo_livre' => $b['campo_livre'],
            'nosso_numero_impresso' => $b['nosso_numero_impresso'],
            'sequencial' => $b['sequencial'],
        ];
    }
}
