<?php

namespace App\Modulos\VidaEscolar\Services;


use App\Modulos\ModelosDocumentos\Services\GeradorPdfFolhaService;
use App\Modulos\ModelosDocumentos\Services\HistoricoEscolarService;
use App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService;
use App\Modulos\ModelosDocumentos\Services\QuadroBoletimSantaMariaService;
use App\Core\Database;
/**
 * Emite PDFs da Vida Escolar no papel timbrado (Layout de documentos).
 */
class VidaEscolarPdfService
{
    public const CODIGO_BOLETIM = 'vida_escolar_boletim';
    public const CODIGO_DOSSIE = 'vida_escolar_dossie';
    public const CODIGO_PACOTE = 'vida_escolar_pacote';
    public const CODIGO_SED = 'vida_escolar_sed';
    public const CODIGO_HISTORICO = 'vida_escolar_historico';
    public const CODIGO_OFICIO = 'vida_escolar_oficio';

    private ModeloDocumentoService $modelos;
    private $db;
    private array $cacheModelosBoletim = [];

    /** @var array<string, float> */
    private array $recuperacoesColagQuadro = [];

    /** @var array<string, string> */
    private array $situacoesColagQuadro = [];

    /** @var array<string, float> */
    private array $resultadosFinaisColagQuadro = [];

