# forkインセンティブ検証記録

更新日: 2026-10-15

| 対象 | コマンド | 結果 |
| --- | --- | --- |
| 基準環境 | `docker compose ps` | 初回はDocker停止。Docker Desktop起動後に実行環境を構築 |
| Flutter基準 | `flutter --version` | ホストのFlutter 3.29.2 x64は異常終了。代替として固定版3.35.4コンテナを使用 |
| PostgreSQL migration | `docker compose exec app php artisan migrate:fresh --seed --force` | 成功。2026-10-15 migrationを含む全migration成功 |
| 専用Feature | `php artisan test --compact tests/Feature/RecipeMarketForkIncentiveTest.php` | 4 tests / 38 assertions 成功（fork先DRAFT編集・公開元不変を含む） |
| 関連回帰 | Point、snapshot、order、payment、fulfillment、reactionの7ファイル | 18 tests / 169 assertions 成功 |
| 全PHP回帰 | `docker compose exec app php artisan test --compact` | 328 tests / 1820 assertions 成功 |
| Pint | 変更PHPファイルを`./vendor/bin/pint --format agent` | 成功、migration 1ファイルを整形 |
| Vue build | `docker compose exec node npm run build` | 成功、33 modules transformed |
| Flutter format/analyze/test | Flutter 3.35.4コンテナで`dart format lib test && flutter analyze && flutter test` | format成功、analyze 0 issues、全14 tests成功（fork先編集・公開元不変を含む） |
| fork編集Widget回帰 | 全3サンプルでレシピ名と最下部材料名を編集して保存 | 3 tests成功。保存ボタンをスクロール領域へ移し、iOSキーボード表示時も下部入力欄へ到達可能 |
| iPhone Simulator | iPhone 18 Pro / iOS 27.0でforkから「取得済み」→「レシピを編集」を操作 | fork済みカード、編集導線、名称・説明・4材料、追加・削除・保存操作を表示できることを確認 |
| マーケットプロフィールAPI | `php artisan test --filter=RecipeMarketProfileTest` | 2 tests / 14 assertions成功。未登録、DB登録、本人取得、非公開項目除外、必須検証を確認 |
| Laravel全回帰 | `docker compose exec app php artisan test` | 333 tests / 1850 assertions成功 |
| FlutterプロフィールRepository | `flutter test` | 追加2 tests成功。全体では既存fork編集Widget testがFlutter SDKのshader互換エラーで1件失敗（ロジック失敗ではない） |
| Flutter静的解析 | `flutter analyze` | 0 issues |
| アカウント情報API | `php artisan test --filter=AccountProfileTest` | 3 tests / 16 assertions成功。登録・更新、入力検証、認証境界を確認 |
| プロフィールRepository | 対象Flutter test 2ファイル | 4 tests成功。非公開アカウント情報と公開マーケットプロフィールの保存を確認 |

## 受入対応

- I01/I02/I04/I05: 有料・無料fork、直接作者付与、冪等再送を専用Feature Testで確認。
- I06: 無料レシピ手動票の-1/0、票+1、お気に入り、再投票拒否を確認。
- I07/I08: 初回0、2回目以降各1、同一注文数量非依存、票によるポイント台帳更新なしをService Testで確認。
- fork編集: fork先がMYレシピのDRAFT版であること、名称・材料を編集できること、公開元の材料が変わらないことを確認。
- I09/I11: 部分返金・後日取消、無料移行暦計算、ランキングは未決事項のため未実装。

