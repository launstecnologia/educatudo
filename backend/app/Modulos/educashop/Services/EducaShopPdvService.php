<?php

namespace App\Modulos\EducaShop\Services;

use App\Core\Database;
use App\Modulos\EducaShop\Models\EducaShopPedidoModel;

class EducaShopPdvService
{
    private Database $db;
    private EducaShopPedidoModel $pedidoModel;
    private EducaShopEstoqueService $estoqueService;
    private EducaShopProdutoService $produtoService;
    private EducaShopPedidoService $pedidoService;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->pedidoModel = new EducaShopPedidoModel($this->db);
        $this->estoqueService = new EducaShopEstoqueService($this->db);
        $this->produtoService = new EducaShopProdutoService();
        $this->pedidoService = new EducaShopPedidoService($this->db);
    }

    /**
     * @return list<array{tipo:string,id:int,nome:string,extra?:string,filhos?:list<array{id:int,nome:string}>}>
     */
    public function buscarCompradores(string $termo, int $limite = 20): array
    {
        $termo = trim($termo);
        if (mb_strlen($termo) < 2) {
            return [];
        }
        $limite = max(1, min(40, $limite));
        $like = '%' . $termo . '%';
        $saida = [];

        $alunos = $this->db->fetchAll(
            "SELECT a.id, a.nome, t.nome AS turma_nome
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE a.ativo = 1 AND a.nome LIKE :q
             ORDER BY a.nome ASC
             LIMIT {$limite}",
            ['q' => $like]
        );
        foreach ($alunos as $a) {
            $turma = trim((string) ($a['turma_nome'] ?? ''));
            $saida[] = [
                'tipo' => 'aluno',
                'id' => (int) $a['id'],
                'nome' => (string) $a['nome'],
                'extra' => $turma !== '' ? $turma : 'Aluno',
            ];
        }

        $pais = $this->db->fetchAll(
            "SELECT r.id, r.nome, r.email
             FROM responsaveis r
             WHERE r.ativo = 1 AND (r.nome LIKE :q OR r.email LIKE :q2)
             ORDER BY r.nome ASC
             LIMIT {$limite}",
            ['q' => $like, 'q2' => $like]
        );
        foreach ($pais as $p) {
            $filhos = $this->filhosDoResponsavel((int) $p['id']);
            $saida[] = [
                'tipo' => 'pai',
                'id' => (int) $p['id'],
                'nome' => (string) $p['nome'],
                'extra' => 'Responsável' . ($filhos !== [] ? ' · ' . count($filhos) . ' filho(s)' : ''),
                'filhos' => $filhos,
            ];
        }

        return $saida;
    }

    /** @return list<array{id:int,nome:string}> */
    public function filhosDoResponsavel(int $responsavelId): array
    {
        if ($responsavelId <= 0) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT a.id, a.nome
             FROM alunos a
             INNER JOIN alunos_responsaveis ar ON ar.aluno_id = a.id AND ar.ativo = 1
             WHERE ar.responsavel_id = :rid AND a.ativo = 1
             ORDER BY a.nome ASC",
            ['rid' => $responsavelId]
        );
        $lista = [];
        foreach ($rows as $r) {
            $lista[] = ['id' => (int) $r['id'], 'nome' => (string) $r['nome']];
        }
        return $lista;
    }

    /**
     * @param list<array{produto_id:int|string,quantidade:int|string}> $itens
     * @return array{success:bool,error?:string,pedido_id?:int,numero?:string}
     */
    public function vender(
        string $compradorTipo,
        int $compradorId,
        ?int $alunoVinculoId,
        array $itens,
        string $formaRecebimento,
        ?int $adminId = null,
        ?string $observacoes = null
    ): array {
        $compradorTipo = $compradorTipo === 'pai' ? 'pai' : 'aluno';
        if ($compradorId <= 0) {
            return ['success' => false, 'error' => 'Selecione o aluno ou o responsável.'];
        }
        if (!$this->pedidoService->lojaOperacional()) {
            return ['success' => false, 'error' => 'A loja está inativa. Ative em Configurações.'];
        }

        $formas = [
            'dinheiro' => ['forma' => 'dinheiro', 'billing' => 'DINHEIRO', 'rotulo' => 'dinheiro'],
            'cartao' => ['forma' => 'cartao', 'billing' => 'CARTAO_MAQUININHA', 'rotulo' => 'cartão na maquininha'],
        ];
        $formaKey = strtolower(trim($formaRecebimento));
        if (!isset($formas[$formaKey])) {
            return ['success' => false, 'error' => 'Informe se o pagamento foi em dinheiro ou cartão na maquininha.'];
        }
        $forma = $formas[$formaKey];

        if ($compradorTipo === 'aluno') {
            $aluno = $this->db->fetch('SELECT id, nome FROM alunos WHERE id = :id AND ativo = 1', ['id' => $compradorId]);
            if (!$aluno) {
                return ['success' => false, 'error' => 'Aluno não encontrado.'];
            }
            $alunoVinculoId = $compradorId;
            $nomeComprador = (string) $aluno['nome'];
        } else {
            $resp = $this->db->fetch('SELECT id, nome FROM responsaveis WHERE id = :id AND ativo = 1', ['id' => $compradorId]);
            if (!$resp) {
                return ['success' => false, 'error' => 'Responsável não encontrado.'];
            }
            $alunoVinculoId = (int) ($alunoVinculoId ?? 0);
            if ($alunoVinculoId <= 0) {
                return ['success' => false, 'error' => 'Selecione o aluno vinculado a esta venda.'];
            }
            $filhos = array_column($this->filhosDoResponsavel($compradorId), 'id');
            if (!in_array($alunoVinculoId, $filhos, true)) {
                return ['success' => false, 'error' => 'O aluno selecionado não está vinculado a este responsável.'];
            }
            $nomeComprador = (string) $resp['nome'];
        }

        try {
            $linhas = $this->normalizarItens($itens);
        } catch (\InvalidArgumentException $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
        if ($linhas === []) {
            return ['success' => false, 'error' => 'Adicione ao menos um produto.'];
        }

        $subtotal = 0;
        foreach ($linhas as $linha) {
            $subtotal += $linha['total_centavos'];
        }

        $obsBase = 'PDV presencial (' . $forma['rotulo'] . ') — ' . ($compradorTipo === 'pai' ? 'responsável' : 'aluno') . ': ' . $nomeComprador;
        if ($adminId !== null && $adminId > 0) {
            $obsBase .= ' · admin #' . $adminId;
        }
        $obsBase .= ' · ' . date('d/m/Y H:i');
        if ($observacoes !== null && trim($observacoes) !== '') {
            $obsBase .= "\n" . mb_substr(trim($observacoes), 0, 500);
        }

        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            $numero = 'PDV' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
            $valorReais = round($subtotal / 100, 2);
            $chargeId = $this->criarCharge($pdo, $alunoVinculoId, $numero, $valorReais);

            $pedidoId = $this->criarPedidoPdv($pdo, [
                'numero' => $numero,
                'comprador_tipo' => $compradorTipo,
                'comprador_id' => $compradorId,
                'aluno_vinculo_id' => $alunoVinculoId,
                'status_comercial' => 'confirmado',
                'status_financeiro' => 'pendente',
                'status_atendimento' => 'nao_iniciado',
                'subtotal_centavos' => $subtotal,
                'total_centavos' => $subtotal,
                'finance_charge_id' => $chargeId > 0 ? $chargeId : null,
                'billing_type' => $forma['billing'],
                'observacoes' => $obsBase,
                'origem' => 'pdv',
            ]);

            foreach ($linhas as $linha) {
                $stProd = $pdo->prepare('SELECT * FROM educashop_produtos WHERE id = ? FOR UPDATE');
                $stProd->execute([(int) $linha['produto_id']]);
                $produto = $stProd->fetch(\PDO::FETCH_ASSOC);
                if (!$produto || ($produto['status'] ?? '') !== 'ativo') {
                    throw new \RuntimeException('Produto indisponível: ' . $linha['nome']);
                }
                if (!empty($produto['controla_estoque'])) {
                    $disp = EducaShopEstoqueService::disponivel($produto);
                    if ($disp < (int) $linha['quantidade']) {
                        throw new \RuntimeException('Estoque insuficiente para: ' . $linha['nome']);
                    }
                }
                $this->estoqueService->reservar($pdo, $produto, (int) $linha['quantidade'], $pedidoId);
                $this->pedidoModel->adicionarItem([
                    'pedido_id' => $pedidoId,
                    'produto_id' => (int) $linha['produto_id'],
                    'nome_snapshot' => (string) $linha['nome'],
                    'sku_snapshot' => $produto['sku'] ?? null,
                    'tipo_snapshot' => (string) ($produto['tipo'] ?? 'fisico'),
                    'quantidade' => (int) $linha['quantidade'],
                    'preco_unitario_centavos' => (int) $linha['preco_centavos'],
                    'total_centavos' => (int) $linha['total_centavos'],
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage() ?: 'Falha ao registrar a venda.'];
        }

        $baixa = $this->pedidoService->baixarPagamentoPresencial($pedidoId, $formaKey, $adminId);
        if (!($baixa['success'] ?? false)) {
            $this->pedidoService->cancelarPedido($pedidoId, 'PDV: falha na baixa — estoque liberado');
            return [
                'success' => false,
                'error' => 'Não foi possível baixar o pagamento. A reserva foi liberada — tente de novo.',
            ];
        }

        return ['success' => true, 'pedido_id' => $pedidoId, 'numero' => $numero ?? ''];
    }

    /**
     * @param list<array{produto_id:int|string,quantidade:int|string}> $itens
     * @return list<array{produto_id:int,nome:string,quantidade:int,preco_centavos:int,total_centavos:int}>
     */
    private function normalizarItens(array $itens): array
    {
        $agrupado = [];
        foreach ($itens as $item) {
            $pid = (int) ($item['produto_id'] ?? 0);
            $qtd = (int) ($item['quantidade'] ?? 0);
            if ($pid <= 0 || $qtd <= 0) {
                continue;
            }
            $agrupado[$pid] = ($agrupado[$pid] ?? 0) + $qtd;
        }
        $saida = [];
        foreach ($agrupado as $pid => $qtd) {
            $produto = $this->produtoService->findById((int) $pid);
            if (!$produto || ($produto['status'] ?? '') !== 'ativo') {
                throw new \InvalidArgumentException('Produto inválido no carrinho do PDV.');
            }
            $preco = (int) ($produto['preco_centavos'] ?? 0);
            if ($preco <= 0) {
                throw new \InvalidArgumentException('Produto sem preço: ' . ($produto['nome'] ?? $pid));
            }
            $saida[] = [
                'produto_id' => (int) $pid,
                'nome' => (string) $produto['nome'],
                'quantidade' => (int) $qtd,
                'preco_centavos' => $preco,
                'total_centavos' => $preco * (int) $qtd,
            ];
        }
        return $saida;
    }

    private function criarCharge(\PDO $pdo, int $alunoId, string $numero, float $valorReais): int
    {
        try {
            $st = $pdo->prepare(
                "INSERT INTO finance_charges
                    (aluno_id, categoria, descricao, valor, data_vencimento, status, observacoes, criado_por)
                 VALUES (?, 'educashop', ?, ?, CURDATE(), 'pendente', ?, ?)"
            );
            $st->execute([$alunoId, 'EducaShop PDV ' . $numero, $valorReais, 'Venda PDV ' . $numero, $alunoId]);
            return (int) $pdo->lastInsertId();
        } catch (\Throwable $e) {
            try {
                $st = $pdo->prepare(
                    "INSERT INTO finance_charges
                        (aluno_id, categoria, descricao, valor, data_vencimento, status, observacoes, criado_por)
                     VALUES (?, 'outros', ?, ?, CURDATE(), 'pendente', ?, ?)"
                );
                $st->execute([$alunoId, 'EducaShop PDV ' . $numero, $valorReais, 'Venda PDV ' . $numero, $alunoId]);
                return (int) $pdo->lastInsertId();
            } catch (\Throwable $e2) {
                return 0;
            }
        }
    }

    /** @param array<string,mixed> $dados */
    private function criarPedidoPdv(\PDO $pdo, array $dados): int
    {
        try {
            $st = $pdo->prepare(
                'INSERT INTO educashop_pedidos
                    (numero, comprador_tipo, comprador_id, aluno_vinculo_id, status_comercial, status_financeiro, status_atendimento,
                     subtotal_centavos, total_centavos, finance_charge_id, billing_type, observacoes, origem)
                 VALUES
                    (:numero, :comprador_tipo, :comprador_id, :aluno_vinculo_id, :status_comercial, :status_financeiro, :status_atendimento,
                     :subtotal_centavos, :total_centavos, :finance_charge_id, :billing_type, :observacoes, :origem)'
            );
            $st->execute($dados);
            return (int) $pdo->lastInsertId();
        } catch (\Throwable $e) {
            // Migration PDV ainda não aplicada: cai no schema antigo (só aluno).
            if (($dados['comprador_tipo'] ?? '') === 'pai') {
                throw new \RuntimeException('Para vender a responsável, rode a migration do EducaShop PDV.');
            }
            $st = $pdo->prepare(
                'INSERT INTO educashop_pedidos
                    (numero, comprador_tipo, comprador_id, status_comercial, status_financeiro, status_atendimento,
                     subtotal_centavos, total_centavos, finance_charge_id, billing_type, observacoes)
                 VALUES
                    (:numero, :comprador_tipo, :comprador_id, :status_comercial, :status_financeiro, :status_atendimento,
                     :subtotal_centavos, :total_centavos, :finance_charge_id, :billing_type, :observacoes)'
            );
            $st->execute([
                'numero' => $dados['numero'],
                'comprador_tipo' => 'aluno',
                'comprador_id' => $dados['comprador_id'],
                'status_comercial' => $dados['status_comercial'],
                'status_financeiro' => $dados['status_financeiro'],
                'status_atendimento' => $dados['status_atendimento'],
                'subtotal_centavos' => $dados['subtotal_centavos'],
                'total_centavos' => $dados['total_centavos'],
                'finance_charge_id' => $dados['finance_charge_id'],
                'billing_type' => $dados['billing_type'],
                'observacoes' => $dados['observacoes'],
            ]);
            return (int) $pdo->lastInsertId();
        }
    }
}
