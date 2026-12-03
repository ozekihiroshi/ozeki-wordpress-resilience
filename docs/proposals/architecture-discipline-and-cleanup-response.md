# 設計原則・整理案への技術回答（Q1〜Q6）

2026-12-01。対象は main `1d0a930c9068be741f48d58f21f19246d7f267be`。
[オーナー案](architecture-discipline-and-cleanup.md)に対する読取り調査と設計上の評価です。コード変更・ブランチ変更・試験実行はしていません。本書だけを追加し、commit / push はしていません。

## 結論

**単一方式へ整理する方向に賛成です。ただし「旧ファイルだから削除」ではなく、「旧復旧・保存介入は削除し、現在も使う素材取得・形式検証・障害記録は責務に沿って移す」という整理が必要です。**

案の前提には、次の訂正があります。

1. **`RecoveryWorkspace` が現行モードで実行されない、という判断は不正確です。** `Plugin::boot()` は新方式の管理機能を起動した後も処理を続け、管理画面通知から同クラスを呼びます。`SetupReadiness::local()` にも依存があります。直接 `Construction*.php` から参照されないことは、起動経路全体で未使用である証拠にはなりません。
2. `Plugin::before()` の原文保存介入は、新方式なら先頭で戻ります。したがって指摘された `validatedMarkdown()` のその呼出しは回避されます。しかし、**同じ `boot()` 内の表示フィルターやMarkdown内部メタの補正まで無効にはなっていません。**
3. 文書の「本番で誰も使用していない」は、外部の一般利用者がいないという意味なら理解できます。しかし、この会話ではcommunityでの本番運用・更新確認を行っています。互換性を今後保証しない判断は可能ですが、既存自社環境の状態を存在しないものとして扱うことはできません。
4. 旧コードの存在が審査の繰り返しの原因だった、とまでは断定できません。不要経路の削除は有効ですが、新方式にも原文保全・作業領域・入力境界があり、その説明責任は残ります。

## Q1. 完全削除に見落とし・隠れた依存はあるか

**あります。提案の12ファイルをそのまま削除すると、現行方式も壊れます。旧方式の完全撤去そのものが不可能という意味ではありません。**

| 接点 | 現行コードの事実 | 整理時の扱い |
|---|---|---|
| 起動時の読込み | エントリーファイルが `Store.php`、`SiteSnapshot.php`、`Plugin.php` を無条件に読み、それらが削除候補を `require_once` する | ファイル削除と読込み整理を同じ変更単位にする。新方式選択済みでも読込みエラーは起きる |
| 旧表示・編集フック | `Plugin.php:32`以降の revision、shortcode、投稿保存、TablePress表示、`the_content` のフックがモードにかかわらず登録される | 旧復旧用のマーカー依存処理として切り分ける。通常登録後の表示を所有プラグインへ委ねる方針と整合させる |
| 作業領域 | `Plugin.php:59`付近の管理画面通知、`SetupReadiness.php:33`付近が `RecoveryWorkspace` に依存 | PHP内復旧の通知・準備条件を撤去し、外部実行器の準備確認に分ける |
| 初回保存の定義 | `SiteSnapshot::data()` が `UpdateContract::OPTIONS/options()/author()` を使う。`save()/load()` は同クラスの形式定数を使う | 初回素材の定義・検証を移す。旧再生用の `apply()` 等とは分ける |
| 参照元情報 | `SiteSnapshot::capture()/save()/load()` が `ReferenceContext::capture()/merge()` と形式定数を使う | 既存の参照元情報を取得・検証する責務は残す。旧表示時URL補正とは別物 |
| S3保存 | 初回保存は `Store::latestState()`、`requiredRetentionUntil()`、`ensureRetention()`、`mediaScope()` も呼ぶ | `put/get/json`だけ残せば十分ではない。旧履歴への参照と、S3保持条件を分けて整理 |
| 初回保存の障害条件 | `SiteSnapshot::capture()` が旧投稿・コメント・core・添付のpendingオプションを検査する | 旧pendingを現行開始条件から外す際は、新方式のgap・初回取得中・競合・結果不明まで一緒に消さない |
| 保全済みファイル | `MediaAccess::heldBody()/current()/effective()/baselineComplete()`、`AttachmentHistory::assertComplete()/deletedPaths()` が初回保存に関与 | ファイル原本・閲覧条件・削除状態の読取り契約を抽出してから旧イベント処理を捨てる |
| 初回プラグイン素材 | `ConstructionBundle.php:39`以降がTable/CF7/Member/ACFのplan、FlamingoのinitialPlanを使う | 新方式の現役処理。名称だけで旧復旧と判断しない。Table/CF7のplanにも `UpdateContract::SCHEMA` 依存がある |

