import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../domain/entities/wallet.dart';
import '../domain/repositories/wallet_repository.dart';
import '../data/repositories/wallet_repository_impl.dart';
import '../../../core/di/providers.dart';
import '../../../core/api/feature_read_cache.dart';

final walletRepositoryProvider = Provider<WalletRepository>((ref) {
  return WalletRepositoryImpl(apiClient: ref.watch(apiClientProvider));
});

final walletProvider = FutureProvider.autoDispose<Wallet>((ref) async {
  ref.listen(featureReadCacheRevalidatedProvider, (_, update) {
    if (update.asData?.value == 'wallet') ref.invalidateSelf();
  });
  return ref.watch(walletRepositoryProvider).getMyWallet();
});

final walletLimitsProvider =
    FutureProvider.autoDispose<WalletLimits>((ref) async {
  ref.listen(featureReadCacheRevalidatedProvider, (_, update) {
    if (update.asData?.value == 'wallet') ref.invalidateSelf();
  });
  return ref.watch(walletRepositoryProvider).getWalletLimits();
});
