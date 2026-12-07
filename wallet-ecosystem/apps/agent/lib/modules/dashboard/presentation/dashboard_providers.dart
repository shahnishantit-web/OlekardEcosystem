import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'package:wallet_agent/core/api/api_client.dart';
import 'package:wallet_agent/modules/dashboard/data/repositories/dashboard_repository_impl.dart';
import 'package:wallet_agent/modules/dashboard/domain/entities/dashboard_summary.dart';
import 'package:wallet_agent/modules/dashboard/domain/repositories/dashboard_repository.dart';
import 'package:wallet_agent/core/api/feature_read_cache.dart';

final dashboardRepositoryProvider = Provider<DashboardRepository>((ref) {
  final dio = createDio(null);
  return DashboardRepositoryImpl(dio: dio);
});

final dashboardProvider = FutureProvider.autoDispose<DashboardSummary>((ref) {
  ref.listen(featureReadCacheRevalidatedProvider, (_, update) {
    if (update.asData?.value == 'agent-dashboard') ref.invalidateSelf();
  });
  return ref.read(dashboardRepositoryProvider).getDashboard();
});
