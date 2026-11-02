import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:uuid/uuid.dart';

import '../../../core/providers.dart';
import '../../../core/widgets/async_value_view.dart';
import '../domain/market_models.dart';
import 'widgets/recipe_image.dart';

class RecipeDetailScreen extends ConsumerStatefulWidget {
  const RecipeDetailScreen({required this.publicId, super.key});
  final String publicId;
  @override
  ConsumerState<RecipeDetailScreen> createState() => _RecipeDetailScreenState();
}

class _RecipeDetailScreenState extends ConsumerState<RecipeDetailScreen> {
  bool _acquiring = false;
  bool _savingRating = false;
  bool _ratingInitialized = false;
  int? _selectedRating;
  String? _ratingOperationKey;
  String? _cancelOperationKey;

  Future<void> _acquire() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('このレシピをforkしますか？'),
        content: Text(
          '${ref.read(listingProvider(widget.publicId)).valueOrNull?.forkCost ?? 5}ptを消費し、元作者へ${ref.read(listingProvider(widget.publicId)).valueOrNull?.authorIncentive ?? 5}ptを付与します。',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('キャンセル'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('forkする'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    setState(() => _acquiring = true);
    try {
      await ref
          .read(marketRepositoryProvider)
          .forkRecipe(widget.publicId, idempotencyKey: const Uuid().v4());
      ref.invalidate(listingProvider(widget.publicId));
      ref.invalidate(marketListingsProvider);
      ref.invalidate(acquisitionsProvider);
      if (mounted) {
        await showDialog<void>(
          context: context,
          builder: (context) => AlertDialog(
            icon: const Icon(
              Icons.check_circle,
              size: 48,
              color: Color(0xFF236A4A),
            ),
            title: const Text('forkしました'),
            content: const Text(
              '「取得済み」からいつでも確認できます。',
              textAlign: TextAlign.center,
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(context),
                child: const Text('閉じる'),
              ),
            ],
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _acquiring = false);
    }
  }

  Future<void> _saveRating() async {
    final item = ref.read(listingProvider(widget.publicId)).valueOrNull;
    if (item == null || !item.isAcquired) return;
    final rating = _selectedRating;
    if (rating == null) return;
    setState(() => _savingRating = true);
    _ratingOperationKey ??= const Uuid().v4();
    try {
      await ref
          .read(marketRepositoryProvider)
          .rateRecipe(
            widget.publicId,
            rating,
            idempotencyKey: _ratingOperationKey!,
          );
      _ratingOperationKey = null;
      _invalidateRatingData();
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(const SnackBar(content: Text('星評価を保存しました。')));
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text('評価を保存できませんでした。$error')));
      }
    } finally {
      if (mounted) setState(() => _savingRating = false);
    }
  }

