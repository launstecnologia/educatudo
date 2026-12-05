# SPEC — App Educa Multiescola

**Versão:** 1.0  
**Produto:** App Educa  
**Plataforma:** EducaTudo  
**Arquitetura:** Monólito modular  
**Distribuição:** Android e iOS  
**Status:** Aprovada para execução faseada  
**Documento irmão:** `AUDITORIA_APP_WHITELABEL.md` (Fase 0)

Este arquivo é a cópia canônica da SPEC 1.0 no repositório. O detalhamento integral das fases 0–18, critérios de aceite e testes APP-001…030 permanece vigente conforme o pedido de produto; abaixo está o índice operacional ligado ao código auditado.

---

## 1. Objetivo

Criar o **App Educa**, a partir do white label de responsáveis, permitindo várias instituições em um único app nas lojas, com identidade dinâmica, autenticação centralizada e múltiplos alunos — **sem** recompilar ao incluir escola já suportada funcionalmente.

## 2. Regras obrigatórias (resumo)

- Preservar o white label e seus identificadores publicados.
- Preservar APIs tenant `/api/v1/*`.
- Reaproveitar telas/serviços; evitar duplicação de regras.
- Manter monólito modular e isolamento de bancos por escola.
- Não habilitar App Educa automaticamente para todas as escolas.
- Não unificar contas só por CPF/e-mail/telefone.
- CPF não serve sozinho como prova de identidade.

## 3. Identificação proposta (Fase 1)

| Propriedade | Valor |
|---|---|
| Nome comercial | App Educa |
| Android Application ID | `com.educatudo.appeduca` |
| iOS Bundle Identifier | `com.educatudo.appeduca` |
| Modelo | Multiescola |
| Identidade inicial | App Educa |
| Identidade autenticada | Dinâmica por instituição |

**Pré-requisito:** validar disponibilidade nos consoles das lojas antes de fixar.

White label atual (não alterar): `br.com.escolaeduca.pais`.

## 4. Estrutura conceitual adaptada ao Flutter real

A auditoria mostra um único app em `familia/` sem flavors. Adaptação recomendada:

```text
mobile/   (ou raiz do repo, evolução de familia/)
├── packages/app_shared/     # Components, Features, Services, DesignSystem
├── apps/whitelabel/         # Config single-tenant (hoje: familia/)
└── apps/educa/              # Config + GlobalAuth + SchoolDiscovery + Switchers
```

Clone temporário `familia_educa` só é aceitável como **ponte**, com plano de unificação no shared package.

## 5. Fases (índice)

| Fase | Nome | Dependência |
|---|---|---|
| 0 | Auditoria | — |
| 1 | Variante App Educa | 0 |
| 2 | Configuração Master | 0 |
| 3 | Conta Global Educa | 2 (flags) |
| 4 | Modelo de dados central | 3 |
| 5 | Identificação da escola | 4 |
| 6 | Primeiro acesso | 3–5 |
| 7 | Persistência de vínculos | 4–6 |
| 8 | Multi escola/aluno | 7 |
| 9 | Identidade visual dinâmica | 2 + 8 |
| 10 | Reuso de funcionalidades WL | 1 + 8 |
| 11 | API central `/api/app/v1` | 3–4 |
| 12 | Notificações centralizadas | 11 |
| 13 | Painel admin escola | 2 + 4 |
| 14 | Segurança multitenant | 11+ |
| 15 | LGPD | 3+ |
| 16 | Publicação lojas | 1+ |
| 17 | Testes APP-001…030 | contínuo |
| 18 | Implantação gradual | 14–17 |

## 6. Tabelas conceituais (master)

Avaliar no `educa_master` (nomes finais após convenções do projeto):

- `app_global_users`
- `app_school_settings`
- `app_school_links`
- `app_school_invites`
- `app_global_sessions`
- `app_global_devices`
- `app_push_tokens`
- `app_notification_events`
- `app_audit_logs`
- `app_user_consents`

Toda migration com `_rollback.sql`. Dados acadêmicos **permanecem no tenant**.

## 7. API central (proposta — ajustar pós-auditoria)

Prefixo sugerido: `/api/app/v1/*` no monólito.

Auth global, schools (resolve/link), students, context (features/theme), devices, notifications, exclusão de conta.

Credencial acadêmica: escopo restrito à escola + permissões; nunca URL/banco livres do client.

## 8. Regra de disponibilidade de feature

```text
Master autoriza
  E escola habilita
  E responsável tem permissão
  E aluno tem vínculo válido
  E funcionalidade existe no app
```

## 9. Critérios de aceite final

White label intacto; build independente do App Educa; escola habilitável sem recompilar; multi-escola e multi-filho; vínculos recuperáveis após reinstall/troca de aparelho; tema dinâmico; push cross-escola; isolamento; testes de segurança; docs atualizadas.

## 10. Documentação obrigatória

Ver pasta `docs/app-educa/` e `STATUS_IMPLEMENTACAO.md`.

## 11. Instrução de execução

Começar exclusivamente pela Fase 0. Implementar progressivamente. Não marcar fase concluída sem validação. Atualizar `STATUS_IMPLEMENTACAO.md` após cada fase.
)