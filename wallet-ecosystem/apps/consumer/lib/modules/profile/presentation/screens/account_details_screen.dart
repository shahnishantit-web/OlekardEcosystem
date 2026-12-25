import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../../core/api/feature_read_cache.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/error_view.dart';
import '../../../../shared/widgets/loading_shimmer.dart';
import '../profile_providers.dart';

class AccountDetailsScreen extends ConsumerWidget {
  const AccountDetailsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final profileAsync = ref.watch(profileProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Account details')),
      body: profileAsync.when(
        loading: () => const Padding(
          padding: EdgeInsets.all(AppSpacing.md),
          child: ShimmerList(itemCount: 5),
        ),
        error: (_, __) => ErrorView(
          message: 'We could not load your account details.',
          onRetry: () {
            FeatureReadCache.instance.invalidateTag('profile');
            ref.invalidate(profileProvider);
          },
        ),
        data: (profile) => RefreshIndicator(
          onRefresh: () {
            FeatureReadCache.instance.invalidateTag('profile');
            return ref.refresh(profileProvider.future);
          },
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    children: [
                      CircleAvatar(
                        radius: 38,
                        backgroundColor:
                            AppColors.primaryLight,
                        backgroundImage: profile.avatarUrl == null
                            ? null
                            : NetworkImage(profile.avatarUrl!),
                        child: profile.avatarUrl == null
                            ? Text(
                                profile.fullName.trim().isEmpty
                                    ? '?'
                                    : profile.fullName
                                        .trim()
                                        .substring(0, 1)
                                        .toUpperCase(),
                                style: AppTypography.headline.copyWith(
                                    color:
                                        AppColors.primary),
                              )
                            : null,
                      ),
                      const SizedBox(height: 12),
                      Text(
                        profile.fullName.trim().isEmpty
                            ? 'OleKard customer'
                            : profile.fullName,
                        textAlign: TextAlign.center,
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                      const SizedBox(height: 8),
                      _AccountStatusChip(status: profile.kycStatus),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 20),
              Text('Personal information',
                  style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 8),
              Card(
                child: Column(
                  children: [
                    _AccountDetailRow(
                        label: 'Full name', value: profile.fullName),
                    const Divider(height: 1, indent: 16, endIndent: 16),
                    _AccountDetailRow(
                      label: 'Phone number',
                      value: profile.phoneNumber?.isNotEmpty == true
                          ? profile.phoneNumber!
                          : 'Not provided',
                    ),
                    const Divider(height: 1, indent: 16, endIndent: 16),
                    _AccountDetailRow(
                      label: 'Email address',
                      value: profile.email.isNotEmpty
                          ? profile.email
                          : 'Not provided',
                    ),
                    const Divider(height: 1, indent: 16, endIndent: 16),
                    _AccountDetailRow(
                      label: 'Member since',
                      value: DateFormat.yMMMd()
                          .format(profile.createdAt.toLocal()),
                    ),
                    const Divider(height: 1, indent: 16, endIndent: 16),
                    _AccountDetailRow(
                      label: 'Verification status',
                      value: _statusLabel(profile.kycStatus),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 18),
              FilledButton.icon(
                onPressed: () => context.push('/profile/edit'),
                icon: const Icon(Icons.edit_outlined),
                label: const Text('Edit details'),
              ),
            ],
          ),
        ),
      ),
    );
  }

  String _statusLabel(String status) => switch (status.toLowerCase()) {
        'approved' || 'verified' => 'Verified',
        'pending' || 'submitted' || 'under_review' => 'Pending review',
        'rejected' => 'Action required',
        _ => 'Not verified',
      };
}

class _AccountDetailRow extends StatelessWidget {
  const _AccountDetailRow({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(
              flex: 5,
              child: Text(label,
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                      color: AppColors.textSecondary)),
            ),
            const SizedBox(width: 12),
            Expanded(
              flex: 7,
              child: Text(
                value.isEmpty ? 'Not provided' : value,
                textAlign: TextAlign.end,
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            ),
          ],
        ),
      );
}

class _AccountStatusChip extends StatelessWidget {
  const _AccountStatusChip({required this.status});
  final String status;

  @override
  Widget build(BuildContext context) {
    final normalized = status.toLowerCase();
    final verified = normalized == 'approved' || normalized == 'verified';
    final color = verified ? AppColors.success : AppColors.warning;
    final label = switch (normalized) {
      'approved' || 'verified' => 'Verified',
      'pending' || 'submitted' || 'under_review' => 'Pending review',
      'rejected' => 'Action required',
      _ => 'Not verified',
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: verified ? AppColors.successBg : AppColors.warningBg,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(verified ? Icons.verified_rounded : Icons.info_outline_rounded,
              size: 15, color: color),
          const SizedBox(width: 5),
          Text(
            label,
            style: Theme.of(context)
                .textTheme
                .labelSmall
                ?.copyWith(color: color, fontWeight: FontWeight.w600),
          ),
        ],
      ),
    );
  }
}
