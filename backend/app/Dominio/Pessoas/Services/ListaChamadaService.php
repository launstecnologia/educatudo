<?php

namespace App\Dominio\Pessoas\Services;


class ListaChamadaService
{
    private $db;
    private ?SituacaoNaTurma $situacaoNaTurma = null;
    private ?\App\Dominio\Escola\Services\ConfigAcademicaEscola $configAcademica = null;
    private ?bool $temMatriculaCache = null;

    public function __construct(?\App\Core\Database $db = null)
    {
        $this->db = $db ?? \App\Core\Database::getInstance();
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
            // Sem configuração da turma, vale o padrão da escola (Item 7).
            'criterio_ordem' => $row['criterio_ordem'] ?? $this->criterioPadraoDaEscola(),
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
        $restSql = $this->sqlRestaurado();
        $rows = $this->db->fetchAll(
            "SELECT c.numero_chamada, c.entrada_tardia, c.marcado_tr, c.data_entrada_turma, {$restSql},
                    a.id AS aluno_id,
                    COALESCE(NULLIF(TRIM(a.nome_social), ''), a.nome) AS nome,
                    a.nome AS nome_civil, a.nome_social, a.ra, {$sexoSql}, a.ativo
             FROM alunos_turma_chamada c
             INNER JOIN alunos a ON a.id = c.aluno_id
             WHERE c.turma_id = :t AND c.ano_letivo_id = :a
               AND {$this->sqlExcluiAlunoTeste('a')}
             ORDER BY CASE WHEN c.numero_chamada IS NULL THEN 1 ELSE 0 END, c.numero_chamada ASC, nome ASC",
            ['t' => $turmaId, 'a' => $anoLetivoId]
        ) ?: [];

        return $this->comSituacao($turmaId, $rows);
    }

    /**
     * Junta a situação na turma (Item 7) a cada linha da lista: quem saiu continua, com a sigla do
     * motivo e a data (ex.: "TR 15/05"), salvo se a escola escolheu não mostrar.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function comSituacao(int $turmaId, array $rows): array
    {
        $situacoes = $this->situacao()->daTurma($turmaId);
        $mostrar = $this->configEscola()->mostrarQuemSaiu();
        $out = [];
        foreach ($rows as $r) {
            $s = $situacoes[(int) ($r['aluno_id'] ?? $r['id'] ?? 0)] ?? null;
            $saiu = $s !== null ? (bool) $s['saiu'] : (int) ($r['ativo'] ?? 1) !== 1;
            if ($saiu && !$mostrar) {
                continue;
            }
            $r['saiu'] = $saiu;
            $r['sigla_saida'] = $saiu ? (string) ($s['sigla'] ?? 'TR') : '';
            $r['data_saida'] = $saiu ? ($s['data_saida'] ?? null) : null;
            $r['rotulo_saida'] = $saiu ? ($s !== null ? (string) $s['rotulo'] : 'TR') : '';
            $r['motivo_saida'] = $saiu ? ($s['motivo'] ?? 'transferencia') : null;
            $out[] = $r;
        }

        return $out;
    }

    /**
     * Tira da lista só o aluno de teste e quem nunca foi da turma (sem matrícula nela).
     * Quem saiu fica, com o número dele (Item 7, decisões 12 e 14): a linha não é apagada.
     */
    public function removerInativos(int $turmaId, int $anoLetivoId): void
    {
        if (!$this->tabelaExiste() || $turmaId <= 0 || $anoLetivoId <= 0) {
            return;
        }
        if ($this->temMatricula()) {
            $this->db->query(
                'DELETE FROM alunos_turma_chamada
                 WHERE turma_id = :t AND ano_letivo_id = :a
                   AND aluno_id IN (SELECT a.id FROM alunos a WHERE a.ativo = 0 OR a.ativo IS NULL)
                   AND aluno_id NOT IN (SELECT m.aluno_id FROM matricula m WHERE m.turma_id = :t2)',
                ['t' => $turmaId, 'a' => $anoLetivoId, 't2' => $turmaId]
            );
        }
        $this->db->query(
            "DELETE FROM alunos_turma_chamada
             WHERE turma_id = :t AND ano_letivo_id = :a
               AND aluno_id IN (SELECT a.id FROM alunos a WHERE {$this->sqlCondicaoAlunoTeste('a')})",
            ['t' => $turmaId, 'a' => $anoLetivoId]
        );
    }