  Future<void> _cancelRating() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('評価を取り消しますか？'),
        content: const Text('初回評価で使用した1ptは返金されず、作者への付与も取り消されません。'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('戻る'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('評価を取り消す'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    setState(() => _savingRating = true);
    _cancelOperationKey ??= const Uuid().v4();
    try {
      await ref
          .read(marketRepositoryProvider)
          .cancelRating(widget.publicId, idempotencyKey: _cancelOperationKey!);
      _cancelOperationKey = null;
      _ratingOperationKey = null;
      setState(() => _selectedRating = null);
      _invalidateRatingData();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text('評価を取り消せませんでした。$error')));
      }
    } finally {
      if (mounted) setState(() => _savingRating = false);
    }
  }

  void _invalidateRatingData() {
    ref.invalidate(listingProvider(widget.publicId));
    ref.invalidate(marketListingsProvider);
    ref.invalidate(recipeRankingsProvider);
    ref.invalidate(recipeRecommendationsProvider);
    ref.invalidate(pointBalanceProvider);
    ref.invalidate(pointLedgerProvider);
  }

  void _selectRating(int rating) {
    setState(() {
      _selectedRating = rating;
      _ratingOperationKey = null;
    });
  }

  Widget _ratingPanel(BuildContext context, RecipeListing item) {
    if (!_ratingInitialized) {
      _selectedRating = item.myRating;
      _ratingInitialized = true;
    }
    final selected = _selectedRating ?? 0;
    return Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('5段階評価', style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 8),
            Text(
              item.averageRating == null
                  ? 'まだ評価はありません'
                  : '平均 ★${item.averageRating}（${item.ratingCount}人）',
              style: const TextStyle(fontWeight: FontWeight.bold),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 2,
              children: [
                for (var star = 1; star <= 5; star++)
                  Semantics(
                    button: true,
                    selected: selected == star,
                    label: '$starつ星を選択',
                    child: IconButton(
                      tooltip: '$starつ星',
                      onPressed: _savingRating || !item.isAcquired
                          ? null
                          : () => _selectRating(star),
                      iconSize: 34,
                      icon: Icon(
                        star <= selected ? Icons.star : Icons.star_border,
                      ),
                    ),
                  ),
              ],
            ),
            Text(
              selected == 0
                  ? '星を1〜5から選んでください'
                  : '自分の評価 ${'★' * selected}${'☆' * (5 - selected)}',
            ),
            const SizedBox(height: 12),
            Text(
              !item.isAcquired
                  ? '対象レシピを使った注文の決済・購入完了後に評価できます。forkだけでは評価できません。'
                  : item.consumptionRequired
                  ? '初回評価に1pt使用します。星3以上で作者に1pt付与されます。'
                  : '変更時の追加ポイント消費はありません。',
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 10,
              runSpacing: 8,
              children: [
                FilledButton.icon(
                  onPressed: _savingRating || !item.isAcquired || selected == 0
                      ? null
                      : _saveRating,
                  icon: const Icon(Icons.star_outline),
                  label: Text(_savingRating ? '保存中…' : '評価を保存'),
                ),
                if (item.myRating != null)
                  TextButton(
                    onPressed: _savingRating ? null : _cancelRating,
                    child: const Text('評価を取り消す'),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final listing = ref.watch(listingProvider(widget.publicId));
    return Scaffold(
      body: AsyncValueView(
        value: listing,
        onRetry: () => ref.invalidate(listingProvider(widget.publicId)),
        data: (item) => CustomScrollView(
          slivers: [
            SliverAppBar(
              expandedHeight: 280,
              pinned: true,
              flexibleSpace: FlexibleSpaceBar(
                background: RecipeImage(
                  source: item.imageUrl,
                  fit: BoxFit.cover,
                ),
              ),
              actions: [
                IconButton(
                  onPressed: () => ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(content: Text('共有リンクをコピーしました（デモ）')),
                  ),
                  tooltip: '共有',
                  icon: const Icon(Icons.share_outlined),
                ),
              ],
            ),
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(20, 22, 20, 120),
              sliver: SliverList.list(
                children: [
                  if (item.isAcquired)
                    const Align(
                      alignment: Alignment.centerLeft,
                      child: Chip(
                        avatar: Icon(Icons.check_circle_outline, size: 18),
                        label: Text('取得済み'),
                      ),
                    ),
                  Text(
                    item.title,
                    style: Theme.of(context).textTheme.headlineSmall
                        ?.copyWith(fontWeight: FontWeight.bold),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    '公開日 ${DateFormat('yyyy年M月d日').format(item.publishedAt)}',
                    style: TextStyle(color: Colors.grey.shade700),
                  ),
                  const SizedBox(height: 18),
                  _ratingPanel(context, item),
                  const SizedBox(height: 18),
                  Text(
                    item.description,
                    style: const TextStyle(fontSize: 16, height: 1.7),
                  ),
                  const SizedBox(height: 28),
                  Text(
                    '材料',
                    style: Theme.of(context).textTheme.titleLarge
                        ?.copyWith(fontWeight: FontWeight.bold),
                  ),
                  const SizedBox(height: 10),
                  ...item.ingredients.map(
                    (ingredient) => Semantics(
                      label:
                          '${ingredient.name} ${ingredient.quantity}${ingredient.unit}',
                      child: Padding(
                        padding: const EdgeInsets.symmetric(vertical: 10),
                        child: Row(
                          children: [
                            Expanded(child: Text(ingredient.name)),
                            Text(
                              '${ingredient.quantity}${ingredient.unit}',
                              style: const TextStyle(
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                  const Divider(height: 36),
                  Text(
                    '出品者',
                    style: Theme.of(context).textTheme.titleLarge
                        ?.copyWith(fontWeight: FontWeight.bold),
                  ),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const CircleAvatar(child: Icon(Icons.person)),
                    title: Text(item.ownerName),
                    subtitle: Text(item.ownerBio),
                    trailing: const Icon(Icons.chevron_right),
                  ),
                  const Divider(height: 36),
                  TextButton.icon(
                    onPressed: () =>
                        context.push('/market/${item.publicId}/report'),
                    icon: const Icon(Icons.flag_outlined),
                    label: const Text('この出品を申告する'),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
      bottomNavigationBar: listing.valueOrNull == null
          ? null
          : SafeArea(
              minimum: const EdgeInsets.all(16),
              child: ElevatedButton.icon(
                onPressed: _acquiring || listing.value!.isAcquired
                    ? null
                    : _acquire,
                icon: Icon(
                  listing.value!.isAcquired
                      ? Icons.check
                      : Icons.download_outlined,
                ),
                label: Text(
                  _acquiring
                      ? '取得しています…'
                      : listing.value!.isAcquired
                      ? '取得済み'
                      : '${listing.value!.forkCost}ptでforkする',
                ),
              ),
            ),
    );
  }
}
