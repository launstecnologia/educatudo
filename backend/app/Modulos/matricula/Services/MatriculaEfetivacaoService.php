<?php

namespace App\Modulos\Matricula\Services;

use App\Core\Database;
use App\Modulos\Matricula\Models\MatriculaInteracao;
use App\Modulos\Matricula\Models\MatriculaProcesso;

/**
 * Handoff da esteira: contrato_assinado → matricula_efetivada.
 * Cria/atualiza aluno, vincula responsável e cria `matricula` ativa. Idempotente.
 */
class MatriculaEfetivacaoService
{
    private $db;
    private MatriculaProcesso $processos;
    private MatriculaProcessoService $processoService;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->processoService = new MatriculaProcessoService($this->db);
        $this->processos = $this->processoService->getModel();
    }

    /**
     * @return array{ok:bool,mensagem:string,aluno_id:int,matricula_id:?int,criado_aluno:bool,ja_efetivada:bool}
     */
    public function efetivar(int $processoId, ?array $user): array
    {
        $proc = $this->processos->findById($processoId);
        if (!$proc) {
            throw new \InvalidArgumentException('Processo não encontrado.');
        }
        if ($this->jaEfetivado($proc)) {
            return $this->respostaJaEfetivada($proc);
        }
        MatriculaEsteiraEstados::exigirTransicao($proc, MatriculaEsteiraEstados::MATRICULA_EFETIVADA);

        $faltando = $this->processoService->camposFaltandoParaEfetivar($proc);
        if ($faltando !== []) {
            throw new \InvalidArgumentException('Complete o cadastro antes de efetivar. Faltando: ' . implode('; ', $faltando) . '.');
        }

        $this->db->beginTransaction();
        try {
            $travado = $this->db->fetch(
                'SELECT id, status, matricula_id FROM matricula_processos WHERE id = :id FOR UPDATE',
                ['id' => $processoId]
            );
            if (($travado['status'] ?? '') === MatriculaEsteiraEstados::MATRICULA_EFETIVADA) {
                $this->db->commit();
                return $this->respostaJaEfetivada($this->processos->findById($processoId) ?? $proc);
            }
            if (($travado['status'] ?? '') !== MatriculaEsteiraEstados::CONTRATO_ASSINADO) {
                throw new \InvalidArgumentException('O processo mudou de etapa. Atualize a página.');
            }

            $r = $this->processoService->vincularAlunoDoProcessoNaTurma($proc);
            $this->processos->update($processoId, [
                'aluno_id' => $r['aluno_id'],
                'matricula_id' => $r['matricula_id'],
                'efetivado_em' => date('Y-m-d H:i:s'),
            ]);
            $this->processos->transicionarSeStatus(
                $processoId,
                MatriculaEsteiraEstados::CONTRATO_ASSINADO,
                MatriculaEsteiraEstados::MATRICULA_EFETIVADA,
                $user,
                'matricula_efetivada'
            );
            (new MatriculaInteracao($this->db))->create(
                $processoId,
                'sistema',
                'Matrícula efetivada. Aluno #' . $r['aluno_id'] . ($r['criado_aluno'] ? ' (cadastro novo)' : '') . '.',
                isset($user['id']) ? (int) $user['id'] : null,
                $user['nome'] ?? null
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        try {
            (new \App\Modulos\VidaEscolar\Services\ProntuarioVidaEscolarService())->reconhecerEntregasExternas($r['aluno_id']);
        } catch (\Throwable $e) {
            error_log('[MatriculaEfetivacao] checklist vida escolar: ' . $e->getMessage());
        }

        return [
            'ok' => true,
            'mensagem' => ($r['criado_aluno'] ? 'Aluno cadastrado e matriculado.' : 'Matrícula efetivada.')
                . ' Ficha: /admin/students/' . $r['aluno_id'],
            'aluno_id' => $r['aluno_id'],
            'matricula_id' => $r['matricula_id'],
            'criado_aluno' => $r['criado_aluno'],
            'ja_efetivada' => false,
        ];
    }

    private function jaEfetivado(array $proc): bool
    {
        return ($proc['status'] ?? '') === MatriculaEsteiraEstados::MATRICULA_EFETIVADA
            && (int) ($proc['aluno_id'] ?? 0) > 0;
    }

    private function respostaJaEfetivada(array $proc): array
    {
        $alunoId = (int) ($proc['aluno_id'] ?? 0);
        return [
            'ok' => true,
            'mensagem' => 'Matrícula já efetivada. Ficha: /admin/students/' . $alunoId,
            'aluno_id' => $alunoId,
            'matricula_id' => isset($proc['matricula_id']) ? (int) $proc['matricula_id'] : null,
            'criado_aluno' => false,
            'ja_efetivada' => true,
        ];
    }
}

if (!class_exists('MatriculaEfetivacaoService', false) && class_exists(__NAMESPACE__ . '\\MatriculaEfetivacaoService', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaEfetivacaoService', 'MatriculaEfetivacaoService');
}
