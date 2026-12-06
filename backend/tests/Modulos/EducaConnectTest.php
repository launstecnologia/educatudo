<?php

use App\Core\AdminPermissionMatrix;
use App\Core\ControllerLocator;
use App\Core\ModuloRegistry;
use App\Modulos\EducaConnect\Services\IntegracaoMetaService as Meta;
use PHPUnit\Framework\TestCase;

final class EducaConnectTest extends TestCase
{
    public function testModuloDesligadoEPermissoesIndependentes(): void
    {
        self::assertSame('0', ModuloRegistry::featureDefault('educaconnect'));
        $acesso = AdminPermissionMatrix::resolveModuleAndAction('/admin/educaconnect/configuracao', 'GET');
        self::assertSame('educaconnect_configurar', $acesso['module_key']);
        self::assertNotNull(ControllerLocator::resolve('Modulos/educaconnect/AtendimentoController'));
        self::assertNotNull(ControllerLocator::resolve('Modulos/educaconnect/RetornoMetaController'));
    }

    public function testAssinaturaDependeDosBytesOriginais(): void
    {
        $corpo = '{"entry":[]}';
        $assinatura = 'sha256=' . hash_hmac('sha256', $corpo, 'teste');
        self::assertTrue(Meta::validarAssinatura($corpo, $assinatura, 'teste'));
        self::assertFalse(Meta::validarAssinatura($corpo . ' ', $assinatura, 'teste'));
        self::assertFalse(Meta::validarAssinatura($corpo, $assinatura, ''));
    }

    public function testCofreAutenticaConteudo(): void
    {
        $cifra = Meta::cifrar('valor fictício');
        self::assertNotSame($cifra, Meta::cifrar('valor fictício'));
        self::assertSame('valor fictício', Meta::decifrar($cifra));
        $this->expectException(RuntimeException::class);
        Meta::decifrar(base64_encode(random_bytes(48)));
    }
}
