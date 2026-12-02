<?php

namespace App\Modulos\EducaClub\Services;

use App\Core\Database;
use App\Policies\EducaClubAcessoPolicy;

/**
 * Reações, comentários, denúncias e visualizações.
 * A lista de quem reagiu não é exposta.
 */
class EducaClubInteracaoService
{
    public const REACOES = ['curtir', 'amei', 'parabens', 'incrivel'];

    /**
     * Publicação antiga saiu sem os campos de curtir/comentar. Os dois desligados
     * e sem bloqueio continuam aceitando interação.
     */
    public static function aceita(array $publicacao, string $campo): bool
    {
        if (!empty($publicacao['interacoes_bloqueadas'])) {
            return false;
        }
        if (empty($publicacao['permite_reacoes']) && empty($publicacao['permite_comentarios'])) {
            return true;
        }
        return !empty($publicacao[$campo]);
    }

    private $db;
    private EducaClubAcessoPolicy $acesso;
    private EducaClubPublicacaoService $publicacoes;

    public function __construct($db = null)
    {
        $this->db = $db ?: Database::getInstance();
        $this->acesso = new EducaClubAcessoPolicy($this->db);
        $this->publicacoes = new EducaClubPublicacaoService($this->db);
    }

    /**
     * @param array{tipo: string, id: int} $usuario
     */
    public function reagir(array $usuario, int $publicacaoId, string $tipo, array $alunosContexto): void
    {
        if (!in_array($tipo, self::REACOES, true)) {
            throw new \InvalidArgumentException('Reação inválida.');
        }
        $publicacao = $this->exigirInteracao($usuario, $publicacaoId, $alunosContexto, 'reacao');
        if (!self::aceita($publicacao, 'permite_reacoes')) {
            throw new \InvalidArgumentException('Esta publicação não aceita reações.');
        }
        $this->db->query(
            'INSERT INTO educaclub_reacoes (publicacao_id, usuario_tipo, usuario_id, tipo)
             VALUES (:publicacao_id, :usuario_tipo, :usuario_id, :tipo)
             ON DUPLICATE KEY UPDATE tipo = VALUES(tipo)',
            [
                'publicacao_id' => $publicacaoId,
                'usuario_tipo' => $usuario['tipo'],
                'usuario_id' => (int) $usuario['id'],
                'tipo' => $tipo,
            ]
        );
    }

    /**
     * @param array{tipo: string, id: int} $usuario
     */
    public function removerReacao(array $usuario, int $publicacaoId): void
    {
        $this->db->query(
            'DELETE FROM educaclub_reacoes
             WHERE publicacao_id = :publicacao_id AND usuario_tipo = :usuario_tipo AND usuario_id = :usuario_id',
            [
                'publicacao_id' => $publicacaoId,
                'usuario_tipo' => $usuario['tipo'],
                'usuario_id' => (int) $usuario['id'],
            ]
        );
    }

    /**
     * @param array{tipo: string, id: int} $usuario
     */
    public function comentar(array $usuario, int $publicacaoId, string $texto, ?int $paiId, array $alunosContexto): int
    {
        $publicacao = $this->exigirInteracao($usuario, $publicacaoId, $alunosContexto, 'comentario');
        if (!self::aceita($publicacao, 'permite_comentarios')) {
            throw new \InvalidArgumentException('Esta publicação não aceita comentários.');
        }
        $texto = $this->texto($texto);
        $this->limite($usuario);
        if ($paiId !== null && $paiId > 0) {
            $pai = $this->db->fetch(
                "SELECT id FROM educaclub_comentarios
                 WHERE id = :id AND publicacao_id = :publicacao_id AND comentario_pai_id IS NULL AND status = 'publicado'",
                ['id' => $paiId, 'publicacao_id' => $publicacaoId]
            );
            if (!$pai) {
                throw new \InvalidArgumentException('Comentário não encontrado.');
            }
        } else {
            $paiId = null;
        }
        $config = $this->publicacoes->configuracao();
        $status = (($config['comentarios_modo'] ?? 'desligado') === 'aprovacao' && $usuario['tipo'] === 'responsavel')
            ? 'aguardando'
            : 'publicado';
        $id = (int) $this->db->insert(
            'INSERT INTO educaclub_comentarios (publicacao_id, comentario_pai_id, autor_tipo, autor_id, texto, status)
             VALUES (:publicacao_id, :pai, :autor_tipo, :autor_id, :texto, :status)',
            [
                'publicacao_id' => $publicacaoId,
                'pai' => $paiId,
                'autor_tipo' => $usuario['tipo'],
                'autor_id' => (int) $usuario['id'],
                'texto' => $texto,
                'status' => $status,
            ]
        );
        if ($status === 'publicado' && $paiId !== null) {
            $this->avisarResposta($paiId, $usuario, $publicacaoId);
        }
        return $id;
    }

