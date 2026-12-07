<?php
use App\Modulos\Biblioteca\Services\CapturaBiblioteca;

$continuoCaptura = CapturaBiblioteca::continuo((string) $modoCaptura);
$chaveCanal = 'biblioteca_canal_' . $modoCaptura;
$usuarioCaptura = (int) ($_SESSION['user_id'] ?? 0);
$canalSalvo = (string) ($_SESSION[$chaveCanal] ?? '');
$canalCaptura = ($continuoCaptura && $canalSalvo !== '' && CapturaBiblioteca::autorizado($usuarioCaptura, $canalSalvo, (string) $modoCaptura))
    ? $canalSalvo
    : CapturaBiblioteca::abrir($usuarioCaptura, (string) $modoCaptura);
if ($canalCaptura) {
    $_SESSION[$chaveCanal] = $canalCaptura;
}
$raizCaptura = rtrim($base, '/') . '/admin/biblioteca';
?>
<details class="my-3 rounded-xl border bg-white p-4" <?= $modoCaptura === 'todos' || !empty($continuoCaptura) ? 'open' : '' ?>
    data-receptor="<?= biblioteca_h($modoCaptura) ?>" data-canal="<?= biblioteca_h($canalCaptura) ?>"
    data-continuo="<?= !empty($continuoCaptura) ? '1' : '0' ?>"
    data-raiz="<?= biblioteca_h($raizCaptura) ?>" data-token="<?= biblioteca_h($csrf_token) ?>">
    <summary class="font-semibold cursor-pointer">Usar câmera do celular</summary>
    <p class="text-sm mt-2"><?= !empty($continuoCaptura)
        ? 'Este QR aceita várias leituras por 30 minutos. Encerre no celular ou aqui quando terminar.'
        : 'Escaneie com o celular e mantenha esta aba aberta. O QR vale por 10 minutos e permite enviar um código e, no cadastro de obra, uma capa. Não compartilhe.' ?></p>
    <?php if (!empty($continuoCaptura) && $canalCaptura): ?>
        <button type="button" class="mt-2 text-sm text-red-700" data-encerrar-captura>Encerrar</button>
    <?php endif; ?>
    <p role="status" class="text-sm text-accent mt-2"><?= !$canalCaptura ? 'Conexão indisponível. Use a câmera deste aparelho.' : '' ?></p>
    <div class="flex flex-wrap gap-3">
        <?php foreach (CapturaBiblioteca::MODOS as $chave => [$rotulo, $caminho]):
            if ($modoCaptura !== 'todos' && $modoCaptura !== $chave) continue;
            $convite = $canalCaptura ? CapturaBiblioteca::emitir((int) $_SESSION['user_id'], $canalCaptura, $chave) : null;
            $urlCaptura = rtrim($base, '/') . '/captura-biblioteca/' . $convite;
        ?>
            <a class="flex flex-col items-center p-2 text-sm text-accent" href="<?= biblioteca_h($raizCaptura . $caminho) ?>">
                <?php if ($convite): ?>
                    <img width="180" height="180" alt="" src="<?= biblioteca_h((new \chillerlan\QRCode\QRCode())->render($urlCaptura)) ?>">
                <?php endif; ?>
                <?= biblioteca_h($rotulo) ?>
            </a>
        <?php endforeach; ?>
    </div>
</details>
<script defer src="<?= biblioteca_h($base) ?>/assets/biblioteca/conexao.js?v=6"></script>
