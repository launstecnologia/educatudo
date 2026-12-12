<?php $csp_nonce_attr = $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce(); ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/components/estilos_plataforma.php'; ?>
    <title><?= htmlspecialchars($title ?? 'EducaTudo Admin') ?></title>
    <meta name="csrf-token" content="<?= htmlspecialchars((string) ($csrf_token ?? $_SESSION['csrf_token'] ?? '')) ?>">
    <?= \App\Core\CspPolitica::tagCsrfFetch() ?>
    <link rel="manifest" href="<?= URL ?>/manifest-admin.json">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <?php 
    // Incluir LayoutHelper

    if (isset($user) && is_array($user) && in_array($user['tipo'] ?? '', ['admin', 'admin_escola'], true)) {
        $resolvedAvatar = \App\Helpers\AvatarUrlHelper::resolveAdminUserAvatar($user);
        if ($resolvedAvatar !== null) {
            $user['avatar_url'] = $resolvedAvatar;
            $_SESSION['avatar_url'] = $resolvedAvatar;
        }
        try {
            if (class_exists(\App\Services\CreditosService::class)) {
                $svcCredAdmin = new \App\Services\CreditosService();
                $adminIdCarteira = (int) ($user['id'] ?? 0);
                if ($adminIdCarteira > 0) {
                    $svcCredAdmin->aplicarRecargaInicialSeAplicavel('admin', $adminIdCarteira);
                }
            }
        } catch (\Throwable $e) {
            // Carteira indisponível não deve quebrar o painel admin.
        }
    }

    $mobileDefaults = [
        'enabled' => false,
        'breakpoint' => 768,
        'layout' => 'bottom-navigation',
        'components' => [
            'header' => true,
            'breadcrumb' => true,
            'sidebar' => false
        ],
        'bottom_nav' => [
            'enabled' => true,
            'items' => [
                ['label' => 'Dashboard', 'route' => '/admin/dashboard', 'icon' => 'home'],
                ['label' => 'Alunos', 'route' => '/admin/students', 'icon' => 'users'],
                ['label' => 'Ocorrências', 'route' => '/admin/ocorrencias', 'icon' => 'alert']
            ]
        ],
        'fab' => [
            'enabled' => false,
            'action' => ''
        ],
        'appearance' => [
            'spacing' => 'compact',
            'font_size' => 'base'
        ]
    ];

    $mobileConfig = json_decode(\App\Core\LayoutHelper::get('mobile_layout_admin', ''), true);
    $mobileConfig = is_array($mobileConfig) ? array_replace_recursive($mobileDefaults, $mobileConfig) : $mobileDefaults;
    $mobileEnabled = !empty($mobileConfig['enabled']);
    $mobileBreakpoint = (int) ($mobileConfig['breakpoint'] ?? 768);
    $mobileShowSidebar = (bool) ($mobileConfig['components']['sidebar'] ?? false);
    $mobileShowHeader = (bool) ($mobileConfig['components']['header'] ?? true);
    $mobileBottomNavEnabled = (bool) ($mobileConfig['bottom_nav']['enabled'] ?? true);
    $mobileBottomNavItems = $mobileConfig['bottom_nav']['items'] ?? [];
    $mobileFabEnabled = (bool) ($mobileConfig['fab']['enabled'] ?? false);
    $mobileFabAction = (string) ($mobileConfig['fab']['action'] ?? '');
    $mobileSpacing = $mobileConfig['appearance']['spacing'] ?? 'compact';
    $mobileFontSize = $mobileConfig['appearance']['font_size'] ?? 'base';

    function renderMobileAdminIcon($icon)
    {
        if (is_string($icon) && strpos($icon, 'fa-') !== false) {
            return '<i class="' . htmlspecialchars($icon) . ' w-5 h-5" style="font-size: 1.25rem;"></i>';
        }
        $icons = [
            'home' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10.5L12 3l9 7.5v9a1.5 1.5 0 01-1.5 1.5H4.5A1.5 1.5 0 013 19.5v-9z" />',
            'users' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20v-2a4 4 0 00-4-4H7a4 4 0 00-4 4v2m12-10a4 4 0 10-8 0 4 4 0 008 0zm6 10v-2a4 4 0 00-3-3.87" />',
            'alert' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M5.07 19h13.86c1.1 0 1.83-1.16 1.25-2.1L13.26 4.1a1.5 1.5 0 00-2.52 0L3.82 16.9c-.58.94.15 2.1 1.25 2.1z" />',
            'settings' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9.75A2.25 2.25 0 1112 14.25 2.25 2.25 0 0112 9.75zm7.5 2.25a7.5 7.5 0 01-.09 1.17l2.02 1.57-2 3.46-2.44-.98a7.48 7.48 0 01-2.02 1.17l-.37 2.59h-4l-.37-2.59a7.48 7.48 0 01-2.02-1.17l-2.44.98-2-3.46 2.02-1.57A7.5 7.5 0 014.5 12c0-.4.03-.79.09-1.17L2.57 9.26l2-3.46 2.44.98c.62-.49 1.3-.9 2.02-1.17L9.4 3h4l.37 2.59c.72.27 1.4.68 2.02 1.17l2.44-.98 2 3.46-2.02 1.57c.06.38.09.77.09 1.17z" />',
            'chat' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7.5 17.25L3 21v-4.5A9 9 0 1112 21c-1.6 0-3.1-.4-4.5-1.1" />',
            'books' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13" />',
            'pencil' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />',
            'user' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 14a4 4 0 10-6 0m6 0a6 6 0 01-6 0m6 0v4H9v-4" />',
            'game' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 14h12l2 5H4l2-5zm3-6h6l-1 6H10l-1-6z" />',
        ];
        $path = $icons[$icon] ?? $icons['home'];
        return '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">' . $path . '</svg>';
    }
    ?>
    <style>
        <?= \App\Core\LayoutHelper::generateCustomCSS() ?>

        @media (min-width: 768px) {
            body {
                overflow: hidden;
            }

            #sidebar {
                height: 100vh;
                overflow-y: auto;
                overscroll-behavior: contain;
                overflow-anchor: none;
            }

            main {
                height: 100vh;
                overflow-y: auto;
                overscroll-behavior: contain;
                display: flex;
                flex-direction: column;
            }
        }

        @media (max-width: <?= $mobileBreakpoint ?>px) {
            body[data-mobile-enabled="1"] .mobile-hide-sidebar {
                display: <?= $mobileShowSidebar ? 'block' : 'none' ?> !important;
            }
            body[data-mobile-enabled="1"] .mobile-hide-header {
                display: <?= $mobileShowHeader ? 'block' : 'none' ?> !important;
            }
            body[data-mobile-enabled="1"] .mobile-bottom-nav {
                display: <?= $mobileBottomNavEnabled ? 'flex' : 'none' ?> !important;
            }
            body[data-mobile-enabled="1"] .mobile-content {
                padding-bottom: <?= $mobileBottomNavEnabled ? '4.5rem' : '0' ?> !important;
            }
        }

        body.mobile-spacing-compact .mobile-content {
            padding-top: 0.5rem;
        }
        body.mobile-spacing-comfortable .mobile-content {
            padding-top: 1rem;
        }
        body.mobile-font-sm {
            font-size: 0.875rem;
        }
        body.mobile-font-lg {
            font-size: 1.05rem;
        }
    </style>
    <?php if (isset($additional_css)): ?>
        <?= $additional_css ?>
    <?php endif; ?>
