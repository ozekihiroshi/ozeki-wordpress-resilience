# 0.3.11 — preservation status and release evidence

The real S3 run on d43a783 confirmed 20 operations while the local journal still described them as pending. The reference selected for the worker matched the source acknowledgment. On WordPress 7.1.4, 24/24 registration and content checks passed, followed by member access and administrator edits. The run used isolated test-web and backup-web. It predates the display correction.

The journal now reports local recording alone. ConstructionPreservation::status checks one journal snapshot against the destination binding, acknowledged range and digest. Transfer attempts retain earlier failures and no longer determine the current status. An unverified or foreign reference is withheld. The latest confirmed material assessment, protection setting and recovery job remain distinct.

The regression failed before the fix. The revised source passed 69 contracts, 21 boundary-tool tests and a 75-unit evidence inventory. The dm simulation on WordPress 7.2 used isolated storage. It checked the management page after transfer and verified 66/66 operations, then 45/45 after editing and saving again. Destination checks covered Japanese and English, a stale worker and an uncertain start. Runtime was 615.129 seconds. No new S3 run is claimed for this change.
