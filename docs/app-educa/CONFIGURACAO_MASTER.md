# Configuração do App Educa — Master e deploy

## 1. Variáveis de ambiente (`backend/.env`, modelo em `.env.example`)

| Variável | Obrigatória | Descrição |
|---|---|---|
| `APP_EDUCA_JWT_SECRET` | sim | ≥ 32 chars. `openssl rand -hex 32`. Sem isso a API responde erro |
| `APP_EDUCA_DOMAIN` | produção | Host da API (ex.: `app.educatudo.com`). Também monta o link web de convite |
| `APP_EDUCA_JWT_TTL` / `APP_EDUCA_REFRESH_TTL` | não | 900s / 60 dias |
| `APP_EDUCA_FCM_PROJECT_ID` / `APP_EDUCA_FCM_SERVICE_ACCOUNT_PATH` | push | Se vazios, usa `FIREBASE_*` |
| `APP_EDUCA_EXCLUSAO_CARENCIA_DIAS` / `APP_EDUCA_AUDITORIA_DIAS` | não | 7 / 365 |
| `APP_EDUCA_EXIGIR_VERIFICACAO_EMAIL` | não | `1` exige e-mail verificado (precisa de `MAIL_*`) |

`MULTI_TENANT=true` é obrigatório. No servidor, apontar o domínio para o mesmo Nginx/PHP-FPM e rodar `composer dump-autoload -o` (namespace novo `App\Modulos\AppEduca`).

## 2. Migrations

Painel Master → Migrations, ou `php backend/scripts/run_migrations.php`. Ordem: `config`, `contas`, `vinculos`, `push`, `lgpd`.

## 3. Painel Master

- `/master/app-educa`: configuração global (app ativo, cadastro aberto, versões de termos/privacidade, features liberadas no global) e lista de escolas com o botão de autorizar.
- `/master/escolas/{id}/aplicativos` (card "Aplicativos" no hub da escola): autorizar ou revogar, limitar features por escola.

## 4. Ligando uma escola

1. Master autoriza a escola (`master_autoriza=1`).
2. Admin da escola (dev/diretor) entra em `/admin/configuracoes/aplicativos/app-educa`, habilita e ajusta identidade e funcionalidades. Ao habilitar pela primeira vez gera o código da escola.
3. A escola divulga o código/QR ou cria convites individuais.

Nenhuma escola usa o App Educa por padrão (as duas flags nascem em 0).

## 5. Crons

```
* * * * *  php backend/cron/app_educa_push_sincronizar.php   # push: tenant -> master -> FCM
30 3 * * * php backend/cron/app_educa_lgpd_expurgo.php       # exclusões vencidas + retenção
```

## 6. Testes manuais rápidos

```bash
B=http://localhost:8000/api/app/v1
curl -s -X POST $B/auth/register -H 'Content-Type: application/json' \
  -d '{"name":"Maria","email":"maria@teste.com","password":"Senha1234","password_confirmation":"Senha1234","accepted_terms":true}'
curl -s -X POST $B/auth/login -H 'Content-Type: application/json' -d '{"email":"maria@teste.com","password":"Senha1234"}'
TOKEN=...   # access_token
curl -s "$B/schools/resolve?code=ABCD2345" -H "Authorization: Bearer $TOKEN"
curl -s -X POST $B/schools/link -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"code":"ABCD2345","cpf":"000.000.000-00","password":"senha-do-portal"}'
curl -s $B/vinculos -H "Authorization: Bearer $TOKEN"
curl -s $B/escola/context -H "Authorization: Bearer $TOKEN" -H "X-Vinculo: <uuid>"
```

Verificações de isolamento: com o vínculo de uma escola, nunca aparecer dado de outra; vínculo revogado/bloqueado devolve 403; feature desligada devolve `403 feature_disabled`; o white label (`/api/v1`) segue funcionando igual.
