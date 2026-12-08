<?php

namespace App\Modulos\ModelosDocumentos\Services;

/**
 * Transforma o JSON do editor visual em HTML (tabelas — compatível com Dompdf).
 */
class DocumentoRenderer
{
    /** @var array<string,string> */
    private array $vars;

    /**
     * @param array<string,mixed> $estrutura
     * @param array<string,string> $vars
     * @return array{cabecalho:string,corpo:string,rodape:string}
     */
    public function renderizarPartes(array $estrutura, array $vars): array
    {
        $this->vars = $vars;
        $pagina = $estrutura['page'] ?? [];
        $faixas = [];
        $regras = [];
        foreach (['header' => 'ocultarCabecalho', 'footer' => 'ocultarRodape'] as $area => $ocultar) {
            $html = empty($pagina[$ocultar]) ? $this->renderizarArea($estrutura[$area]['sections'] ?? []) : '';
            $altura = max(0, min(100, (int) ($pagina['altura'][$area] ?? 0)));
            $faixas[$area] = $altura && $html !== '' ? '<div style="min-height:' . $altura . 'mm">' . $html . '</div>' : $html;
            $regra = $pagina['paginas'][$area] ?? '';
            if ($html !== '' && is_string($regra) && preg_match('/^(?:[*]|[1-9][0-9]*(?:,[1-9][0-9]*)*)$/D', $regra)) {
                $regras[$area] = array_fill_keys(explode(',', $regra), true);
            }
        }
        $secoes = $estrutura['body']['sections'] ?? [];
        if (!$regras) {
            return ['cabecalho' => $faixas['header'], 'corpo' => $this->renderizarArea($secoes), 'rodape' => $faixas['footer']];
        }

        // Somente quebras explícitas definem páginas antes da composição pelo motor de PDF.
        $folhas = [1 => ''];
        $n = 1;
        foreach ($secoes as $secao) {
            if (!is_array($secao) || $this->secaoSemConteudo($secao)) {
                continue;
            }
            if (!empty($secao['pageBreakBefore']) && $folhas[$n] !== '') {
                $folhas[++$n] = '';
            }
            $secao['pageBreakBefore'] = false;
            // A ferramenta Nova página insere um elemento na coluna atual.
            if (count($secao['columns']) === 1) {
                $itens = $secao['columns'][0]['elements'];
                $secao['columns'][0]['elements'] = [];
                foreach ($itens as $item) {
                    if (($item['type'] ?? '') !== 'quebra_pagina') {
                        $secao['columns'][0]['elements'][] = $item;
                        continue;
                    }
                    if (!$this->secaoSemConteudo($secao)) {
                        $folhas[$n] .= $this->renderizarSecao($secao);
                        $secao['columns'][0]['elements'] = [];
                    }
                    $folhas[++$n] = '';
                }
            }
            if (!$this->secaoSemConteudo($secao)) {
                $folhas[$n] .= $this->renderizarSecao($secao);
            }
        }
        $corpo = '';
        foreach ($folhas as $numero => $conteudo) {
            $ancorar = false;
            foreach (['header', 'footer'] as $area) {
                $padrao = $area === 'header' ? 1 : $n;
                $mostrar = isset($regras[$area])
                    ? isset($regras[$area]['*']) || isset($regras[$area][$numero])
                    : $numero === $padrao;
                if ($mostrar) {
                    $faixa = $faixas[$area];
                    if ($area === 'footer' && !empty($pagina['rodapeNoFim'])) {
                        $ancorar = true;
                        $faixa = '<div class="doc-rodape-fim" data-doc-rodape-fim="1">' . $faixa . '</div>';
                    }
                    $conteudo = $area === 'header' ? $faixa . $conteudo : $conteudo . $faixa;
                }
            }
            $classe = $ancorar ? ' class="doc-pagina-ancorada"' : '';
            $quebra = $numero > 1 ? ' style="page-break-before:always"' : '';
            $corpo .= '<div' . $classe . $quebra . '>' . $conteudo . '</div>';
        }
        return ['cabecalho' => '', 'corpo' => $corpo, 'rodape' => ''];
    }

    /**
     * @param list<array<string,mixed>> $secoes
     */
    private function renderizarArea(array $secoes): string
    {
        $html = '';
        foreach ($secoes as $secao) {
            if (!is_array($secao) || $this->secaoSemConteudo($secao)) {
                continue;
            }
            $html .= $this->renderizarSecao($secao);
        }
        return $html;
    }

