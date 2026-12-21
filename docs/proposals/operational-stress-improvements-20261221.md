# 運用負荷・変則操作シミュレーション結果に基づく改善提案（PR 引き継ぎ）

作成日: 2026-12-21
対象ブランチ: `proposal/operational-stress-sim`（ベース `main` `f4cef03`）
実測記録: [2026-12-21-operational-stress-simulation.md](../review/2026-12-21-operational-stress-simulation.md)
追加スイート: `packages/markdown-m1/tests/operational-stress/`（既存スイートとは完全分離、製品コード未変更）

---

## エグゼクティブサマリー

`dm` の完全隔離環境で現行実装（0.3.11 / 0.3.12 準備版）に P1〜P4 の負荷・変則操作シミュレーションを実行した結果、**設計の屋台骨（通常保存を殺さないフェールセーフ、原文の無改変保持、S3一時障害からの復帰、7/9 経路での `gap` 検知）は堅実に機能している**ことが確認できた一方、実運用で公開直後に踏み得る **4 件の具体的な課題** が再現された。

| 優先度 | 課題 | 実測された事象 | 設計原則を守る最小限の対応方針 |
|---|---|---|---|
| **最優先 1** | **同時アクセス・CF7 同時着信による即死ロック競合（P1）** | 管理者保存と公開 CF7 送信の同時着信、並列保存、2タブ同時編集のすべてで記録欠落＆恒久 `gap` が 100% 発生 | `ConstructionOperations::locked()` に**短い有界リトライ待機**（例：20〜50ms ジッター付きで合計 1〜2 秒程度、あるいは MySQL `GET_LOCK` 等の接続スコープ排他）を導入。上限超過時は従来どおり推測せず `gap` に落とす。 |
| **最優先 2** | **ジャーナル蓄積による 256MB 環境 OOM-Kill（P3）** | たった **156 操作（1MB 画像 6枚）**で `wp_options` が約 16MB に膨らみ、`ConstructionJournal::read()` が Exit 137 (OOM) で永久に読めなくなる | ① `ConstructionJournal.php:85` のメディア `contract.arguments` 重複省略を**3MB 超限定ではなく全サイズ（全 `wordpress.media-upload`）に適用**（それだけで添付容量が即半減）。② 日常の `begin()` / `finish()` で毎回 `1..N` 全件をロード＋全件再ハッシュするのをやめ、**head と対象エントリ（および必要時のみ直前エントリ）の局所検証**へ改める（全件検証は `flush` や診断時にストリーミング／分割実行）。 |
| **高 3** | **2 件の沈黙漏れ（P2-5b / P2-8）** | ① TablePress の表 ID 変更（`change_table_id`）が `gap` なしで通過。<br>② 保護 ON 中に Ozeki Resilience を一時無効化→編集→再有効化しても `gap` なしで通過。 | ① `ConstructionCapture::boot()` に `tablepress_event_changed_table_id`（および `tablepress_event_copied_table`）の監視フックを追加し、未対応操作として `effect()` → `gap` を記録する。<br>② `register_deactivation_hook` で、保護 ON 状態（`RecordingState::recording()`）でのプラグイン無効化を検知したら即座に `ConstructionJournal::gap('plugin_deactivated_while_protected', ...)` を残す。 |
| **中 4** | **ロック残留時の回復不能と `gap` 時 UI の併記違和感（P4-a / P1）** | ① 強制終了で `writer_lock` が残ると自動解除も管理者向け確認・解除導線もなく永続停止。<br>② `state=gap` なのに `transfer=confirmed`（「現在の記録範囲は保存先で確定しています。」）が並存し、運用者が誤読しやすい。 | ① ロック値に `started_at`（UTC）と PID/UUID を持たせ、MySQL セッション終了で自動解放される排他（`GET_LOCK`）または管理画面での明確な診断案内（一定時間経過後の明示的確認・新系列案内）を検討。<br>② 管理画面（`ConstructionAdmin::preservationText()`）で `state==='gap'` のときは「保存先への確定」よりも「保全未完了・新しい初回保存が必要」を優先明示し、誤読を防ぐ。 |

---

## 各提案の詳細と設計原則との整合

### 提案 1：ロック競合の有界待機（P1 解消）
- **現状箇所**: `packages/markdown-m1/src/ConstructionOperations.php:15-24`
- **問題**: `add_option(self::KEY.'_lock', ...)` が 1 回失敗した瞬間に例外を投げ、即座に恒久 `gap` になる。公開サイトでは管理者が記事を保存する数百ミリ秒の間に一般訪問者が CF7 フォームを送るだけで起きる。
- **最小限の対応案**:
  - 案 A（最小変更・MySQL 依存なし）: `locked()` 内で `add_option` 失敗時に短いバックオフ（例：30ms〜80ms × 最大 25 回 ≒ 1.5 秒程度）で再取得を試みる。
  - 案 B（より堅牢・ロック残留 P4-a も同時に解消）: 通常の WordPress DB 接続に対して `$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lockName, 3))` と `finally` での `RELEASE_LOCK` を使う（PHP プロセスが `SIGKILL`/OOM で死んでも MySQL 接続断と同時にロックが自動解放されるため、**P1 の衝突と P4-a のロック残留を一挙に両方解消できる**。`wp_options` ベースのロックはユニットテスト等 `$wpdb` 不在時のフォールバックに限定）。
