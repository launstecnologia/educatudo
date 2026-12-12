<?php

use App\Core\LayoutHelper;
use App\Dominio\Escola\Services\MontagemDashboardService;
use PHPUnit\Framework\TestCase;

/**
 * Dashboard do aluno vazio desde 07/12: o StudentController chamava
 * MontagemDashboardService::moduloDisponivel(), que não existia; o try/catch do
 * dashboard() trocava a tela pela vazia para todo aluno.
 *
 * Regra geral: todo método do serviço de montagem chamado no código existe, e um
 * widget só depende do módulo dele (sem módulo = sempre disponível).
 */
class DashboardAlunoModuloDisponivelTest extends TestCase
{
    private const APP = __DIR__ . '/../app';

    protected function tearDown(): void
    {
        $this->definirConfig(null);
    }

    /** @param array<string, string>|null $config */
    private function definirConfig(?array $config): void
    {
        (new ReflectionProperty(LayoutHelper::class, 'config'))->setValue(null, $config);
    }

    public function testTodoMetodoDoServicoDeMontagemChamadoNoCodigoExiste(): void
    {
        $chamados = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::APP, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $arquivo) {
            if ($arquivo->getExtension() !== 'php') {
                continue;
            }
            $src = (string) file_get_contents($arquivo->getPathname());
            if (preg_match_all('/MontagemDashboardService::([a-zA-Z_]+)\s*\(/', $src, $m)) {
                foreach ($m[1] as $metodo) {
                    $chamados[$metodo][] = basename($arquivo->getPathname());
                }
            }
        }

        $this->assertArrayHasKey('moduloDisponivel', $chamados);
        foreach ($chamados as $metodo => $arquivos) {
            $this->assertTrue(
                method_exists(MontagemDashboardService::class, $metodo),
                'MontagemDashboardService::' . $metodo . ' não existe e é chamado em: ' . implode(', ', array_unique($arquivos))
            );
        }
    }

    /** Cenário (a): os widgets que o dashboard do aluno consulta, sem módulo próprio. */
    public function testWidgetSemModuloEstaSempreDisponivel(): void
    {
        $this->definirConfig([]);
        foreach (['exercicios', 'redacoes', 'chat_ia', 'media_acertos', 'mural', 'agenda', 'slider', 'chave_desconhecida'] as $chave) {
            $this->assertTrue(MontagemDashboardService::moduloDisponivel($chave), $chave);
        }
    }

    /** Cenário (b): widget com módulo segue o módulo ligado ou desligado na escola. */
    public function testWidgetComModuloSegueOModulo(): void
    {
        $this->definirConfig(['module_aulas_online' => '1', 'module_jornadas' => '1']);
        $this->assertTrue(MontagemDashboardService::moduloDisponivel('aulas_online'));
        $this->assertTrue(MontagemDashboardService::moduloDisponivel('jornadas_ativas'));

        $this->definirConfig(['module_aulas_online' => '0', 'module_jornadas' => '0']);
        $this->assertFalse(MontagemDashboardService::moduloDisponivel('aulas_online'));
        $this->assertFalse(MontagemDashboardService::moduloDisponivel('jornadas_ativas'));

        // Jornada de redação exige a redação configurável e o acesso do aluno a ela.
        $this->definirConfig(['module_redacao_configuravel' => '1', 'module_aluno_redacao_configuravel' => '1']);
        $this->assertTrue(MontagemDashboardService::moduloDisponivel('jornada_redacao'));
        $this->definirConfig(['module_redacao_configuravel' => '1', 'module_aluno_redacao_configuravel' => '0']);
        $this->assertFalse(MontagemDashboardService::moduloDisponivel('jornada_redacao'));
    }
}
