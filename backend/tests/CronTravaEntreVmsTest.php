<?php

use App\Core\PapelDaVm;
use App\Infra\Services\CronJobService;
use PHPUnit\Framework\TestCase;

/** Trava dos crons entre VMs (Redis) e papel da VM (site/worker). */
class CronTravaEntreVmsTest extends TestCase
{
    private string $vmA;
    private string $vmB;
    private object $redisFalso;

    protected function setUp(): void
    {
        $base = sys_get_temp_dir() . '/cron-trava-' . bin2hex(random_bytes(4));
        $this->vmA = $base . '/vmA';
        $this->vmB = $base . '/vmB';
        // Redis falso em memória, o mesmo para as duas "VMs".
        $this->redisFalso = new class {
            public array $chaves = [];
            public bool $no_ar = true;
            public function disponivel(): bool { return $this->no_ar; }
            public function gravarSeAusente(string $k, string $d, int $ttl): bool {
                if (isset($this->chaves[$k])) { return false; }
                $this->chaves[$k] = $d; return true;
            }
            public function renovarSeDono(string $k, string $d, int $ttl): bool { return ($this->chaves[$k] ?? null) === $d; }
            public function apagarSeDono(string $k, string $d): bool {
                if (($this->chaves[$k] ?? null) !== $d) { return false; }
                unset($this->chaves[$k]); return true;
            }
        };
        CronJobService::definirTravaCompartilhada($this->redisFalso);
    }

    protected function tearDown(): void
    {
        CronJobService::definirPastaDeTravas($this->vmA);
        CronJobService::liberarTrava(901);
        CronJobService::liberarTrava(902);
        CronJobService::definirTravaCompartilhada(null);
        CronJobService::definirPastaDeTravas(null);
        putenv('PAPEL_VM');
        PapelDaVm::redefinir();
    }

    /** Simula o mesmo job disparado pelo cron de outra VM (outro processo, outro disco). */
    private function naOutraVm(callable $f)
    {
        $travas = new ReflectionProperty(CronJobService::class, 'travas');
        $donos = new ReflectionProperty(CronJobService::class, 'donos');
        $guardadoT = $travas->getValue();
        $guardadoD = $donos->getValue();
        $travas->setValue(null, []);
        $donos->setValue(null, []);
        CronJobService::definirPastaDeTravas($this->vmB);
        try {
            return $f();
        } finally {
            $travas->setValue(null, $guardadoT);
            $donos->setValue(null, $guardadoD);
            CronJobService::definirPastaDeTravas($this->vmA);
        }
    }

    public function testMesmoCronNaoRodaEmDuasVmsAoMesmoTempo(): void
    {
        CronJobService::definirPastaDeTravas($this->vmA);
        $this->assertTrue(CronJobService::tentarTrava(901), 'VM A pega a trava');
        $this->assertFalse($this->naOutraVm(fn () => CronJobService::tentarTrava(901)), 'VM B não pode rodar o mesmo cron');
        $this->assertTrue(CronJobService::renovarTrava(901), 'VM A renova enquanto roda');

        CronJobService::liberarTrava(901);
        $this->assertTrue($this->naOutraVm(function () {
            $ok = CronJobService::tentarTrava(901);
            CronJobService::liberarTrava(901);
            return $ok;
        }), 'depois que A termina, B pode rodar');
    }

    public function testCronsDiferentesRodamJuntosEUmaVmNaoSoltaATravaDaOutra(): void
    {
        CronJobService::definirPastaDeTravas($this->vmA);
        $this->assertTrue(CronJobService::tentarTrava(901));
        $this->assertTrue($this->naOutraVm(function () {
            $ok = CronJobService::tentarTrava(902);
            CronJobService::liberarTrava(901); // B não é dona da 901: não pode soltar
            CronJobService::liberarTrava(902);
            return $ok;
        }), 'outro cron roda em paralelo');
        $this->assertFalse($this->naOutraVm(fn () => CronJobService::tentarTrava(901)), 'a trava da 901 continua com A');
    }

    public function testSemRedisValeSoATravaLocal(): void
    {
        $this->redisFalso->no_ar = false;
        CronJobService::definirPastaDeTravas($this->vmA);
        $this->assertTrue(CronJobService::tentarTrava(901));
        $this->assertTrue(CronJobService::tentarTrava(901), 'mesmo processo continua com a trava');
        $this->assertSame([], $this->redisFalso->chaves);
    }

    public function testPapelDaVm(): void
    {
        putenv('PAPEL_VM=site');
        PapelDaVm::redefinir();
        $this->assertTrue(PapelDaVm::eSite());
        $this->assertFalse(PapelDaVm::rodaCronsEFila());

        putenv('PAPEL_VM=worker');
        PapelDaVm::redefinir();
        $this->assertTrue(PapelDaVm::rodaCronsEFila());

        putenv('PAPEL_VM');
        PapelDaVm::redefinir();
        if (PapelDaVm::papel() === '') {
            $this->assertTrue(PapelDaVm::rodaCronsEFila(), 'sem papel: VM única faz tudo, como antes');
        }
    }

    public function testVmDoSiteNaoDisparaFilaNemCrons(): void
    {
        putenv('PAPEL_VM=site');
        PapelDaVm::redefinir();
        $this->assertFalse(\App\Infra\Services\AIJobService::tentarDispararWorker());

        // Varredura: os pontos de entrada de cron e fila consultam o papel da VM.
        $base = dirname(__DIR__);
        foreach (['cron/executar_agendados.php', 'cron/master_dashboard_kpis.php'] as $arq) {
            $this->assertStringContainsString('PapelDaVm::rodaCronsEFila()', (string) file_get_contents("$base/$arq"), $arq);
        }
        $ia = (string) file_get_contents("$base/app/Infra/Services/AIJobService.php");
        $this->assertSame(2, substr_count($ia, 'PapelDaVm::eSite()'), 'tentarDispararWorker e tryProcessImmediately');
    }
}
