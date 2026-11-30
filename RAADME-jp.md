# Ozeki Resilience

**現在の申請状況（2026年11月30日）：0.3.4（rc.5提出用）の更新受付と、元の審査メールへの返信送信を確認しました。審査担当者の回答待ちで、公開承認済みではありません。** [提出ZIPと対応実行器](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/tag/wporg-0.3.4-rc.5)・[差分・確認範囲・受付記録](docs/releases/wordpress-org-034-rc5.md)。既存rc.5との違いは数値形式のVersion／Stable tagの2行だけです。通常登録による再構築には、別途準備する対応実行器と非公開の復旧先が必要です。本番は更新していません。以下の旧版・本番の記述は過去の記録であり、今回の候補にはリンク先の最新記録と同梱ガイドを参照してください。

[rc.24候補](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/tag/wporg-0.3.3-rc.24)・[ZIP確認結果と範囲](docs/releases/wordpress-org-033-rc24.md)。**rc.24は未提出・本番未導入です。提出済み・本番稼働中はrc.23で、審査担当者の回答待ち・公開未承認です。**

[rc.23候補のダウンロード](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/tag/wporg-0.3.3-rc.23)・[ZIP確認と審査対応の記録](docs/review/path-startup-20261128/RC23-PACKAGE.txt)。

**正式公開前の保存データについて：** 公開前の候補版をまたぐ保存データの互換性は保証しません。保存元と復旧先を同じ対応版に揃え、版ごとの更新手順に従ってください。rc.22からrc.23への正常な更新では、保全の中断がなければ初回保存のやり直しは不要です。既存の原本・履歴は書き換えません。

**0.3.3 rc.23は2026年11月28日にWordPress.orgの既存申請への更新が受け付けられ、元の審査メールへの返信も送信済みです。現在は審査担当者の回答待ちであり、公開承認済みではありません。community本番はrc.23で稼働中です。新しい初回保存と隔離往復の[確認範囲・メモリ条件](docs/operations/community-rc23-roundtrip-20261128.md)を記録しています。**

[rc.22の申請・互換性・確認記録](docs/review/core-updates-20261124/RC22-PACKAGE.ja.md)。

開発ソースには、表の埋込み、Markdownの過去版・書き出し名、CF7の項目対応、ACFの説明文の復旧修正を追加しています。[実S3を使った隔離確認](docs/review/recovery-fields-s3-20261128.md)を参照してください。提出済みrc.23のZIPと本番には、これらの追加修正はまだ含まれません。

サイバー攻撃でサイトが使えなくなっても、積み重ねた記事や画像、問い合わせなどを失わず、情報発信や業務を再開するために。Ozeki Resilienceは、対応するコンテンツを保存し、別のWordPressへ復旧する道を用意します。

[English](README.md) | 日本語


[Flamingo修正・見逃しの原因・再発防止の確認記録](packages/markdown-m1/docs/flamingo-recovery-fix.md)。今回の修正はrc.13に含まれ、提出済みrc.12には含まれません。


## 攻撃の後も、サイトを再開するために

Ozeki Resilienceは、サイバー攻撃などで元のサイトを信頼できなくなったときにも、蓄積した記事・画像や、対応する問い合わせ・会員情報を失わず、活動を再開するための製品です。バックアップ・リストアによる備えを続けながら、**元の環境をそのまま戻せない場合にも、情報を取り戻せる道を用意します。**

この目的から、情報を、それを作成したシステムとは独立した原本として残すことを設計の出発点にしています。**残した原本には、復旧エンジンから独立した価値があります。** 残す対象は、情報の価値と安全に復旧するための負担を踏まえて定めています。

復旧先には新しいWordPressを用意し、テーマ・必要なプラグインは信頼できる配布元から別途導入・有効化します。S3から戻すのは対応する情報資産と必要な関係情報です。**旧環境のテーマ・プラグインの実行コードを配置・実行せず、設定も認識された項目だけを適用します。** 復旧先のテーマ選択を維持し、適用しなかった項目は結果に表示します。

復旧処理はプラグインのインストール・初期化を行いません。通常のセットアップを事前に済ませてください。WP-Membersでは準備済みの動作設定・版情報を維持し、対応する会員情報・項目定義・閲覧条件を戻します。準備不足は置換前に表示されるので、準備後に再確認してください。

TablePressは表の内容と対応する表単位の設定を戻し、準備済みの全体設定を維持します。選択中のテーマ、準備済みの追加CSSと復旧対象外の設定も維持します。ウィジェット本体の設定は残し、参照先を確認できない配置は保留して管理者の確認につなぎます。照合範囲は復旧ガイドを参照してください。

