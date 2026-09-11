# Ticket 025: MVP 1.1 運用可観測性・本番性能検証

Ticket 024後の運用基盤整備を対象とする。レシピマーケット・ポイント制度の実装は対象外とし、詳細な後続工程は[recipe-market-roadmap.md](recipe-market-roadmap.md)のTicket 026以降で扱う。

## 対象

- 本番相当データ量・同時利用を想定した性能基準、測定手順、結果記録。
- `/up`、Nginx、Laravel/PHP-FPM、PostgreSQL、production asset、ログ、ディスク容量の監視・切り分け手順。
- `pg_dump -Fc`の定期取得、別DBへのrestore検証、主要件数・在庫・売上・原価・粗利の比較。
- `idempotency:cleanup`の日次運用、backup失敗、DB接続失敗、500継続、集計値疑義などの障害対応手順。

## 制約

- 在庫評価、移動平均原価、金額・数量の丸め、SaleItemCost、StockMovement、既存の監査・冪等性・取消仕様を変更しない。
- 取消の取消、部分取消、遡及原価再計算、負在庫承認、店舗別集計、Redis、Queue、分散lock、APM、集計cacheは対象外とする。
- 外部監視・通知サービスは、導入先、secret管理、費用、保存期間、停止手順を確定した場合のみ追加する。
- 既存の未コミット変更を削除せず、`git commit`、`git push`、`git reset --hard`、`git clean`を実行しない。

## 受入条件

- [ ] 性能測定の対象、データ量、同時数、p50 / p95 / p99、成功率、しきい値、未達項目が記録されている。
- [ ] `/up`、各コンテナ、DB、ログ、ディスク、backup成否の確認手順がある。
- [ ] backup取得、保存先保護、別DBrestore、整合性比較、失敗時対応が実行可能である。
- [ ] `idempotency:cleanup`の日次運用と再実行手順がある。
- [ ] 秘密情報、個人情報、カード情報、内部エラー詳細が測定結果・ログ・通知・成果物へ保存されていない。
- [ ] PostgreSQL / SQLiteの全テスト、Pint、`npm run build`、`git diff --check`が成功している。

性能未達時は成功扱いにせず、`MVP 1.1 NOT READY`、ボトルネック、暫定回避策、後続Ticketを記録する。
