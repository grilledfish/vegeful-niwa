# レシピマーケット fork インセンティブ実装マップ

更新日: 2026-10-15

## 既存正本と接続先

| 領域 | 既存正本 | 今回の接続 |
| --- | --- | --- |
| ポイント | `point_transactions` / `PointService` | `operation_id` と `ledger_role` を追加し、forkの -5/+5 と手動投票の -1/+1 を同一operationで記録 |
| 公開レシピ | `recipe_market_listings` / `RecipeMarketService::publicQuery()` | 公開・作者状態・審査条件をforkと投票でも再利用 |
| レシピ版 | `recipes`, `recipe_versions`, `recipe_version_items` | fork時に元版の材料を新しいMYレシピの`DRAFT`版へ複製し、元版とは独立して編集可能にする |
| 注文完了 | `customer_orders` / `CustomerOrderFulfillmentService` | `COMPLETED`遷移時だけ`PurchaseCompletionService`を呼ぶ |
| 販売・在庫 | `SaleService`, `stock_movements` | 既存処理を変更せず、注文明細からListing IDを販売明細へ引き継ぐ |
| お気に入り | `recipe_market_reactions` | 手動投票成功時にfavoriteをupsert |

## 追加ファイル・テーブル

- API: `RecipeMarketIncentiveController`
- Service: `RecipeForkService`, `RecipeVoteService`, `PurchaseCompletionService`
- DB: `recipe_forks`, `manual_votes`, `recipe_vote_events`, `purchase_completions`, `user_recipe_purchase_series`, `repeat_purchase_votes`
- Flutter: レシピ詳細のfork確認、1pt手動投票、票数表示、ポイント説明、fork済みレシピの名称・説明・材料編集

## forkレシピ編集仕様

1. 公開レシピをforkすると、利用者が所有する`MY`レシピと編集可能な`DRAFT`版を作成する。
2. fork APIは`new_recipe_id`、`new_recipe_version_id`、`new_recipe_version_status`を返す。
3. レシピ名・説明は`PATCH /api/recipes/{recipe}`、材料は`POST /api/recipe-versions/{recipeVersion}/items`、`PATCH/DELETE /api/recipe-version-items/{item}`で編集する。
4. 編集対象は複製先だけとし、公開元のレシピ・版・材料は変更しない。
5. Flutterでは「fork済み」一覧の「レシピを編集」から専用画面を開き、名称・説明・材料の追加・変更・削除を保存する。
6. 公開は編集保存と分離し、必要な確認後に既存の`POST /api/recipe-versions/{recipeVersion}/publish`を使う。

詳細な実行順序と受入条件は[`fork-edit-execution-plan.md`](fork-edit-execution-plan.md)を参照する。

## Flutterマーケットプロフィール

DB、本人用取得・更新API、Flutterの登録・編集画面を実装済み。表示名と紹介文は`recipe_market_profiles`へ保存され、マイページへ再表示される。詳細設計と画像登録などの残作業は[`flutter-market-profile-screen-design.md`](flutter-market-profile-screen-design.md)を正本とする。

## Flutterアカウント情報

メールアドレス、氏名、生年月日、性別、住所を非公開情報として登録・更新するDB、本人用API、Flutter画面を実装済み。公開マーケットプロフィールとは分離する。詳細は[`flutter-account-profile-design.md`](flutter-account-profile-design.md)を正本とする。

## 旧10pt制度との差分

既存の`SMOOTHIE_PURCHASE`購入ポイントは維持する。fork処理は取得者-5／直接元作者+5、無料forkは0/0。再購入票はポイント台帳を一切更新しない。

## 未実装・保留

詳細と決定が必要な論点は[`open-questions.md`](open-questions.md)を正本とする。

- 6か月無料移行の定期ジョブと停止期間控除
- 半期ランキングrun/revision
- 完了済み注文に対する部分返金・後日取消の票再判定
- 本人fork、停止・退会作者への付与方針

