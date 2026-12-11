<?php

namespace App\Modulos\Fechamento\Services;

use App\Core\Database;
use App\Core\Logger;

/**
 * Decisão 27 (Item 2, 11/12/2026): a lista da recuperação do período.
 *
 * - Quem decide é a média do período da Regra de Aprovação, antes da recuperação (MT, com o
 *   arredondamento da regra), abaixo da mínima da regra: abaixoDaMediaNoPeriodo().
 *   A "Média do Ciclo" do boletim é só informação.
 * - Só os eventos novos têm lista automática (eventos_avaliativos.lista_automatica = 1).
 * - Regra 1: quem tem nota de recuperação lançada não sai sozinho; se a média subir, fica com a
 *   marca "acima da média após correção" e a coordenação decide.
 * - Regra 2: pôr ou tirar à mão pede motivo e vai para o log (eventos_avaliativos_alunos_log).
 * - Regra 3: período homologado congela a lista.
 */
class RecuperacaoDoPeriodoService
{
    public const MARCA_ACIMA = 'acima_apos_correcao';
    public const TEXTO_MARCA_ACIMA = 'acima da média após correção';
    public const PREFIXO_AUTOMATICO = 'Automático: ';

    private ?Database $db;
    private ?ResultadoHomologacaoService $homologacao;

    public function __construct(?Database $db = null, ?ResultadoHomologacaoService $homologacao = null)
    {
        $this->db = $db;
        $this->homologacao = $homologacao;
    }

    /**
     * A média do período de cada aluno e matéria, pela linha do fechamento anual (fonte única).
     *
     * @param list<array<string,mixed>> $linhas linhas de ResultadoHomologacaoService::previewTurma(…, 'ano', 0)
     * @return array<string,array{aluno_id:int,materia_id:int,media:float,minima:float,abaixo:bool}> chave "aluno|matéria"
     */
    public static function mediasPelasLinhas(array $linhas, int $periodo): array
    {
        $out = [];
        foreach ($linhas as $linha) {
            $aluno = is_array($linha['aluno'] ?? null) ? $linha['aluno'] : [];
            $alunoId = (int) ($aluno['id'] ?? 0);
            if ($alunoId <= 0 || !empty($aluno['transferido'])
                || CalculoResultadoService::situacaoSemCalculo((string) ($linha['situacao'] ?? ''))) {
                continue;
            }
            $regra = is_array($linha['regra'] ?? null) ? $linha['regra'] : [];
            $calc = is_array($regra['calculo'] ?? null) ? $regra['calculo'] : CalculoResultadoService::regraDoCadastro([]);
            $minima = $regra['media_minima'] ?? ($linha['nota_minima'] ?? null);
            if (!is_numeric($minima)) {
                continue;
            }
            foreach ((array) ($linha['componentes'] ?? []) as $c) {
                $materiaId = (int) ($c['materia_id'] ?? 0);
                $sit = (string) ($c['situacao'] ?? '');
                if ($materiaId <= 0 || $sit === 'coberta_mae' || !empty($c['situacao_especial'])) {
                    continue;
                }
                $mt = $c['mts_periodo'][$periodo] ?? ($c['periodos'][$periodo]['mt'] ?? null);
                if (!is_numeric($mt)) {
                    continue;
                }
                $media = (float) CalculoResultadoService::arredondarMedia((float) $mt, $calc);
                $out[$alunoId . '|' . $materiaId] = [
                    'aluno_id' => $alunoId,
                    'materia_id' => $materiaId,
                    'media' => $media,
                    'minima' => (float) $minima,
                    'abaixo' => $media < (float) $minima,
                    'casas' => (int) ($calc['casas'] ?? 1),
                ];
            }
        }

        return $out;
    }

    /**
     * Fonte única da decisão 27: quem está abaixo da média no período, antes da recuperação.
     *
     * @return array<string,array{aluno_id:int,materia_id:int,media:float,minima:float,abaixo:bool}>
     */
    public function abaixoDaMediaNoPeriodo(int $turmaId, int $ano, int $periodo): array
    {
        return array_filter($this->mediasDoPeriodo($turmaId, $ano, $periodo), static fn (array $m): bool => $m['abaixo']);
    }

