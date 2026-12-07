import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'package:wallet_agent/core/theme/design_tokens.dart';
import 'package:wallet_agent/core/api/feature_read_cache.dart';
import 'package:wallet_agent/shared/widgets/error_view.dart';
import 'package:wallet_agent/shared/widgets/loading_shimmer.dart';
import 'package:wallet_agent/shared/widgets/offline_banner.dart';
import 'package:wallet_agent/shared/widgets/primary_button.dart';
import 'package:wallet_agent/modules/customer_onboarding/domain/repositories/customer_onboarding_repository.dart';
import 'package:wallet_agent/modules/customer_onboarding/presentation/customer_onboarding_providers.dart';

final _customerStatusProvider =
    FutureProvider.autoDispose.family<CustomerStatus, String>((ref, id) {
  ref.listen(featureReadCacheRevalidatedProvider, (_, update) {
    if (update.asData?.value == 'agent-onboarding') ref.invalidateSelf();
  });
  return ref.read(customerOnboardingRepositoryProvider).getCustomerStatus(id);
});

class CustomerStatusScreen extends ConsumerStatefulWidget {
  final String customerId;

  const CustomerStatusScreen({super.key, required this.customerId});

  @override
  ConsumerState<CustomerStatusScreen> createState() =>
      _CustomerStatusScreenState();
}

class _CustomerStatusScreenState extends ConsumerState<CustomerStatusScreen>
    with WidgetsBindingObserver {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      ref.invalidate(_customerStatusProvider(widget.customerId));
    }
  }

  @override
  Widget build(BuildContext context) {
    final statusAsync = ref.watch(_customerStatusProvider(widget.customerId));

    return Scaffold(
      appBar: AppBar(title: const Text('Customer Status')),
      body: Column(
        children: [
          const OfflineBanner(),
          Expanded(
            child: statusAsync.when(
              loading: () => const ShimmerList(itemCount: 4),
              error: (e, _) => ErrorView(
                message: 'Failed to load customer status.',
                onRetry: () {
                  FeatureReadCache.instance.invalidateTag('agent-onboarding');
                  ref.invalidate(_customerStatusProvider(widget.customerId));
                },
              ),
              data: (status) => _StatusBody(
                status: status,
                onInitiateKyc: () =>
                    context.push('/customers/${status.customerId}/kyc', extra: {
                  'customer_name': status.customerName,
                }),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _StatusBody extends StatelessWidget {
  final CustomerStatus status;
  final VoidCallback onInitiateKyc;

  const _StatusBody({required this.status, required this.onInitiateKyc});

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(AppSpacing.md),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Semantics(
                  label: 'Customer: ${status.customerName}',
                  child: Text(status.customerName,
                      style: AppTypography.titleLarge),
                ),
                const SizedBox(height: AppSpacing.xs),
                Text(status.phoneNumber,
                    style: AppTypography.bodyMedium
                        .copyWith(color: AppColors.onSurfaceVariant)),
                const SizedBox(height: AppSpacing.md),
                _InfoRow(label: 'Account Status', value: status.accountStatus),
                const Divider(height: AppSpacing.lg),
                _InfoRow(label: 'KYC Status', value: status.kycStatus),
              ],
            ),
          ),
        ),
        const SizedBox(height: AppSpacing.md),
        if (!status.isKycVerified) ...[
          Card(
            color: status.isKycPending
                ? AppColors.warningLight
                : AppColors.errorLight,
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    status.isKycPending
                        ? (status.kycStatus == 'under_review'
                            ? 'KYC Under Review'
                            : 'KYC In Progress')
                        : status.needsCustomerAction
                            ? (status.kycStatus == 'needs_info'
                                ? 'More Information Required'
                                : 'KYC Needs Attention')
                            : 'KYC Not Started',
                    style: AppTypography.titleSmall.copyWith(
                      color: status.isKycPending
                          ? AppColors.warning
                          : AppColors.error,
                    ),
                  ),
                  const SizedBox(height: AppSpacing.xs),
                  Text(
                    status.isKycPending
                        ? 'The customer should complete or track identity verification in the OleKard Customer app.'
                        : status.needsCustomerAction
                            ? 'The customer must review the KYC feedback and update their information or documents in the Customer app.'
                            : 'The customer must verify their phone, set a PIN, and submit KYC in the Customer app. Account activation follows reviewer approval.',
                    style: AppTypography.bodySmall,
                  ),
                  if (status.kycStatus == 'not_started') ...[
                    const SizedBox(height: AppSpacing.md),
                    PrimaryButton(
                      label: 'Record KYC Follow-up',
                      onPressed: onInitiateKyc,
                      icon: Icons.camera_alt_outlined,
                    ),
                  ],
                ],
              ),
            ),
          ),
        ],
      ],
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
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label,
              style: AppTypography.bodyMedium
                  .copyWith(color: AppColors.onSurfaceVariant)),
          Text(value.replaceAll('_', ' ').toUpperCase(),
              style: AppTypography.labelMedium),
        ],
      ),
    );
  }
}
