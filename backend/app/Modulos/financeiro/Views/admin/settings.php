<?php
/**
 * Financeiro > Configurações, em abas. Cada aba tem o seu formulário e salva só a sua parte.
 *
 * @var array  $config
 * @var string $csrf_token
 * @var string $aba
 * @var array  $abas
 * @var string $canal
 * @var string $tipo
 * @var array  $tipos
 * @var array  $canais
 * @var array  $variaveis
 * @var array  $exemplos
 * @var array  $modelos
 * @var array  $modelo_atual
 * @var bool   $mensagens_ok
 * @var bool   $regua_ok
 * @var array  $etapas
 */

$h = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
$nonceAttr = $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce();

$rotulosAbas = [
    'juros'     => ['Juros', 'fa-solid fa-percent'],
    'multa'     => ['Multa', 'fa-solid fa-gavel'],
    'descontos' => ['Descontos', 'fa-solid fa-tags'],
    'mensagens' => ['Mensagens', 'fa-solid fa-comment-dots'],
    'regua'     => ['Régua de cobrança', 'fa-solid fa-bell'],
    'geral'     => ['Geral', 'fa-solid fa-sliders'],
];
?>

<div class="mb-6">
    <div class="flex items-center gap-4">
        <a href="<?= URL ?>/admin/finance"
           class="inline-flex items-center justify-center w-10 h-10 rounded-lg border border-gray-200 bg-white text-gray-500 hover:bg-gray-50 hover:text-gray-700 transition-colors"
           aria-label="Voltar">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div>
            <h2 class="text-2xl font-bold text-gray-900 mb-1">Régua e cobrança</h2>
            <p class="text-sm text-gray-600">Regras de cobrança, encargos, pontualidade e comunicação.</p>
        </div>
    </div>
</div>

<nav class="mb-6 flex flex-wrap gap-2" aria-label="Abas de configuração">
    <?php foreach ($abas as $chave): ?>
        <?php $ativa = $chave === $aba; ?>
        <a href="<?= URL ?>/admin/finance/settings?aba=<?= $h($chave) ?>"
           class="fin-aba inline-flex items-center gap-2 rounded-lg border px-4 py-2.5 text-sm font-medium transition-colors <?= $ativa ? 'fin-aba-ativa bg-primary text-primary border-transparent shadow-sm' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' ?>"
           <?= $ativa ? 'aria-current="page"' : '' ?>>
            <i class="<?= $h($rotulosAbas[$chave][1]) ?>"></i>
            <?= $h($rotulosAbas[$chave][0]) ?>
        </a>
    <?php endforeach; ?>
</nav>

<?php
$parciais = [
    'juros'     => 'configuracoes/_juros.php',
    'multa'     => 'configuracoes/_multa.php',
    'descontos' => 'configuracoes/_descontos.php',
    'mensagens' => 'configuracoes/_mensagens.php',
    'regua'     => 'configuracoes/_regua.php',
    'geral'     => 'configuracoes/_geral.php',
];
require __DIR__ . '/' . $parciais[$aba];
?>

