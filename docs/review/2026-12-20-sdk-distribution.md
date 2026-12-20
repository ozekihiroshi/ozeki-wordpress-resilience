# Resilience 0.3.11 配布工程の軽量化試験（2026-12-20）

公開版と同じ製品コードで配布方法だけを変えた非公開の試験。実行器・設定・保存形式の変更なし。S3バックアップ製品は対象外。

## 再実行

WSL Ubuntu 24.04 の packages/markdown-m1 から実行する。PHP CLI、Composer、Python 3 が必要。出力先には未使用の名前を指定する。

```sh
python3 tools/build.py /tmp/ozeki-resilience.zip
python3 tools/build-distribution.py --full-sdk /tmp/compare-full.zip
python3 -B tests/construction-shipping.py
```

引数が出力先だけの場合が通常配布。従来の vendor と出力先を渡す形式は準備済み依存ファイルの梱包専用で、軽量化を行わない。

一時領域で composer.lock から開発依存なしでインストールする。配布時だけ SDK 3.401.5 の `Aws\Script\Composer\Composer::removeUnusedServices` に S3 を指定し、427 サービスを除外して autoload を再生成する。SDK 自身が維持する S3、Kms、Sts、SSO、SSOOIDC、Signin のクライアントとモデルを展開済み ZIP から検査する。SDK 更新で保持対象が変わった場合は検査結果を確認し、必要性を再評価する。開発用 vendor は変更しない。

## 比較

| 配布物 | ZIP バイト | 展開バイト | ファイル |
| --- | ---: | ---: | ---: |
| WordPress.org 公開版 0.3.11 | 8,718,024 | 64,816,700 | 3,855 |
| 同じ梱包工程で全 SDK を含む対照版 | 8,333,106 | 64,816,700 | 3,855 |
| 軽量試験版 | 1,440,806 | 6,381,546 | 778 |

公開版から除外された 3,077 ファイルはすべて vendor/aws/aws-sdk-php/src 配下。追加なし。残した 778 ファイルは公開版とバイト一致。圧縮方法の違いを除くために用意した対照版に対しても ZIP は 82.7% 縮小した。配布試験 5 件合格。再ビルド時も同じ SHA-256 を確認した。

- 公開版 SHA-256 `fd4a712ff2940587743b5b6f6860b290c6415e25e7706789f4f5f4c751248751`
- 軽量版 SHA-256 `33d00a852cea2ef7b3939377995f142dcb7a39575c4a97446e1d74e329ef00e0`

## dm

専用の test-web と backup-web を WP-CLI で上書き更新。双方で有効化状態、778 ファイル、同梱 S3Client の読込みパスを確認。backup-web の Plugin Check 2.2.0 は指摘なし。

- 軽量試験は config-bounded.json で main / review / native 合格。初回 66/66、再保存後 45/45 を登録・照合。592.857 秒、片付けエラーなし。S3 は代替のため SDK 接続の証明には次の実試験を使用。
- 実 S3 は試験用 sites/test-web/cycles/sdk0311-20261220/ のみ使用。初回保存 3.44 秒、通常操作 20/20 確定、欠落なし。初回分を含む 24/24 登録・照合、実行器 169.2 秒、準備と利用確認込み 460.74 秒。dm の cycle-sdk0311-20261220/final-summary.json と cycle-state.json で確認。
- Markdown、表、画像の新参照、ACF、会員設定・制限、CF7 と Flamingo 受信内容、ゲスト拒否、パスワード再設定後の会員ログイン・閲覧、管理者の編集・再保存を HTTP で確認。両サイトの匿名アクセスはトップ、REST、uploads の 6 箇所とも 401。
- 復旧側は読取り専用で、再保存は WordPress 内まで。実 S3 への再転送、ブラウザ目視、全認証方式、他の SDK 同梱製品との共存、SVN の速度改善は今回の確認範囲外。公開作業なし。
