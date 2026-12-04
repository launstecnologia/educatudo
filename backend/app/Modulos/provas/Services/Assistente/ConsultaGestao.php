<?php

namespace App\Modulos\Provas\Services\Assistente;

use App\Core\Database;
use App\Core\AdminPermissionMatrix;
use App\Dominio\Escola\Services\GradeHorariaLeitura;

/** Leituras do tenant atual. O modelo escolhe dimensões, nunca SQL ou tabelas. */
final class ConsultaGestao
{
    public static function permite(array $usuario, string ...$modulos): bool
    {
        if (empty($usuario['id'])) {
            return false;
        }
        $permissoes = AdminPermissionMatrix::effectivePermissionsForUser(Database::getInstance(), $usuario);
        foreach ($modulos as $modulo) {
            if (!AdminPermissionMatrix::can($permissoes, $modulo)) {
                return false;
            }
        }
        return true;
    }

    public static function consultar(string $visao, int $ano, ?array $turma, array $usuario, string $filtro): array
    {
        $db = Database::getInstance();
        $id = (int) ($turma['id'] ?? 0);
        $base = ['ok'=>true, 'turma'=>$turma, 'ano_letivo'=>['ano'=>$ano], 'visao'=>$visao];
        $negado = ['ok'=>false, 'error'=>'Seu perfil não tem acesso a esta consulta.'];
        if ($visao === 'docentes') {
            if (!self::permite($usuario, 'grade_horaria', 'professores')) {
                return $negado;
            }
            if (!$id) {
                return ['ok'=>false,'error'=>'Qual é a turma para consultar a grade semanal?'];
            }
            $grupos = [];
            $docentes = [];
            foreach ((new GradeHorariaLeitura())->listar(['turma_id'=>$id]) as $aula) {
                $chave = $aula['professor_id'].'/'.$aula['materia_id'];
                $docentes[$aula['professor_id']] = true;
                $grupos[$chave] ??= [$aula['professor_nome'], $aula['materia_nome'], []];
                $dia = ['','Segunda-feira','Terça-feira','Quarta-feira','Quinta-feira','Sexta-feira','Sábado','Domingo'][(int)$aula['dia_semana']] ?? '?';
                $grupos[$chave][2][] = $dia.' '.substr($aula['horario_de'],0,5).'–'.substr($aula['horario_ate'],0,5);
            }
            return $base + ['fonte'=>'Grade semanal atual da turma', 'indicadores'=>['Professores'=>count($docentes)],
                'colunas'=>['Professor','Disciplina','Aulas semanais'],
                'linhas'=>array_values(array_map(static fn($g)=>[$g[0],$g[1],implode(', ', $g[2])],$grupos))];
        }
        if (!$id && $visao !== 'escola') {
            return ['ok'=>false,'error'=>'Informe a turma para esta consulta.'];
        }
        if ($visao === 'matriculas') {
            if (!self::permite($usuario,'alunos','turmas')) {
                return $negado;
            }
            $dados = $db->fetchAll("SELECT DISTINCT a.id, a.nome FROM matricula m
                JOIN alunos a ON a.id=m.aluno_id JOIN ano_letivo al ON al.id=m.ano_letivo_id
                WHERE al.ano=:ano AND m.turma_id=:turma AND m.status IN ('ativa','concluido')
                ORDER BY a.nome", ['ano'=>$ano,'turma'=>$id]);
            return $base + ['fonte'=>'Matrículas ativas ou concluídas', 'indicadores'=>['Alunos'=>count($dados)],
                'colunas'=>['Aluno'], 'linhas'=>array_map(static fn($r)=>[$r['nome']], $dados)];
        }
        if (!self::permite($usuario,'resultados_finais','turmas') || ($id && !self::permite($usuario,'alunos'))) {
            return $negado;
        }
        if (!$db->tableExists('resultado_academico') || !$db->tableExists('resultado_academico_itens')) {
            return ['ok'=>false,'error'=>'Fechamento anual indisponível nesta escola.'];
        }
        $where = " FROM resultado_academico r WHERE r.ano_letivo=:ano AND r.periodo_tipo='ano'
            AND r.periodo_numero=0 AND r.status='homologado'" . ($id ? ' AND r.turma_id=:turma' : '');
        $params = ['ano'=>$ano] + ($id ? ['turma'=>$id] : []);
        $campos = $id ? 'a.nome, foco.situacao, foco.rotulo' : 't.id AS turma_id, t.nome, foco.situacao, foco.rotulo';
        $join = $id ? 'JOIN alunos a ON a.id=foco.aluno_id' : 'JOIN turmas t ON t.id=foco.turma_id';
        $dados = $db->fetchAll("SELECT $campos FROM (SELECT r.aluno_id,r.turma_id,r.situacao,r.rotulo $where) foco $join ORDER BY 1", $params);
        if (!$dados) {
            return ['ok'=>false,'error'=>"Sem resultados anuais homologados para este recorte em $ano."];
        }
        $medias = $db->fetchAll("SELECT i.materia_nome, ROUND(AVG(i.media_final),2) AS media, COUNT(i.media_final) AS total
            FROM resultado_academico_itens i JOIN (SELECT r.id $where) foco ON foco.id=i.resultado_id
            WHERE i.media_final IS NOT NULL GROUP BY i.materia_id,i.materia_nome ORDER BY i.materia_nome", $params);
        if ($id) {
            $base['filtro_lista'] = match ($filtro) {
                'recuperacao' => 'Aprovados após recuperação',
                'aprovados' => 'Aprovados',
                'reprovados' => 'Reprovados',
                'outros' => 'Outros',
                default => 'Todos os homologados',
            };
        }
        return $base + self::resumir($dados, $id > 0, $filtro) + ['medias'=>$medias, 'fonte'=>'Fechamento anual homologado • médias finais por componente'];
    }

    public static function conciliar(array $quadro, array $oficial, array $itens): array
    {
        $finais = [];
        foreach ($quadro['colunas'] as $coluna) {
            $nome = mb_strtolower(trim($coluna['nome'] ?? ''));
            $codigo = $coluna['codigo'] ?? '';
            if (in_array($nome, ['mf','média final','media final'], true) || in_array(strtolower($codigo), ['mf','media_final_anual'], true)) {
                if (!preg_match('/^(b|t|tri)[0-9]/i', $coluna['layout_group'] ?? '')) {
                    $finais[] = $codigo;
                }
            }
        }
        $mapa = [];
        foreach ($itens as $item) {
            if ((int)$item['materia_id'] > 0) {
                $mapa[(int)$item['materia_id']][] = $item;
            }
        }
        $quadro['homologacao'] = ['turma_id'=>(int)$oficial['turma_id'], 'situacao'=>$oficial['rotulo'], 'frequencia_percentual'=>$oficial['frequencia_percentual'], 'disciplinas'=>$itens];
        $quadro['aviso'] = 'Fechamento anual homologado • ' . $oficial['rotulo'];
        foreach ($quadro['linhas'] as &$linha) {
            $opcoes = $mapa[(int)($linha['materia_id'] ?? 0)] ?? [];
            foreach ($finais as $codigo) {
                $nota = count($opcoes) === 1 ? $opcoes[0]['media_final'] : null;
                $linha['notas'][$codigo] = is_numeric($nota) ? (float)$nota : null;
            }
        }
        unset($linha);
        return $quadro;
    }

    /** Um diário por turma, componente e docente, independentemente dos horários semanais. */
    public static function diarios(array $horarios): array
    {
        $grupos = [];
        $ordem = ['em_dia'=>0,'atencao'=>1,'atraso'=>2];
        foreach ($horarios as $r) {
            $chave = $r['turma_id'].'/'.$r['materia_id'].'/'.$r['professor_id'];
            if (!isset($grupos[$chave])) {
                $grupos[$chave] = $r;
                continue;
            }
            $item = &$grupos[$chave];
            foreach (['aulas_previstas','aulas_ministradas','pendentes_vencidas','aulas_registradas','minutos_previstos','minutos_ministrados','aulas_previstas_ate_hoje'] as $campo) {
                $item[$campo] = (int)($item[$campo] ?? 0) + (int)($r[$campo] ?? 0);
            }
            if (($ordem[$r['situacao']] ?? 0) > ($ordem[$item['situacao']] ?? 0)) {
                $item['situacao'] = $r['situacao'];
            }
            $item['ultima_data'] = max($item['ultima_data'] ?? null, $r['ultima_data'] ?? null);
            $item['percentual'] = $item['aulas_previstas'] ? min(100,round(100*$item['aulas_ministradas']/$item['aulas_previstas'],1)) : null;
            unset($item);
        }
        return array_values($grupos);
    }

    public static function resumir(array $dados, bool $individual, string $filtro): array
    {
        $totais = ['Homologados'=>count($dados),'Aprovados'=>0,'Após recuperação'=>0,'Reprovados'=>0,'Outros'=>0];
        $linhas = [];
        $turmas = [];
        foreach ($dados as $r) {
            $s = $r['situacao'];
            $rec = $s === 'aprovado_recuperacao';
            $grupo = str_starts_with($s, 'aprovado') ? 'Aprovados' : (str_starts_with($s,'reprovado') ? 'Reprovados' : 'Outros');
            ++$totais[$grupo];
            if ($rec) {
                ++$totais['Após recuperação'];
            }
            if (!$individual) {
                $turmas[$r['turma_id']] ??= ['nome'=>$r['nome'],'Aprovados'=>0,'Reprovados'=>0,'Outros'=>0];
                ++$turmas[$r['turma_id']][$grupo];
            } elseif ($filtro === 'todos' || ($filtro === 'recuperacao' && $rec) || strtolower($grupo) === $filtro) {
                $linhas[] = [$r['nome'], $r['rotulo']];
            }
        }
        foreach ($turmas as $valores) {
            $linhas[] = array_values($valores);
        }
        if ($dados) {
            $totais['Taxa de aprovação'] = number_format(100 * $totais['Aprovados'] / count($dados), 1, ',', '') . '%';
        }
        return ['indicadores'=>$totais,'colunas'=>$individual ? ['Aluno','Situação'] : ['Turma','Aprovados','Reprovados','Outros'],
            'linhas'=>$linhas,'aviso'=>'Após recuperação é parte de Aprovados. Indicadores de todo o recorte homologado.'];
    }
}
