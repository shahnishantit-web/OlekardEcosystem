import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../home_providers.dart';
import '../../../auth/presentation/auth_providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/error_view.dart';
import '../../../../shared/widgets/loading_shimmer.dart';
import '../../../../shared/widgets/transaction_list_tile.dart';
import '../../../events/presentation/widgets/event_image.dart';
import '../../../events/presentation/screens/customer_event_catalogue_screen.dart';
import '../widgets/wallet_summary_card.dart';

class HomeScreen extends ConsumerWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final summaryAsync = ref.watch(homeSummaryProvider);
    final customer = ref.watch(authProvider).customer;
    final firstName = customer?.firstName.trim() ?? '';
    final hour = DateTime.now().hour;
    final greeting = hour < 12
        ? 'Good morning'
        : hour < 17
            ? 'Good afternoon'
            : 'Good evening';
    return Scaffold(
      appBar: AppBar(
        title: Image.asset('assets/branding/olekard-logo.png',
            height: 34,
            width: 124,
            fit: BoxFit.contain,
            alignment: Alignment.centerLeft),
        actions: [
          IconButton(
              icon: Builder(builder: (context) {
                final unread =
                    summaryAsync.asData?.value.unreadNotificationCount ?? 0;
                return Badge(
                  isLabelVisible: unread > 0,
                  label: Text(unread > 99 ? '99+' : '$unread'),
                  child: const Icon(Icons.notifications_none_rounded),
                );
              }),
              onPressed: () => context.push('/home/notifications'),
              tooltip: 'Notifications'),
          const SizedBox(width: 4),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(homeSummaryProvider.future),
        child: summaryAsync.when(
          loading: () => const Padding(
              padding: EdgeInsets.all(AppSpacing.lg),
              child: ShimmerList(itemCount: 5)),
          error: (error, _) => ErrorView(
              message: error.toString(),
              onRetry: () => ref.invalidate(homeSummaryProvider)),
          data: (summary) => ListView(
            padding: const EdgeInsets.fromLTRB(20, 4, 20, 28),
            children: [
              Row(
                children: [
                  InkWell(
                    onTap: () => context.go('/profile'),
                    customBorder: const CircleBorder(),
                    child: CircleAvatar(
                      radius: 23,
                      backgroundColor:
                          AppColors.primaryLight,
                      child: Text(
                        firstName.isEmpty
                            ? 'O'
                            : firstName.substring(0, 1).toUpperCase(),
                        style:
                            Theme.of(context).textTheme.titleMedium?.copyWith(
                                  color: AppColors.primary,
                                  fontWeight: FontWeight.w700,
                                ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '$greeting,',
                          style:
                              Theme.of(context).textTheme.bodySmall?.copyWith(
                                    color: Theme.of(context)
                                        .colorScheme
                                        .onSurfaceVariant,
                                  ),
                        ),
                        Text(
                          firstName.isEmpty ? 'Welcome to OleKard' : firstName,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: Theme.of(context)
                              .textTheme
                              .titleLarge
                              ?.copyWith(fontWeight: FontWeight.w700),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 18),
              if (summary.primaryWallet case final wallet?) ...[
                WalletSummaryCard(wallet: wallet),
                const SizedBox(height: 24),
              ] else ...[
                _WalletSetupCard(walletPending: summary.walletPending),
              ],
              const SizedBox(height: 24),
              Consumer(builder: (context, eventRef, _) {
                final eventsAsync = eventRef.watch(homeUpcomingEventsProvider);
                return Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(children: [
                      Expanded(
                          child: Text('Upcoming events',
                              style: Theme.of(context).textTheme.titleLarge)),
                      TextButton(
                        onPressed: () => context.go('/events/catalogue'),
                        child: const Text('View all events'),
                      ),
                    ]),
                    const SizedBox(height: 8),
                    eventsAsync.when(
                      loading: () => const LinearProgressIndicator(),
                      error: (_, __) => _FeatureLink(
                        icon: Icons.event_available_rounded,
                        title: 'Explore events',
                        subtitle: 'Find events open for you',
                        wide: true,
                        onTap: () => context.go('/events/catalogue'),
                      ),
                      data: (events) => events.isEmpty
                          ? _FeatureLink(
                              icon: Icons.event_available_rounded,
                              title: 'Explore events',
                              subtitle: 'Find events open for you',
                              wide: true,
                              onTap: () => context.go('/events/catalogue'),
                            )
                          : SizedBox(
                              height: (246 +
                                      ((MediaQuery.textScalerOf(context)
                                                      .scale(14) -
                                                  14) *
                                              8)
                                          .clamp(0, 96))
                                  .toDouble(),
                              child: ListView.separated(
                                scrollDirection: Axis.horizontal,
                                itemCount: events.length,
                                separatorBuilder: (_, __) =>
                                    const SizedBox(width: 10),
                                itemBuilder: (context, index) => SizedBox(
                                  width: MediaQuery.sizeOf(context).width < 380
                                      ? MediaQuery.sizeOf(context).width - 80
                                      : 270,
                                  child: _HomeEventCard(
                                    event: events[index],
                                    onTap: () => Navigator.of(context).push(
                                      MaterialPageRoute<void>(
                                        builder: (_) =>
                                            CustomerEventDetailsScreen(
                                          event: events[index],
                                          dio: eventRef.read(
                                              customerEventCatalogueDioProvider),
                                        ),
                                      ),
                                    ),
                                  ),
                                ),
                              ),
                            ),
                    ),
                  ],
                );
              }),
              const SizedBox(height: 24),
              Row(children: [
                Expanded(
                    child: Text('Explore services',
                        style: Theme.of(context).textTheme.titleLarge)),
                TextButton(
                    onPressed: () => context.go('/services'),
                    child: const Text('View all')),
              ]),
              const SizedBox(height: 8),
              GridView.count(
                // Two columns keep labels and touch targets readable on
                // compact phones. Wider layouts can use the existing four-up
                // arrangement without changing the destinations.
                crossAxisCount: MediaQuery.sizeOf(context).width >= 600 ? 4 : 2,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                mainAxisSpacing: 8,
                crossAxisSpacing: 8,
                childAspectRatio:
                    MediaQuery.sizeOf(context).width >= 600 ? 1.2 : 1.55,
                children: [
                  _HomeServiceCard(
                    title: 'Events',
                    icon: Icons.event_available_rounded,
                    accent: const Color(0xFF7C3AED),
                    onTap: () => context.go('/events/catalogue'),
                  ),
                  _HomeServiceCard(
                    title: 'Funeral Assistance',
                    icon: Icons.volunteer_activism_rounded,
                    accent: const Color(0xFF15803D),
                    onTap: () => context.push('/services/funeral'),
                  ),
                  _HomeServiceCard(
                    title: 'Community Support',
                    icon: Icons.volunteer_activism_outlined,
                    accent: AppColors.communityAccent,
                    onTap: () =>
                        context.push('/services/funeral/contributions'),
                  ),
                  _HomeServiceCard(
                    title: 'More',
                    icon: Icons.grid_view_rounded,
                    accent: AppColors.shoppingAccent,
                    onTap: () => context.go('/services'),
                  ),
                ],
              ),
              const SizedBox(height: 26),
              Row(children: [
                Expanded(
                    child: Text('Recent activity',
                        style: Theme.of(context).textTheme.titleLarge)),
                TextButton(
                    style: TextButton.styleFrom(
                        minimumSize: const Size(48, 44),
                        padding: const EdgeInsets.symmetric(horizontal: 8)),
                    onPressed: () => context.go('/activity'),
                    child: const Text('See all')),
              ]),
              if (summary.recentTransactions.isEmpty)
                Padding(
                    padding: const EdgeInsets.symmetric(vertical: 18),
                    child: Text('Your recent wallet activity will appear here.',
                        style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                            color: Theme.of(context)
                                .colorScheme
                                .onSurfaceVariant)))
              else
                ...summary.recentTransactions
                    .map((tx) => TransactionListTile(tx: tx)),
            ],
          ),
        ),
      ),
    );
  }
}

class _HomeServiceCard extends StatelessWidget {
  const _HomeServiceCard({
    required this.title,
    required this.icon,
    required this.accent,
    required this.onTap,
  });

  final String title;
  final IconData icon;
  final Color accent;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadii.tile),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 2, vertical: 4),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(
                  color: accent.withValues(alpha: .11),
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Icon(icon, color: accent, size: 22),
              ),
              const SizedBox(height: 6),
              Text(
                title,
                maxLines: 2,
                textAlign: TextAlign.center,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.labelSmall?.copyWith(
                      fontWeight: FontWeight.w600,
                      color: AppColors.onSurface,
                    ),
              ),
            ],
          ),
        ),
      );
}

