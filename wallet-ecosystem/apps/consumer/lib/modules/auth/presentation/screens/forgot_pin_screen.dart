import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../auth_providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/primary_button.dart';

class ForgotPinScreen extends ConsumerStatefulWidget {
  const ForgotPinScreen({super.key});

  @override
  ConsumerState<ForgotPinScreen> createState() => _ForgotPinScreenState();
}

class _ForgotPinScreenState extends ConsumerState<ForgotPinScreen> {
  final _formKey = GlobalKey<FormState>();
  final _phoneController = TextEditingController();
  bool _isLoading = false;
  String? _error;

  @override
  void dispose() {
    _phoneController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Reset PIN')),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 460),
            child: SingleChildScrollView(
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              padding: const EdgeInsets.fromLTRB(24, 20, 24, 28),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const CircleAvatar(
                      radius: 32,
                      backgroundColor:
                          AppColors.primaryLight,
                      child: Icon(Icons.lock_reset_rounded,
                          color: AppColors.primary,
                          size: 30),
                    ),
                    const SizedBox(height: 22),
                    Text('Forgot your PIN?',
                        textAlign: TextAlign.center,
                        style: Theme.of(context).textTheme.headlineSmall),
                    const SizedBox(height: 8),
                    Text(
                      'Enter the phone number on your OleKard account. We’ll send a verification code to confirm it’s you.',
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                            color:
                                AppColors.textSecondary,
                          ),
                    ),
                    const SizedBox(height: 26),
                    TextFormField(
                      controller: _phoneController,
                      keyboardType: TextInputType.phone,
                      textInputAction: TextInputAction.done,
                      autofillHints: const [AutofillHints.telephoneNumber],
                      onFieldSubmitted: (_) => _submit(),
                      decoration: const InputDecoration(
                        hintText: '71 234 567',
                        prefixIconConstraints:
                            BoxConstraints(minWidth: 98, minHeight: 48),
                        prefixIcon: Padding(
                          padding: EdgeInsets.only(left: 12, right: 8),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              _BotswanaFlag(),
                              SizedBox(width: 8),
                              Text(
                                '+267',
                                style: TextStyle(
                                  color:
                                      AppColors.onSurface,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            ],
                          ),
                        ),
                        filled: true,
                        fillColor: AppColors.alternateSurface,
                      ),
                      onChanged: (_) => setState(() => _error = null),
                      validator: (v) {
                        if (v == null || v.trim().isEmpty) {
                          return 'Phone number required';
                        }
                        return _normalizedPhone(v) == null
                            ? 'Enter an 8-digit Botswana number or +267 number'
                            : null;
                      },
                    ),
                    if (_error != null) ...[
                      const SizedBox(height: AppSpacing.md),
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: AppColors.errorBg,
                          borderRadius: BorderRadius.circular(AppRadii.tile),
                        ),
                        child: Text(_error!,
                            style: const TextStyle(color: AppColors.error)),
                      ),
                    ],
                    const SizedBox(height: 22),
                    PrimaryButton(
                      label: 'Send verification code',
                      isLoading: _isLoading,
                      onPressed: _isLoading ? null : _submit,
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() => _isLoading = true);
    try {
      final phone = _normalizedPhone(_phoneController.text)!;
      final challengeId =
          await ref.read(authRepositoryProvider).initiatePinReset(phone);
      if (mounted) {
        context.push('/forgot-pin/new-pin', extra: {
          'challenge_id': challengeId,
          'phone': phone,
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = e.toString());
      }
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  String? _normalizedPhone(String value) {
    final compact = value.trim().replaceAll(RegExp(r'[\s()-]'), '');
    final digits = compact.replaceAll(RegExp(r'\D'), '');
    if (compact.startsWith('+')) {
      return digits.length >= 10 && digits.length <= 15 ? '+$digits' : null;
    }
    if (digits.startsWith('267') && digits.length == 11) return '+$digits';
    if (digits.length == 8) return '+267$digits';
    return null;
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
