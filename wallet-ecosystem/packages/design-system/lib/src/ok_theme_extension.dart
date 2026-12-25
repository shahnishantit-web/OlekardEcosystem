import 'package:flutter/material.dart';
import 'tokens.dart';

class OkThemeExtension extends ThemeExtension<OkThemeExtension> {
  const OkThemeExtension({
    required this.primary,
    required this.primaryDark,
    required this.primaryLight,
    required this.accent,
    required this.appBackground,
    required this.appSurface,
    required this.successBg,
    required this.successFg,
    required this.successBorder,
    required this.warningBg,
    required this.warningFg,
    required this.warningBorder,
    required this.errorBg,
    required this.errorFg,
    required this.errorBorder,
    required this.infoBg,
    required this.infoFg,
    required this.infoBorder,
    required this.navActive,
  });

  final Color primary;
  final Color primaryDark;
  final Color primaryLight;
  final Color accent;
  final Color appBackground;
  final Color appSurface;
  final Color successBg;
  final Color successFg;
  final Color successBorder;
  final Color warningBg;
  final Color warningFg;
  final Color warningBorder;
  final Color errorBg;
  final Color errorFg;
  final Color errorBorder;
  final Color infoBg;
  final Color infoFg;
  final Color infoBorder;
  final Color navActive;

  factory OkThemeExtension.consumer({
    Brightness brightness = Brightness.light,
  }) {
    final dark = brightness == Brightness.dark;
    return OkThemeExtension(
      //primary:       OkTokens.colorGreenPrimary,
      //primaryDark:   OkTokens.colorGreenDark,
      //primaryLight:  OkTokens.colorGreenLight,
      //accent:        OkTokens.colorGreenAccent,
      //appBackground: OkTokens.colorGreenBackground,
      //appSurface:    OkTokens.colorGreenSurface,

      primary: OkTokens.colorMBluePrimary,
      primaryDark: OkTokens.colorMBlueDark,
      primaryLight: dark ? const Color(0xFF17345F) : OkTokens.colorMBlueAccent,
      accent: OkTokens.colorMBlueAccent,
      appBackground: dark ? const Color(0xFF0B1220) : Colors.white,
      appSurface: dark ? const Color(0xFF121D2D) : OkTokens.colorNeutral0,
      successBg: dark ? OkTokens.colorStatusSuccessBg : const Color(0xFFECFDF3),
      successFg: dark ? const Color(0xFF4ADE80) : const Color(0xFF15803D),
      successBorder:
          dark ? OkTokens.colorStatusSuccessBorder : const Color(0xFF86EFAC),
      warningBg: dark ? OkTokens.colorStatusWarningBg : const Color(0xFFFFF7ED),
      warningFg: dark ? const Color(0xFFFCD34D) : const Color(0xFFB45309),
      warningBorder:
          dark ? OkTokens.colorStatusWarningBorder : const Color(0xFFFCD34D),
      errorBg: dark ? OkTokens.colorStatusErrorBg : const Color(0xFFFEF2F2),
      errorFg: dark ? const Color(0xFFFCA5A5) : const Color(0xFFB91C1C),
      errorBorder:
          dark ? OkTokens.colorStatusErrorBorder : const Color(0xFFFCA5A5),
      infoBg: dark ? OkTokens.colorStatusInfoBg : const Color(0xFFEFF6FF),
      infoFg: dark ? const Color(0xFF7DD3FC) : const Color(0xFF1D4ED8),
      infoBorder:
          dark ? OkTokens.colorStatusInfoBorder : const Color(0xFF93C5FD),
      navActive: dark ? const Color(0xFF17345F) : const Color(0xFFDBEAFE),
    );
  }

