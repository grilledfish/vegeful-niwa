# Ticket 028: 権利同意・通報・停止・異議申立て

Ticket 027で実装したレシピマーケット掲載・審査・公開Policyを前提に、投稿者の権利同意、公開プロフィール、作者無効化、通報、停止、異議申立ての履歴と運用APIを実装する。

画像アップロード・実体検査・EXIF除去・署名付き配信はTicket 029、取得・注文・販売への作者・レシピ・画像snapshot連携はTicket 030で実装する。本Ticketで未承認の著作権移転、報酬・売上分配、フォーク、公式商品化、法務・食品表示の最終判断を確定してはならない。

## 1. 前提資料と既存実装

実装開始前に以下を読むこと。

- `AGENTS.md`
- `CODEX_INSTRUCTIONS.md`
- `docs/decisions.md`
- `docs/implementation-log.md`
- `docs/ticket-025.md`
- `docs/ticket-026.md`
- `docs/ticket-027.md`
- `src/app/Http/Controllers/Api/RecipeMarketController.php`
- `src/app/Models/RecipeMarketListing.php`
- `src/app/Models/RecipeMarketReview.php`
- `src/app/Policies/RecipeMarketListingPolicy.php`
- `src/app/Services/RecipeMarketService.php`
- `src/tests/Feature/Ticket027RecipeMarketPublicationTest.php`

Ticket 025のポイント台帳、`recipe_acquisitions`、Sale、在庫、原価、監査、冪等性の正本を変更しない。Ticket 027で採用したListing状態、申請・審査履歴、公開query、Policy / Gate、LINK tokenの秘匿を維持する。

## 2. 目的

以下を満たす権利・安全・運用基盤を作る。

1. Listingの申請時に、投稿内容・画像・店舗利用・宣伝利用に関する同意をサーバー側で記録できる。
2. 公開プロフィールを最小限の項目で管理し、login IDや連絡先を公開しない。
3. 作者の無効化・退会・凍結時に新規公開・取得を止め、既存取得・確定取引・監査の参照を壊さない。
4. CUSTOMERが対象Listingを通報でき、通報の重複・状態・対応履歴を追跡できる。
5. 通報や権利侵害申立てを根拠に、運営がSUSPENDEDへ停止し、再審査・再公開・アーカイブを履歴として残せる。
6. 作者が停止に対して異議申立てを提出でき、別の審査者または運営責任者が判断できる。
7. 重要な状態変更をAuditLog、transaction、Idempotency-Key、行ロックで保護する。

## 3. Ticket 027から引き継ぐ状態と責務

Listingの状態は`DRAFT`、`PRIVATE`、`LINK`、`PUBLIC`、`SUSPENDED`、`ARCHIVED`を維持する。通報、同意、異議申立ての状態をListingのstatusへ追加しない。申請、通報、停止、異議申立ての履歴テーブルで表現する。

| 対象 | Ticket 028の責務 | 対象外 |
|---|---|---|
| Listing | 同意条件、作者状態、通報・停止・異議申立てによる状態変更 | 公開状態の基本遷移の再設計 |
| RecipeVersion | 同意対象版の固定、権利確認の版単位記録 | 材料・分量・タイトルの直接編集、snapshot連携 |
| User / profile | 公開表示名、紹介文、アイコン識別子、作者状態 | CUSTOMER / CREATORの正式role化、画像本体処理 |
| 通報 | 受付、重複集約、調査、対応結果、証跡 | 自動審査・自動停止 |
| 停止 | 理由、根拠、実施者、再審査・再公開 | Ticket 029の画像停止配信処理 |
| 異議申立て | 受付、追加資料、審査、結果、理由 | 法的な最終判断、損害賠償・報酬処理 |

SUSPENDEDまたはARCHIVEDのListingは新規取得・新規注文の対象にしない。既存の取得記録、確定注文・販売、AuditLogを物理削除・書換えしない。Ticket 030でsnapshot列を追加するまで、既存`recipe_acquisitions`の不足項目を本Ticketで勝手に補完しない。

## 4. 権利同意と公開条件

### 4.1 同意項目

