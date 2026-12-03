<?php
/**
 * Assinatura interna — passo 2: digitar o código recebido por e-mail.
 *
 * Variáveis:
 * - $documento              'termo' | 'contrato'
 * - $email_mascarado        ex.: ma***@gmail.com
 * - $url_confirmar          POST (campo `codigo`)
 * - $url_reenviar           POST
 * - $tentativas_restantes   int|null
 * - $reenviar_em_segundos   int — cooldown restante (0 = pode reenviar)
 * - $bloqueado              bool — 5 tentativas erradas
 * - $url_portal, $csrf_token, $erro?, $aviso?
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$ehTermo = ($documento ?? 'contrato') === 'termo';
$bloqueado = !empty($bloqueado);
$cooldown = max(0, (int) ($reenviar_em_segundos ?? 0));
$tentativas = isset($tentativas_restantes) ? (int) $tentativas_restantes : null;

$textoCooldown = '';
if ($cooldown > 0) {
    $textoCooldown = $cooldown >= 60
        ? 'em ' . (int) ceil($cooldown / 60) . ' min'
        : 'em ' . $cooldown . ' s';
}

include __DIR__ . '/_familia_estilo.php';
?>
<div class="fam-raiz">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 sm:p-8 text-center">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl fam-fundo-suave fam-texto-primaria">
            <i class="fa-solid <?= $bloqueado ? 'fa-lock' : 'fa-envelope-open-text' ?> text-2xl"></i>
        </span>

        <?php if ($bloqueado): ?>
        <h1 class="text-xl font-bold text-gray-900 mt-4">Assinatura bloqueada</h1>
        <p class="text-sm text-gray-600 mt-2">
            O código foi digitado errado muitas vezes. Por segurança, peça à secretaria da escola para liberar uma nova assinatura.
        </p>
        <?php if (!empty($url_portal)): ?>
        <a href="<?= $esc($url_portal) ?>" class="mt-6 inline-flex items-center justify-center w-full py-3 rounded-xl font-medium border border-gray-300 text-gray-700 hover:bg-gray-50">
            Voltar ao acompanhamento
        </a>
        <?php endif; ?>
        <?php else: ?>
        <h1 class="text-xl font-bold text-gray-900 mt-4">Digite o código</h1>
        <p class="text-sm text-gray-600 mt-2">
            Enviamos um código de 6 dígitos<?= !empty($email_mascarado) ? ' para <strong class="text-gray-900">' . $esc($email_mascarado) . '</strong>' : ' para o seu e-mail' ?> e por SMS no celular cadastrado,
            para assinar o <?= $ehTermo ? 'termo de reserva' : 'contrato' ?>.
        </p>

        <?php if (!empty($erro)): ?>
        <div class="mt-4 p-3 rounded-xl text-sm bg-red-50 text-red-700 border border-red-200 text-left">
            <i class="fa-solid fa-circle-exclamation mr-1.5"></i><?= $esc($erro) ?>
            <?php if ($tentativas !== null): ?>
            <span class="block text-xs mt-1">Tentativas restantes: <?= $tentativas ?></span>
            <?php endif; ?>
        </div>
        <?php elseif (!empty($aviso)): ?>
        <div class="mt-4 p-3 rounded-xl text-sm bg-green-50 text-green-700 border border-green-200 text-left">
            <i class="fa-solid fa-circle-check mr-1.5"></i><?= $esc($aviso) ?>
        </div>
        <?php endif; ?>

        <form method="POST" action="<?= $esc($url_confirmar ?? '') ?>" class="mt-6 space-y-4"
              data-fam-loading-texto="Confirmando a assinatura…">
            <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
            <label for="codigo" class="sr-only">Código de 6 dígitos</label>
            <input id="codigo" type="text" name="codigo" required autofocus
                   inputmode="numeric" pattern="[0-9]{6}" maxlength="6" minlength="6" autocomplete="one-time-code"
                   placeholder="000000"
                   class="fam-input fam-otp w-full border border-gray-300 rounded-xl px-4 py-4 text-center text-2xl font-semibold">
            <button type="submit" class="fam-cta w-full flex items-center justify-center gap-2 py-3.5 rounded-xl font-semibold transition">
                <i class="fa-solid fa-signature"></i> Assinar
            </button>
        </form>

        <form method="POST" action="<?= $esc($url_reenviar ?? '') ?>" class="mt-4"
              data-fam-loading-texto="Reenviando o código…">
            <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
            <button type="submit" <?= $cooldown > 0 ? 'disabled' : '' ?>
                    class="text-sm font-medium fam-texto-primaria hover:underline disabled:text-gray-400 disabled:no-underline disabled:cursor-not-allowed">
                <?= $cooldown > 0 ? 'Reenviar código ' . $esc($textoCooldown) : 'Não recebi, reenviar código' ?>
            </button>
        </form>
        <p class="text-xs text-gray-400 mt-3">Confira o e-mail, inclusive o spam, e o SMS. O código vale por poucos minutos.</p>
        <?php
            $hostOtp = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
            $hostOtp = preg_replace('/:\d+$/', '', $hostOtp) ?? $hostOtp;
            $otpTesteLocal = $hostOtp === 'localhost' || $hostOtp === '127.0.0.1' || str_ends_with($hostOtp, '.localhost');
        ?>
        <?php if ($otpTesteLocal): ?>
        <p class="text-xs text-amber-700 mt-2">Teste local: digite 000000 e clique em Assinar. Esse código não funciona fora do localhost.</p>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
