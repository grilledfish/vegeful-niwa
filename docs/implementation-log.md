# 実装ログ

## 2026-09-03 — Ticket 001: Vue 3 + Vite基盤

- 実装内容: Vueプラグイン、Vueマウント、レスポンシブ基本レイアウト、pages/components/composables/services構成、共通API clientを追加した。
- DB / migration: 変更なし。実行なし。
- API: 業務APIの追加なし。将来のAPI呼び出し用クライアント基盤のみ追加した。
- UI: Laravelのルート画面をVue 3アプリケーションのマウント画面へ変更した。
- 検証:
  - `docker compose exec node npm run build`: 成功
  - `docker compose exec app php artisan test`: 2 tests / 2 assertions 成功
  - `docker compose exec app ./vendor/bin/pint --test`: 26 files 成功
  - Nginxコンテナ内部から `/` のHTML、Vite生成CSS/JavaScript参照、`#app` マウントポイントを確認
- 既知事項: 認証・ルーティング・業務画面はTicket 002以降。SanctumのCSRF初期化は認証実装時に共通API clientへ追加する。

## 2026-09-04 — Ticket 002: 認証・利用者・ロール基盤

- 実装内容: `users` を設計書準拠へ変更し、`UserStatus` Enum、`Role` モデル、rolesリレーション、`hasRole` / `hasAnyRole`、6ロールのGateを追加した。Laravel Session + Sanctumを正式手順で導入し、パスワードは `password_hash` のhashed castとLaravel Hash機構で管理する。
- DB / migration: 初期users migrationを `login_id`、`display_name`、nullable `email`、`password_hash`、制約付き `status`、`last_login_at`、timestamptz timestampsへ変更した。`roles`、複合主キー付き`user_roles`、Sanctum `personal_access_tokens` migrationを追加した。
- Seeder: `RolesSeeder` で ADMIN（管理者）、OWNER（経営者）、BUYER（仕入担当）、INPUT（入力担当）、REVIEWER（確認担当）、USER（一般利用者）を登録する。`AdminUserSeeder` はlocal環境かつ `SEED_ADMIN_LOGIN_ID` / `SEED_ADMIN_PASSWORD` 設定時のみ初期管理者を作成する。
- API: `POST /api/login`、`POST /api/logout`、`GET /api/me` を追加した。ACTIVEのみログインを許可し、資格情報不一致は401、LOCKEDは423、INACTIVEは403とする。成功時はセッションID再生成と `last_login_at` 更新を行い、Resourceで機微情報を除外する。
- UI: `LoginPage` と `useAuth` composableを追加し、起動時の `/api/me`、CSRF cookie取得後のlogin、logout、未認証/認証済み画面切替を実装した。共通API clientへXSRFヘッダー処理を追加した。
- テスト結果: `migrate:fresh --seed` 成功。`php artisan test` は15 tests / 36 assertions成功。`./vendor/bin/pint --test` は39 files成功。`npm run build` 成功。
- 今後の課題: セッション有効期間、ログイン失敗回数に基づく自動ロック、管理者の追加認証、本人確認、業務機能単位のPolicy、認証・権限変更の監査ログは上位設計どおり後続チケットで確定・実装する。

## 2026-09-04 — Ticket 003: 商品・原材料・仕入先マスタ

- 実装内容: 商品・原材料・仕入先の有効/無効管理、認証済み管理API、検索・並び順・ページネーション、レスポンシブVue管理画面を追加した。物理DELETE APIは設けていない。
- DB / migration: `products`、`ingredients`、`suppliers` を新規作成した。業務コードのUNIQUE、必須列のNOT NULL、金額・率・原価・数量の非負CHECK、`active=true` を設定し、日時はtimestamptzとした。
- Model: `Product`、`Ingredient`、`Supplier` と各Factoryを追加した。更新可能属性を限定し、decimal castは精度を保持する文字列、activeはbooleanとして扱う。
- API: 3マスタそれぞれに一覧・登録・詳細・PUT/PATCH更新を追加し、Resourceで公開形式を固定した。一覧はactive、コード、名称、許可済み列の並び順、1〜100件のページサイズに対応する。
- Policy / Gate: `ProductPolicy`、`IngredientPolicy`、`SupplierPolicy` を追加し、Controllerでは標準Policy actionを認可する。暫定ロール詳細はADR-007参照。
- UI: 商品・原材料・仕入先について一覧・登録・編集、有効/無効切替、無効化確認、検索、ページ送り、項目別validation、403・通信エラー表示を追加した。decimal入力はJavaScriptで演算せず文字列のまま送信する。
- validation: 登録・更新用Form Requestを各マスタに追加した。必須、桁数、decimal精度、非負、boolean、メール形式、更新時の自己除外付きコード重複検証を実装した。
- テスト結果: `migrate:fresh --seed` 成功。`php artisan test` は53 tests / 120 assertions成功。`./vendor/bin/pint --test` 成功。`npm run build` 成功。
- 未決事項: 正式なマスタ別権限、正式な単位コード・換算方式、入荷運用後のmoving_avg_cost手動訂正権限と監査方法は業務承認待ち。
- 次Ticketへの引継事項: purchases等からsuppliers / ingredientsをFK参照し、無効マスタを新規取引で選択不可にすること。入荷確定トランザクションでmoving_avg_costを正確なdecimal計算により更新し、マスタ重要変更のaudit_logsを監査基盤Ticketで実装すること。

## 2026-09-04 — Ticket 004: 発注・仕入情報基盤

- 実装内容: 発注ヘッダ・複数明細の下書き登録/更新、一覧・詳細、確定、取消、状態遷移を実装した。発注番号はサーバー採番し、確定・取消は行ロック付きDBトランザクションで処理する。
- DB / migration: `purchases` と `purchase_items` を追加した。業務番号UNIQUE、仕入先・原材料・操作ユーザーFK、状態CHECK、数量>0、単価・金額・累計入荷量>=0、NOT NULLを設定した。親子とも物理DELETE APIはなく、親FKはRESTRICTとした。
- Model: `Purchase` / `PurchaseItem`、`PurchaseStatus` Enum、Factory、supplier/items/ingredient/createdBy/confirmedBy/cancelledBy relationを追加した。
- API: 一覧、登録、詳細、PUT/PATCH更新、確定、取消を追加した。Resourceでdecimal文字列、原材料基準単位、後から無効化された参照マスタを返す。
- Policy / Gate: PurchasePolicyを追加した。ADMIN全操作、OWNER参照・確定・取消、BUYER全操作、INPUT参照・下書き登録更新、REVIEWER参照、USER不可。発注入力用にINPUTの仕入先参照を許可した。
- UI: 発注一覧、登録、編集、詳細、確定、取消を追加した。複数明細の追加・削除、activeな仕入先/原材料のみの選択、状態・日付等の検索、確定後編集不可、inactive化後の過去名称表示に対応した。
- validation: active仕入先・原材料、明細1件以上、数量>0、単価>=0、decimal桁数、日付、備考長をForm Requestで検証する。通常更新はServiceでDRAFTのみに制限する。
- テスト結果: `php artisan test` は70 tests / 177 assertions成功。Ticket 004追加分は17 tests / 57 assertions。`migrate:fresh --seed`、`./vendor/bin/pint --test`、`npm run build`はいずれも成功。
- 未決事項: ADR-008記載の正式採番、端数処理、取消承認・理由、入荷後の更新/取消条件、同一原材料複数明細の扱い。
- 次Ticketへの引継事項: receipts / receipt_items、ORDEREDからPARTIAL/RECEIVEDへの遷移、received_quantity更新、stock_movements、移動平均原価更新を同一確定トランザクションで実装する。CANCELLED発注からの入荷は禁止し、PARTIAL/RECEIVEDの取消条件を確定する。

## 2026-09-04 — Ticket 005: 入荷確定・在庫増加・移動平均原価更新

- 実装内容: 発注済みデータに対する入荷下書き登録/更新、一覧・詳細、部分/複数回入荷、確定、下書き取消、在庫一覧・移動履歴を追加した。確定処理は行ロック付き単一DBトランザクションとした。
- DB / migration: `receipts`、`receipt_items`、`stock_movements`を追加した。状態、正数入荷量、非負実単価、符号付き非ゼロmovement、FK、業務番号UNIQUE、NOT NULL/CHECKを設定した。receipt item由来のPURCHASEだけを部分一意indexで一件に限定し、同一referenceへの別typeの逆移動・訂正は許容する。現在庫列は追加していない。
- Model: `Receipt` / `ReceiptItem` / `StockMovement`、`ReceiptStatus` / `StockMovementType` Enum、Factory、発注・材料・担当者relationを追加した。
- API: receiptsの一覧・登録・詳細・PUT/PATCH・確定・下書き取消、`GET /api/inventory`、`GET /api/ingredients/{ingredient}/stock-movements`を追加した。数量・単価・在庫・原価はdecimal文字列で返す。
- Service / transaction: receipt→purchase→purchase_items→ingredientsの順にロックし、残数検証、receipt確定、PURCHASE movement、received_quantity更新、ORDERED/PARTIAL/RECEIVED再判定、moving_avg_cost更新を一括処理する。二重確定は状態とreceipt item由来PURCHASEの部分一意indexで防止する。
- Policy / Gate: ReceiptPolicyを追加した。ADMIN/BUYERは全操作、INPUTは参照・登録・更新・確定、OWNER/REVIEWERは参照、USERは不可。取消はADMIN/BUYERのDRAFTに限定した。
- UI: 入荷一覧・登録・編集・詳細・確定、発注残表示、複数明細、無効化済み材料の既存発注入荷、在庫一覧、原材料別movement履歴を追加した。
- validation: ORDERED/PARTIAL発注、発注明細所属、数量>0、単価>=0、decimal桁数、日付、明細重複をForm Requestと確定時ロック下の再検証で保証する。超過入荷は拒否する。
- テスト結果: `php artisan test` は88 tests / 262 assertions成功。Ticket 005追加分は18 tests / 85 assertions。SQLite・PostgreSQLの双方でstock movement一意性テストを確認。`migrate:fresh --seed`、`./vendor/bin/pint --test`、`npm run build`はいずれも成功。
- 未決事項: ADR-009記載の確定済み入荷取消・原価復元、正式採番、過納許容差、負在庫解消時原価、営業日切替、監査/Idempotency-Key共通基盤。
- 次Ticketへの引継事項: SALE/WASTE/STOCKTAKE等も同じ符号規則とstock_movements正本へ統合する。確定済み入荷取消は元movementを削除せず逆movementを作り、原価訂正方式を承認後に実装する。監査ログとAPI冪等キーを確定系処理へ追加する。

## 2026-09-04 — Ticket 006: 棚卸・廃棄・在庫調整

- 実装内容: 複数材料の棚卸下書き・更新・確定・取消、単一材料の廃棄下書き・更新・確定・取消、管理者向け即時在庫調整、一覧・詳細、在庫履歴連携を追加した。
- DB / migration: `inventory_counts` / `inventory_count_items` / `wastes` / `inventory_adjustments`を追加。番号UNIQUE、FK、NOT NULL、状態・数量CHECK、棚卸内材料UNIQUEを設定した。STOCKTAKE/WASTE/ADJUSTMENTは業務参照別の部分一意indexで二重計上を防ぎ、別typeの取消movementは許容する。
- Model: `InventoryCount` / `InventoryCountItem` / `Waste` / `InventoryAdjustment`と共通`InventoryDocumentStatus` Enumを追加し、decimal・日時castと担当者・材料relationを定義した。
- API: 棚卸と廃棄の一覧・登録・詳細・PUT/PATCH・確定・DRAFT取消、在庫調整の一覧・登録・詳細を追加した。DELETE APIは追加していない。
- Service / transaction: 棚卸確定は伝票→材料ID順にロックし、在庫台帳再集計、BCMath差異計算、明細更新、STOCKTAKE movement、確定を単一transactionで処理する。廃棄確定と在庫調整も材料ロックとmovement作成をtransaction化した。
- Policy / Gate: InventoryCountPolicy / WastePolicy / InventoryAdjustmentPolicyを追加。上位設計とADR-010の暫定ロール権限をAPIへ適用した。
- UI: 既存Vue構成内へ棚卸一覧・登録・編集・詳細・確定、廃棄一覧・登録・編集・詳細・確定、在庫調整一覧・登録・詳細を追加。在庫履歴へmovement理由・登録者を追加した。数量は文字列のまま送信する。
- validation: 棚卸1件以上・材料重複・非負実数、廃棄正数・正式理由コード、調整非0・理由必須をForm RequestとDB制約で検証する。
- テスト結果: Ticket 006はSQLite/PostgreSQLとも19 tests / 97 assertions成功。全体は107 tests / 359 assertions成功。`migrate:fresh --seed`、`./vendor/bin/pint --test`、`npm run build`、`git diff --check`はいずれも成功。
- 未決事項: ADR-010記載の正式採番、理論在庫の別スナップショット、承認閾値、調整理由コード、確定済み取消、監査・再認証・Idempotency-Key。
- 次Ticketへの引継事項: Ticket 007でも現在庫正本と符号規則を維持する。販売等の出庫確定は材料ID順ロックと単一transactionを踏襲し、確定済み取消は元movementを削除せず反対符号movementで設計する。

