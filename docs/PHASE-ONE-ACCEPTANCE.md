# Phase 1 acceptance gate

Do not designate Phase 1 complete merely because a source build succeeds.

## Automated coverage
- Foundation build: PHP syntax, Composer, Vue/TypeScript, Vite, PostgreSQL setup, one-time key, role checks, MFA, basic settings, release-manifest signature, root-level package validation.
- Ubuntu browser job: unpack actual build artifact, Nginx root routing, PHP-FPM, PostgreSQL, Redis and FFmpeg readiness, actual HTTPS first visit, wrong setup key rejection, setup, logo, installer lockout, login, MFA, settings persisted across PHP-FPM restart, private path denial, responsive dashboard overflow, logout.
- Recovery job step: maintenance-mode encrypted local snapshot, decrypt in private directory, compare media/config/legal fixtures, restore into a different disposable PostgreSQL database and validate accounts, email, MFA and settings.

## Still required
- Real upgrade activation/atomic switch, migration handling, failed-upgrade rollback and successful upgrade data-preservation tests; signed staging currently does not activate.
- Full restore boot using restored configuration and database, including recovery after changed host/database credentials.
- Redis-backed application cache/queue and worker execution (service availability is not integration).
- Password reset and email-verification tests, recovery-code replay tests, multi-role grants and revocation.
- Visual parity with the approved artwork and prototype screenshots; responsive overflow alone does not establish parity.
- Local/S3 storage abstractions, release signature/key provisioning, reproducible dependency locks and security review.
- Live domain/TLS and real SMTP verification and production load are deferred to deployment in Phase 5; do not require the owner's VPS for the foundation QA.

All new testing uses disposable data on GitHub-hosted runners. Do not use real artist records, real payment keys or user credentials.
