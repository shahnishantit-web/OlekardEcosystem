import 'package:flutter/material.dart';

/// Consumer app visual tokens. Kept local so other OleKard apps are unaffected.
abstract final class AppColors {
  static const primary = Color(0xFF1D4ED8);
  static const primaryDark = Color(0xFF1E40AF);
  static const primaryLight = Color(0xFFDBEAFE);
  static const premiumBlue = Color(0xFF123E83);
  static const deepBlue = Color(0xFF0B347C);
  static const blueAccent = Color(0xFF60A5FA);
  static const secondary = Color(0xFFEFF6FF);
  static const alternateSurface = Color(0xFFF8FAFC);
  static const surface = Color(0xFFFFFFFF);
  static const background = Color(0xFFFFFFFF);
  static const onPrimary = Color(0xFFFFFFFF);
  static const onSurface = textPrimary;
  static const outline = Color(0xFFE2E8F0);
  static const surfaceVariant = surfaceContainerHighest;
  static const secondaryContainer = secondary;
  static const outlineVariant = Color(0xFFCBD5E1);
  static const surfaceContainerHighest = Color(0xFFEFF6FF);
  static const loadingIndicator = Color(0xFF94A3B8);
  static const loadingTrack = Color(0xFFE2E8F0);
  static const textPrimary = Color(0xFF0F172A);
  static const textSecondary = Color(0xFF475569);
  static const error = Color(0xFFB42318);
  static const errorBg = Color(0xFFFEF3F2);
  static const success = Color(0xFF15803D);
  static const successBg = Color(0xFFECFDF3);
  static const warning = Color(0xFFB45309);
  static const warningBg = Color(0xFFFFF7ED);
  static const info = Color(0xFF1D4ED8);
  static const infoBg = Color(0xFFEFF6FF);
  static const offlineAmber = warning;

  // Consumer feature accents. These stay local to this app so the Agent's
  // gold-and-black palette and shared packages are unaffected.
  static const walletAccent = primary;
  static const eventAccent = Color(0xFF7C3AED);
  static const funeralAccent = Color(0xFF15803D);
  static const communityAccent = Color(0xFFE11D48);
  static const billAccent = Color(0xFFEA580C);
  static const airtimeAccent = Color(0xFF4F46E5);
  static const shoppingAccent = Color(0xFF0F766E);
  static const invitationAccent = Color(0xFFD97706);
}

abstract final class AppTypography {
  static const headline = TextStyle(
      fontSize: 28,
      fontWeight: FontWeight.w700,
      height: 1.18,
      letterSpacing: -0.5);
  static const title = TextStyle(
      fontSize: 20,
      fontWeight: FontWeight.w600,
      height: 1.25,
      letterSpacing: -0.2);
  static const body =
      TextStyle(fontSize: 16, fontWeight: FontWeight.w400, height: 1.5);
  static const label =
      TextStyle(fontSize: 14, fontWeight: FontWeight.w600, height: 1.35);
  static const caption =
      TextStyle(fontSize: 12, fontWeight: FontWeight.w400, height: 1.4);
  static const amount = TextStyle(
      fontSize: 34,
      fontWeight: FontWeight.w700,
      height: 1.1,
      letterSpacing: -0.8);
}

abstract final class AppSpacing {
  static const double xs = 4;
  static const double sm = 8;
  static const double smMd = 12;
  static const double md = 16;
  static const double mdLg = 20;
  static const double lg = 24;
  static const double xl = 32;
  static const double xl2 = 48;
  static const double xxl = 40;
}

abstract final class AppRadii {
  static const double input = 12;
  static const double tile = 14;
  static const double card = 18;
  static const double premiumCard = 22;
  static const double sheet = 24;
}
