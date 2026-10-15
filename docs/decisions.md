# 設計判断記録

## ADR-040: FlutterデモMVPのRepository切替

- 状態: 暫定採用
- 決定日: 2026-10-11
- 論点: モバイル認証・マーケットAPIの正式契約が未完成だが、指示書の画面遷移と受入フローを端末で確認できる必要がある。
- 仮決定: `USE_DEMO` dart-defineを設け、未指定時はメモリ上のデモRepositoryを使用する。実API検証・本番ビルドでは `USE_DEMO=false` とHTTPSの `API_BASE_URL` を必須指定する。
- 判断理由: 未確定のAPI応答を実装済み契約として固定せず、Flutter UIと既存のDio・secure storage基盤を並行して検証するため。
- 影響範囲: 認証、マーケット、取得、出品、申告、プロフィール、ポイント、端末管理。
- 今後の確認: OpenAPI承認後に各デモRepositoryをAPI Adapterへ置換し、本番ビルドでデモモードを禁止する。

## ADR-039: Flutterレシピマーケット初期構成

- 状態: 暫定採用
- 決定日: 2026-10-04
- 論点: Flutter実装資料の未決事項が承認前であり、アプリ名、最低OS、API URL、ゲスト閲覧、ポイント景品交換の採否が確定していない。
- 仮決定: アプリはリポジトリ直下の`mobile/`へ配置し、初期版はログイン必須、日本語、ライトモード、景品交換なしとする。API URLは`API_BASE_URL`のdart-defineで環境別に注入し、release buildではHTTPSを必須とする。Bundle ID、最低OS、公開ドメインはプラットフォーム生成時に正式値を設定する。
- 判断理由: 個人情報や外部連携条件を独断で確定せず、API契約と画面実装を先行できる境界を作るため。
- 代替案: ゲスト閲覧を先行する、景品交換を含める、Flutterを別リポジトリに分離する。
- 影響範囲: Flutter Router、認証導線、ビルド設定、CI、ストア公開設定。
- 今後の確認: `Flutter_レシピマーケットアプリ/08_未決事項・承認チェックリスト.md`の承認後に暫定値を更新する。

上位設計を補完する承認済みの設計判断を記録する。未決事項は各項目の「今後の確認」に記載する。

## ADR-026: mainブランチの保護と必須CI

- 状態: 採用
- 決定日: 2026-09-09
- 決定: GitHubの`main`は直接pushを許可せず、Pull Request経由のみとする。マージには1件以上の承認、承認後の新規コミットで古い承認を無効化、会話の解決、必須CI（`PHPUnit`、`Pint`、`Frontend build`）の成功を要求する。管理者にも適用し、force pushとブランチ削除は禁止する。
- 理由: 本番系ブランチへの未検証変更を防ぎ、PHPUnitを含む最低限の品質ゲートを全変更へ強制するため。
- 影響範囲: GitHub branch protection、`.github/workflows/ci.yml`、Pull Request運用。
- 今後の確認: CODEOWNERSによる担当者レビュー、Dependabot、デプロイ環境に応じた追加のsecret scanを必要に応じて導入する。

## ADR-001: 利用者テーブルの初期構築

- 状態: 採用
- 決定日: 2026-09-03
- 決定: 本番データが存在しない新規開発段階のため、Laravel標準の既存 `users` migrationを上位設計準拠へ修正する。必要に応じて `migrate:fresh` を使用できる。
- 理由: 追加migrationによる過渡的な列構成を避け、初期スキーマを上位設計と一致させるため。
- 影響範囲: users migration、User model、Factory、Seeder、認証、テスト。実装はTicket 002で行う。
- 今後の確認: 共有・本番相当環境にデータが作成された後は、既存migrationの変更および無断の `migrate:fresh` を禁止し、追加migrationで移行する。

## ADR-002: 認証と権限分離

- 状態: 採用
- 決定日: 2026-09-03
- 決定: Laravel Session + Sanctumを採用する。管理ユーザーと顧客は当面同一の `users` テーブルで管理し、`roles` / `user_roles` で権限を分離する。ロールは `ADMIN`、`OWNER`、`BUYER`、`INPUT`、`REVIEWER`、`USER` とする。
- 理由: 同一オリジンSPAとLaravelの標準的なセッション認証を利用しつつ、管理領域と顧客領域の認可をロールで明確に分離するため。
- 影響範囲: Sanctum設定、セッション・CSRF、ログインAPI、Policy/Gate、ロールSeeder、管理画面と顧客画面のアクセス制御。実装はTicket 002以降で行う。
- 今後の確認: セッション有効期間、アカウントロック条件、管理者への追加認証、顧客本人確認方法。

## ADR-003: MVP第1段階の決済境界

- 状態: 採用
- 決定日: 2026-09-03
- 決定: MVP第1段階では `PaymentGateway` interfaceと `MockPaymentGateway` までを実装し、実決済事業者との接続は別チケットとする。カード番号、CVVその他のカード機微情報はDB、アプリケーションログ、監査ログへ保存しない。
- 理由: 決済ドメインの境界とテスト可能性を先に確立し、未決定の事業者仕様を業務ロジックへ混入させないため。
- 影響範囲: 決済サービス、依存性注入、注文・決済状態、Mockを用いたFeature Test。実事業者SDK、Hosted Payment Page、Webhook署名検証は別チケットとする。
- 今後の確認: 決済事業者、与信・売上確定時点、本人認証、取消・返金条件、Webhook仕様。

## ADR-004: 日時と業務日

- 状態: 採用
- 決定日: 2026-09-03
- 決定: Laravel application timezoneを `Asia/Tokyo` とする。PostgreSQLの日時列は `timestamptz` を使用し、業務日は `date` 型の `business_date` として別に管理する。
- 理由: 実時刻と店舗運用上の日付を分離し、JST表示と日時比較を一貫させるため。
- 影響範囲: Laravel設定、migration、日時シリアライズ、入力検証、集計、テスト。
- 今後の確認: 営業日の切替時刻、外部連携時のUTC/JST境界、PostgreSQLセッションtimezone。

## ADR-005: 販売材料スナップショット

- 状態: 採用
- 決定日: 2026-09-03
- 決定: `sale_items` と別に `sale_item_ingredients` を設け、販売確定時点の原材料、使用量、単位、単価、原価額を固定する。後日のレシピ・原価変更は過去の販売原価と粗利へ遡及させない。
- 理由: 上位設計の販売時固定要件を、材料単位で監査・再現可能にするため。
- 影響範囲: migration、販売確定トランザクション、材料払出、販売取消、原価・粗利集計、監査、テスト。
- 今後の確認: 具体的な列、CHECK/UNIQUE制約、単位換算後数量の保持方法、材料名等の表示用スナップショット要否。上位設計との整合を確認して実装前に提案する。

## ADR-006: 負在庫の扱い

- 状態: 採用
- 決定日: 2026-09-03
- 決定: 負在庫を許可し、販売処理は原則停止させない。ただし負在庫を発生させる処理では理由入力を必須とし、監査ログを記録する。
- 理由: 店舗販売を継続しつつ、在庫差異の原因を追跡可能にするため。
- 影響範囲: 販売・在庫調整の入力検証、確定サービス、警告表示、監査ログ、権限、Feature Test。
- 今後の確認: 理由コード、自由記述の必須条件、承認閾値、通知先、負在庫状態での移動平均原価計算。

## ADR-007: Ticket 003 マスタ管理の暫定運用仕様

- 状態: 暫定採用
- 決定日: 2026-09-04
- 論点: 上位設計のロール権限表は「マスタ」単位の概括であり、商品・原材料・仕入先別の操作範囲、基準単位、移動平均原価の手動編集、一覧初期条件、画面遷移方式を完全には確定していない。
- 仮決定:
  - ADMIN / OWNERは3マスタの参照・登録・更新を許可する。
  - BUYERは原材料・仕入先の参照・登録・更新、INPUTは商品・原材料の参照・更新および発注入力に必要な仕入先参照、REVIEWERは3マスタの参照のみを許可し、USERは管理マスタへアクセスさせない。
  - `base_unit` は上位設計どおり `varchar(10)` とし、単位マスタやEnumを設けず、`g` / `kg` / `ml` / `l` / `piece` 等を保存可能にする。
  - `moving_avg_cost` は初期値設定・訂正のためTicket 003では権限保有者による手動編集を暫定許可する。入荷連動の再計算は実装しない。
  - 一覧API・管理画面は有効データのみを初期表示し、「無効を含む」「無効のみ」を選択可能にする。
  - Vue Routerは追加せず、既存の単一Vueエントリ内でマスタタブと一覧・登録・編集状態を切り替える。
