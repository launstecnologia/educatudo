<?php
/**
 * Serviço para governança de status do aluno (LGPD)
 */

namespace App\Dominio\Pessoas\Services;


class StudentStatusService
{
    private $db;

    public function __construct()
    {
        $this->db = \App\Core\Database::getInstance();
    }

    public function inactivate($studentId, array $payload, array $currentUser)
    {
        $this->assertPermission($currentUser);
        // Correção 3 do Item 7: a tela manda só o motivo da saída (tabela de siglas); o reason antigo
        // é derivado dele. Quem ainda chama com reason (movimentação, Lex, conclusão) segue igual.
        $motivoTela = strtolower(trim((string) ($payload['motivo_saida'] ?? '')));
        if ($motivoTela !== '') {
            if (!isset((new SituacaoNaTurma($this->db))->motivos()[$motivoTela])) {
                throw new \Exception('Motivo da saída inválido');
            }
            $payload['reason'] = SituacaoNaTurma::reasonDoMotivo($motivoTela);
        }
        $reason = strtoupper(trim((string)($payload['reason'] ?? '')));
        $observation = trim((string)($payload['observation'] ?? ''));
        $confirm = strtolower(trim((string)($payload['confirm'] ?? '')));
        $confirmText = strtoupper(trim((string)($payload['confirm_text'] ?? '')));

        if ($motivoTela === '' && !in_array($reason, ['TRANSFERENCIA', 'EVASAO', 'CONCLUSAO', 'ADMINISTRATIVO'], true)) {
            throw new \Exception('Informe o motivo da saída');
        }
        if ($observation === '') {
            throw new \Exception('Observação é obrigatória');
        }
        if (!in_array($confirm, ['1', 'true', 'on', 'yes'], true) && $confirmText !== 'CONFIRMAR') {
            throw new \Exception('Confirmação explícita é obrigatória');
        }

        // Item 7: motivo e data real da saída (decisões 12 e 16). Sem motivo, vale o da inativação.
        $saida = self::saidaDoPayload($payload, $reason, date('Y-m-d'));

        if (empty($payload['_skip_reauth'])) {
            $this->verifyReauth($currentUser['id'] ?? null, $payload);
        }

        $student = $this->buscarAluno($studentId, true);
        if (!$student) {
            throw new \Exception('Aluno não encontrado');
        }

        $oldStatus = $this->normalizarStatus($student);
        $newStatus = ($reason === 'CONCLUSAO') ? 'GRADUATED' : 'INACTIVE';
        if ($oldStatus === $newStatus && (int) ($student['ativo'] ?? 0) === 0) {
            throw new \Exception('Aluno já está com o status informado');
        }

        $ip = $this->getIpAddress();

        $transacaoAtiva = $this->iniciarTransacao();
        try {
            $this->atualizarStatusAluno((int) $studentId, $newStatus);
            $this->registrarHistoricoStatus((int) $studentId, $oldStatus, $newStatus, $reason, $observation, (int) ($currentUser['id'] ?? 0), $ip);

            $this->executarOpcional('endStudentSessions', function () use ($studentId) {
                $this->endStudentSessions($studentId);
            });
            $this->executarOpcional('applyLgpdRules', function () use ($studentId, $newStatus) {
                $this->applyLgpdRules($studentId, $newStatus);
            });
            $this->executarOpcional('encerrarMatriculasAtivas', function () use ($studentId, $reason, $currentUser, $saida) {
                $this->encerrarMatriculasAtivas($studentId, $reason, (int) ($currentUser['id'] ?? 0), $saida['motivo'], $saida['data']);
            });
            $this->executarOpcional('aplicarListaChamadaInativacao', function () use ($studentId, $student, $reason) {
                $this->aplicarListaChamadaInativacao($studentId, $student, $reason);
            });

            $this->confirmarTransacao($transacaoAtiva);
        } catch (\Throwable $e) {
            $this->reverterTransacao($transacaoAtiva);
            throw $e;
        }

        return [
            'student_id' => $studentId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus
        ];
    }

