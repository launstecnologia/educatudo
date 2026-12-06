<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Sanitizador;
use PDO;

final class AuditoriaService
{
    public static function escola(PDO $tenant, ?int $usuarioId, string $acao, string $detalhe = ''): void
    {
        $tenant->prepare('INSERT INTO educamail_auditoria (usuario_id, acao, detalhe, ip) VALUES (:u, :a, :d, :ip)')
            ->execute([':u' => $usuarioId, ':a' => $acao, ':d' => Sanitizador::erro($detalhe, 1000), ':ip' => self::ip()]);
    }

    public static function master(PDO $master, string $ator, string $acao, ?int $escolaId = null, string $detalhe = ''): void
    {
        $master->prepare('INSERT INTO educamail_auditoria_master (ator, acao, escola_id, detalhe, ip) VALUES (:t, :a, :e, :d, :ip)')
            ->execute([':t' => mb_substr($ator, 0, 120), ':a' => $acao, ':e' => $escolaId, ':d' => Sanitizador::erro($detalhe, 1000), ':ip' => self::ip()]);
    }

    public static function listarEscola(PDO $tenant, int $pagina, int $porPagina = 10): array
    {
        return $tenant->query('SELECT a.id, a.acao, a.detalhe, a.ip, a.criado_em, u.nome AS usuario FROM educamail_auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id
                ORDER BY a.id DESC LIMIT ' . (int) $porPagina . ' OFFSET ' . (int) max(0, ($pagina - 1) * $porPagina))->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function listarMaster(PDO $master, int $pagina, int $porPagina = 10): array
    {
        return $master->query('SELECT a.id, a.ator, a.acao, a.escola_id, a.detalhe, a.ip, a.criado_em, e.nome AS escola FROM educamail_auditoria_master a
                LEFT JOIN escolas e ON e.id = a.escola_id ORDER BY a.id DESC LIMIT ' . (int) $porPagina . ' OFFSET ' . (int) max(0, ($pagina - 1) * $porPagina))->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function contar(PDO $pdo, string $tabela): int
    {
        $tabela = $tabela === 'master' ? 'educamail_auditoria_master' : 'educamail_auditoria';
        return (int) $pdo->query("SELECT COUNT(*) FROM $tabela")->fetchColumn();
    }

    private static function ip(): ?string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }
}
