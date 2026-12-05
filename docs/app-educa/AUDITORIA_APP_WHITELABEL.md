# Auditoria — App White Label de Responsáveis

**Fase:** 0  
**Produto auditado:** App white label dos pais (`familia/`)  
**Data:** 2026-12-05  
**Escopo:** código-fonte e documentação existentes — sem presumir endpoints, tabelas ou features não verificados  
**Nota cutover (2026-12-05):** a pasta `familia/` foi removida; o código vive em `mobile/`.

**Objetivo:** embasar o App Educa multiescola sem interromper o white label publicado

---

## 1. Resumo executivo

O app em `familia/` é um cliente Flutter **single-tenant por build**: a escola é definida em compile-time via `--dart-define=API_BASE_URL`, o login usa **CPF + senha** no banco daquela escola, e a marca atual está hardcoded como **Escola Educa** com package/bundle `br.com.escolaeduca.pais`.

A API mobile tenant (`/api/v1/*`) já cobre a maior parte das funcionalidades acadêmicas, financeiras e de comunicação. **Não existe** no master: conta global, descoberta de escolas, vínculos cross-tenant, nem feature flags no client.

| Dimensão | Estado atual |
|---|---|
| Modelo de distribuição | 1 build = 1 escola (white label) |
| Multi-escola no mesmo app | Não existe |
| Conta global de responsável | Não existe |
| Flavors / targets Flutter | Não existem |
| Feature flags no app | Não existem |
| Branding dinâmico | Parcial (`GET /status`) e **não wireado** nas telas principais |
| Refresh token no client | Backend emite; client **não persiste nem usa** |
| Push iOS | Dependências presentes; sem `GoogleService-Info.plist` no repo |

---

## 2. Tecnologia e framework

| Item | Valor verificado |
|---|---|
| Localização | `familia/` |
| Package Dart | `educatudo_pais` (`familia/pubspec.yaml`) |
| Versão app | `1.0.0+1` |
| Flutter | 3.44.x (README: 3.44.2; lock `>=3.44.0`) |
| Dart SDK | `^3.12.2` |
| FVM | Não utilizado |
| State / DI | Riverpod (`flutter_riverpod`) |
| Roteamento | GoRouter (`familia/lib/app/router.dart`) |
| HTTP | Dio (`familia/lib/core/network/api_client.dart`) |
| Storage seguro | `flutter_secure_storage` |
| Prefs | `shared_preferences` |
| Push | `firebase_core`, `firebase_messaging`, `flutter_local_notifications` |

---

## 3. Estrutura de diretórios

```text
familia/
├── lib/
│   ├── main.dart
│   ├── bootstrap.dart              # vazio (Firebase sob demanda)
│   ├── app/                        # shell, router, theme, bottom nav
│   ├── core/
│   │   ├── config/app_config.dart
│   │   ├── network/                # api_client, api_exception
│   │   ├── storage/token_storage.dart
│   │   ├── push/
│   │   ├── school/school_config.dart
│   │   └── widgets/
│   └── features/<nome>/{data,domain,presentation}/
├── android/ · ios/ · web/
├── assets/images/
├── docs/
├── store/google-play/
├── scripts/bootstrap_android.sh
└── test/widget_test.dart
```

**Nota:** `familia/docs/ARCHITECTURE.md` ainda descreve árvore com `app/` na raiz; o código está em `familia/lib/`.

### Features em `lib/features/`

| Pasta | Função |
|---|---|
| `auth` | Splash, login, sessão |
| `students` | Lista/seleção de filhos |
| `home` | Dashboard e atalhos |
| `grades` | Notas / desempenho |
| `report_card` | Boletim |
| `exams` | Provas |
| `exercises` | Exercícios |
| `journeys` | Jornadas |
| `writing_journeys` | Redação |
| `lesson_plans` | Planos de aula |
| `attendance` | Entrada/saída e faltas |
| `occurrences` | Ocorrências |
| `documents` | Documentos / saúde / declarações |
| `student_card` | Carteirinha + QR |
| `finance` | Financeiro e pagamento |
| `class_files` | Arquivos da turma |
| `communication` | Mural e notificações |
| `school_communication` | Comunicados + chat |
| `school_calendar` | Agenda |
| `educaclub` | Feed, stories, álbuns |

---