    /**
     * Saída do aluno: a linha da lista fica, com o número (Item 7). Só sai da lista o aluno sem
     * matrícula na turma (cadastro antigo, sem vínculo a registrar).
     */
    public function removerAluno(int $alunoId): void
    {
        if (!$this->tabelaExiste() || $alunoId <= 0) {
            return;
        }
        if ($this->temMatricula()) {
            $this->db->query(
                'DELETE FROM alunos_turma_chamada
                 WHERE aluno_id = :al AND turma_id NOT IN (SELECT m.turma_id FROM matricula m WHERE m.aluno_id = :al2)',
                ['al' => $alunoId, 'al2' => $alunoId]
            );
            return;
        }
        $this->db->query('DELETE FROM alunos_turma_chamada WHERE aluno_id = :al', ['al' => $alunoId]);
    }

    /**
     * Decisão 17: quem saiu antes do Item 7 teve a linha apagada. Ela volta sem número, no fim
     * da lista, com a sigla e a data da saída. Retorna quantos voltaram (para o aviso na tela).
     * Turma com o ano homologado não muda.
     */
    public function restaurarQuemSaiu(int $turmaId, int $anoLetivoId, ?string $hoje = null): int
    {
        if (!$this->tabelaExiste() || !$this->temMatricula() || $turmaId <= 0 || $anoLetivoId <= 0) {
            return 0;
        }
        if (!$this->colunaChamada('restaurado_em') || $this->anoHomologado($turmaId)) {
            return 0;
        }
        $hoje = $hoje ?? date('Y-m-d');
        $rows = $this->db->fetchAll(
            "SELECT m.aluno_id, MIN(m.data_entrada) AS data_entrada
             FROM matricula m
             INNER JOIN alunos a ON a.id = m.aluno_id
             WHERE m.turma_id = :t
               AND m.data_saida IS NOT NULL AND m.data_saida <= :hoje_saida
               AND m.status <> 'concluido'
               AND {$this->sqlExcluiAlunoTeste('a')}
               AND m.aluno_id NOT IN (
                   SELECT c.aluno_id FROM alunos_turma_chamada c WHERE c.turma_id = :t2 AND c.ano_letivo_id = :a
               )
             GROUP BY m.aluno_id",
            ['t' => $turmaId, 't2' => $turmaId, 'a' => $anoLetivoId, 'hoje_saida' => $hoje]
        ) ?: [];
        foreach ($rows as $r) {
            $this->db->insert(
                'INSERT INTO alunos_turma_chamada (aluno_id, turma_id, ano_letivo_id, numero_chamada, entrada_tardia, data_entrada_turma, restaurado_em)
                 VALUES (:al, :t, :a, NULL, 0, :de, :hoje)',
                [
                    'al' => (int) $r['aluno_id'],
                    't' => $turmaId,
                    'a' => $anoLetivoId,
                    'de' => !empty($r['data_entrada']) ? substr((string) $r['data_entrada'], 0, 10) : $hoje,
                    'hoje' => $hoje,
                ]
            );
        }

        return count($rows);
    }