class _WalletSetupCard extends StatelessWidget {
  const _WalletSetupCard({required this.walletPending});

  final bool walletPending;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(AppSpacing.md),
        decoration: BoxDecoration(
          color: AppColors.surface,
          borderRadius: BorderRadius.circular(18),
          border:
              Border.all(color: AppColors.outline),
        ),
        child: Row(
          children: [
            Container(
              width: 48,
              height: 48,
              decoration: BoxDecoration(
                color: AppColors.primaryLight,
                borderRadius: BorderRadius.circular(14),
              ),
              child: const Icon(Icons.account_balance_wallet_outlined,
                  color: AppColors.primary),
            ),
            const SizedBox(width: AppSpacing.md),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    walletPending
                        ? 'Wallet setup in progress'
                        : 'Wallet temporarily unavailable',
                    style: AppTypography.label.copyWith(
                        color: AppColors.onSurface),
                  ),
                  const SizedBox(height: AppSpacing.xs),
                  Text(
                    walletPending
                        ? 'Your account is ready. Wallet access will appear after verification is complete.'
                        : 'Your other OleKard services are available while we reconnect to your wallet.',
                    style: AppTypography.caption.copyWith(
                        color: AppColors.textSecondary),
                  ),
                ],
              ),
            ),
          ],
        ),
      );
}

