# Build Android

## White Label

```bash
cd mobile/apps/whitelabel
flutter build appbundle --release \
  --dart-define=APP_ENV=prod \
  --dart-define=API_BASE_URL=https://SUA-ESCOLA.educatudo.com
```

ID: `br.com.escolaeduca.pais` (não alterar). Keystore e `google-services.json` locais (não commitados).

## App Educa

```bash
cd mobile/apps/educa
flutter build appbundle --release \
  --dart-define=APP_ENV=prod \
  --dart-define=APP_EDUCA_API_BASE_URL=https://app.educatudo.com
```

ID: `com.educatudo.appeduca`. Firebase próprio (reativar plugin `google-services` quando o JSON existir).
