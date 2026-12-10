<?php

namespace App\Modulos\Patrimonio\Controllers;

use App\Modulos\Patrimonio\Models\AlmoxarifadoModel;
use App\Modulos\Patrimonio\Models\PatrimonioModel;
use App\Modulos\Patrimonio\Services\RecursosApoio;
use App\Modulos\Patrimonio\Services\RecursosUnidade;
use RuntimeException;
use Throwable;

require_once dirname(__DIR__) . '/Services/RecursosUnidade.php';
require_once dirname(__DIR__) . '/Services/RecursosApoio.php';
require_once dirname(__DIR__) . '/Models/AlmoxarifadoModel.php';
require_once dirname(__DIR__) . '/Models/PatrimonioModel.php';

if (!class_exists(__NAMESPACE__ . '\\PatrimonyAdminController', false)) {
/**
 * Patrimônio: painel, bens (com ficha), ambientes, movimentações, inventário
 * por campanha (leitura do QR pelo celular), categorias, termo de
 * responsabilidade e etiquetas com QR. Tudo filtrado pela unidade marcada no
 * topo do admin.
 */
class PatrimonyAdminController extends \App\Controllers\Admin\AdminBaseController
{
    use RecursosApoio;

    private const BASE = '/admin/patrimonio';
    private const LIMITE_PDF = 400;

    private ?PatrimonioModel $modelo = null;

    /** Destino depois da gravação, quando não é a página de origem. */
    private ?string $destinoForcado = null;

    private function model(): PatrimonioModel
    {
        return $this->modelo ??= new PatrimonioModel($this->db);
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
        $this->pagina('painel', 'Patrimônio', [
            'indicadores' => $m->indicadores(),
            'por_categoria' => $m->porCategoria(),
            'atencao' => $m->listarBens(['status' => 'nao_localizado'], 6),
            'manutencao' => $m->listarBens(['status' => 'manutencao'], 6),
            'emprestados' => $m->listarBens(['status' => 'emprestado'], 6),
            'campanhas' => $m->listarCampanhas(['status' => 'aberta']),
            'movimentos' => $m->listarMovimentos([], 8),
        ]);
    }

    public function bens(): void
    {
        if (!$this->pronto('bens')) {
            return;
        }
        $m = $this->model();
        $filtros = $this->filtrosBens();
        $pag = $this->paginacao($m->contarBens($filtros), 30);
        $this->pagina('bens', 'Bens', [
            'bens' => $m->listarBens($filtros, $pag['por_pagina'], $pag['offset']),
            'filtros' => $filtros,
            'paginacao' => $pag,
            'responsaveis' => $m->responsaveis(),
        ] + $this->opcoesBem());
    }

    public function ficha($id): void
    {
        if (!$this->pronto('bens')) {
            return;
        }
        $bem = $this->model()->bem((int) $id);
        if (!$bem || !RecursosUnidade::pode(isset($bem['unidade_id']) ? (int) $bem['unidade_id'] : null)) {
            $this->setFlashMessage('Bem não encontrado nesta unidade.', 'error');
            $this->redirect(self::BASE . '/bens');
        }
        $this->pagina('bens', $bem['numero_patrimonio'] . ' · ' . $bem['descricao'], [
            'bem' => $bem,
            'depreciacao' => PatrimonioModel::depreciacao($bem),
            'historico' => $this->model()->historico((int) $bem['id']),
            'qr' => $this->qrDataUri($this->urlQr((string) $bem['numero_patrimonio']), false),
        ] + $this->opcoesBem(), 'ficha');
    }

    public function ambientes(): void
    {
        if (!$this->pronto('ambientes')) {
            return;
        }
        $filtros = ['q' => $this->termo('q'), 'status' => (string) ($_GET['status'] ?? '')];
        $this->pagina('ambientes', 'Ambientes', [
            'ambientes' => $this->model()->listarAmbientes($filtros),
            'filtros' => $filtros,
        ]);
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
            'ambientes' => $m->ambientesAtivos(),
        ]);
    }

    public function inventario(): void
    {
        if (!$this->pronto('inventario')) {
            return;
        }
        $filtros = ['status' => (string) ($_GET['status'] ?? '')];
        $this->pagina('inventario', 'Inventário', [
            'campanhas' => $this->model()->listarCampanhas($filtros),
            'filtros' => $filtros,
            'ambientes' => $this->model()->ambientesAtivos(),
        ]);
    }

    public function campanha($id): void
    {
        if (!$this->pronto('inventario')) {
            return;
        }
        $c = $this->campanhaDaUnidade((int) $id, false);
        if (!$c) {
            $this->setFlashMessage('Inventário não encontrado nesta unidade.', 'error');
            $this->redirect(self::BASE . '/inventario');
        }
        $m = $this->model();
        $filtro = in_array($_GET['ver'] ?? '', ['pendentes', 'conferidos', 'divergentes'], true) ? (string) $_GET['ver'] : '';
        $ambientes = array_values(array_filter(
            $m->ambientesDestino(),
            static fn (array $a): bool => empty($c['unidade_id']) || (int) $a['unidade_id'] === (int) $c['unidade_id']
        ));
        $this->pagina('inventario', $c['nome'], [
            'campanha' => $c,
            'resumo' => $m->resumoCampanha($c),
            'itens' => $m->itensCampanha($c, $filtro),
            'ver' => $filtro,
            'ambientes_conferencia' => $ambientes,
        ], 'campanha');
    }

    public function categorias(): void
    {
        if (!$this->pronto('categorias')) {
            return;
        }
        $this->pagina('categorias', 'Categorias', [
            'categorias' => (new AlmoxarifadoModel($this->db))->categorias('patrimonio'),
        ]);
    }

    /** Destino do QR da etiqueta: abre a ficha do bem. */
    public function qr(): void
    {
        if (!$this->enforceAdminPermissionKey('patrimonio', 'visualizar', false)) {
            return;
        }
        $bem = $this->model()->bemPorNumero(PatrimonioModel::numeroLido((string) ($_GET['n'] ?? '')));
        if (!$bem) {
            $this->setFlashMessage('Nenhum bem com esse número de patrimônio.', 'error');
            $this->redirect(self::BASE . '/bens');
        }
        $this->redirect(self::BASE . '/bens/' . (int) $bem['id']);
    }

    // ------------------------------------------------------------------
    // Gravações
    // ------------------------------------------------------------------

    public function salvarBem($id = null): void
    {
        $id = $id ? (int) $id : null;
        $this->gravar($id ? 'alterar' : 'cadastrar', '/bens', function () use ($id) {
            $atual = $id ? (int) ($this->bemDaUnidade($id)['unidade_id'] ?? 0) : 0;
            // Sem escolha, vale a unidade marcada no topo (ou a única da escola).
            $unidade = RecursosUnidade::paraGravar((int) ($_POST['unidade_id'] ?? 0), $atual);
            $novo = $this->model()->salvarBem($_POST, $unidade, $id);
            if (!$id && !empty($_POST['abrir_ficha'])) {
                $this->destinoForcado = self::BASE . '/bens/' . $novo;
            }

            return $id ? 'Bem atualizado.' : 'Bem cadastrado.';
        });
    }

    public function movimentar(): void
    {
        $this->gravar('alterar', '/movimentacoes', function () {
            return $this->model()->movimentar($_POST, $this->usuarioId());
        });
    }

    public function salvarAmbiente($id = null): void
    {
        $id = $id ? (int) $id : null;
        $this->gravar($id ? 'alterar' : 'cadastrar', '/ambientes', function () use ($id) {
            $atual = 0;
            if ($id) {
                $amb = $this->ambienteDaUnidade($id);
                $atual = (int) ($amb['unidade_id'] ?? 0);
            }
            $unidade = RecursosUnidade::paraGravar((int) ($_POST['unidade_id'] ?? 0), $atual);
            if (RecursosUnidade::varias() && $unidade <= 0) {
                throw new RuntimeException('Escolha a unidade do ambiente.');
            }
            $this->model()->salvarAmbiente($_POST, $unidade, $id);

            return $id ? 'Ambiente atualizado.' : 'Ambiente cadastrado.';
        });
    }

    public function alternarAmbiente($id): void
    {
        $this->gravar('alterar', '/ambientes', function () use ($id) {
            $this->ambienteDaUnidade((int) $id);

            return $this->model()->alternarAmbiente((int) $id) ? 'Ambiente reativado.' : 'Ambiente inativado.';
        });
    }

    public function salvarCategoria($id = null): void
    {
        $id = $id ? (int) $id : null;
        $this->gravar($id ? 'alterar' : 'cadastrar', '/categorias', function () use ($id) {
            $alm = new AlmoxarifadoModel($this->db);
            if ($id && (($alm->categoria($id)['tipo'] ?? '') !== 'patrimonio')) {
                throw new RuntimeException('Categoria não encontrada.');
            }
            $alm->salvarCategoria('patrimonio', (string) ($_POST['nome'] ?? ''), $id);

            return $id ? 'Categoria renomeada.' : 'Categoria cadastrada.';
        });
    }

    public function alternarCategoria($id): void
    {
        $this->gravar('alterar', '/categorias', function () use ($id) {
            $alm = new AlmoxarifadoModel($this->db);
            if (($alm->categoria((int) $id)['tipo'] ?? '') !== 'patrimonio') {
                throw new RuntimeException('Categoria não encontrada.');
            }
            $alm->alternarCategoria((int) $id);

            return 'Situação da categoria alterada.';
        });
    }

    public function abrirCampanha(): void
    {
        $this->gravar('cadastrar', '/inventario', function () {
            $unidade = RecursosUnidade::paraGravar((int) ($_POST['unidade_id'] ?? 0));
            $id = $this->model()->abrirCampanha($_POST, $unidade, $this->usuarioId());
            $this->destinoForcado = self::BASE . '/inventario/' . $id;

            return 'Inventário aberto. Escolha o ambiente e comece a leitura.';
        });
    }

    /** Conferência de um bem. Responde JSON para a tela de leitura (fetch). */
    public function conferir($id): void
    {
        $json = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        if (!$json) {
            $this->gravar('alterar', '/inventario/' . (int) $id, function () use ($id) {
                $this->campanhaDaUnidade((int) $id, true);
                $r = $this->model()->conferir((int) $id, (string) ($_POST['numero'] ?? ''), (int) ($_POST['location_id'] ?? 0),
                    (string) ($_POST['status_conferencia'] ?? 'auto'), trim((string) ($_POST['observacoes'] ?? '')), $this->usuarioId());

                return $r['bem']['numero'] . ' · ' . $r['bem']['descricao'] . ': ' . $r['mensagem'];
            });

            return;
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!$this->enforceAdminPermissionKey('patrimonio', 'alterar', true)) {
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            http_response_code(419);
            echo json_encode(['ok' => false, 'erro' => 'Sessão expirada. Atualize a página.']);
            exit;
        }
        try {
            $this->campanhaDaUnidade((int) $id, true);
            $r = $this->model()->conferir((int) $id, (string) ($_POST['numero'] ?? ''), (int) ($_POST['location_id'] ?? 0),
                (string) ($_POST['status_conferencia'] ?? 'auto'), trim((string) ($_POST['observacoes'] ?? '')), $this->usuarioId());
            $c = $this->model()->campanha((int) $id);
            echo json_encode(['ok' => true, 'resumo' => $this->model()->resumoCampanha($c)] + $r, JSON_UNESCAPED_UNICODE);
        } catch (RuntimeException $e) {
            echo json_encode(['ok' => false, 'erro' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            error_log('[patrimonio] conferir: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['ok' => false, 'erro' => 'Não foi possível registrar. Tente de novo.']);
        }
        exit;
    }

    public function encerrarCampanha($id): void
    {
        $this->gravar('alterar', '/inventario/' . (int) $id, function () use ($id) {
            $this->campanhaDaUnidade((int) $id, true);
            $n = $this->model()->encerrarCampanha((int) $id, !empty($_POST['marcar_pendentes']), $this->usuarioId());

            return 'Inventário encerrado.' . ($n > 0 ? ' ' . $n . ' bem(ns) marcado(s) como não localizado(s).' : '');
        });
    }

    public function cancelarCampanha($id): void
    {
        $this->gravar('alterar', '/inventario', function () use ($id) {
            $this->campanhaDaUnidade((int) $id, true);
            $this->model()->cancelarCampanha((int) $id, $this->usuarioId());

            return 'Inventário cancelado. As conferências feitas continuam no histórico dos bens.';
        });
    }

    // ------------------------------------------------------------------
    // Documentos
    // ------------------------------------------------------------------

    /** Etiquetas com QR (PDF A4, 3 colunas) dos bens filtrados ou de um bem. */
    public function etiquetas(): void
    {
        if (!$this->enforceAdminPermissionKey('patrimonio', 'visualizar', false) || $this->model()->esquema() !== 'ok') {
            $this->redirect(self::BASE);
        }
        $bens = $this->bensDoDocumento();
        $etiquetas = [];
        foreach ($bens as $b) {
            $etiquetas[] = $b + ['qr' => $this->qrDataUri($this->urlQr((string) $b['numero_patrimonio']), true)];
        }
        $html = $this->renderizar('pdf_etiquetas', [
            'etiquetas' => $etiquetas,
            'escola' => $this->nomeEscola(),
        ]);
        $this->enviarPdf($html, 'etiquetas-patrimonio-' . date('Y-m-d'));
    }

    /** Termo de responsabilidade dos bens filtrados ou de um bem. */
    public function termo(): void
    {
        if (!$this->enforceAdminPermissionKey('patrimonio', 'visualizar', false) || $this->model()->esquema() !== 'ok') {
            $this->redirect(self::BASE);
        }
        $bens = $this->bensDoDocumento();
        $responsavel = trim((string) ($_GET['termo_responsavel'] ?? ''));
        if ($responsavel === '' && !empty($_GET['responsavel'])) {
            $responsavel = trim((string) $_GET['responsavel']);
        }
        if ($responsavel === '' && count($bens) === 1) {
            $responsavel = (string) ($bens[0]['responsavel_nome'] ?? '');
        }
        $html = $this->renderizar('pdf_termo', [
            'bens' => $bens,
            'escola' => $this->nomeEscola(),
            'unidade' => RecursosUnidade::varias() ? RecursosUnidade::rotuloAtual() : '',
            'responsavel' => $responsavel,
            'documento' => trim((string) ($_GET['termo_documento'] ?? '')),
            'cargo' => trim((string) ($_GET['termo_cargo'] ?? '')),
            'emissor' => (string) ($this->auth->getUser()['nome'] ?? ''),
        ]);
        $this->enviarPdf($html, 'termo-responsabilidade-' . date('Y-m-d'));
    }

    public function exportar($tipo): void
    {
        if (!$this->enforceAdminPermissionKey('patrimonio', 'visualizar', false)) {
            return;
        }
        if ($this->model()->esquema() !== 'ok') {
            $this->redirect(self::BASE);
        }
        $m = $this->model();
        $r = static fn ($v): string => number_format((float) $v, 2, ',', '');
        $d = static fn ($v): string => $v ? date('d/m/Y', strtotime((string) $v)) : '';
        $un = static fn ($id): string => RecursosUnidade::nome(isset($id) ? (int) $id : null) ?: 'Sem unidade';

        switch ((string) $tipo) {
            case 'bens':
                $linhas = [['Nº patrimônio', 'Descrição', 'Categoria', 'Marca', 'Modelo', 'Nº de série', 'Unidade', 'Ambiente', 'Responsável',
                    'Situação', 'Origem', 'Aquisição', 'Nota fiscal', 'Valor de aquisição (R$)', 'Vida útil (meses)', 'Valor contábil (R$)', 'Garantia até']];
                foreach ($m->listarBens($this->filtrosBens(), 50000) as $b) {
                    $linhas[] = [$b['numero_patrimonio'], $b['descricao'], $b['categoria_nome'] ?? '', $b['marca'] ?? '', $b['modelo'] ?? '',
                        $b['numero_serie'] ?? '', $un($b['unidade_id']), $b['ambiente_nome'] ?? '', $b['responsavel_nome'] ?? '',
                        PatrimonioModel::STATUS_BEM[$b['status']] ?? $b['status'], PatrimonioModel::ORIGENS[$b['origem']] ?? $b['origem'],
                        $d($b['data_aquisicao']), $b['nota_fiscal'] ?? '', $r($b['valor_aquisicao']), (int) $b['vida_util_meses'],
                        $r($b['valor_contabil']), $d($b['garantia_ate'])];
                }
                $this->enviarCsv('bens-patrimonio', $linhas);
                return;

            case 'movimentacoes':
                $linhas = [['Data', 'Tipo', 'Nº patrimônio', 'Bem', 'Unidade de origem', 'Ambiente de origem', 'Unidade de destino', 'Ambiente de destino',
                    'Responsável anterior', 'Responsável novo', 'Motivo', 'Documento', 'Registrado por']];
                foreach ($m->listarMovimentos($this->filtrosMovimento(), 50000) as $mv) {
                    $linhas[] = [date('d/m/Y H:i', strtotime($mv['created_at'])), PatrimonioModel::TIPOS_MOVIMENTO[$mv['tipo']] ?? $mv['tipo'],
                        $mv['numero_patrimonio'], $mv['descricao'], $un($mv['unidade_origem_id']), $mv['origem_nome'] ?? '',
                        $un($mv['unidade_destino_id']), $mv['destino_nome'] ?? '', $mv['responsavel_origem'] ?? '', $mv['responsavel_destino'] ?? '',
                        $mv['motivo'], $mv['documento'] ?? '', $mv['usuario_nome'] ?? ''];
                }
                $this->enviarCsv('movimentacoes-patrimonio', $linhas);
                return;

            case 'inventario':
                $c = $this->campanhaDaUnidade((int) ($_GET['campanha'] ?? 0), false);
                if (!$c) {
                    $this->redirect(self::BASE . '/inventario');
                }
                $linhas = [['Nº patrimônio', 'Bem', 'Ambiente cadastrado', 'Resultado', 'Local da conferência', 'Conferido em', 'Observação']];
                foreach ($m->itensCampanha($c, '', 100000) as $i) {
                    $linhas[] = [$i['numero_patrimonio'], $i['descricao'], $i['ambiente_nome'] ?? '',
                        $i['status_conferencia'] ? (PatrimonioModel::STATUS_CONFERENCIA[$i['status_conferencia']] ?? $i['status_conferencia']) : 'Pendente',
                        $i['conferido_local'] ?? '', $i['conferido_em'] ? date('d/m/Y H:i', strtotime($i['conferido_em'])) : '', $i['conferencia_obs'] ?? ''];
                }
                $this->enviarCsv('inventario-' . (int) $c['id'], $linhas);
                return;
        }
        $this->redirect(self::BASE);
    }

    // ------------------------------------------------------------------
    // Apoio
    // ------------------------------------------------------------------

    private function pronto(string $nav): bool
    {
        if (!$this->enforceAdminPermissionKey('patrimonio', 'visualizar', false)) {
            return false;
        }
        $esquema = $this->model()->esquema();
        if ($esquema !== 'ok') {
            $this->pagina($nav, 'Patrimônio', ['esquema' => $esquema], 'pendente');

            return false;
        }

        return true;
    }

    private function pagina(string $nav, string $titulo, array $dados, ?string $view = null): void
    {
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/patrimonio/' . ($view ?? $nav), $dados + [
            'title' => $titulo . ' - Patrimônio - EducaTudo',
            'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(),
            'current_page' => 'patrimonio',
            'patri_nav' => $nav,
            'patri_titulo' => $titulo,
            'flash_message' => $flash['message'] ?? '',
            'flash_type' => $flash['type'] ?? 'info',
            'unidade_varias' => RecursosUnidade::varias(),
            'unidade_opcoes' => RecursosUnidade::opcoes(),
            'unidade_rotulo' => RecursosUnidade::rotuloAtual(),
            'pode_cadastrar' => $this->podeChave('patrimonio', 'cadastrar'),
            'pode_alterar' => $this->podeChave('patrimonio', 'alterar'),
        ]);
    }

    /** Opções dos formulários de bem, movimentação e termo. */
    private function opcoesBem(): array
    {
        $m = $this->model();

        return [
            'categorias' => (new AlmoxarifadoModel($this->db))->categorias('patrimonio', true),
            'ambientes' => $m->ambientesAtivos(),
            'ambientes_destino' => $m->ambientesDestino(),
            'fornecedores' => $m->fornecedoresAtivos(),
            'proximo_numero' => $m->proximoNumero(),
        ];
    }

    private function filtrosBens(): array
    {
        return [
            'q' => $this->termo('q'),
            'categoria_id' => (int) ($_GET['categoria_id'] ?? 0),
            'location_id' => (int) ($_GET['location_id'] ?? 0),
            'status' => (string) ($_GET['status'] ?? ''),
            'responsavel' => trim((string) ($_GET['responsavel'] ?? '')),
        ];
    }

    private function filtrosMovimento(): array
    {
        return [
            'q' => $this->termo('q'),
            'tipo' => (string) ($_GET['tipo'] ?? ''),
            'location_id' => (int) ($_GET['location_id'] ?? 0),
            'asset_id' => (int) ($_GET['asset_id'] ?? 0),
            'de' => (string) ($_GET['de'] ?? ''),
            'ate' => (string) ($_GET['ate'] ?? ''),
        ];
    }

    /** Bens de um documento (etiqueta/termo): ?id= de um bem ou os filtros da lista. */
    private function bensDoDocumento(): array
    {
        $m = $this->model();
        $id = (int) ($_GET['id'] ?? 0);
        $filtros = $id > 0 ? ['ids' => [$id], 'status' => 'todos'] : $this->filtrosBens() + ['ordem' => 'numero'];
        $bens = $m->listarBens($filtros, self::LIMITE_PDF);
        if (!$bens) {
            $this->setFlashMessage('Nenhum bem encontrado com esses filtros.', 'error');
            $this->redirect(self::BASE . '/bens');
        }

        return $bens;
    }

    private function urlQr(string $numero): string
    {
        $base = defined('URL') ? rtrim((string) URL, '/') : '';

        return $base . self::BASE . '/qr?n=' . rawurlencode($numero);
    }

    /** QR em data URI. PNG para o PDF (dompdf), SVG na tela. */
    private function qrDataUri(string $conteudo, bool $png): string
    {
        try {
            $opcoes = new \chillerlan\QRCode\QROptions([
                'outputType' => $png ? \chillerlan\QRCode\QRCode::OUTPUT_IMAGE_PNG : \chillerlan\QRCode\QRCode::OUTPUT_MARKUP_SVG,
                'eccLevel' => \chillerlan\QRCode\QRCode::ECC_M,
                'scale' => $png ? 5 : 4,
                'outputBase64' => true,
                'addQuietzone' => true,
            ]);
            $saida = (new \chillerlan\QRCode\QRCode($opcoes))->render($conteudo);

            return is_string($saida) && str_starts_with($saida, 'data:image/') ? $saida : '';
        } catch (Throwable $e) {
            if ($png) {
                return $this->qrDataUri($conteudo, false);
            }
            error_log('[patrimonio] QR: ' . $e->getMessage());

            return '';
        }
    }

    /** Renderiza uma view de documento (sem layout). */
    private function renderizar(string $view, array $dados): string
    {
        extract($dados, EXTR_SKIP);
        ob_start();
        include dirname(__DIR__) . '/Views/admin/patrimonio/' . $view . '.php';

        return (string) ob_get_clean();
    }

    /**
     * Permissão + CSRF + execução + flash + redirect.
     *
     * @param callable():string $acao
     */
    private function gravar(string $permissao, string $destino, callable $acao): void
    {
        if (!$this->enforceAdminPermissionKey('patrimonio', $permissao, false)) {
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
        } catch (RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (Throwable $e) {
            error_log('[patrimonio] ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível salvar. Tente de novo.', 'error');
        }
        $this->redirect($this->destinoForcado ?? $voltar);
    }

    /** Volta para a página de origem (com filtros) se for do patrimônio. */
    private function voltar(string $padrao): string
    {
        $voltar = (string) ($_POST['_voltar'] ?? '');
        if ($voltar !== '' && preg_match('#^/admin/patrimonio(/[a-z0-9\-/]*)?(\?[^\s<>"\']*)?$#', $voltar)) {
            return $voltar;
        }

        return self::BASE . $padrao;
    }

    private function bemDaUnidade(int $id): array
    {
        $bem = $this->model()->bem($id);
        if (!$bem || !RecursosUnidade::pode(isset($bem['unidade_id']) ? (int) $bem['unidade_id'] : null)) {
            throw new RuntimeException('Bem não encontrado nesta unidade.');
        }

        return $bem;
    }

    private function ambienteDaUnidade(int $id): array
    {
        $amb = $this->model()->ambiente($id);
        if (!$amb || !RecursosUnidade::pode(isset($amb['unidade_id']) ? (int) $amb['unidade_id'] : null)) {
            throw new RuntimeException('Ambiente não encontrado nesta unidade.');
        }

        return $amb;
    }

    private function campanhaDaUnidade(int $id, bool $lancar): ?array
    {
        $c = $this->model()->campanha($id);
        // Campanha sem unidade só existe em escola com uma unidade (ou nenhuma).
        $ok = $c && (empty($c['unidade_id']) ? !RecursosUnidade::varias() || RecursosUnidade::acessa(null) : RecursosUnidade::acessa((int) $c['unidade_id']));
        if (!$ok) {
            if ($lancar) {
                throw new RuntimeException('Inventário não encontrado nesta unidade.');
            }

            return null;
        }

        return $c;
    }
}
}

if (!class_exists('PatrimonyAdminController', false) && class_exists(__NAMESPACE__ . '\\PatrimonyAdminController', false)) {
    class_alias(__NAMESPACE__ . '\\PatrimonyAdminController', 'PatrimonyAdminController');
}
