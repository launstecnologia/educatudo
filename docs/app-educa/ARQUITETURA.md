# Arquitetura — App Educa / Mobile workspace

**Versão:** 1.0 (Fase 1)  
**Data:** 2026-12-05  
**Decisão estrutural:** Opção A — package compartilhado + dois apps

---

## Visão geral

```text
mobile/
├── packages/app_shared/     # Features, core, design system
├── apps/whitelabel/         # App White Label (single-tenant por build)
└── apps/educa/              # App Educa (multiescola — evolução nas fases 2+)
```

Os dois apps dependem de `app_shared` e sobrescrevem `productConfigProvider` no `main()`.

| App | ID Android/iOS | Prefixo storage | Firebase |
|---|---|---|---|
| White Label | `br.com.escolaeduca.pais` | `educatudo_` | Projeto da escola (WL) |
| App Educa | `com.educatudo.appeduca` | `appeduca_` | Projeto próprio (a configurar) |

---

## Camadas no `app_shared`

| Camada | Conteúdo |
|---|---|
| `lib/app/` | Shell (`PaisApp`), router, bottom nav |
| `lib/core/config/` | `AppConfig`, `ProductConfig`, chaves locais |
| `lib/core/network/` | Dio + interceptor Bearer |
| `lib/core/storage/` | Token seguro |
| `lib/core/push/` | FCM / local notifications |
| `lib/core/school/` | Branding via `/status` (ainda pouco wireado na UI) |
| `lib/features/*` | Módulos acadêmicos e de comunicação |

---

## Produto (`ProductConfig`)

Cada binário instala identidade e chaves **antes** do `runApp`:

1. `LocalProductKeys.install(product)`
2. `productConfigProvider.overrideWithValue(product)`

O white label mantém as chaves históricas (`educatudo_access_token`, etc.) para não derrubar sessões publicadas.

---

## Modelo de tenant (estado atual)

| App | Resolução de escola |
|---|---|
| White Label | `API_BASE_URL` em compile-time (1 host = 1 tenant) |
| App Educa | Conta global + `X-Vinculo` em `/api/app/v1/escola/*` (API + client). Ver `CONTRATOS_API.md` |

A API tenant `/api/v1/*` permanece a superfície acadêmica do white label. A API central é `/api/app/v1/*`.

---

## O que NÃO mudou no white label

- Application ID / Bundle ID
- Fluxo de login CPF + senha no tenant
- Superfície de features
- Prefixo de storage histórico

---

## Próximas camadas (fases seguintes)

- Conta Global Educa + tabelas master
- School discovery (QR / código / convite)
- Troca de contexto escola/aluno com credencial escopada
- Tema dinâmico wireado após seleção de escola
- Push central com credenciais separadas

---

## Cutover

A pasta `familia/` foi removida em 2026-12-05. Código canônico: `mobile/`.  
Backup local do cutover: `/tmp/familia-backup-cutover-20261205.tar.gz` (máquina do desenvolvedor).
