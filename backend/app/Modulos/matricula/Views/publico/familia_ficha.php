<?php
/**
 * Ficha de matrícula — wizard passo a passo (mobile first).
 *
 * Variáveis: $processo, $ficha, $saude, $guarda, $outro_pagante, $familiares,
 * $resp_endereco_campos, $documentos_exigidos, $pendencias, $erros, $somente_leitura,
 * $url_salvar, $url_portal, $csrf_token, $mensagem_ok?
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$processo = $processo ?? [];
$ficha = is_array($ficha ?? null) ? $ficha : [];
$documentos = $documentos_exigidos ?? [];
$pendencias = $pendencias ?? [];
$erros = is_array($erros ?? null) ? $erros : [];
$leitura = !empty($somente_leitura);
$v = fn(string $c) => $esc($ficha[$c] ?? '');
$dis = $leitura ? 'disabled' : '';
$saude = is_array($saude ?? null) ? $saude : [];
$sv = static fn (string $c) => htmlspecialchars((string) ($saude[$c] ?? ''), ENT_QUOTES, 'UTF-8');
$familiares = is_array($familiares ?? null) ? $familiares : [];
$mae = is_array($familiares['mae'] ?? null) ? $familiares['mae'] : [];
$pai = is_array($familiares['pai'] ?? null) ? $familiares['pai'] : [];
$extras = is_array($familiares['extras'] ?? null) ? $familiares['extras'] : [];
$respEnd = is_array($resp_endereco_campos ?? null) ? $resp_endereco_campos : [];
$pagante = is_array($outro_pagante ?? null) ? $outro_pagante : [];
$guarda = is_array($guarda ?? null) ? $guarda : [];
$fv = static fn (array $bloco, string $c) => htmlspecialchars((string) ($bloco[$c] ?? ''), ENT_QUOTES, 'UTF-8');
$rv = static fn (string $c) => htmlspecialchars((string) ($respEnd[$c] ?? ''), ENT_QUOTES, 'UTF-8');

$input = 'fam-input w-full border border-gray-300 rounded-xl px-4 py-3 text-base bg-white disabled:bg-gray-50 disabled:text-gray-500';
$label = 'block text-sm font-medium text-gray-700 mb-1.5';
$ufs = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
$parentescos = ['mae' => 'Mãe', 'pai' => 'Pai', 'avo' => 'Avó/Avô', 'tio' => 'Tia/Tio', 'responsavel_legal' => 'Responsável legal', 'outro' => 'Outro'];
$tiposSangue = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
$passos = ['Aluno', 'Família', 'Financeiro', 'Saúde', 'Guarda', 'Envio'];
$totalPassos = count($passos);

$renderEndereco = static function (
    string $prefixoId,
    string $nameRua,
    string $nameNumero,
    string $nameComplemento,
    string $nameBairro,
    string $nameCidade,
    string $nameUf,
    string $nameCep,
    array $valores,
    string $input,
    string $label,
    array $ufs,
    bool $leitura,
    string $dis,
    bool $obrigatorioAluno = false,
    bool $botaoUsarAluno = true
) use ($esc): void {
    $g = static fn (string $c) => htmlspecialchars((string) ($valores[$c] ?? ''), ENT_QUOTES, 'UTF-8');
    $req = $obrigatorioAluno && !$leitura ? 'required' : '';
    $star = $obrigatorioAluno ? ' <span class="text-red-500">*</span>' : '';
    ?>
    <div class="grid grid-cols-1 sm:grid-cols-6 gap-4" data-endereco-bloco="<?= $esc($prefixoId) ?>">
        <?php if (!$leitura && $botaoUsarAluno): ?>
        <div class="sm:col-span-6">
            <button type="button" class="text-sm font-medium fam-texto-primaria hover:underline" data-usar-endereco-aluno="<?= $esc($prefixoId) ?>">
                <i class="fa-solid fa-copy mr-1"></i> Usar endereço do aluno
            </button>
        </div>
        <?php endif; ?>
        <div class="sm:col-span-2">
            <label for="<?= $esc($prefixoId) ?>_cep" class="<?= $label ?>">CEP<?= $star ?></label>
            <input id="<?= $esc($prefixoId) ?>_cep" type="text" name="<?= $esc($nameCep) ?>" value="<?= $g('cep') ?>" maxlength="9" inputmode="numeric" data-cep class="<?= $input ?>" <?= $dis ?> <?= $req ?>>
            <?php if (!$leitura): ?><p class="text-xs text-gray-500 mt-1" data-cep-status></p><?php endif; ?>
        </div>
        <div class="sm:col-span-4">
            <label for="<?= $esc($prefixoId) ?>_rua" class="<?= $label ?>">Rua<?= $star ?></label>
            <input id="<?= $esc($prefixoId) ?>_rua" type="text" name="<?= $esc($nameRua) ?>" value="<?= $g('rua') ?>" maxlength="200" data-end-rua class="<?= $input ?>" <?= $dis ?> <?= $req ?>>
        </div>
        <div class="sm:col-span-2">
            <label for="<?= $esc($prefixoId) ?>_numero" class="<?= $label ?>">Número<?= $star ?></label>
            <input id="<?= $esc($prefixoId) ?>_numero" type="text" name="<?= $esc($nameNumero) ?>" value="<?= $g('numero') ?>" maxlength="20" data-end-numero class="<?= $input ?>" <?= $dis ?> <?= $req ?>>
        </div>
        <div class="sm:col-span-4">
            <label for="<?= $esc($prefixoId) ?>_complemento" class="<?= $label ?>">Complemento</label>
            <input id="<?= $esc($prefixoId) ?>_complemento" type="text" name="<?= $esc($nameComplemento) ?>" value="<?= $g('complemento') ?>" maxlength="100" data-end-complemento class="<?= $input ?>" <?= $dis ?>>
        </div>
        <div class="sm:col-span-3">
            <label for="<?= $esc($prefixoId) ?>_bairro" class="<?= $label ?>">Bairro<?= $star ?></label>
            <input id="<?= $esc($prefixoId) ?>_bairro" type="text" name="<?= $esc($nameBairro) ?>" value="<?= $g('bairro') ?>" maxlength="100" data-end-bairro class="<?= $input ?>" <?= $dis ?> <?= $req ?>>
        </div>
        <div class="sm:col-span-2">
            <label for="<?= $esc($prefixoId) ?>_cidade" class="<?= $label ?>">Cidade<?= $star ?></label>
            <input id="<?= $esc($prefixoId) ?>_cidade" type="text" name="<?= $esc($nameCidade) ?>" value="<?= $g('cidade') ?>" maxlength="100" data-end-cidade class="<?= $input ?>" <?= $dis ?> <?= $req ?>>
        </div>
        <div class="sm:col-span-1">
            <label for="<?= $esc($prefixoId) ?>_uf" class="<?= $label ?>">UF<?= $star ?></label>
            <select id="<?= $esc($prefixoId) ?>_uf" name="<?= $esc($nameUf) ?>" data-end-uf class="<?= $input ?>" <?= $dis ?> <?= $req ?>>
                <option value=""></option>
                <?php foreach ($ufs as $uf): ?>
                <option value="<?= $uf ?>" <?= ($valores['uf'] ?? '') === $uf ? 'selected' : '' ?>><?= $uf ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <?php
};

include __DIR__ . '/_familia_estilo.php';
?>
<div class="fam-raiz">
    <div class="mb-5">
        <?php if (!empty($url_portal)): ?>
        <a href="<?= $esc($url_portal) ?>" class="inline-flex items-center text-sm text-gray-600 hover:text-gray-900 mb-3">
            <i class="fa-solid fa-arrow-left mr-2"></i> Voltar
        </a>
        <?php endif; ?>
        <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Ficha de matrícula</h1>
        <p class="text-sm text-gray-600 mt-1">
            <?= $esc($processo['aluno_nome'] ?? '') ?><?= !empty($processo['serie_turma']) ? ' · ' . $esc($processo['serie_turma']) : '' ?>
        </p>
        <?php if (!$leitura): ?>
        <p class="text-xs text-gray-500 mt-2">Preencha por etapas. Você pode salvar e continuar depois. Campos com <span class="text-red-500">*</span> são obrigatórios para enviar.</p>
        <?php endif; ?>
    </div>

    <?php if (!empty($mensagem_ok)): ?>
    <div class="mb-4 p-4 rounded-xl text-sm bg-green-50 text-green-700 border border-green-200">
        <i class="fa-solid fa-circle-check mr-1.5"></i><?= $esc($mensagem_ok) ?>
    </div>
    <?php endif; ?>

    <?php if ($erros !== []): ?>
    <div class="mb-4 p-4 rounded-xl text-sm bg-red-50 text-red-700 border border-red-200">
        <p class="font-semibold mb-1"><i class="fa-solid fa-circle-exclamation mr-1.5"></i> Revise os campos</p>
        <ul class="list-disc ml-5 space-y-0.5">
            <?php foreach ($erros as $erro): ?><li><?= $esc($erro) ?></li><?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <?php if ($pendencias !== []): ?>
    <div class="mb-4 p-4 rounded-xl bg-orange-50 border border-orange-200">
        <p class="text-sm font-semibold text-orange-800"><i class="fa-solid fa-flag mr-1.5"></i> A escola pediu ajustes</p>
        <ul class="mt-2 space-y-1 text-sm text-orange-900 list-disc ml-5">
            <?php foreach ($pendencias as $p): ?><li><?= $esc($p['descricao'] ?? '') ?></li><?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <?php if ($leitura): ?>
    <div class="mb-4 p-4 rounded-xl text-sm bg-blue-50 text-blue-800 border border-blue-200">
        <i class="fa-solid fa-lock mr-1.5"></i> Ficha enviada. A escola está preparando o contrato. Se pedir ajustes, a ficha será liberada de novo.
    </div>
    <?php endif; ?>

    <?php if (!$leitura): ?>
    <div class="mb-5" id="ficha-progresso" aria-label="Progresso da ficha">
        <p class="text-xs font-medium text-gray-500 mb-2">Passo <span id="ficha-passo-atual">1</span> de <?= (int) $totalPassos ?></p>
        <div class="flex gap-1.5">
            <?php foreach ($passos as $i => $nome): ?>
            <div class="flex-1 h-1.5 rounded-full bg-gray-200 overflow-hidden" title="<?= $esc($nome) ?>">
                <div class="h-full fam-cta transition-all <?= $i === 0 ? 'w-full' : 'w-0' ?>" data-passo-barra="<?= (int) $i ?>"></div>
            </div>
            <?php endforeach; ?>
        </div>
        <p class="text-sm font-semibold text-gray-800 mt-2" id="ficha-passo-nome"><?= $esc($passos[0]) ?></p>
    </div>
    <?php endif; ?>

    <form method="POST" action="<?= $esc($url_salvar ?? '') ?>" enctype="multipart/form-data" id="ficha-form" class="space-y-4">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">

        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 <?= $leitura ? '' : '' ?>" data-passo="0">
            <h2 class="text-base font-semibold text-gray-900 mb-4"><i class="fa-solid fa-child mr-2 fam-texto-primaria"></i>Dados do aluno</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label for="aluno_nome" class="<?= $label ?>">Nome completo <span class="text-red-500">*</span></label>
                    <input id="aluno_nome" type="text" name="aluno_nome" value="<?= $v('aluno_nome') ?>" maxlength="150" autocomplete="off" class="<?= $input ?>" <?= $dis ?> <?= $leitura ? '' : 'required' ?>>
                </div>
                <div>
                    <label for="aluno_data_nasc" class="<?= $label ?>">Data de nascimento <span class="text-red-500">*</span></label>
                    <input id="aluno_data_nasc" type="date" name="aluno_data_nasc" value="<?= $v('aluno_data_nasc') ?>" class="<?= $input ?>" <?= $dis ?> <?= $leitura ? '' : 'required' ?>>
                </div>
                <div>
                    <label for="aluno_genero" class="<?= $label ?>">Gênero</label>
                    <select id="aluno_genero" name="aluno_genero" class="<?= $input ?>" <?= $dis ?>>
                        <option value="">Prefiro não informar</option>
                        <?php foreach (['F' => 'Feminino', 'M' => 'Masculino', 'O' => 'Outro'] as $g => $r): ?>
                        <option value="<?= $g ?>" <?= ($ficha['aluno_genero'] ?? '') === $g ? 'selected' : '' ?>><?= $r ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="aluno_cpf" class="<?= $label ?>">CPF ou CIN do aluno</label>
                    <input id="aluno_cpf" type="text" name="aluno_cpf" value="<?= $v('aluno_cpf') ?>" maxlength="14" inputmode="numeric" placeholder="000.000.000-00" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div>
                    <label for="aluno_rg" class="<?= $label ?>">RG do aluno</label>
                    <input id="aluno_rg" type="text" name="aluno_rg" value="<?= $v('aluno_rg') ?>" maxlength="20" class="<?= $input ?>" <?= $dis ?>>
                </div>
            </div>
            <h3 class="text-sm font-semibold text-gray-800 mt-6 mb-3">Endereço do aluno</h3>
            <?php
            $renderEndereco(
                'aluno',
                'aluno_endereco',
                'aluno_end_numero',
                'aluno_end_complemento',
                'aluno_end_bairro',
                'aluno_end_cidade',
                'aluno_end_uf',
                'aluno_end_cep',
                [
                    'rua' => (string) ($ficha['aluno_endereco'] ?? ''),
                    'numero' => (string) ($ficha['aluno_end_numero'] ?? ''),
                    'complemento' => (string) ($ficha['aluno_end_complemento'] ?? ''),
                    'bairro' => (string) ($ficha['aluno_end_bairro'] ?? ''),
                    'cidade' => (string) ($ficha['aluno_end_cidade'] ?? ''),
                    'uf' => (string) ($ficha['aluno_end_uf'] ?? ''),
                    'cep' => (string) ($ficha['aluno_end_cep'] ?? ''),
                ],
                $input,
                $label,
                $ufs,
                $leitura,
                $dis,
                true,
                false
            );
            ?>
        </section>

        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 <?= $leitura ? '' : 'hidden' ?>" data-passo="1">
            <h2 class="text-base font-semibold text-gray-900 mb-1"><i class="fa-solid fa-people-roof mr-2 fam-texto-primaria"></i>Pais e responsáveis</h2>
            <p class="text-xs text-gray-500 mb-4">Informe mãe e pai. Se moram no mesmo endereço do aluno, use o botão abaixo de cada bloco.</p>

            <div class="rounded-xl border border-gray-200 p-4 mb-4 space-y-4">
                <h3 class="text-sm font-semibold text-gray-800">Mãe</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label for="aluno_nome_mae" class="<?= $label ?>">Nome completo <span class="text-red-500">*</span></label>
                        <input id="aluno_nome_mae" type="text" name="aluno_nome_mae" value="<?= $fv($mae, 'nome') ?: $v('aluno_nome_mae') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="mae_telefone" class="<?= $label ?>">Celular</label>
                        <input id="mae_telefone" type="tel" name="mae_telefone" value="<?= $fv($mae, 'telefone') ?>" maxlength="20" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="mae_email" class="<?= $label ?>">E-mail</label>
                        <input id="mae_email" type="email" name="mae_email" value="<?= $fv($mae, 'email') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                </div>
                <?php
                $renderEndereco(
                    'mae',
                    'mae_endereco_rua',
                    'mae_end_numero',
                    'mae_end_complemento',
                    'mae_end_bairro',
                    'mae_end_cidade',
                    'mae_end_uf',
                    'mae_end_cep',
                    [
                        'rua' => (string) ($mae['endereco_rua'] ?? ''),
                        'numero' => (string) ($mae['end_numero'] ?? ''),
                        'complemento' => (string) ($mae['end_complemento'] ?? ''),
                        'bairro' => (string) ($mae['end_bairro'] ?? ''),
                        'cidade' => (string) ($mae['end_cidade'] ?? ''),
                        'uf' => (string) ($mae['end_uf'] ?? ''),
                        'cep' => (string) ($mae['end_cep'] ?? ''),
                    ],
                    $input,
                    $label,
                    $ufs,
                    $leitura,
                    $dis,
                    false
                );
                ?>
            </div>

            <div class="rounded-xl border border-gray-200 p-4 mb-4 space-y-4">
                <h3 class="text-sm font-semibold text-gray-800">Pai</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label for="aluno_nome_pai" class="<?= $label ?>">Nome completo <span class="text-red-500">*</span></label>
                        <input id="aluno_nome_pai" type="text" name="aluno_nome_pai" value="<?= $fv($pai, 'nome') ?: $v('aluno_nome_pai') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="pai_telefone" class="<?= $label ?>">Celular</label>
                        <input id="pai_telefone" type="tel" name="pai_telefone" value="<?= $fv($pai, 'telefone') ?>" maxlength="20" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="pai_email" class="<?= $label ?>">E-mail</label>
                        <input id="pai_email" type="email" name="pai_email" value="<?= $fv($pai, 'email') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                </div>
                <?php
                $renderEndereco(
                    'pai',
                    'pai_endereco_rua',
                    'pai_end_numero',
                    'pai_end_complemento',
                    'pai_end_bairro',
                    'pai_end_cidade',
                    'pai_end_uf',
                    'pai_end_cep',
                    [
                        'rua' => (string) ($pai['endereco_rua'] ?? ''),
                        'numero' => (string) ($pai['end_numero'] ?? ''),
                        'complemento' => (string) ($pai['end_complemento'] ?? ''),
                        'bairro' => (string) ($pai['end_bairro'] ?? ''),
                        'cidade' => (string) ($pai['end_cidade'] ?? ''),
                        'uf' => (string) ($pai['end_uf'] ?? ''),
                        'cep' => (string) ($pai['end_cep'] ?? ''),
                    ],
                    $input,
                    $label,
                    $ufs,
                    $leitura,
                    $dis,
                    false
                );
                ?>
            </div>

            <div id="familiares-extras" class="space-y-4">
                <?php foreach ($extras as $i => $extra): ?>
                <div class="rounded-xl border border-gray-200 p-4 space-y-4" data-familiar-extra>
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-sm font-semibold text-gray-800">Responsável extra</h3>
                        <?php if (!$leitura): ?>
                        <button type="button" class="text-xs text-red-600" data-remover-familiar>Remover</button>
                        <?php endif; ?>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label class="<?= $label ?>">Nome</label>
                            <input type="text" name="familiares[<?= (int) $i ?>][nome]" value="<?= $fv($extra, 'nome') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                        </div>
                        <div>
                            <label class="<?= $label ?>">Parentesco</label>
                            <select name="familiares[<?= (int) $i ?>][parentesco]" class="<?= $input ?>" <?= $dis ?>>
                                <option value="">Selecione</option>
                                <?php foreach ($parentescos as $valor => $rotulo): ?>
                                <option value="<?= $esc($valor) ?>" <?= ($extra['parentesco'] ?? '') === $valor ? 'selected' : '' ?>><?= $esc($rotulo) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="<?= $label ?>">Celular</label>
                            <input type="tel" name="familiares[<?= (int) $i ?>][telefone]" value="<?= $fv($extra, 'telefone') ?>" maxlength="20" class="<?= $input ?>" <?= $dis ?>>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="<?= $label ?>">E-mail</label>
                            <input type="email" name="familiares[<?= (int) $i ?>][email]" value="<?= $fv($extra, 'email') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                        </div>
                    </div>
                    <?php
                    $renderEndereco(
                        'familiar_' . (int) $i,
                        'familiares[' . (int) $i . '][endereco]',
                        'familiares[' . (int) $i . '][end_numero]',
                        'familiares[' . (int) $i . '][end_complemento]',
                        'familiares[' . (int) $i . '][end_bairro]',
                        'familiares[' . (int) $i . '][end_cidade]',
                        'familiares[' . (int) $i . '][end_uf]',
                        'familiares[' . (int) $i . '][end_cep]',
                        [
                            'rua' => (string) ($extra['endereco_rua'] ?? ''),
                            'numero' => (string) ($extra['end_numero'] ?? ''),
                            'complemento' => (string) ($extra['end_complemento'] ?? ''),
                            'bairro' => (string) ($extra['end_bairro'] ?? ''),
                            'cidade' => (string) ($extra['end_cidade'] ?? ''),
                            'uf' => (string) ($extra['end_uf'] ?? ''),
                            'cep' => (string) ($extra['end_cep'] ?? ''),
                        ],
                        $input,
                        $label,
                        $ufs,
                        $leitura,
                        $dis,
                        false
                    );
                    ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if (!$leitura): ?>
            <button type="button" id="ficha-add-familiar" class="mt-3 w-full py-2.5 rounded-xl border border-dashed border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">
                <i class="fa-solid fa-plus mr-1.5"></i> Adicionar responsável
            </button>
            <?php endif; ?>
        </section>

        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 <?= $leitura ? '' : 'hidden' ?>" data-passo="2">
            <h2 class="text-base font-semibold text-gray-900 mb-4"><i class="fa-solid fa-user mr-2 fam-texto-primaria"></i>Responsável financeiro</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label for="resp_nome" class="<?= $label ?>">Nome completo <span class="text-red-500">*</span></label>
                    <input id="resp_nome" type="text" name="resp_nome" value="<?= $v('resp_nome') ?>" maxlength="150" autocomplete="name" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div>
                    <label for="resp_cpf" class="<?= $label ?>">CPF <span class="text-red-500">*</span></label>
                    <input id="resp_cpf" type="text" name="resp_cpf" value="<?= $v('resp_cpf') ?>" maxlength="14" inputmode="numeric" placeholder="000.000.000-00" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div>
                    <label for="resp_parentesco" class="<?= $label ?>">Parentesco</label>
                    <select id="resp_parentesco" name="resp_parentesco" class="<?= $input ?>" <?= $dis ?>>
                        <option value="">Selecione</option>
                        <?php foreach ($parentescos as $valor => $rotulo): ?>
                        <option value="<?= $esc($valor) ?>" <?= ($ficha['resp_parentesco'] ?? '') === $valor ? 'selected' : '' ?>><?= $esc($rotulo) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="resp_email" class="<?= $label ?>">E-mail <span class="text-red-500">*</span></label>
                    <input id="resp_email" type="email" name="resp_email" value="<?= $v('resp_email') ?>" maxlength="150" autocomplete="email" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div>
                    <label for="resp_telefone" class="<?= $label ?>">Celular <span class="text-red-500">*</span></label>
                    <input id="resp_telefone" type="tel" name="resp_telefone" value="<?= $v('resp_telefone') ?>" maxlength="20" autocomplete="tel" placeholder="(00) 00000-0000" class="<?= $input ?>" <?= $dis ?>>
                </div>
            </div>
            <h3 class="text-sm font-semibold text-gray-800 mt-6 mb-3">Endereço do responsável</h3>
            <?php
            $renderEndereco(
                'resp',
                'resp_endereco_rua',
                'resp_end_numero',
                'resp_end_complemento',
                'resp_end_bairro',
                'resp_end_cidade',
                'resp_end_uf',
                'resp_end_cep',
                [
                    'rua' => (string) ($respEnd['rua'] ?? ''),
                    'numero' => (string) ($respEnd['numero'] ?? ''),
                    'complemento' => (string) ($respEnd['complemento'] ?? ''),
                    'bairro' => (string) ($respEnd['bairro'] ?? ''),
                    'cidade' => (string) ($respEnd['cidade'] ?? ''),
                    'uf' => (string) ($respEnd['uf'] ?? ''),
                    'cep' => (string) ($respEnd['cep'] ?? ''),
                ],
                $input,
                $label,
                $ufs,
                $leitura,
                $dis,
                false
            );
            ?>
            <div class="mt-4 pt-4 border-t border-gray-100">
                <label class="flex items-start gap-3 text-sm text-gray-800">
                    <input type="checkbox" name="outro_pagante" value="1" class="mt-0.5 w-5 h-5 rounded border-gray-300" data-outro-pagante <?= !empty($pagante['ativo']) ? 'checked' : '' ?> <?= $dis ?>>
                    Há outro responsável pelo pagamento
                </label>
                <div class="<?= !empty($pagante['ativo']) ? '' : 'hidden' ?> grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4" data-outro-pagante-campos>
                    <div class="sm:col-span-2">
                        <label for="outro_pagante_nome" class="<?= $label ?>">Nome <span class="text-red-500">*</span></label>
                        <input id="outro_pagante_nome" type="text" name="outro_pagante_nome" value="<?= $esc($pagante['nome'] ?? '') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="outro_pagante_parentesco" class="<?= $label ?>">Parentesco</label>
                        <select id="outro_pagante_parentesco" name="outro_pagante_parentesco" class="<?= $input ?>" <?= $dis ?>>
                            <option value="">Selecione</option>
                            <?php foreach ($parentescos as $valor => $rotulo): ?>
                            <option value="<?= $esc($valor) ?>" <?= ($pagante['parentesco'] ?? '') === $valor ? 'selected' : '' ?>><?= $esc($rotulo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="outro_pagante_cpf" class="<?= $label ?>">CPF</label>
                        <input id="outro_pagante_cpf" type="text" name="outro_pagante_cpf" value="<?= $esc($pagante['cpf'] ?? '') ?>" maxlength="14" inputmode="numeric" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="outro_pagante_telefone" class="<?= $label ?>">Celular</label>
                        <input id="outro_pagante_telefone" type="tel" name="outro_pagante_telefone" value="<?= $esc($pagante['telefone'] ?? '') ?>" maxlength="20" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="outro_pagante_email" class="<?= $label ?>">E-mail</label>
                        <input id="outro_pagante_email" type="email" name="outro_pagante_email" value="<?= $esc($pagante['email'] ?? '') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                </div>
            </div>
        </section>

        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 <?= $leitura ? '' : 'hidden' ?>" data-passo="3">
            <h2 class="text-base font-semibold text-gray-900 mb-1"><i class="fa-solid fa-heart-pulse mr-2 fam-texto-primaria"></i>Saúde do aluno</h2>
            <p class="text-xs text-gray-500 mb-4">Se não houver alergia ou restrição, escreva “Nenhuma”.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="tipo_sanguineo" class="<?= $label ?>">Tipo sanguíneo</label>
                    <select id="tipo_sanguineo" name="tipo_sanguineo" class="<?= $input ?>" <?= $dis ?>>
                        <option value="">Não informado</option>
                        <?php foreach ($tiposSangue as $ts): ?>
                        <option value="<?= $esc($ts) ?>" <?= ($saude['tipo_sanguineo'] ?? '') === $ts ? 'selected' : '' ?>><?= $esc($ts) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="plano_saude" class="<?= $label ?>">Plano de saúde</label>
                    <input id="plano_saude" type="text" name="plano_saude" value="<?= $sv('plano_saude') ?>" maxlength="120" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div>
                    <label for="plano_saude_numero" class="<?= $label ?>">Nº da carteirinha</label>
                    <input id="plano_saude_numero" type="text" name="plano_saude_numero" value="<?= $sv('plano_saude_numero') ?>" maxlength="60" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div>
                    <label for="hospital_referencia" class="<?= $label ?>">Hospital de referência</label>
                    <input id="hospital_referencia" type="text" name="hospital_referencia" value="<?= $sv('hospital_referencia') ?>" maxlength="160" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div class="sm:col-span-2">
                    <label for="alergias" class="<?= $label ?>">Alergias</label>
                    <textarea id="alergias" name="alergias" rows="2" maxlength="500" class="<?= $input ?>" <?= $dis ?>><?= $sv('alergias') ?></textarea>
                </div>
                <div class="sm:col-span-2">
                    <label for="medicamentos_uso" class="<?= $label ?>">Medicamentos de uso contínuo</label>
                    <textarea id="medicamentos_uso" name="medicamentos_uso" rows="2" maxlength="500" class="<?= $input ?>" <?= $dis ?>><?= $sv('medicamentos_uso') ?></textarea>
                </div>
                <div class="sm:col-span-2">
                    <label for="condicoes_cronicas" class="<?= $label ?>">Condições crônicas ou cuidados especiais</label>
                    <textarea id="condicoes_cronicas" name="condicoes_cronicas" rows="2" maxlength="500" class="<?= $input ?>" <?= $dis ?>><?= $sv('condicoes_cronicas') ?></textarea>
                </div>
                <div class="sm:col-span-2">
                    <label for="restricoes_alimentares" class="<?= $label ?>">Restrições alimentares</label>
                    <textarea id="restricoes_alimentares" name="restricoes_alimentares" rows="2" maxlength="500" class="<?= $input ?>" <?= $dis ?>><?= $sv('restricoes_alimentares') ?></textarea>
                </div>
                <div class="sm:col-span-2">
                    <p class="text-sm font-medium text-gray-800">Contato de emergência <span class="text-red-500">*</span></p>
                </div>
                <div>
                    <label for="contato_emergencia_nome" class="<?= $label ?>">Nome <span class="text-red-500">*</span></label>
                    <input id="contato_emergencia_nome" type="text" name="contato_emergencia_nome" value="<?= $sv('contato_emergencia_nome') ?>" maxlength="160" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div>
                    <label for="contato_emergencia_telefone" class="<?= $label ?>">Telefone <span class="text-red-500">*</span></label>
                    <input id="contato_emergencia_telefone" type="tel" name="contato_emergencia_telefone" value="<?= $sv('contato_emergencia_telefone') ?>" maxlength="20" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div>
                    <label for="contato_emergencia_parentesco" class="<?= $label ?>">Parentesco</label>
                    <input id="contato_emergencia_parentesco" type="text" name="contato_emergencia_parentesco" value="<?= $sv('contato_emergencia_parentesco') ?>" maxlength="40" class="<?= $input ?>" <?= $dis ?>>
                </div>
            </div>
        </section>

        <?php
        $tipoGuarda = (string) ($guarda['tipo'] ?? '');
        $mostraQuem = in_array($tipoGuarda, ['unilateral', 'terceiro'], true);
        $mostraCompartilhada = $tipoGuarda === 'compartilhada';
        $mostraArquivo = $mostraQuem || ($mostraCompartilhada && (string) ($guarda['tem_decisao'] ?? '') === '1');
        $parentescosGuarda = \App\Modulos\Matricula\Services\MatriculaFichaFamiliaService::PARENTESCOS_GUARDA;
        $docGuarda = null;
        foreach ($documentos as $docItem) {
            if (($docItem['chave'] ?? '') === 'decisao_guarda') {
                $docGuarda = $docItem;
                break;
            }
        }
        $gv = static fn (string $c) => htmlspecialchars((string) ($guarda[$c] ?? ''), ENT_QUOTES, 'UTF-8');
        ?>
        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 <?= $leitura ? '' : 'hidden' ?>" data-passo="4">
            <h2 class="text-base font-semibold text-gray-900 mb-1"><i class="fa-solid fa-scale-balanced mr-2 fam-texto-primaria"></i>Guarda do aluno</h2>
            <p class="text-xs text-gray-500 mb-4">A escola precisa saber com quem o aluno fica e se existe uma decisão.</p>
            <div class="grid grid-cols-1 gap-4">
                <div>
                    <label for="guarda_tipo" class="<?= $label ?>">Situação da guarda <span class="text-red-500">*</span></label>
                    <select id="guarda_tipo" name="guarda_tipo" class="<?= $input ?>" <?= $dis ?>>
                        <option value="">Selecione</option>
                        <?php foreach (\App\Modulos\Matricula\Services\MatriculaFichaFamiliaService::TIPOS_GUARDA as $valor => $rotulo): ?>
                        <option value="<?= $esc($valor) ?>" <?= $tipoGuarda === $valor ? 'selected' : '' ?>><?= $esc($rotulo) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="text-sm text-gray-600 hidden" data-guarda-aviso="conjunta">Não é preciso anexar decisão. Pai e mãe seguem podendo pedir informações da escola.</p>
                <p class="text-sm text-gray-600 hidden" data-guarda-aviso="compartilhada">A escolha da escola é dos dois. Informe o outro responsável. O documento só é obrigatório se já existir acordo ou decisão.</p>
                <p class="text-sm text-gray-600 hidden" data-guarda-aviso="unilateral">Anexe a decisão que define a guarda.</p>
                <p class="text-sm text-gray-600 hidden" data-guarda-aviso="terceiro">Anexe o termo de guarda ou a tutela de quem responde pelo aluno.</p>

                <div class="<?= $mostraQuem ? '' : 'hidden' ?> grid grid-cols-1 sm:grid-cols-2 gap-4" data-guarda-bloco="quem">
                    <div class="sm:col-span-2">
                        <label for="guarda_responsavel_nome" class="<?= $label ?>">Nome de quem tem a guarda <span class="text-red-500">*</span></label>
                        <input id="guarda_responsavel_nome" type="text" name="guarda_responsavel_nome" value="<?= $gv('responsavel_nome') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="guarda_responsavel_parentesco" class="<?= $label ?>">Parentesco</label>
                        <select id="guarda_responsavel_parentesco" name="guarda_responsavel_parentesco" class="<?= $input ?>" <?= $dis ?>>
                            <option value="">Selecione</option>
                            <?php foreach ($parentescosGuarda as $valor => $rotulo): ?>
                            <option value="<?= $esc($valor) ?>" <?= ($guarda['responsavel_parentesco'] ?? '') === $valor ? 'selected' : '' ?>><?= $esc($rotulo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="<?= $mostraCompartilhada ? '' : 'hidden' ?> grid grid-cols-1 sm:grid-cols-2 gap-4" data-guarda-bloco="compartilhada">
                    <div class="sm:col-span-2">
                        <label for="guarda_outro_nome" class="<?= $label ?>">Nome do outro responsável <span class="text-red-500">*</span></label>
                        <input id="guarda_outro_nome" type="text" name="guarda_outro_nome" value="<?= $gv('outro_nome') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="guarda_outro_parentesco" class="<?= $label ?>">Parentesco</label>
                        <select id="guarda_outro_parentesco" name="guarda_outro_parentesco" class="<?= $input ?>" <?= $dis ?>>
                            <option value="">Selecione</option>
                            <?php foreach ($parentescosGuarda as $valor => $rotulo): ?>
                            <option value="<?= $esc($valor) ?>" <?= ($guarda['outro_parentesco'] ?? '') === $valor ? 'selected' : '' ?>><?= $esc($rotulo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="guarda_outro_telefone" class="<?= $label ?>">Celular <span class="text-red-500">*</span></label>
                        <input id="guarda_outro_telefone" type="tel" name="guarda_outro_telefone" value="<?= $gv('outro_telefone') ?>" maxlength="20" placeholder="(00) 00000-0000" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="guarda_outro_email" class="<?= $label ?>">E-mail</label>
                        <input id="guarda_outro_email" type="email" name="guarda_outro_email" value="<?= $gv('outro_email') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                    </div>
                    <div>
                        <label for="guarda_reside_com" class="<?= $label ?>">Onde o aluno mora na rotina</label>
                        <select id="guarda_reside_com" name="guarda_reside_com" class="<?= $input ?>" <?= $dis ?>>
                            <option value="">Selecione</option>
                            <?php foreach (['responsavel' => 'Com o responsável desta ficha', 'outro' => 'Com o outro responsável', 'alternada' => 'Convive com os dois'] as $valor => $rotulo): ?>
                            <option value="<?= $esc($valor) ?>" <?= ($guarda['reside_com'] ?? '') === $valor ? 'selected' : '' ?>><?= $esc($rotulo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="flex items-start gap-3 text-sm text-gray-700">
                            <input type="checkbox" name="guarda_tem_decisao" value="1" class="mt-0.5 w-5 h-5 rounded border-gray-300" data-guarda-decisao <?= (string) ($guarda['tem_decisao'] ?? '') === '1' ? 'checked' : '' ?> <?= $dis ?>>
                            Existe decisão judicial ou acordo de guarda homologado.
                        </label>
                    </div>
                </div>

                <div class="<?= $mostraArquivo ? '' : 'hidden' ?> rounded-xl border border-gray-200 p-4" data-guarda-bloco="arquivo">
                    <label for="doc-decisao_guarda" class="text-sm font-medium text-gray-800">
                        Decisão, acordo ou termo de guarda <span class="text-red-500 <?= $mostraArquivo ? '' : 'hidden' ?>" data-guarda-arquivo-obrigatorio>*</span>
                    </label>
                    <p class="text-xs text-gray-500 mt-1">PDF, JPG ou PNG.</p>
                    <?php if (!empty($docGuarda['enviado']) && !empty($docGuarda['arquivo_nome'])): ?>
                    <p class="text-xs text-green-700 mt-2"><i class="fa-solid fa-check mr-1"></i><?= $esc($docGuarda['arquivo_nome']) ?></p>
                    <?php endif; ?>
                    <?php if (!$leitura): ?>
                    <input id="doc-decisao_guarda" type="file" name="documentos[decisao_guarda]" accept="image/*,application/pdf"
                           class="mt-3 block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-gray-700">
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <?php $documentosLista = array_values(array_filter($documentos, static fn ($doc) => ($doc['chave'] ?? '') !== 'decisao_guarda')); ?>
        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 <?= $leitura ? '' : 'hidden' ?>" data-passo="5">
            <h2 class="text-base font-semibold text-gray-900 mb-1"><i class="fa-solid fa-paperclip mr-2 fam-texto-primaria"></i>Documentos e envio</h2>
            <?php if ($documentosLista !== []): ?>
            <p class="text-xs text-gray-500 mb-4">PDF, JPG ou PNG. A CIN vale como CPF e RG.</p>
            <ul class="space-y-4 mb-6">
                <?php foreach ($documentosLista as $doc):
                    $chave = (string) ($doc['chave'] ?? '');
                    $enviado = !empty($doc['enviado']);
                    $recusado = ($doc['situacao'] ?? '') === 'recusado';
                ?>
                <li class="rounded-xl border <?= $recusado ? 'border-orange-300 bg-orange-50' : 'border-gray-200' ?> p-4">
                    <div class="flex items-start justify-between gap-3">
                        <label for="doc-<?= $esc($chave) ?>" class="text-sm font-medium text-gray-800">
                            <?= $esc($doc['rotulo'] ?? $chave) ?>
                            <?php if (!empty($doc['obrigatorio'])): ?><span class="text-red-500">*</span><?php endif; ?>
                        </label>
                        <?php if ($recusado): ?>
                        <span class="shrink-0 text-xs px-2 py-0.5 rounded-full bg-orange-100 text-orange-700">Reenviar</span>
                        <?php elseif ($enviado): ?>
                        <span class="shrink-0 text-xs px-2 py-0.5 rounded-full bg-green-100 text-green-700"><i class="fa-solid fa-check mr-1"></i>Enviado</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($enviado && !empty($doc['arquivo_nome'])): ?>
                    <p class="text-xs text-gray-500 mt-1 truncate"><i class="fa-regular fa-file mr-1"></i><?= $esc($doc['arquivo_nome']) ?></p>
                    <?php endif; ?>
                    <?php if (!$leitura): ?>
                    <input id="doc-<?= $esc($chave) ?>" type="file" name="documentos[<?= $esc($chave) ?>]" accept="image/*,application/pdf"
                           class="mt-3 block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-gray-700">
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <?php if (!$leitura): ?>
            <div class="space-y-3">
                <label class="flex items-start gap-3 text-sm text-gray-700">
                    <input type="checkbox" name="declaro_veracidade" value="1" class="mt-0.5 w-5 h-5 rounded border-gray-300">
                    Declaro que as informações são verdadeiras. (Obrigatório para enviar à escola.)
                </label>
                <button type="submit" name="acao" value="enviar" class="fam-cta w-full flex items-center justify-center gap-2 py-3.5 rounded-xl font-semibold transition">
                    <i class="fa-solid fa-paper-plane"></i> Enviar para a escola
                </button>
                <button type="submit" name="acao" value="salvar" formnovalidate class="w-full flex items-center justify-center gap-2 py-3 rounded-xl font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50 transition">
                    <i class="fa-regular fa-floppy-disk"></i> Salvar e continuar depois
                </button>
            </div>
            <?php endif; ?>
        </section>

        <?php if (!$leitura): ?>
        <div class="sticky bottom-0 -mx-1 px-1 pt-2 pb-1 bg-gradient-to-t from-white via-white to-transparent" id="ficha-nav">
            <div class="bg-white border border-gray-200 rounded-2xl shadow-sm p-3 flex gap-3">
                <button type="button" id="ficha-voltar" class="flex-1 py-3 rounded-xl border border-gray-300 text-gray-700 font-medium hidden">Voltar</button>
                <button type="button" id="ficha-continuar" class="fam-cta flex-[2] py-3 rounded-xl font-semibold">Continuar</button>
                <button type="submit" name="acao" value="salvar" formnovalidate id="ficha-salvar-rapido" class="hidden flex-1 py-3 rounded-xl border border-gray-300 text-gray-700 font-medium text-sm">Salvar</button>
            </div>
        </div>
        <?php endif; ?>
    </form>
</div>

<?php if (!$leitura): ?>
<template id="tpl-familiar">
    <div class="rounded-xl border border-gray-200 p-4 space-y-4" data-familiar-extra>
        <div class="flex items-center justify-between gap-3">
            <h3 class="text-sm font-semibold text-gray-800">Responsável extra</h3>
            <button type="button" class="text-xs text-red-600" data-remover-familiar>Remover</button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2">
                <label class="<?= $label ?>">Nome</label>
                <input type="text" data-name="nome" maxlength="150" class="<?= $input ?>">
            </div>
            <div>
                <label class="<?= $label ?>">Parentesco</label>
                <select data-name="parentesco" class="<?= $input ?>">
                    <option value="">Selecione</option>
                    <?php foreach ($parentescos as $valor => $rotulo): ?>
                    <option value="<?= $esc($valor) ?>"><?= $esc($rotulo) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="<?= $label ?>">Celular</label>
                <input type="tel" data-name="telefone" maxlength="20" class="<?= $input ?>">
            </div>
            <div class="sm:col-span-2">
                <label class="<?= $label ?>">E-mail</label>
                <input type="email" data-name="email" maxlength="150" class="<?= $input ?>">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-6 gap-4" data-endereco-bloco="familiar_novo">
            <div class="sm:col-span-6">
                <button type="button" class="text-sm font-medium fam-texto-primaria hover:underline" data-usar-endereco-aluno="familiar_novo">
                    <i class="fa-solid fa-copy mr-1"></i> Usar endereço do aluno
                </button>
            </div>
            <div class="sm:col-span-2">
                <label class="<?= $label ?>">CEP</label>
                <input type="text" data-name="end_cep" maxlength="9" inputmode="numeric" data-cep class="<?= $input ?>">
                <p class="text-xs text-gray-500 mt-1" data-cep-status></p>
            </div>
            <div class="sm:col-span-4">
                <label class="<?= $label ?>">Rua</label>
                <input type="text" data-name="endereco" maxlength="200" data-end-rua class="<?= $input ?>">
            </div>
            <div class="sm:col-span-2">
                <label class="<?= $label ?>">Número</label>
                <input type="text" data-name="end_numero" maxlength="20" data-end-numero class="<?= $input ?>">
            </div>
            <div class="sm:col-span-4">
                <label class="<?= $label ?>">Complemento</label>
                <input type="text" data-name="end_complemento" maxlength="100" data-end-complemento class="<?= $input ?>">
            </div>
            <div class="sm:col-span-3">
                <label class="<?= $label ?>">Bairro</label>
                <input type="text" data-name="end_bairro" maxlength="100" data-end-bairro class="<?= $input ?>">
            </div>
            <div class="sm:col-span-2">
                <label class="<?= $label ?>">Cidade</label>
                <input type="text" data-name="end_cidade" maxlength="100" data-end-cidade class="<?= $input ?>">
            </div>
            <div class="sm:col-span-1">
                <label class="<?= $label ?>">UF</label>
                <select data-name="end_uf" data-end-uf class="<?= $input ?>">
                    <option value=""></option>
                    <?php foreach ($ufs as $uf): ?>
                    <option value="<?= $uf ?>"><?= $uf ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>
</template>
<script>
(function () {
    var passosNomes = <?= json_encode($passos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var total = passosNomes.length;
    var atual = 0;
    var form = document.getElementById('ficha-form');
    if (!form) return;

    function digitos(v) { return String(v || '').replace(/\D/g, '').slice(0, 8); }
    function mascaraCep(v) {
        var d = digitos(v);
        return d.length > 5 ? d.slice(0, 5) + '-' + d.slice(5) : d;
    }
    function alunoEndereco() {
        return {
            cep: document.getElementById('aluno_cep') ? document.getElementById('aluno_cep').value : (document.querySelector('[data-endereco-bloco="aluno"] [data-cep]') || {}).value || '',
            rua: (document.querySelector('[data-endereco-bloco="aluno"] [data-end-rua]') || {}).value || '',
            numero: (document.querySelector('[data-endereco-bloco="aluno"] [data-end-numero]') || {}).value || '',
            complemento: (document.querySelector('[data-endereco-bloco="aluno"] [data-end-complemento]') || {}).value || '',
            bairro: (document.querySelector('[data-endereco-bloco="aluno"] [data-end-bairro]') || {}).value || '',
            cidade: (document.querySelector('[data-endereco-bloco="aluno"] [data-end-cidade]') || {}).value || '',
            uf: (document.querySelector('[data-endereco-bloco="aluno"] [data-end-uf]') || {}).value || ''
        };
    }
    function copiarEnderecoAluno(bloco) {
        if (!bloco) return;
        var src = alunoEndereco();
        var map = {
            '[data-cep]': src.cep,
            '[data-end-rua]': src.rua,
            '[data-end-numero]': src.numero,
            '[data-end-complemento]': src.complemento,
            '[data-end-bairro]': src.bairro,
            '[data-end-cidade]': src.cidade,
            '[data-end-uf]': src.uf
        };
        Object.keys(map).forEach(function (sel) {
            var el = bloco.querySelector(sel);
            if (el) el.value = map[sel] || '';
        });
    }
    function ligarCep(input) {
        if (!input || input.dataset.cepBound) return;
        input.dataset.cepBound = '1';
        var bloco = input.closest('[data-endereco-bloco]');
        var status = bloco ? bloco.querySelector('[data-cep-status]') : null;
        var ultimo = '';
        function buscar() {
            var d = digitos(input.value);
            input.value = mascaraCep(d);
            if (d.length !== 8 || d === ultimo) return;
            ultimo = d;
            if (status) status.textContent = 'Buscando CEP...';
            fetch('https://viacep.com.br/ws/' + d + '/json/')
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data || data.erro) {
                        ultimo = '';
                        if (status) status.textContent = 'CEP não encontrado.';
                        return;
                    }
                    if (!bloco) return;
                    var rua = bloco.querySelector('[data-end-rua]');
                    var bairro = bloco.querySelector('[data-end-bairro]');
                    var cidade = bloco.querySelector('[data-end-cidade]');
                    var uf = bloco.querySelector('[data-end-uf]');
                    var numero = bloco.querySelector('[data-end-numero]');
                    if (rua && data.logradouro) rua.value = data.logradouro;
                    if (bairro && data.bairro) bairro.value = data.bairro;
                    if (cidade && data.localidade) cidade.value = data.localidade;
                    if (uf && data.uf) uf.value = data.uf;
                    if (status) status.textContent = 'Endereço preenchido. Informe o número.';
                    if (numero && !numero.value) numero.focus();
                })
                .catch(function () {
                    ultimo = '';
                    if (status) status.textContent = 'Não foi possível consultar o CEP agora.';
                });
        }
        input.value = mascaraCep(input.value);
        input.addEventListener('input', buscar);
        input.addEventListener('blur', buscar);
    }
    document.querySelectorAll('[data-cep]').forEach(ligarCep);

    form.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-usar-endereco-aluno]');
        if (btn) {
            ev.preventDefault();
            copiarEnderecoAluno(btn.closest('[data-endereco-bloco]'));
            return;
        }
        var rem = ev.target.closest('[data-remover-familiar]');
        if (rem) {
            ev.preventDefault();
            var card = rem.closest('[data-familiar-extra]');
            if (card) card.remove();
            reindexFamiliares();
        }
    });

    function reindexFamiliares() {
        var host = document.getElementById('familiares-extras');
        if (!host) return;
        host.querySelectorAll('[data-familiar-extra]').forEach(function (card, i) {
            card.querySelectorAll('[data-name], [name^="familiares["]').forEach(function (el) {
                var campo = el.getAttribute('data-name') || (el.name || '').replace(/^familiares\[\d+\]\[([^\]]+)\]$/, '$1');
                if (!campo) return;
                el.setAttribute('data-name', campo);
                el.name = 'familiares[' + i + '][' + campo + ']';
            });
            var bloco = card.querySelector('[data-endereco-bloco]');
            if (bloco) bloco.setAttribute('data-endereco-bloco', 'familiar_' + i);
            var usar = card.querySelector('[data-usar-endereco-aluno]');
            if (usar) usar.setAttribute('data-usar-endereco-aluno', 'familiar_' + i);
        });
    }

    var addBtn = document.getElementById('ficha-add-familiar');
    var tpl = document.getElementById('tpl-familiar');
    if (addBtn && tpl) {
        addBtn.addEventListener('click', function () {
            var host = document.getElementById('familiares-extras');
            if (!host) return;
            var node = tpl.content.cloneNode(true);
            host.appendChild(node);
            reindexFamiliares();
            host.querySelectorAll('[data-cep]').forEach(ligarCep);
        });
    }

    function mostrarPasso(n) {
        atual = Math.max(0, Math.min(total - 1, n));
        form.querySelectorAll('[data-passo]').forEach(function (sec) {
            var i = parseInt(sec.getAttribute('data-passo'), 10);
            sec.classList.toggle('hidden', i !== atual);
        });
        document.querySelectorAll('[data-passo-barra]').forEach(function (bar) {
            var i = parseInt(bar.getAttribute('data-passo-barra'), 10);
            bar.style.width = i <= atual ? '100%' : '0%';
        });
        var rotulo = document.getElementById('ficha-passo-atual');
        var nome = document.getElementById('ficha-passo-nome');
        if (rotulo) rotulo.textContent = String(atual + 1);
        if (nome) nome.textContent = passosNomes[atual] || '';
        var voltar = document.getElementById('ficha-voltar');
        var continuar = document.getElementById('ficha-continuar');
        var nav = document.getElementById('ficha-nav');
        if (voltar) voltar.classList.toggle('hidden', atual === 0);
        if (continuar) continuar.classList.toggle('hidden', atual === total - 1);
        if (nav) nav.classList.toggle('hidden', atual === total - 1);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function validarPassoAtual() {
        var sec = form.querySelector('[data-passo="' + atual + '"]');
        if (!sec) return true;
        var campos = sec.querySelectorAll('input, select, textarea');
        for (var i = 0; i < campos.length; i++) {
            var el = campos[i];
            if (el.disabled || el.type === 'hidden' || el.type === 'file') continue;
            if (typeof el.checkValidity === 'function' && !el.checkValidity()) {
                el.reportValidity();
                return false;
            }
        }
        if (atual === 1) {
            var mae = document.getElementById('aluno_nome_mae');
            var pai = document.getElementById('aluno_nome_pai');
            if (mae && !String(mae.value || '').trim()) {
                mae.setCustomValidity('Informe o nome da mãe.');
                mae.reportValidity();
                mae.setCustomValidity('');
                return false;
            }
            if (pai && !String(pai.value || '').trim()) {
                pai.setCustomValidity('Informe o nome do pai.');
                pai.reportValidity();
                pai.setCustomValidity('');
                return false;
            }
        }
        if (atual === 2) {
            ['resp_nome', 'resp_cpf', 'resp_email', 'resp_telefone'].forEach(function () {});
            var obrig = ['resp_nome', 'resp_cpf', 'resp_email', 'resp_telefone'];
            for (var j = 0; j < obrig.length; j++) {
                var c = document.getElementById(obrig[j]);
                if (c && !String(c.value || '').trim()) {
                    c.setCustomValidity('Preencha este campo.');
                    c.reportValidity();
                    c.setCustomValidity('');
                    return false;
                }
            }
        }
        return true;
    }

    var btnVoltar = document.getElementById('ficha-voltar');
    var btnContinuar = document.getElementById('ficha-continuar');
    if (btnVoltar) btnVoltar.addEventListener('click', function () { mostrarPasso(atual - 1); });
    if (btnContinuar) btnContinuar.addEventListener('click', function () {
        if (!validarPassoAtual()) return;
        mostrarPasso(atual + 1);
    });

    // Guarda
    var tipo = document.getElementById('guarda_tipo');
    if (tipo) {
        var decisao = document.querySelector('[data-guarda-decisao]');
        function bloco(nome, mostrar) {
            document.querySelectorAll('[data-guarda-bloco="' + nome + '"]').forEach(function (el) {
                el.classList.toggle('hidden', !mostrar);
            });
            document.querySelectorAll('[data-guarda-aviso="' + nome + '"]').forEach(function (el) {
                el.classList.toggle('hidden', !mostrar);
            });
        }
        function atualizarGuarda() {
            var valor = tipo.value;
            var compartilhada = valor === 'compartilhada';
            var quem = valor === 'unilateral' || valor === 'terceiro';
            var temDecisao = !!(decisao && decisao.checked);
            bloco('conjunta', valor === 'conjunta');
            bloco('compartilhada', compartilhada);
            bloco('unilateral', valor === 'unilateral');
            bloco('terceiro', valor === 'terceiro');
            bloco('quem', quem);
            bloco('arquivo', quem || (compartilhada && temDecisao));
            var marca = document.querySelector('[data-guarda-arquivo-obrigatorio]');
            if (marca) marca.classList.toggle('hidden', !(quem || (compartilhada && temDecisao)));
        }
        tipo.addEventListener('change', atualizarGuarda);
        if (decisao) decisao.addEventListener('change', atualizarGuarda);
        atualizarGuarda();
    }

    var marca = document.querySelector('[data-outro-pagante]');
    var campos = document.querySelector('[data-outro-pagante-campos]');
    if (marca && campos) {
        function atualizarPagante() { campos.classList.toggle('hidden', !marca.checked); }
        marca.addEventListener('change', atualizarPagante);
        atualizarPagante();
    }

    mostrarPasso(0);
})();
</script>
<?php endif; ?>
