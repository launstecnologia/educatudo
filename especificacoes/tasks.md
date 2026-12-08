# Tasks — backlog atual

## Em andamento

- [x] **Mapa de infraestrutura em tempo real** — `/master/infraestrutura` (menu Infraestrutura): Cloudflare → VM OCI (Nginx, PHP-FPM, Redis, crons, fila de IA, presença) → MySQL gerenciado OCI e S3, com cards, arestas animadas por volume, bloqueios da Cloudflare por categoria, alertas e detalhe por peça. SSE de 2 s com fallback em consulta; coleta sob demanda com cache e trava no Redis. Coletores em `Painel/Master/Services/Infraestrutura/`. Status interno `docker/nginx/status-interno.conf` (porta 8088 sem publicar) + `pm.status_path`. Guia: `backend/docs/MAPA_INFRAESTRUTURA.md`. **Pendente operacional:** subir os composes com o novo volume do Nginx e recarregar o PHP-FPM, criar o token Cloudflare (Analytics:Read) e dar `read metrics` à chave OCI do EducaMail. — 2026-12-08

- [x] **Integrações bancárias — beneficiário vem da unidade** — sem cadastro novo de beneficiário/PJ. `bancario_contas.unidade_id` e `cnab_carteiras.unidade_id` (FK para `unidades`), `tipo_conta` e `finalidade` na conta. Resolvedor compartilhado `Dominio/Escola/Services/BeneficiarioUnidadeService` (API e CNAB), snapshot do beneficiário no título, bloqueio de cobrança para outra PJ, ação "Vincular à unidade" para contas antigas (sugere pelo CNPJ). Central com filtro por unidade, cards por banco com contagem e contas agrupadas por unidade. Migration `2026_12_06_bancario_contas_unidade.sql` (+ rollback). **Pendente operacional:** rodar a migration pelo Master e vincular as contas/carteiras antigas. — 2026-12-06
- [x] **CNAB BB (Remessa e Retorno)** — módulo `app/Modulos/cnab/bb` (CNAB 240 BB). F0–F8 no código: carteiras, títulos↔parcelas, gerador/parser, remessas imutáveis, retornos+conciliação idempotente, inconsistências, boleto PDF pós-registro, homologação com checklist/evidências. Migrations `2026_12_05_cnab_bb_carteiras.sql` + `2026_12_05_cnab_bb_operacao.sql`. **Pendente operacional (F9):** rodar migrations, validar no Validador BB, registrar hash dos manuais oficiais, piloto autorizado. Fora do MVP: CNAB 400, outros bancos, PIX híbrido, transmissão automática. — 2026-12-05

- [x] **Montagem livre da Inicial (aluno)** — widgets unitários (cards, agenda, jornadas, mural, etc.), builder visual com prévia e drag-and-drop em `/admin/dev/aparencia/dashboard/aluno`, permissão de perfil `montagem_dashboard_aluno`, menu/H1 renomeados para Inicial. Persistência em `config_layout` (`dashboard_montagem_aluno`), compatível com chaves legadas `numeros`/`acoes`. — 2026-12-05
- [x] **Montagem livre do menu do aluno** — árvore com dropdowns, renomear, DnD e prévia em `/admin/dev/aparencia/menu`, permissão `montagem_menu_aluno`, persistência `menu_montagem_aluno`; render via `MontagemMenuAlunoService` no sidebar. — 2026-12-05
- [x] **Importador Mini Cursos v1** — catálogo MASTER (`minicursos_pacotes*`), ZIP/JSON `educatudo.course`, prévia, rascunho, publicação explícita, liberação escola+perfil com snapshot tenant, Markdown sanitizado, tarefas, quizzes/prova, 4 componentes locais, certificado + validação pública. Migrations `2026_12_05_minicursos_importador(_master).sql`. Ops: `backend/docs/MINICURSOS_IMPORTADOR_OPERACAO.md`. Fixture: `tests/fixtures/minicursos/Informatica_Basica_importacao.zip`. Parser homologado offline (`php backend/scripts/test_minicurso_pacote_fixture.php`). **Não publica automaticamente.** Pendente: rodar migrations no Master/tenants e homologação E2E no ambiente real. — 2026-12-05
- [x] **Educa Virtual PC (schema 1.1)** — componente `virtual_pc` no Mini Cursos (reducer PHP + UI desktop sem iframe), tipo admin `computador_virtual`, sessões `minicursos_virtual_pc_sessoes`, endpoints evento/estado/reiniciar, fixture `Informatica_Basica_Virtual_PC.zip` (13 missões). Migration `2026_12_05_minicursos_virtual_pc.sql`. Teste: `php backend/scripts/test_minicurso_virtual_pc.php`. — 2026-12-05

- [ ] **EducaShop 2.0 MVP** — módulo `educashop` (flag off): produtos, estoque com reserva, carrinho, checkout PIX Asaas, pedidos + `finance_charges`. TudiCoins separados na carteira. Spec: `especificacoes/educashop-2.0/`. Migration `2026_12_02_educashop_mvp.sql` (rodar no Master). Pendente: views secretaria menu, testes E2E, ativação piloto. — 2026-12-02

- [x] **Esteira de Matrícula** — CRM/pré-matrícula contínuo no módulo `matricula`: visita → termo OTP interno → reserva → ficha/docs família → análise → contrato OTP → efetivação (aluno + `matricula`). Kanban React em `/admin/matricula/esteira`. ZapSign só no fluxo legado/futuro. Spec: `especificacoes/esteira-matricula.md`. Migration `2026_12_01_matricula_esteira.sql` (rodar no Master). — 2026-12-01

## Backlog

- [ ] **Educa Site** — módulo `educa-site` implementado (editor, mídia, modelos, publicação em `/institucional`). Migration `2026_11_30_educa_site.sql` ainda não foi executada. O módulo nasce desligado. Domínio próprio e DNS ficam de fora. — 2026-11-30

- [x] Módulo Biblioteca: acervo, exemplares, leitores, empréstimos, devoluções, renovações, reservas, pendências, inventário, relatórios e configurações. Migration `2026_11_23_biblioteca.sql` (não executada daqui). — 2026-11-23
- [ ] Rodar a migration de tenant `2026_11_23_biblioteca.sql` no Master antes de usar a biblioteca em cada escola.

- [x] Segundo fator por e-mail no login do painel master. A sessão só abre depois do código. Migration `2026_11_19_usuarios_master_codigos_acesso_master.sql`. — 2026-11-19
- [ ] Rodar a migration master `2026_11_19_usuarios_master_codigos_acesso_master.sql` antes de publicar o login novo. Sem ela, a senha correta não entra no painel.

- [x] Assistente admin (Tudinha): ações de escrita com botão Confirmar — `propor_criar_ocorrencia` (multi-aluno + push pais), `propor_entrada_saida` (portaria) e `propor_chamada_aula` (diário). Migration `2026_11_12_assistente_propostas`. — 2026-11-12

- [ ] **EducaSync** — motor híbrido de horários (OR-Tools + IA). Feito: módulo + migration + solver + gerar/publicar + importar Matriz + disponibilidade + assistente + preferências soft (`evitar_disciplina_slot`, `concentrar_disciplina`) + reotimização parcial com locks. Pendente: Playwright E2E, cenários reais anonimizados. Decisão em `design.md` (2026-11-12). — 2026-11-12

- [x] Editor de documentos: abrir o HTML do próprio boletim com cabeçalhos pesquisáveis e notas dinâmicas, além de ajustar a espessura e a cor da grade e das divisórias no modelo. — 2026-11-11

- [x] Editor de documentos: ajustar a largura da foto do aluno na folha e no PDF, alinhar as linhas selecionadas e exibir a logo cadastrada no rascunho do assistente. Validado no Chromium e no Dompdf. — 2026-11-11

- [x] Editor de documentos: abrir as ações Editar em HTML e Expor tabela completa no mesmo painel lateral, com busca literal, contador e navegação entre ocorrências. Validado no Chromium.

- [x] Chat de documentos: perguntar pelos dados do passeio, montar autorização com campos da emissão e mostrar o rascunho ao lado da conversa. Fluxo guiado local para escolas sem TudiCoins. Validado com 3 testes no Chromium, 8 testes PHP e revisão de código.

