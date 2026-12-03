<?php

namespace App\Modulos\EducaShop\Controllers;

use App\Core\AuthManager;
use App\Core\BaseController;
use App\Core\Database;
use App\Core\FeatureGate;
use App\Modulos\EducaShop\Services\EducaShopCarrinhoService;
use App\Modulos\EducaShop\Services\EducaShopCheckoutAsaasService;
use App\Modulos\EducaShop\Services\EducaShopPedidoService;
use App\Modulos\EducaShop\Services\EducaShopProdutoService;
use App\Services\CreditosTenantCheckoutHelper;

class EducaShopAlunoController extends BaseController
{
    private AuthManager $authManager;
    private Database $db;

    public function __construct()
    {
        parent::__construct();
        $this->authManager = new AuthManager();
        $this->db = Database::getInstance();
        $user = $this->authManager->getUser();
        if ($user && ($user['tipo'] ?? '') !== 'aluno') {
            $this->redirect('/dashboard');
        }
    }

    private function requireAluno(): array
    {
        if (!FeatureGate::isModuleEnabled('educashop')) {
            $this->setFlashMessage('EducaShop não está disponível nesta escola.', 'info');
            header('Location: ' . URL . '/dashboard');
            exit;
        }
        $user = $this->authManager->getUser();
        if (!$user) {
            $this->redirect('/logout');
        }
        $aluno = $this->db->fetch('SELECT * FROM alunos WHERE id = :id', ['id' => (int) $user['id']]);
        if (!$aluno) {
            $this->redirect('/logout');
        }
        return $aluno;
    }

