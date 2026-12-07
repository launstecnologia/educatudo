<?php

namespace App\Dominio\Escola\Services;

use App\Models\Education\ComponenteCurricular;
use App\Core\Database;
use App\Models\Education\MatrizCurricular;

/**
 * EducaTudo - Service de Matriz Curricular
 * Valida e monta os dados de criação/edição de uma Matriz Curricular e dos
 * Componentes Curriculares vinculados a ela.
 */
class MatrizCurricularService
{
    private MatrizCurricular $matrizCurricular;
    private ComponenteCurricular $componenteCurricular;
    private $db;

    public function __construct()
    {
        $this->matrizCurricular = new MatrizCurricular();
        $this->componenteCurricular = new ComponenteCurricular();
        $this->db = Database::getInstance();
    }

    /**
     * Valida e cria uma Matriz Curricular com seus componentes.
     * @return array{success: bool, id?: int, error?: string}
     */
    public function criar(array $input): array
    {
        $data = $this->normalizar($input);
        $componentes = $this->normalizarComponentes($input['componentes'] ?? []);
        $erroExpansao = $this->expandirRotulos($componentes);
        if ($erroExpansao !== null) {
            return ['success' => false, 'error' => $erroExpansao];
        }

        $erro = $this->validar($data, $componentes);
        if ($erro !== null) {
            return ['success' => false, 'error' => $erro];
        }

        if ($this->matrizCurricular->nameExists($data['nome'])) {
            return ['success' => false, 'error' => 'Nome da matriz já cadastrado'];
        }

        if ($this->matrizCurricular->codigoExists($data['codigo'])) {
            return ['success' => false, 'error' => 'Código da matriz já cadastrado'];
        }

        $id = $this->matrizCurricular->create($data);
        $this->matrizCurricular->salvarComponentes((int) $id, $componentes);
        $this->persistirReferenciasCurriculares((int) $id, $input);

        return ['success' => true, 'id' => (int) $id];
    }

    /**
     * Valida e atualiza uma Matriz Curricular existente e seus componentes.
     * @return array{success: bool, error?: string}
     */
    public function atualizar(int $id, array $input): array
    {
        if (!$this->matrizCurricular->exists($id)) {
            return ['success' => false, 'error' => 'Matriz Curricular não encontrada'];
        }

        $data = $this->normalizar($input);
        $componentes = $this->normalizarComponentes($input['componentes'] ?? []);
        $erroExpansao = $this->expandirRotulos($componentes);
        if ($erroExpansao !== null) {
            return ['success' => false, 'error' => $erroExpansao];
        }

        $erro = $this->validar($data, $componentes);
        if ($erro !== null) {
            return ['success' => false, 'error' => $erro];
        }

        if ($this->matrizCurricular->nameExists($data['nome'], $id)) {
            return ['success' => false, 'error' => 'Nome da matriz já cadastrado'];
        }

        if ($this->matrizCurricular->codigoExists($data['codigo'], $id)) {
            return ['success' => false, 'error' => 'Código da matriz já cadastrado'];
        }

        $this->matrizCurricular->update($id, $data);
        $this->matrizCurricular->salvarComponentes($id, $componentes);
        $this->persistirReferenciasCurriculares($id, $input);

        return ['success' => true];
    }

