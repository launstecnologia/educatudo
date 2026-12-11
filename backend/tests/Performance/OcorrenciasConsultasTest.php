<?php

use App\Core\Database;
use App\Modulos\Ocorrencias\Models\Ocorrencia;
use PHPUnit\Framework\TestCase;

/**
 * Ocorrências: consultas sem leitura da tabela inteira (diagnóstico 2026-12-11, Escola Educa,
 * 52 mil ocorrências). Duas causas:
 *  - filtro de data como DATE(o.data_ocorrencia) >= :d (não usa índice);
 *  - "ocorrências do aluno" como LEFT JOIN itens + WHERE o.aluno_id = X OR oi.aluno_id = X.
 * Os testes comparam o resultado novo com a consulta antiga.
 */
final class OcorrenciasConsultasTest extends TestCase
{
    private PDO $pdo;
    private Database $db;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('CREATE TABLE alunos (id INTEGER PRIMARY KEY, nome TEXT, turma_id INTEGER)');
        $this->pdo->exec('CREATE TABLE turmas (id INTEGER PRIMARY KEY, nome TEXT)');
        $this->pdo->exec('CREATE TABLE materias (id INTEGER PRIMARY KEY, nome TEXT)');
        $this->pdo->exec('CREATE TABLE ocorrencias_categorias (id INTEGER PRIMARY KEY, nome TEXT, slug TEXT)');
        $this->pdo->exec('CREATE TABLE alunos_ocorrencias (id INTEGER PRIMARY KEY, aluno_id INTEGER, categoria_id INTEGER,
            data_ocorrencia TEXT, titulo TEXT, status TEXT, nivel_gravidade TEXT, turma_id INTEGER, materia_id INTEGER,
            enviar_pais INTEGER, encaminhamento TEXT, created_at TEXT)');
        $this->pdo->exec('CREATE TABLE alunos_ocorrencias_itens (id INTEGER PRIMARY KEY, ocorrencia_id INTEGER, aluno_id INTEGER)');
        $this->db = Database::createFromPdo($this->pdo);

        foreach ([[1, 'Ana', 10], [2, 'Bruno', 10], [3, 'Caio', 20], [4, 'Duda', 20]] as [$id, $nome, $t]) {
            $this->pdo->exec("INSERT INTO alunos VALUES ({$id}, '{$nome}', {$t})");
        }
        $this->pdo->exec("INSERT INTO turmas VALUES (10, '6A'), (20, '7B')");
        $this->pdo->exec("INSERT INTO ocorrencias_categorias VALUES (1, 'Conversa', 'conversa'), (2, 'Briga', 'briga')");

        // id, aluno principal, categoria, data, status, gravidade, turma snapshot, itens
        $dados = [
            [100, 1, 1, '2026-11-27 00:00:00', 'aberta', 'leve', 10, []],
            [101, 1, 2, '2026-11-26 23:59:59', 'aberta', 'grave', 10, []],
            [102, 2, 1, '2026-12-11 23:59:59', 'encerrada', 'leve', null, [1, 2]],   // Ana só como item
            [103, 3, 2, '2026-12-12 00:00:00', 'aberta', 'moderado', 20, []],
            [104, 3, null, '2026-02-29 08:00:00', 'aberta', 'leve', 20, [3, 4]],     // data inválida no SQLite? (texto)
            [105, 4, 1, '2027-01-01 00:00:00', 'em_acompanhamento', 'leve', null, [1]],
            [106, 2, 2, '2026-12-01 10:30:00', 'aberta', 'leve', 10, []],
        ];
        foreach ($dados as [$id, $aluno, $cat, $data, $status, $grav, $turma, $itens]) {
            $st = $this->pdo->prepare('INSERT INTO alunos_ocorrencias (id, aluno_id, categoria_id, data_ocorrencia, titulo, status,
                nivel_gravidade, turma_id, enviar_pais, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
            $st->execute([$id, $aluno, $cat, $data, 'T' . $id, $status, $grav, $turma, $id % 2, $data]);
            foreach ($itens as $a) {
                $this->pdo->exec("INSERT INTO alunos_ocorrencias_itens (ocorrencia_id, aluno_id) VALUES ({$id}, {$a})");
            }
        }
    }