- 判断理由: Ticket 003の明示的なロール方針と各画面の主利用者を満たしつつ、単位換算・入荷原価処理や新規依存を先行実装しないため。
- 代替案: 上位設計表の「マスタ更新U」を3マスタ一律に適用する、OWNERを参照専用にする、基準単位を固定Enum化する、移動平均原価をAPI更新不可にする、Vue Routerを導入する。
- 影響範囲: Product / Ingredient / Supplier Policy、Vueのメニュー・操作表示、Form Request、一覧API。
- 今後の確認: 業務責任者がマスタ別CRUD権限、正式な単位コード・換算方式、入荷運用開始後の移動平均原価訂正権限と監査要件を承認すること。確定後はPolicyと画面表示を同時に更新する。

## ADR-008: Ticket 004 発注情報の状態・採番・金額・権限

- 状態: 暫定採用
- 決定日: 2026-09-04
- 論点: Ticket 004要求と上位設計で列名・確定状態の表現が異なり、発注番号採番、明細金額、取消理由、確定後取消および操作権限の詳細が未確定である。
- 仮決定:
  - 上位設計の正式列名を優先し、`purchase_date` / `expected_date`、`ordered_quantity` / `amount` / `received_quantity` とする。APIでは利用者向けに明細の `quantity` / `line_amount` / 原材料の `base_unit` を返す。
  - 確定は上位設計の `ORDERED` とし、Ticket 004では `DRAFT -> ORDERED`、`DRAFT|ORDERED -> CANCELLED` のみ実装する。`PARTIAL` / `RECEIVED` はDB許可値としてTicket 005へ引き継ぐ。
  - `purchase_no` は `PO-YYYYMMDD-XXXXXXXX`（暗号学的乱数4バイトの16進表現）をサーバーで生成し、DB UNIQUEで保証する。
  - `amount` と `total_amount` は保存する。BCMathで数量×単価を計算し、各明細を小数第2位で四捨五入してから合計する。PHP/JavaScriptのfloatは使用しない。
  - Ticket指定の追跡情報として `remarks`、`confirmed_by/at`、`cancelled_by/at`、`cancellation_reason` を上位設計へ補完する。明細単位は保存せず、原材料の基準単位を表示する。
  - 取消理由は任意入力として保存する。入荷未実装のTicket 004ではORDEREDまで取消可能とし、取消後の復活は許可しない。
  - ADMINは全操作、OWNERは参照・確定・取消、BUYERは全操作、INPUTは参照・下書き登録更新、REVIEWERは参照、USERは不可とする。
  - 通常編集はDRAFTのみ許可する。確定・取消は行ロックを伴うDBトランザクションで二重操作を拒否する。
- 判断理由: 上位設計のデータモデルと権限表を優先し、Ticket 005の分納・入荷状態を先行実装せず、監査可能性とdecimal精度を確保するため。
- 代替案: `CONFIRMED`を新設する、発注番号を手入力またはDB sequenceにする、明細金額を都度算出する、取消理由を必須化する、OWNERへ下書き編集も許可する。
- 影響範囲: purchases / purchase_items migration、PurchaseStatus、PurchaseService、Policy、API Resource、Vue発注画面、Feature Test。
- 今後の確認: 正式な採番規則、税・端数処理、取消理由必須化、ORDERED後の取消承認、PARTIAL/RECEIVED時の編集・取消条件、同一原材料の複数明細可否を業務責任者が承認すること。

## ADR-009: Ticket 005 入荷確定・在庫台帳・移動平均原価

- 状態: 暫定採用
- 決定日: 2026-09-04
- 論点: stock movement符号、入荷番号、超過入荷、確定済み入荷取消、移動平均原価端数、負在庫時原価、排他制御、decimal演算、業務日切替が未確定である。
- 仮決定:
  - `stock_movements`を現在庫の唯一の正本とし、PURCHASEは正数、SALE/WASTE等の出庫は負数、取消は元移動と反対符号とする。`ingredients`等へ現在庫列は追加しない。
  - receiptは `DRAFT / CONFIRMED / CANCELLED`、発注は全明細の累計から、全量一致ならRECEIVED、一件でも入荷済みならPARTIAL、全件ゼロならORDEREDと判定する。
  - `receipt_no` は `RC-YYYYMMDD-XXXXXXXX`（暗号学的乱数4バイトの16進表現）をサーバー生成し、DB UNIQUEで保証する。
  - 発注残を超える入荷は拒否する。発注後に原材料が無効化されても既存発注への入荷は許可する。
  - 明細ごとにPURCHASE movementを作る。単純なreference一意制約は設けず、`movement_type=PURCHASE AND reference_type=RECEIPT_ITEM`の場合に限り `(reference_type, reference_id)` を一意とする部分indexで正入荷の二重計上をDBでも防ぐ。同じreferenceを指す別typeの逆移動・訂正は複数保存可能とする。
  - 移動平均原価は確定直前の `SUM(stock_movements.quantity)` を旧在庫とし、BCMathで加重平均を計算して小数第5位を四捨五入し4桁保存する。同一receipt内の同一原材料は入荷量・価額を集約して一回計算する。
  - 旧在庫が0以下の場合は、負在庫の過去評価額を混ぜず、今回入荷の加重平均単価を新しい移動平均原価とする。
  - receipt、purchase、purchase_items、ingredientsを一定順序で `lockForUpdate()` し、receipt確定、movement作成、received_quantity加算、発注状態更新、moving_avg_cost更新を一つのDB transactionに含める。
  - decimal演算は既存PHP環境のBCMathを使い、新規依存は追加しない。
  - `business_date` は利用者が明示入力するJST業務日とし、UI初期値は端末のJST相当日とする。営業日の自動切替時刻は設定しない。
  - 確定済みreceiptの取消は、反対movementと移動平均原価の復元方法が未確定のため拒否する。DRAFTのみ論理取消可能とする。PARTIAL / RECEIVED発注の取消は実装しない。
- 判断理由: 二重確定、競合、途中失敗から数量・原価を守り、上位設計の在庫再構築可能性とTicket 004の状態・累計列を維持するため。
- 代替案: 超過入荷を警告付き許可する、receipt単位でmovementを集約する、負在庫評価を旧平均原価と合成する、確定済み取消時に現在時点の逆移動だけを作る、業務日を時刻から自動判定する、`movement_type + reference_type + reference_id`を一律UNIQUEにする（同一typeの複数訂正を妨げるため不採用）。
- 影響範囲: receipts / receipt_items / stock_movements、ReceiptService、PurchaseStatus遷移、Ingredient.moving_avg_cost、在庫API、Vue入荷・在庫画面、Feature Test。
- 今後の確認: 正式採番、過納許容差、原価端数方式、負在庫解消時の会計方針、営業日切替時刻、確定済み入荷の取消・再計算方式、監査ログとIdempotency-Keyの共通基盤を業務責任者が承認すること。

## ADR-010: Ticket 006 棚卸・廃棄・手動在庫調整

- 状態: 暫定採用
- 決定日: 2026-09-04
- 論点: 上位設計の棚卸は材料単位の単一行定義だがTicket 006は複数明細回次を要求し、在庫調整テーブル、正式採番、確定済み取消、差異承認閾値、調整理由コードが未確定である。
- 仮決定:
  - Ticketの複数明細要件を優先し、`inventory_counts`を回次ヘッダ、`inventory_count_items`を材料明細とする。上位設計の正式な`count_batch_no`、計数日時・計数者、理論数・実数・差異を保持し、同一回次内の同一材料はDB UNIQUEで禁止する。
  - 棚卸登録時に参考理論在庫を保存するが、確定時に材料をID昇順でロックして`SUM(stock_movements.quantity)`相当をBCMathで再集計し、理論数と差異を上書き確定する。差異0ではmovementを作らない。
  - `wastes`は上位設計どおり単一材料伝票とし、廃棄確定時に原材料をロックし、その時点の`moving_avg_cost`を廃棄確定単価として`unit_cost`へ固定する。数量×単価をBCMathで小数第3位以降四捨五入して`cost numeric(14,2)`へ固定する。DRAFT時の単価・原価は参考値であり、正式反映には使用しない。理由コードは付録Aの`DAMAGE / UNSOLD / QUALITY / PROCESS_FAILURE / EXPIRED / OTHER`を使う。
  - 廃棄量は正数入力し、確定時に負数のWASTE movementへ変換する。在庫が負になる場合も理由コード必須で許可する。監査ログ基盤は別Ticketへ引き継ぐ。
  - `inventory_adjustments`はTicket 006補完テーブルとし、増減量をそのままADJUSTMENT movementへ即時確定する。理由は暫定的に必須自由記述とする。
  - 採番は`IC / WA / AD-YYYYMMDD-XXXXXXXX`をサーバー生成し、各伝票番号をDB UNIQUEとする。
  - 在庫正本は引き続き`stock_movements`のみとし、STOCKTAKEは差額の正負、WASTEは負数、ADJUSTMENTは入力した正負を保存する。PHP/JavaScript floatは最終業務値に使わない。
  - 二重movementは状態確認に加え、`STOCKTAKE + INVENTORY_COUNT_ITEM`、`WASTE + WASTE`、`ADJUSTMENT + INVENTORY_ADJUSTMENT`ごとの部分一意indexで防ぐ。単純reference UNIQUEは設けず、将来の別typeによる取消・逆移動を許容する。
  - 確定順序は伝票ロック→対象材料ID昇順ロック→在庫再集計→明細確定値更新→movement作成→伝票確定とし、一つのDB transactionに含める。在庫調整も材料ロック後に伝票とmovementを同一transactionで作成する。
  - 権限は上位設計表を基礎に、棚卸・廃棄はADMIN/BUYERが登録更新確定、INPUTが登録更新、OWNERが参照・確定、REVIEWERが参照とする。取消は棚卸がADMIN/OWNER/BUYER、廃棄がADMIN/OWNER。調整は高リスク操作としてADMIN/OWNERのみ登録、BUYER/REVIEWERは参照とする。USERは不可。
  - 確定済み棚卸・廃棄の取消は承認、原価、取消理由、監査仕様が未確定のため実装せず、DRAFT取消のみとする。
