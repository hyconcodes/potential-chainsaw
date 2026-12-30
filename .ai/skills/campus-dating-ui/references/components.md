> Product update: there are no private profiles, locked media or Unlock sheets. Every profile is public to signed-in members; Incognito hides a member from Discover only. Use the Crush flow in `PRODUCT_SPEC.md`; where this reference mentions unlock/private/lock, treat it as historical.

# Component catalog

Blade components live in `resources/views/components/`. Snippets below are **reference recipes**: adapt names to the real classes (`MediaVisibility`, DTOs, Livewire components) and keep the class lists on tokens. Add any new component here when you create it.

## Contents
1. Primitives: button, icon-button, chip, coin-pill, badge-dot
2. Identity: user-avatar, anon-avatar, user-media, author
3. Profile grid card + Hi button
4. Sheet (bottom sheet) and Unlock / Subscribe sheets
5. Toast
6. Dock and header
7. Social: post-card, comment, composer
8. Chat: bubble, composer
9. Inputs: otp / pin, text field, toggle
10. Skeletons and time-ago

---

## 1. Primitives

```blade
{{-- x-ui.button : variants primary|secondary|ghost|danger --}}
@props(['variant' => 'primary', 'type' => 'button'])
<button type="{{ $type }}" {{ $attributes->class([
  'btn' => $variant === 'primary',
  'btn btn-secondary' => $variant === 'secondary',
  'inline-flex h-8 items-center rounded-pill px-3.5 text-[13px] font-medium text-muted' => $variant === 'ghost',
  'btn bg-danger' => $variant === 'danger',
]) }} wire:loading.attr="disabled" wire:loading.class="opacity-60">
  {{ $slot }}
</button>
```

- Icon button: `.icon-btn` (42px circle, `bg-chip`), icon 20px stroke 1.75, `aria-label` required. Add `relative` + a `<span class="absolute right-1 top-1 size-2.5 rounded-full bg-danger ring-2 ring-white">` for a dot badge.
- Chip: `.chip`; selected adds `chip-on`. Use `aria-pressed` on toggles.
- **Coin pill** (`x-coin-pill :amount`): `inline-flex h-8 items-center gap-1.5 rounded-pill bg-coin-soft px-3 text-[13px] font-semibold text-coin-ink` + inline SVG coin (circle fill `coin`) + integer with thousands separators. Tapping the header coin pill opens the Wallet.

## 2. Identity (core rule: views never decide visibility)

`<x-user-avatar :user="$user" size="56" />` receives the user and internally calls the visibility resolver for the current viewer, returning one of:

| State | Render |
|---|---|
| public, or private+unlocked, or self | real photo |
| private, locked | chosen 3D avatar + lock chip |
| no image | gradient placeholder + initial |

```blade
@props(['user', 'size' => 56, 'shape' => 'circle']) {{-- circle | tile | stadium --}}
@php($m = app(\App\Support\MediaVisibility::class)->avatarFor(auth()->user(), $user))
<div class="relative shrink-0" style="width:{{ $size }}px;height:{{ $size * ($shape === 'stadium' ? 1.3 : 1) }}px">
  <div @class(['size-full overflow-hidden ring-2 ring-white shadow-soft',
        'rounded-full' => $shape === 'circle', 'rounded-tile' => $shape === 'tile', 'rounded-pill' => $shape === 'stadium'])>
    @if($m->url)
      <img src="{{ $m->url }}" alt="" class="size-full object-cover" loading="lazy" decoding="async">
    @else
      <div class="grid size-full place-items-center text-white font-bold {{ $m->gradientClass }}">{{ $m->initial }}</div>
    @endif
  </div>
  @if($m->locked)
    <span class="absolute -bottom-1 -left-1 grid size-6 place-items-center rounded-full bg-white shadow-soft" title="Private">
      {{-- lock icon, 12px --}}<span class="sr-only">Private profile, locked</span>
    </span>
  @endif
</div>
```

Rules: `alt=""` is correct because the username is always rendered next to it. `$m->url` is a signed/authorised URL or a public avatar URL; never a raw storage path.

