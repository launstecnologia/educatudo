<?php

namespace App\Modulos\EducaConnect\Services;

use PDO;

/** Etiquetas, SLA, rodízio, auditoria, relatórios e agendamentos. */
final class OperacaoService
{
    public function __construct(private PDO $tenant)
    {
    }

    public function registrarAuditoria(int $usuarioId, int $conversaId, string $acao, string $detalhe): void
    {
        $this->tenant->prepare(
            'INSERT INTO ec_auditoria (usuario_id,conversa_id,acao,detalhe,criada_em) VALUES (?,?,?,?,UTC_TIMESTAMP())'
        )->execute([
            $usuarioId > 0 ? $usuarioId : null,
            $conversaId > 0 ? $conversaId : null,
            mb_substr($acao, 0, 40),
            mb_substr($detalhe, 0, 255),
        ]);
    }

    public function marcarSla(int $conversaId): void
    {
        if ($conversaId < 1) {
            return;
        }
        $this->tenant->prepare(
            "UPDATE ec_conversas c
             JOIN ec_departamentos d ON d.id=c.departamento_id
             SET c.sla_vence_em = DATE_ADD(UTC_TIMESTAMP(), INTERVAL d.sla_minutos MINUTE)
             WHERE c.id=? AND c.estado='aguardando' AND d.sla_minutos IS NOT NULL AND d.sla_minutos>0
               AND c.sla_vence_em IS NULL"
        )->execute([$conversaId]);
    }

    /** Atribui o atendente com menos conversas abertas quando o departamento está em rodízio. */
    public function distribuir(int $conversaId): void
    {
        if ($conversaId < 1) {
            return;
        }
        $consulta = $this->tenant->prepare(
            "SELECT c.departamento_id FROM ec_conversas c
             JOIN ec_departamentos d ON d.id=c.departamento_id
             WHERE c.id=? AND c.estado='aguardando' AND c.atendente_id IS NULL AND d.distribuicao='rodizio'
             LIMIT 1"
        );
        $consulta->execute([$conversaId]);
        $departamento = (int) $consulta->fetchColumn();
        if ($departamento < 1) {
            return;
        }
        $escolha = $this->tenant->prepare(
            "SELECT e.usuario_id
             FROM ec_equipe e
             LEFT JOIN ec_conversas abertas ON abertas.atendente_id=e.usuario_id AND abertas.estado='atribuida'
             WHERE e.departamento_id=?
             GROUP BY e.usuario_id
             ORDER BY COUNT(abertas.id) ASC, e.usuario_id ASC
             LIMIT 1"
        );
        $escolha->execute([$departamento]);
        $usuario = (int) $escolha->fetchColumn();
        if ($usuario < 1) {
            return;
        }
        $this->tenant->prepare(
            "UPDATE ec_conversas SET atendente_id=?, estado='atribuida', versao=versao+1, sla_vence_em=NULL
             WHERE id=? AND estado='aguardando' AND atendente_id IS NULL"
        )->execute([$usuario, $conversaId]);
        (new MensagemService($this->tenant))->registrarSistema(
            $conversaId,
            'distribuido',
            'Atendimento distribuído automaticamente.',
            $usuario
        );
        $this->registrarAuditoria($usuario, $conversaId, 'distribuir', 'rodizio');
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function etiquetasDaConversa(int $conversaId): array
    {
        $consulta = $this->tenant->prepare(
            'SELECT et.id, et.nome, et.cor
             FROM ec_conversa_etiquetas ce
             JOIN ec_etiquetas et ON et.id=ce.etiqueta_id
             WHERE ce.conversa_id=?
             ORDER BY et.nome'
        );
        $consulta->execute([$conversaId]);
        return $consulta->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function alternarEtiqueta(int $conversaId, int $etiquetaId, int $usuarioId): bool
    {
        $ok = $this->tenant->prepare(
            'SELECT 1 FROM ec_conversas c
             JOIN ec_equipe e ON e.departamento_id=c.departamento_id
             WHERE c.id=? AND e.usuario_id=? LIMIT 1'
        );
        $ok->execute([$conversaId, $usuarioId]);
        if (!$ok->fetchColumn()) {
            return false;
        }
        $existe = $this->tenant->prepare('SELECT 1 FROM ec_conversa_etiquetas WHERE conversa_id=? AND etiqueta_id=?');
        $existe->execute([$conversaId, $etiquetaId]);
        if ($existe->fetchColumn()) {
            $this->tenant->prepare('DELETE FROM ec_conversa_etiquetas WHERE conversa_id=? AND etiqueta_id=?')
                ->execute([$conversaId, $etiquetaId]);
            $this->registrarAuditoria($usuarioId, $conversaId, 'etiqueta_remover', (string) $etiquetaId);
            return true;
        }
        $this->tenant->prepare('INSERT INTO ec_conversa_etiquetas (conversa_id,etiqueta_id) VALUES (?,?)')
            ->execute([$conversaId, $etiquetaId]);
        $this->registrarAuditoria($usuarioId, $conversaId, 'etiqueta_adicionar', (string) $etiquetaId);
        return true;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function respostasRapidas(): array
    {
        return $this->tenant->query('SELECT id,atalho,titulo,texto FROM ec_respostas_rapidas ORDER BY atalho')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function agendar(int $conversaId, int $usuarioId, string $texto, string $enviarEm): bool
    {
        $texto = trim($texto);
        if ($conversaId < 1 || $usuarioId < 1 || $texto === '' || mb_strlen($texto) > 4096) {
            return false;
        }
        $quando = strtotime($enviarEm);
        if ($quando === false || $quando < time() - 60) {
            return false;
        }
        $ok = $this->tenant->prepare(
            'SELECT 1 FROM ec_conversas c
             JOIN ec_equipe e ON e.departamento_id=c.departamento_id AND e.usuario_id=c.atendente_id
             WHERE c.id=? AND c.atendente_id=? LIMIT 1'
        );
        $ok->execute([$conversaId, $usuarioId]);
        if (!$ok->fetchColumn()) {
            return false;
        }
        $this->tenant->prepare(
            "INSERT INTO ec_agendamentos (conversa_id,usuario_id,texto,enviar_em,estado,criada_em)
             VALUES (?,?,?,?,'queued',UTC_TIMESTAMP())"
        )->execute([$conversaId, $usuarioId, $texto, gmdate('Y-m-d H:i:s', $quando)]);
        $this->registrarAuditoria($usuarioId, $conversaId, 'agendar', gmdate('Y-m-d H:i', $quando));
        return true;
    }

    /** Enfileira agendamentos vencidos. Não despacha o provedor. */
    public function processarAgendamentos(RespostaService $respostas): int
    {
        $pendentes = $this->tenant->query(
            "SELECT id,conversa_id,usuario_id,texto FROM ec_agendamentos
             WHERE estado='queued' AND enviar_em<=UTC_TIMESTAMP()
             ORDER BY id LIMIT 20"
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $feitos = 0;
        foreach ($pendentes as $item) {
            $chave = bin2hex(random_bytes(16));
            $ok = $respostas->enfileirar((int) $item['conversa_id'], (int) $item['usuario_id'], (string) $item['texto'], $chave);
            $this->tenant->prepare('UPDATE ec_agendamentos SET estado=? WHERE id=? AND estado=\'queued\'')
                ->execute([$ok ? 'enviado' : 'failed', (int) $item['id']]);
            if ($ok) {
                $feitos++;
            }
        }
        return $feitos;
    }
}
