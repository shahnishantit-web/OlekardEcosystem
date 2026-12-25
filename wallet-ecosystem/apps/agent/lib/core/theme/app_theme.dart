import 'package:design_system/design_system.dart';
import 'package:flutter/material.dart';

abstract final class AppTheme {
  static ThemeData get light => OkAppTheme.agent(Brightness.light);
  static ThemeData get dark => OkAppTheme.agent(Brightness.dark);
}
