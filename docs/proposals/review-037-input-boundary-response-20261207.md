# 0.3.7 入力境界提案への回答と実装結果

2026-12-07 JST。作業ブランチ `codex/review-037-input-boundary`、起点 `9ad2019`。
提出済み0.3.7・本番への反映ではなく、次候補0.3.8に向けた修正。候補作成後の状況は[候補記録](../releases/wordpress-org-038.md)を参照。
提案元の `resilience-main/docs/proposals/review-037-input-boundary-plan-20261207.md` は変更していない。

## 採用した方針

原文を一律加工せず、通常操作の入力境界で必要な項目だけを取得・検証する。
所有するWordPress・プラグインのnonce／権限確認を尊重し、認証機構を独自に再実装しない。
記録に失敗しても通常保存を拒否せず、不足の通知・記録を残して後続の独立した記録を続ける。

| 指摘 | 実装した対応 | 原文・既存契約への配慮 |
| --- | --- | --- |
| metabox nonce | `sanitize_text_field(wp_unslash(...))` を標準検証へ渡す | nonce値そのものは記録しない |
| TablePress ID | `ConstructionInput::tableId()` で標準サニタイズ前後一致と所有側の形式を確認してからnonceへ渡す | 英数字・`_`・`-`、空文字・`0`以外。64文字制限を追加しない |
| 管理画面入力／ACF | ルート別の許可項目とネストしたimport/tablepress許可項目を先に抽出し、その後だけunslash・型／構造検証。ACFキーは所有側検索前に検証 | POST全体のunslashを廃止。Markdown期待値・ACF定義取得は検証後のbodyから。nonceは許可名の有無だけを取得 |
| commit JSON | `AdminControl::commitReference()`：4096バイト以内、標準サニタイズと空白正規化前後の一致、JSON解析、厳密3項目・型・参照形式、各値の非変形を確認 | タグやpercent escapeの黙認除去を拒否。S3 versionの `+/_=.-` と整形JSONを維持 |

制御値 `action`・`wpmem_admin_a`・`import_type` は共通の `AdminControl::read()` へ寄せた。
本文・Markdown・TablePressの名前／説明／セル・会員textarea・ACF値・日本語エンコード済みスラッグ・コンテンツ閲覧パスワードには、一律の `sanitize_text_field()` を適用しない。
既存の許可項目、UTF-8／NUL／深さ／サイズの検証を利用する。保存形式と純粋な時点評価層は変更していない。

## TablePressの根拠

[TablePress 3.4.1 model-table.php](https://plugins.svn.wordpress.org/tablepress/tags/3.4.1/models/model-table.php) の `change_table_id()` は、空文字・`0`および英数字・`_`・`-`以外を拒否する。文字数64の上限はない。
[controller-admin_ajax.php](https://plugins.svn.wordpress.org/tablepress/tags/3.4.1/controllers/controller-admin_ajax.php) の `ajax_action_save_table()` はunslashしたIDをnonce・権限確認に利用する。
以前の試験の引用符付きID `table'quoted` はこの通常ID仕様と一致していなかったため、実際に有効なIDへ置き換えた。長いIDと無効IDの比較も追加した。

## JSON折衷案の適用範囲

提案された空白正規化との一致チェックを採用した。ただし、これは空白を含められない3つの参照値に限定した入力契約である。
一般のJSON、本文、セル、設定値に流用しない。値の中の空白は後段の参照形式検証で拒否する。
タグ、`%xx`、不正UTF-8の除去が別の有効な参照に化けないことを、実WordPressでも確認した。
静的解析が独自の検証ヘルパーを理解しない場合の限定コメントは残している。「ignoreを無くしたから安全」「この形なら審査通過が確実」とは評価しない。

## 確認結果

### 軽量契約試験

- `tests/review-037-boundary.php` を追加し、`current-contracts.json` に接続。
- TablePress長いID、無効ID、整形JSON、不正な参照変形、原文・会員textarea・TablePress装飾セル・ACF構造の保持、ACF検索前検証を確認。
- 対象外のリクエスト値を検証・記録に巻き込まないことを確認。
- 不正入力による記録失敗を通知・gapに残し、次の独立した操作を記録でき、以前のgapが残ることを確認。
- 初回一式では `construction-opaque-source.php` の試験用依存読み込み不足が判明。共通処理の読み込みとWordPress関数スタブを追加後に再確認。
- 最終：**55 / 55 合格**。各試験プロセスの所要時間合計 **30.68秒**（起動・全PHP lintを含む総経過時間ではない）。全src PHP構文検査も成功。
- ローカルログ：`D:/workspace/wp-rescue/release-readiness/review-037-boundary-contracts-20261207.txt`。

### 既存dm test-web上の実WordPress境界確認

`construction-live-input-boundary.php` を利用。既存の稼働プラグインは置換せず、CLI実行時のみResilienceをskipし、修正ソースを一時領域から読み込んだ。
PHP上限256MiB、単一プロセス。DBはInnoDBを確認してトランザクション内で実行し、終了時ロールバック。HTTP・メールを遮断。S3転送は呼んでいない。

- 実 `sanitize_text_field()` で整形JSON・S3 version記号を保持し、タグ・percent escape・値内空白・不正UTF-8を拒否。
- 導入済みTablePress **3.4.1** の通常 `add()`／`change_table_id()` で、100文字を超える有効IDが成立し、`0`・引用符・`.`が拒否されることを確認。
- 実nonceの失敗／成功、管理者権限の欠如、REST permission denialを確認。
- 通常 `wp_update_post()` が成功し、原文を変えず、不要な秘密項目を記録せず、操作がregisteredになることを確認。
- ロールバック後の投稿件数一致を確認。試験コンテンツとTablePress ID変更は確定していない。
- WP-CLIのリダイレクト警告は、既存試験が正常保存後のredirect filterを呼ぶことによるもの。PHP例外・試験失敗ではない。ブラウザ操作確認の代用とはしない。

## 次候補前の残事項

今回の入口修正は軽量試験と実WordPress境界確認まで完了。提出候補ZIPでのPlugin Check、最終候補の確認、main取り込み・GitHub Actionsは今回実施していない。
実S3での再構築一巡や全対応プラグインのブラウザ操作を今回新たに通したとは報告しない。
審査メールで従来の指摘が再掲されなかったことは、その項目の明示承認を意味しない。

提出済みZIP・タグ、本番、既存S3原本と履歴、研究側の未コミット変更は変更していない。申請・メール返信は保留。

## English explanation for subsequent review

Only allowlisted registration arguments enter capture. Fixed controls and reference envelopes are validated separately from original text and structured assets. Nonces use WordPress's standard sanitization and verification; ACF field keys are validated before lookup. TablePress IDs follow the actual 3.4.1 contract without an invented length limit.

Commit JSON is bounded and checked for any non-formatting normalization before decoding, then validated against the exact three-field reference schema. Original Markdown, table cells and structured values are preserved rather than passed through a generic text sanitizer. Capture failures retain diagnostics and do not reject the owning handler's normal save or block a later independent operation.

All 55 lightweight contracts passed. Transactional checks on the existing test WordPress site confirmed real nonce/capability boundaries, unchanged recorded content, the actual TablePress ID behavior and rollback. This is not a claim of directory approval or a completed submission-candidate Plugin Check.
