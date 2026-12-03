import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/legacy.dart'
    show StateNotifier, StateNotifierProvider;
import '../domain/entities/customer.dart';
import '../domain/repositories/auth_repository.dart';
import '../data/repositories/auth_repository_impl.dart';
import '../../../core/di/providers.dart';
import '../../../core/security/secure_storage_service.dart';
import '../../../core/security/pin_service.dart';
import '../../../core/security/biometric_service.dart';
import '../../../core/notifications/push_notification_service.dart';
import '../../../core/session/session_event_bus.dart';

enum AuthStateEnum {
  unauthenticated,
  authenticating,
  verifyingPin,
  authenticated,
  registering,
  otpPending,
  profileSetup,
}

class AuthState {
  final AuthStateEnum status;
  final Customer? customer;
  final String? error;
  final String? otpReference;
  final String? challengeToken;
  final String? registrationToken;
  final String? registrationPhone;
  final String? registrationFirstName;
  final String? registrationLastName;
  final String? errorCode;
  final bool mustChangePin;

  const AuthState({
    required this.status,
    this.customer,
    this.error,
    this.otpReference,
    this.challengeToken,
    this.registrationToken,
    this.registrationPhone,
    this.registrationFirstName,
    this.registrationLastName,
    this.errorCode,
    this.mustChangePin = false,
  });

  bool get isAuthenticated => status == AuthStateEnum.authenticated;

  AuthState copyWith({
    AuthStateEnum? status,
    Customer? customer,
    String? error,
    String? otpReference,
    String? challengeToken,
    String? registrationToken,
    String? registrationPhone,
    String? registrationFirstName,
    String? registrationLastName,
    String? errorCode,
    bool? mustChangePin,
  }) =>
      AuthState(
        status: status ?? this.status,
        customer: customer ?? this.customer,
        error: error,
        otpReference: otpReference ?? this.otpReference,
        challengeToken: challengeToken ?? this.challengeToken,
        registrationToken: registrationToken ?? this.registrationToken,
        registrationPhone: registrationPhone ?? this.registrationPhone,
        registrationFirstName:
            registrationFirstName ?? this.registrationFirstName,
        registrationLastName: registrationLastName ?? this.registrationLastName,
        errorCode: errorCode,
        mustChangePin: mustChangePin ?? this.mustChangePin,
      );
}

final authRepositoryProvider = Provider<AuthRepository>((ref) {
  final apiClient = ref.watch(apiClientProvider);
  return AuthRepositoryImpl(
    apiClient: apiClient,
    storage: const SecureStorageService(),
  );
});

final pinServiceProvider = Provider<PinService>((ref) => const PinService());
final biometricServiceProvider =
    Provider<BiometricService>((ref) => BiometricService());

class AuthNotifier extends StateNotifier<AuthState> {
  final AuthRepository _repo;
  final PinService _pinService;
  final BiometricService _biometric;
  final Ref _ref;
  bool _loginVerificationInProgress = false;
  late final StreamSubscription<void> _sessionExpiredSubscription;

  AuthNotifier(this._repo, this._pinService, this._biometric, this._ref)
      : super(const AuthState(status: AuthStateEnum.unauthenticated)) {
    _sessionExpiredSubscription =
        SessionEventBus.instance.onSessionExpired.listen((_) {
      _loginVerificationInProgress = false;
      state = const AuthState(
        status: AuthStateEnum.unauthenticated,
        error: 'Your session has expired. Please sign in again.',
      );
      _ref.invalidateSelf();
    });
  }

  @override
  void dispose() {
    unawaited(_sessionExpiredSubscription.cancel());
    super.dispose();
  }

  Future<void> checkAuthState() async {
    const storage = SecureStorageService();
    final token = await storage.readAccessToken();
    final mustChangePin = await storage.readPinChangeRequired();
    if (token != null) {
      state = state.copyWith(
        status: AuthStateEnum.authenticated,
        mustChangePin: mustChangePin,
      );
    } else {
      state = state.copyWith(status: AuthStateEnum.unauthenticated);
    }
  }

  Future<void> register(String phone) async {
    state = state.copyWith(status: AuthStateEnum.registering);
    try {
      final otpRef = await _repo.register(
        phone: phone,
        firstName: '',
        lastName: '',
      );
      state = state.copyWith(
        status: AuthStateEnum.otpPending,
        otpReference: otpRef,
        registrationPhone: phone,
        registrationFirstName: '',
        registrationLastName: '',
      );
    } catch (e) {
      state = state.copyWith(
        status: AuthStateEnum.unauthenticated,
        error: e.toString(),
        registrationPhone: phone,
        registrationFirstName: '',
        registrationLastName: '',
      );
    }
  }

  Future<void> initiateRegistration({
    required String phone,
    required String firstName,
    required String lastName,
  }) async {
    state = state.copyWith(status: AuthStateEnum.registering);
    try {
      final otpRef = await _repo.register(
        phone: phone,
        firstName: firstName,
        lastName: lastName,
      );
      state = state.copyWith(
        status: AuthStateEnum.otpPending,
        otpReference: otpRef,
        registrationPhone: phone,
        registrationFirstName: firstName,
        registrationLastName: lastName,
      );
    } catch (e) {
      state = state.copyWith(
        status: AuthStateEnum.unauthenticated,
        error: e.toString(),
        registrationPhone: phone,
        registrationFirstName: firstName,
        registrationLastName: lastName,
      );
    }
  }

