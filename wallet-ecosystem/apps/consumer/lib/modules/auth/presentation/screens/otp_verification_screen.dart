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
  Timer? _timer;
  int _secondsLeft = 60;
  bool _canResend = false;
  bool _verifying = false;
  final _codeController = TextEditingController();

  @override
  void initState() {
    super.initState();
    _startCountdown();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _codeController.dispose();
    super.dispose();
  }

  void _startCountdown() {
    _timer?.cancel();
    _secondsLeft = 60;
    _canResend = false;
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (_secondsLeft == 0) {
        t.cancel();
        setState(() => _canResend = true);
      } else {
        setState(() => _secondsLeft--);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authProvider);
    ref.listen(authProvider, (_, next) {
      if (next.status == AuthStateEnum.profileSetup) {
        context.go('/register/profile');
      }
      if (next.isAuthenticated) context.go('/home');
      if (next.error != null) {
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(SnackBar(content: Text(next.error!)));
      }
    });

    final phone = auth.registrationPhone;
    return Scaffold(
      appBar: AppBar(title: const Text('Verify your phone')),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 440),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(24, 20, 24, 32),
              children: [
                const SizedBox(height: 12),
                const CircleAvatar(
                  radius: 34,
                  backgroundColor: AppColors.primaryLight,
                  child: Icon(Icons.mark_email_read_outlined,
                      color: AppColors.primary, size: 32),
                ),
                const SizedBox(height: 22),
                Text('Enter verification code',
                    style: Theme.of(context).textTheme.headlineSmall,
                    textAlign: TextAlign.center),
                const SizedBox(height: 8),
                Text(
                  phone == null
                      ? 'Enter the 6-digit code sent to your phone.'
                      : 'Enter the 6-digit code sent to ${_maskPhone(phone)}.',
                  style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                        color: AppColors.textSecondary,
                      ),
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 24),
                TextField(
                  controller: _codeController,
                  enabled: !_verifying,
                  keyboardType: TextInputType.number,
                  textInputAction: TextInputAction.done,
                  autofillHints: const [AutofillHints.oneTimeCode],
                  maxLength: 6,
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                  textAlign: TextAlign.center,
                  style: Theme.of(context).textTheme.titleLarge?.copyWith(
                        letterSpacing: 10,
                        fontWeight: FontWeight.w700,
                      ),
                  decoration: const InputDecoration(
                    hintText: '• • • • • •',
                    counterText: '',
                    contentPadding: EdgeInsets.symmetric(vertical: 16),
                    border: OutlineInputBorder(),
                  ),
                  onChanged: (_) => setState(() {}),
                ),
                if (_verifying || auth.status == AuthStateEnum.registering) ...[
                  const SizedBox(height: 16),
                  const Center(
                    child: SizedBox(
                      width: 22,
                      height: 22,
                      child: CircularProgressIndicator(strokeWidth: 2.4),
                    ),
                  ),
                ],
                const SizedBox(height: 20),
                Center(
                  child: _canResend
                      ? TextButton.icon(
                          onPressed: auth.status == AuthStateEnum.registering
                              ? null
                              : _resendOtp,
                          icon: const Icon(Icons.refresh_rounded),
                          label: const Text('Resend verification code'),
                        )
                      : Text(
                          'You can request a new code in ${_secondsLeft}s',
                          textAlign: TextAlign.center,
                          style: Theme.of(context).textTheme.bodySmall,
                        ),
                ),
                const SizedBox(height: 20),
                PrimaryButton(
                  label: 'Verify',
                  isLoading: _verifying,
                  onPressed: !_verifying && _codeController.text.length == 6
                      ? () => _verify(_codeController.text)
                      : null,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _verify(String otp) async {
    if (otp.length != 6) return;
    setState(() => _verifying = true);
    try {
      await ref.read(authProvider.notifier).verifyOtp(otp);
    } finally {
      if (mounted) setState(() => _verifying = false);
    }
  }

  Future<void> _resendOtp() async {
    final previousReference = ref.read(authProvider).otpReference;
    await ref.read(authProvider.notifier).restartRegistrationVerification();
    if (!mounted) return;
    final updated = ref.read(authProvider);
    if (updated.status == AuthStateEnum.otpPending &&
        updated.otpReference != null &&
        updated.otpReference != previousReference) {
      _codeController.clear();
      _startCountdown();
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('A new verification code was requested.')),
      );
    }
  }

  String _maskPhone(String value) {
    final digits = value.replaceAll(RegExp(r'\D'), '');
    if (digits.length < 4) return value;
    return '+${digits.substring(0, digits.length - 3)}***${digits.substring(digits.length - 3)}';
  }
}
