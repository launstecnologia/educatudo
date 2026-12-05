<?php
/**
 * API central do App Educa — /api/app/v1.
 *
 * Fica FORA dos blocos Auth (sessão) e Csrf, como api_v1.php: autenticação por JWT próprio
 * (role=app_educa), sem cookie, portanto sem CSRF. O bootstrap abre só o banco MASTER para
 * estas rotas; o banco da escola só é aberto pelo AppEducaEscolaMiddleware a partir do vínculo.
 *
 * Não altera nem reaproveita rotas /api/v1 (white label); apenas reutiliza os controllers
 * Mobile* nas rotas espelho /api/app/v1/escola/*, depois do middleware de escola.
 *
 * Contrato: docs/app-educa/CONTRATOS_API.md
 */

use App\Middleware\AppEducaEscolaMiddleware;

// ---- Públicas (sem token) --------------------------------------------------------------
$router->post('/api/app/v1/auth/register', 'Api/AppV1/AppAuthController@registrar');
$router->post('/api/app/v1/auth/login', 'Api/AppV1/AppAuthController@entrar');
$router->post('/api/app/v1/auth/refresh', 'Api/AppV1/AppAuthController@renovar');
$router->post('/api/app/v1/auth/logout', 'Api/AppV1/AppAuthController@sair');
$router->post('/api/app/v1/auth/verify-email', 'Api/AppV1/AppAuthController@verificarEmail');
$router->post('/api/app/v1/auth/resend-verification', 'Api/AppV1/AppAuthController@reenviarVerificacao');
$router->post('/api/app/v1/auth/recover', 'Api/AppV1/AppAuthController@recuperarSenha');
$router->post('/api/app/v1/auth/reset', 'Api/AppV1/AppAuthController@redefinirSenha');
// Quem já tem CPF+senha na escola (sem conta App Educa ainda).
$router->post('/api/app/v1/auth/entrar-escola', 'Api/AppV1/AppAuthController@entrarPelaEscola');
$router->post('/api/app/v1/auth/entrar-convite', 'Api/AppV1/AppAuthController@entrarPeloConvite');
// Descoberta pública (código/QR) — rate limit no service.
$router->get('/api/app/v1/schools/resolve', 'Api/AppV1/AppEscolasController@resolverPublico');

