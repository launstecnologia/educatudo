<?php

namespace App\Modulos\Matricula\Services;

use App\Core\Database;
use App\Modulos\Matricula\Models\MatriculaAprovacao;
use App\Modulos\Matricula\Models\MatriculaAssinatura;
use App\Modulos\Matricula\Models\MatriculaInteracao;
use App\Modulos\Matricula\Models\MatriculaPendencia;

/**
 * Monta as variáveis das telas da esteira (admin, portal da família e assinatura) no formato que cada view espera.
 * Não muda estado: só lê e formata.
 */
class MatriculaEsteiraTelasService
{
    private const BASE_ADMIN = '/admin/matricula/esteira';

    private const ROTULOS_FICHA = [
        'aluno_nome' => 'Nome do aluno', 'aluno_data_nasc' => 'Nascimento', 'aluno_genero' => 'Gênero',
        'aluno_cpf' => 'CPF do aluno', 'aluno_rg' => 'RG do aluno', 'aluno_nome_mae' => 'Nome da mãe',
        'aluno_nome_pai' => 'Nome do pai', 'aluno_end_cep' => 'CEP', 'aluno_endereco' => 'Endereço',
        'aluno_end_numero' => 'Número', 'aluno_end_complemento' => 'Complemento', 'aluno_end_bairro' => 'Bairro',
        'aluno_end_cidade' => 'Cidade', 'aluno_end_uf' => 'UF', 'aluno_escola_anterior' => 'Escola anterior',
        'resp_nome' => 'Responsável', 'resp_cpf' => 'CPF do responsável', 'resp_parentesco' => 'Parentesco',
        'resp_email' => 'E-mail do responsável', 'resp_telefone' => 'Celular do responsável',
    ];

