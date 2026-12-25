import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../domain/entities/service_provider.dart';
import '../services_providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/error_view.dart';
import '../../../../shared/widgets/loading_shimmer.dart';
import '../../../../shared/widgets/consumer_back_button.dart';

class ServicesHomeScreen extends ConsumerStatefulWidget {
  const ServicesHomeScreen({super.key});

  @override
  ConsumerState<ServicesHomeScreen> createState() => _ServicesHomeScreenState();
}

class _ServicesHomeScreenState extends ConsumerState<ServicesHomeScreen> {
  String _query = '';

  @override
  Widget build(BuildContext context) {
    final categoriesAsync = ref.watch(serviceCategoriesProvider);

    return Scaffold(
      appBar: AppBar(
        leading: const ConsumerBackButton(fallbackLocation: '/home'),
        title: const Text('Services'),
      ),
      body: categoriesAsync.when(
        loading: () => const Padding(
          padding: EdgeInsets.all(AppSpacing.lg),
          child: ShimmerList(itemCount: 6),
        ),
        error: (e, _) => ErrorView(
          message: e.toString(),
          onRetry: () => ref.invalidate(serviceCategoriesProvider),
        ),
        data: (categories) {
          final query = _query.trim().toLowerCase();
          final filtered = categories
              .where((category) =>
                  category.name.toLowerCase().contains(query) ||
                  category.description.toLowerCase().contains(query))
              .toList();
          final showFreeEventRegistration = query.isEmpty ||
              'free event registration'.contains(query) ||
              'events'.contains(query) ||
              'event registration'.contains(query) ||
              'registration'.contains(query);
          final showFuneralAssistance = query.isEmpty ||
              'funeral assistance community collections segotsamollo'
                  .contains(query);

          return Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 12),
                child: TextField(
                  decoration: const InputDecoration(
                    hintText: 'Search services',
                    prefixIcon: Icon(Icons.search_rounded),
                  ),
                  onChanged: (query) => setState(() => _query = query),
                ),
              ),
              Expanded(
                child: Column(
                  children: [
                    Padding(
                      padding: const EdgeInsets.fromLTRB(20, 2, 20, 8),
                      child: Row(
                        children: [
                          Expanded(
                            child: Text('All services',
                                style: Theme.of(context).textTheme.titleLarge),
                          ),
                          Text(
                            '${filtered.length + (showFreeEventRegistration ? 1 : 0) + (showFuneralAssistance ? 1 : 0)}',
                            style: Theme.of(context)
                                .textTheme
                                .labelMedium
                                ?.copyWith(
                                    color: Theme.of(context)
                                        .colorScheme
                                        .onSurfaceVariant),
                          ),
                        ],
                      ),
                    ),
                    Expanded(
                      child: filtered.isEmpty &&
                              !showFreeEventRegistration &&
                              !showFuneralAssistance
                          ? Center(
                              child: Padding(
                                padding: const EdgeInsets.all(24),
                                child: Column(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Icon(Icons.search_off_rounded,
                                        size: 38,
                                        color: Theme.of(context)
                                            .colorScheme
                                            .onSurfaceVariant),
                                    const SizedBox(height: 10),
                                    Text('No services found',
                                        style: Theme.of(context)
                                            .textTheme
                                            .titleMedium),
                                    const SizedBox(height: 4),
                                    Text('Try another search term.',
                                        style: Theme.of(context)
                                            .textTheme
                                            .bodySmall),
                                  ],
                                ),
                              ),
                            )
                          : ListView.separated(
                              padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                              itemCount: (showFreeEventRegistration ? 1 : 0) +
                                  (showFuneralAssistance ? 1 : 0) +
                                  filtered.length,
                              separatorBuilder: (_, __) =>
                                  const SizedBox(height: 8),
                              itemBuilder: (context, index) {
                                var itemIndex = index;
                                if (showFreeEventRegistration) {
                                  if (itemIndex == 0) {
                                    return _buildFreeEventRegistrationRow();
                                  }
                                  itemIndex--;
                                }
                                if (showFuneralAssistance) {
                                  if (itemIndex == 0) {
                                    return _buildFuneralAssistanceRow();
                                  }
                                  itemIndex--;
                                }
                                return _buildCategoryRow(filtered[itemIndex]);
                              },
                            ),
                    ),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  Widget _buildFreeEventRegistrationRow() => InkWell(
        onTap: () => context.push('/events/catalogue'),
        borderRadius: BorderRadius.circular(14),
        child: const _ServiceListRow(
          icon: Icons.event_available_rounded,
          title: 'Events',
          subtitle: 'Discover events and book tickets',
          accent: AppColors.eventAccent,
        ),
      );

  Widget _buildFuneralAssistanceRow() => InkWell(
        onTap: () => context.push('/services/funeral'),
        borderRadius: BorderRadius.circular(14),
        child: const _ServiceListRow(
          icon: Icons.volunteer_activism_rounded,
          title: 'Funeral Assistance',
          subtitle: 'Support family and community contributions',
          accent: AppColors.funeralAccent,
        ),
      );

  Widget _buildCategoryRow(ServiceCategory category) => InkWell(
        onTap: () => context.push('/services/${category.id}'),
        borderRadius: BorderRadius.circular(14),
        child: _ServiceListRow(
          icon: _serviceIcon(category),
          title: category.name,
          subtitle: category.description.trim().isNotEmpty
              ? category.description
              : '${category.providerCount} providers',
          accent: _serviceAccent(category),
        ),
      );

  IconData _serviceIcon(ServiceCategory category) {
    final key = '${category.id} ${category.name}'.toLowerCase();
    if (key.contains('airtime') || key.contains('data')) {
      return Icons.sim_card_outlined;
    }
    if (key.contains('water')) return Icons.water_drop_outlined;
    if (key.contains('electric')) return Icons.bolt_outlined;
    if (key.contains('internet')) return Icons.wifi_rounded;
    if (key.contains('event')) return Icons.event_available_rounded;
    if (key.contains('shopping')) return Icons.shopping_bag_outlined;
    return Icons.receipt_long_outlined;
  }

  Color _serviceAccent(ServiceCategory category) {
    final key = '${category.id} ${category.name}'.toLowerCase();
    if (key.contains('airtime') || key.contains('data')) {
      return AppColors.airtimeAccent;
    }
    if (key.contains('water') || key.contains('electric')) {
      return AppColors.billAccent;
    }
    if (key.contains('event')) return AppColors.eventAccent;
    if (key.contains('shopping')) return AppColors.shoppingAccent;
    return AppColors.primary;
  }
}

class _ServiceListRow extends StatelessWidget {
  const _ServiceListRow({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.accent,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final Color accent;

  @override
  Widget build(BuildContext context) => Card(
        margin: EdgeInsets.zero,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
          child: Row(
            children: [
              Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(
                  color: accent.withValues(alpha: .11),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(icon, size: 22, color: accent),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(title,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.titleSmall),
                    const SizedBox(height: 2),
                    Text(subtitle,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.bodySmall),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              const Icon(Icons.chevron_right_rounded,
                  color: AppColors.textSecondary),
            ],
          ),
        ),
      );
}
