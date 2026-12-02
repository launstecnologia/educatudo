<?php
/**
 * Ficha de matrícula preenchida pela família (mobile first).
 *
 * Variáveis:
 * - $processo             ['aluno_nome','serie_turma'?]
 * - $ficha                valores atuais (mesmas chaves dos name= abaixo, colunas de matricula_processos)
 * - $documentos_exigidos  list de ['chave','rotulo','obrigatorio'(bool),'enviado'(bool)?,'arquivo_nome'?,'situacao'?]
 * - $pendencias           list de ['descricao'] (abertas)
 * - $erros                list<string>
 * - $somente_leitura      bool — ficha já enviada para análise
 * - $url_salvar           POST multipart; campo `acao` = salvar | enviar
 * - $url_portal
 * - $csrf_token, $mensagem_ok?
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

$input = 'fam-input w-full border border-gray-300 rounded-xl px-4 py-3 text-base bg-white disabled:bg-gray-50 disabled:text-gray-500';
$label = 'block text-sm font-medium text-gray-700 mb-1.5';
$ufs = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
$parentescos = ['mae' => 'Mãe', 'pai' => 'Pai', 'avo' => 'Avó/Avô', 'tio' => 'Tia/Tio', 'responsavel_legal' => 'Responsável legal', 'outro' => 'Outro'];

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
        <p class="text-xs text-gray-500 mt-2">Você pode salvar e continuar depois. Campos com <span class="text-red-500">*</span> são obrigatórios para enviar.</p>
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

    <form method="POST" action="<?= $esc($url_salvar ?? '') ?>" enctype="multipart/form-data" class="space-y-4">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">

        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5">
            <h2 class="text-base font-semibold text-gray-900 mb-4"><i class="fa-solid fa-child mr-2 fam-texto-primaria"></i>Dados do aluno</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label for="aluno_nome" class="<?= $label ?>">Nome completo <span class="text-red-500">*</span></label>
                    <input id="aluno_nome" type="text" name="aluno_nome" value="<?= $v('aluno_nome') ?>" maxlength="150" autocomplete="off" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div>
                    <label for="aluno_data_nasc" class="<?= $label ?>">Data de nascimento <span class="text-red-500">*</span></label>
                    <input id="aluno_data_nasc" type="date" name="aluno_data_nasc" value="<?= $v('aluno_data_nasc') ?>" class="<?= $input ?>" <?= $dis ?>>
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
                <div>
                    <label for="aluno_nome_mae" class="<?= $label ?>">Nome da mãe <span class="text-red-500">*</span></label>
                    <input id="aluno_nome_mae" type="text" name="aluno_nome_mae" value="<?= $v('aluno_nome_mae') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div>
                    <label for="aluno_nome_pai" class="<?= $label ?>">Nome do pai <span class="text-red-500">*</span></label>
                    <input id="aluno_nome_pai" type="text" name="aluno_nome_pai" value="<?= $v('aluno_nome_pai') ?>" maxlength="150" class="<?= $input ?>" <?= $dis ?>>
                </div>
            </div>
        </section>

        <?php
        $saude = is_array($saude ?? null) ? $saude : [];
        $sv = static fn (string $c) => htmlspecialchars((string) ($saude[$c] ?? ''), ENT_QUOTES, 'UTF-8');
        $tiposSangue = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
        ?>
        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5">
            <h2 class="text-base font-semibold text-gray-900 mb-1"><i class="fa-solid fa-heart-pulse mr-2 fam-texto-primaria"></i>Saúde do aluno</h2>
            <p class="text-xs text-gray-500 mb-4">As mesmas informações do cadastro do aluno. Servem para emergência e para a rotina da escola. Se não houver alergia ou restrição, escreva “Nenhuma”.</p>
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

        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5">
            <h2 class="text-base font-semibold text-gray-900 mb-4"><i class="fa-solid fa-house mr-2 fam-texto-primaria"></i>Endereço</h2>
            <div class="grid grid-cols-1 sm:grid-cols-6 gap-4">
                <div class="sm:col-span-2">
                    <label for="aluno_end_cep" class="<?= $label ?>">CEP <span class="text-red-500">*</span></label>
                    <input id="aluno_end_cep" type="text" name="aluno_end_cep" value="<?= $v('aluno_end_cep') ?>" maxlength="9" inputmode="numeric" autocomplete="postal-code" placeholder="00000-000" class="<?= $input ?>" <?= $dis ?>>
                    <?php if (!$leitura): ?><p id="aluno-cep-status" class="text-xs text-gray-500 mt-1"></p><?php endif; ?>
                </div>
                <div class="sm:col-span-4">
                    <label for="aluno_endereco" class="<?= $label ?>">Rua <span class="text-red-500">*</span></label>
                    <input id="aluno_endereco" type="text" name="aluno_endereco" value="<?= $v('aluno_endereco') ?>" maxlength="200" autocomplete="address-line1" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div class="sm:col-span-2">
                    <label for="aluno_end_numero" class="<?= $label ?>">Número <span class="text-red-500">*</span></label>
                    <input id="aluno_end_numero" type="text" name="aluno_end_numero" value="<?= $v('aluno_end_numero') ?>" maxlength="20" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div class="sm:col-span-4">
                    <label for="aluno_end_complemento" class="<?= $label ?>">Complemento</label>
                    <input id="aluno_end_complemento" type="text" name="aluno_end_complemento" value="<?= $v('aluno_end_complemento') ?>" maxlength="100" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div class="sm:col-span-3">
                    <label for="aluno_end_bairro" class="<?= $label ?>">Bairro <span class="text-red-500">*</span></label>
                    <input id="aluno_end_bairro" type="text" name="aluno_end_bairro" value="<?= $v('aluno_end_bairro') ?>" maxlength="100" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div class="sm:col-span-2">
                    <label for="aluno_end_cidade" class="<?= $label ?>">Cidade <span class="text-red-500">*</span></label>
                    <input id="aluno_end_cidade" type="text" name="aluno_end_cidade" value="<?= $v('aluno_end_cidade') ?>" maxlength="100" autocomplete="address-level2" class="<?= $input ?>" <?= $dis ?>>
                </div>
                <div class="sm:col-span-1">
                    <label for="aluno_end_uf" class="<?= $label ?>">UF <span class="text-red-500">*</span></label>
                    <select id="aluno_end_uf" name="aluno_end_uf" class="<?= $input ?>" <?= $dis ?>>
                        <option value=""></option>
                        <?php foreach ($ufs as $uf): ?>
                        <option value="<?= $uf ?>" <?= ($ficha['aluno_end_uf'] ?? '') === $uf ? 'selected' : '' ?>><?= $uf ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </section>

        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5">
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
            <?php $pagante = is_array($outro_pagante ?? null) ? $outro_pagante : []; ?>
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

        <?php
        $guarda = is_array($guarda ?? null) ? $guarda : [];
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
        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5">
            <h2 class="text-base font-semibold text-gray-900 mb-1"><i class="fa-solid fa-scale-balanced mr-2 fam-texto-primaria"></i>Guarda do aluno</h2>
            <p class="text-xs text-gray-500 mb-4">A escola precisa saber com quem o aluno fica e se existe uma decisão. Na guarda compartilhada, pai e mãe continuam podendo acompanhar a vida escolar.</p>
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
                <p class="text-sm text-gray-600 hidden" data-guarda-aviso="unilateral">Anexe a decisão que define a guarda. O outro genitor, se não estiver impedido pela Justiça, ainda pode pedir informações da escola.</p>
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
                    <p class="text-xs text-gray-500 mt-1">PDF, JPG ou PNG. Pode tirar foto pelo celular.</p>
                    <?php if (!empty($docGuarda['enviado']) && !empty($docGuarda['arquivo_nome'])): ?>
                    <p class="text-xs text-green-700 mt-2"><i class="fa-solid fa-check mr-1"></i><?= $esc($docGuarda['arquivo_nome']) ?></p>
                    <?php endif; ?>
                    <?php if (!$leitura): ?>
                    <input id="doc-decisao_guarda" type="file" name="documentos[decisao_guarda]"
                           accept="image/*,application/pdf"
                           class="mt-3 block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-gray-700">
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <?php
        $documentosLista = array_values(array_filter($documentos, static fn ($doc) => ($doc['chave'] ?? '') !== 'decisao_guarda'));
        ?>
        <?php if ($documentosLista !== []): ?>
        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5">
            <h2 class="text-base font-semibold text-gray-900 mb-1"><i class="fa-solid fa-paperclip mr-2 fam-texto-primaria"></i>Documentos</h2>
            <p class="text-xs text-gray-500 mb-4">PDF, JPG ou PNG. No celular, toque no campo e escolha Tirar foto ou a galeria. A CIN é o documento novo de identidade e já vale como CPF e RG: se enviar a CIN no primeiro item, o RG pode ficar em branco.</p>
            <ul class="space-y-4">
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
                    <input id="doc-<?= $esc($chave) ?>" type="file" name="documentos[<?= $esc($chave) ?>]"
                           accept="image/*,application/pdf"
                           class="mt-3 block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-gray-700">
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php endif; ?>

        <?php if (!$leitura): ?>
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 space-y-3">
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
    </form>
</div>
<?php if (!$leitura): ?>
<script>
(function () {
    var cep = document.getElementById('aluno_end_cep');
    var status = document.getElementById('aluno-cep-status');
    if (!cep) return;
    var ultimo = '';
    function digitos(v) { return String(v || '').replace(/\D/g, '').slice(0, 8); }
    function mascara(v) {
        var d = digitos(v);
        return d.length > 5 ? d.slice(0, 5) + '-' + d.slice(5) : d;
    }
    function preencher(data) {
        var rua = document.getElementById('aluno_endereco');
        var bairro = document.getElementById('aluno_end_bairro');
        var cidade = document.getElementById('aluno_end_cidade');
        var uf = document.getElementById('aluno_end_uf');
        var numero = document.getElementById('aluno_end_numero');
        if (rua && data.logradouro) rua.value = data.logradouro;
        if (bairro && data.bairro) bairro.value = data.bairro;
        if (cidade && data.localidade) cidade.value = data.localidade;
        if (uf && data.uf) uf.value = data.uf;
        if (status) status.textContent = 'Endereço preenchido. Informe o número.';
        if (numero && !numero.value) numero.focus();
    }
    function buscar() {
        var d = digitos(cep.value);
        cep.value = mascara(d);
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
                preencher(data);
            })
            .catch(function () {
                ultimo = '';
                if (status) status.textContent = 'Não foi possível consultar o CEP agora.';
            });
    }
    cep.value = mascara(cep.value);
    cep.addEventListener('input', buscar);
    cep.addEventListener('blur', buscar);
})();
(function () {
    var tipo = document.getElementById('guarda_tipo');
    if (!tipo) return;
    var decisao = document.querySelector('[data-guarda-decisao]');
    function bloco(nome, mostrar) {
        document.querySelectorAll('[data-guarda-bloco="' + nome + '"]').forEach(function (el) {
            el.classList.toggle('hidden', !mostrar);
        });
        document.querySelectorAll('[data-guarda-aviso="' + nome + '"]').forEach(function (el) {
            el.classList.toggle('hidden', !mostrar);
        });
    }
    function atualizar() {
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
    tipo.addEventListener('change', atualizar);
    if (decisao) decisao.addEventListener('change', atualizar);
    atualizar();
})();
(function () {
    var marca = document.querySelector('[data-outro-pagante]');
    var campos = document.querySelector('[data-outro-pagante-campos]');
    if (!marca || !campos) return;
    function atualizar() { campos.classList.toggle('hidden', !marca.checked); }
    marca.addEventListener('change', atualizar);
    atualizar();
})();
</script>
<?php endif; ?>
