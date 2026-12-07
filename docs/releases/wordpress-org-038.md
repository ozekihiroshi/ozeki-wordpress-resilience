# Ozeki Resilience 0.3.8 candidate

2026-12-07 JST。入力境界の審査指摘に対応する候補。未提出・公開未承認。

- 作業ブランチ：`codex/review-037-input-boundary`。
- [修正方針・AI提案への回答・境界確認](../proposals/review-037-input-boundary-response-20261207.md)。
- 提出済み0.3.7のZIP・タグ、本番、S3原本と履歴は変更しない。
- 保存形式・純粋時点評価・通常登録による再構築方式の変更はない。
- 候補は別名のZIPと対応実行器を作成し、検査後に結果を追記する。申請とメール返信は最終候補の確認後に判断する。

## Candidate status / 候補の状態

This is an unsubmitted 0.3.8 candidate, not an approved directory release. Original materials and structured values remain unchanged. Fixed controls and references are validated without silently normalizing malformed values into accepted inputs.

軽量契約55件・PHP構文検査、既存dm test-webでの実WordPress境界確認に合格。候補ZIP自体の検査も以下のとおり完了。

## Verified candidate / 確認済み候補

- 製品ソースコミット：`3ee52e0b676a49d3291133bc600f0e7f7967faae`。
- 保管先：`D:/workspace/wp-rescue/release-readiness/wordpress-org-038-candidate-20261207/`。
- プラグイン：`ozeki-resilience-0.3.8-candidate.1.zip`（8,319,154 bytes）。SHA-256 `2d0a5d8cfae9a941ead33cdea00f71a68d286965588b421c352bca4b5c851c4f`。
- 対応実行器：`reconstruction-worker-0.3.8-candidate.1.zip`（176,937 bytes）。SHA-256 `c7a22ad83a24135b1ad840163452968b951a5f484f8510c6b3307d37d10d82ad`。
- 0.3.7との差分は製品コード4ファイルとREADME・readme.txt・版ヘッダー。追加・削除ファイルなし、vendorの内容変更なし。
- ZIP全ファイルと作業ソース、対応実行器の全ファイルを照合。既存0.3.7のハッシュを再確認。
- **Plugin Check 2.2.0：exit 0、`Success: Checks complete. No errors found.`、stderrなし。** 既存backup-webの一時展開先を検査し、稼働版は置換していない。
- **ZIPから展開したコードで実WordPress境界試験に合格。** 既存test-web、PHP上限256MiB、DBトランザクションのロールバック、HTTP・メール遮断、S3転送なし。
- 実WordPressのnonce／権限、JSON参照、通常投稿更新、原文保持、秘密項目除外、TablePress 3.4.1の長いID／無効IDを確認。WP-CLIのredirect filter警告は試験内の意図的な呼出しによるものであり、試験は終了コード0。

候補作成中、照合スクリプトのvendorパス除外とWindows/WSLのGitパスの不備を修正した。製品コードの変更・ZIPの再作成で通したものではなく、完成した同じZIPを再照合している。

候補作成時点では、審査補足とメール返信は上記保管先に下書きのみ作成し、main取り込み・GitHub Actions・稼働版への導入更新・実S3一巡・申請・メール送信は実施していない。

## Main integration / mainへの取り込み

2026-12-07、上記候補確認後の依頼に基づき、修正差分と確認記録を最終確認してmainへの取り込み対象とした。新たな製品コード変更はなく、候補ZIP・対応実行器の再作成も行わない。
取り込みコミットの `Offline recovery contracts`（PHP 8.1 / 8.3）を確認対象とする。push時のActionsは配布ZIPを作成しない設定であり、申請・メール返信も行わない。実行結果はGitHub Actionsの該当mainコミットに紐付く記録で確認する。
