# Codex 実装指示書（ベジフル丹羽・スムージー事業）

## 0. この指示書の目的

この文書は、Codex が「ベジフル丹羽・スムージー事業 仕入・在庫・販売・粗利管理システム」を安全かつ段階的に実装するための最上位実装ガイドである。

Codex は本指示書と上位設計書を必ず読み、上位設計書の仕様を最優先する。仕様にない重要事項を独断で確定してはならない。実装上の補完が必要な場合は、`docs/decisions.md` に以下を記録すること。

- 論点
- 仮決定
- 判断理由
- 代替案
- 影響範囲
- 後で確認すべき事項

不明点が実装を止めない軽微なものなら仮決定して進めてよいが、会計、在庫評価、決済、権限、取消、データ削除、個人情報、外部連携に関する事項は勝手に確定しないこと。

---

## 1. プロジェクト概要

プロジェクト名:

**ベジフル丹羽・スムージー事業 仕入・在庫・販売・粗利管理システム**

上位設計:

**「ベジフル丹羽_仕入在庫販売粗利管理システム_設計書一式」Ver.1.2（2026-09-03）**

目的:

- 店主の経験と記憶に依存している仕入・在庫・販売・粗利管理を可視化する。
- 誰でも売上、在庫、原価、粗利を把握できる状態にする。
- レシピと販売を連携し、販売実績から材料使用量を自動計算する。
- 仕入、入荷、在庫、棚卸、廃棄を一つのデータフローで管理する。
- 顧客がスマートフォンでマイレシピを作成し、注文・カード決済できる仕組みを構築する。
- 将来の需要予測、自動発注、レシピマーケット、多店舗化に拡張できる構造とする。

---

## 2. 現在の開発環境

リポジトリルート:

`~/projects/vegeful-niwa`

Laravel アプリケーション:

`~/projects/vegeful-niwa/src`

Docker 構成:

- app: PHP 8.4 FPM
- nginx: Nginx Alpine
- db: PostgreSQL 16
- node: Node.js 22

ホスト公開:

- Web: `8080:80`
- PostgreSQL はホストへ公開しない
- Laravel から PostgreSQL へは `db:5432` で接続する

Laravel `.env` の基本DB設定:

```env
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=vegeful
DB_USERNAME=vegeful
DB_PASSWORD=vegeful_dev_password
```

現在、Laravel 標準 migration は実行済みである。

---

## 3. 技術スタック

原則として以下を使用する。

- Laravel 13
- PHP 8.4
- Vue 3
- Vite
- PostgreSQL 16
- Nginx
- Docker / Docker Compose
- Composer 2
- Node.js 22

テスト:

- PHPUnit または Pest のどちらかに統一する。
- Laravel の標準構成から大きく外れない。

MVP 初期段階では Redis は必須にしない。

ただし Queue / Cache / Webhook 非同期処理が増えた場合に Redis を追加しやすい構成にする。

---

## 4. 最重要設計原則

以下は実装時に必ず守ること。

### 4.1 在庫

1. 在庫数量の正本は `stock_movements` とする。
2. 現在庫は `stock_movements` の集計で再構築できること。
3. キャッシュ・集計テーブルを作る場合も正本にはしない。
4. 入荷確定時に `PURCHASE` 在庫移動を作る。
5. 販売確定時にレシピ材料分の払出を作る。
6. 棚卸確定時は理論在庫との差額を `STOCKTAKE` として記録する。
7. 廃棄は `WASTE` 在庫移動として追跡可能にする。
8. 取消は元データの物理削除ではなく逆仕訳・取消履歴で残す。

### 4.2 販売・原価・粗利

販売確定時には以下を固定保存する。

- 商品
- レシピバージョン
- 販売単価
- 数量
- 材料構成
- 材料使用量
- 原価
- 粗利

後日、商品価格、標準原価、レシピを変更しても、過去の売上・粗利が変化してはならない。

販売確定処理は、最低でも以下を同一 DB トランザクションで行うこと。

- sale / sale_items 確定
- レシピ版参照固定
- 材料払出作成
- 原価固定
- 粗利計算

一つでも失敗した場合は全てロールバックする。

### 4.3 入荷・移動平均原価

入荷確定処理は最低でも以下を同一 DB トランザクションで行う。

- receipt / receipt_items 確定
- `PURCHASE` stock movement 作成
- 移動平均原価再計算

