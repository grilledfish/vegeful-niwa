# Phase 03 実装ロードマップ

## 境界と正本

Phase 03はTicket 025〜039の公開Listing、取得・販売snapshot、販売、発注推奨を拡張する。既存の販売、在庫、原価、取得snapshot、発注承認/FAX/直接買付の正本と状態遷移は変更しない。

| 領域 | 正本 | Phase 03の扱い |
|---|---|---|
| 公開Listing | `recipe_market_listings`、`recipe_market_reviews` | PUBLIC、ACTIVE作者、現行版APPROVEDを必須とする |
| 画像 | `recipe_market_images` | READYの公開識別子だけを公開し、storage keyは返さない |
| 作者公開情報 | `recipe_market_profiles` | ACTIVEの公開項目だけを返す |
| 取得/販売 | `recipe_acquisitions.market_snapshot`、`sale_items.market_snapshot` | 後日のListing・評価・コメント変更で書き換えない |
| 販売実績 | `sales`、`sale_items` | CONFIRMEDかつ非CANCELLEDを`business_date`相当のJST半開区間で集計する |
| 在庫 | `stock_movements` | 予測実績と混同しない |
| 発注判断 | `order_recommendations`と明細、関連Purchase | 予測は候補入力に限定し、修正理由・承認を維持する |

ログインID、email、内部User ID、storage key、原価、粗利、仕入単価は公開Resourceの対象外とする。公開読取は未認証にも許可するが、取得、評価、コメント、通報は認証を必須とする。

## 状態と権限

- Listingは既存のDRAFT / PRIVATE / LINK / PUBLIC / SUSPENDED / ARCHIVEDを維持する。LINKは検索対象外。legacy `PUBLISHED`は移行互換のみとし、新規書込みに使わない。
- 公開可否はListing、作者User/Profile、審査版、画像検査状態の積で判定する。停止・アーカイブ後は一覧、詳細、画像配信のすべてから除外する。
- 公開検索は読取専用。本人操作はUSER/ACTIVEと所有者Policy、運営操作はADMIN/OWNER等の既存Policyで保護する。
- 評価、コメント、通報、予測、誤差評価は物理削除せず、状態と履歴を残す。

## 決定済みの初期ルール

- 評価は1〜5の整数。Listing×Userで最大1件とし、自作評価は禁止する。取消は論理状態変更とする。
- お気に入りと評価は独立して冪等操作できる。平均はdecimalで小数第2位まで返す。
- コメントはVISIBLE / HIDDEN_BY_AUTHOR / HIDDEN_BY_MODERATORで管理し、更新前本文を履歴保存する。本人編集は投稿後24時間に制限する。
- 予測単位は「店舗×商品×業務日」。商品予測から材料への変換は「商品予測数×実行時の有効レシピ版材料量」とし、版と材料量をsnapshotする。
- 業務日はJST 00:00以上、翌日00:00未満。欠損日は0需要に変換しない。初期予測は同曜日の直近8有効日の中央値を基礎とし、4日未満は予測不可とする。
- 初期補正は承認済みの係数表のみとし、天候、気温帯、イベント、特売ごとの係数、適用順、ルール版をsnapshotする。係数未登録は1.0000とする。
- 予測の表示は小数第3位、発注変換は既存CASE/EACH・発注刻みの切上げに委ね、表示丸めと分離する。

## 承認待ち事項

以下は初期値をルール版で明示し、運用承認後は過去結果を上書きせず新バージョンで変更する。

- 店舗ごとの営業日・休業日マスタと、00:00以外の業務日切替時刻。
- 同曜日8日、最低4日、中央値、異常値除外基準、新商品の手入力Fallback。
- 天候・気温・イベント・特売係数の値と適用順、予測精度の業務上の許容誤差。
- コメント編集可能時間24時間、運営非表示基準、異議申立てとの連携。

## migrationとテストの順序

1. Ticket 041: 検索用tagを追加し、既存公開query/Resourceを強化する。
2. Ticket 042: favorite/ratingとListing×User UNIQUEを追加する。
3. Ticket 043: comment、edit history、comment report/actionを追加する。
4. Ticket 044: store×business_date×FORECAST/ACTUALの需要要因を追加する。
5. Ticket 045: 再構築可能な日別実績派生表を追加する。
6. Ticket 046: ルール版、予測実行、明細snapshotを追加する。
7. Ticket 047: 人の採用/修正値と誤差評価履歴を追加する。
8. Ticket 048: OrderRecommendationへ予測参照と変換snapshot、日次job履歴を追加する。

各TicketでPostgreSQL/SQLiteの専用Feature Test、Policy拒否、DB制約、decimal境界、snapshot不変性を確認し、最終Ticketで全回帰とVue production buildを実行する。