- 判断理由: 上位設計の正式項目・符号規則とTicketの回次入力要件を両立し、同時入荷等があっても確定直前の台帳残高から再現可能な差異を記録するため。
- 代替案: 上位設計どおり棚卸を一材料一行にする、登録時理論数と確定時理論数を別列保存する、差異0movementも監査目的で保存する、確定済み廃棄をWASTE_CANCELで即時取消する、理由マスタを先行実装する。
- 影響範囲: inventory_counts / inventory_count_items / wastes / inventory_adjustments、stock_movements部分index、InventoryOperationService、各Policy/API/Resource、Vue棚卸・廃棄・調整画面、在庫履歴、Feature Test。
- 今後の確認: 正式採番、登録時理論数の別スナップショット要否、差異・負在庫の承認閾値と自己承認禁止、調整理由コード、確定済み棚卸・廃棄・調整の取消伝票と原価処理、監査ログ・再認証・Idempotency-Keyを業務責任者が承認すること。

## ADR-011: Ticket 007 レシピと公開履歴の管理

- 状態: 暫定採用
- 決定日: 2026-09-05
- 論点: Recipe / RecipeVersion分離、公開版のimmutable化、ACTIVE一意性、STANDARD / MY、複製元版、版作成・公開・削除の境界が必要である。
- 仮決定:
  - 名称・説明・種別・所有者は`recipes`、版番号・状態・メモ・公開日時は`recipe_versions`、材料と数量は`recipe_version_items`へ分離する。新規RecipeはVersion 1 DRAFTと同一transactionで作成する。
  - 更新可能なのはDRAFTのnoteと材料だけとし、ACTIVE / ARCHIVEDのnote・材料追加更新削除をServiceで拒否する。公開履歴があるRecipe自体の削除も拒否し、未公開DRAFTだけのRecipeに限り階層削除する。
  - ACTIVEはServiceのtransaction内でRecipe行と全Version行を`lockForUpdate()`し、旧ACTIVEをARCHIVEDにしてから対象DRAFTをACTIVEにする。さらにPostgreSQL / SQLite双方の部分UNIQUE INDEXで1 Recipe 1 ACTIVEを保証する。
  - STANDARDはownerなしでADMIN / OWNERだけが作成・更新・公開・削除でき、全ログインユーザーが閲覧できる。MYは認証ユーザーをownerとしてサーバー設定し、変更・公開・削除は本人だけに限定する。ADMIN / OWNERは運用確認のため他人のMYを閲覧できるが変更できない。
  - Recipe複製は、ACTIVEがあればACTIVE、なければ最新版を元に材料をコピーし、認証ユーザー所有のMY Recipe / Version 1 DRAFTとして作成する。
  - ACTIVEからの新DRAFT作成はRecipe単位の連番をロック下で採番し、ACTIVE材料をコピーする。公開はDRAFTだけを受け付け、`published_at`を公開時刻にする。
  - USERへ原材料マスタ管理APIの権限は追加せず、レシピ入力用にactive原材料だけを返す認証済み読み取りAPIを設ける。
- 判断理由: 過去販売が将来参照する版を不変にし、アプリケーションの競合制御とDB制約を重ねながらSQLiteテスト互換性を保つため。
- 代替案: Recipeへ現行材料を直接保存する、ACTIVE一意性をServiceだけで保証する、公開済みRecipeも物理削除する、ADMIN / OWNERがMYを代行編集する、複製元を常に最新版とする。
- 影響範囲: recipes / recipe_versions / recipe_version_items、Recipe系Model / Service / Policy / API / Vue / Feature Test。販売・在庫・原価には影響しない。
- 今後の確認: 公開済みRecipeの廃止フラグ、複数DRAFTの正式な許否、公開時に材料0件を許可するか、管理者のMY代行編集、監査ログ、商品と標準レシピACTIVE版の関連付けを後続Ticketで確定する。

## ADR-012: Ticket 008 商品と標準レシピの関連付け

- 状態: 暫定採用
- 決定日: 2026-09-05
- 論点: Productの参照先、設定可能なRecipe、ACTIVE要件、Recipe削除時の挙動、将来の販売履歴固定方法を定める必要がある。
- 仮決定:
  - `products.standard_recipe_id`でRecipe本体をnullable参照し、RecipeVersion IDはProductへ保存しない。Recipeの新Version公開後、Product変更なしで`Product -> standardRecipe -> activeVersion`から最新版を取得する。
  - Productへ設定できるのはSTANDARDかつACTIVE Versionを1件持つRecipeだけとし、MYまたはACTIVEなしはForm Requestの存在確認後、ProductServiceの業務検証で422として拒否する。未設定への解除は許可する。
  - FKはindex付き`ON DELETE SET NULL`とする。Ticket 007により公開履歴があるRecipeの通常削除はServiceで拒否されるが、未公開Recipe削除やDB管理操作でもProductを不正参照にしないための防御とする。
  - 選択用APIはProductPolicyの参照権限を使い、STANDARDかつACTIVEありだけを軽量形式で返す。関連付け変更は既存ProductPolicyの更新権限をそのまま適用し、Recipe編集権限は要求しない。
  - 将来の販売確定時には、その時点のACTIVE RecipeVersion IDと材料構成・数量を販売明細側へ固定保存する。ProductがRecipe本体を動的参照する仕組みを過去販売の再現には使用しない。
- 判断理由: Recipe公開のたびにProductを更新せず現在の製造定義へ追従しながら、将来の販売履歴は販売時スナップショットで再現可能にするため。
- 代替案: ProductがRecipeVersionを直接参照する、MYも設定可能にする、ACTIVEなしを許可する、Recipe削除をRESTRICTする、選択肢に既存Recipes APIを使う。
- 影響範囲: products migration、Product / Recipe relation、ProductService、Product API Resource / Controller / Request、商品Vue画面、Feature Test。販売・在庫・原価処理には影響しない。
- 今後の確認: ProductとRecipeの関連付け変更監査、Recipeの廃止フラグ、関連RecipeからACTIVEが失われる管理操作への検知、販売確定時のRecipeVersion・材料スナップショット列を後続Ticketで確定する。

## ADR-013: Ticket 009 販売登録と販売時RecipeVersion固定

- 状態: 暫定採用
- 決定日: 2026-09-05
- 論点: 販売ヘッダ・明細の分離、販売時のRecipeVersionと単価の固定、Recipe未設定・ACTIVE消失時の扱い、確定後の変更、参照先削除、将来の在庫払出方法を定める必要がある。
- 仮決定:
  - `sales`を販売ヘッダ、`sale_items`を商品別明細とし、販売はDRAFTで作成して明細登録後にCONFIRMEDへ確定する。販売合計は保存せず、固定済み明細金額をResourceで合計する。
  - 明細追加時およびDRAFT明細の商品変更時だけ、`Product -> standardRecipe -> activeVersion`を解決し、そのRecipeVersion IDを`sale_items.recipe_version_id`へ固定する。クライアント入力は受け付けず、後日のProduct関連変更やRecipe公開では再評価しない。
  - Recipe未設定Productは販売可能とし、`recipe_version_id = null`とする。標準Recipe設定済みにもかかわらずACTIVEがない異常状態は、材料構成を確定できないため409で明細登録・商品変更を拒否する。
  - `unit_price`はProductの現在の`selling_price`をサーバー側で固定し、クライアントには指定させない。`amount`はBCMathで数量×単価を計算し、小数第2位へ四捨五入する。Product価格変更後も既存明細は更新しない。
  - CONFIRMEDはimmutableとし、ヘッダ更新、明細追加・更新・削除、再確定、販売削除をServiceで拒否する。削除可能なのはDRAFTだけとし、返品・取消・訂正伝票は別Ticketへ引き継ぐ。
  - 確定はSale行と明細をロックする単一transactionで行い、明細0件を拒否して`confirmed_at` / `confirmed_by`を記録する。
  - 過去販売の参照を維持するため、`sale_items.product_id`と`recipe_version_id`は`ON DELETE RESTRICT`とする。Sale削除時だけ明細をCASCADE削除する。
  - Ticket 010のSALE StockMovementは、現在のACTIVEではなく固定済み`SaleItem.recipe_version_id`からRecipeVersionItemを取得して生成する。Ticket 009では在庫移動、材料使用量スナップショット、原価・粗利を実装しない。
