import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:wallet_consumer/core/security/biometric_service.dart';
import 'package:wallet_consumer/core/security/pin_service.dart';
import 'package:wallet_consumer/core/security/secure_storage_service.dart';
import 'package:wallet_consumer/modules/auth/domain/entities/customer.dart';
import 'package:wallet_consumer/modules/auth/domain/repositories/auth_repository.dart';
import 'package:wallet_consumer/modules/auth/presentation/auth_providers.dart';

class _Repository extends Fake implements AuthRepository {
  final customer = Customer(
    id: 'customer-test',
    phone: '+26771000001',
    firstName: 'Test',
    lastName: 'Customer',
    kycStatus: KycStatus.none,
    locale: 'en',
    createdAt: DateTime(2026),
  );
  String? lastOtp;
  String? lastChallenge;
  String? lastLoginPin;
  String? lastRegistrationToken;
  String? lastResetChallenge;
  String? lastResetOtp;
  String? lastResetPin;
  var loginCalls = 0;
  var loggedOut = false;
  var rejectOtp = false;
  var rejectPin = false;
  var verifyLoginCalls = 0;
  Completer<Customer>? pendingLoginVerification;

  @override
  Future<String> register(
          {required String phone,
          required String firstName,
          required String lastName}) async =>
      'otp-ref';

  @override
  Future<String> verifyOtp(
      {required String otpReference, required String otpCode}) async {
    lastOtp = otpCode;
    if (rejectOtp) throw StateError('OTP rejected');
    return 'registration-token';
  }

  @override
  Future<Customer> completeRegistration(
      {required String registrationToken, String? email}) async {
    lastRegistrationToken = registrationToken;
    return Customer(
      id: customer.id,
      phone: customer.phone,
      firstName: customer.firstName,
      lastName: customer.lastName,
      kycStatus: customer.kycStatus,
      locale: customer.locale,
      createdAt: customer.createdAt,
      mustChangePin: true,
    );
  }

  @override
  Future<void> completePinReset({
    required String challengeId,
    required String otp,
    required String newPin,
  }) async {
    lastResetChallenge = challengeId;
    lastResetOtp = otp;
    lastResetPin = newPin;
  }

  @override
  Future<({String challengeToken, String method})> initiateLogin(
      {required String phone, required String method}) async {
    loginCalls++;
    expect(method, 'pin');
    return (challengeToken: 'challenge-token', method: method);
  }

  @override
  Future<Customer> verifyLogin(
      {required String challengeToken, required String pin}) async {
    verifyLoginCalls++;
    lastChallenge = challengeToken;
    lastLoginPin = pin;
    if (rejectPin) throw StateError('PIN rejected');
    final pending = pendingLoginVerification;
    if (pending != null) return pending.future;
    return customer;
  }

  @override
  Future<void> logout() async {
    loggedOut = true;
  }
}

class _Biometric extends BiometricService {
  var available = false;
  var accepted = false;
  @override
  Future<bool> isAvailable() async => available;
  @override
  Future<bool> authenticate(String localizedReason) async => accepted;
}

