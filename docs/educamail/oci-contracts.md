# EducaMail — contratos OCI verificados

Consultado em 2026-12-06. Fontes oficiais da Oracle:

- Documentação: https://docs.oracle.com/en-us/iaas/Content/Email/home.htm (visão geral, limites, SPF, DKIM, SMTP)
- Assinatura: https://docs.oracle.com/en-us/iaas/Content/API/Concepts/signingrequests.htm
- IAM: https://docs.oracle.com/en-us/iaas/Content/Identity/Reference/emailpolicyreference.htm
- Logs: https://docs.oracle.com/en-us/iaas/Content/Email/Reference/log-guide.htm e https://docs.oracle.com/en-us/iaas/Content/Logging/Reference/details_for_emaildelivery.htm
- Referência REST (SPA): https://docs.oracle.com/en-us/iaas/api/#/en/emaildelivery/20170907/ — a página lista os endpoints regionais, mas não renderiza as operações fora do navegador.
- Por isso os paths, campos e parâmetros abaixo foram conferidos no SDK oficial `oracle/oci-python-sdk` (branch `master`), gerado da mesma especificação: `src/oci/email/email_client.py`, `src/oci/email_data_plane/email_dp_client.py`, `src/oci/loggingsearch/log_search_client.py` e os modelos correspondentes.

Não existe SDK PHP oficial da OCI. O EducaMail usa cliente HTTP próprio (cURL) com assinatura implementada conforme a página de assinatura acima.

## 1. Autenticação (API signing key)

