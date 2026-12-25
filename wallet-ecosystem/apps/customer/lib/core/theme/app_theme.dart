import 'package:design_system/design_system.dart';
import 'package:flutter/material.dart';

abstract final class AppTheme {
  static ThemeData get light => OkAppTheme.consumer(Brightness.light);
  static ThemeData get dark => OkAppTheme.consumer(Brightness.dark);
}
