<?php
/**
 * EducaTudo - Definição de Rotas
 * Router é passado pelo App.php como $router.
 * Rotas organizadas por perfil em config/routes/*.php
 */

require __DIR__ . '/routes/master.php';
require __DIR__ . '/routes/public.php';
require __DIR__ . '/routes/api_v1.php';
require __DIR__ . '/routes/api_app_v1.php';

// Rotas públicas dos módulos (sem login). routes.php entra só dentro do Auth.
// Inclui nested (ex.: Modulos/cnab/bb/routes.public.php).
$modulosBase = dirname(__DIR__) . '/app/Modulos';
$modulosPublicos = array_merge(
    glob($modulosBase . '/*/routes.public.php') ?: [],
    glob($modulosBase . '/*/*/routes.public.php') ?: []
);
foreach ($modulosPublicos as $routesFile) {
    require $routesFile;
}

$router->middleware('Auth', function ($router) use ($modulosBase) {
    // CSRF gradual: padrão audit (log). CSRF_MODE=enforce para bloquear.
    // JWT/webhooks ficam fora deste bloco (public.php / api_v1 / routes.public).
    $router->middleware('Csrf', function ($router) use ($modulosBase) {
        require __DIR__ . '/routes/student.php';
        require __DIR__ . '/routes/monitor.php';
        require __DIR__ . '/routes/teacher.php';
        require __DIR__ . '/routes/admin.php';
        require __DIR__ . '/routes/parents.php';

        // Módulos físicos (app/Modulos/<chave>/routes.php e nested <grupo>/<banco>/)
        $modulosRoutes = array_merge(
            glob($modulosBase . '/*/routes.php') ?: [],
            glob($modulosBase . '/*/*/routes.php') ?: []
        );
        foreach ($modulosRoutes as $routesFile) {
            require $routesFile;
        }
    });
});
