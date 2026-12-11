<?php

namespace App\Modulos\Boletins\Services;

use App\Core\Database;
use App\Core\LayoutHelper;
use App\Modulos\Fechamento\Services\CalculoResultadoService;

/**
 * Decisão 26 (Item 2, 11/12/2026): o status do período no boletim. Fonte única de quem desenha o
 * boletim (ficha da Vida escolar, portal e app pelo layout; boletim gerado pela regra).
 *
 * - Modo por ano letivo do boletim (nunca pela data de hoje): nenhum, rodapé ou coluna.
 * - Sem escolha da escola: o padrão de hoje (coluna) até o ano anterior a
 *   'boletim_status_periodo_sem_desde' (migração: 2027); daí em diante, nenhum.
 * - Layout personalizado fica como está, em qualquer ano (quem decide é o chamador).
 * - A coluna final (resultado do ano) não muda.
 */
class StatusPeriodoBoletim
{
    public const MODOS = [
        'nenhum' => 'Não mostrar',
        'rodape' => 'No rodapé',
        'coluna' => 'Em coluna',
    ];
    /**
     * Ajuste 1 (parecer da volta 3): o boletim gerado pela regra (motor de colunas, PDF que a família
     * recebe) ainda não desenha o rodapé. Até desenhar, a Configuração do boletim não oferece "No rodapé".
     */
    public const MODOS_NO_GERADO = [
        'nenhum' => 'Não mostrar',
        'coluna' => 'Em coluna',
    ];
    public const CHAVE_DESDE = 'boletim_status_periodo_sem_desde';

    /**
     * Opções da Configuração do boletim: as do boletim gerado e, se o ano já tem "No rodapé"
     * gravado, essa também, com o aviso de que o PDF gerado não mostra o rodapé.
     *
     * @return array<string,string>
     */
    public static function opcoesDoGerado(?string $escolhido): array
    {
        $opcoes = self::MODOS_NO_GERADO;
        if ($escolhido === 'rodape') {
            $opcoes['rodape'] = 'No rodapé (só na ficha e no portal; o PDF gerado não mostra)';
        }

        return $opcoes;
    }

    /** Valor que a Configuração do boletim aceita gravar: "No rodapé" só se o ano já tinha. */
    public static function aceitoNoGerado(string $modo, ?string $escolhido): string
    {
        return isset(self::opcoesDoGerado($escolhido)[$modo]) ? $modo : '';
    }

    public static function chave(int $ano): string
    {
        return 'boletim_status_periodo_' . $ano;
    }

    /** A regra, sem banco. */
    public static function modoPelosDados(?string $escolhido, int $ano, string $desde): string
    {
        if ($escolhido !== null && isset(self::MODOS[$escolhido])) {
            return $escolhido;
        }
        if ($desde !== '' && ctype_digit($desde) && $ano >= (int) $desde) {
            return 'nenhum';
        }

        return 'coluna';
    }

    public static function modo(int $ano): string
    {
        if (!\App\Core\PadraoEduca::ativo()) {
            return 'coluna'; // escola sem o padrão Educa: o boletim como era
        }
        return self::modoPelosDados(self::escolhido($ano), $ano, self::desde());
    }

    /** O que a escola gravou para o ano (null = padrão). */
    public static function escolhido(int $ano): ?string
    {
        try {
            $v = (string) LayoutHelper::get(self::chave($ano), '');
        } catch (\Throwable $e) {
            $v = '';
        }

        return isset(self::MODOS[$v]) ? $v : null;
    }

    public static function desde(): string
    {
        try {
            return (string) LayoutHelper::get(self::CHAVE_DESDE, '');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** Texto do padrão do ano, para a tela. */
    public static function textoDoPadrao(int $ano): string
    {
        return self::MODOS[self::modoPelosDados(null, $ano, self::desde())];
    }

    public static function salvar(int $ano, string $modo): void
    {
        $valor = isset(self::MODOS[$modo]) ? $modo : '';
        Database::getInstance()->query(
            'INSERT INTO config_layout (config_key, config_value) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)',
            ['k' => self::chave($ano), 'v' => $valor]
        );
        LayoutHelper::invalidateCache();
    }

    /**
     * Boletim gerado pela regra (colunas "resultado" fora do grupo final): a coluna de período foi
     * posta pela escola (o assistente só cria a final), então segue o que estava, salvo quando a
     * escola escolheu "não mostrar" ou "no rodapé" para o ano. Lê também usar_resultado_aprovacao.
     */
    public static function colunaDoPeriodoNoGerado(bool $usarResultadoAprovacao, int $ano): bool
    {
        if (!$usarResultadoAprovacao) {
            return false;
        }
        $escolhido = self::escolhido($ano);

        return $escolhido === null || $escolhido === 'coluna';
    }

    /**
     * Tira a peça "situação" dos períodos (nunca a final) quando o modo não é coluna; no rodapé,
     * devolve os períodos que vão para o rodapé (número => nome da faixa).
     *
     * @param list<array{nome:string,colunas:list<array{codigo:string,nome:string,peca:string,periodo:int}>}> $faixas
     * @return array{0:list<array<string,mixed>>,1:array<int,string>}
     */
    public static function aplicarNasFaixas(array $faixas, string $modo): array
    {
        if ($modo === 'coluna') {
            return [$faixas, []];
        }
        $rodape = [];
        $out = [];
        foreach ($faixas as $faixa) {
            $colunas = [];
            foreach ((array) ($faixa['colunas'] ?? []) as $c) {
                if (($c['peca'] ?? '') === 'situacao' && (int) ($c['periodo'] ?? 0) > 0) {
                    if ($modo === 'rodape') {
                        $rodape[(int) $c['periodo']] = (string) ($faixa['nome'] ?? '');
                    }
                    continue;
                }
                $colunas[] = $c;
            }
            if ($colunas !== []) {
                $faixa['colunas'] = $colunas;
                $out[] = $faixa;
            }
        }

        return [$out, $rodape];
    }

    /**
     * Rodapé: uma linha por período, com as matérias abaixo da média no período. O nome da situação
     * vem da mesma fonte das colunas (CalculoResultadoService::situacaoDaNota).
     *
     * @param array<string,array<int,float|null>> $mediasPorMateria nome da matéria => [período => média]
     * @param array<int,string> $periodos número => nome do período
     * @return list<string>
     */
    public static function linhasDoRodape(array $mediasPorMateria, float $minima, array $periodos): array
    {
        $out = [];
        foreach ($periodos as $n => $nome) {
            $abaixo = [];
            $comNota = 0;
            foreach ($mediasPorMateria as $materia => $medias) {
                $nota = $medias[$n] ?? null;
                if ($nota === null) {
                    continue;
                }
                $comNota++;
                $sit = CalculoResultadoService::situacaoDaNota((float) $nota, $minima, (int) $n);
                if ($sit['aprovado'] === false) {
                    $abaixo[] = (string) $materia;
                }
            }
            if ($comNota === 0) {
                continue;
            }
            $texto = CalculoResultadoService::situacaoDaNota(0.0, max($minima, 0.01), (int) $n)['texto'];
            $out[] = $abaixo === []
                ? $nome . ': todas as matérias atingiram a média.'
                : $nome . ' · ' . $texto . ': ' . implode(', ', $abaixo) . '.';
        }

        return $out;
    }
}
