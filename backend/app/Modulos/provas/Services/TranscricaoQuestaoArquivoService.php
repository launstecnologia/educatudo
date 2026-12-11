<?php

namespace App\Modulos\Provas\Services;

use App\Services\MediaStorageService;
use App\Services\OpenAIService;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Smalot\PdfParser\XObject\Image;

/**
 * Lê um PDF ou uma imagem de questão e devolve enunciado, alternativas e as figuras do arquivo.
 */
class TranscricaoQuestaoArquivoService
{
    private string $slugEscola = '';
    /**
     * @return list<array{enunciado:string,tipo:string,valor:float,alternativas:list<array{texto:string,correta:int,ordem:int}>,explicacao:?string}>
     */
    public function transcrever(string $caminho, string $mime, int $usuarioId, string $slugEscola, string $paginasJson = ''): array
    {
        $this->slugEscola = $this->slugLimpo($slugEscola);
        $figuras = [];
        $texto = '';

        if ($mime === 'application/pdf') {
            [$texto, $figuras, $maiorFigura] = $this->lerPdf($caminho, $usuarioId);
            if (mb_strlen(trim($texto)) < 40 && $maiorFigura !== '') {
                $openai = new OpenAIService();
                $texto = trim((string) $openai->transcreverComGoogleVision(base64_encode($maiorFigura), true));
            }
        } else {
            // A imagem enviada só serve para a leitura. O enunciado fica com o texto, sem a foto de origem.
            $texto = $this->ocrDoArquivo($caminho, $mime);
        }

        $texto = trim($texto);
        if ($texto === '') {
            throw new \RuntimeException('Não foi possível ler o texto deste arquivo.');
        }

        $recortesPdf = $mime === 'application/pdf' ? $this->recortarFigurasDoPdf($caminho, $usuarioId, $paginasJson) : ['recortes' => [], 'ancoras' => []];
        $extraidas = $this->estruturar($texto, count($figuras) + count($recortesPdf['recortes']));
        $extraidas = $this->completarEnunciados($texto, $extraidas);
        $extraidas = $this->atribuirGabarito($texto, $extraidas);
        $lista = [];
        foreach ($extraidas as $indiceQuestao => $questao) {
            $numero = $indiceQuestao + 1;
            $indice = (int) ($questao['figura'] ?? 0);
            $urls = [];
            $usouModelo = false;
            foreach ($recortesPdf['recortes'] as $recorte) {
                if ((int) ($recorte['numero'] ?? 0) !== $numero) {
                    continue;
                }
                $usouModelo = true;
                if (($recorte['onde'] ?? 'enunciado') === 'alternativa') {
                    $comFigura = $this->anexarFiguraNaAlternativa($questao, (string) ($recorte['letra'] ?? ''), (string) $recorte['url']);
                    if ($comFigura === null) {
                        $urls[] = (string) $recorte['url'];
                    } else {
                        $questao = $comFigura;
                    }
                    continue;
                }
                $urls[] = (string) $recorte['url'];
            }
            if (!$usouModelo) {
                foreach ($recortesPdf['recortes'] as $recorte) {
                    if ((int) ($recorte['numero'] ?? 0) !== 0) {
                        continue;
                    }
                    if ($this->recorteDaQuestao($recorte, $numero, $recortesPdf['ancoras'])) {
                        $urls[] = (string) $recorte['url'];
                    }
                }
            }
            if ($urls === [] && count($figuras) > 1 && $indice >= 1 && isset($figuras[$indice - 1])) {
                $urls[] = $figuras[$indice - 1];
            }
            $questao['enunciado'] = $this->montarEnunciado((string) ($questao['enunciado'] ?? ''), $urls);
            unset($questao['figura'], $questao['tem_figura'], $questao['numero']);
            $lista[] = $questao;
        }
        if ($lista === []) {
            throw new \RuntimeException('Não foi possível separar as questões deste arquivo.');
        }

        return $lista;
    }

    /**
     * @return array{0:string,1:list<string>,2:string}
     */
    private function lerPdf(string $caminho, int $usuarioId): array
    {
        if (!class_exists(Parser::class)) {
            return ['', [], ''];
        }
        $config = new Config();
        $config->setRetainImageContent(true);
        $pdf = (new Parser([], $config))->parseFile($caminho);
        $texto = trim($pdf->getText());
        $urls = [];
        $maior = '';
        $vistos = [];
        $paginas = 0;
        foreach ($pdf->getPages() as $pagina) {
            if (++$paginas > 8 || count($urls) >= 8) {
                break;
            }
            foreach ($pagina->getXObjects() as $objeto) {
                if (!$objeto instanceof Image || count($urls) >= 8) {
                    continue;
                }
                $bytes = $objeto->getContent();
                if (!is_string($bytes) || strlen($bytes) < 8000) {
                    continue;
                }
                $formato = $this->formatoImagem($bytes);
                if ($formato === null) {
                    continue;
                }
                $hash = md5($bytes);
                if (isset($vistos[$hash])) {
                    continue;
                }
                $vistos[$hash] = true;
                if (strlen($bytes) > strlen($maior)) {
                    $maior = $bytes;
                }
                $url = $this->publicarBytes($bytes, $formato['ext'], $formato['mime'], $usuarioId, 'figura');
                if ($url !== null) {
                    $urls[] = $url;
                }
            }
        }
        if (mb_strlen($texto) < 40 && $urls === []) {
            $texto = '';
        }

        return [$texto, $urls, $maior];
    }

