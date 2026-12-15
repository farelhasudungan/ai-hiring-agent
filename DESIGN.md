# Design System — Roku (AI Hiring Agent)

Roku is a quiet, editorial hiring workspace: confident typography, one blue accent, generous whitespace, and motion that explains rather than decorates. The system is token-driven, ships a class-based dark mode, and respects `prefers-reduced-motion`. It was originally implemented from the Figma file *Roku | AI hiring agent* (node `4:286`) and then extended into a full product UI.

Everything lives in `resources/css/app.css` (tokens, base styles, utilities, keyframes), `resources/js/ui.js` + `resources/js/app.js` (behaviour) and `resources/views/components/*` (Blade components). No dependencies were added for the UI layer.

## 1. Visual Theme & Atmosphere

**Key characteristics**
- Calm, high-contrast surfaces: `canvas` behind `paper` cards, 1px `line` borders, soft elevation only on hover, focus and floating layers.
- One accent: Brand Blue (`#2563EB`), used for the primary action in a group, focus rings, active navigation and links to progress. Status colors (success / warning / danger / info) exist only to communicate state.
- **Geist** for everything readable; **Geist Mono** for eyebrows, numbering and table headers.
- Typographic contrast: black medium-weight line plus a muted regular-weight line for hero-style headlines.
- Light and dark themes with identical hierarchy. The dark theme is a first-class design, not an inversion.
- Motion is short, eased (`ease-out-expo`) and purposeful: reveal on scroll, count-up for metrics, ring/bar fills for scores, toasts and dialogs that enter and leave smoothly.

## 2. Color Tokens

Defined in `@theme` (light) and overridden under `html.dark`. Use the semantic token, never a raw zinc/blue value, so both themes stay in sync.

| Token | Light | Dark | Use |
|-------|-------|------|-----|
| `canvas` | `#FAFAFA` | `#09090B` | Page background behind cards |
| `paper` | `#FFFFFF` | `#111113` | Cards, sidebar, inputs, dialogs |
| `ink` | `#09090B` | `#FAFAFA` | Primary text, strong fills |
| `muted` | `#71717A` | `#A1A1AA` | Secondary text |
| `subtle` | `#A1A1AA` | `#71717A` | Eyebrows, placeholders, disabled |
| `line` | `#E4E4E7` | `#27272A` | Borders, dividers |
| `fill` | `#F4F4F5` | `#1B1B1E` | Hover and selected backgrounds, skeletons |
| `brand` | `#2563EB` | `#2563EB` | Primary buttons, focus, active indicator |
| `brand-fg` | `#2563EB` | `#60A5FA` | Brand-colored text and icons |
| `brand-soft` | `#EFF6FF` | `rgb(37 99 235 / .16)` | Soft brand surfaces |
| `success` `warning` `danger` `info` | solid | solid (lighter) | Dots, rings, bars |
| `*-bg` / `*-fg` / `*-line` | tinted | translucent | Badge and alert background, text, border |

### Dark mode
- Class-based: `html.dark` with `@custom-variant dark (&:where(.dark, .dark *))`.
- Preference is stored in `localStorage` as `roku-theme` (`light` | `dark`); when unset, the OS preference is used.
- `<x-theme-script />` runs in `<head>` before first paint to prevent a flash of the wrong theme. `<x-theme-toggle />` switches themes and uses a view transition when the browser supports it.

## 3. Typography

- **Sans**: `Geist` (`font-sans`, `font-geist`), loaded by `@fonts` via `bunny()` in `vite.config.js`.
- **Mono**: `Geist Mono` (`font-mono`, `font-geist-mono`).

| Role | Size | Weight | Tracking | Notes |
|------|------|--------|----------|-------|
| Hero H1 | 64 / 48 / 36px | 500 / 400 | -0.04em | Second line muted |
| Page title | 30–36px | 500 | -0.75px | Via `<x-page-header>` |
| Section H2 | 30px | 500 | -0.75px | |
| Card title | 14–16px | 600 | -0.35px | |
| Body | 14–16px | 400 | normal | `ink` or `muted` |
| Small / helper | 12px | 400–500 | normal | `muted` |
| Eyebrow (`eyebrow` utility) | 11px mono | 400 | 0.1em | Uppercase, `subtle`; mono is the only uppercase text |

## 4. Elevation, Radius & Spacing

