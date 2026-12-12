<?php

namespace App\Modulos\DashboardGestao\Services;

use App\Modulos\DashboardGestao\Widgets\AtencaoPedagogicaWidget;
use App\Modulos\DashboardGestao\Widgets\AvaliacoesWidget;
use App\Modulos\DashboardGestao\Widgets\CalendarioWidget;
use App\Modulos\DashboardGestao\Widgets\ConselhoWidget;
use App\Modulos\DashboardGestao\Widgets\DesempenhoWidget;
use App\Modulos\DashboardGestao\Widgets\DiariosWidget;
use App\Modulos\DashboardGestao\Widgets\EvolucaoWidget;
use App\Modulos\DashboardGestao\Widgets\FrequenciaHojeWidget;
use App\Modulos\DashboardGestao\Widgets\KpisWidget;
use App\Modulos\DashboardGestao\Widgets\MatriculasWidget;
use App\Modulos\DashboardGestao\Widgets\OcorrenciasWidget;
use App\Modulos\DashboardGestao\Widgets\PendenciasWidget;
use App\Modulos\DashboardGestao\Widgets\WidgetDashboard;
use App\Core\Database;
use App\Core\RedisCache;
/**
 * Orquestra widgets do Dashboard. Não calcula regra acadêmica — só lê serviços oficiais.
 */
class DashboardGestaoService
{
    private const CACHE_TTL = 45;

    /**
     * Ano letivo encerrado (data_fim já passou): os blocos que leem o ano fechado ficam guardados por 6 h.
     * Refazer o cálculo oficial do ano turma por turma levava até 34 s por abertura do painel.
     * "Atualizar dados" (?atualizar=1) recalcula na hora.
     */
    public const CACHE_TTL_ANO_ENCERRADO = 21600;

    /** Blocos cujo conteúdo é do ano filtrado. Pendências, calendário, avaliações e matrículas olham o hoje. */
    public const BLOCOS_DO_ANO = [
        'kpis',
        'frequencia_hoje',
        'desempenho',
        'evolucao',
        'atencao_pedagogica',
        'conselho',
        'alunos_em_risco',
    ];

    /** @var array<string, class-string<WidgetDashboard>> */
    private const WIDGETS = [
        'kpis' => KpisWidget::class,
        'pendencias' => PendenciasWidget::class,
        'frequencia_hoje' => FrequenciaHojeWidget::class,
        'desempenho' => DesempenhoWidget::class,
        'evolucao' => EvolucaoWidget::class,
        'atencao_pedagogica' => AtencaoPedagogicaWidget::class,
        'diarios' => DiariosWidget::class,
        'avaliacoes' => AvaliacoesWidget::class,
        'conselho' => ConselhoWidget::class,
        'alunos_em_risco' => \App\Modulos\DashboardGestao\Widgets\AlunosEmRiscoWidget::class,
        'ocorrencias' => OcorrenciasWidget::class,
        'calendario' => CalendarioWidget::class,
        'matriculas' => MatriculasWidget::class,
    ];

    /** @var array<string, string|null> widget => permissão admin (null = sempre) */
    private const PERMISSOES = [
        'kpis' => 'dashboard',
        'pendencias' => 'diario_classe',
        'frequencia_hoje' => 'diario_classe',
        'desempenho' => 'resultados_finais',
        'evolucao' => 'dashboard',
        'atencao_pedagogica' => 'diario_classe',
        'diarios' => 'diario_classe',
        'avaliacoes' => 'provas_online',
        'conselho' => 'conselho_classe',
        'alunos_em_risco' => 'alunos_em_risco',
        'ocorrencias' => 'ocorrencias',
        'calendario' => 'calendario_escolar',
        'matriculas' => 'alunos',
    ];