    /**
     * Duplica uma matriz curricular com os mesmos componentes.
     *
     * @return array{success: bool, id?: int, error?: string, nome?: string, codigo?: string}
     */
    public function duplicar(int $id, array $input = []): array
    {
        $origem = $this->matrizCurricular->findById($id);
        if (!$origem) {
            return ['success' => false, 'error' => 'Matriz Curricular não encontrada'];
        }

        $componentesOrigem = $this->matrizCurricular->getComponentes($id);
        if ($componentesOrigem === []) {
            return ['success' => false, 'error' => 'A matriz original não possui componentes para duplicar.'];
        }

        $data = [
            'nome' => $this->proximoNomeDuplicado((string) ($origem['nome'] ?? 'Matriz Curricular')),
            'codigo' => $this->proximoCodigoDuplicado((string) ($origem['codigo'] ?? 'MATRIZ')),
            'curso_id' => (int) ($origem['curso_id'] ?? 0),
            'serie_id' => (int) ($origem['serie_id'] ?? 0),
            'ano_letivo' => $this->resolverAnoLetivoDuplicacao($origem, $input),
            'modalidade' => trim((string) ($origem['modalidade'] ?? '')),
            'turno' => trim((string) ($origem['turno'] ?? '')),
            'carga_horaria_anual_prevista' => (string) ($origem['carga_horaria_anual_prevista'] ?? ''),
            'dias_letivos_previstos' => (string) ($origem['dias_letivos_previstos'] ?? ''),
            'duracao_padrao_aula_minutos' => (int) ($origem['duracao_padrao_aula_minutos'] ?? 50),
            'base_legal' => trim((string) ($origem['base_legal'] ?? '')),
            'observacoes' => trim((string) ($origem['observacoes'] ?? '')),
            'ativo' => !empty($origem['ativo']) ? 1 : 0,
        ];

        $erro = $this->validar($data, $this->componentesParaPersistencia($componentesOrigem));
        if ($erro !== null) {
            return ['success' => false, 'error' => $erro];
        }

        $iniciouTransacao = !$this->db->inTransaction();
        if ($iniciouTransacao) {
            $this->db->beginTransaction();
        }

        try {
            $novoId = (int) $this->matrizCurricular->create($data);
            $this->matrizCurricular->salvarComponentes($novoId, $this->componentesParaPersistencia($componentesOrigem));
            if ($iniciouTransacao) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'id' => $novoId,
                'nome' => $data['nome'],
                'codigo' => $data['codigo'],
            ];
        } catch (\Throwable $e) {
            if ($iniciouTransacao && $this->db->inTransaction()) {
                $this->db->rollback();
            }

            return ['success' => false, 'error' => 'Não foi possível duplicar a matriz curricular.'];
        }
    }

    /**
     * FASE 10: salva referências opcionais por item da matriz (não altera carga/notas).
     * Espera input['refs'][matriz_componente_id] = [{referencia_chave, versao, escopo_ano, componente_ref}, ...]
     * ou input['componentes'][i]['referencia_chave'] após salvarComponentes.
     */
    private function persistirReferenciasCurriculares(int $matrizId, array $input): void
    {
        if (!class_exists(CurriculumIntegrationService::class)) {
            return;
        }
        $gate = new CurriculumIntegrationService($this->db);
        if (!$gate->isEnabled('matriz_curricular')) {
            return;
        }
        if (!class_exists(CurriculumReferenceService::class)) {
            return;
        }
        $refSvc = new CurriculumReferenceService($this->db);
        $comps = $this->db->fetchAll(
            'SELECT id, materia_id FROM matrizes_curriculares_componentes WHERE matriz_id = :id',
            ['id' => $matrizId]
        ) ?: [];
        foreach ($comps as $comp) {
            $cid = (int) $comp['id'];
            $mid = (int) $comp['materia_id'];
            // Confirmação explícita via POST refs[materia_id]
            $refs = $input['refs'][$mid] ?? $input['refs'][$cid] ?? null;
            if (!is_array($refs)) {
                continue;
            }
            foreach ($refs as $r) {
                if (!is_array($r) || empty($r['referencia_chave'])) {
                    continue;
                }
                $refSvc->salvarRef(
                    $cid,
                    (string) $r['referencia_chave'],
                    isset($r['versao']) ? (string) $r['versao'] : null,
                    isset($r['escopo_ano']) ? (string) $r['escopo_ano'] : null,
                    isset($r['componente_ref']) ? (string) $r['componente_ref'] : null
                );
            }
        }
    }

    /**
     * Exclui uma Matriz Curricular, desde que nenhuma turma esteja vinculada.
     * @return array{success: bool, error?: string}
     */
    public function excluir(int $id): array
    {
        if (!$this->matrizCurricular->exists($id)) {
            return ['success' => false, 'error' => 'Matriz Curricular não encontrada'];
        }

        $turmasVinculadas = $this->matrizCurricular->countTurmasVinculadas($id);
        if ($turmasVinculadas > 0) {
            return [
                'success' => false,
                'error' => "Não é possível excluir: há {$turmasVinculadas} turma(s) vinculada(s) a esta matriz. " .
                    'Desvincule as turmas ou marque a matriz como "Inativa" em vez de excluir.',
            ];
        }

        $this->matrizCurricular->delete($id);

        return ['success' => true];
    }

    /**
     * Normaliza o input bruto (ex.: $_POST) para o formato esperado pelo Model.
     */
    private function normalizar(array $input): array
    {
        return [
            'nome' => trim((string) ($input['nome'] ?? '')),
            'codigo' => strtoupper(trim((string) ($input['codigo'] ?? ''))),
            'curso_id' => (int) ($input['curso_id'] ?? 0),
            'serie_id' => (int) ($input['serie_id'] ?? 0),
            'ano_letivo' => $this->normalizarAnoLetivo($input['ano_letivo'] ?? null),
            'modalidade' => trim((string) ($input['modalidade'] ?? '')),
            'turno' => trim((string) ($input['turno'] ?? '')),
            'carga_horaria_anual_prevista' => trim((string) ($input['carga_horaria_anual_prevista'] ?? '')),
            'dias_letivos_previstos' => trim((string) ($input['dias_letivos_previstos'] ?? '')),
            'duracao_padrao_aula_minutos' => (int) ($input['duracao_padrao_aula_minutos'] ?? 50),
            'base_legal' => trim((string) ($input['base_legal'] ?? '')),
            'observacoes' => trim((string) ($input['observacoes'] ?? '')),
            'ativo' => !empty($input['ativo']) ? 1 : 0,
        ];
    }

    /**
     * Normaliza a lista de componentes vinda do formulário (linhas dinâmicas).
     * @return list<array{materia_id:int, aulas_semana:int, obrigatorio:int, ordem_boletim:int, ordem_historico:int}>
     */
    private function normalizarComponentes(array $componentesInput): array
    {
        $componentes = [];

        foreach ($componentesInput as $ordem => $componente) {
            $materiaId = (int) ($componente['materia_id'] ?? 0);
            if ($materiaId <= 0) {
                continue;
            }

            $componentes[] = [
                'materia_id' => $materiaId,
                'aulas_semana' => max(1, (int) ($componente['aulas_semana'] ?? 1)),
                'obrigatorio' => !empty($componente['obrigatorio']) ? 1 : 0,
                'ordem_boletim' => (int) ($componente['ordem_boletim'] ?? $ordem),
                'ordem_historico' => (int) ($componente['ordem_historico'] ?? $ordem),
            ];
        }

        return $componentes;
    }

    /**
     * Rótulo de área não persiste na matriz: a carga oficial é a soma dos filhos.
     * Se o form mandar só o pai, exige os desdobramentos já cadastrados.
     *
     * @param list<array{materia_id:int, aulas_semana:int, obrigatorio:int, ordem_boletim:int, ordem_historico:int}> $componentes
     */
    private function expandirRotulos(array &$componentes): ?string
    {
        $idsComFilhos = $this->componenteCurricular->idsComFilhos();
        $mapaFilhos = $this->componenteCurricular->mapaFilhosPorPai();
        $idsPresentes = [];
        foreach ($componentes as $c) {
            $idsPresentes[(int) $c['materia_id']] = true;
        }

        $filtrados = [];
        foreach ($componentes as $c) {
            $id = (int) $c['materia_id'];
            if (!isset($idsComFilhos[$id])) {
                $filtrados[] = $c;
                continue;
            }
            $filhosCatalogo = $mapaFilhos[$id] ?? [];
            $temFilhoNaLista = false;
            foreach ($filhosCatalogo as $filho) {
                if (isset($idsPresentes[(int) $filho['id']])) {
                    $temFilhoNaLista = true;
                    break;
                }
            }
            if ($temFilhoNaLista) {
                continue;
            }
            if ($filhosCatalogo === []) {
                return 'A área selecionada ainda não tem desdobramentos cadastrados em Componentes Curriculares.';
            }
            return 'Informe as aulas de cada desdobramento da área. A carga oficial é a soma deles.';
        }

        $componentes = $filtrados;
        return null;
    }

    /**
     * Payload do offcanvas: pai oficial com filhos aninhados.
     *
     * @return list<array<string,mixed>>
     */
    public function componentesParaFormulario(int $matrizId): array
    {
        $oficiais = $this->matrizCurricular->getComponentesOficiais($matrizId);
        $out = [];
        foreach ($oficiais as $linha) {
            $item = [
                'materia_id' => (int) ($linha['materia_id'] ?? 0),
                'nome' => (string) ($linha['materia_nome'] ?? ''),
                'aulas_semana' => (int) ($linha['aulas_semana'] ?? 0),
                'obrigatorio' => (int) ($linha['obrigatorio'] ?? 1),
                'ordem_boletim' => (int) ($linha['ordem_boletim'] ?? 0),
                'eh_rotulo' => !empty($linha['eh_oficial_agrupado']),
                'filhos' => [],
            ];
            foreach ((array) ($linha['filhos'] ?? []) as $filho) {
                $item['filhos'][] = [
                    'materia_id' => (int) ($filho['materia_id'] ?? 0),
                    'aulas_semana' => (int) ($filho['aulas_semana'] ?? 0),
                    'obrigatorio' => (int) ($filho['obrigatorio'] ?? 1),
                    'ordem_boletim' => (int) ($filho['ordem_boletim'] ?? 0),
                    'nome' => (string) ($filho['materia_nome'] ?? ''),
                ];
            }
            $out[] = $item;
        }
        return $out;
    }

    /**
     * @param list<array{materia_id:int}> $componentes
     * @return string|null Mensagem de erro, ou null se válido.
     */
    private function validar(array $data, array $componentes): ?string
    {
        if ($data['nome'] === '') {
            return 'Nome da matriz é obrigatório';
        }

        if ($data['codigo'] === '') {
            return 'Código da matriz é obrigatório';
        }

        if ($data['curso_id'] <= 0) {
            return 'Curso é obrigatório';
        }

        if ($data['serie_id'] <= 0) {
            return 'Série é obrigatória';
        }

        $serie = $this->db->fetch(
            "SELECT id, curso_id FROM serie WHERE id = :id",
            ['id' => $data['serie_id']]
        );
        if (!$serie) {
            return 'Série inválida';
        }
        if ((int) $serie['curso_id'] !== $data['curso_id']) {
            return 'A série selecionada não pertence ao curso selecionado';
        }

        if ($data['duracao_padrao_aula_minutos'] <= 0) {
            return 'Duração da aula deve ser maior que zero';
        }

        if ($data['ano_letivo'] !== null && ($data['ano_letivo'] < 1900 || $data['ano_letivo'] > 2999)) {
            return 'Ano letivo inválido';
        }

        if (empty($componentes)) {
            return 'Adicione pelo menos um Componente Curricular à matriz';
        }

        $materiaIds = array_column($componentes, 'materia_id');
        if (count($materiaIds) !== count(array_unique($materiaIds))) {
            return 'Há Componentes Curriculares repetidos na lista';
        }

        $placeholders = implode(',', array_fill(0, count($materiaIds), '?'));
        $existentes = $this->db->fetchAll(
            "SELECT id FROM materias WHERE id IN ({$placeholders}) AND ativo = 1",
            $materiaIds
        );
        if (count($existentes) !== count($materiaIds)) {
            return 'Um ou mais Componentes Curriculares selecionados são inválidos ou estão inativos';
        }

        return null;
    }

    private function normalizarAnoLetivo($valor): ?int
    {
        if ($valor === null) {
            return null;
        }
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }

        return (int) $texto;
    }

    /**
     * @param array<string,mixed> $origem
     */
    private function resolverAnoLetivoDuplicacao(array $origem, array $input): ?int
    {
        if (array_key_exists('ano_letivo', $input)) {
            return $this->normalizarAnoLetivo($input['ano_letivo']);
        }
        if (!array_key_exists('ano_letivo', $origem) || $origem['ano_letivo'] === null || $origem['ano_letivo'] === '') {
            return null;
        }

        return (int) $origem['ano_letivo'];
    }

    /**
     * @param list<array<string,mixed>> $componentesOrigem
     * @return list<array{materia_id:int, aulas_semana:int, obrigatorio:int, ordem_boletim:int, ordem_historico:int}>
     */
    private function componentesParaPersistencia(array $componentesOrigem): array
    {
        $componentes = [];
        foreach ($componentesOrigem as $item) {
            $materiaId = (int) ($item['materia_id'] ?? 0);
            if ($materiaId <= 0) {
                continue;
            }
            $componentes[] = [
                'materia_id' => $materiaId,
                'aulas_semana' => max(1, (int) ($item['aulas_semana'] ?? 1)),
                'obrigatorio' => !empty($item['obrigatorio']) ? 1 : 0,
                'ordem_boletim' => (int) ($item['ordem_boletim'] ?? 0),
                'ordem_historico' => (int) ($item['ordem_historico'] ?? 0),
            ];
        }

        return $componentes;
    }

    private function proximoNomeDuplicado(string $nomeOriginal): string
    {
        $base = trim($nomeOriginal);
        if ($base === '') {
            $base = 'Matriz Curricular';
        }

        $tentativa = $this->limitarTexto($base . ' (cópia)', 150);
        $sufixo = 2;
        while ($this->matrizCurricular->nameExists($tentativa)) {
            $tentativa = $this->limitarTexto($base . ' (cópia ' . $sufixo . ')', 150);
            $sufixo++;
        }

        return $tentativa;
    }

    private function proximoCodigoDuplicado(string $codigoOriginal): string
    {
        $base = strtoupper(trim($codigoOriginal));
        if ($base === '') {
            $base = 'MATRIZ';
        }
        $base = preg_replace('/[^A-Z0-9_-]+/', '-', $base) ?? 'MATRIZ';
        $base = trim($base, '-_');
        if ($base === '') {
            $base = 'MATRIZ';
        }

        $tentativa = $this->montarCodigoDuplicado($base, 1);
        $sufixo = 2;
        while ($this->matrizCurricular->codigoExists($tentativa)) {
            $tentativa = $this->montarCodigoDuplicado($base, $sufixo);
            $sufixo++;
        }

        return $tentativa;
    }

    private function montarCodigoDuplicado(string $base, int $sufixo): string
    {
        $marcador = $sufixo === 1 ? '-COPIA' : '-COPIA-' . $sufixo;
        $maxBase = max(1, 30 - strlen($marcador));
        $base = substr($base, 0, $maxBase);

        return $base . $marcador;
    }

    private function limitarTexto(string $texto, int $maximo): string
    {
        if (mb_strlen($texto) <= $maximo) {
            return $texto;
        }

        return rtrim(mb_substr($texto, 0, $maximo));
    }
}

if (!class_exists('MatrizCurricularService', false) && class_exists(__NAMESPACE__ . '\\MatrizCurricularService', false)) {
    class_alias(__NAMESPACE__ . '\\MatrizCurricularService', 'MatrizCurricularService');
}
