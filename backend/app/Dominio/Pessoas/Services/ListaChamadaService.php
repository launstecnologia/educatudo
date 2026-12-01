<?php

namespace App\Dominio\Pessoas\Services;


class ListaChamadaService
{
    private $db;

    public function __construct()
    {
        $this->db = \App\Core\Database::getInstance();
    }

    public function tabelaExiste(): bool
    {
        return $this->db->fetch("SHOW TABLES LIKE 'alunos_turma_chamada'") !== false;
    }

    public function resolverAnoLetivoIdParaTurma(int $turmaId): int
    {
        $t = $this->db->fetch('SELECT ano_letivo FROM turmas WHERE id = :id', ['id' => $turmaId]);
        $ano = (int) ($t['ano_letivo'] ?? date('Y'));
        $row = $this->db->fetch(
            'SELECT id FROM ano_letivo WHERE ano = :ano ORDER BY id DESC LIMIT 1',
            ['ano' => $ano]
        );

        return $row ? (int) $row['id'] : 0;
    }

    public function getConfig(int $turmaId, int $anoLetivoId): array
    {
        if (!$this->tabelaExiste()) {
            return $this->configPadrao();
        }
        $row = $this->db->fetch(
            'SELECT criterio_ordem, data_corte FROM turmas_lista_config WHERE turma_id = :t AND ano_letivo_id = :a',
            ['t' => $turmaId, 'a' => $anoLetivoId]
        );

        return [
            'criterio_ordem' => $row['criterio_ordem'] ?? 'alfabetica',
            'data_corte' => $row['data_corte'] ?? null,
        ];
    }

    public function salvarConfig(int $turmaId, int $anoLetivoId, string $criterio, ?string $dataCorte): void
    {
        if (!$this->tabelaExiste()) {
            return;
        }
        $criterios = ['alfabetica', 'meninas_primeiro', 'meninos_primeiro'];
        if (!in_array($criterio, $criterios, true)) {
            $criterio = 'alfabetica';
        }
        $dataCorteVal = ($dataCorte !== null && $dataCorte !== '') ? $dataCorte : null;
        $ex = $this->db->fetch(
            'SELECT turma_id FROM turmas_lista_config WHERE turma_id = :t AND ano_letivo_id = :a',
            ['t' => $turmaId, 'a' => $anoLetivoId]
        );
        if ($ex) {
            $this->db->query(
                'UPDATE turmas_lista_config SET criterio_ordem = :c, data_corte = :d, updated_at = NOW()
                 WHERE turma_id = :t AND ano_letivo_id = :a',
                ['c' => $criterio, 'd' => $dataCorteVal, 't' => $turmaId, 'a' => $anoLetivoId]
            );
        } else {
            $this->db->insert(
                'INSERT INTO turmas_lista_config (turma_id, ano_letivo_id, criterio_ordem, data_corte) VALUES (:t, :a, :c, :d)',
                ['t' => $turmaId, 'a' => $anoLetivoId, 'c' => $criterio, 'd' => $dataCorteVal]
            );
        }
    }

    public function listarPorTurma(int $turmaId, int $anoLetivoId): array
    {
        if (!$this->tabelaExiste()) {
            return [];
        }

        $sexoSql = $this->sqlSexoAluno();

        return $this->db->fetchAll(
            "SELECT c.numero_chamada, c.entrada_tardia, c.marcado_tr, c.data_entrada_turma,
                    a.id AS aluno_id,
                    COALESCE(NULLIF(TRIM(a.nome_social), ''), a.nome) AS nome,
                    a.nome AS nome_civil, a.nome_social, a.ra, {$sexoSql}, a.ativo
             FROM alunos_turma_chamada c
             INNER JOIN alunos a ON a.id = c.aluno_id
             WHERE c.turma_id = :t AND c.ano_letivo_id = :a
               AND a.ativo = 1
               AND {$this->sqlExcluiAlunoTeste('a')}
             ORDER BY c.numero_chamada ASC",
            ['t' => $turmaId, 'a' => $anoLetivoId]
        ) ?: [];
    }

