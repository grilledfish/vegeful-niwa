# Ticket 029: レシピマーケット画像アップロード・検査・配信

Ticket 027で実装したListing・審査・公開状態、Ticket 028で実装した権利同意・プロフィール・通報・停止・異議申立てを前提に、レシピマーケットの画像登録、検査、非公開保存、変換、公開配信を実装する。

取得・注文・販売への作者・レシピ・画像snapshot連携はTicket 030で実装する。本Ticketで著作権移転、報酬・売上分配、フォーク、公式商品化、法務・食品表示の最終判断を確定してはならない。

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
- src/app/Http/Controllers/Api/RecipeMarketController.php
- src/app/Models/RecipeMarketListing.php
- src/app/Services/RecipeMarketService.php
- src/config/filesystems.php
- src/tests/Feature/Ticket027RecipeMarketPublicationTest.php

Ticket 025のポイント台帳、recipe_acquisitions、Sale、在庫、原価、監査、冪等性の正本を変更しない。Ticket 028の同意・通報・停止・異議申立ての履歴と、Ticket 027の公開query・Policy・LINK token秘匿を維持する。

## 2. 目的

以下を満たす画像基盤を作る。

1. CREATORがListingまたは公開プロフィールへ画像を登録できる。
2. 拡張子・MIME・実体・サイズ・画素数をサーバー側で検査する。
3. 画像をアプリケーションの公開rootへ直接置かず、Storage abstractionの非公開diskへ保存する。
4. EXIF等の不要なメタデータを除去し、正規化済み画像とサムネイルを生成する。
5. 公開状態・作者状態・画像状態を再確認し、署名付きまたは短期期限付きURLで配信する。
6. 停止・アーカイブ・削除時に既存の取得・取引・監査記録を壊さず、画像だけを誤配信しない。
7. 画像の受付、検査、変換、公開、停止、削除を監査可能にする。

## 3. 対象範囲と対象外

| 対象 | 本Ticketの責務 | 対象外 |
|---|---|---|
| Listing画像 | 登録、並び順、代表画像、検査、正規化、配信 | 取得・注文・販売snapshot |
| プロフィール画像 | icon識別子との連携、登録、検査、配信 | プロフィール文言・作者状態の再設計 |
| Storage | 非公開保存、キー管理、署名付き配信、削除 | 特定クラウド製品への固定、CDN契約 |
| 安全性 | MIME偽装、画像爆弾、過大画像、危険メタデータの拒否・除去 | 完全なウイルス対策製品の導入 |
| 公開 | PUBLIC / LINKとACTIVE作者だけへ配信 | 自動公開、自動審査、ランキング |

本Ticketでは画像バイナリをDBへ保存しない。DBには非秘密の画像識別子、Storageキー、検査状態、hash、寸法、サイズ、MIME等のメタデータだけを保存する。署名URL、secret、画像バイナリ、token平文はDB・AuditLog・通常ログへ保存しない。

## 4. 画像モデルと状態

既存のicon_identifierは公開用識別子として維持し、Storage内部pathをそのまま公開Resourceへ返さない。Listing画像用に、既存命名規則に合わせたrecipe_market_imagesまたは同等の専用テーブルを追加する。

最低限、以下を保持する。

| 項目 | 内容 |
|---|---|
| id | PK |
| recipe_market_listing_id | Listing画像の場合のFK。プロフィール画像ではnullable可 |
| user_id | 登録者または所有者 |
| image_role | LISTING / PROFILE |
| storage_key | 非公開disk上のランダムな内部キー |
| public_identifier | URLに使用可能な不透明識別子。内部pathを含めない |
| status | PENDING / PROCESSING / READY / REJECTED / REVOKED / DELETED |
| original_mime / mime | 受付時と正規化後のMIME |
| original_size / size | byte単位の整数 |
| width / height | 正規化後の画素数 |
| sha256 | 正規化後ファイルのhash |
| rejection_reason | 検査失敗理由。secretや全文資料を含めない |
| sort_order | Listing内の表示順 |
| is_primary | 代表画像か |
| uploaded_at, processed_at, revoked_at | 状態日時 |
| created_at, updated_at | timestamptz |

