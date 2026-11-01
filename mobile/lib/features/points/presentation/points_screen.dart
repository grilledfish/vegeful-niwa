import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../core/providers.dart';

class PointsScreen extends ConsumerWidget {
  const PointsScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final balance = ref.watch(pointBalanceProvider);
    final ledger = ref.watch(pointLedgerProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('ポイント')),
      body: ListView(padding: const EdgeInsets.all(20), children: [
        Container(
          padding: const EdgeInsets.all(24),
          decoration: BoxDecoration(
              color: const Color(0xFF236A4A),
              borderRadius: BorderRadius.circular(22)),
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('現在の残高', style: TextStyle(color: Colors.white70)),
            const SizedBox(height: 8),
            balance.when(
                data: (value) => Text(
                    '${NumberFormat.decimalPattern().format(value)} pt',
                    style: const TextStyle(
                        color: Colors.white,
                        fontSize: 34,
                        fontWeight: FontWeight.bold)),
                loading: () =>
                    const CircularProgressIndicator(color: Colors.white),
                error: (_, __) => const Text('取得できませんでした',
                    style: TextStyle(color: Colors.white))),
            const SizedBox(height: 10),
            const Text('forkは5pt消費・元作者へ5pt付与。星評価は初回のみ1pt使用します',
                style: TextStyle(color: Color(0xFFD9EEE2))),
          ]),
        ),
        const SizedBox(height: 26),
        Text('履歴',
            style: Theme.of(context)
                .textTheme
                .titleLarge
                ?.copyWith(fontWeight: FontWeight.bold)),
        const SizedBox(height: 8),
        ledger.when(
          data: (entries) => Column(
              children: entries
                  .map((entry) => ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(entry.label),
                      subtitle: Text(
                          DateFormat('yyyy年M月d日').format(entry.occurredAt)),
                      trailing: Text(
                          '${entry.amount > 0 ? '+' : ''}${entry.amount} pt',
                          style: TextStyle(
                              fontWeight: FontWeight.bold,
                              color: entry.amount > 0
                                  ? const Color(0xFF236A4A)
                                  : null))))
                  .toList()),
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (_, __) => const Text('履歴を取得できませんでした'),
        ),
      ]),
    );
  }
}
