# Ticket 035: スマホ注文仮登録・受取枠・注文snapshot

## 1. 目的

上位設計 Ver.1.2 第13章のスマホ注文に必要な、1店舗・店頭受取の仮注文基盤を実装する。決済事業者接続、販売確定、在庫払出、調理状態は後続Ticketとする。

## 2. 実装範囲

- `stores` / `pickup_slots` / `customer_orders` / `customer_order_items`を追加する。
- 初期状態は`PAYMENT_PENDING`、決済期限は作成から15分。
- USERは本人の注文だけ作成・参照可能とする。ADMIN / OWNERは運用参照可能とする。
- 受取枠を行ロックし、有効な未決済注文と支払済み以降の注文がcapacityを超えないよう予約数を更新する。
- 有効なProduct、ACTIVEなRecipeVersion、ProductとRecipeの対応、有効な材料をサーバー側で検証する。
- 注文時の商品、レシピ版、材料・分量、原価、税率、価格をJSONとdecimal列に固定する。
- 商品の`selling_price`は税込売価とし、税抜小計は `税込合計 / (1 + tax_rate)` をBCMathで計算し、小数第2位へ四捨五入、税額は税込合計との差額とする。
- 現在庫は`stock_movements` SUMを正本とし、レシピ必要量に満たない場合は仮注文を拒否する。仮注文でStockMovementは作成しない。
- `Idempotency-Key`、transaction、DB一意制約で二重仮注文と二重枠予約を防ぐ。
- 注文作成をAuditLogに記録し、連絡先や決済情報は保存しない。

## 3. API

- `GET /api/stores`
- `GET /api/stores/{store}/pickup-slots`
- `POST /api/customer-orders`（Idempotency-Key必須）
- `GET /api/customer-orders`（本人の注文、運用者は全件）
- `GET /api/customer-orders/{customerOrder}`

## 4. 対象外

- 実決済SDK、Webhook、返金、カード情報取得。
- Sale / SaleItem / StockMovementの作成。
- 受付・調理中・受取可能・完了の状態遷移。
- アレルゲンマスタが現行schemaにないため、`allergen_snapshot_json`は空配列で固定し、マスタの独断導入は行わない。

## 5. 受入条件

- 注文後にProduct、RecipeVersion、Ingredient、moving_avg_costを変更してもsnapshotと金額が変わない。
- 枠上限、無効店舗、無効商品・材料、不整合レシピ、在庫不足を422で拒否する。
- 同じIdempotency-Keyとpayloadの再送は同じ注文を返し、注文・枠数・監査を重複させない。
- 本人以外のUSERが注文を参照できない。
- PostgreSQL / SQLiteのmigrationとFeature Testが成功する。