- **Anon avatar** (`x-anon-avatar :size`): circle in `bg-ink` (or app brand gradient) with the app logo mark and a bold white **U**. No ring colours that suggest a profile; not a link.
- **Author line** (`x-author :item`): the only place that renders "who wrote this". For `is_anonymous` it returns the anon avatar + `anon_name` as plain text (no `<a>`); otherwise avatar + `@username` linking to the profile (or opening the Unlock sheet when locked). Posts, comments, replies, quotes, and notifications all use it.
- **User media** (`x-user-media :media`): photo/video tile in `rounded-card` with the same resolver; locked shows a gradient placeholder with a lock icon, never a CSS-blurred real image (the real file must not be sent to the browser at all).

## 3. Profile grid card + Hi button

Target: 3 columns at 390px = about 114px per card (104px at 360). Two rows must fit above the dock.

```blade
@props(['profile'])
<article class="flex flex-col rounded-tile bg-white p-1.5 shadow-soft" wire:key="card-{{ $profile->id }}">
  <button type="button" class="relative block" aria-label="Open @{{ $profile->username }}"
          wire:click="open({{ $profile->id }})">
    <x-user-avatar :user="$profile->user" size="104" shape="tile" class="w-full" />
  </button>

  <p class="mt-1.5 truncate px-0.5 text-[12px] font-semibold leading-tight text-ink">{{ $profile->username }}</p>

  {{-- badge: tinted box, 3 short lines, nothing wraps --}}
  <div class="mt-1 rounded-thumb bg-brand-soft px-1.5 py-1 text-[11px] font-semibold leading-tight text-brand-soft-ink">
    <p class="truncate">{{ $profile->age }} · {{ $profile->distanceLabel }}</p>  {{-- "22 · 3 km" or "<1 km" --}}
    <p class="truncate">{{ $profile->city }}</p>
    <p class="truncate font-medium">{{ $profile->work }}</p>
  </div>

  <x-hi-button :profile="$profile" class="mt-1.5" />
</article>
```

```blade
{{-- x-hi-button: 36px visual, 44px hit area, emoji is allowed here --}}
<button type="button" wire:click="hi({{ $profile->id }})" wire:loading.attr="disabled"
  {{ $attributes->class('relative flex h-9 w-full items-center justify-center gap-1 rounded-pill bg-accent text-[13px] font-semibold text-accent-ink transition active:scale-[.97] after:absolute after:inset-x-0 after:-inset-y-1') }}>
  <span aria-hidden="true" class="motion-safe:group-hover:animate-pulse">👋</span> Hi
</button>
```

Behaviour: public -> opens chat with a free Hi. Private + locked -> Unlock sheet. Private + unlocked -> free Hi. Already-existing conversation -> the button reads **Chat** and opens the thread.

Grid wrapper: `<div class="grid grid-cols-3 gap-2 px-4 md:grid-cols-4 lg:grid-cols-5">` then cards, then an infinite-scroll sentinel:
`<div wire:intersect="loadMore" class="h-px"></div>` and a row of 3 skeleton cards while `wire:loading`.

Skeleton card: same size, `animate-pulse` blocks in `bg-chip` shaped like the real parts.

## 4. Sheets

`x-sheet` = Alpine + Livewire event, slides up from the bottom, `rounded-t-sheet`, `shadow-lift`, drag-handle bar (40x4 `bg-line` pill), backdrop `bg-ink/40`, `role="dialog" aria-modal="true"`, focus trap (`x-trap.noscroll`), Escape and backdrop close, bottom padding `pb-safe`.

```blade
<div x-data="{ open:false, id:null }" x-on:open-sheet.window="if($event.detail.name==='unlock'){ open=true; id=$event.detail.id }"
     x-show="open" x-cloak class="fixed inset-0 z-50">
  <div class="absolute inset-0 bg-ink/40" x-on:click="open=false"></div>
  <div x-trap.noscroll="open" x-on:keydown.escape.window="open=false" role="dialog" aria-modal="true"
       class="absolute inset-x-0 bottom-0 rounded-t-sheet bg-white p-6 pb-safe shadow-lift motion-safe:transition">
    ...
  </div>
</div>
```

