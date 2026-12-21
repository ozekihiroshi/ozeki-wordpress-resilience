# Operational Stress & Misuse Simulation (Independent Suite)

既存の回帰試験（`tests/ordinary-content-game`・`tests/construction-management`・`tests/combined-normal-reconstruction`）とは独立した、運用負荷・同時アクセス・変則操作（あえて変な使い方をするユーザー）向けの追加シミュレーションスイートです。

製品コード・既存テスト・実 S3・`test-web`/`backup-web` には一切変更を加えず、隔離 Docker コンテナ上で現行実装の挙動をそのまま実測します。

## 隔離と安全制約

- 毎回固有 ID と所有ラベル `ozeki.isolation=<run-name>` を付けた `--internal` Docker ネットワーク、使い捨て MariaDB（`192m`）、使い捨て WordPress（`256m`）を作成し、`--cgroup-parent owrsim.slice` 配下で実行します。
- ホストへのポート公開なし、`WP_HTTP_BLOCK_EXTERNAL=true`、`DISABLE_WP_CRON=true`、S3 実接続なし（合成オブジェクトストア `synthetic-store.php` のみ）。
- 終了時（途中失敗時を含む）に所有ラベルを照合し、本実行が作成したコンテナ・ボリューム・ネットワークのみを確実に撤去します。
- 既存の `--work-dir` は拒否し、結果（`result.json`・`resources.jsonl`）は新規ディレクトリに保存します。

## 収録ケース（優先度順）

| ケース | 優先度 | 狙い（実測対象） |
|---|---|---|
| `p1_concurrency` | P1（最優先） | 管理者による並列 REST 保存・同一記事2タブ同時更新・管理者保存と匿名 CF7/Flamingo 送信の同時着信によるロック競合と `gap` 発生・通常保存への影響 |
| `p2_alternate_paths` | P2（最優先） | 非管理者（編集者）の投稿、クイック編集、ゴミ箱移動・復元・完全削除、予約投稿の自動公開、TablePress の複製・ID変更・削除、ユーザー削除、画像編集・参照中画像削除、プラグイン一時無効化中の編集における「沈黙漏れ（未記録なのに `gap` なしで確定扱い）」の有無 |
| `p3_journal_scaling` | P3（高） | 200操作＋複数 1MB 添付画像を段階的に蓄積したときの保存時間・`ConstructionJournal::read()` 時間・PHP ピークメモリ・`wp_options` サイズ・`flush` 時間の推移 |
| `p4_fault_and_misuse` | P4（高） | ジャーナルロック残留（強制終了相当）時の挙動、合成ストレージ一時障害・遅延中の連続保存と回復後 `flush`、変則入力（空タイトル・絵文字・ゼロ幅文字・`</script>` 混在・不正 nonce）の原文保持と拒否 |

## 実行例（dm ラボ）

```sh
sudo python3 tests/operational-stress/run.py \
  --config tests/operational-stress/config-dm-gateway.example.json \
  --work-dir /tmp/owr-operational-stress-$(date +%Y%m%d-%H%M%S) \
  --cases p1_concurrency,p2_alternate_paths,p3_journal_scaling,p4_fault_and_misuse
```

## 判定の見方

本スイートは「全操作がエラー0で完了すること」ではなく、Ozeki Resilience の設計原則に基づき以下を**観測・記録**することを目的とします。

1. **通常業務の保護**: 変則操作や高負荷下でも、WordPress 本体の保存・フォーム送信を HTTP 500 等で破壊しないか。
2. **誠実な状態報告（沈黙漏れの防止）**: 追随できない操作・競合・中断が起きたとき、`confirmed` と偽らず `gap` / 未確定 / 失敗として露出するか。
3. **継続性とスケーリング限界**: 1回の衝突や蓄積・障害で保全が恒久停止または OOM に至る条件がどこにあるか。
