# 非公開作業領域と原文保全：修正仕様

日付: 2026-11-30
状態: 実装・ローカル試験・既存dm環境の配備と実S3再構築を確認。詳細と確認範囲は [候補確認記録](../releases/wordpress-org-034-rc3.md) を参照。WordPress.org送信・メール返信は未実施。
調査対象: main 81ddf5b76e6906fd1addbde506d5948306abdfaa

## 確定した原則

- 保全済み原文は変更しない。表示用変換や新ID・URLへの参照設定は別の作業用データに対して行う。
- 原文保管と、画面表示・通常登録を区別する。原文をHTML用に加工して上書きしない。
- 再構築の完了と公開判断は別。復旧先はページ・添付ファイルを含め非公開とし、管理者が確認・修復してから公開する。
- 再構築できた情報と、未適用・未完了の対象を分けて示す。対象側の不完全さを理由に復旧成果全体を否定しない。
- 作業領域を安全に準備できない場合、公開領域へ代替して素材を書き出さない。

## 1. 作業領域

現状の `RecoveryWorkspace::requirePrivateParent()` は ABSPATH 外という条件を非公開の代用としている。WordPressの兄弟ディレクトリがWeb公開領域に含まれる構成を排除できない。`tools/construction-worker.py` にも同じ前提がある。ランダム名とOS権限は存在するが、Web配信を禁止する根拠にはならない。

修正仕様:

1. 専用の非公開親ディレクトリを準備条件として指定する。例は `/var/lib/ozeki-resilience/work/`。名前だけで安全とは判定せず、WebのDocumentRoot・alias等の配信設定に含めない。
2. Dockerでは必要な処理コンテナのみが利用し、Web配信用コンテナへ作業ボリュームをマウントしない。単一コンテナ構成では配信設定から明示的に分離する。
3. PHPの復旧処理・中断検出・準備確認・外部実行器を同じ領域指定に揃える。未設定時に任意のシステム一時領域へ黙ってフォールバックしない。
4. 実パス、ディレクトリ、必要な所有・アクセス権、書込み可否、シンボリックリンクを確認する。ただしパス検査だけで非公開を保証したとは表示しない。
5. 専用領域内に処理ごとのランダム子ディレクトリを作る。原則ディレクトリ0700・ファイル0600。Apache向けアクセス拒否ファイルは素材より先に作り、追加防御として扱う。Nginx等の非公開性は配備設定で確保する。
6. 正常終了は自身の作業ファイルだけを削除する。拒否ファイルは素材削除後に片付ける。中断時は非公開のまま保持し、所在と再試行・削除方法を示す。親領域を再帰削除しない。
7. 日英の準備画面・ガイドに「Web公開領域に作業ファイルを置かない」「非公開環境で復旧する」「完了しても自動公開しない」を明示する。

主な接続箇所:

- `packages/markdown-m1/src/RecoveryWorkspace.php`
- `packages/markdown-m1/src/Plugin.php` の unfinished / restore
- `packages/markdown-m1/src/SetupReadiness.php` の一時領域確認
- `packages/markdown-m1/tools/construction-worker.py`

## 2. Markdown原文

確認した根拠:

- `Plugin::validatedMarkdown()` は文字列・UTF-8・NUL・5MiB上限を検査し原文を返す。
- `SiteSnapshot.php` は `_ozmd_source` を `markdown/<id>.md` として取得する。
- `ConstructionTransfer::flush()` は初回素材、操作入力、履歴、参照確認結果をS3へ保存・読み戻す。
- `ConstructionCapture` は要求したMarkdown原文と通常保存された `_ozmd_source` を照合する。投稿処理の終了だけでMarkdown保存成功とは判定しない。
- `tools/reconstruct-markdown.py` は通常の取込み・編集保存へ入力し、通常エクスポートで結果を照合する。
- 公開済みMarkdown Documents 0.1.3の `DocumentEditor` は編集欄で esc_textarea を使う。`MarkdownRenderer` は html_input=escape、allow_unsafe_links=false と変換後の wp_kses_post を使う。`DocumentTransfer` は権限・nonce確認後、attachment/text-markdown/nosniff で原文を出力する。

修正仕様:

- 原文を保存時にHTML向けサニタイズする修正は加えない。
- 原文と作業用データの境界をコードコメント・日英説明・審査補足で明記する。
- 記録済み参照に基づく新ID・URLへの置換は作業用データだけに行う。保全済み原文のハッシュは変えない。
- 表示経路で未エスケープの原文をHTMLとして出す箇所が確認された場合、その表示箇所を修正する。原文を削って解決しない。
- Markdown Documents自体の改造、プラグインのインストール・初期化、内部DBの補正で成立させない。

## 限定した確認と合格条件

以下は今後行う確認であり、この文書作成時の試験結果ではない。

- WordPressサブディレクトリと公開された兄弟領域を用意し、ABSPATH外というだけで非公開扱いにならないこと。
- 専用領域をWeb配信しない構成で通常処理が成立すること。拒否ファイルの作成失敗時に素材を残さず、Apache設定が無効なら拒否ファイルだけを根拠に合格扱いしないこと。
- 正常終了・中断・再試行で、他の処理のファイルを消さず、残存素材の非公開性を維持すること。
- HTML記法・未知のタグ・コード例を含むMarkdownについて、原本のバイト列とハッシュを維持し、編集欄・表示・通常登録の責任境界を確認すること。
- 記録済み画像参照の付替え後も、原本は不変で、登録内容は期待する作業用データと一致すること。
- 再構築完了が外側の非公開設定を解除しないこと。

## 作業範囲

既存の試験環境で修正・確認する。本番、既存の原本・履歴、ZIP・タグ、研究側の未コミット変更を変更しない。新しいZIP作成、申請、メール返信は別途指示まで保留する。

## 実装・確認記録

専用領域は配備環境変数 OWR_PRIVATE_WORK_ROOT（未指定時 /var/lib/ozeki-resilience/work）とした。復旧元の設定素材に含めないため、復旧先の配備設定として管理する。システム一時領域へのフォールバックを除去。PHPの復旧・中断検出・準備画面とPython実行器を同じ契約に接続した。作業領域をWeb配信しないことは配備側の責任であり、ファイルシステム確認を非公開性の証明とは表示しない。

ローカルWSLで workspace-boundary、review-workspace、review-backup-write、test_worker_workspace、construction-opaque-source、construction-preparation、construction-shipping を実行。公開ルート内の兄弟パス拒否、欠落時のフォールバックなし、拒否ファイル作成失敗時の片付け、正常終了と中断時の保護維持、原文・不明なタグの保持、保存結果不明の扱い、既存の出荷契約が合格。Plugin.php / SetupReadiness.php の構文確認も合格。

新しいPython作業領域試験を既存GitHub Actionsへ追加した。pushおよびActionsのクラウド実行は未実施。原文の表示処理やMarkdown Documents自体は変更していない。Apache/Nginxを使った実配備でのHTTP到達不可、日英の実ブラウザ表示、実際の再構築往復はこの記録では未確認。既存試験の成功からそれらを確認済みとは推定しない。

上記は初回のローカル確認時点の記録。続く公開準備でPR #64へpushし、PHP 8.1/8.3のActions成功、既存dmでの非公開作業領域、日英の認証付きHTTP案内、実S3からの再構築・利用・再保存を確認した。別の画像再構築経路に残っていたwp_tempnamも専用領域へ統一し、実WordPressの通常画像登録とバイト一致・後片付けを確認。原文は変更していない。実ブラウザのログイン後操作と、読取り専用復旧先からの第二世代S3保存は未実施として区別する。