画像状態はListingのstatusへ追加しない。READY画像だけを公開Resourceへ含める。PENDING、PROCESSING、REJECTED、REVOKED、DELETEDは公開query・署名URL発行対象から除外する。

Listingごとの最大枚数は5枚、1ファイル最大10MB、長辺最大4096pxを初期値とする。JPEG、PNG、WebPを許可し、SVG、GIF、HEIC、PDF、実行形式、拡張子だけを偽装したファイルは受け付けない。

## 5. アップロードと検査フロー

### 5.1 受付

- Requestはmultipart/form-dataで画像を受け取る。
- 認証、Policy、Listing所有関係、作者状態、Listing状態をサーバー側で確認する。
- PUBLICまたはLINKへ直接画像を差し替えない。公開中の内容変更は新しい画像の検査と再審査対象とする。
- 元ファイルは推測困難なランダムキーで非公開diskへ保存する。
- クライアントのファイル名、拡張子、MIME、画像寸法を正本として扱わない。

### 5.2 実体検査

- Content-Type、拡張子、magic bytes、画像デコーダによる実体を相互確認する。
- getimagesize等だけで合格とせず、採用する画像ライブラリのデコード処理を通す。
- 壊れた画像、MIME偽装、巨大な展開サイズ、異常な画素数、過度な縦横比は拒否する。
- 画像処理前にメモリ・処理時間の上限を設け、画像爆弾でWorkerやPHP-FPMを枯渇させない。
- ウイルス検査を導入できる抽象化境界を設ける。外部スキャナが未導入の場合でも、未検査画像をREADYにしない。

### 5.3 正規化

- EXIF、GPS、撮影機器情報、コメント、ICC等の不要なメタデータを除去する。
- 画像の向きを正規化してからリサイズする。
- 出力形式はJPEGまたはWebPのいずれかに統一し、透過を含むPNGは透過を保持できる形式を採用する。
- オリジナルを公開配信せず、正規化済みの表示画像と小さいサムネイルを生成する。
- 正規化後のhash、MIME、サイズ、幅、高さを保存する。
- 正規化・サムネイル生成に失敗した場合はREJECTEDまたは安全な失敗状態へ戻し、公開URLを発行しない。

## 6. Storageと配信

### 6.1 Storage abstraction

LaravelのFilesystem diskをControllerへ散在させず、画像用のStorage serviceまたはinterfaceへ集約する。ローカルdiskでテストでき、将来S3等へ差し替え可能にする。

- market-private等の非公開diskを用いる。
- public disk、public/storage、Webサーバーの公開rootへ直接保存しない。
- storage keyへlogin ID、メールアドレス、原ファイル名、Recipe名、token、個人情報を含めない。
- DB保存前にファイルが実際に存在することを確認する。
- DBとStorageの不一致に備え、失敗時の後処理またはcleanup対象を記録する。

### 6.2 署名付き配信

- READYかつ、ListingがPUBLICまたはLINKで、作者がACTIVEである場合だけ発行する。
- SUSPENDED、ARCHIVED、PRIVATE、DRAFT、審査中、作者無効化では404または同等の非公開応答とする。
- URLは短い有効期限とし、画像ID・variant・期限等を署名対象に含める。
- URL自体をDB、AuditLog、通常ログ、エラー本文へ保存・出力しない。
- URL発行APIと実ファイル配信の両方で公開条件を再確認する。
-配信時にContent-Disposition、Content-Type、X-Content-Type-Options: nosniff等を安全に設定する。

## 7. Listing・プロフィールとの連携

- Listing画像はListingの所有者だけが登録・並び替え・代表画像変更できる。ADMIN / OWNERは運用上の代行権限を持つ。
- REVIEWERは検査結果・審査情報を参照できるが、作者の画像を勝手に差し替えない。
- 画像の追加・削除・代表変更はAuditLogへ記録する。
- 公開申請時は対象RecipeVersion、同意version、画像の検査状態とhashを固定して確認する。
- 申請後に画像を追加・削除・差し替えた場合は、既存審査の承認版と一致しないため再申請を要求する。
- 公開プロフィールのicon識別子はREADY画像の不透明なpublic_identifierだけを参照する。
- 公開ResourceへStorage内部key、原ファイル名、EXIF、撮影位置、画像の内部IDを返さない。
- Ticket 030で取得・注文・販売へ画像snapshotを追加するまで、recipe_acquisitions、Sale、SaleItemCostは変更しない。

