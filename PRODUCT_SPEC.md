# PRODUCT SPEC: Barnee

Items marked **ASSUMPTION** were chosen by the planner, not stated by the founder. Implement them, but keep them easy to change (admin setting or isolated code).

---

## 1. What we are building

A mobile-first, installable (PWA) web app: **one Laravel monolith** (Livewire + Tailwind). Three systems share one account and one wallet:

1. **Dating grid** for students from different universities.
2. **Social feed** (Facebook/X style) where posts, comments and replies can be anonymous.
3. **Coin economy.** Coins pay for **Crushes** and chat messages. Coins earned from accepted Crushes can be withdrawn to a bank (behind an admin switch).

Core idea: every profile is **public to signed-in members** by default. Members who want to stay off the dating grid can turn on **Incognito**, which hides them from Discover only; their profile, posts and chats remain visible. We do **not** sell phone numbers.

### Brand
- Name: **Barnee**, pronounced BAR-nee (Nigerian slang for "my babe"). Always spelled `Barnee` in UI copy; never Barney, Barni or Barnie.
- Domain: `barnee.app`. Also own `barney.app` and redirect it, because people will hear "Barney" and type it.
- Never hardcode the name: use `config('app.name')` fed by the `app_name` setting. The PWA manifest (`name`, `short_name`, icons) is generated from config so the installed name can be changed later (for example to something more discreet) without a code change.
- The welcome screen shows "Barnee" with a small "(BAR-nee)" pronunciation line once.
- Copy works for any user ("Find your Barnee"); avoid possessive "my Barnee" phrasing.

## 2. Glossary

- **Public profile:** the default. Signed-in members can see the profile, photos, posts and comments.
- **Incognito:** a member is hidden from the Discover grid only. Their profile, feed activity and chats remain visible.
- **Crush:** a paid affection sent from a sheet. The recipient can accept or decline. Declining is non-refundable.
- **Subscribed:** the user has bought at least one coin plan. (`users.has_subscribed_at` set on first successful plan purchase.)
- **Purchased coins / Earned coins:** two wallet buckets. Only earned coins are withdrawable.
- **Platform wallet:** system wallet that receives Crush fees and other admin fees.
- **Campus-verified:** the user verified an allowlisted `.edu.ng` email by OTP. Only the institution, domain, hash and timestamp are stored.

## 3. Accounts, auth, onboarding

**Register:** email, unique username, password, date of birth (must be 18+), gender (male | female). Then email OTP verification.
- Login uses **username + password**. The username is unique, lower-case and immutable for the user (admin can change). Transfers use it.
- OTP: 6 digits, hashed, 10-minute expiry, 5 attempts, resend throttled.
- Use a first-party Laravel auth scaffold compatible with Livewire; do not hand-roll hashing or sessions.

**Consent (after email verification, before onboarding and every member screen):**
- Explain that profiles, photos, posts and comments are visible to signed-in members by default.
- Explain that **Incognito** hides the member from Discover only, not from the feed, comments, chats or direct links.
- Explain that a declined Crush is **not refunded**.
- Require a checkbox accepting the **Terms** and **Privacy Policy**.
- Store `terms_accepted_at`, `privacy_accepted_at` and the accepted `consent_version`. A version change re-prompts every member. Admins are exempt.

**Onboarding (after consent, must be completed before the user appears in the grid):**
1. Upload up to **6 photos and 2 videos** (size caps in settings). The first photo becomes the profile picture; at least one photo is required.
2. Bio, school (from admin-managed `schools`), department, level.
3. Personal details: relationship goal, height, religion (optional), smoking, drinking, interests (tags), personality traits (tags), languages.
4. Gender preference: **interested in** male | female.
5. Location: browser GPS permission. Store lat/lng privately; also store city/state text for the badge. **ASSUMPTION:** if GPS is denied, user picks city/state manually and shows no distance.

**Incognito later:** a switch in Settings → Privacy hides or shows the member in Discover immediately. Existing private profiles migrate to Incognito. There are no unlocks and no refunds for past unlocks.

**Security PIN:** 4-digit PIN created the first time the user does a money action (transfer or withdrawal). Hashed. Lockout after 5 wrong attempts for 15 minutes.