公開申請時に、対象RecipeVersionとListingの版に紐付けて、少なくとも以下を記録する。

- 投稿者がレシピ本文、材料構成、説明、画像を利用・投稿する権利を持つこと。
- 第三者の著作権、商標権、肖像権、営業秘密、その他の権利を侵害しないこと。
- 店舗画面での表示、注文受付、販売、サービス内宣伝に必要な非独占的利用を許諾すること。
- レシピ名、説明、公開プロフィール、画像識別子をサービス内で表示すること。
- アレルゲン、材料、分量、単位を正確に申告すること。
- 医療・疾病の治療または予防を保証する表現、誤認を招く健康効果表現を使用しないこと。
- 権利侵害申立て、食品安全上の懸念、規約違反時に調査・一時停止を受けること。

同意は「同意したか」だけでなく、同意文言のversion、同意者、対象Listing、対象RecipeVersion、日時、同意撤回または変更の履歴を監査可能にする。token、パスワード、不要な個人情報は保存しない。

著作権の移転、利用許諾の期間・地域・退会後の範囲、作者への報酬・売上分配、フォーク・派生・公式商品化の権利は、法務・会計・業務責任者の承認まで確定仕様にしない。実装では規約versionまたは同意versionを参照できる構造を用意し、未承認の法的効果をコードで断定しない。

### 4.2 同意不足時の扱い

- 必須同意がないListingは申請できない。
- 同意後に対象RecipeVersion、タイトル、説明、材料、画像識別子など公開内容を変更した場合は、再申請を要求する。
- 同意撤回または作者無効化の後は、新規公開・新規取得・新規注文への利用を停止する。
- 既に確定した取得・注文・販売・監査を物理削除せず、表示可否は保存済みsnapshotと運用方針に従う。

## 5. 公開プロフィールと作者状態

### 5.1 公開プロフィール

公開Resourceで扱う最小項目は以下とする。

- 表示名または作者名
- 紹介文
- アイコン画像識別子（画像本体と配信はTicket 029）
- 公開Listing数

以下は公開しない。

- login ID、メールアドレス、電話番号、住所
- パスワード、token、内部User ID、Storage内部path
- 通報者・異議申立人の連絡先
- 原価、在庫、ポイント残高、監査内部データ

公開プロフィールの変更は公開ListingのRecipeVersionや確定取引snapshotを書き換えない。表示名・紹介文の変更は、公開プロフィールの現在値と過去snapshotを用途ごとに分離する。

### 5.2 作者状態

既存Userの業務roleへ新しいCUSTOMER / CREATOR roleを追加せず、既存Userを基底とするcapability / profileと、マーケット利用可否の状態で表現する。認可の正本はPolicy / Gateとする。

| 作者状態 | 新規Listing | 新規申請 | 新規公開・取得 | 既存記録 |
|---|---:|---:|---:|---:|
| ACTIVE | 可 | 可 | 条件付き可 | 保持 |
| SUSPENDED / DISABLED | 不可 | 不可 | 不可 | 監査・snapshotを保持 |
| DELETED / WITHDRAWN | 不可 | 不可 | 不可 | 既存取引の参照を壊さない |

Userを物理削除しない既存方針を維持する。作者無効化時のListingは、理由・実施者・日時を記録したうえで、原則SUSPENDEDまたはARCHIVEDへ遷移させる。既存の取得・確定取引に必要な表示snapshotはTicket 030の責務とし、本Ticketの状態変更だけでデータを破壊しない。

## 6. 通報

### 6.1 受付項目

通報には少なくとも以下を保存する。

- 対象Listing
- 通報者User（匿名受付を導入する場合は個人情報・rate limit方針を先に決定する）
- 通報理由の分類
- 具体的な問題箇所・説明
- 申告された権利者または連絡先（任意。不要な個人情報は保存しない）
- 受付日時、初期状態、対応期限または優先度
- 調査担当者、調査結果、処置、処置日時

理由分類は、権利侵害、食品安全・禁止材料、アレルゲン・表示、健康・医療表現、嫌がらせ・不適切内容、なりすまし、その他を最低限とする。通報者の氏名・連絡先を作者へ公開しない。