## 8. API / Policy境界

既存ルートとの互換性を優先し、必要に応じて以下のAPIを提供する。ControllerはRequest、認可、Service呼出し、Resource返却に限定する。

| HTTP | Endpoint例 | 用途 | 冪等性 |
|---|---|---|---|
| POST | /api/recipe-market/{listing}/images | Listing画像登録 | 必須 |
| GET | /api/recipe-market/{listing}/images | 本人・運営向け画像一覧 | 不要 |
| PUT | /api/recipe-market/{listing}/images/{image} | 並び順・代表画像変更 | 必須 |
| DELETE | /api/recipe-market/{listing}/images/{image} | 論理無効化・公開停止 | 必須 |
| GET | /api/recipe-market/images/{image}/url | 短期署名URL発行 | 不要 |
| POST | /api/me/market-profile/image | プロフィール画像登録 | 必須 |

画像IDが存在しても、所有関係・Listing状態・作者状態・画像状態を満たさない場合は404または既存方針に沿った非公開応答とする。他人のPENDING画像、内部Storage key、拒否理由の過剰な詳細を漏らさない。

Policyは少なくともviewImage、uploadImage、updateImage、deleteImage、issueImageUrlを扱う。アップロード・変更・削除は作者本人またはADMIN / OWNERに限定する。画像URL発行は公開条件をServiceでも再確認する。

## 9. Transaction・Audit・Idempotency

画像登録・状態変更は以下の順序を基本とする。

1. Policy / Gateで認可する。
2. Idempotency-Keyを検証する。
3. Listing、Profile、Imageを必要な順序でlockForUpdateする。
4. 作者状態、Listing状態、審査対象版、画像枚数、代表画像数を再確認する。
5. Storageへの一時保存・検査・正規化結果を検証する。
6. ImageメタデータとListing/Profileの参照を更新する。
7. AuditLogを同一transactionへ記録する。
8. Idempotency完了記録を保存してcommitする。
9. commit後に不要な一時ファイルをcleanupする。

AuditLogまたはIdempotency記録が失敗した場合、DB上の画像状態と業務状態はrollbackする。Storageに残った一時ファイルは公開不可状態としてcleanup対象にし、失敗内容へ秘密情報を含めない。

同一Key・同一payloadの再送は同一結果を返し、異なるpayloadの同一Keyは409とする。画像バイナリそのものをrequest hash、AuditLog、Idempotency responseへ保存しない。

画像削除はまずREVOKEDまたはDELETEDへ遷移して公開を停止する。Storageの物理削除は参照のないことを確認できる後処理へ分離し、取得・取引・監査記録を削除しない。

## 10. Security / privacy

- 画像をv-htmlや未検証のURLとしてVueへ挿入しない。
- 署名URL、Storage key、原ファイル名、EXIF、GPS、顔認識情報、個人情報をログへ出力しない。
- エラーレスポンスへ絶対パス、SQL、stack trace、secretを出さない。
- Content-Typeをサーバー側で固定し、ブラウザがHTMLやScriptとして解釈しないようにする。
- ダウンロード名へ未検証のユーザー入力を使用しない。
- 画像の公開可否はFrontendだけで判定せず、毎回サーバー側で確認する。
- 同一画像hashを理由に自動で権利侵害判定・削除・公開拒否を確定しない。

## 11. テスト計画

専用Feature Testを追加し、少なくとも以下を検証する。

### Upload / validation

- JPEG、PNG、WebPの正常登録
- 未認証、権限外、他人のListingへの登録拒否
- 拡張子とMIMEの不一致、magic bytes偽装、壊れた画像の拒否
- 10MB超過、長辺4096px超過、過大画素数、異常な縦横比の拒否
- SVG、GIF、HEIC、PDF、実行形式の拒否
- 5枚超過、代表画像の重複、並び順の不正を拒否

### Processing / metadata