移動平均原価は、例として以下の考え方を使う。

`新平均原価 = (旧在庫数量 × 旧平均原価 + 入荷数量 × 入荷単価) / (旧在庫数量 + 入荷数量)`

端数処理方法は上位設計に従い、不明な場合は `docs/decisions.md` に記録する。

### 4.4 数値型

数量:

`numeric(14,3)` を基本とする。

金額:

`numeric(14,2)` を基本とする。

率:

`numeric(7,4)` または上位設計指定。

標準原価・移動平均原価等の単価:

`numeric(14,4)` を基本とする。

PHP / JavaScript の binary floating point を金額・原価・数量の最終計算ロジックに使用しない。

### 4.5 日時

DB は `timestamptz` を基本とする。

表示タイムゾーン:

`Asia/Tokyo`

業務日が必要なテーブルでは、時刻とは別に `date` 型の業務日を保持する。

### 4.6 削除

マスタ:

原則 `active=false` による論理無効化。

取引:

原則物理削除禁止。

販売、仕入、入荷、在庫、棚卸、廃棄、決済は取消・訂正履歴を残す。

---

## 5. MVP 対象機能

以下を MVP 対象とする。

- 商品管理
- 原材料管理
- 仕入先管理
- 仕入管理
- 入荷管理
- 在庫管理
- 在庫移動履歴
- 棚卸管理
- 廃棄管理
- 標準レシピ管理
- レシピバージョン管理
- マイレシピ作成・保存・複製・再利用
- 販売管理
- 販売取消
- 材料自動払出
- 移動平均原価
- 原価管理
- 粗利管理
- 粗利率
- 基本ダッシュボード
- CSV 出力
- スマホ注文
- カード決済連携用抽象化層
- 店舗調理受付
- モバイル運用コンソール
- 権限管理
- 監査ログ

MVP 外:

- AI 需要予測
- 完全自動発注
- 高度な仕入先自動選定
- 公開コミュニティ
- コメント
- 通報
- レシピランキング
- レシピマーケット
- 売上分配
- 高度なロット・期限管理
- 多店舗間在庫移動
- 多店舗連結分析

MVP 外機能のために、MVP のDBやサービス構造を必要以上に複雑化しない。

---

## 6. 主なロール

最低限以下を実装する。

- `ADMIN`
- `OWNER`
- `BUYER`
- `INPUT`
- `REVIEWER`
- `USER`

Seeder で作成する。

権限制御は Controller の if 文へ散在させず、Laravel Policy / Gate を使用する。

重要な権限変更は監査ログへ保存する。

---

## 7. 主要テーブル

上位設計書を正とする。以下は最低限の対象。

### 7.1 users

- id bigint PK
- login_id varchar(100) unique not null
- display_name varchar(100) not null
- email varchar(255) unique nullable
- password_hash varchar(255) not null
- status varchar(20) not null
- last_login_at timestamptz nullable
- created_at
- updated_at

status 候補:

- ACTIVE
- LOCKED
- INACTIVE

Laravel 標準 users migration と上位設計との差分を確認し、必要なら安全に作り直す。

### 7.2 roles

- id bigint PK
- code varchar(30) unique not null
- name varchar(100) not null

### 7.3 user_roles

- user_id bigint PK/FK
- role_id bigint PK/FK

複合主キーまたは等価な一意制約を設定する。

### 7.4 products

- id bigint PK
- product_code varchar(30) unique not null
- name varchar(120) not null
- category_code varchar(30) not null
- selling_price numeric(14,2) not null check >= 0
- tax_rate numeric(5,4) not null
- active boolean not null
- created_at
- updated_at

### 7.5 ingredients

- id bigint PK
- ingredient_code varchar(30) unique not null
- name varchar(120) not null
- base_unit varchar(10) not null
- standard_cost numeric(14,4) not null
- moving_avg_cost numeric(14,4) not null
- minimum_stock numeric(14,3) not null
- safety_stock numeric(14,3) not null
- active boolean not null
- created_at
- updated_at

### 7.6 suppliers

上位設計書の定義に従う。

Codex は設計書を確認し、フィールドを推測で増減しない。

### 7.7 recipes

標準レシピとマイレシピを識別可能にする。

ユーザー所有レシピでは `user_id` を保持する。

### 7.8 recipe_versions