    private function modelo(): Ocorrencia
    {
        $m = new Ocorrencia($this->db);
        // SQLite não tem INFORMATION_SCHEMA: o esquema estendido é informado direto.
        $p = new ReflectionProperty(Ocorrencia::class, 'colunaCache');
        $p->setValue($m, ['status' => true, 'categoria_id' => true]);
        return $m;
    }

    /** Contagem antiga (Ocorrencia::contar até 2026-12-11), com o mesmo esquema estendido. */
    private function contarAntigo(array $f): int
    {
        $where = [];
        $params = [];
        if (!empty($f['aluno_id'])) {
            $where[] = '(o.aluno_id = :aluno_id OR oi.aluno_id = :aluno_id2)';
            $params['aluno_id'] = $params['aluno_id2'] = (int) $f['aluno_id'];
        }
        if (!empty($f['data_inicio'])) {
            $where[] = 'DATE(o.data_ocorrencia) >= :data_inicio';
            $params['data_inicio'] = $f['data_inicio'];
        }
        if (!empty($f['data_fim'])) {
            $where[] = 'DATE(o.data_ocorrencia) <= :data_fim';
            $params['data_fim'] = $f['data_fim'];
        }
        if (!empty($f['status'])) {
            $where[] = 'o.status = :status';
            $params['status'] = $f['status'];
        }
        if (!empty($f['categoria_id'])) {
            $where[] = 'o.categoria_id = :categoria_id';
            $params['categoria_id'] = (int) $f['categoria_id'];
        }
        if (!empty($f['turma_id'])) {
            $where[] = '(o.turma_id = :turma_id OR (o.turma_id IS NULL AND COALESCE(a.turma_id, a2.turma_id) = :turma_id2))';
            $params['turma_id'] = $params['turma_id2'] = (int) $f['turma_id'];
        }
        $sql = 'SELECT COUNT(*) AS total FROM (SELECT o.id FROM alunos_ocorrencias o
                LEFT JOIN alunos_ocorrencias_itens oi ON oi.ocorrencia_id = o.id
                LEFT JOIN alunos a ON a.id = oi.aluno_id
                LEFT JOIN alunos a2 ON a2.id = o.aluno_id
                LEFT JOIN turmas t_atual ON t_atual.id = COALESCE(a.turma_id, a2.turma_id)
                LEFT JOIN turmas t_snap ON t_snap.id = o.turma_id
                LEFT JOIN ocorrencias_categorias cat ON cat.id = o.categoria_id
                LEFT JOIN materias m ON m.id = o.materia_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' GROUP BY o.id) x';
        $row = $this->db->fetch($sql, $params);   // mesmo bind de tipos do sistema
        return (int) ($row['total'] ?? 0);
    }

    /** (a) Caso do painel de gestão: últimos 14 dias, por status e por categoria; (b) outras combinações. */
    public function testContarIgualAoAntigoEmTodasAsCombinacoes(): void
    {
        $m = $this->modelo();
        $datas = [
            [null, null],
            ['2026-11-27', '2026-12-11'],          // painel: 14 dias (limites exatos)
            ['2026-11-26', '2026-11-26'],          // um dia só, 23:59:59 entra
            ['2026-12-12', null],
            [null, '2026-12-11'],
            ['2026-12-31', '2027-01-01'],          // virada de ano
            ['2026-02-28', '2026-03-01'],
        ];
        $extras = [[], ['status' => 'aberta'], ['categoria_id' => 1], ['categoria_id' => 2], ['turma_id' => 10],
            ['turma_id' => 20], ['aluno_id' => 1], ['aluno_id' => 4], ['aluno_id' => 2, 'status' => 'aberta']];
        $comparados = 0;
        foreach ($datas as [$ini, $fim]) {
            foreach ($extras as $extra) {
                $f = $extra;
                if ($ini !== null) { $f['data_inicio'] = $ini; }
                if ($fim !== null) { $f['data_fim'] = $fim; }
                $this->assertSame($this->contarAntigo($f), $m->contar($f), json_encode($f));
                $comparados++;
            }
        }
        $this->assertSame(63, $comparados);
        $this->assertSame(3, $m->contar(['data_inicio' => '2026-11-27', 'data_fim' => '2026-12-11']));
    }

