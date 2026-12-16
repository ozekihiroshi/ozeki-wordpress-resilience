# 0.3.11 の呼び出し元整理と回帰確認

対象は 80f364e に N-1〜N-3 の作業を重ねた開発版。packages/markdown-m1 の本体 PHP、src、tools の PHP・Python 計71ファイルを確認した。無名関数、vendor、研究用コード、外部の独自連携は集計外。

## 呼び出し元と判断

整理前434定義。PHP のメソッド名・クラス指定・文字列コールバックと Python の構文木から参照候補を抽出し、試験、フック、実行器を区別した。整理後423定義。直接の呼び出しが見つからなかった9定義は ACF、会員、Markdown の HTMLParser.feed が呼ぶ handle_*。同名の呼び出しや動的呼び出しがあるため、この集計は全分岐の実行証明には使わない。

| 廃止した入口・判定 | 現行の経路と試験 |
|---|---|
| ConstructionCapture::withoutCredentials、ConstructionInput::admin、body のスラッシュ解除 | adminBefore → intent で操作の制御値と項目名を選別。受理済み素材の検証は body。construction-input-boundary、review-037、review-039 で区別 |
| ConstructionJob::requirePreparedSoftware、実行器の destination_available | queue・claim・preview と同じ ConstructionPreflight::inspect。construction-dependencies で無効化・版違い・スラッグ競合の通知を確認。preview は tools/construction-job.php が利用するため維持 |
| FlamingoReconstruction::plan、recordedInputPlan、FormMaterials::receiptFieldRules | 初回は initialPlan、日常は recorded。過去の調査 U42・U44 の未使用箇所を廃止。flamingo-initial-contract を常時実行 |
| ConstructionReferenceReview::extend、ConstructionBlocks::capture、ConstructionEmbeds::currentEvaluationContext・imageState | 明示した ReferenceState と extendWithState・captureWithState を使用。参照試験も旧メソッドの反射呼び出しを廃止 |
| AttachmentMaterials::missing、MediaMaterials::scope、旧素材クラスの未使用プロパティ | 初回素材の assertComplete、既存の閲覧条件・保存済み設定の読取りを維持 |

会員の候補値だけを蓄える unchangedCandidates を削除。標準プロフィール4項目は beforeUserMeta で操作・対象ID・選択項目を照合し、投稿と同じ observeSame と SaveOutcome で判定する。既存値は書込み判断時の一致確認にのみ使う。後刻の読み直しを素材にしない。save-outcome-repro で別ID・値違い・複数行を同値扱いしないことを確認。記録形式の変更なし。

## 最終確認

- 契約69件、台帳検査の試験21件が合格。入力境界75項目の整合エラーと未回答は0件。
- dm の一時 Docker、実S3なし。WordPress 7.2、Markdown 0.1.3、WP-Members 3.5.8.3、ACF 6.8.10、TablePress 3.4.1、CF7 6.2.5、Flamingo 2.6.4。
- main、review、native が合格。合計596.607秒。通常操作後66/66、再保存後45/45を登録・照合。両回とも未試行、結果不明、照合待ち、不一致、照合エラーは0件。拒否後の登録、TablePress の記録23からの再開も成功。後片付けエラーなし。
- 試験一覧と実行方法は [current-contracts.md](../../packages/markdown-m1/tests/current-contracts.md)。歴史的な単独試験全部の実行、実S3、配布ZIP、外部からの非公式な直接呼び出しは今回の確認範囲外。
