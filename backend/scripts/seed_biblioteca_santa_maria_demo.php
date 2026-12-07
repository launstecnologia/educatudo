<?php
/**
 * Estrutura demo da Biblioteca do Colégio Santa Maria.
 * Não cria alunos nem senha. Rode só em banco local, depois das migrations da biblioteca.
 *
 * Uso: php scripts/seed_biblioteca_santa_maria_demo.php --db=educatudo_educa
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$basePath = dirname(__DIR__);
define('BASE_PATH', $basePath);
define('ENV_FILE_PATH', $basePath . '/.env');
require_once $basePath . '/config/app.php';

$banco = '';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--db=')) {
        $banco = substr($arg, 5);
    }
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $banco)) {
    fwrite(STDERR, "Informe --db=nome_do_banco_local\n");
    exit(1);
}

$host = (string) env('DB_HOST', 'mysql');
if (!in_array($host, ['mysql', 'localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "Abortado: DB_HOST={$host} não parece local.\n");
    exit(1);
}

$pdo = new PDO(
    'mysql:host=' . $host . ';port=' . (int) env('DB_PORT', 3306) . ';dbname=' . $banco . ';charset=utf8mb4',
    (string) env('DB_USER', 'root'),
    (string) env('DB_PASS', 'root'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$tem = static function (string $tabela) use ($pdo): bool {
    $busca = $pdo->prepare('SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :tabela');
    $busca->execute(['tabela' => $tabela]);

    return (int) $busca->fetch()['n'] > 0;
};

if (!$tem('biblioteca_bibliotecas') || !$tem('unidades')) {
    fwrite(STDERR, "Rode as migrations da biblioteca antes deste seed.\n");
    exit(1);
}

$unidade = static function (string $nome) use ($pdo): int {
    $busca = $pdo->prepare('SELECT id FROM unidades WHERE nome = :nome LIMIT 1');
    $busca->execute(['nome' => $nome]);
    $row = $busca->fetch();
    if ($row) {
        return (int) $row['id'];
    }
    $pdo->prepare('INSERT INTO unidades (nome, ativo, tipo) VALUES (:nome, 1, \'matriz\')')->execute(['nome' => $nome]);

    return (int) $pdo->lastInsertId();
};

$boa = $unidade('Boa Viagem');
$paiva = $unidade('Reserva do Paiva');
$bibliotecas = [
    ['Biblioteca Machado de Assis', $boa, '["fund2","medio"]', 'cdd_cor', 19522],
    ['Biblioteca Clarice Lispector', $boa, '["infantil","fund1"]', 'cor', 1],
    ['Biblioteca Ariano Suassuna', $paiva, '["infantil","fund1","fund2","medio"]', 'cdd', 1],
];
$ids = [];
$inserirBib = $pdo->prepare(
    'INSERT INTO biblioteca_bibliotecas (unidade_id, nome, segmentos, esquema_classificacao, tombo_prefixo, tombo_proximo, ativo)
     SELECT :unidade, :nome, :segmentos, :esquema, NULL, :proximo, 1
     FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM biblioteca_bibliotecas WHERE nome = :nome_existe)'
);
foreach ($bibliotecas as [$nome, $unidadeId, $segmentos, $esquema, $proximo]) {
    $inserirBib->execute([
        'unidade' => $unidadeId,
        'nome' => $nome,
        'segmentos' => $segmentos,
        'esquema' => $esquema,
        'proximo' => $proximo,
        'nome_existe' => $nome,
    ]);
    $busca = $pdo->prepare('SELECT id FROM biblioteca_bibliotecas WHERE nome = :nome LIMIT 1');
    $busca->execute(['nome' => $nome]);
    $ids[$nome] = (int) $busca->fetch()['id'];
}

if ($tem('biblioteca_classificacoes')) {
    $classificar = $pdo->prepare(
        'INSERT INTO biblioteca_classificacoes (biblioteca_id, codigo, descricao, cor_nome, cor_hex, ordem, ativo)
         SELECT :biblioteca, :codigo, :descricao, :cor, :hex, :ordem, 1
         FROM DUAL WHERE NOT EXISTS (
            SELECT 1 FROM biblioteca_classificacoes
            WHERE biblioteca_id = :biblioteca_existe AND descricao = :descricao_existe
         )'
    );
    $machado = [
        ['028.5', 'Literatura infantojuvenil', 'Vermelho', '#FF0000'],
        ['869.93', 'Romance/Conto/Crônica/Novela/Ficção', 'Rosa', '#D86ECC'],
        ['JUV 1', 'Juvenil 1 (6º e 7º anos)', 'Vermelho', '#FF0000'],
    ];
    foreach ($machado as $ordem => $item) {
        $classificar->execute([
            'biblioteca' => $ids['Biblioteca Machado de Assis'],
            'codigo' => $item[0],
            'descricao' => $item[1],
            'cor' => $item[2],
            'hex' => $item[3],
            'ordem' => $ordem + 1,
            'biblioteca_existe' => $ids['Biblioteca Machado de Assis'],
            'descricao_existe' => $item[1],
        ]);
    }
    $classificar->execute([
        'biblioteca' => $ids['Biblioteca Clarice Lispector'],
        'codigo' => null,
        'descricao' => 'Literatura infantil: textos curtos, narrativas simples e ilustradas',
        'cor' => 'Azul escuro',
        'hex' => '#0047AB',
        'ordem' => 1,
        'biblioteca_existe' => $ids['Biblioteca Clarice Lispector'],
        'descricao_existe' => 'Literatura infantil: textos curtos, narrativas simples e ilustradas',
    ]);
    $classificar->execute([
        'biblioteca' => $ids['Biblioteca Ariano Suassuna'],
        'codigo' => '910',
        'descricao' => 'Geografia',
        'cor' => null,
        'hex' => null,
        'ordem' => 1,
        'biblioteca_existe' => $ids['Biblioteca Ariano Suassuna'],
        'descricao_existe' => 'Geografia',
    ]);
}

echo "Bibliotecas demo conferidas em {$banco}.\n";
echo "Alunos, senhas e o acervo de exemplo ficam de fora deste script para não gravar credencial no repositório.\n";
echo "Crie o admin e uma bibliotecária por biblioteca no painel e entregue a senha por um canal seguro.\n";