    /** @return array<string,array{aluno_id:int,materia_id:int,media:float,minima:float,abaixo:bool}> */
    public function mediasDoPeriodo(int $turmaId, int $ano, int $periodo): array
    {
        if ($turmaId <= 0 || $ano <= 0 || $periodo <= 0) {
            return [];
        }
        $preview = ($this->homologacao ??= new ResultadoHomologacaoService())->previewTurma($turmaId, $ano, 'ano', 0, false);

        return self::mediasPelasLinhas((array) ($preview['linhas'] ?? []), $periodo);
    }

    /**
     * A regra da lista automática, sem banco.
     *
     * @param array<string,array<string,mixed>> $abaixo chave => média (abaixoDaMediaNoPeriodo)
     * @param array<string,string> $atuais chave => motivo gravado
     * @param array<string,bool> $comNota chave com nota de recuperação lançada no evento
     * @param array<string,bool> $tiradosAMao chave tirada pela coordenação (com motivo, no log)
     * @return array{lista:array<string,array{motivo:string,marca:?string}>,entraram:list<string>,sairam:list<string>}
     */
    public static function sincronizar(array $abaixo, array $atuais, array $comNota, array $tiradosAMao): array
    {
        $lista = [];
        foreach ($atuais as $chave => $motivo) {
            $automatico = str_starts_with((string) $motivo, self::PREFIXO_AUTOMATICO);
            if (isset($abaixo[$chave]) || isset($comNota[$chave]) || !$automatico) {
                // Regra 1: com nota lançada não sai sozinho; posto à mão (com motivo) também fica.
                $lista[$chave] = [
                    'motivo' => (string) $motivo,
                    'marca' => !isset($abaixo[$chave]) && isset($comNota[$chave]) ? self::MARCA_ACIMA : null,
                ];
            }
        }
        foreach ($abaixo as $chave => $m) {
            if (!isset($lista[$chave]) && !isset($tiradosAMao[$chave])) {
                $lista[$chave] = [
                    'motivo' => self::PREFIXO_AUTOMATICO . 'média do período ' . self::fmt((float) ($m['media'] ?? 0), (int) ($m['casas'] ?? 1)) . ' abaixo da mínima ' . self::fmt((float) ($m['minima'] ?? 0), (int) ($m['casas'] ?? 1)),
                    'marca' => null,
                ];
            }
        }

        return [
            'lista' => $lista,
            'entraram' => array_values(array_diff(array_keys($lista), array_keys($atuais))),
            'sairam' => array_values(array_diff(array_keys($atuais), array_keys($lista))),
        ];
    }

    /**
     * Ajuste 3 (regra 3 da decisão 27): a lista congela por turma. Os pares dos alunos de turma
     * homologada ficam como estão; os das outras turmas seguem a conta (sincronizar).
     *
     * @param array<string,array<string,mixed>> $abaixo só das turmas abertas
     * @param array<string,string> $atuais
     * @param array<string,bool> $comNota
     * @param array<string,bool> $tiradosAMao
     * @param array<int,bool> $alunosCongelados alunos das turmas homologadas
     * @return array{lista:array<string,array{motivo:string,marca:?string}>,entraram:list<string>,sairam:list<string>}
     */
    public static function sincronizarPorTurma(array $abaixo, array $atuais, array $comNota, array $tiradosAMao, array $alunosCongelados): array
    {
        $congelados = [];
        $abertos = [];
        foreach ($atuais as $chave => $motivo) {
            if (isset($alunosCongelados[(int) explode('|', (string) $chave, 2)[0]])) {
                $congelados[$chave] = ['motivo' => (string) $motivo, 'marca' => null];
            } else {
                $abertos[$chave] = $motivo;
            }
        }
        $abaixoAbertos = array_filter(
            $abaixo,
            static fn ($k): bool => !isset($alunosCongelados[(int) explode('|', (string) $k, 2)[0]]),
            ARRAY_FILTER_USE_KEY
        );
        $r = self::sincronizar($abaixoAbertos, $abertos, $comNota, $tiradosAMao);
        $r['lista'] = $congelados + $r['lista'];

        return $r;
    }

