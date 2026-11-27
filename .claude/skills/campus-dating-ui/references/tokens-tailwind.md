# Tokens and Tailwind setup

## Contents

1. Token table
2. Tailwind v4 (`@theme`)
3. Tailwind v3 mapping
4. Type scale
5. Spacing and sizes
6. Shadows, washes, placeholders
7. Motion
8. Dark mode (later)

Brand hue is **undecided** (ASSUMPTION: near-black accent with lavender tint, from the "Pastel Mesh" dating recipe). To rebrand, change `accent`, `accent-ink`, `brand-soft`, `brand-soft-ink` only.

## 1. Token table

| Token | Value | Use |
|---|---|---|
| `canvas` | #FFFFFF | page and card background |
| `surface` | #F7F7F8 | behind cards, feed background |
| `chip` | #F0F0F2 | chips, icon buttons, secondary buttons |
| `ink` | #121212 | headlines, primary text |
| `muted` | #5F5F66 | body, captions (6:1 on white) |
| `line` | #E6E6EA | input borders, inner dividers only |
| `accent` | #1C1C1E | primary CTA, active dock tab, own chat bubble |
| `accent-ink` | #FFFFFF | text on accent |
| `brand-soft` | #D9D2FF | info chips, badge fill on cards |
| `brand-soft-ink` | #3B2F8F | text on brand-soft (about 7:1) |
| `coin` | #F5A524 | coin icon fill |
| `coin-soft` | #FFF3D6 | coin pill background |
| `coin-ink` | #7A4A00 | coin pill text |
| `danger` | #D92D20 | destructive, error, unread dot |
| `success` | #12875C | success, "earned" amounts |

Radii: `pill` 999px, `sheet` 32px, `card` 24px, `tile` 20px, `thumb` 16px.

## 2. Tailwind v4 (`resources/css/app.css`)

Copy `assets/app-ui.css`. It contains:

```css
@import "tailwindcss";

@theme {
  --font-sans: "Plus Jakarta Sans", "Urbanist", "Manrope", ui-sans-serif, system-ui,
               -apple-system, "Segoe UI", Roboto, sans-serif;
  --color-canvas: #ffffff;
  --color-ink: #121212;
  --color-accent: #1c1c1e;
  /* ...see the asset file for the full list */
  --radius-card: 24px;
  --shadow-soft: 0 10px 30px rgb(20 20 40 / .08), 0 2px 6px rgb(20 20 40 / .04);
}
```

This generates `bg-canvas`, `text-ink`, `bg-accent`, `rounded-card`, `shadow-soft`, `font-sans`, etc.

Load the font in the layout `<head>` (always keep the fallback stack):

```html
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
```

(Or self-host the font through Vite for offline PWA use. Preferred once the app is installable.)

## 3. Tailwind v3 mapping

If `package.json` shows Tailwind 3, put the same values in `tailwind.config.js`:

```js
theme: { extend: {
  colors: { canvas:'#fff', surface:'#F7F7F8', chip:'#F0F0F2', ink:'#121212', muted:'#5F5F66',
            line:'#E6E6EA', accent:'#1C1C1E', 'accent-ink':'#fff', 'brand-soft':'#D9D2FF',
            'brand-soft-ink':'#3B2F8F', coin:'#F5A524', 'coin-soft':'#FFF3D6', 'coin-ink':'#7A4A00',
            danger:'#D92D20', success:'#12875C' },
  borderRadius: { pill:'999px', sheet:'32px', card:'24px', tile:'20px', thumb:'16px' },
  boxShadow: {
    soft:'0 10px 30px rgb(20 20 40 / .08), 0 2px 6px rgb(20 20 40 / .04)',
    lift:'0 18px 40px rgb(20 20 40 / .14), 0 4px 10px rgb(20 20 40 / .06)',
    cta:'0 10px 24px rgb(0 0 0 / .22)' },
  fontFamily: { sans:['"Plus Jakarta Sans"','Urbanist','Manrope','ui-sans-serif','system-ui','sans-serif'] },
}}
```

Move the `.btn`, `.chip`, `.card` rules from the asset file into `@layer components`.

## 4. Type scale

| Name | Size / line | Weight | Use |
|---|---|---|---|
| display | 32/1.15 | 700, tracking -0.02em | onboarding headline |
| title | 24/1.2 | 700 | screen title, wallet balance (up to 40 for the big number) |
| h3 | 18/1.3 | 600 | section titles, sheet titles |
| body | 15/1.45 | 400-500 | paragraphs, post text |
| small | 13/1.4 | 500 | captions, chips, timestamps |
| micro | 11/1.25 | 600 | grid-card badge lines, dock labels |

Tailwind: `text-[32px]` is allowed for the display size only; prefer the classes above wrapped in components. Nothing smaller than 11px.

## 5. Spacing and sizes

8pt grid (Tailwind steps of 2 and 4). Side padding: 16px (`px-4`) on grid/feed/chat, 24px (`px-6`) on onboarding and forms.

| Thing | Size |
|---|---|
| Primary button | 54px tall (`h-[54px]`) |
| Icon button | 42px circle (hit area 44px) |
| Chip | 36px tall |
| Dock | 68px tall, inset 16px, bottom 16px + safe area |
| Header | 56px content + safe area |
| Avatar sizes | 28, 40, 56, 88, 120px |
| Grid gap | 8px (`gap-2`) |

## 6. Shadows, washes, placeholders

- Cards: `shadow-soft`. Floating things (dock, sheets, toasts): `shadow-lift`. CTA: `shadow-cta`.
- Hero wash (onboarding, wallet header): the layered radial gradient from the "Pastel Mesh" recipe, available as `.wash` in `app-ui.css`; it must fade to white, no hard edge.
- Avatar/photo placeholder: gradient + initial. Pick one of five gradients by `user_id % 5` so the grid looks varied but stable:
  `#FFB38A->#FF7A8A`, `#8EC5FF->#7B6CFF`, `#9BE7B5->#2FBF8F`, `#FFD58A->#FF9F5A`, `#E1C8FF->#B58CFF`.
- Masks: avatar in grid = rounded rectangle (`rounded-tile`) with `ring-2 ring-white shadow-soft`; avatar in lists = circle; hero portraits = stadium.

## 7. Motion

- Press: `active:scale-[.97]` over 120ms.
- Sheets: slide up 280ms ease-out; backdrop fades 200ms.
- Toasts: fade + 8px rise, 4s, then fade.
- Like: heart scales 1 -> 1.25 -> 1 over 200ms.
- Always `motion-safe:` for decorative motion. Feedback must still work without it.

## 8. Dark mode (later)

Not in v1. When added, define a deliberate set (canvas #0E0E10, cards #1A1A1D, raised #26262B, text #F4F4F5 / #A1A1AA), swap shadows for 1px inner `rgb(255 255 255 / .06)` rings, and keep tokens as CSS variables so components do not change.
