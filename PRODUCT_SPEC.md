# PRODUCT SPEC: Barnee

Items marked **ASSUMPTION** were chosen by the planner, not stated by the founder. Implement them, but keep them easy to change (admin setting or isolated code).

---

## 1. What we are building

A mobile-first, installable (PWA) web app: **one Laravel monolith** (Livewire + Tailwind). Three systems share one account and one wallet:

1. **Dating grid** for students from different universities.
2. **Social feed** (Facebook/X style) where posts, comments and replies can be anonymous.
3. **Coin economy.** Coins pay for unlocking private profiles and for chat messages. Coins earned from unlocks can be withdrawn to a bank (behind an admin switch).

Core idea: each user is **Public** (real photos shown) or **Private** (an avatar is shown, real identity hidden) so students can use the app without relatives recognising them. We do **not** sell phone numbers.

### Brand
- Name: **Barnee**, pronounced BAR-nee (Nigerian slang for "my babe"). Always spelled `Barnee` in UI copy; never Barney, Barni or Barnie.
- Domain: `barnee.app`. Also own `barney.app` and redirect it, because people will hear "Barney" and type it.
- Never hardcode the name: use `config('app.name')` fed by the `app_name` setting. The PWA manifest (`name`, `short_name`, icons) is generated from config so the installed name can be changed later (for example to something more discreet) without a code change.
- The welcome screen shows "Barnee" with a small "(BAR-nee)" pronunciation line once.
- Copy works for any user ("Find your Barnee"); avoid possessive "my Barnee" phrasing.

## 2. Glossary

- **Public / Private profile:** identity mode chosen at onboarding.
- **Unlock:** a viewer pays coins once to see a private user's real profile and media. It is permanent and per viewer-owner pair.
- **Subscribed:** the user has bought at least one coin plan. (`users.has_subscribed_at` set on first successful plan purchase.)
- **Purchased coins / Earned coins:** two wallet buckets. Only earned coins are withdrawable.
- **Platform wallet:** system wallet that receives admin fees.
- **School-verified:** the user verified a school email by OTP.

## 3. Accounts, auth, onboarding

**Register:** email, unique username, password, date of birth (must be 18+), gender (male | female). Then email OTP verification.
- Username is unique and immutable for the user (admin can change). Transfers use it.
- OTP: 6 digits, hashed, 10-minute expiry, 5 attempts, resend throttled.
- Use a first-party Laravel auth scaffold compatible with Livewire; do not hand-roll hashing or sessions.

**Onboarding (after registration, must be completed before the user appears in the grid):**
1. Choose **Public** or **Private**.
2. If Private: choose an **avatar** from the admin-uploaded set matching their gender. If Public: use the uploaded profile picture.
3. Upload up to **6 photos and 2 videos** (size caps in settings). Public users' media is visible to everyone. Private users' media is hidden until unlocked. One photo is marked as the profile picture.
4. Bio, school (from admin-managed `schools`), department, level.
5. Personal details: relationship goal, height, religion (optional), smoking, drinking, interests (tags), personality traits (tags), languages.
6. Gender preference: **interested in** male | female.
7. Location: browser GPS permission. Store lat/lng privately; also store city/state text for the badge. **ASSUMPTION:** if GPS is denied, user picks city/state manually and shows no distance.

**Switching mode later:** **ASSUMPTION:** allowed; existing unlocks keep working; no refunds.

**Security PIN:** 4-digit PIN created the first time the user does a money action (transfer or withdrawal). Hashed. Lockout after 5 wrong attempts for 15 minutes.

**School verification (optional):** user enters a school email, an OTP is sent to it, and on success `school_verified_at` is set and the email is stored.
- Unverified users have full access to everything **except transfer and withdraw**.
- Admin can see the school email each user verified with and press **Revoke**, which clears verification and re-blocks transfer/withdraw.

## 4. Profiles and the visibility rule

Every place that shows a user (grid, feed, comments, chat, profile, search) resolves identity through `MediaVisibility::forViewer($viewer, $owner)`:

| Owner | Viewer | Shown |
|---|---|---|
| Public | anyone | real profile picture, full profile and media |
| Private | self | real media |
| Private | has unlocked owner | real profile picture, full profile and media |
| Private | everyone else | chosen avatar, username, badge only |

- **ASSUMPTION:** a private profile **page** (bio, details, media) is entirely gated behind unlock. The card and feed show only avatar, username and badge until then. Clicking a locked private user anywhere opens the **Unlock modal** instead of navigating.
- Profile page content when allowed: avatar/photo, username, badge, bio, personal details (section 3 fields), personality and traits, follow counts, posts tab, **Report** and **Block** buttons.
- Private originals are stored on a private R2 disk and served only through authorised/signed routes.

