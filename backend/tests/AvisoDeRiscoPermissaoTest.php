<?php

namespace Tests;

use App\Core\AdminPermissionMatrix;
use App\Modulos\DashboardGestao\Services\DashboardFiltro;
use App\Modulos\DashboardGestao\Widgets\AtencaoPedagogicaWidget;
use App\Modulos\Fechamento\Services\RiscoAcademicoService;
use PHPUnit\Framework\TestCase;

/**
 * Decisão 25 (parecer da volta do Item 2, 11/12/2026): quem vê o aviso de risco.
 * - permissão própria "Ver alunos em risco", padrão coordenação e direção;
 * - professor só com a liberação da escola, e só as turmas e matérias dele;
 * - a "Atenção pedagógica" lê o aviso, respeita a permissão e bate com a lista.
 */
class AvisoDeRiscoPermissaoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Escopo do Item 2: o comportamento testado aqui é o do padrão Educa.
        \App\Core\PadraoEduca::definir(true);
    }

    protected function tearDown(): void
    {
        \App\Core\PadraoEduca::definir(null);
        parent::tearDown();
    }

    public function testPermissaoPropriaComPadraoCoordenacaoEDirecao(): void
    {
        $rota = AdminPermissionMatrix::resolveModuleAndAction('/admin/fechamento/risco', 'GET');
        self::assertSame(RiscoAcademicoService::PERMISSAO, $rota['module_key']);
        self::assertSame('resultados_finais', AdminPermissionMatrix::resolveModuleAndAction('/admin/fechamento', 'GET')['module_key'], 'o resto do fechamento não muda');
        self::assertSame('Ver alunos em risco', AdminPermissionMatrix::moduleCatalog()[RiscoAcademicoService::PERMISSAO]['label']);

        foreach (['diretor' => true, 'coordenador' => true, 'secretaria' => false, 'financeiro' => false, 'aee' => false] as $perfil => $ve) {
            $perms = AdminPermissionMatrix::defaultPermissionsByProfile($perfil);
            self::assertSame($ve, AdminPermissionMatrix::can($perms, RiscoAcademicoService::PERMISSAO, 'visualizar'), $perfil);
        }
        // Perfil já salvo, sem a chave nova: recebe o padrão do tipo-base.
        $salvo = ['resultados_finais' => ['visualizar' => true, 'cadastrar' => false, 'alterar' => false, 'excluir' => false]];
        $coord = AdminPermissionMatrix::completarAusentes(AdminPermissionMatrix::sanitizePermissions($salvo), $salvo, 'coordenador');
        self::assertTrue(AdminPermissionMatrix::can($coord, RiscoAcademicoService::PERMISSAO, 'visualizar'));
        $sec = AdminPermissionMatrix::completarAusentes(AdminPermissionMatrix::sanitizePermissions($salvo), $salvo, 'secretaria');
        self::assertFalse(AdminPermissionMatrix::can($sec, RiscoAcademicoService::PERMISSAO, 'visualizar'), 'Resultados Finais sozinho não dá o aviso');
    }

    public function testProfessorVeSoAsTurmasEMateriasDele(): void
    {
        $alunos = [
            $this->aluno(1, 'Fábio', 145, 'perigo', [['tipo' => 'frequencia', 'nivel' => 'perigo', 'texto' => 'Frequência geral 65,4%']]),
            $this->aluno(2, 'Kamila', 145, 'atencao', [
                ['tipo' => 'nota', 'materia_id' => 10, 'nivel' => 'atencao', 'texto' => 'Química'],
                ['tipo' => 'nota', 'materia_id' => 11, 'nivel' => 'atencao', 'texto' => 'Inglês'],
            ]),
            $this->aluno(3, 'Daniel', 145, 'atencao', [['tipo' => 'nota', 'materia_id' => 11, 'nivel' => 'atencao', 'texto' => 'Inglês']]),
            $this->aluno(4, 'Helena', 121, 'perigo', [['tipo' => 'frequencia', 'nivel' => 'perigo', 'texto' => 'Frequência geral 65,5%']]),
        ];
        // Professor de Química na 145.
        $visto = RiscoAcademicoService::doProfessor($alunos, [['turma_id' => 145, 'materia_id' => 10]]);
        self::assertSame([1, 2], array_column($visto, 'aluno_id'), 'Daniel (só Inglês) e Helena (outra turma) ficam fora');
        self::assertSame(['Química'], array_column($visto[1]['motivos'], 'texto'));
        self::assertSame('atencao', $visto[1]['nivel']);
        self::assertSame([], RiscoAcademicoService::doProfessor($alunos, []), 'professor sem grade não vê ninguém');
    }

    public function testMotivoDeNotaLevaAMateria(): void
    {
        $r = RiscoAcademicoService::classificar(['medias' => ['Química' => 5.0], 'nota_minima' => 6.0, 'materia_ids' => ['Química' => 10]], RiscoAcademicoService::limites([]));
        self::assertSame(10, $r['motivos'][0]['materia_id']);
    }

    public function testAtencaoPedagogicaLeOAvisoERespeitaAPermissao(): void
    {
        $lista = [
            $this->aluno(1, 'Fábio', 145, 'perigo', [['tipo' => 'frequencia', 'nivel' => 'perigo', 'texto' => 'Frequência geral 65,4%']]),
            $this->aluno(2, 'Kamila', 145, 'atencao', [['tipo' => 'nota', 'materia_id' => 10, 'nivel' => 'atencao', 'texto' => 'Média parcial 5,7 em Química (mínima 6,0)']]),
        ];
        $resto = static fn (): array => [['aluno' => 'Natan', 'turma' => '145', 'indicador' => 'Matemática', 'valor' => '5,0', 'situacao' => 'Recuperação', 'badge' => 'recuperacao']];
        $filtro = new DashboardFiltro();
        $filtro->anoCivil = 2019;
        $filtro->turmaIds = [145];

        $com = (new AtencaoPedagogicaWidget(static fn (): array => $lista, $resto))->comPermissaoDeRisco(true)->montar($filtro);
        self::assertSame(['Fábio', 'Kamila', 'Natan'], array_column($com['linhas'], 'aluno'));
        self::assertSame(['perigo' => 1, 'atencao' => 1], $com['risco'], 'o número do bloco é o da lista');
        self::assertStringContainsString('Alunos em risco: 2', $com['nota']);
        self::assertSame('Frequência geral', $com['linhas'][0]['indicador']);

        $sem = (new AtencaoPedagogicaWidget(static fn (): array => $lista, $resto))->comPermissaoDeRisco(false)->montar($filtro);
        self::assertSame(['Natan'], array_column($sem['linhas'], 'aluno'), 'sem a permissão, nenhuma linha de risco; recuperação continua');
        self::assertNull($sem['risco']);
        self::assertStringNotContainsString('risco', $sem['nota']);
    }

    public function testAtencaoPedagogicaNaoTemContaPropriaDeFrequencia(): void
    {
        // Com o padrão Educa, o bloco não tem conta própria de frequência. A conta antiga fica só no
        // caminho da escola sem o padrão (montarSemPadraoEduca), como era antes do Item 2.
        $codigo = (string) file_get_contents(__DIR__ . '/../app/Modulos/dashboard-gestao/Widgets/AtencaoPedagogicaWidget.php');
        $inicio = strpos($codigo, 'public function montar(');
        $fim = strpos($codigo, 'private function montarSemPadraoEduca(');
        self::assertNotFalse($inicio);
        self::assertNotFalse($fim);
        $doPadrao = substr($codigo, (int) $inicio, (int) $fim - (int) $inicio);
        self::assertStringNotContainsString('abaixoDoMinimoGeral', $doPadrao);
        self::assertStringContainsString('RiscoAcademicoService', $doPadrao);
    }

    private function aluno(int $id, string $nome, int $turma, string $nivel, array $motivos): array
    {
        return ['aluno_id' => $id, 'nome' => $nome, 'turma_id' => $turma, 'turma_nome' => (string) $turma, 'ano_letivo' => 2019, 'nivel' => $nivel, 'motivos' => $motivos];
    }
}
