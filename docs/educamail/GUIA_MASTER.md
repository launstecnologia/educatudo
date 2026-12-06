# EducaMail — guia do Master

Tela: **Master › Integrações › EducaMail** (`/master/integracoes/educamail`). Se aparecer o aviso de tabela ausente, aplique antes a migration master (`INSTALACAO.md`).

## Aba Provedor

1. **Identidade OCI e políticas**: região (São Paulo ou Vinhedo), tenancy OCID, user OCID, fingerprint, compartimento, domínio compartilhado (e, opcional, um domínio só para marketing), remetente institucional, modo de envio (HTTPS ou SMTP; porta SMTP 587 ou 465), limites globais (por dia e por minuto), reserva para críticos (%), retenção padrão, coleta de logs e return path.
2. **Credenciais**: chave privada PEM, senha da chave, usuário e senha SMTP. Ficam cifradas, nunca reaparecem; a tabela mostra só versão, data e quem cadastrou. "Revogar" desativa a versão.
3. **Testar API** (`GetEmailConfiguration`): preenche os endpoints HTTPS/SMTP reais da tenancy. Sem teste bem-sucedido o provedor não fica **ativo**.
4. **Testar SMTP** (conexão e autenticação, sem enviar) e **Testar envio** (um e-mail real, do remetente institucional para o endereço digitado).

Estado do provedor: `nao_configurado` → `pronto_teste` (dados completos) → `ativo` (API testada) ou `erro`. Ele é recalculado sempre que algo muda.

Remetente institucional: usado no 2FA do Master, nos e-mails da conta do App Educa e como fallback de mensagens críticas de escola suspensa. Precisa ser approved sender de um domínio da plataforma já ativo.

## Aba Domínios

- "Cadastrar domínio": compartilhado, marketing ou institucional. Depois "Provisionar" cria domínio, DKIM, return path (se habilitado) e approved senders na OCI.
- O detalhe mostra os **registros DNS a publicar** (SPF com o `include` mesclado, CNAME do DKIM, CNAME do return path, DMARC sugerido) e o que o DNS público responde hoje.
- "Verificar" consulta DNS e OCI na hora; o cron `educamail_reconciliar` também verifica com backoff.
- "Ativar" só aceita domínio da plataforma em `pronto_teste` (DNS e DKIM OK).

## Aba Escolas

Por escola: liberar/bloquear, limites diários por categoria, limite por minuto, peso na fila (1–10), retenção, permitir fallback crítico pelo institucional. "Suspender" exige motivo e só adia a fila (não volta ao legado); "Reativar" libera.

## Aba Monitoramento

Consumo do dia (global e top escolas), fila por escola agora (enfileiradas, adiadas, incertas, DLQ), últimas coletas do OCI Logging (checkpoint e erro) e eventos de entrega com filtros. Abertura e clique, quando aparecem, são sinais informativos — não confirmam leitura.

## Aba Supressões

Supressões globais (importadas da OCI ou criadas por bounce/complaint). Remover uma supressão vinda da OCI também a remove na OCI; se a OCI recusar, a local é mantida.

## Aba Auditoria

Toda ação do Master no EducaMail (quem, quando, o quê), sem segredos.
