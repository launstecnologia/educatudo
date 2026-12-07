<?php

namespace App\Modulos\Biblioteca\Services;

class BibliotecaFichaCampos
{
    /** @var list<string> */
    public const ORIGENS = ['ficha', 'catalogo', 'ia', 'manual'];

    public static function rotulo(?string $origem): string
    {
        return match ($origem) {
            'ficha' => 'da ficha catalográfica',
            'catalogo' => 'do catálogo',
            'ia' => 'sugestão da IA',
            'manual' => 'preenchido manualmente',
            default => '',
        };
    }

    /**
     * @param array<string, mixed> $post
     * @return array{ok: bool, erro?: string, campos?: array{cdd: ?string, cdu: ?string, cutter: ?string, autor_entrada: ?string, origem_classificacao: ?string}}
     */
    public static function normalizar(array $post): array
    {
        $cdd = self::codigo((string) ($post['cdd'] ?? ''), 20, true);
        $cdu = self::codigo((string) ($post['cdu'] ?? ''), 40, false);
        $cutter = self::cutter((string) ($post['cutter'] ?? ''));
        $autor = trim((string) ($post['autor_entrada'] ?? ''));
        if ($cdd === false || $cdu === false || $cutter === false) {
            return ['ok' => false, 'erro' => 'Revise CDD, CDU ou Cutter.'];
        }
        if (mb_strlen($autor) > 160) {
            return ['ok' => false, 'erro' => 'A entrada do autor deve ter até 160 caracteres.'];
        }
        $origem = (string) ($post['origem_classificacao'] ?? '');
        if (!in_array($origem, self::ORIGENS, true)) {
            $origem = '';
        }
        $vazio = $cdd === '' && $cdu === '' && $cutter === '' && $autor === '';
        if ($vazio) {
            $origem = '';
        } elseif ($origem === '') {
            $origem = 'manual';
        }

        return [
            'ok' => true,
            'campos' => [
                'cdd' => $cdd !== '' ? $cdd : null,
                'cdu' => $cdu !== '' ? $cdu : null,
                'cutter' => $cutter !== '' ? $cutter : null,
                'autor_entrada' => $autor !== '' ? $autor : null,
                'origem_classificacao' => $origem !== '' ? $origem : null,
            ],
        ];
    }

    private static function codigo(string $valor, int $maximo, bool $cdd): string|false
    {
        $valor = trim($valor);
        if ($cdd) {
            $valor = BibliotecaCddLocal::limpar($valor);
        }
        if ($valor === '') {
            return '';
        }
        if (mb_strlen($valor) > $maximo) {
            return false;
        }
        $padrao = $cdd
            ? '/^\d+(\.\d+)?$/'
            : '/^[\p{L}0-9][\p{L}0-9 .()\/:-]*$/u';

        return preg_match($padrao, $valor) === 1 ? $valor : false;
    }

    private static function cutter(string $valor): string|false
    {
        $valor = trim($valor);
        if ($valor === '') {
            return '';
        }
        if (mb_strlen($valor) > 12 || preg_match('/^[A-Za-z][A-Za-z0-9.]{0,11}$/', $valor) !== 1) {
            return false;
        }

        return $valor;
    }
}
