# Fase 05 — Boleto e BolePix no sandbox

O registro usa um único `POST /boletos` em `https://api.sandbox.bb.com.br/cobrancas/v2`, com o token da fase 4 e a `gw-dev-app-key` na query, como o contrato declara. BolePix manda `indicadorPix` `S` nesse mesmo pedido e guarda código de barras e EMV no mesmo título. Não chama `gerar-pix` nem cria uma segunda cobrança.

O corpo leva os campos de `RequisicaoRegistroBoletos` cujo significado está explícito: convênio, vencimento em `dd.mm.aaaa`, valor, nosso número de 20 dígitos (`000` + convênio com 7 dígitos + 10 dígitos), pagador e, quando há desconto fixo, `desconto.tipoPrimeiroDesconto` 1. Homologação e produção não abrem HTTP.

Juros e multa do exemplo (R$ 1.500, desconto R$ 150, multa 2%, juros 1% ao mês: R$ 1.350 no prazo e R$ 1.535 com 10 dias) são calculados em centavos e ficam no snapshot. Os objetos `jurosMora` e `multa` não vão no JSON: no OpenAPI a descrição desses campos não corresponde ao nome, e a divergência fica registrada aqui em vez de mandar o encargo para o campo errado.

A consulta depois do timeout é `GET /boletos/{id}` com `numeroConvenio` e `gw-dev-app-key` na query. O sucesso do registro é só HTTP 201 com objeto JSON. Corpo ilegível, 200, 500 ou 503 deixam o título `desconhecido`, guardam o nosso número e exigem essa consulta antes de outro POST. Um 404 na consulta marca o título como falha e libera nova emissão. A app key precisa ter 31 caracteres hexadecimais, como o contrato. O transporte só aceita `POST /boletos` e `GET /boletos/{20 dígitos}` no host de sandbox.

Sandbox não quita parcela, pedido, estoque nem ledger. Não há botão na tela: a emissão entra por `EmissaoBoletoSandbox` quando o pagador e a integração sandbox já existem. Nenhum boleto foi registrado no banco de verdade nesta fase.
