# 保存済み参照と登録結果の再チェック修正（2026-11-29）

## 結果

communityの英語Markdown公開操作に対するリンク未分類・登録ID競合の誤判定を、開発ソースで修正した。同じS3実記録のコピーで旧dev12の失敗と修正後の成功を確認。本番へは未適用。本文・リンク・既存原本・確定履歴・ZIP・タグは変更していない。

## 共通処理の変更

- `ConstructionReferenceReview` は、保存済みのpost-url参照を再解析の入力として利用する。記録されたパス、バイト位置、文字列長、原文の一致、正のIDを確認する。初回台帳と識別子が矛盾する場合は保留する。参照先素材がその時点の初回保存・先行記録にあるかという検査は継続する。
- `ConstructionContract::observedOutputs()` を追加し、通常登録の結果から得られる識別子と、内容が適用可能かどうかを分けた。既存の `outputs()` は完全な契約と対象IDの整合を要求する従来の境界を維持する。
- 再チェックでは実際の観測結果と保存済みoutputsを比較する。内容の不完全さだけで空になった値をID競合と誤認しない。対象IDと結果IDの不一致、保存済みoutputsと結果の不一致は保留する。欠落outputsの追補も完全な契約・対象一致の場合に限る。

復旧側でURLを検索・推測する処理や、本文の削除・置換による回避は追加していない。保存形式・スキーマの変更はない。過去に作られた不完全なチェック結果も書き換えていない。

## 確認

今回の実記録は、S3の初回保存のcontent.json、initial-references.json、authors.jsonと、確定済み操作原本をGETして非公開領域へ取得した。試験側で投稿者を作成・補充していない。取得したファイルはGitへ入れていない。

|ケース|結果|
|---|---|
|実際のMarkdown公開操作：初回リンク台帳なし、後続の保存済み参照あり|操作3のafter理由が空。旧dev12ではリンク未分類とID競合を再現。|
|参照先の記事素材をコピー側から除く|reference_material_not_recordedで保留。|
|保存済みリンク参照をコピー側から除く|未分類のまま保留。結果ID自体が一致する場合、ID競合にはしない。|
|参照の文字列が原文と違う|reference_evidence_conflictで保留。|
|初回台帳と日常記録が同じURLへ異なるIDを示す|reference_evidence_conflictで保留。|
|通常登録の結果IDが異なる|registration_identity_conflictで保留。|
|保存済みoutputsのIDが異なる|registration_identity_conflictで保留。|

負例は取得した実記録のメモリ上のコピーで作成し、元の取得ファイル・原本を変更していない。全試験で入力オブジェクト不変を確認。合成データによる同等7ケースも追加した。

ローカルWSLの独立PHPプロセス：実記録7ケース約0.19秒、合成7ケース約0.002秒。既存dmの復旧PHPコンテナ内の独立プロセス：実記録7ケース0.1864秒、終了0。WordPressを起動せずDB・S3へ書き込まない検査であり、新コンテナは作成していない。PHP構文と既存reference-review / results / operations試験も成功。

合成ケースをGitHub Actions定義に追加したが、push・Actions実行は今回行っていない。実記録は非公開の外部引数でのみ使用する。

## 範囲と残ること

今回のリンクとIDの誤判定の修正確認であり、初回保存の他の不足17項目全体、WordPressの通常登録、実ブラウザ利用、サイト全体の再構築の合格を意味しない。本番は引き続きdev12である。新ZIP、申請、審査メール返信は行っていない。

証拠はローカル `D:/workspace/wp-rescue/release-readiness/community-dev12-english-column-20261129/` のprivate-review-fixture.json（非公開）、review-comparison.json、dev12-review-test.log、fixed-review-test.log。dmの確認記録は `/tmp/owr-reference-fix-20261129/result.txt`。
