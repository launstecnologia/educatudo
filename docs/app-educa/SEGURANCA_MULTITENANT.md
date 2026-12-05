# Segurança multitenant — App Educa

## Isolamento

- Conta global e vínculos vivem no **master**.
- Dados acadêmicos/financeiros ficam no **tenant**; a API abre o PDO da escola só após validar `X-Vinculo` (uuid) + conta JWT + status ativo + flags Master/escola.
- O client **nunca** informa URL de banco, slug livre ou `escola_id` confiável.

## Tokens

- JWT App Educa: `role=app_educa`, `api_version=app-v1`, secret `APP_EDUCA_JWT_SECRET` (≥32).
- Token do white label (`role=parent`) é rejeitado na API App Educa e vice-versa.
- Refresh com rotação atômica (`WHERE refresh_token_hash = :atual`).

## Produção

- `APP_EDUCA_DOMAIN` obrigatório (fail-closed no bootstrap).
- Rate limit em register/login/resolve/link.
- Sem fusão automática de contas por CPF/e-mail/telefone.

## Checklist APP-015/016

Trocar IDs de aluno/escola no client deve resultar em 403/404 pelo policy e pelo middleware de vínculo.
