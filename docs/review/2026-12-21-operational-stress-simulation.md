# 運用負荷・変則操作シミュレーション実測記録（2026-12-21）

既存の回帰試験（`tests/ordinary-content-game`・`tests/construction-management`・`tests/combined-normal-reconstruction`）とは独立した新設スイート `packages/markdown-m1/tests/operational-stress/` を用いて、現行 `main`（`f4cef03` / 0.3.12 準備版、コア記録ロジックは 0.3.11 公開版と同一）に対する負荷・同時実行・変則操作の実測を `dm` 隔離環境で実施した記録。

- **対象ブランチ／ベース**: `proposal/operational-stress-sim`（ベース `f4cef03`、製品コード未変更）
- **隔離環境**: `dm` 専用 Docker（`--internal` ネットワーク、`--cgroup-parent owrsim.slice`、MariaDB `192m`、WordPress `256m`、`MaxRequestWorkers 6`、`WP_HTTP_BLOCK_EXTERNAL=true`、`DISABLE_WP_CRON=true`）
- **ストレージ**: 合成オブジェクトストア `synthetic-store.php`（実 S3・`test-web`・`backup-web`・本番へは非接触）
- **ソフトウェア構成（SHA-256 検証済み）**:
  - WordPress `7.1.4` (`881e53a4...`) / WP-CLI (`ce34ddd8...`)
  - ACF `6.8.11` / Markdown Documents `0.1.2` / TablePress `3.4.1` / CF7 `6.2.5` / Flamingo `2.6.4` / WP-Members `3.5.8.3`
- **実行証跡（`dm` 上）**:
  - 全ケース実行 (`run-03`): `/tmp/owr-stress-run-20261221-03/result.json`（run `owr-stress-150d273f6d`、計 352.66 秒、`cleanup_errors: []`）
  - P2 全 9 件完測 (`run-04`): `/tmp/owr-stress-run-20261221-04/result.json`（run `owr-stress-bbda23217f`、計 96.98 秒、`cleanup_errors: []`）

---

## 1. P1：同時アクセス・連打・フロント CF7 同時着信（ロック競合）

| サブケース | 実行内容 | WordPress 側保存結果 | ジャーナル記録数 | `gap` 発生 | 後続の独立保存・`flush` |
|---|---|---|---:|---|---|
| **P1-a** 並列 REST 作成 | 4スレッド同時 × 3ラウンド（計 12 ページ） | **12/12 成功** (HTTP 200) | **7/12**（5件欠落） | **発生** (`recording_failed` / `restDispatch`) | 保存 OK・記録 +1、`flush` 後も `state=gap`・`operation_contracts_complete=false`（一方で `transfer=confirmed` と並存表示） |
| **P1-b** 管理者保存 × 公開 CF7 同時着信 | 管理者 2スレッド更新 + 匿名訪問者 2スレッド CF7 送信 × 2ラウンド（計 8件） | **8/8 成功**（管理者4・Flamingo 4） | **6/8**（2件欠落） | **発生** (`recording_failed` / `restDispatch`) | 同上（`state=gap` が恒久継続） |
| **P1-c** 同一記事 2 タブ同時編集 | 同一記事に 2 タブ同時 `post.php` (`editpost`) | **2/2 成功** (`Tab-B-Title` 保存) | **1/2**（1件欠落） | **発生** (`recording_failed` / `adminBefore`) | 同上（`state=gap` が恒久継続） |

### 観測事実
- **良い点**: `ConstructionCapture::guarded()` が機能しており、同時衝突時にも WordPress の保存・CF7 フォーム送信を HTTP 500 で破壊することは一度もなかった。また、欠落を隠さず `gap` として記録した。
- **実運用上の重大問題**: `ConstructionOperations::locked()` が `add_option(..._lock)` 失敗時に**待機・リトライゼロで即例外**を投げるため、「管理者が編集している瞬間に公開サイトから CF7 の問い合わせが 1 件届く」といった**通常の公開サイト運用でも 100% 記録欠落→恒久 `gap`（新しい初回保存を作り直すまで回復不可）へ落ちる**。
- **表示上の違和感**: `gap` 発生後に `flush` を行うと、管理画面上に「未記録の変更を検出・保全未完了」と「現在の記録範囲は保存先で確定しています。」が同時に表示される（`state=gap`, `transfer=confirmed`, `operation_contracts_complete=false`）。