**Campus verification (optional):** registration accepts any email and every member has full access to the app from day one. An admin toggles campus verification in Settings.
- When on: an unverified member sees a **campus email sheet once per login session** (dismissible); verified members do not. The member enters an email whose domain is on the admin-managed `.edu.ng` allowlist. A 6-digit OTP is sent; success stores only the institution, domain, a one-way hash and the verified timestamp. The full campus email is not retained.
- When off: no prompt, no Settings section, no badge, no verification copy, no notifications and no requirement.
- **Transfers are never gated by campus verification.** Withdrawals require it only while the campus toggle is on and withdrawals are enabled.
- Admin can see each verified member's institution and domain (not the full email) and revoke. Every revoke is audited.

## 4. Profiles and media visibility

Every place that shows a user (grid, feed, comments, chat, profile, search) resolves identity through `MediaVisibility::forViewer($viewer, $owner)`:

| Owner | Viewer | Shown |
|---|---|---|
| Any onboarded profile | signed-in member | real profile picture, full profile and approved media |
| Any onboarded profile | self | real media, including the Incognito state |
| Incognito | anyone | profile and media; hidden from the Discover grid only |
| Either side blocked | the other | nothing |

- There are no locked profiles, paid unlocks or avatar-only profile pages.
- Profile page content: avatar/photo, username, badge, bio, personal details (section 3 fields), personality and traits, follow counts, posts tab, **Report** and **Block** buttons.
- Media originals are stored on a non-public disk and served only through authorised routes. Incognito is a discovery preference, not a media lock.

## 5. Discovery grid

- Mobile layout: **2 columns x 2 rows visible**, infinite scroll loads more (`wire:intersect`). Page size 18.
- No swiping.
- Each card: a large profile picture, **username and age**, the school short name and city/state, and one action:
  - **Crush** when there is no conversation yet;
  - **Chat** when a conversation exists, including a Crush that is still pending.
- The filter row starts with **All** (active when no filters are set), then **School**, **Age**, **Distance**, and a filter button.
- Default filter: gender = the viewer's "interested in". Extra filters: **school, age range, distance**.
- Order: nearest first, tie-break by last active.
- Exclude: self, blocked in either direction, suspended/banned, incomplete onboarding, **Incognito members**.
- Distance: Haversine on server for ordering and filtering. **Never send coordinates to the client.**

## 5.1 Crushes and chat

- **Crush from a card or profile.** A bottom sheet lists active Crush types with their emoji, name and coin price. The sender picks one and pays immediately.
- **One pending Crush per pair.** Sending opens the conversation immediately; the card switches to **Chat**. The chat shows a pending banner and the composer stays closed until the recipient accepts. Declining removes the empty conversation so the card returns to **Crush** after the cooldown.
- **Declining is non-refundable.** The platform keeps the full amount. The send sheet states this before charging.
- **Accepting** pays the recipient `recipient_coins` into their earned bucket, keeps `price_coins - recipient_coins` for the platform, opens the conversation and posts a free Crush card.
- **Declining** closes the request with an optional reason. The sender sees the reason in the Sent tab; push copy stays generic.
- After a decline, the sender must wait `crush_cooldown_days` before sending another Crush to the same person.
- **Chat text costs `message_cost_coins` (default 3)**, charged to the sender of each text. The receiver earns nothing.
  - Sender not subscribed: show "Subscribe" modal (Crush and message actions).
  - Subscribed but balance too low: toast "Not enough coins, top up" with a link to plans.
- Chat is text only for v1. Unread counts, read state, blocked users cannot message.
- Realtime via Pusher/Echo; fall back to `wire:poll` when the socket is unavailable.
- Charging and message creation happen atomically (no charge without a message, no message without a charge).

## 6. Social feed

- **Posts:** text, images, videos. **ASSUMPTION:** up to 4 images or 1 video per post. Delete post (soft delete). Like/unlike.
- **Repost:** **quote-repost only.** A repost is a post with `quoted_post_id` and its own text. If the original is deleted, show "This post was deleted".
- **Comments** on posts; **replies** on comments; **sub-replies**. **ASSUMPTION:** store two levels (comment, then reply) with `parent_id`; replying to a reply creates another reply under the same top-level comment and prefixes `@username`. Like/unlike and delete on comments and replies.
- **Short timestamps** like Facebook/X: `now`, `5m`, `3h`, `2d`, `Nov 26`, `Nov 26, 2025`. One helper, updated client-side with Alpine.
- **Feed tabs:** "For you" (everyone) and "Following". Infinite scroll.
- **Follow/unfollow:** instant for everyone, no approval step. Counts for followers and following.
- **Clicking an author:** goes to their profile. Incognito affects Discover only; feed authors remain reachable.

