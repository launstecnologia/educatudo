import 'package:flutter/material.dart';

import '../../core/theme/product_theme.dart';

/// Compatibilidade com telas que ainda referenciam [AppTheme].
/// Preferir `ref.watch(productConfigProvider).theme` em código novo.
class AppTheme {
  const AppTheme._();

  static const primary = Color(0xFF2857A5);
  static const navy = Color(0xFF172C73);
  static const sky = Color(0xFF58B6DA);
  static const canvas = Color(0xFFF3F7FD);

  static ThemeData get light => ProductTheme.escolaEduca.light;
}
