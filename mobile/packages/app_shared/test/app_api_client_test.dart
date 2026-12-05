import 'package:app_shared/app_shared.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_adapter.dart';

void main() {
  const base = 'https://x.test/api/app/v1';

  group('AppConfig.normalizeAppEducaBaseUrl', () {
    test('aceita origem pura, /api/v1 do WL e já normalizada', () {
      const expected = 'https://x.test/api/app/v1';
      expect(AppConfig.normalizeAppEducaBaseUrl('https://x.test'), expected);
      expect(AppConfig.normalizeAppEducaBaseUrl('https://x.test/'), expected);
      expect(
        AppConfig.normalizeAppEducaBaseUrl('https://x.test/api/v1'),
        expected,
      );
      expect(
        AppConfig.normalizeAppEducaBaseUrl('https://x.test/api/app/v1/'),
        expected,
      );
    });
  });

  group('AppApiInterceptor', () {
    test('rota da escola envia Bearer global e X-Vinculo', () async {
      final tokens = MemoryGlobalTokens(access: 'acc', refresh: 'ref');
      final adapter = FakeAdapter((_) => jsonResponse(200, {'data': []}));
      final refresher = TokenRefresher(tokens: tokens, dio: Dio());
      final dio = buildAppApiDio(
        baseUrl: '$base/escola',
        tokens: tokens,
        refresher: refresher,
        activeVinculo: () => 'uuid-1',
        adapter: adapter,
      );
      await dio.get<dynamic>('/students');
      final sent = adapter.requests.single;
      expect(sent.uri.toString(), '$base/escola/students');
      expect(sent.headers['Authorization'], 'Bearer acc');
      expect(sent.headers[vinculoHeader], 'uuid-1');
    });

    test('rota global não envia X-Vinculo', () async {
      final tokens = MemoryGlobalTokens(access: 'acc', refresh: 'ref');
      final adapter = FakeAdapter((_) => jsonResponse(200, {'data': []}));
      final dio = buildAppApiDio(
        baseUrl: base,
        tokens: tokens,
        refresher: TokenRefresher(tokens: tokens, dio: Dio()),
        adapter: adapter,
      );
      await dio.get<dynamic>('/vinculos');
      expect(
        adapter.requests.single.headers.containsKey(vinculoHeader),
        isFalse,
      );
    });

    test('401 → refresh → repete a chamada e persiste o novo par', () async {
      final tokens = MemoryGlobalTokens(access: 'velho', refresh: 'r1');
      final refreshAdapter = FakeAdapter(
        (_) => jsonResponse(200, {
          'data': {'access_token': 'novo', 'refresh_token': 'r2'},
        }),
      );
      final refreshDio = Dio(BaseOptions(baseUrl: base))
        ..httpClientAdapter = refreshAdapter;
      final adapter = FakeAdapter((options) {
        return options.headers['Authorization'] == 'Bearer novo'
            ? jsonResponse(200, {'data': 'ok'})
            : jsonResponse(401, {
                'error': {'message': 'expirado'},
              });
      });
      final dio = buildAppApiDio(
        baseUrl: '$base/escola',
        tokens: tokens,
        refresher: TokenRefresher(tokens: tokens, dio: refreshDio),
        adapter: adapter,
      );

      final response = await dio.get<Map<String, dynamic>>('/home');

      expect(response.data!['data'], 'ok');
      expect(tokens.access, 'novo');
      expect(tokens.refresh, 'r2');
      expect(refreshAdapter.requests.single.path, '/auth/refresh');
      expect(adapter.requests, hasLength(2));
    });

    test(
      'refresh recusado → limpa sessão, sinaliza expiração, propaga 401',
      () async {
        final tokens = MemoryGlobalTokens(access: 'velho', refresh: 'r1');
        var expired = 0;
        final refreshDio = Dio(BaseOptions(baseUrl: base))
          ..httpClientAdapter = FakeAdapter(
            (_) => jsonResponse(401, {
              'error': {'message': 'refresh inválido'},
            }),
          );
        final dio = buildAppApiDio(
          baseUrl: base,
          tokens: tokens,
          refresher: TokenRefresher(
            tokens: tokens,
            dio: refreshDio,
            onExpired: () async => expired++,
          ),
          adapter: FakeAdapter(
            (_) => jsonResponse(401, {
              'error': {'message': 'expirado'},
            }),
          ),
        );

        await expectLater(
          dio.get<dynamic>('/me'),
          throwsA(
            isA<DioException>().having(
              (e) => e.response?.statusCode,
              'status',
              401,
            ),
          ),
        );
        expect(tokens.access, isNull);
        expect(tokens.refresh, isNull);
        expect(expired, 1);
      },
    );

    test('várias chamadas com 401 disparam um único refresh', () async {
      final tokens = MemoryGlobalTokens(access: 'velho', refresh: 'r1');
      final refreshAdapter = FakeAdapter(
        (_) => jsonResponse(200, {
          'data': {'access_token': 'novo', 'refresh_token': 'r2'},
        }),
      );
      final refreshDio = Dio(BaseOptions(baseUrl: base))
        ..httpClientAdapter = refreshAdapter;
      final dio = buildAppApiDio(
        baseUrl: base,
        tokens: tokens,
        refresher: TokenRefresher(tokens: tokens, dio: refreshDio),
        adapter: FakeAdapter(
          (options) => options.headers['Authorization'] == 'Bearer novo'
              ? jsonResponse(200, {'data': 'ok'})
              : jsonResponse(401, {'error': {}}),
        ),
      );

      await Future.wait([
        dio.get<dynamic>('/a'),
        dio.get<dynamic>('/b'),
        dio.get<dynamic>('/c'),
      ]);

      expect(refreshAdapter.requests, hasLength(1));
    });

    test('401 em /auth/* não tenta refresh', () async {
      final tokens = MemoryGlobalTokens(access: 'a', refresh: 'r');
      final refreshAdapter = FakeAdapter((_) => jsonResponse(200, {}));
      final dio = buildAppApiDio(
        baseUrl: base,
        tokens: tokens,
        refresher: TokenRefresher(
          tokens: tokens,
          dio: Dio(BaseOptions(baseUrl: base))
            ..httpClientAdapter = refreshAdapter,
        ),
        adapter: FakeAdapter((_) => jsonResponse(401, {'error': {}})),
      );

      await expectLater(
        dio.post<dynamic>('/auth/login'),
        throwsA(isA<DioException>()),
      );
      expect(refreshAdapter.requests, isEmpty);
    });
  });
}