class _FeatureLink extends StatelessWidget {
  const _FeatureLink(
      {required this.icon,
      required this.title,
      required this.subtitle,
      required this.onTap,
      this.wide = false});
  final IconData icon;
  final String title;
  final String subtitle;
  final VoidCallback onTap;
  final bool wide;

  @override
  Widget build(BuildContext context) => Material(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(18),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(18),
          child: Container(
            constraints: BoxConstraints(minHeight: wide ? 92 : 128),
            padding: EdgeInsets.all(wide ? 16 : 14),
            decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(18),
                border: Border.all(
                    color: AppColors.outline)),
            child: wide
                ? Row(
                    children: [
                      Container(
                        width: 46,
                        height: 46,
                        decoration: BoxDecoration(
                          color: AppColors.primaryLight,
                          borderRadius: BorderRadius.circular(14),
                        ),
                        child: Icon(icon,
                            color: AppColors.primary,
                            size: 25),
                      ),
                      const SizedBox(width: 13),
                      Expanded(
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(title,
                                style: AppTypography.label.copyWith(
                                    color: Theme.of(context)
                                        .colorScheme
                                        .onSurface)),
                            const SizedBox(height: 4),
                            Text(subtitle,
                                style: AppTypography.caption.copyWith(
                                    color: Theme.of(context)
                                        .colorScheme
                                        .onSurfaceVariant)),
                          ],
                        ),
                      ),
                      const SizedBox(width: 8),
                      const Icon(Icons.chevron_right_rounded,
                          color:
                              AppColors.textSecondary),
                    ],
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Icon(icon,
                          color: AppColors.primary,
                          size: 25),
                      const SizedBox(height: 12),
                      Text(title,
                          style: AppTypography.label.copyWith(
                              color: AppColors.onSurface)),
                      const SizedBox(height: 3),
                      Text(subtitle,
                          style: AppTypography.caption.copyWith(
                              color: Theme.of(context)
                                  .colorScheme
                                  .onSurfaceVariant)),
                    ],
                  ),
          ),
        ),
      );
}

class _HomeEventCard extends StatelessWidget {
  const _HomeEventCard({required this.event, required this.onTap});
  final Map<String, dynamic> event;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final start = DateTime.tryParse(event['starts_at']?.toString() ?? '');
    final salesStart =
        DateTime.tryParse(event['sales_start_at']?.toString() ?? '');
    final city = event['venue_city']?.toString().trim() ?? '';
    final venue = event['venue_name']?.toString() ?? '';
    final opensLater = salesStart != null && salesStart.isAfter(DateTime.now());
    return Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            EventImage(
              imageUrl: event['image_url']?.toString(),
              eventId: event['id']?.toString(),
              eventCategory: event['event_category']?.toString(),
              width: double.infinity,
              height: 142,
              label: 'Artwork for ${event['title'] ?? 'event'}',
              iconSize: 24,
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 10, 12, 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    event['title']?.toString() ?? 'Event',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.titleSmall,
                  ),
                  const SizedBox(height: 4),
                  if (start != null)
                    Text(
                      _homeEventDate(start),
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(
                            color:
                                AppColors.textSecondary,
                          ),
                    ),
                  if (city.isNotEmpty || venue.isNotEmpty)
                    Text(
                      [venue, city]
                          .where((part) => part.trim().isNotEmpty)
                          .join(' · '),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(
                            color:
                                AppColors.textSecondary,
                          ),
                    ),
                  const SizedBox(height: 3),
                  Text(
                    opensLater
                        ? 'Booking opens ${_homeEventDate(salesStart)}'
                        : _homeEventPrice(event),
                    style: Theme.of(context).textTheme.labelLarge?.copyWith(
                          color: AppColors.primary,
                          fontWeight: FontWeight.w700,
                        ),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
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

String _homeEventDate(DateTime value) {
  final local = value.toLocal();
  const months = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec'
  ];
  return '${months[local.month - 1]} ${local.day} · ${local.hour.toString().padLeft(2, '0')}:${local.minute.toString().padLeft(2, '0')}';
}

String _homeEventPrice(Map<String, dynamic> event) {
  final categories = (event['categories'] as List<dynamic>? ?? const [])
      .whereType<Map>()
      .where((category) =>
          category['allocation_type'] == 'paid' &&
          (category['price_minor'] as num? ?? 0) > 0)
      .toList();
  if (categories.isEmpty) return 'Free';
  categories.sort(
      (a, b) => (a['price_minor'] as num).compareTo(b['price_minor'] as num));
  final precision = (event['currency_precision'] as num?)?.toInt() ?? 2;
  var divisor = 1;
  for (var i = 0; i < precision; i++) {
    divisor *= 10;
  }
  final amount = (categories.first['price_minor'] as num) / divisor;
  return 'From ${event['currency_code'] ?? 'BWP'} ${amount.toStringAsFixed(precision)}';
}
