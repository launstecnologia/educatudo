<?php
use App\Modulos\EducaMail\Services\ConfiguracaoMasterService;
use App\Modulos\EducaMail\Suporte\Catalogo;

$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$data = static fn($d) => $d ? date('d/m/Y H:i', strtotime((string) $d)) : '—';
$pill = static function (string $variante, string $rotulo) use ($h): string {
    $cores = ['ok' => 'bg-green-100 text-green-800', 'erro' => 'bg-red-100 text-red-800', 'aviso' => 'bg-amber-100 text-amber-800', 'info' => 'bg-blue-100 text-blue-800', 'neutro' => 'bg-slate-100 text-slate-700'];
    return '<span class="inline-flex px-2 py-0.5 text-xs font-semibold rounded-full ' . ($cores[$variante] ?? $cores['neutro']) . '">' . $h($rotulo) . '</span>';
};
$estadoPill = static fn(string $e) => $pill(match ($e) { 'ativo' => 'ok', 'pronto_teste' => 'info', 'pendente_dns', 'verificando' => 'aviso', 'erro', 'suspenso' => 'erro', default => 'neutro' }, Catalogo::ESTADOS_CONFIG[$e] ?? $e);
$testePill = static fn($ok) => $ok === null ? $pill('neutro', 'Não testado') : ((int) $ok === 1 ? $pill('ok', 'OK') : $pill('erro', 'Falhou'));
$token = '<input type="hidden" name="_token" value="' . $h($csrf_token ?? '') . '">';
$campo = 'w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white';
$label = 'block text-sm font-medium text-slate-700 mb-1';
$btn = 'inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 text-sm font-medium';
$btn2 = 'inline-flex items-center px-4 py-2 border border-slate-300 bg-white text-slate-700 rounded-lg hover:bg-slate-50 text-sm font-medium';
$card = 'bg-white rounded-xl shadow border border-slate-200 p-6';
$base = URL . '/master/integracoes/educamail';
$p = $provedor ?? [];
$abas = ['provedor' => 'Provedor OCI', 'dominios' => 'Domínios', 'escolas' => 'Escolas', 'monitoramento' => 'Consumo e fila', 'supressoes' => 'Supressões globais', 'auditoria' => 'Auditoria'];

