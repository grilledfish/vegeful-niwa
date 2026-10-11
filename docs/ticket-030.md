# Ticket 030: 取得・注文・販売へのマーケットsnapshot連携

Ticket 025で導入したrecipe_acquisitions、Ticket 027で導入したListingの公開・審査状態、Ticket 028で導入した同意・作者状態、Ticket 029で導入した画像基盤を前提に、レシピ取得、注文、販売へ作者・レシピ・画像の表示snapshotを連携する。

本Ticketは、取得または販売時点の表示内容を後から再現できるようにするための履歴拡張である。ポイント、決済、在庫、原価、粗利、取消、監査、Idempotencyの既存正本を変更してはならない。

## 1. 前提資料と既存実装

実装開始前に以下を読むこと。

- AGENTS.md
- CODEX_INSTRUCTIONS.md
- docs/decisions.md
- docs/implementation-log.md
- docs/ticket-025.md
- docs/ticket-026.md
- docs/ticket-027.md
- docs/ticket-028.md
- docs/ticket-029.md
- src/app/Http/Controllers/Api/RecipeMarketController.php
- src/app/Models/RecipeAcquisition.php
- src/app/Models/RecipeMarketListing.php
- src/app/Models/RecipeVersion.php
- src/app/Models/Sale.php
- src/app/Models/SaleItem.php
- src/app/Models/SaleItemCost.php
- src/app/Services/RecipeMarketService.php
- src/app/Services/SaleService.php
- src/app/Services/SaleInventoryService.php
- src/tests/Feature/Ticket025PointTest.php
- src/tests/Feature/Ticket027RecipeMarketPublicationTest.php
- src/tests/Feature/SaleManagementTest.php
- src/tests/Feature/SaleInventoryAndProfitTest.php

既存のRecipe、RecipeVersion、RecipeVersionItem、RecipeMarketListing、RecipeAcquisition、Sale、SaleItem、SaleItemCost、StockMovement、PointTransaction、AuditLog、IdempotencyKeyの意味と不変性を維持する。

## 2. 目的

以下を満たす。

1. レシピ取得時点の作者表示名、紹介文、レシピ名、説明、Listingタイトル・説明、RecipeVersion、材料表示、画像識別子を再現できる。
2. 取得後に作者、Listing、RecipeVersion、画像が変更・停止・退会しても、既存取得記録の履歴表示を壊さない。
3. マイレシピを注文または販売へ利用する場合、利用対象の取得記録と表示snapshotを確認できる。
4. 注文・販売の既存金額、決済、在庫払出、原価snapshot、粗利計算へ影響を与えず、表示情報だけを固定する。
5. Ticket 029の画像を、取得・販売時点で参照した公開識別子とvariant情報として保存する。
6. 取得、注文、販売、取消、監査の二重処理・改変・個人情報漏洩を防ぐ。

## 3. 基本境界

| 対象 | 本Ticketの責務 | 対象外 |
|---|---|---|
| レシピ取得 | 取得時snapshot、履歴表示、再取得防止 | ポイント消費・取得料金 |
| 注文 | 注文対象レシピのsnapshot参照 | 実決済事業者、カード情報、注文料金の再設計 |
| 販売 | SaleまたはSaleItemとのマーケット参照・表示snapshot | SaleItemCost、StockMovement、粗利ロジック |
| 画像 | 取得・注文・販売時の識別子snapshot | 画像バイナリの複製、署名URLの長期保存 |
| 作者 | 表示名・紹介文のsnapshot | 作者への報酬、売上分配、著作権移転 |

Ticket 025で採用したとおり、レシピ取得はポイント購入ではない。取得時にポイント台帳を増減させない。カード番号、CVV、決済token、署名URL、Storage内部keyをsnapshotへ保存しない。

## 4. Snapshotの原則

### 4.1 固定する情報

用途ごとに以下の表示情報をJSONまたは専用列で保存する。DBのnumeric値はdecimal文字列とし、PHP / JavaScriptのfloatで再計算しない。

