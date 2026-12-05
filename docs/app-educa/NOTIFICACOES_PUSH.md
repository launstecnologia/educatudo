# Notificações push — App Educa

## Modelo

- Tokens FCM da conta global: tabela master `app_educa_tokens_push`.
- Credenciais FCM **separadas** do white label (`APP_EDUCA_FCM_*` / projeto Firebase próprio).
- Cron `backend/cron/app_educa_push_sincronizar.php` lê notificações novas nos tenants habilitados (watermark em `app_educa_push_marcadores`) e enfileira eventos em `app_educa_eventos_notificacao`.

## Payload

Sem nota, falta, valor financeiro ou documento. Apenas metadados + destino interno (`vinculo_uuid`, tipo, id do recurso).

## Client

App Educa (`mobile/apps/educa`) registra device via `PUT /api/app/v1/devices/{id}` após login global. White label segue `/api/v1/devices`.
