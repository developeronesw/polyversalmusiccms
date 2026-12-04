# Phase 1 acceptance gate

## Verified on main
- Run #17 (8d6d9f0): 7 PHPUnit tests, 140 assertions, complete Ubuntu 24.04 root ZIP/browser installation, Nginx/PHP-FPM, PostgreSQL, Redis worker, private paths, encrypted backup, separate restored instance, MFA recovery replay denial, signed offline activation and injected post-exchange rollback. Both jobs passed. Original account credentials, MFA, settings, logo, media/legal fixtures, and original database were preserved.
- Run #19 (872c0c2): repeat full suite plus S3-compatible emulator round trip and setup logo/login artwork upload. Both jobs passed.

## Current acceptance boundary
- Administrator activation authorization, password re-confirmation, signed digest matching, durable request claim and replay protection are covered by newly added application tests. Verify their CI results before marking passed.
- The optional managed deployment service is an opt-in source implementation. Its orchestration under a dedicated FPM/worker service and root-owned deployment plan has not yet passed full end-to-end acceptance. Keep POLYVERSAL_MANAGED_UPDATES disabled until that rehearsal passes. The verified offline CLI remains the fallback.
- Approved original art is supplied privately. Browser tests use synthetic artwork; exact visual parity with the private original is still a review task. Phase 2 connects real campaign and catalog data.
- The S3 emulator exercises the HTTP adapter, not a live provider. Real bucket policies, backups and local-to-S3 migration are not certified.
- Production acceptance still requires reproducible lockfiles, security review, signed release/key provisioning, deployment plan, dedicated service isolation, live domain/TLS, SMTP delivery, storage provider checks, offsite backup and load testing. Do not deploy unsigned alpha builds to production.

Use only synthetic fixtures in public CI. No real customer, artist, payment, SMTP or signing secrets belong in Git.
