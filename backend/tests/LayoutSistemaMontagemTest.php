<?php

use App\Core\AdminPermissionMatrix;
use App\Core\LayoutHelper;
use App\Dominio\Escola\Services\MontagemDashboardService;
use App\Dominio\Escola\Services\MontagemMenuAlunoService;
use App\Dominio\Escola\Services\MontagemMenuProfessorService;
use PHPUnit\Framework\TestCase;

/**
 * Layout do Sistema: montagem dos portais (tela inicial e navbar), PWA e permissões.
 *
 * Regra geral: campo novo nasce com o padrão de hoje. Sem montagem v2 salva, cada
 * portal continua na tela atual; a tela montada só aparece quando a escola salva.
 */
class LayoutSistemaMontagemTest extends TestCase
{
    private const APP = __DIR__ . '/../app';

    protected function setUp(): void
    {
        $this->definirConfig([]);
    }

    protected function tearDown(): void
    {
        $prop = new ReflectionProperty(LayoutHelper::class, 'config');
        $prop->setValue(null, null);
        $this->limparMemos();
    }

    private function limparMemos(): void
    {
        foreach ([MontagemDashboardService::class, MontagemMenuAlunoService::class, MontagemMenuProfessorService::class] as $classe) {
            if (class_exists($classe) && method_exists($classe, 'limparMemo')) {
                $classe::limparMemo();
            }
        }
    }

    /** @param array<string, string> $config */
    private function definirConfig(array $config): void
    {
        $prop = new ReflectionProperty(LayoutHelper::class, 'config');
        $prop->setValue(null, $config);
        $this->limparMemos();
    }

