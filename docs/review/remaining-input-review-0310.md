# 0.3.10 入力境界の残件評価

以下はdm検証前の評価。追加確認11件の結果は [dmで確認した入力境界11項目](dm-review11-verification.md) に記録した。

対象は689c525時点の台帳14処理と6項目群。評価は製品の通常経路と各処理の責務に限定する。

| 対象 | 判定 | 根拠・残る確認 |
|---|---|---|
| BaselineMaterials.php::files | 追加確認 | 実ファイルとsymlink拒否は検証済み。列挙後の読取り失敗をcaptureから最終確定まで通す証拠が不足。 |
| ConstructionCapture.php::restBefore | 追加確認 | 実RESTで非公開状態・CF7・削除の実効値は一致。生画像のサイズ境界と対応ファイル名の実転送は別。 |
| ConstructionCapture.php::adminBefore | 追加確認 | nonce・権限・操作別抽出・ACFグループ完了判定は確認済み。multipart異常時から後続保存までの一連の証拠を要する。 |
| ConstructionCapture.php::receiptBefore | 追加確認 | CF7の通常引数と登録結果は別記録。拡張フィルターが追加する値の保全範囲、記録失敗時の受信継続を確認する。 |
| ConstructionInitialReferences.php::read | 追加確認 | 初回参照3形式と不正ヘッダーを試験済み。contents・links・navigation内の不正形状をどの対象の診断として返すか未確認。 |
| ConstructionInput.php::admin | 対応済み | 共通のoperationとbodyに委譲。対象項目の選択・型検証は10操作164ケース。所有側の意味検証は下記各群で管理。 |
| FlamingoReconstruction.php::recordedInputPlan | 対応済み | 製品内の呼出元なし。現行公開経路の判定対象外。再利用時には改めて評価する。 |
| FormMaterials.php::receiptFieldRules | 対応済み | 製品内の呼出元なし。現行公開経路の判定対象外。未使用関数自体の動作保証は含めない。 |
| MediaMaterials.php::current | 追加確認 | 実ファイルの.htaccess・web.configと継承条件を試験済み。親ディレクトリのリンクとDB読取りエラーは未確認。 |
| ReceiptMaterials.php::validate | 修正必要・修正済み | 受信IDとフォームIDの整数キャストが真偽値・配列・数値接頭辞を受理した。正の整数と表現可能な数字列だけを検証し、受信本文とハッシュの対象バイトは保持。registration_jsonは現行のこの入口ではハッシュ照合用。 |
| ConstructionInput.php::body | 対応済み | 操作別の許可キーを抽出してからunslash。非対応キー・不正な入れ子・所有項目と会員項目の衝突を既存試験で照合。 |
| ConstructionInput.php::validateField | 対応済み | 制御値の型・形式と所有側で正規化する文字列を分離。対応フィールドの型と値保持を確認。各所有側の意味検証の残件は下記に分離。 |
| ConstructionInput.php::operation | 対応済み | 操作と画面を一度だけ決定。画面とpageが食い違うケースと対応10操作を試験。 |
| ConstructionInput.php::adminScript | 対応済み | 正規画面とサブディレクトリを許容し、不一致パスを拒否する対照試験あり。 |
| POST 制御 | 追加確認 | 日付・状態の型とIDは検証済み。クラシック画面で所有側が日時を正規化した変更の再登録一致を確認する。 |
| POST ACF | 追加確認 | field keyの検証と原文保持は確認済み。対応型の値形状を所有ACFが拒否した場合の確定結果は未確認。 |
| USER 制御 | 追加確認 | メール・URL・IDの用途別検証あり。通常プロフィールで所有側が受理・正規化するURL等との一致は追加確認。 |
| USER 原文 | 対応済み | 文字列型と非破壊保持は契約試験、所有側の正規化は実WordPressの表示名で元入力との一致を確認。 |
| FIELD 制御 | 追加確認 | 行数・列数・順序は数字列、設定は文字列として検査。所有側の0と空欄の扱いを実設定で照合する。 |
| FIELD 定義値 | 追加確認 | 選択肢・ラベル・区切り文字の保持、URL用途の検査あり。pattern・リンク・選択肢を含む実設定の保存と再登録一致を確認する。 |

既存根拠は [dmでの独立再確認](../proposals/review-0310-sanitization-recheck.md)、[材料境界の試験記録](boundary-followup-results-20261207.md)、[操作・項目別の契約試験](../../packages/markdown-m1/tests/review-039-admin-fields.php)。今回のID修正は [材料境界の回帰試験](../../packages/markdown-m1/tests/material-boundary-followup.php) に正常数字列、最大値、不正型、範囲外を追加した。既存検証ZIPは修正前のもの。
