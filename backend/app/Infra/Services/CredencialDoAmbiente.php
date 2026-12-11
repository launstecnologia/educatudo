<?php

namespace App\Infra\Services;

/**
 * Lê uma credencial (chave privada, service account) do ambiente: fonte única para que
 * todas as VMs, com o mesmo .env, usem a mesma chave sem depender de arquivo no disco.
 *
 * Ordem: variável com o conteúdo (texto puro ou base64 numa linha) → variável com o caminho
 * de um arquivo → caminhos de reserva (arquivos antigos). Nunca registra o valor.
 */
final class CredencialDoAmbiente
{
    /**
     * @param string $varConteudo Variável com o conteúdo (ex.: FIREBASE_SERVICE_ACCOUNT_JSON).
     * @param string $varCaminho  Variável com o caminho do arquivo (ex.: FIREBASE_SERVICE_ACCOUNT_PATH); '' = nenhuma.
     * @param list<string> $reservas Caminhos de arquivo usados se nada estiver no ambiente.
     * @param callable(string):bool $valido Diz se o texto já está decodificado (senão tenta base64).
     */
    public static function ler(string $varConteudo, string $varCaminho, array $reservas, callable $valido): string
    {
        $bruto = self::env($varConteudo);
        if ($bruto !== '') {
            // Como veio (JSON tem \\n dentro das strings), depois com \\n virando quebra de linha (PEM numa linha).
            foreach ([$bruto, str_replace('\\n', "\n", $bruto)] as $texto) {
                if ($valido($texto)) {
                    return $texto;
                }
            }
            $decodificado = base64_decode(preg_replace('/\s+/', '', $bruto) ?? '', true);
            if ($decodificado !== false && $valido($decodificado)) {
                return $decodificado;
            }
        }

        $caminhos = [];
        if ($varCaminho !== '' && ($c = self::env($varCaminho)) !== '') {
            $caminhos[] = self::absoluto($c);
        }
        foreach ($reservas as $r) {
            $caminhos[] = $r;
        }
        foreach ($caminhos as $c) {
            if ($c !== '' && is_file($c) && is_readable($c)) {
                $texto = (string) file_get_contents($c);
                if ($valido($texto)) {
                    return $texto;
                }
            }
        }

        return '';
    }

    public static function chavePrivadaPem(string $texto): bool
    {
        // Exige quebra de linha de verdade depois do cabeçalho (PEM com "\\n" literal ainda não serve).
        return preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----\r?\n/', $texto) === 1;
    }

    public static function contaDeServicoJson(string $texto): bool
    {
        $d = json_decode($texto, true);
        return is_array($d) && !empty($d['private_key']) && !empty($d['client_email']);
    }

    private static function env(string $nome): string
    {
        if ($nome === '') {
            return '';
        }
        $v = function_exists('env') ? env($nome, null) : null;
        if ($v === null || $v === '' || $v === false) {
            $v = getenv($nome);
        }
        return trim((string) ($v === false ? '' : $v));
    }

    private static function absoluto(string $caminho): string
    {
        if ($caminho !== '' && $caminho[0] !== '/') {
            $base = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 3);
            return rtrim($base, '/') . '/' . ltrim($caminho, '/');
        }
        return $caminho;
    }
}