## 2026-09-05 — Ticket 007: レシピ・レシピバージョン管理

- 実装内容: STANDARD / MY Recipe、Version 1 DRAFT同時作成、基本情報更新、レシピ複製、版履歴、ACTIVEからのDRAFT複製、材料CRUD、DRAFT公開、公開版immutable化を実装した。販売・SALE movement・原価・粗利処理は追加していない。
- DB / migration: `recipes` / `recipe_versions` / `recipe_version_items`を追加。種別とowner整合、状態、正数版番号・数量のCHECK（SQLiteはtrigger）、ユーザー・原材料FK、Recipe単位版番号UNIQUE、Version単位材料UNIQUE、ACTIVE部分UNIQUE INDEXを設定した。
- Model: `Recipe` / `RecipeVersion` / `RecipeVersionItem`、`RecipeType` / `RecipeVersionStatus` Enum、各Factory、owner / creator / versions / activeVersion / items / ingredient relationとdecimal castを追加した。
- Service: `RecipeService`へ作成・基本情報更新・MY複製・未公開Recipe削除、`RecipeVersionService`へロック付き連番DRAFT作成・ACTIVE材料コピー・DRAFT note/材料CRUD・公開transactionを実装した。
- Controller / Resource / Request: Recipe / Version / Item Controller、Resource、用途別Form Requestを追加し、Eloquent直接返却を避けた。quantityは`numeric(14,3)`相当のdecimal文字列として検証・返却する。
- Policy: STANDARD変更はADMIN / OWNER、MY変更はowner本人だけとした。STANDARDは全認証ユーザー、MYは本人とADMIN / OWNERが閲覧できる。Controllerでrole文字列を直接比較せずPolicyを通す。
- API: recipes CRUD、duplicate、versions一覧/作成、recipe-version詳細/更新/publish、item登録/更新/削除、レシピ入力用active原材料一覧を追加した。
- Vue: レシピ一覧（種類・所有者・ACTIVE版・更新日時）、登録・編集・複製・削除、詳細、Version履歴、DRAFT材料追加編集削除・公開、ACTIVE / ARCHIVED閲覧専用表示を既存単一Vue画面へ追加した。
- Test: `RecipeManagementTest` 15 tests / 115 assertionsを追加し、Ticket指定の作成・owner・権限・連番・材料validation・重複・immutable・publish・旧ACTIVE archive・ACTIVE一意・DRAFTコピー・STANDARDからMY複製・DB制約を網羅した。
- 実行結果: PostgreSQL `migrate:fresh --seed`成功、Ticket 007は15 tests / 115 assertions成功、PostgreSQL全体とSQLite全体はいずれも122 tests / 474 assertions成功。Pintとnpm build、`git diff --check`は最終確認結果を完了報告へ記載する。
- 未決事項: ADR-011記載の公開済みRecipe廃止、複数DRAFT、材料0件公開、管理者代行、監査ログ、商品関連付けを後続Ticketで確認する。

## 2026-09-05 — Ticket 008: 商品・標準レシピ関連付け

- 実装内容: ProductからSTANDARD Recipe本体を参照し、現在ACTIVEのRecipeVersionを動的取得できる関連付け、変更、解除を実装した。販売・在庫払出・原価・粗利・販売時Version固定は追加していない。
- Migration: 既存migrationを変更せず、`products.standard_recipe_id`をnullableで追加した。recipesへのindex付きFKは`ON DELETE SET NULL`とし、SQLiteでは既存productsの生SQL定義との互換性のためネイティブALTER TABLEを使用する。
- Product / Recipe relation: Productへ`standardRecipe()` belongsTo、Recipeへ`products()` hasManyを追加した。ProductはRecipeVersion IDを保持しない。
- Service / Validation: `ProductService`を追加し、作成・更新・解除と、Recipe存在・STANDARD・ACTIVE Versionありの業務検証を一元化した。Form Requestでもnullable integer existsを検証する。
- API / Resource: Product一覧・詳細をeager loadし、`standard_recipe_id`とRecipe id/name、ACTIVE Version id/noを返す。`GET /api/product-recipes`はSTANDARDかつACTIVEありだけを返す。
- Policy: 関連付け操作は既存ProductPolicyのcreate/updateをそのまま利用し、Recipe編集権限は要求しない。選択APIはProductのviewAnyを認可する。
- Vue: 既存商品一覧へ標準レシピ名とACTIVE Version列、商品登録・編集フォームへ未設定を含むRecipe selectを追加した。選択肢は商品用APIの公開済みSTANDARDだけである。
- Test: `ProductRecipeAssociationTest` 11 tests / 51 assertionsを追加。STANDARD/MY、ACTIVE要件、設定・変更・解除、存在検証、Resource、publish後の動的参照、Version ID非保持、選択API、権限、既存CRUD、FK nullOnDeleteを確認した。
- PostgreSQL結果: `migrate:fresh --seed`成功。Ticket 008は11 tests / 51 assertions、全体は133 tests / 525 assertionsで成功した。
- SQLite結果: Ticket 008は11 tests / 51 assertions、全体は133 tests / 525 assertionsで成功した。
- 未決事項: ADR-012記載の関連変更監査、Recipe廃止、ACTIVE消失検知、販売確定時RecipeVersion・材料スナップショットを後続Ticketで実装・確定する。

## 2026-09-05 — Ticket 009: 販売登録・販売時RecipeVersion固定

- 実装内容: DRAFT販売の登録・更新・削除、明細追加・更新・削除、明細あり販売の確定、一覧・詳細、確定後immutable化を実装した。SALE StockMovement、在庫減算、材料払出、原価・粗利は追加していない。
- Migration: `sales` / `sale_items`を追加した。販売状態・日時index、ユーザーFK、正数数量・非負単価/金額・状態CHECKを設定した。ProductとRecipeVersionは`ON DELETE RESTRICT`、Saleから明細は`ON DELETE CASCADE`とし、SQLiteのCHECKは既存方針に合わせてtriggerでも保証する。
- Model / Enum: `Sale` / `SaleItem`、`SaleStatus`、Factoryを追加し、作成者・確定者・明細・商品・固定RecipeVersion relation、decimal文字列・日時・Enum castを定義した。Product / RecipeVersionへsaleItems relationを追加した。
- Service / transaction: `SaleService`へ販売作成・更新、明細追加更新削除、ProductからのRecipeVersion解決、BCMath金額計算、販売確定、DRAFT削除を集約した。商品変更と再固定、確定、削除はtransaction化し、確定時はSaleと明細をロックする。
- RecipeVersion固定: 明細作成または商品変更時だけSTANDARD RecipeのACTIVE Versionをサーバー解決してIDを保存する。Recipe未設定はnull、Recipe設定済みでACTIVEなしは409とし、クライアントの`recipe_version_id` / `unit_price`入力を禁止した。
- 金額: Productの`selling_price`を販売単価として固定し、BCMathで数量×単価を小数第2位へ四捨五入して明細金額を保存する。合計はResourceで明細金額から算出する。
- Policy: `SalePolicy`を追加した。ADMIN / OWNER / INPUTは登録・DRAFT更新・削除、ADMIN / OWNERは確定、REVIEWERを含む業務ロールは参照可能、BUYER / USERは販売操作不可とした。Controller内でrole比較せずPolicyを利用する。
- Controller / API / Resource: Sale / SaleItem Controller、用途別Form Request、SaleResource / SaleItemResourceを追加した。一覧・登録・詳細・更新・DRAFT削除、明細CRUD、確定APIを提供し、固定Recipe名・Version番号、作成者・確定者、明細数・合計を返す。
- Vue: 販売管理メニュー、販売一覧、DRAFTヘッダ入力、商品・数量による明細入力、サーバー固定単価・金額・RecipeVersion表示、明細編集削除、確定・DRAFT削除、CONFIRMED閲覧専用表示を追加した。
- Test: `SaleManagementTest` 15 tests / 118 assertionsを追加した。Ticket指定30項目を、RecipeVersion/価格固定、入力拒否、ACTIVEなし、金額精度、商品変更時再固定、DRAFT操作、確定監査、全immutable操作、権限、Resource、DB制約を含めて網羅した。
- PostgreSQL結果: `migrate:fresh --seed`成功。Ticket 009は15 tests / 118 assertions、全Feature Testは148 tests / 643 assertionsで成功した。
- SQLite結果: Ticket 009は15 tests / 118 assertions、全Feature Testは148 tests / 643 assertionsで成功した。
- 未決事項: ADR-013記載の販売単価上書き、値引き・税・端数、販売番号、返品・取消・訂正、監査・冪等性、Ticket 010の固定Versionを起点とするSALE movement・材料使用量・原価処理。

## 2026-09-05 — Ticket 010: SALE在庫払出・売上原価・粗利計算

- 実装内容: 販売確定transactionへ固定RecipeVersionからの材料展開、Ingredientロック、販売原価snapshot、負数SALE StockMovement、売上原価・粗利・粗利率表示を追加した。返品・取消・逆movement、税・値引きは追加していない。
- Migration: `sale_item_costs`を追加し、SaleItem CASCADE、Ingredient / RecipeVersionItem RESTRICTのFK、`(sale_item_id, ingredient_id)` UNIQUE、正数数量・非負単価/原価CHECKを設定した。stock_movementsにはSALE_ITEM・材料単位の部分UNIQUE indexを追加した。
- Model: `SaleItemCost`とFactoryを追加し、SaleItem / Ingredient / RecipeVersionItemに双方向relation、数量・単価・原価のdecimal castを定義した。
- Service / transaction: `SaleInventoryService`を追加した。SaleItemの固定RecipeVersionから材料を展開し、材料別必要量を集約、ID昇順でIngredientをロックし、確定時moving_avg_costからSaleItemCostとSALE movementを作成する。SaleServiceの既存confirm transaction内で全処理後にCONFIRMEDへ更新する。
- StockMovement: `movement_type=SALE`、数量は正数使用量の反対符号、単価はsnapshotと同一、`reference_type=SALE_ITEM`、`reference_id=SaleItem.id`、reasonはSale/明細ID、日時・業務日は販売日時から保存する。
- 原価・粗利: 使用数量はBCMathで販売数量×レシピ数量を小数第3位へ四捨五入し、材料原価は確定時単価との積を小数第2位へ四捨五入する。原価合計はsnapshotから算出し、粗利は売上－原価、粗利率は小数第2位四捨五入、売上0はnullとした。DRAFTは原価未確定のためnullを返す。
- Recipe例外: RecipeVersionなし商品と材料0件Versionはmovementなし・原価0で確定可能とする。負在庫は既存方針に合わせ、追跡可能なreason付きで許可する。
- API / Resource: 既存`POST /api/sales/{sale}/confirm`を在庫・原価同時反映へ拡張した。専用Cost CRUDは設けず、SaleItemへ原価・粗利・粗利率・材料原価内訳、Saleへ合計原価・粗利・粗利率を追加した。
- Vue: CONFIRMED販売詳細へ売上・原価・粗利・粗利率、明細別指標、固定RecipeVersion、折りたたみ材料原価内訳（材料名・数量・単位・確定単価・原価）を追加した。DRAFTは原価未確定と表示する。
- Test: `SaleInventoryAndProfitTest` 13 tests / 64 assertionsを追加した。材料展開、複数明細・材料、確定原価、端数、固定Version、snapshot不変、原価0、0除算、負在庫、二重防止、DB制約、API不存在、transaction rollbackを網羅した。
- PostgreSQL結果: `migrate:fresh --seed`成功。Ticket 010は13 tests / 64 assertions、全テストは161 tests / 707 assertionsで成功した。
- SQLite結果: Ticket 010は13 tests / 64 assertions、全テストは161 tests / 707 assertionsで成功した。
- 未決事項: ADR-014記載の負在庫警告・運用切替、取消・返品、正式な数量/金額端数、税・値引き、原価閲覧権限、監査ログ、Idempotency-Key。

