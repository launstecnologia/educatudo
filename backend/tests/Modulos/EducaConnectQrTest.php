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

    public function testMensagemRecebidaUazapi(): void
    {
        $ref = new ReflectionClass(CanalQrTesteService::class);
        $ctor = $ref->getConstructor();
        self::assertNotNull($ctor);
        $canal = $ref->newInstanceWithoutConstructor();
        $ctor->invoke(
            $canal,
            12,
            'instancia01',
            'token-instancia',
            'https://api.uazapi.example',
            str_repeat('a', 32)
        );

        $evento = [
            'EventType' => 'messages',
            'owner' => '5511999999999',
            'token' => 'token-instancia',
            'BaseUrl' => 'https://api.uazapi.example',
            'instanceName' => 'Atendimento',
            'message' => [
                'id' => '5511999999999:MSG1',
                'messageid' => 'MSG1',
                'chatid' => '5511888888888@s.whatsapp.net',
                'sender' => '5511888888888@s.whatsapp.net',
                'fromMe' => false,
                'isGroup' => false,
                'messageType' => 'Conversation',
                'text' => 'Olá escola',
                'messageTimestamp' => time() * 1000,
            ],
        ];
        $recebida = $canal->mensagemRecebida($evento);
        self::assertSame('Olá escola', $recebida['text']['body']);
        self::assertSame('5511888888888', $recebida['from']);
        self::assertSame('qr:instancia01', $canal->identificador());
        self::assertTrue($canal->autorizarWebhook(str_repeat('a', 32), null));
        self::assertTrue($canal->autorizarWebhook(null, null, null, 'token-instancia'));
        self::assertFalse($canal->autorizarWebhook('errado', null));
        $evento['message']['fromMe'] = true;
        self::assertNull($canal->mensagemRecebida($evento));
    }
}
