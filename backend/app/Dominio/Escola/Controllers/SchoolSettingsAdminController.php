<?php

namespace App\Dominio\Escola\Controllers;

use App\Painel\Admin\Controllers\AdminBaseController;
/**
 * EducaTudo - Controller de Administracao (extraido de AdminController)
 */


use App\Core\LayoutHelper;
use App\Dominio\Escola\Services\MontagemDashboardService;
use App\Dominio\Escola\Services\MontagemMenuAlunoService;
use App\Dominio\Escola\Services\MontagemMenuProfessorService;
use App\Services\MediaStorageService;
use App\Core\ModuloRegistry;
use App\Core\RedisCache;

if (!class_exists(__NAMESPACE__ . '\\SchoolSettingsAdminController', false)) {
class SchoolSettingsAdminController extends AdminBaseController
{
    public function configuracoes()
    {
        if (!$this->enforceAdminPermissionKey('slider_dashboard', 'visualizar', false)) {
            return;
        }
        $turmas = $this->db->fetchAll("SELECT * FROM turmas ORDER BY nome ASC");
        $materias = $this->db->fetchAll("SELECT * FROM materias ORDER BY nome ASC");
        $usuarios_admin = $this->db->fetchAll(
            "SELECT * FROM usuarios WHERE tipo = 'admin_escola' ORDER BY nome ASC"
        );
        $sliderConfig = $this->db->fetch(
            "SELECT config_value FROM config_layout WHERE config_key = :k LIMIT 1",
            ['k' => 'dashboard_slider_items']
        );
        $sliderItems = [];
        if (!empty($sliderConfig['config_value'])) {
            $decoded = json_decode((string) $sliderConfig['config_value'], true);
            if (is_array($decoded)) {
                $sliderItems = $decoded;
            }
        }
        
        $data = [
            'title' => 'Configurações - EducaTudo',
            'classes' => $turmas,
            'subjects' => $materias,
            'admin_users' => $usuarios_admin,
            'dashboard_slider_items' => $sliderItems,
            'csrf_token' => $this->generateCsrfToken(),
            'user' => $this->auth->getUser(),
            'current_page' => 'settings'
        ];
        
        $this->viewWithLayout('admin', 'admin/settings/index', $data);
    }

    public function salvarSlidersDashboard()
    {
        if (!$this->enforceAdminPermissionKey('slider_dashboard', 'alterar', false)) {
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/admin/settings');
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            $this->redirect('/admin/settings');
            return;
        }

        $raw = trim((string) ($_POST['dashboard_slider_items'] ?? '[]'));
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $this->setFlashMessage('JSON de slides inválido.', 'error');
            $this->redirect('/admin/settings');
            return;
        }

        $sanitized = [];
        $files = $_FILES['slider_images'] ?? null;
        foreach ($decoded as $rowIndex => $item) {
            if (!is_array($item)) {
                continue;
            }
            $img = trim((string) ($item['image_url'] ?? ''));
            $link = trim((string) ($item['link_url'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            $actionType = trim((string) ($item['action_type'] ?? 'external'));
            $moduleKey = trim((string) ($item['module_key'] ?? ''));
            $active = !empty($item['active']) ? 1 : 0;
            if (!in_array($actionType, ['external', 'module'], true)) {
                $actionType = 'external';
            }
            $idx = (int) $rowIndex;
            if ($files && isset($files['error'][$idx]) && (int)$files['error'][$idx] === UPLOAD_ERR_OK) {
                $uploaded = $this->uploadSliderImageFromFile([
                    'name' => $files['name'][$idx] ?? '',
                    'type' => $files['type'][$idx] ?? '',
                    'tmp_name' => $files['tmp_name'][$idx] ?? '',
                    'error' => $files['error'][$idx] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $files['size'][$idx] ?? 0,
                ]);
                if ($uploaded !== '') {
                    $img = $uploaded;
                }
            }
            if ($img === '') {
                continue;
            }
            $sanitized[] = [
                'image_url' => $img,
                'link_url' => $link,
                'title' => $title,
                'action_type' => $actionType,
                'module_key' => $moduleKey,
                'active' => $active,
            ];
        }

        $payload = json_encode($sanitized, JSON_UNESCAPED_UNICODE);
        $this->db->query(
            "INSERT INTO config_layout (config_key, config_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = CURRENT_TIMESTAMP",
            ['dashboard_slider_items', (string) $payload]
        );

        RedisCache::delete('config_layout');
        RedisCache::delete('config_layout_' . ((int) ($_SESSION['tenant_id'] ?? 0)));

        $this->setFlashMessage('Slides do dashboard salvos com sucesso.', 'success');
        $this->redirect('/admin/settings');
    }

    private function uploadSliderImageFromFile(array $file): string
    {
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExtensions, true)) {
            return '';
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return '';
        }
        if ((int)($file['size'] ?? 0) > 10 * 1024 * 1024) {
            return '';
        }
        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeReal = $finfo ? finfo_file($finfo, (string)($file['tmp_name'] ?? '')) : false;
        if ($finfo) {
            finfo_close($finfo);
        }
        if (!$mimeReal || !in_array($mimeReal, $allowedMimes, true)) {
            return '';
        }

        $media = new MediaStorageService($this->config);
        $fileName = 'dashboard_slider_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $ok = $media->put('layout', $fileName, (string)($file['tmp_name'] ?? ''), (string)($file['type'] ?? 'application/octet-stream'));
        if (!$ok) {
            return '';
        }
        return $media->isS3()
            ? rtrim((string)(defined('URL') ? URL : ''), '/') . '/media/serve?type=layout&key=' . rawurlencode($fileName)
            : $media->getDisplayUrl('layout', $fileName);
    }

    public function salvarModulos()
    {
        $user = $this->auth->getUser();
        if (!$user || $user['perfil_admin'] !== 'dev') {
            $this->json(['error' => 'Acesso negado'], 403);
        }
        
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido'], 400);
        }
        
        try {
            $modules = $_POST['modules'] ?? [];
            $validValues = ['1', '0', '2'];

            // Geral: uma chave do form grava em várias config_keys (aluno + professor + admin)
            if (!class_exists('ModuloRegistry', false)) {
            }
            $geralToBackend = array_merge([
                'geral_planos_aula'    => ['aluno_planos_aula', 'professor_planos_aula'],
                'geral_jornada'        => ['jornadas', 'professor_jornadas'],
                'geral_provas'         => ['aluno_provas', 'professor_provas'],
                'geral_chat_professor' => ['chat_professor'],
                'geral_redacao_orientada' => ['redacao_configuravel', 'aluno_redacao_configuravel', 'professor_redacao_configuravel'],
                'geral_minicursos'     => ['aluno_minicursos'],
                'geral_aulas_online'   => ['aulas_online'],
            ], ModuloRegistry::masterGeralMap());

            // Chaves diretas (Professor + Aluno) + extras do ModuloRegistry (ex.: aluno_recuperacao)
            $directKeys = array_values(array_unique(array_merge([
                'professor_ai_agents', 'professor_gerar_slides',
                'educa_livros', 'educalabs', 'aluno_flashcards', 'exercicios', 'exercicios_ia',
                'ingles', 'redacoes', 'simulados', 'chat', 'aluno_caderno_novo', 'forum', 'drive', 'jogos',
                'educa_hits',
            ], array_keys(ModuloRegistry::masterAlunoExtras()))));

            $save = function ($configKey, $value) {
                $fallback = ModuloRegistry::featureDefault((string) $configKey);
                $value = in_array((string) $value, ['1', '0', '2'], true) ? (string) $value : $fallback;
                $this->db->query(
                    "INSERT INTO config_layout (config_key, config_value) VALUES (?, ?) 
                     ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = CURRENT_TIMESTAMP",
                    ['module_' . $configKey, $value]
                );
            };

            foreach ($geralToBackend as $formKey => $backendKeys) {
                $raw = isset($modules[$formKey]) ? (string) $modules[$formKey] : '1';
                $value = in_array($raw, $validValues, true) ? $raw : '1';
                foreach ($backendKeys as $bk) {
                    $save($bk, $value);
                }
            }

            foreach ($directKeys as $m) {
                $fallback = ModuloRegistry::featureDefault((string) $m);
                $raw = isset($modules[$m]) ? (string) $modules[$m] : $fallback;
                $save($m, $raw);
            }

            $this->json(['success' => true, 'message' => 'Módulos atualizados com sucesso']);
        } catch (\Exception $e) {
            $this->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Salva ordem (drag-and-drop) e nomes customizados de itens do menu do aluno.
     * Grava em config_layout: menu_order_<grupo> (array JSON de chaves, na ordem
     * escolhida) e menu_labels (mapa JSON chave -> nome customizado, compartilhado
     * entre todos os grupos). Lido por src/app/Views/layouts/student.php.
     */
    public function salvarMenuOrder()
    {
        $user = $this->auth->getUser();
        if (!$user || $user['perfil_admin'] !== 'dev') {
            $this->json(['error' => 'Acesso negado'], 403);
            return;
        }

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido'], 400);
            return;
        }

        try {
            $allowedGroups = ['estudo', 'colag', 'entretenimento', 'sistema'];
            $order = $_POST['order'] ?? [];
            $labels = $_POST['labels'] ?? [];

            $save = function (string $configKey, string $value) {
                $this->db->query(
                    "INSERT INTO config_layout (config_key, config_value) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = CURRENT_TIMESTAMP",
                    [$configKey, $value]
                );
            };

            foreach ($allowedGroups as $grupo) {
                $itens = $order[$grupo] ?? null;
                if (!is_array($itens)) {
                    continue;
                }
                $itens = array_values(array_filter(array_map(
                    static fn($v) => preg_replace('/[^a-z0-9_]/', '', strtolower((string) $v)),
                    $itens
                ), static fn($v) => $v !== ''));
                $save('menu_order_' . $grupo, json_encode($itens, JSON_UNESCAPED_UNICODE));
            }

            if (is_array($labels)) {
                $labelsLimpos = [];
                foreach ($labels as $chave => $valor) {
                    $chaveLimpa = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $chave));
                    $valorLimpo = trim((string) $valor);
                    if ($chaveLimpa !== '' && $valorLimpo !== '') {
                        $labelsLimpos[$chaveLimpa] = $valorLimpo;
                    }
                }
                $save('menu_labels', json_encode($labelsLimpos, JSON_UNESCAPED_UNICODE));
            }

            $this->json(['success' => true, 'message' => 'Menu atualizado com sucesso']);
        } catch (\Exception $e) {
            $this->json(['error' => $e->getMessage()], 500);
        }
    }

    public function layout()
    {
        $this->exigirDevAparencia();
        $this->redirect('/admin/dev/aparencia/logos');
    }

    public function aparenciaNavbarProfessor()
    {
        if (!$this->enforceAdminPermissionKey('montagem_menu_professor', 'visualizar', false)) {
            return;
        }
        $user = $this->auth->getUser();
        $ehDev = ($user['perfil_admin'] ?? '') === 'dev';
        $flash = $this->getFlashMessage();
        $coresSidebar = LayoutHelper::getSidebarColors();
        $logoNavbar = '';
        if (method_exists(LayoutHelper::class, 'getNavbarLogoUrl')) {
            $logoNavbar = (string) LayoutHelper::getNavbarLogoUrl();
        }
        if ($logoNavbar === '' && method_exists(LayoutHelper::class, 'getLogoWhiteUrl')) {
            $logoNavbar = (string) LayoutHelper::getLogoWhiteUrl();
        }
        if ($logoNavbar === '') {
            $logoNavbar = (string) LayoutHelper::getLogoUrl();
        }
        $nomeEscola = trim((string) LayoutHelper::get('school_name', LayoutHelper::get('nome_escola', 'Escola')));
        if ($nomeEscola === '') {
            $nomeEscola = 'Escola';
        }
        $data = [
            'title' => 'Montagem Menu (professor) - EducaTudo',
            'user' => $user,
            'current_page' => $ehDev ? 'layout_sistema' : 'z_configuracao',
            'config_layout' => $this->carregarConfigLayout(),
            'csrf_token' => $this->generateCsrfToken(),
            'flash_message' => $flash['message'] ?? '',
            'flash_type' => $flash['type'] ?? 'info',
            'aba_aparencia' => 'professor',
            'subaba_perfil' => 'navbar',
            'somente_montagem_menu' => !$ehDev,
            'menu_montagem' => MontagemMenuProfessorService::lerMontagemParaAdmin(),
            'menu_catalogo' => MontagemMenuProfessorService::catalogoParaAdmin(),
            'sidebar_preview_bg' => (string) ($coresSidebar['bg'] ?? '#4c1d95'),
            'sidebar_preview_text' => (string) ($coresSidebar['text'] ?? '#ffffff'),
            'sidebar_preview_logo' => $logoNavbar,
            'sidebar_preview_escola' => $nomeEscola,
        ];
        $this->viewWithLayout('admin', 'admin/dev/aparencia-navbar-professor', $data);
    }

    public function salvarMontagemMenuProfessor()
    {
        if (!$this->enforceAdminPermissionKey('montagem_menu_professor', 'cadastrar', false)) {
            return;
        }
        $destino = '/admin/dev/aparencia/professor/navbar';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            $this->redirect($destino);
        }

        $chave = MontagemMenuProfessorService::CHAVE_CONFIG;
        if ((string) ($_POST['restaurar'] ?? '') === '1') {
            $this->db->query(
                'DELETE FROM config_layout WHERE config_key = :config_key',
                ['config_key' => $chave]
            );
            LayoutHelper::invalidateCache();
            MontagemMenuProfessorService::limparMemo();
            $this->setFlashMessage('Menu restaurado para o padrão.', 'success');
            $this->redirect($destino);
        }

        $bruto = (string) ($_POST['menu_json'] ?? '');
        if (strlen($bruto) > 200000) {
            $this->setFlashMessage('Menu grande demais para salvar.', 'error');
            $this->redirect($destino);
        }
        $decoded = json_decode($bruto, true);
        if (!is_array($decoded)) {
            $this->setFlashMessage('Menu inválido.', 'error');
            $this->redirect($destino);
        }
        $layout = MontagemMenuProfessorService::normalizarOuNulo($decoded);
        if ($layout === null) {
            $this->setFlashMessage('Coloque ao menos um link no menu (raiz ou dentro de um dropdown) antes de salvar.', 'error');
            $this->redirect($destino);
        }
        $layout = MontagemMenuProfessorService::filtrarMontagemPorModulos($layout);
        if ($layout === null) {
            $this->setFlashMessage('Nenhum item com módulo habilitado ficou no menu. Liberte o módulo ou adicione outro item.', 'error');
            $this->redirect($destino);
        }
        $json = json_encode($layout, JSON_UNESCAPED_UNICODE);
        $this->db->query(
            'INSERT INTO config_layout (config_key, config_value) VALUES (:config_key, :config_value)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = CURRENT_TIMESTAMP',
            ['config_key' => $chave, 'config_value' => $json]
        );
        LayoutHelper::invalidateCache();
        MontagemMenuProfessorService::limparMemo();
        $this->setFlashMessage('Montagem do menu salva.', 'success');
        $this->redirect($destino);
    }

    public function aparenciaMenuAluno()
    {
        if (!$this->enforceAdminPermissionKey('montagem_menu_aluno', 'visualizar', false)) {
            return;
        }
        $user = $this->auth->getUser();
        $ehDev = ($user['perfil_admin'] ?? '') === 'dev';
        $flash = $this->getFlashMessage();
        $coresSidebar = LayoutHelper::getSidebarColors();
        $logoNavbar = '';
        if (method_exists(LayoutHelper::class, 'getNavbarLogoUrl')) {
            $logoNavbar = (string) LayoutHelper::getNavbarLogoUrl();
        }
        if ($logoNavbar === '' && method_exists(LayoutHelper::class, 'getLogoWhiteUrl')) {
            $logoNavbar = (string) LayoutHelper::getLogoWhiteUrl();
        }
        if ($logoNavbar === '') {
            $logoNavbar = (string) LayoutHelper::getLogoUrl();
        }
        $nomeEscola = trim((string) LayoutHelper::get('school_name', LayoutHelper::get('nome_escola', 'Escola')));
        if ($nomeEscola === '') {
            $nomeEscola = 'Escola';
        }
        $data = [
            'title' => 'Montagem Menu (aluno) - EducaTudo',
            'user' => $user,
            'current_page' => $ehDev ? 'layout_sistema' : 'z_configuracao',
            'config_layout' => $this->carregarConfigLayout(),
            'csrf_token' => $this->generateCsrfToken(),
            'flash_message' => $flash['message'] ?? '',
            'flash_type' => $flash['type'] ?? 'info',
            'aba_aparencia' => 'menu',
            'somente_montagem_menu' => !$ehDev,
            'menu_montagem' => MontagemMenuAlunoService::lerMontagemParaAdmin(),
            'menu_catalogo' => MontagemMenuAlunoService::catalogoParaAdmin(),
            'sidebar_preview_bg' => (string) ($coresSidebar['bg'] ?? '#4c1d95'),
            'sidebar_preview_text' => (string) ($coresSidebar['text'] ?? '#ffffff'),
            'sidebar_preview_logo' => $logoNavbar,
            'sidebar_preview_escola' => $nomeEscola,
        ];
        $this->viewWithLayout('admin', 'admin/dev/aparencia-menu-aluno', $data);
    }

    public function salvarMontagemMenuAluno()
    {
        if (!$this->enforceAdminPermissionKey('montagem_menu_aluno', 'cadastrar', false)) {
            return;
        }
        $destino = '/admin/dev/aparencia/menu';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            $this->redirect($destino);
        }

        $chave = MontagemMenuAlunoService::CHAVE_CONFIG;
        if ((string) ($_POST['restaurar'] ?? '') === '1') {
            $this->db->query(
                'DELETE FROM config_layout WHERE config_key = :config_key',
                ['config_key' => $chave]
            );
            LayoutHelper::invalidateCache();
            MontagemMenuAlunoService::limparMemo();
            $this->setFlashMessage('Menu restaurado para o padrão.', 'success');
            $this->redirect($destino);
        }

        $bruto = (string) ($_POST['menu_json'] ?? '');
        if (strlen($bruto) > 200000) {
            $this->setFlashMessage('Menu grande demais para salvar.', 'error');
            $this->redirect($destino);
        }
        $decoded = json_decode($bruto, true);
        if (!is_array($decoded)) {
            $this->setFlashMessage('Menu inválido.', 'error');
            $this->redirect($destino);
        }
        $layout = MontagemMenuAlunoService::normalizarOuNulo($decoded);
        if ($layout === null) {
            $this->setFlashMessage('Coloque ao menos um link no menu (raiz ou dentro de um dropdown) antes de salvar.', 'error');
            $this->redirect($destino);
        }
        $layout = MontagemMenuAlunoService::filtrarMontagemPorModulos($layout);
        if ($layout === null) {
            $this->setFlashMessage('Nenhum item com módulo habilitado ficou no menu. Liberte o módulo ou adicione outro item.', 'error');
            $this->redirect($destino);
        }
        $json = json_encode($layout, JSON_UNESCAPED_UNICODE);
        $this->db->query(
            'INSERT INTO config_layout (config_key, config_value) VALUES (:config_key, :config_value)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = CURRENT_TIMESTAMP',
            ['config_key' => $chave, 'config_value' => $json]
        );
        LayoutHelper::invalidateCache();
        MontagemMenuAlunoService::limparMemo();
        $this->setFlashMessage('Montagem do menu salva.', 'success');
        $this->redirect($destino);
    }

    public function aparenciaLogos()
    {
        $this->viewWithLayout('admin', 'admin/dev/aparencia-logos', $this->dadosPaginaAparencia('Logos'));
    }

    public function aparenciaCores()
    {
        $this->viewWithLayout('admin', 'admin/dev/aparencia-cores', $this->dadosPaginaAparencia('Cores'));
    }

    public function aparenciaTitulo()
    {
        $this->viewWithLayout('admin', 'admin/dev/aparencia-titulo', $this->dadosPaginaAparencia('Título e subtítulo'));
    }

    public function aparenciaDashboard($perfil = '')
    {
        $perfil = (string) $perfil;
        if (!in_array($perfil, MontagemDashboardService::PERFIS, true)) {
            $this->redirect('/admin/dev/aparencia');
        }

        if ($perfil === 'aluno') {
            if (!$this->enforceAdminPermissionKey('montagem_dashboard_aluno', 'visualizar', false)) {
                return;
            }
            $user = $this->auth->getUser();
            $ehDev = ($user['perfil_admin'] ?? '') === 'dev';
            $flash = $this->getFlashMessage();
            $data = [
                'title' => 'Montagem Inicial (aluno) - EducaTudo',
                'user' => $user,
                'current_page' => $ehDev ? 'layout_sistema' : 'z_configuracao',
                'config_layout' => $this->carregarConfigLayout(),
                'csrf_token' => $this->generateCsrfToken(),
                'flash_message' => $flash['message'] ?? '',
                'flash_type' => $flash['type'] ?? 'info',
                'perfil_dashboard' => 'aluno',
                'blocos' => MontagemDashboardService::lerAluno(),
                'layout_aluno' => MontagemDashboardService::lerLayoutAluno(),
                'presets_colunas' => MontagemDashboardService::presetsColunas(),
                'ordem_personalizada' => MontagemDashboardService::ordemPersonalizada('aluno'),
                'somente_montagem_aluno' => !$ehDev,
                'primary_color' => LayoutHelper::get('primary_color', '#3b82f6'),
            ];
            $this->viewWithLayout('admin', 'admin/dev/aparencia-dashboard', $data);
            return;
        }

        if ($perfil === 'professor') {
            $user = $this->exigirDevAparencia();
            $flash = $this->getFlashMessage();
            $data = [
                'title' => 'Montagem Inicial (professor) - EducaTudo',
                'user' => $user,
                'current_page' => 'layout_sistema',
                'config_layout' => $this->carregarConfigLayout(),
                'csrf_token' => $this->generateCsrfToken(),
                'flash_message' => $flash['message'] ?? '',
                'flash_type' => $flash['type'] ?? 'info',
                'perfil_dashboard' => 'professor',
                'blocos' => MontagemDashboardService::lerProfessor(),
                'layout_professor' => MontagemDashboardService::lerLayoutProfessor(),
                'presets_colunas' => MontagemDashboardService::presetsColunas(),
                'ordem_personalizada' => MontagemDashboardService::ordemPersonalizada('professor'),
                'somente_montagem_professor' => false,
                'primary_color' => LayoutHelper::get('primary_color', '#3b82f6'),
            ];
            $this->viewWithLayout('admin', 'admin/dev/aparencia-dashboard', $data);
            return;
        }

        if ($perfil === 'admin') {
            $user = $this->exigirDevAparencia();
            $flash = $this->getFlashMessage();
            $data = [
                'title' => 'Montagem Inicial (admin) - EducaTudo',
                'user' => $user,
                'current_page' => 'layout_sistema',
                'config_layout' => $this->carregarConfigLayout(),
                'csrf_token' => $this->generateCsrfToken(),
                'flash_message' => $flash['message'] ?? '',
                'flash_type' => $flash['type'] ?? 'info',
                'perfil_dashboard' => 'admin',
                'blocos' => MontagemDashboardService::lerAdmin(),
                'layout_admin' => MontagemDashboardService::lerLayoutAdmin(),
                'presets_colunas' => MontagemDashboardService::presetsColunas(),
                'ordem_personalizada' => MontagemDashboardService::ordemPersonalizada('admin'),
                'primary_color' => LayoutHelper::get('primary_color', '#3b82f6'),
            ];
            $this->viewWithLayout('admin', 'admin/dev/aparencia-dashboard', $data);
            return;
        }

        $this->redirect('/admin/dev/aparencia');
    }

    public function salvarMontagemDashboard()
    {
        $perfil = (string) ($_POST['perfil'] ?? '');
        if ($perfil === 'aluno') {
            // AuthMiddleware resolve "salvar" no path como ação cadastrar.
            if (!$this->enforceAdminPermissionKey('montagem_dashboard_aluno', 'cadastrar', false)) {
                return;
            }
        } else {
            $this->exigirDevAparencia();
        }

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            $this->redirect(in_array($perfil, MontagemDashboardService::PERFIS, true)
                ? '/admin/dev/aparencia/dashboard/' . $perfil
                : '/admin/dev/aparencia');
        }

        if (!in_array($perfil, MontagemDashboardService::PERFIS, true)) {
            $this->setFlashMessage('Painel inválido.', 'error');
            $this->redirect('/admin/dev/aparencia');
        }

        $destino = '/admin/dev/aparencia/dashboard/' . $perfil;
        $chave = MontagemDashboardService::chaveConfig($perfil);

        if ((string) ($_POST['restaurar'] ?? '') === '1') {
            $this->db->query(
                'DELETE FROM config_layout WHERE config_key = :config_key',
                ['config_key' => $chave]
            );
            LayoutHelper::invalidateCache();
            MontagemDashboardService::limparMemo();
            $this->setFlashMessage('Dashboard restaurado para o padrão atual.', 'success');
            $this->redirect($destino);
        }

        if (in_array($perfil, ['aluno', 'professor', 'admin'], true) && isset($_POST['layout_json'])) {
            $brutoLayout = (string) $_POST['layout_json'];
            if (strlen($brutoLayout) > 200000) {
                $this->setFlashMessage('Layout grande demais para salvar.', 'error');
                $this->redirect($destino);
            }
            $decodedLayout = json_decode($brutoLayout, true);
            if (!is_array($decodedLayout)) {
                $this->setFlashMessage('Layout inválido.', 'error');
                $this->redirect($destino);
            }
            if ($perfil === 'aluno') {
                $layout = MontagemDashboardService::normalizarLayoutAlunoOuNulo($decodedLayout);
            } elseif ($perfil === 'professor') {
                $layout = MontagemDashboardService::normalizarLayoutProfessorOuNulo($decodedLayout);
            } else {
                $layout = MontagemDashboardService::normalizarLayoutAdminOuNulo($decodedLayout);
            }
            if ($layout === null) {
                $this->setFlashMessage('Adicione ao menos uma linha com colunas antes de salvar.', 'error');
                $this->redirect($destino);
            }
            $widgetsNoLayout = MontagemDashboardService::widgetsNoLayout($layout);
            if ($widgetsNoLayout === []) {
                $this->setFlashMessage('Coloque ao menos um widget em alguma coluna antes de salvar.', 'error');
                $this->redirect($destino);
            }
            $json = json_encode($layout, JSON_UNESCAPED_UNICODE);
        } else {
            $ordem = $_POST['ordem'] ?? [];
            $visiveis = $_POST['visivel'] ?? [];
            if (!is_array($ordem)) {
                $ordem = [];
            }
            if (!is_array($visiveis)) {
                $visiveis = [];
            }

            $permitidas = array_fill_keys(MontagemDashboardService::padrao($perfil), true);
            $itens = [];
            foreach ($ordem as $chaveBloco) {
                $chaveBloco = (string) $chaveBloco;
                if (!isset($permitidas[$chaveBloco]) || isset($itens[$chaveBloco])) {
                    continue;
                }
                $itens[$chaveBloco] = [
                    'chave' => $chaveBloco,
                    'visivel' => !empty($visiveis[$chaveBloco]),
                ];
            }
            foreach (MontagemDashboardService::padrao($perfil) as $chaveBloco) {
                if (!isset($itens[$chaveBloco])) {
                    $itens[$chaveBloco] = [
                        'chave' => $chaveBloco,
                        'visivel' => $perfil !== 'aluno',
                    ];
                }
            }

            if ($perfil === 'aluno') {
                $algumVisivel = false;
                foreach ($itens as $itemSalvar) {
                    if (!empty($itemSalvar['visivel'])) {
                        $algumVisivel = true;
                        break;
                    }
                }
                if (!$algumVisivel) {
                    $this->setFlashMessage('Deixe ao menos um widget na prévia antes de salvar.', 'error');
                    $this->redirect($destino);
                }
            }

            $json = json_encode(array_values($itens), JSON_UNESCAPED_UNICODE);
        }
        $this->db->query(
            'INSERT INTO config_layout (config_key, config_value) VALUES (:config_key, :config_value)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = CURRENT_TIMESTAMP',
            ['config_key' => $chave, 'config_value' => $json]
        );
        LayoutHelper::invalidateCache();
        MontagemDashboardService::limparMemo();
        $this->setFlashMessage('Montagem do dashboard salva.', 'success');
        $this->redirect($destino);
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosPaginaAparencia(string $titulo): array
    {
        $user = $this->exigirDevAparencia();
        $flash = $this->getFlashMessage();

        return [
            'title' => $titulo . ' - EducaTudo',
            'user' => $user,
            'current_page' => 'layout_sistema',
            'config_layout' => $this->carregarConfigLayout(),
            'csrf_token' => $this->generateCsrfToken(),
            'flash_message' => $flash['message'] ?? '',
            'flash_type' => $flash['type'] ?? 'info',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function exigirDevAparencia(): array
    {
        $user = $this->auth->getUser();
        if (!$user || ($user['perfil_admin'] ?? '') !== 'dev') {
            $this->redirect('/admin/dashboard');
        }

        return $user;
    }

    /**
     * Garante id estável em cada link (paleta/navbar não quebra ao reordenar).
     */
    private function normalizarMenuLinksSubmenu(string $bruto): string
    {
        $decoded = json_decode($bruto, true);
        if (!is_array($decoded)) {
            return '[]';
        }
        $out = [];
        $usados = [];
        foreach ($decoded as $i => $link) {
            if (!is_array($link)) {
                continue;
            }
            $nome = trim((string) ($link['nome'] ?? $link['label'] ?? ''));
            $url = trim((string) ($link['url'] ?? ''));
            if ($nome === '' || $url === '') {
                continue;
            }
            if (!preg_match('#^(https?://|/[^\\s]*)$#i', $url)) {
                continue;
            }
            $aluno = !empty($link['aluno']);
            $professor = !empty($link['professor']);
            if (!$aluno && !$professor) {
                continue;
            }
            $id = trim((string) ($link['id'] ?? ''));
            $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', $id) ?? '';
            if ($id === '') {
                $id = 'l' . substr(md5($nome . '|' . $url . '|' . (string) $i), 0, 8);
            }
            $baseId = $id;
            $sufixo = 2;
            while (isset($usados[$id])) {
                $id = $baseId . '_' . $sufixo;
                $sufixo++;
            }
            $usados[$id] = true;
            $out[] = [
                'id' => $id,
                'nome' => $nome,
                'url' => $url,
                'aluno' => $aluno,
                'professor' => $professor,
                'nova_guia' => !empty($link['nova_guia']),
            ];
        }

        $json = json_encode($out, JSON_UNESCAPED_UNICODE);

        return is_string($json) ? $json : '[]';
    }

    /**
     * @return array<string, mixed>
     */
    private function carregarConfigLayout(): array
    {
        $configs = $this->db->fetchAll('SELECT * FROM config_layout ORDER BY config_key');
        $layoutConfig = [];
        foreach ($configs as $config) {
            $key = (string) ($config['config_key'] ?? '');
            $value = $config['config_value'] ?? '';
            if (is_string($value) && substr($key, -4) === '_url') {
                $value = LayoutHelper::toTenantRelativeMediaUrl((string) $value);
            }
            $layoutConfig[$key] = $value;
        }

        return $layoutConfig;
    }

    /**
     * @param array<string, mixed> $gravado
     */
    private function espelharIdentidadeNoMaster(array $gravado): void
    {
        $escolaId = defined('TENANT_ID') ? (int) TENANT_ID : 0;
        if ($escolaId < 1 || $gravado === []) {
            return;
        }
        $permitidas = array_fill_keys(LayoutHelper::chavesIdentidadeVisual(), true);
        $pares = [];
        foreach ($gravado as $chave => $valor) {
            if (!isset($permitidas[$chave]) || is_array($valor)) {
                continue;
            }
            $pares[$chave] = (string) $valor;
        }
        if ($pares === []) {
            return;
        }
        $pdo = \App\Painel\Master\Services\MasterFilaService::masterPdo();
        if (!$pdo instanceof \PDO) {
            return;
        }
        try {
            $st = $pdo->prepare(
                'INSERT INTO config_escolas_layout (escola_id, config_key, config_value) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)'
            );
            foreach ($pares as $chave => $valor) {
                $st->execute([$escolaId, $chave, $valor]);
            }
        } catch (\Throwable $e) {
            error_log('[layout] falha ao espelhar identidade no master: ' . $e->getMessage());
        }
    }

    public function saveLayout()
    {
        $user = $this->auth->getUser();
        if (!$user || !isset($user['perfil_admin']) || $user['perfil_admin'] !== 'dev') {
            $this->json(['error' => 'Acesso negado'], 403);
        }
        
        // Verificar CSRF token
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido'], 400);
        }
        
        try {
            $configs = $_POST['config'] ?? [];
            if (!is_array($configs)) {
                $configs = [];
            }

            $tamanhosPermitidos = ['1', '1.25', '1.5', '2'];
            foreach (['logo_size_navbar', 'logo_size_login'] as $chaveTamanho) {
                if (!array_key_exists($chaveTamanho, $configs)) {
                    continue;
                }
                $valor = (string) $configs[$chaveTamanho];
                if (!in_array($valor, $tamanhosPermitidos, true)) {
                    unset($configs[$chaveTamanho]);
                }
            }

            $chavesCor = [
                'primary_color',
                'primary_text_color',
                'secondary_color',
                'secondary_text_color',
                'page_background_color',
                'navbar_bg_color',
                'sidebar_text_color',
                'button_primary_color',
                'carteirinha_barra_cor',
            ];
            $logosCarteirinha = ['padrao', 'navbar', 'login'];
            if (array_key_exists('carteirinha_logo', $configs)
                && !in_array((string) $configs['carteirinha_logo'], $logosCarteirinha, true)) {
                unset($configs['carteirinha_logo']);
            }
            foreach ($chavesCor as $chaveCor) {
                if (!array_key_exists($chaveCor, $configs)) {
                    continue;
                }
                $valor = trim((string) $configs[$chaveCor]);
                if ($valor === '') {
                    continue;
                }
                $normalizado = LayoutHelper::sanitizarCorHex($valor);
                if ($normalizado === null) {
                    unset($configs[$chaveCor]);
                    continue;
                }
                $configs[$chaveCor] = $normalizado;
            }
            
            if (array_key_exists('menu_links_submenu', $configs)) {
                $configs['menu_links_submenu'] = $this->normalizarMenuLinksSubmenu((string) $configs['menu_links_submenu']);
            }

            foreach ($configs as $key => $value) {
                if (is_array($value)) {
                    continue;
                }
                $this->db->query(
                    "INSERT INTO config_layout (config_key, config_value) VALUES (:config_key, :config_value)
                     ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = CURRENT_TIMESTAMP",
                    ['config_key' => $key, 'config_value' => $value]
                );
            }

            LayoutHelper::invalidateCache();
            if (array_key_exists('menu_links_submenu', $configs)) {
                MontagemMenuAlunoService::limparMemo();
                MontagemMenuProfessorService::limparMemo();
            }
            if (array_key_exists('dashboard_montagem_aluno', $configs)
                || array_key_exists('dashboard_montagem_professor', $configs)
                || array_key_exists('dashboard_montagem_admin', $configs)) {
                MontagemDashboardService::limparMemo();
            }
            $this->espelharIdentidadeNoMaster($configs);

            $this->json(['success' => true, 'message' => 'Configurações salvas com sucesso!']);
            
        } catch (\Exception $e) {
            $this->json(['error' => $e->getMessage()], 500);
        }
    }

    public function salvarEmailConfig()
    {
        $user = $this->auth->getUser();
        if (!$user || !isset($user['perfil_admin']) || $user['perfil_admin'] !== 'dev') {
            $this->json(['error' => 'Acesso negado'], 403);
        }
        
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido'], 400);
        }
        
        try {
            $configs = [
                'email_smtp_host' => $_POST['email_smtp_host'] ?? '',
                'email_smtp_port' => $_POST['email_smtp_port'] ?? '587',
                'email_smtp_secure' => $_POST['email_smtp_secure'] ?? 'tls',
                'email_smtp_username' => $_POST['email_smtp_username'] ?? '',
                'email_smtp_password' => $_POST['email_smtp_password'] ?? '',
                'email_from_email' => $_POST['email_from_email'] ?? '',
                'email_from_name' => $_POST['email_from_name'] ?? 'EducaTudo',
                'email_reply_to' => $_POST['email_reply_to'] ?? ''
            ];
            
            foreach ($configs as $key => $value) {
                $this->db->query(
                    "INSERT INTO config_layout (config_key, config_value) VALUES (?, ?) 
                     ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = CURRENT_TIMESTAMP",
                    [$key, $value]
                );
            }
            
            $this->json(['success' => true, 'message' => 'Configurações de e-mail salvas com sucesso!']);
            
        } catch (\Exception $e) {
            $this->json(['error' => $e->getMessage()], 500);
        }
    }

    public function uploadImage()
    {
        $user = $this->auth->getUser();
        if (!$user || !isset($user['perfil_admin']) || $user['perfil_admin'] !== 'dev') {
            $this->json(['error' => 'Acesso negado'], 403);
        }
        
        // Verificar CSRF token
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido'], 400);
        }
        
        try {
            $type = $_POST['type'] ?? ''; // 'logo', 'logo-navbar', 'logo-login', ..., 'pwa_icon' (apenas retorna URL, não grava em config)
            $allowedTypes = ['logo', 'logo-navbar', 'logo-login', 'logo-1x1', 'logo-horizontal', 'logo-white', 'logo-horizontal-white', 'cover', 'pwa_icon', 'pwa_splash'];
            
            if (!in_array($type, $allowedTypes)) {
                throw new \Exception('Tipo de upload inválido');
            }
            
            if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
                throw new \Exception('Erro no upload da imagem');
            }
            
            $file = $_FILES['image'];
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            if (!in_array($fileExtension, $allowedExtensions, true)) {
                throw new \Exception('Tipo de arquivo não permitido. Use: ' . implode(', ', $allowedExtensions));
            }
            $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeReal = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
            if ($finfo) {
                finfo_close($finfo);
            }
            if (!$mimeReal || !in_array($mimeReal, $allowedMimes, true)) {
                throw new \Exception('Tipo de arquivo não permitido. Use: ' . implode(', ', $allowedExtensions));
            }
            
            $fileName = $type . '_' . time() . '.' . $fileExtension;
            $contentType = $file['type'] ?? null;
            $media = new MediaStorageService($this->config);
            if (!$media->put('layout', $fileName, $file['tmp_name'], $contentType)) {
                throw new \Exception('Erro ao salvar arquivo');
            }
            // layout sempre vai para storage local; getDisplayUrl inclui tenant quando necessário
            $url = LayoutHelper::toTenantRelativeMediaUrl($media->getDisplayUrl('layout', $fileName));
            if ($url === '') {
                throw new \Exception('Erro ao gerar URL da imagem');
            }
            
            // pwa_icon / pwa_splash: só devolve a URL (gravação no Salvar PWA)
            if ($type === 'pwa_icon' || $type === 'pwa_splash') {
                $this->json(['success' => true, 'message' => 'Imagem enviada. Salve o formulário PWA para aplicar.', 'url' => $url]);
                return;
            }
            
            $configKeyMap = [
                'logo' => ['logo_url'],
                'logo-navbar' => ['logo_navbar_url'],
                'logo-login' => ['logo_login_url'],
                'logo-1x1' => ['logo_1x1_url'],
                'logo-horizontal' => ['logo_horizontal_url'],
                'logo-white' => ['logo_white_url'],
                'logo-horizontal-white' => ['logo_horizontal_white_url'],
                'cover' => ['login_cover_url'],
            ];

            $configKeys = $configKeyMap[$type] ?? ['logo_url'];
            foreach ($configKeys as $configKey) {
                $this->db->query(
                    "INSERT INTO config_layout (config_key, config_value) VALUES (:config_key, :config_value)
                     ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = CURRENT_TIMESTAMP",
                    ['config_key' => $configKey, 'config_value' => $url]
                );
            }

            LayoutHelper::invalidateCache();
            $espelho = [];
            foreach ($configKeys as $configKey) {
                $espelho[$configKey] = $url;
            }
            $this->espelharIdentidadeNoMaster($espelho);
            
            $this->json([
                'success' => true, 
                'message' => 'Imagem enviada com sucesso!',
                'url' => $url,
                'config_key' => $configKeys[0]
            ]);
            
        } catch (\Exception $e) {
            $this->json(['error' => $e->getMessage()], 500);
        }
    }

    public function turmas()
    {
        $turmas = $this->db->fetchAll(
            "SELECT t.*, 
                (SELECT COUNT(*) FROM alunos WHERE turma_id = t.id AND ativo = 1) as total_alunos
             FROM turmas t
             ORDER BY t.ano_letivo DESC, t.nome ASC"
        );
        
        $data = [
            'title' => 'Gestão de Turmas - EducaTudo',
            'classes' => $turmas,
            'user' => $this->auth->getUser(),
            'current_page' => 'classes'
        ];
        
        $this->viewWithLayout('admin', 'admin/classes/index', $data);
    }

    // Ações de "Matérias" migraram para Admin/ComponenteCurricularAdminController
    // (módulo renomeado para "Componentes Curriculares" — ver .claude/docs/nomenclatura.md).

    public function creditosPacotes()
    {
        $user = $this->auth->getUser();
        try {
            $pacotes = $this->db->fetchAll(
                "SELECT id, nome, creditos, valor_centavos, ativo
                 FROM pacotes_creditos
                 ORDER BY ativo DESC, id DESC"
            );
        } catch (\Exception $e) {
            $pacotes = [];
        }

        $data = [
            'title' => 'Pacotes de Créditos - EducaTudo',
            'user' => $user,
            'pacotes' => $pacotes,
            'csrf_token' => $this->generateCsrfToken(),
            'current_page' => 'creditos_pacotes',
        ];

        $this->viewWithLayout('admin', 'admin/creditos/pacotes', $data);
    }

    public function creditosPacotesSalvar()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/admin/creditos/pacotes');
            return;
        }

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            $this->redirect('/admin/creditos/pacotes');
            return;
        }

        $nome = trim((string) ($_POST['pacote_nome'] ?? ''));
        $creditos = \App\Core\CreditosDecimalHelper::parsePost($_POST['pacote_creditos'] ?? 0);
        $valorCentavos = max(0, (int) ($_POST['pacote_valor_centavos'] ?? 0));

        if ($nome === '' || $creditos <= 0 || $valorCentavos <= 0) {
            $this->setFlashMessage('Informe nome, créditos e valor do pacote.', 'error');
            $this->redirect('/admin/creditos/pacotes');
            return;
        }

        try {
            $this->db->insert(
                "INSERT INTO pacotes_creditos (nome, creditos, valor_centavos, ativo, created_at, updated_at)
                 VALUES (:nome, :creditos, :valor_centavos, 1, NOW(), NOW())",
                [
                    'nome' => $nome,
                    'creditos' => $creditos,
                    'valor_centavos' => $valorCentavos,
                ]
            );
            $this->setFlashMessage('Pacote cadastrado com sucesso.', 'success');
        } catch (\Exception $e) {
            $this->setFlashMessage('Erro ao salvar pacote: ' . $e->getMessage(), 'error');
        }

        $this->redirect('/admin/creditos/pacotes');
    }

    public function creditosPacotesToggle()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/admin/creditos/pacotes');
            return;
        }

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido.', 'error');
            $this->redirect('/admin/creditos/pacotes');
            return;
        }

        $pacoteId = (int) ($_POST['pacote_id'] ?? 0);
        $novoAtivo = (string) ($_POST['pacote_ativo'] ?? '0') === '1' ? 1 : 0;
        if ($pacoteId <= 0) {
            $this->setFlashMessage('Pacote inválido.', 'error');
            $this->redirect('/admin/creditos/pacotes');
            return;
        }

        try {
            $this->db->query(
                "UPDATE pacotes_creditos SET ativo = :ativo, updated_at = NOW() WHERE id = :id",
                ['ativo' => $novoAtivo, 'id' => $pacoteId]
            );
            $this->setFlashMessage('Status do pacote atualizado.', 'success');
        } catch (\Exception $e) {
            $this->setFlashMessage('Erro ao atualizar pacote: ' . $e->getMessage(), 'error');
        }

        $this->redirect('/admin/creditos/pacotes');
    }
}
}

if (!class_exists('SchoolSettingsAdminController', false) && class_exists(__NAMESPACE__ . '\\SchoolSettingsAdminController', false)) {
    class_alias(__NAMESPACE__ . '\\SchoolSettingsAdminController', 'SchoolSettingsAdminController');
}
