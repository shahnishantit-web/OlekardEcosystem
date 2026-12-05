import 'package:design_system/design_system.dart' as design_system;
import 'package:flutter_test/flutter_test.dart';
import 'package:wallet_consumer/core/theme/app_theme.dart';
import 'package:wallet_consumer/core/theme/design_tokens.dart';

void main() {
  test('Consumer shared shimmer uses the pale grey loading surface', () {
    final shimmerTheme = AppTheme.light.extensions.values
        .whereType<design_system.OkThemeExtension>()
        .single;

    expect(shimmerTheme.appSurface, AppColors.loadingTrack);
  });
}