class _Pin extends PinService {
  @override
  Future<String> hashPin(String pin) async => 'test-pin-hash';
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late _Repository repository;
  late _Biometric biometric;
  late ProviderContainer container;
  late List<AuthState> states;

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
    repository = _Repository();
    biometric = _Biometric();
    container = ProviderContainer(overrides: [
      authRepositoryProvider.overrideWithValue(repository),
      biometricServiceProvider.overrideWithValue(biometric),
      pinServiceProvider.overrideWithValue(_Pin()),
    ]);
    states = [];
    // The same typed provider/listener inference used by the auth screens.
    container.listen<AuthState>(authProvider, (_, next) => states.add(next),
        fireImmediately: true);
  });
  tearDown(() => container.dispose());

  test('registration creates a temporary PIN and requires replacement',
      () async {
    final notifier = container.read(authProvider.notifier);
    await notifier.initiateRegistration(
        phone: '+26771000001', firstName: 'Test', lastName: 'Customer');
    await notifier.verifyOtp('123456');
    await notifier.completeRegistration();
    expect(states.map((s) => s.status), [
      AuthStateEnum.unauthenticated,
      AuthStateEnum.registering,
      AuthStateEnum.otpPending,
      AuthStateEnum.profileSetup,
      AuthStateEnum.authenticating,
      AuthStateEnum.authenticated,
    ]);
    expect(repository.lastOtp, '123456');
    expect(repository.lastRegistrationToken, 'registration-token');
    expect(container.read(authProvider).mustChangePin, isTrue);
    expect(container.read(authProvider).customer?.mustChangePin, isTrue);
  });

  test('PIN reset clears stale local session and PIN data', () async {
    FlutterSecureStorage.setMockInitialValues({
      'access_token': 'old-access-token',
      'refresh_token': 'old-refresh-token',
      'pin_hash': 'old-pin-hash',
      'pin_change_required': 'true',
      'device_id': 'customer-device',
      'event_ops_access_token': 'event-ops-session',
    });

    await container.read(authProvider.notifier).completePinReset(
          challengeId: 'pin-reset-challenge',
          otp: '999999',
          newPin: '735291',
        );

    expect(repository.lastResetChallenge, 'pin-reset-challenge');
    expect(repository.lastResetOtp, '999999');
    expect(repository.lastResetPin, '735291');
    expect(container.read(authProvider).isAuthenticated, isFalse);
    expect(await const SecureStorageService().readAccessToken(), isNull);
    expect(await const SecureStorageService().readRefreshToken(), isNull);
    expect(await const SecureStorageService().readPinHash(), isNull);
    expect(await const SecureStorageService().readPinChangeRequired(), isFalse);
    expect(
        await const SecureStorageService().readDeviceId(), 'customer-device');
    expect(await const SecureStorageService().readEventOpsAccessToken(),
        'event-ops-session');
  });

  test('rejected OTP retains its reference and does not advance registration',
      () async {
    final notifier = container.read(authProvider.notifier);
    await notifier.register('+26771000001');
    repository.rejectOtp = true;
    await notifier.verifyOtp('000000');
    final state = container.read(authProvider);
    expect(state.status, AuthStateEnum.otpPending);
    expect(state.otpReference, 'otp-ref');
    expect(state.registrationToken, isNull);
    expect(state.error, contains('OTP rejected'));
  });

  test('failed biometrics fall back to the backend PIN challenge', () async {
    biometric.available = true;
    await container.read(authProvider.notifier).login('+26771000001');
    expect(repository.loginCalls, 1);
    expect(container.read(authProvider).status, AuthStateEnum.otpPending);
    expect(container.read(authProvider).challengeToken, 'challenge-token');
  });

  test('PIN login submits entered PIN and caches its verifier after success',
      () async {
    final notifier = container.read(authProvider.notifier);
    await notifier.login('+26771000001');
    await notifier.verifyLogin('123456');
    expect(repository.lastChallenge, 'challenge-token');
    expect(repository.lastLoginPin, '123456');
    expect(await const SecureStorageService().readPinHash(), 'test-pin-hash');
    expect(container.read(authProvider).isAuthenticated, isTrue);
  });

  test('a cached hash never replaces entered PIN or authenticates a rejection',
      () async {
    FlutterSecureStorage.setMockInitialValues({'pin_hash': 'cached-pin-hash'});
    repository.rejectPin = true;
    final notifier = container.read(authProvider.notifier);
    await notifier.login('+26771000001');
    await notifier.verifyLogin('654321');
    expect(repository.lastLoginPin, '654321');
    expect(await const SecureStorageService().readPinHash(), 'cached-pin-hash');
    expect(container.read(authProvider).isAuthenticated, isFalse);
    expect(container.read(authProvider).error, contains('PIN rejected'));
  });

  test('rejected PIN preserves the challenge and permits a corrected retry',
      () async {
    repository.rejectPin = true;
    final notifier = container.read(authProvider.notifier);
    await notifier.login('+26771000001');
    await notifier.verifyLogin('001230');

    final rejected = container.read(authProvider);
    expect(rejected.status, AuthStateEnum.otpPending);
    expect(rejected.challengeToken, 'challenge-token');
    expect(rejected.error, contains('PIN rejected'));
    expect(rejected.isAuthenticated, isFalse);

    repository.rejectPin = false;
    await notifier.verifyLogin('001234');
    expect(repository.lastLoginPin, '001234');
    expect(container.read(authProvider).isAuthenticated, isTrue);
  });

  test('a pending PIN verification exposes loading and accepts one request',
      () async {
    repository.pendingLoginVerification = Completer<Customer>();
    final notifier = container.read(authProvider.notifier);
    await notifier.login('+26771000001');

    final first = notifier.verifyLogin('001234');
    expect(container.read(authProvider).status, AuthStateEnum.verifyingPin);
    final duplicate = notifier.verifyLogin('001234');
    expect(repository.verifyLoginCalls, 1);

    repository.pendingLoginVerification!.complete(repository.customer);
    await Future.wait([first, duplicate]);
    expect(container.read(authProvider).isAuthenticated, isTrue);
    expect(repository.verifyLoginCalls, 1);
  });

  test(
      'existing session restoration, reauthentication and logout still publish states',
      () async {
    FlutterSecureStorage.setMockInitialValues(
        {'access_token': 'test-session-token'});
    final notifier = container.read(authProvider.notifier);
    await notifier.checkAuthState();
    expect(container.read(authProvider).isAuthenticated, isTrue);
    notifier.requireReauth();
    expect(container.read(authProvider).isAuthenticated, isFalse);
    await notifier.logout();
    expect(repository.loggedOut, isTrue);
    expect(container.read(authProvider).status, AuthStateEnum.unauthenticated);
  });
}
