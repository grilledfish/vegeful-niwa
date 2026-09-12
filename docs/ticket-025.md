# Ticket 025: レシピマーケット・ポイント・店舗特典交換

## 1. 目的

ベジフル丹羽のスムージー事業において、既存の販売・レシピ・在庫・原価・粗利基盤を維持したまま、以下の最小機能を追加する。

1. スムージー購入に対するポイント付与
2. ポイント残高・履歴管理
3. 店舗特典とのポイント交換
4. 特典の発行・利用・取消
5. レシピマーケットへのレシピ掲載
6. 公開レシピの取得
7. レシピ取得履歴の管理

本Ticketはレシピマーケット／ポイント制度の最小実装（MVP）とする。

ポイントを現金・電子マネーその他の金銭的価値へ換金・送金する機能は実装しない。レシピ取得時にはポイントを消費しない。

## 2. 基本方針

### 2.1 ポイントの位置付け

ポイントはベジフル丹羽サービス内の活動・店舗特典交換に使用する内部ポイントとする。

以下は禁止する。

- 現金への換金
- 外部送金
- ユーザー間ポイント送金
- 外部ポイントへの交換
- 売上分配
- ポイント自体の販売

ポイント残高は専用の残高列を正本とせず、`point_transactions.points` の符号付き合計を正本とする。

```text
point_balance = SUM(point_transactions.points)
```

正数はポイント増加、負数はポイント減少を表す。

## 3. スムージー購入ポイント

### 3.1 対象

販売 `Sale` に顧客Userが紐付いている場合のみポイント付与対象とする。`sales.customer_user_id` がNULLの匿名販売にはポイントを付与しない。

対象商品は `products.point_eligible = true` の商品のみとし、さらに以下を満たすSaleItemのみ対象とする。

- `unit_price > 0`
- 数量が整数杯
- `point_eligible = true`

無料提供商品には購入ポイントを付与しない。

### 3.2 ポイントルール

ポイント数はコードへ固定せず `point_rules` を参照する。

初期ルール：

```text
rule_code = SMOOTHIE_PURCHASE
points = 10
status = ACTIVE
```

初期値として「スムージー1杯購入 = 10ポイント」とする。ただし将来のポイント数変更に備え、サービスロジックへ10を直接埋め込まない。

### 3.3 ポイント付与タイミング

ポイントはSaleがDRAFTの間は付与しない。既存の販売確定処理のtransaction内でポイントを付与する。

以下を同一transaction境界で扱う。

- Sale確定
- SaleItem原価固定
- StockMovement
- SaleItemCost等の既存snapshot
- AuditLog
- ポイントEARN

販売確定処理の一部だけ成功してはならない。

### 3.4 ポイント計算

対象商品の整数杯数を合計し、以下で算出する。

```text
eligible_units = point_eligible商品の対象整数杯数合計
awarded_points = eligible_units × point_rule.points
```

例：`SMOOTHIE_PURCHASE = 10`、対象スムージー3杯なら30ポイント。

decimal判定にはBCMathを使用し、PHP floatによる業務判定を行わない。

## 4. point_transactions

ポイント台帳をポイント残高の正本とする。

主要項目：

```text
id
user_id
type
points
reference_type
reference_id
description
rule_code
rule_version
metadata
reversal_of_point_transaction_id
created_at
updated_at
```

代表typeは `EARN`、`SPEND`、`REVERSAL` とする。将来的に `EXPIRATION`、`ADMIN_ADJUSTMENT` 等を追加可能な設計とするが、本Ticketで不要な制度を先行実装しない。

## 5. 二重ポイント付与防止

同一Saleに対する購入ポイントは1回だけ付与する。

DB一意制約、Saleの既存Idempotency-Key、Sale row lock、状態再確認を組み合わせて二重実行を防ぐ。

ポイント付与では以下の組合せを一意性の基準とする。

```text
user_id
type
rule_code
reference_type
reference_id
```

同一Sale確定APIが再送されても、購入ポイントが二重に増加してはならない。

## 6. 販売取消とポイント取消

確定済みSaleを取消した場合、購入時に付与したポイントも取り消す。

