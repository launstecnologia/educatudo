<?php

namespace App\Modulos\ModelosDocumentos\Services;


use App\Core\Database;
/**
 * Modelos editáveis de documentos (HTML + placeholders {{campo}}).
 */
class ModeloDocumentoService
{
    public const PLACEHOLDERS = [
        'escola_nome' => 'Nome da escola/unidade',
        'escola_cnpj' => 'CNPJ (com rótulo)',
        'escola_cnpj_numero' => 'CNPJ (somente número/formatado)',
        'escola_endereco' => 'Endereço',
        'escola_docs' => 'CNPJ / INEP / telefone',
        'escola_email' => 'E-mail da escola',
        'escola_inep' => 'Código INEP da escola',
        'escola_logradouro' => 'Logradouro da escola',
        'escola_numero' => 'Número do endereço da escola',
        'escola_bairro' => 'Bairro da escola',
        'escola_cep' => 'CEP da escola',
        'escola_uf' => 'Estado (UF) da escola',
        'escola_origem' => 'Escola de origem do aluno',
        'logo_html' => 'Logo (HTML img)',
        'aluno_nome' => 'Nome do aluno (social, se houver)',
        'aluno_nome_civil' => 'Nome civil do aluno',
        'aluno_foto_html' => 'Foto do aluno',
        'aluno_cpf' => 'CPF do aluno',
        'aluno_rg' => 'RG do aluno',
        'aluno_cpf_frase' => 'Frase “, CPF nº …”',
        'aluno_data_nasc' => 'Data de nascimento',
        'aluno_nasc_frase' => 'Frase “, nascido em …”',
        'aluno_email' => 'E-mail do aluno',
        'aluno_telefone' => 'Telefone do aluno',
        'aluno_endereco' => 'Endereço do aluno',
        'aluno_cidade' => 'Cidade do aluno',
        'aluno_nome_mae' => 'Nome da mãe',
        'aluno_nome_pai' => 'Nome do pai',
        'aluno_bairro' => 'Bairro do aluno',
        'aluno_cep' => 'CEP do aluno',
        'aluno_uf' => 'Estado (UF) do aluno',
        'aluno_codigo' => 'Código do aluno',
        'aluno_ra' => 'RA do aluno',
        'matricula_numero' => 'Número de matrícula',
        'curso_nome' => 'Curso / segmento',
        'resp_nome' => 'Nome do responsável',
        'resp_cpf' => 'CPF do responsável',
        'resp_rg' => 'RG do responsável',
        'resp_email' => 'E-mail do responsável',
        'resp_telefone' => 'Telefone/WhatsApp',
        'resp_celular' => 'Celular do responsável',
        'resp_parentesco' => 'Parentesco',
        'resp_endereco' => 'Endereço do responsável',
        'resp_bairro' => 'Bairro do responsável',
        'resp_cep' => 'CEP do responsável',
        'resp_cidade' => 'Cidade do responsável',
        'resp_estado_civil' => 'Estado civil do responsável',
        'resp2_nome' => '2º responsável — nome',
        'resp2_cpf' => '2º responsável — CPF',
        'resp2_rg' => '2º responsável — RG',
        'resp2_email' => '2º responsável — e-mail',
        'resp2_telefone' => '2º responsável — telefone',
        'resp2_celular' => '2º responsável — celular',
        'resp2_parentesco' => '2º responsável — parentesco',
        'resp2_endereco' => '2º responsável — endereço',
        'resp2_bairro' => '2º responsável — bairro',
        'resp2_cep' => '2º responsável — CEP',
        'resp2_cidade' => '2º responsável — cidade',
        'resp2_estado_civil' => '2º responsável — estado civil',
        'se_resp2' => 'Bloco condicional: {{#se_resp2}}…{{/se_resp2}} (só se houver 2º responsável)',
        'se_resp_fin' => 'Bloco condicional: {{#se_resp_fin}}…{{/se_resp_fin}}',
        'resp_fin_nome' => 'Responsável financeiro — nome',
        'resp_fin_cpf' => 'Responsável financeiro — CPF',
        'resp_fin_rg' => 'Responsável financeiro — RG',
        'resp_fin_email' => 'Responsável financeiro — e-mail',
        'resp_fin_telefone' => 'Responsável financeiro — telefone',
        'resp_fin_celular' => 'Responsável financeiro — celular',
        'resp_fin_endereco' => 'Responsável financeiro — endereço',
        'resp_fin_bairro' => 'Responsável financeiro — bairro',
        'resp_fin_cep' => 'Responsável financeiro — CEP',
        'resp_fin_cidade' => 'Responsável financeiro — cidade',
        'pagante1_nome' => 'Pagante 1 — nome',
        'pagante1_cpf' => 'Pagante 1 — CPF',
        'pagante1_percentual' => 'Pagante 1 — percentual',
        'pagante2_nome' => 'Pagante 2 — nome',
        'pagante2_cpf' => 'Pagante 2 — CPF',
        'pagante2_percentual' => 'Pagante 2 — percentual',
        'pagante3_nome' => 'Pagante 3 — nome',
        'pagante3_cpf' => 'Pagante 3 — CPF',
        'pagante3_percentual' => 'Pagante 3 — percentual',
        'pagante_modo' => 'Modo de pagante (rótulo)',
        'documento_assinatura' => 'Documento de assinatura (rótulo)',
        'valor_anuidade' => 'Valor total da anuidade / material',
        'valor_parcela' => 'Valor bruto da parcela',
        'valor_liquido_parcela' => 'Valor líquido da parcela',
        'valor_primeira_parcela' => 'Valor da 1ª parcela',
        'desconto_primeira' => 'Desconto na 1ª parcela',
        'desconto_primeira_obs' => 'Obs. desconto 1ª parcela',
        'valor_liquido_primeira' => 'Valor líquido da 1ª parcela',
        'qtd_parcelas_primeira' => 'Qtd. parcelas da 1ª',
        'valor_mensalidades_liq' => 'Total mensalidades com desconto',
        'desconto_parcela' => 'Desconto por parcela',
        'num_parcelas' => 'Número de parcelas',
        'data_rematricula' => 'Data da rematrícula/solicitação',
        'desc1_nome' => 'Desconto 1 — nome',
        'desc1_valor' => 'Desconto 1 — valor',
        'desc2_nome' => 'Desconto 2 — nome',
        'desc2_valor' => 'Desconto 2 — valor',
        'desc3_nome' => 'Desconto 3 — nome',
        'desc3_valor' => 'Desconto 3 — valor',
        'desc4_nome' => 'Desconto 4 — nome',
        'desc4_valor' => 'Desconto 4 — valor',
        'turma_nome' => 'Turma',
        'turma_frase' => 'Frase “na turma …”',
        'serie' => 'Série',
        'ano_letivo' => 'Ano letivo',
        'situacao_matricula' => 'Situação da matrícula',
        'data_entrada' => 'Data de entrada',
        'data_saida' => 'Data de saída',
        'tipo_matricula' => 'Tipo (Matrícula / Rematrícula / …)',
        'data_hoje' => 'Data de emissão',
        'observacoes' => 'Observações',
        'info_pertinente' => 'Informação pertinente (texto livre)',
        'info_pertinente_html' => 'Informação pertinente (HTML com bullets)',
        'titulo' => 'Título do documento',
        'doc_rotulo' => 'Rótulo do documento (Declaração, Autorização…)',
        'numero' => 'Número da emissão',
        'ano' => 'Ano do número da emissão',
        'pagina' => 'Número da página (PDF)',
        'total_paginas' => 'Total de páginas (PDF)',
        'periodo_nome' => 'Nome do período (bimestre/trimestre)',
        'cidade_data' => 'Cidade, data por extenso',
        'diretor_nome' => 'Nome do diretor',
        'secretario_nome' => 'Nome do secretário',
        'periodo_inicio' => 'Início do período',
        'periodo_fim' => 'Fim do período',
        'frequencia_html' => 'Tabela de frequência (HTML)',
        'data_comparecimento' => 'Data do comparecimento',
        'periodo_texto' => 'Período / horário',
        'periodo_texto_frase' => 'Frase do período',
        'data_evento' => 'Data do evento (autorização)',
        'aut_horario' => 'Horário autorizado',
        'aut_motivo' => 'Motivo',
        'aut_nome_autorizado' => 'Nome autorizado',
        'aut_documento' => 'Documento do autorizado',
        'aut_parentesco' => 'Parentesco do autorizado',
        'aut_local' => 'Local',
        'aut_hora_saida' => 'Hora saída',
        'aut_hora_retorno' => 'Hora retorno',
        'aut_finalidade' => 'Finalidade',
        'responsaveis_html' => 'Lista de responsáveis (HTML)',
        'historico_html' => 'Histórico escolar (HTML)',
        'razao_social' => 'Razão social (layout padrão)',
        'cnpj_layout' => 'CNPJ do layout padrão',
        'rodape_unidades' => 'Linha de unidades/contato do rodapé',
        'assinante_nome' => 'Nome de quem assina (layout padrão)',
        'assinante_cargo' => 'Cargo de quem assina (Direção, Coordenação…)',
        'quadro_notas_html' => 'Demonstrativo de Notas — todos os períodos (HTML)',
        'boletim_html' => 'Boletim (HTML)',
        'quadro_notas_b1_html' => 'Demonstrativo — 1º período (HTML)',
        'quadro_notas_b2_html' => 'Demonstrativo — 2º período (HTML)',
        'quadro_notas_b3_html' => 'Demonstrativo — 3º período (HTML)',
        'quadro_notas_b4_html' => 'Demonstrativo — 4º período (HTML)',
        'componentes_serie_html' => 'Componentes curriculares da série (HTML)',
        'identidade_html' => 'Tabela de identidade do aluno (HTML)',
        'trajetoria_html' => 'Trajetória escolar por ano (HTML)',
        'documentos_html' => 'Checklist de documentos (HTML)',
        'sed_html' => 'Conferência SED / Educacenso (HTML)',
        'situacao_final' => 'Situação acadêmica final',
        'situacao_periodo_html' => 'Situação no período (matérias abaixo e após recuperação)',
        'frequencia_percentual' => 'Frequência (%)',
        'tabela_html' => 'Tabela coletiva (ata/relatório)',
        'titulo_relatorio' => 'Título do relatório acadêmico',
        'periodo_label' => 'Rótulo do período (ano/bimestre…)',
        'total_alunos' => 'Total de alunos (ata/relatório)',
        'total_homologados' => 'Total homologados',
        'total_pendencias' => 'Total de pendências críticas',
        'etapa' => 'Curso / etapa de ensino',
        'turno' => 'Turno da turma',
        'aluno_filiacao' => 'Filiação (mãe / pai)',
        'aluno_naturalidade' => 'Naturalidade do aluno',
        'aluno_nacionalidade' => 'Nacionalidade do aluno',
        'carga_horaria_total' => 'Carga horária total do ano',
        'proxima_serie' => 'Próxima série / destino',
        'dias_letivos' => 'Dias letivos do ano',
        'conselho_label' => 'Situação do conselho / homologação',
        'ata_totais' => 'Totais da ata (aprovados, retidos, transferidos)',
        'data_extenso' => 'Data por extenso (ata)',
        'codigo_validacao' => 'Código de validação do documento',
        'destinatario' => 'Destinatário do ofício',
        'cargo_destinatario' => 'Cargo do destinatário',
        'instituicao' => 'Instituição do destinatário',
        'assunto' => 'Assunto do ofício',
        'data_oficio' => 'Data do ofício',
        'corpo_oficio_html' => 'Corpo do ofício (HTML)',
        'aluno_sexo' => 'Sexo do aluno',
        'aluno_pais' => 'País de origem',
        'escola_telefone' => 'Telefone do estabelecimento',
        'escola_municipio' => 'Município do estabelecimento',
        'escola_nre' => 'NRE',
        'entidade_mantenedora' => 'Entidade mantenedora',
        'organizacao' => 'Organização (série/etapa)',
        'numero_chamada' => 'Número na chamada',
    ];

    /** Cargos disponíveis na assinatura do layout padrão. */
    public const CARGOS_ASSINANTE = [
        'direcao' => 'Direção',
        'coordenacao' => 'Coordenação',
        'secretaria' => 'Secretaria',
    ];

    /** Máscaras dos campos preenchidos na emissão (não vêm do cadastro). */
    public const MASCARAS_CAMPO = [
        'texto' => 'Texto',
        'data' => 'Data',
        'hora' => 'Horário',
        'valor' => 'Valor (R$)',
        'cpf' => 'CPF',
        'telefone' => 'Telefone',
        'numero' => 'Número',
    ];

    /**
     * Aliases legados de Word (@campo) → placeholder canônico {{campo}}.
     * Usado nos contratos exportados do sistema antigo (ex.: COLAG).
     *
     * @var array<string,string>
     */
    public const PLACEHOLDER_ALIASES = [
        'aluno' => 'aluno_nome',
        'cpfaluno' => 'aluno_cpf',
        'rgaluno' => 'aluno_rg',
        'dtnasc' => 'aluno_data_nasc',
        'emailaluno' => 'aluno_email',
        'fonealuno' => 'aluno_telefone',
        'endaluno' => 'aluno_endereco',
        'cidaluno' => 'aluno_cidade',
        'anoletivo' => 'ano_letivo',
        'matricula' => 'matricula_numero',
        'curso' => 'curso_nome',
        'turma' => 'turma_nome',
        'serie' => 'serie',
        'escorigem' => 'escola_origem',
        'empcnpj' => 'escola_cnpj_numero',
        'empend' => 'escola_endereco',
        'local_data' => 'cidade_data',
        'nomresp' => 'resp_nome',
        'cpfresp' => 'resp_cpf',
        'rgresp' => 'resp_rg',
        'emailresp' => 'resp_email',
        'endresp' => 'resp_endereco',
        'bairesp' => 'resp_bairro',
        'cepresp' => 'resp_cep',
        'cidresp' => 'resp_cidade',
        'r1cel' => 'resp_celular',
        'resp1fone' => 'resp_telefone',
        'r1civil' => 'resp_estado_civil',
        'gparentesco1' => 'resp_parentesco',
        'resp2' => 'resp2_nome',
        'cpfr2' => 'resp2_cpf',
        'rgr2' => 'resp2_rg',
        'emailr2' => 'resp2_email',
        'endr2' => 'resp2_endereco',
        'bairroresp2' => 'resp2_bairro',
        'cepr2' => 'resp2_cep',
        'cidr2' => 'resp2_cidade',
        'celresp2' => 'resp2_celular',
        'foneresp2' => 'resp2_telefone',
        'ecivilr2' => 'resp2_estado_civil',
        'gparentesco2' => 'resp2_parentesco',
        'resp3' => 'resp_fin_nome',
        'cpf3' => 'resp_fin_cpf',
        'rg3' => 'resp_fin_rg',
        'emailr3' => 'resp_fin_email',
        'endr3' => 'resp_fin_endereco',
        'bairroresp3' => 'resp_fin_bairro',
        'cepr3' => 'resp_fin_cep',
        'cidresp3' => 'resp_fin_cidade',
        'celresp3' => 'resp_fin_celular',
        'foneresp3' => 'resp_fin_telefone',
        'vltplano' => 'valor_anuidade',
        'vlmensal' => 'valor_parcela',
        'vlmat' => 'valor_primeira_parcela',
        'vliq_parcela' => 'valor_liquido_parcela',
        'mensliq' => 'valor_liquido_parcela',
        'planoliq' => 'valor_mensalidades_liq',
        'descparc' => 'desconto_parcela',
        'qtpar' => 'num_parcelas',
        'qtmat' => 'qtd_parcelas_primeira',
        'vldescmat' => 'desconto_primeira',
        'descmatliq' => 'desconto_primeira_obs',
        'vlliqmat' => 'valor_liquido_primeira',
        'diacard' => 'data_rematricula',
        '1desc' => 'desc1_valor',
        '2desc' => 'desc2_valor',
        '3desc' => 'desc3_valor',
        '4desc' => 'desc4_valor',
        'ndesc1' => 'desc1_nome',
        'ndesc2' => 'desc2_nome',
        'ndesc3' => 'desc3_nome',
        'ndesc4' => 'desc4_nome',
        // Artefatos de merge do Word (texto colado ao token)
        'dtnascesc' => 'aluno_data_nasc',
        'rgalunocpf' => 'aluno_rg',
        'emailrespgrau' => 'resp_email',
    ];

    /** Códigos de sistema: código fixo; exclusão bloqueada. */
    public const CODIGOS_SISTEMA = [
        'contrato_matricula',
        'contrato_material_didatico',
        'declaracao_matricula',
        'declaracao_frequencia',
        'declaracao_comparecimento',
        'declaracao_transferencia',
        'declaracao_aut_saida',
        'declaracao_aut_retirada',
        'declaracao_aut_imagem',
        'declaracao_aut_passeio',
        'declaracao_ficha_matricula',
        'declaracao_historico',
        'declaracao_bolsista_integral',
        'resultado_ficha_individual',
        'resultado_ata_finais',
        'resultado_ata_completa',
        'resultado_boletim_padrao',
        'resultado_relatorio_padrao',
        'resultado_historico',
        'resultado_certificado_conclusao',
        'resultado_diploma',
        'vida_escolar_boletim',
        'vida_escolar_dossie',
        'vida_escolar_pacote',
        'vida_escolar_sed',
        'vida_escolar_historico',
        'vida_escolar_oficio',
    ];

    private $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public static function codigoParaDeclaracao(string $tipo): string
    {
        $tipo = strtolower(trim($tipo));
        return 'declaracao_' . preg_replace('/[^a-z0-9_]+/', '_', $tipo);
    }

    public static function isCodigoSistema(string $codigo): bool
    {
        return in_array($codigo, self::CODIGOS_SISTEMA, true);
    }

    public static function isModeloDeclaracao(array $modelo): bool
    {
        $codigo = (string) ($modelo['codigo'] ?? '');
        return str_starts_with($codigo, 'declaracao_');
    }

    /** @return array<string,string> chave => rótulo */
    public const CATEGORIAS = [
        'declaracao' => 'Declarações',
        'autorizacao' => 'Autorizações',
        'contrato' => 'Contratos',
        'oficial' => 'Documentos oficiais',
        'outro' => 'Outros modelos',
    ];

    /**
     * Blocos prontos para montar o documento no editor (logo, título, tabela…).
     *
     * @return list<array{id:string,label:string,icone:string,alvo:string,html:string,ajuda:string}>
     */
    public static function blocosEditor(): array
    {
        return [
            [
                'id' => 'logo',
                'label' => 'Logo',
                'icone' => 'fa-image',
                'alvo' => 'corpo_html',
                'ajuda' => 'Insere a logo da unidade/escola na coluna ou no texto.',
                'html' => '<p style="text-align:center;margin:0;">{{logo_html}}</p>',
            ],
            [
                'id' => 'cabecalho_escola',
                'label' => 'Logo + escola',
                'icone' => 'fa-building-columns',
                'alvo' => 'corpo_html',
                'ajuda' => 'Duas colunas: logo à esquerda e nome da escola centralizado na vertical.',
                'html' => self::htmlLinhaColunas(
                    [28, 72],
                    'middle',
                    [
                        '<p style="text-align:center;margin:0;">{{logo_html}}</p>',
                        '<p class="escola" style="margin:0 0 2px 0;">{{escola_nome}}</p>'
                            . '<p class="meta" style="margin:0;">{{escola_endereco}}</p>'
                            . '<p class="meta" style="margin:0;">{{escola_docs}}</p>',
                    ]
                ),
            ],
            [
                'id' => 'titulo',
                'label' => 'Título',
                'icone' => 'fa-heading',
                'alvo' => 'corpo_html',
                'ajuda' => 'Número + título do documento.',
                'html' => '<div class="doc-num">{{doc_rotulo}} nº {{numero}}/{{ano}}</div>'
                    . '<h1 class="doc-title">{{titulo}}</h1>',
            ],
            [
                'id' => 'texto',
                'label' => 'Texto livre',
                'icone' => 'fa-align-left',
                'alvo' => 'corpo_html',
                'ajuda' => 'Parágrafo com o nome do aluno já marcado.',
                'html' => '<p>Declaramos, para os devidos fins, que '
                    . '<span class="destaque">{{aluno_nome}}</span>{{aluno_cpf_frase}}.</p>',
            ],
            [
                'id' => 'tabela_aluno',
                'label' => 'Tabela do aluno',
                'icone' => 'fa-table',
                'alvo' => 'corpo_html',
                'ajuda' => 'Nome, CPF, turma, série, ano.',
                'html' => '<table class="dados">'
                    . '<tr><td class="label">Aluno(a)</td><td>{{aluno_nome}}</td></tr>'
                    . '<tr><td class="label">CPF</td><td>{{aluno_cpf}}</td></tr>'
                    . '<tr><td class="label">Nascimento</td><td>{{aluno_data_nasc}}</td></tr>'
                    . '<tr><td class="label">Turma</td><td>{{turma_nome}}</td></tr>'
                    . '<tr><td class="label">Série</td><td>{{serie}}</td></tr>'
                    . '<tr><td class="label">Ano letivo</td><td>{{ano_letivo}}</td></tr>'
                    . '</table>',
            ],
            [
                'id' => 'tabela_responsavel',
                'label' => 'Tabela do responsável',
                'icone' => 'fa-user-group',
                'alvo' => 'corpo_html',
                'ajuda' => 'Dados do responsável legal.',
                'html' => '<table class="dados">'
                    . '<tr><td class="label">Responsável</td><td>{{resp_nome}}</td></tr>'
                    . '<tr><td class="label">CPF</td><td>{{resp_cpf}}</td></tr>'
                    . '<tr><td class="label">Parentesco</td><td>{{resp_parentesco}}</td></tr>'
                    . '<tr><td class="label">Telefone</td><td>{{resp_telefone}}</td></tr>'
                    . '<tr><td class="label">E-mail</td><td>{{resp_email}}</td></tr>'
                    . '</table>',
            ],
            [
                'id' => 'frequencia',
                'label' => 'Tabela de frequência',
                'icone' => 'fa-calendar-check',
                'alvo' => 'corpo_html',
                'ajuda' => 'Preenchida na emissão da declaração de frequência.',
                'html' => '{{frequencia_html}}',
            ],
            [
                'id' => 'quadro_notas',
                'label' => 'Quadro de notas',
                'icone' => 'fa-list-ol',
                'alvo' => 'corpo_html',
                'ajuda' => 'Componentes e notas (ficha/boletim).',
                'html' => '{{quadro_notas_html}}',
            ],
            [
                'id' => 'identidade',
                'label' => 'Identidade do aluno',
                'icone' => 'fa-id-card',
                'alvo' => 'corpo_html',
                'ajuda' => 'Tabela civil/matrícula da Vida Escolar.',
                'html' => '{{identidade_html}}',
            ],
            [
                'id' => 'trajetoria',
                'label' => 'Trajetória',
                'icone' => 'fa-timeline',
                'alvo' => 'corpo_html',
                'ajuda' => 'Anos de escolarização (esta escola e origem).',
                'html' => '{{trajetoria_html}}',
            ],
            [
                'id' => 'tabela_coletiva',
                'label' => 'Tabela coletiva',
                'icone' => 'fa-table-cells',
                'alvo' => 'corpo_html',
                'ajuda' => 'Ata / relatório da turma.',
                'html' => '{{tabela_html}}',
            ],
            [
                'id' => 'responsaveis',
                'label' => 'Lista de responsáveis',
                'icone' => 'fa-users',
                'alvo' => 'corpo_html',
                'ajuda' => 'Tabela gerada na ficha de matrícula.',
                'html' => '{{responsaveis_html}}',
            ],
            [
                'id' => 'data_cidade',
                'label' => 'Cidade e data',
                'icone' => 'fa-location-dot',
                'alvo' => 'rodape_html',
                'ajuda' => 'Ex.: Ribeirão Preto, 22 de agosto de 2026.',
                'html' => '<div class="fecho">{{cidade_data}}.</div>',
            ],
            [
                'id' => 'assinaturas',
                'label' => 'Assinaturas (escola)',
                'icone' => 'fa-signature',
                'alvo' => 'rodape_html',
                'ajuda' => 'Secretaria + Direção.',
                'html' => self::htmlLinhaColunas(
                    [50, 50],
                    'bottom',
                    [
                        '<p style="text-align:center;margin:0;">________________________</p>'
                            . '<p class="nome" style="text-align:center;margin:4px 0 0;font-weight:bold;">{{secretario_nome}}</p>'
                            . '<p class="cargo" style="text-align:center;margin:0;">Secretaria</p>',
                        '<p style="text-align:center;margin:0;">________________________</p>'
                            . '<p class="nome" style="text-align:center;margin:4px 0 0;font-weight:bold;">{{diretor_nome}}</p>'
                            . '<p class="cargo" style="text-align:center;margin:0;">Direção</p>',
                    ]
                ),
            ],
            [
                'id' => 'assinatura_resp',
                'label' => 'Assinatura do responsável',
                'icone' => 'fa-pen',
                'alvo' => 'rodape_html',
                'ajuda' => 'Responsável legal + Direção (autorizações).',
                'html' => self::htmlLinhaColunas(
                    [50, 50],
                    'bottom',
                    [
                        '<p style="text-align:center;margin:0;">________________________</p>'
                            . '<p class="nome" style="text-align:center;margin:4px 0 0;font-weight:bold;">{{resp_nome}}</p>'
                            . '<p class="cargo" style="text-align:center;margin:0;">Responsável legal</p>',
                        '<p style="text-align:center;margin:0;">________________________</p>'
                            . '<p class="nome" style="text-align:center;margin:4px 0 0;font-weight:bold;">{{diretor_nome}}</p>'
                            . '<p class="cargo" style="text-align:center;margin:0;">Direção</p>',
                    ]
                ),
            ],
        ];
    }

    /**
     * Linha de colunas estilo Elementor (tabela — CKEditor e Dompdf preservam).
     *
     * @param list<int> $larguras Soma deve ser 100
     * @param 'top'|'middle'|'bottom'|'topo'|'meio'|'base' $valign
     * @param list<string> $celulas HTML de cada coluna
     */
    public static function htmlLinhaColunas(array $larguras, string $valign = 'middle', array $celulas = []): string
    {
        $va = match ($valign) {
            'top', 'topo' => 'top',
            'bottom', 'base' => 'bottom',
            default => 'middle',
        };
        $tds = [];
        foreach (array_values($larguras) as $i => $w) {
            $w = max(1, min(100, (int) $w));
            $inner = trim((string) ($celulas[$i] ?? ''));
            if ($inner === '') {
                $inner = '<p>&nbsp;</p>';
            }
            $tds[] = '<td class="doc-col" style="width:' . $w . '%;vertical-align:' . $va
                . ';padding:8px 10px;border:none;border-color:transparent;">' . $inner . '</td>';
        }
        $cols = [];
        foreach (array_values($larguras) as $w) {
            $w = max(1, min(100, (int) $w));
            $cols[] = '<col style="width:' . $w . '%">';
        }
        return '<table class="doc-linha" width="100%" border="0" style="width:100%;border-collapse:collapse;table-layout:fixed;border:none;">'
            . '<colgroup>' . implode('', $cols) . '</colgroup><tbody><tr>'
            . implode('', $tds) . '</tr></tbody></table><p>&nbsp;</p>';
    }

    /**
     * Presets de estrutura (ícones de colunas, como no Elementor).
     *
     * @return list<array{id:string,label:string,cols:list<int>}>
     */
    public static function estruturasEditor(): array
    {
        return [
            ['id' => '100', 'label' => '1 coluna', 'cols' => [100]],
            ['id' => '50_50', 'label' => '50 / 50', 'cols' => [50, 50]],
            ['id' => '2col', 'label' => '2 colunas', 'cols' => [50, 50]],
            ['id' => '3col', 'label' => '3 colunas', 'cols' => [33, 34, 33]],
            ['id' => '4col', 'label' => '4 colunas', 'cols' => [25, 25, 25, 25]],
            ['id' => '25_75', 'label' => '25 / 75', 'cols' => [25, 75]],
            ['id' => '33_67', 'label' => '33 / 67', 'cols' => [33, 67]],
            ['id' => '40_60', 'label' => '40 / 60', 'cols' => [40, 60]],
            ['id' => '30_70', 'label' => '30 / 70', 'cols' => [30, 70]],
            ['id' => '60_40', 'label' => '60 / 40', 'cols' => [60, 40]],
            ['id' => '67_33', 'label' => '67 / 33', 'cols' => [67, 33]],
            ['id' => '75_25', 'label' => '75 / 25', 'cols' => [75, 25]],
        ];
    }

