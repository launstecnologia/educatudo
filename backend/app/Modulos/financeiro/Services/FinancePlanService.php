<?php

namespace App\Modulos\Financeiro\Services;


use App\Modulos\Financeiro\Models\FinancePlan;
use App\Modulos\Financeiro\Models\FinanceContractItem;
use App\Modulos\Financeiro\Models\FinanceConfig;
use App\Core\Database;
class FinancePlanService
{
    private FinancePlan $planModel;
    private FinanceContractItem $itemModel;
    private FinanceConfig $configModel;

    public function __construct(?Database $db = null)
    {
        $this->planModel  = new FinancePlan($db);
        $this->itemModel  = new FinanceContractItem($db);
        $this->configModel = new FinanceConfig($db);
    }

    public function all(?int $anoLetivoId = null, bool $apenasAtivos = true): array
    {
        $plans = $this->planModel->all($anoLetivoId, $apenasAtivos);
        foreach ($plans as &$plan) {
            $plan['items']      = $this->planModel->getItems((int)$plan['id']);
            $plan['total_plan'] = array_sum(array_column($plan['items'], 'valor_base'));
        }
        return $plans;
    }

    public function findById(int $id): ?array
    {
        $plan = $this->planModel->findById($id);
        if (!$plan) return null;
        $plan['items']      = $this->planModel->getItems($id);
        $plan['total_plan'] = array_sum(array_column($plan['items'], 'valor_base'));
        return $plan;
    }

    public function create(array $data): int
    {
        return $this->planModel->create($data);
    }

    public function update(int $id, array $data): bool
    {
        return $this->planModel->update($id, $data);
    }

    public function cobrancaDoPlano(int $planId): ?array
    {
        $itens = $this->planModel->getItems($planId);
        foreach ($itens as $item) {
            if (($item['categoria'] ?? '') === 'mensalidade') {
                return $item;
            }
        }
        return $itens[0] ?? null;
    }

    public function salvarCobranca(int $planId, array $data): void
    {
        $plan = $this->planModel->findById($planId);
        if (!$plan) {
            return;
        }
        if (trim((string) ($data['descricao'] ?? '')) === '') {
            $data['descricao'] = (string) ($plan['nome'] ?? 'Mensalidade');
        }
        $data['categoria'] = 'mensalidade';
        $atual = $this->cobrancaDoPlano($planId);
        if ($atual) {
            $this->updateItem($planId, (int) $atual['id'], $data);
            return;
        }
        $this->addItem($planId, $data);
    }

    public function addItem(int $planId, array $data): int
    {
        $data['unidade_id'] = (int)($data['unidade_id'] ?? 0) ?: null;
        return $this->planModel->addItem($planId, $data);
    }

    public function findItem(int $planId, int $itemId): ?array
    {
        return $this->planModel->findItem($planId, $itemId);
    }

    public function updateItem(int $planId, int $itemId, array $data): bool
    {
        $data['unidade_id'] = (int) ($data['unidade_id'] ?? 0) ?: null;
        return $this->planModel->updateItem($planId, $itemId, $data);
    }

    public function removeItem(int $planId, int $itemId): bool
    {
        return $this->planModel->removeItem($planId, $itemId);
    }

    public function toggle(int $planId): void
    {
        $this->planModel->toggle($planId);
    }

    public function delete(int $planId): void
    {
        $this->planModel->delete($planId);
    }

    /**
     * Clona planos de um ano letivo para outro, aplicando reajuste percentual nos valores.
     *
     * @return array{clonados:int,pulados:int}
     */
    public function clonarParaAno(int $anoOrigemId, int $anoDestinoId, float $pctReajuste = 0.0): array
    {
        if ($anoOrigemId <= 0 || $anoDestinoId <= 0 || $anoOrigemId === $anoDestinoId) {
            throw new \InvalidArgumentException('Informe anos letivos de origem e destino diferentes.');
        }
        $db = Database::getInstance();
        $origem = $db->fetch('SELECT id, ano FROM ano_letivo WHERE id = ?', [$anoOrigemId]);
        $destino = $db->fetch('SELECT id, ano FROM ano_letivo WHERE id = ?', [$anoDestinoId]);
        if (!$origem || !$destino) {
            throw new \InvalidArgumentException('Ano letivo inválido.');
        }

        $temOrigemCol = (bool) $db->fetch('SHOW COLUMNS FROM finance_plans LIKE ?', ['plano_origem_id']);
        $planos = $this->planModel->all($anoOrigemId, false);
        $fator = 1 + ($pctReajuste / 100);
        $clonados = 0;
        $pulados = 0;

        foreach ($planos as $plano) {
            $origemId = (int) $plano['id'];
            if ($temOrigemCol) {
                $ja = $db->fetch(
                    'SELECT id FROM finance_plans WHERE plano_origem_id = ? AND ano_letivo_id = ? LIMIT 1',
                    [$origemId, $anoDestinoId]
                );
                if ($ja) {
                    $pulados++;
                    continue;
                }
            }

            $nome = trim((string) ($plano['nome'] ?? 'Plano'));
            $anoDest = (string) ($destino['ano'] ?? '');
            if ($anoDest !== '' && !str_contains($nome, $anoDest)) {
                $nome = $nome . ' ' . $anoDest;
            }

            $dadosNovo = [
                'nome' => $nome,
                'descricao' => $plano['descricao'] ?? null,
                'ano_letivo_id' => $anoDestinoId,
                'curso_id' => (int) ($plano['curso_id'] ?? 0) ?: null,
                'serie_id' => (int) ($plano['serie_id'] ?? 0) ?: null,
                'ativo' => 1,
            ];
            $temCursoCol = $this->planModel->temColunaCursoId();
            if ($temOrigemCol) {
                if ($temCursoCol) {
                    $db->insert(
                        'INSERT INTO finance_plans (nome, descricao, ano_letivo_id, curso_id, serie_id, plano_origem_id, ativo)
                         VALUES (?,?,?,?,?,?,?)',
                        [
                            $dadosNovo['nome'],
                            $dadosNovo['descricao'],
                            $dadosNovo['ano_letivo_id'],
                            $dadosNovo['curso_id'],
                            $dadosNovo['serie_id'],
                            $origemId,
                            1,
                        ]
                    );
                } else {
                    $db->insert(
                        'INSERT INTO finance_plans (nome, descricao, ano_letivo_id, serie_id, plano_origem_id, ativo)
                         VALUES (?,?,?,?,?,?)',
                        [
                            $dadosNovo['nome'],
                            $dadosNovo['descricao'],
                            $dadosNovo['ano_letivo_id'],
                            $dadosNovo['serie_id'],
                            $origemId,
                            1,
                        ]
                    );
                }
            } else {
                $novoIdTmp = $this->planModel->create($dadosNovo);
                $this->copiarItens($origemId, $novoIdTmp, $fator);
                $clonados++;
                continue;
            }
            $novoId = (int) $db->lastInsertId();
            $this->copiarItens($origemId, $novoId, $fator);
            $clonados++;
        }

        return ['clonados' => $clonados, 'pulados' => $pulados];
    }