### 6.2 重複と状態

通報状態は少なくとも`OPEN`、`UNDER_REVIEW`、`ACTION_REQUIRED`、`RESOLVED`、`REJECTED`、`DUPLICATE`を扱う。未処理の同一通報者・同一Listing・同一理由分類は重複登録を拒否または既存通報へ集約する。別通報者からの申告は独立した証跡として保持する。

通報受付だけでは自動停止しない。緊急性、食品安全、明確な権利侵害など運用上の根拠がある場合に限り、許可された運営者がSUSPENDEDへ遷移させる。停止理由・根拠・実施者・日時・関連通報IDを同一transaction内に記録する。

## 7. 停止・再審査・異議申立て

### 7.1 停止

`PUBLIC`または`LINK`のListingを停止する場合、`ADMIN` / `OWNER` / `REVIEWER`の許可範囲をPolicyで強制する。`REVIEWER`は停止提案または審査結果登録を担当し、実際の公開停止権限を運営責任者に限定する場合は既存Ticket 027の権限境界と矛盾しないよう明示する。

停止時は以下を必須とする。

- 停止理由分類
- 具体的な理由
- 根拠となる通報・申立て・審査ID
- 実施者、実施日時
- 作者への通知状態
- 再審査または異議申立ての期限（運用で採用する場合）

停止後は公開一覧、公開詳細、LINK閲覧、新規取得のqueryから除外する。停止前のtokenを再利用可能にしない。再公開は問題解消、必要な再審査、承認済みRecipeVersion、同意の再確認を満たす場合だけ許可する。

### 7.2 異議申立て

作者は、1回の停止または重大な却下につき原則1件の異議申立てを提出できる。申立てには以下を含める。

- 対象Listing、対象停止または審査ID
- 申立人
- 主張、修正内容、追加資料の参照
- 提出日時、状態、判断者、判断日時、判断理由

申立て状態は少なくとも`SUBMITTED`、`UNDER_REVIEW`、`ACCEPTED`、`PARTIALLY_ACCEPTED`、`REJECTED`、`WITHDRAWN`を扱う。停止された作者本人が単独で自分の申立てを承認できない。可能な範囲で元の審査者と別のREVIEWERまたはADMIN / OWNERが判断する。

異議申立ての受理・却下だけで自動的に公開へ戻さない。`ACCEPTED`後も、運営が同意・安全・権利・公開条件を再確認し、Ticket 027の状態遷移を通じて再公開する。

## 8. Policy / API境界

ControllerはRequest、認可、Service呼出し、Resource返却に限定する。状態・権利・通報者情報の判定をVueやControllerの個別ifへ散在させない。

Policyは少なくとも以下を扱う。

| 操作 | CUSTOMER | CREATOR本人 | REVIEWER | OWNER / ADMIN |
|---|---:|---:|---:|---:|
| 公開プロフィール閲覧 | 可 | 可 | 可 | 可 |
| 自分の同意確認・更新 | 不可 | 可 | 不可 | 代行可 |
| 公開Listing通報 | 可 | 可 | 可 | 可 |
| 自分の通報・異議申立て閲覧 | 可（自分のみ） | 可（自分のみ） | 担当範囲 | 運営上必要な範囲 |
| 通報の調査・対応 | 不可 | 不可 | 可 | 可 |
| Listing停止 | 不可 | 不可 | Ticket 027の許可範囲 | 可 |
| 停止への異議申立て | 不可 | 可（本人のみ） | 不可 | 代行可 |
| 異議申立ての判断 | 不可 | 不可 | 可（自己案件除く） | 可（自己案件単独承認除く） |
| 再公開 | 不可 | 不可 | 再審査 | 可 |

API endpointは既存ルートとの互換性を優先して最終調整する。最低限、以下の責務を提供する。