    private $db;
    private MatriculaEsteiraService $esteira;
    private MatriculaFichaFamiliaService $ficha;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->esteira = new MatriculaEsteiraService($this->db);
        $this->ficha = new MatriculaFichaFamiliaService($this->db);
    }

    // ── Admin ───────────────────────────────────────────────────────────────

    /** Filtros aceitos pelo quadro e pelo GET de cards. */
    public static function filtrosDaRequisicao(array $get): array
    {
        return [
            'q' => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'campanha_id' => max(0, (int) ($get['campanha_id'] ?? 0)),
            'turma_id' => max(0, (int) ($get['turma_id'] ?? 0)),
            'ano_letivo_id' => max(0, (int) ($get['ano_letivo_id'] ?? 0)),
            'responsavel_usuario_id' => max(0, (int) ($get['responsavel_usuario_id'] ?? 0)),
            'atrasados' => !empty($get['atrasados']) ? 1 : 0,
            'encerrados' => !empty($get['encerrados']) ? 1 : 0,
        ];
    }

    public function kanban(array $filtros): array
    {
        $qs = http_build_query(array_filter(
            array_diff_key($filtros, ['encerrados' => true]),
            static fn ($v) => $v !== '' && $v !== 0 && $v !== null
        ));
        $base = MatriculaEsteiraEmailService::baseUrl() . self::BASE_ADMIN;
        $dados = [
            'filtros' => $filtros,
            'campanhas' => $this->campanhas(),
            'turmas' => $this->turmas(),
            'cursos' => $this->cursosComSeriesETurmas(),
            'anos_letivos' => $this->esteira->getProcessoService()->getAnosLetivos(),
            'planos_financeiros' => $this->planosComResumo(),
            'descontos' => $this->esteira->getProcessoService()->listarRegrasDesconto(),
            'aprovacoes_pendentes' => count((new MatriculaAprovacao($this->db))->listar('pendente')),
            'url_cards' => $base . '/cards' . ($qs !== '' ? '?' . $qs : ''),
            'url_mover' => $base . '/{id}/mover',
            'url_nova_visita' => $base . '/visita/nova',
            'url_visita_dados' => $base . '/{id}/visita/dados',
            'url_visita_atualizar' => $base . '/{id}/visita',
            'url_resumo' => $base . '/{id}/resumo',
            'url_aprovacoes' => $base . '/aprovacoes',
            'url_lista' => MatriculaEsteiraEmailService::baseUrl() . '/admin/matricula',
        ];
        if (!empty($filtros['encerrados'])) {
            $dados['encerrados'] = $this->esteira->listarCardsKanban($filtros, true)['cards'];
        }
        return $dados;
    }

    public function visitaForm(array $dados = [], array $erros = []): array
    {
        $base = MatriculaEsteiraEmailService::baseUrl() . self::BASE_ADMIN;
        return [
            'dados' => $dados,
            'erros' => $erros,
            'turmas' => $this->turmas(),
            'campanhas' => $this->campanhas(),
            'url_salvar' => $base . '/visita',
            'url_voltar' => $base,
        ];
    }

    public function aprovacoes(): array
    {
        $model = new MatriculaAprovacao($this->db);
        $pendentes = [];
        foreach ($model->listar('pendente') as $a) {
            $pendentes[] = [
                'id' => (int) $a['processo_id'],
                'aprovacao_id' => (int) $a['id'],
                'aluno_nome' => (string) ($a['aluno_nome'] ?? ''),
                'resp_nome' => (string) ($a['resp_nome'] ?? ''),
                'serie_turma' => $this->serieTurma($a['turma_serie'] ?? null, $a['turma_nome'] ?? null),
                'desconto_descricao' => MatriculaAprovacaoService::MOTIVOS[$a['motivo']] ?? (string) $a['motivo'],
                'justificativa' => $a['descricao'] ?? null,
                'solicitado_por' => $a['solicitado_por_nome'] ?? null,
                'solicitado_em' => $a['created_at'] ?? null,
                'url' => MatriculaEsteiraEmailService::baseUrl() . '/admin/matricula/' . (int) $a['processo_id'],
            ];
        }
        $decididos = [];
        foreach ($model->listarDecididas(20) as $a) {
            $decididos[] = [
                'aluno_nome' => (string) ($a['aluno_nome'] ?? ''),
                'desconto_descricao' => MatriculaAprovacaoService::MOTIVOS[$a['motivo']] ?? (string) $a['motivo'],
                'decisao' => $a['status'] === 'aprovada' ? 'aprovado' : 'recusado',
                'decidido_por' => $a['decidido_por_nome'] ?? null,
                'decidido_em' => $a['decidido_em'] ?? null,
            ];
        }
        return ['pendentes' => $pendentes, 'decididos' => $decididos];
    }

    public function analise(int $id): array
    {
        $proc = $this->esteira->obterProcesso($id);
        $base = MatriculaEsteiraEmailService::baseUrl() . self::BASE_ADMIN . '/' . $id;

        $checklist = [];
        foreach ($this->ficha->checklistDocumentos($proc) as $item) {
            $checklist[] = $item + [
                'arquivo_url' => $item['documento_id'] ? $base . '/documentos/' . $item['documento_id'] : null,
            ];
        }

        $resumo = [];
        foreach (self::ROTULOS_FICHA as $campo => $rotulo) {
            $resumo[] = ['rotulo' => $rotulo, 'valor' => $this->valorFicha($campo, $proc[$campo] ?? null)];
        }
        foreach ($this->ficha->linhasGuarda($proc) as $linha) {
            $resumo[] = $linha;
        }
        foreach ($this->ficha->linhasSaude($proc) as $linha) {
            $resumo[] = $linha;
        }

        $pendencias = array_map(static fn (array $p): array => [
            'descricao' => (string) $p['descricao'] . (!empty($p['resposta_familia']) ? "\nResposta da família: " . $p['resposta_familia'] : ''),
            'criado_em' => $p['created_at'] ?? null,
            'resolvido_em' => $p['resolvida_em'] ?? null,
        ], (new MatriculaPendencia($this->db))->listarDoProcesso($id));

        return [
            'processo' => [
                'id' => (int) $proc['id'],
                'aluno_nome' => (string) ($proc['aluno_nome'] ?? ''),
                'resp_nome' => (string) ($proc['resp_nome'] ?? ''),
                'resp_email' => (string) ($proc['resp_email'] ?? ''),
                'serie_turma' => $this->serieTurma($proc['turma_serie'] ?? null, $proc['turma_nome'] ?? null),
                'status' => (string) $proc['status'],
            ],
            'checklist' => $checklist,
            'resumo_ficha' => $resumo,
            'pendencias' => $pendencias,
        ];
    }

    /** Variáveis do bloco da esteira incluído em admin/show.php. */
    public function blocoProcesso(array $enrollment): array
    {
        $id = (int) $enrollment['id'];
        $card = $this->esteira->cardDoProcesso($enrollment);

        $interacoes = array_map(static fn (array $i): array => [
            'tipo' => (string) $i['tipo'],
            'descricao' => (string) $i['texto'],
            'autor' => $i['usuario_nome'] ?? null,
            'criado_em' => $i['created_at'] ?? null,
        ], (new MatriculaInteracao($this->db))->listarDoProcesso($id, 50));

        $assinaturas = array_map(static fn (array $a): array => [
            'documento' => $a['tipo'] === MatriculaAssinaturaService::TIPO_TERMO ? 'termo' : 'contrato',
            'assinante_nome' => $a['assinante_nome'] ?? $a['signatario_nome'] ?? null,
            'assinante_email' => $a['signatario_email'] ?? null,
            'status' => $a['status'] === 'cancelado' ? 'expirado' : (string) $a['status'],
            'assinado_em' => $a['assinado_em'] ?? null,
            'ip' => $a['assinante_ip'] ?? null,
        ], (new MatriculaAssinatura($this->db))->listarDoProcesso($id));

        $token = (string) ($enrollment['token_familia'] ?? '');
        $tokenValido = $token !== '' && (empty($enrollment['token_familia_expira_em'])
            || strtotime((string) $enrollment['token_familia_expira_em']) > time());

        $reservaTela = $this->dadosReservaParaTela($enrollment, true);

        return [
            'esteira' => [
                'status' => (string) $enrollment['status'],
                'proximo_passo' => $card['proximo_passo'],
                'sla_texto' => $card['sla_texto'],
                'sla_atrasado' => $card['sla_atrasado'],
                'link_familia' => $tokenValido ? $this->ficha->linkPortal($token) : null,
                'reserva_expira_em' => $enrollment['reserva_ate'] ?? null,
                'entrada' => $reservaTela['entrada'],
                'link_assinatura_termo' => $reservaTela['link_assinatura_termo'],
                'whatsapp_url' => $reservaTela['whatsapp_url'],
            ],
            'interacoes' => $interacoes,
            'assinaturas' => $assinaturas,
        ];
    }

    /**
     * Resumo leve do processo para o offcanvas do Kanban (PIX + termo + WhatsApp).
     *
     * @return array<string,mixed>
     */
    public function resumoOffcanvas(int $id): array
    {
        $proc = $this->esteira->obterProcesso($id);
        $card = $this->esteira->cardDoProcesso($proc);
        $status = (string) ($proc['status'] ?? '');
        $reservaTela = $this->dadosReservaParaTela($proc, false);

        return [
            'id' => (int) $proc['id'],
            'aluno_nome' => (string) ($proc['aluno_nome'] ?? ''),
            'serie_turma' => $this->serieTurma($proc['turma_serie'] ?? null, $proc['turma_nome'] ?? null),
            'resp_nome' => (string) ($proc['resp_nome'] ?? ''),
            'resp_telefone' => (string) ($proc['resp_telefone'] ?? ''),
            'status' => $status,
            'coluna' => MatriculaEsteiraEstados::colunaDoStatus($status),
            'proximo_passo' => $card['proximo_passo'] ?? null,
            'url' => (string) ($card['url'] ?? (MatriculaEsteiraEmailService::baseUrl() . '/admin/matricula/' . (int) $proc['id'])),
            'entrada' => $reservaTela['entrada'],
            'link_assinatura_termo' => $reservaTela['link_assinatura_termo'],
            'whatsapp_url' => $reservaTela['whatsapp_url'],
            'linha_tempo' => $this->linhaDoTempo($proc, $reservaTela['entrada']),
            'documentos' => array_map(static fn (array $item): array => [
                'rotulo' => (string) ($item['rotulo'] ?? ''),
                'enviado' => !empty($item['enviado']),
                'obrigatorio' => !empty($item['obrigatorio']),
                'quando' => self::formatarQuando($item['enviado_em'] ?? null),
            ], $this->ficha->checklistDocumentos($proc)),
        ];
    }

    /**
     * Entrada PIX + link do termo + WhatsApp para ficha/offcanvas.
     *
     * @return array{entrada:?array,link_assinatura_termo:?string,whatsapp_url:?string}
     */
    private function dadosReservaParaTela(array $enrollment, bool $consumirFlashWhatsapp = false): array
    {
        $id = (int) ($enrollment['id'] ?? 0);
        $reserva = new MatriculaReservaService($this->db);
        $entrada = $reserva->dadosEntradaParaTela($enrollment);

        $linkAssinatura = null;
        $whatsappUrl = null;
        if (in_array((string) ($enrollment['status'] ?? ''), [
            MatriculaEsteiraEstados::VISITA_REGISTRADA,
            MatriculaEsteiraEstados::TERMO_ENVIADO,
            MatriculaEsteiraEstados::VAGA_RESERVADA,
        ], true)) {
            $pendente = (new MatriculaAssinatura($this->db))->pendenteDoProcesso($id, MatriculaAssinaturaService::TIPO_TERMO);
            if ($pendente && !empty($pendente['token'])) {
                $linkAssinatura = MatriculaEsteiraEmailService::baseUrl() . '/matricula/assinar/' . $pendente['token'];
                $whatsappUrl = $reserva->linkWhatsAppReserva(
                    $enrollment,
                    $linkAssinatura,
                    $reserva->extrairEntrada($enrollment)
                );
            }
        }
        if (
            $consumirFlashWhatsapp
            && !empty($_SESSION['esteira_whatsapp_url'])
            && (int) ($_SESSION['esteira_whatsapp_processo_id'] ?? 0) === $id
        ) {
            $whatsappUrl = (string) $_SESSION['esteira_whatsapp_url'];
            unset($_SESSION['esteira_whatsapp_url'], $_SESSION['esteira_whatsapp_processo_id']);
        }

        return [
            'entrada' => $entrada,
            'link_assinatura_termo' => $linkAssinatura,
            'whatsapp_url' => $whatsappUrl,
        ];
    }

    // ── Portal da família ───────────────────────────────────────────────────

    public function portalFamilia(array $proc, array $escola): array
    {
        $pid = (int) $proc['id'];
        $status = (string) $proc['status'];
        $token = (string) ($proc['token_familia'] ?? '');
        $base = MatriculaEsteiraEmailService::baseUrl();
        $assinaturas = new MatriculaAssinatura($this->db);

        $links = [];
        if ($this->ficha->podeEditarFicha($proc)) {
            $links['ficha'] = $base . '/matricula/f/' . $token . '/ficha';
        }
        if ($status === MatriculaEsteiraEstados::TERMO_ENVIADO
            && ($a = $assinaturas->pendenteDoProcesso($pid, MatriculaAssinaturaService::TIPO_TERMO))) {
            $links['assinar_termo'] = $base . '/matricula/assinar/' . $a['token'];
        }
        if ($status === MatriculaEsteiraEstados::CONTRATO_ENVIADO
            && ($a = $assinaturas->pendenteDoProcesso($pid, MatriculaAssinaturaService::TIPO_CONTRATO))) {
            $links['assinar_contrato'] = $base . '/matricula/assinar/' . $a['token'];
        }
        $ultimoContrato = $assinaturas->ultimaDoProcesso($pid, MatriculaAssinaturaService::TIPO_CONTRATO);
        if ($ultimoContrato && ($ultimoContrato['status'] ?? '') === 'assinado') {
            $links['contrato_pdf'] = $base . '/matricula/assinar/' . $ultimoContrato['token'] . '/documento';
        }

        return [
            'processo' => $this->processoPublico($proc),
            'proximo_passo' => MatriculaFichaFamiliaService::PROXIMO_PASSO_FAMILIA[$status] ?? null,
            'pendencias' => $this->pendenciasAbertas($pid),
            'links' => $links,
            'nomeEscola' => (string) ($escola['nome'] ?? ''),
            'contato_escola' => ['telefone' => $escola['telefone'] ?? '', 'email' => $escola['email'] ?? ''],
        ];
    }

    public function fichaFamilia(array $proc, array $reenvio = [], array $erros = []): array
    {
        $token = (string) ($proc['token_familia'] ?? '');
        $base = MatriculaEsteiraEmailService::baseUrl() . '/matricula/f/' . $token;
        $ficha = [];
        foreach (array_merge(MatriculaFichaFamiliaService::CAMPOS_FICHA, ['resp_email']) as $campo) {
            $ficha[$campo] = $proc[$campo] ?? '';
        }
        foreach ($reenvio as $campo => $valor) {
            if (array_key_exists($campo, $ficha) && $campo !== 'resp_email' && is_scalar($valor)) {
                $ficha[$campo] = (string) $valor;
            }
        }
        return [
            'processo' => $this->processoPublico($proc),
            'ficha' => $ficha,
            'guarda' => $this->ficha->guardaDaTela($proc, $reenvio),
            'saude' => $this->ficha->saudeDaTela($proc, $reenvio),
            'outro_pagante' => $this->ficha->outroPaganteDaTela($proc, $reenvio),
            'resp_endereco_campos' => $this->ficha->enderecoResponsavelDaTela($proc, $reenvio),
            'familiares' => $this->ficha->familiaresDaTela($proc, $reenvio),
            'documentos_exigidos' => $this->ficha->checklistDocumentos($proc),
            'pendencias' => $this->pendenciasAbertas((int) $proc['id']),
            'erros' => $erros,
            'somente_leitura' => !$this->ficha->podeEditarFicha($proc),
            'url_salvar' => $base . '/ficha',
            'url_portal' => $base,
        ];
    }

    // ── Assinatura ──────────────────────────────────────────────────────────

    /**
     * @param array{assinatura:array,processo:array} $dados retorno de MatriculaAssinaturaService::obterPorToken
     */
    public function telaAssinatura(array $dados, string $token): array
    {
        $a = $dados['assinatura'];
        $p = $dados['processo'];
        $ehTermo = $a['tipo'] === MatriculaAssinaturaService::TIPO_TERMO;
        $resumo = [
            ['rotulo' => 'Aluno', 'valor' => (string) ($p['aluno_nome'] ?? '')],
            ['rotulo' => 'Turma', 'valor' => $this->serieTurma($p['turma_serie'] ?? null, $p['turma_nome'] ?? null) ?: '—'],
        ];
        if (!empty($p['ano_letivo_nome'])) {
            $resumo[] = ['rotulo' => 'Ano letivo', 'valor' => (string) $p['ano_letivo_nome']];
        }
        if ($ehTermo) {
            $resumo[] = ['rotulo' => 'Reserva da vaga', 'valor' => MatriculaAssinaturaService::diasReserva() . ' dias após a assinatura'];
            $entrada = (new MatriculaReservaService($this->db))->extrairEntrada($p);
            if ($entrada && (float) ($entrada['valor'] ?? 0) > 0) {
                $resumo[] = [
                    'rotulo' => 'Entrada da pré-matrícula',
                    'valor' => 'R$ ' . number_format((float) $entrada['valor'], 2, ',', '.'),
                ];
            }
        }
        if (!empty($a['expira_em'])) {
            $resumo[] = ['rotulo' => 'Assine até', 'valor' => date('d/m/Y H:i', (int) strtotime((string) $a['expira_em']))];
        }
        $escolaSvc = new MatriculaProcessoService($this->db);
        $escola = $escolaSvc->getEscola();

        return $this->baseAssinatura($dados, $token) + [
            'logo_src' => $escolaSvc->urlLogoParaNavegador(),
            'logo_html' => $escolaSvc->htmlLogoEscola(),
            'escola_nome' => (string) ($escola['nome'] ?? ''),
            'documento_hash' => (string) ($a['documento_hash'] ?? ''),
            'processo' => $this->processoPublico($p),
            'resumo' => $resumo,
            'url_pdf' => $this->urlAssinatura($token, '/documento'),
            'assinante_nome' => (string) ($a['signatario_nome'] ?? ''),
            'url_pedir_codigo' => $this->urlAssinatura($token, '/codigo'),
        ];
    }

    public function telaCodigo(array $dados, string $token): array
    {
        $a = $dados['assinatura'];
        $enviadoEm = !empty($a['otp_enviado_em']) ? (int) strtotime((string) $a['otp_enviado_em']) : 0;
        $cooldown = $enviadoEm > 0 ? max(0, MatriculaAssinaturaService::OTP_COOLDOWN_SEGUNDOS - (time() - $enviadoEm)) : 0;
        return $this->baseAssinatura($dados, $token) + [
            'url_confirmar' => $this->urlAssinatura($token, '/confirmar'),
            'url_reenviar' => $this->urlAssinatura($token, '/codigo'),
            'tentativas_restantes' => !empty($a['otp_hash'])
                ? max(0, MatriculaAssinaturaService::OTP_MAX_TENTATIVAS - (int) ($a['otp_tentativas'] ?? 0))
                : null,
            'reenviar_em_segundos' => $cooldown,
            'bloqueado' => false,
        ];
    }

    public function telaAssinaturaOk(array $dados, string $token): array
    {
        $a = $dados['assinatura'];
        $p = $dados['processo'];
        $escolaSvc = new MatriculaProcessoService($this->db);
        $escola = $escolaSvc->getEscola();
        return $this->baseAssinatura($dados, $token) + [
            'logo_src' => $escolaSvc->urlLogoParaNavegador(),
            'escola_nome' => (string) ($escola['nome'] ?? ''),
            'processo' => $this->processoPublico($p),
            'assinante_nome' => (string) ($a['assinante_nome'] ?? $a['signatario_nome'] ?? ''),
            'assinado_em' => $a['assinado_em'] ?? null,
            'codigo_verificacao' => !empty($a['manifesto_hash']) ? strtoupper(substr((string) $a['manifesto_hash'], 0, 16)) : null,
            'url_pdf' => $this->urlAssinatura($token, '/documento'),
            'url_comprovante' => $this->urlAssinatura($token, '/manifesto'),
        ];
    }

    // ── Internos ────────────────────────────────────────────────────────────

    /**
     * @param array<string,mixed>|null $entrada
     * @return list<array{rotulo:string,quando:?string,feito:bool,detalhe:?string}>
     */
    private function linhaDoTempo(array $proc, ?array $entrada): array
    {
        $pagoEm = null;
        if (is_array($entrada) && (string) ($entrada['status'] ?? '') === 'pago') {
            $pagoEm = $entrada['pago_em'] ?? null;
        }
        $docs = $this->ficha->checklistDocumentos($proc);
        $obrigatorios = array_values(array_filter($docs, static fn (array $d): bool => !empty($d['obrigatorio'])));
        $enviados = array_values(array_filter($obrigatorios, static fn (array $d): bool => !empty($d['enviado'])));
        $ultimoDoc = null;
        foreach ($docs as $doc) {
            $quando = $doc['enviado_em'] ?? null;
            if ($quando && ($ultimoDoc === null || (string) $quando > (string) $ultimoDoc)) {
                $ultimoDoc = $quando;
            }
        }
        $visita = $proc['visita_em'] ?? $proc['created_at'] ?? null;

        return [
            ['rotulo' => 'Visita registrada', 'quando' => self::formatarQuando($visita), 'feito' => $visita !== null && $visita !== '', 'detalhe' => null],
            ['rotulo' => 'Entrada paga', 'quando' => self::formatarQuando($pagoEm), 'feito' => $pagoEm !== null && $pagoEm !== '', 'detalhe' => null],
            ['rotulo' => 'Termo assinado', 'quando' => self::formatarQuando($proc['termo_assinado_em'] ?? null), 'feito' => !empty($proc['termo_assinado_em']), 'detalhe' => null],
            ['rotulo' => 'Ficha preenchida', 'quando' => self::formatarQuando($proc['ficha_enviada_em'] ?? null), 'feito' => !empty($proc['ficha_enviada_em']), 'detalhe' => null],
            [
                'rotulo' => 'Documentos',
                'quando' => self::formatarQuando($ultimoDoc),
                'feito' => $obrigatorios !== [] && count($enviados) === count($obrigatorios),
                'detalhe' => count($enviados) . ' de ' . count($obrigatorios) . ' obrigatórios',
            ],
        ];
    }

    private static function formatarQuando($valor): ?string
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        $ts = strtotime($texto);
        if ($ts === false) {
            return null;
        }
        return date('d/m/Y H:i', $ts);
    }

    private function baseAssinatura(array $dados, string $token): array
    {
        $a = $dados['assinatura'];
        $p = $dados['processo'];
        $tokenFamilia = (string) ($p['token_familia'] ?? '');
        return [
            'documento' => $a['tipo'] === MatriculaAssinaturaService::TIPO_TERMO ? 'termo' : 'contrato',
            'email_mascarado' => MatriculaAssinaturaService::mascararEmail((string) ($a['signatario_email'] ?? '')),
            'url_portal' => $tokenFamilia !== '' ? MatriculaEsteiraEmailService::baseUrl() . '/matricula/f/' . $tokenFamilia : null,
        ];
    }

    private function urlAssinatura(string $token, string $sufixo = ''): string
    {
        return MatriculaEsteiraEmailService::baseUrl() . '/matricula/assinar/' . $token . $sufixo;
    }

    private function processoPublico(array $p): array
    {
        return [
            'aluno_nome' => (string) ($p['aluno_nome'] ?? ''),
            'serie_turma' => $this->serieTurma($p['turma_serie'] ?? null, $p['turma_nome'] ?? null),
            'turma_nome' => $p['turma_nome'] ?? null,
            'ano_letivo_nome' => $p['ano_letivo_nome'] ?? null,
            'status' => (string) ($p['status'] ?? ''),
        ];
    }

    private function pendenciasAbertas(int $processoId): array
    {
        return array_map(
            static fn (array $p): array => ['id' => (int) $p['id'], 'descricao' => (string) $p['descricao']],
            (new MatriculaPendencia($this->db))->listarDoProcesso($processoId, true)
        );
    }

    private function serieTurma($serie, $nome): string
    {
        $serie = trim((string) $serie);
        $nome = trim((string) $nome);
        if ($serie !== '' && !str_contains(mb_strtolower($nome), mb_strtolower($serie))) {
            return trim($serie . ' ' . $nome);
        }
        return $nome;
    }

    private function valorFicha(string $campo, $valor): string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return '';
        }
        if ($campo === 'aluno_data_nasc' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return date('d/m/Y', (int) strtotime($valor));
        }
        return $valor;
    }

    private function campanhas(): array
    {
        $svc = new MatriculaCampanhaService($this->db);
        return array_map(
            static fn (array $c): array => ['id' => (int) $c['id'], 'nome' => (string) $c['nome']],
            $svc->schemaReady() ? $svc->listar() : []
        );
    }

    private function turmas(): array
    {
        return array_map(static fn (array $t): array => [
            'id' => (int) $t['id'],
            'nome' => (string) $t['nome'],
            'serie_nome' => (string) ($t['serie_nome'] ?? $t['serie'] ?? ''),
            'serie_id' => (int) ($t['serie_id'] ?? 0),
            'curso_id' => (int) ($t['curso_id'] ?? 0),
            'curso_nome' => (string) ($t['curso_nome'] ?? ''),
        ], $this->listarTurmasEnriquecidas());
    }

    /**
     * Planos no formato dos cards do contrato financeiro (nome, mensal, total, parcelas, itens).
     *
     * @return list<array<string,mixed>>
     */
    private function planosComResumo(): array
    {
        $out = [];
        foreach ($this->esteira->getProcessoService()->listarPlanosFinanceiros() as $plano) {
            $detalhe = $this->esteira->getProcessoService()->listarItensPlano((int) ($plano['id'] ?? 0));
            $itens = $detalhe['itens'] ?? [];
            $mensais = array_values(array_filter($itens, static fn ($i) => ($i['categoria'] ?? '') === 'mensalidade'));
            $total = 0.0;
            $numParcelas = 0;
            foreach ($itens as $it) {
                $total += (float) ($it['valor_base'] ?? 0);
                $numParcelas += max(1, (int) ($it['num_parcelas'] ?? 1));
            }
            if ($numParcelas <= 0) {
                $numParcelas = 12;
            }
            $itemMen = $mensais[0] ?? null;
            $npMen = $itemMen ? max(1, (int) ($itemMen['num_parcelas'] ?? 1)) : $numParcelas;
            $baseMen = $itemMen ? (float) ($itemMen['valor_base'] ?? 0) : $total;
            $temEntradaMen = $itemMen && (
                (float) ($itemMen['valor_entrada'] ?? 0) > 0
                || (int) ($itemMen['entrada_num_parcelas'] ?? 0) > 0
            );
            $parcela = $npMen > 0 ? round($baseMen / $npMen, 2) : 0.0;
            $qtdMensal = ($temEntradaMen && $npMen > 1) ? $npMen - 1 : $npMen;
            $out[] = [
                'id' => (int) ($plano['id'] ?? 0),
                'nome' => (string) ($plano['nome'] ?? ('Plano #' . (int) ($plano['id'] ?? 0))),
                'ano_letivo_id' => (int) ($plano['ano_letivo_id'] ?? 0),
                'total' => round($total, 2),
                'mensal' => $parcela,
                'num_parcelas' => $npMen,
                'qtd_mensal' => $qtdMensal,
                'tem_mensalidade' => $mensais !== [],
                'itens' => array_map(static fn (array $it): array => [
                    'categoria' => (string) ($it['categoria'] ?? ''),
                    'categoria_label' => (string) ($it['categoria_label'] ?? ''),
                    'descricao' => (string) ($it['descricao'] ?? ''),
                    'valor_base' => (float) ($it['valor_base'] ?? 0),
                    'valor_entrada' => isset($it['valor_entrada']) ? (float) $it['valor_entrada'] : null,
                    'valor_cobrado_reserva' => isset($it['valor_cobrado_reserva']) ? (float) $it['valor_cobrado_reserva'] : null,
                    'num_parcelas' => (int) ($it['num_parcelas'] ?? 1),
                    'mes_inicio' => (int) ($it['mes_inicio'] ?? 0),
                    'mes_fim' => isset($it['mes_fim']) ? (int) $it['mes_fim'] : null,
                    'entrada_num_parcelas' => isset($it['entrada_num_parcelas']) ? (int) $it['entrada_num_parcelas'] : null,
                    'entrada_mes_inicio' => isset($it['entrada_mes_inicio']) ? (int) $it['entrada_mes_inicio'] : null,
                    'entrada_mes_fim' => isset($it['entrada_mes_fim']) ? (int) $it['entrada_mes_fim'] : null,
                    'entrada_meses' => self::decodificarEntradaMeses($it['entrada_meses'] ?? null),
                    'dia_vencimento' => (int) ($it['dia_vencimento'] ?? 0),
                    'ano_letivo' => (int) ($plano['ano_letivo'] ?? 0),
                    'ano_cobranca' => (string) ($it['ano_cobranca'] ?? 'ano_letivo'),
                    'permite_desconto' => !empty($it['permite_desconto']),
                ], $itens),
            ];
        }
        return $out;
    }

    /**
     * @return list<int>
     */
    private static function decodificarEntradaMeses(mixed $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $m) {
            $n = (int) $m;
            if ($n === 0 || ($n >= 1 && $n <= 12)) {
                $out[] = $n;
            }
        }
        return $out;
    }

    /**
     * Árvore Curso → Séries → Turmas para o offcanvas da visita.
     * No Educa o termo canônico é Curso (não "ciclo"); Série/Ano vem depois.
     *
     * @return list<array{id:int,nome:string,series:list<array{id:int|string,nome:string,turmas:list<array{id:int,nome:string}>}>}>
     */
    private function cursosComSeriesETurmas(): array
    {
        $turmas = $this->listarTurmasEnriquecidas();
        $cursos = [];
        foreach ($turmas as $t) {
            $cursoId = (int) ($t['curso_id'] ?? 0);
            $cursoNome = trim((string) ($t['curso_nome'] ?? ''));
            if ($cursoId <= 0 || $cursoNome === '') {
                $cursoId = 0;
                $cursoNome = 'Outros';
            }
            $serieId = (int) ($t['serie_id'] ?? 0);
            $serieNome = trim((string) ($t['serie_nome'] ?? $t['serie'] ?? ''));
            if ($serieNome === '') {
                $serieNome = 'Sem série';
            }
            $serieKey = $serieId > 0 ? (string) $serieId : ('n:' . mb_strtolower($serieNome));

            if (!isset($cursos[$cursoId])) {
                $cursos[$cursoId] = [
                    'id' => $cursoId,
                    'nome' => $cursoNome,
                    'series' => [],
                ];
            }
            if (!isset($cursos[$cursoId]['series'][$serieKey])) {
                $cursos[$cursoId]['series'][$serieKey] = [
                    'id' => $serieId > 0 ? $serieId : $serieKey,
                    'nome' => $serieNome,
                    'turmas' => [],
                ];
            }
            $vagas = is_array($t['vagas_resumo'] ?? null) ? $t['vagas_resumo'] : null;
            $cursos[$cursoId]['series'][$serieKey]['turmas'][] = [
                'id' => (int) $t['id'],
                'nome' => (string) $t['nome'],
                'ano_letivo_id' => (int) ($t['ano_letivo_id'] ?? 0),
                'total' => isset($vagas['vagas']) ? $vagas['vagas'] : null,
                'ocupadas' => $vagas
                    ? (int) ($vagas['ocupadas'] ?? 0) + (int) ($vagas['reservadas'] ?? 0)
                    : null,
                'restantes' => $vagas['restantes'] ?? null,
                'lotada' => !empty($vagas['lotada']),
                'ilimitado' => $vagas === null || !empty($vagas['ilimitado']),
            ];
        }

        $lista = array_values($cursos);
        usort($lista, static fn ($a, $b) => strnatcasecmp($a['nome'], $b['nome']));
        foreach ($lista as &$curso) {
            $curso['series'] = array_values($curso['series']);
            usort($curso['series'], static fn ($a, $b) => strnatcasecmp($a['nome'], $b['nome']));
            foreach ($curso['series'] as &$serie) {
                usort($serie['turmas'], static fn ($a, $b) => strnatcasecmp($a['nome'], $b['nome']));
            }
            unset($serie);
        }
        unset($curso);
        return $lista;
    }

    /** @return list<array<string,mixed>> */
    private function listarTurmasEnriquecidas(): array
    {
        $base = $this->esteira->getProcessoService()->getTurmas();
        $temCursoNovo = false;
        $temSerieId = false;
        $temAnoLetivo = false;
        try {
            $temCursoNovo = (bool) $this->db->fetch('SHOW COLUMNS FROM turmas LIKE ?', ['curso_novo_id']);
            $temSerieId = (bool) $this->db->fetch('SHOW COLUMNS FROM turmas LIKE ?', ['serie_id']);
            $temAnoLetivo = (bool) $this->db->fetch('SHOW COLUMNS FROM turmas LIKE ?', ['ano_letivo_id']);
        } catch (\Throwable $e) {
            // ok
        }
        if (!$temCursoNovo && !$temSerieId) {
            $anosPorTurma = [];
            if ($temAnoLetivo) {
                try {
                    $rowsAno = $this->db->fetchAll('SELECT id, ano_letivo_id FROM turmas WHERE ativo = 1') ?: [];
                    foreach ($rowsAno as $rowAno) {
                        $anosPorTurma[(int) ($rowAno['id'] ?? 0)] = (int) ($rowAno['ano_letivo_id'] ?? 0);
                    }
                } catch (\Throwable $e) {
                    $anosPorTurma = [];
                }
            }
            return array_map(static function (array $t) use ($anosPorTurma): array {
                $serie = (string) ($t['serie'] ?? '');
                $id = (int) ($t['id'] ?? 0);
                return $t + [
                    'serie_nome' => $serie,
                    'serie_id' => 0,
                    'curso_id' => 0,
                    'curso_nome' => self::inferirCursoDaSerieTexto($serie),
                    'ano_letivo_id' => $anosPorTurma[$id] ?? (int) ($t['ano_letivo_id'] ?? 0),
                ];
            }, $base);
        }

        $sql = 'SELECT t.id, t.nome, t.serie';
        if ($temAnoLetivo) {
            $sql .= ', t.ano_letivo_id';
        }
        if ($temSerieId) {
            $sql .= ', t.serie_id, s.nome AS serie_nome_join, s.curso_id AS serie_curso_id';
        }
        if ($temCursoNovo) {
            $sql .= ', t.curso_novo_id, c.nome AS curso_nome_join';
        }
        $sql .= ' FROM turmas t';
        if ($temSerieId) {
            $sql .= ' LEFT JOIN serie s ON s.id = t.serie_id';
        }
        if ($temCursoNovo) {
            $sql .= ' LEFT JOIN curso c ON c.id = t.curso_novo_id';
        }
        $sql .= ' WHERE t.ativo = 1 ORDER BY t.serie, t.nome';
        try {
            $rows = $this->db->fetchAll($sql) ?: [];
        } catch (\Throwable $e) {
            $rows = $base;
        }

        $porId = [];
        foreach ($base as $t) {
            $porId[(int) $t['id']] = $t;
        }
        $out = [];
        foreach ($rows as $r) {
            $id = (int) ($r['id'] ?? 0);
            $baseRow = $porId[$id] ?? $r;
            $serieNome = trim((string) ($r['serie_nome_join'] ?? $r['serie'] ?? $baseRow['serie'] ?? ''));
            $cursoId = (int) ($r['curso_novo_id'] ?? $r['serie_curso_id'] ?? 0);
            $cursoNome = trim((string) ($r['curso_nome_join'] ?? ''));
            if ($cursoNome === '') {
                $cursoNome = self::inferirCursoDaSerieTexto($serieNome);
            }
            $out[] = [
                'id' => $id,
                'nome' => (string) ($r['nome'] ?? $baseRow['nome'] ?? ''),
                'serie' => (string) ($r['serie'] ?? $baseRow['serie'] ?? ''),
                'serie_nome' => $serieNome,
                'serie_id' => (int) ($r['serie_id'] ?? 0),
                'curso_id' => $cursoId,
                'curso_nome' => $cursoNome,
                'ano_letivo_id' => (int) ($r['ano_letivo_id'] ?? $baseRow['ano_letivo_id'] ?? 0),
                'vagas_resumo' => $baseRow['vagas_resumo'] ?? null,
            ];
        }
        return $out;
    }

    private static function inferirCursoDaSerieTexto(string $serie): string
    {
        $s = mb_strtolower($serie);
        if ($s === '') {
            return 'Outros';
        }
        if (str_contains($s, 'em') || str_contains($s, 'médio') || str_contains($s, 'medio')) {
            return 'Ensino Médio';
        }
        if (str_contains($s, 'infantil') || str_contains($s, 'ei')) {
            return 'Educação Infantil';
        }
        if (preg_match('/\b([1-9]|1[0-2])[ºoªa]?\b/', $s) || str_contains($s, 'ano') || str_contains($s, 'série') || str_contains($s, 'serie')) {
            return 'Ensino Fundamental';
        }
        return 'Outros';
    }
}

if (!class_exists('MatriculaEsteiraTelasService', false) && class_exists(__NAMESPACE__ . '\\MatriculaEsteiraTelasService', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaEsteiraTelasService', 'MatriculaEsteiraTelasService');
}
