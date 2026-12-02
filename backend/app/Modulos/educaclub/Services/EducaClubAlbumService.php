<?php

namespace App\Modulos\EducaClub\Services;

use App\Core\Database;

/**
 * Álbuns com o mesmo público das publicações.
 */
class EducaClubAlbumService
{
    private $db;
    private EducaClubPublicacaoService $publicacoes;
    private EducaClubAudiencia $audiencia;
    private EducaClubMidiaService $midia;
    private EducaClubNotificacaoService $avisos;

    public function __construct($db = null)
    {
        $this->db = $db ?: Database::getInstance();
        $this->publicacoes = new EducaClubPublicacaoService($this->db);
        $this->audiencia = new EducaClubAudiencia();
        $this->midia = new EducaClubMidiaService();
        $this->avisos = new EducaClubNotificacaoService($this->db);
    }

    /**
     * @param array{tipo: string, id: int} $autor
     * @param array<string, mixed> $arquivos
     */
    public function salvar(array $autor, array $post, array $arquivos, array $videos = []): int
    {
        $config = $this->publicacoes->configuracao();
        if (empty($config['albuns_habilitados'])) {
            throw new \InvalidArgumentException('Os álbuns estão desligados nesta escola.');
        }
        $titulo = trim((string) ($post['titulo'] ?? ''));
        if ($titulo === '') {
            throw new \InvalidArgumentException('Dê um título ao álbum.');
        }
        $publico = $this->publicacoes->montarPublico($autor, $post);
        $alunosFoto = array_values(array_unique(array_filter(array_map('intval', (array) ($post['alunos_identificaveis'] ?? [])))));
        $this->publicacoes->validarMarcacaoImagem($autor, $alunosFoto, true);
        $status = (string) ($post['acao'] ?? 'publicar') === 'rascunho' ? 'rascunho' : 'publicada';

        $this->db->beginTransaction();
        try {
            $id = (int) $this->db->insert(
                'INSERT INTO educaclub_albuns (autor_tipo, autor_id, titulo, descricao, alcance, status, data_evento)
                 VALUES (:autor_tipo, :autor_id, :titulo, :descricao, :alcance, :status, :data_evento)',
                [
                    'autor_tipo' => $autor['tipo'],
                    'autor_id' => (int) $autor['id'],
                    'titulo' => mb_substr($titulo, 0, 180),
                    'descricao' => trim((string) ($post['descricao'] ?? '')),
                    'alcance' => $publico['alcance'],
                    'status' => $status,
                    'data_evento' => $this->data($post['data_evento'] ?? ''),
                ]
            );
            foreach ($publico['publicos'] as $item) {
                $this->db->insert(
                    'INSERT INTO educaclub_album_publicos (album_id, tipo, referencia_id, referencia_texto)
                     VALUES (:album_id, :tipo, :referencia_id, :referencia_texto)',
                    [
                        'album_id' => $id,
                        'tipo' => $item['tipo'],
                        'referencia_id' => $item['referencia_id'],
                        'referencia_texto' => $item['referencia_texto'],
                    ]
                );
            }
            $this->anexar($id, $publico['publicos'], $arquivos, $videos, $config, $alunosFoto);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        if ($status === 'publicada') {
            $this->avisos->avisarAlcance(
                $publico['alcance'],
                'educaclub_album_publicos',
                'album_id',
                $id,
                'Novo álbum da turma.',
                '/educaclub'
            );
        }
        return $id;
    }

    /**
     * @param list<array<string, mixed>> $alunos
     * @return list<array<string, mixed>>
     */
    public function listarParaAlunos(array $alunos): array
    {
        if ($alunos === []) {
            return [];
        }
        [$visivel, $params] = $this->audiencia->sql('al', 'educaclub_album_publicos', 'album_id', $alunos, 'alb');
        $rows = $this->db->fetchAll(
            "SELECT al.* FROM educaclub_albuns al
             WHERE al.status = 'publicada' AND al.excluida_em IS NULL AND {$visivel}
             ORDER BY al.id DESC
             LIMIT 30",
            $params
        );
        return $this->hidratar($rows);
    }

    /** @return list<array<string, mixed>> */
    public function listarTodos(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT * FROM educaclub_albuns WHERE status <> 'excluida' ORDER BY id DESC LIMIT 30"
        );
        return $this->hidratar($rows);
    }

