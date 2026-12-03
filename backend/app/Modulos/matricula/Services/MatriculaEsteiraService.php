<?php

namespace App\Modulos\Matricula\Services;

use App\Core\Database;
use App\Modulos\Matricula\Models\MatriculaAprovacao;
use App\Modulos\Matricula\Models\MatriculaAssinatura;
use App\Modulos\Matricula\Models\MatriculaInteracao;
use App\Modulos\Matricula\Models\MatriculaPendencia;
use App\Modulos\Matricula\Models\MatriculaProcesso;

/**
 * Orquestra a Esteira de Matrícula: visita, Kanban, movimentação, encerramento e interações.
 * Ações com efeito colateral (termo, ficha, contrato, efetivação) ficam nos services dedicados.
 */
class MatriculaEsteiraService
{
    private $db;
    private MatriculaProcesso $processos;
    private MatriculaProcessoService $processoService;
    private MatriculaInteracao $interacoes;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->processoService = new MatriculaProcessoService($this->db);
        $this->processos = $this->processoService->getModel();
        $this->interacoes = new MatriculaInteracao($this->db);
    }

    public function schemaReady(): bool
    {
        if (!$this->processos->schemaReady() || !$this->processos->temColuna('fluxo')) {
            return false;
        }
        try {
            return (bool) $this->db->fetch("SHOW TABLES LIKE 'matricula_assinaturas'");
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function getProcessoService(): MatriculaProcessoService
    {
        return $this->processoService;
    }

    /**
     * @throws \InvalidArgumentException se não existir ou não for da esteira
     */
    public function obterProcesso(int $id): array
    {
        $proc = $this->processos->findById($id);
        if (!$proc || ($proc['fluxo'] ?? '') !== MatriculaEsteiraEstados::FLUXO) {
            throw new \InvalidArgumentException('Processo da esteira não encontrado.');
        }
        return $proc;
    }

    // ── Visita ──────────────────────────────────────────────────────────────

    /**
     * Registra uma visita: um processo por filho, mesmo responsável/plano/entrada.
     *
     * @return array{ids:list<int>,mensagem:string}
     */
    public function criarVisita(array $input, ?array $user): array
    {
        $respNome = mb_substr(trim((string) ($input['resp_nome'] ?? '')), 0, 255);
        $respTelefone = mb_substr(trim((string) ($input['resp_telefone'] ?? '')), 0, 30);
        $respEmail = mb_substr(trim((string) ($input['resp_email'] ?? '')), 0, 255);
        if ($respNome === '') {
            throw new \InvalidArgumentException('Informe o nome do responsável.');
        }
        if ($respTelefone === '' && $respEmail === '') {
            throw new \InvalidArgumentException('Informe telefone ou e-mail do responsável.');
        }
        if ($respEmail !== '' && !filter_var($respEmail, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('E-mail do responsável inválido.');
        }

        $alunos = $this->extrairAlunosDaVisita($input);
        if ($alunos === []) {
            throw new \InvalidArgumentException('Informe ao menos um aluno.');
        }

        $anoLetivoId = $this->exigirAnoLetivo((int) ($input['ano_letivo_id'] ?? 0));
        $input['ano_letivo_id'] = $anoLetivoId;

        $visitaEm = trim((string) ($input['visita_em'] ?? ''));
        $visitaEm = $visitaEm !== '' ? str_replace('T', ' ', $visitaEm) : date('Y-m-d H:i:s');
        if (strtotime($visitaEm) === false) {
            throw new \InvalidArgumentException('Data da visita inválida.');
        }
        $visitaEm = date('Y-m-d H:i:s', (int) strtotime($visitaEm));

        $tipo = (string) ($input['tipo'] ?? 'nova');
        if (!in_array($tipo, ['nova', 'transferencia'], true)) {
            $tipo = 'nova';
        }
        $origem = (string) ($input['origem'] ?? 'interno');
        if (!in_array($origem, ['interno', 'site', 'whatsapp', 'indicacao', 'evento'], true)) {
            $origem = 'interno';
        }
        $atendenteId = (int) ($input['visita_atendente_id'] ?? ($user['id'] ?? 0));
        $responsavelId = (int) ($input['responsavel_usuario_id'] ?? $atendenteId);

        $respCpf = preg_replace('/\D+/', '', (string) ($input['resp_cpf'] ?? '')) ?? '';
        if ($respCpf !== '' && strlen($respCpf) !== 11) {
            throw new \InvalidArgumentException('CPF do responsável deve ter 11 dígitos.');
        }
        $campanhaId = (int) ($input['campanha_id'] ?? 0);
        if ($campanhaId > 0 && !(new MatriculaCampanhaService($this->db))->findById($campanhaId)) {
            throw new \InvalidArgumentException('Campanha inválida.');
        }

        $obsBase = mb_substr(trim((string) ($input['observacoes'] ?? '')), 0, 1800);
        $nota = trim((string) ($input['nota_visita'] ?? ''));
        $ids = [];

        $this->db->beginTransaction();
        try {
            foreach ($alunos as $idx => $aluno) {
                $turmaId = (int) ($aluno['turma_id'] ?? 0);
                if ($turmaId > 0) {
                    $turmaRow = $this->db->fetch(
                        'SELECT id, ano_letivo_id FROM turmas WHERE id = :id AND ativo = 1',
                        ['id' => $turmaId]
                    );
                    if (!$turmaRow) {
                        throw new \InvalidArgumentException('Turma inválida para o aluno ' . ($idx + 1) . '.');
                    }
                    $anoTurma = (int) ($turmaRow['ano_letivo_id'] ?? 0);
                    $anoEscolhido = (int) ($input['ano_letivo_id'] ?? 0);
                    if ($anoEscolhido > 0 && $anoTurma > 0 && $anoTurma !== $anoEscolhido) {
                        throw new \InvalidArgumentException('A turma do aluno ' . ($idx + 1) . ' não é do ano letivo selecionado.');
                    }
                }
                $serieId = (int) ($aluno['serie_id'] ?? 0);
                [$planoId, $cobrancas] = $this->cobrancasDaVisitaDoAluno($aluno, $input);
                $id = $this->processos->create([
                    'tipo' => $tipo,
                    'status' => MatriculaEsteiraEstados::VISITA_REGISTRADA,
                    'fluxo' => MatriculaEsteiraEstados::FLUXO,
                    'etapa_alterada_em' => date('Y-m-d H:i:s'),
                    'origem' => $origem,
                    'aluno_nome' => $aluno['nome'],
                    'aluno_data_nasc' => $aluno['data_nasc'] !== '' ? $aluno['data_nasc'] : null,
                    'aluno_escola_anterior' => $aluno['escola_origem'] !== '' ? $aluno['escola_origem'] : null,
                    'resp_nome' => $respNome,
                    'resp_cpf' => $respCpf !== '' ? $respCpf : null,
                    'campanha_id' => $campanhaId > 0 ? $campanhaId : null,
                    'resp_telefone' => $respTelefone !== '' ? $respTelefone : null,
                    'resp_email' => $respEmail !== '' ? $respEmail : null,
                    'resp_parentesco' => mb_substr(trim((string) ($input['resp_parentesco'] ?? '')), 0, 80) ?: null,
                    'ano_letivo_id' => $anoLetivoId > 0 ? $anoLetivoId : null,
                    'turma_id' => $turmaId > 0 ? $turmaId : null,
                    'serie_id' => $serieId > 0 ? $serieId : null,
                    'finance_plan_id' => $planoId > 0 ? $planoId : null,
                    'finance_cobrancas' => $cobrancas !== [] ? json_encode($cobrancas, JSON_UNESCAPED_UNICODE) : null,
                    'observacoes' => $obsBase !== '' ? $obsBase : null,
                    'criado_por' => isset($user['id']) ? (int) $user['id'] : null,
                    'visita_em' => $visitaEm,
                    'visita_atendente_id' => $atendenteId > 0 ? $atendenteId : null,
                    'responsavel_usuario_id' => $responsavelId > 0 ? $responsavelId : null,
                ]);
                $this->processos->transition($id, MatriculaEsteiraEstados::VISITA_REGISTRADA, $user, 'visita_registrada');
                if ($nota !== '') {
                    $this->interacoes->create($id, 'visita', $nota, isset($user['id']) ? (int) $user['id'] : null, $user['nome'] ?? null);
                }
                $ids[] = $id;
            }

            if (count($ids) > 1) {
                $lista = '#' . implode(', #', $ids);
                foreach ($ids as $id) {
                    $irmaos = array_values(array_filter($ids, static fn ($x) => (int) $x !== (int) $id));
                    $this->interacoes->create(
                        (int) $id,
                        'sistema',
                        'Família com irmãos na mesma visita: processos ' . $lista . '.',
                        isset($user['id']) ? (int) $user['id'] : null,
                        $user['nome'] ?? null
                    );
                    if ($obsBase !== '') {
                        continue;
                    }
                    $this->processos->update((int) $id, [
                        'observacoes' => 'Irmãos: #' . implode(', #', $irmaos),
                    ]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        $n = count($ids);
        return [
            'ids' => $ids,
            'mensagem' => $n === 1
                ? 'Visita registrada.'
                : $n . ' visitas registradas (irmãos na mesma família).',
        ];
    }

    /**
     * Dados para popular o offcanvas de edição da visita (um processo = um filho).
     *
     * @return array<string,mixed>
     */
    public function dadosVisita(int $id): array
    {
        $proc = $this->obterProcesso($id);
        $status = (string) ($proc['status'] ?? '');
        if (!in_array($status, [
            MatriculaEsteiraEstados::VISITA_REGISTRADA,
            MatriculaEsteiraEstados::AGUARDANDO_APROVACAO,
        ], true)) {
            throw new \InvalidArgumentException('Só é possível editar a visita enquanto o card está na coluna Visita.');
        }

        $turmaId = (int) ($proc['turma_id'] ?? 0);
        $serieId = (int) ($proc['serie_id'] ?? 0);
        $cursoId = 0;
        if ($turmaId > 0 || $serieId > 0) {
            [$cursoId, $serieId] = $this->resolverCursoSerieDaVisita($turmaId, $serieId);
        }

        $descontoIds = [];
        $entradaParcelas = [];
        $acordos = [];
        $cobrancas = $proc['finance_cobrancas'] ?? null;
        if (is_string($cobrancas)) {
            $cobrancas = json_decode($cobrancas, true);
        }
        if (is_array($cobrancas)) {
            foreach ($cobrancas as $cob) {
                if (!is_array($cob)) {
                    continue;
                }
                $pid = (int) ($cob['plan_id'] ?? 0);
                if ($pid <= 0) {
                    continue;
                }
                if (!isset($acordos[$pid])) {
                    $acordos[$pid] = [
                        'plan_id' => $pid,
                        'tipo' => (string) ($cob['tipo'] ?? ''),
                        'desconto_rule_ids' => [],
                        'entrada_parcelas' => [],
                    ];
                }
                if (($cob['tipo'] ?? '') === 'matricula') {
                    if (!empty($cob['parcelas']) && is_array($cob['parcelas'])) {
                        $entradaParcelas = array_values($cob['parcelas']);
                        $acordos[$pid]['entrada_parcelas'] = $entradaParcelas;
                    }
                    continue;
                }
                $acordos[$pid]['tipo'] = (string) ($cob['tipo'] ?? '');
                if (!empty($cob['desconto_rule_ids']) && is_array($cob['desconto_rule_ids'])) {
                    $idsDesc = array_values(array_filter(array_map('intval', $cob['desconto_rule_ids'])));
                    $acordos[$pid]['desconto_rule_ids'] = $idsDesc;
                    if (($cob['tipo'] ?? '') === 'mensalidade' && $descontoIds === []) {
                        $descontoIds = $idsDesc;
                    }
                }
            }
        }

        $visitaEm = (string) ($proc['visita_em'] ?? '');
        if ($visitaEm !== '' && strtotime($visitaEm) !== false) {
            $visitaEm = date('Y-m-d', (int) strtotime($visitaEm));
        }

        return [
            'id' => (int) $proc['id'],
            'status' => $status,
            'resp_nome' => (string) ($proc['resp_nome'] ?? ''),
            'resp_parentesco' => (string) ($proc['resp_parentesco'] ?? ''),
            'resp_email' => (string) ($proc['resp_email'] ?? ''),
            'resp_telefone' => (string) ($proc['resp_telefone'] ?? ''),
            'resp_cpf' => (string) ($proc['resp_cpf'] ?? ''),
            'aluno_nome' => (string) ($proc['aluno_nome'] ?? ''),
            'aluno_data_nasc' => (string) ($proc['aluno_data_nasc'] ?? ''),
            'curso_id' => $cursoId,
            'serie_id' => $serieId,
            'turma_id' => $turmaId,
            'ano_letivo_id' => (int) ($proc['ano_letivo_id'] ?? 0),
            'campanha_id' => (int) ($proc['campanha_id'] ?? 0),
            'visita_em' => $visitaEm,
            'observacoes' => (string) ($proc['observacoes'] ?? ''),
            'plan_id' => (int) ($proc['finance_plan_id'] ?? 0),
            'discount_rule_ids' => $descontoIds,
            'entrada_parcelas' => $entradaParcelas,
            'acordos' => array_values($acordos),
            'url_ficha' => MatriculaEsteiraEmailService::baseUrl() . '/admin/matricula/' . (int) $proc['id'],
        ];
    }

    /**
     * Atualiza a visita de um processo (coluna Visita).
     *
     * @return array{ok:bool,mensagem:string,id:int}
     */
    public function atualizarVisita(int $id, array $input, ?array $user): array
    {
        $proc = $this->obterProcesso($id);
        $status = (string) ($proc['status'] ?? '');
        if (!in_array($status, [
            MatriculaEsteiraEstados::VISITA_REGISTRADA,
            MatriculaEsteiraEstados::AGUARDANDO_APROVACAO,
        ], true)) {
            throw new \InvalidArgumentException('Só é possível editar a visita enquanto o card está na coluna Visita.');
        }

        $respNome = mb_substr(trim((string) ($input['resp_nome'] ?? '')), 0, 255);
        $respTelefone = mb_substr(trim((string) ($input['resp_telefone'] ?? '')), 0, 30);
        $respEmail = mb_substr(trim((string) ($input['resp_email'] ?? '')), 0, 255);
        if ($respNome === '') {
            throw new \InvalidArgumentException('Informe o nome do responsável.');
        }
        if ($respTelefone === '' && $respEmail === '') {
            throw new \InvalidArgumentException('Informe telefone ou e-mail do responsável.');
        }
        if ($respEmail !== '' && !filter_var($respEmail, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('E-mail do responsável inválido.');
        }
        $respCpf = preg_replace('/\D+/', '', (string) ($input['resp_cpf'] ?? '')) ?? '';
        if ($respCpf !== '' && strlen($respCpf) !== 11) {
            throw new \InvalidArgumentException('CPF do responsável deve ter 11 dígitos.');
        }

        $alunos = $this->extrairAlunosDaVisita($input);
        if ($alunos === []) {
            $nomeAluno = mb_substr(trim((string) ($input['aluno_nome'] ?? '')), 0, 255);
            if ($nomeAluno === '') {
                throw new \InvalidArgumentException('Informe o nome do aluno.');
            }
            $alunos[] = [
                'nome' => $nomeAluno,
                'data_nasc' => trim((string) ($input['aluno_data_nasc'] ?? '')),
                'turma_id' => (int) ($input['turma_id'] ?? 0),
                'serie_id' => (int) ($input['serie_id'] ?? 0),
                'escola_origem' => '',
            ];
        }
        $aluno = $alunos[0];
        $turmaId = (int) ($aluno['turma_id'] ?? 0);
        $anoEscolhido = $this->exigirAnoLetivo((int) ($input['ano_letivo_id'] ?? 0));
        $input['ano_letivo_id'] = $anoEscolhido;
        if ($turmaId > 0) {
            $turmaRow = $this->db->fetch(
                'SELECT id, ano_letivo_id FROM turmas WHERE id = :id AND ativo = 1',
                ['id' => $turmaId]
            );
            if (!$turmaRow) {
                throw new \InvalidArgumentException('Turma inválida.');
            }
            $anoTurma = (int) ($turmaRow['ano_letivo_id'] ?? 0);
            if ($anoEscolhido > 0 && $anoTurma > 0 && $anoTurma !== $anoEscolhido) {
                throw new \InvalidArgumentException('A turma não é do ano letivo selecionado.');
            }
        }
        $serieId = (int) ($aluno['serie_id'] ?? 0);
        if ($serieId <= 0 && $turmaId > 0) {
            $t = $this->db->fetch('SELECT serie_id FROM turmas WHERE id = :id', ['id' => $turmaId]);
            $serieId = (int) ($t['serie_id'] ?? 0);
        }

        $campanhaId = (int) ($input['campanha_id'] ?? 0);
        if ($campanhaId > 0 && !(new MatriculaCampanhaService($this->db))->findById($campanhaId)) {
            throw new \InvalidArgumentException('Campanha inválida.');
        }

        $visitaEm = trim((string) ($input['visita_em'] ?? ''));
        $visitaEm = $visitaEm !== '' ? str_replace('T', ' ', $visitaEm) : (string) ($proc['visita_em'] ?? date('Y-m-d H:i:s'));
        if (strtotime($visitaEm) === false) {
            throw new \InvalidArgumentException('Data da visita inválida.');
        }
        $visitaEm = date('Y-m-d H:i:s', (int) strtotime($visitaEm));

        [$planoId, $cobrancas] = $this->cobrancasDaVisitaDoAluno($aluno, $input);

        $upd = [
            'resp_nome' => $respNome,
            'resp_telefone' => $respTelefone !== '' ? $respTelefone : null,
            'resp_email' => $respEmail !== '' ? $respEmail : null,
            'resp_cpf' => $respCpf !== '' ? $respCpf : null,
            'resp_parentesco' => mb_substr(trim((string) ($input['resp_parentesco'] ?? '')), 0, 80) ?: null,
            'aluno_nome' => $aluno['nome'],
            'aluno_data_nasc' => ($aluno['data_nasc'] ?? '') !== '' ? $aluno['data_nasc'] : null,
            'turma_id' => $turmaId > 0 ? $turmaId : null,
            'serie_id' => $serieId > 0 ? $serieId : null,
            'ano_letivo_id' => $anoEscolhido > 0 ? $anoEscolhido : null,
            'campanha_id' => $campanhaId > 0 ? $campanhaId : null,
            'visita_em' => $visitaEm,
            'observacoes' => mb_substr(trim((string) ($input['observacoes'] ?? '')), 0, 1800) ?: null,
            'finance_plan_id' => $planoId > 0 ? $planoId : null,
            'finance_cobrancas' => $cobrancas !== [] ? json_encode($cobrancas, JSON_UNESCAPED_UNICODE) : null,
        ];
        $this->processos->update($id, $upd);
        $this->interacoes->create(
            $id,
            'sistema',
            'Visita atualizada.',
            isset($user['id']) ? (int) $user['id'] : null,
            $user['nome'] ?? null
        );

        return ['ok' => true, 'mensagem' => 'Visita atualizada.', 'id' => $id];
    }

    /**
     * Resolve curso/série sem quebrar quando o tenant não tem tabela `serie`/`series`.
     *
     * @return array{0:int,1:int} [curso_id, serie_id]
     */
    private function resolverCursoSerieDaVisita(int $turmaId, int $serieId): array
    {
        $cursoId = 0;
        try {
            if ($turmaId > 0) {
                $temCursoNovo = (bool) $this->db->fetch('SHOW COLUMNS FROM turmas LIKE ?', ['curso_novo_id']);
                $temSerieId = (bool) $this->db->fetch('SHOW COLUMNS FROM turmas LIKE ?', ['serie_id']);
                $cols = ['t.id'];
                if ($temSerieId) {
                    $cols[] = 't.serie_id';
                }
                if ($temCursoNovo) {
                    $cols[] = 't.curso_novo_id';
                }
                $sql = 'SELECT ' . implode(', ', $cols) . ' FROM turmas t WHERE t.id = :id LIMIT 1';
                $t = $this->db->fetch($sql, ['id' => $turmaId]);
                if ($t) {
                    if ($temSerieId && (int) ($t['serie_id'] ?? 0) > 0) {
                        $serieId = (int) $t['serie_id'];
                    }
                    if ($temCursoNovo && (int) ($t['curso_novo_id'] ?? 0) > 0) {
                        $cursoId = (int) $t['curso_novo_id'];
                    }
                }
            }

            if ($cursoId <= 0 && $serieId > 0) {
                // Schema real do projeto: tabela `serie` (singular).
                foreach (['serie', 'series'] as $tbl) {
                    try {
                        $exists = $this->db->fetch(
                            'SELECT 1 AS ok FROM information_schema.TABLES
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1',
                            ['t' => $tbl]
                        );
                        if (empty($exists['ok'])) {
                            continue;
                        }
                        $s = $this->db->fetch(
                            'SELECT curso_id FROM `' . $tbl . '` WHERE id = :id LIMIT 1',
                            ['id' => $serieId]
                        );
                        if ($s) {
                            $cursoId = (int) ($s['curso_id'] ?? 0);
                            break;
                        }
                    } catch (\Throwable $e) {
                        continue;
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[MatriculaEsteiraService::resolverCursoSerieDaVisita] ' . $e->getMessage());
        }

        return [$cursoId, $serieId];
    }

    /**
     * @return list<array{nome:string,data_nasc:string,turma_id:int,escola_origem:string}>
     */
    private function extrairAlunosDaVisita(array $input): array
    {
        $lista = [];
        $brutos = $input['alunos'] ?? null;
        if (is_array($brutos)) {
            foreach ($brutos as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $nome = mb_substr(trim((string) ($row['nome'] ?? $row['aluno_nome'] ?? '')), 0, 255);
                if ($nome === '') {
                    continue;
                }
                $dataNasc = trim((string) ($row['data_nasc'] ?? $row['aluno_data_nasc'] ?? ''));
                if ($dataNasc !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataNasc)) {
                    throw new \InvalidArgumentException('Data de nascimento inválida para ' . $nome . '.');
                }
                $serieId = (int) ($row['serie_id'] ?? 0);
                $lista[] = [
                    'nome' => $nome,
                    'data_nasc' => $dataNasc,
                    'turma_id' => (int) ($row['turma_id'] ?? 0),
                    'serie_id' => $serieId > 0 ? $serieId : 0,
                    'escola_origem' => mb_substr(trim((string) ($row['escola_origem'] ?? '')), 0, 255),
                    'plan_ids' => is_array($row['plan_ids'] ?? null) ? $row['plan_ids'] : [],
                    'descontos' => is_array($row['descontos'] ?? null) ? $row['descontos'] : [],
                    'entrada_json' => is_array($row['entrada_json'] ?? null) ? $row['entrada_json'] : [],
                ];
            }
        }
        if ($lista === []) {
            $nome = mb_substr(trim((string) ($input['aluno_nome'] ?? '')), 0, 255);
            if ($nome !== '') {
                $dataNasc = trim((string) ($input['aluno_data_nasc'] ?? ''));
                if ($dataNasc !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataNasc)) {
                    throw new \InvalidArgumentException('Data de nascimento inválida.');
                }
                $lista[] = [
                    'nome' => $nome,
                    'data_nasc' => $dataNasc,
                    'turma_id' => (int) ($input['turma_id'] ?? 0),
                    'serie_id' => (int) ($input['serie_id'] ?? 0),
                    'escola_origem' => mb_substr(trim((string) ($input['aluno_escola_anterior'] ?? $input['escola_origem'] ?? '')), 0, 255),
                ];
            }
        }
        return $lista;
    }

    // ── Kanban ──────────────────────────────────────────────────────────────

    /**
     * Contrato JSON do Kanban: {colunas, cards}. Com $encerrados, devolve só a coluna de terminais.
     */
    /**
     * Vaga reservada e entrada quitada abrem a ficha sem o botão da secretaria.
     */
    public function liberarFichasProntas(?array $user = null): int
    {
        if (!$this->schemaReady()) {
            return 0;
        }
        $rows = $this->db->fetchAll(
            "SELECT id FROM matricula_processos
             WHERE status = :st AND termo_assinado_em IS NOT NULL",
            ['st' => MatriculaEsteiraEstados::VAGA_RESERVADA]
        ) ?: [];
        if ($rows === []) {
            return 0;
        }
        $reserva = new MatriculaReservaService($this->db);
        $ficha = new MatriculaFichaFamiliaService($this->db);
        $liberadas = 0;
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $proc = $id > 0 ? $this->processos->findById($id) : null;
            if (!$proc || !$reserva->entradaQuitada($proc)) {
                continue;
            }
            try {
                $ficha->liberarFicha($id, $user);
                $this->processoService->ocuparVagaNaTurma($id);
                $liberadas++;
            } catch (\Throwable $e) {
                error_log('[MatriculaEsteira] ficha automática #' . $id . ': ' . $e->getMessage());
            }
        }
        return $liberadas;
    }

    /** Ficha já conferida na etapa antiga segue direto para o contrato. */
    public function promoverFichasParaContrato(?array $user): int
    {
        if (!$this->schemaReady()) {
            return 0;
        }
        $rows = $this->db->fetchAll(
            "SELECT id FROM matricula_processos WHERE fluxo = 'esteira' AND status = :st",
            ['st' => MatriculaEsteiraEstados::EM_ANALISE]
        ) ?: [];
        $n = 0;
        foreach ($rows as $row) {
            try {
                $this->gerarContrato((int) $row['id'], $user);
                $n++;
            } catch (\Throwable $e) {
                error_log('[MatriculaEsteira] contrato da ficha #' . (int) $row['id'] . ': ' . $e->getMessage());
            }
        }
        return $n;
    }

    /** Quem já passou da reserva entra na turma, para a vaga constar na lista da classe. */
    public function ocuparVagasDasMatriculas(): int
    {
        if (!$this->schemaReady()) {
            return 0;
        }
        $status = [
            MatriculaEsteiraEstados::FICHA_EM_PREENCHIMENTO,
            MatriculaEsteiraEstados::PENDENCIA_FAMILIA,
            MatriculaEsteiraEstados::EM_ANALISE,
            MatriculaEsteiraEstados::CONTRATO_EM_REVISAO,
            MatriculaEsteiraEstados::CONTRATO_ENVIADO,
            MatriculaEsteiraEstados::ASSINADO_FAMILIA,
            MatriculaEsteiraEstados::CONTRATO_ASSINADO,
            MatriculaEsteiraEstados::MATRICULA_EFETIVADA,
        ];
        $ph = [];
        $params = [];
        foreach ($status as $i => $st) {
            $ph[] = ':st' . $i;
            $params['st' . $i] = $st;
        }
        $rows = $this->db->fetchAll(
            'SELECT p.id FROM matricula_processos p
             WHERE p.status IN (' . implode(',', $ph) . ')
               AND p.turma_id IS NOT NULL
               AND NOT EXISTS (
                    SELECT 1 FROM matricula m
                    WHERE m.aluno_id = p.aluno_id
                      AND m.turma_id = p.turma_id
                      AND m.status = \'ativa\' AND m.data_saida IS NULL
                      AND p.aluno_id IS NOT NULL
               )',
            $params
        ) ?: [];
        $n = 0;
        foreach ($rows as $row) {
            try {
                if ($this->processoService->ocuparVagaNaTurma((int) $row['id'])) {
                    $n++;
                }
            } catch (\Throwable $e) {
                error_log('[MatriculaEsteira] ocupar vaga #' . (int) $row['id'] . ': ' . $e->getMessage());
            }
        }
        return $n;
    }

    public function listarCardsKanban(array $filtros, bool $encerrados = false): array
    {
        if ($encerrados) {
            $colunas = [[
                'id' => 'encerrados',
                'titulo' => 'Encerrados',
                'estados' => MatriculaEsteiraEstados::TERMINAIS,
            ]];
        } else {
            $colunas = MatriculaEsteiraEstados::COLUNAS;
        }
        $estados = [];
        foreach ($colunas as $c) {
            $estados = array_merge($estados, $c['estados']);
        }

        $linhas = $this->processos->listarParaKanban($estados, $filtros);
        $cards = [];
        foreach ($linhas as $l) {
            $card = $this->montarCard($l, $encerrados);
            if (!empty($filtros['atrasados']) && !$card['sla_atrasado']) {
                continue;
            }
            $cards[] = $card;
        }
        usort($cards, function (array $a, array $b): int {
            return $this->ordemVisita($a) <=> $this->ordemVisita($b);
        });
        foreach ($cards as &$card) {
            unset($card['visita_em_ts']);
        }
        unset($card);
        return ['colunas' => $colunas, 'cards' => $cards];
    }

    private function montarCard(array $l, bool $encerrado): array
    {
        $status = (string) $l['status'];
        $base = $l['etapa_alterada_em'] ?? $l['created_at'] ?? null;
        $dias = $base ? (int) floor((time() - (int) strtotime((string) $base)) / 86400) : 0;
        $dias = max(0, $dias);
        $sla = MatriculaEsteiraEstados::SLA_DIAS[$status] ?? null;
        $atrasado = !$encerrado && $sla !== null && $dias >= $sla;

        $reservaAte = $l['reserva_ate'] ?? null;
        if (!$encerrado && $reservaAte && in_array($status, MatriculaEsteiraEstados::STATUS_RESERVA_EXPIRAVEL, true)
            && strtotime((string) $reservaAte) < time() + 86400) {
            $atrasado = true;
        }

        $serie = trim((string) ($l['turma_serie'] ?? ''));
        $nome = trim((string) ($l['turma_nome'] ?? ''));
        $serieTurma = ($serie !== '' && !str_contains(mb_strtolower($nome), mb_strtolower($serie)))
            ? trim($serie . ' ' . $nome)
            : $nome;

        return [
            'id' => (int) $l['id'],
            'coluna' => $encerrado ? 'encerrados' : MatriculaEsteiraEstados::colunaDoStatus($status),
            'status' => $status,
            'status_rotulo' => MatriculaEsteiraEstados::rotulo($status),
            'aluno_nome' => trim((string) ($l['aluno_nome'] ?? '')) !== ''
                ? (string) $l['aluno_nome']
                : (string) ($l['resp_nome'] ?? 'Lead'),
            'serie_turma' => $status === MatriculaEsteiraEstados::LEAD ? 'Lead' : $serieTurma,
            'resp_nome' => (string) ($l['resp_nome'] ?? ''),
            'resp_telefone' => $this->textoTelefone((string) ($l['resp_telefone'] ?? '')),
            'proximo_passo' => $encerrado
                ? (string) ($l['motivo_encerramento'] ?? 'Encerrado')
                : (MatriculaEsteiraEstados::PROXIMO_PASSO[$status] ?? ''),
            'visita_quando' => $this->textoVisita($l['visita_em'] ?? null),
            'visita_em_ts' => !empty($l['visita_em']) ? (int) strtotime((string) $l['visita_em']) : 0,
            'sla_texto' => $this->textoTempo($dias),
            'sla_atrasado' => $atrasado,
            'reserva_ate' => $reservaAte,
            'responsavel_usuario_id' => isset($l['responsavel_usuario_id']) ? (int) $l['responsavel_usuario_id'] : null,
            'url' => MatriculaEsteiraEmailService::baseUrl() . '/admin/matricula/' . (int) $l['id'],
            'url_analise' => MatriculaEsteiraEmailService::baseUrl() . '/admin/matricula/esteira/' . (int) $l['id'] . '/analise',
            'encerrado_em' => $l['encerrado_em'] ?? null,
            'pode_arrastar' => !$encerrado && MatriculaEsteiraEstados::podeArrastar($status),
        ];
    }

    /** Próxima visita primeiro; quem já passou fica depois; sem horário vai para o fim. */
    private function ordemVisita(array $card): array
    {
        $ts = (int) ($card['visita_em_ts'] ?? 0);
        $id = (int) ($card['id'] ?? 0);
        if ($ts <= 0) {
            return [2, PHP_INT_MAX, $id];
        }
        $agora = time();
        if ($ts >= $agora) {
            return [0, $ts, $id];
        }
        return [1, $agora - $ts, $id];
    }

    private function textoVisita(mixed $visitaEm): string
    {
        $ts = is_string($visitaEm) && $visitaEm !== '' ? strtotime($visitaEm) : false;
        if ($ts === false) {
            return '';
        }
        $hora = date('H:i', $ts);
        $quando = $hora === '00:00' ? '' : ', ' . $hora;
        $dia = date('Y-m-d', $ts);
        if ($dia === date('Y-m-d')) {
            return 'Visita hoje' . $quando;
        }
        if ($dia === date('Y-m-d', strtotime('+1 day'))) {
            return 'Visita amanhã' . $quando;
        }
        return 'Visita ' . date('d/m', $ts) . $quando;
    }

    private function textoTelefone(string $telefone): string
    {
        $d = preg_replace('/\D+/', '', $telefone) ?? '';
        if (strlen($d) === 11) {
            return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7));
        }
        if (strlen($d) === 10) {
            return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6));
        }
        return $telefone;
    }

    private function textoTempo(int $dias): string
    {
        if ($dias <= 0) {
            return 'Hoje';
        }
        return 'Há ' . $dias . ($dias === 1 ? ' dia' : ' dias');
    }

    // ── Movimentação ────────────────────────────────────────────────────────

    /**
     * Arraste no Kanban. Destinos com ação (termo, ficha, contrato, efetivação) executam a ação.
     *
     * @return array{ok:bool,mensagem:string,card:array<string,mixed>}
     * @throws \InvalidArgumentException → 422
     */
    public function mover(int $id, string $colunaDestino, ?string $statusDestino, ?array $user): array
    {
        $proc = $this->obterProcesso($id);
        $de = (string) $proc['status'];
        if (MatriculaEsteiraEstados::ehTerminal($de)) {
            throw new \InvalidArgumentException('Processo encerrado. Reabra antes de mover.');
        }
        if (MatriculaEsteiraEstados::estadosDaColuna($colunaDestino) === []) {
            throw new \InvalidArgumentException('Coluna de destino inválida.');
        }
        $para = MatriculaEsteiraEstados::resolverDestinoManual($de, $colunaDestino, $statusDestino);
        if ($para === null) {
            throw new \InvalidArgumentException(
                'Não é possível mover "' . MatriculaEsteiraEstados::rotulo($de) . '" para esta coluna.'
            );
        }
        $mensagem = $this->executarPassagem($proc, $para, $user);

        $atual = $this->processos->findById($id) ?? $proc;
        $linha = $this->processos->listarParaKanban([(string) $atual['status']], [], 2000);
        $card = null;
        foreach ($linha as $l) {
            if ((int) $l['id'] === $id) {
                $card = $this->montarCard($l, MatriculaEsteiraEstados::ehTerminal((string) $atual['status']));
                break;
            }
        }
        return ['ok' => true, 'mensagem' => $mensagem, 'card' => $card];
    }

    /**
     * Botão de transição na tela (sem arraste). Mesmas regras do arraste.
     */
    public function transicionar(int $id, string $para, ?array $user): string
    {
        $proc = $this->obterProcesso($id);
        if (!MatriculaEsteiraEstados::podeMoverManual((string) $proc['status'], $para)) {
            throw new \InvalidArgumentException(
                'Não é possível passar de "' . MatriculaEsteiraEstados::rotulo((string) $proc['status'])
                . '" para "' . MatriculaEsteiraEstados::rotulo($para) . '".'
            );
        }
        return $this->executarPassagem($proc, $para, $user);
    }

    private function executarPassagem(array $proc, string $para, ?array $user): string
    {
        $id = (int) $proc['id'];
        switch (MatriculaEsteiraEstados::acaoDoDestino($para)) {
            case 'enviar_termo':
                return (new MatriculaAssinaturaService($this->db))->enviarTermo($id, $user)['mensagem'];
            case 'liberar_ficha':
                return (new MatriculaFichaFamiliaService($this->db))->liberarFicha($id, $user)['mensagem'];
            case 'gerar_contrato':
                return $this->gerarContrato($id, $user)['mensagem'];
            case 'enviar_contrato':
                return (new MatriculaAssinaturaService($this->db))->enviarContrato($id, $user)['mensagem'];
            case 'efetivar':
                return (new MatriculaEfetivacaoService($this->db))->efetivar($id, $user)['mensagem'];
        }

        if ($para === MatriculaEsteiraEstados::PENDENCIA_FAMILIA
            && (new MatriculaPendencia($this->db))->contarAbertas($id) === 0) {
            throw new \InvalidArgumentException('Registre as pendências na tela de análise antes de devolver à família.');
        }
        if ($para === MatriculaEsteiraEstados::AGUARDANDO_APROVACAO
            && !(new MatriculaAprovacao($this->db))->pendenteDoProcesso($id)) {
            throw new \InvalidArgumentException('Solicite a aprovação informando o motivo.');
        }

        MatriculaEsteiraEstados::exigirTransicao($proc, $para);
        if (!$this->processos->transicionarSeStatus($id, (string) $proc['status'], $para, $user, 'esteira_mover')) {
            throw new \InvalidArgumentException('O processo mudou de etapa. Atualize a página.');
        }
        if ($para === MatriculaEsteiraEstados::VISITA_REGISTRADA) {
            (new MatriculaAssinatura($this->db))->cancelarPendentes($id, MatriculaAssinaturaService::TIPO_TERMO);
        }
        return 'Movido para "' . MatriculaEsteiraEstados::rotulo($para) . '".';
    }

    // ── Contrato ────────────────────────────────────────────────────────────

    /**
     * Gera o contrato principal (regra `matricula`) e leva para contrato_em_revisao.
     * Também regera quando já está em revisão.
     *
     * @return array{ok:bool,mensagem:string,pdf_path?:string,contrato_id?:int}
     */
    public function gerarContrato(int $id, ?array $user): array
    {
        $proc = $this->obterProcesso($id);
        MatriculaEsteiraEstados::exigirTransicao($proc, MatriculaEsteiraEstados::CONTRATO_EM_REVISAO);
        if ((int) ($proc['turma_id'] ?? 0) <= 0) {
            throw new \InvalidArgumentException('Defina a turma antes de gerar o contrato.');
        }

        // Voltar à revisão invalida o envio anterior: a família assina de novo a versão nova.
        (new MatriculaAssinatura($this->db))->cancelarPendentes($id, MatriculaAssinaturaService::TIPO_CONTRATO);
        if (!empty($proc['assinado_em'])) {
            $this->processos->update($id, ['assinado_em' => null]);
            $proc['assinado_em'] = null;
        }

        $regraId = 0;
        foreach ($this->processoService->listarRegrasContrato(true) as $regra) {
            if (($regra['tipo'] ?? '') === 'matricula') {
                $regraId = (int) $regra['id'];
                break;
            }
        }
        $escola = $this->processoService->getEscola();
        if ($regraId > 0) {
            $r = $this->processoService->gerarContratoPorRegra($proc, $escola, $regraId, false);
            if (empty($r['ok'])) {
                throw new \InvalidArgumentException((string) ($r['message'] ?? 'Falha ao gerar o contrato.'));
            }
        } else {
            $path = $this->processoService->gerarContratoPDF($proc, $escola);
            $r = ['ok' => true, 'message' => 'Contrato gerado.', 'pdf_path' => $path];
        }

        $de = (string) $proc['status'];
        if ($de !== MatriculaEsteiraEstados::CONTRATO_EM_REVISAO
            && !$this->processos->transicionarSeStatus($id, $de, MatriculaEsteiraEstados::CONTRATO_EM_REVISAO, $user, 'contrato_gerado')) {
            throw new \InvalidArgumentException('O processo mudou de etapa. Atualize a página.');
        }

        return [
            'ok' => true,
            'mensagem' => (string) ($r['message'] ?? 'Contrato gerado.') . ' Revise antes de enviar.',
            'pdf_path' => $r['pdf_path'] ?? null,
            'contrato_id' => $r['contrato_id'] ?? null,
        ];
    }

    /** Secretaria confirma a assinatura da escola: assinado_familia → contrato_assinado. */
    public function confirmarContrato(int $id, ?array $user): string
    {
        return $this->transicionar($id, MatriculaEsteiraEstados::CONTRATO_ASSINADO, $user);
    }

    /**
     * Fecha a análise: todo documento obrigatório do checklist precisa ter arquivo e estar marcado como conferido.
     * Depois gera o contrato (contrato_em_revisao).
     *
     * @param list<string> $conferidos códigos do checklist marcados pela secretaria
     */
    public function aprovarAnalise(int $id, array $conferidos, ?array $user): array
    {
        $proc = $this->obterProcesso($id);
        if ((string) $proc['status'] !== MatriculaEsteiraEstados::EM_ANALISE) {
            throw new \InvalidArgumentException('O processo não está em análise.');
        }
        $conferidos = array_values(array_unique(array_map('strval', $conferidos)));
        $faltando = [];
        $rotulosConferidos = [];
        foreach ((new MatriculaFichaFamiliaService($this->db))->checklistDocumentos($proc) as $item) {
            $ok = $item['enviado'] && in_array($item['chave'], $conferidos, true);
            if ($ok) {
                $rotulosConferidos[] = $item['rotulo'];
            } elseif ($item['obrigatorio']) {
                $faltando[] = $item['rotulo'];
            }
        }
        if ($faltando !== []) {
            throw new \InvalidArgumentException('Confira os documentos obrigatórios: ' . implode(', ', $faltando) . '.');
        }

        $r = $this->gerarContrato($id, $user);
        (new MatriculaPendencia($this->db))->resolverTodas($id, isset($user['id']) ? (int) $user['id'] : null);
        $this->interacoes->create(
            $id,
            'sistema',
            'Análise aprovada.' . ($rotulosConferidos !== [] ? ' Documentos conferidos: ' . implode(', ', $rotulosConferidos) . '.' : ''),
            isset($user['id']) ? (int) $user['id'] : null,
            $user['nome'] ?? null
        );
        return $r;
    }

    /**
     * Devolve à família a partir da análise: um item por documento marcado, com a mensagem da secretaria.
     *
     * @param list<string> $chaves códigos do checklist com problema
     */
    public function abrirPendenciasDaAnalise(int $id, array $chaves, string $mensagem, ?array $user): array
    {
        $proc = $this->obterProcesso($id);
        $mensagem = mb_substr(trim($mensagem), 0, 400);
        if ($mensagem === '') {
            throw new \InvalidArgumentException('Escreva a mensagem para a família.');
        }
        $ficha = new MatriculaFichaFamiliaService($this->db);
        $rotulos = array_column($ficha->checklistDocumentos($proc), 'rotulo', 'chave');
        $itens = [];
        foreach (array_unique(array_map('strval', $chaves)) as $chave) {
            if (isset($rotulos[$chave])) {
                $itens[] = ['descricao' => mb_substr($rotulos[$chave] . ': ' . $mensagem, 0, 500), 'documento_tipo' => $chave];
            }
        }
        if ($itens === []) {
            $itens[] = ['descricao' => $mensagem, 'documento_tipo' => ''];
        }
        return $ficha->abrirPendencias($id, $itens, $user);
    }

    /** Card do Kanban para um processo (também usado no bloco da esteira em show.php). */
    public function cardDoProcesso(array $proc): array
    {
        return $this->montarCard($proc, MatriculaEsteiraEstados::ehTerminal((string) ($proc['status'] ?? '')));
    }

    // ── Excluir / encerrar / reabrir ────────────────────────────────────────

    /**
     * Exclui o processo da esteira (após confirmação de senha no controller).
     * Etapas iniciais: apaga o registro. Demais: encerra como cancelada.
     */
    public function excluir(int $id, ?array $user): string
    {
        $proc = $this->obterProcesso($id);
        $status = (string) ($proc['status'] ?? '');

        if ($status === MatriculaEsteiraEstados::MATRICULA_EFETIVADA) {
            throw new \InvalidArgumentException('Não é possível excluir uma matrícula efetivada.');
        }
        if (MatriculaEsteiraEstados::ehTerminal($status)) {
            throw new \InvalidArgumentException('Este processo já está encerrado.');
        }

        $apagaveis = [
            MatriculaEsteiraEstados::LEAD,
            MatriculaEsteiraEstados::VISITA_REGISTRADA,
            MatriculaEsteiraEstados::AGUARDANDO_APROVACAO,
        ];
        if (!in_array($status, $apagaveis, true)) {
            $this->encerrar($id, MatriculaEsteiraEstados::CANCELADA, 'Excluído pela secretaria', $user);
            return 'Processo excluído e marcado como cancelado.';
        }

        $this->db->beginTransaction();
        try {
            $assinaturas = $this->db->fetchAll(
                'SELECT id FROM matricula_assinaturas WHERE processo_id = :id',
                ['id' => $id]
            ) ?: [];
            $idsAssinatura = [];
            foreach ($assinaturas as $row) {
                $aid = (int) ($row['id'] ?? 0);
                if ($aid > 0) {
                    $idsAssinatura[] = $aid;
                }
            }
            if ($idsAssinatura !== []) {
                $ph = [];
                $params = [];
                foreach ($idsAssinatura as $i => $aid) {
                    $k = 'a' . $i;
                    $ph[] = ':' . $k;
                    $params[$k] = $aid;
                }
                $this->db->query(
                    'DELETE FROM matricula_assinaturas_eventos WHERE assinatura_id IN (' . implode(',', $ph) . ')',
                    $params
                );
            }

            foreach ([
                'matricula_assinaturas' => 'processo_id',
                'matricula_interacoes' => 'processo_id',
                'matricula_aprovacoes' => 'processo_id',
                'matricula_pendencias' => 'processo_id',
                'matricula_processos_auditorias' => 'enrollment_id',
                'matricula_processos_contratos' => 'enrollment_id',
                'matricula_processos_documentos' => 'enrollment_id',
                'matricula_processos_produtos' => 'enrollment_id',
                'matricula_processos_responsaveis' => 'enrollment_id',
            ] as $tabela => $coluna) {
                $this->db->query(
                    'DELETE FROM ' . $tabela . ' WHERE ' . $coluna . ' = :id',
                    ['id' => $id]
                );
            }

            try {
                $this->db->query(
                    'UPDATE matricula_visita_agenda SET processo_id = NULL WHERE processo_id = :id',
                    ['id' => $id]
                );
            } catch (\Throwable $e) {
                // agenda pode não existir em tenant antigo
            }

            $this->db->query('DELETE FROM matricula_processos WHERE id = :id', ['id' => $id]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        return 'Processo excluído.';
    }

    public function encerrar(int $id, string $statusFinal, string $motivo, ?array $user): void
    {
        $proc = $this->obterProcesso($id);
        if (!in_array($statusFinal, MatriculaEsteiraEstados::ENCERRAMENTOS_MANUAIS, true)) {
            throw new \InvalidArgumentException('Tipo de encerramento inválido.');
        }
        $motivo = mb_substr(trim($motivo), 0, 500);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo do encerramento.');
        }
        MatriculaEsteiraEstados::exigirTransicao($proc, $statusFinal);

        $de = (string) $proc['status'];
        $liberaVaga = in_array($de, MatriculaEsteiraEstados::STATUS_OCUPA_VAGA, true);

        $this->db->beginTransaction();
        try {
            if (!$this->processos->transicionarSeStatus($id, $de, $statusFinal, $user, 'esteira_encerrar')) {
                throw new \InvalidArgumentException('O processo mudou de etapa. Atualize a página.');
            }
            $this->processos->update($id, [
                'motivo_encerramento' => $motivo,
                'encerrado_em' => date('Y-m-d H:i:s'),
                'reserva_ate' => null,
            ]);
            (new MatriculaAssinatura($this->db))->cancelarPendentes($id, MatriculaAssinaturaService::TIPO_TERMO);
            (new MatriculaAssinatura($this->db))->cancelarPendentes($id, MatriculaAssinaturaService::TIPO_CONTRATO);
            $this->interacoes->create(
                $id,
                'sistema',
                'Encerrado como "' . MatriculaEsteiraEstados::rotulo($statusFinal) . '": ' . $motivo,
                isset($user['id']) ? (int) $user['id'] : null,
                $user['nome'] ?? null
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }

        if ($liberaVaga) {
            try {
                $this->processoService->liberarOcupacaoDaTurma($id);
            } catch (\Throwable $e) {
                error_log('[MatriculaEsteira] sair da turma #' . $id . ': ' . $e->getMessage());
            }
        }
        try {
            (new MatriculaAgendaVisitaService($this->db))->liberarDoProcesso($id);
        } catch (\Throwable $e) {
            error_log('[MatriculaEsteira] liberar horário #' . $id . ': ' . $e->getMessage());
        }

        $turmaId = (int) ($proc['turma_id'] ?? 0);
        if ($liberaVaga && $turmaId > 0) {
            (new MatriculaVagaService($this->db))->aoLiberarVaga($turmaId, $user);
        }
    }

    /** Reabre um processo encerrado na visita (recomeça a esteira; vaga não é recuperada). */
    public function reabrir(int $id, ?array $user): void
    {
        $proc = $this->obterProcesso($id);
        $de = (string) $proc['status'];
        if (!MatriculaEsteiraEstados::ehTerminal($de)) {
            throw new \InvalidArgumentException('Só processos encerrados podem ser reabertos.');
        }
        MatriculaEsteiraEstados::exigirTransicao($proc, MatriculaEsteiraEstados::VISITA_REGISTRADA);

        $this->db->beginTransaction();
        try {
            if (!$this->processos->transicionarSeStatus($id, $de, MatriculaEsteiraEstados::VISITA_REGISTRADA, $user, 'esteira_reabrir')) {
                throw new \InvalidArgumentException('O processo mudou de etapa. Atualize a página.');
            }
            $this->processos->update($id, [
                'motivo_encerramento' => null,
                'encerrado_em' => null,
                'reserva_ate' => null,
                'termo_assinado_em' => null,
                'assinado_em' => null,
                'token_familia' => null,
                'token_familia_expira_em' => null,
            ]);
            $this->interacoes->create($id, 'sistema', 'Processo reaberto.', isset($user['id']) ? (int) $user['id'] : null, $user['nome'] ?? null);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    /**
     * Cron: reservas vencidas viram reserva_expirada; termos vencidos também. Libera vaga.
     *
     * @return array{expiradas:int,assinaturas_expiradas:int}
     */
    public function expirarReservas(): array
    {
        $assinaturasExpiradas = (new MatriculaAssinaturaService($this->db))->expirarPendentesVencidas();

        $estados = MatriculaEsteiraEstados::STATUS_RESERVA_EXPIRAVEL;
        $params = [];
        $ph = [];
        foreach ($estados as $i => $e) {
            $ph[] = ':st' . $i;
            $params['st' . $i] = $e;
        }
        $vencidas = $this->db->fetchAll(
            "SELECT id, status, turma_id FROM matricula_processos
             WHERE fluxo = 'esteira' AND reserva_ate IS NOT NULL AND reserva_ate < NOW()
               AND status IN (" . implode(',', $ph) . ')',
            $params
        ) ?: [];

        $termosVencidos = $this->db->fetchAll(
            "SELECT p.id, p.status, p.turma_id FROM matricula_processos p
             WHERE p.fluxo = 'esteira' AND p.status = :st
               AND NOT EXISTS (
                   SELECT 1 FROM matricula_assinaturas a
                   WHERE a.processo_id = p.id AND a.tipo = 'termo_reserva' AND a.status = 'pendente'
               )",
            ['st' => MatriculaEsteiraEstados::TERMO_ENVIADO]
        ) ?: [];

        $sistema = ['id' => null, 'nome' => 'Sistema (cron)'];
        $total = 0;
        $turmasLiberadas = [];
        foreach (array_merge($vencidas, $termosVencidos) as $p) {
            $pid = (int) $p['id'];
            if ($this->processos->transicionarSeStatus($pid, (string) $p['status'], MatriculaEsteiraEstados::RESERVA_EXPIRADA, $sistema, 'reserva_expirada_cron')) {
                $this->processos->update($pid, [
                    'motivo_encerramento' => 'Prazo de reserva vencido.',
                    'encerrado_em' => date('Y-m-d H:i:s'),
                ]);
                $this->interacoes->create($pid, 'sistema', 'Reserva expirada automaticamente.', null, 'Sistema');
                try {
                    $this->processoService->liberarOcupacaoDaTurma($pid);
                } catch (\Throwable $e) {
                    error_log('[MatriculaEsteira] sair da turma na expiração #' . $pid . ': ' . $e->getMessage());
                }
                $total++;
                if ((int) $p['turma_id'] > 0 && in_array((string) $p['status'], MatriculaEsteiraEstados::STATUS_OCUPA_VAGA, true)) {
                    $turmasLiberadas[(int) $p['turma_id']] = true;
                }
            }
        }

        $vagas = new MatriculaVagaService($this->db);
        foreach (array_keys($turmasLiberadas) as $turmaId) {
            $vagas->aoLiberarVaga($turmaId, $sistema);
        }

        return ['expiradas' => $total, 'assinaturas_expiradas' => $assinaturasExpiradas];
    }

    // ── Interações / responsável ────────────────────────────────────────────

    public function listarInteracoes(int $id): array
    {
        $this->obterProcesso($id);
        return $this->interacoes->listarDoProcesso($id);
    }

    public function registrarInteracao(int $id, string $tipo, string $texto, ?array $user): int
    {
        $this->obterProcesso($id);
        $texto = trim($texto);
        if ($texto === '') {
            throw new \InvalidArgumentException('Escreva o conteúdo da interação.');
        }
        if ($tipo === 'sistema') {
            $tipo = 'nota';
        }
        return $this->interacoes->create($id, $tipo, $texto, isset($user['id']) ? (int) $user['id'] : null, $user['nome'] ?? null);
    }

    public function atribuirResponsavel(int $id, int $usuarioId, ?array $user): void
    {
        $this->obterProcesso($id);
        if ($usuarioId > 0 && !$this->db->fetch(
            "SELECT id FROM usuarios WHERE id = :id AND tipo IN ('admin','admin_escola') AND ativo = 1",
            ['id' => $usuarioId]
        )) {
            throw new \InvalidArgumentException('Atendente inválido.');
        }
        $this->processos->update($id, ['responsavel_usuario_id' => $usuarioId > 0 ? $usuarioId : null]);
        $this->interacoes->create($id, 'sistema', 'Responsável do card alterado.', isset($user['id']) ? (int) $user['id'] : null, $user['nome'] ?? null);
    }

    /** Atendentes da secretaria para selects (visita / responsável do card). */
    public function listarAtendentes(): array
    {
        try {
            return $this->db->fetchAll(
                "SELECT id, nome FROM usuarios WHERE tipo IN ('admin','admin_escola') AND ativo = 1 ORDER BY nome ASC"
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Dados da tela de análise (ficha, documentos, pendências, assinaturas, contrato, aprovações). */
    public function dadosAnalise(int $id): array
    {
        $proc = $this->obterProcesso($id);
        $status = (string) $proc['status'];
        $ficha = new MatriculaFichaFamiliaService($this->db);
        $turmaId = (int) ($proc['turma_id'] ?? 0);

        return [
            'processo' => $proc,
            'status_rotulo' => MatriculaEsteiraEstados::rotulo($status),
            'coluna' => MatriculaEsteiraEstados::colunaDoStatus($status),
            'responsaveis' => $this->processos->listarResponsaveis($id),
            'documentos' => $this->processos->listarDocumentos($id),
            'pendencias' => (new MatriculaPendencia($this->db))->listarDoProcesso($id),
            'assinaturas' => (new MatriculaAssinatura($this->db))->listarDoProcesso($id),
            'aprovacoes' => (new MatriculaAprovacao($this->db))->listarDoProcesso($id),
            'contratos' => $this->processoService->listarContratosDoProcesso($id),
            'interacoes' => $this->interacoes->listarDoProcesso($id),
            'faltando' => $this->processoService->camposFaltandoParaEfetivar($proc),
            'faltando_familia' => $ficha->camposFaltandoFamilia($proc),
            'vagas_resumo' => $turmaId > 0 ? (new MatriculaVagaService($this->db))->resumo($turmaId) : null,
            'link_familia' => !empty($proc['token_familia']) ? $ficha->linkPortal((string) $proc['token_familia']) : null,
            'acoes' => $this->acoesDisponiveis($status),
            'tipos_documento' => MatriculaFichaFamiliaService::TIPOS_DOCUMENTO,
        ];
    }

    /** Botões que a tela deve mostrar para o status atual. */
    public function acoesDisponiveis(string $status): array
    {
        $acoes = [];
        foreach (MatriculaEsteiraEstados::transicoes()[$status] ?? [] as $para) {
            if (MatriculaEsteiraEstados::ehTerminal($para) || !MatriculaEsteiraEstados::podeMoverManual($status, $para)) {
                continue;
            }
            $acoes[] = [
                'status' => $para,
                'rotulo' => MatriculaEsteiraEstados::rotulo($para),
                'acao' => MatriculaEsteiraEstados::acaoDoDestino($para),
            ];
        }
        return [
            'transicoes' => $acoes,
            'pode_encerrar' => !MatriculaEsteiraEstados::ehTerminal($status) && $status !== MatriculaEsteiraEstados::MATRICULA_EFETIVADA,
            'pode_reabrir' => MatriculaEsteiraEstados::ehTerminal($status),
            'encerramentos' => array_values(array_filter(
                MatriculaEsteiraEstados::ENCERRAMENTOS_MANUAIS,
                static fn (string $s): bool => MatriculaEsteiraEstados::podeTransicionar($status, $s)
            )),
        ];
    }

    /**
     * Mantém só IDs de regras de desconto ativas no tenant.
     *
     * @param mixed $ids
     * @return list<int>
     */
    /**
     * A visita só segue sem ano quando a escola ainda não tem ano letivo ativo.
     */
    private function exigirAnoLetivo(int $anoLetivoId): int
    {
        $temAtivo = false;
        try {
            $temAtivo = (bool) $this->db->fetch('SHOW COLUMNS FROM ano_letivo LIKE ?', ['ativo']);
        } catch (\Throwable $e) {
            return $anoLetivoId > 0 ? $anoLetivoId : 0;
        }
        $sqlAtivos = $temAtivo
            ? 'SELECT id FROM ano_letivo WHERE ativo = 1 LIMIT 1'
            : 'SELECT id FROM ano_letivo LIMIT 1';
        try {
            $temAno = (bool) $this->db->fetch($sqlAtivos);
        } catch (\Throwable $e) {
            return $anoLetivoId > 0 ? $anoLetivoId : 0;
        }
        if (!$temAno) {
            return 0;
        }
        if ($anoLetivoId <= 0) {
            throw new \InvalidArgumentException('Selecione o ano letivo.');
        }
        $sql = $temAtivo
            ? 'SELECT id FROM ano_letivo WHERE id = :id AND ativo = 1'
            : 'SELECT id FROM ano_letivo WHERE id = :id';
        if (!$this->db->fetch($sql, ['id' => $anoLetivoId])) {
            throw new \InvalidArgumentException('Ano letivo inválido.');
        }
        return $anoLetivoId;
    }

    /**
     * Planos e descontos deste filho. Cada plano guarda só os descontos marcados nele.
     *
     * @param array<string,mixed> $aluno
     * @param array<string,mixed> $input
     * @return array{0:int,1:list<array<string,mixed>>}
     */
    private function cobrancasDaVisitaDoAluno(array $aluno, array $input): array
    {
        $planIds = [];
        foreach (is_array($aluno['plan_ids'] ?? null) ? $aluno['plan_ids'] : [] as $pid) {
            $pid = (int) $pid;
            if ($pid > 0) {
                $planIds[$pid] = $pid;
            }
        }
        $descontosPorPlano = is_array($aluno['descontos'] ?? null) ? $aluno['descontos'] : [];
        $entradasPorPlano = is_array($aluno['entrada_json'] ?? null) ? $aluno['entrada_json'] : [];
        $legado = $planIds === [];
        if ($legado) {
            $pid = (int) ($input['plan_id'] ?? $input['finance_plan_id'] ?? 0);
            if ($pid > 0) {
                $planIds[$pid] = $pid;
                $descontosPorPlano[$pid] = $input['discount_rule_ids'] ?? ($input['desconto_rule_ids'] ?? []);
                if (isset($input['entrada_parcelas_json'])) {
                    $entradasPorPlano[$pid] = $input['entrada_parcelas_json'];
                }
            }
        }

        $cobrancas = [];
        $planoPrincipal = 0;
        foreach ($planIds as $planoId) {
            $detalhe = $this->processoService->listarItensPlano($planoId);
            if (empty($detalhe['plano']) || !(int) ($detalhe['plano']['ativo'] ?? 0)) {
                throw new \InvalidArgumentException('Plano financeiro inválido ou inativo.');
            }
            $anoPlano = (int) ($detalhe['plano']['ano_letivo_id'] ?? 0);
            $anoVisita = (int) ($input['ano_letivo_id'] ?? 0);
            if ($anoPlano > 0 && $anoVisita > 0 && $anoPlano !== $anoVisita) {
                throw new \InvalidArgumentException('O plano financeiro não é do ano letivo selecionado.');
            }
            $itens = $detalhe['itens'] ?? [];
            $tipo = $this->tipoCobrancaDoPlano($itens);
            $descRaw = $descontosPorPlano[$planoId] ?? $descontosPorPlano[(string) $planoId] ?? [];
            $descontoIds = $this->filtrarDescontosAtivos($descRaw);
            $cobrancas[] = [
                'tipo' => $tipo,
                'plan_id' => $planoId,
                'desconto_rule_ids' => $descontoIds,
            ];
            if ($planoPrincipal <= 0 && $tipo === 'mensalidade') {
                $planoPrincipal = $planoId;
            }

            $jsonEntrada = $entradasPorPlano[$planoId] ?? $entradasPorPlano[(string) $planoId] ?? null;
            $entradaInput = ['entrada_parcelas_json' => is_string($jsonEntrada) ? $jsonEntrada : ''];
            $parcelasEntrada = $this->extrairParcelasEntradaDoInput($entradaInput);
            $totalEntradaVisita = $this->extrairTotalEntradaDoInput($entradaInput);
            $itemEntrada = $this->resolverItemEntradaPlano($itens, false);
            $temEntradaPlano = $itemEntrada !== null && (
                (string) ($itemEntrada['categoria'] ?? '') === 'matricula'
                || (float) ($itemEntrada['valor_entrada'] ?? 0) > 0
                || (float) ($itemEntrada['valor_cobrado_reserva'] ?? 0) > 0
            );
            $visitaDefiniuEntrada = is_string($jsonEntrada) && trim($jsonEntrada) !== '';
            $semEntradaNestaVisita = $visitaDefiniuEntrada && $totalEntradaVisita <= 0 && $parcelasEntrada === [];
            if ($semEntradaNestaVisita || (!$temEntradaPlano && $totalEntradaVisita <= 0 && $parcelasEntrada === [])) {
                continue;
            }
            if ($itemEntrada === null) {
                $itemEntrada = $this->resolverItemEntradaPlano($itens, true);
            }
            if ($itemEntrada === null || (!$temEntradaPlano && $totalEntradaVisita <= 0)) {
                continue;
            }
            $cobEntrada = $this->montarCobrancaEntrada(
                $planoId,
                $itemEntrada,
                $descontoIds,
                $parcelasEntrada,
                $totalEntradaVisita
            );
            if ((float) ($cobEntrada['valor_total'] ?? 0) > 0 || (float) ($cobEntrada['valor'] ?? 0) > 0) {
                $cobrancas[] = $cobEntrada;
            }
        }
        if ($planoPrincipal <= 0 && $cobrancas !== []) {
            $planoPrincipal = (int) ($cobrancas[0]['plan_id'] ?? 0);
        }

        return [$planoPrincipal, $cobrancas];
    }

    /**
     * @param list<array<string,mixed>> $itens
     */
    private function tipoCobrancaDoPlano(array $itens): string
    {
        $cats = [];
        foreach ($itens as $it) {
            $cat = (string) ($it['categoria'] ?? '');
            if ($cat !== '') {
                $cats[$cat] = true;
            }
        }
        foreach (['mensalidade', 'material_didatico', 'uniforme', 'matricula', 'taxa', 'outros'] as $pref) {
            if (!empty($cats[$pref])) {
                return $pref;
            }
        }

        return 'outros';
    }

    private function filtrarDescontosAtivos($ids): array
    {
        if (!is_array($ids) || $ids === []) {
            return [];
        }
        $candidatos = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($candidatos === []) {
            return [];
        }
        $ativos = [];
        foreach ($this->processoService->listarRegrasDesconto() as $regra) {
            if ((int) ($regra['id'] ?? 0) > 0) {
                $ativos[(int) $regra['id']] = true;
            }
        }
        return array_values(array_filter($candidatos, static fn (int $id): bool => isset($ativos[$id])));
    }

    /**
     * Prefere item categoria matrícula; senão mensalidade com valor_entrada;
     * se $aceitarMensalidadeSemEntrada, usa a mensalidade como base da 13ª definida na visita.
     *
     * @param list<array<string,mixed>> $itens
     * @return array<string,mixed>|null
     */
    private function resolverItemEntradaPlano(array $itens, bool $aceitarMensalidadeSemEntrada = false): ?array
    {
        $mensalidadeComEntrada = null;
        $mensalidade = null;
        foreach ($itens as $item) {
            $cat = (string) ($item['categoria'] ?? '');
            if ($cat === 'matricula') {
                return $item;
            }
            if ($cat === 'mensalidade') {
                if ($mensalidade === null) {
                    $mensalidade = $item;
                }
                if ($mensalidadeComEntrada === null
                    && ((float) ($item['valor_cobrado_reserva'] ?? 0) > 0 || (float) ($item['valor_entrada'] ?? 0) > 0)) {
                    $mensalidadeComEntrada = $item;
                }
            }
        }
        if ($mensalidadeComEntrada !== null) {
            return $mensalidadeComEntrada;
        }
        return $aceitarMensalidadeSemEntrada ? $mensalidade : null;
    }

    /**
     * @param array<string,mixed> $input
     */
    private function extrairTotalEntradaDoInput(array $input): float
    {
        $raw = $input['entrada_parcelas_json'] ?? ($input['entrada_parcelas'] ?? null);
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['total'])) {
                return round(max(0, (float) $decoded['total']), 2);
            }
        }
        if (is_array($raw) && isset($raw['total'])) {
            return round(max(0, (float) $raw['total']), 2);
        }
        return 0.0;
    }

    /**
     * @param array<string,mixed> $input
     * @return list<array{ordem:int,percentual:float,valor:float,mes:?int,vencimento:?string,na_reserva:bool}>
     */
    private function extrairParcelasEntradaDoInput(array $input): array
    {
        $raw = $input['entrada_parcelas_json'] ?? ($input['entrada_parcelas'] ?? null);
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                if (isset($decoded['parcelas']) && is_array($decoded['parcelas'])) {
                    $raw = $decoded['parcelas'];
                } else {
                    $raw = $decoded;
                }
            }
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $i => $p) {
            if (!is_array($p)) {
                continue;
            }
            if (count($out) >= 12) {
                break;
            }
            $valor = round((float) ($p['valor'] ?? 0), 2);
            $pct = round((float) ($p['percentual'] ?? 0), 2);
            $mes = (int) ($p['mes'] ?? 0);
            $vencimento = null;
            $vencRaw = trim((string) ($p['vencimento'] ?? ''));
            if ($vencRaw !== '') {
                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $vencRaw, $partesData) !== 1
                    || !checkdate((int) $partesData[2], (int) $partesData[3], (int) $partesData[1])) {
                    throw new \InvalidArgumentException('Data de vencimento da entrada inválida.');
                }
                $vencimento = $vencRaw;
                $mes = (int) $partesData[2];
            }
            if ($valor <= 0 && $pct <= 0) {
                continue;
            }
            $out[] = [
                'ordem' => (int) ($p['ordem'] ?? ($i + 1)),
                'percentual' => max(0.0, $pct),
                'valor' => max(0.0, $valor),
                'mes' => ($mes >= 1 && $mes <= 12) ? $mes : null,
                'vencimento' => $vencimento,
                'na_reserva' => !empty($p['na_reserva']),
            ];
        }
        if ($out === []) {
            return [];
        }
        $idxReserva = null;
        foreach ($out as $i => $p) {
            if (!empty($p['na_reserva'])) {
                if ($idxReserva === null) {
                    $idxReserva = $i;
                } else {
                    $out[$i]['na_reserva'] = false;
                }
            }
        }
        if ($idxReserva === null && empty($out[0]['vencimento']) && empty($out[0]['mes'])) {
            $out[0]['na_reserva'] = true;
        }
        return array_values($out);
    }

    /**
     * @param array<string,mixed> $item
     * @param list<int> $descontoIdsForm
     * @param list<array<string,mixed>> $parcelasLivres
     * @return array<string,mixed>
     */
    private function montarCobrancaEntrada(
        int $planoId,
        array $item,
        array $descontoIdsForm,
        array $parcelasLivres = [],
        float $totalOverride = 0.0
    ): array {
        $cat = (string) ($item['categoria'] ?? '');
        $totalEntrada = $cat === 'mensalidade'
            ? (float) ($item['valor_entrada'] ?? $item['valor_cobrado_reserva'] ?? 0)
            : (float) ($item['valor_base'] ?? $item['valor_cobrado_reserva'] ?? $item['valor_entrada'] ?? 0);
        // Visita pode definir a 13ª mesmo sem valor_entrada no plano.
        if ($totalOverride > 0) {
            $totalEntrada = $totalOverride;
        } elseif ($totalEntrada <= 0 && $parcelasLivres !== []) {
            $soma = 0.0;
            foreach ($parcelasLivres as $p) {
                $soma += (float) ($p['valor'] ?? 0);
            }
            $totalEntrada = round($soma, 2);
        }
        // Sem valor no plano e sem total/parcelas da visita = não inventa 13ª a partir da mensalidade.
        $totalEntrada = round(max(0, $totalEntrada), 2);
        if ($totalEntrada <= 0) {
            return [
                'tipo' => 'matricula',
                'origem_categoria' => $cat !== '' ? $cat : 'matricula',
                'plan_id' => $planoId,
                'desconto_rule_ids' => [],
                'valor' => 0.0,
                'valor_total' => 0.0,
                'num_parcelas' => 0,
                'mes_inicio' => null,
                'mes_fim' => null,
                'ano_cobranca' => (string) ($item['ano_cobranca'] ?? 'ano_letivo'),
                'parcelas' => [],
            ];
        }

        $parcelas = $parcelasLivres;
        if ($parcelas === [] && $totalEntrada > 0) {
            $parcelas = [[
                'ordem' => 1,
                'percentual' => 100.0,
                'valor' => $totalEntrada,
                'mes' => null,
                'vencimento' => null,
                'na_reserva' => true,
            ]];
        }

        // Normaliza valores a partir do % se o total for conhecido.
        if ($totalEntrada > 0 && $parcelas !== []) {
            $somaVal = 0.0;
            $somaPct = 0.0;
            foreach ($parcelas as $i => $p) {
                $pct = (float) ($p['percentual'] ?? 0);
                $val = (float) ($p['valor'] ?? 0);
                if ($pct > 0) {
                    $val = round($totalEntrada * ($pct / 100), 2);
                } elseif ($val > 0) {
                    $pct = round(($val / $totalEntrada) * 100, 2);
                }
                $parcelas[$i]['percentual'] = $pct;
                $parcelas[$i]['valor'] = $val;
                $parcelas[$i]['ordem'] = $i + 1;
                $somaVal += $val;
                $somaPct += $pct;
            }
            $somaVal = round($somaVal, 2);
            $somaPct = round($somaPct, 2);
            // Ajuste de centavos na última parcela.
            $diff = round($totalEntrada - $somaVal, 2);
            if (abs($diff) >= 0.01 && abs($diff) <= 0.05) {
                $ultimo = count($parcelas) - 1;
                $parcelas[$ultimo]['valor'] = round((float) $parcelas[$ultimo]['valor'] + $diff, 2);
                $somaVal = round($somaVal + $diff, 2);
                if ($totalEntrada > 0) {
                    $parcelas[$ultimo]['percentual'] = round(
                        ((float) $parcelas[$ultimo]['valor'] / $totalEntrada) * 100,
                        2
                    );
                }
            }
            if (abs($somaPct - 100.0) > 0.5 && abs($somaVal - $totalEntrada) > 0.05) {
                throw new \InvalidArgumentException(
                    'A soma das parcelas da entrada/matrícula precisa fechar 100% do total (R$ '
                    . number_format($totalEntrada, 2, ',', '.') . ').'
                );
            }
            if (abs($somaVal - $totalEntrada) > 0.05) {
                throw new \InvalidArgumentException(
                    'Os valores das parcelas da entrada/matrícula não fecham o total (R$ '
                    . number_format($totalEntrada, 2, ',', '.') . ').'
                );
            }
        }

        $valorReserva = 0.0;
        foreach ($parcelas as $p) {
            if (!empty($p['na_reserva'])) {
                $valorReserva = round((float) ($p['valor'] ?? 0), 2);
                break;
            }
        }
        if ($valorReserva <= 0 && $parcelas !== []) {
            $temVencimento = !empty($parcelas[0]['vencimento']) || !empty($parcelas[0]['mes']);
            if (!$temVencimento) {
                $valorReserva = round((float) ($parcelas[0]['valor'] ?? 0), 2);
                $parcelas[0]['na_reserva'] = true;
            }
        }

        $meses = [];
        foreach ($parcelas as $p) {
            if (!empty($p['mes'])) {
                $meses[] = (int) $p['mes'];
            }
        }

        return [
            'tipo' => 'matricula',
            'origem_categoria' => $cat !== '' ? $cat : 'matricula',
            'plan_id' => $planoId,
            'desconto_rule_ids' => !empty($item['permite_desconto']) ? $descontoIdsForm : [],
            'valor' => $valorReserva,
            'valor_total' => $totalEntrada > 0 ? $totalEntrada : $valorReserva,
            'num_parcelas' => max(1, count($parcelas)),
            'mes_inicio' => $meses !== [] ? min($meses) : null,
            'mes_fim' => $meses !== [] ? max($meses) : null,
            'ano_cobranca' => (string) ($item['ano_cobranca'] ?? 'ano_letivo'),
            'parcelas' => $parcelas,
        ];
    }
}

if (!class_exists('MatriculaEsteiraService', false) && class_exists(__NAMESPACE__ . '\\MatriculaEsteiraService', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaEsteiraService', 'MatriculaEsteiraService');
}
