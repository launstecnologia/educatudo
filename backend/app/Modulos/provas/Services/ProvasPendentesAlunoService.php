<?php

namespace App\Modulos\Provas\Services;

/**
 * Provas online que o aluno ainda pode fazer agora.
 * Somente leitura: o id do aluno vem da sessão, nunca do request.
 */

use App\Core\AlunoTurmaHelper;
use App\Core\Database;
use App\Core\LayoutHelper;
use App\Modulos\Provas\Models\Exam;
use App\Modulos\Provas\Models\ExamBlock;

class ProvasPendentesAlunoService
{
    private const CACHE_SEGUNDOS = 45;

    /** @var mixed */
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * @return list<array{titulo:string, detalhe:string, url:string, acao:string}>
     */
    public function listarParaFazer(int $alunoId): array
    {
        if ($alunoId <= 0 || !LayoutHelper::isModuleEnabled('aluno_provas')) {
            return [];
        }

        $cache = $_SESSION['provas_pendentes_aluno'] ?? null;
        if (
            is_array($cache)
            && (int) ($cache['aluno_id'] ?? 0) === $alunoId
            && (int) ($cache['expira'] ?? 0) >= time()
            && is_array($cache['itens'] ?? null)
        ) {
            return $cache['itens'];
        }

        try {
            $itens = $this->montar($alunoId);
        } catch (\Throwable $e) {
            error_log('ProvasPendentesAlunoService: ' . $e->getMessage());
            $itens = [];
        }

        $_SESSION['provas_pendentes_aluno'] = [
            'aluno_id' => $alunoId,
            'expira' => time() + self::CACHE_SEGUNDOS,
            'itens' => $itens,
        ];

        return $itens;
    }

    /**
     * @return list<array{titulo:string, detalhe:string, url:string, acao:string}>
     */
    private function montar(int $alunoId): array
    {
        $itens = [];
        foreach ($this->blocosParaFazer($alunoId) as $bloco) {
            $itens[] = $bloco;
        }
        foreach ($this->provasAvulsasParaFazer($alunoId) as $prova) {
            $itens[] = $prova;
        }

        return $itens;
    }

    /**
     * @return list<array{titulo:string, detalhe:string, url:string, acao:string}>
     */
    private function blocosParaFazer(int $alunoId): array
    {
        $turmaIds = AlunoTurmaHelper::getTurmaIds($this->db, $alunoId);
        $params = ['aluno_id' => $alunoId];
        $agora = date('Y-m-d H:i:s');
        $params['agora_ini'] = $agora;
        $params['agora_fim'] = $agora;

        $blocoModel = new ExamBlock();
        $filtroFormato = '';
        if ($blocoModel->columnExistsOnBloco('formato_evento')) {
            $filtroFormato = " AND (pb.formato_evento IS NULL OR pb.formato_evento = '' OR pb.formato_evento = 'online_questoes') ";
        }
        $filtroVisivel = '';
        if ($blocoModel->columnExistsOnBloco('visivel_no_portal_aluno')) {
            $filtroVisivel = ' AND pb.visivel_no_portal_aluno = 1 ';
        }

        $filtroTurmaBloco = $this->filtroTurmaBloco($turmaIds, $params);
        $filtroTurmaProva = $this->filtroTurmaProva($turmaIds, $params);

        $sql = "SELECT pb.id, pb.titulo, pb.data_prova, pb.hora_inicio, pb.hora_fim,
                       COUNT(DISTINCT p.id) AS total_provas,
                       COUNT(DISTINCT CASE WHEN pr.status = 'finalizado' THEN p.id END) AS finalizadas,
                       COUNT(DISTINCT CASE WHEN pr.status = 'cancelada' THEN p.id END) AS canceladas,
                       COUNT(DISTINCT CASE WHEN pr.status = 'iniciado' THEN p.id END) AS iniciadas
                FROM provas_blocos pb
                INNER JOIN provas_blocos_vinculo pbv ON pbv.bloco_id = pb.id
                INNER JOIN provas p ON p.id = pbv.prova_id AND p.deleted_at IS NULL
                LEFT JOIN provas_realizacoes pr ON pr.prova_id = p.id AND pr.aluno_id = :aluno_id
                WHERE pb.deleted_at IS NULL
                  AND pb.ativo = 1
                  {$filtroFormato}
                  {$filtroVisivel}
                  AND CONCAT(pb.data_prova, ' ', COALESCE(NULLIF(pb.hora_inicio, ''), '00:00:00')) <= :agora_ini
                  AND CONCAT(pb.data_prova, ' ', COALESCE(NULLIF(pb.hora_fim, ''), '23:59:59')) >= :agora_fim
                  AND {$filtroTurmaBloco}
                  AND p.ativo = 1
                  AND {$filtroTurmaProva}
                GROUP BY pb.id, pb.titulo, pb.data_prova, pb.hora_inicio, pb.hora_fim
                HAVING total_provas > 0
                   AND canceladas = 0
                   AND finalizadas < total_provas
                ORDER BY pb.data_prova ASC, pb.hora_inicio ASC";

        $rows = $this->db->fetchAll($sql, $params) ?: [];
        $itens = [];
        foreach ($rows as $bloco) {
            $titulo = trim((string) ($bloco['titulo'] ?? ''));
            if ($titulo === '') {
                $titulo = 'Prova online';
            }
            $data = '';
            if (!empty($bloco['data_prova'])) {
                $ts = strtotime((string) $bloco['data_prova']);
                $data = $ts ? date('d/m/Y', $ts) : '';
            }
            $horaIni = substr((string) ($bloco['hora_inicio'] ?? ''), 0, 5);
            $horaFim = substr((string) ($bloco['hora_fim'] ?? ''), 0, 5);
            $horario = ($horaIni !== '' && $horaFim !== '') ? $horaIni . '–' . $horaFim : '';
            $qtd = (int) ($bloco['total_provas'] ?? 0);
            $partes = array_values(array_filter([$data, $horario]));
            if ($qtd > 1) {
                $partes[] = $qtd . ' provas';
            }
            $itens[] = [
                'titulo' => $titulo,
                'detalhe' => implode(' · ', $partes),
                'url' => '/aluno/provas',
                'acao' => ((int) ($bloco['iniciadas'] ?? 0)) > 0 ? 'Continuar' : 'Fazer prova',
            ];
        }

        return $itens;
    }

