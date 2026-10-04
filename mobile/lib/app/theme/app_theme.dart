import 'package:flutter/material.dart';

abstract final class AppTheme {
  static const _seed = Color(0xff2e7d32);

  static ThemeData get light {
    final scheme = ColorScheme.fromSeed(seedColor: _seed);
    return ThemeData(
      colorScheme: scheme,
      useMaterial3: true,
      scaffoldBackgroundColor: const Color(0xfff8faf7),
      inputDecorationTheme: const InputDecorationTheme(
        border: OutlineInputBorder(),
      ),
      cardTheme: const CardThemeData(margin: EdgeInsets.zero),
      visualDensity: VisualDensity.standard,
    );
  }
}

