<?php

namespace App\Modulos\Financeiro\Controllers;


use App\Modulos\Financeiro\Models\FinanceContract;
use App\Modulos\Financeiro\Models\FinanceInstallment;
use App\Modulos\Financeiro\Models\FinanceConfig;
use App\Modulos\Financeiro\Models\FinanceLedger;
use App\Modulos\Financeiro\Services\FinanceContractService;
use App\Modulos\Financeiro\Services\FinanceBoletoService;
use App\Modulos\Financeiro\Services\FinanceBillingService;
use App\Modulos\Financeiro\Services\FinanceLedgerService;
use App\Modulos\Financeiro\Services\FinancePlanService;

if (!class_exists(__NAMESPACE__ . '\\FinanceController', false)) {
class FinanceController extends \App\Controllers\Admin\AdminBaseController
{
    private FinanceContract $contracts;
    private FinanceInstallment $installments;
    private FinanceContractService $svc;
    private FinanceBoletoService $boleto;
    private FinanceBillingService $billing;
    private FinanceLedgerService $ledgerSvc;
    private FinancePlanService $planSvc;
    private FinanceConfig $configModel;

    public function __construct()
    {
        parent::__construct();
        $this->contracts    = new FinanceContract($this->db);
        $this->installments = new FinanceInstallment($this->db);
        $this->svc          = new FinanceContractService($this->db);
        $this->boleto       = new FinanceBoletoService($this->db);
        $this->billing      = new FinanceBillingService($this->db);
        $this->ledgerSvc    = new FinanceLedgerService($this->db);
        $this->planSvc      = new FinancePlanService($this->db);
        $this->configModel  = new FinanceConfig($this->db);
    }

    private function schemaGuard(): bool
    {
        if (!$this->contracts->schemaReady()) {
            $this->viewWithLayout('admin', 'admin/finance/not_ready', [
                'title'        => 'Financeiro',
                'page_title'   => 'Financeiro Escolar',
                'user'         => $this->auth->getUser(),
                'current_page' => 'finance',
            ]);
            return false;
        }
        return true;
    }

    // ── Dashboard ────────────────────────────────────────────────────────────

    public function dashboard(): void
    {
        if (!$this->schemaGuard()) return;

        $user        = $this->auth->getUser();
        $anoLetivoId = (int)($_GET['ano_letivo_id'] ?? 0);

        $kpis        = $this->installments->kpis($anoLetivoId ?: null);
        $vencendo    = $this->installments->list(['status' => 'pendente', 'vencimento_ate' => date('Y-m-d', strtotime('+7 days'))], 10);
        $vencidas    = $this->installments->list(['status' => 'vencido'], 10);
        $contratos   = $this->contracts->countsByStatus();
        $anosLetivos = $this->db->fetchAll("SELECT id, ano FROM ano_letivo ORDER BY ano DESC") ?: [];

        // Taxa de inadimplência
        $total = (int)($kpis['qtd_total'] ?? 0);
        $txInad = $total > 0
            ? round(((int)($kpis['qtd_vencidas'] ?? 0) / $total) * 100, 1)
            : 0;

        $this->viewWithLayout('admin', 'admin/finance/dashboard', [
            'title'        => 'Financeiro — EducaTudo',
            'page_title'   => 'Financeiro Escolar',
            'user'         => $user,
            'current_page' => 'finance',
            'kpis'         => $kpis,
            'tx_inadimplencia' => $txInad,
            'vencendo'     => $vencendo,
            'vencidas'     => $vencidas,
            'contratos'    => $contratos,
            'anos_letivos' => $anosLetivos,
            'ano_letivo_id'=> $anoLetivoId,
            'csrf_token'   => $this->generateCsrfToken(),
        ]);
    }

    // ── Listagem de contratos ────────────────────────────────────────────────

    public function contractIndex(): void
    {
        if (!$this->schemaGuard()) return;

        $filters = [
            'status'        => $_GET['status'] ?? '',
            'ano_letivo_id' => $_GET['ano_letivo_id'] ?? '',
            'q'             => $_GET['q'] ?? '',
        ];
        $page    = max(1, (int)($_GET['page'] ?? 1));
        $limit   = 30;
        $offset  = ($page - 1) * $limit;

        $list    = $this->contracts->list($filters, $limit, $offset);
        $total   = $this->contracts->count($filters);
        $anos    = $this->db->fetchAll("SELECT id, ano FROM ano_letivo ORDER BY ano DESC") ?: [];

        $this->viewWithLayout('admin', 'admin/finance/contracts/index', [
            'title'        => 'Contratos Financeiros',
            'page_title'   => 'Contratos',
            'user'         => $this->auth->getUser(),
            'current_page' => 'finance',
            'contracts'    => $list,
            'total'        => $total,
            'page'         => $page,
            'limit'        => $limit,
            'filters'      => $filters,
            'anos_letivos' => $anos,
            'csrf_token'   => $this->generateCsrfToken(),
        ]);
    }

    // ── Criar contrato (GET) ─────────────────────────────────────────────────

    public function contractCreate(): void
    {
        if (!$this->schemaGuard()) return;

        $alunoId      = (int)($_GET['aluno_id'] ?? 0);
        $enrollmentId = (int)($_GET['enrollment_id'] ?? 0);
        $anoLetivoId  = (int)($_GET['ano_letivo_id'] ?? 0);

        $prefill = $alunoId ? $this->svc->prefillFromAluno($alunoId) : [];

        // Se veio da matrícula, usa os dados da query string como fallback
        if ($enrollmentId && empty($prefill['responsavel'])) {
            $prefill['responsavel'] = [
                'nome'     => $_GET['resp_nome']    ?? '',
                'email'    => $_GET['resp_email']   ?? '',
                'telefone' => $_GET['resp_telefone'] ?? '',
            ];
        }

        // Detecta irmãos usando o ano letivo da matrícula
        $anoLetivoRef = (int)($prefill['ano_letivo']['id'] ?? $anoLetivoId);
        $irmaos = $alunoId && $anoLetivoRef
            ? $this->svc->detectarIrmaos($alunoId, $anoLetivoRef)
            : [];

        $anos      = $this->db->fetchAll("SELECT id, ano FROM ano_letivo ORDER BY ano DESC") ?: [];
        $turmas    = $this->db->fetchAll("SELECT id, nome, serie FROM turmas WHERE ativo = 1 ORDER BY nome") ?: [];
        $discRules = $this->db->fetchAll("SELECT * FROM finance_discount_rules WHERE ativo = 1 ORDER BY tipo, nome") ?: [];
        $cfg       = $this->configModel->get();

        // Planos disponíveis para o ano letivo
        $plans = [];
        try {
            $plans = $this->db->fetchAll(
                "SELECT fp.*, al.ano AS ano_letivo_nome FROM finance_plans fp
                 LEFT JOIN ano_letivo al ON al.id = fp.ano_letivo_id
                 WHERE fp.ativo = 1" . ($anoLetivoRef ? " AND fp.ano_letivo_id = {$anoLetivoRef}" : '') . "
                 ORDER BY fp.nome"
            ) ?: [];
            foreach ($plans as &$p) {
                $p['items'] = $this->db->fetchAll(
                    "SELECT * FROM finance_plan_items WHERE plan_id = ? ORDER BY ordem", [$p['id']]
                ) ?: [];
                $p['total'] = array_sum(array_column($p['items'], 'valor_base'));
            }
        } catch (\Throwable $e) {}

        $this->viewWithLayout('admin', 'admin/finance/contracts/create', $this->comFlash([
            'title'          => 'Novo Contrato Financeiro',
            'page_title'     => 'Novo Contrato',
            'user'           => $this->auth->getUser(),
            'current_page'   => 'finance_contracts',
            'prefill'        => $prefill,
            'irmaos'         => $irmaos,
            'anos_letivos'   => $anos,
            'turmas'         => $turmas,
            'discount_rules' => $discRules,
            'plans'          => $plans,
            'config'         => $cfg,
            'aluno_id'       => $alunoId,
            'enrollment_id'  => $enrollmentId,
            'ano_letivo_id'  => $anoLetivoRef,
            'csrf_token'     => $this->generateCsrfToken(),
        ]));
    }

    /**
     * Prefill JSON ao selecionar aluno na tela de novo contrato.
     */
    public function contractPrefill(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $alunoId = (int) ($_GET['aluno_id'] ?? 0);
        if ($alunoId <= 0) {
            echo json_encode(['success' => false, 'error' => 'Aluno inválido.']);
            return;
        }

        $prefill = $this->svc->prefillFromAluno($alunoId);
        if (empty($prefill['aluno'])) {
            echo json_encode(['success' => false, 'error' => 'Aluno não encontrado.']);
            return;
        }

        $anoLetivoId = (int) ($_GET['ano_letivo_id'] ?? ($prefill['ano_letivo']['id'] ?? 0));
        $irmaos = $anoLetivoId > 0
            ? $this->svc->detectarIrmaos($alunoId, $anoLetivoId)
            : [];
        $posicao = count($irmaos) + 1;
        $pctIrmaos = $posicao >= 3 ? 15 : ($posicao === 2 ? 10 : 0);

        $resp = $prefill['responsavel'] ?? null;
        echo json_encode([
            'success' => true,
            'aluno' => [
                'id' => (int) ($prefill['aluno']['id'] ?? 0),
                'nome' => (string) ($prefill['aluno']['nome'] ?? ''),
                'ra' => (string) ($prefill['aluno']['ra'] ?? ''),
            ],
            'responsavel' => $resp ? [
                'id' => (int) ($resp['id'] ?? 0),
                'nome' => (string) ($resp['nome'] ?? ''),
                'cpf' => (string) ($resp['cpf'] ?? ''),
                'email' => (string) ($resp['email'] ?? ''),
                'telefone' => (string) ($resp['telefone'] ?? ($resp['whatsapp'] ?? '')),
            ] : null,
            'ano_letivo' => [
                'id' => (int) ($prefill['ano_letivo']['id'] ?? 0),
                'ano' => (string) ($prefill['ano_letivo']['ano'] ?? ''),
            ],
            'matricula' => [
                'turma_nome' => (string) ($prefill['matricula']['turma_nome'] ?? ''),
            ],
            'irmaos' => [
                'lista' => array_map(static fn($i) => [
                    'aluno_id' => (int) ($i['id'] ?? 0),
                    'aluno_nome' => (string) ($i['nome'] ?? ''),
                    'tem_contrato' => !empty($i['contract_id']),
                ], $irmaos),
                'posicao' => $posicao,
                'percentual' => $pctIrmaos,
                'irmao_aluno_id' => (int) ($irmaos[0]['id'] ?? 0),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    // ── Salvar novo contrato (POST) ──────────────────────────────────────────

    public function contractStore(): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            $this->redirect('/admin/finance/contracts/create');
            return;
        }

        $user = $this->auth->getUser();

        $planId      = (int)($_POST['plan_id'] ?? 0);
        $enrollmentId= (int)($_POST['enrollment_id'] ?? 0);
        $cfg         = $this->configModel->get();
        $diaVencPad  = (int)($cfg['dia_vencimento_padrao'] ?? 10);

        // Se veio de um plano, calcula o valor bruto a partir dos itens
        $valorBruto = (float)str_replace(',', '.', $_POST['valor_bruto'] ?? '0');
        if ($planId) {
            try {
                $planItems = $this->db->fetchAll("SELECT * FROM finance_plan_items WHERE plan_id = ?", [$planId]) ?: [];
                if ($planItems) $valorBruto = array_sum(array_column($planItems, 'valor_base'));
            } catch (\Throwable $e) {}
        }

        $data = [
            'aluno_id'            => (int)($_POST['aluno_id'] ?? 0),
            'ano_letivo_id'       => (int)($_POST['ano_letivo_id'] ?? 0),
            'enrollment_id'       => $enrollmentId ?: null,
            'plan_id'             => $planId ?: null,
            'responsavel_id'      => (int) ($_POST['responsavel_id'] ?? 0) ?: null,
            'responsavel_nome'    => trim($_POST['responsavel_nome'] ?? ''),
            // Sem pontuação: CNPJ formatado (18) não cabe na coluna (14). Mantém letras do CNPJ alfanumérico.
            'responsavel_cpf'     => (preg_replace('/[^A-Z0-9]+/', '', strtoupper((string) ($_POST['responsavel_cpf'] ?? ''))) ?? '') ?: null,
            'responsavel_email'   => trim($_POST['responsavel_email'] ?? '') ?: null,
            'responsavel_telefone'=> trim($_POST['responsavel_telefone'] ?? '') ?: null,
            'valor_bruto'         => $valorBruto,
            'valor_desconto'      => 0,
            'valor_liquido'       => 0,
            'plano_pagamento'     => 'mensal',
            'num_parcelas'        => (int)($_POST['num_parcelas'] ?? 12),
            'dia_vencimento'      => (int)($_POST['dia_vencimento'] ?? $diaVencPad),
            'mes_inicio'          => (int)($_POST['mes_inicio'] ?? 1),
            'mes_fim'             => (int)($_POST['mes_fim'] ?? 12),
            'observacoes'         => trim($_POST['observacoes'] ?? '') ?: null,
            'status'              => 'ativo',
            'criado_por'          => $user['id'] ?? null,
        ];

        if (!$data['aluno_id'] || !$data['ano_letivo_id']) {
            $this->setFlashMessage('Aluno e Ano Letivo são obrigatórios.', 'error');
            $this->redirect('/admin/finance/contracts/create');
            return;
        }
        try {
            $data = \App\Modulos\Financeiro\Services\PagadorContrato::normalizar($data) + $data;
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/finance/contracts/create');
            return;
        }

        if (!empty($data['responsavel_id'])) {
            $vinculo = $this->db->fetch(
                "SELECT 1 FROM alunos_responsaveis WHERE aluno_id = ? AND responsavel_id = ? LIMIT 1",
                [$data['aluno_id'], $data['responsavel_id']]
            );
            if (!$vinculo) {
                $data['responsavel_id'] = null;
            }
        }

        // Descontos selecionados (valores finais em cascata depois do calcularTotais)
        $descontos  = [];
        $ruleIds    = $_POST['discount_rule_ids'] ?? [];
        if (!empty($ruleIds)) {
            foreach ((array)$ruleIds as $rid) {
                $rule = $this->db->fetch("SELECT * FROM finance_discount_rules WHERE id = ? AND ativo = 1", [(int)$rid]);
                if ($rule) {
                    $descontos[] = [
                        'discount_rule_id' => $rule['id'],
                        'tipo'             => $rule['tipo'],
                        'descricao'        => $rule['nome'],
                        'calculo'          => $rule['calculo'],
                        'valor'            => $rule['valor'],
                        'valor_aplicado'   => 0,
                        'status'           => $rule['requer_aprovacao'] ? 'pendente' : 'aprovado',
                        'aprovado_por'     => $rule['requer_aprovacao'] ? null : $user['id'],
                        'aprovado_em'      => $rule['requer_aprovacao'] ? null : date('Y-m-d H:i:s'),
                    ];
                }
            }
        }

        // Desconto de irmãos manual (se informado)
        if (!empty($_POST['desconto_irmaos_ativo'])) {
            $irmaoId  = (int)($_POST['irmao_aluno_id'] ?? 0);
            $posicao  = (int)($_POST['irmao_posicao'] ?? 2);
            $calc     = $this->svc->calcularDescontoIrmaos($posicao, $data['valor_bruto']);
            if ($calc['percentual'] > 0) {
                $descontos[] = [
                    'discount_rule_id' => null,
                    'tipo'             => 'irmaos',
                    'descricao'        => $calc['descricao'],
                    'calculo'          => 'percentual',
                    'valor'            => $calc['percentual'],
                    'valor_aplicado'   => 0,
                    'irmao_aluno_id'   => $irmaoId ?: null,
                    'status'           => 'pendente',
                    'aprovado_por'     => null,
                    'aprovado_em'      => null,
                ];
            }
        }

        $totais = $this->svc->calcularTotais($data['valor_bruto'], $descontos);
        foreach ($descontos as $i => $d) {
            $descontos[$i]['valor_aplicado'] = (float) ($totais['valores_aplicados'][$i] ?? 0);
        }
        $data['valor_desconto'] = $totais['valor_desconto'];
        $data['valor_liquido']  = $totais['valor_liquido'];

        $contractId = $this->contracts->create($data);

        foreach ($descontos as $d) {
            $d['contract_id'] = $contractId;
            $this->contracts->addDiscount($d);
        }

        // Se veio de um plano, cria os contract_items e gera parcelas por item
        if ($planId) {
            try {
                $pctDesconto = count(array_filter($descontos, fn($d) => $d['status'] === 'aprovado')) > 0
                    ? round(($data['valor_desconto'] / max(1, $valorBruto)) * 100, 2)
                    : 0.0;
                $this->planSvc->aplicarPlanoNoContrato($planId, $contractId, $pctDesconto);
                // Gera parcelas a partir dos contract_items
                $this->gerarParcelasDeItems($contractId, $data['dia_vencimento']);
            } catch (\Throwable $e) {
                // fallback: gera parcelas simples
                $this->svc->gerarParcelas($contractId);
            }
        } else {
            $this->svc->gerarParcelas($contractId);
        }

        $this->svc->audit('contract', $contractId, 'criado', null, $data, $user);

        $qtdParcelas = count($this->installments->byContract($contractId));
        $this->setFlashMessage("Contrato criado com {$qtdParcelas} parcela(s) gerada(s).", 'success');
        $this->redirect("/admin/finance/contracts/{$contractId}");
    }

    // ── Exibir contrato ──────────────────────────────────────────────────────

    public function contractShow(int $id): void
    {
        if (!$this->schemaGuard()) return;

        $contract = $this->contracts->findById($id);
        if (!$contract) {
            $this->setFlashMessage('Contrato não encontrado.', 'error');
            $this->redirect('/admin/finance/contracts');
            return;
        }

        $discounts   = $this->contracts->getDiscounts($id);
        $installments= $this->installments->byContract($id);
        $summary     = $this->contracts->getInstallmentsSummary($id);
        $discRules   = $this->db->fetchAll("SELECT * FROM finance_discount_rules WHERE ativo = 1") ?: [];
        $audit       = $this->db->fetchAll("SELECT * FROM finance_audit WHERE entidade = 'contract' AND entidade_id = ? ORDER BY created_at DESC LIMIT 20", [$id]) ?: [];

        $titulosCnab = [];
        if (class_exists(\App\Modulos\Cnab\Bb\Services\CnabTituloService::class)) {
            $titulosCnab = (new \App\Modulos\Cnab\Bb\Services\CnabTituloService())
                ->mapearPorParcelas(array_map(static fn($i) => (int) ($i['id'] ?? 0), $installments));
        }

        // Boleto pela API do banco (Financeiro › Bancário): título por parcela e ambiente disponível.
        $emissaoApi = null;
        $titulosApi = [];
        $ambientesApi = [];
        if (class_exists(\App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria::class)) {
            try {
                $emissaoApi = new \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria(
                    $this->db->getPdo(),
                    \App\Modulos\Bancario\Seguranca\CofreBancario::referenciaTenant()
                );
                $titulosApi = $emissaoApi->titulosPorParcela(array_map(static fn($i) => (int) ($i['id'] ?? 0), $installments));
                foreach ($installments as $i) {
                    $ambientesApi[(int) ($i['id'] ?? 0)] = $emissaoApi->ambienteDaParcela((int) ($i['id'] ?? 0), $i['categoria'] ?? null);
                }
            } catch (\Throwable $e) {
                $ambientesApi = [];
            }
        }

        // Encargos por parcela + vínculo CNAB (boleto BB).
        foreach ($installments as &$inst) {
            $inst['titulo_api'] = $titulosApi[(int) ($inst['id'] ?? 0)] ?? null;
            $inst['ambiente_api'] = $ambientesApi[(int) ($inst['id'] ?? 0)] ?? null;
            $inst['encargos'] = $this->svc->calcularEncargos($inst);
            $tid = (int) ($inst['id'] ?? 0);
            $titulo = $titulosCnab[$tid] ?? null;
            $inst['cnab_titulo'] = $titulo;
            if ($titulo === null) {
                $inst['boleto_cnab'] = 'simulado';
            } elseif (\App\Modulos\Cnab\Bb\Services\CnabTituloService::pdfDisponivel($titulo)) {
                $inst['boleto_cnab'] = 'pdf';
            } else {
                $inst['boleto_cnab'] = 'aguardando';
            }
        }
        unset($inst);

        $this->viewWithLayout('admin', 'admin/finance/contracts/show', $this->comFlash([
            'title'          => 'Contrato #' . $id,
            'page_title'     => 'Contrato Financeiro #' . $id,
            'user'           => $this->auth->getUser(),
            'current_page'   => 'finance',
            'contract'       => $contract,
            'discounts'      => $discounts,
            'installments'   => $installments,
            'summary'        => $summary,
            'discount_rules' => $discRules,
            'audit'          => $audit,
            'csrf_token'     => $this->generateCsrfToken(),
        ]));
    }

    /**
     * Junta a mensagem da sessão (setFlashMessage antes do redirect) às variáveis do partial flash_message.php.
     * Sem isso a tela inclui o partial, mas a mensagem nunca aparece.
     * @param array<string,mixed> $dados @return array<string,mixed>
     */
    private function comFlash(array $dados): array
    {
        if (array_key_exists('flash_message', $dados)) {
            return $dados;
        }
        $flash = $this->getFlashMessage();
        $mensagem = (string) ($flash['message'] ?? '');
        return $dados + [
            'flash_status' => $mensagem === '' ? '' : ((($flash['type'] ?? '') === 'error') ? 'error' : 'success'),
            'flash_message' => $mensagem,
        ];
    }

    // ── Boleto pela API do banco ─────────────────────────────────────────────

    public function installmentBoletoApiEmitir(int $id): void
    {
        $inst = $this->installments->findById($id);
        $volta = $inst ? '/admin/finance/contracts/' . (int) $inst['contract_id'] : '/admin/finance/contracts';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '') || !$inst) {
            $this->redirect($volta);
            return;
        }
        try {
            $r = (new \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria(
                $this->db->getPdo(),
                \App\Modulos\Bancario\Seguranca\CofreBancario::referenciaTenant()
            ))->emitir($id);
            $this->setFlashMessage(
                'Parcela ' . (int) $inst['num_parcela'] . ': ' . \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria::mensagemEmissao($r),
                in_array($r['situacao'], ['emitido', 'reutilizado'], true) ? 'success' : 'error'
            );
        } catch (\App\Modulos\Bancario\Exceptions\BancarioException $e) {
            $this->setFlashMessage('Parcela ' . (int) $inst['num_parcela'] . ': ' . $e->getMessage(), 'error');
        }
        $this->redirect($volta);
    }

    public function installmentBoletoApiAtualizar(int $id): void
    {
        $inst = $this->installments->findById($id);
        $volta = $inst ? '/admin/finance/contracts/' . (int) $inst['contract_id'] : '/admin/finance/contracts';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '') || !$inst) {
            $this->redirect($volta);
            return;
        }
        $tituloId = (int) ($_POST['titulo_id'] ?? 0);
        try {
            [$servico, $tituloId] = $this->tituloApiDaParcela($id, $tituloId);
            $titulo = $servico->atualizar($tituloId);
            $this->setFlashMessage(
                'Parcela ' . (int) $inst['num_parcela'] . ': ' . \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria::mensagemAtualizacao($titulo),
                ($titulo['situacao_atualizacao'] ?? '') === 'sem_resposta' ? 'error' : 'success'
            );
        } catch (\App\Modulos\Bancario\Exceptions\BancarioException $e) {
            $this->setFlashMessage('Parcela ' . (int) $inst['num_parcela'] . ': ' . $e->getMessage(), 'error');
        }
        $this->redirect($volta);
    }

    /** Baixa no banco o boleto da API desta parcela (confere antes se já foi pago). */
    public function installmentBoletoApiBaixar(int $id): void
    {
        $inst = $this->installments->findById($id);
        $volta = $inst ? '/admin/finance/contracts/' . (int) $inst['contract_id'] : '/admin/finance/contracts';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '') || !$inst) {
            $this->redirect($volta);
            return;
        }
        try {
            [$servico, $tituloId] = $this->tituloApiDaParcela($id, (int) ($_POST['titulo_id'] ?? 0));
            $r = $servico->baixar($tituloId);
            $this->setFlashMessage(
                'Parcela ' . (int) $inst['num_parcela'] . ': ' . \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria::mensagemBaixa($r),
                in_array($r['situacao'], ['baixado', 'ja_baixado'], true) ? 'success' : 'error'
            );
        } catch (\App\Modulos\Bancario\Exceptions\BancarioException $e) {
            $this->setFlashMessage('Parcela ' . (int) $inst['num_parcela'] . ': ' . $e->getMessage(), 'error');
        }
        $this->redirect($volta);
    }

    /** Ambiente de teste: o BB simula o pagamento do boleto; o Atualizar depois quita a parcela. */
    public function installmentBoletoApiSimularPagamento(int $id): void
    {
        $inst = $this->installments->findById($id);
        $volta = $inst ? '/admin/finance/contracts/' . (int) $inst['contract_id'] : '/admin/finance/contracts';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '') || !$inst) {
            $this->redirect($volta);
            return;
        }
        try {
            [$servico, $tituloId] = $this->tituloApiDaParcela($id, (int) ($_POST['titulo_id'] ?? 0));
            $r = $servico->simularPagamentoTeste($tituloId);
            $this->setFlashMessage(
                'Parcela ' . (int) $inst['num_parcela'] . ': ' . \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria::mensagemSimulacao($r),
                $r['situacao'] === 'enviado' ? 'success' : 'error'
            );
        } catch (\App\Modulos\Bancario\Exceptions\BancarioException $e) {
            $this->setFlashMessage('Parcela ' . (int) $inst['num_parcela'] . ': ' . $e->getMessage(), 'error');
        }
        $this->redirect($volta);
    }

    /** PDF do boleto da API desta parcela, para mandar ao responsável. */
    public function installmentBoletoApiPdf(int $id): void
    {
        $inst = $this->installments->findById($id);
        $volta = $inst ? '/admin/finance/contracts/' . (int) $inst['contract_id'] : '/admin/finance/contracts';
        if (!$inst) {
            $this->redirect($volta);
            return;
        }
        try {
            [$servico, $tituloId] = $this->tituloApiDaParcela($id, (int) ($_GET['titulo_id'] ?? 0));
            $pagina = $servico->paginaBoleto($tituloId);
            $pdf = (new \App\Modulos\Cnab\Bb\Services\CnabBoletoService())->pdfDaApi($pagina);
            $nome = 'boleto-bb-api-' . ($pagina['modo'] === 'oficial' ? '' : 'teste-') . $tituloId . '.pdf';
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $nome . '"');
            echo $pdf;
            exit;
        } catch (\App\Modulos\Bancario\Exceptions\BancarioException $e) {
            $this->setFlashMessage('Parcela ' . (int) $inst['num_parcela'] . ': ' . $e->getMessage(), 'error');
        }
        $this->redirect($volta);
    }

    /**
     * Serviço da API e o título pedido, que precisa ser o boleto mais recente desta parcela.
     *
     * @return array{0:\App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria,1:int}
     */
    private function tituloApiDaParcela(int $parcelaId, int $tituloId): array
    {
        $servico = new \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria(
            $this->db->getPdo(),
            \App\Modulos\Bancario\Seguranca\CofreBancario::referenciaTenant()
        );
        $doParcela = $servico->titulosPorParcela([$parcelaId])[$parcelaId] ?? null;
        if ($doParcela === null || (int) $doParcela['id'] !== $tituloId) {
            throw new \App\Modulos\Bancario\Exceptions\BancarioException('operacao_ausente', 'Boleto não encontrado para esta parcela.');
        }
        return [$servico, $tituloId];
    }

    /**
     * Corrige o responsável financeiro do contrato (nome, CPF/CNPJ, e-mail, telefone).
     * Vale para os próximos boletos; boleto já emitido continua com o pagador da emissão.
     */
    public function contractPagadorUpdate(int $id): void
    {
        $volta = '/admin/finance/contracts/' . $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->redirect($volta);
            return;
        }
        $antes = $this->contracts->findById($id);
        if (!$antes) {
            $this->setFlashMessage('Contrato não encontrado.', 'error');
            $this->redirect('/admin/finance/contracts');
            return;
        }
        try {
            $novo = \App\Modulos\Financeiro\Services\PagadorContrato::normalizar($_POST);
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($volta);
            return;
        }
        $this->contracts->update($id, $novo);
        $this->svc->audit('contract', $id, 'pagador_corrigido', array_intersect_key($antes, $novo), $novo, $this->auth->getUser());
        $this->setFlashMessage('Responsável financeiro atualizado. Vale para os próximos boletos; os já emitidos não mudam.', 'success');
        $this->redirect($volta);
    }

    // ── Ativar/cancelar contrato ─────────────────────────────────────────────

    public function contractActivate(int $id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/contracts/{$id}"); return; }
        $before = $this->contracts->findById($id);
        $this->contracts->update($id, ['status' => 'ativo']);
        $this->svc->audit('contract', $id, 'ativado', $before, ['status' => 'ativo'], $this->auth->getUser());
        $this->setFlashMessage('Contrato ativado.', 'success');
        $this->redirect("/admin/finance/contracts/{$id}");
    }

    public function contractCancel(int $id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/contracts/{$id}"); return; }
        $before = $this->contracts->findById($id);
        $this->contracts->update($id, ['status' => 'cancelado']);
        $this->svc->audit('contract', $id, 'cancelado', $before, ['status' => 'cancelado'], $this->auth->getUser());
        $this->setFlashMessage('Contrato cancelado.', 'success');
        $this->redirect("/admin/finance/contracts/{$id}");
    }

    // ── Desconto: adicionar avulso ───────────────────────────────────────────

    public function discountAdd(int $contractId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/contracts/{$contractId}"); return; }

        $user = $this->auth->getUser();
        $ruleId = (int)($_POST['discount_rule_id'] ?? 0);
        $contract = $this->contracts->findById($contractId);
        if (!$contract) { $this->redirect('/admin/finance/contracts'); return; }

        if ($ruleId) {
            $rule = $this->db->fetch("SELECT * FROM finance_discount_rules WHERE id = ? AND ativo = 1", [$ruleId]);
            if ($rule) {
                // valor_aplicado definitivo sai do recalcularContrato (cascata no saldo).
                $this->contracts->addDiscount([
                    'contract_id'      => $contractId,
                    'discount_rule_id' => $rule['id'],
                    'tipo'             => $rule['tipo'],
                    'descricao'        => $rule['nome'],
                    'calculo'          => $rule['calculo'],
                    'valor'            => $rule['valor'],
                    'valor_aplicado'   => 0,
                    'status'           => $rule['requer_aprovacao'] ? 'pendente' : 'aprovado',
                    'aprovado_por'     => $rule['requer_aprovacao'] ? null : $user['id'],
                    'aprovado_em'      => $rule['requer_aprovacao'] ? null : date('Y-m-d H:i:s'),
                ]);
            }
        } else {
            // desconto avulso
            if (!$this->podeGerirRegrasDesconto($user)) {
                $this->setFlashMessage('Desconto avulso requer coordenação/direção.', 'error');
                $this->redirect("/admin/finance/contracts/{$contractId}"); return;
            }
            $calculo = $_POST['calculo'] ?? 'percentual';
            $valor   = (float)str_replace(',', '.', $_POST['valor'] ?? '0');
            $this->contracts->addDiscount([
                'contract_id'    => $contractId,
                'discount_rule_id'=> null,
                'tipo'           => $_POST['tipo'] ?? 'manual',
                'descricao'      => trim($_POST['descricao'] ?? 'Desconto manual'),
                'calculo'        => $calculo,
                'valor'          => $valor,
                'valor_aplicado' => 0,
                'status'         => 'aprovado',
                'aprovado_por'   => $user['id'],
                'aprovado_em'    => date('Y-m-d H:i:s'),
            ]);
        }

        $this->svc->recalcularContrato($contractId);
        $this->svc->audit('discount', $contractId, 'desconto_adicionado', null, null, $user);
        $this->setFlashMessage('Desconto adicionado.', 'success');
        $this->redirect("/admin/finance/contracts/{$contractId}");
    }

    // ── Desconto: aprovar / rejeitar / remover ───────────────────────────────

    public function discountApprove(int $contractId, int $discountId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/contracts/{$contractId}"); return; }
        $user = $this->auth->getUser();
        if (!in_array($user['perfil_admin'] ?? '', ['coordenacao','direcao','dev'], true)) {
            $this->setFlashMessage('Sem permissão para aprovar descontos.', 'error');
            $this->redirect("/admin/finance/contracts/{$contractId}"); return;
        }
        $this->contracts->approveDiscount($discountId, $user['id']);
        $this->svc->recalcularContrato($contractId);
        $this->svc->audit('discount', $discountId, 'aprovado', null, null, $user);
        $this->setFlashMessage('Desconto aprovado e contrato recalculado.', 'success');
        $this->redirect("/admin/finance/contracts/{$contractId}");
    }

    public function discountReject(int $contractId, int $discountId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/contracts/{$contractId}"); return; }
        $user = $this->auth->getUser();
        if (!in_array($user['perfil_admin'] ?? '', ['coordenacao','direcao','dev'], true)) {
            $this->setFlashMessage('Sem permissão.', 'error');
            $this->redirect("/admin/finance/contracts/{$contractId}"); return;
        }
        $this->contracts->rejectDiscount($discountId);
        $this->svc->recalcularContrato($contractId);
        $this->svc->audit('discount', $discountId, 'rejeitado', null, null, $user);
        $this->setFlashMessage('Desconto rejeitado.', 'success');
        $this->redirect("/admin/finance/contracts/{$contractId}");
    }

    public function discountRemove(int $contractId, int $discountId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/contracts/{$contractId}"); return; }
        $user = $this->auth->getUser();
        if (!in_array($user['perfil_admin'] ?? '', ['coordenacao','direcao','dev'], true)) {
            $this->setFlashMessage('Sem permissão.', 'error');
            $this->redirect("/admin/finance/contracts/{$contractId}"); return;
        }
        $this->contracts->removeDiscount($discountId);
        $this->svc->recalcularContrato($contractId);
        $this->svc->audit('discount', $discountId, 'removido', null, null, $user);
        $this->setFlashMessage('Desconto removido.', 'success');
        $this->redirect("/admin/finance/contracts/{$contractId}");
    }

    // ── Parcela: visualizar ──────────────────────────────────────────────────

    public function installmentShow(int $id): void
    {
        if (!$this->schemaGuard()) return;

        $inst = $this->installments->findById($id);
        if (!$inst) { $this->setFlashMessage('Parcela não encontrada.', 'error'); $this->redirect('/admin/finance'); return; }

        $encargos = $this->svc->calcularEncargos($inst);
        $boleto   = $inst['boleto_codigo']
            ? $this->boleto->formatarLinhaDigitavel($inst['boleto_codigo'])
            : null;

        $this->viewWithLayout('admin', 'admin/finance/installment_show', $this->comFlash([
            'title'        => 'Parcela #' . $id,
            'page_title'   => 'Parcela — ' . $inst['descricao'],
            'user'         => $this->auth->getUser(),
            'current_page' => 'finance',
            'installment'  => $inst,
            'encargos'     => $encargos,
            'boleto_linha' => $boleto,
            'csrf_token'   => $this->generateCsrfToken(),
        ]));
    }

    // ── Parcela: registrar baixa (POST) ──────────────────────────────────────

    public function installmentPay(int $id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/installments/{$id}"); return; }

        $inst = $this->installments->findById($id);
        if (!$inst || $inst['status'] === 'pago') {
            $this->setFlashMessage('Parcela não encontrada ou já paga.', 'error');
            $this->redirect("/admin/finance/installments/{$id}"); return;
        }

        $user         = $this->auth->getUser();
        $valor        = (float)str_replace(',', '.', $_POST['valor_pago'] ?? $inst['valor_cobrado']);
        $data         = $_POST['data_pagamento'] ?? date('Y-m-d');
        $forma        = $_POST['forma_pagamento'] ?? 'outro';
        $obs          = trim($_POST['observacoes'] ?? '') ?: null;

        $this->db->beginTransaction();
        try {
            $baixa = (new \App\Modulos\Financeiro\Services\BaixaParcelaService($this->db))
                ->baixar($id, $valor, $data, $forma, null, $obs, $user, 'manual');
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        if ($baixa['situacao'] !== \App\Modulos\Financeiro\Services\BaixaParcelaService::BAIXADA) {
            $this->setFlashMessage('Parcela não encontrada ou já paga.', 'error');
            $this->redirect("/admin/finance/installments/{$id}"); return;
        }
        $this->setFlashMessage('Pagamento registrado com sucesso.', 'success');
        $this->redirect("/admin/finance/contracts/{$inst['contract_id']}");
    }

    // ── Boleto Banco do Brasil (PDF nativo CNAB) ─────────────────────────────

    public function installmentBoleto(int $id): void
    {
        $inst = $this->installments->findById($id);
        if (!$inst) {
            $this->setFlashMessage('Parcela não encontrada.', 'error');
            $this->redirect('/admin/finance');
            return;
        }

        $voltar = '/admin/finance/contracts/' . (int) $inst['contract_id'];

        if (!class_exists(\App\Modulos\Cnab\Bb\Services\CnabTituloService::class)
            || !class_exists(\App\Modulos\Cnab\Bb\Services\CnabBoletoService::class)) {
            $this->setFlashMessage('Módulo de boleto BB indisponível.', 'error');
            $this->redirect($voltar);
            return;
        }

        try {
            $titulosSvc = new \App\Modulos\Cnab\Bb\Services\CnabTituloService();
            if (!$titulosSvc->tabelasOk()) {
                throw new \InvalidArgumentException(
                    'Migrações CNAB BB pendentes. Rode as migrations e cadastre a carteira em Remessa e Retorno.'
                );
            }

            $titulo = $titulosSvc->obterOuCriarParaParcela((int) $id);
            $oficial = \App\Modulos\Cnab\Bb\Services\CnabTituloService::pdfDisponivel($titulo);
            $pdf = (new \App\Modulos\Cnab\Bb\Services\CnabBoletoService())->pdf((int) $titulo['id'], !$oficial);

            $nome = $oficial
                ? 'boleto-bb-' . (int) $titulo['id'] . '.pdf'
                : 'boleto-bb-teste-' . (int) $titulo['id'] . '.pdf';
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $nome . '"');
            echo $pdf;
            exit;
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($voltar);
        }
    }

    // ── Tabela de preços ─────────────────────────────────────────────────────

    public function priceTable(): void
    {
        if (!$this->schemaGuard()) return;

        $anos  = $this->db->fetchAll("SELECT id, ano FROM ano_letivo ORDER BY ano DESC") ?: [];
        $aid   = (int)($_GET['ano_letivo_id'] ?? ($anos[0]['id'] ?? 0));
        $items = $aid
            ? $this->db->fetchAll("SELECT fpt.*, s.nome AS serie_nome FROM finance_price_table fpt LEFT JOIN serie s ON s.id = fpt.serie_id WHERE fpt.ano_letivo_id = ? ORDER BY fpt.categoria, fpt.serie_id", [$aid]) ?: []
            : [];

        $series = $this->db->fetchAll("SELECT id, nome FROM serie ORDER BY nome") ?: [];

        $this->viewWithLayout('admin', 'admin/finance/price_table', [
            'title'         => 'Tabela de Preços',
            'page_title'    => 'Tabela de Preços',
            'user'          => $this->auth->getUser(),
            'current_page'  => 'finance',
            'anos_letivos'  => $anos,
            'ano_letivo_id' => $aid,
            'items'         => $items,
            'series'        => $series,
            'csrf_token'    => $this->generateCsrfToken(),
        ]);
    }

    public function priceTableStore(): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect('/admin/finance/price-table'); return; }

        $this->db->insert(
            "INSERT INTO finance_price_table (ano_letivo_id, serie_id, categoria, descricao, valor_base) VALUES (?,?,?,?,?)",
            [
                (int)($_POST['ano_letivo_id'] ?? 0),
                (int)($_POST['serie_id'] ?? 0) ?: null,
                $_POST['categoria'] ?? 'mensalidade',
                trim($_POST['descricao'] ?? 'Sem descrição'),
                (float)str_replace(',', '.', $_POST['valor_base'] ?? '0'),
            ]
        );
        $this->setFlashMessage('Item adicionado.', 'success');
        $this->redirect('/admin/finance/price-table?ano_letivo_id=' . ($_POST['ano_letivo_id'] ?? ''));
    }

    public function priceTableDelete(int $id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect('/admin/finance/price-table'); return; }
        $this->db->update("DELETE FROM finance_price_table WHERE id = ?", [$id]);
        $this->setFlashMessage('Item removido.', 'success');
        $this->redirect('/admin/finance/price-table');
    }

    // ── Regras de desconto ───────────────────────────────────────────────────

    public function discountRules(): void
    {
        if (!$this->schemaGuard()) return;

        $rules = $this->db->fetchAll("SELECT * FROM finance_discount_rules ORDER BY tipo, nome") ?: [];
        $flash = $this->getFlashMessage();

        $this->viewWithLayout('admin', 'admin/finance/discount_rules', [
            'title'         => 'Descontos',
            'page_title'    => 'Descontos',
            'user'          => $this->auth->getUser(),
            'current_page'  => 'finance_discounts',
            'rules'         => $rules,
            'csrf_token'    => $this->generateCsrfToken(),
            'flash_status'  => (($flash['type'] ?? '') === 'error') ? 'error' : ((($flash['message'] ?? '') !== '') ? 'success' : ''),
            'flash_message' => (string) ($flash['message'] ?? ''),
        ]);
    }

    private function podeGerirRegrasDesconto(?array $user): bool
    {
        $perfil = (string) ($user['perfil_admin'] ?? '');
        // Sem perfil restrito = admin pleno da escola.
        if ($perfil === '') {
            return true;
        }
        return in_array($perfil, [
            'coordenador', 'coordenacao', 'diretor', 'direcao', 'dev',
        ], true);
    }

    /**
     * @return array{nome:string,tipo:string,calculo:string,valor:float,acumulavel:int,requer_aprovacao:int}|null
     */
    private function dadosRegraDescontoDoPost(): ?array
    {
        $nome = trim((string) ($_POST['nome'] ?? ''));
        if ($nome === '') {
            return null;
        }
        $tipo = (string) ($_POST['tipo'] ?? 'manual');
        if (!in_array($tipo, ['bolsa', 'irmaos', 'convenio', 'funcionario', 'manual'], true)) {
            $tipo = 'manual';
        }
        $calculo = (string) ($_POST['calculo'] ?? 'percentual');
        if (!in_array($calculo, ['percentual', 'fixo'], true)) {
            $calculo = 'percentual';
        }

        return [
            'nome' => $nome,
            'tipo' => $tipo,
            'calculo' => $calculo,
            'valor' => (float) str_replace(',', '.', (string) ($_POST['valor'] ?? '0')),
            'acumulavel' => !empty($_POST['acumulavel']) ? 1 : 0,
            'requer_aprovacao' => !empty($_POST['requer_aprovacao']) ? 1 : 0,
        ];
    }

    public function discountRuleStore(): void
    {
        $ajax = $this->isAjaxRequest();
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Requisição inválida.'], 403);
                return;
            }
            $this->redirect('/admin/finance/discount-rules');
            return;
        }
        $user = $this->auth->getUser();
        if (!$this->podeGerirRegrasDesconto($user)) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Sem permissão.'], 403);
                return;
            }
            $this->setFlashMessage('Sem permissão.', 'error');
            $this->redirect('/admin/finance/discount-rules');
            return;
        }

        $dados = $this->dadosRegraDescontoDoPost();
        if ($dados === null) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Informe o nome da regra.'], 422);
                return;
            }
            $this->setFlashMessage('Informe o nome da regra.', 'error');
            $this->redirect('/admin/finance/discount-rules');
            return;
        }

        $this->db->insert(
            'INSERT INTO finance_discount_rules (nome, tipo, calculo, valor, acumulavel, requer_aprovacao) VALUES (?,?,?,?,?,?)',
            [
                $dados['nome'],
                $dados['tipo'],
                $dados['calculo'],
                $dados['valor'],
                $dados['acumulavel'],
                $dados['requer_aprovacao'],
            ]
        );
        if ($ajax) {
            $this->json(['success' => true]);
            return;
        }
        $this->setFlashMessage('Regra criada.', 'success');
        $this->redirect('/admin/finance/discount-rules');
    }

    public function discountRuleDados(int $id): void
    {
        if (!$this->contracts->schemaReady()) {
            $this->json(['success' => false, 'error' => 'Módulo financeiro não está pronto.'], 503);
            return;
        }
        $rule = $this->db->fetch('SELECT * FROM finance_discount_rules WHERE id = ?', [$id]);
        if (!$rule) {
            $this->json(['success' => false, 'error' => 'Regra não encontrada.'], 404);
            return;
        }
        $this->json(['success' => true, 'item' => $rule]);
    }

    public function discountRuleUpdate(int $id): void
    {
        $ajax = $this->isAjaxRequest();
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Requisição inválida.'], 403);
                return;
            }
            $this->redirect('/admin/finance/discount-rules');
            return;
        }
        $user = $this->auth->getUser();
        if (!$this->podeGerirRegrasDesconto($user)) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Sem permissão.'], 403);
                return;
            }
            $this->setFlashMessage('Sem permissão.', 'error');
            $this->redirect('/admin/finance/discount-rules');
            return;
        }

        $dados = $this->dadosRegraDescontoDoPost();
        if ($dados === null) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Informe o nome da regra.'], 422);
                return;
            }
            $this->setFlashMessage('Informe o nome da regra.', 'error');
            $this->redirect('/admin/finance/discount-rules');
            return;
        }

        $existe = $this->db->fetch('SELECT id FROM finance_discount_rules WHERE id = ?', [$id]);
        if (!$existe) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Regra não encontrada.'], 404);
                return;
            }
            $this->setFlashMessage('Regra não encontrada.', 'error');
            $this->redirect('/admin/finance/discount-rules');
            return;
        }

        $this->db->update(
            'UPDATE finance_discount_rules
             SET nome = ?, tipo = ?, calculo = ?, valor = ?, acumulavel = ?, requer_aprovacao = ?
             WHERE id = ?',
            [
                $dados['nome'],
                $dados['tipo'],
                $dados['calculo'],
                $dados['valor'],
                $dados['acumulavel'],
                $dados['requer_aprovacao'],
                $id,
            ]
        );
        if ($ajax) {
            $this->json(['success' => true]);
            return;
        }
        $this->setFlashMessage('Regra atualizada.', 'success');
        $this->redirect('/admin/finance/discount-rules');
    }

    public function discountRuleToggle(int $id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect('/admin/finance/discount-rules'); return; }
        $user = $this->auth->getUser();
        if (!$this->podeGerirRegrasDesconto($user)) {
            $this->setFlashMessage('Sem permissão.', 'error'); $this->redirect('/admin/finance/discount-rules'); return;
        }
        $this->db->update("UPDATE finance_discount_rules SET ativo = NOT ativo WHERE id = ?", [$id]);
        $this->setFlashMessage('Regra atualizada.', 'success');
        $this->redirect('/admin/finance/discount-rules');
    }

    // ── Relatório inadimplência ──────────────────────────────────────────────

    public function reportInadimplencia(): void
    {
        if (!$this->schemaGuard()) return;

        $anoLetivoId = (int)($_GET['ano_letivo_id'] ?? 0);
        $inadimplentes = $this->db->fetchAll(
            "SELECT a.id AS aluno_id, a.nome AS aluno_nome, a.ra,
                    COUNT(fi.id) AS qtd_vencidas,
                    SUM(fi.valor_cobrado) AS total_devido,
                    MAX(fi.data_vencimento) AS ultimo_vencimento,
                    fc.responsavel_nome, fc.responsavel_telefone, fc.responsavel_email
             FROM finance_installments fi
             JOIN finance_contracts fc ON fc.id = fi.contract_id
             LEFT JOIN alunos a ON a.id = fc.aluno_id
             WHERE fi.status = 'vencido'
               " . ($anoLetivoId ? " AND fc.ano_letivo_id = $anoLetivoId" : "") . "
             GROUP BY a.id, a.nome, a.ra, fc.responsavel_nome, fc.responsavel_telefone, fc.responsavel_email
             ORDER BY total_devido DESC",
            []
        ) ?: [];

        $anos = $this->db->fetchAll("SELECT id, ano FROM ano_letivo ORDER BY ano DESC") ?: [];

        $this->viewWithLayout('admin', 'admin/finance/report_inadimplencia', [
            'title'          => 'Relatório de Inadimplência',
            'page_title'     => 'Inadimplência',
            'user'           => $this->auth->getUser(),
            'current_page'   => 'finance',
            'inadimplentes'  => $inadimplentes,
            'anos_letivos'   => $anos,
            'ano_letivo_id'  => $anoLetivoId,
            'csrf_token'     => $this->generateCsrfToken(),
        ]);
    }

    // ── Disparar régua manualmente ───────────────────────────────────────────

    public function dispararRegua(): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect('/admin/finance'); return; }
        $usuario = $this->auth->getUser();
        if (!in_array($usuario['perfil_admin'] ?? '', ['coordenacao', 'direcao', 'dev'], true)) {
            $this->setFlashMessage('Sem permissão para disparar a régua de cobrança.', 'error');
            $this->redirect('/admin/finance');
            return;
        }
        // Envio real (WhatsApp Web, SMS, e-mail) dentro da request: limita o lote e deixa terminar mesmo se a aba fechar.
        ignore_user_abort(true);
        @set_time_limit(240);
        $this->billing->marcarVencidas();
        $resultado = $this->billing->dispararRegua(rtrim((string) URL, '/'), defined('TENANT_ID') ? (int) TENANT_ID : 0, 25);
        if (!$resultado['pronta']) {
            $this->setFlashMessage('A régua ainda não está disponível nesta escola: há uma migration pendente (2026_12_06_financeiro_regua_mensagens).', 'error');
        } elseif ($resultado['ocupada']) {
            $this->setFlashMessage('A régua já está sendo disparada agora (cron ou outra pessoa). Aguarde alguns minutos e confira o histórico.', 'warning');
        } elseif (!$resultado['ligada']) {
            $this->setFlashMessage('A régua de cobrança está desligada. Ative em Financeiro > Configurações > Régua de cobrança.', 'warning');
        } else {
            $partes = [$resultado['enviados'] . ' enviada(s)'];
            if ($resultado['falhas'] > 0)    { $partes[] = $resultado['falhas'] . ' com falha'; }
            if ($resultado['limitado']) { $partes[] = 'ainda há mensagens pendentes: clique em disparar de novo'; }
            $this->setFlashMessage('Régua disparada: ' . implode(', ', $partes) . '.', ($resultado['falhas'] > 0 || $resultado['limitado']) ? 'warning' : 'success');
        }
        $this->redirect('/admin/finance');
    }

    // ── Gera parcelas a partir dos finance_contract_items ────────────────────

    private function gerarParcelasDeItems(int $contractId, int $diaVencimento): void
    {
        $items = $this->db->fetchAll(
            "SELECT * FROM finance_contract_items WHERE contract_id = ? AND status = 'ativo' ORDER BY categoria, id",
            [$contractId]
        ) ?: [];

        $contract  = $this->contracts->findById($contractId);
        $anoLetivo = $this->db->fetch("SELECT * FROM ano_letivo WHERE id = ?", [$contract['ano_letivo_id'] ?? 0]);
        $anoRef    = (int)($anoLetivo['ano'] ?? date('Y'));
        $cfg       = $this->configModel->get();
        $diaVenc   = $diaVencimento ?: (int)($cfg['dia_vencimento_padrao'] ?? 10);

        foreach ($items as $item) {
            $numParcelas = max(1, (int)$item['num_parcelas']);
            $mesInicio   = (int)($item['mes_inicio'] ?? 1);
            $diaItem     = (int)($item['dia_vencimento'] ?? $diaVenc);
            $valorParcela= round((float)$item['valor_liquido'] / $numParcelas, 2);
            $categoria   = $item['categoria'];
            $descBase    = $item['descricao'];

            for ($i = 0; $i < $numParcelas; $i++) {
                $mes = (($mesInicio - 1 + $i) % 12) + 1;
                $ano = $anoRef + (int)floor(($mesInicio - 1 + $i) / 12);
                $ultimoDia = cal_days_in_month(CAL_GREGORIAN, $mes, $ano);
                $dia = min($diaItem, $ultimoDia);
                $venc = sprintf('%04d-%02d-%02d', $ano, $mes, $dia);

                $descricao = $numParcelas === 1
                    ? $descBase
                    : "{$descBase} " . ($i + 1) . "/{$numParcelas}";

                $this->db->insert(
                    "INSERT INTO finance_installments
                     (contract_id, contract_item_id, descricao, numero_parcela, total_parcelas,
                      valor, valor_cobrado, data_vencimento, status, categoria)
                     VALUES (?,?,?,?,?,?,?,?,'pendente',?)",
                    [
                        $contractId,
                        $item['id'],
                        $descricao,
                        $i + 1,
                        $numParcelas,
                        $valorParcela,
                        $valorParcela,
                        $venc,
                        $categoria,
                    ]
                );
            }
        }
    }

    // ── Busca de alunos (JSON) ────────────────────────────────────────────────

    public function alunoSearch(): void
    {
        header('Content-Type: application/json');
        $q       = trim($_GET['q'] ?? '');
        $turmaId = (int)($_GET['turma_id'] ?? 0);
        $limit   = min((int)($_GET['limit'] ?? 20), 200);

        if ($turmaId) {
            // tabela é 'matricula' (singular), status 'ativa' — sem filtro de status para pegar todos
            $rows = $this->db->fetchAll(
                "SELECT DISTINCT a.id, a.nome, a.ra
                 FROM alunos a
                 INNER JOIN matricula m ON m.aluno_id = a.id AND m.turma_id = ?
                 WHERE a.ativo = 1
                 ORDER BY a.nome
                 LIMIT ?",
                [$turmaId, $limit]
            ) ?: [];
        } elseif (strlen($q) >= 2) {
            $like = '%' . $q . '%';
            $digits = preg_replace('/\D+/', '', $q) ?? '';
            $likeDigits = $digits !== '' ? ('%' . $digits . '%') : null;

            $sql = "SELECT DISTINCT a.id, a.nome, a.ra,
                           COALESCE(a.cpf, '') AS cpf,
                           COALESCE(t.nome, '') AS turma,
                           COALESCE(al.ano, '') AS ano_letivo,
                           COALESCE((
                               SELECT r.nome
                               FROM alunos_responsaveis ar
                               INNER JOIN responsaveis r ON r.id = ar.responsavel_id
                               WHERE ar.aluno_id = a.id
                               ORDER BY ar.is_financeiro DESC, ar.id ASC
                               LIMIT 1
                           ), '') AS responsavel_nome
                    FROM alunos a
                    LEFT JOIN matricula m ON m.aluno_id = a.id AND m.status = 'ativa'
                    LEFT JOIN turmas t ON t.id = m.turma_id
                    LEFT JOIN ano_letivo al ON al.id = m.ano_letivo_id
                    LEFT JOIN alunos_responsaveis ar2 ON ar2.aluno_id = a.id
                    LEFT JOIN responsaveis r2 ON r2.id = ar2.responsavel_id
                    WHERE a.ativo = 1
                      AND (
                            a.nome LIKE ?
                         OR a.ra LIKE ?
                         OR a.email LIKE ?
                         OR COALESCE(a.cpf, '') LIKE ?
                         OR r2.nome LIKE ?
                         OR COALESCE(r2.cpf, '') LIKE ?
                         OR REPLACE(REPLACE(REPLACE(COALESCE(a.cpf, ''), '.', ''), '-', ''), ' ', '') LIKE ?
                         OR REPLACE(REPLACE(REPLACE(COALESCE(r2.cpf, ''), '.', ''), '-', ''), ' ', '') LIKE ?
                      )
                    ORDER BY a.nome
                    LIMIT ?";

            $cpfNeedle = $likeDigits ?? $like;
            $rows = $this->db->fetchAll($sql, [
                $like, $like, $like, $like, $like, $like, $cpfNeedle, $cpfNeedle, $limit,
            ]) ?: [];
        } else {
            $rows = [];
        }
        echo json_encode($rows, JSON_UNESCAPED_UNICODE);
    }

    // ── Planos ───────────────────────────────────────────────────────────────

    public function plansIndex(): void
    {
        if (!$this->schemaGuard()) return;

        $anoLetivoId = (int)($_GET['ano_letivo_id'] ?? 0);
        $anos        = $this->db->fetchAll("SELECT id, ano FROM ano_letivo ORDER BY ano DESC") ?: [];
        $ciclos      = $this->db->fetchAll("SELECT id, nome FROM curso WHERE ativo = 1 ORDER BY ordem ASC, nome ASC") ?: [];
        $plans       = $this->planSvc->all($anoLetivoId ?: null, false);
        $hasUnidades = $this->db->fetch(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades'"
        );
        $unidades = $hasUnidades
            ? ($this->db->fetchAll("SELECT id, nome, razao_social FROM unidades WHERE ativo = 1 ORDER BY tipo DESC, nome ASC") ?: [])
            : [];
        $flash       = $this->getFlashMessage();
        $statusMessage = (string) ($_GET['msg'] ?? ($flash['message'] ?? ''));
        $statusType = (string) ($_GET['status_type'] ?? ($flash['type'] ?? ''));

        $this->viewWithLayout('admin', 'admin/finance/plans/index', $this->comFlash([
            'title'          => 'Planos educacionais',
            'page_title'     => 'Planos educacionais',
            'user'           => $this->auth->getUser(),
            'current_page'   => 'finance_plans',
            'plans'          => $plans,
            'anos_letivos'   => $anos,
            'ciclos'         => $ciclos,
            'unidades'       => $unidades,
            'ano_letivo_id'  => $anoLetivoId,
            'editar_id'      => (int) ($_GET['editar'] ?? 0),
            'csrf_token'     => $this->generateCsrfToken(),
            'status_message' => $statusMessage,
            'status_type'    => $statusType,
            'abrir_novo'     => isset($_GET['novo']),
        ]));
    }

    public function planCreate(): void
    {
        $this->redirect('/admin/finance/plans?novo=1');
    }

    public function planStore(): void
    {
        $ajax = $this->isAjaxRequest();
        if (!$this->contracts->schemaReady()) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Módulo financeiro não está pronto.'], 503);
                return;
            }
            $this->schemaGuard();
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Requisição inválida.'], 403);
                return;
            }
            $this->redirect('/admin/finance/plans');
            return;
        }
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $anoLetivoId = (int) ($_POST['ano_letivo_id'] ?? 0);
        if ($nome === '' || $anoLetivoId <= 0) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Preencha nome e ano letivo.'], 422);
                return;
            }
            $this->setFlashMessage('Preencha nome e ano letivo.', 'error');
            $this->redirect('/admin/finance/plans');
            return;
        }
        $id = $this->planSvc->create([
            'nome'          => $nome,
            'descricao'     => trim((string) ($_POST['descricao'] ?? '')) ?: null,
            'ano_letivo_id' => $anoLetivoId,
            'curso_id'      => (int) ($_POST['curso_id'] ?? 0) ?: null,
            'ativo'         => 1,
        ]);
        $this->planSvc->salvarCobranca($id, $_POST);
        $volta = '/admin/finance/plans?msg=' . rawurlencode('Plano salvo.') . '&status_type=success';
        if ($ajax) {
            $this->json([
                'success' => true,
                'id' => $id,
                'redirect' => URL . $volta,
            ]);
            return;
        }
        $this->redirect($volta);
    }

    public function planDados(int $id): void
    {
        if (!$this->contracts->schemaReady()) {
            $this->json(['success' => false, 'error' => 'Módulo financeiro não está pronto.'], 503);
            return;
        }
        $plan = $this->planSvc->findById($id);
        if (!$plan) {
            $this->json(['success' => false, 'error' => 'Plano não encontrado.'], 404);
            return;
        }
        $cobranca = $this->planSvc->cobrancaDoPlano($id);
        unset($plan['items'], $plan['total_plan']);
        $this->json(['success' => true, 'item' => $plan, 'cobranca' => $cobranca]);
    }

    public function planUpdate(int $id): void
    {
        $ajax = $this->isAjaxRequest();
        if (!$this->contracts->schemaReady()) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Módulo financeiro não está pronto.'], 503);
                return;
            }
            $this->schemaGuard();
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Requisição inválida.'], 403);
                return;
            }
            $this->redirect('/admin/finance/plans');
            return;
        }
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $anoLetivoId = (int) ($_POST['ano_letivo_id'] ?? 0);
        if ($nome === '' || $anoLetivoId <= 0) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Preencha nome e ano letivo.'], 422);
                return;
            }
            $this->setFlashMessage('Preencha nome e ano letivo.', 'error');
            $this->redirect('/admin/finance/plans/' . $id);
            return;
        }
        if (!$this->planSvc->update($id, [
            'nome' => $nome,
            'descricao' => trim((string) ($_POST['descricao'] ?? '')) ?: null,
            'ano_letivo_id' => $anoLetivoId,
            'curso_id' => (int) ($_POST['curso_id'] ?? 0) ?: null,
        ])) {
            if ($ajax) {
                $this->json(['success' => false, 'error' => 'Plano não encontrado.'], 404);
                return;
            }
            $this->setFlashMessage('Plano não encontrado.', 'error');
            $this->redirect('/admin/finance/plans');
            return;
        }
        $this->planSvc->salvarCobranca($id, $_POST);
        $volta = '/admin/finance/plans?msg=' . rawurlencode('Plano salvo.') . '&status_type=success';
        if ($ajax) {
            $this->json(['success' => true, 'redirect' => URL . $volta]);
            return;
        }
        $this->redirect($volta);
    }

    public function planShow(int $id): void
    {
        if (!$this->schemaGuard()) return;
        $plan = $this->planSvc->findById($id);
        if (!$plan) { $this->setFlashMessage('Plano não encontrado.', 'error'); $this->redirect('/admin/finance/plans'); return; }
        $this->redirect('/admin/finance/plans?editar=' . $id);
    }

    public function alunoResponsaveis(int $alunoId): void
    {
        header('Content-Type: application/json');
        $rows = $this->db->fetchAll(
            "SELECT r.id, r.nome, r.cpf, r.email, r.telefone, ar.tipo_vinculo, ar.is_financeiro
             FROM responsaveis r
             INNER JOIN alunos_responsaveis ar ON ar.responsavel_id = r.id
             WHERE ar.aluno_id = ? AND ar.ativo = 1
             ORDER BY ar.is_financeiro DESC, r.nome ASC",
            [$alunoId]
        ) ?: [];
        echo json_encode($rows);
        exit;
    }

    public function planItemStore(int $planId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/plans/{$planId}"); return; }
        if (!$this->planSvc->findById($planId)) {
            $this->setFlashMessage('Plano não encontrado.', 'error');
            $this->redirect('/admin/finance/plans');
            return;
        }
        $this->planSvc->addItem($planId, $_POST);
        $this->setFlashMessage('Item adicionado.', 'success');
        $this->redirect("/admin/finance/plans/{$planId}");
    }

    public function planItemDados(int $planId, int $itemId): void
    {
        if (!$this->contracts->schemaReady()) {
            $this->json(['success' => false, 'error' => 'Módulo financeiro não está pronto.'], 503);
            return;
        }
        $item = $this->planSvc->findItem($planId, $itemId);
        if ($item === null) {
            $this->json(['success' => false, 'error' => 'Item não encontrado.'], 404);
            return;
        }
        $this->json(['success' => true, 'item' => $item]);
    }

    public function planItemUpdate(int $planId, int $itemId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->redirect("/admin/finance/plans/{$planId}");
            return;
        }
        if (!$this->planSvc->updateItem($planId, $itemId, $_POST)) {
            $this->setFlashMessage('Item não encontrado.', 'error');
            $this->redirect("/admin/finance/plans/{$planId}");
            return;
        }
        $this->setFlashMessage('Item atualizado.', 'success');
        $this->redirect("/admin/finance/plans/{$planId}");
    }

    public function planItemDelete(int $planId, int $itemId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/plans/{$planId}"); return; }
        if (!$this->planSvc->removeItem($planId, $itemId)) {
            $this->setFlashMessage('Item não encontrado.', 'error');
            $this->redirect("/admin/finance/plans/{$planId}");
            return;
        }
        $this->setFlashMessage('Item removido.', 'success');
        $this->redirect("/admin/finance/plans/{$planId}");
    }

    public function planToggle(int $id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect('/admin/finance/plans'); return; }
        $this->planSvc->toggle($id);
        $this->redirect('/admin/finance/plans');
    }

    // ── Extrato do aluno ─────────────────────────────────────────────────────

    public function alunoParcelasVencidas(int $alunoId): void
    {
        header('Content-Type: application/json');
        if (!$this->schemaGuard()) { echo json_encode([]); return; }

        $rows = $this->db->fetchAll(
            "SELECT fi.id, fi.num_parcela, fi.descricao, fi.valor_cobrado AS valor_total, fi.data_vencimento
             FROM finance_installments fi
             INNER JOIN finance_contracts fc ON fc.id = fi.contract_id
             WHERE fc.aluno_id = ? AND fi.status = 'vencido'
             ORDER BY fi.data_vencimento ASC",
            [$alunoId]
        ) ?: [];

        echo json_encode($rows);
    }

    public function alunoResumoJson(int $alunoId): void
    {
        header('Content-Type: application/json');
        if (!$this->schemaGuard()) { echo json_encode(['error' => 'schema']); return; }

        $aluno = $this->db->fetch("SELECT id, nome, ra FROM alunos WHERE id = ?", [$alunoId]);
        if (!$aluno) { echo json_encode(['error' => 'not_found']); return; }

        $saldo = $this->ledgerSvc->getSaldo($alunoId);

        $catLabel = [
            'mensalidade'=>'Mensalidade','matricula'=>'Matrícula','material'=>'Material',
            'uniforme'=>'Uniforme','passeio'=>'Passeio','ingresso'=>'Ingresso',
            'evento'=>'Evento','outros'=>'Outros',
        ];

        // Parcelas do contrato
        $parcelas = $this->db->fetchAll(
            "SELECT fi.id, fi.descricao, fi.valor_cobrado AS valor_total, fi.data_vencimento,
                    fi.data_pagamento, fi.status, fi.forma_pagamento,
                    'parcela' AS tipo, NULL AS categoria
             FROM finance_installments fi
             INNER JOIN finance_contracts fc ON fc.id = fi.contract_id
             WHERE fc.aluno_id = ? AND fi.status <> 'cancelado'
             ORDER BY fi.data_vencimento ASC",
            [$alunoId]
        ) ?: [];

        // Cobranças avulsas
        $cobranças = [];
        $hasCh = $this->db->fetch("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'finance_charges'");
        if ($hasCh) {
            $cobranças = $this->db->fetchAll(
                "SELECT id, descricao, valor AS valor_total, data_vencimento,
                        data_pagamento, status, forma_pagamento,
                        'cobrança' AS tipo, categoria
                 FROM finance_charges
                 WHERE aluno_id = ? AND status <> 'cancelado'
                 ORDER BY data_vencimento ASC",
                [$alunoId]
            ) ?: [];
        }

        $faturas = array_merge($parcelas, $cobranças);
        usort($faturas, fn($a, $b) => strcmp($a['data_vencimento'] ?? '', $b['data_vencimento'] ?? ''));

        foreach ($faturas as &$f) {
            $f['categoria_label'] = $catLabel[$f['categoria'] ?? ''] ?? ucfirst((string)($f['categoria'] ?? ''));
        }
        unset($f);

        echo json_encode([
            'id'     => (int)$aluno['id'],
            'nome'   => $aluno['nome'],
            'ra'     => $aluno['ra'],
            'saldo'  => (float)$saldo,
            'faturas'=> $faturas,
        ]);
    }

    public function alunoExtrato(int $alunoId): void
    {
        if (!$this->schemaGuard()) return;

        $aluno = $this->db->fetch("SELECT * FROM alunos WHERE id = ?", [$alunoId]);
        if (!$aluno) { $this->setFlashMessage('Aluno não encontrado.', 'error'); $this->redirect('/admin/finance'); return; }

        $dataInicio = $_GET['data_inicio'] ?? null;
        $dataFim    = $_GET['data_fim']    ?? null;
        $extrato    = $this->ledgerSvc->getExtrato($alunoId, $dataInicio, $dataFim);
        $saldo      = $this->ledgerSvc->getSaldo($alunoId);

        $this->viewWithLayout('admin', 'admin/finance/aluno_extrato', [
            'title'        => 'Extrato — ' . $aluno['nome'],
            'page_title'   => 'Extrato Financeiro',
            'user'         => $this->auth->getUser(),
            'current_page' => 'finance',
            'aluno'        => $aluno,
            'extrato'      => $extrato,
            'saldo'        => $saldo,
            'data_inicio'  => $dataInicio,
            'data_fim'     => $dataFim,
            'csrf_token'   => $this->generateCsrfToken(),
        ]);
    }

    public function ledgerEstornar(int $ledgerId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect('/admin/finance'); return; }
        $user = $this->auth->getUser();
        if (!in_array($user['perfil_admin'] ?? '', ['coordenacao','direcao','dev'], true)) {
            $this->setFlashMessage('Sem permissão para estornar.', 'error');
            $this->redirect('/admin/finance'); return;
        }
        $entry  = $this->db->fetch("SELECT * FROM finance_ledger WHERE id = ?", [$ledgerId]);
        $motivo = trim($_POST['motivo'] ?? 'Estorno manual');
        $this->ledgerSvc->estornar($ledgerId, $motivo, $user['id']);
        $this->setFlashMessage('Estorno lançado.', 'success');
        $alunoId = $entry['aluno_id'] ?? 0;
        $this->redirect("/admin/finance/aluno/{$alunoId}/extrato");
    }

    // ── Cobranças avulsas ────────────────────────────────────────────────────

    public function chargesList(): void
    {
        if (!$this->schemaGuard()) return;

        $status    = $_GET['status']     ?? '';
        $categoria = $_GET['categoria']  ?? '';
        $turmaId   = (int)($_GET['turma_id']   ?? 0);
        $dataInicio = $_GET['data_inicio'] ?? '';
        $dataFim    = $_GET['data_fim']    ?? '';

        $where  = ['fc.status <> ?'];
        $params = ['cancelado'];

        if ($status)    { $where[] = 'fc.status = ?';              $params[] = $status; }
        if ($categoria) { $where[] = 'fc.categoria = ?';           $params[] = $categoria; }
        if ($dataInicio){ $where[] = 'fc.data_vencimento >= ?';    $params[] = $dataInicio; }
        if ($dataFim)   { $where[] = 'fc.data_vencimento <= ?';    $params[] = $dataFim; }
        if ($turmaId)   { $where[] = 'EXISTS (SELECT 1 FROM matricula m WHERE m.aluno_id = fc.aluno_id AND m.turma_id = ?)'; $params[] = $turmaId; }

        $charges = $this->db->fetchAll(
            "SELECT fc.*, a.nome AS aluno_nome,
                    (SELECT t.nome FROM matricula m2 INNER JOIN turmas t ON t.id = m2.turma_id
                     WHERE m2.aluno_id = fc.aluno_id ORDER BY m2.id DESC LIMIT 1) AS turma_nome
             FROM finance_charges fc
             INNER JOIN alunos a ON a.id = fc.aluno_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY fc.data_vencimento ASC, a.nome ASC",
            $params
        ) ?: [];

        $turmas = $this->db->fetchAll("SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome") ?: [];

        $this->viewWithLayout('admin', 'admin/finance/charges_list', $this->comFlash([
            'title'        => 'Cobrança',
            'page_title'   => 'Cobrança',
            'user'         => $this->auth->getUser(),
            'current_page' => 'finance_charges',
            'charges'      => $charges,
            'turmas'       => $turmas,
            'csrf_token'   => $this->generateCsrfToken(),
        ]));
    }

    public function chargePay(int $chargeId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->redirect('/admin/finance/charges'); return;
        }

        $charge = $this->db->fetch("SELECT * FROM finance_charges WHERE id = ?", [$chargeId]);
        if (!$charge || !in_array($charge['status'], ['pendente', 'vencido'])) {
            $this->setFlashMessage('Cobrança não encontrada ou já processada.', 'error');
            $this->redirect('/admin/finance/charges'); return;
        }

        $valorPago      = (float) str_replace(',', '.', $_POST['valor_pago'] ?? $charge['valor']);
        $dataPagamento  = $_POST['data_pagamento'] ?? date('Y-m-d');
        $formaPagamento = $_POST['forma_pagamento'] ?? 'outros';

        $this->db->update(
            "UPDATE finance_charges SET status = 'pago', valor_pago = ?, data_pagamento = ?, forma_pagamento = ? WHERE id = ?",
            [$valorPago, $dataPagamento, $formaPagamento, $chargeId]
        );

        // Lança crédito no ledger
        $this->ledgerSvc->lancar([
            'aluno_id'       => (int)$charge['aluno_id'],
            'tipo'           => 'credito',
            'categoria'      => $charge['categoria'],
            'descricao'      => 'Pagamento: ' . $charge['descricao'],
            'valor'          => $valorPago,
            'data_lancamento'=> $dataPagamento,
            'referencia_tipo'=> 'charge',
            'referencia_id'  => $chargeId,
            'observacoes'    => 'Via ' . $formaPagamento,
            'gerado_auto'    => 0,
        ]);

        $this->setFlashMessage('Pagamento registrado com sucesso.', 'success');
        $this->redirect('/admin/finance/charges');
    }

    public function chargeCreate(int $alunoId): void
    {
        if (!$this->schemaGuard()) return;
        $aluno = $this->db->fetch("SELECT * FROM alunos WHERE id = ?", [$alunoId]);
        if (!$aluno) { $this->redirect('/admin/finance'); return; }
        $anos  = $this->db->fetchAll("SELECT id, ano FROM ano_letivo ORDER BY ano DESC") ?: [];
        $this->viewWithLayout('admin', 'admin/finance/charge_create', [
            'title'        => 'Nova Cobrança — ' . $aluno['nome'],
            'page_title'   => 'Nova Cobrança Avulsa',
            'user'         => $this->auth->getUser(),
            'current_page' => 'finance',
            'aluno'        => $aluno,
            'anos_letivos' => $anos,
            'csrf_token'   => $this->generateCsrfToken(),
        ]);
    }

    public function chargeStore(int $alunoId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/aluno/{$alunoId}/charge"); return; }
        $user = $this->auth->getUser();

        $this->db->insert(
            "INSERT INTO finance_charges (aluno_id, ano_letivo_id, categoria, descricao, valor, data_vencimento, observacoes, criado_por, status)
             VALUES (?,?,?,?,?,?,?,'pendente')",
            [
                $alunoId,
                (int)($_POST['ano_letivo_id'] ?? 0) ?: null,
                $_POST['categoria'] ?? 'outros',
                trim($_POST['descricao'] ?? 'Cobrança'),
                (float)str_replace(',', '.', $_POST['valor'] ?? '0'),
                $_POST['data_vencimento'],
                trim($_POST['observacoes'] ?? '') ?: null,
                $user['id'] ?? null,
            ]
        );
        $chargeId = (int)$this->db->lastInsertId();

        // Lança no extrato
        $charge = $this->db->fetch("SELECT * FROM finance_charges WHERE id = ?", [$chargeId]);
        if ($charge) $this->ledgerSvc->lancarDebitoAvulso($charge);

        $this->setFlashMessage('Cobrança avulsa criada.', 'success');
        $this->redirect("/admin/finance/aluno/{$alunoId}/extrato");
    }

    // ── Cobranças em lote ────────────────────────────────────────────────────

    public function chargeBatch(): void
    {
        if (!$this->schemaGuard()) return;

        $anos   = $this->db->fetchAll("SELECT id, ano, ativo FROM ano_letivo ORDER BY ano DESC") ?: [];
        $turmas = $this->db->fetchAll(
            "SELECT t.id, t.nome, s.nome AS serie
             FROM turmas t
             LEFT JOIN serie s ON s.id = t.serie_id
             WHERE t.ativo = 1
             ORDER BY t.nome"
        ) ?: [];

        $hasUnidades = $this->db->fetch(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades'"
        );
        $unidades = $hasUnidades
            ? ($this->db->fetchAll("SELECT id, nome, razao_social FROM unidades WHERE ativo = 1 ORDER BY nome") ?: [])
            : [];

        $this->viewWithLayout('admin', 'admin/finance/charge_batch', [
            'title'        => 'Cobrança em Lote',
            'page_title'   => 'Cobrança em Lote',
            'user'         => $this->auth->getUser(),
            'current_page' => 'finance_charge_batch',
            'turmas'       => $turmas,
            'anos_letivos' => $anos,
            'unidades'     => $unidades,
            'csrf_token'   => $this->generateCsrfToken(),
        ]);
    }

    public function chargeBatchStore(): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->redirect('/admin/finance/charges/batch');
            return;
        }

        $user        = $this->auth->getUser();
        $modo        = $_POST['modo'] ?? 'turma';
        $categoria   = $_POST['categoria']       ?? 'outros';
        $descricao   = trim($_POST['descricao']  ?? 'Cobrança');
        $valor       = (float)str_replace(['.', ','], ['', '.'], $_POST['valor'] ?? '0');
        $vencimento  = $_POST['data_vencimento'] ?? date('Y-m-d');
        $anoLetivoId = (int)($_POST['ano_letivo_id'] ?? 0) ?: null;
        $unidadeId   = (int)($_POST['unidade_id'] ?? 0) ?: null;
        $obs         = trim($_POST['observacoes'] ?? '') ?: null;
        $batchId     = bin2hex(random_bytes(16)); // UUID-like para agrupar o lote

        // Resolve lista de aluno_ids
        if ($modo === 'individual') {
            $raw = trim($_POST['aluno_ids_raw'] ?? '');
            $alunoIds = array_filter(array_map('intval', explode(',', $raw)));
        } else {
            $turmaId  = (int)($_POST['turma_id'] ?? 0);
            $checked  = array_map('intval', $_POST['aluno_ids'] ?? []);
            $alunoIds = array_filter($checked);
        }

        if (empty($alunoIds) || $valor <= 0) {
            $this->setFlashMessage('Nenhum aluno selecionado ou valor inválido.', 'error');
            $this->redirect('/admin/finance/charges/batch');
            return;
        }

        // Verifica se unidade_id e batch_id existem na tabela
        $hasBatch = $this->db->fetch(
            "SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'finance_charges' AND COLUMN_NAME = 'batch_id'"
        );

        $count = 0;
        foreach ($alunoIds as $alunoId) {
            if ($hasBatch) {
                $chargeId = (int)$this->db->insert(
                    "INSERT INTO finance_charges
                        (aluno_id, ano_letivo_id, categoria, descricao, valor, data_vencimento,
                         unidade_id, batch_id, observacoes, criado_por, status)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?)",
                    [$alunoId, $anoLetivoId, $categoria, $descricao, $valor, $vencimento,
                     $unidadeId, $batchId, $obs, $user['id'] ?? null, 'pendente']
                );
            } else {
                $chargeId = (int)$this->db->insert(
                    "INSERT INTO finance_charges
                        (aluno_id, ano_letivo_id, categoria, descricao, valor, data_vencimento,
                         observacoes, criado_por, status)
                     VALUES (?,?,?,?,?,?,?,?,?)",
                    [$alunoId, $anoLetivoId, $categoria, $descricao, $valor, $vencimento,
                     $obs, $user['id'] ?? null, 'pendente']
                );
            }
            $charge   = $this->db->fetch("SELECT * FROM finance_charges WHERE id = ?", [$chargeId]);
            if ($charge) $this->ledgerSvc->lancarDebitoAvulso($charge);
            $count++;
        }

        $this->setFlashMessage(
            "{$count} cobrança(s) de R$ " . number_format($valor, 2, ',', '.') . " criada(s) com sucesso.",
            'success'
        );
        $this->redirect('/admin/finance');
    }

    // ── Busca alunos por turma (para charge batch) ────────────────────────────

    public function alunoSearchByTurma(): void
    {
        header('Content-Type: application/json');
        $turmaId = (int)($_GET['turma_id'] ?? 0);
        $q       = trim($_GET['q'] ?? '');
        $limit   = min((int)($_GET['limit'] ?? 50), 200);

        if ($turmaId) {
            $rows = $this->db->fetchAll(
                "SELECT a.id, a.nome, a.ra
                 FROM alunos a
                 INNER JOIN turma_alunos ta ON ta.aluno_id = a.id
                 WHERE ta.turma_id = ? AND a.ativo = 1
                 ORDER BY a.nome
                 LIMIT ?",
                [$turmaId, $limit]
            ) ?: [];
        } elseif ($q !== '') {
            $rows = $this->db->fetchAll(
                "SELECT id, nome, ra FROM alunos WHERE ativo = 1 AND (nome LIKE ? OR ra LIKE ?) ORDER BY nome LIMIT ?",
                ["%{$q}%", "%{$q}%", $limit]
            ) ?: [];
        } else {
            $rows = [];
        }

        echo json_encode($rows);
        exit;
    }

    // ── Renegociação ─────────────────────────────────────────────────────────

    public function renegotiationCreate(int $contractId): void
    {
        if (!$this->schemaGuard()) return;
        $user     = $this->auth->getUser();
        if (!in_array($user['perfil_admin'] ?? '', ['coordenacao','direcao','dev'], true)) {
            $this->setFlashMessage('Sem permissão para renegociar.', 'error');
            $this->redirect("/admin/finance/contracts/{$contractId}"); return;
        }
        $contract = $this->contracts->findById($contractId);
        if (!$contract) { $this->redirect('/admin/finance/contracts'); return; }

        $vencidas = $this->installments->list(['status' => 'vencido', 'contract_id' => $contractId], 100);
        $totalDivida = array_sum(array_column($vencidas, 'valor_cobrado'));

        $this->viewWithLayout('admin', 'admin/finance/renegotiation_create', [
            'title'        => 'Renegociação — Contrato #' . $contractId,
            'page_title'   => 'Renegociação',
            'user'         => $user,
            'current_page' => 'finance',
            'contract'     => $contract,
            'vencidas'     => $vencidas,
            'total_divida' => $totalDivida,
            'csrf_token'   => $this->generateCsrfToken(),
        ]);
    }

    public function renegotiationStore(int $contractId): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) { $this->redirect("/admin/finance/contracts/{$contractId}"); return; }
        $user = $this->auth->getUser();
        if (!in_array($user['perfil_admin'] ?? '', ['coordenacao','direcao','dev'], true)) {
            $this->setFlashMessage('Sem permissão.', 'error'); $this->redirect("/admin/finance/contracts/{$contractId}"); return;
        }
        $contract = $this->contracts->findById($contractId);

        $totalDivida    = (float)str_replace(',', '.', $_POST['valor_total_divida'] ?? '0');
        $entrada        = (float)str_replace(',', '.', $_POST['valor_entrada'] ?? '0');
        $parcelado      = round($totalDivida - $entrada, 2);
        $numParcelas    = max(1, (int)($_POST['num_parcelas'] ?? 1));
        $diaVenc        = (int)($_POST['dia_vencimento'] ?? 10);
        $mesInicio      = (int)($_POST['mes_inicio'] ?? date('n'));
        $anoInicio      = (int)($_POST['ano_inicio'] ?? date('Y'));

        $this->db->insert(
            "INSERT INTO finance_renegotiations
             (aluno_id, contract_id, valor_total_divida, valor_entrada, valor_parcelado, num_parcelas, dia_vencimento, mes_inicio, ano_inicio, observacoes, criado_por, aprovado_por)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
            [
                $contract['aluno_id'], $contractId, $totalDivida, $entrada, $parcelado,
                $numParcelas, $diaVenc, $mesInicio, $anoInicio,
                trim($_POST['observacoes'] ?? '') ?: null,
                $user['id'], $user['id'],
            ]
        );

        // Gera novas parcelas para o valor parcelado
        $valorParcela = round($parcelado / $numParcelas, 2);
        for ($i = 0; $i < $numParcelas; $i++) {
            $mes = (($mesInicio - 1 + $i) % 12) + 1;
            $ano = $anoInicio + (int)floor(($mesInicio - 1 + $i) / 12);
            $venc = sprintf('%04d-%02d-%02d', $ano, $mes, $diaVenc);
            $this->db->insert(
                "INSERT INTO finance_installments (contract_id, descricao, numero_parcela, total_parcelas, valor, valor_cobrado, data_vencimento, status, categoria)
                 VALUES (?,?,?,?,?,?,?,'pendente','outros')",
                [$contractId, 'Renegociação ' . ($i + 1) . '/' . $numParcelas, $i + 1, $numParcelas, $valorParcela, $valorParcela, $venc]
            );
        }

        $this->svc->audit('renegotiation', $contractId, 'renegociado', null, ['valor' => $totalDivida], $user);
        $this->setFlashMessage('Renegociação criada. ' . $numParcelas . ' nova(s) parcela(s) gerada(s).', 'success');
        $this->redirect("/admin/finance/contracts/{$contractId}");
    }
}
}

if (!class_exists('FinanceController', false) && class_exists(__NAMESPACE__ . '\\FinanceController', false)) {
    class_alias(__NAMESPACE__ . '\\FinanceController', 'FinanceController');
}
