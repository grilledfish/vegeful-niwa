import '../domain/market_models.dart';
import '../domain/market_repository.dart';

class DemoMarketRepository implements MarketRepository {
  final List<String> _acquiredIds = [];
  final List<String> _manualVoteIds = [];
  int _pointBalance = 1240;

  static final _listings = <RecipeListing>[
    RecipeListing(
      publicId: 'recipe-tomato-001',
      title: '完熟トマトの彩りマリネ',
      description: '旬のトマトの甘みを引き立てる、さっぱりした作り置きマリネです。',
      ownerName: 'にわ みどり',
      ownerBio: '畑の野菜を毎日の食卓へ。旬を大切にしたレシピを紹介しています。',
      imageUrl:
          'https://images.unsplash.com/photo-1546094096-0df4bcaaa337?auto=format&fit=crop&w=1200&q=80',
      ingredients: const [
        IngredientItem(name: '完熟トマト', quantity: '3', unit: '個'),
        IngredientItem(name: '玉ねぎ', quantity: '1/4', unit: '個'),
        IngredientItem(name: 'オリーブオイル', quantity: '大さじ2', unit: ''),
        IngredientItem(name: '酢', quantity: '大さじ1', unit: ''),
      ],
      publishedAt: DateTime(2026, 9, 28),
    ),
    RecipeListing(
      publicId: 'recipe-pumpkin-002',
      title: 'かぼちゃの豆乳ポタージュ',
      description: '素材の味を活かした、やさしく濃厚なスープ。朝食にもおすすめです。',
      ownerName: '野菜キッチン',
      ownerBio: '野菜中心の手軽な家庭料理を研究しています。',
      imageUrl:
          'https://images.unsplash.com/photo-1476718406336-bb5a9690ee2a?auto=format&fit=crop&w=1200&q=80',
      ingredients: const [
        IngredientItem(name: 'かぼちゃ', quantity: '300', unit: 'g'),
        IngredientItem(name: '玉ねぎ', quantity: '1/2', unit: '個'),
        IngredientItem(name: '無調整豆乳', quantity: '300', unit: 'ml'),
      ],
      publishedAt: DateTime(2026, 9, 20),
    ),
    RecipeListing(
      publicId: 'recipe-aubergine-003',
      title: '焼きなすの香味だれ',
      description: '香ばしく焼いたなすに、生姜とねぎのたれをたっぷり。',
      ownerName: '季節の台所',
      ownerBio: '四季を味わうシンプルな献立。',
      imageUrl:
          'https://images.unsplash.com/photo-1625943555419-56a2cb596640?auto=format&fit=crop&w=1200&q=80',
      ingredients: const [
        IngredientItem(name: 'なす', quantity: '4', unit: '本'),
        IngredientItem(name: 'しょうが', quantity: '1', unit: '片'),
        IngredientItem(name: '青ねぎ', quantity: '2', unit: '本'),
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
    if (!_acquiredIds.contains(publicId)) _acquiredIds.add(publicId);
  }

  @override
  Future<void> forkRecipe(String publicId,
      {required String idempotencyKey}) async {
    final listing = await fetchListing(publicId);
    if (_acquiredIds.contains(publicId)) return;
    if (_pointBalance < listing.forkCost) {
      throw StateError('forkに必要なポイントが不足しています。');
    }
    _pointBalance -= listing.forkCost;
    _acquiredIds.add(publicId);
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
      (await fetchListings())
          .where((item) => _acquiredIds.contains(item.publicId))
          .toList();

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
