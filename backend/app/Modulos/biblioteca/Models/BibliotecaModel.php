<?php

namespace App\Modulos\Biblioteca\Models;

use App\Core\Database;

class BibliotecaModel
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function db(): Database
    {
        return $this->db;
    }

    public function esquemaPronto(): bool
    {
        $row = $this->db->fetch("SHOW TABLES LIKE 'biblioteca_obras'");

        return is_array($row);
    }

    public function config(): array
    {
        $row = $this->db->fetch('SELECT * FROM biblioteca_configuracoes WHERE id = 1');
        if (!is_array($row)) {
            $this->db->insert('INSERT IGNORE INTO biblioteca_configuracoes (id) VALUES (1)');
            $row = $this->db->fetch('SELECT * FROM biblioteca_configuracoes WHERE id = 1');
        }

        return is_array($row) ? $row : [];
    }

    public function salvarConfig(array $dados, int $operadorId): void
    {
        $this->db->query(
            'UPDATE biblioteca_configuracoes SET
                prazo_dias = :prazo_dias,
                limite_aluno = :limite_aluno,
                limite_professor = :limite_professor,
                limite_usuario = :limite_usuario,
                limite_renovacoes = :limite_renovacoes,
                prazo_retirada_dias = :prazo_retirada_dias,
                bloquear_atrasados = :bloquear_atrasados,
                multas_ativas = :multas_ativas,
                valor_multa_dia = :valor_multa_dia,
                contagem_prazo = :contagem_prazo,
                reserva_aluno = :reserva_aluno,
                reserva_professor = :reserva_professor,
                reserva_usuario = :reserva_usuario,
                danificado_empresta = :danificado_empresta,
                atualizado_por = :atualizado_por
             WHERE id = 1',
            $dados + ['atualizado_por' => $operadorId]
        );
    }

    public function auditar(string $entidade, int $entidadeId, string $acao, ?int $operadorId, $antes, $depois): void
    {
        $this->db->insert(
            'INSERT INTO biblioteca_auditoria (entidade, entidade_id, acao, operador_id, antes, depois)
             VALUES (:entidade, :entidade_id, :acao, :operador_id, :antes, :depois)',
            [
                'entidade' => $entidade,
                'entidade_id' => $entidadeId,
                'acao' => $acao,
                'operador_id' => $operadorId,
                'antes' => $antes === null ? null : json_encode($antes, JSON_UNESCAPED_UNICODE),
                'depois' => $depois === null ? null : json_encode($depois, JSON_UNESCAPED_UNICODE),
            ]
        );
    }

    public function categorias(bool $somenteAtivas = true): array
    {
        $sql = 'SELECT * FROM biblioteca_categorias';
        if ($somenteAtivas) {
            $sql .= ' WHERE ativo = 1';
        }

        return $this->db->fetchAll($sql . ' ORDER BY nome');
    }

    public function editoras(bool $somenteAtivas = true): array
    {
        $sql = 'SELECT * FROM biblioteca_editoras';
        if ($somenteAtivas) {
            $sql .= ' WHERE ativo = 1';
        }

        return $this->db->fetchAll($sql . ' ORDER BY nome');
    }

    public function acharOuCriarCategoria(string $nome): int
    {
        return $this->acharOuCriarCatalogo('biblioteca_categorias', $nome);
    }

    public function acharOuCriarEditora(string $nome): int
    {
        return $this->acharOuCriarCatalogo('biblioteca_editoras', $nome);
    }

    public function acharOuCriarAutor(string $nome): int
    {
        $nome = trim($nome);
        $row = $this->db->fetch('SELECT id FROM biblioteca_autores WHERE nome = :nome LIMIT 1', ['nome' => $nome]);
        if (is_array($row)) {
            $this->db->query('UPDATE biblioteca_autores SET ativo = 1 WHERE id = :id', ['id' => (int) $row['id']]);

            return (int) $row['id'];
        }

        return (int) $this->db->insert(
            'INSERT INTO biblioteca_autores (nome, ativo) VALUES (:nome, 1)',
            ['nome' => $nome]
        );
    }

    public function contarObras(array $filtros): int
    {
        [$where, $params] = $this->whereObras($filtros);
        $row = $this->db->fetch('SELECT COUNT(*) AS n FROM biblioteca_obras o ' . $where, $params);

        return (int) ($row['n'] ?? 0);
    }

    public function listarObras(array $filtros, int $limit, int $offset): array
    {
        [$where, $params] = $this->whereObras($filtros);
        $sql = 'SELECT o.*, c.nome AS categoria_nome, e.nome AS editora_nome,
                    (SELECT COUNT(*) FROM biblioteca_exemplares x WHERE x.obra_id = o.id AND x.ativo = 1) AS exemplares,
                    (SELECT COUNT(*) FROM biblioteca_exemplares x WHERE x.obra_id = o.id AND x.status = \'disponivel\' AND x.ativo = 1) AS disponiveis
                FROM biblioteca_obras o
                LEFT JOIN biblioteca_categorias c ON c.id = o.categoria_id
                LEFT JOIN biblioteca_editoras e ON e.id = o.editora_id
                ' . $where . '
                ORDER BY o.titulo
                LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;

        $linhas = $this->db->fetchAll($sql, $params);
        foreach ($linhas as &$linha) {
            $linha['autores'] = $this->nomesAutores((int) $linha['id']);
        }

        return $linhas;
    }

    public function obterObra(int $id): ?array
    {
        $row = $this->db->fetch(
            'SELECT o.*, c.nome AS categoria_nome, e.nome AS editora_nome
             FROM biblioteca_obras o
             LEFT JOIN biblioteca_categorias c ON c.id = o.categoria_id
             LEFT JOIN biblioteca_editoras e ON e.id = o.editora_id
             WHERE o.id = :id',
            ['id' => $id]
        );
        if (!is_array($row)) {
            return null;
        }
        $row['autores'] = $this->nomesAutores($id);
        $row['exemplares'] = $this->listarExemplares(['obra_id' => $id], 200, 0);

        return $row;
    }

    public function nomesAutores(int $obraId): string
    {
        $rows = $this->db->fetchAll(
            'SELECT a.nome FROM biblioteca_autores a
             INNER JOIN biblioteca_obras_autores oa ON oa.autor_id = a.id
             WHERE oa.obra_id = :id ORDER BY a.nome',
            ['id' => $obraId]
        );
        $nomes = [];
        foreach ($rows as $row) {
            $nomes[] = (string) $row['nome'];
        }

        return implode(', ', $nomes);
    }

    public function inserirObra(array $dados): int
    {
        return (int) $this->db->insert(
            'INSERT INTO biblioteca_obras
                (titulo, subtitulo, isbn, edicao, ano_publicacao, idioma, descricao, categoria_id, editora_id,
                 colecao, volume, paginas, capa, localizacao_padrao, observacoes, ativo, criado_por)
             VALUES
                (:titulo, :subtitulo, :isbn, :edicao, :ano_publicacao, :idioma, :descricao, :categoria_id, :editora_id,
                 :colecao, :volume, :paginas, :capa, :localizacao_padrao, :observacoes, 1, :criado_por)',
            $dados
        );
    }

    public function atualizarObra(int $id, array $dados): void
    {
        $dados['id'] = $id;
        $this->db->query(
            'UPDATE biblioteca_obras SET
                titulo = :titulo, subtitulo = :subtitulo, isbn = :isbn, edicao = :edicao,
                ano_publicacao = :ano_publicacao, idioma = :idioma, descricao = :descricao,
                categoria_id = :categoria_id, editora_id = :editora_id, colecao = :colecao,
                volume = :volume, paginas = :paginas, capa = :capa,
                localizacao_padrao = :localizacao_padrao, observacoes = :observacoes
             WHERE id = :id',
            $dados
        );
    }

    public function sincronizarAutores(int $obraId, array $autorIds): void
    {
        $this->db->query('DELETE FROM biblioteca_obras_autores WHERE obra_id = :id', ['id' => $obraId]);
        foreach ($autorIds as $autorId) {
            $autorId = (int) $autorId;
            if ($autorId <= 0) {
                continue;
            }
            $this->db->insert(
                'INSERT IGNORE INTO biblioteca_obras_autores (obra_id, autor_id) VALUES (:obra_id, :autor_id)',
                ['obra_id' => $obraId, 'autor_id' => $autorId]
            );
        }
    }

    public function obraTemEmprestimoAtivo(int $obraId): bool
    {
        $row = $this->db->fetch(
            'SELECT 1 AS ok FROM biblioteca_emprestimos em
             INNER JOIN biblioteca_exemplares ex ON ex.id = em.exemplar_id
             WHERE ex.obra_id = :id AND em.status = \'ativo\' LIMIT 1',
            ['id' => $obraId]
        );

        return is_array($row);
    }

    public function desativarObra(int $id): void
    {
        $this->db->query('UPDATE biblioteca_obras SET ativo = 0 WHERE id = :id', ['id' => $id]);
    }

    public function contarExemplares(array $filtros): int
    {
        [$where, $params] = $this->whereExemplares($filtros);
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS n FROM biblioteca_exemplares ex INNER JOIN biblioteca_obras o ON o.id = ex.obra_id ' . $where,
            $params
        );

        return (int) ($row['n'] ?? 0);
    }

    public function listarExemplares(array $filtros, int $limit, int $offset): array
    {
        [$where, $params] = $this->whereExemplares($filtros);

        return $this->db->fetchAll(
            'SELECT ex.*, o.titulo AS obra_titulo, o.isbn
             FROM biblioteca_exemplares ex
             INNER JOIN biblioteca_obras o ON o.id = ex.obra_id
             ' . $where . '
             ORDER BY o.titulo, ex.tombo
             LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset,
            $params
        );
    }

    public function obterExemplar(int $id, bool $travar = false): ?array
    {
        $sql = 'SELECT ex.*, o.titulo AS obra_titulo, o.ativo AS obra_ativa
                FROM biblioteca_exemplares ex
                INNER JOIN biblioteca_obras o ON o.id = ex.obra_id
                WHERE ex.id = :id';
        if ($travar) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->db->fetch($sql, ['id' => $id]);

        return is_array($row) ? $row : null;
    }

    public function exemplarUnicoPorCodigo(string $codigo): ?int
    {
        $itens = $this->db->fetchAll(
            'SELECT id FROM biblioteca_exemplares WHERE ativo = 1
             AND (tombo = :tombo OR codigo_barras = :barras) LIMIT 2',
            ['tombo' => $codigo, 'barras' => $codigo]
        );

        return count($itens) === 1 ? (int) $itens[0]['id'] : null;
    }

    public function obterExemplarPorCodigo(string $codigo, bool $travar = false): ?array
    {
        $sql = 'SELECT ex.*, o.titulo AS obra_titulo, o.ativo AS obra_ativa
                FROM biblioteca_exemplares ex
                INNER JOIN biblioteca_obras o ON o.id = ex.obra_id
                WHERE ex.tombo = :codigo OR ex.codigo_barras = :codigo
                LIMIT 1';
        if ($travar) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->db->fetch($sql, ['codigo' => $codigo]);

        return is_array($row) ? $row : null;
    }

    public function tomboExiste(string $tombo, int $ignorarId = 0): bool
    {
        $row = $this->db->fetch(
            'SELECT id FROM biblioteca_exemplares WHERE tombo = :tombo AND id <> :id LIMIT 1',
            ['tombo' => $tombo, 'id' => $ignorarId]
        );

        return is_array($row);
    }

    public function inserirExemplar(array $dados): int
    {
        return (int) $this->db->insert(
            'INSERT INTO biblioteca_exemplares
                (obra_id, tombo, codigo_barras, localizacao, data_entrada, origem, condicao, status, observacoes, ativo)
             VALUES
                (:obra_id, :tombo, :codigo_barras, :localizacao, :data_entrada, :origem, :condicao, :status, :observacoes, 1)',
            $dados
        );
    }

    public function atualizarExemplar(int $id, array $dados): void
    {
        $dados['id'] = $id;
        $this->db->query(
            'UPDATE biblioteca_exemplares SET
                obra_id = :obra_id, tombo = :tombo, codigo_barras = :codigo_barras,
                localizacao = :localizacao, data_entrada = :data_entrada, origem = :origem,
                condicao = :condicao, status = :status, observacoes = :observacoes
             WHERE id = :id',
            $dados
        );
    }

    public function atualizarStatusExemplar(int $id, string $status): void
    {
        $this->db->query(
            'UPDATE biblioteca_exemplares SET status = :status WHERE id = :id',
            ['id' => $id, 'status' => $status]
        );
    }

    public function baixarExemplar(int $id, string $motivo, int $operadorId): void
    {
        $this->db->query(
            'UPDATE biblioteca_exemplares
             SET status = \'baixado\', ativo = 0, motivo_baixa = :motivo, baixado_em = NOW(), baixado_por = :operador
             WHERE id = :id',
            ['id' => $id, 'motivo' => $motivo, 'operador' => $operadorId]
        );
    }

    public function exemplarDisponivelDaObra(int $obraId, bool $travar = false): ?array
    {
        $sql = 'SELECT * FROM biblioteca_exemplares
                WHERE obra_id = :obra_id AND status = \'disponivel\' AND ativo = 1
                ORDER BY id LIMIT 1';
        if ($travar) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->db->fetch($sql, ['obra_id' => $obraId]);

        return is_array($row) ? $row : null;
    }

    public function buscarPessoas(string $termo): array
    {
        $like = '%' . $termo . '%';
        $alunos = $this->db->fetchAll(
            'SELECT a.id, a.nome, a.ra AS identificador, a.serie, t.nome AS turma_nome, \'aluno\' AS tipo_referencia
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE a.ativo = 1 AND (a.nome LIKE :q OR a.ra LIKE :q OR a.nickname LIKE :q)
             ORDER BY a.nome LIMIT 15',
            ['q' => $like]
        );
        $professores = $this->db->fetchAll(
            'SELECT p.id, p.nome, p.codigo_prof AS identificador, \'\' AS serie, \'\' AS turma_nome, \'professor\' AS tipo_referencia
             FROM professores p
             WHERE p.ativo = 1 AND (p.nome LIKE :q OR p.codigo_prof LIKE :q)
             ORDER BY p.nome LIMIT 10',
            ['q' => $like]
        );
        $usuarios = $this->db->fetchAll(
            'SELECT u.id, u.nome, u.email AS identificador, \'\' AS serie, \'\' AS turma_nome, \'usuario\' AS tipo_referencia
             FROM usuarios u
             WHERE u.ativo = 1 AND (u.nome LIKE :q OR u.email LIKE :q)
             ORDER BY u.nome LIMIT 10',
            ['q' => $like]
        );

        return array_merge($alunos, $professores, $usuarios);
    }

    public function pessoaExiste(string $tipo, int $id): bool
    {
        if ($tipo === 'aluno') {
            $sql = 'SELECT id FROM alunos WHERE id = :id AND ativo = 1';
        } elseif ($tipo === 'professor') {
            $sql = 'SELECT id FROM professores WHERE id = :id AND ativo = 1';
        } elseif ($tipo === 'usuario') {
            $sql = 'SELECT id FROM usuarios WHERE id = :id AND ativo = 1';
        } else {
            return false;
        }
        $row = $this->db->fetch($sql, ['id' => $id]);

        return is_array($row);
    }

    public function obterLeitorPorReferencia(string $tipo, int $referenciaId): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM biblioteca_leitores WHERE tipo_referencia = :tipo AND referencia_id = :id LIMIT 1',
            ['tipo' => $tipo, 'id' => $referenciaId]
        );

        return is_array($row) ? $row : null;
    }

    public function garantirLeitor(string $tipo, int $referenciaId): array
    {
        $existente = $this->obterLeitorPorReferencia($tipo, $referenciaId);
        if ($existente !== null) {
            if ((int) $existente['ativo'] !== 1) {
                $this->db->query('UPDATE biblioteca_leitores SET ativo = 1 WHERE id = :id', ['id' => (int) $existente['id']]);
                $existente['ativo'] = 1;
            }

            return $existente;
        }
        $id = (int) $this->db->insert(
            'INSERT INTO biblioteca_leitores (tipo_referencia, referencia_id, ativo) VALUES (:tipo, :id, 1)',
            ['tipo' => $tipo, 'id' => $referenciaId]
        );

        return ['id' => $id, 'tipo_referencia' => $tipo, 'referencia_id' => $referenciaId, 'ativo' => 1];
    }

    public function contarLeitores(array $filtros): int
    {
        [$where, $params] = $this->whereLeitores($filtros);
        $row = $this->db->fetch('SELECT COUNT(*) AS n FROM biblioteca_leitores l ' . $this->joinsLeitor() . ' ' . $where, $params);

        return (int) ($row['n'] ?? 0);
    }

    public function listarLeitores(array $filtros, int $limit, int $offset): array
    {
        [$where, $params] = $this->whereLeitores($filtros);

        return $this->db->fetchAll(
            'SELECT l.*, ' . $this->selectNomeLeitor() . '
             FROM biblioteca_leitores l
             ' . $this->joinsLeitor() . '
             ' . $where . '
             ORDER BY nome
             LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset,
            $params
        );
    }

    public function obterLeitor(int $id, bool $travar = false): ?array
    {
        $sql = 'SELECT l.*, ' . $this->selectNomeLeitor() . '
                FROM biblioteca_leitores l
                ' . $this->joinsLeitor() . '
                WHERE l.id = :id';
        if ($travar) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->db->fetch($sql, ['id' => $id]);

        return is_array($row) ? $row : null;
    }

    public function definirLeitorAtivo(int $id, int $ativo): void
    {
        $this->db->query('UPDATE biblioteca_leitores SET ativo = :ativo WHERE id = :id', ['id' => $id, 'ativo' => $ativo]);
    }

    public function contarEmprestimosAtivos(int $leitorId): int
    {
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS n FROM biblioteca_emprestimos WHERE leitor_id = :id AND status = \'ativo\'',
            ['id' => $leitorId]
        );

        return (int) ($row['n'] ?? 0);
    }

    public function temAtraso(int $leitorId, string $hoje): bool
    {
        $row = $this->db->fetch(
            'SELECT 1 AS ok FROM biblioteca_emprestimos
             WHERE leitor_id = :id AND status = \'ativo\' AND previsto_para < :hoje LIMIT 1',
            ['id' => $leitorId, 'hoje' => $hoje]
        );

        return is_array($row);
    }

    public function pendenciasAbertas(int $leitorId): int
    {
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS n FROM biblioteca_pendencias WHERE leitor_id = :id AND status = \'aberta\'',
            ['id' => $leitorId]
        );

        return (int) ($row['n'] ?? 0);
    }

    public function filaObra(int $obraId, bool $travar = false): array
    {
        $sql = 'SELECT * FROM biblioteca_reservas
                WHERE obra_id = :id AND status IN (\'aguardando\', \'disponibilizada\')
                ORDER BY criado_em, id';
        if ($travar) {
            $sql .= ' FOR UPDATE';
        }

        return $this->db->fetchAll($sql, ['id' => $obraId]);
    }

    public function reservaAtiva(int $obraId, int $leitorId): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM biblioteca_reservas
             WHERE obra_id = :obra AND leitor_id = :leitor AND status IN (\'aguardando\', \'disponibilizada\')
             LIMIT 1',
            ['obra' => $obraId, 'leitor' => $leitorId]
        );

        return is_array($row) ? $row : null;
    }

    public function obterReserva(int $id, bool $travar = false): ?array
    {
        $sql = 'SELECT * FROM biblioteca_reservas WHERE id = :id';
        if ($travar) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->db->fetch($sql, ['id' => $id]);

        return is_array($row) ? $row : null;
    }

    public function inserirReserva(array $dados): int
    {
        return (int) $this->db->insert(
            'INSERT INTO biblioteca_reservas (obra_id, leitor_id, exemplar_id, status, disponibilizado_em, expira_em, operador_id)
             VALUES (:obra_id, :leitor_id, :exemplar_id, :status, :disponibilizado_em, :expira_em, :operador_id)',
            $dados
        );
    }

    public function atualizarReserva(int $id, array $dados): void
    {
        $dados['id'] = $id;
        $this->db->query(
            'UPDATE biblioteca_reservas SET
                status = :status,
                exemplar_id = :exemplar_id,
                disponibilizado_em = :disponibilizado_em,
                expira_em = :expira_em,
                atendido_em = :atendido_em
             WHERE id = :id',
            $dados
        );
    }

    public function reservasExpiradas(int $limit = 30): array
    {
        return $this->db->fetchAll(
            'SELECT id FROM biblioteca_reservas
             WHERE status = \'disponibilizada\' AND expira_em IS NOT NULL AND expira_em < NOW()
             ORDER BY expira_em LIMIT ' . (int) $limit
        );
    }

    public function emprestimoAtivoDoExemplar(int $exemplarId, bool $travar = false): ?array
    {
        $sql = 'SELECT * FROM biblioteca_emprestimos WHERE exemplar_id = :id AND status = \'ativo\' LIMIT 1';
        if ($travar) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->db->fetch($sql, ['id' => $exemplarId]);

        return is_array($row) ? $row : null;
    }

    public function obterEmprestimo(int $id, bool $travar = false): ?array
    {
        $sql = 'SELECT em.*, ex.tombo, ex.obra_id, ex.status AS exemplar_status, o.titulo
                FROM biblioteca_emprestimos em
                INNER JOIN biblioteca_exemplares ex ON ex.id = em.exemplar_id
                INNER JOIN biblioteca_obras o ON o.id = ex.obra_id
                WHERE em.id = :id';
        if ($travar) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->db->fetch($sql, ['id' => $id]);

        return is_array($row) ? $row : null;
    }

    public function inserirEmprestimo(array $dados): int
    {
        return (int) $this->db->insert(
            'INSERT INTO biblioteca_emprestimos
                (exemplar_id, leitor_id, emprestado_em, previsto_para, status, excecao_motivo, operador_id, operador_tipo)
             VALUES
                (:exemplar_id, :leitor_id, :emprestado_em, :previsto_para, \'ativo\', :excecao_motivo, :operador_id, :operador_tipo)',
            $dados
        );
    }

    public function encerrarEmprestimo(int $id, string $status, ?string $condicao, ?string $observacao): void
    {
        $this->db->query(
            'UPDATE biblioteca_emprestimos
             SET status = :status, devolvido_em = NOW(), condicao_devolucao = :condicao, observacao = :observacao
             WHERE id = :id AND status = \'ativo\'',
            ['id' => $id, 'status' => $status, 'condicao' => $condicao, 'observacao' => $observacao]
        );
    }

    public function atualizarVencimento(int $id, string $data): void
    {
        $this->db->query(
            'UPDATE biblioteca_emprestimos SET previsto_para = :data WHERE id = :id AND status = \'ativo\'',
            ['id' => $id, 'data' => $data]
        );
    }

    public function contarRenovacoes(int $emprestimoId): int
    {
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS n FROM biblioteca_renovacoes WHERE emprestimo_id = :id',
            ['id' => $emprestimoId]
        );

        return (int) ($row['n'] ?? 0);
    }

    public function inserirRenovacao(int $emprestimoId, string $anterior, string $novo, ?int $operadorId): void
    {
        $this->db->insert(
            'INSERT INTO biblioteca_renovacoes (emprestimo_id, vencimento_anterior, vencimento_novo, operador_id)
             VALUES (:emprestimo_id, :anterior, :novo, :operador)',
            [
                'emprestimo_id' => $emprestimoId,
                'anterior' => $anterior,
                'novo' => $novo,
                'operador' => $operadorId,
            ]
        );
    }

    public function inserirPendencia(array $dados): int
    {
        return (int) $this->db->insert(
            'INSERT INTO biblioteca_pendencias (leitor_id, emprestimo_id, tipo, valor, status, motivo)
             VALUES (:leitor_id, :emprestimo_id, :tipo, :valor, \'aberta\', :motivo)',
            $dados
        );
    }

    public function obterPendencia(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM biblioteca_pendencias WHERE id = :id', ['id' => $id]);

        return is_array($row) ? $row : null;
    }

    public function regularizarPendencia(int $id, string $status, int $operadorId, string $motivo): void
    {
        $this->db->query(
            'UPDATE biblioteca_pendencias
             SET status = :status, motivo = :motivo, regularizado_em = NOW(), regularizado_por = :operador
             WHERE id = :id AND status = \'aberta\'',
            ['id' => $id, 'status' => $status, 'motivo' => $motivo, 'operador' => $operadorId]
        );
    }

    public function contarEmprestimos(array $filtros): int
    {
        [$where, $params] = $this->whereEmprestimos($filtros);
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS n
             FROM biblioteca_emprestimos em
             INNER JOIN biblioteca_exemplares ex ON ex.id = em.exemplar_id
             INNER JOIN biblioteca_obras o ON o.id = ex.obra_id
             INNER JOIN biblioteca_leitores l ON l.id = em.leitor_id
             ' . $this->joinsLeitor() . ' ' . $where,
            $params
        );

        return (int) ($row['n'] ?? 0);
    }

    public function listarEmprestimos(array $filtros, int $limit, int $offset): array
    {
        [$where, $params] = $this->whereEmprestimos($filtros);

        return $this->db->fetchAll(
            'SELECT em.*, ex.obra_id, ex.tombo, o.titulo, o.capa, ' . $this->selectNomeLeitor() . ',
                    t.id AS turma_id, t.nome AS turma_nome
             FROM biblioteca_emprestimos em
             INNER JOIN biblioteca_exemplares ex ON ex.id = em.exemplar_id
             INNER JOIN biblioteca_obras o ON o.id = ex.obra_id
             INNER JOIN biblioteca_leitores l ON l.id = em.leitor_id
             ' . $this->joinsLeitor() . '
             ' . $where . '
             ORDER BY em.emprestado_em DESC
             LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset,
            $params
        );
    }

    public function listarReservas(array $filtros, int $limit, int $offset): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filtros['status'])) {
            $where[] = 'r.status = :status';
            $params['status'] = $filtros['status'];
        }
        if (!empty($filtros['exemplar_id'])) {
            $where[] = 'r.exemplar_id = :exemplar_id';
            $params['exemplar_id'] = (int) $filtros['exemplar_id'];
        }
        if (!empty($filtros['obra_id'])) {
            $where[] = 'r.obra_id = :obra_id';
            $params['obra_id'] = (int) $filtros['obra_id'];
        }
        if (!empty($filtros['leitor_id'])) {
            $where[] = 'r.leitor_id = :leitor_id';
            $params['leitor_id'] = (int) $filtros['leitor_id'];
        }
        if (!empty($filtros['q'])) {
            $where[] = '(o.titulo LIKE :q OR ex.tombo LIKE :q)';
            $params['q'] = '%' . $filtros['q'] . '%';
        }

        return $this->db->fetchAll(
            'SELECT r.*, o.titulo, o.capa, ex.tombo, ' . $this->selectNomeLeitor() . '
             FROM biblioteca_reservas r
             INNER JOIN biblioteca_obras o ON o.id = r.obra_id
             INNER JOIN biblioteca_leitores l ON l.id = r.leitor_id
             LEFT JOIN biblioteca_exemplares ex ON ex.id = r.exemplar_id
             ' . $this->joinsLeitor() . '
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY ' . (!empty($filtros['portal'])
                ? "CASE WHEN r.status IN ('disponibilizada', 'aguardando') THEN 0 ELSE 1 END, r.criado_em DESC, r.id DESC"
                : 'r.criado_em, r.id') . '
             LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset,
            $params
        );
    }

    public function listarPendencias(array $filtros, int $limit, int $offset): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filtros['status'])) {
            $where[] = 'pend.status = :status';
            $params['status'] = $filtros['status'];
        }
        if (!empty($filtros['leitor_id'])) {
            $where[] = 'pend.leitor_id = :leitor_id';
            $params['leitor_id'] = (int) $filtros['leitor_id'];
        }

        return $this->db->fetchAll(
            'SELECT pend.*, em.previsto_para, ex.tombo, o.titulo, ' . $this->selectNomeLeitor() . '
             FROM biblioteca_pendencias pend
             INNER JOIN biblioteca_leitores l ON l.id = pend.leitor_id
             LEFT JOIN biblioteca_emprestimos em ON em.id = pend.emprestimo_id
             LEFT JOIN biblioteca_exemplares ex ON ex.id = em.exemplar_id
             LEFT JOIN biblioteca_obras o ON o.id = ex.obra_id
             ' . $this->joinsLeitor() . '
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY pend.criado_em DESC
             LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset,
            $params
        );
    }

    public function indicadores(string $hoje, string $inicioPeriodo): array
    {
        $um = function (string $sql, array $params = []) {
            $row = $this->db->fetch($sql, $params);

            return (int) ($row['n'] ?? 0);
        };

        return [
            'obras' => $um('SELECT COUNT(*) AS n FROM biblioteca_obras WHERE ativo = 1'),
            'exemplares' => $um('SELECT COUNT(*) AS n FROM biblioteca_exemplares WHERE ativo = 1'),
            'disponiveis' => $um('SELECT COUNT(*) AS n FROM biblioteca_exemplares WHERE ativo = 1 AND status = \'disponivel\''),
            'emprestados' => $um('SELECT COUNT(*) AS n FROM biblioteca_exemplares WHERE status = \'emprestado\''),
            'emprestimos_ativos' => $um('SELECT COUNT(*) AS n FROM biblioteca_emprestimos WHERE status = \'ativo\''),
            'vencidos' => $um('SELECT COUNT(*) AS n FROM biblioteca_emprestimos WHERE status = \'ativo\' AND previsto_para < :hoje', ['hoje' => $hoje]),
            'reservas' => $um('SELECT COUNT(*) AS n FROM biblioteca_reservas WHERE status IN (\'aguardando\', \'disponibilizada\')'),
            'devolucoes' => $um(
                'SELECT COUNT(*) AS n FROM biblioteca_emprestimos WHERE status = \'devolvido\' AND devolvido_em >= :ini',
                ['ini' => $inicioPeriodo . ' 00:00:00']
            ),
            'devolucoes_hoje' => $um(
                'SELECT COUNT(*) AS n FROM biblioteca_emprestimos WHERE status = \'devolvido\' AND DATE(devolvido_em) = :hoje',
                ['hoje' => $hoje]
            ),
            'a_devolver_hoje' => $um(
                'SELECT COUNT(*) AS n FROM biblioteca_emprestimos WHERE status = \'ativo\' AND previsto_para = :hoje',
                ['hoje' => $hoje]
            ),
            'manutencao' => $um('SELECT COUNT(*) AS n FROM biblioteca_exemplares WHERE ativo = 1 AND status = \'danificado\''),
            'leitores' => $um('SELECT COUNT(*) AS n FROM biblioteca_leitores WHERE ativo = 1'),
        ];
    }

    /**
     * Empréstimos e devoluções dos últimos 7 dias, do mais antigo ao dia de hoje.
     *
     * @return list<array{data:string,rotulo:string,emprestimos:int,devolucoes:int}>
     */
    public function movimentacaoSemana(string $hoje): array
    {
        $rotulos = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'];
        $dias = [];
        $base = new \DateTimeImmutable($hoje);
        for ($i = 6; $i >= 0; $i--) {
            $data = $base->modify('-' . $i . ' days')->format('Y-m-d');
            $dias[$data] = [
                'data' => $data,
                'rotulo' => $rotulos[(int) (new \DateTimeImmutable($data))->format('N')] ?? '',
                'emprestimos' => 0,
                'devolucoes' => 0,
            ];
        }
        $inicio = array_key_first($dias) . ' 00:00:00';
        foreach ($this->db->fetchAll(
            'SELECT DATE(emprestado_em) AS dia, COUNT(*) AS n
             FROM biblioteca_emprestimos
             WHERE emprestado_em >= :ini
             GROUP BY DATE(emprestado_em)',
            ['ini' => $inicio]
        ) as $linha) {
            $dia = (string) ($linha['dia'] ?? '');
            if (isset($dias[$dia])) {
                $dias[$dia]['emprestimos'] = (int) $linha['n'];
            }
        }
        foreach ($this->db->fetchAll(
            'SELECT DATE(devolvido_em) AS dia, COUNT(*) AS n
             FROM biblioteca_emprestimos
             WHERE devolvido_em IS NOT NULL AND devolvido_em >= :ini
             GROUP BY DATE(devolvido_em)',
            ['ini' => $inicio]
        ) as $linha) {
            $dia = (string) ($linha['dia'] ?? '');
            if (isset($dias[$dia])) {
                $dias[$dia]['devolucoes'] = (int) $linha['n'];
            }
        }

        return array_values($dias);
    }

    /**
     * @return list<array{tipo:string,quando:string,titulo:string,nome:string}>
     */
    public function ultimasMovimentacoes(int $limit = 8): array
    {
        $limit = max(1, min(30, $limit));
        $nome = 'COALESCE(a.nome, p.nome, u.nome, \'Cadastro removido\')';
        $juncao = $this->joinsLeitor();

        return $this->db->fetchAll(
            'SELECT tipo, quando, titulo, nome, reserva_id FROM (
                SELECT \'emprestimo\' AS tipo, em.emprestado_em AS quando, o.titulo AS titulo, ' . $nome . ' AS nome, NULL AS reserva_id
                FROM biblioteca_emprestimos em
                INNER JOIN biblioteca_exemplares ex ON ex.id = em.exemplar_id
                INNER JOIN biblioteca_obras o ON o.id = ex.obra_id
                INNER JOIN biblioteca_leitores l ON l.id = em.leitor_id
                ' . $juncao . '
                UNION ALL
                SELECT \'devolucao\', em.devolvido_em, o.titulo, ' . $nome . ', NULL
                FROM biblioteca_emprestimos em
                INNER JOIN biblioteca_exemplares ex ON ex.id = em.exemplar_id
                INNER JOIN biblioteca_obras o ON o.id = ex.obra_id
                INNER JOIN biblioteca_leitores l ON l.id = em.leitor_id
                ' . $juncao . '
                WHERE em.devolvido_em IS NOT NULL
                UNION ALL
                SELECT \'reserva\', r.criado_em, o.titulo, ' . $nome . ',
                       CASE WHEN r.status = \'disponibilizada\' THEN r.id END
                FROM biblioteca_reservas r
                INNER JOIN biblioteca_obras o ON o.id = r.obra_id
                INNER JOIN biblioteca_leitores l ON l.id = r.leitor_id
                ' . $juncao . '
            ) mov
            ORDER BY quando DESC
            LIMIT ' . $limit
        );
    }

    public function atrasados(string $hoje, int $limit = 12): array
    {
        return $this->listarEmprestimos(['situacao' => 'atrasado', 'hoje' => $hoje], $limit, 0);
    }

    public function feriados(string $inicio, string $fim): array
    {
        try {
            return $this->db->fetchAll(
                'SELECT data_inicio, data_fim FROM calendario_letivo_eventos
                 WHERE tipo IN (\'feriado\', \'recesso\', \'suspensao\')
                   AND data_fim >= :ini AND data_inicio <= :fim',
                ['ini' => $inicio, 'fim' => $fim]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function turmas(): array
    {
        return $this->db->fetchAll('SELECT id, nome, ano_letivo, serie FROM turmas WHERE ativo = 1 ORDER BY ano_letivo DESC, nome');
    }

    public function inventarioAberto(): ?array
    {
        $row = $this->db->fetch('SELECT * FROM biblioteca_inventarios WHERE status = \'aberta\' ORDER BY id DESC LIMIT 1');

        return is_array($row) ? $row : null;
    }

    public function obterInventario(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM biblioteca_inventarios WHERE id = :id', ['id' => $id]);

        return is_array($row) ? $row : null;
    }

    public function inserirInventario(int $operadorId, string $observacao): int
    {
        return (int) $this->db->insert(
            'INSERT INTO biblioteca_inventarios (iniciado_em, operador_id, status, observacao)
             VALUES (NOW(), :operador, \'aberta\', :observacao)',
            ['operador' => $operadorId, 'observacao' => $observacao]
        );
    }

    public function gravarItemInventario(int $inventarioId, int $exemplarId, string $situacao, string $local, string $observacao): void
    {
        $this->db->query(
            'INSERT INTO biblioteca_inventario_itens
                (inventario_id, exemplar_id, situacao, localizacao_observada, observacao, observado_em)
             VALUES (:inventario, :exemplar, :situacao, :local, :observacao, NOW())
             ON DUPLICATE KEY UPDATE
                situacao = VALUES(situacao),
                localizacao_observada = VALUES(localizacao_observada),
                observacao = VALUES(observacao),
                observado_em = NOW()',
            [
                'inventario' => $inventarioId,
                'exemplar' => $exemplarId,
                'situacao' => $situacao,
                'local' => $local !== '' ? $local : null,
                'observacao' => $observacao !== '' ? $observacao : null,
            ]
        );
    }

    public function itensInventario(int $inventarioId): array
    {
        return $this->db->fetchAll(
            'SELECT i.*, ex.tombo, ex.localizacao, ex.status, o.titulo
             FROM biblioteca_inventario_itens i
             INNER JOIN biblioteca_exemplares ex ON ex.id = i.exemplar_id
             INNER JOIN biblioteca_obras o ON o.id = ex.obra_id
             WHERE i.inventario_id = :id
             ORDER BY o.titulo, ex.tombo',
            ['id' => $inventarioId]
        );
    }

    public function fecharInventario(int $id): void
    {
        $this->db->query(
            'UPDATE biblioteca_inventarios SET status = \'fechada\', finalizado_em = NOW() WHERE id = :id AND status = \'aberta\'',
            ['id' => $id]
        );
    }

    public function listarInventarios(int $limit = 20): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM biblioteca_inventarios ORDER BY id DESC LIMIT ' . (int) $limit
        );
    }

    public function reservasAtivasDoLeitor(int $leitorId): array
    {
        $linhas = $this->db->fetchAll(
            "SELECT r.obra_id, r.status, r.expira_em,
                    CASE WHEN r.status = 'aguardando' THEN (
                        SELECT COUNT(*) FROM biblioteca_reservas f
                        WHERE f.obra_id = r.obra_id AND f.status = 'aguardando'
                          AND (f.criado_em < r.criado_em OR (f.criado_em = r.criado_em AND f.id <= r.id))
                    ) END AS posicao
             FROM biblioteca_reservas r
             WHERE r.leitor_id = :leitor AND r.status IN ('aguardando', 'disponibilizada')",
            ['leitor' => $leitorId]
        );

        return array_column($linhas, null, 'obra_id');
    }

    private function acharOuCriarCatalogo(string $tabela, string $nome): int
    {
        $nome = trim($nome);
        $row = $this->db->fetch('SELECT id FROM ' . $tabela . ' WHERE nome = :nome LIMIT 1', ['nome' => $nome]);
        if (is_array($row)) {
            $this->db->query('UPDATE ' . $tabela . ' SET ativo = 1 WHERE id = :id', ['id' => (int) $row['id']]);

            return (int) $row['id'];
        }

        return (int) $this->db->insert(
            'INSERT INTO ' . $tabela . ' (nome, ativo) VALUES (:nome, 1)',
            ['nome' => $nome]
        );
    }

    private function whereObras(array $filtros): array
    {
        $where = ['1=1'];
        $params = [];
        if (empty($filtros['incluir_inativas'])) {
            $where[] = 'o.ativo = 1';
        }
        if (isset($filtros['obra_id'])) {
            $where[] = 'o.id = :obra_id';
            $params['obra_id'] = (int) $filtros['obra_id'];
        }
        if (!empty($filtros['categoria_id'])) {
            $where[] = 'o.categoria_id = :categoria_id';
            $params['categoria_id'] = (int) $filtros['categoria_id'];
        }
        if (!empty($filtros['q'])) {
            $where[] = '(o.titulo LIKE :q OR o.subtitulo LIKE :q OR o.isbn LIKE :q
                OR EXISTS (
                    SELECT 1 FROM biblioteca_obras_autores oa
                    INNER JOIN biblioteca_autores au ON au.id = oa.autor_id
                    WHERE oa.obra_id = o.id AND au.nome LIKE :q
                )
                OR EXISTS (
                    SELECT 1 FROM biblioteca_exemplares ex
                    WHERE ex.obra_id = o.id AND (ex.tombo LIKE :q OR ex.codigo_barras LIKE :q)
                ))';
            $params['q'] = '%' . $filtros['q'] . '%';
        }

        return ['WHERE ' . implode(' AND ', $where), $params];
    }

    private function whereExemplares(array $filtros): array
    {
        $where = ['1=1'];
        $params = [];
        if (empty($filtros['incluir_baixados'])) {
            $where[] = 'ex.status <> \'baixado\'';
        }
        if (!empty($filtros['obra_id'])) {
            $where[] = 'ex.obra_id = :obra_id';
            $params['obra_id'] = (int) $filtros['obra_id'];
        }
        if (!empty($filtros['status'])) {
            $where[] = 'ex.status = :status';
            $params['status'] = $filtros['status'];
        }
        if (!empty($filtros['q'])) {
            $where[] = '(ex.tombo LIKE :q OR ex.codigo_barras LIKE :q OR o.titulo LIKE :q OR ex.localizacao LIKE :q)';
            $params['q'] = '%' . $filtros['q'] . '%';
        }

        return ['WHERE ' . implode(' AND ', $where), $params];
    }

    private function whereLeitores(array $filtros): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filtros['q'])) {
            $where[] = '(a.nome LIKE :q OR a.ra LIKE :q OR p.nome LIKE :q OR p.codigo_prof LIKE :q OR u.nome LIKE :q)';
            $params['q'] = '%' . $filtros['q'] . '%';
        }
        if (!empty($filtros['com_pendencia'])) {
            $where[] = 'EXISTS (SELECT 1 FROM biblioteca_pendencias pe WHERE pe.leitor_id = l.id AND pe.status = \'aberta\')';
        }

        return ['WHERE ' . implode(' AND ', $where), $params];
    }

    private function whereEmprestimos(array $filtros): array
    {
        $where = ['1=1'];
        $params = [];
        $hoje = (string) ($filtros['hoje'] ?? date('Y-m-d'));
        if (($filtros['situacao'] ?? '') === 'atrasado') {
            $where[] = 'em.status = \'ativo\' AND em.previsto_para < :hoje';
            $params['hoje'] = $hoje;
        } elseif (!empty($filtros['status'])) {
            $where[] = 'em.status = :status';
            $params['status'] = $filtros['status'];
        }
        if (!empty($filtros['leitor_id'])) {
            $where[] = 'em.leitor_id = :leitor_id';
            $params['leitor_id'] = (int) $filtros['leitor_id'];
        }
        if (!empty($filtros['turma_id'])) {
            $where[] = 'a.turma_id = :turma_id';
            $params['turma_id'] = (int) $filtros['turma_id'];
        }
        if (!empty($filtros['categoria_id'])) {
            $where[] = 'o.categoria_id = :categoria_id';
            $params['categoria_id'] = (int) $filtros['categoria_id'];
        }
        if (!empty($filtros['data_inicio'])) {
            $where[] = 'em.emprestado_em >= :data_inicio';
            $params['data_inicio'] = $filtros['data_inicio'] . ' 00:00:00';
        }
        if (!empty($filtros['data_fim'])) {
            $where[] = 'em.emprestado_em <= :data_fim';
            $params['data_fim'] = $filtros['data_fim'] . ' 23:59:59';
        }
        if (!empty($filtros['q'])) {
            $where[] = '(o.titulo LIKE :q OR ex.tombo LIKE :q OR a.nome LIKE :q OR p.nome LIKE :q OR u.nome LIKE :q)';
            $params['q'] = '%' . $filtros['q'] . '%';
        }

        return ['WHERE ' . implode(' AND ', $where), $params];
    }

    private function joinsLeitor(): string
    {
        return 'LEFT JOIN alunos a ON l.tipo_referencia = \'aluno\' AND a.id = l.referencia_id
                LEFT JOIN turmas t ON t.id = a.turma_id
                LEFT JOIN professores p ON l.tipo_referencia = \'professor\' AND p.id = l.referencia_id
                LEFT JOIN usuarios u ON l.tipo_referencia = \'usuario\' AND u.id = l.referencia_id';
    }

    private function selectNomeLeitor(): string
    {
        return 'COALESCE(a.nome, p.nome, u.nome, \'Cadastro removido\') AS nome,
                a.ra, a.serie, t.nome AS turma_nome, t.ano_letivo, p.codigo_prof, l.tipo_referencia';
    }
}