## 5. Discovery grid

- Mobile layout: **3 columns x 2 rows visible**, infinite scroll loads more (`wire:intersect`). Page size 18 (multiple of 3).
- No swiping.
- Each card: avatar (private) or profile picture (public), **username**, a **badge** with location (city/state), age, distance in km, and what they do (work); and a small waving **Hi 👋** button.
- Default filter: gender = the viewer's "interested in". Extra filters: **school, age range, distance**.
- Order: nearest first, tie-break by last active.
- Exclude: self, blocked in either direction, suspended/banned, incomplete onboarding.
- Distance: Haversine on server, displayed rounded to nearest km (`<1 km` minimum). **Never send coordinates to the client.**

## 5.1 Hi and chat

- **Hi from a card is free.** It creates (or opens) a conversation and posts a Hi message that costs nothing.
- **Public profile:** Hi always goes through.
- **Private profile:** the viewer must have **unlocked** first (see section 7.4). If already unlocked, Hi is free.
- **Replying/sending text costs `message_cost_coins` (default 3) on both sides**, charged to the sender of each text. The receiver earns nothing.
  - Sender not subscribed: show "Subscribe" modal.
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
- **Clicking an author:** public goes to profile; private not unlocked opens the Unlock modal; private unlocked goes to the profile and shows real photos to that viewer only.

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

### 7.3 Gating messages
- Not subscribed: any paid action opens a **Subscribe** prompt.
- Subscribed but low balance: toast "Not enough coins" with a top-up link.

### 7.4 Unlock a private profile
1. Viewer clicks the private user's profile, Hi, or avatar.
2. Already unlocked: proceed.
3. Else if not subscribed: Subscribe modal. Else if balance < `unlock_price_coins`: low-balance toast.
4. Else charge `unlock_price_coins` in one transaction: `unlock_admin_fee_percent` goes to the **platform wallet**; the remainder goes to the owner's **earned** bucket. Create `profile_unlocks(viewer_id, owner_id, price, admin_fee, owner_share)`. Notify the owner (push, discreet text).
- Unlock is permanent for that viewer-owner pair and reveals real photos everywhere for that viewer.
- Price is global for v1. **ASSUMPTION:** admin fee is a percentage setting.

### 7.5 Transfer by username
- Sender enters recipient username and amount. Confirmation screen shows the recipient exactly as the sender is allowed to see them (avatar only for locked private users).
- Rules: sender must be **school-verified**; amount ≤ `transfer_max_amount` (default 500); fee = `transfer_fee_percent` (default 2%) of the amount, **paid by the sender on top** (**ASSUMPTION**) and credited to the platform wallet; confirm with **4-digit PIN + email OTP**.
- **Bucket rule (ASSUMPTION, important):** transferred coins **keep their origin bucket**. Coins that came from the sender's purchased bucket arrive as purchased in the recipient's wallet; coins from earned arrive as earned. This stops "buy coins, transfer to a friend, cash out". Setting `transfer_keeps_bucket` (default true). If the founder sets it to false, all transferred-in coins land in earned.
- Optional `transfer_daily_limit` (nullable, off by default).

### 7.6 Withdrawal
- Everything is built, but the **Withdraw button shows "Coming soon"** until admin turns `withdraw_enabled` on. Admin can switch it off again anytime.
- Preconditions: enabled, school-verified, PIN confirmed, saved bank account (name-resolved via Bachs), amount ≥ `withdraw_min_coins` (default 200), amount ≤ **earned_balance**, `coin_to_naira_rate` set (admin-set, currently undecided: leave the feature unusable until set).
- Flow: debit earned coins into a `withdrawal_hold` entry, create `withdrawals` row (`pending`), call Bachs payout (automatic). On success mark `paid`; on failure/webhook failure **reverse the hold** and mark `failed`. Store NGN in kobo.
- Optional `withdraw_fee_percent` (default 0).

## 8. Moderation

- **Report** (user, post, comment, reply, message): reason list + free text. Appears in the admin queue.
- **Block**: both directions. Hides from the grid, feed, comments, chat and search; blocks Hi, chat, follow. Removes existing follow edges.
- Admin actions on reports: dismiss, warn, delete content, suspend, ban, reveal anonymous author (audit-logged).
- Media upload scanning/moderation is a hook point in the upload pipeline (a queued job). Implement the hook and a manual-review flag now, plug a classifier in later.
- Content rules shown at onboarding: 18+ only, no sexual content or solicitation. Reports of these lead to suspension.

