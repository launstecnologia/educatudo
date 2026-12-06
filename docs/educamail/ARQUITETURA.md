# EducaMail — arquitetura

Módulo opcional do monólito (`backend/app/Modulos/educamail/`, chave `educamail`, namespace `App\Modulos\EducaMail`). Liga e desliga por escola pelo `FeatureGate` (chave `educamail`, no formulário de módulos da escola no Master; padrão desligado). Contratos da OCI: `oci-contracts.md`.

## 1. Inventário anterior (o que existia e foi reaproveitado)

| Tema | Onde estava | Como o EducaMail usa |
|---|---|---|
| E-mail da escola | `app/Infra/Services/EmailService.php` (PHPMailer, SMTP lido de `config_layout.email_*`) | Continua sendo a porta usada pelos módulos. Com o EducaMail **ativo na escola**, `send()` e `sendPasswordReset()` só gravam na fila do EducaMail; sem ele, nada muda. |
| Chamadores de e-mail | Recuperação de senha (`AuthController`), régua de cobrança (`ReguaCobrancaService`), esteira de matrícula (`MatriculaEsteiraEmailService`, OTP de assinatura) | Passam contexto (`comContexto`: módulo, evento, categoria, departamento, expiração). OTP e senha = categoria `critica`. |
| E-mail da plataforma | `CodigoAcessoMasterService` (2FA do Master) e `AppEducaEmailService` (conta global do App Educa), ambos com `MAIL_*` | Usam o remetente institucional da OCI quando o Master habilita; senão seguem no `MAIL_*`. |
| Criptografia | `MasterSecretVault` (`MASTER_ENCRYPTION_KEY`) | `Suporte/Cofre.php` deriva (HKDF) chave de cifra libsodium e chaves HMAC; nenhuma chave nova no `.env`. |
| Multi-tenant | `DatabaseManager`, `Database::createMasterPdo()` | Web: `Contexto::atual()` (PDO do tenant da requisição). Crons: `DatabaseManager::getConnectionForTenant()` por escola, sem `setCurrentInstance`. |
| Permissões | `AdminPermissionMatrix` + middleware | Oito chaves `educamail_*` (seção própria). `educamail_configurar` é Z-Configuração (só diretor/dev). |
| Módulos | `ModuloRegistry`, `manifest.php`, `routes.php`, `routes.public.php` | Mesmo padrão dos outros módulos. |
| Sanitização HTML | HTMLPurifier (composer) | Modelos e campanhas. |
| Crons | `backend/cron/*.php` | Três crons novos (seção 5). |
| Módulos sem e-mail | EducaStart, EducaShop, EducaClass, EducaClub, Acadêmico, Comunicação, AVA | Não enviam e-mail hoje: nada foi criado neles. |

Risco legado registrado (não alterado para não mudar o comportamento de produção): o `EmailService` legado desliga `verify_peer` no SMTP. O EducaMail nunca desliga validação TLS.

## 2. Camadas

```
Módulos (financeiro, matrícula, auth…) ──► EmailService legado ──► RoteadorLegado::ativo()?
                                                    │ sim                         │ não
                                                    ▼                             ▼
                                     EducaMailService::enfileirar        PHPMailer (como antes)
                                     (outbox = educamail_mensagens no banco da escola, mesma transação)
                                                    │
                     cron educamail_worker ─► DistribuidorFilaService (justiça entre escolas)
                                                    │
                                     FilaService (lease, quota, retry, DLQ, unknown, expiração)
                                                    │
                     FabricaTransporte ─► TransporteOciHttps (SubmitEmail / SubmitRawEmail)
                                       ─► TransporteSmtp (SMTP OCI ou SMTP próprio, TLS obrigatório, anti-SSRF)
                                       ─► TransporteSimulado (só fora de produção, por env)
                                                    │
                     cron educamail_reconciliar ─► LogsOciService (Logging Search) ─► conciliação por escola
```

- **Banco master** (`2026_12_06_educamail_master.sql`): provedor, credenciais versionadas e cifradas, domínios, registros DNS, approved senders, endereços reservados do domínio compartilhado, controle por escola (habilitado, suspensão, limites, peso), uso diário/por minuto, supressões globais, eventos OCI, checkpoints, envios institucionais, auditoria do Master.
- **Banco da escola** (`2026_12_06_educamail.sql`): configuração (modalidade e estado), remetentes por departamento, modelos versionados, mensagens (a própria outbox), destinatários, anexos, eventos, supressões locais, descadastros, consentimentos, campanhas, público congelado da campanha, auditoria. Nenhuma tabela de tenant tem `escola_id`.

## 3. Modalidades e estados da escola

