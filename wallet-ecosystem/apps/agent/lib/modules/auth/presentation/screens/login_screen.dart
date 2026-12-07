import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import 'package:wallet_agent/core/security/biometric_service.dart';
import 'package:wallet_agent/core/notifications/push_notification_service.dart';
import 'package:wallet_agent/core/theme/design_tokens.dart';
import 'package:wallet_agent/shared/widgets/offline_banner.dart';
import 'package:wallet_agent/shared/widgets/pin_pad_widget.dart';
import 'package:wallet_agent/shared/widgets/primary_button.dart';
import 'package:wallet_agent/modules/auth/presentation/auth_providers.dart';

final _biometricServiceProvider = Provider((_) => BiometricService());
const _apiBaseUrl = String.fromEnvironment('API_BASE_URL');

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _phoneController = TextEditingController();
  final _formKey = GlobalKey<FormState>();
  bool _isLoading = false;
  String _enteredPin = '';
  int _pinEntryVersion = 0;
  String? _errorMessage;
  DateTime? _lockoutUntil;

  @override
  void initState() {
    super.initState();
    _tryBiometric();
  }

  @override
  void dispose() {
    _phoneController.dispose();
    super.dispose();
  }

  Future<void> _tryBiometric() async {
    final biometric = ref.read(_biometricServiceProvider);
    final available = await biometric.isAvailable();
    if (!available || !mounted) return;
    final success = await biometric.authenticate();
    if (success && mounted) {
      // The server verifies the raw PIN. A client-side bcrypt hash cannot be
      // replayed as authentication evidence; biometric session recovery needs
      // a separate Identity refresh contract.
      final pinHash = await ref.read(secureStorageServiceProvider).getPinHash();
      if (pinHash != null && mounted) {
        setState(() => _errorMessage = 'Enter your PIN to continue.');
      }
    }
  }

  void _onPinCompleted(String pin) {
    if (!mounted) return;
    setState(() {
      _enteredPin = pin;
      _errorMessage = null;
    });
  }

  void _handleLogin() {
    if (_isLoading || !_formKey.currentState!.validate()) return;
    if (_enteredPin.length != 6) {
      setState(() => _errorMessage = 'Enter your 6-digit PIN.');
      return;
    }
    if (_apiBaseUrl.trim().isEmpty) {
      setState(() {
        _errorMessage =
            'Agent service is not configured. Launch with the local API config.';
      });
      return;
    }
    _submitLogin(pin: _enteredPin);
  }

  String? _normalizedPhone() {
    var digits = _phoneController.text.replaceAll(RegExp(r'\D'), '');
    if (digits.startsWith('267')) digits = digits.substring(3);
    if (digits.length != 8) return null;
    return '+267$digits';
  }

  Future<void> _submitLogin({required String pin}) async {
    if (_isLoading) return;
    setState(() {
      _isLoading = true;
      _errorMessage = null;
      _enteredPin = '';
      _pinEntryVersion++;
    });
    try {
      await ref.read(authNotifierProvider.notifier).login(
            phone: _normalizedPhone()!,
            pin: pin,
          );
      if (mounted) context.go('/dashboard');
    } on DioException catch (e) {
      final statusCode = e.response?.statusCode;
      final data = e.response?.data as Map<String, dynamic>?;
      if (statusCode == 423) {
        final unlockAt = data?['unlock_at'] as String?;
        setState(() {
          _lockoutUntil = unlockAt != null ? DateTime.parse(unlockAt) : null;
          _errorMessage =
              data?['message'] as String? ?? 'Account locked. Try again later.';
        });
      } else if (e.response == null) {
        setState(() {
          _errorMessage =
              'Unable to reach the Agent service. Check the API address and connection.';
        });
      } else if (statusCode == 401 || statusCode == 422) {
        final remaining = data?['attempts_remaining'] as int?;
        setState(() {
          _errorMessage = remaining != null && remaining < 3
              ? 'Incorrect PIN — $remaining attempts remaining.'
              : 'Invalid phone or PIN.';
        });
      } else {
        setState(() {
          _errorMessage =
              'Agent service returned an error. Please retry shortly.';
        });
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: Column(
          children: [
            const OfflineBanner(),
            Expanded(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(AppSpacing.lg),
                child: Form(
                  key: _formKey,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const SizedBox(height: AppSpacing.xl),
                      Center(
                        child: SvgPicture.asset(
                          'assets/branding/olekard-agent.svg',
                          semanticsLabel: 'OleKard Agent',
                          width: 210,
                          height: 58,
                          fit: BoxFit.contain,
                        ),
                      ),
                      const SizedBox(height: AppSpacing.md),
                      Text(
                        'Agent Login',
                        style: Theme.of(context).textTheme.displayMedium,
                      ),
                      const SizedBox(height: AppSpacing.xs),
                      Text(
                        'Enter both details, then tap Login.',
                        style: AppTypography.bodyMedium.copyWith(
                          color: AppColors.onSurfaceVariant,
                        ),
                      ),
                      const SizedBox(height: AppSpacing.xl),
                      TextFormField(
                        controller: _phoneController,
                        keyboardType: TextInputType.phone,
                        decoration: const InputDecoration(
                          labelText: 'Phone Number',
                          prefixIcon: Icon(Icons.phone),
                          prefixText: '+267 ',
                          hintText: '71000002',
                        ),
                        onChanged: (_) => setState(() {
                          _errorMessage = null;
                          _lockoutUntil = null;
                        }),
                        validator: (v) {
                          if (v == null || v.trim().isEmpty) {
                            return 'Phone number is required';
                          }
                          if (_normalizedPhone() == null) {
                            return 'Enter an 8-digit Botswana phone number';
                          }
                          return null;
                        },
                      ),
                      const SizedBox(height: AppSpacing.xl),
                      const Text(
                        'Enter your 6-digit PIN',
                        style: AppTypography.titleMedium,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      PinPadWidget(
                        key: ValueKey(_pinEntryVersion),
                        onCompleted: _onPinCompleted,
                        errorText: _errorMessage,
                        enabled: !_isLoading,
                        clearOnCompleted: false,
                      ),
                      if (_lockoutUntil != null)
                        Padding(
                          padding: const EdgeInsets.only(top: AppSpacing.sm),
                          child: Text(
                            'Locked until ${_lockoutUntil!.toLocal()}',
                            style: const TextStyle(
                              color: AppColors.error,
                              fontSize: 12,
                            ),
                          ),
                        ),
                      const SizedBox(height: AppSpacing.xl),
                      PrimaryButton(
                        label: 'Login',
                        isLoading: _isLoading,
                        onPressed: _handleLogin,
                      ),
                      const SizedBox(height: AppSpacing.md),
                      Center(
                        child: TextButton(
                          onPressed: () => context.push('/forgot-pin'),
                          child: const Text('Forgot PIN?'),
                        ),
                      ),
                      Center(
                        child: TextButton.icon(
                          onPressed: () => context.go('/agent-onboarding'),
                          icon: const Icon(Icons.person_add_alt_1_outlined),
                          label: const Text('Complete Agent onboarding'),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
