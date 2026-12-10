<?php

namespace App\Modulos\Patrimonio\Controllers;

use App\Modulos\Patrimonio\Models\AlmoxarifadoModel;
use App\Modulos\Patrimonio\Services\RecursosUnidade;
use Throwable;

require_once dirname(__DIR__) . '/Services/RecursosUnidade.php';
require_once dirname(__DIR__) . '/Models/AlmoxarifadoModel.php';

if (!class_exists(__NAMESPACE__ . '\\InventoryAdminController', false)) {
/**
 * Almoxarifado: painel, itens, estoque, movimentações, requisições,
 * depósitos, fornecedores e categorias. Tudo filtrado pela unidade
 * escolar marcada no topo do admin.
 */
class InventoryAdminController extends \App\Controllers\Admin\AdminBaseController
{
    private const BASE = '/admin/almoxarifado';

    private ?AlmoxarifadoModel $modelo = null;

    private function model(): AlmoxarifadoModel
    {
        return $this->modelo ??= new AlmoxarifadoModel($this->db);
    }

    // ------------------------------------------------------------------
    // Páginas
    // ------------------------------------------------------------------

    public function index(): void
    {
        if (!$this->pronto('painel')) {
            return;
        }
        $m = $this->model();
        $this->pagina('painel', 'Almoxarifado', [
            'indicadores' => $m->indicadores(),
            'abaixo_minimo' => $m->listarItens(['situacao' => 'abaixo_minimo'], 8),
            'vencendo' => $m->lotesVencendo(30, 8),
            'requisicoes' => $m->listarRequisicoes(['status' => 'abertas'], 6),
            'movimentos' => $m->listarMovimentos([], 8),
        ] + $this->opcoesMovimento());
    }

    public function itens(): void
    {
        if (!$this->pronto('itens')) {
            return;
        }
        $m = $this->model();
        $filtros = [
            'q' => $this->termo('q'),
            'categoria_id' => (int) ($_GET['categoria_id'] ?? 0),
            'situacao' => in_array($_GET['situacao'] ?? '', ['inativos', 'todos', 'abaixo_minimo'], true) ? $_GET['situacao'] : '',
        ];
        $pag = $this->paginacao($m->contarItens($filtros));
        $this->pagina('itens', 'Itens', [
            'itens' => $m->listarItens($filtros, $pag['por_pagina'], $pag['offset']),
            'categorias' => $m->categorias('consumo'),
            'filtros' => $filtros,
            'paginacao' => $pag,
        ] + $this->opcoesMovimento());
    }

    public function estoque(): void
    {
        if (!$this->pronto('estoque')) {
            return;
        }
        $m = $this->model();
        $filtros = [
            'q' => $this->termo('q'),
            'deposito_id' => (int) ($_GET['deposito_id'] ?? 0),
            'categoria_id' => (int) ($_GET['categoria_id'] ?? 0),
        ];
        $this->pagina('estoque', 'Estoque', [
            'posicao' => $m->posicao($filtros),
            'depositos' => $m->depositosAtivos(),
            'categorias' => $m->categorias('consumo', true),
            'filtros' => $filtros,
        ] + $this->opcoesMovimento());
    }

    public function movimentacoes(): void
    {
        if (!$this->pronto('movimentacoes')) {
            return;
        }
        $m = $this->model();
        $filtros = $this->filtrosMovimento();
        $pag = $this->paginacao($m->contarMovimentos($filtros), 30);
        $this->pagina('movimentacoes', 'Movimentações', [
            'movimentos' => $m->listarMovimentos($filtros, $pag['por_pagina'], $pag['offset']),
            'filtros' => $filtros,
            'paginacao' => $pag,
        ] + $this->opcoesMovimento());
    }

    public function requisicoes(): void
    {
        if (!$this->pronto('requisicoes')) {
            return;
        }
        $m = $this->model();
        $status = (string) ($_GET['status'] ?? 'abertas');
        $filtros = [
            'q' => $this->termo('q'),
            'status' => $status === 'todas' || $status === 'abertas' || isset(AlmoxarifadoModel::STATUS_REQUISICAO[$status]) ? $status : 'abertas',
        ];
        $pag = $this->paginacao($m->contarRequisicoes($filtros));
        $user = $this->auth->getUser() ?: [];
        $this->pagina('requisicoes', 'Requisições', [
            'requisicoes' => $m->listarRequisicoes($filtros, $pag['por_pagina'], $pag['offset']),
            'filtros' => $filtros,
            'paginacao' => $pag,
            'solicitante_padrao' => (string) ($user['nome'] ?? ''),
        ] + $this->opcoesMovimento());
    }

    public function depositos(): void
    {
        if (!$this->pronto('depositos')) {
            return;
        }
        $filtros = ['q' => $this->termo('q'), 'status' => in_array($_GET['status'] ?? '', ['ativos', 'inativos'], true) ? $_GET['status'] : ''];
        $this->pagina('depositos', 'Depósitos', [
            'depositos' => $this->model()->listarDepositos($filtros),
            'filtros' => $filtros,
        ]);
    }

    public function fornecedores(): void
    {
        if (!$this->pronto('fornecedores')) {
            return;
        }
        $filtros = ['q' => $this->termo('q'), 'status' => in_array($_GET['status'] ?? '', ['ativos', 'inativos'], true) ? $_GET['status'] : ''];
        $this->pagina('fornecedores', 'Fornecedores', [
            'fornecedores' => $this->model()->listarFornecedores($filtros),
            'filtros' => $filtros,
        ]);
    }

    public function categorias(): void
    {
        if (!$this->pronto('categorias')) {
            return;
        }
        $this->pagina('categorias', 'Categorias', [
            'categorias' => $this->model()->categorias('consumo'),
        ]);
    }

    // ------------------------------------------------------------------
    // Gravações
    // ------------------------------------------------------------------

    public function salvarItem($id = null): void
    {
        $id = $id !== null ? (int) $id : null;
        $this->gravar($id ? 'alterar' : 'cadastrar', '/itens', function () use ($id) {
            if ($id && !$this->model()->item($id)) {
                throw new \RuntimeException('Item não encontrado.');
            }
            $this->model()->salvarItem($_POST, $id);

            return $id ? 'Item atualizado.' : 'Item cadastrado.';
        });
    }

    public function alternarItem($id): void
    {
        $this->gravar('alterar', '/itens', function () use ($id) {
            $item = $this->model()->item((int) $id);
            if (!$item) {
                throw new \RuntimeException('Item não encontrado.');
            }
            $this->model()->alternarItem((int) $id);

            return (int) $item['ativo'] === 1 ? 'Item inativado. O histórico foi mantido.' : 'Item reativado.';
        });
    }

    public function salvarCategoria($id = null): void
    {
        $id = $id !== null ? (int) $id : null;
        $this->gravar($id ? 'alterar' : 'cadastrar', '/categorias', function () use ($id) {
            if ($id) {
                $cat = $this->model()->categoria($id);
                if (!$cat || $cat['tipo'] !== 'consumo') {
                    throw new \RuntimeException('Categoria não encontrada.');
                }
            }
            $this->model()->salvarCategoria('consumo', (string) ($_POST['nome'] ?? ''), $id);

            return 'Categoria salva.';
        });
    }

    public function alternarCategoria($id): void
    {
        $this->gravar('alterar', '/categorias', function () use ($id) {
            $cat = $this->model()->categoria((int) $id);
            if (!$cat || $cat['tipo'] !== 'consumo') {
                throw new \RuntimeException('Categoria não encontrada.');
            }
            $this->model()->alternarCategoria((int) $id);

            return (int) $cat['ativo'] === 1 ? 'Categoria inativada.' : 'Categoria reativada.';
        });
    }

    public function salvarDeposito($id = null): void
    {
        $id = $id !== null ? (int) $id : null;
        $this->gravar($id ? 'alterar' : 'cadastrar', '/depositos', function () use ($id) {
            $atual = 0;
            if ($id) {
                $dep = $this->model()->deposito($id);
                if (!$dep || !RecursosUnidade::pode(isset($dep['unidade_id']) ? (int) $dep['unidade_id'] : null)) {
                    throw new \RuntimeException('Depósito não encontrado nesta unidade.');
                }
                $atual = (int) ($dep['unidade_id'] ?? 0);
            }
            $dados = $_POST;
            $dados['unidade_id'] = RecursosUnidade::paraGravar((int) ($_POST['unidade_id'] ?? 0), $atual);
            if ($dados['unidade_id'] <= 0 && RecursosUnidade::varias()) {
                throw new \RuntimeException('Escolha a unidade do depósito.');
            }
            if ($id && $atual > 0 && $dados['unidade_id'] !== $atual && $this->model()->saldoDeposito($id) > 0) {
                throw new \RuntimeException('O depósito tem saldo. Transfira o estoque para um depósito da outra unidade antes de trocar a unidade.');
            }
            $this->model()->salvarDeposito($dados, $id);

            return $id ? 'Depósito atualizado.' : 'Depósito cadastrado.';
        });
    }

    public function alternarDeposito($id): void
    {
        $this->gravar('alterar', '/depositos', function () use ($id) {
            $dep = $this->model()->deposito((int) $id);
            if (!$dep || !RecursosUnidade::pode(isset($dep['unidade_id']) ? (int) $dep['unidade_id'] : null)) {
                throw new \RuntimeException('Depósito não encontrado nesta unidade.');
            }
            if ((int) $dep['ativo'] === 1 && $this->model()->saldoDeposito((int) $id) > 0) {
                throw new \RuntimeException('O depósito ainda tem saldo. Transfira ou dê baixa no estoque antes de inativar.');
            }
            $this->model()->alternarDeposito((int) $id);

            return (int) $dep['ativo'] === 1 ? 'Depósito inativado.' : 'Depósito reativado.';
        });
    }

    public function salvarFornecedor($id = null): void
    {
        $id = $id !== null ? (int) $id : null;
        $this->gravar($id ? 'alterar' : 'cadastrar', '/fornecedores', function () use ($id) {
            if ($id && !$this->model()->fornecedor($id)) {
                throw new \RuntimeException('Fornecedor não encontrado.');
            }
            $this->model()->salvarFornecedor($_POST, $id);

            return $id ? 'Fornecedor atualizado.' : 'Fornecedor cadastrado.';
        });
    }

    public function alternarFornecedor($id): void
    {
        $this->gravar('alterar', '/fornecedores', function () use ($id) {
            $f = $this->model()->fornecedor((int) $id);
            if (!$f) {
                throw new \RuntimeException('Fornecedor não encontrado.');
            }
            $this->model()->alternarFornecedor((int) $id);

            return (int) $f['ativo'] === 1 ? 'Fornecedor inativado.' : 'Fornecedor reativado.';
        });
    }

    public function storeMovement(): void
    {
        $this->gravar('alterar', '/movimentacoes', function () {
            $this->model()->movimentar($_POST, $this->usuarioId());

            return 'Movimentação registrada.';
        });
    }

    public function storeRequisition(): void
    {
        $this->gravar('cadastrar', '/requisicoes', function () {
            $this->model()->criarRequisicao($_POST, $this->usuarioId());

            return 'Requisição criada.';
        });
    }

    public function approve($id): void
    {
        $this->statusRequisicao((int) $id, 'aprovada', 'Requisição aprovada.');
    }

    public function reject($id): void
    {
        $this->statusRequisicao((int) $id, 'rejeitada', 'Requisição rejeitada.');
    }

    public function cancel($id): void
    {
        $this->statusRequisicao((int) $id, 'cancelada', 'Requisição cancelada.');
    }

    public function fulfill($id): void
    {
        $this->gravar('alterar', '/requisicoes', function () use ($id) {
            $this->requisicaoDaUnidade((int) $id);
            $this->model()->atenderRequisicao((int) $id, $this->usuarioId());

            return 'Requisição atendida. O estoque foi baixado pelos lotes que vencem primeiro.';
        });
    }

    // ------------------------------------------------------------------
    // Exportação CSV
    // ------------------------------------------------------------------

    public function exportar($tipo): void
    {
        if (!$this->enforceAdminPermissionKey('almoxarifado', 'visualizar', false)) {
            return;
        }
        if ($this->model()->esquema() !== 'ok') {
            $this->redirect(self::BASE);
        }
        $m = $this->model();
        $q = static fn ($v): string => rtrim(rtrim(number_format((float) $v, 3, ',', ''), '0'), ',');
        $r = static fn ($v): string => number_format((float) $v, 2, ',', '');
        $un = static fn ($id): string => RecursosUnidade::nome(isset($id) ? (int) $id : null) ?: 'Sem unidade';

        switch ((string) $tipo) {
            case 'estoque':
                $filtros = ['q' => $this->termo('q'), 'deposito_id' => (int) ($_GET['deposito_id'] ?? 0), 'categoria_id' => (int) ($_GET['categoria_id'] ?? 0)];
                $linhas = [['Unidade', 'Depósito', 'Código', 'Item', 'Categoria', 'Quantidade', 'Unidade de medida', 'Mínimo', 'Valor (R$)', 'Próxima validade']];
                foreach ($m->posicao($filtros) as $p) {
                    $linhas[] = [$un($p['unidade_id']), $p['deposito_nome'], $p['codigo'], $p['descricao'], $p['categoria_nome'] ?? '',
                        $q($p['quantidade']), $p['unidade_medida'], $q($p['estoque_minimo']), $r($p['valor']),
                        $p['proxima_validade'] ? date('d/m/Y', strtotime($p['proxima_validade'])) : ''];
                }
                $nome = 'posicao-estoque';
                break;

            case 'movimentacoes':
                $filtros = $this->filtrosMovimento();
                $linhas = [['Data', 'Tipo', 'Código', 'Item', 'Quantidade', 'Unidade de medida', 'Custo unit. (R$)', 'Lote', 'Unidade', 'Depósito', 'Destino', 'Setor', 'Documento', 'Fornecedor', 'Motivo', 'Responsável']];
                foreach ($m->listarMovimentos($filtros, 50000) as $mv) {
                    $linhas[] = [date('d/m/Y H:i', strtotime($mv['created_at'])), AlmoxarifadoModel::TIPOS_MOVIMENTO[$mv['tipo']] ?? $mv['tipo'],
                        $mv['item_codigo'], $mv['item_descricao'], $q($mv['quantidade']), $mv['unidade_medida'],
                        $mv['custo_unitario'] !== null ? $r($mv['custo_unitario']) : '', $mv['lote_codigo'] ?? '',
                        $un($mv['deposito_unidade_id']), $mv['deposito_nome'], $mv['deposito_destino_nome'] ?? '',
                        $mv['setor'] ?? '', $mv['documento'] ?? '', $mv['fornecedor_nome'] ?? '', $mv['motivo'], $mv['usuario_nome'] ?? ''];
                }
                $nome = 'movimentacoes';
                break;

            case 'consumo':
                $filtros = $this->filtrosMovimento();
                $linhas = [['Unidade', 'Setor', 'Tipo', 'Código', 'Item', 'Quantidade', 'Unidade de medida', 'Valor (R$)']];
                foreach ($m->consumo($filtros) as $c) {
                    $linhas[] = [$un($c['unidade_id']), $c['setor'], AlmoxarifadoModel::TIPOS_MOVIMENTO[$c['tipo']] ?? $c['tipo'],
                        $c['item_codigo'], $c['item_descricao'], $q($c['quantidade']), $c['unidade_medida'], $r($c['valor'])];
                }
                $nome = 'consumo-por-setor';
                break;

            case 'itens':
                $filtros = ['q' => $this->termo('q'), 'categoria_id' => (int) ($_GET['categoria_id'] ?? 0), 'situacao' => (string) ($_GET['situacao'] ?? '')];
                $linhas = [['Código', 'Item', 'Categoria', 'Unidade de medida', 'Saldo', 'Mínimo', 'Ponto de reposição', 'Máximo', 'Custo médio (R$)', 'Situação']];
                foreach ($m->listarItens($filtros, 50000) as $i) {
                    $linhas[] = [$i['codigo'], $i['descricao'], $i['categoria_nome'] ?? '', $i['unidade_medida'], $q($i['estoque_atual']),
                        $q($i['estoque_minimo']), $q($i['ponto_reposicao']), $i['estoque_maximo'] !== null ? $q($i['estoque_maximo']) : '',
                        $r($i['custo_medio']), (int) $i['ativo'] === 1 ? 'Ativo' : 'Inativo'];
                }
                $nome = 'itens';
                break;

            default:
                $this->redirect(self::BASE);
                return;
        }

        $arquivo = $nome . '-' . date('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $arquivo . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($linhas as $linha) {
            fputcsv($out, array_map(static fn ($v) => self::celulaCsv((string) $v), $linha), ';', '"', '\\');
        }
        fclose($out);
        exit;
    }

    /** Evita que o Excel interprete a célula como fórmula. */
    private static function celulaCsv(string $v): string
    {
        return $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) && !is_numeric(str_replace(',', '.', $v)) ? "'" . $v : $v;
    }

    // ------------------------------------------------------------------
    // Apoio
    // ------------------------------------------------------------------

    private function pronto(string $nav): bool
    {
        if (!$this->enforceAdminPermissionKey('almoxarifado', 'visualizar', false)) {
            return false;
        }
        $esquema = $this->model()->esquema();
        if ($esquema !== 'ok') {
            $this->pagina($nav, 'Almoxarifado', ['esquema' => $esquema], 'pendente');

            return false;
        }

        return true;
    }

    private function pagina(string $nav, string $titulo, array $dados, ?string $view = null): void
    {
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/almoxarifado/' . ($view ?? $nav), $dados + [
            'title' => $titulo . ' - Almoxarifado - EducaTudo',
            'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(),
            'current_page' => 'almoxarifado',
            'almox_nav' => $nav,
            'almox_titulo' => $titulo,
            'flash_message' => $flash['message'] ?? '',
            'flash_type' => $flash['type'] ?? 'info',
            'unidade_varias' => RecursosUnidade::varias(),
            'unidade_opcoes' => RecursosUnidade::opcoes(),
            'unidade_rotulo' => RecursosUnidade::rotuloAtual(),
            'pode_cadastrar' => $this->pode('cadastrar'),
            'pode_alterar' => $this->pode('alterar'),
        ]);
    }

    private function pode(string $acao): bool
    {
        try {
            $perm = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $this->auth->getUser() ?: []);

            return \App\Core\AdminPermissionMatrix::can($perm, 'almoxarifado', $acao);
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Opções dos formulários de movimentação e requisição. */
    private function opcoesMovimento(): array
    {
        $m = $this->model();

        return [
            'itens_ativos' => $m->itensAtivos(),
            'depositos_ativos' => $m->depositosAtivos(),
            'depositos_destino' => $m->depositosDestino(),
            'fornecedores_ativos' => $m->fornecedoresAtivos(),
            'turmas' => $m->turmas(),
        ];
    }

    private function filtrosMovimento(): array
    {
        return [
            'tipo' => (string) ($_GET['tipo'] ?? ''),
            'deposito_id' => (int) ($_GET['deposito_id'] ?? 0),
            'item_id' => (int) ($_GET['item_id'] ?? 0),
            'de' => (string) ($_GET['de'] ?? ''),
            'ate' => (string) ($_GET['ate'] ?? ''),
        ];
    }

    /**
     * Permissão + CSRF + execução + flash + redirect.
     *
     * @param callable():string $acao
     */
    private function gravar(string $permissao, string $destino, callable $acao): void
    {
        if (!$this->enforceAdminPermissionKey('almoxarifado', $permissao, false)) {
            return;
        }
        $voltar = $this->voltar($destino);
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Atualize a página e tente de novo.', 'error');
            $this->redirect($voltar);
        }
        if ($this->model()->esquema() !== 'ok') {
            $this->redirect(self::BASE);
        }
        try {
            $this->setFlashMessage($acao(), 'success');
        } catch (\RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (Throwable $e) {
            error_log('[almoxarifado] ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível salvar. Tente de novo.', 'error');
        }
        $this->redirect($voltar);
    }

    /** Volta para a página de origem (com filtros) se for do almoxarifado. */
    private function voltar(string $padrao): string
    {
        $voltar = (string) ($_POST['_voltar'] ?? '');
        if ($voltar !== '' && preg_match('#^/admin/almoxarifado(/[a-z\-]*)?(\?[^\s<>"\']*)?$#', $voltar)) {
            return $voltar;
        }

        return self::BASE . $padrao;
    }

    private function statusRequisicao(int $id, string $status, string $mensagem): void
    {
        $this->gravar('alterar', '/requisicoes', function () use ($id, $status, $mensagem) {
            $this->requisicaoDaUnidade($id);
            $this->model()->mudarStatusRequisicao($id, $status, $this->usuarioId(), (string) ($_POST['observacoes'] ?? ''));

            return $mensagem;
        });
    }

    private function requisicaoDaUnidade(int $id): array
    {
        $req = $this->model()->requisicao($id);
        if (!$req || !RecursosUnidade::pode(isset($req['unidade_id']) ? (int) $req['unidade_id'] : null)) {
            throw new \RuntimeException('Requisição não encontrada nesta unidade.');
        }

        return $req;
    }

    private function usuarioId(): ?int
    {
        $user = $this->auth->getUser();

        return isset($user['id']) ? (int) $user['id'] : null;
    }

    private function termo(string $chave): string
    {
        return str_replace(['%', '_'], '', trim((string) ($_GET[$chave] ?? '')));
    }

    private function paginacao(int $total, int $porPagina = 20): array
    {
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = max(1, min((int) ($_GET['page'] ?? 1), $paginas));

        return [
            'total' => $total,
            'por_pagina' => $porPagina,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'offset' => ($pagina - 1) * $porPagina,
        ];
    }
}
}
