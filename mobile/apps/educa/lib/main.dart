import 'package:app_shared/app_shared.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'platform/app_links_source.dart';
import 'platform/school_qr_scanner_view.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  const product = ProductConfig.educa;
  await bootstrap(product);
  runApp(
    ProviderScope(
      overrides: [
        productConfigProvider.overrideWithValue(product),
        // Plugins nativos só no App Educa; o shared não os carrega.
        deepLinkSourceProvider.overrideWithValue(AppLinksDeepLinkSource()),
        schoolQrScannerBuilderProvider.overrideWithValue(
          (context, onDetected) => SchoolQrScannerView(onDetected: onDetected),
        ),
      ],
      child: const PaisApp(),
    ),
  );
}
