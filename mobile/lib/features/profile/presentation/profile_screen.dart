import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/providers.dart';
import '../../auth/presentation/auth_controller.dart';

class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).user;
    final marketProfile = ref.watch(marketProfileProvider);
    return Scaffold(
      appBar: AppBar(
          title: const Text('マイページ',
              style: TextStyle(fontWeight: FontWeight.bold))),
      body: ListView(padding: const EdgeInsets.all(20), children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(20),
            child: Row(children: [
              const CircleAvatar(
                  radius: 34,
                  backgroundColor: Color(0xFFE1F1E6),
                  child: Icon(Icons.person, size: 38)),
              const SizedBox(width: 16),
              Expanded(
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                    Text(user?.name ?? '',
                        style: const TextStyle(
                            fontSize: 20, fontWeight: FontWeight.bold)),
                    const SizedBox(height: 4),
                    Text(user?.email ?? '',
                        style: TextStyle(color: Colors.grey.shade700))
                  ])),
              IconButton(
                  onPressed: () => context.push('/account/edit'),
                  tooltip: 'アカウント情報を編集',
                  icon: const Icon(Icons.edit_outlined)),
            ]),
          ),
        ),
        const SizedBox(height: 18),
        Card(
          child: marketProfile.when(
            loading: () => const Padding(
                padding: EdgeInsets.all(20),
                child: Center(child: CircularProgressIndicator())),
            error: (error, _) => ListTile(
              leading: const Icon(Icons.error_outline),
              title: const Text('マーケットプロフィールを取得できません'),
              trailing: IconButton(
                onPressed: () => ref.invalidate(marketProfileProvider),
                icon: const Icon(Icons.refresh),
              ),
            ),
            data: (profile) => ListTile(
              leading: CircleAvatar(
                backgroundImage: profile?.iconUrl == null
                    ? null
                    : NetworkImage(profile!.iconUrl!),
                child: profile?.iconUrl == null
                    ? const Icon(Icons.storefront_outlined)
                    : null,
              ),
              title: Text(profile?.displayName ?? 'マーケットプロフィールを登録'),
              subtitle: Text(profile?.bio?.isNotEmpty == true
                  ? profile!.bio!
                  : 'レシピ公開時に表示する名前と紹介文を登録します'),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => context.push('/profile/edit'),
            ),
          ),
        ),
        const SizedBox(height: 18),
        _MenuTile(
            icon: Icons.toll_outlined,
            title: 'ポイント',
            subtitle: '残高と履歴を確認',
            onTap: () => context.push('/points')),
        _MenuTile(
            icon: Icons.devices_outlined,
            title: 'ログイン端末',
            subtitle: '利用中の端末を管理',
            onTap: () => context.push('/sessions')),
        _MenuTile(
            icon: Icons.settings_outlined,
            title: '設定・このアプリについて',
            onTap: () => context.push('/settings')),
        const SizedBox(height: 18),
        OutlinedButton.icon(
            onPressed: () async =>
                ref.read(authControllerProvider.notifier).logout(),
            icon: const Icon(Icons.logout),
            label: const Text('ログアウト')),
      ]),
    );
  }
}

class _MenuTile extends StatelessWidget {
  const _MenuTile(
      {required this.icon,
      required this.title,
      required this.onTap,
      this.subtitle});
  final IconData icon;
  final String title;
  final String? subtitle;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => Card(
      child: ListTile(
          leading: Icon(icon),
          title: Text(title),
          subtitle: subtitle == null ? null : Text(subtitle!),
          trailing: const Icon(Icons.chevron_right),
          onTap: onTap));
}

class ProfileEditScreen extends ConsumerStatefulWidget {
  const ProfileEditScreen({super.key});
  @override
  ConsumerState<ProfileEditScreen> createState() => _ProfileEditScreenState();
}

class _ProfileEditScreenState extends ConsumerState<ProfileEditScreen> {
  final _name = TextEditingController();
  final _bio = TextEditingController();
  bool _initialized = false;
  bool _saving = false;
  @override
  void dispose() {
    _name.dispose();
    _bio.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final profile = ref.watch(marketProfileProvider);
    profile.whenData((value) {
      if (!_initialized) {
        _name.text = value?.displayName ?? '';
        _bio.text = value?.bio ?? '';
        _initialized = true;
      }
    });

    return Scaffold(
      appBar: AppBar(title: const Text('プロフィール編集')),
      body: profile.isLoading && !_initialized
          ? const Center(child: CircularProgressIndicator())
          : ListView(padding: const EdgeInsets.all(20), children: [
              const Center(
                  child: CircleAvatar(
                      radius: 48, child: Icon(Icons.person, size: 50))),
              Center(
                  child: TextButton.icon(
                      onPressed: null,
                      icon: const Icon(Icons.photo_camera_outlined),
                      label: const Text('画像登録は次の更新で対応予定'))),
              const SizedBox(height: 16),
              TextField(
                  controller: _name,
                  maxLength: 100,
                  decoration: const InputDecoration(labelText: '表示名')),
              const SizedBox(height: 12),
              TextField(
                  controller: _bio,
                  maxLength: 2000,
                  maxLines: 5,
                  decoration: const InputDecoration(
                      labelText: '紹介文', alignLabelWithHint: true)),
              const SizedBox(height: 22),
              ElevatedButton(
                  onPressed: _saving ? null : _save,
                  child: Text(_saving ? '保存中…' : '保存')),
            ]),
    );
  }

  Future<void> _save() async {
    final name = _name.text.trim();
    if (name.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('表示名を入力してください。')),
      );
      return;
    }
    setState(() => _saving = true);
    try {
      await ref.read(marketProfileRepositoryProvider).save(
            displayName: name,
            bio: _bio.text,
          );
      ref.invalidate(marketProfileProvider);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('マーケットプロフィールを保存しました')),
      );
      context.pop();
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