| Item | Contrato |
|---|---|
| Esquema | `Authorization: Signature version="1",keyId="<tenancy>/<user>/<fingerprint>",algorithm="rsa-sha256",headers="...",signature="<base64>"` |
| Algoritmo | RSA-SHA256 (PKCS#1 v1.5) sobre o signing string (draft-cavage-http-signatures-08) |
| GET/DELETE | headers mínimos: `date` (ou `x-date`), `(request-target)`, `host` |
| POST/PUT | acrescenta `x-content-sha256` (Base64 do SHA-256 do corpo, mesmo vazio), `content-type`, `content-length` |
| `(request-target)` | `<método minúsculo> <path>?<query>` com path e query codificados em RFC 3986, na mesma ordem enviada |
| Relógio | desvio > 5 min → 401 NotAuthenticated |
| TLS | TLS 1.2+ obrigatório |
| Ordem do SDK oficial | `date (request-target) host` + `content-length content-type x-content-sha256` |

A chave de API não é Bearer token. Instance Principal **não** foi implementado: exigiria federação de certificado do serviço de metadados da instância, e o runtime atual (Docker local / VPS) não roda em instância OCI. Fica registrado como não suportado.

## 2. Plano de controle — Email Delivery API `20170907`

Endpoint regional: `https://ctrl.email.{region}.oci.oraclecloud.com` (ex.: `sa-saopaulo-1`, `sa-vinhedo-1`). Base path `/20170907`.

| Operação | Método e path | Corpo / query relevantes | Resposta |
|---|---|---|---|
| GetEmailConfiguration | `GET /configuration?compartmentId=` | — | `compartmentId`, `httpSubmitEndpoint`, `smtpSubmitEndpoint` |
| CreateEmailDomain | `POST /emailDomains` | `name`, `compartmentId`, `description?`, `domainVerificationId?` · header `opc-retry-token` | `EmailDomain` + header `opc-work-request-id` |
| GetEmailDomain | `GET /emailDomains/{id}` | — | `id`, `name`, `lifecycleState` (CREATING, ACTIVE, FAILED, UPDATING, DELETING, DELETED), `activeDkimId`, `isSpf`, `domainVerificationStatus` (NONE, DOMAINID, OTHER) |
| ListEmailDomains | `GET /emailDomains?compartmentId=&name=&limit=&page=` | paginação `opc-next-page` | `EmailDomainCollection{items}` |
| UpdateEmailDomain / DeleteEmailDomain | `PUT` / `DELETE /emailDomains/{id}` | `if-match` opcional | — (EducaMail **não** apaga domínio: desativar escola não remove recurso) |
| CreateDkim | `POST /dkims` | `emailDomainId`, `name` (seletor; recomendado indicar região), `description?` · `opc-retry-token` | `Dkim` |
| GetDkim | `GET /dkims/{id}` | — | `lifecycleState` (CREATING, ACTIVE, NEEDS_ATTENTION, INACTIVE, FAILED, …), `dnsSubdomainName`, `cnameRecordValue`, `txtRecordValue`, `lifecycleDetails` |
| ListDkims | `GET /dkims?emailDomainId=&name=&limit=&page=` | paginação | `DkimCollection{items}` |
| DeleteDkim | `DELETE /dkims/{id}` | — | não usado |
| CreateSender | `POST /senders` | `compartmentId`, `emailAddress` | `Sender{id, emailAddress, isSpf, lifecycleState, emailDomainId}` |
| GetSender / ListSenders | `GET /senders/{id}` · `GET /senders?compartmentId=&emailAddress=&domain=&page=&limit=` | ListSenders devolve **array** (`list[SenderSummary]`) | |
| DeleteSender | `DELETE /senders/{id}` | — | usado só quando a escola troca o endereço próprio |
| CreateEmailReturnPath | `POST /emailReturnPaths` | `parentResourceId` (OCID do domínio), `name?` (subdomínio do domínio; único na tenancy) | `EmailReturnPath{dnsSubdomainName, cnameRecordValue, lifecycleState}` |
| GetEmailReturnPath / ListEmailReturnPaths | `GET /emailReturnPaths/{id}` · `GET /emailReturnPaths?compartmentId=&parentResourceId=` | | |
| CreateSuppression / DeleteSuppression | `POST /suppressions` (`compartmentId`, `emailAddress`) · `DELETE /suppressions/{id}` | | |
| ListSuppressions | `GET /suppressions?compartmentId=&emailAddress=&timeCreatedGreaterThanOrEqualTo=&page=&limit=` | devolve **array** | `reason`: UNKNOWN, HARDBOUNCE, COMPLAINT, MANUAL, SOFTBOUNCE, UNSUBSCRIBE |
| GetWorkRequest | `GET /workRequests/{id}` | — | `status`: ACCEPTED, IN_PROGRESS, WAITING, NEEDS_ATTENTION, FAILED, SUCCEEDED, CANCELING, CANCELED |

Observações:
- A Oracle avisa que escritas podem levar alguns minutos para refletir em leituras: o provisionamento é assíncrono e reconciliado por job.
- Não há wildcard de remetente: cada endereço `From` precisa de um approved sender próprio, por região. O EducaMail cadastra cada endereço explicitamente.
- `opc-retry-token` torna `Create*` idempotente por até 24 h; o EducaMail deriva o token do domínio/endereço.

## 3. Plano de envio — Email Delivery Submission API `20220926`

Endpoint: `https://cell0.submit.email.{region}.oci.oraclecloud.com` (template do SDK). O endpoint real da tenancy vem de `GetEmailConfiguration.httpSubmitEndpoint` e tem precedência.

| Operação | Contrato |
|---|---|
| SubmitEmail | `POST /20220926/actions/submitEmail`, JSON: `messageId?` (Message-ID RFC 5322 válido, usado na correlação de logs), `sender{senderAddress{email,name}, compartmentId}`, `recipients{to[], cc[], bcc[]}` de `{email,name}`, `subject` (obrigatório), `bodyHtml?`, `bodyText?` (ao menos um), `replyTo[]`, `headerFields{}` (cabeçalhos reservados como subject/from/to são proibidos) |
| SubmitRawEmail | `POST /20220926/actions/submitRawEmail`, corpo MIME; headers `content-type: message/rfc822` (ou `message/global`), `compartment-id`, `sender`, `recipients` (lista separada por vírgula, como o SDK serializa listas em header) |
| Resposta | `messageId`, `envelopeId`, `suppressedRecipients[]` |

`headerFields` recusa cabeçalhos reservados ("subject, from, to etc."), mas a lista completa não é publicada. Por isso o EducaMail usa SubmitEmail (JSON) só para mensagens sem anexo e sem cabeçalho extra. Quando há anexo ou `List-Unsubscribe`, usa SubmitRawEmail com o MIME montado pelo PHPMailer.

**Aceitação não é entrega.** Resposta 200 significa só que a OCI aceitou a submissão; relay/bounce vêm dos logs.

## 4. SMTP

- Host: `GetEmailConfiguration.smtpSubmitEndpoint` (ex.: `smtp.email.sa-saopaulo-1.oci.oraclecloud.com`).
- Portas: 587 com STARTTLS e 465 com TLS implícito (página "Configuring SMTP Connection"). TLS obrigatório.
- Autenticação AUTH PLAIN com SMTP credential do usuário IAM. Credencial SMTP é global; approved sender é regional.

## 5. Limites (página Overview)

| Conta | Volume | Taxa | Tamanho |
|---|---|---|---|
| Free trial | 200 e-mails/dia | 10/min | 2 MB por mensagem |
| Enterprise | 50.000/dia (padrão, ampliável) | 18.000/min | 2 MB (ampliável até 60 MB) |

Cada destinatário conta como um e-mail; cada bloco de 2 MB conta como um e-mail. O EducaMail aplica limite global e por escola abaixo desses números, configuráveis no Master.

## 6. SPF, DKIM, DMARC, return path

- SPF por região: Américas `include:rp.oracleemaildelivery.com`; Ásia/Pacífico `include:ap.rp.oracleemaildelivery.com`; Europa `include:eu.rp.oracleemaildelivery.com`. São Paulo e Vinhedo → Américas. Um único registro SPF por nome: o EducaMail mescla o `include` no SPF existente.
- DKIM: CNAME `dnsSubdomainName` → `cnameRecordValue` retornados por `GetDkim`. Uma chave ativa por domínio.
- Return path: CNAME `dnsSubdomainName` → `cnameRecordValue` de `GetEmailReturnPath` (opcional, habilitado no Master).
- DMARC: não é recurso OCI. O EducaMail sugere `_dmarc` com `v=DMARC1; p=none` (monitoramento) e orienta endurecer para `quarantine`/`reject` depois de alinhar SPF/DKIM.

## 7. Logs — Logging Search API `20190909`

- Endpoint `https://logging.{region}.oci.oraclecloud.com`, `POST /20190909/search?limit=&page=`, corpo `{timeStart, timeEnd, searchQuery, isReturnFieldInfo}`.
- Paginação por `opc-next-page`. Resposta `{results:[{data:{...}}], summary}`.
- Categorias: `emaildelivery.emaildomain.outboundaccepted` e `emaildelivery.emaildomain.outboundrelayed` (precisam ser habilitadas por domínio no console ou Deliverability Dashboard).
- Campos usados: `data.action` (accept, relay, bounce, complaint, unsubscribe, open, click — processadores devem tolerar valores novos), `data.messageId`, `data.recipient`, `data.errorType` (`hard`/`soft` em bounce; mensagens de erro em accept), `data.bounceCategory`, `data.bounceCode`, `data.smtpStatus`, `id` do evento, `time`.
- Não existe webhook OCI de entrega: o EducaMail consulta por janela com sobreposição e deduplica por `id`.
- `open`/`click` existem só com rastreamento habilitado na OCI. O EducaMail grava se vierem, mas nunca apresenta como leitura confirmada.

## 8. IAM — resource-types e operações

`email-domains`, `email-work-requests`, `approved-senders`, `suppressions`, `email-family`, `dkims`, `custom-return-path` (ver `IAM.md` para as políticas de menor privilégio).

## 9. Erros e retry

- 401 → credencial/assinatura/relógio. Não repete.
- 404, 400, 409 (conflito/estado) → permanente; 409 em criação é tratado como "já existe" e reconciliado por `List*`.
- 429 e 5xx, timeout de conexão → transitório, backoff exponencial com jitter (mesma política padrão do SDK: até 8 tentativas no SDK; o EducaMail usa até 3 tentativas síncronas no plano de controle e o retry da fila no envio).
- Timeout **depois** de enviar o corpo de SubmitEmail → resultado incerto (`unknown`), reconciliado pelos logs antes de repetir.

## 10. Não validado

- Operações de IP dedicado (`emailIpPools`) existem no SDK, mas estão fora do escopo.
- Disponibilidade regional exata de SubmitRawEmail não está documentada por região; o EducaMail usa SubmitRawEmail só quando há anexo e registra o erro real se a região recusar.
