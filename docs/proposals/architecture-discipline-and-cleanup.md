# 設計原則・実装規律・旧試作遺物の整理方針（オーナー案／開発担当 AI への確認依頼）

- **位置づけ**：オーナー（人間）の意図・問題意識から整理した **推奨案および技術確認の問いかけ**
- **対象**：`packages/markdown-m1/`（WordPress.org 公開申請用プラグイン本体）および対応外部実行器（`packages/markdown-m1/tools/`）
- **前提ステータス**：
  - `0.3.6` は WordPress.org へ提出済み・審査回答待ち（提出済み ZIP・タグ・原本・履歴は変更しない）。
  - 本プラグインは **まだ本番環境で誰も使用していない**。過去の試作方式とのデータ互換・画面互換を維持する事業上の事情はない。

> [!IMPORTANT]
> **開発担当 AI へのお願い（重要）**
> 本書は **現時点でコード変更や再提出を実行するための指示書ではありません**。  
> 審査の往復とコード肥大化により人間側で細部を追いきれなくなりつつあるため、**「オーナーの考えから展開するとこう整理したいが、技術的な見落とし・隠れた依存・リスクはないか？」**を確認するための相談文書です。  
> まずは **コードを変更せず**、末尾の **Q1〜Q6** に対して、事実（具体的なファイル名・依存関係・テストへの影響）ベースで回答・評価を返してください。

---

## 1. 背景と問題意識

1. **審査ループと先祖返りへの警戒**
   - WordPress.org の審査返却が高速かつ定型的に繰り返されており、直近の T6・T7 では `src/RecoveryWorkspace.php` と `src/Plugin.php:427`（`validatedMarkdown`）が繰り返し指摘されている。
   - 調査したところ、この 2 箇所は **いずれも現行の「通常登録・構築記録方式（`ConstructionMode`）」では実行されない旧試作経路のコード** だった。
   - 本番利用者がいないにもかかわらず過去の試作コードが ZIP 内に残っていることで、旧経路への先祖返り・防御パッチの積み増し・コード量増大（現在 `src/` 70 ファイル・約 8,700 行、Plugin Check 163 warnings）が起き、人間が全体像を把握しにくくなっている。
2. **シンプルな原則を「規律」として固定したい**
   - 本プラグインは類例が少ないため手探りで進めてきたが、核となる思想は本来シンプルである。
   - 断片的な履歴や審査対応の但し書きの中に埋もれている設計方針を、**人間とすべての開発 AI が共通して従う規律**として明文化し、以後の実装がぶれない土台を作りたい。

---

## 2. 揺るがない核：5 つの原則

1. **情報資産の独立保全**：元サイト（DB・サーバー）を失っても信頼できなくなっても再利用できるよう、対応する原本・構造・関係・操作記録を Amazon S3 へ独立保全する。
2. **通常機能による再構築**：別途準備した清潔な WordPress 上で、WordPress および対応プラグインの通常の登録・インポート・設定機能のみを使って作り直す。DB やプラグイン内部状態を直接書き換えて「戻ったように見せる」ことはしない。
3. **原本と表示・実行の分離**：保全対象の原文（Markdown 等）は改変せず保持する。一方で保全経路は生の HTML 出力や実行を一切行わず、受入れ・表示の安全規則は所有側プラグインの通常経路へ委ねる。
4. **結果の誠実な記録と部分再建**：転送成功・登録成功・失敗・結果不明を厳密に区別し、1 件の失敗で独立した他資産の再建まで止めない。
5. **再構築と公開の分離**：再構築は常に非公開の別環境で行い、管理者が内容を確認・修復してから公開を判断する。

---

## 3. 今後の実装規律（案）

### 規律 1：単一経路・遺物ゼロ（No Dual-Mode / No Legacy Residue）
- 公開用プラグインは **「初回保存（Baseline）→ 通常操作の観測・S3 転送 → 外部実行器による通常登録再構築」の 1 経路のみ** を持つ。
- 旧方式（保存介入、GFS/Checkpoint、自動削除、PHP 内置換復旧、旧モード切替）を互換性名目で残さない。

### 規律 2：PHP プラグインの責務境界（No Local Recovery Workspace in PHP）
- **WordPress プラグインの責務**：S3 設定、初回 Baseline の読取り・送信、通常操作の観測・送信、再構築の予約と結果表示まで。
- **外部実行器（Python / WP-CLI）の責務**：再構築の実行、ローカル非公開作業領域の管理、通常登録の呼び出し、読み戻し照合。
- PHP プラグイン本体はローカルの復旧作業ディレクトリ管理（`RecoveryWorkspace` 相当）を持たない。

