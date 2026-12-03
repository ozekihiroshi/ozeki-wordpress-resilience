# 単一方式・純粋時点評価：既存AWS試験サイトの実S3一巡

2026-12-03。前段の軽量試験とは別に、既存の `test-web.community-energy.jp` → 実S3 → `backup-web.community-energy.jp` を使用した。**通常登録24/24件の内容照合、復旧後の利用・編集・再保存まで合格**。

## ソースと変更範囲

軽量試験run-7で合格した `release-readiness/pure-reference-dm-20261203/product` のエントリーポイント・src・toolsを試験サイトへ配備し、既存外部実行器のsrc/toolsも揃えた。旧コードは今回専用の非公開作業領域へ控えた。既存vendorは使用し、ZIPは作成・上書きしていない。

この実S3確認にmain先行マージは不要。main・実作業ブランチの製品コード・研究側の未コミット変更は変更していない。画面上の版表記は0.3.6だが、提出済み0.3.6そのものではなく検証用開発コピー。識別は `D:/workspace/wp-rescue/release-readiness/dm-single-path-20261203/source-hashes.json` による。

以前から許可された試験サイクルに従い、両試験サイトの投稿・試験ユーザーを通常削除で整理し、ソフトウェアと準備済み管理者を維持した。旧実行記録・設定は非公開の `*-prior-execution.json` に控えてから今回の記録を開始した。本番community、既存のS3原本・履歴・ZIP・タグは変更していない。

## 固定手順

1. 既存コンテナの接続先URLを照合し、試験サイトだけを開始状態へ戻す。
2. 通常の管理画面から保存先・役割を設定し、会員用ページの古い指定を通常設定で解除する。
3. test-webで初回保存を確定し、明示的に保護開始する。
4. 通常HTTP管理操作・RESTでページ、画像、Markdown、表、フォーム、会員、ACF、案内リンク、問い合わせ受信を作成する。
5. 各段階で実S3確定件数・参照チェック・未完了を確認する。
6. backup-webで非公開条件を確認して同じ確定参照を予約し、外部実行器で通常登録・新IDへの参照接続・内容照合を行う。
7. 通常画面で資料と受信を閲覧し、会員の標準パスワード再設定・ログイン・閲覧制限、管理者編集・再保存を確認する。

旧試験に残っていたモード選択・旧初回保存入口は実行せず、現行の `ozeki_resilience_settings` / `ozeki_resilience_construction` へ試験手順を更新した。試験に合わせた製品コード修正、参照対応表の注入、内部メタの補正は行っていない。

## 保存先・実行環境

- バケット：`ceri-link-resilience-lock-lab-121426368082`
- 今回専用prefix：`sites/test-web/cycles/single-path-20261203/`
- 保存側：既存 `dm-test-web`。保護オン、保持日数0、自動削除オフ。
- 復旧側：既存 `dm-community-recovery-php`。recovery役割、保護オフ、読取り専用認証を継続。
- Webコンテナの既存上限は変更なし：保存側メモリ384MiB（memory+swap768MiB）、復旧側320MiB（追加swapなし）。外部ランナーは既存 `owrsim.slice` に収容。
- 新しいコンテナ・DB・IAMロールは作成していない。認証更新タイマーの成功、MySQLと両Webサービスの稼働を確認。
- メールの外部送信を抑止。CF7は通常の追加設定 `skip_mail: on` を使い、受信登録を実行。パスワード再設定メールは既存の試験用捕捉からリンクを使用し、外部配送はしない。
- 対応プラグイン：Markdown Documents 0.1.3、TablePress 3.4.1、CF7 6.2.5、Flamingo 2.6.4、WP-Members 3.5.8.3、ACF 6.8.11。両サイトで一致。軽量試験のACF 6.8.10とは異なるため、同一配布物の試験とは扱わない。

## 結果

| 確認 | 結果 |
| --- | --- |
| 初回保存 | 実S3へ確定、約3.78秒 |
| 通常操作の保存 | 20/20操作が実S3に確定。参照レビューcomplete、pending0、gapなし |
| 再構築 | 初回保存の登録4件＋操作20件＝24/24登録・照合済み |
| 未完了 | 未実行・結果不明・不一致・照合エラー・照合待ちはすべて0 |
| 再構築所要時間 | 173.01秒、実行器終了コード0 |
| 原文・素材・参照 | ページ内の新Markdown ID・表ID、画像URLを確認。画像のバイト列も一致 |
| CF7/Flamingo | 通常フォーム表示、受信内容の閲覧。保存元・確定記録・復旧先のfields/subject一致 |
| 会員 | 標準パスワード再設定→ログイン→資料閲覧に成功。非会員には本文・表を表示しない |
| 定義・閲覧条件 | 会員ページ指定・項目・会社名、ACF定義と値、ページ制限を確認 |
| 編集・再保存 | ページ追記、Markdown・表・CF7・ACFの通常保存が成立。保存後も会員/非会員の境界を維持 |
| 非公開維持 | 両サイトのトップ・REST・uploadsパスへの認証なしHTTPは401 |

ページ、素材、会員、案内リンク、受信の5段階の作成・保存確認は合計約119.49秒（各段階16.40 / 27.39 / 39.82 / 21.28 / 14.60秒）。初期設定・配備・人による確認待ち時間は含めない。

最終ジョブ表示は `registered_pending_use_check`。この試験で利用確認したことを記録したが、自動公開や管理者承認の代行はしていない。両サイトのBasic認証は維持している。

## 確認範囲と次の境界

今回は通常HTTP管理画面・REST・読取りAPIによる自動試験であり、JavaScriptを実行する実ブラウザ操作の全確認ではない。backup-webでの再保存はWordPress上の通常保存。読取り専用権限を変更してS3へ再保存したり、実S3の第三世代まで再構築したりはしていない。S3なしの再保存・再再構築は前段run-7で別途合格している。

今回の結果でmainへの取り込みや公開候補作成まで完了したとは扱わない。申請とメール返信は保留。実作業ブランチへの整理・取り込み、CI、配布物・文書の整合は別作業。

## 証跡・再利用

ローカル：`D:/workspace/wp-rescue/release-readiness/dm-single-path-20261203/`

- `final-summary.json`：全体合格、件数、利用確認、所要時間、非公開応答。
- `fixed-source-audit.json` / `fixed-target-audit.json`：保存先・保護状態・ソフトウェア版・確定/ジョブ結果。
- `source-hashes.json`：配備元のソース識別。
- `configure-current.py`、`start-current.py`、`site-operations.py`、`queue-reconstruction.py`、`run-worker.py`、`finish.py`：通常操作の固定手順。

dmの非公開実行証跡：`/srv/dm-test-web/admin/cycle-single-path-20261203/` と `/srv/dm-test-web/reconstruction/work/owr-construction-worker-lp_y4hyk/`。同じ作業記録を上書きする再実行はしない。次回は実行識別子・試験prefixを変え、既存サイトを再利用する。
