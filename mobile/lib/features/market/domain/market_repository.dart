import 'market_models.dart';

abstract interface class MarketRepository {
  Future<List<RecipeListing>> fetchListings();
  Future<RecipeListing> fetchListing(String publicId);
  Future<void> acquire(String publicId, {required String idempotencyKey});
  Future<void> forkRecipe(String publicId, {required String idempotencyKey});
  Future<void> manualVote(String publicId, {required String idempotencyKey});
  Future<List<RecipeListing>> fetchAcquisitions();
  Future<List<MyListing>> fetchMyListings();
  Future<void> report(String publicId, String reason, String detail,
      {required String idempotencyKey});
  Future<int> fetchPointBalance();
  Future<List<PointEntry>> fetchPointLedger();
}
