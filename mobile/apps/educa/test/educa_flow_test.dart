import 'dart:convert';
import 'dart:typed_data';

import 'package:app_shared/app_shared.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

class _MemoryTokens implements GlobalTokenStorage {
  String? access;
  String? refresh;

  @override
  Future<void> clear() async {
    access = null;
    refresh = null;
  }

  @override
  Future<String?> readAccess() async => access;

  @override
  Future<String?> readRefresh() async => refresh;

  @override
  Future<void> writePair({required String access, String? refresh}) async {
    this.access = access;
    if (refresh != null) this.refresh = refresh;
  }
}

class _FakeApi implements HttpClientAdapter {
  final requests = <RequestOptions>[];

  ResponseBody _json(int status, Object body) => ResponseBody.fromString(
    jsonEncode(body),
    status,
    headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    },
  );

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    final path = options.uri.path;
    if (path.endsWith('/auth/login')) {
      final body = options.data as Map;
      if (body['password'] != 'senha-correta') {
        return _json(401, {
          'error': {
            'code': 'invalid_credentials',
            'message': 'E-mail ou senha inválidos.',
          },
        });
      }
      return _json(200, {
        'data': {
          'access_token': 'acc-1',
          'refresh_token': 'ref-1',
          'user': {
            'id': 7,
            'name': 'Maria Responsável',
            'email': 'maria@teste.com',
          },
        },
      });
    }
    if (path.endsWith('/me')) {
      return _json(200, {
        'data': {
          'id': 7,
          'name': 'Maria Responsável',
          'email': 'maria@teste.com',
        },
      });
    }
    if (path.endsWith('/vinculos')) {
      return _json(200, {
        'data': [
          {
            'id': 'vinculo-uuid-1',
            'school': {
              'code': 'COLTESTE',
              'name': 'Colégio Teste',
              'theme': {'primary': '#B91C1C'},
            },
            'students': [
              {
                'id': 11,
                'name': 'Ana Souza',
                'class': {'name': 'A', 'grade': '5º ano'},
              },
              {'id': 12, 'name': 'Beto Souza'},
            ],
          },
        ],
      });
    }
    return _json(404, {
      'error': {'message': 'não mockado: $path'},
    });
  }

  @override
  void close({bool force = false}) {}
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late _FakeApi api;
  late _MemoryTokens tokens;

  Widget buildApp() {
    const product = ProductConfig.educa;
    api = _FakeApi();
    tokens = _MemoryTokens();
    final refresher = TokenRefresher(tokens: tokens, dio: Dio());
    return ProviderScope(
      overrides: [
        productConfigProvider.overrideWithValue(product),
        globalTokenStorageProvider.overrideWithValue(tokens),
        globalDioProvider.overrideWithValue(
          buildAppApiDio(
            baseUrl: 'https://x.test/api/app/v1',
            tokens: tokens,
            refresher: refresher,
            adapter: api,
          ),
        ),
        schoolDioProvider.overrideWithValue(
          buildAppApiDio(
            baseUrl: 'https://x.test/api/app/v1/escola',
            tokens: tokens,
            refresher: refresher,
            activeVinculo: () => 'vinculo-uuid-1',
            adapter: api,
          ),
        ),
      ],
      child: const PaisApp(),
    );
  }

  setUp(() async {
    SharedPreferences.setMockInitialValues({});
    await LocalProductKeys.install(ProductConfig.educa);
  });

  Future<void> openLogin(WidgetTester tester) async {
    await tester.pumpWidget(buildApp());
    // Splash tem atraso mínimo.
    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle(const Duration(milliseconds: 100));
    expect(find.byKey(const Key('welcomeLoginButton')), findsOneWidget);
    await tester.tap(find.byKey(const Key('welcomeLoginButton')));
    await tester.pumpAndSettle();
  }

  testWidgets('sem sessão: welcome do App Educa, não o login CPF do WL', (
    tester,
  ) async {
    await tester.pumpWidget(buildApp());
    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle(const Duration(milliseconds: 100));

    expect(find.text('App Educa'), findsOneWidget);
    expect(find.byKey(const Key('welcomeRegisterButton')), findsOneWidget);
    expect(find.byKey(const Key('cpfField')), findsNothing);
  });

  testWidgets(
    'login global válido leva a Meus filhos e seleção seta o vínculo',
    (tester) async {
      await openLogin(tester);

      await tester.enterText(
        find.byKey(const Key('educaEmailField')),
        'maria@teste.com',
      );
      await tester.enterText(
        find.byKey(const Key('educaPasswordField')),
        'senha-correta',
      );
      await tester.tap(find.byKey(const Key('educaLoginButton')));
      await tester.pumpAndSettle(const Duration(milliseconds: 100));

      expect(find.text('Meus filhos'), findsWidgets);
      expect(find.text('Colégio Teste'), findsOneWidget);
      expect(find.text('Ana Souza'), findsOneWidget);
      expect(find.text('Beto Souza'), findsOneWidget);
      expect(tokens.access, 'acc-1');
      expect(tokens.refresh, 'ref-1');

      final container = ProviderScope.containerOf(
        tester.element(find.byType(MaterialApp)),
      );
      // Sem seleção prévia e com 2 alunos: nada escolhido ainda.
      expect(container.read(activeVinculoIdProvider), isNull);

      await tester.tap(find.byKey(const Key('student_vinculo-uuid-1_11')));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));

      expect(container.read(activeVinculoIdProvider), 'vinculo-uuid-1');
      final prefs = await SharedPreferences.getInstance();
      expect(prefs.getString('appeduca_last_vinculo_id'), 'vinculo-uuid-1');
      expect(prefs.getInt('appeduca_last_student_id'), 11);
      // Tema da escola aplicado (vermelho do mock) só no contexto escolar.
      final palette = container.read(activeSchoolPaletteProvider);
      expect(palette?.primary, const Color(0xFFB91C1C));

      // Desmonta a árvore e deixa timers de transição/rede terminarem.
      await tester.pumpWidget(const SizedBox());
      await tester.pump(const Duration(seconds: 20));
    },
  );

  testWidgets('login com senha errada mostra o erro e continua na tela', (
    tester,
  ) async {
    await openLogin(tester);

    await tester.enterText(
      find.byKey(const Key('educaEmailField')),
      'maria@teste.com',
    );
    await tester.enterText(
      find.byKey(const Key('educaPasswordField')),
      'errada',
    );
    await tester.tap(find.byKey(const Key('educaLoginButton')));
    await tester.pumpAndSettle(const Duration(milliseconds: 100));

    expect(find.text('E-mail ou senha inválidos.'), findsOneWidget);
    expect(find.byKey(const Key('educaLoginButton')), findsOneWidget);
    expect(tokens.access, isNull);
  });
}
