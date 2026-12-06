<?php
$page_header_title = 'EducaConnect';
$page_header_subtitle = 'Etiquetas, respostas, horários, SLA e auditoria';
$page_header_icon = 'fa-solid fa-sliders';
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
$ec_nav = 'gestao';
include __DIR__ . '/_nav.php';
$dias = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];
$mapaHorario = [];
foreach ($horarios ?? [] as $h) {
    $mapaHorario[(int) $h['dia']] = $h;
}
?>
<div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    <section class="bg-white border border-gray-200 rounded-xl p-4">
        <h2 class="text-sm font-semibold text-gray-900 mb-3">Etiquetas</h2>
        <form method="post" action="<?= URL ?>/admin/educaconnect/gestao/etiqueta" class="flex gap-2 mb-3">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input name="nome" required maxlength="40" placeholder="Nome" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <input name="cor" type="color" value="#64748b" class="h-10 w-12 border border-gray-300 rounded-lg">
            <button class="px-3 py-2 bg-primary text-primary rounded-lg text-sm font-semibold">Salvar</button>
        </form>
        <ul class="space-y-2">
            <?php foreach ($etiquetas ?? [] as $item): ?>
                <li class="flex items-center justify-between text-sm">
                    <span class="inline-flex items-center gap-2"><span class="h-3 w-3 rounded-full" style="background:<?= htmlspecialchars((string) $item['cor']) ?>"></span><?= htmlspecialchars((string) $item['nome']) ?></span>
                    <form method="post" action="<?= URL ?>/admin/educaconnect/gestao/etiqueta/excluir">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                        <button class="text-xs text-red-600">Excluir</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <section class="bg-white border border-gray-200 rounded-xl p-4">
        <h2 class="text-sm font-semibold text-gray-900 mb-3">Respostas rápidas</h2>
        <form method="post" action="<?= URL ?>/admin/educaconnect/gestao/resposta" class="space-y-2 mb-3">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input name="atalho" required maxlength="32" placeholder="atalho (ex.: saudacao)" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <input name="titulo" required maxlength="80" placeholder="Título" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <textarea name="texto" required maxlength="4096" rows="3" placeholder="Texto enviado" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></textarea>
            <button class="px-3 py-2 bg-primary text-primary rounded-lg text-sm font-semibold">Salvar</button>
        </form>
        <ul class="space-y-2 text-sm">
            <?php foreach ($respostas ?? [] as $item): ?>
                <li class="flex justify-between gap-2"><span>/<span class="font-mono"><?= htmlspecialchars((string) $item['atalho']) ?></span> — <?= htmlspecialchars((string) $item['titulo']) ?></span>
                    <form method="post" action="<?= URL ?>/admin/educaconnect/gestao/resposta/excluir">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                        <button class="text-xs text-red-600">Excluir</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <section class="bg-white border border-gray-200 rounded-xl p-4">
        <h2 class="text-sm font-semibold text-gray-900 mb-3">Motivos de encerramento</h2>
        <form method="post" action="<?= URL ?>/admin/educaconnect/gestao/motivo" class="flex gap-2 mb-3">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input name="nome" required maxlength="80" placeholder="Motivo" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <button class="px-3 py-2 bg-primary text-primary rounded-lg text-sm font-semibold">Salvar</button>
        </form>
        <ul class="text-sm space-y-1"><?php foreach ($motivos ?? [] as $item): ?><li><?= htmlspecialchars((string) $item['nome']) ?></li><?php endforeach; ?></ul>
    </section>
    <section class="bg-white border border-gray-200 rounded-xl p-4">
        <h2 class="text-sm font-semibold text-gray-900 mb-3">SLA e distribuição</h2>
        <?php foreach ($departamentos ?? [] as $dep): ?>
            <form method="post" action="<?= URL ?>/admin/educaconnect/gestao/departamento" class="flex flex-wrap items-end gap-2 mb-3">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="departamento" value="<?= (int) $dep['id'] ?>">
                <div class="min-w-[8rem]"><p class="text-xs text-gray-500 mb-1"><?= htmlspecialchars((string) $dep['nome']) ?></p>
                    <input name="sla_minutos" type="number" min="0" placeholder="SLA min" value="<?= htmlspecialchars((string) ($dep['sla_minutos'] ?? '')) ?>" class="w-28 px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
                <select name="distribuicao" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="manual" <?= ($dep['distribuicao'] ?? '') === 'manual' ? 'selected' : '' ?>>Manual</option>
                    <option value="rodizio" <?= ($dep['distribuicao'] ?? '') === 'rodizio' ? 'selected' : '' ?>>Rodízio</option>
                </select>
                <button class="px-3 py-2 border border-gray-300 rounded-lg text-sm">Salvar</button>
            </form>
        <?php endforeach; ?>
    </section>
    <section class="bg-white border border-gray-200 rounded-xl p-4 xl:col-span-2">
        <h2 class="text-sm font-semibold text-gray-900 mb-3">Horário de atendimento</h2>
        <form method="post" action="<?= URL ?>/admin/educaconnect/gestao/horario" class="space-y-2">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <?php for ($dia = 0; $dia <= 6; $dia++):
                $h = $mapaHorario[$dia] ?? ['inicio' => '08:00:00', 'fim' => '18:00:00', 'ativo' => 1];
                ?>
                <div class="flex items-center gap-3 text-sm">
                    <label class="w-24"><input type="checkbox" name="ativo[<?= $dia ?>]" value="1" <?= !empty($h['ativo']) ? 'checked' : '' ?>> <?= $dias[$dia] ?></label>
                    <input type="time" name="inicio[<?= $dia ?>]" value="<?= htmlspecialchars(substr((string) $h['inicio'], 0, 5)) ?>" class="px-2 py-1 border border-gray-300 rounded-lg">
                    <input type="time" name="fim[<?= $dia ?>]" value="<?= htmlspecialchars(substr((string) $h['fim'], 0, 5)) ?>" class="px-2 py-1 border border-gray-300 rounded-lg">
                </div>
            <?php endfor; ?>
            <button class="mt-2 px-3 py-2 bg-primary text-primary rounded-lg text-sm font-semibold">Salvar horários</button>
        </form>
    </section>
    <section class="bg-white border border-gray-200 rounded-xl p-4 xl:col-span-2">
        <h2 class="text-sm font-semibold text-gray-900 mb-3">Auditoria recente</h2>
        <ul class="text-sm divide-y divide-gray-100">
            <?php foreach ($auditoria ?? [] as $item): ?>
                <li class="py-2 flex justify-between gap-3">
                    <span><?= htmlspecialchars((string) ($item['usuario'] ?? 'Sistema')) ?> · <?= htmlspecialchars((string) $item['acao']) ?> <?= htmlspecialchars((string) $item['detalhe']) ?></span>
                    <span class="text-gray-500 shrink-0"><?= htmlspecialchars((string) $item['criada_em']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
</div>
