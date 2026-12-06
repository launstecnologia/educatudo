# 📅 Scripts de Cron Job - EducaTudo

Este diretório contém scripts que devem ser executados periodicamente via cron job.

## 🔧 Scripts Disponíveis

### 1. `atualizar_status_jornadas.php`

Atualiza automaticamente o status das jornadas baseado nas datas de início e fim.

**O que faz:**
- Calcula o status de cada jornada baseado na data atual:
  - **Aguardando**: quando a data atual < data_inicio
  - **Em Andamento**: quando a data atual está entre data_inicio e data_fim
  - **Concluído**: quando a data atual > data_fim
- Atualiza o campo `estrutura` (JSON) com o status calculado

**Frequência recomendada:** Diariamente às 00:00 ou a cada hora

### 2. `llm_usage_daily.php`

Registro diário de custos de IA: lê do banco as conversas e mensagens de IA do dia anterior, estima tokens e custo, e registra/atualiza em `llm_usage_log`.

**O que faz:**
- Processa a data do **dia anterior** (quando roda à meia-noite, processa o dia que acabou)
- Lê `professor_ai_mensagens` (chat professor) e `mensagens_chat` (is_ia=1, chat aluno/Tudinha) daquela data
- Estima tokens e custo por mensagem e insere em `llm_usage_log` com `source = 'computed'`
- Remove registros `computed`/`backfill` daquela data antes de reinserir (evita duplicar)

**Frequência recomendada:** Diariamente às 00:00

**Exemplo de cron (meia-noite):**
```
0 0 * * * /usr/bin/php /caminho/para/projeto/cron/llm_usage_daily.php
```

**Testar com data específica (CLI):**
```bash
php cron/llm_usage_daily.php 2026-02-05
```

**Logs:** `storage/logs/llm_usage_daily_YYYY-MM-DD.log`

### 2b. `master_dashboard_kpis.php`

Agrega KPIs do painel Master (logins bem-sucedidos, jornadas/provas criadas, uso por módulo) de todos os tenants e grava snapshot em `master_dashboard_kpis` / `master_dashboard_kpis_escolas` no banco master.

**O que faz:**
- Itera escolas ativas via `CronMultiTenantHelper`
- Conta `alunos_sessoes_acesso` com gap de 10 min entre logins do mesmo aluno (reentradas próximas não contam), `jornadas`, `provas`
- Proxy de uso: alunos distintos em jornadas, provas, redações, AVA e Tudinha
- Upsert no master (dashboard não consulta N bancos em tempo real)

**Frequência recomendada:** Diariamente às 00:00

```
0 0 * * * /usr/bin/php /caminho/projeto/src/cron/master_dashboard_kpis.php >> /caminho/projeto/src/storage/logs/cron_master_dashboard_kpis.log 2>&1
```

**Rodar manualmente:** `php src/cron/master_dashboard_kpis.php`

**Pré-requisito:** migration master `2026_07_09_master_dashboard_kpis_master.sql`

**Logs:** `storage/logs/cron_master_dashboard_kpis.log`

### 2c. `asaas_cancelar_pendentes.php`

Cancela no Asaas (`DELETE /v3/payments/{id}`) as compras de TudiCoins com status `pending` há mais de **1 hora** e marca `compras_creditos.status = cancelled`. O aluno precisa gerar um novo QR para comprar de novo.

**O que faz:**
- Lê API key do Master (`asaas_master_config`)
- Itera escolas ativas (tenant via `MasterTenantConnection`)
- Busca `pending` com `created_at` ≥ 1h
- Se já estiver pago no Asaas, **não cancela** (deixa o reconcile creditar)
- Sem `asaas_payment_id`: só marca `cancelled` no banco

**Frequência recomendada:** a cada 15 minutos

```
*/15 * * * * /usr/bin/php /caminho/projeto/src/cron/asaas_cancelar_pendentes.php >> /caminho/projeto/src/storage/logs/cron_asaas_cancelar_pendentes.log 2>&1
```

**Rodar manualmente:**
```bash
php src/cron/asaas_cancelar_pendentes.php
php src/cron/asaas_cancelar_pendentes.php 60   # minutos (opcional)
```

