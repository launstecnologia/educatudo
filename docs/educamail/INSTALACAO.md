# EducaMail — instalação, variáveis e rollback

Nada aqui foi executado em produção. Siga a ordem.

## 1. Variáveis de ambiente

| Variável | Obrigatória | Uso |
|---|---|---|
| `MASTER_ENCRYPTION_KEY` | sim (já existe) | Base das chaves de cifra e HMAC do EducaMail (HKDF). **Não troque** depois de cadastrar credenciais: elas ficam ilegíveis e os links de descadastro já enviados param de valer. |
| `EDUCAMAIL_TRANSPORTE_SIMULADO` | não (padrão `0`) | `1` = não envia nada, só registra aceite simulado. Ignorada com `APP_ENV=production`. Só para desenvolvimento. |

Credenciais OCI, SMTP e domínios **não** vão no `.env`: são cadastradas no Master e cifradas no banco master. O bloco já está no `backend/.env.example`.

## 2. Migrations

| Arquivo | Banco | Rollback |
|---|---|---|
| `backend/database/migrations/2026_12_06_educamail_master.sql` | master | `2026_12_06_educamail_master_rollback.sql` |
| `backend/database/migrations/2026_12_06_educamail.sql` | cada escola | `2026_12_06_educamail_rollback.sql` |

Aplicar pelo painel **Master › Migrations** (`/master/migrations`): primeiro a master, depois a de tenant. As duas são só criação (`CREATE TABLE IF NOT EXISTS` + seeds `INSERT IGNORE`) e não alteram tabelas existentes.

Ambiente local de desenvolvimento (nunca produção; o script recusa `APP_ENV=production`):

```
docker exec php_app_educatudo php /var/www/html/scripts/aplicar_migration_educamail_local.php
```

## 3. Crons

```
* * * * * /usr/bin/php /caminho/projeto/backend/cron/educamail_worker.php 1 50 >> /caminho/projeto/backend/storage/logs/cron_educamail_saida.log 2>&1
*/5 * * * * /usr/bin/php /caminho/projeto/backend/cron/educamail_reconciliar.php >> /caminho/projeto/backend/storage/logs/cron_educamail_saida.log 2>&1
30 3 * * * /usr/bin/php /caminho/projeto/backend/cron/educamail_retencao.php >> /caminho/projeto/backend/storage/logs/cron_educamail_saida.log 2>&1
```

- Worker: argumentos `slot` (padrão 1) e orçamento em segundos (padrão 50, de 5 a 290). Para mais vazão, adicione `educamail_worker.php 2 50`, `3 50`… — cada slot tem lock próprio e a fila usa `SKIP LOCKED`. Só o slot 1 processa campanhas.
- Log estruturado: `backend/storage/logs/cron_educamail.log`.
- Sem a migration master, os três saem com código 0 sem fazer nada (podem ser instalados antes).

## 4. Ativação

1. Configurar a OCI (`IAM.md`) e cadastrar o provedor no Master (`GUIA_MASTER.md`).
2. Habilitar o módulo `educamail` na escola (Master › Escolas › módulos) e liberar a escola em Master › Integrações › EducaMail › Escolas.
3. A escola configura em `/admin/educamail` (`GUIA_ESCOLA.md`), faz o teste e ativa.
4. Até a escola ficar **ativa**, todos os e-mails dela continuam no SMTP legado sem mudança.

## 5. Rollback

Do mais leve ao mais pesado:

1. **Uma escola volta ao legado**: em `/admin/educamail` › Configuração, "Desativar" (estado sai de `ativo`) ou desligar o módulo no Master. O `EmailService` volta imediatamente ao SMTP antigo. Campanhas em andamento são pausadas; o que já estava na fila é enviado pelo EducaMail (nunca pelos dois caminhos).
2. **Pausa sem voltar ao legado**: Master › EducaMail › Escolas › "Suspender" (por escola; a fila dela fica adiada e, se permitido, só críticos saem pelo remetente institucional) ou, para todas, comentar a linha do `educamail_worker.php` no crontab (a fila acumula e retoma quando o cron volta). Use o passo 1 se precisar que o legado volte a enviar.
3. **Remover tudo**: desligar o módulo em todas as escolas, remover os crons e rodar os rollbacks pelo painel de migrations (tenant primeiro, depois master). **Apaga** histórico, modelos, campanhas, supressões e descadastros do EducaMail — exporte antes se precisar guardar (os descadastros são prova de opt-out). Anexos em `backend/storage/educamail/<slug-da-escola>/anexos/` não são apagados pelo SQL.

Nenhum recurso OCI (domínio, DKIM, sender) é apagado pelo EducaTudo; remova no console se quiser.