    private ?\App\Modulos\Boletim26Colag\Services\Boletim26ColagService $servicoColagQuadro = null;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->modelos = new ModeloDocumentoService($this->db);
    }

    /**
     * @param array<string,mixed> $prontuario
     * @param array<string,mixed>|null $config
     */
    public function emitirBoletim(array $prontuario, array $periodos, ?array $config, string $filename, int $modeloDocumentoId = 0, bool $previa = false): void
    {
        $out = $this->htmlBoletim($prontuario, $periodos, $config, $modeloDocumentoId);
        $aluno = is_array($prontuario['aluno'] ?? null) ? $prontuario['aluno'] : [];
        $this->enviarPdf($out['html'], $filename, $out['modelo'], $previa ? 0 : (int) ($aluno['id'] ?? 0), 'Boletim Escolar', $config, $previa);
    }

    /**
     * HTML do boletim: prioriza o quadro do boletim criado (assistente);
     * só usa o Quadro SM genérico se não houver layout próprio.
     *
     * @param array<string,mixed> $prontuario
     * @param array<int,string> $periodos
     * @param array<string,mixed>|null $config
     * @return array{html:string,modelo:array<string,mixed>}
     */
    public function htmlBoletim(array $prontuario, array $periodos, ?array $config, int $modeloDocumentoId = 0): array
    {
        $modelo = $this->resolverModeloBoletim($prontuario, $modeloDocumentoId);
        if ($modelo !== null) {
            $prontuario = $this->aplicarQuadroImpressaoSeHouver($prontuario);
            $vars = $this->varsDoProntuario($prontuario, $periodos, 'Boletim Escolar');
            $vars = $this->modelos->aplicarFonteBoletimDoModelo(
                $modelo, $vars, (int) ($prontuario['aluno']['id'] ?? 0), (int) ($this->turmaDoBoletim($prontuario)['id'] ?? 0),
                (int) ($prontuario['quadro']['ficha']['ano_letivo'] ?? $prontuario['matricula']['ano_letivo'] ?? 0)
            );
            if (\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
                $quadroDetalhe = is_array($prontuario['quadro'] ?? null) ? $prontuario['quadro'] : [];
                $htmlDetalhe = $this->prepararQuadroHtmlParaPdf($this->quadroHtml($quadroDetalhe, $periodos));
                $vars['quadro_notas_html'] = $htmlDetalhe;
                $vars['boletim_html'] = $htmlDetalhe;
                for ($bimestrePdf = 1; $bimestrePdf <= 4; $bimestrePdf++) {
                    $vars['quadro_notas_b' . $bimestrePdf . '_html'] = $htmlDetalhe;
                }
                $modelo = $this->forcarQuadroVivoNoModelo($modelo);
            }
            return ['html' => $this->modelos->renderHtml($modelo, $vars, ModeloDocumentoService::estiloDoModelo($modelo), $config), 'modelo' => $modelo];
        }
        $codigo = self::CODIGO_BOLETIM;
        $prontuario = $this->aplicarQuadroImpressaoSeHouver($prontuario);
        $temQuadroCriado = !empty($prontuario['_quadro_sm_html'])
            && is_string($prontuario['_quadro_sm_html'])
            && stripos($prontuario['_quadro_sm_html'], '<table') !== false;
        if (!$temQuadroCriado && $this->escolaUsaBoletimSantaMaria()) {
            $prontuario = $this->aplicarQuadroSantaMariaSeHouver($prontuario);
            $sm = $this->modelos->findByCodigo(QuadroBoletimSantaMariaService::CODIGO_MODELO);
            if ($sm) {
                $codigo = QuadroBoletimSantaMariaService::CODIGO_MODELO;
            }
        }
        return $this->htmlProntuario($codigo, 'Boletim Escolar', $prontuario, $periodos, $config);
    }

    /**
     * Um PDF com um boletim da Vida Escolar por aluno (quebra de página).
     *
     * @param list<array<string,mixed>> $prontuarios
     * @param array<int,string> $periodos
     * @param array<string,mixed>|null $config
     */
    public function emitirBoletinsLote(array $prontuarios, array $periodos, ?array $config, string $filename): void
    {
        if ($prontuarios === []) {
            throw new \RuntimeException('Nenhum boletim da Vida Escolar para emitir.');
        }
        if (count($prontuarios) > 80) {
            throw new \RuntimeException('O lote tem mais de 80 boletins. Filtre por turma e tente de novo.');
        }
        @set_time_limit(180);
        $this->garantirModelos();
        $css = '';
        $corpos = [];
        $modelo = null;
        foreach ($prontuarios as $prontuario) {
            $out = $this->htmlBoletim($prontuario, $periodos, $config);
            if ($modelo === null) {
                $modelo = $out['modelo'];
            }
            if ($css === '') {
                $css = $this->extrairCssHtml($out['html']);
            }
            $corpos[] = $this->extrairCorpoHtml($out['html']);
        }
        if ($modelo === null) {
            throw new \RuntimeException('Modelo de boletim indisponível. Cadastre-o em Layout de documentos.');
        }
        $ultimo = count($corpos) - 1;
        $partes = [];
        foreach ($corpos as $i => $corpo) {
            $quebra = $i < $ultimo ? 'page-break-after:always;break-after:page;' : '';
            $partes[] = '<div class="boletim-lote" style="' . $quebra . '">' . $corpo . '</div>';
        }
        $html = '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><style>'
            . $css
            . "\n.page-break{page-break-after:always;break-after:page;}"
            . '</style></head><body>'
            . implode('', $partes)
            . '</body></html>';
        $this->enviarPdf($html, $filename, $modelo);
    }

    /** @return array<string,mixed>|null */
    private function resolverModeloBoletim(array $prontuario, int $modeloId): ?array
    {
        if ($modeloId > 0) {
            if (isset($this->cacheModelosBoletim[$modeloId])) return $this->cacheModelosBoletim[$modeloId];
            $modelo = $this->modelos->findById($modeloId);
            if (!$modelo || empty($modelo['ativo']) || !ModeloDocumentoService::modeloEhBoletim($modelo)) {
                throw new \RuntimeException('O modelo de boletim escolhido não está disponível nesta escola.');
            }
            return $this->cacheModelosBoletim[$modeloId] = $modelo;
        }
        $turma = $this->turmaDoBoletim($prontuario);
        // Decisão 30: a mesma escolha do PDF dos Resultados finais (etapa, depois Layouts → Boletim).
        $codigo = $this->modelos->codigoDoBoletim((int) ($turma['curso_novo_id'] ?? 0), (int) ($turma['serie_id'] ?? 0));
        return $codigo ? $this->modelos->findByCodigo($codigo) : null;
    }

    /** @return array<string,mixed> */
    private function turmaDoBoletim(array $prontuario): array
    {
        $turmaId = (int) ($prontuario['quadro']['ficha']['turma_id'] ?? 0);
        if ($turmaId <= 0) {
            $turmaId = $this->turmaRegularDoAno(
                (int) ($prontuario['aluno']['id'] ?? 0),
                (int) ($prontuario['quadro']['ficha']['ano_letivo'] ?? $prontuario['matricula']['ano_letivo'] ?? 0)
            );
        }
        if ($turmaId <= 0) {
            $turmaId = (int) ($prontuario['matricula']['turma_id'] ?? $prontuario['aluno']['turma_id'] ?? 0);
        }
        if ($turmaId > 0) {
            return $this->db->fetch(
                "SELECT t.id, t.nome, t.serie, t.curso_novo_id, t.serie_id,
                        COALESCE(c.tipo, 'regular') AS curso_tipo
                 FROM turmas t
                 LEFT JOIN curso c ON c.id = t.curso_novo_id
                 WHERE t.id = :id
                 LIMIT 1",
                ['id' => $turmaId]
            ) ?: [];
        }
        return $this->db->fetch(
            "SELECT t.id, t.nome, t.serie, t.curso_novo_id, t.serie_id,
                    COALESCE(c.tipo, 'regular') AS curso_tipo
             FROM alunos a
             INNER JOIN turmas t ON t.id = a.turma_id
             LEFT JOIN curso c ON c.id = t.curso_novo_id
             WHERE a.id = :id
             LIMIT 1",
            ['id' => (int) ($prontuario['aluno']['id'] ?? 0)]
        ) ?: [];
    }

    /**
     * O cabeçalho do PDF segue a turma da ficha baixada.
     * No boletim oficial, turma de itinerário (curso extra) não substitui a turma regular do ano.
     *
     * @param array<string,string> $vars
     * @param array<string,mixed> $prontuario
     */
    private function aplicarTurmaDaFicha(array &$vars, array $prontuario): void
    {
        $ficha = is_array($prontuario['quadro']['ficha'] ?? null) ? $prontuario['quadro']['ficha'] : [];
        if ((int) ($ficha['id'] ?? 0) <= 0) {
            return;
        }
        $turma = $this->turmaDoBoletim($prontuario);
        $cursoTipo = strtolower(trim((string) ($turma['curso_tipo'] ?? 'regular')));
        $fichaEhOficial = $this->fichaEhBoletimOficial($prontuario, (int) ($ficha['id'] ?? 0));
        if ($fichaEhOficial && $cursoTipo === 'extra') {
            $regularId = $this->turmaRegularDoAno(
                (int) ($prontuario['aluno']['id'] ?? $ficha['aluno_id'] ?? 0),
                (int) ($ficha['ano_letivo'] ?? 0)
            );
            if ($regularId > 0 && $regularId !== (int) ($turma['id'] ?? 0)) {
                $regular = $this->db->fetch(
                    "SELECT t.id, t.nome, t.serie, t.curso_novo_id, t.serie_id,
                            COALESCE(c.tipo, 'regular') AS curso_tipo
                     FROM turmas t
                     LEFT JOIN curso c ON c.id = t.curso_novo_id
                     WHERE t.id = :id
                     LIMIT 1",
                    ['id' => $regularId]
                );
                if (is_array($regular) && trim((string) ($regular['nome'] ?? '')) !== '') {
                    $turma = $regular;
                }
            }
        }
        $nome = trim((string) ($turma['nome'] ?? ''));
        if ($nome === '') {
            return;
        }
        $serie = trim((string) ($turma['serie'] ?? ''));
        $vars['turma_nome'] = htmlspecialchars($nome, ENT_QUOTES, 'UTF-8');
        $vars['turma_frase'] = ' na turma <span class="destaque">' . $vars['turma_nome'] . '</span>'
            . ($serie !== '' ? ' (' . htmlspecialchars($serie, ENT_QUOTES, 'UTF-8') . ')' : '');
        if ($serie !== '') {
            $vars['serie'] = htmlspecialchars($serie, ENT_QUOTES, 'UTF-8');
            $vars['organizacao'] = $vars['serie'];
        }
    }

    /**
     * @param array<string,mixed> $prontuario
     */
    private function fichaEhBoletimOficial(array $prontuario, int $fichaId): bool
    {
        foreach ((array) ($prontuario['fichas'] ?? []) as $fichaLista) {
            if (!is_array($fichaLista) || (int) ($fichaLista['id'] ?? 0) !== $fichaId) {
                continue;
            }
            $curso = strtolower(trim((string) ($fichaLista['curso_tipo'] ?? 'regular')));
            $finalidade = strtolower(trim((string) ($fichaLista['boletim_finalidade'] ?? 'oficial')));
            $rotulo = mb_strtolower((string) ($fichaLista['aba_rotulo'] ?? '') . ' ' . (string) ($fichaLista['turma_nome'] ?? ''), 'UTF-8');
            if ($curso === 'extra' || $finalidade === 'complementar' || strpos($rotulo, 'itiner') !== false) {
                return false;
            }
            return true;
        }
        return true;
    }

    private function turmaRegularDoAno(int $alunoId, int $ano): int
    {
        if ($alunoId <= 0) {
            return 0;
        }
        try {
            $temCurso = $this->db->fetch("SHOW TABLES LIKE 'curso'");
        } catch (\Throwable $e) {
            $temCurso = false;
        }
        $joinCurso = $temCurso
            ? "LEFT JOIN curso c ON c.id = t.curso_novo_id"
            : '';
        $filtroRegular = $temCurso
            ? "AND COALESCE(c.tipo, 'regular') <> 'extra'"
            : '';
        $sql = "SELECT m.turma_id
                FROM matricula m
                INNER JOIN turmas t ON t.id = m.turma_id
                {$joinCurso}
                LEFT JOIN ano_letivo al ON al.id = m.ano_letivo_id
                WHERE m.aluno_id = :aid
                  {$filtroRegular}";
        $params = ['aid' => $alunoId];
        if ($ano > 0) {
            $sql .= ' AND al.ano = :ano';
            $params['ano'] = $ano;
        }
        $sql .= " ORDER BY (m.status = 'ativa') DESC, m.data_entrada DESC, m.id DESC LIMIT 1";
        try {
            $row = $this->db->fetch($sql, $params);
        } catch (\Throwable $e) {
            return 0;
        }
        return (int) ($row['turma_id'] ?? 0);
    }

    private function extrairCssHtml(string $html): string
    {
        if (preg_match('/<style[^>]*>(.*?)<\/style>/is', $html, $m)) {
            return (string) $m[1];
        }
        return '';
    }

    private function extrairCorpoHtml(string $html): string
    {
        if (preg_match('/<body[^>]*>(.*)<\/body>/is', $html, $m)) {
            return (string) $m[1];
        }
        return $html;
    }

    /**
     * @param array<string,mixed> $prontuario
     * @param array<string,mixed>|null $config
     */
    public function emitirDossie(array $prontuario, array $periodos, ?array $config, string $filename): void
    {
        $this->emitir(self::CODIGO_DOSSIE, 'Dossiê do aluno', $prontuario, $periodos, $config, $filename);
    }

    /**
     * @param array<string,mixed> $prontuario
     * @param array<string,mixed>|null $config
     */
    public function emitirPacote(array $prontuario, array $periodos, ?array $config, string $filename): void
    {
        $this->emitir(self::CODIGO_PACOTE, 'Pacote de transferência', $prontuario, $periodos, $config, $filename);
    }

    /**
     * @param array<string,mixed> $prontuario
     * @param array<string,mixed>|null $config
     */
    public function emitirSed(array $prontuario, array $periodos, ?array $config, string $filename): void
    {
        $this->emitir(self::CODIGO_SED, 'Planilha SED', $prontuario, $periodos, $config, $filename);
    }

    /**
     * @param array<string,mixed> $oficio
     * @param array<string,mixed>|null $config
     */
    public function emitirOficio(array $oficio, ?array $config, string $filename): void
    {
        $this->garantirModelos();
        $modelo = $this->modelos->findByCodigo(self::CODIGO_OFICIO);
        if (!$modelo) {
            throw new \RuntimeException('Modelo vida_escolar_oficio indisponível. Cadastre-o em Layout de documentos.');
        }
        $html = $this->modelos->renderHtml($modelo, $this->varsDoOficio($oficio), 'auto', $config);
        $this->enviarPdf($html, $filename, $modelo, (int) ($oficio['aluno_id'] ?? 0), 'Ofício', $config);
    }

    /**
     * @param array<string,mixed> $dadosPdf
     * @param array<string,mixed>|null $config
     */
    public function emitirHistorico(array $dadosPdf, ?array $config, string $filename): void
    {
        $html = $this->htmlHistorico($dadosPdf, $config);
        $modelo = $this->modelos->findByCodigo(self::CODIGO_HISTORICO);
        if (!$modelo) {
            throw new \RuntimeException('Modelo vida_escolar_historico indisponível. Cadastre-o em Layout de documentos.');
        }
        $aluno = is_array($dadosPdf['aluno'] ?? null) ? $dadosPdf['aluno'] : [];
        $doc = is_array($dadosPdf['documento'] ?? null) ? $dadosPdf['documento'] : [];
        $titulo = (string) ($doc['finalidade'] ?? '') === 'Transferencia'
            ? 'Histórico para transferência'
            : 'Histórico escolar';
        $alunoId = (int) ($aluno['id'] ?? $doc['aluno_id'] ?? 0);
        $this->enviarPdf($html, $filename, $modelo, $alunoId, $titulo, $config);
    }

    /**
     * HTML do histórico, sem enviar o PDF. Usado na impressão em lote.
     *
     * @param array<string,mixed> $dadosPdf
     * @param array<string,mixed>|null $config
     */
    public function htmlHistorico(array $dadosPdf, ?array $config): string
    {
        $unidade = is_array($dadosPdf['unidade'] ?? null) ? $dadosPdf['unidade'] : [];
        $logo = '';
        try {
            $logo = $this->modelos->logoHtmlInstitucional($unidade, $config);
        } catch (\Throwable $e) {
            $logo = '';
        }
        $tabela = GradeHistoricoOficial::html($dadosPdf, $logo);
        $tabela = \App\Modulos\ModelosDocumentos\Services\GiradorTextoVerticalDocumento::aplicar($tabela);
        $peloLayout = $this->htmlHistoricoPeloLayout($dadosPdf, $tabela, $logo, $config);
        if ($peloLayout !== null) {
            return $peloLayout;
        }
        $cssPath = dirname(__DIR__, 4) . '/public/static/css/folha-oficial.css';
        $css = is_file($cssPath) ? (string) file_get_contents($cssPath) : '';
        $doc = is_array($dadosPdf['documento'] ?? null) ? $dadosPdf['documento'] : [];
        $titulo = (string) ($doc['finalidade'] ?? '') === 'Transferencia'
            ? 'Histórico escolar para transferência'
            : 'Histórico escolar';

        return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>'
            . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8')
            . '</title><style>@page { size: A4 portrait; margin: 6mm; }'
            . 'body{margin:0;font-family:DejaVu Sans,sans-serif;}'
            . $css
            . '</style></head><body>' . $tabela . '</body></html>';
    }

    /**
     * Usa o layout salvo quando ele reserva o bloco do histórico.
     * Sem esse bloco, permanece a grade oficial.
     *
     * @param array<string,mixed> $dadosPdf
     */
    private function htmlHistoricoPeloLayout(array $dadosPdf, string $tabela, string $logo, ?array $config): ?string
    {
        try {
            $codigo = 'resultado_historico';
            $academico = new \App\Modulos\Fechamento\Models\ResultadoAcademico();
            $codigoSalvo = $academico->getLayoutCodigo('historico');
            if ($codigoSalvo !== '') {
                $codigo = $codigoSalvo;
            }
            $modelo = $this->modelos->findByCodigo($codigo);
            if (!is_array($modelo) || !$this->modelos->modeloTemEstruturaVisual($modelo)) {
                return null;
            }
            $bruto = (string) ($modelo['estrutura_json'] ?? '');
            if (!str_contains($bruto, 'historico_html') && !str_contains($bruto, '"historico"')) {
                return null;
            }
            $aluno = is_array($dadosPdf['aluno'] ?? null) ? $dadosPdf['aluno'] : [];
            $unidade = is_array($dadosPdf['unidade'] ?? null) ? $dadosPdf['unidade'] : [];
            $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $vars = [
                'historico_html' => $tabela,
                'logo_html' => $logo,
                'aluno_nome' => $esc($aluno['nome'] ?? ''),
                'aluno_ra' => $esc($aluno['ra'] ?? $aluno['codigo_aluno'] ?? ''),
                'aluno_rg' => $esc($aluno['rg'] ?? ''),
                'aluno_cpf' => $esc($aluno['cpf'] ?? ''),
                'aluno_data_nasc' => $esc($aluno['data_nasc'] ?? ''),
                'aluno_naturalidade' => $esc($aluno['naturalidade'] ?? ''),
                'aluno_nacionalidade' => $esc($aluno['nacionalidade'] ?? ''),
                'escola_nome' => $esc($unidade['razao_social'] ?? $unidade['nome'] ?? ''),
                'escola_endereco' => $esc($unidade['endereco_completo'] ?? $unidade['endereco'] ?? ''),
                'escola_docs' => $esc(trim(implode(' | ', array_filter([
                    !empty($unidade['cnpj']) ? 'CNPJ ' . $unidade['cnpj'] : '',
                    !empty($unidade['inep']) ? 'Código INEP ' . $unidade['inep'] : '',
                ])))),
                'ano_letivo' => $esc($dadosPdf['ano_letivo'] ?? $aluno['ano_letivo'] ?? ''),
                'serie' => $esc($dadosPdf['serie'] ?? $aluno['serie'] ?? ''),
                'etapa' => $esc($dadosPdf['etapa'] ?? ''),
                'turma_nome' => $esc($dadosPdf['turma_nome'] ?? ''),
            ];

            return $this->modelos->renderHtml($modelo, $vars, ModeloDocumentoService::estiloDoModelo($modelo), $config);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param array<string,mixed> $modelo
     */
    public function gerarPdfBinario(string $html, array $modelo): string
    {
        $autoload = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4)) . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $chroot = defined('BASE_PATH') ? (BASE_PATH . '/storage') : null;
        if (is_string($chroot) && is_dir($chroot)) {
            $options->setChroot($chroot);
        }
        $pdfFolha = (new GeradorPdfFolhaService())->gerarSeFolhaOficial($html);
        if (is_string($pdfFolha)) {
            return $pdfFolha;
        }
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $this->modelos->aplicarPapelDompdf($dompdf, $modelo);
        $dompdf->render();
        return (string) $dompdf->output();
    }

    /**
     * @param array<string,mixed> $prontuario
     * @param array<int,string> $periodos
     * @param array<string,mixed>|null $config
     * @return array{html:string,modelo:array<string,mixed>}
     */
    public function htmlProntuario(
        string $codigo,
        string $titulo,
        array $prontuario,
        array $periodos,
        ?array $config
    ): array {
        $this->garantirModelos();
        $modelo = $this->modelos->findByCodigo($codigo);
        if (!$modelo) {
            throw new \RuntimeException('Modelo ' . $codigo . ' indisponível. Cadastre-o em Layout de documentos.');
        }
        $vars = $this->varsDoProntuario($prontuario, $periodos, $titulo);
        // Decisão 30: o campo "Situação no período", também no modelo padrão.
        $vars = $this->modelos->aplicarSituacaoNoPeriodo(
            $modelo,
            $vars,
            (int) ($prontuario['aluno']['id'] ?? 0),
            (int) ($this->turmaDoBoletim($prontuario)['id'] ?? 0),
            (int) ($prontuario['quadro']['ficha']['ano_letivo'] ?? $prontuario['matricula']['ano_letivo'] ?? 0)
        );
        return [
            'html' => $this->modelos->renderHtml(
                $modelo,
                $vars,
                ModeloDocumentoService::estiloDoModelo($modelo),
                $config
            ),
            'modelo' => $modelo,
        ];
    }

    /**
     * @param array<string,mixed> $prontuario
     * @param array<int,string> $periodos
     * @param array<string,mixed>|null $config
     */
    private function emitir(
        string $codigo,
        string $titulo,
        array $prontuario,
        array $periodos,
        ?array $config,
        string $filename
    ): void {
        $out = $this->htmlProntuario($codigo, $titulo, $prontuario, $periodos, $config);
        $aluno = is_array($prontuario['aluno'] ?? null) ? $prontuario['aluno'] : [];
        $this->enviarPdf($out['html'], $filename, $out['modelo'], (int) ($aluno['id'] ?? 0), $titulo, $config);
    }

    /**
     * @param array<string,mixed> $prontuario
     * @param array<int,string> $periodos
     * @return array<string,string>
     */
    private function varsDoProntuario(array $prontuario, array $periodos, string $titulo): array
    {
        $aluno = is_array($prontuario['aluno'] ?? null) ? $prontuario['aluno'] : [];
        $unidade = is_array($prontuario['unidade'] ?? null) ? $prontuario['unidade'] : [];
        $matricula = is_array($prontuario['matricula'] ?? null) ? $prontuario['matricula'] : [];
        $capa = is_array($prontuario['capa'] ?? null) ? $prontuario['capa'] : [];
        $quadro = is_array($prontuario['quadro'] ?? null) ? $prontuario['quadro'] : [];
        $ficha = is_array($quadro['ficha'] ?? null) ? $quadro['ficha'] : [];
        $planilha = is_array($prontuario['planilha_sed'] ?? null) ? $prontuario['planilha_sed'] : [];
        $viewData = [
            'tipo' => 'transferencia',
            'titulo' => $titulo,
            'dados' => [
                'aluno' => $aluno,
                'unidade' => $unidade,
                'matricula' => $matricula,
            ],
            'numero' => 0,
            'ano' => (int) ($ficha['ano_letivo'] ?? date('Y')),
            'gerado_em' => date('d/m/Y'),
            'cidade_data' => $this->cidadeData($unidade),
        ];
        $vars = $this->modelos->varsFromDeclaracao($viewData);
        $vars['titulo'] = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        $vars['doc_rotulo'] = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        $vars['situacao_matricula'] = htmlspecialchars((string) ($capa['situacao'] ?? $vars['situacao_matricula'] ?? ''), ENT_QUOTES, 'UTF-8');
        $vars['situacao_final'] = $vars['situacao_matricula'];
        $freqRaw = $ficha['frequencia_percentual'] ?? $capa['frequencia_percentual'] ?? '';
        if ($freqRaw !== '' && $freqRaw !== null && is_numeric($freqRaw)) {
            $vars['frequencia_percentual'] = htmlspecialchars(
                number_format((float) $freqRaw, 1, ',', '.') . '%',
                ENT_QUOTES,
                'UTF-8'
            );
        } elseif (trim((string) ($vars['frequencia_percentual'] ?? '')) === '') {
            $vars['frequencia_percentual'] = '—';
        }
        $vars['identidade_html'] = $this->tabelaChaveValor($planilha);
        $vars['trajetoria_html'] = $this->trajetoriaHtml(is_array($prontuario['trajetoria']['anos'] ?? null) ? $prontuario['trajetoria']['anos'] : []);
        if (!empty($prontuario['_quadro_sm_html']) && is_string($prontuario['_quadro_sm_html'])) {
            $vars['quadro_notas_html'] = $this->prepararQuadroHtmlParaPdf($prontuario['_quadro_sm_html']);
        } else {
            $vars['quadro_notas_html'] = $this->prepararQuadroHtmlParaPdf($this->quadroHtml($quadro, $periodos));
        }
        $vars['documentos_html'] = $this->checklistHtml(is_array($prontuario['docs_checklist']['itens'] ?? null) ? $prontuario['docs_checklist']['itens'] : []);
        $vars['sed_html'] = $this->sedHtml(
            is_array($prontuario['sed']['itens'] ?? null) ? $prontuario['sed']['itens'] : [],
            is_array($prontuario['inep'] ?? null) ? $prontuario['inep'] : []
        );
        $vars['tabela_html'] = $vars['identidade_html'];
        $vars['historico_html'] = $vars['trajetoria_html'];
        $obsCoord = trim((string) ($prontuario['boletim_observacao'] ?? $prontuario['observacao_boletim'] ?? ''));
        if ($obsCoord === '' && is_array($prontuario['boletim_observacao'] ?? null)) {
            $obsCoord = trim((string) ($prontuario['boletim_observacao']['conteudo'] ?? ''));
        }
        if ($obsCoord === '') {
            $alunoIdObs = (int) ($aluno['id'] ?? 0);
            if ($alunoIdObs > 0) {
                try {
                    if (!class_exists('BoletimConfig', false)) {
                    }
                    $rowObs = (new \App\Models\System\BoletimConfig())->getObservacaoCoordenacao($alunoIdObs);
                    $obsCoord = is_array($rowObs) ? trim((string) ($rowObs['conteudo'] ?? '')) : '';
                } catch (\Throwable $e) {
                    $obsCoord = '';
                }
            }
        }
        $vars['observacoes'] = $obsCoord !== ''
            ? htmlspecialchars($obsCoord, ENT_QUOTES, 'UTF-8')
            : htmlspecialchars(
                'Ficha do ano: ' . (string) ($capa['status_ficha_label'] ?? $ficha['status'] ?? 'sem ficha')
                . ' · Documentos: ' . (string) ($capa['docs_txt'] ?? '—')
                . ' · SED: ' . (string) ($capa['sed_txt'] ?? '—'),
                ENT_QUOTES,
                'UTF-8'
            );
        $this->aplicarTurmaDaFicha($vars, $prontuario);
        return $vars;
    }

    /**
     * @param list<array{campo?:string,valor?:string}> $linhas
     */
    private function tabelaChaveValor(array $linhas): string
    {
        if ($linhas === []) {
            return '<p>Sem dados de identidade.</p>';
        }
        $html = '<table class="dados">';
        foreach ($linhas as $linha) {
            $html .= '<tr><td class="label">' . $this->esc($linha['campo'] ?? '') . '</td><td>'
                . $this->esc($linha['valor'] ?? '—') . '</td></tr>';
        }
        return $html . '</table>';
    }

    /**
     * @param list<array<string,mixed>> $anos
     */
    private function trajetoriaHtml(array $anos): string
    {
        $html = '<table class="dados"><tr><td class="label">Ano</td><td class="label">Série</td>'
            . '<td class="label">Escola</td><td class="label">Origem</td><td class="label">Resultado</td></tr>';
        if ($anos === []) {
            return $html . '<tr><td colspan="5">Sem anos de escolarização registrados.</td></tr></table>';
        }
        foreach ($anos as $ano) {
            $html .= '<tr><td>' . $this->esc($ano['ano_letivo'] ?? '') . '</td>'
                . '<td>' . $this->esc($ano['serie_ano'] ?? '') . '</td>'
                . '<td>' . $this->esc($ano['escola_nome'] ?? '—') . '</td>'
                . '<td>' . $this->esc($ano['origem'] ?? '') . '</td>'
                . '<td>' . $this->esc($ano['resultado'] ?? '—') . '</td></tr>';
        }
        return $html . '</table>';
    }

    private function escolaUsaBoletimSantaMaria(): bool
    {
        try {
            $codigo = (new \App\Models\Education\ResultadoAcademico())->getLayoutCodigo('boletim');
            return QuadroBoletimSantaMariaService::codigoEhSantaMaria((string) $codigo);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Injeta o HTML do boletim criado (mesmo do detalhe) no PDF.
     *
     * @param array<string,mixed> $prontuario
     * @return array<string,mixed>
     */
    private function aplicarQuadroImpressaoSeHouver(array $prontuario): array
    {
        if (!empty($prontuario['_quadro_sm_html']) && is_string($prontuario['_quadro_sm_html'])) {
            return $prontuario;
        }
        $impressao = trim((string) ($prontuario['quadro_impressao_html'] ?? ''));
        if ($impressao !== '' && stripos($impressao, '<table') !== false) {
            $prontuario['_quadro_sm_html'] = $impressao;
        }
        return $prontuario;
    }

    /**
     * O modelo salvo pode trazer a tabela congelada do demonstrativo.
     * Na emissão, o bloco de notas passa a usar o quadro vivo do detalhe.
     *
     * @param array<string, mixed>|null $modelo
     * @return array<string, mixed>|null
     */
    private function forcarQuadroVivoNoModelo(?array $modelo): ?array
    {
        if ($modelo === null) {
            return null;
        }
        $raw = trim((string) ($modelo['estrutura_json'] ?? ''));
        if ($raw === '') {
            return $modelo;
        }
        $estrutura = json_decode($raw, true);
        if (!is_array($estrutura)) {
            return $modelo;
        }
        $this->trocarHtmlDosBlocosDeNotas($estrutura);
        $json = json_encode($estrutura, JSON_UNESCAPED_UNICODE);
        if (!is_string($json) || $json === '') {
            return $modelo;
        }
        $modelo['estrutura_json'] = $json;

        return $modelo;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function trocarHtmlDosBlocosDeNotas(array &$node): void
    {
        $tipo = strtolower((string) ($node['type'] ?? $node['tipo'] ?? ''));
        $props = is_array($node['props'] ?? null) ? $node['props'] : null;
        $html = is_array($props) ? (string) ($props['html'] ?? '') : '';
        $ehBlocoNotas = in_array($tipo, ['tabela_notas', 'demonstrativo_notas', 'boletim'], true);
        $htmlTemQuadro = $html !== '' && (
            str_contains($html, 'boletim_celula_')
            || str_contains($html, 'quadro_notas')
            || str_contains($html, 'boletim-quadro')
            || str_contains($html, 'quadro-notas')
        );
        if ($ehBlocoNotas || $htmlTemQuadro) {
            if (!is_array($props)) {
                $props = [];
            }
            $props['html'] = '<div class="quadro-notas-wrap">{{quadro_notas_html}}</div>';
            $props['bimestre'] = 0;
            $node['props'] = $props;
        }
        foreach (array_keys($node) as $chave) {
            if (is_array($node[$chave])) {
                $this->trocarHtmlDosBlocosDeNotas($node[$chave]);
            }
        }
    }

    private function prepararQuadroHtmlParaPdf(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        // Remove a escala "Valor 10" / "Valor 10,0" do partial web.
        $html = (string) preg_replace(
            '/<div\b[^>]*>\s*Valor\s*10(?:[.,]0+)?\s*<\/div>/iu',
            '',
            $html
        );
        $html = (string) preg_replace(
            '/\bValor\s*10(?:[.,]0+)?\b/iu',
            '',
            $html
        );

        $css = '<style type="text/css">'
            . '.quadro-notas-wrap .ve-quadro-pdf th,'
            . '.quadro-notas-wrap .ve-quadro-pdf .boletim-quadro-th,'
            . '.quadro-notas-wrap .ve-quadro-pdf .boletim-quadro-th-sub{'
            . 'background:#9ca3af !important;color:#111 !important;'
            . 'border-color:#6b7280 !important;}'
            . '.quadro-notas-wrap .ve-quadro-pdf th[colspan]{background:#6b7280 !important;color:#fff !important;}'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas{width:100% !important;border-collapse:collapse;font-size:8pt !important;table-layout:fixed !important;}'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas th,'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas td{'
            . 'padding:3px 4px !important;border:1px solid #6b7280 !important;line-height:1.25 !important;'
            . 'vertical-align:middle !important;font-size:8pt !important;}'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas th.comp,'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas td.comp{'
            . 'width:34% !important;min-width:34% !important;text-align:left !important;'
            . 'white-space:nowrap !important;font-weight:600 !important;word-break:normal !important;}'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas td.num,'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas th{'
            . 'text-align:center !important;white-space:nowrap !important;}'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas th.comp{text-align:left !important;}'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas th.situacao,'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas td.situacao{white-space:nowrap !important;}'
            . '.quadro-notas-wrap .ve-quadro-pdf table.quadro-notas th.resultado{white-space:normal !important;}'
            . '</style>';

        return $css . '<div class="ve-quadro-pdf">' . $html . '</div>';
    }

    /**
     * Fallback: Quadro SM genérico só quando não há layout do assistente.
     *
     * @param array<string,mixed> $prontuario
     * @return array<string,mixed>
     */
    private function aplicarQuadroSantaMariaSeHouver(array $prontuario): array
    {
        if (!empty($prontuario['_quadro_sm_html'])) {
            return $prontuario;
        }
        $aluno = is_array($prontuario['aluno'] ?? null) ? $prontuario['aluno'] : [];
        $ficha = is_array($prontuario['quadro']['ficha'] ?? null) ? $prontuario['quadro']['ficha'] : [];
        $capa = is_array($prontuario['capa'] ?? null) ? $prontuario['capa'] : [];
        $alunoId = (int) ($aluno['id'] ?? 0);
        $ano = (int) ($ficha['ano_letivo'] ?? $capa['ano_letivo'] ?? $aluno['turma_ano_letivo'] ?? 0);
        if ($alunoId <= 0 || $ano < 2000) {
            return $prontuario;
        }
        try {
            $quadro = (new QuadroBoletimSantaMariaService($this->db))->montarHtml($alunoId, $ano);
            if ((int) ($quadro['linhas'] ?? 0) > 0 && trim((string) ($quadro['html'] ?? '')) !== '') {
                $prontuario['_quadro_sm_html'] = (string) $quadro['html'];
            }
        } catch (\Throwable $e) {
            // mantém quadro padrão da vida escolar
        }
        return $prontuario;
    }

    /**
     * @param array<string,mixed> $quadro
     * @param array<int,string> $periodos
     */
    private function quadroHtml(array $quadro, array $periodos): string
    {
        $grid = is_array($quadro['grid'] ?? null) ? $quadro['grid'] : [];
        $anoQuadro = (int) ($quadro['ficha']['ano_letivo'] ?? 0);
        $infoQuadro = $anoQuadro > 0 ? \App\Core\PeriodoLetivo::doAno($anoQuadro) : null;
        $rotulosAno = is_array($infoQuadro['rotulos'] ?? null) ? $infoQuadro['rotulos'] : $periodos;
        $cols = [];
        $rotulos = [];
        foreach ($rotulosAno as $numPeriodo => $rotuloPeriodo) {
            $nPeriodo = (int) $numPeriodo;
            if ($nPeriodo < 1) {
                continue;
            }
            $cols[] = $nPeriodo;
            $rotulos[] = (string) $rotuloPeriodo;
        }
        if ($cols === []) {
            $cols = [1, 2, 3, 4];
            $rotulos = [];
            foreach ($cols as $p) {
                $rotulos[] = (string) ($periodos[$p] ?? (string) $p);
            }
        }
        $resultadosColag = $this->resultadosColagDoQuadro($quadro);
        $fichaQuadro = is_array($quadro['ficha'] ?? null) ? $quadro['ficha'] : [];
        $alunoQuadroId = (int) ($fichaQuadro['aluno_id'] ?? 0);
        $anoQuadroFicha = (int) ($fichaQuadro['ano_letivo'] ?? $anoQuadro);
        $indiceItinerario = null;
        $faltasItinerario = [];
        if ($this->servicoColagQuadro !== null) {
            $indiceItinerario = $this->servicoColagQuadro->indiceComponentesItinerario(
                (int) ($fichaQuadro['turma_id'] ?? 0),
                $alunoQuadroId,
                $anoQuadroFicha
            );
            $faltasItinerario = $this->servicoColagQuadro->faltasItinerarioDaUltimaLeitura();
        }
        $linhas = [];
        foreach ($grid as $row) {
            if (!is_array($row)) {
                continue;
            }
            $linha = is_array($row['linha'] ?? null) ? $row['linha'] : [];
            $materiaId = (int) ($linha['materia_id'] ?? 0);
            $nome = (string) ($linha['componente_nome'] ?? '');
            if ($indiceItinerario !== null
                && $this->servicoColagQuadro !== null
                && !$this->servicoColagQuadro->componenteNoIndice($indiceItinerario, $materiaId, $nome)
            ) {
                continue;
            }
            $celulas = [];
            $notasAnuais = [];
            foreach ($cols as $p) {
                $c = is_array($row['celulas'][$p] ?? null) ? $row['celulas'][$p] : null;
                $notaOriginalTraco = is_array($c) && in_array(trim((string) ($c['nota_original'] ?? '')), ['-', '—', '–', '−', '--'], true);
                if ($this->periodoInterrompidoPorTransferencia($alunoQuadroId, $anoQuadro, (int) $p)) {
                    $c = ['nota' => null, 'faltas' => null, 'origem' => 'colag'];
                } elseif ($notaOriginalTraco || $this->tracoChegadaDoQuadro($alunoQuadroId, $anoQuadro, (int) $p, $materiaId, $nome)) {
                    if (!is_array($c)) {
                        $c = ['nota' => null, 'faltas' => null, 'origem' => 'externa'];
                    } else {
                        $c['nota'] = null;
                    }
                } elseif ($indiceItinerario !== null && $this->servicoColagQuadro !== null) {
                    $notaColag = $this->notaColag($resultadosColag, (int) $p, $materiaId, $nome);
                    $faltaItinerario = $this->servicoColagQuadro->consultarFaltaItinerario(
                        $faltasItinerario,
                        (int) $p,
                        $materiaId,
                        $nome
                    );
                    if (!is_array($c)) {
                        $c = [
                            'nota' => $notaColag,
                            'faltas' => $faltaItinerario['tem'] ? $faltaItinerario['faltas'] : null,
                            'origem' => 'colag',
                        ];
                    } else {
                        $c['nota'] = $notaColag;
                        if ($faltaItinerario['tem']) {
                            $c['faltas'] = $faltaItinerario['faltas'];
                        }
                        $c['origem'] = 'colag';
                    }
                } else {
                    $origemExterna = is_array($c) && ($c['origem'] ?? '') === 'externa';
                    if (!$origemExterna) {
                        $notaColag = $this->notaColag($resultadosColag, (int) $p, $materiaId, $nome);
                        if ($notaColag !== null) {
                            if (!is_array($c)) {
                                $c = ['nota' => $notaColag, 'faltas' => null, 'origem' => 'colag'];
                            } else {
                                $c['nota'] = $notaColag;
                                $c['origem'] = 'colag';
                            }
                        }
                    }
                }
                if ($this->tracoFaltasChegadaDoQuadro($alunoQuadroId, $anoQuadro, (int) $p, $materiaId, $nome)) {
                    if (!is_array($c)) {
                        $c = ['nota' => null, 'faltas' => null, 'origem' => 'externa'];
                    } else {
                        $c['faltas'] = null;
                    }
                }
                if (is_array($c) && is_numeric($c['nota'] ?? null)) {
                    $notasAnuais[] = (float) $c['nota'];
                }
                $celulas[] = [
                    'nota' => $this->fmtCelula($c),
                    'falta' => $this->fmtFalta($c),
                ];
            }
            $item = [
                'componente' => $nome,
                'celulas' => $celulas,
            ];
            $fecho = $this->fechoColagDoQuadro($notasAnuais, $materiaId, $nome);
            if ($fecho !== null) {
                $item['resultado'] = $fecho['resultado'];
                $item['situacao'] = $fecho['situacao'];
            }
            $linhas[] = $item;
        }
        return ModeloDocumentoService::htmlQuadroNotas($rotulos, $linhas);
    }

    /**
     * Mesmas notas do painel Boletim Colag (com o +1 do 4º bimestre).
     *
     * @param array<string,mixed> $quadro
     * @return array<int, array<string, float>>
     */
    private function resultadosColagDoQuadro(array $quadro): array
    {
        $classe = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::class;
        $this->servicoColagQuadro = null;
        $this->recuperacoesColagQuadro = [];
        $this->situacoesColagQuadro = [];
        $this->resultadosFinaisColagQuadro = [];
        if (!class_exists($classe) || !$classe::ativo()) {
            return [];
        }
        $ficha = is_array($quadro['ficha'] ?? null) ? $quadro['ficha'] : [];
        $alunoId = (int) ($ficha['aluno_id'] ?? 0);
        $ano = (int) ($ficha['ano_letivo'] ?? 0);
        if ($alunoId <= 0 || $ano < 2000) {
            return [];
        }
        $servico = new $classe();
        $this->servicoColagQuadro = $servico;
        $turmaId = (int) ($ficha['turma_id'] ?? 0);
        $this->recuperacoesColagQuadro = $servico->recuperacoesFinaisDoAluno($alunoId, $turmaId, $ano, true);
        $ajustesColag = $servico->ajustesDoAluno($alunoId, $ano);
        $this->situacoesColagQuadro = is_array($ajustesColag['situacoes'] ?? null) ? $ajustesColag['situacoes'] : [];
        $this->resultadosFinaisColagQuadro = is_array($ajustesColag['resultados'] ?? null) ? $ajustesColag['resultados'] : [];

        return $servico->resultadosPorBimestre($alunoId, $turmaId, $ano, true);
    }

    /**
     * @param array<int, array<string, float>> $resultados
     */
    private function notaColag(array $resultados, int $bimestre, int $materiaId, string $nome): ?float
    {
        if ($resultados === [] || $bimestre < 1) {
            return null;
        }
        $classe = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::class;
        if (!class_exists($classe)) {
            return null;
        }

        return (new $classe())->buscarResultado($resultados, $bimestre, $materiaId, $nome);
    }

    private function tracoChegadaDoQuadro(int $alunoId, int $ano, int $bimestre, int $materiaId, string $nome): bool
    {
        $classe = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::class;
        if (!class_exists($classe) || !$classe::ativo() || $alunoId <= 0) {
            return false;
        }

        return (new $classe())->tracoChegada($alunoId, $ano, $bimestre, $materiaId, $nome);
    }

    private function tracoFaltasChegadaDoQuadro(int $alunoId, int $ano, int $bimestre, int $materiaId, string $nome): bool
    {
        $classe = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::class;
        if (!class_exists($classe) || !$classe::ativo() || $alunoId <= 0) {
            return false;
        }

        return (new $classe())->tracoFaltasChegada($alunoId, $ano, $bimestre, $materiaId, $nome);
    }

    /**
     * Saída no meio do período: o bimestre não fecha e a coluna fica em branco.
     */
    private function periodoInterrompidoPorTransferencia(int $alunoId, int $ano, int $periodo): bool
    {
        if ($alunoId <= 0 || $ano < 2000 || $periodo < 1) {
            return false;
        }
        $saida = $this->dataSaidaSemMatriculaAtiva($alunoId);
        if ($saida === '') {
            return false;
        }
        $intervalo = \App\Core\PeriodoLetivo::intervalo($ano, $periodo);
        $fim = substr(trim((string) ($intervalo['fim'] ?? '')), 0, 10);
        if ($fim === '') {
            return false;
        }

        return $saida < $fim;
    }

    private function dataSaidaSemMatriculaAtiva(int $alunoId): string
    {
        if (!$this->tabelaExistePdf('matricula')) {
            return '';
        }
        $ativa = $this->db->fetch(
            "SELECT id FROM matricula
             WHERE aluno_id = :aluno_id AND status = 'ativa' AND data_saida IS NULL
             LIMIT 1",
            ['aluno_id' => $alunoId]
        );
        if ($ativa) {
            return '';
        }
        $row = $this->db->fetch(
            "SELECT MAX(data_saida) AS saida
             FROM matricula
             WHERE aluno_id = :aluno_id AND status <> 'ativa' AND data_saida IS NOT NULL",
            ['aluno_id' => $alunoId]
        );
        $saida = substr(trim((string) ($row['saida'] ?? '')), 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $saida) === 1 ? $saida : '';
    }

    private function tabelaExistePdf(string $nome): bool
    {
        $nome = preg_replace('/[^a-zA-Z0-9_]/', '', $nome) ?? '';
        if ($nome === '') {
            return false;
        }

        return $this->db->fetch("SHOW TABLES LIKE '{$nome}'") !== false;
    }

    /**
     * @param list<array<string,mixed>> $itens
     */
    private function checklistHtml(array $itens): string
    {
        $html = '<table class="dados"><tr><td class="label">Documento</td><td class="label">Status</td></tr>';
        if ($itens === []) {
            return $html . '<tr><td colspan="2">Nenhum item de checklist.</td></tr></table>';
        }
        foreach ($itens as $item) {
            $html .= '<tr><td>' . $this->esc($item['label'] ?? '') . '</td><td>'
                . $this->esc($item['status'] ?? '') . '</td></tr>';
        }
        return $html . '</table>';
    }

    /**
     * @param list<array<string,mixed>> $itens
     * @param array<string,mixed> $inep
     */
    private function sedHtml(array $itens, array $inep): string
    {
        $html = '<p>Educacenso: ' . $this->esc($inep['resumo'] ?? '—')
            . ' · INEP escola ' . $this->esc($inep['codigo_escola'] ?? '—')
            . ' · INEP aluno ' . $this->esc($inep['codigo_aluno'] ?? '—') . '</p>';
        $html .= '<table class="dados"><tr><td class="label">Campo</td><td class="label">Situação</td></tr>';
        if ($itens === []) {
            return $html . '<tr><td colspan="2">Sem conferência SED.</td></tr></table>';
        }
        foreach ($itens as $item) {
            $html .= '<tr><td>' . $this->esc($item['mensagem'] ?? '') . '</td><td>'
                . (!empty($item['ok']) ? 'Ok' : 'Falta') . '</td></tr>';
        }
        return $html . '</table>';
    }

    /**
     * Quadro no formato de histórico: componentes nas linhas, um ano/série por coluna,
     * e abaixo os estabelecimentos dos anos anteriores.
     *
     * @param array<string,mixed> $dados
     */
    private function historicoOficialHtml(array $dados): string
    {
        $itens = is_array($dados['itens'] ?? null) ? $dados['itens'] : [];
        $resultados = is_array($dados['resultados'] ?? null) ? $dados['resultados'] : [];
        $unidade = is_array($dados['unidade'] ?? null) ? $dados['unidade'] : [];
        $escolaAtual = trim((string) ($unidade['razao_social'] ?? $unidade['nome'] ?? ''));
        $colunas = [];
        $componentes = [];
        $notas = [];
        $cargas = [];
        foreach ($itens as $it) {
            $ano = trim((string) ($it['ano_letivo'] ?? ''));
            $serie = $this->serieVisivel($dados, trim((string) ($it['serie_ano'] ?? '')));
            $chaveCol = $ano . '|' . $serie;
            if (!isset($colunas[$chaveCol])) {
                $colunas[$chaveCol] = ['ano' => $ano, 'serie' => $serie];
            }
            $comp = trim((string) ($it['componente'] ?? ''));
            if ($comp === '') {
                continue;
            }
            $chaveComp = function_exists('mb_strtolower') ? mb_strtolower($comp, 'UTF-8') : strtolower($comp);
            if (!isset($componentes[$chaveComp])) {
                $componentes[$chaveComp] = $comp;
            }
            $notas[$chaveComp][$chaveCol] = $this->notaHistorico($it['resultado_valor'] ?? '');
            $ch = $it['carga_horaria'] ?? null;
            if ($ch !== null && $ch !== '' && is_numeric($ch)) {
                $cargas[$chaveComp] = ($cargas[$chaveComp] ?? 0) + (int) $ch;
            }
        }
        uksort($colunas, static function (string $a, string $b): int {
            return strcmp($a, $b);
        });
        $resultMap = [];
        foreach ($resultados as $r) {
            $anoRes = trim((string) ($r['ano_letivo'] ?? ''));
            $serieRes = $this->serieVisivel($dados, trim((string) ($r['serie_ano'] ?? '')));
            $resultMap[$anoRes . '|' . $serieRes] = $r;
        }
        $temCarga = $cargas !== [];
        $html = '<style>'
            . '.hist-sec{font-size:10pt;font-weight:700;letter-spacing:.04em;color:#1e3a5f;margin:14px 0 6px;padding-bottom:2px;border-bottom:2px solid #1e3a5f;}'
            . '.hist-quadro{width:100%;border-collapse:collapse;margin:0 0 8px;font-size:9pt;}'
            . '.hist-quadro th{background:#1e3a5f;color:#fff;border:1px solid #1e3a5f;padding:6px 5px;text-align:center;font-size:8pt;font-weight:700;}'
            . '.hist-quadro td{border:1px solid #cbd5e1;padding:5px 6px;}'
            . '.hist-quadro td.comp{text-align:left;}'
            . '.hist-quadro td.num{text-align:center;}'
            . '.hist-quadro tr.resultado td{background:#f1f5f9;font-weight:700;}'
            . '</style>';
        if ($colunas !== [] && $componentes !== []) {
            $html .= '<p class="hist-sec">COMPONENTES CURRICULARES</p>';
            $html .= '<table class="hist-quadro"><tr><th class="comp">Componente</th>';
            foreach ($colunas as $col) {
                $html .= '<th>' . $this->esc($col['serie']) . '<br>' . $this->esc($col['ano']) . '</th>';
            }
            if ($temCarga) {
                $html .= '<th>Carga horária</th>';
            }
            $html .= '</tr>';
            foreach ($componentes as $chaveComp => $nome) {
                $html .= '<tr><td class="comp">' . $this->esc($nome) . '</td>';
                foreach (array_keys($colunas) as $chaveCol) {
                    $html .= '<td class="num">' . $this->esc($notas[$chaveComp][$chaveCol] ?? '—') . '</td>';
                }
                if ($temCarga) {
                    $chTotal = $cargas[$chaveComp] ?? null;
                    $html .= '<td class="num">' . $this->esc($chTotal !== null && $chTotal > 0 ? (string) $chTotal : '—') . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '<tr class="resultado"><td class="comp">Resultado</td>';
            foreach ($colunas as $chaveCol => $col) {
                $res = $resultMap[$chaveCol] ?? [];
                $codigoRes = trim((string) ($res['resultado'] ?? ''));
                // Documento oficial: o nome sai de uma função só, sem depender de quem chama (D6).
                $resLabel = $codigoRes !== '' ? HistoricoEscolarService::rotuloResultadoOficial($codigoRes) : '—';
                $html .= '<td class="num">' . $this->esc($resLabel) . '</td>';
            }
            if ($temCarga) {
                $html .= '<td></td>';
            }
            $html .= '</tr></table>';
        } else {
            $html .= '<p>Sem componentes lançados neste histórico.</p>';
        }

        $estudos = is_array($dados['estudos'] ?? null) ? $dados['estudos'] : [];
        if ($estudos === []) {
            foreach ($colunas as $chaveCol => $col) {
                $escola = '';
                foreach ($itens as $it) {
                    if (((string) ($it['ano_letivo'] ?? '') . '|' . (string) ($it['serie_ano'] ?? '')) !== $chaveCol) {
                        continue;
                    }
                    $escola = trim((string) ($it['escola_origem'] ?? ''));
                    if ($escola !== '') {
                        break;
                    }
                }
                if ($escola === '') {
                    $escola = $escolaAtual;
                }
                $estudos[] = [
                    'ano_letivo' => $col['ano'],
                    'serie_ano' => $col['serie'],
                    'escola' => $escola,
                    'municipio' => '',
                    'uf' => '',
                ];
            }
        }
        $html .= '<p class="hist-sec">ESTUDOS REALIZADOS</p>';
        $html .= '<table class="hist-quadro"><tr>'
            . '<th>Série</th><th>Ano</th><th>Estabelecimento de ensino</th><th>Município</th><th>UF</th></tr>';
        if ($estudos === []) {
            $html .= '<tr><td class="comp" colspan="5">Nenhum ano de escolarização informado.</td></tr>';
        }
        foreach ($estudos as $estudo) {
            if (!is_array($estudo)) {
                continue;
            }
            $html .= '<tr><td class="comp">' . $this->esc($this->serieVisivel($dados, (string) ($estudo['serie_ano'] ?? ''))) . '</td>'
                . '<td class="num">' . $this->esc($estudo['ano_letivo'] ?? '') . '</td>'
                . '<td class="comp">' . $this->esc($estudo['escola'] ?? '') . '</td>'
                . '<td class="comp">' . $this->esc($estudo['municipio'] ?? '') . '</td>'
                . '<td class="num">' . $this->esc($estudo['uf'] ?? '') . '</td></tr>';
        }
        $html .= '</table>';

        $assinaturas = is_array($dados['assinaturas'] ?? null) ? $dados['assinaturas'] : [];
        if ($assinaturas !== []) {
            $html .= '<p style="font-size:9pt;margin-top:12px;">Assinaturas: ';
            $nomes = [];
            foreach ($assinaturas as $a) {
                $nomes[] = trim((string) ($a['cargo'] ?? '') . ' — ' . (string) ($a['usuario_nome'] ?? ''));
            }
            $html .= $this->esc(implode(' · ', array_filter($nomes))) . '</p>';
        }
        $url = trim((string) ($dados['validation_url'] ?? ''));
        if ($url !== '') {
            $html .= '<p style="font-size:8pt;color:#4b5563;">Validação: ' . $this->esc($url) . '</p>';
        }

        return $html;
    }

    /**
     * Usa o layout vinculado à emissão do histórico. Sem vínculo, o modelo oficial da escola.
     *
     * @param array<string,mixed> $dadosPdf
     * @return array<string,mixed>|null
     */
    private function modeloHistorico(array $dadosPdf): ?array
    {
        $aluno = is_array($dadosPdf['aluno'] ?? null) ? $dadosPdf['aluno'] : [];
        $cursoId = 0;
        $serieId = 0;
        $alunoId = (int) ($aluno['id'] ?? 0);
        if ($alunoId > 0) {
            try {
                $row = $this->db->fetch(
                    'SELECT t.curso_novo_id, t.serie_id
                     FROM alunos a
                     INNER JOIN turmas t ON t.id = a.turma_id
                     WHERE a.id = :id
                     LIMIT 1',
                    ['id' => $alunoId]
                );
                if (is_array($row)) {
                    $cursoId = (int) ($row['curso_novo_id'] ?? 0);
                    $serieId = (int) ($row['serie_id'] ?? 0);
                }
            } catch (\Throwable $e) {
                $cursoId = 0;
            }
        }
        $candidatos = [];
        $vinculado = $this->modelos->codigoParaEmissao('historico', $cursoId, $serieId);
        if (is_string($vinculado) && $vinculado !== '') {
            $candidatos[] = $vinculado;
        }
        try {
            $candidatos[] = (new \App\Models\Education\ResultadoAcademico())->getLayoutCodigo('historico');
        } catch (\Throwable $e) {
            $candidatos[] = '';
        }
        $candidatos[] = self::CODIGO_HISTORICO;
        foreach ($candidatos as $codigo) {
            $codigo = trim((string) $codigo);
            if ($codigo === '') {
                continue;
            }
            $modelo = $this->modelos->findByCodigo($codigo);
            if (is_array($modelo) && $this->modeloTemQuadroHistorico($modelo)) {
                return $modelo;
            }
        }

        return $this->modelos->findByCodigo(self::CODIGO_HISTORICO);
    }

    /**
     * @param array<string,mixed> $modelo
     */
    private function modeloTemQuadroHistorico(array $modelo): bool
    {
        $bruto = (string) ($modelo['corpo_html'] ?? '') . (string) ($modelo['estrutura_json'] ?? '');

        return str_contains($bruto, 'historico_html') || str_contains($bruto, '"type":"historico"');
    }

    /**
     * @param array<string,mixed> $dados
     */
    private function serieVisivel(array $dados, string $serie): string
    {
        $serie = trim($serie);
        if ($serie !== '' && $serie !== 'Série não informada') {
            return $serie;
        }
        $aluno = is_array($dados['aluno'] ?? null) ? $dados['aluno'] : [];
        $daTurma = trim((string) ($aluno['turma_serie'] ?? ''));
        if ($daTurma === '') {
            $daTurma = $this->serieDaTurma((int) ($aluno['id'] ?? 0));
        }

        return $daTurma !== '' ? $daTurma : 'Série';
    }

    private function serieDaTurma(int $alunoId): string
    {
        if ($alunoId <= 0) {
            return '';
        }
        try {
            $row = $this->db->fetch(
                'SELECT t.serie
                 FROM alunos a
                 INNER JOIN turmas t ON t.id = a.turma_id
                 WHERE a.id = :id
                 LIMIT 1',
                ['id' => $alunoId]
            );
        } catch (\Throwable $e) {
            return '';
        }

        return is_array($row) ? trim((string) ($row['serie'] ?? '')) : '';
    }

    private function notaHistorico($valor): string
    {
        $s = trim((string) $valor);
        if ($s === '') {
            return '—';
        }
        $normal = str_replace(',', '.', $s);
        if (!is_numeric($normal)) {
            return $s;
        }
        $casas = 1;
        if (preg_match('/[.,](\d+)/', $s, $m)) {
            $casas = min(2, strlen($m[1]));
        }

        return number_format((float) $normal, $casas, ',', '');
    }

    /**
     * @param array<string,mixed>|null $c
     */
    private function fmtCelula(?array $c): string
    {
        if ($c === null) {
            return '—';
        }
        if (!empty($c['conceito'])) {
            return (string) $c['conceito'];
        }
        if ($c['nota'] === null || $c['nota'] === '') {
            return '—';
        }
        return number_format((float) $c['nota'], 1, ',', '');
    }

    /**
     * Resultado final e situação no PDF do detalhe.
     *
     * @param list<float> $notas
     * @return array{rec:string,resultado:string,situacao:string}|null
     */
    private function fechoColagDoQuadro(array $notas, int $materiaId, string $nome): ?array
    {
        $servico = $this->servicoColagQuadro;
        if ($servico === null) {
            return null;
        }
        $media = null;
        if ($notas !== []) {
            $media = round((array_sum($notas) / count($notas)) * 2, 0, PHP_ROUND_HALF_UP) / 2;
        }
        $rec = $servico->buscarRecuperacaoFinal($this->recuperacoesColagQuadro, $materiaId, $nome);
        $calculado = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::mediaComRecuperacaoFinal($media, $rec);
        $resultadoSalvo = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::buscarResultadoNoMapa(
            $this->resultadosFinaisColagQuadro,
            $materiaId,
            $nome
        );
        $resultado = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::resultadoExibido($calculado, $resultadoSalvo);
        $fmt = static function (?float $valor): string {
            return $valor === null ? '—' : number_format($valor, 1, ',', '');
        };
        $salva = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::buscarSituacaoNoMapa(
            $this->situacoesColagQuadro,
            $materiaId,
            $nome
        );

        return [
            'rec' => $fmt($rec),
            'resultado' => $fmt($resultado),
            'situacao' => $servico::textoSituacao($resultado, $salva),
        ];
    }

    /**
     * @param array<string,mixed>|null $c
     */
    private function fmtFalta(?array $c): string
    {
        if ($c === null || !isset($c['faltas']) || $c['faltas'] === null || $c['faltas'] === '') {
            return '—';
        }
        return (string) (int) $c['faltas'];
    }

    /**
     * @param array<string,mixed>|null $unidade
     */
    private function cidadeData(?array $unidade): string
    {
        $cidade = trim((string) ($unidade['cidade'] ?? '')) ?: 'Local';
        $meses = [
            1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril',
            5 => 'maio', 6 => 'junho', 7 => 'julho', 8 => 'agosto',
            9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
        ];
        $n = (int) date('n');
        return $cidade . ', ' . date('d') . ' de ' . ($meses[$n] ?? '') . ' de ' . date('Y');
    }

    private function esc($v): string
    {
        $s = trim((string) $v);
        return $s === '' ? '—' : htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param array<string,mixed> $oficio
     * @return array<string,string>
     */
    private function varsDoOficio(array $oficio): array
    {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $aluno = [];
        $unidade = [];
        $alunoId = (int) ($oficio['aluno_id'] ?? 0);
        if ($alunoId > 0) {
            try {
                $decl = new \App\Services\DeclarationService($this->db);
                $encontrado = $decl->getAluno($alunoId);
                $aluno = is_array($encontrado) ? $encontrado : [];
                $uni = $aluno !== [] ? $decl->getUnidadeForAluno($aluno) : null;
                $unidade = is_array($uni) ? $uni : [];
            } catch (\Throwable $e) {
                $aluno = ['nome' => (string) ($oficio['aluno_nome'] ?? '')];
            }
        }
        $numero = (int) ($oficio['numero'] ?? 0);
        $ano = (int) ($oficio['ano'] ?? date('Y'));
        $titulo = $numero > 0 ? ('Ofício nº ' . $numero . '/' . $ano) : 'Ofício (rascunho)';
        $vars = $this->modelos->varsFromDeclaracao([
            'tipo' => 'oficio',
            'titulo' => $titulo,
            'dados' => [
                'aluno' => $aluno,
                'unidade' => $unidade,
                'matricula' => [],
            ],
            'numero' => $numero,
            'ano' => $ano,
            'gerado_em' => date('d/m/Y'),
            'cidade_data' => $this->cidadeData($unidade),
        ]);
        $vars['titulo'] = $esc($titulo);
        $vars['doc_rotulo'] = $esc($titulo);
        $vars['numero'] = $numero > 0 ? (string) $numero : '—';
        $vars['ano'] = (string) $ano;
        $vars['destinatario'] = $esc($oficio['destinatario'] ?? '');
        $vars['cargo_destinatario'] = $esc($oficio['cargo_destinatario'] ?? '');
        $vars['instituicao'] = $esc($oficio['instituicao'] ?? '');
        $vars['assunto'] = $esc($oficio['assunto'] ?? '');
        $data = substr((string) ($oficio['data_oficio'] ?? ''), 0, 10);
        $dt = \DateTime::createFromFormat('Y-m-d', $data);
        $vars['data_oficio'] = $dt ? $esc($dt->format('d/m/Y')) : $esc($data);
        $vars['corpo_oficio_html'] = nl2br($esc(trim((string) ($oficio['corpo'] ?? ''))), false);
        if (\App\Helpers\StudentFormHelper::nomeExibicao($aluno) !== '') {
            $vars['aluno_nome'] = $esc(\App\Helpers\StudentFormHelper::nomeOficialLinha($aluno));
        } elseif (!empty($oficio['aluno_nome'])) {
            $vars['aluno_nome'] = $esc($oficio['aluno_nome']);
        }
        if (!empty($oficio['turma_nome'])) {
            $vars['turma_nome'] = $esc($oficio['turma_nome']);
        }
        return $vars;
    }

    /**
     * @param array<string,mixed> $modelo
     * @param array<string,mixed>|null $config
     */
    private function enviarPdf(string $html, string $filename, array $modelo, int $alunoId = 0, string $titulo = '', ?array $config = null, bool $inline = false): void
    {
        $filename = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $filename) ?: 'documento.pdf';
        if (!str_ends_with(strtolower($filename), '.pdf')) {
            $filename .= '.pdf';
        }
        $autoload = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4)) . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
        $old = ini_get('display_errors');
        ini_set('display_errors', '0');
        try {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            $bin = $this->gerarPdfBinario($html, $modelo);
            $this->arquivarPdfAluno($alunoId, $titulo, $filename, $bin, $config);
            header('Content-Type: application/pdf');
            header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($bin));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            echo $bin;
            exit;
        } finally {
            ini_set('display_errors', (string) $old);
        }
    }

    /**
     * @param array<string,mixed>|null $config
     */
    private function arquivarPdfAluno(int $alunoId, string $titulo, string $filename, string $bin, ?array $config): void
    {
        if ($alunoId <= 0 || $bin === '') {
            return;
        }
        try {
            $tipo = preg_replace('/[^a-z0-9]+/i', '_', $titulo) ?: 'documento';
            (new ArquivoPdfAlunoService($this->db))->guardar(
                $alunoId,
                strtolower((string) $tipo),
                $titulo !== '' ? $titulo : 'Documento',
                $bin,
                $filename,
                null,
                '',
                $config
            );
        } catch (\Throwable $e) {
            error_log('Vida escolar arquivar PDF: ' . $e->getMessage());
        }
    }

    public function garantirModelos(): void
    {
        if (!$this->modelos->schemaReady()) {
            return;
        }
        $rodape = '<div class="fecho">{{cidade_data}}.</div><div class="assinaturas">'
            . '<div class="sig"><div class="line"></div><div class="nome">{{secretario_nome}}</div><div class="cargo">Secretaria</div></div>'
            . '<div class="sig"><div class="line"></div><div class="nome">{{diretor_nome}}</div><div class="cargo">Direção</div></div></div>';
        foreach ($this->catalogoModelos($rodape) as $row) {
            $existe = $this->db->fetch(
                'SELECT id FROM secretaria_modelos_documentos WHERE codigo = :c LIMIT 1',
                ['c' => $row['codigo']]
            );
            if ($existe) {
                continue;
            }
            try {
                $this->modelos->salvar($row, null, null);
            } catch (\Throwable $e) {
                error_log('VidaEscolarPdfService garantirModelos: ' . $e->getMessage());
            }
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function catalogoModelos(string $rodape): array
    {
        $cab = '';
        return [
            [
                'codigo' => self::CODIGO_BOLETIM,
                'nome' => 'Boletim (Vida Escolar)',
                'descricao' => 'Ficha oficial do ano. Placeholders: {{quadro_notas_html}}, {{aluno_nome}}, {{turma_nome}}.',
                'cabecalho_html' => $cab,
                'corpo_html' => '<div class="doc-num">{{doc_rotulo}}</div><h1 class="doc-title">{{titulo}}</h1>'
                    . '<p style="text-align:center;font-size:10pt;color:#4b5563;">{{turma_nome}} · {{serie}} · {{ano_letivo}}</p>'
                    . '<table class="dados"><tr><td class="label">Aluno(a)</td><td>{{aluno_nome}}</td></tr>'
                    . '<tr><td class="label">Matrícula / RA</td><td>{{aluno_codigo}}</td></tr>'
                    . '<tr><td class="label">CPF</td><td>{{aluno_cpf}}</td></tr>'
                    . '<tr><td class="label">Nascimento</td><td>{{aluno_data_nasc}}</td></tr>'
                    . '<tr><td class="label">Turma / série</td><td>{{turma_nome}} · {{serie}}</td></tr>'
                    . '<tr><td class="label">Situação</td><td>{{situacao_final}}</td></tr>'
                    . '<tr><td class="label">Frequência</td><td>{{frequencia_percentual}}</td></tr></table>'
                    . '{{quadro_notas_html}}<p>{{observacoes}}</p>',
                'rodape_html' => $rodape,
                'orientacao' => 'paisagem',
                'ativo' => 1,
                'usar_layout_padrao' => 1,
            ],
            [
                'codigo' => self::CODIGO_PACOTE,
                'nome' => 'Pacote de transferência',
                'descricao' => 'Identidade + trajetória + boletim. {{identidade_html}}, {{trajetoria_html}}, {{quadro_notas_html}}.',
                'cabecalho_html' => $cab,
                'corpo_html' => '<div class="doc-num">{{doc_rotulo}}</div><h1 class="doc-title">{{titulo}}</h1>'
                    . '<p style="text-align:center;font-size:10pt;color:#4b5563;">{{aluno_nome}} · {{ano_letivo}}</p>'
                    . '<h3>1. Identificação</h3>{{identidade_html}}'
                    . '<h3>2. Trajetória</h3>{{trajetoria_html}}'
                    . '<h3>3. Boletim do ano</h3>{{quadro_notas_html}}'
                    . '<p>Emita também o Histórico Escolar oficial. Débito financeiro não impede a expedição destes documentos acadêmicos.</p>',
                'rodape_html' => $rodape,
                'orientacao' => 'retrato',
                'ativo' => 1,
                'usar_layout_padrao' => 1,
            ],
            [
                'codigo' => self::CODIGO_DOSSIE,
                'nome' => 'Dossiê do aluno',
                'descricao' => 'Pacote completo. {{identidade_html}}, {{trajetoria_html}}, {{quadro_notas_html}}, {{documentos_html}}, {{sed_html}}.',
                'cabecalho_html' => $cab,
                'corpo_html' => '<div class="doc-num">{{doc_rotulo}}</div><h1 class="doc-title">{{titulo}}</h1>'
                    . '<p style="text-align:center;font-size:10pt;color:#4b5563;">{{aluno_nome}} · {{data_hoje}}</p>'
                    . '<h3>Identidade</h3>{{identidade_html}}'
                    . '<h3>Trajetória</h3>{{trajetoria_html}}'
                    . '<h3>Boletim</h3>{{quadro_notas_html}}'
                    . '<h3>Documentos de matrícula</h3>{{documentos_html}}'
                    . '<h3>SED / Educacenso</h3>{{sed_html}}',
                'rodape_html' => $rodape,
                'orientacao' => 'retrato',
                'ativo' => 1,
                'usar_layout_padrao' => 1,
            ],
            [
                'codigo' => self::CODIGO_SED,
                'nome' => 'Planilha SED',
                'descricao' => 'Campos para digitação na SED. {{identidade_html}} e {{sed_html}}.',
                'cabecalho_html' => $cab,
                'corpo_html' => '<div class="doc-num">{{doc_rotulo}}</div><h1 class="doc-title">{{titulo}}</h1>'
                    . '<p>Planilha de apoio à digitação no portal da SED. Não há API pública.</p>'
                    . '{{identidade_html}}<h3>Conferência</h3>{{sed_html}}',
                'rodape_html' => $rodape,
                'orientacao' => 'retrato',
                'ativo' => 1,
                'usar_layout_padrao' => 1,
            ],
            [
                'codigo' => self::CODIGO_HISTORICO,
                'nome' => 'Histórico escolar oficial',
                'descricao' => 'Documento emitido/assinado. Placeholders: {{historico_html}}, {{aluno_nome}}, {{observacoes}}.',
                'cabecalho_html' => $cab,
                'corpo_html' => '<div class="doc-num">Histórico nº {{numero}}/{{ano}}</div><h1 class="doc-title">Histórico Escolar</h1>'
                    . '<table class="dados"><tr><td class="label">Aluno(a)</td><td>{{aluno_nome}}</td></tr>'
                    . '<tr><td class="label">CPF</td><td>{{aluno_cpf}}</td></tr>'
                    . '<tr><td class="label">Nascimento</td><td>{{aluno_data_nasc}}</td></tr>'
                    . '<tr><td class="label">Filiação</td><td>{{resp_nome}}</td></tr>'
                    . '<tr><td class="label">Turma atual</td><td>{{turma_nome}} · {{serie}}</td></tr></table>'
                    . '{{historico_html}}<p>{{observacoes}}</p>',
                'rodape_html' => $rodape,
                'orientacao' => 'paisagem',
                'ativo' => 1,
                'usar_layout_padrao' => 1,
            ],
            [
                'codigo' => self::CODIGO_OFICIO,
                'nome' => 'Ofício da secretaria',
                'descricao' => 'Correspondência oficial numerada. Placeholders: {{destinatario}}, {{assunto}}, {{corpo_oficio_html}}.',
                'cabecalho_html' => $cab,
                'corpo_html' => '<div class="doc-num">Ofício nº {{numero}}/{{ano}}</div>'
                    . '<h1 class="doc-title">Ofício</h1>'
                    . '<p style="text-align:right;font-size:10pt;">{{cidade_data}}</p>'
                    . '<table class="dados">'
                    . '<tr><td class="label">Destinatário</td><td>{{destinatario}}</td></tr>'
                    . '<tr><td class="label">Cargo</td><td>{{cargo_destinatario}}</td></tr>'
                    . '<tr><td class="label">Instituição</td><td>{{instituicao}}</td></tr>'
                    . '<tr><td class="label">Assunto</td><td>{{assunto}}</td></tr>'
                    . '<tr><td class="label">Aluno(a)</td><td>{{aluno_nome}}</td></tr>'
                    . '<tr><td class="label">Turma</td><td>{{turma_nome}}</td></tr>'
                    . '</table>'
                    . '<p>{{corpo_oficio_html}}</p>',
                'rodape_html' => $rodape,
                'orientacao' => 'retrato',
                'ativo' => 1,
                'usar_layout_padrao' => 1,
            ],
        ];
    }
}

if (!class_exists('VidaEscolarPdfService', false) && class_exists(__NAMESPACE__ . '\\VidaEscolarPdfService', false)) {
    class_alias(__NAMESPACE__ . '\\VidaEscolarPdfService', 'VidaEscolarPdfService');
}
