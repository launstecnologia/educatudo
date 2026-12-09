# Roteiro de teste — Boleto BB por CNAB 240 (remessa e retorno)

Objetivo: emitir **um boleto real de valor baixo**, registrar no Banco do Brasil por arquivo de remessa,
pagar, importar o retorno e ver a parcela baixada sozinha no Financeiro.

Tempo total: 2 a 3 dias úteis (o banco devolve cada retorno no dia útil seguinte).

---

## Parte 1 — O que pedir antes de começar

### 1.1 À escola (financeiro / direção)

| Dado | Exemplo | Onde entra no sistema |
|---|---|---|
| Razão social | COLEGIO EXEMPLO LTDA | Configurações → Instituição (unidade) |
| CNPJ da conta que recebe | 12.345.678/0001-95 | Configurações → Instituição (unidade) |
| Endereço completo da unidade: rua e número, bairro, CEP, município, UF | Rua A, 100 · Centro · 14000-000 · Ribeirão Preto · SP | Configurações → Instituição (unidade) |
| Multa por atraso (%) | 2 | Financeiro → Configurações |
| Juros ao mês (%) | 1 | Financeiro → Configurações |
| Dias de carência antes de cobrar multa/juros | 0 | Financeiro → Configurações |
| Desconto de pontualidade (%) e dia limite | 10% até o dia 5 | Financeiro → Configurações |
| **Último nosso número emitido no sistema antigo** (só na migração) | 1234567 0000004521 | Carteira → Próximo Nosso Número (usar o seguinte: 4522) |
| **Última sequência de remessa enviada ao BB** (só na migração) | 318 | Carteira → Próxima sequência de remessa (usar 319) |

### 1.2 Ao gerente do Banco do Brasil (conta PJ da escola)

| Dado | Exemplo | Observação |
|---|---|---|
| Agência e dígito | 1234-5 | |
| Conta corrente e dígito | 12345678-9 | |
| **Número do convênio de cobrança** | 1234567 | Normalmente 7 dígitos |
| **Carteira** | 17 | A mais comum para escola |
| **Variação da carteira** | 019 | Vem junto com a carteira |
| Layout liberado | CNAB 240 | Pedir para liberar se o convênio estiver em CNAB 400 |
| Quem emite o boleto e quem distribui | Cliente emite e distribui | Padrão do sistema: código 2 e 2 |
| O convênio precisa de **fase de teste/homologação**? | Sim/Não | Depende da agência |
| Por onde enviar a remessa e baixar o retorno | Internet banking PJ (Gerenciador Financeiro) → Cobrança → Transmissão de arquivos | Confirmar o caminho e quem tem acesso |
| O código da carteira no arquivo é 7? | Sim | O sistema usa 7 para carteira 17. Se o gerente disser outro, preencher em "Modalidade" |

### 1.3 Para a parcela de teste

- Um **responsável real da equipe** (vai pagar R$ 5 a R$ 10) com:
  - **CPF válido** (o sistema recusa CPF com dígito errado — o banco também recusaria);
  - **endereço completo**: rua e número, bairro, CEP, cidade, UF.
- Um aluno de teste com **contrato ativo** no nome desse responsável.
- Uma parcela **em aberto, com vencimento futuro** (de 5 a 15 dias à frente) e valor baixo.

---

## Parte 2 — Cadastro no sistema (painel da escola: `/admin`)

### Passo 1 — Unidade (beneficiário)
**Configurações → Instituição** (`/admin/unidades`)

Preencher na unidade que recebe: razão social, CNPJ, endereço, bairro, CEP, município e UF.
Sem isso a carteira não emite: aparece "Complete o cadastro da unidade… Falta: …".

### Passo 2 — Regras de cobrança
**Financeiro → Configurações** (`/admin/finance/settings`)

Multa (%), juros ao mês (%), dias de carência, desconto de pontualidade (% e dia).
Esses valores vão para dentro do boleto registrado no banco, no momento em que o título é criado.
Mudar depois não altera boletos já gerados.

### Passo 3 — Carteira BB
**Financeiro → Remessa e Retorno → Carteiras → Nova carteira** (`/admin/finance/cnab/carteiras`)

| Campo | O que colocar |
|---|---|
| Unidade | A unidade do Passo 1 |
| Nome da carteira | Ex.: "BB Colégio — Carteira 17" |
| Agência / dígito | Dados do gerente |
| Conta / dígito | Dados do gerente |
| Convênio | Dado do gerente (só números) |
| Carteira | 17 |
| Variação | 019 (ou a informada) |
| Modalidade | **Deixar em branco** (o sistema usa 7). Só preencher se o gerente indicar outro código |
| Código emissão / distribuição | Em branco (padrão 2 = cliente emite e distribui) |
| Ambiente operacional | Homologação |
| Status | Em homologação |
| Próxima sequência de remessa | 1 no teste. **Na migração: a última do sistema antigo + 1** |
| Próximo Nosso Número | 1 no teste. **Na migração: o último do sistema antigo + 1** |
| Usar como padrão | Marcar |

