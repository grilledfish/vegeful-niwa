# Flutter レシピマーケットユーザー情報登録画面 設計書

更新日: 2026-10-15

## 目的と結論

Flutterアプリからレシピマーケットの公開プロフィールを新規登録・参照・更新できるようにする。現在の`/profile/edit`は固定値を編集してデモメッセージを表示するだけで、`recipe_market_profiles`への保存、プロフィール画像登録、既存値の取得を行っていない。このため、実運用可能な登録画面は未実装として扱う。

本画面が扱うのはマーケット上で公開する表示名、紹介文、プロフィール画像だけとする。ログインID、メールアドレス、氏名、生年月日、性別、住所、パスワード、ポイント残高などの非公開情報は表示・送信しない。非公開項目は[`flutter-account-profile-design.md`](flutter-account-profile-design.md)に従い、別画面・別APIで管理する。

## 既存資産と不足点

| 領域 | 現状 | 対応 |
| --- | --- | --- |
| DB | `recipe_market_profiles`が`users`と1対1で存在 | そのまま利用 |
| プロフィール保存API | `PUT /api/me/market-profile`が存在 | 利用する |
| 画像登録API | `POST /api/me/market-profile/image`が存在 | 利用する |
| プロフィール取得API | 本人用GET APIが存在しない | `GET /api/me/market-profile`を追加 |
| Flutter画面 | `/profile/edit`に固定値のデモ画面が存在 | Repository接続した登録・編集画面へ置換 |
| Flutterデータ層 | マーケットプロフィール用Model／Repositoryが存在しない | 新規追加 |

## 画面構成

画面名は「マーケットプロフィール」とし、ルートは既存の`/profile/edit`を維持する。

```text
マーケットプロフィール

        [プロフィール画像]
          画像を変更

表示名 *
[                                  ] 0/100

紹介文
[                                  ]
[                                  ] 0/2000

公開される情報について
表示名、紹介文、画像はレシピの出品者情報として公開されます。
メールアドレスなどのログイン情報は公開されません。

[保存]
```

マイページには登録状態を表示する。

- 未登録: 「マーケットプロフィールを登録」ボタン
- 登録済み: 画像、マーケット表示名、紹介文、「編集」ボタン
- 利用停止中: 状態ラベルと問い合わせ案内。通常の保存操作は無効

初回出品時にプロフィールが未登録なら、この画面へ誘導する。登録完了後は元の出品フローへ戻す。

## 入力仕様

| 項目 | 必須 | 制約 | DB/API |
| --- | --- | --- | --- |
| 表示名 | 必須 | 前後空白除去、1〜100文字 | `display_name` |
| 紹介文 | 任意 | 前後空白除去、最大2000文字 | `bio` |
| プロフィール画像 | 任意 | JPEG、PNG、WebP、10MB以下。画像API側の寸法・安全性検査にも従う | `icon_identifier` |

表示名が空、文字数超過、画像形式不正の場合は項目直下へエラーを表示する。入力値は通信エラー時にも保持する。

## API設計

### 本人プロフィール取得

`GET /api/me/market-profile`

- 未登録時は`data: null`を返す。
- 登録済みの場合は公開用の最小項目だけを返す。
- Storage内部パスや内部画像IDを返さない。

```json
{
  "data": {
    "display_name": "にわ みどり",
    "bio": "旬の野菜を使ったレシピを紹介します。",
    "icon_identifier": "opaque-public-identifier",
    "icon_url": "https://example.invalid/temporary-or-public-url",
    "status": "ACTIVE",
    "updated_at": "2026-10-15T12:00:00+09:00"
  }
}
```

### プロフィール保存

既存の`PUT /api/me/market-profile`を使用する。二重送信を防ぐため`Idempotency-Key`を付ける。

```json
{
  "display_name": "にわ みどり",
  "bio": "旬の野菜を使ったレシピを紹介します。",
  "icon_identifier": "opaque-public-identifier"
}
```

### 画像登録

既存の`POST /api/me/market-profile/image`へ`multipart/form-data`の`image`を送る。成功後に返された`public_identifier`をプロフィール保存時の`icon_identifier`へ設定する。

画像登録とプロフィール保存の一方だけが成功した場合に備え、画像登録成功後の識別子を画面状態に保持し、プロフィール保存を再試行できるようにする。

## Flutter構成

```text
features/profile/
  data/
    market_profile_repository.dart
  domain/
    market_profile.dart
  presentation/
    market_profile_controller.dart
    profile_screen.dart
    profile_edit_screen.dart
```