    public function activate($studentId, array $payload, array $currentUser)
    {
        $this->assertPermission($currentUser);
        $confirm = strtolower(trim((string) ($payload['confirm'] ?? '')));
        $confirmText = strtoupper(trim((string) ($payload['confirm_text'] ?? '')));
        if (!in_array($confirm, ['1', 'true', 'on', 'yes'], true) && $confirmText !== 'CONFIRMAR') {
            throw new \Exception('Confirmação explícita é obrigatória');
        }

        $student = $this->buscarAluno($studentId, false);
        if (!$student) {
            throw new \Exception('Aluno não encontrado');
        }

        $oldStatus = $this->normalizarStatus($student);
        if ($oldStatus === 'ACTIVE' && (int) $student['ativo'] === 1) {
            throw new \Exception('Aluno já está ativo');
        }

        $ip = $this->getIpAddress();
        $transacaoAtiva = $this->iniciarTransacao();
        try {
            if ($this->colunaStatusExiste()) {
                $this->db->update(
                    "UPDATE alunos SET status = 'ACTIVE', ativo = 1 WHERE id = :id",
                    ['id' => $studentId]
                );
            } else {
                $this->db->update(
                    "UPDATE alunos SET ativo = 1 WHERE id = :id",
                    ['id' => $studentId]
                );
            }

            $this->registrarHistoricoStatus(
                (int) $studentId,
                $oldStatus,
                'ACTIVE',
                'REATIVACAO',
                trim((string) ($payload['observation'] ?? 'Reativação administrativa')),
                (int) ($currentUser['id'] ?? 0),
                $ip
            );

            $this->confirmarTransacao($transacaoAtiva);
            $this->executarOpcional('reporListaChamada', function () use ($studentId) {
                $this->reporListaChamada((int) $studentId);
            });
        } catch (\Throwable $e) {
            $this->reverterTransacao($transacaoAtiva);
            throw $e;
        }

        return [
            'student_id' => $studentId,
            'old_status' => $oldStatus,
            'new_status' => 'ACTIVE'
        ];
    }

    private function iniciarTransacao(): bool
    {
        if (!method_exists($this->db, 'beginTransaction')) {
            return false;
        }
        $this->db->beginTransaction();

        return true;
    }

    private function confirmarTransacao(bool $transacaoAtiva): void
    {
        if (!$transacaoAtiva || !method_exists($this->db, 'commit')) {
            return;
        }
        $this->db->commit();
    }

    private function reverterTransacao(bool $transacaoAtiva): void
    {
        if (!$transacaoAtiva) {
            return;
        }
        if (method_exists($this->db, 'inTransaction') && !$this->db->inTransaction()) {
            return;
        }
        if (method_exists($this->db, 'rollback')) {
            $this->db->rollback();
        } elseif (method_exists($this->db, 'rollBack')) {
            $this->db->rollBack();
        }
    }

    private function buscarAluno(int $studentId, bool $comTurma): ?array
    {
        $cols = ['id', 'nome', 'ativo'];
        if ($this->colunaStatusExiste()) {
            $cols[] = 'status';
        }
        if ($comTurma) {
            $cols[] = 'turma_id';
        }

        return $this->db->fetch(
            'SELECT ' . implode(', ', $cols) . ' FROM alunos WHERE id = :id',
            ['id' => $studentId]
        ) ?: null;
    }

    private function normalizarStatus(array $student): string
    {
        $status = strtoupper(trim((string) ($student['status'] ?? '')));
        if ($status !== '') {
            return $status;
        }

        return (int) ($student['ativo'] ?? 0) === 1 ? 'ACTIVE' : 'INACTIVE';
    }

    private function atualizarStatusAluno(int $studentId, string $newStatus): void
    {
        if ($this->colunaStatusExiste()) {
            $this->db->update(
                "UPDATE alunos SET status = :status, ativo = 0 WHERE id = :id",
                [
                    'status' => $newStatus,
                    'id' => $studentId
                ]
            );

            return;
        }

        $this->db->update(
            "UPDATE alunos SET ativo = 0 WHERE id = :id",
            ['id' => $studentId]
        );
    }

    private function registrarHistoricoStatus(
        int $studentId,
        string $oldStatus,
        string $newStatus,
        string $reason,
        string $observation,
        int $changedBy,
        string $ip
    ): void {
        (new AlunoSituacaoLogService($this->db))->registrar(
            $studentId,
            $oldStatus,
            $newStatus,
            $reason,
            $observation,
            $changedBy,
            null,
            $ip
        );
    }