  factory OkThemeExtension.agent({
    Brightness brightness = Brightness.dark,
  }) {
    final dark = brightness == Brightness.dark;
    return OkThemeExtension(
      primary: OkTokens.colorBGoldPrimary,
      primaryDark: OkTokens.colorBGoldDark,
      primaryLight: dark ? OkTokens.colorBGoldAccent : const Color(0xFFFFF3CC),
      accent: OkTokens.colorBGoldAccent,
      appBackground:
          dark ? OkTokens.colorBGoldBackground : const Color(0xFFF7F5EF),
      appSurface: dark ? OkTokens.colorBGoldSurface : OkTokens.colorNeutral0,
      successBg: dark ? OkTokens.colorStatusSuccessBg : const Color(0xFFECFDF3),
      successFg: dark ? const Color(0xFF4ADE80) : const Color(0xFF15803D),
      successBorder:
          dark ? OkTokens.colorStatusSuccessBorder : const Color(0xFF86EFAC),
      warningBg: dark ? OkTokens.colorStatusWarningBg : const Color(0xFFFFF7ED),
      warningFg: dark ? const Color(0xFFFCD34D) : const Color(0xFFB45309),
      warningBorder:
          dark ? OkTokens.colorStatusWarningBorder : const Color(0xFFFCD34D),
      errorBg: dark ? OkTokens.colorStatusErrorBg : const Color(0xFFFEF2F2),
      errorFg: dark ? const Color(0xFFFCA5A5) : const Color(0xFFB91C1C),
      errorBorder:
          dark ? OkTokens.colorStatusErrorBorder : const Color(0xFFFCA5A5),
      infoBg: dark ? OkTokens.colorStatusInfoBg : const Color(0xFFEFF6FF),
      infoFg: dark ? const Color(0xFF7DD3FC) : const Color(0xFF1D4ED8),
      infoBorder:
          dark ? OkTokens.colorStatusInfoBorder : const Color(0xFF93C5FD),
      navActive: dark ? const Color(0xFF332B16) : const Color(0xFFFFF3CC),
    );
  }

  @override
  OkThemeExtension copyWith({
    Color? primary,
    Color? primaryDark,
    Color? primaryLight,
    Color? accent,
    Color? appBackground,
    Color? appSurface,
    Color? successBg,
    Color? successFg,
    Color? successBorder,
    Color? warningBg,
    Color? warningFg,
    Color? warningBorder,
    Color? errorBg,
    Color? errorFg,
    Color? errorBorder,
    Color? infoBg,
    Color? infoFg,
    Color? infoBorder,
    Color? navActive,
  }) =>
      OkThemeExtension(
        primary: primary ?? this.primary,
        primaryDark: primaryDark ?? this.primaryDark,
        primaryLight: primaryLight ?? this.primaryLight,
        accent: accent ?? this.accent,
        appBackground: appBackground ?? this.appBackground,
        appSurface: appSurface ?? this.appSurface,
        successBg: successBg ?? this.successBg,
        successFg: successFg ?? this.successFg,
        successBorder: successBorder ?? this.successBorder,
        warningBg: warningBg ?? this.warningBg,
        warningFg: warningFg ?? this.warningFg,
        warningBorder: warningBorder ?? this.warningBorder,
        errorBg: errorBg ?? this.errorBg,
        errorFg: errorFg ?? this.errorFg,
        errorBorder: errorBorder ?? this.errorBorder,
        infoBg: infoBg ?? this.infoBg,
        infoFg: infoFg ?? this.infoFg,
        infoBorder: infoBorder ?? this.infoBorder,
        navActive: navActive ?? this.navActive,
      );

  @override
  OkThemeExtension lerp(OkThemeExtension? other, double t) {
    if (other == null) return this;
    return OkThemeExtension(
      primary: Color.lerp(primary, other.primary, t)!,
      primaryDark: Color.lerp(primaryDark, other.primaryDark, t)!,
      primaryLight: Color.lerp(primaryLight, other.primaryLight, t)!,
      accent: Color.lerp(accent, other.accent, t)!,
      appBackground: Color.lerp(appBackground, other.appBackground, t)!,
      appSurface: Color.lerp(appSurface, other.appSurface, t)!,
      successBg: Color.lerp(successBg, other.successBg, t)!,
      successFg: Color.lerp(successFg, other.successFg, t)!,
      successBorder: Color.lerp(successBorder, other.successBorder, t)!,
      warningBg: Color.lerp(warningBg, other.warningBg, t)!,
      warningFg: Color.lerp(warningFg, other.warningFg, t)!,
      warningBorder: Color.lerp(warningBorder, other.warningBorder, t)!,
      errorBg: Color.lerp(errorBg, other.errorBg, t)!,
      errorFg: Color.lerp(errorFg, other.errorFg, t)!,
      errorBorder: Color.lerp(errorBorder, other.errorBorder, t)!,
      infoBg: Color.lerp(infoBg, other.infoBg, t)!,
      infoFg: Color.lerp(infoFg, other.infoFg, t)!,
      infoBorder: Color.lerp(infoBorder, other.infoBorder, t)!,
      navActive: Color.lerp(navActive, other.navActive, t)!,
    );
  }
}
