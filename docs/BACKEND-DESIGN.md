# Backend design modernization
The owner-approved reference designs define a shared futuristic dark workspace. The existing uploaded logo and brand palette (obsidian #0e0a0c, panel #191115, burgundy #501c35, gold #e4be77, ivory #f5e8d9) are unchanged. Public layouts and playback are not part of this change.

## Shared layout foundation
AdminLayout.vue is applied in the Inertia resolver to Dashboard, Catalog (artists, releases, media), Tracks, VideoStudio, MerchStudio, Orders, WebsiteStudio (slides, featured, pages, navigation), Analytics, Royalties, LegalStudio, LegalCase, Users, AuditLog, Settings, PaymentSettings, EmailSettings, PaymentRecovery, MembershipInvoices, StripeDispute, StripeReport, Updates, Onboarding, Security and VerifyEmail. Restricted onboarding/security/verification screens receive the minimal branded access layout without administrative links. Public pages, setup and existing branded login remain unchanged. Navigation is role-aware; existing backend authorization is authoritative.

The first implementation adds a persistent sidebar, page finder (navigation links only), quick actions, mobile navigation, reusable scoped panel/form styles, real page-level catalog counts, media selection/details and campaign previews. The AI panel explicitly shows disconnected status; it makes no provider calls. No model dependency is added.

## Outstanding
This is a UI foundation, not full design acceptance. Individual page-specific layouts, actual global record search and notifications, queue dashboards, automated ZIP ingestion, independent advertising banners/rotation, local inference and all-page visual acceptance remain to be completed. Do not invent statistics or expose private legal documents. Do not alter the approved logo or brand colors.

## Verification
Existing functional regression tests remain in place. Browser QA adds shared sidebar checks on existing navigation routes, responsive settings checks and disconnected AI state. Full visual acceptance still requires screenshots and review of every authorized page and role. The shared hosting deployment requires a separate data-preserving procedure; unsigned test artifacts are not eligible for managed activation.
