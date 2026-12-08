# Estrutura do sistema

Mapa do código em `backend/` (plataforma PHP). Frases curtas: o que cada pasta é e para que serve.

> Atualizado: **2026-12-05** · Grafo visual: [mapa.md](mapa.md) · Navbar e módulos: [navbar-e-modulos.md](navbar-e-modulos.md) · Permissões admin: [permissoes-admin.md](permissoes-admin.md) · Também [multi-tenant.md](multi-tenant.md) e [perfis.md](perfis.md)

---

## Fluxo de um pedido (request)

```
Navegador pede uma URL
    → public/index.php (porta de entrada)
    → bootstrap resolve a escola (tenant) ou o Master
    → Router escolhe a rota (config/routes/…)
    → Middleware checa login, CSRF, permissão…
    → Controller recebe o pedido (só coordena)
    → Service aplica a regra de negócio (se precisar)
    → Model fala com o banco (SQL preparado)
    → View monta o HTML  — ou —  JSON na API
```

**Regra prática:** Controller com muita lógica → extrair Service. Feature nova em módulo → tem Service.

---

## O que é cada coisa (glossário)

| Nome | Em uma frase |
|---|---|
| **Controller** | Recebe o pedido HTTP, chama Service/Model e devolve View ou JSON. |
| **Service** | Onde mora a regra de negócio (cálculos, fluxos, integrações). |
| **Model** | Só acesso a dados: SELECT/INSERT/UPDATE com prepared statements. |
| **View** | Arquivo PHP que gera o HTML da tela (com Tailwind). |
| **Middleware** | “Porteiro” antes do Controller: exige login, perfil, CSRF, etc. |
| **Rota** | Liga uma URL a um método de Controller (`config/routes/`). |
| **Cron** | Script que roda sozinho no horário (jobs noturnos, fila de IA…). |
| **MCP** | Mini-servidor de *tools* para o assistente de IA consultar a plataforma. |
| **Webhook** | URL que um sistema externo chama quando algo acontece (pagamento, gravação…). |
| **Migration** | Arquivo SQL que altera o banco de forma versionada (com rollback). |
| **Tenant** | Uma escola = um banco PDO isolado (não misturar escolas na mesma query). |

---

## Árvore anotada — `backend/` e `app/`

Cada pasta com uma descrição curta à direita.

