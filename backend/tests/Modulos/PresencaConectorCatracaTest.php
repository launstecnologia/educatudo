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

    public function testListaCodigoAlunoUsaMatriculaSemFallbackRa(): void
    {
        $servico = new PresencaCadastroCatracaService($this->bancoListaAlunos());
        $lista = $servico->alunos(
            ['mapeamento_identificador' => 'codigo_aluno'],
            1,
            100,
            null
        );

        $this->assertSame(1, $lista['total']);
        $this->assertCount(1, $lista['alunos']);
        $this->assertSame('20260001', $lista['alunos'][0]['codigo']);
        $this->assertSame('Com matricula', $lista['alunos'][0]['nome']);
        $this->assertSame('ativo', $lista['alunos'][0]['situacao']);
        $this->assertSame('23316', $lista['alunos'][0]['cartao']);
        $this->assertStringNotContainsString('c001', json_encode($lista['alunos'], JSON_UNESCAPED_UNICODE));
    }

    public function testFiltroCodigoAlunoExigeMatriculaSemOuRa(): void
    {
        $servico = new PresencaCadastroCatracaService($this->bancoVazio());
        $ref = new ReflectionClass($servico);
        $metodo = $ref->getMethod('filtroCodigoPreenchido');
        $sql = (string) $metodo->invoke(
            $servico,
            'codigo_aluno',
            ['codigo_aluno' => true, 'ra' => true],
            true
        );
        $this->assertStringContainsString("a.codigo_aluno", $sql);
        $this->assertStringNotContainsString(' OR ', $sql);
    }

    private function bancoVazio(): \App\Core\Database
    {
        return new class extends \App\Core\Database {
            public function __construct()
            {
            }
        };
    }

    private function bancoListaAlunos(): \App\Core\Database
    {
        return new class extends \App\Core\Database {
            public function __construct()
            {
            }

            public function tableExists($table = null): bool
            {
                return $table === 'presenca_identificadores';
            }

            public function fetch($sql = null, $params = [])
            {
                if (is_string($sql) && str_contains($sql, 'COUNT(*)')) {
                    return ['n' => 1];
                }
                return null;
            }

            public function fetchAll($sql = null, $params = [])
            {
                if (isset($params['t'])) {
                    $mapa = [
                        'alunos' => [
                            ['COLUMN_NAME' => 'id'],
                            ['COLUMN_NAME' => 'nome'],
                            ['COLUMN_NAME' => 'ra'],
                            ['COLUMN_NAME' => 'codigo_aluno'],
                            ['COLUMN_NAME' => 'ativo'],
                            ['COLUMN_NAME' => 'status'],
                            ['COLUMN_NAME' => 'data_nasc'],
                            ['COLUMN_NAME' => 'turma_id'],
                        ],
                        'turmas' => [
                            ['COLUMN_NAME' => 'id'],
                            ['COLUMN_NAME' => 'nome'],
                            ['COLUMN_NAME' => 'turno'],
                            ['COLUMN_NAME' => 'ano_letivo'],
                            ['COLUMN_NAME' => 'ativo'],
                        ],
                    ];
                    return $mapa[$params['t']] ?? [];
                }
                if (is_string($sql) && str_contains($sql, 'FROM alunos a')) {
                    return [
                        [
                            'id' => 1,
                            'nome' => 'Sem matricula',
                            'ra' => 'c001',
                            'codigo_aluno' => '',
                            'ativo' => 1,
                            'status' => 'ACTIVE',
                            'data_nasc' => null,
                            'turma_id' => null,
                            'turma_nome' => null,
                            'turma_turno' => null,
                            'ano_letivo' => null,
                            'cartao' => null,
                        ],
                        [
                            'id' => 2,
                            'nome' => 'Com matricula',
                            'ra' => 'c002',
                            'codigo_aluno' => '20260001',
                            'ativo' => 1,
                            'status' => 'ACTIVE',
                            'data_nasc' => '2015-01-01',
                            'turma_id' => 15,
                            'turma_nome' => '5º ano A',
                            'turma_turno' => 'manha',
                            'ano_letivo' => '2026',
                            'cartao' => '23.316',
                        ],
                    ];
                }
                return [];
            }
        };
    }
}
