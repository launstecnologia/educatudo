import 'package:app_shared/app_shared.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

class MemoryTokenStorage implements TokenStorage {
  String? token;

  @override
  Future<void> clear() async => token = null;

  @override
  Future<String?> read() async => token;

  @override
  Future<void> write(String value) async => token = value;
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('usuario sem sessao visualiza login', (tester) async {
    SharedPreferences.setMockInitialValues({});
    const product = ProductConfig.whiteLabel;
    await LocalProductKeys.install(product);

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          productConfigProvider.overrideWithValue(product),
          tokenStorageProvider.overrideWithValue(MemoryTokenStorage()),
        ],
        child: const PaisApp(),
      ),
    );

    // Splash tem delay mínimo; avança o tempo sem esperar rede infinita.
    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle(const Duration(milliseconds: 100));

    expect(find.text('Portal da Família'), findsOneWidget);
    expect(find.text('Escola Educa'), findsOneWidget);
    expect(find.byKey(const Key('cpfField')), findsOneWidget);
    expect(find.byKey(const Key('passwordField')), findsOneWidget);
    expect(find.byKey(const Key('loginButton')), findsOneWidget);
  });
}