- **原則との整合**: 推測再実行や上書きは一切行わず、「順番を少し待ってから追記する」だけなので、操作の独立性と不変性は完全に維持される。

### 提案 2：メディア二重保存の解消と `begin`/`finish` の局所化（P3 解消）
- **現状箇所**: `packages/markdown-m1/src/ConstructionJournal.php:29-93`, `ConstructionOperations.php:25-68`
- **問題**:
  1. `ConstructionJournal.php:85` が `strlen($base64) > 3*1024*1024` のときだけ `media_arguments_from_input` で重複を省くため、実サイトで最も多い 200KB〜2MB の画像がすべて 2 倍の容量で `wp_options` に保存されている。
  2. `begin()` / `finish()` が毎回 `ConstructionJournal::read()` で全エントリを読み込み全件 SHA-256 検証するため、操作数 $N$ に対して $O(N^2)$ の時間・メモリを消費し、256MB 環境では 156 操作で OOM に至る。
- **最小限の対応案（2段階）**:
  - **Step 2-1（即時効果・低リスク）**: `ConstructionJournal.php:84-88` の `> 3*1024*1024` 条件を外し、`wordpress.media-upload` で `$entry['contract']['arguments'] === $entry['input']['upload']` なら**サイズに関わらず** `media_arguments_from_input = true` で参照化する（読取り側 36〜43 行目は既に任意サイズに対応済み）。
  - **Step 2-2（根本対策）**:
    - `begin()` は head（`count`）のみを確認して `_input_{N+1}` を追記し head を進める（既存の `1..N` を全部読み直さない）。
    - `finish(int $n, ...)` は `_input_{$n}` と `_result_{$n}` のみを読み検証して `_material_{$n}` / `_result_{$n}` を追記する。
    - `ConstructionJournal::status()` も可能ならエントリの巨大な `upload.base64` を丸ごと配列に積まずに件数・状態・軽量メタを確認するか、あるいは `flush` 時にエントリ単位で順次（ストリーミング的に）ハッシュ検証・転送する構成を検討する。
- **原則との整合**: 既存の不変レコード形式（`_input_N`, `_material_N`, `_result_N`）と SHA-256 検証契約は維持でき、過去データとの後方互換も保てる。

### 提案 3：沈黙漏れ 2 経路の検知追加（P2 解消）
- **現状箇所**: `packages/markdown-m1/src/ConstructionCapture.php:529-530`, `packages/markdown-m1/ozeki-wordpress-resilience.php`
- **最小限の対応案**:
  1. `ConstructionCapture::boot()` に以下を追加し、未対応変更を確実に `gap` として検知する：
     - `add_action('tablepress_event_changed_table_id', fn($new, $old) => $this->effect('table-id-changed', ['old' => (string)$old, 'new' => (string)$new]), PHP_INT_MAX, 2);`
     - `add_action('tablepress_event_copied_table', fn($new, $old) => $this->effect('table-copied', ['old' => (string)$old, 'new' => (string)$new]), PHP_INT_MAX, 2);`
  2. プラグインのエントリポイントで `register_deactivation_hook(__FILE__, ...)` を登録し、`RecordingState::recording()` が `true` のまま無効化された場合に `ConstructionJournal::gap('plugin_deactivated_while_protected', ['actor' => get_current_user_id()])` を書き込む（無効化自体は絶対に阻害しない）。

### 提案 4：`gap` 発生時の管理画面表示の明確化（P1 / P4-a の運用性）
- **現状箇所**: `packages/markdown-m1/src/ConstructionAdmin.php:35-38, 139-143`
- **問題**: `gap` が立って `operation_contracts_complete=false` になっている状態でも、直近の記録範囲が S3 に乗っていると「操作記録：未記録の変更を検出・保全未完了 / 保存先：現在の記録範囲は保存先で確定しています。」と表示され、「確定しているから大丈夫」と誤読されやすい。
- **最小限の対応案**: `state === 'gap'` のときは「保存先側の文言」を「確定済みの範囲までは保存済みだが、未記録変更があるため継続保全は未完了（新しい初回保存が必要）」のように明確に区別する。

---

## 担当 AI / PR レビュワー向け 引き継ぎチェックリスト

本ブランチ `proposal/operational-stress-sim` には **追加シミュレーションスイート・実測記録・本提案書のみ** を含めており、製品コード (`packages/markdown-m1/src/`) および既存テストは一切変更していません。

1. **再現確認**: `dm` で `packages/markdown-m1/tests/operational-stress/README.md` のコマンドを実行すれば、本記録と同じ P1〜P4 を再現可能。
2. **修正順序の推奨**:
   - まず **提案 1（`GET_LOCK` 等の有界排他）** と **提案 3（TablePress ID 変更 + 無効化フックの `gap` 検知）** は変更範囲が小さくリスクが低いため、0.3.13 等の短期パッチとしてすぐに入れられる。
   - **提案 2（メディア重複省略の閾値撤廃＋`begin`/`finish` 局所化）** は、実運用の寿命（156 操作で OOM）を直接伸ばす最大の効果があり、まず Step 2-1 だけでも先行適用した上で Step 2-2 を計画的に入れると安全。
3. **検証ゲート**: 各修正を入れたら、本スイート (`operational-stress/run.py`) を再実行して P1 の `gap` 解消・P2 の `silent_misses == []`・P3 の 200 操作完走を確認しつつ、既存の `run-plugins.py`（`main,review,native` + `boundaries`）と Plugin Check 2.2.0 に回帰がないことを確認する。
