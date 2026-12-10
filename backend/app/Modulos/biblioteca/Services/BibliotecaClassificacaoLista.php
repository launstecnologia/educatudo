<?php

namespace App\Modulos\Biblioteca\Services;

class BibliotecaClassificacaoLista
{
    /** @var array<string, string> */
    private const CORES = [
        'rosa' => '#E85A9B',
        'vermelho' => '#DC2626',
        'azul' => '#2563EB',
        'azul escuro' => '#1E3A8A',
        'azul-escuro' => '#1E3A8A',
        'verde' => '#16A34A',
        'amarelo' => '#EAB308',
        'laranja' => '#EA580C',
        'roxo' => '#7C3AED',
        'lilas' => '#A78BFA',
        'lilás' => '#A78BFA',
        'marrom' => '#92400E',
        'preto' => '#111827',
        'branco' => '#F8FAFC',
        'cinza' => '#6B7280',
        'bege' => '#D6C4A8',
        'dourado' => '#CA8A04',
    ];

    public static function usaCodigo(string $esquema): bool
    {
        return in_array($esquema, ['cdd', 'cdd_cor', 'cdu'], true);
    }

    public static function visivelNoCadastro(array $item, ?int $atualId): bool
    {
        if ((int) ($item['ativo'] ?? 0) === 1) {
            return true;
        }

        return $atualId !== null && $atualId > 0 && (int) ($item['id'] ?? 0) === $atualId;
    }

    public static function rotulo(array $item): string
    {
        $codigo = trim((string) ($item['codigo'] ?? $item['classificacao_codigo'] ?? ''));
        $descricao = trim((string) ($item['descricao'] ?? $item['classificacao_descricao'] ?? ''));
        if ($codigo !== '' && $descricao !== '') {
            return $codigo . ' · ' . $descricao;
        }

        return $descricao !== '' ? $descricao : ($codigo !== '' ? $codigo : '');
    }

    /**
     * @return array{ok: bool, erro: ?string, item: ?array{codigo: ?string, descricao: string, cor_nome: ?string, cor_hex: ?string}}
     */
    public static function montar(string $esquema, ?string $codigo, string $descricao, ?string $corNome, ?string $corHex): array
    {
        $descricao = trim($descricao);
        if ($descricao === '') {
            return self::falha('Informe a descrição.');
        }
        if (mb_strlen($descricao) > 160) {
            return self::falha('A descrição deve ter até 160 caracteres.');
        }

        $codigo = trim((string) $codigo);
        if (!self::usaCodigo($esquema)) {
            $codigo = '';
        } elseif ($codigo === '') {
            return self::falha('Informe o código.');
        } elseif (!preg_match('/^[\p{L}0-9][\p{L}0-9 .\/-]{0,19}$/u', $codigo)) {
            return self::falha('O código usa letras, números, espaço, ponto, barra ou hífen, com até 20 caracteres.');
        }

        $cor = self::combinarCor($corNome, $corHex);
        if (!$cor['ok']) {
            return self::falha((string) $cor['erro']);
        }

        return [
            'ok' => true,
            'erro' => null,
            'item' => [
                'codigo' => $codigo === '' ? null : $codigo,
                'descricao' => $descricao,
                'cor_nome' => $cor['cor_nome'],
                'cor_hex' => $cor['cor_hex'],
            ],
        ];
    }

    /**
     * Uma linha: `código ; descrição ; cor`. No esquema só cor, `descrição ; cor`.
     *
     * @return array{itens: list<array{codigo: ?string, descricao: string, cor_nome: ?string, cor_hex: ?string}>, erros: list<string>}
     */
    public static function interpretar(string $texto, string $esquema): array
    {
        $itens = [];
        $erros = [];
        $linhas = preg_split('/\R/u', $texto) ?: [];
        foreach ($linhas as $indice => $linha) {
            $linha = trim($linha);
            if ($linha === '') {
                continue;
            }
            $partes = array_map(static fn (string $parte): string => trim($parte), explode(';', $linha));
            $numero = $indice + 1;
            $campos = self::camposDaLinha($esquema, $partes);
            if (!$campos['ok']) {
                $erros[] = 'Linha ' . $numero . ': ' . $campos['erro'];
                continue;
            }
            $montado = self::montar($esquema, $campos['codigo'], $campos['descricao'], $campos['cor_nome'], $campos['cor_hex']);
            if (!$montado['ok'] || $montado['item'] === null) {
                $erros[] = 'Linha ' . $numero . ': ' . ($montado['erro'] ?? 'Linha inválida.');
                continue;
            }
            $itens[] = $montado['item'];
        }

        return ['itens' => $itens, 'erros' => $erros];
    }

