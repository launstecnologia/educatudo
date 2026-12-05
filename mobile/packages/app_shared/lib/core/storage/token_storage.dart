import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../config/local_product_keys.dart';

final tokenStorageProvider = Provider<TokenStorage>(
  (_) => SecureTokenStorage(const FlutterSecureStorage()),
);

abstract interface class TokenStorage {
  Future<String?> read();
  Future<void> write(String token);
  Future<void> clear();
}

class SecureTokenStorage implements TokenStorage {
  const SecureTokenStorage(this._storage);

  final FlutterSecureStorage _storage;

  @override
  Future<String?> read() => _storage.read(key: LocalProductKeys.accessTokenKey);

  @override
  Future<void> write(String token) =>
      _storage.write(key: LocalProductKeys.accessTokenKey, value: token);

  @override
  Future<void> clear() => _storage.delete(key: LocalProductKeys.accessTokenKey);
}
