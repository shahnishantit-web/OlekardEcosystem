import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wallet_consumer/core/router/app_router.dart';
import 'package:wallet_consumer/core/security/biometric_service.dart';
import 'package:wallet_consumer/modules/auth/presentation/screens/login_screen.dart';
import 'package:wallet_consumer/modules/auth/domain/repositories/auth_repository.dart';
import 'package:wallet_consumer/modules/auth/presentation/auth_providers.dart';
import 'package:wallet_consumer/modules/auth/data/repositories/auth_repository_impl.dart';
import 'package:wallet_consumer/modules/auth/domain/entities/customer.dart';

class _LoginRepository extends Fake implements AuthRepository {
  final challenge = Completer<({String challengeToken, String method})>();
  String? phone;
  AuthException? verificationError;

  @override
  Future<({String challengeToken, String method})> initiateLogin({
    required String phone,
    required String method,
  }) {
    this.phone = phone;
    return challenge.future;
  }

  @override
  Future<Customer> verifyLogin({
    required String challengeToken,
    required String pin,
  }) async {
    if (verificationError != null) throw verificationError!;
    throw UnimplementedError();
  }
}

class _NoBiometrics extends BiometricService {
  @override
  Future<bool> isAvailable() async => false;
}

void main() {
  testWidgets('sign-in stays reachable on a small screen with keyboard inset',
      (tester) async {
    FlutterSecureStorage.setMockInitialValues({});
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    tester.view.viewInsets = const FakeViewPadding(bottom: 240);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetViewInsets);
    await tester.pumpWidget(ProviderScope(
      overrides: [
        authRepositoryProvider.overrideWithValue(_LoginRepository()),
        biometricServiceProvider.overrideWithValue(_NoBiometrics()),
      ],
      child: const MaterialApp(home: LoginScreen()),
    ));
    await tester.pumpAndSettle();
    expect(find.byType(TextFormField), findsOneWidget);
    await tester.tap(find.byType(TextFormField));
    await tester.showKeyboard(find.byType(TextFormField));
    await tester.pumpAndSettle();
    expect(find.text('Continue'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('login retains its route and opens PIN entry after the challenge',
      (tester) async {
    FlutterSecureStorage.setMockInitialValues({});
    final repository = _LoginRepository();
    final container = ProviderContainer(overrides: [
      authRepositoryProvider.overrideWithValue(repository),
      biometricServiceProvider.overrideWithValue(_NoBiometrics()),
    ]);
    addTearDown(container.dispose);
    await tester.pumpWidget(UncontrolledProviderScope(
      container: container,
      child: Consumer(builder: (context, ref, _) {
        return MaterialApp.router(routerConfig: ref.watch(routerProvider));
      }),
    ));
    final router = container.read(routerProvider);
    router.go('/login');
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField), '+26771000001');
    await tester.tap(find.text('Continue'));
    await tester.pump();
    expect(repository.phone, '+26771000001');
    expect(container.read(routerProvider), same(router));
    expect(router.routeInformationProvider.value.uri.path, '/login');

    repository.challenge.complete((challengeToken: 'challenge', method: 'pin'));
    await tester.pump();
    await tester.pump(const Duration(seconds: 1));
    expect(container.read(authProvider).status, AuthStateEnum.otpPending);
    expect(find.text('Enter your PIN'), findsOneWidget);
    expect(container.read(authProvider).isAuthenticated, isFalse);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('locked account shows the server-configured retry time',
      (tester) async {
    FlutterSecureStorage.setMockInitialValues({});
    final repository = _LoginRepository()
      ..verificationError = const AuthException(
        'Account is locked.',
        code: 'IDENTITY_004',
        retryAfterSeconds: 847,
      );
    final container = ProviderContainer(overrides: [
      authRepositoryProvider.overrideWithValue(repository),
      biometricServiceProvider.overrideWithValue(_NoBiometrics()),
    ]);
    addTearDown(container.dispose);
    await tester.pumpWidget(UncontrolledProviderScope(
      container: container,
      child: const MaterialApp(home: LoginScreen()),
    ));

    final login = container.read(authProvider.notifier).login('+26771000001');
    repository.challenge.complete((challengeToken: 'challenge', method: 'pin'));
    await login;
    await tester.pumpAndSettle();
    await container.read(authProvider.notifier).verifyLogin('123456');
    await tester.pumpAndSettle();

    expect(find.text('Account is Locked'), findsOneWidget);
    expect(find.text('Please try again in 14 min 7 sec.'), findsOneWidget);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox.shrink());
  });
}
