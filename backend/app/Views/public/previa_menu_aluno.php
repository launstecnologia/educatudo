<?php
$css = \App\Helpers\EstilosPlataforma::tagLink();
$estudo = [
    ['id' => 'recados', 'nome' => 'Recado e Arquivo'],
    ['id' => 'plano', 'nome' => 'Plano de Aula'],
    ['id' => 'jornada', 'nome' => 'Jornada do Aluno'],
    ['id' => 'redacao', 'nome' => 'Jornada da Educação'],
    ['id' => 'provas', 'nome' => 'Provas Realizadas'],
];
$itens = [
    ['id' => 'inicial', 'nome' => 'Inicial', 'icone' => 'M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2H5a2 2 0 00-2-2z'],
    ['id' => 'grade', 'nome' => 'Grade horária', 'icone' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
    ['id' => 'resultados', 'nome' => 'Resultados', 'icone' => 'M9 17v-6m3 6V7m3 10v-4m4 6H5a2 2 0 01-2-2V5a2 2 0 012-2h14a2 2 0 012 2v12a2 2 0 01-2 2z'],
    ['id' => 'tudinha', 'nome' => 'Tudinha', 'icone' => ''],
];
$paineis = array_merge(
    [['id' => 'inicial', 'nome' => 'Inicial']],
    $estudo,
    [['id' => 'grade', 'nome' => 'Grade horária'], ['id' => 'resultados', 'nome' => 'Resultados'], ['id' => 'tudinha', 'nome' => 'Tudinha']]
);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu do aluno v2</title>
    <?= $css ?>
    <style>
        html, body { height: 100%; margin: 0; }
        .v2-app { display: flex; height: 100vh; background: #f3f4f6; overflow: hidden; }
        .v2-side {
            width: 17.5rem;
            flex-shrink: 0;
            background: #1e4f86;
            color: #fff;
            display: flex;
            flex-direction: column;
            padding: 1.25rem 1rem 1rem;
        }
        .v2-logo { font-weight: 800; letter-spacing: .04em; font-size: 1.15rem; margin-bottom: 1.25rem; }
        .v2-user {
            display: flex;
            align-items: center;
            gap: .75rem;
            background: rgba(255,255,255,.12);
            border-radius: .9rem;
            padding: .75rem;
            margin-bottom: 1.25rem;
        }
        .v2-avatar {
            width: 2.5rem; height: 2.5rem; border-radius: 999px;
            background: rgba(255,255,255,.2);
            display: flex; align-items: center; justify-content: center;
            font-size: .8rem; font-weight: 700;
        }
        .v2-nav { display: flex; flex-direction: column; gap: .25rem; flex: 1; }
        .v2-nav a, .v2-grupo summary {
            display: flex; align-items: center; gap: .75rem;
            color: #fff; text-decoration: none;
            border-radius: .85rem; padding: .7rem .85rem;
            font-size: .95rem; font-weight: 500;
            cursor: pointer;
        }
        .v2-nav a svg, .v2-grupo summary svg { width: 1.35rem; height: 1.35rem; flex-shrink: 0; }
        .v2-nav a .icone-tudinha { width: 1.7rem; height: 1.7rem; }
        .v2-nav a:hover, .v2-grupo summary:hover { background: rgba(255,255,255,.12); }
        .v2-grupo { margin: 0; }
        .v2-grupo summary { list-style: none; }
        .v2-grupo summary::-webkit-details-marker { display: none; }
        .v2-seta { margin-left: auto; width: 1rem; height: 1rem; transition: transform .15s ease; }
        .v2-grupo[open] .v2-seta { transform: rotate(180deg); }
        .v2-sub {
            display: flex; flex-direction: column; gap: .15rem;
            margin: .15rem 0 .35rem .65rem;
            padding-left: .55rem;
            border-left: 2px solid rgba(255,255,255,.22);
        }
        .v2-sub a { font-size: .9rem; padding: .5rem .75rem; }
        body:not(:has(.v2-painel:target)) a[data-item="inicial"],
        body:has(#painel-inicial:target) a[data-item="inicial"],
        body:has(#painel-plano:target) a[data-item="plano"],
        body:has(#painel-jornada:target) a[data-item="jornada"],
        body:has(#painel-redacao:target) a[data-item="redacao"],
        body:has(#painel-provas:target) a[data-item="provas"],
        body:has(#painel-recados:target) a[data-item="recados"],
        body:has(#painel-grade:target) a[data-item="grade"],
        body:has(#painel-resultados:target) a[data-item="resultados"],
        body:has(#painel-tudinha:target) a[data-item="tudinha"] {
            background: rgba(255,255,255,.22);
        }
        .v2-sair {
            margin-top: auto;
            display: flex; align-items: center; gap: .75rem;
            color: #fecaca; background: transparent; border: 0;
            border-radius: .85rem; padding: .7rem .85rem;
            font-size: .95rem; text-align: left; cursor: default;
        }
        .v2-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .v2-topo {
            background: #fff; border-bottom: 1px solid #e5e7eb;
            padding: 1rem 1.5rem;
        }
        .v2-topo h1 { margin: 0; font-size: 1.25rem; color: #111827; }
        .v2-topo p { margin: .15rem 0 0; color: #6b7280; font-size: .9rem; }
        .v2-conteudo { padding: 1.5rem; overflow: auto; }
        .v2-aviso {
            background: #fffbeb; color: #92400e; border: 1px solid #fde68a;
            border-radius: .9rem; padding: .75rem 1rem; margin-bottom: 1rem; font-size: .9rem;
        }
        .v2-painel { display: none; }
        .v2-painel:target { display: block; }
        body:not(:has(.v2-painel:target)) #painel-inicial { display: block; }
        .v2-card {
            background: #fff; border-radius: 1rem; border: 1px solid #e5e7eb;
            padding: 1.5rem; box-shadow: 0 1px 2px rgba(15,23,42,.04);
        }
        .v2-card h2 { margin: 0 0 .4rem; font-size: 1.35rem; color: #111827; }
        .v2-card p { margin: 0; color: #6b7280; }
    </style>
</head>
<body>
<div class="v2-app">
    <aside class="v2-side">
        <div class="v2-logo">COLAG</div>
        <div class="v2-user">
            <div class="v2-avatar">MA</div>
            <div>
                <div style="font-weight:600;font-size:.95rem;">Olá, Maria!</div>
                <div style="font-size:.75rem;opacity:.8;">Aluno</div>
            </div>
        </div>
        <nav class="v2-nav" aria-label="Menu v2">
            <a href="#painel-inicial" data-item="inicial">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2H5a2 2 0 00-2-2z"></path>
                </svg>
                <span>Inicial</span>
            </a>
            <details class="v2-grupo" open>
                <summary>
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                    </svg>
                    <span>Estudos</span>
                    <svg class="v2-seta" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </summary>
                <div class="v2-sub">
                    <?php foreach ($estudo as $item): ?>
                    <a href="#painel-<?= htmlspecialchars($item['id']) ?>" data-item="<?= htmlspecialchars($item['id']) ?>">
                        <span><?= htmlspecialchars($item['nome']) ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </details>
            <?php foreach ($itens as $item): ?>
            <?php if ($item['id'] === 'inicial') { continue; } ?>
            <a href="#painel-<?= htmlspecialchars($item['id']) ?>" data-item="<?= htmlspecialchars($item['id']) ?>">
                <?php if ($item['id'] === 'tudinha'): ?>
                <svg class="icone-tudinha" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-width="1.7" d="M16.2 9.2c1.8.5 3.1 2.2 3 4.2-.1 1.7-1.2 3-2.6 3.5"></path>
                    <path stroke-linecap="round" stroke-width="1.7" d="M7.6 13.2c.2-3.7 2.8-6.4 6-6.4 1.6 0 2.9.7 3.8 1.8"></path>
                    <path stroke-linecap="round" stroke-width="1.7" d="M7.6 13.2c0 3.4 2.4 5.9 5.4 5.9 1.7 0 3.2-.8 4.1-2"></path>
                    <path stroke-linecap="round" stroke-width="1.6" d="M9.2 11c1.1-1.1 2.7-1.3 4-.3"></path>
                    <rect x="8.15" y="12.05" width="3.15" height="2.45" rx="1.15" stroke-width="1.5"></rect>
                    <rect x="12.15" y="12.05" width="3.15" height="2.45" rx="1.15" stroke-width="1.5"></rect>
                    <path stroke-linecap="round" stroke-width="1.5" d="M11.3 13.25h.85"></path>
                    <path stroke-linecap="round" stroke-width="1.5" d="M10.1 16.15c.7.45 1.7.45 2.35 0"></path>
                </svg>
                <?php else: ?>
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="<?= htmlspecialchars($item['icone']) ?>"></path>
                </svg>
                <?php endif; ?>
                <span><?= htmlspecialchars($item['nome']) ?></span>
            </a>
            <?php endforeach; ?>
        </nav>
        <button type="button" class="v2-sair">
            <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
            </svg>
            Sair
        </button>
    </aside>
    <main class="v2-main">
        <header class="v2-topo">
            <h1>Portal do Aluno</h1>
            <p>Olá, Maria!</p>
        </header>
        <div class="v2-conteudo">
            <div class="v2-aviso">Prévia de layout. Os itens não abrem tela nenhuma.</div>
            <?php foreach ($paineis as $item): ?>
            <section class="v2-painel" id="painel-<?= htmlspecialchars($item['id']) ?>">
                <div class="v2-card">
                    <h2><?= htmlspecialchars($item['nome']) ?></h2>
                    <p>Espaço reservado para ver o menu. Nada aqui funciona ainda.</p>
                </div>
            </section>
            <?php endforeach; ?>
        </div>
    </main>
</div>
</body>
</html>
