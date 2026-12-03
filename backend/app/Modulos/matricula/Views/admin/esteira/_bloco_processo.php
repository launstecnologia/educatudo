<?php
/**
 * Bloco da esteira dentro de admin/show.php (só para fluxo = 'esteira').
 *
 * Variáveis herdadas de show.php:
 * - $enrollment, $csrf_token, $esc, $fmtDt
 * - $esteira (opcional)      ['status','proximo_passo','sla_texto','sla_atrasado','acoes' (list<string>)?,
 *                             'link_familia'?,'reserva_expira_em'?]
 * - $interacoes (opcional)   list de ['tipo','descricao','autor'?,'criado_em']
 * - $assinaturas (opcional)  list de ['documento' (termo|contrato),'assinante_nome'?,'assinante_email'?,
 *                             'status' (pendente|assinado|bloqueado|expirado),'assinado_em'?,'ip'?]
 *
 * POST: /admin/matricula/esteira/{id}/{termo/enviar|ficha/liberar|contrato/preparar|efetivar|encerrar}
 */
$esteira = is_array($esteira ?? null) ? $esteira : [];
$interacoes = is_array($interacoes ?? null) ? $interacoes : [];
$assinaturas = is_array($assinaturas ?? null) ? $assinaturas : [];

$idProcesso = (int) ($enrollment['id'] ?? 0);
$baseEsteira = URL . '/admin/matricula/esteira/' . $idProcesso;
$statusEsteira = (string) ($esteira['status'] ?? ($enrollment['status_esteira'] ?? ($enrollment['status'] ?? '')));

$rotulosEsteira = [
    'visita_registrada'      => ['Visita registrada', 'bg-gray-100 text-gray-700', 'Visita'],
    'aguardando_aprovacao'   => ['Aguardando aprovação', 'bg-yellow-100 text-yellow-800', 'Visita'],
    'termo_enviado'          => ['Termo enviado', 'bg-blue-100 text-blue-700', 'Reserva'],
    'vaga_reservada'         => ['Vaga reservada', 'bg-indigo-100 text-indigo-700', 'Reserva'],
    'ficha_em_preenchimento' => ['Ficha em preenchimento', 'bg-blue-100 text-blue-700', 'Ficha'],
    'pendencia_familia'      => ['Pendência da família', 'bg-orange-100 text-orange-700', 'Ficha'],
    'em_analise'             => ['Em análise', 'bg-purple-100 text-purple-700', 'Análise'],
    'contrato_em_revisao'    => ['Contrato em revisão', 'bg-yellow-100 text-yellow-800', 'Contrato'],
    'contrato_enviado'       => ['Contrato enviado', 'bg-blue-100 text-blue-700', 'Contrato'],
    'assinado_familia'       => ['Assinado pela família', 'bg-teal-100 text-teal-700', 'Contrato'],
    'contrato_assinado'      => ['Contrato assinado', 'bg-emerald-100 text-emerald-700', 'Contrato'],
    'matricula_efetivada'    => ['Matriculado', 'bg-green-100 text-green-700', 'Matriculado'],
    'reserva_expirada'       => ['Reserva expirada', 'bg-red-100 text-red-700', 'Encerrado'],
    'desistencia'            => ['Desistência', 'bg-red-100 text-red-700', 'Encerrado'],
    'nao_aprovada'           => ['Não aprovada', 'bg-red-100 text-red-700', 'Encerrado'],
    'cancelada'              => ['Cancelada', 'bg-red-100 text-red-700', 'Encerrado'],
];
[$rotuloStatus, $corStatus, $colunaStatus] = $rotulosEsteira[$statusEsteira] ?? [$statusEsteira, 'bg-gray-100 text-gray-700', ''];
$terminal = in_array($statusEsteira, ['reserva_expirada', 'desistencia', 'nao_aprovada', 'cancelada', 'matricula_efetivada'], true);