---

## 2. P2：非管理者・通常編集画面以外の操作（沈黙漏れ検証）

9 パターンすべてを同一のクリーン初回保存スナップショットから独立実行し、すべて WordPress 側の実変更（`wp_changed=true`）を確認した。

| サブケース | 操作内容 | 判定 | ジャーナル増分 | `gap` の検知詳細 |
|---|---|---|---:|---|
| P2-1 | 編集者（`editor`）が新規記事を公開 | **DETECTED_AS_GAP** | 0 | `unrecorded_change` (`term-relationship`, category) |
| P2-2 | 管理者がクイック編集（`inline-save`）で公開ページ名を変更 | **DETECTED_AS_GAP** | 0 | `unrecorded_change` (`post`, page) |
| P2-3a | 管理者が公開ページをゴミ箱移動 | **DETECTED_AS_GAP** | 0 | `unrecorded_change` (`unrecorded-meta`, `_wp_trash_meta_status`) |
| P2-4 | 予約投稿（`future`）の WP-Cron 自動公開（`check_and_publish_future_post`） | **DETECTED_AS_GAP** | +1（予約作成時） | `unrecorded_change` (`unrecorded-meta`, `_pingme`) |
| P2-5a | TablePress の表削除 | **DETECTED_AS_GAP** | 0 | `unrecorded_change` (`post-delete`, `tablepress_table`) |
| **P2-5b** | **TablePress の表 ID 変更（`change_table_id`）** | **SILENT_MISS（沈黙漏れ）** | 0 | **`gap: null` / `operation_contracts_complete: true` / 画面は確定表示** |
| P2-6 | 購読者ユーザーの削除（`wp_delete_user`） | **DETECTED_AS_GAP** | 0 | `unrecorded_change` (`member-meta`, `nickname`) |
| P2-7 | 記事から参照中の画像をメディアライブラリから直接削除 | **DETECTED_AS_GAP** | 0 | `unrecorded_change` (`attachment-delete-attempt`) |
| **P2-8** | **保護 ON のまま Ozeki Resilience を一時無効化 → 公開ページ編集 → 再有効化** | **SILENT_MISS（沈黙漏れ）** | 0 | **`gap: null` / `operation_contracts_complete: true` / 画面は確定表示** |

### 観測事実
- **良い点**: 9 パターン中 7 パターン（編集者公開・クイック編集・ゴミ箱移動・予約投稿の自動公開・TablePress 削除・ユーザー削除・参照中メディア削除）は、沈黙漏れを起こさず確実に `gap` として検知できた。
- **実測された沈黙漏れ（2件）**:
  1. **TablePress の表 ID 変更（P2-5b）**: `tablepress_tables` オプションのみが書き換わり投稿更新が走らないため、`ConstructionCapture` の監視網を完全にすり抜け、`confirmed`・`operation_contracts_complete=true` のまま放置される。
  2. **保護 ON 中のプラグイン一時無効化（P2-8）**: 無効化イベントを記録する仕組みがないため、停止中にサイト内容が書き換わっても再有効化後に異常を検知できない。

---

## 3. P3：履歴蓄積（操作件数＋複数 1MB メディア）のスケーリング負荷

初期保存・保護 ON の状態から、REST によるページ更新を 200 回、さらに 25 回ごとに 1 MiB PNG 画像を 1 枚アップロードして推移を計測した（Web コンテナ上限 `256m`、PHP `memory_limit=192M`）。