## 2026-09-05 — Ticket 011: 売上・原価・粗利ダッシュボード

- 実装内容: CONFIRMED販売を対象とする期間summary、日別、月別、商品別、売上/粗利上位商品、同日数の前期間比較を追加した。需要予測、在庫予測、返品、税・決済は追加していない。
- Migration / index: 新規migrationなし。既存の`sales(status, sold_at)`、sale_itemsのsale/product FKおよび`(sale_id, sort_order)`、sale_item_costsのsale_item先頭UNIQUE/FK indexを利用し、重複indexを追加していない。
- Dashboard Service / SQL: SaleItemCostをSaleItem単位でSUMするサブクエリとsales / sale_items / productsを結合し、SUM、COUNT DISTINCT、GROUP BY、ORDER BY、LIMITをDB側で処理する。原価明細やSaleをEloquentで全件loadしない。
- 日時: from/toをAsia/Tokyoの開始時刻からUTC半開区間へ変換する。日・月bucketはPostgreSQLのtimezone/to_charとSQLiteのstrftime +9 hoursをService内で切り替える。
- 集計: 売上、snapshot原価、粗利、粗利率、販売数量、販売件数をdecimal文字列中心で返す。粗利率と増減率は小数第2位四捨五入、売上または前期間値0はnullとする。前期間は指定期間直前の同日数とする。
- API / Validation: sales-summary、sales-daily、sales-monthly、products、top-productsの5 APIを追加した。from/to必須、順序、最大366日、sort/direction、limit 1〜100をForm Requestで検証する。
- Policy: DashboardPolicyを追加し、経営情報をADMIN / OWNER / REVIEWERへ限定した。ControllerはGateを通しrole文字列を比較しない。
- Vue: ダッシュボードを追加し、今日・昨日・今月・先月・任意期間、6 KPIカード、前期間比、売上上位5商品、日別・月別・商品別表、loading/error/0件表示へ対応した。新規チャート依存は追加していない。
- Test: `SalesDashboardTest` 11 tests / 85 assertionsを追加した。CONFIRMED限定、DRAFT除外、複数材料の重複防止、日/月/商品別、順位/limit、前期間、0除算、snapshot不変、JST境界、期間Validation、権限を網羅した。
- PostgreSQL結果: `migrate:fresh --seed`成功。Ticket 011は11 tests / 85 assertions、全テストは172 tests / 792 assertionsで成功した。
- SQLite結果: Ticket 011は11 tests / 85 assertions、全テストは172 tests / 792 assertionsで成功した。
- Performance対応: DB集約、原価事前集約サブクエリ、既存index利用、最大366日、商品limit上限、nested eager load不使用により無制限取得とN+1を避けた。
- 未決事項: ADR-015記載の閲覧権限分離、店舗/カテゴリ/時間帯分析、取消・返品、税・値引き、集計キャッシュ導入基準。

## 2026-09-05 — Ticket 012R: Ticket 001〜011 ORM / Eloquentリファクタリング

- 目的: Ticket 001〜011の挙動を変えず、通常検索のRaw SQLとModelを迂回するQuery Builder起点をEloquent中心へ整理した。
- 調査: `src/app`、`src/database`、`src/routes`、`src/tests`のPHP 185ファイルを監査した。変更前は`DB::select` 0、`DB::statement` 70、`selectRaw` 4、`whereRaw` 14、`orderByRaw` 4、`groupByRaw` 1、`DB::raw` 0件だった。
- Eloquent化: Product / Ingredient / Supplier / Purchase / Receipt / InventoryCount / Recipe / Saleの一覧条件をLocal Scopeへ移し、case-insensitive検索を`whereLike()`、関連検索を`whereHas()`で表現した。Recipe一覧の閲覧範囲も`visibleTo()`へ移した。
- Controller: 8つの一覧Controllerと在庫一覧からRaw検索および複雑な条件組立てを除去し、検証済み入力をModel Scopeへ渡す構造にした。既存のsort、pagination、eager load、Resourceは維持した。
- Relation / Enum: `Recipe::activeVersion()`のACTIVE文字列を`RecipeVersionStatus`へ置換した。既存Relationは必要な関連を網羅していたため、不要な逆Relationは追加していない。
- Dashboard Service: salesと原価サブクエリを`Sale::query()` / `SaleItemCost::query()`起点へ変更し、日付bucketの並び順は選択aliasへの`orderBy()`へ置換した。SUM / COUNT DISTINCT / GROUP BYはDB集約を維持した。
- Query Builder / migration: 新規Query Builder専用処理やmigration変更はない。transaction、lock順序、在庫・原価・snapshotロジックは変更していない。
- 残存Raw SQL: migrationのPostgreSQL CHECK・部分UNIQUE INDEX、SQLite trigger・互換DDL、Dashboardの日/月bucketと集約式、sort_order null-lastのDB共通順序式を残した。いずれもSchema Builderでの同等表現またはDB集約性能・両DB同一順序の維持が困難なためである。
- N+1 / 性能: 既存`with()` / `load()`を維持し、追加ScopeはSQL条件へコンパイルされる。Dashboardは全件loadせず、集約サブクエリとDB側集計を継続する。
- 検証結果: PostgreSQLは`migrate:fresh --seed`と全172 tests / 792 assertions、SQLiteも全172 tests / 792 assertionsが成功した。Pint（199 files）、npm build、`git diff --check`も成功した。

## 2026-09-05 — Ticket 012: 在庫ダッシュボード・在庫不足警告

- Migration / safety stock: 新規migrationなし。Ticket 003で既に存在する`safety_stock numeric(14,3) NOT NULL`と非負CHECK、既存Ingredient cast / fillable / Form Request / Resource / Vue編集欄を再利用した。既存stock_movementsのingredient FK indexも再利用した。
- Model / Eloquent: Ingredientへ`stockMovements()` hasManyを追加した。現在庫、条件付き7日・30日SALE使用量、30日WASTE量を4つの`withSum()`相関サブクエリで一括取得し、movement全件loadやN+1を避けた。
- Service: `InventoryDashboardService`へsummary、原材料別一覧、不足一覧、状態判定、現在評価額、JST期間境界、Collection並び替えを実装した。現在庫と使用量は小数第3位、単価は第4位、評価額はBCMathで第2位へ整形する。
- Current stock / status: 全StockMovement数量合計を正本とし、movementなしは0。NEGATIVE / OUT_OF_STOCK / LOW_STOCK / OKをPHPで判定し、負在庫を補正せず、状態順もSQL CASEを使わずCollectionで処理する。
- Inventory value / snapshot: 現在庫×現在moving_avg_costを現在評価額とし、負評価も合計へ含める。SaleItemCost snapshotには触れず、過去販売原価は不変である。
- Usage: Asia/Tokyoの本日を基準にCarbonで7日・30日の開始日と翌日を作成し、共通の半開区間条件を使用する。SALEとWASTEは別々に集計し、APIでは使用量を正数表示する。
- API / Policy / Validation / Resource: summary、ingredients、low-stockの3 API、専用Policy・Form Request・Resourceを追加した。status / search / sort / direction / limit（最大100）を検証し、ADMIN / OWNER / BUYER / INPUT / REVIEWERを許可、USERを拒否する。
- Vue: ナビゲーションへ在庫ダッシュボードを追加し、原材料数・在庫金額・負在庫・在庫ゼロ・安全在庫未満KPI、検索・状態・並び順、原材料別現在庫・安全在庫・状態・原価・評価額・7日/30日使用量を表示する。
- Raw SQL / performance: Ticket 012追加コードにRaw SQL、DB固有関数、手動JOINはない。Ingredient 1クエリ内の`withSum()`サブクエリで集計し、状態・評価額だけをBCMath / Collectionで処理する。
- Test: `InventoryDashboardTest` 8 tests / 52 assertionsを追加し、全movement合計、movementなし、負在庫、全状態境界、安全在庫Validation、評価額・snapshot不変、7日/30日SALEとWASTE分離、summary、不足API、検索、権限を確認した。
- 実行結果: PostgreSQLは`migrate:fresh --seed`、Ticket 012の8 tests / 52 assertions、全180 tests / 844 assertionsが成功した。SQLiteもTicket 012の8 tests / 52 assertions、全180 tests / 844 assertionsが成功した。Pint（205 files）、npm build、`git diff --check`も成功した。

## 2026-09-06 — Ticket 013: 発注提案・推奨発注量算出

- Migration: 新規migrationなし。既存Ingredient、Purchase、PurchaseItem、Receipt、StockMovement、safety_stockだけで計算可能なため、DB列・意味・制約を追加していない。
- Relation: Ingredientへ`purchaseItems()` hasManyを追加した。既存`stockMovements()`と組み合わせ、現在庫はInventoryDashboardServiceの`withSum()`を再利用する。
- Service: `ReorderSuggestionService`を追加し、発注残、利用可能在庫、平均日次使用量、目標在庫、推奨数量、優先度、推定金額、summary、フィルタを集約した。補充日数は`DEFAULT_REPLENISHMENT_DAYS = 7`へ集約した。
- 発注残: PurchaseStatusのORDERED / PARTIALだけを対象に、PurchaseItemのordered_quantityからreceived_quantityを差し引く。RECEIVED / CANCELLED / DRAFTは除外し、部分入荷と異常な負数を扱う。
- 計算: `available_stock = current_stock + open_purchase_quantity`、`average_daily_usage = usage_30_days / 30`、`target_stock = safety_stock + average_daily_usage × 7`、`recommended = max(target - available, 0)`をBCMath・数量第3位で計算する。
- Priority / Supplier: 現在庫0以下をCRITICAL、安全在庫未満をHIGH、目標在庫未満をMEDIUM、それ以外をNONEとした。未入荷PurchaseItemの最新仕入先・単価を表示し、未設定でも提案対象から除外しない。単価がない場合はmoving_avg_costへフォールバックする。
- API / Policy / Validation / Resource: `GET /api/reorder-suggestions/summary`、`GET /api/reorder-suggestions/ingredients`、専用Policy、Request、Resourceを追加した。needs_order、priority、supplier_id、search、sort、direction、limitを検証する。Purchase作成権限とは分離し、ADMIN / OWNER / BUYER / REVIEWERのみ閲覧可能とした。
- Vue: 発注提案メニュー、KPI（発注対象数・緊急・高優先・推定総額）、説明注記、原材料別一覧、仕入先未設定表示、優先度色分け、発注要否・優先度・検索フィルタを追加した。Purchase作成ボタンは追加していない。
- ORM / Performance: Ticket 013追加コードにRaw SQLはない。Ingredient側の在庫・使用量は既存`withSum()`、発注残はPurchaseItemの一括Eloquent取得と`with('purchase.supplier')`で処理し、IngredientごとのN+1を避けた。read-onlyのためtransaction / lockは使用していない。
- Test: `ReorderSuggestionTest` 8 tests / 44 assertionsを追加。部分入荷、完了・取消除外、在庫・使用量・目標・推奨量、発注残抑制、4段階優先度、Supplier未設定、推定金額、フィルタ、権限、read-onlyを確認した。
- 実行結果: PostgreSQLは`migrate:fresh --seed`、Ticket 013の8 tests / 44 assertions、全188 tests / 888 assertionsが成功した。SQLiteもTicket 013の8 tests / 44 assertions、全188 tests / 888 assertionsが成功した。Pint（211 files）、npm build、`git diff --check`も成功した。

## 2026-09-06 — Ticket 014: 発注提案からPurchase下書き作成

