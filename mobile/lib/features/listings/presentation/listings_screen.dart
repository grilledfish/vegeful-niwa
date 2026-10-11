import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/providers.dart';
import '../../../core/widgets/async_value_view.dart';
import '../../market/domain/market_models.dart';

class ListingsScreen extends ConsumerWidget {
  const ListingsScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final listings = ref.watch(myListingsProvider);
    return Scaffold(
      appBar: AppBar(
          title: const Text('出品管理',
              style: TextStyle(fontWeight: FontWeight.bold))),
      floatingActionButton: FloatingActionButton.extended(
          onPressed: () => context.push('/listing/new'),
          icon: const Icon(Icons.add),
          label: const Text('新しく出品')),
      body: AsyncValueView(
        value: listings,
        onRetry: () => ref.invalidate(myListingsProvider),
        data: (items) => ListView.separated(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
          itemCount: items.length,
          separatorBuilder: (_, __) => const SizedBox(height: 10),
          itemBuilder: (context, index) => _ListingCard(item: items[index]),
        ),
      ),
    );
  }
}

class _ListingCard extends StatelessWidget {
  const _ListingCard({required this.item});
  final MyListing item;
  @override
  Widget build(BuildContext context) {
    final attention = item.status == ListingStatus.changesRequested ||
        item.status == ListingStatus.suspended;
    return Card(
      child: InkWell(
        borderRadius: BorderRadius.circular(20),
        onTap: () => context.push('/listing/${item.publicId}', extra: item),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Expanded(
                  child: Text(item.title,
                      style: const TextStyle(
                          fontSize: 17, fontWeight: FontWeight.bold))),
              Chip(
                  avatar: Icon(attention ? Icons.error_outline : Icons.circle,
                      size: 15),
                  label: Text(item.status.label)),
            ]),
            Text('更新 ${DateFormat('yyyy/M/d').format(item.updatedAt)}',
                style: TextStyle(color: Colors.grey.shade700, fontSize: 13)),
            if (item.reviewMessage != null) ...[
              const SizedBox(height: 10),
              Text(item.reviewMessage!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error))
            ],
          ]),
        ),
      ),
    );
  }
}

class ListingDetailScreen extends StatelessWidget {
  const ListingDetailScreen({required this.item, super.key});
  final MyListing item;
  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('出品詳細')),
        body: ListView(padding: const EdgeInsets.all(20), children: [
          Text(item.title,
              style: Theme.of(context)
                  .textTheme
                  .headlineSmall
                  ?.copyWith(fontWeight: FontWeight.bold)),
          const SizedBox(height: 12),
          Align(
              alignment: Alignment.centerLeft,
              child: Chip(label: Text(item.status.label))),
          if (item.reviewMessage != null)
            Card(
                color: const Color(0xFFFFECE5),
                child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Icon(Icons.info_outline),
                          const SizedBox(width: 10),
                          Expanded(child: Text(item.reviewMessage!))
                        ]))),
          const SizedBox(height: 20),
          const _ProgressRow(
              icon: Icons.edit_outlined,
              title: '出品情報',
              subtitle: '題名・紹介文を登録済み',
              done: true),
          const _ProgressRow(
              icon: Icons.gavel_outlined,
              title: '権利・公開条件への同意',
              subtitle: '2026年10月3日に同意',
              done: true),
          const _ProgressRow(
              icon: Icons.photo_library_outlined,
              title: '画像',
              subtitle: '主画像を含む3枚',
              done: true),
          const SizedBox(height: 24),
          if (item.status == ListingStatus.changesRequested)
            ElevatedButton.icon(
                onPressed: () => context.push('/listing/edit'),
                icon: const Icon(Icons.edit),
                label: const Text('修正する')),
          if (item.status == ListingStatus.draft)
            ElevatedButton.icon(
                onPressed: () => context.push('/listing/edit'),
                icon: const Icon(Icons.edit),
                label: const Text('編集を続ける')),
          if (item.status == ListingStatus.published)
            OutlinedButton.icon(
                onPressed: () {},
                icon: const Icon(Icons.share),
                label: const Text('公開リンクを共有')),
        ]),
      );
}

