# Phase 2: catalog and public site

Phase 1 development baseline: main 2e941c2, workflow #21, 7 tests / 160 assertions, both jobs successful. Production release blockers remain in the Phase 1 acceptance document.

First increment: explicit human/AI artist identities, optional assignment to an authorized existing user, artist-scoped catalog access, reusable private artwork records and release drafts. Only label administrators can create/activate/publish profiles or change account assignment. Artist/producer accounts may edit their own active profiles and drafts; no public artist registration or human onboarding yet. The owner may manage every profile through Label Control. Album publishing remains disabled until track processing and rights validation are implemented. No master recording or legal document route is added.

Cloudflare provides edge HTTPS for www.polyversalmusic.com. DNS and nameservers alone do not encrypt the origin connection: use Full (strict) and a valid origin certificate, restrict origin access, and configure trusted proxy handling at deployment. No certificate provisioning in Phase 2.

Second increment: public homepage shell and published roster/profile routes, initial roster-driven promotional slider (temporary until managed campaigns), responsive sticky navigation and actual artwork delivery. No fabricated releases or player controls. The original public design remains the target; exact visual parity, player and campaign editor are not yet complete.

Next: media ingest and preview generation, persistent player, campaigns, page builder, navigation, videos, listener accounts, full regression coverage. Keep all original artwork out of public source; upload via authorized installation.

Browser regression coverage added for profile creation, artwork upload, publication, guest access, mobile navigation and responsive overflow. Acceptance depends on the actual CI results.

Third increment: private individual track uploads, processing jobs, duration and metadata extraction, and derivative-only draft preview access. Added integration coverage with a synthetic one-minute WAV, real FFmpeg conversion and ownership checks. Queue dispatch is faked in the new test and the job handler is invoked directly; separate real-worker acceptance remains pending. ZIP ingestion and public playback are next.

Album ZIP increment: bounded private import into an existing empty draft, natural filename order, queued track processing, archive unit tests and full HTTP endpoint regression for duplicate imports and cross-artist access. CI run #27 passed the build job with 7 tests / 211 assertions after explicit FFmpeg provisioning. Full later workflows must pass before the latest importer can be called verified.

Publication increment: explicit rights confirmation, complete ready consecutive track list, cover, active public artist, master/preview presence, duration and size checks. Label takedowns enter held status; only label administration can return them to draft. Public music pages and artwork use published active artists/releases; only derivative IDs resolved through track relationships can be played, with bounded single HTTP Range responses. No full-length stream or paid entitlement yet. Public preview caching is disabled so removed releases cannot be fetched from stale cache. Browser player still being developed.

Website increment: administrator-only campaign sequence, curated public artists/releases, navigation editor with approved built-in destinations and published custom pages, draft/published block pages and drag/up/down ordering. All content is text-rendered, not arbitrary executable HTML. Homepage automatically excludes unpublished targets. Existing catalog fallback remains. Initial block types are heading, paragraph and quote; image/video/catalog blocks, live preview, scheduling and revision history are not implemented. Browser acceptance remains required.

Workflow #33 completed successfully: 9 tests / 279 assertions, actual Redis audio processing, public player persistence and takedown browser test. Website studio now has dedicated browser regression for public custom page, reordered blocks, campaign and navigation; results pending. If an explicitly curated campaign becomes unavailable, it is removed rather than automatically replacing it with a different artist. An empty configured sequence still uses the roster fallback.

Listener increment: guest registration with fixed listener role, case-normalized username/email, validated password and email verification, session regeneration, private account page and display-name editing. No payment or library entitlements until Phase 3. Test case sets the correct Inertia component search directory (case-sensitive Pages). SMTP delivery needs real deployment verification. No arbitrary self-assigned privileges or email edits.
