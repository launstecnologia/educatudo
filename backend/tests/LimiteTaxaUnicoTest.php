<?php

use App\Infra\Services\LimiteTaxaService;
use App\Modulos\AppEduca\Services\AppEducaLimiteTaxaService;
use PHPUnit\Framework\TestCase;

/**
 * Grupo 6 (duas VMs): todo limite de tentativas usa o limitador único (Redis, com arquivo só
 * como contingência). Antes, login da API, app dos pais e pareamento facial contavam num
 * arquivo do disco de cada VM: com duas VMs o limite dobrava.
 */
class LimiteTaxaUnicoTest extends TestCase
{
    /** (a) login do app dos pais: 5 tentativas na janela, a 6ª é barrada; limpar libera. */
    public function testLimitaELiberaPorChave(): void
    {
        $l = new LimiteTaxaService();
        $chave = 'colag|12345678900|10.0.0.' . random_int(1, 254) . '|' . uniqid();
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($l->consumir('mobile_login', $chave, 5, 300), "tentativa $i");
        }
        $this->assertFalse($l->consumir('mobile_login', $chave, 5, 300));
        // Outra ação ou outra escola com o mesmo CPF não herda o bloqueio.
        $this->assertTrue($l->consumir('facial_pair', $chave, 5, 300));
        $this->assertTrue($l->consumir('mobile_login', 'escola-modelo' . substr($chave, 5), 5, 300));
        $l->limpar('mobile_login', $chave);
        $this->assertTrue($l->consumir('mobile_login', $chave, 5, 300));
        $l->limpar('mobile_login', $chave);
        $l->limpar('facial_pair', $chave);
        $l->limpar('mobile_login', 'escola-modelo' . substr($chave, 5));
    }

    /** (b) App Educa usa o mesmo limitador, com o prefixo antigo (contagens em andamento não zeram). */
    public function testAppEducaEhOMesmoLimitador(): void
    {
        $app = new AppEducaLimiteTaxaService();
        $this->assertInstanceOf(LimiteTaxaService::class, $app);
        $chave = 'login|' . uniqid();
        $this->assertTrue($app->consumir('x', $chave, 1, 60));
        $this->assertFalse($app->consumir('x', $chave, 1, 60));
        // Prefixos diferentes: o limite do App não se mistura com o da API.
        $this->assertTrue((new LimiteTaxaService())->consumir('x', $chave, 1, 60));
        $app->limpar('x', $chave);
        (new LimiteTaxaService())->limpar('x', $chave);
    }

    /** Varredura: nenhum limite de tentativas grava mais seu próprio arquivo no disco da VM. */
    public function testNenhumLimiteProprioEmArquivo(): void
    {
        $raiz = dirname(__DIR__) . '/app';
        $achados = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() !== 'php' || strpos($f->getPathname(), 'LimiteTaxaService.php') !== false) {
                continue;
            }
            $t = (string) file_get_contents($f->getPathname());
            if (preg_match('/educatudo_(api_rate|mobile_login_|facial_pair_)/', $t) === 1) {
                $achados[] = substr($f->getPathname(), strlen($raiz) + 1);
            }
        }
        $this->assertSame([], $achados);
    }
}
