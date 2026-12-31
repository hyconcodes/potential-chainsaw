---
name: campus-dating-ui
description: UI and design system for Barnee (BAR-nee), the campus dating + anonymous social app (Laravel monolith, Livewire, Tailwind, mobile-first PWA). Use this skill whenever creating or editing ANY user-facing screen or component in this project - Blade views, Livewire components, Tailwind styles, the profile grid and Crush button, Crush and subscribe sheets, chat, feed, posts and comments, anonymous "U" avatars, wallet and coin screens, onboarding, forms, toasts, empty and loading states, or the PWA shell. Also use it to review UI for consistency. It provides design tokens, component specs, screen layouts, and the rules for public profiles, Incognito and consent correctly. Use it even when the request is just "build the page" or "style this".
---

# Barnee UI

Design system for a soft, rounded, photo-forward mobile app. Adapted from a study of current concept-app UI (pastel washes, pill shapes, one confident accent, depth from shadows instead of borders) and fitted to this product: a **2-column profile grid**, **public profiles with Incognito**, **Crushes and coins**, and an **anonymous social feed**.

> Product update: there are no private profiles, locked media or paid unlocks. Every profile is public to signed-in members; Incognito hides a member from Discover only. Replace old unlock/private/lock guidance in the reference files with the Crush flow in `PRODUCT_SPEC.md`.

Stack facts: Laravel monolith, **Livewire + Tailwind + Alpine**, no SPA, mobile-first installable PWA. Check `package.json` for the Tailwind major version before writing config (v4 uses `@theme` in CSS; v3 uses `tailwind.config.js`). Product rules live in `PRODUCT_SPEC.md`; this skill only covers how it looks and behaves in the UI.

## Workflow

1. Read the relevant spec section, then the matching reference below.
2. Reuse an existing Blade component before writing markup. If none fits, create one in `resources/views/components/` and add it to the catalog in `references/components.md`.
3. Use tokens only (`bg-canvas`, `rounded-card`, `shadow-soft`...). No raw hex colours, no arbitrary radii, no ad-hoc shadows in views.
4. Build mobile first at 390px. Check 360, 390, and 430 widths. On wider screens keep the phone-width column centred (see Layout).
5. Handle every state: loading (skeleton), empty, error, offline, not-enough-coins, not-subscribed, Crush pending, declined/cooldown.
6. Run the checklist at the bottom before finishing.

References (read only what you need):
- `references/tokens-tailwind.md` - exact tokens, Tailwind v4 theme, v3 mapping, type scale, motion.
- `references/components.md` - component catalog with Blade/Tailwind recipes (avatar, profile card, sheets, toast, dock, post, chat, coin pill...).
- `references/screens.md` - layout and anatomy for every screen, plus state patterns and PWA notes.
- `assets/app-ui.css` - drop-in starter for `resources/css/app.css` (Tailwind v4): tokens plus `.btn`, `.chip`, `.card`, etc.

## Design DNA

**A quiet neutral canvas, one confident accent, very rounded shapes, faces as the hero, soft depth, one obvious action per screen.**

