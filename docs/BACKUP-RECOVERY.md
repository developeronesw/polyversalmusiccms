# Backup and recovery — Phase 1 foundation

The CLI snapshot command is deliberately separate from the web application. It requires an existing GPG public key, pg_dump, tar, a private output location outside the web root, sufficient space, and an administrator with access to the PHP application. The decryption key must be held separately; loss of it makes snapshots unusable. Do not use production data until a restore rehearsal passes.

- Put the site in maintenance mode and stop all queue workers and schedulers so file and DB snapshots do not diverge.
- Run `php artisan polyversal:backup --recipient=<GPG fingerprint> --output=/secure/backups` as the authorized service account.
- Verify the encrypted archive can be decrypted in an isolated private test directory. Never extract into a live installation. The archive contains database.dump, active.env, data/ and storage/ (or the configured data directory basename). PHP code is recovered from the matching release.
- Restore the database into a new empty database with pg_restore; never overwrite the active database automatically. Restore the saved app key, installation state and persistent files to their original protected locations. The encrypted installation state contains DB connection settings, so a changed DB destination requires an explicit offline migration procedure, not hand-editing ciphertext.
- Verify account access, settings, media and financial data before switching traffic. Resume workers and maintenance mode only after validation.
- This command does not back up external S3 buckets. S3 snapshot and disaster recovery must be implemented before enabling that mode. Automated restore, update rollback and rehearsal remain pending. No web endpoint exposes backups.
