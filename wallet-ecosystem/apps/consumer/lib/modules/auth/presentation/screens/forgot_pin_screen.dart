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
      body: Padding(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const SizedBox(height: AppSpacing.xl),
              const Text(
                'Enter your registered phone number to receive an OTP',
                style: AppTypography.body,
              ),
              const SizedBox(height: AppSpacing.xl),
              TextFormField(
                controller: _phoneController,
                keyboardType: TextInputType.phone,
                decoration: const InputDecoration(
                  labelText: 'Phone Number',
                  hintText: '+267 71 000 000',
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
                Text(_error!, style: const TextStyle(color: AppColors.error)),
              ],
              const SizedBox(height: AppSpacing.xl),
              PrimaryButton(
                label: 'Send OTP',
                isLoading: _isLoading,
                onPressed: _isLoading ? null : _submit,
              ),
            ],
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
