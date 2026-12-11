<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ClienteOAuthBancoDoBrasil;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Contracts\ProvedorCobrancaApi;
use App\Modulos\Bancario\Providers\Itau\ProvedorCobrancaItau;
use App\Modulos\Bancario\Providers\Itau\TransporteCurlItau;
use App\Modulos\Bancario\Providers\BancoDoBrasil\TransporteCurlCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\ConfiguracaoPdo;
use App\Modulos\Bancario\Seguranca\CofreBancario;

/**
 * Monta o provedor de sandbox a partir do cofre. Não devolve segredo para fora do objeto.
 */
final class MontadorProvedorCobrancaSandbox
{
    public function montar(\PDO $tenant, int $integracaoId, string $tenantRef): ?ProvedorCobrancaApi
    {
        $repositorio = new ConfiguracaoPdo($tenant);
        $linha = $repositorio->obterIntegracao($integracaoId);
        $codigo = (string) ($linha['provedor_codigo'] ?? '');
        if ($linha === null || !in_array($codigo, ['banco_do_brasil', 'itau'], true)) {
            return null;
        }
        $ambiente = AmbienteBancario::tryFrom((string) ($linha['ambiente'] ?? ''));
        if ($ambiente === null || !ProvedorCobrancaBancoDoBrasil::ambienteAtendido($ambiente)) {
            return null;
        }
        $config = [];
        $publicos = json_decode((string) ($linha['configuracoes'] ?? ''), true);
        if (is_array($publicos)) {
            foreach ($publicos as $chave => $valor) {
                if (is_string($valor) || is_int($valor)) {
                    $config[(string) $chave] = (string) $valor;
                }
            }
        }
        $cofre = CofreBancario::doAmbiente();
        foreach ($repositorio->lerSegredos($integracaoId) as $pacote) {
            $proposito = (string) ($pacote['proposito'] ?? '');
            $aad = CofreBancario::aad($tenantRef, $integracaoId, $ambiente->value, $proposito);
            $config[$proposito] = $cofre->decifrar($pacote, $aad);
        }
        if ($codigo === 'itau') {
            return new ProvedorCobrancaItau(
                $config,
                new TransporteCurlItau($config['certificado'] ?? null, $config['chave_privada'] ?? null),
                new CacheTokenRedis()
            );
        }
        return new ProvedorCobrancaBancoDoBrasil(
            $config,
            ClienteOAuthBancoDoBrasil::padrao(),
            new TransporteCurlCobrancaBancoDoBrasil()
        );
    }
}