    /** Aviso da decisão 17: "N alunos que saíram antes de dd/mm voltaram à lista sem o número original". */
    public static function avisoRestaurados(int $quantos, string $data): string
    {
        if ($quantos <= 0) {
            return '';
        }
        $dm = substr($data, 8, 2) . '/' . substr($data, 5, 2);

        return $quantos === 1
            ? "1 aluno que saiu antes de {$dm} voltou à lista sem o número original."
            : "{$quantos} alunos que saíram antes de {$dm} voltaram à lista sem o número original.";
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

        $temMatricula = $this->temMatricula();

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
        $corte = $this->dataLimiteEfetiva($turmaId, $anoLetivoId);
        $entradaTardia = ($corte !== null && $dataEntrada > $corte) ? 1 : 0;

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

    /** @deprecated Item 7: a sigla vem da matrícula (SituacaoNaTurma). Mantido para compatibilidade. */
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

    /**
     * Remanejamento: o aluno continua na lista da turma de origem (com RM e a data, pela
     * matrícula; decisão 14) e entra no fim da lista do destino.
     */
    public function moverRemanejamento(int $alunoId, int $turmaOrigemId, int $turmaDestinoId, ?int $anoOrigemId = null, ?int $anoDestinoId = null): void
    {
        if (!$this->tabelaExiste() || $alunoId <= 0 || $turmaOrigemId <= 0 || $turmaDestinoId <= 0) {
            return;
        }

        $anoDestinoId = $anoDestinoId ?: $this->resolverAnoLetivoIdParaTurma($turmaDestinoId);
        if ($anoDestinoId <= 0) {
            return;
        }

        $this->atribuirProximoNumero($alunoId, $turmaDestinoId, $anoDestinoId);
    }

    /**
     * Novos números dos alunos que continuam na turma, quando um deles muda de lugar. Os números
     * usados são os mesmos de antes (só trocam de dono): quem saiu não perde o seu e ninguém
     * recebe o número dele.
     *
     * @param array<int,int> $numeros id → número, só de quem continua
     * @return array<int,int>
     */
    public static function reposicionar(array $numeros, int $id, int $novoNumero): array
    {
        asort($numeros);
        $ids = array_keys($numeros);
        $valores = array_values($numeros);
        $de = array_search($id, $ids, true);
        if ($de === false) {
            return $numeros;
        }
        $para = 0;
        foreach ($valores as $i => $n) {
            if ($n <= $novoNumero) {
                $para = $i;
            }
        }
        array_splice($ids, $de, 1);
        array_splice($ids, $para, 0, [$id]);
        $out = [];
        foreach ($ids as $i => $aid) {
            $out[$aid] = $valores[$i];
        }

        return $out;
    }

    /**
     * Numera 1, 2, 3… na ordem dada, pulando os números de quem saiu (que ficam com eles).
     *
     * @param list<int> $idsEmOrdem
     * @param list<int> $numerosOcupados
     * @return array<int,int>
     */
    public static function numerarPulando(array $idsEmOrdem, array $numerosOcupados): array
    {
        $ocupados = array_flip(array_map('intval', $numerosOcupados));
        $out = [];
        $n = 1;
        foreach ($idsEmOrdem as $id) {
            while (isset($ocupados[$n])) {
                $n++;
            }
            $out[$id] = $n++;
        }

        return $out;
    }

    /**
     * Muda o número de um aluno. Entre quem continua na turma, quem está entre a posição antiga
     * e a nova acompanha o deslocamento. Quem saiu guarda o número; a linha que voltou sem
     * número (decisão 17) recebe o número pedido, se estiver livre.
     * Retorna: definido, ultimo, ja_ultimo ou inalterado.
     */
    public function definirNumero(int $turmaId, int $anoLetivoId, int $alunoId, int $novoNumero, bool $paraUltimo): string
    {
        if (!$this->tabelaExiste() || $turmaId <= 0 || $anoLetivoId <= 0 || $alunoId <= 0) {
            throw new \InvalidArgumentException('Dados inválidos para alterar o número.');
        }
        if ($this->alunoEhDeTeste($alunoId)) {
            throw new \InvalidArgumentException('Aluno de teste não entra na lista de chamada.');
        }

        $this->removerInativos($turmaId, $anoLetivoId);

        $rows = $this->comSituacaoTodos($turmaId, $this->db->fetchAll(
            'SELECT c.id, c.aluno_id, c.numero_chamada, a.ativo
             FROM alunos_turma_chamada c
             INNER JOIN alunos a ON a.id = c.aluno_id
             WHERE c.turma_id = :t AND c.ano_letivo_id = :a',
            ['t' => $turmaId, 'a' => $anoLetivoId]
        ) ?: []);

        $atual = null;
        $max = 0;
        $continuam = [];
        $ocupados = [];
        foreach ($rows as $row) {
            $n = $row['numero_chamada'] !== null ? (int) $row['numero_chamada'] : null;
            if ($n !== null && $n > $max) {
                $max = $n;
            }
            if ((int) $row['aluno_id'] === $alunoId) {
                $atual = $row;
            }
            if ($n !== null) {
                $ocupados[$n] = (int) $row['id'];
                if (!$row['saiu']) {
                    $continuam[(int) $row['id']] = $n;
                }
            }
        }
        if ($atual === null) {
            throw new \InvalidArgumentException('Aluno não está na lista desta turma.');
        }

        if ($atual['numero_chamada'] === null || $atual['saiu']) {
            // Linha sem número (voltou à lista) ou de quem saiu: só ocupa número livre.
            if ($paraUltimo) {
                $novoNumero = $max + 1;
            }
            if ($novoNumero < 1) {
                throw new \InvalidArgumentException('Informe um número.');
            }
            if (isset($ocupados[$novoNumero]) && $ocupados[$novoNumero] !== (int) $atual['id']) {
                throw new \InvalidArgumentException('O número ' . $novoNumero . ' já é de outro aluno da lista.');
            }
            $this->gravarNumerosSemColisao([(int) $atual['id'] => $novoNumero]);

            return $paraUltimo ? 'ultimo' : 'definido';
        }
        if (!$this->alunoEstaAtivo($alunoId)) {
            throw new \InvalidArgumentException('Aluno inativo não entra na lista de chamada.');
        }

        $numeroAtual = (int) $atual['numero_chamada'];
        $maxContinuam = $continuam === [] ? $numeroAtual : max($continuam);
        if ($paraUltimo) {
            $novoNumero = $maxContinuam;
        }
        $novoNumero = max(1, min($maxContinuam, $novoNumero));
        if ($novoNumero === $numeroAtual) {
            return $paraUltimo ? 'ja_ultimo' : 'inalterado';
        }

        $mapa = self::reposicionar($continuam, (int) $atual['id'], $novoNumero);
        if (($mapa[(int) $atual['id']] ?? $numeroAtual) === $numeroAtual) {
            return $paraUltimo ? 'ja_ultimo' : 'inalterado';
        }
        $this->gravarNumerosSemColisao($mapa);

        return $paraUltimo ? 'ultimo' : 'definido';
    }

    /**
     * Situação de cada linha sem filtrar pela configuração de mostrar quem saiu.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function comSituacaoTodos(int $turmaId, array $rows): array
    {
        $situacoes = $this->situacao()->daTurma($turmaId);
        foreach ($rows as $i => $r) {
            $s = $situacoes[(int) ($r['aluno_id'] ?? 0)] ?? null;
            $rows[$i]['saiu'] = $s !== null ? (bool) $s['saiu'] : (int) ($r['ativo'] ?? 1) !== 1;
        }

        return $rows;
    }

    /**
     * Reorganiza pelo critério. Quem saiu fica com o número (ninguém recebe o número dele) e a
     * linha sem número continua no fim. Quem chegou depois da "Data limite" vai para o final, por
     * data de entrada; sem "Data limite" na turma, vale o padrão da escola (início do ano letivo,
     * decisão 14).
     */
    public function recalcularOrdem(int $turmaId, int $anoLetivoId): void
    {
        if (!$this->tabelaExiste()) {
            return;
        }

        $this->removerInativos($turmaId, $anoLetivoId);
        $config = $this->getConfig($turmaId, $anoLetivoId);
        $dataCorte = $this->dataLimiteEfetiva($turmaId, $anoLetivoId);

        $sexoSql = $this->sqlSexoAluno();
        $alunos = $this->comSituacaoTodos($turmaId, $this->db->fetchAll(
            "SELECT c.id AS chamada_id, c.aluno_id, c.numero_chamada, c.data_entrada_turma, c.marcado_tr, a.ativo,
                    COALESCE(NULLIF(TRIM(a.nome_social), ''), a.nome) AS nome,
                    a.nome AS nome_civil, a.nome_social, {$sexoSql}
             FROM alunos_turma_chamada c
             INNER JOIN alunos a ON a.id = c.aluno_id
             WHERE c.turma_id = :t AND c.ano_letivo_id = :a
               AND {$this->sqlExcluiAlunoTeste('a')}",
            ['t' => $turmaId, 'a' => $anoLetivoId]
        ) ?: []);

        $principal = [];
        $tardios = [];
        $ocupados = [];
        foreach ($alunos as $row) {
            if ($row['saiu'] || $row['numero_chamada'] === null) {
                if ($row['numero_chamada'] !== null) {
                    $ocupados[] = (int) $row['numero_chamada'];
                }
                continue;
            }
            $entradaTardia = $dataCorte !== null && ($row['data_entrada_turma'] ?? '') > $dataCorte;
            $row['entrada_tardia_calc'] = $entradaTardia ? 1 : 0;
            if ($entradaTardia) {
                $tardios[] = $row;
            } else {
                $principal[] = $row;
            }
        }
        if ($principal === [] && $tardios === []) {
            return;
        }

        $principal = $this->ordenarBloco($principal, $config['criterio_ordem']);
        usort($tardios, static function ($a, $b) {
            return strcmp((string) ($a['data_entrada_turma'] ?? ''), (string) ($b['data_entrada_turma'] ?? ''));
        });

        $ordenados = array_merge($principal, $tardios);
        $numeros = self::numerarPulando(array_map(static fn ($r) => (int) $r['chamada_id'], $ordenados), $ocupados);
        $this->gravarNumerosSemColisao($numeros);
        foreach ($ordenados as $row) {
            $this->db->query(
                'UPDATE alunos_turma_chamada SET entrada_tardia = :et WHERE id = :id',
                ['et' => (int) ($row['entrada_tardia_calc'] ?? 0), 'id' => $row['chamada_id']]
            );
        }
    }

    /**
     * "Data limite" que vale: a da turma; sem ela, o padrão da escola. O padrão Educa é o início
     * do ano letivo (decisão 14): quem chegou depois continua no final na reorganização.
     */
    public function dataLimiteEfetiva(int $turmaId, int $anoLetivoId): ?string
    {
        $config = $this->getConfig($turmaId, $anoLetivoId);
        if (!empty($config['data_corte'])) {
            return substr((string) $config['data_corte'], 0, 10);
        }
        $padrao = $this->configEscola()->get(\App\Dominio\Escola\Services\ConfigAcademicaEscola::LISTA_DATA_LIMITE);
        if ($padrao === \App\Dominio\Escola\Services\ConfigAcademicaEscola::DATA_LIMITE_INICIO_DO_ANO) {
            try {
                $row = $this->db->fetch('SELECT data_inicio FROM ano_letivo WHERE id = :id', ['id' => $anoLetivoId]);
            } catch (\Throwable $e) {
                $row = null;
            }
            $inicio = is_array($row) ? trim((string) ($row['data_inicio'] ?? '')) : '';

            return $inicio !== '' ? substr($inicio, 0, 10) : null;
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $padrao) === 1 ? $padrao : null;
    }

    private function situacao(): SituacaoNaTurma
    {
        return $this->situacaoNaTurma ??= new SituacaoNaTurma($this->db);
    }

    private function configEscola(): \App\Dominio\Escola\Services\ConfigAcademicaEscola
    {
        return $this->configAcademica ??= new \App\Dominio\Escola\Services\ConfigAcademicaEscola($this->db);
    }

    private function temMatricula(): bool
    {
        if ($this->temMatriculaCache === null) {
            try {
                $this->temMatriculaCache = (bool) $this->db->tableExists('matricula');
            } catch (\Throwable $e) {
                $this->temMatriculaCache = false;
            }
        }

        return $this->temMatriculaCache;
    }

    private function sqlRestaurado(): string
    {
        return $this->colunaChamada('restaurado_em') ? 'c.restaurado_em' : 'NULL AS restaurado_em';
    }

    private function colunaChamada(string $coluna): bool
    {
        try {
            $this->db->fetchAll("SELECT {$coluna} FROM alunos_turma_chamada LIMIT 1");

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Ano da turma já homologado: a lista não ganha linhas novas (Item 7, combinado do plano). */
    private function anoHomologado(int $turmaId): bool
    {
        try {
            if (!$this->db->tableExists('resultado_academico')) {
                return false;
            }
            $row = $this->db->fetch(
                "SELECT 1 AS h FROM resultado_academico WHERE turma_id = :t AND periodo_tipo = 'ano' AND status = 'homologado' LIMIT 1",
                ['t' => $turmaId]
            );

            return (bool) $row;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function configPadrao(): array
    {
        return ['criterio_ordem' => $this->criterioPadraoDaEscola(), 'data_corte' => null];
    }

    private function criterioPadraoDaEscola(): string
    {
        $c = $this->configEscola()->get(\App\Dominio\Escola\Services\ConfigAcademicaEscola::LISTA_CRITERIO);

        return in_array($c, ['alfabetica', 'meninas_primeiro', 'meninos_primeiro'], true) ? $c : 'alfabetica';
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

        $rows = $this->db->fetchAll(
            "SELECT a.*, c.numero_chamada, c.entrada_tardia, c.marcado_tr, c.data_entrada_turma, {$this->sqlRestaurado()}, a.id AS aluno_id
             FROM alunos_turma_chamada c
             INNER JOIN alunos a ON a.id = c.aluno_id
             WHERE c.turma_id = :t AND c.ano_letivo_id = :a
               AND {$this->sqlExcluiAlunoTeste('a')}
             ORDER BY CASE WHEN c.numero_chamada IS NULL THEN 1 ELSE 0 END, c.numero_chamada ASC",
            ['t' => $turmaId, 'a' => $anoLetivoId]
        ) ?: [];

        return $this->comSituacao($turmaId, $rows);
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
                return $row['numero_chamada'] === null || $row['numero_chamada'] === '' ? '' : (string) (int) $row['numero_chamada'];
            case 'nome':
                $nome = trim((string) ($row['nome'] ?? ''));
                if (!empty($row['saiu'])) {
                    // Item 7: "TR 15/05 · Nome", com a sigla do motivo da saída.
                    return SituacaoNaTurma::nomeComSigla($nome, (string) ($row['rotulo_saida'] ?? ''));
                }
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
                if (!empty($row['saiu'])) {
                    $parts[] = (string) ($row['rotulo_saida'] ?? 'TR');
                } elseif (!empty($row['marcado_tr'])) {
                    $parts[] = 'TR';
                }
                if (!empty($row['restaurado_em'])) {
                    $parts[] = 'Sem o número original';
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
