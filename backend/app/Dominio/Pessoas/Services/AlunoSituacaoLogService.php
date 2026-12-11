<?php

namespace App\Dominio\Pessoas\Services;

/**
 * Registra e lista mudanças de situação do aluno (inativo, transferido, reativação).
 */
class AlunoSituacaoLogService
{
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?: \App\Core\Database::getInstance();
    }

    /**
     * Grava em alunos_historico_status. A inserção falha de forma visível;
     * a trilha de auditoria é best-effort.
     */
    public function registrar(
        int $alunoId,
        string $statusAnterior,
        string $statusNovo,
        string $motivo,
        string $observacao,
        int $usuarioId = 0,
        ?\PDO $pdo = null,
        ?string $ip = null
    ): void {
        if ($alunoId <= 0) {
            return;
        }

        $statusAnterior = $this->limitar(strtoupper(trim($statusAnterior)), 20);
        $statusNovo = $this->limitar(strtoupper(trim($statusNovo)), 20);
        $motivo = $this->limitar(strtoupper(trim($motivo)), 30);
        $observacao = trim($observacao);
        if ($statusAnterior === '' || $statusNovo === '' || $motivo === '') {
            return;
        }
        if ($observacao === '') {
            $observacao = 'Sem observação.';
        }
        if ($statusAnterior === $statusNovo && $statusNovo !== 'TRANSFERIDO') {
            return;
        }

        $ip = $this->limitar($ip ?? $this->ipAtual(), 45);
        if ($ip === '') {
            $ip = 'desconhecido';
        }

        if (!$this->tabelaExiste($pdo)) {
            return;
        }

        $params = [
            'student_id' => $alunoId,
            'old_status' => $statusAnterior,
            'new_status' => $statusNovo,
            'reason' => $motivo,
            'observation' => $observacao,
            'changed_by' => $usuarioId > 0 ? $usuarioId : 0,
            'ip' => $ip,
        ];
        $sql = "INSERT INTO alunos_historico_status
                (student_id, old_status, new_status, reason, observation, changed_by, ip, created_at)
                VALUES (:student_id, :old_status, :new_status, :reason, :observation, :changed_by, :ip, NOW())";

        if ($pdo instanceof \PDO) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
        } else {
            $this->db->insert($sql, $params);
        }

        if ($pdo instanceof \PDO) {
            return;
        }

        try {
            if (class_exists(\App\Core\Logger::class)) {
                \App\Core\Logger::logAudit(
                    $this->acaoAuditoria($statusNovo),
                    '/admin/students/' . $alunoId,
                    [
                        'aluno_id' => $alunoId,
                        'old_status' => $statusAnterior,
                        'new_status' => $statusNovo,
                        'reason' => $motivo,
                        'observation' => $this->limitar($observacao, 240),
                    ],
                    $usuarioId > 0 ? $usuarioId : null,
                    null,
                    $ip
                );
            }
        } catch (\Throwable $e) {
            error_log('AlunoSituacaoLogService auditoria: ' . $e->getMessage());
        }
    }

    /**
     * @return list<array{quando:string,quando_ord:string,titulo:string,detalhe:string,autor:string,tipo:string}>
     */
    public function listar(int $alunoId): array
    {
        if ($alunoId <= 0) {
            return [];
        }

        try {
            $eventos = [];
            $matriculasCobertas = [];

            if ($this->tabelaExiste(null)) {
                $rows = $this->db->fetchAll(
                    "SELECT h.old_status, h.new_status, h.reason, h.observation, h.changed_by, h.ip, h.created_at,
                            u.nome AS autor_nome
                     FROM alunos_historico_status h
                     LEFT JOIN usuarios u ON u.id = h.changed_by AND h.changed_by > 0
                     WHERE h.student_id = :id
                     ORDER BY h.created_at DESC
                     LIMIT 80",
                    ['id' => $alunoId]
                ) ?: [];
                foreach ($rows as $row) {
                    if (preg_match('/Matrícula #(\d+)/u', (string) ($row['observation'] ?? ''), $m)) {
                        $matriculasCobertas[(int) $m[1]] = true;
                    }
                    $eventos[] = $this->eventoHistorico($row);
                }
            }

            $eventos = array_merge($eventos, $this->eventosMatriculaTransferida($alunoId, $matriculasCobertas));
            $eventos = array_merge($eventos, $this->eventosTransferenciaEscolar($alunoId));

            usort($eventos, static function (array $a, array $b): int {
                return strcmp((string) $b['quando_ord'], (string) $a['quando_ord']);
            });

            return $eventos;
        } catch (\Throwable $e) {
            error_log('AlunoSituacaoLogService listar: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * @param array<string,mixed> $row
     * @return array{quando:string,quando_ord:string,titulo:string,detalhe:string,autor:string,tipo:string}
     */
    private function eventoHistorico(array $row): array
    {
        $novo = strtoupper(trim((string) ($row['new_status'] ?? '')));
        $anterior = strtoupper(trim((string) ($row['old_status'] ?? '')));
        $motivo = strtoupper(trim((string) ($row['reason'] ?? '')));
        $quando = trim((string) ($row['created_at'] ?? ''));
        $obs = trim((string) ($row['observation'] ?? ''));

        $titulo = 'Situação alterada';
        $tipo = 'outro';
        if ($novo === 'TRANSFERIDO') {
            $titulo = 'Matrícula transferida';
            $tipo = 'transferido';
        } elseif ($novo === 'INACTIVE') {
            $titulo = 'Aluno inativado';
            $tipo = 'inativo';
        } elseif ($novo === 'ACTIVE') {
            $titulo = 'Aluno reativado';
            $tipo = 'reativado';
        } elseif ($novo === 'GRADUATED') {
            $titulo = 'Aluno concluinte';
            $tipo = 'outro';
        }

        $detalhe = 'De ' . $this->rotuloStatus($anterior) . ' para ' . $this->rotuloStatus($novo)
            . '. Motivo: ' . $this->rotuloMotivo($motivo) . '.';
        if ($obs !== '' && $obs !== 'Sem observação.') {
            $detalhe .= ' ' . $obs;
        }

        return [
            'quando' => $this->formatarQuando($quando),
            'quando_ord' => $this->ordenarQuando($quando),
            'titulo' => $titulo,
            'detalhe' => $detalhe,
            'autor' => $this->autor($row, $motivo),
            'tipo' => $tipo,
        ];
    }

    /**
     * @param array<int,bool> $cobertas
     * @return list<array{quando:string,quando_ord:string,titulo:string,detalhe:string,autor:string,tipo:string}>
     */
    private function eventosMatriculaTransferida(int $alunoId, array $cobertas): array
    {
        if (!$this->tabelaNomeExiste('matricula')) {
            return [];
        }

        try {
            $rows = $this->db->fetchAll(
                "SELECT m.id, m.data_saida, m.updated_at, t.nome AS turma_nome
                 FROM matricula m
                 LEFT JOIN turmas t ON t.id = m.turma_id
                 WHERE m.aluno_id = :id AND m.status = 'transferido'
                 ORDER BY m.id DESC
                 LIMIT 40",
                ['id' => $alunoId]
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }

        $eventos = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0 && isset($cobertas[$id])) {
                continue;
            }
            $turma = trim((string) ($row['turma_nome'] ?? ''));
            $saida = trim((string) ($row['data_saida'] ?? ''));
            $quando = trim((string) ($row['updated_at'] ?? ''));
            if ($quando === '') {
                $quando = $saida;
            }
            $detalhe = $turma !== '' ? 'Turma ' . $turma . '.' : 'Matrícula encerrada como transferida.';
            if ($saida !== '') {
                $detalhe .= ' Saída em ' . $this->formatarQuando($saida) . '.';
            }
            $detalhe .= ' Registro anterior a este histórico: não há quem alterou.';
            $eventos[] = [
                'quando' => $this->formatarQuando($quando),
                'quando_ord' => $this->ordenarQuando($quando),
                'titulo' => 'Matrícula transferida',
                'detalhe' => $detalhe,
                'autor' => 'Não identificado',
                'tipo' => 'transferido',
            ];
        }

        return $eventos;
    }

    /**
     * @return list<array{quando:string,quando_ord:string,titulo:string,detalhe:string,autor:string,tipo:string}>
     */
    private function eventosTransferenciaEscolar(int $alunoId): array
    {
        if (!$this->tabelaNomeExiste('matricula_transferencias')) {
            return [];
        }

        try {
            $rows = $this->db->fetchAll(
                "SELECT tr.protocolo, tr.direcao, tr.escola_nome, tr.motivo, tr.observacao,
                        tr.data_transferencia, tr.created_at, u.nome AS autor_nome
                 FROM matricula_transferencias tr
                 LEFT JOIN usuarios u ON u.id = tr.criado_por AND tr.criado_por > 0
                 WHERE tr.aluno_id = :id
                 ORDER BY tr.id DESC
                 LIMIT 20",
                ['id' => $alunoId]
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }

        $eventos = [];
        foreach ($rows as $row) {
            $direcao = (string) ($row['direcao'] ?? '');
            $titulo = $direcao === 'entrada' ? 'Transferência de entrada' : 'Transferência para outra escola';
            $partes = [];
            $protocolo = trim((string) ($row['protocolo'] ?? ''));
            $escola = trim((string) ($row['escola_nome'] ?? ''));
            $motivo = trim((string) ($row['motivo'] ?? ''));
            $obs = trim((string) ($row['observacao'] ?? ''));
            if ($protocolo !== '') {
                $partes[] = 'Protocolo ' . $protocolo;
            }
            if ($escola !== '') {
                $partes[] = 'Escola ' . $escola;
            }
            if ($motivo !== '') {
                $partes[] = $motivo;
            }
            if ($obs !== '') {
                $partes[] = $obs;
            }
            $quando = trim((string) ($row['created_at'] ?? ''));
            if ($quando === '') {
                $quando = trim((string) ($row['data_transferencia'] ?? ''));
            }
            $autor = trim((string) ($row['autor_nome'] ?? ''));
            $eventos[] = [
                'quando' => $this->formatarQuando($quando),
                'quando_ord' => $this->ordenarQuando($quando),
                'titulo' => $titulo,
                'detalhe' => $partes !== [] ? implode('. ', $partes) . '.' : 'Transferência escolar registrada.',
                'autor' => $autor !== '' ? $autor : 'Não identificado',
                'tipo' => 'transferido',
            ];
        }

        return $eventos;
    }

    /**
     * @param array<string,mixed> $row
     */
    private function autor(array $row, string $motivo): string
    {
        $nome = trim((string) ($row['autor_nome'] ?? ''));
        if ($nome !== '') {
            return $nome;
        }
        if ($motivo === 'LEX' || trim((string) ($row['ip'] ?? '')) === 'lex') {
            return 'Sincronização Lex';
        }
        $id = (int) ($row['changed_by'] ?? 0);
        if ($id > 0) {
            return 'Usuário #' . $id;
        }

        return 'Sistema';
    }

    private function rotuloStatus(string $status): string
    {
        return [
            'ACTIVE' => 'Ativo',
            'INACTIVE' => 'Inativo',
            'GRADUATED' => 'Concluinte',
            'SUSPENDED' => 'Suspenso',
            'PENDING' => 'Pendente',
            'TRANSFERIDO' => 'Transferido',
            'ATIVA' => 'Ativa',
        ][$status] ?? ($status !== '' ? $status : 'não informado');
    }

    private function rotuloMotivo(string $motivo): string
    {
        return [
            'TRANSFERENCIA' => 'Transferência',
            'EVASAO' => 'Evasão',
            'CONCLUSAO' => 'Conclusão',
            'ADMINISTRATIVO' => 'Administrativo',
            'REATIVACAO' => 'Reativação',
            'SEM_MATRICULA_ATIVA' => 'Sem matrícula ativa',
            'REMANEJAMENTO' => 'Remanejamento',
            'DESISTENCIA' => 'Desistência',
            'ABANDONO' => 'Abandono/evasão',
            'CANCELAMENTO' => 'Cancelamento',
            'FALECIMENTO' => 'Falecimento',
            'NAO_COMPARECEU' => 'Não compareceu',
            'ALINHAMENTO_CADASTRO' => 'Alinhamento com o cadastro',
            'SAIDA_SEM_TURMA' => 'Saída da turma',
            'LEX' => 'Sincronização Lex',
        ][$motivo] ?? ($motivo !== '' ? $motivo : 'não informado');
    }

    private function acaoAuditoria(string $statusNovo): string
    {
        if ($statusNovo === 'INACTIVE') {
            return 'student_inactivated';
        }
        if ($statusNovo === 'ACTIVE') {
            return 'student_activated';
        }
        if ($statusNovo === 'TRANSFERIDO') {
            return 'student_transferred';
        }

        return 'student_status_changed';
    }

    private function formatarQuando(string $quando): string
    {
        $quando = trim($quando);
        if ($quando === '') {
            return '';
        }
        $ts = strtotime($quando);
        if ($ts === false) {
            return $quando;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $quando)) {
            return date('d/m/Y', $ts);
        }

        return date('d/m/Y H:i', $ts);
    }

    private function ordenarQuando(string $quando): string
    {
        $quando = trim($quando);
        $ts = $quando !== '' ? strtotime($quando) : false;
        if ($ts === false) {
            return '1970-01-01 00:00:00';
        }

        return date('Y-m-d H:i:s', $ts);
    }

    private function ipAtual(): string
    {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);

            return trim($ips[0]);
        }

        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'desconhecido');
    }

    private function limitar(string $valor, int $max): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($valor, 0, $max);
        }

        return substr($valor, 0, $max);
    }

    private function tabelaExiste(?\PDO $pdo): bool
    {
        static $cache = [];
        $chave = $pdo instanceof \PDO ? ('pdo' . spl_object_id($pdo)) : 'db';
        if (array_key_exists($chave, $cache)) {
            return $cache[$chave];
        }
        try {
            if ($pdo instanceof \PDO) {
                $stmt = $pdo->query("SHOW TABLES LIKE 'alunos_historico_status'");
                $cache[$chave] = $stmt !== false && $stmt->fetch() !== false;
            } else {
                $cache[$chave] = $this->db->fetch("SHOW TABLES LIKE 'alunos_historico_status'") !== false;
            }
        } catch (\Throwable $e) {
            $cache[$chave] = false;
        }

        return $cache[$chave];
    }

    private function tabelaNomeExiste(string $nome): bool
    {
        $nome = preg_replace('/[^a-zA-Z0-9_]/', '', $nome) ?? '';
        if ($nome === '') {
            return false;
        }
        try {
            return $this->db->fetch("SHOW TABLES LIKE '{$nome}'") !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
