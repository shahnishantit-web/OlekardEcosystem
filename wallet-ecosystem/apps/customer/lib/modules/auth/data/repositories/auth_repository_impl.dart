import 'package:dio/dio.dart';
import '../../domain/entities/customer.dart';
import '../../domain/entities/registration_verification.dart';
import '../../domain/repositories/auth_repository.dart';
import '../models/auth_response_dto.dart';
import '../../../../core/api/api_client.dart';
import '../../../../core/security/secure_storage_service.dart';

class AuthException implements Exception {
  final String message;
  final String? code;
  final int? retryAfterSeconds;
  const AuthException(this.message, {this.code, this.retryAfterSeconds});

  @override
  String toString() => message;
}

class ValidationException implements Exception {
  final Map<String, List<String>> errors;
  const ValidationException(this.errors);

  @override
  String toString() => errors.values.expand((messages) => messages).join('\n');
}

class AuthRepositoryImpl implements AuthRepository {
  final Dio _dio;
  final SecureStorageService _storage;

  AuthRepositoryImpl(
      {required ApiClient apiClient, required SecureStorageService storage})
      : _dio = apiClient.dio,
        _storage = storage;

  @override
  Future<String> register({
    required String phone,
    required String firstName,
    required String lastName,
    Map<String, dynamic>? address,
  }) async {
    try {
      final res = await _dio.post('/v1/customer/auth/register/initiate', data: {
        'phone': phone,
        'first_name': firstName,
        'last_name': lastName,
        if (address != null) 'address': address,
      });
      return res.data['otp_reference'] as String;
    } on DioException catch (e) {
      _handleDioError(e);
    }
  }

  @override
  Future<RegistrationVerification> verifyOtp({
    required String otpReference,
    required String otpCode,
  }) async {
    try {
      final res = await _dio.post('/v1/customer/auth/register/verify', data: {
        'otp_reference': otpReference,
        'otp_code': otpCode,
      });
      final prefill = res.data['prefill'];
      return RegistrationVerification(
        nextAction: res.data['next_action'] as String? ?? 'finish_setup',
        registrationToken: res.data['registration_token'] as String?,
        firstName: prefill is Map ? prefill['first_name'] as String? : null,
        lastName: prefill is Map ? prefill['last_name'] as String? : null,
      );
    } on DioException catch (e) {
      _handleDioError(e);
    }
  }

  @override
  Future<Customer> completeRegistration({
    required String registrationToken,
    String? email,
    String? firstName,
    String? lastName,
    String? pin,
    String? pinConfirmation,
    bool termsAccepted = false,
  }) async {
    try {
      final res = await _dio.post(
        '/v1/customer/auth/register/complete',
        data: {
          if (email != null) 'email': email,
          if (firstName != null) 'first_name': firstName,
          if (lastName != null) 'last_name': lastName,
          if (pin != null) 'pin': pin,
          if (pinConfirmation != null) 'pin_confirmation': pinConfirmation,
          if (pin != null) 'terms_accepted': termsAccepted,
        },
        options:
            Options(headers: {'Authorization': 'Bearer $registrationToken'}),
      );
      final dto = AuthResponseDto.fromJson(res.data as Map<String, dynamic>);
      await _storage.writeAccessToken(dto.accessToken);
      await _storage.writeRefreshToken(dto.refreshToken);
      return dto.toCustomer();
    } on DioException catch (e) {
      _handleDioError(e);
    }
  }

  @override
  Future<({String challengeToken, String method})> initiateLogin({
    required String phone,
    required String method,
  }) async {
    try {
      final res = await _dio.post('/v1/customer/auth/login', data: {
        'phone': phone,
        'method': method,
      });
      return (
        challengeToken: res.data['challenge_token'] as String,
        method: res.data['method'] as String,
      );
    } on DioException catch (e) {
      _handleDioError(e);
    }
  }

  @override
  Future<Customer> verifyLogin({
    required String challengeToken,
    required String pin,
  }) async {
    try {
      final res = await _dio.post('/v1/customer/auth/login/verify', data: {
        'challenge_token': challengeToken,
        'pin': pin,
      });
      final dto = AuthResponseDto.fromJson(res.data as Map<String, dynamic>);
      await _storage.writeAccessToken(dto.accessToken);
      await _storage.writeRefreshToken(dto.refreshToken);
      return dto.toCustomer();
    } on DioException catch (e) {
      _handleDioError(e);
    }
  }

