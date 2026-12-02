<?php
$navMatricula = (string) ($nav_matricula ?? ($current_page ?? ''));
$itensNavMatricula = [
    ['chave' => 'matricula_esteira', 'href' => '/admin/matricula/esteira', 'rotulo' => 'Esteira', 'icone' => 'fa-table-columns'],
    ['chave' => 'enrollment', 'href' => '/admin/enrollment', 'rotulo' => 'Matrícula', 'icone' => 'fa-file-signature'],
    ['chave' => 'enrollment_rematricula', 'href' => '/admin/enrollment/rematricula-lote', 'rotulo' => 'Rematrícula', 'icone' => 'fa-users'],
    ['chave' => 'enrollment_virada', 'href' => '/admin/enrollment/virada', 'rotulo' => 'Virada de ano', 'icone' => 'fa-arrow-right-arrow-left'],
    ['chave' => 'enrollment_score', 'href' => '/admin/enrollment/score', 'rotulo' => 'Score', 'icone' => 'fa-chart-line'],
    ['chave' => 'enrollment_config', 'href' => '/admin/enrollment/config', 'rotulo' => 'Configurações', 'icone' => 'fa-gear'],
];
foreach ($itensNavMatricula as $itemNav):
    $navAtivo = $navMatricula === $itemNav['chave'];
?>
<a href="<?= URL . $itemNav['href'] ?>" class="btn-secondary text-sm<?= $navAtivo ? ' ring-2 ring-primary' : '' ?>">
    <i class="fa-solid <?= $itemNav['icone'] ?> mr-1.5"></i> <?= htmlspecialchars($itemNav['rotulo'], ENT_QUOTES, 'UTF-8') ?>
</a>
<?php endforeach; ?>
