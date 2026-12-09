# Roteiro de teste — Boleto BB por CNAB 240 (remessa e retorno)

Objetivo: validar a cobrança BB por arquivo de remessa **sem risco para os boletos do sistema atual**, em duas fases:

- **Fase A — Teste oficial do BB (arquivo "TS"):** o banco processa a remessa e devolve um retorno de teste,
  **sem registrar boleto nenhum**. Valida o arquivo, o convênio e a leitura do retorno. Nada é cobrado.
- **Fase B — Um boleto real de R$ 5:** só depois da Fase A aprovada. Registra, paga, importa o retorno
  e confere a parcela baixada sozinha no Financeiro.

Tempo total: 3 a 5 dias úteis (o banco devolve cada retorno no dia útil seguinte).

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
| **Mudar o intercâmbio eletrônico (EDI) da escola de ATIVO para TESTE** (Fase A) | Pedido à agência | Enquanto estiver em TESTE, **o sistema atual não pode enviar remessas** (o BB as trataria como teste). Combinar um dia sem remessa do sistema atual |
| Voltar o intercâmbio para ATIVO (fim da Fase A) | Pedido à agência | Antes da Fase B |

> **Atenção:** o manual do BB diz que, com o intercâmbio em TESTE, não se deve enviar arquivos de produção.
> Combine com o financeiro uma janela (ex.: um dia) em que o sistema atual não transmita remessas.

### 1.3 Para a parcela de teste

- Um **responsável real da equipe** (vai pagar R$ 5 a R$ 10) com:
  - **CPF válido** (o sistema recusa CPF com dígito errado — o banco também recusaria);
  - **endereço completo**: rua e número, bairro, CEP, cidade, UF.
- Um aluno de teste com **contrato ativo** no nome desse responsável.
- **Duas parcelas em aberto, com vencimento futuro** (de 5 a 15 dias à frente) e valor baixo:
  a primeira para a Fase A (teste TS) e a segunda para a Fase B (boleto real).

---

## Parte 2 — Cadastro no sistema (painel da escola: `/admin`)

### Passo 1 — Unidade (beneficiário)
**Configurações → Instituição** (`/admin/unidades`)

Preencher na unidade que recebe: razão social, CNPJ, endereço, bairro, CEP, município e UF.
Sem isso a carteira não emite: aparece "Complete o cadastro da unidade… Falta: …".

### Passo 2 — Regras de cobrança
**Financeiro → Configurações** (`/admin/finance/settings`)

Multa (%), juros ao mês (%), desconto de pontualidade (% e dia).
Esses valores vão para dentro do boleto registrado no banco, no momento em que o título é criado.
Mudar depois não altera boletos já gerados.

> **Carência não vale no boleto BB:** o banco só aceita multa a partir do dia seguinte ao vencimento e não tem
> carência de juros. Mesmo com "dias de carência" configurado, multa e juros começam no dia seguinte ao vencimento.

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
| Ambiente operacional | **Homologação** na Fase A (remessas saem com a marca de teste "TS"). **Produção** na Fase B |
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

### Fase A — Teste oficial do BB (sem registrar boleto)

Pré-requisitos: agência mudou o intercâmbio da escola para **TESTE**; carteira em **Ambiente: Homologação**;
o sistema atual não vai transmitir remessas nesse período.

1. **Gerar o título** — Remessa e Retorno → **Títulos** → escolher a carteira → marcar a **primeira** parcela de teste → **Gerar títulos selecionados**.
   - Se a parcela for recusada, a mensagem diz o motivo (CPF inválido, endereço incompleto…). Corrija o cadastro e tente de novo.
   - Confira na lista: nosso número, pagador, vencimento e valor.
2. **Conferir o boleto** — na lista de títulos, botão **Teste** (PDF marcado como NÃO PAGÁVEL). Confira beneficiário, pagador, valor, vencimento, multa/juros/desconto nas instruções.
3. **Gerar a remessa** — **Remessas → Nova** → marcar o título → **Gerar arquivo imutável** → **Baixar**.
   - A mensagem na tela deve dizer **"ARQUIVO DE TESTE (TS)"**.
4. **Validar** — no internet banking PJ, passar o `.rem` no **validador de arquivos** (se houver). Erro? Guarde o print e envie ao time de sistema antes de transmitir.
5. **Transmitir** — internet banking PJ → Cobrança → Transmissão de arquivos → enviar o `.rem`. Guarde o protocolo.
6. **Informar envio** — no sistema, abrir a remessa → **Informar envio** (colar o protocolo).
7. **No dia útil seguinte, baixar o retorno de teste** (`.ret`) no Gerenciador Financeiro.
8. **Importar e processar** — **Retornos → Importar** → **Confirmar processamento**.
   - **02 (entrada confirmada)**: arquivo aprovado pelo banco. O título fica "registrado", mas o **PDF pagável continua bloqueado** (é teste; o boleto não existe no banco).
   - **03 (entrada rejeitada)**: o motivo aparece em **Inconsistências**. Corrija e repita a Fase A.
9. **Fim da Fase A** — pedir à agência para voltar o intercâmbio para **ATIVO**. O sistema atual volta a transmitir normalmente.

### Fase B — Um boleto real

Pré-requisitos: Fase A aprovada; intercâmbio **ATIVO**; carteira mudada para **Ambiente: Produção**.

> Se o sistema atual continuar emitindo no **mesmo convênio**, use no sistema novo um **Próximo Nosso Número alto**
> (ex.: 9000000001) que o sistema atual nunca alcance, para não repetir número. Na migração definitiva, use uma
> carteira nova com o número seguinte ao do sistema antigo.

10. **Gerar o título** da **segunda** parcela de teste, **gerar a remessa** (agora sem "TS"), **transmitir** e **informar envio** (passos 1 a 6).
11. **Retorno do registro** (dia útil seguinte) → importar → **02**: título registrado e **PDF pagável liberado**.
12. **Pagar** o boleto (PDF ou linha digitável) pelo app de **outro banco**.
13. **Retorno do pagamento** (dia útil seguinte) → importar → **06 (liquidação)**: título pago e a **parcela fica "Pago" no contrato**.
14. **Conferir**:
    - Financeiro → Contratos → (contrato de teste): parcela **Pago**, com valor e data do banco.
    - Remessa e Retorno → **Inconsistências**: só itens esperados. Com o sistema atual no mesmo convênio, os boletos dele aparecem como "título não encontrado" — **é normal**, não alteram nada no sistema novo.
    - Extrato do BB: crédito do valor menos a tarifa.
    - Avisar o financeiro/contabilidade: o crédito de R$ 5 é de teste.

**Retorno com os dois sistemas no mesmo convênio:** o BB gera um único retorno por convênio. Baixe o arquivo,
importe no sistema atual como sempre e importe **uma cópia** no sistema novo.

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