### 規律 3：入力境界の明確な二分法（Control Values vs Archival Source）
- **制御値・識別子・ID・nonce・アクション名・ページ名・`$_SERVER` 参照**は、例外なく WordPress 標準の `wp_unslash()` + `sanitize_key()` / `sanitize_text_field()` / `absint()` を通す。
- **原文データ（HTML サニタイズすると情報資産が壊れる Markdown 原文・構造値等）のみ**を別レーンとして単一の境界クラス（`ConstructionInput` 等）に閉じ込め、「所有側の認証・nonce 通過後のみ取得」「型・UTF-8・NUL・サイズ上限・ネスト上限の検証」「生出力ゼロ」を徹底する。
- 原文レーン以外で Plugin Check の `InputNotSanitized` / `MissingUnslash` / `NonceVerification` 警告を残さない。

### 規律 4：パッケージ衛生と命名統一（Package Hygiene）
- すべてのオプション・フック・クラス・関数プレフィックスは 4 文字以上（`ozeki_resilience_`）で統一する（`owr_` 等の 3 文字プレフィックスは使わない）。
- プラグイン ZIP のルートに想定外の Markdown ファイル（`RAADME-jp.md` 等）を置かない。
- 本番コードに生の `error_log()` を残さない。
- プロトタイプ由来の呼称（例：`construction-experiment/`、`Isolated construction experiment only` 等）は整理方針を決めて計画的に一掃する。

### 規律 5：審査対応と先祖返り防止（Anti-Loop Rule）
- 審査指摘に対し、個別行への局所パッチを積み上げて即再提出しない。まず「①原則上の境界か、②実装ノイズか、③不要な旧コード由来か」を分類する。
- 新たな防御層・設定・画面を追加する前に、**既存の不要コードを削除して単純化できないか**を先に検討する。

---

## 4. 静的調査から見えた整理方針（案）

`packages/markdown-m1/src/` と `packages/markdown-m1/tools/` の参照関係を静的確認したところ、現行方式（`Construction*` 群）が旧ファイル群に依存している接点は以下に限られていた。

- **PHP 側（`src/`）の主な接点**：
  1. `Plugin.php` の `config()` / `store()`（および S3 設定画面）
  2. `Store.php` の `put()` / `get()` / `json()` / `checkSetupStorage()`
  3. `SiteSnapshot.php` の初回 Baseline 用 `capture()` / `load()`、`safePath()`、`isInformationFile()`（`capture()` 内部で旧 `*History` クラスの読取りメソッドを呼んでいる）
  4. `SetupReadiness.php` の `text()` / `identity()` / `accepted()`
  5. `AcfReconstruction`, `ContactFormReconstruction`, `FlamingoReconstruction`, `MemberReconstruction`, `TableReconstruction`
- **外部実行器側（`tools/`）で確認できた接点**：
  - `tools/construction-api.php` → `ConstructionMode` を参照
  - `tools/construction-record.py` → `construction-experiment` を参照
  - `tools/reconstruct-markdown.py` → `SiteSnapshot` を参照
  - ※ `RecoveryWorkspace` は `Construction*.php` からも `tools/` からも参照なし。

### 提案する整理方向
1. **旧復旧・旧スケジュール専用 12 ファイルの削除**：`RecoveryWorkspace.php`, `RecoveryContent.php`, `RecoveryRules.php`, `RecoverySettings.php`, `RecoveryTemplates.php`, `RecoveryPreparation.php`, `NativeReconstruction.php`, `MarkdownReconstruction.php`, `GfsPolicy.php`, `CheckpointSchedule.php`, `ReferenceContext.php`, `UpdateContract.php`（Baseline に最小限必要な読取り要素があれば切り出す）。
2. **新旧混在 4 ファイルのスリム化**：`Plugin.php`（保存介入・`validatedMarkdown`・GFS・旧復旧を削除）、`Store.php`（旧履歴・Checkpoint・Cleanup を削除）、`SiteSnapshot.php`（`restore`・`replay`・`RecoveryWorkspace` 呼び出しを削除し Baseline 読取り専用化）、`SetupReadiness.php`（`RecoveryWorkspace::parent()` チェックと旧文言を削除）。
3. **旧 `*History` 9 ファイルの脱フック化**：`ozeki-wordpress-resilience.php` からの `boot()` を廃止し、旧イベント介入・`flush()`/`replay()` を削除。初回 Baseline 読取りに必要な最小限の純粋読取り処理のみ残す。
4. **現行方式の残存ノイズ解消**：`ConstructionCapture.php`（17 件）・`ConstructionAdmin.php`（4 件）の制御値・ID・nonce に対する標準サニタイズ適用、`RAADME-jp.md` の `docs/` 移動、`error_log()` 6 箇所の整理。

