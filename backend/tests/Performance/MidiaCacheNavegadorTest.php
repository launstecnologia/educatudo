<?php

use App\Infra\Media\Controllers\MediaServeController;
use PHPUnit\Framework\TestCase;

/**
 * /media/serve (logo da escola, avatar, fotos): diagnóstico 2026-12-11 na Escola Educa, logado no admin.
 * Toda página baixava de novo o logo (717 KB) e o avatar (1,9 MB): a resposta vinha com "Expires: 1981"
 * e "Pragma: no-cache" (sessão do PHP) e sem ETag/Last-Modified, então o navegador nem podia perguntar
 * "mudou?". Agora: cache pelo tipo, ETag + Last-Modified do arquivo e 304 quando é a mesma versão.
 */
final class MidiaCacheNavegadorTest extends TestCase
{
    private const MTIME = 1792596026;   // logo-navbar_1792596026.png
    private const TAMANHO = 734210;

    private function cache(string $tipo, array $server = []): array
    {
        return MediaServeController::cabecalhosDeCache($tipo, self::MTIME, self::TAMANHO, $server);
    }

    /** (a) Caso do diagnóstico: primeira visita ao logo devolve o arquivo com validadores e sem os "não guarde". */
    public function testPrimeiraVisitaManda200ComEtagELastModified(): void
    {
        $r = $this->cache('layout');
        $this->assertSame(200, $r['status']);
        $this->assertSame('public, max-age=86400', $r['headers']['Cache-Control']);
        $this->assertSame('"' . dechex(self::MTIME) . '-' . dechex(self::TAMANHO) . '"', $r['headers']['ETag']);
        $this->assertSame(gmdate('D, d M Y H:i:s', self::MTIME) . ' GMT', $r['headers']['Last-Modified']);
        $this->assertSame(['Pragma', 'Expires'], $r['remover']);
    }

    /** (a) Próxima página: o navegador manda o ETag e recebe 304, sem baixar a imagem de novo. */
    public function testMesmaVersaoDevolve304(): void
    {
        $etag = $this->cache('avatars')['headers']['ETag'];
        $this->assertSame(304, $this->cache('avatars', ['HTTP_IF_NONE_MATCH' => $etag])['status']);
        $this->assertSame(304, $this->cache('avatars', ['HTTP_IF_NONE_MATCH' => 'W/' . $etag])['status']);
        $this->assertSame(304, $this->cache('avatars', ['HTTP_IF_NONE_MATCH' => '"abc", ' . $etag])['status']);
        $this->assertSame(304, $this->cache('avatars', ['HTTP_IF_MODIFIED_SINCE' => gmdate('D, d M Y H:i:s', self::MTIME) . ' GMT'])['status']);
    }

    /** (b) Arquivo trocado (outro tamanho/data) ou validador antigo: manda o arquivo novo. */
    public function testArquivoTrocadoDevolve200(): void
    {
        $this->assertSame(200, $this->cache('layout', ['HTTP_IF_NONE_MATCH' => '"0-0"'])['status']);
        $this->assertSame(200, $this->cache('layout', ['HTTP_IF_MODIFIED_SINCE' => gmdate('D, d M Y H:i:s', self::MTIME - 60) . ' GMT'])['status']);
        // ETag manda: se o ETag não bate, a data não salva
        $this->assertSame(200, $this->cache('layout', [
            'HTTP_IF_NONE_MATCH' => '"0-0"',
            'HTTP_IF_MODIFIED_SINCE' => gmdate('D, d M Y H:i:s', self::MTIME + 60) . ' GMT',
        ])['status']);
    }

    /** (b) Arquivo privado (redação, chat): continua "private", também com validadores. */
    public function testArquivoPrivadoContinuaPrivado(): void
    {
        $r = $this->cache('redacoes');
        $this->assertSame('private, max-age=3600', $r['headers']['Cache-Control']);
        $this->assertArrayHasKey('ETag', $r['headers']);
    }
}
