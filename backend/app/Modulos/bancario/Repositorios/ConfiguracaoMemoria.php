<?php

namespace App\Modulos\Bancario\Repositorios;

/**
 * Repositório em memória para a regra de configuração, sem banco.
 */
final class ConfiguracaoMemoria implements ConfiguracaoBancariaRepositorio
{
    /** @var array<int,array<string,mixed>> */
    private array $integracoes = [];

    /** @var array<int,array<string,mixed>> */
    private array $contas = [];

    /** @var array<int,array<int,array<string,array<string,mixed>>>> */
    private array $segredos = [];

    /** @var list<array<string,mixed>> */
    private array $rotas = [];

    /** @var list<array<string,mixed>> */
    private array $perfis = [];

    /** @var list<array<string,mixed>> */
    private array $logs = [];

    private int $seq = 1;

    public function transacao(callable $acao): mixed
    {
        return $acao();
    }

    public function suportaUnidade(): bool
    {
        return true;
    }

    public function vincularUnidade(int $integracaoId, int $unidadeId): void
    {
        $contaId = $this->integracoes[$integracaoId]['conta_id'] ?? null;
        if ($contaId !== null) {
            $this->contas[$contaId]['unidade_id'] = $unidadeId;
        }
    }

    public function listarIntegracoes(): array
    {
        $lista = [];
        foreach ($this->integracoes as $id => $integracao) {
            $conta = $this->contas[$integracao['conta_id']] ?? [];
            $lista[] = $integracao + [
                'id' => $id,
                'agencia' => $conta['agencia'] ?? '',
                'numero_conta' => $conta['numero_conta'] ?? '',
                'documento_beneficiario' => $conta['documento_beneficiario'] ?? '',
                'metadados' => $conta['metadados'] ?? null,
                'unidade_id' => $conta['unidade_id'] ?? null,
                'tipo_conta' => $conta['tipo_conta'] ?? 'corrente',
                'finalidade' => $conta['finalidade'] ?? null,
            ];
        }
        return array_reverse($lista);
    }

    public function obterIntegracao(int $id): ?array
    {
        if (!isset($this->integracoes[$id])) {
            return null;
        }
        $conta = $this->contas[$this->integracoes[$id]['conta_id']] ?? [];
        return $this->integracoes[$id] + [
            'id' => $id,
            'agencia' => $conta['agencia'] ?? '',
            'digito_agencia' => $conta['digito_agencia'] ?? null,
            'numero_conta' => $conta['numero_conta'] ?? '',
            'digito_conta' => $conta['digito_conta'] ?? null,
            'documento_beneficiario' => $conta['documento_beneficiario'] ?? '',
            'metadados' => $conta['metadados'] ?? null,
            'unidade_id' => $conta['unidade_id'] ?? null,
            'tipo_conta' => $conta['tipo_conta'] ?? 'corrente',
            'finalidade' => $conta['finalidade'] ?? null,
        ];
    }

    public function propositosComSegredo(int $integracaoId): array
    {
        $nomes = [];
        foreach ($this->lerSegredos($integracaoId) as $pacote) {
            $nomes[] = (string) $pacote['proposito'];
        }
        return $nomes;
    }

    public function inserirIntegracao(array $conta, array $integracao): int
    {
        $contaId = $this->seq++;
        $this->contas[$contaId] = $conta;
        $id = $this->seq++;
        $this->integracoes[$id] = $integracao + [
            'conta_id' => $contaId,
            'versao_credencial' => 1,
            'status' => 'rascunho',
            'ultima_conexao_em' => null,
            'ultimo_sucesso_em' => null,
            'ultimo_erro_em' => null,
        ];
        return $id;
    }

    public function atualizarIntegracao(int $id, array $conta, array $integracao): void
    {
        $contaId = $this->integracoes[$id]['conta_id'];
        $this->contas[$contaId] = $conta + $this->contas[$contaId];
        $this->integracoes[$id] = $integracao + $this->integracoes[$id];
    }

    public function gravarSegredos(int $integracaoId, int $versao, array $pacotes): void
    {
        foreach ($pacotes as $proposito => $pacote) {
            $this->segredos[$integracaoId][$versao][$proposito] = $pacote + ['proposito' => $proposito];
        }
        $this->integracoes[$integracaoId]['versao_credencial'] = $versao;
    }

    public function lerSegredos(int $integracaoId): array
    {
        $unidos = [];
        foreach ($this->segredos[$integracaoId] ?? [] as $versao => $pacotes) {
            foreach ($pacotes as $proposito => $pacote) {
                $unidos[$proposito] = $pacote + ['versao' => $versao];
            }
        }
        return array_values($unidos);
    }

    public function atualizarStatus(int $id, string $status, string $marco): void
    {
        $this->integracoes[$id]['status'] = $status;
        if ($marco !== 'status') {
            $this->integracoes[$id][$marco] = '2026-12-04 12:00:00';
        }
    }

    public function listarRotas(): array
    {
        return $this->rotas;
    }

    public function salvarRota(array $dados): int
    {
        $id = $this->seq++;
        $this->rotas[] = $dados + ['id' => $id, 'ativo' => 1];
        return $id;
    }

    public function definirRotaAtiva(int $id, bool $ativo): ?array
    {
        foreach ($this->rotas as $i => $rota) {
            if ((int) $rota['id'] === $id) {
                $this->rotas[$i]['ativo'] = $ativo ? 1 : 0;
                return $this->rotas[$i];
            }
        }
        return null;
    }

    public function listarPerfis(): array
    {
        return $this->perfis;
    }

    public function salvarPerfil(array $dados): int
    {
        $id = $this->seq++;
        $this->perfis[] = $dados + ['id' => $id];
        return $id;
    }

    public function listarLogs(int $limite): array
    {
        return array_slice(array_reverse($this->logs), 0, $limite);
    }

    public function registrarLog(?int $integracaoId, ?string $ambiente, string $ator, string $acao, string $resultado, string $detalhe): void
    {
        $this->logs[] = [
            'integracao_id' => $integracaoId,
            'ambiente' => $ambiente,
            'ator' => $ator,
            'acao' => $acao,
            'resultado' => $resultado,
            'detalhe' => $detalhe,
        ];
    }

}
