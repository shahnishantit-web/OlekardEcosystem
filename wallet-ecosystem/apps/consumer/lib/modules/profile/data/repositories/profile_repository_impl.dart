import 'package:dio/dio.dart';
import 'package:uuid/uuid.dart';
import '../../../../core/api/api_client.dart';
import '../../domain/entities/profile.dart';
import '../../domain/repositories/profile_repository.dart';

class ProfileRepositoryImpl implements ProfileRepository {
  final Dio _dio;

  ProfileRepositoryImpl({required ApiClient apiClient}) : _dio = apiClient.dio;

  @override
  Future<CustomerProfile> getProfile() async {
    final res = await _dio.get('/v1/users/profile');
    return _fromJson(res.data['data'] as Map<String, dynamic>);
  }

  @override
  Future<Map<String, dynamic>?> getAddress() async {
    final response = await _dio.get('/v1/identity/profile/address');
    final data = response.data is Map ? response.data['data'] : null;
    return data is Map ? Map<String, dynamic>.from(data) : null;
  }

  @override
  Future<String> updateProfile(UpdateProfileRequest request) async {
    final response = await _dio.put('/v1/users/profile/personal',
        data: request.toJson(),
        options: Options(headers: {'Idempotency-Key': const Uuid().v4()}));
    final body = response.data;
    return body is Map && body['message'] is String
        ? body['message'] as String
        : 'Profile changes saved.';
  }

  @override
  Future<String> updateAddress(Map<String, dynamic> address) async {
    final response = await _dio.put('/v1/identity/profile/address',
        data: {'address': address},
        options: Options(headers: {'Idempotency-Key': const Uuid().v4()}));
    final body = response.data;
    final data = body is Map ? body['data'] : null;
    return data is Map && data['message'] is String
        ? data['message'] as String
        : 'Address changes saved.';
  }

  CustomerProfile _fromJson(Map<String, dynamic> j) => CustomerProfile(
        id: j['user_id'] as String,
        firstName: j['first_name'] as String,
        lastName: j['last_name'] as String,
        email: j['email'] as String? ?? '',
        phoneNumber: j['mobile_number'] as String?,
        avatarUrl: j['profile_photo_url'] as String?,
        kycStatus: j['kyc_status'] as String? ?? 'none',
        nationalId: j['national_id'] as String?,
        dateOfBirth: j['date_of_birth'] != null
            ? DateTime.tryParse(j['date_of_birth'] as String)
            : null,
        createdAt: DateTime.parse(j['created_at'] as String),
      );
}