class _ProgressRow extends StatelessWidget {
  const _ProgressRow(
      {required this.icon,
      required this.title,
      required this.subtitle,
      required this.done});
  final IconData icon;
  final String title;
  final String subtitle;
  final bool done;
  @override
  Widget build(BuildContext context) => ListTile(
      contentPadding: EdgeInsets.zero,
      leading: CircleAvatar(child: Icon(icon)),
      title: Text(title),
      subtitle: Text(subtitle),
      trailing: Icon(done ? Icons.check_circle : Icons.chevron_right,
          color: done ? const Color(0xFF236A4A) : null));
}

class ListingFormScreen extends StatefulWidget {
  const ListingFormScreen({super.key});
  @override
  State<ListingFormScreen> createState() => _ListingFormScreenState();
}

class _ListingFormScreenState extends State<ListingFormScreen> {
  final _form = GlobalKey<FormState>();
  bool _consent = false;
  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('出品情報を入力')),
        body: Form(
          key: _form,
          child: ListView(padding: const EdgeInsets.all(20), children: [
            DropdownButtonFormField<String>(
                initialValue: 'recipe-1',
                decoration: const InputDecoration(labelText: 'レシピと版'),
                items: const [
                  DropdownMenuItem(
                      value: 'recipe-1', child: Text('畑のラタトゥイユ（第2版）')),
                  DropdownMenuItem(
                      value: 'recipe-2', child: Text('春菊のごま和え（第1版）'))
                ],
                onChanged: (_) {}),
            const SizedBox(height: 16),
            TextFormField(
                decoration: const InputDecoration(labelText: '出品タイトル'),
                maxLength: 80,
                validator: (value) => value == null || value.trim().isEmpty
                    ? 'タイトルを入力してください'
                    : null),
            const SizedBox(height: 10),
            TextFormField(
                decoration: const InputDecoration(
                    labelText: '紹介文', alignLabelWithHint: true),
                maxLines: 5,
                maxLength: 500,
                validator: (value) => value == null || value.trim().isEmpty
                    ? '紹介文を入力してください'
                    : null),
            const SizedBox(height: 10),
            OutlinedButton.icon(
                onPressed: () => ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(content: Text('画像選択は実API接続時に有効になります'))),
                icon: const Icon(Icons.add_photo_alternate_outlined),
                label: const Text('画像を追加（JPEG・PNG・WebP / 10MBまで）')),
            CheckboxListTile(
                contentPadding: EdgeInsets.zero,
                value: _consent,
                onChanged: (value) => setState(() => _consent = value ?? false),
                title: const Text('私は公開に必要な権利を持ち、公開条件に同意します'),
                controlAffinity: ListTileControlAffinity.leading),
            const SizedBox(height: 16),
            ElevatedButton(
                onPressed: () {
                  if (!_form.currentState!.validate()) return;
                  if (!_consent) {
                    ScaffoldMessenger.of(context).showSnackBar(
                        const SnackBar(content: Text('権利・公開条件への同意が必要です')));
                    return;
                  }
                  showDialog<void>(
                      context: context,
                      builder: (context) => AlertDialog(
                              title: const Text('審査へ提出しますか？'),
                              content: const Text('提出後は審査が終わるまで編集できない場合があります。'),
                              actions: [
                                TextButton(
                                    onPressed: () => Navigator.pop(context),
                                    child: const Text('戻る')),
                                FilledButton(
                                    onPressed: () {
                                      Navigator.pop(context);
                                      Navigator.pop(context);
                                      ScaffoldMessenger.of(context)
                                          .showSnackBar(const SnackBar(
                                              content: Text('審査へ提出しました（デモ）')));
                                    },
                                    child: const Text('提出する'))
                              ]));
                },
                child: const Text('入力内容を確認して提出')),
          ]),
        ),
      );
}
