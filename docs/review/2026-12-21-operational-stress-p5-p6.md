# 変則操作・境界データシミュレーション実測記録（P5・P6 / 2026-12-21）

既存の回帰試験および PR #68（`tests/operational-stress/`：P1〜P4）とは独立した新設スイート `packages/markdown-m1/tests/operational-misuse/` を用いて、修正前の現行 `main`（`f4cef03` / 0.3.12 準備版、コア記録ロジックは 0.3.11 公開版と同一）に対する **P5（ユーザーの変則 UI 操作・運用ミス）** および **P6（境界データ・プラグイン固有の変則操作・スパム連投）** の全 14 シナリオを `dm` 隔離環境で実測した記録。

- **対象ブランチ／ベース**: `proposal/operational-stress-p5-p6`（ベース `f4cef03`、製品コード未変更）
- **隔離環境**: `dm` 専用 Docker（`--internal` ネットワーク、`--cgroup-parent owrsim.slice`、MariaDB `192m`、WordPress `256m`、`MaxRequestWorkers 6`、`WP_HTTP_BLOCK_EXTERNAL=true`、`DISABLE_WP_CRON=true`）
- **ストレージ**: 合成オブジェクトストア `synthetic-store.php`（実 S3・`test-web`・`backup-web`・本番へは非接触）
- **ソフトウェア構成（SHA-256 検証済み）**:
  - WordPress `7.1.4` (`881e53a4...`) / WP-CLI (`ce34ddd8...`)
  - ACF `6.8.11` / Markdown Documents `0.1.2` / TablePress `3.4.1` / CF7 `6.2.5` / Flamingo `2.6.4` / WP-Members `3.5.8.3`
- **実行証跡（`dm` 上）**: `/tmp/owr-misuse-run-20261221-02/result.json`（run `owr-misuse-351164d9de`、計 170.838 秒、`cleanup_errors: []`）

---

## 1. P5：ユーザーの変則 UI 操作・運用ミス（7 サブケース）

| サブケース | 操作内容 | 実測結果 | 評価 |
|---|---|---|---|
| **P5-1** 古い2タブ上書き＋戻る二重再送信 | 2タブで同じ記事を開き Tab1 保存 → 古い Tab2 送信 → 同じフォームを連続再送信 | HTTP `[200, 200, 200]`、ジャーナル 3 件すべて `registered`、`["Tab1 Rev1", "Stale Tab2 Rev2", "Stale Tab2 Rev2"]`、`gap: null`、`transfer: confirmed` | **良好** |
| **P5-2** 初回保存 (`initial`) 実行中の別タブ編集割り込み | `putObject` 実行中に別スレッドから公開ページを REST 更新 | 別リクエストが DB へ `gap` (`unrecorded_change / post:9`) を書き込んだ**にもかかわらず**、初回保存リクエストは **`notice: "confirmed"`, `transfer: "confirmed"` で確定完了**。再度の `initial` も `incomplete` で不可 | **不具合再現（重大）** |
| **P5-3** 保護 OFF → 記事編集 → 新初回保存なしで保護 ON 再開 | 設定で保護 OFF → 公開記事を編集 → そのまま保護 ON に戻そうとする | 保護 OFF 中の変更で `gap` が記録され、そのままの保護 ON 再開は **`turn_on_again_notice: "incomplete"`, `recording: false`** で確実に拒否 | **良好（防御成立）** |
| **P5-4** 同名ファイル画像 3 枚連続アップロード | 中身が異なる 3 枚の PNG をすべて `diagram.png` として連続アップロード | `diagram.png`, `diagram-1.png`, `diagram-2.png` の 3 件とも別 ID・別 SHA-256 で完全一致記録、`gap: null`、`transfer: confirmed` | **良好** |
| **P5-5a / P5-5b** 画像編集（90度回転） | REST (`/wp/v2/media/{id}/edit`) および管理画面 AJAX (`image-editor`) | 管理画面 AJAX では `editable-sample-e1797820941863.png` へファイル更新され、`_wp_attached_file` の変更経由で **`DETECTED_AS_GAP`**（沈黙漏れなし）。REST は WP 側 400 拒否で非記録・`gap: null` | **良好（AJAX は gap 検知）** |
| **P5-6** パスワード保護（記号・`%20` 混在）と日本語スラッグ | `P@ss %20 & <tag> 1` → `Second#Pass\2` → `""`、スラッグ `テスト記事-日本語` | 3 段階のパスワードすべて 1 バイトも変形せず一致、スラッグも WP 正規値 `%e3%83%86...` と一致、`gap: null`、`transfer: confirmed` | **良好** |
| **P5-7** 別記事の nonce 差し替え改ざん送信 | 記事 A の `_wpnonce` を記事 B の `post_ID` へ差し替えて送信→直後に記事 B を正常更新 | 改ざん送信は HTTP 403 で拒否・非記録・記事 B 無傷、後続の正常更新は `gap: null` で正常記録 | **良好** |