保全する原文と、安全に表示する内容は区別します。Markdown原文は変更せず、復旧時の表示では実行につながるHTMLを除き、認識しないショートコードや動的ブロックは文字として扱います。対応するフォーム定義・表のセル・会員項目・ACFの値は、データとしての意味を保ちます。復旧した内容を通常どおり編集した後も、この境界を維持します。追加の実行機能が必要な場合は、信頼できる復旧先で別途準備してください。

目指すのは、保存容量の削減や復元作業の最短化ではありません。独立した原本と復旧ポイントを重ねて持ち、いざというときにも情報を使い続けるための予備と余裕を確保することです。保存や読み戻しにかかる容量・通信・時間も、この備えのために使います。

WordPress標準の記事・固定ページの保全には、追加プラグインは不要です。連携プラグイン固有の情報を復旧する場合は、その情報を扱う対応版を別途用意します。下の表で、戻すものと別途準備するものを確認できます。

| 対象 | 扱い |
|---|---|
| WordPress本体 | 新規インストール |
| テーマ | 信頼できる配布元から再インストール |
| プラグイン | 信頼できる配布元から再インストール |
| 記事・固定ページ | S3に保全した独立原本から復旧 |
| 画像・添付資料 | 保存済みの対応形式をS3の原本から復旧 |
| 設定・メタデータ | 認識された項目だけ選択的に適用 |
| 会員・問い合わせ・表 | 対応するアダプターの規則に従って復旧 |


## ダウンロードと導入

1. [現行版の配布状況](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/wordpress-org-candidate.md)で導入用ZIPの掲載状況を確認してください。掲載後は、そのページのZIPとSHA-256を使用します。過去の申請ZIPや `Source code (zip)` は選びません。
2. [初回導入ガイド（準備から保護開始まで）](packages/markdown-m1/docs/user-guide-ja.md)を読み、[AWS設定](packages/markdown-m1/docs/aws-setup-ja.md)を準備します。
3. ZIPを導入し、**ツール → Resilience** で準備状況を確認し、保存先を確認、信頼できる初期Baselineを作成してから保護を有効にします。インストール・有効化だけでは保護は始まりません。

GitHubのソースアーカイブではなく、上記のインストール用ZIPを使います。実行時ライブラリは同梱しています。**Pythonワーカー、SSHヘルパー、外部処理キット、Docker、常時稼働する復旧サーバは不要です。** PHPからAWS SDK標準認証を使える環境が必要で、ガイドはEC2ロールを例にしています。AWSの利用料金は別途必要です。

## 必要環境と対応範囲

WordPress 6.4以上、PHP 8.1以上、ZipArchive、InnoDB、書込み可能な領域が必要です。バージョニング有効なS3バケット、専用prefix、必要なIAM権限を用意し、1つのprefixへ書き込むサイトは1つにします。復旧先には互換性のあるWordPress系列、記録された依存プラグイン、Web公開領域外の非公開一時領域が必要です。操作画面はWordPressの利用言語に合わせて日本語・英語で表示します。

**Markdownの依存条件：** Markdown未使用ならBaseline作成・復旧にMarkdown Documentsは不要です。有効なら収録し、文書や `_ozmd_source` 原文が残るのに無効なら保存前に停止します。Markdownを新しく導入する場合は、直接表示と埋込みの閲覧判定を修正したOzeki Markdown Documents 0.1.3を使用してください。健全な保存元を先に更新して新しい初回保存を作り、復旧先にも記録された同じ版を事前に導入・有効化します。古い復旧点を使うために復旧先だけ新版へ変更しないでください。過去の確認記録には当時の確認版を残します。

<a id="supported-content-and-plugins"></a>

## 残るもの・復旧できるもの

保護開始後に保存が完了した内容を、選んだ復旧時点まで戻します。連携機能は、表に記載したプラグインが対象です。

| 残すもの | 復旧できる内容 |
|---|---|
| 投稿・固定ページ・ローカル画像 | 本文、対応する画像、公開状態、カテゴリー・タグ、アイキャッチなど、記事として使うための内容と関連情報 |
| 標準コメント | コメントと承認状態。保存した編集・削除の結果も反映 |
| Markdown文書 | 原文と対応する関係情報。新規導入はOzeki Markdown Documents 0.1.3 |
| 問い合わせフォームと受信情報 | フォームと届いた問い合わせ。Contact Form 7 6.2.3 / Flamingo 2.6.4 |
| 会員向けの情報提供 | 基本購読者の会員情報と、対応する項目・設定・閲覧制限。WP-Members 3.5.8.1 |
| 表 | 表の内容、対応する表示設定と参照。TablePress 3.4.1 |
| ACF無料版の基本フィールド | 投稿・固定ページの対応15型の値・定義・フィールドキー。ACF無料版6.8.10。更新後はACFを含む新しい信頼済みBaselineを作成 |
| 初期保存時のサイト表示に関する情報 | 別途導入したテーマに対応する表示設定。再導入に役立つソフトウェアの名称・バージョン |