    /**
     * Pares que mudaram (entraram ou saíram) e são de aluno de turma homologada: a mudança à mão é recusada.
     *
     * @param list<string> $antes
     * @param list<string> $depois
     * @param array<int,bool> $alunosCongelados
     * @return list<string>
     */
    public static function mudancasEmTurmaCongelada(array $antes, array $depois, array $alunosCongelados): array
    {
        $mudou = array_merge(array_diff($antes, $depois), array_diff($depois, $antes));

        return array_values(array_filter(
            $mudou,
            static fn (string $k): bool => isset($alunosCongelados[(int) explode('|', $k, 2)[0]])
        ));
    }

    /**
     * Mudança feita à mão (regra 2): o que entra e o que sai precisa de motivo. Devolve o erro, ou null.
     *
     * @param list<string> $antes chaves gravadas
     * @param list<string> $depois chaves pedidas
     */
    public static function validarMudancaManual(array $antes, array $depois, string $motivo): ?string
    {
        $mudou = array_diff($antes, $depois) !== [] || array_diff($depois, $antes) !== [];
        if ($mudou && trim($motivo) === '') {
            return 'Para pôr ou tirar aluno da recuperação, informe o motivo.';
        }

        return null;
    }

    /** @return array<string,bool> */
    public function comNotaNoEvento(int $eventoId): array
    {
        $rows = $this->db()->fetchAll(
            'SELECT DISTINCT n.aluno_id, n.materia_id
             FROM provas_blocos_notas_lancadas n
             INNER JOIN provas_blocos pb ON pb.id = n.bloco_id
             WHERE pb.evento_avaliativo_id = :e AND n.nota IS NOT NULL',
            ['e' => $eventoId]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['aluno_id'] . '|' . (int) $r['materia_id']] = true;
        }

        return $out;
    }

    /** @return array<string,bool> */
    public function tiradosAMao(int $eventoId): array
    {
        if (!$this->temLog()) {
            return [];
        }
        $out = [];
        foreach ($this->db()->fetchAll(
            'SELECT aluno_id, materia_id, acao FROM eventos_avaliativos_alunos_log WHERE evento_id = :e ORDER BY id',
            ['e' => $eventoId]
        ) ?: [] as $r) {
            $chave = (int) $r['aluno_id'] . '|' . (int) $r['materia_id'];
            if ($r['acao'] === 'tirado') {
                $out[$chave] = true;
            } elseif ($r['acao'] === 'posto') {
                unset($out[$chave]);
            }
        }

        return $out;
    }

    public function registrar(int $eventoId, string $chave, string $acao, string $motivo, int $usuarioId): void
    {
        [$alunoId, $materiaId] = array_map('intval', explode('|', $chave, 2) + [1 => 0]);
        if ($this->temLog()) {
            $this->db()->insert(
                'INSERT INTO eventos_avaliativos_alunos_log (evento_id, aluno_id, materia_id, acao, motivo, usuario_id)
                 VALUES (:e, :a, :m, :acao, :motivo, :u)',
                ['e' => $eventoId, 'a' => $alunoId, 'm' => $materiaId, 'acao' => $acao, 'motivo' => $motivo, 'u' => $usuarioId ?: null]
            );
        }
        Logger::info(sprintf('Recuperação do evento %d: aluno %d, matéria %d %s. Motivo: %s', $eventoId, $alunoId, $materiaId, $acao, $motivo));
    }

    private static function fmt(float $v, int $casas): string
    {
        return number_format($v, max(0, $casas), ',', '');
    }

    private function db(): Database
    {
        return $this->db ??= Database::getInstance();
    }

    private function temLog(): bool
    {
        try {
            return (bool) $this->db()->fetch("SHOW TABLES LIKE 'eventos_avaliativos_alunos_log'");
        } catch (\Throwable $e) {
            return false;
        }
    }
}