## 4. Dependências principais (`pubspec.yaml`)

**Runtime:** `dio`, `flutter_riverpod`, `go_router`, `flutter_secure_storage`, `shared_preferences`, `firebase_core`, `firebase_messaging`, `flutter_local_notifications`, `image_picker`, `file_picker`, `intl`, `mask_text_input_formatter`, `url_launcher`, `qr_flutter`, `path_provider`, `open_filex`, `cupertino_icons`.

**Dev:** `flutter_test`, `flutter_lints`, `flutter_launcher_icons`.

---

## 5. Navegação e telas

Fluxo (`familia/lib/app/router.dart`):

1. `/splash` → valida sessão → `/students` ou `/login`
2. Não autenticado → `/login`
3. Autenticado em `/login` → `/students`
4. Shell autenticado: `/home`, `/educaclub`, rotas `/students/:id/...`, `/notifications`

Bottom nav: Início · Notas · Agenda (FAB) · Comunicação · Mais.

Não há tela de seleção de escola nem onboarding multiescola.

---

## 6. Componentes reutilizáveis

| Componente | Caminho | Observação |
|---|---|---|
| `FamilyHeader` | `lib/core/widgets/` | AppBar com asset fixo de ondas |
| `AsyncListBody` / `AsyncErrorBody` | `lib/core/widgets/` | Listas vazias/erro |
| `AppTheme` | `lib/app/theme/` | Cores Escola Educa hardcoded |
| `AppShell` / bottom nav | `lib/app/` | Shell autenticado |
| `StudentAvatar` | `features/students/` | Avatar do aluno |
| `SchoolConfig` / `SchoolLogo` | `lib/core/school/` | Definidos; **não referenciados** nas telas principais |

Não existe pasta `shared/` nem package Dart compartilhado.

---

## 7. Autenticação e sessão

### Client (`familia/`)

| Aspecto | Implementação real |
|---|---|
| Credenciais de login | CPF (11 dígitos) + senha |
| School id no body | **Não enviado** |
| Endpoint | `POST /auth/login` → `AuthRepository.login` |
| Token persistido | Somente `access_token` (`educatudo_access_token`) |
| Refresh token | Backend devolve; client **não persiste nem chama** `/auth/refresh` |
| Logout API | **Não chamado**; logout é local (limpa token + unregister device) |
| 401 em voo | Tratado no bootstrap de sessão (`/me`); **sem interceptor global** de 401 |
| Senha no device | Não persistida |

Arquivos-chave:

- `familia/lib/features/auth/data/auth_repository.dart`
- `familia/lib/features/auth/presentation/session_controller.dart`
- `familia/lib/core/storage/token_storage.dart`
- `familia/lib/core/network/api_client.dart`

### Backend (`backend/`)

| Aspecto | Evidência |
|---|---|
| Rotas mobile | `backend/config/routes/api_v1.php` |
| Login | `MobileAuthController` — CPF + senha no tenant corrente |
| Middleware | `MobileApiAuthMiddleware` — Bearer, role parent, `api_version=v1`, match de tenant, sessão ativa |
| Refresh | Tabela tenant `mobile_auth_sessions` (migration `065_mobile_auth_sessions.sql`) |
| Ownership aluno | `ParentStudentAccessPolicy` (`alunos_responsaveis` e/ou `responsavel_id` legado) |
| API legada | `/api/auth/login` + `/api/parents/*` (email, `ApiAuth`) — paralela, não usada pelo app atual |

---

## 8. APIs consumidas

### Base URL

```text
API_BASE_URL (dart-define) default: https://educa.educatudo.com
→ cliente usa {origin}/api/v1
```

Arquivo: `familia/lib/core/config/app_config.dart`.

### Resolução de tenant no backend

- Produção: **Host** (`escolas.dominio` no master)
- Fora de produção: header `X-Tenant: <slug>` tem prioridade
- Em produção, `X-Tenant` é ignorado

### Endpoints efetivamente usados pelo client

Auth/perfil: `POST /auth/login`, `GET /me`, `POST /me/photo`, `GET /status`, `GET /students`  
Acadêmico: dashboard, exam-events, subject-performance, report-card, exams, exercises, journeys, writing-journeys, essays, lesson-plans, access-events, absences, occurrences, documents, student-card, class-files  
Financeiro: `/students/{id}/finance`, payment  
Comunicação: notices, school-communications, school-messages, calendar-events, notifications  
Devices: `PUT|DELETE /devices/{deviceId}`  
EducaClub: feed, posts, reactions, comments, stories, albums, media