- 判断理由: 現行マスタの変更から販売実績を隔離し、後続の材料払出が販売時点の公開レシピを確実に再現できるようにするため。
- 代替案: ProductとRecipeを確定時に再解決する、明細へ材料構成も複製する、販売単価を任意入力にする、販売合計をヘッダへ保存する、参照削除をSET NULLにする。
- 影響範囲: sales / sale_items、SaleStatus、Sale / SaleItem Model、SaleService、Policy / API / Resource、Vue販売画面、Feature Test。stock_movementsとmoving_avg_costには影響しない。
- 今後の確認: 販売単価の上書き・値引き・税・正式端数規則、確定承認権限、販売番号、返品・取消・訂正、監査ログ、Idempotency-Key、Ticket 010の材料使用量・原価スナップショットを業務責任者が承認すること。

## ADR-014: Ticket 010 販売確定時の在庫払出・原価・粗利

- 状態: 暫定採用
- 決定日: 2026-09-05
- 論点: SALE movementの作成時点、材料・原価snapshot、在庫不足、ロック順、二重払出、原価・粗利の精度と過去販売の再計算可否を定める必要がある。
- 仮決定:
  - SALE StockMovementはDRAFT Saleの確定時に作成し、Sale/明細ロック、材料展開、Ingredientロック、原価snapshot、movement作成、CONFIRMED更新を一つのDB transactionに含める。
  - 材料構成は`SaleItem.recipe_version_id`に固定済みのRecipeVersionからのみ展開し、現在ACTIVEのVersionを参照しない。販売数量×レシピ材料数量をBCMathで算出し、StockMovementと同じ小数第3位へ四捨五入する。
  - `sale_item_costs`を販売原価の正本とし、材料、RecipeVersionItem、使用数量、確定時moving_avg_cost、材料原価を固定する。Ingredient原価やRecipeが後日変わっても過去原価を再計算・更新しない。
  - IngredientはSale全体の材料使用量をingredient_id単位で集約したうえでID昇順に`lockForUpdate()`する。各SaleItemCostとSALE movementは同じロック下のmoving_avg_costを使用する。
  - RecipeVersionなし商品と、固定RecipeVersionに材料が0件の商品は払出なし・原価0で確定可能とする。
  - 既存の廃棄・調整と上位設計D05に合わせ、Ticket 010では負在庫を理由付きで許可する。SALE movementのreasonへSale IDとSaleItem IDを保存し、後続で警告・禁止を切替可能な構造を維持する。
  - 二重払出はSale状態確認と行ロックに加え、SaleItemCostの`(sale_item_id, ingredient_id)` UNIQUE、およびSALE movementの`(reference_type, reference_id, ingredient_id)`部分UNIQUEで防ぐ。
  - 使用数量は小数第3位、材料原価は数量×単価を小数第2位へ四捨五入する。売上原価はsnapshot合計、粗利は売上－原価とし、粗利率は`粗利 / 売上 × 100`を符号を考慮した四捨五入で小数第2位にする。売上0はnullとする。
- 判断理由: 在庫台帳と販売確定の原子性を保ち、販売時点の材料・移動平均原価を将来のマスタ変更から隔離しつつ、Ticket 005/006のdecimal・負在庫・ロック方針へ揃えるため。
- 代替案: 現在Recipe/原価から都度再計算する、SaleItemへ原価合計を重複保存する、Sale単位で材料movementを集約する、負在庫を一律禁止する、粗利率をDBへ保存する。
- 影響範囲: sale_item_costs、stock_movements部分UNIQUE、SaleItem relation、SaleService / SaleInventoryService、Sale Resource、Vue販売詳細、Feature Test。moving_avg_costの値自体は変更しない。
- 今後の確認: 負在庫警告UIと運用切替、取消・返品時の逆movementと原価、材料使用量丸めの正式規則、税・値引き込み粗利、原価閲覧権限の細分化、監査ログ、HTTP Idempotency-Keyを業務責任者が承認すること。

## ADR-015: Ticket 011 売上・原価・粗利ダッシュボード

- 状態: 暫定採用
- 決定日: 2026-09-05
- 論点: 集計対象・日時境界・原価正本・DB集約方式・粗利率・前期間・検索上限・経営情報の閲覧権限を定める必要がある。
- 仮決定:
  - 集計対象は`Sale.status = CONFIRMED`のみとし、DRAFTは売上・原価・数量・件数のすべてから除外する。
  - 集計日時は`sales.sold_at`を基準とし、from/toをAsia/Tokyoの暦日としてUTC半開区間へ変換する。日別・月別bucketもAsia/Tokyoへ変換してから生成する。
  - 原価の正本は`SaleItemCost.cost` snapshotとし、現在のIngredient.moving_avg_costやRecipeから過去原価を再計算しない。
  - SaleItemCostをSaleItem単位で先にSUMするサブクエリを作り、sales / sale_itemsとの結合後にSUM・COUNT DISTINCT・GROUP BYをDBで行う。材料明細数による売上・数量の重複とN+1を防ぐ。
  - PostgreSQLとSQLiteの違いはService内の日付bucket式だけに閉じ込める。PostgreSQLは`timezone` / `to_char`、SQLiteは`strftime(..., '+9 hours')`を使う。
  - 粗利は売上－snapshot原価、粗利率は粗利÷売上×100をTicket 010と同じ符号対応四捨五入で小数第2位とする。売上0はnullとする。
  - 前期間は指定期間と同じ暦日数で、from直前の日を終端とする連続期間とする。増減率は`(current - previous) / previous × 100`、previous 0はnull、粗利率はpercentage point差とする。
  - 任意期間は両端を含め最大366日、商品limitは1〜100とする。
  - 売上・原価・粗利は一体の経営ダッシュボードとしてADMIN / OWNER / REVIEWERだけに公開し、INPUT / BUYER / USERには公開しない。
- 判断理由: 固定済み販売実績を正確かつ効率的に集計し、DB差異・タイムゾーン境界・原価情報漏えいをServiceとPolicyの境界で制御するため。
- 代替案: 全SaleをEloquentで読みPHP集計する、現在原価を再計算する、UTC日付で集計する、INPUTへ売上のみを別API公開する、期間上限を設けない、集計キャッシュテーブルを追加する。
- 影響範囲: DashboardService / Policy / Request / Controller / Resource / API、Vueダッシュボード、Feature Test。販売確定・在庫・原価snapshotの書込み処理は変更しない。
- 今後の確認: 売上のみ閲覧ロールの分離、店舗別・カテゴリ別・時間帯別分析、取消・返品の集計符号、税・値引き後指標、集計キャッシュ・materialized viewの導入閾値を業務責任者が承認すること。

## ADR-016: Ticket 012R ORM / Eloquentリファクタリング方針

- 状態: 採用
- 決定日: 2026-09-05
- 論点: Laravelらしい実装へ整理しながら、既存API、DB制約、集計性能、在庫・原価処理の整合性を維持する必要がある。
- 決定:
  - 通常の検索・絞り込みはEloquent Model、Relation、Local Scopeを優先し、Controllerは認可・入力受領・Scope適用・Resource返却に限定する。
  - 対応Modelがある集計クエリはModel起点とする。複数テーブル集計と集約サブクエリにはQuery Builder機能を許容する。
  - Raw SQLは最終手段とし、PostgreSQL部分UNIQUE INDEX、SQLite trigger・互換DDL、Schema Builderで表現できないCHECK、日別・月別DB集約式に限定する。
  - DashboardはORM純化よりDB側SUM / COUNT / GROUP BYによる性能を優先し、全件をPHP Collectionへ読み込まない。
  - RelationはAPIで必要なものを`with()` / `load()`し、foreach内のRelation queryを追加しない。N+1を増やさない。
  - APIのfield、decimal表現、null、status、nested構造、HTTP status、およびPolicy結果は変更しない。
  - transaction境界、`lockForUpdate()`の対象・順序、BCMath、在庫・移動平均原価・snapshot処理は変更しない。
- 判断理由: SQL直書きを削減しつつ、DBが保証している競合制御・制約と大量データ向け集計性能を毀損しないため。
- 代替案: Raw SQLを完全撤廃する、全集計をPHPで行う、Repository層を新設する、既存migrationを新規migrationへ置換する。
- 影響範囲: 一覧Controller、対象Model Scope、RecipeのACTIVE Relation、DashboardService、ドキュメント。API・DB schema・Vue・業務ロジックは不変。

