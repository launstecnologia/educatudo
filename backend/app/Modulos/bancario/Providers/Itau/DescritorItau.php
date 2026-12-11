<?php

namespace App\Modulos\Bancario\Providers\Itau;

use App\Modulos\Bancario\Contracts\ProvedorBancarioInterface;
use App\Modulos\Bancario\DTO\CapacidadesProvedor;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;

/** Campos que a escola informa para o Itaú. Segredos vão para o cofre. */
final class DescritorItau implements ProvedorBancarioInterface
{
    public function codigo(): string
    {
        return 'itau';
    }

    public function capacidades(AmbienteBancario $ambiente): CapacidadesProvedor
    {
        return new CapacidadesProvedor(true, true, false, false, false, false, false);
    }

    public function esquemaConfiguracao(): array
    {
        return [
            ['nome' => 'idBeneficiario', 'tipo' => 'texto', 'segredo' => false, 'obrigatorio' => true, 'origem' => 'beneficiario.id_beneficiario'],
            ['nome' => 'codigoCarteira', 'tipo' => 'texto', 'segredo' => false, 'obrigatorio' => false, 'origem' => 'dado_boleto.codigo_carteira'],
            ['nome' => 'chavePix', 'tipo' => 'texto', 'segredo' => false, 'obrigatorio' => false, 'origem' => 'dados_qrcode.chave'],
            ['nome' => 'client_id', 'tipo' => 'texto', 'segredo' => true, 'obrigatorio' => true, 'origem' => 'oauth2'],
            ['nome' => 'client_secret', 'tipo' => 'texto', 'segredo' => true, 'obrigatorio' => true, 'origem' => 'oauth2'],
            // Produção: o Itaú exige certificado (mTLS). PEM do certificado assinado e da chave privada.
            ['nome' => 'certificado', 'tipo' => 'texto_longo', 'segredo' => true, 'obrigatorio' => false, 'origem' => 'mtls'],
            ['nome' => 'chave_privada', 'tipo' => 'texto_longo', 'segredo' => true, 'obrigatorio' => false, 'origem' => 'mtls'],
            ['nome' => 'pagadorTeste', 'tipo' => 'texto', 'segredo' => false, 'obrigatorio' => false, 'origem' => 'educa'],
        ];
    }

    public function validarConfiguracao(array $configuracao): array
    {
        $erros = [];
        foreach (['idBeneficiario', 'client_id', 'client_secret'] as $campo) {
            if (trim((string) ($configuracao[$campo] ?? '')) === '') {
                $erros[] = $campo;
            }
        }
        $id = preg_replace('/\D+/', '', (string) ($configuracao['idBeneficiario'] ?? '')) ?? '';
        if ($id !== '' && (strlen($id) < 8 || strlen($id) > 15)) {
            $erros[] = 'idBeneficiario (agência, conta e dígito, só números)';
        }
        $teste = preg_replace('/\D+/', '', (string) ($configuracao['pagadorTeste'] ?? '')) ?? '';
        if ($teste !== '' && !in_array(strlen($teste), [11, 14], true)) {
            $erros[] = 'pagadorTeste (CPF com 11 ou CNPJ com 14 dígitos)';
        }
        $cert = trim((string) ($configuracao['certificado'] ?? ''));
        $chave = trim((string) ($configuracao['chave_privada'] ?? ''));
        if (($cert === '') !== ($chave === '')) {
            $erros[] = 'certificado e chave_privada (informe os dois)';
        }
        if ($cert !== '' && !str_contains($cert, 'BEGIN CERTIFICATE')) {
            $erros[] = 'certificado (PEM, começa com -----BEGIN CERTIFICATE-----)';
        }
        if ($chave !== '' && !str_contains($chave, 'PRIVATE KEY')) {
            $erros[] = 'chave_privada (PEM, começa com -----BEGIN PRIVATE KEY-----)';
        }
        return $erros;
    }

    public function testarConexao(ContextoIntegracao $contexto, array $configuracao): ResultadoProvedor
    {
        throw new BancarioException('comunicacao_indisponivel', 'O teste de conexão do Itaú sai pelo provedor de cobrança. Nenhuma cobrança foi emitida.');
    }
}
