<?php

namespace App\Modulos\EducaClub\Services;

use App\Core\Database;
use App\Helpers\AvatarUrlHelper;
use App\Policies\EducaClubAcessoPolicy;

/**
 * Publicação, rascunho, agendamento e feed do EducaClub.
 */
class EducaClubPublicacaoService
{
    private $db;
    private EducaClubAcessoPolicy $acesso;
    private EducaClubMidiaService $midia;
    private EducaClubNotificacaoService $notificacao;

    public function __construct($db = null)
    {
        $this->db = $db ?: Database::getInstance();
        $this->acesso = new EducaClubAcessoPolicy($this->db);
        $this->midia = new EducaClubMidiaService();
        $this->notificacao = new EducaClubNotificacaoService($this->db);
    }

    public function configuracao(): array
    {
        $row = $this->db->fetch('SELECT * FROM educaclub_configuracoes ORDER BY id ASC LIMIT 1');
        if ($row) {
            return $row;
        }
        $this->db->insert('INSERT INTO educaclub_configuracoes (id) VALUES (1)');
        return $this->db->fetch('SELECT * FROM educaclub_configuracoes WHERE id = 1') ?: [];
    }

    public function salvarConfiguracao(array $post): void
    {
        $this->configuracao();
        $this->db->update(
            'UPDATE educaclub_configuracoes SET
                feed_habilitado = :feed,
                fotos_habilitadas = :fotos,
                exigir_aprovacao = :aprovacao,
                publicacao_individual = :individual,
                exigir_autorizacao_imagem = :imagem,
                max_midias = :max_midias,
                max_foto_mb = :max_foto,
                reacoes_habilitadas = :reacoes,
                comentarios_habilitados = :comentarios,
                comentarios_modo = :modo,
                stories_habilitados = :stories,
                albuns_habilitados = :albuns,
                videos_habilitados = :videos,
                max_video_mb = :max_video,
                max_video_segundos = :max_segundos,
                story_horas = :story_horas
             WHERE id = 1',
            [
                'feed' => !empty($post['feed_habilitado']) ? 1 : 0,
                'fotos' => !empty($post['fotos_habilitadas']) ? 1 : 0,
                'aprovacao' => !empty($post['exigir_aprovacao']) ? 1 : 0,
                'individual' => !empty($post['publicacao_individual']) ? 1 : 0,
                'imagem' => !empty($post['exigir_autorizacao_imagem']) ? 1 : 0,
                'max_midias' => max(1, min(20, (int) ($post['max_midias'] ?? 20))),
                'max_foto' => max(1, min(15, (int) ($post['max_foto_mb'] ?? 15))),
                'reacoes' => !empty($post['reacoes_habilitadas']) ? 1 : 0,
                'comentarios' => ($post['comentarios_modo'] ?? 'desligado') !== 'desligado' ? 1 : 0,
                'modo' => in_array($post['comentarios_modo'] ?? '', ['desligado', 'livre', 'aprovacao'], true) ? $post['comentarios_modo'] : 'desligado',
                'stories' => !empty($post['stories_habilitados']) ? 1 : 0,
                'albuns' => !empty($post['albuns_habilitados']) ? 1 : 0,
                'videos' => !empty($post['videos_habilitados']) ? 1 : 0,
                'max_video' => max(1, min(100, (int) ($post['max_video_mb'] ?? 100))),
                'max_segundos' => max(10, min(180, (int) ($post['max_video_segundos'] ?? 180))),
                'story_horas' => max(1, min(48, (int) ($post['story_horas'] ?? 24))),
            ]
        );
        $nomes = $post['categoria_nome'] ?? [];
        $cores = $post['categoria_cor'] ?? [];
        $ordens = $post['categoria_ordem'] ?? [];
        $ativos = $post['categoria_ativo'] ?? [];
        $ids = $post['categoria_id'] ?? [];
        if (!is_array($nomes)) {
            return;
        }
        foreach ($nomes as $i => $nome) {
            $nome = trim((string) $nome);
            if ($nome === '') {
                continue;
            }
            $dados = [
                'nome' => mb_substr($nome, 0, 80),
                'cor' => $this->cor((string) ($cores[$i] ?? '#0f766e')),
                'ordem' => (int) ($ordens[$i] ?? 0),
                'ativo' => !empty($ativos[$i]) ? 1 : 0,
            ];
            $id = (int) ($ids[$i] ?? 0);
            if ($id > 0) {
                $dados['id'] = $id;
                $this->db->update(
                    'UPDATE educaclub_categorias SET nome = :nome, cor = :cor, ordem = :ordem, ativo = :ativo WHERE id = :id',
                    $dados
                );
                continue;
            }
            $this->db->insert(
                'INSERT INTO educaclub_categorias (nome, cor, ordem, ativo) VALUES (:nome, :cor, :ordem, :ativo)',
                $dados
            );
        }
    }

    public function definirImagemAluno(int $alunoId, bool $permitido): void
    {
        if ($alunoId <= 0) {
            throw new \InvalidArgumentException('Selecione o aluno.');
        }
        $existe = $this->db->fetch('SELECT id FROM alunos WHERE id = :id AND ativo = 1', ['id' => $alunoId]);
        if (!$existe) {
            throw new \InvalidArgumentException('Aluno não encontrado.');
        }
        $this->db->query(
            'INSERT INTO educaclub_imagem_alunos (aluno_id, permitido) VALUES (:aluno_id, :permitido)
             ON DUPLICATE KEY UPDATE permitido = VALUES(permitido), updated_at = CURRENT_TIMESTAMP',
            ['aluno_id' => $alunoId, 'permitido' => $permitido ? 1 : 0]
        );
    }

    public function categorias(bool $somenteAtivas = false): array
    {
        $where = $somenteAtivas ? 'WHERE ativo = 1' : '';
        return $this->db->fetchAll("SELECT * FROM educaclub_categorias {$where} ORDER BY ordem, nome");
    }

    public function turmasAtivas(): array
    {
        return $this->db->fetchAll(
            'SELECT id, nome, serie, ano_letivo_id, serie_id, curso_id, curso_novo_id, tipo_ensino
             FROM turmas WHERE ativo = 1 ORDER BY nome'
        );
    }

