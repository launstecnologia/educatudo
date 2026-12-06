<?php

use App\Modulos\EducaConnect\Services\CanalQrTesteService;
use PHPUnit\Framework\TestCase;

final class EducaConnectQrTest extends TestCase
{
    public function testImagemQrLocalEFormatoInvalido(): void
    {
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aLkcAAAAASUVORK5CYII=';
        self::assertSame($png, CanalQrTesteService::imagemQr(['value' => $png]));
        $this->expectException(RuntimeException::class);
        CanalQrTesteService::imagemQr(['value' => 'https://teste.invalid/imagem']);
    }

    public function testMensagemRecebidaZApi(): void
    {
        $ref = new ReflectionClass(CanalQrTesteService::class);
        $ctor = $ref->getConstructor();
        self::assertNotNull($ctor);
        $canal = $ref->newInstanceWithoutConstructor();
        $ctor->invoke($canal, 12, 'instancia01', 'token', 'pk_live_abc', 'sk_live_abc', str_repeat('a', 32));

        $evento = [
            'type' => 'ReceivedCallback',
            'instanceId' => 'instancia01',
            'fromMe' => false,
            'isGroup' => false,
            'phone' => '5511999999999',
            'messageId' => 'MSG1',
            'momment' => time() * 1000,
            'text' => ['message' => 'Olá escola'],
        ];
        self::assertSame('Olá escola', $canal->mensagemRecebida($evento)['text']['body']);
        self::assertSame('qr:instancia01', $canal->identificador());
        self::assertTrue($canal->autorizarWebhook(str_repeat('a', 32), null));
        self::assertFalse($canal->autorizarWebhook('errado', null));
        $evento['fromMe'] = true;
        self::assertNull($canal->mensagemRecebida($evento));
    }
}
