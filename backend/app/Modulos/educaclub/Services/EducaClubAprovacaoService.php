<?php

namespace App\Modulos\EducaClub\Services;

use App\Core\Database;

/**
 * Aprovação pedagógica. Coordenação aprova ou devolve com motivo.
 */
class EducaClubAprovacaoService
{
    private $db;
    private EducaClubNotificacaoService $avisos;

    public function __construct($db = null)
    {
        $this->db = $db ?: Database::getInstance();
        $this->avisos = new EducaClubNotificacaoService($this->db);
    }

    /**
     * @param array{tipo: string, id: int} $admin
     */
    public function aprovar(array $admin, int $id): string
    {
        $atual = $this->pendente($id);
        $quando = $atual['agendada_para'] ?? null;
        $agendar = is_string($quando) && $quando !== '' && strtotime($quando) > time();
        $status = $agendar ? 'agendada' : 'publicada';
        $this->db->update(
            'UPDATE educaclub_publicacoes
             SET status = :status, publicada_em = :publicada_em, motivo_rejeicao = NULL
             WHERE id = :id AND status = \'aguardando_aprovacao\'',
            [
                'status' => $status,
                'publicada_em' => $status === 'publicada' ? date('Y-m-d H:i:s') : null,
                'id' => $id,
            ]
        );
        $this->evento($id, 'aguardando_aprovacao', $status, $admin, 'Aprovada pela coordenação');
        if ($status === 'publicada' && !empty($atual['enviar_notificacao'])) {
            $this->avisos->enfileirar($id);
        }
        return $status;
    }

    /**
     * @param array{tipo: string, id: int} $admin
     */
    public function rejeitar(array $admin, int $id, string $motivo): void
    {
        $motivo = trim(strip_tags($motivo));
        if (mb_strlen($motivo) < 3 || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Informe o motivo da rejeição.');
        }
        $this->pendente($id);
        $this->db->update(
            'UPDATE educaclub_publicacoes
             SET status = \'rejeitada\', motivo_rejeicao = :motivo
             WHERE id = :id AND status = \'aguardando_aprovacao\'',
            ['motivo' => $motivo, 'id' => $id]
        );
        $this->evento($id, 'aguardando_aprovacao', 'rejeitada', $admin, $motivo);
    }

    /**
     * @param array{tipo: string, id: int} $admin
     */
    public function bloquear(array $admin, int $id, bool $bloquear): void
    {
        $atual = $this->db->fetch('SELECT id, status FROM educaclub_publicacoes WHERE id = :id', ['id' => $id]);
        if (!$atual || $atual['status'] === 'excluida') {
            throw new \InvalidArgumentException('Publicação não encontrada.');
        }
        $this->db->update(
            'UPDATE educaclub_publicacoes SET interacoes_bloqueadas = :valor WHERE id = :id',
            ['valor' => $bloquear ? 1 : 0, 'id' => $id]
        );
        $this->evento($id, (string) $atual['status'], (string) $atual['status'], $admin, $bloquear ? 'Interações bloqueadas' : 'Interações liberadas');
    }

    /** @return array<string, mixed> */
    private function pendente(int $id): array
    {
        $atual = $this->db->fetch(
            "SELECT * FROM educaclub_publicacoes WHERE id = :id AND status = 'aguardando_aprovacao'",
            ['id' => $id]
        );
        if (!$atual) {
            throw new \InvalidArgumentException('Esta publicação não está aguardando aprovação.');
        }
        return $atual;
    }

    /** @param array{tipo: string, id: int} $admin */
    private function evento(int $id, string $anterior, string $novo, array $admin, string $detalhe): void
    {
        $this->db->insert(
            'INSERT INTO educaclub_eventos (publicacao_id, status_anterior, status_novo, usuario_tipo, usuario_id, detalhe)
             VALUES (:id, :anterior, :novo, :tipo, :usuario, :detalhe)',
            [
                'id' => $id,
                'anterior' => $anterior,
                'novo' => $novo,
                'tipo' => $admin['tipo'],
                'usuario' => (int) $admin['id'],
                'detalhe' => mb_substr($detalhe, 0, 500),
            ]
        );
    }
}
