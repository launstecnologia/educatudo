<?php

namespace App\Modulos\AppEduca\Models;

/** Códigos de verificação de e-mail e recuperação de senha. */
class AppEducaCodigoVerificacaoModel extends AppEducaMasterModel
{
    public function criar(int $contaId, string $finalidade, string $codigoHash, string $expiraEm): int
    {
        // Invalida códigos anteriores ainda abertos da mesma finalidade.
        $this->executar(
            'UPDATE app_educa_codigos_verificacao SET usado_em = NOW()
             WHERE conta_id = :conta_id AND finalidade = :finalidade AND usado_em IS NULL',
            ['conta_id' => $contaId, 'finalidade' => $finalidade]
        );
        return $this->inserir(
            'INSERT INTO app_educa_codigos_verificacao (conta_id, finalidade, codigo_hash, expira_em)
             VALUES (:conta_id, :finalidade, :hash, :expira_em)',
            ['conta_id' => $contaId, 'finalidade' => $finalidade, 'hash' => $codigoHash, 'expira_em' => $expiraEm]
        );
    }

    /** @return array<string, mixed>|null */
    public function ultimoAberto(int $contaId, string $finalidade): ?array
    {
        return $this->buscarUm(
            'SELECT * FROM app_educa_codigos_verificacao
             WHERE conta_id = :conta_id AND finalidade = :finalidade AND usado_em IS NULL AND expira_em > NOW()
             ORDER BY id DESC LIMIT 1',
            ['conta_id' => $contaId, 'finalidade' => $finalidade]
        );
    }

    /** Criado há menos de N segundos (controle de reenvio). */
    public function criadoRecentemente(int $contaId, string $finalidade, int $segundos): bool
    {
        return $this->buscarUm(
            'SELECT 1 AS ok FROM app_educa_codigos_verificacao
             WHERE conta_id = :conta_id AND finalidade = :finalidade AND criado_em > :limite LIMIT 1',
            ['conta_id' => $contaId, 'finalidade' => $finalidade, 'limite' => self::agora(-$segundos)]
        ) !== null;
    }

    public function incrementarTentativas(int $id): int
    {
        $this->executar('UPDATE app_educa_codigos_verificacao SET tentativas = tentativas + 1 WHERE id = :id', ['id' => $id]);
        $linha = $this->buscarUm('SELECT tentativas FROM app_educa_codigos_verificacao WHERE id = :id', ['id' => $id]);
        return (int) ($linha['tentativas'] ?? 0);
    }

    public function consumir(int $id): void
    {
        $this->executar('UPDATE app_educa_codigos_verificacao SET usado_em = NOW() WHERE id = :id', ['id' => $id]);
    }

    public function expurgarAntigos(int $dias): int
    {
        return $this->afetar(
            'DELETE FROM app_educa_codigos_verificacao WHERE expira_em < :limite',
            ['limite' => self::agora(-$dias * 86400)]
        );
    }
}
