# ベジフル丹羽 レシピマーケット

Flutter製のiOS / Android向けレシピマーケットアプリです。Laravel APIを唯一の業務ルール実行主体とし、アプリは表示・入力・端末セッション管理を担当します。モバイルAPI完成前でも全画面を確認できるデモRepositoryを既定で使用します。

## 開発

Flutter stableを使用します。API URLはビルド時に指定し、未指定の場合はローカル開発値を使用します。

```bash
flutter pub get
flutter run
```

デモログインは `demo@vegeful.jp` / `password` です。実API接続時は `USE_DEMO=false` とAPI URLを指定します。

```bash
flutter run --dart-define=USE_DEMO=false --dart-define=API_BASE_URL=https://staging.example.jp/api/v1/mobile
```

本番ではHTTPS URLだけを受け付けます。認証情報はsecure storageへ保存し、ログへ出力しません。

## デモMVPの機能

- ログイン、ログアウト、4領域の下部ナビゲーション
- 公開レシピ一覧・詳細、無料取得、取得済み一覧
- 出品状態一覧、出品入力、権利同意、審査提出
- 権利・不適切内容の申告
- プロフィール、ポイント、ログイン端末、設定
- 読込・空状態・エラー・再試行と二重取得防止

## 品質確認

```bash
dart format --output=none --set-exit-if-changed .
flutter analyze
flutter test
flutter build appbundle --release --dart-define=API_BASE_URL=https://api.example.jp/api/v1/mobile
flutter build ipa --release --no-codesign --dart-define=API_BASE_URL=https://api.example.jp/api/v1/mobile
```

