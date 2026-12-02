<?php
/**
 * Esteira de Matrícula — registrar visita (cria processo com fluxo = 'esteira').
 *
 * Variáveis:
 * - $dados      valores do POST anterior (reexibição após erro)
 * - $erros      list<string>
 * - $turmas     [['id','nome','serie_nome'?]]
 * - $campanhas  [['id','nome']] (opcional)
 * - $csrf_token
 * - $url_salvar (padrão /admin/matricula/esteira/visita), $url_voltar (padrão /admin/matricula/esteira)
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$dados = is_array($dados ?? null) ? $dados : [];
$erros = is_array($erros ?? null) ? $erros : [];
$turmas = $turmas ?? [];
$campanhas = $campanhas ?? [];
$v = fn(string $campo) => $esc($dados[$campo] ?? '');

$urlSalvar = (string) ($url_salvar ?? (URL . '/admin/matricula/esteira/visita'));
$urlVoltar = (string) ($url_voltar ?? (URL . '/admin/matricula/esteira'));

$input = 'w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent';
$label = 'block text-sm font-medium text-gray-700 mb-2';
$parentescos = ['mae' => 'Mãe', 'pai' => 'Pai', 'avo' => 'Avó/Avô', 'tio' => 'Tia/Tio', 'responsavel_legal' => 'Responsável legal', 'outro' => 'Outro'];
?>
<div class="mb-8">
    <div class="flex justify-between items-center">
        <div>
            <h2 class="text-2xl font-bold text-gray-900 mb-2">Nova visita</h2>
            <p class="text-gray-600">Registre a família interessada. O processo entra na coluna Visita da esteira.</p>
        </div>
        <a href="<?= $esc($urlVoltar) ?>" class="text-gray-600 hover:text-gray-900">← Voltar</a>
    </div>
</div>

<?php if ($erros !== []): ?>
<div class="mb-6 p-4 rounded-xl text-sm bg-red-50 text-red-700 border border-red-200">
    <p class="font-semibold mb-1"><i class="fa-solid fa-circle-exclamation mr-1.5"></i> Corrija os campos abaixo</p>
    <ul class="list-disc ml-5 space-y-0.5">
        <?php foreach ($erros as $erro): ?>
        <li><?= $esc($erro) ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-lg p-6">
    <form method="POST" action="<?= $esc($urlSalvar) ?>">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">

        <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-4">
            <i class="fa-solid fa-child mr-1.5"></i> Aluno
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label for="aluno_nome" class="<?= $label ?>">Nome do aluno <span class="text-red-500">*</span></label>
                <input id="aluno_nome" type="text" name="aluno_nome" value="<?= $v('aluno_nome') ?>" required maxlength="150" class="<?= $input ?>">
            </div>
            <div>
                <label for="aluno_data_nasc" class="<?= $label ?>">Data de nascimento</label>
                <input id="aluno_data_nasc" type="date" name="aluno_data_nasc" value="<?= $v('aluno_data_nasc') ?>" class="<?= $input ?>">
            </div>
            <div>
                <label for="turma_id" class="<?= $label ?>">Turma pretendida <span class="text-red-500">*</span></label>
                <select id="turma_id" name="turma_id" required class="<?= $input ?> bg-white">
                    <option value="">Selecione</option>
                    <?php foreach ($turmas as $t): ?>
                    <option value="<?= (int) $t['id'] ?>" <?= (int) ($dados['turma_id'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>>
                        <?= $esc(($t['nome'] ?? '') . (!empty($t['serie_nome']) ? ' — ' . $t['serie_nome'] : '')) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="escola_origem" class="<?= $label ?>">Escola de origem</label>
                <input id="escola_origem" type="text" name="escola_origem" value="<?= $v('escola_origem') ?>" maxlength="150" class="<?= $input ?>">
            </div>
        </div>

        <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-4 pt-6 border-t border-gray-100">
            <i class="fa-solid fa-user mr-1.5"></i> Responsável
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label for="resp_nome" class="<?= $label ?>">Nome do responsável <span class="text-red-500">*</span></label>
                <input id="resp_nome" type="text" name="resp_nome" value="<?= $v('resp_nome') ?>" required maxlength="150" class="<?= $input ?>">
            </div>
            <div>
                <label for="resp_parentesco" class="<?= $label ?>">Parentesco</label>
                <select id="resp_parentesco" name="resp_parentesco" class="<?= $input ?> bg-white">
                    <option value="">Selecione</option>
                    <?php foreach ($parentescos as $valor => $rotulo): ?>
                    <option value="<?= $esc($valor) ?>" <?= ($dados['resp_parentesco'] ?? '') === $valor ? 'selected' : '' ?>><?= $esc($rotulo) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="resp_email" class="<?= $label ?>">E-mail <span class="text-red-500">*</span></label>
                <input id="resp_email" type="email" name="resp_email" value="<?= $v('resp_email') ?>" required maxlength="150" class="<?= $input ?>">
                <p class="text-xs text-gray-500 mt-1">Recebe o link da família e os códigos de assinatura.</p>
            </div>
            <div>
                <label for="resp_telefone" class="<?= $label ?>">Telefone / WhatsApp <span class="text-red-500">*</span></label>
                <input id="resp_telefone" type="tel" name="resp_telefone" value="<?= $v('resp_telefone') ?>" required maxlength="20" placeholder="(00) 00000-0000" class="<?= $input ?>">
            </div>
            <div>
                <label for="resp_cpf" class="<?= $label ?>">CPF</label>
                <input id="resp_cpf" type="text" name="resp_cpf" value="<?= $v('resp_cpf') ?>" maxlength="14" inputmode="numeric" placeholder="000.000.000-00" class="<?= $input ?>">
            </div>
        </div>

        <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-4 pt-6 border-t border-gray-100">
            <i class="fa-solid fa-calendar-check mr-1.5"></i> Visita
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label for="visita_em" class="<?= $label ?>">Data da visita</label>
                <input id="visita_em" type="date" name="visita_em" value="<?= $esc($dados['visita_em'] ?? date('Y-m-d')) ?>" class="<?= $input ?>">
            </div>
            <?php if ($campanhas !== []): ?>
            <div>
                <label for="campanha_id" class="<?= $label ?>">Campanha</label>
                <select id="campanha_id" name="campanha_id" class="<?= $input ?> bg-white">
                    <option value="">Sem campanha</option>
                    <?php foreach ($campanhas as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (int) ($dados['campanha_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= $esc($c['nome'] ?? ('Campanha #' . (int) $c['id'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </div>
        <div class="mb-6">
            <label for="observacoes" class="<?= $label ?>">Observações</label>
            <textarea id="observacoes" name="observacoes" rows="4" maxlength="2000" class="<?= $input ?>" placeholder="Como conheceu a escola, interesses, combinados da visita…"><?= $v('observacoes') ?></textarea>
        </div>

        <div class="flex justify-end space-x-4">
            <a href="<?= $esc($urlVoltar) ?>" class="px-6 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">Cancelar</a>
            <button type="submit" class="px-6 py-2 bg-primary text-primary rounded-lg hover:opacity-90 transition-colors">
                <i class="fa-solid fa-check mr-2"></i>
                Registrar visita
            </button>
        </div>
    </form>
</div>
