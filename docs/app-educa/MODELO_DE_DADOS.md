# Modelo de dados — App Educa (banco MASTER)

Tudo no MASTER, sem FK entre bancos (o dado da escola fica no tenant e é consultado pela conexão da escola). Chaves públicas são `uuid CHAR(36)`. Migrations em `backend/database/migrations/2026_12_05_app_educa_*_master.sql` (cada uma com `_rollback.sql`, idempotentes). Rodar pelo painel Master (`/master/migrations`) ou `php backend/scripts/run_migrations.php`.

| Migration | Tabelas |
|---|---|
| `config` | `app_educa_config_global`, `app_educa_escolas_config` |
| `contas` | `app_educa_contas`, `app_educa_dispositivos`, `app_educa_sessoes`, `app_educa_codigos_verificacao` |
| `vinculos` | `app_educa_convites`, `app_educa_vinculos` |
| `push` | `app_educa_tokens_push`, `app_educa_eventos_notificacao`, `app_educa_push_marcadores` |
| `lgpd` | `app_educa_auditoria`, `app_educa_consentimentos`, `app_educa_solicitacoes_exclusao` |

## Pontos principais

- `app_educa_escolas_config` (1 por escola): `master_autoriza` (padrão 0), `escola_habilita` (padrão 0), `codigo_escola` (único), identidade (`nome_exibicao`, `cor_primaria`, `logo_url`, `mensagem_boas_vindas`), `permite_codigo`, `permite_convite`, `features_master` e `features_escola` (JSON).
- `app_educa_vinculos`: `conta_id`, `escola_id`, `responsavel_id` (id do responsável **no tenant**), `status` (`ativo|pendente|revogado|bloqueado`), `origem` (`convite|codigo_escola|admin`), `revogado_por`. Único por (conta, escola, responsável).
- `app_educa_convites`: só guarda `token_hash` (sha256), `max_usos`, `usos`, `expira_em`, `status`.
- `app_educa_sessoes`: `refresh_hash` e `refresh_anterior_hash` (detecção de reuso).
- `app_educa_push_marcadores`: ponteiro por escola/fonte para a sincronização de push ser idempotente.
- `app_educa_auditoria`: ações administrativas e de vínculo, sem dados sensíveis.
- A conta **não** guarda CPF.

## Disponibilidade de uma escola e de uma feature

Escola: `app_ativo` (global) E `master_autoriza` E `escola_habilita` E escola ativa.
Feature: escola disponível E liberada no mapa global do master E no mapa do master para a escola E ligada pela escola (chave ausente = ligada).

## Retenção

Sessões expiradas (30 dias), notificações (90 dias), auditoria (`APP_EDUCA_AUDITORIA_DIAS`, 365). Rotina: `backend/cron/app_educa_lgpd_expurgo.php`.
