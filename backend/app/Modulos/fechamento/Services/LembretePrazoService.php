<?php

namespace App\Modulos\Fechamento\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\PeriodoLetivo;

/**
 * Decisões 24 e 28 (Item 2): avisos da data de corte.
 *
 * - Lembrete ao professor 2 dias antes do corte, listando o que falta (alunos sem nota em cada
 *   avaliação do período, aulas sem chamada). Sem pendência, sem lembrete.
 * - No deploy (primeira execução depois da migração): aviso à coordenação e à direção com o
 *   período em curso, o prazo calculado e o link para os prazos. Uma vez só.
 */
class LembretePrazoService
{
    public const DIAS_ANTES = 2;
    public const CHAVE_AVISO_DEPLOY = 'prazo_lancamento_aviso_enviado';

    private Database $db;
    /** @var null|callable(int,int,string,string):array<int,list<string>> */
    private $pendencias;
    /** @var null|callable(string,string,list<array{tipo:string,id:int}>,string):void */
    private $notificar;

    public function __construct(?Database $db = null, ?callable $pendencias = null, ?callable $notificar = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->pendencias = $pendencias;
        $this->notificar = $notificar;
    }

    /**
     * Períodos do ano cujo corte cai daqui a DIAS_ANTES dias.
     *
     * @param array<int,array{data:?string}> $prazos por número do período
     * @return list<int>
     */
    public static function periodosParaLembrar(array $prazos, string $hoje): array
    {
        $alvo = date('Y-m-d', strtotime($hoje . ' +' . self::DIAS_ANTES . ' days'));
        $out = [];
        foreach ($prazos as $n => $p) {
            if (($p['data'] ?? null) === $alvo) {
                $out[] = (int) $n;
            }
        }

        return $out;
    }

    /** @return int quantos professores receberam o lembrete */
    public function lembrar(string $hoje): int
    {
        $ano = (int) substr($hoje, 0, 4);
        $enviados = 0;
        foreach ([$ano, $ano - 1] as $a) {
            $tipo = (string) (PeriodoLetivo::doAno($a)['tipo'] ?? PeriodoLetivo::tipoPadrao());
            $prazos = [];
            for ($n = 1, $q = PeriodoLetivo::quantidade($tipo); $n <= $q; $n++) {
                $prazos[$n] = PeriodoLetivo::prazo($a, $n);
            }
            foreach (self::periodosParaLembrar($prazos, $hoje) as $n) {
                $intervalo = PeriodoLetivo::intervalo($a, $n);
                $porProfessor = $this->pendencias !== null
                    ? ($this->pendencias)($a, $n, (string) $intervalo['inicio'], (string) $intervalo['fim'])
                    : $this->pendenciasDoPeriodo($a, $n, (string) $intervalo['inicio'], min((string) $intervalo['fim'], $hoje));
                $nome = ResultadoHomologacaoService::rotuloDoPeriodo($tipo, $n) . ' de ' . $a;
                $data = date('d/m/Y', strtotime((string) $prazos[$n]['data']));
                foreach ($porProfessor as $professorId => $itens) {
                    if ($itens === []) {
                        continue;
                    }
                    $this->enviar(
                        'Prazo de lançamento: ' . $nome . ' até ' . $data,
                        "O prazo de lançamento do {$nome} termina em {$data}. Falta lançar:\n- " . implode("\n- ", $itens),
                        [['tipo' => 'professores', 'id' => (int) $professorId]],
                        '/professor/diarios'
                    );
                    $enviados++;
                }
            }
        }

        return $enviados;
    }

    /**
     * O que falta lançar no período, por professor: alunos sem nota em cada avaliação (bloco) do
     * período e aulas da grade sem chamada até hoje.
     *
     * @return array<int,list<string>>
     */
    public function pendenciasDoPeriodo(int $ano, int $periodo, string $inicio, string $ate): array
    {
        $out = [];
        $rows = $this->db->fetchAll(
            "SELECT pbp.professor_id, pb.id AS bloco_id, pb.titulo AS bloco_nome, pbt.turma_id, t.nome AS turma_nome,
                    pbp.materia_id, m.nome AS materia_nome,
                    (SELECT COUNT(*) FROM alunos a WHERE a.turma_id = pbt.turma_id AND a.ativo = 1) AS alunos,
                    (SELECT COUNT(DISTINCT n.aluno_id) FROM provas_blocos_notas_lancadas n
                      WHERE n.bloco_id = pb.id AND n.turma_id = pbt.turma_id AND n.materia_id = pbp.materia_id AND n.nota IS NOT NULL) AS com_nota
             FROM provas_blocos pb
             INNER JOIN provas_blocos_professores pbp ON pbp.bloco_id = pb.id AND pbp.professor_id IS NOT NULL
             INNER JOIN provas_blocos_turmas pbt ON pbt.bloco_id = pb.id
             INNER JOIN grade_horaria gh ON gh.turma_id = pbt.turma_id AND gh.materia_id = pbp.materia_id AND gh.professor_id = pbp.professor_id
             INNER JOIN turmas t ON t.id = pbt.turma_id
             INNER JOIN materias m ON m.id = pbp.materia_id
             WHERE pb.ano_letivo = :ano AND pb.bimestre = :periodo AND pb.deleted_at IS NULL AND pb.ativo = 1
             GROUP BY pbp.professor_id, pb.id, pbt.turma_id, pbp.materia_id",
            ['ano' => $ano, 'periodo' => $periodo]
        ) ?: [];
        foreach ($rows as $r) {
            $faltam = (int) $r['alunos'] - (int) $r['com_nota'];
            if ($faltam > 0) {
                $out[(int) $r['professor_id']][] = sprintf('%s (%d) · %s · %s: %d aluno(s) sem nota', $r['turma_nome'], $ano, $r['materia_nome'], $r['bloco_nome'], $faltam);
            }
        }
        if ($ate >= $inicio) {
            $aulas = [];
            foreach ((new \App\Modulos\Diario\Models\ClassDiary())->aulasPendentes($inicio, $ate) as $a) {
                $k = (int) $a['professor_id'] . '|' . ($a['turma_nome'] ?? '') . '|' . ($a['materia_nome'] ?? '');
                $aulas[$k] = ($aulas[$k] ?? 0) + 1;
            }
            foreach ($aulas as $k => $qtd) {
                [$prof, $turma, $materia] = explode('|', $k, 3);
                $out[(int) $prof][] = sprintf('%s (%d) · %s: %d aula(s) sem chamada', $turma, $ano, $materia, $qtd);
            }
        }

        return $out;
    }

