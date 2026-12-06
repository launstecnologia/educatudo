# EducaMail — status de implementação

Checklist persistente da SPEC EducaMail 1.0. Se o contexto acabar, retome pelo primeiro item não marcado.

Legenda: `[x]` feito e testado localmente · `[~]` feito, depende de homologação externa · `[ ]` pendente · `[-]` fora do escopo por decisão registrada

## Fase 1 — Inventário e arquitetura
- [x] Inventário de e-mail, criptografia, filas, crons, permissões, feature flags, storage, logs (ver `ARQUITETURA.md` §1)
- [x] Baseline de testes antes da alteração (77 arquivos OK, 14 falhas pré-existentes — ver `DELIVERY_REPORT.md`)
- [x] Contratos OCI consultados e registrados em `oci-contracts.md`

## Fase 2 — Persistência
- [x] Migration master `2026_12_06_educamail_master.sql` + rollback
- [x] Migration tenant `2026_12_06_educamail.sql` + rollback
- [x] Validação em MySQL descartável (aplica, roda fluxo, rollback limpa) — `EducaMailMysqlTest`
- [~] Aplicação nos bancos reais pelo `/master/migrations` (decisão do responsável)

## Fase 3 — Master
- [x] Configuração OCI (região, OCIDs, fingerprint, PEM, passphrase) cifrada, nunca devolvida
- [x] SMTP OCI (endpoint vindo do GetEmailConfiguration, porta 587/465, usuário e senha cifrados)
- [x] Rotação de credencial com versão e auditoria
- [x] Testes separados: API administrativa, SMTP, envio controlado (telas e serviços prontos)
- [~] Os três testes contra a OCI real (dependem de credencial)
- [x] Domínio compartilhado, remetente institucional, limites, retenção, prioridade
- [x] Habilitar / suspender por escola; quotas por escola
- [x] Domínios, escolas, consumo, fila, logs (eventos OCI) e auditoria na tela

## Fase 4 — Adaptadores
- [x] Assinatura OCI (RSA-SHA256, draft-cavage-08) testada com a chave e o exemplo oficiais da documentação
- [x] OCI HTTPS: SubmitEmail e SubmitRawEmail (contrato testado com HTTP simulado)
- [x] OCI SMTP (adaptador SMTP com host oficial do GetEmailConfiguration)
- [x] SMTP externo com TLS obrigatório e proteção SSRF / DNS rebinding
- [x] Transporte simulado só fora de produção (`EDUCAMAIL_TRANSPORTE_SIMULADO`, ignorado em produção)
- [~] Envio real por HTTPS e SMTP na OCI

## Fase 5 — Domínios
- [x] Compartilhado: slug reservado globalmente, sem colisão
- [x] Próprio: provisionamento idempotente (domínio, DKIM, return path opcional, approved sender explícito; `opc-retry-token`, 409 reconciliado por List*)
- [x] Registros DNS reais vindos da OCI; SPF mesclado (nunca dois registros); DMARC p=none
- [x] Verificação DNS + estado OCI com backoff no cron; ativação só após teste
- [~] Homologação real (depende de credencial OCI e domínio registrado)

## Fase 6 — Painel da escola
- [x] Configurações > Integrações > E-mail (três modalidades, estados, DNS copiável, teste, histórico)
- [x] Remetentes por departamento com herança explícita
- [x] Histórico com filtros, paginação, detalhe minimizado, exportação CSV autorizada

## Fase 7 — Fila
- [x] Outbox transacional (tabela é a fila), SKIP LOCKED, lease e recuperação
- [x] Filas por categoria (crítica > transacional > marketing) com reserva de capacidade para crítica
- [x] Justiça entre escolas (`DistribuidorFilaService`, lote = peso × 5 por rodada)
- [x] Retry exponencial com jitter; falha permanente sem retry; DLQ e reprocessamento autorizado
- [x] Resultado incerto (timeout após submissão) → `unknown` e reconciliação
- [x] OTP expira antes de retry inútil
- [x] Workers (`educamail_worker`, `educamail_reconciliar`, `educamail_retencao`) com lock e saída limpa sem migration

## Fase 8 — Logs e supressões
- [x] Logging Search com janela sobreposta, paginação, dedupe e checkpoint
- [x] Correlação por Message-ID assinado (HMAC); evento sem correlação fica não conciliado
- [x] Supressões OCI sincronizadas para escopo global; locais por escola
- [~] Habilitar OCI Logging por domínio (ação no console OCI — `HOMOLOGACAO.md`)

## Fase 9 — Templates
- [x] Versionados por módulo, padrão da plataforma + personalização por escola
- [x] Variáveis permitidas, escape por contexto, HTML sanitizado (HTMLPurifier)
- [x] Prévia com dados fictícios e teste controlado (só para o e-mail do usuário, limite por hora)

## Fase 10 — Quotas
- [x] Quota diária atômica por escola/categoria e limite global por minuto com reserva crítica (teste com processos concorrentes)
- [x] Rate limit por escola e limite de envios de teste (10/hora)

## Fase 11 — Integração com módulos
- [x] `EmailService` legado roteia para EducaMail quando a escola está ativa (um caminho só, sem fallback silencioso)
- [x] Financeiro (régua de cobrança), Matrícula (esteira e OTP crítico), Autenticação (recuperação de senha crítica, com expiração)
- [x] Master (código de acesso) e App Educa (código) via remetente institucional, com fallback explícito ao MAIL_* quando não configurado
- [-] EducaStart, EducaShop, EducaClass, EducaClub, Acadêmico, Comunicação, AVA: não enviam e-mail hoje (inventário); nada criado

## Fase 12 — Campanhas
- [x] Rascunho, segmento por cadastro existente, prévia, teste, agendamento no fuso, aprovação por outra pessoa
- [x] Lotes, pausa, cancelamento, relatório; dedupe; preferência e base legal
- [x] Descadastro assinado, idempotente, sem login; List-Unsubscribe + One-Click

## Fase 13 — Segurança
- [x] RBAC granular (8 chaves na matriz de permissões) e isolamento por banco
- [x] CSRF, validação, rate limit de teste, auditoria
- [x] Segredos cifrados/mascarados; logs sem segredo/corpo/OTP; POST do EducaMail fora do log de erro geral
- [x] Retenção e minimização (corpo de críticos apagado após sucesso; anexos só sem outra referência)

## Fase 14 — Testes e documentação
- [x] Testes unitários e de integração (MySQL descartável): 42 testes nos três arquivos do EducaMail
- [x] Regressão da suíte existente (85 OK / 10 falhas, nenhuma em arquivo do EducaMail; ver `DELIVERY_REPORT.md`)
- [x] Revisão `code-reviewer` e `migration-checker` (achados e correções em `DELIVERY_REPORT.md`)
- [x] Docs: `INSTALACAO.md` (instalação, env vars, crons, rollback), `GUIA_MASTER.md`, `GUIA_ESCOLA.md`, `IAM.md`, `ARQUITETURA.md`, `DELIVERY_REPORT.md`
- [~] Homologação real — ver checklist em `HOMOLOGACAO.md`
