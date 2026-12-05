# Status de implementação — App Educa Multiescola

**Atualizado em:** 2026-12-05  
**Estrutura:** Opção A (`mobile/`) · `familia/` removida no cutover

---

## Quadro

| Fase | Status | Evidência |
|---|---|---|
| 0 Auditoria | concluída | `AUDITORIA_APP_WHITELABEL.md` |
| 1 Variante App Educa | concluída | `mobile/` |
| 2 Config Master | concluída | `/master/app-educa`, hub escola |
| 3 Conta global | concluída | `AppAuthController` + Flutter GlobalAuth |
| 4 Dados central | concluída | 5 migrations master + rollback |
| 5 Identificação escola | concluída | resolve código/QR/convite |
| 6 Primeiro acesso | concluída | link credentials/invite |
| 7 Persistência vínculos | concluída | master + restore no app |
| 8 Multi escola/aluno | concluída | switchers + `X-Vinculo` |
| 9 Tema dinâmico | concluída (parcial UI legada) | `school_palette` |
| 10 Features WL | concluída | rotas `/escola/*` espelho |
| 11 API central | concluída | `/api/app/v1` |
| 12 Push central | concluída (cron + tabelas) | FCM Educa a configurar |
| 13 Admin escola | concluída | menu Z-Configuração + views |
| 14 Segurança | concluída (base) | refresh atômico, domínio fail-closed |
| 15 LGPD | concluída (base) | exclusão/consentimentos/cron |
| 16 Lojas | doc/stub | `PUBLICACAO_LOJAS.md` |
| 17 Testes | parcial | Flutter tests + checklist APP-* |
| 18 Implantação | doc/stub | kill switch Master |

## Operacional pendente

1. Rodar migrations via `/master/migrations`
2. `APP_EDUCA_JWT_SECRET` (≥32) e `APP_EDUCA_DOMAIN` em produção
3. `composer dump-autoload -o`
4. Firebase App Educa + reativar google-services
5. Validar ID nas lojas e piloto com 1–2 escolas

## Cutover

- Código canônico: `mobile/`
- Pasta `familia/` excluída conforme pedido
- Docs/regras apontam para `mobile/`