- Listing IDとListing公開状態の取得時点
- Recipe ID、RecipeVersion ID、version_no
- Recipe名、Recipe説明
- Listingタイトル、Listing説明
- 作者の公開表示名、紹介文、アイコンの公開識別子
- 材料のID、表示名、数量、単位、表示順
- 画像のpublic_identifier、role、variant、表示順、代表画像フラグ
- snapshot version、作成者、取得・注文・販売日時

画像URLは期限切れになるため保存しない。必要な表示時に、現在の公開条件を満たす画像について短期URLを再発行する。停止・削除後に過去画像を表示できるかは、保存済みsnapshotの公開運用方針に従い、Ticket 029の署名URL検証を迂回しない。

### 4.2 用途別の分離

取得snapshot、注文snapshot、販売snapshotを同じmutable JSONへ集約しない。既存のrecipe_acquisitions、注文の既存テーブル、Sale / SaleItemの用途ごとに、後から上書きされない領域を設ける。

公開プロフィールの現在値を更新しても、既存snapshotは変わらない。RecipeVersionやListingの新Version・再申請・画像差替えは、過去snapshotを書き換えず新しいsnapshotの対象とする。

## 5. 取得処理

### 5.1 取得条件

- PUBLICまたはLINKのListingだけを取得対象とする。
- SUSPENDED、ARCHIVED、PRIVATE、DRAFT、審査中、無効作者のListingは404または既存の非公開応答とする。
- ListingとRecipeVersionの整合性、承認済みRecipeVersion、作者状態、必要な同意、READY画像をService内で再確認する。
- 同じUserと同じListingの取得重複は既存の一意制約と行ロックで防止する。
- 取得処理は既存のポイント台帳へ書き込まない。

### 5.2 取得snapshot

recipe_acquisitionsへ必要なsnapshot列を追加するか、1対1の専用snapshotテーブルを追加する。既存のrecipe_id、recipe_version_id、取得日時、一意制約は維持する。

取得作成とsnapshot作成は同一transactionとする。snapshot保存に失敗した場合、取得記録もrollbackする。既存取得のsnapshotが欠落している場合、過去データを推測して書き換えず、運用上の再構築方針を別途記録する。

既存取得の再送は同じ取得結果を返し、新しいsnapshot、ポイント台帳、監査ログを重複作成しない。取得APIへIdempotency-Keyが必要な既存方針がある場合は維持し、ない場合も本Ticketで作成系キーの採用を検討する。

## 6. 注文・販売連携

### 6.1 利用資格

注文・販売でマイレシピを利用する場合、対象UserがそのListingを取得済みであることをサーバー側で確認する。クライアントからRecipe ID、RecipeVersion ID、作者ID、画像識別子だけを送られても正本として信用しない。

対象RecipeVersion、Listing、作者、画像をDBから再取得し、公開・停止・同意・READY状態を確認する。既存取得後の作者無効化やListing停止を、過去の取得記録や確定取引の削除理由にしてはならない。

### 6.2 注文snapshot

注文モデルが既に存在する場合は、注文確定時にマーケット参照と表示snapshotを固定する。注文モデルが存在しない場合は、Ticket 025〜029の範囲を越えて新しい決済・注文状態を独断で導入せず、既存Saleの顧客・レシピ参照境界へ限定して実装する。

注文snapshotには作者・レシピ・画像の表示情報だけを保存し、販売金額、税、決済状態、原価は既存の注文・販売正本を利用する。新しいレシピ取得料、ポイント消費、報酬計算、売上分配は追加しない。

### 6.3 販売snapshot

既存SaleまたはSaleItemへマーケットListingとRecipeVersionの参照、および販売時点snapshotを追加する。どのSaleItemがどのマイレシピを利用したかを一意に追跡できるようにする。