## ADR-017: Ticket 012 在庫ダッシュボードと不足判定

- 状態: 暫定採用
- 決定日: 2026-09-05
- 論点: 現在庫・現在評価額・直近使用量・不足状態をDB間で共通かつN+1なしに集計し、既存の負在庫・過去原価方針と整合させる必要がある。
- 仮決定:
  - 現在庫の正本は全`stock_movements.quantity`合計とし、Ingredientへ現在庫を保存しない。Ingredientの`stockMovements` Relationと`withSum()`で取得する。
  - Ticket 003で既に実装済みの`ingredients.safety_stock numeric(14,3)`、非負CHECK、Form Request、原材料編集UIを再利用し、重複migrationは追加しない。
  - 状態はPHPのBCMath比較で、負数をNEGATIVE、0をOUT_OF_STOCK、0超かつ安全在庫未満をLOW_STOCK、安全在庫以上をOKとする。安全在庫と等しい場合はOKで、負在庫は0へ補正しない。
  - 現在評価額は現在庫×現在の`moving_avg_cost`をBCMathで小数第2位へ符号対応四捨五入する。負在庫評価額も合計へ含める。過去販売原価は引き続き`SaleItemCost` snapshotを正本とし再計算しない。
  - 7日・30日使用量はSALEだけ、30日廃棄量はWASTEだけを条件付き`withSum()`で集計し、APIでは負数movementの符号を正数へ変換する。両者を混在させない。
  - Asia/Tokyoの暦日から開始日と翌日をCarbonで作り、`business_date >= start AND business_date < tomorrow`の半開区間を使う。DB固有日付関数やRaw SQLは追加しない。
  - 一覧は全Ingredientを対象とし、無効化済みでも残存在庫を隠さない。状態順はPHP CollectionでNEGATIVE、OUT_OF_STOCK、LOW_STOCK、OKとする。
  - 閲覧は既存在庫参照権限と揃え、ADMIN / OWNER / BUYER / INPUT / REVIEWERを許可しUSERを拒否する。
  - Ticket 013は同じServiceの現在庫、安全在庫、7日・30日使用量を発注提案入力として再利用する。Ticket 012では提案数量や自動発注を実装しない。
- 判断理由: Eloquentの相関SUMで材料数に比例する追加クエリを防ぎ、PostgreSQL / SQLite共通の境界条件と既存在庫・原価正本を維持するため。
- 代替案: 現在庫をIngredientへキャッシュする、JOINとCASEをRaw SQLで記述する、無効材料を除外する、INPUTから現在評価額を隠す、SALEとWASTEを消費量として合算する。
- 影響範囲: Ingredient Relation、InventoryDashboard Service / Policy / Request / Controller / Resource / API、Vue在庫ダッシュボード、Feature Test。StockMovement作成、moving_avg_cost、SaleItemCostは変更しない。
- 今後の確認: 大量材料時のDB側status filtering・cursor pagination、在庫評価額閲覧権限の分離、営業日切替、発注残を含む利用可能在庫、Ticket 013の正式な提案数量式。

## ADR-018: Ticket 013 発注提案・推奨発注量

- 状態: 暫定採用
- 決定日: 2026-09-06
- 決定:
  - 発注提案はread-onlyの計算結果とし、提案取得でPurchase、PurchaseItem、Receipt、StockMovementを作成・更新しない。正式発注は既存Purchase画面をユーザーが操作する。
  - 現在庫とSALE使用量は`InventoryDashboardService`を再利用し、Eloquentの`withSum()`で集計する。Raw SQL、日付関数、全StockMovementのPHPロードは追加しない。
  - 発注残は`PurchaseItem.ordered_quantity - received_quantity`を`PurchaseStatus::Ordered` / `PurchaseStatus::Partial`のPurchaseだけで合計する。RECEIVED、CANCELLED、DRAFTは除外し、異常な負数は0へ補正する。
  - 利用可能在庫は`current_stock + open_purchase_quantity`、平均日次使用量は`usage_30_days / 30`、補充日数はService定数7日、目標在庫は` safety_stock + average_daily_usage × 7`とする。
  - 推奨発注量は`max(target_stock - available_stock, 0)`を小数第3位で四捨五入する。発注単位・最低発注量の既存データは存在しないため、勝手な列追加や切上げは行わない。
  - 優先度は現在庫が0以下ならCRITICAL、利用可能在庫が安全在庫未満ならHIGH、目標在庫未満ならMEDIUM、それ以外はNONEとする。発注要否は推奨量が正数かで判定する。
  - 仕入先と推定単価は未入荷の最新PurchaseItemを参照し、仕入先未設定でも原材料を一覧から除外しない。明細がない場合の単価はmoving_avg_costへフォールバックする。
  - SALEのみを需要量とし、WASTEは需要へ含めない。Supplier未設定でも数量計算は継続する。
  - 閲覧権限はADMIN / OWNER / BUYER / REVIEWERとし、Purchase作成権限とは分離する。USERは閲覧不可とする。
- 判断理由: 既存の在庫・発注・原価正本を変更せず、Ticket 014以降でユーザー選択した提案をPurchase下書きへ変換できる再利用可能な結果構造を作るため。
- 代替案: 提案からPurchaseを自動作成する、DRAFT Purchaseを暗黙生成する、SALEとWASTEを合算する、現在庫をキャッシュ列へ保存する、発注単位列を先行追加する。
- 影響範囲: Ingredient purchaseItems Relation、ReorderSuggestionService、API / Policy / Request / Resource、発注提案Vue、Feature Test。Purchase書込み、在庫、moving_avg_cost、SaleItemCostは変更しない。
- 今後の確認: Supplierの標準仕入先・最低発注量・発注単位、最新単価の正式正本、発注残に含めるDRAFTの扱い、Ticket 014のPurchase下書き変換と選択履歴。

## ADR-019: Ticket 014 発注提案からPurchase下書き作成

- 状態: 暫定採用
- 決定日: 2026-09-06
- 発注提案は自動発注ではなく、ユーザーが明示的に選択した材料だけをDRAFT Purchaseへ変換する。作成時にPurchaseをORDEREDへ進めず、StockMovement・Receiptも作成しない。
- 作成直前に`ReorderSuggestionService`で最新状態を再計算し、Supplier・発注要否・単価の基礎値をサーバーで検証する。クライアントのSupplier IDや推奨数量は正本としない。
- 選択材料はサーバー解決したSupplier単位にグループ化し、Supplierごとに1 Purchaseを作成する。Supplier未設定、重複Ingredient、最新提案で発注不要となった材料は拒否する。
- quantityは推奨量を初期値とするが、発注権限を持つユーザーによる明示的な上書きを許可する。unit_priceも推定単価を初期値とし、既存Purchase入力規則の範囲で上書きを許可する。
- 複数Supplierの作成は単一transactionで囲み、途中失敗時に部分的なDRAFT Purchaseを残さない。二重送信はUIの作成中disabledで抑制し、HTTP Idempotency-Keyは後続課題とする。
- Ticket 013の定義どおりDRAFT Purchaseは発注残に含めない。実際の発注残と推奨量への反映はPurchaseをORDEREDへ確定した時点とする。
- Eloquent Model / Relation / 既存PurchaseServiceを優先し、Ticket 014では新規Migration・Raw SQLを追加しない。

## ADR-020: Ticket 015 Purchase正式発注

- 状態: 採用
- 決定日: 2026-09-06
- `DRAFT -> ORDERED`を正式発注とし、`ordered_at`を保存する。既存の`confirm` APIは互換維持し、新しい`order` APIも同じServiceへ委譲する。
- `ORDERED`以降はSupplier、明細、数量、単価を編集できない。正式発注時はPurchaseとPurchaseItemをロックし、状態を再確認して二重発注を409で拒否する。
- DRAFTは発注残へ含めず、ORDERED直後から`ordered_quantity - received_quantity`を発注残へ含める。PARTIALは残数量、RECEIVED / CANCELLEDは0とする。
- 正式発注は入荷を意味しないため、StockMovement、Receipt、Ingredient.moving_avg_costは変更しない。入荷時のReceipt確定処理だけが在庫・原価を更新する。
- 推奨発注量は意思決定支援値であり上限ではないため、推奨量を超える数量の正式発注を許可する。
- 正式発注処理はEloquent、`lockForUpdate()`、単一transactionを使用し、Controllerには業務ロジックを置かない。

## ADR-021: Ticket 015R 青果市場・自社持帰り買付モデル