レシピ更新時に過去販売データへ影響を与えないため、レシピ本体と版を分離する。

一度販売で参照された版を上書きしない。

### 7.9 recipe_version_items

- recipe_version_id
- ingredient_id
- quantity
- unit
- base_quantity
- sequence 等

上位設計を優先する。

### 7.10 purchases / purchase_items

発注・仕入情報を保持する。

発注確定・入荷との状態遷移を明確にする。

### 7.11 receipts / receipt_items

入荷事実を保持する。

入荷確定時に stock movement と原価更新を行う。

### 7.12 stock_movements

在庫の最重要テーブル。

最低限、以下を追跡できること。

- ingredient_id
- movement_type
- quantity
- occurred_at
- business_date
- reference_type
- reference_id
- reason
- created_by

movement_type 候補:

- PURCHASE
- SALE
- STOCKTAKE
- WASTE
- ADJUSTMENT
- CANCEL

正式コードは上位設計を優先する。

### 7.13 sales / sale_items

販売確定時のスナップショットを保存する。

sale_items には後から商品やレシピが変わっても過去データを復元できるだけの情報を固定する。

### 7.14 inventory_counts

理論在庫と実在庫の差異を記録し、確定時に STOCKTAKE movement を作る。

### 7.15 wastes

- ingredient_id
- quantity
- reason
- business_date
- operator

等を保持し、在庫と連動する。

### 7.16 audit_logs

最低限以下を記録する。

- user_id
- action
- target_type
- target_id
- before_data
- after_data
- reason
- occurred_at
- IP / user agent（必要性を検討）

機密情報、カード情報、パスワードを監査ログへ保存しない。

---

## 8. 業務整合性ルール

以下を DB 制約、Application Service、Feature Test で守る。

### D01

有効商品には有効な標準レシピ版が最低1つ必要。

単一食材の商品では「1材料 = 1商品」のレシピでもよい。

### D02

販売確定時には以下を同一トランザクションで行う。

- sale_items 作成/確定
- 在庫払出
- 原価固定

### D03

入荷確定時には以下を同一トランザクションで行う。

- receipt_items 確定
- PURCHASE stock movement 作成

### D04

棚卸確定時は実在庫と理論在庫との差を STOCKTAKE movement にする。

### D05

負在庫発生時は警告する。

運用設定により禁止または理由必須で許可できる構造を想定する。

MVP の推奨初期値は「理由必須で許可」だが、上位設計に明示があればそれを優先する。

### D06

異なる単位を使用する場合、基準単位へ変換して在庫計算する。

単位換算係数の変更は過去取引に遡及適用しない。

---

## 9. Laravel 実装方針

Controller は薄くする。

Controller の責務:

- Request 受領
- 認可
- Application Service 呼び出し
- Resource / Response 返却

業務ロジックは以下へ分離する。

- `app/Services`
- 必要に応じて `app/Domain`
- 状態遷移が複雑な場合は専用 Action / UseCase

推奨例:

- `ConfirmReceiptService`
- `ConfirmSaleService`
- `CancelSaleService`
- `ConfirmInventoryCountService`
- `RecordWasteService`
- `RecalculateMovingAverageCostService`

重要な確定処理では必ず `DB::transaction()` を使う。

FormRequest を使用する。

API Resource を使用し、Eloquent Model をそのまま JSON 返却しない。

状態コードは PHP Enum を優先する。

Mass Assignment を無制限にしない。

N+1 を避ける。

DB で守れる整合性は FK / UNIQUE / CHECK でも守る。

---

## 10. Vue 3 実装方針

Vue 3 + Vite を Laravel に統合する。

原則:

- Composition API
- `<script setup>`
- API 通信層を components に直接散在させない
- 共通 API client を作る
- 入力バリデーションエラーを統一表示する
- PC / iPad / スマートフォンで利用可能なレスポンシブUI

画面ごとに巨大コンポーネントを作らない。

最低限以下に分割する。

- pages
- components
- composables
- services/api
- stores（必要になった場合のみ）

Pinia は状態共有が必要になった段階で導入してよい。

---

## 11. API 設計

REST を基本とする。

例:

- `GET /api/products`
- `POST /api/products`
- `GET /api/products/{id}`
- `PUT /api/products/{id}`
- `DELETE` は原則マスタ無効化の意味で使用するか、専用 deactivate endpoint を検討する