// Ações sugeridas por estado; o backend pode restringir via $esteira['acoes'].
$acoesPorStatus = [
    'visita_registrada'      => ['enviar_termo'],
    'termo_enviado'          => ['enviar_termo'],
    'vaga_reservada'         => ['liberar_ficha'],
    'ficha_em_preenchimento' => ['ir_analise'],
    'pendencia_familia'      => ['ir_analise'],
    'em_analise'             => ['ir_analise'],
    'contrato_em_revisao'    => ['preparar_contrato'],
    'contrato_enviado'       => ['preparar_contrato'],
    'assinado_familia'       => ['efetivar'],
    'contrato_assinado'      => ['efetivar'],
];
$acoes = isset($esteira['acoes']) && is_array($esteira['acoes'])
    ? array_values(array_map('strval', $esteira['acoes']))
    : ($acoesPorStatus[$statusEsteira] ?? []);
if (!$terminal && !isset($esteira['acoes'])) {
    $acoes[] = 'encerrar';
}

$faseReserva = in_array($statusEsteira, ['visita_registrada', 'aguardando_aprovacao', 'termo_enviado', 'vaga_reservada'], true);
$definicaoAcoes = [
    'enviar_termo'      => [
        'POST',
        '/termo/enviar',
        $statusEsteira === 'termo_enviado' ? 'Reenviar termo ao responsável' : 'Enviar termo ao responsável',
        'fa-paper-plane',
    ],
    'liberar_ficha'     => ['POST', '/ficha/liberar', 'Liberar ficha', 'fa-unlock'],
    'ir_analise'        => ['GET', '/analise', 'Ir para análise', 'fa-clipboard-check'],
    'preparar_contrato' => ['POST', '/contrato/preparar', $statusEsteira === 'contrato_enviado' ? 'Reenviar contrato' : 'Preparar contrato', 'fa-file-signature'],
    'efetivar'          => ['POST', '/efetivar', 'Efetivar matrícula', 'fa-circle-check'],
];
$entradaEsteira = is_array($esteira['entrada'] ?? null) ? $esteira['entrada'] : null;
$whatsappUrl = trim((string) ($esteira['whatsapp_url'] ?? ''));
$formaEntrada = strtolower((string) ($entradaEsteira['forma'] ?? ''));
$canalEntrada = strtolower((string) ($entradaEsteira['canal'] ?? ''));
$rotulosFormaEntrada = [
    'pix' => 'PIX',
    'cartao' => 'Cartão',
    'boleto' => 'Boleto',
    'dinheiro' => 'Dinheiro',
];
$rotulosPagamento = [
    'nao_solicitado' => ['Não gerado', 'bg-gray-100 text-gray-600'],
    'aguardando'     => ['Aguardando pagamento', 'bg-yellow-100 text-yellow-800'],
    'pago'           => ['Pago', 'bg-green-100 text-green-700'],
    'dispensado'     => ['Dispensado', 'bg-gray-100 text-gray-600'],
];
$rotuloFormaAtual = $rotulosFormaEntrada[$formaEntrada] ?? '';
if ($formaEntrada === 'cartao' && $canalEntrada === 'maquininha') {
    $rotuloFormaAtual = 'Cartão na maquininha';
} elseif ($formaEntrada === 'cartao' && $canalEntrada === 'link') {
    $rotuloFormaAtual = 'Link de pagamento';
}
if ($rotuloFormaAtual !== '') {
    if (($entradaEsteira['status'] ?? '') === 'aguardando') {
        $rotulosPagamento['aguardando'] = ['Aguardando ' . $rotuloFormaAtual, 'bg-yellow-100 text-yellow-800'];
    } elseif (($entradaEsteira['status'] ?? '') === 'pago') {
        $rotulosPagamento['pago'] = ['Pago (' . $rotuloFormaAtual . ')', 'bg-green-100 text-green-700'];
    }
}
$acaoPrincipal = null;
foreach ($acoes as $a) {
    if (isset($definicaoAcoes[$a])) {
        $acaoPrincipal = $a;
        break;
    }
}

