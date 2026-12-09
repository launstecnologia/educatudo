<?php

namespace App\Modulos\Cnab\Bb\Util;

/**
 * Composição oficial do boleto BB (código de barras / linha digitável / campo livre).
 *
 * Regras alinhadas aos manuais BB e às implementações homologadas
 * OpenBoleto (BancoDoBrasil) e Laravel-Boleto (Bb) — sem inventar layout.
 *
 * O sequencial persistido em cnab_titulos.nosso_numero é a mesma chave usada na remessa.
 */
final class CnabBoletoCodigo
{
    /**
     * @param array<string,mixed> $carteira
     * @param array<string,mixed> $titulo
     * @return array{
     *   codigo_barras:string,
     *   linha_digitavel:string,
     *   linha_digitavel_numeros:string,
     *   campo_livre:string,
     *   nosso_numero_impresso:string,
     *   nosso_numero_base:string,
     *   fator_vencimento:string,
     *   sequencial:string
     * }
     */
    public static function montar(array $carteira, array $titulo): array
    {
        $convenio = self::convenioDigits($carteira);
        $carteiraCob = CnabCampo::num((string) ($carteira['carteira_cobranca'] ?? ''), 2);
        $sequencial = self::sequencialDoTitulo($titulo, strlen($convenio));
        $nossoBase = self::nossoNumeroBase($convenio, $sequencial, $carteiraCob, $carteira);
        $campoLivre = self::campoLivre($convenio, $nossoBase, $carteira, $carteiraCob);

        if (strlen($campoLivre) !== 25) {
            throw new \InvalidArgumentException('Campo livre BB deve ter 25 dígitos.');
        }

        $fator = CnabFatorVencimento::de((string) $titulo['data_vencimento']);
        $valor = CnabCampo::dinheiro($titulo['valor_nominal'], 10);
        $semDv = '0019' . $fator . $valor . $campoLivre;
        if (strlen($semDv) !== 43) {
            throw new \InvalidArgumentException('Pré-código de barras deve ter 43 dígitos.');
        }
        $dv = (string) CnabDigito::modulo11CodigoBarras($semDv);
        $barras = substr($semDv, 0, 4) . $dv . substr($semDv, 4);
        if (strlen($barras) !== 44) {
            throw new \InvalidArgumentException('Código de barras deve ter 44 dígitos.');
        }

        $linha = self::linhaDigitavel($barras);
        $linhaNumeros = preg_replace('/\D+/', '', $linha) ?? '';
        if (strlen($linhaNumeros) !== 47) {
            throw new \InvalidArgumentException('Linha digitável deve ter 47 dígitos.');
        }

        return [
            'codigo_barras' => $barras,
            'linha_digitavel' => $linha,
            'linha_digitavel_numeros' => $linhaNumeros,
            'campo_livre' => $campoLivre,
            'nosso_numero_impresso' => self::nossoNumeroImpresso($nossoBase, $convenio),
            'nosso_numero_base' => $nossoBase,
            'fator_vencimento' => $fator,
            'sequencial' => $sequencial,
        ];
    }

    /** @param array<string,mixed> $carteira */
    public static function convenioDigits(array $carteira): string
    {
        $c = preg_replace('/\D+/', '', (string) ($carteira['convenio'] ?? '')) ?? '';
        $len = strlen($c);
        if (!in_array($len, [4, 6, 7], true)) {
            throw new \InvalidArgumentException('Convênio BB deve ter 4, 6 ou 7 dígitos.');
        }
        return $c;
    }

    /**
     * Sequencial persistido no título (mesma chave da remessa CNAB).
     *
     * @param array<string,mixed> $titulo
     */
    public static function sequencialDoTitulo(array $titulo, int $tamConvenio): string
    {
        $raw = preg_replace('/\D+/', '', (string) ($titulo['nosso_numero'] ?? '')) ?? '';
        $tam = match ($tamConvenio) {
            4 => 7,
            6 => 5,
            7 => 10,
            default => throw new \InvalidArgumentException('Tamanho de convênio inválido.'),
        };
        // Se o título já trouxe convênio+seq (legado), usa só a cauda sequencial.
        if (strlen($raw) > $tam) {
            $raw = substr($raw, -$tam);
        }
        return CnabCampo::num($raw, $tam);
    }

