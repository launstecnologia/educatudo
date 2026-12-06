<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Catalogo;
use InvalidArgumentException;
use PDO;

/** Controle do Master sobre cada escola: habilitação, suspensão, limites e prioridade. */
final class ControleEscolaService
{
    public const PADRAO = [
        'habilitado' => 0, 'suspenso' => 0, 'motivo_suspensao' => null, 'slug' => null, 'url_publica' => null,
        'modalidade' => null, 'estado' => 'nao_configurado',
        'limite_diario_transacional' => 2000, 'limite_diario_marketing' => 1000, 'limite_diario_critico' => 2000,
        'limite_por_minuto' => 60, 'peso_prioridade' => 1, 'retencao_dias' => null, 'permite_fallback_critico' => 1,
    ];

    public function __construct(private PDO $master)
    {
    }

    public function obter(int $escolaId): array
    {
        $st = $this->master->prepare('SELECT * FROM educamail_escolas WHERE escola_id = :e');
        $st->execute([':e' => $escolaId]);
        $linha = $st->fetch(PDO::FETCH_ASSOC);
        return ($linha ?: []) + ['escola_id' => $escolaId] + self::PADRAO;
    }

    public function garantir(int $escolaId): void
    {
        $this->master->prepare('INSERT IGNORE INTO educamail_escolas (escola_id) VALUES (:e)')->execute([':e' => $escolaId]);
    }

    /** @return list<array> escolas com o controle do EducaMail (left join) */
    public function listar(string $busca = '', int $pagina = 1, int $porPagina = 10): array
    {
        $params = [];
        $where = '';
        if ($busca !== '') {
            $where = 'WHERE (e.nome LIKE :b OR e.slug LIKE :b2)';
            $params[':b'] = '%' . $busca . '%';
            $params[':b2'] = '%' . $busca . '%';
        }
        $offset = max(0, ($pagina - 1) * $porPagina);
        $sql = "SELECT e.id, e.nome, e.slug AS slug_escola, e.ativo, c.habilitado, c.suspenso, c.motivo_suspensao, c.modalidade, c.estado,
                       c.limite_diario_transacional, c.limite_diario_marketing, c.limite_diario_critico, c.limite_por_minuto,
                       c.peso_prioridade, c.permite_fallback_critico, c.retencao_dias,
                       (SELECT COALESCE(SUM(u.aceitos), 0) FROM educamail_uso_diario u WHERE u.escola_id = e.id AND u.dia = CURDATE()) AS enviados_hoje
                FROM escolas e LEFT JOIN educamail_escolas c ON c.escola_id = e.id
                $where ORDER BY e.nome LIMIT " . (int) $porPagina . ' OFFSET ' . (int) $offset;
        $st = $this->master->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contar(string $busca = ''): int
    {
        if ($busca === '') {
            return (int) $this->master->query('SELECT COUNT(*) FROM escolas')->fetchColumn();
        }
        $st = $this->master->prepare('SELECT COUNT(*) FROM escolas WHERE nome LIKE :b OR slug LIKE :b2');
        $st->execute([':b' => '%' . $busca . '%', ':b2' => '%' . $busca . '%']);
        return (int) $st->fetchColumn();
    }

    public function salvar(int $escolaId, array $d, string $ator): void
    {
        $this->exigirEscola($escolaId);
        $this->garantir($escolaId);
        $lim = static fn($v, int $max) => max(0, min($max, (int) $v));
        $this->master->prepare('UPDATE educamail_escolas SET habilitado = :h, limite_diario_transacional = :lt, limite_diario_marketing = :lm,
                limite_diario_critico = :lc, limite_por_minuto = :lpm, peso_prioridade = :p, retencao_dias = :r, permite_fallback_critico = :f
                WHERE escola_id = :e')->execute([
            ':h' => !empty($d['habilitado']) ? 1 : 0,
            ':lt' => $lim($d['limite_diario_transacional'] ?? 2000, 1000000),
            ':lm' => $lim($d['limite_diario_marketing'] ?? 1000, 1000000),
            ':lc' => $lim($d['limite_diario_critico'] ?? 2000, 1000000),
            ':lpm' => max(1, $lim($d['limite_por_minuto'] ?? 60, 18000)),
            ':p' => max(1, $lim($d['peso_prioridade'] ?? 1, 10)),
            ':r' => ($d['retencao_dias'] ?? '') === '' ? null : max(30, $lim($d['retencao_dias'], 3650)),
            ':f' => !empty($d['permite_fallback_critico']) ? 1 : 0,
            ':e' => $escolaId,
        ]);
        AuditoriaService::master($this->master, $ator, 'escola_limites', $escolaId, json_encode(array_intersect_key($d, self::PADRAO), JSON_UNESCAPED_UNICODE) ?: '');
    }

    public function suspender(int $escolaId, string $motivo, string $ator): void
    {
        $motivo = trim($motivo);
        if ($motivo === '' || mb_strlen($motivo) > 255) {
            throw new InvalidArgumentException('Informe o motivo da suspensão (até 255 caracteres).');
        }
        $this->exigirEscola($escolaId);
        $this->garantir($escolaId);
        $this->master->prepare("UPDATE educamail_escolas SET suspenso = 1, motivo_suspensao = :m WHERE escola_id = :e")->execute([':m' => $motivo, ':e' => $escolaId]);
        AuditoriaService::master($this->master, $ator, 'escola_suspensa', $escolaId, $motivo);
    }

    public function reativar(int $escolaId, string $ator): void
    {
        $this->master->prepare('UPDATE educamail_escolas SET suspenso = 0, motivo_suspensao = NULL WHERE escola_id = :e')->execute([':e' => $escolaId]);
        AuditoriaService::master($this->master, $ator, 'escola_reativada', $escolaId);
    }

    public function sincronizar(int $escolaId, ?string $modalidade, string $estado, ?string $urlPublica = null): void
    {
        $this->garantir($escolaId);
        $sql = 'UPDATE educamail_escolas SET modalidade = :m, estado = :s' . ($urlPublica ? ', url_publica = :u' : '') . ' WHERE escola_id = :e';
        $params = [':m' => $modalidade, ':s' => isset(Catalogo::ESTADOS_CONFIG[$estado]) ? $estado : 'erro', ':e' => $escolaId];
        if ($urlPublica) {
            $params[':u'] = $urlPublica;
        }
        $this->master->prepare($sql)->execute($params);
    }

    public function nomeEscola(int $escolaId): string
    {
        $st = $this->master->prepare('SELECT nome FROM escolas WHERE id = :e');
        $st->execute([':e' => $escolaId]);
        return (string) ($st->fetchColumn() ?: 'Escola');
    }

    private function exigirEscola(int $escolaId): void
    {
        $st = $this->master->prepare('SELECT 1 FROM escolas WHERE id = :e');
        $st->execute([':e' => $escolaId]);
        if (!$st->fetchColumn()) {
            throw new InvalidArgumentException('Escola não encontrada.');
        }
    }
}
