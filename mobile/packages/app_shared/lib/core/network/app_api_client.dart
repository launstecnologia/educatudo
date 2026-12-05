import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../config/app_config.dart';
import '../storage/global_token_storage.dart';
import 'active_vinculo.dart';

/// Header que identifica o vínculo escolar nas rotas `/escola/...`.
const vinculoHeader = 'X-Vinculo';

/// Marca a requisição já repetida após refresh (evita laço de 401).
const _retriedKey = 'appeduca_retried';

BaseOptions _baseOptions(String baseUrl) => BaseOptions(
  baseUrl: baseUrl,
  connectTimeout: const Duration(seconds: 15),
  receiveTimeout: const Duration(seconds: 20),
  headers: const {'Accept': 'application/json'},
);

/// Troca o refresh token por um novo par e deduplica chamadas concorrentes.
///
/// - Outro request já renovou (token em disco difere do que falhou) → só reusa.
/// - Refresh recusado (400/401/403) ou ausente → limpa sessão e sinaliza expiração.
/// - Erro de rede → não derruba a sessão; a requisição original falha.
class TokenRefresher {
  TokenRefresher({
    required this._tokens,
    required this._dio,
    this._onExpired,
  });

  final GlobalTokenStorage _tokens;
  final Dio _dio;
  final Future<void> Function()? _onExpired;
  Future<String?>? _inflight;

  Future<String?> refresh({String? failedAccessToken}) {
    return _inflight ??= _run(failedAccessToken).whenComplete(() {
      _inflight = null;
    });
  }

  Future<String?> _run(String? failedAccessToken) async {
    final current = await _tokens.readAccess();
    if (current != null && current.isNotEmpty && current != failedAccessToken) {
      return current;
    }
    final refreshToken = await _tokens.readRefresh();
    if (refreshToken == null || refreshToken.isEmpty) {
      await _expire();
      return null;
    }
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/auth/refresh',
        data: {'refresh_token': refreshToken},
      );
      final data = response.data?['data'];
      final access = data is Map ? data['access_token'] as String? : null;
      if (access == null || access.isEmpty) {
        await _expire();
        return null;
      }
      await _tokens.writePair(
        access: access,
        refresh: data is Map ? data['refresh_token'] as String? : null,
      );
      return access;
    } on DioException catch (error) {
      final status = error.response?.statusCode;
      if (status == 400 || status == 401 || status == 403) await _expire();
      return null;
    }
  }

  Future<void> _expire() async {
    await _tokens.clear();
    await _onExpired?.call();
  }
}

/// Bearer global em todas as rotas; `X-Vinculo` nas rotas da escola;
/// 401 → refresh → repete uma vez → senão logout global.
class AppApiInterceptor extends Interceptor {
  AppApiInterceptor({
    required this.tokens,
    required this.refresher,
    this.activeVinculo,
  });

  final GlobalTokenStorage tokens;
  final TokenRefresher refresher;

  /// Só o Dio da escola informa isto.
  final String? Function()? activeVinculo;

  late Dio dio;

  @override
  Future<void> onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    // Resolve público não precisa de token — evita spinner infinito se o
    // Keychain do iOS travar no read (comum em debug/wireless).
    final path = options.path;
    final publicoSemAuth =
        path == '/schools/resolve' || path.startsWith('/schools/resolve?');
    if (!publicoSemAuth) {
      try {
        final token = await tokens.readAccess().timeout(
          const Duration(seconds: 2),
        );
        if (token != null && token.isNotEmpty) {
          options.headers['Authorization'] = 'Bearer $token';
        }
      } on TimeoutException {
        // Segue sem Bearer; a rota autenticada falhará com 401 se precisar.
      } catch (_) {
        // Keychain indisponível: mesma postura — não bloqueia a request.
      }
    }
    final vinculo = activeVinculo?.call();
    if (vinculo != null && vinculo.isNotEmpty) {
      options.headers[vinculoHeader] = vinculo;
    }
    handler.next(options);
  }

  @override
  Future<void> onError(
    DioException err,
    ErrorInterceptorHandler handler,
  ) async {
    final request = err.requestOptions;
    final isAuthRoute = request.path.startsWith('/auth/');
    if (err.response?.statusCode != 401 ||
        isAuthRoute ||
        request.extra[_retriedKey] == true) {
      return handler.next(err);
    }
    final failed = (request.headers['Authorization'] as String?)?.replaceFirst(
      'Bearer ',
      '',
    );
    final fresh = await refresher.refresh(failedAccessToken: failed);
    if (fresh == null) return handler.next(err);
    request.headers['Authorization'] = 'Bearer $fresh';
    request.extra[_retriedKey] = true;
    try {
      handler.resolve(await dio.fetch<dynamic>(request));
    } on DioException catch (retryError) {
      handler.next(retryError);
    }
  }
}

/// Monta um Dio do App Educa. Exposto para testes (adapter mock).
Dio buildAppApiDio({
  required String baseUrl,
  required GlobalTokenStorage tokens,
  required TokenRefresher refresher,
  String? Function()? activeVinculo,
  HttpClientAdapter? adapter,
}) {
  final dio = Dio(_baseOptions(baseUrl));
  if (adapter != null) dio.httpClientAdapter = adapter;
  final interceptor = AppApiInterceptor(
    tokens: tokens,
    refresher: refresher,
    activeVinculo: activeVinculo,
  )..dio = dio;
  dio.interceptors.add(interceptor);
  return dio;
}

final tokenRefresherProvider = Provider<TokenRefresher>((ref) {
  return TokenRefresher(
    tokens: ref.read(globalTokenStorageProvider),
    // Dio nu: sem interceptor, para o refresh não disparar o próprio refresh.
    dio: Dio(_baseOptions(AppConfig.appEducaGlobalBaseUrl)),
    onExpired: () async {
      ref.read(globalSessionExpiredProvider.notifier).notifyExpired();
    },
  );
});

/// Rotas globais `/api/app/v1/...` com Bearer global.
final globalDioProvider = Provider<Dio>((ref) {
  return buildAppApiDio(
    baseUrl: AppConfig.appEducaGlobalBaseUrl,
    tokens: ref.read(globalTokenStorageProvider),
    refresher: ref.read(tokenRefresherProvider),
  );
});

/// Rotas da escola `/api/app/v1/escola/...` com Bearer global + `X-Vinculo`.
///
/// O vínculo é lido a cada request (não via `watch`), então os repositórios
/// que guardam a instância continuam válidos ao trocar de escola.
final schoolDioProvider = Provider<Dio>((ref) {
  return buildAppApiDio(
    baseUrl: AppConfig.appEducaSchoolBaseUrl,
    tokens: ref.read(globalTokenStorageProvider),
    refresher: ref.read(tokenRefresherProvider),
    activeVinculo: () => ref.read(activeVinculoIdProvider),
  );
});
