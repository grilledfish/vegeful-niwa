import 'package:flutter_test/flutter_test.dart';
import 'package:vegeful_recipe_market/features/market/data/demo_market_repository.dart';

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
}
