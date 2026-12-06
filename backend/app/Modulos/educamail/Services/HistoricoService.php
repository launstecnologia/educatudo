<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Catalogo;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use PDO;

/** Histórico de mensagens da escola, detalhe com linha do tempo e exportação CSV. */
final class HistoricoService
{
    public function __construct(private PDO $tenant)
    {
    }

    /** @return array{0:string,1:array} */
    private function filtros(array $f): array
    {
        $where = ['1 = 1'];
        $p = [];
        if (!empty($f['estado']) && isset(Catalogo::ESTADOS_MENSAGEM[$f['estado']])) {
            $where[] = 'm.estado = :estado';
            $p[':estado'] = $f['estado'];
        }
        if (!empty($f['categoria']) && in_array($f['categoria'], Catalogo::CATEGORIAS, true)) {
            $where[] = 'm.categoria = :categoria';
            $p[':categoria'] = $f['categoria'];
        }
        if (!empty($f['modulo']) && preg_match('/^[a-z0-9_.-]{2,40}$/', $f['modulo'])) {
            $where[] = 'm.origem_modulo = :modulo';
            $p[':modulo'] = $f['modulo'];
        }
        if (!empty($f['dlq'])) {
            $where[] = 'm.na_dlq = 1';
        }
        if (!empty($f['email'])) {
            $where[] = 'EXISTS (SELECT 1 FROM educamail_destinatarios d2 WHERE d2.mensagem_id = m.id AND d2.email = :email)';
            $p[':email'] = strtolower(trim((string) $f['email']));
        }
        foreach (['de' => '>=', 'ate' => '<='] as $campo => $op) {
            if (!empty($f[$campo]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f[$campo])) {
                $where[] = 'm.criado_em ' . $op . ' :' . $campo;
                $p[':' . $campo] = $f[$campo] . ($campo === 'ate' ? ' 23:59:59' : ' 00:00:00');
            }
        }
        return [implode(' AND ', $where), $p];
    }

    public function listar(array $f, int $pagina, int $porPagina = 10): array
    {
        [$where, $p] = $this->filtros($f);
        $st = $this->tenant->prepare("SELECT m.id, m.origem_modulo, m.evento, m.categoria, m.departamento, m.assunto, m.estado, m.tentativas, m.na_dlq,
                m.provedor, m.criado_em, m.submetido_em, m.erro_sanitizado, (SELECT d.email FROM educamail_destinatarios d WHERE d.mensagem_id = m.id LIMIT 1) AS email
                FROM educamail_mensagens m WHERE $where ORDER BY m.id DESC LIMIT " . (int) $porPagina . ' OFFSET ' . (int) max(0, ($pagina - 1) * $porPagina));
        $st->execute($p);
        $linhas = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($linhas as &$l) {
            $l['email_mascarado'] = $l['email'] ? Sanitizador::mascararEmail((string) $l['email']) : '';
        }
        return $linhas;
    }

    public function contar(array $f): int
    {
        [$where, $p] = $this->filtros($f);
        $st = $this->tenant->prepare("SELECT COUNT(*) FROM educamail_mensagens m WHERE $where");
        $st->execute($p);
        return (int) $st->fetchColumn();
    }

    public function resumo(): array
    {
        $linhas = $this->tenant->query("SELECT estado, COUNT(*) total FROM educamail_mensagens WHERE criado_em >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY estado")->fetchAll(PDO::FETCH_KEY_PAIR);
        $linhas['dlq'] = (int) $this->tenant->query('SELECT COUNT(*) FROM educamail_mensagens WHERE na_dlq = 1')->fetchColumn();
        return $linhas;
    }

    public function detalhe(int $id): ?array
    {
        $st = $this->tenant->prepare('SELECT * FROM educamail_mensagens WHERE id = :id');
        $st->execute([':id' => $id]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        if (!$m) {
            return null;
        }
        $st = $this->tenant->prepare('SELECT email, nome, estado FROM educamail_destinatarios WHERE mensagem_id = :id');
        $st->execute([':id' => $id]);
        $m['destinatarios'] = $st->fetchAll(PDO::FETCH_ASSOC);
        $st = $this->tenant->prepare('SELECT tipo, origem, detalhe, ocorrido_em FROM educamail_eventos WHERE mensagem_id = :id ORDER BY ocorrido_em, id');
        $st->execute([':id' => $id]);
        $m['eventos'] = $st->fetchAll(PDO::FETCH_ASSOC);
        $st = $this->tenant->prepare('SELECT nome, mime, tamanho FROM educamail_anexos WHERE mensagem_id = :id');
        $st->execute([':id' => $id]);
        $m['anexos'] = $st->fetchAll(PDO::FETCH_ASSOC);
        return $m;
    }

    /** CSV sem corpo da mensagem; células iniciadas por = + - @ são neutralizadas (CSV injection). */
    public function exportar(array $f, $saida, int $limite = 20000): void
    {
        [$where, $p] = $this->filtros($f);
        $st = $this->tenant->prepare("SELECT m.id, m.criado_em, m.origem_modulo, m.evento, m.categoria, m.departamento, m.assunto, m.estado, m.tentativas, m.provedor,
                (SELECT d.email FROM educamail_destinatarios d WHERE d.mensagem_id = m.id LIMIT 1) AS email, m.erro_sanitizado
                FROM educamail_mensagens m WHERE $where ORDER BY m.id DESC LIMIT " . (int) $limite);
        $st->execute($p);
        fputcsv($saida, ['id', 'criado_em', 'modulo', 'evento', 'categoria', 'departamento', 'assunto', 'estado', 'tentativas', 'provedor', 'email', 'erro'], ';');
        while ($l = $st->fetch(PDO::FETCH_NUM)) {
            fputcsv($saida, array_map(static fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $l), ';');
        }
    }
}
