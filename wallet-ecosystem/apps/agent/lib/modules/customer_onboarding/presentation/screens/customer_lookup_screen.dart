import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'package:wallet_agent/core/theme/design_tokens.dart';
import 'package:wallet_agent/shared/widgets/offline_banner.dart';
import 'package:wallet_agent/shared/widgets/primary_button.dart';
import 'package:wallet_agent/modules/customer_onboarding/domain/entities/customer_profile.dart';
import 'package:wallet_agent/modules/customer_onboarding/presentation/customer_onboarding_providers.dart';

class CustomerLookupScreen extends ConsumerStatefulWidget {
  const CustomerLookupScreen({super.key});

  @override
  ConsumerState<CustomerLookupScreen> createState() =>
      _CustomerLookupScreenState();
}

class _CustomerLookupScreenState extends ConsumerState<CustomerLookupScreen> {
  final _searchController = TextEditingController();
  bool _isLoading = false;
  bool _hasSearched = false;
  String? _errorMessage;
  List<CustomerSearchResult> _results = const [];

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _search() async {
    final query = _searchController.text.trim();
    if (query.length < 3) {
      setState(() => _errorMessage = 'Enter at least 3 characters to search.');
      return;
    }
    setState(() {
      _isLoading = true;
      _hasSearched = true;
      _errorMessage = null;
      _results = const [];
    });
    try {
      final results = await ref
          .read(customerOnboardingRepositoryProvider)
          .searchCustomers(query);
      if (mounted) setState(() => _results = results);
    } on DioException catch (e) {
      if (!mounted) return;
      setState(() {
        _errorMessage = e.response?.statusCode == 422
            ? 'Enter at least 3 characters to search.'
            : 'Search failed. Please try again.';
      });
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Customer Lookup')),
      body: Column(
        children: [
          const OfflineBanner(),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.all(AppSpacing.md),
              children: [
                Semantics(
                  label: 'Search customer by phone number or name',
                  child: TextField(
                    controller: _searchController,
                    keyboardType: TextInputType.phone,
                    decoration: InputDecoration(
                      labelText: 'Phone number or name',
                      hintText: 'Search linked customers',
                      prefixIcon: const Icon(Icons.search),
                      suffixIcon: IconButton(
                        icon: const Icon(Icons.clear),
                        onPressed: () {
                          _searchController.clear();
                          setState(() {
                            _results = const [];
                            _hasSearched = false;
                            _errorMessage = null;
                          });
                        },
                      ),
                    ),
                    onSubmitted: (_) => _search(),
                  ),
                ),
                const SizedBox(height: AppSpacing.md),
                PrimaryButton(
                  label: 'Look Up Customer',
                  isLoading: _isLoading,
                  onPressed: _search,
                  icon: Icons.person_search,
                ),
                if (_errorMessage != null) ...[
                  const SizedBox(height: AppSpacing.md),
                  Text(_errorMessage!,
                      style: const TextStyle(color: AppColors.error)),
                ],
                if (_results.isNotEmpty) ...[
                  const SizedBox(height: AppSpacing.lg),
                  Text('Customers (${_results.length})',
                      style: AppTypography.titleMedium),
                  const SizedBox(height: AppSpacing.sm),
                  for (final customer in _results)
                    _CustomerResultCard(
                      customer: customer,
                      onViewDetails: () => context
                          .push('/customers/${customer.customerId}/status'),
                    ),
                ] else if (_hasSearched &&
                    !_isLoading &&
                    _errorMessage == null) ...[
                  const SizedBox(height: AppSpacing.lg),
                  Text('No linked customers match this search.',
                      style: AppTypography.bodyMedium.copyWith(
                          color:
                              AppColors.textSecondary)),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _CustomerResultCard extends StatelessWidget {
  final CustomerSearchResult customer;
  final VoidCallback onViewDetails;

  const _CustomerResultCard({
    required this.customer,
    required this.onViewDetails,
  });

  String _maskedName(String fullName) {
    final parts = fullName.trim().split(RegExp(r'\s+'));
    if (parts.length < 2) return fullName;
    return '${parts.first} ${parts.last[0]}.';
  }

  String _maskedPhone(String phone) {
    final digits = phone.replaceAll(RegExp(r'\D'), '');
    if (digits.length < 7) return '***';
    final prefix = phone.substring(0, phone.length - 7);
    return '$prefix *** ${digits.substring(digits.length - 3)}';
  }

  @override
  Widget build(BuildContext context) {
    final active =
        customer.status == 'active' || customer.status == 'kyc_verified';
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(_maskedName(customer.customerName),
                style: AppTypography.titleLarge),
            const SizedBox(height: AppSpacing.xs),
            Text(_maskedPhone(customer.phoneNumber),
                style: AppTypography.bodyMedium.copyWith(
                    color: AppColors.textSecondary)),
            const SizedBox(height: AppSpacing.sm),
            Chip(
              label: Text('Status: ${customer.status.replaceAll('_', ' ')}'),
              backgroundColor: (active ? AppColors.success : AppColors.warning)
                  .withValues(alpha: 0.1),
              side: BorderSide(
                  color: active ? AppColors.success : AppColors.warning),
            ),
            const SizedBox(height: AppSpacing.sm),
            OutlinedButton.icon(
              icon: const Icon(Icons.info_outline),
              label: const Text('View onboarding status'),
              onPressed: onViewDetails,
              style: OutlinedButton.styleFrom(
                minimumSize: const Size.fromHeight(AppSpacing.minTouchTarget),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
