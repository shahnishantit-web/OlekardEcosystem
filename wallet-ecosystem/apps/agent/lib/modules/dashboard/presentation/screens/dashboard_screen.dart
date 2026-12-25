import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:wallet_agent/core/theme/design_tokens.dart';
import 'package:wallet_agent/core/api/feature_read_cache.dart';
import 'package:wallet_agent/shared/widgets/loading_shimmer.dart';
import 'package:wallet_agent/shared/widgets/offline_banner.dart';
import 'package:wallet_agent/modules/notifications/presentation/notification_providers.dart';
import 'package:wallet_agent/modules/dashboard/presentation/dashboard_providers.dart';
import 'package:wallet_agent/modules/dashboard/presentation/widgets/agent_dashboard_header.dart';
import 'package:wallet_agent/modules/dashboard/presentation/widgets/float_status_card.dart';

class DashboardScreen extends ConsumerStatefulWidget {
  const DashboardScreen({super.key});

  @override
  ConsumerState<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends ConsumerState<DashboardScreen>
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
    if (state == AppLifecycleState.resumed) ref.invalidate(dashboardProvider);
  }

  Future<void> _refreshDashboard(WidgetRef ref) async {
    FeatureReadCache.instance.invalidateTag('agent-dashboard');
    ref.invalidate(dashboardProvider);
  }

  @override
  Widget build(BuildContext context) {
    final dashboardAsync = ref.watch(dashboardProvider);
    final unreadCount = ref.watch(unreadCountProvider);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Dashboard'),
        actions: [
          IconButton(
            icon: const Icon(Icons.qr_code_scanner),
            onPressed: () => context.push('/events/gate-scan'),
            tooltip: 'Open Event Gate scanner',
          ),
          Semantics(
            label: 'Notifications',
            child: IconButton(
              icon: Badge(
                label: unreadCount.maybeWhen(
                  data: (count) => count > 0 ? Text('$count') : null,
                  orElse: () => null,
                ),
                isLabelVisible: unreadCount.maybeWhen(
                  data: (count) => count > 0,
                  orElse: () => false,
                ),
                child: const Icon(Icons.notifications_outlined),
              ),
              onPressed: () => context.push('/notifications'),
              tooltip: 'Notifications',
            ),
          ),
        ],
      ),
      body: Column(
        children: [
          const OfflineBanner(),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => _refreshDashboard(ref),
              child: dashboardAsync.when(
                loading: () => const ShimmerList(itemCount: 4),
                error: (e, _) => ListView(
                  padding: const EdgeInsets.all(AppSpacing.md),
                  children: [
                    Text(
                      'Failed to load dashboard',
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                    Align(
                      alignment: Alignment.centerLeft,
                      child: TextButton.icon(
                        onPressed: () => _refreshDashboard(ref),
                        icon: const Icon(Icons.refresh),
                        label: const Text('Try Again'),
                      ),
                    ),
                    // Actions remain available when dashboard metrics cannot
                    // load; each destination still enforces its own API scope.
                    const _ShortcutGrid(),
                  ],
                ),
                data: (_) => ListView(
                  padding: const EdgeInsets.all(AppSpacing.md),
                  children: [
                    const AgentDashboardHeader(),
                    const SizedBox(height: AppSpacing.md),
                    const FloatStatusCard(),
                    const SizedBox(height: AppSpacing.sm),
                    // Quick-action row (T060b)
                    Row(
                      children: [
                        Expanded(
                          child: _QuickActionTile(
                            icon: Icons.add_card_outlined,
                            label: 'Top Up Float',
                            onTap: () => context.go('/float/top-up'),
                          ),
                        ),
                        const SizedBox(width: AppSpacing.sm),
                        Expanded(
                          child: _QuickActionTile(
                            icon: Icons.payments_outlined,
                            label: 'My Commissions',
                            onTap: () => context.go('/commissions'),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: AppSpacing.md),
                    const _ShortcutGrid(),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _ShortcutGrid extends StatelessWidget {
  const _ShortcutGrid();

  @override
  Widget build(BuildContext context) {
    final columns = MediaQuery.sizeOf(context).width >= 600 ? 3 : 2;
    return GridView.count(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      crossAxisCount: columns,
      mainAxisSpacing: AppSpacing.md,
      crossAxisSpacing: AppSpacing.md,
      childAspectRatio: columns == 3 ? 1.25 : 1.5,
      children: [
        _ShortcutTile(
          icon: Icons.qr_code_scanner,
          label: 'Event Gate',
          route: '/events/gate-scan',
          color: AppColors.primaryLight,
          enabled: true,
        ),
        const _ShortcutTile(
          icon: Icons.add_card_outlined,
          label: 'Cash In',
          route: '/cash-in/search',
          color: AppColors.primaryLight,
          enabled: true,
        ),
        const _ShortcutTile(
          icon: Icons.payments_outlined,
          label: 'Cash Out',
          route: '/cash-out/scan',
          color: AppColors.primaryLight,
          enabled: true,
        ),
        const _ShortcutTile(
          icon: Icons.person_add_alt_1_outlined,
          label: 'Register Customer',
          route: '/onboarding/register',
          color: AppColors.primaryLight,
          enabled: true,
        ),
        const _ShortcutTile(
          icon: Icons.receipt_long_outlined,
          label: 'Transactions',
          route: '/transactions',
          color: AppColors.primaryLight,
          enabled: true,
        ),
      ],
    );
  }
}

class _QuickActionTile extends StatelessWidget {
  final IconData icon;
  final String label;
  final VoidCallback onTap;

  const _QuickActionTile({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: label,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppSpacing.borderRadius),
        child: Container(
          constraints: const BoxConstraints(minHeight: 48),
          padding: const EdgeInsets.symmetric(
            horizontal: AppSpacing.md,
            vertical: AppSpacing.sm,
          ),
          decoration: BoxDecoration(
            color: AppColors.primary.withValues(alpha: 0.1),
            borderRadius: BorderRadius.circular(AppSpacing.borderRadius),
          ),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(icon,
                  color: AppColors.primary, size: 20),
              const SizedBox(width: AppSpacing.xs),
              Flexible(
                child: Text(
                  label,
                  style: AppTypography.labelLarge.copyWith(
                    color: AppColors.onSurface,
                  ),
                  textAlign: TextAlign.center,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ShortcutTile extends StatelessWidget {
  final IconData icon;
  final String label;
  final String route;
  final Color color;
  final bool enabled;

  const _ShortcutTile({
    required this.icon,
    required this.label,
    required this.route,
    required this.color,
    required this.enabled,
  });

  @override
  Widget build(BuildContext context) {
    return Opacity(
      opacity: enabled ? 1.0 : 0.4,
      child: Card(
        child: InkWell(
          onTap: enabled ? () => context.push(route) : null,
          borderRadius: BorderRadius.circular(AppSpacing.borderRadius),
          child: Semantics(
            label: label,
            enabled: enabled,
            button: true,
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  DecoratedBox(
                    decoration: BoxDecoration(
                      color: enabled
                          ? color.withValues(alpha: 0.14)
                          : AppColors.disabled.withValues(alpha: 0.14),
                      borderRadius:
                          BorderRadius.circular(AppSpacing.borderRadiusSm),
                    ),
                    child: Padding(
                      padding: const EdgeInsets.all(AppSpacing.sm),
                      child: Icon(
                        icon,
                        color: enabled ? color : AppColors.disabled,
                        size: 24,
                      ),
                    ),
                  ),
                  const SizedBox(height: AppSpacing.sm),
                  Text(
                    label,
                    style: AppTypography.labelLarge.copyWith(
                      color: enabled
                          ? AppColors.onSurface
                          : AppColors.disabled,
                    ),
                    textAlign: TextAlign.center,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