  @override
  Future<void> logout() async {
    try {
      await _dio.post('/v1/auth/logout');
    } catch (_) {
      // Always clear local storage regardless of network result
    } finally {
      await _storage.deleteAll();
    }
  }

  @override
  Future<String> refreshToken(String refreshToken) async {
    final res = await _dio.post(
      '/v1/auth/token/refresh',
      data: {'refresh_token': refreshToken},
    );
    final data = res.data['data'] as Map<String, dynamic>;
    final accessToken = data['access_token'] as String;
    await _storage.writeAccessToken(accessToken);
    await _storage.writeRefreshToken(data['refresh_token'] as String);
    return accessToken;
  }

  @override
  Future<String?> initiatePinReset(String phone) async {
    try {
      final res = await _dio
          .post('/v1/auth/pin/reset/initiate', data: {'mobile_number': phone});
      final data = res.data['data'] as Map<String, dynamic>;
      return data['challenge_id'] as String?;
    } on DioException catch (e) {
      _handleDioError(e);
    }
  }

  @override
  Future<void> completePinReset({
    required String challengeId,
    required String otp,
    required String newPin,
  }) async {
    try {
      await _dio.post('/v1/auth/pin/reset/complete', data: {
        'challenge_id': challengeId,
        'otp': otp,
        'new_pin': newPin,
      });
    } on DioException catch (e) {
      _handleDioError(e);
    }
  }

  @override
  Future<void> changePin({
    required String currentPin,
    required String newPin,
  }) async {
    try {
      await _dio.post('/v1/auth/pin/change', data: {
        'current_pin': currentPin,
        'new_pin': newPin,
      });
    } on DioException catch (e) {
      _handleDioError(e);
    }
  }

  @override
  Future<void> registerPushToken({
    required String deviceId,
    required String fcmToken,
  }) async {
    try {
      await _dio.post('/v1/customer/devices/$deviceId/push-token',
          data: {'fcm_token': fcmToken});
    } catch (_) {
      // Non-fatal — token registration can be retried
    }
  }

  @override
  Future<void> unregisterPushToken(String deviceId) async {
    try {
      await _dio.delete('/v1/customer/devices/$deviceId/push-token');
    } catch (_) {}
  }

  Never _handleDioError(DioException e) {
    final body = e.response?.data;
    final error = body is Map ? body['error'] : null;
    final message = error is Map
        ? error['message']
        : (body is Map ? body['message'] : null);
    final errors = body is Map ? body['errors'] : null;
    final details = error is Map ? error['details'] : null;
    if (e.response?.statusCode == 422) {
      final fields = <String, List<String>>{};
      if (errors is Map) {
        for (final entry in errors.entries) {
          final values = entry.value;
          if (values is List) {
            fields[entry.key.toString()] =
                values.map((value) => value.toString()).toList();
          }
        }
      }
      if (fields.isEmpty && details is List) {
        for (final detail in details.whereType<Map>()) {
          final field = detail['field']?.toString();
          final detailMessage = detail['message']?.toString();
          if (field != null &&
              field.isNotEmpty &&
              detailMessage != null &&
              detailMessage.isNotEmpty) {
            fields.putIfAbsent(field, () => []).add(detailMessage);
          }
        }
      }
      if (fields.isNotEmpty) throw ValidationException(fields);
    }
    if (e.response?.statusCode == 422 &&
        message is String &&
        message.trim().isNotEmpty) {
      // Preserve the server's clear validation summary when no field details
      // were supplied (for example, a legacy API response).
      throw AuthException(message,
          code: error is Map && error['code'] is String
              ? error['code'] as String
              : 'VALIDATION_ERROR');
    }
    final code = error is Map && error['code'] is String
        ? error['code'] as String
        : null;
    final rawRetryAfter = error is Map ? error['retry_after_seconds'] : null;
    final retryAfterSeconds = rawRetryAfter is num
        ? rawRetryAfter.toInt()
        : int.tryParse(rawRetryAfter?.toString() ?? '');
    throw AuthException(
      message is String
          ? message
          : e.message?.contains('API_BASE_URL is not configured') == true
              ? e.message!
              : 'Unable to authenticate. Please try again.',
      code: code,
      retryAfterSeconds: code == 'IDENTITY_004' ? retryAfterSeconds : null,
    );
  }
}