    /**
     * @param list<string> $partes
     * @return array{ok: bool, erro: ?string, codigo: ?string, descricao: string, cor_nome: ?string, cor_hex: ?string}
     */
    private static function camposDaLinha(string $esquema, array $partes): array
    {
        $vazio = ['ok' => false, 'erro' => null, 'codigo' => null, 'descricao' => '', 'cor_nome' => null, 'cor_hex' => null];
        $quantidade = count($partes);
        if (!self::usaCodigo($esquema) && $quantidade === 2) {
            return ['ok' => true, 'erro' => null, 'codigo' => null, 'descricao' => $partes[0], 'cor_nome' => $partes[1], 'cor_hex' => null];
        }
        if ($quantidade === 2 && self::usaCodigo($esquema)) {
            return ['ok' => true, 'erro' => null, 'codigo' => $partes[0], 'descricao' => $partes[1], 'cor_nome' => null, 'cor_hex' => null];
        }
        if ($quantidade === 3) {
            return ['ok' => true, 'erro' => null, 'codigo' => $partes[0], 'descricao' => $partes[1], 'cor_nome' => $partes[2], 'cor_hex' => null];
        }

        $vazio['erro'] = self::usaCodigo($esquema)
            ? 'Use código ; descrição ; cor.'
            : 'Use descrição ; cor.';

        return $vazio;
    }

    /**
     * @return array{ok: bool, erro: ?string, cor_nome: ?string, cor_hex: ?string}
     */
    private static function combinarCor(?string $corNome, ?string $corHex): array
    {
        $nome = trim((string) $corNome);
        $hex = trim((string) $corHex);
        if ($nome !== '' && preg_match('/^#([0-9A-Fa-f]{6})$/', $nome, $comoHex) === 1 && $hex === '') {
            $hex = '#' . strtoupper($comoHex[1]);
            $nome = '';
        }
        // "Rosa #D86ECC": nome e código da cor no mesmo campo.
        if ($nome !== '' && $hex === '' && preg_match('/^(.*\S)\s+#([0-9A-Fa-f]{6})$/u', $nome, $partes) === 1) {
            $nome = $partes[1];
            $hex = '#' . strtoupper($partes[2]);
        }
        if (str_contains($nome, '#')) {
            return ['ok' => false, 'erro' => 'Use a cor como nome, #RRGGBB ou Nome #RRGGBB.', 'cor_nome' => null, 'cor_hex' => null];
        }
        if ($nome !== '' && mb_strlen($nome) > 30) {
            return ['ok' => false, 'erro' => 'O nome da cor deve ter até 30 caracteres.', 'cor_nome' => null, 'cor_hex' => null];
        }
        if ($hex !== '' && preg_match('/^#[0-9A-Fa-f]{6}$/', $hex) !== 1) {
            return ['ok' => false, 'erro' => 'Use a cor no formato #RRGGBB.', 'cor_nome' => null, 'cor_hex' => null];
        }
        if ($hex !== '') {
            $hex = strtoupper($hex);
        } elseif ($nome !== '') {
            $hex = self::CORES[mb_strtolower($nome)] ?? '';
        }

        return [
            'ok' => true,
            'erro' => null,
            'cor_nome' => $nome === '' ? null : $nome,
            'cor_hex' => $hex === '' ? null : $hex,
        ];
    }

    /**
     * @return array{ok: false, erro: string, item: null}
     */
    private static function falha(string $erro): array
    {
        return ['ok' => false, 'erro' => $erro, 'item' => null];
    }
}
