import 'package:flutter_test/flutter_test.dart';
import 'package:vegeful_recipe_market/features/market/data/demo_market_repository.dart';
import 'package:vegeful_recipe_market/features/market/domain/market_models.dart';

void main() {
  test('取得を再送しても履歴は重複しない', () async {
    final repository = DemoMarketRepository();
    await repository.acquire(
      'recipe-tomato-001',
      idempotencyKey: 'same-operation',
    );
    await repository.acquire(
      'recipe-tomato-001',
      idempotencyKey: 'same-operation',
    );
    final acquired = await repository.fetchAcquisitions();
    expect(acquired, hasLength(1));
    expect(acquired.single.isAcquired, isTrue);
    expect(
      (await repository.fetchListing('recipe-tomato-001')).isAcquired,
      isFalse,
    );
  });

  test('公開レシピには材料が含まれる', () async {
    final repository = DemoMarketRepository();
    final listings = await repository.fetchListings();
    expect(listings, isNotEmpty);
    expect(listings.first.ingredients, isNotEmpty);
  });

  test('forkは5pt消費し同じレシピを重複forkしない', () async {
    final repository = DemoMarketRepository();
    final before = await repository.fetchPointBalance();
    await repository.forkRecipe(
      'recipe-tomato-001',
      idempotencyKey: 'fork-operation',
    );
    await repository.forkRecipe(
      'recipe-tomato-001',
      idempotencyKey: 'fork-operation',
    );

    expect(await repository.fetchPointBalance(), before - 5);
    expect(await repository.fetchAcquisitions(), hasLength(1));
  });

  test('forkしたレシピは編集でき、元の公開レシピは変更されない', () async {
    final repository = DemoMarketRepository();
    const publicId = 'recipe-tomato-001';
    final sourceBefore = await repository.fetchListing(publicId);

    await repository.forkRecipe(publicId, idempotencyKey: 'fork-for-edit');
    await repository.updateForkedRecipe(
      publicId,
      title: '自分用トマトスムージー',
      description: '甘さを控えた自分用アレンジ',
      ingredients: const [
        IngredientItem(name: '完熟トマト', quantity: '2', unit: '個'),
        IngredientItem(name: '無糖ヨーグルト', quantity: '100', unit: 'g'),
      ],
    );

    final edited = await repository.fetchForkedRecipe(publicId);
    final sourceAfter = await repository.fetchListing(publicId);
    expect(edited.title, '自分用トマトスムージー');
    expect(edited.ingredients, hasLength(2));
    expect(sourceAfter.title, sourceBefore.title);
    expect(sourceAfter.ingredients, sourceBefore.ingredients);
  });

  test('購入完了後の星評価は初回だけ1pt消費し変更時に追加消費しない', () async {
    final repository = DemoMarketRepository();
    await repository.forkRecipe(
      'recipe-pumpkin-002',
      idempotencyKey: 'purchase-before-rating',
    );
    repository.completePaidPurchaseForTesting('recipe-pumpkin-002');
    final before = await repository.fetchPointBalance();
    await repository.rateRecipe(
      'recipe-pumpkin-002',
      2,
      idempotencyKey: 'rating-operation',
    );
    await repository.rateRecipe(
      'recipe-pumpkin-002',
      4,
      idempotencyKey: 'rating-change',
    );

    final listing = await repository.fetchListing('recipe-pumpkin-002');
    expect(await repository.fetchPointBalance(), before - 1);
    expect(listing.myRating, 4);
    expect(listing.ratingCount, 17);
    expect(listing.consumptionRequired, isFalse);
  });

  test('評価取消後の再評価でもポイントを追加消費しない', () async {
    final repository = DemoMarketRepository();
    await repository.forkRecipe(
      'recipe-aubergine-003',
      idempotencyKey: 'purchase-before-rerating',
    );
    repository.completePaidPurchaseForTesting('recipe-aubergine-003');
    final before = await repository.fetchPointBalance();
    await repository.rateRecipe(
      'recipe-aubergine-003',
      5,
      idempotencyKey: 'first-rating',
    );
    await repository.cancelRating(
      'recipe-aubergine-003',
      idempotencyKey: 'cancel-rating',
    );
    expect(
      (await repository.fetchListing('recipe-aubergine-003')).myRating,
      isNull,
    );
    await repository.rateRecipe(
      'recipe-aubergine-003',
      3,
      idempotencyKey: 'rerating',
    );
    expect(await repository.fetchPointBalance(), before - 1);
  });

  test('forkしてクレジット引き落とし済みでも購入完了前は評価できない', () async {
    final repository = DemoMarketRepository();
    await repository.forkRecipe(
      'recipe-tomato-001',
      idempotencyKey: 'fork-without-completed-purchase',
    );

    expect(
      () => repository.rateRecipe(
        'recipe-tomato-001',
        4,
        idempotencyKey: 'rating-without-purchase',
      ),
      throwsA(isA<StateError>()),
    );
    expect(
      (await repository.fetchListing('recipe-tomato-001')).myRating,
      isNull,
    );

    repository.completePaidPurchaseForTesting('recipe-tomato-001');
    await repository.rateRecipe(
      'recipe-tomato-001',
      4,
      idempotencyKey: 'rating-after-completed-purchase',
    );
    expect((await repository.fetchListing('recipe-tomato-001')).myRating, 4);
  });

  test('ランキングとおすすめは星評価モデルを返す', () async {
    final repository = DemoMarketRepository();
    final rankings = await repository.fetchRankings();
    final recommendations = await repository.fetchRecommendations();
    expect(rankings.first.rank, 1);
    expect(rankings.first.listing.averageRating, isNotNull);
    expect(recommendations, isNotEmpty);
  });
}
