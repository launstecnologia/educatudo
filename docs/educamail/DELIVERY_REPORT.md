# EducaMail 1.0 — relatório de entrega

Data: 2026-12-06. Escopo: `SPEC_EducaMail.md` integral. Nada foi aplicado em produção, nenhum commit/push/deploy foi feito e nenhuma campanha real foi enviada.

## 1. Resumo

O EducaMail está implementado como módulo opcional do monólito (`backend/app/Modulos/educamail/`), desligado por padrão. Com ele ativo numa escola, todo e-mail automático dela passa a sair pela OCI Email Delivery (ou pelo SMTP próprio da escola) através de uma fila com quotas, retry, conciliação por logs e supressões; sem ele, o comportamento atual não muda. Ficou pendente só o que depende de você: credencial OCI, domínio, DNS, ativação do OCI Logging e a aplicação das migrations nos bancos reais (`HOMOLOGACAO.md`).

## 2. O que foi entregue

| Área | Entrega |
|---|---|
| Banco | `2026_12_06_educamail_master.sql` e `2026_12_06_educamail.sql` (só criação; rollbacks completos) |
| Adaptadores OCI | Assinatura de requisição (RSA-SHA256), plano de controle (domínios, DKIM, senders, return path, supressões, work requests), envio HTTPS (SubmitEmail/SubmitRawEmail), SMTP, Logging Search. Cliente próprio em cURL: não existe SDK PHP oficial. |
| Transportes | OCI HTTPS, SMTP (OCI ou próprio, TLS obrigatório, anti-SSRF/rebinding), simulado só fora de produção |
| Master | `/master/integracoes/educamail`: provedor e credenciais cifradas com rotação, testes de API/SMTP/envio, domínios com registros DNS reais, escolas (limites, peso, suspensão), monitoramento (consumo, fila, coletas, eventos), supressões globais, auditoria |
| Escola | `/admin/educamail`: três modalidades, remetentes por departamento, teste e ativação, modelos versionados com prévia e teste, histórico com reprocessamento autorizado e exportação, supressões e consentimentos, campanhas com aprovação, agendamento, pausa e relatório |
| Público | Descadastro assinado `GET confirma / POST aplica`, List-Unsubscribe One-Click (RFC 8058) |
| Fila | Outbox no banco da escola, `SKIP LOCKED` + lease, prioridade por categoria com reserva para críticos, quotas atômicas, justiça entre escolas, retry com jitter, DLQ, `unknown` sem reenvio cego, expiração de OTP |
| Crons | `educamail_worker.php`, `educamail_reconciliar.php`, `educamail_retencao.php` |
| Integrações | `EmailService` legado (um caminho só), recuperação de senha, régua de cobrança, esteira de matrícula e OTP de assinatura, 2FA do Master, App Educa |
| Permissões | 8 chaves `educamail_*` na matriz do admin |
| Docs | `ARQUITETURA.md`, `oci-contracts.md`, `IAM.md`, `INSTALACAO.md`, `GUIA_MASTER.md`, `GUIA_ESCOLA.md`, `HOMOLOGACAO.md`, `IMPLEMENTATION_STATUS.md`; registro em `doc_sistema/estrutura.md`, `mapa.md`, `cron/README.md`, `especificacoes/tasks.md` |

Contratos OCI conferidos na documentação oficial e no SDK oficial gerado da mesma especificação (`oci-contracts.md`). Instance Principal e IP dedicado ficaram fora (registrado).

## 3. Testes executados (resultados reais)

Ambiente: container `php_app_educatudo` (PHP 8.2) e MySQL 8 descartável `mysql_db_educatudo`.

| Suíte | Resultado |
|---|---|
| `tests/Modulos/EducaMailSegurancaTest.php` | 16/16 OK |
| `tests/Modulos/EducaMailOciTest.php` | 14/14 OK |
| `tests/Modulos/EducaMailMysqlTest.php` (`EDUCAMAIL_MYSQL_TESTE=1`) | 12/12 OK, 124 asserções — aplica as duas migrations num banco descartável, roda fila, quotas concorrentes, campanhas, logs, retenção, renderiza as 10 telas da escola com dados reais e executa os rollbacks (nenhuma tabela `educamail_%` sobra) |
| `Sec04CodigoAcessoMasterTest`, `ConfiguracaoFinanceiraServiceTest` (tocados pela integração) | 2/2 e 7/7 OK |
| Telas do Master (render com `E_ALL` como exceção) | OK |
| Crons no container sem migration | saída 0, sem log de erro |