- Sale CONFIRMED処理の既存transaction内でsnapshotを保存する。
- RecipeVersionの材料払出は既存SaleInventoryServiceへ委譲する。
- 材料snapshot、単価、原価、粗利は既存SaleItemCostの正本を使用する。
- マーケット表示snapshotを変更してもSaleItemCost、StockMovement、粗利は変わらない。
- Saleの取消・逆仕訳では元の販売snapshotを保持し、逆movementだけを既存方針で作成する。
- DRAFT Saleのsnapshotを確定実績として扱わず、確定時に対象を再確認する。

## 7. DB・migration方針

既存migrationを変更せずforward migrationを追加する。実際の列名は既存命名規則を確認して決めるが、以下を満たす。

- 取得、注文、販売の各snapshotは用途ごとに識別できる。
- RecipeVersion、Listing、作者、画像の内部参照IDと表示snapshotを必要な範囲で保持する。
- 表示名、説明、材料、画像識別子は後から変更されない。
- snapshot JSONへsecret、token、Storage内部key、メール、電話、住所、監査内部情報を入れない。
- 既存FK、一意制約、recipe_acquisitionsの重複防止を壊さない。
- 取引・取得の物理削除を前提にしない。
- PostgreSQL / SQLite双方でforward migrationと既存データを扱える。

画像snapshotの例:

    {
      "public_identifier": "opaque-id",
      "role": "LISTING",
      "variant": "thumbnail",
      "sort_order": 0,
      "is_primary": true
    }

JSONを採用する場合も、必要な検索・一意性・監査項目は専用列または既存indexで補強する。snapshotの全文をAuditLogへ重複保存せず、変更対象とsnapshot version等の要約だけを記録する。

## 8. API / Resource / Policy境界

既存APIとの互換性を優先し、必要に応じて以下を追加・拡張する。

| HTTP | Endpoint例 | 用途 | 方針 |
|---|---|---|---|
| POST | /api/recipe-market/{listing}/acquire | 取得と取得snapshot | 既存取得処理を拡張 |
| GET | /api/my/recipe-acquisitions | 自分の取得とsnapshot表示 | 自分の記録だけ |
| GET | /api/recipe-market/acquisitions/{acquisition} | 取得詳細 | 本人または運営 |
| POST | 既存注文確定API | 注文snapshot固定 | 既存注文状態を維持 |
| POST | 既存Sale確定API | 販売snapshot固定 | 既存Sale transactionへ統合 |

公開Listing Resourceへ取得者、注文、販売snapshot、内部RecipeVersion ID、内部User ID、原価、在庫、ポイント、決済情報を返さない。本人向けResourceと運営向けResourceを分離する。

Policyは取得履歴、注文利用、販売参照、snapshot閲覧を対象ごとに分離する。CUSTOMERは自分の取得・注文履歴だけ、CREATORは自分の投稿と自分に関係する公開情報だけ、REVIEWERは審査・運用上必要な範囲、OWNER / ADMINは業務上必要な範囲へ限定する。

## 9. Transaction・Audit・Idempotency

取得、注文確定、Sale確定、Sale取消は以下を基本とする。

1. Policy / Gateで認可する。
2. Idempotency-Keyを検証する。
3. Listing、RecipeAcquisition、注文またはSaleを決められた順序でlockForUpdateする。
4. 公開状態、作者状態、取得資格、RecipeVersion、READY画像を再確認する。
5. 業務記録と用途別snapshotを作成する。
6. 既存のポイント、在庫、原価、決済処理を既存Serviceへ委譲する。
7. AuditLogを同一transaction内で記録する。
8. Idempotency完了記録を保存してcommitする。

同一Key・同一payloadの再送は初回結果を返す。同一Key・異なるpayloadは409とする。業務状態、snapshot、AuditLog、ポイント、StockMovement、SaleItemCostのいずれかに失敗した場合は全体をrollbackする。

## 10. セキュリティ・個人情報

