<?php

namespace App\Modulos\Biblioteca\Services;

class BibliotecaEtiquetaPdf
{
    private static ?\Dompdf\FontMetrics $metricas = null;

    /**
     * @param array<string, mixed> $modelo
     * @param list<list<int|null>> $paginas
     * @param array<int, array<string, mixed>> $itens
     * @param array<string, mixed> $config
     */
    public static function binario(array $modelo, array $paginas, array $itens, array $config, string $logo, bool $teste): string
    {
        $opcoes = new \Dompdf\Options();
        $opcoes->set('isRemoteEnabled', false);
        $opcoes->set('defaultFont', 'DejaVu Sans');
        $pdf = new \Dompdf\Dompdf($opcoes);
        $pdf->loadHtml(self::html($modelo, $paginas, $itens, $config, $logo, $teste), 'UTF-8');
        $mm = 72 / 25.4;
        $pdf->setPaper([0, 0, (float) $modelo['papel_largura_mm'] * $mm, (float) $modelo['papel_altura_mm'] * $mm]);
        $pdf->render();

        return $pdf->output();
    }

    /**
     * @param array<string, mixed> $modelo
     * @param list<list<int|null>> $paginas
     * @param array<int, array<string, mixed>> $itens
     * @param array<string, mixed> $config
     */
    public static function html(array $modelo, array $paginas, array $itens, array $config, string $logo, bool $teste): string
    {
        $lombada = max(20.0, min(40.0, (float) ($config['largura_lombada_mm'] ?? 30)));
        $ajusteX = max(-10.0, min(10.0, (float) ($config['ajuste_x_mm'] ?? 0)));
        $ajusteY = max(-10.0, min(10.0, (float) ($config['ajuste_y_mm'] ?? 0)));
        $largura = (float) $modelo['etiqueta_largura_mm'];
        $altura = (float) $modelo['etiqueta_altura_mm'];
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            @page { margin: 0; }
            body { margin: 0; }
            .folha { position: relative; width: ' . self::mm($modelo['papel_largura_mm']) . '; height: ' . self::mm($modelo['papel_altura_mm']) . '; page-break-after: always; }
            .et { position: absolute; overflow: hidden; box-sizing: border-box; }
            .teste { border: 0.2mm solid #111; }
            /* Tudo em posição absoluta e milímetros: o Dompdf não soma float com margem. */
            .faixa { position: absolute; left: 1.5mm; top: 1.5mm; width: 3mm; height: ' . self::mm($altura - 3) . '; }
            .lombada { position: absolute; left: 6mm; top: 2.5mm; font-size: 9.5pt; line-height: 6mm; white-space: nowrap; }
            .dobra { position: absolute; top: 1.5mm; width: 0; height: ' . self::mm($altura - 3) . '; border-left: 0.2mm dotted #bbbbbb; }
            .frente { position: absolute; top: 2mm; }
            .cabeca, .titulo, .autor { white-space: nowrap; overflow: hidden; }
            .cabeca { font-size: 6.2pt; color: #555555; line-height: 3.2mm; }
            .cabeca strong { color: #1f2a5a; }
            .titulo { font-size: 8.3pt; font-weight: bold; line-height: 4mm; margin-top: 0.6mm; }
            .autor { font-size: 8pt; line-height: 3.8mm; }
            .barras { position: absolute; height: 8.5mm; }
            .tombo { position: absolute; font-size: 9pt; line-height: 3.6mm; }
            .logo { position: absolute; width: 14mm; height: 14mm; }
        </style></head><body>';
        foreach ($paginas as $pagina) {
            $html .= '<div class="folha">';
            foreach ($pagina as $indice => $id) {
                $canto = BibliotecaEtiquetaFolha::canto($modelo, $indice + 1);
                $estilo = 'left:' . self::mm($canto['x'] + $ajusteX) . ';top:' . self::mm($canto['y'] + $ajusteY)
                    . ';width:' . self::mm($largura) . ';height:' . self::mm($altura) . ';';
                if ($teste) {
                    $html .= '<div class="et teste" style="' . $estilo . '"><div style="font-size:7pt;padding:1mm;">' . ($indice + 1) . '</div></div>';
                    continue;
                }
                if ($id === null || !isset($itens[$id])) {
                    continue;
                }
                $html .= '<div class="et" style="' . $estilo . '">' . self::etiqueta($itens[$id], $lombada, $largura, $altura, $logo) . '</div>';
            }
            $html .= '</div>';
        }
        if ($teste) {
            $html .= '<div style="position:absolute;left:3mm;top:2mm;font-size:7pt;">Folha de teste · régua 10 mm';
            for ($i = 0; $i < 10; $i++) {
                $html .= '<span style="display:inline-block;width:10mm;border-left:0.3mm solid #000;height:3mm;"></span>';
            }
            $html .= '</div>';
        }

        return $html . '</body></html>';
    }

    /**
     * Lombada (faixa, classificação, Cutter, ano, EX) até a dobra; frente com cabeçalho,
     * título, autor, código de barras e tombo; logo no canto inferior direito.
     *
     * @param array<string, mixed> $item
     */
    private static function etiqueta(array $item, float $lombada, float $larguraEtiqueta, float $altura, string $logo): string
    {
        $faixa = $item['faixa'] !== '' ? '<div class="faixa" style="background:' . $item['faixa'] . ';"></div>' : '';
        $linhas = '';
        foreach ($item['lombada'] as $linha) {
            $linhas .= '<div>' . self::h((string) $linha) . '</div>';
        }
        $comLogo = $logo !== '' && $item['logo'];
        $inicio = $lombada + 2.5;
        $largura = $larguraEtiqueta - $inicio - 2;
        $cabeca = '';
        if ($item['cabeca'] !== []) {
            // Primeira parte em negrito; as seguintes ocupam o que sobra da linha.
            $partes = [];
            $resto = $largura;
            foreach (array_values($item['cabeca']) as $indice => $nome) {
                $prefixo = $indice === 0 ? '' : ' · ';
                $texto = self::caber((string) $nome, $resto - self::largura($prefixo, 6.2, false), 6.2, $indice === 0);
                if ($texto === '') {
                    break;
                }
                $resto -= self::largura($prefixo . $texto, 6.2, $indice === 0);
                $partes[] = $indice === 0 ? '<strong>' . self::h($texto) . '</strong>' : self::h($texto);
            }
            $cabeca = '<div class="cabeca">' . implode(' · ', $partes) . '</div>';
        }
        $barras = '';
        $codigo = BibliotecaCodigo128::pngBase64((string) $item['barras']);
        if ($codigo !== '') {
            $modulos = strlen(BibliotecaCodigo128::modulos((string) $item['barras'])) + 20;
            $disponivel = max(18.0, $largura - ($comLogo ? 16 : 0));
            $larguraBarras = min($modulos * 0.33, $disponivel);
            $barras = '<img class="barras" alt="" src="data:image/png;base64,' . $codigo . '" style="left:' . self::mm($inicio)
                . ';top:' . self::mm($altura - 14.2) . ';width:' . self::mm($larguraBarras) . ';">';
        }
        $marca = $comLogo
            ? '<img class="logo" alt="" src="' . $logo . '" style="left:' . self::mm($larguraEtiqueta - 16) . ';top:' . self::mm($altura - 16) . ';">'
            : '';

        return $faixa
            . '<div class="lombada">' . $linhas . '</div>'
            . '<div class="dobra" style="left:' . self::mm($lombada) . ';"></div>'
            . '<div class="frente" style="left:' . self::mm($inicio) . ';width:' . self::mm($largura) . ';">' . $cabeca
            . '<div class="titulo">' . self::h(self::caber((string) $item['titulo'], $largura, 8.3, true)) . '</div>'
            . '<div class="autor">' . self::h(self::caber((string) $item['autor'], $largura, 8.0, false)) . '</div></div>'
            . $barras
            . '<div class="tombo" style="left:' . self::mm($inicio) . ';top:' . self::mm($altura - 5.4) . ';">' . self::h((string) $item['tombo']) . '</div>'
            . $marca;
    }

    /** Corta o texto com "…" para caber na largura (mm), medindo na fonte do PDF. */
    public static function caber(string $texto, float $larguraMm, float $tamanhoPt, bool $negrito): string
    {
        $texto = trim($texto);
        $limite = $larguraMm - 0.5;
        if ($texto === '' || $limite <= 0 || self::largura($texto, $tamanhoPt, $negrito) <= $limite) {
            return $limite > 0 ? $texto : '';
        }
        $base = rtrim($texto, '…');
        $min = 0;
        $max = mb_strlen($base);
        while ($min < $max) {
            $meio = intdiv($min + $max + 1, 2);
            if (self::largura(rtrim(mb_substr($base, 0, $meio)) . '…', $tamanhoPt, $negrito) <= $limite) {
                $min = $meio;
            } else {
                $max = $meio - 1;
            }
        }

        return $min > 0 ? rtrim(mb_substr($base, 0, $min)) . '…' : '';
    }

    private static function largura(string $texto, float $tamanhoPt, bool $negrito): float
    {
        if (self::$metricas === null) {
            self::$metricas = (new \Dompdf\Dompdf((new \Dompdf\Options())->set('defaultFont', 'DejaVu Sans')))->getFontMetrics();
        }
        $fonte = self::$metricas->getFont('DejaVu Sans', $negrito ? 'bold' : 'normal');

        return self::$metricas->getTextWidth($texto, $fonte, $tamanhoPt) / 72 * 25.4;
    }

    private static function h(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function mm(float|int|string $valor): string
    {
        return rtrim(rtrim(number_format((float) $valor, 2, '.', ''), '0'), '.') . 'mm';
    }
}
