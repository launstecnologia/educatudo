<?php

namespace App\Modulos\EducaClub\Services;

use App\Core\Database;

/**
 * Stories de 24 horas. A expiração tira o item do feed do responsável e mantém o arquivo.
 */
class EducaClubStoryService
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
     * @param array<string, mixed> $arquivo
     */
    public function criar(array $autor, array $post, array $arquivo): int
    {
        $config = $this->publicacoes->configuracao();
        if (empty($config['stories_habilitados'])) {
            throw new \InvalidArgumentException('Os stories estão desligados nesta escola.');
        }
        $publico = $this->publicacoes->montarPublico($autor, $post);
        $alunosFoto = array_values(array_unique(array_filter(array_map('intval', (array) ($post['alunos_identificaveis'] ?? [])))));
        $tmp = (string) ($arquivo['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new \InvalidArgumentException('Envie uma fotografia ou um vídeo.');
        }
        $video = str_starts_with((string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp), 'video/');
        $this->publicacoes->validarMarcacaoImagem($autor, $alunosFoto, true);
        $horas = max(1, min(48, (int) ($config['story_horas'] ?? 24)));
        $expira = date('Y-m-d H:i:s', time() + ($horas * 3600));

        $this->db->beginTransaction();
        try {
            $id = (int) $this->db->insert(
                'INSERT INTO educaclub_stories (autor_tipo, autor_id, texto, alcance, status, expira_em)
                 VALUES (:autor_tipo, :autor_id, :texto, :alcance, \'publicada\', :expira_em)',
                [
                    'autor_tipo' => $autor['tipo'],
                    'autor_id' => (int) $autor['id'],
                    'texto' => mb_substr(trim((string) ($post['texto'] ?? '')), 0, 280),
                    'alcance' => $publico['alcance'],
                    'expira_em' => $expira,
                ]
            );
            foreach ($publico['publicos'] as $item) {
                $this->db->insert(
                    'INSERT INTO educaclub_story_publicos (story_id, tipo, referencia_id, referencia_texto)
                     VALUES (:story_id, :tipo, :referencia_id, :referencia_texto)',
                    [
                        'story_id' => $id,
                        'tipo' => $item['tipo'],
                        'referencia_id' => $item['referencia_id'],
                        'referencia_texto' => $item['referencia_texto'],
                    ]
                );
            }
            if ($video && empty($config['videos_habilitados'])) {
                throw new \InvalidArgumentException('Os vídeos estão desligados nesta escola.');
            }
            $pasta = '0/story/' . $id;
            $guardado = $video
                ? $this->midia->guardarVideo($pasta, $arquivo, (int) ($config['max_video_mb'] ?? 100))
                : $this->midia->guardarPasta($pasta, $arquivo, (int) ($config['max_foto_mb'] ?? 15));
            $midiaId = (int) $this->db->insert(
                'INSERT INTO educaclub_midias
                    (publicacao_id, story_id, tipo, chave, miniatura_chave, mime, tamanho, largura, altura, ordem, capa, status)
                 VALUES
                    (NULL, :story_id, :tipo, :chave, :miniatura, :mime, :tamanho, :largura, :altura, 0, 1, :status)',
                [
                    'story_id' => $id,
                    'tipo' => $video ? 'video' : 'foto',
                    'chave' => $guardado['chave'],
                    'miniatura' => $guardado['miniatura_chave'],
                    'mime' => $guardado['mime'],
                    'tamanho' => $guardado['tamanho'],
                    'largura' => $guardado['largura'],
                    'altura' => $guardado['altura'],
                    'status' => $video ? 'processando' : 'pronta',
                ]
            );
            foreach ($alunosFoto as $alunoId) {
                $this->db->insert(
                    'INSERT IGNORE INTO educaclub_midia_alunos (midia_id, aluno_id) VALUES (:midia_id, :aluno_id)',
                    ['midia_id' => $midiaId, 'aluno_id' => $alunoId]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        if (!$video) {
            $this->avisos->avisarAlcance(
                $publico['alcance'],
                'educaclub_story_publicos',
                'story_id',
                $id,
                'Novo story da turma.',
                '/educaclub'
            );
        }
        return $id;
    }

    /**
     * @param list<array<string, mixed>> $alunos
     * @return list<array<string, mixed>>
     */
    public function listarParaAlunos(array $alunos, ?array $autorIndividual = null): array
    {
        if ($alunos === []) {
            return [];
        }
        [$visivel, $params] = $this->audiencia->sql('st', 'educaclub_story_publicos', 'story_id', $alunos, 'sto');
        $extra = '';
        if ($autorIndividual !== null) {
            $extra = " AND (st.alcance <> 'aluno' OR (st.autor_tipo = :autor_tipo AND st.autor_id = :autor_id))";
            $params['autor_tipo'] = $autorIndividual['tipo'];
            $params['autor_id'] = (int) $autorIndividual['id'];
        }
        $rows = $this->db->fetchAll(
            "SELECT st.* FROM educaclub_stories st
             WHERE st.status = 'publicada' AND st.expira_em > NOW() AND {$visivel} {$extra}
               AND EXISTS (
                    SELECT 1 FROM educaclub_midias m
                    WHERE m.story_id = st.id AND m.status = 'pronta'
               )
             ORDER BY st.id DESC
             LIMIT 40",
            $params
        );
        return $this->hidratar($rows);
    }

    public function registrarVista(int $storyId, string $tipo, int $usuarioId, array $alunos): void
    {
        $lista = $this->listarParaAlunos($alunos);
        $ok = false;
        foreach ($lista as $story) {
            if ((int) $story['id'] === $storyId) {
                $ok = true;
                break;
            }
        }
        if (!$ok) {
            throw new \InvalidArgumentException('Story não encontrado.');
        }
        $this->db->query(
            'INSERT IGNORE INTO educaclub_story_visualizacoes (story_id, usuario_tipo, usuario_id)
             VALUES (:story_id, :tipo, :usuario)',
            ['story_id' => $storyId, 'tipo' => $tipo, 'usuario' => $usuarioId]
        );
    }

    public function expirar(): int
    {
        return (int) $this->db->update(
            "UPDATE educaclub_stories SET status = 'expirada'
             WHERE status = 'publicada' AND expira_em <= NOW()"
        );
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
        $params = [];
        $marcas = [];
        foreach ($rows as $i => $row) {
            $marcas[] = ':s' . $i;
            $params['s' . $i] = (int) $row['id'];
        }
        $midias = $this->db->fetchAll(
            'SELECT * FROM educaclub_midias WHERE story_id IN (' . implode(', ', $marcas) . ") AND status = 'pronta'",
            $params
        );
        $por = [];
        foreach ($midias as $midia) {
            $por[(int) $midia['story_id']] = $midia;
        }
        $autores = [];
        foreach ($rows as &$row) {
            $chave = $row['autor_tipo'] . ':' . $row['autor_id'];
            if (!isset($autores[$chave])) {
                $autores[$chave] = $row['autor_tipo'] === 'professor'
                    ? (string) ($this->db->fetch('SELECT nome FROM professores WHERE id = :id', ['id' => (int) $row['autor_id']])['nome'] ?? 'Professor')
                    : 'Coordenação';
            }
            $row['autor_nome'] = $autores[$chave];
            $row['midia'] = $por[(int) $row['id']] ?? null;
        }
        unset($row);
        return $rows;
    }
}
