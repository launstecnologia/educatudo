# Testes — App Educa

## Cenários SPEC (APP-001…030)

Implementação automatizada completa é incremental. Prioridade:

| ID | Como validar agora |
|---|---|
| APP-001/003 | `schools/resolve` com código válido / escola desabilitada |
| APP-004 | `schools/link` com CPF sem vínculo |
| APP-007/008 | Trocar `X-Vinculo` / aluno no app |
| APP-013/014 | Revogar vínculo no admin → 403 na API escola |
| APP-015/016 | Alterar IDs no client → negado |
| APP-025 | White label `/api/v1` e `mobile/apps/whitelabel` inalterados em comportamento |
| APP-029 | Duas contas com mesmo CPF em escolas diferentes **não** fundem |

## Comandos

```bash
# Flutter
cd mobile && flutter test

# PHP lint pontual
php -l backend/app/Modulos/app-educa/Services/AppEducaSessaoService.php
```

Migrations: só via `/master/migrations` após review.