    private Database $db;
    private DashboardConsulta $consulta;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->consulta = new DashboardConsulta($this->db);
    }

    public function consulta(): DashboardConsulta
    {
        return $this->consulta;
    }

    /**
     * @return list<string>
     */
    public function chaves(): array
    {
        return array_keys(self::WIDGETS);
    }

    /**
     * @param array<string,mixed> $input
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    public function montarFiltros(array $input, array $user = []): array
    {
        $filtro = DashboardFiltro::deInput($input, $this->db);
        return [
            'filtro' => [
                'ano_letivo_id' => $filtro->anoLetivoId,
                'ano' => $filtro->anoCivil,
                'bimestre' => $filtro->bimestre,
                'curso_id' => $filtro->cursoId,
                'serie_id' => $filtro->serieId,
                'turma_id' => $filtro->turmaId,
                'turno' => $filtro->turno,
            ],
            'anos' => DashboardFiltro::listarAnosLetivos($this->db),
            'cursos' => $this->consulta->cursos(),
            'series' => $this->consulta->series($filtro->cursoId > 0 ? $filtro->cursoId : null),
            'turmas' => $this->consulta->turmas($filtro),
            'turnos' => [
                'manha' => 'Manhã',
                'tarde' => 'Tarde',
                'noite' => 'Noite',
                'integral' => 'Integral',
            ],
            'widgets' => $this->widgetsVisiveis($user),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    public function widget(string $chave, array $input, array $user = []): array
    {
        if (!isset(self::WIDGETS[$chave])) {
            return ['ok' => false, 'erro' => 'Widget desconhecido'];
        }
        if (!$this->podeVer($chave, $user)) {
            return ['ok' => true, 'disponivel' => false, 'motivo' => 'Sem permissão para este bloco.'];
        }

        $filtro = DashboardFiltro::deInput($input, $this->db);
        $cacheKey = $this->cacheKey($chave, $filtro);
        // Decisão 25: as linhas de risco da "Atenção pedagógica" seguem a permissão "Ver alunos em risco".
        $veRisco = $chave === 'atencao_pedagogica' && $this->podeVer('alunos_em_risco', $user);
        if ($chave === 'atencao_pedagogica' && \App\Core\PadraoEduca::ativo()) {
            $cacheKey .= $veRisco ? ':risco' : ':sem_risco';
        }
        $cached = self::pedeRecalculo($input) ? null : RedisCache::get($cacheKey);
        if ($cached !== null) {
            $decoded = json_decode($cached, true);
            if (is_array($decoded)) {
                $decoded['cache'] = true;
                return $decoded;
            }
        }

        try {
            $widget = $this->instanciar($chave);
            if ($widget instanceof AtencaoPedagogicaWidget) {
                $widget->comPermissaoDeRisco($veRisco);
            }
            $payload = $widget->montar($filtro);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'disponivel' => false,
                'motivo' => 'Não foi possível carregar este bloco agora.',
                'cache' => false,
            ];
        }

        $ttl = self::ttlDoBloco($chave, $this->fimDoAnoLetivo($filtro->anoLetivoId), $filtro->hoje);
        RedisCache::set($cacheKey, json_encode($payload, JSON_UNESCAPED_UNICODE), $ttl);
        $payload['cache'] = false;
        return $payload;
    }

    /**
     * @param array<string,mixed> $user
     * @return list<string>
     */
    public function widgetsVisiveis(array $user): array
    {
        // Com montagem v2 salva no Layout do Sistema, só carrega o que está na montagem.
        $montados = null;
        if (\App\Dominio\Escola\Services\MontagemDashboardService::montagemV2Ativa('admin')) {
            $montados = array_fill_keys(
                \App\Dominio\Escola\Services\MontagemDashboardService::widgetsNoLayout(
                    \App\Dominio\Escola\Services\MontagemDashboardService::lerLayoutAdmin()
                ),
                true
            );
        }
        $out = [];
        foreach (array_keys(self::WIDGETS) as $chave) {
            if ($chave === 'diarios') {
                continue;
            }
            if ($montados !== null && !isset($montados[$chave])) {
                continue;
            }
            if ($this->podeVer($chave, $user)) {
                $out[] = $chave;
            }
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $user
     */
    private function podeVer(string $chave, array $user): bool
    {
        $perm = self::PERMISSOES[$chave] ?? 'dashboard';
        if ($chave === 'alunos_em_risco') {
            // Decisão 25 só com o padrão Educa; sem ele, Resultados Finais como era.
            $perm = \App\Modulos\Fechamento\Services\RiscoAcademicoService::permissao();
        }
        if ($perm === null || $perm === 'dashboard') {
            return true;
        }
        $permissions = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user);
        if (\App\Core\AdminPermissionMatrix::can($permissions, $perm, 'visualizar')) {
            return true;
        }
        if ($chave === 'calendario' && \App\Core\AdminPermissionMatrix::can($permissions, 'calendario_letivo', 'visualizar')) {
            return true;
        }
        if ($chave === 'frequencia_hoje' && \App\Core\AdminPermissionMatrix::can($permissions, 'presenca', 'visualizar')) {
            return true;
        }
        if ($chave === 'pendencias' && \App\Core\AdminPermissionMatrix::can($permissions, 'provas_online', 'visualizar')) {
            return true;
        }
        return false;
    }

    private function instanciar(string $chave): WidgetDashboard
    {
        $classe = self::WIDGETS[$chave];
        $precisaConsulta = in_array($chave, ['kpis', 'desempenho', 'evolucao', 'avaliacoes', 'calendario', 'matriculas'], true);
        if ($precisaConsulta) {
            return new $classe($this->consulta);
        }
        return new $classe();
    }

    /** "Atualizar dados" no painel: ignora o guardado e recalcula (o resultado novo volta a ser guardado). */
    public static function pedeRecalculo(array $input): bool
    {
        return (string) ($input['atualizar'] ?? '') === '1';
    }

    /** Tempo de cache do bloco: longo só para bloco do ano com o ano letivo já encerrado. */
    public static function ttlDoBloco(string $chave, ?string $fimAno, string $hoje): int
    {
        if ($fimAno === null || $fimAno === '' || $fimAno >= $hoje || !in_array($chave, self::BLOCOS_DO_ANO, true)) {
            return self::CACHE_TTL;
        }

        return self::CACHE_TTL_ANO_ENCERRADO;
    }

    /** data_fim do ano letivo (Y-m-d), ou null se não houver. */
    public function fimDoAnoLetivo(int $anoLetivoId): ?string
    {
        if ($anoLetivoId <= 0) {
            return null;
        }
        try {
            $row = $this->db->fetch('SELECT data_fim FROM ano_letivo WHERE id = :id', ['id' => $anoLetivoId]);
        } catch (\Throwable $e) {
            return null;
        }
        $fim = substr((string) ($row['data_fim'] ?? ''), 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? $fim : null;
    }

    private function cacheKey(string $chave, DashboardFiltro $filtro): string
    {
        $tenant = defined('TENANT_ID') ? (int) TENANT_ID : 0;
        return 'dash_gestao:' . $tenant . ':' . $chave . ':' . md5(json_encode([
            $filtro->anoLetivoId,
            $filtro->bimestre,
            $filtro->cursoId,
            $filtro->serieId,
            $filtro->turmaId,
            $filtro->turno,
            $filtro->hoje,
        ]));
    }
}

if (!class_exists('DashboardGestaoService', false) && class_exists(__NAMESPACE__ . '\\DashboardGestaoService', false)) {
    class_alias(__NAMESPACE__ . '\\DashboardGestaoService', 'DashboardGestaoService');
}
