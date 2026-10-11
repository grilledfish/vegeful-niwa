# Ticket 027: レシピマーケット掲載・審査・公開Policy実装

Ticket 026で確定したレシピマーケット公開基盤のうち、ListingとRecipeVersionの整合性、公開状態、公開申請・審査履歴、CUSTOMER / CREATOR capability、Policy / Gate、公開queryを実装する。

権利同意・プロフィール・通報・停止・異議申立ての詳細履歴はTicket 028、画像アップロードと配信はTicket 029、取得・注文・販売への表示snapshot連携はTicket 030で実装する。本Ticketで未承認の法務・会計・報酬制度を確定してはならない。

## 1. 前提資料と既存実装

実装開始前に以下を読むこと。

- `AGENTS.md`
- `CODEX_INSTRUCTIONS.md`
- `docs/decisions.md`
- `docs/implementation-log.md`
- `docs/ticket-025.md`
- `docs/ticket-026.md`
- `src/app/Http/Controllers/Api/RecipeMarketController.php`
- `src/app/Models/RecipeMarketListing.php`
- `src/app/Models/RecipeAcquisition.php`
- `src/app/Policies/RecipePolicy.php`
- `src/app/Policies/RecipeVersionPolicy.php`
- `src/database/migrations/2026_09_12_010000_add_ticket_025_point_fields.php`
- `src/tests/Feature/Ticket025PointTest.php`

既存のRecipe、RecipeVersion、RecipeVersionItem、Sale、SaleItemCost、StockMovement、AuditLog、Idempotencyの正本と不変性を維持する。Ticket 025のポイント台帳、Reward、既存取得処理は本Ticketの公開判定の副作用として書き換えない。

現在のTicket 025実装には以下の差分がある。

- `recipe_market_listings.status`は実質`DRAFT` / `PUBLISHED`であり、026で採用した`PRIVATE` / `LINK` / `PUBLIC` / `SUSPENDED` / `ARCHIVED`を表現できない。
- Listing作成時に`recipe_id`、`recipe_version_id`、`owner_user_id`の所有関係を十分に検証していない。
- `PUBLISHED`化に審査承認履歴・審査者・承認版の固定条件がない。
- APIの所有者・運営者判定がControllerにあり、公開・取得Policyが正本になっていない。
- `LINK`のtoken、申請履歴、差戻し理由、審査結果の保存場所がない。
- 取得記録への作者名・タイトル・説明・画像snapshotは本Ticketでは追加しない。

## 2. 目的

以下を満たす公開基盤を作る。

1. Listingが本人所有のRecipeとRecipeVersionだけを参照する。
2. 026で採用した公開状態と遷移をDB・Service・Policyで一貫して強制する。
3. 公開前の申請・審査・差戻し・承認を履歴として追跡できる。
4. CUSTOMER / CREATOR capabilityと既存の業務roleを分離する。
5. 公開一覧・詳細・LINK閲覧で非公開データを返さない。
6. 重要な状態変更・申請・審査をAuditLogと冪等性で保護する。
7. 既存の取得、ポイント、販売、在庫、原価、取消の正本を変更しない。

## 3. 採用状態と状態遷移

Listingのstatusは以下を採用する。

| 状態 | 意味 | 公開一覧 | LINK閲覧 | 新規取得 |
|---|---|---:|---:|---:|
| `DRAFT` | 作者が作成・編集している状態 | 不可 | 不可 | 不可 |
| `PRIVATE` | 非公開。作者と運営だけが確認可能 | 不可 | 不可 | 不可 |
| `LINK` | 承認済み版の限定公開 | 不可 | 可 | 可 |
| `PUBLIC` | 公開一覧・詳細へ掲載 | 可 | 可 | 可 |
| `SUSPENDED` | 通報・規約・安全上の理由による一時停止 | 不可 | 不可 | 不可 |
| `ARCHIVED` | 公開終了・削除要請・退会等による終了 | 不可 | 不可 | 不可 |