    /**
     * Nosso número “base” (sem hífen), conforme tamanho do convênio.
     *
     * @param array<string,mixed> $carteira
     */
    public static function nossoNumeroBase(
        string $convenio,
        string $sequencial,
        string $carteiraCob,
        array $carteira
    ): string {
        $len = strlen($convenio);
        if ($len === 4) {
            return $convenio . CnabCampo::num($sequencial, 7);
        }
        if ($len === 6) {
            // Carteira 21 / variação 017: sequencial de 17 dígitos (sem convênio no NN).
            $variacao = CnabCampo::num((string) ($carteira['variacao'] ?? '0'), 3);
            if ($carteiraCob === '21' || ($carteiraCob === '18' && $variacao === '017') || ($carteiraCob === '16' && $variacao === '017')) {
                return CnabCampo::num($sequencial, 17);
            }
            return $convenio . CnabCampo::num($sequencial, 5);
        }
        // 7 dígitos
        return $convenio . CnabCampo::num($sequencial, 10);
    }

    /**
     * Nosso número como vai no CNAB 240 (Segmento P, posições 38–57, 20 posições, alinhado à esquerda).
     * Convênio 7: CCCCCCCNNNNNNNNNN (17, sem DV). Convênio 4/6: nosso número (11) + DV (Anexo XI).
     * NN de 17 posições (convênio 6, carteira 21): os 17 dígitos, sem DV.
     * É o mesmo número impresso no boleto, para o registro bater com o código de barras.
     *
     * @param array<string,mixed> $carteira
     * @param array<string,mixed> $titulo
     */
    public static function nossoNumeroRemessa(array $carteira, array $titulo): string
    {
        $convenio = self::convenioDigits($carteira);
        $carteiraCob = CnabCampo::num((string) ($carteira['carteira_cobranca'] ?? ''), 2);
        $sequencial = self::sequencialDoTitulo($titulo, strlen($convenio));
        $base = self::nossoNumeroBase($convenio, $sequencial, $carteiraCob, $carteira);
        if (strlen($base) < 17) {
            $base .= (string) CnabDigito::modulo11Bb($base);
        }
        return CnabCampo::alpha($base, 20);
    }

    /**
     * Caminho inverso: do nosso número que volta no retorno, extrai o sequencial guardado em cnab_titulos.
     * Devolve null quando o número não é desta carteira (convênio diferente), para não casar com título errado.
     *
     * @param array<string,mixed> $carteira
     */
    public static function sequencialDoRetorno(array $carteira, string $nossoNumeroRetorno): ?string
    {
        $d = preg_replace('/\D+/', '', $nossoNumeroRetorno) ?? '';
        if ($d === '') {
            return null;
        }
        $convenio = self::convenioDigits($carteira);
        $len = strlen($convenio);
        $carteiraCob = CnabCampo::num((string) ($carteira['carteira_cobranca'] ?? ''), 2);
        $base = self::nossoNumeroBase($convenio, '0', $carteiraCob, $carteira);

        if (strlen($base) === 17) {
            if (strlen($d) < 17) {
                return null;
            }
            $d = substr($d, 0, 17);
            if ($len === 7) {
                if (!str_starts_with($d, $convenio)) {
                    return null;
                }
                $d = substr($d, 7);
            }
        } else {
            // 11 posições + DV opcional.
            if (strlen($d) === 12) {
                $semDv = substr($d, 0, 11);
                if ((string) CnabDigito::modulo11Bb($semDv) !== $d[11]) {
                    return null;
                }
                $d = $semDv;
            }
            if (strlen($d) !== 11 || !str_starts_with($d, $convenio)) {
                return null;
            }
            $d = substr($d, $len);
        }
        $seq = ltrim($d, '0');
        return $seq === '' ? '0' : $seq;
    }

