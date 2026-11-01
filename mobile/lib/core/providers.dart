import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../features/auth/data/auth_repository.dart';
import '../features/market/data/api_market_repository.dart';
import '../features/market/data/demo_market_repository.dart';
import '../features/market/domain/market_models.dart';
import '../features/market/domain/market_repository.dart';
import '../features/profile/data/account_profile_repository.dart';
import '../features/profile/data/market_profile_repository.dart';
import '../features/profile/domain/account_profile.dart';
import '../features/profile/domain/market_profile.dart';
import 'api/api_client.dart';
import 'api/api_config.dart';
import 'storage/token_store.dart';

final tokenStoreProvider = Provider<TokenStore>((ref) => SecureTokenStore());

final apiClientProvider = Provider<ApiClient>(
  (ref) => ApiClient(tokenStore: ref.watch(tokenStoreProvider)),
);

final authRepositoryProvider = Provider<AuthRepository>(
  (ref) => ApiConfig.useDemo
      ? DemoAuthRepository()
      : ApiAuthRepository(
          client: ref.watch(apiClientProvider),
          tokenStore: ref.watch(tokenStoreProvider),
        ),
);

final marketRepositoryProvider = Provider<MarketRepository>(
  (ref) => ApiConfig.useDemo
      ? DemoMarketRepository()
      : ApiMarketRepository(ref.watch(apiClientProvider)),
);
final marketListingsProvider = FutureProvider<List<RecipeListing>>(
  (ref) => ref.watch(marketRepositoryProvider).fetchListings(),
);
final listingProvider = FutureProvider.family<RecipeListing, String>(
  (ref, id) => ref.watch(marketRepositoryProvider).fetchListing(id),
);
final acquisitionsProvider = FutureProvider<List<RecipeListing>>(
  (ref) => ref.watch(marketRepositoryProvider).fetchAcquisitions(),
);
final forkedRecipeProvider = FutureProvider.family<RecipeListing, String>(
  (ref, id) => ref.watch(marketRepositoryProvider).fetchForkedRecipe(id),
);
final myListingsProvider = FutureProvider<List<MyListing>>(
  (ref) => ref.watch(marketRepositoryProvider).fetchMyListings(),
);
final pointBalanceProvider = FutureProvider<int>(
  (ref) => ref.watch(marketRepositoryProvider).fetchPointBalance(),
);
final pointLedgerProvider = FutureProvider<List<PointEntry>>(
  (ref) => ref.watch(marketRepositoryProvider).fetchPointLedger(),
);
final recipeRankingsProvider = FutureProvider<List<RecipeRanking>>(
  (ref) => ref.watch(marketRepositoryProvider).fetchRankings(),
);
final recipeRecommendationsProvider =
    FutureProvider<List<RecipeRecommendation>>(
  (ref) => ref.watch(marketRepositoryProvider).fetchRecommendations(),
);

final marketProfileRepositoryProvider = Provider<MarketProfileRepository>(
  (ref) => const bool.fromEnvironment('USE_DEMO', defaultValue: true)
      ? DemoMarketProfileRepository()
      : ApiMarketProfileRepository(ref.watch(apiClientProvider)),
);

final marketProfileProvider = FutureProvider<MarketProfile?>(
  (ref) => ref.watch(marketProfileRepositoryProvider).fetch(),
);

final accountProfileRepositoryProvider = Provider<AccountProfileRepository>(
  (ref) => const bool.fromEnvironment('USE_DEMO', defaultValue: true)
      ? DemoAccountProfileRepository()
      : ApiAccountProfileRepository(ref.watch(apiClientProvider)),
);

final accountProfileProvider = FutureProvider<AccountProfile>(
  (ref) => ref.watch(accountProfileRepositoryProvider).fetch(),
);
