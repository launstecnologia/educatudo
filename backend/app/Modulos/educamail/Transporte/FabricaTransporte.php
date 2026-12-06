<?php

namespace App\Modulos\EducaMail\Transporte;

use App\Modulos\EducaMail\Services\ConfiguracaoEscolaService;
use App\Modulos\EducaMail\Services\ConfiguracaoMasterService;
use App\Modulos\EducaMail\Services\EducaMailService;
use InvalidArgumentException;

/** Escolhe o transporte pela modalidade da escola e pelo modo de envio do Master. */
final class FabricaTransporte
{
    private static ?TransporteEmail $substituto = null;

    /** Só para testes automatizados. */
    public static function definirParaTeste(?TransporteEmail $t): void
    {
        self::$substituto = $t;
    }

    public static function simuladoHabilitado(): bool
    {
        $valor = function_exists('env') ? (string) env('EDUCAMAIL_TRANSPORTE_SIMULADO', '') : (string) getenv('EDUCAMAIL_TRANSPORTE_SIMULADO');
        $ambiente = function_exists('env') ? (string) env('APP_ENV', '') : (string) getenv('APP_ENV');
        return $valor === '1' && $ambiente !== 'production' && !(defined('ENVIRONMENT') && ENVIRONMENT === 'production');
    }

    public static function paraEscola(int $escolaId, array $config, ConfiguracaoMasterService $master, ?ConfiguracaoEscolaService $escola, bool $institucional): TransporteEmail
    {
        if (self::$substituto !== null) {
            return self::$substituto;
        }
        if (self::simuladoHabilitado()) {
            return new TransporteSimulado(EducaMailService::diretorioAnexos() . '/simulado/escola-' . $escolaId);
        }
        if (!$institucional && ($config['modalidade'] ?? '') === 'smtp_proprio') {
            if ($escola === null) {
                throw new InvalidArgumentException('Configuração SMTP da escola indisponível.');
            }
            return $escola->transporteSmtpProprio();
        }
        return self::oci($master);
    }

    public static function oci(ConfiguracaoMasterService $master, int $timeout = 20): TransporteEmail
    {
        if (self::$substituto !== null) {
            return self::$substituto;
        }
        $p = $master->provedor();
        if (($p['modo_envio'] ?? 'https') === 'smtp') {
            $usuario = $master->credencial('oci_smtp_usuario');
            $senha = $master->credencial('oci_smtp_senha');
            if (empty($p['endpoint_smtp']) || $usuario === null || $senha === null) {
                throw new InvalidArgumentException('SMTP OCI sem endpoint ou credenciais.');
            }
            return new TransporteSmtp((string) $p['endpoint_smtp'], (int) $p['smtp_porta'], (string) $p['smtp_seguranca'], $usuario, $senha, 'oci_smtp', null, $timeout);
        }
        return new TransporteOciHttps($master->clienteEnvio($timeout));
    }
}
