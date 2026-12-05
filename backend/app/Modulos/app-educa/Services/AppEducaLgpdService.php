<?php

namespace App\Modulos\AppEduca\Services;

use App\Modulos\AppEduca\Models\AppEducaContaModel;
use App\Modulos\AppEduca\Models\AppEducaDispositivoModel;
use App\Modulos\AppEduca\Models\AppEducaLgpdModel;
use App\Modulos\AppEduca\Models\AppEducaNotificacaoModel;
use App\Modulos\AppEduca\Models\AppEducaSessaoModel;
use App\Modulos\AppEduca\Models\AppEducaVinculoModel;

/**
 * LGPD: exclusão de conta com período de carência, cancelamento e expurgo.
 *
 * Excluir a conta global NÃO apaga dados escolares (alunos, notas, responsável): esses pertencem
 * à escola (controladora). O expurgo remove só o que é da conta global: dados pessoais, sessões,
 * dispositivos, tokens push, vínculos e consentimentos.
 */
class AppEducaLgpdService
{
    private AppEducaLgpdModel $lgpd;
    private AppEducaContaModel $contas;
    private AppEducaVinculoModel $vinculos;
    private AppEducaSessaoModel $sessoes;
    private AppEducaDispositivoModel $dispositivos;
    private AppEducaNotificacaoModel $notificacoes;
    private AppEducaAuditoriaService $auditoria;
    private AppEducaLimiteTaxaService $limite;

    public function __construct(
        ?AppEducaLgpdModel $lgpd = null,
        ?AppEducaContaModel $contas = null,
        ?AppEducaVinculoModel $vinculos = null,
        ?AppEducaSessaoModel $sessoes = null,
        ?AppEducaDispositivoModel $dispositivos = null,
        ?AppEducaNotificacaoModel $notificacoes = null,
        ?AppEducaAuditoriaService $auditoria = null,
        ?AppEducaLimiteTaxaService $limite = null
    ) {
        $this->lgpd = $lgpd ?? new AppEducaLgpdModel();
        $this->contas = $contas ?? new AppEducaContaModel();
        $this->vinculos = $vinculos ?? new AppEducaVinculoModel();
        $this->sessoes = $sessoes ?? new AppEducaSessaoModel();
        $this->dispositivos = $dispositivos ?? new AppEducaDispositivoModel();
        $this->notificacoes = $notificacoes ?? new AppEducaNotificacaoModel();
        $this->auditoria = $auditoria ?? new AppEducaAuditoriaService();
        $this->limite = $limite ?? new AppEducaLimiteTaxaService();
    }

    public static function diasCarencia(): int
    {
        return max(0, (int) env('APP_EDUCA_EXCLUSAO_CARENCIA_DIAS', 7));
    }

    public static function diasAuditoria(): int
    {
        return max(30, (int) env('APP_EDUCA_AUDITORIA_DIAS', 365));
    }

    /**
     * Agenda a exclusão. Exige a senha atual. Mantém a conta utilizável durante a carência
     * (para permitir o cancelamento) mas desativa pushes imediatamente.
     *
     * @param array<string, mixed> $conta
     * @return array{id:string,status:string,executar_apos:string,dias_carencia:int}
     */
    public function solicitarExclusao(array $conta, string $senha, ?string $motivo): array
    {
        $contaId = (int) $conta['id'];
        $this->limite->exigir('exclusao_conta', (string) $contaId, 5, 900);
        if ($senha === '' || !password_verify($senha, (string) $conta['senha_hash'])) {
            throw new AppEducaExcecao('invalid_credentials', 'Senha incorreta.', 403);
        }

        $existente = $this->lgpd->exclusaoPendente($contaId);
        if ($existente !== null) {
            return $this->resposta($existente);
        }

        $dias = self::diasCarencia();
        $executarApos = date('Y-m-d H:i:s', time() + $dias * 86400);
        $uuid = $this->lgpd->criarSolicitacaoExclusao($contaId, $motivo !== null ? trim($motivo) : null, $executarApos);
        $this->contas->atualizarStatus($contaId, 'exclusao_pendente');
        $this->dispositivos->desativarTodosDaConta($contaId);
        $this->auditoria->registrar('exclusao_solicitada', ['conta_id' => $contaId, 'detalhes' => ['carencia_dias' => $dias]]);

        return ['id' => $uuid, 'status' => 'pendente', 'executar_apos' => date(DATE_ATOM, strtotime($executarApos)), 'dias_carencia' => $dias];
    }

    /** @param array<string, mixed> $conta */
    public function cancelarExclusao(array $conta): bool
    {
        $contaId = (int) $conta['id'];
        $canceladas = $this->lgpd->cancelarSolicitacoes($contaId);
        if ($canceladas > 0 && $conta['status'] === 'exclusao_pendente') {
            $this->contas->atualizarStatus($contaId, 'ativa');
        }
        if ($canceladas > 0) {
            $this->auditoria->registrar('exclusao_cancelada', ['conta_id' => $contaId]);
        }
        return $canceladas > 0;
    }

    /** @param array<string, mixed> $conta @return array{id:string,status:string,executar_apos:string,dias_carencia:int}|null */
    public function situacaoExclusao(array $conta): ?array
    {
        $pendente = $this->lgpd->exclusaoPendente((int) $conta['id']);
        return $pendente !== null ? $this->resposta($pendente) : null;
    }

    /** Executa o expurgo das contas com carência vencida (cron). @return int contas processadas */
    public function executarVencidas(int $limite = 50): int
    {
        $total = 0;
        foreach ($this->lgpd->solicitacoesVencidas($limite) as $solicitacao) {
            try {
                $this->executarExclusao((int) $solicitacao['conta_id'], (int) $solicitacao['id']);
                $total++;
            } catch (\Throwable $e) {
                error_log('[AppEduca] falha ao expurgar conta ' . (int) $solicitacao['conta_id'] . ': ' . $e->getMessage());
            }
        }
        return $total;
    }

    private function executarExclusao(int $contaId, int $solicitacaoId): void
    {
        $conta = $this->contas->buscarPorId($contaId);
        if ($conta !== null && $conta['status'] !== 'excluida') {
            $this->vinculos->revogarTodosDaConta($contaId, 'sistema');
            $this->sessoes->revogarDaConta($contaId);
            $this->dispositivos->desativarTodosDaConta($contaId);
            $this->dispositivos->removerDispositivosDaConta($contaId);
            $this->lgpd->removerConsentimentosDaConta($contaId);
            $this->contas->anonimizar($contaId, (string) $conta['uuid']);
        }
        $this->lgpd->marcarSolicitacaoExecutada($solicitacaoId);
        $this->auditoria->registrar('conta_excluida', ['conta_id' => $contaId, 'ator' => 'sistema']);
    }

    /** Rotina de retenção: remove registros antigos de sessões, códigos, notificações e auditoria. */
    public function expurgarRetencao(): array
    {
        return [
            'sessoes' => $this->sessoes->expurgarExpiradas(30),
            'notificacoes' => $this->notificacoes->expurgarAntigos(90),
            'auditoria' => $this->lgpd->expurgarAuditoriaAntiga(self::diasAuditoria()),
        ];
    }

    /** @param array<string, mixed> $s @return array{id:string,status:string,executar_apos:string,dias_carencia:int} */
    private function resposta(array $s): array
    {
        return [
            'id' => (string) $s['uuid'],
            'status' => (string) $s['status'],
            'executar_apos' => date(DATE_ATOM, strtotime((string) $s['executar_apos'])),
            'dias_carencia' => self::diasCarencia(),
        ];
    }
}
