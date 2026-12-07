<?php

namespace App\Modulos\Biblioteca\Services;

/**
 * Sequência de tombo e número do exemplar. Não acessa banco.
 * O tombo é único por biblioteca; o número do exemplar não reaproveita baixa.
 */
class BibliotecaTombo
{
    public static function montar(?string $prefixo, int $numero): string
    {
        $prefixo = strtoupper(trim((string) $prefixo));
        $numero = max(1, $numero);

        return $prefixo . (string) $numero;
    }

    public static function numeroDe(string $tombo, ?string $prefixo): ?int
    {
        $tombo = strtoupper(trim($tombo));
        $prefixo = strtoupper(trim((string) $prefixo));
        if ($prefixo !== '' && !str_starts_with($tombo, $prefixo)) {
            return null;
        }
        $resto = substr($tombo, strlen($prefixo));
        if ($resto === '' || !ctype_digit($resto)) {
            return null;
        }

        return (int) $resto;
    }

    public static function avancar(int $proximo, ?int $usado): int
    {
        $proximo = max(1, $proximo);
        if ($usado === null) {
            return $proximo;
        }

        return max($proximo, $usado + 1);
    }

    public static function proximoNumero(int $maiorJaUsado): int
    {
        return max(0, $maiorJaUsado) + 1;
    }

    /**
     * Reserva um tombo. Se o pedido é o sugerido e já foi usado, pega o próximo livre.
     *
     * @param callable(string): bool $ocupado
     * @return array{ok: bool, tombo: string, proximo: int, erro: string}
     */
    public static function reservar(string $pedido, string $sugerido, ?string $prefixo, int $cursor, callable $ocupado): array
    {
        $cursor = max(1, $cursor);
        $pedido = strtoupper(trim($pedido));
        $sugerido = strtoupper(trim($sugerido));
        $automatico = $pedido === '' || ($pedido === $sugerido && $ocupado($pedido));
        if (!$automatico) {
            if ($ocupado($pedido)) {
                return ['ok' => false, 'tombo' => '', 'proximo' => $cursor, 'erro' => 'Já existe um exemplar com este tombo nesta biblioteca.'];
            }
            $tombo = $pedido;
            $usado = self::numeroDe($tombo, $prefixo);
        } else {
            $tombo = '';
            $usado = null;
            $n = $cursor;
            for ($i = 0; $i < 500; $i++) {
                $candidato = self::montar($prefixo, $n);
                if (!$ocupado($candidato)) {
                    $tombo = $candidato;
                    $usado = $n;
                    break;
                }
                $n++;
            }
            if ($tombo === '') {
                return ['ok' => false, 'tombo' => '', 'proximo' => $cursor, 'erro' => 'Não foi possível reservar um tombo livre.'];
            }
        }

        return [
            'ok' => true,
            'tombo' => $tombo,
            'proximo' => self::avancar($cursor, $usado),
            'erro' => '',
        ];
    }
}