    /**
     * Campo livre (posições 20–44 do código de barras) — manual BB / OpenBoleto / Laravel-Boleto.
     *
     * @param array<string,mixed> $carteira
     */
    public static function campoLivre(
        string $convenio,
        string $nossoBase,
        array $carteira,
        string $carteiraCob
    ): string {
        $len = strlen($convenio);
        if ($len === 7) {
            // Zeros(6) + Nosso Número(17) + Carteira(2)
            return '000000' . CnabCampo::num($nossoBase, 17) . $carteiraCob;
        }
        if ($len === 4 || $len === 6) {
            if (strlen($nossoBase) === 17 && $len === 6) {
                // Convênio 6 + NN 17 + carteira 21
                return CnabCampo::num($convenio, 6) . CnabCampo::num($nossoBase, 17) . '21';
            }
            // Nosso número (11) + Agência (4) + Conta (8) + Carteira (2)
            $nn11 = CnabCampo::num($nossoBase, 11);
            $agencia = CnabCampo::num((string) ($carteira['agencia'] ?? ''), 4);
            $conta = CnabCampo::num((string) ($carteira['numero_conta'] ?? ''), 8);
            return $nn11 . $agencia . $conta . $carteiraCob;
        }
        throw new \InvalidArgumentException('Convênio BB inválido para campo livre.');
    }

    public static function nossoNumeroImpresso(string $nossoBase, string $convenio): string
    {
        // Convênio 7 (17 posições): sem DV no Nosso Número (Anexo IX).
        if (strlen($convenio) === 7 || strlen($nossoBase) >= 17) {
            return $nossoBase;
        }
        // Convênios 4 e 6: CCCC…N-X com DV Anexo XI.
        $dv = (string) CnabDigito::modulo11Bb($nossoBase);
        return $nossoBase . '-' . $dv;
    }

    public static function linhaDigitavel(string $barras): string
    {
        if (strlen($barras) !== 44) {
            throw new \InvalidArgumentException('Código de barras inválido para linha digitável.');
        }
        $campo1 = substr($barras, 0, 4) . substr($barras, 19, 5);
        $campo1 .= (string) CnabDigito::modulo10($campo1);
        $campo2 = substr($barras, 24, 10) . (string) CnabDigito::modulo10(substr($barras, 24, 10));
        $campo3 = substr($barras, 34, 10) . (string) CnabDigito::modulo10(substr($barras, 34, 10));
        $campo4 = substr($barras, 4, 1);
        $campo5 = substr($barras, 5, 14);

        return
            substr($campo1, 0, 5) . '.' . substr($campo1, 5) . ' ' .
            substr($campo2, 0, 5) . '.' . substr($campo2, 5) . ' ' .
            substr($campo3, 0, 5) . '.' . substr($campo3, 5) . ' ' .
            $campo4 . ' ' .
            $campo5;
    }

    /** Valida DV geral e DVs da linha digitável. */
    public static function validarBarrasELinha(string $barras, string $linha): bool
    {
        $barras = preg_replace('/\D+/', '', $barras) ?? '';
        $nums = preg_replace('/\D+/', '', $linha) ?? '';
        if (strlen($barras) !== 44 || strlen($nums) !== 47) {
            return false;
        }
        $semDv = substr($barras, 0, 4) . substr($barras, 5);
        if ((string) CnabDigito::modulo11CodigoBarras($semDv) !== $barras[4]) {
            return false;
        }
        // 47 dígitos: campo1(10) + campo2(11) + campo3(11) + DV geral(1) + fator/valor(14)
        $c1 = substr($nums, 0, 10);
        $c2 = substr($nums, 10, 11);
        $c3 = substr($nums, 21, 11);
        if ((string) CnabDigito::modulo10(substr($c1, 0, 9)) !== $c1[9]) {
            return false;
        }
        if ((string) CnabDigito::modulo10(substr($c2, 0, 10)) !== $c2[10]) {
            return false;
        }
        if ((string) CnabDigito::modulo10(substr($c3, 0, 10)) !== $c3[10]) {
            return false;
        }
        return $nums[32] === $barras[4];
    }
}
