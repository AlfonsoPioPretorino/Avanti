# CLAUDE.md – Avanti

Avanti is a multi-tenant web app for booking appointments with local businesses in Italy (barbers, salons,
medical practices, …). Built by Fonzi (solo) with Claude Code.

## Read first
| Doc | What |
|---|---|
| `context.md` | Long-term vision, constraints, **Decisions log** (source of truth) |
| `docs/01-PRODUCT-SPEC.md` | MVP scope, features, what is out of scope |
| `docs/02-ARCHITECTURE.md` | Stack, tenancy, time handling, folder structure, security |
| `docs/03-DATA-MODEL.md` | Tables, columns, enums |
| `docs/04-BOOKING-ENGINE.md` | Slot calculation, locking, DST rules — highest-risk code |
| `docs/05-ROADMAP.md` | Phases and task checklist — work in this order |
| `docs/06-UI-GUIDELINES.md` | Brand tokens, layout, Italian copy rules |
| `docs/07-PILOT-CHECKLIST.md` | Steps for the first real pilot shop (app is live; real email still missing) |
| `docs/08-MAP-SEARCH.md` | Phase 6 (built): map of search results, "Cerca in quest'area", free self-hosted tiles |
| `docs/09-RATINGS.md` | Phase 7 (built): verified shop ratings, replies, moderation, GDPR |
| `docs/10-PILOT-FEEDBACK.md` | Phase 8: pilot feedback button with the user's last actions, Super Admin only |

If a request conflicts with these docs, say so and propose an update to the doc (and the Decisions log) before coding.

## Stack (summary)
PHP 8.4+ · Laravel (latest stable) · Livewire + Alpine · Tailwind (Vite) · Filament (admin, `/admin`) · MySQL 8 ·
Pest · Pint · Larastan · FullCalendar. Queue/cache/session on `database`. Must run on a 1 vCPU / 1 GB VPS:
no Redis, no Node at runtime, no heavy packages without asking.

## Commands
```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
mysql -uroot -e "CREATE DATABASE avanti; CREATE DATABASE avanti_testing"   # local MySQL (Homebrew)
php artisan migrate --seed            # categories + Super Admin (safe in production)
php artisan db:seed --class=DemoSeeder  # demo customers/shops/bookings (*@demo.avanti.test / password), re-runnable
composer demo                         # local only: migrate:fresh + default seeders + DemoSeeder (guarded: APP_ENV=local)
composer run dev                      # server + vite + queue (or: php artisan serve / npm run dev / php artisan queue:listen)
composer test                         # Pest on MySQL `avanti_testing` (or: ./vendor/bin/pest --filter=Booking)
composer lint / composer format       # Pint check / fix
composer analyse                      # Larastan level 6
php artisan avanti:make-super-admin <email> [--revoke]   # grant/revoke Super Admin (audited)
```
Local-only component showcase: `/_ui`. Default Livewire page layout: `components.layouts.public`; shop pages use
`#[Layout('components.layouts.shop')]`. Formatting helpers: `App\Support\{DateFormat, Money, Phone}`.
Logins (password `password`): `admin@avanti.test` (Super Admin, `/admin`, from `--seed`). After `DemoSeeder`:
customers without a shop `giulia.bianchi@` / `luca.verdi@demo.avanti.test`; six shops in the province of Foggia
around San Nicandro Garganico, e.g. owner `antonio.lombardi@` (Barberia Garganica, auto-confirm) / collaborator
`michele.desantis@demo.avanti.test`, `lucia.sacco@` (Centro Estetico Varano, manual approval); five reviewer accounts (`DemoSeeder::RATERS`, ratings only). Optional images in `database/seeders/demo-images/`. Full table in `README.md`.
No e-mail service locally? `AVANTI_SKIP_EMAIL_VERIFICATION=true` skips the verification link (ignored in production).
**Never** run `migrate:fresh`/`db:seed` with `--env=testing`: there is no `.env.testing`, so it hits the dev DB `avanti`.
(Update this section when the real setup differs.)

## Non-negotiable rules
1. **Tenant isolation.** Tenant tables have `shop_id` and use the `BelongsToShop` trait. Every controller and
   Livewire action authorises via Policies; never trust IDs from the client. Add a tenant-isolation test for every new
   shop route/action.
2. **Time.** DB stores UTC. Opening/working hours are local `TIME` in the shop timezone (`Europe/Rome`). Convert
   only at the edges. Use a mockable clock (`Carbon::setTestNow`) in tests. Cover DST in tests.
3. **Booking.** All appointment creation/rescheduling goes through `App\Actions\Booking\*` with the locking strategy
   in `docs/04-BOOKING-ENGINE.md`. Never double-book.
4. **Money** is integer cents; prices include VAT; snapshot price/service on the appointment.
5. **i18n.** No hardcoded user-facing text: use `__()` with keys in `lang/it`. Customers: "tu". Formats `dd/MM/yyyy`, 24h, `€ 1.234,56`.
6. **GDPR.** Collect the minimum; consents are separate and timestamped; no clinical data in notes (show warning for health categories).
7. **Scope.** Don't build out-of-scope features (payments, SMS, social login, POS/till, PWA, deployment) unless
   asked — but keep the hooks described in `02-ARCHITECTURE.md` §8.
8. **Thin UI layer.** Business logic in `app/Actions` and `app/Domain`; Livewire components and controllers stay thin.

## Conventions
- Code, identifiers, comments, commits and docs in **English**; UI copy in **Italian**.
- PSR-12 via Pint; strict types where practical; enums in `app/Enums` with `label()`.
- Route names in English (`shop.services.index`), URL segments in Italian (`/gestione`, `/prenota`, `/cerca`).
- Public IDs: ULIDs for appointments, customers, shops in URLs.
- Migrations: one per table, with FKs and indexes from `03-DATA-MODEL.md`; never edit a migration already merged — add a new one.
- Tests: Pest; feature tests for flows and policies, unit tests for `Domain`. Factories for every model.
- Git: small branches `feature/<phase>-<short-name>`, conventional commits (`feat:`, `fix:`, `test:` …), PR per roadmap task.

## Workflow for each task
1. Find the task in `docs/05-ROADMAP.md`; re-read the relevant doc sections.
2. Plan briefly (files to touch, migrations, tests) and confirm with Fonzi if the plan changes scope or the data model.
3. Implement with tests; run `php artisan test`, Pint, Larastan.
4. Tick the roadmap checkbox; update docs/Decisions log if something changed.
5. Summarise what was done and how to try it locally.

## Brand assets
`branding/avanti-logo/` — logo SVG/PNG, favicons. Colours: terracotta gradient `#F47B45 → #D9433A`, buttons `#C2372E`,
ink `#1E2340`, cream `#FBF5EE`.
