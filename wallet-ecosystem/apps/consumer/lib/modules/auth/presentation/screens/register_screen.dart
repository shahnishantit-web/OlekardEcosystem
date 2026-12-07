import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../auth_providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/primary_button.dart';

class RegisterScreen extends ConsumerStatefulWidget {
  const RegisterScreen({super.key});

  @override
  ConsumerState<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends ConsumerState<RegisterScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _phoneController;

  @override
  void initState() {
    super.initState();
    final saved = ref.read(authProvider).registrationPhone;
    _phoneController = TextEditingController(
      text: saved?.isNotEmpty == true ? saved : '+267',
    );
  }

  @override
  void dispose() {
    _phoneController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authProvider);
    final isLoading = auth.status == AuthStateEnum.registering;

    ref.listen(authProvider, (_, next) {
      if (next.status == AuthStateEnum.otpPending) {
        context.push('/register/otp');
      } else if (next.error != null) {
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(SnackBar(content: Text(next.error!)));
      }
    });

    return Scaffold(
      appBar: AppBar(title: const Text('Get started')),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 480),
            child: SingleChildScrollView(
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              padding: const EdgeInsets.all(AppSpacing.lg),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const SizedBox(height: AppSpacing.xl),
                    const Icon(Icons.phone_iphone_rounded,
                        size: 48, color: AppColors.primary),
                    const SizedBox(height: AppSpacing.lg),
                    Text('Your mobile number',
                        style: Theme.of(context).textTheme.headlineMedium,
                        textAlign: TextAlign.center),
                    const SizedBox(height: AppSpacing.sm),
                    Text(
                      'We’ll verify this number before creating or resuming your OleKard account.',
                      style: Theme.of(context)
                          .textTheme
                          .bodyMedium
                          ?.copyWith(color: AppColors.textSecondary),
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: AppSpacing.xl),
                    TextFormField(
                      controller: _phoneController,
                      keyboardType:
                          kIsWeb ? TextInputType.text : TextInputType.phone,
                      textInputAction: TextInputAction.done,
                      autofillHints: const [AutofillHints.telephoneNumber],
                      inputFormatters: [
                        FilteringTextInputFormatter.allow(
                            RegExp(r'[0-9+ ()-]')),
                      ],
                      onFieldSubmitted: (_) => _submit(),
                      decoration: const InputDecoration(
                        labelText: 'Mobile number',
                        hintText: '+267 71 000 000',
                        prefixIcon: Icon(Icons.phone_iphone_rounded),
                        helperText:
                            'Botswana is preselected. Include a country code for other countries.',
                      ),
                      validator: (value) {
                        final phone =
                            (value ?? '').replaceAll(RegExp(r'[\s()-]'), '');
                        if (phone.isEmpty || phone == '+267') {
                          return 'Enter your mobile number';
                        }
                        final digits = phone.replaceAll('+', '');
                        if (RegExp(r'^\d{8}$').hasMatch(digits)) return null;
                        if (RegExp(r'^267\d{8}$').hasMatch(digits)) return null;
                        if (phone.startsWith('+') &&
                            RegExp(r'^\+[1-9]\d{7,14}$').hasMatch(phone))
                          return null;
                        return 'Enter a valid number with a country calling code';
                      },
                    ),
                    if (auth.error != null) ...[
                      const SizedBox(height: AppSpacing.md),
                      Text(auth.error!,
                          style: const TextStyle(color: AppColors.error),
                          textAlign: TextAlign.center),
                    ],
                    const SizedBox(height: AppSpacing.xl),
                    PrimaryButton(
                      label: 'Get started',
                      isLoading: isLoading,
                      onPressed: isLoading ? null : _submit,
                    ),
                    const SizedBox(height: AppSpacing.md),
                    TextButton(
                      onPressed: isLoading ? null : () => context.go('/login'),
                      child: const Text('Already have an account? Sign in'),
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

  void _submit() {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    ref.read(authProvider.notifier).initiateRegistration(
          phone: _phoneController.text.trim(),
        );
  }
}
