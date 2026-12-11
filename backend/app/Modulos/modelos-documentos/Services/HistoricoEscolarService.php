<?php

namespace App\Modulos\ModelosDocumentos\Services;

use App\Core\Database;
use App\Models\Education\HistoricoDocumento;
/**
 * Histórico Escolar oficial (Fundamental/Médio): consolidação, workflow,
 * emissão imutável, assinatura eletrônica simples e validação pública.
 */
class HistoricoEscolarService
{
    /** @var Database */
    private $db;

    /** @var HistoricoDocumento */
    private $model;

    /** @var DeclarationService */
    private $declarations;

    /** @var list<array<string,mixed>>|null */
    private $cacheEscolarizacao = null;

    private int $cacheEscolarizacaoAluno = 0;

    public const RESULTADO_LABELS = [
        'Aprovado' => 'Aprovado',
        'Aprovado_Conselho' => 'Aprovado pelo Conselho de Classe',
        'Retido' => 'Retido',
        'Transferido' => 'Transferido',
        'Evadido' => 'Evadido',
        'Cursando' => 'Cursando',
    ];

    /**
     * Nome do resultado do ano no histórico impresso (tela, PDF, lote). O registro
     * guarda "Aprovado_Conselho" como fato interno; o documento oficial mostra o
     * nome oficial (D6), que sai de CalculoResultadoService.
     */
    public static function rotuloResultadoOficial(string $resultado): string
    {
        $interno = self::RESULTADO_LABELS[$resultado] ?? $resultado;

        return \App\Modulos\Fechamento\Services\CalculoResultadoService::rotuloOficialDoCodigo($resultado, $interno);
    }

