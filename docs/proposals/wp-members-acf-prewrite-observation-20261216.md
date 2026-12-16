# WP-Members・ACF の日常操作と書込み前の素材（2026-12-16）

dm の S3 なし main シナリオに観測だけを追加。実行名 owr-accepted-core-Oq8A4l14。対象は保存元の通常操作。テスト用コピーのフィルターは受け取った値をそのまま返した。以下の記号は同一リクエストを表し、値は PHP serialize 後の SHA-256 先頭10桁。短縮値は観測用であり、製品の照合に使わない。

|操作|観測した順序|判定|
|---|---|---|
|全体設定|update_option → updated_option、wpmembers_settings 72f9b6e4e1|変更時に前後一致|
|閲覧制限|add_post_meta → added_post_meta、_wpmem_block 81287183f1|追加を確認。解除は削除通知の確認が必要|
|ACF 定義|acf/prepare_field_group_for_import → acf/import_field_group、group_follow は前後とも1項目|件数だけでは定義の同一性を証明できない|
|ACF 値|acf/update_value → add_post_meta → added_post_meta、follow 800e75a922。続いて _follow の追加前後 76f856ac96|テキストの新規保存。参照キーも別の書込み|
|会員項目定義|wpmembers_fields の update_option → updated_option が2操作で各々一致、4be261b74b と 51ee0c2e9b|設定全体を日常差分に含めず、操作対象の定義だけを選ぶ|
|会員作成|wp_pre_insert_user_data → company の追加前後 36761a168e → user_register|初期値と次の変更は別|
|会員編集|wp_pre_insert_user_data → company の更新前後 fb74e9f0bc → profile_update|前の作成操作にこの値を混ぜない|

## 実装に移す条件

- 操作内で対象ID、キー、書込み種別、順序を対応付ける。新規は結果IDで結び、別の操作の現在値から穴埋めしない。許可した項目だけを残す。ユーザーのパスワードやハッシュは除外する。
- wp-includes/option.php 923 と meta.php 259 では同値で通知前に戻り得る。通知なしを空文字や解除と解釈しない。user.php 2603 は更新結果を直接確認せず、その後 profile_update が発火し得る。これだけで個々の書込み成功を証明しない。
- ACF includes/post-types/class-acf-field-group.php 475–559 は既存定義の削除や各フィールドの登録を経てグループを保存する。元の取込ファイルと各定義の結果を区別する。
- 製品側はまだ保存後の取得を含む。今回の観測は書込み前の値だけから再構築した試験ではない。初回保存は別扱い。

既存 main は再保存・再再構築まで終了コード 0、400.073 秒。復旧先2サイトの匿名アクセスはトップ・REST・確認用ファイルとも403。試験環境の撤去エラーなし。
