# MVP 1.0 導入・デプロイ手順

## 前提

正式構成は Nginx、Laravel PHP-FPM、Vue production assets、PostgreSQL 16、Docker Compose とする。公開環境はHTTPSを前提とし、SQLiteは自動テスト互換用途だけで使用する。

本番用の`.env`はリポジトリ外で管理し、実際のパスワード・APP_KEY・証明書情報をGitやドキュメントへ記載しない。

## 初期導入

1. リリース済みソースを配置し、`src/.env.example`を`src/.env`へコピーする。
2. `APP_ENV=production`、`APP_DEBUG=false`、HTTPSの`APP_URL`、PostgreSQL接続情報、`SANCTUM_STATEFUL_DOMAINS`、`SESSION_SECURE_COOKIE=true`を設定する。
3. `APP_KEY`を未設定のまま起動しない。新規環境では`docker compose exec app php artisan key:generate --force`を実行する。
4. 本番用DBを作成し、`docker compose up -d`、`docker compose ps`で全containerを確認する。
5. 初回のみ`docker compose exec app php artisan migrate --force`を実行する。`migrate:fresh`は本番で使用しない。
6. `AdminUserSeeder`はlocal環境限定であり、本番DBへテストユーザーや初期passwordを自動作成しない。最初のADMINは、管理された一時local導入環境で`SEED_ADMIN_LOGIN_ID`、`SEED_ADMIN_PASSWORD`を設定してseedするか、別途安全な管理作業で作成する。passwordは導入後に更新し、値を保存しない。
7. `docker compose exec node npm ci`後、`docker compose exec node npm run build`でproduction assetを生成する。開発serverは本番で使用しない。
8. `docker compose exec app php artisan optimize:clear`を実行し、設定を確認後、必要に応じて`config:cache`、`route:cache`、`view:cache`を実行する。
9. `GET /up`、Web画面、login API、DB接続、ADMINログインを確認する。

## 更新・rollback

更新前に必ずbackupを取得する。migrationはforward-onlyを基本とし、本番で`migrate:rollback`を標準手順にしない。更新失敗時は旧image/sourceへ戻し、DBはbackupと追加forward migrationで復旧する。

## 書込権限

コンテナ実行ユーザーが`src/storage`と`src/bootstrap/cache`へ書き込めることを確認する。Nginxの公開rootは`src/public`だけであり、`.env`、`vendor`、`storage`を公開しない。

## 日次運用補助

`docker compose exec app php artisan idempotency:cleanup`を1日1回実行する。30日より古いCOMPLETEDだけが削除対象で、処理中・失敗・直近データは保持される。
