import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:vegeful_recipe_market/core/providers.dart';
import 'package:vegeful_recipe_market/features/acquisitions/presentation/forked_recipe_edit_screen.dart';
import 'package:vegeful_recipe_market/features/market/data/demo_market_repository.dart';

void main() {
  for (final publicId in const [
    'recipe-tomato-001',
    'recipe-pumpkin-002',
    'recipe-aubergine-003',
  ]) {
    testWidgets('$publicId の上部・下部テキストを編集して保存できる', (tester) async {
      final repository = DemoMarketRepository();
      final acquire = repository.acquire(
        publicId,
        idempotencyKey: 'widget-$publicId',
      );
      await tester.pump(const Duration(milliseconds: 700));
      await tester.pump(const Duration(milliseconds: 500));
      await acquire;

      await tester.pumpWidget(
        ProviderScope(
          overrides: [marketRepositoryProvider.overrideWithValue(repository)],
          child: MaterialApp(
            home: ForkedRecipeEditScreen(publicId: publicId),
          ),
        ),
      );
      await tester.pumpAndSettle();

      final titleField = find.byKey(const ValueKey('fork-title-field'));
      await tester.enterText(titleField, '編集済み $publicId');

      final forkedBefore = await repository.fetchForkedRecipe(publicId);
      final lastIngredientField = find.byKey(
        ValueKey('ingredient-name-${forkedBefore.ingredients.length - 1}'),
      );
      await tester.scrollUntilVisible(
        lastIngredientField,
        300,
        scrollable: find.byType(Scrollable).first,
      );
      await tester.enterText(lastIngredientField, '編集した材料');

      final saveButton = find.byKey(const ValueKey('fork-save-button'));
      await tester.scrollUntilVisible(
        saveButton,
        300,
        scrollable: find.byType(Scrollable).first,
      );
      await tester.tap(saveButton);
      await tester.pumpAndSettle();

      final edited = await repository.fetchForkedRecipe(publicId);
      expect(edited.title, '編集済み $publicId');
      expect(edited.ingredients.last.name, '編集した材料');
    });
  }
}
