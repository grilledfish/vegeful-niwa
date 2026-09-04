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