- [x] Assistente no editor de documentos: reunir Chat e Reproduzir de imagem, responder sobre as variáveis e gerar HTML editável para revisão. Ação `modelo_documento_assistente` configurável nas tabelas de custo do Master. Validado com 8 testes PHP, 2 testes Chromium com IA simulada e revisão PHP. — 2026-11-11

- [x] Layout de documentos: ajustar HTML à largura útil da folha no editor e na impressão e permitir ocultar cabeçalho e rodapé pelas propriedades da página. Validado no navegador, PDF A5 e 5 testes PHP. — 2026-11-11

- [x] Reproduzir de imagem no editor: gerar HTML fiel à referência de qualquer documento, preservar mesclas, proporções e orientação e revisar HTML e prévia antes da inserção. Validado com o HTML de referência, 4 testes PHP e 1 teste de navegador com retorno de IA simulado. — 2026-11-11

- [ ] Editor de documentos: organizar campos por Cadastro (aluno, responsáveis, escola, turma, série, curso e matrícula), Acadêmico e Documento; incluir foto do aluno; autorização como campos da emissão; notas/eventos e resultado final do boletim. Plano: catálogo e menu → valores reais e emissão → testes e revisão PHP. — 2026-11-10

- [x] Secretaria/Documentos: excluir modelos oficiais do catálogo, incluindo códigos personalizados vinculados a boletim, histórico, ficha, ata ou relatório final; impedir emissão direta nesse painel. 17 testes PHP (18 asserções), lint e code-reviewer aprovados. — 2026-11-10

- [x] Documentos: preservar na declaração emitida o motor PDF, margens e espaçamento da prévia; corrigir logo ausente no ZIP por falta do contexto de mídia do tenant no cron. 3 testes PHP (11 asserções), lint e code-reviewer aprovados; conferência em produção após deploy. — 2026-11-10

- [x] Boletim: expor HTML completo com campos de notas dinâmicos para o TI; unificar modelo vinculado ao curso/série na impressão do aluno, permitir escolher modelo de Documentos no relatório e preservá-lo nos PDFs do ZIP. Validado com 22 testes Playwright, 10 testes PHP (28 asserções), lint e code-reviewer; preserva ano da ficha e notas de cada aluno. — 2026-11-10

- [x] HTML do boletim: botão Expandir editor, janela ampla com indentação automática de HTML/CSS, Indentar código, Aplicar e Cancelar; preserva variáveis e fragmentos inline. 18 testes de uso do editor aprovados e PHP lint. — 2026-11-10

- [x] Editor de documentos: painel Inserir com busca, grupos e orientações; resultado da impressão exibe o PDF real validado dentro do editor; criação guiada de tabelas com linhas/colunas/cabeçalho, edição na folha, ações nomeadas e zoom que ajusta à tela. 12 testes Playwright de uso, persistência, compatibilidade com HTML misto e erros de prévia; PHP lint e code-reviewer aprovados. — 2026-11-10

- [x] Corrigir renderização do modelo de documento Boletim: coluna de disciplinas legível, fontes pequenas/fracionárias configuráveis sem redução forçada, ajuste independente de zoom e prévia A4 paisagem. PHPUnit (8 assertions), Playwright com 24 disciplinas/31 colunas de resultado e PDFs Chrome/Dompdf em 1 página. Modelo 21 ausente no banco local; conferência exata do modelo da escola pendente. — 2026-11-10

- [x] Separar Demonstrativo de notas (quadro ao vivo, sem gerar snapshot) e Boletim oficial (Concluir e aplicar salva + calcula): gate em `salvarRegra`, CTAs do assistente, portal aluno/pais prioriza ao vivo na aba Notas e boletim na aba Boletim. — 2026-11-10

- [x] Relatório completo em `/admin/relatorios/completo`: a escola marca os bancos (cadastro, ficha, responsáveis, matrícula, documentos, chamada, notas, resultado final, frequência, faltas, ocorrências, redações, provas e exercícios) e baixa Excel ou PDF. Sem senha. Limite de 1.500 alunos por arquivo. — 2026-11-04

- [x] Calendário único no admin: o cadastro fica no Calendário Letivo, com a opção Avisar a família (hora, prioridade e público). O aviso no app acompanha edição, desmarcação e exclusão. A tela de Comunicação lista os avisos já enviados. Migration `2026_10_31_calendario_aviso_familia.sql`. — 2026-10-31
- [ ] Rodar a migration `2026_10_31_calendario_aviso_familia.sql` (via painel Master ou `run_migrations.php`) em cada escola — cria `calendario_letivo_eventos.evento_escolar_id` e os tipos Reunião, Passeio e Apresentação. Sem ela o aviso à família não acompanha a edição.

- [x] Guia público — Demonstrativo de Notas detalhado em sete partes: regra, períodos, eventos/subeventos, agrupamentos, colunas/fórmulas, simulação e salvar/gerar. Seis prints do usuário íntegros; PHP lint, code-reviewer, carregamento/ampliação e navegação validados. Boletim e Relatórios preservados. — 2026-10-29
- [x] Guia público: cópia integral do guia GitHub Pages indicado, exceto Como a escola avalia; Estrutura, Pessoas e turmas, apresentação, ficha, rotina, transferência e fechamento/histórico, com 56 imagens locais. Comparação dos 16 textos no navegador, checksums, navegação, painéis expansíveis, ampliação dos prints, PHP lint e code-reviewer aprovados. — 2026-10-29
- [x] Guia público de implantação — Demonstrativo focado em Modelos e vínculo com regra; Boletim com montagem por trimestre, média final e revisão; Relatório completo com filtros e exportações. Capturas reais dos controles, sem identificadores de alunos. — 2026-10-29
- [x] Guia público de implantação — Eventos Avaliativos: revisão do fluxo real Identidade → Estrutura → Revisão, 19 capturas por ação sem identificadores de alunos, instruções de notas, importação, online e recuperação; validação PHP, revisão de código e navegação no navegador. — 2026-10-29

- [x] Calendário letivo: vários calendários no mesmo ano, cada um para um curso (Fundamental, Ensino Médio) ou para séries. O existente permanece como Geral (toda a escola). Migration `2026_10_01_calendario_letivo_varios.sql`. — 2026-10-01


> Uma tarefa por linha. Claude trabalha de cima para baixo; mova para "Feito" ao concluir.
> Tarefas grandes: quebre em subtarefas antes de começar (Plan Mode).

- [x] Master: clonar escola (tenant) a partir do dropdown de ações — drawer com nome + credenciais do banco destino; fila `fila_jobs_master` + cron `process_master_jobs.php` para copiar cadastro, layout, limites, créditos e dump/restore do banco sem travar o PHP-FPM. Migration `2026_09_16_fila_jobs_master.sql`. Fora: cópia de objetos S3. — 2026-09-16

- [x] Quadro de Notas — wizard Identificação → Colunas → Blocos de disciplinas (opcional) → Revisão; ritmo e geração de provas na tela seguinte; sem “porta de entrada” simples/blocos. — 2026-09-12
- [x] Painel de notas — colunas lançamento/calculada, tipo de nota, fórmula, `vai_para_boletim`; auto-preenchimento a partir de provas/trabalhos; blocos A/B como tabelas; matérias-filhas nas linhas. Aluno `/notas`, pais e ficha admin. Migration `2026_09_12_quadros_colunas_papel.sql`. — 2026-09-12

- [ ] Onda Acadêmico/Fechamento A — alinhar vocabulário e navegação sem alterar rotas: renomear rótulos da interface (`Regras de Aprovação`, `Quadro de Notas`, `Tipos de Nota`, `Modelo de Boletim`, `Agrupamento de Disciplinas`, `Avaliações`, `Lançamento de Notas`), reorganizar sidebars admin/secretaria por ciclo de vida, gerar inventário antes/depois do menu e ajustar testes que dependem de texto. Parcial 2026-09-09: rótulos principais, seção `Fechamento`, preview do Quadro de Notas e gates leves de Modelo/Quadro/Regra aplicados; diagnóstico em `specs/progresso-modulo-academico-fechamento-2026-09-09.md`. Análise base: `specs/analise-modulo-academico-fechamento-2026-09-09.md`.

