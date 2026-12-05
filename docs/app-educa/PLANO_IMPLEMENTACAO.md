# Plano de implementação — App Educa (pós-Fase 0)

**Data:** 2026-12-05  
**Base factual:** `AUDITORIA_APP_WHITELABEL.md`  
**Regra:** não executar todas as fases de uma vez; avançar com validação.

---

## Decisão estrutural recomendada (Fase 1)

### Opção A — adotada (2026-12-05)

Workspace Flutter com package compartilhado + dois apps:

```text
mobile/
├── packages/app_shared/
├── apps/whitelabel/     # App White Label
└── apps/educa/          # App Educa
```

`familia/` permanece como snapshot legado até cutover. IDs de loja do white label **não mudam**.

---

## Arquivos a criar (visão por fase)

### Fase 0 (feito)

- `docs/app-educa/AUDITORIA_APP_WHITELABEL.md`
- `docs/app-educa/SPEC_APP_EDUCA.md`
- `docs/app-educa/STATUS_IMPLEMENTACAO.md`
- `docs/app-educa/PLANO_IMPLEMENTACAO.md`

### Fase 1 — variante App Educa

- Shell do App Educa (`apps/educa/` ou `familia_educa/`)
- `android`/`ios` com `com.educatudo.appeduca`
- Entry points / config (`AppConfig` Educa, tema global)
- Docs: `BUILD_ANDROID.md`, `BUILD_IOS.md` (esqueleto)
- Atualização de `LEIA.md` / regras Flutter se paths mudarem

### Fases 2–4 — Master + dados

- Migrations `*_master.sql` + `_rollback.sql` (tabelas `app_*`)
- Controllers/Services Master e/ou Admin: seção **Aplicativos**
- Views admin/master (trilha PHP)
- Docs: `MODELO_DE_DADOS.md`, `CONFIGURACAO_MASTER.md`

### Fases 3–11 — API central + auth global

- Rotas novas em `backend/config/routes/` (prefixo `/api/app/v1`)
- Controllers/Services de conta global, links, contexto
- **Sem** alterar contrato tenant `/api/v1` usado pelo white label
- Docs: `CONTRATOS_API.md`, `AUTENTICACAO_GLOBAL.md`, `ARQUITETURA.md`

### Fases 5–10 — app Educa (features novas)

- GlobalAuth, SchoolDiscovery, SchoolSwitcher, StudentSwitcher
- Deep links / App Links / Universal Links
- Tema dinâmico wireado (evoluir `SchoolConfig` morto)
- Docs: `GUIA_DO_RESPONSAVEL.md`

### Fases 12–16 — push, admin escola, lojas, LGPD

- Credenciais Firebase/APNs **separadas** do white label
- Painel Configurações → Aplicativos → App Educa
- Docs: `NOTIFICACOES_PUSH.md`, `GUIA_DA_ESCOLA.md`, `PUBLICACAO_LOJAS.md`, `ROLLBACK.md`

### Fases 14–17 — segurança e testes

- Rate limit, auditoria, anti-IDOR, isolamento de cache
- Suíte APP-001…030 + regressão white label (APP-025)
- Docs: `SEGURANCA_MULTITENANT.md`, `TESTES.md`

---

## Arquivos a modificar (principais)

| Área | Arquivos / pastas | Cuidado |
|---|---|---|
| Flutter WL | `familia/lib/**` só se extrair shared | Não mudar IDs de loja |
| Contexto Cursor | `.cursor/contexto/LEIA.md` | Paths da trilha Flutter |
| Rotas PHP | `backend/config/routes/*.php` | Somente rotas **novas** app/v1 + admin |
| Master/Admin UI | Views Master + Admin Configurações | Feature default off |
| FeatureGate / permissões | matriz admin, se aplicável | Master manda |
| CI | `.github/workflows/*` | Incluir `flutter test` no shared |
| Docs família | playbooks WL | Não misturar fichas App Educa |

---

## Componentes reutilizados (do white label)