    /**
     * @param array{tipo: string, id: int} $usuario
     * @return list<array<string, mixed>>
     */
    public function listarComentarios(int $publicacaoId, array $usuario): array
    {
        $rows = $this->db->fetchAll(
            "SELECT * FROM educaclub_comentarios
             WHERE publicacao_id = :id AND status <> 'excluido'
             ORDER BY id ASC",
            ['id' => $publicacaoId]
        );
        $saida = [];
        foreach ($rows as $row) {
            $meu = $row['autor_tipo'] === $usuario['tipo'] && (int) $row['autor_id'] === (int) $usuario['id'];
            $admin = $usuario['tipo'] === 'admin';
            if ($row['status'] !== 'publicado' && !$meu && !$admin) {
                continue;
            }
            $row['autor_nome'] = $this->nomeAutor($row, $meu);
            $row['meu'] = $meu;
            $saida[] = $row;
        }
        return $saida;
    }

    /**
     * @param array{tipo: string, id: int} $usuario
     */
    public function excluirComentario(array $usuario, int $comentarioId): void
    {
        $row = $this->db->fetch('SELECT * FROM educaclub_comentarios WHERE id = :id', ['id' => $comentarioId]);
        if (!$row || $row['status'] === 'excluido') {
            throw new \InvalidArgumentException('Comentário não encontrado.');
        }
        $meu = $row['autor_tipo'] === $usuario['tipo'] && (int) $row['autor_id'] === (int) $usuario['id'];
        if (!$meu && $usuario['tipo'] !== 'admin') {
            throw new \InvalidArgumentException('Comentário não encontrado.');
        }
        $this->db->update(
            "UPDATE educaclub_comentarios SET status = 'excluido' WHERE id = :id",
            ['id' => $comentarioId]
        );
    }