</head>
<body class="page-background min-h-screen font-sans antialiased flex flex-col mobile-spacing-<?= htmlspecialchars($mobileSpacing) ?> mobile-font-<?= htmlspecialchars($mobileFontSize) ?>" style="background-color: #f8fafc; overflow-x: hidden;" data-mobile-enabled="<?= $mobileEnabled ? '1' : '0' ?>">
    <?php $pwa_splash_perfil = 'admin'; include __DIR__ . '/../components/pwa-splash.php'; ?>
    <!-- Overlay para mobile sidebar (igual ao Professor) -->
    <div id="sidebar-overlay" class="sidebar-overlay"></div>
    
    <!-- Sidebar + Main (navbar igual ao Professor) -->
    <div class="flex flex-1 relative min-h-0 md:h-screen md:overflow-hidden">
        <?php include __DIR__ . '/components/admin_sidebar.php'; ?>

        <!-- Main Content -->
        <main class="flex-1 w-full md:w-auto overflow-x-hidden min-h-0 flex flex-col">
            <div class="plataforma-pagina plataforma-pagina-preenche">
            <!-- Header com menu hamburger, título, notificações e avatar (padrão Professor) -->
            <?php $cabecalhoDashboard = ($current_page ?? '') === 'dashboard'; ?>
            <header class="<?= $cabecalhoDashboard ? 'border-b border-slate-200 bg-white px-4 py-2.5 md:px-6' : 'bg-white shadow-sm border-b border-gray-200 px-4 md:px-6 py-3 md:py-4' ?> sticky top-0 z-30 shrink-0">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                    <!-- Botão menu mobile -->
                    <button id="mobileMenuToggle" type="button" class="md:hidden p-2 text-gray-600 hover:bg-gray-100 rounded-lg transition-colors" aria-label="Abrir menu">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                    </button>
                    <?php if ($cabecalhoDashboard): ?>
                    <p class="min-w-0 truncate text-sm text-slate-500">
                        <span>EducaTudo</span>
                        <span class="mx-1.5 text-slate-300" aria-hidden="true">/</span>
                        <span class="font-medium text-slate-800">Dashboard</span>
                    </p>
                    <?php else: ?>
                    <div class="min-w-0 max-w-md shrink">
                        <h1 id="admin-page-title" class="text-lg md:text-xl font-bold text-gray-900 truncate"><?= htmlspecialchars($page_heading ?? 'Painel Administrativo') ?></h1>
                        <p class="text-xs md:text-sm text-gray-500 truncate"><?= htmlspecialchars($page_subtitle ?? ('Bem-vindo, ' . ($user['nome'] ?? 'Administrador') . '!')) ?></p>
                    </div>
                    <?php endif; ?>
                    <div id="admin-header-slot" class="hidden min-w-0"></div>
                    <div class="ml-auto flex min-w-0 items-center gap-2 md:gap-3">
                        <?php include __DIR__ . '/components/unidade_contexto.php'; ?>
                        <!-- Notificações -->
                        <?php 
                        $notificacoesNaoLidas = 0;
                        $notificacoesRecentes = [];
                        $usuario = $user ?? null;
                        $tipoUsuario = 'admin';
                        
                        if (isset($user['id'])) {
                            try {
                                $notificacaoModel = new \App\Models\Notifications\Notification();
                                $notificacoesNaoLidas = $notificacaoModel->getNaoLidas($user['id'], 'admin');
                                $notificacoesRecentes = $notificacaoModel->getByDestinatario($user['id'], 'admin', 5);
                            } catch (\Exception $e) {
                                $notificacoesNaoLidas = 0;
                                $notificacoesRecentes = [];
                            }
                        }
                        
                        include __DIR__ . '/components/notification-banner.php';
                        ?>
                        
                        <!-- Avatar do usuário -->
                        <div class="flex items-center gap-2.5">
                            <div class="flex h-9 w-9 items-center justify-center overflow-hidden rounded-full bg-slate-100 text-sm font-medium text-slate-600">
                                <?php if (!empty($user['avatar_url'])): ?>
                                    <img src="<?= htmlspecialchars($user['avatar_url']) ?>" alt="<?= htmlspecialchars($user['nome'] ?? '') ?>" width="36" height="36" class="h-full w-full object-cover" style="width:36px;height:36px;object-fit:cover;border-radius:50%" onerror="this.remove(); this.parentElement.querySelector('[data-avatar-initials]')?.classList.remove('hidden');">
                                    <span data-avatar-initials class="hidden"><?= strtoupper(substr($user['nome'] ?? 'A', 0, 1)) ?></span>
                                <?php else: ?>
                                    <?= strtoupper(substr($user['nome'] ?? 'A', 0, 1)) ?>
                                <?php endif; ?>
                            </div>
                            <div class="hidden min-w-0 max-w-[7.5rem] leading-tight md:block xl:max-w-[10rem] 2xl:max-w-none">
                                <p class="truncate text-sm font-semibold text-slate-900"><?= htmlspecialchars($user['nome'] ?? 'Admin') ?></p>
                                <?php if (!empty($user['perfil_admin'])): ?>
                                <p class="truncate text-xs text-slate-500"><?= htmlspecialchars(ucfirst((string) $user['perfil_admin'])) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </header>
            
            <div class="<?= $cabecalhoDashboard ? 'p-4 md:p-5 2xl:p-6' : 'p-6' ?> mobile-content plataforma-conteudo">
                <?php
                if (!\App\Helpers\TrilhaAdmin::jaRenderizada()) {
                    $trilhaUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
                    if (\App\Helpers\TrilhaAdmin::pertenceAoEscopo($trilhaUri)) {
                        $trilhaItens = \App\Helpers\TrilhaAdmin::montar($trilhaUri, (string) ($title ?? ''));
                        if (count($trilhaItens) >= 2) {
                            echo '<div class="mb-6">';
                            include __DIR__ . '/components/trilha.php';
                            echo '</div>';
                        }
                    }
                }
                ?>
                <?= $content ?>
            </div>
            <?php include __DIR__ . '/components/plataforma_footer.php'; ?>
            </div>
        </main>
    </div>
    <!-- Mobile sidebar: mesmo padrão do Professor -->
    <style>
    @media (max-width: 768px) {
        #sidebar {
            position: fixed;
            left: -100%;
            top: 0;
            z-index: 50;
            transition: left 0.3s ease;
            height: 100vh;
            overflow-y: auto;
        }
        #sidebar.mobile-open {
            left: 0;
        }
        .sidebar-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 40;
        }
        .sidebar-overlay.active {
            display: block;
        }
    }

    </style>
    <?php include __DIR__ . '/components/form_control_safari.php'; ?>

    <nav class="mobile-bottom-nav hidden fixed bottom-0 left-0 right-0 bg-white border-t border-gray-200 px-4 py-2 justify-around items-center z-40">
        <?php foreach ($mobileBottomNavItems as $item): ?>
            <?php
                $label = $item['label'] ?? 'Item';
                $route = $item['route'] ?? '/admin/dashboard';
                $icon = $item['icon'] ?? 'home';
                $isActive = strpos($_SERVER['REQUEST_URI'] ?? '', $route) === 0;
            ?>
            <a href="<?= htmlspecialchars(URL . $route) ?>" class="flex flex-col items-center text-xs <?= $isActive ? 'text-indigo-600' : 'text-gray-500' ?>">
                <?= renderMobileAdminIcon($icon) ?>
                <span class="mt-1"><?= htmlspecialchars($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php if ($mobileFabEnabled && !empty($mobileFabAction)): ?>
        <a href="<?= htmlspecialchars(URL . $mobileFabAction) ?>" class="mobile-bottom-nav hidden fixed bottom-20 right-4 bg-indigo-600 text-white w-12 h-12 rounded-full flex items-center justify-center shadow-lg z-50">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg>
        </a>
    <?php endif; ?>

    <?php
    $needsConsent = false;
    if (!empty($user['id'])) {
        if (!isset($db) || $db === null) {
            $db = \App\Core\Database::getInstance();
        }
        $docs = ['terms', 'privacy'];
        $version = 'v1.0';
        try {
            foreach ($docs as $doc) {
                $row = $db->fetch(
                    "SELECT id FROM usuarios_consentimentos 
                     WHERE user_id = :user_id AND user_role = 'admin'
                       AND document_type = :document_type AND document_version = :document_version
                     LIMIT 1",
                    [
                        'user_id' => $user['id'],
                        'document_type' => $doc,
                        'document_version' => $version
                    ]
                );
                if (!$row) {
                    $needsConsent = true;
                    break;
                }
            }
        } catch (\Throwable $e) {
            $needsConsent = false;
        }
    }
    ?>

    <?php if ($needsConsent): ?>
    <div id="consentOverlay" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-[9999]">
        <div class="bg-white rounded-lg max-w-lg w-full p-6 shadow-lg">
            <h3 class="text-lg font-semibold mb-3 text-gray-900">Termo de Aceite do Usuário Institucional</h3>
            <div class="text-xs text-gray-700 space-y-2 max-h-72 overflow-y-auto pr-2">
                <p>Declaro que li, compreendi e ACEITO os Termos de Uso e a Política de Privacidade da plataforma EducaTudo, comprometendo-me a utilizar o sistema exclusivamente para fins educacionais, institucionais e administrativos.</p>
                <p><strong>A plataforma é monitorada por inteligência artificial (IA) para detectar assuntos sensíveis e situações de risco, visando a segurança e o bem-estar de todos.</strong></p>
                <p>Estou ciente de que:</p>
                <ul class="list-disc pl-5 space-y-1">
                    <li>Minhas ações na plataforma, incluindo acessos, registros, comunicações e operações realizadas, podem ser monitoradas, registradas e auditadas;</li>
                    <li>O acesso a dados acadêmicos, pedagógicos e pessoais de alunos deve ocorrer estritamente dentro das atribuições do meu perfil;</li>
                    <li>O uso inadequado do sistema poderá resultar em medidas administrativas, institucionais e legais.</li>
                </ul>
                <p>Declaro ciência de que a plataforma adota políticas rigorosas de segurança da informação, governança de dados e conformidade com a LGPD.</p>
            </div>
            <label class="flex items-start gap-2 mt-4 text-xs text-gray-700">
                <input type="checkbox" id="consentCheckbox" class="mt-1">
                <span>Li e ACEITO os Termos de Uso e a Política de Privacidade.</span>
            </label>
            <div class="mt-4 flex items-center justify-between text-xs text-gray-600">
                <div>
                    <a href="<?= URL ?>/termos-de-uso" class="hover:underline">Termos de Uso</a> •
                    <a href="<?= URL ?>/politica-privacidade" class="hover:underline">Política de Privacidade</a> •
                    <a href="<?= URL ?>/politica-retencao" class="hover:underline">Política de Retenção de Dados</a>
                </div>
                <button id="consentConfirm" class="px-3 py-2 bg-blue-600 text-white rounded-lg text-xs">Aceitar e continuar</button>
            </div>
        </div>
    </div>
    <script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
        document.getElementById('consentConfirm')?.addEventListener('click', async function() {
            const checkbox = document.getElementById('consentCheckbox');
            if (!checkbox || !checkbox.checked) {
                return;
            }
            const formData = new FormData();
            formData.append('_token', '<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>');
            formData.append('consent_accept', '1');
            const response = await fetch('<?= URL ?>/consent/accept', { method: 'POST', body: formData });
            if (response.ok) {
                window.location.reload();
            }
        });
    </script>
    <?php endif; ?>

    <!-- Common JavaScript -->
    <script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
        // Global utility functions
        function showNotification(message, type = 'success') {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 p-4 rounded-lg shadow-lg z-50 ${
                type === 'success' ? 'bg-green-500 text-white' : 
                type === 'error' ? 'bg-red-500 text-white' : 
                'bg-blue-500 text-white'
            }`;
            notification.textContent = message;
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.remove();
            }, 3000);
        }
        
        // CSRF Token Helper
        function getCsrfToken() {
            const tokenElement = document.querySelector('meta[name="csrf-token"]');
            return tokenElement ? tokenElement.getAttribute('content') : '';
        }
        
        // Mobile Menu Toggle (igual ao Professor)
        const mobileMenuToggle = document.getElementById('mobileMenuToggle');
        const sidebar = document.getElementById('sidebar');
        const sidebarOverlay = document.getElementById('sidebar-overlay');
        
        if (mobileMenuToggle && sidebar && sidebarOverlay) {
            mobileMenuToggle.addEventListener('click', function() {
                sidebar.classList.toggle('mobile-open');
                sidebarOverlay.classList.toggle('active');
                document.body.style.overflow = sidebar.classList.contains('mobile-open') ? 'hidden' : '';
            });
            sidebarOverlay.addEventListener('click', function() {
                sidebar.classList.remove('mobile-open');
                sidebarOverlay.classList.remove('active');
                document.body.style.overflow = '';
            });
            const sidebarLinks = sidebar.querySelectorAll('a');
            sidebarLinks.forEach(link => {
                link.addEventListener('click', function() {
                    if (window.innerWidth <= 768) {
                        sidebar.classList.remove('mobile-open');
                        sidebarOverlay.classList.remove('active');
                        document.body.style.overflow = '';
                    }
                });
            });
        }
        
    </script>

    <!-- Modal Alunos Online -->
    <div id="modalAlunosOnline" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-4xl w-full max-h-[90vh] overflow-hidden">
            <div class="bg-gradient-to-r from-green-500 to-green-600 px-6 py-4 flex justify-between items-center">
                <h3 class="text-xl font-bold text-white">🟢 Alunos Online</h3>
                <button data-csp-click="fecharModalAlunosOnline" class="text-white hover:text-gray-200 transition-colors">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            <div class="p-6 overflow-y-auto max-h-[calc(90vh-120px)]">
                <div id="alunosOnlineContent" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div class="text-center text-gray-500 py-8">
                        <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-green-500 mx-auto mb-4"></div>
                        <p>Carregando alunos online...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
    let ultimoSnapshot = null;

    // Funções para modal de alunos online
    function abrirModalAlunosOnline() {
        document.getElementById('modalAlunosOnline').classList.remove('hidden');
        if (ultimoSnapshot) {
            atualizarAlunosOnlineUI(ultimoSnapshot);
        } else {
            carregarAlunosOnline();
        }
    }
    
    function fecharModalAlunosOnline() {
        document.getElementById('modalAlunosOnline').classList.add('hidden');
    }
    
    function carregarAlunosOnline() {
        const apiUrl = '<?= URL ?>/admin/api/alunos-online';
        
        fetch(apiUrl)
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    console.error('Erro:', data.error);
                    return;
                }

                atualizarAlunosOnlineUI(data);
            })
            .catch(error => {
                console.error('Erro ao carregar alunos online:', error);
            });
    }

    function atualizarAlunosOnlineUI(data) {
        ultimoSnapshot = data;

        // Atualizar badge
        const badge = document.getElementById('badge-online-count');
        if (badge) {
            badge.textContent = data.total;
            if (data.total === 0) {
                badge.classList.add('hidden');
            } else {
                badge.classList.remove('hidden');
            }
        }

        // Atualizar conteúdo do modal
        const content = document.getElementById('alunosOnlineContent');
        if (content) {
            if (data.alunos.length === 0) {
                content.innerHTML = '<div class="col-span-full text-center text-gray-500 py-8"><p>Nenhum aluno online no momento.</p></div>';
            } else {
                content.innerHTML = data.alunos.map(aluno => `
                    <div class="bg-gradient-to-br from-green-50 to-green-100 border-2 border-green-200 rounded-lg p-4 hover:shadow-lg transition-shadow">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center">
                                <div class="w-3 h-3 bg-green-500 rounded-full mr-2 animate-pulse"></div>
                                <span class="font-semibold text-gray-900">${aluno.nome}</span>
                            </div>
                        </div>
                        <div class="text-sm text-gray-600 space-y-1">
                            <p><strong>RA:</strong> ${aluno.ra}</p>
                            <p><strong>Turma:</strong> ${aluno.turma_nome}</p>
                            <p><strong>Tempo Online:</strong> <span class="font-mono text-green-700">${aluno.tempo_online.formatado}</span></p>
                        </div>
                    </div>
                `).join('');
            }
        }
    }

    // Desativado por performance: não iniciar alunos online automaticamente
    document.addEventListener('DOMContentLoaded', function() {
        // carregarAlunosOnline(); // manual apenas
    });
    
    // Fechar modal ao clicar fora
    document.getElementById('modalAlunosOnline')?.addEventListener('click', function(e) {
        if (e.target === this) {
            fecharModalAlunosOnline();
        }
    });
    </script>

    <?php if (\App\Core\LayoutHelper::isModuleEnabled('educaconnect')): ?>
    <script <?= \App\Core\CspPolitica::attrNonce() ?>>
    window.EC_ALERTA = {
        url: <?= json_encode((defined('URL') ? URL : '') . '/admin/educaconnect/avisos') ?>,
        tempoReal: <?= json_encode((defined('URL') ? URL : '') . '/admin/educaconnect/tempo-real') ?>,
        inbox: <?= json_encode((defined('URL') ? URL : '') . '/admin/educaconnect') ?>
    };
    </script>
    <?= \App\Core\CspPolitica::tagScriptEstatico('js/educaconnect/alertas.js') ?>
    <?php endif; ?>
    <?= \App\Core\CspPolitica::tagScriptEstatico('js/csp-service-worker-register.js', true, ['data-sw-url' => (defined('URL') ? URL : '') . '/service-worker.js']) ?>
    <?= \App\Core\CspPolitica::tagDelegacaoEventos() ?>

    <!-- MathJax v3: renderização de fórmulas matemáticas (LaTeX) na Jornada -->
    <?= \App\Core\CspPolitica::tagScriptEstatico('js/csp-mathjax-config.js', false) ?>
    <script src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-svg.js" async></script>

    <?php if (isset($additional_js)): ?>
        <?= $additional_js ?>
    <?php endif; ?>
    <?php
    $base_url = defined('URL') ? URL : '';
    $onesignal_app_id = trim(\App\Core\LayoutHelper::get('onesignal_app_id', ''));
    if ($onesignal_app_id === '' && function_exists('env')) { $onesignal_app_id = trim(env('ONESIGNAL_APP_ID', '')); }
    include __DIR__ . '/../components/onesignal-init.php';
    ?>
    <?php include __DIR__ . '/components/websocket-presence.php'; ?>

    <?php include __DIR__ . '/components/row_actions_dropdown_js.php'; ?>
    <?php include __DIR__ . '/components/periodo_letivo_js.php'; ?>
    <?php
    $pathBoletim = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $pathBoletim = is_string($pathBoletim) ? $pathBoletim : '';
    $ehTelaBoletim = in_array((string) ($current_page ?? ''), ['boletim_config', 'boletins', 'boletim_guia'], true)
        || preg_match('#/admin/(boletim-configuracao|boletim|boletins)(/|$)#', $pathBoletim) === 1;
    if ($ehTelaBoletim) {
        $csrfToken = (string) ($csrf_token ?? ($_SESSION['csrf_token'] ?? ''));
        $boletimAssistenteDisponivel = true;
        include __DIR__ . '/../../Modulos/boletins/Views/admin/boletim/_assistente_consulta.php';
    }
    ?>
</body>
</html>