  Future<void> verifyOtp(String code) async {
    final otpRef = state.otpReference;
    if (otpRef == null) return;

    try {
      final regToken = await _repo.verifyOtp(
        otpReference: otpRef,
        otpCode: code,
      );
      state = state.copyWith(
        status: AuthStateEnum.profileSetup,
        registrationToken: regToken,
      );
    } catch (e) {
      state = state.copyWith(
        error: e.toString(),
        errorCode: e is AuthException ? e.code : null,
      );
    }
  }

  Future<void> restartRegistrationVerification() async {
    final phone = state.registrationPhone;
    final firstName = state.registrationFirstName;
    final lastName = state.registrationLastName;
    if (phone == null || firstName == null || lastName == null) return;

    state = state.copyWith(status: AuthStateEnum.registering, error: null);
    try {
      final otpReference = await _repo.register(
        phone: phone,
        firstName: firstName,
        lastName: lastName,
      );
      state = state.copyWith(
        status: AuthStateEnum.otpPending,
        otpReference: otpReference,
        error: null,
        errorCode: null,
      );
    } catch (e) {
      state = state.copyWith(
        status: AuthStateEnum.profileSetup,
        error: e.toString(),
        errorCode: e is AuthException ? e.code : null,
      );
    }
  }

  Future<void> completeRegistration() async {
    final regToken = state.registrationToken;
    if (regToken == null) return;

    state = state.copyWith(status: AuthStateEnum.authenticating);
    try {
      final customer = await _repo.completeRegistration(
        registrationToken: regToken,
      );
      const storage = SecureStorageService();
      await storage.writePinChangeRequired(customer.mustChangePin);
      state = state.copyWith(
        status: AuthStateEnum.authenticated,
        customer: customer,
        mustChangePin: customer.mustChangePin,
        errorCode: null,
      );
      if (!customer.mustChangePin) await _registerPushToken();
    } catch (e) {
      state = state.copyWith(
        status: AuthStateEnum.profileSetup,
        error: e.toString(),
        errorCode: e is AuthException ? e.code : null,
      );
    }
  }

  Future<void> login(String phone) async {
    state = state.copyWith(status: AuthStateEnum.authenticating);
    try {
      // Try biometric first if available
      final biometricAvailable = await _biometric.isAvailable();
      if (biometricAvailable) {
        final authenticated = await _biometric.authenticate(
          'Authenticate to access your wallet',
        );
        if (authenticated) {
          state = state.copyWith(status: AuthStateEnum.authenticated);
          return;
        }
      }

      final result = await _repo.initiateLogin(phone: phone, method: 'pin');
      state = state.copyWith(
        status: AuthStateEnum.otpPending,
        challengeToken: result.challengeToken,
      );
    } catch (e) {
      state = state.copyWith(
        status: AuthStateEnum.unauthenticated,
        error: e.toString(),
      );
    }
  }

  Future<void> verifyLogin(String pin) async {
    final challengeToken = state.challengeToken;
    if (challengeToken == null || _loginVerificationInProgress) return;

    _loginVerificationInProgress = true;
    state = state.copyWith(status: AuthStateEnum.verifyingPin, error: null);
    try {
      const storage = SecureStorageService();
      final customer = await _repo.verifyLogin(
        challengeToken: challengeToken,
        pin: pin,
      );
      // The server verifies the entered PIN. Cache a local verifier only after
      // successful authentication; a cached hash must never replace PIN input.
      final pinHash = await _pinService.hashPin(pin);
      await storage.writePinHash(pinHash);
      await storage.writePinChangeRequired(customer.mustChangePin);
      state = state.copyWith(
        status: AuthStateEnum.authenticated,
        customer: customer,
        mustChangePin: customer.mustChangePin,
      );
      await _registerPushToken();
    } catch (e) {
      state = state.copyWith(
        status: AuthStateEnum.otpPending,
        error: e.toString(),
      );
    } finally {
      _loginVerificationInProgress = false;
    }
  }

  Future<void> logout() async {
    await _repo.logout();
    SessionEventBus.instance.fireLogout();
    state = const AuthState(status: AuthStateEnum.unauthenticated);
    _ref.invalidateSelf();
  }

  Future<void> completeRequiredPinChange() async {
    await const SecureStorageService().writePinChangeRequired(false);
    state = state.copyWith(mustChangePin: false);
  }

  Future<void> completePinReset({
    required String challengeId,
    required String otp,
    required String newPin,
  }) async {
    await _repo.completePinReset(
      challengeId: challengeId,
      otp: otp,
      newPin: newPin,
    );
    await const SecureStorageService().clearCustomerAuthSession();
    state = const AuthState(status: AuthStateEnum.unauthenticated);
  }

  void requireReauth() {
    state = const AuthState(status: AuthStateEnum.unauthenticated);
  }

  Future<void> _registerPushToken() async {
    try {
      final fcmToken = await PushNotificationService.getToken();
      final deviceId = await const SecureStorageService().readDeviceId();
      if (fcmToken != null && deviceId != null) {
        await _repo.registerPushToken(deviceId: deviceId, fcmToken: fcmToken);
      }
    } catch (_) {}
  }
}

final authProvider = StateNotifierProvider<AuthNotifier, AuthState>((ref) {
  final repo = ref.watch(authRepositoryProvider);
  final pinService = ref.watch(pinServiceProvider);
  final biometric = ref.watch(biometricServiceProvider);
  return AuthNotifier(repo, pinService, biometric, ref);
});