- Spacing follows the 4px Tailwind scale. Page content uses `px-6` gutters and 24–32px section gaps; the landing page uses larger vertical rhythm (64–128px).
- Radius: 12px (`rounded-xl`) for controls, 16–24px (`rounded-2xl` / `rounded-3xl`) for cards and panels, full pill only for badges, chips and avatars.
- Elevation tokens: `shadow-card` (resting), `shadow-lift` (card hover), `shadow-pop` (dialogs, menus, toasts), `shadow-btn` (primary buttons).

## 5. Motion

Tokens are declared in `@theme` and available as `animate-*` utilities.

| Animation | Use |
|-----------|-----|
| `fade-in`, `fade-up`, `scale-in`, `slide-in` | Page and card entrances, dialogs, drawers |
| `toast-in` | Toast enter (spring easing) |
| `shimmer` | Loading skeletons (`skeleton` utility) |
| `float`, `pulse-dot` | Ambient accents, live indicators |
| `ring-fill`, `bar-grow` | Score rings and score bars |
| `shake` | Invalid form feedback |

Behaviours in `resources/js/ui.js` (all progressive enhancement, gated by `.js` on `<html>` with no-JS fallbacks):
- **Scroll reveal**: `[data-reveal]` fades up when it enters the viewport (`.is-visible`); stagger with `--reveal-delay`. Do not combine `data-reveal` with an `animate-*` class on the same element.
- **Count-up**: `[data-count-up]` with optional `data-count-suffix` / `data-count-decimals`; the real number is in the markup, so it is correct with no JS.
- **Header shadow**: `[data-scroll-shadow]` sets `data-scrolled` after scrolling.
- Cross-document `@view-transition` for smooth navigation where supported.
- **`prefers-reduced-motion: reduce`** disables animations and transitions; reveal content is shown immediately.

## 6. Components (`resources/views/components`)

| Component | Notes |
|-----------|-------|
| `<x-button>` | Variants `primary` `secondary` `soft` `ghost` `danger` `danger-ghost`; sizes `sm` `md` `lg`; renders `<a>` when `href` is set; optional `icon` (+ `leading`). Submit buttons get a spinner (`.is-loading`) and cannot be double-submitted. |
| `<x-primary-button>` | Kept for compatibility; wraps `<x-button type="submit" icon="arrow-right">`. |
| `<x-badge>`, `<x-application-status>` | Tone-based status pills (success / warning / danger / info / neutral). |
| `<x-avatar>` | Initials on a deterministic hue (`--h`), works in both themes. |
| `<x-score-ring>` | Animated circular score with tone by value. |
| `<x-page-header>` | Eyebrow, title, optional back link, `meta` and `actions` slots. |
| `<x-empty-state>` | Icon, title, description and action for empty lists. |
| `<x-form-input>` | Label, hint, error with icon, password show/hide (`data-password-toggle`). |
| `<x-icon>` | Inline SVG icon set (see Icons). |
| `<x-logo>` | R tile + "oku" wordmark (reads "Roku"). |
| `<x-theme-script>`, `<x-theme-toggle>` | Dark mode bootstrap and switch. |
| `<x-toast-region>` | Same `data-toasts` contract as before; toasts gain icons, a progress bar, dismiss, and pause on hover. |
| `<x-confirm-dialog>` | One shared dialog. Put `data-confirm-title`, `data-confirm-message` and `data-confirm-accept` on a `<form>` to replace the native `confirm()`. |
| `<x-dashboard-layout>`, `<x-dashboard-sidebar>`, `<x-auth-layout>`, `<x-chat-tabs>`, `<x-chat-composer>` | App shells and chat chrome. |

### Utilities (`@utility` in `app.css`)
`eyebrow`, `card`, `card-hover`, `field` (inputs, selects, textareas; native selects get a custom chevron), `avatar`, `skeleton`, `stagger`.

### Forms
- `field` handles border, hover, focus ring (4px brand tint) and `aria-invalid="true"` danger state.
- Required marker is `*` in `danger`; optional fields are labelled "Optional".
- Errors render with `role="alert"`.

### Dialogs
Native `<dialog>` with `@starting-style` enter/exit animation. Triggers use `data-open-dialog`, close buttons use `data-close-dialog`, and `data-open-on-load` opens a dialog after a validation error.

## 7. Screens

