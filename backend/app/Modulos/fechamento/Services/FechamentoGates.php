<?php

namespace App\Modulos\Fechamento\Services;
/**
 * Gates de Avaliação / geração oficial (sem I/O — testável sem banco).
 */
class FechamentoGates
{
    public static function mensagemAvaliacaoSemModelo(): string
    {
        return 'Selecione em qual modelo esta avaliação entra. Cadastre o modelo em Acadêmico → Modelo de Boletim.';
    }

    public static function mensagemQuadroInvalido(): string
    {
        return 'O Quadro de Notas escolhido não existe nesta escola ou está inativo.';
    }

    /**
     * @return list<string>
     */
    public static function errosSalvarAvaliacao(int $boletimId, int $quadroId): array
    {
        $erros = [];
        if ($boletimId <= 0) {
            $erros[] = self::mensagemAvaliacaoSemModelo();
        }
        return $erros;
    }

    /**
     * @return array{ok:bool,bloqueios:list<string>}
     */
    public static function diagnosticarGeracao(
        int $boletimId,
        int $quadroId,
        int $regraAprovacaoId,
        bool $modeloEncontrado = true,
        bool $quadroAtivo = true
    ): array {
        $bloqueios = [];
        if ($boletimId <= 0) {
            $bloqueios[] = 'Vincule a avaliação a um Modelo de Boletim antes de gerar.';
        } elseif (!$modeloEncontrado) {
            $bloqueios[] = 'O Modelo de Boletim vinculado não foi encontrado.';
        } elseif ($regraAprovacaoId <= 0) {
            $bloqueios[] = 'Vincule uma Regra de Aprovação ao Modelo de Boletim antes do fechamento.';
        }

        if ($quadroId > 0 && !$quadroAtivo) {
            $bloqueios[] = self::mensagemQuadroInvalido();
        }

        return [
            'ok' => $bloqueios === [],
            'bloqueios' => $bloqueios,
        ];
    }

    public static function mensagemChamadasPendentes(int $quantidade): string
    {
        $quantidade = max(0, $quantidade);
        return 'Há ' . $quantidade . ' chamada(s) vencida(s) sem diário.';
    }

    /**
     * Situações de processo — não entram no snapshot oficial.
     *
     * @return list<string>
     */
    public static function situacoesProcessuais(): array
    {
        return ['recuperacao', 'exame_final', 'resultado_pendente', 'em_andamento'];
    }

    public static function situacaoPermiteHomologar(string $situacao): bool
    {
        $situacao = strtolower(trim($situacao));
        if ($situacao === '') {
            return false;
        }
        return !in_array($situacao, self::situacoesProcessuais(), true);
    }

    public static function mensagemResultadoNaoOficial(): string
    {
        return 'Homologação só fecha aluno com resultado definitivo: aprovado ou reprovado (ou situação especial já resolvida). Recuperação e exame final precisam ser concluídos antes.';
    }

    public static function mensagemAlunosEmRecuperacao(int $quantidade): string
    {
        $quantidade = max(0, $quantidade);
        $n = $quantidade === 1 ? '1 aluno' : $quantidade . ' alunos';
        return 'Há ' . $n . ' em recuperação ou exame final. O período só homologa quando cada um estiver aprovado ou reprovado.';
    }

    /**
     * Conferir turma não inicia fechamento. As pendências críticas já consideram a regra da escola.
     *
     * @param array<string,mixed> $resumo
     * @return list<string>
     */
    public static function errosIniciarFechamento(array $resumo): array
    {
        $erros = [];
        $total = (int) ($resumo['total'] ?? 0);
        $pend = (int) ($resumo['pendencias'] ?? 0);
        $rec = (int) ($resumo['recuperacao'] ?? 0);
        if ($total <= 0) {
            $erros[] = 'Nenhum aluno nesta turma.';
        }
        if ($rec > 0) {
            $erros[] = self::mensagemAlunosEmRecuperacao($rec);
        } elseif ($pend > 0) {
            $erros[] = 'Há ' . $pend . ' pendência(s) crítica(s). Resolva antes de iniciar o fechamento.';
        }
        return $erros;
    }

    public static function pendenciaFrequencia(array $config, ?float $percentual): ?string
    {
        if (empty($config['exigir_frequencia'])) {
            return null;
        }
        if (!isset($config['chamadas_pendentes'])) {
            return 'Não foi possível conferir as chamadas';
        }
        if ((int) $config['chamadas_pendentes'] > 0) {
            return $percentual === null ? 'Frequência indefinida e chamadas pendentes' : 'Chamadas pendentes';
        }
        return $percentual === null ? 'Frequência indefinida' : null;
    }

    public static function rotuloPendenciaProcessual(string $situacao): string
    {
        return match (strtolower(trim($situacao))) {
            'exame_final' => 'Exame final pendente',
            'resultado_pendente' => 'Resultado pendente',
            default => 'Recuperação em andamento',
        };
    }
}

if (!class_exists('FechamentoGates', false) && class_exists(__NAMESPACE__ . '\\FechamentoGates', false)) {
    class_alias(__NAMESPACE__ . '\\FechamentoGates', 'FechamentoGates');
}
