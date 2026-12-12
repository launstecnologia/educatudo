<?php

namespace App\Modulos\ModelosDocumentos\Controllers;
/**
 * Admin — CRUD de modelos de documentos (HTML editável + placeholders).
 */


use App\Modulos\ModelosDocumentos\Services\AssistenteDocumentoService;
use App\Modulos\ModelosDocumentos\Services\DemonstracaoDocumentoService;
use App\Modulos\ModelosDocumentos\Services\EmissaoCampoVariavelService;
use App\Modulos\ModelosDocumentos\Services\ImportadorModeloPlanilhaService;
use App\Modulos\ModelosDocumentos\Services\LayoutsHistoricoEscolar;
use App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService;
use App\Modulos\ModelosDocumentos\Services\ReprodutorLayoutDocumentoService;

if (!class_exists(__NAMESPACE__ . '\\ModeloDocumentoAdminController', false)) {
class ModeloDocumentoAdminController extends \App\Controllers\Admin\AdminBaseController
{
    private ModeloDocumentoService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new ModeloDocumentoService($this->db);
    }

    public function index(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'visualizar', false)) {
            return;
        }
        $categoria = $this->categoriaDaRequest();
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/modelos-documentos/index', [
            'title' => 'Layout de documentos — EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'modelos_documentos',
            'flash_message' => $flash['message'],
            'flash_type' => $flash['type'],
            'lista' => $this->service->listarPorCategoria($categoria, false),
            'categoria' => $categoria,
            'categorias' => ModeloDocumentoService::CATEGORIAS,
            'schema_pronto' => $this->service->schemaReady(),
            'layout_pronto' => $this->service->layoutPadraoReady(),
            'layouts_historico' => LayoutsHistoricoEscolar::catalogo(),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function layout(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'visualizar', false)) {
            return;
        }
        $flash = $this->getFlashMessage();
        $layout = $this->service->getLayoutPadrao();
        $unidades = [];
        try {
            $unidades = (new \App\Models\Education\SchoolUnit())->getActive() ?: [];
        } catch (\Throwable $e) {
            $unidades = [];
        }
        $this->viewWithLayout('admin', 'admin/modelos-documentos/layout', [
            'title' => 'Papel timbrado — EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'modelos_documentos',
            'flash_message' => $flash['message'],
            'flash_type' => $flash['type'],
            'layout' => $layout,
            'unidades' => $unidades,
            'cargos' => ModeloDocumentoService::CARGOS_ASSINANTE,
            'layout_pronto' => $this->service->layoutPadraoReady(),
            'csrf_token' => $this->generateCsrfToken(),
            'preview_cabecalho' => $this->service->resolverImagemSrc((string) ($layout['imagem_cabecalho'] ?? ''), $this->config),
            'preview_rodape' => $this->service->resolverImagemSrc((string) ($layout['imagem_rodape'] ?? ''), $this->config),
        ]);
    }

    public function salvarLayout(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'alterar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? $_POST['_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada.', 'error');
            $this->redirect('/admin/modelos-documentos/layout');
            return;
        }
        try {
            $data = [
                'cabecalho_html' => $_POST['cabecalho_html'] ?? '',
                'rodape_html' => $_POST['rodape_html'] ?? '',
                'razao_social' => $_POST['razao_social'] ?? '',
                'cnpj' => $_POST['cnpj'] ?? '',
                'unidade_assinatura_id' => (int) ($_POST['unidade_assinatura_id'] ?? 0),
                'cargo_assinante' => $_POST['cargo_assinante'] ?? 'direcao',
                'assinante_nome' => $_POST['assinante_nome'] ?? '',
            ];
            if (!empty($_POST['remover_imagem_cabecalho'])) {
                $data['imagem_cabecalho'] = '';
            } elseif (!empty($_FILES['imagem_cabecalho']['tmp_name'])) {
                $data['imagem_cabecalho'] = $this->salvarUploadImagem($_FILES['imagem_cabecalho'], 'cab');
            }
            if (!empty($_POST['remover_imagem_rodape'])) {
                $data['imagem_rodape'] = '';
            } elseif (!empty($_FILES['imagem_rodape']['tmp_name'])) {
                $data['imagem_rodape'] = $this->salvarUploadImagem($_FILES['imagem_rodape'], 'rod');
            }
            $this->service->salvarLayoutPadrao($data, $this->auth->getUser() ?: null);
            $this->setFlashMessage('Papel timbrado salvo. Declarações e documentos oficiais que herdarem o layout passam a usar esta identidade.', 'success');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/modelos-documentos/layout');
    }

    public function create(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'cadastrar', false)) {
            return;
        }
        if (!empty($_GET['legado'])) {
            $this->renderForm(null);
            return;
        }
        $origemId = (int) ($_GET['duplicar'] ?? 0);
        if ($origemId > 0) {
            $origem = $this->service->findById($origemId);
            if (!$origem) {
                $this->setFlashMessage('Modelo não encontrado.', 'error');
                $this->redirect($this->urlLista());
                return;
            }
            if (!$this->podeEditarModelo($origem)) {
                return;
            }
            $this->renderEditor($origem, true);
            return;
        }
        $this->renderEditor(null);
    }

    public function edit(int $id): void
    {
        $modelo = $this->service->findById($id);
        if (!$modelo) {
            $this->setFlashMessage('Modelo não encontrado.', 'error');
            $this->redirect($this->urlLista());
            return;
        }
        if (!$this->podeEditarModelo($modelo)) {
            return;
        }
        if (!empty($_GET['legado'])) {
            $this->renderForm($modelo);
            return;
        }
        $this->renderEditor($modelo);
    }

    public function editor(?int $id = null): void
    {
        if ($id && $id > 0) {
            $this->edit($id);
            return;
        }
        $this->create();
    }

    /**
     * Turmas, alunos e notas reais para a demonstração do editor.
     */
    public function demonstracao(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'visualizar')) {
            return;
        }
        $turmaId = max(0, (int) ($_GET['turma_id'] ?? 0));
        $alunoId = max(0, (int) ($_GET['aluno_id'] ?? 0));
        $regraAcademicaId = max(0, (int) ($_GET['regra_academica_id'] ?? 0));
        $demonstrativoId = max(0, (int) ($_GET['demonstrativo_id'] ?? 0));
        $layoutBoletimId = max(0, (int) ($_GET['layout_boletim_id'] ?? 0));
        // Compat: boletim_id antigo = Demonstrativo de Notas (cadastro em boletins).
        $boletimId = max(0, (int) ($_GET['boletim_id'] ?? 0));
        $fonteTipoGet = strtolower(trim((string) ($_GET['fonte_tipo'] ?? '')));
        $fonteTipo = in_array($fonteTipoGet, ['demonstrativo', 'layout'], true) ? $fonteTipoGet : 'auto';
        $fonteQuadro = 0;
        if ($demonstrativoId > 0) {
            $fonteQuadro = $demonstrativoId;
            if ($fonteTipo === 'auto') {
                $fonteTipo = 'demonstrativo';
            }
        } elseif ($layoutBoletimId > 0) {
            $fonteQuadro = $layoutBoletimId;
            if ($fonteTipo === 'auto') {
                $fonteTipo = 'layout';
            }
        } elseif ($boletimId > 0) {
            $fonteQuadro = $boletimId;
        }
        // Sem tipo explícito + só regra: Demonstrativo (todos os períodos do ano).
        if ($regraAcademicaId > 0 && $fonteTipo === 'auto' && $fonteQuadro <= 0) {
            $fonteTipo = 'demonstrativo';
        }
        $chave = (string) ($_GET['chave'] ?? '1127');
        try {
            $pacote = (new DemonstracaoDocumentoService($this->db))->pacote(
                $turmaId,
                $alunoId,
                $chave,
                $fonteQuadro,
                $fonteTipo,
                $regraAcademicaId
            );
            if ($regraAcademicaId > 0) {
                $pacote['regra_academica_id'] = $regraAcademicaId;
            }
            unset($pacote['linhas']);
            $this->json($pacote);
        } catch (\Throwable $e) {
            error_log('ModeloDocumento demonstracao: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Não foi possível carregar os dados da demonstração.'], 400);
        }
    }

    public function assistente(): void
    {
        $usuario = $this->auth->getUser() ?: [];
        if (!AssistenteDocumentoService::podeUsar($this->db, $usuario)) {
            $this->json(['success' => false, 'error' => 'Sem permissão para esta ação.'], 403);
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['_token'] ?? ''))) {
            $this->json(['success' => false, 'error' => 'Sessão expirada. Recarregue o editor.'], 403);
            return;
        }
        if (!AssistenteDocumentoService::iaDisponivel()) {
            $this->json(['success' => false, 'error' => 'Chat indisponível. Ative TudiCoins para esta escola no Master.'], 403);
            return;
        }

        try {
            $mensagens = AssistenteDocumentoService::mensagensDoPedido($_POST['mensagens'] ?? null);
            $jobId = AssistenteDocumentoService::enfileirar($mensagens, (int) $usuario['id']);
            $this->json(['success' => true, 'job_id' => $jobId]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $saldoInsuficiente = str_starts_with($e->getMessage(), 'TudiCoins insuficientes');
            error_log('Assistente de documentos: ' . $e->getMessage());
            $this->json(['success' => false, 'error' => $saldoInsuficiente
                ? 'TudiCoins insuficientes na carteira da escola.'
                : 'Não foi possível enviar a mensagem.'], $saldoInsuficiente ? 402 : 500);
        }
    }

    /**
     * Envia a foto de um documento para a IA montar o layout do editor.
     */
    public function reproduzirImagem(): void
    {
        $creditoModulo = ReprodutorLayoutDocumentoService::ACAO;
        if (!class_exists('AdminPermissionMatrix')) {
        }
        $user = $this->auth->getUser() ?: [];
        $permissions = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user);
        $pode = \App\Core\AdminPermissionMatrix::can($permissions, 'modelos_documentos', 'alterar')
            || \App\Core\AdminPermissionMatrix::can($permissions, 'modelos_documentos', 'cadastrar');
        if (!$pode) {
            $this->json(['success' => false, 'error' => 'Sem permissão para esta ação.'], 403);
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['_token'] ?? $_POST['csrf_token'] ?? ''))) {
            $this->json(['success' => false, 'error' => 'Sessão expirada.'], 403);
            return;
        }
        if (!ReprodutorLayoutDocumentoService::iaDisponivel()) {
            $this->json(['success' => false, 'error' => 'Reproduzir de imagem indisponível. Ative TudiCoins para esta escola no Master.'], 403);
            return;
        }
        $cobraTudicoins = \App\Core\CreditosModuleRegistry::acaoIaDisponivel($creditoModulo);

        $file = $_FILES['imagem'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->json(['success' => false, 'error' => 'Envie uma imagem do documento (foto ou scan).'], 400);
            return;
        }
        if ((int) ($file['size'] ?? 0) > 8 * 1024 * 1024) {
            $this->json(['success' => false, 'error' => 'Imagem muito grande. Use até 8 MB.'], 400);
            return;
        }

        $mime = 'application/octet-stream';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = finfo_file($finfo, (string) ($file['tmp_name'] ?? ''));
                finfo_close($finfo);
                if (is_string($detected) && $detected !== '') {
                    $mime = $detected;
                }
            }
        }
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($allowed[$mime])) {
            $this->json(['success' => false, 'error' => 'Use JPG, PNG ou WebP.'], 400);
            return;
        }

        $path = null;
        $creditosRef = 'modelo_doc_ia:' . bin2hex(random_bytes(10));
        $debitou = false;
        try {
            $slug = defined('TENANT_SLUG') ? preg_replace('/[^a-z0-9_-]/i', '', (string) TENANT_SLUG) : 'tenant';
            if (!is_string($slug) || $slug === '') {
                $slug = 'tenant';
            }
            $base = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4)) . '/storage/tmp/modelos_documentos_ia/' . $slug;
            if (!is_dir($base) && !mkdir($base, 0700, true) && !is_dir($base)) {
                throw new \RuntimeException('Não foi possível preparar o envio da imagem.');
            }
            $path = $base . '/doc-' . (int) ($user['id'] ?? 0) . '-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
            if (!move_uploaded_file((string) $file['tmp_name'], $path)) {
                throw new \RuntimeException('Não foi possível salvar a imagem para processamento.');
            }
            @chmod($path, 0600);

            $payloadJob = [
                'arquivo' => [
                    'path' => $path,
                    'mime' => $mime,
                    'slug' => $slug,
                ],
            ];
            if ($cobraTudicoins) {
                $creditos = new \App\Services\CreditosService();
                if (!$creditos->podeConsumir('escola', \App\Core\CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID, $creditoModulo)) {
                    throw new \RuntimeException('TudiCoins insuficientes na carteira da escola.');
                }
                $creditos->consumirEscola($creditoModulo, $creditosRef);
                $debitou = true;
                $payloadJob['credits_ref'] = $creditosRef;
                $payloadJob['credits_modulo'] = $creditoModulo;
            }

            $jobId = \App\Services\AIJobService::enqueue(
                ReprodutorLayoutDocumentoService::ACAO,
                $payloadJob,
                (int) ($user['id'] ?? 0),
                'admin'
            );

            $this->json([
                'success' => true,
                'job_id' => $jobId,
                'message' => 'Imagem enviada. A IA está montando o layout.',
            ]);
        } catch (\Throwable $e) {
            if ($debitou) {
                try {
                    (new \App\Services\CreditosService())->estornarPorReferencia($creditoModulo, $creditosRef);
                } catch (\Throwable $estornoErro) {
                    error_log('Reproduzir modelo por imagem estorno: ' . $estornoErro->getMessage());
                }
            }
            if (is_string($path) && is_file($path)) {
                @unlink($path);
            }
            error_log('Reproduzir modelo por imagem: ' . $e->getMessage());
            $avisos = [
                'Não foi possível preparar o envio da imagem.',
                'Não foi possível salvar a imagem para processamento.',
                'TudiCoins insuficientes na carteira da escola.',
            ];
            $aviso = in_array($e->getMessage(), $avisos, true)
                ? $e->getMessage()
                : 'Não foi possível enviar a imagem.';
            $status = str_contains($e->getMessage(), 'TudiCoins') ? 402 : 500;
            $this->json(['success' => false, 'error' => $aviso], $status);
        }
    }

    public function salvarEstruturaNovo(): void
    {
        $this->persistirEstrutura(0);
    }

    public function salvarEstrutura(int $id): void
    {
        $this->persistirEstrutura($id);
    }

    public function store(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'cadastrar', false)) {
            return;
        }
        $this->persist(null);
    }

    public function update(int $id): void
    {
        $modelo = $this->service->findById($id);
        if (!$modelo) {
            $this->setFlashMessage('Modelo não encontrado.', 'error');
            $this->redirect($this->urlLista());
            return;
        }
        if (!$this->podeEditarModelo($modelo)) {
            return;
        }
        $this->persist($id);
    }

    public function destroy(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'excluir', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? $_POST['_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada.', 'error');
            $this->redirect($this->urlLista());
            return;
        }
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $this->service->excluir($id);
            $this->setFlashMessage('Modelo excluído.', 'success');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect($this->urlLista());
    }

    /** PDF de pré-visualização com dados fictícios (abre em nova aba). */
    public function preview(int $id): void
    {
        $modelo = $this->service->findById($id);
        if (!$modelo) {
            $this->setFlashMessage('Modelo não encontrado.', 'error');
            $this->redirect($this->urlLista());
            return;
        }

        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'visualizar', false)) {
            return;
        }

        $turmaId = max(0, (int) ($_GET['turma_id'] ?? 0));
        $alunoId = max(0, (int) ($_GET['aluno_id'] ?? 0));
        if (($alunoId > 0) !== ($turmaId > 0)) {
            http_response_code(422);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Selecione turma e aluno para a prévia individual.';
            return;
        }
        $vars = $alunoId > 0 ? [] : $this->service->varsExemploDoModelo($modelo);
        $estruturaModelo = is_array($modelo['estrutura'] ?? null) ? $modelo['estrutura'] : [];
        if ($estruturaModelo === [] && !empty($modelo['estrutura_json'])) {
            $decodedEst = json_decode((string) $modelo['estrutura_json'], true);
            $estruturaModelo = is_array($decodedEst) ? $decodedEst : [];
        }
        $regraAcademicaId = max(0, (int) ($_GET['regra_academica_id'] ?? ($estruturaModelo['fonte_regra_academica_id'] ?? 0)));
        $demonstrativoId = max(0, (int) ($_GET['demonstrativo_id'] ?? ($estruturaModelo['fonte_demonstrativo_id'] ?? 0)));
        $layoutBoletimId = max(0, (int) ($_GET['layout_boletim_id'] ?? ($estruturaModelo['fonte_boletim_id'] ?? 0)));
        $boletimIdGet = max(0, (int) ($_GET['boletim_id'] ?? 0));
        $fonteTipoGet = strtolower(trim((string) ($_GET['fonte_tipo'] ?? '')));
        $fonteTipo = in_array($fonteTipoGet, ['demonstrativo', 'layout'], true) ? $fonteTipoGet : 'auto';
        $boletimId = 0;
        if ($fonteTipo === 'layout') {
            $boletimId = $layoutBoletimId > 0 ? $layoutBoletimId : $boletimIdGet;
        } elseif ($fonteTipo === 'demonstrativo') {
            $boletimId = $demonstrativoId > 0 ? $demonstrativoId : $boletimIdGet;
        } elseif ($demonstrativoId > 0) {
            $boletimId = $demonstrativoId;
            $fonteTipo = 'demonstrativo';
        } elseif ($layoutBoletimId > 0) {
            $boletimId = $layoutBoletimId;
            $fonteTipo = 'layout';
        } elseif ($boletimIdGet > 0) {
            $boletimId = $boletimIdGet;
        }
        if ($regraAcademicaId > 0 && $fonteTipo === 'auto' && $boletimId <= 0) {
            $fonteTipo = 'demonstrativo';
        }
        if ($turmaId > 0 && $alunoId > 0) {
            try {
                $demo = new \App\Modulos\ModelosDocumentos\Services\DemonstracaoDocumentoService($this->db);
                $chaveGrade = $demo::chaveGradeDoCodigo((string) ($modelo['codigo'] ?? ''));
                $pacote = $demo->pacote($turmaId, $alunoId, $chaveGrade, $boletimId, $fonteTipo, $regraAcademicaId);
                if (empty($pacote['vars']) || !is_array($pacote['vars'])) {
                    throw new \RuntimeException('Dados indisponíveis para a seleção.');
                }
                $vars = $pacote['vars'];
                // Garante o quadro do assistente (PP/PU/CH…), não a grade genérica Nota/Falta.
                $htmlQuadro = trim((string) ($pacote['html_quadro'] ?? ''));
                if ($htmlQuadro === '' && is_string($pacote['vars']['quadro_notas_html'] ?? null)) {
                    $htmlQuadro = trim((string) $pacote['vars']['quadro_notas_html']);
                }
                if ($boletimId > 0 && $htmlQuadro !== '') {
                    $vars['quadro_notas_html'] = $htmlQuadro;
                }
                if (is_array($pacote['linhas'] ?? null) && $pacote['linhas'] !== []) {
                    $vars['_grade_fonte'] = ['componentes' => $pacote['linhas']];
                }
            } catch (\Throwable $e) {
                error_log('ModeloDocumento preview demonstracao: ' . $e->getMessage());
                http_response_code(422);
                header('Content-Type: text/plain; charset=UTF-8');
                echo 'Não foi possível gerar a prévia com os dados selecionados. Confira turma, aluno e ano letivo.';
                return;
            }
        }
        $vars['_pdf_teste'] = $alunoId <= 0 && $turmaId <= 0;
        $estilo = ModeloDocumentoService::estiloDoModelo($modelo);
        $html = $this->service->renderHtml($modelo, $vars, $estilo, $this->config);
        $nome = preg_replace('/[^a-z0-9_-]+/i', '_', (string) ($modelo['codigo'] ?? 'modelo')) ?: 'modelo';

        $pdfBin = (new \App\Modulos\ModelosDocumentos\Services\GeradorPdfFolhaService())->gerarSeFolhaOficial($html);

        $oldDisplayErrors = ini_get('display_errors');
        ini_set('display_errors', '0');
        try {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            if (!is_string($pdfBin)) {
                $options = new \Dompdf\Options();
                $options->set('isHtml5ParserEnabled', true);
                // Remote off: evita SSRF via <img src="http://…"> no HTML editável pelo admin.
                $options->set('isRemoteEnabled', false);
                $options->set('defaultFont', 'DejaVu Sans');
                $chroot = defined('BASE_PATH') ? (BASE_PATH . '/storage') : null;
                if (is_string($chroot) && is_dir($chroot)) {
                    $options->setChroot($chroot);
                }

                $dompdf = new \Dompdf\Dompdf($options);
                $dompdf->loadHtml($html, 'UTF-8');
                $this->service->aplicarPapelDompdf($dompdf, $modelo);
                $dompdf->render();
                $pdfBin = $dompdf->output();
            }

            if (!headers_sent()) {
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="preview_' . $nome . '.pdf"');
                header('Content-Length: ' . strlen($pdfBin));
                header('Cache-Control: no-store, no-cache, must-revalidate');
                header('Pragma: no-cache');
            }
            echo $pdfBin;
            exit;
        } catch (\Throwable $e) {
            ini_set('display_errors', (string) $oldDisplayErrors);
            $this->setFlashMessage('Falha ao gerar pré-visualização: ' . $e->getMessage(), 'error');
            $this->redirect('/admin/modelos-documentos/' . $id . '/edit');
        }
    }

    private function persist(?int $id): void
    {
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? $_POST['_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada.', 'error');
            $this->redirect($id ? '/admin/modelos-documentos/' . $id . '/edit' : '/admin/modelos-documentos/create' . $this->queryCategoria());
            return;
        }

        try {
            $data = [
                'codigo' => $_POST['codigo'] ?? '',
                'nome' => $_POST['nome'] ?? '',
                'descricao' => $_POST['descricao'] ?? '',
                'cabecalho_html' => $_POST['cabecalho_html'] ?? '',
                'corpo_html' => $_POST['corpo_html'] ?? '',
                'rodape_html' => $_POST['rodape_html'] ?? '',
                'ativo' => isset($_POST['ativo']) ? 1 : 0,
                'orientacao' => ($_POST['orientacao'] ?? '') === 'paisagem' ? 'paisagem' : 'retrato',
                'formato_papel' => $_POST['formato_papel'] ?? 'a4',
                'margem_mm' => $_POST['margem_mm'] ?? 20,
                'espacamento_linha' => $_POST['espacamento_linha'] ?? 1.5,
                'usar_layout_padrao' => isset($_POST['usar_layout_padrao']) ? 1 : 0,
            ];

            $codigoNovo = $this->service->normalizarCodigo((string) $data['codigo']);
            $data['codigo'] = $codigoNovo;
            if (($id === null || $id <= 0) && ModeloDocumentoService::isCodigoSistema($codigoNovo)) {
                throw new \InvalidArgumentException(
                    'Este código pertence a um modelo do sistema. Edite o modelo existente em vez de criar outro com o mesmo código.'
                );
            }

            if (!empty($_POST['remover_imagem_cabecalho'])) {
                $data['imagem_cabecalho'] = '';
            } elseif (!empty($_FILES['imagem_cabecalho']['tmp_name'])) {
                $data['imagem_cabecalho'] = $this->salvarUploadImagem($_FILES['imagem_cabecalho'], 'cab');
            }
            if (!empty($_POST['remover_imagem_rodape'])) {
                $data['imagem_rodape'] = '';
            } elseif (!empty($_FILES['imagem_rodape']['tmp_name'])) {
                $data['imagem_rodape'] = $this->salvarUploadImagem($_FILES['imagem_rodape'], 'rod');
            }

            $savedId = $this->service->salvar($data, $id, $this->auth->getUser() ?: null);

            $this->setFlashMessage('Modelo salvo com sucesso.', 'success');
            $this->redirect('/admin/modelos-documentos/' . $savedId . '/edit');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($id ? '/admin/modelos-documentos/' . $id . '/edit' : '/admin/modelos-documentos/create' . $this->queryCategoria());
        }
    }

    /** @param array<string,mixed> $modelo */
    private function podeEditarModelo(array $modelo): bool
    {
        return $this->enforceAdminPermissionKey('modelos_documentos', 'alterar', false);
    }

    /**
     * Upload de PNG/JPG — S3 se disponível; senão storage local com TENANT_SLUG.
     */
    private function salvarUploadImagem(array $file, string $prefixo): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Falha no upload da imagem.');
        }
        if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
            throw new \RuntimeException('Imagem muito grande (máx. 5MB).');
        }

        $mime = 'application/octet-stream';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                if (is_string($detected) && $detected !== '') {
                    $mime = $detected;
                }
            }
        }
        $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg'];
        if (!isset($allowed[$mime])) {
            throw new \RuntimeException('Use imagem PNG ou JPG (melhor compatibilidade com PDF).');
        }
        $ext = $allowed[$mime];
        $slug = defined('TENANT_SLUG') ? preg_replace('/[^a-z0-9_-]/i', '', (string) TENANT_SLUG) : 'tenant';
        if ($slug === '') {
            $slug = 'tenant';
        }
        $nome = $prefixo . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $key = $slug . '/modelos_documentos/' . $nome;

        $media = new \App\Services\MediaStorageService($this->config);
        if ($media->isS3() && $media->put('arquivos', $key, $file['tmp_name'], $mime)) {
            return $key;
        }

        $base = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4);
        $dir = $base . '/storage/modelos_documentos/' . $slug;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Não foi possível criar pasta de imagens.');
        }
        $dest = $dir . '/' . $nome;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            if (!copy($file['tmp_name'], $dest)) {
                throw new \RuntimeException('Falha ao gravar imagem localmente.');
            }
        }
        return 'storage/modelos_documentos/' . $slug . '/' . $nome;
    }

    private function persistirEstrutura(int $id): void
    {
        $perm = $id > 0 ? 'alterar' : 'cadastrar';
        if (!$this->enforceAdminPermissionKey('modelos_documentos', $perm, true)) {
            return;
        }
        $body = $this->lerJson();
        $token = (string) ($body['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!$this->validateCsrf($token)) {
            $this->json(['ok' => false, 'error' => 'Sessão expirada.'], 403);
            return;
        }
        if ($id > 0) {
            $modelo = $this->service->findById($id);
            if (!$modelo) {
                $this->json(['ok' => false, 'error' => 'Modelo não encontrado.'], 404);
                return;
            }
        }
        $estrutura = $body['estrutura'] ?? null;
        if (!is_array($estrutura)) {
            $this->json(['ok' => false, 'error' => 'Estrutura inválida.'], 400);
            return;
        }
        try {
            $saved = $this->service->salvarEstrutura($id, $estrutura, $body, $this->auth->getUser() ?: null);
            // Ajuste 6.3: variável com nome errado sairia vazia no documento; o editor avisa.
            $this->json(['ok' => true, 'id' => $saved, 'variaveis_desconhecidas' => ModeloDocumentoService::variaveisDesconhecidas($estrutura)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            error_log('ModeloDocumento salvarEstrutura: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Não foi possível salvar o modelo.'], 400);
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function lerJson(): array
    {
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return $_POST;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function renderEditor(?array $modelo, bool $duplicar = false): void
    {
        $categoria = $modelo
            ? ModeloDocumentoService::categoriaDoCodigo((string) ($modelo['codigo'] ?? ''))
            : $this->categoriaDaRequest();
        $estrutura = $modelo
            ? $this->service->estruturaDoModelo($modelo)
            : ModeloDocumentoService::estruturaVazia();
        if (!$modelo) {
            $layoutChave = strtolower(trim((string) ($_GET['layout'] ?? '')));
            $layoutPronto = $layoutChave !== '' ? LayoutsHistoricoEscolar::paraChave($layoutChave) : null;
            if ($layoutPronto) {
                $estrutura = $layoutPronto['estrutura'];
                $modelo = [
                    'nome' => $layoutPronto['nome'],
                    'codigo' => $layoutPronto['codigo'],
                    'descricao' => $layoutPronto['descricao'],
                    'usar_layout_padrao' => 0,
                ];
                $categoria = 'oficial';
            }
        }
        if ($duplicar) {
            // A cópia não pode assumir o vínculo de emissão do original.
            unset($estrutura['emissao']);
            $modelo = [
                'nome' => 'Cópia de ' . $modelo['nome'],
                'descricao' => $modelo['descricao'] ?? '',
                'usar_layout_padrao' => $modelo['usar_layout_padrao'] ?? 1,
                'ativo' => 0,
            ];
        }
        $layoutSugerido = ModeloDocumentoService::estruturaSugeridaParaCodigo(
            (string) ($modelo['codigo'] ?? '')
        );
        $logoHtml = '';
        $logoPreview = '';
        try {
            $logoHtml = $this->service->logoHtmlInstitucional(null, $this->config);
            if (preg_match('/src="([^"]+)"/', $logoHtml, $m)) {
                $logoPreview = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
            }
        } catch (\Throwable $e) {
            $logoHtml = '';
            $logoPreview = '';
        }
        $varsPreview = ModeloDocumentoService::varsExemplo();
        if ($logoHtml !== '') {
            $varsPreview['logo_html'] = $logoHtml;
        }
        $padrao = $this->service->getLayoutPadrao();
        $identidade = [];
        foreach (['header' => 'cabecalho', 'footer' => 'rodape'] as $area => $chave) {
            $src = $this->service->resolverImagemSrc((string) ($padrao['imagem_' . $chave] ?? ''), $this->config);
            $faixa = $src === '' ? '' : '<img style="display:block;width:100%;height:auto" alt="" src="'
                . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '">';
            $texto = trim((string) ($padrao[$chave . '_html'] ?? ''));
            $identidade[$area] = $area === 'header' ? $faixa . $texto : $texto . $faixa;
        }
        $this->view('admin/modelos-documentos/editor', [
            'identidade' => $identidade,
            'title' => ($modelo ? 'Editar' : 'Novo') . ' modelo — EducaTudo',
            'modelo' => $modelo ?: [],
            'estrutura' => $estrutura,
            'catalogo' => ModeloDocumentoService::catalogoElementosEditor(),
            'placeholders' => ModeloDocumentoService::PLACEHOLDERS,
            'grupos_placeholders' => ModeloDocumentoService::gruposPlaceholders(),
            'categoria' => $categoria,
            'csrf_token' => $this->generateCsrfToken(),
            'codigo_sistema' => $modelo ? ModeloDocumentoService::isCodigoSistema((string) ($modelo['codigo'] ?? '')) : false,
            'vars_preview' => $varsPreview,
            'logo_preview' => $logoPreview,
            'layout_sugerido' => $layoutSugerido,
            'ia_disponivel' => ReprodutorLayoutDocumentoService::iaDisponivel(),
            'assistente_disponivel' => AssistenteDocumentoService::podeUsar($this->db, $this->auth->getUser() ?: []),
            'assistente_ia_disponivel' => AssistenteDocumentoService::iaDisponivel(),
            'cursos_emissao' => $this->service->listarCursosParaEmissao(),
            'series_emissao' => $this->service->listarSeriesParaEmissao(),
            'mascaras_campo' => ModeloDocumentoService::MASCARAS_CAMPO,
        ]);
    }

    public function emitirLote(): void
    {
        if (!$this->podeEmitirCampos()) {
            $_SESSION['error_message'] = 'Sem permissão para esta ação.';
            $this->redirect('/admin/modelos-documentos');
            return;
        }
        $emissao = new EmissaoCampoVariavelService($this->db);
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/modelos-documentos/emitir-lote', [
            'title' => 'Emitir documento em lote — EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'modelos_documentos',
            'flash_message' => $flash['message'],
            'flash_type' => $flash['type'],
            'modelos' => $this->service->listarModelosComCampos(),
            'turmas' => $emissao->listarTurmas(),
            'mascaras' => ModeloDocumentoService::MASCARAS_CAMPO,
        ]);
    }

    public function emitirLotePdf(): void
    {
        if (!$this->podeEmitirCampos()) {
            $_SESSION['error_message'] = 'Sem permissão para esta ação.';
            $this->redirect('/admin/modelos-documentos');
            return;
        }
        $valores = $_GET['c'] ?? [];
        if (!is_array($valores)) {
            $valores = [];
        }
        try {
            (new EmissaoCampoVariavelService($this->db))->enviarLote(
                (int) ($_GET['modelo_id'] ?? 0),
                (int) ($_GET['turma_id'] ?? 0),
                $valores,
                $this->config,
                $this->auth->getUser() ?: null
            );
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/modelos-documentos/emitir-lote');
        } catch (\Throwable $e) {
            error_log('ModeloDocumento emitirLotePdf: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível gerar o PDF.', 'error');
            $this->redirect('/admin/modelos-documentos/emitir-lote');
        }
    }

    private function podeEmitirCampos(): bool
    {
        $user = $this->auth->getUser();
        if (!class_exists('AdminPermissionMatrix')) {
        }
        $permissions = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user ?? []);
        return \App\Core\AdminPermissionMatrix::can($permissions, 'modelos_documentos', 'visualizar')
            || \App\Core\AdminPermissionMatrix::can($permissions, 'declaracoes_aluno', 'visualizar');
    }

    private function renderForm(?array $modelo): void
    {
        $flash = $this->getFlashMessage();
        $previewCab = '';
        $previewRod = '';
        if ($modelo) {
            $previewCab = $this->service->resolverImagemSrc((string) ($modelo['imagem_cabecalho'] ?? ''), $this->config);
            $previewRod = $this->service->resolverImagemSrc((string) ($modelo['imagem_rodape'] ?? ''), $this->config);
        }
        $categoria = $modelo
            ? ModeloDocumentoService::categoriaDoCodigo((string) ($modelo['codigo'] ?? ''))
            : $this->categoriaDaRequest();
        $this->viewWithLayout('admin', 'admin/modelos-documentos/form', [
            'title' => ($modelo ? 'Editar' : 'Novo') . ' modelo de documento — EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'modelos_documentos',
            'flash_message' => $flash['message'],
            'flash_type' => $flash['type'],
            'modelo' => $modelo,
            'placeholders' => ModeloDocumentoService::PLACEHOLDERS,
            'grupos_placeholders' => ModeloDocumentoService::gruposPlaceholders(),
            'blocos' => ModeloDocumentoService::blocosEditor(),
            'estruturas' => ModeloDocumentoService::estruturasEditor(),
            'categoria' => $categoria,
            'categorias' => ModeloDocumentoService::CATEGORIAS,
            'csrf_token' => $this->generateCsrfToken(),
            'schema_pronto' => $this->service->schemaReady(),
            'layout_pronto' => $this->service->layoutPadraoReady(),
            'preview_cabecalho' => $previewCab,
            'preview_rodape' => $previewRod,
        ]);
    }

    private function categoriaDaRequest(): string
    {
        $raw = strtolower(trim((string) ($_GET['categoria'] ?? $_POST['categoria'] ?? 'todos')));
        if ($raw === '' || $raw === 'todos') {
            return 'todos';
        }
        return isset(ModeloDocumentoService::CATEGORIAS[$raw]) ? $raw : 'declaracao';
    }

    private function queryCategoria(): string
    {
        $cat = $this->categoriaDaRequest();
        return $cat !== '' ? ('?categoria=' . rawurlencode($cat)) : '';
    }

    private function urlLista(): string
    {
        return '/admin/modelos-documentos' . $this->queryCategoria();
    }

    public function importar(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'cadastrar', false)) {
            return;
        }
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/modelos-documentos/importar', [
            'title' => 'Importar modelo — EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'modelos_documentos',
            'flash_message' => $flash['message'],
            'flash_type' => $flash['type'],
            'csrf_token' => $this->generateCsrfToken(),
            'catalogo' => ImportadorModeloPlanilhaService::catalogo(),
        ]);
    }

    public function aplicarCatalogo(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'cadastrar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? $_POST['_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada.', 'error');
            $this->redirect('/admin/modelos-documentos/importar');
            return;
        }
        $chave = trim((string) ($_POST['chave'] ?? ''));
        $meta = ImportadorModeloPlanilhaService::catalogo()[$chave] ?? null;
        if (!is_array($meta)) {
            $this->setFlashMessage('Modelo oficial desconhecido.', 'error');
            $this->redirect('/admin/modelos-documentos/importar');
            return;
        }
        try {
            $importador = new ImportadorModeloPlanilhaService();
            $estrutura = $importador->estruturaDoCatalogo($chave);
            $meta['chave'] = $chave;
            $aplicarEmissao = !empty($_POST['aplicar_emissao']);
            $user = $this->auth->getUser() ?: null;
            $gravado = $this->gravarModeloImportado($meta, $estrutura, $aplicarEmissao, $user);
            $this->setFlashMessage($this->mensagemGravados([$gravado]), 'success');
            $this->redirect('/admin/modelos-documentos/' . (int) $gravado['id'] . '/editor');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/modelos-documentos/importar');
        }
    }

    public function processarImportacao(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'cadastrar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? $_POST['_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada.', 'error');
            $this->redirect('/admin/modelos-documentos/importar');
            return;
        }
        $arquivo = $_FILES['planilha'] ?? null;
        if (!is_array($arquivo)) {
            $this->setFlashMessage('Selecione a planilha do modelo.', 'error');
            $this->redirect('/admin/modelos-documentos/importar');
            return;
        }
        try {
            $caminho = $this->validarPlanilha($arquivo);
            $analise = (new ImportadorModeloPlanilhaService())->analisarArquivo($caminho);
            $aplicarEmissao = !empty($_POST['aplicar_emissao']);
            $user = $this->auth->getUser() ?: null;
            $gravados = [];
            $pendentes = [];
            $chaves = [];
            $emissoes = [];
            foreach ($analise as $folha) {
                if (!empty($folha['reconhecido'])) {
                    $chave = (string) ($folha['chave'] ?? '');
                    if ($chave === '' || isset($chaves[$chave])) {
                        continue;
                    }
                    $chaves[$chave] = true;
                    $meta = is_array($folha['meta'] ?? null) ? $folha['meta'] : [];
                    $estrutura = is_array($folha['estrutura'] ?? null) ? $folha['estrutura'] : [];
                    $codigoEmissao = (string) ($meta['codigo_emissao'] ?? '');
                    $aplicarEsta = $aplicarEmissao && $codigoEmissao !== '' && !isset($emissoes[$codigoEmissao]);
                    if ($aplicarEsta) {
                        $emissoes[$codigoEmissao] = true;
                    }
                    $gravados[] = $this->gravarModeloImportado($meta, $estrutura, $aplicarEsta, $user);
                    continue;
                }
                $pendentes[] = $folha;
            }
            if ($pendentes !== []) {
                $_SESSION['importacao_modelo_planilha'] = [
                    'pendentes' => $pendentes,
                    'aplicar_emissao' => $aplicarEmissao,
                    'gravados' => $gravados,
                ];
                $this->redirect('/admin/modelos-documentos/importar/conferir');
                return;
            }
            if ($gravados === []) {
                throw new \InvalidArgumentException('Nenhuma folha pôde ser importada.');
            }
            $this->setFlashMessage($this->mensagemGravados($gravados), 'success');
            $destino = $gravados[0];
            foreach ($gravados as $item) {
                if (!empty($item['emissao'])) {
                    $destino = $item;
                    break;
                }
            }
            $this->redirect('/admin/modelos-documentos/' . (int) $destino['id'] . '/editor');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/modelos-documentos/importar');
        }
    }

    public function conferirImportacao(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'cadastrar', false)) {
            return;
        }
        $pacote = $_SESSION['importacao_modelo_planilha'] ?? null;
        if (!is_array($pacote) || !is_array($pacote['pendentes'] ?? null) || $pacote['pendentes'] === []) {
            $this->setFlashMessage('Não há planilha pendente de conferência.', 'error');
            $this->redirect('/admin/modelos-documentos/importar');
            return;
        }
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/modelos-documentos/conferir', [
            'title' => 'Conferir importação — EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'modelos_documentos',
            'flash_message' => $flash['message'],
            'flash_type' => $flash['type'],
            'csrf_token' => $this->generateCsrfToken(),
            'pendentes' => $pacote['pendentes'],
            'gravados' => is_array($pacote['gravados'] ?? null) ? $pacote['gravados'] : [],
            'placeholders' => ModeloDocumentoService::PLACEHOLDERS,
        ]);
    }

    public function confirmarImportacao(): void
    {
        if (!$this->enforceAdminPermissionKey('modelos_documentos', 'cadastrar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? $_POST['_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada.', 'error');
            $this->redirect('/admin/modelos-documentos/importar');
            return;
        }
        $pacote = $_SESSION['importacao_modelo_planilha'] ?? null;
        if (!is_array($pacote)) {
            $this->setFlashMessage('A conferência expirou. Envie a planilha de novo.', 'error');
            $this->redirect('/admin/modelos-documentos/importar');
            return;
        }
        try {
            $rotulos = $_POST['rotulo'] ?? [];
            $placeholders = $_POST['placeholder'] ?? [];
            if (!is_array($rotulos) || !is_array($placeholders)) {
                throw new \InvalidArgumentException('Conferência inválida.');
            }
            $campos = [];
            foreach ($rotulos as $i => $rotulo) {
                $campos[] = [
                    'rotulo' => (string) $rotulo,
                    'placeholder' => (string) ($placeholders[$i] ?? ''),
                ];
            }
            $nome = trim((string) ($_POST['nome'] ?? ''));
            if ($nome === '') {
                $nome = 'Modelo importado da planilha';
            }
            $orientacao = (($_POST['orientacao'] ?? '') === 'paisagem') ? 'paisagem' : 'retrato';
            $estrutura = (new ImportadorModeloPlanilhaService())->estruturaConferida($nome, $orientacao, $campos);
            $id = $this->service->salvarEstrutura(0, $estrutura, [
                'codigo' => 'planilha_' . date('YmdHis'),
                'nome' => $nome,
                'descricao' => 'Importado de planilha com conferência de campos.',
                'orientacao' => $orientacao,
                'formato_papel' => 'a4',
                'margem_mm' => 12,
                'usar_layout_padrao' => 0,
                'ativo' => 1,
            ], $this->auth->getUser() ?: null);
            unset($_SESSION['importacao_modelo_planilha']);
            $this->setFlashMessage('Modelo gravado com os campos conferidos.', 'success');
            $this->redirect('/admin/modelos-documentos/' . $id . '/editor');
        } catch (\Throwable $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/modelos-documentos/importar/conferir');
        }
    }

    /**
     * @param array<string,mixed> $meta
     * @param array<string,mixed> $estrutura
     * @param array<string,mixed>|null $user
     * @return array{id:int,nome:string,emissao:bool}
     */
    private function gravarModeloImportado(array $meta, array $estrutura, bool $aplicarEmissao, ?array $user): array
    {
        $codigo = (string) ($meta['codigo'] ?? '');
        $nome = (string) ($meta['nome'] ?? 'Modelo importado');
        $orientacao = (($meta['orientacao'] ?? '') === 'paisagem') ? 'paisagem' : 'retrato';
        $existente = $this->service->findPorCodigo($codigo);
        $id = $this->service->salvarEstrutura((int) ($existente['id'] ?? 0), $estrutura, [
            'codigo' => $codigo,
            'nome' => $nome,
            'descricao' => 'Layout oficial importado da planilha ' . (string) ($meta['seed'] ?? '') . '.',
            'orientacao' => $orientacao,
            'formato_papel' => 'a4',
            'margem_mm' => 8,
            'usar_layout_padrao' => 0,
            'ativo' => 1,
        ], $user);

        $emissao = false;
        $codigoEmissao = (string) ($meta['codigo_emissao'] ?? '');
        if ($aplicarEmissao && $codigoEmissao !== '') {
        $oficial = $this->service->findPorCodigo($codigoEmissao);
        $idOficial = (int) ($oficial['id'] ?? 0);
        if ($idOficial <= 0) {
            $idOficial = $this->service->salvar([
                'codigo' => $codigoEmissao,
                'nome' => $nome,
                'descricao' => 'Layout aplicado pela importação ' . (string) ($meta['seed'] ?? ''),
                'cabecalho_html' => '',
                'corpo_html' => '<p>&nbsp;</p>',
                'rodape_html' => '',
                'ativo' => 1,
                'orientacao' => $orientacao,
                'formato_papel' => 'a4',
                'margem_mm' => 8,
                'usar_layout_padrao' => 0,
            ], null, $user);
        }
        $nomeOficial = is_array($oficial) ? (string) ($oficial['nome'] ?? $nome) : $nome;
        $descOficial = is_array($oficial)
            ? (string) ($oficial['descricao'] ?? ('Layout aplicado pela importação ' . ($meta['seed'] ?? '')))
            : ('Layout aplicado pela importação ' . (string) ($meta['seed'] ?? ''));
        $this->service->salvarEstrutura($idOficial, $estrutura, [
                'codigo' => $codigoEmissao,
                'nome' => $nomeOficial,
                'descricao' => $descOficial,
                'orientacao' => $orientacao,
                'formato_papel' => 'a4',
                'margem_mm' => 8,
                'usar_layout_padrao' => 0,
                'ativo' => 1,
            ], $user);
            $emissao = true;
        }

        return ['id' => $id, 'nome' => $nome, 'emissao' => $emissao];
    }

    /**
     * @param list<array{id:int,nome:string,emissao:bool}> $gravados
     */
    private function mensagemGravados(array $gravados): string
    {
        $nomes = [];
        foreach ($gravados as $item) {
            $nomes[] = (string) ($item['nome'] ?? 'modelo');
        }
        $msg = 'Modelo importado: ' . implode('; ', $nomes) . '.';
        foreach ($gravados as $item) {
            if (!empty($item['emissao'])) {
                $msg .= ' A emissão oficial passou a usar este layout.';
                break;
            }
        }
        return $msg;
    }

    /**
     * @param array<string,mixed> $arquivo
     */
    private function validarPlanilha(array $arquivo): string
    {
        if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Falha no upload da planilha.');
        }
        $tmp = (string) ($arquivo['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new \RuntimeException('Arquivo de upload inválido.');
        }
        if (($arquivo['size'] ?? 0) > 8 * 1024 * 1024) {
            throw new \RuntimeException('Planilha muito grande (máx. 8 MB).');
        }
        $nome = (string) ($arquivo['name'] ?? '');
        $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xlsm'], true)) {
            throw new \RuntimeException('Envie um arquivo .xlsx ou .xlsm.');
        }
        $mime = 'application/octet-stream';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = finfo_file($finfo, $tmp);
                finfo_close($finfo);
                if (is_string($detected) && $detected !== '') {
                    $mime = $detected;
                }
            }
        }
        $permitidos = [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-excel.sheet.macroenabled.12',
            'application/vnd.ms-excel.sheet.macroEnabled.12',
            'application/zip',
            'application/octet-stream',
        ];
        if (!in_array($mime, $permitidos, true)) {
            throw new \RuntimeException('O arquivo não parece uma planilha do Excel.');
        }
        $cabeca = (string) file_get_contents($tmp, false, null, 0, 2);
        if ($cabeca !== 'PK') {
            throw new \RuntimeException('O arquivo não é uma planilha Office Open XML.');
        }
        return $tmp;
    }
}
}

if (!class_exists('ModeloDocumentoAdminController', false) && class_exists(__NAMESPACE__ . '\\ModeloDocumentoAdminController', false)) {
    class_alias(__NAMESPACE__ . '\\ModeloDocumentoAdminController', 'ModeloDocumentoAdminController');
}
