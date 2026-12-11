<?php

declare(strict_types=1);

namespace Tests;

use App\Infra\Services\ClienteS3;
use App\Infra\Services\MediaStorageService;
use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Promise\Create;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Arquivos guardados por caminho (matrícula, documentos da família, vida escolar, modelos de
 * documento, Censo, exportações em lote, apoio do fechamento, arquivos de IA na fila).
 *
 * Regra: o banco guarda o caminho de sempre ("storage/..."); com bucket, o arquivo vai para a
 * pasta da escola no bucket e o antigo do disco continua sendo lido; sem bucket, disco.
 */
final class ArquivoPorCaminhoNoBucketTest extends TestCase
{
    private string $raiz;
    /** @var array<string,string> */
    private array $bucket = [];

    protected function setUp(): void
    {
        $this->raiz = sys_get_temp_dir() . '/caminho-' . bin2hex(random_bytes(4));
        mkdir($this->raiz, 0777, true);
        $this->bucket = [];
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->raiz, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->raiz);
    }

    /** @return array<string,mixed> */
    private function config(string $storage, string $escola = 'colag'): array
    {
        return [
            'app' => ['url' => 'https://escola.exemplo'],
            'media' => ['storage' => $storage, 'base_caminhos' => $this->raiz],
            'aws' => ['bucket' => 'et-midia-teste', 'key' => 'k', 'secret' => 's', 'region' => 'sa-saopaulo-1'],
            'tenant' => ['slug' => $escola],
        ];
    }

    private function comBucket(string $escola = 'colag'): MediaStorageService
    {
        $m = new MediaStorageService($this->config('s3', $escola));
        $bucket = &$this->bucket;
        $cliente = ClienteS3::criar($this->config('s3')['aws'], ['handler' => static function (CommandInterface $cmd, RequestInterface $req) use (&$bucket) {
            $k = (string) ($cmd['Key'] ?? '');
            switch ($cmd->getName()) {
                case 'PutObject':
                    $bucket[$k] = \GuzzleHttp\Psr7\Utils::streamFor($cmd['Body'])->getContents();
                    return Create::promiseFor(new Result([]));
                case 'HeadObject':
                case 'GetObject':
                    return isset($bucket[$k])
                        ? Create::promiseFor(new Result(['Body' => \GuzzleHttp\Psr7\Utils::streamFor($bucket[$k])]))
                        : Create::rejectionFor(new S3Exception('NoSuchKey', $cmd, ['code' => 'NoSuchKey']));
                case 'DeleteObject':
                    unset($bucket[$k]);
                    return Create::promiseFor(new Result([]));
            }
            return Create::rejectionFor(new \RuntimeException('comando inesperado'));
        }]);
        $r = new \ReflectionProperty(MediaStorageService::class, 's3Client');
        $r->setAccessible(true);
        $r->setValue($m, $cliente);
        return $m;
    }

    private function noDisco(string $caminho, string $conteudo): void
    {
        @mkdir(dirname($this->raiz . '/' . $caminho), 0777, true);
        file_put_contents($this->raiz . '/' . $caminho, $conteudo);
    }

    /** (a) Documento da matrícula enviado com bucket ligado: vai para a pasta da escola no bucket. */
    public function testDocumentoDaMatriculaVaiParaOBucketNaPastaDaEscola(): void
    {
        $m = $this->comBucket();
        $this->assertTrue($m->putConteudoCaminho('storage/enrollments/colag/docs/doc_7_1.pdf', '%PDF-1'));
        $this->assertSame('%PDF-1', $this->bucket['colag/enrollments/docs/doc_7_1.pdf'] ?? null);
        $this->assertFileDoesNotExist($this->raiz . '/storage/enrollments/colag/docs/doc_7_1.pdf');
        $this->assertSame('%PDF-1', $m->getContentsCaminho('storage/enrollments/colag/docs/doc_7_1.pdf'));
        $this->assertTrue($m->existsCaminho('storage/enrollments/colag/docs/doc_7_1.pdf'));
    }

    /** (b) Regra geral: cada área vai para a pasta da escola certa, qualquer escola. */
    public function testCadaAreaVaiParaAPastaDaEscola(): void
    {
        $m = $this->comBucket('escola-modelo');
        $casos = [
            'storage/uploads/documentos-familia/escola-modelo/12/rg.jpg' => 'escola-modelo/documentos-familia/12/rg.jpg',
            'storage/uploads/escola-modelo/vida-escolar/12/hist.pdf' => 'escola-modelo/vida-escolar/12/hist.pdf',
            'storage/modelos_documentos/escola-modelo/fundo.png' => 'escola-modelo/modelos_documentos/fundo.png',
            'storage/files/escola-modelo/censo/3/mi2026_v1.txt' => 'escola-modelo/censo/3/mi2026_v1.txt',
            'storage/exports/escola-modelo/boletins/lote1.zip' => 'escola-modelo/exports/boletins/lote1.zip',
            'storage/fechamento-apoio/escola-modelo/a.json' => 'escola-modelo/fechamento-apoio/a.json',
            'storage/tmp/boletim_modelo_ia/escola-modelo/m.pdf' => 'escola-modelo/tmp/boletim_modelo_ia/m.pdf',
            'storage/outra-area/x.txt' => 'escola-modelo/disco/outra-area/x.txt',
        ];
        foreach ($casos as $caminho => $chave) {
            $this->assertSame($chave, $m->chaveDoCaminho($caminho), $caminho);
            $this->assertTrue($m->putConteudoCaminho($caminho, 'X'), $caminho);
            $this->assertArrayHasKey($chave, $this->bucket, $caminho);
        }
        foreach (['', '../etc/passwd', 'storage/../.env', 'public/x.png', '/etc/hosts'] as $ruim) {
            $this->assertSame('', $m->chaveDoCaminho($ruim), $ruim);
            $this->assertFalse($m->putConteudoCaminho($ruim, 'X'), $ruim);
        }
    }

    /**
     * Grupo 3 (comunicação): mural, ocorrências, reuniões, comunicados, Fique sabendo e
     * Fale com a escola vão para a pasta da escola. (a) Colag; (b) Escola Modelo.
     */
    public function testComunicacaoVaiParaAPastaDaEscola(): void
    {
        foreach (['colag', 'escola-modelo'] as $e) {
            $m = $this->comBucket($e);
            $casos = [
                "storage/uploads/{$e}/mural/7/a.pdf" => "{$e}/mural/7/a.pdf",
                "storage/uploads/{$e}/ocorrencias/3/foto.jpg" => "{$e}/ocorrencias/3/foto.jpg",
                "storage/uploads/{$e}/reunioes/9/ata.docx" => "{$e}/reunioes/9/ata.docx",
                "storage/uploads/school-communications/{$e}/4/aviso.pdf" => "{$e}/school-communications/4/aviso.pdf",
                "storage/uploads/school-communications/{$e}/fique-sabendo/f.png" => "{$e}/school-communications/fique-sabendo/f.png",
                "storage/uploads/fique-sabendo/{$e}/f.png" => "{$e}/fique-sabendo/f.png",
                "storage/uploads/fale-com-a-escola/{$e}/v.webm" => "{$e}/fale-com-a-escola/v.webm",
                // Reunião antiga (sem escola no caminho): não vira pasta de outra escola.
                'storage/uploads/reunioes/9/colag_x.pdf' => "{$e}/disco/uploads/reunioes/9/colag_x.pdf",
            ];
            foreach ($casos as $caminho => $chave) {
                $this->assertSame($chave, $m->chaveDoCaminho($caminho), $caminho);
                $this->assertTrue($m->putConteudoCaminho($caminho, 'C'), $caminho);
                $this->assertSame('C', $m->getContentsCaminho($caminho), $caminho);
                $this->assertFileDoesNotExist($this->raiz . '/' . $caminho, $caminho);
            }
        }
    }

    /**
     * Grupo 4 (pedagógico). (a) Colag; (b) Escola Modelo. Uploads de /uploads (jornadas, minicursos,
     * caderno) espelham o disco em public-uploads/; leitor de gabarito e aula online na pasta da escola.
     */
    public function testPedagogicoVaiParaOBucket(): void
    {
        foreach (['colag', 'escola-modelo'] as $e) {
            $m = $this->comBucket($e);
            $casos = [
                'public/uploads/videos/abc.mp4' => 'public-uploads/videos/abc.mp4',
                'uploads/minicursos/capa/c.png' => 'public-uploads/minicursos/capa/c.png',
                '/public/uploads/mensagens/msg_1.pdf' => 'public-uploads/mensagens/msg_1.pdf',
                "storage/uploads/leitor-gabarito/{$e}/scans/9_a.jpg" => "{$e}/leitor-gabarito/scans/9_a.jpg",
                "storage/aulas_online/{$e}/3/doc.pdf" => "{$e}/aulas_online/3/doc.pdf",
                "storage/aulas_online/{$e}/jaas_recordings/3/g.mp4" => "{$e}/aulas_online/jaas_recordings/3/g.mp4",
                "storage/tmp/planos_aula_copiloto/{$e}/p.pdf" => "{$e}/tmp/planos_aula_copiloto/p.pdf",
            ];
            foreach ($casos as $caminho => $chave) {
                $this->assertSame($chave, $m->chaveDoCaminho($caminho), $caminho);
                $this->assertTrue($m->putConteudoCaminho($caminho, 'P'), $caminho);
                $aberto = $m->abrirCaminho($caminho);
                $this->assertNotNull($aberto, $caminho);
                $this->assertSame('P', $aberto['stream']->getContents(), $caminho);
            }
            foreach (['public/x.php', 'public/uploads/../../.env', 'uploads/../storage/keys/a.pem'] as $ruim) {
                $this->assertSame('', $m->chaveDoCaminho($ruim), $ruim);
            }
        }
    }

    /** Grupo 5: imagem gerada por IA vai para o bucket e é pública em /uploads/imagens-ia/ em qualquer escola. */
    public function testImagemGeradaPorIaVaiParaOBucketEPublica(): void
    {
        $pasta = \App\API\Controllers\GenerateImageController::PASTA_IMAGENS;
        $this->assertSame('public/uploads/imagens-ia/', $pasta);
        foreach (['colag', 'escola-modelo'] as $e) {
            $m = $this->comBucket($e);
            $c = $pasta . 'img_1_ab.png';
            $this->assertSame('public-uploads/imagens-ia/img_1_ab.png', $m->chaveDoCaminho($c));
            $this->assertTrue($m->putConteudoCaminho($c, 'PNG', 'image/png'));
            $this->assertFileDoesNotExist($m->caminhoNoDisco($c));
            $this->assertSame('PNG', $m->abrirCaminho($c)['stream']->getContents());
        }
        $this->assertSame('publico', \App\Infra\Services\AcessoArquivoPrivado::pastaDireta('uploads/imagens-ia/img_1_ab.png'));
    }

    /** Arquivo de trabalho da fila: grava aqui com cópia no bucket; outra VM recebe no mesmo caminho. */
    public function testArquivoDaFilaChegaNaOutraVm(): void
    {
        $vm1 = $this->comBucket('colag');
        $abs = $this->raiz . '/storage/tmp/questao_transcricao/colag/q.pdf';
        mkdir(dirname($abs), 0777, true);
        file_put_contents($abs, '%PDF fila');
        // Caminho com ".." (como o config/../storage dos agentes) também é reconhecido.
        $this->assertSame('storage/tmp/questao_transcricao/colag/q.pdf', $vm1->relativoDoAbsoluto($this->raiz . '/config/../storage/tmp/questao_transcricao/colag/q.pdf'));
        $this->assertTrue($vm1->guardarCopiaDoLocal($abs));
        unlink($abs); // "outra VM": o disco não tem o arquivo
        $vm2 = $this->comBucket('colag');
        $this->assertSame($abs, $vm2->garantirLocalCaminho($abs));
        $this->assertSame('%PDF fila', file_get_contents($abs));
        $this->assertSame('', $vm2->relativoDoAbsoluto('/etc/passwd'));
        $this->assertNull($vm2->garantirLocalCaminho('/etc/passwd'));
    }

    /** Arquivo antigo, só no disco: lido, entregue, com caminho local, apagado dos dois lados. */
    public function testArquivoAntigoNoDiscoContinuaFuncionando(): void
    {
        $this->noDisco('storage/enrollments/demo/contrato_1.pdf', 'ANTIGO');
        $m = $this->comBucket('demo');
        $c = 'storage/enrollments/demo/contrato_1.pdf';
        $this->assertTrue($m->existsCaminho($c));
        $this->assertFalse($m->existeCaminhoNoBucket($c));
        $this->assertSame('ANTIGO', $m->getContentsCaminho($c));
        $this->assertSame($this->raiz . '/' . $c, $m->arquivoLocalCaminho($c));
        ob_start();
        $this->assertTrue($m->streamCaminho($c, 'contrato.pdf', 'application/pdf'));
        $this->assertSame('ANTIGO', ob_get_clean());
        $this->assertTrue($m->deleteCaminho($c));
        $this->assertFalse($m->existsCaminho($c));
    }

    /** Arquivo só no bucket vira arquivo local temporário para quem precisa de caminho (hash, PDF, zip). */
    public function testArquivoSoNoBucketViraTemporarioLocal(): void
    {
        $m = $this->comBucket();
        $m->putConteudoCaminho('storage/files/colag/censo/1/mi.txt', 'LINHA');
        $local = $m->arquivoLocalCaminho('storage/files/colag/censo/1/mi.txt');
        $this->assertNotNull($local);
        $this->assertStringEndsWith('.txt', $local);
        $this->assertSame('LINHA', file_get_contents($local));
    }

    /** Sem bucket: disco, no caminho de sempre. */
    public function testSemBucketGravaNoDisco(): void
    {
        $m = new MediaStorageService($this->config('local'));
        $this->assertTrue($m->putConteudoCaminho('storage/uploads/documentos-familia/colag/1/a.pdf', 'D'));
        $this->assertFileExists($this->raiz . '/storage/uploads/documentos-familia/colag/1/a.pdf');
        $this->assertSame('D', $m->getContentsCaminho('storage/uploads/documentos-familia/colag/1/a.pdf'));
    }
}
