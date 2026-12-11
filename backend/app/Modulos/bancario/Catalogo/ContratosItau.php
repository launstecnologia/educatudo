<?php

namespace App\Modulos\Bancario\Catalogo;

use App\Modulos\Bancario\Enums\AmbienteBancario;

/**
 * Endereços da API de cobrança do Itaú (boletos v2 e boleto com Pix).
 *
 * Fonte: portal do desenvolvedor Itaú (autenticação e certificado dinâmico) e clientes abertos que
 * registram boleto no Itaú. O catálogo de APIs do portal exige login: confirmar no primeiro teste
 * de sandbox e, antes da produção, com a credencial do Colag.
 */
final class ContratosItau
{
    public const TOKEN_SANDBOX = 'https://devportal.itau.com.br/api/jwt';
    public const TOKEN_PRODUCAO = 'https://sts.itau.com.br/api/oauth/token';

    /** Registro, alteração e baixa de boleto. */
    public const BOLETOS_SANDBOX = 'https://devportal.itau.com.br/sandboxapi/cash_management_ext_v2/v2';
    public const BOLETOS_PRODUCAO = 'https://api.itau.com.br/cash_management/v2';

    /** Consulta de boleto. */
    public const CONSULTA_SANDBOX = 'https://devportal.itau.com.br/sandboxapi/cash_management_ext_v2/v2';
    public const CONSULTA_PRODUCAO = 'https://secure.api.cloud.itau.com.br/boletoscash/v2';

    /** Boleto com Pix (bolecode). */
    public const BOLECODE_SANDBOX = 'https://devportal.itau.com.br/sandboxapi/pix_recebimentos_ext_v2/v2';
    public const BOLECODE_PRODUCAO = 'https://secure.api.itau/pix_recebimentos/v2';

    public static function token(AmbienteBancario $ambiente): string
    {
        return $ambiente === AmbienteBancario::Producao ? self::TOKEN_PRODUCAO : self::TOKEN_SANDBOX;
    }

    public static function boletos(AmbienteBancario $ambiente): string
    {
        return $ambiente === AmbienteBancario::Producao ? self::BOLETOS_PRODUCAO : self::BOLETOS_SANDBOX;
    }

    public static function consulta(AmbienteBancario $ambiente): string
    {
        return $ambiente === AmbienteBancario::Producao ? self::CONSULTA_PRODUCAO : self::CONSULTA_SANDBOX;
    }

    public static function bolecode(AmbienteBancario $ambiente): string
    {
        return $ambiente === AmbienteBancario::Producao ? self::BOLECODE_PRODUCAO : self::BOLECODE_SANDBOX;
    }

    /** @return list<string> hosts que o transporte aceita */
    public static function hosts(): array
    {
        $hosts = [];
        foreach ([self::TOKEN_SANDBOX, self::TOKEN_PRODUCAO, self::BOLETOS_SANDBOX, self::BOLETOS_PRODUCAO,
            self::CONSULTA_PRODUCAO, self::BOLECODE_SANDBOX, self::BOLECODE_PRODUCAO] as $url) {
            $hosts[] = (string) parse_url($url, PHP_URL_HOST);
        }
        return array_values(array_unique($hosts));
    }
}
