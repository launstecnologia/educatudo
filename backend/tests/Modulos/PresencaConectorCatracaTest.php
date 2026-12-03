<?php

use App\Modulos\Presenca\Services\PresencaCadastroCatracaService;
use App\Modulos\Presenca\Services\PresencaConectorGenerico;
use PHPUnit\Framework\TestCase;

class PresencaConectorCatracaTest extends TestCase
{
    public function testLoteDaInfokingsViraEntradaESaidaNoFusoDaEscola(): void
    {
        $conector = new PresencaConectorGenerico();
        $corpo = [
            [
                'id_evento' => 'ik-625324',
                'codigo_aluno' => '000123',
                'operacao' => 'ENTRADA',
                'data_hora' => '2026-11-30T07:12:45-03:00',
                'local' => 'Portaria principal',
                'forma' => 'facial',
            ],
            [
                'id_evento' => 'ik-625325',
                'codigo_aluno' => '20250123',
                'operacao' => 'SAIDA',
                'data_hora' => '2026-11-30T12:00:00Z',
            ],
        ];

        $this->assertTrue($conector->payloadEhLote($corpo));
        $eventos = $conector->eventosDoPayload($corpo);
        $entrada = $conector->normalizar($eventos[0]);
        $saida = $conector->normalizar($eventos[1]);

        $this->assertSame('ik-625324', $entrada['id_externo']);
        $this->assertSame('entrada', $entrada['tipo']);
        $this->assertSame('2026-11-30 07:12:45', $entrada['ocorrido_em']);
        $this->assertSame('000123', $entrada['identificador']);
        $this->assertSame('facial', $entrada['tipo_identificador']);
        $this->assertSame('saida', $saida['tipo']);
        $this->assertSame('2026-11-30 09:00:00', $saida['ocorrido_em']);
    }

    public function testEnvelopeEObjetoUnicoLegado(): void
    {
        $conector = new PresencaConectorGenerico();
        $envelope = [
            'passagens' => [
                ['id_externo' => 'evt-1', 'tipo' => 'entrada', 'ra' => '10', 'ocorrido_em' => '2026-11-30 08:00:00'],
            ],
        ];
        $this->assertTrue($conector->payloadEhLote($envelope));
        $this->assertCount(1, $conector->eventosDoPayload($envelope));

        $unico = ['id_externo' => 'evt-2', 'tipo' => 'saida', 'codigo_aluno' => '55'];
        $this->assertFalse($conector->payloadEhLote($unico));
        $normal = $conector->normalizar($unico);
        $this->assertSame('evt-2', $normal['id_externo']);
        $this->assertSame('saida', $normal['tipo']);
        $this->assertSame('55', $normal['identificador']);
    }

    public function testOperacaoInvalidaRecusaOEvento(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PresencaConectorGenerico())->normalizar([
            'id_evento' => 'ik-1',
            'operacao' => 'LIBERADO',
            'codigo_aluno' => '1',
        ]);
    }

    public function testFiltroDeDataAceitaIsoERecusaTexto(): void
    {
        $servico = new PresencaCadastroCatracaService($this->bancoVazio());
        $this->assertSame(
            '2026-11-01 00:00:00',
            $servico->interpretarData('2026-11-01T00:00:00-03:00')
        );
        $this->assertNull($servico->interpretarData(''));
        $this->expectException(InvalidArgumentException::class);
        $servico->interpretarData('ontem');
    }

    private function bancoVazio(): \App\Core\Database
    {
        return new class extends \App\Core\Database {
            public function __construct()
            {
            }
        };
    }
}
