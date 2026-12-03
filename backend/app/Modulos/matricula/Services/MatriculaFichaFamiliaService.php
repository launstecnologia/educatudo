<?php

namespace App\Modulos\Matricula\Services;

use App\Core\Database;
use App\Modulos\Matricula\Models\MatriculaAssinatura;
use App\Modulos\Matricula\Models\MatriculaPendencia;
use App\Modulos\Matricula\Models\MatriculaProcesso;

/**
 * Portal da família (link com token): ficha, documentos, pendências e envio para análise.
 * O token é a credencial: toda leitura/escrita parte do processo dono do token.
 */
class MatriculaFichaFamiliaService
{
    public const TOKEN_VALIDADE_DIAS = 30;

    /** Campos da ficha que a família pode editar (coluna = chave do array = name do input). */
    public const CAMPOS_FICHA = [
        'aluno_nome', 'aluno_cpf', 'aluno_rg', 'aluno_data_nasc', 'aluno_genero', 'aluno_email', 'aluno_telefone',
        'aluno_endereco', 'aluno_end_numero', 'aluno_end_complemento', 'aluno_end_bairro', 'aluno_end_cidade',
        'aluno_end_uf', 'aluno_end_cep', 'aluno_escola_anterior',
        'aluno_nome_mae', 'aluno_nome_pai', 'aluno_cor_raca', 'aluno_nacionalidade',
        'resp_nome', 'resp_cpf', 'resp_telefone', 'resp_parentesco', 'resp_endereco',
    ];

    /** Texto do próximo passo mostrado à família no portal. */
    public const PROXIMO_PASSO_FAMILIA = [
        MatriculaEsteiraEstados::VISITA_REGISTRADA => 'A escola vai enviar o termo de reserva da vaga.',
        MatriculaEsteiraEstados::AGUARDANDO_APROVACAO => 'A escola está analisando a sua proposta. Avisaremos por e-mail.',
        MatriculaEsteiraEstados::TERMO_ENVIADO => 'Assine o termo de reserva para garantir a vaga.',
        MatriculaEsteiraEstados::VAGA_RESERVADA => 'Vaga reservada. A escola vai liberar a ficha de matrícula.',
        MatriculaEsteiraEstados::FICHA_EM_PREENCHIMENTO => 'Preencha a ficha e envie os documentos.',
        MatriculaEsteiraEstados::PENDENCIA_FAMILIA => 'A escola pediu ajustes. Corrija a ficha e envie de novo.',
        MatriculaEsteiraEstados::EM_ANALISE => 'A escola está conferindo a ficha e os documentos.',
        MatriculaEsteiraEstados::CONTRATO_EM_REVISAO => 'A escola está preparando o contrato.',
        MatriculaEsteiraEstados::CONTRATO_ENVIADO => 'Revise e assine o contrato de matrícula.',
        MatriculaEsteiraEstados::ASSINADO_FAMILIA => 'Contrato assinado. A escola vai concluir a matrícula.',
        MatriculaEsteiraEstados::CONTRATO_ASSINADO => 'Contrato assinado. A escola vai concluir a matrícula.',
        MatriculaEsteiraEstados::MATRICULA_EFETIVADA => 'Matrícula concluída. O aluno está matriculado.',
    ];

    public const TIPOS_DOCUMENTO = ['rg', 'cpf', 'comprovante_residencia', 'historico', 'certidao', 'declaracao_transferencia', 'declaracao_escola', 'carteira_vacinacao', 'documento_responsavel', 'decisao_guarda', 'outro'];

    /**
     * Documentos que uma matrícula nova pede. A CIN vale como CPF e como RG.
     *
     * @var list<array{chave:string,rotulo:string,obrigatorio:bool}>
     */
    public const DOCUMENTOS_PADRAO = [
        ['chave' => 'cpf', 'rotulo' => 'CPF ou CIN do aluno', 'obrigatorio' => true],
        ['chave' => 'rg', 'rotulo' => 'RG do aluno, se a CIN não foi enviada', 'obrigatorio' => false],
        ['chave' => 'certidao', 'rotulo' => 'Certidão de nascimento', 'obrigatorio' => true],
        ['chave' => 'declaracao_escola', 'rotulo' => 'Declaração da escola anterior', 'obrigatorio' => true],
        ['chave' => 'carteira_vacinacao', 'rotulo' => 'Carteira de vacinação', 'obrigatorio' => true],
        ['chave' => 'comprovante_residencia', 'rotulo' => 'Comprovante de residência', 'obrigatorio' => true],
        ['chave' => 'documento_responsavel', 'rotulo' => 'Documento do responsável (RG ou CIN)', 'obrigatorio' => true],
    ];

    public const CHAVE_DOCUMENTO_GUARDA = 'decisao_guarda';

    /** Situação da guarda pedida na ficha. A escolha da escola continua sendo dos dois genitores, salvo decisão em contrário. */
    public const TIPOS_GUARDA = [
        'conjunta' => 'Pais juntos, sem decisão judicial',
        'compartilhada' => 'Guarda compartilhada',
        'unilateral' => 'Guarda unilateral',
        'terceiro' => 'Guarda ou tutela com outra pessoa',
    ];

    public const PARENTESCOS_GUARDA = [
        'mae' => 'Mãe',
        'pai' => 'Pai',
        'avo' => 'Avó/Avô',
        'tio' => 'Tia/Tio',
        'tutor' => 'Tutor(a)',
        'responsavel_legal' => 'Responsável legal',
        'outro' => 'Outro',
    ];

