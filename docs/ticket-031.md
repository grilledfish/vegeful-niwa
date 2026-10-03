# Ticket 031: 発注条件・ケース/個数単位

## 目的

商品と仕入先の組合せごとに、ケースまたは個数の発注条件を管理する。POSは前提としない。

## 実装範囲

- `supplier_ingredient_order_settings` または同等テーブル。
- 仕入先、原材料、発注単位 `CASE/EACH`、ケース入数、最小発注量、発注刻み、需要対象日数、有効状態を管理する。
- 需要対象日数の初期値は `1.500`とする。
- 数量は `numeric(14,3)` 相当で扱い、float計算を禁止する。
- BUYER/OWNER/ADMINのみ更新可能とし、変更は監査ログへ記録する。
- API Resource、FormRequest、Policy、Feature Testを追加する。

## 対象外

- 発注推奨の計算、FAX帳票、直接買付。

## 受入条件

- 同じ仕入先と原材料の有効設定が重複しない。
- CASE時はケース入数が0より大きい。
- EACHとCASEの単位変換がdecimal文字列で再現できる。
- 一般USERの更新を拒否する。