    /**
     * Tira da numeração quem está inativo e o aluno de teste.
     * Não renumera os demais: o número de quem continua segue o ano letivo.
     */
    public function removerInativos(int $turmaId, int $anoLetivoId): void
    {
        if (!$this->tabelaExiste() || $turmaId <= 0 || $anoLetivoId <= 0) {
            return;
        }
        $this->db->query(
            'DELETE c FROM alunos_turma_chamada c
             INNER JOIN alunos a ON a.id = c.aluno_id
             WHERE c.turma_id = :t AND c.ano_letivo_id = :a
               AND (a.ativo = 0 OR a.ativo IS NULL)',
            ['t' => $turmaId, 'a' => $anoLetivoId]
        );
        $this->db->query(
            "DELETE c FROM alunos_turma_chamada c
             INNER JOIN alunos a ON a.id = c.aluno_id
             WHERE c.turma_id = :t AND c.ano_letivo_id = :a
               AND {$this->sqlCondicaoAlunoTeste('a')}",
            ['t' => $turmaId, 'a' => $anoLetivoId]
        );
    }

    /** Remove o aluno de qualquer lista. O número dos colegas não muda. */
    public function removerAluno(int $alunoId): void
    {
        if (!$this->tabelaExiste() || $alunoId <= 0) {
            return;
        }
        $this->db->query(
            'DELETE FROM alunos_turma_chamada WHERE aluno_id = :al',
            ['al' => $alunoId]
        );
    }

    /**
     * Popula a lista de chamada com todos os alunos já vinculados à turma
     * (cadastro principal em alunos.turma_id ou matrícula ativa) que ainda
     * não possuem número de chamada no ano letivo informado.
     *
     * Retorna a quantidade de alunos adicionados.
     */
    public function backfillTurma(int $turmaId, int $anoLetivoId): int
    {
        if (!$this->tabelaExiste() || $turmaId <= 0 || $anoLetivoId <= 0) {
            return 0;
        }

        $temMatricula = false;
        try {
            $temMatricula = $this->db->fetch("SHOW TABLES LIKE 'matricula'") !== false;
        } catch (\Throwable $e) {
            $temMatricula = false;
        }

        $this->removerInativos($turmaId, $anoLetivoId);

        if ($temMatricula) {
            $alunos = $this->db->fetchAll(
                "SELECT a.id AS aluno_id,
                        MIN(m.data_entrada) AS data_entrada,
                        MIN(COALESCE(NULLIF(TRIM(a.nome_social), ''), a.nome)) AS nome
                 FROM alunos a
                 LEFT JOIN matricula m ON m.aluno_id = a.id
                    AND m.turma_id = :tid_mat
                    AND m.status = 'ativa'
                    AND m.data_saida IS NULL
                 WHERE (a.turma_id = :tid_where OR m.id IS NOT NULL)
                   AND a.ativo = 1
                   AND {$this->sqlExcluiAlunoTeste('a')}
                 GROUP BY a.id
                 ORDER BY nome ASC",
                ['tid_mat' => $turmaId, 'tid_where' => $turmaId]
            ) ?: [];
        } else {
            $alunos = $this->db->fetchAll(
                "SELECT a.id AS aluno_id, NULL AS data_entrada
                 FROM alunos a
                 WHERE a.turma_id = :tid AND a.ativo = 1
                   AND {$this->sqlExcluiAlunoTeste('a')}
                 ORDER BY COALESCE(NULLIF(TRIM(a.nome_social), ''), a.nome) ASC",
                ['tid' => $turmaId]
            ) ?: [];
        }

        $adicionados = 0;
        foreach ($alunos as $row) {
            $alunoId = (int) ($row['aluno_id'] ?? 0);
            if ($alunoId <= 0) {
                continue;
            }
            $existe = $this->db->fetch(
                'SELECT id FROM alunos_turma_chamada WHERE aluno_id = :al AND turma_id = :t AND ano_letivo_id = :a',
                ['al' => $alunoId, 't' => $turmaId, 'a' => $anoLetivoId]
            );
            if ($existe) {
                continue;
            }
            $dataEntrada = !empty($row['data_entrada']) ? (string) $row['data_entrada'] : null;
            $this->atribuirProximoNumero($alunoId, $turmaId, $anoLetivoId, $dataEntrada);
            $adicionados++;
        }

        return $adicionados;
    }