- Features: home, notas, boletim, provas, exercícios, jornadas, redação, planos, presença, ocorrências, documentos, carteirinha, financeiro, arquivos, mural, comunicados/chat, calendário, EducaClub, notificações in-app
- Core: Dio/`ApiClient`, secure storage, push service (com config por app)
- Shell de navegação autenticada (adaptar switchers)
- Esboço `SchoolConfig` / `GET /status` (precisa ser wireado)

**Não reutilizar como está:** login CPF direto como única identidade; `API_BASE_URL` fixo; tema/assets Escola Educa; seleção de aluno só em memória.

---

## Migrations necessárias (conceitual — Fase 4)

No **master** (nomes sujeitos a nomenclatura PT do projeto):

| Conceito SPEC | Finalidade |
|---|---|
| usuários globais | identidade do responsável |
| settings por escola | App Educa on/off + branding + features |
| links escola↔conta | vínculo + status + origem |
| convites | token, validade, uso |
| sessões / devices / push | auth e notificações globais |
| audit / consents | LGPD e auditoria |

Tenant: reutilizar `responsaveis`, `alunos_responsaveis`, `mobile_*`. Evitar replicar notas/boletos no master.

---

## Impactos no white label

| Impacto | Mitigação |
|---|---|
| Extração de shared | Extrair com testes; APP-025 obrigatório |
| Novas rotas API | Namespace `/api/app/v1` separado |
| Migrations master | Não tocar schema tenant sem necessidade |
| Admin “Aplicativos” | Default: WL inalterado; App Educa desligado |
| Push/Firebase | Projetos/credenciais separados |

---

## Riscos técnicos (priorizados)

1. Clone permanente sem shared → divergência.
2. Troca de tenant no client sem gateway seguro → vazamento / IDOR.
3. Fusão indevida de contas por CPF.
4. Cache/push sem chave por escola/aluno.
5. Branding “dinâmico” aparentemente pronto (`SchoolConfig`) mas não usado.
6. Refresh token não implementado no client atual.
7. Deep link pós-install sem preservação de contexto.
8. CI sem Flutter.

---

## Estratégia de rollback

| Camada | Rollback |
|---|---|
| App Educa loja | Despublicar/pausar release; WL intacto |
| Feature flag Master | Desabilitar App Educa por escola / global |
| Migrations | `_rollback.sql` correspondente; preservar registros |
| Shared package | Pin de versão; WL pode buildar com commit anterior |
| API `/api/app/v1` | Desligar rotas sem remover `/api/v1` |

Documento detalhado futuro: `ROLLBACK.md`.

---

## Critérios de aceite por fase (resumo)

| Fase | Aceite mínimo |
|---|---|
| 0 | Auditoria factual + gaps documentados |
| 1 | Build App Educa com ID próprio; WL builda e sobe como antes |
| 2 | Escola configura modalidades; default off para App Educa |
| 3–4 | Conta global + tabelas master com rollback |
| 5–7 | QR/código/convite; vínculo no servidor; recovery pós-reinstall |
| 8–9 | Multi escola/aluno; tema dinâmico no contexto escolar |
| 10–11 | Features WL via contexto; API central com escopo |
| 12–13 | Push cross-escola; painel admin |
| 14–15 | Anti-IDOR; LGPD; exclusão sem apagar acadêmico |
| 16–18 | Lojas; APP-001…030; piloto gradual |

---

## Ordem imediata proposta

1. **Validar** `AUDITORIA_APP_WHITELABEL.md` (aceite Fase 0).
2. Escolher **Opção A ou B** para a estrutura da Fase 1.
3. Validar disponibilidade de `com.educatudo.appeduca`.
4. Só então implementar Fase 1 (sem Master/API global ainda).

---

## Fora de escopo até a fase correspondente

- Conta global, migrations, painel Aplicativos, deep links, push central, publicação App Educa.
- Qualquer mudança de `applicationId` / bundle do white label.
)
