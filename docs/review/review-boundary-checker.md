# 審査指摘の横展開チェック

2026-12-07。開発・出荷前の道具。製品の保存・再構築処理には組み込まない。

最新の修正・限定確認は[追跡結果](boundary-followup-results-20261207.md)を参照。現在の台帳は未確認16項目を残し、出荷レビュー完了とは判定しない。以下の初回件数は作成時点の記録である。

## 目的

一箇所の修正と試験成功を、同種の入力経路全体の解消と取り違えないための確認台帳と変更検査。
原本を加工して検査を通すことや、所有プラグインの認証・入力機構を複製することは目的ではない。

| 規則 | 確認すること | 自動化の範囲 |
| --- | --- | --- |
| R1 入力の限定 | 操作に必要な項目だけ取得する | superglobal/REST等の入口を字句解析で抽出。許可項目の追加・分類漏れを検出 |
| R2 認証・権限 | 確認後に記録・利用する。nonce成功と内容検証を区別 | 関連処理の所在と変更を検出。実際の順序と所有側責任は人の確認・既存試験 |
| R3 制御値と参照 | 型・形式・許可値を確認し、別の有効値に黙って加工しない | raw nonce、一括unslashなど既知の局所パターン、検証関数・JSON契約の変更を検出 |
| R4 原文と構造 | 内容保持と入力検証を区別する | 既知の原文へのtext変換・構造化データへのHTML変換例を検出。その他は契約と非改変試験 |
| R5 利用の境界 | 検証前に検索・登録へ渡さない | 使用箇所を抽出。関連検証関数の変更で再確認を要求。汎用のデータフロー証明ではない |
| R6 出力 | HTML・属性・URLなど文脈別に処理する | echo/printを抽出し、人の出力文脈確認を記録。escape関数の存在だけでは合格にしない |
| R7 失敗の扱い | 判定・通知・記録を残し、独立した通常操作を阻止しない | 既存の失敗後継続試験へ接続。例外の存在そのものを禁止しない |
| R8 検査抑制 | 理由が現在のコードに対応する | 理由なしのphpcs抑制、コード/抑制理由変更での確認の失効を検出 |

## 構成

- `tools/review-boundaries/scan-php.php`：PHP標準の `token_get_all(..., TOKEN_PARSE)` で解析。対象PHPをinclude/実行しない。
- `tools/review-boundaries/check.py`：契約一覧、検証根拠、試験参照、許可項目分類を照合する。Python標準ライブラリだけを使用。
- `docs/review/input-boundary-contracts.json`：各箇所の目的、確認基準、状態、根拠関数、試験、未解決の問い。
- `tests/test_review_boundaries.py`：ツール自体の既知不備例／正常例。WordPress・Docker・S3不要。

対象はインストール用PHPの本体入口と `packages/markdown-m1/src/**/*.php`。manifestからファイルを除外する指定は設けない。
原文の変更を防ぐため、ハッシュは解析用にCRLFをLFへ揃えたトークンに対して計算するだけであり、元ファイルを書き換えない。
通常コメント・字下げだけの変更は無視するが、検査抑制の文言・実行コード・リテラルは追跡する。

REST/CF7受信の共有入力処理やPHPから参照する `construction-policy.json`、根拠として列挙した試験の内容も変更検知する。
新しい関数・新しい入力APIの追加は一覧への反映が必要。認識するAPI自体が増えた場合は、検出器と正常/不備例も合わせて追加する。

## 実行

リポジトリのルートから、PHP 8.1+ とPython 3.10+を利用する。

```sh
# 検査ツール自身の不備例と正常例
python3 -B tests/test_review_boundaries.py

# 通常モード：未確認が残れば終了コード2（レビュー完了ではない）
python3 -B tools/review-boundaries/check.py --output /tmp/review-boundaries.json

# CI用：登録済みの未確認を表示しつつ、新規/変更/根拠不足を止める
python3 -B tools/review-boundaries/check.py --inventory-only --output /tmp/review-boundaries.json

# 生の所在一覧。契約の自動生成・自動承認はしない
python3 -B tools/review-boundaries/check.py --discover
```

| 終了コード | 意味 |
| --- | --- |
| 0（通常モード） | 登録不整合と未確認がともにない。ただし脆弱性不存在や審査承認の証明ではない |
| 1 | 未登録・コード変化・根拠変化・分類漏れ・既知の不備パターン・実行失敗など |
| 2 | 登録は整合しているが人の確認が残る。未確認を安全とはみなさない |
| 0（`--inventory-only`） | **一覧と根拠の変更検査だけ**が成功。未確認は残り得る。`release_review_complete` を必ず確認する |