    public function atribuirProximoNumero(int $alunoId, int $turmaId, int $anoLetivoId, ?string $dataEntrada = null): void
    {
        if (!$this->tabelaExiste() || $alunoId <= 0 || $turmaId <= 0 || $anoLetivoId <= 0) {
            return;
        }

        if (!$this->alunoEstaAtivo($alunoId) || $this->alunoEhDeTeste($alunoId)) {
            return;
        }

        $dataEntrada = $dataEntrada ?: date('Y-m-d');
        $config = $this->getConfig($turmaId, $anoLetivoId);
        $entradaTardia = 0;
        if (!empty($config['data_corte']) && $dataEntrada > $config['data_corte']) {
            $entradaTardia = 1;
        }

        $this->removerInativos($turmaId, $anoLetivoId);

        $ex = $this->db->fetch(
            'SELECT id FROM alunos_turma_chamada WHERE aluno_id = :al AND turma_id = :t AND ano_letivo_id = :a',
            ['al' => $alunoId, 't' => $turmaId, 'a' => $anoLetivoId]
        );
        if ($ex) {
            return;
        }

        // Quem chega fica no final e mantém esse número o ano letivo inteiro.
        $max = $this->db->fetch(
            'SELECT COALESCE(MAX(numero_chamada), 0) AS mx FROM alunos_turma_chamada WHERE turma_id = :t AND ano_letivo_id = :a',
            ['t' => $turmaId, 'a' => $anoLetivoId]
        );
        $numero = (int) ($max['mx'] ?? 0) + 1;

        $this->db->insert(
            'INSERT INTO alunos_turma_chamada (aluno_id, turma_id, ano_letivo_id, numero_chamada, entrada_tardia, data_entrada_turma)
             VALUES (:al, :t, :a, :n, :et, :de)',
            [
                'al' => $alunoId,
                't' => $turmaId,
                'a' => $anoLetivoId,
                'n' => $numero,
                'et' => $entradaTardia,
                'de' => $dataEntrada,
            ]
        );
    }

    public function marcarTR(int $alunoId, int $turmaId, int $anoLetivoId): void
    {
        if (!$this->tabelaExiste()) {
            return;
        }
        $this->db->query(
            'UPDATE alunos_turma_chamada SET marcado_tr = 1 WHERE aluno_id = :al AND turma_id = :t AND ano_letivo_id = :a',
            ['al' => $alunoId, 't' => $turmaId, 'a' => $anoLetivoId]
        );
    }

    public function moverRemanejamento(int $alunoId, int $turmaOrigemId, int $turmaDestinoId, ?int $anoOrigemId = null, ?int $anoDestinoId = null): void
    {
        if (!$this->tabelaExiste() || $alunoId <= 0 || $turmaOrigemId <= 0 || $turmaDestinoId <= 0) {
            return;
        }

        $anoOrigemId = $anoOrigemId ?: $this->resolverAnoLetivoIdParaTurma($turmaOrigemId);
        $anoDestinoId = $anoDestinoId ?: $this->resolverAnoLetivoIdParaTurma($turmaDestinoId);
        if ($anoOrigemId <= 0 || $anoDestinoId <= 0) {
            return;
        }

        if ($turmaOrigemId !== $turmaDestinoId) {
            $this->db->query(
                'DELETE FROM alunos_turma_chamada WHERE aluno_id = :al AND turma_id = :t AND ano_letivo_id = :a',
                ['al' => $alunoId, 't' => $turmaOrigemId, 'a' => $anoOrigemId]
            );
        }

        $this->db->query(
            'DELETE FROM alunos_turma_chamada WHERE aluno_id = :al AND turma_id = :t AND ano_letivo_id = :a',
            ['al' => $alunoId, 't' => $turmaDestinoId, 'a' => $anoDestinoId]
        );

        $this->atribuirProximoNumero($alunoId, $turmaDestinoId, $anoDestinoId);
    }

