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