業務確定処理は CRUD と分ける。

例:

- `POST /api/receipts/{receipt}/confirm`
- `POST /api/sales/{sale}/confirm`
- `POST /api/sales/{sale}/cancel`
- `POST /api/inventory-counts/{inventoryCount}/confirm`

同じ確定 API が二重送信されても二重在庫移動が発生しないようにする。

---

## 12. 認証・認可

管理画面と顧客向け画面を区別する。

認証方式は Laravel の現行標準に自然な方式を優先し、SPA/API 構成に適した方式を選ぶ。

採用前に `docs/decisions.md` に方式と理由を記録する。

管理ユーザーと一般 USER の権限境界を明確にする。

以下は必ず権限制御する。

- 商品編集
- 原材料編集
- 仕入先編集
- 仕入確定
- 入荷確定
- 棚卸確定
- 販売取消
- 廃棄登録
- 原価閲覧
- 粗利閲覧
- ユーザー権限変更

---

## 13. カード決済

カード番号、セキュリティコードを自社システムへ送信・保存しない。

決済代行事業者の SDK または Hosted Payment Page を使用する。

MVP では決済事業者に依存しすぎない抽象化層を作る。

例:

`PaymentGatewayInterface`

メソッド候補:

- createPayment
- confirmPayment
- cancelPayment
- refundPayment
- verifyWebhook

Webhook は必ず冪等化する。

最低限以下を記録する。

- provider
- provider_payment_id
- status
- amount
- currency
- requested_at
- confirmed_at
- failed_at

カード番号/CVC/PIN 等は保存しない。

決済 Provider の具体的採用は仕様確定前に独断で決めない。

---

## 14. スマホ注文・調理ステータス

顧客はスマートフォンから以下を実行可能にする。

- ログイン
- マイレシピ作成
- レシピ保存
- レシピ複製
- 商品・レシピ選択
- 注文
- カード決済
- 注文状況確認

店舗側は最低限以下のステータスを扱えること。

- 受付
- 調理中
- 受取可能
- 完了
- 取消

正式コード値は上位設計に従う。

状態遷移は Service 層で一元管理し、不正遷移を拒否する。

---

## 15. モバイル運用コンソール

店舗スタッフ向けにスマートフォン / タブレットで利用できる操作画面を作る。

対象:

- 未確認入力
- 承認待ち
- 差戻し
- 入荷確認
- 棚卸確認
- 調理受付
- 同期・処理エラー

操作対象は権限で絞り込む。

重要な承認・差戻しは audit_logs に残す。

---

## 16. 監査ログ・エラーログ

監査ログ対象:

- ログイン重要イベント
- 権限変更
- マスタ重要変更
- 仕入確定
- 入荷確定
- 販売確定
- 販売取消
- 棚卸確定
- 廃棄
- 承認
- 差戻し
- 決済状態変更

監査ログを通常アプリログだけに依存しない。

アプリケーションエラーには correlation/request ID を付与できる構造を検討する。

ログへ以下を出さない。

- password
- password_hash
- card number
- CVC
- access token
- secret key
- session secret

---

## 17. テスト方針

各縦スライスで最低限以下を作る。

- Migration / DB constraint test
- Model relation test
- Validation test
- Authorization test
- Feature test
- Service test

重要トランザクションでは必ず rollback テストを作る。

例:

入荷確定処理の途中で stock movement 作成に失敗した場合、receipt の状態も確定してはならない。

販売確定処理の途中で材料払出に失敗した場合、sale だけ確定してはならない。

二重送信テスト:

- confirm sale
- confirm receipt
- confirm stocktake
- payment webhook

---

## 18. Seeder / Factory

最低限以下を用意する。

Seeder:

- RolesSeeder
- AdminUserSeeder（開発環境限定）
- MasterSampleSeeder（必要に応じて）

RolesSeeder:

- ADMIN
- OWNER
- BUYER
- INPUT
- REVIEWER
- USER

Factory:

- UserFactory
- ProductFactory
- IngredientFactory
- SupplierFactory
- RecipeFactory
- PurchaseFactory
- ReceiptFactory
- SaleFactory

テストが大量の手書き fixture に依存しないようにする。

---

## 19. 実装フェーズ

### Phase A: 基盤