- 状態: 採用
- 決定日: 2026-09-06
- Purchaseは市場で買付が成立した事実、Receiptは自社2トントラックで持ち帰り検品した受入事実として分離する。ORDEREDは買付成立を示し、外部発注メールや配送完了を意味しない。
- 買付後のReceiptは同日・翌日いずれも許可し、Receipt確定前はStockMovement、在庫、moving_avg_costを変更しない。持帰り入庫導線は既存Receipt作成・確定Serviceを再利用する。
- 発注提案の補充日数は7日固定を廃止し、`DEFAULT_BUY_CYCLE_DAYS = 1`を基本とする。目標在庫は安全在庫＋次回買付までの予測使用量とする。
- 予測日次使用量は次回買付日の曜日について過去30日間のSALEを集計し、3日以上の同曜日サンプルがある場合は曜日平均、それ未満は30日平均へフォールバックする。WASTEは需要に含めない。
- `buy_cycle_days`はService定数を基準にリクエストで1〜30日へ拡張可能とし、休市日カレンダーは後続課題とする。車両・ドライバー・積載量管理は追加しない。
- 現在庫はStockMovement合計、発注残はORDERED / PARTIALの未入荷数量とし、available_stockは両者を一度だけ加算する。

## ADR-022: Ticket 016 青果買付・入荷差異管理

- 状態: 採用
- 決定日: 2026-09-07
- PurchaseItemの買付数量とReceiptItemの実受入数量は一致しない場合があるため、ReceiptItemへ検品ロス数量・理由・メモを記録する。`accounted_quantity = received_quantity + inspection_loss_quantity` とし、発注数量に達した時点でPurchaseをRECEIVEDとする。
- 検品ロスは一度も在庫へ入っていない数量であり、StockMovementやWASTE movementを作成しない。StockMovementとmoving_avg_costは実受入数量だけで更新する。
- 発注残は `ordered_quantity - received_quantity - confirmed_inspection_loss_quantity` とし、0未満にはしない。Receipt確定後の差異記録はimmutableな既存Receipt方針に従う。
- ロス理由はDAMAGE、SPOILAGE、WEIGHT_DIFFERENCE、QUANTITY_DIFFERENCE、OTHERとし、将来の仕入先別・商品別品質分析へ利用可能な形で保存する。品質評価機能自体は後続とする。
## ADR-023 Ticket 017: 仕入・検品ロス分析

- 決定: 分析対象日は`receipts.business_date`とし、`CONFIRMED` Receiptだけをリアルタイム集計する。DRAFTとCANCELLEDは正式実績に含めない。
- 決定: 検品ロス推定額は`inspection_loss_quantity × receipt_items.unit_cost`で算出する参考指標であり、会計上の正式原価として保存しない。検品ロスからStockMovementを作らず、moving_avg_costにも影響させない。
- 決定: 原材料別の数量は単位ごとに返し、kg・本・個など異なる単位の数量を総和しない。仕入先全体のロス評価は金額ベースとする。
- 決定: 分析APIは既存モデルを起点としたEloquent集約クエリで構成する。比率と最終decimal整形はBCMathで行い、accountedが0の場合の率は`0.00`とする。
- 影響: `GET /api/purchase-analysis`と参照専用Vue画面を追加した。集計専用テーブル、materialized view、チャート依存は追加しない。
## ADR-024 Ticket 018: 監査ログ基盤

- `audit_logs`はappend-onlyとし、通常業務から更新・削除するAPIは提供しない。監査ログの生成は明示的な業務Service / 認証処理から行う。
- Purchase、Receipt、InventoryCount、Waste、InventoryAdjustment、Recipe、Sale、Product、Ingredient、Supplierの重要操作は、既存の業務transaction内で監査記録を作成する。監査記録失敗時は業務更新もrollbackする。
- `user_id`に加えてactor_login_id、actor_display_nameを操作時点のスナップショットとして保存する。before / afterは業務上必要な項目だけを明示して保存する。
- password、password_hash、token、Cookie、Authorization、sessionなどの秘密情報は保存しない。数量・金額はfloat化せずdecimal文字列で保存する。
- 監査ログ閲覧はADMIN / OWNERのみとし、APIはページネーションと対象・操作・期間フィルタを必須とする。`occurred_at DESC, id DESC`で安定表示する。
- LOGIN / LOGOUTは認証処理後に成功操作だけを記録する。ログイン失敗履歴や保存期限・アーカイブは後続Ticketとする。

## ADR-025 Ticket 019: API冪等性

- `Idempotency-Key`をPurchase、Receipt、InventoryCount、Waste、InventoryAdjustment、Saleの副作用確定APIで必須とする。キーの一意範囲は`user_id + idempotency_key + operation`とし、別ユーザーの同一文字列は別操作として扱う。
- HTTP method、route、operation、正規化した業務bodyからSHA-256のrequest_hashを生成する。同一キー・同一hashは初回レスポンスを再生し、同一キー・異なるhashは409で拒否する。
- 予約状態はPROCESSING、COMPLETED、FAILEDとする。DB UNIQUE制約とinsert race handlingで予約を一度だけ確保し、PROCESSINGの同時要求は409とする。
- キー予約後の業務処理とCOMPLETEDおよびレスポンス保存は同一DB transactionで実行する。業務失敗時はCOMPLETEDにせずFAILEDとし、同じhashの再試行を許可する。500レスポンスは保存しない。
- response_bodyは確定系ResourceのJSONだけを保存し、TTLは24時間とする。期限切れキーの再利用は追跡性を優先して禁止し、cleanupは後続Ticketとする。
- Idempotency-Key自体は業務監査値へ自動追加せず、idempotency_keysの操作記録とTicket 018の監査ログを分離する。同一再送では業務処理・StockMovement・AuditLogを再実行しない。
- Authorization、Cookie、session、CSRF、password等をrequest_hashや保存データへ含めない。対象APIの既存状態チェック、transaction、lockForUpdate、一意制約は維持する。
## ADR-026 Ticket 020: 確定済み取引の逆仕訳取消

- 確定済みReceipt、Sale、Waste、InventoryCount、InventoryAdjustmentは物理削除せずCANCELLEDへ遷移する。
- 元のStockMovementは変更せず、元movementを`reversal_of_stock_movement_id`で参照する逆movementを1件だけ作成する。部分取消と取消の取消は扱わない。
- 取消理由を必須とし、取消APIはTicket 019のIdempotency-Keyを必須とする。業務更新、逆movement、監査ログ、冪等性結果は同一transaction境界で処理する。
- Receiptは後続movementがある場合、または取消で負在庫になる場合は拒否する。Receipt確定時に保存した`previous_unit_cost`を使い、後続movementがない単純ケースだけ移動平均原価を復元する。
- 検品ロスには逆movementを作成しない。Purchaseの受入実績・発注残はCANCELLED Receiptを除外して再評価する。
- 訂正は確定データの直接編集ではなく、取消後に正しい取引を新規登録する。

## ADR-027 Ticket 021: MVP正式ロール権限と業務運用ルール

- 状態: 採用
- 決定日: 2026-09-08
- ロールはADMIN、OWNER、BUYER、INPUT、REVIEWER、USERの6種類を維持する。APIの認可をPolicy / Gateの正本とし、Vueは同じ操作可否に合わせる。USERは管理業務APIを利用できない。
- 権限Matrixの要約: マスタ参照はADMIN / OWNER / BUYER / INPUT / REVIEWER、商品登録・更新はADMIN / OWNER / INPUT、原材料・仕入先登録・更新はADMIN / OWNER / BUYER（原材料更新のみINPUTも可）。PurchaseはADMIN / OWNER / BUYERが確定・取消、BUYER / INPUTが入力、ReceiptはADMIN / BUYER / INPUTが入力・確定、確定取消はADMIN / OWNER / BUYER、SaleはADMIN / OWNER / INPUTが入力、ADMIN / OWNERが確定・取消、棚卸・廃棄入力はADMIN / BUYER / INPUT、在庫調整の新規実行はADMINのみ、監査ログはADMIN / OWNER、Dashboard・分析は既存Policyの管理・確認ロールに限る。
- 確定済みデータの通常PUT/PATCH、CANCELLEDからの復活、二重確定、二重取消を許可しない。訂正はTicket 020の逆movement手続きで行う。
- Product / Ingredient / Supplierは論理無効化とし、新規取引の選択は有効データに限定する。過去取引・在庫・Recipeは外部キーと保存済みsnapshotを通じて無効化後も参照可能とする。
- Ingredientのmoving_avg_costは通常更新APIでは変更できない。ADMIN専用の`POST /api/ingredients/{ingredient}/adjust-moving-average-cost`だけが`new_cost`（小数第4位、負数不可）と必須`reason`で訂正できる。訂正は数量・StockMovement・SaleItemCostを変更せずAuditLogへ記録する。
- MVPは負在庫を許可する。Sale、Waste、InventoryAdjustmentで新規負在庫または負在庫悪化が発生する場合、理由を必須とし、before / movement / after、reason、source type / idを既存AuditLogへ記録する。
- Receipt、Sale、Waste、InventoryCount、InventoryAdjustmentの確定後取消は理由必須の逆movement方式とし、元データ・元movement・SaleItemCost snapshotを保持する。Draft取消の既存互換仕様は維持する。
- 確定系APIは既存Idempotency-Key、transaction、lockForUpdate、DB一意制約を正本とし、再送で在庫、原価、検品ロス、監査を重複作成しない。
- 未決事項: 取消の取消、部分取消、後続movementを含む遡及原価再計算、負在庫の承認閾値・通知は後続Ticketで検討する。
## ADR-028 Ticket 022: business_dateと日次運用

