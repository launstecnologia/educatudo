# EducaTudo Pais

Aplicativo Flutter, inicialmente Android, para pais e responsáveis acompanharem
a vida escolar dos alunos vinculados à sua conta.

## Estado atual

Projeto Android gerado com Flutter 3.44.2, Java 17 e Android SDK 36. A primeira
entrega implementa a fundação do aplicativo, autenticação por CPF e seleção de
aluno consumindo a API mobile versionada.

Não copie `google-services.json` para o repositório. Cada ambiente deve receber
esse arquivo por variável protegida no CI ou instalação local.

## Rodar o projeto

Requisitos:

- Flutter 3.44 ou compatível disponível no `PATH`;
- Android SDK 36 e Java 17, para Android;
- Xcode completo (não só as Command Line Tools) e um iPhone confiável, para iOS.

Dentro de `mobile/apps/whitelabel`:

```bash
flutter pub get
flutter test
flutter run \
  --dart-define=APP_ENV=dev
```

Por padrão, o app fala com `https://educa.educatudo.com`. Para outra escola:

```bash
flutter run \
  --dart-define=API_BASE_URL=https://sua-escola.educatudo.com
```

No iPhone, conecte o cabo, desbloqueie o aparelho e confie no computador.
Depois escolha o dispositivo:

```bash
flutter devices
flutter run -d <id-do-iphone> \
  --dart-define=API_BASE_URL=https://sua-escola.educatudo.com
```

Na primeira instalação, o Xcode pede um Time de desenvolvimento em
Signing & Capabilities do target Runner. O identificador do app é
`br.com.educatudo.educatudoPais`.

Push no iPhone fica desligado até existir `ios/Runner/GoogleService-Info.plist`.
O login e o restante do app funcionam sem esse arquivo.

## Gerar APK

```bash
flutter build apk --release \
  --dart-define=APP_ENV=prod \
  --dart-define=API_BASE_URL=https://sua-escola.exemplo
```

## Documentos

- [Arquitetura](docs/ARCHITECTURE.md)
- [Contrato da API mobile](docs/API_MOBILE_V1.md)
- [Plano de implementação segura](docs/IMPLEMENTATION_PLAN.md)
