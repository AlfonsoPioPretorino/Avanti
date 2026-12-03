# Avanti – UI & Copy Guidelines

## Brand
- Logo files: `branding/avanti-logo/` (`avanti-logo.svg` on light, `avanti-logo-white.svg` on dark,
  `avanti-icon.svg` / `favicon.svg` / `favicon.ico`, PNGs incl. `apple-touch-icon.png` and 192/512 for future PWA).
- Logo concept: "La freccia · Slancio" (leaning A with arrow crossbar). Wordmark font: **Inter Display Bold**.
- UI font: **Inter** (self-hosted, no Google Fonts CDN for GDPR).

## Colour tokens (Tailwind `theme.extend.colors`)
| Token | Hex | Use |
|---|---|---|
| `brand-500` | `#F47B45` | gradient start, highlights |
| `brand-600` | `#D9433A` | gradient end |
| `brand-700` | `#C2372E` | primary buttons, links (check AA on white) |
| `brand-50` / `brand-100` | tints | confirmed badge, active nav background |
| `brand-800` | `#A12D26` | hover on brand-700 (7.19:1 on white) |
| `ink` | `#1E2340` | text, dark backgrounds |
| `cream` | `#FBF5EE` | page background (customer pages) |
| greys | Tailwind `stone` | borders, muted text |
| success / warning / danger | Tailwind `emerald` / `amber` / `red` | statuses |

Contrast (checked): `brand-700` on white 5.41:1, on cream 5.00:1 — OK for text/buttons. `brand-600` (4.36:1) and `brand-500` (2.70:1) **must not be used for text**; white text on the gradient fails at the orange end, so the gradient stays decorative. Muted text on cream uses `stone-600` (not `stone-500`, 4.43:1).
Tailwind 4 is CSS-first: tokens live in `resources/css/app.css` under `@theme`. Components showcase: `/_ui` (local only).

Brand gradient: `linear-gradient(135deg, #F47B45, #D9433A)` for hero areas and the logo tile only.
Shop accent colour overrides `brand-700` on the shop public page only (CSS variable `--accent`), with contrast fallback.

Appointment status colours: pending = amber, confirmed = brand, completed = emerald, cancelled = stone (strikethrough), no-show = red.

## Layout
- Customer pages: mobile-first, cream background, white cards, rounded-2xl, generous spacing, max-width ~1100px.
- Shop dashboard: sidebar on desktop, bottom nav on mobile; white background; dense but readable tables.
- Admin: Filament default theme with brand primary colour.
- Reusable Blade components under `resources/views/components/ui/`.

## Copy
- All strings in `lang/it/*.php` or `lang/it.json`. No hardcoded text in Blade, PHP, JS or emails.
- Customers: informal "tu", warm and short. E.g. "Prenota il tuo appuntamento", "Tutto fatto! Ti aspettiamo martedì 12/01 alle 10:30."
- Shops: polite and clear, "Lei"-neutral phrasing preferred (avoid "tu"/"Lei" when possible: "Aggiungi un servizio").
- Errors explain what to do: "Questo orario è appena stato prenotato. Scegline un altro 👇" (emoji sparingly, customer side only).
- Formats: `dd/MM/yyyy`, `HH:mm`, `€ 1.234,56`, days "lun mar mer gio ven sab dom", week starts Monday.
- Health categories (`is_health`): show "Non inserire informazioni sanitarie o cliniche" near any free-text note.

## Accessibility
- WCAG 2.1 AA contrast; visible focus rings; labels on all inputs; slot buttons are real `<button>`s with
  `aria-label` including the full date and time; respect `prefers-reduced-motion`.
