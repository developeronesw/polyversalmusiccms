# Five-phase roadmap

1. Core: root installation, PostgreSQL, owner and staff permissions, MFA, approved login/admin design, settings, SMTP, storage abstraction, backup and verified updater foundations. CI and dependency locks. Acceptance: actual installation, permissions, settings and recovery tests.
2. Catalog: approved public UI and persistent player, artist portal, media library, ZIP metadata, protected original and preview processing, YouTube embeds only, page builder, sliders, menus, featured content.
3. Commerce: 45-second previews, complimentary full-length for active staff/artists, $9.99 Stream Pass, $0.05 track/$0.50 album access for 24h, wallet ledger, digital purchases, fashion-led store, US variants, stock, shipping and Stripe Tax/checkout.
4. Label operations: signed human artists vs owner-managed AI profiles, hashed single-use 72h invite, secure legal vault (W-9, ID, e-signatures), per-artist royalty accounting, manual payouts, validated analytics and marketing. Unresolved allocations remain configurable, not invented.
5. QA: real deployment, release package, upgrade/restore rehearsals, performance, security, responsive checks and stable release.

Official single-label target: www.polyversalmusic.com, /admin and /artist, Ubuntu 24.04, local storage with optional S3, no Docker required. All updates administrator-controlled, only from verified official releases. Preserve settings, users, media, artist email addresses, legal records, orders, wallets and financial/analytics history. No automatic installs from commits. Main branch only.
