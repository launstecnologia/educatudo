# Fase 06 — Webhook e conciliação no sandbox

O Banco do Brasil declara o webhook `baixa-operacional` (`webhookApiCobranca`) com segurança `mutualTLS`. O guia operacional do portal não está no repositório, então o endpoint não inventa assinatura. O UUID em `/api/webhooks/banking/banco-do-brasil/{uuid}` só aponta a escola no mapa do master. Se o proxy não marcar `SSL_CLIENT_VERIFY=SUCCESS`, o corpo é um sinal, não uma baixa.

O corpo é lido só com os campos de `WebhookBaixaBoleto`: nosso número de 20 dígitos, `codigoEstadoBaixaOperacional` 1, 2 ou 10, valor pago, data e número da operação. Nome e documento do portador não entram na fila nem na resposta. O evento é gravado antes do HTTP 200. A chave de deduplicação junta nosso número, estado, data, operação e valor pago, então a mesma notificação não processa de novo e um valor corrigido entra como outro sinal. Acima de 30 sinais por minuto a rota responde 429.

A fila `webhook_baixa` consulta `GET /boletos/{id}` no sandbox, com `numeroConvenio` e a app key. O título só muda quando `codigoEstadoTituloCobranca` confirma liquidação (6, 10, 11, 12, 16), parcial (18, 19) ou baixa (7 no cancelamento). Valor do sinal diferente do valor consultado vira divergência e o título fica como está. Evento fora de ordem não regride estado. Homologação e produção gravam o sinal e não abrem HTTP.

Título local ausente não dispara consulta: o nosso número do sinal não vira uma cobrança nova. Sandbox não quita parcela, pedido, estoque nem ledger. A cron `backend/cron/bancario_fila.php` processa só essa fila de sandbox. Nenhum webhook real foi recebido nesta fase.