$rotulosAssinatura = [
    'pendente'  => ['Aguardando código', 'bg-yellow-100 text-yellow-800'],
    'assinado'  => ['Assinado', 'bg-green-100 text-green-700'],
    'bloqueado' => ['Bloqueado', 'bg-red-100 text-red-700'],
    'expirado'  => ['Expirado', 'bg-gray-100 text-gray-700'],
];
$iconesInteracao = [
    'status'     => 'fa-arrow-right-arrow-left',
    'email'      => 'fa-envelope',
    'assinatura' => 'fa-signature',
    'documento'  => 'fa-file-arrow-up',
    'pendencia'  => 'fa-flag',
    'nota'       => 'fa-comment',
    'desconto'   => 'fa-percent',
    'whatsapp'   => 'fa-phone',
    'sistema'    => 'fa-gear',
];
$classeOutline = 'inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors';
$assinaturasVisiveis = $assinaturas;
if ($faseReserva && $assinaturas !== []) {
    $ativas = array_values(array_filter($assinaturas, static fn ($a) => ($a['status'] ?? '') !== 'expirado'));
    $assinaturasVisiveis = $ativas !== [] ? $ativas : array_slice($assinaturas, 0, 1);
}
?>
<div id="esteira-processo" class="mb-4 rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
        <div class="flex items-center gap-3 min-w-0">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary text-white">
                <i class="fa-solid <?= $faseReserva ? 'fa-handshake' : 'fa-table-columns' ?>" aria-hidden="true"></i>
            </span>
            <div>
                <p class="text-sm font-semibold text-gray-900"><?= $faseReserva ? 'Reserva de vaga' : 'Esteira de Matrícula' ?></p>
                <p class="text-sm text-gray-500 mt-0.5">
                    <?= $colunaStatus !== '' ? 'Etapa ' . $esc($colunaStatus) . ' · ' : '' ?>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?= $corStatus ?>"><?= $esc($rotuloStatus) ?></span>
                </p>
            </div>
        </div>
        <a href="<?= $esc(URL . '/admin/matricula/esteira') ?>" class="text-sm text-gray-600 hover:text-gray-900">
            Abrir quadro <i class="fa-solid fa-arrow-right ml-1 text-xs"></i>
        </a>
    </div>

    <div class="p-5 space-y-5">
        <?php if ($faseReserva): ?>
        <div class="rounded-lg border border-blue-100 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            <p class="font-semibold">Ainda não é a matrícula.</p>
            <p class="mt-1 text-blue-800/90">
                Agora a secretaria envia o <strong>PIX da entrada</strong> e o <strong>termo de reserva</strong> para o responsável assinar (e-mail e WhatsApp).
                A matrícula só acontece depois, na efetivação.
            </p>
        </div>
        <?php endif; ?>

        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <?php if (!empty($esteira['proximo_passo'])): ?>
                <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">O que fazer agora</p>
                <p class="text-base text-gray-900 mt-1"><?= $esc($esteira['proximo_passo']) ?></p>
                <?php endif; ?>
                <?php if (!empty($esteira['sla_texto'])): ?>
                <p class="mt-2 inline-flex items-center text-xs font-medium px-2 py-0.5 rounded-md <?= !empty($esteira['sla_atrasado']) ? 'bg-red-50 text-red-700 border border-red-100' : 'bg-gray-50 text-gray-500' ?>">
                    <i class="fa-regular fa-clock mr-1.5"></i><?= $esc($esteira['sla_texto']) ?>
                </p>
                <?php endif; ?>
                <?php if (!empty($esteira['reserva_expira_em']) && in_array($statusEsteira, ['termo_enviado', 'vaga_reservada'], true)): ?>
                <p class="mt-2 text-xs text-gray-500">Reserva válida até <?= $esc($fmtDt($esteira['reserva_expira_em'])) ?></p>
                <?php endif; ?>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <?php foreach ($acoes as $a):
                    if (!isset($definicaoAcoes[$a])) continue;
                    [$metodo, $sufixo, $rotulo, $icone] = $definicaoAcoes[$a];
                    $principal = $a === $acaoPrincipal;
                    $classe = $principal
                        ? 'inline-flex items-center px-4 py-2 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm'
                        : $classeOutline;
                ?>
                    <?php if ($metodo === 'GET'): ?>
                    <a href="<?= $esc($baseEsteira . $sufixo) ?>" class="<?= $classe ?>">
                        <i class="fa-solid <?= $icone ?> mr-2"></i><?= $esc($rotulo) ?>
                    </a>
                    <?php else: ?>
                    <form method="POST" action="<?= $esc($baseEsteira . $sufixo) ?>">
                        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                        <button type="submit" class="<?= $classe ?>">
                            <i class="fa-solid <?= $icone ?> mr-2"></i><?= $esc($rotulo) ?>
                        </button>
                    </form>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($whatsappUrl !== ''): ?>
                <a href="<?= $esc($whatsappUrl) ?>" target="_blank" rel="noopener"
                   class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition-colors shadow-sm">
                    <i class="fa-brands fa-whatsapp mr-2"></i>Enviar no WhatsApp
                </a>
                <?php endif; ?>
                <?php if ($statusEsteira === 'aguardando_aprovacao'): ?>
                <a href="<?= $esc(URL . '/admin/matricula/esteira/aprovacoes') ?>" class="<?= $classeOutline ?>">
                    <i class="fa-solid fa-percent mr-2 text-gray-500"></i>Ver aprovação de desconto
                </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($entradaEsteira && !empty($entradaEsteira['tem_entrada'])):
            $stPag = (string) ($entradaEsteira['status'] ?? 'nao_solicitado');
            [$rotPag, $corPag] = $rotulosPagamento[$stPag] ?? [$stPag, 'bg-gray-100 text-gray-600'];
            $pagoEntrada = in_array($stPag, ['pago', 'dispensado'], true);
            $parcelasEntrada = is_array($entradaEsteira['parcelas'] ?? null) ? $entradaEsteira['parcelas'] : [];
            $valorTotalEntrada = (float) ($entradaEsteira['valor_total'] ?? $entradaEsteira['valor'] ?? 0);
            $valorAgoraEntrada = (float) ($entradaEsteira['valor'] ?? 0);
            $mesesCurto = [1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr', 5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago', 9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez'];
        ?>
        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 space-y-3">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Pagamento na reserva</p>
                    <p class="text-xl font-bold text-gray-900 mt-1">
                        R$ <?= number_format($valorAgoraEntrada, 2, ',', '.') ?>
                    </p>
                    <?php if ($valorTotalEntrada > 0 && abs($valorTotalEntrada - $valorAgoraEntrada) > 0.009): ?>
                    <p class="text-xs text-gray-500 mt-1">
                        Total da entrada/matrícula: R$ <?= number_format($valorTotalEntrada, 2, ',', '.') ?>
                    </p>
                    <?php endif; ?>
                    <span class="inline-flex mt-2 px-2 py-0.5 rounded-full text-xs font-medium <?= $corPag ?>"><?= $esc($rotPag) ?></span>
                </div>
                <?php if ($stPag === 'aguardando' && $formaEntrada !== ''): ?>
                <?php
                    $rotuloConfirmar = 'Confirmar pagamento';
                    if ($formaEntrada === 'dinheiro') {
                        $rotuloConfirmar = 'Confirmar que pagou agora';
                    } elseif ($formaEntrada === 'cartao' && $canalEntrada === 'maquininha') {
                        $rotuloConfirmar = 'Confirmar pagamento na maquininha';
                    }
                ?>
                <form method="POST" action="<?= $esc($baseEsteira . '/entrada/pagar') ?>">
                    <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                    <button type="submit" class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-white bg-green-600 hover:bg-green-700 transition-colors shadow-sm">
                        <i class="fa-solid fa-check mr-2"></i><?= $esc($rotuloConfirmar) ?>
                    </button>
                </form>
                <?php endif; ?>
            </div>
            <?php
                $temDataEntrada = false;
                foreach ($parcelasEntrada as $parcData) {
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($parcData['vencimento'] ?? '')) === 1) {
                        $temDataEntrada = true;
                        break;
                    }
                }
            ?>
            <?php if (count($parcelasEntrada) > 1 || $temDataEntrada): ?>
            <div class="rounded-lg border border-indigo-100 bg-white p-3 space-y-2">
                <p class="text-xs font-medium text-indigo-900 uppercase tracking-wide">Cronograma da entrada/matrícula</p>
                <ul class="space-y-1.5 text-sm text-gray-700">
                    <?php foreach ($parcelasEntrada as $idxParc => $parc):
                        $mesParc = (int) ($parc['mes'] ?? 0);
                        $naReservaParc = !empty($parc['na_reserva']);
                        $vencParc = (string) ($parc['vencimento'] ?? '');
                        $dataParc = preg_match('/^\d{4}-\d{2}-\d{2}$/', $vencParc) === 1
                            ? substr($vencParc, 8, 2) . '/' . substr($vencParc, 5, 2) . '/' . substr($vencParc, 0, 4)
                            : '';
                        $quandoParc = $dataParc !== ''
                            ? $dataParc
                            : ($naReservaParc
                                ? 'Na reserva'
                                : ($mesParc >= 1 && $mesParc <= 12
                                    ? ('Mês ' . $mesParc . ' (' . ($mesesCurto[$mesParc] ?? '') . ')')
                                    : ('Parcela ' . ((int) $idxParc + 1))));
                        $pctParc = (float) ($parc['percentual'] ?? 0);
                    ?>
                    <li class="flex justify-between gap-3">
                        <span>
                            <?= $esc($quandoParc) ?>
                            <?php if ($pctParc > 0): ?>
                                · <?= $esc(number_format($pctParc, 2, ',', '.')) ?>%
                            <?php endif; ?>
                            <?php if ($naReservaParc): ?>
                                <span class="text-xs text-indigo-700 font-medium">agora</span>
                            <?php endif; ?>
                        </span>
                        <span class="font-medium whitespace-nowrap">
                            R$ <?= number_format((float) ($parc['valor'] ?? 0), 2, ',', '.') ?>
                        </span>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <?php if (!$pagoEntrada): ?>
            <div>
                <p class="text-xs font-medium text-gray-500 mb-2">Como vai pagar a parcela da reserva?</p>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($rotulosFormaEntrada as $chaveForma => $rotuloForma):
                        if ($chaveForma === 'cartao') {
                            continue;
                        }
                        $ativa = $formaEntrada === $chaveForma;
                    ?>
                    <form method="POST" action="<?= $esc($baseEsteira . '/entrada/forma') ?>">
                        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                        <input type="hidden" name="forma" value="<?= $esc($chaveForma) ?>">
                        <button type="submit"
                                class="inline-flex items-center px-3 py-2 rounded-lg border text-sm font-medium transition-colors <?= $ativa ? 'border-green-500 bg-green-50 text-green-800 ring-1 ring-green-200' : 'border-gray-200 bg-white text-gray-700 hover:border-gray-300' ?>">
                            <?= $esc($rotuloForma) ?>
                        </button>
                    </form>
                    <?php endforeach; ?>
                    <?php
                        $ativaMaq = $formaEntrada === 'cartao' && $canalEntrada === 'maquininha';
                        $ativaLink = $formaEntrada === 'cartao' && $canalEntrada === 'link';
                    ?>
                    <form method="POST" action="<?= $esc($baseEsteira . '/entrada/forma') ?>">
                        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                        <input type="hidden" name="forma" value="cartao">
                        <input type="hidden" name="canal" value="maquininha">
                        <button type="submit"
                                class="inline-flex items-center px-3 py-2 rounded-lg border text-sm font-medium transition-colors <?= $ativaMaq ? 'border-green-500 bg-green-50 text-green-800 ring-1 ring-green-200' : 'border-gray-200 bg-white text-gray-700 hover:border-gray-300' ?>">
                            Cartão na maquininha
                        </button>
                    </form>
                    <form method="POST" action="<?= $esc($baseEsteira . '/entrada/forma') ?>">
                        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                        <input type="hidden" name="forma" value="cartao">
                        <input type="hidden" name="canal" value="link">
                        <button type="submit"
                                class="inline-flex items-center px-3 py-2 rounded-lg border text-sm font-medium transition-colors <?= $ativaLink ? 'border-green-500 bg-green-50 text-green-800 ring-1 ring-green-200' : 'border-gray-200 bg-white text-gray-700 hover:border-gray-300' ?>">
                            Link de pagamento
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($formaEntrada === 'pix' || ($formaEntrada === '' && !empty($entradaEsteira['copia_cola']))): ?>
                <?php if (!empty($entradaEsteira['copia_cola'])): ?>
                <div class="grid grid-cols-1 sm:grid-cols-[auto_1fr] gap-4 items-start">
                    <?php if (!empty($entradaEsteira['qr_data_uri'])): ?>
                    <img src="<?= $esc($entradaEsteira['qr_data_uri']) ?>" alt="QR Code PIX" class="w-36 h-36 rounded-lg border border-gray-200 bg-white p-2">
                    <?php endif; ?>
                    <div class="min-w-0">
                        <p class="text-xs font-medium text-gray-500 mb-1">PIX copia e cola</p>
                        <textarea readonly rows="3" class="w-full text-xs font-mono border border-gray-200 rounded-lg px-3 py-2 bg-white text-gray-700"
                                  id="esteira-pix-copia"><?= $esc($entradaEsteira['copia_cola']) ?></textarea>
                        <button type="button"
                                class="mt-2 text-sm font-medium text-gray-700 hover:text-gray-900"
                                data-csp-click="copiarPixEntrada">
                            <i class="fa-regular fa-copy mr-1"></i>Copiar código
                        </button>
                    </div>
                </div>
                <?php elseif ($stPag !== 'pago'): ?>
                <p class="text-sm text-amber-700">
                    Cadastre a chave PIX da escola em <code class="text-xs">config_layout.pix_chave</code> (ou o CNPJ da escola) para gerar o QR.
                </p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (in_array('encerrar', $acoes, true)): ?>
        <details class="rounded-lg border border-gray-200">
            <summary class="cursor-pointer select-none px-4 py-2.5 text-sm font-medium text-red-700">
                <i class="fa-solid fa-ban mr-2"></i>Encerrar processo
            </summary>
            <form method="POST" action="<?= $esc($baseEsteira . '/encerrar') ?>" class="px-4 pb-4 pt-2 grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                <div>
                    <label for="esteira-motivo" class="block text-xs font-medium text-gray-600 mb-1">Motivo</label>
                    <select id="esteira-motivo" name="status_destino" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
                        <option value="desistencia">Desistência da família</option>
                        <option value="nao_aprovada">Não aprovada pela escola</option>
                        <option value="cancelada">Cancelada</option>
                    </select>
                </div>
                <div>
                    <label for="esteira-obs" class="block text-xs font-medium text-gray-600 mb-1">Observação</label>
                    <input id="esteira-obs" type="text" name="observacao" maxlength="500" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-semibold hover:bg-red-700 transition-colors">
                        Confirmar encerramento
                    </button>
                </div>
            </form>
        </details>
        <?php endif; ?>

        <?php if (!empty($esteira['link_familia'])): ?>
        <div class="rounded-lg bg-gray-50 border border-gray-100 p-3 flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <p class="text-xs font-medium text-gray-500">Link da família</p>
                <p class="text-sm text-gray-800 truncate"><?= $esc($esteira['link_familia']) ?></p>
            </div>
            <a href="<?= $esc($esteira['link_familia']) ?>" target="_blank" rel="noopener" class="text-sm text-gray-600 hover:text-gray-900">
                Abrir <i class="fa-solid fa-arrow-up-right-from-square ml-1 text-xs"></i>
            </a>
        </div>
        <?php endif; ?>

        <?php if ($assinaturasVisiveis !== []): ?>
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-2">
                <?= $faseReserva ? 'Termo enviado ao responsável' : 'Assinaturas' ?>
            </p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <?php foreach ($assinaturasVisiveis as $as):
                    [$rotAs, $corAs] = $rotulosAssinatura[$as['status'] ?? ''] ?? [($as['status'] ?? ''), 'bg-gray-100 text-gray-700'];
                ?>
                <div class="rounded-lg border border-gray-200 p-3 text-sm">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-medium text-gray-900">
                            <i class="fa-solid fa-signature mr-1.5 text-gray-400"></i>
                            <?= ($as['documento'] ?? '') === 'termo' ? 'Termo de pré-matrícula' : 'Contrato' ?>
                        </span>
                        <span class="text-xs px-2 py-0.5 rounded-full <?= $corAs ?>"><?= $esc($rotAs) ?></span>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">
                        <?= $esc($as['assinante_nome'] ?? ($as['assinante_email'] ?? '')) ?>
                        <?php if (!empty($as['assinado_em'])): ?> · <?= $esc($fmtDt($as['assinado_em'])) ?><?php endif; ?>
                        <?php if (!empty($as['ip'])): ?> · IP <?= $esc($as['ip']) ?><?php endif; ?>
                    </p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php elseif ($faseReserva && in_array($statusEsteira, ['visita_registrada', 'aguardando_aprovacao'], true)): ?>
        <p class="text-sm text-gray-500">
            Ainda não há termo enviado. Use o botão acima para gerar o PIX e mandar o termo ao responsável.
        </p>
        <?php endif; ?>

        <?php if ($interacoes !== []): ?>
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-3">Histórico</p>
            <ol class="relative border-l border-gray-200 ml-2 space-y-4">
                <?php foreach ($interacoes as $it): $icone = $iconesInteracao[$it['tipo'] ?? ''] ?? 'fa-circle'; ?>
                <li class="relative ml-5">
                    <span class="absolute -left-[1.875rem] top-0 flex h-5 w-5 items-center justify-center rounded-full bg-white border border-gray-200">
                        <i class="fa-solid <?= $icone ?> text-[10px] text-gray-500"></i>
                    </span>
                    <p class="text-sm text-gray-800"><?= $esc($it['descricao'] ?? '') ?></p>
                    <p class="text-xs text-gray-400 mt-0.5">
                        <?= $esc($fmtDt($it['criado_em'] ?? null)) ?><?= !empty($it['autor']) ? ' · ' . $esc($it['autor']) : '' ?>
                    </p>
                </li>
                <?php endforeach; ?>
            </ol>
        </div>
        <?php endif; ?>
    </div>
</div>
<script <?= \App\Core\CspPolitica::attrNonce() ?>>
function copiarPixEntrada() {
    var el = document.getElementById('esteira-pix-copia');
    if (!el) return;
    var texto = el.value || '';
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(texto).then(function () {
            alert('Código PIX copiado.');
        }).catch(function () {
            el.select();
            document.execCommand('copy');
        });
        return;
    }
    el.select();
    document.execCommand('copy');
}
</script>