元のEARNレコードはUPDATE・DELETEせず、新しいREVERSAL取引を追加する。

例：

```text
購入       EARN +30
販売取消   REVERSAL -30
```

REVERSALは `reversal_of_point_transaction_id` で元EARNを参照する。同一EARNに対するREVERSALは1件のみとする。

### 6.1 販売取消時の残高不足

ユーザーが購入ポイントをすでに特典交換等で使用しており、購入ポイントを取り消すと残高がマイナスになる場合、通常のSale取消を拒否する。

通常処理では負のポイント残高を発生させない。管理者による補正制度は別途承認後に実装する。

## 7. ポイントAPI

認証済みユーザー向けに以下を提供する。

```text
GET /api/points/balance
GET /api/points/transactions
```

残高APIは `point_transactions` のSUMから算出する。保存済みbalance列を返してはならない。

## 8. 店舗特典

ポイントはレシピ取得では消費せず、店舗特典との交換時に消費する。

初期特典：

```text
reward_code = SMOOTHIE_FREE
name = スムージー1杯無料
required_points = 100
status = ACTIVE
```

初期設定として「100ポイント → スムージー1杯無料」とする。ポイント価値を「1ポイント=1円」のような金銭換算値として扱わない。

## 9. rewards

店舗特典マスタとして以下を保持する。

```text
id
reward_code
name
description
required_points
reward_type
status
valid_from
valid_until
created_at
updated_at
```

利用可能な特典はACTIVEのみとする。

## 10. 特典交換

API：

```text
GET  /api/rewards
POST /api/rewards/{reward}/redeem
```

交換時はサーバー側で現在残高を再確認し、`balance >= required_points` の場合のみ交換可能とする。残高不足の場合は業務エラーとして拒否する。

## 11. reward_redemptions

特典交換履歴を以下で保持する。

```text
id
user_id
reward_id
required_points_snapshot
status
redeemed_at
used_at
cancelled_at
expires_at
created_at
updated_at
```

特典交換時点の必要ポイント数を `required_points_snapshot` として固定する。後からRewardマスタの必要ポイント数が変更されても過去交換記録を書き換えない。

## 12. 特典交換時のポイント利用

特典交換時には `PointTransaction type = SPEND` として負数ポイントを記録する。

RewardRedemption作成とPointTransaction作成は同一transaction内で行い、片方だけ成功してはならない。

## 13. 特典利用・取消

API：

```text
GET  /api/my/reward-redemptions
POST /api/reward-redemptions/{redemption}/use
POST /api/reward-redemptions/{redemption}/cancel
```

店舗での特典利用は店舗業務権限を持つユーザーに限定し、取消は管理権限を持つユーザーに限定する。ユーザー本人が自由に利用済み状態や取消状態を書き換えられないこと。

## 14. レシピマーケット

既存の `Recipe` / `RecipeVersion` / `RecipeVersionItem` を正本として再利用する。レシピマーケット専用にレシピ本体を複製しない。

市場掲載用情報のみ `recipe_market_listings` で管理する。

## 15. recipe_market_listings

主要項目：

```text
id
recipe_id
recipe_version_id
owner_user_id
title
description
status
published_at
unpublished_at
created_at
updated_at
```

掲載時にはRecipeだけでなくRecipeVersionを固定する。公開後に元RecipeのDRAFTが編集されても、取得対象の公開版が暗黙に変化してはならない。

## 16. レシピマーケットAPI

以下を提供する。

```text
GET  /api/recipe-market
GET  /api/recipe-market/{listing}
POST /api/recipes/{recipe}/market-listing
POST /api/recipe-market/{listing}/publish
POST /api/recipe-market/{listing}/acquire
GET  /api/my/recipe-acquisitions
```

一覧・詳細では公開可能なListingだけを利用者へ返す。公開権限・所有者判定は画面制御だけでなくサーバー側認可で保証する。

## 17. レシピ取得

レシピ取得にはポイントを使用しない。

以下は禁止する。

- 取得価格としてポイントを設定する
- 取得時にポイントを減算する
- 残高不足でレシピ取得を拒否する

レシピ取得は `recipe_acquisitions` への記録だけを行う。