### Contratos documentais

| Fonte | Situação |
|---|---|
| `familia/docs/API_MOBILE_V1.md` | Contrato **proposto**; diverge em pontos do client (`/parents/me`, `/app/config`, refresh) |
| `backend/docs/API_PAIS_ROTAS_E_CAMPOS.md` | **Arquivo ausente** (ainda citado em docs gerais) |
| OpenAPI vivo | `GET /api/docs` / `GET /api/openapi.json` — parcial vs rotas reais |

Regra do projeto: se doc e código divergirem, **o código em execução manda**.

---

## 9. Armazenamento local

| Mecanismo | Conteúdo | Chave |
|---|---|---|
| Secure storage | Access token | `educatudo_access_token` |
| Secure storage | Device id (push) | `educatudo_device_id` |
| SharedPreferences | Histórico local de push (até 200) | `educatudo_push_history_v1` |
| Memória Riverpod | Aluno selecionado | `selectedStudentProvider` — **perde ao matar o app** |
| path_provider | Cache mídia EducaClub / downloads | — |

Não há persistência de vínculos de escola (modelo single-tenant).

---

## 10. Identidade visual / white label

### Hardcoded no build atual

- Nome: `Escola Educa` (MaterialApp, AndroidManifest, Info.plist)
- Assets: `colegio_educa_logo_*.png`, `colegio_educa_app_icon.png`, `home_header_ondas.jpg`, `login_background.jpg`
- Tema: `AppTheme` com cores fixas (`#2857A5`, `#172C73`, etc.)
- Ícone launcher via `flutter_launcher_icons` (fundo `#023189`)

### Dinâmico preparado, pouco usado

- `SchoolConfig` lê `GET /status` → `tenant` + `branding` (`name`, `logo_url`, `primary_color`)
- `SchoolLogo` existe, mas **não é usado** nas telas de login/home
- Cores da API **não** alimentam `ThemeData`

### Mecanismo white label operacional

- Um app publicado por escola (ou grupo), com `API_BASE_URL`, package, keystore, Firebase e assets próprios
- Documentado em `familia/docs/PLAYBOOK_GOOGLE_PLAY.md`
- **Sem** product flavors Android/iOS no projeto atual

---

## 11. Push / Firebase / APNs

| Item | Estado |
|---|---|
| Serviço Flutter | `familia/lib/core/push/push_service.dart` |
| Canal Android | `educatudo_updates` |
| Registro | `PUT /api/v1/devices/{deviceId}` após login |
| Backend FCM | `FirebaseMessagingService` (HTTP v1) |
| Tabela tenant | `mobile_devices` (`064_mobile_devices.sql`) |
| `google-services.json` | Presente localmente; package `br.com.escolaeduca.pais`; **gitignore** |
| `GoogleService-Info.plist` | **Ausente** — push iOS desligado até configurar |
| Credenciais por app | Hoje 1 Firebase project por build white label |

Payload push: não deve carregar nota/falta/dados sensíveis na tela bloqueada (regra do projeto).

---

## 12. Identificadores Android e iOS

| Propriedade | Valor no código nativo |
|---|---|
| Android `applicationId` / `namespace` | `br.com.escolaeduca.pais` |
| Android label | `Escola Educa` |
| iOS `PRODUCT_BUNDLE_IDENTIFIER` | `br.com.escolaeduca.pais` |
| iOS display name | `Escola Educa` |
| Flavors / schemes extras | Não encontrados |

### Divergências documentais (risco operacional)

- README / `PUBLICACAO_APP_STORE.md` ainda citam `br.com.educatudo.educatudoPais`
- Playbook registra histórico `br.com.educatudo.educatudo_pais` → atual `br.com.escolaeduca.pais`
- **Fonte da verdade:** `android/app/build.gradle.kts` e `ios/.../project.pbxproj`

### Identificadores propostos para App Educa (SPEC)

| Propriedade | Valor proposto |
|---|---|
| Android | `com.educatudo.appeduca` |
| iOS | `com.educatudo.appeduca` |