```
backend/
├── public/                 ← porta HTTP (Nginx aponta aqui: index.php + assets)
├── bootstrap/              ← liga App + multi-tenant no boot do request
├── config/                 ← configs (app, preços LLM) e routes/ por perfil
│   └── routes/             ← admin, student, teacher, master, parents…
├── app/                    ← código da aplicação (quase tudo mora aqui)
│   │
│   ├── Core/               ← motor: Router, DB, Auth, FeatureGate, Tenant, CspPolitica (SEC-02)…
│   ├── Middleware/         ← porteiros: login, JWT, CSRF, auditoria…
│   ├── Compat/             ← ponte legado (aliases Controllers/Models antigos)
│   ├── Helpers/            ← funções auxiliares pequenas
│   ├── Utils/              ← utilitários gerais
│   ├── Policies/           ← “este usuário pode ver este recurso?”
│   ├── Performance/        ← profiler / medição de desempenho
│   │   └── Reports/
│   │
│   ├── Painel/             ← shell por perfil (dashboard, hubs — não CRUD grande)
│   │   ├── Admin/          ← painel da escola (/admin)
│   │   ├── Aluno/          ← portal do aluno
│   │   ├── Professor/      ← portal do professor
│   │   ├── Master/         ← painel SaaS (/master); mapa de infraestrutura em tempo real em Services/Infraestrutura (/master/infraestrutura)
│   │   ├── Pais/           ← portal dos responsáveis
│   │   ├── Monitor/        ← monitor de sala
│   │   ├── Auth/           ← login / logout / recuperar senha
│   │   ├── User/           ← fluxos transversais da sessão do usuário
│   │   └── Integrations/   ← integrações pontuais do painel
│   │
│   ├── Dominio/            ← negócio essencial (sempre existe na escola)
│   │   ├── Pessoas/        ← alunos, professores, monitores, avatares…
│   │   └── Escola/         ← turmas, ano letivo, cursos, BNCC, unidades… (`Services/BeneficiarioUnidadeService` = beneficiário de cobrança lido da unidade, usado por `bancario` e `cnab/bb`)
│   │
│   ├── Modulos/            ← features opcionais (58) — ver árvore abaixo
│   │
│   ├── Agentes/            ← pipelines e agentes de IA
│   │   ├── Tudinha/        ← assistente Tudinha
│   │   ├── Questoes/       ← geração / revisão de questões
│   │   ├── Suporte/        ← agente de suporte
│   │   └── Prompts/        ← prompts compartilhados
│   ├── API/                ← endpoints JWT (mobile, pais, integrações)
│   │   └── Controllers/
│   ├── PWA/                ← “instalar app” no celular (manifests)
│   │   └── Controllers/
│   ├── Publico/            ← URLs sem login (validar histórico/certificado)
│   │   └── Controllers/
│   ├── Webhooks/           ← callbacks externos (JaaS, Jitsi…) — validar HMAC
│   │   └── Controllers/
│   ├── Infra/              ← infra compartilhada
│   │   ├── Media/          ← servir arquivos (/media/serve)
│   │   └── Services/       ← storage / arquivo
│   │
│   ├── Views/              ← só compartilhado (layouts, auth, components)
│   │   ├── layouts/        ← shells HTML (admin, aluno, professor…)
│   │   ├── auth/           ← telas de login
│   │   ├── components/     ← pedaços reutilizáveis de UI
│   │   ├── admin/          ← _partials globais do admin
│   │   ├── legal/          ← termos / privacidade
│   │   ├── public/         ← páginas públicas compartilhadas
│   │   └── shared/         ← UI compartilhada entre perfis
│   │
│   ├── public/             ← uploads locais sob app (legado; ≠ backend/public)
│   │   └── uploads/
│   └── storage/            ← atalho legado (oficial: backend/storage/)
│       └── logs/
│
├── database/               ← migrations SQL (tenant + master + rollback)
│   └── migrations/
├── cron/                   ← jobs agendados (fila IA, financeiro, backup…)
├── mcp/                    ← servidores MCP (tools do assistente IA)
│   ├── assistente-consulta/
│   ├── boletim-assistente/
│   ├── jornadas-aluno/
│   ├── provas-aluno/
│   └── provas-professor/
├── scripts/                ← utilitários manuais (setup, diagnóstico)
├── storage/                ← logs JSON, cache, arquivos gerados
├── uploads/                ← uploads locais em dev (prod pode ser S3)
├── assets/                 ← CSS/JS fonte (Tailwind etc.)
├── tests/                  ← testes PHP do backend
├── documentos/             ← material estático / apoio
├── doc_sistema/            ← esta wiki (Markdown no Master/Admin)
├── vendor/                 ← pacotes Composer (não editar)
└── node_modules/           ← pacotes npm (não editar)
```

### Árvore de `app/Modulos/` (todos · 59)

Cada pasta = módulo físico (`manifest.php` + Controllers/Models/Services/Views).