---

## 2. P6：境界データ・プラグイン固有の変則操作・スパム連投（7 サブケース）

| サブケース | 操作内容 | 実測結果 | 評価 |
|---|---|---|---|
| **P6-1a** TablePress 変則セル | 数式 `=SUM(B2:B3)`、`<tag>`、JSON 断片 `{"json":[1,"\"q\""]}`、CRLF、`%20`、絵文字、ゼロ幅文字、`C:\a\b` を保存 | ジャーナルの `tablepress.data`（JSON 文字列）をデコードすると TablePress エクスポート値・入力値とも **全セル完全一致**、`gap: null`、`transfer: confirmed` | **良好** |
| **P6-1b** TablePress 表の複製（`copy_table`） | TablePress 標準モデル `copy()` で表を複製（新 ID `"2"` 生成） | `post: tablepress_table` 経由で **`DETECTED_AS_GAP`**（沈黙漏れなし。PR #68 の ID 変更 `change_table_id` と異なり複製は検知される） | **良好（gap 検知）** |
| **P6-2** Markdown Documents 206KB 極長文書＋未変更再保存 | 206,653 バイト（CRLF・バックスラッシュ・結合文字 `か\u3099`・コード内ショートコード）を取込み→保存→タイトルのみ変更再保存 | エクスポート原文と **206,653 バイト完全一致**、未変更再保存時の `ozmd_source` 省略も正常（3 操作すべて `registered`、`gap: null`、`transfer: confirmed`） | **良好** |
| **P6-3** ACF チェックボックス全解除＋特殊文字テキスト | 複数選択チェックボックスを `['opt_a','opt_b','opt_c']` → `['opt_b']` → `[]`（全解除）、特殊文字 textarea → `""` | 3 操作すべて `registered`、DB 最終値 `""` と一致、`gap: null`、`transfer: confirmed` | **良好** |
| **P6-4a / P6-4b** ユーザー権限昇格・メール変更、投稿引き継ぎ削除 | `user-edit.php` で `subscriber`→`author` 昇格＆メール変更、別スナップショットで投稿所有ユーザーを `wp_delete_user($uid, 1)` で引き継ぎ削除 | 昇格・メール変更は `registered`・`gap: null`。引き継ぎ付き削除も `member-meta: nickname` 経由で **`DETECTED_AS_GAP`**（沈黙漏れなし） | **良好** |
| **P6-5** CF7 バリデーション失敗＋異常ペイロード＋高速連投 | 必須欠落・不正メール 3 回、SQLi 風・`<script><img onerror>`・Windows パス・絵文字/ZWSP・8KB 長文 5 回、高速連投 5 回 | 不正 3 回と 8KB 長文 1 回は CF7 が `validation_failed` で拒否し非記録。受理された 9 件はすべて Flamingo・ジャーナルとも **1 バイトも変形せず完全一致**、`gap: null`、`transfer: confirmed` | **良好** |
| **P6-6a / P6-6b** 544KB 巨大壊れ HTML と一括編集（Bulk Edit） | 544,000 バイトの壊れた HTML を REST 保存＆`flush`、別スナップショットで `edit.php` 一括編集（2 ページを下書き化） | 544KB 本文は 1.11 秒で保存・1.90 秒で `flush`、WP・入力とも完全一致。一括編集も `post: page` 経由で **`DETECTED_AS_GAP`**（沈黙漏れなし） | **良好** |
| **P6-7** リビジョン復元（`revision.php?action=restore`） | 公開ページを 2 回編集後、`revision.php` の通常リンクで Rev 1 へ復元 | `post: page` 経由で **`DETECTED_AS_GAP`**（沈黙漏れなし） | **良好（gap 検知）** |

---

## 3. 今回の実測の制約（未検証の範囲）

- S3 実環境・IAM・Object Lock・実ネットワーク遅延は対象外（合成オブジェクトストアのみ）。
- ブラウザ上の JavaScript UI（Gutenberg ブロックエディタのクライアント処理・Heartbeat 自動保存等）は対象外。
- 本記録は修正前 `main`（`f4cef03`）の実測結果であり、製品コードの修正や再構築側ワーカーの往復実行は含まない。
