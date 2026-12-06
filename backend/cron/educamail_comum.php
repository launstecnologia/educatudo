<?php
/**
 * Bootstrap compartilhado dos crons do EducaMail (CLI).
 * Conexão de tenant própria por escola via DatabaseManager — nunca Database::setCurrentInstance().
 */

use App\Core\Database;
use App\Core\DatabaseManager;
use App\Modulos\EducaMail\Services\Contexto;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('America/Sao_Paulo');
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config/app.php';

function educamail_log(string $cron, string $mensagem): void
{
    $linha = '[' . date('Y-m-d H:i:s') . "] [$cron] " . $mensagem . PHP_EOL;
    @file_put_contents(dirname(__DIR__) . '/storage/logs/cron_educamail.log', $linha, FILE_APPEND);
    echo $linha;
}

function educamail_master(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = Database::createMasterPdo();
        Contexto::definirMasterPdo($pdo);
    }
    return $pdo;
}

function educamail_contexto(int $escolaId): Contexto
{
    static $gerenciador = null;
    $gerenciador ??= new DatabaseManager(educamail_master());
    return new Contexto($escolaId, $gerenciador->getConnectionForTenant($escolaId)->getPdo(), educamail_master());
}

/** Migration master ainda não aplicada: os crons encerram sem erro. */
function educamail_instalado(): bool
{
    return (bool) educamail_master()->query("SHOW TABLES LIKE 'educamail_provedor'")->fetchColumn();
}

/** Lock nomeado no servidor do master; evita duas execuções do mesmo cron/slot em paralelo. */
function educamail_lock(string $nome): bool
{
    $st = educamail_master()->prepare('SELECT GET_LOCK(:n, 0)');
    $st->execute([':n' => mb_substr('educamail_' . $nome, 0, 64)]);
    return (int) $st->fetchColumn() === 1;
}

/** @return list<array{escola_id:int,peso:int}> escolas liberadas no Master e ativas */
function educamail_escolas_habilitadas(): array
{
    $linhas = educamail_master()->query('SELECT c.escola_id, c.peso_prioridade FROM educamail_escolas c JOIN escolas e ON e.id = c.escola_id AND e.ativo = 1 WHERE c.habilitado = 1')->fetchAll(PDO::FETCH_ASSOC);
    return array_map(static fn($l) => ['escola_id' => (int) $l['escola_id'], 'peso' => max(1, min(10, (int) $l['peso_prioridade']))], $linhas);
}
