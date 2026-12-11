<?php

namespace App\Infra\Services;

/**
 * Fonte única do cliente S3 do sistema (mídias, drive e coletor da Infraestrutura).
 *
 * Fala com qualquer armazenamento compatível com S3: AWS (sem endpoint) ou
 * Object Storage da Oracle (AWS_ENDPOINT = https://<namespace>.compat.objectstorage.<região>.oraclecloud.com).
 * Com endpoint próprio: endereço no caminho (path-style) e checksums só quando exigidos,
 * porque o Object Storage não aceita os checksums automáticos dos SDKs novos.
 */
final class ClienteS3
{
    /** Configuração `aws` completa o suficiente para usar o S3. */
    public static function configurado(array $aws): bool
    {
        return trim((string) ($aws['bucket'] ?? '')) !== ''
            && trim((string) ($aws['key'] ?? '')) !== ''
            && trim((string) ($aws['secret'] ?? '')) !== '';
    }

    /**
     * Opções do \Aws\S3\S3Client a partir da configuração `aws` (config/app.php).
     *
     * @param array $extra opções a mais de quem chama (ex.: timeouts do coletor)
     */
    public static function opcoes(array $aws, array $extra = []): array
    {
        $opcoes = [
            'version' => 'latest',
            'region' => trim((string) ($aws['region'] ?? '')) ?: 'us-east-1',
            'defaults_mode' => 'standard',
            // Evita leitura de ~/.aws/config em hosts com open_basedir restrito.
            'use_aws_shared_config_files' => false,
            'credentials' => [
                'key' => trim((string) ($aws['key'] ?? '')),
                'secret' => trim((string) ($aws['secret'] ?? '')),
            ],
        ];

        $endpoint = rtrim(trim((string) ($aws['endpoint'] ?? '')), '/');
        if ($endpoint !== '') {
            $opcoes['endpoint'] = $endpoint;
            $opcoes['use_path_style_endpoint'] = self::booleano($aws['path_style'] ?? null, true);
            $opcoes['request_checksum_calculation'] = 'when_required';
            $opcoes['response_checksum_validation'] = 'when_required';
        }

        return array_replace($opcoes, $extra);
    }

    public static function criar(array $aws, array $extra = []): \Aws\S3\S3Client
    {
        return new \Aws\S3\S3Client(self::opcoes($aws, $extra));
    }

    /** Nome do provedor para telas e logs. */
    public static function provedor(array $aws): string
    {
        $endpoint = strtolower((string) ($aws['endpoint'] ?? ''));
        if ($endpoint === '') {
            return 'AWS S3';
        }
        return str_contains($endpoint, 'oraclecloud.com') ? 'Oracle Object Storage' : 'S3 compatível';
    }

    private static function booleano(mixed $valor, bool $padrao): bool
    {
        if ($valor === null || $valor === '') {
            return $padrao;
        }
        if (is_bool($valor)) {
            return $valor;
        }
        return in_array(strtolower(trim((string) $valor)), ['1', 'true', 'sim', 'yes', 'on'], true);
    }
}