根拠：[`Plugin.php`](../../packages/markdown-m1/src/Plugin.php)、[`SiteSnapshot.php`](../../packages/markdown-m1/src/SiteSnapshot.php)、[`Store.php`](../../packages/markdown-m1/src/Store.php)、[`ConstructionBundle.php`](../../packages/markdown-m1/src/ConstructionBundle.php)。

動的依存として特に重要なのは、旧復旧マーカー `_ozeki_resilience_m1_origin_url` / `ozeki_resilience_site_origin_url`、旧pendingオプション、WP-Cronの保存済みイベントです。PHPの呼出し検索だけでは、既存サイトで有効になる条件を見落とします。旧マーカーがあるコンテンツでは表示が変わり得るため、「既存自社環境の扱い」を明示して切り替えます。既存データを消して整合させる方法は勧めません。

外部実行器について、`reconstruct-markdown.py` 冒頭の `SiteSnapshot.markdownRegistrationPlan()` は説明文です。これだけでは実行時のPHP依存を意味しません。一方、同ファイルのHTTP機能を `reconstruct-acf.py`、`reconstruct-contact-form.py`、`reconstruct-members.py`、`reconstruct-tablepress.py` が動的importしています。**旧説明の削除と、共有HTTP機能の削除を混同しないこと**が必要です。

## Q2. モード切替を廃止できるか

**可能です。方式選択と保全の稼働状態を分ければ、方式を一つにする方が明快です。**

ただし `ConstructionMode::enabled()` を単純に常時trueへ変えるだけでは不十分です。

- `ConstructionAdmin::enabled()`、`ConstructionJournal::enabled()`、Capture、Authors、CLIブリッジが同じモードに依存しています。
- 現状はモードを有効にするとCaptureのフックが登録され、各通常操作の開始処理は一律に `protect` を検査していません。S3自動転送の側は `protect` を検査します。**ローカル記録の開始とS3転送の開始が同じ条件ではありません。**
- `ConstructionMode::save()` には、無効化時のgap記録と実行中ジョブの確認があります。UIをなくしても「記録中断を見失わない」という責務は残ります。
- `ConstructionOperations` には永続ジャーナルと実験用オプションへの保存の二分岐もあります。画面のモードだけ消しても、内部は単一方式になりません。
- `construction-api.php:5` のCLI専用条件と、次行の管理者権限確認は、モード条件の撤去後も必要です。

提案：製品方式は常に一つにし、状態は **未設定 → 初回保存取得中 → 初回保存確定・保護停止 → 明示的な保護中** とする。保存元・復旧先の役割、保存先identity、同意、初回保存の確定、中断記録を別の条件として管理します。初回取得中の変更検知は残し、保護停止中の入力を無断で記録・転送しない方針を明文化します。

したがって「設定 → 初回保存 → 明示的な保護開始」という操作構成には賛成です。ただし、**初回保存のボタンを押した事実ではなく、対象保存先での確定を確認すること**、更新や再有効化だけで記録を始めないことが条件です。

影響する既存試験は `construction-mode.php`、`construction-api-mode.py`、`construction-bootstrap.php`、`construction-recording-boundary.php`、管理画面試験とシミュレーション起動条件です。テスト専用定数で入口条件を迂回していた部分も、製品と同じ稼働状態を使うよう整理します。

