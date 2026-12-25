import 'package:flutter/material.dart';

import 'ok_theme_extension.dart';
import 'tokens.dart';

/// Material 3 theme recipes for OleKard mobile variants.
///
/// Brand accents stay distinct while surface, text, border and status colors
/// change together with the selected brightness.
abstract final class OkAppTheme {
  static ThemeData consumer(Brightness brightness) {
    final dark = brightness == Brightness.dark;
    final primary = dark ? const Color(0xFF8AB4F8) : OkTokens.colorMBluePrimary;
    final onPrimary = dark ? const Color(0xFF08244B) : Colors.white;
    final background = dark ? const Color(0xFF0B1220) : Colors.white;
    final surface = dark ? const Color(0xFF121D2D) : Colors.white;
    final onSurface = dark ? const Color(0xFFE8EEF7) : const Color(0xFF0F172A);
    final secondaryText =
        dark ? const Color(0xFFAAB8CB) : const Color(0xFF475569);
    final outline = dark ? const Color(0xFF34445A) : const Color(0xFFE2E8F0);
    final scheme = ColorScheme.fromSeed(
      seedColor: OkTokens.colorMBluePrimary,
      brightness: brightness,
      primary: primary,
      onPrimary: onPrimary,
      primaryContainer:
          dark ? const Color(0xFF17345F) : OkTokens.colorMBlueAccent,
      onPrimaryContainer:
          dark ? const Color(0xFFDCE9FF) : const Color(0xFF123E83),
      secondary: dark ? const Color(0xFF91B9F4) : OkTokens.colorMBlueDark,
      surface: surface,
      onSurface: onSurface,
      onSurfaceVariant: secondaryText,
      outline: outline,
      outlineVariant: outline,
      error: dark ? const Color(0xFFFF8A80) : const Color(0xFFB42318),
    );
    return _base(
      scheme: scheme,
      background: background,
      surface: surface,
      outline: outline,
      extension: OkThemeExtension.consumer(brightness: brightness),
    );
  }

  static ThemeData agent(Brightness brightness) {
    final dark = brightness == Brightness.dark;
    final primary = dark ? const Color(0xFFF2D675) : const Color(0xFF8A6508);
    final background = dark ? const Color(0xFF101010) : const Color(0xFFF7F5EF);
    final surface = dark ? const Color(0xFF1B1B1B) : Colors.white;
    final onSurface = dark ? const Color(0xFFF7F3E8) : const Color(0xFF171717);
    final secondaryText =
        dark ? const Color(0xFFCBBF9D) : const Color(0xFF5B5548);
    final outline = dark ? const Color(0xFF4A4026) : const Color(0xFFE7E1D2);
    final scheme = ColorScheme.fromSeed(
      seedColor: OkTokens.colorBGoldPrimary,
      brightness: brightness,
      primary: primary,
      onPrimary: dark ? const Color(0xFF17130A) : Colors.white,
      primaryContainer:
          dark ? const Color(0xFF332B16) : const Color(0xFFFFF3CC),
      onPrimaryContainer:
          dark ? const Color(0xFFF7E8B0) : const Color(0xFF43340A),
      secondary: dark ? const Color(0xFFE6C45E) : const Color(0xFF725408),
      surface: surface,
      onSurface: onSurface,
      onSurfaceVariant: secondaryText,
      outline: outline,
      outlineVariant: outline,
      error: dark ? const Color(0xFFFF8A80) : const Color(0xFFB42318),
    );
    return _base(
      scheme: scheme,
      background: background,
      surface: surface,
      outline: outline,
      extension: OkThemeExtension.agent(brightness: brightness),
    );
  }

  static ThemeData _base({
    required ColorScheme scheme,
    required Color background,
    required Color surface,
    required Color outline,
    required OkThemeExtension extension,
  }) {
    final radius = BorderRadius.circular(16);
    final border = BorderSide(color: outline);
    return ThemeData(
      useMaterial3: true,
      brightness: scheme.brightness,
      colorScheme: scheme,
      scaffoldBackgroundColor: background,
      visualDensity: VisualDensity.standard,
      appBarTheme: AppBarTheme(
        backgroundColor: background,
        foregroundColor: scheme.onSurface,
        elevation: 0,
        scrolledUnderElevation: 0,
      ),
      cardTheme: CardThemeData(
        color: surface,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(borderRadius: radius, side: border),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: surface,
        contentPadding:
            const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
        border: OutlineInputBorder(borderRadius: radius, borderSide: border),
        enabledBorder:
            OutlineInputBorder(borderRadius: radius, borderSide: border),
        focusedBorder: OutlineInputBorder(
          borderRadius: radius,
          borderSide: BorderSide(color: scheme.primary, width: 2),
        ),
        errorBorder: OutlineInputBorder(
          borderRadius: radius,
          borderSide: BorderSide(color: scheme.error),
        ),
        labelStyle: TextStyle(color: scheme.onSurfaceVariant),
        hintStyle: TextStyle(color: scheme.onSurfaceVariant),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size(48, 48),
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 12),
          shape: RoundedRectangleBorder(borderRadius: radius),
          textStyle: const TextStyle(fontWeight: FontWeight.w600),
        ),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          minimumSize: const Size(48, 48),
          shape: RoundedRectangleBorder(borderRadius: radius),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size(48, 48),
          shape: RoundedRectangleBorder(borderRadius: radius),
          side: border,
        ),
      ),
      dividerTheme: DividerThemeData(color: outline),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: surface,
        indicatorColor: scheme.primaryContainer,
        labelTextStyle: WidgetStateProperty.resolveWith((states) => TextStyle(
              color: states.contains(WidgetState.selected)
                  ? scheme.primary
                  : scheme.onSurfaceVariant,
              fontWeight: states.contains(WidgetState.selected)
                  ? FontWeight.w600
                  : FontWeight.w400,
            )),
      ),
      extensions: [extension],
    );
  }
}