1. 現状リポジトリ調査
2. Vue 3 + Vite 統合
3. 認証方式決定・実装
4. roles / user_roles
5. Policy / Gate
6. 共通例外処理
7. audit_logs
8. PHPUnit/Pest 整備
9. formatter / lint
10. README 起動手順更新

### Phase B: マスタ

1. products
2. ingredients
3. suppliers
4. recipes
5. recipe_versions
6. recipe_version_items
7. CRUD API
8. 管理画面 CRUD
9. Validation
10. Policy
11. Feature Test

### Phase C: 仕入・入荷・在庫

1. purchases
2. purchase_items
3. receipts
4. receipt_items
5. stock_movements
6. 入荷確定
7. 移動平均原価更新
8. 理論在庫照会
9. 在庫履歴
10. 取消/訂正

### Phase D: 販売・粗利

1. sales
2. sale_items
3. レシピ版固定
4. 販売確定
5. 材料自動払出
6. 原価固定
7. 粗利計算
8. 販売取消
9. 日別売上
10. 商品別粗利

### Phase E: 棚卸・廃棄

1. inventory_counts
2. 棚卸入力
3. 棚卸確定
4. STOCKTAKE movement
5. wastes
6. WASTE movement
7. 差異一覧
8. 廃棄率表示

### Phase F: スマホ注文・決済・調理

1. 顧客認証
2. マイレシピ編集
3. 注文作成
4. 注文明細
5. PaymentGatewayInterface
6. 決済状態管理
7. Webhook 冪等化
8. 調理ステータス
9. 顧客注文状況
10. 店舗受付画面

### Phase G: ダッシュボード・運用

1. 当日売上
2. 当日原価
3. 当日粗利
4. 粗利率
5. 現在庫
6. 在庫不足候補
7. 廃棄量
8. 月次推移
9. CSV
10. モバイル運用コンソール

---

## 20. Codex の作業単位

一度に全システムを実装してはならない。

原則:

**1チケット = 1機能または1縦スライス**

各チケット開始時に必ず出力する。

1. 対象仕様
2. 実装範囲
3. 非対象
4. 変更予定ファイル
5. DB変更
6. API変更
7. UI変更
8. テスト計画
9. リスク / 未確定事項

その後実装する。

実装完了時に必ず行う。

1. migration 実行
2. automated test
3. formatter / lint
4. Docker 上で動作確認
5. DB transaction 境界確認
6. 権限制御確認
7. 二重送信確認
8. `docs/implementation-log.md` 更新

---

## 21. Codex が勝手にしてはいけないこと

- 上位設計書と矛盾するDB設計への変更
- 既存 migration の無断破壊
- 既存データを失う migration
- `migrate:fresh` の無断実行
- Docker volume の無断削除
- `docker compose down -v` の無断実行
- 本番データ削除
- 取引履歴の物理削除
- 負在庫ルールの独断変更
- 原価計算方式の独断変更
- 決済事業者の独断決定
- `.env` の secret を Git commit
- カード情報保存
- 認証・権限制御の省略
- テストを削除して成功扱いにする
- failing test を skip にして解決扱いにする

---

## 22. Git 運用

Codex は大きな変更を一括コミットしない。

推奨:

- `feature/foundation`
- `feature/product-master`
- `feature/ingredient-master`
- `feature/receipt-confirmation`
- `feature/sale-confirmation`

コミットは意味のある単位にする。

例:

- `feat: add product and ingredient masters`
- `feat: implement receipt confirmation transaction`
- `test: add rollback tests for sale confirmation`

自動生成ファイルを無意味に大量変更しない。

---

## 23. ドキュメント

以下を維持する。

`README.md`

- 起動方法
- 初回セットアップ
- migration
- seed
- frontend build
- test

`docs/decisions.md`

- 未確定仕様
- 仮決定
- 設計判断

`docs/implementation-log.md`

- 日付
- チケット
- 実装内容
- migration
- API
- tests
- known issues

`docs/api.md`

API が増えた段階で作成する。

---

## 24. Done 条件

機能を Done にしてよいのは以下を満たした場合のみ。

- 正常系 Feature Test が通る
- 主要異常系 Feature Test が通る
- Validation Test が通る
- Authorization Test が通る
- DB 制約テストが通る
- 重要処理の rollback Test が通る
- 二重送信 / Webhook 冪等性 Test が通る（該当機能）
- migration が新規DBで通る
- seeder が通る
- Docker 上で動作する
- lint / formatter が通る
- README または docs が更新されている
- secret が Git に含まれていない