- **Canvas:** white or `surface` (#F7F7F8). Never dark by default. One accent colour (`accent`, near-black by default; the brand hue is undecided, so change it only in tokens). Other colours appear only as tints: lavender for info chips, amber for coins, red/green for state.
- **Shapes:** pills (`rounded-pill`) for buttons, chips, inputs, dock. Cards 24px (`rounded-card`), grid tiles 20px (`rounded-tile`), thumbnails 16px. No sharp corners anywhere; if something must be rectangular, give it at least 12px.
- **Depth, not borders:** separate surfaces with `shadow-soft` and white rings. Hairline borders only on form inputs and dividers inside a card.
- **Type:** Plus Jakarta Sans (fallbacks in tokens). Headlines 28-32px / 700 / tight tracking. Body 15px, gray `muted`. At most two weights in a region. Never text below 11px.
- **Imagery:** photos and avatars sit in masks (stadium, circle, rounded square) with a white ring and soft shadow. Placeholders are gradient + initial, never a gray box.
- **One primary action:** full-width pill, 54px tall, one per screen. Secondary actions are text links or `btn-secondary`.
- **Navigation:** floating pill dock, not an edge-to-edge tab bar. Five items: **Home, Feed, Crushes, Chats, Me**, with Crushes in the middle and a pending badge. Active tab = filled pill with icon + label.
- **Rhythm:** 8pt grid, 16-20px side padding on dense screens (grid, feed) and 24px on onboarding/forms, 24-32px section gaps.
- **Decoration:** sparse. A sparkle, a sticker, or one soft wash per hero. Emoji only for Crush types and reaction bubbles - never as functional icons. Use inline SVG line icons (stroke 1.75) for everything else.

## Project rules (these override generic style advice)

1. **Never print a user image directly.** Every avatar, photo, or video of another user goes through `<x-user-avatar>` / `<x-user-media>`, which take the resolved result of `MediaVisibility::forViewer(...)`. Views must not decide visibility themselves and must never contain a media original URL.
2. **Every profile is public.** Incognito hides a member from Discover only; it does not lock media or the profile page. There is no lock chip and no Unlock sheet.
3. **Anonymous items** use `<x-anon-avatar>` (app logo mark with the letter **U**) and the stored random name. They are not links, have no hover/profile affordance, and show no follow button. Render authors only via the shared author component so anonymity cannot leak.
4. **Paid actions state their cost before charging.** The composer shows the message price from settings. The Crush sheet shows the type price, the recipient share, the balance and the non-refundable decline rule. After a charge, show a quiet success toast.
5. **Paywall behaviour is fixed:** not subscribed -> Subscribe sheet; subscribed but low balance -> toast "Not enough coins" with a **Top up** action. Never dead-end the user.
6. **Coins vs money:** coins are integers with the coin icon; naira comes from kobo and renders as `₦2,745`. Never mix the two in one number. Wallet shows **Purchased** and **Earned** separately; only Earned is withdrawable.
7. **Withdraw** is always visible. When the admin flag is off it renders disabled with a "Coming soon" pill (not hidden, not an error).
8. **Discreet by default.** Neutral logo and app name, no explicit imagery in the shell, no names or message text in push or toast copy shown outside the app.
9. **Timestamps** use one component (`<x-time-ago>`): `now`, `5m`, `3h`, `2d`, `Nov 26`, `Nov 26, 2025`, updated client-side.
10. **No settings-driven value is hardcoded in markup** (prices, costs, limits, plan names). Pass them in from Livewire.

## Layout

- Base design width 390px. Page = status safe area + header + scroll content + floating dock.
- Use `min-h-dvh`, never `100vh`. Add `pt-safe` / `pb-safe` (see `app-ui.css`) and `<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">`.
- Content scrolls under the dock; add bottom padding equal to dock height + 24px and a white gradient scrim above the dock.
- **ASSUMPTION:** on screens >= 768px keep feed/chat/profile in a centred column (`max-w-[480px]`) on a soft tinted backdrop. The discovery grid is always **2 columns** at the app width, loading more on scroll.

## Brand

The app is **Barnee** (BAR-nee), Nigerian slang for "my babe". Write it exactly as `Barnee` in all UI copy, never Barney/Barni/Barnie. Read the name from `config('app.name')`; never hardcode it in Blade. The welcome screen shows the name once with a small "(BAR-nee)" pronunciation line. Taglines should work for any user ("Find your Barnee"); avoid possessive "my Barnee" copy. Keep the logo mark simple and neutral (it also supplies the "U" anonymous avatar), with no explicit imagery in the shell or install icon.

## Voice

Short, warm, benefit-led. Headlines 2-5 words, body one or two sentences. CTA verbs: Continue, Send Crush, Top up, Send, Post. Use realistic local content in seeds and mockups: names like Tobi, Amaka, Chidi, Zainab; places like Yaba, Akoka, Ile-Ife, Nsukka; prices in ₦. No lorem ipsum.

## Accessibility (non-negotiable)

- Tap targets at least 44x44px. Where the visual is smaller (the Crush button is 36px tall), extend the hit area with padding or a pseudo-element.
- Body text contrast at least 4.5:1; never gray text on a saturated gradient.
- State is never colour alone: liked = filled icon, selected = ring + check, pending = text banner, unread = dot + count.
- Modals/sheets trap focus, close on Escape and backdrop tap, and return focus. Toasts use `aria-live="polite"`.
- Inputs have visible labels or `aria-label`; OTP/PIN use `inputmode="numeric"` and `autocomplete="one-time-code"` where relevant.
- Wrap decorative motion in `motion-safe:`; keep essential feedback working with reduced motion.

## Anti-patterns

- Sharp rectangles, 1px gray borders on every element, Material-style shadow stacks.
- More than one accent competing for the CTA, gradient buttons, neon glows, glassmorphism everywhere.
- Edge-to-edge five-icon tab bars with no active emphasis.
- Full-screen blocking spinners (use skeletons and `wire:loading` on the control).
- Showing coordinates, exact distance, or raw usernames of anonymous authors anywhere.
- Hiding the Withdraw feature or the price of an action.
- Dark mode by inverting colours. v1 is light only; tokens are structured so a deliberate dark set can be added later.

## Pre-delivery checklist

- [ ] Only tokens and existing components used; no raw hex or arbitrary radii.
- [ ] One primary action per screen, 54px pill, unmistakable.
- [ ] All corners rounded; cards 24px, tiles 20px, controls pill.
- [ ] Every user image goes through the visibility components; profiles and media are public to signed-in members; Incognito only affects Discover.
- [ ] Anonymous items use the U avatar, are not clickable, and expose no author data.
- [ ] Paid actions show cost; not-subscribed and not-enough-coins paths both exist.
- [ ] Loading skeleton, empty state, error state, and offline state are present.
- [ ] Works at 360/390/430 widths and with the dock and safe areas.
- [ ] Tap targets, contrast, focus handling, and reduced motion verified.
- [ ] No setting values hardcoded in markup.