    public function testFiltroPorDiaEmFaixaEDataInvalidaVoltaAoAntigo(): void
    {
        [$w, $p] = Ocorrencia::filtroPorDia('o.data_ocorrencia', '2026-12-31', '2027-02-28');
        $this->assertSame(['o.data_ocorrencia >= :dia_ini', 'o.data_ocorrencia < :dia_fim'], $w);
        $this->assertSame(['dia_ini' => '2026-12-31 00:00:00', 'dia_fim' => '2027-03-01 00:00:00'], $p);

        [$w, $p] = Ocorrencia::filtroPorDia('x', '2028-02-29', '2026-02-30');
        $this->assertSame(['x >= :dia_ini', 'DATE(x) <= :dia_fim'], $w);   // 30/02 inválido: forma antiga
        $this->assertSame('2026-02-30', $p['dia_fim']);

        $this->assertSame([[], []], Ocorrencia::filtroPorDia('x', '', null));
    }

    /** Ocorrências do aluno: principal ou item; ids iguais ao padrão antigo para cada aluno. */
    public function testIdsDosAlunosIgualAoPadraoAntigo(): void
    {
        foreach ([1, 2, 3, 4, 99] as $aluno) {
            $antigo = $this->pdo->prepare('SELECT o.id FROM alunos_ocorrencias o
                LEFT JOIN alunos_ocorrencias_itens oi ON oi.ocorrencia_id = o.id
                WHERE o.aluno_id = :a OR oi.aluno_id = :b GROUP BY o.id ORDER BY o.id');
            $antigo->execute(['a' => $aluno, 'b' => $aluno]);
            $novo = $this->pdo->prepare('SELECT o.id FROM (' . Ocorrencia::sqlIdsDosAlunos([':sa'], [':si']) . ') sel_oc
                JOIN alunos_ocorrencias o ON o.id = sel_oc.id ORDER BY o.id');
            $novo->execute(['sa' => $aluno, 'si' => $aluno]);
            $this->assertSame($antigo->fetchAll(PDO::FETCH_COLUMN), $novo->fetchAll(PDO::FETCH_COLUMN), "aluno {$aluno}");
        }
        $this->assertSame(['100', '101', '102', '105'], array_map('strval', $this->idsNovos([1])));
        $this->assertSame(['102', '104', '105', '106'], array_map('strval', $this->idsNovos([2, 4])));
    }

    private function idsNovos(array $alunos): array
    {
        $pa = $pi = $params = [];
        foreach ($alunos as $i => $a) {
            $pa[] = ':a' . $i;
            $pi[] = ':i' . $i;
            $params['a' . $i] = $params['i' . $i] = $a;
        }
        $st = $this->pdo->prepare('SELECT o.id FROM (' . Ocorrencia::sqlIdsDosAlunos($pa, $pi) . ') s JOIN alunos_ocorrencias o ON o.id = s.id ORDER BY o.id');
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Varredura: nenhuma consulta de ocorrência volta a usar DATE(coluna) ou o OR do item sem a seleção por ids. */
    public function testVarreduraDoPadrao(): void
    {
        $raiz = __DIR__ . '/../../app';
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
        $ruins = [];
        foreach ($it as $arq) {
            if ($arq->getExtension() !== 'php') {
                continue;
            }
            $src = file_get_contents($arq->getPathname());
            if (strpos($src, 'alunos_ocorrencias') === false) {
                continue;
            }
            if (preg_match('/DATE\(\s*o\.data_ocorrencia\s*\)\s*(>=|<=|BETWEEN)\s*:/i', $src)) {
                $ruins[] = 'DATE() em ' . $arq->getFilename();
            }
            if (preg_match('/oi\.aluno_id\s*=\s*:/', $src) && strpos($src, 'sqlIdsDosAlunos') === false) {
                $ruins[] = 'aluno por OR em ' . $arq->getFilename();
            }
        }
        $this->assertSame([], $ruins);
    }
}
