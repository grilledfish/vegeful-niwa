import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/providers.dart';
import '../../../core/widgets/async_value_view.dart';
import '../../market/domain/market_models.dart';
import '../../market/presentation/widgets/recipe_image.dart';

class AcquisitionsScreen extends ConsumerWidget {
  const AcquisitionsScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final items = ref.watch(acquisitionsProvider);
    return Scaffold(
      appBar: AppBar(
          title: const Text('fork済みレシピ',
              style: TextStyle(fontWeight: FontWeight.bold))),
      body: AsyncValueView(
        value: items,
        onRetry: () => ref.invalidate(acquisitionsProvider),
        data: (values) => values.isEmpty
            ? const Center(
                child: Padding(
                    padding: EdgeInsets.all(28),
                    child: Column(mainAxisSize: MainAxisSize.min, children: [
                      Icon(Icons.bookmark_border, size: 56),
                      SizedBox(height: 14),
                      Text('forkしたレシピはまだありません',
                          style: TextStyle(
                              fontSize: 18, fontWeight: FontWeight.bold)),
                      SizedBox(height: 6),
                      Text('マーケットからレシピをforkすると編集できます',
                          textAlign: TextAlign.center)
                    ])))
            : RefreshIndicator(
                onRefresh: () => ref.refresh(acquisitionsProvider.future),
                child: ListView.separated(
                    padding: const EdgeInsets.all(16),
                    itemCount: values.length,
                    separatorBuilder: (_, __) => const SizedBox(height: 14),
                    itemBuilder: (_, index) =>
                        _ForkedRecipeCard(item: values[index]))),
      ),
    );
  }
}

class _ForkedRecipeCard extends StatelessWidget {
  const _ForkedRecipeCard({required this.item});

  final RecipeListing item;

  @override
  Widget build(BuildContext context) => Card(
        clipBehavior: Clip.antiAlias,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            AspectRatio(
              aspectRatio: 16 / 9,
              child: RecipeImage(source: item.imageUrl),
            ),
            Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(item.title,
                      style: const TextStyle(
                          fontSize: 18, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 6),
                  Text('${item.ingredients.length}材料'),
                  const SizedBox(height: 12),
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton.icon(
                      onPressed: () =>
                          context.push('/acquisitions/${item.publicId}/edit'),
                      icon: const Icon(Icons.edit_outlined),
                      label: const Text('レシピを編集'),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      );
}
