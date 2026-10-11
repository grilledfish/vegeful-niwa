import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../../../core/widgets/async_value_view.dart';
import '../../market/presentation/market_screen.dart';

class AcquisitionsScreen extends ConsumerWidget {
  const AcquisitionsScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final items = ref.watch(acquisitionsProvider);
    return Scaffold(
      appBar: AppBar(
          title: const Text('取得済みレシピ',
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
                      Text('取得したレシピはまだありません',
                          style: TextStyle(
                              fontSize: 18, fontWeight: FontWeight.bold)),
                      SizedBox(height: 6),
                      Text('マーケットから無料で取得できます', textAlign: TextAlign.center)
                    ])))
            : RefreshIndicator(
                onRefresh: () => ref.refresh(acquisitionsProvider.future),
                child: ListView.separated(
                    padding: const EdgeInsets.all(16),
                    itemCount: values.length,
                    separatorBuilder: (_, __) => const SizedBox(height: 14),
                    itemBuilder: (_, index) =>
                        RecipeCard(item: values[index]))),
      ),
    );
  }
}
