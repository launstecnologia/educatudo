# EducaMail — IAM na OCI (menor privilégio)

Fonte: [Details for the Email Delivery Service](https://docs.oracle.com/en-us/iaas/Content/Identity/Reference/emailpolicyreference.htm) e [Managing Approved Senders](https://docs.oracle.com/en-us/iaas/Content/Email/Tasks/managingapprovedsenders.htm), consultadas em 2026-12-06.

## Identidades

Crie **um usuário IAM técnico** (sem acesso ao console) e um grupo só para ele. Ex.: usuário `educamail-api`, grupo `EducaMailApi`, compartimento dedicado `educamail` (approved senders não devem ficar no compartimento raiz).

| Credencial | Onde gerar | Onde cadastrar no EducaTudo |
|---|---|---|
| API signing key (par RSA) | Usuário › API keys | Master › Integrações › EducaMail › aba Provedor: tenancy OCID, user OCID e fingerprint no formulário do provedor; "Chave privada da API (PEM)" e "Senha da chave privada" (se houver) no formulário de credenciais |
| SMTP credential | Usuário › SMTP credentials | Mesmo formulário de credenciais: "Usuário SMTP OCI" e "Senha SMTP OCI" — só se o modo de envio SMTP for usado |

As credenciais ficam cifradas no banco master; a tela nunca as exibe. Rotação: cadastrar a nova (vira versão ativa) e revogar a antiga.

## Políticas

Substitua `EducaMailApi` e `educamail` pelos nomes reais. Em identity domain diferente do padrão use `'<domínio>'/'EducaMailApi'`.

```
Allow group EducaMailApi to read email-family in compartment educamail
Allow group EducaMailApi to manage email-domains in compartment educamail
Allow group EducaMailApi to manage dkims in compartment educamail
Allow group EducaMailApi to manage approved-senders in compartment educamail
Allow group EducaMailApi to manage suppressions in compartment educamail
Allow group EducaMailApi to manage custom-return-path in compartment educamail
Allow group EducaMailApi to read email-work-requests in compartment educamail
Allow group EducaMailApi to read log-content in compartment educamail
```

| Política | Por que o EducaMail precisa |
|---|---|
| `read email-family` | `GetEmailConfiguration` (endpoints HTTPS/SMTP da tenancy, usado em "Testar API") |
| `manage email-domains` | `CreateEmailDomain`, `GetEmailDomain`, `ListEmailDomains` (provisionar e verificar domínio). O EducaMail nunca chama `DeleteEmailDomain`; quem quiser pode reduzir para `use` + criação manual do domínio no console. |
| `manage dkims` | `CreateDkim`, `GetDkim`, `ListDkims` |
| `manage approved-senders` | `CreateSender`, `ListSenders`, `GetSender`, `DeleteSender` (troca de endereço próprio) e `use` = permissão de envio (`APPROVED_SENDER_USE`) |
| `manage suppressions` | `ListSuppressions` (importação horária), `CreateSuppression` (supressão global), `DeleteSuppression` (remoção pelo Master) |
| `manage custom-return-path` | `CreateEmailReturnPath`, `GetEmailReturnPath` — só se o return path for habilitado no provedor; caso contrário, omitir |
| `read email-work-requests` | `GetWorkRequest` após criar domínio |
| `read log-content` | Logging Search (`POST /20190909/search`) para accept/relay/bounce/complaint. Se o log group ficar em outro compartimento, conceda nesse compartimento. |

Restrição opcional por domínio (variável oficial `target.email-domain.name`), útil se o compartimento for compartilhado com outros sistemas:

```
Allow group EducaMailApi to manage email-domains in compartment educamail where target.email-domain.name = /*.seu-dominio-compartilhado.com.br/
```

## A confirmar na homologação

- A referência de políticas mapeia `SmtpSend` para `APPROVED_SENDER_USE` (`use approved-senders`), mas não lista a operação HTTPS `SubmitEmail`/`SubmitRawEmail`. A página de approved senders exige permissão de "manage and use approved senders". O primeiro "Testar envio" pela API confirma; um 401/404 de autorização nesse ponto indica política faltando.
- O nome exato do resource-type de leitura de logs (`log-content`) deve ser confirmado com o primeiro ciclo do `educamail_reconciliar` (aparece em Master › Monitoramento › Coletas).

Instance Principal não é suportado nesta versão (ver `oci-contracts.md`).