## 9. Notifications (web push + in-app)
Events: new chat message/Hi, profile unlocked, new follower, like, comment/reply, transfer received, withdrawal status, school verification result.
- VAPID keys, service worker, PWA manifest, `push_subscriptions` table. Ask for permission after a meaningful action, not on first load. iPhone push works only after "Add to Home Screen".
- Push text must be **discreet** (e.g. "You have a new message"); never include message content or names.
- Mirror every push in an in-app `notifications` table with unread count.

## 10. Admin area (`/admin`, custom Livewire)
Pages: Dashboard, Users (search, suspend/ban, change username), School verifications (view email, **Revoke**), Reports, Plans (CRUD), Settings, Avatars (upload, gender, active), Withdrawals (toggle, list, retry), Ledger/Transactions, Unlocks, Audit log.

**Settings (typed, cached, admin-editable). Values marked placeholder are not decided by the founder.**

| Key | Default |
|---|---|
| `message_cost_coins` | 3 |
| `unlock_price_coins` | 50 (placeholder) |
| `unlock_admin_fee_percent` | 20 (placeholder) |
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
`users`, `profiles` (visibility, gender, interested_in, dob, bio, school_id, department, level, work, lat, lng, city, state, details json), `schools`, `media` (owner, type, is_profile_picture, disk path, status), `avatars`, `wallets`, `wallet_entries`, `plans`, `payments`, `profile_unlocks`, `conversations`, `messages`, `follows`, `posts` (incl. `quoted_post_id`, `is_anonymous`, `anon_name`), `post_media`, `comments` (`parent_id`, `reply_to_comment_id`, anonymity fields), `likes` (polymorphic), `reports`, `blocks`, `bank_accounts`, `withdrawals`, `settings`, `notifications`, `push_subscriptions`, `otps`, `audit_logs`.

## 13. Main screens
Landing/Login/Register/OTP, Onboarding steps, Grid (home), Profile (own/other), Chat list + thread, Feed (For you / Following), Post detail with comments, Compose (with Anonymous toggle), Wallet (balances, plans, history, transfer, withdraw), Notifications, Settings (mode switch, PIN, school verification, blocked users, bank account), Admin area.

## 14. Non-goals for v1
Selling phone numbers, swiping, group chats, voice/video calls, chat media, recurring billing, hashtags/trending, per-profile unlock prices.

## 15. Build phases (do one at a time; finish with tests, then stop)

0. **Foundation.** Livewire + Tailwind + Alpine, layouts, auth scaffold, PWA shell, R2 disk, Pusher config, role guard, base test setup.
1. **Settings + admin shell.** Typed settings service, admin layout and Settings/Plans/Avatars pages, audit log.
2. **Wallet ledger.** `WalletService`, buckets, spend order, platform wallet, idempotency, heavy tests. Nothing paid is built before this passes.
3. **Payments.** Plans page, Bachs checkout, webhook, crediting, `has_subscribed_at`, one-time Starter rule, fake gateway.
4. **Onboarding + profiles + media.** Registration/OTP, onboarding, avatars, uploads, `MediaVisibility`, profile page, report/block basics.
5. **Grid, Hi, unlock, chat.** Grid with filters and infinite scroll, unlock flow, chat with per-message charge, Pusher + polling.
6. **Security + money out.** PIN, school verification and admin revoke, transfers, withdrawals behind the admin flag.
7. **Social.** Posts, quote-reposts, comments/replies, likes, follow, feed tabs, anonymity, profile Posts tab with sub-tabs.
8. **Moderation.** Report queue, admin actions, anonymous-author reveal with audit.
9. **Push + hardening.** Web push events, rate limits, security pass, performance (N+1, indexes), accessibility.

## 16. Open items for the founder
- Real values for `unlock_price_coins`, `unlock_admin_fee_percent`, `coin_to_naira_rate`, media size caps.
- Plan names. Note: price per coin currently **rises** with bigger bundles (about 0.83, 1.36, 1.25, 1.37, 1.37, 1.46 NGN per coin); confirm this is intended.
- Whether plans should auto-renew (needs Bachs recurring support).
- Legal check before enabling withdrawals (wallet/KYC rules) and a stricter 18+ check (e.g. selfie) before launch.
- Brand housekeeping: register `barnee.app`, redirect `barney.app`, claim the `barnee` handle on Instagram, X, TikTok and the app stores, and run a CAC name search.