- Service: `ReorderPurchaseService`を追加し、選択されたIngredientをサーバー側で最新の`ReorderSuggestionService`へ再照会した。仕入先、発注要否、利用可能な仕入先を再検証し、Supplierごとに1件のDRAFT PurchaseとPurchaseItemを作成する。
- 入力: quantityは推奨数量を初期値としつつユーザー上書きを許可し、unit_priceは推定単価を初期値として任意上書きを許可する。Supplier IDはクライアント値を使用せず、提案から解決する。同一Ingredient重複、0以下数量、存在しないIngredientはForm Requestで拒否する。
- Transaction / rollback: 複数Supplier分の作成を外側の単一`DB::transaction()`で囲み、部分成功を防止した。既存`PurchaseService`のDRAFT作成フローを再利用し、StockMovement・Receiptは作成しない。
- API / Policy: `POST /api/reorder-suggestions/create-purchases`を追加した。`PurchasePolicy::create`を通し、発注提案閲覧だけのREVIEWERや一般USERは作成できない。既存`PurchaseResource`をレスポンスへ再利用する。
- Vue: 発注提案一覧に行選択、数量・単価入力、仕入先表示、選択件数、確認ダイアログ、二重送信防止、作成結果通知、作成後再取得を追加した。仕入先未設定行は選択不可とした。
- Test: `ReorderPurchaseTest`を追加し、DRAFT作成、Supplier grouping、数量・単価上書き、再計算、Supplier未設定、重複・不正入力、権限、StockMovement非作成、失敗時の部分作成防止を確認する。
- PostgreSQL / SQLite: 既存Purchase構造とEloquent/Serviceのみを利用し、DB固有SQL・Migrationを追加していない。Ticket 013で定めたDRAFTを発注残へ含めない方針を維持するため、作成直後のopen_purchase_quantityはORDERED化まで増加しない。

## 2026-09-06 — Ticket 015: Purchase正式発注・発注残連携

- Migration: `purchases.ordered_at`を追加するMigrationを作成した。既存migrationは変更していない。
- Service / 状態遷移: `PurchaseService::orderPurchase()`を追加し、PurchaseとPurchaseItemを`lockForUpdate()`でロックしてDRAFTのみをORDEREDへ遷移させる。既存`confirm()`は互換のため同Serviceへ委譲する。
- 発注条件: Supplier存在、明細1件以上、数量正数、単価非負をtransaction内で検証する。ordered_at、confirmed_at、confirmed_byを同時に設定する。
- API / Policy: 既存`POST /api/purchases/{purchase}/confirm`を維持し、`POST /api/purchases/{purchase}/order`を追加した。`PurchasePolicy::confirm/order`でADMIN / OWNER / BUYERのみ正式発注を許可する。
- Immutable / 発注残: ORDERED以降は既存PurchaseServiceのDRAFT限定更新制御でSupplier・Ingredient・数量・単価を変更不可とした。ReorderSuggestionServiceは既存どおりORDERED / PARTIALだけを発注残へ含めるため、ORDERED直後から反映される。
- 在庫境界: 正式発注ではStockMovement、Receipt、moving_avg_costを変更しない。入荷確定は既存ReceiptServiceへ委譲する。
- Vue: Purchase詳細に正式発注確認、仕入先・明細数・総額表示、処理中disabled、ordered_at表示を追加した。ORDERED後は編集・明細操作を表示しない。
- Test: `PurchaseOrderingTest` 9 tests / 32 assertionsを追加し、DRAFT→ORDERED、ordered_at、発注残、Ticket 014連携、再発注拒否、immutable、権限、rollback、在庫非変更を検証した。既存PurchaseMasterTestとも回帰確認した。
- ORM / Raw SQL: Ticket 015追加コードにRaw SQLはない。既存Purchase / PurchaseItem Relationとtransactionを利用している。
- 実行結果: PostgreSQLは`migrate:fresh --seed`、Ticket 015の9 tests / 32 assertions、全204 tests / 953 assertionsが成功した。SQLiteもTicket 015の9 tests / 32 assertions、全204 tests / 953 assertionsが成功した。Pint、npm build、`git diff --check`も成功した。

## 2026-09-06 — Ticket 015R: 青果市場・自社持帰り買付モデル対応

- 業務モデル: Purchase / Receiptを統合せず、Purchaseは市場買付成立、Receiptは自社持帰り後の検品・受入として扱う。ORDEREDから同日または翌日のReceipt作成・確定を可能にし、既存ReceiptServiceの在庫・移動平均原価更新を再利用する。
- 持帰り導線: Purchase詳細に「持帰り入庫」ボタンを追加し、既存Receipt画面をPurchase起点で開いて未入荷明細を初期表示する。Receiptは自動確定しない。
- ReorderSuggestionService: `DEFAULT_BUY_CYCLE_DAYS = 1`、`MIN_WEEKDAY_SAMPLE_COUNT = 3`を追加した。次回買付日の曜日について過去30日SALEを一括取得し、曜日平均を優先、不足時は30日平均へフォールバックする。`expected_daily_usage`、`weekday_average_usage`、`weekday_sample_count`、`expected_usage_until_next_buy`、`buy_cycle_days`、`expected_usage_basis`を既存レスポンスへ追加した。
- 計算: `target_stock = safety_stock + expected_usage_until_next_buy`、`available_stock = current_stock + open_purchase_quantity`、推奨量は差分の正数のみとする。ORDERED 10→未入荷10、Receipt 4→在庫4＋残6、Receipt 10→在庫10＋残0となり、二重計上しない。
- UI: 発注提案を買付提案、推奨発注量を推奨買付量、正式発注を買付確定、発注画面を買付、入荷画面を持帰り入庫と表示する。曜日根拠、買付サイクル、次回買付までの予測使用量を表示する。
- Test: `MarketBuyCycleTest` 6 tests / 34 assertionsを追加した。buy_cycle、曜日平均、30日fallback、2日サイクル、summary連動、同日Receipt、部分入荷、二重計上、WASTE除外を検証する。既存ReorderSuggestionTestの期待値も新しい1日サイクルへ更新した。
- ORM / Raw SQL: 追加コードはEloquent Relation、Carbon、Collectionを利用し、Raw SQLは追加していない。曜日需要は30日分のSALEを一括取得し、IngredientごとのN+1を避けた。

## 2026-09-07 — Ticket 016: 青果買付・入荷差異管理

- Schema / Enum: `receipt_items`へ`inspection_loss_quantity`、`inspection_loss_reason`、`inspection_loss_note`を追加するmigrationを作成した。数量0のロスのみ記録を許可し、数量・ロス数量の非負制約と理由EnumをPostgreSQL / SQLiteへ適用した。
- Receipt変更: ReceiptItemへ差異項目を追加し、受入数量＋ロス数量で発注残とPurchaseのPARTIAL / RECEIVEDを判定する。ロス理由はDAMAGE、SPOILAGE、WEIGHT_DIFFERENCE、QUANTITY_DIFFERENCE、OTHERとした。
- StockMovement / moving_avg_cost: Receipt確定時は実受入数量だけをPURCHASE movementへ反映し、ロスのみの行はmovementを作成しない。移動平均原価も実受入数量だけで既存計算を維持した。検品ロスはWASTEへ計上しない。
- ReorderSuggestion: 確定済みReceiptItemの検品ロスをEloquentの`withSum()`で一括集計し、open_purchase_quantityから差し引いた。Purchase / Receiptの数量、accounted、remaining、inspection_loss_rateをResourceへ追加した。
- Vue: 持帰り入庫画面へ今回受入、検品ロス、理由、メモ、処理後残量、ロス率を追加し、ロス数量は在庫へ加算されない旨を表示した。
- Test: `InspectionLossTest` 9 tests / 51 assertionsを追加し、通常・部分・ロス完了・ロスのみ・超過拒否・入力検証・在庫移動・原価・発注残・immutableを検証した。
- ORM / Raw SQL / N+1: 業務処理はEloquent、Relation、withSum、transaction、lockForUpdateを使用した。Ticket 016追加のアプリケーションコードにRaw SQLはない。Receipt / Purchaseの明細はeager loadで取得する。
- 検証: PostgreSQLはmigration、専用9 tests / 51 assertions、全219 tests / 1038 assertionsを実行。SQLiteも専用・全Feature Testを実行する。
## 2026-09-07 — Ticket 017: 仕入・検品ロス分析ダッシュボード

- 実装: `GET /api/purchase-analysis`、PurchaseAnalysisService、Resource、Request、Policy、参照用Vue画面を追加した。期間はJSTの`receipts.business_date`で指定する。
- 集計: CONFIRMED Receiptだけを対象に、受入金額、検品ロス推定額、原材料別、仕入先別、理由別、上位ランキングを既存データからリアルタイム集計する。異なる単位の数量は総和しない。
- decimal: DBのnumeric集約を利用し、比率・表示用decimalはBCMathで整形した。検品ロス推定額は参考値で、正式原価・StockMovement・moving_avg_costへ影響させない。
- UI / Policy: 期間プリセットと任意期間、KPI・分析表・ロス上位原材料を追加した。ADMIN、OWNER、BUYER、REVIEWERのみサーバー側で参照を許可する。
- ORM / N+1: ReceiptItem、PurchaseItemを起点に固定数のEloquent集約クエリを使用し、明細ごとの個別Queryや全明細のPHPロードを避けた。`selectRaw`は集約上必要な積和に限定した。
- DB / Migration: 分析のみで実現できるため新規migrationは作成していない。PostgreSQLを正本とし、SQLite互換の集約構文を使用する。
- テスト / 検証: Ticket 017専用はSQLite / PostgreSQLとも5 tests / 41 assertions、全テストはSQLite / PostgreSQLとも224 tests / 1079 assertionsで成功した。Pint、npm run build、git diff --checkも成功した。次Ticketではデータ量増加時の集計性能とCSV出力を検討する。
## 2026-09-08 — Ticket 018: 監査ログ基盤

- Schema / Model: `audit_logs` migration、`AuditLog` Model、AuditAction Enumを追加した。actor snapshot、occurred_at、before/after、metadata、IP、User-Agent、検索用indexを保持する。対象データへの多型FKは設けず、user_idのみnullOnDeleteとした。
- Service: `AuditLogService`へ記録処理を一元化し、Request全体やModel全列を保存せず業務上必要な項目だけを記録する。既存のPurchase、Receipt、在庫業務、Recipe、Sale、マスタService / Controllerのtransaction境界内で利用する。
- 監査対象: マスタCREATE/UPDATE/ACTIVATE/DEACTIVATE、Purchase・Receipt・InventoryCount・WasteのCREATE/UPDATE/CONFIRM/CANCEL、InventoryAdjustment、Recipe / Version変更、Sale CREATE/UPDATE/CONFIRM、LOGIN/LOGOUTを対象とした。検品ロス数量・理由もReceipt CONFIRMのafter_valuesへ含めた。
- API / Policy / UI: `GET /api/audit-logs`と`GET /api/audit-logs/{auditLog}`を追加。ADMIN / OWNERのみ参照可能で、期間・user・action・対象・対象ID・login_idフィルタ、pagination、詳細比較画面を提供する。更新・削除APIは作成していない。
- 秘密情報 / decimal: password、password_hash、token、Cookie、Authorization等は監査値へ渡さない。数量・金額はdecimal文字列として保存する。
- ORM / 性能: AuditLog Eloquent、FormRequest、Policy、Resourceを使用し、一覧は必要な監査ログだけをページネーション取得する。全Model Observerや外部ログ基盤は導入していない。
- DB / 検証: 新規migrationはPostgreSQL / SQLite共通Schemaで作成した。専用テストは両DBで5 tests / 28 assertions、全テストは両DBで229 tests / 1107 assertions成功。Pint、npm build、git diff --checkも成功した。保存期限・アーカイブ、ログイン失敗監視は後続Ticketへ引き継ぐ。

## 2026-09-08 — Ticket 019: API冪等性・二重登録防止