## Q3. 初回Baselineをどう分けるか

**初回保存は現時点の素材の取得、以降は操作時の入力と結果の記録。この二つを別の入口として維持し、共通の素材・参照契約へ渡す構成が適切です。** 過去の操作入力を初回保存から推測生成する構成にはしません。

必要な役割は三つで足ります。大きな汎用基盤を新設する必要はありません。

1. **素材の読取り**：WordPressの正式対象、著者、設定、添付原本、連携ごとの定義・値を読む。現在の `*History` から `baseline()/rows()/definitions()` 等の必要な処理を移す。読み取る層はフック登録・再登録・内部補正を行わない。
2. **初回素材の組立てと検査**：参照、通常登録に必要な入力、ファイル実体、取得中の変更を確認する。既存の `ConstructionAuthors`、`ConstructionInitialReferences`、`ConstructionSourceAssessment` の役割を生かす。
3. **保存形式とS3への確定**：`AssetFormat` 等による原本・構造値の分離、ハッシュ、S3固定versionの読戻し、初回anchorを扱う。`capture/load` は残してもよいが、旧 `restore/replay` は含めない。

現行 `ConstructionAdmin::action(initial)` は `SiteSnapshot::capture()` でS3保存し、`load()` で読み、それを `ConstructionTransfer` で再度初回資源として保存します。整理時に境界を明示すべき点です。ただし、旧コード撤去と同時にこの転送量最適化まで行う必要はありません。まず同じ素材が得られる分離を優先します。

`SiteSnapshot::data()` は現在8テーブルを `SELECT *` で読みます。「通常登録で再構築する」原則は保存側の読取りSQLを禁止するものではありません。ただし無差別な取得範囲をそのまま製品契約にしないこと、原本・正式対象と編集用一時情報の区別は必要です。DB警告を減らすためだけにキャッシュへ変更すると、新鮮な素材を読み取る目的を損ねます。WP/プラグインの読取りAPIで同じ情報が取れるものはAPI、必要な直接読取りは理由と範囲を明示する、が代替案です。

## Q4. 入力警告・パッケージ衛生の解消に副作用はあるか

**一律の `wp_unslash + sanitize_* / absint` には反対です。用途ごとの標準検証と、意味を変えない入力契約に統一するべきです。**

| 対象 | 懸念と推奨 |
|---|---|
| 投稿・ユーザーID | 現在の数字形式検証を `absint()` だけにすると、負数を正のIDに変えてしまう。元の型・許容範囲を検証してから変換する |
| TablePress ID | WP投稿IDとは別の文字列識別子。`absint` や小文字化で同一性を壊さない。所有側の許す形式・nonce生成との一致を維持する |
| nonce | 型確認と標準 `wp_verify_nonce/check_*` が本体。汎用 `sanitize_key` は検証の代わりにならない。実nonceを加工し、別値として受理する設計にしない |
| ACF import | `_acf_nonce === false` はユーザー入力文字列ではなく、所有側が検証・消費した後の状態として参照している。文字列化・サニタイズするとこの契約を壊す |
| HTTPメソッド・スクリプト名 | `POST` や許容するファイル名との完全比較が意味を持つ。無条件の小文字化や文字削除は不要。スーパーグローバル由来の値と、REST APIが提供する値を区別する |
| commit JSON | `ConstructionAdmin.php:93`付近でJSONを解析し、`ConstructionTransfer::reference()` がキー数・パス・version・SHAを厳密検証する。JSON全体への `sanitize_text_field` は不適切。S3 version IDの記号等も壊してはいけない |
| 原文・構造値 | REST入力は通常POSTのslashes契約と同じではない。二重のunslashはバックスラッシュを失わせる。TablePressセル・CF7定義・ACF値を文字列サニタイズへ流さない |

規律案の二分法は「制御値は厳密な型・列挙・形式検証、原文は非破壊の保全検証」に置き換えることを勧めます。所有側の認証済みイベントを使い、Resilience専用入口には自分のnonce・権限確認を置く、という責務分担は維持します。