    private function aplicarBordasQuadro(string $html, mixed $bordas): string
    {
        if (!is_array($bordas)) {
            return $html;
        }
        $chaves = [];
        $css = '';
        foreach (['divisoria-espessura', 'divisoria-cor', 'grade-espessura', 'grade-cor'] as $chave) {
            $valor = $bordas[$chave] ?? null;
            if (str_ends_with($chave, '-espessura') && is_numeric($valor) && is_finite((float) $valor)) {
                $valor = round(max(0, min(8, (float) $valor)) * 4) / 4 . 'px';
            } elseif (!str_ends_with($chave, '-cor') || !is_string($valor) || !preg_match('/^#[a-f0-9]{6}$/iD', $valor)) {
                continue;
            }
            $chaves[] = $chave;
            $css .= '--doc-' . $chave . ':' . $valor . ';';
        }
        return $chaves === [] ? $html : '<div data-doc-bordas-quadro="' . implode(' ', $chaves) . '" style="' . $css . '">' . $html . '</div>';
    }

    /**
     * @param array<string,mixed> $secao
     */
    private function secaoSemConteudo(array $secao): bool
    {
        foreach ($secao['columns'] ?? [] as $col) {
            if (!is_array($col)) {
                continue;
            }
            $els = $col['elements'] ?? [];
            if (is_array($els) && $els !== []) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string,mixed> $secao
     */
    private function renderizarSecao(array $secao): string
    {
        $cols = is_array($secao['columns'] ?? null) ? $secao['columns'] : [];
        if ($cols === []) {
            $cols = [['width' => 100, 'elements' => []]];
        }
        $est = is_array($secao['style'] ?? null) ? $secao['style'] : [];
        $quebraAntes = !empty($secao['pageBreakBefore']);
        $quebraDentro = !empty($secao['avoidBreak']);
        $wrapStyle = $this->cssCaixa($est);
        if ($quebraAntes) {
            $wrapStyle .= 'page-break-before:always;';
        }
        if ($quebraDentro) {
            $wrapStyle .= 'page-break-inside:avoid;';
        }
        $solta = $this->htmlTabelaSolta($secao);
        if ($solta !== null) {
            return '<div class="doc-secao tabela-coletiva-wrap" style="page-break-inside:auto;' . $wrapStyle . '">'
                . $solta
                . '</div>';
        }

        $tds = [];
        $colgroup = [];
        $n = count($cols);
        foreach (array_values($cols) as $i => $col) {
            if (!is_array($col)) {
                continue;
            }
            $w = $this->larguraColuna($col, $n);
            $inner = '';
            $els = is_array($col['elements'] ?? null) ? $col['elements'] : [];
            foreach ($els as $el) {
                if (is_array($el)) {
                    $inner .= $this->renderizarElemento($el);
                }
            }
            if ($inner === '') {
                $inner = '<p style="margin:0;">&nbsp;</p>';
            }
            $colStyle = $this->cssCaixa(is_array($col['style'] ?? null) ? $col['style'] : []);
            $valign = $this->valign((string) ($col['vAlign'] ?? $est['vAlign'] ?? 'top'));
            $colgroup[] = '<col style="width:' . $w . '%">';
            $tds[] = '<td class="doc-col" style="width:' . $w . '%;vertical-align:' . $valign
                . ';border:none;' . $colStyle . '">' . $inner . '</td>';
        }

        return '<div class="doc-secao" style="' . $wrapStyle . '">'
            . '<table class="doc-linha" width="100%" border="0" style="width:100%;border-collapse:collapse;table-layout:fixed;border:none;">'
            . '<colgroup>' . implode('', $colgroup) . '</colgroup>'
            . '<tbody><tr>' . implode('', $tds) . '</tr></tbody></table>'
            . '</div>';
    }

    /**
     * Grade longa não pode ficar dentro de table.doc-linha: o Dompdf não quebra
     * a linha externa e a tabela nasce numa página sem o timbre.
     *
     * @param array<string,mixed> $secao
     */
    private function htmlTabelaSolta(array $secao): ?string
    {
        $cols = is_array($secao['columns'] ?? null) ? array_values($secao['columns']) : [];
        if (count($cols) !== 1 || !is_array($cols[0])) {
            return null;
        }
        $els = is_array($cols[0]['elements'] ?? null) ? array_values($cols[0]['elements']) : [];
        if (count($els) !== 1 || !is_array($els[0])) {
            return null;
        }
        $tipo = (string) ($els[0]['type'] ?? '');
        if (!in_array($tipo, ['tabela_coletiva', 'historico'], true)) {
            return null;
        }

        return $this->renderizarElemento($els[0]);
    }

    /**
     * @param array<string,mixed> $col
     */
    private function larguraColuna(array $col, int $total): int
    {
        $w = (int) ($col['width'] ?? 0);
        if ($w < 1) {
            $w = $total > 0 ? (int) floor(100 / $total) : 100;
        }
        return max(10, min(100, $w));
    }

    /**
     * @param array<string,mixed> $el
     */
    private function renderizarElemento(array $el): string
    {
        $tipo = (string) ($el['type'] ?? 'texto');
        $props = is_array($el['props'] ?? null) ? $el['props'] : [];
        $style = is_array($el['style'] ?? null) ? $el['style'] : [];
        $css = $this->cssCaixa($style) . $this->cssTipo($style);
        $isMedia = $tipo === 'logo' || $tipo === 'imagem';
        $align = $this->align((string) ($style['textAlign'] ?? $props['align'] ?? ''));
        if ($align !== '' && !$isMedia) {
            $css .= 'text-align:' . $align . ';';
        }
        $ocultarVazio = !empty($el['hideIfEmpty']);
        $html = match ($tipo) {
            'titulo' => $this->blocoTitulo($props, $css),
            'texto', 'texto_rico' => $this->blocoTexto($props, $css),
            'html' => $this->blocoHtmlLivre($this->blocoHtml($props), $css, 'edoc-ajuste-folha'),
            'logo' => $this->blocoLogo($props, $css),
            'imagem' => $this->blocoImagem($props, $css),
            'linha' => '<hr style="border:none;border-top:1px solid #d1d5db;margin:8px 0;">',
            'espacador' => '<div style="height:' . $this->px((int) ($props['height'] ?? 16)) . 'px;"></div>',
            'quebra_pagina' => '<div style="page-break-after:always;height:1px;"></div>',
            'pagina' => '<p style="' . $css . '">Página {{pagina}} de {{total_paginas}}</p>',
            'dados_escola' => $this->tabelaChaveValor([
                'Escola' => '{{escola_nome}}',
                'CNPJ' => '{{escola_cnpj_numero}}',
                'Endereço' => '{{escola_endereco}}',
                'Contato' => '{{escola_docs}}',
            ], $css),
            'dados_aluno' => $this->tabelaChaveValor([
                'Aluno(a)' => '{{aluno_nome}}',
                'Código' => '{{aluno_codigo}}',
                'RA' => '{{aluno_ra}}',
                'CPF' => '{{aluno_cpf}}',
                'Nascimento' => '{{aluno_data_nasc}}',
                'Turma' => '{{turma_nome}}',
                'Série / Curso' => '{{serie}} · {{curso_nome}}',
            ], $css),
            'dados_responsavel' => $this->tabelaChaveValor([
                'Responsável' => '{{resp_nome}}',
                'CPF' => '{{resp_cpf}}',
                'Parentesco' => '{{resp_parentesco}}',
                'Telefone' => '{{resp_telefone}}',
                'E-mail' => '{{resp_email}}',
            ], $css),
            'dados_turma' => $this->tabelaChaveValor([
                'Turma' => '{{turma_nome}}',
                'Série' => '{{serie}}',
                'Curso' => '{{curso_nome}}',
                'Ano letivo' => '{{ano_letivo}}',
                'Período' => '{{periodo_label}}',
            ], $css),
            'tabela_aluno' => $this->tabelaChaveValor([
                'Aluno(a)' => '{{aluno_nome}}',
                'CPF' => '{{aluno_cpf}}',
                'Turma' => '{{turma_nome}}',
                'Série' => '{{serie}}',
                'Ano' => '{{ano_letivo}}',
            ], $css),
            'boletim' => $this->blocoBoletim($props, $css, 'boletim'),
            'demonstrativo_notas', 'tabela_notas' => $this->blocoBoletim($props, $css, 'demonstrativo_notas'),
            'tabela_coletiva' => $this->blocoTabelaColetiva($props, $style, $css),
            'tabela_frequencia' => $this->blocoHtmlLivre('{{frequencia_html}}', $css),
            'historico' => $this->blocoHtmlLivre('{{historico_html}}', $css),
            'resultado_final' => $this->tabelaChaveValor([
                'Situação final' => '{{situacao_final}}',
                'Frequência' => '{{frequencia_percentual}}',
            ], $css),
            'frequencia' => $this->blocoHtmlLivre(
                '<p style="margin:0 0 6px;font-weight:bold;">Frequência</p>'
                . '<p style="margin:0;">{{frequencia_percentual}}</p>{{frequencia_html}}',
                $css
            ),
            'observacoes' => $this->blocoHtmlLivre(
                '<p style="margin:0 0 6px;font-weight:bold;">Observações</p>'
                . '<p style="margin:0;">{{observacoes}}</p>',
                $css
            ),
            'assinaturas' => $this->blocoAssinaturas($props, $css),
            'qrcode' => '<p style="' . $css . 'font-size:8pt;color:#666;">QR Code na emissão (quando disponível)</p>',
            default => $this->blocoTexto($props, $css),
        };

        if ($ocultarVazio && $this->htmlVisualmenteVazio($html)) {
            return '';
        }
        $larguraFoto = $props['fotoAlunoLargura'] ?? null;
        if (is_numeric($larguraFoto) && (float) $larguraFoto > 0) {
            $larguraFoto = (int) round(max(5, min(200, (float) $larguraFoto)));
            $html = (string) preg_replace_callback(
                '/<[^>]*>|(\{\{\s*aluno_foto_html\s*\}\})/i',
                static fn (array $m): string => isset($m[1])
                    ? '<span class="edoc-foto-aluno" style="width:' . $larguraFoto . 'mm;">' . $m[1] . '</span>'
                    : $m[0],
                $html
            );
        }
        return $this->aplicarBordasQuadro($html, $props['bordasQuadro'] ?? null);
    }

    /**
     * @param array<string,mixed> $props
     */
    private function textoComPlaceholders(string $txt): string
    {
        $parts = preg_split('/(\{\{\s*[a-z0-9_]+\s*\}\})/i', $txt, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return htmlspecialchars($txt, ENT_QUOTES, 'UTF-8');
        }
        $out = '';
        foreach ($parts as $p) {
            if (preg_match('/^\{\{\s*([a-z0-9_]+)\s*\}\}$/i', $p, $m)) {
                $out .= '{{' . strtolower($m[1]) . '}}';
            } else {
                $out .= htmlspecialchars($p, ENT_QUOTES, 'UTF-8');
            }
        }
        return $out;
    }

    public static function cssAjusteFolha(): string
    {
        $arquivo = dirname(__DIR__, 4) . '/public/static/css/documento-ajuste-folha.css';
        return (string) file_get_contents($arquivo);
    }

    public static function htmlPermitido(string $html): string
    {
        $html = preg_replace('#<(script|iframe|object|embed|link|meta|form|svg)(\s[^>]*)?>.*?</\1>#is', '', $html) ?? $html;
        $html = strip_tags($html, '<p><br><strong><b><em><i><u><span><div><table><thead><tbody><tr><td><th><colgroup><col><h1><h2><h3><ul><ol><li><hr><img>');
        $html = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/javascript:/i', '', $html) ?? $html;
        $html = preg_replace_callback('/style\s*=\s*("|\')(.*?)\1/i', static function (array $m): string {
            $css = (string) preg_replace('/page-break[^;]*;?/i', '', $m[2]);
            $css = (string) preg_replace('/break-(before|after|inside)\s*:[^;]*;?/i', '', $css);
            $css = (string) preg_replace('/min-height\s*:\s*[^;]+;?/i', '', $css);
            $css = (string) preg_replace('/(?:^|[;])\s*height\s*:\s*100%\s*;?/i', '', $css);
            return 'style=' . $m[1] . trim($css) . $m[1];
        }, $html) ?? $html;
        $html = preg_replace_callback('/<img\b([^>]*)>/i', static function (array $m): string {
            $attrs = $m[1] ?? '';
            $src = '';
            if (preg_match('/src\s*=\s*("|\')([^"\']+)\1/i', $attrs, $sm)) {
                $src = $sm[2];
            }
            if (!preg_match('#^data:image/(png|jpeg|jpg|gif|webp);base64,[a-z0-9+/]+=*$#i', $src)) {
                return '';
            }
            if (strlen($src) > 400000) {
                return '';
            }
            // Reconstruir somente as medidas físicas geradas pela escrita livre.
            $estilo = '';
            if (preg_match('/\\bstyle\\s*=\\s*(["\\\'])(.*?)\\1/i', $attrs, $sm)) {
                $mm = [];
                foreach (explode(';', $sm[2]) as $item) {
                    if (preg_match('/^\\s*(width|left|top)\\s*:\\s*(-?\\d+(?:\\.\\d+)?)mm\\s*$/iD', $item, $medida)
                        && abs((float) $medida[2]) <= 420) {
                        $mm[strtolower($medida[1])] = (float) $medida[2];
                    }
                }
                if (($mm['width'] ?? 0) > 0) {
                    $estilo .= 'width:' . $mm['width'] . 'mm;vertical-align:middle;';
                }
                if (isset($mm['left'], $mm['top'])) {
                    $estilo .= 'position:relative;left:' . $mm['left'] . 'mm;top:' . $mm['top'] . 'mm;';
                }
            }
            $atributo = $estilo === '' ? '' : ' style="max-width:100%;height:auto;' . $estilo . '"';
            return '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt=""' . $atributo . '>';
        }, $html) ?? $html;
        // Remove espaço/nbsp órfão antes de vírgula (ex.: "RA IMP123 , está...").
        $html = preg_replace('/(?:&nbsp;|\s|\x{00A0})+,/u', ',', $html) ?? $html;
        return $html;
    }

    private function srcImagemPermitido(string $src): string
    {
        $src = trim($src);
        if (preg_match('#^data:image/(png|jpeg|jpg|gif|webp);base64,[a-z0-9+/]+=*$#i', $src) !== 1) {
            return '';
        }
        if (strlen($src) > 400000) {
            return '';
        }
        return $src;
    }

    /**
     * @param array<string,mixed> $props
     */
    private function blocoTitulo(array $props, string $css): string
    {
        $tag = in_array((string) ($props['tag'] ?? 'h1'), ['h1', 'h2', 'h3'], true) ? (string) $props['tag'] : 'h1';
        $raw = (string) ($props['html'] ?? $props['text'] ?? 'TÍTULO');
        if (str_contains($raw, '<')) {
            $txt = self::htmlPermitido($raw);
            $txt = preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', static function (array $m): string {
                return '{{' . strtolower($m[1]) . '}}';
            }, $txt) ?? $txt;
        } else {
            $txt = $this->textoComPlaceholders($raw !== '' ? $raw : 'TÍTULO');
        }
        $size = match ($tag) {
            'h2' => '13pt',
            'h3' => '11pt',
            default => '16pt',
        };
        $style = 'margin:0;';
        if (!preg_match('/font-size\s*:/i', $css)) {
            $style .= 'font-size:' . $size . ';';
        }
        return '<' . $tag . ' style="' . $style . $css . '">' . $txt . '</' . $tag . '>';
    }