- 状態: 採用
- 決定日: 2026-09-08
- MVPの`business_date`はAsia/Tokyoの暦日（00:00:00以上、翌日00:00:00未満）とする。複雑な営業締め時刻は追加しない。
- 日次運用APIは既存の`DashboardService`（CONFIRMED Sale、SaleItemCost snapshot）、`InventoryDashboardService`（StockMovement合計と在庫状態）を正本として再利用する。入荷額はCONFIRMED Receiptの実受入数量、廃棄額は確定Wasteの保存済みcostを集計する。
- 日次運用は日付別のKPI、在庫警告、DRAFTの未処理件数と業務画面への導線だけを提供する。永続的な日次締めstatus、締め後編集禁止、締め解除は追加しない。
- 粗利を含むため、日次運用の権限は既存DashboardPolicy（ADMIN / OWNER / REVIEWER）に合わせる。既存のINPUT / BUYER向け在庫・仕入分析権限は変更しない。
- 未決事項: 未処理一覧のstatus別深いリンク、営業日締め、日次集計のキャッシュ、店舗別集計は後続Ticketで検討する。

## ADR-029 Ticket 023: MVP hardening（transaction・冪等性・性能・安全なエラー）

- 状態変更を伴う主要業務は既存Serviceの`DB::transaction()`境界内で、業務更新、StockMovement、原価snapshot、AuditLog、冪等性完了記録を一体として扱う。途中例外時は全体をrollbackし、元movementを削除せず逆movementで復元する。
- 複数原材料を扱う処理は原材料ID昇順で`lockForUpdate()`し、在庫数量はStockMovementのDB集約（`SUM(quantity)`）を正本とする。新たな分散lockや自動deadlock retryは追加しない。
- Idempotency-KeyのTTLは既存仕様どおり24時間とし、`idempotency:cleanup`は設定された30日より古いCOMPLETEDだけを削除する。PROCESSING、FAILED、直近のCOMPLETEDは削除しない。cleanupは通常の業務処理と分離した明示的な運用コマンドとする。
- APIの認証・認可・validation・状態競合の既存status（401 / 403 / 404 / 409 / 422）を維持し、未処理のAPI例外による500では内部stack trace、SQL、絶対パス、秘密値を返さず安全な一般メッセージを返す。CSRFを無効化しない。
- 主要集計と在庫判定は全件Eloquentロードを避けてDB集約を使う。金額・数量・原価はBCMathとdecimal文字列を正本とし、Vueの表示整形以外でJavaScript/PHP float計算を行わない。SaleItemCost等のsnapshotとStockMovement台帳は後から書き換えない。
- 本Ticketでは本格負荷試験、分散lock、Queue、集計cache、監視基盤は追加しない。PostgreSQLとSQLiteの機能回帰、固定クエリ構造の確認をMVPの性能確認とし、本番負荷試験はTicket 024以降へ引き継ぐ。

## ADR-030 Ticket 024: MVP 1.0本番構成・backup/restore・release基準

- Production DBはPostgreSQL 16とする。SQLiteは自動テスト互換用途とし、本番運用では使用しない。正式構成はDocker Compose上のNginx、Laravel PHP-FPM、Vue production assets、PostgreSQLである。
- 本番環境は`APP_ENV=production`、`APP_DEBUG=false`、設定済み`APP_KEY`、HTTPS、`SESSION_SECURE_COOKIE=true`、環境に応じた`SANCTUM_STATEFUL_DOMAINS`を必須とする。secretは`.env`またはsecret管理機構で保持し、Git・docsへ保存しない。
- 本番schema更新は空DBまたは既存DBに対する`php artisan migrate --force`を使用し、`migrate:fresh`と安易な`migrate:rollback`は使用しない。既存業務データ保持を優先し、修正はforward migrationとbackupで行う。
- PostgreSQL backupは`pg_dump -Fc`のtimestamp付きdumpを1日1回取得し、repository外の機密保存先で世代管理する。restoreは本番DBへ直接実行せず、別DBで検証後に主要テーブル件数、`SUM(stock_movements.quantity)`、売上・原価・粗利を比較する。
- `idempotency:cleanup`は30日retentionに従い1日1回実行する。Laravel Scheduler基盤は追加せず、既存cronまたは運用ジョブから明示的に起動する。
- MVP 1.0 Release Readyは、PostgreSQL migration、backup/restore、Acceptance Test、全回帰テスト、Pint、Vue build、diff check、重大既知不具合0、導入・運用・障害対応手順の全項目がPASSした場合だけ宣言する。

## ADR-031: レシピマーケット・ポイント制度の段階導入

- 状態: 暫定採用
- 決定日: 2026-09-11
- `/home/aomori/dx_vegeful/レシピマーケット資料`の企画書・基本構想書を、MVP 1.0後の拡張計画の入力資料として採用する。実装は公開基盤、コミュニティ、購入連携、ポイント台帳、高度化の順にTicket 026以降へ分割する。Ticket 025は運用可観測性・本番性能検証のままとする。
- 既存のRecipe / RecipeVersion、Sale、StockMovement、SaleItemCost、AuditLog、Idempotencyの正本と不変性を、マーケット由来の注文・ポイント連携でも維持する。公開レシピの一般公開、フォーク、購入、ポイント付与・利用・取消は、それぞれ専用の状態・権限・履歴を持たせる。
- ポイントは残高を直接更新するのではなく、`point_transactions`の増減履歴を正本とする。付与、利用、失効、取消、管理者補正を追跡し、同一売上への二重付与をtransaction、DB制約、Idempotency-Keyで防ぐ。
- 「1杯10ポイント」「1ポイント1円相当」「12か月有効」は資料の推奨案であり、会計・税務・法務・規約・不正対策の承認までは確定仕様としない。現金換金、外部送金、売上分配は初期対象外とする。
- 影響範囲: `docs/recipe-market-roadmap.md`、Ticket 026以降の要件・DB・API・Policy・Vue・販売連携・ポイント台帳・監査・テスト計画。
- 今後の確認: 公開範囲・審査、CUSTOMER / CREATORの権限分離、投稿・画像・フォークの権利、購入対象、ポイント価値・有効期限・利用上限、自己購入対策、公式商品化条件をTicket 026で承認する。

## ADR-032: Ticket 025 レシピマーケット・ポイント制度の最小実装

- レシピ取得にはポイントを使用せず、`recipe_acquisitions` は取得記録だけを保持する。レシピのポイント販売・ポイント不足による取得拒否は実装しない。
- ポイント台帳は `point_transactions` の符号付き合計を正本とし、購入ポイントは `point_rules` の `SMOOTHIE_PURCHASE` を参照する。商品の `point_eligible` が真で、売価が0円超かつ整数杯数のSaleItemだけを対象にする。匿名Saleには付与しない。
- Sale CONFIRMEDの既存トランザクション内でEARNを作成し、DRAFTでは作成しない。台帳一意制約とTicket 019のSale Idempotencyを併用し、取消時は元EARNを削除せずREVERSALを作成する。
- Sale取消で残高不足の場合は負残高を許可せず、取消を拒否して管理者対応を要求する。Reward取消は未使用ISSUEDに限りSPENDに対するREVERSALを作成し、USED後取消は許可しない。
- Reward交換だけが通常のポイント消費であり、`SMOOTHIE_FREE` はSeederで登録する。換金、外部ポイント、ユーザー間送金、ポイント購入は提供しない。

## ADR-033: Ticket 026 レシピマーケット公開基盤の要件・運用ルール

