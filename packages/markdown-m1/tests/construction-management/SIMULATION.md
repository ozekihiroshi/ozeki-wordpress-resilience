# S3なしの再構築シミュレーション

製品の復旧コードは変更せず、通常操作→初回保存／自動記録→管理画面からの保全確定／再構築要求→通常登録→利用→再保存→別環境への再構築を実行する。

## 実行

```sh
python3 tests/construction-management/run-plugins.py \
  --config tests/construction-management/simulation-dm.example.json \
  --work-dir /tmp/owr-simulation-unique-run \
  --cases main,review,native
```

設定例のパスはdmの既存キャッシュを指す。別の実行環境ではdockerコマンド配列、wp_cli、WordPress展開ディレクトリ、各プラグインZIPのパスを変更する。素材は事前に正規配布元から準備する。試験中に最新版を自動取得しない。既存ZIPの書換えはしない。

`source` は保存元の版指定。省略可能な `destination` はsourceと同じ構造で、復旧先と再再構築先の版を指定する。省略時はsourceと同じ。WordPressはpath/version、各プラグインはpath/slug/versionを指定する。全6プラグインは主シナリオの前提。実導入版が指定と違えば失敗する。古い素材→新しい版という互換性試験は、両方の実物を準備して指定する。版指定機能があるだけで異版互換性確認済みとはしない。

## 選択ケース

| 名前 | 内容 | 前提 |
|---|---|---|
| main | 各対応データ・埋込み・画像操作・会員制限の記録と二世代の再構築、編集・再保存 | 必須 |
| review | 実WordPressの安全境界、Markdown原文保持と表示、再保存、未知ショートコードの原文一致、対応画像の参照不足と未対応ブロックの診断 | main成功後 |
| native | 投稿、メニューの保存ラベル／参照、意図的不一致の拒否、会員公開API読み戻し | main成功後 |

mainだけを選択可能。review/nativeは独立に追加可能。未知名・重複・mainなしは拒否する。未選択はnot_selectedであり合格ではない。主シナリオの一部を消して成功扱いにする機能は設けない。画像専用の詳細な回転・切抜き等の既存試験は別ランナーであり、今回この選択一覧には含めていない。

## 隔離と結果

毎回固有名・所有ラベルを付けた内部Dockerネットワークと3サイトを新規作成する。ホストへのポート公開なし、外部HTTP禁止、メールは合成試験内へ収容する。S3は使わず、合成素材のローカル保全経路を通す。復旧先の標準サンプル記事のみ準備時に通常削除し、意図的に異なる新IDを発行させる。これは再構築による既存データの削除ではない。

既存作業ディレクトリを拒否する。終了時にはこの実行が作成したラベル付きコンテナー・ボリューム・ネットワークだけを撤去する。途中失敗も同じ。作業ディレクトリ内の合成データとresult.jsonは診断のため残す。

result.jsonに指定構成、WordPress一式／プラグインZIP／WP-CLIのSHA-256、実導入版、選択ケース別結果・秒数、環境準備秒数、全体秒数、共通台帳、後片付け結果を記録する。準備時間を除外して総時間と称しない。Dockerイメージは再現性が必要ならdigest指定を用いる。今回の例はタグ指定なので、タグの将来の同一性までは保証しない。

## 制約

現時点では同じ6プラグインを使う代表シナリオであり、全機能／全組合せの保証ではない。認証付きHTTP／RESTとCLIでの確認でありブラウザのJavaScript操作確認ではない。S3/IAM、公開先の非公開維持、配布ZIP、Plugin Checkは別の出荷確認。GitHub Actionsのcontracts.ymlではDocker/S3を使わないCLI拒否試験と共通台帳・読み戻し等の軽量試験を実行する。実WordPressによる往復は別途このランナーで実行する。

## 2026-11-29：通常編集パターンと保存時の充足判定

原因は、手書きの対応ブロック・属性と既存試験の入力例が同じ狭い範囲に収まり、初回保存のサイズ別画像URLが本文の判定へ渡っていなかったこと。保存転送の成功と、再構築素材の充足も別に表示できていなかった。

`../construction-source-patterns.php` は実装の許可リストから入力を生成せず、通常の編集例（背景色、表、ボタン、画像サイズ、内部リンク、Markdownのコード例）を使う。IDを変えて参照だけが変わり、値・原文が変わらないこと、不明な入力は保留になることを確認する。25項目と既存の契約試験をS3なしで実行し、Actionsにも追加した。Actions上の実行結果はこの段階では未確認。

