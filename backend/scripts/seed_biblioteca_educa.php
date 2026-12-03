<?php
/**
 * Dados de demonstração da Biblioteca no Colégio Educa (somente banco local).
 *
 * Uso: php scripts/seed_biblioteca_educa.php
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

const TENANT_DB = 'educatudo_educa';
const MARCA = 'EDU-DEMO';

function fail(string $msg): void
{
    fwrite(STDERR, $msg . PHP_EOL);
    exit(1);
}

$host = (string) env('DB_HOST', 'mysql');
$port = (int) env('DB_PORT', 3306);
$dbUser = (string) env('DB_USER', 'root');
$dbPass = (string) env('DB_PASS', 'root');
if (!in_array($host, ['mysql', 'localhost', '127.0.0.1', '::1'], true)) {
    fail("Abortado: DB_HOST={$host} não parece local.");
}

$pdo = new PDO(
    'mysql:host=' . $host . ';port=' . $port . ';dbname=' . TENANT_DB . ';charset=utf8mb4',
    $dbUser,
    $dbPass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$ja = $pdo->prepare('SELECT id FROM biblioteca_exemplares WHERE tombo = :tombo LIMIT 1');
$ja->execute(['tombo' => MARCA . '-001']);
if ($ja->fetch()) {
    echo "Biblioteca de demonstração já existe em " . TENANT_DB . ".\n";
    exit(0);
}

$alunos = $pdo->query(
    "SELECT id, nome FROM alunos
     WHERE ativo = 1
       AND UPPER(TRIM(COALESCE(nome, ''))) NOT IN ('JOAO SILVA TESTE GERAL', 'JOÃO SILVA TESTE GERAL')
       AND UPPER(TRIM(COALESCE(nome, ''))) NOT LIKE 'JOAO SILVA %'
       AND UPPER(TRIM(COALESCE(nome, ''))) NOT LIKE 'JOÃO SILVA %'
     ORDER BY id
     LIMIT 6"
)->fetchAll();
if (count($alunos) < 3) {
    fail('Poucos alunos ativos para vincular como leitores.');
}

$idDe = function (string $tabela, string $nome) use ($pdo): int {
    $busca = $pdo->prepare('SELECT id FROM ' . $tabela . ' WHERE nome = :nome LIMIT 1');
    $busca->execute(['nome' => $nome]);
    $row = $busca->fetch();
    if ($row) {
        return (int) $row['id'];
    }
    $pdo->prepare('INSERT INTO ' . $tabela . ' (nome, ativo) VALUES (:nome, 1)')->execute(['nome' => $nome]);

    return (int) $pdo->lastInsertId();
};

$literatura = $idDe('biblioteca_categorias', 'Literatura');
$infantil = $idDe('biblioteca_categorias', 'Infantil');
$companhia = $idDe('biblioteca_editoras', 'Companhia das Letras');
$rocco = $idDe('biblioteca_editoras', 'Rocco');

$obras = [
    ['O Pequeno Príncipe', 'Antoine de Saint-Exupéry', $infantil, $rocco, '9788522008731'],
    ['Dom Casmurro', 'Machado de Assis', $literatura, $companhia, '9788535911664'],
    ['O Hobbit', 'J. R. R. Tolkien', $literatura, $companhia, '9788595084742'],
    ['Capitães da Areia', 'Jorge Amado', $literatura, $companhia, '9788535914061'],
    ['A Hora da Estrela', 'Clarice Lispector', $literatura, $rocco, '9788532507972'],
    ['Vidas Secas', 'Graciliano Ramos', $literatura, $companhia, '9788501067340'],
    ['O Cortiço', 'Aluísio Azevedo', $literatura, $companhia, '9788572326972'],
    ['Memórias Póstumas de Brás Cubas', 'Machado de Assis', $literatura, $companhia, '9788535911121'],
];

$inserirObra = $pdo->prepare(
    'INSERT INTO biblioteca_obras (titulo, isbn, ano_publicacao, categoria_id, editora_id, localizacao_padrao, ativo)
     VALUES (:titulo, :isbn, :ano, :categoria, :editora, :local, 1)'
);
$inserirAutor = $pdo->prepare('INSERT INTO biblioteca_autores (nome, ativo) VALUES (:nome, 1)');
$buscarAutor = $pdo->prepare('SELECT id FROM biblioteca_autores WHERE nome = :nome LIMIT 1');
$vincular = $pdo->prepare('INSERT IGNORE INTO biblioteca_obras_autores (obra_id, autor_id) VALUES (:obra, :autor)');

$obraIds = [];
foreach ($obras as $i => $obra) {
    $inserirObra->execute([
        'titulo' => $obra[0],
        'isbn' => $obra[4],
        'ano' => 2000 + $i,
        'categoria' => $obra[2],
        'editora' => $obra[3],
        'local' => 'Estante ' . chr(65 + ($i % 4)) . '-' . ($i + 1),
    ]);
    $obraId = (int) $pdo->lastInsertId();
    $obraIds[] = $obraId;
    $buscarAutor->execute(['nome' => $obra[1]]);
    $autor = $buscarAutor->fetch();
    if (!$autor) {
        $inserirAutor->execute(['nome' => $obra[1]]);
        $autorId = (int) $pdo->lastInsertId();
    } else {
        $autorId = (int) $autor['id'];
    }
    $vincular->execute(['obra' => $obraId, 'autor' => $autorId]);
}

$inserirExemplar = $pdo->prepare(
    'INSERT INTO biblioteca_exemplares (obra_id, tombo, codigo_barras, localizacao, data_entrada, origem, condicao, status, ativo)
     VALUES (:obra, :tombo, :barras, :local, :entrada, :origem, :condicao, :status, 1)'
);
$n = 1;
$exemplares = [];
foreach ($obraIds as $obraId) {
    foreach (['disponivel', 'disponivel', 'emprestado'] as $status) {
        if ($n > 20) {
            break 2;
        }
        $tombo = sprintf('%s-%03d', MARCA, $n);
        $inserirExemplar->execute([
            'obra' => $obraId,
            'tombo' => $tombo,
            'barras' => '789' . str_pad((string) $n, 10, '0', STR_PAD_LEFT),
            'local' => 'Sala de leitura',
            'entrada' => '2026-02-10',
            'origem' => 'Compra',
            'condicao' => 'bom',
            'status' => $status,
        ]);
        $exemplares[] = ['id' => (int) $pdo->lastInsertId(), 'obra' => $obraId, 'status' => $status];
        $n++;
    }
}
$inserirExemplar->execute([
    'obra' => $obraIds[0],
    'tombo' => sprintf('%s-%03d', MARCA, $n),
    'barras' => '789' . str_pad((string) $n, 10, '0', STR_PAD_LEFT),
    'local' => 'Manutenção',
    'entrada' => '2026-02-10',
    'origem' => 'Doação',
    'condicao' => 'danificado',
    'status' => 'danificado',
]);
$n++;
$inserirExemplar->execute([
    'obra' => $obraIds[1],
    'tombo' => sprintf('%s-%03d', MARCA, $n),
    'barras' => '789' . str_pad((string) $n, 10, '0', STR_PAD_LEFT),
    'local' => 'Manutenção',
    'entrada' => '2026-02-10',
    'origem' => 'Doação',
    'condicao' => 'regular',
    'status' => 'danificado',
]);

$inserirLeitor = $pdo->prepare(
    'INSERT INTO biblioteca_leitores (tipo_referencia, referencia_id, ativo)
     VALUES (\'aluno\', :aluno, 1)
     ON DUPLICATE KEY UPDATE ativo = 1'
);
$leitorDe = $pdo->prepare(
    'SELECT id FROM biblioteca_leitores WHERE tipo_referencia = \'aluno\' AND referencia_id = :aluno LIMIT 1'
);
$leitores = [];
foreach (array_slice($alunos, 0, 4) as $aluno) {
    $inserirLeitor->execute(['aluno' => (int) $aluno['id']]);
    $leitorDe->execute(['aluno' => (int) $aluno['id']]);
    $leitores[] = (int) $leitorDe->fetch()['id'];
}

$hoje = new DateTimeImmutable('today');
$inserirEmp = $pdo->prepare(
    'INSERT INTO biblioteca_emprestimos (exemplar_id, leitor_id, emprestado_em, previsto_para, devolvido_em, status)
     VALUES (:exemplar, :leitor, :saida, :previsto, :devolvido, :status)'
);

$emprestados = array_values(array_filter($exemplares, static fn (array $ex): bool => $ex['status'] === 'emprestado'));
$disponiveis = array_values(array_filter($exemplares, static fn (array $ex): bool => $ex['status'] === 'disponivel'));

$planosAtivos = [
    [-10, -4],
    [-8, -2],
    [-6, -1],
    [-3, 0],
    [-2, 0],
    [-1, 7],
    [0, 10],
];
foreach ($planosAtivos as $i => $plano) {
    if (!isset($emprestados[$i]) && !isset($disponiveis[$i])) {
        break;
    }
    $ex = $emprestados[$i] ?? null;
    if ($ex === null) {
        $ex = $disponiveis[$i];
        $pdo->prepare('UPDATE biblioteca_exemplares SET status = \'emprestado\' WHERE id = :id')->execute(['id' => $ex['id']]);
    }
    $saida = $hoje->modify($plano[0] . ' days')->setTime(9 + $i, 15);
    $inserirEmp->execute([
        'exemplar' => $ex['id'],
        'leitor' => $leitores[$i % count($leitores)],
        'saida' => $saida->format('Y-m-d H:i:s'),
        'previsto' => $hoje->modify($plano[1] . ' days')->format('Y-m-d'),
        'devolvido' => null,
        'status' => 'ativo',
    ]);
}

$devolvidos = array_slice($disponiveis, 4, 6);
$diasDevolucao = [-6, -5, -4, -3, -1, 0];
foreach ($diasDevolucao as $i => $offset) {
    if (!isset($devolvidos[$i])) {
        break;
    }
    $saida = $hoje->modify(($offset - 7) . ' days')->setTime(10, 5);
    $volta = $hoje->modify($offset . ' days')->setTime(16, 40);
    $inserirEmp->execute([
        'exemplar' => $devolvidos[$i]['id'],
        'leitor' => $leitores[$i % count($leitores)],
        'saida' => $saida->format('Y-m-d H:i:s'),
        'previsto' => $volta->format('Y-m-d'),
        'devolvido' => $volta->format('Y-m-d H:i:s'),
        'status' => 'devolvido',
    ]);
}

$inserirReserva = $pdo->prepare(
    'INSERT INTO biblioteca_reservas (obra_id, leitor_id, status, criado_em)
     VALUES (:obra, :leitor, \'aguardando\', :criado)'
);
$inserirReserva->execute([
    'obra' => $obraIds[2],
    'leitor' => $leitores[0],
    'criado' => $hoje->setTime(8, 41)->format('Y-m-d H:i:s'),
]);
$inserirReserva->execute([
    'obra' => $obraIds[4],
    'leitor' => $leitores[1],
    'criado' => $hoje->modify('-1 day')->setTime(11, 20)->format('Y-m-d H:i:s'),
]);

echo 'Biblioteca de demonstração criada em ' . TENANT_DB . ': '
    . count($obraIds) . ' obras, ' . ($n + 1) . ' exemplares, ' . count($leitores) . " leitores.\n";
