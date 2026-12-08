<?php
$schemaPronto = !empty($schema_pronto);
$config = is_array($config ?? null) ? $config : [];
$integracoes = is_array($integracoes ?? null) ? $integracoes : [];
$identificadores = is_array($identificadores ?? null) ? $identificadores : [];
$csrf = (string) ($csrf_token ?? '');
$tokenGerado = (string) ($token_gerado ?? '');
$provedorGerado = (string) ($provedor_gerado ?? '');
$nomeGerado = (string) ($nome_gerado ?? '');
$webhookUrl = (string) ($webhook_url ?? '');
$webhookInfokings = $webhookUrl !== '' ? $webhookUrl . '/infokings' : '';
$exemploPassagem = <<<'JSON'
[
  {
    "id_evento": "ik-625324",
    "codigo_aluno": "20250123",
    "operacao": "ENTRADA",
    "data_hora": "2026-11-30T07:12:45-03:00",
    "local": "Portaria principal",
    "forma": "facial"
  }
]
JSON;
$rotulosProvedor = [
    'generico' => 'Genérico',
    'infokings' => 'InfoKings (IKAcesso)',
    'intelbras' => 'Intelbras',
    'control_id' => 'Control iD',
    'henry' => 'Henry',
    'facial_educatudo' => 'Facial EducaTudo',
];
$page_header_title = 'Configurar presença';
$page_header_subtitle = 'Tolerância, corte sem entrada, catraca e crachás. O consolidado do boletim só muda se você ligar a soma a partir do diário.';
ob_start(); ?>
<a href="<?= URL ?>/admin/presenca" class="text-gray-600 hover:text-gray-900">← Voltar</a>
<?php $page_header_actions = ob_get_clean();
include __DIR__ . '/../../../../Views/admin/_partials/page_header_list.php'; ?>

