<?php
use App\Modulos\EducaMail\Suporte\Catalogo;

$em_subtitulo = 'Mensagens enviadas pela escola. “Aceito” significa que o provedor recebeu; não confirma leitura.';
$em_acoes = $pode_exportar
    ? '<a href="' . htmlspecialchars(URL . '/admin/educamail/exportar' . ($filtros ? '?' . http_build_query($filtros) : ''), ENT_QUOTES, 'UTF-8') . '" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors"><i class="fa-solid fa-file-csv mr-2 text-gray-500"></i>Exportar CSV</a>'
    : '';
include dirname(__DIR__) . '/_cabecalho.php';
$em_rota = '/admin/educamail/historico';
?>
<div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
    <?php foreach (['accepted' => 'Aceitos', 'relayed' => 'Entregues ao servidor', 'deferred' => 'Adiados', 'bounced' => 'Bounces', 'dlq' => 'Falhas definitivas'] as $chave => $rotulo): ?>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500"><?= educamail_e($rotulo) ?><?= $chave !== 'dlq' ? ' (30 dias)' : '' ?></p>
            <p class="text-2xl font-bold text-gray-900 mt-1"><?= (int) ($resumo[$chave] ?? 0) ?></p>
        </div>
    <?php endforeach; ?>
</div>

<form method="get" action="<?= URL ?>/admin/educamail/historico" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 mb-6 grid grid-cols-1 md:grid-cols-6 gap-4 items-end">
    <div>
        <label class="<?= $emLabel ?>" for="f-estado">Situação</label>
        <select id="f-estado" name="estado" class="<?= $emCampo ?>">
            <option value="">Todas</option>
            <?php foreach (Catalogo::ESTADOS_MENSAGEM as $chave => $rotulo): ?>
                <option value="<?= $chave ?>" <?= ($filtros['estado'] ?? '') === $chave ? 'selected' : '' ?>><?= educamail_e($rotulo) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="<?= $emLabel ?>" for="f-categoria">Categoria</label>
        <select id="f-categoria" name="categoria" class="<?= $emCampo ?>">
            <option value="">Todas</option>
            <?php foreach (['critica' => 'Crítica', 'transacional' => 'Transacional', 'marketing' => 'Campanha'] as $chave => $rotulo): ?>
                <option value="<?= $chave ?>" <?= ($filtros['categoria'] ?? '') === $chave ? 'selected' : '' ?>><?= $rotulo ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="<?= $emLabel ?>" for="f-email">E-mail exato</label>
        <input id="f-email" type="email" name="email" class="<?= $emCampo ?>" value="<?= educamail_e($filtros['email'] ?? '') ?>">
    </div>
    <div>
        <label class="<?= $emLabel ?>" for="f-de">De</label>
        <input id="f-de" type="date" name="de" class="<?= $emCampo ?>" value="<?= educamail_e($filtros['de'] ?? '') ?>">
    </div>
    <div>
        <label class="<?= $emLabel ?>" for="f-ate">Até</label>
        <input id="f-ate" type="date" name="ate" class="<?= $emCampo ?>" value="<?= educamail_e($filtros['ate'] ?? '') ?>">
    </div>
    <div class="flex items-center gap-3">
        <label class="inline-flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="dlq" value="1" <?= !empty($filtros['dlq']) ? 'checked' : '' ?> class="h-4 w-4 rounded border-gray-300"> Só falhas definitivas</label>
    </div>
    <div class="md:col-span-6 flex justify-end gap-3">
        <a href="<?= URL ?>/admin/educamail/historico" class="<?= $emBotaoSecundario ?>">Limpar</a>
        <button type="submit" class="<?= $emBotao ?>"><i class="fa-solid fa-filter mr-2" aria-hidden="true"></i>Filtrar</button>
    </div>
</form>

<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">#</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Criada em</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Destinatário</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assunto</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Origem</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Situação</th>
                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
            </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
            <?php if (!$mensagens): ?>
                <tr><td colspan="7" class="px-6 py-12 text-center text-gray-500">
                    <i class="fa-solid fa-envelope text-4xl text-gray-300 mb-4" aria-hidden="true"></i>
                    <p>Nenhuma mensagem encontrada</p>
                    <?php if ($filtros): ?><a href="<?= URL ?>/admin/educamail/historico" class="text-blue-600 text-sm">Limpar filtros</a><?php endif; ?>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($mensagens as $m): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= (int) $m['id'] ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_data($m['criado_em']) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= educamail_e($m['email_mascarado']) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700 max-w-xs truncate"><?= educamail_e($m['assunto']) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_e($m['origem_modulo'] . ' · ' . (Catalogo::DEPARTAMENTOS[$m['departamento']] ?? $m['departamento'])) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm"><?= educamail_badge_mensagem($m['estado']) ?><?= (int) $m['na_dlq'] === 1 ? ' ' . educamail_badge('erro', 'DLQ') : '' ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-right">
                        <a href="<?= URL ?>/admin/educamail/historico/<?= (int) $m['id'] ?>" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-sm font-medium hover:bg-blue-100">Detalhes</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php include dirname(__DIR__) . '/_paginacao.php'; ?>
</div>