## 18. recipe_acquisitions

主要項目：

```text
id
user_id
recipe_market_listing_id
recipe_id
recipe_version_id
acquired_at
created_at
updated_at
```

同一ユーザーが同一Listingを複数回取得しても重複取得レコードを作成しない。DB UNIQUEで `user_id + recipe_market_listing_id` を保証する。

取得時点のRecipeVersionを記録し、後のレシピ編集で過去取得内容が暗黙に差し替わらないようにする。

## 19. レシピ取得とポイント

レシピ取得処理では `point_transactions` を変更しない。取得前後でポイント残高が同じであることをテストする。

## 20. 監査ログ

以下の重要操作をAuditLog対象とする。

- ポイント獲得
- ポイント取消
- ポイント利用
- Reward交換
- Reward利用
- Reward取消
- レシピマーケット掲載
- 公開
- レシピ取得

監査ログにはパスワード、セッション情報、API secret、カード情報その他の機微情報を保存しない。

## 21. 既存販売・在庫・原価ロジックとの関係

Ticket 025の導入によって既存の以下を変更・破壊してはならない。

- Sale / SaleItem
- RecipeVersion固定
- SaleItemCost
- StockMovement
- moving_avg_cost
- 売上原価
- 粗利
- 負在庫方針
- Sale取消
- AuditLog
- Idempotency-Key

ポイントはSaleの追加副作用であり、既存販売会計の正本にはしない。ポイント計算のために過去のSaleItemCostやStockMovementを書き換えてはならない。

## 22. Transaction / Lock

### Sale確定

```text
Sale lock
↓
状態再確認
↓
既存Sale確定処理
↓
ポイント対象判定
↓
EARN
↓
AuditLog
↓
commit
```

### Sale取消

```text
Sale lock
↓
状態再確認
↓
元EARN lock
↓
残高確認
↓
既存Sale reversal
↓
ポイントREVERSAL
↓
AuditLog
↓
commit
```

### Reward交換

```text
Reward lock
↓
状態確認
↓
ポイント残高確認
↓
RewardRedemption作成
↓
SPEND作成
↓
AuditLog
↓
commit
```

途中Exception発生時に部分成功を残してはならない。

## 23. 初期Seeder

最低限以下を初期データとして登録する。

### PointRule

```text
rule_code: SMOOTHIE_PURCHASE
name: スムージー購入
points: 10
status: ACTIVE
```

### Reward

```text
reward_code: SMOOTHIE_FREE
name: スムージー1杯無料
required_points: 100
status: ACTIVE
```

Seeder再実行で重複データを作成しないこと。

## 24. テスト

Ticket 025専用Feature Testを維持する。少なくとも以下を検証する。

### ポイント付与

- 顧客付きSale確定でポイント付与
- DRAFTでは付与されない
- 匿名Saleには付与されない
- `point_eligible=false`商品には付与されない
- 0円商品には付与されない
- 対象／非対象混在Saleで対象分のみ付与
- 複数杯のポイント計算
- 同一Sale再送で二重付与されない

### Sale取消

- Sale取消でREVERSAL作成
- 元EARNを変更・削除しない
- 二重REVERSALを作らない
- 残高不足時にSale取消を拒否
- 失敗時にSale／在庫／ポイントの部分成功を残さない

### Reward

- 残高十分なら交換可能
- 残高不足なら交換不可
- SPENDが正しい負数
- `required_points_snapshot` 固定
- Reward交換とポイント消費が同一transaction
- 利用権限
- 取消権限

### レシピマーケット

- Listing作成
- 公開
- 公開一覧／詳細
- 取得
- 同一Listingの二重取得防止
- 取得したRecipeVersion固定
- レシピ取得前後でポイント残高不変

## 25. 回帰テスト

Ticket 001〜024の既存機能を壊していないことを確認する。

最低限以下を実行する。

```bash
docker compose exec app php artisan test
docker compose exec app ./vendor/bin/pint --test
docker compose exec node npm run build
git diff --check
```

PostgreSQLを正本として全テストを実行し、既存方針に従いSQLite互換テストも維持する。

## 26. 対象外

Ticket 025では以下を実装しない。

