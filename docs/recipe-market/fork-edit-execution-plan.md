# forkレシピ編集 実行計画・設計

更新日: 2026-10-15

## 目的

公開レシピをforkした利用者が、公開元を変更せず、自分の複製レシピの名称・説明・材料を編集できるようにする。

## 実装状態

2026-10-15実装済み。バックエンドはfork先を`MY`レシピの`DRAFT`版として生成し、既存のレシピ・版・材料APIで編集できる。Flutterデモ実装はfork済み一覧から専用編集画面へ遷移し、名称・説明・材料を保存する。

## データとAPIの設計

- fork元: 公開中の`recipe_market_listings.recipe_version_id`。読み取り専用として扱う。
- fork先: ログイン利用者所有の`recipes(type=MY)`と`recipe_versions(status=DRAFT)`。
- 材料: fork時に元版の`recipe_version_items`を新しいDRAFT版へ複製する。
- fork応答: `new_recipe_id`、`new_recipe_version_id`、`new_recipe_version_status=DRAFT`を返す。
- 基本情報更新: `PATCH /api/recipes/{recipe}`。
- 材料追加: `POST /api/recipe-versions/{recipeVersion}/items`。
- 材料更新・削除: `PATCH/DELETE /api/recipe-version-items/{item}`。
- 公開: 編集とは分離し、`POST /api/recipe-versions/{recipeVersion}/publish`で明示的に行う。

所有者ポリシーとDRAFT状態チェックを必須とする。編集処理が公開元のrecipe、version、itemを参照更新してはならない。

## Flutterの画面フロー

1. マーケット詳細でforkを確定する。
2. 「fork済み」タブに独立した複製を表示する。
3. 「レシピを編集」で`/acquisitions/{publicId}/edit`を開く。
4. レシピ名、説明、材料名、分量、単位を編集する。材料は追加・削除できる。
5. 保存後にfork済み一覧を再取得し、変更後の内容を表示する。

現在のFlutterクライアントは`DemoMarketRepository`を使用するため、画面内セッションで編集内容を保持する。本番API接続時は同じ`MarketRepository`契約の実装から上記APIを呼び、fork応答で得たrecipe/version/item IDを保持する。

## 受入条件

- fork直後の版が`DRAFT`である。
- fork利用者が名称・説明・材料を変更できる。
- 材料を追加・削除できる。
- 保存後、fork済み一覧に変更が反映される。
- 公開元の名称・説明・材料が変化しない。
- 所有者以外、およびDRAFT以外の版は編集できない。
- 既存の5pt消費、作者5pt付与、冪等性を維持する。

## 検証計画

- Feature Testでfork応答、MY所有、DRAFT生成、名称変更、材料変更、公開元不変を確認する。
- Flutter unit testでfork先の編集結果と公開元の不変性を確認する。
- `flutter analyze`と全Flutter testを実行する。
- 関連Feature Testおよび全PHP回帰テストを実行する。
