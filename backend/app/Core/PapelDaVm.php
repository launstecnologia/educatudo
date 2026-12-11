<?php

namespace App\Core;

/**
 * Papel desta VM (fonte única), pela variável PAPEL_VM do .env:
 *
 * - "site":   só atende as telas. Não roda crons e não processa a fila de IA/PDF
 *             (a VM worker processa; a tela só enfileira).
 * - "worker": roda crons e fila.
 * - vazio:    faz tudo, como antes (uma VM só, dev).
 */
final class PapelDaVm
{
    public const SITE = 'site';
    public const WORKER = 'worker';

    private static ?string $papel = null;

    public static function papel(): string
    {
        if (self::$papel === null) {
            $v = strtolower(trim(self::ler('PAPEL_VM')));
            self::$papel = in_array($v, [self::SITE, self::WORKER], true) ? $v : '';
        }
        return self::$papel;
    }

    public static function eSite(): bool
    {
        return self::papel() === self::SITE;
    }

    /** Crons e fila rodam aqui? (worker, ou VM única sem papel definido) */
    public static function rodaCronsEFila(): bool
    {
        return !self::eSite();
    }

    /** Esquece o valor lido (teste). */
    public static function redefinir(): void
    {
        self::$papel = null;
    }

    private static function ler(string $nome): string
    {
        $v = getenv($nome);
        if ($v !== false && trim((string) $v) !== '') {
            return (string) $v;
        }
        $caminhos = [];
        if (defined('ENV_FILE_PATH')) {
            $caminhos[] = ENV_FILE_PATH;
        }
        $caminhos[] = dirname(__DIR__, 2) . '/.env';
        foreach ($caminhos as $c) {
            if (!is_file($c)) {
                continue;
            }
            foreach ((array) @file($c, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
                $linha = trim((string) $linha);
                if (str_starts_with($linha, $nome . '=')) {
                    return trim(substr($linha, strlen($nome) + 1), " \t\"'");
                }
            }
            break;
        }
        return '';
    }
}
