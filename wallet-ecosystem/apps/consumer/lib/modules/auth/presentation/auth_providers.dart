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
import '../../../core/api/feature_read_cache.dart';

enum AuthStateEnum {
  unauthenticated,
  authenticating,
  verifyingPin,
  authenticated,
  registering,
  verifyingOtp,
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
  final int? retryAfterSeconds;
  final bool mustChangePin;
  final String? registrationNextAction;
  final bool registrationLegacyActivation;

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
    this.retryAfterSeconds,
    this.mustChangePin = false,
    this.registrationNextAction,
    this.registrationLegacyActivation = false,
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
    int? retryAfterSeconds,
    bool? mustChangePin,
    String? registrationNextAction,
    bool clearRegistrationNextAction = false,
    bool clearRegistrationToken = false,
    bool clearOtpReference = false,
    bool? registrationLegacyActivation,
  }) =>
      AuthState(
        status: status ?? this.status,
        customer: customer ?? this.customer,
        error: error,
        otpReference:
            clearOtpReference ? null : otpReference ?? this.otpReference,
        challengeToken: challengeToken ?? this.challengeToken,
        registrationToken: clearRegistrationToken
            ? null
            : registrationToken ?? this.registrationToken,
        registrationPhone: registrationPhone ?? this.registrationPhone,
        registrationFirstName:
            registrationFirstName ?? this.registrationFirstName,
        registrationLastName: registrationLastName ?? this.registrationLastName,
        errorCode: errorCode,
        retryAfterSeconds: retryAfterSeconds,
        mustChangePin: mustChangePin ?? this.mustChangePin,
        registrationNextAction: clearRegistrationNextAction
            ? null
            : registrationNextAction ?? this.registrationNextAction,
        registrationLegacyActivation:
            registrationLegacyActivation ?? this.registrationLegacyActivation,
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
    state = state.copyWith(
      status: AuthStateEnum.registering,
      error: null,
      clearRegistrationToken: true,
      clearOtpReference: true,
    );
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
        clearRegistrationNextAction: true,
        registrationLegacyActivation: false,
        error: null,
        errorCode: null,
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
    String firstName = '',
    String lastName = '',
    Map<String, dynamic>? address,
  }) async {
    final samePhone =
        _phoneKey(phone) == _phoneKey(state.registrationPhone ?? '');
    state = state.copyWith(
      status: AuthStateEnum.registering,
      error: null,
      clearRegistrationToken: true,
      clearOtpReference: true,
    );
    try {
      final otpRef = await _repo.register(
        phone: phone,
        firstName: firstName,
        lastName: lastName,
        address: address,
      );
      state = state.copyWith(
        status: AuthStateEnum.otpPending,
        otpReference: otpRef,
        registrationPhone: phone,
        registrationFirstName: firstName.isNotEmpty
            ? firstName
            : (samePhone ? state.registrationFirstName ?? '' : ''),
        registrationLastName: lastName.isNotEmpty
            ? lastName
            : (samePhone ? state.registrationLastName ?? '' : ''),
        clearRegistrationNextAction: true,
        registrationLegacyActivation: false,
        error: null,
        errorCode: null,
      );
    } catch (e) {
      state = state.copyWith(
        status: AuthStateEnum.unauthenticated,
        error: e.toString(),
        registrationPhone: phone,
        registrationFirstName: firstName.isNotEmpty
            ? firstName
            : (samePhone ? state.registrationFirstName ?? '' : ''),
        registrationLastName: lastName.isNotEmpty
            ? lastName
            : (samePhone ? state.registrationLastName ?? '' : ''),
      );
    }
  }

  Future<void> verifyOtp(String code) async {
    final otpRef = state.otpReference;
    if (otpRef == null) return;

    state = state.copyWith(status: AuthStateEnum.verifyingOtp, error: null);
    try {
      final verification = await _repo.verifyOtp(
        otpReference: otpRef,
        otpCode: code,
      );
      if (verification.nextAction == 'sign_in') {
        state = state.copyWith(
          status: AuthStateEnum.unauthenticated,
          registrationNextAction: 'sign_in',
          clearRegistrationToken: true,
          clearOtpReference: true,
          error:
              'Your number is verified. Sign in or use Forgot PIN to continue.',
        );
        return;
      }
      state = state.copyWith(
        status: AuthStateEnum.profileSetup,
        registrationToken: verification.registrationToken,
        registrationFirstName:
            verification.firstName ?? state.registrationFirstName,
        registrationLastName:
            verification.lastName ?? state.registrationLastName,
        registrationNextAction: verification.nextAction,
        registrationLegacyActivation:
            verification.nextAction == 'agent_customer_activation',
        error: null,
        errorCode: null,
      );
    } catch (e) {
      state = state.copyWith(
        status: AuthStateEnum.otpPending,
        error: e.toString(),
        errorCode: e is AuthException ? e.code : null,
      );
    }
  }

  Future<void> restartRegistrationVerification() async {
    final returnStatus = state.status;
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
        clearRegistrationToken: true,
        error: null,
        errorCode: null,
      );
    } catch (e) {
      state = state.copyWith(
        // Preserve the current step: an OTP resend failure should not eject
        // the customer from OTP entry, while an expired setup token stays on
        // the profile/setup recovery screen.
        status: returnStatus,
        error: e.toString(),
        errorCode: e is AuthException ? e.code : null,
      );
    }
  }

  /// Return to phone entry after OTP has been consumed. Keep the verified
  /// phone and non-sensitive name fields, but discard the one-time token/code.
  void returnToRegistrationPhone() {
    state = state.copyWith(
      status: AuthStateEnum.unauthenticated,
      clearRegistrationToken: true,
      clearOtpReference: true,
      clearRegistrationNextAction: true,
      registrationLegacyActivation: false,
      error: null,
      errorCode: null,
    );
  }

  void updateRegistrationName(
      {required String firstName, required String lastName}) {
    state = state.copyWith(
      registrationFirstName: firstName,
      registrationLastName: lastName,
    );
  }

  String _phoneKey(String phone) {
    final digits = phone.replaceAll(RegExp(r'\D'), '');
    return digits.length == 8 ? '267$digits' : digits;
  }

  Future<void> completeRegistration({
    String? firstName,
    String? lastName,
    String? pin,
    String? pinConfirmation,
    bool termsAccepted = false,
  }) async {
    final regToken = state.registrationToken;
    if (regToken == null) return;

    state = state.copyWith(status: AuthStateEnum.authenticating);
    try {
      final customer = await _repo.completeRegistration(
        registrationToken: regToken,
        firstName: state.registrationLegacyActivation ? null : firstName,
        lastName: state.registrationLegacyActivation ? null : lastName,
        pin: state.registrationLegacyActivation ? null : pin,
        pinConfirmation:
            state.registrationLegacyActivation ? null : pinConfirmation,
        termsAccepted: termsAccepted,
      );
      const storage = SecureStorageService();
      await storage.writePinChangeRequired(customer.mustChangePin);
      state = state.copyWith(
        status: AuthStateEnum.authenticated,
        customer: customer,
        mustChangePin: customer.mustChangePin,
        clearRegistrationToken: true,
        clearOtpReference: true,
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
        errorCode: e is AuthException ? e.code : null,
        retryAfterSeconds: e is AuthException ? e.retryAfterSeconds : null,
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
    FeatureReadCache.instance.clear();
    state = const AuthState(status: AuthStateEnum.unauthenticated);
  }

  void requireReauth() {
    FeatureReadCache.instance.clear();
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