`source-patterns-runtime.php` は既存dmの非公開WordPress向け。新コンテナーを作らず、`--skip-plugins=ozeki-resilience` で一時領域のソースを読み込み、合成データだけを通常登録する。作成した対象は終了時に通常APIで削除する。本番から複製した既存データ・既存記録・インストール済みプラグインを置換しない。初回と日常の参照判定、通常登録・表示・編集・再保存・二回目の登録、ファイル不足・対象外・旧受信入力不足・CF7設定の保留を19項目確認。最終実行の試験本体は約0.4秒（SSH、転送、WP起動は含まない）。完全なワーカー・ブラウザ・S3往復試験ではない。

入力原本は変更しない。`construction/source-assessment.json` に対応素材・不足・対象外・旧入力なし・安全確認待ちを記録する。保全確定と素材充足は別の状態であり、後の日常保存でも初回の制約を消さない。現時点の充足判定対象は投稿・固定ページ・Markdown・添付・Flamingo入力の有無・CF7設定。全アダプターの意味上の完全性を証明するものではない。

新しい初回参照記録はschema 3。旧schema 1/2の読み取りは維持するが、過去の不足を後から推測して追加しない。旧リーダーはschema 3を拒否する。新しい `post-url` は通常登録の戻り値または標準の `get_permalink()` から取得する。再構築側でURLやIDを組み立てない。

SVGは自動適用対象外であり、原本不足とは区別するが黙って成功扱いにはしない。旧Flamingo出力から登録入力を逆算しない。未知のブロック・属性、参照が食い違う旧画像、未対応のMarkdown文脈、CF7の未知設定は保留する。実装済みの範囲を超える種類は、保存元の意味と通常登録経路を確認してから追加する。未知形式を自動的に許可する機構ではない。

CF7の実素材75は `flamingo_email/name/subject` にフォーム項目を指定する設定だった。正規CF7の `wpcf7_flamingo_get_value()` はこれをメールタグとして解釈する。単一の実在するフォーム項目指定を認め、特殊タグ・未知命令・存在しない項目は保留する。既存S3原本を読み取り専用で照合し、当該設定は問題なし、入力不変を確認した。

今回、communityの14件を新方式で取り直したわけではなく、全件解消とは判定していない。本番・原本・履歴・ZIP・タグは未変更、公開・申請・メール返信は未実施。

## 2026-11-29: communityで保留された14件の実素材確認

既存dmの非公開WordPressで実施。S3は既存の確定素材を読み取るだけとし、現在のcommunityからは参照先URL・画像情報・原文ハッシュ・元ファイル名の有無だけを読み取った。14件すべて原文ハッシュ一致。新しい保全点の作成、完全ワーカー実行、本番更新は行っていない。更新した保存側の参照抽出をメモリ内で適用し、通常API登録・管理者としてのサーバー側表示・編集再保存・再保存時の参照抽出を確認した。

| 元ID | 結果 | 残る条件 |
| --- | --- | --- |
| 9, 11, 39, 88, 90 | 本文の通常登録・表示・再保存が成立 | この試験範囲では参照先未完了なし |
| 6, 37, 109, 115 | 本文自体は通常登録・表示・再保存が成立 | リンク先10/38/40は未検証、45/46は未対応ダウンロード機能を含む。リンク先利用まで完了とはしない |
| 15 | 保留 | 旧URL /archives/3815 の対象を保存元の確定参照から識別できない。URLが壊れているとは断定しない |
| 45, 46, 119 | 保留 | Download Monitorのdownload / dlm_no_access。通常登録契約の対象外。除去や実行で帳尻を合わせない |
| 58 | 保留 | 埋込み元Markdown62の通常取込みが元ファイル名なしで失敗。原文欠落ではない。保存元にも当該ファイル名がない |

Markdown62について現在の取込み経路はファイル名を必須とする。存在しない名前を作らず、保存時に normal_markdown_import_filename_missing として検出し、参照元58も referenced_content_incomplete:62 とすることを確認した。ファイル取込み由来でない文書の通常編集登録経路は別途判断が必要であり、この確認では実装していない。

今回追加した共通修正は、core/queryのcategory/post_tag参照を保存時に明示すること、Markdownの日本語・英語リンクラベルを同じ構文として扱うこと、明示的な保存元参照表がある場合に復旧先DBで補完しないこと、通常取込み必須条件と参照先未完了を保存側で判定すること。元原文は変換しない。登録後IDとURLは通常API結果から取得する。