    public function seriesAtivas(): array
    {
        return $this->db->fetchAll('SELECT id, nome FROM serie WHERE ativo = 1 ORDER BY ordem, nome');
    }

    public function cursosAtivos(): array
    {
        return $this->db->fetchAll('SELECT id, nome FROM curso WHERE ativo = 1 ORDER BY ordem, nome');
    }

    public function etapasAtivas(): array
    {
        return $this->db->fetchAll(
            "SELECT DISTINCT tipo_ensino FROM turmas WHERE tipo_ensino IS NOT NULL AND tipo_ensino <> '' ORDER BY tipo_ensino"
        );
    }

    /** @return list<int> */
    public function alunosMarcados(int $publicacaoId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT ma.aluno_id
             FROM educaclub_midia_alunos ma
             INNER JOIN educaclub_midias m ON m.id = ma.midia_id
             WHERE m.publicacao_id = :id',
            ['id' => $publicacaoId]
        );
        return array_map('intval', array_column($rows, 'aluno_id'));
    }

    /**
     * @param array{tipo: string, id: int} $autor
     * @return array{id: int, status: string}
     */
    /**
     * @param array{tipo: string, id: int} $autor
     * @return array{alcance: string, publicos: list<array{tipo: string, referencia_id: int, referencia_texto: string}>}
     */
    public function montarPublico(array $autor, array $post): array
    {
        $config = $this->configuracao();
        $alcance = (string) ($post['alcance'] ?? 'turma');
        return [
            'alcance' => $alcance,
            'publicos' => $this->validarPublicos($autor, $alcance, $post, $config),
        ];
    }

    /**
     * @param array{tipo: string, id: int} $autor
     * @param list<int> $alunosFoto
     */
    public function validarMarcacaoImagem(array $autor, array $alunosFoto, bool $temFoto): void
    {
        $config = $this->configuracao();
        $this->validarAlunosFoto($autor, $alunosFoto, !empty($config['exigir_autorizacao_imagem']), $temFoto);
    }

    public function salvar(array $autor, array $post, array $arquivos, ?int $publicacaoId = null, array $videos = []): array
    {
        $config = $this->configuracao();
        $atual = null;
        if ($publicacaoId !== null) {
            $atual = $this->porId($publicacaoId);
            if (!$atual || !$this->podeEditar($autor, $atual)) {
                throw new \InvalidArgumentException('Publicação não encontrada.');
            }
            if (in_array($atual['status'], ['excluida', 'arquivada'], true)) {
                throw new \InvalidArgumentException('Esta publicação não pode ser alterada.');
            }
        }

        $texto = trim((string) ($post['texto'] ?? ''));
        $titulo = trim((string) ($post['titulo'] ?? ''));
        if ($texto === '' && $this->contarArquivos($arquivos) === 0 && $publicacaoId === null) {
            throw new \InvalidArgumentException('Escreva a publicação ou envie uma fotografia.');
        }
        $categoriaId = (int) ($post['categoria_id'] ?? 0);
        if ($categoriaId > 0) {
            $categoria = $this->db->fetch(
                'SELECT id FROM educaclub_categorias WHERE id = :id AND ativo = 1',
                ['id' => $categoriaId]
            );
            if (!$categoria) {
                throw new \InvalidArgumentException('Categoria inválida.');
            }
        } else {
            $categoriaId = null;
        }

        $alcance = (string) ($post['alcance'] ?? 'turma');
        $publicos = $this->validarPublicos($autor, $alcance, $post, $config);
        $status = $this->definirStatus($autor, (string) ($post['acao'] ?? 'rascunho'), $post, $config);
        $alunosFoto = array_values(array_unique(array_filter(array_map('intval', (array) ($post['alunos_identificaveis'] ?? [])))));
        $remover = array_values(array_filter(array_map('intval', (array) ($post['remover_midia'] ?? []))));
        $fotosRestantes = $atual ? $this->fotosRestantes((int) $atual['id'], $remover) : 0;
        $temFoto = $this->contarArquivos($arquivos) > 0 || $fotosRestantes > 0;
        $this->validarAlunosFoto($autor, $alunosFoto, !empty($config['exigir_autorizacao_imagem']), $temFoto);

        $this->db->beginTransaction();
        try {
            $dados = [
                'categoria_id' => $categoriaId,
                'titulo' => $titulo !== '' ? mb_substr($titulo, 0, 180) : null,
                'texto' => $texto,
                'alcance' => $alcance,
                'status' => $status['status'],
                'permite_comentarios' => $this->opcaoSocial($post, 'permite_comentarios'),
                'permite_reacoes' => $this->opcaoSocial($post, 'permite_reacoes'),
                'interacoes_bloqueadas' => $this->interacoesBloqueadas($post),
                'enviar_notificacao' => !empty($post['enviar_notificacao']) ? 1 : 0,
                'fixada' => ($autor['tipo'] === 'admin' && !empty($post['fixada'])) ? 1 : 0,
                'data_atividade' => $this->dataOuNula($post['data_atividade'] ?? ''),
                'agendada_para' => $status['agendada_para'],
                'publicada_em' => $status['publicada_em'],
            ];
            if ($atual) {
                $dados['id'] = (int) $atual['id'];
                $this->db->update(
                    'UPDATE educaclub_publicacoes SET
                        categoria_id = :categoria_id, titulo = :titulo, texto = :texto, alcance = :alcance,
                        status = :status, permite_comentarios = :permite_comentarios, permite_reacoes = :permite_reacoes,
                        interacoes_bloqueadas = :interacoes_bloqueadas,
                        enviar_notificacao = :enviar_notificacao, fixada = :fixada, data_atividade = :data_atividade,
                        agendada_para = :agendada_para, publicada_em = :publicada_em
                     WHERE id = :id',
                    $dados
                );
                $id = (int) $atual['id'];
                $this->db->query('DELETE FROM educaclub_publicacao_publicos WHERE publicacao_id = :id', ['id' => $id]);
            } else {
                $dados['autor_tipo'] = $autor['tipo'];
                $dados['autor_id'] = (int) $autor['id'];
                $id = (int) $this->db->insert(
                    'INSERT INTO educaclub_publicacoes
                        (autor_tipo, autor_id, categoria_id, titulo, texto, alcance, status, permite_comentarios,
                         permite_reacoes, interacoes_bloqueadas, enviar_notificacao, fixada, data_atividade, agendada_para, publicada_em)
                     VALUES
                        (:autor_tipo, :autor_id, :categoria_id, :titulo, :texto, :alcance, :status, :permite_comentarios,
                         :permite_reacoes, :interacoes_bloqueadas, :enviar_notificacao, :fixada, :data_atividade, :agendada_para, :publicada_em)',
                    $dados
                );
            }
            foreach ($publicos as $publico) {
                $this->db->insert(
                    'INSERT INTO educaclub_publicacao_publicos (publicacao_id, tipo, referencia_id, referencia_texto)
                     VALUES (:publicacao_id, :tipo, :referencia_id, :referencia_texto)',
                    [
                        'publicacao_id' => $id,
                        'tipo' => $publico['tipo'],
                        'referencia_id' => $publico['referencia_id'],
                        'referencia_texto' => $publico['referencia_texto'],
                    ]
                );
            }
            $this->registrarEvento($id, $atual['status'] ?? null, $status['status'], $autor);
            $this->removerMidias($id, (array) ($post['remover_midia'] ?? []));
            $novasFotos = [];
            if (!empty($config['fotos_habilitadas'])) {
                $novasFotos = $this->anexarFotos($id, $publicos, $arquivos, $config, $alunosFoto);
            } elseif ($this->contarArquivos($arquivos) > 0) {
                throw new \InvalidArgumentException('O envio de fotografias está desligado nesta escola.');
            }
            $this->anexarVideos($id, $publicos, $videos, $config, $alunosFoto);
            $this->ordenarFaixa($id, (array) ($post['faixa'] ?? []), $novasFotos);
            $this->vincularAlunosNasMidias($id, $alunosFoto);
            if ($status['status'] === 'publicada' && !empty($dados['enviar_notificacao'])) {
                $this->notificacao->enfileirar($id);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        return ['id' => $id, 'status' => $status['status']];
    }

    public function excluir(array $autor, int $id): void
    {
        $atual = $this->porId($id);
        if (!$atual || !$this->podeEditar($autor, $atual)) {
            throw new \InvalidArgumentException('Publicação não encontrada.');
        }
        $this->db->update(
            "UPDATE educaclub_publicacoes SET status = 'excluida', excluida_em = NOW() WHERE id = :id",
            ['id' => $id]
        );
        $this->registrarEvento($id, (string) $atual['status'], 'excluida', $autor);
    }

    public function porId(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM educaclub_publicacoes WHERE id = :id', ['id' => $id]);
        return $row ?: null;
    }

    public function podeEditar(array $autor, array $publicacao): bool
    {
        if ($autor['tipo'] === 'admin') {
            return true;
        }
        return $autor['tipo'] === 'professor'
            && $publicacao['autor_tipo'] === 'professor'
            && (int) $publicacao['autor_id'] === (int) $autor['id'];
    }

    /**
     * @param list<array<string, mixed>> $alunos
     * @return array{itens: list<array<string, mixed>>, proximo_cursor: ?string}
     */
    public function feed(array $alunos, ?string $cursor, int $limite = 10, int $categoriaId = 0, ?array $autorIndividual = null): array
    {
        $limite = max(1, min(20, $limite));
        if ($alunos === []) {
            return ['itens' => [], 'proximo_cursor' => null];
        }
        [$visivel, $params] = $this->clausulaVisibilidade($alunos);
        $extra = '';
        if ($autorIndividual !== null) {
            $extra .= " AND (p.alcance <> 'aluno' OR (p.autor_tipo = :autor_ind_tipo AND p.autor_id = :autor_ind_id))";
            $params['autor_ind_tipo'] = (string) $autorIndividual['tipo'];
            $params['autor_ind_id'] = (int) $autorIndividual['id'];
        }
        if ($categoriaId > 0) {
            $extra .= ' AND p.categoria_id = :categoria_id';
            $params['categoria_id'] = $categoriaId;
        }
        $cursorSql = $this->sqlCursor($cursor, $params);
        $limiteSql = (int) ($limite + 1);
        $rows = $this->db->fetchAll(
            "SELECT p.* FROM educaclub_publicacoes p
             WHERE p.status = 'publicada' AND p.excluida_em IS NULL AND {$visivel} {$extra} {$cursorSql}
             ORDER BY p.fixada DESC, p.publicada_em DESC, p.id DESC
             LIMIT {$limiteSql}",
            $params
        );
        return $this->paginar($rows, $limite);
    }

    public function listarAutor(string $tipo, int $autorId, string $visao, int $pagina): array
    {
        $status = [
            'rascunhos' => ['rascunho', 'rejeitada'],
            'agendadas' => ['agendada'],
            'aprovacao' => ['aguardando_aprovacao'],
        ];
        $where = 'autor_tipo = :tipo AND autor_id = :autor AND status <> \'excluida\'';
        $params = ['tipo' => $tipo, 'autor' => $autorId];
        if (isset($status[$visao])) {
            [$marcas, $statusParams] = $this->inTexto('st', $status[$visao]);
            $where .= " AND status IN ({$marcas})";
            $params += $statusParams;
        }
        return $this->paginaOffset($where, $params, $pagina);
    }

    public function listarAdmin(array $filtros, int $pagina): array
    {
        $where = "status <> 'excluida'";
        $params = [];
        $status = (string) ($filtros['status'] ?? '');
        if ($status !== '') {
            $where .= ' AND status = :status';
            $params['status'] = $status;
        }
        $turmaId = (int) ($filtros['turma_id'] ?? 0);
        if ($turmaId > 0) {
            $where .= " AND (
                alcance = 'escola'
                OR id IN (
                    SELECT publicacao_id FROM educaclub_publicacao_publicos
                    WHERE tipo = 'turma' AND referencia_id = :turma_id
                )
            )";
            $params['turma_id'] = $turmaId;
        }
        $categoriaId = (int) ($filtros['categoria_id'] ?? 0);
        if ($categoriaId > 0) {
            $where .= ' AND categoria_id = :categoria_id';
            $params['categoria_id'] = $categoriaId;
        }
        return $this->paginaOffset($where, $params, $pagina);
    }

    public function hidratar(array $rows, string $midiaBase): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn ($row) => (int) $row['id'], $rows);
        [$marcas, $params] = $this->inNomeado('pub', $ids);
        $midias = $this->db->fetchAll(
            "SELECT * FROM educaclub_midias WHERE publicacao_id IN ({$marcas}) AND status = 'pronta' ORDER BY ordem, id",
            $params
        );
        $publicos = $this->db->fetchAll(
            "SELECT pp.*, t.nome AS turma_nome
             FROM educaclub_publicacao_publicos pp
             LEFT JOIN turmas t ON pp.tipo = 'turma' AND t.id = pp.referencia_id
             WHERE pp.publicacao_id IN ({$marcas})",
            $params
        );
        $porMidia = [];
        foreach ($midias as $midia) {
            $porMidia[(int) $midia['publicacao_id']][] = $midia;
        }
        $porPublico = [];
        foreach ($publicos as $publico) {
            $porPublico[(int) $publico['publicacao_id']][] = $publico;
        }
        $autores = $this->nomesAutores($rows);
        $categorias = [];
        foreach ($this->categorias() as $categoria) {
            $categorias[(int) $categoria['id']] = $categoria;
        }
        $saida = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $row['midias'] = $porMidia[$id] ?? [];
            $row['publicos'] = $porPublico[$id] ?? [];
            $autor = $autores[$row['autor_tipo'] . ':' . $row['autor_id']] ?? null;
            $row['autor_nome'] = is_array($autor) ? ($autor['nome'] ?? 'Escola') : 'Escola';
            $row['autor_foto'] = is_array($autor) ? ($autor['foto'] ?? null) : null;
            $row['categoria'] = $categorias[(int) ($row['categoria_id'] ?? 0)] ?? null;
            $row['midia_base'] = $midiaBase;
            $saida[] = $row;
        }
        return $saida;
    }

    public function serializarApi(array $item): array
    {
        $turmas = [];
        foreach ($item['publicos'] as $publico) {
            $nome = $this->rotuloPublico($publico);
            if ($nome === '') {
                continue;
            }
            $turmas[] = [
                'id' => (int) ($publico['referencia_id'] ?? 0),
                'name' => $nome,
            ];
        }
        $filhos = [];
        foreach ($item['filhos_turma'] ?? [] as $filho) {
            $turma = trim((string) ($filho['turma_nome'] ?? ''));
            if ($turma === '') {
                continue;
            }
            $filhos[] = [
                'name' => (string) ($filho['nome'] ?? ''),
                'class_name' => $turma,
            ];
        }
        $midias = [];
        foreach ($item['midias'] as $midia) {
            $midias[] = [
                'id' => (int) $midia['id'],
                'type' => (string) ($midia['tipo'] ?? 'foto'),
                'mime' => (string) ($midia['mime'] ?? 'image/jpeg'),
                'url' => rtrim((string) URL, '/') . '/api/v1/educaclub/media/' . (int) $midia['id'],
            ];
        }
        $categoria = $item['categoria'];
        return [
            'id' => (int) $item['id'],
            'author_name' => (string) $item['autor_nome'],
            'author_photo' => $item['autor_foto'] ?? null,
            'classes' => $turmas,
            'student_classes' => $filhos,
            'published_at' => $item['publicada_em'],
            'category' => $categoria ? [
                'id' => (int) $categoria['id'],
                'name' => (string) $categoria['nome'],
                'color' => (string) $categoria['cor'],
            ] : null,
            'title' => $item['titulo'],
            'text' => (string) $item['texto'],
            'pinned' => (int) $item['fixada'] === 1,
            'media' => $midias,
            'reactions' => $item['reacoes'] ?? [],
            'my_reaction' => $item['reacao_minha'] ?? null,
            'comments_count' => (int) ($item['comentarios_total'] ?? 0),
            'views' => (int) ($item['visualizacoes'] ?? 0),
            'comments_open' => EducaClubInteracaoService::aceita($item, 'permite_comentarios'),
            'reactions_open' => EducaClubInteracaoService::aceita($item, 'permite_reacoes'),
        ];
    }

    public function midiaVisivel(int $midiaId, array $alunos): ?array
    {
        $bruta = $this->db->fetch('SELECT * FROM educaclub_midias WHERE id = :id', ['id' => $midiaId]);
        if (!$bruta || ($bruta['status'] ?? '') !== 'pronta') {
            return null;
        }
        if ((int) ($bruta['album_id'] ?? 0) > 0) {
            return $this->midiaDeConteudo($bruta, $alunos, 'educaclub_albuns', 'educaclub_album_publicos', 'album_id', 'albm');
        }
        if ((int) ($bruta['story_id'] ?? 0) > 0) {
            return $this->midiaDeStory($bruta, $alunos);
        }
        $midia = $this->db->fetch(
            'SELECT m.*, p.status AS status_publicacao, p.excluida_em, p.id AS publicacao_real, p.alcance
             FROM educaclub_midias m
             INNER JOIN educaclub_publicacoes p ON p.id = m.publicacao_id
             WHERE m.id = :id',
            ['id' => $midiaId]
        );
        if (!$midia) {
            return null;
        }
        $publicacao = [
            'id' => (int) $midia['publicacao_real'],
            'status' => $midia['status_publicacao'],
            'excluida_em' => $midia['excluida_em'],
            'alcance' => $midia['alcance'],
        ];
        if (!$this->acesso->publicacaoVisivelParaAlunos($publicacao, $alunos)) {
            return null;
        }
        return $midia;
    }

    /**
     * @param array<string, mixed> $midia
     * @param list<array<string, mixed>> $alunos
     */
    private function midiaDeConteudo(array $midia, array $alunos, string $tabela, string $publicos, string $fk, string $prefixo): ?array
    {
        if ($alunos === [] || $tabela !== 'educaclub_albuns' || $publicos !== 'educaclub_album_publicos' || $fk !== 'album_id') {
            return null;
        }
        $id = (int) $midia[$fk];
        $registro = $this->db->fetch("SELECT id, status FROM {$tabela} WHERE id = :id", ['id' => $id]);
        if (!$registro || ($registro['status'] ?? '') !== 'publicada') {
            return null;
        }
        [$sql, $params] = (new EducaClubAudiencia())->sql('al', $publicos, $fk, $alunos, $prefixo);
        $params['conteudo_id'] = $id;
        $ok = $this->db->fetch("SELECT al.id FROM {$tabela} al WHERE al.id = :conteudo_id AND {$sql}", $params);
        return $ok ? $midia : null;
    }

    /**
     * @param array<string, mixed> $midia
     * @param list<array<string, mixed>> $alunos
     */
    private function midiaDeStory(array $midia, array $alunos): ?array
    {
        if ($alunos === []) {
            return null;
        }
        $id = (int) $midia['story_id'];
        $story = $this->db->fetch(
            "SELECT id FROM educaclub_stories WHERE id = :id AND status = 'publicada' AND expira_em > NOW()",
            ['id' => $id]
        );
        if (!$story) {
            return null;
        }
        [$sql, $params] = (new EducaClubAudiencia())->sql('al', 'educaclub_story_publicos', 'story_id', $alunos, 'stmid');
        $params['conteudo_id'] = $id;
        $ok = $this->db->fetch("SELECT al.id FROM educaclub_stories al WHERE al.id = :conteudo_id AND {$sql}", $params);
        return $ok ? $midia : null;
    }

    public function acesso(): EducaClubAcessoPolicy
    {
        return $this->acesso;
    }

    public function midiaService(): EducaClubMidiaService
    {
        return $this->midia;
    }

    /**
     * @param array{tipo: string, id: int} $autor
     * @return list<array{tipo: string, referencia_id: int, referencia_texto: string}>
     */
    private function validarPublicos(array $autor, string $alcance, array $post, array $config): array
    {
        $permitidos = $autor['tipo'] === 'admin'
            ? ['turma', 'serie', 'curso', 'etapa', 'escola', 'aluno']
            : ['turma', 'aluno'];
        if (!in_array($alcance, $permitidos, true)) {
            throw new \InvalidArgumentException('Escolha um público permitido.');
        }
        if ($alcance === 'aluno' && empty($config['publicacao_individual'])) {
            throw new \InvalidArgumentException('A publicação para alunos específicos está desligada.');
        }
        if ($alcance === 'escola') {
            return [['tipo' => 'escola', 'referencia_id' => 0, 'referencia_texto' => '']];
        }
        $campo = [
            'turma' => 'turmas',
            'serie' => 'series',
            'curso' => 'cursos',
            'aluno' => 'alunos_publico',
        ][$alcance] ?? 'publicos';
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($post[$campo] ?? $post['publicos'] ?? [])))));
        $textos = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), (array) ($post['publicos_texto'] ?? []))));
        if ($alcance === 'etapa') {
            if ($textos === []) {
                throw new \InvalidArgumentException('Selecione a etapa.');
            }
            $saida = [];
            foreach ($textos as $texto) {
                $saida[] = ['tipo' => 'etapa', 'referencia_id' => 0, 'referencia_texto' => mb_substr($texto, 0, 40)];
            }
            return $saida;
        }
        if ($ids === []) {
            $mensagens = [
                'turma' => 'Marque pelo menos uma turma.',
                'serie' => 'Marque a série.',
                'curso' => 'Marque o curso.',
                'aluno' => 'Marque o aluno.',
            ];
            throw new \InvalidArgumentException($mensagens[$alcance] ?? 'Selecione o público da publicação.');
        }
        if ($autor['tipo'] === 'professor') {
            $turmas = array_map('intval', array_column($this->acesso->turmasDoProfessor((int) $autor['id']), 'id'));
            if ($alcance === 'turma') {
                foreach ($ids as $id) {
                    if (!in_array($id, $turmas, true)) {
                        throw new \InvalidArgumentException('Você não pode publicar nesta turma.');
                    }
                }
            }
            if ($alcance === 'aluno') {
                $alunos = array_map('intval', array_column($this->acesso->alunosDasTurmas($turmas), 'id'));
                foreach ($ids as $id) {
                    if (!in_array($id, $alunos, true)) {
                        throw new \InvalidArgumentException('O aluno não está nas suas turmas.');
                    }
                }
            }
        }
        $saida = [];
        foreach ($ids as $id) {
            $saida[] = ['tipo' => $alcance, 'referencia_id' => $id, 'referencia_texto' => ''];
        }
        return $saida;
    }

    /**
     * @param array{tipo: string, id: int} $autor
     * @return array{status: string, agendada_para: ?string, publicada_em: ?string}
     */
    private function definirStatus(array $autor, string $acao, array $post, array $config): array
    {
        if ($acao === 'rascunho') {
            return ['status' => 'rascunho', 'agendada_para' => null, 'publicada_em' => null];
        }
        if ($acao === 'agendar') {
            $quando = trim((string) ($post['agendada_para'] ?? ''));
            $quando = str_replace('T', ' ', $quando);
            if (strlen($quando) === 16) {
                $quando .= ':00';
            }
            $ts = strtotime($quando);
            if ($ts === false || $ts <= time()) {
                throw new \InvalidArgumentException('Escolha uma data futura para o agendamento.');
            }
            $quando = date('Y-m-d H:i:s', $ts);
            if ($autor['tipo'] === 'professor' && !empty($config['exigir_aprovacao'])) {
                return ['status' => 'aguardando_aprovacao', 'agendada_para' => $quando, 'publicada_em' => null];
            }
            return ['status' => 'agendada', 'agendada_para' => $quando, 'publicada_em' => null];
        }
        if ($autor['tipo'] === 'professor' && !empty($config['exigir_aprovacao'])) {
            return ['status' => 'aguardando_aprovacao', 'agendada_para' => null, 'publicada_em' => null];
        }
        return ['status' => 'publicada', 'agendada_para' => null, 'publicada_em' => date('Y-m-d H:i:s')];
    }

    /**
     * @param list<int> $alunosFoto
     */
    private function validarAlunosFoto(array $autor, array $alunosFoto, bool $exigir, bool $temFoto): void
    {
        if ($exigir && $temFoto && $alunosFoto === []) {
            throw new \InvalidArgumentException('Marque os alunos que aparecem nas fotografias.');
        }
        if ($alunosFoto === []) {
            return;
        }
        if ($autor['tipo'] === 'professor') {
            $turmas = array_map('intval', array_column($this->acesso->turmasDoProfessor((int) $autor['id']), 'id'));
            $permitidos = array_map('intval', array_column($this->acesso->alunosDasTurmas($turmas), 'id'));
            foreach ($alunosFoto as $alunoId) {
                if (!in_array($alunoId, $permitidos, true)) {
                    throw new \InvalidArgumentException('Há um aluno marcado fora das suas turmas.');
                }
            }
        }
        $bloqueados = $this->acesso->alunosSemAutorizacaoImagem($alunosFoto, $exigir);
        if ($bloqueados !== []) {
            throw new \InvalidArgumentException('Há aluno sem autorização de uso de imagem. Retire a marcação ou a fotografia.');
        }
    }

    /**
     * @param list<array{tipo: string, referencia_id: int, referencia_texto: string}> $publicos
     * @return list<int> ids das fotos novas, na ordem em que chegaram
     */
    private function anexarFotos(int $publicacaoId, array $publicos, array $arquivos, array $config, array $alunosFoto): array
    {
        $existentes = (int) ($this->db->fetch(
            'SELECT COUNT(*) AS c FROM educaclub_midias WHERE publicacao_id = :id',
            ['id' => $publicacaoId]
        )['c'] ?? 0);
        $novos = $this->normalizarArquivos($arquivos);
        $max = (int) ($config['max_midias'] ?? 20);
        if ($existentes + count($novos) > $max) {
            throw new \InvalidArgumentException('A publicação pode ter no máximo ' . $max . ' fotografias.');
        }
        $ano = $this->anoLetivoDosPublicos($publicos);
        $ordem = $existentes;
        $ids = [];
        foreach ($novos as $arquivo) {
            $guardado = $this->midia->guardar($publicacaoId, $ano, $arquivo, (int) ($config['max_foto_mb'] ?? 15));
            $midiaId = (int) $this->db->insert(
                'INSERT INTO educaclub_midias
                    (publicacao_id, chave, miniatura_chave, mime, tamanho, largura, altura, ordem, capa, status)
                 VALUES
                    (:publicacao_id, :chave, :miniatura_chave, :mime, :tamanho, :largura, :altura, :ordem, :capa, \'pronta\')',
                [
                    'publicacao_id' => $publicacaoId,
                    'chave' => $guardado['chave'],
                    'miniatura_chave' => $guardado['miniatura_chave'],
                    'mime' => $guardado['mime'],
                    'tamanho' => $guardado['tamanho'],
                    'largura' => $guardado['largura'],
                    'altura' => $guardado['altura'],
                    'ordem' => $ordem,
                    'capa' => $ordem === 0 ? 1 : 0,
                ]
            );
            $ids[] = $midiaId;
            foreach ($alunosFoto as $alunoId) {
                $this->db->insert(
                    'INSERT IGNORE INTO educaclub_midia_alunos (midia_id, aluno_id) VALUES (:midia_id, :aluno_id)',
                    ['midia_id' => $midiaId, 'aluno_id' => $alunoId]
                );
            }
            $ordem++;
        }

        return $ids;
    }

    /**
     * A faixa vem da gaveta: "salva:ID" para foto que já existe e "nova:INDICE" para arquivo novo.
     *
     * @param list<int|string> $faixa
     * @param list<int> $novasFotos
     */
    private function ordenarFaixa(int $publicacaoId, array $faixa, array $novasFotos): void
    {
        $tokens = [];
        foreach ($faixa as $token) {
            if (preg_match('/^(salva|nova):(\d+)$/', (string) $token, $encontrado) === 1) {
                $tokens[] = [$encontrado[1], (int) $encontrado[2]];
            }
        }
        if ($tokens === []) {
            return;
        }
        $fotos = $this->db->fetchAll(
            "SELECT id FROM educaclub_midias WHERE publicacao_id = :id AND tipo = 'foto' ORDER BY ordem, id",
            ['id' => $publicacaoId]
        );
        $porId = [];
        foreach ($fotos as $foto) {
            $porId[(int) $foto['id']] = true;
        }
        $sequencia = [];
        foreach ($tokens as [$tipo, $valor]) {
            $midiaId = $tipo === 'nova' ? (int) ($novasFotos[$valor] ?? 0) : $valor;
            if ($midiaId > 0 && isset($porId[$midiaId]) && !isset($sequencia[$midiaId])) {
                $sequencia[$midiaId] = true;
            }
        }
        foreach (array_keys($porId) as $midiaId) {
            if (!isset($sequencia[$midiaId])) {
                $sequencia[$midiaId] = true;
            }
        }
        $ordem = 0;
        foreach (array_keys($sequencia) as $midiaId) {
            $this->db->update(
                'UPDATE educaclub_midias SET ordem = :ordem, capa = :capa WHERE id = :id AND publicacao_id = :publicacao_id',
                [
                    'ordem' => $ordem,
                    'capa' => $ordem === 0 ? 1 : 0,
                    'id' => $midiaId,
                    'publicacao_id' => $publicacaoId,
                ]
            );
            $ordem++;
        }
        $videos = $this->db->fetchAll(
            "SELECT id FROM educaclub_midias WHERE publicacao_id = :id AND tipo = 'video' ORDER BY ordem, id",
            ['id' => $publicacaoId]
        );
        foreach ($videos as $video) {
            $this->db->update(
                'UPDATE educaclub_midias SET ordem = :ordem, capa = 0 WHERE id = :id AND publicacao_id = :publicacao_id',
                [
                    'ordem' => $ordem,
                    'id' => (int) $video['id'],
                    'publicacao_id' => $publicacaoId,
                ]
            );
            $ordem++;
        }
    }

    /**
     * @param list<array{tipo: string, referencia_id: int, referencia_texto: string}> $publicos
     * @param list<int> $alunosFoto
     */
    private function anexarVideos(int $publicacaoId, array $publicos, array $arquivos, array $config, array $alunosFoto): void
    {
        $novos = $this->normalizarArquivos($arquivos);
        if ($novos === []) {
            return;
        }
        if (empty($config['videos_habilitados'])) {
            throw new \InvalidArgumentException('Os vídeos estão desligados nesta escola.');
        }
        $existentes = (int) ($this->db->fetch(
            'SELECT COUNT(*) AS c FROM educaclub_midias WHERE publicacao_id = :id',
            ['id' => $publicacaoId]
        )['c'] ?? 0);
        $max = (int) ($config['max_midias'] ?? 20);
        if ($existentes + count($novos) > $max) {
            throw new \InvalidArgumentException('A publicação pode ter no máximo ' . $max . ' mídias.');
        }
        $ano = $this->anoLetivoDosPublicos($publicos);
        $ordem = $existentes;
        foreach ($novos as $arquivo) {
            $guardado = $this->midia->guardarVideo($ano . '/' . $publicacaoId, $arquivo, (int) ($config['max_video_mb'] ?? 100));
            $midiaId = (int) $this->db->insert(
                'INSERT INTO educaclub_midias
                    (publicacao_id, tipo, chave, miniatura_chave, mime, tamanho, largura, altura, ordem, capa, status)
                 VALUES
                    (:publicacao_id, \'video\', :chave, :miniatura_chave, :mime, :tamanho, :largura, :altura, :ordem, 0, \'processando\')',
                [
                    'publicacao_id' => $publicacaoId,
                    'chave' => $guardado['chave'],
                    'miniatura_chave' => $guardado['miniatura_chave'],
                    'mime' => $guardado['mime'],
                    'tamanho' => $guardado['tamanho'],
                    'largura' => $guardado['largura'],
                    'altura' => $guardado['altura'],
                    'ordem' => $ordem,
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

    /**
     * @param list<int> $alunosFoto
     */
    private function vincularAlunosNasMidias(int $publicacaoId, array $alunosFoto): void
    {
        $midias = $this->db->fetchAll(
            'SELECT id FROM educaclub_midias WHERE publicacao_id = :id',
            ['id' => $publicacaoId]
        );
        foreach ($midias as $midia) {
            $this->db->query('DELETE FROM educaclub_midia_alunos WHERE midia_id = :id', ['id' => (int) $midia['id']]);
            foreach ($alunosFoto as $alunoId) {
                $this->db->insert(
                    'INSERT INTO educaclub_midia_alunos (midia_id, aluno_id) VALUES (:midia_id, :aluno_id)',
                    ['midia_id' => (int) $midia['id'], 'aluno_id' => $alunoId]
                );
            }
        }
    }

    /**
     * @param list<int|string> $ids
     */
    /** @param list<int> $remover */
    private function fotosRestantes(int $publicacaoId, array $remover): int
    {
        if ($remover === []) {
            $row = $this->db->fetch(
                'SELECT COUNT(*) AS c FROM educaclub_midias WHERE publicacao_id = :id',
                ['id' => $publicacaoId]
            );
            return (int) ($row['c'] ?? 0);
        }
        [$marcas, $params] = $this->inNomeado('rm', $remover);
        $params['id'] = $publicacaoId;
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS c FROM educaclub_midias WHERE publicacao_id = :id AND id NOT IN ({$marcas})",
            $params
        );
        return (int) ($row['c'] ?? 0);
    }

    private function removerMidias(int $publicacaoId, array $ids): void
    {
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $this->db->query(
                'DELETE FROM educaclub_midias WHERE id = :id AND publicacao_id = :publicacao_id',
                ['id' => $id, 'publicacao_id' => $publicacaoId]
            );
        }
    }

    /**
     * @param list<array{tipo: string, referencia_id: int, referencia_texto: string}> $publicos
     */
    private function anoLetivoDosPublicos(array $publicos): int
    {
        foreach ($publicos as $publico) {
            if ($publico['tipo'] === 'turma' && $publico['referencia_id'] > 0) {
                $turma = $this->db->fetch(
                    'SELECT ano_letivo_id FROM turmas WHERE id = :id',
                    ['id' => $publico['referencia_id']]
                );
                if (!empty($turma['ano_letivo_id'])) {
                    return (int) $turma['ano_letivo_id'];
                }
            }
        }
        return 0;
    }

    /**
     * @param list<array<string, mixed>> $alunos
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function clausulaVisibilidade(array $alunos): array
    {
        return (new EducaClubAudiencia())->sql('p', 'educaclub_publicacao_publicos', 'publicacao_id', $alunos, 'vis');
    }

    /**
     * @param array<string, mixed> $params
     */
    private function sqlCursor(?string $cursor, array &$params): string
    {
        if ($cursor === null || $cursor === '') {
            return '';
        }
        $partes = explode('|', $cursor, 3);
        if (count($partes) !== 3) {
            return '';
        }
        $fixada = (int) $partes[0] === 1 ? 1 : 0;
        $params['cursor_fixada_a'] = $fixada;
        $params['cursor_fixada_b'] = $fixada;
        $params['cursor_fixada_c'] = $fixada;
        $params['cursor_em_a'] = $partes[1];
        $params['cursor_em_b'] = $partes[1];
        $params['cursor_id'] = (int) $partes[2];
        return "AND (
            p.fixada < :cursor_fixada_a
            OR (p.fixada = :cursor_fixada_b AND p.publicada_em < :cursor_em_a)
            OR (p.fixada = :cursor_fixada_c AND p.publicada_em = :cursor_em_b AND p.id < :cursor_id)
        )";
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{itens: list<array<string, mixed>>, proximo_cursor: ?string}
     */
    private function paginar(array $rows, int $limite): array
    {
        $proximo = null;
        if (count($rows) > $limite) {
            $rows = array_slice($rows, 0, $limite);
            $ultimo = $rows[$limite - 1];
            $proximo = ((int) $ultimo['fixada']) . '|' . (string) $ultimo['publicada_em'] . '|' . (int) $ultimo['id'];
        }
        return ['itens' => $rows, 'proximo_cursor' => $proximo];
    }

    private function paginaOffset(string $where, array $params, int $pagina): array
    {
        $porPagina = 10;
        $pagina = max(1, $pagina);
        $total = (int) ($this->db->fetch(
            "SELECT COUNT(*) AS c FROM educaclub_publicacoes WHERE {$where}",
            $params
        )['c'] ?? 0);
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min($pagina, $paginas);
        $offset = ($pagina - 1) * $porPagina;
        $rows = $this->db->fetchAll(
            "SELECT * FROM educaclub_publicacoes WHERE {$where}
             ORDER BY COALESCE(publicada_em, created_at) DESC, id DESC
             LIMIT {$porPagina} OFFSET {$offset}",
            $params
        );
        return ['itens' => $rows, 'pagina' => $pagina, 'paginas' => $paginas, 'total' => $total];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, array{nome: string, foto: ?string}>
     */
    private function nomesAutores(array $rows): array
    {
        $professores = [];
        $admins = [];
        foreach ($rows as $row) {
            if ($row['autor_tipo'] === 'professor') {
                $professores[] = (int) $row['autor_id'];
            } else {
                $admins[] = (int) $row['autor_id'];
            }
        }
        $nomes = [];
        if ($professores !== []) {
            [$marcas, $params] = $this->inNomeado('prof', array_values(array_unique($professores)));
            foreach ($this->db->fetchAll("SELECT id, nome, avatar_url FROM professores WHERE id IN ({$marcas})", $params) as $row) {
                $nomes['professor:' . $row['id']] = [
                    'nome' => (string) $row['nome'],
                    'foto' => $this->fotoAutor($row['avatar_url'] ?? null),
                ];
            }
        }
        if ($admins !== []) {
            [$marcas, $params] = $this->inNomeado('adm', array_values(array_unique($admins)));
            foreach ($this->db->fetchAll("SELECT id, nome, avatar_url FROM usuarios WHERE id IN ({$marcas})", $params) as $row) {
                $nomes['admin:' . $row['id']] = [
                    'nome' => (string) $row['nome'],
                    'foto' => $this->fotoAutor($row['avatar_url'] ?? null),
                ];
            }
        }
        return $nomes;
    }

    private function fotoAutor(mixed $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        $caminho = parse_url($url, PHP_URL_PATH);
        $caminho = is_string($caminho) && $caminho !== '' ? $caminho : $url;
        if (str_contains($caminho, '/uploads/professores/') || str_starts_with($caminho, 'professores/')) {
            $arquivo = basename($caminho);
            if ($arquivo !== '' && $arquivo !== '.' && $arquivo !== '..') {
                $url = '/media/serve?type=professores&key=' . rawurlencode($arquivo);
            }
        }

        return AvatarUrlHelper::normalizeAdminAvatarUrl($url);
    }

    /**
     * @param array{tipo: string, id: int} $autor
     */
    private function registrarEvento(int $publicacaoId, ?string $anterior, string $novo, array $autor): void
    {
        $this->db->insert(
            'INSERT INTO educaclub_eventos (publicacao_id, status_anterior, status_novo, usuario_tipo, usuario_id)
             VALUES (:publicacao_id, :anterior, :novo, :tipo, :usuario_id)',
            [
                'publicacao_id' => $publicacaoId,
                'anterior' => $anterior,
                'novo' => $novo,
                'tipo' => $autor['tipo'],
                'usuario_id' => (int) $autor['id'],
            ]
        );
    }

    private function contarArquivos(array $arquivos): int
    {
        return count($this->normalizarArquivos($arquivos));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizarArquivos(array $arquivos): array
    {
        if (!isset($arquivos['name'])) {
            return [];
        }
        if (!is_array($arquivos['name'])) {
            return ((int) ($arquivos['error'] ?? 1) === UPLOAD_ERR_OK) ? [$arquivos] : [];
        }
        $lista = [];
        foreach ($arquivos['name'] as $i => $nome) {
            if ($nome === '' || (int) ($arquivos['error'][$i] ?? 1) !== UPLOAD_ERR_OK) {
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

    private function dataOuNula(string $valor): ?string
    {
        $valor = trim($valor);
        if ($valor === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }
        return $valor;
    }

    /** @param array<string, mixed> $post */
    private function opcaoSocial(array $post, string $campo): int
    {
        if (empty($post['social_definido'])) {
            return 1;
        }
        return !empty($post[$campo]) ? 1 : 0;
    }

    /** @param array<string, mixed> $post */
    private function interacoesBloqueadas(array $post): int
    {
        if (empty($post['social_definido'])) {
            return 0;
        }
        return (empty($post['permite_reacoes']) && empty($post['permite_comentarios'])) ? 1 : 0;
    }

    /** @param array<string, mixed> $publico */
    private function rotuloPublico(array $publico): string
    {
        $tipo = (string) ($publico['tipo'] ?? '');
        if ($tipo === 'turma' && !empty($publico['turma_nome'])) {
            return (string) $publico['turma_nome'];
        }
        if ($tipo === 'escola') {
            return 'Toda a escola';
        }
        if ($tipo === 'aluno') {
            return 'Aluno específico';
        }
        $texto = trim((string) ($publico['referencia_texto'] ?? ''));
        return $texto;
    }

    private function cor(string $cor): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $cor) ? $cor : '#0f766e';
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

    /**
     * @param list<string> $valores
     * @return array{0: string, 1: array<string, string>}
     */
    private function inTexto(string $prefixo, array $valores): array
    {
        $partes = [];
        $params = [];
        foreach (array_values($valores) as $i => $valor) {
            $nome = $prefixo . $i;
            $partes[] = ':' . $nome;
            $params[$nome] = $valor;
        }
        return [implode(', ', $partes), $params];
    }
}
