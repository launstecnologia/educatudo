<?php
/**
 * API mobile v1.
 *
 * Estas rotas ficam isoladas da API legada em /api para permitir evolução do
 * contrato sem alterar os consumidores existentes.
 */

$router->get('/api/v1/status', 'Api/V1/ApiStatusController@index');

// Rotas do totem de reconhecimento facial (dispositivos físicos)
$router->post('/api/v1/facial-devices/pair',                          'Api/V1/FacialDeviceApiController@pair');
$router->get('/api/v1/facial-device/me',                              'Api/V1/FacialDeviceApiController@me');
$router->post('/api/v1/facial-device/logout',                         'Api/V1/FacialDeviceApiController@logout');
$router->get('/api/v1/facial-device/classes',                         'Api/V1/FacialDeviceApiController@classes');
$router->get('/api/v1/facial-device/students',                        'Api/V1/FacialDeviceApiController@students');
$router->get('/api/v1/facial-device/students/{id}',                   'Api/V1/FacialDeviceApiController@student');
$router->post('/api/v1/facial-device/students/{id}/face-samples',     'Api/V1/FacialDeviceApiController@registerSample');
$router->post('/api/v1/facial-device/students/{id}/face-status',      'Api/V1/FacialDeviceApiController@syncFaceStatus');
$router->post('/api/v1/facial-device/students/{id}/samples',          'Api/V1/FacialDeviceApiController@registerSample');
$router->post('/api/v1/facial-device/alunos/{id}/amostras',           'Api/V1/FacialDeviceApiController@registerSample');
$router->post('/api/v1/facial-device/alunos/{id}/face-samples',       'Api/V1/FacialDeviceApiController@registerSample');
$router->delete('/api/v1/facial-device/students/{id}/face-profile',   'Api/V1/FacialDeviceApiController@deleteProfile');
$router->post('/api/v1/facial-device/recognize',                      'Api/V1/FacialDeviceApiController@recognize');
$router->post('/api/v1/facial-device/attendance',                     'Api/V1/FacialDeviceApiController@attendance');
$router->get('/api/v1/facial-device/events',                          'Api/V1/FacialDeviceApiController@events');

$router->post('/api/v1/auth/login', 'Api/V1/MobileAuthController@login');
$router->post('/api/v1/auth/refresh', 'Api/V1/MobileAuthController@refresh');

$router->post('/api/autenticacao/entrar', 'Api/V1/MobileAuthController@login');
$router->post('/api/autenticacao/renovar', 'Api/V1/MobileAuthController@refresh');

