<?php

namespace App\Modulos\Matricula\Services;

use App\Core\Database;
use App\Modulos\Matricula\Models\MatriculaAprovacao;
use App\Modulos\Matricula\Models\MatriculaInteracao;
use App\Modulos\Matricula\Models\MatriculaProcesso;

/**
 * Aprovação da coordenação antes do termo (desconto, exceção de prazo, vaga extra…).
 */
class MatriculaAprovacaoService
{
    public const MOTIVOS = [
        'desconto' => 'Desconto / bolsa',
        'fora_prazo' => 'Fora do prazo',
        'vaga_extra' => 'Vaga acima da capacidade',
        'excecao' => 'Exceção de regra',
        'outro' => 'Outro',
    ];

    private $db;
    private MatriculaProcesso $processos;
    private MatriculaAprovacao $aprovacoes;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->processos = new MatriculaProcesso($this->db);
        $this->aprovacoes = new MatriculaAprovacao($this->db);
    }

    public function listar(string $status = 'pendente'): array
    {
        $rows = $this->aprovacoes->listar($status);
        foreach ($rows as &$r) {
            $r['motivo_rotulo'] = self::MOTIVOS[$r['motivo']] ?? $r['motivo'];
            $r['processo_status_rotulo'] = MatriculaEsteiraEstados::rotulo((string) $r['processo_status']);
        }
        unset($r);
        return $rows;
    }

    public function listarDoProcesso(int $processoId): array
    {
        return $this->aprovacoes->listarDoProcesso($processoId);
    }

    /** @return array{ok:bool,mensagem:string,aprovacao_id:int} */
    public function solicitar(int $processoId, string $motivo, string $descricao, ?array $user): array
    {
        $proc = $this->processos->findById($processoId);
        if (!$proc) {
            throw new \InvalidArgumentException('Processo não encontrado.');
        }
        MatriculaEsteiraEstados::exigirTransicao($proc, MatriculaEsteiraEstados::AGUARDANDO_APROVACAO);
        if (!array_key_exists($motivo, self::MOTIVOS)) {
            throw new \InvalidArgumentException('Motivo de aprovação inválido.');
        }
        $descricao = mb_substr(trim($descricao), 0, 2000);
        if ($descricao === '') {
            throw new \InvalidArgumentException('Explique o que precisa ser aprovado.');
        }
        if ($this->aprovacoes->pendenteDoProcesso($processoId)) {
            throw new \InvalidArgumentException('Já existe um pedido de aprovação pendente para este processo.');
        }

        $this->db->beginTransaction();
        try {
            $id = $this->aprovacoes->create([
                'processo_id' => $processoId,
                'motivo' => $motivo,
                'descricao' => $descricao,
                'solicitado_por' => $user['id'] ?? null,
                'solicitado_por_nome' => $user['nome'] ?? null,
            ]);
            $de = (string) $proc['status'];
            if ($de !== MatriculaEsteiraEstados::AGUARDANDO_APROVACAO
                && !$this->processos->transicionarSeStatus($processoId, $de, MatriculaEsteiraEstados::AGUARDANDO_APROVACAO, $user, 'aprovacao_solicitada')) {
                throw new \InvalidArgumentException('O processo mudou de etapa. Atualize a página.');
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        return ['ok' => true, 'mensagem' => 'Pedido de aprovação registrado.', 'aprovacao_id' => $id];
    }

    /**
     * Aprova ou rejeita. Aprovada: volta para visita_registrada (ou já envia o termo).
     * Rejeitada: volta para visita_registrada, ou encerra como nao_aprovada se $encerrar.
     *
     * @return array{ok:bool,mensagem:string,processo_id:int,status:string}
     */
    public function decidir(int $aprovacaoId, string $decisao, ?string $observacao, bool $enviarTermo, bool $encerrar, ?array $user): array
    {
        $aprovacao = $this->aprovacoes->findById($aprovacaoId);
        if (!$aprovacao) {
            throw new \InvalidArgumentException('Pedido de aprovação não encontrado.');
        }
        if (!in_array($decisao, ['aprovar', 'rejeitar'], true)) {
            throw new \InvalidArgumentException('Decisão inválida.');
        }
        $processoId = (int) $aprovacao['processo_id'];
        $proc = $this->processos->findById($processoId);
        if (!$proc || ($proc['fluxo'] ?? '') !== MatriculaEsteiraEstados::FLUXO) {
            throw new \InvalidArgumentException('Processo da esteira não encontrado.');
        }
        $observacao = $observacao !== null ? mb_substr(trim($observacao), 0, 2000) : null;
        if ($decisao === 'rejeitar' && ($observacao === null || $observacao === '')) {
            throw new \InvalidArgumentException('Explique o motivo da rejeição.');
        }

        $aprovada = $decisao === 'aprovar';
        $destino = ($aprovada || !$encerrar) ? MatriculaEsteiraEstados::VISITA_REGISTRADA : MatriculaEsteiraEstados::NAO_APROVADA;

        $this->db->beginTransaction();
        try {
            if (!$this->aprovacoes->decidir($aprovacaoId, $aprovada ? 'aprovada' : 'rejeitada', $user['id'] ?? null, $user['nome'] ?? null, $observacao)) {
                throw new \InvalidArgumentException('Este pedido já foi decidido.');
            }
            if (($proc['status'] ?? '') === MatriculaEsteiraEstados::AGUARDANDO_APROVACAO) {
                $this->processos->transicionarSeStatus(
                    $processoId,
                    MatriculaEsteiraEstados::AGUARDANDO_APROVACAO,
                    $destino,
                    $user,
                    $aprovada ? 'aprovacao_aprovada' : 'aprovacao_rejeitada'
                );
                if ($destino === MatriculaEsteiraEstados::NAO_APROVADA) {
                    $this->processos->update($processoId, [
                        'motivo_encerramento' => $observacao,
                        'encerrado_em' => date('Y-m-d H:i:s'),
                    ]);
                }
            }
            (new MatriculaInteracao($this->db))->create(
                $processoId,
                'sistema',
                ($aprovada ? 'Aprovação concedida' : 'Aprovação negada')
                    . ' (' . (self::MOTIVOS[$aprovacao['motivo']] ?? $aprovacao['motivo']) . ')'
                    . ($observacao ? ': ' . $observacao : '.'),
                $user['id'] ?? null,
                $user['nome'] ?? null
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        $mensagem = $aprovada ? 'Pedido aprovado.' : 'Pedido rejeitado.';
        if ($aprovada && $enviarTermo) {
            try {
                $r = (new MatriculaAssinaturaService($this->db))->enviarTermo($processoId, $user);
                $mensagem .= ' ' . $r['mensagem'];
            } catch (\Throwable $e) {
                $mensagem .= ' Termo não enviado: ' . $e->getMessage();
            }
        }

        $atual = $this->processos->findById($processoId);
        return [
            'ok' => true,
            'mensagem' => $mensagem,
            'processo_id' => $processoId,
            'status' => (string) ($atual['status'] ?? $destino),
        ];
    }
}

if (!class_exists('MatriculaAprovacaoService', false) && class_exists(__NAMESPACE__ . '\\MatriculaAprovacaoService', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaAprovacaoService', 'MatriculaAprovacaoService');
}