    /**
     * Decisão 28: aviso do deploy à coordenação e à direção, uma vez só.
     *
     * @return bool se enviou agora
     */
    public function avisarDeploy(string $hoje): bool
    {
        if (\App\Core\LayoutHelper::get(self::CHAVE_AVISO_DEPLOY, '') !== '' || \App\Core\LayoutHelper::get('prazo_lancamento_desde', '') === '') {
            return false;
        }
        $texto = self::textoDoAvisoDeDeploy((int) substr($hoje, 0, 4), $hoje);
        $destinos = array_map(
            static fn (array $u): array => ['tipo' => 'usuarios', 'id' => (int) $u['id']],
            $this->db->fetchAll("SELECT id FROM usuarios WHERE perfil_admin IN ('coordenador','diretor') AND ativo = 1") ?: []
        );
        if ($destinos !== []) {
            $this->enviar('Data de corte do lançamento ligada', $texto, $destinos, '/admin/fechamento/prazos');
        }
        $this->db->query(
            'INSERT INTO config_layout (config_key, config_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)',
            ['k' => self::CHAVE_AVISO_DEPLOY, 'v' => $hoje]
        );
        \App\Core\LayoutHelper::invalidateCache();
        Logger::info('Aviso da data de corte enviado a ' . count($destinos) . ' usuário(s) da coordenação e direção');

        return true;
    }

    public static function textoDoAvisoDeDeploy(int $ano, string $hoje): string
    {
        $tipo = (string) (PeriodoLetivo::doAno($ano)['tipo'] ?? PeriodoLetivo::tipoPadrao());
        $n = PeriodoLetivo::numeroDaData($ano, $hoje);
        $nome = ResultadoHomologacaoService::rotuloDoPeriodo($tipo, max(1, $n)) . ' de ' . $ano;
        $prazo = PeriodoLetivo::prazo($ano, max(1, $n));
        $quando = $prazo['data'] !== null ? date('d/m/Y', strtotime((string) $prazo['data'])) : 'sem corte';

        return "A partir de hoje, notas, chamada e faltas de cada período só são aceitas até o prazo de lançamento. "
            . "Período em curso: {$nome}, prazo {$quando}"
            . ($prazo['origem'] === 'padrao' ? ' (término + 7 dias)' : '')
            . ". Os períodos que já tinham terminado ficam sem corte. Você muda o prazo no cadastro do Ano Letivo e libera "
            . "turma e matéria com uma exceção em Fechamento › Prazos de lançamento.";
    }

    /** @param list<array{tipo:string,id:int}> $destinos */
    private function enviar(string $titulo, string $texto, array $destinos, string $url): void
    {
        if ($this->notificar !== null) {
            ($this->notificar)($titulo, $texto, $destinos, $url);
            return;
        }
        $id = (int) $this->db->insert(
            "INSERT INTO notificacoes (tipo_conteudo, tipos_conteudo, titulo, conteudo, enviado_por, tipo_enviador, perfil_enviador, prioridade, data_envio, ativo, destino_url)
             VALUES ('texto', 'texto', :titulo, :conteudo, 0, 'admin', 'coordenador', 'alta', NOW(), 1, :url)",
            ['titulo' => $titulo, 'conteudo' => $texto, 'url' => $url]
        );
        foreach ($destinos as $d) {
            $this->db->insert(
                'INSERT INTO notificacoes_destinatarios (notificacao_id, tipo_destinatario, destinatario_id) VALUES (:n, :t, :d)',
                ['n' => $id, 't' => $d['tipo'], 'd' => $d['id']]
            );
        }
    }
}
