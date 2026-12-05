# Nonfinancial production acceptance

Scope: compiled test candidate on disposable GitHub Ubuntu. No production data, Stripe transactions or deployment.

| Gate | Evidence and threshold |
|---|---|
| Existing functional regression | All application, installer, browser, worker, storage and recovery checks green |
| Dependency advisories | Audit exact generated Composer and npm lockfiles from same package; Composer audit clean, npm no high/critical findings. Advisory service failure blocks acceptance. Commit and verify reviewed lockfiles before official stable release. |
| Browser security | Authenticated cross-site request rejected, private encoded paths denied, frame blocking and nosniff headers |
| Legal scanner | Real clamd + clamdscan accepts clean synthetic fixture, rejects harmless custom signature and fails closed when daemon stopped. Not certification of current malware definitions or all upload routes. |
| Responsive browser smoke | Chromium, Firefox, WebKit; 6 public pages across 5 viewport widths; no document overflow or uncaught page errors. Does not certify Safari/iOS hardware, accessibility or exact approved design. |
| Concurrent HTTP delivery | 50 simultaneous preview range requests, then 100 mixed public/range requests (25 audio, 75 page). All responses must match status and audio byte range; p95 <= 10 s generous CI smoke threshold. Not continuous listener capacity. |
| Restart recovery | Nginx/PHP-FPM/Redis restart, HTTP and queue recovery |
| Disaster recovery | Existing encrypted backup, isolated restore and synthetic signed upgrade/rollback |
| Official release | Not yet authorized. Stable version, committed lockfiles, external security/visual acceptance, approved policies and official signing key still required. |

Additional mandatory acceptance outside this batch: full role-specific form/action and legal browser workflows, real TLS SMTP test, current malware definitions, expanded injection/abuse testing and independent security review, long-duration mixed workloads on target-class hardware, database outage/disk-pressure/interrupted-upload recovery, privacy and retention policy, accessibility review, exact signed release ZIP install. Finance and actual target-VPS acceptance remain separate blockers. No claim of production readiness based only on CI.

## Workflow #65 and follow-up
Build and exact resolved dependency audits passed (849 assertions; Composer exit 0, npm exit 0 at high severity threshold). 90 public viewport checks passed; 12/12 preview requests p95 190 ms, 50/50 p95 573 ms, 100/100 mixed p95 1112 ms. Scanner failed on PID-file permission; downstream recovery steps skipped. Follow-up uses a foreground systemd-managed daemon, standard ClamAV paths and restricted group socket, tests the actual legal invitation-to-approved-artist browser flow with synthetic files and scanner-required configuration, and adds an isolated database connection outage/recovery probe. The legal email-verification fixture is seeded only in CI, not a real SMTP test. Audited lockfile bytes are exported in maintainer-readable logs, not automatically pushed; lockfiles must still be committed. Extended streaming, full interaction/accessibility and independent security/retention review, disk pressure, interrupted uploads, official release signing and financial completion remain required. No production data or deployment.

## Workflow #66 follow-up
Workflow #66 build and exact dependency audit passed; the foreground ClamAV daemon started and the browser reached Legal Studio, but exact Artist label lookup timed out. Explicit accessible names now match the working catalog selector convention, including the verified listener and document type controls. The browser still requires the real protected invite endpoint to return HTTP 201 and verifies the one-time code and entire downstream legal workflow. Both dependency lockfiles are pinned from the successful #66 audit export (SHA-256 verified against the logged digests). Future CI requires these committed files, Composer lock validation, npm ci and unchanged lockfiles at package creation. New commit requires full CI verification; all downstream recovery and release gates remain mandatory. No live funds, real documents or VPS changes.
