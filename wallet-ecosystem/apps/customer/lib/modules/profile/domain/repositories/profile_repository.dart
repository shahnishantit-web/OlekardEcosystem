import '../entities/profile.dart';

abstract class ProfileRepository {
  Future<CustomerProfile> getProfile();
  Future<Map<String, dynamic>?> getAddress();
  Future<String> updateProfile(UpdateProfileRequest request);
  Future<String> updateAddress(Map<String, dynamic> address);
}
