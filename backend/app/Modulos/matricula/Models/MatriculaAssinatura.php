<?php

namespace App\Modulos\Matricula\Models;

use App\Core\Database;

/**
 * Assinatura interna (OTP por e-mail) de termo de reserva ou contrato da esteira.
 * Tabelas: matricula_assinaturas + matricula_assinaturas_eventos.
 */
class MatriculaAssinatura
{
    private $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function schemaReady(): bool
    {
        try {
            return (bool) $this->db->fetch("SHOW TABLES LIKE 'matricula_assinaturas'");
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function findById(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM matricula_assinaturas WHERE id = :id', ['id' => $id]);
        return $row ?: null;
    }

    public function findByToken(string $token): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM matricula_assinaturas WHERE token = :token LIMIT 1',
            ['token' => $token]
        );
        return $row ?: null;
    }

    /** Trava a linha durante a verificação do OTP (chamar dentro de transação). */
    public function travarPorId(int $id): ?array
    {
        $row = $this->db->fetch('SELECT * FROM matricula_assinaturas WHERE id = :id FOR UPDATE', ['id' => $id]);
        return $row ?: null;
    }

    public function pendenteDoProcesso(int $processoId, string $tipo): ?array
    {
        $row = $this->db->fetch(
            "SELECT * FROM matricula_assinaturas
             WHERE processo_id = :pid AND tipo = :tipo AND status = 'pendente'
             ORDER BY id DESC LIMIT 1",
            ['pid' => $processoId, 'tipo' => $tipo]
        );
        return $row ?: null;
    }

    public function ultimaDoProcesso(int $processoId, string $tipo): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM matricula_assinaturas
             WHERE processo_id = :pid AND tipo = :tipo
             ORDER BY id DESC LIMIT 1',
            ['pid' => $processoId, 'tipo' => $tipo]
        );
        return $row ?: null;
    }

    public function listarDoProcesso(int $processoId): array
    {
        return $this->db->fetchAll(
            'SELECT id, tipo, status, signatario_nome, signatario_email, assinado_em, expira_em,
                    assinante_nome, assinante_ip, documento_hash, manifesto_hash, created_at
             FROM matricula_assinaturas WHERE processo_id = :pid ORDER BY id DESC',
            ['pid' => $processoId]
        ) ?: [];
    }

    public function create(array $data): int
    {
        $this->db->insert(
            'INSERT INTO matricula_assinaturas
                (processo_id, tipo, processo_contrato_id, token, signatario_nome, signatario_email,
                 signatario_cpf, documento_path, documento_hash, expira_em, criado_por)
             VALUES
                (:processo_id, :tipo, :processo_contrato_id, :token, :signatario_nome, :signatario_email,
                 :signatario_cpf, :documento_path, :documento_hash, :expira_em, :criado_por)',
            [
                'processo_id' => (int) $data['processo_id'],
                'tipo' => (string) $data['tipo'],
                'processo_contrato_id' => isset($data['processo_contrato_id']) ? (int) $data['processo_contrato_id'] : null,
                'token' => (string) $data['token'],
                'signatario_nome' => (string) $data['signatario_nome'],
                'signatario_email' => (string) $data['signatario_email'],
                'signatario_cpf' => $data['signatario_cpf'] ?? null,
                'documento_path' => $data['documento_path'] ?? null,
                'documento_hash' => $data['documento_hash'] ?? null,
                'expira_em' => $data['expira_em'] ?? null,
                'criado_por' => isset($data['criado_por']) ? (int) $data['criado_por'] : null,
            ]
        );
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $permitidas = [
            'status', 'otp_hash', 'otp_expira_em', 'otp_tentativas', 'otp_enviado_em',
            'assinado_em', 'assinante_nome', 'assinante_ip', 'assinante_user_agent',
            'manifesto_path', 'manifesto_hash', 'documento_path', 'documento_hash', 'expira_em',
        ];
        $sets = [];
        $params = ['id' => $id];
        foreach ($data as $coluna => $valor) {
            if (!in_array($coluna, $permitidas, true)) {
                continue;
            }
            $sets[] = '`' . $coluna . '` = :' . $coluna;
            $params[$coluna] = $valor;
        }
        if ($sets === []) {
            return;
        }
        $this->db->update('UPDATE matricula_assinaturas SET ' . implode(', ', $sets) . ' WHERE id = :id', $params);
    }

    /** Cancela pendentes anteriores do mesmo tipo (reenvio do termo/contrato). */
    public function cancelarPendentes(int $processoId, string $tipo): int
    {
        return (int) $this->db->update(
            "UPDATE matricula_assinaturas SET status = 'cancelado', otp_hash = NULL
             WHERE processo_id = :pid AND tipo = :tipo AND status = 'pendente'",
            ['pid' => $processoId, 'tipo' => $tipo]
        );
    }

    public function registrarEvento(int $assinaturaId, string $evento, ?string $ip, ?string $userAgent, ?string $detalhes = null): void
    {
        $this->db->insert(
            'INSERT INTO matricula_assinaturas_eventos (assinatura_id, evento, ip, user_agent, detalhes)
             VALUES (:aid, :evento, :ip, :ua, :detalhes)',
            [
                'aid' => $assinaturaId,
                'evento' => mb_substr($evento, 0, 40),
                'ip' => $ip !== null ? mb_substr($ip, 0, 45) : null,
                'ua' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                'detalhes' => $detalhes !== null ? mb_substr($detalhes, 0, 500) : null,
            ]
        );
    }

    public function listarEventos(int $assinaturaId): array
    {
        return $this->db->fetchAll(
            'SELECT evento, ip, user_agent, detalhes, created_at
             FROM matricula_assinaturas_eventos WHERE assinatura_id = :aid ORDER BY id ASC',
            ['aid' => $assinaturaId]
        ) ?: [];
    }

    public function contarEventosPorIp(string $ip, string $evento, int $janelaSegundos): int
    {
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS total FROM matricula_assinaturas_eventos
             WHERE ip = :ip AND evento = :evento
               AND created_at >= DATE_SUB(NOW(), INTERVAL :janela SECOND)',
            ['ip' => $ip, 'evento' => $evento, 'janela' => $janelaSegundos]
        );
        return (int) ($row['total'] ?? 0);
    }

    public function contarEventos(int $assinaturaId, string $evento, int $janelaSegundos): int
    {
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS total FROM matricula_assinaturas_eventos
             WHERE assinatura_id = :aid AND evento = :evento
               AND created_at >= DATE_SUB(NOW(), INTERVAL :janela SECOND)',
            ['aid' => $assinaturaId, 'evento' => $evento, 'janela' => $janelaSegundos]
        );
        return (int) ($row['total'] ?? 0);
    }

    /** @return list<array<string,mixed>> */
    public function listarPendentesVencidas(): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM matricula_assinaturas
             WHERE status = 'pendente' AND expira_em IS NOT NULL AND expira_em < NOW()"
        ) ?: [];
    }
}

if (!class_exists('MatriculaAssinatura', false) && class_exists(__NAMESPACE__ . '\\MatriculaAssinatura', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaAssinatura', 'MatriculaAssinatura');
}
