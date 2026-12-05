import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../config/local_product_keys.dart';

/// Sessão global do App Educa (access + refresh) no secure storage.
///
/// Chaves com prefixo do produto (`appeduca_access_token` /
/// `appeduca_refresh_token`). Senha nunca é persistida.
final globalTokenStorageProvider = Provider<GlobalTokenStorage>(
  (_) => SecureGlobalTokenStorage(
    const FlutterSecureStorage(
      // Evita travar a abertura no iOS quando o Keychain ainda não liberou.
      iOptions: IOSOptions(
        accessibility: KeychainAccessibility.first_unlock,
      ),
    ),
  ),
);

abstract interface class GlobalTokenStorage {
  Future<String?> readAccess();
  Future<String?> readRefresh();

  /// Grava o par. [refresh] nulo mantém o refresh atual (servidor sem rotação).
  Future<void> writePair({required String access, String? refresh});
  Future<void> clear();
}

class SecureGlobalTokenStorage implements GlobalTokenStorage {
  const SecureGlobalTokenStorage(this._storage);

  final FlutterSecureStorage _storage;

  @override
  Future<String?> readAccess() =>
      _storage.read(key: LocalProductKeys.accessTokenKey);

  @override
  Future<String?> readRefresh() =>
      _storage.read(key: LocalProductKeys.refreshTokenKey);

  @override
  Future<void> writePair({required String access, String? refresh}) async {
    await _storage.write(key: LocalProductKeys.accessTokenKey, value: access);
    if (refresh != null && refresh.isNotEmpty) {
      await _storage.write(
        key: LocalProductKeys.refreshTokenKey,
        value: refresh,
      );
    }
  }

  @override
  Future<void> clear() async {
    await _storage.delete(key: LocalProductKeys.accessTokenKey);
    await _storage.delete(key: LocalProductKeys.refreshTokenKey);
  }
}
