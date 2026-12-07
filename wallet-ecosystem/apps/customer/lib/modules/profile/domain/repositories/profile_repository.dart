import '../entities/profile.dart';

abstract class ProfileRepository {
  Future<CustomerProfile> getProfile();
  Future<Map<String, dynamic>?> getAddress();
  Future<CustomerProfile> updateProfile(UpdateProfileRequest request);
  Future<void> updateAddress(Map<String, dynamic> address);
}