**Unlock sheet** (`x-unlock-sheet`, props `user`, `price`, `balance`, `hasSubscribed`, sheet name `unlock`): render it only when the parent has an unlock target (`@if ($this->unlockUser)`), otherwise its "Unlock this profile" title leaks into every profile response. If `user` is null the sheet body stays empty by design; the parent opens it with `$dispatch('open-sheet', name: 'unlock')`.
1. Handle, then large avatar (88px stadium, locked avatar).
2. Title `Unlock this profile` (h2). One line under it: "See &#64;username's photos, videos and full profile."
3. Coin pill with the price, then "Your balance: 120 coins" in `small muted`.
4. Primary CTA `Unlock for 50 coins`. Secondary text link `Not now`.
5. Variants: **not subscribed** -> link `Top up coins` (opens plans); **low balance** -> link `Top up coins` and a toast "Not enough coins"; **success** -> parent clears the target, closes the sheet and toasts "Profile unlocked."

**Subscribe sheet:** title "Get coins to continue", list of active plans as compact rows (coins big, ₦ price, "One-time" chip on the first plan), CTA on the chosen row. Data from the plans table; hide the one-time plan after purchase.

## 5. Toast

Top-center under the safe area, pill, `bg-ink text-white shadow-lift`, icon + one line, optional action link (`Top up`) in `text-brand-soft`. `role="status" aria-live="polite"`, auto-dismiss 4s (6s if it has an action), swipe or tap to dismiss. Triggered by `$this->dispatch('toast', message:..., action:...)`. One toast at a time.

## 6. Dock and header

```blade
<nav class="fixed inset-x-4 bottom-dock z-40 mx-auto flex h-[68px] max-w-[448px] items-center justify-around rounded-pill bg-white px-2 shadow-lift"
     aria-label="Main">
  {{-- 4 tabs: Discover, Feed, Chats, Me. Active = filled pill with icon + label --}}
  <a wire:navigate href="/" @class(['flex h-12 items-center justify-center gap-2 rounded-pill px-4 text-[13px] font-semibold',
      'bg-accent text-accent-ink' => $active, 'w-12 text-muted' => !$active]) aria-current="{{ $active ? 'page' : 'false' }}">
    {{-- icon --}} @if($active)<span>Discover</span>@endif
  </a>
</nav>
```

Chats tab carries a numeric unread badge (dot + count, `bg-danger text-white text-[11px]`). Feed has a floating compose FAB (56px circle, `bg-accent`) above the dock at bottom-right, only on the Feed tab.

Header: left = app mark or back circle, center = screen title (h3) or search, right = coin pill + bell icon button with dot. Height 56px under the safe area. Sticky with a white 90% backdrop only when scrolled.

## 7. Social

