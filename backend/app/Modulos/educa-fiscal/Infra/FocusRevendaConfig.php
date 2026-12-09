<?php

namespace App\Modulos\EducaFiscal\Infra;

use App\Core\MasterSecretVault;

/**
 * Token da conta de revenda da Focus, configurado no Master (/master/focus-nfe).
 * Fica no banco master, cifrado com MasterSecretVault. Um por plataforma, não por escola.
 */
final class FocusRevendaConfig
{
    private const TABELA = 'focus_nfe_master_config';

    /** Token em claro, ou '' se não configurado. Nunca lança: a tela mostra o aviso. */
    public static function token(?\PDO $master = null): string
    {
        try {
            $master ??= \Database::createMasterPdo();
            $st = $master->query('SELECT token_revenda_encrypted FROM ' . self::TABELA . ' WHERE id = 1');
            $cifrado = $st === false ? null : $st->fetchColumn();
            if (is_string($cifrado) && $cifrado !== '') {
                return trim((string) MasterSecretVault::decrypt($cifrado));
            }
        } catch (\Throwable) {
            return '';
        }
        return '';
    }

    /** @return array{configurado:bool,final:?string,teste_ok:?bool,teste_em:?string,teste_msg:?string,atualizado_em:?string,tabela:bool} */
    public static function estado(\PDO $master): array
    {
        try {
            $st = $master->query(
                'SELECT token_revenda_encrypted IS NOT NULL AND token_revenda_encrypted <> \'\' AS configurado,
                        token_final, ultimo_teste_ok, ultimo_teste_em, ultimo_teste_msg, updated_at
                 FROM ' . self::TABELA . ' WHERE id = 1'
            );
            $linha = $st === false ? false : $st->fetch(\PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            return ['configurado' => false, 'final' => null, 'teste_ok' => null, 'teste_em' => null, 'teste_msg' => null, 'atualizado_em' => null, 'tabela' => false];
        }
        $linha = is_array($linha) ? $linha : [];
        return [
            'configurado' => !empty($linha['configurado']),
            'final' => $linha['token_final'] ?? null,
            'teste_ok' => isset($linha['ultimo_teste_ok']) ? (bool) $linha['ultimo_teste_ok'] : null,
            'teste_em' => $linha['ultimo_teste_em'] ?? null,
            'teste_msg' => $linha['ultimo_teste_msg'] ?? null,
            'atualizado_em' => $linha['updated_at'] ?? null,
            'tabela' => true,
        ];
    }

    public static function salvar(\PDO $master, string $token): void
    {
        $token = trim($token);
        if (!preg_match('/^[A-Za-z0-9]{8,128}$/', $token)) {
            throw new \InvalidArgumentException('O token da Focus tem só letras e números, sem espaços.');
        }
        $st = $master->prepare(
            'INSERT INTO ' . self::TABELA . ' (id, token_revenda_encrypted, token_final, ultimo_teste_ok, ultimo_teste_em, ultimo_teste_msg)
             VALUES (1, :enc, :final, NULL, NULL, NULL)
             ON DUPLICATE KEY UPDATE token_revenda_encrypted = VALUES(token_revenda_encrypted), token_final = VALUES(token_final),
                ultimo_teste_ok = NULL, ultimo_teste_em = NULL, ultimo_teste_msg = NULL'
        );
        $st->execute(['enc' => MasterSecretVault::encrypt($token), 'final' => substr($token, -4)]);
    }

    public static function remover(\PDO $master): void
    {
        $master->exec('UPDATE ' . self::TABELA . ' SET token_revenda_encrypted = NULL, token_final = NULL, ultimo_teste_ok = NULL, ultimo_teste_em = NULL, ultimo_teste_msg = NULL WHERE id = 1');
    }

    public static function registrarTeste(\PDO $master, bool $ok, string $mensagem): void
    {
        $st = $master->prepare('UPDATE ' . self::TABELA . ' SET ultimo_teste_ok = :ok, ultimo_teste_em = NOW(), ultimo_teste_msg = :msg WHERE id = 1');
        $st->execute(['ok' => $ok ? 1 : 0, 'msg' => mb_substr($mensagem, 0, 255)]);
    }
}