- 実装内容: `idempotency_keys` migration、`IdempotencyKey` Model、`IdempotencyOperation` / `IdempotencyStatus` Enum、`IdempotencyService`を追加した。キー予約、request_hash、PROCESSING / COMPLETED / FAILED、レスポンス再生、失敗後再試行を共通化した。
- 対象API: Purchase confirm/order/cancel、Receipt confirm/cancel、InventoryCount confirm/cancel、Waste confirm/cancel、InventoryAdjustment登録、Sale confirmを対象にし、GETや通常CRUDは対象外とした。
- request hash / retry: method、route、operation、キー順を正規化した業務bodyからSHA-256を生成する。同一キー・同一payloadは初回JSONを`Idempotency-Replayed`付きで返し、異なるpayloadは409とする。TTLは24時間、期限後のキー再利用は不可とした。
- 並行制御 / transaction: `(user_id, idempotency_key, operation)` UNIQUE、insert race handling、業務transactionとCOMPLETED保存の同一transactionを採用した。既存の状態チェック、lockForUpdate、StockMovement一意制約、監査ログtransactionは変更していない。
- 監査連携: 再送ではPurchase / Receipt / Sale等の状態変更、在庫、moving_avg_cost、inspection loss、StockMovement、AuditLogを再実行しない。秘密情報はidempotency recordやhashへ保存しない。
- Vue: 共通API clientへキー生成を追加し、Purchase、Receipt、棚卸・廃棄・在庫調整、Saleの確定系操作でキーを保持して再送する。送信中disabledも既存UIで維持した。
- ORM / DB: IdempotencyKey EloquentとSchema Builderを使用し、PostgreSQL / SQLite共通migrationとした。Ticket 019追加コードにRaw SQLはない。
- Test: `IdempotencyTest` 7 tests / 33 assertionsを追加し、必須キー、同一payload再生、payload不一致、Receiptの在庫・原価・ロス重複防止、在庫調整、ユーザー分離、失敗後再試行を確認した。
- 検証結果: PostgreSQL / SQLiteとも専用7 tests / 33 assertions、全236 tests / 1140 assertionsが成功。PostgreSQL`migrate:fresh --seed`、Pint、npm build、git diff --checkも成功した。並行負荷試験、期限切れcleanup、Webhook等の外部冪等性は後続Ticketへ引き継ぐ。
## Ticket 020: 確定済み取引の取消・訂正

- `stock_movements`へ逆movement種別、元movement参照、Receipt確定前後の原価スナップショットを追加する新規migrationを実装した。SaleとInventoryAdjustmentにも取消状態・理由を追加した。
- Receipt、Sale、Waste、InventoryCount、InventoryAdjustmentに確定取消APIとService処理を追加した。元データ・元movementは保持し、数量をBCMath文字列で反転した逆movementを作成する。
- Receipt取消はpurchase / purchase_items / ingredients / movementsを既存順序でロックし、後続movement・負在庫・原価復元情報不足を拒否する。検品ロスは在庫・WASTE movementへ反映しない。
- Ticket 019のIdempotencyServiceとAuditLogServiceを再利用し、取消理由、元・逆movement IDを監査へ記録する。専用Vue画面のReceipt/Saleに確定取消導線を追加した。
- 追加テストはReceiptの単純取消、検品ロス取消、冪等再送、後続movement拒否、理由・権限検証を含む。既存確定処理の回帰テストも実行した。
- migrationのSQLite既存CHECK制約は新規migration内でテーブル再構築し、PostgreSQL/SQLiteのmovement種別を同期した。業務ロジックではRaw SQLを使用していない。
- 未決事項: 後続取引を含む遡及的な移動平均原価再計算、部分取消、取消の取消は後続Ticketへ引き継ぐ。

## 2026-09-08 — Ticket 021: 業務運用仕上げ・権限・例外処理

- 調査: 既存Policy、Enum、Service、Form Request、API route、Vue業務画面、AuditLog / Idempotency、Ticket 020逆movementを横断点検した。`src/.claude/`は既存未追跡のため変更していない。
- Policy / 権限Matrix: InventoryAdjustment新規実行をADMIN専用へ変更し、moving_avg_cost訂正をADMIN専用Policyへ追加した。既存の6ロールと主要業務の既存権限を維持し、Vueの在庫調整ボタンもADMINへ一致させた。
- 状態遷移: 既存ServiceのDRAFT限定更新、確定済み・CANCELLEDの再操作拒否、Ticket 020逆movement、Ticket 019冪等性を維持した。棚卸Draft取消理由を必須化した。
- inactive master: Purchase / Receipt既存のactive validationを確認し、Saleの商品、棚卸・廃棄・在庫調整の原材料を新規操作時にactive限定へ整理した。過去データは既存FK・snapshot参照を維持する。
- moving_avg_cost: Ingredient通常更新Requestからmoving_avg_costを除外した。ADMIN専用訂正Actionを追加し、decimal第4位、reason必須、数量0のStockMovement非作成、AuditLog記録を実装した。
- 負在庫: Saleへ`negative_stock_reason`を追加し、確定前在庫と確定後在庫をBCMathで比較して、負在庫化・悪化時に理由を必須化した。Sale / Waste / InventoryAdjustmentのAuditLogへbefore・movement・after・reason・sourceを記録する。SaleItemCost snapshotは訂正後も不変とした。
- Vue: 原価訂正導線をADMINだけに表示し、販売画面へ負在庫理由入力と送信中disabledを追加し、在庫調整UIの権限表示・棚卸取消理由表示を更新した。
- Tests: `OperationalHardeningTest`を追加し、権限、通常原価更新拒否、ADMIN訂正、原価訂正Audit、StockMovement非作成、負在庫理由、負在庫Audit、再送、SaleItemCost snapshot不変を検証する。既存の負在庫テストは新正式仕様の理由入力へ更新した。
- PostgreSQL / SQLite / quality: PostgreSQLは`migrate:fresh --seed`後、専用`OperationalHardeningTest` 4 tests / 26 assertions、全253 tests / 1301 assertionsが成功した。SQLiteも専用4 tests / 26 assertions、全253 tests / 1301 assertionsが成功した。`pint --test`は249 filesで成功、`npm run build`と`git diff --check`も成功した。
- 未決事項: 取消の取消、部分取消、後続movementを含む遡及原価再計算、負在庫の承認閾値・通知は実装していない。

## 2026-09-08 — Ticket 022: 店舗業務E2E・日次運用

- Daily Operations: `GET /api/dashboard/daily-operations?business_date=YYYY-MM-DD`と`DailyOperationsService`を追加した。指定なしはAsia/Tokyoの当日とし、日付形式をValidationする。
- KPI: 売上・原価・粗利・粗利率は既存`DashboardService`、在庫警告は既存`InventoryDashboardService`を再利用した。発注額は正式発注済みPurchase、実入荷額は確定Receiptの実受入数量、廃棄額は確定Wasteの保存済みcostを集計する。
- 未処理 / UI: Purchase、Receipt、Sale、Waste、InventoryCountのDRAFT件数を業務日単位で返し、日次運用画面から既存業務画面へ移動できる導線を追加した。日次締めstatusや締め後編集禁止は追加していない。
- 権限: 粗利情報を含むため既存DashboardPolicyを再利用し、ADMIN / OWNER / REVIEWERのみ日次運用を閲覧可能とした。Controllerでrole文字列判定は追加していない。
- business_date: JSTの00:00以上、翌日00:00未満を1日とし、SaleのtimestampはUTC半開区間へ変換して集計する。未来日はデータ0件として扱う。
- E2E / 回帰: 既存のPurchaseOrdering、InspectionLoss、ReceiptConfirmation、SaleInventoryAndProfit、InventoryOperations、ConfirmedTransactionReversal、OperationalHardeningテストを日次サマリーと合わせて回帰した。`DailyOperationsTest`は3 tests / 26 assertionsで、KPI、DRAFT、CANCELLED除外、JST境界、権限、0件安全性を検証した。SQLite / PostgreSQLの全テストは各256 tests / 1327 assertionsで成功した。
- 品質: `pint --test`は254 filesで成功、`npm run build`、`git diff --check`も成功した。PostgreSQLは`migrate:fresh --seed`後に全テストを実行した。Ticket 022では新規migrationを追加していない。
- 未決事項: 日次締め、status別の詳細フィルタを保持した深いリンク、集計キャッシュ、店舗別集計はTicket 023以降へ引き継ぐ。

## 2026-09-08 — Ticket 023: 品質・障害耐性・セキュリティ・性能

- Transaction監査: Purchase、Receipt、Sale、Waste、InventoryCount、InventoryAdjustment、各reversalは既存Serviceのtransaction境界、lockForUpdate、AuditLog同時記録を確認した。既存の途中Exception rollbackテストを維持し、StockMovement・原価・snapshot・statusの部分成功を残さない。
- Rollback / reversal: Receipt、Sale、Waste、棚卸、在庫調整、逆movementの既存Feature Testと`ConfirmedTransactionReversalTest`を回帰し、棚卸取消の後続movement判定は作成順IDも用いてテスト用の事前在庫を後続取引と誤認しないよう最小補正した。
- Concurrency / lock order: 同一伝票は伝票row、関連明細、原材料をロックして状態再確認する既存方式を維持した。複数原材料はID昇順でロックする。タイミング依存のflakyな並行テストは追加せず、DB一意制約とIdempotencyの同一キー再送テストで二重処理を確認した。
- Idempotency: 既存の同一payload再送、payload conflict、失敗後retry、StockMovement / AuditLog / received quantity / SaleItemCostの重複防止を回帰した。TTL 24時間をconfig化し、完了済みかつ30日より古いキーだけを削除する`idempotency:cleanup` Artisan commandとテストを追加した。GETは対象外のままとした。
- Audit / authentication / authorization: AuditLogのtransaction境界、秘密情報非保存、ログイン時のACTIVE / LOCKED / INACTIVE判定、session regeneration / logout無効化、Sanctumの状態変更API保護、Policy / Gateを点検した。USERのAuditLog、日次運用、強い訂正操作への拒否テストを追加した。
- Mass assignment / validation / DB制約: 通常Requestはstatus、confirmed_by、snapshot、moving_avg_cost等を受け付けず、Serviceの明示更新と既存CHECK / UNIQUE / FK / NOT NULLを維持した。新規migrationは追加していない。
- Security / API error: API未処理例外は内部情報を返さない一般500 JSONへ変換し、認証・認可・404・validation等の既存例外形式は維持した。SQL injectionのsort allow-list、Vueの`v-html`不使用、password / token / Authorization等のログ・Audit非保存を確認した。
- N+1 / performance: Receipt、Sale、棚卸、在庫調整の在庫判定でStockMovement全件をEloquentロードしてPHP reduceする経路をDB `SUM`集約へ変更した。複数原材料は1回のgroup aggregateで取得し、Dashboard、PurchaseAnalysis、DailyOperationsの既存集約方式を維持した。固定的な集約クエリ構造であり、全件load・線形query増加は追加していない。
- Decimal / snapshot: BCMathとdecimal文字列を維持し、moving_avg_cost訂正後もSaleItemCost、過去粗利、逆movement元データを変更しない既存テストを回帰した。
- Tests: `SystemHardeningTest` 2 testsを追加し、cleanup対象と強いAPI権限を確認した。Ticket 023関連の`SystemHardeningTest`、`IdempotencyTest`、`ConfirmedTransactionReversalTest`、`OperationalHardeningTest`、`DailyOperationsTest`を重点実行した。SQLite / PostgreSQLとも全258 tests / 1335 assertionsが成功した。
- PostgreSQL / SQLite / quality: PostgreSQLは`migrate:fresh --seed`後、SQLiteは既存テストDBで全テストを実行し、両DBとも成功した。`pint --test`は257 filesで成功、`npm run build`はVite build成功、`git diff --check`も成功した。性能の本格負荷試験、分散lock、Queue、APMはTicket 024以降へ引き継ぐ。
- 未決事項: 本番負荷試験、バックアップ・restore、監視、運用手順、flakyでない実負荷同時実行試験はTicket 024へ引き継ぐ。

## 2026-09-08 — Ticket 024: MVP 1.0 release readiness

