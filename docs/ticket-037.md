# Ticket 037: 注文の販売確定・店舗受付・調理状態

Ticket 036のPAID注文を、既存SaleServiceの原価snapshot・StockMovement正本を再利用して1回だけSaleへ変換する。店舗はPAID→ACCEPTED→PREPARING→READY→COMPLETEDのみ更新可能。状態変更は楽観ロック、Idempotency-Key、AuditLogを必須とし、未決済調理と二重在庫払出を防ぐ。