### 6.1 Anonymity

- When creating a post, comment or reply, the user can toggle **Post anonymously**.
- Anonymous items show a **freshly generated random username each time** (e.g. `User_k3m9x2`) and the app logo with the letter **U** as avatar. Not clickable.
- Store `user_id` (for the author and admins) plus `is_anonymous` and `anon_name`. `AuthorPresenter` is the only way to render an author.
- Only the **author** sees their own anonymous items, under **Profile > Posts tab**, with sub-tabs **Posts | Comments | Replies**, marked with an "Anonymous" chip. Other viewers of that profile never see them.
- Must not leak anonymous authorship through: post/follower counts on profiles (count only non-anonymous for other viewers), notifications to third parties, like lists, search, Livewire public state, or response timing.
- Admins can reveal an anonymous author **only from a report**, and every reveal is audit-logged.

## 7. Wallet and coins

### 7.1 Model
- Integer coins. Two buckets per wallet: `purchased_balance`, `earned_balance`. Immutable `wallet_entries` ledger rows with: bucket, signed amount, type, counterparty wallet, reference (polymorphic), idempotency_key (unique), balances after, meta (json).
- Spending order: **purchased first, then earned**. This keeps earnings withdrawable for longer.
- All mutations go through `WalletService` with DB transaction and `lockForUpdate()`.

### 7.2 Plans (coin purchase) - admin-editable
Seed (names are placeholders):

| Plan | Coins | Price (NGN) | Rule |
|---|---|---|---|
| Starter | 300 | 250 | can be bought **once per user**, hidden after purchase |
| Basic | 500 | 680 | |
| Plus | 1000 | 1250 | |
| Pro | 2000 | 2745 | |
| Elite | 5000 | 6850 | |
| Max | 10000 | 14600 | |

- Plans are DB rows (`name, coins, price_kobo, one_time_only, is_active, sort_order`). Admin can add/edit/disable.
- Purchase credits **purchased coins** and sets `has_subscribed_at` if empty.
- **ASSUMPTION:** each plan purchase is a one-off payment and the user buys again when they need more; no auto-renewal for v1 (confirm Bachs recurring support before adding).

### 7.3 Gating paid actions
- Not subscribed: any paid action (Crush or chat text) opens a **Subscribe** prompt.
- Subscribed but low balance: toast "Not enough coins" with a top-up link.

### 7.4 Send a Crush
- **Crush types** are DB rows (`name, emoji, price_coins, recipient_coins, decline_placeholder, decline_suggestions, is_active, sort_order`). Admin can add, edit, reorder, activate and deactivate them.
- Sender opens the bottom sheet from Discover or a profile, picks an active type and confirms. The sender must be subscribed and able to afford `price_coins`.
- One transaction creates the `crushes` row, debits the sender (`crush_charge`), and credits the platform wallet with the full `price_coins` (`crush_fee`). Every ledger entry has an idempotency key.
- **Accept:** the recipient receives `recipient_coins` into their earned bucket (`crush_earning`); the platform pays it out from its wallet (`crush_payout`) and keeps the difference. A conversation is opened and a zero-cost `crush` message is added.
- **Decline:** no refund. The platform keeps the full amount. The optional reason is stored and shown to the sender. Push copy stays generic.
- Only one pending Crush per pair. After a decline, `crush_cooldown_days` (default 30) must pass before another Crush to the same person.
- Blocking either member declines any pending Crush between them; the platform keeps the coins as with any decline.
- Historical `profile_unlocks` rows stay read-only for audit. No new unlock rows are written.

### 7.5 Transfer by username
- Sender enters recipient username and amount. Confirmation screen shows the recipient's public profile identity.
- Rules: any onboarded member can transfer regardless of campus verification; amount ≤ `transfer_max_amount` (default 500); fee = `transfer_fee_percent` (default 2%) of the amount, **paid by the sender on top** (**ASSUMPTION**) and credited to the platform wallet; confirm with the **4-digit PIN only**.
- **Bucket rule (ASSUMPTION, important):** transferred coins **keep their origin bucket**. Coins that came from the sender's purchased bucket arrive as purchased in the recipient's wallet; coins from earned arrive as earned. This stops "buy coins, transfer to a friend, cash out". Setting `transfer_keeps_bucket` (default true). If the founder sets it to false, all transferred-in coins land in earned.
- Members can also transfer from a chat thread using the coin action. The recipient is already known, so only the amount and PIN are entered.
- Optional `transfer_daily_limit` (nullable, off by default).

