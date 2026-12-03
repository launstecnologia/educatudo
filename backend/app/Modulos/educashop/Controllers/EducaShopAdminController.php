<?php

namespace App\Modulos\EducaShop\Controllers;

use App\Core\FeatureGate;
use App\Modulos\EducaShop\Services\EducaShopEstoqueService;
use App\Modulos\EducaShop\Services\EducaShopPedidoService;
use App\Modulos\EducaShop\Services\EducaShopPdvService;
use App\Modulos\EducaShop\Services\EducaShopProdutoService;

class EducaShopAdminController extends \App\Controllers\Admin\AdminBaseController
{
    private function requireAuth(): array
    {
        $user = $this->auth->getUser();
        if (!$user) {
            $this->redirect('/login');
        }
        if (!FeatureGate::isModuleEnabled('educashop')) {
            $this->setFlashMessage('EducaShop não está habilitado nesta escola.', 'error');
            $this->redirect('/admin/dashboard');
        }
        return $user;
    }

    /** @param array<string,mixed> $extra */
    private function dadosView(array $user, array $extra): array
    {
        return array_merge([
            'user' => $user,
            'current_page' => 'educashop',
            'csrf_token' => $this->generateCsrfToken(),
        ], $extra);
    }

    private function wantsJson(): bool
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $xhr = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        return $xhr === 'xmlhttprequest' || str_contains($accept, 'application/json');
    }

    public function index()
    {
        $user = $this->requireAuth();
        $produtoService = new EducaShopProdutoService();
        $pedidoService = new EducaShopPedidoService();
        try {
            $produtos = $produtoService->listarAdmin();
            $pedidos = $pedidoService->listarAdmin();
            $resumo = $pedidoService->resumoFinanceiro();
        } catch (\Throwable $e) {
            error_log('EducaShop index: ' . $e->getMessage());
            $this->setFlashMessage(
                'EducaShop precisa das migrations do módulo (MVP e PDV). Rode em /master/migrations.',
                'error'
            );
            $this->redirect('/admin/dashboard');
        }
        $config = $pedidoService->obterConfig();
        $this->viewWithLayout('admin', 'admin/educashop/dashboard', $this->dadosView($user, [
            'title' => 'EducaShop',
            'page_title' => 'EducaShop',
            'produtos' => $produtos,
            'pedidos' => array_slice($pedidos, 0, 10),
            'config' => $config,
            'resumo_financeiro' => $resumo,
        ]));
    }

    public function financeiro()
    {
        $user = $this->requireAuth();
        $pedidoService = new EducaShopPedidoService();
        $this->viewWithLayout('admin', 'admin/educashop/financeiro', $this->dadosView($user, [
            'title' => 'Financeiro — EducaShop',
            'page_title' => 'Financeiro',
            'resumo_financeiro' => $pedidoService->resumoFinanceiro(),
            'pedidos' => $pedidoService->listarAdmin(),
        ]));
    }

    public function pdv()
    {
        $user = $this->requireAuth();
        $produtoService = new EducaShopProdutoService();
        $this->viewWithLayout('admin', 'admin/educashop/pdv', $this->dadosView($user, [
            'title' => 'PDV — EducaShop',
            'page_title' => 'PDV',
            'produtos' => $produtoService->listarVitrine(),
            'config' => (new EducaShopPedidoService())->obterConfig(),
        ]));
    }

    public function pdvBuscar()
    {
        $this->requireAuth();
        $q = trim((string) ($_GET['q'] ?? ''));
        $itens = (new EducaShopPdvService())->buscarCompradores($q);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'itens' => $itens], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function pdvVender()
    {
        $user = $this->requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            header('Location: ' . URL . '/admin/educashop/pdv');
            exit;
        }

        $itensRaw = $_POST['itens'] ?? [];
        if (is_string($itensRaw)) {
            $decoded = json_decode($itensRaw, true);
            $itensRaw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($itensRaw)) {
            $itensRaw = [];
        }

        $result = (new EducaShopPdvService())->vender(
            (string) ($_POST['comprador_tipo'] ?? 'aluno'),
            (int) ($_POST['comprador_id'] ?? 0),
            (int) ($_POST['aluno_vinculo_id'] ?? 0) ?: null,
            $itensRaw,
            (string) ($_POST['forma_recebimento'] ?? ''),
            (int) ($user['id'] ?? 0),
            (string) ($_POST['observacoes'] ?? '')
        );

        if ($result['success'] ?? false) {
            $this->setFlashMessage(
                'Venda ' . ($result['numero'] ?? '') . ' registrada e paga.',
                'success'
            );
            header('Location: ' . URL . '/admin/educashop/pedidos/' . (int) ($result['pedido_id'] ?? 0));
            exit;
        }

        $this->setFlashMessage($result['error'] ?? 'Falha na venda.', 'error');
        header('Location: ' . URL . '/admin/educashop/pdv');
        exit;
    }

    public function produtos()
    {
        $user = $this->requireAuth();
        $produtoService = new EducaShopProdutoService();
        $this->viewWithLayout('admin', 'admin/educashop/produtos', $this->dadosView($user, [
            'title' => 'Produtos — EducaShop',
            'page_title' => 'Produtos',
            'produtos' => $produtoService->listarAdmin(),
        ]));
    }

    public function produtoForm($id = null)
    {
        $this->requireAuth();
        $qs = $id !== null ? ('?editar=' . (int) $id) : '?novo=1';
        header('Location: ' . URL . '/admin/educashop/produtos' . $qs);
        exit;
    }

    public function produtoDados($id)
    {
        $this->requireAuth();
        $produto = (new EducaShopProdutoService())->findById((int) $id);
        if (!$produto) {
            $this->json(['success' => false, 'error' => 'Produto não encontrado.'], 404);
            return;
        }
        $this->json([
            'success' => true,
            'item' => [
                'id' => (int) $produto['id'],
                'nome' => (string) ($produto['nome'] ?? ''),
                'tipo' => (string) ($produto['tipo'] ?? 'fisico'),
                'status' => (string) ($produto['status'] ?? 'rascunho'),
                'preco_reais' => number_format(((int) ($produto['preco_centavos'] ?? 0)) / 100, 2, ',', '.'),
                'sku' => (string) ($produto['sku'] ?? ''),
                'entrega_tipo' => (string) ($produto['entrega_tipo'] ?? 'retirada'),
                'controla_estoque' => !empty($produto['controla_estoque']),
                'destaque' => !empty($produto['destaque']),
                'estoque_fisico' => (int) ($produto['estoque_fisico'] ?? 0),
                'estoque_reservado' => (int) ($produto['estoque_reservado'] ?? 0),
                'estoque_minimo' => (int) ($produto['estoque_minimo'] ?? 0),
                'disponivel' => (int) ($produto['disponivel'] ?? 0),
                'descricao_curta' => (string) ($produto['descricao_curta'] ?? ''),
                'descricao' => (string) ($produto['descricao'] ?? ''),
                'imagem_url' => (string) ($produto['imagem_url'] ?? ''),
                'imagem_src' => (string) ($produto['imagem_src'] ?? ''),
            ],
        ]);
    }

    public function produtoSalvar($id = null)
    {
        $user = $this->requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            if ($this->wantsJson()) {
                $this->json(['success' => false, 'error' => 'Token inválido.'], 400);
                return;
            }
            $this->setFlashMessage('Token inválido.', 'error');
            header('Location: ' . URL . '/admin/educashop/produtos');
            exit;
        }
        $produtoService = new EducaShopProdutoService();
        $idInt = $id !== null ? (int) $id : null;
        $input = $_POST;
        if (isset($_FILES['imagem']) && is_array($_FILES['imagem'])) {
            $input['imagem_arquivo'] = $_FILES['imagem'];
        }
        $result = $produtoService->salvar($idInt, $input);
        if (!($result['success'] ?? false)) {
            if ($this->wantsJson()) {
                $this->json(['success' => false, 'error' => $result['error'] ?? 'Falha ao salvar.'], 422);
                return;
            }
            $this->setFlashMessage($result['error'] ?? 'Falha ao salvar.', 'error');
            header('Location: ' . URL . '/admin/educashop/produtos');
            exit;
        }
        $novoId = (int) ($result['id'] ?? 0);
        if ($idInt !== null && $idInt > 0 && array_key_exists('estoque_fisico_edit', $_POST)) {
            $ajuste = (new EducaShopEstoqueService())->ajustar(
                $idInt,
                (int) $_POST['estoque_fisico_edit'],
                trim((string) ($_POST['estoque_motivo'] ?? 'Ajuste manual')) ?: 'Ajuste manual',
                'admin',
                (int) ($user['id'] ?? 0)
            );
            if (!($ajuste['success'] ?? false)) {
                if ($this->wantsJson()) {
                    $this->json([
                        'success' => false,
                        'error' => 'Produto salvo, mas estoque falhou: ' . ($ajuste['error'] ?? 'erro'),
                        'id' => $novoId,
                    ], 422);
                    return;
                }
            }
        }
        if ($this->wantsJson()) {
            $this->json(['success' => true, 'id' => $novoId, 'message' => 'Produto salvo.']);
            return;
        }
        $this->setFlashMessage('Produto salvo.', 'success');
        header('Location: ' . URL . '/admin/educashop/produtos');
        exit;
    }

    public function estoqueAjustar($id)
    {
        $user = $this->requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            header('Location: ' . URL . '/admin/educashop/produtos');
            exit;
        }
        $result = (new EducaShopEstoqueService())->ajustar(
            (int) $id,
            (int) ($_POST['estoque_fisico'] ?? 0),
            trim((string) ($_POST['motivo'] ?? 'Ajuste manual')),
            'admin',
            (int) ($user['id'] ?? 0)
        );
        $this->setFlashMessage(
            ($result['success'] ?? false) ? 'Estoque atualizado.' : ($result['error'] ?? 'Falha.'),
            ($result['success'] ?? false) ? 'success' : 'error'
        );
        header('Location: ' . URL . '/admin/educashop/produtos');
        exit;
    }

    public function pedidos()
    {
        $user = $this->requireAuth();
        $pedidoService = new EducaShopPedidoService();
        $this->viewWithLayout('admin', 'admin/educashop/pedidos', $this->dadosView($user, [
            'title' => 'Pedidos — EducaShop',
            'page_title' => 'Pedidos',
            'pedidos' => $pedidoService->listarAdmin(),
        ]));
    }

    public function pedidoShow($id)
    {
        $user = $this->requireAuth();
        $pedidoService = new EducaShopPedidoService();
        $pedido = $pedidoService->findAdmin((int) $id);
        if (!$pedido) {
            $this->setFlashMessage('Pedido não encontrado.', 'error');
            header('Location: ' . URL . '/admin/educashop/pedidos');
            exit;
        }
        $this->viewWithLayout('admin', 'admin/educashop/pedido_show', $this->dadosView($user, [
            'title' => 'Pedido ' . ($pedido['numero'] ?? '') . ' — EducaShop',
            'page_title' => 'Pedido ' . ($pedido['numero'] ?? ''),
            'pedido' => $pedido,
        ]));
    }

    public function pedidoAtendimento($id)
    {
        $this->requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            header('Location: ' . URL . '/admin/educashop/pedidos/' . (int) $id);
            exit;
        }
        $result = (new EducaShopPedidoService())->atualizarAtendimento((int) $id, (string) ($_POST['status_atendimento'] ?? ''));
        $this->setFlashMessage(
            ($result['success'] ?? false) ? 'Atendimento atualizado.' : ($result['error'] ?? 'Falha.'),
            ($result['success'] ?? false) ? 'success' : 'error'
        );
        header('Location: ' . URL . '/admin/educashop/pedidos/' . (int) $id);
        exit;
    }

    public function pedidoBaixarPagamento($id)
    {
        $user = $this->requireAuth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            header('Location: ' . URL . '/admin/educashop/pedidos/' . (int) $id);
            exit;
        }
        $result = (new EducaShopPedidoService())->baixarPagamentoPresencial(
            (int) $id,
            (string) ($_POST['forma_recebimento'] ?? ''),
            (int) ($user['id'] ?? 0)
        );
        $this->setFlashMessage(
            ($result['success'] ?? false) ? 'Pagamento baixado com sucesso.' : ($result['error'] ?? 'Falha ao baixar.'),
            ($result['success'] ?? false) ? 'success' : 'error'
        );
        header('Location: ' . URL . '/admin/educashop/pedidos/' . (int) $id);
        exit;
    }

    public function config()
    {
        $user = $this->requireAuth();
        $pedidoService = new EducaShopPedidoService();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
                $this->setFlashMessage('Token inválido.', 'error');
            } else {
                $pedidoService->salvarConfig($_POST);
                $this->setFlashMessage('Configuração salva.', 'success');
            }
            header('Location: ' . URL . '/admin/educashop/config');
            exit;
        }
        $this->viewWithLayout('admin', 'admin/educashop/config', $this->dadosView($user, [
            'title' => 'Configurações — EducaShop',
            'page_title' => 'Configurações da loja',
            'config' => $pedidoService->obterConfig(),
        ]));
    }

    /** @return array{chave:string,label:string,descricao:string} */
    private function resolverPerfilPrevisualizacao(): array
    {
        $chave = strtolower(trim((string) ($_GET['perfil'] ?? 'aluno')));
        $map = [
            'aluno' => [
                'chave' => 'aluno',
                'label' => 'Aluno',
                'descricao' => 'Como o aluno vê a loja no portal do estudante.',
            ],
            'professor' => [
                'chave' => 'professor',
                'label' => 'Professor',
                'descricao' => 'Como o professor vê a loja no portal do professor.',
            ],
            'pais' => [
                'chave' => 'pais',
                'label' => 'Pais',
                'descricao' => 'Como os pais/responsáveis veem a loja no portal da família.',
            ],
        ];
        return $map[$chave] ?? $map['aluno'];
    }

    public function vitrinePrevisualizacao()
    {
        $user = $this->requireAuth();
        $perfil = $this->resolverPerfilPrevisualizacao();
        $pedidoService = new EducaShopPedidoService();
        $produtoService = new EducaShopProdutoService();
        $this->viewWithLayout('admin', 'admin/educashop/vitrine_preview', $this->dadosView($user, [
            'title' => 'Visualizar loja — ' . $perfil['label'],
            'page_title' => 'Visualizar loja',
            'preview_perfil' => $perfil,
            'preview_somente_leitura' => true,
            'config' => $pedidoService->obterConfig(),
            'produtos' => $produtoService->listarVitrine(),
            'carrinho' => ['quantidade_itens' => 0],
        ]));
    }

    public function vitrineProdutoPrevisualizacao($id)
    {
        $user = $this->requireAuth();
        $perfil = $this->resolverPerfilPrevisualizacao();
        $produto = (new EducaShopProdutoService())->findById((int) $id);
        if (!$produto || ($produto['status'] ?? '') !== 'ativo') {
            $this->setFlashMessage('Produto não encontrado na vitrine.', 'error');
            header('Location: ' . URL . '/admin/educashop/vitrine?perfil=' . urlencode($perfil['chave']));
            exit;
        }
        $this->viewWithLayout('admin', 'admin/educashop/vitrine_preview', $this->dadosView($user, [
            'title' => ($produto['nome'] ?? 'Produto') . ' — Visualizar loja',
            'page_title' => 'Visualizar produto',
            'preview_perfil' => $perfil,
            'preview_somente_leitura' => true,
            'preview_produto' => $produto,
            'config' => (new EducaShopPedidoService())->obterConfig(),
            'produtos' => [],
            'carrinho' => ['quantidade_itens' => 0],
        ]));
    }
}