    /**
     * Muda o número de um aluno ativo. Quem está entre a posição antiga e a nova
     * acompanha o deslocamento, para não haver número repetido.
     * Inativo não entra. Retorna: definido, ultimo, ja_ultimo ou inalterado.
     */
    public function definirNumero(int $turmaId, int $anoLetivoId, int $alunoId, int $novoNumero, bool $paraUltimo): string
    {
        if (!$this->tabelaExiste() || $turmaId <= 0 || $anoLetivoId <= 0 || $alunoId <= 0) {
            throw new \InvalidArgumentException('Dados inválidos para alterar o número.');
        }
        if (!$this->alunoEstaAtivo($alunoId)) {
            throw new \InvalidArgumentException('Aluno inativo não entra na lista de chamada.');
        }
        if ($this->alunoEhDeTeste($alunoId)) {
            throw new \InvalidArgumentException('Aluno de teste não entra na lista de chamada.');
        }

        $this->removerInativos($turmaId, $anoLetivoId);

        $rows = $this->db->fetchAll(
            'SELECT c.id, c.aluno_id, c.numero_chamada
             FROM alunos_turma_chamada c
             INNER JOIN alunos a ON a.id = c.aluno_id AND a.ativo = 1
             WHERE c.turma_id = :t AND c.ano_letivo_id = :a
             ORDER BY c.numero_chamada ASC',
            ['t' => $turmaId, 'a' => $anoLetivoId]
        ) ?: [];

        $atual = null;
        $max = 0;
        foreach ($rows as $row) {
            $n = (int) ($row['numero_chamada'] ?? 0);
            if ($n > $max) {
                $max = $n;
            }
            if ((int) ($row['aluno_id'] ?? 0) === $alunoId) {
                $atual = $row;
            }
        }
        if ($atual === null) {
            throw new \InvalidArgumentException('Aluno não está na lista desta turma.');
        }

        $numeroAtual = (int) $atual['numero_chamada'];
        if ($paraUltimo) {
            $novoNumero = $max;
        }
        if ($novoNumero < 1) {
            $novoNumero = 1;
        }
        if ($novoNumero > $max) {
            $novoNumero = $max;
        }
        if ($novoNumero === $numeroAtual) {
            return $paraUltimo ? 'ja_ultimo' : 'inalterado';
        }

        $mapa = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $n = (int) $row['numero_chamada'];
            if ($id === (int) $atual['id']) {
                $mapa[$id] = $novoNumero;
                continue;
            }
            if ($numeroAtual < $novoNumero && $n > $numeroAtual && $n <= $novoNumero) {
                $mapa[$id] = $n - 1;
                continue;
            }
            if ($numeroAtual > $novoNumero && $n >= $novoNumero && $n < $numeroAtual) {
                $mapa[$id] = $n + 1;
                continue;
            }
            $mapa[$id] = $n;
        }

        $this->gravarNumerosSemColisao($mapa);

