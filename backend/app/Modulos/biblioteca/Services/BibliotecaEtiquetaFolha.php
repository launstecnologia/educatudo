<?php

namespace App\Modulos\Biblioteca\Services;

/**
 * Geometria da folha e o texto de cada etiqueta. Não acessa banco.
 */
class BibliotecaEtiquetaFolha
{
    public static function cc182(): array
    {
        return [
            'nome' => 'Colacril CC182',
            'papel_largura_mm' => 215.9,
            'papel_altura_mm' => 279.4,
            'colunas' => 2,
            'linhas' => 7,
            'etiqueta_largura_mm' => 101.6,
            'etiqueta_altura_mm' => 33.9,
            'margem_sup_mm' => 21.05,
            'margem_esq_mm' => 3.95,
            'espaco_col_mm' => 4.8,
            'espaco_lin_mm' => 0.0,
        ];
    }

    public static function porFolha(array $modelo): int
    {
        return max(1, (int) $modelo['colunas']) * max(1, (int) $modelo['linhas']);
    }

    /**
     * @return array{x: float, y: float}
     */
    public static function canto(array $modelo, int $posicao): array
    {
        $colunas = max(1, (int) $modelo['colunas']);
        $indice = max(1, $posicao) - 1;
        $coluna = $indice % $colunas;
        $linha = intdiv($indice, $colunas);

        return [
            'x' => (float) $modelo['margem_esq_mm'] + $coluna * ((float) $modelo['etiqueta_largura_mm'] + (float) $modelo['espaco_col_mm']),
            'y' => (float) $modelo['margem_sup_mm'] + $linha * ((float) $modelo['etiqueta_altura_mm'] + (float) $modelo['espaco_lin_mm']),
        ];
    }

    /**
     * @param list<int> $ids
     * @return list<list<int|null>>
     */
    /** Máximo de cópias da etiqueta de um mesmo exemplar numa impressão. */
    public const MAX_COPIAS = 10;

    /**
     * Repete cada exemplar marcado pela quantidade pedida (1 a MAX_COPIAS), mantendo a ordem.
     *
     * @param list<int> $ids
     * @param array<int|string, mixed> $quantidades id do exemplar => cópias
     * @return list<int>
     */
    public static function repetir(array $ids, array $quantidades): array
    {
        $saida = [];
        foreach ($ids as $id) {
            $copias = max(1, min(self::MAX_COPIAS, (int) ($quantidades[$id] ?? 1)));
            for ($i = 0; $i < $copias; $i++) {
                $saida[] = (int) $id;
            }
        }

        return $saida;
    }

    public static function paginas(array $ids, int $inicio, int $porFolha): array
    {
        $porFolha = max(1, $porFolha);
        $inicio = max(1, min($porFolha, $inicio));
        $paginas = [];
        $pagina = array_fill(0, $porFolha, null);
        $cursor = $inicio;
        foreach ($ids as $id) {
            if ($cursor > $porFolha) {
                $paginas[] = $pagina;
                $pagina = array_fill(0, $porFolha, null);
                $cursor = 1;
            }
            $pagina[$cursor - 1] = (int) $id;
            $cursor++;
        }
        $paginas[] = $pagina;

        return $paginas;
    }

    public static function cortar(string $texto, int $limite): string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
        if ($texto === '' || mb_strlen($texto) <= $limite) {
            return $texto;
        }

