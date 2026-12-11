<?php

use App\Core\Database;
use App\Modulos\DashboardGestao\Services\DashboardGestaoService;
use PHPUnit\Framework\TestCase;

/**
 * Painel de gestão (/admin/dashboard), diagnóstico 2026-12-11 na Escola Educa:
 * - trocar o filtro carregava cada bloco duas vezes ("change" + "Aplicar filtros");
 * - resposta lenta do ano anterior sobrescrevia o bloco do ano novo;
 * - ano encerrado (2025) refazia o cálculo oficial a cada 45 s: "Alunos em risco" levava ~34 s;
 * - o contador de alunos online abria um stream que prendia um processo PHP por até 55 s.
 */
final class PainelGestaoCargaTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../..';

    public function testCargaDosBlocosNoNavegador(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('node não instalado');
        }
        exec(escapeshellarg($node) . ' ' . escapeshellarg(self::RAIZ . '/tests/js/painel-gestao-carga.test.mjs') . ' 2>&1', $saida, $codigo);
        $this->assertSame(0, $codigo, implode("\n", $saida));
    }

    /** (a) Caso do diagnóstico: ano 2025 encerrado (fim 2025-12-12), visto em 2026-12-11. */
    public function testAnoEncerradoGuardaOsBlocosDoAnoPorMaisTempo(): void
    {
        foreach (['alunos_em_risco', 'conselho', 'atencao_pedagogica', 'kpis', 'desempenho', 'evolucao', 'frequencia_hoje'] as $bloco) {
            $this->assertSame(
                DashboardGestaoService::CACHE_TTL_ANO_ENCERRADO,
                DashboardGestaoService::ttlDoBloco($bloco, '2025-12-12', '2026-12-11'),
                $bloco
            );
        }
    }

    /** (b) Ano em curso, último dia do ano, ano sem data e blocos que olham o hoje: cache curto de sempre. */
    public function testAnoEmCursoEBlocosDoHojeContinuamCurtos(): void
    {
        $this->assertSame(45, DashboardGestaoService::ttlDoBloco('alunos_em_risco', '2026-12-18', '2026-12-11'));
        $this->assertSame(45, DashboardGestaoService::ttlDoBloco('alunos_em_risco', '2026-12-11', '2026-12-11'));
        $this->assertSame(45, DashboardGestaoService::ttlDoBloco('alunos_em_risco', null, '2026-12-11'));
        foreach (['pendencias', 'calendario', 'avaliacoes', 'matriculas', 'ocorrencias', 'diarios'] as $bloco) {
            $this->assertSame(45, DashboardGestaoService::ttlDoBloco($bloco, '2019-12-20', '2026-12-11'), $bloco);
        }
    }

    public function testFimDoAnoLetivoVemDaTabela(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('CREATE TABLE ano_letivo (id INTEGER PRIMARY KEY, ano INTEGER, data_inicio TEXT, data_fim TEXT, ativo INTEGER)');
        $pdo->exec("INSERT INTO ano_letivo VALUES (12, 2025, '2025-02-03', '2025-12-12', 1), (14, 2026, '2026-02-02', NULL, 1)");
        $servico = new DashboardGestaoService(Database::createFromPdo($pdo));

        $this->assertSame('2025-12-12', $servico->fimDoAnoLetivo(12));
        $this->assertNull($servico->fimDoAnoLetivo(14));
        $this->assertNull($servico->fimDoAnoLetivo(99));
        $this->assertNull($servico->fimDoAnoLetivo(0));
    }

    public function testAtualizarDadosIgnoraOGuardado(): void
    {
        $this->assertTrue(DashboardGestaoService::pedeRecalculo(['atualizar' => '1']));
        $this->assertFalse(DashboardGestaoService::pedeRecalculo(['ano_letivo_id' => '12']));
    }

    /** Varredura: nenhuma tela do admin/professor abre o stream de alunos online (o Monitor tem o seu). */
    public function testPainelELayoutsNaoAbremStreamDeAlunosOnline(): void
    {
        foreach ([
            'app/Modulos/dashboard-gestao/Views/admin/index.php',
            'app/Views/layouts/admin.php',
            'app/Views/layouts/professor.php',
        ] as $arquivo) {
            $codigo = (string) file_get_contents(self::RAIZ . '/' . $arquivo);
            $this->assertStringNotContainsString('alunos-online/stream', $codigo, $arquivo);
            $this->assertStringNotContainsString('new EventSource', $codigo, $arquivo);
        }
    }
}
