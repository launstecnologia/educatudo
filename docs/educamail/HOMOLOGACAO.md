# EducaMail — roteiro de homologação

Tudo o que depende de credencial OCI, domínio ou DNS e por isso **não** foi executado. Faça em homologação antes de produção, nesta ordem. Marque cada item ao concluir.

## A. OCI (console)

- [ ] Compartimento dedicado, usuário técnico, grupo e políticas de `IAM.md`.
- [ ] API signing key gerada; anotar tenancy OCID, user OCID, fingerprint.
- [ ] (Se usar SMTP) SMTP credential gerada para o mesmo usuário.
- [ ] Conferir a região (São Paulo `sa-saopaulo-1` ou Vinhedo `sa-vinhedo-1`) e os limites da conta (free trial = 200/dia, 10/min; pedir aumento se necessário).

## B. Instalação no ambiente de homologação

- [ ] Aplicar `2026_12_06_educamail_master.sql` e `2026_12_06_educamail.sql` em `/master/migrations`.
- [ ] Instalar os três crons (`INSTALACAO.md` §3). Esperado: `storage/logs/cron_educamail.log` sem erro.
- [ ] `EDUCAMAIL_TRANSPORTE_SIMULADO=0` (ou ausente).

## C. Master

- [ ] Preencher identidade OCI e credenciais. **Testar API** → esperado: endpoints HTTPS/SMTP preenchidos e provedor `ativo`. Falha 401 = chave/fingerprint/relógio; 404/NotAuthorized = política.
- [ ] Cadastrar o domínio compartilhado e "Provisionar". Esperado: domínio, DKIM e approved senders criados na OCI (conferir no console).
- [ ] Publicar no DNS os registros exibidos (SPF mesclado, CNAME DKIM, CNAME return path se habilitado, DMARC `p=none`).
- [ ] "Verificar" até `pronto_teste` (DKIM `ACTIVE` na OCI pode levar de minutos a horas). "Ativar".
- [ ] **Habilitar o OCI Logging** no domínio (console: Email Delivery › Email Domains › domínio › Logs › categorias *Outbound accepted* e *Outbound relayed*) e ativar "coleta de logs" no Master.
- [ ] Remetente institucional (approved sender). **Testar envio** para uma caixa sua. Esperado: estado `accepted` e, após a coleta, `relayed`.
- [ ] **Testar SMTP** (se o modo SMTP for usado).
- [ ] Confirmar a política de envio HTTPS (ver "A confirmar" em `IAM.md`).

## D. Escola piloto

- [ ] Habilitar o módulo `educamail` e liberar a escola no Master (limites baixos no início).
- [ ] Modalidade **compartilhado**: escolher o slug; o cron cria o approved sender. Teste → ativar.
- [ ] Recuperar senha de um usuário de teste. Esperado: mensagem crítica no histórico, `accepted` e depois `relayed`; o link funciona; o corpo some do banco um dia depois (retenção).
- [ ] Régua de cobrança / esteira de matrícula / OTP de assinatura com um cadastro de teste.
- [ ] Modalidade **domínio próprio** (escola com domínio de teste): publicar registros, verificar, testar, ativar.
- [ ] Modalidade **SMTP próprio** (se houver servidor com TLS válido): testar, ativar.
- [ ] Bounce: enviar para um endereço inexistente do seu domínio. Esperado: evento `bounce` coletado, mensagem em `bounce`, endereço suprimido.
- [ ] Campanha para uma turma de teste com 2–3 endereços seus: aprovação por outra pessoa, envio, link de descadastro (GET mostra confirmação, POST aplica) e "Cancelar inscrição" do Gmail (One-Click).
- [ ] Suspender a escola no Master: novos e-mails ficam adiados; crítico sai pelo institucional (se permitido). Reativar.
- [ ] Desativar na escola: o envio volta ao SMTP anterior.

## E. Antes de produção

- [ ] Endurecer o DMARC (`quarantine`) depois de 2–4 semanas de relatórios sem falha de alinhamento.
- [ ] Ajustar limites globais aos limites aprovados da conta OCI.
- [ ] Definir quantos slots de worker rodar conforme o volume.
- [ ] Decidir se o `EmailService` legado deve passar a validar certificado TLS (hoje desliga `verify_peer`; fora do escopo do EducaMail, não alterado).