申請中はListing statusへ追加せず、申請履歴の状態で表現する。申請中のListingは公開一覧、公開詳細、LINK閲覧、新規取得の対象にしない。

| 遷移 | 実行主体 | 必須条件 |
|---|---|---|
| 作成 → `DRAFT` | CREATOR capability、ADMIN / OWNER | Listing、Recipe、編集対象DRAFT RecipeVersionが本人所有であること。 |
| `DRAFT` → `PRIVATE` | 作者、ADMIN / OWNER | 必須項目、権利保有確認、店舗利用同意等を満たすこと。 |
| `PRIVATE` → `LINK` | 作者、ADMIN / OWNER | 対象版の審査承認済み、公開条件充足、token発行済みであること。 |
| `PRIVATE` → `PUBLIC` | ADMIN / OWNER（作者は申請された運営操作の範囲のみ） | 審査承認済み、承認済みRecipeVersionを参照、公開条件充足。 |
| `LINK` → `PUBLIC` | 作者、ADMIN / OWNER | 同一承認済み版を参照し、公開条件を再確認すること。 |
| `PUBLIC` → `LINK` / `PRIVATE` | 作者、ADMIN / OWNER | 公開終了操作をAuditLogへ記録すること。 |
| `PUBLIC` / `LINK` → `SUSPENDED` | ADMIN / OWNER / REVIEWER | 理由必須。緊急停止は実施者・根拠も記録すること。 |
| `SUSPENDED` → `LINK` / `PUBLIC` | ADMIN / OWNER | 問題解消、再審査、再公開承認を履歴とAuditLogへ記録すること。 |
| `DRAFT` / `PRIVATE` / `LINK` / `PUBLIC` / `SUSPENDED` → `ARCHIVED` | 作者、ADMIN / OWNER | 物理削除せず、公開終了・削除要請・退会理由を記録すること。 |
| `ARCHIVED` → 任意状態 | 不可 | 復活せず、新規Listingを作成する。 |

審査承認なしの`LINK` / `PUBLIC`化は禁止する。Listingのstatus更新をModel直接更新やControllerの個別ifで実装せず、専用Service / Actionに集約する。

## 4. ListingとRecipeVersionの整合性

### 4.1 作成・更新時の検証

- `recipe_id`が指定Recipeを参照すること。
- `recipe_version_id`が同じRecipeのRecipeVersionを参照すること。
- `owner_user_id`はリクエスト値を信用せず、サーバー側で確定すること。
- マイレシピはRecipeの所有者、RecipeVersionの作成者・所有関係が一致すること。
- 他人のRecipe、他人のRecipeVersion、標準Recipeの管理者専用版を一般CREATORがListing化できないこと。
- Listing作成時のRecipeVersionはDRAFTまたは公開対象として許可された版だけとする。公開対象版の判定はRecipeVersionの既存statusと所有関係を基にServiceで行う。
- 公開済みListingが参照するRecipeVersionは直接編集・差替えできない。変更は新しいRecipeVersionと新しい申請対象を作成する。
- Listingタイトル・説明を公開後に変更する場合は、既存版の公開内容を暗黙に変えず、再審査対象として扱う。

### 4.2 既存データの移行

新規migrationで公開状態を拡張する。既存データを物理削除しない。

- 既存`DRAFT`は`DRAFT`として保持する。
- 既存`PUBLISHED`は、既存の公開状態を失わないため原則`PUBLIC`へ移行する。
- 既存`PUBLISHED`について審査履歴が存在しないため、移行時に審査承認済みと捏造しない。Ticket 027の移行記録へ「025以前の既存公開データ」と記録し、運営が再確認できる状態にする。
- 既存ListingがRecipe / RecipeVersion / owner_user_idの整合性を満たさない場合は自動公開せず、公開queryから除外し、修正対象一覧へ出す。既存取得記録とRecipeVersion IDは削除・書換えしない。
- 既存`recipe_acquisitions`の外部キーや重複制約を変更しない。

