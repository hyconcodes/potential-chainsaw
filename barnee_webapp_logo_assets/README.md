# Barnee web app logo assets

A monochrome asset pack for the Barnee web app, based on the selected Concept B mark.

Copy the contents of this archive into your web app’s `public/` directory to use the sample root-relative paths below.

## Logo files
- `logo/barnee-mark.svg` — scalable vector mark, pure black (`#000000`) with a transparent background.
- `logo/barnee-mark-black-on-white.png` — original 1024×1024 black mark on white, strict 1-bit black and white.
- `logo/barnee-mark-transparent.png` — 1024×1024 black mark with transparent background.

## Web and app icons
- `icons/favicon.ico` — multi-size favicon (16, 32, 48 px).
- `icons/icon-16x16.png`, `icon-32x32.png`, `icon-48x48.png`, `icon-64x64.png`, `icon-128x128.png` — browser and UI icon sizes.
- `icons/icon-180x180.png` — Apple touch icon size.
- `icons/icon-192x192.png`, `icon-512x512.png` — PWA icon sizes.
- `icons/icon-256x256.png` — additional app icon size.
- `site.webmanifest` — sample PWA manifest.

All PNG files use only pure black and pure white pixels (no grey tones). The icon variants use a tighter crop and even padding to keep the mark legible at small sizes. The SVG remains scalable and can be styled or placed on any background.

## Example HTML
```html
<link rel="icon" href="/icons/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="/icons/icon-32x32.png">
<link rel="apple-touch-icon" href="/icons/icon-180x180.png">
<link rel="manifest" href="/site.webmanifest">
```

## Example usage of the transparent SVG
```html
<img src="/logo/barnee-mark.svg" alt="Barnee" width="32" height="32">
```
