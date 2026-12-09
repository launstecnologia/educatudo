<?php

namespace App\Modulos\Cnab\Bb\Services;

use App\Modulos\Cnab\Bb\Adaptadores\AdaptadorCnab240Bb;
use App\Modulos\Cnab\Bb\Models\CnabCarteira;
use App\Modulos\Cnab\Bb\Models\CnabSequencia;

class CnabCarteiraService
{
    private CnabCarteira $carteiras;
    private CnabSequencia $sequencias;
    private AdaptadorCnab240Bb $adaptador;
    private ?CnabBeneficiarioService $beneficiarios;

    public function __construct(
        ?CnabCarteira $carteiras = null,
        ?CnabSequencia $sequencias = null,
        ?AdaptadorCnab240Bb $adaptador = null,
        ?CnabBeneficiarioService $beneficiarios = null
    ) {
        $this->carteiras = $carteiras ?? new CnabCarteira();
        $this->sequencias = $sequencias ?? new CnabSequencia();
        $this->adaptador = $adaptador ?? new AdaptadorCnab240Bb();
        $this->beneficiarios = $beneficiarios;
    }

    private function beneficiarios(): CnabBeneficiarioService
    {
        return $this->beneficiarios ??= new CnabBeneficiarioService();
    }

    /** @return list<array<string,mixed>> */
    public function unidades(): array
    {
        return $this->beneficiarios()->unidades();
    }

    public function suportaUnidade(): bool
    {
        return $this->pronto() && $this->carteiras->suportaUnidade();
    }

    public function pronto(): bool
    {
        return $this->carteiras->tabelaExiste();
    }

    /** @return array{carteiras:list<array<string,mixed>>,homologadas:int,capacidades:array<string,bool>} */
    public function resumo(): array
    {
        $lista = $this->pronto() ? $this->carteiras->listar() : [];
        return [
            'carteiras' => $lista,
            'homologadas' => $this->pronto() ? $this->carteiras->contarHomologadas() : 0,
            'capacidades' => $this->adaptador->capacidades(),
        ];
    }

    /** @return list<array<string,mixed>> */
    public function listar(): array
    {
        return $this->pronto() ? $this->carteiras->listar() : [];
    }

    public function buscar(int $id): ?array
    {
        if (!$this->pronto() || $id <= 0) {
            return null;
        }
        $carteira = $this->carteiras->buscarPorId($id);
        if ($carteira === null) {
            return null;
        }
        $carteira['sequencia'] = $this->sequencias->buscar($id);
        return $carteira;
    }

