import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../auth_providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/primary_button.dart';

class OtpVerificationScreen extends ConsumerStatefulWidget {
  const OtpVerificationScreen({super.key});

  @override
  ConsumerState<OtpVerificationScreen> createState() =>
      _OtpVerificationScreenState();
}

class _OtpVerificationScreenState extends ConsumerState<OtpVerificationScreen> {
  final _otpController = TextEditingController();
  Timer? _timer;
  int _secondsLeft = 60;
  bool _canResend = false;
  bool _isResending = false;

  @override
  void initState() {
    super.initState();
    _startCountdown();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _otpController.clear();
    _otpController.dispose();
    super.dispose();
  }

  void _startCountdown() {
    _timer?.cancel();
    _secondsLeft = 60;
    _canResend = false;
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (_secondsLeft <= 1) {
        timer.cancel();
        if (mounted)
          setState(() {
            _secondsLeft = 0;
            _canResend = true;
          });
      } else if (mounted) {
        setState(() => _secondsLeft--);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authProvider);
    final verifying = auth.status == AuthStateEnum.verifyingOtp;
    final initiating = auth.status == AuthStateEnum.registering;

    ref.listen(authProvider, (previous, next) {
      if (next.status == AuthStateEnum.profileSetup) {
        _otpController.clear();
        context.go('/register/profile');
      } else if (next.registrationNextAction == 'sign_in' &&
          next.error != null) {
        _otpController.clear();
        context.go('/login');
      }
    });

    return Scaffold(
      appBar: AppBar(title: const Text('Verify your number')),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 480),
            child: ListView(
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              padding: const EdgeInsets.all(AppSpacing.lg),
              children: [
                const SizedBox(height: AppSpacing.lg),
                const Icon(Icons.sms_outlined,
                    size: 44, color: AppColors.primary),
                const SizedBox(height: AppSpacing.lg),
                Text('Enter the verification code',
                    style: Theme.of(context).textTheme.headlineSmall,
                    textAlign: TextAlign.center),
                const SizedBox(height: AppSpacing.sm),
                Text(
                    'We sent a code to ${_mask(auth.registrationPhone ?? '')}.',
                    style: Theme.of(context)
                        .textTheme
                        .bodyMedium
                        ?.copyWith(color: AppColors.textSecondary),
                    textAlign: TextAlign.center),
                const SizedBox(height: AppSpacing.xl),
                TextField(
                  controller: _otpController,
                  enabled: !verifying && !initiating,
                  keyboardType: TextInputType.number,
                  textInputAction: TextInputAction.done,
                  autofillHints: const [AutofillHints.oneTimeCode],
                  maxLength: 6,
                  obscureText: true,
                  textAlign: TextAlign.center,
                  style: Theme.of(context)
                      .textTheme
                      .headlineMedium
                      ?.copyWith(letterSpacing: 12),
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                  decoration: const InputDecoration(
                    labelText: '6-digit code',
                    counterText: '',
                    border: OutlineInputBorder(),
                  ),
                  onSubmitted: (_) => _verify(),
                ),
                if (auth.error != null) ...[
                  const SizedBox(height: AppSpacing.md),
                  Text(auth.error!,
                      style: const TextStyle(color: AppColors.error),
                      textAlign: TextAlign.center),
                ],
                const SizedBox(height: AppSpacing.md),
                PrimaryButton(
                  label: 'Verify number',
                  isLoading: verifying,
                  onPressed: verifying || initiating ? null : _verify,
                ),
                const SizedBox(height: AppSpacing.md),
                Center(
                  child: TextButton(
                    onPressed: verifying || initiating
                        ? null
                        : () => context.go('/register'),
                    child: const Text('Change mobile number'),
                  ),
                ),
                Center(
                  child: _canResend
                      ? TextButton(
                          onPressed: _isResending || verifying || initiating
                              ? null
                              : _resendOtp,
                          child: _isResending
                              ? const Text('Sending new code…')
                              : const Text('Resend code'),
                        )
                      : Text('You can resend in ${_secondsLeft}s',
                          style: Theme.of(context).textTheme.bodySmall),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  String _mask(String phone) {
    if (phone.length < 7) return phone;
    return '${phone.substring(0, phone.length - 4).replaceAll(RegExp(r'\d(?=.{0,3}$)'), '•')} ${phone.substring(phone.length - 4)}';
  }

  void _verify() {
    final code = _otpController.text.trim();
    if (code.length != 6) {
      ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Enter the 6-digit code.')));
      return;
    }
    FocusScope.of(context).unfocus();
    ref.read(authProvider.notifier).verifyOtp(code);
  }

  Future<void> _resendOtp() async {
    setState(() => _isResending = true);
    _otpController.clear();
    await ref.read(authProvider.notifier).restartRegistrationVerification();
    if (!mounted) return;
    final auth = ref.read(authProvider);
    setState(() => _isResending = false);
    if (auth.status == AuthStateEnum.otpPending && auth.error == null)
      _startCountdown();
  }
}
