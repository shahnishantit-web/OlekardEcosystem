import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../../core/api/feature_read_cache.dart';
import 'package:go_router/go_router.dart';
import '../profile_providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../modules/auth/presentation/auth_providers.dart';
import '../../../../shared/widgets/error_view.dart';
import '../../../../shared/widgets/loading_shimmer.dart';

class ProfileScreen extends ConsumerStatefulWidget {
  const ProfileScreen({super.key});

  @override
  ConsumerState<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends ConsumerState<ProfileScreen>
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
    if (state == AppLifecycleState.resumed) ref.invalidate(profileProvider);
  }

  @override
  Widget build(BuildContext context) {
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
            onRetry: () {
              FeatureReadCache.instance.invalidateTag('profile');
              ref.invalidate(profileProvider);
            }),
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
              TextButton(
                onPressed: () => ref.read(authProvider.notifier).logout(),
                child: const Text('Log Out',
                    style: TextStyle(color: AppColors.error)),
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