| 時点 (`journal_count`) | `wp_options` 合計 | 直近5回 REST 保存平均 | 1MB 画像アップ | `Journal::read()` 単体 | PHP ピークメモリ | 管理画面表示 | `flush` 所要 |
|---:|---:|---:|---:|---:|---:|---:|---:|
| 27（1MB×1） | 2.74 MB | 86.0 ms | 300.8 ms | 56.3 ms | 83.3 MB | 135 ms (200) | — |
| 53（1MB×2） | 5.48 MB | 223.6 ms | 426.0 ms | 131.3 ms | 90.0 MB | 168 ms (200) | 2.41 s (OK) |
| 79（1MB×3） | 8.23 MB | 365.8 ms | 481.9 ms | 148.0 ms | 96.7 MB | 255 ms (200) | — |
| 105（1MB×4） | 10.97 MB | 509.1 ms | 617.0 ms | 202.0 ms | 103.3 MB | 355 ms (200) | 4.04 s (OK) |
| 131（1MB×5） | 13.71 MB | **668.2 ms** | **1,051.7 ms** | **749.4 ms** | **110.0 MB** | 435 ms (200) | — |
| **156（1MB×6）** | **約 16.4 MB** | **OOM-Kill (Exit 137)** | — | **読取り不能 (Exit 137)** | **256 MB 突破** | — | — |

### 観測事実
- **わずか 156 操作（1MB 画像 6枚）で cgroup 256MB の OOM-Kill（Exit 137）に到達し、以後 `ConstructionJournal::read()` 自体も OOM で実行不能になった。**（`resources.jsonl` の `owrsim.slice` 側でも `oom 4` / `oom_kill 4` を確認済み。）
- 原因は 2 重に重なっている：
  1. `ConstructionJournal.php:85` の `contract.arguments` 重複省略の閾値が `strlen(base64) > 3*1024*1024`（元画像約 2.25 MiB 超）のため、**1 MiB〜2.2 MiB の画像 1 枚ごとに base64（1.33 MB）が `input.upload` と `contract.arguments` に二重保存され、1 枚あたり約 2.67 MB ずつ `wp_options` が膨らむ**。
  2. `ConstructionJournal::read()` が 1 回の保存（`begin` / `finish`）ごとに `1..count` の全エントリ（全画像 base64 を含む）をメモリへ展開して全件 `wp_json_encode()` + SHA-256 計算するため、操作数と画像数の増加に対して時間・メモリとも急激に悪化する。

---

## 4. P4：ロック残留・ストレージ一時障害・変則入力

| サブケース | 確認内容 | 実測結果 |
|---|---|---|
| **P4-a** ロック残留 | `ozeki_resilience_operation_writer_lock` が残った状態（強制終了相当）で通常保存を実行 | WordPress 側の通常保存は成功（HTTP 200）。Resilience は即 `gap`（`recording_failed` / `restDispatch`）を記録し、画面にも異常表示。ただし **ロックに TTL も管理者向け解除／確認導線もないため、ロックはそのまま永続残留**。 |
| **P4-b** S3 一時障害＋遅延 | 合成ストレージを強制 503 にして `flush` → 障害中に記事保存 → 障害解除＋250ms 遅延で `flush` | 障害中も通常保存は継続可能。`status.transfer` は障害中 `pending`、回復後 `confirmed`（`2/2`）。試行履歴にも `["succeeded", "failed"]` と過去失敗が消えず保持された（`gap: null`）。 |
| **P4-c** 変則入力・不正 nonce | 空タイトル、日本語・絵文字・ZWJ・ゼロ幅文字・`\`・`%20`・`&lt;script&gt;` 混在本文、不正 nonce 送信 | 原文は WordPress 保存値・入力値とも 1 バイトも変形なく完全一致。不正 nonce は HTTP 403 で拒否されジャーナル非記録（`gap: null`）。 |

---

## 5. 今回の試験の制約（未検証の範囲）

- S3 実環境・IAM・Object Lock・実ネットワーク障害は対象外（合成オブジェクトストアのみ）。
- ブラウザ上の JavaScript 操作（Gutenberg ブロックエディタ UI・Heartbeat 自動保存等）は対象外（認証付き HTTP / REST / WP-CLI）。
- 本記録は「現行実装の限界と急所の可視化」であり、製品コードの修正や再構築側ワーカーの往復は含まない。
