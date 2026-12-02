<?php

namespace App\Policies;

use App\Core\Database;

/**
 * Autorização única do EducaClub para web, API e mídia.
 * O vínculo do responsável reutiliza ParentStudentAccessPolicy.
 */
class EducaClubAcessoPolicy
{
    private $db;

    public function __construct($db = null)
    {
        $this->db = $db ?: Database::getInstance();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function turmasDoProfessor(int $professorId): array
    {
        if ($professorId <= 0) {
            return [];
        }
        $professor = $this->db->fetch(
            'SELECT turmas FROM professores WHERE id = :id AND ativo = 1',
            ['id' => $professorId]
        );
        $ids = json_decode((string) ($professor['turmas'] ?? '[]'), true);
        if (!is_array($ids) || $ids === []) {
            return [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        [$marcas, $params] = $this->inNomeado('turma', $ids);
        return $this->db->fetchAll(
            "SELECT id, nome, serie, ano_letivo_id, serie_id, curso_id, curso_novo_id, tipo_ensino
             FROM turmas
             WHERE ativo = 1 AND id IN ({$marcas})
             ORDER BY nome",
            $params
        );
    }

    public function professorPodeTurma(int $professorId, int $turmaId): bool
    {
        foreach ($this->turmasDoProfessor($professorId) as $turma) {
            if ((int) $turma['id'] === $turmaId) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function alunosDoResponsavel(int $responsavelId, int $alunoId = 0): array
    {
        if ($responsavelId <= 0) {
            return [];
        }
        $params = [
            'legacy_parent_id' => $responsavelId,
            'linked_parent_id' => $responsavelId,
        ];
        $filtro = '';
        if ($alunoId > 0) {
            $filtro = ' AND a.id = :aluno_id';
            $params['aluno_id'] = $alunoId;
        }
        return $this->db->fetchAll(
            "SELECT DISTINCT a.id, a.nome, a.turma_id,
                    t.nome AS turma_nome, t.serie_id, t.curso_id, t.curso_novo_id, t.tipo_ensino, t.ano_letivo_id
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             LEFT JOIN alunos_responsaveis ar
                    ON ar.aluno_id = a.id AND ar.responsavel_id = :linked_parent_id AND ar.ativo = 1
             WHERE a.ativo = 1
               AND (a.responsavel_id = :legacy_parent_id OR ar.responsavel_id IS NOT NULL)
               {$filtro}
             ORDER BY a.nome",
            $params
        );
    }

    /**
     * Alunos ativos das turmas informadas. Usado para marcar quem aparece na foto.
     *
     * @param list<int> $turmaIds
     * @return list<array<string, mixed>>
     */
    public function alunosDasTurmas(array $turmaIds): array
    {
        $turmaIds = array_values(array_unique(array_filter(array_map('intval', $turmaIds))));
        if ($turmaIds === []) {
            return [];
        }
        [$marcas, $params] = $this->inNomeado('turma', $turmaIds);
        return $this->db->fetchAll(
            "SELECT a.id, a.nome, a.turma_id, t.nome AS turma_nome
             FROM alunos a
             LEFT JOIN turmas t ON t.id = a.turma_id
             WHERE a.ativo = 1 AND a.turma_id IN ({$marcas})
             ORDER BY t.nome, a.nome",
            $params
        );
    }

    public function responsavelPodeAluno(int $responsavelId, int $alunoId): bool
    {
        return $this->alunosDoResponsavel($responsavelId, $alunoId) !== [];
    }

    /**
     * @param list<int> $alunoIds
     * @return list<int> alunos sem permissão quando a escola exige autorização
     */
    public function alunosSemAutorizacaoImagem(array $alunoIds, bool $exigir): array
    {
        $alunoIds = array_values(array_unique(array_filter(array_map('intval', $alunoIds))));
        if (!$exigir || $alunoIds === []) {
            return [];
        }
        [$marcas, $params] = $this->inNomeado('aluno', $alunoIds);
        $liberados = $this->db->fetchAll(
            "SELECT aluno_id FROM educaclub_imagem_alunos
             WHERE permitido = 1 AND aluno_id IN ({$marcas})",
            $params
        );
        $ok = array_map('intval', array_column($liberados, 'aluno_id'));
        return array_values(array_diff($alunoIds, $ok));
    }

    /**
     * @param array<string, mixed> $publicacao
     * @param list<array<string, mixed>> $alunosContexto
     */
    /**
     * Filhos deste responsável que a publicação alcança, para mostrar a turma no feed.
     *
     * @param list<array<string, mixed>> $publicos
     * @param list<array<string, mixed>> $alunos
     * @return list<array<string, mixed>>
     */
    public function filhosCobertos(array $publicos, array $alunos): array
    {
        $saida = [];
        foreach ($alunos as $aluno) {
            foreach ($publicos as $publico) {
                if ($this->publicoCobreAluno($publico, $aluno)) {
                    $saida[] = $aluno;
                    break;
                }
            }
        }
        return $saida;
    }

    public function publicacaoVisivelParaAlunos(array $publicacao, array $alunosContexto): bool
    {
        if (($publicacao['status'] ?? '') !== 'publicada' || !empty($publicacao['excluida_em'])) {
            return false;
        }
        if ($alunosContexto === []) {
            return false;
        }
        $id = (int) ($publicacao['id'] ?? 0);
        $alcance = (string) ($publicacao['alcance'] ?? '');
        if ($alcance === 'escola') {
            return true;
        }
        $publicos = $this->db->fetchAll(
            'SELECT tipo, referencia_id, referencia_texto FROM educaclub_publicacao_publicos WHERE publicacao_id = :id',
            ['id' => $id]
        );
        foreach ($alunosContexto as $aluno) {
            foreach ($publicos as $publico) {
                if ($this->publicoCobreAluno($publico, $aluno)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $publico
     * @param array<string, mixed> $aluno
     */
    private function publicoCobreAluno(array $publico, array $aluno): bool
    {
        $tipo = (string) ($publico['tipo'] ?? '');
        $ref = (int) ($publico['referencia_id'] ?? 0);
        $texto = (string) ($publico['referencia_texto'] ?? '');
        if ($tipo === 'aluno') {
            return $ref > 0 && $ref === (int) ($aluno['id'] ?? 0);
        }
        if ($tipo === 'turma') {
            return $ref > 0 && $ref === (int) ($aluno['turma_id'] ?? 0);
        }
        if ($tipo === 'serie') {
            return $ref > 0 && $ref === (int) ($aluno['serie_id'] ?? 0);
        }
        if ($tipo === 'curso') {
            return $ref > 0 && ($ref === (int) ($aluno['curso_novo_id'] ?? 0) || $ref === (int) ($aluno['curso_id'] ?? 0));
        }
        if ($tipo === 'etapa') {
            return $texto !== '' && $texto === (string) ($aluno['tipo_ensino'] ?? '');
        }
        return false;
    }

    /**
     * @param list<int> $ids
     * @return array{0: string, 1: array<string, int>}
     */
    private function inNomeado(string $prefixo, array $ids): array
    {
        $partes = [];
        $params = [];
        foreach (array_values($ids) as $i => $id) {
            $nome = $prefixo . $i;
            $partes[] = ':' . $nome;
            $params[$nome] = (int) $id;
        }
        return [implode(', ', $partes), $params];
    }
}
