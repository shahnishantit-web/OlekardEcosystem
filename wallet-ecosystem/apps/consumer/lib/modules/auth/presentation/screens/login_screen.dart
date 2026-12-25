import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../auth_providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/pin_pad_widget.dart';
import '../../../../shared/widgets/primary_button.dart';

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _phoneController = TextEditingController();
  final _formKey = GlobalKey<FormState>();
  bool _showPhoneStep = true;

  @override
  void dispose() {
    _phoneController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authProvider);
    final pinStep = !_showPhoneStep &&
        (auth.status == AuthStateEnum.otpPending ||
            auth.status == AuthStateEnum.verifyingPin);
    final loading = auth.status == AuthStateEnum.authenticating;
    ref.listen(authProvider, (previous, next) {
      if (next.isAuthenticated) context.go('/home');
      if (next.status == AuthStateEnum.otpPending) {
        setState(() => _showPhoneStep = false);
      }
    });

    return Scaffold(
      backgroundColor: AppColors.surface,
      resizeToAvoidBottomInset: true,
      body: SafeArea(
        child: LayoutBuilder(builder: (context, constraints) {
          return Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 460),
              child: SingleChildScrollView(
                keyboardDismissBehavior:
                    ScrollViewKeyboardDismissBehavior.onDrag,
                padding: const EdgeInsets.fromLTRB(24, 20, 24, 20),
                child: ConstrainedBox(
                  constraints: BoxConstraints(
                    minHeight: (constraints.maxHeight - 44)
                        .clamp(0.0, constraints.maxHeight)
                        .toDouble(),
                  ),
                  child: AnimatedSwitcher(
                    duration: const Duration(milliseconds: 180),
                    child: pinStep
                        ? _pinContent(context, auth, key: const ValueKey('pin'))
                        : _phoneContent(context, auth, loading,
                            key: const ValueKey('phone')),
                  ),
                ),
              ),
            ),
          );
        }),
      ),
    );
  }

  Widget _brand({required bool compact}) => Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Image.asset('assets/branding/olekard-logo.png',
              semanticLabel: 'OleKard',
              width: 168,
              height: 48,
              fit: BoxFit.contain),
          SizedBox(height: compact ? 24 : 38),
        ],
      );

  Widget _phoneBrand() => Padding(
        padding: const EdgeInsets.only(bottom: 20),
        child: Center(
          child: Image.asset(
            'assets/branding/olekard-logo.png',
            semanticLabel: 'OleKard',
            width: 198,
            height: 58,
            fit: BoxFit.contain,
          ),
        ),
      );

  Widget _phoneContent(BuildContext context, AuthState auth, bool loading,
          {Key? key}) =>
      Form(
        key: _formKey,
        child: Column(
          key: key,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _phoneBrand(),
            Text(
              'Welcome back',
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.titleLarge?.copyWith(
                    fontSize: 22,
                    fontWeight: FontWeight.w700,
                  ),
            ),
            const SizedBox(height: 6),
            Text(
              'Sign in with your phone number to continue',
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                    color: AppColors.textSecondary,
                  ),
            ),
            const SizedBox(height: 24),
            TextFormField(
              controller: _phoneController,
              keyboardType: kIsWeb ? TextInputType.text : TextInputType.phone,
              textInputAction: TextInputAction.done,
              autofillHints: const [AutofillHints.telephoneNumber],
              onFieldSubmitted: (_) => _submit(),
              decoration: InputDecoration(
                hintText: '71 234 567',
                filled: true,
                fillColor: AppColors.alternateSurface,
                prefixIconConstraints: const BoxConstraints(
                  minWidth: 98,
                  minHeight: 48,
                ),
                prefixIcon: const Padding(
                  padding: EdgeInsets.only(left: 12, right: 8),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      _BotswanaFlag(),
                      SizedBox(width: 8),
                      Text(
                        '+267',
                        style: TextStyle(
                          color: AppColors.onSurface,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ],
                  ),
                ),
                semanticCounterText: 'Botswana phone number',
                contentPadding: const EdgeInsets.symmetric(
                  horizontal: 12,
                  vertical: 16,
                ),
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(AppRadii.input),
                  borderSide: const BorderSide(
                      color: AppColors.outline),
                ),
                enabledBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(AppRadii.input),
                  borderSide: const BorderSide(
                      color: AppColors.outline),
                ),
                focusedBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(AppRadii.input),
                  borderSide: const BorderSide(
                      color: AppColors.primary, width: 1.6),
                ),
              ),
              validator: (value) {
                final phone = _normalizedPhone(value ?? '');
                if (phone.isEmpty) return 'Enter your phone number';
                if (!RegExp(r'^\+\d{10,15}$').hasMatch(phone)) {
                  return 'Enter a valid phone number';
                }
                return null;
              },
            ),
            if (auth.error != null) _inlineError(auth.error!),
            const SizedBox(height: 16),
            PrimaryButton(
              label: 'Continue',
              isLoading: loading,
              onPressed: _submit,
            ),
            const SizedBox(height: 14),
            const Row(
              children: [
                Expanded(child: Divider()),
                Padding(
                  padding: EdgeInsets.symmetric(horizontal: 12),
                  child: Text(
                    'or',
                    style: TextStyle(
                        color: AppColors.textSecondary),
                  ),
                ),
                Expanded(child: Divider()),
              ],
            ),
            const SizedBox(height: 14),
            OutlinedButton(
              onPressed: () => context.push('/register'),
              child: const Text('Get started'),
            ),
          ],
        ),
      );

  Widget _pinContent(BuildContext context, AuthState auth, {Key? key}) {
    final verifying = auth.status == AuthStateEnum.verifyingPin;
    return Column(
      key: key,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Align(
          alignment: Alignment.centerLeft,
          child: IconButton(
            tooltip: 'Change phone number',
            onPressed:
                verifying ? null : () => setState(() => _showPhoneStep = true),
            icon: const Icon(Icons.arrow_back_rounded),
          ),
        ),
        Container(
          width: 52,
          height: 52,
          decoration: const BoxDecoration(
            color: AppColors.primaryLight,
            shape: BoxShape.circle,
          ),
          child: const Icon(
            Icons.shield_outlined,
            size: 30,
            color: AppColors.primary,
          ),
        ),
        const SizedBox(height: 14),
        Text('Enter your PIN',
            textAlign: TextAlign.center,
            style: Theme.of(context).textTheme.headlineSmall),
        const SizedBox(height: 8),
        Text('Enter your 6-digit PIN to sign in.',
            textAlign: TextAlign.center,
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                color: AppColors.textSecondary)),
        const SizedBox(height: 22),
        PinPadWidget(
          enabled: !verifying,
          onCompleted: (pin) =>
              unawaited(ref.read(authProvider.notifier).verifyLogin(pin)),
        ),
        if (auth.error != null)
          auth.errorCode == 'IDENTITY_004'
              ? _accountLockedMessage(auth.retryAfterSeconds)
              : _inlineError(auth.error!),
        if (verifying) ...[
          const SizedBox(height: 12),
          const LinearProgressIndicator(),
          const SizedBox(height: 8),
          const Text('Verifying securely…', textAlign: TextAlign.center),
        ],
        const SizedBox(height: 14),
        Center(
            child: TextButton(
                onPressed: verifying ? null : () => context.push('/forgot-pin'),
                child: const Text('Forgot PIN?'))),
      ],
    );
  }

  Widget _inlineError(String message) => Padding(
        padding: const EdgeInsets.only(top: 12),
        child: Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
              color: AppColors.errorBg,
              borderRadius: BorderRadius.circular(12)),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Icon(Icons.error_outline_rounded,
                size: 20, color: AppColors.error),
            const SizedBox(width: 8),
            Expanded(
                child: Text(message,
                    style: const TextStyle(color: AppColors.error))),
          ]),
        ),
      );

  Widget _accountLockedMessage(int? retryAfterSeconds) {
    final retryMessage = switch (retryAfterSeconds) {
      final seconds? when seconds >= 60 =>
        'Please try again in ${seconds ~/ 60} min ${seconds % 60} sec.',
      final seconds? when seconds > 0 =>
        'Please try again in about $seconds seconds.',
      _ => 'Please wait for the configured lockout period before retrying.',
    };
    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: AppColors.errorBg,
          borderRadius: BorderRadius.circular(12),
        ),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Icon(Icons.lock_clock_outlined,
                size: 20, color: AppColors.error),
            const SizedBox(width: 8),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Account is Locked',
                      style: TextStyle(
                          color: AppColors.error, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 4),
                  Text(retryMessage,
                      style: const TextStyle(color: AppColors.error)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  void _submit() {
    if (_formKey.currentState!.validate()) {
      FocusScope.of(context).unfocus();
      setState(() => _showPhoneStep = true);
      ref
          .read(authProvider.notifier)
          .login(_normalizedPhone(_phoneController.text));
    }
  }

  String _normalizedPhone(String value) {
    final phone = value.replaceAll(RegExp(r'[\s()-]'), '');
    if (phone.startsWith('+')) return phone;
    if (phone.startsWith('267')) return '+$phone';
    return '+267$phone';
  }
}

class _BotswanaFlag extends StatelessWidget {
  const _BotswanaFlag();

  @override
  Widget build(BuildContext context) => Container(
        width: 22,
        height: 15,
        decoration: BoxDecoration(
          color: const Color(0xFF75AADB),
          borderRadius: BorderRadius.circular(2),
          border: Border.all(
              color: AppColors.outline, width: .5),
        ),
        child: Center(
          child: Container(
            height: 4,
            decoration: const BoxDecoration(
              color: Colors.white,
              border: Border.symmetric(
                horizontal: BorderSide(color: Color(0xFF111111), width: 1.4),
              ),
            ),
          ),
        ),
      );
}