**Post card** (`x-post-card`, prop `post`), `bg-white rounded-card shadow-soft p-4`:
- Row: `x-author :item="$post"` (40px avatar, `@name` 600, timestamp `x-time-ago` muted) + more/menu button.
- Body 15px; "See more" after 6 lines.
- Media: `x-post-card` asks `MediaVisibility::canView($viewer, $post->user)` once, then renders `x-post-media :media :can-view` tiles. Tiles are `rounded-card`; one image gets 4:5, three get a 2-up grid with the first spanning both columns, a video gets a play circle, all with a white inner ring (`ring-1 ring-white/60 ring-inset`). A locked private author swaps the whole gallery for the placeholder "Unlock this profile to see their media." and never receives a real URL.
- **Quote-repost:** the quoted post renders inside as a nested tile (`rounded-tile bg-surface p-3`), smaller type, author + one-line body, media thumbnail. A deleted original -> "This post was deleted" in muted italic.
- Action row (44px targets): like (outline -> filled red heart + count), comment (+ count), quote (+ count), share/more at right. Counts use compact formatting (`1.2k`).
- Anonymous posts show an `Anonymous` chip only to the author (`AuthorPresenter::showAnonymousChip`). Anonymous cards never render a profile link, real avatar, or real `@username`.
- Parent contract: `toggleLike(int $postId)`, `deletePost(int $postId)`, `openUnlock(int $userId)` (used when a locked author's avatar/name is tapped).

**Comments** (`x-comment-item`, props `comment`, `expanded`, `replyingToId`, `replyAnonymous`): avatar 28-32px via `x-author`, bubble `bg-surface rounded-thumb px-3 py-2`, actions (Like, Reply) as small text buttons under it. The first two replies render inline and a `View N replies` button calls the parent's `toggleComments` / expands the list. Parent contract: `toggleCommentLike(int $commentId)`, `startReply(int $commentId)`, `cancelReply`, `expandedComments`.

**Replies** (`x-comment-reply`, props `comment`, `replyingToId`, `replyAnonymous`): indented 40px, two stored levels only. A reply to a reply starts with the target's `@username` in `text-brand-soft-ink font-semibold`, read from `$comment->replyTo`. The inline box is `x-reply-form :target-id` and writes the parent's `replyBody` / `replyAnonymous`, then calls `addReply`.

**Profile activity cards** (`x-profile-comment`, prop `comment`): used on Profile > Posts > Comments/Replies for the owner's own activity. Shows a `Comment`/`Reply` chip, an `Anonymous` chip plus the item's `anon_name` (because only the owner can see these), the body and `x-time-ago`.

**Composer** (full page `pages::posts.compose`): textarea auto-grows, media upload (max images/videos from settings), body counter, `Post` primary pill, optional quoted post tile. **Anonymous toggle** (`x-anonymous-toggle :on="$anonymous" property="anonymous"`): chip-style switch with the U icon, `role="switch" aria-checked`; when on, the avatar beside the textarea swaps to `x-anon-avatar` and a caption reads "Posting anonymously. Only you can see this is yours." The same component appears in `x-comment-item` and `x-reply-form`.

## 8. Chat

- Own bubble: `bg-accent text-accent-ink rounded-[20px] rounded-br-md`. Other: `bg-chip text-ink rounded-[20px] rounded-bl-md`. Max width 78%. Group consecutive messages; show time only on the last of a group.
- Hi system message: centered pill with 👋 "Hi".
- Header: back circle, avatar (resolver) + `@username`, overflow menu (Report, Block). Locked private profile? Chat still works but the avatar is the 3D avatar with the lock chip.
- Composer: pill input, send circle button (`bg-accent`), and under it `small muted`: "3 coins per message" (from settings). Tapping send with no subscription/coins triggers the paywall paths from SKILL.md rule 5, and keeps the typed text.
- Realtime: Echo updates, with `wire:poll.5s` fallback on the thread. Scroll anchors to the bottom unless the user scrolled up (then show a "New messages" pill).

## 9. Inputs

- Text field: 52px tall, `rounded-pill` for single-line, `rounded-card` for textareas, `bg-surface` with a `line` border on focus ring in `accent`. Label above (13px 600), helper/error below (13px, error in `danger` with an icon).
- **OTP:** 6 boxes (48x56, `rounded-thumb`), `inputmode="numeric"`, `autocomplete="one-time-code"`, auto-advance, paste fills all, resend link with countdown.
- **PIN:** 4 masked dots + custom numeric keypad (3x4, 64px keys, circles). Shake animation on wrong PIN (motion-safe), lockout message after repeated failures.
- Toggle switch: 52x32 pill, knob 26px, `role="switch"`.
- Selectable card (Public / Private choice, plan choice): `rounded-card`, `ring-2 ring-accent` + check icon when selected, `role="radio"` inside a `role="radiogroup"`.

## 10. Skeletons and time-ago

- Skeleton = same geometry as the real component in `bg-chip animate-pulse` (grid card, post card, chat row). Show on first load and on `wire:loading` for lists.
- Infinite scroll: `wire:intersect="loadMore"` on a zero-height sentinel, and a skeleton block while `wire:loading`. `FeedService::page()` returns every row up to the requested batch (`pageSize * batch`), so `loadMore()` only increments the batch and earlier cards stay put — never fetch one page and replace the list.
- `x-time-ago :at="$post->created_at"`: renders `<time datetime=...>` with the short format and refreshes every 60s via Alpine; the server-rendered value is the fallback.
