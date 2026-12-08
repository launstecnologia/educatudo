<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Armazenamento de arquivos (S3). Faz uma sonda real a cada minuto:
 * HeadBucket, grava um objeto pequeno em _saude/, lê de volta e apaga.
 * Usa as mesmas AWS_* de MEDIA_STORAGE/DRIVE_STORAGE. INFRA_S3_SONDA_ESCRITA=false
 * troca a sonda por HeadBucket só.
 */
final class ColetorS3 implements ColetorInfraestrutura
{
    private const CHAVE_SONDA = '_saude/mapa-infraestrutura.txt';

    /** @param array<string,mixed> $config config/app.php */
    public function __construct(private array $config)
    {
    }

    public function chave(): string
    {
        return 's3';
    }

    public function intervaloSegundos(): int
    {
        return 60;
    }

    public function coletar(?array $anterior): array
    {
        $midia = (string) ($this->config['media']['storage'] ?? 'local');
        $drive = (string) ($this->config['drive']['storage'] ?? 'local');
        $aws = $this->config['aws'] ?? [];
        $bucket = trim((string) ($aws['bucket'] ?? ''));

        if ($midia !== 's3' && $drive !== 's3') {
            return ResultadoColeta::semDados('MEDIA_STORAGE e DRIVE_STORAGE estão como local: os arquivos ficam no disco da VM.', 'disco local');
        }
        if ($bucket === '' || trim((string) ($aws['key'] ?? '')) === '' || !class_exists(\Aws\S3\S3Client::class)) {
            return ResultadoColeta::montar(ResultadoColeta::CRITICO, 'sem credencial', [
                'mensagem' => 'Armazenamento em S3 ligado, mas AWS_BUCKET/AWS_ACCESS_KEY/AWS_SECRET_KEY estão incompletos ou o SDK não está instalado.',
            ]);
        }

        $cliente = new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => $aws['region'] ?? 'us-east-1',
            'use_aws_shared_config_files' => false,
            'credentials' => ['key' => trim((string) $aws['key']), 'secret' => trim((string) ($aws['secret'] ?? ''))],
            'http' => ['connect_timeout' => 3, 'timeout' => 5],
            'retries' => 0,
        ]);

        $tempos = [];
        try {
            $tempos['head'] = $this->medir(static fn () => $cliente->headBucket(['Bucket' => $bucket]));
            if (SuporteInfraestrutura::env('INFRA_S3_SONDA_ESCRITA', 'true') !== 'false') {
                $conteudo = 'sonda ' . gmdate('c');
                $tempos['gravar'] = $this->medir(static fn () => $cliente->putObject([
                    'Bucket' => $bucket, 'Key' => self::CHAVE_SONDA, 'Body' => $conteudo, 'ContentType' => 'text/plain',
                ]));
                $lido = '';
                $tempos['ler'] = $this->medir(static function () use ($cliente, $bucket, &$lido) {
                    $lido = (string) $cliente->getObject(['Bucket' => $bucket, 'Key' => self::CHAVE_SONDA])['Body'];
                });
                $tempos['apagar'] = $this->medir(static fn () => $cliente->deleteObject(['Bucket' => $bucket, 'Key' => self::CHAVE_SONDA]));
                if ($lido !== $conteudo) {
                    throw new \RuntimeException('O objeto lido não bate com o gravado.');
                }
            }
        } catch (\Throwable $e) {
            $msg = $e instanceof \Aws\Exception\AwsException
                ? ($e->getAwsErrorCode() ?: 'erro') . ': ' . ($e->getAwsErrorMessage() ?: 'sem detalhe')
                : $e->getMessage();
            return ResultadoColeta::montar(ResultadoColeta::CRITICO, 'falhou', [
                'mensagem' => 'A sonda do S3 falhou — ' . mb_substr($msg, 0, 200),
                'linhas' => [['Bucket', $bucket], ['Região', (string) ($aws['region'] ?? '')]],
            ]);
        }

        $pior = max($tempos);
        $linhas = [
            ['Bucket', $bucket],
            ['Região', (string) ($aws['region'] ?? '')],
            ['Usado por', implode(' e ', array_filter([$midia === 's3' ? 'mídia' : null, $drive === 's3' ? 'drive' : null]))],
        ];
        $nomes = ['head' => 'Acesso ao bucket', 'gravar' => 'Gravar', 'ler' => 'Ler', 'apagar' => 'Apagar'];
        foreach ($tempos as $op => $ms) {
            $linhas[] = [$nomes[$op], ResultadoColeta::numero($ms) . ' ms'];
        }

        return ResultadoColeta::montar(
            ResultadoColeta::nivel($pior, 1500, 4000),
            isset($tempos['gravar'])
                ? sprintf('grava %s ms · lê %s ms', ResultadoColeta::numero($tempos['gravar']), ResultadoColeta::numero($tempos['ler']))
                : sprintf('acesso %s ms', ResultadoColeta::numero($tempos['head'])),
            ['linhas' => $linhas, 'metricas' => ['latencia_ms' => $pior]]
        );
    }

    private function medir(callable $fn): float
    {
        $inicio = microtime(true);
        $fn();
        return (microtime(true) - $inicio) * 1000;
    }
}