    /**
     * @return list<array{titulo:string, detalhe:string, url:string, acao:string}>
     */
    private function provasAvulsasParaFazer(int $alunoId): array
    {
        $provas = (new Exam())->findByAluno($alunoId) ?: [];
        if ($provas === []) {
            return [];
        }

        $ids = [];
        foreach ($provas as $prova) {
            $id = (int) ($prova['id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $emBloco = $this->idsEmBloco(array_values($ids));

        $itens = [];
        foreach ($provas as $prova) {
            $id = (int) ($prova['id'] ?? 0);
            if ($id <= 0 || isset($emBloco[$id])) {
                continue;
            }
            $status = (string) ($prova['realizacao_status'] ?? '');
            if ($status === 'finalizado' || $status === 'cancelada') {
                continue;
            }
            $titulo = trim((string) ($prova['titulo'] ?? ''));
            if ($titulo === '') {
                $titulo = 'Prova online';
            }
            $materia = trim((string) ($prova['materia_nome'] ?? ''));
            $ate = '';
            if (!empty($prova['data_fim'])) {
                $ts = strtotime((string) $prova['data_fim']);
                $ate = $ts ? 'até ' . date('d/m/Y H:i', $ts) : '';
            }
            $detalhe = implode(' · ', array_values(array_filter([$materia, $ate])));
            $itens[] = [
                'titulo' => $titulo,
                'detalhe' => $detalhe,
                'url' => '/aluno/provas',
                'acao' => $status === 'iniciado' ? 'Continuar' : 'Fazer prova',
            ];
        }

        return $itens;
    }

    /**
     * @param list<int> $provaIds
     * @return array<int, true>
     */
    private function idsEmBloco(array $provaIds): array
    {
        if ($provaIds === []) {
            return [];
        }
        $params = [];
        $marcas = [];
        foreach ($provaIds as $i => $id) {
            $chave = 'pid' . $i;
            $marcas[] = ':' . $chave;
            $params[$chave] = (int) $id;
        }
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT pbp.prova_id AS id
             FROM provas_blocos_vinculo pbp
             INNER JOIN provas_blocos pb ON pb.id = pbp.bloco_id AND pb.deleted_at IS NULL
             WHERE pbp.prova_id IN (' . implode(', ', $marcas) . ')',
            $params
        ) ?: [];
        $mapa = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $mapa[$id] = true;
            }
        }

        return $mapa;
    }

    /**
     * @param list<int> $turmaIds
     * @param array<string, mixed> $params
     */
    private function filtroTurmaBloco(array $turmaIds, array &$params): string
    {
        $global = '(pb.turma_id IS NULL AND NOT EXISTS (
            SELECT 1 FROM provas_blocos_turmas pbt2 WHERE pbt2.bloco_id = pb.id
        ))';
        if ($turmaIds === []) {
            return $global;
        }
        $inBloco = $this->inNomeado('turma_bloco', $turmaIds, $params);
        $inVinculo = $this->inNomeado('turma_bloco_v', $turmaIds, $params);

        return "(pb.turma_id IN ({$inBloco})
            OR EXISTS (
                SELECT 1 FROM provas_blocos_turmas pbt
                WHERE pbt.bloco_id = pb.id AND pbt.turma_id IN ({$inVinculo})
            )
            OR {$global})";
    }

    /**
     * @param list<int> $turmaIds
     * @param array<string, mixed> $params
     */
    private function filtroTurmaProva(array $turmaIds, array &$params): string
    {
        $global = '(COALESCE(p.turma_id, 0) = 0 AND NOT EXISTS (
            SELECT 1 FROM provas_turmas pty WHERE pty.prova_id = p.id
        ))';
        if ($turmaIds === []) {
            return $global;
        }
        $inProva = $this->inNomeado('turma_prova', $turmaIds, $params);
        $inVinculo = $this->inNomeado('turma_prova_v', $turmaIds, $params);

        return "(p.turma_id IN ({$inProva})
            OR EXISTS (
                SELECT 1 FROM provas_turmas ptx
                WHERE ptx.prova_id = p.id AND ptx.turma_id IN ({$inVinculo})
            )
            OR {$global})";
    }

    /**
     * @param list<int> $ids
     * @param array<string, mixed> $params
     */
    private function inNomeado(string $prefixo, array $ids, array &$params): string
    {
        $marcas = [];
        foreach (array_values($ids) as $i => $id) {
            $chave = $prefixo . '_' . $i;
            $marcas[] = ':' . $chave;
            $params[$chave] = (int) $id;
        }

        return implode(', ', $marcas);
    }
}
