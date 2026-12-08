# Mapa de infraestrutura em tempo real

Tela do Master em `/master/infraestrutura` (menu **Infraestrutura**). Mostra o caminho de um pedido, de ponta a ponta, atualizado a cada 2 segundos:

```
Visitantes ──https──▶ Cloudflare ──origem──▶ VM OCI [ Nginx ─▶ PHP-FPM ─▶ Redis ]
     │                                                     │
     └──wss──▶ Presença (ws-server)                        ├──sql──▶ MySQL gerenciado OCI
                                       Crons / Fila IA ────┘        └──arquivos──▶ S3
```

## De onde vem cada número

| Peça | Fonte | Intervalo | Precisa configurar? |
|---|---|---|---|
| VM (CPU, memória, disco, carga) | `/proc` e cgroup lidos de dentro do container PHP | 3 s | não |
| Nginx (pedidos/min, conexões) | `stub_status` em `http://nginx:8088/nginx_status` | 3 s | volume do `status-interno.conf` |
| PHP-FPM (workers ocupados, fila) | `pm.status_path` em `http://nginx:8088/fpm-status?json` | 3 s | `www.conf` atualizado |
| Redis | `INFO` pela mesma conexão do `RedisCache` | 3 s | não |
| MySQL (queries/s, conexões) | `SHOW GLOBAL STATUS` no master e em cada host de `config_escolas_banco` | 5 s | não |
| S3 | sonda: HeadBucket + grava/lê/apaga `_saude/mapa-infraestrutura.txt` | 60 s | não (usa as `AWS_*`) |
| Crons | `cron_jobs` do master (mesma fonte de `/master/crons`) | 15 s | não |
| Fila de IA | `ai_jobs` de todas as escolas ativas | 30 s | não |
| Cloudflare (pedidos/min, barrados) | GraphQL Analytics API | 60 s | **token** |
| OCI Monitoring (VM e MySQL vistos pela Oracle) | `SummarizeMetricsData` | 60 s | **política IAM** |
| Online agora | WebSocket do ws-server (`INFRA_WS_URL`) aberto pelo navegador | tempo real | não |

A coleta só acontece enquanto alguém está com o mapa aberto. O resultado de cada fonte fica no Redis (`educatudo_infra_mapa_*`) e é compartilhado entre os masters conectados; uma trava `SET NX` garante que só um processo chama a Cloudflare e a OCI por vez.

## Ativar no servidor

1. **Nginx e PHP-FPM** — o repositório já traz:
   - `docker/nginx/status-interno.conf` (porta 8088, **sem** `ports:` no compose: só a rede do Docker alcança);
   - volume novo no `docker-compose.vps.yml` e no `docker-compose.yml`;
   - `pm.status_path = /fpm-status` e `ping.path = /fpm-ping` em `docker/php/www.conf` e `www.local.conf`.

   Depois do deploy: `docker compose -f docker-compose.vps.yml [-f docker-compose.vps.ssl*.yml] up -d nginx php` (recria o nginx com o volume novo e o php com o `www.conf` novo). Conferir de dentro do PHP:

   ```bash
   docker compose exec php curl -s http://nginx:8088/nginx_status
   docker compose exec php curl -s 'http://nginx:8088/fpm-status?json'
   ```

   E de fora, para garantir que **não** está exposto: `curl -m 3 http://<ip-da-vm>:8088/nginx_status` tem que falhar.

2. **Cloudflare** — em *My Profile → API Tokens → Create Token → Custom*: permissão **Zone → Analytics → Read**, recurso **Zone → educatudo.com**. No `backend/.env`:

   ```
   CLOUDFLARE_API_TOKEN=...
   CLOUDFLARE_ZONE_ID=...   # Overview da zona, coluna da direita
   ```

   Pedidos/min aparecem com 1–3 min de atraso (é como a Cloudflare publica). O detalhe de bloqueios por categoria depende do plano da zona; se o plano não tiver o dataset, a caixa mostra o aviso da API e o resto continua.

3. **OCI Monitoring** — usa a chave de API já cadastrada no EducaMail (Master → Integrações → EducaMail). O grupo desse usuário precisa da política:

   ```
   allow group <grupo-do-usuario> to read metrics in compartment <compartimento>
   ```

   Se a VM e o MySQL estiverem em outro compartimento: `OCI_MONITORAMENTO_COMPARTIMENTO=ocid1.compartment...`. Para métricas de memória da VM, o plugin *Compute Instance Monitoring* do Oracle Cloud Agent precisa estar ligado na instância.

4. Opcionais: `INFRA_NOME_VM` (título do grupo da VM), `INFRA_WS_URL` (padrão `wss://ws.educatudo.com`), `INFRA_S3_SONDA_ESCRITA=false` (só HeadBucket).

## Cores e limites

- **Verde** ok · **amarelo** alerta · **vermelho** crítico · **cinza** sem leitura (não configurado ou sem permissão — não conta como problema).
- VM: CPU 75/90 %, memória 85/93 %, disco 80/90 %, carga por vCPU 1,5/2,5.
- PHP-FPM: workers 70/90 % do `pm.max_children`; fila > 0 ou "bateu no limite" desde a última leitura → alerta.
- MySQL: conexões 70/90 % do `max_connections`; executando agora 20/50.
- Redis: memória 85/95 % do `maxmemory`; sem resposta → crítico.
- S3: latência 1,5 s/4 s; falha na sonda → crítico.
- Crons: job com erro ou passando do tempo → alerta; "Executar agora" parado há 3+ min → crítico (o cron de minuto parou).

## Custo

Cada aba com o mapa aberto segura **1 worker do PHP-FPM** (o fluxo SSE dura 55 s e o navegador reconecta). A aba em segundo plano fecha o fluxo sozinha. Com `pm.max_children = 50` não há impacto prático para a equipe do Master; não deixe o mapa aberto em dezenas de telas.
