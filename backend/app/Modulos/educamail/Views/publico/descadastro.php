<?php
/** @var string $estado confirmar|concluido|invalido|erro */
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Descadastro de e-mails<?= $nomeEscola !== '' ? ' — ' . $h($nomeEscola) : '' ?></title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f3f4f6; color: #111827; }
        main { max-width: 32rem; margin: 4rem auto; padding: 2rem; background: #fff; border-radius: .75rem; box-shadow: 0 10px 15px -3px rgba(0,0,0,.1); }
        h1 { font-size: 1.25rem; margin: 0 0 1rem; }
        p { line-height: 1.5; color: #374151; }
        button { margin-top: 1rem; padding: .625rem 1.25rem; border: 0; border-radius: .5rem; background: #111827; color: #fff; font-size: 1rem; cursor: pointer; }
        button:focus-visible { outline: 3px solid #93c5fd; outline-offset: 2px; }
        .ok { color: #065f46; }
        .erro { color: #991b1b; }
    </style>
</head>
<body>
<main>
    <?php if ($nomeEscola !== ''): ?><p><strong><?= $h($nomeEscola) ?></strong></p><?php endif; ?>
    <?php if ($estado === 'confirmar'): ?>
        <h1>Parar de receber comunicados promocionais?</h1>
        <p>Você deixará de receber campanhas e comunicados de marketing desta escola. Avisos essenciais (por exemplo, recuperação de senha, financeiro e matrícula) continuam sendo enviados.</p>
        <form method="post" action="<?= $h($acao) ?>">
            <button type="submit">Confirmar descadastro</button>
        </form>
    <?php elseif ($estado === 'concluido'): ?>
        <h1 class="ok">Descadastro confirmado</h1>
        <p>O endereço <?= $h($email) ?> não receberá mais campanhas desta escola. Se mudar de ideia, fale com a secretaria.</p>
    <?php elseif ($estado === 'erro'): ?>
        <h1 class="erro">Não foi possível concluir agora</h1>
        <p>Tente novamente em alguns minutos.</p>
    <?php else: ?>
        <h1 class="erro">Link inválido ou expirado</h1>
        <p>Este link de descadastro não é válido para esta escola. Use o link mais recente recebido por e-mail.</p>
    <?php endif; ?>
</main>
</body>
</html>