正常9件では原文不変・編集保存値一致・再捕捉の保留理由なしを確認した。ただし表示は下書きに対する管理者のサーバーレンダリングであり、ブラウザ、非会員・会員の利用、公開動作、サイト全体の再再構築を確認した結果ではない。依存ページを下書き登録した場合は識別のためだけで、本文完了に数えない。今回CF7は87/89の通常登録を用いた。CF7 75の全ワーカー経路は未確認。

最終試験本体1.28秒（S3読取り・SSH・WP起動を除外）。作成対象はfinallyで通常削除APIにより片付けた。根拠はrelease-readiness/community-upgrade-034-dev2のfourteen-diagnostic.json、fourteen-registration.json、source-inventory-14.jsonと対応スクリプト。原文一式は診断用ファイルに出力しない。

ローカルのsource-patterns、management、safety、shipping、normal-dispatch、results、readback確認は成功。Actions実行・push・ZIP作成・申請・メール送信は今回行っていない。

## 2026-11-29: remaining URL and Markdown registration conditions

The former URL wording refers to an earlier URL format still present in the article, not an old preservation point. `/archives/3815` returns HTTP 301 to `/demand-response-and-renewable-energy-2015/`, whose normal WordPress identity is post 15. The source MU plugin `ceri-legacy-redirect.php` explicitly performs this redirect. `url_to_postid()` alone returns 0 and post 3815 does not exist. Therefore the earlier unresolved-reference diagnosis did not establish a broken link. No production content or redirect was changed.

Source capture now observes permanent same-site redirects for unresolved explicit links and records the status, destination URL and exact known source identity in the reference span. The follower still substitutes only recorded references. It does not load source redirect code, request the old site, or infer IDs from URL numbers. Observation is limited to eight requests per PHP execution, two seconds each, no redirect following, no cookies, no query/administrative/PHP routes. Off-site, temporary, chained/unresolved redirects remain held. This can add up to roughly 16 seconds of request waiting in the worst case; it is not a zero-cost operation. dm initially timed out at two seconds; a diagnostic eight-second request received 301, and a subsequent normal two-second capture recorded the reference with no reasons. No existing S3 object was rewritten. Availability of the observation remains a preparation condition, not a guarantee under load.

Markdown 62 has intact source text but no original filename, also on the source site. The unchanged Markdown Documents editor accepts new documents with source text and a title without any filename. The existing editor save hook was exercised in dm: exact source equality, ordinary shortcode rendering and edit/resave equality passed; no filename metadata was fabricated. Test body 0.1 seconds, created drafts removed. Page58 has other links (including post68); the first combined attempt stopped on the missing separately registered post68 reference. The subsequent test isolated the document embed and does not claim complete page58 reconstruction.

New baseline capture records `registration.method` as `markdown.editor` when there is no filename, or `markdown.import` with the real filename. Invalid existing filenames remain held. The worker follows that recorded route; the editor route uses the ordinary new-document HTTP form and verifies the exported source. Old material without a route does not silently switch to this new method. Missing source still holds the document and dependent pages. Original filename, if present, remains preserved; no synthetic name or internal metadata repair is introduced.

Validation: the actual normal plugin save hook and administrator server-rendered embed passed on dm; the new HTTP client's form inputs and refusal of missing controls passed with a lightweight transport fixture. The actual HTTP new-document client and full worker round trip have not yet been exercised. Source-patterns, initial-content, safety, shipping, normal-dispatch, results and readback checks passed. This is not a browser/member/full-site completion claim.

Download Monitor is outside the supported reconstruction scope. Its `download` and `dlm_no_access` commands in items45/46/119 remain held; original text is kept and is not replaced with a working-looking substitute. No ZIP, production site, original/history, submission or review email was changed.

## 2026-11-29: 保存 → チェック → 参照追加 → 再チェック

実S3へ転送する共通のConstructionTransfer::flushに接続した。初回保存も日常保存も、原本と操作記録のput/read-back後にConstructionReferenceReviewを実行し、追加参照と判定を別オブジェクトへput/read-backしてから確定参照を作る。判定対象は「保存済み素材と記録順の登録結果から再構築に必要な参照を解釈できるか」であり、現サイトのリンク生存確認ではない。通常保存から自動HTTP転送観測を外し、参照チェックから現在DBのget_post/get_termによる存在判定も外した。

追加情報は原本・正式履歴とは別に保存し、元契約・記録範囲のハッシュで結び付ける。取得対象、取得方式、根拠、追加内容、追加前後の不足を記録する。公開側の処理にスクリプト生成・自己書換え・自動学習・恒久化判断は含めない。開発側でこの記録を読み、通常のコードレビューと試験を経て恒久化を判断する。画面は追加参照と未完了理由を日英で案内する。