- ポイントの現金換金
- ポイントの外部送金
- ユーザー間ポイント移動
- レシピ取得時のポイント消費
- レシピのポイント販売
- 作者への売上分配
- 投稿者への現金報酬
- 多段フォーク報酬
- AIランキング
- AI推薦
- 完全自動審査
- ポイント購入
- 外部ポイント連携

また以下のコミュニティ活動ポイントは、本Ticketの最小実装には含めない。

- レシピ投稿ポイント
- 評価ポイント
- レシピ取得ポイント
- いいねポイント
- フォークポイント
- ランキング報酬

これらは後続Ticketで制度・不正対策・上限を定義してから追加する。

## 27. 将来拡張

### Recipe Community

- いいね
- お気に入り
- 評価
- コメント
- タグ
- 材料検索
- フォーク
- ランキング
- 投稿者プロフィール

### Activity Point

以下の活動へのポイント付与を検討する。

```text
RECIPE_PUBLISH
RECIPE_ACQUIRED
RECIPE_RATING
RECIPE_FORK
COMMUNITY_CONTRIBUTION
```

自己取得・相互連打・BOT・複数アカウント等の不正防止を先に設計する。

### Reward拡張

- 有効期限
- 月間交換上限
- 商品別特典
- 期間限定特典
- キャンペーン
- 店頭QR利用

## 28. 完了条件

- [ ] `products.point_eligible` が存在する
- [ ] `sales.customer_user_id` が存在する
- [ ] `point_rules` が存在する
- [ ] `point_transactions` が存在する
- [ ] `rewards` が存在する
- [ ] `reward_redemptions` が存在する
- [ ] `recipe_market_listings` が存在する
- [ ] `recipe_acquisitions` が存在する
- [ ] 購入対象スムージーでポイントを獲得できる
- [ ] 匿名Saleにはポイントが付与されない
- [ ] 0円商品には購入ポイントが付与されない
- [ ] 二重確定でポイントが二重付与されない
- [ ] Sale取消時にREVERSALが作成される
- [ ] 元EARNが保持される
- [ ] ポイント残高不足時に不正なマイナス残高を発生させない
- [ ] 店舗特典をポイントで交換できる
- [ ] Reward必要ポイントがsnapshotされる
- [ ] レシピマーケットへListingを作成できる
- [ ] Listingを公開できる
- [ ] 公開レシピを取得できる
- [ ] 同一Listingの重複取得を防止できる
- [ ] レシピ取得ではポイントを消費しない
- [ ] ポイント・Reward・レシピ取得の重要操作がAuditLogへ記録される
- [ ] PostgreSQL全テスト成功
- [ ] SQLite全テスト成功
- [ ] Pint成功
- [ ] `npm run build`成功
- [ ] `git diff --check`成功

## 29. Codexへの作業指示

既存実装を削除・作り直すのではなく、現在のTicket 025実装が本書と一致しているかを確認すること。

作業開始時に以下を読むこと。

```text
AGENTS.md
CODEX_INSTRUCTIONS.md
docs/decisions.md
docs/implementation-log.md
docs/ticket-025.md
src/app/Services/PointService.php
src/routes/api.php
Ticket 025関連Migration
src/tests/Feature/Ticket025PointTest.php
```

実装済み部分については不要なリファクタリングを行わない。不足・不整合がある場合のみ最小変更で修正する。

特に以下を壊してはならない。

```text
Sale確定
Sale取消
StockMovement
SaleItemCost
moving_avg_cost
粗利
監査ログ
API冪等性
RecipeVersion固定
```

既存の未コミット変更を削除しないこと。`git reset --hard` と `git clean` は禁止する。

作業完了後、以下を報告すること。

1. 変更ファイル
2. DB / Migration変更
3. ポイントロジック変更
4. Reward変更
5. レシピマーケット変更
6. 監査ログ変更
7. API変更
8. テスト追加・修正内容
9. PostgreSQLテスト結果
10. SQLiteテスト結果
11. Pint結果
12. npm build結果
13. git diff --check結果
14. git status
15. 未解決事項

明示的な指示がない限り、`git commit` / `git push` は実行しないこと。
