import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../../core/api/feature_read_cache.dart';
import 'package:go_router/go_router.dart';
import '../profile_providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/error_view.dart';
import '../../../../shared/widgets/loading_shimmer.dart';
import '../../../../shared/widgets/consumer_back_button.dart';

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
      appBar: AppBar(
        leading: const ConsumerBackButton(fallbackLocation: '/home'),
        title: const Text('Profile'),
      ),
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
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Row(
                    children: [
                      CircleAvatar(
                        radius: 34,
                        backgroundColor:
                            AppColors.primaryLight,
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
                                style: AppTypography.title.copyWith(
                                    color:
                                        AppColors.primary),
                              )
                            : null,
                      ),
                      const SizedBox(width: 14),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              profile.fullName.trim().isEmpty
                                  ? 'OleKard customer'
                                  : profile.fullName,
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: Theme.of(context).textTheme.titleLarge,
                            ),
                            const SizedBox(height: 4),
                            Text(
                              profile.phoneNumber ?? profile.email,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: Theme.of(context).textTheme.bodySmall,
                            ),
                            const SizedBox(height: 8),
                            _KycStatusChip(status: profile.kycStatus),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 22),
              const _ProfileSectionTitle('Your account'),
              const SizedBox(height: 8),
              _ProfileMenuGroup(children: [
                _ProfileMenuTile(
                  icon: Icons.person_outline_rounded,
                  title: 'Account details',
                  subtitle: 'Personal information and verification',
                  onTap: () => context.push('/profile/details'),
                ),
                _ProfileMenuTile(
                  icon: Icons.confirmation_number_outlined,
                  title: 'My Event Tickets',
                  subtitle: 'Tickets and invitations',
                  onTap: () => context.push('/events/tickets'),
                ),
                _ProfileMenuTile(
                  icon: Icons.volunteer_activism_outlined,
                  title: 'My Contributions',
                  subtitle: 'Community support history',
                  accent: AppColors.funeralAccent,
                  onTap: () => context.push('/services/funeral/contributions'),
                ),
              ]),
              const SizedBox(height: 20),
              const _ProfileSectionTitle('Preferences and security'),
              const SizedBox(height: 8),
              _ProfileMenuGroup(children: [
                _ProfileMenuTile(
                  icon: Icons.notifications_none_rounded,
                  title: 'Notifications',
                  subtitle: 'View your messages and updates',
                  onTap: () => context.push('/home/notifications'),
                ),
                _ProfileMenuTile(
                  icon: Icons.shield_outlined,
                  title: 'Security & PIN',
                  subtitle: 'PIN, devices and account security',
                  onTap: () => context.push('/security'),
                ),
                _ProfileMenuTile(
                  icon: Icons.event_note_outlined,
                  title: 'Event team workspace',
                  subtitle: 'Manage events with your assigned role',
                  onTap: () => context.push('/events/operations/login'),
                ),
              ]),
              const SizedBox(height: 20),
              const _ProfileSectionTitle('Help'),
              const SizedBox(height: 8),
              _ProfileMenuGroup(children: [
                _ProfileMenuTile(
                  icon: Icons.support_agent_outlined,
                  title: 'Help and support',
                  subtitle: 'Get assistance with your account',
                  onTap: () => context.push('/support'),
                ),
              ]),
              const SizedBox(height: 20),
              OutlinedButton.icon(
                onPressed: () => context.push('/profile/sign-out'),
                icon: const Icon(Icons.logout_rounded, color: AppColors.error),
                label: const Text('Sign out',
                    style: TextStyle(color: AppColors.error)),
                style: OutlinedButton.styleFrom(
                  minimumSize: const Size.fromHeight(52),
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

class _ProfileSectionTitle extends StatelessWidget {
  const _ProfileSectionTitle(this.title);
  final String title;

  @override
  Widget build(BuildContext context) => Text(
        title,
        style: Theme.of(context).textTheme.titleMedium,
      );
}

class _ProfileMenuGroup extends StatelessWidget {
  const _ProfileMenuGroup({required this.children});
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Card(
        clipBehavior: Clip.antiAlias,
        child: Column(
          children: [
            for (var index = 0; index < children.length; index++) ...[
              children[index],
              if (index != children.length - 1)
                const Divider(height: 1, indent: 58),
            ],
          ],
        ),
      );
}

class _ProfileMenuTile extends StatelessWidget {
  const _ProfileMenuTile({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.onTap,
    this.accent = AppColors.primary,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final VoidCallback onTap;
  final Color accent;

  @override
  Widget build(BuildContext context) => ListTile(
        minTileHeight: 68,
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 3),
        leading: Container(
          width: 40,
          height: 40,
          decoration: BoxDecoration(
            color: accent.withValues(alpha: .10),
            borderRadius: BorderRadius.circular(12),
          ),
          child: Icon(icon, color: accent, size: 21),
        ),
        title: Text(title),
        subtitle: Text(subtitle, maxLines: 1, overflow: TextOverflow.ellipsis),
        trailing: const Icon(Icons.chevron_right_rounded),
        onTap: onTap,
      );
}

class _KycStatusChip extends StatelessWidget {
  const _KycStatusChip({required this.status});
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
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        color: (verified ? AppColors.successBg : AppColors.warningBg),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(verified ? Icons.verified_rounded : Icons.info_outline_rounded,
              size: 14, color: color),
          const SizedBox(width: 4),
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
