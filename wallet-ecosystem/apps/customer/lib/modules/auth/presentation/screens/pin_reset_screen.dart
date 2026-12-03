import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/pin_pad_widget.dart';
import '../../../../shared/widgets/primary_button.dart';
import '../auth_providers.dart';
import '../../data/repositories/auth_repository_impl.dart';

enum _ResetStep { verificationCode, newPin, confirmPin }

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
  _ResetStep _step = _ResetStep.verificationCode;
  String? _challengeId;
  String? _newPin;
  String? _error;
  bool _isLoading = false;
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
    super.dispose();
  }

  void _startResendCountdown() {
    _resendTimer?.cancel();
    setState(() => _resendSeconds = 60);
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
    final (title, subtitle) = switch (_step) {
      _ResetStep.verificationCode => (
          'Verify your phone',
          'Enter the 6-digit code sent to ${_maskedPhone(widget.phone)}.'
        ),
      _ResetStep.newPin => ('Choose a new PIN', 'Enter a private 6-digit PIN.'),
      _ResetStep.confirmPin => ('Confirm your new PIN', 'Enter it once more.'),
    };

    return Scaffold(
      appBar: AppBar(title: const Text('Reset PIN')),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(AppSpacing.lg),
          children: [
            const SizedBox(height: AppSpacing.md),
            Text(title,
                style: AppTypography.headline, textAlign: TextAlign.center),
            const SizedBox(height: AppSpacing.sm),
            Text(subtitle,
                style: AppTypography.body, textAlign: TextAlign.center),
            const SizedBox(height: AppSpacing.xl),
            if (_step == _ResetStep.verificationCode) ...[
              TextField(
                controller: _otpController,
                enabled: !_isLoading,
                keyboardType: TextInputType.number,
                textInputAction: TextInputAction.done,
                maxLength: 6,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                decoration: const InputDecoration(
                  labelText: 'Verification code',
                  hintText: '6-digit code',
                  prefixIcon: Icon(Icons.verified_user_outlined),
                ),
                onChanged: (_) => setState(() => _error = null),
              ),
              const SizedBox(height: AppSpacing.sm),
              if (_resendSeconds > 0)
                Text('You can request another code in ${_resendSeconds}s.',
                    textAlign: TextAlign.center,
                    style: Theme.of(context).textTheme.bodySmall)
              else
                TextButton(
                  onPressed: _isLoading ? null : _resendCode,
                  child: const Text('Resend verification code'),
                ),
              const SizedBox(height: AppSpacing.md),
              PrimaryButton(
                label: 'Continue',
                isLoading: _isLoading,
                onPressed: _isLoading ? null : _continueWithCode,
              ),
            ] else ...[
              if (_isLoading)
                const Center(child: CircularProgressIndicator())
              else
                PinPadWidget(onCompleted: _onPinEntered),
            ],
            if (_error != null) ...[
              const SizedBox(height: AppSpacing.md),
              Container(
                padding: const EdgeInsets.all(AppSpacing.md),
                decoration: BoxDecoration(
                  color: AppColors.errorBg,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Text(_error!,
                    style: const TextStyle(color: AppColors.error)),
              ),
            ],
          ],
        ),
      ),
    );
  }

  void _continueWithCode() {
    final otp = _otpController.text.trim();
    if (otp.length != 6) {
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
      if (_challengeId == null) {
        setState(() => _error =
            'If an account exists for this number, a new code has been sent.');
      }
    } catch (error) {
      setState(() => _error = _errorMessage(error));
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _onPinEntered(String pin) async {
    if (_step == _ResetStep.newPin) {
      setState(() {
        _newPin = pin;
        _error = null;
        _step = _ResetStep.confirmPin;
      });
      return;
    }

    if (_newPin != pin) {
      setState(() {
        _newPin = null;
        _error = 'PINs do not match. Enter your new PIN again.';
        _step = _ResetStep.newPin;
      });
      return;
    }

    if (_challengeId == null) {
      setState(() {
        _newPin = null;
        _error =
            'If an account exists for this number, a code has been sent. Check the number and try again.';
        _step = _ResetStep.verificationCode;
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
            newPin: pin,
          );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
            content: Text('PIN updated. Sign in with your new PIN.')),
      );
      context.go('/login');
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _newPin = null;
        _step = _ResetStep.newPin;
        _error = _errorMessage(error);
      });
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  String _maskedPhone(String phone) {
    if (phone.length < 5) return phone;
    return '${phone.substring(0, phone.length - 4)}••••';
  }

  String _errorMessage(Object error) {
    if (error is AuthException) return error.message;
    return 'PIN reset could not be completed. Check the code and try again.';
  }
}