### 7.6 Withdrawal
- **When `withdraw_enabled` is off, every withdrawal entry point and every related UI, UX, content and text is hidden from members** (wallet action, earned "withdrawable" label, bank-account section, withdrawal notifications, withdrawal history labels). Admin only sees the admin controls.
- When enabled: campus email verification is required only if `campus_verification_enabled` is also on; PIN confirmed; saved bank account (name-resolved via Bachs); amount ≥ `withdraw_min_coins` (default 200); amount ≤ **earned_balance**; `coin_to_naira_rate` set (admin-set, currently undecided: leave the feature unusable until set).
- Flow: debit earned coins into a `withdrawal_hold` entry, create `withdrawals` row (`pending`), call Bachs payout (automatic). On success mark `paid`; on failure/webhook failure **reverse the hold** and mark `failed`. Store NGN in kobo.
- Optional `withdraw_fee_percent` (default 0).

## 8. Moderation

- **Report** (user, post, comment, reply, message): reason list + free text. Appears in the admin queue.
- **Block**: both directions. Hides from the grid, feed, comments, chat and search; blocks Crushes, chat and follow. Removes existing follow edges and declines any pending Crush between the pair.
- Admin actions on reports: dismiss, warn, delete content, suspend, ban, reveal anonymous author (audit-logged).
- Media upload scanning/moderation is a hook point in the upload pipeline (a queued job). Implement the hook and a manual-review flag now, plug a classifier in later.
- Content rules shown at onboarding: 18+ only, no sexual content or solicitation. Reports of these lead to suspension.

## 9. Notifications (web push + in-app)
Events: new chat message, Crush received/accepted/declined, new follower, like, comment/reply, transfer received, withdrawal status, campus verification result. Withdrawal and campus notifications are hidden from members while their feature toggle is off.

All outbound email — verification OTPs, password resets and admin broadcasts — uses **reply-to `barnee.app@gmail.com`**. That address is also the public contact on the Terms and Privacy pages.
- VAPID keys, service worker, PWA manifest, `push_subscriptions` table. Ask for permission after a meaningful action, not on first load. iPhone push works only after "Add to Home Screen".
- Push text must be **discreet** (e.g. "You have a new message"); never include message content or names.
- Mirror every push in an in-app `notifications` table with unread count.

## 10. Admin area (`/admin`, custom Livewire)
Pages: Dashboard, Users (search, suspend/ban, change username), Compose email (subject/body, individual or school-filtered recipients), Campus domains (`.edu.ng` allowlist CRUD), Campus verifications (institution/domain, **Revoke**), Reports, Plans (CRUD), Settings, Avatars (upload, gender, active), Withdrawals (toggle, list, retry), Ledger/Transactions, Crush types (CRUD), Crushes (history), Audit log.

**Crush prices live in `crush_types`, not settings.** Each type stores what the sender pays, what the recipient earns, the platform difference, and the decline copy.

**Settings (typed, cached, admin-editable). Values marked placeholder are not decided by the founder.**

| Key | Default |
|---|---|
| `message_cost_coins` | 3 |
| `campus_verification_enabled` | false |
| `crush_per_hour` | 30 (placeholder) |
| `crush_cooldown_days` | 30 (placeholder) |
| `transfer_fee_percent` | 2 |
| `transfer_max_amount` | 500 |
| `transfer_daily_limit` | null |
| `transfer_keeps_bucket` | true |
| `withdraw_enabled` | false |
| `withdraw_min_coins` | 200 |
| `withdraw_fee_percent` | 0 |
| `coin_to_naira_rate` | null (not set) |
| `max_photos` / `max_videos` | 6 / 2 |
| `max_photo_mb` / `max_video_mb` | placeholders |
| `grid_page_size` | 18 |
| `app_name` | Barnee |

## 11. Payments (Bachs.io)
- Bachs docs are provided by the founder in `docs/bachs/`. Read them before building. Do not guess endpoints.
- `PaymentGateway` interface with a `BachsGateway` implementation: create checkout for a plan, verify payment, handle webhook, resolve bank account, send payout, payout webhook.
- `payments` table: unique `reference`, `user_id`, `plan_id`, `amount_kobo`, `coins`, `status`, `gateway_payload`.
- Webhook route excluded from CSRF, **signature verified**, **idempotent**. Credit coins only here (or via server-side verify).
- Fake gateway for tests and local dev.

