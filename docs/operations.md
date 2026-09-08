# MVP 1.0 店舗運用手順

## 権限

ADMINは管理領域全般、OWNERは主要業務・分析・監査参照、BUYERは仕入・入荷、INPUTは日常入力、REVIEWERは参照・確認、USERは管理業務API不可とする。詳細は[decisions.md](decisions.md)のADR-027を正本とする。

## 一日の流れ

1. ログイン後、Daily Operationsで未処理、負在庫、在庫警告を確認する。
2. Ingredient、Product、Supplier、Recipeを確認し、Reorder Suggestionから必要なPurchaseを作成・発注する。
3. 入荷時にReceiptを作成し、実受入数量と検品ロス・理由を入力して確定する。部分入荷は残数量を確認して追加Receiptを登録する。
4. 営業中はSaleを入力・確定する。負在庫になる場合は理由を入力する。
5. 廃棄はWasteへ入力し、在庫と確定時原価を確認する。
6. 閉店前にInventoryCountを確定し、差異を確認する。強制的な在庫調整はADMINが理由を入力して実行する。
7. 誤処理は通常編集せず、対象状態と後続movementを確認したうえで正式な取消・逆movementを実行する。取消理由は必須。
8. 営業後にDaily Operations、Inventory Dashboard、Sales Dashboard、Purchase Analysisで売上・原価・粗利・入荷・廃棄・在庫警告・未処理を確認する。

## 再送・二重操作

確定・取消・在庫調整はIdempotency-Keyで保護される。同じ操作の通信切断後は同じ画面操作を再試行できるが、別payloadで同じキーを使わない。送信中に連打せず、409の場合は既に処理済みか現在状態で操作不可かを確認する。

## 記録

重要操作はAuditLogで操作者・時刻・対象・変更内容を追跡する。AuditLog、SaleItemCost、StockMovementの履歴を直接編集・削除しない。
