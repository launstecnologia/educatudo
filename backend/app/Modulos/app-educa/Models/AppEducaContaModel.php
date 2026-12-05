<?php

namespace App\Modulos\AppEduca\Models;

/** Conta global (app_educa_contas). Não guarda CPF. */
class AppEducaContaModel extends AppEducaMasterModel
{
    /** @return array<string, mixed>|null */
    public function buscarPorId(int $id): ?array
    {
        return $this->buscarUm('SELECT * FROM app_educa_contas WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function buscarPorEmail(string $email): ?array
    {
        return $this->buscarUm('SELECT * FROM app_educa_contas WHERE email = :email LIMIT 1', ['email' => $email]);
    }

    public function criar(string $nome, string $email, ?string $telefone, string $senhaHash): int
    {
        return $this->inserir(
            'INSERT INTO app_educa_contas (uuid, nome, email, telefone, senha_hash)
             VALUES (:uuid, :nome, :email, :telefone, :senha_hash)',
            ['uuid' => self::uuid(), 'nome' => $nome, 'email' => $email, 'telefone' => $telefone, 'senha_hash' => $senhaHash]
        );
    }

    public function marcarEmailVerificado(int $id): void
    {
        $this->executar(
            'UPDATE app_educa_contas SET email_verificado_em = COALESCE(email_verificado_em, NOW()) WHERE id = :id',
            ['id' => $id]
        );
    }

    public function atualizarSenha(int $id, string $senhaHash): void
    {
        $this->executar(
            'UPDATE app_educa_contas SET senha_hash = :hash, tentativas_login = 0, bloqueada_ate = NULL WHERE id = :id',
            ['hash' => $senhaHash, 'id' => $id]
        );
    }

    /** Incrementa falhas e bloqueia após o limite. Devolve o total de falhas. */
    public function registrarFalhaLogin(int $id, int $limite, int $bloqueioSegundos): int
    {
        $this->executar(
            'UPDATE app_educa_contas SET tentativas_login = tentativas_login + 1 WHERE id = :id',
            ['id' => $id]
        );
        $linha = $this->buscarUm('SELECT tentativas_login FROM app_educa_contas WHERE id = :id', ['id' => $id]);
        $total = (int) ($linha['tentativas_login'] ?? 0);
        if ($total >= $limite) {
            $this->executar(
                'UPDATE app_educa_contas SET bloqueada_ate = :ate, tentativas_login = 0 WHERE id = :id',
                ['ate' => self::agora($bloqueioSegundos), 'id' => $id]
            );
        }
        return $total;
    }

    public function registrarLoginOk(int $id): void
    {
        $this->executar(
            'UPDATE app_educa_contas SET tentativas_login = 0, bloqueada_ate = NULL, ultimo_login_em = NOW() WHERE id = :id',
            ['id' => $id]
        );
    }

    public function atualizarStatus(int $id, string $status): void
    {
        $this->executar('UPDATE app_educa_contas SET status = :status WHERE id = :id', ['status' => $status, 'id' => $id]);
    }

    /** Anonimiza a conta (LGPD). O e-mail vira um valor único e não reutilizável. */
    public function anonimizar(int $id, string $uuid): void
    {
        $this->executar(
            "UPDATE app_educa_contas
             SET nome = 'Conta excluída', email = :email, telefone = NULL, senha_hash = '!',
                 status = 'excluida', excluida_em = NOW(), email_verificado_em = NULL
             WHERE id = :id",
            ['email' => 'excluida+' . $uuid . '@invalid.educatudo', 'id' => $id]
        );
    }
}