| HTTP | Endpoint例 | 用途 | 冪等性 |
|---|---|---|---|
| `POST` | `/api/recipe-market/{listing}/consents` | 権利・利用同意の記録 | 必須 |
| `GET` | `/api/recipe-market/{listing}/consents` | 本人・運営の同意確認 | 不要 |
| `PUT` | `/api/me/market-profile` | 公開プロフィール更新 | 必要に応じて |
| `POST` | `/api/recipe-market/{listing}/reports` | 通報受付 | 必須 |
| `GET` | `/api/recipe-market/reports` | REVIEWER / OWNER / ADMINの調査一覧 | 不要 |
| `POST` | `/api/recipe-market/reports/{report}/resolve` | 通報処置・解決 | 必須 |
| `POST` | `/api/recipe-market/{listing}/suspend` | Listing停止 | 必須 |
| `POST` | `/api/recipe-market/{listing}/appeals` | 作者の異議申立て | 必須 |
| `POST` | `/api/recipe-market/appeals/{appeal}/review` | 異議申立て判断 | 必須 |
| `POST` | `/api/recipe-market/{listing}/reopen` | 再審査・再公開準備 | 必須 |

公開一覧・詳細Resourceへ、通報者情報、同意履歴、停止理由の内部情報、異議申立て資料、token、内部User IDを含めない。本人・運営向けResourceは公開Resourceと分離する。

## 9. Transaction・Audit・Idempotency・通知

### 9.1 共通処理

同意記録、通報受付、通報処置、停止、異議申立て、異議判断、再公開準備は、以下の順序を基本とする。

1. Policy / Gateで認可する。
2. Idempotency-Keyを検証する。
3. 対象Listing、通報、異議申立てを`lockForUpdate()`する。
4. 現在状態、対象版、作者状態、権限を再確認する。
5. 業務状態と履歴を更新する。
6. AuditLogを同一transaction内で記録する。
7. Idempotency完了記録と結果を保存してcommitする。

AuditLogまたはIdempotency記録に失敗した場合は、業務状態もrollbackする。重複送信は同一結果を再利用し、同一Keyで異なるpayloadを拒否する。通知を非同期化する場合も、通知失敗で業務履歴が不整合にならないよう、通知状態を別途記録する。

### 9.2 AuditLog

少なくとも以下をAuditLogへ記録する。

- 同意の記録・撤回・version変更
- 公開プロフィールまたは作者状態の重要変更
- 通報受付・担当変更・処置・解決
- 停止・再審査・再公開・アーカイブ
- 異議申立て受付・判断・撤回

通報者の不要な連絡先、権利申立て資料の全文、画像バイナリ、token平文、パスワード、Authorization、CookieをAuditLogへ保存しない。必要な証拠は専用の非公開参照先または要約・hashで管理し、アクセス権を分離する。

## 10. DB・migration方針

既存migrationを改変せず、forward migrationを追加する。PostgreSQL / SQLite双方でmigrationと既存データを扱えることを確認する。

必要に応じて以下のテーブルまたは同等の構造を追加する。

- `recipe_market_consents`: Listing・RecipeVersion・同意者・同意version・項目・日時・撤回履歴
- `recipe_market_profiles`: Userとの1対1公開プロフィール、表示名、紹介文、icon識別子、状態
- `recipe_market_reports`: Listing・通報者・分類・説明・状態・担当・処置履歴
- `recipe_market_appeals`: 停止または審査結果・申立人・主張・判断・理由・日時
- 必要に応じた作者状態履歴、通報処置履歴、通知状態履歴

実際のテーブル名・列は既存命名規則とTicket 027のmigrationを確認して確定する。履歴は上書きせず、状態遷移を追跡できる形にする。通報者・対象・未処理状態の重複をDB一意制約で補強し、Race condition時は既存のtransaction・例外処理方針に従う。

画像ファイル、個人情報の過剰な複製、権利申立て資料の全文、secretはDBへ保存しない。作者無効化でRecipe、RecipeVersion、Listing、recipe_acquisitions、Sale、StockMovement、SaleItemCostを物理削除しない。

## 11. テスト計画

専用Feature Testを追加し、少なくとも以下を検証する。

### 権利同意・プロフィール