現在の取得規則は、既知の投稿/ページ/Markdown構文を保存済みURL・画像参照一覧と照合して不足spanを追加する処理、および通常登録の保存済み戻り値から欠落した登録結果IDを取得する処理。入力本文・原文・登録結果は変えない。未知の構文、根拠なし、矛盾、将来の操作にしかない参照は未完了。原本の保全と再構築に必要な情報の充足は区別する。未知の第三者プラグインを自動的に対応させる仕組みではない。

新しい確定参照はowr-construction-commit-experiment-2。旧版が追加参照を無視して読まないようにする。初回原本と操作履歴の形式・既存オブジェクトは変更しない。新リーダーは旧確定参照1も読むが、その読取り時に追加取得しない。復旧先は保存済み追加記録だけを適用し、参照を推測・取得しない。

確認結果:
- ローカルおよび既存dmコンテナで実Store/Transferとメモリー輸送を使用。初回/日常保存で不足参照を追加し再チェック、取得方法記録、再試行の同一結果、元記録不変、旧記録読取り、参照根拠の矛盾/将来参照/未知参照の保留を確認。
- 追加記録のアップロードを故障させた場合、原本は残り、確定参照は作られないことを確認。
- 既存dm WordPressの通常APIで合成の非公開ページを作成し、保存時の参照抽出漏れを意図的に作って検出/追加/再チェック。新IDで通常登録、管理者のサーバー側表示、編集再保存まで成立。試験本体0.089秒。作成4ページは通常APIで削除。DBの既存設定/履歴を変更しない。
- 実S3への書込み・新ZIP作成・本番更新・申請・メール送信・pushは未実施。HTTP新規Markdown登録と実ページ58全体の利用確認の完了を意味しない。

再現: tests/construction-reference-review.php（軽量、CI対象）。WordPress実行: tests/construction-management/reference-review-runtime.phpを既存dmの一時領域に置き、--skip-plugins=ozeki-resilience --user=1で実行。新環境は不要。S3輸送をメモリーに置き換え、製品の保存処理自体を通す。

## 2026-11-29: 保存時チェックを通した実素材のHTTP登録確認

既存dmの非公開WordPressのみを使用。既存S3は読取り専用。対象はページ58、その参照先57/68、Markdown62、TablePress表1、CF7フォーム75。原文一式を診断ファイルへ書き出さず、必要対象だけをプロセス間メモリーで扱った。通常HTTPリクエストは既存の認証を使用し、試験トークン付き要求に限ってResilienceの自動記録を外し、既存の隔離履歴への試験混入を防いだ。保存チェックは同じ製品Store/Transferをメモリー輸送で明示実行した。HTTP操作の自動記録を含む全ワーカー往復試験ではない。

最初の選択に57が含まれず、保存チェックが reference_material_not_recorded:post:57 を検出して停止した。既存原本には57があり、これは試験側の対象選択漏れであって本番の保存漏れではない。57を選択に追加した後、素材の参照チェックは充足。初回再チェックで自動追加された参照は0件（新しい保存側抽出で既に必要参照を記録）。Markdown62の通常編集登録経路は保存側で明示。原文・元ファイル名を作り変えていない。

| 対象 | 最終結果 |
| --- | --- |
| Markdown62 | 既存の新規編集HTTPフォームで登録、通常エクスポートと入力原文一致、直接表示とページ58への埋込みを文書ID付きHTMLマーカーで確認、HTTP編集再保存と再エクスポート一致 |
| TablePress表1 | 通常HTTP取込み、表の値/設定/可視性の照合、通常編集再保存成功。ページ68内の表表示は未確認 |
| ページ57 | 通常REST登録、管理者HTTP表示、編集再保存成功。会員ログイン試験ではない |
| ページ58 | 本文登録、Markdown埋込み表示、編集再保存成功。ただし参照先68は未完了であり、全体成功とはしない |
| CF7フォーム75 | HTTP実行器のvalidateが flamingo_email を拒否。入力に設定は存在し、保存側のConstructionSafetyは定義済みフォーム項目として認識する。素材不足ではなく、保存側と実行器の対応規則の不一致。設定を削って通すことはしていない |
| ページ68 | フォーム75の正常登録結果がないため保留。post:75 を推測で埋めていない |

