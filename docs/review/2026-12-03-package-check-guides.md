# 単一方式候補：Plugin Checkと同梱ガイドの整合

2026-12-03。基点main `33cb8d06b597aafaf4ac5f098e93014fd58e7cda`、作業ブランチ `codex/package-check-guides-20261203`。本番配備・申請・メール返信は実施しない。

## 修正方針

元の候補はPlugin Check 2.2.0でERROR 4件・WARNING 51件だった。指摘を、実際のAPI選択、既に検証されている入力境界、意図した読取り・障害記録、配布文書配置に分けた。原文や構造化データを一律にsanitizeする変更や、nonce・権限・照合条件の削除はしていない。

| 指摘 | 調査と対応 |
| --- | --- |
| `ConstructionEmbeds`のURL解析3箇所 | ライブ観測はWordPress環境で行う。標準`wp_parse_url()`へ統一し、実行環境を推測するfallbackを除去。隔離試験にはWordPress APIのfixtureを用意した |
| `ReferenceState`のURL解析1箇所 | こちらは保存済み事実の純粋評価。WordPress関数の有無による分岐を除去し、PHP 8.1以上のnative解析に固定。該当行だけ規則例外の理由を明記し、ロード済みWordPress関数が呼ばれないことを追加試験で確認 |
| 入力検証・nonceのWARNING | 設定は厳密な操作/選択肢/形式/範囲検証、予約JSONはサイズ・decode・参照スキーマの検証を行っている。観測は所有ハンドラーのnonce成功通知後、対応action・object・capability・メタボックスnonceを確認してから記録する。値を変えて通す代わりに、静的解析が追跡しない箇所へ行単位の理由を明記 |
| ACFの`_acf_nonce === false` | 通常のHTTP入力値ではなく、ACF自身が標準nonce確認成功後に設定するboolean sentinel。導入済みACFの`acf_verify_nonce()`も読取り照合した。ACFのセキュリティ機構を再実装せず、消費済みtokenを再使用しない |
| 直接DB読取り/キャッシュ | 固定テーブル・指定prefixの保存素材/診断一覧を読む処理。保存時点の最新値が必要で、任意SQLやDBへの補正書込みではない。fresh readが必要な理由を該当行に明記 |
| `error_log()` | 永続的な失敗記録自体を保存できなかった場合の最終通知。固定文だけで入力・認証情報・例外本文を含まない。通知は削除せず、理由を該当行へ明記 |
| ルート`RAADME-jp.md` | リポジトリ側の日本語紹介は保持し、配布ZIPのルートから除外。日本語導入・復旧ガイドはdocsへ同梱し、READMEからの紹介リンクを調整 |

規則例外はファイル全体・ルール全体の無効化ではない。検証を迂回して件数を0にしたものではなく、現行の検証・読取り契約を保持するための行単位の説明である。Plugin Check無指摘を全脆弱性不存在の証明とは扱わない。

## 同梱文書

readme.txt、日英導入ガイド、更新手順、community-upgrade、実行器、転送、AWS、利用条件、文書索引を現行の単一方式へ揃えた。

- 準備→初回保存→明示的な保護開始→通常操作の確定→非公開再構築→確認・修復→公開判断。
- 廃止した「記録方式の有効化」メニューや、旧実行経路が並行して存在する説明を除去。
- 定期Checkpoint/GFS・保存資源の自動削除は行わない。通常操作の転送とは区別。
- 通常更新では現在の記録を維持。空白に対応する新しい初回保存は、以前の系列を保全する明示操作として案内。
- 本番公開は管理者の判断であり、自動公開しない。部分結果・結果不明・再開時の扱いは維持。
- 旧見出しへの参照は互換アンカーで受け、ZIP内の相対リンク91件を検査して不整合0件。

## 検証

1. 現行契約52件とPHP構文確認：すべて合格。原文・構造化データ、所有ハンドラー/metabox nonce、参照不足、時点評価、画像・受信関係などを含む。
2. 追加`pure-url-boundary.php`：WordPress URL helperが呼ばれたら例外になる条件でも時点評価が成立。絶対/ルート相対/protocol-relative URL、query/fragment、port、不正port、元のquery表現を確認。
3. Plugin Check 2.2.0：完成候補でERROR 0・WARNING 0。検査出力は`Success: Checks complete. No errors found.`。終了コードだけで判定していない。
4. 既存test-webで上書き更新、backup-webでプラグインファイル退避後の導入・有効化。新規DBへの導入試験ではない。前後のコンテンツ・関連設定・操作記録等のハッシュを比較。プラグイン3,852ファイルと対応実行器70ファイルの一致を確認。
5. test-webの実WordPressで、無効nonce、別権限、REST permission拒否が記録されないこと、正当な通常更新が原文を維持して登録済みになること、余分な秘密フィールドを記録しないことを確認。既存の有効な保護状態を使用し、旧mode設定や試験専用対応表は注入していない。
6. この入力試験はDBトランザクション内で行い、全変更をロールバック。前後のサイトスナップショット一致、S3・外部メール・HTTP送信なしを確認。
7. 認証後の管理画面（プラグイン一覧・設定・構築記録）のHTTP表示が正常。匿名アクセス401を維持。JavaScript実ブラウザ操作一式や実S3の往復を再実行したものではない。

## 配布物と証跡

ローカル証跡：`D:/workspace/wp-rescue/release-readiness/package-check-fix-20261203/`。

- 最終プラグイン：`ozeki-resilience-0.3.6-main-33cb8d0-fix3.zip`
  - SHA-256 `f0a0548b404ae49609578fea104b9bb6264d32067f92898cfc6656dffd80cc9d`
- 対応実行器：`reconstruction-worker-0.3.6-main-33cb8d0-fix2.zip`
  - SHA-256 `2b30320a36e42dc48f014433be20b5301898f54257e0d620a92fca97aee33385`
- fix3はfix2から日英導入ガイドの見出しアンカーだけを変更。コード・実行器は同一であり、manifest比較で確認した。
- `final-candidate.json`、各manifest、`contracts.log`、`guide-links.json`、`live-input-boundary.*`、`http-check.json`、`worker-install.json`、最終Plugin Checkと導入結果を保存。

版表記は0.3.6の開発候補のままであり、既存提出版と同じ配布物ではない。ファイル名・manifest・ハッシュで識別する。既存ZIPは上書きしていない。公開申請前には作業ブランチの取り込み・正式な候補識別を別途行う。本番・既存S3原本と履歴・タグ、研究側の未コミット変更は変更しない。
