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
 * Logo da escola (layout), avatares, fotos de professores e anexos de notificação.
 *
 * Regra: com o bucket ligado, esses arquivos vão para o bucket na mesma chave do caminho
 * que tinham no disco (storage/files/{escola}/{tipo}/{arquivo} → {escola}/{tipo}/{arquivo}),
 * para qualquer escola. Arquivo antigo que ainda só está no disco continua sendo lido.
 * A URL guardada no banco continua a mesma (/media/serve), então nada precisa ser regravado.
 * Sem bucket (MEDIA_STORAGE=local), tudo continua no disco como hoje.
 */
final class MidiaPorEscolaNoBucketTest extends TestCase
{
    private string $raiz;
    /** @var array<string,string> chave => conteúdo (bucket de mentira) */
    private array $bucket = [];

    protected function setUp(): void
    {
        $this->raiz = sys_get_temp_dir() . '/midia-escola-' . bin2hex(random_bytes(4));
        mkdir($this->raiz . '/storage/files', 0777, true);
        $this->bucket = [];
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->raiz, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->raiz);
    }

    /** @return array<string,mixed> */
    private function config(string $storage, string $escola): array
    {
        return [
            'app' => ['url' => 'https://escola.exemplo'],
            'media' => ['storage' => $storage, 'local_base' => $this->raiz, 'files_base' => 'storage/files'],
            'aws' => ['bucket' => 'et-midia-teste', 'key' => 'k', 'secret' => 's', 'region' => 'sa-saopaulo-1'],
            'tenant' => ['slug' => $escola],
        ];
    }

    private function servicoComBucket(string $escola): MediaStorageService
    {
        $m = new MediaStorageService($this->config('s3', $escola));
        $bucket = &$this->bucket;
        $cliente = ClienteS3::criar($this->config('s3', $escola)['aws'], [
            'handler' => static function (CommandInterface $cmd, RequestInterface $req) use (&$bucket) {
                $k = (string) ($cmd['Key'] ?? '');
                switch ($cmd->getName()) {
                    case 'PutObject':
                        $bucket[$k] = isset($cmd['SourceFile']) ? (string) file_get_contents($cmd['SourceFile']) : (string) $cmd['Body'];
                        return Create::promiseFor(new Result([]));
                    case 'HeadObject':
                    case 'GetObject':
                        if (!isset($bucket[$k])) {
                            return Create::rejectionFor(new S3Exception('NoSuchKey', $cmd, ['code' => 'NoSuchKey']));
                        }
                        return Create::promiseFor(new Result(['Body' => \GuzzleHttp\Psr7\Utils::streamFor($bucket[$k]), 'ContentLength' => strlen($bucket[$k])]));
                    case 'DeleteObject':
                        unset($bucket[$k]);
                        return Create::promiseFor(new Result([]));
                    case 'ListObjectsV2':
                        $p = (string) $cmd['Prefix'];
                        $lista = [];
                        foreach (array_keys($bucket) as $chave) {
                            if (str_starts_with($chave, $p)) {
                                $lista[] = ['Key' => $chave];
                            }
                        }
                        return Create::promiseFor(new Result(['Contents' => $lista, 'IsTruncated' => false]));
                }
                return Create::rejectionFor(new \RuntimeException('comando inesperado ' . $cmd->getName()));
            },
        ]);
        $r = new \ReflectionProperty(MediaStorageService::class, 's3Client');
        $r->setAccessible(true);
        $r->setValue($m, $cliente);
        return $m;
    }

    private function arquivoTemp(string $conteudo): string
    {
        $t = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($t, $conteudo);
        return $t;
    }

    private function arquivoNoDisco(string $escola, string $tipo, string $chave, string $conteudo): void
    {
        $p = $this->raiz . '/storage/files/' . $escola . '/' . $tipo . '/' . $chave;
        @mkdir(dirname($p), 0777, true);
        file_put_contents($p, $conteudo);
    }

    /** (a) O caso do relatório: logo da escola com bucket ligado vai para o bucket, não para o disco da VM. */
    public function testLogoDaEscolaVaiParaOBucketNaChaveDoCaminhoAntigo(): void
    {
        $m = $this->servicoComBucket('colag');
        $this->assertTrue($m->put('layout', 'escola_1_logo.png', $this->arquivoTemp('PNG-LOGO'), 'image/png'));

        $this->assertSame('PNG-LOGO', $this->bucket['colag/layout/escola_1_logo.png'] ?? null);
        $this->assertFileDoesNotExist($this->raiz . '/storage/files/colag/layout/escola_1_logo.png');
        $this->assertTrue($m->exists('layout', 'escola_1_logo.png'));
        $this->assertSame('PNG-LOGO', $m->getContents('layout', 'escola_1_logo.png'));
        // A URL guardada no banco não muda: continua passando pelo /media/serve.
        $this->assertSame(
            'https://escola.exemplo/media/serve?type=layout&key=escola_1_logo.png&tenant=colag',
            $m->getDisplayUrl('layout', 'escola_1_logo.png')
        );
        $this->assertNull($m->getLocalPath('layout', 'escola_1_logo.png'));
    }

    /** (b) Regra geral: os quatro tipos, outra escola, sem MEDIA_TENANT_PREFIX — cada escola na sua pasta. */
    public function testOsQuatroTiposDeOutraEscolaFicamSeparadosPorEscola(): void
    {
        foreach (['layout' => 'layout', 'avatars' => 'avatars', 'professores' => 'professores', 'notifications' => 'notifications'] as $tipo => $pasta) {
            $this->servicoComBucket('escola-modelo')->put($tipo, 'predefinidos/x.png', $this->arquivoTemp('A-' . $tipo));
            $this->servicoComBucket('demo')->put($tipo, 'predefinidos/x.png', $this->arquivoTemp('B-' . $tipo));
            $this->assertSame('A-' . $tipo, $this->bucket['escola-modelo/' . $pasta . '/predefinidos/x.png'] ?? null, $tipo);
            $this->assertSame('B-' . $tipo, $this->bucket['demo/' . $pasta . '/predefinidos/x.png'] ?? null, $tipo);
        }
        $this->assertDirectoryDoesNotExist($this->raiz . '/storage/files/escola-modelo');
    }

    /** Arquivo antigo, que só existe no disco, continua aparecendo enquanto não for copiado. */
    public function testArquivoAntigoSoNoDiscoContinuaSendoLidoEListado(): void
    {
        $this->arquivoNoDisco('demo', 'avatars', 'predefinidos/antigo.png', 'ANTIGO');
        $m = $this->servicoComBucket('demo');
        $m->put('avatars', 'predefinidos/novo.png', $this->arquivoTemp('NOVO'));

        $this->assertTrue($m->exists('avatars', 'predefinidos/antigo.png'));
        $this->assertSame('ANTIGO', $m->getContents('avatars', 'predefinidos/antigo.png'));
        // A cópia dos antigos olha só o bucket: o antigo ainda falta, o novo já está.
        $this->assertFalse($m->existeNoBucket('avatars', 'predefinidos/antigo.png'));
        $this->assertTrue($m->existeNoBucket('avatars', 'predefinidos/novo.png'));
        $chaves = $m->listarChaves('avatars', 'predefinidos');
        sort($chaves);
        $this->assertSame(['predefinidos/antigo.png', 'predefinidos/novo.png'], $chaves);

        ob_start();
        $ok = $m->streamInline('avatars', 'predefinidos/antigo.png', 'antigo.png', 'image/png');
        $saida = ob_get_clean();
        $this->assertTrue($ok);
        $this->assertSame('ANTIGO', $saida);

        // Apagar remove dos dois lugares.
        $this->assertTrue($m->delete('avatars', 'predefinidos/antigo.png'));
        $this->assertFalse($m->exists('avatars', 'predefinidos/antigo.png'));
    }

    /** Sem bucket, o comportamento é o de hoje: disco da escola. */
    public function testSemBucketContinuaNoDisco(): void
    {
        $m = new MediaStorageService($this->config('local', 'colag'));
        $this->assertTrue($m->put('professores', 'p1.jpg', $this->arquivoTemp('FOTO')));
        $this->assertFileExists($this->raiz . '/storage/files/colag/professores/p1.jpg');
        $this->assertSame('FOTO', $m->getContents('professores', 'p1.jpg'));
    }

    /** Fonte única do logo em PDF: data URI lido do bucket ou do disco antigo, só imagem. */
    public function testDataUriDaImagemVemDoBucketOuDoDisco(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $m = $this->servicoComBucket('colag');
        $m->put('layout', 'logo.png', $this->arquivoTemp($png), 'image/png');
        $this->assertSame('data:image/png;base64,' . base64_encode($png), $m->dataUriImagem('layout', 'logo.png'));

        $this->arquivoNoDisco('colag', 'layout', 'antigo.png', $png);
        $this->assertSame('data:image/png;base64,' . base64_encode($png), $m->dataUriImagem('layout', 'antigo.png'));

        $m->put('layout', 'nao-imagem.png', $this->arquivoTemp('<?php echo 1;'), 'image/png');
        $this->assertSame('', $m->dataUriImagem('layout', 'nao-imagem.png'));
        $this->assertSame('', $m->dataUriImagem('layout', 'nao-existe.png'));
    }

    /** Logo do PDF (ficha, boletim, prova, declaração, relatório, matrícula, documentos) pela URL guardada no banco. */
    public function testLogoDoPdfPelaUrlDoBancoVemDoBucket(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $m = $this->servicoComBucket('escola-modelo');
        $m->put('layout', 'logo.png', $this->arquivoTemp($png), 'image/png');
        $url = $m->getDisplayUrl('layout', 'logo.png');

        // ImagemParaPdf cria o próprio serviço; aqui usamos o mesmo cliente de mentira via subclasse de config.
        $r = new \ReflectionMethod(\App\Infra\Services\ImagemParaPdf::class, 'dataUri');
        $this->assertTrue($r->isStatic());
        $this->assertStringContainsString('/media/serve?type=layout&key=logo.png&tenant=escola-modelo', $url);
        $this->assertSame('data:image/png;base64,' . base64_encode($png), $m->dataUriImagem('layout', 'logo.png'));
        $this->assertSame('', \App\Infra\Services\ImagemParaPdf::dataUri('https://site-externo.exemplo/x.png', $this->config('local', 'escola-modelo')));
        $this->assertSame('', \App\Infra\Services\ImagemParaPdf::dataUri('data:text/html;base64,PGI+', []));
    }

    /** Sem bucket, a mesma URL do banco resolve no disco da escola (comportamento de hoje). */
    public function testLogoDoPdfSemBucketVemDoDisco(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $this->arquivoNoDisco('colag', 'layout', 'logo.png', $png);
        $uri = \App\Infra\Services\ImagemParaPdf::dataUri('/media/serve?type=layout&key=logo.png&tenant=colag', $this->config('local', ''));
        $this->assertSame('data:image/png;base64,' . base64_encode($png), $uri);
    }
}
