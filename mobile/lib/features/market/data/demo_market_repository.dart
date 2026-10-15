import '../domain/market_models.dart';
import '../domain/market_repository.dart';

class DemoMarketRepository implements MarketRepository {
  final List<String> _acquiredIds = [];
  final List<String> _manualVoteIds = [];
  final Map<String, RecipeListing> _forkedRecipes = {};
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
    ),
  ];

  @override
  Future<List<RecipeListing>> fetchListings() async {
    await Future<void>.delayed(const Duration(milliseconds: 450));
    return _listings
        .map((item) => item.copyWith(
              isAcquired: _acquiredIds.contains(item.publicId),
              voteCount: item.voteCount +
                  (_manualVoteIds.contains(item.publicId) ? 1 : 0),
              hasManualVoted: _manualVoteIds.contains(item.publicId),
            ))
        .toList();
  }

  @override
  Future<RecipeListing> fetchListing(String publicId) async =>
      (await fetchListings()).firstWhere((item) => item.publicId == publicId);

  @override
  Future<void> acquire(String publicId,
      {required String idempotencyKey}) async {
    await Future<void>.delayed(const Duration(milliseconds: 600));
    await _saveFork(publicId);
  }

  @override
  Future<void> forkRecipe(String publicId,
      {required String idempotencyKey}) async {
    if (_acquiredIds.contains(publicId)) return;
    final listing = await fetchListing(publicId);
    if (_pointBalance < listing.forkCost) {
      throw StateError('forkに必要なポイントが不足しています。');
    }
    _pointBalance -= listing.forkCost;
    await _saveFork(publicId);
  }

  @override
  Future<void> manualVote(String publicId,
      {required String idempotencyKey}) async {
    if (_manualVoteIds.contains(publicId)) {
      throw StateError('このレシピには投票済みです。');
    }
    if (_pointBalance < 1) {
      throw StateError('投票に必要なポイントが不足しています。');
    }
    _pointBalance -= 1;
    _manualVoteIds.add(publicId);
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

  @override
  Future<List<MyListing>> fetchMyListings() async => [
        MyListing(
            publicId: 'mine-1',
            title: '畑のラタトゥイユ',
            status: ListingStatus.published,
            updatedAt: DateTime(2026, 10, 9)),
        MyListing(
            publicId: 'mine-2',
            title: '里芋の和風グラタン',
            status: ListingStatus.changesRequested,
            updatedAt: DateTime(2026, 10, 7),
            reviewMessage: '主画像について、料理全体が分かる写真へ変更してください。'),
        MyListing(
            publicId: 'mine-3',
            title: '春菊のごま和え',
            status: ListingStatus.draft,
            updatedAt: DateTime(2026, 10, 3)),
      ];

  @override
  Future<void> report(String publicId, String reason, String detail,
      {required String idempotencyKey}) async {
    await Future<void>.delayed(const Duration(milliseconds: 500));
  }

  @override
  Future<int> fetchPointBalance() async => _pointBalance;

  @override
  Future<List<PointEntry>> fetchPointLedger() async => [
        PointEntry(
            label: 'キャンペーン付与', amount: 200, occurredAt: DateTime(2026, 10, 1)),
        PointEntry(
            label: 'アンケート回答', amount: 50, occurredAt: DateTime(2026, 9, 22)),
        PointEntry(
            label: '景品交換', amount: -500, occurredAt: DateTime(2026, 9, 10)),
      ];
}