    private function colunaStatusExiste(): bool
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alunos' AND COLUMN_NAME = 'status'"
        );
        $cache = !empty($row['total']);

        return $cache;
    }

    private function executarOpcional(string $contexto, callable $callback): void
    {
        try {
            $callback();
        } catch (\Exception $e) {
            error_log('StudentStatusService ' . $contexto . ': ' . $e->getMessage());
        }
    }

    /**
     * Motivo e data da saída pedidos na tela (Item 7). A data não pode ser futura; sem data, vale
     * hoje. Conclusão não tem motivo de saída.
     *
     * @param array<string,mixed> $payload
     * @return array{motivo:?string,data:string}
     */
    public static function saidaDoPayload(array $payload, string $reason, string $hoje): array
    {
        $reason = strtoupper(trim($reason));
        $data = trim((string) ($payload['data_saida'] ?? ''));
        if ($data === '') {
            $data = $hoje;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) !== 1 || strtotime($data) === false) {
            throw new \Exception('Data da saída inválida');
        }
        if ($data > $hoje) {
            throw new \Exception('A data da saída não pode ser depois de hoje');
        }
        if ($reason === 'CONCLUSAO') {
            return ['motivo' => null, 'data' => $data];
        }
        $motivo = strtolower(trim((string) ($payload['motivo_saida'] ?? '')));
        if ($motivo === '') {
            $motivo = \App\Dominio\Pessoas\Services\SituacaoNaTurma::MOTIVO_DA_INATIVACAO[$reason] ?? 'transferencia';
        }
        if (!preg_match('/^[a-z_]{2,30}$/', $motivo)) {
            throw new \Exception('Motivo da saída inválido');
        }

        return ['motivo' => $motivo, 'data' => $data];
    }

    private function encerrarMatriculasAtivas($studentId, string $reason, int $usuarioId = 0, ?string $motivoSaida = null, ?string $dataSaida = null): void
    {
        try {
            $hasMatricula = $this->db->fetch("SHOW TABLES LIKE 'matricula'");
            if ($hasMatricula === false) {
                return;
            }
            $status = $reason === 'CONCLUSAO'
                ? \App\Services\MatriculaSchemaHelper::statusEncerramentoManual()
                : 'transferido';
            $ativas = [];
            if ($status === 'transferido') {
                $ativas = $this->db->fetchAll(
                    "SELECT m.id, t.nome AS turma_nome
                     FROM matricula m
                     LEFT JOIN turmas t ON t.id = m.turma_id
                     WHERE m.aluno_id = :aid AND m.status = 'ativa' AND m.data_saida IS NULL",
                    ['aid' => $studentId]
                ) ?: [];
            }
            $dataSaida = $dataSaida ?: date('Y-m-d');
            $temMotivo = $motivoSaida !== null && $this->temColunaMotivo();
            // Item 7: a data real da saída (não o dia do clique) e o motivo, de onde sai a sigla.
            // Saída antes da entrada não existe: fica a data de entrada.
            $this->db->query(
                "UPDATE matricula SET data_saida = GREATEST(:ds, data_entrada), status = :status, updated_at = NOW()"
                . ($temMotivo ? ', motivo_saida = :motivo' : '') . "
                 WHERE aluno_id = :aid AND status = 'ativa'
                   AND data_saida IS NULL",
                ['aid' => $studentId, 'status' => $status, 'ds' => $dataSaida] + ($temMotivo ? ['motivo' => $motivoSaida] : [])
            );
            if ($this->tabelaExiste('alunos_turmas_historico')) {
                $this->db->query(
                    'UPDATE alunos_turmas_historico
                     SET data_fim = :ds
                     WHERE aluno_id = :aid AND data_fim IS NULL',
                    ['aid' => $studentId, 'ds' => $dataSaida]
                );
            }
            if ($status !== 'transferido' || $ativas === []) {
                return;
            }
            $log = new AlunoSituacaoLogService($this->db);
            foreach ($ativas as $row) {
                $matriculaId = (int) ($row['id'] ?? 0);
                $turma = trim((string) ($row['turma_nome'] ?? ''));
                $obs = 'Matrícula #' . $matriculaId;
                if ($turma !== '') {
                    $obs .= ' da turma ' . $turma;
                }
                $obs .= ' marcada como transferida.';
                try {
                    $log->registrar((int) $studentId, 'ATIVA', 'TRANSFERIDO', $reason, $obs, $usuarioId);
                } catch (\Throwable $e) {
                    error_log('StudentStatusService log transferência: ' . $e->getMessage());
                }
            }
        } catch (\Exception $e) {
            error_log('StudentStatusService encerrarMatriculasAtivas: ' . $e->getMessage());
        }
    }

    private function aplicarListaChamadaInativacao($studentId, array $student, string $reason): void
    {
        unset($student, $reason);
        $svc = $this->listaChamada();
        if ($svc === null) {
            return;
        }
        $svc->removerAluno((int) $studentId);
    }

    private function reporListaChamada(int $studentId): void
    {
        $aluno = $this->db->fetch(
            'SELECT turma_id, ativo FROM alunos WHERE id = :id',
            ['id' => $studentId]
        );
        if (!$aluno || (int) ($aluno['ativo'] ?? 0) !== 1) {
            return;
        }
        $turmaId = (int) ($aluno['turma_id'] ?? 0);
        if ($turmaId <= 0) {
            return;
        }
        $svc = $this->listaChamada();
        if ($svc === null) {
            return;
        }
        $anoLetivoId = $svc->resolverAnoLetivoIdParaTurma($turmaId);
        if ($anoLetivoId > 0) {
            $svc->atribuirProximoNumero($studentId, $turmaId, $anoLetivoId);
        }
    }

    private function listaChamada(): ?\App\Services\ListaChamadaService
    {
        $svcPath = __DIR__ . '/ListaChamadaService.php';
        if (!is_file($svcPath)) {
            return null;
        }
        require_once $svcPath;
        $svc = new \App\Services\ListaChamadaService();
        if (!$svc->tabelaExiste()) {
            return null;
        }

        return $svc;
    }

    private function assertPermission(array $user)
    {
        if (!$user || !in_array($user['tipo'] ?? '', ['admin', 'admin_escola'], true)) {
            throw new \Exception('Acesso negado');
        }
        $perfil = $user['perfil_admin'] ?? '';
        if ($perfil === 'financeiro') {
            throw new \Exception('Acesso negado');
        }
        if (!class_exists('\App\Core\AdminSecretariaAccess')) {
            $accessPath = __DIR__ . '/../Core/AdminSecretariaAccess.php';
            if (is_file($accessPath)) {
                require_once $accessPath;
            }
        }
        if (class_exists('\App\Core\AdminSecretariaAccess')
            && $perfil !== ''
            && !in_array($perfil, \App\Core\AdminSecretariaAccess::perfisAdminEscolaGestaoPedagogica(), true)) {
            throw new \Exception('Acesso negado');
        }
    }

    public function verifyReauthForUser($userId, array $payload): void
    {
        $this->verifyReauth($userId, $payload);
    }

    private function verifyReauth($userId, array $payload)
    {
        $password = (string)($payload['password'] ?? '');
        $pin = (string)($payload['pin'] ?? '');

        if ($password === '' && $pin === '') {
            throw new \Exception('Reautenticação obrigatória');
        }

        $admin = $this->db->fetch(
            "SELECT senha_hash FROM usuarios WHERE id = :id",
            ['id' => $userId]
        );
        if (!$admin) {
            throw new \Exception('Usuário administrador não encontrado');
        }

        if ($password !== '') {
            if (!password_verify($password, $admin['senha_hash'])) {
                throw new \Exception('Senha inválida');
            }
            return;
        }

        if ($pin !== '') {
            $hasPinColumn = $this->db->fetch(
                "SELECT COUNT(*) as total
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'usuarios'
                   AND COLUMN_NAME = 'pin_hash'"
            );
            if (empty($hasPinColumn['total'])) {
                throw new \Exception('PIN não configurado para este usuário');
            }
            $adminPin = $this->db->fetch(
                "SELECT pin_hash FROM usuarios WHERE id = :id",
                ['id' => $userId]
            );
            if (!$adminPin || empty($adminPin['pin_hash']) || !password_verify($pin, $adminPin['pin_hash'])) {
                throw new \Exception('PIN inválido');
            }
        }
    }

    private function endStudentSessions($studentId)
    {
        $tabela = $this->db->fetch("SHOW TABLES LIKE 'alunos_sessoes_acesso'");
        if ($tabela === false) {
            return;
        }

        $this->db->query(
            "UPDATE alunos_sessoes_acesso
             SET status = 'expirado',
                 logout_at = NOW(),
                 tempo_uso_segundos = TIMESTAMPDIFF(SECOND, login_at, NOW())
             WHERE aluno_id = :aluno_id AND status = 'ativo'",
            ['aluno_id' => $studentId]
        );
    }

    private function applyLgpdRules($studentId, $newStatus)
    {
        if (!in_array($newStatus, ['INACTIVE', 'GRADUATED'], true)) {
            return;
        }

        if ($this->tabelaExiste('alertas_sensiveis')) {
            $hasAlerts = $this->db->fetch(
                "SELECT id FROM alertas_sensiveis WHERE aluno_id = :aluno_id LIMIT 1",
                ['aluno_id' => $studentId]
            );

            if (!$hasAlerts && $this->tabelaExiste('tudinha_mensagens') && $this->tabelaExiste('tudinha_conversas')) {
                $this->db->update(
                    "UPDATE tudinha_mensagens mc
                     INNER JOIN tudinha_conversas cc ON mc.conversa_id = cc.id
                     SET mc.expires_at = DATE_ADD(NOW(), INTERVAL 5 YEAR),
                         mc.retention_reason = 'educational_and_legal'
                     WHERE cc.aluno_id = :aluno_id
                       AND (mc.expires_at IS NULL OR mc.expires_at < DATE_ADD(NOW(), INTERVAL 5 YEAR))",
                    ['aluno_id' => $studentId]
                );
            }
        }

        if ($this->tabelaExiste('tudinha_analises')) {
            $this->db->update(
                "UPDATE tudinha_analises
                 SET expires_at = DATE_ADD(created_at, INTERVAL 20 YEAR),
                     retention_reason = 'educational_and_legal'
                 WHERE aluno_id = :aluno_id
                   AND expires_at IS NULL",
                ['aluno_id' => $studentId]
            );
        }

        if ($this->tabelaExiste('alertas_sensiveis')) {
            $this->db->update(
                "UPDATE alertas_sensiveis
                 SET expires_at = DATE_ADD(created_at, INTERVAL 20 YEAR),
                     retention_reason = 'educational_and_legal'
                 WHERE aluno_id = :aluno_id
                   AND expires_at IS NULL",
                ['aluno_id' => $studentId]
            );
        }

        if ($this->tabelaExiste('alertas_sensiveis_acoes') && $this->tabelaExiste('alertas_sensiveis')) {
            $this->db->update(
                "UPDATE alertas_sensiveis_acoes a
                 INNER JOIN alertas_sensiveis s ON a.alerta_id = s.id
                 SET a.expires_at = DATE_ADD(a.created_at, INTERVAL 20 YEAR),
                     a.retention_reason = 'educational_and_legal'
                 WHERE s.aluno_id = :aluno_id
                   AND a.expires_at IS NULL",
                ['aluno_id' => $studentId]
            );
        }
    }

    private function tabelaExiste(string $nome): bool
    {
        $nome = preg_replace('/[^a-zA-Z0-9_]/', '', $nome);
        if ($nome === '') {
            return false;
        }

        return $this->db->fetch("SHOW TABLES LIKE '{$nome}'") !== false;
    }

    private function getIpAddress()
    {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return $_SERVER['HTTP_CLIENT_IP'];
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return trim($ips[0]);
        }
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }
    private function temColunaMotivo(): bool
    {
        try {
            $this->db->fetchAll('SELECT motivo_saida FROM matricula LIMIT 1');

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

}

if (!class_exists('StudentStatusService', false) && class_exists(__NAMESPACE__ . '\\StudentStatusService', false)) {
    class_alias(__NAMESPACE__ . '\\StudentStatusService', 'StudentStatusService');

}
