<?php

namespace App\Modulos\EducaShop\Services;

use App\Core\Database;
use App\Modulos\EducaShop\Models\EducaShopCarrinhoModel;
use App\Modulos\EducaShop\Models\EducaShopPedidoModel;

class EducaShopPedidoService
{
    private Database $db;
    private EducaShopCarrinhoModel $carrinhoModel;
    private EducaShopPedidoModel $pedidoModel;
    private EducaShopEstoqueService $estoqueService;
    private EducaShopCarrinhoService $carrinhoService;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->carrinhoModel = new EducaShopCarrinhoModel($this->db);
        $this->pedidoModel = new EducaShopPedidoModel($this->db);
        $this->estoqueService = new EducaShopEstoqueService($this->db);
        $this->carrinhoService = new EducaShopCarrinhoService($this->carrinhoModel);
    }

    public function obterConfig(): array
    {
        try {
            $row = $this->db->fetch('SELECT * FROM educashop_config WHERE id = 1');
            return $row ?: [
                'nome_loja' => 'EducaShop',
                'ativa' => 0,
                'pedido_minimo_centavos' => 0,
                'prazo_reserva_minutos' => 30,
            ];
        } catch (\Throwable $e) {
            return [
                'nome_loja' => 'EducaShop',
                'ativa' => 0,
                'pedido_minimo_centavos' => 0,
                'prazo_reserva_minutos' => 30,
            ];
        }
    }

    public function salvarConfig(array $input): array
    {
        $nome = mb_substr(trim((string) ($input['nome_loja'] ?? 'EducaShop')), 0, 120) ?: 'EducaShop';
        $ativa = !empty($input['ativa']) ? 1 : 0;
        $minimo = max(0, (int) ($input['pedido_minimo_centavos'] ?? 0));
        $prazo = max(5, min(240, (int) ($input['prazo_reserva_minutos'] ?? 30)));
        $this->db->query(
            'INSERT INTO educashop_config (id, nome_loja, ativa, pedido_minimo_centavos, prazo_reserva_minutos)
             VALUES (1, :nome, :ativa, :minimo, :prazo)
             ON DUPLICATE KEY UPDATE
                nome_loja = VALUES(nome_loja),
                ativa = VALUES(ativa),
                pedido_minimo_centavos = VALUES(pedido_minimo_centavos),
                prazo_reserva_minutos = VALUES(prazo_reserva_minutos),
                updated_at = NOW()',
            ['nome' => $nome, 'ativa' => $ativa, 'minimo' => $minimo, 'prazo' => $prazo]
        );
        return ['success' => true];
    }

    public function lojaOperacional(): bool
    {
        $cfg = $this->obterConfig();
        return !empty($cfg['ativa']);
    }

    /**
     * @return array{success:bool,error?:string,pedido_id?:int,numero?:string}
     */
    public function checkout(string $compradorTipo, int $compradorId, ?string $observacoes = null): array
    {
        if ($compradorTipo !== 'aluno' || $compradorId <= 0) {
            return ['success' => false, 'error' => 'Comprador inválido.'];
        }
        if (!$this->lojaOperacional()) {
            return ['success' => false, 'error' => 'A loja está temporariamente indisponível.'];
        }

        $montagem = $this->carrinhoService->montar($compradorTipo, $compradorId);
        if ($montagem['itens'] === []) {
            return ['success' => false, 'error' => 'Carrinho vazio.'];
        }
        foreach ($montagem['itens'] as $item) {
            if (!empty($item['indisponivel'])) {
                return ['success' => false, 'error' => 'Há itens indisponíveis no carrinho. Atualize as quantidades.'];
            }
        }

        $cfg = $this->obterConfig();
        $minimo = (int) ($cfg['pedido_minimo_centavos'] ?? 0);
        if ($minimo > 0 && $montagem['total_centavos'] < $minimo) {
            return ['success' => false, 'error' => 'Pedido mínimo: R$ ' . number_format($minimo / 100, 2, ',', '.')];
        }

        $prazoMin = max(5, (int) ($cfg['prazo_reserva_minutos'] ?? 30));
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            $numero = $this->gerarNumero();
            $expira = (new \DateTimeImmutable('now'))->modify('+' . $prazoMin . ' minutes')->format('Y-m-d H:i:s');
            $valorReais = round($montagem['total_centavos'] / 100, 2);

            $chargeId = null;
            try {
                $stCharge = $pdo->prepare(
                    "INSERT INTO finance_charges
                        (aluno_id, categoria, descricao, valor, data_vencimento, status, observacoes, criado_por)
                     VALUES (?, 'educashop', ?, ?, DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'pendente', ?, ?)"
                );
                $stCharge->execute([
                    $compradorId,
                    'EducaShop pedido ' . $numero,
                    $valorReais,
                    'Pedido EducaShop ' . $numero,
                    $compradorId,
                ]);
                $chargeId = (int) $pdo->lastInsertId();
            } catch (\Throwable $e) {
                // fallback sem categoria educashop (migration ainda não rodou)
                $stCharge = $pdo->prepare(
                    "INSERT INTO finance_charges
                        (aluno_id, categoria, descricao, valor, data_vencimento, status, observacoes, criado_por)
                     VALUES (?, 'outros', ?, ?, DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'pendente', ?, ?)"
                );
                $stCharge->execute([
                    $compradorId,
                    'EducaShop pedido ' . $numero,
                    $valorReais,
                    'Pedido EducaShop ' . $numero,
                    $compradorId,
                ]);
                $chargeId = (int) $pdo->lastInsertId();
            }

            $pedidoId = $this->pedidoModel->criar([
                'numero' => $numero,
                'comprador_tipo' => $compradorTipo,
                'comprador_id' => $compradorId,
                'status_comercial' => 'confirmado',
                'status_financeiro' => 'pendente',
                'status_atendimento' => 'nao_iniciado',
                'subtotal_centavos' => $montagem['subtotal_centavos'],
                'total_centavos' => $montagem['total_centavos'],
                'finance_charge_id' => $chargeId > 0 ? $chargeId : null,
                'reserva_expira_em' => $expira,
                'observacoes' => $observacoes !== null ? mb_substr(trim($observacoes), 0, 2000) : null,
            ]);

            foreach ($montagem['itens'] as $item) {
                $stProd = $pdo->prepare('SELECT * FROM educashop_produtos WHERE id = ? FOR UPDATE');
                $stProd->execute([(int) $item['produto_id']]);
                $produto = $stProd->fetch(\PDO::FETCH_ASSOC);
                if (!$produto || ($produto['status'] ?? '') !== 'ativo') {
                    throw new \RuntimeException('Produto indisponível: ' . $item['nome']);
                }
                $this->estoqueService->reservar($pdo, $produto, (int) $item['quantidade'], $pedidoId);
                $this->pedidoModel->adicionarItem([
                    'pedido_id' => $pedidoId,
                    'produto_id' => (int) $item['produto_id'],
                    'nome_snapshot' => (string) $item['nome'],
                    'sku_snapshot' => $produto['sku'] ?? null,
                    'tipo_snapshot' => (string) ($produto['tipo'] ?? 'fisico'),
                    'quantidade' => (int) $item['quantidade'],
                    'preco_unitario_centavos' => (int) $item['preco_centavos'],
                    'total_centavos' => (int) $item['total_centavos'],
                ]);
            }

            $carrinhoId = (int) ($montagem['carrinho']['id'] ?? 0);
            if ($carrinhoId > 0) {
                $this->carrinhoModel->limparItens($carrinhoId);
                $this->carrinhoModel->atualizarStatus($carrinhoId, 'convertido');
            }

            $pdo->commit();
            return ['success' => true, 'pedido_id' => $pedidoId, 'numero' => $numero];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage() ?: 'Falha ao finalizar pedido.'];
        }
    }

    public function findParaAluno(int $pedidoId, int $alunoId): ?array
    {
        $pedido = $this->pedidoModel->findByIdForComprador($pedidoId, 'aluno', $alunoId);
        if (!$pedido) {
            return null;
        }
        $pedido['itens'] = $this->pedidoModel->listarItens($pedidoId);
        $pedido['pagamento'] = $this->pedidoModel->findPagamentoPendente($pedidoId);
        return $pedido;
    }

    public function findAdmin(int $pedidoId): ?array
    {
        $pedido = $this->pedidoModel->findById($pedidoId);
        if (!$pedido) {
            return null;
        }
        $pedido['itens'] = $this->pedidoModel->listarItens($pedidoId);
        return $pedido;
    }

    /** @return list<array<string,mixed>> */
    public function listarAdmin(): array
    {
        return $this->pedidoModel->listarAdmin(100);
    }

    /** @return array<string,mixed> */
    public function resumoFinanceiro(): array
    {
        $resumo = $this->pedidoModel->resumoFinanceiro();
        $pago = max(0, (int) ($resumo['qtd_pago'] ?? 0));
        $recebido = max(0, (int) ($resumo['recebido_centavos'] ?? 0));
        $resumo['ticket_medio_centavos'] = $pago > 0 ? (int) round($recebido / $pago) : 0;
        return $resumo;
    }

    /** @return list<array<string,mixed>> */
    public function listarDoAluno(int $alunoId): array
    {
        return $this->pedidoModel->listarDoComprador('aluno', $alunoId, 50);
    }

    public function atualizarAtendimento(int $pedidoId, string $status): array
    {
        if (!in_array($status, ['nao_iniciado', 'separacao', 'retirada', 'entregue', 'cancelado'], true)) {
            return ['success' => false, 'error' => 'Status inválido.'];
        }
        $pedido = $this->pedidoModel->findById($pedidoId);
        if (!$pedido) {
            return ['success' => false, 'error' => 'Pedido não encontrado.'];
        }
        $campos = ['status_atendimento' => $status];
        if ($status === 'entregue') {
            $campos['status_comercial'] = 'concluido';
        }
        $this->pedidoModel->atualizar($pedidoId, $campos);
        return ['success' => true];
    }

    /**
     * Baixa presencial: dinheiro ou cartão na maquininha.
     *
     * @return array{success:bool,error?:string}
     */
    public function baixarPagamentoPresencial(int $pedidoId, string $forma, ?int $usuarioId = null): array
    {
        $mapa = [
            'dinheiro' => ['forma' => 'dinheiro', 'billing' => 'DINHEIRO', 'rotulo' => 'dinheiro'],
            'cartao' => ['forma' => 'cartao', 'billing' => 'CARTAO_MAQUININHA', 'rotulo' => 'cartão na maquininha'],
            'cartao_maquininha' => ['forma' => 'cartao', 'billing' => 'CARTAO_MAQUININHA', 'rotulo' => 'cartão na maquininha'],
            'cartao_credito' => ['forma' => 'cartao', 'billing' => 'CARTAO_MAQUININHA', 'rotulo' => 'cartão na maquininha'],
        ];
        $chave = strtolower(trim($forma));
        if (!isset($mapa[$chave])) {
            return ['success' => false, 'error' => 'Informe se o pagamento foi em dinheiro ou cartão na maquininha.'];
        }
        $pedido = $this->pedidoModel->findById($pedidoId);
        if (!$pedido) {
            return ['success' => false, 'error' => 'Pedido não encontrado.'];
        }
        if (($pedido['status_financeiro'] ?? '') === 'pago') {
            return ['success' => true];
        }
        if (($pedido['status_financeiro'] ?? '') !== 'pendente') {
            return ['success' => false, 'error' => 'Só é possível baixar pedidos pendentes.'];
        }

        $cfg = $mapa[$chave];
        $quem = $usuarioId !== null && $usuarioId > 0 ? 'admin #' . $usuarioId : 'admin';
        $obs = 'Baixa presencial (' . $cfg['rotulo'] . ') por ' . $quem . ' em ' . date('d/m/Y H:i');

        $resultado = EducaShopPagamentoFulfillmentService::fulfillPedido(
            $this->db->getPdo(),
            $pedidoId,
            '',
            [
                'forma_pagamento' => $cfg['forma'],
                'billing_type' => $cfg['billing'],
                'observacao' => $obs,
                'cancelar_pix_pendente' => true,
            ]
        );

        if (!($resultado['ok'] ?? false)) {
            return ['success' => false, 'error' => $resultado['message'] ?? 'Falha ao baixar pagamento.'];
        }
        return ['success' => true];
    }

    public function cancelarSeExpirado(int $pedidoId, ?int $alunoId = null): bool
    {
        $pedido = $alunoId !== null
            ? $this->pedidoModel->findByIdForComprador($pedidoId, 'aluno', $alunoId)
            : $this->pedidoModel->findById($pedidoId);
        if (!$pedido || ($pedido['status_financeiro'] ?? '') !== 'pendente') {
            return false;
        }
        // Já há cobrança Asaas: não libera estoque automaticamente (evita PIX pago sem fulfill).
        if (!empty($pedido['asaas_payment_id'])) {
            return false;
        }
        $expira = (string) ($pedido['reserva_expira_em'] ?? '');
        if ($expira === '' || strtotime($expira) > time()) {
            return false;
        }
        return $this->cancelarPedido($pedidoId, 'Reserva expirada');
    }

    public function cancelarPedido(int $pedidoId, string $motivo = 'Cancelado'): bool
    {
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT * FROM educashop_pedidos WHERE id = ? FOR UPDATE');
            $st->execute([$pedidoId]);
            $pedido = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$pedido || ($pedido['status_financeiro'] ?? '') === 'pago') {
                $pdo->rollBack();
                return false;
            }
            if (($pedido['status_financeiro'] ?? '') === 'cancelado') {
                $pdo->commit();
                return true;
            }
            $itens = $this->pedidoModel->listarItens($pedidoId);
            foreach ($itens as $item) {
                $this->estoqueService->liberarReserva($pdo, (int) $item['produto_id'], (int) $item['quantidade'], $pedidoId);
            }
            $pdo->prepare(
                "UPDATE educashop_pedidos
                 SET status_financeiro = 'cancelado', status_comercial = 'cancelado',
                     status_atendimento = 'cancelado', updated_at = NOW()
                 WHERE id = ?"
            )->execute([$pedidoId]);
            $chargeId = (int) ($pedido['finance_charge_id'] ?? 0);
            if ($chargeId > 0) {
                try {
                    $pdo->prepare("UPDATE finance_charges SET status = 'cancelado', updated_at = NOW() WHERE id = ? AND status = 'pendente'")
                        ->execute([$chargeId]);
                } catch (\Throwable $e) {
                }
            }
            $pdo->prepare("UPDATE educashop_pagamentos SET status = 'cancelled', updated_at = NOW() WHERE pedido_id = ? AND status = 'pending'")
                ->execute([$pedidoId]);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return false;
        }
    }

    private function gerarNumero(): string
    {
        return 'ES' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
    }
}