`ConstructionInput` に集約する方針は妥当ですが、認証通過を同クラスが単独で保証しているわけではありません。Captureの呼出し時点とセットで成立します。また制御値にも列挙検証があり、原文にも登録時の所有側検証があるため、「サニタイズする／何も検査しない」という二分法にはしません。

**警告ゼロは品質の代替指標にはできません。** 静的検査が追えない正当な境界は、局所的な根拠・既存試験を付けて扱う方が、誤った加工を足すより適切です。今回の28件は前回Plugin Checkの集計であり、削除後の残数は再検査しなければ確定しません。

衛生面：

- `RAADME-jp.md` の移動・命名修正には賛成です。ルートとpackageのREADME、readme.txt、ガイド、リリース用梱包の参照先を同時に更新します。既存ZIPはそのままです。
- `error_log()` は今回のソース検索では **7呼出し** あります（Capture 2、TransferAttempts 2、SaveFailure 2、Startup 1）。「6箇所」は検査報告の件数と実ソースの呼出し数を分けて扱う必要があります。
- これらは主に**DBへ障害記録を書けなかった場合の最後の通知**です。削除して同じDBにだけ通知を書く設計では、故障時に無言になります。秘密や原文を含めない固定メッセージと、リクエスト中の管理画面通知・実行結果・配備側ログの役割を決めるべきです。共通関数で包むだけでは警告隠しであり解決ではありません。
- プレフィックス統一に賛成ですが、PHP名前空間、WPフック/option、S3 schema、CLI定数は別の名前空間です。既存の `OzekiResilience\\M1` まで機械的に `ozeki_resilience_` へ変える必要はありません。

## Q5. prototype表記は今整理すべきか

**画面・コメントの表記は整理し、保存済み形式の名前は別工程にすることを推奨します。**

`Isolated construction experiment only` 等は現在の製品入口と食い違うため、単一方式化と同時に直してよいものです。

一方、`construction-experiment/` は説明文ではありません。`ConstructionTransfer::flush()` のS3キー、`reference()` の許可パス正規表現、保存済みcommit参照に組み込まれています。さらに `ConstructionOperations` のschemaとanchor、Pythonのrecord/read処理、ハッシュ、fixtureが関係します。**検索置換だけで整理すると既存初回保存・履歴を読めなくします。**

公開前の形式変更を認めるなら、新名称・新schemaの一回の切替にし、保存側と実行器を揃え、新しい保存領域と初回保存から確認する案が最も明快です。旧S3原本を改名・上書きして合わせません。古い記録を読む必要があるなら、保存済み0.3.6のZIPと対応実行器を利用する方法を残せます。現行製品に旧復旧経路を常設する必要はありません。

ただし0.3.6のデータ読取り継続を選ぶ場合は、限定的な形式readerが必要です。これは旧内部置換復旧の再導入とは別ですが、どちらを約束するか先に決めます。IAMがこの文字列まで限定されているか、運用スクリプトが固定パスを使うかは、今回AWSや配備環境を確認していないため未確認です。

## Q6. 手順と旧試験の扱い

T8を見てから着手するという順番に賛成です。ただし審査結果に合わせて原則を都度変更せず、指摘をこの責務分担へ対応付けます。

| 段階 | 変更単位 | 完了の判断 |
|---|---|---|
| 1. 契約を固定 | 正式対象、初回取得と日常記録、稼働状態、旧保存物の扱いを短く確定 | 曖昧な「旧」「現行」を使わず入口とデータ形式を特定できる |
| 2. 共通素材の抽出 | Baselineの読取り・形式・参照・ファイル規則を混在クラスから移す | 同じ素材で原文・定義・参照が変化しない。SQL警告削減や形式改名を同時に行わない |
| 3. 方式の一本化と撤去 | 起動、設定画面、CLI、記録開始条件を一本化し、旧フック/復旧/スケジュールを削除 | フレッシュ導入で未開始、明示開始後に記録、復旧先は別役割。独立処理継続・結果不明記録が残る |
| 4. 名前と配布物 | prototype形式名は必要ならここで一括切替。ドキュメント・実行器・fixtureを揃える | 新しい初回保存と操作記録から通常登録・利用・再保存が成立。旧ZIP/タグは不変 |
| 5. 出荷確認 | ZIPのPlugin Check、既存の軽量主シナリオ、既存AWS試験環境で代表的一巡 | 同じ候補ZIP/対応実行器を確認し、申請文書と実装が一致 |