```
Modulos/
├── agrupamentos-componentes/   ← disciplinas compostas / áreas
├── apostilas/                  ← apostilas e material didático (+ IA)
├── arquivos/                   ← materiais da turma (+ recuperação)
├── aulas-online/               ← aulas ao vivo (Jitsi/Panda + LiveKit piloto/ilha React)
├── ava/                        ← AVA/EAD (cursos, aulas, certificados)
├── bancario/                   ← núcleo de recebimento multibancos (default desligado); Central de Integrações em `/admin/finance/bancario`; toda conta pertence a uma unidade (`bancario_contas.unidade_id`)
├── biblioteca/                 ← acervo, empréstimos, reservas, balcão e inventário; várias bibliotecas por unidade (`biblioteca_bibliotecas`), classificação (`biblioteca_classificacoes`), CDD/Cutter (`biblioteca_cutter_sanborn`), tombo por biblioteca e etiquetas CC182
├── boletins/                   ← boletim, notas no portal, partials
├── boletim-26-colag/           ← demonstrativo estático do Colag (só o tenant colag)
├── carteirinha/                ← carteirinha escolar e validação pública por token
├── app-educa/                  ← App Educa: app multi-escola dos responsáveis (conta global no MASTER, vínculos, convites, push, LGPD; admin da escola em /admin/configuracoes/aplicativos/app-educa; API em /api/app/v1; default desligado)
├── censo-escolar/              ← Censo Escolar INEP
├── cnab/bb/                    ← Remessa e Retorno CNAB 240 Banco do Brasil (nativo do Financeiro)
├── comunicacao/                ← comunicados, reuniões, chat
├── conformidade/               ← auditoria / conformidade de regras
├── conselho-classe/            ← sessões, deliberações, atas
├── dashboard-gestao/           ← home /admin/dashboard + widgets
├── diario/                     ← diário de classe
├── documentos-familia/         ← documentos e declarações enviados à família
├── drive/                      ← drive de arquivos (aluno/professor)
├── educashop/                  ← EducaShop: e-commerce escolar (produtos, estoque, carrinho, pedidos; default desligado)
├── educa-fiscal/               ← Educa Fiscal: NFS-e, NF-e, NFC-e, central e portal dos pais (default desligado)
├── educahits/                  ← EducaHits (músicas / Hits)
├── educainclui/                ← EducaInclui (acessibilidade)
├── educalabs/                  ← EducaLabs (labs / experiências)
├── educasync/                  ← EducaSync: grade horária por otimização (solver externo), publica em grade_horaria (default desligado)
├── educa-site/                 ← Educa Site: site institucional com editor visual (default desligado)
├── educaconnect/              ← atendimento escolar pelo WhatsApp (default desligado)
├── educamail/                  ← EducaMail: e-mail das escolas pela OCI Email Delivery (outbox/fila, domínios, modelos, campanhas, supressões; Master em /master/integracoes/educamail; crons educamail_*; docs em docs/educamail/; default desligado)
├── educaclub/                ← EducaClub: feed, reações, comentários, aprovação, álbuns, stories e vídeo (default desligado)
├── enac-colag/                 ← ENAC Colag (import TOTAL→nota, default desligado)
├── eventos-avaliativos/        ← modelo de eventos avaliativos (default desligado)
├── exercicios/                 ← exercícios (inclui personalizados)
├── expo-colag/                 ← Expo Colag (evento COLAG)
├── grupo-seb/                  ← Grupo Seb (skin do portal do aluno; default off)
├── external-apps/              ← apps externos (tokens / portal)
├── fechamento/                 ← fechamento de turma / período
├── financeiro/                 ← planos, boletos, DRE, fluxo
├── flashcards/                 ← flashcards (+ fila de IA)
├── forum/                      ← fórum da escola
├── grupos-regras-notas/        ← quadro / grupos de regras de notas
├── jogos/                      ← jogos (ex.: Jogo do Milhão)
├── jornadas/                   ← jornadas de aprendizado
├── leitor-gabarito/            ← leitura da folha de gabarito impressa
├── lex/                        ← login LEX (OAuth); configuração no Master
├── matricula/                  ← funil de matrícula, contrato, ZapSign
├── minicursos/                 ← minicursos + importador Master (educatudo.course 1.0/1.1), avaliações, componentes (file_manager/typing/spreadsheet/choice_scenario/virtual_pc), certificado, Educa Virtual PC
├── modelos-documentos/         ← layouts de declarações e docs oficiais
├── mural/                      ← mural de recados
├── notes/                      ← portal externo Notes e Meu Caderno do aluno
├── noticias/                   ← feed de notícias (API/RSS)
├── notificacoes/               ← notificações e push
├── ocorrencias/                ← ocorrências do aluno
├── patrimonio/                 ← patrimônio e almoxarifado
├── presenca/                   ← catraca (InfoKings e outros), chamada do dia e falta sem entrada
├── provas/                     ← provas online, blocos, matriz
├── redacoes/                   ← propostas, correção, analytics
├── regras-academicas/          ← aprovação / progressão
├── tickets/                    ← tickets de suporte do aluno
└── vida-escolar/               ← ficha, trajetória, ofícios
```

Formato típico de um módulo:

```
Modulos/<chave>/
├── Controllers/
├── Models/          (se tiver)
├── Services/        (se tiver)
├── Views/           (telas do módulo por perfil)
├── routes.php       ← rotas com login (o glob de config/routes.php inclui dentro do Auth)
├── routes.public.php← rotas sem sessão (incluídas antes do Auth)
└── manifest.php     ← nome, feature gate, registro
```

### Ainda fora de módulo (2026-11-09)

A rota de vários fluxos já aponta para `Modulos/`. O código abaixo continua no Painel e ainda precisa sair de lá.

