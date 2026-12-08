<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Avisos do vigia da infraestrutura pelo Telegram (Bot API).
 *
 * .env:
 *   INFRA_TELEGRAM_BOT_TOKEN  token do bot criado no @BotFather
 *   INFRA_TELEGRAM_CHAT_ID    um ou mais chats separados por vírgula (pessoa, grupo ou canal)
 *
 * O token nunca vai para log nem para mensagem de erro.
 */
final class TelegramInfraestrutura
{
    private const API = 'https://api.telegram.org/bot';
    private const LIMITE = 4000; // Telegram aceita até 4096 caracteres por mensagem

    public static function configurado(): bool
    {
        return self::token() !== '' && self::chats() !== [];
    }

    /**
     * Envia o texto para todos os chats configurados.
     *
     * @return array{ok:bool,erros:list<string>}
     */
    public static function enviar(string $texto): array
    {
        if (!self::configurado()) {
            return ['ok' => false, 'erros' => ['Telegram não configurado (INFRA_TELEGRAM_BOT_TOKEN e INFRA_TELEGRAM_CHAT_ID).']];
        }
        if (mb_strlen($texto) > self::LIMITE) {
            $texto = mb_substr($texto, 0, self::LIMITE - 1) . '…';
        }

        $erros = [];
        foreach (self::chats() as $chat) {
            $r = self::chamar('sendMessage', ['chat_id' => $chat, 'text' => $texto, 'disable_web_page_preview' => true]);
            if ($r['ok'] !== true) {
                $erros[] = 'chat ' . $chat . ': ' . $r['erro'];
            }
        }
        return ['ok' => $erros === [], 'erros' => $erros];
    }

    /**
     * Chats que falaram com o bot recentemente (para descobrir o INFRA_TELEGRAM_CHAT_ID).
     *
     * @return list<array{id:string,tipo:string,nome:string}>
     */
    public static function chatsRecentes(): array
    {
        if (self::token() === '') {
            return [];
        }
        $r = self::chamar('getUpdates', ['limit' => 100]);
        $vistos = [];
        foreach ($r['dados'] ?? [] as $u) {
            $c = $u['message']['chat'] ?? $u['channel_post']['chat'] ?? $u['my_chat_member']['chat'] ?? null;
            if (!is_array($c) || !isset($c['id'])) {
                continue;
            }
            $nome = (string) ($c['title'] ?? trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')));
            $vistos[(string) $c['id']] = ['id' => (string) $c['id'], 'tipo' => (string) ($c['type'] ?? ''), 'nome' => $nome];
        }
        return array_values($vistos);
    }

    /**
     * @param array<string,mixed> $dados
     * @return array{ok:bool,erro:string,dados:mixed}
     */
    private static function chamar(string $metodo, array $dados): array
    {
        $r = SuporteInfraestrutura::http(
            'POST',
            self::API . self::token() . '/' . $metodo,
            ['Content-Type: application/json'],
            (string) json_encode($dados, JSON_UNESCAPED_UNICODE),
            10
        );
        if ($r['erro'] !== null) {
            return ['ok' => false, 'erro' => 'rede: ' . str_replace(self::token(), '***', (string) $r['erro']), 'dados' => null];
        }
        $json = json_decode($r['corpo'], true);
        if (!is_array($json) || empty($json['ok'])) {
            $desc = is_array($json) ? (string) ($json['description'] ?? '') : '';
            return ['ok' => false, 'erro' => 'HTTP ' . $r['status'] . ($desc !== '' ? ' · ' . $desc : ''), 'dados' => null];
        }
        return ['ok' => true, 'erro' => '', 'dados' => $json['result'] ?? null];
    }

    private static function token(): string
    {
        return SuporteInfraestrutura::env('INFRA_TELEGRAM_BOT_TOKEN');
    }

    /** @return list<string> */
    private static function chats(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', SuporteInfraestrutura::env('INFRA_TELEGRAM_CHAT_ID')))));
    }
}