---

## 25. 最初に Codex が行う作業

まだ大量実装を開始しないこと。

まずリポジトリ全体と上位設計を読み、以下を報告する。

1. 現在のディレクトリ構造
2. Docker 構成
3. Laravel バージョン
4. PHP バージョン
5. PostgreSQL 接続状態
6. Node / npm 状態
7. Vue 導入状況
8. 上位設計との差分
9. migration の現状
10. MVP 実装バックログ
11. migration 作成順
12. 最初の3チケット案
13. 未確定事項一覧

この段階では既存ファイルを無断で大規模変更しない。

---

## 26. 最初の3チケット

### Ticket 001: Vue 3 + Vite 基盤

目的:

Laravel 13 と Vue 3 を正しく統合し、Docker 環境から画面を表示できる状態にする。

Done:

- Vue 3 導入
- `@vitejs/plugin-vue`
- Laravel Vite 設定
- 基本 App component
- API client 基盤
- `npm run build` 成功
- Docker/Nginx 経由表示確認

### Ticket 002: 認証・ロール基盤

目的:

管理者・店主・仕入担当・入力担当・確認担当・一般ユーザーを扱える認証・認可基盤を構築する。

Done:

- users 上位設計整合
- roles
- user_roles
- RolesSeeder
- Policy/Gate 基盤
- ログイン
- 権限テスト

### Ticket 003: 商品・原材料マスタ

目的:

在庫・販売・レシピの基礎となる商品と原材料を実装する。

Done:

- products migration/model/factory
- ingredients migration/model/factory
- FormRequest
- Policy
- API Resource
- CRUD API
- Vue CRUD 画面
- Feature Test
- DB constraint test

---

## 27. Codex へ最初に入力するプロンプト

以下をそのまま Codex に渡す。

```text
このリポジトリは「ベジフル丹羽・スムージー事業 仕入・在庫・販売・粗利管理システム」です。

最初にリポジトリルートの CODEX_INSTRUCTIONS.md と docs 配下の上位設計書をすべて読んでください。

Laravel アプリケーションは ./src にあります。
Docker Compose、Nginx、PostgreSQL、Node の構成はリポジトリルート側にあります。

上位設計を最優先としてください。
重要な未確定事項を独断で仕様化しないでください。

まず実装は開始せず、次の内容だけを調査・報告してください。

1. 現在のリポジトリ構造
2. Laravel / PHP / Node / PostgreSQL / Docker の状態
3. Vue 3 / Vite の導入状況
4. 現在存在する migration とテーブル
5. 上位設計との差分
6. MVP の実装バックログ
7. migration の推奨作成順
8. 最初の3チケット案
9. 未確定仕様と確認事項
10. 既存環境を壊す可能性がある操作の有無

絶対に以下を勝手に実行しないでください。

- migrate:fresh
- docker compose down -v
- Docker volume 削除
- DBデータ削除
- 既存 migration の破壊的変更
- .env や secret の Git commit

調査結果を提示したところで一旦停止してください。
私が確認した後、Ticket 001 から実装を開始します。
```

---

## 28. Ticket 実装時の標準プロンプト

各 Ticket では以下の形式で指示する。

```text
CODEX_INSTRUCTIONS.md と上位設計書に従って Ticket XXX を実装してください。

実装前に、
- 対象仕様
- 変更予定ファイル
- DB変更
- API変更
- UI変更
- テスト計画
- リスク
を提示してください。

その後、実装してください。

実装後は、
- migration
- test
- lint/format
- Docker 上での動作確認
を実行してください。

失敗した場合は原因を調査して修正し、テストを無効化して成功扱いにしないでください。

最後に docs/implementation-log.md を更新し、変更内容、テスト結果、残課題を報告してください。
```

---

## 29. 優先順位

迷った場合は以下の順で優先する。

1. データ整合性
2. 在庫正確性
3. 原価・粗利正確性
4. 監査可能性
5. セキュリティ
6. 操作ミス防止
7. 保守性
8. UI の使いやすさ
9. パフォーマンス最適化
10. 将来拡張

MVP では「高度だが複雑な仕組み」より「正しく動き、誰でも確認できる仕組み」を優先する。