この移行方針は既存公開の可視性と監査可能性を両立するためのTicket 027の仮決定であり、業務責任者が既存公開を再審査する運用を必要とする。

## 5. 申請・審査履歴

### 5.1 申請履歴

Listingとは別に、少なくとも以下を保持する`recipe_market_reviews`（または同等の申請履歴テーブル）を追加する。

| 項目 | 内容 |
|---|---|
| `id` | PK |
| `recipe_market_listing_id` | 対象Listing FK |
| `recipe_version_id` | 申請時点のRecipeVersion FK |
| `applicant_user_id` | 申請者FK |
| `status` | `SUBMITTED` / `RETURNED` / `APPROVED` / `REJECTED` / `WITHDRAWN`等 |
| `submission_no` | Listing内で単調増加する申請番号 |
| `submitted_at` | 申請日時 |
| `reviewed_by` | 審査者FK nullable |
| `reviewed_at` | 審査日時 nullable |
| `reason` | 差戻し・却下・停止等の理由 |
| `checklist` | 審査項目の結果。秘密情報を含めないJSON |
| `created_at` / `updated_at` | timestamptz |

実際のテーブル名・列の追加は既存命名規則とmigration実装時に確定するが、申請対象版、申請者、審査者、結果、理由、日時は必須とする。

### 5.2 申請条件

申請時に以下をサーバー側で検証する。

- タイトル、説明、対象RecipeVersion、材料・分量・単位が存在すること。
- アレルゲン申告、健康・医療効果表現の確認、権利保有確認、店舗表示・注文・販売・サービス内宣伝利用の同意が揃っていること。
- 申請者が対象ListingとRecipeVersionを編集できること。
- 同じRecipeVersionに対して未処理の申請が二重作成されないこと。
- 申請後のRecipeVersionはimmutableであること。変更は新Versionまたは新しい申請対象を作成すること。

### 5.3 審査条件

- REVIEWERが審査できる。ADMIN / OWNERは代行審査できる。
- 投稿者本人は自分のListingを単独で承認できない。申請者と審査者が同一の場合は拒否する。
- 差戻し・却下・停止には理由を必須とする。
- 審査項目は内容、材料、アレルゲン、表示、権利、画像（画像は029実装まで存在確認・権利確認の境界）とする。
- 承認は自動公開を意味しない。承認後に許可された公開操作を別途行う。
- 申請・審査・差戻し・承認・却下・公開・停止・再公開は、業務更新と同一transaction内でAuditLogへ記録する。
- AI・自動審査は導入しない。将来導入しても補助情報として保存し、承認・公開の正本にしない。

## 6. CUSTOMER / CREATOR capabilityとPolicy

既存の業務role（`ADMIN`、`OWNER`、`REVIEWER`等）へ`CUSTOMER` / `CREATOR`を追加せず、当面は既存`USER`を基底とするcapabilityまたはprofileで表現する。capabilityの保存方式は既存認証・User拡張に合わせ、Controllerから直接role文字列を散在参照しない。

認可の正本はLaravel Policy / Gateとする。

| 操作 | CUSTOMER | CREATOR（本人） | REVIEWER | OWNER / ADMIN |
|---|---:|---:|---:|---:|
| 公開`PUBLIC`一覧・詳細 | 可 | 可 | 可 | 可 |
| 承認済み`LINK`閲覧 | 可 | 可 | 可 | 可 |
| 自分のDRAFT作成・編集 | 不可 | 可 | 不可 | 代行可 |
| 自分のListing申請 | 不可 | 可 | 不可 | 代行可 |
| 自分のListing公開終了 | 不可 | 可 | 不可 | 可 |
| 他人の非公開・DRAFT閲覧 | 不可 | 不可 | 審査対象のみ | 運営上必要な範囲 |
| 審査・差戻し | 不可 | 不可 | 可（自己投稿除く） | 可（自己投稿単独承認除く） |
| 公開・停止・再公開 | 不可 | 不可（公開終了のみ） | 停止提案・再審査 | 可 |
| 取得 | 可 | 可 | 可 | 可 |