        return $paraUltimo ? 'ultimo' : 'definido';
    }

    public function recalcularOrdem(int $turmaId, int $anoLetivoId): void
    {
        if (!$this->tabelaExiste()) {
            return;
        }

        $this->removerInativos($turmaId, $anoLetivoId);
        $config = $this->getConfig($turmaId, $anoLetivoId);
        $dataCorte = $config['data_corte'] ?? null;

        $sexoSql = $this->sqlSexoAluno();
        $alunos = $this->db->fetchAll(
            "SELECT c.id AS chamada_id, c.aluno_id, c.data_entrada_turma, c.marcado_tr,
                    COALESCE(NULLIF(TRIM(a.nome_social), ''), a.nome) AS nome,
                    a.nome AS nome_civil, a.nome_social, {$sexoSql}
             FROM alunos_turma_chamada c
             INNER JOIN alunos a ON a.id = c.aluno_id
             WHERE c.turma_id = :t AND c.ano_letivo_id = :a
               AND a.ativo = 1
               AND {$this->sqlExcluiAlunoTeste('a')}",
            ['t' => $turmaId, 'a' => $anoLetivoId]
        ) ?: [];

        if (empty($alunos)) {
            return;
        }

        $principal = [];
        $tardios = [];
        foreach ($alunos as $row) {
            $entradaTardia = $dataCorte && ($row['data_entrada_turma'] ?? '') > $dataCorte;
            $row['entrada_tardia_calc'] = $entradaTardia ? 1 : 0;
            if ($entradaTardia) {
                $tardios[] = $row;
            } else {
                $principal[] = $row;
            }
        }

        $principal = $this->ordenarBloco($principal, $config['criterio_ordem']);
        usort($tardios, static function ($a, $b) {
            return strcmp((string) ($a['data_entrada_turma'] ?? ''), (string) ($b['data_entrada_turma'] ?? ''));
        });

        $ordenados = array_merge($principal, $tardios);
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            // A coluna numero_chamada tem UNIQUE (turma_id, ano_letivo_id, numero_chamada).
            // Renumerar direto causaria colisão intermediária, então usamos duas fases:
            // 1) move todos para uma faixa temporária alta; 2) aplica a numeração final.
            $maxRow = $this->db->fetch(
                'SELECT COALESCE(MAX(numero_chamada), 0) AS mx FROM alunos_turma_chamada
                 WHERE turma_id = :t AND ano_letivo_id = :a',
                ['t' => $turmaId, 'a' => $anoLetivoId]
            );
            $temp = (int) ($maxRow['mx'] ?? 0) + 1000;
            foreach ($ordenados as $row) {
                $this->db->query(
                    'UPDATE alunos_turma_chamada SET numero_chamada = :n WHERE id = :id',
                    ['n' => $temp, 'id' => $row['chamada_id']]
                );
                $temp++;
            }

            $numero = 1;
            foreach ($ordenados as $row) {
                $this->db->query(
                    'UPDATE alunos_turma_chamada SET numero_chamada = :n, entrada_tardia = :et WHERE id = :id',
                    [
                        'n' => $numero,
                        'et' => (int) ($row['entrada_tardia_calc'] ?? 0),
                        'id' => $row['chamada_id'],
                    ]
                );
                $numero++;
            }
            $pdo->commit();
        } catch (\Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private function configPadrao(): array
    {
        return ['criterio_ordem' => 'alfabetica', 'data_corte' => null];
    }

    private function alunoEstaAtivo(int $alunoId): bool
    {
        if ($alunoId <= 0) {
            return false;
        }
        $row = $this->db->fetch('SELECT ativo FROM alunos WHERE id = :id', ['id' => $alunoId]);

        return $row && (int) ($row['ativo'] ?? 0) === 1;
    }

    /** Aluno fixo de teste (RA c001), matriculado em todas as turmas. Não entra na chamada. */
    private function alunoEhDeTeste(int $alunoId): bool
    {
        if ($alunoId <= 0) {
            return false;
        }
        $cols = ['nome'];
        foreach (['ra', 'codigo_aluno', 'email', 'nome_social'] as $col) {
            if ($this->alunoTemColuna($col)) {
                $cols[] = $col;
            }
        }
        $row = $this->db->fetch(
            'SELECT ' . implode(', ', $cols) . ' FROM alunos WHERE id = :id',
            ['id' => $alunoId]
        );
        if (!$row) {
            return false;
        }
        $ra = strtoupper(trim((string) ($row['ra'] ?? $row['codigo_aluno'] ?? '')));
        $codigo = strtoupper(trim((string) ($row['codigo_aluno'] ?? '')));
        if ($ra === 'C001' || $codigo === 'C001') {
            return true;
        }
        if (strtolower(trim((string) ($row['email'] ?? ''))) === 'joao.silva@escola.com') {
            return true;
        }
        $nome = $this->normalizarNomeTeste((string) ($row['nome'] ?? ''));
        $social = $this->normalizarNomeTeste((string) ($row['nome_social'] ?? ''));

        return $nome === 'JOAO SILVA TESTE GERAL' || $social === 'JOAO SILVA TESTE GERAL';
    }

    private function normalizarNomeTeste(string $nome): string
    {
        $nome = mb_strtoupper(trim($nome), 'UTF-8');
        $de = ['Á', 'À', 'Ã', 'Â', 'É', 'Ê', 'Í', 'Ó', 'Õ', 'Ô', 'Ú', 'Ç'];
        $para = ['A', 'A', 'A', 'A', 'E', 'E', 'I', 'O', 'O', 'O', 'U', 'C'];

        return str_replace($de, $para, $nome);
    }

    /** Fragmento SQL: verdadeiro quando o aluno é o de teste. */
    private function sqlCondicaoAlunoTeste(string $alias): string
    {
        $partes = [];
        if ($this->alunoTemColuna('ra')) {
            $partes[] = "COALESCE(UPPER(TRIM({$alias}.ra)), '') = 'C001'";
        }
        if ($this->alunoTemColuna('codigo_aluno')) {
            $partes[] = "COALESCE(UPPER(TRIM({$alias}.codigo_aluno)), '') = 'C001'";
        }
        if ($this->alunoTemColuna('email')) {
            $partes[] = "COALESCE(LOWER(TRIM({$alias}.email)), '') = 'joao.silva@escola.com'";
        }
        $partes[] = "COALESCE(UPPER(TRIM({$alias}.nome)), '') IN ('JOÃO SILVA TESTE GERAL', 'JOAO SILVA TESTE GERAL')";
        if ($this->alunoTemColuna('nome_social')) {
            $partes[] = "COALESCE(UPPER(TRIM({$alias}.nome_social)), '') IN ('JOÃO SILVA TESTE GERAL', 'JOAO SILVA TESTE GERAL')";
        }

        return '(' . implode(' OR ', $partes) . ')';
    }

    private function sqlExcluiAlunoTeste(string $alias): string
    {
        return 'NOT ' . $this->sqlCondicaoAlunoTeste($alias);
    }

    /**
     * @param array<int, int> $idParaNumero
     */
    private function gravarNumerosSemColisao(array $idParaNumero): void
    {
        if ($idParaNumero === []) {
            return;
        }
        $max = 0;
        foreach ($idParaNumero as $numero) {
            if ((int) $numero > $max) {
                $max = (int) $numero;
            }
        }
        $temp = $max + 1000;
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            foreach ($idParaNumero as $id => $numero) {
                $this->db->query(
                    'UPDATE alunos_turma_chamada SET numero_chamada = :n WHERE id = :id',
                    ['n' => $temp, 'id' => (int) $id]
                );
                $temp++;
            }
            foreach ($idParaNumero as $id => $numero) {
                $this->db->query(
                    'UPDATE alunos_turma_chamada SET numero_chamada = :n WHERE id = :id',
                    ['n' => (int) $numero, 'id' => (int) $id]
                );
            }
            $pdo->commit();
        } catch (\Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private function ordenarBloco(array $rows, string $criterio): array
    {
        usort($rows, function ($a, $b) use ($criterio) {
            if ($criterio === 'meninas_primeiro') {
                $pa = $this->pesoSexo($a['sexo'] ?? null, true);
                $pb = $this->pesoSexo($b['sexo'] ?? null, true);
                if ($pa !== $pb) {
                    return $pa <=> $pb;
                }
            } elseif ($criterio === 'meninos_primeiro') {
                $pa = $this->pesoSexo($a['sexo'] ?? null, false);
                $pb = $this->pesoSexo($b['sexo'] ?? null, false);
                if ($pa !== $pb) {
                    return $pa <=> $pb;
                }
            }

            return strcasecmp((string) ($a['nome'] ?? ''), (string) ($b['nome'] ?? ''));
        });

        return $rows;
    }

    private function pesoSexo(?string $sexo, bool $meninasPrimeiro): int
    {
        $sexo = strtoupper((string) $sexo);
        if ($meninasPrimeiro) {
            if ($sexo === 'F') {
                return 0;
            }
            if ($sexo === 'M') {
                return 1;
            }

            return 2;
        }
        if ($sexo === 'M') {
            return 0;
        }
        if ($sexo === 'F') {
            return 1;
        }

        return 2;
    }

    /** @var list<string>|null */
    private $alunoColumnsCache = null;

    /**
     * @return array<string, array{label: string, grupo: string}>
     */
    public function getCamposExportacaoDisponiveis(): array
    {
        $campos = [
            'numero_chamada' => ['label' => 'Nº chamada', 'grupo' => 'lista'],
            'nome' => ['label' => 'Nome', 'grupo' => 'aluno'],
            'ra' => ['label' => 'RA', 'grupo' => 'aluno'],
            'codigo_aluno' => ['label' => 'Código do aluno', 'grupo' => 'aluno'],
            'nickname' => ['label' => 'Nickname (login)', 'grupo' => 'aluno'],
            'email' => ['label' => 'E-mail', 'grupo' => 'aluno'],
            'cpf' => ['label' => 'CPF', 'grupo' => 'aluno'],
            'rg' => ['label' => 'RG', 'grupo' => 'aluno'],
            'data_nasc' => ['label' => 'Data de nascimento', 'grupo' => 'aluno'],
            'sexo' => ['label' => 'Sexo', 'grupo' => 'aluno'],
            'telefone' => ['label' => 'Telefone', 'grupo' => 'aluno'],
            'celular' => ['label' => 'Celular', 'grupo' => 'aluno'],
            'serie' => ['label' => 'Série', 'grupo' => 'aluno'],
            'logradouro' => ['label' => 'Logradouro', 'grupo' => 'endereco'],
            'numero' => ['label' => 'Número', 'grupo' => 'endereco'],
            'complemento' => ['label' => 'Complemento', 'grupo' => 'endereco'],
            'bairro' => ['label' => 'Bairro', 'grupo' => 'endereco'],
            'cidade' => ['label' => 'Cidade', 'grupo' => 'endereco'],
            'uf' => ['label' => 'UF', 'grupo' => 'endereco'],
            'cep' => ['label' => 'CEP', 'grupo' => 'endereco'],
            'data_entrada_turma' => ['label' => 'Data de entrada na turma', 'grupo' => 'lista'],
            'observacao_lista' => ['label' => 'Observação (lista)', 'grupo' => 'lista'],
        ];

        $out = [];
        foreach ($campos as $key => $meta) {
            if (in_array($key, ['numero_chamada', 'data_entrada_turma', 'observacao_lista'], true)) {
                $out[$key] = $meta;
                continue;
            }
            if ($this->alunoTemColuna($key)) {
                $out[$key] = $meta;
            }
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarPorTurmaCompleto(int $turmaId, int $anoLetivoId): array
    {
        if (!$this->tabelaExiste()) {
            return [];
        }

        return $this->db->fetchAll(
            "SELECT c.numero_chamada, c.entrada_tardia, c.marcado_tr, c.data_entrada_turma,
                    a.*
             FROM alunos_turma_chamada c
             INNER JOIN alunos a ON a.id = c.aluno_id
             WHERE c.turma_id = :t AND c.ano_letivo_id = :a
               AND a.ativo = 1
               AND {$this->sqlExcluiAlunoTeste('a')}
             ORDER BY c.numero_chamada ASC",
            ['t' => $turmaId, 'a' => $anoLetivoId]
        ) ?: [];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{formato: string, campos: list<string>, assinatura: bool, logo: bool, orientacao: string}
     */
    public function parseOpcoesExportacao(array $input): array
    {
        $formato = strtolower(trim((string) ($input['formato'] ?? 'pdf')));
        if (!in_array($formato, ['pdf', 'excel'], true)) {
            $formato = 'pdf';
        }

        $disponiveis = array_keys($this->getCamposExportacaoDisponiveis());
        $camposRaw = $input['campos'] ?? $input['campos[]'] ?? [];
        if (!is_array($camposRaw)) {
            $camposRaw = [$camposRaw];
        }
        $campos = [];
        foreach ($camposRaw as $campo) {
            $campo = trim((string) $campo);
            if ($campo !== '' && in_array($campo, $disponiveis, true)) {
                $campos[] = $campo;
            }
        }
        if ($campos === []) {
            $campos = ['numero_chamada', 'nome', 'ra'];
        }

        $assinatura = !empty($input['assinatura']) && (string) $input['assinatura'] !== '0';

        $orientacao = strtolower(trim((string) ($input['orientacao'] ?? 'vertical')));
        if (!in_array($orientacao, ['vertical', 'horizontal'], true)) {
            $orientacao = 'vertical';
        }

        return [
            'formato' => $formato,
            'campos' => $campos,
            'assinatura' => $assinatura,
            'logo' => !empty($input['logo']) && (string) $input['logo'] !== '0',
            'orientacao' => $orientacao,
        ];
    }

    /**
     * @param list<string> $camposSelecionados
     * @return list<string>
     */
    public function resolverOrdemColunasExportacao(array $camposSelecionados, bool $assinatura): array
    {
        $ordem = [];
        $defs = array_keys($this->getCamposExportacaoDisponiveis());
        foreach ($defs as $key) {
            if (in_array($key, $camposSelecionados, true)) {
                $ordem[] = $key;
            }
        }
        if ($assinatura) {
            $ordem[] = 'assinatura';
        }

        return $ordem;
    }

    /**
     * @param list<array<string, mixed>> $alunos
     * @return array{total: int, masculino: int, feminino: int}
     */
    public function calcularTotaisListagem(array $alunos): array
    {
        $masculino = 0;
        $feminino = 0;
        foreach ($alunos as $aluno) {
            $sexo = strtoupper(trim((string) ($aluno['sexo'] ?? '')));
            if ($sexo === 'M') {
                $masculino++;
            } elseif ($sexo === 'F') {
                $feminino++;
            }
        }

        return [
            'total' => count($alunos),
            'masculino' => $masculino,
            'feminino' => $feminino,
        ];
    }

    /**
     * @param list<string> $colunas
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public function montarDadosExportacao(array $alunos, array $colunas): array
    {
        $labels = $this->getCamposExportacaoDisponiveis();
        $headers = [];
        foreach ($colunas as $col) {
            if ($col === 'assinatura') {
                $headers[] = 'Assinatura';
            } else {
                $headers[] = $labels[$col]['label'] ?? $col;
            }
        }

        $rows = [];
        foreach ($alunos as $aluno) {
            $row = [];
            foreach ($colunas as $col) {
                $row[] = $col === 'assinatura' ? '' : $this->formatarValorExportacao($col, $aluno);
            }
            $rows[] = $row;
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    public function resolverLogoUrlExportacao(bool $incluir): string
    {
        if (!$incluir) {
            return '';
        }
        if (!class_exists('LayoutHelper')) {
        }
        $logoUrl = (string) (\App\Core\LayoutHelper::getDocumentLogoUrl() ?: '');
        if ($logoUrl === '') {
            return '';
        }
        if (strpos($logoUrl, 'http') !== 0 && defined('URL')) {
            $logoUrl = rtrim((string) URL, '/') . '/' . ltrim($logoUrl, '/');
        }

        return $logoUrl;
    }

    /**
     * @param array<string, mixed> $row
     */
    public function formatarValorExportacao(string $campo, array $row): string
    {
        switch ($campo) {
            case 'numero_chamada':
                return (string) (int) ($row['numero_chamada'] ?? 0);
            case 'nome':
                $nome = trim((string) ($row['nome'] ?? ''));
                if (!empty($row['marcado_tr'])) {
                    $nome .= ' TR';
                }
                return $nome;
            case 'sexo':
                $sexo = strtoupper((string) ($row['sexo'] ?? ''));
                if ($sexo === 'F') {
                    return 'Feminino';
                }
                if ($sexo === 'M') {
                    return 'Masculino';
                }
                if ($sexo === 'N') {
                    return 'Neutro / outro';
                }
                return '';
            case 'data_entrada_turma':
            case 'data_nasc':
                return $this->formatarDataBr($row[$campo] ?? null);
            case 'observacao_lista':
                $parts = [];
                if (!empty($row['entrada_tardia'])) {
                    $parts[] = 'Entrada tardia';
                }
                if (!empty($row['marcado_tr'])) {
                    $parts[] = 'TR';
                }
                return implode('; ', $parts);
            case 'cpf':
                if (!class_exists('StudentFormHelper')) {
                }
                return \App\Helpers\StudentFormHelper::formatCpfDisplay($row['cpf'] ?? '');
            case 'rg':
                if (!class_exists('StudentFormHelper')) {
                }
                return \App\Helpers\StudentFormHelper::formatRgDisplay($row['rg'] ?? '');
            case 'cep':
                if (!class_exists('StudentFormHelper')) {
                }
                return \App\Helpers\StudentFormHelper::formatCepDisplay($row['cep'] ?? '');
            case 'telefone':
            case 'celular':
                if (!class_exists('StudentFormHelper')) {
                }
                return \App\Helpers\StudentFormHelper::formatTelefoneDisplay($row[$campo] ?? '');
            default:
                return trim((string) ($row[$campo] ?? ''));
        }
    }

    private function formatarDataBr($value): string
    {
        if ($value === null || $value === '' || $value === '0000-00-00') {
            return '';
        }
        $ts = strtotime((string) $value);
        if ($ts === false) {
            return trim((string) $value);
        }

        return date('d/m/Y', $ts);
    }

    /** Fragmento SQL seguro: só referencia a.sexo se a coluna existir. */
    private function sqlSexoAluno(): string
    {
        return $this->alunoTemColuna('sexo') ? 'a.sexo' : 'NULL AS sexo';
    }

    private function alunoTemColuna(string $coluna): bool
    {
        if ($this->alunoColumnsCache === null) {
            $this->alunoColumnsCache = [];
            try {
                $rows = $this->db->fetchAll('SHOW COLUMNS FROM alunos') ?: [];
                foreach ($rows as $row) {
                    if (!empty($row['Field'])) {
                        $this->alunoColumnsCache[] = (string) $row['Field'];
                    }
                }
            } catch (\Throwable $e) {
                $this->alunoColumnsCache = [];
            }
        }

        return in_array($coluna, $this->alunoColumnsCache, true);
    }
}

if (!class_exists('ListaChamadaService', false) && class_exists(__NAMESPACE__ . '\\ListaChamadaService', false)) {
    class_alias(__NAMESPACE__ . '\\ListaChamadaService', 'ListaChamadaService');
}
