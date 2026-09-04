# AGENTS.md

このリポジトリで作業する Codex は、作業開始前に必ず以下を読むこと。

1. CODEX_INSTRUCTIONS.md
2. docs/decisions.md
3. docs/implementation-log.md
4. 対象 Ticket の指示書
5. 関連する既存コードとテスト

## プロジェクト構成

リポジトリルート:
~/projects/vegeful-niwa

Laravel:
~/projects/vegeful-niwa/src

Docker Compose を使用する。

主要サービス:
- app
- nginx
- db
- node

## 実行ルール

Laravel コマンド:
docker compose exec app php artisan ...

PHP テスト:
docker compose exec app php artisan test

Pint:
docker compose exec app ./vendor/bin/pint

Node / Vue:
docker compose exec node npm ...

Build:
docker compose exec node npm run build

## Git運用

作業開始前に必ず確認する。

git status
git log --oneline -6

既存の未コミット変更を勝手に削除しない。

以下はユーザーから明示的な指示があるまで行わない。

- git commit
- git push
- git reset --hard
- git clean
- force push

実装完了時は必ず以下を報告する。

- 変更ファイル
- migration
- 実装内容
- 追加・変更したテスト
- php artisan test 結果
- Pint 結果
- npm run build 結果
- git diff --check 結果
- git status

## 実装方針

詳細仕様は CODEX_INSTRUCTIONS.md と上位設計書を優先する。

特に以下を独断で変更しない。

- 在庫評価
- 原価計算
- 金額・数量の丸め
- 権限
- 取消
- 監査
- 決済
- データ削除
- 外部連携

仕様にない軽微な補完は docs/decisions.md に記録する。

重要事項で仕様が不明な場合は、勝手に確定しない。

## 作業開始時

必ず現在の実装状況を確認する。

- git status
- git log --oneline -6
- docs/implementation-log.md
- docs/decisions.md
- 対象 Ticket

既存テストの意図を確認してから変更する。

## 作業完了時

最低限以下を実行する。

docker compose exec app php artisan test
docker compose exec app ./vendor/bin/pint
docker compose exec node npm run build
git diff --check
git status

失敗した場合は、成功したように報告しない。