Policyは少なくともListingの`viewAny`、`view`、`create`、`update`、`submit`、`publish`、`unpublish`、`suspend`、`review`、`archive`を対象とする。公開一覧はPolicyだけに依存せず、status、審査承認、owner/user状態をquery条件で必ず絞る。

## 7. LINK限定公開

Ticket 026の方針に従い、token平文はDB・監査ログ・通常ログへ保存しない。

- tokenは暗号学的乱数で生成し、DBにはhashと発行・失効日時だけを保存する。
- 再発行時は旧tokenを即時無効化する。
- `LINK`の閲覧はtoken検証後、対象Listingが`LINK`または`PUBLIC`である場合に限る。
- `SUSPENDED` / `ARCHIVED` / `PRIVATE` / `DRAFT`ではtokenが正しくても404または同等の非公開応答とする。
- tokenをURL、AuditLog、エラー本文、アクセスログへ出力しない。
- アクセスログは利用者ID（認証済みの場合）、Listing、時刻、結果だけとする。

画像の署名付きURL、EXIF除去、ウイルス検査、サムネイル生成はTicket 029で実装する。027では画像ファイルを新規アップロードしない。

## 8. API設計

既存025 APIとの互換性を確認し、公開状態・Policy・申請履歴を追加する。ControllerはRequest、認可、Service呼出し、Resource返却に限定する。

| HTTP | Endpoint | 用途 | 冪等性 |
|---|---|---|---|
| `GET` | `/api/recipe-market` | `PUBLIC`一覧 | 不要 |
| `GET` | `/api/recipe-market/{listing}` | `PUBLIC`詳細 | 不要 |
| `GET` | `/api/recipe-market/link/{token}` | `LINK`詳細 | 不要。tokenは保存・ログ出力しない |
| `POST` | `/api/recipes/{recipe}/market-listing` | DRAFT Listing作成 | 作成系はIdempotency-Keyを必須化する方針を確認 |
| `PUT` | `/api/recipe-market/{listing}` | DRAFTまたは再審査対象の更新 | Idempotency-Keyを必要に応じて使用 |
| `POST` | `/api/recipe-market/{listing}/submit` | 公開申請 | 必須 |
| `POST` | `/api/recipe-market/{listing}/review` | 審査結果登録 | 必須 |
| `POST` | `/api/recipe-market/{listing}/publish` | `PRIVATE` / `LINK` / `PUBLIC`化 | 必須 |
| `POST` | `/api/recipe-market/{listing}/unpublish` | `LINK` / `PRIVATE`化 | 必須 |
| `POST` | `/api/recipe-market/{listing}/suspend` | 停止 | 必須 |
| `POST` | `/api/recipe-market/{listing}/archive` | アーカイブ | 必須 |
| `POST` | `/api/recipe-market/{listing}/link-token/rotate` | LINK token再発行 | 必須 |
| `POST` | `/api/recipe-market/{listing}/acquire` | 既存取得処理 | 既存025の冪等性・重複防止を維持 |
| `GET` | `/api/my/recipe-acquisitions` | 自分の取得履歴 | 不要 |

Endpoint名は既存ルートとの互換性を優先して最終調整する。`publish`は既存の無条件PUBLISHED更新を廃止し、Serviceの状態遷移・審査承認・Policyを通す。

## 9. Resource / queryの公開境界

公開一覧・詳細で返してよいのは、公開用に確定した以下の情報だけとする。

