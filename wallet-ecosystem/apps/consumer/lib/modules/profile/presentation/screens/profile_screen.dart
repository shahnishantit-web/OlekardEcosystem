import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../profile_providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../modules/auth/presentation/auth_providers.dart';
import '../../../../shared/widgets/error_view.dart';
import '../../../../shared/widgets/loading_shimmer.dart';

class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final profileAsync = ref.watch(profileProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Profile')),
      body: profileAsync.when(
        loading: () => const Padding(
          padding: EdgeInsets.all(AppSpacing.lg),
          child: ShimmerList(itemCount: 5),
        ),
        error: (e, _) => ErrorView(
            message: e.toString(),
            onRetry: () => ref.invalidate(profileProvider)),
        data: (profile) => SingleChildScrollView(
          padding: const EdgeInsets.all(AppSpacing.lg),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Center(
                child: CircleAvatar(
                  radius: 48,
                  backgroundImage: profile.avatarUrl != null
                      ? NetworkImage(profile.avatarUrl!)
                      : null,
                  child: profile.avatarUrl == null
                      ? Text(
                          profile.fullName.trim().isEmpty
                              ? '?'
                              : profile.fullName
                                  .trim()
                                  .substring(0, 1)
                                  .toUpperCase(),
                          style: const TextStyle(fontSize: 32),
                        )
                      : null,
                ),
              ),
              const SizedBox(height: AppSpacing.md),
              Center(
                child: Text(profile.fullName, style: AppTypography.headline),
              ),
              Center(
                child: Text(
                    profile.email.isEmpty ? 'Email not set' : profile.email,
                    style: AppTypography.caption),
              ),
              const SizedBox(height: AppSpacing.lg),
              _InfoRow('Phone', profile.phoneNumber ?? '—'),
              _InfoRow('KYC Status', profile.kycStatus.toUpperCase()),
              _InfoRow(
                'Member since',
                profile.createdAt.toLocal().toString().substring(0, 10),
              ),
              const SizedBox(height: AppSpacing.lg),
              Card(
                child: ListTile(
                  contentPadding:
                      const EdgeInsets.symmetric(horizontal: 16, vertical: 5),
                  leading: Container(
                    width: 44,
                    height: 44,
                    decoration: BoxDecoration(
                      color: AppColors.primaryLight,
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: const Icon(Icons.confirmation_number_outlined,
                        color: AppColors.primary),
                  ),
                  title: const Text('My Event Tickets'),
                  subtitle: const Text('View your event passes'),
                  trailing: const Icon(Icons.chevron_right_rounded),
                  onTap: () => context.push('/events/tickets'),
                ),
              ),
              const SizedBox(height: AppSpacing.sm),
              Card(
                child: ListTile(
                  contentPadding:
                      const EdgeInsets.symmetric(horizontal: 16, vertical: 5),
                  leading: Container(
                    width: 44,
                    height: 44,
                    decoration: BoxDecoration(
                      color: AppColors.funeralAccent.withValues(alpha: .10),
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: const Icon(Icons.volunteer_activism_outlined,
                        color: AppColors.funeralAccent),
                  ),
                  title: const Text('My Contributions'),
                  subtitle: const Text('Community support history'),
                  trailing: const Icon(Icons.chevron_right_rounded),
                  onTap: () => context.push('/services/funeral/contributions'),
                ),
              ),
              const SizedBox(height: AppSpacing.lg),
              OutlinedButton(
                onPressed: () => context.push('/profile/edit'),
                child: const Text('Edit Profile'),
              ),
              const SizedBox(height: AppSpacing.md),
              OutlinedButton(
                onPressed: () => context.push('/security'),
                child: const Text('Security Settings'),
              ),
              const SizedBox(height: AppSpacing.md),
              OutlinedButton.icon(
                onPressed: () => context.push('/events/operations/login'),
                icon: const Icon(Icons.event_note_outlined),
                label: const Text('Event team workspace'),
              ),
              const SizedBox(height: AppSpacing.md),
              OutlinedButton.icon(
                onPressed: () => _confirmSignOut(context, ref),
                icon: const Icon(Icons.logout_rounded, color: AppColors.error),
                label: const Text('Sign out',
                    style: TextStyle(color: AppColors.error)),
                style: OutlinedButton.styleFrom(
                  side: const BorderSide(color: AppColors.error),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _InfoRow extends StatelessWidget {
  final String label;
  final String value;
  const _InfoRow(this.label, this.value);

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
        child:
            Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
          Text(label, style: AppTypography.label),
          Text(value, style: AppTypography.body),
        ]),
      );
}

Future<void> _confirmSignOut(BuildContext context, WidgetRef ref) async {
  final confirmed = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      icon: const Icon(Icons.logout_rounded, color: AppColors.error),
      title: const Text('Sign out?'),
      content: const Text(
          'You will need your phone number and PIN to sign in again.'),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(false),
          child: const Text('Cancel'),
        ),
        FilledButton(
          style: FilledButton.styleFrom(backgroundColor: AppColors.error),
          onPressed: () => Navigator.of(context).pop(true),
          child: const Text('Sign out'),
        ),
      ],
    ),
  );
  if (confirmed == true) await ref.read(authProvider.notifier).logout();
}
