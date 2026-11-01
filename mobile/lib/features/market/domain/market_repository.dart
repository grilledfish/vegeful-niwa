import 'market_models.dart';

abstract interface class MarketRepository {
  Future<List<RecipeListing>> fetchListings();
  Future<RecipeListing> fetchListing(String publicId);
  Future<void> acquire(String publicId, {required String idempotencyKey});
  Future<void> forkRecipe(String publicId, {required String idempotencyKey});
  Future<RecipeListing> rateRecipe(
    String publicId,
    int rating, {
    required String idempotencyKey,
  });
  Future<RecipeListing> cancelRating(
    String publicId, {
    required String idempotencyKey,
  });
  Future<List<RecipeRanking>> fetchRankings();
  Future<List<RecipeRecommendation>> fetchRecommendations();
  Future<List<RecipeListing>> fetchAcquisitions();
  Future<RecipeListing> fetchForkedRecipe(String publicId);
  Future<void> updateForkedRecipe(
    String publicId, {
    required String title,
    required String description,
    required List<IngredientItem> ingredients,
  });
  Future<List<MyListing>> fetchMyListings();
  Future<void> report(String publicId, String reason, String detail,
      {required String idempotencyKey});
  Future<int> fetchPointBalance();
  Future<List<PointEntry>> fetchPointLedger();
}