- Production configuration: 既存Docker ComposeのNginx、Laravel PHP-FPM、Vue、PostgreSQL 16構成を正式構成として確認した。`/up` health endpoint、Sanctum stateful API、secure cookie設定、Nginxの公開rootを確認し、`.env`、`storage`、`vendor`拒否を追加した。composeのPostgreSQL passwordは環境変数で上書き可能にした。
- Environment / Seeder: `.env.example`を本番向けに整理し、`APP_ENV=production`、`APP_DEBUG=false`、PostgreSQL、HTTPS、Sanctum、SESSION、Idempotency retentionを記載した。AdminUserSeederがlocal環境限定であることを確認し、productionでテストユーザー・初期password・Factoryデータを作成しない導入手順を追加した。
- Migration: 既存migrationは変更せず、空のテスト用PostgreSQL DBに対して`php artisan migrate --force`を実行し、Ticket 001〜023の全migrationが成功した。新規migrationは追加していない。
- Backup / restore: `scripts/backup-postgres.sh`を追加し、`pg_dump -Fc`でtimestamp付きdumpを`backups/`（Git除外）へ作成した。`scripts/restore-postgres.sh`で別の`vegeful_restore_test` DBへrestoreした。比較用一時データでusers、products、ingredients、suppliers、purchases、receipts、sales、stock_movements、sale_item_costs、audit_logs、idempotency_keysの件数が一致した。
- Restore integrity: source / restore DBともstock_movements 2件、数量合計`8.000`、売上`600.00`、原価`200.00`、粗利`400.00`で一致した。テスト用データ、restore DB、検証用dumpは検証後に削除した。運用時のdumpはGit管理外の機密保存先へ置く。
- Documentation: `docs/deployment.md`、`docs/operations.md`、`docs/troubleshooting.md`、`docs/release-checklist.md`を追加した。初期ADMIN、migration、cache、日次cleanup、店舗日次業務、409/500、backup/restore、rollback方針を記載した。ADR-030を追加した。
- Acceptance: `MvpAcceptanceTest`を追加し、Purchase→Receipt（検品ロス）→Sale→SaleItemCost→StockMovement→Daily Operationsのrelease smokeと`/up` / USER boundaryを検証した。SQLite / PostgreSQLとも2 tests / 22 assertions成功。
- Regression: Ticket 001〜023を含む全テストはSQLite / PostgreSQLとも258 tests / 1335 assertions成功。Ticket 024専用Acceptanceを加えた最終回帰はSQLite / PostgreSQLとも260 tests / 1357 assertions成功。
- Quality: `docker compose up -d`、空DBへの本番migration、PostgreSQL全テスト、SQLite全テスト、Pint、npm build、`git diff --check`を実行した。Pintは257 filesで成功、Vite production build成功、diff check成功。
- Release decision: 在庫破壊、原価破壊、粗利破壊、二重処理、取消不整合、権限漏れ、監査不能、秘密情報漏洩、backup不能、restore不能の重大既知不具合は0件。`MVP 1.0 RELEASE READY`と判定する。
- 未決事項: 日次締め、部分取消、取消の取消、高度な遡及原価再計算、負在庫承認workflow、店舗別集計、Redis / 分散lock / APM、本格負荷試験はMVP 1.1以降へ引き継ぐ。

## 2026-09-09 — GitHub mainブランチ保護・必須CI

- GitHub Actionsに`PHPUnit`、`Pint`、`Frontend build`のCIを追加した。Pull Requestとmainへのpushで実行し、PHPUnitはPHP 8.4・SQLite上で`php artisan test`を実行する。
- GitHubの`main`にPull Request必須、1承認、承認後の古い承認破棄、会話解決、上記3チェック必須、管理者適用、force push・削除禁止のbranch protectionを設定した。

## 2026-09-12 — Ticket 025: レシピマーケット・ポイント・店舗特典交換

- Migration: `products.point_eligible`、`sales.customer_user_id`、`point_rules`、`point_transactions`、`rewards`、`reward_redemptions`、`recipe_market_listings`、`recipe_acquisitions`を追加した。ポイント残高は台帳SUMで算出する。
- Sale連携: 確定処理の既存transaction内で、顧客Userが紐付いたSaleだけを対象に、設定済み`SMOOTHIE_PURCHASE`のポイント×整数杯数をEARNする。対象商品・0円無料提供・匿名販売はサーバー側で除外する。
- 二重付与・取消: 台帳の一意性、Saleの既存Idempotency-Key、Sale row lockを組み合わせた。取消は元EARNを削除せずREVERSALを作成し、残高不足時は負残高にせず業務エラーで取消を拒否する。
- API: `/api/points/*`、`/api/rewards/*`、`/api/recipe-market/*`、マイ取得・特典APIを追加した。Reward利用は店舗権限、Reward取消は管理権限に限定した。
- Seed / Audit: `SMOOTHIE_PURCHASE=10`と`SMOOTHIE_FREE=100`をseedし、ポイント、Reward、マーケット取得の監査Actionを追加した。レシピ取得ではポイント台帳を変更しない。
- Test: `Ticket025PointTest`でSale確定・DRAFT・混在Sale・再送・Sale取消REVERSAL・Reward交換・レシピ取得残高不変を確認した。

## 2026-09-12 — Ticket 026: レシピマーケット公開基盤 要件・運用ルール確定

- Ticket 026は要件確定Ticketのため、アプリケーションコード・migration・既存Ticket 025 APIの変更は行わなかった。
- `docs/ticket-026.md`へ、DRAFT / PRIVATE / LINK / PUBLIC / SUSPENDED / ARCHIVEDの状態遷移表、審査・通報・停止・再審査フロー、CUSTOMER / CREATOR capabilityと既存業務roleの境界、プロフィール最小項目、権利・画像・snapshot方針、後続Ticket境界、承認待ち一覧を追記した。
- Ticket 025との整合を確認した。既存`recipe_acquisitions`はRecipe / RecipeVersion IDと日時を保持するが、作者名・タイトル・説明・画像snapshot、申請履歴、公開Policy、token公開は未実装であり、Ticket 027以降の差分として明示した。既存のポイント台帳、Reward、取得記録、Sale・原価・在庫・監査・冪等性の正本は変更しない。
- 検証は既存コードを変更していないため、Ticket 025完了時点のPostgreSQL / SQLite全テスト、Pint、npm build、git diff --checkの結果を維持する。

## 2026-09-13 — Ticket 027 指示書: レシピマーケット掲載・審査・公開Policy実装

- `docs/ticket-027.md`を追加した。Ticket 026の決定に基づき、Listing / RecipeVersion所有者整合性、公開状態、申請・審査履歴、CUSTOMER / CREATOR capability、Policy / Gate、公開query、LINK token、AuditLog / Idempotency / transactionの実装範囲を定義した。
- 既存`PUBLISHED` Listingの`PUBLIC`移行方針、不整合データの公開query除外、既存取得記録を変更しない境界を明記した。
- Ticket 028（権利同意・通報・停止・異議申立て）、029（画像）、030（取得・注文・販売snapshot）との責務分担を明記した。今回は指示書作成のためアプリケーションコード・migration・既存APIは変更していない。
- `docs/recipe-market-roadmap.md`がリポジトリに存在しないため、ADR-034へ欠落資料と確認方針を記録した。

## 2026-09-13 — Ticket 027: レシピマーケット掲載・審査・公開Policy実装

- Migration: `recipe_market_listings`へ公開状態拡張、旧`PUBLISHED`から`PUBLIC`への移行、legacy公開識別、LINK token hash、状態理由を追加し、`recipe_market_reviews`申請・審査履歴テーブルを追加した。既存取得記録は変更していない。
- Backend: Listing / Recipe / RecipeVersion / owner整合性、状態遷移、申請、審査、公開・非公開、停止、アーカイブ、LINK token再発行を`RecipeMarketService`へ集約した。
- Policy / API: `RecipeMarketListingPolicy`を追加し、公開query、CUSTOMER / CREATOR相当の本人操作、REVIEWER審査、OWNER / ADMIN運営操作を認可した。既存マーケットAPIに更新、申請、審査、公開状態変更、token閲覧・再発行を追加した。公開Resourceからtoken hash、個人情報、内部情報を除外した。
- Audit / Idempotency: マーケット状態変更・申請・審査・token再発行へ既存AuditLog / Idempotency基盤を適用し、取得時の既存AuditLogも維持した。
- Test: `Ticket027RecipeMarketPublicationTest`を追加し、申請・審査・公開、未承認公開拒否、自己審査拒否、所有整合性、ARCHIVED復活拒否、LINK token秘匿・停止を検証した。
- 実行結果: PostgreSQL全266 tests / 1392 assertions、SQLite全266 tests / 1392 assertionsが成功。Pint 278 files、`npm run build`、`git diff --check`も成功した。
- 未解決事項: 権利同意・通報・異議申立て（028）、画像処理（029）、取得・注文・販売snapshot（030）は未実装。`docs/recipe-market-roadmap.md`は引き続きリポジトリに存在しない。

## 2026-09-14 — Ticket 028 指示書: 権利同意・通報・停止・異議申立て

- `docs/ticket-028.md`を追加した。Ticket 027の公開状態・審査・Policyを前提に、権利同意、公開プロフィール、作者無効化、通報、停止、異議申立ての実装範囲を定義した。
- 同意version、対象RecipeVersion、通報・停止・異議申立ての履歴、自己審査禁止、公開Resourceの個人情報境界、transaction / AuditLog / Idempotencyの受入条件を明記した。
- 画像アップロード・検査・配信はTicket 029、取得・注文・販売snapshotはTicket 030、著作権移転・報酬・フォーク・公式商品化は別途承認後とした。今回はアプリケーションコード・migration・既存APIを変更していない。

## 2026-09-14 — Ticket 029 指示書: レシピマーケット画像アップロード・検査・配信

- docs/ticket-029.mdを追加した。Ticket 027・028の公開状態、同意、作者状態、停止、異議申立てを前提に、画像の非公開Storage保存、MIME・実体検査、EXIF除去、正規化、サムネイル、短期署名URL配信の責務を定義した。
- 最大5枚、1ファイル10MB、長辺4096px、JPEG / PNG / WebPを初期条件として記載した。画像バイナリ、署名URL、Storage内部key、secret、個人情報はDB・AuditLog・通常ログへ保存しない境界を明記した。
- 取得・注文・販売への画像snapshotはTicket 030、フォーク・報酬・売上分配・公式商品化は別承認Ticket、実装時の外部ウイルススキャナ・CDN・本番Storage契約は別途確認事項として引き継いだ。

## 2026-09-14 — Ticket 029: レシピマーケット画像アップロード・検査・配信

- Docker / Storage: PHPイメージへGD、JPEG、PNG、WebP対応を追加し、market-private非公開diskを設定した。公開rootへ画像を保存しない。
- Schema / Model: recipe_market_imagesへListing / PROFILE画像、検査状態、正規化後MIME・サイズ・寸法・hash、表示画像・サムネイルStorage key、代表画像・並び順を保存するmigrationとModelを追加した。
- Image service / API: 実体・MIME・サイズ・画素数・縦横比を検証し、GDで再エンコードしてメタデータを除去、表示画像とサムネイルを非公開Storageへ保存するServiceを追加した。Listing画像、プロフィール画像、一覧、更新、論理無効化、短期署名URL、署名済み画像配信APIを追加した。
- Policy / privacy: READY画像かつPUBLIC / LINK、ACTIVE作者だけを配信対象とし、停止・アーカイブ・無効作者は404とした。Storage内部key、原ファイル名、EXIF、token、個人情報は公開Resource・ログへ返さない。
- Test / quality: Ticket 029専用4 tests / 18 assertions、全回帰270 tests / 1410 assertions、Pint 289 files、migration、npm run build、git diff --checkが成功した。
- 未決事項: 外部ウイルススキャナ、CDN、本番クラウドStorage、画像アクセス保存期間、Ticket 030の取引snapshotは後続へ引き継ぐ。

## 2026-09-14 — Ticket 030 指示書: 取得・注文・販売へのマーケットsnapshot連携

- docs/ticket-030.mdを追加した。Ticket 025〜029の取得、公開、同意、作者状態、画像配信を前提に、取得・注文・販売用途ごとの作者・レシピ・画像snapshot、現在状態の再確認、取消・冪等性・監査境界を定義した。
- 既存のポイント台帳、決済、SaleItemCost、StockMovement、原価、粗利、Sale取消の正本を変更しないこと、取得はポイント購入ではないこと、token・署名URL・Storage内部key・連絡先をsnapshotへ保存しないことを明記した。
- 既存注文モデルの有無を確認してから実装し、未存在の場合に新しい決済・注文状態を独断で導入しない方針とした。フォーク、報酬、売上分配、公式商品化は対象外として後続へ引き継いだ。