**HTTP (mesma key do reconcile):**
```
GET /master/asaas/cancelar-pendentes-cron?key=ASAAS_RECONCILE_KEY&minutos=60
```

**Logs:** `storage/logs/cron_asaas_cancelar_pendentes.log`

### 2d. `process_ai_jobs.php`

Processa a fila `ai_jobs` de cada escola (até 5 jobs por tenant por execução) e grava histórico no banco master (`cron_execucoes` / `cron_execucoes_escolas`).

**O que faz:**
- Itera escolas ativas via `CronMultiTenantHelper::runWithReport`
- Chama `AIJobService::processNext()` e `cleanup()`
- Registra início/fim, escolas OK/erro/puladas e jobs processados

**Frequência recomendada:** a cada minuto

```
* * * * * /usr/bin/php /caminho/projeto/backend/cron/process_ai_jobs.php >> /caminho/projeto/backend/storage/logs/ai_jobs_cron.log 2>&1
```

### 2d-2. `process_master_jobs.php`

Processa a fila `fila_jobs_master` (jobs longos do painel Master, hoje: clonar escola + dump/restore do banco).

**Frequência recomendada:** a cada minuto

```
* * * * * /usr/bin/php /caminho/projeto/backend/cron/process_master_jobs.php >> /caminho/projeto/backend/storage/logs/master_jobs_cron.log 2>&1
```

**Pré-requisito:** migration master `2026_09_16_fila_jobs_master.sql`

O painel também tenta disparar o worker em background ao enfileirar. O cron é a garantia se o `exec()` estiver desabilitado.

**Logs:** `storage/logs/master_jobs_cron.log`

### 2e. `presenca_corte.php`

Gestão de Presença: após o horário de corte da 1ª aula da turma, marca falta nos alunos sem entrada no dia e recalcula `faltas_lancamentos` dos eventos de origem Diário (se a escola ligou a consolidação).

**Frequência recomendada:** a cada 15 minutos no horário escolar

```
*/15 6-20 * * 1-6 /usr/bin/php /caminho/projeto/backend/cron/presenca_corte.php >> /caminho/projeto/backend/storage/logs/presenca_corte.log 2>&1
```

**Pré-requisito:** migration master `2026_08_10_cron_execucoes_master.sql`

**Painel:** Master → **Fila IA** (`/master/fila-ia`) — fila multi-escola + detalhe do job (aluno/professor) + histórico do cron.

**Logs:** `storage/logs/ai_jobs_cron.log` + tabelas `cron_execucoes*`

### 2f. `app_educa_push_sincronizar.php` e `app_educa_lgpd_expurgo.php`

App Educa (aplicativo multi-escola dos responsáveis). Só tocam em escolas com o app autorizado e habilitado.

- `app_educa_push_sincronizar.php`: copia a fila de push dos responsáveis (tenant) para as notificações da conta (master) e envia o FCM pendente. Idempotente.
- `app_educa_lgpd_expurgo.php`: executa exclusões de conta vencidas (após a carência), expira convites e expurga sessões, notificações e auditoria antigas.

```
* * * * * /usr/bin/php /caminho/projeto/backend/cron/app_educa_push_sincronizar.php >> /caminho/projeto/backend/storage/logs/cron_app_educa_push.log 2>&1
30 3 * * * /usr/bin/php /caminho/projeto/backend/cron/app_educa_lgpd_expurgo.php >> /caminho/projeto/backend/storage/logs/cron_app_educa_lgpd.log 2>&1
```

**Pré-requisito:** migrations master `2026_12_05_app_educa_*_master.sql`. Docs: `docs/app-educa/CONFIGURACAO_MASTER.md`.

### 2g. EducaMail (`educamail_worker.php`, `educamail_reconciliar.php`, `educamail_retencao.php`)

Envio de e-mail das escolas pela OCI Email Delivery. Só tocam em escolas com o módulo `educamail` habilitado; sem a migration master aplicada, encerram sem fazer nada.

