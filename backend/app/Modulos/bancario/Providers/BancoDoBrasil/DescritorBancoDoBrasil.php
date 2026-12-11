<?php

namespace App\Modulos\Bancario\Providers\BancoDoBrasil;

use App\Modulos\Bancario\Catalogo\ContratosBancoDoBrasil;
use App\Modulos\Bancario\Contracts\AutenticacaoBancariaInterface;
use App\Modulos\Bancario\Contracts\ProvedorBancarioInterface;
use App\Modulos\Bancario\DTO\CapacidadesProvedor;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;

/**
 * Descreve o contrato oficial do BB. Não abre HTTP nesta fase.
 */
final class DescritorBancoDoBrasil implements ProvedorBancarioInterface, AutenticacaoBancariaInterface
{
    public function codigo(): string
    {
        return 'banco_do_brasil';
    }

    public function capacidades(AmbienteBancario $ambiente): CapacidadesProvedor
    {
        $boleto = ContratosBancoDoBrasil::operacaoExiste('cobrancas', 'incluiBoletoBancarioId');
        $bolepix = ContratosBancoDoBrasil::operacaoExiste('cobrancas', 'gerarPixBoletoId')
            && ContratosBancoDoBrasil::operacaoExiste('cobrancas', 'cancelarPixBoletoId');
        $pixImediato = $this->temCaminhoPix('/cob');
        $pixVencimento = $this->temCaminhoPix('/cobv');
        $devolucao = $this->temCaminhoPix('/pix/{e2eid}/devolucao/{id}');
        return new CapacidadesProvedor($boleto, $bolepix, $pixImediato, $pixVencimento, false, $devolucao, false);
    }

    public function esquemaConfiguracao(): array
    {
        return [
            ['nome' => 'numeroConvenio', 'tipo' => 'texto', 'segredo' => false, 'obrigatorio' => true, 'origem' => 'RequisicaoRegistroBoletos'],
            ['nome' => 'numeroCarteira', 'tipo' => 'texto', 'segredo' => false, 'obrigatorio' => false, 'origem' => 'RequisicaoRegistroBoletos'],
            ['nome' => 'numeroVariacaoCarteira', 'tipo' => 'texto', 'segredo' => false, 'obrigatorio' => false, 'origem' => 'RequisicaoRegistroBoletos'],
            ['nome' => 'client_id', 'tipo' => 'texto', 'segredo' => true, 'obrigatorio' => true, 'origem' => 'oauth2'],
            ['nome' => 'client_secret', 'tipo' => 'texto', 'segredo' => true, 'obrigatorio' => true, 'origem' => 'oauth2'],
            ['nome' => 'gw-dev-app-key', 'tipo' => 'texto', 'segredo' => true, 'obrigatorio' => true, 'origem' => 'securitySchemes.ApiKey'],
            // Só no ambiente de teste: pagador que o sandbox do BB aceita. Produção usa o responsável da parcela.
            ['nome' => 'pagadorTeste', 'tipo' => 'texto', 'segredo' => false, 'obrigatorio' => false, 'origem' => 'educa'],
        ];
    }

    public function validarConfiguracao(array $configuracao): array
    {
        $erros = [];
        foreach (['numeroConvenio', 'client_id', 'client_secret', 'gw-dev-app-key'] as $campo) {
            if (trim((string) ($configuracao[$campo] ?? '')) === '') {
                $erros[] = $campo;
            }
        }
        $teste = preg_replace('/\D+/', '', (string) ($configuracao['pagadorTeste'] ?? '')) ?? '';
        if ($teste !== '' && !in_array(strlen($teste), [11, 14], true)) {
            $erros[] = 'pagadorTeste (CPF com 11 ou CNPJ com 14 dígitos)';
        }
        return $erros;
    }

    public function testarConexao(ContextoIntegracao $contexto, array $configuracao): ResultadoProvedor
    {
        throw new BancarioException('comunicacao_indisponivel', 'Este adaptador não abre HTTP aqui. O token de sandbox sai pelo cliente OAuth. Nenhuma cobrança foi emitida.');
    }

    public function urlDoToken(AmbienteBancario $ambiente): string
    {
        $urls = ContratosBancoDoBrasil::urlsDeToken();
        foreach ($urls as $url) {
            if ($ambiente === AmbienteBancario::Sandbox && $url === ContratosBancoDoBrasil::TOKEN_TESTE) {
                return $url;
            }
            if ($ambiente === AmbienteBancario::Homologacao && str_contains($url, 'oauth.hm.bb.com.br')) {
                return $url;
            }
            if ($ambiente === AmbienteBancario::Producao && $url === ContratosBancoDoBrasil::TOKEN_PRODUCAO) {
                return $url;
            }
        }
        throw new BancarioException('token_ausente', 'O contrato oficial não declara token para este ambiente.');
    }

    public function escopos(AmbienteBancario $ambiente): array
    {
        $doc = ContratosBancoDoBrasil::documento('cobrancas');
        $nome = match ($ambiente) {
            AmbienteBancario::Sandbox => 'OAuth2-Sandbox',
            AmbienteBancario::Homologacao => 'OAuth2-Homologacao',
            AmbienteBancario::Producao => 'OAuth2',
        };
        $escopos = $doc['components']['securitySchemes'][$nome]['flows']['clientCredentials']['scopes'] ?? null;
        if (!is_array($escopos)) {
            throw new BancarioException('escopos_ausentes', 'Escopos não declarados no contrato de cobrança.');
        }
        return array_keys($escopos);
    }

    private function temCaminhoPix(string $caminho): bool
    {
        foreach (ContratosBancoDoBrasil::operacoes('pix') as $op) {
            if ($op['caminho'] === $caminho) {
                return true;
            }
        }
        return false;
    }
}
