class CustomerProfile {
  final String firstName;
  final String lastName;
  final String phoneNumber;
  final String nationalId;
  final String idType;
  final String? email;
  final Map<String, dynamic>? address;

  const CustomerProfile({
    required this.firstName,
    required this.lastName,
    required this.phoneNumber,
    required this.nationalId,
    this.idType = 'national_id',
    this.email,
    this.address,
  });

  String get fullName => '$firstName $lastName';

  static String normalizePhoneNumber(String phoneNumber) {
    final compact = phoneNumber.replaceAll(RegExp(r'[\s()-]'), '');
    if (RegExp(r'^\d{8}$').hasMatch(compact)) return '+267$compact';
    if (RegExp(r'^267\d{8}$').hasMatch(compact)) return '+$compact';
    return compact;
  }

  String get normalizedPhoneNumber => normalizePhoneNumber(phoneNumber);
}

class RegistrationResult {
  final String customerId;
  final String phone;
  final String status;
  final String customerName;
  final String? temporaryPin;

  const RegistrationResult({
    required this.customerId,
    required this.phone,
    required this.status,
    required this.customerName,
    this.temporaryPin,
  });
}

class CustomerSearchResult {
  final String customerId;
  final String customerName;
  final String phoneNumber;
  final String status;

  const CustomerSearchResult({
    required this.customerId,
    required this.customerName,
    required this.phoneNumber,
    required this.status,
  });
}