Regressão da suíte existente, arquivo por arquivo: **85 OK, 10 com falha**. Antes do EducaMail: 77 OK, 14 com falha (a linha de base salva tem só o total, não a lista). Nenhuma das 10 falhas passa por arquivo alterado pelo EducaMail; o motivo de cada uma:

- `BancarioFase02/04/05/06Test`: "OpenAPI oficial não encontrada" — o arquivo de contrato do Bancário não está no container (outra frente de trabalho).
- `BancarioMigrationTest`, `EducaFiscalMigrationTest`: `mysqli_sql_exception: Connection refused` — esses testes procuram outro servidor MySQL, não o do container.
- `MuralRecadoAlunoServiceTest`, `MuralContagemDuplicadaCaracterizacaoTest`, `MuralDashboardContagemConsolidacaoTest`: testes desalinhados com o código atual do Mural (chave `aluno_destino`, SQL esperado, cache `v2` × `v3`).
- `Sec10F01F05Test`: espera exceção de CSRF para `/jogo-milhao/abandonar`, removida de `config/csrf_excecoes.php` por uma alteração local de 04/12 (anterior ao EducaMail, preservada como estava).

Não testado por depender de recurso externo: chamadas reais à OCI, DNS real, entrega real (ver seção 6).

## 4. Correções feitas durante a validação

- Monitoramento consultava coluna inexistente (`quantidade` → `enviados`).
- Crons falhavam a cada minuto sem a migration aplicada: agora saem limpos.
- Retenção podia apagar arquivo de anexo compartilhado por deduplicação: agora só apaga sem outra referência.
- Página de descadastro exibia e auditava o e-mail completo: agora mascarado.
- Itens da spec que faltavam: prévia de modelo com dados fictícios, envio de teste de modelo e limite de testes por hora.

## 5. Revisões (`code-reviewer` e `migration-checker`)

**migration-checker** — veredito "pode rodar", sem bloqueante (idempotente, nada destrutivo no legado, rollback completo e na ordem de FKs, sem `escola_id` no tenant, charset/engine iguais ao legado, compatível com o splitter). Ajustes aplicados direto no `CREATE` (as migrations ainda não foram aplicadas em nenhum banco real):

- Índice da fila `(estado, na_dlq, prioridade, disponivel_em)` e reivindicação com uma consulta por estado: o `IN` + `ORDER BY prioridade` forçava filesort, e com `FOR UPDATE SKIP LOCKED` isso trava todas as linhas elegíveis, podendo parar workers concorrentes. `EXPLAIN` em MySQL 8 depois do ajuste: `key: idx_educamail_fila`, `Using where; Using index`, sem filesort.
- `message_id_header` passou a `UNIQUE`; novo índice `(estado, criado_em)` para a retenção.
- `educamail_supressoes.contagem` de `TINYINT` para `SMALLINT`, com teto no upsert (evita erro de faixa em modo estrito).
- Master: índices `(conciliado, escola_id, ocorrido_em)` para a conciliação e `(conciliado, recebido_em)` para a retenção de eventos OCI.
- Mantidos como estão, por decisão: FKs omitidas em colunas que apontam para mensagens apagáveis pela retenção; ausência de FK para `escolas` no master (`escola_id = 0` é o contador global); valores de estado das mensagens em inglês (contrato com a OCI e com os testes).

**code-reviewer** — veredito inicial "reprovado". Isolamento de tenant, prepared statements, CSRF, escape das views e o desvio do `EmailService` estavam corretos. Todos os achados críticos e importantes foram corrigidos:

| Achado | Correção |
|---|---|
| `AuditMiddleware` gravava o `$_POST` das rotas do EducaMail (chave PEM da OCI no Master, HTML, e-mails) na trilha de auditoria | Rotas `/admin/educamail`, `/master/integracoes/educamail` e `/educamail/descadastro` fora do payload de auditoria (mesma regra do log de erro) |
| `provedor VARCHAR(20)` não cabia `oci_https_institucional`: o fallback crítico nunca saía e gastava cota | Coluna para `VARCHAR(40)`; cota devolvida se a marcação falhar |
| Escola desabilitada no Master continuava desviando o legado para uma fila que o worker não lê | `RoteadorLegado` exige também `habilitado = 1` no master |
| "Desativar" deixava a fila presa para sempre | O worker esvazia o que entrou enquanto estava ativa; campanhas em andamento são pausadas |
| Aprovação dupla contornável editando a campanha de outra pessoa | Coluna `editado_por`; quem criou ou editou por último não aprova |
| Teste de campanha ia para qualquer endereço, sem aprovação | Só para o e-mail do usuário logado |
| Retenção: DLQ e corpo de críticos em `failed`/`unknown`/expirados ficavam para sempre; público de campanha nunca saía | Corpo crítico apagado 1 dia após qualquer estado final ou expiração; DLQ sai na retenção; público de campanhas encerradas é apagado |
| Anexo: arquivo órfão em rollback e corrida com a retenção | Arquivo novo removido no rollback; lock nomeado (`GET_LOCK`) por arquivo entre enfileiramento e retenção |
| Um destinatário com erro travava a campanha; público congelado fora de transação | Destinatário com erro vira `ignorado` com motivo; estado + público na mesma transação; público acima de 50.000 pausa a campanha com motivo (antes era cortado em silêncio) |
| Login do Master preso à OCI em falha definitiva | Falha definitiva ou erro antes do envio voltam ao `MAIL_*`; resultado incerto não reenvia (evita código duplicado); supressão continua bloqueando |
| Crons (ex.: régua de cobrança) nunca passavam pelo EducaMail | `CronMultiTenantHelper` informa a escola corrente ao `RoteadorLegado`; web e cron seguem a mesma regra |
| `remetenteAtivo()` não conferia a escola dona | Consulta filtra pela escola (ou remetente da plataforma no institucional) |
| Domínio próprio reservável por outra escola indefinidamente | Reserva sem DNS comprovado (sem SPF e DKIM) há mais de 7 dias passa a quem pede, com auditoria |

Sugestões aplicadas: credencial com parâmetro nomeado; reprocessamento bloqueado para mensagem de campanha fora de envio; revogação de consentimento só audita quando altera; erro inesperado em ação de aprovação vira mensagem amigável com log sanitizado; menu "E-mail da escola" para quem tem só consulta, modelos ou supressões; docblocks dos crons; script local só roda com `APP_ENV=local/development`.

Não alterado, com motivo: OTP enviado por `send()` sem contexto (não há chamador assim hoje — todos os códigos passam por `sendPasswordReset` ou pela esteira com categoria `critica`); queda no `DATA` do SMTP já é classificada como incerta; `url_publica` vinda do host da requisição (o tenant é resolvido pelo próprio host); monitoramento abre até 50 conexões de tenant por carregamento (aceitável no volume atual); exportação com e-mail completo (protegida por `educamail_exportar`, documentado no guia).

Testes depois de todas as correções: `EducaMailSegurancaTest` 16/16, `EducaMailOciTest` 14/14, `EducaMailMysqlTest` 12/12 (124 asserções, com teste novo para desativação, liberação no master e tamanho do provedor, e cenário de contorno da aprovação). Regressão completa: 85 OK, as mesmas 10 falhas sem relação. Crons: saída 0.

## 6. Pendências externas (dependem de você)

1. Usuário, grupo e políticas IAM na OCI (`IAM.md`), API key e, se usar SMTP, SMTP credential.
2. Cadastro no Master, teste de API e de envio.
3. Domínio compartilhado: provisionar e publicar SPF/DKIM/return path/DMARC no DNS.
4. Habilitar o OCI Logging (accepted/relayed) em cada domínio.
5. Aplicar as migrations em `/master/migrations` e instalar os crons.
6. Escola piloto e roteiro completo de `HOMOLOGACAO.md`.
7. Confirmar na primeira chamada real: política IAM do envio HTTPS e resource-type de leitura de logs (`IAM.md`, "A confirmar").

## 7. Riscos e observações

- `MASTER_ENCRYPTION_KEY` não pode ser trocada sem recadastrar credenciais (e invalida links de descadastro já enviados).
- "Aceito" pela OCI não é "entregue": o estado final depende do OCI Logging habilitado; sem ele as mensagens ficam em `accepted`.
- Abertura e clique nunca são apresentados como leitura confirmada.
- O `EmailService` legado desliga validação de certificado TLS (`verify_peer`); não foi alterado para não mudar produção. O EducaMail não faz isso.
- Arquivos alterados fora do módulo: `Core/App.php`, `Core/AdminPermissionMatrix.php`, `Core/cron_multi_tenant_helper.php` (informa a escola corrente ao EducaMail), `Middleware/AuditMiddleware.php`, `Infra/Services/EmailService.php`, menu lateral do admin, serviços de financeiro, matrícula, App Educa e código de acesso do Master, rotas e telas do Master, `.env.example`, docs. Alterações pontuais; mudanças locais pré-existentes do repositório foram preservadas.