---

## 5. 開発担当 AI への問いかけ（確認事項 Q1〜Q6）

上記の整理案・規律案について、**「私の考えから展開するとこうなるが、技術的に問題や見落としはないか？」**を確認したいです。以下の 6 点について、コード変更を行わずに見解をまとめてください。

### Q1. 旧経路の完全削除による見落とし・隠れた依存はないか？
- 上記の旧ファイル群（`RecoveryWorkspace.php`、旧 `Plugin::before` / `validatedMarkdown`、`SiteSnapshot::restore`、GFS/Checkpoint、旧 `*History` の `boot()` / `replay()` 等）を公開プラグインから完全削除した場合、現行の通常登録方式や外部実行器（`reconstruct-markdown.py` が参照する `SiteSnapshot` 等を含む）で壊れる機能はあるか？
- 静的調査では見えない動的な依存（フック経由、オプション名経由、復元時のデータ形式経由など）があれば具体的に挙げてほしい。

### Q2. モード切替（`ConstructionMode`）の廃止・単一方式化は可能か？
- 旧経路を削除するなら、「Resilience 記録方式（新方式を有効にする）」という切替自体を廃止し、最初から通常登録方式 1 本にできると考えている。
- `tools/construction-api.php` や既存テスト・隔離サイトを含めて支障はあるか？
- 「プラグイン有効化だけでは保護を開始しない」という安全原則は、「S3 設定保存 → 初回保存（Baseline）作成 → 明示的な保護開始」だけで十分に成立するか？

### Q3. `SiteSnapshot` と初回 Baseline 読取りの最適な切り分け方は？
- 現在、初回保存が `SiteSnapshot::capture()` を通じて旧 `*History` クラスの静的メソッド（`baseline()`, `rows()`, `definitions()` 等）に依存している。
- 旧方式のイベントフック・`replay()` を全部捨てつつ、初回 Baseline 読取りだけを最もシンプル・明快（かつ DB 警告も最小限）に維持する構成案を示してほしい。

### Q4. 0.3.6 に残っている入力・衛生警告（計 28 件）の解消に副作用はあるか？
- `ConstructionCapture.php`（L68, 172, 175, 178, 185, 186, 191）と `ConstructionAdmin.php`（L82, 103）の制御値・ID・nonce を WordPress 標準サニタイズへ統一した場合、ACF / TablePress / WP-Members / Markdown / CF7 の通常操作記録に副作用はあるか？
- `RAADME-jp.md` のルート除外と `error_log()` 6 箇所の整理について、テストや運用上の支障はあるか？

### Q5. プロトタイプ表記（`construction-experiment/` 等）を今整理すべきか？
- `ConstructionTransfer.php` や `tools/construction-record.py` に残る `construction-experiment/` や `Isolated construction experiment only` 等の表記は、本番利用者がいない今のうちに製品向けの名称へ整理すべきか？
- それとも、既存の隔離テストデータや外部実行器との互換・工数を考慮して、旧経路削除の次ステップに分けるべきか？

### Q6. 実行するとした場合の安全な手順と、旧テストの扱い
- 0.3.6 の審査返答（T8）を見てから着手する前提で、仮にこの整理を行う場合、どの順番（フェーズ分け）で進めるのが最も安全かつ人間が差分を追いやすいか？
- 旧経路専用の大量のテスト（`packages/markdown-m1/tests/` や `.github/workflows/contracts.yml`）は、削除・アーカイブのどちらが妥当か？

---

### 回答時のお願い
- **コードやブランチは変更せず**、まずは Q1〜Q6 への回答・懸念点・代替案を簡潔に返してください。
- 賛成する点だけでなく、**「この案だとここが破綻する」「ここは削ると現行方式のこの保証が落ちる」**といった反論・リスク指摘を歓迎します。
