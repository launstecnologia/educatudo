enum AppEnvironment { dev, staging, prod }

class AppConfig {
  const AppConfig._();

  static const environmentName = String.fromEnvironment(
    'APP_ENV',
    defaultValue: 'dev',
  );

  static AppEnvironment get environment => switch (environmentName) {
    'staging' => AppEnvironment.staging,
    'prod' => AppEnvironment.prod,
    _ => AppEnvironment.dev,
  };

  static const apiOrigin = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://educa.educatudo.com',
  );

  static String get apiBaseUrl {
    final origin = apiOrigin.endsWith('/')
        ? apiOrigin.substring(0, apiOrigin.length - 1)
        : apiOrigin;
    return origin.endsWith('/api/v1') ? origin : '$origin/api/v1';
  }

  /// Origem da API central do App Educa (`APP_EDUCA_API_BASE_URL`).
  ///
  /// Sem o define, usa o mesmo host de [apiOrigin]. Só o App Educa lê isto;
  /// o white label continua single-tenant via [apiBaseUrl].
  static const appEducaApiOrigin = String.fromEnvironment(
    'APP_EDUCA_API_BASE_URL',
    defaultValue: apiOrigin,
  );

  /// Rotas globais: `<origem>/api/app/v1` (Bearer global).
  static String get appEducaGlobalBaseUrl =>
      normalizeAppEducaBaseUrl(appEducaApiOrigin);

  /// Rotas da escola: `<origem>/api/app/v1/escola` (Bearer global + `X-Vinculo`).
  static String get appEducaSchoolBaseUrl => '$appEducaGlobalBaseUrl/escola';

  /// Aceita origem pura, origem + `/api/v1` (copiada do WL) ou já com
  /// `/api/app/v1`, e devolve sempre `<origem>/api/app/v1`.
  static String normalizeAppEducaBaseUrl(String origin) {
    var value = origin.trim();
    while (value.endsWith('/')) {
      value = value.substring(0, value.length - 1);
    }
    if (value.endsWith('/api/app/v1')) return value;
    if (value.endsWith('/api/v1')) {
      value = value.substring(0, value.length - '/api/v1'.length);
    }
    return '$value/api/app/v1';
  }

  /// Esquema e host dos deep links de vínculo (ver README do mobile).
  static const deepLinkScheme = 'educa';
  static const deepLinkHost = 'app.educatudo.com';

  static const enablePush = bool.fromEnvironment(
    'ENABLE_PUSH',
    defaultValue: true,
  );
}
