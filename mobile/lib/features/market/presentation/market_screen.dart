import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/providers.dart';
import '../../../core/widgets/async_value_view.dart';
import '../domain/market_models.dart';
import 'widgets/recipe_image.dart';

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
                  itemCount: items.length + 2,
                  itemBuilder: (context, index) => index == 0
                      ? const _MarketIntro()
                      : index == 1
                          ? const _DiscoverySections()
                          : Padding(
                              padding: const EdgeInsets.only(top: 14),
                              child: RecipeCard(item: items[index - 2])),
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
              child: RecipeImage(source: item.imageUrl, fit: BoxFit.cover),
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
                    if (item.averageRating != null) ...[
                      const SizedBox(height: 8),
                      Text(
                        '★${item.averageRating}（${item.ratingCount}人）',
                        semanticsLabel:
                            '平均星${item.averageRating}、${item.ratingCount}人が評価',
                        style: const TextStyle(fontWeight: FontWeight.w600),
                      ),
                    ],
                  ]),
            ),
          ]),
        ),
      );
}

class _DiscoverySections extends ConsumerWidget {
  const _DiscoverySections();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final rankings = ref.watch(recipeRankingsProvider);
    final recommendations = ref.watch(recipeRecommendationsProvider);
    return Padding(
      padding: const EdgeInsets.only(top: 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('ランキング TOP20', style: Theme.of(context).textTheme.titleLarge),
          const Text('全期間の星評価ランキング'),
          const SizedBox(height: 8),
          rankings.when(
            loading: () => const LinearProgressIndicator(),
            error: (_, __) => TextButton.icon(
              onPressed: () => ref.invalidate(recipeRankingsProvider),
              icon: const Icon(Icons.refresh),
              label: const Text('ランキングを再読み込み'),
            ),
            data: (items) => _RankingList(items: items),
          ),
          const SizedBox(height: 22),
          Text('あなたへのおすすめ', style: Theme.of(context).textTheme.titleLarge),
          const Text('星評価を参考にした候補です。アレルギー・栄養適合を保証するものではありません。'),
          const SizedBox(height: 8),
          recommendations.when(
            loading: () => const LinearProgressIndicator(),
            error: (_, __) => TextButton.icon(
              onPressed: () => ref.invalidate(recipeRecommendationsProvider),
              icon: const Icon(Icons.refresh),
              label: const Text('おすすめを再読み込み'),
            ),
            data: (items) => items.isEmpty
                ? const Text('現在おすすめできるレシピはありません。')
                : Column(
                    children: items
                        .take(3)
                        .map((item) => ListTile(
                              contentPadding: EdgeInsets.zero,
                              leading: const Icon(Icons.auto_awesome),
                              title: Text(item.listing.title),
                              subtitle: Text(item.reason),
                              trailing: const Icon(Icons.chevron_right),
                              onTap: () => context
                                  .push('/market/${item.listing.publicId}'),
                            ))
                        .toList(growable: false),
                  ),
          ),
          const Divider(height: 34),
          Text('公開レシピ', style: Theme.of(context).textTheme.titleLarge),
        ],
      ),
    );
  }
}

class _RankingList extends StatelessWidget {
  const _RankingList({required this.items});
  final List<RecipeRanking> items;

  @override
  Widget build(BuildContext context) => items.isEmpty
      ? const Text('評価済みのレシピはまだありません。')
      : Column(
          children: items
              .take(5)
              .map((item) => ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: CircleAvatar(child: Text('${item.rank}')),
                    title: Text(item.listing.title),
                    subtitle: Text(
                        '★${item.listing.averageRating ?? '--'}（${item.listing.ratingCount}人）'),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () =>
                        context.push('/market/${item.listing.publicId}'),
                  ))
              .toList(growable: false),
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
