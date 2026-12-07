import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'package:wallet_agent/core/theme/design_tokens.dart';
import 'package:wallet_agent/shared/widgets/offline_banner.dart';
import 'package:wallet_agent/shared/widgets/primary_button.dart';
import 'package:wallet_agent/modules/customer_onboarding/domain/entities/customer_profile.dart';
import 'package:wallet_agent/modules/customer_onboarding/presentation/customer_onboarding_providers.dart';
import 'package:wallet_agent/modules/customer_onboarding/presentation/widgets/geographic_address_fields.dart';
import 'package:wallet_agent/core/api/api_client.dart';

class CustomerRegistrationFormScreen extends ConsumerStatefulWidget {
  const CustomerRegistrationFormScreen({super.key});

  @override
  ConsumerState<CustomerRegistrationFormScreen> createState() =>
      _CustomerRegistrationFormScreenState();
}

class _CustomerRegistrationFormScreenState
    extends ConsumerState<CustomerRegistrationFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _firstNameCtrl = TextEditingController();
  final _lastNameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _nationalIdCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _addressKey = GlobalKey<GeographicAddressFieldsState>();
  late final _locationDio = createDio(null);
  bool _isLoading = false;
  String _idType = 'national_id';
  String? _errorMessage;

  @override
  void dispose() {
    _firstNameCtrl.dispose();
    _lastNameCtrl.dispose();
    _phoneCtrl.dispose();
    _nationalIdCtrl.dispose();
    _emailCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    if (!(_addressKey.currentState?.validate() ?? false)) {
      setState(() => _errorMessage =
          'Complete the customer address, including country, state or province, district, and city.');
      return;
    }
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });
    try {
      final profile = CustomerProfile(
        firstName: _firstNameCtrl.text.trim(),
        lastName: _lastNameCtrl.text.trim(),
        phoneNumber: _phoneCtrl.text.trim(),
        nationalId: _nationalIdCtrl.text.trim(),
        idType: _idType,
        email: _emailCtrl.text.trim().isEmpty ? null : _emailCtrl.text.trim(),
        address: _addressKey.currentState?.address,
      );
      final result = await ref
          .read(customerOnboardingRepositoryProvider)
          .registerCustomer(profile);
      ref.read(registrationResultProvider.notifier).setResult(result);
      if (mounted) context.go('/onboarding/result', extra: result);
    } on DioException catch (e) {
      setState(() {
        _errorMessage = _registrationErrorMessage(e);
      });
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Register New Customer')),
      body: Column(
        children: [
          const OfflineBanner(),
          Expanded(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(AppSpacing.lg),
              child: Form(
                key: _formKey,
                child: Column(
                  children: [
                    TextFormField(
                      controller: _firstNameCtrl,
                      decoration: const InputDecoration(
                        labelText: 'First Name',
                        prefixIcon: Icon(Icons.person),
                      ),
                      textCapitalization: TextCapitalization.words,
                      validator: (v) =>
                          (v == null || v.trim().isEmpty) ? 'Required' : null,
                    ),
                    const SizedBox(height: AppSpacing.md),
                    TextFormField(
                      controller: _lastNameCtrl,
                      decoration: const InputDecoration(
                        labelText: 'Last Name',
                        prefixIcon: Icon(Icons.person_outline),
                      ),
                      textCapitalization: TextCapitalization.words,
                      validator: (v) =>
                          (v == null || v.trim().isEmpty) ? 'Required' : null,
                    ),
                    const SizedBox(height: AppSpacing.md),
                    TextFormField(
                      controller: _phoneCtrl,
                      decoration: const InputDecoration(
                        labelText: 'Phone Number',
                        prefixIcon: Icon(Icons.phone),
                        hintText: '71200000',
                        helperText:
                            'Botswana country code +267 is added automatically for local numbers.',
                      ),
                      keyboardType: TextInputType.phone,
                      validator: (v) {
                        if (v == null || v.trim().isEmpty) return 'Required';
                        final normalized =
                            CustomerProfile.normalizePhoneNumber(v.trim());
                        if (!RegExp(r'^\+[1-9]\d{6,14}$')
                            .hasMatch(normalized)) {
                          return 'Enter a valid phone number';
                        }
                        return null;
                      },
                    ),
                    const SizedBox(height: AppSpacing.md),
                    TextFormField(
                      controller: _nationalIdCtrl,
                      decoration: const InputDecoration(
                        labelText: 'ID or passport number',
                        prefixIcon: Icon(Icons.credit_card),
                      ),
                      validator: (v) =>
                          (v == null || v.trim().isEmpty) ? 'Required' : null,
                    ),
                    const SizedBox(height: AppSpacing.md),
                    DropdownButtonFormField<String>(
                      value: _idType,
                      decoration: const InputDecoration(
                          labelText: 'Identity document type'),
                      items: const [
                        DropdownMenuItem(
                            value: 'national_id', child: Text('National ID')),
                        DropdownMenuItem(
                            value: 'passport', child: Text('Passport')),
                      ],
                      onChanged: (value) {
                        if (value != null) setState(() => _idType = value);
                      },
                    ),
                    const SizedBox(height: AppSpacing.md),
                    TextFormField(
                      controller: _emailCtrl,
                      decoration: const InputDecoration(
                        labelText: 'Email (optional)',
                        prefixIcon: Icon(Icons.email),
                      ),
                      keyboardType: TextInputType.emailAddress,
                      validator: (v) {
                        if (v == null || v.trim().isEmpty) return null;
                        if (!RegExp(r'^[^@]+@[^@]+\.[^@]+$')
                            .hasMatch(v.trim())) {
                          return 'Enter a valid email';
                        }
                        return null;
                      },
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    Text('Customer address', style: AppTypography.titleLarge),
                    const SizedBox(height: AppSpacing.md),
                    GeographicAddressFields(
                        key: _addressKey, dio: _locationDio),
                    if (_errorMessage != null) ...[
                      const SizedBox(height: AppSpacing.md),
                      Semantics(
                        liveRegion: true,
                        child: Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(AppSpacing.md),
                          decoration: BoxDecoration(
                            color: AppColors.errorLight,
                            borderRadius:
                                BorderRadius.circular(AppSpacing.borderRadius),
                            border: Border.all(color: AppColors.error),
                          ),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Icon(Icons.error_outline,
                                  color: AppColors.error),
                              const SizedBox(width: AppSpacing.sm),
                              Expanded(
                                child: Text(
                                  _errorMessage!,
                                  style: AppTypography.bodyMedium
                                      .copyWith(color: AppColors.error),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                    const SizedBox(height: AppSpacing.xl),
                    PrimaryButton(
                      label: 'Register Customer',
                      isLoading: _isLoading,
                      onPressed: _submit,
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  String _registrationErrorMessage(DioException exception) {
    final response = exception.response?.data;
    if (response is Map) {
      final error = response['error'];
      if (error is Map) {
        final code = error['code'] as String?;
        if (code == 'PHONE_ALREADY_REGISTERED') {
          return 'This phone number already has an OleKard account. Ask the customer to sign in or continue with that account; a second account cannot be created for the same number.';
        }

        final details = error['details'];
        if (details is List && details.isNotEmpty && details.first is Map) {
          final detail = details.first as Map;
          final field = detail['field'] as String?;
          if (field == 'phone') {
            return 'Enter an 8-digit Botswana phone number or a valid international phone number.';
          }
          final detailMessage = detail['message'] as String?;
          if (detailMessage != null && detailMessage.isNotEmpty) {
            return detailMessage;
          }
        }

        final message = error['message'] as String?;
        if (message != null &&
            message.isNotEmpty &&
            message != 'The given data was invalid.') {
          return message;
        }
      }

      final message = response['message'] as String?;
      if (message != null && message.isNotEmpty) return message;
    }

    return 'Registration failed. Check the customer details and try again.';
  }
}