    /** @return list<array<string, mixed>> */
    public function listarAutor(string $tipo, int $autorId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT * FROM educaclub_albuns
             WHERE autor_tipo = :tipo AND autor_id = :id AND status <> 'excluida'
             ORDER BY id DESC LIMIT 30",
            ['tipo' => $tipo, 'id' => $autorId]
        );
        return $this->hidratar($rows);
    }

    public function porId(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM educaclub_albuns WHERE id = :id', ['id' => $id]);
        if (!$row) {
            return null;
        }
        return $this->hidratar([$row])[0] ?? null;
    }

    public function visivel(array $album, array $alunos): bool
    {
        if (($album['status'] ?? '') !== 'publicada') {
            return false;
        }
        $lista = $this->listarParaAlunos($alunos);
        foreach ($lista as $item) {
            if ((int) $item['id'] === (int) $album['id']) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function hidratar(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn ($row) => (int) $row['id'], $rows);
        $marcas = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $marcas[] = ':id' . $i;
            $params['id' . $i] = $id;
        }
        $in = implode(', ', $marcas);
        $midias = $this->db->fetchAll(
            "SELECT * FROM educaclub_midias WHERE album_id IN ({$in}) AND status = 'pronta' ORDER BY ordem, id",
            $params
        );
        $por = [];
        foreach ($midias as $midia) {
            $por[(int) $midia['album_id']][] = $midia;
        }
        foreach ($rows as &$row) {
            $row['midias'] = $por[(int) $row['id']] ?? [];
        }
        unset($row);
        return $rows;
    }

    /**
     * @param list<array{tipo: string, referencia_id: int, referencia_texto: string}> $publicos
     * @param array<string, mixed> $config
     * @param list<int> $alunosFoto
     */
    private function anexar(int $albumId, array $publicos, array $fotos, array $videos, array $config, array $alunosFoto): void
    {
        $ano = 0;
        foreach ($publicos as $publico) {
            if ($publico['tipo'] === 'turma' && $publico['referencia_id'] > 0) {
                $turma = $this->db->fetch('SELECT ano_letivo_id FROM turmas WHERE id = :id', ['id' => $publico['referencia_id']]);
                $ano = (int) ($turma['ano_letivo_id'] ?? 0);
                break;
            }
        }
        $ordem = 0;
        $max = (int) ($config['max_midias'] ?? 20);
        $arquivos = array_merge($this->normalizar($fotos), $this->normalizar($videos));
        if (count($arquivos) > $max) {
            throw new \InvalidArgumentException('O álbum pode ter no máximo ' . $max . ' mídias.');
        }
        if ($arquivos === []) {
            throw new \InvalidArgumentException('Envie ao menos uma fotografia ou um vídeo.');
        }
        foreach ($arquivos as $arquivo) {
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) ($arquivo['tmp_name'] ?? ''));
            $video = str_starts_with($mime, 'video/');
            if ($video && empty($config['videos_habilitados'])) {
                throw new \InvalidArgumentException('Os vídeos estão desligados nesta escola.');
            }
            $guardado = $video
                ? $this->midia->guardarVideo($ano . '/album/' . $albumId, $arquivo, (int) ($config['max_video_mb'] ?? 100))
                : $this->midia->guardarPasta($ano . '/album/' . $albumId, $arquivo, (int) ($config['max_foto_mb'] ?? 15));
            $midiaId = (int) $this->db->insert(
                'INSERT INTO educaclub_midias
                    (publicacao_id, album_id, tipo, chave, miniatura_chave, mime, tamanho, largura, altura, ordem, capa, status)
                 VALUES
                    (NULL, :album_id, :tipo, :chave, :miniatura_chave, :mime, :tamanho, :largura, :altura, :ordem, :capa, :status)',
                [
                    'album_id' => $albumId,
                    'tipo' => $video ? 'video' : 'foto',
                    'chave' => $guardado['chave'],
                    'miniatura_chave' => $guardado['miniatura_chave'],
                    'mime' => $guardado['mime'],
                    'tamanho' => $guardado['tamanho'],
                    'largura' => $guardado['largura'],
                    'altura' => $guardado['altura'],
                    'ordem' => $ordem,
                    'capa' => $ordem === 0 ? 1 : 0,
                    'status' => $video ? 'processando' : 'pronta',
                ]
            );
            foreach ($alunosFoto as $alunoId) {
                $this->db->insert(
                    'INSERT IGNORE INTO educaclub_midia_alunos (midia_id, aluno_id) VALUES (:midia_id, :aluno_id)',
                    ['midia_id' => $midiaId, 'aluno_id' => $alunoId]
                );
            }
            $ordem++;
        }
    }

    /** @return list<array<string, mixed>> */
    private function normalizar(array $arquivos): array
    {
        if (!isset($arquivos['name']) || !is_array($arquivos['name'])) {
            return [];
        }
        $lista = [];
        foreach ($arquivos['name'] as $i => $nome) {
            if ((int) ($arquivos['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $lista[] = [
                'name' => $nome,
                'type' => $arquivos['type'][$i] ?? '',
                'tmp_name' => $arquivos['tmp_name'][$i] ?? '',
                'error' => $arquivos['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $arquivos['size'][$i] ?? 0,
            ];
        }
        return $lista;
    }

    private function data(string $valor): ?string
    {
        $valor = trim($valor);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? $valor : null;
    }
}