途中の試験でMarkdownのpost-url結果の引渡しが抜けた。製品の既存実行器が使用する通常のget_permalink結果取得を試験へ接続して再確認した。新しいURLを文字列で組み立てたり、固定ID対応表を投入したりしていない。

再保存では未完了68の空枠を完了対象に含めず、成功した文書/ページだけで素材を選択。その結果、58から68への未解決参照を検出し、再保存の参照チェックもincompleteとなった。空枠のIDがあるだけで成功と判定しなかったことを確認した。

最終実行42.105秒（HTTPログイン・S3読取り・保存チェック・登録・表示・編集を含む。片付け前まで）。HTTPの表示は管理者としての確認で、非会員/会員の閲覧条件は今回の範囲外。元素材の会員制限を無制限公開に変えたという意味ではなく、試験コピーはサーバー認証とWordPress非公開設定の下で操作した。

試験対象（最終回341/342/343/344および試験表5）は通常削除で片付けた。一時HTTP試験ガードとトークンも削除。証拠: release-readiness/community-upgrade-034-dev2/http-registration-result.json、http-registration-check.py、http-materials.php。本番・既存S3原本/履歴・ZIPは未変更。CF7の規則不一致は未修正であり、申請・メール返信・pushは行っていない。

## 2026-11-29: CF7追加設定の保存側・HTTP実行器の規則統一

上記のCF7保留を修正。原因は追加設定の許可規則をPHPとPythonに別々に持っていたこと。`src/cf7-additional-settings.json`を両側から使用し、通常の真偽値設定と、フォームに定義された項目を参照するFlamingo email/name/subject設定を同じ規則で判定する。設定文字列は変換・削除しない。未知の設定、存在しない項目への参照は引き続き保留する。これは追加設定についての共通契約であり、CF7の全入力検証を同一化したという主張ではない。

`tests/cf7-settings-parity.py`で12例のPHP/Python判定一致と正常入力全体の不変を確認。CRLF、独自項目名、欠落項目、未知の設定、エスケープされたタグ、不完全なタグも含む。Actionsの既存contractsワークフローに追加した（今回pushとリモートActions実行はしていない）。既存source-patterns、reference-review、normal-dispatch試験も成功。

既存dm・同じ選択素材・同じHTTP登録経路で再確認。原本はS3から読取りのみ、保存チェックの輸送はメモリー。試験コピーはサーバー認証とWordPress非公開設定を維持。

| 対象 | 確認結果 |
| --- | --- |
| フォーム75 | 元の設定を削らず通常CF7 RESTで登録。全入力項目を読み戻して照合。タイトルを通常編集して再保存後も追加設定を含め一致。CF7設定エラー0件 |
| ページ68 | 通常REST登録、新IDのフォームと表のHTTP表示をHTMLマーカーで確認、本文編集・再保存と読み戻し一致 |
| ページ58 | 通常REST登録、Markdown埋込みのHTTP表示、本文編集・再保存と読み戻し一致。参照先68も登録完了 |
| 参照先57・Markdown62・表1 | 通常登録・利用・編集再保存も成功。Markdownは通常エクスポートと原文が一致 |
| 保存時・再保存時の参照チェック | 両方complete、残る不足0件、追加参照0件。既存の保存側抽出で必要な参照が記録されていた |

所要47.562秒（S3読取り・HTTPログイン・保存チェック・登録・表示・編集再保存を含み、片付け前まで）。試験投稿353/354/355/356/359と表6を通常APIで削除、一時ガード・トークンも除去。TablePress台帳は元の表1のみを維持し、採番は巻き戻していない。

今回の「利用」は管理者の認証付きHTTP表示・編集の確認。問い合わせの実送信、会員/非会員の閲覧条件、HTTP自動記録を含む全ワーカーの再再構築は未実施で、今回の成功には含めない。S3への新規書込みもない。証拠は上記同名の結果JSONを今回実行結果で更新。試験ハーネスは配布外のrelease-readinessに維持。

本番・既存の原本/履歴・ZIP・タグは未変更。dev2 ZIPおよび旧rc.23 ZIPのSHA-256不変を確認。申請・メール返信は引き続き保留。

## Input boundary follow-up

Use the existing dm configuration with `run-plugins.py --config CONFIG --work-dir NEW_RESULTS --cases boundaries`. This selects one disposable source and its database. Run it sequentially with the three-site scenario to stay within the dm memory limit. It uses the synthetic object transport, records owner outcomes and checks the following registration after a failure. The normal cleanup checks resource ownership and removes the disposable containers, volumes and network.