- 状態はDRAFT、PRIVATE、LINK、PUBLIC、SUSPENDED、ARCHIVEDを採用する。審査中は状態を増やさず、申請履歴で表現する。審査承認なしのPUBLIC化は許可しない。
- 公開済みRecipeVersion、Listingの材料・分量・説明・タイトル・画像は直接編集せず、変更時は新Versionまたは再審査とする。ARCHIVEDからの復活は行わず、新しいListingを作成する。
- CUSTOMER / CREATORは既存業務roleへ直ちに追加せず、既存USERを基底とするcapabilityで表現する。ADMIN / OWNER / REVIEWERの審査・停止権限と分離し、Policy / Gateを認可の正本とする。
- 投稿時に権利保有、第三者権利非侵害、店舗表示・注文・販売・サービス内宣伝の利用許諾を確認する。ただし著作権移転、報酬、フォーク、公式商品化、売上分配の法的条件は未確定で、専門家承認後の別Ticketとする。
- 画像はStorage abstractionを通した非公開領域へ保存し、JPEG / PNG / WebP、10MB、5枚、長辺4096pxを初期案とする。EXIF除去、実体検査、署名付き配信、secret・個人情報を含まないURLを後続実装の必須条件とする。
- 公開・取得・注文・販売では、Recipe、RecipeVersion、作者名、タイトル、説明、画像識別子等の表示snapshotを保持する。Ticket 025の取得記録には現時点でsnapshot列がないため、既存コードを変更せずTicket 027以降のmigration対象として明示する。
- 健康・医療効果、食品表示、景品表示、著作権・商標・肖像、退会後の権利処理は法務・食品表示・会計確認待ちであり、Ticket 026では法的適法性を確定しない。

## ADR-034: Ticket 027 レシピマーケット掲載・審査・公開Policyの実装境界

- 状態はTicket 026で採用したDRAFT、PRIVATE、LINK、PUBLIC、SUSPENDED、ARCHIVEDを実装し、申請中はListing statusへ追加せず申請履歴で表現する。
- 既存Ticket 025のPUBLISHED Listingは、公開状態を失わせないため原則PUBLICへforward migrationする。ただし審査履歴がない既存Listingを審査承認済みとは扱わず、所有者・RecipeVersion整合性に問題があるものは公開queryから除外して運営確認対象とする。
- Listing、Recipe、RecipeVersion、owner_user_idの整合性は、サーバー側のService / Policyを正本とし、可能な範囲でDB制約・一意制約でも補強する。公開済みRecipeVersionの直接編集・差替えは許可しない。
- 申請・審査履歴には申請対象RecipeVersion、申請者、審査者、結果、理由、日時を保存する。申請者本人による自分の投稿の単独承認は禁止する。承認は自動公開を意味しない。
- CUSTOMER / CREATORは既存業務roleへ直ちに追加せず、既存USERを基底とするcapability / profileで扱い、API Policy / Gateを認可の正本とする。
- LINK tokenは暗号学的乱数から生成し、DBにはhashのみ保存する。再発行時は旧tokenを無効化し、token平文をログ・AuditLog・エラー応答へ出力しない。
- 申請、審査、公開、停止、再公開等は行ロック、状態再確認、Idempotency-Key、AuditLogを組み合わせ、業務更新と監査記録を同一transactionへ含める。
- `docs/recipe-market-roadmap.md`をPhase 02の正式ロードマップとして追加した。以後は本書、各Ticket指示書、ADRを入力資料とし、矛盾が判明した場合は重要事項を独断で確定せず差分を再確認する。
- 法務・食品表示・画像・退会後の権利処理、フォーク、報酬・売上分配は本Ticketで確定せず、Ticket 028以降または別Ticketへ引き継ぐ。

## ADR-035: Ticket 028 権利同意・通報・停止・異議申立ての実装境界

- Ticket 028はTicket 027のListing状態・審査・Policyを前提に、権利同意、公開プロフィール、作者無効化、通報、停止、異議申立ての履歴と運用APIを実装対象とする。画像処理は029、取得・注文・販売snapshotは030へ委譲する。
- 権利同意は対象Listing、RecipeVersion、同意version、同意者、日時を記録する。著作権移転、利用許諾の法的最終文言、報酬・売上分配、フォーク・公式商品化は承認まで確定しない。
- 通報受付だけで自動停止せず、権利侵害、食品安全、明確な規約違反等の根拠と許可された運用者の判断を必要とする。停止・異議申立て・再公開は履歴、AuditLog、Idempotency、transactionで追跡する。
- 公開プロフィールは表示名、紹介文、アイコン識別子、公開レシピ数を最小項目とし、login ID、連絡先、内部User ID、token、監査内部情報を公開しない。
- 作者無効化後は新規公開・取得を停止するが、既存の取得・確定取引・監査を物理削除しない。過去の表示snapshot追加はTicket 030の責務とする。
- `docs/recipe-market-roadmap.md`をPhase 02の正式ロードマップとして参照する。ロードマップとTicket 028の未決事項に矛盾がある場合は、承認記録を更新してから実装する。
# ADR-031: 仕入先×原材料で発注条件を管理する

- 論点: CASE/EACH、ケース入数、最小発注数、発注刻み、1.5日設定をどのマスタに保持するか。
- 決定: `supplier_ingredient_order_settings` で仕入先×原材料ごとに管理し、同一組合せをUNIQUEとする。
- 理由: 同じ原材料でも仕入先ごとに荷姿、入数、最小ロットが異なるため、Ingredientへ直接保持すると表現できない。
- 制約: CASEは正の`units_per_case`を必須とし、EACHはNULLとする。数量と対象日数は正数、数値計算はdecimal文字列とする。
- 影響: Ticket 032の推奨量丸め、Ticket 033のFAX帳票表示、Ticket 034の直接買付単位が本設定を参照する。
- 代替案: ingredientsへ発注条件を直接追加する案は、複数仕入先に対応できないため採用しない。

## ADR-037: Ticket 035〜039 スマホ注文・決済・店舗運用の実装順

- 状態: 暂定採用
- 決定日: 2026-10-03
- 上位設計 Ver.1.2第13章のF20〜F23を、035 仮注文・snapshot、036 決済抽象化・Mock Webhook、037 Sale確定・調理、038 取消・全額返金・照合、039 運用コンソールの順で実装する。
- 商品の`selling_price`は税込売価の正本とし、注文時のProductとRecipeVersionの組合せをsnapshot保存する。計算はBCMathのみを使う。
- 実決済事業者、部分返金、外部通知、アレルゲンマスタ、個人情報の新規収集は承認待ちとし、独断で実装しない。
- 注文は決済前にStockMovementを作成せず、決済後のSale変換は既存販売確定のtransaction・原価snapshot・逆仕訳を再利用する。

## ADR-038: Ticket 040 Phase 03の公開コミュニティと需要予測の境界

- 状態: 暂定採用
- 決定日: 2026-10-04
- 公開検索は`recipe_market_listings`のPUBLIC、ACTIVE作者/Profile、対象RecipeVersionのAPPROVED審査を必須とする。LINKは検索対象外。公開画像はREADYのみとし、READY画像のないListingは詳細の画像配列を空で返すが、検索結果自体は非表示にしない。公開読取は未認証にも許可する。
- 評価は1〜5の整数、Listing×Userで1件、自作評価禁止、論理取消とする。お気に入りは評価と独立した冪等操作とする。平均値はDB numeric / BCMathを使い、binary floatを正本にしない。
- コメントは単階層、表示/本人非表示/運営非表示を状態で保持し、更新前本文を履歴へ保存する。本人編集期間は24時間を初期値とし、運営非表示は理由とAuditLogを必須とする。
- 予測単位は店舗×商品×JST業務日。販売実績はCONFIRMEDかつ非CANCELLEDの`sales` / `sale_items`、在庫は`stock_movements`をそれぞれ正本とし、0需要と欠損は区別する。
- 初期予測ルールは同曜日の直近8有効日の中央値、最低4日、係数未登録=1.0000とし、ルール版、参照期間、入力、係数、丸め前後をsnapshotする。係数値、異常値、業務日切替、許容誤差は承認待ちで、変更は新ルール版で行う。
- 発注推奨は既存の推奨→担当者修正→承認→Purchase/FAXを維持する。商品予測→材料需要の変換は実行時の有効RecipeVersionと材料量をsnapshotし、予測不可時は理由付きで旧方式/手入力へFallbackする。自動発注は行わない。
- 詳細な正本、個人情報境界、migration順序、テスト方針、承認待ちは`docs/phase03-roadmap.md`を正本とする。
# ADR-040: forkインセンティブ・手動票・再購入票の台帳境界

- 状態: 暫定採用
- 決定日: 2026-10-15
- 決定: 既存`point_transactions`をポイント正本として維持し、有料forkは取得者-5／直接元作者+5、無料forkは台帳0件、手動票は投票者-1／通常作者+1（無料作者0）、再購入自動票はポイント台帳更新なしとする。対になる台帳は`operation_id`と`ledger_role`で識別する。
- 購入完了: `customer_orders.COMPLETED`遷移だけを完了入口とし、同一ユーザー・同一Listingの初回は0票、2回目以降は注文ごとに1票とする。同一注文の数量は票数へ影響させない。
- 保留: 無料化の暦月・停止期間、部分返金・後日取消の票再判定、本人fork、停止・退会作者、ランキング初期表示は未決のまま本番自動処理を追加しない。
- 影響範囲: point_transactions、recipe_market_listings、customer_order_items、fork／票イベント／購入系列テーブル、モバイルレシピ詳細・ポイント表示。
