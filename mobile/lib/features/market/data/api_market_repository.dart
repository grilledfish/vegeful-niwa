import '../../../core/api/api_client.dart';
import '../../../core/api/api_error_mapper.dart';
import '../domain/market_models.dart';
import '../domain/market_repository.dart';

class ApiMarketRepository implements MarketRepository {
  ApiMarketRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<RecipeListing>> fetchListings() =>
      _fetchListingPage('/recipe-market');

  @override
  Future<RecipeListing> fetchListing(String publicId) async {
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        '/recipe-market/${Uri.encodeComponent(publicId)}',
      );
      return parseListing(_data(response.data));
    } catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  @override
  Future<List<RecipeListing>> fetchAcquisitions() =>
      _fetchListingPage('/my/acquisitions');

  @override
  Future<RecipeListing> fetchForkedRecipe(String publicId) =>
      fetchListing(publicId);

  @override
  Future<List<MyListing>> fetchMyListings() async {
    final listings = await _fetchListingPage('/my/listings');
    return listings
        .map(
          (listing) => MyListing(
            publicId: listing.publicId,
            title: listing.title,
            status: _listingStatus(listing.apiStatus),
            updatedAt: listing.publishedAt,
          ),
        )
        .toList(growable: false);
  }

  @override
  Future<void> acquire(
    String publicId, {
    required String idempotencyKey,
  }) async {
    await _post(
      '/recipe-market/${Uri.encodeComponent(publicId)}/acquire',
      idempotencyKey,
    );
  }

  @override
  Future<RecipeListing> rateRecipe(
    String publicId,
    int rating, {
    required String idempotencyKey,
  }) async {
    try {
      await _client.dio.put<Map<String, dynamic>>(
        '/recipe-market/${Uri.encodeComponent(publicId)}/rating',
        data: {'rating': rating},
        options: _client.writeOptions(idempotencyKey),
      );
      return await fetchListing(publicId);
    } catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  @override
  Future<RecipeListing> cancelRating(
    String publicId, {
    required String idempotencyKey,
  }) async {
    try {
      await _client.dio.delete<Map<String, dynamic>>(
        '/recipe-market/${Uri.encodeComponent(publicId)}/rating',
        options: _client.writeOptions(idempotencyKey),
      );
      return await fetchListing(publicId);
    } catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  @override
  Future<List<RecipeRanking>> fetchRankings() async {
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        '/recipe-market/rankings',
        queryParameters: {'period': 'all_time'},
      );
      return _list(response.data)
          .map(
            (item) => RecipeRanking(
              rank: (item['rank'] as num).toInt(),
              listing: parseListing(_listingJson(item)),
            ),
          )
          .toList(growable: false);
    } catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  @override
  Future<List<RecipeRecommendation>> fetchRecommendations() async {
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        '/my/recipe-recommendations',
      );
      return _list(response.data)
          .map(
            (item) => RecipeRecommendation(
              listing: parseListing(_listingJson(item)),
              reason: item['reason']?.toString() ?? 'あなたへのおすすめ',
            ),
          )
          .toList(growable: false);
    } catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  @override
  Future<int> fetchPointBalance() async {
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        '/points/balance',
      );
      return (_data(response.data)['balance'] as num).toInt();
    } catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  @override
  Future<List<PointEntry>> fetchPointLedger() async {
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(
        '/points/transactions',
      );
      return _list(response.data)
          .map(
            (item) => PointEntry(
              label: item['description'].toString(),
              amount: (item['points'] as num).toInt(),
              occurredAt: DateTime.parse(item['occurred_at'].toString()),
            ),
          )
          .toList(growable: false);
    } catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  @override
  Future<void> forkRecipe(String publicId, {required String idempotencyKey}) =>
      Future<void>.error(UnsupportedError('fork書込みは共通API契約の対象外です。'));

  @override
  Future<void> updateForkedRecipe(
    String publicId, {
    required String title,
    required String description,
    required List<IngredientItem> ingredients,
  }) => Future<void>.error(UnsupportedError('fork編集は共通API契約の対象外です。'));

  @override
  Future<void> report(
    String publicId,
    String reason,
    String detail, {
    required String idempotencyKey,
  }) => Future<void>.error(UnsupportedError('通報書込みは共通API契約の対象外です。'));

  Future<List<RecipeListing>> _fetchListingPage(String path) async {
    try {
      final response = await _client.dio.get<Map<String, dynamic>>(path);
      return _list(response.data).map(parseListing).toList(growable: false);
    } catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  Future<void> _post(String path, String idempotencyKey) async {
    try {
      await _client.dio.post<void>(
        path,
        options: _client.writeOptions(idempotencyKey),
      );
    } catch (error) {
      throw ApiErrorMapper.map(error);
    }
  }

  static RecipeListing parseListing(Map<String, dynamic> json) {
    final publishedAt = json['published_at']?.toString();
    final rating = json['rating'] is Map<String, dynamic>
        ? json['rating'] as Map<String, dynamic>
        : const <String, dynamic>{};
    final distribution = rating['distribution'] is Map<String, dynamic>
        ? rating['distribution'] as Map<String, dynamic>
        : const <String, dynamic>{};
    return RecipeListing(
      publicId: json['public_id'].toString(),
      title: json['title'].toString(),
      description: json['description'].toString(),
      ownerName: json['author_name'].toString(),
      ownerBio: '',
      imageUrl: json['image_url']?.toString() ?? '',
      ingredients: (json['ingredients'] as List<dynamic>? ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(
            (item) => IngredientItem(
              name: item['name'].toString(),
              quantity: item['quantity'].toString(),
              unit: item['unit'].toString(),
            ),
          )
          .toList(growable: false),
      publishedAt: publishedAt == null
          ? DateTime.fromMillisecondsSinceEpoch(0, isUtc: true)
          : DateTime.parse(publishedAt),
      averageRating: rating['average']?.toString(),
      ratingCount: (rating['count'] as num?)?.toInt() ?? 0,
      myRating: (json['my_rating'] as num?)?.toInt(),
      ratingDistribution: {
        for (var star = 1; star <= 5; star++)
          star: (distribution['$star'] as num?)?.toInt() ?? 0,
      },
      isAcquired: json['is_acquired'] == true,
      consumptionRequired: json['consumption_required'] != false,
      apiStatus: json['status'].toString(),
    );
  }

  static Map<String, dynamic> _data(Map<String, dynamic>? body) {
    final data = body?['data'];
    if (data is Map<String, dynamic>) return data;
    throw const FormatException('API response data must be an object.');
  }

  static List<Map<String, dynamic>> _list(Map<String, dynamic>? body) {
    final data = body?['data'];
    if (data is! List<dynamic>) {
      throw const FormatException('API response data must be a list.');
    }
    return data.whereType<Map<String, dynamic>>().toList(growable: false);
  }

  static Map<String, dynamic> _listingJson(Map<String, dynamic> item) {
    final listing = item['listing'];
    return listing is Map<String, dynamic> ? listing : item;
  }

  static ListingStatus _listingStatus(String status) => switch (status) {
    'DRAFT' => ListingStatus.draft,
    'PUBLIC' => ListingStatus.published,
    'SUSPENDED' => ListingStatus.suspended,
    'ARCHIVED' => ListingStatus.archived,
    'PRIVATE' || 'LINK' => ListingStatus.hidden,
    _ => ListingStatus.reviewing,
  };
}
