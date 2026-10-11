import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:uuid/uuid.dart';

import '../../../core/providers.dart';
import '../../../core/widgets/async_value_view.dart';

class RecipeDetailScreen extends ConsumerStatefulWidget {
  const RecipeDetailScreen({required this.publicId, super.key});
  final String publicId;
  @override
  ConsumerState<RecipeDetailScreen> createState() => _RecipeDetailScreenState();
}

class _RecipeDetailScreenState extends ConsumerState<RecipeDetailScreen> {
  bool _acquiring = false;

  Future<void> _acquire() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('このレシピを取得しますか？'),
        content: const Text('取得は無料です。ポイントは消費されません。取得時点の内容が保存されます。'),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('キャンセル')),
          FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('無料で取得')),
        ],
      ),
    );
    if (confirmed != true) return;
    setState(() => _acquiring = true);
    try {
      await ref
          .read(marketRepositoryProvider)
          .acquire(widget.publicId, idempotencyKey: const Uuid().v4());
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
            title: const Text('取得しました'),
            content: const Text(
              '「取得済み」からいつでも確認できます。',
              textAlign: TextAlign.center,
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(context),
                child: const Text('閉じる'),
              )
            ],
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _acquiring = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final listing = ref.watch(listingProvider(widget.publicId));
    return Scaffold(
      body: AsyncValueView(
        value: listing,
        onRetry: () => ref.invalidate(listingProvider(widget.publicId)),
        data: (item) => CustomScrollView(slivers: [
          SliverAppBar(
            expandedHeight: 280,
            pinned: true,
            flexibleSpace: FlexibleSpaceBar(
                background: CachedNetworkImage(
                    imageUrl: item.imageUrl,
                    fit: BoxFit.cover,
                    errorWidget: (_, __, ___) => const ColoredBox(
                        color: Color(0xFFE8EEE8),
                        child: Icon(Icons.restaurant, size: 64)))),
            actions: [
              IconButton(
                  onPressed: () => ScaffoldMessenger.of(context).showSnackBar(
                      const SnackBar(content: Text('共有リンクをコピーしました（デモ）'))),
                  tooltip: '共有',
                  icon: const Icon(Icons.share_outlined))
            ],
          ),
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(20, 22, 20, 120),
            sliver: SliverList.list(children: [
              if (item.isAcquired)
                const Align(
                    alignment: Alignment.centerLeft,
                    child: Chip(
                        avatar: Icon(Icons.check_circle_outline, size: 18),
                        label: Text('取得済み'))),
              Text(item.title,
                  style: Theme.of(context)
                      .textTheme
                      .headlineSmall
                      ?.copyWith(fontWeight: FontWeight.bold)),
              const SizedBox(height: 8),
              Text('公開日 ${DateFormat('yyyy年M月d日').format(item.publishedAt)}',
                  style: TextStyle(color: Colors.grey.shade700)),
              const SizedBox(height: 18),
              Text(item.description,
                  style: const TextStyle(fontSize: 16, height: 1.7)),
              const SizedBox(height: 28),
              Text('材料',
                  style: Theme.of(context)
                      .textTheme
                      .titleLarge
                      ?.copyWith(fontWeight: FontWeight.bold)),
              const SizedBox(height: 10),
              ...item.ingredients.map((ingredient) => Semantics(
                    label:
                        '${ingredient.name} ${ingredient.quantity}${ingredient.unit}',
                    child: Padding(
                      padding: const EdgeInsets.symmetric(vertical: 10),
                      child: Row(children: [
                        Expanded(child: Text(ingredient.name)),
                        Text('${ingredient.quantity}${ingredient.unit}',
                            style: const TextStyle(fontWeight: FontWeight.w600))
                      ]),
                    ),
                  )),
              const Divider(height: 36),
              Text('出品者',
                  style: Theme.of(context)
                      .textTheme
                      .titleLarge
                      ?.copyWith(fontWeight: FontWeight.bold)),
              ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: const CircleAvatar(child: Icon(Icons.person)),
                  title: Text(item.ownerName),
                  subtitle: Text(item.ownerBio),
                  trailing: const Icon(Icons.chevron_right)),
              const Divider(height: 36),
              TextButton.icon(
                  onPressed: () =>
                      context.push('/market/${item.publicId}/report'),
                  icon: const Icon(Icons.flag_outlined),
                  label: const Text('この出品を申告する')),
            ]),
          ),
        ]),
      ),
      bottomNavigationBar: listing.valueOrNull == null
          ? null
          : SafeArea(
              minimum: const EdgeInsets.all(16),
              child: ElevatedButton.icon(
                onPressed:
                    _acquiring || listing.value!.isAcquired ? null : _acquire,
                icon: Icon(listing.value!.isAcquired
                    ? Icons.check
                    : Icons.download_outlined),
                label: Text(_acquiring
                    ? '取得しています…'
                    : listing.value!.isAcquired
                        ? '取得済み'
                        : '無料で取得する'),
              ),
            ),
    );
  }
}