    /**
     * @param array<string,mixed> $props
     */
    private function blocoTexto(array $props, string $css): string
    {
        $raw = (string) ($props['html'] ?? $props['text'] ?? '');
        if ($raw === '') {
            $raw = '<p>&nbsp;</p>';
        }
        if (str_contains($raw, '<')) {
            $txt = self::htmlPermitido($raw);
        } else {
            $txt = '<p style="margin:0;">' . nl2br($this->textoComPlaceholders($raw), false) . '</p>';
        }
        return '<div style="' . $css . '">' . $txt . '</div>';
    }

    /**
     * @param array<string,mixed> $props
     */
    private function blocoHtml(array $props): string
    {
        return self::htmlPermitido((string) ($props['html'] ?? ''));
    }

    /**
     * @param array<string,mixed> $props
     */
    private function blocoLogo(array $props, string $css): string
    {
        $w = (int) ($props['width'] ?? 120);
        $w = max(24, min(400, $w));
        $inner = '<span class="doc-logo-el" style="display:inline-block;max-width:' . $w . 'px;">{{logo_html}}</span>';

        return $this->blocoPosicionado($inner, $props, $css);
    }

    /**
     * @param array<string,mixed> $props
     */
    private function blocoImagem(array $props, string $css): string
    {
        $src = $this->srcImagemPermitido((string) ($props['src'] ?? ''));
        if ($src === '') {
            return '<p style="' . $css . 'color:#9ca3af;font-size:9pt;">[imagem]</p>';
        }
        $w = (int) ($props['width'] ?? 180);
        $w = max(24, min(700, $w));
        $inner = '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8')
            . '" alt="" style="max-width:' . $w . 'px;width:auto;height:auto;">';