<?php if (!empty($flash_message)): ?>
    <div class="mb-6 p-4 rounded-lg border <?= ($flash_type ?? '') === 'error' ? 'bg-red-50 border-red-200 text-red-800' : 'bg-green-50 border-green-200 text-green-800' ?>">
        <?= htmlspecialchars((string) $flash_message, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<?php if (!$schemaPronto): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-6">
        Rode a migration <code class="text-sm">2026_08_22_gestao_presenca.sql</code> no painel Master.
    </div>
<?php else: ?>

<div class="bg-white rounded-xl shadow-lg p-6 mb-8 w-full">
    <h3 class="text-lg font-semibold text-gray-900 mb-4">Regras da escola</h3>
    <form method="POST" action="<?= URL ?>/admin/presenca/config">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Tolerância de atraso (minutos)</label>
                <input type="number" min="0" max="180" name="tolerancia_atraso_min"
                       value="<?= (int) ($config['tolerancia_atraso_min'] ?? 10) ?>"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Corte sem entrada (minutos após a 1ª aula)</label>
                <input type="number" min="0" max="240" name="minutos_corte_sem_entrada"
                       value="<?= (int) ($config['minutos_corte_sem_entrada'] ?? 30) ?>"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Data de corte do boletim</label>
                <input type="date" name="data_corte" value="<?= htmlspecialchars((string) ($config['data_corte'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                <p class="text-xs text-gray-500 mt-1">Faltas anteriores a esta data não são recalculadas.</p>
            </div>
        </div>
        <div class="space-y-3 mb-6">
            <label class="inline-flex items-center gap-2 text-sm text-gray-800">
                <input type="checkbox" name="criar_aula_rascunho" value="1" class="rounded border-gray-300"
                       <?= !empty($config['criar_aula_rascunho']) ? 'checked' : '' ?>>
                Criar aula em rascunho na grade se o professor ainda não abriu a chamada
            </label>
            <label class="inline-flex items-center gap-2 text-sm text-gray-800">
                <input type="checkbox" name="consolidar_boletim" value="1" class="rounded border-gray-300"
                       <?= !empty($config['consolidar_boletim']) ? 'checked' : '' ?>>
                Recalcular o total em “Só Faltas” (eventos com origem Diário)
            </label>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="btn-primary-custom px-5 py-2.5 rounded-lg font-semibold">Salvar regras</button>
        </div>
    </form>
</div>

<div class="bg-white rounded-xl shadow-lg p-6 mb-8 w-full">
    <h3 class="text-lg font-semibold text-gray-900 mb-1">Integração da catraca</h3>
    <p class="text-sm text-gray-500 mb-4">A catraca chama o EducaTudo. Entrada e saída atualizam a chamada do dia. Quem não entra até o corte depois da primeira aula fica com falta. InfoKings é o primeiro fornecedor; outro usa o mesmo contrato no endereço genérico.</p>

    <div class="mb-6 rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700 space-y-4">
        <div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="font-semibold text-gray-900">Credencial</p>
                <div class="flex flex-wrap gap-2">
                    <a href="<?= URL ?>/admin/presenca/config/postman" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-800 hover:bg-gray-50">
                        <i class="fa-solid fa-download text-gray-500"></i> Collection do Postman
                    </a>
                    <a href="<?= URL ?>/admin/presenca/config/postman?tipo=ambiente" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-800 hover:bg-gray-50">
                        <i class="fa-solid fa-download text-gray-500"></i> Environment
                    </a>
                    <form method="post" action="<?= URL ?>/admin/presenca/config/postman" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="tipo" value="hml">
                        <button type="submit" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-800 hover:bg-gray-50">
                            <i class="fa-solid fa-download text-gray-500"></i> Collection HML
                        </button>
                    </form>
                    <form method="post" action="<?= URL ?>/admin/presenca/config/postman" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="tipo" value="hml-ambiente">
                        <button type="submit" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-800 hover:bg-gray-50">
                            <i class="fa-solid fa-download text-gray-500"></i> Environment HML
                        </button>
                    </form>
                    <a href="<?= URL ?>/admin/presenca/config/guia" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-800 hover:bg-gray-50">
                        <i class="fa-solid fa-file-pdf text-gray-500"></i> Guia em PDF
                    </a>
                </div>
            </div>
            <p class="mt-1">Um token por integração, no header <code>Authorization: Bearer</code> ou <code>X-API-Key</code>. O valor só aparece ao criar a integração ou em <strong>Gerar novo token</strong>. O token anterior deixa de valer. No Postman, importe a collection e o environment e cole o token na variável <code>token</code>. O guia em PDF traz o contrato com os endereços desta escola e pode ser enviado à InfoKings. O token não entra no arquivo.</p>
            <p class="mt-1">A collection HML e o environment HML já saem com o token da integração <strong>InfoKings HML</strong>. A primeira baixa cria essa integração nesta escola. Importe os dois, selecione o environment e, no request <strong>Passagem</strong>, preencha a variável <code>codigo_aluno</code> com a matrícula escolar de quem passou. Cada envio é uma pessoa só. Baixar de novo em outro login gera um token novo e o arquivo anterior deixa de autenticar.</p>
            <?php if ($tokenGerado !== ''): ?>
                <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 text-amber-950 p-3 space-y-2">
                    <p class="font-semibold">Token<?= $nomeGerado !== '' ? ' de ' . htmlspecialchars($nomeGerado, ENT_QUOTES, 'UTF-8') : '' ?><?= $provedorGerado !== '' ? ' · ' . htmlspecialchars($rotulosProvedor[$provedorGerado] ?? $provedorGerado, ENT_QUOTES, 'UTF-8') : '' ?> — copie agora</p>
                    <code class="block break-all text-sm bg-white border border-amber-200 rounded-lg px-3 py-2"><?= htmlspecialchars($tokenGerado, ENT_QUOTES, 'UTF-8') ?></code>
                    <p class="text-xs uppercase tracking-wide text-amber-800">Headers prontos</p>
                    <code class="block break-all text-sm bg-white border border-amber-200 rounded-lg px-3 py-2">Authorization: Bearer <?= htmlspecialchars($tokenGerado, ENT_QUOTES, 'UTF-8') ?></code>
                    <code class="block break-all text-sm bg-white border border-amber-200 rounded-lg px-3 py-2">X-API-Key: <?= htmlspecialchars($tokenGerado, ENT_QUOTES, 'UTF-8') ?></code>
                </div>
            <?php else: ?>
                <code class="mt-2 block break-all text-sm bg-white border border-gray-200 rounded-lg px-3 py-2">Authorization: Bearer &lt;token da integração&gt;</code>
                <code class="mt-2 block break-all text-sm bg-white border border-gray-200 rounded-lg px-3 py-2">X-API-Key: &lt;token da integração&gt;</code>
            <?php endif; ?>
        </div>

        <div class="overflow-x-auto border border-gray-200 rounded-lg bg-white">
            <table class="min-w-full text-sm divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Uso</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Método</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Endereço</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">O que vai no corpo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr>
                        <td class="px-3 py-2 font-medium text-gray-900">Passagens InfoKings</td>
                        <td class="px-3 py-2">POST</td>
                        <td class="px-3 py-2"><code class="break-all"><?= htmlspecialchars($webhookInfokings, ENT_QUOTES, 'UTF-8') ?></code></td>
                        <td class="px-3 py-2">Lista JSON, até 500. <code>id_evento</code>, <code>codigo_aluno</code>, <code>operacao</code> (ENTRADA ou SAIDA), <code>data_hora</code>. Opcionais: <code>local</code>, <code>forma</code> (cartao, facial, manual).</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2 font-medium text-gray-900">Alunos</td>
                        <td class="px-3 py-2">GET</td>
                        <td class="px-3 py-2"><code class="break-all"><?= htmlspecialchars($webhookInfokings . '/alunos', ENT_QUOTES, 'UTF-8') ?></code></td>
                        <td class="px-3 py-2"><code>pagina</code>, <code>por_pagina</code> (máx. 200), <code>alterados_desde</code> (ISO-8601). Devolve codigo, nome, situacao, turma, nascimento e cartão. Sem CPF nem foto.</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2 font-medium text-gray-900">Turmas</td>
                        <td class="px-3 py-2">GET</td>
                        <td class="px-3 py-2"><code class="break-all"><?= htmlspecialchars($webhookInfokings . '/turmas', ENT_QUOTES, 'UTF-8') ?></code></td>
                        <td class="px-3 py-2">Mesma paginação. Devolve codigo, nome, turno, periodo_letivo, situacao.</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2 font-medium text-gray-900">Responsáveis</td>
                        <td class="px-3 py-2">GET</td>
                        <td class="px-3 py-2"><code class="break-all"><?= htmlspecialchars($webhookInfokings . '/responsaveis', ENT_QUOTES, 'UTF-8') ?></code></td>
                        <td class="px-3 py-2">Mesma paginação. Devolve codigo, nome, situacao, telefone, alunos vinculados e tipo_autorizacao retirada.</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2 font-medium text-gray-900">Passagens de outro fornecedor</td>
                        <td class="px-3 py-2">POST</td>
                        <td class="px-3 py-2"><code class="break-all"><?= htmlspecialchars($webhookUrl, ENT_QUOTES, 'UTF-8') ?></code></td>
                        <td class="px-3 py-2">Um evento ou lista. Aceita <code>id_evento</code> ou <code>id_externo</code>, <code>operacao</code> ou <code>tipo</code> (entrada/saida), e o identificador (RA, código ou crachá).</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2 font-medium text-gray-900">Cadastros de outro fornecedor</td>
                        <td class="px-3 py-2">GET</td>
                        <td class="px-3 py-2"><code class="break-all"><?= htmlspecialchars($webhookUrl . '/alunos', ENT_QUOTES, 'UTF-8') ?></code></td>
                        <td class="px-3 py-2">Também <code>/turmas</code> e <code>/responsaveis</code> nesse prefixo, ou <code>/api/webhooks/presenca/{provedor}/…</code> com o mesmo token.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div>
            <p class="font-semibold text-gray-900">Exemplo de passagem</p>
            <pre class="mt-2 overflow-x-auto rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs text-gray-800"><?= htmlspecialchars($exemploPassagem, ENT_QUOTES, 'UTF-8') ?></pre>
        </div>

        <ul class="list-disc pl-5 space-y-1">
            <li><code>codigo_aluno</code> é a matrícula escolar (campo código do aluno). No InfoKings esse é o padrão. A lista traz só aluno ativo com matrícula cadastrada, e o total é a quantidade dessa lista.</li>
            <li>O mesmo <code>id_evento</code> não grava a passagem de novo. Resposta 200: aceito, duplicado ou aluno não encontrado (fica gravado). 400: dado inválido ou lote acima de 500. 401: token errado. 500: a catraca pode reenviar.</li>
            <li>A falta de quem não passou na catraca depende do cron <code>presenca_corte.php</code> (a cada 15 min, no horário escolar) e do corte configurado acima. Entrada depois do corte recalcula o dia.</li>
        </ul>
    </div>
    <form method="POST" action="<?= URL ?>/admin/presenca/integracoes" class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">Nome</label>
            <input type="text" name="nome" required class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="Catraca portaria">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">Provedor</label>
            <select name="provedor" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                <option value="generico">Genérico</option>
                <option value="infokings">InfoKings (IKAcesso)</option>
                <option value="intelbras">Intelbras</option>
                <option value="control_id">Control iD</option>
                <option value="henry">Henry</option>
                <option value="facial_educatudo">Facial EducaTudo</option>
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">Modo</label>
            <select name="modo" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                <option value="webhook">Webhook (fornecedor chama o EducaTudo)</option>
                <option value="polling">Polling (reservado — use webhook no v1)</option>
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">Identificador padrão</label>
            <select name="mapeamento_identificador" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                <option value="codigo_aluno" selected>Código do aluno (matrícula)</option>
                <option value="ra">RA</option>
                <option value="cartao">Crachá (tabela de identificadores)</option>
                <option value="aluno_id">ID interno do aluno</option>
            </select>
        </div>
        <div class="md:col-span-2 flex justify-end">
            <button type="submit" class="btn-primary-custom px-5 py-2.5 rounded-lg font-semibold">Criar integração</button>
        </div>
    </form>
    <div class="overflow-x-auto border border-gray-200 rounded-lg">
        <table class="min-w-full text-sm divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nome</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Provedor</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase">Ação</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if ($integracoes === []): ?>
                    <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Nenhuma integração ainda.</td></tr>
                <?php else: ?>
                    <?php foreach ($integracoes as $int): ?>
                        <tr>
                            <?php
                                $provedorInt = (string) $int['provedor'];
                                $urlInt = ($provedorInt === '' || $provedorInt === 'generico')
                                    ? $webhookUrl
                                    : $webhookUrl . '/' . rawurlencode($provedorInt);
                            ?>
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-900"><?= htmlspecialchars((string) $int['nome'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="mt-1 text-xs text-gray-500 break-all">POST <?= htmlspecialchars($urlInt, ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="text-xs text-gray-500 break-all">GET <?= htmlspecialchars($urlInt . '/alunos', ENT_QUOTES, 'UTF-8') ?>, /turmas, /responsaveis</div>
                            </td>
                            <td class="px-4 py-3 text-gray-600"><?= htmlspecialchars($rotulosProvedor[(string) $int['provedor']] ?? (string) $int['provedor'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold <?= !empty($int['ativo']) ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' ?>">
                                    <?= !empty($int['ativo']) ? 'Ativa' : 'Inativa' ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <?php ob_start(); ?>
                                <form method="POST" action="<?= URL ?>/admin/presenca/integracoes/token" data-csp-confirm="Gerar um token novo? O token atual deixa de valer.">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="id" value="<?= (int) $int['id'] ?>">
                                    <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fa-solid fa-key text-gray-400 w-4 text-center"></i>
                                        Gerar novo token
                                    </button>
                                </form>
                                <form method="POST" action="<?= URL ?>/admin/presenca/integracoes/ativo">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="id" value="<?= (int) $int['id'] ?>">
                                    <input type="hidden" name="ativo" value="<?= !empty($int['ativo']) ? '0' : '1' ?>">
                                    <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fa-solid fa-power-off text-gray-400 w-4 text-center"></i>
                                        <?= !empty($int['ativo']) ? 'Desativar' : 'Ativar' ?>
                                    </button>
                                </form>
                                <?php $row_actions_dropdown_items = ob_get_clean(); ?>
                                <?php $row_actions_dropdown_id = 'int-actions-' . (int) $int['id']; ?>
                                <?php include __DIR__ . '/../../../../Views/admin/_partials/row_actions_dropdown.php'; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="bg-white rounded-xl shadow-lg p-6 w-full">
    <h3 class="text-lg font-semibold text-gray-900 mb-1">Crachás / identificadores</h3>
    <p class="text-sm text-gray-500 mb-6">Quando a catraca não envia RA, vincule o número do cartão ao aluno.</p>
    <form method="POST" action="<?= URL ?>/admin/presenca/identificadores" class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6" id="form-identificador">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="aluno_id" id="ident_aluno_id" value="">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">Aluno</label>
            <div class="relative">
                <input type="text" id="ident_aluno_search" autocomplete="off"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="Nome ou RA">
                <div id="ident_aluno_drop" class="hidden absolute z-20 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-y-auto"></div>
            </div>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">Tipo</label>
            <select name="tipo" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                <option value="cartao">Crachá / cartão</option>
                <option value="externo">ID externo</option>
                <option value="ra">RA (cópia)</option>
                <option value="codigo_aluno">Código do aluno</option>
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">Valor</label>
            <input type="text" name="valor" required maxlength="80" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div class="flex items-end justify-end">
            <button type="submit" class="btn-primary-custom px-5 py-2.5 rounded-lg font-semibold">Vincular</button>
        </div>
    </form>
    <div class="overflow-x-auto border border-gray-200 rounded-lg">
        <table class="min-w-full text-sm divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Aluno</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Tipo</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Valor</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase">Ação</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if ($identificadores === []): ?>
                    <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Nenhum crachá cadastrado.</td></tr>
                <?php else: ?>
                    <?php foreach ($identificadores as $idnt): ?>
                        <tr>
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-900"><?= htmlspecialchars((string) $idnt['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="text-xs text-gray-500"><?= htmlspecialchars((string) ($idnt['turma_nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td class="px-4 py-3 text-gray-600"><?= htmlspecialchars((string) $idnt['tipo'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="px-4 py-3 font-mono text-gray-800"><?= htmlspecialchars((string) $idnt['valor'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="px-4 py-3 text-right">
                                <?php ob_start(); ?>
                                <form method="POST" action="<?= URL ?>/admin/presenca/identificadores/excluir" data-csp-confirm="Remover este identificador?">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="id" value="<?= (int) $idnt['id'] ?>">
                                    <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                        <i class="fa-solid fa-trash-can text-red-400 w-4 text-center"></i> Excluir
                                    </button>
                                </form>
                                <?php $row_actions_dropdown_items = ob_get_clean(); ?>
                                <?php $row_actions_dropdown_id = 'ident-actions-' . (int) $idnt['id']; ?>
                                <?php include __DIR__ . '/../../../../Views/admin/_partials/row_actions_dropdown.php'; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    var input = document.getElementById('ident_aluno_search');
    var hidden = document.getElementById('ident_aluno_id');
    var drop = document.getElementById('ident_aluno_drop');
    var form = document.getElementById('form-identificador');
    var urlBusca = <?= json_encode(URL . '/admin/presenca/alunos', JSON_UNESCAPED_SLASHES) ?>;
    var timer = null;
    input.addEventListener('input', function () {
        hidden.value = '';
        var q = input.value.trim();
        clearTimeout(timer);
        if (q.length < 2) { drop.classList.add('hidden'); return; }
        timer = setTimeout(function () {
            fetch(urlBusca + '?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    drop.innerHTML = '';
                    (data.alunos || []).forEach(function (a) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'block w-full text-left px-4 py-2 hover:bg-gray-50';
                        btn.textContent = a.nome + (a.ra ? ' · RA ' + a.ra : '');
                        btn.addEventListener('click', function () {
                            hidden.value = String(a.id);
                            input.value = a.nome;
                            drop.classList.add('hidden');
                        });
                        drop.appendChild(btn);
                    });
                    drop.classList.toggle('hidden', !(data.alunos || []).length);
                });
        }, 250);
    });
    document.addEventListener('click', function (e) {
        if (!drop.contains(e.target) && e.target !== input) drop.classList.add('hidden');
    });
    form.addEventListener('submit', function (e) {
        if (!hidden.value) { e.preventDefault(); alert('Selecione um aluno da lista.'); }
    });
})();
</script>
<?php endif; ?>