    /**
     * Recorta gráfico e figura desenhados na página, que não vêm como arquivo de imagem.
     *
     * @return array{recortes:list<array{url:string,pagina:int,y:float}>,ancoras:list<array{numero:int,pagina:int,y:float}>}
     */
    private function recortarFigurasDoPdf(string $caminho, int $usuarioId, string $paginasJson = ''): array
    {
        $vazio = ['recortes' => [], 'ancoras' => []];
        $prontas = $this->paginasDoCliente($paginasJson);
        if ($prontas !== []) {
            return $this->recortarPaginasPreparadas($prontas, $usuarioId);
        }
        $pdftotext = $this->binario('pdftotext');
        $pdftoppm = $this->binario('pdftoppm');
        $ghostscript = $pdftoppm === null ? $this->binario('gs') : null;
        if (!function_exists('imagecreatefrompng') || $pdftotext === null || ($pdftoppm === null && $ghostscript === null)) {
            return $vazio;
        }
        $dir = sys_get_temp_dir() . '/prova_fig_' . bin2hex(random_bytes(4));
        if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
            return $vazio;
        }
        try {
            $html = $this->executar([$pdftotext, '-bbox-layout', '-f', '1', '-l', '6', $caminho, '-']);
            if ($pdftoppm !== null) {
                $codigo = $this->executarCodigo([$pdftoppm, '-png', '-r', '110', '-f', '1', '-l', '6', $caminho, $dir . '/pagina']);
            } else {
                $codigo = $this->executarCodigo([
                    $ghostscript,
                    '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=png16m', '-r110',
                    '-dFirstPage=1', '-dLastPage=6',
                    '-sOutputFile=' . $dir . '/pagina-%d.png',
                    $caminho,
                ]);
            }
            if ($html === '' || $codigo !== 0) {
                return $vazio;
            }
            preg_match_all('/<page width="([\d.]+)" height="([\d.]+)"[^>]*>(.*?)<\/page>/s', $html, $paginas, PREG_SET_ORDER);
            $prontas = [];
            foreach ($paginas as $indice => $pagina) {
                $numero = $indice + 1;
                $png = $dir . '/pagina-' . $numero . '.png';
                if (!is_file($png)) {
                    continue;
                }
                $prontas[] = [
                    'png' => $png,
                    'largura' => (float) $pagina[1],
                    'altura' => (float) $pagina[2],
                    'palavras' => $this->palavrasDaPagina($pagina[3]),
                    'pagina' => $numero,
                ];
            }

            return $this->recortarPaginasPreparadas($prontas, $usuarioId);
        } finally {
            foreach (glob($dir . '/*') ?: [] as $arquivo) {
                @unlink($arquivo);
            }
            @rmdir($dir);
        }
    }

    /**
     * @param array<string, mixed> $arquivos
     */
    public function guardarPaginasRenderizadas(string $dir, array $arquivos, string $palavrasJson): ?string
    {
        if (!isset($arquivos['tmp_name']) || !is_array($arquivos['tmp_name']) || !is_dir($dir)) {
            return null;
        }
        $meta = json_decode($palavrasJson, true);
        if (!is_array($meta)) {
            return null;
        }
        $quantidade = min(6, count($arquivos['tmp_name']));
        if ($quantidade < 1 || count($meta) < $quantidade) {
            return null;
        }
        $saida = [];
        for ($i = 0; $i < $quantidade; $i++) {
            if ((int) ($arquivos['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            if ((int) ($arquivos['size'][$i] ?? 0) > 4 * 1024 * 1024) {
                continue;
            }
            $tmp = (string) ($arquivos['tmp_name'][$i] ?? '');
            if ($tmp === '' || !is_file($tmp)) {
                continue;
            }
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? (string) finfo_file($finfo, $tmp) : '';
            if ($finfo) {
                finfo_close($finfo);
            }
            if ($mime !== 'image/png') {
                continue;
            }
            $info = $meta[$i] ?? null;
            if (!is_array($info)) {
                continue;
            }
            $largura = (float) ($info['largura'] ?? 0);
            $altura = (float) ($info['altura'] ?? 0);
            if ($largura < 100 || $altura < 100 || $largura > 2000 || $altura > 2000) {
                continue;
            }
            $palavras = $this->palavrasConfiaveis($info['palavras'] ?? []);
            if ($palavras === []) {
                continue;
            }
            $dest = $dir . '/pagina-' . ($i + 1) . '-' . bin2hex(random_bytes(4)) . '.png';
            if (!move_uploaded_file($tmp, $dest)) {
                continue;
            }
            @chmod($dest, 0600);
            $saida[] = [
                'png' => $dest,
                'largura' => $largura,
                'altura' => $altura,
                'palavras' => $palavras,
                'pagina' => $i + 1,
            ];
        }
        if ($saida === []) {
            return null;
        }
        $json = $dir . '/paginas-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($json, json_encode($saida, JSON_UNESCAPED_UNICODE));
        @chmod($json, 0600);

        return $json;
    }

    public function apagarPaginasRenderizadas(?string $jsonPath): void
    {
        if ($jsonPath === null || $jsonPath === '' || !is_file($jsonPath)) {
            return;
        }
        $realJson = realpath($jsonPath);
        $raiz = realpath(dirname(__DIR__, 4) . '/storage/tmp/questao_transcricao');
        if ($realJson === false || $raiz === false || !str_starts_with($realJson, $raiz . DIRECTORY_SEPARATOR)) {
            return;
        }
        $base = dirname($realJson);
        $lista = json_decode((string) file_get_contents($realJson), true);
        if (is_array($lista)) {
            foreach ($lista as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $png = realpath((string) ($item['png'] ?? ''));
                if ($png !== false && is_file($png) && str_starts_with($png, $base . DIRECTORY_SEPARATOR)) {
                    @unlink($png);
                }
            }
        }
        @unlink($realJson);
    }

    /**
     * @param list<array{png:string,largura:float,altura:float,palavras:list<array{x0:float,y0:float,x1:float,y1:float,texto:string}>,pagina:int}> $prontas
     * @return array{recortes:list<array{url:string,pagina:int,y:float,numero:int,onde:string,letra:string}>,ancoras:list<array{numero:int,pagina:int,y:float}>}
     */
    private function recortarPaginasPreparadas(array $prontas, int $usuarioId): array
    {
        $ancoras = [];
        $vistos = [];
        $recortes = [];
        foreach ($prontas as $pronta) {
            if (count($recortes) >= 8 || !is_file($pronta['png'])) {
                break;
            }
            $numero = (int) $pronta['pagina'];
            $palavras = $pronta['palavras'];
            if ($this->paginaDeGabarito($palavras)) {
                continue;
            }
            foreach ($palavras as $indicePalavra => $palavra) {
                if (!$this->eInicioDeQuestao($palavras, $indicePalavra)) {
                    continue;
                }
                $n = (int) $palavra['texto'];
                if (isset($vistos[$n])) {
                    continue;
                }
                $vistos[$n] = true;
                $ancoras[] = ['numero' => $n, 'pagina' => $numero, 'y' => $palavra['y0']];
            }
            $geometricos = $this->recortesDaPagina($pronta['png'], $palavras, (float) $pronta['largura'], (float) $pronta['altura']);
            usort($geometricos, static fn (array $a, array $b): int => $a['y'] <=> $b['y']);
            $destinos = $geometricos !== [] && $numero <= 3
                ? $this->destinosDasFiguras($pronta['png'], count($geometricos))
                : [];
            $usarModelo = $destinos !== [] && count($destinos) === count($geometricos);
            foreach ($geometricos as $indiceRecorte => $recorte) {
                if (count($recortes) >= 8) {
                    break;
                }
                $url = $this->publicarBytes($recorte['bytes'], 'png', 'image/png', $usuarioId, 'figura');
                if ($url === null) {
                    continue;
                }
                $destino = $usarModelo ? $destinos[$indiceRecorte] : ['numero' => 0, 'onde' => 'enunciado', 'letra' => ''];
                $recortes[] = [
                    'url' => $url,
                    'pagina' => $numero,
                    'y' => $recorte['y'],
                    'numero' => $destino['numero'],
                    'onde' => $destino['onde'],
                    'letra' => $destino['letra'],
                ];
            }
        }

        return ['recortes' => $recortes, 'ancoras' => $ancoras];
    }

    /**
     * @return list<array{png:string,largura:float,altura:float,palavras:list<array{x0:float,y0:float,x1:float,y1:float,texto:string}>,pagina:int}>
     */
    private function paginasDoCliente(string $jsonPath): array
    {
        if ($jsonPath === '' || !is_file($jsonPath)) {
            return [];
        }
        $base = realpath(dirname(__DIR__, 4) . '/storage/tmp/questao_transcricao/' . $this->slugLimpo($this->slugEscola));
        $realJson = realpath($jsonPath);
        if ($base === false || $realJson === false || !str_starts_with($realJson, $base . DIRECTORY_SEPARATOR)) {
            return [];
        }
        $lista = json_decode((string) file_get_contents($realJson), true);
        if (!is_array($lista)) {
            return [];
        }
        $saida = [];
        foreach (array_slice($lista, 0, 6) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $png = realpath((string) ($item['png'] ?? ''));
            if ($png === false || !is_file($png) || !str_starts_with($png, $base . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $medida = getimagesize($png);
            if ($medida === false || ($medida['mime'] ?? '') !== 'image/png' || ($medida[0] ?? 0) > 2500 || ($medida[1] ?? 0) > 2500) {
                continue;
            }
            $largura = (float) ($item['largura'] ?? 0);
            $altura = (float) ($item['altura'] ?? 0);
            $palavras = $this->palavrasConfiaveis($item['palavras'] ?? []);
            if ($largura < 100 || $altura < 100 || $palavras === []) {
                continue;
            }
            $saida[] = [
                'png' => $png,
                'largura' => $largura,
                'altura' => $altura,
                'palavras' => $palavras,
                'pagina' => (int) ($item['pagina'] ?? (count($saida) + 1)),
            ];
        }

        return $saida;
    }

    /**
     * @param mixed $lista
     * @return list<array{x0:float,y0:float,x1:float,y1:float,texto:string}>
     */
    private function palavrasConfiaveis($lista): array
    {
        if (!is_array($lista)) {
            return [];
        }
        $saida = [];
        foreach ($lista as $item) {
            if (count($saida) >= 2500) {
                break;
            }
            if (!is_array($item)) {
                continue;
            }
            $x0 = (float) ($item['x0'] ?? -1);
            $y0 = (float) ($item['y0'] ?? -1);
            $x1 = (float) ($item['x1'] ?? -1);
            $y1 = (float) ($item['y1'] ?? -1);
            $texto = trim((string) ($item['texto'] ?? ''));
            if ($texto === '' || mb_strlen($texto) > 80 || $x1 <= $x0 || $y1 <= $y0 || $x0 < -8 || $y0 < -8 || $x1 > 2200 || $y1 > 2200) {
                continue;
            }
            $saida[] = [
                'x0' => max(0, $x0),
                'y0' => max(0, $y0),
                'x1' => $x1,
                'y1' => $y1,
                'texto' => $texto,
            ];
        }

        return $saida;
    }

    /**
     * @param list<array{texto:string}> $palavras
     */
    private function paginaDeGabarito(array $palavras): bool
    {
        foreach (array_slice($palavras, 0, 8) as $palavra) {
            $texto = mb_strtoupper(trim((string) ($palavra['texto'] ?? '')));
            if ($texto === 'GABARITO' || str_starts_with($texto, 'GABARITO')) {
                return true;
            }
        }

        return false;
    }

    /**
     * O modelo vê a página e diz, de cima para baixo, a questão de cada desenho
     * e se ele fica no enunciado ou numa alternativa. O recorte em si vem da página.
     *
     * @return list<array{numero:int,onde:string,letra:string}>
     */
    private function destinosDasFiguras(string $png, int $quantidade): array
    {
        $quantidade = min(4, max(0, $quantidade));
        $envio = $quantidade > 0 ? $this->pngParaModelo($png) : '';
        if ($envio === '') {
            return [];
        }
        try {
            $openai = new OpenAIService();
            $response = $openai->chatCompletion(
                [[
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => 'Esta página tem exatamente ' . $quantidade . ' desenho(s), gráfico(s) ou figura(s), de cima para baixo. '
                                . 'Diga a qual questão cada um pertence. A figura pertence à questão cujo número está logo acima dela. '
                                . 'onde é "enunciado" quando a figura ilustra o comando, ou "alternativa" quando a figura é a própria opção. '
                                . 'Devolva exatamente ' . $quantidade . ' itens, de cima para baixo.',
                        ],
                        [
                            'type' => 'image_url',
                            'image_url' => [
                                'url' => 'data:image/jpeg;base64,' . $envio,
                                'detail' => 'low',
                            ],
                        ],
                    ],
                ]],
                'Responda apenas JSON. {"figuras":[{"numero":1,"onde":"enunciado","letra":""}]} '
                . 'letra é A, B, C, D ou E só quando onde é "alternativa"; nos outros casos deixe vazio. '
                . 'Não invente desenho e não devolva quantidade diferente da pedida.',
                'gpt-4o',
                0.0,
                800
            );
        } catch (\Throwable $e) {
            error_log('figura prova: ' . $e->getMessage());

            return [];
        }

        return $this->destinosValidos($this->decodificarJson((string) ($response['resposta'] ?? '')), $quantidade);
    }

    /**
     * @param array<string, mixed> $decodificado
     * @return list<array{numero:int,onde:string,letra:string}>
     */
    private function destinosValidos(array $decodificado, int $quantidade): array
    {
        $figuras = [];
        foreach ((array) ($decodificado['figuras'] ?? []) as $item) {
            $figuras[] = $item;
        }
        if (count($figuras) !== $quantidade) {
            return [];
        }
        $saida = [];
        foreach ($figuras as $item) {
            if (!is_array($item)) {
                return [];
            }
            $numero = (int) ($item['numero'] ?? 0);
            $onde = (string) ($item['onde'] ?? '');
            if (($onde !== 'enunciado' && $onde !== 'alternativa') || $numero < 1 || $numero > 40) {
                return [];
            }
            $letra = strtoupper(trim((string) ($item['letra'] ?? '')));
            if ($onde === 'alternativa') {
                if (preg_match('/^[A-E]$/', $letra) !== 1) {
                    return [];
                }
            } else {
                $letra = '';
            }
            $saida[] = ['numero' => $numero, 'onde' => $onde, 'letra' => $letra];
        }

        return $saida;
    }

    private function pngParaModelo(string $png): string
    {
        $im = imagecreatefrompng($png);
        if ($im === false) {
            return '';
        }
        if (!imageistruecolor($im)) {
            imagepalettetotruecolor($im);
        }
        $largura = imagesx($im);
        $altura = imagesy($im);
        $destino = $im;
        if ($largura > 1000 && $altura > 0) {
            $novaLargura = 1000;
            $novaAltura = max(1, (int) round($altura * (1000 / $largura)));
            $reduzida = imagecreatetruecolor($novaLargura, $novaAltura);
            if ($reduzida === false) {
                return '';
            }
            imagecopyresampled($reduzida, $im, 0, 0, 0, 0, $novaLargura, $novaAltura, $largura, $altura);
            $destino = $reduzida;
        }
        ob_start();
        imagejpeg($destino, null, 72);
        $bytes = ob_get_clean();
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > 1400000) {
            return '';
        }

        return base64_encode($bytes);
    }

    /**
     * @param array{alternativas?:list<array{texto:string}>} $questao
     * @return array{alternativas?:list<array{texto:string}>}|null
     */
    private function anexarFiguraNaAlternativa(array $questao, string $letra, string $url): ?array
    {
        $letra = strtoupper(trim($letra));
        if ($url === '' || preg_match('/^[A-E]$/', $letra) !== 1 || !isset($questao['alternativas'])) {
            return null;
        }
        $posicao = ord($letra) - 65;
        if (!isset($questao['alternativas'][$posicao])) {
            return null;
        }
        $texto = nl2br(htmlspecialchars((string) $questao['alternativas'][$posicao]['texto'], ENT_QUOTES, 'UTF-8'));
        $segura = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $questao['alternativas'][$posicao]['texto'] = $texto . '<p><img src="' . $segura . '" data-uploaded="1" alt="" style="max-width:100%;height:auto;"></p>';

        return $questao;
    }

    /**
     * @param list<array{x0:float,y0:float,x1:float,y1:float,texto:string}> $palavras
     * @return list<array{bytes:string,y:float}>
     */
    private function recortesDaPagina(string $png, array $palavras, float $larguraPt, float $alturaPt): array
    {
        $im = imagecreatefrompng($png);
        if ($im === false || $larguraPt <= 0 || $alturaPt <= 0) {
            return [];
        }
        if (!imageistruecolor($im)) {
            imagepalettetotruecolor($im);
        }
        $largura = imagesx($im);
        $altura = imagesy($im);
        $sx = $largura / $larguraPt;
        $sy = $altura / $alturaPt;
        $mascara = imagecreatetruecolor($largura, $altura);
        $preto = imagecolorallocate($mascara, 0, 0, 0);
        $branco = imagecolorallocate($mascara, 255, 255, 255);
        imagefilledrectangle($mascara, 0, 0, $largura, $altura, $preto);
        foreach ($palavras as $palavra) {
            imagefilledrectangle(
                $mascara,
                (int) max(0, ($palavra['x0'] - 1.5) * $sx),
                (int) max(0, ($palavra['y0'] - 1.5) * $sy),
                (int) min($largura - 1, ($palavra['x1'] + 1.5) * $sx),
                (int) min($altura - 1, ($palavra['y1'] + 1.5) * $sy),
                $branco
            );
        }
        $celula = 8;
        $tinta = [];
        for ($y = 0; $y < $altura; $y += 4) {
            for ($x = 0; $x < $largura; $x += 4) {
                if (imagecolorat($mascara, $x, $y) !== 0) {
                    continue;
                }
                $cor = imagecolorat($im, $x, $y);
                if ((($cor >> 16) & 255) > 245 && (($cor >> 8) & 255) > 245 && ($cor & 255) > 245) {
                    continue;
                }
                $tinta[(intdiv($x, $celula)) . ',' . intdiv($y, $celula)] = true;
            }
        }
        $grupos = $this->agruparCelulas(array_keys($tinta));
        $linhasLargas = $this->linhasLargas($palavras);
        $saida = [];
        foreach ($grupos as $grupo) {
            $xs = [];
            $ys = [];
            foreach ($grupo as $chave) {
                [$cx, $cy] = array_map('intval', explode(',', $chave));
                $xs[] = $cx;
                $ys[] = $cy;
            }
            $x0 = min($xs) * $celula / $sx;
            $y0 = min($ys) * $celula / $sy;
            $x1 = (max($xs) + 1) * $celula / $sx;
            $y1 = (max($ys) + 1) * $celula / $sy;
            if (($x1 - $x0) < 18 || ($y1 - $y0) < 12 || (($y1 - $y0) < 8 && ($x1 - $x0) > $larguraPt * 0.6)) {
                continue;
            }
            $areaPagina = $larguraPt * $alturaPt;
            if ($areaPagina > 0 && (($x1 - $x0) * ($y1 - $y0)) / $areaPagina > 0.35) {
                continue;
            }
            $caixa = [$x0, $y0, $x1, $y1];
            foreach ($palavras as $palavra) {
                $faixa = (int) round($palavra['y0'] / 3);
                if (isset($linhasLargas[$faixa]) || preg_match('/^\d+\.$/', $palavra['texto']) || preg_match('/^[A-E]\)$/', $palavra['texto'])) {
                    continue;
                }
                if ($palavra['x1'] < $x0 - 30 || $palavra['x0'] > $x1 + 24 || $palavra['y1'] < $y0 - 30 || $palavra['y0'] > $y1 + 16) {
                    continue;
                }
                $caixa[0] = min($caixa[0], $palavra['x0']);
                $caixa[1] = min($caixa[1], $palavra['y0']);
                $caixa[2] = max($caixa[2], $palavra['x1']);
                $caixa[3] = max($caixa[3], $palavra['y1']);
            }
            $px0 = (int) max(0, ($caixa[0] - 4) * $sx);
            $py0 = (int) max(0, ($caixa[1] - 4) * $sy);
            $px1 = (int) min($largura, ($caixa[2] + 4) * $sx);
            $py1 = (int) min($altura, ($caixa[3] + 4) * $sy);
            if ($px1 - $px0 < 40 || $py1 - $py0 < 24 || !$this->temDesenho($im, $px0, $py0, $px1, $py1)) {
                continue;
            }
            $corte = imagecrop($im, ['x' => $px0, 'y' => $py0, 'width' => $px1 - $px0, 'height' => $py1 - $py0]);
            if ($corte === false) {
                continue;
            }
            ob_start();
            imagepng($corte, null, 6);
            $bytes = ob_get_clean();
            if (!is_string($bytes) || $bytes === '') {
                continue;
            }
            $saida[] = ['bytes' => $bytes, 'y' => $y0];
        }

        return $saida;
    }

    private function temDesenho($im, int $x0, int $y0, int $x1, int $y1): bool
    {
        $amostras = 0;
        $coloridos = 0;
        for ($y = $y0; $y < $y1; $y += 2) {
            for ($x = $x0; $x < $x1; $x += 2) {
                $amostras++;
                $cor = imagecolorat($im, $x, $y);
                if ((($cor >> 16) & 255) < 210 || (($cor >> 8) & 255) < 210 || ($cor & 255) < 210) {
                    $coloridos++;
                }
            }
        }

        return $amostras > 0 && ($coloridos / $amostras) >= 0.08;
    }

    /**
     * @param list<string> $chaves
     * @return list<list<string>>
     */
    private function agruparCelulas(array $chaves): array
    {
        $conjunto = array_fill_keys($chaves, true);
        $pai = [];
        $encontrar = function (string $chave) use (&$pai, &$encontrar): string {
            if (!isset($pai[$chave])) {
                $pai[$chave] = $chave;
            }
            if ($pai[$chave] !== $chave) {
                $pai[$chave] = $encontrar($pai[$chave]);
            }

            return $pai[$chave];
        };
        foreach ($chaves as $chave) {
            [$cx, $cy] = array_map('intval', explode(',', $chave));
            for ($dx = -5; $dx <= 5; $dx++) {
                for ($dy = -5; $dy <= 5; $dy++) {
                    $vizinho = ($cx + $dx) . ',' . ($cy + $dy);
                    if (!isset($conjunto[$vizinho])) {
                        continue;
                    }
                    $raizA = $encontrar($chave);
                    $raizB = $encontrar($vizinho);
                    if ($raizA !== $raizB) {
                        $pai[$raizB] = $raizA;
                    }
                }
            }
        }
        $grupos = [];
        foreach ($chaves as $chave) {
            $grupos[$encontrar($chave)][] = $chave;
        }

        return array_values($grupos);
    }

    /**
     * @param list<array{x0:float,y0:float,x1:float,y1:float,texto:string}> $palavras
     * @return array<int,true>
     */
    private function linhasLargas(array $palavras): array
    {
        $linhas = [];
        foreach ($palavras as $palavra) {
            $faixa = (int) round($palavra['y0'] / 3);
            $linhas[$faixa][] = $palavra;
        }
        $largas = [];
        foreach ($linhas as $faixa => $grupo) {
            $temAlternativa = false;
            $x0 = $grupo[0]['x0'];
            $x1 = $grupo[0]['x1'];
            foreach ($grupo as $palavra) {
                $x0 = min($x0, $palavra['x0']);
                $x1 = max($x1, $palavra['x1']);
                if (preg_match('/^[A-E]\)$/', $palavra['texto'])) {
                    $temAlternativa = true;
                }
            }
            if ($temAlternativa || ($x1 - $x0) > 150) {
                $largas[$faixa] = true;
            }
        }

        return $largas;
    }

    /**
     * @return list<array{x0:float,y0:float,x1:float,y1:float,texto:string}>
     */
    private function palavrasDaPagina(string $html): array
    {
        preg_match_all('/<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">(.*?)<\/word>/s', $html, $achados, PREG_SET_ORDER);
        $palavras = [];
        foreach ($achados as $achado) {
            $palavras[] = [
                'x0' => (float) $achado[1],
                'y0' => (float) $achado[2],
                'x1' => (float) $achado[3],
                'y1' => (float) $achado[4],
                'texto' => html_entity_decode(trim($achado[5]), ENT_QUOTES, 'UTF-8'),
            ];
        }

        return $palavras;
    }

    /**
     * @param array{url:string,pagina:int,y:float} $recorte
     * @param list<array{numero:int,pagina:int,y:float}> $ancoras
     */
    private function recorteDaQuestao(array $recorte, int $numero, array $ancoras): bool
    {
        $desta = null;
        foreach ($ancoras as $ancora) {
            if ($ancora['numero'] === $numero) {
                $desta = $ancora;
                break;
            }
        }
        if ($desta === null || $recorte['pagina'] !== $desta['pagina'] || $recorte['y'] < $desta['y'] - 8) {
            return false;
        }
        foreach ($ancoras as $ancora) {
            if ($ancora['pagina'] === $desta['pagina'] && $ancora['numero'] !== $numero && $ancora['y'] > $desta['y'] && $recorte['y'] >= $ancora['y'] - 4) {
                return false;
            }
        }

        return true;
    }

    /**
     * "3." no fim de "6 × 3." não é o começo da questão 3.
     *
     * @param list<array{x0:float,y0:float,x1:float,y1:float,texto:string}> $palavras
     */
    private function eInicioDeQuestao(array $palavras, int $indice): bool
    {
        $palavra = $palavras[$indice] ?? null;
        if (!is_array($palavra) || !preg_match('/^\d+\.$/', $palavra['texto'])) {
            return false;
        }
        $numero = (int) $palavra['texto'];
        if ($numero < 1 || $numero > 40) {
            return false;
        }
        foreach ($palavras as $i => $outra) {
            if ($i === $indice) {
                continue;
            }
            if (abs($outra['y0'] - $palavra['y0']) < 4 && $outra['x1'] <= $palavra['x0'] + 1) {
                return false;
            }
        }

        return true;
    }

    private function binario(string $nome): ?string
    {
        $codigo = 1;
        $saida = [];
        exec('command -v ' . escapeshellarg($nome) . ' 2>/dev/null', $saida, $codigo);
        $achado = (string) ($saida[0] ?? '');
        if ($codigo === 0 && str_starts_with($achado, '/') && is_executable($achado)) {
            return $achado;
        }
        foreach (['/usr/bin/', '/usr/local/bin/', '/opt/homebrew/bin/'] as $pasta) {
            $caminho = $pasta . $nome;
            if (is_executable($caminho)) {
                return $caminho;
            }
        }

        return null;
    }

    /**
     * @param list<string> $comando
     */
    private function executar(array $comando): string
    {
        $saida = '';
        $codigo = $this->executarCodigo($comando, $saida);

        return $codigo === 0 ? $saida : '';
    }

    /**
     * @param list<string> $comando
     */
    private function executarCodigo(array $comando, ?string &$saida = null): int
    {
        $proc = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($proc)) {
            $saida = '';

            return 1;
        }
        $saida = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return proc_close($proc);
    }

    private function ocrDoArquivo(string $caminho, string $mime): string
    {
        $bytes = file_get_contents($caminho);
        if ($bytes === false || $bytes === '') {
            return '';
        }
        if ($mime === 'application/pdf') {
            return '';
        }
        $openai = new OpenAIService();
        return trim((string) $openai->transcreverComGoogleVision(base64_encode($bytes), true));
    }

    /**
     * @return list<array{enunciado:string,tipo:string,valor:float,alternativas:list<array{texto:string,correta:int,ordem:int}>,explicacao:?string,figura:int,tem_figura:bool}>
     */
    private function estruturar(string $texto, int $quantidadeFiguras): array
    {
        $systemPrompt = 'Você extrai TODAS as questões de uma prova, na ordem, a partir do texto. '
            . 'O enunciado é o texto integral que vem antes das alternativas: contexto, parágrafos, dados, citações e o comando final. '
            . 'Copie esse texto na ordem, sem resumir e sem deixar só a última frase. Separe os parágrafos com uma linha em branco. '
            . 'Não inclua as alternativas no enunciado. A página de gabarito não é uma questão nova. '
            . 'Neste passo o gabarito fica sempre vazio: não resolva a questão e não marque a alternativa correta. '
            . 'Devolva somente JSON: {"questoes":[{"numero":4,"enunciado":"parágrafos completos do contexto e o comando","tipo":"multipla_escolha|verdadeiro_falso|dissertativa","valor":2,"gabarito":"","explicacao":"","figura":0,"tem_figura":false,"alternativas":[{"texto":"..."}]}]}. '
            . 'numero é o número impresso da questão no arquivo (ex.: 4 em "4." ou "Questão 4"), ou 0 se não houver. '
            . 'O texto da alternativa é só o conteúdo, sem a letra A), B), C), D) ou E). figura é o número da figura do arquivo (1 a ' . $quantidadeFiguras . ') que pertence à questão, ou 0. '
            . 'No máximo 40 questões.';
        $trecho = $this->trechoParaModelo($texto);
            $openai = new OpenAIService();
            $response = $openai->chatCompletion(
                [[
                    'role' => 'user',
                    'content' => "Extraia todas as questões desta prova. Há {$quantidadeFiguras} figura(s) no arquivo, na ordem em que aparecem.\n\n" . $trecho,
                ]],
                $systemPrompt,
                'gpt-4o-mini',
                0.2,
                4000
            );
        $conteudo = (string) ($response['resposta'] ?? '');
        $json = $conteudo;
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/', $conteudo, $bloco)) {
            $json = trim($bloco[1]);
        } elseif (preg_match('/\{[\s\S]*\}/', $conteudo, $bloco)) {
            $json = $bloco[0];
        } elseif (preg_match('/\[[\s\S]*\]/', $conteudo, $bloco)) {
            $json = $bloco[0];
        }
        $decodificado = json_decode($json, true);
        $brutas = [];
        if (isset($decodificado['questoes']) && is_array($decodificado['questoes'])) {
            $brutas = $decodificado['questoes'];
        } elseif (is_array($decodificado) && array_is_list($decodificado)) {
            $brutas = $decodificado;
        } elseif (is_array($decodificado) && isset($decodificado['enunciado'])) {
            $brutas = [$decodificado];
        }

        $lista = [];
        foreach ($brutas as $questao) {
            if (!is_array($questao) || count($lista) >= 40) {
                continue;
            }
            $normalizada = $this->normalizarQuestao($questao);
            if ($normalizada['enunciado'] === '') {
                continue;
            }
            $lista[] = $normalizada;
        }

        return $lista;
    }

    private function textoSemLetraDaAlternativa(string $texto): string
    {
        $limpo = preg_replace('/^(?:alternativa\s+|letra\s+)?[\(\[]?\s*[A-E]\s*[\)\]\.\:\-]\s*/iu', '', $texto, 1);
        $limpo = is_string($limpo) ? trim($limpo) : '';

        return $limpo !== '' ? $limpo : $texto;
    }

    private function letraDoGabarito(string $valor): string
    {
        $valor = strtoupper(trim(preg_replace('/\s+/', ' ', $valor) ?? ''));
        if (preg_match('/^(?:ALTERNATIVA|LETRA|RESPOSTA|GABARITO)?\s*[:\-]?\s*([A-E])(?:[).:\-])?$/', $valor, $letra)) {
            return $letra[1];
        }

        return '';
    }

    /**
     * @param array<string,mixed> $questao
     * @return array{enunciado:string,tipo:string,valor:float,alternativas:list<array{texto:string,correta:int,ordem:int}>,explicacao:?string,figura:int,tem_figura:bool}
     */
    private function normalizarQuestao(array $questao): array
    {
        $tipo = (string) ($questao['tipo'] ?? 'multipla_escolha');
        if (!in_array($tipo, ['multipla_escolha', 'verdadeiro_falso', 'dissertativa'], true)) {
            $tipo = 'multipla_escolha';
        }
        $alternativas = [];
        foreach ((array) ($questao['alternativas'] ?? []) as $alternativa) {
            $textoAlt = $this->textoSemLetraDaAlternativa(trim((string) (is_array($alternativa) ? ($alternativa['texto'] ?? '') : $alternativa)));
            if ($textoAlt === '') {
                continue;
            }
            $ordem = count($alternativas);
            $alternativas[] = [
                'texto' => $textoAlt,
                'correta' => 0,
                'ordem' => $ordem,
            ];
            if (count($alternativas) >= 5) {
                break;
            }
        }
        $explicacao = trim(strip_tags((string) ($questao['explicacao'] ?? '')));
        if ($explicacao !== '') {
            $explicacao = mb_substr($explicacao, 0, 1500);
        }

        return [
            'numero' => max(0, (int) ($questao['numero'] ?? 0)),
            'enunciado' => trim((string) ($questao['enunciado'] ?? '')),
            'tipo' => $tipo,
            'valor' => is_numeric($questao['valor'] ?? null) && (float) $questao['valor'] > 0 ? (float) $questao['valor'] : 1.0,
            'alternativas' => $alternativas,
            'explicacao' => $explicacao !== '' ? $explicacao : null,
            'figura' => max(0, (int) ($questao['figura'] ?? 0)),
            'tem_figura' => !empty($questao['tem_figura']),
        ];
    }

    /**
     * O modelo às vezes devolve só o comando final. O enunciado volta a ser o texto
     * lido no arquivo, do início até a primeira alternativa.
     *
     * @param list<array{enunciado:string,alternativas:list<array{texto:string}>}> $questoes
     * @return list<array{enunciado:string,alternativas:list<array{texto:string}>}>
     */
    private function completarEnunciados(string $texto, array $questoes): array
    {
        if ($questoes === []) {
            return $questoes;
        }
        $blocos = $this->enunciadosAntesDasAlternativas($texto);
        if (count($questoes) === 1 && $blocos === []) {
            $recuperado = $this->enunciadoPeloTextoDaAlternativa($texto, $questoes[0]['alternativas']);
            if ($recuperado !== '') {
                $blocos = [$recuperado];
            }
        }
        foreach ($questoes as $indice => $questao) {
            $bloco = $this->blocoDoEnunciado($blocos, (string) $questao['enunciado'], $indice, count($questoes));
            if ($bloco === null) {
                continue;
            }
            $escolhido = $this->enunciadoMaisCompleto((string) $questao['enunciado'], $bloco);
            if ($escolhido !== '') {
                $questoes[$indice]['enunciado'] = $escolhido;
            }
        }

        return $questoes;
    }

    /**
     * @return list<string>
     */
    private function enunciadosAntesDasAlternativas(string $texto): array
    {
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        $linhas = explode("\n", $texto);
        $blocos = [];
        $buffer = [];
        $emAlternativas = false;
        $quantidade = 0;
        $candidatoProxima = null;

        foreach ($linhas as $linha) {
            $letra = $this->letraInicialDeAlternativa($linha);
            $trim = trim($linha);
            if ($letra !== '') {
                if (is_array($candidatoProxima)) {
                    $proximo = trim(implode("\n", $candidatoProxima));
                    if ($letra === 'a' && $this->blocoPareceEnunciado($proximo)) {
                        $blocos[] = $proximo;
                        $buffer = [];
                        $quantidade = 0;
                    }
                    $candidatoProxima = null;
                }
                $novoGrupo = !$emAlternativas || ($letra === 'a' && $quantidade >= 2);
                if ($novoGrupo) {
                    $bloco = trim(implode("\n", $buffer));
                    if ($this->blocoPareceEnunciado($bloco)) {
                        $blocos[] = $bloco;
                    }
                    $buffer = [];
                    $quantidade = 0;
                }
                $emAlternativas = true;
                $quantidade++;
                continue;
            }

            if ($emAlternativas) {
                if ($trim === '') {
                    if ($quantidade >= 2 && !is_array($candidatoProxima)) {
                        $candidatoProxima = [];
                    }
                    continue;
                }
                if ($quantidade >= 2 && preg_match('/^(?:quest[aã]o\s+\d{1,3}\b|\d{1,3}\s*[).\-:])/iu', $trim) === 1) {
                    $emAlternativas = false;
                    $quantidade = 0;
                    $candidatoProxima = null;
                    $buffer = [$trim];
                    continue;
                }
                if (is_array($candidatoProxima)) {
                    $candidatoProxima[] = $trim;
                }
                continue;
            }

            $buffer[] = rtrim($linha);
        }

        return $blocos;
    }

    private function letraInicialDeAlternativa(string $linha): string
    {
        if (preg_match('/^\s*(?:alternativa\s+)?[(\[]?\s*([a-e])\s*[)\].:\-]\s+\S/iu', $linha, $marca) !== 1) {
            return '';
        }

        return mb_strtolower($marca[1]);
    }

    private function blocoPareceEnunciado(string $bloco): bool
    {
        return mb_strlen($this->compactar($bloco)) >= 15;
    }

    /**
     * @param list<string> $blocos
     */
    private function blocoDoEnunciado(array $blocos, string $enunciado, int $indice, int $total): ?string
    {
        if ($blocos === []) {
            return null;
        }
        if ($total === 1 && count($blocos) === 1) {
            return $blocos[0];
        }
        $composto = $this->compactar($enunciado);
        $final = mb_substr($composto, -50);
        $candidatos = [];
        foreach ($blocos as $i => $bloco) {
            $compostoBloco = $this->compactar($bloco);
            $casa = ($composto !== '' && mb_strpos($compostoBloco, $composto) !== false)
                || (mb_strlen($final) >= 20 && mb_strpos($compostoBloco, $final) !== false);
            if ($casa) {
                $candidatos[] = $i;
            }
        }
        if ($total === count($blocos) && in_array($indice, $candidatos, true)) {
            return $blocos[$indice];
        }

        return count($candidatos) === 1 ? $blocos[$candidatos[0]] : null;
    }

    private function enunciadoMaisCompleto(string $modelo, string $original): string
    {
        $original = trim((string) (preg_replace('/^(?:quest[aã]o\s*)?\d{1,3}\s*[).\-:]\s*/iu', '', trim($original)) ?? ''));
        if ($original === '') {
            return '';
        }
        $formatado = $this->preservarParagrafos($original);
        $compostoOriginal = $this->compactar($formatado);
        $compostoModelo = $this->compactar($modelo);
        $conteudoConfere = $compostoModelo === '' || mb_strpos($compostoOriginal, $compostoModelo) !== false;
        if (!$conteudoConfere) {
            $final = mb_substr($compostoModelo, -60);
            $conteudoConfere = mb_strlen($final) >= 20 && mb_strpos($compostoOriginal, $final) !== false;
        }
        if (!$conteudoConfere) {
            return '';
        }
        $extra = mb_strlen($compostoOriginal) - mb_strlen($compostoModelo);
        $maisEspacado = substr_count($formatado, "\n") > substr_count($modelo, "\n");
        if ($extra <= 40 && $extra >= -40 && $maisEspacado) {
            return $formatado;
        }
        if ($extra <= 40 || ($compostoModelo !== '' && $extra * 2 < mb_strlen($compostoModelo))) {
            return '';
        }

        return $formatado;
    }

    /**
     * Junta a quebra de linha da imagem e mantém uma linha em branco entre parágrafos.
     */
    private function preservarParagrafos(string $texto): string
    {
        $texto = trim(str_replace(["\r\n", "\r"], "\n", $texto));
        if ($texto === '') {
            return '';
        }
        $partes = preg_split("/\n\s*\n/u", $texto) ?: [];
        if (count($partes) >= 2) {
            $paragrafos = [];
            foreach ($partes as $parte) {
                $junto = $this->juntarLinhasDoParagrafo($parte);
                if ($junto !== '') {
                    $paragrafos[] = $junto;
                }
            }

            return implode("\n\n", $paragrafos);
        }

        return $this->reconstruirParagrafos($texto);
    }

    private function juntarLinhasDoParagrafo(string $parte): string
    {
        $linhas = [];
        foreach (explode("\n", $parte) as $linha) {
            $linha = trim($linha);
            if ($linha !== '') {
                $linhas[] = $linha;
            }
        }
        $atual = '';
        foreach ($linhas as $linha) {
            if ($atual === '') {
                $atual = $linha;
                continue;
            }
            if (str_ends_with($atual, '-')) {
                $atual = mb_substr($atual, 0, -1) . $linha;
                continue;
            }
            $atual .= ' ' . $linha;
        }

        return $atual;
    }

    private function reconstruirParagrafos(string $texto): string
    {
        $linhas = [];
        foreach (explode("\n", $texto) as $linha) {
            $linha = trim($linha);
            if ($linha !== '') {
                $linhas[] = $linha;
            }
        }
        if (count($linhas) <= 1) {
            return trim($texto);
        }
        $paragrafos = [];
        $atual = '';
        foreach ($linhas as $linha) {
            if ($atual === '') {
                $atual = $linha;
                continue;
            }
            if (str_ends_with($atual, '-')) {
                $atual = mb_substr($atual, 0, -1) . $linha;
                continue;
            }
            if ($this->fechaParagrafo($atual) && preg_match('/^\p{Lu}/u', $linha) === 1) {
                $paragrafos[] = $atual;
                $atual = $linha;
                continue;
            }
            $atual .= ' ' . $linha;
        }
        if ($atual !== '') {
            $paragrafos[] = $atual;
        }

        return implode("\n\n", $paragrafos);
    }

    private function fechaParagrafo(string $linha): bool
    {
        if (preg_match('/(?:^|\s)(?:dr|dra|sr|sra|prof|profa|etc|av|p[aá]g)\.$/iu', $linha) === 1) {
            return false;
        }

        return preg_match('/[.!?:]["\'”’)]*$/u', $linha) === 1;
    }

    /**
     * @param list<array{texto:string}> $alternativas
     */
    private function enunciadoPeloTextoDaAlternativa(string $texto, array $alternativas): string
    {
        $mapa = $this->mapaCompacto($texto);
        $menor = null;
        foreach ($alternativas as $alternativa) {
            $amostra = $this->compactar(mb_substr((string) ($alternativa['texto'] ?? ''), 0, 42));
            if (mb_strlen($amostra) < 18) {
                continue;
            }
            $posicao = mb_strpos($mapa['texto'], $amostra);
            if ($posicao !== false && ($menor === null || $posicao < $menor)) {
                $menor = $posicao;
            }
        }
        if ($menor === null || $menor < 30 || !isset($mapa['origens'][$menor])) {
            return '';
        }
        $antes = trim(mb_substr($texto, 0, $mapa['origens'][$menor]));
        $antes = trim((string) (preg_replace('/\s*[(\[]?\s*[a-e]\s*[)\].:\-]\s*$/iu', '', $antes) ?? ''));

        return $antes;
    }

    /**
     * @return array{texto:string,origens:array<int,int>}
     */
    private function mapaCompacto(string $texto): array
    {
        $compacto = '';
        $origens = [];
        $comprimento = mb_strlen($texto);
        $espaco = false;
        for ($i = 0; $i < $comprimento; $i++) {
            $caractere = mb_substr($texto, $i, 1);
            if (preg_match('/\s/u', $caractere) === 1) {
                if ($compacto !== '' && !$espaco) {
                    $origens[mb_strlen($compacto)] = $i;
                    $compacto .= ' ';
                    $espaco = true;
                }
                continue;
            }
            $origens[mb_strlen($compacto)] = $i;
            $compacto .= mb_strtolower($caractere);
            $espaco = false;
        }

        return ['texto' => rtrim($compacto), 'origens' => $origens];
    }

    /**
     * Segunda leitura: o modelo vê o texto original e marca a alternativa que o arquivo indica,
     * seja por letra, pelo texto da opção ou por outro formato de gabarito.
     *
     * @param list<array{enunciado:string,tipo:string,valor:float,alternativas:list<array{texto:string,correta:int,ordem:int}>,explicacao:?string,figura:int,tem_figura:bool}> $questoes
     * @return list<array{enunciado:string,tipo:string,valor:float,alternativas:list<array{texto:string,correta:int,ordem:int}>,explicacao:?string,figura:int,tem_figura:bool}>
     */
    /**
     * @param list<array{tipo:string,alternativas:list<array{correta:int}>}> $questoes
     */
    private function gabaritoJaMarcado(array $questoes): bool
    {
        $objetivas = 0;
        $marcadas = 0;
        foreach ($questoes as $questao) {
            if (($questao['tipo'] ?? '') !== 'multipla_escolha' || ($questao['alternativas'] ?? []) === []) {
                continue;
            }
            $objetivas++;
            foreach ($questao['alternativas'] as $alternativa) {
                if (!empty($alternativa['correta'])) {
                    $marcadas++;
                    break;
                }
            }
        }

        return $objetivas > 0 && $marcadas === $objetivas;
    }

    /**
     * Número da questão no arquivo: o impresso ("4.", "Questão 4"), ou a posição na lista quando
     * o arquivo não numera. O gabarito do arquivo fala desse número, não da posição.
     *
     * @param list<array<string,mixed>> $questoes
     * @return list<int>
     */
    private function numerosDasQuestoes(array $questoes): array
    {
        $numeros = [];
        foreach ($questoes as $indice => $questao) {
            $numeros[] = (int) ($questao['numero'] ?? 0);
        }
        $validos = array_filter($numeros, static fn (int $n): bool => $n > 0);
        if (count($validos) !== count($numeros) || count(array_unique($validos)) !== count($validos)) {
            return range(1, max(1, count($questoes)));
        }

        return $numeros;
    }

    /**
     * Chave de respostas compacta escrita no arquivo, depois da palavra "gabarito"
     * ("Gabarito: 4-B, 5-C", "GABARITO\n1. C\n2) A", "12 – E"). Número impresso => letra.
     *
     * @return array<int,string>
     */
    public function gabaritoCompacto(string $texto): array
    {
        $mapa = [];
        if (!preg_match_all('/gabarito|respostas\s+corretas|chave\s+de\s+(?:corre[çc][ãa]o|respostas)/iu', $texto, $marcas, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        foreach ($marcas[0] as $marca) {
            $resto = substr($texto, (int) $marca[1] + strlen($marca[0]), 2000);
            // A letra fecha o par: depois dela só vírgula, ponto e vírgula, fim de linha ou o próximo
            // número. Assim "2. A fotossíntese..." (artigo) não vira resposta.
            $fimDoPar = '(?=[ \t]*(?:[,;|\/]|\r?\n|$|\d))';
            $padrao = '/(?<![\p{L}\p{N}])(\d{1,3})(?:\s*[-–—.:)=]\s*(?:letra\s+)?\(?([A-Ea-e])\)?|[ \t]+\(?([A-E])\)?)' . $fimDoPar . '/u';
            if (!preg_match_all($padrao, $resto, $pares, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($pares as $par) {
                $numero = (int) $par[1];
                $letra = ($par[2] ?? '') !== '' ? $par[2] : ($par[3] ?? '');
                if ($numero > 0 && $letra !== '' && !isset($mapa[$numero])) {
                    $mapa[$numero] = strtoupper($letra);
                }
            }
        }

        return $mapa;
    }

    /**
     * Marca a alternativa certa pela chave compacta, casando pelo número impresso da questão.
     *
     * @param list<array<string,mixed>> $questoes
     * @return list<array<string,mixed>>
     */
    public function aplicarGabaritoCompacto(string $texto, array $questoes): array
    {
        $chave = $this->gabaritoCompacto($texto);
        if ($chave === []) {
            return $questoes;
        }
        $numeros = $this->numerosDasQuestoes($questoes);
        $casados = array_intersect($numeros, array_keys($chave));
        if ($casados === [] && count($chave) === count($questoes)) {
            // O arquivo não deixou ler a numeração, mas a chave tem uma resposta por questão: vale a ordem.
            $numeros = array_keys($chave);
            sort($numeros);
        }
        foreach ($questoes as $indice => &$questao) {
            $letra = $chave[$numeros[$indice]] ?? '';
            $posicao = $letra !== '' ? ord($letra) - 65 : -1;
            if (($questao['tipo'] ?? '') !== 'multipla_escolha' || !isset($questao['alternativas'][$posicao])) {
                continue;
            }
            foreach ($questao['alternativas'] as $ordem => &$alternativa) {
                $alternativa['correta'] = $ordem === $posicao ? 1 : 0;
            }
            unset($alternativa);
        }
        unset($questao);

        return $questoes;
    }

    private function atribuirGabarito(string $texto, array $questoes): array
    {
        $questoes = $this->aplicarGabaritoCompacto($texto, $questoes);
        if ($questoes === [] || $this->gabaritoJaMarcado($questoes)) {
            return $questoes;
        }
        $numeros = $this->numerosDasQuestoes($questoes);
        $resumo = [];
        foreach ($questoes as $indice => $questao) {
            $alternativas = [];
            foreach ($questao['alternativas'] as $ordem => $alternativa) {
                $alternativas[] = chr(65 + $ordem) . ') ' . mb_substr((string) $alternativa['texto'], 0, 180);
            }
            $resumo[] = [
                'numero' => $numeros[$indice],
                'enunciado' => mb_substr((string) $questao['enunciado'], 0, 400),
                'alternativas' => $alternativas,
            ];
        }
        $enviado = $this->trechoParaModelo($texto);
        try {
            $openai = new OpenAIService();
            $response = $openai->chatCompletion(
                [[
                    'role' => 'user',
                    'content' => "Texto da prova:\n\n" . $enviado
                        . "\n\nQuestões já separadas:\n" . json_encode($resumo, JSON_UNESCAPED_UNICODE),
                ]],
                'Você localiza a resposta de cada questão somente se ela estiver escrita no texto da prova. '
                . 'O gabarito pode ser letra, o texto da alternativa, uma tabela, uma folha do professor ou outra forma. '
                . 'Não calcule e não invente. Se o texto não trouxer a resposta, deixe letra e resposta vazias. '
                . 'Devolva somente JSON: {"gabaritos":[{"numero":1,"letra":"B","resposta":"66","trecho":"cópia fiel do pedaço que prova a resposta"}]}. '
                . 'O trecho precisa existir no texto, citar o número da questão e a resposta (letra ao lado de gabarito, alternativa ou resposta, ou o texto da opção certa). Não copie a lista de alternativas da questão.',
                'gpt-4o-mini',
                0.1,
                2000
            );
            $decodificado = $this->decodificarJson((string) ($response['resposta'] ?? ''));
        } catch (\Throwable $e) {
            return $questoes;
        }
        $mapa = [];
        $indicePorNumero = array_flip($numeros);
        foreach ((array) ($decodificado['gabaritos'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $numero = (int) ($item['numero'] ?? 0);
            if (isset($indicePorNumero[$numero])) {
                $mapa[$indicePorNumero[$numero]] = $item;
            }
        }
        foreach ($questoes as $indice => &$questao) {
            $item = $mapa[$indice] ?? null;
            if (!is_array($item)) {
                continue;
            }
            if ($this->questaoJaTemGabarito($questao)) {
                continue;
            }
            $escolhida = $this->indiceComprovado($questao['alternativas'], $numeros[$indice], $item, $texto);
            if ($escolhida === null) {
                continue;
            }
            foreach ($questao['alternativas'] as $ordem => &$alternativa) {
                $alternativa['correta'] = $ordem === $escolhida ? 1 : 0;
            }
            unset($alternativa);
        }
        unset($questao);

        return $questoes;
    }

    /** @param array<string,mixed> $questao */
    private function questaoJaTemGabarito(array $questao): bool
    {
        foreach ((array) ($questao['alternativas'] ?? []) as $alternativa) {
            if (!empty($alternativa['correta'])) {
                return true;
            }
        }

        return false;
    }

    private function trechoParaModelo(string $texto): string
    {
        if (mb_strlen($texto) > 24000) {
            return mb_substr($texto, 0, 18000) . "\n\n[texto do meio omitido]\n\n" . mb_substr($texto, -6000);
        }

        return $texto;
    }

    /**
     * @return array<string,mixed>
     */
    private function decodificarJson(string $conteudo): array
    {
        $json = $conteudo;
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/', $conteudo, $bloco)) {
            $json = trim($bloco[1]);
        } elseif (preg_match('/\{[\s\S]*\}/', $conteudo, $bloco)) {
            $json = $bloco[0];
        } elseif (preg_match('/\[[\s\S]*\]/', $conteudo, $bloco)) {
            $json = $bloco[0];
        }
        $decodificado = json_decode($json, true);

        return is_array($decodificado) ? $decodificado : [];
    }

    private function textoContem(string $origem, string $trecho): bool
    {
        $trecho = $this->compactar($trecho);
        $origem = $this->compactar($origem);
        if (mb_strlen($trecho) < 8) {
            return false;
        }
        $posicao = 0;
        while (($posicao = mb_strpos($origem, $trecho, $posicao)) !== false) {
            $seguinte = mb_substr($origem, $posicao + mb_strlen($trecho), 1);
            if ($seguinte === '' || preg_match('/[\p{L}\p{N}]/u', $seguinte) !== 1) {
                return true;
            }
            $posicao += mb_strlen($trecho);
        }

        return false;
    }

    private function compactar(string $valor): string
    {
        $valor = mb_strtolower($valor);

        return trim(preg_replace('/\s+/u', ' ', $valor) ?? $valor);
    }

    /**
     * @param list<array{texto:string,correta:int,ordem:int}> $alternativas
     * @param array<string,mixed> $item
     */
    private function indiceComprovado(array $alternativas, int $numero, array $item, string $textoOriginal): ?int
    {
        $trecho = trim((string) ($item['trecho'] ?? ''));
        if (!$this->textoContem($textoOriginal, $trecho) || !$this->trechoTemNumero($trecho, $numero)) {
            return null;
        }
        $letra = $this->letraDoGabarito((string) ($item['letra'] ?? ''));
        $indiceLetra = null;
        if ($letra !== '' && $this->letraEhMarcadorDeGabarito($trecho, $numero, $letra)) {
            $posicao = ord($letra) - 65;
            $indiceLetra = isset($alternativas[$posicao]) ? $posicao : null;
        }
        $indiceTexto = $this->indicePeloTexto($alternativas, (string) ($item['resposta'] ?? ''));
        $textoNoTrecho = $indiceTexto !== null
            && $this->respostaEstaNoTrecho($trecho, (string) $alternativas[$indiceTexto]['texto']);
        if ($indiceLetra !== null && $textoNoTrecho && $indiceLetra !== $indiceTexto) {
            return null;
        }
        if ($indiceLetra !== null) {
            return $indiceLetra;
        }
        if ($textoNoTrecho && $this->contarAlternativasNoTrecho($alternativas, $trecho) === 1) {
            return $indiceTexto;
        }

        return null;
    }

    private function trechoTemNumero(string $trecho, int $numero): bool
    {
        return preg_match('/(?:^|\D)' . $numero . '(?:\D|$)/', $this->compactar($trecho)) === 1;
    }

    private function letraEhMarcadorDeGabarito(string $trecho, int $numero, string $letra): bool
    {
        $texto = mb_strtoupper($this->compactar($trecho));
        $fim = '(?!\s*\p{L})(?!\))';
        $padroes = [
            '/(?:ALTERNATIVA|LETRA|RESPOSTA|GABARITO)\s*[:\-]?\s*' . $letra . $fim . '/u',
            '/(?:QUESTAO|QUESTÃO)\s*' . $numero . '\s*[:.\-)]\s*' . $letra . $fim . '/u',
            '/(?:^|\s)' . $numero . '\s*[:.\-]\s*' . $letra . $fim . '/u',
            '/(?:^|\s)' . $numero . '\s+' . $letra . $fim . '/u',
        ];
        foreach ($padroes as $padrao) {
            if (preg_match($padrao, $texto) === 1) {
                return true;
            }
        }

        return false;
    }

    private function respostaEstaNoTrecho(string $trecho, string $textoAlternativa): bool
    {
        $alvo = $this->compactar($textoAlternativa);
        $base = $this->compactar($trecho);
        if (mb_strlen($alvo) < 2) {
            return false;
        }
        $posicao = 0;
        while (($posicao = mb_strpos($base, $alvo, $posicao)) !== false) {
            if ($this->fronteiraDeResposta($base, $posicao, mb_strlen($alvo))) {
                return true;
            }
            $posicao += mb_strlen($alvo);
        }

        return false;
    }

    private function fronteiraDeResposta(string $base, int $posicao, int $tamanho): bool
    {
        $anterior = $posicao === 0 ? '' : mb_substr($base, $posicao - 1, 1);
        $seguinte = mb_substr($base, $posicao + $tamanho, 1);
        if ($this->continuacaoNumerica($base, $posicao, $anterior, true) || $this->continuacaoNumerica($base, $posicao + $tamanho, $seguinte, false)) {
            return false;
        }
        $antesOk = $anterior === '' || preg_match('/[\p{L}\p{N}]/u', $anterior) !== 1;
        $depoisOk = $seguinte === '' || preg_match('/[\p{L}\p{N}]/u', $seguinte) !== 1;

        return $antesOk && $depoisOk;
    }

    private function continuacaoNumerica(string $base, int $posicaoDoSeparador, string $separador, bool $antes): bool
    {
        if ($separador !== '.' && $separador !== ',') {
            return false;
        }
        $vizinho = $antes
            ? ($posicaoDoSeparador < 2 ? '' : mb_substr($base, $posicaoDoSeparador - 2, 1))
            : mb_substr($base, $posicaoDoSeparador + 1, 1);

        return $vizinho !== '' && preg_match('/\p{N}/u', $vizinho) === 1;
    }

    /**
     * @param list<array{texto:string,correta:int,ordem:int}> $alternativas
     */
    private function contarAlternativasNoTrecho(array $alternativas, string $trecho): int
    {
        $total = 0;
        foreach ($alternativas as $alternativa) {
            if ($this->respostaEstaNoTrecho($trecho, (string) $alternativa['texto'])) {
                $total++;
            }
        }

        return $total;
    }

    /**
     * @param list<array{texto:string,correta:int,ordem:int}> $alternativas
     */
    private function indicePeloTexto(array $alternativas, string $resposta): ?int
    {
        $alvo = $this->normalizarComparacao($resposta);
        if (mb_strlen($alvo) < 2) {
            return null;
        }
        $achados = [];
        foreach ($alternativas as $indice => $alternativa) {
            $texto = $this->normalizarComparacao((string) $alternativa['texto']);
            if ($texto === '' || $texto !== $alvo) {
                continue;
            }
            $achados[] = $indice;
        }

        return count($achados) === 1 ? $achados[0] : null;
    }

    private function normalizarComparacao(string $valor): string
    {
        $valor = mb_strtolower($valor);
        $valor = str_replace(['r$', ' '], '', $valor);
        $valor = preg_replace('/[^a-z0-9\/,.]/u', '', $valor) ?? $valor;

        return $valor;
    }

    /**
     * @param list<string> $urls
     */
    private function montarEnunciado(string $texto, array $urls): string
    {
        $texto = $this->preservarParagrafos($texto);
        $html = nl2br(htmlspecialchars($texto, ENT_QUOTES, 'UTF-8'), false);
        foreach ($urls as $url) {
            $segura = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            $html .= '<p><img src="' . $segura . '" data-uploaded="1" alt="" style="max-width:100%;height:auto;"></p>';
        }
        return $html;
    }

    /**
     * @return array{ext:string,mime:string}|null
     */
    private function formatoImagem(string $bytes): ?array
    {
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return ['ext' => 'jpg', 'mime' => 'image/jpeg'];
        }
        if (str_starts_with($bytes, "\x89PNG")) {
            return ['ext' => 'png', 'mime' => 'image/png'];
        }
        return null;
    }

    private function publicarBytes(string $bytes, string $ext, string $mime, int $usuarioId, string $prefixo): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'questao_fig_');
        if ($tmp === false) {
            return null;
        }
        file_put_contents($tmp, $bytes);
        $nome = $prefixo . '_' . $usuarioId . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $chave = MediaStorageService::userKey('teacher', $usuarioId, $nome);
        $config = $this->configuracao();
        $media = new MediaStorageService($config);
        $ok = $media->put('provas_questoes', $chave, $tmp, $mime);
        @unlink($tmp);
        if (!$ok) {
            return null;
        }
        $base = rtrim((string) ($config['app']['url'] ?? ''), '/');
        if ($base === '' && defined('URL')) {
            $base = rtrim((string) URL, '/');
        }
        return $base . '/media/serve?type=provas_questoes&key=' . rawurlencode($chave);
    }

    /**
     * @return array<string,mixed>
     */
    private function configuracao(): array
    {
        $arquivo = dirname(__DIR__, 4) . '/config/app.php';
        $config = [];
        if (is_file($arquivo)) {
            $carregado = require $arquivo;
            if (is_array($carregado)) {
                $config = $carregado;
            }
        }
        $slug = $this->slugLimpo($this->slugEscola);
        $config['tenant']['slug'] = $slug;
        $config['school']['code'] = $slug;
        return $config;
    }

    private function slugLimpo(string $slug): string
    {
        $limpo = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', $slug));
        if ($limpo === '') {
            throw new \RuntimeException('Escola da transcrição não identificada.');
        }
        return $limpo;
    }
}
