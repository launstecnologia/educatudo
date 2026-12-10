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

    public function empresaPorCnpj(string $cnpj): ?array
    {
        foreach ($this->empresas as $empresa) {
            if ($empresa['cnpj'] === $cnpj) {
                return $empresa;
            }
        }
        return null;
    }

    public function atualizarDadosEmpresa(int $empresaId, array $dados): void
    {
        if (isset($this->empresas[$empresaId])) {
            $this->empresas[$empresaId] = array_merge($this->empresas[$empresaId], $dados);
        }
    }

    public function vincularProvedor(int $integracaoId, string $provedorEmpresaId): void
    {
        if (isset($this->integracoes[$integracaoId])) {
            $this->integracoes[$integracaoId]['provedor_empresa_id'] = $provedorEmpresaId;
            $this->integracoes[$integracaoId]['habilitada'] = 1;
        }
    }

    public function resumoEmpresas(): array
    {
        $saida = [];
        foreach ($this->empresas as $empresa) {
            $id = (int) $empresa['id'];
            $integracoes = [];
            foreach ($this->integracoes as $i) {
                if ((int) $i['empresa_id'] !== $id) {
                    continue;
                }
                $temToken = false;
                foreach ($this->credenciais as $c) {
                    $temToken = $temToken || ((int) $c['integracao_id'] === (int) $i['id'] && $c['proposito'] === 'token');
                }
                $integracoes[] = $i + ['tem_token' => $temToken ? 1 : 0];
            }
            $cert = null;
            foreach ($this->certificados as $c) {
                if ((int) $c['empresa_id'] === $id) {
                    $cert = $c;
                }
            }
            $cad = null;
            foreach ($this->configuracoes as $c) {
                if ((int) $c['empresa_id'] === $id && $c['tipo'] === 'cadastro_focus') {
                    $cad = ['config' => $c['config'], 'em' => null];
                }
            }
            $saida[] = $empresa + ['integracoes' => $integracoes, 'certificado' => $cert, 'cadastro' => $cad, 'endereco' => $empresa['endereco_json'] ?? []];
        }
        return $saida;
    }
}
