import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/primary_button.dart';
import '../../data/repositories/auth_repository_impl.dart';
import '../auth_providers.dart';

enum _ResetStep { verificationCode, newPin }

class PinResetScreen extends ConsumerStatefulWidget {
  final String? challengeId;
  final String phone;

  const PinResetScreen({
    super.key,
    required this.challengeId,
    required this.phone,
  });

  @override
  ConsumerState<PinResetScreen> createState() => _PinResetScreenState();
}

class _PinResetScreenState extends ConsumerState<PinResetScreen> {
  final _otpController = TextEditingController();
  final _newPinController = TextEditingController();
  final _confirmPinController = TextEditingController();
  _ResetStep _step = _ResetStep.verificationCode;
  String? _challengeId;
  String? _error;
  bool _isLoading = false;
  bool _obscureNewPin = true;
  bool _obscureConfirmPin = true;
  int _resendSeconds = 60;
  Timer? _resendTimer;

  @override
  void initState() {
    super.initState();
    _challengeId = widget.challengeId;
    _startResendCountdown();
  }

  @override
  void dispose() {
    _resendTimer?.cancel();
    _otpController.dispose();
    _newPinController.dispose();
    _confirmPinController.dispose();
    super.dispose();
  }

  void _startResendCountdown() {
    _resendTimer?.cancel();
    _resendSeconds = 60;
    _resendTimer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (!mounted) return timer.cancel();
      if (_resendSeconds <= 1) {
        timer.cancel();
        setState(() => _resendSeconds = 0);
      } else {
        setState(() => _resendSeconds--);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final isCodeStep = _step == _ResetStep.verificationCode;
    final title = isCodeStep ? 'Enter verification code' : 'Create a new PIN';
    final subtitle = isCodeStep
        ? 'We sent a 6-digit code to ${_maskedPhone(widget.phone)}.'
        : 'Set a new 6-digit PIN for your OleKard account.';

    return Scaffold(
      appBar: AppBar(title: const Text('Reset PIN')),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 440),
            child: ListView(
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              padding: const EdgeInsets.fromLTRB(24, 20, 24, 28),
              children: [
                Center(
                  child: Container(
                    width: 62,
                    height: 62,
                    decoration: const BoxDecoration(
                      color: AppColors.primaryLight,
                      shape: BoxShape.circle,
                    ),
                    child: Icon(
                      isCodeStep
                          ? Icons.shield_outlined
                          : Icons.lock_reset_rounded,
                      color: AppColors.primary,
                      size: 34,
                    ),
                  ),
                ),
                const SizedBox(height: 20),
                Text(
                  title,
                  style: Theme.of(context).textTheme.headlineSmall,
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 8),
                Text(
                  subtitle,
                  style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                        color: AppColors.textSecondary,
                      ),
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 28),
                if (isCodeStep) ...[
                  TextField(
                    controller: _otpController,
                    enabled: !_isLoading,
                    keyboardType: TextInputType.number,
                    textInputAction: TextInputAction.done,
                    autofillHints: const [AutofillHints.oneTimeCode],
                    maxLength: 6,
                    inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                    decoration: const InputDecoration(
                      labelText: 'Verification code',
                      hintText: 'Enter 6-digit code',
                      prefixIcon: Icon(Icons.verified_user_outlined),
                      counterText: '',
                    ),
                    onChanged: (_) => setState(() => _error = null),
                    onSubmitted: (_) => _continueWithCode(),
                  ),
                  const SizedBox(height: 8),
                  Center(
                    child: _resendSeconds > 0
                        ? Text(
                            'Didn’t receive the code? Resend in ${_resendSeconds}s',
                            textAlign: TextAlign.center,
                            style: Theme.of(context).textTheme.bodySmall,
                          )
                        : TextButton(
                            onPressed: _isLoading ? null : _resendCode,
                            child: const Text('Resend verification code'),
                          ),
                  ),
                  const SizedBox(height: 16),
                  PrimaryButton(
                    label: 'Continue',
                    isLoading: _isLoading,
                    onPressed: _isLoading ? null : _continueWithCode,
                  ),
                ] else ...[
                  Card(
                    color: Theme.of(context)
                        .colorScheme
                        .primaryContainer
                        .withValues(alpha: .45),
                    child: const Padding(
                      padding: EdgeInsets.all(14),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Icon(Icons.info_outline_rounded,
                              color: AppColors.primary),
                          SizedBox(width: 10),
                          Expanded(
                            child: Text(
                              'Choose a hard-to-guess 6-digit PIN. Avoid all '
                              'repeated digits such as 000000 or 111111, and '
                              'counting patterns like 123456 or 654321. Common combinations '
                              'such as 112233, 121212, 123123 and 010203 may '
                              'also be rejected. If the API rejects your PIN, '
                              'try a different, less predictable combination.',
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  TextField(
                    controller: _newPinController,
                    enabled: !_isLoading,
                    keyboardType: TextInputType.number,
                    textInputAction: TextInputAction.next,
                    obscureText: _obscureNewPin,
                    maxLength: 6,
                    inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                    decoration: InputDecoration(
                      labelText: 'New PIN',
                      hintText: 'Enter 6-digit PIN',
                      prefixIcon: const Icon(Icons.lock_outline_rounded),
                      suffixIcon: IconButton(
                        tooltip: _obscureNewPin ? 'Show PIN' : 'Hide PIN',
                        onPressed: () =>
                            setState(() => _obscureNewPin = !_obscureNewPin),
                        icon: Icon(_obscureNewPin
                            ? Icons.visibility_outlined
                            : Icons.visibility_off_outlined),
                      ),
                      counterText: '',
                    ),
                    onChanged: (_) => setState(() => _error = null),
                  ),
                  const SizedBox(height: 14),
                  TextField(
                    controller: _confirmPinController,
                    enabled: !_isLoading,
                    keyboardType: TextInputType.number,
                    textInputAction: TextInputAction.done,
                    obscureText: _obscureConfirmPin,
                    maxLength: 6,
                    inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                    decoration: InputDecoration(
                      labelText: 'Confirm new PIN',
                      hintText: 'Enter PIN again',
                      prefixIcon: const Icon(Icons.lock_outline_rounded),
                      suffixIcon: IconButton(
                        tooltip: _obscureConfirmPin ? 'Show PIN' : 'Hide PIN',
                        onPressed: () => setState(
                          () => _obscureConfirmPin = !_obscureConfirmPin,
                        ),
                        icon: Icon(_obscureConfirmPin
                            ? Icons.visibility_outlined
                            : Icons.visibility_off_outlined),
                      ),
                      counterText: '',
                    ),
                    onChanged: (_) => setState(() => _error = null),
                    onSubmitted: (_) => _submitReset(),
                  ),
                  const SizedBox(height: 12),
                  _pinRequirement(
                    'Use exactly 6 digits',
                    _newPinController.text.length == 6,
                  ),
                  const SizedBox(height: 8),
                  _pinRequirement(
                    'PIN entries match',
                    _newPinController.text.isNotEmpty &&
                        _newPinController.text == _confirmPinController.text,
                  ),
                  const SizedBox(height: 20),
                  PrimaryButton(
                    label: 'Update PIN',
                    isLoading: _isLoading,
                    onPressed: _isLoading ? null : _submitReset,
                  ),
                ],
                if (_error != null) ...[
                  const SizedBox(height: AppSpacing.md),
                  Container(
                    padding: const EdgeInsets.all(AppSpacing.md),
                    decoration: BoxDecoration(
                      color: AppColors.errorBg,
                      borderRadius: BorderRadius.circular(AppRadii.tile),
                    ),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Icon(Icons.error_outline_rounded,
                            size: 20, color: AppColors.error),
                        const SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            _error!,
                            style: const TextStyle(color: AppColors.error),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _pinRequirement(String label, bool met) => Row(
        children: [
          Icon(
            met ? Icons.check_circle_rounded : Icons.circle_outlined,
            size: 18,
            color: met
                ? AppColors.success
                : AppColors.textSecondary,
          ),
          const SizedBox(width: 8),
          Text(
            label,
            style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  color: met
                      ? AppColors.success
                      : AppColors.textSecondary,
                ),
          ),
        ],
      );

  void _continueWithCode() {
    if (_otpController.text.trim().length != 6) {
      setState(() => _error = 'Enter the 6-digit verification code.');
      return;
    }
    setState(() {
      _error = null;
      _step = _ResetStep.newPin;
    });
  }

  Future<void> _resendCode() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      _challengeId =
          await ref.read(authRepositoryProvider).initiatePinReset(widget.phone);
      _otpController.clear();
      _startResendCountdown();
      if (_challengeId == null && mounted) {
        setState(() => _error =
            'If an account exists for this number, a new code has been sent.');
      }
    } catch (error) {
      if (mounted) setState(() => _error = _errorMessage(error));
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _submitReset() async {
    final newPin = _newPinController.text;
    final confirmPin = _confirmPinController.text;
    if (newPin.length != 6) {
      setState(() => _error = 'Your new PIN must contain exactly 6 digits.');
      return;
    }
    if (newPin != confirmPin) {
      setState(() => _error = 'PINs do not match. Check both entries.');
      return;
    }
    if (_challengeId == null) {
      setState(() {
        _step = _ResetStep.verificationCode;
        _error =
            'The verification session is unavailable. Request a new code to continue.';
      });
      return;
    }

    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      await ref.read(authProvider.notifier).completePinReset(
            challengeId: _challengeId!,
            otp: _otpController.text.trim(),
            newPin: newPin,
          );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('PIN updated. Sign in with your new PIN.'),
        ),
      );
      context.go('/login');
    } catch (error) {
      if (!mounted) return;
      setState(() => _error = _errorMessage(error));
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  String _maskedPhone(String phone) {
    if (phone.length < 5) return phone;
    return '${phone.substring(0, phone.length - 4)}\u2022\u2022\u2022\u2022';
  }

  String _errorMessage(Object error) {
    if (error is AuthException) return error.message;
    return 'PIN reset could not be completed. Check the code and try again.';
  }
}
