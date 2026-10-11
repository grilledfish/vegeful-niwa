import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/providers.dart';
import '../../../core/widgets/async_value_view.dart';
import '../domain/market_models.dart';

class MarketScreen extends ConsumerWidget {
  const MarketScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final listings = ref.watch(marketListingsProvider);
    return Scaffold(
      appBar: AppBar(
        title: const Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('レシピマーケット', style: TextStyle(fontWeight: FontWeight.bold)),
              Text('旬のおいしさを見つけよう',
                  style:
                      TextStyle(fontSize: 12, fontWeight: FontWeight.normal)),
            ]),
        actions: [
          IconButton(
              onPressed: () => ref.invalidate(marketListingsProvider),
              tooltip: '再読み込み',
              icon: const Icon(Icons.refresh))
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(marketListingsProvider.future),
        child: AsyncValueView(
          value: listings,
          onRetry: () => ref.invalidate(marketListingsProvider),
          data: (items) => items.isEmpty
              ? const _EmptyMarket()
              : ListView.builder(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
                  itemCount: items.length + 1,
                  itemBuilder: (context, index) => index == 0
                      ? const _MarketIntro()
                      : Padding(
                          padding: const EdgeInsets.only(top: 14),
                          child: RecipeCard(item: items[index - 1])),
                ),
        ),
      ),
    );
  }
}

class _MarketIntro extends StatelessWidget {
  const _MarketIntro();
  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(20),
        decoration: BoxDecoration(
            color: const Color(0xFF236A4A),
            borderRadius: BorderRadius.circular(22)),
        child: const Row(children: [
          Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                Text('すべて無料で取得できます',
                    style: TextStyle(
                        color: Colors.white,
                        fontSize: 18,
                        fontWeight: FontWeight.bold)),
                SizedBox(height: 6),
                Text('ポイントは消費されません',
                    style: TextStyle(color: Color(0xFFD9EEE2))),
              ])),
          Icon(Icons.eco_outlined, size: 54, color: Color(0xFFAED9B8)),
        ]),
      );
}

class RecipeCard extends StatelessWidget {
  const RecipeCard({required this.item, super.key});
  final RecipeListing item;

  @override
  Widget build(BuildContext context) => Card(
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () => context.push('/market/${item.publicId}'),
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            AspectRatio(
              aspectRatio: 16 / 9,
              child: CachedNetworkImage(
                imageUrl: item.imageUrl,
                fit: BoxFit.cover,
                placeholder: (_, __) => const ColoredBox(
                    color: Color(0xFFE8EEE8),
                    child: Center(child: CircularProgressIndicator())),
                errorWidget: (_, __, ___) => const ColoredBox(
                    color: Color(0xFFE8EEE8),
                    child: Icon(Icons.restaurant, size: 50)),
              ),
            ),
            Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(children: [
                      Expanded(
                          child: Text(item.title,
                              style: const TextStyle(
                                  fontSize: 19, fontWeight: FontWeight.bold))),
                      if (item.isAcquired)
                        const Chip(
                            avatar: Icon(Icons.check, size: 16),
                            label: Text('取得済み')),
                    ]),
                    const SizedBox(height: 7),
                    Text(item.description,
                        maxLines: 2, overflow: TextOverflow.ellipsis),
                    const SizedBox(height: 12),
                    Row(children: [
                      const Icon(Icons.person_outline, size: 17),
                      const SizedBox(width: 5),
                      Text(item.ownerName)
                    ]),
                  ]),
            ),
          ]),
        ),
      );
}

class _EmptyMarket extends StatelessWidget {
  const _EmptyMarket();
  @override
  Widget build(BuildContext context) => ListView(
        children: const [
          SizedBox(height: 150),
          Icon(Icons.eco_outlined, size: 56),
          SizedBox(height: 16),
          Center(child: Text('公開中のレシピはありません'))
        ],
      );
}

