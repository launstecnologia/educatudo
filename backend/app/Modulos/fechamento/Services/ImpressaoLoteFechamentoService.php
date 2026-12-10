<?php

namespace App\Modulos\Fechamento\Services;

use App\Modulos\VidaEscolar\Services\VidaEscolarPdfService;
use App\Services\HistoricoEscolarService;

/**
 * Impressão em lote do fechamento homologado:
 * ficha individual, histórico, consolidado final e ata completa da turma.
 */
class ImpressaoLoteFechamentoService
{
    public const DOCUMENTOS = [
        'ficha' => 'Ficha individual',
        'historico' => 'Histórico escolar',
        'resultado' => 'Consolidado final',
        'ata_completa' => 'Ata completa da turma',
        'relatorio' => 'Relatório de fechamento por turma',
    ];

    /** Os quatro documentos do pacote, na ordem de impressão. */
    public const PACOTE = ['ficha', 'historico', 'resultado', 'ata_completa'];

    /** @return array<string,string> Documentos que esta escola imprime em lote. */
    public static function documentosDaEscola(): array
    {
        if (\App\Modulos\ModelosDocumentos\Services\AtaCompletaTurmaService::disponivel()) {
            return self::DOCUMENTOS;
        }

        return array_diff_key(self::DOCUMENTOS, ['ata_completa' => true]);
    }

    /** @return list<string> O pacote desta escola, na ordem de impressão. */
    public static function pacoteDaEscola(): array
    {
        return array_values(array_filter(self::PACOTE, static fn (string $d): bool => isset(self::documentosDaEscola()[$d])));
    }

    public const TIPO_JOB = 'fechamento_impressao_lote';

    public const TIPO_ARQUIVO = 'fechamento_impressao';

    /** Acima disso a geração pede uma turma, para não montar a escola inteira. */
    public const MAX_ALUNOS = 80;

    /** Uma etapa inteira (ensino médio, por exemplo) cabe neste recorte. A escola toda, não. */
    public const MAX_TURMAS_GERACAO = 40;

    public const PREFIXO_ETAPA = 'etapa:';

    private string $rotuloJob = '';

    private \App\Services\DocumentoOficialService $documentos;
    private HistoricoEscolarService $historicos;
    private VidaEscolarPdfService $pdfHistorico;

    public function __construct(
        ?\App\Services\DocumentoOficialService $documentos = null,
        ?HistoricoEscolarService $historicos = null,
        ?VidaEscolarPdfService $pdfHistorico = null
    ) {
        $this->documentos = $documentos ?? new \App\Services\DocumentoOficialService();
        $this->historicos = $historicos ?? new HistoricoEscolarService();
        $this->pdfHistorico = $pdfHistorico ?? new VidaEscolarPdfService();
    }

    /**
     * @param list<array<string,mixed>> $paineis
     * @return array{pode:bool,total_turmas:int,homologadas:int,pendentes:list<string>,total_alunos:int}
     */
    public function resumo(array $paineis): array
    {
        $homologadas = 0;
        $pendentes = [];
        $alunos = 0;
        foreach ($paineis as $painel) {
            $nome = trim((string) ($painel['turma']['nome'] ?? 'Turma'));
            if (($painel['status'] ?? '') === FechamentoMaquinaEstados::HOMOLOGADO) {
                $homologadas++;
                $alunos += (int) ($painel['resumo']['total'] ?? 0);
                continue;
            }
            $pendentes[] = $nome !== '' ? $nome : 'Turma';
        }
        $total = count($paineis);

        return [
            'pode' => $total > 0 && $homologadas === $total,
            'total_turmas' => $total,
            'homologadas' => $homologadas,
            'pendentes' => $pendentes,
            'total_alunos' => $alunos,
        ];
    }

    public function escopoInformado(int $turmaId, string $serie, string $segmento = ''): bool
    {
        return $turmaId > 0 || trim($serie) !== '' || trim($segmento) !== '';
    }

    /**
     * @return array{serie:string,segmento:string}
     */
    public function interpretarSerie(string $serieBruta): array
    {
        $serieBruta = trim($serieBruta);
        $prefixo = self::PREFIXO_ETAPA;
        if (str_starts_with($serieBruta, $prefixo)) {
            $segmento = self::rotuloCurso(trim(substr($serieBruta, strlen($prefixo))));
            if ($segmento !== '') {
                return ['serie' => '', 'segmento' => $segmento];
            }
        }

        return ['serie' => $serieBruta, 'segmento' => ''];
    }