    /**
     * Varredura: todo método do serviço de montagem chamado em app/ existe.
     * O dashboard do aluno chamava moduloDisponivel() sem o método existir, e o
     * try/catch do controller mostrava a tela vazia para todo aluno.
     */
    public function testTodoMetodoDaMontagemChamadoNoCodigoExiste(): void
    {
        $chamados = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::APP, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $arquivo) {
            if ($arquivo->getExtension() !== 'php') {
                continue;
            }
            $src = (string) file_get_contents($arquivo->getPathname());
            foreach (['MontagemDashboardService', 'MontagemMenuAlunoService', 'MontagemMenuProfessorService'] as $classe) {
                if (preg_match_all('/' . $classe . '::([a-zA-Z_]+)\s*\(/', $src, $m)) {
                    foreach ($m[1] as $metodo) {
                        $chamados[$classe . '::' . $metodo][] = basename($arquivo->getPathname());
                    }
                }
            }
        }
        $this->assertArrayHasKey('MontagemDashboardService::moduloDisponivel', $chamados);
        foreach ($chamados as $chamada => $arquivos) {
            [$classe, $metodo] = explode('::', $chamada);
            $fqcn = 'App\\Dominio\\Escola\\Services\\' . $classe;
            $this->assertTrue(
                method_exists($fqcn, $metodo),
                $chamada . ' não existe e é chamado em: ' . implode(', ', array_unique($arquivos))
            );
        }
    }

    public function testWidgetsDoAlunoSemModuloFicamDisponiveis(): void
    {
        foreach (['exercicios', 'redacoes', 'chat_ia', 'media_acertos', 'mural', 'resultados', 'agenda'] as $chave) {
            $this->assertTrue(MontagemDashboardService::moduloDisponivel($chave), $chave);
        }
    }

    /** Cenário (a): escola sem montagem salva continua na tela de hoje nos três portais. */
    public function testSemMontagemSalvaNenhumPortalTrocaDeTela(): void
    {
        foreach (MontagemDashboardService::PERFIS as $perfil) {
            $this->assertFalse(MontagemDashboardService::montagemV2Ativa($perfil), $perfil);
            $this->assertFalse(MontagemDashboardService::ordemPersonalizada($perfil), $perfil);
        }
        $this->assertFalse(MontagemMenuAlunoService::montagemSalva());
        $this->assertFalse(MontagemMenuProfessorService::montagemSalva());
    }

    /** Cenário (b): montagem antiga (lista v1, de 16/11) também não troca a tela. */
    public function testMontagemAntigaNaoLigaATelaMontada(): void
    {
        $this->definirConfig([
            'dashboard_montagem_aluno' => json_encode([
                ['chave' => 'acoes', 'visivel' => true],
                ['chave' => 'numeros', 'visivel' => false],
            ]),
            'dashboard_montagem_admin' => json_encode([
                ['chave' => 'kpis', 'visivel' => true],
            ]),
        ]);

        $this->assertFalse(MontagemDashboardService::montagemV2Ativa('aluno'));
        $this->assertFalse(MontagemDashboardService::montagemV2Ativa('admin'));
        // A tela de hoje lê as chaves antigas e respeita o que a escola salvou.
        $this->assertFalse(MontagemDashboardService::visivel('aluno', 'numeros'));
        $this->assertTrue(MontagemDashboardService::visivel('aluno', 'acoes'));
        $this->assertLessThan(
            MontagemDashboardService::posicao('aluno', 'numeros'),
            MontagemDashboardService::posicao('aluno', 'acoes')
        );
    }

    /**
     * Montagem v1 com ordem própria continua igual à main: o professor que pôs
     * Resumo primeiro segue com Resumo primeiro; a lista salva na ordem do HTML
     * (com Atalhos no lugar dele) não liga a ordem personalizada.
     */
    public function testMontagemAntigaMantemOrdemDaTelaDeHoje(): void
    {
        $this->definirConfig([
            'dashboard_montagem_professor' => json_encode([
                ['chave' => 'resumo', 'visivel' => true],
                ['chave' => 'calendario', 'visivel' => true],
                ['chave' => 'desempenho', 'visivel' => false],
            ]),
            'dashboard_montagem_aluno' => json_encode(array_map(
                static fn (string $c): array => ['chave' => $c, 'visivel' => true],
                ['slider', 'numeros', 'acoes', 'atalhos', 'aulas_online', 'jornadas_ativas', 'agenda']
            )),
        ]);

        $this->assertTrue(MontagemDashboardService::ordemPersonalizada('professor'));
        $this->assertSame(0, MontagemDashboardService::posicao('professor', 'resumo'));
        $this->assertSame(1, MontagemDashboardService::posicao('professor', 'calendario'));
        $this->assertSame(3, MontagemDashboardService::posicao('professor', 'aulas_hoje'));
        $this->assertFalse(MontagemDashboardService::visivel('professor', 'desempenho'));

        $this->assertFalse(MontagemDashboardService::ordemPersonalizada('aluno'));
        $this->assertSame(6, MontagemDashboardService::posicao('aluno', 'agenda'));
    }

    public function testMontagemV2SalvaLigaATelaSoDoPerfilSalvo(): void
    {
        $this->definirConfig([
            'dashboard_montagem_professor' => json_encode([
                'versao' => 2,
                'linhas' => [['colunas' => [['span' => 12, 'widgets' => ['resumo']]]]],
            ]),
        ]);

        $this->assertTrue(MontagemDashboardService::montagemV2Ativa('professor'));
        $this->assertFalse(MontagemDashboardService::montagemV2Ativa('aluno'));
        $this->assertFalse(MontagemDashboardService::montagemV2Ativa('admin'));
        $this->assertSame(['resumo'], MontagemDashboardService::widgetsNoLayout(MontagemDashboardService::lerLayoutProfessor()));
    }

    /**
     * Slider × números do dia: na tela de hoje quem decide é a view, pelos slides
     * ativos. O serviço não esconde os números só porque há slide salvo (todos
     * desativados = números aparecem, como na main). O editor parte sem eles.
     */
    public function testSliderSalvoNaoEscondeNumerosNaTelaDeHoje(): void
    {
        $this->definirConfig(['dashboard_slider_items' => '[{"image_url":"x.png","active":0}]']);
        $this->assertTrue(MontagemDashboardService::visivel('aluno', 'numeros'));
        $this->assertTrue(MontagemDashboardService::visivel('aluno', 'exercicios'));
        $this->assertNotContains(
            'exercicios',
            MontagemDashboardService::widgetsNoLayout(MontagemDashboardService::layoutPadrao('aluno'))
        );
        $view = (string) file_get_contents(self::APP . '/Painel/Aluno/Views/dashboard.php');
        $this->assertStringContainsString("<?php elseif (empty(\$dashboard_acao_cards) && \$dashVisivel('numeros')): ?>", $view);
    }

    /** Alunos em risco (item 2) entra no catálogo e no layout padrão da Visão da Escola. */
    public function testAlunosEmRiscoNaMontagemDoAdmin(): void
    {
        $this->assertContains('alunos_em_risco', MontagemDashboardService::padrao('admin'));
        $this->assertContains(
            'alunos_em_risco',
            MontagemDashboardService::widgetsNoLayout(MontagemDashboardService::layoutPadraoAdmin())
        );
        $this->assertTrue(MontagemDashboardService::visivel('admin', 'alunos_em_risco'));
    }

    public function testNavbarMontadaSoComMontagemSalva(): void
    {
        $this->definirConfig([
            'menu_montagem_professor' => json_encode(['versao' => 1, 'itens' => [['tipo' => 'link', 'chave' => 'dashboard']]]),
            'menu_montagem_aluno' => json_encode(['versao' => 1, 'itens' => []]),
        ]);
        $this->assertTrue(MontagemMenuProfessorService::montagemSalva());
        $this->assertFalse(MontagemMenuAlunoService::montagemSalva());
    }

    public function testTelaDeAberturaSoComImagemPropria(): void
    {
        $this->definirConfig(['pwa_aluno_icon_512' => '/icone.png']);
        $this->assertSame('', trim($this->renderizar('Views/components/pwa-splash.php', ['pwa_splash_perfil' => 'aluno'])));

        $this->definirConfig(['pwa_professor_splash' => '/abertura.png']);
        $html = $this->renderizar('Views/components/pwa-splash.php', ['pwa_splash_perfil' => 'professor']);
        $this->assertStringContainsString('id="pwa-splash"', $html);
        $this->assertStringContainsString('/abertura.png', $html);
    }

    public function testPedidoDePermissaoDePushNasceDesligado(): void
    {
        $html = $this->renderizar('Views/components/onesignal-init.php', [
            'onesignal_app_id' => 'app-teste',
            'base_url' => 'https://escola.exemplo.test',
        ]);
        $this->assertStringContainsString('var pedirPermissao = false;', $html);

        $this->definirConfig(['pwa_notificacoes_pedir_permissao' => '1']);
        $html = $this->renderizar('Views/components/onesignal-init.php', [
            'onesignal_app_id' => 'app-teste',
            'base_url' => 'https://escola.exemplo.test',
        ]);
        $this->assertStringContainsString('var pedirPermissao = true;', $html);
    }

    public function testTelasDeMontagemTemPermissaoPropria(): void
    {
        $casos = [
            '/admin/dev/aparencia/menu' => 'montagem_menu_aluno',
            '/admin/dev/aparencia/menu/salvar' => 'montagem_menu_aluno',
            '/admin/dev/aparencia/professor/navbar' => 'montagem_menu_professor',
            '/admin/dev/aparencia/dashboard/aluno' => 'montagem_dashboard_aluno',
            '/admin/dev/aparencia/pwa' => 'dev_settings',
            '/admin/dev-settings/pwa' => 'dev_settings',
        ];
        foreach ($casos as $path => $esperado) {
            $this->assertSame($esperado, AdminPermissionMatrix::resolveModuleAndAction($path, 'GET')['module_key'], $path);
        }
        foreach (['montagem_dashboard_aluno', 'montagem_menu_aluno', 'montagem_menu_professor'] as $chave) {
            $this->assertContains($chave, AdminPermissionMatrix::chavesZConfiguracao());
        }
    }

    /** Os três portais e as navbars só trocam de tela pela chave de liga. */
    public function testPortaisTrocamDeTelaSoPelaChaveDeLiga(): void
    {
        $gates = [
            'Painel/Aluno/Views/dashboard.php' => "montagemV2Ativa('aluno')",
            'Painel/Professor/Views/dashboard.php' => "montagemV2Ativa('professor')",
            'Modulos/dashboard-gestao/Views/admin/index.php' => "montagemV2Ativa('admin')",
            'Modulos/dashboard-gestao/Services/DashboardGestaoService.php' => "montagemV2Ativa('admin')",
            'Views/layouts/components/professor_sidebar.php' => 'MontagemMenuProfessorService::montagemSalva()',
            'Views/layouts/student.php' => 'MontagemMenuAlunoService::montagemSalva()',
        ];
        foreach ($gates as $arquivo => $gate) {
            $this->assertStringContainsString($gate, (string) file_get_contents(self::APP . '/' . $arquivo), $arquivo);
        }
        // Salvar o Layout mobile não pode ligar a tela montada sem querer.
        $mobile = (string) file_get_contents(self::APP . '/Painel/Admin/Views/dev/layout-mobile.php');
        $this->assertMatchesRegularExpression('/id="dashboard_montagem_aluno_json" <\?= \$montagem_v2_aluno \? \'\' : \'disabled\' \?>/', $mobile);
        $this->assertMatchesRegularExpression('/id="dashboard_montagem_professor_json" <\?= \$montagem_v2_professor \? \'\' : \'disabled\' \?>/', $mobile);
    }

    /** @param array<string, mixed> $vars */
    private function renderizar(string $arquivo, array $vars): string
    {
        if (!defined('URL')) {
            define('URL', 'https://escola.exemplo.test');
        }
        extract($vars);
        ob_start();
        include self::APP . '/' . $arquivo;

        return (string) ob_get_clean();
    }
}
