> Product update: there are no private profiles, locked media or Unlock sheets. Every profile is public to signed-in members; Incognito hides a member from Discover only. Use the Crush flow in `PRODUCT_SPEC.md`; where this reference mentions unlock/private/lock, treat it as historical.

# Screen patterns

Design frame: 390x844. Vertical budgets are targets, not pixels to hard-code. Components named here are in `components.md`.

## Contents

1. Auth and OTP
2. Onboarding flow
3. Discover (grid home)
4. Profile page
5. Chats list and thread
6. Feed, post detail, composer
7. Wallet
8. Notifications and settings
9. Admin area (lighter styling)
10. States: loading, empty, error, offline
11. PWA shell and install prompt

---

## 1. Auth and OTP

- Welcome/login: soft `.wash` hero (about 40% height) with the app mark, a 2-line headline ("Meet people beyond your campus"), email + password fields, one primary pill `Continue`, text link "New here? Create account". No social-login row.
- Register: email, username (live availability check, helper text says it cannot be changed later), password, date of birth (native date input), gender as two selectable cards (Male / Female). Inline errors.
- OTP screen: back circle, title "Check your email", sentence with the email masked (`to***@gmail.com`), 6-box OTP, resend with countdown, one primary CTA.

## 2. Onboarding flow

Segmented story-style progress bar at the top (one bar per step, active = `accent`, rest = `chip`). Back circle left, `Skip` only where a step is optional. One question per screen; primary CTA pinned 24px above the safe area.

Steps in order:
1. **Public or Private** - two big selectable cards, stacked.
   - Public: "Show my real photos. Anyone can say Hi for free."
   - Private: "Show an avatar. People unlock your photos with coins, and you earn from it."
   Selected = ring + check. A small note: "You can change this later."
2. **Avatar** (private only) - 3-column grid of circular admin avatars filtered by gender, selected = ring + check, large preview on top. **Profile picture** (public only) - big stadium upload target with camera icon.
3. **Photos and videos** - 3x3 slot grid (6 photos + 2 videos, matching settings). Each slot `rounded-tile`, dashed `line` border when empty with a plus. Upload progress ring per slot. Private users see the note "Hidden until someone unlocks you."
4. **About you** - bio (counter), school (searchable select), department, level.
5. **Details** - relationship goal (single-select chips), height, religion (optional), smoking/drinking (chips), interests and personality (multi-select chips with a cap), languages.
6. **Who do you want to see** - Male / Female selectable cards ("Interested in").
7. **Location** - explainer card ("We use your location to show how far people are. Others only see rounded kilometres."), `Allow location` primary, `Enter city instead` text link.
Final: success screen with a sparkle, `Start exploring`.

Hero decoration per step: one soft wash and at most one sticker/sparkle. Keep copy to a headline of 2-5 words and one sentence.

## 3. Discover (grid home)

Order top to bottom:
1. Header: app mark left, coin pill + bell right.
2. Greeting line optional ("Hey, Tobi") and a filter row: horizontal chips `School`, `Age`, `Distance` (each opens a sheet), plus a trailing filter icon button. Active filters show filled chips with a count.
3. **Grid**: 3 columns, 8px gap, 16px side padding, cards from `components.md` section 3. About two full rows visible above the dock at 390x844; the rest loads on scroll.
4. Floating dock.

States: first load = 6 skeleton cards; end of list = small "You're all caught up" caption; no results = empty state with `Clear filters`; location denied = dismissible banner "Turn on location to see distance" (grid still works, distance omitted).

Do not add swipe gestures. Pull-to-refresh is allowed.

## 4. Profile page

Used for own profile and for other users who are public or unlocked.

