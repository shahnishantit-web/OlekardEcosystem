import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/legacy.dart' show StateProvider;
import 'package:dio/dio.dart';
import '../../../../core/di/providers.dart';
import '../../../../core/api/feature_read_cache.dart';
import '../domain/entities/home_summary.dart';
import '../../wallet/domain/entities/wallet.dart';
import '../../wallet/presentation/wallet_providers.dart';
import '../../transactions/presentation/transaction_providers.dart';
import '../../transactions/domain/entities/transaction.dart';

final balanceVisibleProvider = StateProvider<bool>((_) => true);

final homeUpcomingEventsProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
  ref.listen(featureReadCacheRevalidatedProvider, (_, update) {
    if (update.asData?.value == 'event-discovery') ref.invalidateSelf();
  });
  final dio = ref.watch(apiClientProvider).dio;
  final response = await dio.get<Object?>('/v1/events/customer/catalogue');
  final body = response.data as Map<String, dynamic>;
  final rows = body['data'] as List<dynamic>? ?? const [];
  return rows.whereType<Map<String, dynamic>>().take(2).toList(growable: false);
});

final homeSummaryProvider =
    FutureProvider.autoDispose<HomeSummary>((ref) async {
  Wallet? wallet;
  var walletPending = false;
  try {
    wallet = await ref.watch(walletProvider.future);
  } on DioException catch (error) {
    walletPending = _isWalletNotProvisioned(error);
  } catch (_) {
    // Keep the rest of Home available if wallet data is temporarily unavailable.
  }

  PaymentHistoryState? historyState;
  try {
    historyState = await ref.watch(paymentHistoryProvider('me').future);
  } catch (_) {
    // Recent activity is optional dashboard content.
  }
  final recentTransactions = historyState is PaymentHistoryLoaded
      ? historyState.items.take(5).toList()
      : <Transaction>[];
  return HomeSummary(
    primaryWallet: wallet,
    walletPending: walletPending,
    recentTransactions: recentTransactions,
    unreadNotificationCount: 0,
  );
});

bool _isWalletNotProvisioned(DioException error) {
  if (error.response?.statusCode != 404) return false;
  final body = error.response?.data;
  final apiError = body is Map ? body['error'] : null;
  return apiError is Map && apiError['code'] == 'WALLET_NOT_FOUND';
}
