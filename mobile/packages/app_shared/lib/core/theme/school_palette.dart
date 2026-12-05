import 'package:flutter/material.dart';

import 'product_theme.dart';

/// Cores da escola vindas da API (`theme`). Aplicadas por cima do
/// [ProductTheme] do App Educa só depois que há contexto escolar.
class SchoolPalette {
  const SchoolPalette({
    required this.primary,
    this.navy,
    this.sky,
    this.canvas,
  });

  final Color primary;
  final Color? navy;
  final Color? sky;
  final Color? canvas;

  /// Aceita `primary`/`primary_color`, `navy`/`secondary_dark`, `sky`/`secondary`/
  /// `accent`, `canvas`/`background`. Sem primária válida → nulo (mantém marca Educa).
  static SchoolPalette? fromJson(Object? raw) {
    if (raw is! Map) return null;
    Color? pick(List<String> keys) {
      for (final key in keys) {
        final color = parseHex(raw[key]);
        if (color != null) return color;
      }
      return null;
    }

    final primary = pick(const ['primary', 'primary_color']);
    if (primary == null) return null;
    return SchoolPalette(
      primary: primary,
      navy: pick(const ['navy', 'secondary_dark', 'dark']),
      sky: pick(const ['sky', 'secondary', 'accent', 'secondary_color']),
      canvas: pick(const ['canvas', 'background']),
    );
  }

  /// `#RGB`, `#RRGGBB` ou `#RRGGBBAA` (alfa ignorado). Inválido → nulo.
  static Color? parseHex(Object? raw) {
    if (raw is! String) return null;
    var hex = raw.trim().replaceFirst('#', '');
    if (hex.length == 3) {
      hex = hex.split('').map((c) => '$c$c').join();
    }
    if (hex.length == 8) hex = hex.substring(0, 6);
    if (hex.length != 6) return null;
    final value = int.tryParse(hex, radix: 16);
    return value == null ? null : Color(0xFF000000 | value);
  }

  /// Gera um [ProductTheme] completo; o que a escola não informa é derivado
  /// da primária. Primária clara demais é escurecida para manter contraste
  /// com texto branco em botões e títulos.
  ProductTheme applyTo(ProductTheme base) {
    final readable = _readable(primary);
    return base.copyWith(
      primary: readable,
      navy: navy ?? Color.lerp(readable, Colors.black, 0.45),
      sky: sky ?? Color.lerp(readable, Colors.white, 0.45),
      canvas: canvas ?? Color.lerp(readable, Colors.white, 0.95),
    );
  }

  static Color _readable(Color color) {
    var result = color;
    for (var i = 0; i < 8 && result.computeLuminance() > 0.4; i++) {
      result = Color.lerp(result, Colors.black, 0.15)!;
    }
    return result;
  }

  @override
  bool operator ==(Object other) =>
      other is SchoolPalette &&
      other.primary == primary &&
      other.navy == navy &&
      other.sky == sky &&
      other.canvas == canvas;

  @override
  int get hashCode => Object.hash(primary, navy, sky, canvas);
}
