<?php

namespace App\Modulos\AppEduca\Services;

use App\Core\RedisCache;

/**
 * Limite de taxa por ação+chave em janela deslizante.
 *
 * Usa Redis (compartilhado entre workers) e cai para arquivo em sys_get_temp_dir()
 * quando o Redis não responde. Chaves são hasheadas (não gravamos e-mail/IP em claro).
 */
class AppEducaLimiteTaxaService
{
    public static function ipCliente(): ?string
    {
        // Só REMOTE_ADDR: X-Forwarded-For é forjável pelo cliente.
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
    }

    /**
     * Registra a tentativa e devolve false se o limite da janela já foi atingido.
     */
    public function consumir(string $acao, string $chave, int $maximo, int $janelaSegundos): bool
    {
        $agora = time();
        $tentativas = $this->ler($acao, $chave, $agora, $janelaSegundos);
        if (count($tentativas) >= $maximo) {
            return false;
        }
        $tentativas[] = $agora;
        $this->gravar($acao, $chave, $tentativas, $janelaSegundos);
        return true;
    }

    /** Como consumir(), mas lança 429 quando excede. */
    public function exigir(string $acao, string $chave, int $maximo, int $janelaSegundos): void
    {
        if (!$this->consumir($acao, $chave, $maximo, $janelaSegundos)) {
            if (!headers_sent()) {
                header('Retry-After: ' . $janelaSegundos);
            }
            throw new AppEducaExcecao(
                'too_many_attempts',
                'Muitas tentativas. Aguarde e tente novamente.',
                429,
                ['retry_after' => $janelaSegundos]
            );
        }
    }

    public function limpar(string $acao, string $chave): void
    {
        RedisCache::delete($this->chaveRedis($acao, $chave));
        $arquivo = $this->arquivo($acao, $chave);
        if (is_file($arquivo)) {
            @unlink($arquivo);
        }
    }

    /** @return list<int> */
    private function ler(string $acao, string $chave, int $agora, int $janela): array
    {
        $bruto = RedisCache::get($this->chaveRedis($acao, $chave));
        if ($bruto === null) {
            $arquivo = $this->arquivo($acao, $chave);
            $bruto = is_file($arquivo) ? (string) @file_get_contents($arquivo) : null;
        }
        $decodificado = $bruto !== null ? json_decode($bruto, true) : null;
        if (!is_array($decodificado)) {
            return [];
        }
        $limite = $agora - $janela;
        return array_values(array_filter(array_map('intval', $decodificado), static fn (int $t): bool => $t > $limite));
    }

    /** @param list<int> $tentativas */
    private function gravar(string $acao, string $chave, array $tentativas, int $janela): void
    {
        $json = json_encode($tentativas);
        if ($json === false) {
            return;
        }
        if (RedisCache::set($this->chaveRedis($acao, $chave), $json, $janela)) {
            return;
        }
        @file_put_contents($this->arquivo($acao, $chave), $json, LOCK_EX);
    }

    private function hash(string $acao, string $chave): string
    {
        return hash('sha256', $acao . '|' . strtolower($chave));
    }

    private function chaveRedis(string $acao, string $chave): string
    {
        return 'app_educa_rl_' . $this->hash($acao, $chave);
    }

    private function arquivo(string $acao, string $chave): string
    {
        return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
            . 'educatudo_app_educa_rl_' . $this->hash($acao, $chave) . '.json';
    }
}
