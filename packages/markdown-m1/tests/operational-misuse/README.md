# Operational Misuse & Edge-Data Simulation (P5-P6 Independent Suite)

既存の回帰試験および PR #68（`tests/operational-stress/`：P1〜P4）とは完全に独立した、**P5（ユーザーの変則 UI 操作・運用ミス）** および **P6（境界データ・プラグイン固有の変則操作・スパム連投）** の追加シミュレーションスイートです。

製品コード・既存テスト・実 S3・`test-web`/`backup-web`・本番には一切触れず、修正前の現行 `main`（`f4cef03`）を隔離 Docker 環境でそのまま実測します。

## 隔離と安全制約

- 固有 ID・所有ラベル `ozeki.isolation=<run-name>` 付きの `--internal` Docker ネットワーク、MariaDB（`192m`）、WordPress（`256m`）を `--cgroup-parent owrsim.slice` 配下で作成します。
- ホストへのポート公開なし、`WP_HTTP_BLOCK_EXTERNAL=true`、`DISABLE_WP_CRON=true`、S3 実接続なし（合成オブジェクトストア `synthetic-store.php`）。
- 終了時（途中失敗含む）に所有ラベルを照合し、本実行が作成したコンテナ・ボリューム・ネットワークのみを撤去します。

## 収録ケース

### `p5_misuse_and_ops`（P5：変則 UI 操作・運用ミス — 7 サブケース）
1. **P5-1**: 2タブで古い画面から上書き保存＋ブラウザ「戻る」相当の同一フォーム二重再送信
2. **P5-2**: 初回保存（`initial`）実行中の別タブからの公開記事更新割り込み
3. **P5-3**: 保護を途中で OFF → 公開記事を編集 → 新しい初回保存なしで保護 ON 再開
4. **P5-4**: 同名ファイル画像（`diagram.png`、中身が異なる 3 枚）の連続アップロード（`-1`, `-2` 自動リネーム）
5. **P5-5**: WordPress 標準の「画像を編集（90度回転）」— REST (`/wp/v2/media/{id}/edit`) と管理画面 AJAX (`image-editor`) の両方
6. **P5-6**: パスワード保護投稿の付与（記号・`%20` 混在）→ 変更 → 解除、および日本語スラッグ変更
7. **P5-7**: 記事 A の nonce を記事 B に差し替えた改ざん送信の拒否と後続の正常保存

### `p6_edge_and_plugin_misuse`（P6：境界データ・プラグイン固有の変則操作・スパム連投 — 7 サブケース）
1. **P6-1**: TablePress の変則セル（数式・`<script>`・JSON断片・CRLF・`%20`・絵文字）保存と、表の複製（`copy_table`）
2. **P6-2**: Markdown Documents の 200KB 極長文書（CRLF・バックスラッシュ・結合文字・コードブロック内ショートコード）のバイト一致と未変更再保存
3. **P6-3**: ACF チェックボックスの全選択 → 部分解除 → 全解除と特殊文字テキスト保存
4. **P6-4**: WP-Members / ユーザー管理の権限昇格（`subscriber`→`author`）・メール変更、および投稿引き継ぎ付きユーザー削除（`reassign`）
5. **P6-5**: CF7＋Flamingo へのバリデーション失敗 3 回＋異常ペイロード有効送信 5 回＋高速連投 5 回
6. **P6-6**: 500KB 巨大壊れ HTML 本文の保存＆`flush` と、投稿一覧の一括編集（Bulk Edit）
7. **P6-7**: WordPress 標準のリビジョン復元（`revision.php` / `wp_restore_post_revision`）

## 実行例（dm ラボ）

```sh
sudo python3 -B tests/operational-misuse/run.py \
  --config tests/operational-misuse/config-dm-gateway.example.json \
  --work-dir /tmp/owr-misuse-run-$(date +%Y%m%d-%H%M%S) \
  --cases p5_misuse_and_ops,p6_edge_and_plugin_misuse
```
