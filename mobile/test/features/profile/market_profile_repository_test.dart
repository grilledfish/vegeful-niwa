import 'package:flutter_test/flutter_test.dart';
import 'package:vegeful_recipe_market/features/profile/data/market_profile_repository.dart';

void main() {
  test('demo repository saves and reloads a market profile', () async {
    final repository = DemoMarketProfileRepository();

    expect(await repository.fetch(), isNull);
    await repository.save(
      displayName: ' にわ みどり ',
      bio: ' 旬の野菜レシピ ',
    );

    final profile = await repository.fetch();
    expect(profile?.displayName, 'にわ みどり');
    expect(profile?.bio, '旬の野菜レシピ');
  });

  test('demo repository rejects an empty display name', () async {
    final repository = DemoMarketProfileRepository();

    expect(
      () => repository.save(displayName: '   '),
      throwsA(isA<FormatException>()),
    );
  });
}
