import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

class _DemoSession {
  const _DemoSession({
    required this.deviceName,
    required this.lastActiveAt,
    required this.isCurrent,
  });

  final String deviceName;
  final DateTime lastActiveAt;
  final bool isCurrent;
}

final _sessionsProvider = FutureProvider<List<_DemoSession>>((ref) async => [
      _DemoSession(
        deviceName: 'この端末',
        lastActiveAt: DateTime.now(),
        isCurrent: true,
      ),
      _DemoSession(
        deviceName: 'Android タブレット',
        lastActiveAt: DateTime.now().subtract(const Duration(days: 3)),
        isCurrent: false,
      ),
    ]);

class SessionsScreen extends ConsumerWidget {
  const SessionsScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final sessions = ref.watch(_sessionsProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('ログイン端末')),
      body: sessions.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (_, __) => const Center(child: Text('端末情報を取得できませんでした')),
        data: (items) => ListView(padding: const EdgeInsets.all(16), children: [
          const Padding(
              padding: EdgeInsets.all(8),
              child: Text('心当たりのない端末はセッションを失効してください。')),
          ...items.map((session) => Card(
                  child: ListTile(
                leading: Icon(session.isCurrent
                    ? Icons.smartphone
                    : Icons.tablet_android),
                title: Text(session.deviceName),
                subtitle: Text(
                    '${DateFormat('yyyy/M/d H:mm').format(session.lastActiveAt)} に利用${session.isCurrent ? ' ・ 現在の端末' : ''}'),
                trailing: session.isCurrent
                    ? null
                    : TextButton(
                        onPressed: () {
                          ScaffoldMessenger.of(context).showSnackBar(
                              const SnackBar(
                                  content: Text('端末セッションを失効しました（デモ）')));
                        },
                        child: const Text('失効')),
              ))),
        ]),
      ),
    );
  }
}

class SettingsScreen extends StatelessWidget {
  const SettingsScreen({super.key});
  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('設定')),
        body: ListView(children: const [
          ListTile(
              leading: Icon(Icons.description_outlined),
              title: Text('利用規約'),
              trailing: Icon(Icons.open_in_new)),
          ListTile(
              leading: Icon(Icons.privacy_tip_outlined),
              title: Text('プライバシーポリシー'),
              trailing: Icon(Icons.open_in_new)),
          ListTile(
              leading: Icon(Icons.shield_outlined),
              title: Text('コミュニティガイドライン'),
              trailing: Icon(Icons.open_in_new)),
          Divider(),
          ListTile(title: Text('アプリバージョン'), trailing: Text('0.1.0')),
          Padding(
              padding: EdgeInsets.all(20),
              child: Text('© 2026 ベジフル丹羽',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: Colors.grey))),
        ]),
      );
}
