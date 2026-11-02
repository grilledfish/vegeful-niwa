import '../domain/market_models.dart';
import '../domain/market_repository.dart';

class DemoMarketRepository implements MarketRepository {
  final List<String> _acquiredIds = [];
  final Set<String> _completedPurchaseIds = {};
  final Map<String, RecipeListing> _forkedRecipes = {};
  final Map<String, int> _ratings = {};
  final Set<String> _ratingConsumedIds = {};
  final Set<String> _authorAwardedIds = {};
  final Set<String> _completedRatingKeys = {};
  final List<PointEntry> _ratingLedger = [];
  int _pointBalance = 1240;

  static final _listings = <RecipeListing>[
    RecipeListing(
      publicId: 'recipe-tomato-001',
      title: '完熟トマトと苺のスムージー',
      description: '完熟トマトと苺の甘酸っぱさを、バジルの香りで爽やかにまとめたスムージーです。',
      ownerName: 'にわ みどり',
      ownerBio: '畑の野菜を毎日の食卓へ。旬を大切にしたレシピを紹介しています。',
      imageUrl: 'assets/images/smoothies/tomato_berry.png',
      ingredients: const [
        IngredientItem(name: '完熟トマト', quantity: '3', unit: '個'),
        IngredientItem(name: '苺', quantity: '6', unit: '粒'),
        IngredientItem(name: 'りんごジュース', quantity: '100', unit: 'ml'),
        IngredientItem(name: 'バジル', quantity: '2', unit: '枚'),
      ],
      publishedAt: DateTime(2026, 9, 28),
      averageRating: '4.30',
      ratingCount: 28,
    ),
    RecipeListing(
      publicId: 'recipe-pumpkin-002',
      title: 'かぼちゃと豆乳のスムージー',
      description: 'かぼちゃの自然な甘みと豆乳のまろやかさを楽しむ、朝食にも合う濃厚スムージーです。',
      ownerName: '野菜キッチン',
      ownerBio: '野菜中心の手軽な家庭料理を研究しています。',
      imageUrl: 'assets/images/smoothies/pumpkin_soy.png',
      ingredients: const [
        IngredientItem(name: 'かぼちゃ', quantity: '120', unit: 'g'),
        IngredientItem(name: 'バナナ', quantity: '1/2', unit: '本'),
        IngredientItem(name: '無調整豆乳', quantity: '180', unit: 'ml'),
      ],
      publishedAt: DateTime(2026, 9, 20),
      averageRating: '4.10',
      ratingCount: 16,
    ),
    RecipeListing(
      publicId: 'recipe-aubergine-003',
      title: 'ブルーベリーとなすの紫スムージー',
      description: 'ブルーベリーの風味を主役に、蒸したなすをなめらかに合わせた紫色の野菜スムージーです。',
      ownerName: '季節の台所',
      ownerBio: '四季を味わうシンプルな献立。',
      imageUrl: 'assets/images/smoothies/blueberry_aubergine.png',
      ingredients: const [
        IngredientItem(name: 'ブルーベリー', quantity: '100', unit: 'g'),
        IngredientItem(name: '蒸しなす', quantity: '1/2', unit: '本'),
        IngredientItem(name: 'ヨーグルト', quantity: '120', unit: 'g'),
      ],
      publishedAt: DateTime(2026, 9, 15),
      averageRating: '3.80',
      ratingCount: 11,
    ),
  ];

  @override
  Future<List<RecipeListing>> fetchListings() async {
    await Future<void>.delayed(const Duration(milliseconds: 450));
    return _listings
        .map(
          (item) => item.copyWith(
            isAcquired: _completedPurchaseIds.contains(item.publicId),
            myRating: _ratings[item.publicId],
            ratingCount:
                item.ratingCount +
                (_ratings.containsKey(item.publicId) ? 1 : 0),
            averageRating: _averageWithMine(item),
            consumptionRequired: !_ratingConsumedIds.contains(item.publicId),
          ),
        )
        .toList();
  }

  @override
  Future<RecipeListing> fetchListing(String publicId) async =>
      (await fetchListings()).firstWhere((item) => item.publicId == publicId);

  @override
  Future<void> acquire(
    String publicId, {
    required String idempotencyKey,
  }) async {
    await Future<void>.delayed(const Duration(milliseconds: 600));
    await _saveFork(publicId);
  }

  @override
  Future<void> forkRecipe(
    String publicId, {
    required String idempotencyKey,
  }) async {
    if (_acquiredIds.contains(publicId)) return;
    final listing = await fetchListing(publicId);
    if (_pointBalance < listing.forkCost) {
      throw StateError('forkに必要なポイントが不足しています。');
    }
    _pointBalance -= listing.forkCost;
    await _saveFork(publicId);
  }

