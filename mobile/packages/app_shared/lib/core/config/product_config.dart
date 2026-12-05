import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../theme/product_theme.dart';

enum ProductKind { whiteLabel, educa }

/// Identidade e chaves locais de cada app publicado.
///
/// White label preserva as chaves históricas (`educatudo_*`) para não
/// derrubar sessão de instalações já publicadas.
class ProductConfig {
  const ProductConfig({
    required this.kind,
    required this.appName,
    required this.storagePrefix,
    required this.pushChannelId,
    required this.pushChannelName,
    required this.theme,
  });

  final ProductKind kind;
  final String appName;
  final String storagePrefix;
  final String pushChannelId;
  final String pushChannelName;
  final ProductTheme theme;

  String get accessTokenKey => '${storagePrefix}access_token';
  String get refreshTokenKey => '${storagePrefix}refresh_token';
  String get lastVinculoKey => '${storagePrefix}last_vinculo_id';
  String get lastStudentKey => '${storagePrefix}last_student_id';
  String get deviceIdKey => '${storagePrefix}device_id';
  String get pushHistoryKey => '${storagePrefix}push_history_v1';

  bool get isEduca => kind == ProductKind.educa;
  bool get isWhiteLabel => kind == ProductKind.whiteLabel;

  static const whiteLabel = ProductConfig(
    kind: ProductKind.whiteLabel,
    appName: 'Escola Educa',
    storagePrefix: 'educatudo_',
    pushChannelId: 'educatudo_updates',
    pushChannelName: 'Atualizações',
    theme: ProductTheme.escolaEduca,
  );

  static const educa = ProductConfig(
    kind: ProductKind.educa,
    appName: 'App Educa',
    storagePrefix: 'appeduca_',
    pushChannelId: 'appeduca_updates',
    pushChannelName: 'Atualizações',
    theme: ProductTheme.appEduca,
  );
}

final productConfigProvider = Provider<ProductConfig>((ref) {
  throw StateError(
    'productConfigProvider deve ser sobrescrito no main() de cada app.',
  );
});
