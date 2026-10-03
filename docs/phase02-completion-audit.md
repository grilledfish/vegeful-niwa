# Phase 02 完了監査

監査日: 2026-10-03

## 対象範囲

- 既存レシピマーケット基盤: Ticket 025〜030
- 買付・発注支援: Ticket 031〜034

Ticket 025〜030は既存の正式ロードマップで実装・回帰検証済みと記録されている。本監査では追加したTicket 031〜034と既存機能の回帰を最終判定対象とする。

## 要件・証拠マトリクス

| 要件 | 実装証拠 | 自動テスト | 現在の判定 |
|---|---|---|---|
| CASE/EACH、ケース入数、最小量、発注刻み、1.5日 | order settings migration / Model / API / UI | `Ticket031OrderSettingTest` | 実装済み・実行待ち |
| POSなしの夕方在庫入力 | OrderRecommendation API / UI | `Ticket032OrderRecommendationTest` | 実装済み・実行待ち |
| 曜日・天気・1.5日分・未入荷量 | OrderRecommendationService / snapshot | `Ticket032OrderRecommendationTest` | 実装済み・実行待ち |
| 推奨→修正→差異理由→承認 | OrderRecommendationService / Policy / AuditLog | `Ticket032OrderRecommendationTest` | 実装済み・実行待ち |
| CASE/EACHの丸めと確定量制約 | decimal/bcmath計算、Service再検証 | `Ticket032OrderRecommendationTest` | 実装済み・実行待ち |
| FAX用発注書、再出力、送信済み | PurchaseFaxDocument / Blade帳票 / UI | `Ticket033PurchaseFaxDocumentTest` | 実装済み・実行待ち |
| FAX再出力で発注・在庫を増やさない | PurchaseごとのUNIQUE、snapshot再利用 | `Ticket033PurchaseFaxDocumentTest` | 実装済み・実行待ち |
| 事前発注なしの直接買付 | DirectPurchase API / UI | `Ticket034DirectPurchaseTest` | 実装済み・実行待ち |
| 直接買付の在庫・移動平均原価連携 | 既存ReceiptServiceを同一transactionで再利用 | `Ticket034DirectPurchaseTest` | 実装済み・実行待ち |
| 通常発注/直接買付の分離集計 | ProcurementDashboardService / UI | `Ticket034DirectPurchaseTest` | 実装済み・実行待ち |
| 未入力・承認待ち・FAX未送信・入荷遅延・未計上アラート | ProcurementDashboardService / UI | `Ticket034DirectPurchaseTest` | 実装済み・実行待ち |
| 権限と監査 | Policy / Gate / AuditLog | Ticket 031〜034専用テスト | 実装済み・実行待ち |
| 二重処理防止 | DB UNIQUE / row lock / Idempotency-Key | Ticket 032〜034専用テスト | 実装済み・実行待ち |
| Vueビルド | Vite production build | `npm run build` | 成功 |
| 空白・パッチ整合性 | Git diff | `git diff --check` | 成功 |

## 完了前に必要な実行証拠

1. SQLiteのmigrationとTicket 031〜034専用Feature Test。
2. PostgreSQLのmigrationとTicket 031〜034専用Feature Test。
3. PostgreSQLの既存全テスト。
4. SQLiteの既存全テスト。
5. `./vendor/bin/pint --test`。
6. 実行結果による修正と、ロードマップ/実装ログの完了更新。
7. 書き込み可能な正式リポジトリへの差分反映。

## 環境制約

現在の作業環境はホストにPHP実行ファイルがなく、Docker socketもサンドボックスで接続を拒否される。Node.jsは利用でき、`npm run build`は実行済みである。したがって現時点でPhase 02を完了扱いしない。
