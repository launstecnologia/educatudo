<?php

namespace App\Modulos\ModelosDocumentos\Services;

use App\Services\DeclarationService;
use App\Modulos\Fechamento\Services\ResultadoHomologacaoService;
use App\Modulos\Presenca\Services\FrequencyService;

use App\Core\Database;
use App\Core\LayoutHelper;
use App\Models\Education\ResultadoAcademico;

/**
 * EducaTudo - Emissão de documentos oficiais a partir do resultado homologado.
 * Layout: modelo HTML escolhido pela escola (secretaria_modelos_documentos),
 * com fallback para views PHP.
 */
class DocumentoOficialService
{
    private ResultadoHomologacaoService $homologacao;
    private ResultadoAcademico $model;
    private DeclarationService $declarations;
    private $db;

    public function __construct(?ResultadoHomologacaoService $homologacao = null)
    {
        $this->homologacao = $homologacao ?? new ResultadoHomologacaoService();
        $this->model = $this->homologacao->model();
        $this->declarations = new DeclarationService();
        $this->db = Database::getInstance();
    }

    public function homologacao(): ResultadoHomologacaoService
    {
        return $this->homologacao;
    }

    /**
     * @return array{html:string,orientacao:string,papel:string,numero:int,modelo_codigo:string,payload:array}
     */
    public function emitirFicha(int $alunoId, int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero, ?int $usuarioId, ?array $configApp = null, bool $registrarEmissao = true): array
    {
        $payload = $this->montarFicha($alunoId, $turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        if ($payload === null) {
            throw new \RuntimeException('Não foi possível montar a ficha deste aluno.');
        }
        return $this->emitirDocumento('ficha_individual', $payload, $usuarioId, $configApp, $alunoId, $turmaId, $registrarEmissao);
    }

    /**
     * Ficha individual completa do ano (escola, matrícula, 4 bimestres, CH, frequência, resultado).
     *
     * @return array<string,mixed>|null
     */
    public function montarFicha(int $alunoId, int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero): ?array
    {
        $payload = $this->homologacao->payloadAluno($alunoId, $turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        if ($payload === null) {
            return null;
        }
        $payload = $this->enriquecerAluno($payload, $alunoId);
        $payload = $this->enriquecerCabecalhoAcademico($payload, $alunoId, $turmaId, $anoLetivo);
        $payload['componentes_ficha'] = $this->montarComponentesFicha($alunoId, $turmaId, $anoLetivo, $payload);
        $cargas = $this->cargaDaMatriz((int) ($payload['turma']['matriz_curricular_id'] ?? 0));
        $payload['dias_letivos'] = (string) ((int) ($cargas['_dias'] ?? 200));
        $infoPeriodo = \App\Core\PeriodoLetivo::doAno($anoLetivo);
        $qtdPeriodos = max(1, (int) ($infoPeriodo['quantidade'] ?? 4));
        $prefixoNota = match ((string) ($infoPeriodo['tipo'] ?? 'bimestre')) {
            'trimestre' => 't',
            'semestre' => 's',
            default => 'b',
        };
        $rotuloPeriodo = (string) ($infoPeriodo['rotulo_campo'] ?? 'Bimestre');
        $payload['quadro_notas_html'] = \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService::htmlQuadroDeLinhasBimestrais(
            $payload['componentes_ficha'],
            $qtdPeriodos,
            ucfirst($rotuloPeriodo),
            $prefixoNota
        );
        $payload['observacoes'] = $this->observacoesFicha($alunoId, $turmaId, $anoLetivo, $payload);
        $payload['proxima_serie'] = $this->proximaSerieRotulo($payload);
        $payload['conselho_label'] = !empty($payload['_homologado'])
            ? ('Homologado em ' . date('d/m/Y'))
            : 'Em andamento';
        return $payload;
    }

    /**
     * @return array{html:string,orientacao:string,papel:string,numero:int,modelo_codigo:string,payload:array}
     */
    public function emitirAta(int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero, ?int $usuarioId, ?array $configApp = null, bool $registrarEmissao = true): array
    {
        $preview = $this->homologacao->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $linhas = $preview['linhas'] ?? [];
        $totais = $this->totaisAta($linhas);
        $turma = is_array($preview['turma'] ?? null) ? $preview['turma'] : [];
        $detalhe = $this->db->fetch(
            'SELECT t.*, c.nome AS curso_nome, s.nome AS serie_nome
             FROM turmas t
             LEFT JOIN curso c ON c.id = t.curso_novo_id
             LEFT JOIN serie s ON s.id = t.serie_id
             WHERE t.id = :id LIMIT 1',
            ['id' => $turmaId]
        ) ?: [];
        $turma = array_merge($turma, $detalhe);
        $turma['turno_label'] = $this->rotuloTurno((string) ($turma['turno'] ?? ''));
        if (empty($turma['ano_letivo'])) {
            $turma['ano_letivo'] = (int) ($preview['periodo']['ano_letivo'] ?? $anoLetivo);
        }
        $unidade = $this->unidadeDaTurma($turmaId);
        $payload = [
            'turma' => $turma,
            'periodo' => $preview['periodo'],
            'linhas' => $linhas,
            'resumo' => $preview['resumo'],
            'tabela_html' => $this->tabelaAtaHtml($linhas, $turma, $totais, $unidade),
            'ata_totais' => $totais['texto'],
            'total_aprovados' => $totais['aprovados'],
            'total_retidos' => $totais['retidos'],
            'total_transferidos' => $totais['transferidos'],
            'unidade' => $unidade,
        ];
        $payload['conselho_label'] = $this->ehEmissaoOficial('ata_resultados', $payload) ? 'Homologado' : 'Prévia';
        return $this->emitirDocumento('ata_resultados', $payload, $usuarioId, $configApp, null, $turmaId, $registrarEmissao);
    }

    /**
     * Ata em tabela única (uma linha por aluno, uma coluna por componente).
     * Não altera a ata atual, que segue com capa e uma página por aluno.
     *
     * @return array{html:string,orientacao:string,papel:string,numero:int,modelo_codigo:string,payload:array}
     */
    public function emitirAtaCompleta(int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero, ?int $usuarioId, ?array $configApp = null, bool $registrarEmissao = true): array
    {
        AtaCompletaTurmaService::exigirDisponivel();
        $montado = $this->montarAtaCompleta($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $payload = [
            'turma' => $montado['turma'],
            'periodo' => $montado['periodo'],
            'linhas' => $montado['linhas'],
            'resumo' => $montado['resumo'],
            'unidade' => $montado['unidade'],
            'tabela_html' => (new AtaCompletaTurmaService())->html($montado['contexto']),
        ];
        $payload['conselho_label'] = $this->ehEmissaoOficial('ata_completa', $payload) ? 'Homologado' : 'Preliminar';

        return $this->emitirDocumento('ata_completa', $payload, $usuarioId, $configApp, null, $turmaId, $registrarEmissao);
    }

    /**
     * @return array{nome:string,bytes:string}
     */
    public function planilhaAtaCompleta(int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero, ?array $configApp = null): array
    {
        AtaCompletaTurmaService::exigirDisponivel();
        $montado = $this->montarAtaCompleta($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $contexto = $montado['contexto'];
        $unidade = is_array($montado['unidade'] ?? null) ? $montado['unidade'] : null;
        try {
            $contexto['logo_html'] = (new \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService($this->db))
                ->logoHtmlInstitucional($unidade, $configApp);
        } catch (\Throwable $e) {
            $contexto['logo_html'] = '';
        }
        $turma = (string) ($contexto['turma_nome'] ?? 'turma');
        $slug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $turma));
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = 'turma-' . $turmaId;
        }

        return [
            'nome' => 'ata-conselho-' . $slug . '.xlsx',
            'bytes' => (new AtaCompletaTurmaService())->xlsx($contexto),
        ];
    }

    /**
     * A ata recalcula a nota final a partir dos períodos da linha.
     * Turma homologada e o boletim Colag ficam como estão.
     *
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    public function notarAtaPelaRegra(array $linhas): array
    {
        foreach ($linhas as &$linha) {
            if (!is_array($linha)) {
                continue;
            }
            $regra = is_array($linha['regra'] ?? null) ? $linha['regra'] : [];
            if (!isset($regra['rec_final']) && !isset($regra['rec_periodo'])) {
                $linha['regra'] = \App\Modulos\Fechamento\Services\CalculoResultadoService::regraDoCadastro(
                    $regra,
                    $this->homologacao->recuperacoesDa((int) ($regra['id'] ?? 0))
                );
            }
        }
        unset($linha);

        return self::aplicarNotaDaAta($linhas);
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    public static function aplicarNotaDaAta(array $linhas): array
    {
        foreach ($linhas as &$linha) {
            if (!is_array($linha) || !empty($linha['_homologado']) || ($linha['status'] ?? '') === 'homologado') {
                continue;
            }
            $regraCalc = is_array($linha['regra'] ?? null) ? $linha['regra'] : [];
            $comps = is_array($linha['componentes'] ?? null) ? $linha['componentes'] : [];
            foreach ($comps as $i => $comp) {
                if (!is_array($comp)) {
                    continue;
                }
                $periodos = is_array($comp['periodos'] ?? null) ? $comp['periodos'] : [];
                if ($periodos === []) {
                    continue;
                }
                $fechado = \App\Modulos\Fechamento\Services\NotaFinalSaida::daAta(
                    $regraCalc,
                    $periodos,
                    $comp['recuperacao'] ?? null
                );
                if ($fechado['nf'] !== null) {
                    $comps[$i]['media_final'] = $fechado['nf'];
                    $comps[$i]['media'] = $fechado['ma'];
                }
            }
            $linha['componentes'] = $comps;
        }
        unset($linha);

        return $linhas;
    }

    private function montarAtaCompleta(int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero): array
    {
        $preview = $this->homologacao->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $linhas = is_array($preview['linhas'] ?? null) ? $preview['linhas'] : [];
        if ($linhas === []) {
            throw new \RuntimeException('Não há matrículas válidas nesta turma para emitir a ata.');
        }
        $turma = is_array($preview['turma'] ?? null) ? $preview['turma'] : [];
        $detalhe = $this->db->fetch(
            'SELECT t.*, c.nome AS curso_nome, s.nome AS serie_nome
             FROM turmas t
             LEFT JOIN curso c ON c.id = t.curso_novo_id
             LEFT JOIN serie s ON s.id = t.serie_id
             WHERE t.id = :id LIMIT 1',
            ['id' => $turmaId]
        ) ?: [];
        $turma = array_merge($turma, $detalhe);
        $turma['turno_label'] = $this->rotuloTurno((string) ($turma['turno'] ?? ''));
        if (empty($turma['ano_letivo'])) {
            $turma['ano_letivo'] = (int) ($preview['periodo']['ano_letivo'] ?? $anoLetivo);
        }
        $unidade = $this->unidadeDaTurma($turmaId);
        $periodo = is_array($preview['periodo'] ?? null) ? $preview['periodo'] : [];
        $etapa = trim((string) ($turma['curso_nome'] ?? $turma['serie_nome'] ?? $turma['serie'] ?? ''));
        $serie = trim((string) ($turma['serie_nome'] ?? $turma['serie'] ?? ''));
        $cidade = trim((string) ($unidade['cidade'] ?? $unidade['cidade_nome'] ?? ''));
        $docs = array_filter([
            !empty($unidade['cnpj']) ? 'CNPJ ' . $unidade['cnpj'] : '',
            !empty($unidade['inep']) ? 'Código INEP ' . $unidade['inep'] : '',
        ]);
        $cadastroMaterias = $this->cadastroDasMaterias();
        $idsMatriz = $this->idsDaMatrizDaTurma((int) ($turma['matriz_curricular_id'] ?? 0));
        $linhas = AtaCompletaTurmaService::linhasDoAnoRegular($linhas, $cadastroMaterias, $idsMatriz);
        $recorte = $this->recorteMateriasDaAta($turmaId, (int) ($turma['serie_id'] ?? 0), (int) ($turma['ano_letivo'] ?? $anoLetivo));
        if ($idsMatriz !== []) {
            $bloqueadas = array_fill_keys($recorte['bloqueadas'], true);
            foreach ($idsMatriz as $idMatriz) {
                if (!isset($bloqueadas[$idMatriz]) && !in_array($idMatriz, $recorte['permitidas'], true)) {
                    $recorte['permitidas'][] = $idMatriz;
                }
            }
        }
        $linhas = AtaCompletaTurmaService::linhasSomenteMaterias($linhas, $recorte['permitidas'], $recorte['bloqueadas'], $cadastroMaterias);
        if (!\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
            $linhas = $this->notarAtaPelaRegra($linhas);
        }
        $componentes = AtaCompletaTurmaService::componentesDasLinhas($linhas);

        return [
            'turma' => $turma,
            'periodo' => $periodo,
            'linhas' => $linhas,
            'resumo' => is_array($preview['resumo'] ?? null) ? $preview['resumo'] : [],
            'unidade' => is_array($unidade) ? $unidade : [],
            'contexto' => [
                'linhas' => $linhas,
                'escola_nome' => (string) ($unidade['razao_social'] ?? $unidade['nome'] ?? (class_exists('LayoutHelper') ? LayoutHelper::getSystemTitle() : 'Escola')),
                'escola_endereco' => (string) ($unidade['endereco_completo'] ?? $unidade['endereco'] ?? ''),
                'escola_docs' => implode(' | ', $docs),
                'ano_letivo' => (string) ($turma['ano_letivo'] ?? $anoLetivo),
                'etapa' => $etapa,
                'serie' => $serie,
                'turma_nome' => (string) ($turma['nome'] ?? ''),
                'turno' => (string) ($turma['turno_label'] ?? ''),
                'organizacao' => (string) ($periodo['label'] ?? 'Ano letivo'),
                'encerramento' => $this->dataEncerramentoAta($linhas),
                'cidade_data' => trim(($cidade !== '' ? $cidade . ', ' : '') . $this->dataPorExtenso(date('Y-m-d'))),
                'diretor_nome' => (string) ($unidade['diretor_nome'] ?? ''),
                'secretario_nome' => (string) ($unidade['secretario_nome'] ?? ''),
                'siglas_cadastro' => $this->siglasDasMaterias($componentes),
                'glossario' => $this->glossarioDaAta($turma),
                'embutido' => false,
            ],
        ];
    }

    /**
     * @return array{html:string,orientacao:string,papel:string,numero:int,modelo_codigo:string,payload:array}
     */
    public function emitirBoletim(int $alunoId, int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero, ?int $usuarioId, ?array $configApp = null, bool $registrarEmissao = true): array
    {
        $payload = $this->montarFicha($alunoId, $turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        if ($payload === null) {
            throw new \RuntimeException('Não foi possível montar o boletim deste aluno.');
        }
        $modeloCodigo = '';
        try {
            // Decisão 30: o mesmo modelo que a emissão vai usar (antes, o da etapa era ignorado aqui).
            $modeloCodigo = $this->codigoDoModelo('boletim', is_array($payload['turma'] ?? null) ? $payload['turma'] : []);
        } catch (\Throwable $e) {
            $modeloCodigo = '';
        }
        if (QuadroBoletimSantaMariaService::codigoEhSantaMaria($modeloCodigo)) {
            $quadroSm = (new QuadroBoletimSantaMariaService($this->db))->montarHtml($alunoId, $anoLetivo);
            if ((int) ($quadroSm['linhas'] ?? 0) > 0) {
                $payload['quadro_notas_html'] = (string) ($quadroSm['html'] ?? '');
            } else {
                $payload['quadro_notas_html'] = ModeloDocumentoService::htmlQuadroDeLinhasBimestrais(
                    is_array($payload['componentes_ficha'] ?? null) ? $payload['componentes_ficha'] : []
                );
            }
        } else {
            $payload['quadro_notas_html'] = ModeloDocumentoService::htmlQuadroDeLinhasBimestrais(
                is_array($payload['componentes_ficha'] ?? null) ? $payload['componentes_ficha'] : []
            );
        }
        return $this->emitirDocumento('boletim', $payload, $usuarioId, $configApp, $alunoId, $turmaId, $registrarEmissao);
    }

    /**
     * @param array<string,mixed> $filtros
     * @return array{html:string,orientacao:string,papel:string,numero:int,modelo_codigo:string,payload:array,linhas:list}
     */
    public function emitirRelatorio(string $tipoRelatorio, int $turmaId, int $anoLetivo, string $periodoTipo, int $periodoNumero, ?int $usuarioId, ?array $configApp = null, array $filtros = [], bool $registrarEmissao = true): array
    {
        if (!isset(ResultadoAcademico::DOCUMENTO_TIPOS[$tipoRelatorio])) {
            $tipoRelatorio = 'relatorio_fechamento';
        }
        $preview = $this->homologacao->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $linhas = $this->filtrarRelatorio($preview['linhas'], $tipoRelatorio, $filtros);
        if ($tipoRelatorio === 'relatorio_classificacao') {
            usort($linhas, static function ($a, $b) {
                $ma = $a['avaliado']['media_final'] ?? $a['avaliado']['media'] ?? null;
                $mb = $b['avaliado']['media_final'] ?? $b['avaliado']['media'] ?? null;
                $fa = is_numeric($ma) ? (float) $ma : -1;
                $fb = is_numeric($mb) ? (float) $mb : -1;
                return $fb <=> $fa;
            });
        }
        $payload = [
            'turma' => $preview['turma'],
            'periodo' => $preview['periodo'],
            'resumo' => $preview['resumo'],
            'titulo_relatorio' => ResultadoAcademico::DOCUMENTO_TIPOS[$tipoRelatorio],
            'linhas' => $linhas,
            'tabela_html' => $this->tabelaRelatorioHtml($linhas, $tipoRelatorio),
        ];
        $out = $this->emitirDocumento($tipoRelatorio, $payload, $usuarioId, $configApp, null, $turmaId, $registrarEmissao);
        $out['linhas'] = $linhas;
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    public function filtrarRelatorio(array $linhas, string $tipo, array $filtros = []): array
    {
        $out = [];
        foreach ($linhas as $linha) {
            $sit = (string) ($linha['situacao'] ?? '');
            $ok = match ($tipo) {
                'relatorio_aprovados' => in_array($sit, ['aprovado', 'aprovado_recuperacao', 'aprovado_conselho', 'aproveitamento'], true),
                'relatorio_reprovados' => in_array($sit, ['reprovado_rendimento', 'reprovado_frequencia'], true),
                'relatorio_recuperacao' => in_array($sit, ['recuperacao', 'exame_final', 'progressao_parcial', 'dependencia'], true),
                'relatorio_frequencia' => true,
                'relatorio_desempenho' => true,
                'relatorio_classificacao' => true,
                'relatorio_pendencias' => !empty($linha['pendencias']),
                'relatorio_fechamento' => true,
                default => true,
            };
            if (!$ok) {
                continue;
            }
            $out[] = $linha;
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{html:string,orientacao:string,papel:string,numero:int,modelo_codigo:string,payload:array}
     */
    private function emitirDocumento(string $tipo, array $payload, ?int $usuarioId, ?array $configApp, ?int $alunoId, ?int $turmaId, bool $registrarEmissao = true): array
    {
        $periodo = $payload['periodo'] ?? [];
        $anoLetivo = (int) ($periodo['ano_letivo'] ?? date('Y'));
        $turmaEmissao = is_array($payload['turma'] ?? null) ? $payload['turma'] : [];
        $modeloCodigo = $this->codigoDoModelo($tipo, $turmaEmissao);
        $oficial = $this->ehEmissaoOficial($tipo, $payload);
        $numero = ($oficial && $registrarEmissao) ? $this->model->proximoNumeroEmissao($tipo, $anoLetivo) : 0;
        $vars = $this->varsDoPayload($payload, $tipo, $numero, $anoLetivo);
        if ($oficial && !$registrarEmissao) {
            $vars['numero'] = '—';
        }
        $render = $this->renderComModelo($modeloCodigo, $vars, $tipo, $payload, $configApp);

        $canonical = json_encode([
            'tipo' => $tipo,
            'payload' => $this->payloadResumo($payload),
            'modelo' => $modeloCodigo,
            'numero' => $numero,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $hash = is_string($canonical) ? hash('sha256', $canonical) : null;

        if ($oficial && $registrarEmissao) {
            $this->model->registrarEmissao([
                'tipo' => $tipo,
                'modelo_codigo' => $modeloCodigo,
                'aluno_id' => $alunoId,
                'turma_id' => $turmaId,
                'resultado_id' => $payload['_resultado_id'] ?? $payload['resultado_id'] ?? null,
                'ano_letivo' => $anoLetivo,
                'periodo_tipo' => $periodo['tipo'] ?? null,
                'periodo_numero' => $periodo['numero'] ?? null,
                'numero' => $numero,
                'hash_validacao' => $hash,
                'snapshot_json' => $canonical,
                'emitido_por' => $usuarioId,
            ]);
        }

        $html = (string) ($render['html'] ?? '');
        if (!$oficial && $tipo !== 'ata_completa') {
            $faixa = '<div style="border:2px dashed #b45309;background:#fffbeb;color:#92400e;padding:8px 12px;margin-bottom:16px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;text-align:center">Rascunho — sem valor oficial</div>';
            $comFaixa = preg_replace('/<body[^>]*>/i', '$0' . $faixa, $html, 1);
            $html = is_string($comFaixa) ? $comFaixa : $faixa . $html;
        }

        return [
            'html' => $html,
            'orientacao' => $render['orientacao'],
            'papel' => $render['papel'] ?? 'A4',
            'numero' => $numero,
            'modelo_codigo' => $modeloCodigo,
            'payload' => $payload,
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{html:string,orientacao:string,papel:string}
     */
    private function renderComModelo(string $codigo, array $vars, string $tipo, array $payload, ?array $configApp): array
    {
        $unidade = is_array($payload['unidade'] ?? null) ? $payload['unidade'] : null;
        if (trim((string) ($vars['logo_html'] ?? '')) === '') {
            $svcLogo = new \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService($this->db);
            $vars['logo_html'] = $svcLogo->logoHtmlInstitucional($unidade, $configApp);
        }
        if (str_contains((string) ($vars['tabela_html'] ?? ''), '<!--LOGO-->')) {
            $vars['tabela_html'] = str_replace('<!--LOGO-->', (string) ($vars['logo_html'] ?? ''), (string) $vars['tabela_html']);
        }
        if ($tipo === 'ata_completa') {
            return [
                'html' => (string) ($vars['tabela_html'] ?? ''),
                'orientacao' => 'landscape',
                'papel' => 'A4',
            ];
        }
        $modelo = $this->buscarModelo($codigo);
        $layoutSalvo = is_array($modelo) && (new \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService($this->db))->modeloTemEstruturaVisual($modelo);
        if ($tipo === 'ata_completa' && !is_array($modelo)) {
            $modelo = $this->modeloSugerido($codigo);
            $layoutSalvo = is_array($modelo);
        }
        if (($tipo === 'ata_completa' || $layoutSalvo) && is_array($modelo)) {
            $svc = new \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService($this->db);
            if ($tipo === 'boletim') {
                $vars = $svc->aplicarFonteBoletimDoModelo($modelo, $vars, (int) ($payload['aluno']['id'] ?? 0), (int) ($payload['turma']['id'] ?? 0), (int) ($payload['periodo']['ano_letivo'] ?? 0));
            }
            $html = $svc->renderHtml($modelo, $vars, \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService::estiloDoModelo($modelo), $configApp);

            return [
                'html' => $html,
                'orientacao' => $tipo === 'ata_completa' ? 'landscape' : $svc->orientacaoDompdf($modelo),
                'papel' => $svc->papelDompdf($modelo),
            ];
        }
        if ($tipo === 'ata_resultados' || $tipo === 'ficha_individual') {
            return [
                'html' => $this->renderFallbackPhp($tipo, $payload, $vars),
                'orientacao' => 'portrait',
                'papel' => 'A4',
            ];
        }
        $modelo = $this->buscarModelo($codigo);
        if ($modelo) {
            $svc = new \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService($this->db);
            if ($tipo === 'boletim') {
                $vars = $svc->aplicarFonteBoletimDoModelo($modelo, $vars, (int) ($payload['aluno']['id'] ?? 0), (int) ($payload['turma']['id'] ?? 0), (int) ($payload['periodo']['ano_letivo'] ?? 0));
            }
            $html = $svc->renderHtml($modelo, $vars, \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService::estiloDoModelo($modelo), $configApp);
            return [
                'html' => $html,
                'orientacao' => $svc->orientacaoDompdf($modelo),
                'papel' => $svc->papelDompdf($modelo),
            ];
        }
        return [
            'html' => $this->renderFallbackPhp($tipo, $payload, $vars),
            'orientacao' => in_array($tipo, ['ata_resultados', 'boletim', 'historico'], true)
                || str_starts_with($tipo, 'relatorio_')
                ? 'landscape'
                : 'portrait',
            'papel' => 'A4',
        ];
    }

    /**
     * O código do modelo de um documento oficial. Boletim (decisão 30): a escolha única de
     * ModeloDocumentoService::codigoDoBoletim, a mesma do PDF da Vida escolar; sem escolha, o padrão.
     * Os demais: o modelo da etapa, senão o escolhido em Layouts, senão o padrão.
     *
     * @param array<string,mixed> $turma
     */
    private function codigoDoModelo(string $tipo, array $turma): string
    {
        $cursoId = (int) ($turma['curso_novo_id'] ?? 0);
        $serieId = (int) ($turma['serie_id'] ?? 0);
        if ($tipo === 'boletim') {
            try {
                $codigo = (new \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService($this->db))->codigoDoBoletim($cursoId, $serieId);
            } catch (\Throwable $e) {
                $codigo = null;
            }
            return $codigo ?? (string) (ResultadoAcademico::LAYOUT_PADRAO['boletim'] ?? 'resultado_boletim_padrao');
        }
        $codigoEtapa = $this->codigoModeloDaEtapa($tipo, $cursoId, $serieId);

        return $codigoEtapa !== null && $codigoEtapa !== '' ? $codigoEtapa : $this->model->getLayoutCodigo($tipo);
    }

    private function codigoModeloDaEtapa(string $tipo, int $cursoId, int $serieId): ?string
    {
        try {
            $svc = new \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService($this->db);
            return $svc->codigoParaEmissao($tipo, $cursoId, $serieId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    private function modeloSugerido(string $codigo): ?array
    {
        $estrutura = EstruturaDocumentosOficiais::paraCodigo($codigo);
        if (!is_array($estrutura)) {
            return null;
        }
        $paisagem = (($estrutura['page']['orientation'] ?? '') === 'landscape');

        return [
            'codigo' => $codigo,
            'nome' => $codigo,
            'orientacao' => $paisagem ? 'paisagem' : 'retrato',
            'formato_papel' => 'a4',
            'estrutura_json' => json_encode($estrutura, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    private function buscarModelo(string $codigo): ?array
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return null;
        }
        try {
            $svc = new \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService($this->db);
            return $svc->findByCodigo($codigo);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,string> $vars
     */
    private function renderFallbackPhp(string $tipo, array $payload, array $vars): string
    {
        $file = match (true) {
            $tipo === 'ficha_individual' => 'ficha.php',
            $tipo === 'ata_resultados' => 'ata.php',
            $tipo === 'ata_completa' => 'ata_completa.php',
            $tipo === 'boletim' => 'boletim.php',
            default => 'relatorio.php',
        };
        $path = __DIR__ . '/../Views/admin/resultados-finais/pdf/' . $file;
        if (!is_file($path)) {
            return '<p>Template indisponível.</p>';
        }
        ob_start();
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        require $path;
        return (string) ob_get_clean();
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,string>
     */
    private function varsDoPayload(array $payload, string $tipo, int $numero, int $anoLetivo): array
    {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $aluno = is_array($payload['aluno'] ?? null) ? $payload['aluno'] : [];
        $turma = is_array($payload['turma'] ?? null) ? $payload['turma'] : [];
        $periodo = is_array($payload['periodo'] ?? null) ? $payload['periodo'] : [];
        $avaliado = is_array($payload['avaliado'] ?? null) ? $payload['avaliado'] : [];
        $freq = is_array($payload['frequencia'] ?? null) ? $payload['frequencia'] : [];
        $unidade = is_array($payload['unidade'] ?? null) ? $payload['unidade'] : [];
        $resumo = is_array($payload['resumo'] ?? null) ? $payload['resumo'] : [];

        $freqTxt = isset($freq['percentual']) && is_numeric($freq['percentual'])
            ? number_format((float) $freq['percentual'], 1, ',', '.') . '%'
            : '—';

        $quadro = $payload['quadro_notas_html'] ?? $this->quadroNotasHtml($payload['componentes'] ?? []);
        $tabela = $payload['tabela_html'] ?? '';
        $historicoHtml = $payload['historico_html'] ?? $payload['trajetoria_html'] ?? '';
        $alunoId = (int) ($aluno['id'] ?? 0);
        if ($historicoHtml === '' && $alunoId > 0) {
            $historicoHtml = $this->trajetoriaHtml($alunoId);
        }

        $mae = trim((string) ($aluno['nome_mae'] ?? ''));
        $pai = trim((string) ($aluno['nome_pai'] ?? ''));
        $filiacao = trim(implode(' / ', array_filter([$mae, $pai], static fn ($v) => $v !== '')));
        $etapa = (string) ($turma['curso_nome'] ?? $turma['serie_nome'] ?? $turma['serie'] ?? '');
        $cargaTotal = $this->somarCargaHoraria($payload);
        $slugEscola = strtoupper((string) preg_replace('/[^A-Z0-9]+/i', '-', (string) ($unidade['nome_fantasia'] ?? $unidade['nome'] ?? 'EDUCA')));
        if ($slugEscola === '') {
            $slugEscola = 'EDUCA';
        }
        $codigoValidacao = $slugEscola . '-' . $anoLetivo . '-' . ($aluno['ra'] ?? $aluno['codigo_aluno'] ?? $numero);

        $cidade = trim((string) ($unidade['cidade'] ?? $unidade['cidade_nome'] ?? ''));
        $cidadeData = trim((string) ($payload['cidade_data'] ?? ''));
        if ($cidadeData === '') {
            $cidadeData = ($cidade !== '' ? $cidade . ', ' : '') . $this->dataPorExtenso(date('Y-m-d'));
        }

        return [
            'escola_nome' => $esc($unidade['razao_social'] ?? $unidade['nome'] ?? (class_exists('LayoutHelper') ? LayoutHelper::getSystemTitle() : 'Escola')),
            'escola_cnpj' => !empty($unidade['cnpj']) ? $esc('CNPJ ' . $unidade['cnpj']) : '',
            'escola_inep' => !empty($unidade['inep']) ? $esc('Código INEP ' . $unidade['inep']) : '',
            'escola_unidade' => $esc($unidade['nome'] ?? $unidade['nome_fantasia'] ?? ''),
            'escola_endereco' => $esc($unidade['endereco_completo'] ?? $unidade['endereco'] ?? ''),
            'escola_telefone' => $esc(trim((string) ($unidade['telefone'] ?? '')) ?: '—'),
            'escola_municipio' => $esc(trim((string) ($unidade['cidade'] ?? $unidade['municipio'] ?? '')) ?: '—'),
            'escola_nre' => $esc(trim((string) ($unidade['nre'] ?? '')) ?: '—'),
            'entidade_mantenedora' => $esc(trim((string) ($unidade['mantenedora'] ?? $unidade['razao_social'] ?? '')) ?: '—'),
            'escola_docs' => $esc(trim(implode(' | ', array_filter([
                !empty($unidade['cnpj']) ? 'CNPJ ' . $unidade['cnpj'] : '',
                !empty($unidade['inep']) ? 'Código INEP ' . $unidade['inep'] : '',
            ])))),
            'aluno_nome' => $esc($aluno['nome'] ?? ''),
            'aluno_codigo' => $esc(trim((string) ($aluno['codigo_aluno'] ?? '')) ?: '—'),
            'aluno_ra' => $esc(trim((string) ($aluno['ra'] ?? '')) ?: '—'),
            'aluno_rg' => $esc(trim((string) ($aluno['rg'] ?? '')) ?: '—'),
            'aluno_sexo' => $esc($this->rotuloSexoDocumento((string) ($aluno['sexo'] ?? ''))),
            'aluno_pais' => $esc(trim((string) ($aluno['pais'] ?? $aluno['pais_origem'] ?? '')) ?: 'Brasil'),
            'aluno_cpf' => $esc(\App\Helpers\StudentFormHelper::formatCpfDisplay((string) ($aluno['cpf'] ?? ''))),
            'aluno_data_nasc' => $this->fmtData($aluno['data_nasc'] ?? null),
            'aluno_filiacao' => $esc($filiacao !== '' ? $filiacao : '—'),
            'aluno_naturalidade' => $esc($aluno['naturalidade'] ?? '—'),
            'aluno_nacionalidade' => $esc($aluno['nacionalidade'] ?? 'Brasileira'),
            'aluno_nasc_frase' => !empty($aluno['data_nasc']) ? $esc(', nascido(a) em ' . $this->fmtData($aluno['data_nasc'])) : '',
            'turma_nome' => $esc($turma['nome'] ?? ''),
            'serie' => $esc($turma['serie_nome'] ?? $turma['serie'] ?? $turma['turma_serie'] ?? ''),
            'curso_nome' => $esc($turma['curso_nome'] ?? ''),
            'etapa' => $esc($etapa !== '' ? $etapa : ($turma['serie_nome'] ?? $turma['serie'] ?? '—')),
            'turno' => $esc($turma['turno_label'] ?? $this->rotuloTurno((string) ($turma['turno'] ?? ''))),
            'organizacao' => $esc($etapa !== '' ? $etapa : ($turma['serie_nome'] ?? $turma['serie'] ?? '—')),
            'numero_chamada' => $esc(trim((string) ($payload['numero_chamada'] ?? $aluno['numero_chamada'] ?? '')) ?: '—'),
            'situacao_matricula' => $esc($payload['situacao_matricula_label'] ?? '—'),
            'ano_letivo' => (string) $anoLetivo,
            'periodo_label' => $esc($periodo['label'] ?? 'Ano letivo'),
            'situacao_final' => $esc($this->rotuloDocumento($avaliado, $payload, !str_starts_with($tipo, 'ata'))),
            'frequencia_percentual' => $esc($freqTxt),
            'quadro_notas_html' => is_string($quadro) ? $quadro : '',
            'tabela_html' => is_string($tabela) ? $tabela : '',
            'historico_html' => is_string($historicoHtml) ? $historicoHtml : '',
            'trajetoria_html' => is_string($historicoHtml) ? $historicoHtml : '',
            'titulo_relatorio' => $esc($payload['titulo_relatorio'] ?? ResultadoAcademico::DOCUMENTO_TIPOS[$tipo] ?? 'Relatório'),
            'observacoes' => $esc($payload['observacoes'] ?? ''),
            'data_hoje' => date('d/m/Y'),
            'data_extenso' => $esc($this->dataPorExtenso(date('Y-m-d'))),
            'numero' => $numero > 0 ? (string) $numero : 'prévia',
            'ano' => (string) $anoLetivo,
            'cidade_data' => $esc($cidadeData),
            'diretor_nome' => $esc($unidade['diretor_nome'] ?? 'Diretor(a) Escolar'),
            'secretario_nome' => $esc($unidade['secretario_nome'] ?? 'Secretário(a) Escolar'),
            'assinante_nome' => $esc($unidade['diretor_nome'] ?? ''),
            'assinante_cargo' => 'Direção',
            'total_alunos' => (string) (int) ($resumo['total'] ?? 0),
            'total_homologados' => (string) (int) ($resumo['homologados'] ?? 0),
            'total_pendencias' => (string) (int) ($resumo['pendencias'] ?? 0),
            'ata_totais' => $esc((string) ($payload['ata_totais'] ?? '')),
            'carga_horaria_total' => $esc($cargaTotal),
            'proxima_serie' => $esc((string) ($payload['proxima_serie'] ?? '—')),
            'dias_letivos' => $esc((string) ($payload['dias_letivos'] ?? '—')),
            'conselho_label' => $esc((string) ($payload['conselho_label'] ?? (!empty($payload['_homologado']) ? 'Homologado' : '—'))),
            'codigo_validacao' => $esc($codigoValidacao),
            'logo_html' => '',
            '_grade_fonte' => $this->fonteGrade($payload),
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function enriquecerAluno(array $payload, int $alunoId): array
    {
        $aluno = $this->declarations->getAluno($alunoId);
        if ($aluno) {
            $payload['aluno'] = array_merge($payload['aluno'] ?? [], $aluno);
            $payload['unidade'] = $this->declarations->getUnidadeForAluno($aluno) ?: [];
        }
        if (empty($payload['quadro_notas_html'])) {
            $payload['quadro_notas_html'] = $this->quadroNotasHtml($payload['componentes'] ?? []);
        }
        return $payload;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function enriquecerCabecalhoAcademico(array $payload, int $alunoId, int $turmaId, int $anoLetivo): array
    {
        $turma = $this->db->fetch(
            'SELECT t.*, c.nome AS curso_nome, s.nome AS serie_nome
             FROM turmas t
             LEFT JOIN curso c ON c.id = t.curso_novo_id
             LEFT JOIN serie s ON s.id = t.serie_id
             WHERE t.id = :id LIMIT 1',
            ['id' => $turmaId]
        ) ?: (is_array($payload['turma'] ?? null) ? $payload['turma'] : []);
        $payload['turma'] = array_merge($payload['turma'] ?? [], $turma);
        $payload['turma']['turno_label'] = $this->rotuloTurno((string) ($turma['turno'] ?? ''));
        $payload['turma']['curso_nome'] = (string) ($turma['curso_nome'] ?? $payload['turma']['curso_nome'] ?? '');
        $payload['turma']['serie_nome'] = (string) ($turma['serie_nome'] ?? $turma['serie'] ?? $payload['turma']['serie'] ?? '');

        $matricula = $this->matriculaDoAno($alunoId, $turmaId, $anoLetivo);
        $payload['matricula'] = $matricula;
        $status = (string) ($matricula['status'] ?? '');
        if ($status === '' && !empty($payload['aluno']['transferido'])) {
            $status = 'transferido';
        }
        if ($status === '') {
            $status = 'ativa';
        }
        $payload['situacao_matricula'] = $status;
        $payload['situacao_matricula_label'] = $this->rotuloMatricula($status);

        $unidade = is_array($payload['unidade'] ?? null) ? $payload['unidade'] : [];
        $end = trim(implode(', ', array_filter([
            trim((string) ($unidade['endereco'] ?? '')),
            trim((string) ($unidade['numero'] ?? '')),
            trim((string) ($unidade['bairro'] ?? '')),
            trim((string) ($unidade['cidade'] ?? '')),
            trim((string) ($unidade['uf'] ?? '')),
        ], static fn ($v) => $v !== '')));
        $payload['unidade']['endereco_completo'] = $end;

        return $payload;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function matriculaDoAno(int $alunoId, int $turmaId, int $anoLetivo): ?array
    {
        try {
            $row = $this->db->fetch(
                "SELECT m.id, m.status, m.data_entrada, m.data_saida, al.ano AS ano_letivo
                 FROM matricula m
                 INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id
                 WHERE m.aluno_id = :aluno AND m.turma_id = :turma AND al.ano = :ano
                 ORDER BY m.id DESC LIMIT 1",
                ['aluno' => $alunoId, 'turma' => $turmaId, 'ano' => $anoLetivo]
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param array<string,mixed> $payload
     * @return list<array<string,mixed>>
     */
    /**
     * Contexto da regra do ano. Trimestre, bimestre e semestre cabem em periodo_tipo ano.
     *
     * @param array<string,mixed> $turma
     * @return array<string,mixed>
     */
    public static function contextoRegraDaFicha(array $turma, int $anoLetivo, int $alunoId = 0): array
    {
        return ResultadoHomologacaoService::contextoDaRegra(
            $turma,
            $anoLetivo,
            ['tipo' => 'ano', 'numero' => 0],
            $alunoId
        );
    }

    /**
     * A coluna de nota da ficha do ano é a nota final do fechamento, componente a componente.
     * Ano aberto permanece Cursando. Homologado conserva o rótulo e a nota do snapshot.
     *
     * @param list<array<string,mixed>> $componentes
     * @return list<array<string,mixed>>
     */
    public static function linhasDaFichaPeloFechamento(array $componentes, bool $homologado): array
    {
        $linhas = [];
        foreach ($componentes as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            $nome = trim((string) ($comp['materia_nome'] ?? $comp['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $nf = is_numeric($comp['media_final'] ?? null) ? (float) $comp['media_final'] : null;
            $media = is_numeric($comp['media'] ?? null) ? (float) $comp['media'] : null;
            $nota = $nf ?? $media;
            // Saída oficial mostra só a nota que entrou na conta: RF de quem não foi convocado fica fora.
            $rf = is_numeric($comp['recuperacao'] ?? null) ? (float) $comp['recuperacao'] : null;
            if (array_key_exists('rf_convocado', $comp) && $comp['rf_convocado'] === false) {
                $rf = null;
            }
            $temPeriodos = is_array($comp['medias_periodo'] ?? null) && $comp['medias_periodo'] !== [];
            $linhas[] = [
                'materia_id' => (int) ($comp['materia_id'] ?? 0),
                'materia_nome' => $nome,
                // Com as médias dos períodos do fechamento, "Média" é a MA e "Final" a NF.
                'media' => $temPeriodos ? ($media ?? $nota) : $nota,
                'media_final' => $nota,
                'medias_periodo' => $temPeriodos ? $comp['medias_periodo'] : [],
                'recuperacao' => $rf,
                'situacao' => $homologado ? (string) ($comp['situacao'] ?? '') : 'cursando',
                'rotulo' => $homologado ? (string) (($comp['rotulo'] ?? '') !== '' ? $comp['rotulo'] : '—') : 'Cursando',
            ];
        }

        return $linhas;
    }

    /**
     * Troca a média recalculada dos trimestres pela nota do fechamento.
     * O boletim Colag permanece no caminho que já tinha.
     *
     * @param list<array<string,mixed>> $linhas
     * @param array<string,mixed> $payload
     * @param array<int,int> $mapaPai filha => mãe
     * @param array<int,array<string,mixed>> $notasPorComponente notas por período antes de juntar na mãe
     * @return list<array<string,mixed>>
     */
    private function publicarNotaDoFechamento(array $linhas, array $payload, array $mapaPai = [], array $notasPorComponente = []): array
    {
        if (\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
            return $linhas;
        }

        return self::linhasDaFicha($linhas, $payload, $mapaPai, $notasPorComponente);
    }

    /**
     * Linhas da ficha individual: as da matriz (nome oficial, CH, faltas) com a nota e a
     * situação do fechamento. Quando a matriz tem a área (ex.: Língua Portuguesa) e o
     * fechamento tem as partes, a área fica com o nome e a CH, sem nota própria até a regra
     * da área (C3), e cada parte vem logo abaixo com as notas dos períodos dela.
     *
     * @param list<array<string,mixed>> $linhas
     * @param array<string,mixed> $payload
     * @param array<int,int> $mapaPai filha => mãe
     * @param array<int,array<string,mixed>> $notasPorComponente id => ['bimestres' => [n => ['media' => x]]]
     * @return list<array<string,mixed>>
     */
    public static function linhasDaFicha(array $linhas, array $payload, array $mapaPai = [], array $notasPorComponente = []): array
    {
        $componentes = is_array($payload['componentes'] ?? null) ? $payload['componentes'] : [];
        $homologado = ($payload['status'] ?? '') === 'homologado' || !empty($payload['_homologado']);
        $oficiais = self::linhasDaFichaPeloFechamento($componentes, $homologado);
        if ($oficiais === []) {
            return $linhas;
        }
        $porId = [];
        $porNome = [];
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $id = (int) ($linha['materia_id'] ?? 0);
            if ($id > 0 && !isset($porId[$id])) {
                $porId[$id] = $linha;
            }
            $nome = mb_strtolower(trim((string) ($linha['materia_nome'] ?? '')));
            if ($nome !== '' && !isset($porNome[$nome])) {
                $porNome[$nome] = $linha;
            }
        }
        $vazia = [
            'aulas_semana' => null, 'carga_prevista' => null, 'carga_cumprida' => null, 'carga_horaria' => null,
            'b1' => null, 'b2' => null, 'b3' => null, 'b4' => null, 't1' => null, 't2' => null, 't3' => null,
            's1' => null, 's2' => null, 'faltas' => null, 'frequencia_percentual' => null, 'frequencia_decisao' => null,
        ];
        $saida = [];
        $areas = [];
        foreach ($oficiais as $oficial) {
            $id = (int) ($oficial['materia_id'] ?? 0);
            $nome = mb_strtolower(trim((string) ($oficial['materia_nome'] ?? '')));
            $base = $porId[$id] ?? $porNome[$nome] ?? null;
            $mae = (int) ($mapaPai[$id] ?? 0);
            if ($base === null && $mae > 0 && isset($porId[$mae])) {
                // Parte de uma área da matriz: notas dos períodos da própria parte.
                $base = $vazia;
                $bims = is_array($notasPorComponente[$id]['bimestres'] ?? null) ? $notasPorComponente[$id]['bimestres'] : [];
                foreach (['b' => [1, 2, 3, 4], 't' => [1, 2, 3], 's' => [1, 2]] as $prefixo => $numeros) {
                    foreach ($numeros as $n) {
                        $v = $bims[$n]['media'] ?? null;
                        $base[$prefixo . $n] = is_numeric($v) ? (float) $v : null;
                    }
                }
                $base['eh_grupo_filho'] = true;
                $base['grupo_pai_id'] = $mae;
                $areas[$mae] = true;
            }
            $base = $base ?? $vazia;
            $base['materia_id'] = $id > 0 ? $id : (int) ($base['materia_id'] ?? 0);
            $base['materia_nome'] = $oficial['materia_nome'];
            $base['media'] = $oficial['media'];
            $base['media_final'] = $oficial['media_final'];
            $base['recuperacao'] = $oficial['recuperacao'];
            foreach ($oficial['medias_periodo'] as $numero => $mf) {
                foreach (['b', 't', 's'] as $prefixo) {
                    $base[$prefixo . (int) $numero] = is_numeric($mf) ? (float) $mf : null;
                }
            }
            $base['situacao'] = $oficial['situacao'];
            $base['rotulo'] = $oficial['rotulo'];
            $saida[] = $base;
        }
        $jaNaSaida = array_flip(array_map(static fn ($l) => (int) ($l['materia_id'] ?? 0), $saida));
        foreach (array_keys($areas) as $mae) {
            if (isset($jaNaSaida[$mae])) {
                continue;
            }
            $area = $porId[$mae];
            foreach (['b1', 'b2', 'b3', 'b4', 't1', 't2', 't3', 's1', 's2', 'media', 'media_final', 'recuperacao'] as $campo) {
                $area[$campo] = null;
            }
            $area['situacao'] = '';
            $area['rotulo'] = '—';
            $area['eh_grupo_pai'] = true;
            $saida[] = $area;
        }
        // Ordem por nome; as partes ficam logo depois da área.
        $nomePorId = [];
        foreach ($saida as $l) {
            $nomePorId[(int) ($l['materia_id'] ?? 0)] = (string) ($l['materia_nome'] ?? '');
        }
        $chave = static function (array $l) use ($nomePorId): array {
            $mae = (int) ($l['grupo_pai_id'] ?? 0);
            $grupo = $mae > 0 ? ($nomePorId[$mae] ?? '') : (string) ($l['materia_nome'] ?? '');

            return [mb_strtolower($grupo), $mae > 0 ? 1 : 0, mb_strtolower((string) ($l['materia_nome'] ?? ''))];
        };
        usort($saida, static function ($a, $b) use ($chave): int {
            [$ga, $pa, $na] = $chave($a);
            [$gb, $pb, $nb] = $chave($b);

            return strcmp($ga, $gb) ?: ($pa <=> $pb) ?: strcmp($na, $nb);
        });

        return $saida;
    }

    private ?FrequencyService $frequenciaOficial = null;

    /** Item 6: a ficha lê a frequência oficial, a mesma do fechamento. */
    private function frequencia(): FrequencyService
    {
        return $this->frequenciaOficial ??= new \App\Modulos\Presenca\Services\FrequenciaOficialService();
    }

    private function montarComponentesFicha(int $alunoId, int $turmaId, int $anoLetivo, array $payload): array
    {
        $periodo = is_array($payload['periodo'] ?? null) ? $payload['periodo'] : [];
        $inicio = (string) ($periodo['inicio'] ?? '');
        $fim = (string) ($periodo['fim'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) !== 1) {
            $intervalo = $this->homologacao->intervaloAnual($anoLetivo);
            $inicio = $intervalo['inicio'];
            $fim = $intervalo['fim'];
        }

        $notas = $this->notasBimestraisAluno($alunoId, $turmaId, $anoLetivo);
        $freqs = $this->frequencia()->alunoPorComponente($alunoId, $turmaId, $inicio, $fim);
        foreach ($freqs as $midFreq => $freqItem) {
            $totalAulas = (int) ($freqItem['total_aulas'] ?? 0);
            $presencas = (int) ($freqItem['presencas'] ?? 0);
            $freqs[$midFreq]['faltas'] = max(0, $totalAulas - $presencas);
        }
        $cargas = $this->cargaDaMatriz((int) ($payload['turma']['matriz_curricular_id'] ?? 0));
        $diasLetivos = (int) ($cargas['_dias'] ?? 200);
        unset($cargas['_duracao'], $cargas['_dias']);
        $mapaPai = $this->mapaPaiPorFilho();
        $notasPorComponente = $notas;
        $notas = $this->agruparNotasNoOficial($notas, $cargas, $mapaPai);
        $freqs = $this->agruparFrequenciaNoOficial($freqs, $cargas, $mapaPai);
        $listaFreq = [];
        foreach ($freqs as $midFreq => $freqItem) {
            $listaFreq[] = [
                'chave' => (int) $midFreq,
                'aulas' => (int) ($freqItem['total_aulas'] ?? 0),
                'faltas' => (int) ($freqItem['faltas'] ?? 0),
            ];
        }
        $regraFicha = $this->regraDaFicha($payload, $alunoId, $turmaId, $anoLetivo);
        $modoFreq = (string) (\App\Modulos\Fechamento\Services\CalculoResultadoService::regraDoCadastro($regraFicha)['frequencia_modo'] ?? 'total');
        $freqSeparada = \App\Modulos\Fechamento\Services\CalculoResultadoService::separarFrequencias($listaFreq, $modoFreq);

        $externas = (new \App\Modulos\VidaEscolar\Services\VidaEscolarService())->notasExternasPorMateria($alunoId, $anoLetivo);
        foreach ($externas as $id => $periodos) {
            $oficial = $this->idOficialNaCarga((int) $id, $cargas, $mapaPai);
            foreach ($periodos as $numero => $nota) {
                if ($oficial > 0 && is_numeric($nota) && !isset($notas[$oficial]['bimestres'][$numero]['media'])) {
                    $notas[$oficial]['bimestres'][$numero]['media'] = (float) $nota;
                }
            }
        }
        $nomes = [];
        foreach ($payload['componentes'] ?? [] as $c) {
            $mid = $this->idOficialNaCarga((int) ($c['materia_id'] ?? 0), $cargas, $mapaPai);
            if ($mid > 0) {
                $nomes[$mid] = (string) ($cargas[$mid]['nome'] ?? $c['materia_nome'] ?? 'Componente');
            }
        }
        $temMatriz = false;
        foreach ($cargas as $midCarga => $infoCarga) {
            if (is_int($midCarga) || (is_string($midCarga) && ctype_digit((string) $midCarga))) {
                $temMatriz = true;
                break;
            }
        }
        foreach ($notas as $mid => $info) {
            $mid = (int) $mid;
            if ($temMatriz && !isset($cargas[$mid])) {
                continue;
            }
            if (!isset($nomes[$mid])) {
                $nomes[$mid] = (string) ($info['nome'] ?? 'Componente');
            }
        }
        foreach ($cargas as $mid => $info) {
            if (!is_int($mid) && !ctype_digit((string) $mid)) {
                continue;
            }
            $mid = (int) $mid;
            if (!isset($nomes[$mid])) {
                $nomes[$mid] = (string) ($info['nome'] ?? 'Componente');
            }
        }

        $linhas = [];
        foreach ($nomes as $mid => $nome) {
            $bims = $notas[$mid]['bimestres'] ?? [];
            $mediasBim = [];
            $rec = null;
            for ($b = 1; $b <= 4; $b++) {
                if (isset($bims[$b]) && is_numeric($bims[$b]['media'])) {
                    $mediasBim[] = (float) $bims[$b]['media'];
                }
                if (isset($bims[$b]['recuperacao']) && is_numeric($bims[$b]['recuperacao'])) {
                    $rec = (float) $bims[$b]['recuperacao'];
                }
            }
            $mediaAnual = null;
            if (isset($notas[$mid]['media_anual']) && is_numeric($notas[$mid]['media_anual'])) {
                $mediaAnual = (float) $notas[$mid]['media_anual'];
            } elseif ($mediasBim !== []) {
                $mediaAnual = round(array_sum($mediasBim) / count($mediasBim), 2);
            }
            $recAno = null;
            if (isset($notas[$mid]['recuperacao_anual']) && is_numeric($notas[$mid]['recuperacao_anual'])) {
                $recAno = (float) $notas[$mid]['recuperacao_anual'];
            } elseif ($rec !== null) {
                $recAno = $rec;
            }
            $freq = $freqs[$mid] ?? null;
            $temAulaFreq = is_array($freq) && (int) ($freq['total_aulas'] ?? 0) > 0;
            if (!$temAulaFreq) {
                $freq = null;
            }
            $freqColuna = $freqSeparada['por_chave'][$mid] ?? (is_array($freq) ? ($freq['percentual'] ?? null) : null);
            $aulasSemana = (int) ($cargas[$mid]['aulas_semana'] ?? 0);
            $semanas = $diasLetivos > 0 ? (int) max(1, round($diasLetivos / 5)) : 40;
            $chPrevista = $aulasSemana > 0 ? $aulasSemana * $semanas : null;
            $chCumprida = is_array($freq) ? (int) $freq['total_aulas'] : null;
            $snap = null;
            foreach ($payload['componentes'] ?? [] as $c) {
                $cid = $this->idOficialNaCarga((int) ($c['materia_id'] ?? 0), $cargas, $mapaPai);
                if ($cid === (int) $mid) {
                    $snap = $c;
                    break;
                }
            }
            $homologado = ($payload['status'] ?? '') === 'homologado';
            $freqGeral = $freqSeparada['decisao'];
            if ($homologado && is_array($snap) && is_numeric($snap['frequencia_percentual'] ?? null)) {
                $freqColuna = (float) $snap['frequencia_percentual'];
            }
            if ($homologado && is_array($payload['frequencia'] ?? null) && is_numeric($payload['frequencia']['percentual'] ?? null)) {
                $freqGeral = (float) $payload['frequencia']['percentual'];
            } elseif ($freqGeral === null && is_array($payload['frequencia'] ?? null) && is_numeric($payload['frequencia']['percentual'] ?? null)) {
                $freqGeral = (float) $payload['frequencia']['percentual'];
            }
            $avaliadoComp = $this->avaliarComponenteFicha($payload, $alunoId, $turmaId, $anoLetivo, $mediaAnual, $recAno, $freqGeral);
            $nfServico = null;
            if (!$homologado && is_array($regraFicha) && !\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
                $periodosCalc = [];
                for ($b = 1; $b <= 4; $b++) {
                    if (!isset($bims[$b]['media']) || !is_numeric($bims[$b]['media'])) {
                        continue;
                    }
                    $periodosCalc[$b] = [
                        'media' => (float) $bims[$b]['media'],
                        'recuperacao' => isset($bims[$b]['recuperacao']) && is_numeric($bims[$b]['recuperacao'])
                            ? (float) $bims[$b]['recuperacao']
                            : null,
                    ];
                }
                if ($periodosCalc !== []) {
                    $regraCalc = \App\Modulos\Fechamento\Services\CalculoResultadoService::regraDoCadastro(
                        $regraFicha,
                        $this->homologacao->recuperacoesDa((int) ($regraFicha['id'] ?? 0))
                    );
                    $fechado = \App\Modulos\Fechamento\Services\NotaFinalSaida::daFicha($regraCalc, $periodosCalc, $recAno);
                    if ($fechado['ma'] !== null) {
                        $mediaAnual = $fechado['ma'];
                    }
                    $nfServico = $fechado['nf'];
                }
            }
            // Ano ainda aberto: nunca "Aprovado após recuperação" com média abaixo do mínimo.
            $situacaoLinha = $homologado
                ? ($avaliadoComp['situacao'] ?? ($snap['situacao'] ?? null))
                : 'cursando';
            $rotuloLinha = $homologado
                ? ($avaliadoComp['rotulo'] ?? ($snap['rotulo'] ?? '—'))
                : 'Cursando';
            $linhaFicha = [
                'materia_id' => $mid,
                'materia_nome' => $nome,
                'aulas_semana' => $aulasSemana ?: null,
                'carga_prevista' => $chPrevista,
                'carga_cumprida' => $chCumprida,
                'carga_horaria' => $chPrevista ?? ($snap['carga_horaria'] ?? null),
                'b1' => $bims[1]['media'] ?? null,
                'b2' => $bims[2]['media'] ?? null,
                'b3' => $bims[3]['media'] ?? null,
                'b4' => $bims[4]['media'] ?? null,
                't1' => $bims[1]['media'] ?? null,
                't2' => $bims[2]['media'] ?? null,
                't3' => $bims[3]['media'] ?? null,
                's1' => $bims[1]['media'] ?? null,
                's2' => $bims[2]['media'] ?? null,
                'recuperacao' => $recAno,
                // Prévia. publicarNotaDoFechamento troca esta média pela nota final do fechamento.
                'media' => $mediaAnual,
                'media_final' => $nfServico ?? $mediaAnual ?? ($avaliadoComp['media_final'] ?? null),
                'faltas' => is_array($freq) ? (int) $freq['faltas'] : null,
                'frequencia_percentual' => $freqColuna,
                'frequencia_apurada_a_partir' => is_array($freq) ? ($freq['apurada_a_partir'] ?? null) : null,
                'frequencia_decisao' => $freqGeral,
                'situacao' => $situacaoLinha,
                'rotulo' => $rotuloLinha,
            ];
            if ($homologado && is_array($snap)) {
                $campos = ['media', 'media_final', 'recuperacao', 'situacao', 'rotulo', 'faltas', 'frequencia_percentual'];
                $linhaFicha = array_replace($linhaFicha, array_intersect_key($snap, array_flip($campos)));
            }
            $linhas[] = $linhaFicha;

        }
        usort($linhas, static fn ($a, $b) => strcasecmp((string) $a['materia_nome'], (string) $b['materia_nome']));

        return $this->publicarNotaDoFechamento($linhas, $payload, $mapaPai, $notasPorComponente);
    }

    /**
     * @return array<int, array{nome:string,bimestres:array<int,array{media:?float,recuperacao:?float}>}>
     */
    private function notasBimestraisAluno(int $alunoId, int $turmaId, int $anoLetivo): array
    {
        try {
            $rows = $this->db->fetchAll(
                "SELECT g.materia_id, g.materia_nome, g.media_final, g.notas_json, r.bimestre
                 FROM boletim_resultados_gerados g
                 INNER JOIN boletim_regras r ON r.id = g.regra_id
                 WHERE g.preview = 0 AND g.vigente = 1 AND g.aluno_id = :aluno AND r.ano_letivo = :ano_regra
                   AND (r.bimestre BETWEEN 1 AND 4 OR r.bimestre IS NULL OR r.bimestre = 0)
                   AND EXISTS (
                        SELECT 1
                        FROM matricula m
                        INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id
                        WHERE m.aluno_id = :aluno_mat AND m.turma_id = :turma AND al.ano = :ano_matricula
                          AND m.status IN ('ativa', 'concluido', 'transferido', 'encerrada')
                   )
                 ORDER BY r.bimestre ASC, g.ordem_linha ASC, g.id ASC",
                [
                    'aluno' => $alunoId,
                    'ano_regra' => $anoLetivo,
                    'aluno_mat' => $alunoId,
                    'turma' => $turmaId,
                    'ano_matricula' => $anoLetivo,
                ]
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $mid = (int) ($row['materia_id'] ?? 0);
            $bim = (int) ($row['bimestre'] ?? 0);
            if ($mid === 0) {
                continue;
            }
            if (!isset($out[$mid])) {
                $out[$mid] = ['nome' => (string) ($row['materia_nome'] ?? 'Componente'), 'bimestres' => []];
            }
            $notas = json_decode((string) ($row['notas_json'] ?? ''), true);
            $notas = is_array($notas) ? $notas : [];
            if ($bim < 1 || $bim > 4) {
                foreach ($this->periodosDeNotasJson($notas) as $numero => $valor) {
                    $atual = $out[$mid]['bimestres'][$numero]['media'] ?? null;
                    if (!is_numeric($atual)) {
                        $out[$mid]['bimestres'][$numero] = [
                            'media' => $valor,
                            'recuperacao' => $out[$mid]['bimestres'][$numero]['recuperacao'] ?? null,
                        ];
                    }
                }
                $anual = $this->mediaAnualDeNotasJson($notas, $row['media_final'] ?? null);
                if ($anual !== null) {
                    $out[$mid]['media_anual'] = $anual;
                }
                $recAnual = $this->recDeNotasJson($notas);
                if ($recAnual !== null) {
                    $out[$mid]['recuperacao_anual'] = $recAnual;
                }
                continue;
            }
            if (isset($out[$mid]['bimestres'][$bim])) {
                continue;
            }
            $media = $this->mediaDeLinhaBoletim($row['media_final'] ?? null, $notas);
            $rec = $this->recDeNotasJson($notas);
            $out[$mid]['bimestres'][$bim] = ['media' => $media, 'recuperacao' => $rec];
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $notas
     * @return array<int,float>
     */
    private function periodosDeNotasJson(array $notas): array
    {
        $mapaMedia = [
            't1' => 1, 'mt1' => 1, 'media_t1' => 1, 'b1' => 1, 'media_b1' => 1, 'b1_media' => 1, 'b1_mt' => 1, 'mt' => 1, 'media_1' => 1, 'media_bim' => 1,
            't2' => 2, 'mt2' => 2, 'media_t2' => 2, 'b2' => 2, 'media_b2' => 2, 'b2_media' => 2, 'b2_mt' => 2, 'media_2' => 2,
            't3' => 3, 'mt3' => 3, 'media_t3' => 3, 'b3' => 3, 'media_b3' => 3, 'b3_media' => 3, 'b3_mt' => 3, 'media_3' => 3,
            't4' => 4, 'mt4' => 4, 'media_t4' => 4, 'b4' => 4, 'media_b4' => 4, 'b4_media' => 4, 'b4_mt' => 4,
        ];
        $mapaMu = [
            'b1_mu' => 1, 'b2_mu' => 2, 'b3_mu' => 3, 'b4_mu' => 4,
        ];
        $out = [];
        $fallbackMu = [];
        $mediaFinalPeriodo = null;
        $temMa = false;
        $chavesAnuais = $this->chavesAnuaisNasNotas($notas);
        foreach ($notas as $codigo => $val) {
            if (!is_numeric($val)) {
                continue;
            }
            $chave = strtolower(trim((string) $codigo));
            if (isset($chavesAnuais[$chave])) {
                $temMa = true;
                continue;
            }
            if ($chave === 'media_final') {
                $mediaFinalPeriodo = (float) $val;
                continue;
            }
            if (isset($mapaMu[$chave])) {
                $fallbackMu[$mapaMu[$chave]] = (float) $val;
                continue;
            }
            $numero = $mapaMedia[$chave] ?? null;
            if ($numero === null && preg_match('/^b([1-4])_(?:media|mt)$/', $chave, $m) === 1) {
                $numero = (int) $m[1];
            }
            if ($numero === null && preg_match('/^media_([1-3])$/', $chave, $m) === 1) {
                $numero = (int) $m[1];
            }
            if ($numero === null && preg_match('/^(?:mt|media_t|media_b|t|b|s)[_\-]?([1-4])$/', $chave, $m) === 1) {
                $numero = (int) $m[1];
            }
            if ($numero === null || $numero < 1 || $numero > 4 || isset($out[$numero])) {
                continue;
            }
            $out[$numero] = (float) $val;
        }
        if ($mediaFinalPeriodo !== null && ($temMa || $out !== [] || $fallbackMu !== []) && !isset($out[2])) {
            $out[2] = $mediaFinalPeriodo;
        }
        foreach ($fallbackMu as $numero => $valor) {
            if (!isset($out[$numero])) {
                $out[$numero] = $valor;
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * @param array<string,mixed> $notas
     * @return array<string,true>
     */
    private function chavesAnuaisNasNotas(array $notas): array
    {
        $out = [];
        foreach (['ma', 'media_anual', 'mf', 'resultado_final'] as $codigo) {
            if (array_key_exists($codigo, $notas)) {
                $out[$codigo] = true;
            }
        }
        // media_N com N>=4 só é anual se o quadro também tiver MT de período (ex.: media_bim).
        // Evita engessar escola: sem indício de período, media_4 não é tratado como MA.
        $temPeriodo = false;
        foreach ($notas as $codigo => $_) {
            $chave = strtolower(trim((string) $codigo));
            if (in_array($chave, ['media_bim', 'b1_media', 'b1_mt', 'b2_media', 'b2_mt', 'media_1', 'media_2', 'media_3', 'mt'], true)
                || preg_match('/^b[1-4]_(?:media|mt)$/', $chave) === 1
            ) {
                $temPeriodo = true;
                break;
            }
        }
        if ($temPeriodo) {
            foreach ($notas as $codigo => $_) {
                $chave = strtolower(trim((string) $codigo));
                if (preg_match('/^media_([4-9]|[1-9]\d+)$/', $chave) === 1) {
                    $out[$chave] = true;
                }
            }
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $notas
     */
    private function mediaAnualDeNotasJson(array $notas, mixed $mediaFinal): ?float
    {
        $porCodigo = [];
        foreach ($notas as $codigo => $val) {
            if (!is_numeric($val)) {
                continue;
            }
            $porCodigo[strtolower(trim((string) $codigo))] = (float) $val;
        }
        foreach ($this->chavesAnuaisNasNotas($notas) as $codigo => $_) {
            if (isset($porCodigo[$codigo])) {
                return $porCodigo[$codigo];
            }
        }
        $periodos = $this->periodosDeNotasJson($notas);
        if (count($periodos) >= 2) {
            return round(array_sum($periodos) / count($periodos), 2);
        }
        if (isset($porCodigo['media_final']) && $periodos === []) {
            return $porCodigo['media_final'];
        }
        if (is_numeric($mediaFinal)) {
            if (count($periodos) === 1) {
                return null;
            }
            return (float) $mediaFinal;
        }
        if (count($periodos) === 1) {
            return round((float) reset($periodos), 2);
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private function idsDaMatrizDaTurma(int $matrizId): array
    {
        $ids = [];
        foreach ($this->cargaDaMatriz($matrizId) as $mid => $info) {
            if (!is_int($mid) && !(is_string($mid) && ctype_digit($mid))) {
                continue;
            }
            $id = (int) $mid;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param array<string,mixed> $notas
     */
    private function recDeNotasJson(array $notas): ?float
    {
        foreach ($notas as $codigo => $val) {
            if (!is_numeric($val)) {
                continue;
            }
            $c = strtolower(trim((string) $codigo));
            if ($c === 'rec' || $c === 'rec_final' || preg_match('/^rec\d*$/', $c) === 1 || str_contains($c, 'recup')) {
                return (float) $val;
            }
        }
        return null;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{situacao:?string,rotulo:?string,media_final:?float}
     */
    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function regraDaFicha(array $payload, int $alunoId, int $turmaId, int $anoLetivo): array
    {
        $turma = is_array($payload['turma'] ?? null) ? $payload['turma'] : [];
        if ((int) ($turma['id'] ?? 0) <= 0) {
            $turma['id'] = $turmaId;
        }
        $contexto = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()
            ? [
                'ano_letivo' => $anoLetivo,
                'curso_id' => (int) ($turma['curso_novo_id'] ?? $turma['curso_id'] ?? 0) ?: null,
                'serie_id' => (int) ($turma['serie_id'] ?? 0) ?: null,
                'matriz_curricular_id' => (int) ($turma['matriz_curricular_id'] ?? 0) ?: null,
                'periodo_tipo' => 'bimestre',
                'aluno_id' => $alunoId,
                'turma_id' => $turmaId,
            ]
            : self::contextoRegraDaFicha($turma, $anoLetivo, $alunoId);
        $regra = $this->homologacao->motor()->resolverRegra($contexto);
        if (!is_array($regra)) {
            $regra = $this->homologacao->motor()->regraFallbackDoBoletim(['nota_minima_aprovacao' => 6]);
        }

        return is_array($regra) ? $regra : [];
    }

    private function avaliarComponenteFicha(
        array $payload,
        int $alunoId,
        int $turmaId,
        int $anoLetivo,
        ?float $mediaAnual,
        ?float $rec,
        ?float $freqGeral
    ): array {
        $turma = is_array($payload['turma'] ?? null) ? $payload['turma'] : [];
        if ((int) ($turma['id'] ?? 0) <= 0) {
            $turma['id'] = $turmaId;
        }
        $contexto = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()
            ? [
                'ano_letivo' => $anoLetivo,
                'curso_id' => (int) ($turma['curso_novo_id'] ?? $turma['curso_id'] ?? 0) ?: null,
                'serie_id' => (int) ($turma['serie_id'] ?? 0) ?: null,
                'matriz_curricular_id' => (int) ($turma['matriz_curricular_id'] ?? 0) ?: null,
                'periodo_tipo' => 'bimestre',
                'aluno_id' => $alunoId,
                'turma_id' => $turmaId,
            ]
            : self::contextoRegraDaFicha($turma, $anoLetivo, $alunoId);
        $regra = $this->homologacao->motor()->resolverRegra($contexto);
        if ($regra === null) {
            $regra = $this->homologacao->motor()->regraFallbackDoBoletim(['nota_minima_aprovacao' => 6]);
        }
        $avaliado = $this->homologacao->motor()->avaliar([
            'media' => $mediaAnual,
            'media_antes_rec' => $rec !== null ? $mediaAnual : null,
            'recuperacao' => $rec,
            'tem_nota' => $mediaAnual !== null,
            'frequencia_percentual' => $freqGeral,
            'aluno_id' => $alunoId,
            'turma_id' => $turmaId,
        ], $regra);
        return [
            'situacao' => $avaliado['situacao'] ?? null,
            'rotulo' => $avaliado['rotulo'] ?? null,
            'media_final' => $avaliado['media_final'] ?? $mediaAnual,
        ];
    }

    /**
     * @param array<string,mixed> $notas
     */
    private function mediaDeLinhaBoletim($mediaFinal, array $notas): ?float
    {
        if (is_numeric($mediaFinal)) {
            return (float) $mediaFinal;
        }
        foreach (['media_final', 'media_bim', 'media'] as $k) {
            if (isset($notas[$k]) && is_numeric($notas[$k])) {
                return (float) $notas[$k];
            }
        }
        return null;
    }

    /**
     * @return array<int|string, mixed>
     */
    private function cargaDaMatriz(int $matrizId): array
    {
        $out = ['_duracao' => 50, '_dias' => 200];
        if ($matrizId <= 0) {
            return $out;
        }
        try {
            $matriz = $this->db->fetch(
                'SELECT duracao_padrao_aula_minutos, dias_letivos_previstos FROM matrizes_curriculares WHERE id = :id LIMIT 1',
                ['id' => $matrizId]
            );
            if ($matriz) {
                $out['_duracao'] = (int) ($matriz['duracao_padrao_aula_minutos'] ?? 50) ?: 50;
                $out['_dias'] = (int) ($matriz['dias_letivos_previstos'] ?? 200) ?: 200;
            }
            $rows = [];
            try {
                foreach ((new \App\Models\Education\MatrizCurricular())->getComponentesOficiais($matrizId) as $linha) {
                    $mid = (int) ($linha['materia_id'] ?? 0);
                    if ($mid <= 0) {
                        continue;
                    }
                    $rows[] = [
                        'materia_id' => $mid,
                        'aulas_semana' => (int) ($linha['aulas_semana'] ?? 0),
                        'nome' => (string) ($linha['materia_nome'] ?? ''),
                    ];
                }
            } catch (\Throwable $e) {
                $rows = $this->db->fetchAll(
                    'SELECT c.materia_id, c.aulas_semana, m.nome
                     FROM matrizes_curriculares_componentes c
                     INNER JOIN materias m ON m.id = c.materia_id
                     WHERE c.matriz_id = :id
                     ORDER BY c.ordem_boletim ASC, m.nome ASC',
                    ['id' => $matrizId]
                ) ?: [];
            }
            foreach ($rows as $row) {
                $mid = (int) $row['materia_id'];
                $out[$mid] = [
                    'aulas_semana' => (int) ($row['aulas_semana'] ?? 0),
                    'nome' => (string) ($row['nome'] ?? ''),
                ];
            }
        } catch (\Throwable $e) {
            return $out;
        }
        return $out;
    }

    /**
     * @return array<int, int>
     */
    private function mapaPaiPorFilho(): array
    {
        try {
            return (new \App\Models\Education\ComponenteCurricular())->mapaPaiPorFilho();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param array<int|string, mixed> $cargas
     * @param array<int, int> $mapaPai
     */
    private function idOficialNaCarga(int $mid, array $cargas, array $mapaPai): int
    {
        if ($mid <= 0) {
            return 0;
        }
        if (isset($cargas[$mid])) {
            return $mid;
        }
        $pai = (int) ($mapaPai[$mid] ?? 0);
        if ($pai > 0 && isset($cargas[$pai])) {
            return $pai;
        }
        return $mid;
    }

    /**
     * @param array<int, array<string,mixed>> $notas
     * @param array<int|string, mixed> $cargas
     * @param array<int, int> $mapaPai
     * @return array<int, array<string,mixed>>
     */
    private function agruparNotasNoOficial(array $notas, array $cargas, array $mapaPai): array
    {
        $out = [];
        $filhosPorPai = [];
        foreach ($notas as $mid => $info) {
            $mid = (int) $mid;
            if ($mid < 0) {
                $nome = mb_strtolower(trim((string) ($info['nome'] ?? '')));
                foreach ($cargas as $cid => $carga) {
                    if (!is_int($cid) && !ctype_digit((string) $cid)) {
                        continue;
                    }
                    $cid = (int) $cid;
                    if ($nome !== '' && $nome === mb_strtolower(trim((string) ($carga['nome'] ?? '')))) {
                        if (!isset($out[$cid])) {
                            $out[$cid] = $info;
                        }
                        break;
                    }
                }
                continue;
            }
            $oficial = $this->idOficialNaCarga($mid, $cargas, $mapaPai);
            if ($oficial > 0 && $oficial !== $mid && isset($cargas[$oficial])) {
                if (isset($notas[$oficial])) {
                    continue;
                }
                $filhosPorPai[$oficial][] = is_array($info) ? $info : [];
                continue;
            }
            $out[$mid] = $info;
        }
        foreach ($filhosPorPai as $pai => $infos) {
            if (!isset($out[$pai])) {
                $out[$pai] = $this->mediaNotasComponentes($infos, (string) ($cargas[$pai]['nome'] ?? 'Componente'));
            }
        }
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $infos
     * @return array{nome:string,bimestres:array<int,array{media:?float,recuperacao:?float}>}
     */
    private function mediaNotasComponentes(array $infos, string $nome): array
    {
        $bims = [];
        for ($b = 1; $b <= 4; $b++) {
            $vals = [];
            $recs = [];
            foreach ($infos as $info) {
                $cel = $info['bimestres'][$b] ?? null;
                if (!is_array($cel)) {
                    continue;
                }
                if (isset($cel['media']) && is_numeric($cel['media'])) {
                    $vals[] = (float) $cel['media'];
                }
                if (isset($cel['recuperacao']) && is_numeric($cel['recuperacao'])) {
                    $recs[] = (float) $cel['recuperacao'];
                }
            }
            $bims[$b] = [
                'media' => $vals !== [] ? round(array_sum($vals) / count($vals), 2) : null,
                'recuperacao' => $recs !== [] ? round(array_sum($recs) / count($recs), 2) : null,
            ];
        }
        $anuais = [];
        $recsAnuais = [];
        foreach ($infos as $info) {
            if (isset($info['media_anual']) && is_numeric($info['media_anual'])) {
                $anuais[] = (float) $info['media_anual'];
            }
            if (isset($info['recuperacao_anual']) && is_numeric($info['recuperacao_anual'])) {
                $recsAnuais[] = (float) $info['recuperacao_anual'];
            }
        }
        $out = ['nome' => $nome, 'bimestres' => $bims];
        if ($anuais !== []) {
            $out['media_anual'] = round(array_sum($anuais) / count($anuais), 2);
        }
        if ($recsAnuais !== []) {
            $out['recuperacao_anual'] = round(array_sum($recsAnuais) / count($recsAnuais), 2);
        }

        return $out;
    }

    /**
     * @param array<int, array<string,mixed>> $freqs
     * @param array<int|string, mixed> $cargas
     * @param array<int, int> $mapaPai
     * @return array<int, array<string,mixed>>
     */
    private function agruparFrequenciaNoOficial(array $freqs, array $cargas, array $mapaPai): array
    {
        $out = [];
        foreach ($freqs as $mid => $info) {
            $mid = (int) $mid;
            $oficial = $this->idOficialNaCarga($mid, $cargas, $mapaPai);
            $dest = $oficial > 0 ? $oficial : $mid;
            if (!isset($out[$dest])) {
                $out[$dest] = ['faltas' => 0, 'total_aulas' => 0, 'percentual' => null, 'apurada_a_partir' => null];
            }
            $out[$dest]['faltas'] += (int) ($info['faltas'] ?? 0);
            $out[$dest]['total_aulas'] += (int) ($info['total_aulas'] ?? 0);
            // Item 7: a matéria-mãe leva o aviso se alguma parte ainda não tem a origem.
            if (!empty($info['apurada_a_partir'])) {
                $out[$dest]['apurada_a_partir'] = (string) $info['apurada_a_partir'];
            }
        }
        foreach ($out as $mid => $info) {
            $aulas = (int) ($info['total_aulas'] ?? 0);
            $faltas = (int) ($info['faltas'] ?? 0);
            $out[$mid]['percentual'] = $aulas > 0
                ? round((($aulas - $faltas) / $aulas) * 100, 1)
                : null;
        }
        return $out;
    }

    /**
     * A justificativa da deliberação é registro interno do conselho. No documento oficial
     * sai só o texto que a escola escreveu para o documento, quando escreveu.
     *
     * @param array<string,mixed>|null $deliberacao
     */
    public static function textoDoConselhoParaDocumento(?array $deliberacao): ?string
    {
        $texto = trim((string) ($deliberacao['texto_documento'] ?? ''));

        return $texto === '' ? null : 'Conselho de Classe: ' . $texto;
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function observacoesFicha(int $alunoId, int $turmaId, int $anoLetivo, array $payload): string
    {
        $partes = [];
        $obs = trim((string) ($payload['observacoes'] ?? ''));
        if ($obs !== '') {
            $partes[] = $obs;
        }
        try {
            $temTexto = (bool) $this->db->fetch("SHOW COLUMNS FROM conselho_deliberacoes LIKE 'texto_documento'");
            $del = $this->db->fetch(
                "SELECT d.resultado_decisao, " . ($temTexto ? 'd.texto_documento' : 'NULL AS texto_documento') . "
                 FROM conselho_deliberacoes d
                 INNER JOIN conselho_sessoes s ON s.id = d.sessao_id
                 WHERE s.turma_id = :turma AND s.ano_letivo = :ano AND d.aluno_id = :aluno
                 ORDER BY " . \App\Modulos\ConselhoClasse\Services\ConselhoService::ordemDaSessaoDoAno('s') . ", s.id DESC, d.id DESC LIMIT 1",
                ['turma' => $turmaId, 'ano' => $anoLetivo, 'aluno' => $alunoId]
            );
            $texto = self::textoDoConselhoParaDocumento(is_array($del) ? $del : null);
            if ($texto !== null) {
                $partes[] = $texto;
            }
        } catch (\Throwable $e) {
            // módulo de conselho pode não estar migrado
        }
        return implode("\n", array_unique($partes));
    }

    /**
     * @param list<array<string,mixed>> $linhas
     */
    private function quadroFichaHtml(array $linhas, array $contexto = []): string
    {
        if ($linhas === []) {
            return '<p>Nenhum componente lançado neste período.</p>';
        }
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $fmt = static function ($v): string {
            if (!is_numeric($v)) {
                return '—';
            }
            $nota = (float) $v;
            if (\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
                $nota = \App\Modulos\Boletim26Colag\Services\Boletim26ColagService::notaExibidaNaAta($nota);
            }

            return number_format($nota, 1, ',', '.');
        };
        $html = '<table class="dados"><tr>'
            . '<td class="label">Componente Curricular</td>'
            . '<td class="label">CH</td>'
            . '<td class="label">Média</td>'
            . '<td class="label">Rec. final</td>'
            . '<td class="label">Final</td>'
            . '<td class="label">Faltas</td>'
            . '<td class="label">Situação</td></tr>';
        foreach ($linhas as $c) {
            $html .= '<tr><td>' . $esc($c['materia_nome'] ?? '') . '</td>'
                . '<td>' . $esc(($c['carga_prevista'] ?? $c['carga_horaria'] ?? '—')) . '</td>'
                . '<td>' . $esc($fmt($c['media'] ?? null)) . '</td>'
                . '<td>' . $esc($fmt($c['recuperacao'] ?? null)) . '</td>'
                . '<td>' . $esc($fmt($c['media_final'] ?? $c['media'] ?? null)) . '</td>'
                . '<td>' . $esc($c['faltas'] ?? '—') . '</td>'
                . '<td>' . $esc($this->rotuloDocumento($c, $contexto, true)) . '</td></tr>';
        }
        return $html . '</table>';
    }

    private function rotuloTurno(string $turno): string
    {
        $map = [
            'manha' => 'Manhã',
            'tarde' => 'Tarde',
            'noite' => 'Noite',
            'integral' => 'Integral',
        ];
        $k = strtolower(trim($turno));
        return $map[$k] ?? ($turno !== '' ? $turno : '—');
    }

    private function rotuloSexoDocumento(string $sexo): string
    {
        return match (strtoupper(trim($sexo))) {
            'F' => 'Feminino',
            'M' => 'Masculino',
            'N' => 'Neutro / outro',
            default => $sexo !== '' ? $sexo : '—',
        };
    }

    private function rotuloMatricula(string $status): string
    {
        $map = [
            'ativa' => 'Matriculado',
            'transferido' => 'Transferido',
            'concluido' => 'Concluído',
            'cancelado' => 'Cancelado',
        ];
        $k = strtolower(trim($status));
        return $map[$k] ?? ($status !== '' ? $status : '—');
    }

    /**
     * @param list<array<string,mixed>> $componentes
     */
    public function quadroNotasHtml(array $componentes): string
    {
        if ($componentes === []) {
            return '<p>Nenhum componente lançado neste período.</p>';
        }
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $html = '<table class="dados"><tr>'
            . '<td class="label">Componente</td><td class="label">CH</td>'
            . '<td class="label">Média</td><td class="label">Faltas</td>'
            . '<td class="label">Situação</td></tr>';
        foreach ($componentes as $c) {
            $media = isset($c['media_final']) && is_numeric($c['media_final'])
                ? number_format((float) $c['media_final'], 1, ',', '.')
                : (isset($c['media']) && is_numeric($c['media']) ? number_format((float) $c['media'], 1, ',', '.') : '—');
            $html .= '<tr><td>' . $esc($c['materia_nome'] ?? '') . '</td>'
                . '<td>' . $esc($c['carga_horaria'] ?? '—') . '</td>'
                . '<td>' . $esc($media) . '</td>'
                . '<td>' . $esc($c['faltas'] ?? '—') . '</td>'
                . '<td>' . $esc(\App\Modulos\Fechamento\Services\CalculoResultadoService::rotuloOficialDoCodigo((string) ($c['situacao'] ?? ''), (string) ($c['rotulo'] ?? '—'))) . '</td></tr>';
        }
        return $html . '</table>';
    }

    /**
     * @param list<array<string,mixed>> $componentes
     */
    public function quadroBoletimFinalHtml(array $componentes): string
    {
        if ($componentes === []) {
            return '<p>Nenhum componente lançado neste período.</p>';
        }
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $fmt = static function ($v): string {
            return is_numeric($v) ? number_format((float) $v, 1, ',', '.') : '—';
        };
        $html = '<table class="dados"><tr>'
            . '<td class="label">Componente</td>'
            . '<td class="label">B1</td><td class="label">B2</td>'
            . '<td class="label">B3</td><td class="label">B4</td>'
            . '<td class="label">Média Final</td>'
            . '<td class="label">Faltas</td>'
            . '<td class="label">Resultado</td></tr>';
        foreach ($componentes as $c) {
            $html .= '<tr><td>' . $esc($c['materia_nome'] ?? '') . '</td>'
                . '<td>' . $esc($fmt($c['b1'] ?? null)) . '</td>'
                . '<td>' . $esc($fmt($c['b2'] ?? null)) . '</td>'
                . '<td>' . $esc($fmt($c['b3'] ?? null)) . '</td>'
                . '<td>' . $esc($fmt($c['b4'] ?? null)) . '</td>'
                . '<td>' . $esc($fmt($c['media_final'] ?? $c['media'] ?? null)) . '</td>'
                . '<td>' . $esc($c['faltas'] ?? '—') . '</td>'
                . '<td>' . $esc(\App\Modulos\Fechamento\Services\CalculoResultadoService::rotuloOficialDoCodigo((string) ($c['situacao'] ?? ''), (string) ($c['rotulo'] ?? '—'))) . '</td></tr>';
        }
        return $html . '</table>';
    }

    /**
     * Capa da turma e, em seguida, uma página por aluno no quadro da ficha individual.
     *
     * @param list<array<string,mixed>> $linhas
     * @param array<string,mixed> $turma
     * @param array<string,mixed> $totais
     * @param array<string,mixed> $unidade
     */
    public function tabelaAtaHtml(array $linhas, array $turma = [], array $totais = [], array $unidade = []): string
    {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $ano = (string) ($turma['ano_letivo'] ?? '');
        $turmaNome = trim((string) ($turma['nome'] ?? ''));
        $etapa = trim((string) ($turma['curso_nome'] ?? $turma['serie_nome'] ?? $turma['serie'] ?? ''));
        $turno = (string) ($turma['turno_label'] ?? $this->rotuloTurno((string) ($turma['turno'] ?? '')));
        $tituloCapa = $turmaNome !== '' ? $turmaNome : 'Turma';

        $capa = '<section class="capa">'
            . '<h2>Ata de resultados finais</h2>'
            . '<p class="lead">' . $esc($tituloCapa) . '</p>'
            . '<p class="lead">Capa da turma. A partir da página seguinte, cada aluno ocupa uma página, com o quadro de notas da ficha individual.</p>'
            . '<table class="dados"><tr>'
            . '<td class="label">Turma</td><td>' . $esc($turmaNome !== '' ? $turmaNome : '—') . '</td>'
            . '<td class="label">Ano letivo</td><td>' . $esc($ano !== '' ? $ano : date('Y')) . '</td></tr>'
            . '<tr><td class="label">Etapa</td><td>' . $esc($etapa !== '' ? $etapa : '—') . '</td>'
            . '<td class="label">Turno</td><td>' . $esc($turno) . '</td></tr>'
            . '<tr><td class="label">Alunos</td><td>' . count($linhas) . '</td>'
            . '<td class="label">Aprovados</td><td>' . (int) ($totais['aprovados'] ?? 0) . '</td></tr>'
            . '<tr><td class="label">Reprovados</td><td>' . (int) ($totais['retidos'] ?? 0) . '</td>'
            . '<td class="label">Transferidos</td><td>' . (int) ($totais['transferidos'] ?? 0) . '</td></tr>'
            . '</table>'
            . '<p class="totais">' . $esc((string) ($totais['texto'] ?? '')) . '</p>'
            . '<table class="assin"><tr>'
            . '<td><span>' . $esc($unidade['diretor_nome'] ?? 'Direção') . '<br>Direção</span></td>'
            . '<td><span>' . $esc($unidade['secretario_nome'] ?? 'Secretaria') . '<br>Secretaria</span></td>'
            . '</tr></table></section>';

        $total = count($linhas);
        $folhas = '';
        $i = 0;
        foreach ($linhas as $linha) {
            $i++;
            $aluno = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
            $freq = $linha['frequencia']['percentual'] ?? null;
            $freqTxt = is_numeric($freq) ? number_format((float) $freq, 1, ',', '.') . '%' : '—';
            $ra = trim((string) ($aluno['ra'] ?? $aluno['codigo_aluno'] ?? ''));
            $nasc = $this->dataDocumento((string) ($aluno['data_nasc'] ?? ''));
            $mae = trim((string) ($aluno['nome_mae'] ?? ''));
            $pai = trim((string) ($aluno['nome_pai'] ?? ''));
            $filiacao = trim(implode(' / ', array_filter([$mae, $pai], static fn ($v) => $v !== '')));
            $componentes = is_array($linha['componentes'] ?? null) ? $linha['componentes'] : [];
            $classe = $i === $total ? 'folha-aluno ultima' : 'folha-aluno';
            $folhas .= '<section class="' . $classe . '">'
                . '<h2>' . $esc($aluno['nome'] ?? 'Aluno') . '</h2>'
                . '<p class="lead">Aluno ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT) . ' de ' . $total
                . ' · ' . $esc($tituloCapa) . ' · ' . $esc($ano !== '' ? $ano : date('Y')) . '</p>'
                . '<table class="dados"><tr>'
                . '<td class="label">Aluno(a)</td><td>' . $esc($aluno['nome'] ?? '') . '</td>'
                . '<td class="label">RA</td><td>' . $esc($ra !== '' ? $ra : '—') . '</td></tr>'
                . '<tr><td class="label">Nascimento</td><td>' . $esc($nasc !== '' ? $nasc : '—') . '</td>'
                . '<td class="label">Filiação</td><td>' . $esc($filiacao !== '' ? $filiacao : '—') . '</td></tr>'
                . '<tr><td class="label">Turma</td><td>' . $esc($tituloCapa) . '</td>'
                . '<td class="label">Etapa</td><td>' . $esc($etapa !== '' ? $etapa : '—') . '</td></tr>'
                . '<tr><td class="label">Frequência</td><td>' . $esc($freqTxt) . '</td>'
                . '<td class="label">Resultado</td><td>' . $esc($this->rotuloDocumento($linha, $linha)) . '</td></tr>'
                . '</table>'
                . '<h2>Componentes curriculares</h2>'
                . $this->quadroFichaHtml($componentes, $linha)
                . '</section>';
        }
        if ($folhas === '') {
            $folhas = '<section class="folha-aluno ultima"><p>Nenhum aluno neste recorte.</p></section>';
        }

        return $capa . $folhas;
    }

    private function dataDocumento(string $data): string
    {
        $data = substr(trim($data), 0, 10);
        if ($data === '' || $data === '0000-00-00') {
            return '';
        }
        $dt = \DateTime::createFromFormat('Y-m-d', $data);

        return $dt instanceof \DateTime ? $dt->format('d/m/Y') : '';
    }

    /**
     * @param list<array<string,mixed>> $linhas
     */
    public function tabelaRelatorioHtml(array $linhas, string $tipo): string
    {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $html = '<table class="dados"><tr>'
            . '<td class="label">#</td><td class="label">Aluno</td>'
            . '<td class="label">Média</td><td class="label">Frequência</td>'
            . '<td class="label">Situação</td><td class="label">Status</td></tr>';
        $i = 0;
        foreach ($linhas as $linha) {
            $i++;
            $media = $linha['avaliado']['media_final'] ?? null;
            $mediaTxt = is_numeric($media) ? number_format((float) $media, 1, ',', '.') : '—';
            $freq = $linha['frequencia']['percentual'] ?? null;
            $freqTxt = is_numeric($freq) ? number_format((float) $freq, 1, ',', '.') . '%' : '—';
            $html .= '<tr><td>' . $i . '</td>'
                . '<td>' . $esc($linha['aluno']['nome'] ?? '') . '</td>'
                . '<td>' . $esc($mediaTxt) . '</td>'
                . '<td>' . $esc($freqTxt) . '</td>'
                . '<td>' . $esc($this->rotuloDocumento($linha, $linha)) . '</td>'
                . '<td>' . $esc(($linha['status'] ?? '') === 'homologado' ? 'Homologado' : 'Prévia') . '</td></tr>';
        }
        if ($i === 0) {
            $html .= '<tr><td colspan="6">Nenhum aluno neste recorte.</td></tr>';
        }
        return $html . '</table>';
    }

    /**
     * Notas por componente (b1–b4) e alunos da turma, para os tokens soltos da grade.
     *
     * @param array<string,mixed> $payload
     * @return array{componentes:list<array<string,mixed>>,alunos:list<array<string,mixed>>}
     */
    private function fonteGrade(array $payload): array
    {
        $componentes = [];
        foreach ($payload['componentes_ficha'] ?? [] as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $componentes[] = [
                'nome' => (string) ($linha['materia_nome'] ?? ''),
                'b1' => $linha['b1'] ?? null,
                'b2' => $linha['b2'] ?? null,
                'b3' => $linha['b3'] ?? null,
                'b4' => $linha['b4'] ?? null,
                'faltas' => $linha['faltas'] ?? null,
                'media_final' => $linha['media_final'] ?? $linha['media'] ?? null,
            ];
        }
        $alunos = [];
        foreach ($payload['linhas'] ?? [] as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $aluno = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
            $alunos[] = [
                'nome' => (string) ($aluno['nome'] ?? $linha['aluno_nome'] ?? ''),
                'sexo' => (string) ($aluno['sexo'] ?? ''),
                'resultado' => (string) ($linha['rotulo'] ?? ''),
                'notas' => [],
            ];
        }
        return ['componentes' => $componentes, 'alunos' => $alunos];
    }

    /**
     * Número oficial só é gravado quando o documento sai do snapshot homologado.
     *
     * @param array<string,mixed> $payload
     */
    private function ehEmissaoOficial(string $tipo, array $payload): bool
    {
        if ($this->periodoHomologado($payload)) {
            return true;
        }
        if (in_array($tipo, ['ficha_individual', 'boletim', 'historico'], true)) {
            return !empty($payload['_homologado']) || (($payload['status'] ?? '') === 'homologado');
        }
        $linhas = is_array($payload['linhas'] ?? null) ? $payload['linhas'] : [];
        if ($linhas === []) {
            return false;
        }
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                return false;
            }
            if (empty($linha['_homologado']) && ($linha['status'] ?? '') !== 'homologado') {
                return false;
            }
        }
        return true;
    }

    /**
     * O painel marca a turma como Homologado pelo período, não por um campo de cada linha.
     *
     * @param array<string,mixed> $payload
     */
    private function periodoHomologado(array $payload): bool
    {
        $turma = is_array($payload['turma'] ?? null) ? $payload['turma'] : [];
        $periodo = is_array($payload['periodo'] ?? null) ? $payload['periodo'] : [];
        $turmaId = (int) ($turma['id'] ?? $payload['turma_id'] ?? 0);
        $ano = (int) ($periodo['ano_letivo'] ?? $turma['ano_letivo'] ?? 0);
        $tipo = (string) ($periodo['tipo'] ?? 'ano');
        $numero = (int) ($periodo['numero'] ?? 0);
        if ($turmaId <= 0 || $ano <= 0 || $tipo === '') {
            return false;
        }
        try {
            return (new \App\Modulos\Fechamento\Models\FechamentoPeriodo())->estaTravado($turmaId, $ano, $tipo, $numero);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function payloadResumo(array $payload): array
    {
        return [
            'aluno_id' => $payload['aluno']['id'] ?? null,
            'turma_id' => $payload['turma']['id'] ?? $payload['turma_id'] ?? null,
            'situacao' => $payload['situacao'] ?? $payload['avaliado']['situacao'] ?? null,
            'periodo' => $payload['periodo'] ?? null,
            'homologado' => !empty($payload['_homologado']),
        ];
    }

    private function fmtData($d): string
    {
        $d = trim((string) $d);
        if ($d === '' || $d === '0000-00-00') {
            return '—';
        }
        $dt = \DateTime::createFromFormat('Y-m-d', substr($d, 0, 10));
        return $dt ? $dt->format('d/m/Y') : '—';
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return array{texto:string,aprovados:int,retidos:int,transferidos:int}
     */
    private function totaisAta(array $linhas): array
    {
        $aprovados = 0;
        $retidos = 0;
        $transferidos = 0;
        $cursando = 0;
        foreach ($linhas as $linha) {
            $sit = (string) ($linha['situacao'] ?? '');
            $rotulo = $this->rotuloDocumento($linha, $linha);
            if (!empty($linha['aluno']['transferido']) || $sit === 'transferencia') {
                $transferidos++;
            } elseif ($rotulo === 'Cursando') {
                $cursando++;
            } elseif (in_array($sit, ['reprovado_rendimento', 'reprovado_frequencia'], true)) {
                $retidos++;
            } else {
                $aprovados++;
            }
        }
        $total = count($linhas);
        $texto = 'Total de alunos: ' . $total
            . ' | Aprovados: ' . $aprovados
            . ' | Retidos: ' . $retidos
            . ' | Transferidos: ' . $transferidos;
        if ($cursando > 0) {
            $texto .= ' | Cursando: ' . $cursando;
        }
        return [
            'aprovados' => $aprovados,
            'retidos' => $retidos,
            'transferidos' => $transferidos,
            'texto' => $texto,
        ];
    }

    /**
     * @param array<string,mixed> $linha
     */
    private function destinoAta(array $linha): string
    {
        if (!empty($linha['aluno']['transferido']) || ($linha['situacao'] ?? '') === 'transferencia') {
            return 'Transferido';
        }
        if ($this->rotuloDocumento($linha, $linha) === 'Cursando') {
            return 'Cursando';
        }
        $sit = (string) ($linha['situacao'] ?? '');
        if (in_array($sit, ['reprovado_rendimento', 'reprovado_frequencia'], true)) {
            return 'Retido';
        }
        return (string) ($linha['proxima_serie'] ?? $linha['rotulo'] ?? '—');
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function somarCargaHoraria(array $payload): string
    {
        $linhas = $payload['componentes_ficha'] ?? $payload['componentes'] ?? [];
        $soma = 0.0;
        $tem = false;
        foreach (is_array($linhas) ? $linhas : [] as $c) {
            $ch = $c['carga_prevista'] ?? $c['carga_horaria'] ?? null;
            if (is_numeric($ch)) {
                $soma += (float) $ch;
                $tem = true;
            }
        }
        if (!$tem) {
            return '—';
        }
        $txt = (fmod($soma, 1.0) < 0.05) ? (string) (int) round($soma) : number_format($soma, 1, ',', '.');
        return $txt . ' h';
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function proximaSerieRotulo(array $payload): string
    {
        $sit = (string) ($payload['situacao'] ?? $payload['avaliado']['situacao'] ?? '');
        $homologado = !empty($payload['_homologado'])
            || (($payload['status'] ?? '') === 'homologado');
        if (!$homologado && in_array($sit, ['reprovado_rendimento', 'reprovado_frequencia', 'reprovado'], true)) {
            return 'Cursando';
        }
        if (in_array($sit, ['reprovado_rendimento', 'reprovado_frequencia'], true)) {
            return (string) ($payload['turma']['serie_nome'] ?? $payload['turma']['serie'] ?? 'Retido');
        }
        return (string) ($payload['proxima_serie'] ?? '—');
    }

    private function trajetoriaHtml(int $alunoId): string
    {
        if ($alunoId <= 0) {
            return '';
        }
        try {
            $rows = $this->db->fetchAll(
                "SELECT r.ano_letivo, t.nome AS turma_nome, t.serie, r.situacao, r.status
                   FROM resultado_academico r
                   LEFT JOIN turmas t ON t.id = r.turma_id
                  WHERE r.aluno_id = :a AND r.periodo_tipo = 'ano' AND r.status = 'homologado'
                  ORDER BY r.ano_letivo ASC",
                ['a' => $alunoId]
            ) ?: [];
        } catch (\Throwable $e) {
            return '';
        }
        if ($rows === []) {
            return '<p>Nenhum ano letivo homologado.</p>';
        }
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $html = '<table class="dados"><thead><tr>'
            . '<th>Ano</th><th>Série</th><th>Estabelecimento</th><th>Município</th><th>Resultado</th><th>CH</th>'
            . '</tr></thead><tbody>';
        foreach ($rows as $r) {
            $serie = trim((string) ($r['serie'] ?? ''));
            if ($serie === '') {
                $serie = trim((string) ($r['turma_nome'] ?? ''));
            }
            $html .= '<tr><td>' . $esc($r['ano_letivo'] ?? '') . '</td>'
                . '<td>' . $esc($serie !== '' ? $serie : '—') . '</td>'
                . '<td>—</td><td>—</td>'
                . '<td>' . $esc($this->rotuloSituacaoHistorico((string) ($r['situacao'] ?? ''))) . '</td>'
                . '<td>—</td></tr>';
        }
        return $html . '</tbody></table>';
    }

    /**
     * Com o ano ainda aberto, reprovação preliminar sai como Cursando.
     * Em documento oficial ($oficial), o resultado sai com o nome oficial do código (D6):
     * "Aprovado pelo Conselho" é registro interno e vira "Aprovado".
     *
     * @param array<string,mixed> $linha
     * @param array<string,mixed> $payload
     */
    private function rotuloDocumento(array $linha, array $payload, bool $oficial = false): string
    {
        $rotulo = (string) ($linha['rotulo'] ?? $payload['rotulo'] ?? '—');
        if ($oficial) {
            $codigo = (string) ($linha['situacao'] ?? (isset($linha['rotulo']) ? '' : ($payload['situacao'] ?? '')));
            $rotulo = \App\Modulos\Fechamento\Services\CalculoResultadoService::rotuloOficialDoCodigo($codigo, $rotulo);
        }
        $homologado = !empty($payload['_homologado'])
            || (($payload['status'] ?? '') === 'homologado')
            || (($linha['status'] ?? '') === 'homologado')
            || !empty($linha['_persistido_homologado']);
        if (!$homologado && preg_match('/reprov/i', $rotulo)) {
            return 'Cursando';
        }

        return $rotulo !== '' ? $rotulo : '—';
    }

    private function rotuloSituacaoHistorico(string $situacao): string
    {
        $map = [
            'aprovado' => 'Aprovado',
            'reprovado' => 'Reprovado',
            'aprovado_conselho' => 'Aprovado',
            'reprovado_rendimento' => 'Reprovado',
            'reprovado_frequencia' => 'Reprovado por frequência',
            'transferido' => 'Transferido',
            'em_curso' => 'Em curso',
            'cursando' => 'Em curso',
        ];
        $chave = strtolower(trim($situacao));

        return $map[$chave] ?? ($situacao !== '' ? $situacao : '—');
    }

    private function dataPorExtenso(string $iso): string
    {
        $dt = \DateTime::createFromFormat('Y-m-d', substr($iso, 0, 10));
        if (!$dt) {
            return date('d/m/Y');
        }
        $meses = [
            1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril',
            5 => 'maio', 6 => 'junho', 7 => 'julho', 8 => 'agosto',
            9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
        ];
        $dia = (int) $dt->format('j');
        $mes = $meses[(int) $dt->format('n')] ?? $dt->format('m');
        return $dia . ' de ' . $mes . ' de ' . $dt->format('Y');
    }

    /**
     * @return array<string,mixed>
     */
    private function unidadeDaTurma(int $turmaId): array
    {
        try {
            $coluna = $this->db->fetch("SHOW COLUMNS FROM turmas LIKE 'unidade_id'");
            if ($coluna !== false && $turmaId > 0) {
                $turma = $this->db->fetch(
                    'SELECT unidade_id FROM turmas WHERE id = :id LIMIT 1',
                    ['id' => $turmaId]
                );
                $unidadeId = (int) (is_array($turma) ? ($turma['unidade_id'] ?? 0) : 0);
                if ($unidadeId > 0) {
                    $direta = $this->db->fetch(
                        'SELECT * FROM unidades WHERE id = :id LIMIT 1',
                        ['id' => $unidadeId]
                    );
                    if (is_array($direta)) {
                        return $direta;
                    }
                }
            }
        } catch (\Throwable $e) {
            // segue o aluno da turma
        }
        try {
            $aluno = $this->db->fetch(
                'SELECT a.* FROM alunos a
                  INNER JOIN matricula m ON m.aluno_id = a.id AND m.turma_id = :t
                 ORDER BY m.id DESC LIMIT 1',
                ['t' => $turmaId]
            );
            if ($aluno) {
                $u = $this->declarations->getUnidadeForAluno($aluno);
                if (is_array($u)) {
                    return $u;
                }
            }
        } catch (\Throwable $e) {
            // segue fallback
        }
        try {
            $u = $this->declarations->getUnidadeForAluno([]);
            return is_array($u) ? $u : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<array<string,mixed>> $linhas
     */
    private function dataEncerramentoAta(array $linhas): string
    {
        $maisRecente = '';
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $data = substr(trim((string) ($linha['homologado_em'] ?? '')), 0, 10);
            if ($data !== '' && $data !== '0000-00-00' && $data > $maisRecente) {
                $maisRecente = $data;
            }
        }
        if ($maisRecente === '') {
            return '';
        }
        $dt = \DateTime::createFromFormat('Y-m-d', $maisRecente);

        return $dt instanceof \DateTime ? $dt->format('d/m/Y') : '';
    }

    /**
     * Matérias do boletim oficial da turma, e as do complementar para tirar o itinerário.
     *
     * @return array{permitidas:list<int>,bloqueadas:list<int>}
     */
    private function recorteMateriasDaAta(int $turmaId, int $serieId, int $ano): array
    {
        $vazio = ['permitidas' => [], 'bloqueadas' => []];
        try {
            if (!$this->db->fetch("SHOW TABLES LIKE 'boletins'")) {
                return $vazio;
            }
            $rows = $this->db->fetchAll(
                'SELECT nome, finalidade, ano_letivo, materias_ids, series_ids, turmas_ids
                 FROM boletins
                 WHERE ativo = 1'
            ) ?: [];
        } catch (\Throwable $e) {
            return $vazio;
        }

        $oficial = null;
        $oficialNota = 0;
        $bloqueadas = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $anoRow = (int) ($row['ano_letivo'] ?? 0);
            if ($ano > 0 && $anoRow > 0 && $anoRow !== $ano) {
                continue;
            }
            $turmas = $this->idsJson($row['turmas_ids'] ?? null);
            $series = $this->idsJson($row['series_ids'] ?? null);
            $nota = 0;
            if ($turmas !== [] && in_array($turmaId, $turmas, true)) {
                $nota = 3;
            } elseif ($series !== [] && $serieId > 0 && in_array($serieId, $series, true)) {
                $nota = 2;
            } elseif ($turmas === [] && $series === []) {
                $nota = 1;
            }
            if ($nota === 0) {
                continue;
            }
            $materias = $this->idsJson($row['materias_ids'] ?? null);
            $finalidade = (string) ($row['finalidade'] ?? 'oficial');
            $nome = mb_strtolower((string) ($row['nome'] ?? ''));
            $ehItinerario = $finalidade === 'complementar' || str_contains($nome, 'itiner');
            if ($ehItinerario) {
                foreach ($materias as $id) {
                    $bloqueadas[$id] = $id;
                }
                continue;
            }
            if ($materias !== [] && $nota >= $oficialNota) {
                $oficial = $materias;
                $oficialNota = $nota;
            }
        }
        $permitidas = [];
        foreach ($oficial ?? [] as $id) {
            if (!isset($bloqueadas[$id])) {
                $permitidas[] = $id;
            }
        }

        return [
            'permitidas' => $permitidas,
            'bloqueadas' => array_values($bloqueadas),
        ];
    }

    /**
     * @return list<int>
     */
    private function idsJson(mixed $raw): array
    {
        if (is_string($raw)) {
            $dec = json_decode($raw, true);
            $raw = is_array($dec) ? $dec : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                $id = (int) ($item['id'] ?? $item['materia_id'] ?? 0);
            } else {
                $id = (int) $item;
            }
            if ($id > 0) {
                $out[$id] = $id;
            }
        }

        return array_values($out);
    }

    /**
     * @return array<int, array{tipo:string,pai_id:int,nome:string}>
     */
    private function cadastroDasMaterias(): array
    {
        try {
            if (!$this->db->fetch("SHOW COLUMNS FROM `materias` LIKE 'tipo'")) {
                return [];
            }
            $temPai = (bool) $this->db->fetch("SHOW COLUMNS FROM `materias` LIKE 'pai_id'");
            $sql = $temPai
                ? 'SELECT id, nome, tipo, pai_id FROM materias'
                : 'SELECT id, nome, tipo, 0 AS pai_id FROM materias';
            $rows = $this->db->fetchAll($sql) ?: [];
            $out = [];
            foreach ($rows as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $out[$id] = [
                    'tipo' => (string) ($row['tipo'] ?? ''),
                    'pai_id' => (int) ($row['pai_id'] ?? 0),
                    'nome' => (string) ($row['nome'] ?? ''),
                ];
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<array<string,mixed>> $componentes
     * @return array<int,string>
     */
    private function siglasDasMaterias(array $componentes): array
    {
        $ids = [];
        foreach ($componentes as $comp) {
            $id = (int) ($comp['materia_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        try {
            $coluna = $this->db->fetch("SHOW COLUMNS FROM `materias` LIKE 'sigla'");
            if (!$coluna) {
                return [];
            }
            $marcas = [];
            $params = [];
            $i = 0;
            foreach ($ids as $id) {
                $chave = 'id' . $i;
                $marcas[] = ':' . $chave;
                $params[$chave] = $id;
                $i++;
            }
            $rows = $this->db->fetchAll(
                'SELECT id, sigla FROM materias WHERE id IN (' . implode(', ', $marcas) . ')',
                $params
            ) ?: [];
            $out = [];
            foreach ($rows as $row) {
                $sigla = strtoupper((string) preg_replace('/[^A-Z0-9]/i', '', (string) ($row['sigla'] ?? '')));
                if ($sigla !== '') {
                    $out[(int) $row['id']] = substr($sigla, 0, 12);
                }
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param array<string,mixed> $turma
     * @return list<array<string,mixed>>
     */
    private function glossarioDaAta(array $turma): array
    {
        try {
            $codigo = $this->model->getLayoutCodigo('ata_completa');
            $codigoEtapa = $this->codigoModeloDaEtapa(
                'ata_completa',
                (int) ($turma['curso_novo_id'] ?? 0),
                (int) ($turma['serie_id'] ?? 0)
            );
            if ($codigoEtapa !== null && $codigoEtapa !== '') {
                $codigo = $codigoEtapa;
            }
            $modelo = $this->buscarModelo($codigo);
            if (!is_array($modelo)) {
                return [];
            }
            $estrutura = $modelo['estrutura'] ?? null;
            if (!is_array($estrutura)) {
                $estrutura = json_decode((string) ($modelo['estrutura_json'] ?? ''), true);
            }
            $glossario = is_array($estrutura) ? ($estrutura['glossario'] ?? null) : null;

            return is_array($glossario) ? $glossario : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param array<string,mixed>|null $modelo
     */
    private function modeloTemTabelaColetiva(?array $modelo): bool
    {
        if (!is_array($modelo)) {
            return false;
        }
        $bruto = (string) ($modelo['estrutura_json'] ?? '');
        if ($bruto === '' && isset($modelo['estrutura'])) {
            $bruto = (string) json_encode($modelo['estrutura']);
        }

        return str_contains($bruto, 'tabela_coletiva');
    }

    /**
     * @return list<array{codigo:string,nome:string}>
     */
    public function modelosDisponiveis(): array
    {
        $out = [];
        try {
            // Decisão 30: todos os modelos ativos, com o tipo de cada um; a tela de Layouts oferece a
            // cada documento só os do próprio tipo (ModeloDocumentoService::modelosDoTipo).
            $rows = $this->db->fetchAll(
                'SELECT codigo, nome, estrutura_json FROM secretaria_modelos_documentos WHERE ativo = 1 ORDER BY nome ASC'
            );
            foreach ($rows ?: [] as $m) {
                $codigo = (string) ($m['codigo'] ?? '');
                if ($codigo === '') {
                    continue;
                }
                $out[] = [
                    'codigo' => $codigo,
                    'nome' => (string) ($m['nome'] ?? $codigo),
                    'estrutura_json' => (string) ($m['estrutura_json'] ?? ''),
                ];
            }
        } catch (\Throwable $e) {
            // schema ainda não aplicado
        }
        if ($out === []) {
            foreach (ResultadoAcademico::LAYOUT_PADRAO as $codigo) {
                $out[] = ['codigo' => $codigo, 'nome' => $codigo];
            }
        }
        return $out;
    }
}

if (!class_exists('DocumentoOficialService', false) && class_exists(__NAMESPACE__ . '\\DocumentoOficialService', false)) {
    class_alias(__NAMESPACE__ . '\\DocumentoOficialService', 'DocumentoOficialService');
}