| O quê | Onde está hoje | Para onde vai |
|---|---|---|
| Notas, boletim e carteira do aluno | `Painel/User/Controllers/StudentController.php` (~3790 linhas pós-Etapa 8) | `comunicacao`, `boletins`, `educahits` — dashboard no Painel; **mural** → `mural/AlunoMuralController`; **planos aula** → `jornadas/AlunoPlanoAulaController` (**só `aprovado`**); **redação legada + IA** → `redacoes/AlunoRedacaoLegado*` (Etapas 5–6); **limites diários** → `Dominio/Pessoas/Services/AlunoLimiteDiarioService`; **calendário aluno** → `User/AlunoCalendarioController`; **chat Tudinha descontinuado** (Etapa 7) — `/chat*` → `ChatTudinhaDescontinuadoController` (410); `TudinhaService` para jornadas; `/chat-professor` intacto; exercícios legado SC removido |
| Planos de aula do aluno (`/aluno/planos-aula`) | `jornadas/AlunoPlanoAulaController` + `PlanoAulaAlunoService` (política única `aprovado`; pais/API reutilizam o service) | `Modulos/jornadas/` |
| Relatórios do admin | `Painel/Admin/Controllers/ReportAdminController.php` e `RelatorioCompletoAdminController.php` | ainda não existe `Modulos/relatorios/` |
| Exercícios e relatórios do professor | `Painel/User/Controllers/TeacherController.php` | `exercicios` e um módulo de relatórios |
| Acompanhamento do filho (notas, jornada, redação, relatório) | `Painel/User/Controllers/ParentController.php` | o módulo de cada assunto; a home dos pais fica no Painel |
| Agenda do aluno | `Painel/Aluno/Controllers/AgendaController.php` | ainda não existe módulo de agenda |

Ficam no Painel de propósito: login, home de cada perfil, permissões, créditos da escola, wiki, e o Master (escolas, migrations, configuração do LEX, fila de tickets, EducaHits do SaaS, mapa de infraestrutura). O hub `/admin/frequencia` só escolhe entre presença e faltas e chama o módulo.

---

## View, Middleware, Cron e MCP (com um pouco mais de detalhe)

### Views — onde ficam

| Tipo | Pasta |
|---|---|
| Layouts, login, UI compartilhada | `app/Views/` (`layouts/`, `auth/`, `components/`, `admin/_partials/`) |
| Partials de boletim/notas | `app/Modulos/boletins/Views/partials/` (matriz de provas em `Modulos/provas/Views/partials/`) |
| Shell do perfil (dashboard, hubs, carteira…) | `app/Painel/<Admin\|Aluno\|Professor\|Master\|…>/Views/` |
| Tela de **módulo** | `app/Modulos/<chave>/Views/<perfil>/` |
| Tela de **domínio** | `app/Dominio/Pessoas\|Escola/Views/...` |

O `BaseController` resolve nessa ordem: `Views/` legado → Painel → Domínio → Módulo (com alias `exams`→`provas`, etc.).  
Includes estáveis para partials: `\App\Core\ViewPaths::adminPartial('...')`.

A View **não** fala direto com o banco.

### Middleware (`app/Middleware/`)

Roda **antes** do Controller. Exemplos:

| Arquivo | Faz o quê |
|---|---|
| `AuthMiddleware` | Exige usuário logado no perfil certo. |
| `ApiAuthMiddleware` | Valida JWT nas rotas `/api/*`. |
| `PasswordCheckMiddleware` | Obriga trocar senha padrão. |
| `AuditMiddleware` | Registra ação sensível. |
| `GameSecurityMiddleware` | Trava abuso em jogos/tokens. |

Se o Middleware barrar, o Controller nem chega a rodar.

### Cron (`cron/`)

Scripts PHP que o servidor chama no relógio (crontab), **sem navegador**. Exemplos: processar fila de IA, financeiro do dia, status de jornadas, backup, KPIs do Master.

- Cada arquivo = um job.
- Em multi-tenant, o job costuma **passar escola por escola** (helper de cron).
- Não colocar tela aqui — só tarefa de fundo.
- **Crons gerenciados pelo Master** (`/master/crons`): a agenda de cada job fica na tabela `cron_jobs` do banco master. O crontab do servidor tem uma única linha, `cron/executar_agendados.php`, que roda a cada minuto e dispara só os jobs ligados que casam com a expressão (ou com "Executar agora"). Serviços: `Infra/Services/CronExpressao` (parser) e `Infra/Services/CronJobService` (estado e trava). Detalhes em `cron/README.md`.