    /**
     * RESULTADO_LABELS com o nome oficial, para as telas que imprimem o histórico.
     * O formulário de edição continua com RESULTADO_LABELS (registro interno).
     *
     * @return array<string,string>
     */
    public static function rotulosResultadoOficiais(): array
    {
        $out = [];
        foreach (array_keys(self::RESULTADO_LABELS) as $codigo) {
            $out[$codigo] = self::rotuloResultadoOficial($codigo);
        }

        return $out;
    }

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->model = new HistoricoDocumento();
        $this->declarations = new DeclarationService($this->db);
    }

    public function schemaPronto(): bool
    {
        return $this->model->tableExists();
    }

    /**
     * Checklist pré-emissão (campos mínimos para documento jurídico).
     *
     * @return array{ok: bool, itens: list<array{chave: string, ok: bool, mensagem: string}>}
     */
    public function checklist(int $alunoId): array
    {
        $aluno = $this->declarations->getAluno($alunoId);
        $unidade = $aluno ? $this->declarations->getUnidadeForAluno($aluno) : null;
        $itens = [];

        $itens[] = $this->checkItem(
            'aluno',
            $aluno !== null,
            'Aluno encontrado no cadastro'
        );
        $itens[] = $this->checkItem(
            'nome',
            $aluno && trim((string) ($aluno['nome'] ?? '')) !== '',
            'Nome completo do aluno'
        );
        $itens[] = $this->checkItem(
            'nascimento',
            $aluno && $this->dataValida($aluno['data_nasc'] ?? null),
            'Data de nascimento'
        );
        $itens[] = $this->checkItem(
            'filiacao',
            $aluno && (
                trim((string) ($aluno['nome_mae'] ?? '')) !== ''
                || trim((string) ($aluno['nome_pai'] ?? '')) !== ''
            ),
            'Filiação (mãe e/ou pai)'
        );
        $itens[] = $this->checkItem(
            'documento',
            $aluno && (
                trim((string) ($aluno['cpf'] ?? '')) !== ''
                || trim((string) ($aluno['rg'] ?? '')) !== ''
                || trim((string) ($aluno['certidao_nascimento'] ?? '')) !== ''
            ),
            'Documento do aluno (CPF, RG ou certidão)'
        );
        $itens[] = $this->checkItem(
            'nacionalidade',
            $aluno && trim((string) ($aluno['nacionalidade'] ?? '')) !== '',
            'Nacionalidade'
        );
        $itens[] = $this->checkItem(
            'unidade',
            $unidade !== null,
            'Unidade escolar vinculada'
        );
        $itens[] = $this->checkItem(
            'inep',
            $unidade && trim((string) ($unidade['inep'] ?? '')) !== '',
            'Código INEP da unidade'
        );
        $itens[] = $this->checkItem(
            'cnpj',
            $unidade && trim((string) ($unidade['cnpj'] ?? '')) !== '',
            'CNPJ da unidade'
        );
        $itens[] = $this->checkItem(
            'diretor',
            $unidade && trim((string) ($unidade['diretor_nome'] ?? '')) !== '',
            'Nome do(a) diretor(a)'
        );
        $itens[] = $this->checkItem(
            'secretario',
            $unidade && trim((string) ($unidade['secretario_nome'] ?? '')) !== '',
            'Nome do(a) secretário(a)'
        );

        $ok = true;
        foreach ($itens as $i) {
            if (!$i['ok']) {
                $ok = false;
                break;
            }
        }

        return ['ok' => $ok, 'itens' => $itens];
    }

    /**
     * @return array{success: bool, id?: int, error?: string}
     */
    public function gerarRascunho(int $alunoId, string $finalidade, ?int $userId, ?string $observacoes = null): array
    {
        if (!$this->schemaPronto()) {
            return ['success' => false, 'error' => 'Migration do histórico escolar ainda não foi aplicada.'];
        }
        $aluno = $this->declarations->getAluno($alunoId);
        if (!$aluno) {
            return ['success' => false, 'error' => 'Aluno não encontrado.'];
        }
        if (!in_array($finalidade, HistoricoDocumento::FINALIDADES, true)) {
            $finalidade = 'Solicitacao';
        }

        $editavel = $this->buscarRascunhoEditavel($alunoId);
        if ($editavel) {
            $id = (int) $editavel['id'];
            $campos = [
                'finalidade' => $finalidade,
            ];
            if ($observacoes !== null) {
                $campos['observacoes_gerais'] = $observacoes;
            }
            // Qualquer reconsolidação após conferência exige nova conferência.
            if (($editavel['status'] ?? '') === 'Conferido') {
                $campos['status'] = 'Rascunho';
                $campos['conferido_em'] = null;
                $campos['conferido_por'] = null;
            }
            $this->model->updateCampos($id, $campos);
            $this->reconsolidarInternos($id, $alunoId);
            return ['success' => true, 'id' => $id];
        }

        $unidade = $this->declarations->getUnidadeForAluno($aluno);
        $id = $this->model->create([
            'aluno_id' => $alunoId,
            'unidade_id' => $unidade ? (int) ($unidade['id'] ?? 0) : null,
            'versao' => $this->model->proximaVersao($alunoId),
            'status' => 'Rascunho',
            'finalidade' => $finalidade,
            'observacoes_gerais' => $observacoes,
        ]);
        $this->reconsolidarInternos($id, $alunoId);

        return ['success' => true, 'id' => $id];
    }

    /**
     * Nova versão a partir de um documento já emitido/assinado (cancela o anterior ao emitir).
     *
     * @return array{success: bool, id?: int, error?: string}
     */
    public function novaVersao(int $historicoId, ?int $userId): array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc) {
            return ['success' => false, 'error' => 'Histórico não encontrado.'];
        }
        if (!in_array($doc['status'], ['Emitido', 'Assinado', 'Entregue', 'Cancelado'], true)) {
            return ['success' => false, 'error' => 'Só é possível criar nova versão a partir de documento já emitido.'];
        }

        $alunoId = (int) $doc['aluno_id'];
        $id = $this->model->create([
            'aluno_id' => $alunoId,
            'unidade_id' => $doc['unidade_id'] ?? null,
            'versao' => $this->model->proximaVersao($alunoId),
            'status' => 'Rascunho',
            'finalidade' => $doc['finalidade'] ?? 'Solicitacao',
            'observacoes_gerais' => $doc['observacoes_gerais'] ?? null,
            'substitui_id' => $historicoId,
        ]);

        // Copia itens externos da versão anterior + reconsolida internos
        foreach ($this->model->listarItens($historicoId) as $item) {
            if (($item['origem'] ?? '') !== 'Externo') {
                continue;
            }
            $this->model->inserirItem([
                'historico_id' => $id,
                'ano_letivo' => $item['ano_letivo'],
                'serie_ano' => $item['serie_ano'],
                'componente' => $item['componente'],
                'resultado_valor' => $item['resultado_valor'],
                'parecer_descritivo' => $item['parecer_descritivo'],
                'carga_horaria' => $item['carga_horaria'],
                'frequencia_percentual' => $item['frequencia_percentual'],
                'origem' => 'Externo',
                'escola_origem' => $item['escola_origem'],
                'ordem' => $item['ordem'],
            ]);
        }
        $this->reconsolidarInternos($id, $alunoId);

        return ['success' => true, 'id' => $id];
    }

    public function conferir(int $historicoId, int $userId): array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc) {
            return ['success' => false, 'error' => 'Histórico não encontrado.'];
        }
        if ($doc['status'] !== 'Rascunho') {
            return ['success' => false, 'error' => 'Somente rascunhos podem ser conferidos.'];
        }
        $itens = $this->model->listarItens($historicoId);
        if ($itens === []) {
            return ['success' => false, 'error' => 'Inclua ao menos um componente (interno ou externo) antes de conferir.'];
        }
        $this->model->updateCampos($historicoId, [
            'status' => 'Conferido',
            'conferido_em' => date('Y-m-d H:i:s'),
            'conferido_por' => $userId,
        ]);
        return ['success' => true];
    }

    public function voltarRascunho(int $historicoId): array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc) {
            return ['success' => false, 'error' => 'Histórico não encontrado.'];
        }
        if ($doc['status'] !== 'Conferido') {
            return ['success' => false, 'error' => 'Só é possível reabrir documentos conferidos.'];
        }
        $this->model->updateCampos($historicoId, [
            'status' => 'Rascunho',
            'conferido_em' => null,
            'conferido_por' => null,
        ]);
        return ['success' => true];
    }

    /**
     * No fechamento, o clique de gerar já emite: consolida os anos (inclusive outra escola) e congela o documento.
     *
     * @return array{success: bool, id?: int, error?: string}
     */
    public function emitirRascunhoDoFechamento(int $alunoId, int $userId): array
    {
        $gerado = $this->gerarRascunho($alunoId, 'Conclusao', $userId > 0 ? $userId : null);
        if (empty($gerado['success'])) {
            return $gerado;
        }
        $id = (int) ($gerado['id'] ?? 0);
        $doc = $this->model->findById($id);
        if (!$doc) {
            return ['success' => false, 'error' => 'Histórico não encontrado.'];
        }
        if ((string) ($doc['status'] ?? '') === 'Rascunho') {
            $conferido = $this->conferir($id, $userId > 0 ? $userId : 0);
            if (empty($conferido['success'])) {
                return $conferido;
            }
        }
        if ((string) ($this->model->findById($id)['status'] ?? '') === 'Conferido') {
            $emitido = $this->emitir($id, $userId > 0 ? $userId : 0, false);
            if (empty($emitido['success'])) {
                return $emitido;
            }
        }

        return ['success' => true, 'id' => $id];
    }

    /**
     * Congela o documento, gera hash e snapshot. PDF é gerado on-demand a partir do snapshot.
     */
    public function emitir(int $historicoId, int $userId, bool $exigirChecklist = true): array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc) {
            return ['success' => false, 'error' => 'Histórico não encontrado.'];
        }
        if ($doc['status'] !== 'Conferido') {
            return ['success' => false, 'error' => 'Confera o histórico antes de emitir.'];
        }

        if ($exigirChecklist) {
            $checklist = $this->checklist((int) $doc['aluno_id']);
            if (!$checklist['ok']) {
                return [
                    'success' => false,
                    'error' => 'Checklist incompleto. Complete os dados do aluno e da unidade antes de emitir.',
                    'checklist' => $checklist,
                ];
            }
        }

        $payload = $this->montarPayload($historicoId);
        $canonical = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($canonical === false) {
            return ['success' => false, 'error' => 'Falha ao serializar o histórico para emissão.'];
        }
        $hash = hash('sha256', $canonical . '|historico:' . $historicoId);

        $pdo = method_exists($this->db, 'getPdo') ? $this->db->getPdo() : null;
        $usouTx = false;
        try {
            if (method_exists($this->db, 'beginTransaction') && $pdo instanceof \PDO && !$pdo->inTransaction()) {
                $this->db->beginTransaction();
                $usouTx = true;
            }

            $this->model->updateCampos($historicoId, [
                'status' => 'Emitido',
                'hash_validacao' => $hash,
                'snapshot_json' => $canonical,
                'emitido_em' => date('Y-m-d H:i:s'),
                'emitido_por' => $userId,
            ]);

            $substitui = (int) ($doc['substitui_id'] ?? 0);
            if ($substitui > 0) {
                $antigo = $this->model->findById($substitui);
                if ($antigo && $antigo['status'] !== 'Cancelado') {
                    $this->model->updateCampos($substitui, ['status' => 'Cancelado']);
                }
            }

            if ($usouTx && method_exists($this->db, 'commit')) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($usouTx && method_exists($this->db, 'rollback')) {
                $this->db->rollback();
            }
            return ['success' => false, 'error' => 'Falha ao emitir o histórico: ' . $e->getMessage()];
        }

        return ['success' => true, 'id' => $historicoId, 'hash' => $hash];
    }

    public function assinar(int $historicoId, int $userId, string $userNome, string $cargo, ?string $ip): array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc) {
            return ['success' => false, 'error' => 'Histórico não encontrado.'];
        }
        if (!in_array($doc['status'], ['Emitido', 'Assinado'], true)) {
            return ['success' => false, 'error' => 'Assinatura só é permitida após a emissão.'];
        }
        if (!in_array($cargo, ['Diretor', 'Secretario_Escolar'], true)) {
            return ['success' => false, 'error' => 'Cargo de assinatura inválido.'];
        }

        $unidade = null;
        if (!empty($doc['unidade_id'])) {
            $unidade = (new \App\Models\Education\SchoolUnit())->findById((int) $doc['unidade_id']) ?: null;
        }
        $registro = null;
        if ($cargo === 'Diretor') {
            $registro = $unidade['diretor_registro'] ?? null;
        } elseif ($cargo === 'Secretario_Escolar') {
            $registro = $unidade['secretario_registro'] ?? null;
        }

        $this->model->registrarAssinatura([
            'historico_id' => $historicoId,
            'usuario_id' => $userId,
            'usuario_nome' => $userNome,
            'cargo' => $cargo,
            'numero_registro' => $registro,
            'tipo' => 'Eletronica_Simples',
            'ip_origem' => $ip,
        ]);

        $assinaturas = $this->model->listarAssinaturas($historicoId);
        $temDiretor = false;
        $temSec = false;
        foreach ($assinaturas as $a) {
            if ($a['cargo'] === 'Diretor') {
                $temDiretor = true;
            }
            if ($a['cargo'] === 'Secretario_Escolar') {
                $temSec = true;
            }
        }
        if ($temDiretor && $temSec && $doc['status'] === 'Emitido') {
            $this->model->updateCampos($historicoId, ['status' => 'Assinado']);
        }

        return ['success' => true, 'status' => $temDiretor && $temSec ? 'Assinado' : $doc['status']];
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public function adicionarItemExterno(int $historicoId, array $input): array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc) {
            return ['success' => false, 'error' => 'Histórico não encontrado.'];
        }
        if (!in_array($doc['status'], ['Rascunho', 'Conferido'], true)) {
            return ['success' => false, 'error' => 'Documento emitido é imutável. Crie uma nova versão.'];
        }
        if ($doc['status'] === 'Conferido') {
            $this->model->updateCampos($historicoId, ['status' => 'Rascunho']);
        }

        $componente = trim((string) ($input['componente'] ?? ''));
        $ano = trim((string) ($input['ano_letivo'] ?? ''));
        $serie = trim((string) ($input['serie_ano'] ?? ''));
        $escola = trim((string) ($input['escola_origem'] ?? ''));
        if ($componente === '' || $ano === '' || $serie === '' || $escola === '') {
            return ['success' => false, 'error' => 'Informe ano, série, componente e escola de origem.'];
        }

        $freq = $input['frequencia_percentual'] ?? null;
        if ($freq !== null && $freq !== '') {
            $freq = round((float) $freq, 2);
        } else {
            $freq = null;
        }

        $this->model->inserirItem([
            'historico_id' => $historicoId,
            'ano_letivo' => $ano,
            'serie_ano' => $serie,
            'componente' => $componente,
            'resultado_valor' => trim((string) ($input['resultado_valor'] ?? '')) ?: null,
            'carga_horaria' => ($input['carga_horaria'] ?? '') !== '' ? (int) $input['carga_horaria'] : null,
            'frequencia_percentual' => $freq,
            'origem' => 'Externo',
            'escola_origem' => $escola,
            'ordem' => 1000,
        ]);

        $resultadoAno = trim((string) ($input['resultado_anual'] ?? ''));
        if ($resultadoAno !== '' && in_array($resultadoAno, HistoricoDocumento::RESULTADOS, true)) {
            $this->model->upsertResultado([
                'historico_id' => $historicoId,
                'ano_letivo' => $ano,
                'serie_ano' => $serie,
                'resultado' => $resultadoAno,
                'observacao' => 'Estudos realizados em outra instituição: ' . $escola,
            ]);
        }

        return ['success' => true];
    }

    public function excluirItemExterno(int $historicoId, int $itemId): array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc || !in_array($doc['status'], ['Rascunho', 'Conferido'], true)) {
            return ['success' => false, 'error' => 'Não é possível excluir itens neste status.'];
        }
        if ($doc['status'] === 'Conferido') {
            $this->model->updateCampos($historicoId, ['status' => 'Rascunho']);
        }
        $this->model->excluirItem($itemId, $historicoId);
        return ['success' => true];
    }

    /**
     * @param array{observacoes_gerais?: ?string, numero_registro_sed?: ?string}|null $extras
     */
    public function atualizarObservacoes(int $historicoId, ?string $obs, ?array $extras = null): array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc || !in_array($doc['status'], ['Rascunho', 'Conferido'], true)) {
            return ['success' => false, 'error' => 'Documento imutável.'];
        }
        $campos = ['observacoes_gerais' => $obs];
        if (is_array($extras) && array_key_exists('numero_registro_sed', $extras)) {
            if (!$this->model->colunaExiste('numero_registro_sed')) {
                // Migration ainda não aplicada — não quebrar o salvar de observações.
            } else {
                $sed = mb_substr(trim((string) ($extras['numero_registro_sed'] ?? '')), 0, 80);
                $campos['numero_registro_sed'] = $sed !== '' ? $sed : null;
            }
        }
        if ($doc['status'] === 'Conferido') {
            $campos['status'] = 'Rascunho';
            $campos['conferido_em'] = null;
            $campos['conferido_por'] = null;
        }
        $this->model->updateCampos($historicoId, $campos);
        return ['success' => true];
    }

    public function atualizarResultadoAnual(int $historicoId, string $ano, string $serie, string $resultado, ?string $obs): array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc || !in_array($doc['status'], ['Rascunho', 'Conferido'], true)) {
            return ['success' => false, 'error' => 'Documento imutável.'];
        }
        if (!in_array($resultado, HistoricoDocumento::RESULTADOS, true)) {
            return ['success' => false, 'error' => 'Resultado inválido.'];
        }
        if ($doc['status'] === 'Conferido') {
            $this->model->updateCampos($historicoId, ['status' => 'Rascunho']);
        }
        $this->model->upsertResultado([
            'historico_id' => $historicoId,
            'ano_letivo' => $ano,
            'serie_ano' => $serie,
            'resultado' => $resultado,
            'observacao' => $obs,
        ]);
        return ['success' => true];
    }

    /**
     * Monta dados para o PDF (usa snapshot se emitido).
     *
     * @return array<string, mixed>|null
     */
    public function dadosParaPdf(int $historicoId): ?array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc) {
            return null;
        }
        if (!empty($doc['snapshot_json']) && in_array($doc['status'], ['Emitido', 'Assinado', 'Entregue', 'Cancelado'], true)) {
            $snap = json_decode((string) $doc['snapshot_json'], true);
            if (is_array($snap)) {
                $snap['documento'] = $doc;
                $snap['assinaturas'] = $this->model->listarAssinaturas($historicoId);
                $snap['validation_url'] = $this->urlValidacao((string) ($doc['hash_validacao'] ?? ''));
                return $snap;
            }
        }
        $payload = $this->montarPayload($historicoId);
        $payload['documento'] = $doc;
        $payload['assinaturas'] = $this->model->listarAssinaturas($historicoId);
        $payload['validation_url'] = $this->urlValidacao((string) ($doc['hash_validacao'] ?? ''));
        return $payload;
    }

    public function urlValidacao(string $hash): string
    {
        if ($hash === '') {
            return '';
        }
        $base = defined('URL') ? rtrim((string) URL, '/') : '';
        return $base . '/validar/historico/' . rawurlencode($hash);
    }

    /**
     * Dados públicos para validação (sem notas).
     *
     * @return array{encontrado: bool, valido: bool, status?: string, aluno_nome?: string, escola?: string, emitido_em?: string, versao?: int, hash?: string}
     */
    public function validarPublico(string $hash): array
    {
        $doc = $this->model->findByHash($hash);
        if (!$doc) {
            return ['encontrado' => false, 'valido' => false];
        }
        $status = (string) $doc['status'];
        $valido = in_array($status, ['Emitido', 'Assinado', 'Entregue'], true);
        $escola = '';
        if (!empty($doc['snapshot_json'])) {
            $snap = json_decode((string) $doc['snapshot_json'], true);
            if (is_array($snap)) {
                $escola = (string) ($snap['unidade']['razao_social'] ?? $snap['unidade']['nome'] ?? '');
            }
        }
        if ($escola === '' && !empty($doc['unidade_id'])) {
            $u = (new \App\Models\Education\SchoolUnit())->findById((int) $doc['unidade_id']);
            $escola = $u ? (string) ($u['razao_social'] ?? $u['nome'] ?? '') : '';
        }

        return [
            'encontrado' => true,
            'valido' => $valido,
            'status' => $status,
            'aluno_nome' => (string) ($doc['aluno_nome'] ?? ''),
            'escola' => $escola,
            'emitido_em' => $doc['emitido_em'] ?? null,
            'versao' => (int) ($doc['versao'] ?? 1),
            'hash' => (string) ($doc['hash_validacao'] ?? $hash),
            'substituido' => $status === 'Cancelado',
        ];
    }

    public function listarPorAluno(int $alunoId): array
    {
        return $this->model->listarPorAluno($alunoId);
    }

    public function findById(int $id): ?array
    {
        return $this->model->findById($id);
    }

    public function detalhe(int $historicoId): ?array
    {
        $doc = $this->model->findById($historicoId);
        if (!$doc) {
            return null;
        }
        return [
            'documento' => $doc,
            'itens' => $this->model->listarItens($historicoId),
            'resultados' => $this->model->listarResultados($historicoId),
            'assinaturas' => $this->model->listarAssinaturas($historicoId),
            'validation_url' => $this->urlValidacao((string) ($doc['hash_validacao'] ?? '')),
        ];
    }

    private function buscarRascunhoEditavel(int $alunoId): ?array
    {
        foreach ($this->model->listarPorAluno($alunoId) as $doc) {
            if (in_array($doc['status'], ['Rascunho', 'Conferido'], true)) {
                return $doc;
            }
        }
        return null;
    }

    private function reconsolidarInternos(int $historicoId, int $alunoId): void
    {
        $this->model->limparItensInternos($historicoId);
        $existentesExternos = [];
        foreach ($this->model->listarItens($historicoId) as $ex) {
            if (($ex['origem'] ?? '') !== 'Externo') {
                continue;
            }
            $mk = function_exists('mb_strtolower')
                ? mb_strtolower(trim((string) ($ex['componente'] ?? '')), 'UTF-8')
                : strtolower(trim((string) ($ex['componente'] ?? '')));
            $existentesExternos[(string) ($ex['ano_letivo'] ?? '') . '|' . $mk] = true;
        }
        $consolidados = $this->consolidarDoBoletim($alunoId);
        $ordem = 0;
        $anosSerie = [];
        foreach ($consolidados['itens'] as $item) {
            $origem = (($item['origem'] ?? 'Interno') === 'Externo') ? 'Externo' : 'Interno';
            if ($origem === 'Externo') {
                $mk = function_exists('mb_strtolower')
                    ? mb_strtolower(trim((string) ($item['componente'] ?? '')), 'UTF-8')
                    : strtolower(trim((string) ($item['componente'] ?? '')));
                $ek = (string) ($item['ano_letivo'] ?? '') . '|' . $mk;
                if (isset($existentesExternos[$ek])) {
                    continue;
                }
                $existentesExternos[$ek] = true;
            }
            $ordem++;
            $item['historico_id'] = $historicoId;
            $item['origem'] = $origem;
            $item['ordem'] = $origem === 'Externo' ? 1000 + $ordem : $ordem;
            $this->model->inserirItem($item);
            $key = $item['ano_letivo'] . '|' . $item['serie_ano'];
            $anosSerie[$key] = [
                'ano_letivo' => $item['ano_letivo'],
                'serie_ano' => $item['serie_ano'],
                'resultado' => $item['_resultado_ano'] ?? 'Cursando',
            ];
        }
        foreach ($anosSerie as $ar) {
            $this->model->upsertResultado([
                'historico_id' => $historicoId,
                'ano_letivo' => $ar['ano_letivo'],
                'serie_ano' => $ar['serie_ano'],
                'resultado' => $ar['resultado'],
                'observacao' => null,
            ]);
        }
    }

    /**
     * Consolida notas finais por matéria a partir dos boletins gerados.
     *
     * @return array{itens: list<array<string, mixed>>}
     */
    private function consolidarDoBoletim(int $alunoId): array
    {
        $eventos = $this->declarations->getHistorico($alunoId);
        // Quadro anual (bimestre 0/null) antes dos períodos — senão o 1º T2 trava MT II no $seen.
        usort($eventos, static function ($a, $b): int {
            $anoA = (int) ($a['ano_letivo_calc'] ?? $a['ano_letivo'] ?? 0);
            $anoB = (int) ($b['ano_letivo_calc'] ?? $b['ano_letivo'] ?? 0);
            if ($anoA !== $anoB) {
                return $anoA <=> $anoB;
            }
            $bimA = (int) ($a['bimestre'] ?? 0);
            $bimB = (int) ($b['bimestre'] ?? 0);
            $pesoA = ($bimA < 1) ? 0 : (10 + $bimA);
            $pesoB = ($bimB < 1) ? 0 : (10 + $bimB);

            return $pesoA <=> $pesoB;
        });
        $itens = [];
        $seen = [];
        $this->anexarItensHomologados($alunoId, $itens, $seen);
        $this->anexarItensDoFechamentoAberto($alunoId, $itens, $seen);
        $this->anexarItensEscolarizacao($alunoId, $itens, $seen);
        $motor = new \App\Services\ResultadoAcademicoService();
        $ctxAluno = $this->contextoAcademicoDoAluno($alunoId);

        foreach ($eventos as $ev) {
            $ano = (string) ((int) ($ev['ano_letivo_calc'] ?? $ev['ano_letivo'] ?? 0) ?: date('Y'));
            $serie = $this->serieDoAno($alunoId, $ano, trim((string) ($ev['turma_serie'] ?? $ev['serie'] ?? '')));
            $cols = is_array($ev['colunas'] ?? null) ? $ev['colunas'] : [];
            $linhas = is_array($ev['linhas'] ?? null) ? $ev['linhas'] : [];
            $finalCodes = $this->codigosColunaFinal($cols);
            $notaMin = (float) ($ev['nota_minima_aprovacao'] ?? 6);
            $anoInt = (int) $ano;
            $fallbackEv = $motor->regraFallbackDoBoletim(['nota_minima_aprovacao' => $notaMin]);
            $ehQuadroAnual = (int) ($ev['bimestre'] ?? 0) < 1;

            $matrizAno = $this->matrizDoAlunoNoAno($alunoId, $anoInt);
            foreach ($linhas as $lin) {
                $materia = trim((string) ($lin['materia_nome'] ?? ''));
                if ($materia === '') {
                    continue;
                }
                $materiaIdLinha = isset($lin['materia_id']) ? (int) $lin['materia_id'] : 0;
                if ($matrizAno['ids'] !== [] && !$this->materiaCabeNaMatriz($materiaIdLinha, $materia, $matrizAno)) {
                    continue;
                }
                $materiaKey = function_exists('mb_strtolower')
                    ? mb_strtolower($materia, 'UTF-8')
                    : strtolower($materia);
                $key = $ano . '|' . $materiaKey;
                if (isset($seen[$key])) {
                    continue;
                }

                $notas = is_array($lin['notas'] ?? null) ? $lin['notas'] : [];
                $valor = $this->notaAnualDaLinha($notas, $finalCodes, $lin, $ehQuadroAnual, $cols);
                if ($ehQuadroAnual && !\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
                    $porCodigoHist = [];
                    foreach ($notas as $codigoNota => $valorNota) {
                        if (is_numeric($valorNota)) {
                            $porCodigoHist[strtolower(trim((string) $codigoNota))] = (float) $valorNota;
                        }
                    }
                    $mediasHist = $this->mediasPorPeriodoDasNotas($porCodigoHist, $cols);
                    if (count($mediasHist) >= 2 && !$this->resultadoAnualHomologado($alunoId, $anoInt)) {
                        $regraHist = $motor->resolverRegra([
                            'ano_letivo' => $anoInt,
                            'periodo_tipo' => 'ano',
                            'serie_id' => $ctxAluno['serie_id'],
                            'curso_id' => $ctxAluno['curso_id'],
                            'turma_id' => (int) ($ctxAluno['turma_id'] ?? 0),
                            'materia_id' => isset($lin['materia_id']) ? (int) $lin['materia_id'] : null,
                        ]) ?? $fallbackEv;
                        if (is_array($regraHist)) {
                            try {
                                $regraHist = \App\Modulos\Fechamento\Services\CalculoResultadoService::regraDoCadastro(
                                    $regraHist,
                                    (new \App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig())
                                        ->listarDaRegra((int) ($regraHist['id'] ?? 0))
                                );
                            } catch (\Throwable $e) {
                                $regraHist = \App\Modulos\Fechamento\Services\CalculoResultadoService::regraDoCadastro($regraHist);
                            }
                        }
                        $rfHist = null;
                        foreach ($notas as $codigoNota => $valorNota) {
                            $codigoBaixo = strtolower(trim((string) $codigoNota));
                            if (in_array($codigoBaixo, ['rf', 'rec_final', 'recuperacao_final'], true) && is_numeric($valorNota)) {
                                $rfHist = (float) $valorNota;
                            }
                        }
                        $fechadoHist = $this->notaFinalHistorico(is_array($regraHist) ? $regraHist : [], $mediasHist, $rfHist);
                        if ($fechadoHist['nf'] !== null) {
                            $valor = $fechadoHist['nf'];
                        }
                    }
                }
                // Período isolado sem MA: não trava o ano — espera o quadro anual.
                if (!$ehQuadroAnual && !is_numeric($valor)) {
                    continue;
                }
                if (!$ehQuadroAnual && !$this->notaPareceMediaAnual($notas, $valor)) {
                    continue;
                }
                $seen[$key] = true;

                $resultadoAno = 'Cursando';
                $regraLinha = $fallbackEv;
                if (is_numeric($valor)) {
                    $regraLinha = $motor->resolverRegra([
                        'ano_letivo' => $anoInt,
                        'periodo_tipo' => (string) (\App\Core\PeriodoLetivo::doAno($anoInt)['tipo'] ?? 'bimestre'),
                        'serie_id' => $ctxAluno['serie_id'],
                        'curso_id' => $ctxAluno['curso_id'],
                        'materia_id' => isset($lin['materia_id']) ? (int) $lin['materia_id'] : null,
                    ]) ?? $fallbackEv;
                    $avaliado = $motor->avaliar([
                        'media' => (float) $valor,
                        'tem_nota' => true,
                    ], $regraLinha);
                    $sit = (string) ($avaliado['situacao'] ?? '');
                    $resultadoAno = $this->mapearSituacaoHistorico($sit, false);
                }

                $materiaId = isset($lin['materia_id']) ? (int) $lin['materia_id'] : 0;
                $publicado = $this->cargaEFrequenciaPublicada($alunoId, $anoInt);
                $extra = $publicado[$materiaId] ?? null;
                $ch = null;
                if (isset($matrizAno['ch'][$materiaId])) {
                    $ch = (int) $matrizAno['ch'][$materiaId];
                } elseif ($extra && !empty($extra['carga'])) {
                    $ch = (int) $extra['carga'];
                } elseif ($materiaId > 0) {
                    $ch = $this->cargaHorariaDaMatriz($materiaId, (int) ($matrizAno['matriz_id'] ?? 0));
                }
                $freq = null;
                if (isset($lin['frequencia_percentual']) && is_numeric($lin['frequencia_percentual'])) {
                    $freq = (float) $lin['frequencia_percentual'];
                } elseif ($extra && $extra['freq'] !== null) {
                    $freq = $extra['freq'];
                }

                $itens[] = [
                    'ano_letivo' => $ano,
                    'serie_ano' => $serie,
                    'componente' => $materia,
                    'materia_id' => $materiaId > 0 ? $materiaId : null,
                    'resultado_valor' => $this->formatarNotaHistorico($valor, $regraLinha),
                    'carga_horaria' => $ch,
                    'frequencia_percentual' => $freq,
                    '_resultado_ano' => $resultadoAno,
                ];
            }
        }

        return ['itens' => $itens];
    }

    /**
     * Anos da ficha viva / importação (escolarizacao_*), inclusive outra escola.
     *
     * @param list<array<string, mixed>> $itens
     * @param array<string, true> $seen
     */
    private function anexarItensEscolarizacao(int $alunoId, array &$itens, array &$seen): void
    {
        try {
            $svc = new \App\Modulos\VidaEscolar\Services\VidaEscolarService();
            if (!$svc->model()->schemaPronto()) {
                return;
            }
            foreach ($svc->itensParaHistoricoOficial($alunoId) as $item) {
                $materia = trim((string) ($item['componente'] ?? ''));
                $ano = (string) ($item['ano_letivo'] ?? '');
                if ($materia === '' || $ano === '') {
                    continue;
                }
                $materiaKey = function_exists('mb_strtolower')
                    ? mb_strtolower($materia, 'UTF-8')
                    : strtolower($materia);
                $key = $ano . '|' . $materiaKey;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $itens[] = $item;
            }
        } catch (\Throwable $e) {
            // módulo/migration ainda não aplicados
        }
    }

    /**
     * Prefere o snapshot homologado (resultado_academico) em vez de reavaliar o boletim.
     *
     * @param list<array<string, mixed>> $itens
     * @param array<string, true> $seen
     */
    private function anexarItensHomologados(int $alunoId, array &$itens, array &$seen): void
    {
        try {
            $model = new \App\Models\Education\ResultadoAcademico();
            if (!$model->schemaPronto()) {
                return;
            }
            $motor = new \App\Services\ResultadoAcademicoService();
            $ctxAluno = $this->contextoAcademicoDoAluno($alunoId);
            $docs = $model->listarPorAluno($alunoId);
            usort($docs, static function ($a, $b) {
                return strcmp((string) ($b['homologado_em'] ?? ''), (string) ($a['homologado_em'] ?? ''));
            });
            foreach ($docs as $doc) {
                if ((string) ($doc['status'] ?? '') !== 'homologado') {
                    continue;
                }
                if ((string) ($doc['periodo_tipo'] ?? '') !== 'ano') {
                    continue;
                }
                $ano = (string) ((int) ($doc['ano_letivo'] ?? 0));
                if ($ano === '0') {
                    continue;
                }
                $serie = $this->serieDoAno($alunoId, $ano, trim((string) ($doc['turma_serie'] ?? '')));
                $resultadoAno = $this->mapearSituacaoHistorico((string) ($doc['situacao'] ?? ''), true);
                foreach ($model->listarItens((int) $doc['id']) as $item) {
                    $materia = trim((string) ($item['materia_nome'] ?? ''));
                    if ($materia === '') {
                        continue;
                    }
                    $materiaKey = function_exists('mb_strtolower')
                        ? mb_strtolower($materia, 'UTF-8')
                        : strtolower($materia);
                    $key = $ano . '|' . $materiaKey;
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $valor = $item['media_final'] ?? $item['media'] ?? null;
                    $anoInt = (int) $ano;
                    $regraLinha = $motor->resolverRegra([
                        'ano_letivo' => $anoInt,
                        'periodo_tipo' => (string) (\App\Core\PeriodoLetivo::doAno($anoInt)['tipo'] ?? 'ano'),
                        'serie_id' => $ctxAluno['serie_id'],
                        'curso_id' => $ctxAluno['curso_id'],
                        'materia_id' => isset($item['materia_id']) ? (int) $item['materia_id'] : null,
                    ]) ?? ['decimal_places' => 1];
                    $itens[] = [
                        'ano_letivo' => $ano,
                        'serie_ano' => $serie,
                        'componente' => $materia,
                        'materia_id' => isset($item['materia_id']) ? (int) $item['materia_id'] : null,
                        'resultado_valor' => $this->formatarNotaHistorico($valor, $regraLinha),
                        'carga_horaria' => isset($item['carga_horaria']) && $item['carga_horaria'] !== '' && $item['carga_horaria'] !== null
                            ? (int) $item['carga_horaria']
                            : (!empty($item['materia_id']) ? $this->cargaHorariaMateria((int) $item['materia_id']) : null),
                        'frequencia_percentual' => $item['frequencia_percentual'] ?? ($doc['frequencia_percentual'] ?? null),
                        '_resultado_ano' => $resultadoAno,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // schema ainda não aplicado — cai no boletim gerado
        }
    }

    /**
     * Linhas do histórico de um ano a partir do fechamento (payload de
     * ResultadoHomologacaoService::payloadAluno): a nota final e a situação são as do
     * fechamento, sem refazer a conta. Sem homologação, o resultado do ano é "Cursando".
     *
     * @param array<string,mixed> $payload
     * @return list<array<string,mixed>>
     */
    public static function itensDoFechamento(array $payload, string $ano, string $serie, int $casas = 1): array
    {
        $homologado = !empty($payload['_homologado']) || ($payload['status'] ?? '') === 'homologado';
        $resultadoAno = self::mapearSituacaoHistorico((string) ($payload['situacao'] ?? ''), $homologado);
        if (!$homologado) {
            $resultadoAno = 'Cursando';
        }
        if (!in_array($casas, [0, 1, 2], true)) {
            $casas = 1;
        }
        $itens = [];
        foreach ((array) ($payload['componentes'] ?? []) as $comp) {
            if (!is_array($comp)) {
                continue;
            }
            $nome = trim((string) ($comp['materia_nome'] ?? $comp['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $valor = $comp['media_final'] ?? $comp['media'] ?? null;
            $ch = $comp['carga_horaria'] ?? null;
            $freq = $comp['frequencia_percentual'] ?? null;
            $mid = (int) ($comp['materia_id'] ?? 0);
            $itens[] = [
                'ano_letivo' => $ano,
                'serie_ano' => $serie,
                'componente' => $nome,
                'materia_id' => $mid > 0 ? $mid : null,
                'resultado_valor' => is_numeric($valor) ? number_format((float) $valor, $casas, ',', '.') : null,
                'carga_horaria' => is_numeric($ch) ? (int) $ch : null,
                'frequencia_percentual' => is_numeric($freq) ? (float) $freq : null,
                '_resultado_ano' => $resultadoAno,
            ];
        }

        return $itens;
    }

    /**
     * Anos ainda não homologados em que o aluno tem turma no fechamento: o histórico lê a
     * prévia do fechamento (mesma fonte da ficha), não as colunas do boletim gerado.
     *
     * @param list<array<string, mixed>> $itens
     * @param array<string, true> $seen
     */
    private function anexarItensDoFechamentoAberto(int $alunoId, array &$itens, array &$seen): void
    {
        if (\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
            return;
        }
        try {
            $rows = $this->db->fetchAll(
                "SELECT al.ano, m.turma_id
                   FROM matricula m
                   INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id
                  WHERE m.aluno_id = :aluno AND m.turma_id IS NOT NULL
                    AND m.status IN ('ativa', 'concluido')
                  ORDER BY al.ano, m.id DESC",
                ['aluno' => $alunoId]
            ) ?: [];
        } catch (\Throwable $e) {
            return;
        }
        $porAno = [];
        foreach ($rows as $row) {
            $ano = (int) ($row['ano'] ?? 0);
            if ($ano > 0 && !isset($porAno[$ano])) {
                $porAno[$ano] = (int) ($row['turma_id'] ?? 0);
            }
        }
        if ($porAno === []) {
            return;
        }
        try {
            $fechamento = new \App\Modulos\Fechamento\Services\ResultadoHomologacaoService();
        } catch (\Throwable $e) {
            return;
        }
        foreach ($porAno as $ano => $turmaId) {
            if ($turmaId <= 0 || $this->resultadoAnualHomologado($alunoId, $ano)) {
                continue;
            }
            try {
                $payload = $fechamento->payloadAluno($alunoId, $turmaId, $ano);
            } catch (\Throwable $e) {
                error_log('Histórico: fechamento aluno #' . $alunoId . ' ' . $ano . ': ' . $e->getMessage());
                continue;
            }
            if (!is_array($payload) || empty($payload['componentes'])) {
                continue;
            }
            $anoTxt = (string) $ano;
            $serie = $this->serieDoAno($alunoId, $anoTxt, '');
            $matriz = $this->matrizDoAlunoNoAno($alunoId, $ano);
            $casas = (int) ($payload['regra']['decimal_places'] ?? 1);
            foreach (self::itensDoFechamento($payload, $anoTxt, $serie, $casas) as $item) {
                $chave = $anoTxt . '|' . mb_strtolower((string) $item['componente'], 'UTF-8');
                if (isset($seen[$chave])) {
                    continue;
                }
                $mid = (int) ($item['materia_id'] ?? 0);
                if ($item['carga_horaria'] === null && $mid > 0 && isset($matriz['ch'][$mid])) {
                    $item['carga_horaria'] = (int) $matriz['ch'][$mid];
                }
                $seen[$chave] = true;
                $itens[] = $item;
            }
        }
    }

    private static function mapearSituacaoHistorico(string $sit, bool $homologado = false): string
    {
        $rotulo = match ($sit) {
            'aprovado', 'aprovado_recuperacao', 'aproveitamento', 'dispensado', 'progressao_parcial' => 'Aprovado',
            'aprovado_conselho' => 'Aprovado',
            'reprovado_rendimento', 'reprovado_frequencia',
            'recuperacao', 'exame_final', 'resultado_pendente', 'dependencia' => 'Retido',
            'transferido' => 'Transferido',
            'desistente' => 'Evadido',
            'falecido' => 'Falecido',
            'saida_sem_motivo' => 'Saída sem motivo informado',
            default => 'Cursando',
        };
        if (!$homologado && $rotulo === 'Retido') {
            return 'Cursando';
        }

        return $rotulo;
    }

    private function resultadoAnualHomologado(int $alunoId, int $ano): bool
    {
        if ($alunoId <= 0 || $ano <= 0) {
            return false;
        }
        try {
            $row = $this->db->fetch(
                "SELECT id FROM resultado_academico
                  WHERE aluno_id = :aluno AND ano_letivo = :ano
                    AND periodo_tipo = 'ano' AND status = 'homologado'
                  LIMIT 1",
                ['aluno' => $alunoId, 'ano' => $ano]
            );
        } catch (\Throwable $e) {
            return false;
        }

        return !empty($row['id']);
    }

    /**
     * Média anual (MA). Prefere colunas cujo nome/layout é anual; em período isolado não usa MT.
     *
     * @param array<string,mixed> $notas
     * @param list<string> $finalCodes
     * @param array<string,mixed> $lin
     * @param list<array<string,mixed>> $cols
     */
    /**
     * @param array<string,mixed> $regra
     * @param array<int,float|array<string,mixed>> $medias
     * @return array{ma:?float,nf:?float,codigo:string,rotulo:string,avisos:list<string>}
     */
    public static function notaFinalHistorico(array $regra, array $medias, mixed $rf): array
    {
        if (\App\Modulos\Boletim26Colag\Services\Boletim26ColagService::ativo()) {
            $nums = [];
            foreach ($medias as $media) {
                if (is_array($media) && is_numeric($media['mt'] ?? $media['media'] ?? null)) {
                    $nums[] = (float) ($media['mt'] ?? $media['media']);
                } elseif (is_numeric($media)) {
                    $nums[] = (float) $media;
                }
            }
            $media = $nums !== [] ? array_sum($nums) / count($nums) : null;

            return [
                'ma' => $media,
                'nf' => $media,
                'codigo' => 'aprovado',
                'rotulo' => 'Aprovado',
                'avisos' => [],
            ];
        }

        return \App\Modulos\Fechamento\Services\NotaFinalSaida::doHistorico($regra, $medias, $rf);
    }

    private function notaAnualDaLinha(
        array $notas,
        array $finalCodes,
        array $lin,
        bool $quadroAnual = true,
        array $cols = []
    ): mixed {
        $porCodigo = [];
        foreach ($notas as $codigo => $valor) {
            $num = $this->valorNumericoNota($valor);
            if ($num === null) {
                continue;
            }
            $porCodigo[strtolower(trim((string) $codigo))] = $num;
        }

        // Códigos semânticos + colunas detectadas por nome/layout (ex.: coluna "MA" com codigo media_4).
        $anuaisFortes = array_values(array_unique(array_merge(
            ['ma', 'media_anual', 'mf', 'resultado_final'],
            $this->codigosAnuaisDasColunas($cols)
        )));
        foreach ($anuaisFortes as $codigo) {
            if (isset($porCodigo[$codigo])) {
                return $porCodigo[$codigo];
            }
        }

        $periodos = $this->mediasPorPeriodoDasNotas($porCodigo, $cols);
        if ($quadroAnual && count($periodos) >= 2) {
            return array_sum($periodos) / count($periodos);
        }

        if ($quadroAnual) {
            foreach ($finalCodes as $code) {
                $cod = strtolower(trim((string) $code));
                if ($cod === '' || $this->codigoEhDePeriodo($cod) || $this->codigoEhDeRecuperacao($cod)) {
                    continue;
                }
                if ($this->codigoPareceMtDePeriodo($cod) || in_array($cod, $this->codigosPeriodoDasColunas($cols), true)) {
                    continue;
                }
                if (isset($porCodigo[$cod])) {
                    return $porCodigo[$cod];
                }
                $numNota = $this->valorNumericoNota($notas[$code] ?? null);
                if ($numNota !== null) {
                    return $numNota;
                }
            }
            if (count($periodos) === 1) {
                return reset($periodos);
            }
            if (isset($porCodigo['media_final']) && !$this->colunaCodigoEhPeriodo($cols, 'media_final')) {
                return $porCodigo['media_final'];
            }
            $linMf = $this->valorNumericoNota($lin['media_final'] ?? null);
            if ($linMf !== null && !$this->colunaCodigoEhPeriodo($cols, 'media_final')) {
                return $linMf;
            }
        }

        return null;
    }

    /**
     * Códigos de coluna cuja etiqueta/layout indica média anual (qualquer escola/layout).
     *
     * @param list<array<string,mixed>> $cols
     * @return list<string>
     */
    private function codigosAnuaisDasColunas(array $cols): array
    {
        $out = [];
        foreach ($cols as $c) {
            $code = strtolower(trim((string) ($c['codigo'] ?? '')));
            if ($code === '') {
                continue;
            }
            $nome = $this->normalizarRotuloColuna((string) ($c['nome'] ?? ''));
            $group = strtolower(trim((string) ($c['layout_group'] ?? '')));
            $type = strtolower(trim((string) ($c['layout_type'] ?? '')));
            if ($this->rotuloPareceMediaAnual($nome)) {
                $out[] = $code;
                continue;
            }
            if ($group === 'final' && in_array($type, ['media', ''], true) && !$this->rotuloPareceMediaPeriodo($nome)) {
                $out[] = $code;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param list<array<string,mixed>> $cols
     * @return list<string>
     */
    private function codigosPeriodoDasColunas(array $cols): array
    {
        $out = [];
        foreach ($cols as $c) {
            $code = strtolower(trim((string) ($c['codigo'] ?? '')));
            if ($code === '') {
                continue;
            }
            $nome = $this->normalizarRotuloColuna((string) ($c['nome'] ?? ''));
            $group = strtolower(trim((string) ($c['layout_group'] ?? '')));
            if ($this->rotuloPareceMediaPeriodo($nome) || preg_match('/^b[1-4]$/', $group) === 1) {
                if ($this->rotuloPareceMediaPeriodo($nome) || $this->codigoPareceMtDePeriodo($code) || $this->numeroPeriodoDoCodigo($code) !== null) {
                    $out[] = $code;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** @param list<array<string,mixed>> $cols */
    private function colunaCodigoEhPeriodo(array $cols, string $codigo): bool
    {
        $codigo = strtolower(trim($codigo));
        foreach ($cols as $c) {
            if (strtolower(trim((string) ($c['codigo'] ?? ''))) !== $codigo) {
                continue;
            }
            $nome = $this->normalizarRotuloColuna((string) ($c['nome'] ?? ''));
            if ($this->rotuloPareceMediaPeriodo($nome)) {
                return true;
            }
            $group = strtolower(trim((string) ($c['layout_group'] ?? '')));
            if (preg_match('/^b[1-4]$/', $group) === 1) {
                return true;
            }
        }

        return false;
    }

    private function normalizarRotuloColuna(string $nome): string
    {
        $n = function_exists('mb_strtolower') ? mb_strtolower(trim($nome), 'UTF-8') : strtolower(trim($nome));
        $n = preg_replace('/\s+/u', ' ', $n) ?? $n;

        return $n;
    }

    private function rotuloPareceMediaAnual(string $nome): bool
    {
        if ($nome === '') {
            return false;
        }
        // "média final" sozinho costuma ser MT do período — só MA / média anual / MF.
        if (in_array($nome, ['ma', 'mf', 'média anual', 'media anual', 'media final anual', 'média final anual'], true)) {
            return true;
        }
        if (preg_match('/^(ma|mf|m\.?\s*a\.?)$/u', $nome) === 1) {
            return true;
        }

        return preg_match('/m[eé]dia\s+anual/u', $nome) === 1;
    }

    private function rotuloPareceMediaPeriodo(string $nome): bool
    {
        if ($nome === '') {
            return false;
        }
        if (preg_match('/^(mt|mu|m\.?\s*t\.?)(\s*[i1-4ºª.]*)?$/u', $nome) === 1) {
            return true;
        }
        if (preg_match('/\b(mt|mu)\b/u', $nome) === 1) {
            return true;
        }
        if (preg_match('/m[eé]dia\s+(do\s+)?([1-4]|[ií]+|[ºª]|bim|trim|sem)/u', $nome) === 1) {
            return true;
        }

        return false;
    }

    private function valorNumericoNota(mixed $valor): ?float
    {
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }
        if (!is_string($valor) && !is_numeric($valor)) {
            return null;
        }
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        $texto = str_replace(["\xc2\xa0", ' '], '', $texto);
        if (preg_match('/^-?\d{1,3}(\.\d{3})+,\d+$/', $texto) === 1) {
            $texto = str_replace('.', '', $texto);
            $texto = str_replace(',', '.', $texto);
        } elseif (preg_match('/^-?\d+,\d+$/', $texto) === 1) {
            $texto = str_replace(',', '.', $texto);
        }
        if (!is_numeric($texto)) {
            return null;
        }

        return (float) $texto;
    }

    /** MT de um trimestre/bimestre no quadro (não confundir com a MA). */
    private function codigoPareceMtDePeriodo(string $code): bool
    {
        $cod = strtolower(trim($code));
        if (in_array($cod, ['media_final', 'media_bim', 'media', 'mt'], true)) {
            return true;
        }

        return preg_match('/^(?:b[1-4]_)?mt$|^media_[1-3]$|^mt[1-4]$/', $cod) === 1;
    }

    /**
     * @param array<string,mixed> $notas
     */
    private function notaPareceMediaAnual(array $notas, mixed $valor): bool
    {
        if (!is_numeric($valor)) {
            return false;
        }
        foreach ($notas as $codigo => $nota) {
            if (!is_numeric($nota)) {
                continue;
            }
            $cod = strtolower(trim((string) $codigo));
            if (in_array($cod, ['ma', 'media_anual', 'mf', 'resultado_final'], true)) {
                return abs((float) $nota - (float) $valor) < 0.051;
            }
        }

        return false;
    }

    private function codigoEhDePeriodo(string $code): bool
    {
        return $this->numeroPeriodoDoCodigo($code) !== null;
    }

    /**
     * Uma média por período (1..4). Prefere bN_mt/bN_media/mtN; se faltar, usa bN_mu.
     * Usa nome/layout das colunas quando existir (MT em b1..b4).
     *
     * @param array<string,mixed> $porCodigo
     * @param list<array<string,mixed>> $cols
     * @return array<int,float>
     */
    private function mediasPorPeriodoDasNotas(array $porCodigo, array $cols = []): array
    {
        $medias = [];
        $fallbackMu = [];
        $anuais = array_fill_keys($this->codigosAnuaisDasColunas($cols), true);

        foreach ($cols as $c) {
            $code = strtolower(trim((string) ($c['codigo'] ?? '')));
            if ($code === '' || !isset($porCodigo[$code]) || isset($anuais[$code])) {
                continue;
            }
            $nome = $this->normalizarRotuloColuna((string) ($c['nome'] ?? ''));
            $group = strtolower(trim((string) ($c['layout_group'] ?? '')));
            $numero = null;
            if (preg_match('/^b([1-4])$/', $group, $m) === 1) {
                $numero = (int) $m[1];
            }
            if ($numero === null) {
                $numero = $this->numeroPeriodoDoCodigo($code);
            }
            if ($numero === null || $numero < 1 || $numero > 4) {
                continue;
            }
            if (!$this->rotuloPareceMediaPeriodo($nome) && !$this->codigoPareceMtDePeriodo($code) && $this->numeroPeriodoDoCodigo($code) === null) {
                continue;
            }
            if (preg_match('/(^|_)mu$/', $code) === 1 || $nome === 'mu') {
                $fallbackMu[$numero] = (float) $porCodigo[$code];
                continue;
            }
            if (!isset($medias[$numero])) {
                $medias[$numero] = (float) $porCodigo[$code];
            }
        }

        foreach ($porCodigo as $cod => $valor) {
            if (!is_numeric($valor) || $this->codigoEhDeRecuperacao((string) $cod)) {
                continue;
            }
            $chave = strtolower(trim((string) $cod));
            if (isset($anuais[$chave])) {
                continue;
            }
            if ($chave === 'media_final') {
                continue;
            }
            $numero = $this->numeroPeriodoDoCodigo($chave);
            if ($numero === null) {
                continue;
            }
            if (preg_match('/^b[1-4]_mu$/', $chave) === 1) {
                $fallbackMu[$numero] = (float) $valor;
                continue;
            }
            if (!isset($medias[$numero])) {
                $medias[$numero] = (float) $valor;
            }
        }

        $temMa = isset($porCodigo['ma']) || isset($porCodigo['media_anual']) || isset($porCodigo['mf']);
        foreach ($anuais as $codAnual => $_) {
            if (isset($porCodigo[$codAnual])) {
                $temMa = true;
                break;
            }
        }
        $temOutroPeriodo = $medias !== [] || $fallbackMu !== [];
        $mediaFinalEhPeriodo = $this->colunaCodigoEhPeriodo($cols, 'media_final')
            || ($cols === [] && ($temMa || $temOutroPeriodo));
        if (
            isset($porCodigo['media_final'])
            && is_numeric($porCodigo['media_final'])
            && $mediaFinalEhPeriodo
            && ($temMa || $temOutroPeriodo)
            && !isset($medias[2])
        ) {
            $medias[2] = (float) $porCodigo['media_final'];
        }
        foreach ($fallbackMu as $numero => $valor) {
            if (!isset($medias[$numero])) {
                $medias[$numero] = $valor;
            }
        }
        ksort($medias);

        return $medias;
    }

    private function numeroPeriodoDoCodigo(string $code): ?int
    {
        $cod = strtolower(trim($code));
        $mapa = [
            't1' => 1, 'mt1' => 1, 'media_t1' => 1, 'b1' => 1, 'media_b1' => 1, 'b1_media' => 1, 'b1_mt' => 1, 'b1_mu' => 1, 'mt' => 1, 'media_1' => 1, 'media_bim' => 1,
            't2' => 2, 'mt2' => 2, 'media_t2' => 2, 'b2' => 2, 'media_b2' => 2, 'b2_media' => 2, 'b2_mt' => 2, 'b2_mu' => 2, 'media_2' => 2,
            't3' => 3, 'mt3' => 3, 'media_t3' => 3, 'b3' => 3, 'media_b3' => 3, 'b3_media' => 3, 'b3_mt' => 3, 'b3_mu' => 3, 'media_3' => 3,
            't4' => 4, 'mt4' => 4, 'media_t4' => 4, 'b4' => 4, 'media_b4' => 4, 'b4_media' => 4, 'b4_mt' => 4, 'b4_mu' => 4,
        ];
        if (isset($mapa[$cod])) {
            return $mapa[$cod];
        }
        if (preg_match('/^b([1-4])_(?:media|mt|mu)$/', $cod, $m) === 1) {
            return (int) $m[1];
        }
        // media_N só é período 1..3 por convenção de quadro; N=4 costuma ser anual (ver cols/nome).
        if (preg_match('/^media_([1-3])$/', $cod, $m) === 1) {
            return (int) $m[1];
        }
        if (preg_match('/^(?:mt|media_t|media_b|t|s)[_\-]?([1-4])$/', $cod, $m) === 1) {
            return (int) $m[1];
        }
        if (preg_match('/^b([1-4])$/', $cod, $m) === 1) {
            return (int) $m[1];
        }

        return null;
    }

    private function codigoEhDeRecuperacao(string $code): bool
    {
        $cod = strtolower(trim($code));

        return preg_match('/^(rec\d*|recuperacao)/', $cod) === 1;
    }

    /**
     * @return array{matriz_id:int,ids:array<int,bool>,nomes:array<string,int>,ch:array<int,int>}
     */
    private function matrizDoAlunoNoAno(int $alunoId, int $ano): array
    {
        static $cache = [];
        $chave = $alunoId . ':' . $ano;
        if (isset($cache[$chave])) {
            return $cache[$chave];
        }
        $vazio = ['matriz_id' => 0, 'ids' => [], 'nomes' => [], 'ch' => []];
        try {
            $turma = $this->db->fetch(
                "SELECT t.matriz_curricular_id
                 FROM matricula m
                 INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id AND al.ano = :ano
                 INNER JOIN turmas t ON t.id = m.turma_id
                 WHERE m.aluno_id = :aluno AND m.status IN ('ativa', 'concluido')
                 ORDER BY (m.status = 'ativa') DESC, m.id DESC
                 LIMIT 1",
                ['ano' => $ano, 'aluno' => $alunoId]
            );
            $matrizId = (int) ($turma['matriz_curricular_id'] ?? 0);
            if ($matrizId <= 0) {
                $cache[$chave] = $vazio;

                return $vazio;
            }
            $cabeca = $this->db->fetch(
                'SELECT dias_letivos_previstos FROM matrizes_curriculares WHERE id = :id',
                ['id' => $matrizId]
            );
            $dias = (int) ($cabeca['dias_letivos_previstos'] ?? 0);
            $semanas = $dias > 0 ? (int) max(1, round($dias / 5)) : 0;
            $rows = $this->db->fetchAll(
                'SELECT c.materia_id, c.aulas_semana, m.nome
                 FROM matrizes_curriculares_componentes c
                 INNER JOIN materias m ON m.id = c.materia_id
                 WHERE c.matriz_id = :id',
                ['id' => $matrizId]
            ) ?: [];
            $ids = [];
            $nomes = [];
            $ch = [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $mid = (int) ($row['materia_id'] ?? 0);
                if ($mid <= 0) {
                    continue;
                }
                $ids[$mid] = true;
                $nome = $this->normalizarNomeMateria((string) ($row['nome'] ?? ''));
                if ($nome !== '') {
                    $nomes[$nome] = $mid;
                }
                $aulas = (int) ($row['aulas_semana'] ?? 0);
                if ($aulas > 0 && $semanas > 0) {
                    $ch[$mid] = $aulas * $semanas;
                }
            }
            $cache[$chave] = [
                'matriz_id' => $matrizId,
                'ids' => $ids,
                'nomes' => $nomes,
                'ch' => $ch,
            ];
        } catch (\Throwable $e) {
            $cache[$chave] = $vazio;
        }

        return $cache[$chave];
    }

    /**
     * @param array{matriz_id:int,ids:array<int,bool>,nomes:array<string,int>,ch:array<int,int>} $matriz
     */
    private function materiaCabeNaMatriz(int $materiaId, string $nome, array $matriz): bool
    {
        if ($materiaId > 0 && isset($matriz['ids'][$materiaId])) {
            return true;
        }
        $chave = $this->normalizarNomeMateria($nome);

        return $chave !== '' && isset($matriz['nomes'][$chave]);
    }

    private function normalizarNomeMateria(string $nome): string
    {
        $nome = function_exists('mb_strtolower') ? mb_strtolower(trim($nome), 'UTF-8') : strtolower(trim($nome));

        return preg_replace('/\s+/u', ' ', $nome) ?? '';
    }

    private function cargaHorariaDaMatriz(int $materiaId, int $matrizId): ?int
    {
        if ($materiaId <= 0) {
            return null;
        }
        if ($matrizId > 0) {
            try {
                $row = $this->db->fetch(
                    'SELECT c.aulas_semana, z.dias_letivos_previstos
                     FROM matrizes_curriculares_componentes c
                     INNER JOIN matrizes_curriculares z ON z.id = c.matriz_id
                     WHERE c.matriz_id = :matriz AND c.materia_id = :materia
                     LIMIT 1',
                    ['matriz' => $matrizId, 'materia' => $materiaId]
                );
                $aulas = (int) ($row['aulas_semana'] ?? 0);
                $dias = (int) ($row['dias_letivos_previstos'] ?? 0);
                if ($aulas > 0 && $dias > 0) {
                    return $aulas * (int) max(1, round($dias / 5));
                }
            } catch (\Throwable $e) {
                error_log('cargaHorariaDaMatriz: ' . $e->getMessage());
            }
        }

        return $this->cargaHorariaMateria($materiaId);
    }

    /**
     * @param list<array<string, mixed>> $cols
     * @return list<string>
     */
    private function codigosColunaFinal(array $cols): array
    {
        $preferidos = [];
        $medias = [];
        foreach ($cols as $c) {
            $code = (string) ($c['codigo'] ?? '');
            if ($code === '') {
                continue;
            }
            $group = strtolower((string) ($c['layout_group'] ?? ''));
            $type = strtolower((string) ($c['layout_type'] ?? ''));
            $nome = function_exists('mb_strtolower')
                ? mb_strtolower((string) ($c['nome'] ?? ''), 'UTF-8')
                : strtolower((string) ($c['nome'] ?? ''));
            if ($group === 'final' && in_array($type, ['media', 'resultado', ''], true)) {
                $preferidos[] = $code;
            } elseif (strpos($nome, 'final') !== false || strpos($nome, 'média final') !== false || strpos($nome, 'media final') !== false) {
                $preferidos[] = $code;
            } elseif ($type === 'media' || strpos($nome, 'média') !== false || strpos($nome, 'media') !== false) {
                $medias[] = $code;
            }
        }
        return array_values(array_unique(array_merge($preferidos, $medias)));
    }

    /**
     * @param mixed $valor
     * @param array<string, mixed> $regra
     */
    private function formatarNotaHistorico($valor, array $regra): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $texto = trim((string) $valor);
        $normalizado = str_replace(',', '.', $texto);
        if (!is_numeric($normalizado)) {
            return $texto;
        }
        $casas = (int) ($regra['decimal_places'] ?? 1);
        if (!in_array($casas, [0, 1, 2], true)) {
            $casas = 1;
        }

        return number_format((float) $normalizado, $casas, ',', '.');
    }

    /**
     * @return array<int, array{carga:?int,freq:?float}>
     */
    private function cargaEFrequenciaPublicada(int $alunoId, int $ano): array
    {
        static $cache = [];
        $chave = $alunoId . ':' . $ano;
        if (isset($cache[$chave])) {
            return $cache[$chave];
        }
        $cache[$chave] = [];
        try {
            $rows = $this->db->fetchAll(
                "SELECT i.materia_id, i.carga_horaria, i.frequencia_percentual
                 FROM resultado_academico_itens i
                 INNER JOIN resultado_academico r ON r.id = i.resultado_id
                 WHERE r.aluno_id = :aluno AND r.ano_letivo = :ano AND r.periodo_tipo = 'ano'
                 ORDER BY r.id DESC",
                ['aluno' => $alunoId, 'ano' => $ano]
            ) ?: [];
            foreach ($rows as $row) {
                $materiaId = (int) ($row['materia_id'] ?? 0);
                if ($materiaId <= 0 || isset($cache[$chave][$materiaId])) {
                    continue;
                }
                $cache[$chave][$materiaId] = [
                    'carga' => isset($row['carga_horaria']) && $row['carga_horaria'] !== null && $row['carga_horaria'] !== ''
                        ? (int) $row['carga_horaria'] : null,
                    'freq' => isset($row['frequencia_percentual']) && is_numeric($row['frequencia_percentual'])
                        ? (float) $row['frequencia_percentual'] : null,
                ];
            }
        } catch (\Throwable $e) {
            $cache[$chave] = [];
        }

        return $cache[$chave];
    }

    private function cargaHorariaMateria(int $materiaId): ?int
    {
        try {
            if ($this->db->fetch("SHOW TABLES LIKE 'plano_curso'") !== false) {
            $row = $this->db->fetch(
                "SELECT carga_horaria_prevista
                 FROM plano_curso
                 WHERE materia_id = :m
                 ORDER BY id DESC
                 LIMIT 1",
                ['m' => $materiaId]
            );
            if ($row && (int) ($row['carga_horaria_prevista'] ?? 0) > 0) {
                return (int) $row['carga_horaria_prevista'];
            }
            }
        } catch (\Throwable $e) {
            // opcional
        }
        try {
            $matriz = $this->db->fetch(
                "SELECT mcc.aulas_semana, mz.duracao_padrao_aula_minutos, mz.dias_letivos_previstos
                 FROM matrizes_curriculares_componentes mcc
                 INNER JOIN matrizes_curriculares mz ON mz.id = mcc.matriz_id
                 WHERE mcc.materia_id = :m
                 ORDER BY mz.id DESC
                 LIMIT 1",
                ['m' => $materiaId]
            );
            if (!is_array($matriz)) {
                return null;
            }
            $aulas = (int) ($matriz['aulas_semana'] ?? 0);
            $dias = (int) ($matriz['dias_letivos_previstos'] ?? 0);
            if ($aulas > 0 && $dias > 0) {
                $semanas = (int) max(1, round($dias / 5));

                return $aulas * $semanas;
            }
        } catch (\Throwable $e) {
            // opcional
        }
        return null;
    }

    /**
     * @return array{serie_id:?int,curso_id:?int}
     */
    private function contextoAcademicoDoAluno(int $alunoId): array
    {
        $vazio = ['serie_id' => null, 'curso_id' => null];
        if ($alunoId <= 0) {
            return $vazio;
        }
        try {
            $row = $this->db->fetch(
                "SELECT t.serie_id, t.curso_novo_id
                 FROM alunos a
                 LEFT JOIN turmas t ON t.id = a.turma_id
                 WHERE a.id = :id
                 LIMIT 1",
                ['id' => $alunoId]
            );
            if (!$row) {
                return $vazio;
            }
            $serie = (int) ($row['serie_id'] ?? 0);
            $curso = (int) ($row['curso_novo_id'] ?? 0);
            return [
                'serie_id' => $serie > 0 ? $serie : null,
                'curso_id' => $curso > 0 ? $curso : null,
            ];
        } catch (\Throwable $e) {
            return $vazio;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function montarPayload(int $historicoId): array
    {
        $doc = $this->model->findById($historicoId);
        $alunoId = (int) ($doc['aluno_id'] ?? 0);
        $aluno = $this->declarations->getAluno($alunoId) ?: [];
        $unidade = $this->declarations->getUnidadeForAluno($aluno) ?: [];
        $itens = $this->model->listarItens($historicoId);

        return [
            'aluno' => $aluno,
            'unidade' => $unidade,
            'itens' => $itens,
            'resultados' => $this->model->listarResultados($historicoId),
            'estudos' => $this->estudosDoAluno($alunoId, $unidade, $itens),
            'observacoes_gerais' => $doc['observacoes_gerais'] ?? null,
            'numero_registro_sed' => $doc['numero_registro_sed'] ?? null,
            'finalidade' => $doc['finalidade'] ?? 'Solicitacao',
            'versao' => (int) ($doc['versao'] ?? 1),
        ];
    }

    /**
     * Anos cursados nesta escola e em escolas anteriores, para o quadro de estudos do histórico.
     *
     * @param array<string,mixed> $unidade
     * @param list<array<string,mixed>> $itens
     * @return list<array{ano_letivo:string,serie_ano:string,escola:string,municipio:string,uf:string}>
     */
    private function estudosDoAluno(int $alunoId, array $unidade, array $itens): array
    {
        $escolaAtual = trim((string) ($unidade['razao_social'] ?? $unidade['nome'] ?? ''));
        $cidadeAtual = trim((string) ($unidade['cidade'] ?? $unidade['municipio'] ?? ''));
        $ufAtual = trim((string) ($unidade['estado'] ?? $unidade['uf'] ?? ''));
        $linhas = [];
        $vistos = [];
        $temExterno = false;
        foreach ($this->anosEscolarizacaoDoAluno($alunoId) as $ano) {
            $anoLetivo = trim((string) ($ano['ano_letivo'] ?? ''));
            $serie = trim((string) ($ano['serie_ano'] ?? ''));
            $chave = $anoLetivo . '|' . $serie;
            if ($anoLetivo === '' || isset($vistos[$chave])) {
                continue;
            }
            $externo = (string) ($ano['origem'] ?? '') === 'externo';
            $escola = trim((string) ($ano['escola_nome'] ?? ''));
            if ($escola === '' && !$externo) {
                $escola = $escolaAtual;
            }
            if ($externo) {
                $temExterno = true;
            }
            $vistos[$chave] = true;
            $linhas[] = [
                'ano_letivo' => $anoLetivo,
                'serie_ano' => $serie !== '' ? $serie : 'Série não informada',
                'escola' => $escola !== '' ? $escola : ($externo ? 'Escola anterior' : $escolaAtual),
                'municipio' => trim((string) ($ano['municipio'] ?? '')) ?: ($externo ? '' : $cidadeAtual),
                'uf' => trim((string) ($ano['uf'] ?? '')) ?: ($externo ? '' : $ufAtual),
            ];
        }
        foreach ($itens as $item) {
            $anoLetivo = trim((string) ($item['ano_letivo'] ?? ''));
            $serie = trim((string) ($item['serie_ano'] ?? ''));
            $chave = $anoLetivo . '|' . $serie;
            if ($anoLetivo === '' || isset($vistos[$chave])) {
                continue;
            }
            $externo = (string) ($item['origem'] ?? '') === 'Externo';
            $escola = trim((string) ($item['escola_origem'] ?? ''));
            if ($externo) {
                $temExterno = true;
            }
            if ($escola === '' && !$externo) {
                $escola = $escolaAtual;
            }
            $vistos[$chave] = true;
            $linhas[] = [
                'ano_letivo' => $anoLetivo,
                'serie_ano' => $serie !== '' ? $serie : 'Série não informada',
                'escola' => $escola !== '' ? $escola : ($externo ? 'Escola anterior' : $escolaAtual),
                'municipio' => $externo ? '' : $cidadeAtual,
                'uf' => $externo ? '' : $ufAtual,
            ];
        }
        if (!$temExterno && $alunoId > 0) {
            $anterior = $this->escolaAnteriorDoAluno($alunoId);
            if ($anterior !== '') {
                $linhas[] = [
                    'ano_letivo' => '',
                    'serie_ano' => 'Anos anteriores',
                    'escola' => $anterior,
                    'municipio' => '',
                    'uf' => '',
                ];
            }
        }
        usort($linhas, static function (array $a, array $b): int {
            return strcmp((string) $a['ano_letivo'], (string) $b['ano_letivo']);
        });

        return $linhas;
    }

    private function escolaAnteriorDoAluno(int $alunoId): string
    {
        try {
            $row = $this->db->fetch(
                'SELECT aluno_escola_anterior
                 FROM matricula_processos
                 WHERE aluno_id = :id
                   AND aluno_escola_anterior IS NOT NULL
                   AND TRIM(aluno_escola_anterior) <> \'\'
                 ORDER BY id DESC
                 LIMIT 1',
                ['id' => $alunoId]
            );
        } catch (\Throwable $e) {
            return '';
        }

        return is_array($row) ? trim((string) ($row['aluno_escola_anterior'] ?? '')) : '';
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function anosEscolarizacaoDoAluno(int $alunoId): array
    {
        if ($this->cacheEscolarizacaoAluno === $alunoId && is_array($this->cacheEscolarizacao)) {
            return $this->cacheEscolarizacao;
        }
        $this->cacheEscolarizacaoAluno = $alunoId;
        $this->cacheEscolarizacao = [];
        if ($alunoId <= 0) {
            return [];
        }
        try {
            $svc = new \App\Modulos\VidaEscolar\Services\VidaEscolarService();
            if ($svc->model()->schemaPronto()) {
                $this->cacheEscolarizacao = $svc->model()->listarAnosEscolarizacao($alunoId);
            }
        } catch (\Throwable $e) {
            $this->cacheEscolarizacao = [];
        }

        return $this->cacheEscolarizacao;
    }

    private function serieDaTurmaAtual(int $alunoId): string
    {
        if ($alunoId <= 0) {
            return '';
        }
        try {
            $row = $this->db->fetch(
                'SELECT t.serie
                 FROM alunos a
                 INNER JOIN turmas t ON t.id = a.turma_id
                 WHERE a.id = :id
                 LIMIT 1',
                ['id' => $alunoId]
            );
        } catch (\Throwable $e) {
            return '';
        }

        return is_array($row) ? trim((string) ($row['serie'] ?? '')) : '';
    }

    private function serieDoAno(int $alunoId, string $ano, string $serie): string
    {
        $serie = trim($serie);
        if ($serie !== '' && $serie !== 'Série não informada') {
            return $serie;
        }
        foreach ($this->anosEscolarizacaoDoAluno($alunoId) as $anoEsc) {
            if ((string) ($anoEsc['ano_letivo'] ?? '') !== $ano) {
                continue;
            }
            $daTrajetoria = trim((string) ($anoEsc['serie_ano'] ?? ''));
            if ($daTrajetoria !== '') {
                return $daTrajetoria;
            }
        }

        $daTurma = $this->serieDaTurmaAtual($alunoId);

        return $daTurma !== '' ? $daTurma : ($serie !== '' ? $serie : 'Série não informada');
    }

    /**
     * @return array{chave: string, ok: bool, mensagem: string}
     */
    private function checkItem(string $chave, bool $ok, string $mensagem): array
    {
        return ['chave' => $chave, 'ok' => $ok, 'mensagem' => $mensagem];
    }

    private function dataValida($d): bool
    {
        $d = trim((string) $d);
        if ($d === '' || $d === '0000-00-00') {
            return false;
        }
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}/', $d);
    }
}

if (!class_exists('HistoricoEscolarService', false) && class_exists(__NAMESPACE__ . '\\HistoricoEscolarService', false)) {
    class_alias(__NAMESPACE__ . '\\HistoricoEscolarService', 'HistoricoEscolarService');
}