    /**
     * @param array{tipo: string, id: int} $usuario
     */
    public function denunciar(array $usuario, string $alvoTipo, int $alvoId, string $motivo, array $alunosContexto): void
    {
        if (!in_array($alvoTipo, ['publicacao', 'comentario'], true)) {
            throw new \InvalidArgumentException('Denúncia inválida.');
        }
        $motivo = trim(strip_tags($motivo));
        if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Descreva o motivo em até 500 caracteres.');
        }
        if ($alvoTipo === 'publicacao') {
            $this->exigirVisivel($usuario, $alvoId, $alunosContexto);
        } else {
            $comentario = $this->db->fetch(
                "SELECT * FROM educaclub_comentarios WHERE id = :id AND status = 'publicado'",
                ['id' => $alvoId]
            );
            if (!$comentario) {
                throw new \InvalidArgumentException('Comentário não encontrado.');
            }
            $this->exigirVisivel($usuario, (int) $comentario['publicacao_id'], $alunosContexto);
        }
        $this->db->query(
            'INSERT INTO educaclub_denuncias (alvo_tipo, alvo_id, autor_tipo, autor_id, motivo)
             VALUES (:alvo_tipo, :alvo_id, :autor_tipo, :autor_id, :motivo)
             ON DUPLICATE KEY UPDATE motivo = VALUES(motivo), status = \'aberta\'',
            [
                'alvo_tipo' => $alvoTipo,
                'alvo_id' => $alvoId,
                'autor_tipo' => $usuario['tipo'],
                'autor_id' => (int) $usuario['id'],
                'motivo' => $motivo,
            ]
        );
    }

    /**
     * @param list<int> $ids
     */
    public function registrarVisualizacoes(array $ids, string $tipo, int $usuarioId): void
    {
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id <= 0 || $usuarioId <= 0) {
                continue;
            }
            $this->db->query(
                'INSERT IGNORE INTO educaclub_visualizacoes (publicacao_id, usuario_tipo, usuario_id)
                 VALUES (:publicacao_id, :usuario_tipo, :usuario_id)',
                ['publicacao_id' => $id, 'usuario_tipo' => $tipo, 'usuario_id' => $usuarioId]
            );
        }
    }

    /**
     * @param list<array<string, mixed>> $itens
     * @param array{tipo: string, id: int}|null $viewer
     * @return list<array<string, mixed>>
     */
    public function anexar(array $itens, ?array $viewer): array
    {
        if ($itens === []) {
            return [];
        }
        $ids = array_map(static fn ($item) => (int) $item['id'], $itens);
        [$marcas, $params] = $this->inNomeado('pub', $ids);
        $reacoes = [];
        foreach ($this->db->fetchAll(
            "SELECT publicacao_id, tipo, COUNT(*) AS total
             FROM educaclub_reacoes WHERE publicacao_id IN ({$marcas})
             GROUP BY publicacao_id, tipo",
            $params
        ) as $row) {
            $reacoes[(int) $row['publicacao_id']][$row['tipo']] = (int) $row['total'];
        }
        $comentarios = [];
        foreach ($this->db->fetchAll(
            "SELECT publicacao_id, COUNT(*) AS total
             FROM educaclub_comentarios
             WHERE status = 'publicado' AND publicacao_id IN ({$marcas})
             GROUP BY publicacao_id",
            $params
        ) as $row) {
            $comentarios[(int) $row['publicacao_id']] = (int) $row['total'];
        }
        $comentariosGestao = [];
        foreach ($this->db->fetchAll(
            "SELECT publicacao_id, COUNT(*) AS total
             FROM educaclub_comentarios
             WHERE status <> 'excluido' AND publicacao_id IN ({$marcas})
             GROUP BY publicacao_id",
            $params
        ) as $row) {
            $comentariosGestao[(int) $row['publicacao_id']] = (int) $row['total'];
        }
        $views = [];
        foreach ($this->db->fetchAll(
            "SELECT publicacao_id, COUNT(*) AS total
             FROM educaclub_visualizacoes WHERE publicacao_id IN ({$marcas})
             GROUP BY publicacao_id",
            $params
        ) as $row) {
            $views[(int) $row['publicacao_id']] = (int) $row['total'];
        }
        $minhas = [];
        if ($viewer) {
            $params['usuario_tipo'] = $viewer['tipo'];
            $params['usuario_id'] = (int) $viewer['id'];
            foreach ($this->db->fetchAll(
                "SELECT publicacao_id, tipo FROM educaclub_reacoes
                 WHERE usuario_tipo = :usuario_tipo AND usuario_id = :usuario_id AND publicacao_id IN ({$marcas})",
                $params
            ) as $row) {
                $minhas[(int) $row['publicacao_id']] = (string) $row['tipo'];
            }
        }
        foreach ($itens as &$item) {
            $id = (int) $item['id'];
            $item['reacoes'] = $reacoes[$id] ?? [];
            $item['reacao_minha'] = $minhas[$id] ?? null;
            $item['comentarios_total'] = $comentarios[$id] ?? 0;
            $item['comentarios_gestao'] = $comentariosGestao[$id] ?? 0;
            $item['visualizacoes'] = $views[$id] ?? 0;
        }
        unset($item);
        return $itens;
    }

    public function moderarComentario(int $id, string $status): void
    {
        if (!in_array($status, ['publicado', 'rejeitado', 'excluido'], true)) {
            throw new \InvalidArgumentException('Status inválido.');
        }
        $afetou = $this->db->update(
            'UPDATE educaclub_comentarios SET status = :status WHERE id = :id',
            ['status' => $status, 'id' => $id]
        );
        if ($afetou < 1) {
            throw new \InvalidArgumentException('Comentário não encontrado.');
        }
    }

    public function resolverDenuncia(int $id, string $status): void
    {
        if (!in_array($status, ['procedente', 'improcedente'], true)) {
            throw new \InvalidArgumentException('Status inválido.');
        }
        $this->db->update(
            'UPDATE educaclub_denuncias SET status = :status WHERE id = :id AND status = \'aberta\'',
            ['status' => $status, 'id' => $id]
        );
    }

    /** @return list<array<string, mixed>> */
    public function comentariosPendentes(): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM educaclub_comentarios WHERE status = 'aguardando' ORDER BY id ASC LIMIT 50"
        );
    }

    /** @return list<array<string, mixed>> */
    public function denunciasAbertas(): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM educaclub_denuncias WHERE status = 'aberta' ORDER BY id ASC LIMIT 50"
        );
    }

    /**
     * @param array{tipo: string, id: int} $usuario
     * @param list<array<string, mixed>> $alunos
     * @return array<string, mixed>
     */
    private function exigirInteracao(array $usuario, int $publicacaoId, array $alunos, string $canal): array
    {
        $publicacao = $this->exigirVisivel($usuario, $publicacaoId, $alunos);
        if (!empty($publicacao['interacoes_bloqueadas'])) {
            throw new \InvalidArgumentException('As interações desta publicação estão bloqueadas.');
        }
        return $publicacao;
    }

    /**
     * @param array{tipo: string, id: int} $usuario
     * @param list<array<string, mixed>> $alunos
     * @return array<string, mixed>
     */
    private function exigirVisivel(array $usuario, int $publicacaoId, array $alunos): array
    {
        $publicacao = $this->publicacoes->porId($publicacaoId);
        if (!$publicacao) {
            throw new \InvalidArgumentException('Publicação não encontrada.');
        }
        if ($usuario['tipo'] === 'admin') {
            return $publicacao;
        }
        if ($usuario['tipo'] === 'professor') {
            $autor = $publicacao['autor_tipo'] === 'professor' && (int) $publicacao['autor_id'] === (int) $usuario['id'];
            $individualAlheia = ($publicacao['alcance'] ?? '') === 'aluno' && !$autor;
            if ($autor || (!$individualAlheia && $this->acesso->publicacaoVisivelParaAlunos($publicacao, $alunos))) {
                return $publicacao;
            }
            throw new \InvalidArgumentException('Publicação não encontrada.');
        }
        if (!$this->acesso->publicacaoVisivelParaAlunos($publicacao, $alunos)) {
            throw new \InvalidArgumentException('Publicação não encontrada.');
        }
        return $publicacao;
    }

    /** @param array{tipo: string, id: int} $usuario */
    private function limite(array $usuario): void
    {
        $total = (int) ($this->db->fetch(
            'SELECT COUNT(*) AS c FROM educaclub_comentarios
             WHERE autor_tipo = :tipo AND autor_id = :id AND created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)',
            ['tipo' => $usuario['tipo'], 'id' => (int) $usuario['id']]
        )['c'] ?? 0);
        if ($total >= 8) {
            throw new \InvalidArgumentException('Aguarde um pouco antes de comentar de novo.');
        }
    }

    private function texto(string $texto): string
    {
        $texto = trim(strip_tags($texto));
        $texto = preg_replace('/\s+/', ' ', $texto) ?? '';
        if ($texto === '' || mb_strlen($texto) > 1000) {
            throw new \InvalidArgumentException('Escreva um comentário de até 1000 caracteres.');
        }
        return $texto;
    }

    /** @param array<string, mixed> $row */
    private function nomeAutor(array $row, bool $meu): string
    {
        if ($row['autor_tipo'] === 'responsavel') {
            return $meu ? 'Você' : 'Responsável';
        }
        if ($row['autor_tipo'] === 'admin') {
            return 'Coordenação';
        }
        $professor = $this->db->fetch('SELECT nome FROM professores WHERE id = :id', ['id' => (int) $row['autor_id']]);
        return (string) ($professor['nome'] ?? 'Professor');
    }

    /** @param array{tipo: string, id: int} $usuario */
    private function avisarResposta(int $paiId, array $usuario, int $publicacaoId): void
    {
        $pai = $this->db->fetch('SELECT * FROM educaclub_comentarios WHERE id = :id', ['id' => $paiId]);
        if (!$pai || $pai['autor_tipo'] !== 'responsavel') {
            return;
        }
        if ($usuario['tipo'] === 'responsavel' && (int) $pai['autor_id'] === (int) $usuario['id']) {
            return;
        }
        (new EducaClubNotificacaoService($this->db))->enfileirarAviso(
            'resposta',
            (int) $pai['autor_id'],
            'EducaClub',
            'Nova resposta no EducaClub.',
            '/educaclub?publicacao=' . $publicacaoId
        );
    }

    /**
     * Quem viu, reagiu e comentou. A coordenação vê o nome de cada pessoa.
     *
     * @return array{viram: list<array<string, string>>, reacoes: list<array<string, string>>, comentarios: list<array<string, string>>}
     */
    public function painel(int $publicacaoId): array
    {
        $vistas = $this->db->fetchAll(
            'SELECT usuario_tipo, usuario_id, created_at
             FROM educaclub_visualizacoes
             WHERE publicacao_id = :id
             ORDER BY created_at DESC',
            ['id' => $publicacaoId]
        );
        $reacoes = $this->db->fetchAll(
            'SELECT usuario_tipo, usuario_id, tipo, created_at
             FROM educaclub_reacoes
             WHERE publicacao_id = :id
             ORDER BY created_at DESC',
            ['id' => $publicacaoId]
        );
        $comentarios = $this->db->fetchAll(
            "SELECT autor_tipo, autor_id, texto, status, created_at
             FROM educaclub_comentarios
             WHERE publicacao_id = :id AND status <> 'excluido'
             ORDER BY created_at DESC",
            ['id' => $publicacaoId]
        );
        $nomes = $this->nomesPessoas(array_merge(
            $vistas,
            $reacoes,
            array_map(static function (array $comentario): array {
                return [
                    'usuario_tipo' => $comentario['autor_tipo'],
                    'usuario_id' => $comentario['autor_id'],
                ];
            }, $comentarios)
        ));
        $rotulos = [
            'curtir' => 'Curtiu',
            'amei' => 'Amei',
            'parabens' => 'Parabéns',
            'incrivel' => 'Incrível',
        ];
        $statusComentario = [
            'publicado' => 'Publicado',
            'aguardando' => 'Aguardando',
            'rejeitado' => 'Rejeitado',
        ];
        $viram = [];
        foreach ($vistas as $linha) {
            $viram[] = [
                'nome' => $this->nomePessoa($nomes, (string) $linha['usuario_tipo'], (int) $linha['usuario_id']),
                'quando' => (string) $linha['created_at'],
            ];
        }
        $listaReacoes = [];
        foreach ($reacoes as $linha) {
            $tipo = (string) $linha['tipo'];
            $listaReacoes[] = [
                'nome' => $this->nomePessoa($nomes, (string) $linha['usuario_tipo'], (int) $linha['usuario_id']),
                'tipo' => $rotulos[$tipo] ?? $tipo,
                'quando' => (string) $linha['created_at'],
            ];
        }
        $listaComentarios = [];
        foreach ($comentarios as $linha) {
            $status = (string) $linha['status'];
            $listaComentarios[] = [
                'nome' => $this->nomePessoa($nomes, (string) $linha['autor_tipo'], (int) $linha['autor_id']),
                'texto' => (string) $linha['texto'],
                'status' => $statusComentario[$status] ?? $status,
                'quando' => (string) $linha['created_at'],
            ];
        }

        return [
            'viram' => $viram,
            'reacoes' => $listaReacoes,
            'comentarios' => $listaComentarios,
        ];
    }

    /**
     * @param list<array<string, mixed>> $linhas
     * @return array<string, string>
     */
    private function nomesPessoas(array $linhas): array
    {
        $porTipo = ['responsavel' => [], 'professor' => [], 'admin' => []];
        foreach ($linhas as $linha) {
            $tipo = (string) ($linha['usuario_tipo'] ?? '');
            $id = (int) ($linha['usuario_id'] ?? 0);
            if ($id <= 0 || !isset($porTipo[$tipo])) {
                continue;
            }
            $porTipo[$tipo][] = $id;
        }
        $nomes = [];
        $tabelas = [
            'responsavel' => 'responsaveis',
            'professor' => 'professores',
            'admin' => 'usuarios',
        ];
        foreach ($tabelas as $tipo => $tabela) {
            $ids = array_values(array_unique($porTipo[$tipo]));
            if ($ids === []) {
                continue;
            }
            [$marcas, $params] = $this->inNomeado('pess', $ids);
            foreach ($this->db->fetchAll("SELECT id, nome FROM {$tabela} WHERE id IN ({$marcas})", $params) as $row) {
                $nomes[$tipo . ':' . (int) $row['id']] = (string) $row['nome'];
            }
        }

        return $nomes;
    }

    /** @param array<string, string> $nomes */
    private function nomePessoa(array $nomes, string $tipo, int $id): string
    {
        $chave = $tipo . ':' . $id;
        $nome = trim((string) ($nomes[$chave] ?? ''));
        if ($nome !== '') {
            return $nome;
        }
        return match ($tipo) {
            'professor' => 'Professor',
            'admin' => 'Coordenação',
            default => 'Responsável',
        };
    }

    /**
     * @param list<int> $ids
     * @return array{0: string, 1: array<string, int>}
     */
    private function inNomeado(string $prefixo, array $ids): array
    {
        $partes = [];
        $params = [];
        foreach (array_values($ids) as $i => $id) {
            $nome = $prefixo . $i;
            $partes[] = ':' . $nome;
            $params[$nome] = (int) $id;
        }
        return [implode(', ', $partes), $params];
    }
}