- [x] Onda Acadêmico/Fechamento A — auditoria de visibilidade da navbar: mapa item × FeatureGate × AdminPermissionMatrix × AdminSecretariaAccess em `/admin/diagnostico-menu`; log em DEBUG. Secretaria: permissões default e prefixos de boletim/quadro/fechamento. — 2026-09-09

- [ ] Onda Acadêmico/Fechamento A — Modelo de Boletim: ao selecionar Quadro de Notas, exibir prévia das colunas geradas usando `/admin/grupos-regras-notas/{id}/dados`; remover/condicionar banner de debug do assistente se confirmado visualmente.

- [x] Onda Fechamento B — máquina de estados canônica por turma × período (`ABERTO`, `EM_FECHAMENTO`, `EM_RECUPERACAO`, `HOMOLOGADO`, `RETIFICADO`). `resultado_academico` permanece detalhe por aluno/disciplina. Homologado não reabre: retificação versionada com justificativa. Migration `2026_09_09_fechamento_periodo.sql`. — 2026-09-09

- [x] Onda Fechamento B — "ver a conta" no painel `/admin/fechamento/turma/{id}` (regra, frequência, recuperação, exceções, conselho). Resultados Finais aponta retificação para o painel. Bloqueios pós-homologação em boletim oficial, notas lançadas e diário. — 2026-09-09

- [x] Onda Fechamento B — telas `/admin/fechamento`, `/admin/homologacoes`, `/admin/documentos-periodo` (reusa atas/fichas/boletins de Resultados Finais + histórico de emissões). Diagnóstico `/admin/diagnostico-menu`. — 2026-09-09

- [ ] Rodar a migration `2026_09_09_fechamento_periodo.sql` (via painel Master ou `run_migrations.php`) em cada escola — cria `fechamento_periodo` / histórico e a coluna `resultado_academico.fechamento_periodo_id`. Sem ela o painel lista turmas, mas o estado canônico não persiste.

- [ ] Rodar a migration `2026_09_12_quadros_colunas_papel.sql` (via painel Master ou `run_migrations.php`) em cada escola — colunas `papel`/`tipo_nota_id`/`formula_json`/`vai_para_boletim` no quadro. Sem ela o painel trata todas as colunas como lançamento e a nota final calculada não persiste.

- [x] Onda Quadro de Notas C — limpeza estrutural: `chave_quadro` permanece (assistente usa); `tipo_avaliacao_id` do bloco do quadro grava NULL. Rename físico `grupos_regras_notas*` → `quadros_notas*` com views (`2026_09_10_quadros_notas.sql`). Escala, critério (`ultima|media|soma`), coluna consolidada e modo `simples|blocos`. Alias `/admin/quadros-notas`. — 2026-09-10

- [x] Onda Quadro de Notas D — destinos extras na avaliação (`extras_json.destinos`); Simular boletim em 1º nível (Modelo, Fechamento e drawer da avaliação); gerador anual `/admin/boletins/{id}/gerar-avaliacoes` (calendário tipo `avaliacao` ou 4 bimestres); trilha `/admin/implantar-academico`. — 2026-09-10

- [x] Implantar acadêmico — Parte 1 (14 passos): textos alinhados ao produto, Salas antes de Turmas, progresso por matrícula ativa do ano, UI em 3 mundos com próximo passo, Secretaria abre Calendário pela trilha. Fora: Rotina e Fechamento. — 2026-09-17
- [ ] Implantar acadêmico — Parte 2: trilha de Rotina (evento de prova em 5 passos, lançamento, diário, frequência, ocorrências) na mesma página, depois dos 14 passos.
- [ ] Implantar acadêmico — Parte 3: trilha de Fechamento (conferir → fechar → conselho → homologar → emitir → vida escolar).

- [x] Admin: gestão dos avatares do aluno em Sistema → Avatares dos Alunos, com upload múltiplo 500x500px, exclusão individual/geral e limpeza das seleções dos alunos quando a imagem é removida. Sem migration; usa o catálogo já consumido pela tela `/avatar`. — 2026-09-03

- [x] Integração créditos Tudinha 2.0: contrato passa a receber consumo genérico do app externo (`app=tudinha2`, `action=tudinha`) e custo decimal declarado no payload, sem detalhar recurso usado dentro da Tudinha. Mapeado para `app_externo_tudinha2`; `/consume` continua idempotente por `referencia_id`. — 2026-09-04

- [ ] Rodar as migrations `2026_09_03_expo_colag_pedidos_materiais.sql` e `2026_09_03_expo_colag_mensagens.sql` (via painel Master ou `run_migrations.php`) no tenant COLAG — pedidos de material do aluno e conversa do grupo na Expo Colag. Sem elas o pedido e o chat não persistem.

- [ ] Rodar a migration `2026_09_01_calendario_letivo_tipos.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy — cria `calendario_letivo_tipos` e libera `calendario_letivo_eventos.tipo` de ENUM para VARCHAR. Sem ela o botão "Novo tipo" no Calendário Letivo não aparece.

- [ ] Rodar no Master as migrations `2026_09_02_boletim_finalidade.sql`, `2026_09_02_agrupamentos_componentes.sql`, `2026_09_02_materias_pai_id.sql`, `2026_09_02_regras_academicas_agrupamento.sql`, `2026_09_02_boletins.sql` e `2026_09_02_boletins_regra_academica.sql` em cada escola — finalidade oficial/complementar, cadastro de agrupamento, `materias.pai_id`, `regras_academicas.agrupamento_id`, cadastro de boletins (`boletins` + `boletim_regras.boletim_id`) e vínculo `boletins.regra_academica_id` (mínima da regra acadêmica). Sem elas o fluxo Linguagens e os dois ambientes (Boletins vs Eventos de Notas) não persistem.

- [ ] Rodar a migration `2026_08_25_vida_escolar.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy — cria fichas oficiais de boletim (`boletim_fichas*`), escolarização (`escolarizacao_*`) e importação da vida escolar. Sem ela a tela avisa e a matrícula não cria ficha.

