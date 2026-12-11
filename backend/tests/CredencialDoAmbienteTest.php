<?php

use App\Infra\Services\CredencialDoAmbiente;
use App\Infra\Services\FirebaseMessagingService;
use PHPUnit\Framework\TestCase;

/**
 * Grupo 7 (duas VMs): chave do JaaS e conta de serviço do Firebase vêm do .env (o mesmo em
 * todas as VMs), com o arquivo antigo só de reserva.
 */
class CredencialDoAmbienteTest extends TestCase
{
    private const VARS = ['T_CRED_CONTEUDO', 'T_CRED_CAMINHO', 'FIREBASE_SERVICE_ACCOUNT_JSON', 'FIREBASE_PROJECT_ID', 'FIREBASE_SERVICE_ACCOUNT_PATH'];
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/cred_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (self::VARS as $v) {
            putenv($v);
            unset($_ENV[$v], $_SERVER[$v]);
        }
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
    }

    private function set(string $v, string $valor): void
    {
        putenv($v . '=' . $valor);
        $_ENV[$v] = $valor;
        $_SERVER[$v] = $valor;
    }

    private function pem(): string
    {
        return "-----BEGIN PRIVATE KEY-----\nMIIEteste\n-----END PRIVATE KEY-----\n";
    }

    private function conta(string $email): string
    {
        return json_encode(['type' => 'service_account', 'client_email' => $email, 'private_key' => $this->pem()]);
    }

    /** (a) JaaS: PEM no .env em base64, com \n escapado, por caminho e pelo arquivo antigo. */
    public function testChavePrivadaPeloAmbienteComArquivoDeReserva(): void
    {
        $valida = [CredencialDoAmbiente::class, 'chavePrivadaPem'];
        $antigo = $this->dir . '/jaas_private_key.pk';
        file_put_contents($antigo, $this->pem());

        $this->assertSame($this->pem(), CredencialDoAmbiente::ler('T_CRED_CONTEUDO', 'T_CRED_CAMINHO', [$antigo], $valida), 'reserva');
        $this->set('T_CRED_CONTEUDO', base64_encode($this->pem()));
        $this->assertSame($this->pem(), CredencialDoAmbiente::ler('T_CRED_CONTEUDO', 'T_CRED_CAMINHO', [], $valida), 'base64');
        $this->set('T_CRED_CONTEUDO', str_replace("\n", '\\n', $this->pem()));
        $this->assertSame($this->pem(), CredencialDoAmbiente::ler('T_CRED_CONTEUDO', 'T_CRED_CAMINHO', [], $valida), '\\n escapado');
        $this->set('T_CRED_CONTEUDO', 'lixo');
        $this->set('T_CRED_CAMINHO', $antigo);
        $this->assertSame($this->pem(), CredencialDoAmbiente::ler('T_CRED_CONTEUDO', 'T_CRED_CAMINHO', [], $valida), 'caminho');
        unlink($antigo);
        $this->assertSame('', CredencialDoAmbiente::ler('T_CRED_CONTEUDO', 'T_CRED_CAMINHO', [], $valida), 'nada');
    }

    /** (b) Firebase: configurado só com o JSON no ambiente (sem arquivo no disco desta VM). */
    public function testFirebaseConfiguradoSoPeloAmbiente(): void
    {
        $this->set('FIREBASE_PROJECT_ID', 'projeto-teste');
        $this->set('FIREBASE_SERVICE_ACCOUNT_PATH', $this->dir . '/nao-existe.json');
        $this->assertFalse((new FirebaseMessagingService())->isConfigured(), 'sem JSON e sem arquivo');
        $this->set('FIREBASE_SERVICE_ACCOUNT_JSON', base64_encode($this->conta('push@teste.iam')));
        $this->assertTrue((new FirebaseMessagingService())->isConfigured(), 'JSON em base64 no ambiente');
        // Conta própria (App Educa) usa a sua variável, não a geral.
        $this->set('T_CRED_CONTEUDO', $this->conta('app@teste.iam'));
        $this->assertTrue((new FirebaseMessagingService('app-educa', '', 'T_CRED_CONTEUDO'))->isConfigured());
        putenv('T_CRED_CONTEUDO'); unset($_ENV['T_CRED_CONTEUDO'], $_SERVER['T_CRED_CONTEUDO']);
        $this->assertFalse((new FirebaseMessagingService('app-educa', '', 'T_CRED_CONTEUDO'))->isConfigured());
    }
}