    public function index()
    {
        $aluno = $this->requireAluno();
        $pedidoService = new EducaShopPedidoService();
        $produtoService = new EducaShopProdutoService();
        $carrinhoService = new EducaShopCarrinhoService();
        $this->viewWithLayout('student', 'aluno/educashop/vitrine', [
            'title' => 'EducaShop',
            'current_page' => 'educashop',
            'aluno' => $aluno,
            'config' => $pedidoService->obterConfig(),
            'produtos' => $produtoService->listarVitrine(),
            'carrinho' => $carrinhoService->montar('aluno', (int) $aluno['id']),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function produto($id)
    {
        $aluno = $this->requireAluno();
        $produto = (new EducaShopProdutoService())->findById((int) $id);
        if (!$produto || ($produto['status'] ?? '') !== 'ativo') {
            $this->setFlashMessage('Produto não encontrado.', 'error');
            header('Location: ' . URL . '/educashop');
            exit;
        }
        $this->viewWithLayout('student', 'aluno/educashop/produto', [
            'title' => $produto['nome'] . ' — EducaShop',
            'current_page' => 'educashop',
            'aluno' => $aluno,
            'produto' => $produto,
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function carrinho()
    {
        $aluno = $this->requireAluno();
        $this->viewWithLayout('student', 'aluno/educashop/carrinho', [
            'title' => 'Carrinho — EducaShop',
            'current_page' => 'educashop',
            'aluno' => $aluno,
            'montagem' => (new EducaShopCarrinhoService())->montar('aluno', (int) $aluno['id']),
            'config' => (new EducaShopPedidoService())->obterConfig(),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function carrinhoAdicionar()
    {
        $aluno = $this->requireAluno();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            header('Location: ' . URL . '/educashop');
            exit;
        }
        $result = (new EducaShopCarrinhoService())->adicionar(
            'aluno',
            (int) $aluno['id'],
            (int) ($_POST['produto_id'] ?? 0),
            (int) ($_POST['quantidade'] ?? 1)
        );
        $this->setFlashMessage(
            ($result['success'] ?? false) ? 'Adicionado ao carrinho.' : ($result['error'] ?? 'Falha.'),
            ($result['success'] ?? false) ? 'success' : 'error'
        );
        $voltar = !empty($_POST['voltar_produto'])
            ? URL . '/educashop/produto/' . (int) $_POST['produto_id']
            : URL . '/educashop/carrinho';
        header('Location: ' . $voltar);
        exit;
    }

    public function carrinhoAtualizar()
    {
        $aluno = $this->requireAluno();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            header('Location: ' . URL . '/educashop/carrinho');
            exit;
        }
        $result = (new EducaShopCarrinhoService())->atualizarQuantidade(
            'aluno',
            (int) $aluno['id'],
            (int) ($_POST['produto_id'] ?? 0),
            (int) ($_POST['quantidade'] ?? 0)
        );
        if (!($result['success'] ?? false)) {
            $this->setFlashMessage($result['error'] ?? 'Falha ao atualizar.', 'error');
        }
        header('Location: ' . URL . '/educashop/carrinho');
        exit;
    }

    public function carrinhoRemover()
    {
        $aluno = $this->requireAluno();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            header('Location: ' . URL . '/educashop/carrinho');
            exit;
        }
        (new EducaShopCarrinhoService())->remover('aluno', (int) $aluno['id'], (int) ($_POST['produto_id'] ?? 0));
        header('Location: ' . URL . '/educashop/carrinho');
        exit;
    }

    public function checkout()
    {
        $aluno = $this->requireAluno();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            header('Location: ' . URL . '/educashop/carrinho');
            exit;
        }
        $result = (new EducaShopPedidoService())->checkout(
            'aluno',
            (int) $aluno['id'],
            trim((string) ($_POST['observacoes'] ?? '')) ?: null
        );
        if (!($result['success'] ?? false)) {
            $this->setFlashMessage($result['error'] ?? 'Falha no checkout.', 'error');
            header('Location: ' . URL . '/educashop/carrinho');
            exit;
        }
        header('Location: ' . URL . '/educashop/pedido/' . (int) $result['pedido_id'] . '/aguardando');
        exit;
    }

    public function pedidoAguardando($id)
    {
        $aluno = $this->requireAluno();
        $pedidoService = new EducaShopPedidoService();
        $pedido = $pedidoService->findParaAluno((int) $id, (int) $aluno['id']);
        if (!$pedido) {
            $this->setFlashMessage('Pedido não encontrado.', 'error');
            header('Location: ' . URL . '/educashop');
            exit;
        }
        $pedidoService->cancelarSeExpirado((int) $id, (int) $aluno['id']);
        $pedido = $pedidoService->findParaAluno((int) $id, (int) $aluno['id']) ?? $pedido;
        $this->viewWithLayout('student', 'aluno/educashop/aguardando', [
            'title' => 'Pagamento — EducaShop',
            'current_page' => 'educashop',
            'aluno' => $aluno,
            'pedido' => $pedido,
            'pix_checkout' => null,
            'erro_pagamento' => null,
            'csrf_token' => $this->generateCsrfToken(),
            'pagador' => [
                'nome' => $aluno['nome'] ?? '',
                'email' => $aluno['email'] ?? '',
                'cpf_cnpj' => $aluno['cpf'] ?? $aluno['cpf_cnpj'] ?? '',
                'phone' => $aluno['telefone'] ?? $aluno['celular'] ?? $aluno['whatsapp'] ?? '',
            ],
        ]);
    }

    public function pedidoPagar($id)
    {
        $aluno = $this->requireAluno();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            header('Location: ' . URL . '/educashop/pedido/' . (int) $id . '/aguardando');
            exit;
        }
        $pedidoService = new EducaShopPedidoService();
        $pedido = $pedidoService->findParaAluno((int) $id, (int) $aluno['id']);
        if (!$pedido) {
            $this->setFlashMessage('Pedido não encontrado.', 'error');
            header('Location: ' . URL . '/educashop');
            exit;
        }
        $pedidoService->cancelarSeExpirado((int) $id, (int) $aluno['id']);
        $pedido = $pedidoService->findParaAluno((int) $id, (int) $aluno['id']);
        if (!$pedido || ($pedido['status_financeiro'] ?? '') !== 'pendente') {
            $this->setFlashMessage('Pedido inválido ou já processado.', 'error');
            header('Location: ' . URL . '/educashop');
            exit;
        }

        $escolaId = CreditosTenantCheckoutHelper::escolaIdFromConfig($this->config);
        $payer = [
            'nome' => trim((string) ($_POST['payer_nome'] ?? ($aluno['nome'] ?? 'Aluno'))),
            'email' => trim((string) ($_POST['payer_email'] ?? ($aluno['email'] ?? ''))),
            'cpf_cnpj' => trim((string) ($_POST['payer_cpf_cnpj'] ?? ($aluno['cpf'] ?? $aluno['cpf_cnpj'] ?? ''))),
            'phone' => trim((string) ($_POST['payer_phone'] ?? ($aluno['telefone'] ?? $aluno['celular'] ?? ''))),
        ];
        $result = EducaShopCheckoutAsaasService::createOrReusePix(
            $this->db->getPdo(),
            $escolaId,
            $pedido,
            $payer
        );

        $pedido = $pedidoService->findParaAluno((int) $id, (int) $aluno['id']);
        $this->viewWithLayout('student', 'aluno/educashop/aguardando', [
            'title' => 'Pagamento — EducaShop',
            'current_page' => 'educashop',
            'aluno' => $aluno,
            'pedido' => $pedido,
            'pix_checkout' => ($result['ok'] ?? false) ? ($result['pix'] ?? null) : null,
            'checkout_url' => $result['checkout_url'] ?? null,
            'erro_pagamento' => ($result['ok'] ?? false) ? null : ($result['message'] ?? 'Falha ao iniciar PIX.'),
            'csrf_token' => $this->generateCsrfToken(),
            'pagador' => $payer,
        ]);
    }

    public function pedidoStatus($id)
    {
        $aluno = $this->requireAluno();
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['ok' => false, 'error' => 'csrf'], 403);
            return;
        }
        $pedidoService = new EducaShopPedidoService();
        $pedido = $pedidoService->findParaAluno((int) $id, (int) $aluno['id']);
        if (!$pedido) {
            $this->json(['ok' => false], 404);
            return;
        }
        $pedidoService->cancelarSeExpirado((int) $id, (int) $aluno['id']);
        $pedido = $pedidoService->findParaAluno((int) $id, (int) $aluno['id']) ?? $pedido;
        $this->json([
            'ok' => true,
            'status_financeiro' => $pedido['status_financeiro'],
            'status_comercial' => $pedido['status_comercial'],
            'pago' => ($pedido['status_financeiro'] ?? '') === 'pago',
        ]);
    }

    public function meusPedidos()
    {
        $aluno = $this->requireAluno();
        $this->viewWithLayout('student', 'aluno/educashop/meus_pedidos', [
            'title' => 'Meus pedidos — EducaShop',
            'current_page' => 'educashop',
            'aluno' => $aluno,
            'pedidos' => (new EducaShopPedidoService())->listarDoAluno((int) $aluno['id']),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }
}
