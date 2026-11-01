import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../domain/account_profile.dart';

class AccountProfileScreen extends ConsumerStatefulWidget {
  const AccountProfileScreen({super.key});

  @override
  ConsumerState<AccountProfileScreen> createState() =>
      _AccountProfileScreenState();
}

class _AccountProfileScreenState extends ConsumerState<AccountProfileScreen> {
  final _email = TextEditingController();
  final _name = TextEditingController();
  final _birthDate = TextEditingController();
  final _postalCode = TextEditingController();
  final _prefecture = TextEditingController();
  final _city = TextEditingController();
  final _addressLine = TextEditingController();
  String? _gender;
  bool _initialized = false;
  bool _saving = false;

  @override
  void dispose() {
    for (final controller in [
      _email,
      _name,
      _birthDate,
      _postalCode,
      _prefecture,
      _city,
      _addressLine,
    ]) {
      controller.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final value = ref.watch(accountProfileProvider);
    value.whenData((profile) {
      if (_initialized) return;
      _email.text = profile.email;
      _name.text = profile.fullName ?? '';
      _birthDate.text = profile.birthDate ?? '';
      _postalCode.text = profile.postalCode ?? '';
      _prefecture.text = profile.prefecture ?? '';
      _city.text = profile.city ?? '';
      _addressLine.text = profile.addressLine ?? '';
      _gender = profile.gender;
      _initialized = true;
    });

    return Scaffold(
      appBar: AppBar(title: const Text('アカウント情報')),
      body: value.isLoading && !_initialized
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(20),
              children: [
                const Card(
                  child: Padding(
                    padding: EdgeInsets.all(16),
                    child: Text(
                        'ここで登録する情報は本人確認・連絡・配送のための非公開情報です。レシピマーケットには公開されません。'),
                  ),
                ),
                const SizedBox(height: 16),
                TextField(
                  controller: _email,
                  keyboardType: TextInputType.emailAddress,
                  autofillHints: const [AutofillHints.email],
                  decoration: const InputDecoration(labelText: 'メールアドレス *'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _name,
                  maxLength: 100,
                  autofillHints: const [AutofillHints.name],
                  decoration: const InputDecoration(labelText: '名前 *'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _birthDate,
                  keyboardType: TextInputType.datetime,
                  decoration: const InputDecoration(
                    labelText: '生年月日',
                    hintText: '1990-01-31',
                    helperText: '年齢は生年月日から自動計算します',
                  ),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _gender,
                  decoration: const InputDecoration(labelText: '性別'),
                  items: const {
                    'FEMALE': '女性',
                    'MALE': '男性',
                    'NON_BINARY': 'ノンバイナリー',
                    'OTHER': 'その他',
                    'PREFER_NOT_TO_SAY': '回答しない',
                  }
                      .entries
                      .map((entry) => DropdownMenuItem(
                          value: entry.key, child: Text(entry.value)))
                      .toList(),
                  onChanged: (value) => setState(() => _gender = value),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _postalCode,
                  keyboardType: TextInputType.number,
                  autofillHints: const [AutofillHints.postalCode],
                  decoration: const InputDecoration(
                      labelText: '郵便番号', hintText: '123-4567'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _prefecture,
                  decoration: const InputDecoration(labelText: '都道府県'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _city,
                  decoration: const InputDecoration(labelText: '市区町村'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _addressLine,
                  decoration: const InputDecoration(labelText: '番地・建物名'),
                ),
                const SizedBox(height: 24),
                ElevatedButton(
                  onPressed: _saving ? null : _save,
                  child: Text(_saving ? '保存中…' : '保存'),
                ),
              ],
            ),
    );
  }

  Future<void> _save() async {
    if (_email.text.trim().isEmpty || _name.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('メールアドレスと名前を入力してください。')),
      );
      return;
    }
    setState(() => _saving = true);
    try {
      await ref.read(accountProfileRepositoryProvider).save(AccountProfile(
            email: _email.text,
            fullName: _name.text,
            birthDate: _birthDate.text,
            gender: _gender,
            postalCode: _postalCode.text,
            prefecture: _prefecture.text,
            city: _city.text,
            addressLine: _addressLine.text,
          ));
      ref.invalidate(accountProfileProvider);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('アカウント情報を保存しました')),
      );
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('保存できませんでした: $error')),
      );
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }
}
