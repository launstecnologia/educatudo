<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Cofre;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use PDO;

/**
 * Descadastro de marketing por link assinado (HMAC) e one-click (RFC 8058).
 * Token = escola.mensagem.hmac; o e-mail vem da própria mensagem, não do link.
 */
final class DescadastroService
{
    public static function token(int $escolaId, int $mensagemId): string
    {
        $base = $escolaId . '.' . $mensagemId;
        return $base . '.' . self::assinatura($base);
    }

    /** @return array{escola:int,mensagem:int}|null */
    public static function validar(string $token): ?array
    {
        if (!preg_match('/^(\d{1,10})\.(\d{1,19})\.([A-Za-z0-9_-]{32})$/D', $token, $m)) {
            return null;
        }
        if (!hash_equals(self::assinatura($m[1] . '.' . $m[2]), $m[3])) {
            return null;
        }
        return ['escola' => (int) $m[1], 'mensagem' => (int) $m[2]];
    }

    public static function url(string $urlPublica, string $token): string
    {
        return rtrim($urlPublica, '/') . '/educamail/descadastro/' . $token;
    }

    /** @return array<string,string> cabeçalhos List-Unsubscribe e List-Unsubscribe-Post */
    public static function cabecalhos(string $url): array
    {
        return ['List-Unsubscribe' => '<' . $url . '>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'];
    }

    /** Registra o descadastro da mensagem (idempotente). */
    public static function aplicar(PDO $tenant, int $mensagemId, string $origem): ?string
    {
        $st = $tenant->prepare("SELECT d.email FROM educamail_destinatarios d JOIN educamail_mensagens m ON m.id = d.mensagem_id WHERE d.mensagem_id = :m AND m.categoria = 'marketing' LIMIT 1");
        $st->execute([':m' => $mensagemId]);
        $email = $st->fetchColumn();
        if (!$email) {
            return null;
        }
        $tenant->prepare("INSERT IGNORE INTO educamail_descadastros (email, categoria, origem, mensagem_id) VALUES (:e, 'marketing', :o, :m)")
            ->execute([':e' => ValidadorEmail::normalizar((string) $email), ':o' => $origem, ':m' => $mensagemId]);
        $tenant->prepare("UPDATE educamail_campanha_destinatarios SET estado = 'ignorado', motivo = 'descadastro' WHERE email = :e AND estado = 'pendente'")
            ->execute([':e' => ValidadorEmail::normalizar((string) $email)]);
        return Sanitizador::mascararEmail((string) $email);
    }

    private static function assinatura(string $base): string
    {
        $bin = hash_hmac('sha256', $base, Cofre::chaveHmac('descadastro'), true);
        return rtrim(strtr(base64_encode(substr($bin, 0, 24)), '+/', '-_'), '=');
    }
}