- EXIF・GPS・コメント等が正規化後に残らない
- 画像回転情報が画素へ反映される
- 正規化画像とサムネイルが非公開diskへ保存される
- 正規化後のMIME、サイズ、幅、高さ、hashが保存される
- 検査・変換失敗時にREADYへならず、公開URLも発行されない

### Publication / privacy

- PENDING / REJECTED / REVOKED / DELETEDは公開Resourceから除外される
- DRAFT / PRIVATE / SUSPENDED / ARCHIVED、無効作者から署名URLを発行できない
- PUBLIC / LINKかつREADY画像だけが署名URLを取得できる
- 発行済みURLのTTL、Content-Type、nosniff、token・内部key非漏洩を確認する
- 公開ResourceへStorage内部path、原ファイル名、EXIF、内部User IDが漏れない

### State / audit / idempotency

- 公開済みListingの画像変更が再審査対象になる
- Listing停止、作者無効化、アーカイブ後に画像配信が停止する
- 同一Key再送で画像・監査・Storage成果物が重複しない
- 同一Keyのpayload違いが409になる
- AuditLog失敗時にDB状態がrollbackする
- 画像削除でRecipe、RecipeVersion、recipe_acquisitions、Sale、SaleItemCost、StockMovement、AuditLogを削除・書換えない

### Regression / quality

- Ticket 025・027・028のポイント、取得、公開、LINK token、同意、通報、停止、異議申立てを回帰する。
- PostgreSQL / SQLiteのmigration、専用テスト、全テストを実行する。
- Pint、npm run build、git diff --checkを実行する。
- 画像バイナリ、secret、token、個人情報がログ・AuditLog・エラー応答へ出ないことを確認する。

## 12. DB・migration方針

- 既存migrationを変更せず、forward migrationを追加する。
- PostgreSQL / SQLite双方でmigrationが通る構造にする。
- 画像本体・署名URL・secretをDBへ保存しない。
- FK、Listing内の並び順、代表画像、status、hash検索用indexを必要最小限追加する。
- recipe_market_listingsの公開状態、Ticket 028の同意・通報・異議申立て状態を勝手に再設計しない。
- Storage削除の非同期化は可能な抽象化に留め、QueueやRedisを必須依存として追加しない。
- 画像処理ライブラリを新規導入する場合は、PHP 8.4・Docker build・SQLite / PostgreSQLテスト環境で再現可能にする。

## 13. 対象外と後続Ticketへの引継ぎ

- 取得・注文・販売への作者名、タイトル、説明、画像snapshot列追加はTicket 030。
- 著作権移転、利用許諾の期間・地域・退会後の範囲、報酬、売上分配、現金換金は承認後の別Ticket。
- フォーク、派生レシピ、公式商品化、ランキング、自動公開、自動停止は対象外。
- 外部ウイルススキャナ、CDN、クラウドStorageの本番契約、画像モデレーションAIは別途決定する。
- 画像アクセスの保存期間、CDNキャッシュ無効化、削除後のバックアップ残存期間は運用責任者の確認事項とする。

## 14. 受入条件

- [ ] 画像を非公開Storageへ保存し、DBには安全なメタデータだけを保存する。
- [ ] MIME・実体・サイズ・画素数・許可形式をサーバー側で検査する。
- [ ] EXIF等の不要なメタデータを除去し、正規化画像とサムネイルを生成する。
- [ ] READYかつ公開条件を満たす画像だけへ短期署名URLを発行する。
- [ ] 停止・アーカイブ・作者無効化後の画像配信が停止する。
- [ ] 公開Resource・ログ・AuditLog・エラーへsecret、token、内部Storage key、不要な個人情報が漏れない。
- [ ] 画像変更が必要な場合に再審査条件を壊さない。
- [ ] transaction、行ロック、Idempotency-Key、AuditLogで重要操作を保護する。
- [ ] PostgreSQL / SQLiteのmigration、専用テスト、全テスト、Pint、npm build、git diff checkが成功する。
- [ ] Ticket 030のsnapshot、既存ポイント、取得、販売、在庫、原価の正本を変更していない。

以上により、Ticket 029は「安全に検査・正規化された画像を非公開Storageから条件付きで配信する基盤」を成果物とし、取引への画像snapshotはTicket 030へ引き継ぐ。