    private $db;
    private MatriculaProcesso $processos;
    private MatriculaPendencia $pendencias;
    private MatriculaProcessoService $processoService;
    private MatriculaEsteiraEmailService $email;
    private MatriculaSmsService $sms;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->processoService = new MatriculaProcessoService($this->db);
        $this->processos = $this->processoService->getModel();
        $this->pendencias = new MatriculaPendencia($this->db);
        $this->email = new MatriculaEsteiraEmailService();
        $this->sms = new MatriculaSmsService();
    }

    // ── Secretaria ──────────────────────────────────────────────────────────

    /**
     * Gera (ou renova) o link da família e avisa por e-mail. Leva o card para ficha_em_preenchimento.
     *
     * @return array{ok:bool,mensagem:string,link:string,email_enviado:bool}
     */
    public function liberarFicha(int $processoId, ?array $user): array
    {
        $proc = $this->carregar($processoId);
        MatriculaEsteiraEstados::exigirTransicao($proc, MatriculaEsteiraEstados::FICHA_EM_PREENCHIMENTO);

        $token = $this->garantirToken($proc);
        $link = $this->linkPortal($token);

        $emailEnviado = false;
        $respEmail = trim((string) ($proc['resp_email'] ?? ''));
        if ($respEmail !== '' && $this->email->estaConfigurado()) {
            try {
                $this->email->enviar(
                    $respEmail,
                    'Ficha de matrícula — ' . (string) $proc['aluno_nome'],
                    'Complete a ficha de matrícula',
                    [
                        'Olá, ' . (string) $proc['resp_nome'] . '.',
                        'A vaga de ' . (string) $proc['aluno_nome'] . ' está reservada. Agora preencha a ficha de matrícula e envie os documentos pelo link abaixo.',
                        'O link é pessoal: não compartilhe.',
                    ],
                    $link,
                    'Preencher ficha'
                );
                $emailEnviado = true;
            } catch (\Throwable $e) {
                error_log('[MatriculaFichaFamilia] e-mail ficha: ' . $e->getMessage());
            }
        }
        $sms = $this->sms->enviar((string) ($proc['resp_telefone'] ?? ''), [
            'Preencha a ficha e envie os documentos: ' . $link,
        ]);

        $de = (string) $proc['status'];
        if ($de !== MatriculaEsteiraEstados::FICHA_EM_PREENCHIMENTO
            && !$this->processos->transicionarSeStatus($processoId, $de, MatriculaEsteiraEstados::FICHA_EM_PREENCHIMENTO, $user, 'ficha_liberada')) {
            throw new \InvalidArgumentException('O processo mudou de etapa. Atualize a página.');
        }

        return [
            'ok' => true,
            'mensagem' => ($emailEnviado || !empty($sms['enviado']))
                ? 'Ficha liberada. O link foi enviado'
                    . ($emailEnviado ? ' por e-mail' : '')
                    . (!empty($sms['enviado']) ? ' e por SMS' : '')
                    . ' para o responsável preencher.'
                : 'Ficha liberada. Envie o link à família (e-mail e SMS não enviados).',
            'link' => $link,
            'email_enviado' => $emailEnviado,
        ];
    }

    /**
     * Registra pendências da análise e devolve a ficha para a família.
     *
     * @param list<array{descricao?:string,documento_tipo?:string}|string> $itens
     * @return array{ok:bool,mensagem:string,criadas:int}
     */
    public function abrirPendencias(int $processoId, array $itens, ?array $user): array
    {
        $proc = $this->carregar($processoId);
        MatriculaEsteiraEstados::exigirTransicao($proc, MatriculaEsteiraEstados::PENDENCIA_FAMILIA);

        $criadas = 0;
        foreach (array_slice($itens, 0, 20) as $item) {
            $descricao = trim((string) (is_array($item) ? ($item['descricao'] ?? '') : $item));
            if ($descricao === '') {
                continue;
            }
            $tipoDoc = is_array($item) ? trim((string) ($item['documento_tipo'] ?? '')) : '';
            if ($tipoDoc !== '' && !preg_match('/^[a-z0-9_]{1,80}$/', $tipoDoc)) {
                $tipoDoc = '';
            }
            $this->pendencias->create($processoId, $descricao, $tipoDoc !== '' ? $tipoDoc : null, isset($user['id']) ? (int) $user['id'] : null);
            $criadas++;
        }
        if ($criadas === 0 && $this->pendencias->contarAbertas($processoId) === 0) {
            throw new \InvalidArgumentException('Descreva ao menos uma pendência para a família.');
        }

        $token = $this->garantirToken($proc);
        $de = (string) $proc['status'];
        if ($de !== MatriculaEsteiraEstados::PENDENCIA_FAMILIA
            && !$this->processos->transicionarSeStatus($processoId, $de, MatriculaEsteiraEstados::PENDENCIA_FAMILIA, $user, 'pendencias_abertas')) {
            throw new \InvalidArgumentException('O processo mudou de etapa. Atualize a página.');
        }

        $respEmail = trim((string) ($proc['resp_email'] ?? ''));
        if ($respEmail !== '' && $this->email->estaConfigurado()) {
            try {
                $this->email->enviar(
                    $respEmail,
                    'Pendências na ficha de matrícula — ' . (string) $proc['aluno_nome'],
                    'A secretaria pediu ajustes na ficha',
                    ['Olá, ' . (string) $proc['resp_nome'] . '.', 'Acesse o link para ver o que falta e reenviar a ficha.'],
                    $this->linkPortal($token),
                    'Ver pendências'
                );
            } catch (\Throwable $e) {
                error_log('[MatriculaFichaFamilia] e-mail pendências: ' . $e->getMessage());
            }
        }
        $this->sms->enviar((string) ($proc['resp_telefone'] ?? ''), [
            'A escola pediu ajuste na ficha: ' . $this->linkPortal($token),
        ]);

        return ['ok' => true, 'mensagem' => $criadas . ' pendência(s) enviada(s) à família.', 'criadas' => $criadas];
    }

    public function resolverPendencia(int $processoId, int $pendenciaId, ?array $user): void
    {
        if (!$this->pendencias->resolver($processoId, $pendenciaId, isset($user['id']) ? (int) $user['id'] : null)) {
            throw new \InvalidArgumentException('Pendência não encontrada ou já resolvida.');
        }
    }

    // ── Família (token) ─────────────────────────────────────────────────────

    public function obterPorToken(string $token): array
    {
        $token = strtolower(trim($token));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            throw new \InvalidArgumentException('Link inválido.');
        }
        $proc = $this->processos->findByTokenFamilia($token);
        if (!$proc || ($proc['fluxo'] ?? '') !== MatriculaEsteiraEstados::FLUXO) {
            throw new \InvalidArgumentException('Link inválido ou expirado. Fale com a secretaria.');
        }
        if (MatriculaEsteiraEstados::ehTerminal((string) $proc['status'])) {
            throw new \InvalidArgumentException('Este processo de matrícula foi encerrado. Fale com a secretaria.');
        }
        return $proc;
    }

    public function podeEditarFicha(array $proc): bool
    {
        return in_array((string) ($proc['status'] ?? ''), [
            MatriculaEsteiraEstados::FICHA_EM_PREENCHIMENTO,
            MatriculaEsteiraEstados::PENDENCIA_FAMILIA,
        ], true);
    }

    /** Dados do portal: etapa atual, documentos, pendências e assinatura pendente. */
    public function dadosPortal(array $proc): array
    {
        $pid = (int) $proc['id'];
        $status = (string) $proc['status'];

        $assinaturaPendente = null;
        if ($status === MatriculaEsteiraEstados::CONTRATO_ENVIADO) {
            $a = (new MatriculaAssinatura($this->db))->pendenteDoProcesso($pid, MatriculaAssinaturaService::TIPO_CONTRATO);
            if ($a) {
                $assinaturaPendente = [
                    'tipo' => $a['tipo'],
                    'url' => MatriculaEsteiraEmailService::baseUrl() . '/matricula/assinar/' . $a['token'],
                    'expira_em' => $a['expira_em'],
                ];
            }
        }

        $documentos = array_map(static fn (array $d): array => [
            'id' => (int) $d['id'],
            'tipo' => (string) $d['tipo'],
            'nome_original' => (string) $d['nome_original'],
            'created_at' => $d['created_at'] ?? null,
        ], $this->processos->listarDocumentos($pid));

        $checklist = [];
        $checklistSvc = new MatriculaChecklistService($this->db);
        if ($checklistSvc->schemaReady()) {
            $checklist = $checklistSvc->listarPorTipo((string) ($proc['tipo'] ?? 'nova'));
        }

        return [
            'processo' => $this->dadosPublicosDoProcesso($proc),
            'etapa' => $status,
            'etapa_rotulo' => MatriculaEsteiraEstados::rotulo($status),
            'pode_editar' => $this->podeEditarFicha($proc),
            'documentos' => $documentos,
            'pendencias' => $this->pendencias->listarDoProcesso($pid, true),
            'checklist' => $checklist,
            'faltando' => $this->camposFaltandoFamilia($proc),
            'responsaveis' => $this->processos->listarResponsaveis($pid),
            'assinatura_pendente' => $assinaturaPendente,
            'tipos_documento' => self::TIPOS_DOCUMENTO,
            'reserva_ate' => $proc['reserva_ate'] ?? null,
        ];
    }

    public function salvarFicha(array $proc, array $input): void
    {
        $this->exigirEdicao($proc);
        $pid = (int) $proc['id'];

        $dados = [];
        foreach (self::CAMPOS_FICHA as $campo) {
            if (!array_key_exists($campo, $input)) {
                continue;
            }
            $valor = trim((string) $input[$campo]);
            $dados[$campo] = $valor !== '' ? mb_substr($valor, 0, 255) : null;
        }

        if (array_key_exists('aluno_nome', $dados) && ($dados['aluno_nome'] ?? null) === null) {
            throw new \InvalidArgumentException('Informe o nome do aluno.');
        }
        if (array_key_exists('resp_nome', $dados) && ($dados['resp_nome'] ?? null) === null) {
            throw new \InvalidArgumentException('Informe o nome do responsável.');
        }
        foreach (['aluno_cpf', 'resp_cpf'] as $cpfCampo) {
            if (!empty($dados[$cpfCampo])) {
                $digitos = preg_replace('/\D+/', '', (string) $dados[$cpfCampo]) ?? '';
                if (strlen($digitos) !== 11) {
                    throw new \InvalidArgumentException('CPF deve ter 11 dígitos.');
                }
                $dados[$cpfCampo] = $digitos;
            }
        }
        if (!empty($dados['aluno_data_nasc']) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $dados['aluno_data_nasc'])) {
            throw new \InvalidArgumentException('Data de nascimento inválida.');
        }
        if (!empty($dados['aluno_email']) && !filter_var($dados['aluno_email'], FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('E-mail do aluno inválido.');
        }
        if (!empty($dados['aluno_end_uf'])) {
            $dados['aluno_end_uf'] = strtoupper(mb_substr((string) $dados['aluno_end_uf'], 0, 2));
        }
        if (!empty($dados['aluno_end_cep'])) {
            $dados['aluno_end_cep'] = preg_replace('/\D+/', '', (string) $dados['aluno_end_cep']) ?: null;
        }
        if (
            array_key_exists('resp_endereco_rua', $input)
            || array_key_exists('resp_end_cep', $input)
            || array_key_exists('resp_end_numero', $input)
        ) {
            $dados['resp_endereco'] = $this->processoService->montarEnderecoAluno([
                'aluno_endereco' => (string) ($input['resp_endereco_rua'] ?? ''),
                'aluno_end_numero' => (string) ($input['resp_end_numero'] ?? ''),
                'aluno_end_complemento' => (string) ($input['resp_end_complemento'] ?? ''),
                'aluno_end_bairro' => (string) ($input['resp_end_bairro'] ?? ''),
                'aluno_end_cidade' => (string) ($input['resp_end_cidade'] ?? ''),
                'aluno_end_uf' => (string) ($input['resp_end_uf'] ?? ''),
                'aluno_end_cep' => (string) ($input['resp_end_cep'] ?? ''),
            ]) ?: null;
        }
        $guarda = $this->normalizarGuarda($input);
        if ($guarda !== null) {
            $dados['guarda_json'] = json_encode($guarda, JSON_UNESCAPED_UNICODE);
        }
        $saude = $this->normalizarSaude($input);
        if ($saude !== null) {
            $dados['saude_json'] = json_encode($saude, JSON_UNESCAPED_UNICODE);
        }

        $this->db->beginTransaction();
        try {
            if ($dados !== []) {
                $this->processos->update($pid, $dados);
            }
            $responsaveis = $this->processoService->extrairResponsaveisDoPost($input);
            foreach ($this->familiaresDoPost($input) as $familiar) {
                $responsaveis[] = $familiar;
            }
            $paganteExtra = $this->paganteExtraDoPost($input);
            if ($paganteExtra !== null) {
                $responsaveis[] = $paganteExtra;
            }
            if ($responsaveis !== []) {
                // Portal da família: não altera rateio financeiro/pedagógico nem e-mail do signatário.
                $atuais = $this->processos->listarResponsaveis($pid);
                foreach ($responsaveis as $i => &$resp) {
                    $base = $atuais[$i] ?? null;
                    if ($i === 0) {
                        $resp['email'] = $proc['resp_email'] ?? ($base['email'] ?? ($resp['email'] ?? null));
                    }
                    if ($base) {
                        $resp['is_financeiro'] = (int) ($base['is_financeiro'] ?? 0);
                        $resp['is_pedagogico'] = (int) ($base['is_pedagogico'] ?? 0);
                        $resp['percentual'] = $base['percentual'] ?? null;
                    } else {
                        $resp['is_financeiro'] = $i === 0 ? 1 : 0;
                        $resp['is_pedagogico'] = $i === 0 ? 1 : 0;
                        $resp['percentual'] = null;
                    }
                }
                unset($resp);
                if ($paganteExtra !== null) {
                    $ultimo = count($responsaveis) - 1;
                    $responsaveis[$ultimo]['is_financeiro'] = 1;
                    $responsaveis[$ultimo]['is_pedagogico'] = 0;
                }
                $this->processos->substituirResponsaveis($pid, array_slice($responsaveis, 0, 8));
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    /** @return int documentos gravados */
    public function anexarDocumentos(array $proc, array $files, $tipos): int
    {
        $this->exigirEdicao($proc);
        $campo = $files['arquivo'] ?? [];
        if (!is_array($campo) || $campo === []) {
            throw new \InvalidArgumentException('Selecione ao menos um arquivo.');
        }
        $atuais = count($this->processos->listarDocumentos((int) $proc['id']));
        if ($atuais >= 30) {
            throw new \InvalidArgumentException('Limite de documentos atingido. Fale com a secretaria.');
        }
        return $this->processoService->anexarDocumentosCaptacao((int) $proc['id'], $campo, $tipos);
    }

    /**
     * Arquivos do formulário da ficha (`documentos[<codigo do checklist>]`), um por item.
     *
     * @return int documentos gravados
     */
    public function anexarDocumentosDaFicha(array $proc, array $files): int
    {
        $campo = $files['documentos'] ?? null;
        if (!is_array($campo) || !is_array($campo['name'] ?? null)) {
            return 0;
        }
        $codigos = array_column($this->checklistDocumentos($proc), 'chave');
        $codigos[] = self::CHAVE_DOCUMENTO_GUARDA;
        $normalizado = ['name' => [], 'tmp_name' => [], 'size' => [], 'error' => []];
        $tipos = [];
        foreach ($campo['name'] as $chave => $nome) {
            if ((int) ($campo['error'][$chave] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $normalizado['name'][] = $nome;
            $normalizado['tmp_name'][] = $campo['tmp_name'][$chave] ?? '';
            $normalizado['size'][] = $campo['size'][$chave] ?? 0;
            $normalizado['error'][] = $campo['error'][$chave] ?? UPLOAD_ERR_NO_FILE;
            $tipos[] = in_array((string) $chave, $codigos, true) ? (string) $chave : 'outro';
        }
        if ($normalizado['name'] === []) {
            return 0;
        }
        $this->exigirEdicao($proc);
        if (count($this->processos->listarDocumentos((int) $proc['id'])) >= 30) {
            throw new \InvalidArgumentException('Limite de documentos atingido. Fale com a secretaria.');
        }
        return $this->processoService->anexarDocumentosCaptacao((int) $proc['id'], $normalizado, $tipos, $codigos);
    }

    /**
     * Itens do checklist do tipo do processo com a situação do envio.
     * Documentos de tipo fora do checklist entram no fim como opcionais.
     *
     * @return list<array{chave:string,rotulo:string,obrigatorio:bool,situacao:string,enviado:bool,
     *                    documento_id:?int,arquivo_nome:?string,enviado_em:?string,observacao:?string}>
     */
    public function checklistDocumentos(array $proc): array
    {
        $pid = (int) $proc['id'];
        $documentos = $this->processos->listarDocumentos($pid);
        $ultimoPorTipo = [];
        foreach ($documentos as $d) {
            $tipo = (string) $d['tipo'];
            if (!isset($ultimoPorTipo[$tipo])) {
                $ultimoPorTipo[$tipo] = $d;
            }
        }
        $pendentesPorTipo = [];
        foreach ($this->pendencias->listarDoProcesso($pid, true) as $p) {
            if (!empty($p['documento_tipo']) && ($p['status'] ?? '') === 'aberta') {
                $pendentesPorTipo[(string) $p['documento_tipo']] = (string) $p['descricao'];
            }
        }

        $itens = [];
        foreach (self::DOCUMENTOS_PADRAO as $padrao) {
            $chave = $padrao['chave'];
            $itens[$chave] = $this->itemChecklist($chave, $padrao['rotulo'], $padrao['obrigatorio'], $ultimoPorTipo[$chave] ?? null, $pendentesPorTipo[$chave] ?? null);
        }
        $checklistSvc = new MatriculaChecklistService($this->db);
        $definicoes = $checklistSvc->schemaReady() ? $checklistSvc->listarPorTipo((string) ($proc['tipo'] ?? 'nova')) : [];
        $chavesPadrao = array_column(self::DOCUMENTOS_PADRAO, 'chave');
        foreach ($definicoes as $def) {
            $chave = (string) $def['codigo'];
            if ($chave === '' || in_array($chave, $chavesPadrao, true)) {
                continue;
            }
            $itens[$chave] = $this->itemChecklist($chave, (string) $def['rotulo'], !empty($def['obrigatorio']), $ultimoPorTipo[$chave] ?? null, $pendentesPorTipo[$chave] ?? null);
        }
        foreach ($ultimoPorTipo as $tipo => $doc) {
            if (!isset($itens[$tipo])) {
                $itens[$tipo] = $this->itemChecklist($tipo, $this->rotuloTipoDocumento($tipo), false, $doc, $pendentesPorTipo[$tipo] ?? null);
            }
        }
        $guarda = $this->lerGuarda($proc);
        $exigido = $this->documentoGuardaExigido($guarda);
        $chaveGuarda = self::CHAVE_DOCUMENTO_GUARDA;
        if ($exigido || isset($ultimoPorTipo[$chaveGuarda]) || isset($itens[$chaveGuarda])) {
            $itens[$chaveGuarda] = $this->itemChecklist(
                $chaveGuarda,
                $this->rotuloTipoDocumento($chaveGuarda),
                $exigido,
                $ultimoPorTipo[$chaveGuarda] ?? null,
                $pendentesPorTipo[$chaveGuarda] ?? null
            );
        }
        return array_values($itens);
    }

    public function responderPendencia(array $proc, int $pendenciaId, string $resposta): void
    {
        $this->exigirEdicao($proc);
        $resposta = trim($resposta);
        if ($resposta === '') {
            throw new \InvalidArgumentException('Escreva uma resposta para a pendência.');
        }
        if (!$this->pendencias->responder((int) $proc['id'], $pendenciaId, $resposta)) {
            throw new \InvalidArgumentException('Pendência não encontrada ou já resolvida.');
        }
    }

    /** Família conclui a ficha: valida obrigatórios e gera o contrato. */
    public function enviarParaAnalise(array $proc): void
    {
        $this->exigirEdicao($proc);
        $pid = (int) $proc['id'];
        $atual = $this->processos->findById($pid) ?? $proc;

        $faltando = $this->camposFaltandoFamilia($atual);
        if ($faltando !== []) {
            throw new \InvalidArgumentException('Complete a ficha antes de enviar. Faltando: ' . implode('; ', $faltando) . '.');
        }
        $this->validarGuardaParaEnvio($this->lerGuarda($atual));
        $this->validarCadastroParaEnvio($atual);
        $semArquivo = [];
        foreach ($this->checklistDocumentos($atual) as $item) {
            if ($item['obrigatorio'] && !$item['enviado']) {
                $semArquivo[] = $item['rotulo'];
            }
        }
        if ($semArquivo !== []) {
            throw new \InvalidArgumentException('Envie os documentos obrigatórios: ' . implode(', ', $semArquivo) . '.');
        }

        $this->processos->update($pid, ['ficha_enviada_em' => date('Y-m-d H:i:s')]);
        (new MatriculaEsteiraService($this->db))->gerarContrato($pid, null);
        $this->pendencias->responderAbertas($pid, 'Ficha concluída pela família. Contrato em preparação.');
    }

    /** Faltantes que dependem da família (turma e ano letivo são da secretaria). */
    public function camposFaltandoFamilia(array $proc): array
    {
        $todos = $this->processoService->camposFaltandoParaEfetivar($proc);
        return array_values(array_filter($todos, static fn (string $f): bool => !in_array($f, ['Ano letivo', 'Turma'], true)));
    }

    // ── Internos ────────────────────────────────────────────────────────────

    private function itemChecklist(string $chave, string $rotulo, bool $obrigatorio, ?array $doc, ?string $pendencia): array
    {
        return [
            'chave' => $chave,
            'rotulo' => $rotulo,
            'obrigatorio' => $obrigatorio,
            'situacao' => $pendencia !== null ? 'recusado' : ($doc ? 'enviado' : 'pendente'),
            'enviado' => $doc !== null,
            'documento_id' => $doc ? (int) $doc['id'] : null,
            'arquivo_nome' => $doc ? (string) $doc['nome_original'] : null,
            'enviado_em' => $doc['created_at'] ?? null,
            'observacao' => $pendencia,
        ];
    }

    private function rotuloTipoDocumento(string $tipo): string
    {
        $rotulos = [
            'rg' => 'RG', 'cpf' => 'CPF', 'comprovante_residencia' => 'Comprovante de residência',
            'historico' => 'Histórico escolar', 'certidao' => 'Certidão de nascimento',
            'declaracao_transferencia' => 'Declaração de transferência',
            'declaracao_escola' => 'Declaração da escola anterior',
            'carteira_vacinacao' => 'Carteira de vacinação',
            'documento_responsavel' => 'Documento do responsável (RG ou CIN)',
            'decisao_guarda' => 'Decisão, acordo ou termo de guarda',
            'outro' => 'Outro documento',
        ];
        return $rotulos[$tipo] ?? ucfirst(str_replace('_', ' ', $tipo));
    }

    /**
     * Guarda gravada, com os campos do POST por cima (reexibição após erro).
     *
     * @return array{tipo:string,responsavel_nome:string,responsavel_parentesco:string,outro_nome:string,outro_parentesco:string,outro_telefone:string,outro_email:string,tem_decisao:string,reside_com:string}
     */
    public function guardaDaTela(array $proc, array $reenvio = []): array
    {
        $guarda = $this->lerGuarda($proc);
        $mapa = [
            'tipo' => 'guarda_tipo',
            'responsavel_nome' => 'guarda_responsavel_nome',
            'responsavel_parentesco' => 'guarda_responsavel_parentesco',
            'outro_nome' => 'guarda_outro_nome',
            'outro_parentesco' => 'guarda_outro_parentesco',
            'outro_telefone' => 'guarda_outro_telefone',
            'outro_email' => 'guarda_outro_email',
            'tem_decisao' => 'guarda_tem_decisao',
            'reside_com' => 'guarda_reside_com',
        ];
        foreach ($mapa as $campo => $post) {
            if (array_key_exists($post, $reenvio) && is_scalar($reenvio[$post])) {
                $guarda[$campo] = trim((string) $reenvio[$post]);
            }
        }
        if (!isset($reenvio['guarda_tem_decisao']) && $reenvio !== []) {
            $guarda['tem_decisao'] = '0';
        }
        return $guarda;
    }

    /** @return list<array{rotulo:string,valor:string}> */
    public function linhasGuarda(array $proc): array
    {
        $guarda = $this->lerGuarda($proc);
        if ($guarda['tipo'] === '') {
            return [];
        }
        $linhas = [['rotulo' => 'Guarda do aluno', 'valor' => self::TIPOS_GUARDA[$guarda['tipo']]]];
        if (in_array($guarda['tipo'], ['unilateral', 'terceiro'], true) && $guarda['responsavel_nome'] !== '') {
            $linhas[] = ['rotulo' => 'Quem tem a guarda', 'valor' => $this->pessoaGuarda($guarda['responsavel_nome'], $guarda['responsavel_parentesco'])];
        }
        if ($guarda['tipo'] === 'compartilhada' && $guarda['outro_nome'] !== '') {
            $linhas[] = ['rotulo' => 'Outro responsável pela guarda', 'valor' => $this->pessoaGuarda($guarda['outro_nome'], $guarda['outro_parentesco'])];
            if ($guarda['outro_telefone'] !== '') {
                $linhas[] = ['rotulo' => 'Celular do outro responsável', 'valor' => $guarda['outro_telefone']];
            }
        }
        if ($guarda['tipo'] === 'compartilhada') {
            $reside = ['responsavel' => 'Com o responsável da ficha', 'outro' => 'Com o outro responsável', 'alternada' => 'Alternada'];
            if (isset($reside[$guarda['reside_com']])) {
                $linhas[] = ['rotulo' => 'Residência de referência', 'valor' => $reside[$guarda['reside_com']]];
            }
            $linhas[] = ['rotulo' => 'Decisão ou acordo de guarda', 'valor' => $guarda['tem_decisao'] === '1' ? 'Sim' : 'Não informado'];
        }
        return $linhas;
    }

    /** @return list<array{rotulo:string,valor:string}> */
    public function linhasSaude(array $proc): array
    {
        $saude = $this->lerSaude($proc);
        $rotulos = [
            'tipo_sanguineo' => 'Tipo sanguíneo',
            'plano_saude' => 'Plano de saúde',
            'alergias' => 'Alergias',
            'medicamentos_uso' => 'Medicamentos',
            'condicoes_cronicas' => 'Condições de saúde',
            'restricoes_alimentares' => 'Restrições alimentares',
            'contato_emergencia_nome' => 'Emergência',
        ];
        $linhas = [];
        foreach ($rotulos as $campo => $rotulo) {
            if (($saude[$campo] ?? '') === '') {
                continue;
            }
            $valor = $saude[$campo];
            if ($campo === 'plano_saude' && $saude['plano_saude_numero'] !== '') {
                $valor .= ' · ' . $saude['plano_saude_numero'];
            }
            if ($campo === 'contato_emergencia_nome') {
                $valor = trim($saude['contato_emergencia_nome'] . ' · ' . $saude['contato_emergencia_telefone']);
            }
            $linhas[] = ['rotulo' => $rotulo, 'valor' => $valor];
        }
        return $linhas;
    }

    public function documentoGuardaExigido(array $guarda): bool
    {
        $tipo = (string) ($guarda['tipo'] ?? '');
        if (in_array($tipo, ['unilateral', 'terceiro'], true)) {
            return true;
        }
        return $tipo === 'compartilhada' && (string) ($guarda['tem_decisao'] ?? '') === '1';
    }

    /** @return array{tipo:string,responsavel_nome:string,responsavel_parentesco:string,outro_nome:string,outro_parentesco:string,outro_telefone:string,outro_email:string,tem_decisao:string,reside_com:string} */
    private function lerGuarda(array $proc): array
    {
        $guarda = [
            'tipo' => '',
            'responsavel_nome' => '',
            'responsavel_parentesco' => '',
            'outro_nome' => '',
            'outro_parentesco' => '',
            'outro_telefone' => '',
            'outro_email' => '',
            'tem_decisao' => '0',
            'reside_com' => '',
        ];
        $raw = $proc['guarda_json'] ?? '';
        $dados = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
        if (!is_array($dados)) {
            return $guarda;
        }
        foreach ($guarda as $campo => $padrao) {
            if (isset($dados[$campo]) && is_scalar($dados[$campo])) {
                $guarda[$campo] = trim((string) $dados[$campo]);
            }
        }
        if (!isset(self::TIPOS_GUARDA[$guarda['tipo']])) {
            $guarda['tipo'] = '';
        }
        $guarda['tem_decisao'] = $guarda['tem_decisao'] === '1' ? '1' : '0';
        return $guarda;
    }

    /** @return array<string,string>|null null quando o formulário não trouxe a seção */
    private function normalizarGuarda(array $input): ?array
    {
        if (!array_key_exists('guarda_tipo', $input)) {
            return null;
        }
        $tipo = trim((string) $input['guarda_tipo']);
        if ($tipo !== '' && !isset(self::TIPOS_GUARDA[$tipo])) {
            throw new \InvalidArgumentException('Selecione a situação da guarda do aluno.');
        }
        $parentesco = static function (string $valor): string {
            return isset(self::PARENTESCOS_GUARDA[$valor]) ? $valor : '';
        };
        $email = trim((string) ($input['guarda_outro_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('E-mail do outro responsável pela guarda é inválido.');
        }
        $reside = trim((string) ($input['guarda_reside_com'] ?? ''));
        if (!in_array($reside, ['', 'responsavel', 'outro', 'alternada'], true)) {
            $reside = '';
        }
        return [
            'tipo' => $tipo,
            'responsavel_nome' => mb_substr(trim((string) ($input['guarda_responsavel_nome'] ?? '')), 0, 150),
            'responsavel_parentesco' => $parentesco(trim((string) ($input['guarda_responsavel_parentesco'] ?? ''))),
            'outro_nome' => mb_substr(trim((string) ($input['guarda_outro_nome'] ?? '')), 0, 150),
            'outro_parentesco' => $parentesco(trim((string) ($input['guarda_outro_parentesco'] ?? ''))),
            'outro_telefone' => mb_substr(trim((string) ($input['guarda_outro_telefone'] ?? '')), 0, 20),
            'outro_email' => mb_substr($email, 0, 150),
            'tem_decisao' => !empty($input['guarda_tem_decisao']) ? '1' : '0',
            'reside_com' => $tipo === 'compartilhada' ? $reside : '',
        ];
    }

    /** @param array<string,string> $guarda */
    private function validarGuardaParaEnvio(array $guarda): void
    {
        $tipo = $guarda['tipo'] ?? '';
        if (!isset(self::TIPOS_GUARDA[$tipo])) {
            throw new \InvalidArgumentException('Informe quem fica com a guarda do aluno.');
        }
        if (in_array($tipo, ['unilateral', 'terceiro'], true) && ($guarda['responsavel_nome'] ?? '') === '') {
            throw new \InvalidArgumentException('Informe o nome de quem tem a guarda do aluno.');
        }
        if ($tipo === 'compartilhada') {
            if (($guarda['outro_nome'] ?? '') === '' || ($guarda['outro_telefone'] ?? '') === '') {
                throw new \InvalidArgumentException('Na guarda compartilhada, informe nome e celular do outro responsável.');
            }
        }
    }

    /**
     * Mãe, pai e responsáveis extras do passo “Família” (endereço opcional).
     *
     * @param array<string,mixed> $input
     * @return list<array<string,mixed>>
     */
    private function familiaresDoPost(array $input): array
    {
        $lista = [];
        foreach (
            [
                ['prefixo' => 'mae', 'vinculo' => 'mae', 'nome' => (string) ($input['aluno_nome_mae'] ?? '')],
                ['prefixo' => 'pai', 'vinculo' => 'pai', 'nome' => (string) ($input['aluno_nome_pai'] ?? '')],
            ] as $item
        ) {
            $nome = mb_substr(trim($item['nome']), 0, 150);
            if ($nome === '') {
                continue;
            }
            $lista[] = $this->montarFamiliar(
                $nome,
                $item['vinculo'],
                (string) ($input[$item['prefixo'] . '_telefone'] ?? ''),
                (string) ($input[$item['prefixo'] . '_email'] ?? ''),
                $input,
                $item['prefixo']
            );
        }

        $extras = $input['familiares'] ?? [];
        if (is_array($extras)) {
            foreach ($extras as $extra) {
                if (!is_array($extra)) {
                    continue;
                }
                $nome = mb_substr(trim((string) ($extra['nome'] ?? '')), 0, 150);
                if ($nome === '') {
                    continue;
                }
                $vinculo = trim((string) ($extra['parentesco'] ?? $extra['tipo_vinculo'] ?? 'outro'));
                if (!isset(self::PARENTESCOS_GUARDA[$vinculo])) {
                    $vinculo = 'outro';
                }
                $lista[] = $this->montarFamiliar(
                    $nome,
                    $vinculo,
                    (string) ($extra['telefone'] ?? ''),
                    (string) ($extra['email'] ?? ''),
                    $extra,
                    ''
                );
            }
        }
        return $lista;
    }

    /**
     * @param array<string,mixed> $fonte
     * @return array<string,mixed>
     */
    private function montarFamiliar(string $nome, string $vinculo, string $telefone, string $email, array $fonte, string $prefixo): array
    {
        $chave = static function (string $campo) use ($prefixo, $fonte): string {
            if ($prefixo !== '') {
                return trim((string) ($fonte[$prefixo . '_' . $campo] ?? ''));
            }
            return trim((string) ($fonte[$campo] ?? ''));
        };
        $logradouro = $chave($prefixo !== '' ? 'endereco_rua' : 'endereco');
        if ($prefixo !== '' && $logradouro === '') {
            $logradouro = $chave('endereco');
        }
        $endParts = [
            'aluno_endereco' => $logradouro,
            'aluno_end_numero' => $chave('end_numero'),
            'aluno_end_complemento' => $chave('end_complemento'),
            'aluno_end_bairro' => $chave('end_bairro'),
            'aluno_end_cidade' => $chave('end_cidade'),
            'aluno_end_uf' => strtoupper($chave('end_uf')),
            'aluno_end_cep' => $chave('end_cep'),
        ];
        $montado = $this->processoService->montarEnderecoAluno($endParts);
        if ($logradouro === '' && $montado !== '') {
            $logradouro = $montado;
        }
        $email = trim($email);
        return [
            'nome' => $nome,
            'telefone' => mb_substr(trim($telefone), 0, 20) ?: null,
            'email' => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_substr($email, 0, 150) : null,
            'tipo_vinculo' => $vinculo,
            'endereco' => $logradouro !== '' ? $logradouro : ($montado !== '' ? $montado : null),
            'end_cep' => $endParts['aluno_end_cep'] !== '' ? preg_replace('/\D+/', '', $endParts['aluno_end_cep']) : null,
            'end_numero' => $endParts['aluno_end_numero'] !== '' ? $endParts['aluno_end_numero'] : null,
            'end_complemento' => $endParts['aluno_end_complemento'] !== '' ? $endParts['aluno_end_complemento'] : null,
            'end_bairro' => $endParts['aluno_end_bairro'] !== '' ? $endParts['aluno_end_bairro'] : null,
            'end_cidade' => $endParts['aluno_end_cidade'] !== '' ? $endParts['aluno_end_cidade'] : null,
            'end_uf' => $endParts['aluno_end_uf'] !== '' ? substr($endParts['aluno_end_uf'], 0, 2) : null,
            'is_financeiro' => 0,
            'is_pedagogico' => 1,
            'percentual' => null,
        ];
    }

    /**
     * Endereço estruturado do responsável financeiro (para o formulário).
     *
     * @return array{rua:string,numero:string,complemento:string,bairro:string,cidade:string,uf:string,cep:string}
     */
    public function enderecoResponsavelDaTela(array $proc, array $reenvio = []): array
    {
        $vazio = ['rua' => '', 'numero' => '', 'complemento' => '', 'bairro' => '', 'cidade' => '', 'uf' => '', 'cep' => ''];
        $lista = $this->processos->listarResponsaveis((int) ($proc['id'] ?? 0));
        $base = $lista[0] ?? null;
        if (is_array($base)) {
            $vazio = [
                'rua' => (string) ($base['endereco'] ?? ''),
                'numero' => (string) ($base['end_numero'] ?? ''),
                'complemento' => (string) ($base['end_complemento'] ?? ''),
                'bairro' => (string) ($base['end_bairro'] ?? ''),
                'cidade' => (string) ($base['end_cidade'] ?? ''),
                'uf' => (string) ($base['end_uf'] ?? ''),
                'cep' => (string) ($base['end_cep'] ?? ''),
            ];
            // Se só há texto legado em endereco e não há CEP, deixa a rua com o texto.
            if ($vazio['cep'] === '' && $vazio['numero'] === '' && trim((string) ($proc['resp_endereco'] ?? '')) !== '' && $vazio['rua'] === '') {
                $vazio['rua'] = (string) $proc['resp_endereco'];
            }
        } elseif (trim((string) ($proc['resp_endereco'] ?? '')) !== '') {
            $vazio['rua'] = (string) $proc['resp_endereco'];
        }
        if ($reenvio === []) {
            return $vazio;
        }
        $mapa = [
            'rua' => 'resp_endereco_rua',
            'numero' => 'resp_end_numero',
            'complemento' => 'resp_end_complemento',
            'bairro' => 'resp_end_bairro',
            'cidade' => 'resp_end_cidade',
            'uf' => 'resp_end_uf',
            'cep' => 'resp_end_cep',
        ];
        foreach ($mapa as $campo => $post) {
            if (array_key_exists($post, $reenvio) && is_scalar($reenvio[$post])) {
                $vazio[$campo] = trim((string) $reenvio[$post]);
            }
        }
        return $vazio;
    }

    /**
     * @return list<array<string,string>>
     */
    public function familiaresDaTela(array $proc, array $reenvio = []): array
    {
        $mae = [
            'nome' => (string) ($proc['aluno_nome_mae'] ?? ''),
            'telefone' => '',
            'email' => '',
            'endereco_rua' => '',
            'end_numero' => '',
            'end_complemento' => '',
            'end_bairro' => '',
            'end_cidade' => '',
            'end_uf' => '',
            'end_cep' => '',
        ];
        $pai = $mae;
        $pai['nome'] = (string) ($proc['aluno_nome_pai'] ?? '');
        $extras = [];

        $respNome = mb_strtolower(trim((string) ($proc['resp_nome'] ?? '')));
        foreach ($this->processos->listarResponsaveis((int) ($proc['id'] ?? 0)) as $i => $row) {
            if ($i === 0 || !empty($row['is_financeiro'])) {
                continue;
            }
            $vinculo = mb_strtolower(trim((string) ($row['tipo_vinculo'] ?? '')));
            $bloco = [
                'nome' => (string) ($row['nome'] ?? ''),
                'telefone' => (string) ($row['telefone'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'endereco_rua' => (string) ($row['endereco'] ?? ''),
                'end_numero' => (string) ($row['end_numero'] ?? ''),
                'end_complemento' => (string) ($row['end_complemento'] ?? ''),
                'end_bairro' => (string) ($row['end_bairro'] ?? ''),
                'end_cidade' => (string) ($row['end_cidade'] ?? ''),
                'end_uf' => (string) ($row['end_uf'] ?? ''),
                'end_cep' => (string) ($row['end_cep'] ?? ''),
                'parentesco' => $vinculo,
            ];
            if ($vinculo === 'mae' && $mae['telefone'] === '' && $mae['end_cep'] === '') {
                $mae = array_merge($mae, $bloco);
                $mae['nome'] = $mae['nome'] !== '' ? $mae['nome'] : (string) ($proc['aluno_nome_mae'] ?? '');
                continue;
            }
            if ($vinculo === 'pai' && $pai['telefone'] === '' && $pai['end_cep'] === '') {
                $pai = array_merge($pai, $bloco);
                $pai['nome'] = $pai['nome'] !== '' ? $pai['nome'] : (string) ($proc['aluno_nome_pai'] ?? '');
                continue;
            }
            if (mb_strtolower($bloco['nome']) === $respNome) {
                continue;
            }
            $extras[] = $bloco;
        }

        if ($reenvio !== []) {
            foreach (['nome' => 'aluno_nome_mae', 'telefone' => 'mae_telefone', 'email' => 'mae_email', 'endereco_rua' => 'mae_endereco_rua', 'end_numero' => 'mae_end_numero', 'end_complemento' => 'mae_end_complemento', 'end_bairro' => 'mae_end_bairro', 'end_cidade' => 'mae_end_cidade', 'end_uf' => 'mae_end_uf', 'end_cep' => 'mae_end_cep'] as $campo => $post) {
                if (array_key_exists($post, $reenvio) && is_scalar($reenvio[$post])) {
                    $mae[$campo] = trim((string) $reenvio[$post]);
                }
            }
            foreach (['nome' => 'aluno_nome_pai', 'telefone' => 'pai_telefone', 'email' => 'pai_email', 'endereco_rua' => 'pai_endereco_rua', 'end_numero' => 'pai_end_numero', 'end_complemento' => 'pai_end_complemento', 'end_bairro' => 'pai_end_bairro', 'end_cidade' => 'pai_end_cidade', 'end_uf' => 'pai_end_uf', 'end_cep' => 'pai_end_cep'] as $campo => $post) {
                if (array_key_exists($post, $reenvio) && is_scalar($reenvio[$post])) {
                    $pai[$campo] = trim((string) $reenvio[$post]);
                }
            }
            if (isset($reenvio['familiares']) && is_array($reenvio['familiares'])) {
                $extras = [];
                foreach ($reenvio['familiares'] as $extra) {
                    if (!is_array($extra)) {
                        continue;
                    }
                    $extras[] = [
                        'nome' => trim((string) ($extra['nome'] ?? '')),
                        'telefone' => trim((string) ($extra['telefone'] ?? '')),
                        'email' => trim((string) ($extra['email'] ?? '')),
                        'endereco_rua' => trim((string) ($extra['endereco'] ?? $extra['endereco_rua'] ?? '')),
                        'end_numero' => trim((string) ($extra['end_numero'] ?? '')),
                        'end_complemento' => trim((string) ($extra['end_complemento'] ?? '')),
                        'end_bairro' => trim((string) ($extra['end_bairro'] ?? '')),
                        'end_cidade' => trim((string) ($extra['end_cidade'] ?? '')),
                        'end_uf' => trim((string) ($extra['end_uf'] ?? '')),
                        'end_cep' => trim((string) ($extra['end_cep'] ?? '')),
                        'parentesco' => trim((string) ($extra['parentesco'] ?? '')),
                    ];
                }
            }
        }

        return ['mae' => $mae, 'pai' => $pai, 'extras' => $extras];
    }

    /** @param array<string,mixed> $input */
    private function paganteExtraDoPost(array $input): ?array
    {
        if (empty($input['outro_pagante'])) {
            return null;
        }
        $nome = mb_substr(trim((string) ($input['outro_pagante_nome'] ?? '')), 0, 150);
        if ($nome === '') {
            throw new \InvalidArgumentException('Informe o nome do outro responsável pelo pagamento.');
        }
        $cpf = preg_replace('/\D+/', '', (string) ($input['outro_pagante_cpf'] ?? '')) ?? '';
        if ($cpf !== '' && strlen($cpf) !== 11) {
            throw new \InvalidArgumentException('CPF do outro pagante deve ter 11 dígitos.');
        }
        $email = trim((string) ($input['outro_pagante_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('E-mail do outro pagante é inválido.');
        }
        return [
            'nome' => $nome,
            'documento' => $cpf !== '' ? $cpf : null,
            'cpf' => $cpf !== '' ? $cpf : null,
            'email' => $email !== '' ? mb_substr($email, 0, 150) : null,
            'telefone' => mb_substr(trim((string) ($input['outro_pagante_telefone'] ?? '')), 0, 20) ?: null,
            'tipo_vinculo' => isset(self::PARENTESCOS_GUARDA[(string) ($input['outro_pagante_parentesco'] ?? '')])
                ? (string) $input['outro_pagante_parentesco']
                : 'outro',
            'is_financeiro' => 1,
            'is_pedagogico' => 0,
            'percentual' => null,
        ];
    }

    /** @return array{ativo:bool,nome:string,cpf:string,telefone:string,email:string,parentesco:string} */
    public function outroPaganteDaTela(array $proc, array $reenvio = []): array
    {
        $atual = ['ativo' => false, 'nome' => '', 'cpf' => '', 'telefone' => '', 'email' => '', 'parentesco' => ''];
        $lista = $this->processos->listarResponsaveis((int) ($proc['id'] ?? 0));
        $respNome = mb_strtolower(trim((string) ($proc['resp_nome'] ?? '')));
        foreach ($lista as $i => $row) {
            if ($i === 0) {
                continue;
            }
            $nome = trim((string) ($row['nome'] ?? ''));
            if ($nome === '' || mb_strtolower($nome) === $respNome) {
                continue;
            }
            if (empty($row['is_financeiro'])) {
                continue;
            }
            $atual = [
                'ativo' => true,
                'nome' => $nome,
                'cpf' => (string) ($row['documento'] ?? ''),
                'telefone' => (string) ($row['telefone'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'parentesco' => (string) ($row['tipo_vinculo'] ?? ''),
            ];
            break;
        }
        if ($reenvio === []) {
            return $atual;
        }
        $atual['ativo'] = !empty($reenvio['outro_pagante']);
        foreach (['nome', 'cpf', 'telefone', 'email', 'parentesco'] as $campo) {
            $post = 'outro_pagante_' . $campo;
            if (array_key_exists($post, $reenvio) && is_scalar($reenvio[$post])) {
                $atual[$campo] = trim((string) $reenvio[$post]);
            }
        }
        return $atual;
    }

    /** @return array<string,string> */
    public function saudeDaTela(array $proc, array $reenvio = []): array
    {
        $saude = $this->lerSaude($proc);
        if ($reenvio === []) {
            return $saude;
        }
        foreach ($saude as $campo => $valor) {
            if (array_key_exists($campo, $reenvio) && is_scalar($reenvio[$campo])) {
                $saude[$campo] = trim((string) $reenvio[$campo]);
            }
        }
        return $saude;
    }

    /** @param array<string,mixed> $proc */
    private function validarCadastroParaEnvio(array $proc): void
    {
        if (trim((string) ($proc['aluno_nome_mae'] ?? '')) === '' || trim((string) ($proc['aluno_nome_pai'] ?? '')) === '') {
            throw new \InvalidArgumentException('Informe o nome da mãe e o nome do pai.');
        }
        $saude = $this->lerSaude($proc);
        if ($saude['contato_emergencia_nome'] === '' || $saude['contato_emergencia_telefone'] === '') {
            throw new \InvalidArgumentException('Informe um contato de emergência, com nome e telefone.');
        }
    }

    /** @return array<string,string> */
    private function lerSaude(array $proc): array
    {
        $saude = [
            'tipo_sanguineo' => '',
            'plano_saude' => '',
            'plano_saude_numero' => '',
            'hospital_referencia' => '',
            'alergias' => '',
            'medicamentos_uso' => '',
            'condicoes_cronicas' => '',
            'restricoes_alimentares' => '',
            'contato_emergencia_nome' => '',
            'contato_emergencia_telefone' => '',
            'contato_emergencia_parentesco' => '',
        ];
        $raw = $proc['saude_json'] ?? '';
        $dados = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
        if (!is_array($dados)) {
            return $saude;
        }
        foreach ($saude as $campo => $padrao) {
            if (isset($dados[$campo]) && is_scalar($dados[$campo])) {
                $saude[$campo] = trim((string) $dados[$campo]);
            }
        }
        $tipos = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
        if (!in_array($saude['tipo_sanguineo'], $tipos, true)) {
            $saude['tipo_sanguineo'] = '';
        }
        return $saude;
    }

    /** @param array<string,mixed> $input @return array<string,string>|null */
    private function normalizarSaude(array $input): ?array
    {
        if (!array_key_exists('contato_emergencia_nome', $input) && !array_key_exists('alergias', $input)) {
            return null;
        }
        $saude = $this->lerSaude(['saude_json' => null]);
        foreach ($saude as $campo => $valor) {
            if (array_key_exists($campo, $input) && is_scalar($input[$campo])) {
                $saude[$campo] = mb_substr(trim((string) $input[$campo]), 0, $campo === 'tipo_sanguineo' ? 5 : 500);
            }
        }
        return $saude;
    }

    private function pessoaGuarda(string $nome, string $parentesco): string
    {
        $rotulo = self::PARENTESCOS_GUARDA[$parentesco] ?? '';
        return $rotulo !== '' ? $nome . ' (' . $rotulo . ')' : $nome;
    }

    private function garantirToken(array $proc): string
    {
        $token = (string) ($proc['token_familia'] ?? '');
        $expira = !empty($proc['token_familia_expira_em']) ? strtotime((string) $proc['token_familia_expira_em']) : 0;
        $novaExpiracao = date('Y-m-d H:i:s', strtotime('+' . self::TOKEN_VALIDADE_DIAS . ' days'));
        if ($token === '' || $expira < time()) {
            $token = bin2hex(random_bytes(32));
        }
        $this->processos->update((int) $proc['id'], [
            'token_familia' => $token,
            'token_familia_expira_em' => $novaExpiracao,
        ]);
        return $token;
    }

    private function exigirEdicao(array $proc): void
    {
        if (!$this->podeEditarFicha($proc)) {
            throw new \InvalidArgumentException('A ficha não está aberta para edição nesta etapa.');
        }
    }

    /** Só o que a família precisa ver; sem tokens nem caminhos internos. */
    private function dadosPublicosDoProcesso(array $proc): array
    {
        $out = ['id' => (int) $proc['id'], 'resp_nome' => $proc['resp_nome'] ?? '', 'resp_email' => $proc['resp_email'] ?? ''];
        foreach (self::CAMPOS_FICHA as $campo) {
            $out[$campo] = $proc[$campo] ?? null;
        }
        $out['turma_nome'] = $proc['turma_nome'] ?? null;
        $out['turma_serie'] = $proc['turma_serie'] ?? null;
        $out['ano_letivo_nome'] = $proc['ano_letivo_nome'] ?? null;
        return $out;
    }

    private function carregar(int $id): array
    {
        $proc = $this->processos->findById($id);
        if (!$proc) {
            throw new \InvalidArgumentException('Processo não encontrado.');
        }
        return $proc;
    }

    public function linkPortal(string $token): string
    {
        return MatriculaEsteiraEmailService::baseUrl() . '/matricula/f/' . $token;
    }
}

if (!class_exists('MatriculaFichaFamiliaService', false) && class_exists(__NAMESPACE__ . '\\MatriculaFichaFamiliaService', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaFichaFamiliaService', 'MatriculaFichaFamiliaService');
}
