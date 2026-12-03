import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wallet_consumer/core/di/providers.dart';

void main() {
  const configuredApiBaseUrl = String.fromEnvironment('API_BASE_URL');
  tearDown(() => debugDefaultTargetPlatformOverride = null);

  test('Android uses the deployment-configured API endpoint', () {
    debugDefaultTargetPlatformOverride = TargetPlatform.android;
    final container = ProviderContainer();
    addTearDown(container.dispose);
    expect(container.read(apiClientProvider).dio.options.baseUrl,
        configuredApiBaseUrl);
  });

  test('desktop uses the deployment-configured API endpoint', () {
    debugDefaultTargetPlatformOverride = TargetPlatform.windows;
    final container = ProviderContainer();
    addTearDown(container.dispose);
    expect(container.read(apiClientProvider).dio.options.baseUrl,
        configuredApiBaseUrl);
  });
}