- `educamail_worker.php [slot] [segundos]`: campanhas (slot 1) e envio da fila com justiça entre escolas. Pode rodar mais de um slot em paralelo.
- `educamail_reconciliar.php`: verificação DNS/OCI, approved senders, coleta do OCI Logging e conciliação de entrega, importação da lista de supressão.
- `educamail_retencao.php`: retenção e minimização de dados.

```
* * * * * /usr/bin/php /caminho/projeto/backend/cron/educamail_worker.php 1 50 >> /caminho/projeto/backend/storage/logs/cron_educamail_saida.log 2>&1
*/5 * * * * /usr/bin/php /caminho/projeto/backend/cron/educamail_reconciliar.php >> /caminho/projeto/backend/storage/logs/cron_educamail_saida.log 2>&1
30 3 * * * /usr/bin/php /caminho/projeto/backend/cron/educamail_retencao.php >> /caminho/projeto/backend/storage/logs/cron_educamail_saida.log 2>&1
```

**Pré-requisito:** migrations `2026_12_06_educamail_master.sql` e `2026_12_06_educamail.sql`. Log próprio: `storage/logs/cron_educamail.log`. Docs: `docs/educamail/INSTALACAO.md`.

## ⚙️ Como Configurar o Cron Job

### Opção 1: Via cPanel

1. Acesse o cPanel do seu servidor
2. Vá em **Cron Jobs** ou **Agendador de Tarefas**
3. Adicione um novo cron job com as seguintes configurações:

```
Frequência: Diariamente
Hora: 00:00
Comando: /usr/bin/php /caminho/completo/para/projeto/cron/atualizar_status_jornadas.php
```

**Exemplo de caminho completo:**
```
/usr/bin/php /home/usuario/public_html/educatudo/cron/atualizar_status_jornadas.php
```

### Opção 2: Via SSH (Linha de Comando)

1. Acesse o servidor via SSH
2. Execute o comando:
```bash
crontab -e
```

3. Adicione uma das seguintes linhas:

**Para executar diariamente às 00:00:**
```
0 0 * * * /usr/bin/php /caminho/completo/para/projeto/cron/atualizar_status_jornadas.php >> /caminho/completo/para/projeto/storage/logs/cron_output.log 2>&1
```

**Para executar a cada hora:**
```
0 * * * * /usr/bin/php /caminho/completo/para/projeto/cron/atualizar_status_jornadas.php >> /caminho/completo/para/projeto/storage/logs/cron_output.log 2>&1
```

**Para executar a cada 6 horas:**
```
0 */6 * * * /usr/bin/php /caminho/completo/para/projeto/cron/atualizar_status_jornadas.php >> /caminho/completo/para/projeto/storage/logs/cron_output.log 2>&1
```

### Opção 3: Via URL (Web Cron)

Se o servidor não permitir cron jobs, você pode usar um serviço de web cron:

1. Acesse serviços como:
   - https://cron-job.org
   - https://www.easycron.com
   - https://www.setcronjob.com

2. Configure uma URL para chamar:
```
https://seudominio.com/educatudo/cron/atualizar_status_jornadas.php
```

3. Configure a frequência desejada

## 📊 Logs

Os logs são salvos em:
```
storage/logs/cron_jornadas.log
```

Cada execução registra:
- Data e hora da execução
- Total de jornadas processadas
- Status de cada jornada atualizada
- Resumo final com contadores

## 🔍 Verificar se o Cron está Funcionando

1. Execute manualmente o script:
```bash
php cron/atualizar_status_jornadas.php
```

2. Verifique os logs:
```bash
tail -f storage/logs/cron_jornadas.log
```

3. Verifique no banco de dados se o campo `estrutura` foi atualizado com `status_jornada`

## ⚠️ Notas Importantes

- O script atualiza apenas jornadas com status 'ativa' ou 'pausada'
- Jornadas sem datas (data_inicio ou data_fim) são ignoradas
- O status é calculado baseado na data atual do servidor (timezone: America/Sao_Paulo)
- O script é seguro para executar múltiplas vezes (idempotente)

## 🛠️ Solução de Problemas