Actionsにはツール自己試験、`--inventory-only`、全結果のログとジョブサマリーを追加した。
既知の未確認を隠さず表示する。緑のCIを「全入力契約が確認済み」と説明してはいけない。
出荷判断で未確認をなくしたと言うには、通常モードの結果と契約内容を確認する。今回のツール導入だけで既存候補を自動的に合格/不合格へ変更しない。

## 現行コードの初期結果

以下はツール作成直後の初期値。65項目を個別評価した結果は[評価記録](boundary-evaluation-20261207.md)を参照。2026-12-07の評価後は、今回対象のうち対応済み42、確認不足20、実際の問題3項目（2種類）。台帳の未解決は23項目（17関数＋6項目群）となった。問題は未修正で、通常モードは引き続きレビュー未完了を返す。

- 55ファイル、67箇所を登録。8箇所は今回までの入力境界修正の根拠を照合済み。
- 59箇所は新しい台帳基準で未確認。加えて6つの項目分類グループが未確認。レポートの未確認数は合計65。
- 未登録箇所・契約とコードの不一致・今回実装した既知不備パターンの検出は0。
- **65件の新しい不具合を発見したという意味ではない。** JSON読取り・DB読取り抑制・画面出力なども、今回の台帳に確認根拠をまだ記載していないため未確認としている。
- 既存の55契約試験、Plugin Check、実WordPress確認の合格を無効にする結果でもない。その試験が何を裏付けるかをこの台帳へ対応付ける作業は別に残る。

優先して確認するのは、`ConstructionCapture::adminBefore/restBefore/receiptBefore` と `ConstructionInput::admin`。
特にpost_status・role・email・url等の制御/メタデータについて、所有側のnonce成功とは別に、どこで型・許可値を検証するかを整理する。
この作業では製品コードに追加の変換・拒否処理は入れていない。

## 確認の更新方法

1. レポートに示された関数と関連入力契約を読む。新しい項目なら制御値・原文・構造化データへ分類する。
2. 所有側とResilience側の検証責任、値の利用先、出力先、失敗時の動作を記す。
3. 必要な既存試験を関連付け、具体的な不足がある時だけ小さな再現例を足す。
4. 人が確認した範囲だけ `reviewed` にする。コードと試験のハッシュを更新する理由を差分に残す。
5. `review-required` を消すためだけにハッシュや状態をまとめて更新しない。検査ツールには承認を一括更新する機能を設けていない。

## 検出器の確認と限界

2026-12-07のWSLでの最終確認：自己試験21件合格（1.422秒）、PHP構文検査合格、現行ソースの一覧検査は不整合0件。通常モードでは未確認65件を理由に終了コード2となる。GitHub Actionsの設定は追加済みだが、今回の差分は未pushであり、リモート実行はまだ確認していない。

21例の自己試験：raw nonce、一括unslash、原文の過剰変換、構造化データへのHTML処理、正しいnonce/原文保持、未登録REST/入力ストリーム/修飾名API、未確認の区別、検証削除、許可項目追加、理由なし/古くなった抑制、根拠試験の欠落/変更、出力/アップロード、CRLF、PHP構文エラー、共有JSON契約変更、CLI終了コード。

汎用のtaint解析や呼出しグラフ解析ではない。動的呼出し・独自ラッパー・未登録API経由の経路、全プラグインの入力意味論を網羅しない。根拠へのリンクは試験を実行した証明ではなく、既存試験はActions等で別に実行する。
非公開作業領域・ソフトウェア非インストール・実行器などの過去の指摘は、既存 `no-software-install.php`、`single-path-boundary.php`、`test_worker_workspace.py` 等の試験を維持する。この入力境界ツールだけでそれらを代替しない。
vendor、Python/PHP実行器、所有プラグイン自体は今回の自動走査対象外。対応範囲の拡張は、具体的な過去指摘と再現例に基づいて別途行う。

## English scope note

This is a development-only review inventory and drift checker, not a security certificate. It tokenizes installed-product PHP without executing it, finds supported input/output/suppression patterns, and checks explicit review evidence and field classifications. Unanswered reviews remain unapproved. CI inventory success does not imply release-review completion. Original content and runtime preservation/reconstruction behavior are not changed.