    private function copiarItens(int $planoOrigemId, int $planoDestinoId, float $fator): void
    {
        $itens = $this->planModel->getItems($planoOrigemId);
        foreach ($itens as $item) {
            $valor = round((float) ($item['valor_base'] ?? 0) * $fator, 2);
            $valorEntrada = null;
            if (isset($item['valor_entrada']) && $item['valor_entrada'] !== null && $item['valor_entrada'] !== '') {
                $valorEntrada = round((float) $item['valor_entrada'] * $fator, 2);
            }
            $this->planModel->addItem($planoDestinoId, [
                'categoria' => $item['categoria'] ?? 'mensalidade',
                'descricao' => $item['descricao'] ?? '',
                'valor_base' => $valor,
                'valor_entrada' => $valorEntrada,
                'entrada_num_parcelas' => $item['entrada_num_parcelas'] ?? null,
                'entrada_mes_inicio' => $item['entrada_mes_inicio'] ?? null,
                'entrada_mes_fim' => $item['entrada_mes_fim'] ?? null,
                'entrada_meses' => $item['entrada_meses'] ?? null,
                'num_parcelas' => (int) ($item['num_parcelas'] ?? 1),
                'mes_inicio' => (int) ($item['mes_inicio'] ?? 1),
                'mes_fim' => $item['mes_fim'] ?? null,
                'ano_cobranca' => $item['ano_cobranca'] ?? 'ano_letivo',
                'permite_desconto' => array_key_exists('permite_desconto', $item)
                    ? (!empty($item['permite_desconto']) ? 1 : 0)
                    : 1,
                'dia_vencimento' => $item['dia_vencimento'] ?? null,
                'fornecedor_externo' => $item['fornecedor_externo'] ?? 0,
                'nome_instituicao' => $item['nome_instituicao'] ?? null,
                'unidade_id' => $item['unidade_id'] ?? null,
                'ordem' => (int) ($item['ordem'] ?? 0),
            ]);
        }
    }

    /**
     * Gera os finance_contract_items copiando os itens do plano para o contrato.
     * Aplica desconto percentual se fornecido.
     */
    public function aplicarPlanoNoContrato(int $planId, int $contractId, float $pctDesconto = 0.0): void
    {
        $items = $this->planModel->getItems($planId);
        $cfg   = $this->configModel->get();
        $diaVencPadrao = (int)($cfg['dia_vencimento_padrao'] ?? 10);

        foreach ($items as $item) {
            $valorBase   = (float)$item['valor_base'];
            $desconto    = $pctDesconto > 0 ? round($valorBase * $pctDesconto / 100, 2) : 0.0;

            $this->itemModel->create($contractId, [
                'plan_item_id'      => $item['id'],
                'categoria'         => $item['categoria'],
                'descricao'         => $item['descricao'],
                'valor_unitario'    => $valorBase,
                'quantidade'        => 1,
                'valor_desconto'    => $desconto,
                'num_parcelas'      => $item['num_parcelas'],
                'mes_inicio'        => $item['mes_inicio'],
                'mes_fim'           => $item['mes_fim'],
                'dia_vencimento'    => $item['dia_vencimento'] ?? $diaVencPadrao,
                'fornecedor_externo'=> $item['fornecedor_externo'],
                'nome_instituicao'  => $item['nome_instituicao'],
            ]);
        }
    }
}

if (!class_exists('FinancePlanService', false) && class_exists(__NAMESPACE__ . '\\FinancePlanService', false)) {
    class_alias(__NAMESPACE__ . '\\FinancePlanService', 'FinancePlanService');
}
