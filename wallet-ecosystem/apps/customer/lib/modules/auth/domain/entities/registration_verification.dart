class RegistrationVerification {
  const RegistrationVerification({
    required this.nextAction,
    this.registrationToken,
    this.firstName,
    this.lastName,
  });

  final String nextAction;
  final String? registrationToken;
  final String? firstName;
  final String? lastName;
}