この表は今後の実施案であり、今回は実行していません。各段階を人間が読める差分に分け、旧コードの削除と別の機能改善を同じ巨大変更に混ぜないことが重要です。

旧試験は原則 **現行ツリーから削除し、Git履歴・既存タグで保存** で十分です。大量のarchiveディレクトリを製品側に増やす必要はありません。ただしファイル名だけで分類しません。

- 削除候補：GFS、旧Checkpoint運用、内部置換復旧、旧モード切替を成立させる専用試験。
- 引継ぎ：原文同一性、構造値の保持、ファイル実体、参照関係、所有側認証、非公開作業領域、第三者ソフトをインストール・初期化しないこと、準備済み設定維持、部分失敗の継続、中断記録、再保存・再再構築。
- 移設：PHP旧Workspaceの試験は削除できても、Python側の非公開領域試験は残す。旧クラスから移したBaseline検証は新しい入口に接続する。
- `.github/workflows/contracts.yml` は新旧試験を並べて実行しています。試験削除の前に「保証する性質 → 残す試験」を対応付け、単に失敗する試験を消して緑にしないこと。

最後に、規律2は **「復旧作業領域の所有と管理は外部実行器へ集約する」** と書くのが正確です。WP-CLIで呼ばれるPHPや所有プラグインは素材のローカルファイルを扱います。PHPが一切ローカル資源を扱わない、とする必要はありません。同様に原則3にも、Resilience自身の管理画面・エクスポート・結果表示のエスケープと認可はResilienceの責任として明記すると、所有側への委譲との境界が明確になります。

## 参照先

- [起動・新旧フック：Plugin.php](../../packages/markdown-m1/src/Plugin.php)
- [SiteSnapshot.php](../../packages/markdown-m1/src/SiteSnapshot.php)、[UpdateContract.php](../../packages/markdown-m1/src/UpdateContract.php)、[ReferenceContext.php](../../packages/markdown-m1/src/ReferenceContext.php)、[Store.php](../../packages/markdown-m1/src/Store.php)
- [ConstructionMode.php](../../packages/markdown-m1/src/ConstructionMode.php)、[ConstructionAdmin.php](../../packages/markdown-m1/src/ConstructionAdmin.php)、[ConstructionJournal.php](../../packages/markdown-m1/src/ConstructionJournal.php)、[ConstructionOperations.php](../../packages/markdown-m1/src/ConstructionOperations.php)
- [ConstructionCapture.php](../../packages/markdown-m1/src/ConstructionCapture.php)、[ConstructionInput.php](../../packages/markdown-m1/src/ConstructionInput.php)、[ConstructionTransfer.php](../../packages/markdown-m1/src/ConstructionTransfer.php)、[ConstructionBundle.php](../../packages/markdown-m1/src/ConstructionBundle.php)
- [SetupReadiness.php](../../packages/markdown-m1/src/SetupReadiness.php)、[Startup.php](../../packages/markdown-m1/src/Startup.php)、[ConstructionTransferAttempts.php](../../packages/markdown-m1/src/ConstructionTransferAttempts.php)
- [construction-api.php](../../packages/markdown-m1/tools/construction-api.php)、[construction-worker.py](../../packages/markdown-m1/tools/construction-worker.py)、[reconstruct-markdown.py](../../packages/markdown-m1/tools/reconstruct-markdown.py)
- [GitHub Actions](../../.github/workflows/contracts.yml)
