# Barnee product rules

Follow the Laravel Boost guidelines for framework conventions. Where they conflict with the Barnee product rules below, the Barnee rules win.

Project: **Barnee** (pronounced BAR-nee), a mobile-first campus dating app + anonymous-capable social feed, with a coin economy. Domain: barnee.app.
The name is always written `Barnee` (never Barney/Barni). Never hardcode it: read `config('app.name')` (set from the `app_name` setting).
**Before writing any code, read `PRODUCT_SPEC.md` (repo root) fully.** It is the source of truth. If the spec and your instincts disagree, follow the spec and ask.

## Stack (fixed)
- Laravel monolith. No separate API layer, no SPA. UI is **Livewire + Tailwind (+ Alpine)**. No Filament.
- Custom admin area under `/admin` (Livewire + Tailwind), guarded by a role policy.
- Chat realtime: Laravel Broadcasting with **Pusher** + Laravel Echo, with `wire:poll` as fallback.
- Web push: `laravel-notification-channels/webpush`, installable PWA (manifest + service worker).
- Media: Cloudflare R2 (S3-compatible disk). Payments/payouts: **Bachs.io** (docs in `docs/bachs/`).
- Third-party calls always sit behind an interface (`PaymentGateway`, etc.) so they can be faked in tests.

## UI work
For ANY user-facing screen or component, use the `campus-dating-ui` skill (source of truth: `.ai/skills/campus-dating-ui/`; its `references/` and `assets/` live there). Reuse its components and tokens; never print another user's image outside its avatar/media components.

## Golden rules (never break these)
1. **Money only moves through `WalletService`.** Coins are integers. Every movement writes an immutable ledger entry, inside a DB transaction with `lockForUpdate()` on the wallet row, with a unique idempotency key. Never edit balances anywhere else.
2. **Nothing priced is hardcoded.** Prices, fees, limits, plan list, and feature flags come from admin-editable settings/plans tables (see spec section 10). Seed sane placeholders only.
3. **Media visibility is decided in one place.** Every image/video/avatar shown to a viewer goes through `MediaVisibility` (resolves a real photo vs a fallback avatar and enforces blocks). Incognito hides a member from Discover only; it never locks their media. Media originals live on a non-public disk and are served via authorised/signed routes. Never put a media original URL in HTML, Livewire payloads, or JSON.
4. **Anonymous content never reveals its author.** Always render authors through `AuthorPresenter`. Anonymous items must not leak through counts, notifications, likes lists, search, or Livewire state.
5. **Credit coins only from a verified Bachs webhook or server-side verification**, never from a browser redirect. Webhooks verify signatures and are idempotent.
6. Authorisation via Policies on every action. Rate-limit OTP, PIN, login, Crush, and messages.
7. PINs and OTPs are stored hashed. PIN: 4 digits, lockout after repeated failures.
8. Feature tests are required for: wallet ledger, plan purchase webhook, Crush send/accept/decline, message charge, transfer, withdrawal, media visibility, incognito discovery, consent, anonymous author hiding.
9. **Crushes are charged when sent.** The platform is credited in full, the recipient's share is paid on accept, and a decline is non-refundable. State this before charging.

## How to work
- Build **one phase at a time** in the order given in spec section 15. Finish, run tests, then stop and summarise before the next phase.
- Prefer Action classes (`app/Actions`), Form/Livewire validation, enums for fixed types, and small commits.
- Do not add packages, tables, or features outside the spec without asking. Flag anything marked **ASSUMPTION** that you had to rely on.
