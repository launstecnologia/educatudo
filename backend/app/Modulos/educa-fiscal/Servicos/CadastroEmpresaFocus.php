<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Enums\AmbienteFiscal;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Repositorios\EmpresaFiscalRepositorio;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Seguranca\SanitizadorFiscal;

/**
 * Simula o cadastro na Focus e guarda segredo só no cofre.
 * Não emite nota e não grava token devolvido pelo dry_run.
 */
final class CadastroEmpresaFocus
{
    public function __construct(
        private readonly ClienteFocus $cliente,
        private readonly EmpresaFiscalRepositorio $repositorio,
        private readonly CofreFiscal $cofre
    ) {
    }

    /**
     * @param array<string,mixed> $entrada
     * @return array<string,mixed>
     */
    public function simular(string $tenantRef, string $tokenMaster, array $entrada): array
    {
        $unidadeId = isset($entrada['unidade_id']) ? (int) $entrada['unidade_id'] : null;
        unset($entrada['unidade_id']);
        $corpo = CorpoEmpresaFocus::montar($entrada);
        $certificado = null;
        if (isset($corpo['arquivo_certificado_base64'])) {
            $certificado = base64_decode((string) $corpo['arquivo_certificado_base64'], true);
            if ($certificado === false || $certificado === '') {
                throw new FiscalException('certificado_invalido', 'O certificado A1 precisa estar em base64.');
            }
        }
        $resposta = $this->cliente->criarEmpresa($tokenMaster, $corpo, true);
        return $this->repositorio->transacionar(function () use ($tenantRef, $corpo, $resposta, $unidadeId, $certificado): array {
            return $this->persistirSimulacao($tenantRef, $corpo, $resposta, $unidadeId, $certificado);
        });
    }

    /**
     * @param array<string,mixed> $corpo
     * @param array<string,mixed> $resposta
     * @return array<string,mixed>
     */
    private function persistirSimulacao(string $tenantRef, array $corpo, array $resposta, ?int $unidadeId, ?string $certificado): array
    {
        $empresa = $this->repositorio->salvarEmpresa([
            'unidade_id' => $unidadeId !== null && $unidadeId > 0 ? $unidadeId : null,
            'cnpj' => $corpo['cnpj'],
            'razao_social' => $corpo['nome'],
            'endereco_json' => [
                'logradouro' => $corpo['logradouro'] ?? null,
                'numero' => $corpo['numero'] ?? null,
                'complemento' => $corpo['complemento'] ?? null,
                'bairro' => $corpo['bairro'] ?? null,
                'municipio' => $corpo['municipio'] ?? null,
                'uf' => $corpo['uf'] ?? null,
                'cep' => isset($corpo['cep']) ? (string) $corpo['cep'] : null,
            ],
            'inscricao_municipal' => isset($corpo['inscricao_municipal']) ? (string) $corpo['inscricao_municipal'] : null,
            'inscricao_estadual' => isset($corpo['inscricao_estadual']) ? (string) $corpo['inscricao_estadual'] : null,
            'crt' => isset($corpo['regime_tributario']) ? (string) $corpo['regime_tributario'] : null,
        ]);
        $integracao = $this->repositorio->garantirIntegracao((int) $empresa['id'], AmbienteFiscal::Homologacao->value);
        if (isset($corpo['senha_certificado'])) {
            $aad = CofreFiscal::aad($tenantRef, (int) $integracao['id'], AmbienteFiscal::Homologacao->value, 'senha_certificado');
            $this->repositorio->salvarCredencial(
                (int) $integracao['id'],
                'senha_certificado',
                $this->cofre->cifrar((string) $corpo['senha_certificado'], $aad)
            );
        }
        if ($certificado !== null) {
            $this->repositorio->salvarCertificado(
                (int) $empresa['id'],
                hash('sha256', $certificado),
                self::dataValidade($resposta['certificado_valido_ate'] ?? null),
                isset($resposta['certificado_cnpj']) ? 'informado' : null
            );
        }
        $capacidades = [];
        foreach (['habilita_nfe', 'habilita_nfce', 'habilita_nfse', 'habilita_nfsen_producao', 'habilita_nfsen_homologacao'] as $flag) {
            if (array_key_exists($flag, $resposta)) {
                $capacidades[$flag] = (bool) $resposta[$flag];
            }
        }
        $this->repositorio->salvarConfiguracao((int) $empresa['id'], AmbienteFiscal::Homologacao->value, 'cadastro_dry_run', [
            'dry_run' => true,
            'capacidades' => $capacidades,
            'resposta' => SanitizadorFiscal::limpar($resposta),
        ]);
        return [
            'empresa_id' => (int) $empresa['id'],
            'integracao_id' => (int) $integracao['id'],
            'cnpj' => $corpo['cnpj'],
            'dry_run' => true,
            'capacidades' => $capacidades,
        ];
    }

    /** @return array{possui_segredo:bool,key_id:string} */
    public function guardarToken(string $tenantRef, int $integracaoId, string $ambiente, string $token): array
    {
        AmbienteFiscal::deTexto($ambiente);
        $aad = CofreFiscal::aad($tenantRef, $integracaoId, $ambiente, 'token');
        $pacote = $this->cofre->cifrar($token, $aad);
        $this->repositorio->salvarCredencial($integracaoId, 'token', $pacote);
        return $this->cofre->paraResposta($pacote);
    }

    /** @return array<string,mixed> */
    public function testarAcesso(string $token, string $cnpj): array
    {
        $resposta = $this->cliente->testarAcesso($token, $cnpj);
        return SanitizadorFiscal::limpar($resposta);
    }

    private static function dataValidade(mixed $valor): ?string
    {
        if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}:\d{2})?/', $valor, $m)) {
            return null;
        }
        $data = str_replace('T', ' ', $m[0]);
        return strlen($data) === 10 ? $data . ' 00:00:00' : $data;
    }
}