$paginacao = static function (array $pag, array $params) use ($base): string {
    $total = (int) ($pag['total'] ?? 0);
    $pagina = (int) ($pag['page'] ?? 1);
    $paginas = (int) ($pag['total_pages'] ?? 1);
    if ($total === 0) {
        return '';
    }
    $html = '<div class="px-6 py-4 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2"><p class="text-sm text-slate-600">'
        . $total . ' registro(s)</p><div class="flex gap-1">';
    for ($i = max(1, $pagina - 2); $i <= min($paginas, $pagina + 2); $i++) {
        $url = $base . '?' . http_build_query($params + ['page' => $i]);
        $html .= '<a href="' . htmlspecialchars($url, ENT_QUOTES) . '" class="px-3 py-1.5 text-sm font-medium rounded-lg ' . ($i === $pagina ? 'bg-blue-600 text-white' : 'text-slate-700 bg-slate-100 hover:bg-slate-200') . '">' . $i . '</a>';
    }
    return $html . '</div></div>';
};
?>
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Integrações › EducaMail</h1>
        <p class="text-slate-600 mt-1 text-sm">OCI Email Delivery da plataforma: credenciais (cifradas, nunca exibidas), domínios, limites por escola, consumo, eventos de entrega e auditoria.</p>
    </div>

    <?php if (!empty($flash['mensagem'])): ?>
        <div role="status" class="rounded-lg px-4 py-3 text-sm <?= ($flash['status'] ?? '') === 'error' ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-green-50 text-green-800 border border-green-200' ?>"><?= $h($flash['mensagem']) ?></div>
    <?php endif; ?>

    <nav class="flex flex-wrap gap-2" aria-label="Seções do EducaMail">
        <?php foreach ($abas as $chave => $rotulo): ?>
            <a href="<?= $base ?>?aba=<?= $chave ?>" <?= $aba === $chave ? 'aria-current="page"' : '' ?>
               class="px-3 py-1.5 rounded-lg text-sm font-medium <?= $aba === $chave ? 'bg-blue-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' ?>"><?= $rotulo ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!empty($erro_tabela)): ?>
        <div class="bg-amber-50 border border-amber-200 text-amber-900 text-sm rounded-lg p-4"><?= $h($erro_tabela) ?></div>
    <?php elseif ($aba === 'provedor'): ?>
        <div class="<?= $card ?>">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <h2 class="text-lg font-semibold text-slate-900">Situação do provedor</h2>
                <?= $estadoPill((string) ($p['estado'] ?? 'nao_configurado')) ?>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                <div><p class="text-slate-500">API OCI (GetEmailConfiguration)</p><p class="mt-1"><?= $testePill($p['teste_api_ok'] ?? null) ?> <span class="text-slate-500"><?= $data($p['teste_api_em'] ?? null) ?></span></p><p class="text-slate-600 mt-1 break-words"><?= $h($p['teste_api_mensagem'] ?? '') ?></p></div>
                <div><p class="text-slate-500">SMTP OCI</p><p class="mt-1"><?= $testePill($p['teste_smtp_ok'] ?? null) ?> <span class="text-slate-500"><?= $data($p['teste_smtp_em'] ?? null) ?></span></p><p class="text-slate-600 mt-1 break-words"><?= $h($p['teste_smtp_mensagem'] ?? '') ?></p></div>
                <div><p class="text-slate-500">Envio de teste (institucional)</p><p class="mt-1"><?= $testePill($p['teste_envio_ok'] ?? null) ?> <span class="text-slate-500"><?= $data($p['teste_envio_em'] ?? null) ?></span></p><p class="text-slate-600 mt-1 break-words"><?= $h($p['teste_envio_mensagem'] ?? '') ?></p></div>
            </div>
            <p class="text-xs text-slate-500 mt-4">Endpoints obtidos da OCI: HTTP <code class="bg-slate-100 px-1 rounded"><?= $h($p['endpoint_http'] ?? '—') ?></code> · SMTP <code class="bg-slate-100 px-1 rounded"><?= $h($p['endpoint_smtp'] ?? '—') ?></code></p>
            <div class="flex flex-wrap gap-3 mt-4">
                <form method="post" action="<?= $base ?>/testar-api"><?= $token ?><button type="submit" class="<?= $btn2 ?>">Testar API</button></form>
                <form method="post" action="<?= $base ?>/testar-smtp"><?= $token ?><button type="submit" class="<?= $btn2 ?>">Testar SMTP</button></form>
                <form method="post" action="<?= $base ?>/testar-envio" class="flex gap-2"><?= $token ?>
                    <label class="sr-only" for="m-destino">Destino do teste</label>
                    <input id="m-destino" type="email" name="destino" required placeholder="destino controlado" class="<?= $campo ?> w-64">
                    <button type="submit" class="<?= $btn2 ?>">Enviar teste</button>
                </form>
            </div>
        </div>

        <form method="post" action="<?= $base ?>/provedor" class="<?= $card ?> space-y-4">
            <?= $token ?>
            <h2 class="text-lg font-semibold text-slate-900">Identidade OCI e políticas</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div><label class="<?= $label ?>" for="m-regiao">Região</label><input id="m-regiao" name="regiao" value="<?= $h($p['regiao'] ?? '') ?>" placeholder="sa-saopaulo-1" class="<?= $campo ?>"></div>
                <div><label class="<?= $label ?>" for="m-fp">Fingerprint da chave de API</label><input id="m-fp" name="fingerprint" value="<?= $h($p['fingerprint'] ?? '') ?>" placeholder="aa:bb:…" class="<?= $campo ?> font-mono"></div>
                <div><label class="<?= $label ?>" for="m-ten">OCID da tenancy</label><input id="m-ten" name="tenancy_ocid" value="<?= $h($p['tenancy_ocid'] ?? '') ?>" class="<?= $campo ?> font-mono"></div>
                <div><label class="<?= $label ?>" for="m-usr">OCID do usuário de API</label><input id="m-usr" name="usuario_ocid" value="<?= $h($p['usuario_ocid'] ?? '') ?>" class="<?= $campo ?> font-mono"></div>
                <div class="md:col-span-2"><label class="<?= $label ?>" for="m-comp">OCID do compartimento</label><input id="m-comp" name="compartimento_ocid" value="<?= $h($p['compartimento_ocid'] ?? '') ?>" class="<?= $campo ?> font-mono"></div>
                <div><label class="<?= $label ?>" for="m-modo">Envio pela plataforma</label>
                    <select id="m-modo" name="modo_envio" class="<?= $campo ?>">
                        <option value="https" <?= ($p['modo_envio'] ?? 'https') === 'https' ? 'selected' : '' ?>>HTTPS (SubmitEmail)</option>
                        <option value="smtp" <?= ($p['modo_envio'] ?? '') === 'smtp' ? 'selected' : '' ?>>SMTP OCI</option>
                    </select></div>
                <div><label class="<?= $label ?>" for="m-porta">Porta SMTP OCI</label>
                    <select id="m-porta" name="smtp_porta" class="<?= $campo ?>">
                        <option value="587" <?= (int) ($p['smtp_porta'] ?? 587) === 587 ? 'selected' : '' ?>>587 (STARTTLS)</option>
                        <option value="465" <?= (int) ($p['smtp_porta'] ?? 0) === 465 ? 'selected' : '' ?>>465 (TLS)</option>
                    </select></div>
                <div><label class="<?= $label ?>" for="m-dc">Domínio compartilhado (escolas sem DNS)</label><input id="m-dc" name="dominio_compartilhado" value="<?= $h($p['dominio_compartilhado'] ?? '') ?>" placeholder="mail.exemplo.com.br" class="<?= $campo ?>"></div>
                <div><label class="<?= $label ?>" for="m-dm">Domínio de marketing (opcional, separa reputação)</label><input id="m-dm" name="dominio_marketing" value="<?= $h($p['dominio_marketing'] ?? '') ?>" class="<?= $campo ?>"></div>
                <div><label class="<?= $label ?>" for="m-ri">Remetente institucional</label><input id="m-ri" type="email" name="remetente_institucional" value="<?= $h($p['remetente_institucional'] ?? '') ?>" placeholder="nao-responda@…" class="<?= $campo ?>"></div>
                <div><label class="<?= $label ?>" for="m-rin">Nome do remetente institucional</label><input id="m-rin" name="remetente_institucional_nome" value="<?= $h($p['remetente_institucional_nome'] ?? '') ?>" placeholder="EducaTudo" class="<?= $campo ?>"></div>
                <div><label class="<?= $label ?>" for="m-lm">Limite global por minuto</label><input id="m-lm" type="number" min="1" name="limite_global_minuto" value="<?= (int) ($p['limite_global_minuto'] ?? 600) ?>" class="<?= $campo ?>"></div>
                <div><label class="<?= $label ?>" for="m-ld">Limite global diário</label><input id="m-ld" type="number" min="1" name="limite_global_diario" value="<?= (int) ($p['limite_global_diario'] ?? 45000) ?>" class="<?= $campo ?>"></div>
                <div><label class="<?= $label ?>" for="m-rc">Reserva por minuto para críticos (%)</label><input id="m-rc" type="number" min="0" max="80" name="reserva_critica_percentual" value="<?= (int) ($p['reserva_critica_percentual'] ?? 20) ?>" class="<?= $campo ?>"></div>
                <div><label class="<?= $label ?>" for="m-ret">Retenção padrão de mensagens (dias)</label><input id="m-ret" type="number" min="30" max="3650" name="retencao_dias_padrao" value="<?= (int) ($p['retencao_dias_padrao'] ?? 180) ?>" class="<?= $campo ?>"></div>
            </div>
            <div class="space-y-2 text-sm text-slate-700">
                <label class="flex items-center gap-2"><input type="checkbox" name="institucional_para_master" value="1" <?= (int) ($p['institucional_para_master'] ?? 0) === 1 ? 'checked' : '' ?>> Usar o remetente institucional para o código de acesso do Master e o App Educa</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="return_path_habilitado" value="1" <?= (int) ($p['return_path_habilitado'] ?? 0) === 1 ? 'checked' : '' ?>> Criar return path (MAIL FROM personalizado) nos domínios</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="logs_habilitados" value="1" <?= (int) ($p['logs_habilitados'] ?? 0) === 1 ? 'checked' : '' ?>> Coletar eventos do OCI Logging (o log outbound precisa estar ativo em cada domínio)</label>
            </div>
            <p class="text-xs text-slate-500">Alterar região, OCIDs ou fingerprint invalida o teste da API: as escolas só usam a OCI depois de um novo teste com sucesso.</p>
            <button type="submit" class="<?= $btn ?>">Salvar</button>
        </form>

        <div class="<?= $card ?>">
            <h2 class="text-lg font-semibold text-slate-900 mb-1">Credenciais</h2>
            <p class="text-sm text-slate-600 mb-4">Cifradas com a chave do cofre do Master (MASTER_ENCRYPTION_KEY). Cada envio cria nova versão e revoga a anterior. Cadastre a senha da chave antes da chave protegida.</p>
            <div class="overflow-x-auto mb-4">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50"><tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Credencial</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Versão ativa</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Desde</th>
                        <th class="px-4 py-2"></th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-200">
                    <?php foreach (ConfiguracaoMasterService::CREDENCIAIS as $tipo => $rotulo): ?>
                        <?php $c = $credenciais[$tipo] ?? null; ?>
                        <tr>
                            <td class="px-4 py-2 text-slate-900"><?= $h($rotulo) ?></td>
                            <td class="px-4 py-2"><?= $c ? $pill('ok', $c['mascara']) : $pill('neutro', 'Não cadastrada') ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= $data($c['criado_em'] ?? null) ?></td>
                            <td class="px-4 py-2 text-right">
                                <?php if ($c): ?>
                                    <form method="post" action="<?= $base ?>/credencial/revogar" onsubmit="return confirm('Revogar esta credencial? Envios pela OCI param até nova credencial.');"><?= $token ?>
                                        <input type="hidden" name="tipo" value="<?= $h($tipo) ?>">
                                        <button type="submit" class="text-sm text-red-700 hover:underline">Revogar</button></form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <form method="post" action="<?= $base ?>/credencial" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end" autocomplete="off"><?= $token ?>
                <div><label class="<?= $label ?>" for="m-tipo">Tipo</label>
                    <select id="m-tipo" name="tipo" class="<?= $campo ?>">
                        <?php foreach (ConfiguracaoMasterService::CREDENCIAIS as $tipo => $rotulo): ?><option value="<?= $h($tipo) ?>"><?= $h($rotulo) ?></option><?php endforeach; ?>
                    </select></div>
                <div class="md:col-span-2"><label class="<?= $label ?>" for="m-valor">Valor (PEM completo para a chave)</label>
                    <textarea id="m-valor" name="valor" rows="3" required class="<?= $campo ?> font-mono" autocomplete="off" spellcheck="false"></textarea></div>
                <div><button type="submit" class="<?= $btn ?>">Salvar credencial</button></div>
            </form>
        </div>

        <div class="<?= $card ?>">
            <h2 class="text-lg font-semibold text-slate-900 mb-3">Últimos envios institucionais</h2>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50"><tr>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Quando</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Finalidade</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Situação</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Erro</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-200">
                <?php if (empty($institucionais)): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-500">Nenhum envio institucional.</td></tr><?php endif; ?>
                <?php foreach ($institucionais ?? [] as $i): ?>
                    <tr>
                        <td class="px-4 py-2 text-slate-600"><?= $data($i['criado_em']) ?></td>
                        <td class="px-4 py-2 text-slate-900"><?= $h($i['finalidade']) ?></td>
                        <td class="px-4 py-2"><?= $pill(in_array($i['estado'], ['accepted', 'relayed'], true) ? 'ok' : ($i['estado'] === 'unknown' ? 'info' : 'erro'), Catalogo::ESTADOS_MENSAGEM[$i['estado']] ?? $i['estado']) ?></td>
                        <td class="px-4 py-2 text-slate-600 break-words"><?= $h($i['erro_sanitizado'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php elseif ($aba === 'dominios'): ?>
        <form method="post" action="<?= $base ?>/dominios" class="<?= $card ?> grid grid-cols-1 md:grid-cols-4 gap-4 items-end"><?= $token ?>
            <div class="md:col-span-2"><label class="<?= $label ?>" for="m-dom">Domínio da plataforma</label><input id="m-dom" name="dominio" required placeholder="mail.exemplo.com.br" class="<?= $campo ?>"></div>
            <div><label class="<?= $label ?>" for="m-fin">Finalidade</label>
                <select id="m-fin" name="finalidade" class="<?= $campo ?>"><option value="transacional">Transacional</option><option value="marketing">Marketing</option></select></div>
            <div><button type="submit" class="<?= $btn ?>">Registrar na OCI</button></div>
            <p class="md:col-span-4 text-xs text-slate-500">Domínios próprios das escolas são cadastrados pela escola em Configurações › Integrações › E-mail e aparecem aqui para acompanhamento.</p>
        </form>
        <div class="bg-white rounded-xl shadow border border-slate-200 overflow-hidden">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50"><tr>
                    <th class="px-4 py-3 text-left text-xs font-medium text-slate-500 uppercase">Domínio</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-slate-500 uppercase">Conta</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-slate-500 uppercase">Situação</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-slate-500 uppercase">SPF / DKIM / DMARC</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-slate-500 uppercase">OCI</th>
                    <th class="px-4 py-3"></th>
                </tr></thead>
                <tbody class="divide-y divide-slate-200">
                <?php if (empty($dominios)): ?><tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">Nenhum domínio registrado.</td></tr><?php endif; ?>
                <?php foreach ($dominios ?? [] as $d): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 text-slate-900 font-medium"><?= $h($d['dominio']) ?><p class="text-xs text-slate-500 font-normal"><?= $h($d['finalidade']) ?></p></td>
                        <td class="px-4 py-3 text-slate-700"><?= $d['escola_id'] ? $h($d['escola'] ?? ('Escola #' . $d['escola_id'])) : 'Plataforma' ?></td>
                        <td class="px-4 py-3"><?= $estadoPill((string) $d['estado']) ?></td>
                        <td class="px-4 py-3"><?= $pill($d['spf_ok'] ? 'ok' : 'aviso', 'SPF') ?> <?= $pill($d['dkim_ok'] ? 'ok' : 'aviso', 'DKIM') ?> <?= $pill($d['dmarc_ok'] ? 'ok' : 'neutro', 'DMARC') ?></td>
                        <td class="px-4 py-3 text-slate-600 text-xs"><?= $h(($d['oci_estado_dominio'] ?? '—') . ' / ' . ($d['oci_estado_dkim'] ?? '—')) ?></td>
                        <td class="px-4 py-3 text-right"><a href="<?= $base ?>/dominios/<?= (int) $d['id'] ?>" class="inline-flex px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-sm font-medium hover:bg-blue-100">Detalhes</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?= $paginacao($pagination ?? [], ['aba' => 'dominios']) ?>
        </div>

    <?php elseif ($aba === 'escolas'): ?>
        <form method="get" action="<?= $base ?>" class="flex gap-2">
            <input type="hidden" name="aba" value="escolas">
            <label class="sr-only" for="m-busca">Buscar escola</label>
            <input id="m-busca" name="busca" value="<?= $h($busca ?? '') ?>" placeholder="Buscar por nome ou slug" class="<?= $campo ?> max-w-sm">
            <button type="submit" class="<?= $btn2 ?>">Buscar</button>
        </form>
        <div class="space-y-4">
            <?php if (empty($escolas)): ?><div class="<?= $card ?> text-center text-slate-500">Nenhuma escola encontrada.</div><?php endif; ?>
            <?php foreach ($escolas ?? [] as $e): ?>
                <?php $eid = (int) $e['id']; ?>
                <details class="bg-white rounded-xl shadow border border-slate-200">
                    <summary class="px-6 py-4 flex flex-wrap items-center justify-between gap-3 cursor-pointer">
                        <span class="font-medium text-slate-900"><?= $h($e['nome']) ?> <span class="text-xs text-slate-500">#<?= $eid ?></span></span>
                        <span class="flex flex-wrap items-center gap-2 text-sm">
                            <?= (int) $e['habilitado'] === 1 ? $pill('ok', 'Habilitada') : $pill('neutro', 'Não habilitada') ?>
                            <?= (int) $e['suspenso'] === 1 ? $pill('erro', 'Suspensa') : '' ?>
                            <?= $estadoPill((string) ($e['estado'] ?? 'nao_configurado')) ?>
                            <span class="text-slate-600"><?= $h(Catalogo::MODALIDADES[$e['modalidade'] ?? ''] ?? '—') ?> · hoje: <?= (int) $e['enviados_hoje'] ?></span>
                        </span>
                    </summary>
                    <div class="px-6 pb-6 border-t border-slate-100 pt-4 space-y-4">
                        <form method="post" action="<?= $base ?>/escolas/<?= $eid ?>" class="grid grid-cols-1 md:grid-cols-4 gap-4"><?= $token ?>
                            <label class="md:col-span-4 flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="habilitado" value="1" <?= (int) $e['habilitado'] === 1 ? 'checked' : '' ?>> Liberar o EducaMail para esta escola</label>
                            <div><label class="<?= $label ?>" for="lt-<?= $eid ?>">Transacionais / dia</label><input id="lt-<?= $eid ?>" type="number" min="0" name="limite_diario_transacional" value="<?= (int) ($e['limite_diario_transacional'] ?? 2000) ?>" class="<?= $campo ?>"></div>
                            <div><label class="<?= $label ?>" for="lc-<?= $eid ?>">Críticos / dia</label><input id="lc-<?= $eid ?>" type="number" min="0" name="limite_diario_critico" value="<?= (int) ($e['limite_diario_critico'] ?? 2000) ?>" class="<?= $campo ?>"></div>
                            <div><label class="<?= $label ?>" for="lm-<?= $eid ?>">Campanhas / dia</label><input id="lm-<?= $eid ?>" type="number" min="0" name="limite_diario_marketing" value="<?= (int) ($e['limite_diario_marketing'] ?? 1000) ?>" class="<?= $campo ?>"></div>
                            <div><label class="<?= $label ?>" for="lp-<?= $eid ?>">Por minuto</label><input id="lp-<?= $eid ?>" type="number" min="1" name="limite_por_minuto" value="<?= (int) ($e['limite_por_minuto'] ?? 60) ?>" class="<?= $campo ?>"></div>
                            <div><label class="<?= $label ?>" for="pp-<?= $eid ?>">Peso na fila (1–10)</label><input id="pp-<?= $eid ?>" type="number" min="1" max="10" name="peso_prioridade" value="<?= (int) ($e['peso_prioridade'] ?? 1) ?>" class="<?= $campo ?>"></div>
                            <div><label class="<?= $label ?>" for="rd-<?= $eid ?>">Retenção (dias, vazio = padrão)</label><input id="rd-<?= $eid ?>" type="number" min="30" max="3650" name="retencao_dias" value="<?= $h($e['retencao_dias'] ?? '') ?>" class="<?= $campo ?>"></div>
                            <label class="md:col-span-2 flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="permite_fallback_critico" value="1" <?= (int) ($e['permite_fallback_critico'] ?? 1) === 1 ? 'checked' : '' ?>> Críticos usam o remetente institucional se a escola estiver suspensa ou sem configuração ativa</label>
                            <div class="md:col-span-4"><button type="submit" class="<?= $btn ?>">Salvar escola</button></div>
                        </form>
                        <?php if ((int) $e['suspenso'] === 1): ?>
                            <form method="post" action="<?= $base ?>/escolas/<?= $eid ?>/reativar" class="flex items-center gap-3"><?= $token ?>
                                <p class="text-sm text-red-700">Suspensa: <?= $h($e['motivo_suspensao']) ?></p>
                                <button type="submit" class="<?= $btn2 ?>">Reativar envio</button></form>
                        <?php else: ?>
                            <form method="post" action="<?= $base ?>/escolas/<?= $eid ?>/suspender" class="flex flex-wrap items-end gap-3" onsubmit="return confirm('Suspender o envio desta escola? Mensagens ficam adiadas na fila.');"><?= $token ?>
                                <div class="flex-1 min-w-[16rem]"><label class="<?= $label ?>" for="sm-<?= $eid ?>">Motivo da suspensão</label><input id="sm-<?= $eid ?>" name="motivo" required maxlength="255" class="<?= $campo ?>"></div>
                                <button type="submit" class="inline-flex items-center px-4 py-2 border border-red-200 bg-white text-red-700 rounded-lg hover:bg-red-50 text-sm font-medium">Suspender</button></form>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endforeach; ?>
            <div class="bg-white rounded-xl shadow border border-slate-200"><?= $paginacao($pagination ?? [], ['aba' => 'escolas', 'busca' => $busca ?? '']) ?></div>
        </div>

    <?php elseif ($aba === 'monitoramento'): ?>
        <?php $cons = $consumo; ?>
        <form method="get" action="<?= $base ?>" class="flex items-end gap-2"><input type="hidden" name="aba" value="monitoramento">
            <div><label class="<?= $label ?>" for="m-dia">Dia</label><input id="m-dia" type="date" name="dia" value="<?= $h($dia) ?>" class="<?= $campo ?>"></div>
            <button type="submit" class="<?= $btn2 ?>">Ver</button>
        </form>
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
            <div class="<?= $card ?>"><p class="text-xs text-slate-500">Reservas globais no dia</p><p class="text-2xl font-bold text-slate-900"><?= (int) $cons['global']['reservados'] ?> <span class="text-sm font-normal text-slate-500">/ <?= (int) ($p['limite_global_diario'] ?? 0) ?></span></p></div>
            <div class="<?= $card ?>"><p class="text-xs text-slate-500">Neste minuto (global)</p><p class="text-2xl font-bold text-slate-900"><?= (int) $cons['minuto_atual'] ?> <span class="text-sm font-normal text-slate-500">/ <?= (int) ($p['limite_global_minuto'] ?? 0) ?></span></p></div>
            <?php foreach (['critica' => 'Críticos', 'transacional' => 'Transacionais', 'marketing' => 'Campanhas'] as $cat => $rot): ?>
                <div class="<?= $card ?>"><p class="text-xs text-slate-500"><?= $rot ?> aceitos / falhas</p><p class="text-2xl font-bold text-slate-900"><?= (int) ($cons['categorias'][$cat]['aceitos'] ?? 0) ?> <span class="text-sm font-normal text-red-600">/ <?= (int) ($cons['categorias'][$cat]['falhas'] ?? 0) ?></span></p></div>
            <?php endforeach; ?>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl shadow border border-slate-200 overflow-hidden">
                <h2 class="px-4 py-3 text-sm font-semibold text-slate-900 border-b border-slate-200 bg-slate-50">Fila por escola habilitada (agora)</h2>
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead><tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Escola</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Na fila / adiadas / incertas</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">DLQ</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Mais antiga</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-200">
                    <?php if (empty($filas)): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-500">Nenhuma escola habilitada.</td></tr><?php endif; ?>
                    <?php foreach ($filas ?? [] as $f): ?>
                        <tr>
                            <td class="px-4 py-2 text-slate-900"><?= $h($f['nome']) ?></td>
                            <?php if ($f['erro']): ?>
                                <td colspan="3" class="px-4 py-2 text-amber-700"><?= $h($f['erro']) ?></td>
                            <?php else: ?>
                                <td class="px-4 py-2 text-slate-700"><?= (int) (($f['estados']['queued'] ?? 0) + ($f['estados']['processing'] ?? 0)) ?> / <?= (int) ($f['estados']['deferred'] ?? 0) ?> / <?= (int) ($f['estados']['unknown'] ?? 0) ?></td>
                                <td class="px-4 py-2"><?= $f['dlq'] ? $pill('erro', (string) $f['dlq']) : '0' ?></td>
                                <td class="px-4 py-2 text-slate-600"><?= $data($f['mais_antiga']) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="bg-white rounded-xl shadow border border-slate-200 overflow-hidden">
                <h2 class="px-4 py-3 text-sm font-semibold text-slate-900 border-b border-slate-200 bg-slate-50">Escolas que mais enviaram no dia</h2>
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead><tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Escola</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Aceitos</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Falhas</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-200">
                    <?php if (empty($cons['escolas'])): ?><tr><td colspan="3" class="px-4 py-6 text-center text-slate-500">Sem envios no dia.</td></tr><?php endif; ?>
                    <?php foreach ($cons['escolas'] as $e): ?>
                        <tr><td class="px-4 py-2 text-slate-900"><?= $h($e['nome']) ?></td><td class="px-4 py-2"><?= (int) $e['aceitos'] ?></td><td class="px-4 py-2 text-red-700"><?= (int) $e['falhas'] ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="px-4 py-3 border-t border-slate-200 text-xs text-slate-500">
                    <?php foreach ($checkpoints ?? [] as $c): ?>
                        <p>Coleta <?= $h($c['fonte']) ?>: até <?= $data($c['ate']) ?>, última execução <?= $data($c['ultima_execucao_em']) ?> <?= $c['ultima_execucao_ok'] === null ? '' : ((int) $c['ultima_execucao_ok'] === 1 ? $pill('ok', 'OK') : $pill('erro', 'Falha')) ?> <?= $h($c['mensagem'] ?? '') ?></p>
                    <?php endforeach; ?>
                    <?php if (empty($checkpoints)): ?><p>A coleta do OCI Logging ainda não rodou (cron educamail_reconciliar.php).</p><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow border border-slate-200 overflow-hidden">
            <form method="get" action="<?= $base ?>" class="px-4 py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-end gap-3">
                <input type="hidden" name="aba" value="monitoramento"><input type="hidden" name="dia" value="<?= $h($dia) ?>">
                <h2 class="text-sm font-semibold text-slate-900 mr-auto">Eventos de entrega (OCI Logging)</h2>
                <div><label class="<?= $label ?>" for="e-acao">Ação</label>
                    <select id="e-acao" name="acao" class="<?= $campo ?>"><option value="">Todas</option>
                        <?php foreach (['accept', 'relay', 'bounce', 'complaint', 'suppress', 'unsubscribe', 'open', 'click'] as $a): ?><option value="<?= $a ?>" <?= ($filtros['acao'] ?? '') === $a ? 'selected' : '' ?>><?= $a ?></option><?php endforeach; ?>
                    </select></div>
                <div><label class="<?= $label ?>" for="e-conc">Conciliado</label>
                    <select id="e-conc" name="conciliado" class="<?= $campo ?>"><option value="">Todos</option><option value="1" <?= ($filtros['conciliado'] ?? '') === '1' ? 'selected' : '' ?>>Sim</option><option value="0" <?= ($filtros['conciliado'] ?? '') === '0' ? 'selected' : '' ?>>Não</option></select></div>
                <button type="submit" class="<?= $btn2 ?>">Filtrar</button>
            </form>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead><tr>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Quando</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Ação</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Escola / mensagem</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Detalhe</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Conciliado</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-200">
                <?php if (empty($eventos)): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Nenhum evento coletado.</td></tr><?php endif; ?>
                <?php foreach ($eventos ?? [] as $ev): ?>
                    <tr>
                        <td class="px-4 py-2 text-slate-600 whitespace-nowrap"><?= $data($ev['ocorrido_em']) ?></td>
                        <td class="px-4 py-2"><?= $pill(in_array($ev['acao'], ['bounce', 'complaint'], true) ? 'erro' : ($ev['acao'] === 'relay' ? 'ok' : 'neutro'), $ev['acao'] . ($ev['tipo_erro'] ? ' (' . $ev['tipo_erro'] . ')' : '')) ?></td>
                        <td class="px-4 py-2 text-slate-700"><?= $ev['escola_id'] === null ? 'Não identificado' : ((int) $ev['escola_id'] === 0 ? 'Institucional' : $h($ev['escola'] ?? '#' . $ev['escola_id'])) ?><?= $ev['mensagem_id'] ? ' · #' . (int) $ev['mensagem_id'] : '' ?></td>
                        <td class="px-4 py-2 text-slate-600 break-words max-w-md"><?= $h($ev['detalhe'] ?? '') ?></td>
                        <td class="px-4 py-2"><?= (int) $ev['conciliado'] === 1 ? $pill('ok', 'Sim') : $pill('aviso', 'Não') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?= $paginacao($pagination ?? [], ['aba' => 'monitoramento', 'dia' => $dia] + ($filtros ?? [])) ?>
        </div>

    <?php elseif ($aba === 'supressoes'): ?>
        <form method="get" action="<?= $base ?>" class="flex gap-2"><input type="hidden" name="aba" value="supressoes">
            <label class="sr-only" for="s-busca">E-mail exato</label>
            <input id="s-busca" type="email" name="email" value="<?= $h($busca ?? '') ?>" placeholder="Buscar e-mail exato" class="<?= $campo ?> max-w-sm">
            <button type="submit" class="<?= $btn2 ?>">Buscar</button>
        </form>
        <div class="bg-white rounded-xl shadow border border-slate-200 overflow-hidden">
            <p class="px-4 py-3 text-xs text-slate-500 border-b border-slate-200">A supressão da OCI vale para toda a conta. Bounces permanentes e reclamações de qualquer escola entram aqui. Remover uma supressão vinda da OCI também a remove na conta OCI.</p>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50"><tr>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">E-mail</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Motivo</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Origem</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Desde</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody class="divide-y divide-slate-200">
                <?php if (empty($supressoes)): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Nenhuma supressão global.</td></tr><?php endif; ?>
                <?php foreach ($supressoes ?? [] as $s): ?>
                    <tr>
                        <td class="px-4 py-2 text-slate-900"><?= $h($s['email_mascarado']) ?></td>
                        <td class="px-4 py-2"><?= $pill(in_array($s['motivo'], ['hard_bounce', 'reclamacao'], true) ? 'erro' : 'aviso', $s['motivo']) ?></td>
                        <td class="px-4 py-2 text-slate-600"><?= $h($s['origem']) ?><?= $s['escola'] ? ' · ' . $h($s['escola']) : '' ?></td>
                        <td class="px-4 py-2 text-slate-600"><?= $data($s['criado_em']) ?></td>
                        <td class="px-4 py-2 text-right">
                            <form method="post" action="<?= $base ?>/supressoes/<?= (int) $s['id'] ?>/excluir" onsubmit="return confirm('Remover esta supressão global? O endereço voltará a receber e-mails de todas as escolas.');"><?= $token ?>
                                <button type="submit" class="text-sm text-red-700 hover:underline">Remover</button></form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?= $paginacao($pagination ?? [], ['aba' => 'supressoes', 'email' => $busca ?? '']) ?>
        </div>

    <?php elseif ($aba === 'auditoria'): ?>
        <div class="bg-white rounded-xl shadow border border-slate-200 overflow-hidden">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50"><tr>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Quando</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Quem</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Ação</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Escola</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Detalhe</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-200">
                <?php if (empty($registros)): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Nenhum registro.</td></tr><?php endif; ?>
                <?php foreach ($registros ?? [] as $r): ?>
                    <tr>
                        <td class="px-4 py-2 text-slate-600 whitespace-nowrap"><?= $data($r['criado_em']) ?></td>
                        <td class="px-4 py-2 text-slate-900"><?= $h($r['ator']) ?></td>
                        <td class="px-4 py-2 text-slate-700"><?= $h(str_replace('_', ' ', $r['acao'])) ?></td>
                        <td class="px-4 py-2 text-slate-700"><?= $h($r['escola'] ?? '—') ?></td>
                        <td class="px-4 py-2 text-slate-600 break-words max-w-md"><?= $h($r['detalhe'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?= $paginacao($pagination ?? [], ['aba' => 'auditoria']) ?>
        </div>
    <?php endif; ?>
</div>