| Modalidade | Remetente | O que a escola faz |
|---|---|---|
| Compartilhado | `<slug>@<domínio compartilhado da plataforma>` | Escolhe o slug (reservado globalmente). |
| Domínio próprio (OCI) | endereço do domínio da escola | Publica SPF, DKIM, (return path) e DMARC sugeridos. |
| SMTP próprio | servidor da escola | Informa host, porta, TLS, usuário e senha (cifrada). |

Estados: `nao_configurado` → `pendente_dns` / `verificando` → `pronto_teste` → (teste aceito) → `ativo`. `erro` e `suspenso` (Master) também existem. O legado só é desviado para a fila com módulo ligado, escola liberada no Master (`habilitado`) e estado `ativo` — na web (`TENANT_ID`) e nos crons multi-tenant (o `CronMultiTenantHelper` informa a escola corrente). "Desativar" volta ao legado, pausa campanhas e deixa o worker esvaziar o que já estava na fila. Suspensão pelo Master **adia** na fila (não desvia para o legado); críticos podem sair pelo remetente institucional se `permite_fallback_critico`.

## 4. Fila

- Prioridade por categoria: `critica` (1) > `transacional` (5) > `marketing` (9). Reserva de capacidade por minuto para crítica (`reserva_critica_percentual`).
- Quotas atômicas no master: diária por escola/categoria, global diária, por minuto (escola e global). Recusa por quota adia sem gastar tentativa.
- Reivindicação `FOR UPDATE SKIP LOCKED` + lease; lease vencida **durante a submissão** vira `unknown` (nunca reenvia às cegas); antes da submissão volta para `deferred`.
- Retry exponencial com jitter; erro permanente sem retry; DLQ após `max_tentativas`; reprocessar `unknown` exige confirmação explícita de risco de duplicidade.
- OTP/senha: `expira_em`; mensagem vencida vira `failed` sem tentar.
- Idempotência: `chave_idempotencia` = hash(escola, módulo, evento, chave do chamador, destinatário).
- Justiça entre escolas: `DistribuidorFilaService` — rodadas em ordem aleatória, lote = `peso_prioridade × 5` por escola por rodada.

## 5. Crons

| Arquivo | Frequência sugerida | Função |
|---|---|---|
| `cron/educamail_worker.php [slot] [segundos]` | a cada minuto | Campanhas (slot 1, lock por escola) e envio da fila. Vários slots em paralelo são seguros. |
| `cron/educamail_reconciliar.php` | a cada 5 minutos | Verificação DNS/OCI com backoff, approved senders pendentes, avanço de escolas, coleta do OCI Logging, conciliação, importação horária da lista de supressão da OCI. |
| `cron/educamail_retencao.php` | diário (madrugada) | Apaga corpo de mensagens críticas 1 dia após qualquer estado final ou expiração; exclui mensagens fora da retenção, inclusive DLQ (com anexos sem outra referência, sob lock por arquivo) e o público de campanhas encerradas; supressões temporárias vencidas; contadores e eventos OCI antigos. |

Todos fixam `America/Sao_Paulo`, usam lock nomeado (`GET_LOCK`) e encerram sem erro se a migration master ainda não foi aplicada.

## 6. Correlação e eventos

- Message-ID: `em-{escola}-{mensagem}-{hmac12}@{domínio}` (HMAC derivado da `MASTER_ENCRYPTION_KEY`; escola 0 = envio institucional). Evento cujo Message-ID não confere com a mensagem gravada não é aplicado.
- Não existe webhook OCI de entrega: coleta por janela com sobreposição de 10 minutos, dedupe por `id` do evento, checkpoint em `educamail_checkpoints`.
- `open`/`click` são guardados só como sinal informativo; a interface nunca chama de "lido".

## 7. Descadastro

Link assinado (HMAC, escola + mensagem) em toda campanha, com `List-Unsubscribe` e `List-Unsubscribe-Post: List-Unsubscribe=One-Click` (RFC 8058). GET mostra confirmação (scanners não descadastram); POST aplica, é idempotente e não exige login. A escola do token precisa ser a escola do host.

## 8. Segurança

Prepared statements em tudo; CSRF em todo POST (middleware no admin, `_token` no Master; a rota pública não tem sessão); permissões por chave; credenciais cifradas e nunca devolvidas à tela; logs sem corpo, OTP, credencial ou e-mail em claro; POST das telas do EducaMail fora do log de erro geral (`Core/App.php`); SMTP próprio com TLS obrigatório e bloqueio de IP privado/rebinding (`DestinoSmtpSeguro`); upload de anexo com `finfo_file()` e caminho com o slug do tenant; HTML de modelos/campanhas pelo HTMLPurifier; prévia em `iframe sandbox`.
