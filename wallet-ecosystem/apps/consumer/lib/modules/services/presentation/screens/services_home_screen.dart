import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../domain/entities/service_provider.dart';
import '../services_providers.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/error_view.dart';
import '../../../../shared/widgets/loading_shimmer.dart';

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
      appBar: AppBar(title: const Text('Services')),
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
                child: filtered.isEmpty &&
                        !showFreeEventRegistration &&
                        !showFuneralAssistance
                    ? const Center(child: Text('No services found.'))
                    : GridView.builder(
                        itemCount: (showFreeEventRegistration ? 1 : 0) +
                            (showFuneralAssistance ? 1 : 0) +
                            filtered.length,
                        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                        gridDelegate:
                            const SliverGridDelegateWithFixedCrossAxisCount(
                          crossAxisCount: 2,
                          mainAxisSpacing: 12,
                          crossAxisSpacing: 12,
                          childAspectRatio: 0.98,
                        ),
                        itemBuilder: (context, index) {
                          var itemIndex = index;
                          if (showFreeEventRegistration) {
                            if (itemIndex == 0) {
                              return _buildFreeEventRegistrationCard();
                            }
                            itemIndex--;
                          }
                          if (showFuneralAssistance) {
                            if (itemIndex == 0) {
                              return _buildFuneralAssistanceCard();
                            }
                            itemIndex--;
                          }
                          return _buildCategoryCard(filtered[itemIndex]);
                        },
                      ),
              ),
            ],
          );
        },
      ),
    );
  }

  Widget _buildFreeEventRegistrationCard() => InkWell(
        onTap: () => context.push('/events/catalogue'),
        borderRadius: BorderRadius.circular(12),
        child: _ServiceCardContent(
          icon: Icons.event_available_rounded,
          title: 'Events',
          subtitle: 'Discover events and tickets',
          accent: AppColors.eventAccent,
        ),
      );

  Widget _buildFuneralAssistanceCard() => InkWell(
        onTap: () => context.push('/services/funeral'),
        borderRadius: BorderRadius.circular(12),
        child: _ServiceCardContent(
          icon: Icons.volunteer_activism_rounded,
          title: 'Funeral Assistance',
          subtitle: 'Support families through community giving',
          accent: AppColors.funeralAccent,
        ),
      );

  Widget _buildCategoryCard(ServiceCategory category) => InkWell(
        onTap: () => context.push('/services/${category.id}'),
        borderRadius: BorderRadius.circular(12),
        child: _ServiceCardContent(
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

class _ServiceCardContent extends StatelessWidget {
  const _ServiceCardContent({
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
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Container(
                width: 48,
                height: 48,
                decoration: BoxDecoration(
                  color: accent.withValues(alpha: .11),
                  borderRadius: BorderRadius.circular(15),
                ),
                child: Icon(icon, size: 25, color: accent),
              ),
              const SizedBox(height: 12),
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.titleSmall),
                  const SizedBox(height: 4),
                  Text(subtitle,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.bodySmall),
                ],
              ),
            ],
          ),
        ),
      );
}