### MCP (`mcp/`)

**Model Context Protocol**: pequenos projetos Node que expõem *tools* (funções) para o assistente de IA usar (consulta de turma, boletim, provas…).

Pastas atuais (cada uma é um servidor MCP):

- `assistente-consulta/` — tools gerais de consulta admin  
- `boletim-assistente/` — boletim  
- `jornadas-aluno/` — jornadas do aluno  
- `provas-aluno/` / `provas-professor/` — provas  

Não é a API principal da escola; é a **ponte do chat/IA** com dados da plataforma.

---

## Onde a feature mora (regra rápida)

- Feature opcional / produto → `Modulos/<chave>/`
- Cadastro essencial da escola → `Dominio/Pessoas` ou `Dominio/Escola`
- Só menu/home do perfil → `Painel/<perfil>/`

---

## Core — arquivos que sustentam o sistema

| Arquivo | Papel |
|---|---|
| `bootstrap_multi_tenant.php` | Descobre a escola (ou Master) antes do App |
| `TenantResolver.php` | Resolve tenant pelo host / header |
| `DatabaseManager.php` | Abre o PDO certo da escola |
| `Database.php` | Conexão atual (singleton) |
| `ControllerLocator.php` | Acha o Controller nas pastas novas |
| `AuthManager.php` / `Auth.php` | Sessão e tipo de usuário |
| `FeatureGate.php` | Liga/desliga módulo por escola |
| `AdminPermissionMatrix.php` | O que cada perfil admin pode acessar |
| `ModuloRegistry.php` | Lê os `manifest.php` dos módulos |
| `MigrationRunner.php` | Aplica migrations por escola |

---

## Onde colocar código novo

| Quero… | Coloco em… |
|---|---|
| Rota do admin | `config/routes/admin.php` |
| Rota do aluno | `config/routes/student.php` |
| Feature opcional (CRUD + telas) | `app/Modulos/<chave>/` + `manifest.php` + `routes.php` |
| Rota pública do módulo | `app/Modulos/<chave>/routes.public.php` |
| Cadastro essencial (pessoa/escola) | `app/Dominio/Pessoas` ou `Dominio/Escola` |
| Só tela/home do perfil | `app/Painel/<perfil>/` |
| Endpoint JWT / mobile | `app/API/` |
| Webhook externo | `app/Webhooks/` |
| HTML da tela | `app/Views/<perfil>/…` (ou Views do módulo) |
| Job agendado | `cron/` |
| Tool do assistente IA | `mcp/<nome>/` |
| Migration da escola | `database/migrations/YYYY_MM_DD_*.sql` + rollback |
| Migration do Master | `*_master.sql` + rollback |
| Página nesta wiki | `doc_sistema/<slug>.md` |

Nomenclatura nova em **português**. Sufixos de arquitetura ficam em inglês: `Controller`, `Service`, `Model`, `Middleware`.

---

## Segurança (checklist rápido)

1. SQL só com prepared statements (`:id`) e cast de ids  
2. Dado do aluno só depois de confirmar que é o usuário logado  
3. CSRF em POST (exceto `/api/*` com JWT)  
4. Upload: MIME real (`finfo_file`) + pasta com `TENANT_SLUG`  
5. Webhook: validar HMAC/assinatura  
6. IA demorada (> 2s): fila assíncrona, não na request  
7. Segredo só no `.env` — nunca hardcoded  

---

## URLs locais

```bash
docker compose up -d
cp backend/.env.example backend/.env   # nunca commitar .env real
cd backend && composer install
```

| Perfil | URL |
|---|---|
| Aluno | `/` (ex.: `http://colag.localhost`) |
| Professor | `/professor` |
| Admin | `/admin` |
| Pais | `/pais` |
| Monitor | `/monitor` |
| Master | `http://master.localhost/master` |

---

## Referências

| Tema | Onde |
|---|---|
| Guia para agentes | `CLAUDE.md`, `AGENTS.md` |
| Arquitetura detalhada | `.claude/docs/architecture.md` |
| Env / integrações | `.claude/docs/environment.md` |
| TudiCoins | `.claude/docs/tudicoins.md` |
| UI admin | `especificacoes/admin_ui_sistema.md` |
| Painel (shell) | `app/Painel/README.md` |
| Modularização | `.claude/docs/modularizacao.md` |