// ---- Conta autenticada (Bearer global) -------------------------------------------------
$router->middleware('AppEducaAuthMiddleware', function ($router) {
    // Conta e LGPD
    $router->get('/api/app/v1/me', 'Api/AppV1/AppContaController@eu');
    $router->delete('/api/app/v1/me', 'Api/AppV1/AppContaController@excluir');
    $router->post('/api/app/v1/me/delete/cancel', 'Api/AppV1/AppContaController@cancelarExclusao');
    $router->post('/api/app/v1/me/logout-all', 'Api/AppV1/AppContaController@sairDeTodos');

    // Escolas e vínculos
    $router->get('/api/app/v1/vinculos', 'Api/AppV1/AppEscolasController@vinculos');
    $router->get('/api/app/v1/schools', 'Api/AppV1/AppEscolasController@vinculos');
    $router->get('/api/app/v1/schools/resolve-auth', 'Api/AppV1/AppEscolasController@resolver');
    $router->post('/api/app/v1/schools/link', 'Api/AppV1/AppEscolasController@vincular');
    $router->delete('/api/app/v1/vinculos/{id}', 'Api/AppV1/AppEscolasController@desvincular');
    $router->delete('/api/app/v1/schools/{id}', 'Api/AppV1/AppEscolasController@desvincular');
    $router->post('/api/app/v1/context/select', 'Api/AppV1/AppContextoController@selecionar');

    // Aparelhos e notificações (globais da conta; o app também chama via /escola/*)
    $router->put('/api/app/v1/devices/{deviceId}', 'Api/AppV1/AppDispositivosController@registrar');
    $router->delete('/api/app/v1/devices/{deviceId}', 'Api/AppV1/AppDispositivosController@remover');
    $router->get('/api/app/v1/notifications', 'Api/AppV1/AppNotificacoesController@listar');
    $router->post('/api/app/v1/notifications/{id}/read', 'Api/AppV1/AppNotificacoesController@marcarLida');
    $router->put('/api/app/v1/escola/devices/{deviceId}', 'Api/AppV1/AppDispositivosController@registrar');
    $router->delete('/api/app/v1/escola/devices/{deviceId}', 'Api/AppV1/AppDispositivosController@remover');
    $router->get('/api/app/v1/escola/notifications', 'Api/AppV1/AppNotificacoesController@listar');
    $router->post('/api/app/v1/escola/notifications/{id}/read', 'Api/AppV1/AppNotificacoesController@marcarLida');

    // ---- Escola ativa (Bearer global + X-Vinculo) --------------------------------------
    $router->middleware('AppEducaEscolaMiddleware', function ($router) {
        $router->get('/api/app/v1/escola/context', 'Api/AppV1/AppContextoController@contexto');
        $router->get('/api/app/v1/escola/features', 'Api/AppV1/AppContextoController@features');
        $router->get('/api/app/v1/escola/theme', 'Api/AppV1/AppContextoController@tema');
        $router->get('/api/app/v1/escola/students', 'Api/AppV1/AppContextoController@alunos');

        // Espelho do /api/v1 do white label (mesmos controllers e formatos), uma feature por bloco.
        // Cada aluno é validado pelo ParentStudentAccessPolicy dentro dos controllers.
        $base = '/api/app/v1/escola';
        $recurso = static function (string $feature, callable $rotas) use ($router): void {
            $router->middleware(AppEducaEscolaMiddleware::exigirFeature($feature), $rotas);
        };

        $router->get("$base/me", 'Api/V1/MobileParentController@me');
        $router->post("$base/me/photo", 'Api/V1/MobileParentController@updatePhoto');

        $recurso('inicio', function ($router) use ($base) {
            $router->get("$base/students/{id}/dashboard", 'Api/V1/MobileAcademicController@dashboard');
        });
        $recurso('provas', function ($router) use ($base) {
            $router->get("$base/students/{id}/exams", 'Api/V1/MobileAcademicController@exams');
            $router->get("$base/students/{id}/exam-events", 'Api/V1/MobileAcademicController@examEvents');
        });
        $recurso('boletim', function ($router) use ($base) {
            $router->get("$base/students/{id}/subject-performance", 'Api/V1/MobileAcademicController@subjectPerformance');
            $router->get("$base/students/{id}/report-card", 'Api/V1/MobileAcademicController@reportCard');
        });
        $recurso('exercicios', function ($router) use ($base) {
            $router->get("$base/students/{id}/exercises", 'Api/V1/MobileAcademicController@exercises');
        });
        $recurso('jornadas', function ($router) use ($base) {
            $router->get("$base/students/{id}/journeys", 'Api/V1/MobileAcademicController@journeys');
        });
        $recurso('redacoes', function ($router) use ($base) {
            $router->get("$base/students/{id}/writing-journeys", 'Api/V1/MobileAcademicController@writingJourneys');
            $router->get("$base/students/{id}/essays", 'Api/V1/MobileAcademicController@essays');
        });
        $recurso('planos_aula', function ($router) use ($base) {
            $router->get("$base/students/{id}/lesson-plans", 'Api/V1/MobileAcademicController@lessonPlans');
            $router->get("$base/students/{id}/lesson-plans/{planId}", 'Api/V1/MobileAcademicController@lessonPlan');
        });
        $recurso('frequencia', function ($router) use ($base) {
            $router->get("$base/students/{id}/absences", 'Api/V1/MobileAcademicController@absences');
            $router->get("$base/students/{id}/access-events", 'Api/V1/MobileAcademicController@accessEvents');
        });
        $recurso('ocorrencias', function ($router) use ($base) {
            $router->get("$base/students/{id}/occurrences", 'Api/V1/MobileAcademicController@occurrences');
        });
        $recurso('carteirinha', function ($router) use ($base) {
            $router->get("$base/students/{id}/student-card", 'Api/V1/MobileAcademicController@studentCard');
        });
        $recurso('arquivos', function ($router) use ($base) {
            $router->get("$base/students/{id}/class-files", 'Api/V1/MobileAcademicController@classFiles');
            $router->get("$base/students/{id}/class-files/attachments/{attachmentId}", 'Api/V1/MobileAcademicController@classFileAttachment');
            $router->get("$base/students/{id}/class-files/{fileId}", 'Api/V1/MobileAcademicController@classFile');
        });
        $recurso('financeiro', function ($router) use ($base) {
            $router->get("$base/students/{id}/finance", 'Api/V1/MobileFinanceController@student');
            $router->get("$base/students/{id}/finance/invoices/{source}/{invoiceId}/payment", 'Api/V1/MobileFinanceController@payment');
        });
        $recurso('documentos', function ($router) use ($base) {
            $router->get("$base/students/{id}/documents/{fileId}/file", 'Api/V1/MobileDocumentoController@download');
            $router->get("$base/students/{id}/documents", 'Api/V1/MobileDocumentoController@index');
            $router->post("$base/students/{id}/documents", 'Api/V1/MobileDocumentoController@upload');
            $router->post("$base/students/{id}/documents/health", 'Api/V1/MobileDocumentoController@saveHealth');
            $router->post("$base/students/{id}/documents/declarations/{declarationId}/accept", 'Api/V1/MobileDocumentoController@accept');
        });
        $recurso('comunicados', function ($router) use ($base) {
            $router->get("$base/students/{id}/notices", 'Api/V1/MobileAcademicController@notices');
            $router->get("$base/students/{id}/school-communications", 'Api/V1/MobileSchoolCommunicationController@index');
            $router->get("$base/students/{id}/school-communications/{communicationId}", 'Api/V1/MobileSchoolCommunicationController@show');
            $router->post("$base/students/{id}/school-communications/{communicationId}/read", 'Api/V1/MobileSchoolCommunicationController@read');
            $router->post("$base/students/{id}/school-communications/{communicationId}/replies", 'Api/V1/MobileSchoolCommunicationController@reply');
            $router->get("$base/students/{id}/calendar-events", 'Api/V1/MobileSchoolCommunicationController@calendar');
            $router->post("$base/students/{id}/calendar-events/{eventId}/read", 'Api/V1/MobileSchoolCommunicationController@calendarRead');
        });
        $recurso('fale_escola', function ($router) use ($base) {
            $router->get("$base/students/{id}/school-messages", 'Api/V1/MobileSchoolCommunicationController@messages');
            $router->post("$base/students/{id}/school-messages", 'Api/V1/MobileSchoolCommunicationController@sendMessage');
            $router->post("$base/students/{id}/school-messages/{mensagemId}/like", 'Api/V1/MobileSchoolCommunicationController@reactMessage');
        });
        $recurso('educaclub', function ($router) use ($base) {
            $router->get("$base/educaclub/feed", 'Api/V1/MobileEducaClubController@feed');
            $router->post("$base/educaclub/posts/{id}/reactions", 'Api/V1/MobileEducaClubController@reagir');
            $router->delete("$base/educaclub/posts/{id}/reactions", 'Api/V1/MobileEducaClubController@removerReacao');
            $router->get("$base/educaclub/posts/{id}/comments", 'Api/V1/MobileEducaClubController@comentarios');
            $router->post("$base/educaclub/posts/{id}/comments", 'Api/V1/MobileEducaClubController@comentar');
            $router->post("$base/educaclub/reports", 'Api/V1/MobileEducaClubController@denunciar');
            $router->get("$base/educaclub/stories", 'Api/V1/MobileEducaClubController@stories');
            $router->post("$base/educaclub/stories/{id}/view", 'Api/V1/MobileEducaClubController@verStory');
            $router->get("$base/educaclub/albums", 'Api/V1/MobileEducaClubController@albuns');
            $router->get("$base/educaclub/media/{id}", 'Modulos/educaclub/EducaClubMidiaController@api');
        });
    });
});
