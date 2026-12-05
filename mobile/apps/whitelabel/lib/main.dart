import 'package:app_shared/app_shared.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  const product = ProductConfig.whiteLabel;
  await bootstrap(product);
  runApp(
    ProviderScope(
      overrides: [
        productConfigProvider.overrideWithValue(product),
      ],
      child: const PaisApp(),
    ),
  );
}