連携プラグインは必要なものを別途導入します。上記は確認済みの版です。Contact Form 7 6.2.3はPHP 8.3以上が必要です。原文は5 MiB、対応画像・添付資料は1ファイル32 MiBまでです。

<a id="製品が確認する範囲"></a>

## 復旧に含めないものと、その理由

コンテンツを残すことと、元サイトの権限や実行環境を丸ごと引き継ぐことを分けています。

| 復旧に含めないもの | 理由・扱い |
|---|---|
| 元サイトの管理者ログイン、ログイン中の状態、AWSやメール接続の秘密情報 | 元環境の管理権限や接続情報を持ち戻さず、復旧先で用意したものを使うため。対応する基本購読者の会員情報は上の表の対象です |
| サーバ・PHPの設定、DNS、外部サービスやCDNの資源 | 復旧先や外部サービスの管理に属するため。それぞれの設定・保護手順を用意します |
| 対応表にないプラグイン固有の機能・データ、任意の独自設定 | 個別の仕組みを安全に復旧するには専用の対応が必要なため。現在の製品は上の対応範囲に集中しています |
| 保存されていても扱い方が定まっていない設定 | 不明な動作まで持ち戻さないため、自動では適用せず結果に表示します。保存済みの情報はS3に残ります |

対象外の資産は、バックアップや各サービスの保護手段で補います。Resilienceは、サイトの活動を再開するための保存・復旧を担います。

## 保存から業務再開まで

1. 信頼できるサイトの初期状態を **Baseline** として保存し、保護を開始します。
2. 日々の対応する変更を保存します。**Checkpoint** は、それまでに保存した内容から作る復旧点です。テーマなどの変更時は、[変更後の手順](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/start-here-ja.md)に従います。
3. 必要になったら別のWordPressを用意し、初期保存または復旧点と、戻す変更の範囲を選びます。
4. 記事・画像・問い合わせなど必要な内容と、復旧結果に表示された未適用項目を確認し、公開して業務を再開します。

保存完了は **Save protection status** で確認できます。未確定の操作があれば[保存再開の手順](packages/markdown-m1/docs/save-resume.md)へ進みます。復旧では保存済みの公開状態も戻るため、確認中の復旧先は外部公開を制限します。攻撃への対応では、信頼できる初期保存と、採用する変更の範囲を選んでください。

定期取得・保存期間・削除の設定は[利用ガイド](packages/markdown-m1/docs/user-guide-ja.md)にまとめています。復旧時の扱いは[よくある疑問](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/recovery-faq-ja.md)を参照してください。

## 文書と問い合わせ

- [利用条件](packages/markdown-m1/docs/terms-of-use-ja.md)：ライセンス、運用上の役割、データ・費用、保証と責任
- [導入・更新](packages/markdown-m1/docs/install-update.md)：旧試験版フォルダーからの切替も記載
- [復旧手順](packages/markdown-m1/docs/user-guide-ja.md#6-別のwordpressへ復旧する)・[よくある疑問](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/recovery-faq-ja.md)
- [反映規則と反映しない情報](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/application-rules.md)
- [外部送信とプライバシー](packages/markdown-m1/readme.txt)
- [現行版の配布状況・対応ソース](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/wordpress-org-candidate.md)

**不具合・使い方の質問は[GitHub Issues](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/issues)へ。** 不具合は[日本語・英語の報告テンプレート](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/issues/new/choose)を選び、操作・期待した結果・実際の結果・使用バージョンを分かる範囲で記入してください。質問は空のIssueから投稿できます。投稿は公開されるため、認証情報や非公開コンテンツは載せないでください。

WordPress.orgでの公開後は、プラグインページの **Support（サポート）** からも質問・不具合を受け付けます。rc.8に対する追加審査を受け、rc.9で指摘に対応しています。修正作業はGitHub Issuesで管理し、両方に投稿する場合は既存の投稿へリンクしてください。公開審査のメールは、利用者向けの問い合わせとは別の連絡経路です。

既存の検証記録は、それぞれの版と環境についての証拠であり、追加の導入条件ではありません。

[ライセンス](LICENSE)。Ozeki Database Backup for S3とは独立した製品です。

準備状況の説明：[セットアップ前の確認](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/setup-readiness-ja.md)。

[ACF無料版の基本フィールド — 0.3.3の対応範囲](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/acf-free-ja.md).

[文書案内 / Documentation index](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/README.md)
