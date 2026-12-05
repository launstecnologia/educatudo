# Contratos da API — App Educa (`/api/app/v1`)

API central do App Educa. Independente do white label (`/api/v1`, que não foi alterado). Código: `backend/config/routes/api_app_v1.php` e `backend/app/API/Controllers/AppV1/`.

## Convenções

- Host: `APP_EDUCA_DOMAIN` (se definido, outro host recebe `404 not_found`). Só abre o banco MASTER; a escola é aberta depois, a partir de um vínculo da conta.
- Sucesso: `{"data": ...}` (+ `meta` opcional). Sem conteúdo: `204`. Erro: `{"error":{"code","message","details?","request_id"}}`. Header `X-Request-Id` em toda resposta.
- Auth: `Authorization: Bearer <access_token>` (JWT HS256, segredo `APP_EDUCA_JWT_SECRET`, TTL 900s, `role=app_educa`).
- Escola: header `X-Vinculo: <uuid do vínculo>` nas rotas `/escola/*`. Sem o header usa o vínculo selecionado na sessão (`POST /context/select`). O `escola_id` **nunca** vem do cliente.
- Chaves JSON em inglês (contrato do client Flutter); tabelas e código PHP em português.

## Autenticação (público, com rate limit)

| Método | Rota | Corpo | Resposta |
|---|---|---|---|
| POST | `/auth/register` | `name,email,password,password_confirmation,accepted_terms,device?` | `201` tokens + `user` |
| POST | `/auth/login` | `email,password,device?` | `200` tokens + `user` |
| POST | `/auth/refresh` | `refresh_token` | `200` novos tokens (rotação) |
| POST | `/auth/logout` | `refresh_token` | `204` |
| POST | `/auth/verify-email` | `email,code` | `200` |
| POST | `/auth/resend-verification` | `email` | `202` |
| POST | `/auth/recover` | `email` | `202` (sempre, não revela se existe) |
| POST | `/auth/reset` | `email,code,password,password_confirmation` | `200` |

Tokens: `{access_token, token_type:"Bearer", expires_in, refresh_token}`.

Erros comuns: `validation_error 422`, `invalid_credentials 401`, `email_already_registered 409`, `account_locked 429`, `account_suspended 403`, `rate_limited 429` (com `Retry-After`), `registration_closed 403`, `email_not_verified 403`, `invalid_refresh_token 401`, `invalid_code 422` (verificação/redefinição), `missing_token`/`invalid_token`/`account_inactive 401` nas rotas autenticadas.

## Conta (JWT)

| Método | Rota | Descrição |
|---|---|---|
| GET | `/me` | Dados da conta (`id,name,email,phone,photo_url,email_verified,status,created_at`) |
| DELETE | `/me` | Pede exclusão (corpo `password`, `reason?`). `202`, executa após a carência |
| POST | `/me/delete/cancel` | Cancela a exclusão pendente |
| POST | `/me/logout-all` | Revoga todas as sessões |

## Escolas e vínculos (JWT)

| Método | Rota | Descrição |
|---|---|---|
| GET | `/vinculos` (alias `/schools`) | Vínculos da conta, cada um com `school` e `students` |
| GET | `/schools/resolve?code=` ou `?invite=` | Identidade pública da escola (`code,name,logo_url,theme,welcome_message,link_methods`) |
| POST | `/schools/link` | Convite: `{invite}`. Código: `{code,cpf,password}` |
| DELETE | `/vinculos/{uuid}` (alias `/schools/{uuid}`) | Remove o próprio vínculo |
| POST | `/context/select` | `{vinculo_id}` fixa o vínculo da sessão |

Vínculo: `{id,status,origin,linked_at,available,school,students}`. Erros: `school_not_found 404`, `invite_invalid` (404 no resolve, 422 no link), `link_failed 422` (CPF/senha não conferem, mensagem única), `link_blocked 403`, `already_linked 409`, `email_not_verified 403` (se exigido), `rate_limited 429`.

## Dispositivos e notificações (JWT)

`PUT /devices/{deviceId}` (`push_token, platform, app_version?`), `DELETE /devices/{deviceId}`, `GET /notifications`, `POST /notifications/{id}/read`. Espelhos em `/escola/devices/*` e `/escola/notifications/*`.

## Contexto da escola (JWT + `X-Vinculo`)

`GET /escola/context` (escola + features + tema + alunos), `/escola/features`, `/escola/theme`, `/escola/students`, `GET /escola/me` e `POST /escola/me/photo`.

Qualquer rota `/escola/*` responde `400 link_required` (sem vínculo informado/selecionado), `404/403` para vínculo que não é da conta, `403 link_inactive` (responsável inativo), `403 school_unavailable` / `not_authorized_by_master` quando a escola não está disponível.

## Espelho das rotas do white label

Sob `/api/app/v1/escola/` as rotas de `docs/API_PAIS_ROTAS_E_CAMPOS.md` / `Mobile*Controller` (alunos, boletim, provas, frequência, financeiro, comunicados, EducaClub, etc.) respondem pelos **mesmos controllers**, com o mesmo formato. Cada grupo passa por um gate de feature: se a feature estiver desligada responde `403 feature_disabled`.

Features: `inicio, boletim, provas, exercicios, jornadas, redacoes, planos_aula, frequencia, ocorrencias, documentos, carteirinha, financeiro, arquivos, comunicados, fale_escola, educaclub, notificacoes`.

A autorização por aluno/responsável continua no `ParentStudentAccessPolicy`, aplicado dentro do tenant.

## Admin da escola (sessão, não é API)

`/admin/configuracoes/aplicativos/app-educa/*`: visão geral (habilitar, código/QR), `/identidade`, `/funcionalidades`, `/convites`, `/vinculos`. Permissão: módulo `app_educa` (Z-Configuração: dev/diretor).
