import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import 'package:wallet_agent/core/theme/design_tokens.dart';
import 'package:wallet_agent/modules/customer_onboarding/domain/entities/customer_profile.dart';

class CustomerRegistrationResultScreen extends StatelessWidget {
  final RegistrationResult result;

  const CustomerRegistrationResultScreen({super.key, required this.result});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Customer Onboarding Started')),
      body: SafeArea(
        child: Column(
          children: [
            Expanded(
              child: ListView(
                padding: const EdgeInsets.fromLTRB(
                  AppSpacing.lg,
                  AppSpacing.lg,
                  AppSpacing.lg,
                  AppSpacing.md,
                ),
                children: [
                  const Icon(
                    Icons.check_circle_outline,
                    size: 72,
                    color: AppColors.success,
                    semanticLabel: 'Customer record created',
                  ),
                  const SizedBox(height: AppSpacing.md),
                  Text(
                    'Customer record created',
                    textAlign: TextAlign.center,
                    style: AppTypography.headlineMedium,
                  ),
                  const SizedBox(height: AppSpacing.lg),
                  _ReferenceCard(reference: result.customerId),
                  const SizedBox(height: AppSpacing.md),
                  if (result.temporaryPin != null) ...[
                    _TemporaryPinCard(pin: result.temporaryPin!),
                    const SizedBox(height: AppSpacing.md),
                  ] else if (result.status == 'pending_kyc') ...[
                    Card(
                      color: AppColors.surfaceVariant,
                      child: const Padding(
                        padding: EdgeInsets.all(AppSpacing.md),
                        child: Text(
                          'This registration was already completed. The temporary PIN is shown only once, so it cannot be displayed again here. Ask the customer to use PIN recovery if they no longer have it.',
                          style: AppTypography.bodySmall,
                        ),
                      ),
                    ),
                    const SizedBox(height: AppSpacing.md),
                  ],
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(AppSpacing.md),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          _InfoRow(
                              label: 'Customer', value: result.customerName),
                          _InfoRow(label: 'Phone', value: result.phone),
                          _InfoRow(label: 'Status', value: result.status),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: AppSpacing.md),
                  Card(
                    color: AppColors.surfaceVariant,
                    child: Padding(
                      padding: const EdgeInsets.all(AppSpacing.md),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text('Next steps', style: AppTypography.titleSmall),
                          const SizedBox(height: AppSpacing.xs),
                          Text(
                            result.temporaryPin == null
                                ? 'The temporary PIN is shown only once. The customer must sign in with it and replace it with a private PIN. The account remains pending KYC until verification and reviewer approval are complete.'
                                : 'Give this temporary PIN directly to the customer. They must sign in and replace it with a private PIN before using the app. The account remains pending KYC until verification and reviewer approval are complete.',
                            style: AppTypography.bodySmall,
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.lg,
                AppSpacing.sm,
                AppSpacing.lg,
                AppSpacing.md,
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  OutlinedButton(
                    onPressed: () =>
                        context.push('/customers/${result.customerId}/status'),
                    child: const Text('View onboarding status'),
                  ),
                  const SizedBox(height: AppSpacing.sm),
                  FilledButton(
                    onPressed: () => context.go('/'),
                    child: const Text('Done'),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _TemporaryPinCard extends StatelessWidget {
  final String pin;

  const _TemporaryPinCard({required this.pin});

  @override
  Widget build(BuildContext context) => Card(
        color: AppColors.warningLight,
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  const Icon(Icons.lock_clock_outlined,
                      color: AppColors.warning),
                  const SizedBox(width: AppSpacing.sm),
                  Expanded(
                    child: Text('Temporary customer PIN',
                        style: AppTypography.titleSmall),
                  ),
                ],
              ),
              const SizedBox(height: AppSpacing.sm),
              SelectableText(
                pin,
                textAlign: TextAlign.center,
                style: AppTypography.headlineMedium.copyWith(
                  letterSpacing: 8,
                  color: AppColors.onSurface,
                ),
              ),
              const SizedBox(height: AppSpacing.xs),
              const Text(
                'Share this once, directly with the customer. They will be required to change it after sign-in.',
                style: AppTypography.bodySmall,
              ),
            ],
          ),
        ),
      );
}

class _ReferenceCard extends StatelessWidget {
  final String reference;

  const _ReferenceCard({required this.reference});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.successLight,
        borderRadius: BorderRadius.circular(AppSpacing.borderRadius),
      ),
      child: Column(
        children: [
          Text(
            'Reference Number',
            style: AppTypography.bodySmall.copyWith(
              color: AppColors.onSurfaceVariant,
            ),
          ),
          const SizedBox(height: AppSpacing.xs),
          SelectableText(
            reference,
            textAlign: TextAlign.center,
            style: AppTypography.titleSmall.copyWith(
              color: AppColors.success,
              letterSpacing: 0.3,
            ),
          ),
        ],
      ),
    );
  }
}

class _InfoRow extends StatelessWidget {
  final String label;
  final String value;

  const _InfoRow({required this.label, required this.value});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 82,
            child: Text(
              label,
              style: AppTypography.bodyMedium.copyWith(
                color: AppColors.onSurfaceVariant,
              ),
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(child: Text(value, style: AppTypography.bodyMedium)),
        ],
      ),
    );
  }
}
