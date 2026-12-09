<?php

namespace App\Modulos\Fechamento\Services;

/**
 * Nota final de cada saída. Cada método lê o formato da própria tela
 * e chama o cálculo. O boletim Colag não usa esta classe.
 */
final class NotaFinalSaida
{
    /**
     * Geração do boletim: notas e colunas do layout do assistente.
     *
     * @param array<string,mixed> $regra
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function daGeracao(array $regra, array $notas, array $colunas, mixed $rf = null): array
    {
        return self::fechar($regra, LeituraCicloAnual::periodosParaCalculo($notas, $colunas), $rf ?? self::rfFinal($notas, $colunas));
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{media?:mixed,recuperacao?:mixed}> $bimestres
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function daFicha(array $regra, array $bimestres, mixed $rf): array
    {
        $periodos = [];
        foreach ($bimestres as $numero => $bimestre) {
            if (!is_array($bimestre) || !is_numeric($bimestre['media'] ?? null)) {
                continue;
            }
            $periodos[(int) $numero] = [
                'mt' => (float) $bimestre['media'],
                'rec' => isset($bimestre['recuperacao']) && is_numeric($bimestre['recuperacao'])
                    ? (float) $bimestre['recuperacao']
                    : null,
            ];
        }

        return self::fechar($regra, $periodos, $rf);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{mt?:mixed,rec?:mixed}> $periodos
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function daAta(array $regra, array $periodos, mixed $rf): array
    {
        return self::fechar($regra, $periodos, $rf);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{mt?:mixed,media?:mixed,rec?:mixed,recuperacao?:mixed}|float> $medias
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function doHistorico(array $regra, array $medias, mixed $rf): array
    {
        $periodos = [];
        foreach ($medias as $numero => $info) {
            if (is_array($info)) {
                $mt = $info['mt'] ?? $info['media'] ?? null;
                if (!is_numeric($mt)) {
                    continue;
                }
                $rec = $info['rec'] ?? $info['recuperacao'] ?? null;
                $periodos[(int) $numero] = [
                    'mt' => (float) $mt,
                    'rec' => is_numeric($rec) ? (float) $rec : null,
                ];
                continue;
            }
            if (is_numeric($info)) {
                $periodos[(int) $numero] = ['mt' => (float) $info, 'rec' => null];
            }
        }

        return self::fechar($regra, $periodos, $rf);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{nota?:mixed,media?:mixed,recuperacao?:mixed}|float> $celulas
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function doPortal(array $regra, array $celulas, mixed $rf): array
    {
        $bimestres = [];
        foreach ($celulas as $numero => $celula) {
            if (is_array($celula)) {
                $bimestres[(int) $numero] = [
                    'media' => $celula['nota'] ?? $celula['media'] ?? null,
                    'recuperacao' => $celula['recuperacao'] ?? null,
                ];
                continue;
            }
            $bimestres[(int) $numero] = ['media' => $celula, 'recuperacao' => null];
        }

        return self::daFicha($regra, $bimestres, $rf);
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{mt?:mixed,rec?:mixed}> $periodos
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function doFechamento(array $regra, array $periodos, mixed $rf): array
    {
        return self::fechar($regra, $periodos, $rf);
    }

    /**
     * @param list<array<string,mixed>> $componentes
     * @return list<string>
     */
    public static function avisosDeColunas(array $componentes, string $efeito): array
    {
        $avisos = [];
        foreach ($componentes as $coluna) {
            if (!is_array($coluna)) {
                continue;
            }
            $config = is_array($coluna['config'] ?? null) ? $coluna['config'] : [];
            $expr = trim((string) ($coluna['expressao'] ?? $config['expressao'] ?? ''));
            if ($expr === '') {
                continue;
            }
            $aviso = CalculoResultadoService::formulaContradizRegra($expr, $efeito);
            if ($aviso === null) {
                continue;
            }
            $nome = trim((string) ($coluna['nome'] ?? $coluna['codigo'] ?? 'Coluna'));
            $avisos[] = $nome . ': ' . $aviso;
        }

        return $avisos;
    }

    /**
     * @param array<string,mixed> $regra
     * @param array<int,array{mt?:mixed,rec?:mixed}> $periodos
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    private static function fechar(array $regra, array $periodos, mixed $rf): array
    {
        $vazio = ['ma' => null, 'nf' => null, 'codigo' => 'nao_avaliado', 'rotulo' => 'Não avaliado', 'avisos' => []];
        if ($periodos === []) {
            return $vazio;
        }
        if (!isset($regra['rec_final']) && !isset($regra['rec_periodo'])) {
            $regra = CalculoResultadoService::regraDoCadastro($regra);
        }
        $numeros = array_keys($periodos);
        $regra['periodos'] = $numeros !== [] ? max($numeros) : ($regra['periodos'] ?? 1);

        return CalculoResultadoService::fecharMedias($regra, $periodos, $rf);
    }

    /**
     * @param array<string,mixed> $notas
     * @param list<array<string,mixed>> $colunas
     */
    private static function rfFinal(array $notas, array $colunas): mixed
    {
        foreach ($colunas as $col) {
            if (!is_array($col)) {
                continue;
            }
            $grupo = strtolower(trim((string) ($col['layout_group'] ?? '')));
            $tipo = strtolower(trim((string) ($col['layout_type'] ?? '')));
            if ($grupo !== 'final' || ($tipo !== 'rec' && $tipo !== 'recuperacao')) {
                continue;
            }
            $codigo = trim((string) ($col['codigo'] ?? ''));
            if ($codigo !== '' && isset($notas[$codigo]) && is_numeric($notas[$codigo])) {
                return (float) $notas[$codigo];
            }
        }

        return null;
    }
}
