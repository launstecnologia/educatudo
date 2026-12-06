<?php
use App\Modulos\EducaMail\Suporte\Catalogo;

$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$data = static fn($v) => $v ? date('d/m/Y H:i', strtotime((string) $v)) : '—';
$pill = static function (string $variante, string $rotulo) use ($h): string {
    $cores = ['ok' => 'bg-green-100 text-green-800', 'erro' => 'bg-red-100 text-red-800', 'aviso' => 'bg-amber-100 text-amber-800', 'neutro' => 'bg-slate-100 text-slate-700'];
    return '<span class="inline-flex px-2 py-0.5 text-xs font-semibold rounded-full ' . ($cores[$variante] ?? $cores['neutro']) . '">' . $h($rotulo) . '</span>';
};
$token = '<input type="hidden" name="_token" value="' . $h($csrf_token ?? '') . '">';
$btn2 = 'inline-flex items-center px-4 py-2 border border-slate-300 bg-white text-slate-700 rounded-lg hover:bg-slate-50 text-sm font-medium';
$base = URL . '/master/integracoes/educamail';
$d = $dominio;
$id = (int) $d['id'];
?>
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900"><?= $h($d['dominio']) ?></h1>
            <p class="text-slate-600 mt-1 text-sm"><?= $escola ? 'Domínio próprio da escola ' . $h($escola) : 'Domínio da plataforma' ?> · <?= $h($d['finalidade']) ?> · <?= $h(Catalogo::ESTADOS_CONFIG[$d['estado']] ?? $d['estado']) ?></p>
        </div>
        <a href="<?= $base ?>?aba=dominios" class="text-slate-600 hover:text-slate-900">← Voltar</a>
    </div>

    <?php if (!empty($flash['mensagem'])): ?>
        <div role="status" class="rounded-lg px-4 py-3 text-sm <?= ($flash['status'] ?? '') === 'error' ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-green-50 text-green-800 border border-green-200' ?>"><?= $h($flash['mensagem']) ?></div>
    <?php endif; ?>

    <div class="bg-white rounded-xl shadow border border-slate-200 p-6 space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-sm">
            <div><p class="text-slate-500">Domínio na OCI</p><p class="mt-1"><?= $h($d['oci_estado_dominio'] ?? 'não criado') ?></p></div>
            <div><p class="text-slate-500">DKIM (seletor <?= $h($d['dkim_seletor'] ?? '—') ?>)</p><p class="mt-1"><?= $h($d['oci_estado_dkim'] ?? 'não criado') ?></p></div>
            <div><p class="text-slate-500">Última verificação</p><p class="mt-1"><?= $data($d['ultima_verificacao_em']) ?></p></div>
            <div><p class="text-slate-500">Próxima verificação automática</p><p class="mt-1"><?= $data($d['proxima_verificacao_em']) ?></p></div>
        </div>
        <?php if ($d['erro_sanitizado']): ?><p class="text-sm text-red-700"><?= $h($d['erro_sanitizado']) ?></p><?php endif; ?>
        <div class="flex flex-wrap gap-3">
            <form method="post" action="<?= $base ?>/dominios/<?= $id ?>/provisionar"><?= $token ?><button type="submit" class="<?= $btn2 ?>">Provisionar novamente na OCI</button></form>
            <form method="post" action="<?= $base ?>/dominios/<?= $id ?>/verificar"><?= $token ?><button type="submit" class="<?= $btn2 ?>">Verificar DNS e OCI</button></form>
            <?php if ($d['escola_id'] === null && $d['estado'] === 'pronto_teste'): ?>
                <form method="post" action="<?= $base ?>/dominios/<?= $id ?>/ativar" onsubmit="return confirm('Ativar o domínio da plataforma? Escolas no modo compartilhado passam a poder usá-lo.');"><?= $token ?>
                    <button type="submit" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 text-sm font-medium">Ativar domínio</button></form>
            <?php endif; ?>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow border border-slate-200 overflow-hidden">
        <h2 class="px-4 py-3 text-sm font-semibold text-slate-900 border-b border-slate-200 bg-slate-50">Registros DNS a publicar</h2>
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead><tr>
                <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Finalidade</th>
                <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Tipo</th>
                <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Nome</th>
                <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Valor</th>
                <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Encontrado</th>
            </tr></thead>
            <tbody class="divide-y divide-slate-200">
            <?php if (!$registros): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Ainda não gerados (provisione na OCI).</td></tr><?php endif; ?>
            <?php foreach ($registros as $r): ?>
                <tr class="align-top">
                    <td class="px-4 py-2 uppercase text-slate-900"><?= $h(str_replace('_', ' ', $r['finalidade'])) ?></td>
                    <td class="px-4 py-2 text-slate-700"><?= $h($r['tipo']) ?></td>
                    <td class="px-4 py-2 font-mono text-xs break-all"><?= $h($r['nome']) ?></td>
                    <td class="px-4 py-2 font-mono text-xs break-all"><?= $h($r['valor']) ?></td>
                    <td class="px-4 py-2"><?= (int) $r['verificado'] === 1 ? $pill('ok', 'Sim') : $pill($r['finalidade'] === 'dmarc' ? 'neutro' : 'aviso', 'Não') ?>
                        <?php if ($r['valor_encontrado']): ?><p class="text-xs text-slate-500 mt-1 font-mono break-all"><?= $h($r['valor_encontrado']) ?></p><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-xl shadow border border-slate-200 overflow-hidden">
        <h2 class="px-4 py-3 text-sm font-semibold text-slate-900 border-b border-slate-200 bg-slate-50">Remetentes aprovados (approved senders)</h2>
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead><tr>
                <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">E-mail</th>
                <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Estado na OCI</th>
                <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Atualizado</th>
            </tr></thead>
            <tbody class="divide-y divide-slate-200">
            <?php if (!$remetentes): ?><tr><td colspan="3" class="px-4 py-6 text-center text-slate-500">Nenhum remetente aprovado neste domínio.</td></tr><?php endif; ?>
            <?php foreach ($remetentes as $r): ?>
                <tr>
                    <td class="px-4 py-2 text-slate-900"><?= $h($r['email']) ?></td>
                    <td class="px-4 py-2"><?= $pill(($r['oci_estado'] ?? '') === 'ACTIVE' ? 'ok' : (in_array($r['oci_estado'] ?? '', ['FAILED', 'NEEDS_ATTENTION'], true) ? 'erro' : 'aviso'), $r['oci_estado'] ?? 'pendente') ?>
                        <?php if ($r['erro_sanitizado']): ?><p class="text-xs text-red-700 mt-1"><?= $h($r['erro_sanitizado']) ?></p><?php endif; ?></td>
                    <td class="px-4 py-2 text-slate-600"><?= $data($r['atualizado_em']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($d['escola_id'] === null): ?>
            <form method="post" action="<?= $base ?>/dominios/<?= $id ?>/remetente" class="px-4 py-3 border-t border-slate-200 flex flex-wrap items-end gap-3"><?= $token ?>
                <div class="flex-1 min-w-[16rem]"><label class="block text-sm font-medium text-slate-700 mb-1" for="r-email">Aprovar remetente (ex.: remetente institucional)</label>
                    <input id="r-email" type="email" name="email" required placeholder="nao-responda@<?= $h($d['dominio']) ?>" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm"></div>
                <button type="submit" class="<?= $btn2 ?>">Aprovar na OCI</button>
            </form>
        <?php endif; ?>
    </div>
</div>
