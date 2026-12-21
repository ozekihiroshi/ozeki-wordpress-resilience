# 変則操作・境界データシミュレーション（P5・P6）に基づく改善提案（PR 引き継ぎ）

作成日: 2026-12-21
対象ブランチ: `proposal/operational-stress-p5-p6`（ベース `main` `f4cef03`）
実測記録: [2026-12-21-operational-stress-p5-p6.md](../review/2026-12-21-operational-stress-p5-p6.md)
追加スイート: `packages/markdown-m1/tests/operational-misuse/`（既存スイートおよび PR #68 と完全分離、製品コード未変更）

---

## エグゼクティブサマリー

P5（変則 UI 操作・運用ミス 7 件）と P6（境界データ・プラグイン変則操作・CF7 スパム連投 7 件）の計 14 シナリオを `dm` 隔離環境で現行実装（`f4cef03`）に対して実測した結果、**13 シナリオでは驚くほど堅牢に設計どおりの原文保持・防御・`gap` 検知が成立している**ことを確認できました。

一方、**P5-2（初回保存 `initial` の S3 転送中に別タブから公開記事を編集する割り込み）** において、**`wp_cache`（`notoptions` キャッシュ）の陳腐化により、DB に `gap` が書かれたにもかかわらず不整合な初回保存が `confirmed` で確定してしまう実バグ** を再現・特定しました。

---

## 実測で特定した不具合と最小修正案

### 課題（高 / P5-2）：初回保存（`initial`）中の別タブ編集割り込みが `notoptions` キャッシュ経由で `confirmed` をすり抜ける

- **該当箇所**:
  - `packages/markdown-m1/src/ConstructionPreservation.php:44-49`
  - `packages/markdown-m1/src/ConstructionJournal.php:26-28` (`assertContinuous()`)
- **再現経路**:
  1. 管理者が初回保存（`operation=initial`）を実行する。
  2. `ConstructionOperations::initialSaveWithAuthors()` → `stable()` → `ConstructionJournal::assertContinuous()` が最初に `get_option(self::key().'_gap', null)` を呼ぶ。この時点では `_gap` オプションは存在しないため、WordPress の同一リクエスト内オブジェクトキャッシュ（`notoptions`）に「`_gap` は存在しない」と記録される。
  3. 続いて `ConstructionTransfer::flush()` が S3 へ初回素材を転送している最中（`_capture` ロック保持中）に、別タブ（または別管理者）が公開記事を保存する。
  4. 別リクエスト側の `ConstructionCapture::effect()` は `_capture` が立っていることを正しく認識し、DB に `ozeki_resilience_construction_local_v2_gap` (`reason: unrecorded_change`) を永続化する。
  5. しかし、初回保存リクエストの 47 行目 `ConstructionJournal::assertContinuous()` はキャッシュを無効化せずに `get_option()` を再呼出しするため、古い `notoptions` キャッシュ（`null`）を読んで素通りし、49 行目の `acknowledge()` で初回保存を **`notice: "confirmed"`, `transfer: "confirmed"` として確定してしまう**。
- **影響**:
  - 初回保存の最中に編集が混入した不整合なベースラインが「確定済み」として保存され、そのままでは `initial` のやり直しも不可（`retry_initial_notice: "incomplete"`）になり、`new_stream` でやり直すしかなくなる。
- **設計原則を守る最小限の対応案**:
  - `ConstructionJournal::assertContinuous()` の冒頭（および `ConstructionJournal::status()` や `ConstructionPreservation::acknowledge()` で `_gap` を再確認する直前）で、キャッシュ陳腐化を防ぐため明示的にキャッシュを破棄してから `get_option()` を読む：
    ```php
    public static function assertContinuous(): void {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(self::key().'_gap', 'options');
            wp_cache_delete('notoptions', 'options');
        }
        if (get_option(self::key().'_gap', null) !== null) {
            throw new \RuntimeException('Construction preservation gap; explicit resolution required');
        }
    }
    ```
  - （備考）`ConstructionOperations::locked()` でも既に `wp_cache_delete(ConstructionJournal::key(), 'options')` による同様の陳腐化対策が採られており、同じ設計方針で最小限に解消できる。
  - なお、`ConstructionPreservation::initial()` 内の `ConstructionOperations::initialSave()` がチェックする `$before !== $after` についても、保護 OFF 中の初回保存では操作ジャーナルは増えず `_gap` のみが立つため、`assertContinuous()` のキャッシュ無効化が唯一の確実な防壁になる。

---

## P5・P6 で健全性が実証できた事項（修正不要・回帰防止資産）

今回追加したスイートにより、以下の変則操作・境界データに対して現行 0.3.11 / 0.3.12 準備版がすでに正しく機能していることが実測で裏付けられました。

- **保護 OFF 運用ミスへの防御（P5-3）**: 保護を OFF にして公開記事を編集した後、新しい初回保存なしで保護 ON に戻そうとしても確実に `incomplete` で拒否される。
- **監視対象外の通常 WP 操作に対する沈黙漏れ防止（P5-5b / P6-1b / P6-4b / P6-6b / P6-7）**: 管理画面の画像回転（`image-editor` AJAX）、TablePress の表複製（`copy_table`）、投稿引き継ぎ付きユーザー削除、投稿一覧の一括編集（Bulk Edit）、リビジョン復元（`revision.php`）の **5 経路すべてが沈黙漏れせず `DETECTED_AS_GAP` で検知**された。
- **原文保持・境界データ耐性（P5-1 / P5-4 / P5-6 / P5-7 / P6-1a / P6-2 / P6-3 / P6-5 / P6-6a）**:
  - 2タブの古い画面上書き・戻る二重再送信、同名ファイル画像 3 連投、記号・`%20` 混在パスワードと日本語スラッグ、別記事 nonce 差し替え拒否、TablePress 数式・JSON 断片セル、206KB Markdown 文書と未変更再保存、ACF チェックボックス全解除、ユーザー権限昇格・メール変更、CF7 バリデーション失敗の非記録と異常ペイロード高速連投、544KB 巨大壊れ HTML 保存すべてが正常・原文無改変で通過。

---

## PR #68（P1〜P4）と合わせた全体優先度（担当 AI 向け引き継ぎ）

PR #68 と本 PR の実測結果を統合すると、次のリリースに向けた修正優先度は以下の順序が合理的です。

1. **P1（PR #68）**: 同時アクセス・公開 CF7 同時着信によるロック競合と恒久 `gap`（`GET_LOCK` 等の有界排他）
2. **P3（PR #68）**: 156 操作＋1MB 画像 6 枚での 256MB 環境 OOM-Kill（メディア二重 base64 省略の全サイズ化＋`begin`/`finish` の局所化）
3. **P5-2（本 PR）**: 初回保存中の別タブ割り込みを素通りさせる `assertContinuous()` の `notoptions` キャッシュ陳腐化修正（数行で直る高効果修正）
4. **P2（PR #68）**: 沈黙漏れ 2 件（TablePress `change_table_id` フック追加・保護中無効化の `register_deactivation_hook`）
5. **P4 / UI（PR #68・本 PR 共通）**: `state=gap` と `transfer=confirmed` 併記表示の明確化、ロック残留対策（P1 の `GET_LOCK` 採用で同時解消可能）

### 検証ゲート
- P5-2 修正後、本スイートの `--cases p5_misuse_and_ops` を再実行し、`p5_2_edit_during_initial_save` で `notice_after_collision === 'incomplete'` かつ初回保存が確定されないこと（および `capture_lock` / `transfer_lock` が残留しないこと）を確認してください。