    /**
     * @param array<string,mixed> $post
     * @return array{id:int,erros:list<string>}
     */
    public function salvar(array $post, ?int $atorId): array
    {
        if (!$this->suportaUnidade()) {
            return ['id' => (int) ($post['id'] ?? 0), 'erros' => [
                'Rode a migration 2026_12_06_bancario_contas_unidade antes de salvar carteiras: o beneficiário agora vem do cadastro de unidades.',
            ]];
        }
        $dados = $this->normalizar($post);
        $erros = [];
        $unidade = $dados['unidade_id'] > 0 ? $this->beneficiarios()->resolverUnidade($dados['unidade_id']) : null;
        if ($unidade === null || empty($unidade['ativo'])) {
            $erros[] = 'Escolha uma unidade ativa: o beneficiário da carteira é a unidade vinculada.';
        }
        $comBeneficiario = $this->beneficiarios()->aplicar($dados);
        if ($unidade !== null) {
            $erros = array_merge($erros, $this->adaptador->validarConfiguracao($comBeneficiario));
        }
        if (trim((string) $dados['nome']) === '') {
            $erros[] = 'Campo obrigatório ausente: nome';
        }
        $contaUnidade = $this->beneficiarios()->unidadeDaContaBancaria((int) $dados['bancario_conta_id']);
        if ($contaUnidade !== null && $unidade !== null
            && !$this->beneficiarios()->mesmaPessoaJuridica($contaUnidade, (int) $dados['unidade_id'])) {
            $erros[] = 'A conta bancária vinculada pertence a outra unidade (outro CNPJ).';
        }
        $status = (string) $dados['status'];
        if (!in_array($status, ['rascunho', 'em_homologacao', 'homologada', 'suspensa'], true)) {
            $erros[] = 'Status inválido.';
        }

        $id = (int) ($post['id'] ?? 0);
        $existente = null;
        if ($id > 0) {
            $existente = $this->carteiras->buscarPorId($id);
            if ($existente === null) {
                return ['id' => 0, 'erros' => ['Carteira não encontrada.']];
            }
        }

        $documentoLegado = \App\Modulos\Cnab\Bb\Util\CnabDigito::normalizarDocumento((string) ($existente['documento_beneficiario'] ?? ''));
        if ($existente !== null && empty($existente['unidade_id']) && $documentoLegado !== ''
            && $unidade !== null && $documentoLegado !== $unidade['documento'] && empty($post['confirmar_divergencia'])) {
            $erros[] = 'O CNPJ gravado nesta carteira é diferente do CNPJ da unidade escolhida. Marque a confirmação para vincular mesmo assim.';
        }

        $statusAnterior = (string) ($existente['status'] ?? '');
        if ($status === 'homologada' && $statusAnterior !== 'homologada') {
            $erros[] = 'Status homologada só pode ser definido pelo fluxo de homologação (F8).';
        }
        if ($erros !== []) {
            return ['id' => $id, 'erros' => $erros];
        }

        $dados['snapshot_config'] = [
            'codigo_banco' => $dados['codigo_banco'],
            'convenio' => $dados['convenio'],
            'carteira_cobranca' => $dados['carteira_cobranca'],
            'variacao' => $dados['variacao'],
            'modalidade' => $dados['modalidade'],
            'versao_layout' => $dados['versao_layout'],
            'gravado_em' => date('c'),
        ];

        $padrao = !empty($dados['padrao']);

        if ($id > 0) {
            if ($statusAnterior === 'homologada') {
                $material = $this->alteracaoMaterial($this->beneficiarios()->aplicar($existente), $comBeneficiario);
                if ($material) {
                    $dados['status'] = 'em_homologacao';
                } else {
                    $dados['status'] = 'homologada';
                }
            }
            $dados['atualizado_por'] = $atorId;
            if ($padrao) {
                $this->carteiras->limparPadraoExceto($id);
            }
            $this->carteiras->atualizar($id, $dados);
        } else {
            $dados['criado_por'] = $atorId;
            if ($padrao) {
                $this->carteiras->limparPadraoExceto(null);
            }
            $id = $this->carteiras->criar($dados);
        }

        $this->sequencias->definirIniciais(
            $id,
            (int) ($post['proxima_remessa'] ?? 1),
            (int) ($post['proximo_nosso_numero'] ?? 1)
        );

        return ['id' => $id, 'erros' => []];
    }

    /** @param array<string,mixed> $post @return array<string,mixed> */
    private function normalizar(array $post): array
    {
        $somenteDigitos = static function ($v): string {
            return preg_replace('/\D+/', '', (string) $v) ?? '';
        };

        return [
            'nome' => trim((string) ($post['nome'] ?? '')),
            'codigo_banco' => AdaptadorCnab240Bb::CODIGO_BANCO,
            'unidade_id' => (int) ($post['unidade_id'] ?? 0),
            'documento_beneficiario' => null,
            'nome_beneficiario' => null,
            'agencia' => $somenteDigitos($post['agencia'] ?? ''),
            'digito_agencia' => trim((string) ($post['digito_agencia'] ?? '')),
            'numero_conta' => $somenteDigitos($post['numero_conta'] ?? ''),
            'digito_conta' => trim((string) ($post['digito_conta'] ?? '')),
            'convenio' => $somenteDigitos($post['convenio'] ?? ''),
            'carteira_cobranca' => trim((string) ($post['carteira_cobranca'] ?? '')),
            'variacao' => trim((string) ($post['variacao'] ?? '')),
            'modalidade' => trim((string) ($post['modalidade'] ?? '')),
            'versao_layout' => trim((string) ($post['versao_layout'] ?? 'cnab240')) ?: 'cnab240',
            'codigo_emissao' => trim((string) ($post['codigo_emissao'] ?? '')),
            'codigo_distribuicao' => trim((string) ($post['codigo_distribuicao'] ?? '')),
            'ambiente_operacional' => in_array(($post['ambiente_operacional'] ?? ''), ['homologacao', 'producao'], true)
                ? (string) $post['ambiente_operacional']
                : 'homologacao',
            'status' => (string) ($post['status'] ?? 'rascunho'),
            'padrao' => !empty($post['padrao']),
            'ativo' => !empty($post['ativo']),
            'bancario_conta_id' => (int) ($post['bancario_conta_id'] ?? 0),
        ];
    }

    /** @param array<string,mixed> $antes @param array<string,mixed> $depois */
    private function alteracaoMaterial(array $antes, array $depois): bool
    {
        foreach (['documento_beneficiario', 'convenio', 'carteira_cobranca', 'variacao', 'modalidade', 'versao_layout', 'agencia', 'numero_conta'] as $campo) {
            if ((string) ($antes[$campo] ?? '') !== (string) ($depois[$campo] ?? '')) {
                return true;
            }
        }
        return false;
    }
}
