import 'package:flutter/material.dart';

class ProductTheme {
  const ProductTheme({
    required this.primary,
    required this.navy,
    required this.sky,
    required this.canvas,
  });

  final Color primary;
  final Color navy;
  final Color sky;
  final Color canvas;

  /// Tema histórico do white label Escola Educa.
  static const escolaEduca = ProductTheme(
    primary: Color(0xFF2857A5),
    navy: Color(0xFF172C73),
    sky: Color(0xFF58B6DA),
    canvas: Color(0xFFF3F7FD),
  );

  /// Identidade global do App Educa (contexto pré-escola).
  /// Cores da escola entram por cima via `SchoolPalette.applyTo` depois que
  /// o responsável escolhe um vínculo.
  static const appEduca = ProductTheme(
    primary: Color(0xFF0B6E4F),
    navy: Color(0xFF0A3D2E),
    sky: Color(0xFF3DDC97),
    canvas: Color(0xFFF3FAF7),
  );

  ProductTheme copyWith({
    Color? primary,
    Color? navy,
    Color? sky,
    Color? canvas,
  }) => ProductTheme(
    primary: primary ?? this.primary,
    navy: navy ?? this.navy,
    sky: sky ?? this.sky,
    canvas: canvas ?? this.canvas,
  );

  ThemeData get light {
    final colors =
        ColorScheme.fromSeed(
          seedColor: primary,
          brightness: Brightness.light,
          surface: const Color(0xFFFBFDFF),
        ).copyWith(
          primary: primary,
          secondary: sky,
          primaryContainer: Color.lerp(primary, Colors.white, 0.85)!,
          secondaryContainer: Color.lerp(sky, Colors.white, 0.85)!,
          surfaceContainerHighest: Color.lerp(primary, Colors.white, 0.9)!,
        );
    return ThemeData(
      useMaterial3: true,
      colorScheme: colors,
      scaffoldBackgroundColor: canvas,
      appBarTheme: AppBarTheme(
        backgroundColor: Colors.transparent,
        foregroundColor: navy,
        centerTitle: false,
        elevation: 0,
        scrolledUnderElevation: 0,
        titleTextStyle: TextStyle(
          color: navy,
          fontSize: 21,
          fontWeight: FontWeight.w700,
        ),
      ),
      cardTheme: CardThemeData(
        color: Colors.white,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(18),
          side: BorderSide(color: Color.lerp(primary, Colors.white, 0.75)!),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: const Color(0xFFF7FAFF),
        contentPadding: const EdgeInsets.symmetric(
          horizontal: 18,
          vertical: 17,
        ),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: Color(0xFFCEDBED)),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: Color(0xFFCEDBED)),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size.fromHeight(54),
          textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(14),
          ),
        ),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: Color.lerp(primary, Colors.white, 0.88)!,
        side: BorderSide.none,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
      ),
    );
  }
}