    /**
     * @return array{layout:list<array<string,mixed>>,conteudo:list<array<string,mixed>>,dados:list<array<string,mixed>>,tabelas:list<array<string,mixed>>,extras:list<array<string,mixed>>}
     */
    public static function catalogoElementosEditor(): array
    {
        $item = static fn (string $tipo, string $label, string $icone, string $ajuda = '') => [
            'tipo' => $tipo,
            'label' => $label,
            'icone' => $icone,
            'ajuda' => $ajuda,
        ];
        return [
            'layout' => self::estruturasEditor(),
            'conteudo' => [
                $item('titulo', 'Título', 'fa-heading'),
                $item('texto', 'Texto', 'fa-align-left'),
                $item('texto_rico', 'Texto rico', 'fa-pen-to-square'),
                $item('logo', 'Logo', 'fa-image', 'Logo da unidade ou da escola'),
                $item('imagem', 'Imagem', 'fa-photo-film'),
                $item('tabela', 'Tabela', 'fa-border-all', 'Grade editável: linhas, colunas e mesclas'),
            ],
            'dados' => [
                $item('dados_escola', 'Dados da escola', 'fa-building-columns'),
                $item('dados_aluno', 'Dados do aluno', 'fa-user-graduate'),
                $item('dados_responsavel', 'Dados do responsável', 'fa-user'),
                $item('dados_turma', 'Dados da turma', 'fa-users'),
                $item('boletim', 'Boletim', 'fa-table-list', 'Insere o layout de Boletim criado em Acadêmico → Boletim'),
                $item('frequencia', 'Frequência', 'fa-chart-pie'),
                $item('observacoes', 'Observações', 'fa-comment'),
                $item('assinaturas', 'Assinaturas', 'fa-signature'),
            ],
            'tabelas' => [
                $item('tabela_aluno', 'Tabela do aluno', 'fa-table'),
                $item('tabela_notas', 'Tabela de notas', 'fa-table-list'),
                $item('tabela_coletiva', 'Tabela coletiva (ata)', 'fa-table-cells'),
                $item('tabela_frequencia', 'Tabela de frequência', 'fa-calendar-check'),
                $item('historico', 'Histórico escolar', 'fa-scroll'),
                $item('resultado_final', 'Resultado final', 'fa-flag-checkered'),
            ],
            'extras' => [
                $item('linha', 'Linha divisória', 'fa-minus'),
                $item('espacador', 'Espaçador', 'fa-arrows-up-down'),
                $item('pagina', 'Número da página', 'fa-file-lines'),
                $item('quebra_pagina', 'Quebra de página', 'fa-file-circle-plus'),
                $item('qrcode', 'QR Code', 'fa-qrcode'),
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public static function estruturaVazia(string $formato = 'a4', string $orientacao = 'retrato', int $margem = 15): array
    {
        $pagina = [
            'size' => strtolower($formato) === 'a5' ? 'A5' : 'A4',
            'orientation' => $orientacao === 'paisagem' ? 'landscape' : 'portrait',
            'margin' => ['top' => $margem, 'right' => $margem, 'bottom' => $margem, 'left' => $margem],
        ];
        return [
            'version' => 1,
            'page' => $pagina,
            'header' => ['repeat' => true, 'sections' => []],
            'body' => ['sections' => [self::secaoPadrao([100], 'body')]],
            'footer' => ['repeat' => true, 'sections' => []],
        ];
    }

    /**
     * @param list<int> $larguras
     * @return array<string,mixed>
     */
    public static function secaoPadrao(array $larguras, string $role = 'body'): array
    {
        $cols = [];
        foreach ($larguras as $w) {
            $cols[] = [
                'id' => self::idEstrutura('c'),
                'width' => max(10, min(100, (int) $w)),
                'vAlign' => 'top',
                'elements' => [],
            ];
        }
        return [
            'id' => self::idEstrutura('s'),
            'type' => 'section',
            'role' => $role,
            'columns' => $cols,
        ];
    }

    /**
     * Layout visual pronto para o editor (boletim e modelos com “boletim” no código).
     *
     * @return array<string,mixed>|null
     */
    public static function estruturaSugeridaParaCodigo(string $codigo): ?array
    {
        return EstruturaDocumentosOficiais::paraCodigo($codigo);
    }

    /**
     * Boletim oficial: identificação, resultado, quadro de notas e duas assinaturas.
     *
     * @return array<string,mixed>
     */
    public static function estruturaSugeridaBoletim(): array
    {
        $est = self::estruturaVazia('a4', 'paisagem', 12);

        $cab = self::secaoPadrao([28, 72], 'header');
        $cab['columns'][0]['vAlign'] = 'middle';
        $cab['columns'][1]['vAlign'] = 'middle';
        $cab['columns'][0]['elements'][] = self::elementoEstrutura(
            'logo',
            ['width' => 180, 'align' => 'left', 'vAlign' => 'middle']
        );
        $cab['columns'][1]['elements'] = [
            self::elementoEstrutura(
                'titulo',
                ['text' => 'BOLETIM ESCOLAR', 'tag' => 'h1'],
                ['textAlign' => 'right', 'fontWeight' => 'bold']
            ),
            self::elementoEstrutura(
                'texto',
                ['text' => '{{aluno_nome}}'],
                ['textAlign' => 'right', 'fontSize' => 11]
            ),
            self::elementoEstrutura(
                'texto',
                ['text' => '{{turma_nome}} · {{serie}} · {{ano_letivo}}'],
                ['textAlign' => 'right', 'fontSize' => 9, 'color' => '#4b5563']
            ),
        ];
        $est['header']['sections'] = [$cab];

        $ident = self::secaoPadrao([100], 'body');
        $ident['columns'][0]['elements'][] = self::elementoEstrutura(
            'html',
            ['html' => self::htmlIdentificacaoBoletim()]
        );

        $notas = self::secaoPadrao([100], 'body');
        $notas['columns'][0]['elements'][] = self::elementoEstrutura(
            'tabela_notas',
            [],
            ['fontSize' => 8]
        );

        $obs = self::secaoPadrao([100], 'body');
        $obs['columns'][0]['elements'][] = self::elementoEstrutura('observacoes', [], [], true);

        $est['body']['sections'] = [$ident, $notas, $obs];

        $data = self::secaoPadrao([100], 'footer');
        $data['columns'][0]['elements'][] = self::elementoEstrutura(
            'texto',
            ['text' => '{{cidade_data}}.'],
            ['textAlign' => 'right', 'fontSize' => 10]
        );

        $htmlSec = '<p style="text-align:center;margin:16px 0 0;">________________________</p>'
            . '<p style="text-align:center;margin:4px 0 0;font-weight:bold;">{{secretario_nome}}</p>'
            . '<p style="text-align:center;margin:0;font-size:9pt;color:#4b5563;">Secretaria</p>';
        $htmlDir = '<p style="text-align:center;margin:16px 0 0;">________________________</p>'
            . '<p style="text-align:center;margin:4px 0 0;font-weight:bold;">{{diretor_nome}}</p>'
            . '<p style="text-align:center;margin:0;font-size:9pt;color:#4b5563;">Direção</p>';

        $ass = self::secaoPadrao([50, 50], 'footer');
        $ass['columns'][0]['vAlign'] = 'bottom';
        $ass['columns'][1]['vAlign'] = 'bottom';
        $ass['columns'][0]['elements'][] = self::elementoEstrutura('texto_rico', ['html' => $htmlSec], ['textAlign' => 'center']);
        $ass['columns'][1]['elements'][] = self::elementoEstrutura('texto_rico', ['html' => $htmlDir], ['textAlign' => 'center']);
        $est['footer']['sections'] = [$data, $ass];

        return $est;
    }

    /**
     * @param array<string,mixed> $props
     * @param array<string,mixed> $style
     * @return array<string,mixed>
     */
    public static function elementoEstrutura(string $tipo, array $props = [], array $style = [], bool $ocultarVazio = false): array
    {
        $el = [
            'id' => self::idEstrutura('e'),
            'type' => $tipo,
            'props' => $props,
            'style' => $style,
        ];
        if ($ocultarVazio) {
            $el['hideIfEmpty'] = true;
        }
        return $el;
    }

    /**
     * Quadro de notas no formato da ficha (bimestres + final, nota e falta).
     * O tamanho do texto herda do bloco no editor (Propriedades → Tamanho).
     *
     * @param list<string> $periodos
     * @param list<array{componente?:string,celulas?:list<array{nota?:string,falta?:string}>}> $linhas
     */
    public static function htmlQuadroNotas(array $periodos, array $linhas): string
    {
        $periodos = array_values($periodos);
        if ($periodos === []) {
            $periodos = ['1º Bimestre', '2º Bimestre', '3º Bimestre', '4º Bimestre', 'FINAL'];
        }
        $nPer = count($periodos);
        $extras = [];
        $rotulosExtra = ['rec' => 'Rec', 'resultado' => 'Resultado final', 'situacao' => 'Situação', 'aprovado' => 'Aprovado'];
        foreach ($rotulosExtra as $chaveExtra => $tituloExtra) {
            foreach ($linhas as $rowExtra) {
                if (is_array($rowExtra) && array_key_exists($chaveExtra, $rowExtra)) {
                    $extras[] = ['chave' => $chaveExtra, 'titulo' => $tituloExtra];
                    break;
                }
            }
        }
        $colspan = 1 + ($nPer * 2) + count($extras);
        $ehColunaFinal = static function (int $i) use ($periodos): bool {
            $rotulo = mb_strtolower(trim((string) ($periodos[$i] ?? '')), 'UTF-8');

            return $rotulo === 'final';
        };

        $nExtra = count($extras);
        $larguraComp = $nExtra > 0 ? 22 : 34;
        $largurasExtra = ['rec' => 8, 'resultado' => 14, 'situacao' => 12, 'aprovado' => 10];
        $resto = 100 - $larguraComp;
        foreach ($extras as $extra) {
            $resto -= $largurasExtra[$extra['chave']] ?? 10;
        }
        $larguraNota = $nPer > 0 ? ($resto / ($nPer * 2)) : 8;
        $colgroup = '<colgroup><col class="comp" style="width:' . $larguraComp . '%">';
        for ($i = 0; $i < $nPer * 2; $i++) {
            $colgroup .= '<col style="width:' . number_format($larguraNota, 2, '.', '') . '%">';
        }
        foreach ($extras as $extra) {
            $colgroup .= '<col class="' . $extra['chave'] . '" style="width:' . ($largurasExtra[$extra['chave']] ?? 10) . '%">';
        }
        $colgroup .= '</colgroup>';
        $html = '<table class="quadro-notas dados">' . $colgroup . '<thead><tr>'
            . self::thQuadro('Componente', ' class="comp" rowspan="2" style="width:' . $larguraComp . '%"', '#9ca3af');
        foreach ($periodos as $i => $rotulo) {
            $final = $ehColunaFinal((int) $i);
            $html .= self::thQuadro(
                htmlspecialchars((string) $rotulo, ENT_QUOTES, 'UTF-8'),
                ' colspan="2"' . ($final ? ' class="final"' : ''),
                $final ? '#6b7280' : '#9ca3af'
            );
        }
        foreach ($extras as $extra) {
            $html .= self::thQuadro(
                htmlspecialchars($extra['titulo'], ENT_QUOTES, 'UTF-8'),
                ' class="' . $extra['chave'] . '" rowspan="2"',
                '#9ca3af'
            );
        }
        $html .= '</tr><tr>';
        for ($i = 0; $i < $nPer; $i++) {
            $final = $ehColunaFinal($i);
            $cls = $final ? ' class="final"' : '';
            $bg = $final ? '#6b7280' : '#9ca3af';
            $html .= self::thQuadro('Nota', $cls, $bg) . self::thQuadro('Falta', $cls, $bg);
        }
        $html .= '</tr></thead><tbody>';

        if ($linhas === []) {
            $html .= '<tr><td colspan="' . $colspan . '">Sem notas lançadas neste boletim.</td></tr>';
        } else {
            $linhaIdx = 0;
            foreach ($linhas as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $zebra = ($linhaIdx % 2 === 1);
                $html .= '<tr' . ($zebra ? ' class="zebra"' : '') . '>'
                    . '<td class="comp"' . ($zebra ? ' bgcolor="#f8fafc" style="background-color:#f8fafc;"' : '') . '>'
                    . htmlspecialchars((string) ($row['componente'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
                $celulas = is_array($row['celulas'] ?? null) ? $row['celulas'] : [];
                for ($i = 0; $i < $nPer; $i++) {
                    $c = is_array($celulas[$i] ?? null) ? $celulas[$i] : [];
                    $nota = trim((string) ($c['nota'] ?? '')) !== '' ? (string) $c['nota'] : '—';
                    $falta = trim((string) ($c['falta'] ?? '')) !== '' ? (string) $c['falta'] : '—';
                    $final = $ehColunaFinal($i);
                    $tdBg = $final ? '#eef2f7' : ($zebra ? '#f8fafc' : '#ffffff');
                    $cls = 'num' . ($final ? ' final' : '');
                    $tdAttr = ' class="' . $cls . '" bgcolor="' . $tdBg . '" style="background-color:' . $tdBg . ';"';
                    $html .= '<td' . $tdAttr . '>' . htmlspecialchars($nota, ENT_QUOTES, 'UTF-8') . '</td>'
                        . '<td' . $tdAttr . '>' . htmlspecialchars($falta, ENT_QUOTES, 'UTF-8') . '</td>';
                }
                if ($extras !== []) {
                    foreach ($extras as $extra) {
                        $textoExtra = trim((string) ($row[$extra['chave']] ?? ''));
                        if ($textoExtra === '') {
                            $textoExtra = $extra['chave'] === 'situacao' || $extra['chave'] === 'aprovado' ? '-' : '—';
                        }
                        $html .= '<td class="num ' . $extra['chave'] . '" bgcolor="' . ($zebra ? '#f8fafc' : '#ffffff') . '" style="background-color:' . ($zebra ? '#f8fafc' : '#ffffff') . ';">'
                            . htmlspecialchars($textoExtra, ENT_QUOTES, 'UTF-8') . '</td>';
                    }
                }
                $html .= '</tr>';
                $linhaIdx++;
            }
        }

        return $html . '</tbody></table>';
    }

    private static function thQuadro(string $html, string $attrs = '', string $bg = '#9ca3af'): string
    {
        $cor = ($bg === '#6b7280') ? '#fff' : '#111';
        return '<th' . $attrs . ' bgcolor="' . $bg . '" style="background-color:' . $bg . ';color:' . $cor . ';">' . $html . '</th>';
    }

    public static function htmlIdentificacaoBoletim(): string
    {
        $lab = static fn (string $r): string => '<td class="label" bgcolor="#9ca3af" style="background-color:#9ca3af;color:#111;font-weight:bold;">' . $r . '</td>';

        return '<table class="ident-boletim dados">'
            . '<tr>'
            . $lab('Aluno(a)') . '<td>{{aluno_nome}}</td>'
            . $lab('Turma') . '<td>{{turma_nome}}</td>'
            . $lab('Série') . '<td>{{serie}}</td>'
            . $lab('Ano') . '<td>{{ano_letivo}}</td>'
            . '</tr><tr>'
            . $lab('Código') . '<td>{{aluno_codigo}}</td>'
            . $lab('RA') . '<td>{{aluno_ra}}</td>'
            . $lab('Situação') . '<td>{{situacao_final}}</td>'
            . $lab('Frequência') . '<td>{{frequencia_percentual}}</td>'
            . $lab('Período') . '<td>{{periodo_label}}</td>'
            . '</tr></table>';
    }

    public static function htmlQuadroNotasAmostra(): string
    {
        $nf = static fn (string $n, string $f): array => ['nota' => $n, 'falta' => $f];
        $vazio = [$nf('—', '—'), $nf('—', '—'), $nf('—', '—')];
        $linhas = [
            ['componente' => 'Língua Portuguesa', 'celulas' => array_merge([$nf('7,0', '8')], $vazio, [$nf('7,0', '8')])],
            ['componente' => 'Matemática', 'celulas' => array_merge([$nf('7,0', '2')], $vazio, [$nf('7,0', '2')])],
            ['componente' => 'Língua Inglesa', 'celulas' => array_merge([$nf('7,0', '8')], $vazio, [$nf('7,0', '8')])],
            ['componente' => 'História', 'celulas' => array_merge([$nf('7,5', '—')], $vazio, [$nf('7,5', '—')])],
            ['componente' => 'Geografia', 'celulas' => array_merge([$nf('8,0', '2')], $vazio, [$nf('8,0', '2')])],
            ['componente' => 'Física', 'celulas' => array_merge([$nf('5,5', '8')], $vazio, [$nf('5,5', '8')])],
            ['componente' => 'Química', 'celulas' => array_merge([$nf('6,0', '2')], $vazio, [$nf('6,0', '2')])],
            ['componente' => 'Biologia', 'celulas' => array_merge([$nf('9,0', '8')], $vazio, [$nf('9,0', '8')])],
            ['componente' => 'Redação', 'celulas' => array_merge([$nf('8,5', '—')], $vazio, [$nf('8,5', '—')])],
            ['componente' => 'Educação Física', 'celulas' => array_merge([$nf('10,0', '2')], $vazio, [$nf('10,0', '2')])],
            ['componente' => 'Sociologia', 'celulas' => array_merge([$nf('9,5', '8')], $vazio, [$nf('9,5', '8')])],
            ['componente' => 'Filosofia', 'celulas' => array_merge([$nf('8,0', '2')], $vazio, [$nf('8,0', '2')])],
            ['componente' => 'Arte', 'celulas' => array_merge([$nf('9,5', '8')], $vazio, [$nf('9,5', '8')])],
        ];

        return self::htmlQuadroNotas(
            ['1º Bimestre', '2º Bimestre', '3º Bimestre', '4º Bimestre', 'FINAL'],
            $linhas
        );
    }

    /**
     * Mesmo quadro do editor (bimestres + final, nota e falta).
     * A falta por bimestre nem sempre existe: o total vai na coluna final.
     *
     * @param list<array<string,mixed>> $linhas
     */
    public static function htmlQuadroDeLinhasBimestrais(array $linhas, int $quantidade = 4, string $rotulo = 'Bimestre', string $prefixo = 'b'): string
    {
        $fmt = static function (mixed $v): string {
            if ($v === null || $v === '') {
                return '—';
            }
            if (is_numeric($v)) {
                return number_format((float) $v, 1, ',', '.');
            }
            $txt = trim((string) $v);
            return $txt !== '' ? $txt : '—';
        };
        $montadas = [];
        foreach ($linhas as $row) {
            if (!is_array($row)) {
                continue;
            }
            $nome = trim((string) ($row['materia_nome'] ?? $row['componente'] ?? $row['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $faltasBruto = $row['faltas'] ?? null;
            if ($faltasBruto === null || $faltasBruto === '') {
                $faltas = '—';
            } elseif (is_numeric($faltasBruto)) {
                $faltas = (string) (int) round((float) $faltasBruto);
            } else {
                $faltas = trim((string) $faltasBruto);
                if ($faltas === '') {
                    $faltas = '—';
                }
            }
            $quantidade = max(1, min(4, $quantidade));
            $prefixo = in_array($prefixo, ['b', 't', 's'], true) ? $prefixo : 'b';
            $celulas = [];
            for ($b = 1; $b <= $quantidade; $b++) {
                $celulas[] = ['nota' => $fmt($row[$prefixo . $b] ?? $row['b' . $b] ?? null), 'falta' => '—'];
            }
            $celulas[] = [
                'nota' => $fmt($row['media_final'] ?? $row['media'] ?? null),
                'falta' => $faltas,
            ];
            $montadas[] = ['componente' => $nome, 'celulas' => $celulas];
        }

        $cabecalhos = [];
        for ($b = 1; $b <= $quantidade; $b++) {
            $cabecalhos[] = $b . 'º ' . $rotulo;
        }
        $cabecalhos[] = 'FINAL';

        return self::htmlQuadroNotas(
            $cabecalhos,
            $montadas
        );
    }

    public static function htmlHistoricoAmostra(): string
    {
        $linhas = [
            ['2022', '6º Ano', 'EMEF Exemplo', 'Ribeirão Preto/SP', 'Aprovado', '800 h'],
            ['2023', '7º Ano', 'EMEF Exemplo', 'Ribeirão Preto/SP', 'Aprovado', '800 h'],
            ['2024', '8º Ano', 'Colégio Almeida Garrett', 'Ribeirão Preto/SP', 'Aprovado', '1.000 h'],
            ['2025', '9º Ano', 'Colégio Almeida Garrett', 'Ribeirão Preto/SP', 'Aprovado', '1.000 h'],
        ];
        $html = '<table class="dados"><thead><tr>'
            . '<th>Ano</th><th>Série</th><th>Estabelecimento</th><th>Município</th><th>Resultado</th><th>CH</th>'
            . '</tr></thead><tbody>';
        foreach ($linhas as $celulas) {
            $html .= '<tr>';
            foreach ($celulas as $celula) {
                $html .= '<td>' . htmlspecialchars($celula, ENT_QUOTES, 'UTF-8') . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</tbody></table>';
    }

    public static function htmlAtaAmostra(): string
    {
        $alunos = [
            'Maria Eduarda Silva',
            'João Pedro Almeida',
            'Ana Beatriz Costa',
            'Lucas Henrique Dias',
            'Sofia Martins',
            'Pedro Henrique Lima',
        ];
        $html = '<table class="dados ata"><colgroup>'
            . '<col style="width:5%"><col style="width:11%"><col style="width:22%">'
            . '<col style="width:5.25%"><col style="width:5.25%"><col style="width:5.25%"><col style="width:5.25%">'
            . '<col style="width:5.25%"><col style="width:5.25%"><col style="width:5.25%"><col style="width:5.25%">'
            . '<col style="width:8%"><col style="width:12%">'
            . '</colgroup><thead><tr>'
            . '<th>Nº</th><th>RA</th><th>Nome do aluno</th>'
            . '<th>BIO</th><th>FIS</th><th>GEO</th><th>HIS</th><th>LPO</th><th>MAT</th><th>QUI</th><th>SOC</th>'
            . '<th>Freq.</th><th>Resultado</th>'
            . '</tr></thead><tbody>';
        $notas = ['7,4', '7,6', '7,5', '7,7', '7,4', '7,4', '7,7', '7,2'];
        foreach ($alunos as $i => $nome) {
            $html .= '<tr><td>' . ($i + 1) . '</td><td>ET25' . (100 + $i) . '</td><td>'
                . htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') . '</td>';
            foreach ($notas as $nota) {
                $html .= '<td>' . $nota . '</td>';
            }
            $html .= '<td>95%</td><td>Aprovado</td></tr>';
        }

        return $html . '</tbody></table>';
    }

    public static function idEstrutura(string $prefixo = 'n'): string
    {
        try {
            $rand = bin2hex(random_bytes(4));
        } catch (\Throwable $e) {
            $rand = (string) mt_rand(100000, 999999);
        }
        return $prefixo . '_' . $rand;
    }

    public static function rotuloSexo(string $sexo): string
    {
        return match (strtoupper(trim($sexo))) {
            'F' => 'Feminino',
            'M' => 'Masculino',
            'N' => 'Neutro / outro',
            default => $sexo !== '' ? $sexo : '—',
        };
    }

    /**
     * Todos os placeholders, agrupados. Chaves que ainda não estiverem em nenhum
     * grupo entram em “Outros” — a lista da lateral nunca fica incompleta.
     *
     * @return array<string,array{label:string,chaves:list<string>}>
     */
    public static function gruposPlaceholders(): array
    {
        $grupos = [
            'documento' => [
                'label' => 'Documento',
                'chaves' => [
                    'titulo', 'doc_rotulo', 'numero', 'ano', 'data_hoje', 'cidade_data',
                    'diretor_nome', 'secretario_nome', 'assinante_nome', 'assinante_cargo',
                    'documento_assinatura', 'observacoes', 'info_pertinente', 'info_pertinente_html',
                    'pagina', 'total_paginas',
                ],
            ],
            'escola' => [
                'label' => 'Escola',
                'chaves' => [
                    'escola_nome', 'escola_cnpj', 'escola_cnpj_numero', 'escola_endereco',
                    'escola_email', 'escola_inep', 'escola_logradouro', 'escola_numero', 'escola_bairro', 'escola_cep', 'escola_uf', 'escola_docs', 'escola_origem', 'logo_html', 'razao_social', 'cnpj_layout',
                    'rodape_unidades', 'escola_telefone', 'escola_municipio', 'escola_nre',
                    'entidade_mantenedora',
                ],
            ],
            'aluno' => [
                'label' => 'Aluno',
                'chaves' => [
                    'aluno_nome', 'aluno_nome_civil', 'aluno_foto_html', 'aluno_filiacao', 'aluno_naturalidade', 'aluno_nacionalidade', 'aluno_cpf', 'aluno_rg', 'aluno_cpf_frase', 'aluno_data_nasc',
                    'aluno_nasc_frase', 'aluno_email', 'aluno_telefone', 'aluno_endereco',
                    'aluno_cidade', 'aluno_nome_mae', 'aluno_nome_pai', 'aluno_bairro', 'aluno_cep', 'aluno_uf', 'aluno_codigo', 'aluno_ra', 'matricula_numero', 'aluno_sexo', 'aluno_pais',
                ],
            ],
            'responsavel' => [
                'label' => 'Responsáveis',
                'chaves' => [
                    'resp_nome', 'resp_cpf', 'resp_rg', 'resp_email', 'resp_telefone', 'resp_celular',
                    'resp_parentesco', 'resp_endereco', 'resp_bairro', 'resp_cep', 'resp_cidade',
                    'resp_estado_civil', 'responsaveis_html',
                    'se_resp2', 'resp2_nome', 'resp2_cpf', 'resp2_rg', 'resp2_email', 'resp2_telefone',
                    'resp2_celular', 'resp2_parentesco', 'resp2_endereco', 'resp2_bairro', 'resp2_cep',
                    'resp2_cidade', 'resp2_estado_civil',
                    'se_resp_fin', 'resp_fin_nome', 'resp_fin_cpf', 'resp_fin_rg', 'resp_fin_email',
                    'resp_fin_telefone', 'resp_fin_celular', 'resp_fin_endereco', 'resp_fin_bairro',
                    'resp_fin_cep', 'resp_fin_cidade',
                ],
            ],
            'turma' => [
                'label' => 'Turma / matrícula',
                'chaves' => [
                    'turma_nome', 'turma_frase', 'serie', 'ano_letivo', 'curso_nome',
                    'organizacao', 'numero_chamada',
                    'situacao_matricula', 'data_entrada', 'data_saida', 'tipo_matricula',
                    'periodo_label', 'periodo_nome', 'periodo_inicio', 'periodo_fim',
                ],
            ],
            'autorizacao' => [
                'label' => 'Autorização / comparecimento',
                'chaves' => [
                    'data_comparecimento', 'periodo_texto', 'periodo_texto_frase', 'data_evento',
                    'aut_horario', 'aut_motivo', 'aut_nome_autorizado', 'aut_documento',
                    'aut_parentesco', 'aut_local', 'aut_hora_saida', 'aut_hora_retorno', 'aut_finalidade',
                ],
            ],
            'academico' => [
                'label' => 'Notas / frequência / resultados',
                'chaves' => [
                    'quadro_notas_html', 'componentes_serie_html', 'frequencia_html', 'frequencia_percentual', 'historico_html',
                    'tabela_html', 'situacao_final', 'situacao_periodo_html', 'titulo_relatorio', 'total_alunos',
                    'total_homologados', 'total_pendencias', 'etapa', 'turno',
                    'carga_horaria_total', 'proxima_serie', 'dias_letivos',
                    'conselho_label', 'ata_totais', 'data_extenso', 'codigo_validacao',
                ],
            ],
            'contrato' => [
                'label' => 'Contrato / valores',
                'chaves' => [
                    'valor_anuidade', 'valor_parcela', 'valor_liquido_parcela', 'valor_primeira_parcela',
                    'desconto_primeira', 'desconto_primeira_obs', 'valor_liquido_primeira',
                    'qtd_parcelas_primeira', 'valor_mensalidades_liq', 'desconto_parcela', 'num_parcelas',
                    'data_rematricula', 'pagante_modo',
                    'pagante1_nome', 'pagante1_cpf', 'pagante1_percentual',
                    'pagante2_nome', 'pagante2_cpf', 'pagante2_percentual',
                    'pagante3_nome', 'pagante3_cpf', 'pagante3_percentual',
                    'desc1_nome', 'desc1_valor', 'desc2_nome', 'desc2_valor',
                    'desc3_nome', 'desc3_valor', 'desc4_nome', 'desc4_valor',
                ],
            ],
        ];

        $usadas = [];
        foreach ($grupos as $grupo) {
            foreach ($grupo['chaves'] as $chave) {
                $usadas[$chave] = true;
            }
        }
        $resto = [];
        foreach (array_keys(self::PLACEHOLDERS) as $chave) {
            if (!isset($usadas[$chave])) {
                $resto[] = $chave;
            }
        }
        if ($resto !== []) {
            $grupos['outros'] = [
                'label' => 'Outros',
                'chaves' => $resto,
            ];
        }

        return $grupos;
    }

    public static function categoriaDoCodigo(string $codigo): string
    {
        $codigo = strtolower(trim($codigo));
        if (str_contains($codigo, '_aut_') || str_starts_with($codigo, 'declaracao_aut_')) {
            return 'autorizacao';
        }
        if (str_starts_with($codigo, 'declaracao_')) {
            return 'declaracao';
        }
        if (str_starts_with($codigo, 'contrato_')) {
            return 'contrato';
        }
        if (str_starts_with($codigo, 'resultado_') || str_starts_with($codigo, 'vida_escolar_')) {
            return 'oficial';
        }
        return 'outro';
    }

    /** CSS/estilo do PDF: contratos ficam simples; o restante usa o visual de declaração. */
    public static function estiloDoModelo(array $modelo): string
    {
        return self::categoriaDoCodigo((string) ($modelo['codigo'] ?? '')) === 'contrato'
            ? 'simples'
            : 'declaracao';
    }

    public function schemaReady(): bool
    {
        try {
            return (bool) $this->db->fetch("SHOW TABLES LIKE 'secretaria_modelos_documentos'");
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function listar(bool $somenteAtivos = false): array
    {
        if (!$this->schemaReady()) {
            return [];
        }
        $sql = 'SELECT id, codigo, nome, descricao, ativo, updated_at';
        if ($this->temColuna('orientacao')) {
            $sql .= ', orientacao';
        }
        if ($this->temColuna('formato_papel')) {
            $sql .= ', formato_papel';
        }
        if ($this->temColuna('usar_layout_padrao')) {
            $sql .= ', usar_layout_padrao';
        }
        $sql .= ' FROM secretaria_modelos_documentos';
        if ($somenteAtivos) {
            $sql .= ' WHERE ativo = 1';
        }
        $sql .= ' ORDER BY nome ASC';
        return $this->db->fetchAll($sql) ?: [];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listarPorCategoria(string $categoria, bool $somenteAtivos = false): array
    {
        $todos = $this->listar($somenteAtivos);
        $categoria = strtolower(trim($categoria));
        if ($categoria === '' || $categoria === 'todos') {
            return $todos;
        }
        $out = [];
        foreach ($todos as $row) {
            if (self::categoriaDoCodigo((string) ($row['codigo'] ?? '')) === $categoria) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /** Modelos de declaração (código declaracao_*). */
    public function listarDeclaracoes(bool $somenteAtivos = true): array
    {
        if (!$this->schemaReady()) {
            return [];
        }
        $sql = "SELECT id, codigo, nome, descricao, ativo, updated_at";
        if ($this->temColuna('usar_layout_padrao')) {
            $sql .= ', usar_layout_padrao';
        }
        $sql .= " FROM secretaria_modelos_documentos WHERE codigo LIKE 'declaracao\\_%' ESCAPE '\\\\'";
        if ($somenteAtivos) {
            $sql .= ' AND ativo = 1';
        }
        $sql .= ' ORDER BY nome ASC';
        return $this->db->fetchAll($sql) ?: [];
    }

    /**
     * Modelos que NÃO são declaração/autorização (ex.: contrato_matricula).
     * Evita duplicar a lista de Gestão Escolar → Declarações.
     */
    public function listarExcetoDeclaracoes(bool $somenteAtivos = false): array
    {
        if (!$this->schemaReady()) {
            return [];
        }
        $sql = "SELECT id, codigo, nome, descricao, ativo, updated_at";
        if ($this->temColuna('orientacao')) {
            $sql .= ', orientacao';
        }
        $sql .= " FROM secretaria_modelos_documentos WHERE codigo NOT LIKE 'declaracao\\_%' ESCAPE '\\\\'";
        if ($somenteAtivos) {
            $sql .= ' AND ativo = 1';
        }
        $sql .= ' ORDER BY nome ASC';
        return $this->db->fetchAll($sql) ?: [];
    }

    /**
     * Agrupa modelos de declaração: declaracao | autorizacao | documento.
     *
     * @param list<array<string,mixed>> $modelos
     * @return array{declaracao:list,autorizacao:list,documento:list}
     */
    public static function agruparDeclaracoes(array $modelos): array
    {
        $out = ['declaracao' => [], 'autorizacao' => [], 'documento' => []];
        foreach ($modelos as $m) {
            $codigo = (string) ($m['codigo'] ?? '');
            if (str_contains($codigo, '_aut_') || str_starts_with($codigo, 'declaracao_aut_')) {
                $out['autorizacao'][] = $m;
            } elseif (in_array($codigo, ['declaracao_ficha_matricula', 'declaracao_historico'], true)
                || str_contains($codigo, '_ficha_')
                || str_contains($codigo, '_historico')
            ) {
                $out['documento'][] = $m;
            } else {
                $out['declaracao'][] = $m;
            }
        }
        return $out;
    }

    public function layoutPadraoReady(): bool
    {
        try {
            return (bool) $this->db->fetch("SHOW TABLES LIKE 'secretaria_declaracoes_layouts'");
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @return array<string,mixed> */
    public function getLayoutPadrao(): array
    {
        $vazio = [
            'id' => 1,
            'cabecalho_html' => '',
            'rodape_html' => '',
            'imagem_cabecalho' => null,
            'imagem_rodape' => null,
            'razao_social' => null,
            'cnpj' => null,
            'unidade_assinatura_id' => null,
            'cargo_assinante' => 'direcao',
            'assinante_nome' => null,
        ];
        if (!$this->layoutPadraoReady()) {
            return $vazio;
        }
        $row = $this->db->fetch('SELECT * FROM secretaria_declaracoes_layouts WHERE id = 1 LIMIT 1');
        return $row ?: $vazio;
    }

    /**
     * Resolve nome/cargo da assinatura a partir do layout + unidade.
     *
     * @param array<string,mixed> $layout
     * @param array<string,mixed>|null $unidade
     * @return array{nome:string,cargo:string,cargo_codigo:string}
     */
    public function resolverAssinaturaLayout(array $layout, ?array $unidade = null): array
    {
        $cargoCodigo = strtolower(trim((string) ($layout['cargo_assinante'] ?? 'direcao')));
        if (!isset(self::CARGOS_ASSINANTE[$cargoCodigo])) {
            $cargoCodigo = 'direcao';
        }
        $cargoLabel = self::CARGOS_ASSINANTE[$cargoCodigo];

        $nome = trim((string) ($layout['assinante_nome'] ?? ''));
        if ($nome === '' && is_array($unidade)) {
            if ($cargoCodigo === 'secretaria') {
                $nome = trim((string) ($unidade['secretario_nome'] ?? ''));
            } elseif ($cargoCodigo === 'coordenacao') {
                $nome = trim((string) ($unidade['coordenador_nome'] ?? $unidade['coordenacao_nome'] ?? ''));
            } else {
                $nome = trim((string) ($unidade['diretor_nome'] ?? ''));
            }
        }

        return [
            'nome' => $nome,
            'cargo' => $cargoLabel,
            'cargo_codigo' => $cargoCodigo,
        ];
    }

    /**
     * @param array<string,mixed> $data
     */
    public function salvarLayoutPadrao(array $data, ?array $user = null): void
    {
        if (!$this->layoutPadraoReady()) {
            throw new \RuntimeException('Tabela declaracoes_layout_padrao indisponível. Execute a migration.');
        }
        $cargo = strtolower(trim((string) ($data['cargo_assinante'] ?? 'direcao')));
        if (!isset(self::CARGOS_ASSINANTE[$cargo])) {
            $cargo = 'direcao';
        }
        $unidadeId = (int) ($data['unidade_assinatura_id'] ?? 0);
        if ($unidadeId > 0) {
            try {
                $unidadeOk = (new \App\Models\Education\SchoolUnit())->findById($unidadeId);
                if (!$unidadeOk) {
                    $unidadeId = 0;
                }
            } catch (\Throwable $e) {
                $unidadeId = 0;
            }
        }
        $payload = [
            'cabecalho_html' => (string) ($data['cabecalho_html'] ?? ''),
            'rodape_html' => (string) ($data['rodape_html'] ?? ''),
            'razao_social' => trim((string) ($data['razao_social'] ?? '')) ?: null,
            'cnpj' => trim((string) ($data['cnpj'] ?? '')) ?: null,
            'unidade_assinatura_id' => $unidadeId > 0 ? $unidadeId : null,
            'cargo_assinante' => $cargo,
            'assinante_nome' => trim((string) ($data['assinante_nome'] ?? '')) ?: null,
            'atualizado_por' => $user['id'] ?? null,
        ];
        if (array_key_exists('imagem_cabecalho', $data)) {
            $payload['imagem_cabecalho'] = ($data['imagem_cabecalho'] !== null && $data['imagem_cabecalho'] !== '')
                ? (string) $data['imagem_cabecalho'] : null;
        }
        if (array_key_exists('imagem_rodape', $data)) {
            $payload['imagem_rodape'] = ($data['imagem_rodape'] !== null && $data['imagem_rodape'] !== '')
                ? (string) $data['imagem_rodape'] : null;
        }

        $temAssinatura = $this->temColunaLayout('unidade_assinatura_id');

        $exist = $this->db->fetch('SELECT id FROM secretaria_declaracoes_layouts WHERE id = 1 LIMIT 1');
        if ($exist) {
            $sets = 'cabecalho_html = ?, rodape_html = ?, razao_social = ?, cnpj = ?, atualizado_por = ?';
            $params = [
                $payload['cabecalho_html'],
                $payload['rodape_html'],
                $payload['razao_social'],
                $payload['cnpj'],
                $payload['atualizado_por'],
            ];
            if ($temAssinatura) {
                $sets .= ', unidade_assinatura_id = ?, cargo_assinante = ?, assinante_nome = ?';
                $params[] = $payload['unidade_assinatura_id'];
                $params[] = $payload['cargo_assinante'];
                $params[] = $payload['assinante_nome'];
            }
            if (array_key_exists('imagem_cabecalho', $payload)) {
                $sets .= ', imagem_cabecalho = ?';
                $params[] = $payload['imagem_cabecalho'];
            }
            if (array_key_exists('imagem_rodape', $payload)) {
                $sets .= ', imagem_rodape = ?';
                $params[] = $payload['imagem_rodape'];
            }
            $this->db->update("UPDATE secretaria_declaracoes_layouts SET {$sets} WHERE id = 1", $params);
            return;
        }
        if ($temAssinatura) {
            $this->db->insert(
                'INSERT INTO secretaria_declaracoes_layouts
                    (id, cabecalho_html, rodape_html, imagem_cabecalho, imagem_rodape, razao_social, cnpj,
                     unidade_assinatura_id, cargo_assinante, assinante_nome, atualizado_por)
                 VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $payload['cabecalho_html'],
                    $payload['rodape_html'],
                    $payload['imagem_cabecalho'] ?? null,
                    $payload['imagem_rodape'] ?? null,
                    $payload['razao_social'],
                    $payload['cnpj'],
                    $payload['unidade_assinatura_id'],
                    $payload['cargo_assinante'],
                    $payload['assinante_nome'],
                    $payload['atualizado_por'],
                ]
            );
            return;
        }
        $this->db->insert(
            'INSERT INTO secretaria_declaracoes_layouts
                (id, cabecalho_html, rodape_html, imagem_cabecalho, imagem_rodape, razao_social, cnpj, atualizado_por)
             VALUES (1, ?, ?, ?, ?, ?, ?, ?)',
            [
                $payload['cabecalho_html'],
                $payload['rodape_html'],
                $payload['imagem_cabecalho'] ?? null,
                $payload['imagem_rodape'] ?? null,
                $payload['razao_social'],
                $payload['cnpj'],
                $payload['atualizado_por'],
            ]
        );
    }

    /**
     * Aplica cabeçalho/rodapé/imagens do layout padrão quando o modelo herda.
     *
     * @param array<string,mixed> $modelo
     * @return array<string,mixed>
     */
    public function aplicarLayoutPadraoNoModelo(array $modelo): array
    {
        $usar = false;
        if ($this->temColuna('usar_layout_padrao')) {
            $usar = (int) ($modelo['usar_layout_padrao'] ?? 0) === 1;
        } elseif (self::isModeloDeclaracao($modelo)) {
            $usar = true;
        }
        if (!$usar || !$this->layoutPadraoReady()) {
            return $modelo;
        }
        $layout = $this->getLayoutPadrao();
        $cabModelo = (string) ($modelo['cabecalho_html'] ?? '');
        $rodModelo = (string) ($modelo['rodape_html'] ?? '');
        $cabLayout = trim((string) ($layout['cabecalho_html'] ?? ''));
        $rodLayout = trim((string) ($layout['rodape_html'] ?? ''));
        // Só preenche cabeçalho/rodapé vazios. O HTML montado no modelo é o que sai no PDF.
        if ($cabLayout !== '' && $this->htmlEditorVazio($cabModelo)) {
            $modelo['cabecalho_html'] = $cabLayout;
        }
        if ($rodLayout !== '' && $this->htmlEditorVazio($rodModelo)) {
            $modelo['rodape_html'] = $rodLayout;
        }
        if (!empty($layout['imagem_cabecalho']) && trim((string) ($modelo['imagem_cabecalho'] ?? '')) === '') {
            $modelo['imagem_cabecalho'] = $layout['imagem_cabecalho'];
        }
        if (!empty($layout['imagem_rodape']) && trim((string) ($modelo['imagem_rodape'] ?? '')) === '') {
            $modelo['imagem_rodape'] = $layout['imagem_rodape'];
        }
        $modelo['_layout_razao_social'] = (string) ($layout['razao_social'] ?? '');
        $modelo['_layout_cnpj'] = (string) ($layout['cnpj'] ?? '');
        $modelo['_layout_unidade_assinatura_id'] = (int) ($layout['unidade_assinatura_id'] ?? 0);
        $modelo['_layout_cargo_assinante'] = (string) ($layout['cargo_assinante'] ?? 'direcao');
        $modelo['_layout_assinante_nome'] = (string) ($layout['assinante_nome'] ?? '');
        return $modelo;
    }

    private function htmlEditorVazio(string $html): bool
    {
        if (preg_match('/<(img|svg|table|hr|figure)\b/i', $html) === 1) {
            return false;
        }
        $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = str_replace("\xC2\xA0", ' ', $texto);
        return trim($texto) === '';
    }

    /**
     * @param array<string,mixed> $modelo
     * @return array<string,mixed>
     */
    public function estruturaDoModelo(array $modelo): array
    {
        $raw = trim((string) ($modelo['estrutura_json'] ?? ''));
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['body'])) {
                $decoded = LayoutsHistoricoEscolar::revisarTextos($decoded, (string) ($modelo['codigo'] ?? ''));
                return $this->normalizarEstrutura($decoded, $modelo);
            }
        }
        $sugerida = self::estruturaSugeridaParaCodigo((string) ($modelo['codigo'] ?? ''));
        if (is_array($sugerida)) {
            return $this->normalizarEstrutura($sugerida, $modelo);
        }
        return $this->estruturaAPartirDeHtml($modelo);
    }

    public function modeloTemEstruturaVisual(array $modelo): bool
    {
        $raw = trim((string) ($modelo['estrutura_json'] ?? ''));
        if ($raw === '') {
            return false;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) && isset($decoded['body']);
    }

    /**
     * @param array<string,mixed> $estrutura
     * @param array<string,mixed> $modelo
     * @return array<string,mixed>
     */
    public function normalizarEstrutura(array $estrutura, array $modelo = []): array
    {
        $base = self::estruturaVazia(
            (string) ($modelo['formato_papel'] ?? 'a4'),
            (string) ($modelo['orientacao'] ?? 'retrato'),
            (int) ($modelo['margem_mm'] ?? 15)
        );
        if (isset($estrutura['page']) && is_array($estrutura['page'])) {
            $base['page'] = array_merge($base['page'], $estrutura['page']);
        }
        foreach (['header', 'body', 'footer'] as $area) {
            if (!isset($estrutura[$area]) || !is_array($estrutura[$area])) {
                continue;
            }
            $base[$area]['repeat'] = array_key_exists('repeat', $estrutura[$area])
                ? !empty($estrutura[$area]['repeat'])
                : ($area !== 'body');
            $secoes = $estrutura[$area]['sections'] ?? [];
            if (is_array($secoes)) {
                $base[$area]['sections'] = array_values(array_filter($secoes, 'is_array'));
            }
        }
        $base['version'] = 1;
        $base['page'] = $this->sanitizarPagina(is_array($base['page'] ?? null) ? $base['page'] : []);
        if (isset($estrutura['grade']) && is_array($estrutura['grade'])) {
            $base['grade'] = $estrutura['grade'];
        }
        $glossario = self::glossarioValido($estrutura['glossario'] ?? null);
        if ($glossario !== []) {
            $base['glossario'] = $glossario;
        }
        $emissao = self::emissaoValida($estrutura['emissao'] ?? null);
        if ($emissao === null) {
            $tipoDoCodigo = self::tipoEmissaoDoCodigo((string) ($modelo['codigo'] ?? ''));
            if ($tipoDoCodigo !== null) {
                $emissao = ['tipo' => $tipoDoCodigo, 'curso_id' => 0, 'serie_id' => 0];
            }
        }
        if ($emissao !== null) {
            $base['emissao'] = $emissao;
        }
        $campos = self::camposVariaveisValidos($estrutura['campos_variaveis'] ?? null);
        if ($campos !== []) {
            $base['campos_variaveis'] = $campos;
        }
        $fonteBoletimId = (int) ($estrutura['fonte_boletim_id'] ?? 0);
        if ($fonteBoletimId > 0) {
            $base['fonte_boletim_id'] = $fonteBoletimId;
        }
        $fonteDemonstrativoId = (int) ($estrutura['fonte_demonstrativo_id'] ?? 0);
        if ($fonteDemonstrativoId > 0) {
            $base['fonte_demonstrativo_id'] = $fonteDemonstrativoId;
        }
        $fonteRegraId = (int) ($estrutura['fonte_regra_academica_id'] ?? 0);
        if ($fonteRegraId > 0) {
            $base['fonte_regra_academica_id'] = $fonteRegraId;
        }
        return $this->estruturaSemLogoDuplicado($base);
    }

    /**
     * Siglas escolhidas no editor (slug da disciplina → abreviação).
     *
     * @return list<array{slug:string,nome:string,sigla:string}>
     */
    private static function glossarioValido(mixed $lista): array
    {
        if (!is_array($lista)) {
            return [];
        }
        $out = [];
        $vistas = [];
        foreach ($lista as $item) {
            if (!is_array($item)) {
                continue;
            }
            $slug = strtolower(trim((string) ($item['slug'] ?? '')));
            $nome = trim(preg_replace('/\s+/', ' ', (string) ($item['nome'] ?? '')) ?? '');
            $nome = str_replace(['<', '>', '{{', '}}'], '', $nome);
            $nome = trim(preg_replace('/\s+/', ' ', $nome) ?? '');
            $sigla = strtoupper((string) (preg_replace('/[^A-Za-z0-9]/', '', (string) ($item['sigla'] ?? '')) ?? ''));
            $sigla = substr($sigla, 0, 12);
            if (!preg_match('/^[a-z0-9_]{1,40}$/', $slug) || $nome === '' || !preg_match('/^[A-Z0-9]{1,12}$/', $sigla) || isset($vistas[$slug])) {
                continue;
            }
            $vistas[$slug] = true;
            $out[] = [
                'slug' => $slug,
                'nome' => mb_substr($nome, 0, 80),
                'sigla' => $sigla,
            ];
            if (count($out) >= 40) {
                break;
            }
        }

        return $out;
    }

    /**
     * Se já existe bloco tipo logo, tira {{logo_html}} de textos/HTML irmãos (evita duas logos no PDF).
     *
     * @param array<string,mixed> $estrutura
     * @return array<string,mixed>
     */
    private function estruturaSemLogoDuplicado(array $estrutura): array
    {
        foreach (['header', 'body', 'footer'] as $area) {
            $secoes = $estrutura[$area]['sections'] ?? null;
            if (!is_array($secoes)) {
                continue;
            }
            $temLogo = false;
            foreach ($secoes as $secao) {
                if (!is_array($secao)) {
                    continue;
                }
                foreach ($secao['columns'] ?? [] as $col) {
                    if (!is_array($col)) {
                        continue;
                    }
                    foreach ($col['elements'] ?? [] as $el) {
                        if (is_array($el) && ($el['type'] ?? '') === 'logo') {
                            $temLogo = true;
                            break 3;
                        }
                    }
                }
            }
            if (!$temLogo) {
                continue;
            }
            foreach ($secoes as $si => $secao) {
                if (!is_array($secao)) {
                    continue;
                }
                foreach ($secao['columns'] ?? [] as $ci => $col) {
                    if (!is_array($col)) {
                        continue;
                    }
                    foreach ($col['elements'] ?? [] as $ei => $el) {
                        if (!is_array($el)) {
                            continue;
                        }
                        $tipo = (string) ($el['type'] ?? '');
                        if (!in_array($tipo, ['html', 'texto', 'texto_rico'], true)) {
                            continue;
                        }
                        $props = is_array($el['props'] ?? null) ? $el['props'] : [];
                        foreach (['html', 'text'] as $campo) {
                            if (isset($props[$campo]) && is_string($props[$campo])) {
                                $props[$campo] = $this->removerPlaceholderLogo($props[$campo]);
                            }
                        }
                        $estrutura[$area]['sections'][$si]['columns'][$ci]['elements'][$ei]['props'] = $props;
                    }
                }
            }
        }
        return $estrutura;
    }

    private function removerPlaceholderLogo(string $html): string
    {
        $html = (string) preg_replace('/\{\{\s*logo_html\s*\}\}/i', '', $html);
        $html = (string) preg_replace('/<p[^>]*>\s*(?:&nbsp;|\xC2\xA0|\s)*<\/p>/i', '', $html);

        return $html;
    }

    /**
     * @param array<string,mixed> $estrutura
     */
    private function estruturaTemTipo(array $estrutura, string $tipo): bool
    {
        foreach (['header', 'body', 'footer'] as $area) {
            foreach ($estrutura[$area]['sections'] ?? [] as $secao) {
                if (!is_array($secao)) {
                    continue;
                }
                foreach ($secao['columns'] ?? [] as $col) {
                    if (!is_array($col)) {
                        continue;
                    }
                    foreach ($col['elements'] ?? [] as $el) {
                        if (is_array($el) && ($el['type'] ?? '') === $tipo) {
                            return true;
                        }
                    }
                }
            }
        }
        return false;
    }

    /**
     * @param array<string,mixed> $modelo
     * @return array<string,mixed>
     */
    public function estruturaAPartirDeHtml(array $modelo): array
    {
        $est = self::estruturaVazia(
            (string) ($modelo['formato_papel'] ?? 'a4'),
            (string) ($modelo['orientacao'] ?? 'retrato'),
            (int) ($modelo['margem_mm'] ?? 15)
        );
        $map = [
            'header' => (string) ($modelo['cabecalho_html'] ?? ''),
            'body' => (string) ($modelo['corpo_html'] ?? ''),
            'footer' => (string) ($modelo['rodape_html'] ?? ''),
        ];
        foreach ($map as $area => $html) {
            $html = trim($html);
            $cols = $area === 'header' ? [30, 70] : [100];
            $secao = self::secaoPadrao($cols, $area);
            if ($html !== '') {
                if ($area === 'header' && count($secao['columns']) === 2) {
                    $htmlLimpo = $this->removerPlaceholderLogo($html);
                    $secao['columns'][0]['elements'][] = [
                        'id' => self::idEstrutura('e'),
                        'type' => 'logo',
                        'props' => ['width' => 120, 'align' => 'center', 'vAlign' => 'middle'],
                    ];
                    $secao['columns'][1]['elements'][] = [
                        'id' => self::idEstrutura('e'),
                        'type' => 'html',
                        'props' => ['html' => $htmlLimpo],
                    ];
                } else {
                    $secao['columns'][0]['elements'][] = [
                        'id' => self::idEstrutura('e'),
                        'type' => 'html',
                        'props' => ['html' => $html],
                    ];
                }
            } elseif ($area === 'body') {
                $secao['columns'][0]['elements'][] = [
                    'id' => self::idEstrutura('e'),
                    'type' => 'titulo',
                    'props' => ['text' => '{{escola_nome}}', 'tag' => 'h1'],
                ];
            } else {
                $est[$area]['sections'] = [];
                continue;
            }
            $est[$area]['sections'] = [$secao];
        }
        return $est;
    }

    /**
     * @param array<string,mixed> $estrutura
     * @param array<string,string> $vars
     * @return array{cabecalho:string,corpo:string,rodape:string}
     */
    public function htmlDaEstrutura(array $estrutura, array $vars = []): array
    {
        $renderer = new DocumentoRenderer();
        return $renderer->renderizarPartes($estrutura, $vars);
    }

    /**
     * @param array<string,mixed> $estrutura
     * @param array<string,mixed> $data
     */
    public function salvarEstrutura(int $id, array $estrutura, array $data, ?array $user = null): int
    {
        if (!$this->temColuna('estrutura_json')) {
            throw new \RuntimeException(
                'Execute a migration 2026_08_22_modelos_documentos_estrutura.sql no painel Master.'
            );
        }
        $exist = $id > 0 ? $this->findById($id) : null;
        $estrutura = $this->normalizarEstrutura($estrutura, array_merge($exist ?: [], $data));
        $codigoTentativa = $this->normalizarCodigo((string) ($data['codigo'] ?? $exist['codigo'] ?? ''));
        if ($id <= 0 && self::isCodigoSistema($codigoTentativa)) {
            throw new \InvalidArgumentException(
                'Este código pertence a um modelo do sistema. Edite o modelo existente em vez de criar outro com o mesmo código.'
            );
        }
        $json = json_encode($estrutura, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') {
            throw new \InvalidArgumentException('Estrutura do documento inválida.');
        }

        $partes = $this->htmlDaEstrutura($estrutura);
        $corpo = trim($partes['corpo']);
        if ($corpo === '') {
            $corpo = '<p>&nbsp;</p>';
        }
        $payload = [
            'codigo' => (string) ($data['codigo'] ?? $exist['codigo'] ?? ''),
            'nome' => (string) ($data['nome'] ?? $exist['nome'] ?? ''),
            'descricao' => (string) ($data['descricao'] ?? $exist['descricao'] ?? ''),
            'cabecalho_html' => $partes['cabecalho'],
            'corpo_html' => $corpo,
            'rodape_html' => $partes['rodape'],
            'ativo' => array_key_exists('ativo', $data)
                ? (!empty($data['ativo']) ? 1 : 0)
                : (int) ($exist['ativo'] ?? 1),
            'orientacao' => (string) ($data['orientacao'] ?? $exist['orientacao'] ?? 'retrato'),
            'formato_papel' => (string) ($data['formato_papel'] ?? $exist['formato_papel'] ?? 'a4'),
            'margem_mm' => $data['margem_mm'] ?? $exist['margem_mm'] ?? 15,
            'espacamento_linha' => $data['espacamento_linha'] ?? $exist['espacamento_linha'] ?? 1.5,
            'usar_layout_padrao' => array_key_exists('usar_layout_padrao', $data)
                ? (!empty($data['usar_layout_padrao']) ? 1 : 0)
                : (int) ($exist['usar_layout_padrao'] ?? 1),
            'estrutura_json' => $json,
        ];
        if (trim($payload['nome']) === '') {
            throw new \InvalidArgumentException('Informe o nome do modelo.');
        }
        if (trim($payload['codigo']) === '') {
            $prefixo = match ($data['categoria'] ?? '') {
                'declaracao' => 'declaracao_',
                'autorizacao' => 'declaracao_aut_',
                'contrato' => 'contrato_',
                'oficial' => 'resultado_',
                default => '',
            };
            $payload['codigo'] = $id > 0 && !empty($exist['codigo'])
                ? $exist['codigo']
                : $this->codigoDisponivel($prefixo . 'modelo_' . date('YmdHis'));
        }
        if ($id <= 0 && str_starts_with((string) $payload['codigo'], 'resultado_historico_')) {
            $payload['codigo'] = $this->codigoDisponivel((string) $payload['codigo']);
        }
        $saved = $this->salvar($payload, $id > 0 ? $id : null, $user);
        if ($this->temColuna('estrutura_json')) {
            $this->db->update(
                'UPDATE secretaria_modelos_documentos SET estrutura_json = ? WHERE id = ?',
                [$json, $saved]
            );
        }
        if (!empty($payload['ativo']) && is_array($estrutura['emissao'] ?? null)) {
            $this->liberarEmissaoDuplicada($saved, $estrutura['emissao']);
        }
        return $saved;
    }

    /**
     * @return array{tipo:string,curso_id:int,serie_id:int}|null
     */
    public static function tipoEmissaoDoCodigo(string $codigo): ?string
    {
        return match (strtolower(trim($codigo))) {
            'resultado_ficha_individual' => 'ficha_individual',
            'resultado_ata_finais' => 'ata_resultados',
            'resultado_ata_completa' => 'ata_completa',
            'resultado_boletim_padrao' => 'boletim',
            'resultado_historico' => 'historico',
            'resultado_relatorio_padrao' => 'relatorio',
            default => null,
        };
    }

    public static function emissaoValida(mixed $emissao): ?array
    {
        if (!is_array($emissao)) {
            return null;
        }
        $tipo = (string) ($emissao['tipo'] ?? '');
        if (!in_array($tipo, ['ficha_individual', 'relatorio', 'boletim', 'ata_resultados', 'ata_completa', 'historico'], true)) {
            return null;
        }
        return [
            'tipo' => $tipo,
            'curso_id' => max(0, (int) ($emissao['curso_id'] ?? 0)),
            'serie_id' => max(0, (int) ($emissao['serie_id'] ?? 0)),
        ];
    }

    /**
     * Campos criados no layout e preenchidos na hora de emitir.
     *
     * @return list<array{chave:string,rotulo:string,mascara:string,obrigatorio:bool}>
     */
    public static function camposVariaveisValidos(mixed $lista): array
    {
        if (!is_array($lista)) {
            return [];
        }
        $out = [];
        $usadas = [];
        foreach ($lista as $item) {
            if (!is_array($item) || count($out) >= 24) {
                continue;
            }
            $chave = strtolower(trim((string) ($item['chave'] ?? '')));
            if (!preg_match('/^cv_[a-z0-9_]{1,40}$/', $chave) || isset($usadas[$chave])) {
                continue;
            }
            $rotulo = trim((string) ($item['rotulo'] ?? ''));
            $rotulo = preg_replace('/\s+/u', ' ', $rotulo) ?? '';
            if (mb_strlen($rotulo) < 2) {
                continue;
            }
            $rotulo = mb_substr($rotulo, 0, 80);
            $mascara = (string) ($item['mascara'] ?? 'texto');
            if (!isset(self::MASCARAS_CAMPO[$mascara])) {
                $mascara = 'texto';
            }
            $usadas[$chave] = true;
            $out[] = [
                'chave' => $chave,
                'rotulo' => $rotulo,
                'mascara' => $mascara,
                'obrigatorio' => !empty($item['obrigatorio']),
            ];
        }
        return $out;
    }

    public static function varsResponsaveis(array $responsaveis): array
    {
        $out = [];
        $financeiro = [];
        foreach ($responsaveis as $r) {
            if (!empty($r['is_financeiro'])) { $financeiro = $r; break; }
        }
        foreach (['resp_' => $responsaveis[0] ?? [], 'resp2_' => $responsaveis[1] ?? [], 'resp_fin_' => $financeiro] as $prefixo => $r) {
            foreach (['nome', 'cpf', 'rg', 'email', 'telefone', 'celular', 'endereco', 'bairro', 'cep', 'cidade', 'estado_civil'] as $campo) {
                $out[$prefixo . $campo] = htmlspecialchars((string) ($r[$campo] ?? '—'), ENT_QUOTES, 'UTF-8');
            }
            $out[$prefixo . 'parentesco'] = htmlspecialchars((string) ($r['tipo_vinculo'] ?? '—'), ENT_QUOTES, 'UTF-8');
        }
        $out['se_resp2'] = empty($responsaveis[1]) ? '' : '1';
        $out['se_resp_fin'] = $financeiro === [] ? '' : '1';
        return $out;
    }

    /** Sugestões editáveis que usam o mesmo fluxo dos campos da emissão. */
    public static function camposAutorizacao(): array
    {
        $mascaras = ['data_comparecimento' => 'data', 'data_evento' => 'data', 'aut_horario' => 'hora', 'aut_hora_saida' => 'hora', 'aut_hora_retorno' => 'hora'];
        $chaves = ['data_comparecimento', 'periodo_texto', 'data_evento', 'aut_horario', 'aut_motivo', 'aut_nome_autorizado', 'aut_documento', 'aut_parentesco', 'aut_local', 'aut_hora_saida', 'aut_hora_retorno', 'aut_finalidade'];
        return array_map(static fn ($chave) => ['chave' => 'cv_' . $chave, 'rotulo' => self::PLACEHOLDERS[$chave], 'mascara' => $mascaras[$chave] ?? 'texto', 'obrigatorio' => true], $chaves);
    }

    /**
     * @param array<string,mixed> $modelo
     * @return list<array{chave:string,rotulo:string,mascara:string,obrigatorio:bool}>
     */
    public function camposDoModelo(array $modelo): array
    {
        $est = $this->estruturaDoModelo($modelo);
        $campos = self::camposVariaveisValidos($est['campos_variaveis'] ?? null);
        $existentes = array_column($campos, 'chave');
        $conteudo = array_intersect_key($est, ['header' => true, 'body' => true, 'footer' => true]);
        $html = (json_encode($conteudo) ?: '') . (string) ($modelo['corpo_html'] ?? '')
            . (string) ($modelo['cabecalho_html'] ?? '') . (string) ($modelo['rodape_html'] ?? '');
        preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', $html, $tokens);
        $usados = array_fill_keys(array_map('strtolower', $tokens[1]), true);
        foreach (self::camposAutorizacao() as $campo) {
            $chave = $campo['chave'];
            if ((isset($usados[$chave]) || isset($usados[substr($chave, 3)])) && !in_array($chave, $existentes, true)) {
                $campos[] = $campo;
            }
        }
        return self::camposVariaveisValidos($campos);
    }

    /**
     * @return list<array{id:int,nome:string,codigo:string,campos:list<array{chave:string,rotulo:string,mascara:string,obrigatorio:bool}>}>
     */
    public function listarModelosComCampos(): array
    {
        if (!$this->schemaReady()) {
            return [];
        }
        try {
            $estrutura = $this->temColuna('estrutura_json') ? ', estrutura_json' : '';
            $rows = $this->db->fetchAll(
                'SELECT id, nome, codigo, cabecalho_html, corpo_html, rodape_html' . $estrutura . '
                 FROM secretaria_modelos_documentos
                 WHERE ativo = 1
                 ORDER BY nome ASC'
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $campos = $this->camposDoModelo($row);
            if ($campos === []) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'nome' => (string) ($row['nome'] ?? ''),
                'codigo' => (string) ($row['codigo'] ?? ''),
                'campos' => $campos,
            ];
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $modelo
     * @return array<string,string>
     */
    public function varsExemploDoModelo(array $modelo): array
    {
        $vars = self::varsExemplo();
        foreach ($this->camposDoModelo($modelo) as $campo) {
            $vars[$campo['chave']] = htmlspecialchars('[' . $campo['rotulo'] . ']', ENT_QUOTES, 'UTF-8');
        }
        return $vars;
    }

    public static function formatarCampoVariavel(string $mascara, string $bruto): string
    {
        $bruto = trim((string) (preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $bruto) ?? ''));
        $bruto = mb_substr($bruto, 0, 180);
        if ($bruto === '') {
            return '';
        }
        if ($mascara === 'data') {
            $iso = substr($bruto, 0, 10);
            $dt = \DateTime::createFromFormat('Y-m-d', $iso);
            if ($dt && $dt->format('Y-m-d') === $iso) {
                return $dt->format('d/m/Y');
            }
            $dt = \DateTime::createFromFormat('d/m/Y', $bruto);
            if ($dt && $dt->format('d/m/Y') === $bruto) {
                return $bruto;
            }
            return '';
        }
        if ($mascara === 'hora') {
            if (preg_match('/^(\d{1,2}):(\d{2})$/', $bruto, $m) === 1) {
                $hora = (int) $m[1];
                $minuto = (int) $m[2];
                if ($hora <= 23 && $minuto <= 59) {
                    return sprintf('%02d:%02d', $hora, $minuto);
                }
            }
            return '';
        }
        if ($mascara === 'valor') {
            $numero = self::decimalDeMascara($bruto);
            if ($numero === null) {
                return '';
            }
            return 'R$ ' . number_format($numero, 2, ',', '.');
        }
        if ($mascara === 'cpf') {
            $digitos = preg_replace('/\D/', '', $bruto) ?? '';
            if (strlen($digitos) !== 11) {
                return '';
            }
            return substr($digitos, 0, 3) . '.' . substr($digitos, 3, 3) . '.'
                . substr($digitos, 6, 3) . '-' . substr($digitos, 9, 2);
        }
        if ($mascara === 'telefone') {
            $digitos = preg_replace('/\D/', '', $bruto) ?? '';
            if (strlen($digitos) === 11) {
                return '(' . substr($digitos, 0, 2) . ') ' . substr($digitos, 2, 5) . '-' . substr($digitos, 7, 4);
            }
            if (strlen($digitos) === 10) {
                return '(' . substr($digitos, 0, 2) . ') ' . substr($digitos, 2, 4) . '-' . substr($digitos, 6, 4);
            }
            return '';
        }
        if ($mascara === 'numero') {
            $digitos = preg_replace('/\D/', '', $bruto) ?? '';
            if ($digitos === '') {
                return '';
            }
            return number_format((float) $digitos, 0, ',', '.');
        }
        return $bruto;
    }

    /**
     * @param array<string,string> $vars
     * @param list<array{chave:string,rotulo:string,mascara:string,obrigatorio:bool}> $campos
     * @param array<string,mixed> $valores
     * @return array<string,string>
     */
    public function mesclarCamposVariaveis(array $vars, array $campos, array $valores): array
    {
        foreach ($campos as $campo) {
            $chave = (string) ($campo['chave'] ?? '');
            $bruto = trim((string) ($valores[$chave] ?? ''));
            $formatado = self::formatarCampoVariavel((string) ($campo['mascara'] ?? 'texto'), $bruto);
            $rotulo = (string) ($campo['rotulo'] ?? 'da emissão');
            if ($formatado === '' && $bruto !== '') {
                throw new \InvalidArgumentException('O campo ' . $rotulo . ' está em formato inválido.');
            }
            if ($formatado === '' && !empty($campo['obrigatorio'])) {
                throw new \InvalidArgumentException('Preencha o campo ' . $rotulo . '.');
            }
            $vars[$chave] = htmlspecialchars($formatado, ENT_QUOTES, 'UTF-8');
            if (in_array($chave, array_column(self::camposAutorizacao(), 'chave'), true)) {
                $vars[substr($chave, 3)] = $vars[$chave];
            }
        }
        return $vars;
    }

    private static function decimalDeMascara(string $bruto): ?float
    {
        $limpo = str_replace(['R$', ' '], '', $bruto);
        if ($limpo === '' || preg_match('/[a-zA-Z]/', $limpo) === 1) {
            return null;
        }
        if (str_contains($limpo, ',')) {
            $limpo = str_replace('.', '', $limpo);
            $limpo = str_replace(',', '.', $limpo);
        }
        if (!is_numeric($limpo)) {
            return null;
        }
        return (float) $limpo;
    }

    /**
     * @return list<array{id:int,nome:string}>
     */
    public function listarCursosParaEmissao(): array
    {
        try {
            $rows = $this->db->fetchAll(
                'SELECT id, nome FROM curso WHERE ativo = 1 ORDER BY ordem ASC, nome ASC'
            );
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = ['id' => (int) ($row['id'] ?? 0), 'nome' => (string) ($row['nome'] ?? '')];
        }
        return $out;
    }

    /**
     * @return list<array{id:int,curso_id:int,nome:string}>
     */
    public function listarSeriesParaEmissao(): array
    {
        try {
            $rows = $this->db->fetchAll(
                'SELECT id, curso_id, nome FROM serie WHERE ativo = 1 ORDER BY ordem ASC, nome ASC'
            );
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'curso_id' => (int) ($row['curso_id'] ?? 0),
                'nome' => (string) ($row['nome'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * Usa na emissão o mesmo quadro vinculado no editor.
     * Regra de aprovação resolve Demonstrativo e Boletim; cada bloco usa a própria variável.
     */
    /**
     * Decisão 30: o campo "Situação no período" ({{situacao_periodo_html}}). Só é calculado quando o
     * modelo usa o campo. Fonte: SituacaoNoPeriodo (o mesmo resultado do fechamento). Sem período no
     * documento, lista cada período do ano que já tem resultado.
     *
     * @param array<string,mixed> $modelo
     * @param array<string,mixed> $vars
     * @return array<string,mixed>
     */
    public function aplicarSituacaoNoPeriodo(array $modelo, array $vars, int $alunoId, int $turmaId, int $anoLetivo, ?\App\Modulos\Fechamento\Services\SituacaoNoPeriodo $fonte = null): array
    {
        $campo = \App\Modulos\Fechamento\Services\SituacaoNoPeriodo::CAMPO;
        if (!self::modeloUsaCampo($modelo, $campo)) {
            return $vars;
        }
        $ano = $anoLetivo > 0 ? $anoLetivo : (int) ($vars['ano_letivo'] ?? 0);
        $periodo = is_numeric($vars['periodo_numero'] ?? null) ? (int) $vars['periodo_numero'] : 0;
        $fonte ??= new \App\Modulos\Fechamento\Services\SituacaoNoPeriodo();
        $vars[$campo] = \App\Modulos\Fechamento\Services\SituacaoNoPeriodo::htmlDoCampo(
            $fonte->linhasDoAluno($alunoId, $turmaId, $ano, $periodo)
        );

        return $vars;
    }

    /** O modelo usa o campo {{chave}} (na estrutura do editor ou no HTML)? @param array<string,mixed> $modelo */
    public static function modeloUsaCampo(array $modelo, string $chave): bool
    {
        foreach (['estrutura_json', 'corpo_html', 'cabecalho_html', 'rodape_html'] as $k) {
            $v = $modelo[$k] ?? null;
            if (is_array($v)) {
                $v = json_encode($v);
            }
            if (is_string($v) && str_contains($v, $chave)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Decisão 33: de onde vem o quadro na emissão. O bloco "Boletim" usa sempre o boletim ligado à
     * turma e ao ano do aluno (null sem ele: o documento avisa). O demonstrativo (outro bloco)
     * segue com a fonte gravada. Sem bloco nem fonte: 'nenhum'.
     *
     * @param array<string,mixed> $estrutura
     * @return array{tipo:string,id:int,regra:int}|null
     */
    public static function fonteDoBoletimNaEmissao(array $estrutura, int $boletimDoAluno): ?array
    {
        $json = json_encode($estrutura);
        $temBoletim = is_string($json) && preg_match('/"type"\s*:\s*"boletim"/', $json) === 1;
        if ($temBoletim) {
            return $boletimDoAluno > 0 ? ['tipo' => 'layout', 'id' => $boletimDoAluno, 'regra' => 0] : null;
        }
        $demoId = (int) ($estrutura['fonte_demonstrativo_id'] ?? 0);
        $regraId = (int) ($estrutura['fonte_regra_academica_id'] ?? 0);
        if ($demoId <= 0 && $regraId <= 0) {
            return ['tipo' => 'nenhum', 'id' => 0, 'regra' => 0];
        }

        return ['tipo' => 'demonstrativo', 'id' => $demoId, 'regra' => $regraId];
    }

    public function aplicarFonteBoletimDoModelo(array $modelo, array $vars, int $alunoId, int $turmaId, int $anoLetivo = 0): array
    {
        $vars = $this->aplicarSituacaoNoPeriodo($modelo, $vars, $alunoId, $turmaId, $anoLetivo);
        $estrutura = $this->estruturaDoModelo($modelo);
        $jsonEst = json_encode($estrutura);
        $temBlocoBoletim = is_string($jsonEst) && preg_match('/"type"\s*:\s*"boletim"/', $jsonEst) === 1;
        $temBlocoDemonstrativo = is_string($jsonEst)
            && preg_match('/"type"\s*:\s*"(?:demonstrativo_notas|tabela_notas)"/', $jsonEst) === 1;
        // Decisão 33: o bloco "Boletim" imprime o boletim ligado à turma e ao ano do aluno; o
        // boletim gravado no modelo (fonte_boletim_id) só serve à prévia do editor.
        $boletimDoAluno = 0;
        if ($temBlocoBoletim && $turmaId > 0) {
            $anoTurma = $anoLetivo > 0 ? $anoLetivo : (int) (($this->db->fetch('SELECT ano_letivo FROM turmas WHERE id = ?', [$turmaId]) ?: [])['ano_letivo'] ?? 0);
            $boletimDoAluno = (new \App\Modulos\EventosAvaliativos\Services\BoletimDoAluno($this->db))->idDaTurma($anoTurma, $turmaId);
        }
        $fonte = self::fonteDoBoletimNaEmissao($estrutura, $boletimDoAluno);
        if ($fonte !== null && $fonte['tipo'] === 'nenhum') {
            return $vars;
        }
        if ($alunoId <= 0 || $turmaId <= 0) {
            throw new \RuntimeException('Aluno e turma são necessários para emitir o boletim vinculado ao documento.');
        }
        if ($fonte === null) {
            throw new \RuntimeException('A turma não tem um boletim ligado em Acadêmico → Boletim (ou tem dois para o mesmo ano). Ligue um boletim à turma para emitir.');
        }
        $demonstracao = new DemonstracaoDocumentoService($this->db);
        $fonteTipo = $fonte['tipo'];
        $fonteId = $fonte['id'];
        $regraId = $fonte['regra'];
        if ($fonteTipo === 'demonstrativo' && $fonteId > 0) {
            $anoFonte = $demonstracao->anoDoLayoutOuBoletim($fonteId, $fonteTipo);
            if ($anoLetivo > 0 && $anoFonte > 0 && $anoLetivo !== $anoFonte) {
                throw new \RuntimeException('O demonstrativo vinculado é de ' . $anoFonte . ', mas a ficha emitida é de ' . $anoLetivo . '. Selecione um modelo com demonstrativo do mesmo ano letivo.');
            }
        }
        $pacote = $demonstracao->pacote($turmaId, $alunoId, '1127a', $fonteId, $fonteTipo, $regraId);
        $varsPacote = is_array($pacote['vars'] ?? null) ? $pacote['vars'] : [];
        foreach ($varsPacote as $chave => $valor) {
            if (!is_string($chave) || !is_string($valor) || $valor === '') {
                continue;
            }
            if ($chave === 'quadro_notas_html'
                || $chave === 'boletim_html'
                || preg_match('/^quadro_notas_b[1-4]_html$/', $chave) === 1
            ) {
                $vars[$chave] = $valor;
            }
        }
        $htmlBoletim = trim((string) ($pacote['html_boletim'] ?? $vars['boletim_html'] ?? ''));
        $htmlQuadro = trim((string) ($pacote['html_quadro'] ?? $vars['quadro_notas_html'] ?? ''));
        if ($htmlBoletim !== '') {
            $vars['boletim_html'] = $htmlBoletim;
        }
        if ($htmlQuadro !== '') {
            $vars['quadro_notas_html'] = $htmlQuadro;
        }
        $htmlPorBimestre = is_array($pacote['html_por_bimestre'] ?? null) ? $pacote['html_por_bimestre'] : [];
        foreach ($htmlPorBimestre as $n => $htmlBim) {
            $n = (int) $n;
            if ($n < 1 || $n > 4 || !is_string($htmlBim) || trim($htmlBim) === '') {
                continue;
            }
            $vars['quadro_notas_b' . $n . '_html'] = $htmlBim;
        }
        if ($temBlocoBoletim && $htmlBoletim === '') {
            throw new \RuntimeException((string) ($pacote['resumo'] ?? 'O boletim vinculado não possui quadro para este aluno.'));
        }
        if ($temBlocoDemonstrativo && $htmlQuadro === '' && $htmlPorBimestre === []) {
            throw new \RuntimeException((string) ($pacote['resumo'] ?? 'O demonstrativo vinculado não possui quadro para este aluno.'));
        }
        return $vars;
    }

    /** @return list<array<string,mixed>> */
    public function listarBoletinsParaEmissao(): array
    {
        if (!$this->schemaReady() || !$this->temColuna('estrutura_json')) {
            return [];
        }
        $rows = $this->db->fetchAll('SELECT id, nome, codigo, ativo, estrutura_json FROM secretaria_modelos_documentos WHERE ativo = 1 ORDER BY nome ASC') ?: [];
        return array_values(array_filter($rows, [self::class, 'modeloEhBoletim']));
    }

    /** Modelos oficiais têm emissão própria, fora do catálogo da Secretaria. */
    public static function modeloEhDocumentoOficial(array $modelo): bool
    {
        if (self::categoriaDoCodigo((string) ($modelo['codigo'] ?? '')) === 'oficial'
            || self::modeloEhBoletim($modelo)) {
            return true;
        }
        $estrutura = is_array($modelo['estrutura'] ?? null)
            ? $modelo['estrutura']
            : json_decode((string) ($modelo['estrutura_json'] ?? ''), true);
        if (!is_array($estrutura)) {
            return false;
        }
        if (self::emissaoValida($estrutura['emissao'] ?? null) !== null
            || (int) ($estrutura['fonte_regra_academica_id'] ?? 0) > 0
            || (int) ($estrutura['fonte_demonstrativo_id'] ?? 0) > 0
            || (int) ($estrutura['fonte_boletim_id'] ?? 0) > 0) {
            return true;
        }
        $temHistorico = static function (array $no) use (&$temHistorico): bool {
            if (($no['type'] ?? '') === 'historico') {
                return true;
            }
            foreach ($no as $valor) {
                if (is_array($valor) && $temHistorico($valor)) {
                    return true;
                }
            }
            return false;
        };
        return $temHistorico($estrutura);
    }

    public static function modeloEhBoletim(array $modelo): bool
    {
        $estrutura = is_array($modelo['estrutura'] ?? null) ? $modelo['estrutura'] : json_decode((string) ($modelo['estrutura_json'] ?? ''), true);
        if (is_array($estrutura) && (($estrutura['emissao']['tipo'] ?? '') === 'boletim')) {
            return true;
        }
        $json = json_encode($estrutura);
        return str_contains((string) ($modelo['codigo'] ?? ''), 'boletim')
            || (is_string($json) && preg_match('/"type"\s*:\s*"(?:boletim|demonstrativo_notas|tabela_notas)"/', $json) === 1);
    }

    /**
     * Decisão 30: o tipo de documento oficial de um modelo (boletim, ficha_individual,
     * ata_resultados, ata_completa, historico, relatorio), ou null se não é de nenhum.
     * Ordem: a emissão marcada no modelo, o código oficial, o bloco de boletim, o nome do código.
     *
     * @param array<string,mixed> $modelo
     */
    public static function tipoDoModelo(array $modelo): ?string
    {
        $estrutura = is_array($modelo['estrutura'] ?? null) ? $modelo['estrutura'] : json_decode((string) ($modelo['estrutura_json'] ?? ''), true);
        $em = self::emissaoValida(is_array($estrutura) ? ($estrutura['emissao'] ?? null) : null);
        if ($em !== null) {
            return $em['tipo'];
        }
        $codigo = strtolower(trim((string) ($modelo['codigo'] ?? '')));
        $doCodigo = self::tipoEmissaoDoCodigo($codigo);
        if ($doCodigo !== null) {
            return $doCodigo;
        }
        if (str_contains($codigo, 'historico')) {
            return 'historico';
        }
        if (self::modeloEhBoletim($modelo)) {
            return 'boletim';
        }
        return match (true) {
            str_contains($codigo, 'ata_completa') => 'ata_completa',
            str_starts_with($codigo, 'resultado_ata') => 'ata_resultados',
            str_contains($codigo, 'ficha_individual') => 'ficha_individual',
            str_starts_with($codigo, 'resultado_relatorio') => 'relatorio',
            default => null,
        };
    }

    /**
     * Decisão 30: os modelos que servem a um tipo de documento de Z-Configuração → Layouts
     * (relatorio_* usam os modelos de relatório).
     *
     * @param list<array<string,mixed>> $modelos
     * @return list<array<string,mixed>>
     */
    public static function modelosDoTipo(array $modelos, string $tipoDocumento): array
    {
        $chave = str_starts_with($tipoDocumento, 'relatorio_') ? 'relatorio' : $tipoDocumento;

        return array_values(array_filter($modelos, static fn ($m): bool => is_array($m) && self::tipoDoModelo($m) === $chave));
    }

    /**
     * Decisão 31: o modelo da Educa quando a escola não escolheu nenhum. Para o boletim é o
     * "Boletim (Vida Escolar)", o mesmo nos dois PDFs. Os outros documentos seguem com o modelo
     * oficial de cada caminho (ResultadoAcademico::LAYOUT_PADRAO ou o PHP de reserva).
     */
    public const PADRAO_DA_EDUCA = ['boletim' => 'vida_escolar_boletim'];

    /** Defeito 9: a frase de "Padrão" de uma linha de Layouts (o que vale de fato sem escolha). */
    public static function fraseDoPadrao(string $tipo): string
    {
        $sem = $tipo === 'boletim' ? 'o Boletim (Vida Escolar)' : 'o modelo da Educa';

        return 'Padrão: o modelo marcado para o curso ou série; sem ele, ' . $sem;
    }

    /**
     * Defeito 9 (regra do bcd1ef78 para todas as linhas): o que a tela de Layouts mostra como
     * escolhido. Um código que não é de nenhum modelo ativo do tipo (ex.: o padrão antigo que a
     * escola não tem) é "sem escolha".
     *
     * @param list<array<string,mixed>> $modelosDoTipo
     */
    public static function escolhidoNaTela(string $atual, array $modelosDoTipo): string
    {
        return in_array($atual, array_column($modelosDoTipo, 'codigo'), true) ? $atual : '';
    }

    /** @param list<array<string,mixed>> $modelosDoTipo */
    public static function boletimEscolhidoNaTela(string $atual, array $modelosDoTipo): string
    {
        return self::escolhidoNaTela($atual, $modelosDoTipo);
    }

    /**
     * Defeito 9: as opções de uma linha de Layouts. "Padrão" sempre primeiro (para a escola poder
     * voltar a ele), depois os modelos do tipo. Nunca um código "(atual)" que a escola não tem.
     *
     * @param list<array<string,mixed>> $modelos todos os modelos ativos
     * @return list<array{valor:string,rotulo:string,selecionado:bool}>
     */
    public static function opcoesDaLinhaDeLayouts(string $tipo, string $atual, array $modelos): array
    {
        $doTipo = self::modelosDoTipo($modelos, $tipo);
        $escolhido = self::escolhidoNaTela($atual, $doTipo);
        $out = [['valor' => '', 'rotulo' => self::fraseDoPadrao($tipo), 'selecionado' => $escolhido === '']];
        foreach ($doTipo as $m) {
            $codigo = (string) ($m['codigo'] ?? '');
            $out[] = [
                'valor' => $codigo,
                'rotulo' => (string) ($m['nome'] ?? $codigo) . ' (' . $codigo . ')',
                'selecionado' => $codigo !== '' && $codigo === $escolhido,
            ];
        }

        return $out;
    }

    /**
     * Defeito 9: o que gravar para uma linha de Layouts. '' = voltar ao padrão (apaga a escolha);
     * o código, se é de um modelo do tipo; null = não grava (modelo de outro tipo ou inexistente).
     *
     * @param list<array<string,mixed>> $modelos
     */
    public static function codigoParaGravarEmLayouts(string $tipo, string $codigo, array $modelos): ?string
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return '';
        }

        return in_array($codigo, array_column(self::modelosDoTipo($modelos, $tipo), 'codigo'), true) ? $codigo : null;
    }

    /**
     * Decisão 30 e defeito 9: a regra, sem banco, para qualquer documento. O modelo marcado para o
     * curso/série vence; depois o escolhido em Layouts (se ainda existe, está ativo e é do tipo);
     * senão null, e quem emite usa o padrão do caminho.
     */
    public static function escolherCodigoDoDocumento(?string $daEtapa, ?string $escolhidoEmLayouts, bool $escolhidoExiste): ?string
    {
        if ($daEtapa !== null && $daEtapa !== '') {
            return $daEtapa;
        }
        $escolhido = trim((string) $escolhidoEmLayouts);

        return $escolhido !== '' && $escolhidoExiste ? $escolhido : null;
    }

    public static function escolherCodigoDoBoletim(?string $daEtapa, ?string $escolhidoEmLayouts, bool $escolhidoExiste): ?string
    {
        return self::escolherCodigoDoDocumento($daEtapa, $escolhidoEmLayouts, $escolhidoExiste);
    }

    /**
     * Defeito 9: o código do modelo de um documento oficial, a mesma função para a emissão dos
     * Resultados finais, os PDFs da Vida escolar e as telas. null = sem escolha da escola.
     */
    public function codigoDoDocumento(string $tipo, int $cursoId, int $serieId): ?string
    {
        $escolhido = $this->escolhaGravadaEmLayouts($tipo);
        $existe = false;
        if ($escolhido !== '') {
            $m = $this->findByCodigo($escolhido);
            $chave = str_starts_with($tipo, 'relatorio_') ? 'relatorio' : $tipo;
            $existe = is_array($m) && !empty($m['ativo']) && self::tipoDoModelo($m) === $chave;
        }

        return self::escolherCodigoDoDocumento($this->codigoParaEmissao($tipo, $cursoId, $serieId), $escolhido, $existe);
    }

    /** O código gravado em Z-Configuração → Layouts para o tipo ('' = sem escolha). */
    protected function escolhaGravadaEmLayouts(string $tipo): string
    {
        try {
            $row = $this->db->fetch('SELECT modelo_codigo FROM resultado_documento_layouts WHERE tipo = ? LIMIT 1', [$tipo]);

            return trim((string) ($row['modelo_codigo'] ?? ''));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** Decisão 30: o código do modelo do boletim (codigoDoDocumento para o boletim). */
    public function codigoDoBoletim(int $cursoId, int $serieId): ?string
    {
        return $this->codigoDoDocumento('boletim', $cursoId, $serieId);
    }

    /** Decisão 31: o modelo do boletim que vale (o escolhido ou o padrão da Educa). */
    public function codigoDoBoletimQueVale(int $cursoId, int $serieId): string
    {
        return $this->codigoDoBoletim($cursoId, $serieId) ?? self::PADRAO_DA_EDUCA['boletim'];
    }

    /**
     * Decisão 30 (caminho Boletim → Layout): o endereço do editor do modelo do boletim que vale para
     * a escola (codigoDoBoletim; sem escolha, o "Boletim (Vida Escolar)"). Sem modelo, a lista.
     */
    public function urlEditorDoModeloDoBoletim(): string
    {
        $base = (defined('URL') ? URL : '') . '/admin/modelos-documentos';
        try {
            $codigo = $this->codigoDoBoletimQueVale(0, 0);
            $m = $this->findByCodigo($codigo);
        } catch (\Throwable $e) {
            $m = null;
        }

        return is_array($m) && (int) ($m['id'] ?? 0) > 0 ? $base . '/' . (int) $m['id'] . '/editor' : $base;
    }

    /**
     * Decisão 30 e 33 (caminho Layout → Boletim): o endereço de Acadêmico → Boletim. O quadro de cada
     * aluno vem do boletim ligado à turma e ao ano dele, não de um boletim fixo no modelo; por isso o
     * link vai à lista de boletins (o boletim da prévia, gravado no modelo, não vale na emissão).
     *
     * @param array<string,mixed> $estrutura
     */
    public static function urlDoBoletimDaFonte(array $estrutura): string
    {
        unset($estrutura);

        return (defined('URL') ? URL : '') . '/admin/eventos-avaliativos/boletim';
    }

    public function codigoParaEmissao(string $tipo, int $cursoId, int $serieId): ?string
    {
        $chave = str_starts_with($tipo, 'relatorio_') ? 'relatorio' : $tipo;
        if (!in_array($chave, ['ficha_individual', 'relatorio', 'boletim', 'ata_resultados', 'ata_completa', 'historico'], true) || !$this->temColuna('estrutura_json')) {
            return null;
        }
        $rows = $this->db->fetchAll(
            'SELECT id, codigo, estrutura_json FROM secretaria_modelos_documentos
             WHERE ativo = 1 AND estrutura_json LIKE ? ORDER BY id DESC',
            ['%"emissao"%']
        );
        $melhor = null;
        $pontos = -1;
        foreach ($rows ?: [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $est = json_decode((string) ($row['estrutura_json'] ?? ''), true);
            $em = self::emissaoValida(is_array($est) ? ($est['emissao'] ?? null) : null);
            if ($em === null || $em['tipo'] !== $chave) {
                continue;
            }
            if ($em['curso_id'] > 0 && $em['curso_id'] !== $cursoId) {
                continue;
            }
            if ($em['serie_id'] > 0 && $em['serie_id'] !== $serieId) {
                continue;
            }
            $peso = ($em['serie_id'] > 0 ? 4 : 0) + ($em['curso_id'] > 0 ? 2 : 0);
            if ($peso > $pontos) {
                $pontos = $peso;
                $melhor = (string) ($row['codigo'] ?? '');
            }
        }
        return $melhor !== null && $melhor !== '' ? $melhor : null;
    }

    /**
     * @param array{tipo?:string,curso_id?:int,serie_id?:int} $emissao
     */
    private function liberarEmissaoDuplicada(int $idMantido, array $emissao): void
    {
        $tipo = (string) ($emissao['tipo'] ?? '');
        $curso = (int) ($emissao['curso_id'] ?? 0);
        $serie = (int) ($emissao['serie_id'] ?? 0);
        if ($tipo === '' || $idMantido <= 0 || !$this->temColuna('estrutura_json')) {
            return;
        }
        $rows = $this->db->fetchAll(
            'SELECT id, estrutura_json FROM secretaria_modelos_documentos
             WHERE ativo = 1 AND id <> ? AND estrutura_json LIKE ?',
            [$idMantido, '%"emissao"%']
        );
        foreach ($rows ?: [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $est = json_decode((string) ($row['estrutura_json'] ?? ''), true);
            if (!is_array($est)) {
                continue;
            }
            $em = self::emissaoValida($est['emissao'] ?? null);
            if ($em === null || $em['tipo'] !== $tipo || $em['curso_id'] !== $curso || $em['serie_id'] !== $serie) {
                continue;
            }
            unset($est['emissao']);
            $json = json_encode($est, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($json) || $json === '') {
                continue;
            }
            $this->db->update(
                'UPDATE secretaria_modelos_documentos SET estrutura_json = ? WHERE id = ?',
                [$json, (int) $row['id']]
            );
        }
    }

    public function findById(int $id): ?array
    {
        if ($id <= 0 || !$this->schemaReady()) {
            return null;
        }
        $row = $this->db->fetch('SELECT * FROM secretaria_modelos_documentos WHERE id = ? LIMIT 1', [$id]);
        return $row ?: null;
    }

    public function findPorCodigo(string $codigo): ?array
    {
        $codigo = trim($codigo);
        if ($codigo === '' || !$this->schemaReady()) {
            return null;
        }
        $row = $this->db->fetch(
            'SELECT * FROM secretaria_modelos_documentos WHERE codigo = ? LIMIT 1',
            [$codigo]
        );
        return $row ?: null;
    }

    public function findByCodigo(string $codigo): ?array
    {
        $codigo = trim($codigo);
        if ($codigo === '' || !$this->schemaReady()) {
            return null;
        }
        $row = $this->db->fetch(
            'SELECT * FROM secretaria_modelos_documentos WHERE codigo = ? AND ativo = 1 LIMIT 1',
            [$codigo]
        );
        return $row ?: null;
    }

    private function rodapeDeclaracao(string $codigo, string $rodape): string
    {
        if (trim($rodape) !== '' || !str_starts_with($codigo, 'declaracao_')) {
            return $rodape;
        }

        return $this->htmlFechoDeclaracao();
    }

    private function htmlFechoDeclaracao(): string
    {
        return '<div class="fecho">{{cidade_data}}.</div>'
            . '<table class="assinaturas" width="100%" style="width:100%;border-collapse:collapse;margin-top:28px;">'
            . '<tr>'
            . '<td style="width:50%;text-align:center;vertical-align:bottom;padding:18px 12px 0;">'
            . '<p style="border-top:1px solid #111;width:85%;margin:0 auto 4px;padding-top:4px;">{{secretario_nome}}</p>'
            . '<p style="margin:0;font-size:11px;">Secretaria</p></td>'
            . '<td style="width:50%;text-align:center;vertical-align:bottom;padding:18px 12px 0;">'
            . '<p style="border-top:1px solid #111;width:85%;margin:0 auto 4px;padding-top:4px;">{{diretor_nome}}</p>'
            . '<p style="margin:0;font-size:11px;">Direção</p></td>'
            . '</tr></table>';
    }

    /**
     * Declaração sem cidade, data e assinaturas do papel timbrado recebe o fecho padrão.
     *
     * @param array<string,mixed> $modelo
     */
    private function completarRodapeDeclaracao(array $modelo, string $cab, string $corpo, string $rodape): string
    {
        $codigo = mb_strtolower((string) ($modelo['codigo'] ?? ''));
        $nome = mb_strtolower((string) ($modelo['nome'] ?? ''));
        $categoria = mb_strtolower((string) ($modelo['categoria'] ?? ''));
        $pareceDeclaracao = str_starts_with($codigo, 'declaracao')
            || str_contains($nome, 'declara')
            || str_contains($categoria, 'declara');
        if (!$pareceDeclaracao) {
            return $rodape;
        }
        $junto = mb_strtolower($cab . $corpo . $rodape);
        if (str_contains($junto, 'cidade_data')
            || str_contains($junto, '{{secretario')
            || str_contains($junto, '{{diretor')
            || str_contains($junto, 'assinaturas')) {
            return $rodape;
        }

        return $rodape . $this->htmlFechoDeclaracao();
    }

    public function salvar(array $data, ?int $id = null, ?array $user = null): int
    {
        if (!$this->schemaReady()) {
            throw new \RuntimeException('Tabela modelos_documentos indisponível. Execute a migration.');
        }

        $codigo = $this->normalizarCodigo((string) ($data['codigo'] ?? ''));
        $nome = trim((string) ($data['nome'] ?? ''));
        $corpo = trim((string) ($data['corpo_html'] ?? ''));
        if ($codigo === '' || $nome === '' || $corpo === '') {
            throw new \InvalidArgumentException('Código, nome e corpo são obrigatórios.');
        }
        if (strcasecmp($nome, 'Novo modelo') === 0 || strcasecmp($nome, 'Novo modelo de documento') === 0) {
            throw new \InvalidArgumentException('Dê um nome ao modelo. "Novo modelo" não identifica o documento.');
        }

        $orientacao = (($data['orientacao'] ?? '') === 'paisagem') ? 'paisagem' : 'retrato';
        $payload = [
            'codigo' => $codigo,
            'nome' => $nome,
            'descricao' => trim((string) ($data['descricao'] ?? '')) ?: null,
            'cabecalho_html' => (string) ($data['cabecalho_html'] ?? ''),
            'corpo_html' => $corpo,
            'rodape_html' => $this->rodapeDeclaracao($codigo, (string) ($data['rodape_html'] ?? '')),
            'ativo' => !empty($data['ativo']) ? 1 : 0,
            'atualizado_por' => $user['id'] ?? null,
            'orientacao' => $orientacao,
            'formato_papel' => $this->normalizarFormatoPapel((string) ($data['formato_papel'] ?? 'a4')),
            'margem_mm' => $this->normalizarMargemMm($data['margem_mm'] ?? 20),
            'espacamento_linha' => $this->normalizarEspacamento($data['espacamento_linha'] ?? 1.5),
            'usar_layout_padrao' => array_key_exists('usar_layout_padrao', $data)
                ? (!empty($data['usar_layout_padrao']) ? 1 : 0)
                : 0,
        ];
        if ($this->temColuna('estrutura_json') && array_key_exists('estrutura_json', $data)) {
            $payload['estrutura_json'] = $data['estrutura_json'];
        }

        $temImagens = $this->temColuna('imagem_cabecalho');
        $imgCab = array_key_exists('imagem_cabecalho', $data) ? $data['imagem_cabecalho'] : null;
        $imgRod = array_key_exists('imagem_rodape', $data) ? $data['imagem_rodape'] : null;

        if ($id && $id > 0) {
            $exist = $this->findById($id);
            if (!$exist) {
                throw new \InvalidArgumentException('Modelo não encontrado.');
            }
            if (self::isCodigoSistema((string) ($exist['codigo'] ?? ''))) {
                $codigo = (string) $exist['codigo'];
                $payload['codigo'] = $codigo;
            }
            $dup = $this->db->fetch(
                'SELECT id FROM secretaria_modelos_documentos WHERE codigo = ? AND id <> ? LIMIT 1',
                [$codigo, $id]
            );
            if ($dup) {
                throw new \InvalidArgumentException('Já existe outro modelo com este código.');
            }

            $sets = 'codigo = ?, nome = ?, descricao = ?, cabecalho_html = ?, corpo_html = ?,
                     rodape_html = ?, ativo = ?, atualizado_por = ?';
            $params = [
                $payload['codigo'],
                $payload['nome'],
                $payload['descricao'],
                $payload['cabecalho_html'],
                $payload['corpo_html'],
                $payload['rodape_html'],
                $payload['ativo'],
                $payload['atualizado_por'],
            ];
            if ($this->temColuna('orientacao')) {
                $sets .= ', orientacao = ?';
                $params[] = $payload['orientacao'];
            }
            if ($this->temColuna('formato_papel')) {
                $sets .= ', formato_papel = ?';
                $params[] = $payload['formato_papel'];
            }
            if ($this->temColuna('margem_mm')) {
                $sets .= ', margem_mm = ?';
                $params[] = $payload['margem_mm'];
            }
            if ($this->temColuna('espacamento_linha')) {
                $sets .= ', espacamento_linha = ?';
                $params[] = $payload['espacamento_linha'];
            }
            if ($this->temColuna('usar_layout_padrao')) {
                $sets .= ', usar_layout_padrao = ?';
                $params[] = $payload['usar_layout_padrao'];
            }
            if (isset($payload['estrutura_json'])) {
                $sets .= ', estrutura_json = ?';
                $params[] = $payload['estrutura_json'];
            }
            if ($temImagens && $imgCab !== null) {
                $sets .= ', imagem_cabecalho = ?';
                $params[] = $imgCab !== '' ? $imgCab : null;
            }
            if ($temImagens && $imgRod !== null) {
                $sets .= ', imagem_rodape = ?';
                $params[] = $imgRod !== '' ? $imgRod : null;
            }
            $params[] = $id;
            $this->db->update(
                "UPDATE secretaria_modelos_documentos SET {$sets} WHERE id = ?",
                $params
            );
            return $id;
        }

        $dup = $this->db->fetch(
            'SELECT id FROM secretaria_modelos_documentos WHERE codigo = ? LIMIT 1',
            [$codigo]
        );
        if ($dup) {
            throw new \InvalidArgumentException('Já existe um modelo com este código.');
        }

        $cols = 'codigo, nome, descricao, cabecalho_html, corpo_html, rodape_html, ativo, criado_por, atualizado_por';
        $marks = '?,?,?,?,?,?,?,?,?';
        $params = [
            $payload['codigo'],
            $payload['nome'],
            $payload['descricao'],
            $payload['cabecalho_html'],
            $payload['corpo_html'],
            $payload['rodape_html'],
            $payload['ativo'],
            $user['id'] ?? null,
            $payload['atualizado_por'],
        ];
        if ($this->temColuna('orientacao')) {
            $cols .= ', orientacao';
            $marks .= ',?';
            $params[] = $payload['orientacao'];
        }
        if ($this->temColuna('formato_papel')) {
            $cols .= ', formato_papel';
            $marks .= ',?';
            $params[] = $payload['formato_papel'];
        }
        if ($this->temColuna('margem_mm')) {
            $cols .= ', margem_mm';
            $marks .= ',?';
            $params[] = $payload['margem_mm'];
        }
        if ($this->temColuna('espacamento_linha')) {
            $cols .= ', espacamento_linha';
            $marks .= ',?';
            $params[] = $payload['espacamento_linha'];
        }
        if ($this->temColuna('usar_layout_padrao')) {
            $cols .= ', usar_layout_padrao';
            $marks .= ',?';
            $params[] = $payload['usar_layout_padrao'];
        }
        if (isset($payload['estrutura_json'])) {
            $cols .= ', estrutura_json';
            $marks .= ',?';
            $params[] = $payload['estrutura_json'];
        }
        if ($temImagens) {
            $cols .= ', imagem_cabecalho, imagem_rodape';
            $marks .= ',?,?';
            $params[] = ($imgCab !== null && $imgCab !== '') ? $imgCab : null;
            $params[] = ($imgRod !== null && $imgRod !== '') ? $imgRod : null;
        }

        $this->db->insert(
            "INSERT INTO secretaria_modelos_documentos ({$cols}) VALUES ({$marks})",
            $params
        );
        return (int) $this->db->lastInsertId();
    }

    public function excluir(int $id): void
    {
        if ($id <= 0 || !$this->schemaReady()) {
            return;
        }
        $exist = $this->findById($id);
        if ($exist && self::isCodigoSistema((string) ($exist['codigo'] ?? ''))) {
            throw new \InvalidArgumentException(
                'Modelos do sistema não podem ser excluídos. Desative-os se não quiser usá-los.'
            );
        }
        $this->db->query('DELETE FROM secretaria_modelos_documentos WHERE id = ?', [$id]);
    }

    /**
     * @param array<string,string> $vars
     * @param array<string,mixed>|null $config app config (para resolver imagens no S3)
     */
    public function renderHtml(array $modelo, array $vars, string $estilo = 'auto', ?array $config = null): string
    {
        $modelo = $this->aplicarLayoutPadraoNoModelo($modelo);

        // Vars do layout padrão (razão social / CNPJ / unidades / assinatura)
        if (!isset($vars['razao_social']) || $vars['razao_social'] === '') {
            $vars['razao_social'] = htmlspecialchars(
                (string) ($modelo['_layout_razao_social'] ?? $vars['escola_nome'] ?? ''),
                ENT_QUOTES,
                'UTF-8'
            );
        }
        if (!isset($vars['cnpj_layout']) || $vars['cnpj_layout'] === '') {
            $vars['cnpj_layout'] = htmlspecialchars((string) ($modelo['_layout_cnpj'] ?? ''), ENT_QUOTES, 'UTF-8');
        }
        if (!isset($vars['rodape_unidades'])) {
            $vars['rodape_unidades'] = $vars['escola_docs'] ?? '';
        }
        $unidadeAssinatura = null;
        if (!isset($vars['assinante_nome']) || $vars['assinante_nome'] === ''
            || !isset($vars['assinante_cargo']) || $vars['assinante_cargo'] === '') {
            $unidadeId = (int) ($modelo['_layout_unidade_assinatura_id'] ?? 0);
            if ($unidadeId > 0) {
                try {
                    $unidadeAssinatura = (new \App\Models\Education\SchoolUnit())->findById($unidadeId) ?: null;
                } catch (\Throwable $e) {
                    $unidadeAssinatura = null;
                }
            }
            $assinatura = $this->resolverAssinaturaLayout([
                'cargo_assinante' => $modelo['_layout_cargo_assinante'] ?? 'direcao',
                'assinante_nome' => $modelo['_layout_assinante_nome'] ?? '',
            ], is_array($unidadeAssinatura) ? $unidadeAssinatura : null);
            if (!isset($vars['assinante_nome']) || $vars['assinante_nome'] === '') {
                $vars['assinante_nome'] = htmlspecialchars($assinatura['nome'], ENT_QUOTES, 'UTF-8');
            }
            if (!isset($vars['assinante_cargo']) || $vars['assinante_cargo'] === '') {
                $vars['assinante_cargo'] = htmlspecialchars($assinatura['cargo'], ENT_QUOTES, 'UTF-8');
            }
        }

        if (isset($vars['_foto_aluno_ref'])) {
            $vars['aluno_foto_html'] = $this->fotoAlunoHtml(['foto_url' => $vars['_foto_aluno_ref']], $config);
        }
        if (trim((string) ($vars['logo_html'] ?? '')) === '') {
            $unidadeParaLogo = is_array($unidadeAssinatura) ? $unidadeAssinatura : null;
            if ($unidadeParaLogo === null) {
                $unidadeIdLogo = (int) ($modelo['_layout_unidade_assinatura_id'] ?? 0);
                if ($unidadeIdLogo > 0) {
                    try {
                        $unidadeParaLogo = (new \App\Models\Education\SchoolUnit())->findById($unidadeIdLogo) ?: null;
                    } catch (\Throwable $e) {
                        $unidadeParaLogo = null;
                    }
                }
            }
            $vars['logo_html'] = $this->logoHtmlInstitucional(is_array($unidadeParaLogo) ? $unidadeParaLogo : null, $config);
        }

        $htmlBrutoCab = '';
        $htmlBrutoCorpo = '';
        $estruturaVisual = null;
        $codigo = (string) ($modelo['codigo'] ?? '');
        $usarVisual = $this->modeloTemEstruturaVisual($modelo)
            || self::estruturaSugeridaParaCodigo($codigo) !== null;
        if ($usarVisual) {
            $estruturaVisual = $this->estruturaDoModelo($modelo);
            $partes = $this->htmlDaEstrutura($estruturaVisual, $vars);
            $partes = $this->recuperarCamposPasseioNaEmissao($partes, $estruturaVisual['campos_variaveis'] ?? [], $vars);
            $htmlBrutoCab = $partes['cabecalho'];
            $htmlBrutoCorpo = $partes['corpo'];
            if (is_array($estruturaVisual['grade'] ?? null)) {
                $vars = GradeSoltaService::completar($estruturaVisual['grade'], $vars);
            }
            if (!empty($vars['_pdf_teste']) && !isset($vars['_grade_fonte'])) {
                $vars = GradeSoltaService::amostraDosTokens(
                    $partes['cabecalho'] . $partes['corpo'] . $partes['rodape'],
                    $vars
                );
            }
            $vars = $this->garantirComponentesSerieHtml($vars);
            unset($vars['_pdf_teste']);
            $cab = $this->aplicarPlaceholders($partes['cabecalho'], $vars);
            $corpo = $this->aplicarPlaceholders($partes['corpo'], $vars);
            $rodapeBruto = $this->completarRodapeDeclaracao($modelo, $partes['cabecalho'], $partes['corpo'], (string) ($partes['rodape'] ?? ''));
            $rodape = $this->aplicarPlaceholders($rodapeBruto, $vars);
            $largurasAta = $this->largurasAtaDaEstrutura($estruturaVisual);
            if ($largurasAta !== []) {
                $cab = DocumentoRenderer::aplicarLargurasAta($cab, $largurasAta);
                $corpo = DocumentoRenderer::aplicarLargurasAta($corpo, $largurasAta);
                $rodape = DocumentoRenderer::aplicarLargurasAta($rodape, $largurasAta);
            }
        } else {
            $htmlBrutoCab = (string) ($modelo['cabecalho_html'] ?? '');
            $htmlBrutoCorpo = (string) ($modelo['corpo_html'] ?? '');
            $cab = $this->aplicarPlaceholders($htmlBrutoCab, $vars);
            $corpo = $this->aplicarPlaceholders($htmlBrutoCorpo, $vars);
            $rodapeBruto = $this->completarRodapeDeclaracao($modelo, $htmlBrutoCab, $htmlBrutoCorpo, (string) ($modelo['rodape_html'] ?? ''));
            $rodape = $this->aplicarPlaceholders($rodapeBruto, $vars);
        }

        if ($estruturaVisual !== null) {
            $cab = $this->garantirColunasFicha($cab);
            $corpo = $this->garantirColunasFicha($corpo);
            $rodape = $this->garantirColunasFicha($rodape);
        }
        if (str_contains($cab . $corpo . $rodape, 'edoc-vert') || str_contains($cab . $corpo . $rodape, 'edoc-logo')) {
            $cab = GiradorTextoVerticalDocumento::aplicar($cab);
            $corpo = GiradorTextoVerticalDocumento::aplicar($corpo);
            $rodape = GiradorTextoVerticalDocumento::aplicar($rodape);
        }

        if ($estilo === 'auto') {
            $estilo = str_starts_with($codigo, 'declaracao_') ? 'declaracao' : 'simples';
        }

        $css = $estilo === 'declaracao' ? $this->cssDeclaracao($modelo) : $this->cssSimples($modelo);
        if ($estruturaVisual !== null) {
            $css = $this->cssSimples($modelo);
            $css .= "\n" . $this->cssPaginaDaEstrutura($estruturaVisual, $modelo);
        }
        $css .= "\n" . $this->cssEstrutura();
        $css .= "\n" . $this->cssBanners($modelo);
        $htmlAll = $cab . $corpo . $rodape;
        $temFolhaSeed = str_contains($htmlAll, 'seed-folha');
        $temGradeCompacta = str_contains($htmlAll, 'seed-compacta');
        $temGradeLivre = str_contains($htmlAll, 'edoc-grade-livre');
        if ($temFolhaSeed || $temGradeCompacta || $temGradeLivre) {
            $css .= "\n" . $this->cssGradeSolta();
        }
        $rodapeNoFim = $estruturaVisual !== null && $rodape !== '' && !empty($estruturaVisual['page']['rodapeNoFim']);
        if ($estruturaVisual !== null) {
            $css .= "\n" . $this->cssFolhaImpressa($estruturaVisual, $rodapeNoFim);
        }

        if (str_contains($htmlAll, 'edoc-ajuste-folha') || str_contains($htmlAll, 'edoc-foto-aluno')
            || str_contains($htmlAll, 'data-doc-bordas-quadro')) {
            $css .= "\n" . DocumentoRenderer::cssAjusteFolha();
        }

        $imgCabHtml = '';
        $imgRodHtml = '';
        $srcCab = $this->resolverImagemSrc((string) ($modelo['imagem_cabecalho'] ?? ''), $config);
        $srcRod = $this->resolverImagemSrc((string) ($modelo['imagem_rodape'] ?? ''), $config);
        [$cabH, $rodH] = $this->alturasFaixa($modelo);

        // Editor visual / documentos oficiais: o layout do modelo é a fonte.
        // Não prependar faixa do papel timbrado (Dompdf estica PNG e gera páginas em branco).
        $pularFaixa = $estruturaVisual !== null
            || self::categoriaDoCodigo($codigo) === 'oficial';
        if (!$pularFaixa) {
            if ($estilo === 'declaracao') {
                if ($srcCab !== '') {
                    $srcEsc = htmlspecialchars($srcCab, ENT_QUOTES, 'UTF-8');
                    $imgCabHtml = '<div class="banner-cab"><img src="' . $srcEsc
                        . '" alt="Cabeçalho" style="height:' . $cabH . ';width:auto;max-width:100%;"></div>';
                } else {
                    $logoHtml = trim((string) ($vars['logo_html'] ?? ''));
                    $modeloJaTemLogo = str_contains($htmlBrutoCab . $htmlBrutoCorpo, '{{logo_html}}');
                    if ($logoHtml !== '' && !$modeloJaTemLogo) {
                        $imgCabHtml = '<div class="doc-logo" style="text-align:center;margin:0 0 16px;">' . $logoHtml . '</div>';
                    }
                }
                if ($srcRod !== '') {
                    $srcEsc = htmlspecialchars($srcRod, ENT_QUOTES, 'UTF-8');
                    $imgRodHtml = '<div class="banner-rod"><img src="' . $srcEsc
                        . '" alt="Rodapé" style="height:' . $rodH . ';width:auto;max-width:100%;"></div>';
                }
            } else {
                $logoHtml = trim((string) ($vars['logo_html'] ?? ''));
                $modeloJaTemLogo = str_contains($htmlBrutoCab . $htmlBrutoCorpo, '{{logo_html}}');
                if ($modeloJaTemLogo) {
                    $logoHtml = '';
                }
                if ($logoHtml === '' && !$modeloJaTemLogo && $srcCab !== '') {
                    $srcEsc = htmlspecialchars($srcCab, ENT_QUOTES, 'UTF-8');
                    $logoHtml = '<img src="' . $srcEsc . '" alt="Logo" width="180" height="70" style="height:70px;width:auto;max-width:220px;">';
                }
                if ($logoHtml !== '') {
                    $imgCabHtml = '<div class="doc-logo" style="text-align:center;margin:0 0 16px;">' . $logoHtml . '</div>';
                }
            }
        }

        $fundoHtml = $this->htmlFundoImpresso(is_array($estruturaVisual) ? $estruturaVisual : null);
        $classeBody = $estruturaVisual !== null
            ? ' class="folha-impressa' . ($rodapeNoFim ? ' rodape-no-fim' : '') . '"'
            : '';
        if ($rodapeNoFim) {
            $rodape = '<div class="doc-rodape-fim" data-doc-rodape-fim="1">' . $rodape . '</div>';
        }

        $tituloDoc = trim(strip_tags((string) ($modelo['nome'] ?? 'Documento')));
        if ($tituloDoc === '') {
            $tituloDoc = 'Documento';
        }
        $turmaTitulo = trim(html_entity_decode(strip_tags((string) ($vars['turma_nome'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $anoTitulo = trim(html_entity_decode(strip_tags((string) ($vars['ano_letivo'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($turmaTitulo !== '' && $turmaTitulo !== '—') {
            $sufixoTitulo = $turmaTitulo;
            if ($anoTitulo !== '' && $anoTitulo !== '—' && !str_contains($sufixoTitulo, $anoTitulo)) {
                $sufixoTitulo .= ' ' . $anoTitulo;
            }
            if (!str_contains($tituloDoc, $turmaTitulo)) {
                $tituloDoc .= ' — ' . $sufixoTitulo;
            }
        } elseif ($anoTitulo !== '' && $anoTitulo !== '—' && !str_contains($tituloDoc, $anoTitulo)) {
            $tituloDoc .= ' — ' . $anoTitulo;
        }
        $tituloDocEsc = htmlspecialchars($tituloDoc, ENT_QUOTES, 'UTF-8');

        $htmlFinal = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<title>{$tituloDocEsc}</title>
<style>
{$css}
</style>
</head>
<body{$classeBody}>
{$fundoHtml}
{$imgCabHtml}
{$cab}
{$corpo}
{$rodape}
{$imgRodHtml}
</body>
</html>
HTML;

        // Limpeza no HTML montado (não só por fragmento): espaço/nbsp antes de vírgula.
        return $this->limparPontuacaoAposPlaceholders($htmlFinal);
    }

    /** @return 'portrait'|'landscape' */
    public function orientacaoDompdf(array $modelo): string
    {
        if ($this->modeloTemEstruturaVisual($modelo)
            || self::estruturaSugeridaParaCodigo((string) ($modelo['codigo'] ?? '')) !== null
        ) {
            $est = $this->estruturaDoModelo($modelo);
            $o = strtolower((string) ($est['page']['orientation'] ?? ''));
            if ($o === 'landscape') {
                return 'landscape';
            }
            if ($o === 'portrait') {
                return 'portrait';
            }
        }
        return (($modelo['orientacao'] ?? 'retrato') === 'paisagem') ? 'landscape' : 'portrait';
    }

    /** @return 'A4'|'A5' */
    public function papelDompdf(array $modelo): string
    {
        return $this->normalizarFormatoPapel((string) ($modelo['formato_papel'] ?? 'a4')) === 'a5' ? 'A5' : 'A4';
    }

    public function margemMm(array $modelo): int
    {
        return $this->normalizarMargemMm($modelo['margem_mm'] ?? 20);
    }

    public function espacamentoLinha(array $modelo): float
    {
        return $this->normalizarEspacamento($modelo['espacamento_linha'] ?? 1.5);
    }

    /**
     * @param \Dompdf\Dompdf $dompdf
     */
    public function aplicarPapelDompdf($dompdf, array $modelo): void
    {
        if (!is_object($dompdf) || !method_exists($dompdf, 'setPaper')) {
            return;
        }
        if ($this->modeloTemEstruturaVisual($modelo)) {
            $page = $this->estruturaDoModelo($modelo)['page'] ?? [];
            if (($page['orientation'] ?? '') === 'landscape') {
                $modelo['orientacao'] = 'paisagem';
            } elseif (($page['orientation'] ?? '') === 'portrait') {
                $modelo['orientacao'] = 'retrato';
            }
            if (!empty($page['size'])) {
                $modelo['formato_papel'] = $this->normalizarFormatoPapel((string) $page['size']);
            }
            if (isset($page['margin']['top'])) {
                $modelo['margem_mm'] = $this->normalizarMargemMm($page['margin']['top']);
            }
        }
        $dompdf->setPaper($this->papelDompdf($modelo), $this->orientacaoDompdf($modelo));
        if ($dompdf instanceof \Dompdf\Dompdf) {
            GeradorPdfFolhaService::configurarRodapeDompdf($dompdf);
        }
    }

    public function normalizarFormatoPapel(string $formato): string
    {
        return strtolower(trim($formato)) === 'a5' ? 'a5' : 'a4';
    }

    public function normalizarMargemMm($valor): int
    {
        $m = (int) $valor;
        if ($m < 8) {
            return 8;
        }
        if ($m > 40) {
            return 40;
        }
        return $m;
    }

    public function normalizarEspacamento($valor): float
    {
        $v = (float) str_replace(',', '.', (string) $valor);
        $permitidos = [1.0, 1.15, 1.5, 2.0];
        $melhor = 1.5;
        $delta = 99;
        foreach ($permitidos as $p) {
            $d = abs($p - $v);
            if ($d < $delta) {
                $delta = $d;
                $melhor = $p;
            }
        }
        return $melhor;
    }

    /**
     * Resolve caminho/chave de imagem para data-URI (Dompdf) ou URL.
     *
     * @param array<string,mixed>|null $config
     */
    public function resolverImagemSrc(string $ref, ?array $config = null): string
    {
        $ref = trim($ref);
        if ($ref === '') {
            return '';
        }

        if (str_starts_with($ref, 'data:image/png')
            || str_starts_with($ref, 'data:image/jpeg')
            || str_starts_with($ref, 'data:image/gif')
            || str_starts_with($ref, 'data:image/webp')
            || str_starts_with($ref, 'data:image/jpg')) {
            return $ref;
        }
        if (str_starts_with($ref, 'data:')) {
            return '';
        }
        // PDF com remote desligado: só data-URI. Converte /media/serve do tenant; rejeita URL externa.
        if (str_starts_with($ref, 'http://') || str_starts_with($ref, 'https://')
            || str_starts_with($ref, '/media/serve')
            || str_starts_with($ref, 'media/serve')) {
            return $this->urlParaDataUri($ref, $config);
        }

        // Rejeitar traversal / absolutos no valor persistido
        if (str_contains($ref, '..') || str_starts_with($ref, '/') || str_contains($ref, "\0")) {
            return '';
        }

        $bin = null;
        $mime = 'image/png';
        $base = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4);
        $allowedRoot = realpath($base . '/storage/modelos_documentos');

        $localCandidates = [];
        if (str_starts_with($ref, 'storage/modelos_documentos/')) {
            $localCandidates[] = $base . '/' . $ref;
        } elseif (!str_contains($ref, '/') || preg_match('#^[a-z0-9_-]+/modelos_documentos/#i', $ref)) {
            // Chave S3 típica: {slug}/modelos_documentos/arquivo.ext — local espelhado
            $localCandidates[] = $base . '/storage/modelos_documentos/' . $ref;
            if (preg_match('#^[a-z0-9_-]+/modelos_documentos/(.+)$#i', $ref, $m)) {
                $localCandidates[] = $base . '/storage/modelos_documentos/' . ($m[1] ?? '');
            }
        }

        foreach ($localCandidates as $path) {
            if ($path === '' || !is_file($path) || !is_readable($path)) {
                continue;
            }
            $real = realpath($path);
            if ($real === false) {
                continue;
            }
            if ($allowedRoot !== false && !str_starts_with($real, $allowedRoot . DIRECTORY_SEPARATOR) && $real !== $allowedRoot) {
                continue;
            }
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeReal = $finfo ? finfo_file($finfo, $real) : false;
            if ($finfo) {
                finfo_close($finfo);
            }
            $permitidos = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
            if (!is_string($mimeReal) || !in_array($mimeReal, $permitidos, true)) {
                continue;
            }
            $bin = @file_get_contents($real);
            $mime = $mimeReal;
            break;
        }

        // S3 key
        if (($bin === null || $bin === false || $bin === '') && is_array($config)) {
            try {
                // MediaStorageService via Compat autoload
                $media = new \App\Services\MediaStorageService($config);
                $contents = $media->getContents('arquivos', $ref);
                if (is_string($contents) && $contents !== '') {
                    $finfoBuf = finfo_open(FILEINFO_MIME_TYPE);
                    $mimeBuf = $finfoBuf ? finfo_buffer($finfoBuf, $contents) : false;
                    if ($finfoBuf) {
                        finfo_close($finfoBuf);
                    }
                    $okMime = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
                    if (is_string($mimeBuf) && in_array($mimeBuf, $okMime, true)) {
                        $bin = $contents;
                        $mime = $mimeBuf;
                    }
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        if (!is_string($bin) || $bin === '') {
            return '';
        }
        return 'data:' . $mime . ';base64,' . base64_encode($bin);
    }

    /**
     * Logo da unidade (se houver), da escola (config de layout) ou da faixa
     * do papel timbrado, em data-URI para o Dompdf (remote desligado).
     *
     * @param array<string,mixed>|null $unidade
     * @param array<string,mixed>|null $config
     */
    public function logoHtmlInstitucional(?array $unidade, ?array $config = null): string
    {
        $urls = [];
        $unidadeLogo = trim((string) ($unidade['logo_url'] ?? ''));
        if ($unidadeLogo !== '') {
            $urls[] = $unidadeLogo;
        }

        $base = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4);
        if (!class_exists('LayoutHelper', false)) {
            require_once $base . '/app/Core/LayoutHelper.php';
        }
        try {
            $principal = trim((string) \App\Core\LayoutHelper::getDocumentLogoUrl());
            if ($principal !== '') {
                $urls[] = $principal;
            }
            $login = trim((string) \App\Core\LayoutHelper::getLoginLogoUrl());
            if ($login !== '' && !in_array($login, $urls, true)) {
                $urls[] = $login;
            }
        } catch (\Throwable $e) {
            // layout ainda não carregado
        }

        if ($unidadeLogo === '') {
            try {
                $ativas = (new \App\Models\Education\SchoolUnit())->getActive();
                $matriz = $ativas[0] ?? null;
                if (is_array($matriz)) {
                    $fallbackUnidade = trim((string) ($matriz['logo_url'] ?? ''));
                    if ($fallbackUnidade !== '' && !in_array($fallbackUnidade, $urls, true)) {
                        array_unshift($urls, $fallbackUnidade);
                    }
                }
            } catch (\Throwable $e) {
                // sem tabela unidades
            }
        }

        foreach ($urls as $url) {
            $data = $this->urlParaDataUri((string) $url, $config);
            if ($data === '') {
                continue;
            }
            return $this->htmlImgLogo($data);
        }

        try {
            $layout = $this->getLayoutPadrao();
            $srcFaixa = $this->resolverImagemSrc((string) ($layout['imagem_cabecalho'] ?? ''), $config);
            if ($this->ehDataUriImagem($srcFaixa)) {
                return $this->htmlImgLogo($srcFaixa);
            }
        } catch (\Throwable $e) {
            // sem papel timbrado
        }

        return '';
    }

    /** Lê somente o avatar no storage do tenant; não busca imagens externas. */
    public function fotoAlunoHtml(array $aluno, ?array $config = null): string
    {
        $ref = trim((string) ($aluno['foto_url'] ?? ''));
        if ($ref === '') return '';
        $url = parse_url($ref);
        if (!is_array($url)) return '';
        parse_str((string) ($url['query'] ?? ''), $query);
        if (($query['type'] ?? '') !== 'avatars') return '';
        $key = (string) ($query['key'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9_.-]+$/D', $key) || str_contains($key, '..')) return '';
        if ($config === null) {
            $config = require dirname(__DIR__, 4) . '/config/app.php';
        }
        $slug = $this->slugTenantAtual($config);
        if ($slug === '' || (!empty($query['tenant']) && strcasecmp((string) $query['tenant'], $slug) !== 0)) return '';
        $config['tenant']['slug'] = $slug;
        try {
            $bin = (new \App\Services\MediaStorageService($config))->getContents('avatars', $key);
            if (!is_string($bin) || strlen($bin) > 10 * 1024 * 1024) return '';
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bin);
            if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true) || @getimagesizefromstring($bin) === false) return '';
            return '<img src="data:' . $mime . ';base64,' . base64_encode($bin) . '" alt="Foto do aluno" style="width:25mm;height:30mm;object-fit:cover;max-width:100%;">';
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function htmlImgLogo(string $src): string
    {
        return '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8')
            . '" alt="Logo" style="max-height:56px;max-width:220px;width:auto;height:auto;object-fit:contain;display:inline-block;vertical-align:middle;">';
    }

    private function ehDataUriImagem(string $src): bool
    {
        return str_starts_with($src, 'data:image/png')
            || str_starts_with($src, 'data:image/jpeg')
            || str_starts_with($src, 'data:image/gif')
            || str_starts_with($src, 'data:image/webp')
            || str_starts_with($src, 'data:image/jpg');
    }

    /**
     * Converte URL local de logo (media/serve layout) em data-URI. Sem fetch HTTP.
     *
     * @param array<string,mixed>|null $config
     */
    private function urlParaDataUri(string $url, ?array $config = null): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if ($this->ehDataUriImagem($url)) {
            return $url;
        }
        if (str_starts_with($url, 'data:')) {
            return '';
        }

        $parts = parse_url($url) ?: [];
        $query = [];
        if (!empty($parts['query'])) {
            parse_str((string) $parts['query'], $query);
        }

        $slugAtual = $this->slugTenantAtual($config);
        $slugQuery = preg_replace('/[^a-z0-9_-]/i', '', (string) ($query['tenant'] ?? '')) ?? '';
        if ($slugQuery !== '' && $slugAtual !== '' && strcasecmp($slugQuery, $slugAtual) !== 0) {
            return '';
        }

        $type = strtolower(trim((string) ($query['type'] ?? '')));
        $key = basename(str_replace('\\', '/', (string) ($query['key'] ?? '')));

        if ($key === '' && !empty($parts['path'])) {
            $pathUrl = str_replace('\\', '/', (string) $parts['path']);
            if (preg_match('#/storage/files/([a-zA-Z0-9_-]+)/layout/([^/]+)$#', $pathUrl, $m) === 1) {
                $slugPath = (string) ($m[1] ?? '');
                if ($slugAtual !== '' && strcasecmp($slugPath, $slugAtual) !== 0) {
                    return '';
                }
                $key = basename((string) ($m[2] ?? ''));
                $type = 'layout';
            }
        }

        if ($type === '') {
            $type = 'layout';
        }
        if ($type !== 'layout') {
            return '';
        }
        if ($key === '' || $key === '.' || $key === '..' || str_contains($key, "\0") || str_contains($key, '..')) {
            return '';
        }

        $base = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4);
        $filePath = '';
        $cfg = is_array($config) ? $config : [];
        if ($slugAtual !== '') {
            $cfg['tenant'] = array_merge($cfg['tenant'] ?? [], ['slug' => $slugAtual]);
        }

        try {
            // MediaStorageService via Compat autoload
            $media = new \App\Services\MediaStorageService($cfg);
            $localPath = $media->getLocalPath('layout', $key);
            if ($localPath !== null && is_file($localPath) && is_readable($localPath)) {
                $filePath = $localPath;
            }
        } catch (\Throwable $e) {
            $filePath = '';
        }

        if ($filePath === '' && $slugAtual !== '') {
            $cand = $base . '/storage/files/' . $slugAtual . '/layout/' . $key;
            if (is_file($cand) && is_readable($cand)) {
                $filePath = $cand;
            }
        }

        if ($filePath === '') {
            return '';
        }

        $real = realpath($filePath);
        if ($real === false) {
            return '';
        }
        $slugPasta = $slugAtual !== '' ? $slugAtual : 'default';
        $rootTenant = realpath($base . '/storage/files/' . $slugPasta . '/layout');
        if ($rootTenant === false
            || (!str_starts_with($real, $rootTenant . DIRECTORY_SEPARATOR) && $real !== $rootTenant)) {
            return '';
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeReal = $finfo ? finfo_file($finfo, $real) : false;
        if ($finfo) {
            finfo_close($finfo);
        }
        $permitidos = [
            'image/png' => true,
            'image/jpeg' => true,
            'image/gif' => true,
            'image/webp' => true,
        ];
        if (!is_string($mimeReal) || !isset($permitidos[$mimeReal])) {
            return '';
        }
        $bin = @file_get_contents($real);
        if (!is_string($bin) || $bin === '') {
            return '';
        }
        return 'data:' . $mimeReal . ';base64,' . base64_encode($bin);
    }

    /**
     * @param array<string,mixed>|null $config
     */
    private function slugTenantAtual(?array $config): string
    {
        $slug = '';
        if (defined('TENANT_SLUG')) {
            $slug = (string) TENANT_SLUG;
        }
        if ($slug === '' && is_array($config)) {
            $slug = (string) ($config['tenant']['slug'] ?? $config['school']['code'] ?? '');
        }
        $slug = preg_replace('/[^a-z0-9_-]/i', '', $slug) ?? '';
        return $slug;
    }

    private function temColuna(string $coluna): bool
    {
        return $this->temColunaTabela('secretaria_modelos_documentos', $coluna);
    }

    private function temColunaLayout(string $coluna): bool
    {
        return $this->temColunaTabela('secretaria_declaracoes_layouts', $coluna);
    }

    private function temColunaTabela(string $tabela, string $coluna): bool
    {
        static $cache = [];
        $dbName = '';
        try {
            $dbName = (string) ($this->db->fetch('SELECT DATABASE() AS db')['db'] ?? '');
        } catch (\Throwable $e) {
            $dbName = '';
        }
        $cacheKey = $dbName . "\0" . $tabela . "\0" . $coluna;
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }
        try {
            $row = $this->db->fetch(
                "SELECT 1 AS ok FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND COLUMN_NAME = ?
                 LIMIT 1",
                [$tabela, $coluna]
            );
            $cache[$cacheKey] = !empty($row['ok']);
        } catch (\Throwable $e) {
            $cache[$cacheKey] = false;
        }
        return $cache[$cacheKey];
    }

    /**
     * Preenche a lista de componentes quando o modelo usa {{componentes_serie_html}}.
     *
     * @param array<string, mixed> $vars
     * @return array<string, mixed>
     */
    private function garantirComponentesSerieHtml(array $vars): array
    {
        if (trim((string) ($vars['componentes_serie_html'] ?? '')) !== '') {
            return $vars;
        }
        $fonte = is_array($vars['_grade_fonte']['componentes'] ?? null)
            ? $vars['_grade_fonte']['componentes']
            : [];
        $vars['componentes_serie_html'] = DemonstracaoDocumentoService::htmlListaComponentes($fonte);
        return $vars;
    }

    /**
     * Variáveis escapadas a partir do \$viewData de AdminDeclarationController.
     *
     * @param array<string,mixed> $viewData
     * @return array<string,string>
     */
    public function varsFromDeclaracao(array $viewData): array
    {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $fmt = static function ($d) use ($esc): string {
            $d = trim((string) $d);
            if ($d === '' || $d === '0000-00-00') {
                return '—';
            }
            $dt = \DateTime::createFromFormat('Y-m-d', substr($d, 0, 10));
            return $dt ? $esc($dt->format('d/m/Y')) : '—';
        };

        $dados = is_array($viewData['dados'] ?? null) ? $viewData['dados'] : [];
        $aluno = is_array($dados['aluno'] ?? null) ? $dados['aluno'] : [];
        $unidade = is_array($dados['unidade'] ?? null) ? $dados['unidade'] : [];
        $mat = is_array($dados['matricula_encerrada'] ?? null)
            ? $dados['matricula_encerrada']
            : (is_array($dados['matricula'] ?? null) ? $dados['matricula'] : []);
        $freq = is_array($dados['frequencia'] ?? null) ? $dados['frequencia'] : [];
        $periodo = is_array($dados['periodo'] ?? null) ? $dados['periodo'] : [];
        $aut = is_array($dados['aut'] ?? null) ? $dados['aut'] : [];
        $responsaveis = is_array($dados['responsaveis'] ?? null) ? $dados['responsaveis'] : [];

        $nomeUnidade = trim((string) ($unidade['razao_social'] ?? ''))
            ?: trim((string) ($unidade['nome_fantasia'] ?? ''))
            ?: trim((string) ($unidade['nome'] ?? ''))
            ?: 'Instituição de Ensino';
        if (defined('TENANT_NOME') && TENANT_NOME !== ''
            && in_array(mb_strtolower($nomeUnidade, 'UTF-8'), ['matriz', 'unidade matriz', 'instituição de ensino'], true)) {
            $nomeUnidade = TENANT_NOME;
        }
        $linhaEndereco = trim(implode(', ', array_filter([
            trim((string) ($unidade['endereco'] ?? ''))
                . (trim((string) ($unidade['numero'] ?? '')) !== '' ? ', ' . $unidade['numero'] : ''),
            trim((string) ($unidade['bairro'] ?? '')),
            trim(trim((string) ($unidade['cidade'] ?? ''))
                . (trim((string) ($unidade['uf'] ?? '')) !== '' ? ' / ' . $unidade['uf'] : '')),
            trim((string) ($unidade['cep'] ?? '')) !== '' ? 'CEP ' . $unidade['cep'] : '',
        ])));
        $linhaDocs = trim(implode(' • ', array_filter([
            trim((string) ($unidade['cnpj'] ?? '')) !== '' ? 'CNPJ: ' . $unidade['cnpj'] : '',
            trim((string) ($unidade['inep'] ?? '')) !== '' ? 'INEP: ' . $unidade['inep'] : '',
            trim((string) ($unidade['telefone'] ?? '')) !== '' ? 'Tel.: ' . $unidade['telefone'] : '',
        ])));

        $alunoNome = \App\Helpers\StudentFormHelper::nomeOficialLinha($aluno);
        $alunoNomeCivil = \App\Helpers\StudentFormHelper::nomeCivil($aluno);
        $alunoCpf = \App\Helpers\StudentFormHelper::formatCpfDisplay((string) ($aluno['cpf'] ?? ''));
        $alunoRg = trim((string) ($aluno['rg'] ?? $aluno['documento_rg'] ?? ''));
        $pickAluno = static function (array $arr, array $keys): string {
            foreach ($keys as $k) {
                if (isset($arr[$k]) && trim((string) $arr[$k]) !== '') {
                    return trim((string) $arr[$k]);
                }
            }
            return '';
        };
        $alunoEndereco = trim(implode(', ', array_filter([
            $pickAluno($aluno, ['logradouro', 'endereco', 'endereco_logradouro'])
                . ($pickAluno($aluno, ['numero', 'endereco_numero']) !== ''
                    ? ', ' . $pickAluno($aluno, ['numero', 'endereco_numero']) : ''),
            $pickAluno($aluno, ['complemento', 'endereco_complemento']),
            $pickAluno($aluno, ['bairro', 'endereco_bairro']),
            trim($pickAluno($aluno, ['cidade', 'endereco_cidade'])
                . ($pickAluno($aluno, ['uf', 'estado', 'endereco_uf']) !== ''
                    ? ' / ' . $pickAluno($aluno, ['uf', 'estado', 'endereco_uf']) : '')),
            $pickAluno($aluno, ['cep', 'endereco_cep']) !== ''
                ? 'CEP ' . $pickAluno($aluno, ['cep', 'endereco_cep']) : '',
        ])));
        $alunoCidade = $pickAluno($aluno, ['cidade', 'endereco_cidade']);
        $alunoTelefone = $pickAluno($aluno, ['celular', 'telefone']);
        $infoPertinente = trim((string) ($viewData['info_pertinente'] ?? $dados['info_pertinente'] ?? ''));
        $infoPertinenteHtml = '';
        if ($infoPertinente !== '') {
            $linhas = preg_split('/\r\n|\r|\n/', $infoPertinente) ?: [];
            $bullets = [];
            foreach ($linhas as $linha) {
                $linha = trim($linha);
                if ($linha === '') {
                    continue;
                }
                $linha = ltrim($linha, "•\t-–—* ");
                if ($linha === '') {
                    continue;
                }
                $bullets[] = '<div>• ' . $esc($linha) . '</div>';
            }
            $infoPertinenteHtml = $bullets !== []
                ? implode("\n", $bullets)
                : '<div>' . $esc($infoPertinente) . '</div>';
        } else {
            $infoPertinenteHtml = '<div>• _______________________________</div>';
        }
        $alunoNasc = $fmt($aluno['data_nasc'] ?? '');
        $turma = trim((string) ($mat['turma_nome'] ?? $aluno['turma_nome'] ?? ''));
        $serie = trim((string) ($mat['turma_serie'] ?? $aluno['turma_serie'] ?? $aluno['serie'] ?? ''));
        $anoLetivo = trim((string) ($mat['ano_letivo'] ?? date('Y')));
        $status = (string) ($mat['status'] ?? 'ativa');
        $situacao = $status === 'ativa' ? 'Matrícula ativa'
            : ($status === 'concluido' ? 'Concluído'
            : ($status === 'transferido' ? 'Transferido' : ucfirst($status ?: '—')));

        $logoData = trim((string) ($viewData['logo_data'] ?? ''));
        $logoHtml = $logoData !== ''
            ? '<img src="' . $esc($logoData) . '" alt="Logo">'
            : '';

        $tipo = (string) ($viewData['tipo'] ?? '');
        $docRotulo = 'Documento';
        if (!class_exists('\\DeclarationService', false) && defined('BASE_PATH')) {
            $declPath = BASE_PATH . '/app/Services/DeclarationService.php';
            if (is_file($declPath)) {
                require_once $declPath;
            }
        }
        if (class_exists('\\DeclarationService', false) && in_array($tipo, \App\Services\DeclarationService::TIPOS, true)) {
            $docRotulo = 'Declaração';
        }

        $resp0 = $responsaveis[0] ?? [];
        $respNome = trim((string) ($resp0['nome'] ?? ''));

        $freqHtml = '';
        if (!empty($freq['sem_registros'])) {
            $freqHtml = '<p>Não há registros de aulas finalizadas no período informado para o cálculo de frequência.</p>';
        } elseif ($freq !== []) {
            $perc = $freq['percentual'] ?? null;
            $percTxt = $perc !== null
                ? $esc(number_format((float) $perc, 1, ',', '.')) . '%'
                : '—';
            $freqHtml = '<table class="dados">'
                . '<tr><td class="label">Total de aulas registradas</td><td>' . (int) ($freq['total_aulas'] ?? 0) . '</td></tr>'
                . '<tr><td class="label">Presenças</td><td>' . (int) ($freq['presencas'] ?? 0) . '</td></tr>'
                . '<tr><td class="label">Faltas</td><td>' . (int) ($freq['faltas'] ?? 0) . '</td></tr>'
                . '<tr><td class="label">Faltas justificadas</td><td>' . (int) ($freq['faltas_justificadas'] ?? 0) . '</td></tr>'
                . '<tr><td class="label">Percentual de frequência</td><td>' . $percTxt . '</td></tr>'
                . '</table>';
        }

        $respHtml = '';
        if ($responsaveis !== []) {
            $respHtml = '<table class="dados"><tr><td class="label">Nome</td><td class="label">CPF</td><td class="label">Vínculo</td></tr>';
            foreach ($responsaveis as $r) {
                $respHtml .= '<tr><td>' . $esc($r['nome'] ?? '') . '</td><td>'
                    . $esc($r['cpf'] ?? '—') . '</td><td>'
                    . $esc($r['tipo_vinculo'] ?? '') . '</td></tr>';
            }
            $respHtml .= '</table>';
        } else {
            $respHtml = '<p>Nenhum responsável cadastrado.</p>';
        }

        $periodoTexto = trim((string) ($dados['periodo_texto'] ?? ''));
        $dataComp = $fmt($dados['data_comparecimento'] ?? '');
        $dataEvento = $fmt($dados['data_evento'] ?? '');
        if ($dataEvento === '—') {
            $dataEvento = '';
        }

        return array_replace([
            'escola_nome' => $esc($nomeUnidade),
            'escola_cnpj' => trim((string) ($unidade['cnpj'] ?? '')) !== ''
                ? $esc('CNPJ: ' . $unidade['cnpj']) : '',
            'escola_endereco' => $esc($linhaEndereco),
            'escola_docs' => $esc($linhaDocs),
            'escola_email' => $esc($unidade['email'] ?? '—'),
            'escola_inep' => $esc($unidade['codigo_inep'] ?? $unidade['inep'] ?? '—'),
            'escola_logradouro' => $esc($unidade['logradouro'] ?? $unidade['endereco'] ?? '—'),
            'escola_numero' => $esc($unidade['numero'] ?? '—'),
            'escola_bairro' => $esc($unidade['bairro'] ?? '—'),
            'escola_cep' => $esc($unidade['cep'] ?? '—'),
            'escola_uf' => $esc($unidade['uf'] ?? $unidade['estado'] ?? '—'),
            'escola_telefone' => $esc(trim((string) ($unidade['telefone'] ?? '')) ?: '—'),
            'escola_municipio' => $esc(trim((string) ($unidade['cidade'] ?? $unidade['municipio'] ?? '')) ?: '—'),
            'escola_nre' => $esc(trim((string) ($unidade['nre'] ?? '')) ?: '—'),
            'entidade_mantenedora' => $esc(trim((string) ($unidade['mantenedora'] ?? $unidade['razao_social'] ?? '')) ?: '—'),
            'logo_html' => $logoHtml,
            'aluno_nome' => $esc($alunoNome),
            '_foto_aluno_ref' => (string) ($aluno['foto_url'] ?? ''),
            'aluno_foto_html' => '',
            'aluno_nome_civil' => $esc($alunoNomeCivil !== '' ? $alunoNomeCivil : '—'),
            'aluno_cpf' => $esc($alunoCpf),
            'aluno_rg' => $esc($alunoRg !== '' ? $alunoRg : '—'),
            'aluno_cpf_frase' => $alunoCpf !== '' ? ', inscrito(a) no CPF sob o nº ' . $esc($alunoCpf) : '',
            'aluno_data_nasc' => $alunoNasc,
            'aluno_nasc_frase' => $alunoNasc !== '—' ? ', nascido(a) em ' . $alunoNasc : '',
            'aluno_email' => $esc($aluno['email'] ?? '—'),
            'aluno_telefone' => $esc($alunoTelefone !== '' ? $alunoTelefone : '—'),
            'aluno_endereco' => $esc($alunoEndereco !== '' ? $alunoEndereco : '—'),
            'aluno_nome_mae' => $esc($aluno['nome_mae'] ?? '—'),
            'aluno_nome_pai' => $esc($aluno['nome_pai'] ?? '—'),
            'aluno_bairro' => $esc($aluno['bairro'] ?? '—'),
            'aluno_cep' => $esc($aluno['cep'] ?? '—'),
            'aluno_uf' => $esc($aluno['uf'] ?? $aluno['estado'] ?? '—'),
            'aluno_cidade' => $esc($alunoCidade !== '' ? $alunoCidade : '—'),
            'aluno_codigo' => $esc(trim((string) ($aluno['codigo_aluno'] ?? '')) ?: '—'),
            'aluno_ra' => $esc(trim((string) ($aluno['ra'] ?? '')) ?: '—'),
            'aluno_sexo' => $esc(self::rotuloSexo((string) ($aluno['sexo'] ?? ''))),
            'aluno_filiacao' => $esc(trim((string) ($aluno['nome_mae'] ?? $aluno['mae'] ?? '')) . (empty($aluno['nome_pai'] ?? $aluno['pai'] ?? '') ? '' : ' / ' . ($aluno['nome_pai'] ?? $aluno['pai']))),
            'aluno_naturalidade' => $esc($aluno['naturalidade'] ?? '—'),
            'aluno_nacionalidade' => $esc($aluno['nacionalidade'] ?? '—'),
            'curso_nome' => $esc($mat['curso_nome'] ?? $aluno['curso_nome'] ?? '—'),
            'turno' => $esc($mat['turno'] ?? $aluno['turno'] ?? '—'),
            'matricula_numero' => $esc($mat['numero_matricula'] ?? $mat['id'] ?? '—'),
            'aluno_pais' => $esc(trim((string) ($aluno['pais'] ?? $aluno['pais_origem'] ?? '')) ?: 'Brasil'),
            'resp_nome' => $esc($respNome !== '' ? $respNome : '________________________'),
            'resp_cpf' => $esc($resp0['cpf'] ?? '—'),
            'resp_email' => $esc($resp0['email'] ?? '—'),
            'resp_telefone' => $esc($resp0['telefone'] ?? '—'),
            'resp_parentesco' => $esc($resp0['tipo_vinculo'] ?? '—'),
            'resp_endereco' => '—',
            'turma_nome' => $esc($turma !== '' ? $turma : '—'),
            'turma_frase' => $turma !== ''
                ? ' na turma <span class="destaque">' . $esc($turma) . '</span>'
                    . ($serie !== '' ? ' (' . $esc($serie) . ')' : '')
                : '',
            'serie' => $esc($serie !== '' ? $serie : '—'),
            'organizacao' => $esc($serie !== '' ? $serie : '—'),
            'numero_chamada' => $esc(trim((string) ($mat['numero_chamada'] ?? $aluno['numero_chamada'] ?? '')) ?: '—'),
            'ano_letivo' => $esc($anoLetivo),
            'situacao_matricula' => $esc($situacao),
            'data_entrada' => $fmt($mat['data_entrada'] ?? ''),
            'data_saida' => $fmt($mat['data_saida'] ?? ''),
            'tipo_matricula' => '',
            'data_hoje' => $esc((string) ($viewData['gerado_em'] ?? date('d/m/Y'))),
            'observacoes' => $esc($infoPertinente),
            'info_pertinente' => $esc($infoPertinente),
            'info_pertinente_html' => $infoPertinenteHtml,
            'titulo' => $esc((string) ($viewData['titulo'] ?? 'Documento')),
            'doc_rotulo' => $esc($docRotulo),
            'numero' => (string) (int) ($viewData['numero'] ?? 0),
            'ano' => (string) (int) ($viewData['ano'] ?? date('Y')),
            'cidade_data' => $esc((string) ($viewData['cidade_data'] ?? '')),
            'diretor_nome' => $esc(trim((string) ($unidade['diretor_nome'] ?? '')) ?: "\u{00a0}"),
            'secretario_nome' => $esc(trim((string) ($unidade['secretario_nome'] ?? '')) ?: "\u{00a0}"),
            'periodo_inicio' => $fmt($periodo['inicio'] ?? ''),
            'periodo_fim' => $fmt($periodo['fim'] ?? ''),
            'frequencia_html' => $freqHtml,
            'frequencia_percentual' => $percTxt ?? '—',
            'data_comparecimento' => $dataComp,
            'periodo_texto' => $esc($periodoTexto !== '' ? $periodoTexto : '—'),
            'periodo_texto_frase' => $periodoTexto !== ''
                ? ', no período <span class="destaque">' . $esc($periodoTexto) . '</span>'
                : '',
            'data_evento' => $dataEvento !== '' ? $dataEvento : '____/____/______',
            'aut_horario' => $esc(trim((string) ($aut['horario'] ?? '')) ?: '____:____'),
            'aut_motivo' => $esc(trim((string) ($aut['motivo'] ?? '')) ?: '____________________________________________________'),
            'aut_nome_autorizado' => $esc($aut['nome_autorizado'] ?? ''),
            'aut_documento' => $esc($aut['documento'] ?? ''),
            'aut_parentesco' => $esc($aut['parentesco'] ?? ''),
            'aut_local' => $esc($aut['local'] ?? ''),
            'aut_hora_saida' => $esc($aut['hora_saida'] ?? ''),
            'aut_hora_retorno' => $esc($aut['hora_retorno'] ?? ''),
            'aut_finalidade' => $esc($aut['finalidade'] ?? ''),
            'responsaveis_html' => $respHtml,
            'historico_html' => '',
        ], self::varsResponsaveis($responsaveis));
    }

    /**
     * Dados fictícios para pré-visualizar o PDF do modelo no admin.
     *
     * @return array<string,string>
     */
    public static function varsExemplo(): array
    {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $out = [];
        foreach (self::PLACEHOLDERS as $key => $_label) {
            $out[$key] = '';
        }
        $amostra = [
            'escola_nome' => 'Colégio Almeida Garrett – COLAG',
            'escola_cnpj' => ' · CNPJ: 00.000.000/0001-00',
            'escola_cnpj_numero' => '00.000.000/0001-00',
            'escola_endereco' => 'Rua Marquês de Pombal, 415 — Ribeirão Preto/SP',
            'escola_docs' => 'CNPJ 00.000.000/0001-00 · Tel. (16) 3941-5257',
            'escola_telefone' => '(16) 3941-5257',
            'escola_municipio' => 'Ribeirão Preto',
            'escola_nre' => 'NRE exemplo',
            'entidade_mantenedora' => 'Mantenedora exemplo',
            'escola_origem' => 'Escola Municipal Exemplo',
            'aluno_nome' => 'Maria Eduarda Silva',
            'aluno_nome_civil' => 'Maria Eduarda Silva',
            'aluno_cpf' => '123.456.789-00',
            'aluno_rg' => '12.345.678-9',
            'aluno_cpf_frase' => ', CPF nº 123.456.789-00',
            'aluno_data_nasc' => '15/03/2015',
            'aluno_nasc_frase' => ', nascido(a) em 15/03/2015',
            'aluno_email' => 'maria.eduarda@email.com',
            'aluno_telefone' => '(16) 99999-0000',
            'aluno_endereco' => 'Rua das Flores, 100',
            'aluno_cidade' => 'Ribeirão Preto/SP',
            'aluno_codigo' => '96067',
            'aluno_ra' => '123456789',
            'aluno_sexo' => 'Feminino',
            'aluno_pais' => 'Brasil',
            'matricula_numero' => '2026-0456',
            'curso_nome' => 'Ensino Fundamental',
            'resp_nome' => 'Ana Paula Silva',
            'resp_cpf' => '987.654.321-00',
            'resp_rg' => '98.765.432-1',
            'resp_email' => 'ana.paula@email.com',
            'resp_telefone' => '(16) 98888-1111',
            'resp_celular' => '(16) 98888-1111',
            'resp_parentesco' => 'Mãe',
            'resp_endereco' => 'Rua das Flores, 100',
            'resp_bairro' => 'Centro',
            'resp_cep' => '14000-000',
            'resp_cidade' => 'Ribeirão Preto/SP',
            'resp_estado_civil' => 'Casada',
            'resp2_nome' => 'Carlos Silva',
            'resp2_cpf' => '111.222.333-44',
            'resp2_rg' => '11.222.333-4',
            'resp2_email' => 'carlos.silva@email.com',
            'resp2_telefone' => '(16) 97777-2222',
            'resp2_celular' => '(16) 97777-2222',
            'resp2_parentesco' => 'Pai',
            'resp2_endereco' => 'Rua das Flores, 100',
            'resp2_bairro' => 'Centro',
            'resp2_cep' => '14000-000',
            'resp2_cidade' => 'Ribeirão Preto/SP',
            'resp2_estado_civil' => 'Casado',
            'resp_fin_nome' => 'Ana Paula Silva',
            'resp_fin_cpf' => '987.654.321-00',
            'resp_fin_rg' => '98.765.432-1',
            'resp_fin_email' => 'ana.paula@email.com',
            'resp_fin_telefone' => '(16) 98888-1111',
            'resp_fin_celular' => '(16) 98888-1111',
            'resp_fin_endereco' => 'Rua das Flores, 100',
            'resp_fin_bairro' => 'Centro',
            'resp_fin_cep' => '14000-000',
            'resp_fin_cidade' => 'Ribeirão Preto/SP',
            'pagante1_nome' => 'Ana Paula Silva',
            'pagante1_cpf' => '987.654.321-00',
            'pagante1_percentual' => '100%',
            'pagante2_nome' => '',
            'pagante2_cpf' => '',
            'pagante2_percentual' => '',
            'pagante3_nome' => '',
            'pagante3_cpf' => '',
            'pagante3_percentual' => '',
            'pagante_modo' => 'Único pagante',
            'documento_assinatura' => 'Contrato de Matrícula',
            'valor_anuidade' => 'R$ 13.000,00',
            'valor_parcela' => 'R$ 1.000,00',
            'valor_liquido_parcela' => 'R$ 950,00',
            'valor_primeira_parcela' => 'R$ 1.000,00',
            'desconto_primeira' => 'R$ 50,00',
            'desconto_primeira_obs' => '(pontualidade)',
            'valor_liquido_primeira' => 'R$ 950,00',
            'qtd_parcelas_primeira' => '1',
            'valor_mensalidades_liq' => 'R$ 11.400,00',
            'desconto_parcela' => 'R$ 50,00',
            'num_parcelas' => '12',
            'data_rematricula' => date('d/m/Y'),
            'desc1_nome' => 'Pontualidade',
            'desc1_valor' => 'R$ 50,00',
            'desc2_nome' => 'Irmãos',
            'desc2_valor' => 'R$ 30,00',
            'desc3_nome' => '',
            'desc3_valor' => '',
            'desc4_nome' => '',
            'desc4_valor' => '',
            'turma_nome' => '5º Ano A',
            'turma_frase' => ' na turma 5º Ano A',
            'serie' => '5º Ano',
            'organizacao' => 'Ensino Médio',
            'numero_chamada' => '12',
            'ano_letivo' => date('Y'),
            'situacao_matricula' => 'Ativa',
            'data_entrada' => '01/02/' . date('Y'),
            'data_saida' => '',
            'tipo_matricula' => 'Rematrícula',
            'data_hoje' => date('d/m/Y'),
            'observacoes' => 'Aluno com bom aproveitamento. Sem pendências de documentação.',
            'info_pertinente' => 'Anos/séries: 2024–2025 — 4º e 5º anos',
            'info_pertinente_html' => '<ul><li>2024 — 4º ano</li><li>2025 — 5º ano</li></ul>',
            'titulo' => 'Pré-visualização do modelo',
            'doc_rotulo' => 'Documento',
            'numero' => '001',
            'ano' => date('Y'),
            'cidade_data' => 'Ribeirão Preto, ' . date('d') . ' de julho de ' . date('Y'),
            'diretor_nome' => 'Diretor(a) Exemplo',
            'secretario_nome' => 'Secretário(a) Exemplo',
            'periodo_inicio' => '01/02/' . date('Y'),
            'periodo_fim' => '30/06/' . date('Y'),
            'frequencia_html' => '<p>Frequência exemplo: 95%</p>',
            'data_comparecimento' => date('d/m/Y'),
            'periodo_texto' => 'manhã',
            'periodo_texto_frase' => 'no período da manhã',
            'data_evento' => date('d/m/Y'),
            'aut_horario' => '11h30',
            'aut_motivo' => 'Consulta médica',
            'aut_nome_autorizado' => 'João da Silva',
            'aut_documento' => 'RG 12.345.678-9',
            'aut_parentesco' => 'Tio',
            'aut_local' => 'Unidade I',
            'aut_hora_saida' => '11h30',
            'aut_hora_retorno' => '14h00',
            'aut_finalidade' => 'Consulta',
            'responsaveis_html' => '<p>Ana Paula Silva (mãe) · Carlos Silva (pai)</p>',
            'historico_html' => self::htmlHistoricoAmostra(),
            'razao_social' => 'Centro Educacional e Cultural Almeida Santos LTDA.',
            'cnpj_layout' => '00.000.000/0001-00',
            'rodape_unidades' => 'Unidade I — Rua Marquês de Pombal, 415',
            'assinante_nome' => 'Diretor(a) Exemplo',
            'assinante_cargo' => 'Direção',
            'logo_html' => '',
            'aluno_foto_html' => '<span style="display:inline-block;width:25mm;height:30mm;border:1px solid #ccc;text-align:center;padding-top:10mm;box-sizing:border-box;">Foto do aluno</span>',
            'quadro_notas_html' => self::htmlQuadroNotasAmostra(),
            'boletim_html' => self::htmlQuadroNotasAmostra(),
            'quadro_notas_b1_html' => self::htmlQuadroNotasAmostra(),
            'quadro_notas_b2_html' => self::htmlQuadroNotasAmostra(),
            'quadro_notas_b3_html' => self::htmlQuadroNotasAmostra(),
            'quadro_notas_b4_html' => self::htmlQuadroNotasAmostra(),
            'identidade_html' => '<table class="dados"><tr><td class="label">Nome</td><td>Maria Eduarda Silva</td></tr><tr><td class="label">CPF</td><td>123.456.789-00</td></tr></table>',
            'trajetoria_html' => '<table class="dados"><tr><td>2024</td><td>8º Ano</td><td>EMEF Exemplo</td><td>externo</td><td>Aprovado</td></tr></table>',
            'documentos_html' => '<table class="dados"><tr><td>Certidão de nascimento</td><td>entregue</td></tr></table>',
            'sed_html' => '<table class="dados"><tr><td>CPF ou RG</td><td>Ok</td></tr></table>',
            'situacao_final' => 'Aprovado',
            'situacao_periodo_html' => '<div class="situacao-periodo"><p style="margin:2px 0">3º Trimestre · Abaixo da média no período: Biologia. Atingiu a média após recuperação: História, Matemática.</p></div>',
            'frequencia_percentual' => '95,0%',
            'tabela_html' => self::htmlAtaAmostra(),
            'titulo_relatorio' => 'Relatório de fechamento',
            'periodo_label' => '2º bimestre',
            'periodo_nome' => '2º bimestre',
            'pagina' => '1',
            'total_paginas' => '1',
            'total_alunos' => '28',
            'total_homologados' => '26',
            'total_pendencias' => '2',
            'etapa' => 'Ensino Fundamental — Anos Finais',
            'turno' => 'Matutino',
            'aluno_filiacao' => 'Maria da Silva / Carlos da Silva',
            'aluno_naturalidade' => 'Ribeirão Preto/SP',
            'aluno_nacionalidade' => 'Brasileira',
            'carga_horaria_total' => '1.000 h',
            'proxima_serie' => '9º Ano',
            'dias_letivos' => '200',
            'conselho_label' => 'Homologado em 18/12/2026',
            'ata_totais' => 'Total de alunos: 6 | Aprovados: 6 | Retidos: 0 | Transferidos: 0',
            'data_extenso' => '18 de dezembro de 2026',
            'codigo_validacao' => 'EDUCA-2026-00125',
        ];
        foreach ($amostra as $k => $v) {
            $htmlKeys = [
                'aluno_foto_html', 'logo_html', 'frequencia_html', 'info_pertinente_html', 'responsaveis_html',
                'historico_html', 'quadro_notas_html', 'tabela_html',
                'identidade_html', 'trajetoria_html', 'documentos_html', 'sed_html',
            ];
            $out[$k] = in_array($k, $htmlKeys, true) ? $v : $esc($v);
        }
        return array_replace($out, QuadroBoletimEditavelService::variaveis($out['quadro_notas_html'] ?? ''));
    }

    /**
     * @param array<string,string> $vars
     */
    /** Variáveis montadas na emissão a partir de um prefixo (célula do quadro, campo do pedido, nota). */
    public const PREFIXOS_DE_VARIAVEL = ['boletim_celula', 'cv_', 'nota_', 'falta_', 'media_final_', 'media_anual_', 'evento_'];

    /**
     * Volta 6, ajuste 6.3: variáveis {{...}} do modelo que a Educa não conhece (nome digitado errado).
     * Na emissão elas virariam texto vazio sem ninguém saber; o editor avisa ao salvar.
     *
     * @param array<string,mixed> $estrutura
     * @return list<string>
     */
    public static function variaveisDesconhecidas(array $estrutura): array
    {
        $json = json_encode($estrutura, JSON_UNESCAPED_UNICODE);
        if (!is_string($json) || preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $json, $m) === 0) {
            return [];
        }
        $conhecidas = array_flip(array_merge(
            array_keys(self::PLACEHOLDERS),
            array_keys(self::PLACEHOLDER_ALIASES),
            array_values(self::PLACEHOLDER_ALIASES)
        ));
        $out = [];
        foreach ($m[1] as $bruta) {
            $chave = strtolower($bruta);
            if (isset($conhecidas[$chave])) {
                continue;
            }
            foreach (self::PREFIXOS_DE_VARIAVEL as $prefixo) {
                if (str_starts_with($chave, $prefixo)) {
                    continue 2;
                }
            }
            $out[$chave] = $chave;
        }
        ksort($out);

        return array_values($out);
    }

    public function aplicarPlaceholders(string $html, array $vars): string
    {
        if ($html === '') {
            return '';
        }

        if (preg_match('/\{\{\s*(?:nota_|falta_|media_final_|media_anual_|evento_)/i', $html)) {
            $academico = CamposAcademicosDocumentoService::doQuadro((string) ($vars['quadro_notas_html'] ?? ''));
            $vars = array_replace($vars, $academico['vars']);
        }
        if (preg_match('/\{\{\s*boletim_celula_t/i', $html) === 1) {
            $vars = array_replace($vars, QuadroBoletimEditavelService::variaveis((string) ($vars['quadro_notas_html'] ?? '')));
        }
        if (preg_match('/\{\{\s*boletim_celula_layout_/i', $html) === 1) {
            $vars = array_replace($vars, QuadroBoletimEditavelService::variaveis((string) ($vars['boletim_html'] ?? ''), true));
        }

        // 0) Blocos condicionais {{#se:campo}}...{{/se:campo}} e atalho {{#se_resp2}}...{{/se_resp2}}
        $html = $this->aplicarBlocosCondicionais($html, $vars);

        // 1) Canônicos {{campo}}
        $html = (string) preg_replace_callback(
            '/\{\{\s*([a-z0-9_]+)\s*\}\}/i',
            static function (array $m) use ($vars): string {
                $key = strtolower($m[1]);
                if (!array_key_exists($key, $vars)) {
                    return str_starts_with($key, QuadroBoletimEditavelService::PREFIXO) ? '—' : '';
                }
                return (string) $vars[$key];
            },
            $html
        );

        // 2) Aliases legados @campo (Word / sistema antigo)
        $aliases = self::PLACEHOLDER_ALIASES;
        $html = (string) preg_replace_callback(
            '/@([a-zA-Z0-9_][a-zA-Z0-9_]*)/',
            static function (array $m) use ($vars, $aliases): string {
                $raw = strtolower($m[1]);
                $canonical = $aliases[$raw] ?? $raw;
                if (!array_key_exists($canonical, $vars)) {
                    return '';
                }
                return (string) $vars[$canonical];
            },
            $html
        );

        return $this->omitirCpfVazio($html);
    }

    /**
     * Declaração sem CPF não imprime o rótulo seguido de traço.
     */
    private function omitirCpfVazio(string $html): string
    {
        $vazio = '(?:—|-|–|&mdash;|&#8212;|&ndash;)?';
        $html = preg_replace(
            '/<tr>\s*<td[^>]*>\s*CPF(?:\/CIN)?\s*<\/td>\s*<td[^>]*>\s*' . $vazio . '\s*<\/td>\s*<\/tr>/iu',
            '',
            $html
        ) ?? $html;
        $html = preg_replace('/CPF\/CIN:\s*(?:—|-|–|&mdash;|&#8212;|&ndash;)(?=\s|<)/iu', '', $html) ?? $html;
        $html = preg_replace('/CPF\/CIN:\s*(?=<)/iu', '', $html) ?? $html;
        $html = preg_replace('/\s+e\s+CPF\s*,/iu', '', $html) ?? $html;
        $html = preg_replace('/\s+e\s+CPF(?=\s*[.,]|\s*<|\s*$)/iu', '', $html) ?? $html;

        return $this->limparPontuacaoAposPlaceholders($html);
    }

    /**
     * Depois de substituir variáveis (CPF vazio, etc.): tira espaço/nbsp/quebra
     * e tags vazias imediatamente antes de , . ;
     */
    private function limparPontuacaoAposPlaceholders(string $html): string
    {
        // Espaço/nbsp colado no fim do conteúdo inline (ex.: <strong>RA </strong>,).
        $html = preg_replace(
            '/(?:&nbsp;|\s|\x{00A0}|\r|\n|\t)+(?=<\/(?:strong|b|span|em|i|u)>)/iu',
            '',
            $html
        ) ?? $html;
        // Pares vazios entre o valor e a vírgula (ex.: <span></span> ,) — não remove </strong> com conteúdo.
        $html = preg_replace(
            '/(?:<(?:span|strong|b|em|i|u)(?:\s[^>]*)?>\s*<\/(?:span|strong|b|em|i|u)>\s*)+(?=[,.;])/iu',
            '',
            $html
        ) ?? $html;
        $html = preg_replace('/(?:&nbsp;|\s|\x{00A0}|\r|\n|\t)+([,.;])/u', '$1', $html) ?? $html;

        return $html;
    }

    /**
     * Versões anteriores do editor podiam salvar o rótulo visível no lugar
     * do token. Recupera apenas os pares rótulo/valor conhecidos do passeio.
     */
    private function recuperarCamposPasseioNaEmissao(array $partes, array $campos, array $vars): array
    {
        $rotulos = [
            'cv_aut_finalidade' => 'Finalidade(?: do passeio)?',
            'cv_aut_local' => 'Local(?: do passeio)?',
            'cv_data_evento' => 'Data(?: do evento| do passeio)?',
            'cv_aut_hora_saida' => '(?:(?:Hora|Horário)(?: de)? )?Saída',
            'cv_aut_hora_retorno' => '(?:(?:Hora|Horário)(?: de)? )?Retorno',
        ];
        $html = implode('', $partes);
        foreach ($campos as $campo) {
            $chave = $campo['chave'];
            if (!isset($rotulos[$chave]) || !array_key_exists($chave, $vars)) {
                continue;
            }
            $alias = substr($chave, 3);
            if (preg_match('/\{\{\s*(?:cv_)?' . preg_quote($alias, '/') . '\s*\}\}/i', $html)) {
                continue;
            }
            $rotuloSalvo = preg_quote(htmlspecialchars($campo['rotulo'], ENT_QUOTES, 'UTF-8'), '~');
            $espaco = '(?:\s|&nbsp;)*';
            $padrao = '~(<(p|td|th|div)\b[^>]*>' . $espaco
                . '(?:<(?:strong|b)\b[^>]*>' . $espaco . ')?' . $rotulos[$chave]
                . $espaco . ':' . $espaco . '(?:</(?:strong|b)>' . $espaco . ')?)'
                . $rotuloSalvo . '(?=' . $espaco . '</\2>)~iu';
            foreach ($partes as &$parte) {
                $parte = preg_replace($padrao, '$1{{' . $chave . '}}', $parte) ?? $parte;
            }
            unset($parte);
        }
        return $partes;
    }

    /**
     * Remove ou mantém trechos do HTML conforme o valor de um placeholder.
     * Sintaxe: {{#se:resp2_nome}}...{{/se:resp2_nome}}
     * Atalhos: {{#se_resp2}}...{{/se_resp2}} (= resp2_nome)
     *          {{#se_resp_fin}}...{{/se_resp_fin}} (= resp_fin_nome)
     *
     * @param array<string,string> $vars
     */
    public function aplicarBlocosCondicionais(string $html, array $vars): string
    {
        $atalhos = [
            'se_resp2' => 'resp2_nome',
            'se_resp_fin' => 'resp_fin_nome',
            'se_resp3' => 'resp_fin_nome',
        ];

        // Atalhos {{#se_resp2}}...{{/se_resp2}}
        foreach ($atalhos as $tag => $campo) {
            $html = (string) preg_replace_callback(
                '/\{\{\s*#' . preg_quote($tag, '/') . '\s*\}\}(.*?)\{\{\s*\/' . preg_quote($tag, '/') . '\s*\}\}/is',
                function (array $m) use ($vars, $campo): string {
                    return $this->valorPreenchido($vars[$campo] ?? '') ? $m[1] : '';
                },
                $html
            );
        }

        // Genérico {{#se:campo}}...{{/se:campo}}
        $html = (string) preg_replace_callback(
            '/\{\{\s*#se:([a-z0-9_]+)\s*\}\}(.*?)\{\{\s*\/se:\1\s*\}\}/is',
            function (array $m) use ($vars): string {
                $campo = strtolower($m[1]);
                return $this->valorPreenchido($vars[$campo] ?? '') ? $m[2] : '';
            },
            $html
        );

        // Atalho {{#cpf}}...{{/cpf}} (e qualquer campo já preenchido nas variáveis)
        $html = (string) preg_replace_callback(
            '/\{\{\s*#([a-z0-9_]+)\s*\}\}(.*?)\{\{\s*\/\1\s*\}\}/is',
            function (array $m) use ($vars): string {
                $campo = strtolower($m[1]);
                if ($campo === 'se' || str_starts_with($campo, 'se_')) {
                    return $m[0];
                }
                return $this->valorPreenchido($vars[$campo] ?? '') ? $m[2] : '';
            },
            $html
        );

        // Remove <p> vazios deixados por blocos condicionais
        $html = (string) preg_replace('/<p[^>]*>\s*(?:<br\s*\/?\s*>|\s)*<\/p>/i', '', $html);

        return $html;
    }

    private function valorPreenchido(string $valor): bool
    {
        $v = trim(html_entity_decode(strip_tags($valor), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($v === '') {
            return false;
        }
        $vazios = ['—', '-', '–', 'n/a', 'na', 'null', 'undefined'];
        return !in_array(mb_strtolower($v), $vazios, true);
    }

    public function normalizarCodigo(string $codigo): string
    {
        $codigo = strtolower(trim($codigo));
        $codigo = preg_replace('/[^a-z0-9_]+/', '_', $codigo) ?? '';
        return trim($codigo, '_');
    }

    /**
     * Permite gravar de novo um histórico pronto sem esbarrar no código já usado.
     */
    private function codigoDisponivel(string $codigo): string
    {
        $codigo = $this->normalizarCodigo($codigo);
        if ($codigo === '') {
            return $codigo;
        }
        $base = $codigo;
        $n = 2;
        while ($n < 30) {
            $dup = $this->db->fetch(
                'SELECT id FROM secretaria_modelos_documentos WHERE codigo = ? LIMIT 1',
                [$codigo]
            );
            if (!$dup) {
                return $codigo;
            }
            $codigo = $base . '_' . $n;
            $n++;
        }

        return $base . '_' . date('His');
    }

    private function cssSimples(array $modelo = []): string
    {
        $margem = $this->margemMm($modelo);
        $lh = number_format($this->espacamentoLinha($modelo), 2, '.', '');
        return <<<CSS
  @page { margin: {$margem}mm; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 11pt; color: #222; line-height: {$lh}; margin: 0; }
  h1,h2,h3 { color: #111; }
  p { margin: 0 0 8px; }
  table { width: 100%; border-collapse: collapse; margin: 8px 0; }
  th, td { border: 1px solid #ccc; padding: 4px 6px; }
  th { background: #9ca3af; color: #111; }
  table.quadro-notas { font-size: inherit; }
  table.quadro-notas th, table.quadro-notas td { font-size: inherit !important; padding: 3px 4px; }
  .page-break { page-break-after: always; break-after: page; }
CSS;
    }

    /**
     * Margem e corpo do PDF iguais aos da folha do editor.
     *
     * @param array<string,mixed> $estrutura
     * @param array<string,mixed> $modelo
     */
    private function cssPaginaDaEstrutura(array $estrutura, array $modelo): string
    {
        $page = is_array($estrutura['page'] ?? null) ? $estrutura['page'] : [];
        $m = is_array($page['margin'] ?? null) ? $page['margin'] : [];
        $padrao = $this->margemMm($modelo);
        $top = $this->margemDaPagina($m['top'] ?? $padrao);
        $right = $this->margemDaPagina($m['right'] ?? $padrao);
        $bottom = $this->margemDaPagina($m['bottom'] ?? $padrao);
        $left = $this->margemDaPagina($m['left'] ?? $padrao);
        [$largura, $altura] = $this->medidasPaginaMm($estrutura);
        $lh = number_format($this->espacamentoLinha($modelo), 2, '.', '');
        $topCss = number_format($top, 1, '.', '');
        $rightCss = number_format($right, 1, '.', '');
        $bottomCss = number_format($bottom, 1, '.', '');
        $leftCss = number_format($left, 1, '.', '');

        return <<<CSS
  @page { size: {$largura}mm {$altura}mm; margin: {$topCss}mm {$rightCss}mm {$bottomCss}mm {$leftCss}mm; }
  body { font-size: 11pt; line-height: {$lh}; margin: 0; }
CSS;
    }

    /**
     * Colunas tipo Elementor: sem borda no PDF, vertical-align via style inline.
     */
    private function cssEstrutura(): string
    {
        return <<<CSS
  table.doc-linha { width: 100% !important; border-collapse: collapse; table-layout: fixed; margin: 0 0 8px 0; border: none !important; page-break-inside: auto; }
  table.doc-linha > tbody > tr > td { border: none !important; background: transparent !important; padding: 0 2px; }
  table.doc-linha p, table.doc-linha h1, table.doc-linha h2, table.doc-linha h3 { margin: 0; }
  table.doc-linha table:not(.seed-folha):not(.edoc-grade-livre) { width: 100%; margin: 0 !important; border-collapse: collapse; height: auto !important; }
  table.doc-linha table.seed-folha { margin: 0; border-collapse: collapse; }
  figure.table { width: 100%; margin: 0 0 10px 0; }
  figure.table table { width: 100%; }
  table.dados { margin: 8px 0; }
  table.dados td, table.dados th { border: 1px solid #ccc; }
  table.ata { width: 100%; border-collapse: collapse; table-layout: fixed; margin: 4px 0 2px; font-size: 8pt; }
  table.ata th, table.ata td { border: 1px solid #d1d5db; padding: 3px 4px; vertical-align: middle; word-wrap: break-word; }
  table.ata th { background: #f3f4f6; font-size: 7.5pt; text-align: center; font-weight: bold; }
  table.ata td { text-align: center; }
  table.ata td:nth-child(3), table.ata th:nth-child(3) { text-align: left; }
  .tabela-coletiva-wrap, .tabela-coletiva-wrap table.ata { page-break-inside: auto; break-inside: auto; }
  table.ata thead { display: table-header-group; }
  table.ata tr { page-break-inside: avoid; break-inside: avoid; }
  table.ident-boletim { width: 100%; border-collapse: collapse; margin: 0 0 10px; }
  table.ident-boletim td { border: 1px solid #d1d5db; padding: 4px 6px; font-size: 8pt; }
  table.ident-boletim td.label { background-color: #9ca3af; color: #111; font-weight: bold; width: 12%; }
  table.quadro-notas { width: 100%; border-collapse: collapse; margin: 4px 0 8px; font-size: inherit; border: 1px solid #9ca3af; }
  table.quadro-notas th, table.quadro-notas td { border: 1px solid #d1d5db; padding: 4px 5px; font-size: inherit !important; }
  table.quadro-notas th { font-weight: bold; text-align: center; text-transform: uppercase; letter-spacing: .02em; color: #374151; }
  table.quadro-notas td.comp, table.quadro-notas th.comp { text-align: left; text-transform: none; letter-spacing: 0; color: #111827; font-weight: 600; }
  table.quadro-notas td.num { text-align: center; }
  table.quadro-notas td.final, table.quadro-notas th.final { font-weight: 600; }
  .quadro-notas-wrap, .doc-quadro-fit {
    font-size: inherit; width: 100%; max-width: 100%; overflow: visible;
    page-break-inside: avoid; break-inside: avoid;
  }
  .quadro-notas-wrap .overflow-x-auto,
  .quadro-notas-wrap .overflow-auto,
  .doc-quadro-fit .overflow-x-auto,
  .doc-quadro-fit .overflow-auto { overflow: visible !important; max-width: none !important; }
  .quadro-notas-wrap table,
  .quadro-notas-wrap .boletim-quadro-tabela,
  .doc-quadro-fit table,
  .doc-quadro-fit .boletim-quadro-tabela {
    width: 100% !important; max-width: 100% !important; min-width: 0 !important;
    table-layout: fixed !important; border-collapse: collapse; font-size: inherit !important;
    page-break-inside: avoid; break-inside: avoid;
  }
  .quadro-notas-wrap th, .quadro-notas-wrap td,
  .doc-quadro-fit th, .doc-quadro-fit td {
    padding: 1px 2px !important; font-size: inherit !important; line-height: 1.05 !important;
    white-space: normal !important; word-break: normal !important; overflow-wrap: normal !important;
    min-width: 0 !important; border: 0.4pt solid #6b7280; vertical-align: middle;
  }
  .quadro-notas-wrap table.boletim-quadro-tabela > thead > tr:first-child > th:first-child,
  .doc-quadro-fit table.boletim-quadro-tabela > thead > tr:first-child > th:first-child { width: 14%; }
  .quadro-notas-wrap table.quadro-notas th.comp,
  .quadro-notas-wrap table.quadro-notas td.comp,
  .doc-quadro-fit table.quadro-notas th.comp,
  .doc-quadro-fit table.quadro-notas td.comp {
    width: 34% !important; text-align: left !important; white-space: nowrap !important;
    word-break: normal !important; overflow-wrap: normal !important;
    padding: 3px 6px !important; line-height: 1.2 !important;
  }
  .quadro-notas-wrap table.quadro-notas td.num,
  .doc-quadro-fit table.quadro-notas td.num {
    text-align: center !important; white-space: nowrap !important; padding: 3px 2px !important;
  }
  .quadro-notas-wrap tbody > tr > td:first-child, .doc-quadro-fit tbody > tr > td:first-child { text-align: left; }
  .quadro-notas-wrap thead th[colspan="2"], .doc-quadro-fit thead th[colspan="2"] { font-size: 0.85em !important; }
  .quadro-notas-wrap thead, .doc-quadro-fit thead { display: table-header-group; }
  .quadro-notas-wrap tr, .doc-quadro-fit tr { page-break-inside: avoid; break-inside: avoid; }
  .doc-logo-el { max-width: 100%; }
  .doc-logo-el img {
    max-width: 100% !important; max-height: none !important;
    width: auto !important; height: auto !important;
    display: inline-block; vertical-align: middle; object-fit: contain;
  }
  table.doc-linha img { max-width: 100%; }
  figure.image, .image { margin: 4px 0; }
  .image img { max-width: 100%; height: auto; }
  .image-style-align-left { float: left; margin: 0 10px 8px 0; }
  .image-style-align-right { float: right; margin: 0 0 8px 10px; }
  .image-style-align-center, .image-style-block-align-center { display: table; margin: 0 auto; }
  .doc-secao { page-break-inside: auto; }
  h1 { margin: 0; font-size: 16pt; }
CSS;
    }

    private function cssGradeSolta(): string
    {
        $fiel = $this->cssFolhaOficialArquivo();

        return $fiel . <<<CSS
  table.seed-compacta {
    width: 100%; margin: 0; table-layout: fixed; border-collapse: collapse;
  }
  table.seed-compacta td, table.seed-compacta th {
    padding: 0 1px; font-size: 6.5pt; line-height: 1.05;
    vertical-align: middle; overflow: hidden;
  }
  table.seed-folha, table.seed-compacta { page-break-inside: auto; break-inside: auto; }
  table.seed-folha tr, table.seed-compacta tr { page-break-inside: auto; break-inside: auto; }
CSS;
    }

    private function cssFolhaOficialArquivo(): string
    {
        $caminho = dirname(__DIR__, 4) . '/public/static/css/folha-oficial.css';
        if (!is_file($caminho)) {
            return '';
        }
        $css = file_get_contents($caminho);

        return is_string($css) ? $css . "\n" : '';
    }

    /**
     * A identificação da ficha é uma tabela de duas colunas. No PDF, table-layout
     * fixo só respeita a largura do rótulo se o colgroup existir.
     */
    private function garantirColunasFicha(string $html): string
    {
        $ajustado = preg_replace_callback(
            '/<table\b[^>]*\bedoc-ficha-campos\b[^>]*>.*?<\/table>/is',
            function (array $m): string {
                $tabela = $m[0];
                if (stripos($tabela, '<colgroup') !== false || !$this->tabelaFichaDuasColunas($tabela)) {
                    return $tabela;
                }
                if (preg_match('/^<table\b[^>]*\bstyle="/i', $tabela) === 1) {
                    $tabela = preg_replace('/^(<table\b[^>]*\bstyle=")/i', '$1table-layout:fixed;', $tabela, 1) ?? $tabela;
                } else {
                    $tabela = preg_replace('/^<table\b/i', '<table style="table-layout:fixed"', $tabela, 1) ?? $tabela;
                }

                return preg_replace(
                    '/^(<table\b[^>]*>)/i',
                    '$1<colgroup><col style="width:38%"><col style="width:62%"></colgroup>',
                    $tabela,
                    1
                ) ?? $tabela;
            },
            $html
        );

        return is_string($ajustado) ? $ajustado : $html;
    }

    private function tabelaFichaDuasColunas(string $tabela): bool
    {
        if (preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $tabela, $linhas) < 1) {
            return false;
        }
        $viuPar = false;
        foreach ($linhas[1] ?? [] as $miolo) {
            preg_match_all('/<(?:th|td)\b/i', (string) $miolo, $celulas);
            $n = count($celulas[0]);
            if ($n === 1) {
                continue;
            }
            if ($n !== 2) {
                return false;
            }
            $viuPar = true;
        }

        return $viuPar;
    }

    /**
     * A folha impressa usa a mesma caixa do editor: página sem margem do navegador
     * e o recuo desenhado como preenchimento interno.
     *
     * @param array<string,mixed> $estrutura
     */
    private function cssFolhaImpressa(array $estrutura, bool $rodapeNoFim): string
    {
        $page = is_array($estrutura['page'] ?? null) ? $estrutura['page'] : [];
        $m = is_array($page['margin'] ?? null) ? $page['margin'] : [];
        $top = number_format($this->margemDaPagina($m['top'] ?? 15), 1, '.', '');
        $right = number_format($this->margemDaPagina($m['right'] ?? 15), 1, '.', '');
        $bottom = number_format($this->margemDaPagina($m['bottom'] ?? 15), 1, '.', '');
        $left = number_format($this->margemDaPagina($m['left'] ?? 15), 1, '.', '');
        [$largura, $altura] = $this->medidasPaginaMm($estrutura);

        $mioloAltura = number_format(max(20, $altura - (float) $top - (float) $bottom), 1, '.', '');
        // No Dompdf, a margem de html substitui a margem de @page.
        $deslocarTopo = -(float) $top;
        $deslocarEsquerda = -(float) $left;

        return <<<CSS
  @page { size: {$largura}mm {$altura}mm; margin: {$top}mm {$right}mm {$bottom}mm {$left}mm; }
  html { padding: 0; }
  body.folha-impressa img.folha-fundo {
    position: fixed; top: {$deslocarTopo}mm; left: {$deslocarEsquerda}mm;
    z-index: -1; display: block; max-width: none !important; max-height: none !important;
    margin: 0; padding: 0; border: 0;
  }
  body.folha-impressa, body.folha-impressa * {
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  body.folha-impressa {
    margin: 0;
    padding: 0;
    background: transparent;
    font-family: "DejaVu Sans", Arial, Helvetica, sans-serif;
    font-size: 11pt;
    color: #222;
  }
  @supports (display: flex) {
    body.folha-impressa .doc-pagina-ancorada,
    body.folha-impressa.rodape-no-fim {
      display: flex;
      flex-direction: column;
      min-height: {$mioloAltura}mm;
    }
    body.folha-impressa .doc-pagina-ancorada > .doc-rodape-fim,
    body.folha-impressa.rodape-no-fim .doc-rodape-fim { margin-top: auto; }
  }
  .doc-rodape-fim { page-break-inside: avoid; break-inside: avoid; }
  body.folha-impressa table.doc-linha { margin: 0 0 8px !important; }
  body.folha-impressa table.doc-linha > tbody > tr > td {
    box-sizing: border-box;
    padding: 0 2px !important;
    border: none !important;
  }
  body.folha-impressa table.doc-linha table.edoc-ficha-campos,
  body.folha-impressa table.doc-linha table.edoc-ficha-ano { margin: 0 0 6px !important; }
  body.folha-impressa table.doc-linha table:not(.seed-folha):not(.edoc-grade-livre):not(.edoc-ficha-campos):not(.edoc-ficha-ano) { margin: 0 0 8px !important; }
  body.folha-impressa table:not(.doc-linha):not(.seed-folha):not(.edoc-grade-livre) { width: 100%; margin: 0 0 8px; border-collapse: collapse; }
  body.folha-impressa table:not(.doc-linha):not(.seed-folha):not(.edoc-grade-livre) td,
  body.folha-impressa table:not(.doc-linha):not(.seed-folha):not(.edoc-grade-livre) th {
    border: 1px solid #d1d5db;
    font-size: 8pt;
    line-height: 1.25;
    padding: 3px 5px;
    vertical-align: middle;
    overflow-wrap: break-word;
  }
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) {
    width: 100%;
    table-layout: fixed;
    margin: 0 0 8px !important;
  }
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) td,
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) th {
    font-size: 6.5pt;
    line-height: 1.15;
    padding: 1px 2px;
    text-align: center;
    overflow-wrap: normal;
    word-break: normal;
  }
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) th {
    background: #9ca3af;
    color: #111;
    font-weight: 600;
  }
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) th[colspan] {
    background: #6b7280;
    color: #fff;
    text-align: center;
  }
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) td:not(:nth-child(2)) {
    white-space: nowrap;
  }
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) td:nth-child(2),
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) th:nth-child(2),
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) th[colspan],
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) th[rowspan] {
    white-space: normal;
  }
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) td:nth-child(2),
  body.folha-impressa table.edoc-ficha-grade:not(.doc-linha) th:nth-child(2) {
    text-align: left;
  }
  body.folha-impressa table.edoc-ficha-campos:not(.doc-linha),
  body.folha-impressa table.edoc-ficha-ano:not(.doc-linha) {
    width: 100%;
    margin: 0 0 6px;
  }
  body.folha-impressa table.edoc-ficha-campos:not(.doc-linha) th,
  body.folha-impressa table.edoc-ficha-campos:not(.doc-linha) td,
  body.folha-impressa table.edoc-ficha-ano:not(.doc-linha) td {
    font-size: 8pt;
    line-height: 1.25;
    padding: 2px 5px;
    text-align: left;
    overflow-wrap: normal;
    word-break: normal;
  }
  body.folha-impressa table.edoc-ficha-campos:not(.doc-linha) th[colspan] {
    text-align: center;
    background: #d9d9d9;
    font-weight: 700;
  }
  body.folha-impressa table.edoc-ficha-campos:has(colgroup) { table-layout: fixed; }
  body.folha-impressa table.edoc-ficha-campos:not(.doc-linha) tr th:not([colspan]) {
    font-weight: 700;
    background: #9ca3af;
    color: #111;
    white-space: nowrap;
  }
  body.folha-impressa table.edoc-ficha-campos:not(.doc-linha):not(:has(colgroup)) tr th:not([colspan]) {
    width: 38%;
  }
  body.folha-impressa table.doc-linha:has(table.edoc-grade-livre) { margin: 0 !important; }
  body.folha-impressa table.edoc-grade-livre { margin: 0 !important; }
  body.folha-impressa table.edoc-grade-livre p { margin: 0 !important; }
  body.folha-impressa table.edoc-grade-livre td,
  body.folha-impressa table.edoc-grade-livre th {
    padding: 0.15mm 0.35mm !important;
    line-height: 1 !important;
    font-size: 6.5pt !important;
    box-sizing: border-box;
  }
  body.folha-impressa table.edoc-grade-livre td.edoc-vert,
  body.folha-impressa table.edoc-grade-livre th.edoc-vert,
  body.folha-impressa table.edoc-grade-livre td.edoc-logo {
    padding: 0 !important;
  }
  body.folha-impressa table.edoc-grade-livre td.edoc-logo {
    line-height: 0 !important;
  }
  body.folha-impressa table.edoc-grade-livre td.edoc-titulo,
  body.folha-impressa table.edoc-grade-livre th.edoc-titulo {
    font-size: 9pt !important;
  }
  body.folha-impressa table.edoc-grade-livre td.edoc-sub,
  body.folha-impressa table.edoc-grade-livre th.edoc-sub {
    font-size: 7.5pt !important;
  }
  .tabela-coletiva-wrap table.ata {
    table-layout: fixed !important;
    width: 100% !important;
  }
  .tabela-coletiva-wrap table.ata th,
  .tabela-coletiva-wrap table.ata td {
    font-size: var(--ata-fonte, 8pt) !important;
    padding-left: var(--ata-espaco, 5px) !important;
    padding-right: var(--ata-espaco, 5px) !important;
  }
CSS;
    }

    /**
     * Larguras gravadas ao arrastar as colunas da grade no editor.
     *
     * @param array<string,mixed>|null $estrutura
     * @return list<float>
     */
    private function largurasAtaDaEstrutura(?array $estrutura): array
    {
        if ($estrutura === null) {
            return [];
        }
        $achou = [];
        $visitar = function (mixed $no) use (&$visitar, &$achou): void {
            if ($achou !== [] || !is_array($no)) {
                return;
            }
            if (($no['type'] ?? '') === 'tabela_coletiva') {
                $lista = is_array($no['props']['largurasColunas'] ?? null) ? $no['props']['largurasColunas'] : [];
                $numeros = [];
                foreach ($lista as $valor) {
                    if (is_numeric($valor) && (float) $valor > 0) {
                        $numeros[] = (float) $valor;
                    }
                }
                if (count($numeros) >= 5) {
                    $achou = $numeros;
                }

                return;
            }
            foreach ($no as $filho) {
                if (is_array($filho)) {
                    $visitar($filho);
                }
            }
        };
        $visitar($estrutura);

        return $achou;
    }

    /**
     * Margem da folha desenhada no editor, em mm, com um decimal.
     * A ficha oficial usa 2 mm; o mínimo de 8 mm fica só no campo legado do modelo.
     */
    private function margemDaPagina(mixed $valor): float
    {
        $m = round((float) str_replace(',', '.', (string) $valor), 1);
        if ($m < 0) {
            return 0.0;
        }
        if ($m > 40) {
            return 40.0;
        }

        return $m;
    }

    /**
     * @param array<string,mixed> $estrutura
     * @return array{0:int,1:int}
     */
    private function medidasPaginaMm(array $estrutura): array
    {
        $page = is_array($estrutura['page'] ?? null) ? $estrutura['page'] : [];
        $a5 = strtoupper((string) ($page['size'] ?? 'A4')) === 'A5';
        $paisagem = strtolower((string) ($page['orientation'] ?? 'portrait')) === 'landscape';
        $largura = $a5 ? ($paisagem ? 210 : 148) : ($paisagem ? 297 : 210);
        $altura = $a5 ? ($paisagem ? 148 : 210) : ($paisagem ? 210 : 297);

        return [$largura, $altura];
    }

    private function fundoImagemValido(string $fundo): bool
    {
        return preg_match('#^data:image/(png|jpeg|jpg|gif|webp);base64,[A-Za-z0-9+/=]+$#i', $fundo) === 1
            && strlen($fundo) <= 1500000;
    }

    /**
     * @param array<string,mixed> $page
     * @return array<string,mixed>
     */
    private function sanitizarPagina(array $page): array
    {
        $fundo = (string) ($page['fundo'] ?? '');
        $fundoOk = $this->fundoImagemValido($fundo);
        if (!$fundoOk) {
            unset($page['fundo']);
            $page['imprimirFundo'] = false;
        } else {
            $page['imprimirFundo'] = !empty($page['imprimirFundo']);
        }
        $page['rodapeNoFim'] = !empty($page['rodapeNoFim']);
        $page['ocultarCabecalho'] = !empty($page['ocultarCabecalho']);
        $page['ocultarRodape'] = !empty($page['ocultarRodape']);

        return $page;
    }

    /**
     * @param array<string,mixed>|null $estrutura
     */
    private function htmlFundoImpresso(?array $estrutura): string
    {
        if ($estrutura === null || empty($estrutura['page']['imprimirFundo'])) {
            return '';
        }
        $fundo = (string) ($estrutura['page']['fundo'] ?? '');
        if (!$this->fundoImagemValido($fundo)) {
            return '';
        }
        [$largura, $altura] = $this->medidasPaginaMm($estrutura);
        $src = htmlspecialchars($fundo, ENT_QUOTES, 'UTF-8');

        return '<img class="folha-fundo" alt="" src="' . $src . '" style="width:' . $largura . 'mm;height:' . $altura . 'mm;">';
    }

    private function cssBanners(array $modelo): string
    {
        [$cabMax, $rodMax] = $this->alturasFaixa($modelo);

        return <<<CSS
  .banner-cab { width: 100%; margin: 0 0 8px 0; padding: 0; text-align: center; }
  .banner-cab img { display: inline-block; height: {$cabMax}; width: auto; max-width: 100%; }
  .banner-rod { width: 100%; margin: 12px 0 0 0; padding: 0; text-align: center; }
  .banner-rod img { display: inline-block; height: {$rodMax}; width: auto; max-width: 100%; }
CSS;
    }

    /** @return array{0:string,1:string} */
    private function alturasFaixa(array $modelo): array
    {
        $a5 = $this->normalizarFormatoPapel((string) ($modelo['formato_papel'] ?? 'a4')) === 'a5';
        $paisagem = (($modelo['orientacao'] ?? 'retrato') === 'paisagem');
        if ($a5) {
            return $paisagem ? ['22mm', '15mm'] : ['29mm', '20mm'];
        }
        return $paisagem ? ['32mm', '22mm'] : ['42mm', '28mm'];
    }

    private function cssDeclaracao(array $modelo = []): string
    {
        $margem = $this->margemMm($modelo);
        $lh = number_format($this->espacamentoLinha($modelo), 2, '.', '');
        return <<<CSS
  @page { margin: {$margem}mm; }
  * { box-sizing: border-box; }
  body { font-family: 'DejaVu Sans', Arial, sans-serif; color: #1f2937; font-size: 11pt; margin: 0; line-height: {$lh}; }
  .header { display: table; width: 100%; border-bottom: 2px solid #064e3b; padding-bottom: 10px; margin-bottom: 6px; }
  .header .logo-cell { display: table-cell; width: 90px; vertical-align: middle; }
  .header .title-cell { display: table-cell; vertical-align: middle; padding-left: 12px; }
  .header img { max-height: 64px; max-width: 84px; }
  .header .escola { font-size: 13pt; font-weight: bold; color: #064e3b; margin: 0 0 2px 0; }
  .header .meta { font-size: 8.5pt; color: #4b5563; margin: 1px 0; }
  .doc-num { text-align: right; font-size: 8.5pt; color: #6b7280; margin: 6px 0 18px 0; }
  h1.doc-title { text-align: center; font-size: 15pt; color: #111827; letter-spacing: 1px; text-transform: uppercase; margin: 4px 0 8px 0; }
  table.ident-boletim { width: 100%; border-collapse: collapse; margin: 0 0 10px; }
  table.ident-boletim td { border: 1px solid #d1d5db; padding: 4px 6px; font-size: 8pt; }
  table.ident-boletim td.label { background-color: #9ca3af; color: #111; font-weight: bold; }
  table.quadro-notas { margin: 4px 0 8px; font-size: inherit; border: 1px solid #9ca3af; }
  table.quadro-notas th, table.quadro-notas td { font-size: inherit !important; padding: 4px 5px; }
  table.quadro-notas th { font-weight: bold; text-align: center; text-transform: uppercase; letter-spacing: .02em; color: #374151; }
  table.quadro-notas td.comp, table.quadro-notas th.comp { text-align: left; text-transform: none; letter-spacing: 0; color: #111827; font-weight: 600; }
  table.quadro-notas td.num { text-align: center; }
  table.quadro-notas td.final, table.quadro-notas th.final { font-weight: 600; }
  .corpo { margin: 0 4px; }
  .corpo p { margin: 0 0 0.6em 0; }
  .destaque { font-weight: bold; color: #111827; }
  table.ata { width: 100%; border-collapse: collapse; table-layout: fixed; margin: 4px 0 2px; font-size: 8pt; }
  table.ata th, table.ata td { border: 1px solid #d1d5db; padding: 3px 4px; vertical-align: middle; word-wrap: break-word; }
  table.ata th { background: #f3f4f6; font-size: 7.5pt; text-align: center; font-weight: bold; }
  table.ata td { text-align: center; }
  table.ata td:nth-child(3), table.ata th:nth-child(3) { text-align: left; }
  table.dados { width: 100%; border-collapse: collapse; margin: 8px 0; font-size: inherit; }
  table.dados td { border: 1px solid #d1d5db; padding: 6px 9px; font-size: inherit; }
  table.dados td.label { background: #9ca3af; color: #111; font-weight: bold; width: 38%; }
  table.seed-compacta, table.dados[style*="font-size:8px"], table.dados[style*="font-size:9px"] {
    width: 100% !important; table-layout: fixed; border-collapse: collapse; margin: 2px 0;
    page-break-inside: avoid;
  }
  table.seed-compacta td, table.seed-compacta th,
  table.dados[style*="font-size:8px"] td, table.dados[style*="font-size:8px"] th,
  table.dados[style*="font-size:9px"] td, table.dados[style*="font-size:9px"] th {
    padding: 0 1px !important; font-size: 6pt !important; line-height: 1.05;
    word-wrap: break-word; overflow-wrap: anywhere; width: auto; vertical-align: middle;
  }
  table.seed-compacta td.label, table.dados[style*="font-size:9px"] td.label { width: auto; }
  p[style*="font-size:8px"], p[style*="font-size:9px"] { margin: 0 !important; line-height: 1.1; }
  table[style*="margin-top:16px"] { margin-top: 2px !important; }
  table[style*="margin-top:16px"] td { padding: 0 2px !important; font-size: 7pt !important; border: none !important; line-height: 1.1; }
  table.ident-boletim td.label { width: 12%; }
  .fecho { margin-top: 36px; text-align: right; font-size: 11pt; }
  .assinaturas { margin-top: 60px; width: 100%; display: table; }
  .assinaturas .sig { display: table-cell; width: 50%; text-align: center; vertical-align: bottom; padding: 0 16px; }
  .assinaturas .line { border-top: 1px solid #374151; margin: 0 auto 4px auto; width: 80%; padding-top: 4px; }
  .assinaturas .nome { font-size: 10pt; font-weight: bold; }
  .assinaturas .cargo { font-size: 9pt; color: #4b5563; }
  .footer { margin-top: 40px; text-align: center; font-size: 7.5pt; color: #9ca3af; }
  .page-break { page-break-after: always; break-after: page; }
CSS;
    }
}

if (!class_exists('ModeloDocumentoService', false) && class_exists(__NAMESPACE__ . '\\ModeloDocumentoService', false)) {
    class_alias(__NAMESPACE__ . '\\ModeloDocumentoService', 'ModeloDocumentoService');
}
