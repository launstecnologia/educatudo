<?php

namespace App\Modulos\EducaFiscal\Repositorios;

final class EmpresaFiscalMemoria implements EmpresaFiscalRepositorio
{
    /** @var array<int,array<string,mixed>> */
    public array $empresas = [];

    /** @var array<int,array<string,mixed>> */
    public array $integracoes = [];

    /** @var array<int,array<string,mixed>> */
    public array $credenciais = [];

    /** @var array<int,array<string,mixed>> */
    public array $certificados = [];

    /** @var array<int,array<string,mixed>> */
    public array $configuracoes = [];

    private int $seq = 1;

    public function salvarEmpresa(array $empresa): array
    {
        foreach ($this->empresas as $existente) {
            if ($existente['cnpj'] === $empresa['cnpj']) {
                return $existente;
            }
        }
        $id = $this->seq++;
        $empresa['id'] = $id;
        $this->empresas[$id] = $empresa;
        return $empresa;
    }

    public function garantirIntegracao(int $empresaId, string $ambiente): array
    {
        foreach ($this->integracoes as $integracao) {
            if ((int) $integracao['empresa_id'] === $empresaId
                && $integracao['provedor'] === 'focus_nfe'
                && $integracao['ambiente'] === $ambiente) {
                return $integracao;
            }
        }
        $id = $this->seq++;
        $integracao = [
            'id' => $id,
            'empresa_id' => $empresaId,
            'provedor' => 'focus_nfe',
            'ambiente' => $ambiente,
            'habilitada' => 0,
            'provedor_empresa_id' => null,
        ];
        $this->integracoes[$id] = $integracao;
        return $integracao;
    }

    public function salvarCredencial(int $integracaoId, string $proposito, array $pacote): void
    {
        $this->credenciais[] = [
            'integracao_id' => $integracaoId,
            'proposito' => $proposito,
            'pacote' => $pacote,
        ];
    }

    public function salvarCertificado(int $empresaId, string $fingerprint, ?string $validoAte, ?string $statusProvedor): void
    {
        $this->certificados[] = [
            'empresa_id' => $empresaId,
            'fingerprint' => $fingerprint,
            'valido_ate' => $validoAte,
            'status_provedor' => $statusProvedor,
        ];
    }

    public function salvarConfiguracao(int $empresaId, string $ambiente, string $tipo, array $config): void
    {
        $this->configuracoes[] = [
            'empresa_id' => $empresaId,
            'ambiente' => $ambiente,
            'tipo' => $tipo,
            'config' => $config,
        ];
    }

    public function transacionar(callable $acao): mixed
    {
        return $acao();
    }
}