### Erro: "Database connection failed"
- Verifique as credenciais em `config/app.php`
- Verifique se o banco de dados está acessível

### Erro: "Permission denied"
- Verifique as permissões do arquivo:
```bash
chmod +x cron/atualizar_status_jornadas.php
```

### Cron não está executando
- Verifique se o caminho do PHP está correto:
```bash
which php
```
- Verifique os logs do cron:
```bash
grep CRON /var/log/syslog
```
### Resumo do Dashboard (Jornadas)

Para evitar consultas pesadas a cada acesso do dashboard admin, o resumo de jornadas pode ser pré-calculado 2x ao dia:

```bash
0 0,12 * * * /usr/bin/php /caminho/para/projeto/src/cron/dashboard_jornadas_resumo.php >> /caminho/para/projeto/src/storage/logs/cron_dashboard_jornadas_resumo.log 2>&1
```


---

## finance_regua.php — régua de cobrança do financeiro

Envia lembrete, boleto e cobrança (WhatsApp pelo EducaConnect, SMS pela KingSMS e e-mail) conforme Financeiro > Configurações > Régua de cobrança. Só age nas escolas com a régua ligada. Rodar 1x por dia em horário comercial (`0 9 * * *`): o responsável recebe a mensagem na hora do cron. Pelo Master > Crons, a expressão é `0 9 * * *`.

O `finance_daily.php` (00:05) continua cuidando de parcelas vencidas e débito automático, sem enviar mensagens.

---

## Crons gerenciados pelo Master (Master > Crons)

O agendamento e o liga/desliga dos scripts ficam no banco master (tabela `cron_jobs`, migration `2026_12_06_cron_jobs_master.sql`) e são editados na tela **Master > Crons**.

Um único cron no servidor dispara tudo, a cada minuto:

```
* * * * * /usr/bin/php /caminho/projeto/backend/cron/executar_agendados.php >> /caminho/projeto/backend/storage/logs/executar_agendados.log 2>&1
```

- Cada job roda em processo próprio, com trava (não sobrepõe a execução anterior do mesmo script), timeout (`timeout_min`) e status gravado na tela (`ok`, `erro`, `timeout`).
- Job desligado não roda, nem pelo horário nem por "Executar agora".
- Job sem expressão só roda por "Executar agora".
- **Adicionar:** escolhe um script de `cron/` que ainda não tem agendamento. Entra desligado, a não ser que "Ligar ao cadastrar" esteja marcado. `index.php`, `executar_agendados.php` e `restore.php` não aparecem na lista.
- **Excluir:** remove só o agendamento da tabela. O arquivo do script continua no servidor e pode ser cadastrado de novo. Não exclui enquanto o script estiver rodando. Também apaga o histórico de execuções dele.
- **Ver logs** (Master > Crons > Ver logs): mostra as últimas 30 execuções (início, fim, duração, se foi agendado ou manual, status e código de saída) e as últimas 200 linhas do log do script, `storage/logs/cron_<nome>.log`. O histórico fica na tabela `cron_jobs_execucoes` (migration `2026_12_06_cron_jobs_execucoes_master.sql`), com no máximo 200 execuções por cron.
- Se um disparo não aparece no histórico, o dispatcher não rodou naquele minuto: confira o crontab do servidor e o log `storage/logs/executar_agendados.log`.
- Requer a função `exec()` habilitada no PHP do servidor.

**Migração do crontab (fazer uma vez):**
1. Aplicar as migrations `2026_12_06_cron_jobs_master.sql` e `2026_12_06_cron_jobs_execucoes_master.sql` em Master > Migrations.
2. Conferir na tela Crons a expressão de cada script contra o crontab atual do servidor. Os scripts `bancario_fila`, `educaconnect_enviar`, `educaconnect_receber`, `backup` e `send_metrics` não têm horário documentado: preencha antes de tirar as linhas antigas.
3. Adicionar a linha do `executar_agendados.php` e **remover** as linhas antigas dos demais scripts. Manter as duas ao mesmo tempo faz o script rodar em dobro.

Se a tabela `cron_jobs` for removida (rollback), os scripts voltam a depender só do crontab do servidor.