    /**
     * Nome do curso no cadastro (Cursos e Séries). "medio" vira "Ensino Médio".
     */
    public static function rotuloCurso(string $nome): string
    {
        $limpo = trim($nome);
        if ($limpo === '') {
            return '';
        }
        $chave = mb_strtolower($limpo);
        $chave = strtr($chave, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'ê' => 'e',
            'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u',
            'ç' => 'c',
        ]);
        $mapa = [
            'medio' => 'Ensino Médio',
            'ensino medio' => 'Ensino Médio',
            'fundamental' => 'Ensino Fundamental',
            'ensino fundamental' => 'Ensino Fundamental',
            'fundamental ii' => 'Ensino Fundamental II',
            'fundamental 2' => 'Ensino Fundamental II',
            'fundamental i' => 'Ensino Fundamental I',
            'fundamental 1' => 'Ensino Fundamental I',
            'infantil' => 'Educação Infantil',
            'educacao infantil' => 'Educação Infantil',
            'eja' => 'EJA',
        ];

        return $mapa[$chave] ?? $limpo;
    }

    /**
     * Etapa da turma: nome do curso, senão o tipo de ensino, senão o sufixo da série (EM/EF).
     *
     * @param array<string,mixed> $turma
     */
    public static function segmentoDaTurma(array $turma): string
    {
        $curso = trim((string) ($turma['curso_nome'] ?? ''));
        if ($curso !== '') {
            return self::rotuloCurso($curso);
        }
        $tipo = trim((string) ($turma['tipo_ensino'] ?? ''));
        if ($tipo !== '') {
            return self::rotuloCurso($tipo);
        }
        $serie = trim((string) ($turma['serie'] ?? ''));
        if (preg_match('/(?:^|[^a-z])em(?:[^a-z]|$)|m[eé]dio/ui', $serie) === 1) {
            return 'Ensino Médio';
        }
        if (preg_match('/(?:^|[^a-z])ef(?:[^a-z]|$)|fundamental/ui', $serie) === 1) {
            return 'Ensino Fundamental';
        }

        return '';
    }

    /**
     * Etapas com mais de uma série, para a opção "inteiro".
     *
     * @param list<array<string,mixed>> $turmas
     * @return list<string>
     */
    public function segmentosDasTurmas(array $turmas): array
    {
        $porSegmento = [];
        foreach ($turmas as $turma) {
            $segmento = self::segmentoDaTurma($turma);
            $serie = trim((string) ($turma['serie'] ?? ''));
            if ($segmento === '' || $serie === '') {
                continue;
            }
            $porSegmento[$segmento][$serie] = true;
        }
        $lista = [];
        foreach ($porSegmento as $segmento => $series) {
            if (count($series) >= 2) {
                $lista[] = $segmento;
            }
        }
        sort($lista, SORT_NATURAL);

        return $lista;
    }

    /**
     * PDFs do período já salvos. ok=false quando o storage não deixou listar de uma vez.
     *
     * @return array{ok:bool,chaves:array<string,true>}
     */
    public function mapaChavesDoPeriodo(int $ano, string $periodoTipo, int $periodoNumero, string $slug): array
    {
        $periodoTipo = strtolower(preg_replace('/[^a-z]/i', '', $periodoTipo) ?: 'ano');
        $prefixo = $ano . '/' . $periodoTipo . '-' . $periodoNumero;
        $lista = $this->media($slug)->listarChaves(self::TIPO_ARQUIVO, $prefixo);
        if ($lista === null) {
            return ['ok' => false, 'chaves' => []];
        }
        $chaves = [];
        foreach ($lista as $chave) {
            $chaves[$chave] = true;
        }

        return ['ok' => true, 'chaves' => $chaves];
    }

    /**
     * @param list<array<string,mixed>> $paineis
     */
    public function exigirEscopoLeve(array $paineis, string $documento): void
    {
        $resumo = $this->resumo($paineis);
        if ($resumo['total_turmas'] > 12) {
            throw new \RuntimeException('Escolha uma turma ou uma série menor. Este recorte ainda tem ' . $resumo['total_turmas'] . ' turmas.');
        }
        if (in_array($documento, ['ficha', 'historico'], true) && $resumo['total_alunos'] > self::MAX_ALUNOS) {
            $nome = self::DOCUMENTOS[$documento] ?? 'documento';
            throw new \RuntimeException(
                'Este recorte tem ' . $resumo['total_alunos'] . ' alunos. Escolha uma turma com até '
                . self::MAX_ALUNOS . ' alunos para gerar ' . $nome . '.'
            );
        }
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{arquivo:string,documento:string,andamento:string}
     */
    public function executarJob(array $payload): array
    {
        $jobId = (int) ($payload['_job_id'] ?? 0);
        $documento = (string) ($payload['documento'] ?? '');
        $anoLetivo = (int) ($payload['ano_letivo'] ?? 0);
        $periodoTipo = (string) ($payload['periodo_tipo'] ?? 'ano');
        $periodoNumero = (int) ($payload['periodo_numero'] ?? 0);
        $turmaId = (int) ($payload['turma_id'] ?? 0);
        $serie = trim((string) ($payload['serie'] ?? ''));
        $usuarioId = (int) ($payload['user_id'] ?? 0);
        $this->rotuloJob = trim((string) ($payload['turma_nome'] ?? ''));
        $slug = $this->slugTenant((string) ($payload['tenant_slug'] ?? ''));
        if ($jobId <= 0 || $anoLetivo <= 0 || !isset(self::DOCUMENTOS[$documento])) {
            throw new \RuntimeException('Lote de impressão incompleto.');
        }
        if (!$this->escopoInformado($turmaId, $serie)) {
            throw new \RuntimeException('Escolha uma turma ou uma série antes de gerar.');
        }
        $this->gravarAndamento($jobId, $documento, 'Lendo a turma…');

        $paineis = (new FechamentoService())->painel($anoLetivo, $periodoTipo, $periodoNumero, $turmaId, $serie);
        $resumo = $this->resumo($paineis);
        if (!$resumo['pode']) {
            throw new \RuntimeException('A impressão em lote só fica disponível quando todas as turmas deste filtro estão homologadas.');
        }
        $chave = self::chavePdf($anoLetivo, $periodoTipo, $periodoNumero, $turmaId, $serie, $documento);
        $this->gravarAndamento($jobId, $documento, 'Montando documentos…');
        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
        }
        $config = $this->configApp();
        $config['tenant']['slug'] = $slug;
        $html = $this->htmlParaImpressao(
            $documento,
            $paineis,
            $anoLetivo,
            $periodoTipo,
            $periodoNumero,
            $usuarioId,
            $config,
            '',
            $jobId
        );
        $this->gravarAndamento($jobId, $documento, 'Gerando o PDF…');
        $orientacao = in_array($documento, ['relatorio', 'ata_completa'], true) ? 'landscape' : 'portrait';
        $pdf = $this->pdfDeHtml($html, $orientacao);
        unset($html);
        if ($pdf === '') {
            throw new \RuntimeException('O PDF saiu vazio.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'fechpdf');
        if ($tmp === false || file_put_contents($tmp, $pdf) === false) {
            throw new \RuntimeException('Não foi possível gravar o PDF temporário.');
        }
        try {
            $media = $this->media($slug);
            if (!$media->put(self::TIPO_ARQUIVO, $chave, $tmp, 'application/pdf')) {
                throw new \RuntimeException('Não foi possível salvar o PDF no armazenamento da escola.');
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }

        return [
            'arquivo' => $chave,
            'arquivo_key' => $chave,
            'documento' => $documento,
            'andamento' => 'PDF salvo',
            'rotulo' => $this->rotuloJob,
            'tenant_slug' => $slug,
        ];
    }

    public static function chavePdf(
        int $ano,
        string $periodoTipo,
        int $periodoNumero,
        int $turmaId,
        string $serie,
        string $documento
    ): string {
        $periodoTipo = strtolower(preg_replace('/[^a-z]/i', '', $periodoTipo) ?: 'ano');
        $documento = strtolower(preg_replace('/[^a-z_]/i', '', $documento) ?: 'doc');
        if ($turmaId > 0) {
            $escopo = 'turma-' . $turmaId;
        } else {
            $slugSerie = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $serie));
            $slugSerie = trim($slugSerie, '-');
            $escopo = 'serie-' . ($slugSerie !== '' ? $slugSerie : 'x') . '-' . substr(md5($serie), 0, 8);
        }

        // v16 da ata: média anual sai do resultado Colag, igual à coluna Média do boletim.
        $versao = match ($documento) {
            'resultado', 'historico', 'ficha' => 'v6',
            'ata_completa' => 'v16',
            default => 'v2',
        };
        $arquivo = $documento . '_' . $versao . '.pdf';

        return $ano . '/' . $periodoTipo . '-' . $periodoNumero . '/' . $escopo . '/' . $arquivo;
    }

    /**
     * Nomes já usados para o mesmo PDF. O mais novo vem primeiro.
     * Consolidado, ficha e histórico não herdam arquivo antigo: o layout mudou.
     *
     * @return list<string>
     */
    public static function chavesPdf(
        int $ano,
        string $periodoTipo,
        int $periodoNumero,
        int $turmaId,
        string $serie,
        string $documento
    ): array {
        $atual = self::chavePdf($ano, $periodoTipo, $periodoNumero, $turmaId, $serie, $documento);
        $documento = strtolower(preg_replace('/[^a-z_]/i', '', $documento) ?: 'doc');
        if (in_array($documento, ['resultado', 'ficha', 'historico', 'ata_completa'], true)) {
            return [$atual];
        }
        $pasta = dirname($atual);
        $nomes = [$documento . '.pdf'];
        $chaves = [$atual];
        foreach ($nomes as $nome) {
            $chave = $pasta . '/' . $nome;
            if (!in_array($chave, $chaves, true)) {
                $chaves[] = $chave;
            }
        }

        return $chaves;
    }

    public function chaveJaSalva(
        int $ano,
        string $periodoTipo,
        int $periodoNumero,
        int $turmaId,
        string $serie,
        string $documento,
        string $slug
    ): string {
        foreach (self::chavesPdf($ano, $periodoTipo, $periodoNumero, $turmaId, $serie, $documento) as $chave) {
            if ($this->pdfSalvo($chave, $slug)) {
                return $chave;
            }
        }

        return '';
    }

    /**
     * PDF já salvo só é reaproveitado. Histórico em rascunho não conta: o clique emite o documento.
     *
     * @param array<string,mixed> $painel
     */
    public function podeReaproveitarPdf(
        string $documento,
        string $chave,
        string $slug,
        array $painel,
        int $anoLetivo,
        string $periodoTipo,
        int $periodoNumero,
        bool $arquivoJaVisto = false
    ): bool {
        if ($arquivoJaVisto !== true && !$this->pdfSalvo($chave, $slug)) {
            return false;
        }
        if ($documento !== 'historico') {
            return true;
        }
        $turmaId = (int) ($painel['turma']['id'] ?? 0);
        if ($turmaId <= 0) {
            return false;
        }
        $preview = $this->documentos->homologacao()->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $viuAluno = false;
        foreach ($preview['linhas'] ?? [] as $linha) {
            $alunoId = (int) ($linha['aluno']['id'] ?? 0);
            if ($alunoId <= 0) {
                continue;
            }
            $viuAluno = true;
            if ($this->historicoOficial($this->historicos->listarPorAluno($alunoId)) === null) {
                return false;
            }
        }

        return $viuAluno;
    }

    public function pdfSalvo(string $chave, string $slug): bool
    {
        if (!$this->chaveValida($chave)) {
            return false;
        }

        return $this->media($slug)->exists(self::TIPO_ARQUIVO, $chave);
    }

    public function lerPdf(string $chave, string $slug): ?string
    {
        if (!$this->chaveValida($chave)) {
            return null;
        }

        return $this->media($slug)->getContents(self::TIPO_ARQUIVO, $chave);
    }

    public function chaveValida(string $chave): bool
    {
        return preg_match('#^\d{4}/[a-z]+-\d+/(turma-\d+|serie-[a-z0-9-]+)/[a-z0-9_]+\.pdf$#', $chave) === 1;
    }

    public static function caminhoArquivo(int $jobId, string $slug): ?string
    {
        if ($jobId <= 0) {
            return null;
        }
        $dir = self::diretorio($slug);
        $path = $dir . '/lote_' . $jobId . '.html';
        $realDir = realpath($dir);
        $realFile = realpath($path);
        if ($realDir === false || $realFile === false || !str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $realFile;
    }

    public static function diretorio(string $slug): string
    {
        $limpo = preg_replace('/[^a-z0-9_-]/i', '', $slug);
        if (!is_string($limpo) || $limpo === '') {
            throw new \RuntimeException('Slug da escola ausente; não é possível gravar a impressão.');
        }
        $base = defined('BASE_PATH') ? (string) BASE_PATH : dirname(__DIR__, 4);
        return rtrim($base, '/\\') . '/storage/exports/' . $limpo . '/fechamento';
    }

    /**
     * @param list<array<string,mixed>> $paineis
     * @param array<string,mixed>|null $configApp
     */
    public function htmlParaImpressao(
        string $documento,
        array $paineis,
        int $anoLetivo,
        string $periodoTipo,
        int $periodoNumero,
        int $usuarioId,
        ?array $configApp,
        string $voltarUrl,
        int $jobId = 0
    ): string {
        if (!isset(self::documentosDaEscola()[$documento])) {
            throw new \InvalidArgumentException('Documento de impressão desconhecido.');
        }
        $resumo = $this->resumo($paineis);
        if (!$resumo['pode']) {
            throw new \RuntimeException('A impressão em lote só fica disponível quando todas as turmas deste filtro estão homologadas.');
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        $this->exigirEscopoLeve($paineis, $documento);
        $avisos = [];
        $htmls = [];
        $feitos = 0;
        $totalFolhas = $this->estimarFolhas($paineis, $documento);
        $orientacao = in_array($documento, ['relatorio', 'ata_completa'], true) ? 'landscape' : 'portrait';

        foreach ($paineis as $painel) {
            $turmaId = (int) ($painel['turma']['id'] ?? 0);
            $turmaNome = trim((string) ($painel['turma']['nome'] ?? 'Turma'));
            if ($turmaId <= 0) {
                continue;
            }
            $this->pulso($jobId, $feitos, $totalFolhas, $documento);
            if ($documento === 'relatorio' || $documento === 'resultado' || $documento === 'ata_completa') {
                $emitido = $documento === 'resultado'
                    ? $this->documentos->emitirAta(
                        $turmaId,
                        $anoLetivo,
                        $periodoTipo,
                        $periodoNumero,
                        $usuarioId > 0 ? $usuarioId : null,
                        $configApp,
                        false
                    )
                    : ($documento === 'ata_completa'
                    ? $this->documentos->emitirAtaCompleta(
                        $turmaId,
                        $anoLetivo,
                        $periodoTipo,
                        $periodoNumero,
                        $usuarioId > 0 ? $usuarioId : null,
                        $configApp,
                        false
                    )
                    : $this->documentos->emitirRelatorio(
                        'relatorio_fechamento',
                        $turmaId,
                        $anoLetivo,
                        $periodoTipo,
                        $periodoNumero,
                        $usuarioId > 0 ? $usuarioId : null,
                        $configApp,
                        [],
                        false
                    ));
                $htmls[] = (string) ($emitido['html'] ?? '');
                $feitos++;
                if (($emitido['orientacao'] ?? '') === 'landscape') {
                    $orientacao = 'landscape';
                }
                continue;
            }

            $preview = $this->documentos->homologacao()->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
            foreach ($preview['linhas'] ?? [] as $linha) {
                $alunoId = (int) ($linha['aluno']['id'] ?? 0);
                $alunoNome = trim((string) ($linha['aluno']['nome'] ?? 'Aluno'));
                if ($alunoId <= 0) {
                    continue;
                }
                if ($documento === 'ficha') {
                    try {
                        $emitido = $this->documentos->emitirFicha(
                                $alunoId,
                                $turmaId,
                                $anoLetivo,
                                $periodoTipo,
                                $periodoNumero,
                                $usuarioId > 0 ? $usuarioId : null,
                                $configApp,
                                false
                            );
                        $htmls[] = (string) ($emitido['html'] ?? '');
                        $feitos++;
                        $this->pulso($jobId, $feitos, $totalFolhas, $documento);
                        if (($emitido['orientacao'] ?? '') === 'landscape') {
                            $orientacao = 'landscape';
                        }
                    } catch (\Throwable $e) {
                        $avisos[] = $turmaNome . ' — ' . $alunoNome . ': ' . $e->getMessage();
                    }
                    continue;
                }
                $historico = $this->htmlHistoricoAluno($alunoId, $alunoNome, $turmaNome, $usuarioId, $configApp, $avisos);
                if ($historico !== null) {
                    $htmls[] = $historico;
                    $feitos++;
                    $this->pulso($jobId, $feitos, $totalFolhas, $documento);
                }
            }
        }

        $htmls = array_values(array_filter($htmls, static fn ($html) => trim($html) !== ''));
        if ($htmls === []) {
            $detalhe = $avisos !== [] ? ' ' . implode(' ', $avisos) : '';
            throw new \RuntimeException('Nenhum documento para imprimir neste filtro.' . $detalhe);
        }

        return $this->juntarParaImpressao(
            self::DOCUMENTOS[$documento],
            $htmls,
            $orientacao,
            $avisos,
            $voltarUrl
        );
    }

    /**
     * Cria rascunho de conclusão só para aluno que ainda não tem histórico.
     *
     * @param list<array<string,mixed>> $paineis
     * @return array{criados:int,existentes:int,falhas:list<string>}
     */
    public function prepararHistoricos(array $paineis, int $anoLetivo, string $periodoTipo, int $periodoNumero, int $usuarioId): array
    {
        $criados = 0;
        $existentes = 0;
        $falhas = [];
        foreach ($paineis as $painel) {
            if (($painel['status'] ?? '') !== FechamentoMaquinaEstados::HOMOLOGADO) {
                continue;
            }
            $turmaId = (int) ($painel['turma']['id'] ?? 0);
            $turmaNome = trim((string) ($painel['turma']['nome'] ?? 'Turma'));
            if ($turmaId <= 0) {
                continue;
            }
            $preview = $this->documentos->homologacao()->previewTurma(
                $turmaId,
                $anoLetivo,
                $periodoTipo,
                $periodoNumero
            );
            foreach ($preview['linhas'] ?? [] as $linha) {
                $alunoId = (int) ($linha['aluno']['id'] ?? 0);
                $alunoNome = trim((string) ($linha['aluno']['nome'] ?? 'Aluno'));
                if ($alunoId <= 0) {
                    continue;
                }
                $docs = $this->historicos->listarPorAluno($alunoId);
                if ($this->historicoOficial($docs) !== null || $this->historicoRascunho($docs) !== null) {
                    $existentes++;
                    continue;
                }
                $gerado = $this->historicos->gerarRascunho($alunoId, 'Conclusao', $usuarioId > 0 ? $usuarioId : null);
                if (!empty($gerado['success'])) {
                    $criados++;
                    continue;
                }
                $falhas[] = $turmaNome . ' — ' . $alunoNome . ': ' . (string) ($gerado['error'] ?? 'falha ao gerar rascunho');
            }
        }

        return [
            'criados' => $criados,
            'existentes' => $existentes,
            'falhas' => $falhas,
        ];
    }

    /**
     * @param list<string> $avisos
     * @param array<string,mixed>|null $configApp
     */
    private function htmlHistoricoAluno(
        int $alunoId,
        string $alunoNome,
        string $turmaNome,
        int $usuarioId,
        ?array $configApp,
        array &$avisos
    ): ?string {
        $docs = $this->historicos->listarPorAluno($alunoId);
        $doc = $this->historicoOficial($docs);
        if ($doc === null) {
            $emitido = $this->historicos->emitirRascunhoDoFechamento($alunoId, $usuarioId);
            if (empty($emitido['success'])) {
                $avisos[] = $turmaNome . ' — ' . $alunoNome . ': ' . (string) ($emitido['error'] ?? 'não foi possível emitir o histórico.');
                return null;
            }
            $doc = $this->historicos->findById((int) ($emitido['id'] ?? 0));
        }
        if ($doc === null) {
            $avisos[] = $turmaNome . ' — ' . $alunoNome . ': não foi possível emitir o histórico.';
            return null;
        }
        $dados = $this->historicos->dadosParaPdf((int) ($doc['id'] ?? 0));
        if (!$dados) {
            $avisos[] = $turmaNome . ' — ' . $alunoNome . ': não foi possível montar o histórico.';
            return null;
        }
        $dados['resultado_labels'] = HistoricoEscolarService::rotulosResultadoOficiais();
        try {
            return $this->pdfHistorico->htmlHistorico($dados, $configApp);
        } catch (\Throwable $e) {
            $avisos[] = $turmaNome . ' — ' . $alunoNome . ': ' . $e->getMessage();
            return null;
        }
    }

    /**
     * @param list<array<string,mixed>> $docs
     * @return array<string,mixed>|null
     */
    private function historicoOficial(array $docs): ?array
    {
        foreach ($docs as $doc) {
            if (in_array((string) ($doc['status'] ?? ''), ['Assinado', 'Emitido', 'Entregue'], true)) {
                return $doc;
            }
        }

        return null;
    }

    /**
     * @param list<array<string,mixed>> $docs
     * @return array<string,mixed>|null
     */
    private function historicoRascunho(array $docs): ?array
    {
        foreach ($docs as $doc) {
            if (in_array((string) ($doc['status'] ?? ''), ['Conferido', 'Rascunho'], true)) {
                return $doc;
            }
        }

        return null;
    }

    /**
     * O Abrir PDF do layout já é a folha inteira. Reembrulhar o HTML tirava
     * a classe da página e a grade saía mais apertada que o modelo.
     *
     * @param list<string> $htmls
     */
    private function todasFolhasDeLayout(array $htmls): bool
    {
        if ($htmls === []) {
            return false;
        }
        foreach ($htmls as $html) {
            if (!str_contains($html, 'folha-impressa') && !str_contains($html, 'doc-linha')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $htmls
     */
    private function juntarFolhasDeLayout(array $htmls): string
    {
        $base = $htmls[0];
        if (count($htmls) === 1) {
            return $base;
        }
        if (!preg_match('/^(.*<body[^>]*>)(.*)(<\/body>.*)$/is', $base, $abertura)) {
            return $base;
        }
        $extras = '';
        foreach (array_slice($htmls, 1) as $html) {
            if (!preg_match('/<body[^>]*>(.*)<\/body>/is', $html, $corpo)) {
                continue;
            }
            $extras .= '<div style="page-break-before:always;break-before:page;">' . $corpo[1] . '</div>';
        }

        return $abertura[1] . $abertura[2] . $extras . $abertura[3];
    }

    /**
     * @param list<string> $htmls
     * @param list<string> $avisos
     */
    private function juntarParaImpressao(string $titulo, array $htmls, string $orientacao, array $avisos, string $voltarUrl): string
    {
        if ($this->todasFolhasDeLayout($htmls)) {
            return $this->juntarFolhasDeLayout($htmls);
        }

        $css = '';
        $corpos = [];
        foreach ($htmls as $html) {
            if ($css === '' && preg_match('/<style[^>]*>(.*?)<\/style>/is', $html, $estilo)) {
                $css = (string) $estilo[1];
            }
            if (preg_match('/<body[^>]*>(.*)<\/body>/is', $html, $corpo)) {
                $corpos[] = (string) $corpo[1];
            } else {
                $corpos[] = $html;
            }
        }
        $ultimo = count($corpos) - 1;
        $partes = [];
        foreach ($corpos as $i => $corpo) {
            $quebra = $i < $ultimo ? 'page-break-after:always;break-after:page;' : '';
            $partes[] = '<section class="lote-folha" style="' . $quebra . '">' . $corpo . '</section>';
        }
        $size = $orientacao === 'landscape' ? 'A4 landscape' : 'A4 portrait';
        if (preg_match('/@page\s*\{/', $css)) {
            $css = (string) preg_replace('/@page\s*\{/', '@page { size: ' . $size . '; ', $css, 1);
            $pagina = '';
        } else {
            $pagina = '@page { size: ' . $size . '; margin: 12mm; }';
        }
        $avisosHtml = '';
        if ($avisos !== []) {
            $itens = '';
            foreach ($avisos as $aviso) {
                $itens .= '<li>' . htmlspecialchars($aviso, ENT_QUOTES, 'UTF-8') . '</li>';
            }
            $avisosHtml = '<div class="lote-avisos"><strong>Antes de imprimir</strong><ul>' . $itens . '</ul></div>';
        }
        $tituloEsc = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        $voltarEsc = htmlspecialchars($voltarUrl, ENT_QUOTES, 'UTF-8');

        return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>' . $tituloEsc . '</title><style>'
            . $css
            . $pagina
            . '.lote-barra{position:sticky;top:0;z-index:5;display:flex;justify-content:space-between;gap:12px;align-items:center;padding:12px 16px;background:#0f172a;color:#fff;font-family:sans-serif}'
            . '.lote-barra a,.lote-barra button{font:inherit;border:0;border-radius:8px;padding:8px 14px;cursor:pointer;text-decoration:none}'
            . '.lote-barra a{background:transparent;color:#fff}'
            . '.lote-barra button{background:#fff;color:#0f172a;font-weight:700}'
            . '.lote-avisos{margin:16px;padding:12px 16px;border:1px solid #fcd34d;background:#fffbeb;color:#92400e;font-family:sans-serif;font-size:14px}'
            . '.lote-avisos ul{margin:8px 0 0;padding-left:18px}'
            . '@media print{.lote-barra,.lote-avisos{display:none!important}}'
            . '</style></head><body>'
            . '<div class="lote-barra"><a href="' . $voltarEsc . '">Voltar ao fechamento</a>'
            . '<strong>' . $tituloEsc . '</strong>'
            . '<button type="button" data-csp-click="print">Imprimir</button></div>'
            . $avisosHtml
            . implode('', $partes)
            . '</body></html>';
    }

    /**
     * @param list<array<string,mixed>> $paineis
     */
    private function estimarFolhas(array $paineis, string $documento): int
    {
        if ($documento === 'resultado' || $documento === 'relatorio' || $documento === 'ata_completa') {
            return count($paineis);
        }
        $total = 0;
        foreach ($paineis as $painel) {
            $total += (int) ($painel['resumo']['total'] ?? 0);
        }

        return $total;
    }

    private function pulso(int $jobId, int $feitos, int $total, string $documento): void
    {
        if ($jobId <= 0) {
            return;
        }
        \App\Services\AIJobService::renovarHeartbeat($jobId);
        $nome = self::DOCUMENTOS[$documento] ?? 'Documento';
        $this->gravarAndamento($jobId, $documento, $nome . ': ' . $feitos . ' de ' . max($total, $feitos));
    }

    private function gravarAndamento(int $jobId, string $documento, string $andamento): void
    {
        if ($jobId <= 0) {
            return;
        }
        $db = \App\Core\Database::getInstance();
        if (!$db->tableExists('ai_jobs')) {
            return;
        }
        try {
            $db->query(
                'UPDATE ai_jobs SET result = :result WHERE id = :id AND status = :status',
                [
                    'result' => json_encode([
                        'documento' => $documento,
                        'rotulo' => $this->rotuloJob,
                        'andamento' => $andamento,
                        'iniciado_em' => date('Y-m-d H:i:s'),
                    ], JSON_UNESCAPED_UNICODE),
                    'id' => $jobId,
                    'status' => 'processing',
                ]
            );
        } catch (\Throwable $e) {
            error_log('ImpressaoLoteFechamento andamento job=' . $jobId . ': ' . $e->getMessage());
        }
    }

    /**
     * A faixa de voltar/imprimir fica só na tela. O PDF começa no documento.
     */
    private function htmlSemBarraDeTela(string $html): string
    {
        $limpo = preg_replace('/<div class="lote-barra">.*?<\/div>/is', '', $html);
        $limpo = preg_replace('/<div class="lote-avisos">.*?<\/div>/is', '', is_string($limpo) ? $limpo : $html);

        return is_string($limpo) ? $limpo : $html;
    }

    private function pdfDeHtml(string $html, string $orientacao): string
    {
        $html = $this->htmlSemBarraDeTela($html);
        if (str_contains($html, 'doc-linha') || str_contains($html, 'seed-folha')) {
            $folha = (new \App\Modulos\ModelosDocumentos\Services\GeradorPdfFolhaService())->gerarSeFolhaOficial($html);
            if (is_string($folha) && $folha !== '') {
                return $folha;
            }
        }

        $autoload = dirname(__DIR__, 4) . '/vendor/autoload.php';
        if (!class_exists(\Dompdf\Dompdf::class) && is_file($autoload)) {
            require_once $autoload;
        }
        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('defaultMediaType', 'print');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientacao === 'landscape' ? 'landscape' : 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    private function media(string $slug): \App\Services\MediaStorageService
    {
        $config = $this->configApp();
        $config['tenant']['slug'] = $slug;

        return new \App\Services\MediaStorageService($config);
    }

    /**
     * @return array<string,mixed>
     */
    private function configApp(): array
    {
        static $carregado = null;
        if (is_array($carregado)) {
            return $carregado;
        }
        $path = dirname(__DIR__, 4) . '/config/app.php';
        if (!is_file($path)) {
            return $carregado = [];
        }
        $loaded = require $path;
        if (!is_array($loaded) && function_exists('env')) {
            $loaded = [
                'media' => [
                    'storage' => env('MEDIA_STORAGE', 'local'),
                    'local_base' => dirname($path),
                    'files_base' => 'storage/files',
                    'tenant_prefix' => env('MEDIA_TENANT_PREFIX', '') === 'true',
                ],
                'aws' => [
                    'bucket' => env('AWS_BUCKET', ''),
                    'key' => env('AWS_ACCESS_KEY', ''),
                    'secret' => env('AWS_SECRET_KEY', ''),
                    'region' => env('AWS_REGION', 'us-east-1'),
                ],
                'tenant' => [
                    'slug' => defined('TENANT_SLUG') ? (string) TENANT_SLUG : '',
                ],
            ];
        }

        return $carregado = is_array($loaded) ? $loaded : [];
    }

    private function slugTenant(string $slug): string
    {
        $limpo = preg_replace('/[^a-z0-9_-]/i', '', $slug);
        if (is_string($limpo) && $limpo !== '') {
            return $limpo;
        }
        if (defined('TENANT_SLUG')) {
            $constante = preg_replace('/[^a-z0-9_-]/i', '', (string) TENANT_SLUG);
            if (is_string($constante) && $constante !== '') {
                return $constante;
            }
        }
        throw new \RuntimeException('Slug da escola ausente; não é possível gravar a impressão.');
    }
}

if (!class_exists('ImpressaoLoteFechamentoService', false) && class_exists(__NAMESPACE__ . '\\ImpressaoLoteFechamentoService', false)) {
    class_alias(__NAMESPACE__ . '\\ImpressaoLoteFechamentoService', 'ImpressaoLoteFechamentoService');
}
