import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../auth/presentation/auth_controller.dart';

class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).user;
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
                  onPressed: () => context.push('/profile/edit'),
                  tooltip: 'プロフィールを編集',
                  icon: const Icon(Icons.edit_outlined)),
            ]),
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

class ProfileEditScreen extends StatefulWidget {
  const ProfileEditScreen({super.key});
  @override
  State<ProfileEditScreen> createState() => _ProfileEditScreenState();
}

class _ProfileEditScreenState extends State<ProfileEditScreen> {
  final _name = TextEditingController(text: 'にわ みどり');
  final _bio = TextEditingController(text: '畑の野菜を毎日の食卓へ。旬を大切にしたレシピを紹介しています。');
  @override
  void dispose() {
    _name.dispose();
    _bio.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('プロフィール編集')),
        body: ListView(padding: const EdgeInsets.all(20), children: [
          const Center(
              child: CircleAvatar(
                  radius: 48, child: Icon(Icons.person, size: 50))),
          Center(
              child: TextButton.icon(
                  onPressed: () {},
                  icon: const Icon(Icons.photo_camera_outlined),
                  label: const Text('画像を変更'))),
          const SizedBox(height: 16),
          TextField(
              controller: _name,
              maxLength: 50,
              decoration: const InputDecoration(labelText: '表示名')),
          const SizedBox(height: 12),
          TextField(
              controller: _bio,
              maxLength: 300,
              maxLines: 5,
              decoration: const InputDecoration(
                  labelText: '紹介文', alignLabelWithHint: true)),
          const SizedBox(height: 22),
          ElevatedButton(
              onPressed: () {
                Navigator.pop(context);
                ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(content: Text('プロフィールを保存しました（デモ）')));
              },
              child: const Text('保存')),
        ]),
      );
}
