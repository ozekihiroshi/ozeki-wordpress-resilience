# Preservation and normal-registration reconstruction

Resilience preserves information assets and re-registers selected, successfully saved content through WordPress and the relevant plugin's ordinary registration/settings mechanisms. It does not independently judge whether a document's content is good or bad, nor certify every plugin's future behavior.

An unknown shortcode is part of the original text. Its presence alone is neither evidence of danger nor a reason to reject the document. Preserve it unchanged and pass it through normal registration. Do not strip it, invent arguments, interpret private IDs, install its plugin, or repair internal state. The receiving WordPress/plugin owns ordinary acceptance and rendering. Unsupported functionality is outside Resilience's reconstruction guarantee; other plugins are allowed to coexist.

Supported references still require recorded identities and normal registration results to connect new IDs. Missing supported references or content mismatches are integrity failures, not judgments on the document's merits.

## Outcome rules

1. Preserve the input before the observed normal operation where the capture boundary permits it.
2. Observe the normal operation's outcome. A redirect, HTTP success or core post update alone may not prove a plugin saved its source.
3. Confirm registration only with the expected outcome and required content read-back.
4. A rejected operation is an audit record, not a successfully posted version. Do not replay it as successful registration.
5. Interrupted, partially failed or unknown operations remain unresolved. Do not finalize a continuous reconstruction point through them or infer retries.
6. Reconstruct the chosen confirmed point through ordinary registration and compare the promised content. Mismatches remain incomplete, without internal repairs.

Successful publication is the basis for eligibility to follow content; it is not a malware-free certificate. An operator can choose an earlier confirmed point after discovering a later alteration. Resilience does not automatically identify the last uncompromised version.

Initial preservation captures the eligible current state under its separate baseline contract; it does not invent historical success records.

## 原則（日本語）

通常保存の成功が確認された原文を、選択した復旧時点まで、WordPress・対象プラグインの通常の登録・設定機能で再登録する。

- 未知のタグは原文の一部であり、未知というだけで危険扱い・ページ全体の保留・削除をしない。
- 未対応プラグイン固有の設定・ファイル・ID関係までは再構築や動作を保証しない。共存自体は禁止しない。
- 投稿内容の受入れ・表示は通常のWordPress・プラグインの処理に任せる。Resilienceは保存成功・内容一致・対応範囲の参照関係を確認する。
- 投稿失敗は成功した正式版にしない。結果不明・部分失敗も成功扱いにせず、原本を残して未完了とする。
- 後から改ざん等が判明した場合、管理者が混入前の確定点を選べるようにする。無感染の自動保証ではない。

## Current implementation boundary

The 2026-11-29 change removes unknown-shortcode rejection, without a Download Monitor-specific exemption. Masking is only a temporary parser view; original bytes remain intact.

Markdown editor completion checks that the normal handler stored the submitted source. Existing explicit HTML policy checks and block-schema support are not globally removed by this focused change; broader policy alignment must not be described as completed here.