- Listing ID
- 公開状態、公開日時
- Listingのタイトル・説明
- 承認済みRecipeVersionの材料・分量・単位
- 公開プロフィールの最小項目（表示名、紹介文、アイコン識別子、公開レシピ数）
- Ticket 029で定める公開画像識別子

以下は公開Resourceへ含めない。

- login ID、メールアドレス、電話番号、住所、パスワード、内部User ID
- 非公開・審査中の申請履歴、差戻し理由、通報者情報
- LINK token、token hash、内部Storage path、secret
- 原価、moving average、仕入先、在庫、ポイント残高、AuditLog内部データ

RecipeVersionの材料展開は公開対象Listingからのみ行い、他人のDRAFT・ARCHIVED・SUSPENDED・不整合Listingを経由して取得できないことをテストする。

## 10. Transaction・Lock・Audit・Idempotency

以下の処理は明確なtransaction境界を持つ。

### Listing作成・更新

1. Policy確認
2. Recipe / RecipeVersion / owner整合性確認
3. Listingと必要な申請対象を作成または更新
4. AuditLog記録
5. commit

### 申請・審査・公開状態変更

1. Idempotency-Key検証
2. Listingと最新対象申請を`lockForUpdate()`
3. 現在status、申請状態、審査者、承認版を再確認
4. 状態変更または申請履歴作成
5. AuditLog記録
6. Idempotency完了記録
7. commit

AuditLogまたはIdempotency記録に失敗した場合、Listing・申請・審査状態もrollbackする。二重送信は同一結果を再利用し、異なるpayloadの同一Keyは拒否する。

## 11. DB・migration方針

- 既存migrationを改変せず、forward migrationを追加する。
- `recipe_market_listings.status`は採用状態を保存できる制約へ移行する。PostgreSQL / SQLite双方で既存テストと整合する方法を選ぶ。
- ListingとRecipeVersionの所有整合性はApplication Serviceだけでなく、可能なDB制約・一意性・検証で二重に守る。
- 申請履歴テーブル、必要なListingの審査承認版・公開理由・停止理由・LINK token hash等を追加する。
- token平文、個人情報、画像バイナリはDBへ保存しない。画像の本体・配信設計は029のStorage abstractionへ委譲する。
- 既存`recipe_acquisitions`のRecipe / RecipeVersion ID、重複防止、一意制約を変更しない。
- 既存取得済みデータを新しい公開状態のために削除・再作成しない。

Migrationは新規DBで通ること、既存025スキーマ・データからforward適用できること、SQLite互換テストが通ることを確認する。

## 12. テスト計画

### DB / migration

- 採用状態以外のListing statusを拒否する。
- 既存`DRAFT` / `PUBLISHED`の移行結果を確認する。
- ListingとRecipeVersionのRecipe不一致を拒否する。
- owner不一致、無効User、存在しない参照を拒否する。
- 申請履歴のListing内申請番号と重複制約を確認する。
- 同一Listing・同一RecipeVersionへの未処理申請重複を防止する。
- token hashの保存、平文非保存、再発行時の旧token無効化を確認する。

### State / Service

- DRAFT作成、編集、PRIVATE化、申請、差戻し、再申請、承認、LINK / PUBLIC公開、公開終了、停止、再審査、アーカイブを確認する。
- ARCHIVEDからの復活を拒否する。
- 承認前のLINK / PUBLIC化を拒否する。
- 審査者と申請者が同一の場合の単独承認を拒否する。
- 差戻し・却下・停止の理由必須を確認する。
- 無効化された作者・Recipeを新規公開・取得対象にしない。

### Authorization / privacy

- CUSTOMERはPUBLICと承認済みLINKだけ閲覧できる。
- CREATORは自分のDRAFTだけ作成・編集・申請できる。
- REVIEWERは審査できるが自分の投稿を承認できない。
- OWNER / ADMINの公開・停止・再公開・アーカイブ権限を確認する。
- 他人の非公開Listing、申請履歴、token、個人情報が404または非公開応答になる。
- Controllerを直接叩いてもPolicyを迂回できない。

