# Ozeki Resilience 0.3.8 candidate

2026-12-07 JST。入力境界の審査指摘に対応する候補。未提出・公開未承認。

最新の確認済み候補は **candidate.2**。candidate.1は保全し、下記の独立レビュー後の整理だけを反映した。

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

## Candidate.2 — independent review follow-up

2026-12-07。独立レビューの軽微3点を整理した。製品ソースコミット：`040ba58f18a9518ea7e949036fac614fe4b17b31`（作業ブランチ）。

1. `ConstructionCapture.php` が `AdminControl.php` を明示的に読み込む。試験側での依存補完を削除し、単体読み込みを含む関連試験が成立することを確認。
2. ACF import制御の不要な `phpcs:ignore` を削除。TablePress IDのコメントを実際のサニタイズ・形式検証に合わせた。
3. 日本語README `RAADME-jp.md` の確認範囲リンクを0.3.8へ合わせた。日本語READMEは従来どおりリポジトリで公開する文書であり、候補ZIPの収録ファイル追加は行っていない。

| 配布物 | bytes | SHA-256 |
| --- | ---: | --- |
| `ozeki-resilience-0.3.8-candidate.2.zip` | 8,319,195 | `d37166f216348b9d77793b9ff1964f01401a24a09ef06be59f90d3302407e076` |
| `reconstruction-worker-0.3.8-candidate.2.zip` | 176,978 | `a119448be0192faab49c420a4e3cc01f8b5a4b126ffd68a32ce86cd4a7a5c32e` |

保管先は上記と同じ。両アーカイブともcandidate.1との差分は `src/ConstructionCapture.php` のみ。既存candidate.1のハッシュ不変、candidate.2の全製品ファイルと作業ソースの一致、ZIP破損なしを確認した。vendorはcandidate.1の同じバイト列を使用。

- 関連試験：`review-037-boundary.php`、`construction-opaque-source.php`（依存先の契約試験も実行）とPHP構文検査に合格。
- **candidate.2 ZIPから展開したsrcでも同じ関連試験に合格。** 試験用にAdminControlを補完せず、製品の依存宣言を使う。
- **既存backup-webのPlugin Check 2.2.0：exit 0、`Success: Checks complete. No errors found.`、stderrなし。** 稼働プラグインは置換せず一時展開先のみ検査。
- 今回の再確認は軽微差分に関連する範囲に限定。55件一式・実WordPress境界確認・Actionsの前節の結果はcandidate.1時点のもので、candidate.2で再実行したとは扱わない。
- 本番・既存S3原本と履歴・ZIP・タグ・研究側の変更は保全。申請・メール送信は未実施。candidate.2の変更はまだmainへ取り込んでいない。

For the next review: candidate.2 makes the capture class's AdminControl dependency explicit, removes an obsolete suppression comment and aligns the Japanese documentation link. Original content handling, the reference format and normal-registration behavior are unchanged. Related contracts pass against the actual candidate.2 ZIP, and Plugin Check reports no findings. This does not constitute directory approval or a general claim that no vulnerabilities exist.

## Candidate.3 の提出準備

0.3.8 candidate.3 は未提出。提出用ファイル名は ozeki-resilience-0.3.8.zip。candidate.3とバイト一致し、SHA-256 は e41963884c7fec372360495885b15b56d9d87b703767c5b12088f49cdfed71bd。別配布の対応実行器は 8f02be2eef35bf65447d1fd37103b47a7b91c350bef0d7930e42c8c437b2ca75。既存ZIPは保持した。

ACF未準備の通知・保留を初回と後続のACF依存操作に限定し、独立したページ登録を継続する。PHPの空一覧の受け渡しと日英の再開案内を修正した。軽量契約61件合格。dmの既存環境でcandidate.3 ZIPにPlugin Checkを実施しエラーなし。今回の最終ZIPで実S3往復を繰り返したものではない。残る確認範囲は[追跡記録](../review/boundary-followup-results-20261207.md)を参照。
