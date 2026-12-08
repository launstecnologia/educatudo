<?php
/**
 * Ajustes de dados das pendências acadêmicas. Não apaga linha.
 *
 * Por padrão só lista (dry-run). Grava com --aplicar.
 *
 *   php scripts/corrigir_pendencias_academicas.php
 *   php scripts/corrigir_pendencias_academicas.php --aplicar
 *   php scripts/corrigir_pendencias_academicas.php --escola=3
 *   php scripts/corrigir_pendencias_academicas.php --escola=educa
 *
 * Corrige, em cada escola ativa:
 * - matrícula cuja data de entrada está fora do ano letivo
 * - modelo "Novo modelo" ou sem texto, que continua no cadastro e sai da emissão
 * - boletim vigente de aluno sem matrícula ativa naquele ano
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
require_once BASE_PATH . '/app/Core/MasterSecretVault.php';

use App\Core\MasterSecretVault;

$env = [];
foreach (file(BASE_PATH . '/.env') as $line) {
    $line = trim($line);
    if ($line === '' || ($line[0] ?? '') === '#' || !str_contains($line, '=')) {
        continue;
    }
    [$k, $v] = explode('=', $line, 2);
    $env[trim($k)] = trim($v, " \t\"'");
}

$aplicar = in_array('--aplicar', $argv, true);
$escolaFiltro = '';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--escola=')) {
        $escolaFiltro = trim(substr($arg, 9));
    }
}

$master = new PDO(
    sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $env['DB_HOST'] ?? 'mysql',
        $env['DB_PORT'] ?? '3306',
        $env['DB_NAME'] ?? 'educatudo_master'
    ),
    $env['DB_USER'] ?? 'root',
    $env['DB_PASS'] ?? '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$sqlEscolas = "
    SELECT e.id, e.nome, e.slug, b.host, b.porta, b.nome_banco, b.usuario, b.senha_criptografada
    FROM escolas e
    INNER JOIN config_escolas_banco b ON b.escola_id = e.id
    WHERE e.ativo = 1
";
$paramsEscola = [];
if ($escolaFiltro !== '') {
    if (ctype_digit($escolaFiltro)) {
        $sqlEscolas .= ' AND e.id = :id';
        $paramsEscola['id'] = (int) $escolaFiltro;
    } else {
        $sqlEscolas .= ' AND e.slug = :slug';
        $paramsEscola['slug'] = $escolaFiltro;
    }
}
$sqlEscolas .= ' ORDER BY e.nome';
$st = $master->prepare($sqlEscolas);
$st->execute($paramsEscola);
$escolas = $st->fetchAll();

if ($escolaFiltro !== '' && $escolas === []) {
    fwrite(STDERR, "Nenhuma escola ativa encontrada para --escola={$escolaFiltro} (id ou slug).\n");
    exit(1);
}

echo $aplicar ? "Modo aplicar: grava nas escolas.\n" : "Modo dry-run: não grava. Use --aplicar para gravar.\n";

foreach ($escolas as $escola) {
    $nome = (string) ($escola['nome'] ?? '');
    echo "\n== {$nome} ==\n";
    try {
        $pdo = new PDO(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                (string) ($escola['host'] ?? 'localhost'),
                (int) ($escola['porta'] ?? 3306),
                (string) ($escola['nome_banco'] ?? '')
            ),
            (string) ($escola['usuario'] ?? ''),
            MasterSecretVault::decryptDbPassword($escola['senha_criptografada'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        corrigirEntradas($pdo, $aplicar);
        corrigirModelos($pdo, $aplicar);
        corrigirBoletinsForaDoAno($pdo, $aplicar);
    } catch (Throwable $e) {
        echo "  falhou: " . $e->getMessage() . "\n";
    }
}

function corrigirEntradas(PDO $pdo, bool $aplicar): void
{
    $temInicio = (bool) $pdo->query("SHOW COLUMNS FROM turmas LIKE 'inicio_diario'")->fetch();
    $inicioSql = $temInicio ? 't.inicio_diario' : 'NULL AS inicio_diario';
    $rows = $pdo->query(
        "SELECT m.id, m.aluno_id, m.turma_id, m.data_entrada, al.ano, al.data_inicio, al.data_fim, {$inicioSql}
         FROM matricula m
         INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id
         INNER JOIN turmas t ON t.id = m.turma_id
         WHERE m.data_entrada IS NOT NULL
           AND al.data_fim IS NOT NULL
           AND (m.data_entrada > al.data_fim OR (al.data_inicio IS NOT NULL AND m.data_entrada < al.data_inicio))"
    )->fetchAll();
    echo '  matrículas fora do ano: ' . count($rows) . "\n";
    $upd = $pdo->prepare('UPDATE matricula SET data_entrada = :data, updated_at = NOW() WHERE id = :id');
    $hist = $pdo->prepare(
        'UPDATE alunos_turmas_historico SET data_inicio = :data
         WHERE aluno_id = :aluno AND turma_id = :turma AND ano_letivo = :ano'
    );
    foreach ($rows as $row) {
        $inicio = substr((string) ($row['data_inicio'] ?? ''), 0, 10);
        $fim = substr((string) ($row['data_fim'] ?? ''), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio)) {
            $inicio = ((int) $row['ano']) . '-01-01';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim)) {
            $fim = ((int) $row['ano']) . '-12-31';
        }
        $sugerida = $inicio;
        $diario = substr((string) ($row['inicio_diario'] ?? ''), 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $diario) && $diario > $sugerida) {
            $sugerida = $diario;
        }
        if ($sugerida > $fim) {
            $sugerida = $fim;
        }
        echo "    matricula {$row['id']} aluno {$row['aluno_id']}: {$row['data_entrada']} -> {$sugerida}\n";
        if (!$aplicar) {
            continue;
        }
        $upd->execute(['data' => $sugerida, 'id' => (int) $row['id']]);
        try {
            $hist->execute([
                'data' => $sugerida,
                'aluno' => (int) $row['aluno_id'],
                'turma' => (int) $row['turma_id'],
                'ano' => (string) ($row['ano'] ?? ''),
            ]);
        } catch (Throwable $e) {
            echo '    historico: ' . $e->getMessage() . "\n";
        }
    }
}

function corrigirModelos(PDO $pdo, bool $aplicar): void
{
    $tem = $pdo->query("SHOW TABLES LIKE 'secretaria_modelos_documentos'")->fetch();
    if (!$tem) {
        echo "  sem tabela de modelos\n";
        return;
    }
    $rows = $pdo->query(
        'SELECT id, nome, codigo, ativo, cabecalho_html, corpo_html, rodape_html
         FROM secretaria_modelos_documentos WHERE ativo = 1'
    )->fetchAll();
    $alvos = [];
    foreach ($rows as $row) {
        $nome = trim((string) ($row['nome'] ?? ''));
        $html = (string) ($row['cabecalho_html'] ?? '') . (string) ($row['corpo_html'] ?? '') . (string) ($row['rodape_html'] ?? '');
        $texto = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $texto = preg_replace('/\s+/u', '', $texto) ?? '';
        if ($nome === '' || strcasecmp($nome, 'Novo modelo') === 0 || $texto === '') {
            $alvos[] = $row;
        }
    }
    echo '  modelos a inativar: ' . count($alvos) . "\n";
    $upd = $pdo->prepare('UPDATE secretaria_modelos_documentos SET ativo = 0 WHERE id = :id AND ativo = 1');
    foreach ($alvos as $row) {
        echo "    modelo {$row['id']} {$row['codigo']} \"{$row['nome']}\"\n";
        if ($aplicar) {
            $upd->execute(['id' => (int) $row['id']]);
        }
    }
}

function corrigirBoletinsForaDoAno(PDO $pdo, bool $aplicar): void
{
    $tem = $pdo->query("SHOW TABLES LIKE 'boletim_resultados_gerados'")->fetch();
    $col = $tem ? $pdo->query("SHOW COLUMNS FROM boletim_resultados_gerados LIKE 'vigente'")->fetch() : false;
    if (!$col) {
        echo "  boletim sem coluna vigente\n";
        return;
    }
    $rows = $pdo->query(
        "SELECT g.regra_id, g.aluno_id, COUNT(*) AS linhas
         FROM boletim_resultados_gerados g
         INNER JOIN boletim_regras r ON r.id = g.regra_id
         WHERE g.vigente = 1
           AND NOT EXISTS (
                SELECT 1 FROM matricula m
                INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id
                WHERE m.aluno_id = g.aluno_id
                  AND m.status = 'ativa'
                  AND m.data_saida IS NULL
                  AND (al.ano = r.ano_letivo OR al.id = r.ano_letivo)
           )
         GROUP BY g.regra_id, g.aluno_id"
    )->fetchAll();
    echo '  boletins vigentes sem matrícula no ano: ' . count($rows) . "\n";
    $upd = $pdo->prepare(
        'UPDATE boletim_resultados_gerados SET vigente = 0
         WHERE regra_id = :regra AND aluno_id = :aluno AND vigente = 1'
    );
    foreach ($rows as $row) {
        echo "    regra {$row['regra_id']} aluno {$row['aluno_id']} ({$row['linhas']} linhas)\n";
        if ($aplicar) {
            $upd->execute(['regra' => (int) $row['regra_id'], 'aluno' => (int) $row['aluno_id']]);
        }
    }
}
