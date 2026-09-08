# MVP 1.0 障害対応

## 最初の確認

利用者、発生時刻、画面、対象伝票番号、操作内容、HTTP statusを記録する。password、token、Authorization headerをログや報告へコピーしない。`docker compose ps`、Laravel log、PostgreSQL状態、Nginx状態、直近backupを確認する。

## HTTPエラー

- 401: 再ログインし、session cookieとHTTPSを確認する。
- 403: ロールとPolicy上の操作可否を確認する。権限回避を試みない。
- 409: 既に確定・取消済み、後続movementあり、同時更新などの可能性がある。再入力せず対象状態とAuditLogを確認する。
- 422: 入力値、数量、理由、active master、business_dateを修正する。
- 500: 連打・無闇な再送をせず、時刻と対象を記録してLaravel logを確認し、管理者へ連絡する。APIは内部stack traceを返さない。
- network error / 画面未表示: Web、Nginx、app、DBのcontainer状態とブラウザ再読み込みを確認する。

## 操作別

- 二重クリック・通信切断: 同じ確定／取消操作を同じIdempotency-Keyで一度だけ再試行する。
- 誤操作: 確定後の通常編集をせず、正式な取消・訂正手続きを使う。
- 負在庫: Daily OperationsとInventory Dashboardで対象Ingredient、理由、AuditLogを確認する。
- login不可: ACTIVEユーザー、password、HTTPS、Sanctum stateful domain、session設定を確認する。

## インフラ

container停止時は`docker compose ps`と`docker compose logs --tail=200 app nginx db`を確認し、無関係なデータ削除や`migrate:fresh`を実行しない。DB障害時はアプリを連打せず、PostgreSQLの状態とbackupを管理者が確認する。

## backup失敗

終了status、保存先容量、DB接続、dumpファイルサイズを確認する。成功が確認できるまで古いbackupを削除しない。restoreは本番DBではなく別の空DBで検証する。
