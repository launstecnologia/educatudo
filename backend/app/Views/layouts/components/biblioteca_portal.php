<?php
use App\Core\LayoutHelper;
use App\Modulos\Biblioteca\Models\BibliotecaModel;

$perfilBiblioteca = (string) ($_SESSION['user_type'] ?? '');
if (!in_array($perfilBiblioteca, ['aluno', 'professor'], true) || !LayoutHelper::isModuleEnabled('biblioteca')) {
    return;
}
$urlBiblioteca = URL . ($perfilBiblioteca === 'professor' ? '/professor/biblioteca' : '/biblioteca');
$atrasoBiblioteca = false;
try {
    require_once dirname(__DIR__, 3) . '/Modulos/biblioteca/Models/BibliotecaModel.php';
    $modeloBiblioteca = new BibliotecaModel();
    if ($modeloBiblioteca->esquemaPronto()) {
        $leitorMenu = $modeloBiblioteca->obterLeitorPorReferencia($perfilBiblioteca, (int) $_SESSION['user_id']);
        $atrasoBiblioteca = $leitorMenu && $modeloBiblioteca->temAtraso((int) $leitorMenu['id'], date('Y-m-d'));
    }
} catch (Throwable $erroBiblioteca) {
    error_log('Biblioteca: não foi possível consultar atrasos no menu.');
}
?>
<a href="<?= htmlspecialchars($urlBiblioteca, ENT_QUOTES, 'UTF-8') ?>" class="flex items-center px-4 py-3 text-white rounded-xl hover:bg-white/20 <?= ($current_page ?? '') === 'biblioteca' ? 'bg-white/20' : '' ?>">
    <svg class="w-6 h-6 mr-3 sidebar-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-width="2" stroke-linejoin="round" d="M12 6Q7 3 2 5v14q5-2 10 1 5-3 10-1V5q-5-2-10 1v14"/>
    </svg>
    <span class="sidebar-text">Biblioteca</span>
</a>
<?php if ($atrasoBiblioteca): ?>
<a href="<?= htmlspecialchars($urlBiblioteca . '/meus', ENT_QUOTES, 'UTF-8') ?>" class="block rounded-lg bg-red-100 text-red-900 px-3 py-2 text-sm font-semibold">
    Livro em atraso · Ver prazos
</a>
<?php endif; ?>
