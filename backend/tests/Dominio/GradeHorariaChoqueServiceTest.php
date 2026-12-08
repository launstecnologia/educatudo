<?php

use App\Dominio\Escola\Services\GradeHorariaChoqueService;
use PHPUnit\Framework\TestCase;

/**
 * Casos do ITEM 1 — choque × ano letivo (a–d).
 */
final class GradeHorariaChoqueServiceTest extends TestCase
{
    private array $mapaAnos = [
        17 => ['id' => 17, 'ano' => 2019, 'data_inicio' => '2019-02-04', 'data_fim' => '2019-12-13'],
        16 => ['id' => 16, 'ano' => 2020, 'data_inicio' => '2020-02-03', 'data_fim' => '2020-12-18'],
        14 => ['id' => 14, 'ano' => 2026, 'data_inicio' => '2026-02-02', 'data_fim' => '2026-12-18'],
    ];

    /** a) professor em 2019 × mesmo horário em 2020 → sem choque */
    public function testProfessor2019NaoChocaCom2020(): void
    {
        $aula2019 = $this->aula(144, 146, 2019, 17, '13:00', '13:50', '1ª Série A');
        $aula2020 = $this->aula(142, 146, 2020, 16, '13:00', '13:50', '1ª Série A');

        $this->assertFalse(
            GradeHorariaChoqueService::aulasConflitam($aula2019, $aula2020, $this->mapaAnos)
        );
    }

    /** b) professor em duas turmas de 2019 no mesmo horário → com choque */
    public function testProfessorDuasTurmasMesmoAnoChoca(): void
    {
        $t144 = $this->aula(144, 146, 2019, 17, '13:00', '13:50', '1ª Série A');
        $t145 = $this->aula(145, 146, 2019, 17, '13:00', '13:50', '2ª Série A');

        $this->assertTrue(
            GradeHorariaChoqueService::aulasConflitam($t145, $t144, $this->mapaAnos)
        );
        $msg = GradeHorariaChoqueService::formatarMensagemProfessor(
            'Hugo Sampaio Dias',
            '1ª Série A',
            2019
        );
        $this->assertSame(
            'Hugo Sampaio Dias já tem aula neste horário em 1ª Série A · 2019.',
            $msg
        );
    }

    /** c) turma 144 com duas aulas no mesmo horário → com choque */
    public function testMesmaTurmaMesmoHorarioChoca(): void
    {
        $a = $this->aula(144, 146, 2019, 17, '13:00', '13:50', '1ª Série A');
        $b = $this->aula(144, 150, 2019, 17, '13:00', '13:50', '1ª Série A');

        $this->assertTrue(
            GradeHorariaChoqueService::aulasConflitam($b, $a, $this->mapaAnos)
        );
    }

    /** d) preview (imagem/Excel): 2020 existente não bloqueia item 2019; mesma lista 2019 bloqueia */
    public function testPreviewImportacaoRespeitaAnoELista(): void
    {
        $svc = new GradeHorariaChoqueService();
        $existentes = [
            $this->aula(142, 146, 2020, 16, '13:00', '13:50', '1ª Série A') + [
                'professor_nome' => 'Hugo Sampaio Dias',
            ],
        ];
        $mapaTurmas = [
            144 => ['id' => 144, 'nome' => '1ª Série A', 'ano_letivo' => 2019, 'ano_letivo_id' => 17],
            145 => ['id' => 145, 'nome' => '2ª Série A', 'ano_letivo' => 2019, 'ano_letivo_id' => 17],
            142 => ['id' => 142, 'nome' => '1ª Série A', 'ano_letivo' => 2020, 'ano_letivo_id' => 16],
        ];

        $itens = [
            [
                'dia_semana' => 1,
                'horario_de' => '13:00',
                'horario_ate' => '13:50',
                'turma_id' => 144,
                'professor_id' => 146,
                'turma_nome' => '1ª Série A',
                'professor_nome' => 'Hugo Sampaio Dias',
                'pode_inserir' => true,
                'motivo' => '',
            ],
            [
                'dia_semana' => 1,
                'horario_de' => '13:00',
                'horario_ate' => '13:50',
                'turma_id' => 145,
                'professor_id' => 146,
                'turma_nome' => '2ª Série A',
                'professor_nome' => 'Hugo Sampaio Dias',
                'pode_inserir' => true,
                'motivo' => '',
            ],
        ];

        $out = $svc->marcarChoquesPreview($itens, $existentes, $this->mapaAnos, $mapaTurmas);

        $this->assertTrue($out[0]['pode_inserir'], '2019 × 2020 não deve marcar choque');
        $this->assertFalse($out[1]['pode_inserir'], 'duas turmas 2019 no mesmo slot devem chocar');
        $this->assertStringContainsString('1ª Série A · 2019', (string) $out[1]['motivo']);
    }

    public function testIntervalosAdjacentesNaoChocam(): void
    {
        $this->assertFalse(
            GradeHorariaChoqueService::intervalosHorarioSobrepostos('13:00', '13:50', '13:50', '14:40')
        );
        $this->assertTrue(
            GradeHorariaChoqueService::intervalosHorarioSobrepostos('13:00', '13:50', '13:40', '14:30')
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function aula(
        int $turmaId,
        int $professorId,
        int $ano,
        int $anoId,
        string $de,
        string $ate,
        string $nome
    ): array {
        return [
            'dia_semana' => 1,
            'horario_de' => $de,
            'horario_ate' => $ate,
            'turma_id' => $turmaId,
            'professor_id' => $professorId,
            'turma_nome' => $nome,
            'ano_letivo' => $ano,
            'ano_letivo_id' => $anoId,
        ];
    }
}