        return rtrim(mb_substr($texto, 0, max(1, $limite - 1))) . '…';
    }

    /**
     * @param array<string, mixed> $exemplar
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    /**
     * Obra sem classificação escolhida recebe a cor da classificação da biblioteca que cobre o
     * seu CDD (mesma regra da sugestão no formulário). A classificação escolhida sempre vale mais.
     *
     * @param array<string, mixed> $exemplar
     * @param list<array<string, mixed>> $classificacoes
     * @return array<string, mixed>
     */
    public static function completarCor(array $exemplar, array $classificacoes): array
    {
        if (trim((string) ($exemplar['classificacao_cor_hex'] ?? '')) !== '' || $classificacoes === []) {
            return $exemplar;
        }
        $id = BibliotecaCddLocal::sugerirId((string) ($exemplar['cdd'] ?? ''), $classificacoes);
        foreach ($classificacoes as $classificacao) {
            if ($id !== null && (int) $classificacao['id'] === $id) {
                $exemplar['classificacao_cor_hex'] = $classificacao['cor_hex'] ?? null;
                $exemplar['classificacao_cor_nome'] = $classificacao['cor_nome'] ?? null;
                break;
            }
        }

        return $exemplar;
    }

    /** Cor da faixa (#RRGGBB) ou '' quando o exemplar não tem cor válida. */
    public static function cor(array $exemplar): string
    {
        $hex = strtoupper(trim((string) ($exemplar['classificacao_cor_hex'] ?? '')));

        return preg_match('/^#[0-9A-F]{6}$/', $hex) === 1 ? $hex : '';
    }

    /** Por que o exemplar vai sair sem faixa de cor ('' quando tem cor). Use depois de completarCor(). */
    public static function motivoSemCor(array $exemplar): string
    {
        if (self::cor($exemplar) !== '') {
            return '';
        }
        if (trim((string) ($exemplar['classificacao_cor_hex'] ?? '')) !== '') {
            return 'Cor inválida na classificação';
        }
        if (trim((string) ($exemplar['classificacao_codigo'] ?? '')) !== '') {
            return 'Classificação da obra sem cor';
        }
        $cdd = trim((string) ($exemplar['cdd'] ?? ''));

        return $cdd === '' ? 'Obra sem classificação nem CDD' : 'Nenhuma classificação com cor cobre o CDD ' . $cdd;
    }

    public static function conteudo(array $exemplar, array $config): array
    {
        $codigo = trim((string) ($exemplar['classificacao_codigo'] ?? ''));
        if ($codigo === '') {
            $codigo = trim((string) ($exemplar['cdd'] ?? ''));
        }
        $lombada = [];
        if ($codigo !== '') {
            $lombada[] = $codigo;
        }
        $cutter = trim((string) ($exemplar['cutter'] ?? ''));
        if ($cutter !== '') {
            $lombada[] = $cutter;
        }
        $ano = trim((string) ($exemplar['ano_publicacao'] ?? ''));
        if ($ano !== '') {
            $lombada[] = $ano;
        }
        $lombada[] = 'EX:' . max(1, (int) ($exemplar['numero_exemplar'] ?? 1));
        if ((int) ($config['imprimir_nome_cor'] ?? 0) === 1) {
            $cor = trim((string) ($exemplar['classificacao_cor_nome'] ?? ''));
            if ($cor !== '') {
                $lombada[] = mb_strtoupper($cor);
            }
        }
        $cabeca = [];
        if ((int) ($config['mostrar_nome_escola'] ?? 1) === 1) {
            $nome = trim((string) ($config['nome_escola'] ?? ''));
            if ($nome !== '') {
                $cabeca[] = $nome;
            }
        }
        if ((int) ($config['mostrar_nome_biblioteca'] ?? 1) === 1) {
            $nome = trim((string) ($config['nome_biblioteca'] ?? ''));
            if ($nome !== '') {
                $cabeca[] = $nome;
            }
        }
        $faixa = (int) ($config['mostrar_faixa_cor'] ?? 1) === 1 ? self::cor($exemplar) : '';
        $barras = trim((string) ($exemplar['codigo_barras'] ?? ''));
        if ($barras === '') {
            $barras = trim((string) ($exemplar['tombo'] ?? ''));
        }

        return [
            'lombada' => $lombada,
            'faixa' => $faixa,
            'cabeca' => $cabeca,
            'titulo' => self::cortar((string) ($exemplar['titulo'] ?? ''), 46),
            'autor' => self::cortar((string) ($exemplar['autor_entrada'] ?? ''), 46),
            'barras' => $barras,
            'tombo' => (string) ($exemplar['tombo'] ?? ''),
            'logo' => (int) ($config['mostrar_logo'] ?? 1) === 1,
        ];
    }
}