- **Landing** (`welcome.blade.php`): sticky glass header, mobile menu dialog (`#landing-menu`), hero with product preview, metrics with count-up, "How it works", capability list, testimonial, dark CTA panel, footer. Placeholder marketing copy should be reviewed before public use.
- **Auth**: split layout. A dark brand panel (value proposition and a sample candidate card) on large screens, the form on the right. The panel is hidden on mobile. Login has no header, nav or footer.
- **Dashboard**: greeting, stat cards with count-up, quick actions, and a getting-started checklist for new workspaces.
- **Job postings**: status filter chips, instant client-side search, cards with status badge and application count, empty state.
- **Job posting detail**: summary strip, candidate list with score badges, select-all and live selection count, bulk "Run AI", upload dialogs with drag-and-drop highlight, polling that keeps the list fresh, danger zone with a confirm dialog.
- **Candidate detail**: score ring, strengths and gaps, recruiter decision as radio cards.
- **Chat**: tabs (new search / history), composer with character counter, streaming answers with candidate cards, copy action, error rollback.
- **AI settings**: provider cards, provider/model/API-key form with show/hide, test connection, confirm dialog for removal.

## 8. Responsive Behavior

| Breakpoint | Changes |
|------------|---------|
| Mobile (< 640px) | Sidebar becomes a drawer; auth brand panel hidden; compact 3-column stat strip |
| `sm` (≥ 640px) | Larger headings, 3-column metrics and features |
| `md` (≥ 768px) | Landing nav links appear |
| `lg` (≥ 1024px) | Persistent sidebar, split auth layout, 64px hero heading |

Touch targets are at least 44px for primary controls on mobile.

## 9. Accessibility

- Global `:focus-visible` ring on interactive elements; never remove outlines without a replacement.
- Text and status colors are chosen from the `*-fg` tokens for contrast on `*-bg` backgrounds in both themes.
- Icons are decorative (`aria-hidden`) unless they are the only content of a control, in which case the control has an `aria-label`.
- Dialogs are native `<dialog>` (focus trap, Escape to close); the password toggle updates `aria-label`; loading buttons set `aria-busy`.
- Motion respects `prefers-reduced-motion`.

## 10. Do's and Don'ts

### Do
- Use semantic tokens (`bg-paper`, `text-muted`, `border-line`, `text-brand-fg`) so dark mode works automatically.
- Use `<x-button>`, `<x-badge>`, `<x-empty-state>` and `<x-page-header>` instead of ad-hoc markup.
- Keep one primary (blue) action per group.
- Give every list an empty state and every long action a loading state.
- Keep existing behaviour hooks (`data-*` attributes, element ids) intact when restyling; the JS and tests depend on them.

### Don't
- Don't hard-code `zinc-*`, `white` or `black` for surfaces and text in app screens.
- Don't add new accent colors; use status tokens only for state.
- Don't combine `data-reveal` with `animate-*` on the same element.
- Don't use the native `confirm()` or `alert()`; use `<x-confirm-dialog>` and toasts.

## 11. Icons & Attribution

Icons in `resources/views/components/icon.blade.php` and `resources/js/icons.js` follow the [Lucide](https://lucide.dev) 24×24 stroke style. Lucide is licensed under the ISC License:

> Copyright (c) for portions of Lucide are held by Cole Bemis 2013-2022 as part of Feather (MIT). All other copyright (c) for Lucide are held by Lucide Contributors 2022.
>
> Permission to use, copy, modify, and/or distribute this software for any purpose with or without fee is hereby granted, provided that the above copyright notice and this permission notice appear in all copies.

Add a new icon by adding an entry to the `$icons` array in `icon.blade.php` (and to the `#toast-icons` template in `toast-region.blade.php` if it is used from JavaScript).

## 12. Agent Prompt Guide

### Quick reference
- Surfaces: `bg-canvas` page, `bg-paper` cards with `border border-line rounded-2xl`.
- Text: `text-ink`, secondary `text-muted`, eyebrow `eyebrow` utility.
- Primary action: `<x-button icon="arrow-right">Label</x-button>` (brand blue).
- Status: `<x-badge tone="success|warning|danger|info">`.
- Inputs: `class="field"`; errors via `aria-invalid="true"` and a `role="alert"` message.
- Assets: `public/images/landing/` (`hero-integrations.png`, `testimonial-avatar.jpg`).

### Example prompts
- "Add a settings card: `bg-paper border border-line rounded-2xl p-6`, eyebrow, 16px/600 title, muted description, and a right-aligned `<x-button size=\"sm\">`."
- "Add an empty state to this list using `<x-empty-state>` with an icon, a one-line explanation, and a primary action."
- "Make this section reveal on scroll with `data-reveal` and `--reveal-delay`, and make sure it still renders without JavaScript."