- login ID、メールアドレス、電話番号、住所、パスワード、Authorization、Cookie、決済tokenをsnapshotへ保存しない。
- token平文、画像署名URL、Storage内部keyをsnapshot、AuditLog、通常ログへ保存しない。
- 作者の公開表示名・紹介文だけをsnapshotし、通報者・異議申立人の情報を取引Resourceへ混入させない。
- 過去snapshotを現在の公開queryの代替にしない。新規取得・注文・販売は毎回現在の公開条件を確認する。
- APIエラーへSQL、絶対パス、stack trace、secretを返さない。
- Vue側で表示内容を組み立てず、サーバーが用途ごとのResource境界を決める。

## 11. テスト計画

専用Feature Testを追加し、少なくとも以下を検証する。

### Acquisition

- PUBLIC / LINKだけが取得できること
- SUSPENDED / ARCHIVED / PRIVATE / DRAFT、無効作者、審査未承認、READY画像なしを拒否すること
- 作者名、レシピ名、Listing説明、材料、画像識別子、snapshot versionが保存されること
- 後日の作者プロフィール、Listing、RecipeVersion、画像状態変更で取得snapshotが変わらないこと
- 同一User・Listing取得の重複と同一Key再送を防止すること
- 取得でポイント残高、Sale、在庫、原価が変化しないこと

### Order / Sale

- 取得済みのレシピだけが注文・販売対象になること
- 取得していない、停止中、無効作者の新規利用を拒否すること
- Sale確定時に販売snapshotが保存されること
- DRAFT Saleでは確定snapshot、ポイント、在庫、原価が作成されないこと
- SaleItemが複数ある場合にsnapshotとSaleItemの対応が崩れないこと
- RecipeVersionやプロフィール変更後も過去販売snapshot、SaleItemCost、粗利が不変であること

### Cancellation / idempotency

- 確定Sale取消で元snapshotを保持し、逆movementだけを作成すること
- 取消や取得の再送でsnapshot、ポイント、StockMovement、SaleItemCost、AuditLogが重複しないこと
- 同一Keyのpayload違いを409で拒否すること
- AuditLogまたはsnapshot保存失敗時に業務状態がrollbackすること

### Privacy / regression

- 公開Resourceへ内部User ID、login ID、連絡先、token、Storage key、原価、ポイントが漏れないこと
- 既存Ticket 025のポイント、Ticket 027の公開・LINK token、Ticket 028の停止・作者状態、Ticket 029の画像配信を回帰すること
- PostgreSQL / SQLiteのmigration、専用テスト、全テストを実行すること
- Pint、npm run build、git diff --checkを実行すること

## 12. 対象外と確認事項

- レシピ取得へのポイント課金、取得料金、決済事業者接続、カード情報保存。
- 作者への報酬、売上分配、現金換金、外部送金。
- フォーク、派生レシピ、公式商品化、マーケット内ランキング。
- 既存注文モデルがない場合の新規注文状態・決済状態の独断導入。
- 画像バイナリの長期複製、署名URLの長期保存、CDNキャッシュ契約。
- 退会後にどの表示snapshotを誰へ見せるかという法務・運用の最終判断。

## 13. 受入条件

- [ ] 取得・注文・販売の用途ごとに作者・レシピ・画像snapshotを固定保存できる。
- [ ] 後日のマスタ、プロフィール、Listing、RecipeVersion、画像変更が過去snapshotへ遡及しない。
- [ ] 新規取得・注文・販売は現在の公開状態、作者状態、取得資格をサーバー側で再確認する。
- [ ] ポイント、決済、在庫、原価、粗利、SaleItemCost、StockMovementの既存正本を変更しない。
- [ ] 取消時に元のsnapshotと確定取引を保持する。
- [ ] token、署名URL、Storage内部key、個人情報、内部監査情報をsnapshot・Resource・ログへ漏らさない。
- [ ] transaction、行ロック、Idempotency-Key、AuditLogで重要処理を保護する。
- [ ] PostgreSQL / SQLiteのmigration、専用テスト、全テスト、Pint、npm build、git diff checkが成功する。

以上により、Ticket 030は「マーケット由来の取得・注文・販売表示を業務時点のsnapshotとして再現できる基盤」を成果物とし、権利・報酬・決済の未承認事項は後続へ残す。