- `MarketProfile`: 表示名、紹介文、画像識別子、画像URL、状態を保持する不変Model。
- `MarketProfileRepository`: `fetchProfile`、`saveProfile`、`uploadImage`を定義する。
- `DemoMarketProfileRepository`: デモ中も登録・再編集結果をメモリ内に保持する。
- `ApiMarketProfileRepository`: `ApiClient`で上記APIを呼び出す。
- `MarketProfileController`: 読み込み、画像選択、保存中、成功、項目エラー、通信エラーを管理する。
- 画面はControllerの状態だけを参照し、固定プロフィール値を持たない。

## 状態遷移

1. 画面表示時に本人プロフィールを取得する。
2. 未登録なら空フォーム、登録済みなら取得値を初期表示する。
3. 画像選択時は端末内プレビューを表示する。保存操作までは既存画像を破棄しない。
4. 保存時にローカルバリデーションを行う。
5. 新しい画像があれば画像APIへ送信する。
6. 画像識別子を含めてプロフィールAPIへ保存する。
7. 成功後にマイページ用Providerを更新し、「プロフィールを保存しました」と表示して戻る。

保存中は保存ボタンを無効化する。画面離脱時に未保存変更があれば確認ダイアログを表示する。

## エラー表示

| 条件 | 表示・動作 |
| --- | --- |
| 401 | セッションを破棄してログイン画面へ戻す |
| 403 | 「プロフィールを変更する権限がありません」 |
| 422 | APIの項目エラーを該当入力欄へ表示 |
| 409 | 同一処理中として保存ボタンを一時無効化し、状態を再取得 |
| 通信失敗 | 入力内容を保持し、画面上部に再試行可能なエラーを表示 |
| 画像検査失敗 | 既存画像を維持し、画像欄へ理由を表示 |

## セキュリティと公開範囲

- 認証済み本人だけが登録・更新できる。
- 公開プロフィールにメールアドレス、ログインID、内部User IDを混在させない。
- 画像はREADY状態の不透明な公開識別子だけをプロフィールへ保存する。
- APIトークン、内部Storageパス、原ファイル名、EXIF情報を画面やログへ出さない。
- 作者状態の管理操作は通常のプロフィール編集フォームに含めない。退会・利用停止は別画面と確認フローで扱う。

## テスト方針

- 未登録時に空フォームと登録ボタンが表示される。
- 登録済みデータが全項目へ反映される。
- 表示名必須、100文字、紹介文2000文字の境界値を検証する。
- 画像なし、画像あり、画像APIだけ成功後の再試行を検証する。
- 保存成功後にマイページへ最新値が反映される。
- 401、403、409、422、通信失敗で入力値が不必要に消えない。
- デモRepositoryとAPI Repositoryの契約テストを同じ受入条件で実行する。
- メールアドレスなどの非公開情報がマーケットプロフィールAPI応答と画面に含まれない。

## 受入条件

- 利用者がFlutterアプリから表示名・紹介文・画像を新規登録できる。
- 登録済みプロフィールを再表示し、変更して保存できる。
- 保存内容が`recipe_market_profiles`へ反映される。
- 公開レシピの作者表示に最新プロフィールが反映される。
- 既存の公開Listingや確定取引snapshotをプロフィール変更で書き換えない。
- 未登録状態と登録済み状態を画面上で判別できる。
- 非公開の認証情報を公開プロフィールとして送信・表示しない。

## 実装順序

1. `GET /api/me/market-profile`とFeature Testを追加する。
2. FlutterのModel、Repository、Provider、Controllerを追加する。
3. 固定値の`ProfileEditScreen`を登録・編集フォームへ置換する。
4. マイページへ登録状態と導線を追加する。
5. 画像選択とアップロードを接続する。
6. Widget Test、Repository Test、iOS Simulatorの日本語入力・画像選択を確認する。

## 実装状況（2026-10-15）

- 完了: `GET /api/me/market-profile`、安全な項目だけを返す保存レスポンス、Feature Test。
- 完了: FlutterのModel、API／デモRepository、Provider、登録・編集フォーム、マイページの登録状態表示。
- 完了: 表示名・紹介文の新規登録、再取得、更新、保存中の二重操作防止。
- 未実装: 端末画像選択と`POST /api/me/market-profile/image`のFlutter接続、項目直下のAPIエラー表示、未保存離脱確認。

今回のDB登録機能は表示名と紹介文を対象とする。未実装項目は画面上でも「画像登録は次の更新で対応予定」と明示し、動作するように見せる仮ボタンは置かない。
