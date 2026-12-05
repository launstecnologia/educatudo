# Mobile — EducaTudo (responsáveis)

Workspace Flutter com base compartilhada e dois apps publicados de forma independente.

```text
mobile/
├── packages/app_shared/   # telas, features, network, push, design system
├── apps/whitelabel/       # App White Label (1 build = 1 escola)
└── apps/educa/            # App Educa (conta global + várias escolas)
```

## Apps

| App | Pasta | Application / Bundle ID | Marca |
|---|---|---|---|
| White Label | `apps/whitelabel` | `br.com.escolaeduca.pais` | Escola Educa (e futuros clientes WL) |
| App Educa | `apps/educa` | `com.educatudo.appeduca` | App Educa |

O white label **não** muda de identificador nem de fluxo (login CPF + senha, `API_BASE_URL` fixo, token do tenant). O App Educa tem build, Firebase e loja próprios.

## Rodar

```bash
cd mobile
flutter pub get

# White label (inalterado)
cd apps/whitelabel
flutter run --dart-define=API_BASE_URL=https://educa.educatudo.com

# App Educa
cd ../educa
flutter run \
  --dart-define=APP_EDUCA_API_BASE_URL=https://educa.educatudo.com
```

### Variáveis (`--dart-define`)

| Define | App | Padrão | Para quê |
|---|---|---|---|
| `API_BASE_URL` | WL (e fallback do Educa) | `https://educa.educatudo.com` | Origem da API tenant (`/api/v1`) |
| `APP_EDUCA_API_BASE_URL` | Educa | mesmo valor de `API_BASE_URL` | Origem da API central. O app acrescenta `/api/app/v1`; aceita também a URL já terminada em `/api/app/v1` ou em `/api/v1` |
| `APP_ENV` | ambos | `dev` | `dev` / `staging` / `prod` |
| `ENABLE_PUSH` | ambos | `true` | Liga o registro de push |

### Testes e análise

```bash
cd mobile/packages/app_shared && flutter analyze && flutter test   # rede, parser de links, paleta
cd mobile/apps/educa          && flutter analyze lib test && flutter test   # fluxo login global → Meus filhos
cd mobile/apps/whitelabel     && flutter analyze lib test && flutter test   # regressão do WL
```

> `flutter analyze` sem argumentos em `apps/educa` varre `build/` (pods do iOS) e acusa erros que não são do código. Use `lib test`.

## Como o `app_shared` separa os produtos

O `main()` de cada app sobrescreve `productConfigProvider`. O que muda por produto:

| Peça | White Label | App Educa |
|---|---|---|
| Router | `routerProvider` original (splash → login CPF → alunos) | `buildEducaRouter` (`app/router_educa.dart`), criado uma vez e reativo |
| Sessão | token do tenant (`educatudo_access_token`) | conta global: `appeduca_access_token` + `appeduca_refresh_token` |
| `dioProvider` (telas acadêmicas) | `<API_BASE_URL>/api/v1` | `<origem>/api/app/v1/escola` com `X-Vinculo` |
| Tema | `ProductTheme.escolaEduca` | `ProductTheme.appEduca`; cores da escola só dentro do shell escolar |
| Plugins nativos extras | — | `mobile_scanner` (QR) e `app_links` (deep link), só em `apps/educa` |

As telas acadêmicas (`features/home`, `grades`, `finance`…) são as mesmas nos dois apps. Os repositórios continuam chamando `/students`, `/home`, etc. no `dioProvider`; o produto decide a base URL e os headers.

### Clientes HTTP do App Educa

`core/network/app_api_client.dart`:

- `globalDioProvider` — `/api/app/v1/...` com `Authorization: Bearer <global>`.
- `schoolDioProvider` — `/api/app/v1/escola/...` com Bearer global e `X-Vinculo: <uuid>` (lido a cada request).
- Em qualquer um, **401 → `POST /auth/refresh` → repete a chamada uma vez**. Várias chamadas simultâneas disparam um único refresh. Se o refresh for recusado, a sessão local é limpa e o responsável volta para a tela de boas-vindas.

### Fluxo de telas (App Educa)

```text
/splash → /welcome ─┬─ /register
                    └─ /login ── /recover
(com conta) → /home (aluno restaurado)  ou  /students (Meus filhos)
/students → /escolas/descobrir → /escolas/vincular?code=… (marca da escola + CPF/senha ou convite)
/home … (shell escolar com tema da escola, SchoolSwitcher e StudentSwitcher no perfil)
```

- Pastas: `features/global_auth/`, `features/school_discovery/`, `features/vinculos/`.
- Último vínculo/aluno: `appeduca_last_vinculo_id` e `appeduca_last_student_id` (SharedPreferences). Senhas nunca são gravadas.
- Ao trocar de escola, `resetSchoolScopedProviders` (`features/vinculos/presentation/school_scope_reset.dart`) descarta o cache acadêmico. **Ao criar um provider acadêmico novo no `app_shared`, inclua-o ali** (os `family` são chaveados só por `studentId`, que pode repetir entre escolas).

### Deep links e QR Code

Formatos aceitos por `SchoolLinkIntent.parse`:

| Entrada | Exemplo |
|---|---|
| Código digitado | `COLEGIO123` |
| Esquema próprio | `educa://vincular/escola/COLEGIO123` |
| Link web | `https://app.educatudo.com/vincular/escola/COLEGIO123` |
| Convite | `educa://vincular/convite/<token>` ou `...?code=X&invite=<token>` |

- **Android:** `AndroidManifest.xml` do Educa registra `educa://vincular` e `https://app.educatudo.com/vincular` (`autoVerify`). O link https só abre direto no app depois de publicar `/.well-known/assetlinks.json` no domínio. O roteamento automático de deep link do Flutter fica desligado; quem trata é o `app_links`.
- **iOS:** `Info.plist` registra o esquema `educa://`. Universal Links (`https://app.educatudo.com`) exigem o entitlement *Associated Domains* (`applinks:app.educatudo.com`) e o arquivo `apple-app-site-association` no domínio — **pendente**, depende de conta Apple/infra.
- Link recebido antes do login fica guardado e abre a tela de vínculo depois que o responsável entrar.
- QR Code: `mobile_scanner` (câmera). Permissões já declaradas no Educa (`CAMERA`, `NSCameraUsageDescription`). Sem câmera ou sem permissão, a tela mostra a mensagem e o responsável digita o código.

## Cutover

A pasta legado `familia/` foi removida. Código canônico: este workspace. Produto App Educa: `docs/app-educa/`.
