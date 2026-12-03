import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/primary_button.dart';
import '../auth_providers.dart';

/// Finalizes the registration started on RegisterScreen. The name fields are
/// intentionally omitted here because they were already collected and saved
/// when registration was initiated.
class ProfileSetupScreen extends ConsumerWidget {
  const ProfileSetupScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authProvider);
    final isSubmitting = auth.status == AuthStateEnum.authenticating ||
        auth.status == AuthStateEnum.registering;
    final registrationExpired = auth.errorCode == 'IDENTITY_018';
    final accountAlreadyExists = auth.errorCode == 'IDENTITY_007';

    ref.listen(authProvider, (previous, next) {
      if (next.status == AuthStateEnum.otpPending) {
        context.go('/register/otp');
      } else if (next.isAuthenticated) {
        context.go('/home');
      }
    });

    return Scaffold(
      appBar: AppBar(
        title: const Text('Complete registration'),
        leading: IconButton(
          tooltip: 'Back to sign in',
          icon: const Icon(Icons.arrow_back),
          onPressed: () => context.go('/login'),
        ),
      ),
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.lg),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const SizedBox(height: AppSpacing.lg),
              const Icon(Icons.verified_user_outlined, size: 48),
              const SizedBox(height: AppSpacing.xl),
              Text(
                registrationExpired
                    ? 'Registration session expired'
                    : accountAlreadyExists
                        ? 'Account already set up'
                        : 'Your details are saved',
                style: AppTypography.headline,
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: AppSpacing.md),
              Text(
                registrationExpired
                    ? 'Request a new verification code to continue. Your name and phone details will be kept.'
                    : accountAlreadyExists
                        ? 'An account already exists for this phone number. Return to sign in to continue.'
                        : 'Complete setup to continue. You will set your private PIN next.',
                style: AppTypography.body,
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: AppSpacing.xl),
              if (auth.error != null) ...[
                Text(
                  registrationExpired
                      ? 'Your verification session expired. Request a new code to continue.'
                      : accountAlreadyExists
                          ? 'This phone number is already registered. Sign in instead.'
                          : auth.error!,
                  style: const TextStyle(color: AppColors.error),
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: AppSpacing.md),
              ],
              PrimaryButton(
                label: isSubmitting
                    ? 'Setting up account…'
                    : accountAlreadyExists
                        ? 'Go to sign in'
                        : registrationExpired
                            ? 'Request a new verification code'
                            : 'Continue',
                onPressed: isSubmitting
                    ? null
                    : accountAlreadyExists
                        ? () => context.go('/login')
                        : registrationExpired
                            ? () => ref
                                .read(authProvider.notifier)
                                .restartRegistrationVerification()
                            : () => ref
                                .read(authProvider.notifier)
                                .completeRegistration(),
              ),
              const SizedBox(height: AppSpacing.sm),
              TextButton(
                onPressed: isSubmitting ? null : () => context.go('/login'),
                child: const Text('Back to sign in'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