        return $this->blocoPosicionado($inner, $props, $css);
    }

    /**
     * Centraliza logo/imagem na célula (tabela — Dompdf não honra flex).
     *
     * @param array<string,mixed> $props
     */
    private function blocoPosicionado(string $inner, array $props, string $css): string
    {
        $h = $this->align((string) ($props['align'] ?? 'center'));
        if ($h === '' || $h === 'justify') {
            $h = 'center';
        }

        return '<p style="margin:0;text-align:' . $h . ';' . $css . '">' . $inner . '</p>';
    }

    /**
     * @param array<string,mixed> $props
     */
    private function blocoAssinaturas(array $props, string $css): string
    {
        $qtd = (int) ($props['quantidade'] ?? 2);
        $qtd = max(1, min(3, $qtd));
        $celulas = [
            '<p style="text-align:center;margin:36px 0 0;">________________________</p>'
            . '<p class="nome" style="text-align:center;margin:4px 0 0;font-weight:bold;">{{resp_nome}}</p>'
            . '<p class="cargo" style="text-align:center;margin:0;">Responsável</p>',
            '<p style="text-align:center;margin:36px 0 0;">________________________</p>'
            . '<p class="nome" style="text-align:center;margin:4px 0 0;font-weight:bold;">{{assinante_nome}}</p>'
            . '<p class="cargo" style="text-align:center;margin:0;">{{assinante_cargo}}</p>',
            '<p style="text-align:center;margin:36px 0 0;">________________________</p>'
            . '<p class="nome" style="text-align:center;margin:4px 0 0;font-weight:bold;">{{secretario_nome}}</p>'
            . '<p class="cargo" style="text-align:center;margin:0;">Secretaria</p>',
        ];
        $larguras = $qtd === 1 ? [100] : ($qtd === 2 ? [50, 50] : [34, 33, 33]);
        $tds = [];
        $cols = [];
        for ($i = 0; $i < $qtd; $i++) {
            $w = $larguras[$i];
            $cols[] = '<col style="width:' . $w . '%">';
            $tds[] = '<td style="width:' . $w . '%;vertical-align:top;border:none;">' . $celulas[$i] . '</td>';
        }
        return '<div style="' . $css . '"><table width="100%" style="width:100%;border-collapse:collapse;table-layout:fixed;">'
            . '<colgroup>' . implode('', $cols) . '</colgroup><tr>' . implode('', $tds) . '</tr></table></div>';
    }

    /**
     * @param array<string,string> $linhas
     */
    private function tabelaChaveValor(array $linhas, string $css): string
    {
        $rows = '';
        foreach ($linhas as $label => $valor) {
            $rows .= '<tr><td class="label" style="width:32%;font-weight:bold;padding:4px 8px;border:1px solid #ccc;">'
                . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
                . '</td><td style="padding:4px 8px;border:1px solid #ccc;">' . $valor . '</td></tr>';
        }
        return '<table class="dados" width="100%" style="width:100%;border-collapse:collapse;margin:0 0 10px;'
            . $css . '">' . $rows . '</table>';
    }

    /**
     * @param array<string,mixed> $props
     * @param array<string,mixed> $style
     */
    private function blocoTabelaColetiva(array $props, array $style, string $css): string
    {
        $espaco = (int) ($props['espacoColuna'] ?? 5);
        if ($espaco < 1) {
            $espaco = 5;
        }
        $espaco = min(24, $espaco);
        $fonte = (float) ($style['fontSize'] ?? 0);
        $variavelFonte = ($fonte >= 4 && $fonte <= 72)
            ? '--ata-fonte:' . rtrim(rtrim(number_format($fonte, 2, '.', ''), '0'), '.') . 'pt;'
            : '';

        return '<div class="tabela-coletiva-wrap" style="' . $css . $variavelFonte
            . '--ata-espaco:' . $espaco . 'px;">{{tabela_html}}</div>';
    }

    /**
     * Aplica as larguras arrastadas no editor em cada grade da ata.
     * A amostra tem Nº, RA, nome, disciplinas, frequência e resultado.
     * Uma folha só com parte das disciplinas reaproveita esses papéis.
     *
     * @param list<int|float|string> $larguras
     */
    public static function aplicarLargurasAta(string $html, array $larguras): string
    {
        $numeros = [];
        foreach ($larguras as $valor) {
            if (!is_numeric($valor)) {
                continue;
            }
            $n = (float) $valor;
            if ($n > 0) {
                $numeros[] = $n;
            }
        }
        if (count($numeros) < 5) {
            return $html;
        }

        $saida = preg_replace_callback(
            '/<table class="([^"]*\bata\b[^"]*)">(?:\s*<colgroup\b[^>]*>.*?<\/colgroup>)?(\s*<thead>\s*<tr\b[^>]*>)(.*?)(<\/tr>)/is',
            static function (array $m) use ($numeros): string {
                $colunas = preg_match_all('/<th\b/i', $m[3]);
                if ($colunas < 4) {
                    return $m[0];
                }
                $comResultado = (bool) preg_match('/>\s*Resultado\s*</i', $m[3]);
                $pesos = self::pesosColunasAta($numeros, $colunas, $comResultado);
                if ($pesos === []) {
                    return $m[0];
                }
                $cg = '<colgroup>';
                foreach ($pesos as $peso) {
                    $cg .= '<col style="width:' . number_format($peso, 2, '.', '') . '%">';
                }
                $cg .= '</colgroup>';

                return '<table class="' . $m[1] . '">' . $cg . $m[2] . $m[3] . $m[4];
            },
            $html
        );

        return is_string($saida) ? $saida : $html;
    }

    /**
     * @param list<float> $salvas
     * @return list<float>
     */
    private static function pesosColunasAta(array $salvas, int $colunas, bool $comResultado): array
    {
        if (count($salvas) < 5) {
            return [];
        }
        $disciplinasSalvas = array_slice($salvas, 3, -2);
        $nDisc = $comResultado ? $colunas - 5 : $colunas - 3;
        if ($nDisc < 1 || $disciplinasSalvas === []) {
            return [];
        }
        if (count($disciplinasSalvas) === $nDisc) {
            $disciplinas = array_values($disciplinasSalvas);
        } else {
            $media = array_sum($disciplinasSalvas) / count($disciplinasSalvas);
            $disciplinas = array_fill(0, $nDisc, $media);
        }
        $pesos = array_merge(
            [(float) $salvas[0], (float) $salvas[1], (float) $salvas[2]],
            $disciplinas
        );
        if ($comResultado) {
            $pesos[] = (float) $salvas[count($salvas) - 2];
            $pesos[] = (float) $salvas[count($salvas) - 1];
        }
        if (count($pesos) !== $colunas) {
            return [];
        }
        $soma = array_sum($pesos) ?: 1.0;
        $out = [];
        foreach ($pesos as $peso) {
            $out[] = round($peso / $soma * 100, 2);
        }

        return $out;
    }

    private function blocoHtmlLivre(string $inner, string $css, string $classe = ''): string
    {
        $atributo = $classe !== '' ? ' class="' . $classe . '"' : '';
        return '<div' . $atributo . ' style="' . $css . '">' . $inner . '</div>';
    }

    /**
     * Boletim: HTML editável no editor (props.html). Se vazio, usa o quadro dinâmico.
     *
     * @param array<string,mixed> $props
     */
    private function blocoBoletim(array $props, string $css, string $tipo = 'boletim'): string
    {
        $html = trim((string) ($props['html'] ?? ''));
        $bim = (int) ($props['bimestre'] ?? 0);
        $chave = $tipo === 'boletim'
            ? 'quadro_notas_html'
            : ($bim >= 1 && $bim <= 4 ? ('quadro_notas_b' . $bim . '_html') : 'quadro_notas_html');
        $temMarcadorVivo = str_contains($html, '{{' . $chave . '}}')
            || str_contains($html, '{{boletim_html}}')
            || str_contains($html, '{{boletim_celula_');
        // Tabela gravada no editor fica com as notas daquela hora. Na emissão, usa o quadro vivo.
        if ($html === '' || (stripos($html, '<table') !== false && !$temMarcadorVivo)) {
            $html = '<div class="quadro-notas-wrap">{{' . $chave . '}}</div>';
        }
        // Protege os blocos CSS para não virarem texto no PDF ao sanitizar o HTML.
        $estilos = [];
        $html = preg_replace_callback('/<style\b[^>]*>(.*?)<\/style>/is', static function (array $m) use (&$estilos): string {
            $chave = 'EDOC_ESTILO_BOLETIM_' . count($estilos) . '_FIM';
            $estilos[$chave] = '<style type="text/css">' . $m[1] . '</style>';
            return $chave;
        }, $html) ?? $html;
        $out = strtr(self::htmlPermitido($html), $estilos);

        return $this->blocoHtmlLivre($out, $css);
    }

    /**
     * @param array<string,mixed> $est
     */
    private function cssCaixa(array $est): string
    {
        $out = '';
        foreach (['margin', 'padding'] as $box) {
            $v = $est[$box] ?? null;
            if (!is_array($v)) {
                continue;
            }
            $t = $this->num($v['top'] ?? 0);
            $r = $this->num($v['right'] ?? 0);
            $b = $this->num($v['bottom'] ?? 0);
            $l = $this->num($v['left'] ?? 0);
            if ($t + $r + $b + $l > 0) {
                $out .= $box . ':' . $t . 'px ' . $r . 'px ' . $b . 'px ' . $l . 'px;';
            }
        }
        $bg = trim((string) ($est['background'] ?? ''));
        if ($bg !== '' && preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $bg) === 1) {
            $out .= 'background:' . $bg . ';';
        }
        $border = strtolower((string) ($est['borderStyle'] ?? 'none'));
        if (in_array($border, ['solid', 'dashed', 'dotted'], true)) {
            $bw = max(0, min(8, (int) ($est['borderWidth'] ?? 1)));
            $bc = (string) ($est['borderColor'] ?? '#e5e7eb');
            if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $bc) !== 1) {
                $bc = '#e5e7eb';
            }
            $out .= 'border:' . $bw . 'px ' . $border . ' ' . $bc . ';';
        }
        $radius = (int) ($est['borderRadius'] ?? 0);
        if ($radius > 0) {
            $out .= 'border-radius:' . min(40, $radius) . 'px;';
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $est
     */
    private function cssTipo(array $est): string
    {
        $out = '';
        $size = (float) ($est['fontSize'] ?? 0);
        if (is_finite($size) && $size >= 4 && $size <= 72) {
            $out .= 'font-size:' . rtrim(rtrim(number_format($size, 2, '.', ''), '0'), '.') . 'pt;';
        }
        $weight = (string) ($est['fontWeight'] ?? '');
        if (in_array($weight, ['normal', 'bold', '600', '700'], true)) {
            $out .= 'font-weight:' . $weight . ';';
        }
        $color = (string) ($est['color'] ?? '');
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $color) === 1) {
            $out .= 'color:' . $color . ';';
        }
        $lh = (float) ($est['lineHeight'] ?? 0);
        if ($lh >= 1 && $lh <= 3) {
            $out .= 'line-height:' . $lh . ';';
        }
        if (!empty($est['italic'])) {
            $out .= 'font-style:italic;';
        }
        if (!empty($est['underline'])) {
            $out .= 'text-decoration:underline;';
        }
        return $out;
    }

    private function align(string $v): string
    {
        $v = strtolower(trim($v));
        return in_array($v, ['left', 'center', 'right', 'justify'], true) ? $v : '';
    }

    private function valign(string $v): string
    {
        return match (strtolower(trim($v))) {
            'middle', 'meio' => 'middle',
            'bottom', 'base' => 'bottom',
            default => 'top',
        };
    }

    private function num(mixed $v): int
    {
        return max(0, min(80, (int) $v));
    }

    private function px(int $v): int
    {
        return max(4, min(120, $v));
    }

    private function htmlVisualmenteVazio(string $html): bool
    {
        $txt = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return $txt === '' || $txt === '—';
    }
}

if (!class_exists('DocumentoRenderer', false) && class_exists(__NAMESPACE__ . '\\DocumentoRenderer', false)) {
    class_alias(__NAMESPACE__ . '\\DocumentoRenderer', 'DocumentoRenderer');
}