> As duas sequências **só avançam**: se digitar um número menor que o atual, o sistema mantém o atual.
> Isso evita repetir nosso número já registrado no banco.

### Passo 4 — Responsável e contrato de teste
**Alunos → (aluno de teste) → Responsáveis**: conferir CPF e endereço completo do responsável financeiro.
**Financeiro → Contratos**: contrato **ativo** com esse responsável e a parcela de teste em aberto.

O CPF usado no boleto é o do **contrato**; o endereço vem do **cadastro do responsável**.

---

## Parte 3 — Teste ponta a ponta

### Dia 1 — Gerar e enviar

1. **Gerar o título** — Remessa e Retorno → **Títulos** → escolher a carteira → marcar a parcela de teste → **Gerar títulos selecionados**.
   - Se a parcela for recusada, a mensagem diz o motivo (CPF inválido, endereço incompleto…). Corrija o cadastro e tente de novo.
   - Confira na lista: nosso número, pagador, vencimento e valor.
2. **Conferir o boleto de teste** — na lista de títulos, botão **Teste** (PDF marcado como NÃO PAGÁVEL). Confira beneficiário, pagador, valor, vencimento, multa/juros/desconto nas instruções.
   - O PDF pagável só é liberado depois que o banco confirmar o registro (Dia 2).
3. **Gerar a remessa** — **Remessas → Nova** → marcar o título → **Gerar arquivo imutável** → **Baixar**.
   - Nome do arquivo: `CB` + sequência + data, ex.: `CB0000109122026.rem`.
4. **Validar antes de enviar** — no internet banking PJ do BB, usar o **validador de arquivos** (se o banco oferecer). Se apontar erro, guarde a mensagem/print e envie para o time de sistema **antes** de transmitir.
5. **Transmitir** — internet banking PJ → Cobrança → Transmissão de arquivos → enviar o `.rem`. Guarde o protocolo.
6. **Informar envio** — no sistema, abrir a remessa → **Informar envio** (colar o protocolo). O título passa para "enviado".

### Dia 2 — Retorno do registro

7. **Baixar o retorno** no internet banking (arquivo `.ret`, normalmente disponível no dia útil seguinte).
8. **Importar** — Remessa e Retorno → **Retornos** → **Importar** → escolher o `.ret`.
   - A prévia mostra cada nosso número, o código de movimento e o título encontrado.
   - O sistema recusa: arquivo já importado, e arquivo de **outro convênio**.
9. **Processar** — **Confirmar processamento**.
   - Movimento **02 (entrada confirmada)** → título **registrado** e **PDF pagável liberado**.
   - Movimento **03 (entrada rejeitada)** → título **rejeitado**; o motivo do banco aparece em **Inconsistências**. Corrigir o cadastro e gerar um título novo para a parcela (o sistema permite).
10. **Pagar** — baixar o PDF pagável (ou copiar a linha digitável) e pagar pelo app de **outro banco**.

### Dia 3 — Retorno do pagamento

11. **Baixar e importar** o novo `.ret` → **Confirmar processamento**.
    - Movimento **06 (liquidação)** → título **liquidado/pago** e a **parcela fica "Pago" no contrato**, com o pagamento registrado (valor e data do banco).
12. **Conferir**:
    - Financeiro → Contratos → (contrato de teste): parcela **Pago**.
    - Remessa e Retorno → **Inconsistências**: vazio. Se o valor pago for menor que o esperado ou a parcela já estiver paga por outro meio, aparece aviso aqui.
    - Extrato do BB: crédito do valor menos a tarifa.

### Opcional — casos que vale testar

- Gerar um título com **CPF errado** → deve ser recusado com o motivo na tela.
- Pagar **antes** do dia do desconto → valor pago com desconto, parcela baixada sem aviso.
- Importar o **mesmo retorno duas vezes** → o sistema recusa.

---

## Parte 4 — Checklist de homologação

Em **Remessa e Retorno → Homologação**, marcar cada item com evidência anexada
(print do validador, `.rem`, `.ret`, comprovante de pagamento). Com todos os itens marcados e
ao menos uma evidência, a carteira pode ser **homologada**.

Depois de homologada: mudar a carteira para **Ambiente operacional: Produção**.

---

## Problemas comuns

| Sintoma | Causa provável | O que fazer |
|---|---|---|
| "CPF/CNPJ do responsável financeiro inválido" | Dígito errado no contrato | Corrigir o CPF no contrato |
| "Endereço do responsável incompleto (CEP, cidade…)" | Cadastro do responsável sem endereço | Completar em Alunos → Responsáveis |
| "Complete o cadastro da unidade… Falta: …" | Unidade sem CNPJ/endereço | Configurações → Instituição |
| Retorno "de outro convênio" | Convênio do arquivo ≠ convênio da carteira | Conferir convênio cadastrado ou se o arquivo é de outra conta |
| Item do retorno em "revisão" / "título não encontrado" | Nosso número não existe no sistema (ex.: boleto emitido no sistema antigo) | Importar os boletos antigos em aberto antes de processar |
| Movimento 03 com motivo | Banco recusou o registro | Ver o código do motivo em Inconsistências e corrigir o dado |