**Validação de disponibilidade:** não concluída nesta auditoria (exige console Play / App Store Connect). Não alterar IDs do white label publicado.

---

## 13. Domínio e escola fixos

- Default: `https://educa.educatudo.com`
- Sem seletor de escola na UI
- Privacidade / ficha de loja apontam para o domínio da Escola Educa
- Assets legados (`colag_*`, `educatudo_*`) ainda no pacote

---

## 14. Build e publicação

| Item | Evidência |
|---|---|
| Run/build | `flutter run/build` + `--dart-define=APP_ENV` / `API_BASE_URL` / `ENABLE_PUSH` |
| Script | `familia/scripts/bootstrap_android.sh` (só útil se `android/` não existisse) |
| Play | `familia/docs/PLAYBOOK_GOOGLE_PLAY.md` + `store/google-play/` |
| App Store | `familia/docs/PUBLICACAO_APP_STORE.md` |
| CI Flutter | **Ausente** nos workflows `.github/workflows/` atuais |
| Assinatura | `key.properties` + keystore (gitignore) |

---

## 15. Funcionalidades por instituição

- Client **não** consulta feature flags / FeatureGate
- Home e bottom nav mostram módulos fixos
- Alguns endpoints tratam 404 como lista vazia (ex.: finance)
- Controle real de módulo acontece no **backend tenant** (ex.: boletim depende de módulo `vida_escolar`)

Para o App Educa, a regra Master ∩ escola ∩ permissão ∩ vínculo ∩ app **ainda precisa ser criada**.

---

## 16. Testes existentes

| Tipo | Situação |
|---|---|
| Widget | `test/widget_test.dart` — login “Portal da Família” / “Escola Educa” |
| Unitários de repository | Não encontrados |
| Integration test | Pasta ausente |
| Cenários APP-001…030 da SPEC | Ainda não existem |

---

## 17. Documentação existente em `familia/docs/`

| Arquivo | Conteúdo |
|---|---|
| `ARCHITECTURE.md` | Stack, sessão, tenant, push (árvore parcialmente desatualizada) |
| `API_MOBILE_V1.md` | Contrato proposto |
| `IMPLEMENTATION_PLAN.md` | Plano histórico do app atual |
| `PLAYBOOK_GOOGLE_PLAY.md` | Operação multi-app Play |
| `PUBLICACAO_APP_STORE.md` | Checklist iOS |
| `APRESENTACAO_APP_ANDROID.md` | Descrição funcional |

---

## 18. Backend — o que já existe vs gaps

### Já reutilizável (por escola, após vínculo)

- Superfície `/api/v1/*` acadêmica, financeira, comunicados, chat, documentos, FCM, EducaClub
- JWT + refresh por tenant
- Policy de vínculo responsável↔aluno
- Branding básico em `/api/v1/status`
- Tabelas tenant: `responsaveis`, `alunos_responsaveis`, `mobile_auth_sessions`, `mobile_devices`, notificações, conversas família

### Não existe (precisa ser criado para App Educa)

| Capacidade | Status |
|---|---|
| Conta global no master | Ausente |
| Login global → lista de escolas | Ausente |
| School discovery (código / QR / convite) | Ausente |
| `app_school_links` e tabelas da SPEC | Ausente |
| Sessão global + contexto por escola | Ausente |
| API `/api/app/v1/*` no monólito | Ausente |
| Config “Aplicativos” no Master/Admin | Ausente |
| Push central cross-escola | Ausente (devices só no tenant) |
| Feature flags App Educa | Ausente |
| Deep links / App Links / Universal Links | Não implementados no app atual |

Busca por `app_global`, `app_educa`, `conta_global`, `multiescola` no backend: **sem implementação de produto** (apenas ruídos de nomes de container Docker).

---

## 19. Inventário: Shared vs WhiteLabel vs App Educa

### Candidatos a **Shared** (reuso)

- `lib/features/*` (telas e repositories acadêmicos)
- `lib/core/network/*`
- `lib/core/storage/*` (com chave configurável)
- `lib/core/push/*` (com projeto Firebase por app)
- Padrão GoRouter shell + Riverpod
- Widgets genéricos (`AsyncListBody`, estrutura de header)

### Específico **White Label**

