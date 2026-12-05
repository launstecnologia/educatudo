# Autenticação global — App Educa

## Modelo

- **Conta global** (`app_educa_contas`, MASTER): e-mail + senha (bcrypt). Não guarda CPF, nem `escola_id`, nem `responsavel_id`.
- **Vínculo** (`app_educa_vinculos`): liga conta → (escola, responsável do tenant). Uma conta pode ter vários vínculos (várias escolas, vários filhos).
- **Sessão** (`app_educa_sessoes`): uma por aparelho/login; guarda só o **hash** do refresh token.
- Nenhuma conta é unida a outra por CPF. O CPF só é usado dentro do tenant, na hora de vincular por código.

## Tokens

| Token | Formato | Vida | Observações |
|---|---|---|---|
| access | JWT HS256 | `APP_EDUCA_JWT_TTL` (900s) | `role=app_educa`, `api_version=app-v1`, `user_id`=conta, `session_id`. Segredo exclusivo (`APP_EDUCA_JWT_SECRET` ≥ 32 chars, sem fallback para `JWT_SECRET`) |
| refresh | `"{session_uuid}.{64hex}"` | `APP_EDUCA_REFRESH_TTL` (60 dias) | Rotação a cada uso. Reuso do token anterior revoga a sessão inteira (`refresh_anterior_hash`) |

O JWT do white label é rejeitado aqui e vice-versa (segredo e `api_version` diferentes).

## Fluxo de vínculo

1. `GET /schools/resolve` devolve só a identidade pública (nome, logo, cor). Não expõe `escola_id` nem slug.
2. **Convite**: token de 48 hex, guardado como sha256, uso limitado e com validade. Consumo atômico.
3. **Código da escola**: código + CPF + senha do portal. O sistema abre o tenant da escola do código, busca o responsável pelo CPF e confere a senha com `password_verify`. Mensagem de erro única (não diferencia CPF inexistente de senha errada).
4. A escola pode **revogar** ou **bloquear** um vínculo (admin da escola). Bloqueado não vincula de novo até a escola desbloquear.

## Selecionando a escola em cada requisição

`AppEducaAuthMiddleware` valida o JWT e a sessão. `AppEducaEscolaMiddleware` resolve o vínculo (`X-Vinculo` ou o da sessão), garante que ele pertence à conta autenticada, está ativo e que a escola está disponível, abre o tenant e carrega o responsável. Só então o controller roda.

## Rate limit

Login (por IP e por e-mail+IP), registro, verificação/reenvio de e-mail, recuperação/redefinição, `schools/resolve` e vínculo (por conta, IP e **alvo** escola+CPF, contra adivinhação de senha por muitas contas). Resposta `429` com `Retry-After`.

## Decisões e trade-offs

- `POST /auth/register` responde `409 email_already_registered` (enumeração de e-mail). Mitigado por rate limit por IP. A recuperação de senha **não** revela se o e-mail existe.
- Verificação de e-mail é opcional (`APP_EDUCA_EXIGIR_VERIFICACAO_EMAIL=0` por padrão) até o envio de e-mail estar configurado.
- Tempo constante no login: se a conta não existe, roda um `password_verify` contra um hash fictício.
- Sem CORS: o cliente é o app nativo.

## LGPD

Termos e privacidade aceitos no registro (`app_educa_consentimentos`, com versão). Exclusão: `DELETE /me` com senha, carência `APP_EDUCA_EXCLUSAO_CARENCIA_DIAS` (7), cancelável. O cron `app_educa_lgpd_expurgo.php` executa as vencidas e expurga sessões, códigos, notificações e auditoria antigos.