## 2026-09-14 — Ticket 028: 権利同意・通報・停止・異議申立て

- Migration / Model: 公開プロフィール、Listing・RecipeVersion単位の同意履歴、通報と対応履歴、異議申立てを追加した。既存の取得・販売・在庫・原価テーブルは変更していない。
- Backend / API: 同意記録・確認、プロフィール更新・作者状態変更、通報受付・調査対応、Listing停止後の再審査準備、異議申立て・判断のAPIとServiceを追加した。未処理通報と未処理異議申立ての重複を拒否する。
- Privacy / public query: 公開queryは無効作者、SUSPENDED / ARCHIVED Listingを除外し、公開プロフィールResourceは表示名・紹介文・アイコン識別子・公開Listing数だけを返す。token、login ID、連絡先、内部User ID、通報者情報は公開しない。
- Transaction / Audit / Idempotency: 状態変更、同意、通報、異議申立ては行ロック・transaction・既存Idempotency基盤・AuditLogを利用する。作者無効化時は既存Listingを物理削除せずSUSPENDEDへ遷移する。
- Test / quality: Ticket 027回帰4 tests / 21 assertions、全テスト266 tests / 1392 assertions、Pint 284 files、migration、npm build、git diff --checkを実行した。Ticket 028専用Feature Testは今後追加する。

## 2026-09-14 — Ticket 030: 取得・販売へのマーケットsnapshot連携

