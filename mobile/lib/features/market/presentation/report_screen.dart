import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:uuid/uuid.dart';

import '../../../core/providers.dart';

class ReportScreen extends ConsumerStatefulWidget {
  const ReportScreen({required this.publicId, super.key});
  final String publicId;
  @override
  ConsumerState<ReportScreen> createState() => _ReportScreenState();
}

class _ReportScreenState extends ConsumerState<ReportScreen> {
  final _form = GlobalKey<FormState>();
  final _detail = TextEditingController();
  String _reason = '権利侵害の可能性';
  bool _sending = false;
  @override
  void dispose() {
    _detail.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('出品を申告')),
        body: Form(
          key: _form,
          child: ListView(padding: const EdgeInsets.all(20), children: [
            const Text('申告内容は審査担当者が確認します。緊急の危険がある場合は、サポート窓口へご連絡ください。'),
            const SizedBox(height: 24),
            DropdownButtonFormField<String>(
              initialValue: _reason,
              decoration: const InputDecoration(labelText: '申告理由'),
              items: const ['権利侵害の可能性', '不適切な内容', '誤解を招く情報', 'その他']
                  .map((value) =>
                      DropdownMenuItem(value: value, child: Text(value)))
                  .toList(),
              onChanged: (value) => setState(() => _reason = value!),
            ),
            const SizedBox(height: 16),
            TextFormField(
                controller: _detail,
                maxLines: 6,
                maxLength: 1000,
                decoration: const InputDecoration(
                    labelText: '詳しい内容', alignLabelWithHint: true),
                validator: (value) => (value?.trim().length ?? 0) < 10
                    ? '10文字以上で入力してください'
                    : null),
            const SizedBox(height: 20),
            ElevatedButton(
              onPressed: _sending
                  ? null
                  : () async {
                      if (!_form.currentState!.validate()) return;
                      final messenger = ScaffoldMessenger.of(context);
                      setState(() => _sending = true);
                      await ref.read(marketRepositoryProvider).report(
                            widget.publicId,
                            _reason,
                            _detail.text.trim(),
                            idempotencyKey: const Uuid().v4(),
                          );
                      if (!context.mounted) return;
                      Navigator.pop(context);
                      messenger.showSnackBar(
                        const SnackBar(content: Text('申告を受け付けました')),
                      );
                    },
              child: Text(_sending ? '送信中…' : '内容を確認して送信'),
            ),
          ]),
        ),
      );
}

