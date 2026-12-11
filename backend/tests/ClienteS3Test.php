<?php

use App\Infra\Services\ClienteS3;
use PHPUnit\Framework\TestCase;

/**
 * Cliente S3 com fonte única: o mesmo código fala com a AWS e com o Object Storage da Oracle,
 * e nenhum serviço monta o S3Client por conta própria.
 */
final class ClienteS3Test extends TestCase
{
    private const ORACLE = 'https://grsqsscrvag8.compat.objectstorage.sa-saopaulo-1.oraclecloud.com';

    public function testOracleObjectStorageUsaEndpointCaminhoEChecksumSoQuandoExigido(): void
    {
        $o = ClienteS3::opcoes(['bucket' => 'et-midia-hml', 'key' => 'k', 'secret' => 's', 'region' => 'sa-saopaulo-1', 'endpoint' => self::ORACLE . '/', 'path_style' => '']);

        $this->assertSame(self::ORACLE, $o['endpoint']);
        $this->assertTrue($o['use_path_style_endpoint']);
        $this->assertSame('when_required', $o['request_checksum_calculation']);
        $this->assertSame('when_required', $o['response_checksum_validation']);
        $this->assertSame('sa-saopaulo-1', $o['region']);
        $this->assertSame('Oracle Object Storage', ClienteS3::provedor(['endpoint' => self::ORACLE]));
    }

    public function testAwsSemEndpointContinuaComoHoje(): void
    {
        $o = ClienteS3::opcoes(['bucket' => 'b', 'key' => ' k ', 'secret' => 's', 'region' => '']);

        $this->assertArrayNotHasKey('endpoint', $o);
        $this->assertArrayNotHasKey('use_path_style_endpoint', $o);
        $this->assertArrayNotHasKey('request_checksum_calculation', $o);
        $this->assertSame('us-east-1', $o['region']);
        $this->assertSame('k', $o['credentials']['key']);
        $this->assertFalse($o['use_aws_shared_config_files']);
        $this->assertSame('AWS S3', ClienteS3::provedor([]));
    }

    public function testPathStyleDesligavelEExtrasDoChamadorPrevalecem(): void
    {
        $o = ClienteS3::opcoes(['endpoint' => 'https://minio.local:9000', 'path_style' => 'false'], ['retries' => 0]);

        $this->assertFalse($o['use_path_style_endpoint']);
        $this->assertSame(0, $o['retries']);
        $this->assertSame('S3 compatível', ClienteS3::provedor(['endpoint' => 'https://minio.local:9000']));
    }

    public function testClienteCriadoApontaParaOEndpointDaOracle(): void
    {
        $c = ClienteS3::criar(['bucket' => 'et-midia-hml', 'key' => 'k', 'secret' => 's', 'region' => 'sa-saopaulo-1', 'endpoint' => self::ORACLE]);
        $uri = (string) \Aws\serialize($c->getCommand('GetObject', ['Bucket' => 'et-midia-hml', 'Key' => 'a/b.png']))->getUri();

        $this->assertSame(self::ORACLE . '/et-midia-hml/a/b.png', $uri);
    }

    public function testConfigLeEndpointDoEnv(): void
    {
        $config = file_get_contents(__DIR__ . '/../config/app.php');
        $this->assertStringContainsString("'endpoint' => env('AWS_ENDPOINT', '')", $config);
        $this->assertStringContainsString("'path_style' => env('AWS_USE_PATH_STYLE', '')", $config);
    }

    /** Varredura: nenhum outro arquivo monta o S3Client (todo uso passa pela fonte única). */
    public function testNenhumServicoMontaS3ClientPorContaPropria(): void
    {
        $fora = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app', FilesystemIterator::SKIP_DOTS));
        foreach ($it as $arq) {
            if ($arq->getExtension() !== 'php' || str_ends_with($arq->getPathname(), 'Infra/Services/ClienteS3.php')) {
                continue;
            }
            if (preg_match('/new\s+\\\\?Aws\\\\S3\\\\S3Client\s*\(/', (string) file_get_contents($arq->getPathname()))) {
                $fora[] = substr($arq->getPathname(), strlen(__DIR__ . '/../'));
            }
        }
        $this->assertSame([], $fora, 'Monte o cliente por App\Infra\Services\ClienteS3::criar().');
    }
}