## 12. Data model (main tables)
`users` (incl. `terms_accepted_at`, `privacy_accepted_at`, `consent_version`, `campus_email_domain`, `campus_institution`, `campus_email_hash`, `campus_verified_at`), `profiles` (is_incognito, gender, interested_in, dob, bio, school_id, department, level, work, lat, lng, city, state, details json), `schools`, `campus_email_domains` (domain, institution_name, is_active), `media` (owner, type, is_profile_picture, disk path, status), `avatars`, `wallets`, `wallet_entries`, `plans`, `payments`, `crush_types`, `crushes`, `conversations`, `messages`, `follows`, `posts` (incl. `quoted_post_id`, `is_anonymous`, `anon_name`), `post_media`, `comments` (`parent_id`, `reply_to_comment_id`, anonymity fields), `likes` (polymorphic), `reports`, `blocks`, `bank_accounts`, `withdrawals`, `settings`, `notifications`, `push_subscriptions`, `otps`, `audit_logs`. The full campus email is not stored. `profile_unlocks` remains read-only for historical audit.

## 13. Main screens
Landing/Login/Register/OTP, Terms, Privacy, Consent, Onboarding steps, Campus email sheet (once per login when enabled), Grid (home), Profile (own/other), Crush sheet, Crushes inbox (Received/Sent, decline sheet), Chat list + thread, Feed (For you / Following), Post detail with comments, Compose (with Anonymous toggle), Wallet (balances, plans, history, transfer, withdraw only when enabled), Notifications, Settings (Incognito switch, PIN, campus email when enabled, blocked users, bank account only when withdrawals are enabled), Admin area.

The mobile dock has five items: **Home, Feed, Crushes, Chats, Me**. Crushes sits in the middle and carries a pending badge.

## 14. Non-goals for v1
Selling phone numbers, swiping, group chats, voice/video calls, chat media, recurring billing, hashtags/trending, locked profiles, refunds for declined Crushes.

## 15. Build phases (do one at a time; finish with tests, then stop)

0. **Foundation.** Livewire + Tailwind + Alpine, layouts, auth scaffold, PWA shell, R2 disk, Pusher config, role guard, base test setup.
1. **Settings + admin shell.** Typed settings service, admin layout and Settings/Plans/Avatars pages, audit log.
2. **Wallet ledger.** `WalletService`, buckets, spend order, platform wallet, idempotency, heavy tests. Nothing paid is built before this passes.
3. **Payments.** Plans page, Bachs checkout, webhook, crediting, `has_subscribed_at`, one-time Starter rule, fake gateway.
4. **Onboarding + profiles + media.** Registration/OTP, onboarding, avatars, uploads, `MediaVisibility`, profile page, report/block basics.
5. **Grid, Crush, chat.** Grid with filters and infinite scroll, Crush types and sending, accept/decline inbox, chat with per-message charge, Pusher + polling.
6. **Security + money out.** PIN, campus email verification with an admin toggle and domain allowlist, transfers, withdrawals hidden until the admin flag is on.
7. **Social.** Posts, quote-reposts, comments/replies, likes, follow, feed tabs, anonymity, profile Posts tab with sub-tabs.
8. **Moderation.** Report queue, admin actions, anonymous-author reveal with audit.
9. **Push + hardening.** Web push events, rate limits, security pass, performance (N+1, indexes), accessibility.

## 16. Open items for the founder
- Real values for Crush type prices and recipient shares, `coin_to_naira_rate`, media size caps, `crush_per_hour` and `crush_cooldown_days`.
- Final Terms and Privacy Policy copy and legal review before launch. The current pages are working placeholders.
- Real Mailtrap Sending credentials, a verified sending domain (SPF/DKIM/DMARC), and the complete campus `.edu.ng` domain list. The admin can add domains from Campus domains.
- Plan names. Note: price per coin currently **rises** with bigger bundles (about 0.83, 1.36, 1.25, 1.37, 1.37, 1.46 NGN per coin); confirm this is intended.
- Whether plans should auto-renew (needs Bachs recurring support).
- Legal check before enabling withdrawals (wallet/KYC rules) and a stricter 18+ check (e.g. selfie) before launch.
- Brand housekeeping: register `barnee.app`, redirect `barney.app`, claim the `barnee` handle on Instagram, X, TikTok and the app stores, and run a CAC name search.