- Top: back circle left, overflow (Report, Block) right for others; Edit for self.
- Avatar/photo: 120px stadium or circle with ring and soft shadow; a small "Public" or "Private" chip near the name (own profile only).
- Name block: `@username` 24/700, meta line gray (`22 · Yaba, Lagos · UNILAG`), distance chip for others.
- Counts row: Posts, Followers, Following (tap targets 44px). For others: `Follow`/`Following` button (primary or secondary pill) and `Say Hi` secondary.
- Tabs (segmented pill control): **About**, **Photos**, **Posts**. Own profile Posts tab shows sub-tabs **Posts | Comments | Replies**, and includes anonymous items with an `Anonymous` chip (visible only to the owner).
- About: bio, then "Personal details" in a `card` with label/value rows or chips (hobbies, relationship goal, height, smoking/drinking, languages), then "Personality and traits" as chips.
- Photos: 2-column masonry of `rounded-thumb` tiles, videos with a play circle.
- **Locked private profile (someone else's):** this page is not reachable; tapping opens the Unlock sheet. If reached by deep link, render a centred locked state: large avatar, `@username`, one line, `Unlock for N coins` primary.
- Block and Report open a sheet: reasons as a radio list, optional text, `Submit` primary. Block confirm explains what happens.

## 5. Chats

**List:** rows with avatar (resolver), `@username`, last-message preview (1 line, muted), short time, unread count badge. Swipe actions optional. Empty state: "No chats yet. Say Hi to someone on Discover" with a button to Discover.

**Thread:** see `components.md` section 8. First message from a card shows the centered Hi pill. If the viewer cannot afford a reply, keep the typed text and open the paywall path.

## 6. Feed

- Header: app mark, tabs as a pill segmented control: **For you | Following**; coin pill and bell on the right.
- Posts in `post-card`s on a `surface` background, 12px gaps, 16px side padding. Infinite scroll with `wire:intersect`.
- Floating compose FAB bottom-right above the dock (Feed tab only).
- **Post detail:** post at top, comment list below, sticky comment composer above the dock with the Anonymous toggle. Reply boxes open inline under the comment.
- Delete controls only for the author (and moderators): "Delete" in the more menu opens a confirm sheet.
- Empty "Following" tab: "Follow people to see their posts here" + button to the For you tab.

## 7. Wallet

- **Balance card** (`card` over a `.wash`): big total coins (40px/700) with the coin icon. Under it two small stat chips: `Purchased 300` and `Earned 80 · withdrawable`. Never show a combined naira figure unless the rate setting exists.
- Action row (3 equal pill buttons, 44px+): `Top up`, `Transfer`, `Withdraw`. Withdraw shows a `Coming soon` pill and is disabled while the admin flag is off.
- **Plans:** vertical list of selectable cards; coins in 24/700 with coin icon, ₦ price right-aligned, "One-time" chip on the first plan, and a primary `Buy` pill on the selected one. Data from the plans table.
- **Transfer flow:** username field with lookup (shows the recipient the way you are allowed to see them), amount stepper with "Fee: N coins" computed from settings, `Continue` -> PIN keypad -> email OTP -> success. The sender must be school-verified; if not, show a card "Verify your school email to transfer" with a button.
- **History:** grouped by day, rows with icon, title (Unlock, Message, Top up, Transfer in/out, Withdrawal), time, signed amount (`+` in `success`, `-` in ink; also prefix text, not colour alone), status chip for withdrawals.

## 8. Notifications and settings

- Notifications: list with icon, one-line text, short time, unread dot. Wording stays generic ("New message", "Someone unlocked your profile").
- Settings groups in `card`s: Account (email, username read-only), Privacy (Public/Private switch with confirm), Security (PIN, change password), School verification (status chip: Not verified / Verified / Revoked, with email shown to the user), Notifications (enable push), Blocked users, Bank account, About/Help, Log out.

## 9. Admin area

Utility-first but still on tokens: `surface` background, white cards, `rounded-card` panels, pill buttons, tables inside `card` with sticky headers and 44px rows, status chips with icon + text. Desktop-friendly layout with a left rail; works at tablet width. Destructive actions (ban, revoke, reveal author) always confirm in a sheet and say they are logged.

## 10. States

- **Loading:** skeletons shaped like the content; buttons show `wire:loading` disabled state with a 16px spinner icon. No full-page spinners.
- **Empty:** centered 120px soft illustration (simple SVG on a wash), headline, one sentence, one action.
- **Error:** inline for forms; for failed loads a card "Couldn't load. Try again" with a retry button. Payment failures name the reason and offer `Try again`.
- **Offline:** slim banner under the header ("You're offline"), cached shell still opens, actions that need the network are disabled with a tooltip-free label.
- **Not subscribed / not enough coins / locked:** sheets and toasts from SKILL.md rules 2 and 5.

## 11. PWA shell

- `manifest.webmanifest`: `display: standalone`, `theme_color` = canvas, neutral app name and icon, maskable icon.
- Layout head: viewport with `viewport-fit=cover`, `theme-color` meta, `apple-mobile-web-app-capable`, apple touch icon.
- Use `pt-safe` on headers and `bottom-dock` on the dock so nothing hides under the notch or home indicator.
- Install prompt: a dismissible card after the user's first meaningful action (not on first load). On iPhone show the manual "Share -> Add to Home Screen" instructions card, since iOS web push only works for installed web apps.
- Push permission prompt: ask after the user's first Hi or reply, with a friendly pre-prompt sheet ("Get notified when someone replies") before the browser prompt.
- Service worker: cache the shell and static assets; never cache API/Livewire responses or private media.
