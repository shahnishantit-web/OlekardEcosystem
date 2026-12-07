import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/primary_button.dart';
import '../auth_providers.dart';

class ProfileSetupScreen extends ConsumerStatefulWidget {
  const ProfileSetupScreen({super.key});

  @override
  ConsumerState<ProfileSetupScreen> createState() => _ProfileSetupScreenState();
}

class _ProfileSetupScreenState extends ConsumerState<ProfileSetupScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _firstName;
  late final TextEditingController _lastName;
  final _pin = TextEditingController();
  final _confirmPin = TextEditingController();
  bool _termsAccepted = false;

  @override
  void initState() {
    super.initState();
    final auth = ref.read(authProvider);
    _firstName = TextEditingController(text: auth.registrationFirstName ?? '');
    _lastName = TextEditingController(text: auth.registrationLastName ?? '');
  }

  @override
  void dispose() {
    _firstName.dispose();
    _lastName.dispose();
    _pin.clear();
    _confirmPin.clear();
    _pin.dispose();
    _confirmPin.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authProvider);
    final isSubmitting = auth.status == AuthStateEnum.authenticating;
    final legacyAgentFlow = auth.registrationLegacyActivation;

    ref.listen(authProvider, (previous, next) {
      if (next.status == AuthStateEnum.otpPending) {
        context.go('/register/otp');
      } else if (next.isAuthenticated) {
        context.go('/home');
      }
    });

    return Scaffold(
      appBar: AppBar(
        title: Text(legacyAgentFlow ? 'Customer activation' : 'Finish setup'),
        leading: IconButton(
          tooltip: 'Back to mobile number',
          icon: const Icon(Icons.arrow_back),
          onPressed: () {
            ref.read(authProvider.notifier).returnToRegistrationPhone();
            context.go('/register');
          },
        ),
      ),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 480),
            child: SingleChildScrollView(
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              padding: const EdgeInsets.all(AppSpacing.lg),
              child: legacyAgentFlow
                  ? _legacyActivation(context, auth, isSubmitting)
                  : _setupForm(context, auth, isSubmitting),
            ),
          ),
        ),
      ),
    );
  }

  Widget _setupForm(BuildContext context, AuthState auth, bool isSubmitting) {
    final tokenExpired = auth.errorCode == 'IDENTITY_018';
    return Form(
      key: _formKey,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const SizedBox(height: AppSpacing.md),
          const Icon(Icons.verified_user_outlined,
              size: 46, color: AppColors.primary),
          const SizedBox(height: AppSpacing.md),
          Text('Finish setting up your account',
              style: Theme.of(context).textTheme.headlineSmall,
              textAlign: TextAlign.center),
          const SizedBox(height: AppSpacing.sm),
          Text(
              'Review your name and create the private PIN you’ll use to sign in.',
              style: Theme.of(context)
                  .textTheme
                  .bodyMedium
                  ?.copyWith(color: AppColors.textSecondary),
              textAlign: TextAlign.center),
          const SizedBox(height: AppSpacing.lg),
          TextFormField(
            controller: _firstName,
            textCapitalization: TextCapitalization.words,
            textInputAction: TextInputAction.next,
            autofillHints: const [AutofillHints.givenName],
            onChanged: (value) => ref
                .read(authProvider.notifier)
                .updateRegistrationName(
                    firstName: value, lastName: _lastName.text),
            decoration: const InputDecoration(
                labelText: 'First name',
                prefixIcon: Icon(Icons.person_outline)),
            validator: (value) => value == null || value.trim().isEmpty
                ? 'Enter your first name'
                : null,
          ),
          const SizedBox(height: AppSpacing.md),
          TextFormField(
            controller: _lastName,
            textCapitalization: TextCapitalization.words,
            textInputAction: TextInputAction.next,
            autofillHints: const [AutofillHints.familyName],
            onChanged: (value) => ref
                .read(authProvider.notifier)
                .updateRegistrationName(
                    firstName: _firstName.text, lastName: value),
            decoration: const InputDecoration(
                labelText: 'Last name', prefixIcon: Icon(Icons.person_outline)),
            validator: (value) => value == null || value.trim().isEmpty
                ? 'Enter your last name'
                : null,
          ),
          const SizedBox(height: AppSpacing.md),
          TextFormField(
            controller: _pin,
            keyboardType: TextInputType.number,
            textInputAction: TextInputAction.next,
            obscureText: true,
            maxLength: 6,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: const InputDecoration(
                labelText: 'Create 6-digit PIN',
                helperText: 'Avoid repeated or sequential numbers.',
                counterText: '',
                prefixIcon: Icon(Icons.lock_outline)),
            validator: (value) => value == null || value.length != 6
                ? 'Enter a 6-digit PIN'
                : null,
          ),
          const SizedBox(height: AppSpacing.md),
          TextFormField(
            controller: _confirmPin,
            keyboardType: TextInputType.number,
            textInputAction: TextInputAction.done,
            obscureText: true,
            maxLength: 6,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: const InputDecoration(
                labelText: 'Confirm PIN',
                counterText: '',
                prefixIcon: Icon(Icons.lock_outline)),
            validator: (value) =>
                value != _pin.text ? 'PINs do not match' : null,
          ),
          const SizedBox(height: AppSpacing.sm),
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            controlAffinity: ListTileControlAffinity.leading,
            value: _termsAccepted,
            onChanged: isSubmitting
                ? null
                : (value) => setState(() => _termsAccepted = value ?? false),
            title: const Text(
                'I accept the applicable OleKard terms and privacy notice.'),
          ),
          if (auth.error != null) ...[
            const SizedBox(height: AppSpacing.sm),
            Text(auth.error!,
                style: const TextStyle(color: AppColors.error),
                textAlign: TextAlign.center),
          ],
          const SizedBox(height: AppSpacing.md),
          PrimaryButton(
            label: isSubmitting ? 'Creating account…' : 'Create account',
            isLoading: isSubmitting,
            onPressed: isSubmitting ? null : () => _submit(),
          ),
          if (tokenExpired) ...[
            const SizedBox(height: AppSpacing.sm),
            TextButton(
              onPressed: isSubmitting
                  ? null
                  : () => ref
                      .read(authProvider.notifier)
                      .restartRegistrationVerification(),
              child: const Text('Request a new verification code'),
            ),
          ],
          const SizedBox(height: AppSpacing.sm),
          TextButton(
            onPressed: isSubmitting ? null : () => context.go('/login'),
            child: const Text('Back to sign in'),
          ),
        ],
      ),
    );
  }

  Widget _legacyActivation(
          BuildContext context, AuthState auth, bool isSubmitting) =>
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const SizedBox(height: AppSpacing.md),
          const Icon(Icons.verified_user_outlined,
              size: 46, color: AppColors.primary),
          const SizedBox(height: AppSpacing.lg),
          Text('Your number is verified',
              style: Theme.of(context).textTheme.headlineSmall,
              textAlign: TextAlign.center),
          const SizedBox(height: AppSpacing.md),
          Text(
              'Continue with the existing Agent-assisted customer activation. Any required PIN change and KYC review remain in effect.',
              style: Theme.of(context).textTheme.bodyMedium,
              textAlign: TextAlign.center),
          if (auth.error != null) ...[
            const SizedBox(height: AppSpacing.md),
            Text(auth.error!,
                style: const TextStyle(color: AppColors.error),
                textAlign: TextAlign.center),
          ],
          const SizedBox(height: AppSpacing.xl),
          PrimaryButton(
            label: isSubmitting ? 'Continuing…' : 'Continue',
            isLoading: isSubmitting,
            onPressed: isSubmitting
                ? null
                : () => ref.read(authProvider.notifier).completeRegistration(),
          ),
        ],
      );

  void _submit() {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (!_termsAccepted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
          content: Text('Accept the terms and privacy notice to continue.')));
      return;
    }
    FocusScope.of(context).unfocus();
    ref.read(authProvider.notifier).completeRegistration(
          firstName: _firstName.text.trim(),
          lastName: _lastName.text.trim(),
          pin: _pin.text,
          pinConfirmation: _confirmPin.text,
          termsAccepted: _termsAccepted,
        );
  }
}
