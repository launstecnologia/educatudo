# Rollback — App Educa

| Camada | Ação |
|---|---|
| Lojas | Pausar release App Educa; WL intacto |
| Feature | Desligar global/escola no Master (`master_autoriza` / `escola_habilita` / config global) |
| API | Remover `APP_EDUCA_DOMAIN` / secret em emergência (produção deixa de atender) |
| Migrations | Rollbacks na ordem: vinculos → push → lgpd → contas → config |
| Mobile | Publicar build anterior; shared package pinado por commit |

White label `/api/v1` e `mobile/apps/whitelabel` não dependem das tabelas `app_educa_*`.