$router->middleware('MobileApiAuth', function ($router) {
    $router->get('/api/v1/me', 'Api/V1/MobileParentController@me');
    $router->post('/api/v1/me/photo', 'Api/V1/MobileParentController@updatePhoto');
    $router->get('/api/v1/students', 'Api/V1/MobileParentController@students');
    $router->get('/api/v1/students/{id}/dashboard', 'Api/V1/MobileAcademicController@dashboard');
    $router->get('/api/v1/students/{id}/exams', 'Api/V1/MobileAcademicController@exams');
    $router->get('/api/v1/students/{id}/exam-events', 'Api/V1/MobileAcademicController@examEvents');
    $router->get('/api/v1/students/{id}/subject-performance', 'Api/V1/MobileAcademicController@subjectPerformance');
    $router->get('/api/v1/students/{id}/exercises', 'Api/V1/MobileAcademicController@exercises');
    $router->get('/api/v1/students/{id}/journeys', 'Api/V1/MobileAcademicController@journeys');
    $router->get('/api/v1/students/{id}/lesson-plans', 'Api/V1/MobileAcademicController@lessonPlans');
    $router->get('/api/v1/students/{id}/lesson-plans/{planId}', 'Api/V1/MobileAcademicController@lessonPlan');
    $router->get('/api/v1/students/{id}/writing-journeys', 'Api/V1/MobileAcademicController@writingJourneys');
    $router->get('/api/v1/students/{id}/essays', 'Api/V1/MobileAcademicController@essays');
    $router->get('/api/v1/students/{id}/notices', 'Api/V1/MobileAcademicController@notices');
    $router->get('/api/v1/students/{id}/class-files', 'Api/V1/MobileAcademicController@classFiles');
    $router->get('/api/v1/students/{id}/class-files/attachments/{attachmentId}', 'Api/V1/MobileAcademicController@classFileAttachment');
    $router->get('/api/v1/students/{id}/class-files/{fileId}', 'Api/V1/MobileAcademicController@classFile');
    $router->get('/api/v1/students/{id}/report-card', 'Api/V1/MobileAcademicController@reportCard');
    $router->get('/api/v1/students/{id}/occurrences', 'Api/V1/MobileAcademicController@occurrences');
    $router->get('/api/v1/students/{id}/student-card', 'Api/V1/MobileAcademicController@studentCard');
    $router->get('/api/v1/students/{id}/absences', 'Api/V1/MobileAcademicController@absences');
    $router->get('/api/v1/students/{id}/access-events', 'Api/V1/MobileAcademicController@accessEvents');
    $router->get('/api/v1/students/{id}/finance', 'Api/V1/MobileFinanceController@student');
    $router->get('/api/v1/students/{id}/finance/invoices/{source}/{invoiceId}/payment', 'Api/V1/MobileFinanceController@payment');
    $router->get('/api/v1/students/{id}/school-messages', 'Api/V1/MobileSchoolCommunicationController@messages');
    $router->post('/api/v1/students/{id}/school-messages', 'Api/V1/MobileSchoolCommunicationController@sendMessage');
    $router->post('/api/v1/students/{id}/school-messages/{mensagemId}/like', 'Api/V1/MobileSchoolCommunicationController@reactMessage');
    $router->get('/api/v1/students/{id}/school-communications', 'Api/V1/MobileSchoolCommunicationController@index');
    $router->get('/api/v1/students/{id}/school-communications/{communicationId}', 'Api/V1/MobileSchoolCommunicationController@show');
    $router->post('/api/v1/students/{id}/school-communications/{communicationId}/read', 'Api/V1/MobileSchoolCommunicationController@read');
    $router->post('/api/v1/students/{id}/school-communications/{communicationId}/replies', 'Api/V1/MobileSchoolCommunicationController@reply');
    $router->get('/api/v1/students/{id}/documents/{fileId}/file', 'Api/V1/MobileDocumentoController@download');
    $router->get('/api/v1/students/{id}/documents', 'Api/V1/MobileDocumentoController@index');
    $router->post('/api/v1/students/{id}/documents', 'Api/V1/MobileDocumentoController@upload');
    $router->post('/api/v1/students/{id}/documents/health', 'Api/V1/MobileDocumentoController@saveHealth');
    $router->post('/api/v1/students/{id}/documents/declarations/{declarationId}/accept', 'Api/V1/MobileDocumentoController@accept');
    $router->get('/api/v1/students/{id}/calendar-events', 'Api/V1/MobileSchoolCommunicationController@calendar');
    $router->post('/api/v1/students/{id}/calendar-events/{eventId}/read', 'Api/V1/MobileSchoolCommunicationController@calendarRead');
    $router->get('/api/v1/notifications', 'Api/V1/MobileNotificationController@index');
    $router->post('/api/v1/notifications/{id}/read', 'Api/V1/MobileNotificationController@read');
    $router->post('/api/v1/auth/logout', 'Api/V1/MobileAuthController@logout');
    $router->put('/api/v1/devices/{deviceId}', 'Api/V1/MobileDeviceController@upsert');
    $router->delete('/api/v1/devices/{deviceId}', 'Api/V1/MobileDeviceController@delete');

    $router->post('/api/autenticacao/sair', 'Api/V1/MobileAuthController@logout');
    $router->get('/api/eu', 'Api/V1/MobileParentController@me');
    $router->post('/api/eu/foto', 'Api/V1/MobileParentController@updatePhoto');
    $router->get('/api/alunos', 'Api/V1/MobileParentController@students');
    $router->get('/api/alunos/{id}/painel', 'Api/V1/MobileAcademicController@dashboard');
    $router->get('/api/alunos/{id}/provas', 'Api/V1/MobileAcademicController@exams');
    $router->get('/api/alunos/{id}/eventos-de-prova', 'Api/V1/MobileAcademicController@examEvents');
    $router->get('/api/alunos/{id}/desempenho', 'Api/V1/MobileAcademicController@subjectPerformance');
    $router->get('/api/alunos/{id}/exercicios', 'Api/V1/MobileAcademicController@exercises');
    $router->get('/api/alunos/{id}/jornadas', 'Api/V1/MobileAcademicController@journeys');
    $router->get('/api/alunos/{id}/planos-de-aula', 'Api/V1/MobileAcademicController@lessonPlans');
    $router->get('/api/alunos/{id}/planos-de-aula/{planId}', 'Api/V1/MobileAcademicController@lessonPlan');
    $router->get('/api/alunos/{id}/jornadas-de-redacao', 'Api/V1/MobileAcademicController@writingJourneys');
    $router->get('/api/alunos/{id}/redacoes', 'Api/V1/MobileAcademicController@essays');
    $router->get('/api/alunos/{id}/avisos', 'Api/V1/MobileAcademicController@notices');
    $router->get('/api/alunos/{id}/arquivos-turma', 'Api/V1/MobileAcademicController@classFiles');
    $router->get('/api/alunos/{id}/arquivos-turma/anexos/{attachmentId}', 'Api/V1/MobileAcademicController@classFileAttachment');
    $router->get('/api/alunos/{id}/arquivos-turma/{fileId}', 'Api/V1/MobileAcademicController@classFile');
    $router->get('/api/alunos/{id}/boletim', 'Api/V1/MobileAcademicController@reportCard');
    $router->get('/api/alunos/{id}/ocorrencias', 'Api/V1/MobileAcademicController@occurrences');
    $router->get('/api/alunos/{id}/carteirinha', 'Api/V1/MobileAcademicController@studentCard');
    $router->get('/api/alunos/{id}/faltas', 'Api/V1/MobileAcademicController@absences');
    $router->get('/api/alunos/{id}/acessos', 'Api/V1/MobileAcademicController@accessEvents');
    $router->get('/api/alunos/{id}/financeiro', 'Api/V1/MobileFinanceController@student');
    $router->get('/api/alunos/{id}/financeiro/faturas/{origem}/{faturaId}/pagamento', 'Api/V1/MobileFinanceController@pagamento');
    $router->get('/api/alunos/{id}/fale-com-a-escola', 'Api/V1/MobileSchoolCommunicationController@messages');
    $router->post('/api/alunos/{id}/fale-com-a-escola', 'Api/V1/MobileSchoolCommunicationController@sendMessage');
    $router->post('/api/alunos/{id}/fale-com-a-escola/{mensagemId}/curtir', 'Api/V1/MobileSchoolCommunicationController@reactMessage');
    $router->get('/api/alunos/{id}/comunicados', 'Api/V1/MobileSchoolCommunicationController@index');
    $router->get('/api/alunos/{id}/comunicados/{communicationId}', 'Api/V1/MobileSchoolCommunicationController@show');
    $router->post('/api/alunos/{id}/comunicados/{communicationId}/lido', 'Api/V1/MobileSchoolCommunicationController@read');
    $router->post('/api/alunos/{id}/comunicados/{communicationId}/respostas', 'Api/V1/MobileSchoolCommunicationController@reply');
    $router->get('/api/alunos/{id}/documentos/{arquivoId}/arquivo', 'Api/V1/MobileDocumentoController@download');
    $router->get('/api/alunos/{id}/documentos', 'Api/V1/MobileDocumentoController@index');
    $router->post('/api/alunos/{id}/documentos', 'Api/V1/MobileDocumentoController@upload');
    $router->post('/api/alunos/{id}/documentos/ficha-saude', 'Api/V1/MobileDocumentoController@saveHealth');
    $router->post('/api/alunos/{id}/documentos/declaracoes/{declarationId}/aceite', 'Api/V1/MobileDocumentoController@accept');
    $router->get('/api/alunos/{id}/calendario', 'Api/V1/MobileSchoolCommunicationController@calendar');
    $router->post('/api/alunos/{id}/calendario/{eventId}/lido', 'Api/V1/MobileSchoolCommunicationController@calendarRead');
    $router->get('/api/v1/educaclub/feed', 'Api/V1/MobileEducaClubController@feed');
    $router->post('/api/v1/educaclub/posts/{id}/reactions', 'Api/V1/MobileEducaClubController@reagir');
    $router->delete('/api/v1/educaclub/posts/{id}/reactions', 'Api/V1/MobileEducaClubController@removerReacao');
    $router->get('/api/v1/educaclub/posts/{id}/comments', 'Api/V1/MobileEducaClubController@comentarios');
    $router->post('/api/v1/educaclub/posts/{id}/comments', 'Api/V1/MobileEducaClubController@comentar');
    $router->post('/api/v1/educaclub/reports', 'Api/V1/MobileEducaClubController@denunciar');
    $router->get('/api/v1/educaclub/stories', 'Api/V1/MobileEducaClubController@stories');
    $router->post('/api/v1/educaclub/stories/{id}/view', 'Api/V1/MobileEducaClubController@verStory');
    $router->get('/api/v1/educaclub/albums', 'Api/V1/MobileEducaClubController@albuns');
    $router->get('/api/v1/educaclub/media/{id}', 'Modulos/educaclub/EducaClubMidiaController@api');
    $router->get('/api/educaclub/feed', 'Api/V1/MobileEducaClubController@feed');
    $router->get('/api/educaclub/midia/{id}', 'Modulos/educaclub/EducaClubMidiaController@api');
    $router->get('/api/notificacoes', 'Api/V1/MobileNotificationController@index');
    $router->post('/api/notificacoes/{id}/lida', 'Api/V1/MobileNotificationController@read');
});
