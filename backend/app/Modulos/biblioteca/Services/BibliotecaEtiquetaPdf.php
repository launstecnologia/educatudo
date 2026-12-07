<?php

namespace App\Modulos\Biblioteca\Services;

class BibliotecaEtiquetaPdf
{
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
            .lombada { float: left; height: ' . self::mm($altura) . '; position: relative; font-size: 9.5pt; line-height: 6mm; padding: 1mm 1mm 1mm 4mm; }
            .faixa { position: absolute; left: 0; top: 0; bottom: 0; width: 3mm; }
            .frente { margin-left: ' . self::mm($lombada) . '; padding: 1.2mm 16mm 1mm 1.5mm; }
            .cabeca { font-size: 6.2pt; color: #444; line-height: 1.2; }
            .cabeca strong { color: #111; }
            .titulo { font-size: 8.3pt; font-weight: bold; line-height: 1.15; }
            .autor { font-size: 8pt; line-height: 1.15; }
            .tombo { font-size: 9pt; }
            .logo { position: absolute; right: 1mm; bottom: 1mm; width: 14mm; height: 14mm; }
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
                $html .= '<div class="et" style="' . $estilo . '">' . self::etiqueta($itens[$id], $lombada, $largura, $logo) . '</div>';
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
     * @param array<string, mixed> $item
     */
    private static function etiqueta(array $item, float $lombada, float $larguraEtiqueta, string $logo): string
    {
        $faixa = $item['faixa'] !== '' ? '<div class="faixa" style="background:' . $item['faixa'] . ';"></div>' : '';
        $linhas = '';
        foreach ($item['lombada'] as $linha) {
            $linhas .= '<div>' . self::h((string) $linha) . '</div>';
        }
        $cabeca = '';
        if ($item['cabeca'] !== []) {
            $partes = [];
            foreach ($item['cabeca'] as $indice => $nome) {
                $texto = self::h((string) $nome);
                $partes[] = $indice === 0 ? '<strong>' . $texto . '</strong>' : $texto;
            }
            $cabeca = '<div class="cabeca">' . implode(' · ', $partes) . '</div>';
        }
        $codigo = BibliotecaCodigo128::pngBase64((string) $item['barras']);
        $barras = '';
        if ($codigo !== '') {
            $modulos = strlen(BibliotecaCodigo128::modulos((string) $item['barras'])) + 20;
            $largura = $modulos * 0.33;
            $disponivel = max(18.0, $larguraEtiqueta - $lombada - ($logo !== '' && $item['logo'] ? 16 : 2));
            if ($largura > $disponivel) {
                $largura = $disponivel;
            }
            $barras = '<img alt="" src="data:image/png;base64,' . $codigo . '" style="height:8.5mm;width:' . self::mm($largura) . ';">';
        }
        $marca = ($logo !== '' && $item['logo']) ? '<img class="logo" alt="" src="' . $logo . '">' : '';

        return '<div class="lombada" style="width:' . self::mm($lombada) . ';">' . $faixa . $linhas . '</div>'
            . '<div class="frente">' . $cabeca
            . '<div class="titulo">' . self::h((string) $item['titulo']) . '</div>'
            . '<div class="autor">' . self::h((string) $item['autor']) . '</div>'
            . $barras
            . '<div class="tombo">' . self::h((string) $item['tombo']) . '</div>'
            . $marca . '</div>';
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
