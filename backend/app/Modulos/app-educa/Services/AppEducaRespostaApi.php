<?php

namespace App\Modulos\AppEduca\Services;

/**
 * Envelope JSON da API /api/app/v1 (mesmo formato do white label: data/meta e error.code/message/details).
 */
class AppEducaRespostaApi
{
    private static ?string $requestId = null;

    public static function requestId(): string
    {
        if (self::$requestId !== null) {
            return self::$requestId;
        }
        $candidato = trim((string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? ''));
        self::$requestId = preg_match('/^[A-Za-z0-9._-]{8,80}$/', $candidato) === 1 ? $candidato : bin2hex(random_bytes(16));
        if (!headers_sent()) {
            header('X-Request-ID: ' . self::$requestId);
        }
        return self::$requestId;
    }

    /** @param array<string, mixed> $meta */
    public static function sucesso($dados, array $meta = [], int $status = 200): void
    {
        $corpo = ['data' => $dados];
        if ($meta !== []) {
            $corpo['meta'] = $meta;
        }
        self::enviar($corpo, $status);
    }

    public static function semConteudo(): void
    {
        self::limparBuffers();
        http_response_code(204);
        exit;
    }

    /** @param array<string, mixed> $detalhes */
    public static function erro(string $codigo, string $mensagem, int $status, array $detalhes = []): void
    {
        $erro = ['code' => $codigo, 'message' => $mensagem];
        $detalhes = array_filter($detalhes, static fn ($v): bool => $v !== null);
        if ($detalhes !== []) {
            $erro['details'] = $detalhes;
        }
        if (isset($detalhes['retry_after']) && !headers_sent()) {
            header('Retry-After: ' . (int) $detalhes['retry_after']);
        }
        self::enviar(['error' => $erro], $status);
    }

    public static function excecao(AppEducaExcecao $e): void
    {
        self::erro($e->codigoApi(), $e->getMessage(), $e->statusHttp(), $e->detalhes());
    }

    /** @return array<string, mixed> corpo JSON da requisição (vazio se inválido) */
    public static function entrada(): array
    {
        $bruto = file_get_contents('php://input');
        $decodificado = $bruto !== false && $bruto !== '' ? json_decode($bruto, true) : null;
        return is_array($decodificado) ? $decodificado : [];
    }

    /** @param array<string, mixed> $corpo */
    private static function enviar(array $corpo, int $status): void
    {
        self::limparBuffers();
        self::requestId();
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private static function limparBuffers(): void
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
    }
}