  @override
  Future<RecipeListing> rateRecipe(
    String publicId,
    int rating, {
    required String idempotencyKey,
  }) async {
    if (rating < 1 || rating > 5) {
      throw RangeError.range(rating, 1, 5, 'rating');
    }
    if (!_completedPurchaseIds.contains(publicId)) {
      throw StateError('対象レシピを使った注文の決済・購入完了後に評価できます。forkだけでは評価できません。');
    }
    if (_completedRatingKeys.contains(idempotencyKey)) {
      return fetchListing(publicId);
    }
    if (!_ratingConsumedIds.contains(publicId)) {
      if (_pointBalance < 1) {
        throw StateError('初回評価に必要な1ptが不足しています。');
      }
      _pointBalance -= 1;
      _ratingConsumedIds.add(publicId);
      _ratingLedger.insert(
        0,
        PointEntry(label: '星評価（初回）', amount: -1, occurredAt: DateTime.now()),
      );
    }
    if (rating >= 3 && _authorAwardedIds.add(publicId)) {
      // 作者側の残高は別アカウントなので、この利用者残高には加算しない。
    }
    _ratings[publicId] = rating;
    _completedRatingKeys.add(idempotencyKey);
    return fetchListing(publicId);
  }

  @override
  Future<RecipeListing> cancelRating(
    String publicId, {
    required String idempotencyKey,
  }) async {
    if (_completedRatingKeys.add(idempotencyKey)) {
      _ratings.remove(publicId);
    }
    return fetchListing(publicId);
  }

  @override
  Future<List<RecipeRanking>> fetchRankings() async {
    final listings = await fetchListings();
    listings.sort((left, right) {
      final rating = (double.tryParse(right.averageRating ?? '') ?? 0)
          .compareTo(double.tryParse(left.averageRating ?? '') ?? 0);
      if (rating != 0) return rating;
      return right.ratingCount.compareTo(left.ratingCount);
    });
    return [
      for (var index = 0; index < listings.length; index++)
        RecipeRanking(rank: index + 1, listing: listings[index]),
    ];
  }

  @override
  Future<List<RecipeRecommendation>> fetchRecommendations() async {
    final listings = await fetchListings();
    return listings
        .where((item) => !_ratings.containsKey(item.publicId))
        .map(
          (item) => RecipeRecommendation(
            listing: item,
            reason: _ratings.isEmpty ? '高評価のレシピ' : 'あなたの評価を参考にしたおすすめ',
          ),
        )
        .toList(growable: false);
  }

  @override
  Future<List<RecipeListing>> fetchAcquisitions() async =>
      _forkedRecipes.values.toList(growable: false);

  @override
  Future<RecipeListing> fetchForkedRecipe(String publicId) async {
    final recipe = _forkedRecipes[publicId];
    if (recipe == null) throw StateError('fork済みレシピが見つかりません。');
    return recipe;
  }

  @override
  Future<void> updateForkedRecipe(
    String publicId, {
    required String title,
    required String description,
    required List<IngredientItem> ingredients,
  }) async {
    final current = await fetchForkedRecipe(publicId);
    if (title.trim().isEmpty || ingredients.isEmpty) {
      throw StateError('題名と1件以上の材料が必要です。');
    }
    _forkedRecipes[publicId] = current.copyWith(
      title: title.trim(),
      description: description.trim(),
      ingredients: List<IngredientItem>.unmodifiable(ingredients),
    );
  }

  Future<void> _saveFork(String publicId) async {
    if (_acquiredIds.contains(publicId)) return;
    final listing = await fetchListing(publicId);
    _acquiredIds.add(publicId);
    _forkedRecipes[publicId] = listing.copyWith(
      title: '${listing.title}（fork）',
      ingredients: List<IngredientItem>.of(listing.ingredients),
      isAcquired: true,
    );
  }

  void completePaidPurchaseForTesting(String publicId) {
    _completedPurchaseIds.add(publicId);
  }

  @override
  Future<List<MyListing>> fetchMyListings() async => [
    MyListing(
      publicId: 'mine-1',
      title: '畑のラタトゥイユ',
      status: ListingStatus.published,
      updatedAt: DateTime(2026, 10, 9),
    ),
    MyListing(
      publicId: 'mine-2',
      title: '里芋の和風グラタン',
      status: ListingStatus.changesRequested,
      updatedAt: DateTime(2026, 10, 7),
      reviewMessage: '主画像について、料理全体が分かる写真へ変更してください。',
    ),
    MyListing(
      publicId: 'mine-3',
      title: '春菊のごま和え',
      status: ListingStatus.draft,
      updatedAt: DateTime(2026, 10, 3),
    ),
  ];

  @override
  Future<void> report(
    String publicId,
    String reason,
    String detail, {
    required String idempotencyKey,
  }) async {
    await Future<void>.delayed(const Duration(milliseconds: 500));
  }

  @override
  Future<int> fetchPointBalance() async => _pointBalance;

  @override
  Future<List<PointEntry>> fetchPointLedger() async => [
    ..._ratingLedger,
    PointEntry(
      label: 'キャンペーン付与',
      amount: 200,
      occurredAt: DateTime(2026, 10, 1),
    ),
    PointEntry(label: 'アンケート回答', amount: 50, occurredAt: DateTime(2026, 9, 22)),
    PointEntry(label: '景品交換', amount: -500, occurredAt: DateTime(2026, 9, 10)),
  ];

  String _averageWithMine(RecipeListing listing) {
    final mine = _ratings[listing.publicId];
    if (mine == null) return listing.averageRating ?? '0.00';
    final baseAverage = double.tryParse(listing.averageRating ?? '') ?? 0;
    final average =
        ((baseAverage * listing.ratingCount) + mine) /
        (listing.ratingCount + 1);
    return average.toStringAsFixed(2);
  }
}
