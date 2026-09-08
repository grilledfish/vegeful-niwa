# MVP 1.0 Release Checklist

## Application

- [ ] `APP_ENV=production`
- [ ] `APP_DEBUG=false`
- [ ] APP_KEY設定済み
- [ ] 本番secretがGit・docsに存在しない
- [ ] HTTPSのAPP_URL / Sanctum / secure cookie設定
- [ ] `npm run build`成功、production asset配置済み

## Database / backup

- [ ] Production DBはPostgreSQL 16
- [ ] 空DBへ`php artisan migrate --force`成功
- [ ] 本番で`migrate:fresh`を使用しない
- [ ] Seederがテストユーザー・危険なpasswordを本番作成しない
- [ ] pg_dump backup成功
- [ ] 別DBへのrestore成功
- [ ] 主要件数、StockMovement、売上・原価・粗利一致

## Security / business

- [ ] Authentication / Policy / CSRF確認
- [ ] 500応答が内部情報を漏らさない
- [ ] Purchase / Receipt / Inspection Loss / Inventory / Sale / Waste / Count / Adjustment確認
- [ ] Reversal、AuditLog、Idempotency確認
- [ ] SnapshotとStockMovement台帳を維持

## Quality / operations

- [ ] PostgreSQL全テスト
- [ ] SQLite全テスト
- [ ] Ticket 024 Acceptance Test
- [ ] Pint
- [ ] npm build
- [ ] git diff --check
- [ ] 重大既知不具合0
- [ ] deployment / operations / troubleshooting確認
- [ ] idempotency cleanupを日次運用へ登録
- [ ] container、Laravel log、PostgreSQL、backup結果の確認担当を決定

## 判定

全項目がPASSした場合だけ`MVP 1.0 RELEASE READY`とする。未達がある場合は`MVP 1.0 NOT READY`とし、blocking issueを記録する。
