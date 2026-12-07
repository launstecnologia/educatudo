<?php

namespace App\Modulos\Biblioteca\Services;

/**
 * Segmento da turma para decidir qual biblioteca o aluno enxerga.
 */
class BibliotecaSegmento
{
    public const CHAVES = ['infantil', 'fund1', 'fund2', 'medio'];

    /**
     * @return array<string, string>
     */
    public static function rotulos(): array
    {
        return [
            'infantil' => 'Educação infantil',
            'fund1' => 'Fundamental I',
            'fund2' => 'Fundamental II',
            'medio' => 'Ensino médio',
        ];
    }

    public static function deTipo(?string $tipoEnsino, ?string $serie = null): ?string
    {
        $tipo = self::normalizar((string) $tipoEnsino);
        if (str_contains($tipo, 'infantil')) {
            return 'infantil';
        }
        if (str_contains($tipo, 'medio')) {
            return 'medio';
        }
        if (self::ehFund2($tipo)) {
            return 'fund2';
        }
        if (self::ehFund1($tipo) && $tipo !== 'fundamental') {
            return 'fund1';
        }
        $pelaSerie = self::pelaSerie($serie);
        if ($pelaSerie !== null && ($tipo === '' || str_contains($tipo, 'fundamental'))) {
            return $pelaSerie;
        }
        if (self::ehFund1($tipo)) {
            return 'fund1';
        }

        return null;
    }

    /**
     * Lista vazia ou com os quatro segmentos atende todo mundo.
     * Segmento desconhecido não esconde a biblioteca: o aluno escolhe entre as da unidade.
     *
     * @param list<mixed> $segmentos
     */
    public static function atende(array $segmentos, ?string $segmento): bool
    {
        $validos = [];
        foreach ($segmentos as $item) {
            $chave = (string) $item;
            if (in_array($chave, self::CHAVES, true) && !in_array($chave, $validos, true)) {
                $validos[] = $chave;
            }
        }
        if ($validos === [] || count($validos) === count(self::CHAVES)) {
            return true;
        }
        if ($segmento === null || !in_array($segmento, self::CHAVES, true)) {
            return true;
        }

        return in_array($segmento, $validos, true);
    }

    /**
     * @param mixed $json
     * @return list<string>
     */
    public static function lista($json): array
    {
        if (is_array($json)) {
            $itens = $json;
        } else {
            $itens = json_decode((string) $json, true);
        }
        if (!is_array($itens)) {
            return [];
        }
        $saida = [];
        foreach ($itens as $item) {
            $chave = (string) $item;
            if (in_array($chave, self::CHAVES, true)) {
                $saida[] = $chave;
            }
        }

        return $saida;
    }

    private static function ehFund2(string $tipo): bool
    {
        return str_contains($tipo, 'fundamental ii')
            || str_contains($tipo, 'fundamental 2')
            || str_contains($tipo, 'fund 2')
            || str_contains($tipo, 'fund2')
            || str_contains($tipo, 'anos finais');
    }

    private static function ehFund1(string $tipo): bool
    {
        if (self::ehFund2($tipo)) {
            return false;
        }

        return str_contains($tipo, 'fundamental i')
            || str_contains($tipo, 'fundamental 1')
            || str_contains($tipo, 'fund 1')
            || str_contains($tipo, 'fund1')
            || str_contains($tipo, 'anos iniciais')
            || $tipo === 'fundamental';
    }

    private static function pelaSerie(?string $serie): ?string
    {
        $texto = self::normalizar((string) $serie);
        if ($texto === '') {
            return null;
        }
        if (str_contains($texto, 'infantil') || str_contains($texto, 'maternal') || str_contains($texto, 'jardim') || str_contains($texto, 'bercario')) {
            return 'infantil';
        }
        if (!preg_match('/(\d+)/', $texto, $encontrado)) {
            return null;
        }
        $numero = (int) $encontrado[1];
        if ($numero >= 1 && $numero <= 5) {
            return 'fund1';
        }
        if ($numero >= 6 && $numero <= 9) {
            return 'fund2';
        }

        return null;
    }

    private static function normalizar(string $texto): string
    {
        $texto = mb_strtolower(trim($texto));
        $texto = str_replace(['_', '-'], ' ', $texto);
        $de = ['á', 'à', 'â', 'ã', 'é', 'ê', 'í', 'ó', 'ô', 'õ', 'ú', 'ü', 'ç'];
        $para = ['a', 'a', 'a', 'a', 'e', 'e', 'i', 'o', 'o', 'o', 'u', 'u', 'c'];

        return str_replace($de, $para, $texto);
    }
}