<style>
.lx-flag { display: inline-flex; align-items: center; gap: 0.55rem; color: #4b5563; font-size: 0.8125rem; font-weight: 500; cursor: pointer; user-select: none; }
.lx-flag input { position: absolute; opacity: 0; pointer-events: none; width: 0; height: 0; }
.lx-flag .lx-switch { position: relative; width: 2.25rem; height: 1.25rem; border-radius: 9999px; background: #d1d5db; flex-shrink: 0; transition: background 0.15s ease; }
.lx-flag .lx-switch::after { content: ''; position: absolute; top: 0.125rem; left: 0.125rem; width: 1rem; height: 1rem; border-radius: 9999px; background: #fff; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.2); transition: transform 0.15s ease; }
.lx-flag.is-on { color: var(--primary-color); }
.lx-flag.is-on .lx-switch { background: var(--primary-color); }
.lx-flag.is-on .lx-switch::after { transform: translateX(1rem); }

.fin-campo { width: 100%; border: 1px solid #d1d5db; border-radius: 0.5rem; padding: 0.5rem 0.75rem; font-size: 0.875rem; color: #111827; background: #fff; }
.fin-campo:focus { outline: none; border-color: var(--primary-color); box-shadow: 0 0 0 2px rgba(0, 0, 0, 0.06); }
.fin-rotulo { display: block; font-size: 0.875rem; font-weight: 500; color: #374151; margin-bottom: 0.5rem; }
.fin-ajuda { margin-top: 0.25rem; font-size: 0.75rem; color: #6b7280; }

.fin-canal input { position: absolute; opacity: 0; pointer-events: none; width: 0; height: 0; }
.fin-canal-corpo { display: inline-flex; align-items: center; gap: 0.4rem; border: 1px solid #d1d5db; border-radius: 9999px; padding: 0.3rem 0.75rem; font-size: 0.8125rem; font-weight: 500; color: #6b7280; background: #fff; cursor: pointer; user-select: none; transition: all 0.15s ease; }
.fin-canal input:checked + .fin-canal-corpo { color: #fff; border-color: transparent; }
.fin-canal-whatsapp input:checked + .fin-canal-corpo { background: #16a34a; }
.fin-canal-sms input:checked + .fin-canal-corpo { background: #7c3aed; }
.fin-canal-email input:checked + .fin-canal-corpo { background: #2563eb; }
.fin-canal input:focus-visible + .fin-canal-corpo { outline: 2px solid #111827; outline-offset: 2px; }

.fin-chip { display: inline-flex; flex-direction: column; align-items: flex-start; width: 100%; text-align: left; border: 1px solid #e5e7eb; border-radius: 0.5rem; padding: 0.4rem 0.65rem; background: #fff; cursor: pointer; transition: all 0.15s ease; }
.fin-chip:hover { border-color: var(--primary-color); background: #f9fafb; }
.fin-chip code { font-size: 0.8125rem; font-weight: 600; color: #111827; }
.fin-chip span { font-size: 0.75rem; color: #6b7280; }

.fin-bolha { border-radius: 0.75rem; padding: 0.75rem 0.9rem; font-size: 0.875rem; line-height: 1.45; word-break: break-word; white-space: normal; }
.fin-bolha-whatsapp { background: #dcf8c6; color: #111827; border-top-left-radius: 0.125rem; }
.fin-bolha-sms { background: #e5e7eb; color: #111827; border-top-left-radius: 0.125rem; }
.fin-previa-email { background: #fff; border: 1px solid #e5e7eb; border-radius: 0.5rem; font-size: 0.875rem; color: #111827; line-height: 1.5; }
.fin-previa-email p { margin: 0 0 0.75rem; }
.fin-previa-email h2 { font-size: 1.15rem; font-weight: 700; margin: 0 0 0.5rem; }
.fin-previa-email h3 { font-size: 1.05rem; font-weight: 700; margin: 0 0 0.5rem; }
.fin-previa-email h4 { font-size: 0.95rem; font-weight: 700; margin: 0 0 0.5rem; }
.fin-previa-email a { color: #2563eb; text-decoration: underline; }
.fin-previa-email ul { list-style: disc; padding-left: 1.25rem; margin: 0 0 0.75rem; }
.fin-previa-email ol { list-style: decimal; padding-left: 1.25rem; margin: 0 0 0.75rem; }
.fin-previa-email blockquote { border-left: 3px solid #d1d5db; padding-left: 0.75rem; color: #4b5563; margin: 0 0 0.75rem; }
.fin-mensagem-ck .ck-editor__editable { min-height: 260px; }
.fin-mensagem-ck .ck-content p { margin: 0 0 0.75rem; }
.fin-mensagem-ck .ck-content h2 { font-size: 1.15rem; font-weight: 700; margin: 0 0 0.5rem; }
.fin-mensagem-ck .ck-content h3 { font-size: 1.05rem; font-weight: 700; margin: 0 0 0.5rem; }
.fin-mensagem-ck .ck-content a { color: #2563eb; text-decoration: underline; }
.fin-mensagem-ck .ck-content ul { list-style: disc; padding-left: 1.25rem; margin: 0 0 0.75rem; }
.fin-mensagem-ck .ck-content ol { list-style: decimal; padding-left: 1.25rem; margin: 0 0 0.75rem; }
.fin-mensagem-ck .ck-content blockquote { border-left: 3px solid #d1d5db; padding-left: 0.75rem; color: #4b5563; margin: 0 0 0.75rem; }
.fin-barra button { display: inline-flex; align-items: center; justify-content: center; width: 2rem; height: 2rem; border: 1px solid #e5e7eb; border-radius: 0.375rem; background: #fff; color: #374151; cursor: pointer; }
.fin-barra button:hover { background: #f3f4f6; }
.fin-etapa-linha input[type="number"] { width: 5rem; }
</style>

<script type="application/json" id="fin-cfg-dados"><?= json_encode([
    'exemplos'   => $exemplos,
    'variaveis'  => array_map(static fn (array $v): array => ['link' => $v['link']], $variaveis),
    'canais'     => array_map(static fn (array $c): array => ['rotulo' => $c['rotulo'], 'limite' => $c['limite']], $canais),
    'tipos'      => array_map(static fn (array $t): array => ['rotulo' => $t['rotulo'], 'sentido' => $t['sentido']], $tipos),
    'canal'      => $canal,
    'tipo'       => $tipo,
    'aba'        => $aba,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

<?php if ($aba === 'mensagens' && $canal === 'email'): ?>
    <script src="https://cdn.ckeditor.com/ckeditor5/41.2.1/classic/ckeditor.js" <?= $nonceAttr ?>></script>
    <script src="https://cdn.ckeditor.com/ckeditor5/41.2.1/classic/translations/pt-br.js" <?= $nonceAttr ?>></script>
<?php endif; ?>
<?php
$arquivoJs = dirname(__DIR__, 5) . '/public/static/js/financeiro-configuracoes.js';
$versaoJs = is_file($arquivoJs) ? (string) filemtime($arquivoJs) : '1';
?>
<script src="<?= URL ?>/static/js/financeiro-configuracoes.js?v=<?= $h($versaoJs) ?>" <?= $nonceAttr ?>></script>