- 必須同意不足の申請拒否
- 同意version、対象RecipeVersion、同意者、日時の保存
- 同意変更・撤回で再申請が必要になること
- 公開Resourceにlogin ID、メール、内部User ID、同意履歴が漏れないこと
- 公開プロフィール更新が既存RecipeVersion、取得記録、SaleItemCost、監査snapshotを変更しないこと

### 作者状態

- 無効化された作者の新規Listing、申請、公開、取得を拒否
- 作者無効化で既存Listingを公開queryから除外
- 既存取得・確定取引・監査が削除されないこと
- 作者状態変更のPolicy、AuditLog、Idempotencyを確認

### 通報・停止

- CUSTOMER / CREATORが公開Listingを通報できること
- 非公開Listingや存在しないListingの情報を漏らさないこと
- 同一通報者・同一対象・未処理状態の重複集約
- 権限のないUserによる調査・停止・処置を拒否
- 停止理由・根拠・実施者を保存し、SUSPENDED後に公開・LINK・取得queryから除外
- 停止処理の同一payload再送と異なるpayloadの同一Keyを検証

### 異議申立て・再公開

- 停止された作者本人だけが対象Listingの異議申立てを提出できること
- 同一停止に対する重複申立てを拒否または既存へ集約
- 本人または元審査者による単独判断を拒否
- 判断理由・判断者・日時を保存
- 異議申立て承認だけでは自動公開されず、Ticket 027の再審査・公開条件を通ること
- 異議申立てのtransaction rollback、AuditLog、Idempotencyを検証

### 回帰・品質

- Ticket 025・027のポイント、取得、公開、LINK token、既存AuditLog / Idempotencyを回帰する。
- PostgreSQL / SQLiteの両方で専用テストと全テストを実行する。
- APIの401 / 403 / 404 / 409 / 422を既存方針に合わせる。
- 公開Resource、ログ、AuditLog、エラー応答へ秘密情報・不要な個人情報が出ないことを確認する。

## 12. 対象外

- 画像アップロード、MIME・実体検査、ウイルス検査、EXIF除去、サムネイル、署名付き配信（029）。
- 取得・注文・販売への作者名・タイトル・説明・画像snapshot列追加（030）。
- フォーク、派生レシピ、公式商品化、報酬、売上分配、現金換金、外部送金。
- AI自動審査、自動ランキング、自動公開、自動停止。
- ポイント付与・利用・取消、Reward、Sale、在庫、移動平均原価、粗利、SaleItemCost、StockMovement、既存取消処理の仕様変更。
- 法務・会計・税務・食品表示の最終承認を代替すること。

## 13. 受入条件

- [ ] 権利同意が対象Listing・RecipeVersion・同意version・同意者・日時に紐付いて保存される。
- [ ] 同意不足、同意変更、同意撤回時の申請・公開条件がサーバー側で強制される。
- [ ] 公開プロフィールの最小項目と非公開情報の境界がPolicy / Resourceで強制される。
- [ ] 作者無効化後の新規公開・取得停止と、既存取得・確定取引・監査の保持が検証される。
- [ ] 通報の分類、重複集約、担当・調査・処置・解決履歴が保存される。
- [ ] 停止に理由・根拠・実施者が必須で、SUSPENDEDが公開query・LINK閲覧・新規取得から除外される。
- [ ] 異議申立ての提出、審査、判断、理由、再公開条件が履歴として保存される。
- [ ] 投稿者本人による自己審査・自己承認がPolicy / Serviceで拒否される。
- [ ] 重要操作がtransaction、行ロック、Idempotency-Key、AuditLogで保護される。
- [ ] 通報者情報、token、secret、内部User ID、不要な個人情報が公開Resource・ログ・AuditLogへ漏れない。
- [ ] PostgreSQL / SQLiteのmigration、専用テスト、全テスト、Pint、npm build、git diff --checkが成功する。
- [ ] Ticket 029・030の対象を先取りせず、既存ポイント・取得・販売・在庫・原価の正本を変更していない。

以上により、Ticket 028は「権利・安全・異議対応の運用履歴と公開停止基盤」を成果物とし、画像処理と取得・注文・販売snapshotは後続Ticketへ引き継ぐ。