- `API_BASE_URL` fixo por build
- Package/bundle `br.com.escolaeduca.pais` (e futuros IDs por escola)
- Assets/marca Escola Educa (ou da escola cliente)
- Firebase / keystore / fichas de loja
- Textos e tema hardcoded atuais
- Fluxo login CPF direto no tenant

### Específico **App Educa** (a criar)

- Conta Global Educa (cadastro, login, recovery)
- School discovery / QR / convite / deep links
- School switcher + student switcher persistentes
- Tema global App Educa + tema dinâmico por escola
- Consumo da API central `/api/app/v1/*`
- Troca de contexto tenant sem rebuild
- Central de notificações cross-escola
- IDs `com.educatudo.appeduca` + Firebase próprio

---

## 20. Riscos técnicos

1. **Clone naïf de `familia/`** gera dois códigos divergentes; a SPEC exige base compartilhada.
2. Modelo atual **1 host = 1 tenant** não serve ao multiescola sem camada master + resolução segura de origem.
3. Client sem refresh/401 global: sessão frágil ao acrescentar troca de escola.
4. Branding hardcoded: extrair config é pré-requisito para identidade dinâmica.
5. `SchoolConfig` parece dinâmico, mas UI ainda ignora — risco de falsa conclusão de pronto.
6. Documentação de package IDs desalinhada — risco de publicar no ID errado.
7. Push/histórico local sem isolamento por escola — vazamento de contexto ao trocar instituição.
8. Aluno selecionado só em memória — Spec exige persistência por conta/dispositivo + revalidação.
9. Sem feature flags no app — escolas com módulos diferentes verão atalhos inválidos.
10. CI não cobre Flutter — regressão no shared package passaria sem gate.
11. Fusão automática por CPF **não deve** ser implementada (regra da SPEC); o login atual é por CPF **dentro** do tenant.
12. Isolamento multi-tenant: nunca confiar em IDs enviados pelo client; nunca permitir URL/banco livre do app.

---

## 21. Estratégia recomendada (pós-Fase 0)

**Não** manter dois monólitos Flutter independentes a longo prazo.

Preferência alinhada à SPEC e ao código real:

```text
mobile/
├── packages/app_shared/          # features, core, design system
├── apps/whitelabel/              # hoje: familia/  — config single-tenant
└── apps/educa/                   # App Educa — auth global + discovery
```

Migração incremental sugerida:

1. **Fase 1a:** criar estrutura do App Educa sem quebrar `familia/` (entrada própria + IDs novos).
2. **Fase 1b:** extrair `app_shared` a partir de `familia/lib` (ou workspace Melos), deixando white label e Educa como shells finos.
3. Evitar “copiar pasta e esquecer”: se houver clone temporário (`familia_educa`), ele deve ser **ponte** até a extração shared, com data de descarte.

Renomear pastas humanas (“App WhiteLabel” / “App Educa”) deve atualizar também `.cursor/contexto/LEIA.md` e regras Flutter — **somente na Fase 1**, com cuidado para não quebrar paths de CI/docs.

---

## 22. Impacto no white label existente

| Ação | Impacto esperado |
|---|---|
| Manter `familia/` e IDs `br.com.escolaeduca.pais` | Sem regressão de loja |
| Extrair shared package | Requer refactor cuidadoso + testes regressão APP-025 |
| Novas rotas `/api/app/v1/*` | Não devem alterar `/api/v1/*` tenant |
| Tabelas no master | Não alteram bancos tenant existentes |
| Feature flag Master “App Educa” | Default **desabilitado** |

---

## 23. Critérios de aceite da Fase 0

- [x] Tecnologia e estrutura mapeadas
- [x] Features e APIs inventariadas a partir do código
- [x] Auth, storage, push e IDs nativos verificados
- [x] Gaps de conta global / multiescola identificados
- [x] Componentes compartilháveis vs específicos separados
- [x] Riscos e estratégia de estrutura documentados
- [x] Documento `AUDITORIA_APP_WHITELABEL.md` gerado

**Fase 0 concluída após revisão humana deste documento.**

---

## 24. Próximo passo

Executar **somente a Fase 1** após aprovação:

1. Congelar IDs do white label.
2. Validar disponibilidade de `com.educatudo.appeduca`.
3. Definir se a Fase 1 usa workspace shared imediato ou clone temporário `familia_educa` com plano de unificação.
4. Atualizar `STATUS_IMPLEMENTACAO.md`.
)
