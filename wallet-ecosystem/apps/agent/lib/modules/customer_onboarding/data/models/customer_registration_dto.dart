import 'package:wallet_agent/modules/customer_onboarding/domain/entities/customer_profile.dart';

class CustomerRegistrationRequestDto {
  final String firstName;
  final String lastName;
  final String phoneNumber;
  final String nationalId;
  final String idType;
  final String? email;
  final Map<String, dynamic>? address;

  const CustomerRegistrationRequestDto({
    required this.firstName,
    required this.lastName,
    required this.phoneNumber,
    required this.nationalId,
    required this.idType,
    this.email,
    this.address,
  });

  factory CustomerRegistrationRequestDto.fromProfile(CustomerProfile p) =>
      CustomerRegistrationRequestDto(
        firstName: p.firstName,
        lastName: p.lastName,
        phoneNumber: p.normalizedPhoneNumber,
        nationalId: p.nationalId,
        idType: p.idType,
        email: p.email,
        address: p.address,
      );

  Map<String, dynamic> toJson() => {
        'first_name': firstName,
        'last_name': lastName,
        'phone': phoneNumber,
        'id_type': idType,
        'id_number': nationalId,
        if (email != null) 'email': email,
        if (address != null) 'address': address,
      };
}

class RegistrationResultDto {
  final String customerId;
  final String phone;
  final String status;
  final String customerName;
  final String? temporaryPin;

  const RegistrationResultDto({
    required this.customerId,
    required this.phone,
    required this.status,
    required this.customerName,
    this.temporaryPin,
  });

  factory RegistrationResultDto.fromJson(Map<String, dynamic> json) {
    return RegistrationResultDto(
      customerId: json['id'] as String,
      phone: json['phone'] as String,
      status: json['status'] as String,
      customerName:
          '${json['first_name'] ?? ''} ${json['last_name'] ?? ''}'.trim(),
      temporaryPin: json['temporary_pin'] as String?,
    );
  }

  RegistrationResult toEntity() => RegistrationResult(
        customerId: customerId,
        phone: phone,
        status: status,
        customerName: customerName,
        temporaryPin: temporaryPin,
      );
}
