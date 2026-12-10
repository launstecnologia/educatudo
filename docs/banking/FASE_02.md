# Fase 02 — Núcleo bancário

Entrega do núcleo, sem tela, sem HTTP ao Banco do Brasil e sem migration no banco da aplicação. Os recebíveis continuam em `finance_installments` e `finance_charges`. O checkout Asaas do EducaShop e o faturamento da plataforma não foram alterados.

## Contratos oficiais

| Produto | Versão | SHA-256 |
|---|---|---|
| Cobranças | 3.2.2 | `68b5f03853ab28c876ef2053c829620f6052666f883f86c34956dfe923b1522d` |
| Pix | 2.10.7 | `9a9eb678cffb604ff4de7e8c0512fe32dd36e955d2ee00afadab8846f285cfe1` |

Arquivos em `backend/app/Modulos/bancario/Catalogo/contratos/`. O descritor só lista operação, host, token e escopo que existem nesses JSON. Pix Automático (`/cobr`, `/rec`, `/solicrec`) fica fora do MVP. O guia de webhook do portal continua pendente.

## Onde o código ficou

`backend/app/Modulos/bancario/` — módulo opcional, default desligado.

- Contratos: provedor, autenticação, boleto, BolePix, Pix, webhook, conciliação, devolução e porta de liquidação.
- `DescritorBancoDoBrasil` lê o OpenAPI e recusa conexão real nesta fase.
- `ProvedorSimulado` cobre sucesso, credencial, rate limit, timeout antes/depois, BolePix num único título. Proibido em produção.
- Cofre AES-256-GCM com AAD `tenant|integração|ambiente|propósito`, rotação por `key_id` e resposta write-only.
- Roteador por finalidade (mensalidade, educashop, avulsa). Empate é erro. Sem rota configurada pela escola, o núcleo não escolhe banco sozinho.
- Emissor reserva operação e título antes do provedor. Timeout depois do registro vira `desconhecido` e a reemissão é recusada até a consulta.
- Processador deduplica, ignora regressão de estado e manda divergência para conciliação.
- `BaixaRecebivelService` decide e não grava financeiro, pedido, estoque ou ledger. Sandbox e homologação nunca quitam recebível.
- Fila própria com lease, retomada e DLQ. O cron `backend/cron/bancario_fila.php` só recupera lease; não emite cobrança e não usa `AIJobService`.

## Dados

Tenant, sem coluna de escola: `2026_12_04_bancario_nucleo.sql` e o rollback. A trava gerada impede dois títulos ativos da mesma origem e ambiente, mesmo em integrações diferentes. Outro ambiente pode coexistir.

Master, sem ciphertext: `2026_12_04_bancario_nucleo_master.sql`. Catálogo (`banco_do_brasil` habilitado, `simulado` desligado) e mapa `uuid → escola_id` (`INT UNSIGNED`, o mesmo tipo de `escolas.id`). A chave de devolução é única por integração e ambiente. O webhook do provedor simulado recusa chamada nesta fase.

`finance_bank_accounts` segue sendo a conta de caixa do razão. `finance_payments` não foi alterada.

```mermaid
flowchart LR
  rota[Roteador por finalidade]
  emissor[Emissor]
  sim[Provedor simulado]
  bb[Descritor BB sem HTTP]
  titulo[bancario_titulos]
  fin[finance_installments e finance_charges]
  rota --> emissor
  emissor --> sim
  emissor --> bb
  emissor --> titulo
  titulo -.->|fase 02 não grava| fin
```

## Evidência

PHPUnit 9.6.34, 10 testes, 102 assertions, todos passando:

- `backend/tests/Modulos/BancarioFase02Test.php`
- `backend/tests/Modulos/BancarioMigrationTest.php`

O teste de migration criou três bancos locais descartáveis em `127.0.0.1:3307` (`educatudo_bancario_fase02_*`), aplicou tenant e master, comprovou a trava entre duas integrações, a separação entre duas escolas, o mapa do master, a redação de `client_secret` na fila, o rollback e apagou os bancos. Nenhum banco da aplicação foi migrado. Nenhuma cobrança real foi emitida.

## Decisão de produto — a escola escolhe o banco

A escola escolhe a instituição com a qual vai receber. Asaas entra no mesmo catálogo que Banco do Brasil, Itaú e os demais: é um provedor do módulo, com as credenciais da própria escola, e o recebimento cai na conta Asaas dessa escola.

Mensalidade, cobrança avulsa e EducaShop seguem a rota que a escola gravar para cada finalidade. A escola pode apontar a loja para Asaas e a mensalidade para o Banco do Brasil, ou os dois para o mesmo banco.

O Asaas gravado em `asaas_master_config` continua sendo o faturamento da plataforma (TudiCoins e créditos do EducaTudo). Ele não é o banco padrão da escola nem o caixa automático da loja.

Enquanto o módulo estiver desligado, o checkout atual da loja permanece como está. Quando a escola ativar uma rota de finalidade `educashop`, o pedido passa a emitir pelo provedor escolhido.

## Fase 03

A tela da escola e o catálogo do master estão em `docs/banking/FASE_03.md`. OAuth, boleto real, webhook e baixa no financeiro continuam nas fases seguintes.
