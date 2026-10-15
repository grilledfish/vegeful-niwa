import 'package:flutter_test/flutter_test.dart';
import 'package:vegeful_recipe_market/features/market/data/demo_market_repository.dart';
import 'package:vegeful_recipe_market/features/market/domain/market_models.dart';

void main() {
  test('取得を再送しても履歴は重複しない', () async {
    final repository = DemoMarketRepository();
    await repository.acquire('recipe-tomato-001',
        idempotencyKey: 'same-operation');
    await repository.acquire('recipe-tomato-001',
        idempotencyKey: 'same-operation');
    final acquired = await repository.fetchAcquisitions();
    expect(acquired, hasLength(1));
    expect(acquired.single.isAcquired, isTrue);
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
    await repository.forkRecipe('recipe-tomato-001',
        idempotencyKey: 'fork-operation');
    await repository.forkRecipe('recipe-tomato-001',
        idempotencyKey: 'fork-operation');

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

  test('手動投票は1pt消費し票数と投票済み状態を更新する', () async {
    final repository = DemoMarketRepository();
    final before = await repository.fetchPointBalance();
    await repository.manualVote('recipe-pumpkin-002',
        idempotencyKey: 'vote-operation');

    final listing = await repository.fetchListing('recipe-pumpkin-002');
    expect(await repository.fetchPointBalance(), before - 1);
    expect(listing.voteCount, 1);
    expect(listing.hasManualVoted, isTrue);
    expect(
        () => repository.manualVote('recipe-pumpkin-002',
            idempotencyKey: 'another-operation'),
        throwsA(isA<StateError>()));
  });
}
