import 'package:shared_preferences/shared_preferences.dart';

import 'product_config.dart';

/// Chaves locais do produto ativo.
///
/// Instaladas no `main()` de cada app. O handler de push em background
/// recupera o prefixo via SharedPreferences.
class LocalProductKeys {
  LocalProductKeys._();

  static const _prefsPrefixKey = 'active_product_storage_prefix';

  static String accessTokenKey = ProductConfig.whiteLabel.accessTokenKey;
  static String refreshTokenKey = ProductConfig.whiteLabel.refreshTokenKey;
  static String deviceIdKey = ProductConfig.whiteLabel.deviceIdKey;
  static String pushHistoryKey = ProductConfig.whiteLabel.pushHistoryKey;
  static String pushChannelId = ProductConfig.whiteLabel.pushChannelId;
  static String pushChannelName = ProductConfig.whiteLabel.pushChannelName;

  static Future<void> install(ProductConfig config) async {
    accessTokenKey = config.accessTokenKey;
    refreshTokenKey = config.refreshTokenKey;
    deviceIdKey = config.deviceIdKey;
    pushHistoryKey = config.pushHistoryKey;
    pushChannelId = config.pushChannelId;
    pushChannelName = config.pushChannelName;

    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_prefsPrefixKey, config.storagePrefix);
  }

  static Future<String> resolvePushHistoryKey() async {
    final prefs = await SharedPreferences.getInstance();
    final prefix =
        prefs.getString(_prefsPrefixKey) ??
        ProductConfig.whiteLabel.storagePrefix;
    return '${prefix}push_history_v1';
  }
}
