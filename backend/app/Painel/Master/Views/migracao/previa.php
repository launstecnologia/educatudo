<?php
$esc = static fn($valor) => htmlspecialchars(is_scalar($valor) ? (string) $valor : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$alunos = $alunos ?? null;
$erroAlunos = (string) ($erro_alunos ?? '');
$resumoAlunos = (string) ($resumo_alunos ?? '');
$codigo = (int) ($codigo ?? 0);
$unidades = $unidades ?? [];
$colunas = is_array($colunas ?? null) ? $colunas : [];
$operacao = (string) ($operacao ?? 'GetAlunos2');
$parametrosEnviados = is_array($parametros_enviados ?? null) ? $parametros_enviados : [];
$gruposSponte = is_array($grupos_sponte ?? null) ? $grupos_sponte : [];
$rotulos = \App\Painel\Master\Services\ConsultaAlunosSponteService::COLUNAS;
$jaConsultou = $alunos !== null || $erroAlunos !== '';
$quantidade = (int) ($quantidade ?? 5);
?>
<div class="space-y-6">
    <section class="w-full rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-semibold text-slate-900">Sponte educacional</h2>
        <p class="mt-1 text-sm text-slate-600">As 88 consultas de leitura do WSAPIEdu. A Sponte manda a lista inteira; a tela mostra só a quantidade pedida e informa o total. O token não fica gravado. Senha, CPF, e-mail, telefone e foto não aparecem. Chamadas que gravam nota, parcela ou cadastro não estão nesta tela.</p>
        <form method="post" action="<?= URL ?>/master/migracao-dados" class="mt-4 space-y-4">
            <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
            <input type="hidden" name="consulta" value="alunos">
            <div class="flex flex-wrap items-end gap-4">
            <label class="text-sm text-slate-700">Unidade
                <select class="mt-1 block min-w-64 rounded-lg border border-slate-300 bg-white px-3 py-2" name="codigo" required>
                    <option value="">Selecione</option>
                    <?php foreach ($unidades as $unidade): ?>
                        <option value="<?= $esc($unidade['codigo']) ?>" <?= $codigo === (int) $unidade['codigo'] ? 'selected' : '' ?>><?= $esc($unidade['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="text-sm text-slate-700">Token
                <input class="mt-1 block rounded-lg border border-slate-300 px-3 py-2" type="password" name="token" autocomplete="off" required>
            </label>
            <label class="text-sm text-slate-700">Chamada
                <select id="sponte-operacao" class="mt-1 block min-w-64 rounded-lg border border-slate-300 bg-white px-3 py-2" name="operacao" required>
                    <?php foreach ($gruposSponte as $grupo => $operacoes): ?>
                        <optgroup label="<?= $esc($grupo) ?>">
                            <?php foreach ($operacoes as $nome => $_params): ?>
                                <option value="<?= $esc($nome) ?>" <?= $operacao === $nome ? 'selected' : '' ?>><?= $esc($nome) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="text-sm text-slate-700">Quantidade
                <input class="mt-1 block w-24 rounded-lg border border-slate-300 px-3 py-2" type="number" name="quantidade" min="1" max="50" required value="<?= $esc($quantidade) ?>">
            </label>
            <button class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800">Consultar</button>
            </div>
            <?php foreach ($gruposSponte as $operacoes): ?>
                <?php foreach ($operacoes as $nome => $params): ?>
                    <?php if ($params === []): continue; endif; ?>
                    <?php $chamadaAtiva = $operacao === $nome; ?>
                    <div class="flex flex-wrap items-end gap-4" data-sponte-op="<?= $esc($nome) ?>" style="display:<?= $chamadaAtiva ? 'flex' : 'none' ?>">
                        <?php foreach ($params as $param):
                            $exemplo = $param === 'sParametrosBusca'
                                ? \App\Painel\Master\Services\ConsultaAlunosSponteService::exemploDeBusca($nome)
                                : '';
                            $valor = $jaConsultou
                                ? (string) ($parametrosEnviados[$param] ?? '')
                                : ($exemplo !== '' && !str_ends_with($exemplo, '=') ? $exemplo : '');
                        ?>
                            <label class="text-sm text-slate-700"><?= $esc($param) ?>
                                <input class="mt-1 block rounded-lg border border-slate-300 px-3 py-2" type="text" name="param[<?= $esc($param) ?>]" value="<?= $esc($valor) ?>" <?= $exemplo !== '' ? 'placeholder="' . $esc($exemplo) . '"' : '' ?><?= $chamadaAtiva ? '' : ' disabled' ?>>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </form>
        <script <?= $csp_nonce_attr ?? '' ?>>
            (function () {
                var select = document.getElementById('sponte-operacao');
                if (!select) return;
                var sincronizar = function () {
                    var atual = select.value;
                    document.querySelectorAll('[data-sponte-op]').forEach(function (bloco) {
                        var ativo = bloco.getAttribute('data-sponte-op') === atual;
                        bloco.style.display = ativo ? 'flex' : 'none';
                        bloco.querySelectorAll('input').forEach(function (campo) { campo.disabled = !ativo; });
                    });
                };
                select.addEventListener('change', sincronizar);
                sincronizar();
            })();
        </script>
        <?php if ($erroAlunos !== ''): ?><p class="mt-4 text-sm text-red-700" role="alert"><?= $esc($erroAlunos) ?></p><?php endif; ?>
        <?php if ($alunos !== null): ?>
            <?php if ($resumoAlunos !== ''): ?><p class="mt-4 text-sm text-slate-700"><?= $esc($resumoAlunos) ?></p><?php endif; ?>
            <?php if ($alunos === []): ?>
                <?php if ($resumoAlunos === '' && $erroAlunos === ''): ?><p class="mt-2 text-sm text-slate-600">Nenhum registro para essa consulta.</p><?php endif; ?>
            <?php else: ?>
                <div class="mt-3 max-h-[32rem] overflow-auto rounded-lg border border-slate-200">
                    <table class="min-w-full text-sm">
                        <thead class="sticky top-0 bg-slate-50 text-left text-slate-600">
                            <tr>
                                <?php foreach ($colunas as $campo): ?><th class="px-3 py-2 font-medium"><?= $esc($rotulos[$campo] ?? $campo) ?></th><?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($alunos as $linha): ?><tr class="border-t border-slate-100">
                                <?php foreach ($colunas as $campo):
                                    $texto = (string) ($linha[$campo] ?? '');
                                ?>
                                    <td class="whitespace-nowrap px-3 py-2"><?= $texto !== '' ? $esc($texto) : '—' ?></td>
                                <?php endforeach; ?>
                            </tr><?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="w-full rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-semibold text-slate-900">Prévia dos dados Sponte BI</h2>
        <p class="mt-1 text-sm text-slate-600">Consulte até 25 registros por página. A chave é usada somente nesta consulta. A data filtra a extração na origem. A base BI tem defasagem de um dia.</p>
        <form method="post" action="<?= URL ?>/master/migracao-dados" class="mt-4 flex flex-wrap items-end gap-4">
            <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
            <label class="text-sm text-slate-700">Chave BI <input class="mt-1 block rounded-lg border border-slate-300 px-3 py-2" type="password" name="chave" autocomplete="off" required></label>
            <label class="text-sm text-slate-700">Código da unidade Sponte <input class="mt-1 block rounded-lg border border-slate-300 px-3 py-2" type="number" name="unidade" min="1" required value="<?= $esc($_POST['unidade'] ?? '') ?>"></label>
            <label class="text-sm text-slate-700">Recurso <select class="mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2" name="recurso">
                <?php foreach ($recursos as $nome): ?>
                    <option <?= $nome === ($_POST['recurso'] ?? 'notas') ? 'selected' : '' ?>><?= $esc($nome) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label class="text-sm text-slate-700">Data de extração <input class="mt-1 block rounded-lg border border-slate-300 px-3 py-2" type="date" name="data" required value="<?= $esc($_POST['data'] ?? '') ?>"></label>
            <label class="text-sm text-slate-700">Página <input class="mt-1 block w-24 rounded-lg border border-slate-300 px-3 py-2" type="number" min="1" name="pagina" required value="<?= $esc($_POST['pagina'] ?? 1) ?>"></label>
            <button class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-medium text-white hover:bg-slate-900">Consultar</button>
        </form>
        <?php if ($erro !== ''): ?><p class="mt-4 text-sm text-red-700" role="alert"><?= $esc($erro) ?></p><?php endif; ?>
        <?php if ($resultado !== null): ?>
            <p class="mt-4 text-sm text-slate-700">Página <?= $esc($resultado['currentPage'] ?? '') ?> de <?= $esc($resultado['totalPages'] ?? '') ?> · <?= $esc($resultado['totalCount'] ?? '') ?> registros na consulta</p>
            <?php if (!$resultado['items']): ?><p class="mt-2 text-sm text-slate-600">Nenhum registro para os filtros selecionados.</p>
            <?php else:
                $colunasBi = array_keys($resultado['items'][0]); ?>
                <div class="mt-3 overflow-x-auto rounded-lg border border-slate-200"><table class="min-w-full text-sm"><thead class="bg-slate-50"><tr>
                    <?php foreach ($colunasBi as $campo): ?><th class="px-3 py-2 text-left font-medium text-slate-600"><?= $esc($campo) ?></th><?php endforeach; ?>
                </tr></thead><tbody>
                    <?php foreach ($resultado['items'] as $linha): ?><tr class="border-t border-slate-100">
                        <?php foreach ($colunasBi as $campo):
                            $valor = $linha[$campo] ?? null;
                        ?><td class="whitespace-nowrap px-3 py-2"><?= $esc(is_bool($valor) ? ($valor ? 'Sim' : 'Não') : ($valor ?? '—')) ?></td><?php endforeach; ?>
                    </tr><?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