### Transaction / Idempotency / Audit

- 同一申請・審査・公開・停止APIの再送で履歴・AuditLogが二重作成されない。
- 同一Keyのpayload違いを拒否する。
- AuditLog挿入失敗時に業務状態がrollbackする。
- 状態競合時に一方だけが成功し、不正な遷移や二重公開が残らない。

### Regression

- Ticket 025のポイント、Reward、レシピ取得、Sale、Sale取消、在庫、原価、監査、冪等性テストを維持する。
- 既存の`Ticket025PointTest`を修正する場合も、ポイント残高・取得前後不変・二重取得防止の意図を保持する。

## 13. 対象外

- 権利同意の正式な法務文言、著作権移転、作者報酬、売上分配、フォーク・派生・公式商品化
- 通報者情報、通報重複集約、異議申立ての詳細履歴、退会・削除要請の運用API（028）
- 画像アップロード、MIME・実体検査、ウイルス検査、EXIF除去、サムネイル、署名付き画像配信（029）
- 取得・注文・販売への作者名・タイトル・画像snapshot追加（030）
- ポイント付与、ポイント消費、Reward、取得価格の変更
- レシピランキング、いいね、お気に入り、コメント、タグ、検索高度化
- AI審査・自動承認・自動公開・自動停止
- 既存の在庫評価、移動平均原価、SaleItemCost、StockMovement、取消、監査、既存Idempotencyの仕様変更

## 14. 完了条件

- [x] `docs/decisions.md`にTicket 027の設計判断・未決事項・後続Ticketが記録されている。
- [x] 既存PUBLISHEDデータの移行方針が実装・テストされている。
- [x] Listing、Recipe、RecipeVersion、owner_user_idの整合性がService・Policy・DBの可能な範囲で守られている。
- [x] DRAFT / PRIVATE / LINK / PUBLIC / SUSPENDED / ARCHIVEDの状態と遷移が実装されている。
- [x] 申請履歴、申請対象RecipeVersion、審査者、審査日時、結果、理由が保存されている。
- [x] 承認前の公開、自己投稿の単独承認、ARCHIVED復活が拒否される。
- [x] CUSTOMER / CREATOR capabilityと既存業務roleの認可境界がPolicy / Gateで守られている。
- [x] PUBLIC queryが非公開・不整合・無効作者のListingを返さない。
- [x] LINK tokenが平文保存・ログ出力されず、再発行で旧tokenが無効化される。
- [x] 重要操作がAuditLogへtransaction内で記録される。
- [x] 申請・審査・公開・停止・再公開の冪等性とrollbackがテストされている。
- [x] Ticket 025のポイント・Reward・取得・既存販売・在庫・原価の回帰テストが成功する。
- [x] PostgreSQLでmigration・全テストが成功する。
- [x] SQLite互換テストが成功する。
- [x] Pintが成功する。
- [x] `npm run build`が成功する。
- [x] `git diff --check`が成功する。
- [x] `docs/implementation-log.md`に実装内容、migration、API、テスト、未解決事項が記録されている。

## 15. 実装完了時の報告項目

1. 変更ファイル
2. Migrationと既存データ移行方針
3. Listing / RecipeVersion整合性
4. 状態遷移・申請・審査実装
5. Policy / Gate / capability
6. LINK tokenの保存・再発行・ログ方針
7. AuditLog / Idempotency / transaction
8. API変更
9. UI変更
10. 追加・変更テスト
11. PostgreSQLテスト結果
12. SQLiteテスト結果
13. Pint結果
14. `npm run build`結果
15. `git diff --check`結果
16. `git status`
17. 未解決事項とTicket 028〜030への引継ぎ

明示的な指示がない限り、`git commit`、`git push`、`git reset --hard`、`git clean`、`migrate:fresh`、`docker compose down -v`は実行しない。
