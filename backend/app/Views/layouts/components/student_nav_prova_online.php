<?php
/**
 * Item do menu do aluno: só quando há prova online para fazer agora.
 * Espera $provasPendentesNavbar (lista) já carregada pelo layout.
 */
$provasPendentesNavbar = is_array($provasPendentesNavbar ?? null) ? $provasPendentesNavbar : [];
if ($provasPendentesNavbar === []) {
    return;
}
$qtdProvasPendentes = count($provasPendentesNavbar);
$uriProvas = (string) ($_SERVER['REQUEST_URI'] ?? '');
$provaOnlineAtiva = ($current_page ?? '') === 'provas' || strpos($uriProvas, '/aluno/provas') !== false;
?>
<a href="<?= URL ?>/aluno/provas" class="flex items-center px-4 py-3 <?= $provaOnlineAtiva ? 'text-white bg-white/20' : 'text-purple-100 hover:bg-white/20 hover:text-white' ?> rounded-xl transition-all duration-200 hover:scale-105">
    <svg class="w-6 h-6 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
    </svg>
    <span class="sidebar-text">Prova Online</span>
    <span class="sidebar-text ml-auto inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-amber-400 text-amber-950 text-xs font-bold"><?= (int) $qtdProvasPendentes ?></span>
</a>