- Phase 02正式ロードマップとしてdocs/recipe-market-roadmap.mdを追加し、Ticket 025〜030の範囲、完了条件、対象外、承認待ち事項を明文化した。
- Migration / Model: \`recipe_acquisitions\`へsnapshot version・JSON、\`sale_items\`へマーケットListing参照・販売snapshot JSONを追加した。既存の取得一意制約、SaleItemCost、StockMovement、原価・粗利の正本は変更していない。
- Acquisition: 取得時にListing、RecipeVersion・材料、作者公開プロフィール、READY画像の表示snapshotを同一transactionで保存し、再取得時は既存記録とsnapshotを返す。取得時のポイント台帳は変更しない。
- Sale: 取得済み顧客だけがマーケットListingをSaleItemへ指定でき、追加・更新・確定時に公開状態、作者状態、RecipeVersion整合性、取得資格を再確認する。確定transaction内で販売snapshotを固定し、取消後も元snapshotを保持する。
- Privacy / boundary: 画像はpublic_identifier・variant等だけをsnapshotへ保存し、Storage内部key・署名URL・token・連絡先・決済情報・原価・在庫・ポイントを保存しない。注文モデルは既存実装に存在しないため、新しい注文・決済状態は導入していない。
- Test: \`Ticket030MarketSnapshotTest\`を追加し、取得snapshotの不変性・再取得冪等性、未取得販売拒否、販売確定snapshot、Sale取消後のsnapshot保持を検証した。
# Ticket 031 発注条件・ケース/個数単位（2026-10-03、完了）

- `supplier_ingredient_order_settings` を追加し、仕入先×原材料ごとのCASE/EACH、ケース入数、最小発注量、発注刻み、標準1.5日を保持する。
- PostgreSQL/SQLiteの両方にCHECKと仕入先×原材料のUNIQUEを定義した。
- API、FormRequest、Resource、Policy、監査ログ、Feature Testを追加した。
- CASEの`units_per_case` NULLをDB制約で明示的に拒否し、新規作成レスポンスにDB既定値`1.500`が反映されるよう再読込した。PATCHの部分更新と認可順序も修正した。

# Ticket 032 夕方在庫・発注推奨・判断履歴（2026-10-03、完了）

- 推奨ヘッダ・明細・生成Purchaseの関連テーブルとModelを追加した。
- 夕方在庫、需要予測、安全在庫、未入荷、対象日数、発注単位snapshot、推奨/確定量、差異理由、曜日の根拠となる業務日、天気を保持する。
- PROPOSED/APPROVED/REJECTEDと操作者/時刻を分離し、推奨値を確定値で上書きしない構造とした。
- Service/API/Policy/Feature Testを追加した。1.5日分、安全在庫、夕方在庫、未入荷発注残をdecimal計算し、発注刻みとCASE/EACHへ切り上げる。
- 推奨と異なる確定量は差異理由必須。承認時は仕入先別のPurchase下書きを同一transactionで作成し、Idempotency-Keyで再送を保護する。
- 専用Feature Testと全回帰テストで推奨作成・修正・承認・冪等性を検証した。

# Ticket 033 FAX発注書・送信状態（2026-10-03、完了）

- suppliersへFAX番号を追加し、形式を検証して帳票snapshotで正規化値を固定する。
- 発注確定後のPurchaseからのみ帳票を生成し、CASE/EACH、発注単位数、入数、在庫計上の基準数量を分離した。
- 印刷可能なBlade帳票、出力回数、最終出力者/時刻、GENERATED/SENT、送信者/時刻/メモ、未送信一覧を追加した。FAX機への自動送信は対象外。
- PurchaseごとのUNIQUEと行ロックで重複帳票を防ぎ、送信済み登録はIdempotency-Keyで保護した。専用Feature Testの複数Purchaseデータが一意な原材料コードを使うよう修正し、全ケースを検証した。

# Ticket 034 当日朝の直接買付・アラート・分析（2026-10-03、完了）

- Purchaseへ`FAX_ORDER` / `DIRECT_PURCHASE`、買付日時、直接買付理由を追加し、一覧の仕入経路フィルタとResourceを拡張した。
- 直接買付はPurchase作成・発注確定・Receipt作成・入荷確定を単一transactionで実行し、既存のStockMovementと移動平均原価を正本として再利用する。
- Idempotency-Keyで二重仕入・二重在庫計上を防止し、通常FAX発注/直接買付の件数、金額、比率を期間集計する。
- 夕方在庫未入力、承認待ち、FAX未送信、入荷予定日超過、未計上直接買付のアラートと専用Feature Testを追加し、全ケースを検証した。
- Vueに「買付・発注運用」画面を追加し、発注条件、夕方在庫/天気/需要入力、推奨承認、直接買付、仕入経路別KPI、アラート、FAX印刷/送信済みを集約した。Purchase画面に仕入経路検索とFAX帳票出力を追加した。
- `npm run build`: 成功（Vite 8.2.2、28 modules transformed）。
- Docker検証: PostgreSQL `migrate:fresh --seed --force`成功、全295 tests / 1534 assertions成功、Pint 328 files成功（10ファイルを整形）、`npm run build`成功、`git diff --check`成功。クリーンなテスト環境用に固定のテスト専用APP_KEYを追加した。

# Ticket 035 スマホ注文仮登録・受取枠・注文snapshot（2026-10-03、完了）

- `stores`、`pickup_slots`、`customer_orders`、`customer_order_items`を追加し、1店舗・店頭受取の注文仮登録基盤を実装した。仮注文は`PAYMENT_PENDING`、決済期限は15分後とする。
- 受取枠の行lock、capacity検証、有効な店舗・商品・ACTIVE RecipeVersion・材料、ProductとRecipeの対応、`stock_movements` SUMの在庫を検証する。仮注文で在庫移動は作成しない。
- 税込売価からBCMathで税抜小計と税額を算出し、商品、レシピ版、材料分量、移動平均原価、税率、売価、原価、粗利を注文明細にsnapshot保存する。アレルゲンは現行マスタがないため空配列とした。
- 本人USERとADMIN / OWNERの参照境界、`Idempotency-Key`再送、AuditLog、トランザクションを実装した。決済、Sale確定、在庫払出、調理状態は後続Ticketとする。
- Docker検証: PostgreSQL migration成功、専用3 tests / 28 assertions、全298 tests / 1562 assertions成功、Pint 341 files成功（3ファイルを整形）、`npm run build`成功、`git diff --check`成功。

# Ticket 036 決済抽象化・Mock決済・Webhook（2026-10-03、完了）

- `PaymentGateway` interfaceと`MockPaymentGateway`を追加し、アプリケーションが実事業者SDKへ直接依存しない境界を作った。カード番号等はAPI・DBとも受け取らない。
- `payments`と`payment_webhook_events`を追加し、注文ごとの決済一意制約、provider event ID一意制約、payload hashを保持する。
- 決済セッション作成、決済参照、Mock Webhook APIを追加した。`CAPTURED`と注文`PAID`はHMAC署名済みWebhookだけが同一transactionで確定する。
- 無効署名、金額・通貨不一致、決済期限切れ、二重セッション、同一event再送と異なるpayloadの衝突を検証する。
- Docker検証: PostgreSQL migration成功、専用2 tests / 14 assertions、全300 tests / 1576 assertions成功、Pint 349 files成功。

# Ticket 037 注文の販売確定・店舗受付・調理状態（2026-10-03、完了）

- PAID注文の店舗受付時に、既存Sale / SaleItemとSaleServiceの原価snapshot・StockMovement・ポイント連携を同一transactionで実行する。`customer_orders.sale_id`のUNIQUE制約と行lock、Idempotency-Keyで二重販売・二重在庫払出を防止した。
- 店舗操作はADMIN / OWNERのみとし、`PAID → ACCEPTED → PREPARING → READY → COMPLETED`の順方向状態遷移を実装した。
- 注文versionによる楽観lock、各状態時刻、AuditLogを追加し、状態飛ばしと古い画面からの更新を拒否する。
- Docker検証: PostgreSQL migration成功、専用2 tests / 24 assertions、全302 tests / 1600 assertions成功、Pint 353 files成功（1ファイルを整形）、`npm run build`成功。

# Ticket 038 注文取消・全額返金・決済照合（2026-10-03、完了）

- PAYMENT_PENDING / PAID / ACCEPTEDのみ取消可能とし、調理開始後の自動取消を拒否する。取消理由、操作者、時刻を保持する。
- 決済済みはMock全額返金履歴を作成し、受付済みは既存SaleServiceでSale・ポイント・在庫を逆仕訳し、受取枠を解放する。すべてを同一transactionとIdempotency-Keyで保護する。
- ADMIN / OWNER向けに期限切れ、注文・決済状態不一致、返金不一致、Sale欠落を照会するAPIを追加した。部分返金と返金取消は対象外。

# Ticket 039 モバイル運用コンソール（2026-10-03、完了）

- S30向けに対応中スマホ注文、決済異常、負在庫、安全在庫以下のKPIと、買付・入荷・販売・棚卸・廃棄の未確定キューを返すAPIを追加した。
- Vueにレスポンシブなモバイル運用画面を追加し、既存の日次運用、在庫警告、レシピ、監査ログ、各業務画面へ導線を提供する。コンソール専用の更新APIは作成していない。
- 参照はADMIN / OWNER / REVIEWERに限定し、既存テーブルと在庫集計Serviceを正本として再利用した。
- Docker検証: 専用1 test / 6 assertions、全304 tests / 1617 assertions成功、Pint 358 files成功、`npm run build`成功、`git diff --check`成功。

# Ticket 040 Phase 03基盤調査・仕様固定（2026-10-04、完了）

- 既存のListing、審査、通報、Profile、画像、取得/販売snapshot、Sale、OrderRecommendationのmigration、Model、Service、Policy、API、Feature Testを横断調査した。
- `docs/phase03-roadmap.md`を追加し、Phase 02/03境界、データ正本、公開可否、個人情報境界、状態・権限、Ticket 041〜048のmigration依存順とテスト方針を固定した。
- ADR-038へ評価1〜5、1人1評価、自作評価禁止、コメント24時間編集、店舗×商品×JST業務日の予測単位、同曜日中央値の初期案、snapshot/Fallback方針を記録した。
- 業務日切替、営業/休業日、最低データ日数、異常値、補正係数、新商品Fallback、許容誤差は承認待ちとし、ルール版で変更可能な境界にした。
- 本Ticketで業務テーブルとアプリケーションコードは変更していない。高度AI、自動発注、マーケット決済、売上分配は対象外のままとした。

# Ticket 041 公開レシピ検索・詳細（2026-10-04、完了）

- ListingのUUID公開識別子と正規化タグをforward migrationで追加し、既存Listingにも公開識別子を付与した。
- 未認証で利用できる公開一覧・詳細APIを追加し、キーワード、タグ、材料、作者、新着/評価ソート、安定ページネーションに対応した。評価ソートはTicket 042の集計導入まで新着順を安定Fallbackとする。
- PUBLIC、ACTIVE作者/Profile、対象版APPROVED審査を公開条件とし、LINK/PRIVATE/SUSPENDED/ARCHIVED、無効作者、未審査版を検索結果から除外した。
- 公開Resourceはレシピ材料・分量、説明、READY画像、作者公開Profile、評価集計枠、公開日を返し、login ID、email、storage key、原価・粗利・仕入単価を返さない。
- VueへPC/スマートフォン対応のS22検索・一覧・詳細画面を追加した。
- GitHub Actions run `37182125893`で全306 tests / 1629 assertions、Pint、Frontend production buildが成功した。`git diff --check`も成功した。

# Ticket 042 お気に入り・評価（2026-10-04、完了）

- `recipe_market_reactions`を追加し、Listing×User UNIQUE、評価1〜5 CHECK、お気に入り、評価状態、取消日時、運営非表示理由・操作者・日時を実装した。
- お気に入りと評価を独立した冪等APIとし、本人一覧、評価変更・論理取消、ADMIN/OWNERの理由必須非表示を追加した。
- 非公開Listing、停止作者、自作Listing、無効Userの操作を拒否し、操作をAuditLogとIdempotency-Keyで保護した。
- 公開Resourceにdecimal平均、件数、1〜5の分布を追加し、有効評価による安定評価順ソートを実装した。取得済みsnapshotは評価変更後も不変である。
- Vue公開詳細にお気に入りと1〜5評価操作、平均・件数表示を追加した。
- GitHub Actions run `37182541897`で全PHPUnit、Pint、Frontend production buildが成功した。`git diff --check`も成功した。

# Ticket 043 コメント・編集・非表示・通報（2026-10-04、完了）

- 公開Listingのコメント、24時間以内の本人編集、本人非表示、ADMIN/OWNERの理由必須非表示を実装した。編集前本文は履歴として保持する。
- 通報と対応履歴を追加し、同一ユーザーの未処理重複通報を拒否した。コメント、通報、運営処理はAuditLogに記録する。
- 公開APIはVISIBLEコメントだけを返し、非表示本文、通報者、内部ユーザー情報を公開しない。非公開Listing、無効ユーザーの投稿も拒否する。
- Vue公開詳細にコメント投稿・一覧を追加した。
- GitHub Actions run `37183461417`で全PHPUnit、Pint、Frontend production buildが成功した。`git diff --check`も成功した。

# Ticket 044 需要要因カレンダー（2026-10-04、完了）

- 店舗×JST業務日×FORECAST/ACTUALを一意に保持し、曜日、天候、最低/最高気温、季節、イベント、販促、出所を記録するテーブルとAPIを追加した。
- 予報と実績は上書きせず別レコードで保持する。UNIQUE、種別、曜日、気温順序をDB制約で保護した。
- ADMIN/OWNER/BUYER向けの手入力・更新・一覧とCSV取込を実装し、CSVは行ごとにCREATED/UPDATED/FAILEDとエラーを返す。変更前後はAuditLogに記録する。
- 外部天気は`WeatherProvider` interfaceとFake実装に分離し、本番接続は後続Ticketの境界とした。
- GitHub Actions run `37183940567`で全315 tests、Pint、Frontend production buildが成功した。`git diff --check`も成功した。

# Ticket 045 販売実績・曜日別需要集計（2026-10-04、完了）

- 確定かつ未取消のSaleItemだけを正本とし、商品×店舗×JST業務日の数量を再構築可能なupsert集計にした。下書き、取消、注文数は需要実績に含めない。
- ACTUAL需要要因がある日の販売0件をZERO、営業/休業を判定できない日を数量NULLのMISSINGとし、0需要と欠損を分離した。
- 曜日、月、季節、天候、気温帯、イベント、特売で比較できるAPIとCSVを追加し、母数、欠損数、合計、平均を返す。
- 集計時刻と対象期間を保持し、同一期間の再実行で二重計上しないことを検証した。
- GitHub Actions run `37184287578`でPHPUnit、Pint、Frontend production buildが成功した。`git diff --check`も成功した。

# Ticket 046 基礎需要予測・バージョン（2026-10-04、完了）

- 承認済み予測ルール版、実行ヘッダ、商品別明細を追加し、店舗×対象日×ルール版の重複実行を一意制約と店舗行lockで防止した。
- 初期方式は対象曜日の直近非欠損実績の中央値×承認済み天候/販促補正係数とし、BCMathでdecimal計算した。
- 参照期間、凍結時刻、需要要因、履歴母数、基礎値、補正係数、最終値、根拠、ルール内容をsnapshot保存し、後日の要因修正で既存結果が変わらないようにした。
- 最低母数未満はUNAVAILABLEとし、理由付きの明示的手入力だけをFALLBACKとして保存する。0実績は欠損と分離して中央値に含める。
- GitHub Actions run `37184675212`でPHPUnit、Pint、Frontend production buildが成功した。`git diff --check`も成功した。

# Ticket 047 予測精度・判断差異分析（2026-10-04、完了）

- システム予測値を上書きせず、担当者の採用/修正値、理由、操作者、改訂番号を別履歴として保持する。予測と異なる値は理由必須とした。
- 対象日終了後に予測、人の採用値、販売実績の3値から符号付き誤差、絶対誤差、誤差率をBCMathで評価する。実績0の誤差率はNULLとした。
- 評価入力hashで同一再集計を再利用し、取消・訂正後は新しい評価版を作成して過去版を保持する。
- 商品、曜日、天候、気温帯、イベント、特売、ルール版ごとの母数付きMAE、少数母数警告、CSVを追加した。担当者の自動評価や自動発注には使用しない。
- GitHub Actions run `37184967341`でPHPUnit、Pint、Frontend production buildが成功した。`git diff --check`も成功した。

# Ticket 048 発注推奨連携・Phase 03統合UI（2026-10-04、完了）

- 商品予測または担当者の採用値を有効レシピ版の原材料分量でdecimal変換し、既存OrderRecommendationServiceの日需要候補へ接続した。
- 予測参照ID、ルール版、商品→レシピ版→原材料の変換根拠、対象日数、予測/Fallback出所を発注推奨snapshotに保存する。
- 予測不可、有効レシピ不在、または機能無効時は理由付き手入力需要へFallbackする。CASE/EACH丸め、1.5日分、安全在庫、現在庫、未入荷残、担当者修正、承認、FAX、直接買付の既存ルールは変更していない。
- 日次ジョブは店舗×対象日の一意制約と行lockで同時実行を防止し、開始/終了、処理件数、成功/失敗件数、結果、エラー概要を保持する。
- Vueに需要予測・精度・発注根拠・日次ジョブのレスポンシブ画面を追加し、公開レシピ画面と同一ナビゲーションで提供した。自動発注は行わない。
- GitHub Actions run `37186409116`で全324 tests、Pint 407 files、Frontend production buildが成功した。`git diff --check`も成功した。

# Phase 03 完了確認（2026-10-04）

- Ticket 040〜048の実装、専用Feature Test、ADR/ロードマップ、実装ログを確認した。
- 承認待ちの外部天気接続、業務日切替時刻、営業/休業日マスタ、係数改定はルール版とProvider境界に留め、独断で本番接続・0需要化していない。
- 高度AI、自動発注、マーケット決済、売上分配は対象外のままとした。

# RM-FL-004 Flutter基盤（2026-10-04、完了）

- `mobile/`にFlutterプロジェクト基盤を追加し、Riverpod、go_router、Dio、secure storageを採用した。
- 環境別API URL、release時HTTPS検証、Bearer token・日本語・アプリ版・端末種別・request_id・Idempotency-Keyの共通処理を追加した。
- 認証状態、ログイン画面、4領域の下部ナビゲーション、共通エラー分類とrequest_id表示を実装した。
- GitHub ActionsへFlutter 3.35.4のformat、analyze、test品質ゲートを追加した。
- GitHub Actions run `37191262999`でFlutter format、analyze、全test、PHPUnit 324 tests、Pint、Frontend production buildが成功した。

# RM-FL-005〜011 FlutterデモMVP（2026-10-11、完了）

- モバイルAPI完成前でも受入フローを確認できるデモRepositoryを追加し、実API接続は `USE_DEMO=false` で既存のDio・secure storage基盤へ切り替え可能にした。
- 公開レシピ一覧・詳細、無料取得、取得履歴、申告、出品一覧・編集・同意・提出、プロフィール、ポイント、端末管理、設定の画面を4領域のナビゲーションへ統合した。
- 取得操作は重複しないデモ実装とし、ポイントを消費しない表示、出品状態の日本語表示、空状態・通信エラー・再読込、主要なアクセシビリティ表示を追加した。
- LaravelモバイルAPI、画像アップロード、共有リンク、実端末失効はバックエンド契約確定後にデモRepositoryから差し替える。
- DemoMarketRepositoryの取得冪等性と公開レシピ材料データのUnit testを追加した。
- GitHub Actions run `38139361222`でFlutter format、analyze、全test、PHPUnit、Pint、Frontend production buildが成功した。
# 2026-10-15 forkインセンティブ更新

- 既存`RecipeMarketService::publicQuery()`、`PointService`、`CustomerOrderFulfillmentService`を再利用し、公開可否・残高・注文完了の正本を増やさずに接続した。
- 有料forkは同一transactionでMYレシピと版・材料を複製し、`FORK_SPEND -5`と`FORK_INCENTIVE +5`を同じoperationに保存する。無料forkは0/0でポイント台帳を作らない。保有上限5、自作拒否、公開状態・残高再確認を実装した。
- 手動票は1ユーザー×1Listingの一意制約、-1/+1または無料作者0、票イベント、お気に入りupsertを同一transactionで処理する。
- 注文明細へListing参照を追加し、サーバーの`COMPLETED`遷移時に購入系列を直列更新する。初回0、2回目以降各1票で、自動票はポイント台帳を更新しない。
- Flutter詳細画面にforkの費用・作者付与説明、1pt手動投票、票数を追加し、ポイント画面の説明を新制度へ更新した。
- 検証: PostgreSQL全migration成功、専用3 tests / 28 assertions、関連18 tests / 169 assertions、全327 tests / 1810 assertions、Pint、Vue production buildが成功した。FlutterはホストSDKが異常終了したため固定版3.35.4コンテナへ切替え、format、analyze（0 issues）、全10 testsが成功した。
- 保留: 無料移行定期ジョブ、ランキング、部分返金・後日取消、本人fork、停止・退会作者の扱い。

# 2026-10-15 FlutterマーケットプロフィールDB登録

- `GET /api/me/market-profile`を追加し、未登録時は`data: null`、登録済み時は公開可能な最小項目だけを返すようにした。
- 既存`PUT /api/me/market-profile`のDB保存をFlutter Repositoryへ接続し、固定値デモ画面を表示名・紹介文の登録／編集フォームへ置換した。
- マイページへ未登録／登録済み状態と編集導線を追加した。メールアドレス、内部User ID、StorageパスはマーケットプロフィールAPIへ含めない。
- Laravel Feature Test 2件（14 assertions）、Flutter Repository Test 2件、Flutter analyzeを追加・実行した。
- プロフィール画像の端末選択・アップロード接続は未実装として設計書へ明示した。

# 2026-10-15 Flutterアカウント情報登録

- 公開マーケットプロフィールと個人情報を分離し、`user_account_profiles`へ氏名、生年月日、性別、住所を1対1で保存する構成を追加した。メールアドレスは既存`users.email`を使用する。
- 年齢は保存せず、生年月日から取得時点で算出する。性別と住所は任意入力とした。
- 本人用`GET /api/me/account-profile`、`PUT /api/me/account-profile`とFlutter登録・編集画面を追加した。
- 監査ログには更新項目名だけを記録し、住所や生年月日の値を複製しない。