- [ ] Rodar a migration `2026_08_23_censo_escolar.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy — cria `censo_edicoes` e tabelas de complemento/validação/exportação. Sem ela a tela avisa e o módulo não opera. O TXT oficial permanece bloqueado até o leiaute INEP da edição ser importado em `Config/Layouts/{ano}/`.

- [ ] Rodar a migration `2026_08_22_secretaria_layout_documentos.sql` (via painel Master ou `run_migrations.php`) em todas as escolas — cria `secretaria_declaracoes_layouts` (papel timbrado) e semeia declarações/autorizações em `secretaria_modelos_documentos`. Sem ela o hub de Layout de documentos avisa e as declarações continuam no HTML PHP legado.
- [ ] Rodar a migration `2026_08_22_resultados_finais.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy — cria `resultado_academico` / itens / histórico de versões / situações especiais / layouts / config de fechamento / emissões e semeia modelos `resultado_*` em `secretaria_modelos_documentos` (se a tabela existir). Sem ela a tela de Resultados Finais avisa e o fechamento não persiste (o Model tem `ensureSchema()` defensivo só da tabela principal).
- [ ] Regras Acadêmicas (aprovação/recuperação/frequência): motor `ResultadoAcademicoService` + cadastro versionado `regras_academicas` (admin). Boletim e histórico escolar consomem o resultado central; sem regra cadastrada, fallback na mínima do evento de boletim (comportamento atual). Fora desta entrega: Conselho de Classe, simulação de impacto, períodos além de bimestre no restante do sistema. Migration `2026_08_22_regras_academicas.sql`.
- [ ] Rodar a migration `2026_08_22_conselho_classe.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy — cria `conselho_sessoes` / `conselho_deliberacoes` / `conselho_encaminhamentos` / `conselho_atas` / `conselho_participantes` / `conselho_observacoes`. Sem ela a tela avisa e o módulo não opera (schema só via migration).
- [ ] Rodar a migration `2026_08_22_gestao_presenca.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy — cria `presenca_*` e colunas `origem` em `diario_frequencias`/`faltas_eventos`. Sem ela a Gestão de Presença avisa na tela e o webhook de catraca não grava. Agendar cron `backend/cron/presenca_corte.php` (a cada 15 min no horário escolar) para marcar falta quando não houve entrada e recalcular o consolidado do boletim.
- [ ] Rodar a migration `2026_08_21_provas_log_eventos.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy do código atualizado — sem ela o "Log de Provas" fica mudo pra cada escola até rodar (o Master trata `Throwable` por escola e não quebra a listagem agregada, mas nenhum evento é gravado ali até a tabela existir)
- [ ] Rodar a migration `2026_08_19_diario_fechamento.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy do código atualizado — cria `diario_fechamentos` (o Model tem `CREATE TABLE IF NOT EXISTS` defensivo, então o fechamento por bimestre se auto-cria; mas a ampliação do ENUM `diario_frequencias.situacao` com `saida_antecipada` só é aplicada pela migration, não pelo `ensureSchema()`)
- [ ] Rodar a migration `2026_08_18_matriz_curricular.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy do código atualizado — sem ela o módulo Matriz Curricular quebra (tabelas `matrizes_curriculares`/`matrizes_curriculares_componentes` e coluna `turmas.matriz_curricular_id` não existem ainda)
- [ ] Rodar a migration `2026_08_19_turmas_sala_turno.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy do código atualizado — sem ela o cadastro de Salas/Ambientes e os campos novos de Turma (turno, sala padrão, observações) quebram (`school_locations.capacidade`, `turmas.turno`/`sala_padrao_id`/`observacoes` não existem ainda)
- [x] ~~Bug de processo em `2026_08_18_componentes_curriculares_campos.sql`~~ — corrigido: `campos.sql` voltado ao conteúdo original (o que já rodou no Colag), colunas de etapa + ampliação dos ENUMs de área/tipo movidas para `2026_08_18_componentes_curriculares_etapas.sql` (+ rollback), arquivo novo que o painel Master oferece como pendente em qualquer escola — 2026-08-18
- [ ] Rodar as migrations `2026_08_18_componentes_curriculares_campos.sql` → `2026_08_18_componentes_curriculares_etapas.sql` → `2026_08_18_componentes_curriculares_seed_catalogo.sql` (nessa ordem — via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy do código atualizado — as duas primeiras criam os campos do módulo; a terceira semeia os 32 componentes padrão (BNCC/Novo Ensino Médio), com id normal (auto_increment da própria escola, sem faixa reservada — decisão final após testar e descartar IDs negativos e faixa positiva alta, ver comentário no topo do arquivo de seed)
- [ ] Rodar a migration `2026_07_08_educainclui_pt.sql` (via painel Master ou `run_migrations.php`) em todas as escolas antes/junto do deploy do código atualizado — sem isso o módulo EducaInclui quebra (código já aponta pros nomes novos de tabela/coluna)
- [ ] Rodar migrations TudiCoins: `2026_07_09_tudicoins_carteira_escola.sql` (tenant) + `2026_07_09_tudicoins_educainclui_itens_master.sql` (master) + `2026_07_09_tudicoins_compras_escola.sql` (tenant)
- [ ] Agendar cron `backend/cron/tudicoins_recarga_mensal.php` (dia 1 do mês) para recarga B2B automática

- [ ] Editor visual de modelos de documentos (tela cheia, JSON `estrutura_json`, renderer único para PDF). Migration `2026_08_22_modelos_documentos_estrutura.sql` — rodar no Master em cada escola.

- [ ] Sala por aula na Grade Horária: coluna `sala_id` em `grade_horaria` com fallback pra Sala Padrão da turma, pra sobrescrever a sala numa aula específica (ex.: Educação Física na Quadra) — fora de escopo da entrega de Sala Padrão da Turma (2026-08-19), decisão registrada com o usuário.
- [ ] Versionamento da Matriz Curricular (matriz imutável após vínculo com turma, nova versão por ano) — depois que Matriz Curricular MVP e histórico escolar/boletim já estiverem consumindo a matriz de verdade.
- [ ] Migrar `turmas.serie`/`alunos.serie` (texto livre legado) para uso consistente de `serie_id`/`curso_novo_id` em todos os módulos que hoje comparam por string (Jornadas, Exercícios, Blocos de Prova, Histórico Escolar, Plano de Aula — ~30 arquivos) — dívida técnica maior, fazer ao tocar em cada módulo, nunca em lote (mesmo espírito do rename PT/EN em `.claude/docs/nomenclatura.md`).
- [ ] Expo Colag S5: mapa/escala de stand + área do responsável + galeria com moderação
- [ ] Mover `Noticia.php`, `RedacaoLivreEnvio.php`, `RedacaoLivreCorrecao.php` para subpastas de Models
- [ ] Extrair lógica de Controller para Service nos módulos sem Service (Games, Exercises, Apostilas, Minicursos, EducaHits) — fazer ao tocar no módulo
- [ ] Renomear módulos em inglês para português ao tocar em cada um (Finance, Enrollment, Inventory, Patrimony, School Calendar/Communication, Mobile*, Facial*, `Education/CourseCatalogController` etc.) — inventário completo e conflitos conhecidos em `.claude/docs/nomenclatura.md`. Não fazer como frente dedicada nem em lote.
- [ ] Decidir com o time se `matricula`/`enrollment` e `financeiro_valores_mensais`/`finance_*` devem ser mesclados ou mantidos como sistemas separados com nomes PT claros — pré-requisito antes de renomear qualquer uma dessas tabelas (ver `.claude/docs/nomenclatura.md`)

- [x] Cadastro de Boletins separado dos Eventos de Notas: Acadêmico → Boletins (oficial/extra, matérias/séries); Avaliações → Evento de Notas escolhe “entra em qual boletim?” e, ao gerar, atualiza o documento 1º–4º. Extra não entra na vida escolar. Migration `2026_09_02_boletins.sql`. — 2026-09-02
- [x] Boletim aponta para regra acadêmica (`regra_academica_id`): a mínima/arredondamento saem da regra, não se digitam de novo no cadastro. Evento de Notas herda ao escolher o boletim. Migration `2026_09_02_boletins_regra_academica.sql`. — 2026-09-02
- [x] Evento de Notas não pede de novo mínima/arredondamento/séries/turmas/matérias quando o boletim está escolhido — mostra resumo herdado. — 2026-09-02
- [x] Matriz curricular: componente oficial (pai) na matriz; aulas nos desdobramentos; CH da área = soma dos filhos. Histórico/vida escolar usam a linha oficial. Grade e provas não oferecem o rótulo. Sem migration. — 2026-09-02
- [x] Boletim: `group_line.aplicar_em` (boletim|ambos) para juntar matérias só no boletim, mantendo soltas nas notas; `finalidade` no evento (oficial|complementar) para curso extra fora do histórico/vida escolar. Migration `2026_09_02_boletim_finalidade.sql`. Fora: CRUD reutilizável de agrupamento. — 2026-09-02
- [x] Agrupamento reutilizável + área no catálogo + aprovação da área: módulo `agrupamentos-componentes` (cadastro fonte da verdade), `materias.pai_id` (pai = rótulo, sem nota), regra acadêmica com `agrupamento_id` (mínima vale na média da área). Wizard/editor de boletim escolhem o cadastro e a geração recarrega se o id existir. Migrations `2026_09_02_agrupamentos_componentes.sql`, `2026_09_02_materias_pai_id.sql`, `2026_09_02_regras_academicas_agrupamento.sql`. Fora: árvore >1 nível, pai com nota, API de pais complementar, reutilizar em `grupos-regras-notas`. — 2026-09-02
- [x] Expo Colag wizard: capa em `public/uploads` (Nginx bloqueava `/storage/uploads`), chips em matérias/professores, autosave no lugar de “Salvar rascunho”, Pré-visualizar/Publicar só na última etapa, Anterior/Próximo à direita — 2026-08-29
- [x] Expo Colag no admin: grupo de menu com nome dinâmico da escola, gate `expo_colag` do Master, listagem/filtros de todos os projetos do tenant e reutilização do wizard/painel do professor com seleção de responsável para admin — 2026-09-03

- [x] Vida escolar (boletim/histórico oficiais): módulo `app/Modulos/vida-escolar/`. Ficha padrão nasce na matrícula (células vazias); média do bimestre alimenta célula `calculada` (não sobrescreve `externa`); importação de transferência com conferência; histórico vivo em `escolarizacao_*`. Permissão `vida_escolar`. Migration `2026_08_25_vida_escolar.sql`. OCR/IA (`vida_escolar_ler_historico`, TudiCoins, job assíncrono) preenche rascunho para a coordenação validar. Checklist da ficha reconhece PDF anexado no prontuário ou na matrícula. Fora: composição 40/60 do bimestre partido. — 2026-08-25

- [x] Censo Escolar: módulo `app/Modulos/censo-escolar/` (Fase 1–2 da spec). Substitui o relatório CSV em Relatórios. Edição + sincronização dos cadastros existentes + complementos + painel de completude + validação estrutural + snapshot/prévia/histórico. TXT só com leiaute oficial. Permissão `censo_escolar`. Migration `2026_08_23_censo_escolar.sql`. `/admin/reports/censo` redireciona. Fora desta entrega: importar o leiaute oficial INEP 2026, arquivo dourado byte a byte e associação automática de códigos do retorno. — 2026-08-23

- [x] Diário de Classe (admin): abas Pendentes / Fechados no acompanhamento; visualização somente leitura do bimestre fechado (`/admin/diario/fechado`) sem reabrir — 2026-08-22

- [x] Dashboard Admin de Gestão Escolar: módulo `app/Modulos/dashboard-gestao/` (namespace `App\Modulos\DashboardGestao`), `/admin/dashboard` vira central de leitura (filtros Ano/Bimestre/Curso/Série/Turma/Turno, widgets assíncronos). Consome Matrícula, Turmas, Professores, FrequencyService, Diário, Eventos de Prova, Calendário, Conselho, Ocorrências e ResultadoAcademico homologado — sem regra nova nem `media < 6`. Link morto `/admin/classes` corrigido para `/admin/turmas`. Sem migration. — 2026-08-22

- [x] Layout de documentos unificado (`/admin/modelos-documentos`): papel timbrado (logo/cabeçalho/rodapé/assinatura), editor com blocos (logo, título, tabelas, assinaturas) e abas para declarações, autorizações, contratos e documentos oficiais. Emissão de declarações passa a usar o HTML cadastrado (fallback nos templates PHP). Migration `2026_08_22_secretaria_layout_documentos.sql` + rollback. Permissão `modelos_documentos`. Fora de escopo: builder drag-and-drop tipo Canva e histórico escolar jurídico (`historico_documentos`). — 2026-08-22

- [x] Resultados finais: camada de homologação imutável sobre o boletim gerado (`/admin/resultados-finais`). Snapshot por aluno×turma×ano×período, reabertura com motivo+versão, situações especiais, ficha individual, ata de resultados finais, boletim oficial, relatórios (PDF/CSV) e layouts escolhidos pela escola em `secretaria_modelos_documentos` (códigos `resultado_*`). Histórico escolar prefere o snapshot homologado. Permissão `resultados_finais`. Migration `2026_08_22_resultados_finais.sql` + rollback. Fora de escopo: substituir o workflow jurídico do histórico (`historico_documentos`) e unificar o módulo legado de faltas. — 2026-08-22

- [x] Conselho de Classe: sessão colegiada por turma/ano/bimestre (`/admin/conselhos` + leitura `/professor/conselhos`). Consome boletim gerado, frequência do diário e ocorrências — não duplica nota/falta; deliberação é append-only. Matriz, ficha do aluno, encaminhamento (opcionalmente vira ocorrência), ata com snapshot + PDF. Migration `2026_08_22_conselho_classe.sql` + rollback. Permissão `conselho_classe`. Fora de escopo: motor de regras acadêmicas (spec 03) e gate obrigatório na publicação do boletim (hook `boletimPodePublicar` pronto, sem config de escola ainda). — 2026-08-22

- [x] Gestão de Presença: módulo `app/Modulos/presenca/` (FeatureGate `geral_presenca`, default on). Catraca (webhook Bearer), secretaria e facial gravam `presenca_eventos` e aplicam a chamada nas aulas da grade (`diario_frequencias`, inclusive `saida_antecipada`/`atraso`/`falta`). O boletim **não** soma +1 no clique — job/cron recalcula `faltas_lancamentos` só em eventos de origem Diário, se a escola ligar a consolidação. Migration `2026_08_22_gestao_presenca.sql` + rollback. Cron `backend/cron/presenca_corte.php`. `migration-checker` PODE RODAR; `code-reviewer` aprovou (avisos de XSS/consolidação/nota/flash corrigidos). Falta rodar a migration em cada escola e agendar o cron (ver "Em andamento") — 2026-08-22


- [x] Log de Provas (Master, somente leitura): nova tela `/master/log-provas` — registra e lista anomalias durante a realização de provas online pelo aluno (erro de sessão/salvar resposta/finalizar, tentativa de burlar o modo seguro/tela cheia via Esc/F11/F5/Ctrl+R/voltar navegador/trocar de aba). Não registra fluxo normal (acessar, responder, avançar, finalizar sem erro). Tabela nova por tenant `provas_log_eventos` (migration `2026_08_21_provas_log_eventos.sql` + rollback, sem FK de propósito — log não pode falhar por referência quebrada), `ProvaLogEvento::registrar()` nunca lança exceção (log não pode derrubar a prova do aluno). Instrumentado em `ExamController` (branch de sessão expirada, catch de `salvarResposta`/`finalizar`, `cancelarBlocoSeguro`) e em `realizar.php` (JS, pontos que antes só mostravam modal sem avisar o servidor: Esc/F11 embed, F5/Ctrl+R, popstate, visibilitychange, falha de rede no finalizar) via `navigator.sendBeacon`. Master agrega ao vivo por escola, mesmo padrão de `MasterTicketsController::coletarTickets` (`DatabaseManager::getConnectionForTenant` por escola, sem duplicar dado no master). `code-reviewer` reprovou na 1ª passada — crítico real: o endpoint `POST /aluno/provas/log-evento` precisa aceitar requisição sem sessão válida (é pra reportar exatamente esse caso), e a versão inicial confiava no `aluno_id` mandado pelo próprio corpo da requisição, permitindo um aluno forjar evento de "tentativa de burlar prova" em nome de outro aluno real. Corrigido: com sessão válida a identidade vem só da sessão (nunca do corpo); sem sessão, só de um token opaco (`random_bytes(16)`, 128 bits) gerado em `realizar()` enquanto a sessão ainda está de pé e guardado no Redis com TTL de 4h (`gerarTokenLogProva`/`resolverTokenLogProva`) — sem token válido o evento é gravado sem identificar aluno/prova, nunca com um id não verificado. De passagem, trocado o regex frouxo do bypass de login por comparação exata de path. 2ª passada aprovada sem ressalvas (avisos não bloqueantes registrados: sem rate limit no endpoint público, validação ainda no Controller em vez de Service, Master consulta todas as escolas sem cache a cada request — mesma dívida já aceita em Tickets). `migration-checker` aprovou de primeira. Falta rodar a migration em cada escola (ver "Em andamento") e verificação manual em navegador — 2026-08-21

- [x] Reestruturação do Diário de Classe (Fase 1) — nova visão agregada por diário lógico (Turma+Componente Curricular+Professor), reaproveitando o módulo `ClassDiary*`/`FrequencyService` já existente (não é módulo novo). Professor ganha `/professor/diarios` (listagem com filtros de Ano Letivo/Turma/Componente/Situação + indicadores) e `/professor/diarios/abrir` (tela com abas Resumo/Aulas/Frequência/Avaliações e Notas/Fechamento) — link novo no menu, que antes estava órfão. `ClassDiary::diarios()`/`aulasDoDiario()`/`resumoDiario()` agregam por (turma_id,materia_id,professor_id) a partir de `grade_horaria`; aba Aulas e Resumo linkam pra tela de chamada já existente (não duplicam registro de aula); aba Notas só consulta `provas_blocos` (não lança nota, linka pro evento real); aba Frequência usa o `FrequencyService` já existente (novo parâmetro opcional `materiaId`, retrocompatível). Nota removida da tela de chamada (professor e admin) — coluna `diario_frequencias.nota` mantida no banco, sem migração de dado. Fechamento por bimestre: nova tabela `diario_fechamentos` (migration `2026_08_19_diario_fechamento.sql` + rollback, também amplia `diario_frequencias.situacao` com `saida_antecipada` — sem uso na UI ainda, só preparação), período do bimestre sempre calculado no servidor (`ClassDiary::periodoDoBimestre`, trimestre do calendário civil — sem integração com Calendário Letivo nesta fase) e a trava de fechamento aplicada dentro de `ClassDiary::salvar()` (ponto único de gravação, cobre professor e admin/coordenação). Admin ganha ação de reabrir diário fechado (`ClassDiaryAdminController::reabrirPeriodo`, nova seção "Diários fechados" em `admin/diario/index.php`) — `/admin/diario` (Acompanhamento) não mudou. Fora de escopo: módulo legado "Só Faltas" (`faltas_*`), Grade Horária ganhar `ano_letivo_id`/Calendário Letivo, Conselho de Classe. `migration-checker` aprovou sem ressalvas; `code-reviewer` reprovou na 1ª passada (fechamento não bloqueava a gravação da chamada — trava só cosmética; validação de pendências confiava em `inicio`/`fim` enviados pelo cliente, contornável) — corrigido movendo a trava pro Model e o cálculo do período do bimestre pro servidor; 2ª passada aprovada. Falta rodar a migration em cada escola (ver "Em andamento") e verificação manual em navegador — 2026-08-19

- [x] Turmas: Sala Padrão + reorganização do formulário. Cadastro novo "Salas / Ambientes" (`/admin/salas`, offcanvas) reaproveitando a tabela `school_locations` (já existia, usada só dentro do Patrimônio) — `Sala`/`SalaService`/`SalaAdminController`, chave de permissão `salas`, item nas duas sidebars e card no hub `/admin/academico`; migration `2026_08_19_turmas_sala_turno.sql` (+rollback) adiciona `school_locations.capacidade` e `turmas.turno`/`sala_padrao_id`/`observacoes` (FK pra `school_locations`). Drawer de Turma reorganizado em 4 seções (Dados Acadêmicos / Identificação / Capacidade / Controle); Ano Letivo virou `<select>` visível (antes travado em `date('Y')` — agora dá pra cadastrar turma pra outro ano letivo, resolvido via `ClassRoom::getAnoById()`/`ClassController::resolverAnoLetivo()`). `Sala::countVinculos()` bloqueia exclusão de sala em uso por turma, Patrimônio ou Almoxarifado (nenhuma dessas tabelas tem FK real pra `school_locations`, só índice — sem essa checagem a exclusão deixaria referência órfã). migration-checker aprovou sem ressalvas; code-reviewer reprovou na 1ª passada (`countVinculos` não cobria `inventory_warehouses.location_id` — corrigido) e de passagem achou um bug de CSRF pré-existente (bypass: faltava `return` após token inválido, request seguia executando a ação mesmo com token errado) em `ClassController::store/update` e `ComponenteCurricularAdminController::store/update/delete` — corrigido nos dois. Fora de escopo: sala por aula na Grade Horária (ver "Próximas") — falta rodar a migration em cada escola (ver "Em andamento") — 2026-08-19
- [x] Matriz Curricular (MVP): novas tabelas `matrizes_curriculares` + `matrizes_curriculares_componentes` (referenciam `curso`/`serie` reais, migration `2026_08_18_matriz_curricular.sql` + rollback), Model/Service/Controller (`MatrizCurricular`, `MatrizCurricularService`, `MatrizCurricularAdminController`), rotas `/admin/matrizes-curriculares`, chave de permissão `matriz_curricular` (grupo Acadêmico), views página própria (index/create/edit, componentes vinculados com carga horária calculada ao vivo em JS), card no hub `/admin/academico` e item nas duas sidebars (padrão e secretaria). Turma ganha campo opcional `matriz_curricular_id` (só no fluxo "nova estrutura" — `curso_novo_id`/`serie_id`), com validação server-side de que a matriz pertence à série da turma e sem perda silenciosa de vínculo quando a matriz vinculada está inativa. `ComponenteCurricularAdminController::countVinculos` atualizado para bloquear exclusão de Componente Curricular em uso por uma matriz. Sem versionamento/trava e sem "Regras Acadêmicas" nesta entrega (registrado em `especificacoes/PRD.md` §9 e `especificacoes/design.md`). migration-checker aprovou sem ressalvas; code-reviewer aprovou (2 avisos de prioridade média corrigidos: validação cruzada matriz↔série e matriz inativa não some mais do form de turma) — falta rodar a migration em cada escola (ver "Em andamento") — 2026-08-18
- [x] Rename do módulo "Matérias" para "Componentes Curriculares" (camada de aplicação — tabela física `materias`/`materia_id` não mudou, decisão registrada abaixo): `Subject`→`ComponenteCurricular` (Model), novo `ComponenteCurricularAdminController` extraído de `SchoolSettingsAdminController`, novo `ComponenteCurricularService`, rotas `/admin/subjects`→`/admin/componentes-curriculares` (+ endpoint `.../{id}/dados`), UI migrada de páginas separadas para offcanvas único (padrão `SchoolUnitsAdminController`/`units/index.php`), sidebars/permission matrix/`academico`/`teachers`/`settings` atualizados. Campos novos em `materias`: codigo, sigla, area_conhecimento (enum, 10 valores), tipo (enum, 7 valores), etapa_infantil/fund_i/fund_ii/medio (enum nao_aplica/obrigatoria/oferta), descricao, cor, ordem, permite_avaliacao/frequencia/plano_aula/diario, ativo — migrations `2026_08_18_componentes_curriculares_campos.sql` (+rollback, já rodou no Colag) e `2026_08_18_componentes_curriculares_etapas.sql` (+rollback, campos/enums adicionados depois, arquivo novo por causa do bug de processo já registrado acima). Seed de 32 componentes padrão (BNCC/Novo Ensino Médio) em `2026_08_18_componentes_curriculares_seed_catalogo.sql` (+rollback) — id normal por escola (auto_increment), sem faixa reservada: testamos e descartamos IDs negativos (colidiam com `expo_colag_projeto_materias.materia_id` UNSIGNED e ~20-30 pontos do código que tratam `materia_id<=0` como sentinela "sem matéria") e faixa positiva alta fixa (900001+, que empurra o AUTO_INCREMENT pra frente permanentemente e nunca mais volta no InnoDB — testado e confirmado). code-reviewer/migration-checker rodaram várias vezes ao longo do processo (guard de exclusão corrigido pra cobrir todas as tabelas com CASCADE em `materia_id`; duplicidade de seed corrigida com guard `NOT EXISTS` por nome) — falta rodar as 3 migrations em cada escola, nessa ordem (ver "Em andamento") — 2026-08-18
- [x] Secretaria: ciclo de matrícula com vagas/fila, campanha de rematrícula, clone de planos, checklist, Censo no funil, virada de turmas, TR com protocolo e portal da família — 2026-08-15

<!-- mover itens concluídos para cá com a data -->
- [x] Notas extra + boletim complementar: finalidade também em eventos Exibir em: Notas; aluno/pais veem “Notas extra”; boletim complementar só puxa essas médias. Extra não entra na vida escolar. Reusa `2026_09_02_boletim_finalidade.sql`. — 2026-09-02
- [x] Boletim: linha única pode valer só no boletim (nas notas as matérias ficam separadas, `group_line.aplicar_em`) e evento de boletim ganha finalidade **oficial** vs **complementar** (cursos extras). Migration `2026_09_02_boletim_finalidade.sql`. Vida escolar e PDF oficial ignoram complementar. — 2026-09-02
- [x] Calendário Letivo: cadastro de tipo personalizado (nome + cor) no drawer de evento, com opção de descontar dos dias letivos. Tipos sistema permanecem fixos. Migration `2026_09_01_calendario_letivo_tipos.sql`. `code-reviewer` e `migration-checker` aprovados — 2026-09-01
- [x] Avaliações/Notas: permitir selecionar turmas por professor dentro do mesmo evento de prova/lançamento, preservando vínculo `professor + matéria + turmas` e exibindo ao professor apenas suas turmas — 2026-08-08
- [x] Expo Colag S1: módulo `app/Modulos/expo-colag/` (manifest, rotas, Models/Service/Controllers/Views), migration `2026_08_05_expo_colag_s1`, FeatureGate + Master `geral_expo_colag` (default off), menus Colag/admin, config da edição + rascunho de projeto — 2026-08-05
- [x] Expo Colag S2: wizard 6 blocos (criar/editar/publicar/preview), migration `2026_08_05_expo_colag_s2` (relações + autorização imagem), painel admin de autorizações — 2026-08-05
- [x] Expo Colag S3: mural com filtros/seções, inscrição com lock FOR UPDATE + lista de espera, conflitos de agenda, aprovar/recusar professor, CTA aluno — 2026-08-05
- [x] Expo Colag S4: painel professor (tarefas/materiais/stand), painel aluno, QR público `/expo-colag/s/{token}`, programação admin/aluno, migration `2026_08_05_expo_colag_s4` — 2026-08-05

- [x] TudiCoins base: docs (`.claude/docs/tudicoins.md`, regra Cursor, `/new-module`), registry com escopo/pagador, gate FeatureGate/Master, rename UI, pool + visibilidade aluno, carteira escola + EducaInclui (laudo/prova), migrations 2026_07_09 — 2026-07-09
- [x] TudiCoins fase 2: compra Asaas da escola (`/admin/tudicoins`), lock FOR UPDATE no débito, cron recarga mensal B2B, gates IA em provas/redação/essays/exercicio-form — 2026-07-09
- [x] Aplicar design system (padrão real do projeto, offcanvas para criar/editar) na tela Admin > Usuários (`app/Views/admin/usuarios/*`, `UsuarioController`) — 2026-07-07
- [x] Aplicar padrão offcanvas em Admin > Professores, Monitores, Perfis de Permissão e Instituição/Unidades — 2026-07-07
- [x] Transformar cadastro de Máscara de Acessibilidade (EducaInclui) em wizard de 5 etapas (`app/Views/admin/accommodations/manage.php`, `AccommodationController`) — code-reviewer aprovado; falta verificação manual em navegador — 2026-07-08
- [x] Sidebar admin: renomear "Versões adaptadas" para "Avaliação Adaptativa" (herda ícone do EducaInclui) e remover item de menu "EducaInclui" (`admin_sidebar.php`) — 2026-07-08
- [x] Detalhe do aluno: botão "EducaInclui / Laudo" abre offcanvas de resumo em vez de navegar (`students/show.php`, `AccommodationController::resumoJson`) — code-reviewer aprovado — 2026-07-08
- [x] Wizard EducaInclui: corrigir redirects de upload/análise/ativação/aprovação que voltavam pra Etapa 1; adicionar loading + sucesso/erro real (polling `AIJobPoller`) na análise de laudo por IA — code-reviewer aprovado — 2026-07-08
- [x] Rename piloto da padronização de nomenclatura (`.claude/docs/nomenclatura.md`): módulo EducaInclui de inglês para português — `AccommodationController`→`EducaIncluiController`, `StudentAccommodation`→`MascaraAluno`, `AccommodationRule`→`RegraMascara`, `AccommodationDocument`→`LaudoAluno`, `AssessmentVersion(Log)`→`VersaoAdaptada(Log)`, `AccommodationService`→`EducaIncluiService`, `AccommodationMaskResolver`→`MascaraResolver`, `AccommodationRuleCatalog`→`CatalogoRegraMascara`, pasta de view `accommodations`→`inclusao`; rotas atualizadas — code-reviewer aprovado — 2026-07-08
- [x] Segunda etapa do rename EducaInclui: tabelas e colunas do banco também para português (`student_accommodations`→`mascaras_alunos`, `accommodation_documents`→`laudos_alunos`, `accommodation_rules`→`regras_mascara`, `assessment_versions`→`versoes_adaptadas`, `assessment_version_logs`→`versoes_adaptadas_logs`, e ~25 colunas — ver `database/migrations/2026_07_08_educainclui_pt.sql`); código (Models/Controller/Services/Views + trechos de `ExamController`/`TeacherExamController`/`AIJobService`) atualizado para os nomes novos; migration validada por `migration-checker` (achou e corrigiu bug real no rollback) e code-reviewer aprovado — falta rodar a migration em cada escola (ver "Em andamento") — 2026-07-08

- [x] Boletim: alinhar jornadas e período entre prévia, geração individual e demonstrativo; escopo vazio não busca outras jornadas e respeita matrícula posterior ao bimestre. Validado com 8 testes PHP (31 asserções); sem alteração dos dados da escola. — 2026-11-03

- [x] Boletim: sincronização individual e em lote prioriza o resultado final vigente do evento bimestral (inclusive zero) sobre cópia anual antiga. Notas parciais, células externas e homologadas preservadas; 6 testes de regressão (15 asserções). — 2026-11-03

- [x] Boletim: preservar a linha-mãe identificada do agrupamento (ex.: Língua Portuguesa) na geração sem notas das filhas. Corrige linha ausente na fonte gravada que deixava nota antiga na ficha mesmo após sincronizar; regressão cobre matriz e registro de persistência. — 2026-11-03

- [x] Boletim: regravação acionada por Sincronizar eventos preserva a mesma matriz do Demonstrativo usada na geração, incluindo Português agrupado. Regressão reproduz gerar → regravar e impede a perda da linha-mãe. — 2026-11-03

- [x] Lançamento de notas da coordenação — baixar em Excel o histórico completo de alterações do evento pelo painel Histórico. — 2026-11-25

- [x] Colag — controlar por ano e perfil a exibição das notas bimestrais e do boletim consolidado nos portais web dos alunos e responsáveis do ensino médio.

### Educa Site — edição visual e assistente
Reunir biblioteca e edição contextual, revisar a visualização por dispositivo e permitir ao admin gerar uma página ou substituir uma seção com revisão da proposta antes de aplicar ao rascunho. Usar a fila de IA do tenant e a carteira de TudiCoins da escola.

- Educa Site: construir cabeçalho com logo próprio e navbar editável, seções com âncoras, formulário de contato por e-mail e importação do subconjunto documentado de modelos JSON Elementor por arquivo ou colagem.

### Homologação acadêmica do Colégio Horizonte — 03/12/2026
- [ ] Executar a [especificação de correção do ciclo acadêmico](correcao_ciclo_academico_horizonte.md), começando pelas notas externas e pela divergência entre boletim e fechamento.

### Editor de documentos • Identidade visual
- Folha limpa, áreas opcionais, altura mínima, seleção por página nas quebras de seção e reaproveitamento da identidade da escola. Preservar modelos legados e validar editor e impressão.

### Escrita contínua na folha
- Editar o corpo simples sem controles de bloco, inserir imagens no cursor e reposicioná-las com o mouse. Manter o modo de blocos para modelos estruturados.

### Reteste do ciclo acadêmico — PAC-10 a PAC-13
- [x] Reconciliar a homologação individual anual com a emissão, renderizar o quadro dos portais sem AJAX administrativo, aplicar vigência na chamada e nos percentuais e impedir gravação desatualizada na grade da coordenação. Validar com testes e navegador no Horizonte, sem alterar a política pedagógica.

### Homologação coletiva Horizonte
- [ ] Aplicar a exigência de frequência da escola ao percentual e às chamadas vencidas, conferir bloqueio e liberação, lançar exames fictícios, testar homologação e retificação com ata e documentos.

### Reteste Horizonte após homologação
- [x] Corrigir fontes da ficha e boletim, notas definitivas da ata, Ciências no histórico e convocação. Validar com casos assimétricos e reemissão.

### Tudinha administrativa
- [x] Integrar instruções por tarefa, atalhos do menu do perfil, histórico e testes de linguagem e navegação.

### Consultas gerenciais da Tudinha
- [x] Integrar resultados homologados, matrículas, docentes e indicadores por escola ou turma ao motor de ferramentas. Validar no Horizonte e por testes automatizados.
- [x] Tudinha — gráficos de gestão, PDF, Excel e perguntas de direção.

### Prova impressa — conferência dos cartões
- [x] Diagramar a prova por bloco, com estilos, modelos, zoom, histórico e posição das alternativas compartilhada com a impressão.
- [x] Mostrar o recorte alinhado de cada resposta, proteger notas contra leituras repetidas e aplicar a escala do evento por aproveitamento no leitor.

- EducaInclui em provas — acesso por bloco, máscara com laudo opcional, comparação para aprovação e impressão individual com cartão e correção correspondentes. Suspensão temporária da cobrança no módulo.

## Biblioteca — 04/12/2026
- Vincular indicadores às consultas filtradas e alternar miniaturas/lista no acervo.
- Armazenar capas por escola no serviço de mídia. Exibir catálogo, reservas, histórico e aviso de atraso do próprio leitor nos portais de aluno e professor.

## Biblioteca — leitura pelo celular e retirada
- Conferir tombo ou código do exemplar reservado antes de emprestar ao leitor da reserva.
- QR administrativo para câmera, cadastro por foto com IA e consulta bibliográfica, leitura de ISBN, etiquetas e empréstimos. Revisar antes de gravar.

## EducaConnect

MVP em desenvolvimento. Fundação multi-tenant, integração oficial Meta, atendimento por departamento e controle de consumo. Homologação externa pendente.

EducaConnect — opção não oficial por QR autorizada exclusivamente para homologação. Canal de teste dedicado a uma escola e um contato, independente da integração Cloud API. Transferência auditada e paginação disponíveis.

### Central de multiatendimento (roadmap)

- [x] **Fase 1** — Shell 3 colunas (lista | chat | contato), abas Meus/Fila/Todos, protocolo/preview/não lidas, notas internas, eventos de sistema em Assumir/Transferir/Finalizar, sync fluido da lista+chat. Migration `2026_12_06_educaconnect_central_fase1`.
- [ ] **Fase 2** — Busca avançada, filtros compostos, etiquetas, respostas rápidas `/atalho`, rascunho por conversa.
- [ ] **Fase 3** — Navegação do módulo (Contatos, Configurações split, Relatórios básicos).
- [ ] **Fase 4** — SLA, distribuição, horários, protocolos/motivos, monitoramento, auditoria, campanhas/agendamentos.

Sem chatbot/IA. Integração uazapi/Meta existente permanece.

## EducaMail (OCI Email Delivery) — 06/12/2026
- [x] Módulo `educamail`: Master (provedor, credenciais cifradas, domínios, escolas, monitoramento), painel da escola (três modalidades, remetentes, modelos, histórico, supressões, campanhas), fila com quotas e justiça entre escolas, coleta do OCI Logging, descadastro One-Click, retenção. Migrations `2026_12_06_educamail*`.
- [x] `EmailService` legado, recuperação de senha, régua de cobrança, matrícula, 2FA do Master e App Educa integrados (legado intacto quando a escola não está ativa).
- [ ] Homologação com credencial OCI, domínio e DNS reais — roteiro em `docs/educamail/HOMOLOGACAO.md`.

## Aulas Online LiveKit (piloto)
- [x] Inventário + provedor LiveKit paralelo (Jitsi/Panda intactos)
- [x] Compose separado, migrations, API token/sala, ilha React Vite
- [ ] Homologação 1–2 pessoas no host Oracle (sem prod)
- [ ] Host dedicado produção + TLS

- Prévia Sponte no Master: consultar uma página da unidade por vez, incluindo notas acadêmicas, usando a chave BI fornecida pelo operador. O limite desta etapa é a visualização.

## Marco do cadastro único de pessoas — 07/12/2026

**Ponto de retomada.** Arquitetura registrada. Implementação pendente. Ao receber o pedido para iniciar o cadastro único, retomar pelo primeiro item aberto abaixo. A janela de férias começa em 20 de dezembro. A retirada de colunas depende do fechamento letivo da escola e da validação de cada campo.

**Modelo de referência.** [Diagrama](cadastro_pessoas_consolidado.html) · [DBML](cadastro_pessoas_consolidado.dbml) · [Dicionário de colunas e vínculos](../outputs/cadastro_unico/modelo_pessoas_consolidado.xlsx).

### Decisões registradas

- Cada escola tem seu próprio cadastro de pessoas no banco isolado por conexão PDO. O ID permanente é `pessoas.id`. O CPF é opcional, normalizado e único quando informado. Divergência de identidade vai para a secretaria com permissão específica e decisão registrada. Nome, telefone e e-mail compartilhados não autorizam fusão automática.
- Identidade, RG e foto cadastral ficam em `pessoas`. Telefones e e-mails ficam em `pessoas_contatos`. Endereços ficam em `pessoas_enderecos`. Os dois cadastros aceitam múltiplos registros por pessoa.
- Alunos, professores, responsáveis e contas de usuário recebem `pessoa_id` e preservam os IDs usados pelos módulos. Parentesco e autorizações por aluno ficam em `alunos_responsaveis`. A pessoa pode ter vários papéis.
- Monitor é um perfil de acesso de `usuarios`, com abrangência em `usuarios_turmas`. Migrar as contas e turmas de `monitores` preservando a correspondência com o antigo monitor_id para o histórico.
- CRM e matrícula vinculam candidato e responsáveis antes da efetivação. Cada contrato pode selecionar seu próprio e-mail de cobrança entre os contatos do responsável. Preservar dados declarados, contratos assinados e destinatários históricos. Unificação geral de login fica para etapa própria.

### Ordem de execução

1. [ ] **Conferir por escola.** Comparar esquema instalado com o modelo, levantar duplicidades e mapear leitores e gravadores, incluindo importações, aplicativos, consultas, relatórios, PDFs e integrações. Definir a origem oficial de cada campo, ensaiar a migração e testar a restauração.
2. [ ] **Adicionar a estrutura.** Criar migrations de tenant para pessoas, endereços, contatos e conciliação. Adicionar os vínculos inicialmente opcionais, com índices e FKs compatíveis. Preparar o perfil Monitor e os vínculos de matrícula e cobrança.
3. [ ] **Vincular o legado.** Preencher por lotes repetíveis, reconciliar dados e IDs, encaminhar conflitos à secretaria e conferir órfãos e contagens. Tratar novos cadastros e alterações ocorridos durante a carga.
4. [ ] **Centralizar a gravação.** Passar cadastros, importações e efetivação de matrícula à rotina comum. Gravar no cadastro central e atualizar as cópias operacionais ainda necessárias na mesma transação. Preservar os acessos atuais e os registros históricos.
5. [ ] **Migrar as leituras.** Começar pelo percurso CRM → matrícula → aluno e responsável. Adaptar chamadas, fichas, portais, financeiro e relatórios por campo. Validar monitoria por turma e e-mail de cobrança por contrato.
6. [ ] **Homologar a coexistência.** Conferir os vínculos, comparar valores e testar em homologação uma pessoa com múltiplos papéis e dois filhos. Exercitar edição, rematrícula, histórico, autenticação e permissões.
7. [ ] **Limpar por campo após o fechamento.** Só remover uma cópia operacional, como `alunos.nome`, quando houver cobertura de vínculos, divergências resolvidas e confirmação de que nenhum fluxo depende da coluna. Desativar a gravação legada correspondente e aplicar a migration revisada. Preservar IDs acadêmicos e históricos.

### Plano operacional e renomeação

O [plano de migração de pessoas](plano_migracao_pessoas.md) detalha os critérios por escola e por coluna, a captura de alterações antes da carga, o piloto e a recuperação. Retomar pela etapa 1 do plano.

8. [ ] **Renomear as tabelas por módulo.** Após validar a retirada das colunas redundantes, executar em ondas com base no [mapa de nomes e prefixos](../outputs/cadastro_unico/mapa_nomes_por_modulo.xlsx). Resolver os casos ambíguos antes de cada lote.

**Escopo confirmado da etapa 8:** padronizar todas as tabelas mantidas pelo EducaTudo em todos os bancos das escolas e no Master, com prefixo do módulo e nome em português. Conferir cobertura no esquema real, inclusive tabelas já aderentes e tabelas ausentes do inventário inicial. As novas tabelas já nascem com o nome definitivo.
