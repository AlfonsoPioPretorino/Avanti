# Avanti – Phased Roadmap

> Work one phase at a time, one task ≈ one branch/PR. Each task is done when: code + tests pass, Pint + Larastan clean,
> strings in `lang/it`, and the checkbox here is ticked. Ask Fonzi before starting the next phase.

## Phase 0 – Foundations
- [x] Create Laravel app at the repo root (create in a temp dir, then move in; keep `docs/`, `branding/`, `context.md`, `CLAUDE.md`).
- [ ] Private GitHub repo, `.gitignore`, README with local setup. *(`.gitignore` + README done; Fonzi creates the GitHub repo.)*
- [x] Config: UTC app timezone, `it` locale, MySQL 8, database queue/cache/session, Mailpit/log mailer.
- [x] Install Livewire, Alpine, Tailwind (brand tokens from `06-UI-GUIDELINES.md`), Pest, Pint, Larastan.
- [x] GitHub Actions CI: tests (MySQL service), Pint, Larastan.
- [x] Base layouts (`public`, `shop`), Blade UI components (button, input, select, card, modal, badge, toast), logo + favicons from `branding/avanti-logo/`.
- [x] Formatting helpers (date, time, money cents → `€ 1.234,56`, phone) + tests.

## Phase 1 – Accounts & tenancy
- [x] Auth: register (with consents), login, logout, verify email, forgot/reset password, profile, change password. Italian copy.
- [x] `consents` table + recording.
- [x] Super Admin flag; Filament panel at `/admin` (gate `is_super_admin`).
- [x] Categories model + seeder + Filament resource.
- [x] Shop, ShopMember models; `CurrentShop`, `BelongsToShop` trait, `shop.member` middleware; Policies.
- [x] Tenant isolation test suite skeleton.
- [x] Audit log service + Filament resource.

## Phase 2 – Shop setup
- [x] Onboarding wizard (basics → address/contacts → hours → services → staff → booking rules chosen by the shop → branding → publish).
- [x] Shop settings: profile, business data (P.IVA/CF/PEC/SDI validation), social links, booking settings.
- [x] Branding: logo/cover upload with resize, accent colour with contrast fallback, gallery (max 10).
- [x] Opening hours editor (multiple ranges/day), closures, Italian holidays suggestions (Easter computed).
- [x] Services & service categories CRUD (duration, price, VAT, buffers, staff assignment, ordering).
- [x] Staff: invite by email (signed link), staff without login, permissions, working hours, time off.
- [x] QR code: PNG/SVG download + A5 PDF poster.
- [x] Filament: shops resource (suspend, assign owner, impersonate with audit).

## Phase 3 – Booking engine & calendar
- [x] `Domain/Booking`: availability resolver + slot finder (pure, unit-tested incl. DST cases from `04-BOOKING-ENGINE.md`).
- [x] `CreateAppointment`, `RescheduleAppointment`, `CancelAppointment`, `ChangeAppointmentStatus` actions with locking + tests (incl. concurrency).
- [x] Shop calendar (FullCalendar + Livewire): day/week, per-staff filter, drag & drop/resize, status colours.
- [x] Manual booking (existing or guest customer, override with warning).
- [x] Appointment detail panel: status actions, notes, history.
- [x] Customers (CRM-lite): list, detail, notes (health warning), no-show count.
- [x] Shop home dashboard (today, next, week counts).

## Phase 4 – Customer experience
- [x] Home page (search box, categories, how it works) with brand look.
- [x] Search `/cerca` (text, city, category) + results.
- [x] Public shop page `/s/{slug}` with branding, services, staff, hours, gallery, socials, favourite.
- [x] Booking wizard (service → staff/anyone → day/slot → review → confirm), slot kept through login/registration.
- [x] My appointments: list, detail, reschedule, cancel (policy), .ics download.
- [x] Favourites; notification preferences.
- [x] GDPR: data export (JSON), account deletion with anonymisation.
- [x] SEO basics: titles, meta, Open Graph image (shop cover), sitemap.

## Phase 5 – Notifications & polish (end of MVP)
- [x] Notifications (mail, queued): confirmed, pending, rescheduled, cancelled, reminder 24h, staff invitation; branded Italian templates.
- [x] Scheduler: reminders, auto-complete, holiday suggestions.
- [x] Filament KPIs dashboard.
- [x] Filament users resource (list, view, block, GDPR delete, resend verification) — spec §4.9, missing from earlier phases.
- [x] Accessibility pass (AA), mobile pass, empty states, error pages (404/403/500/419) in Italian.
- [x] Demo seeder (2–3 realistic shops with staff, services, appointments).
- [ ] Pilot checklist with a real shop.

## Phase 6 – Map search (`08-MAP-SEARCH.md`)
> Approved 2026-12-05. Comes **before deployment** (Later #4). Leaflet only, no paid map services.
> **Done 2026-12-05** (branch `feature/phase6-map-search`, see the Decisions log). Hosting the Protomaps file itself is a deployment task.
- [x] `ShopSearch` area filter (bounding box on the indexed lat/lng, nearest to the box centre) + `area` URL param with validation (Italy, size, order) + tests.
- [x] Pins endpoint for the current filters (max 300, public shops only, rate limited) + lazy pin card (logo, next free slot, "Prenota") + tests.
- [x] Map view on `/cerca` and category pages: desktop list + sticky map, phone "Lista / Mappa" toggle, lazy `map.js`.
- [x] Leaflet.markercluster (npm, same lazy chunk) + Avanti pin style.
- [x] "Cerca in quest'area" (manual pan/zoom only, min zoom 9; replaces city/radius/"Vicino a me"; `area` in the URL only after a manual area search) + privacy tests.
- [x] `MapTiles` driver-aware (`MAP_TILES_DRIVER=osm|pmtiles`), `osm` kept for local/tests; protomaps-leaflet wiring behind the `pmtiles` driver.
- [x] Accessibility (keyboard pins, toggle, button announced) + mobile pass + Italian strings.

## Phase 7 – Shop ratings (`09-RATINGS.md`)
> Approved 2026-12-05. Comes **before deployment** (Later #4).
> **Done 2026-12-05** (branch `feature/7-ratings`, see the Decisions log and the deviations in `09-RATINGS.md` §12).
- [x] Migrations: `shop_ratings`, `rating_reports`, `shops.rating_count/rating_avg`, `users.notify_rating_invitations`, `appointments.rating_invited_at`; models, factories, enums.
- [x] `Domain\Ratings` (eligibility window, Bayesian score, author name) + unit tests with a mocked clock (DST edges).
- [x] Rating actions (submit/edit/delete, aggregate recalculated under a shop row lock) + policies + concurrency test.
- [x] Customer UI: rating form `/s/{slug}/valuta`, "Valuta" on completed appointments, "Le mie valutazioni" `/account/valutazioni`; health categories stars only + "Paziente verificato".
- [x] Public display: shop page section (≥ 3 = average + distribution, else "Nuovo su Avanti"), cards in search and map, "Più votati" sort, JSON-LD `aggregateRating`.
- [x] Owner page "Valutazioni" `/gestione/{shop}/valutazioni`: replies (not for health), reports + tenant-isolation tests.
- [x] Reports from logged-in users; Filament "Valutazioni" resource: hide/restore with reason, audit log.
- [x] Invitation email (`avanti:rating-invitations`, daily 10:00, 60-day throttle, preference toggle) + reply email.
- [x] GDPR: export includes ratings; `DeleteAccount` deletes ratings/replies/reports and recalculates; privacy text note.
- [x] Demo seeder: ratings for demo shops (one with a reply, one reported).

## Phase 8 – Pilot feedback (`10-PILOT-FEEDBACK.md`)
> Approved 2026-12-05. Needed before the pilot (Phase 5 checklist). Behind `AVANTI_FEEDBACK_ENABLED`.
> **Done 2026-12-05** (branch `feature/8-pilot-feedback`, see the Decisions log and `10-PILOT-FEEDBACK.md` §12).
- [x] Docs: `10-PILOT-FEEDBACK.md`, data model, Decisions log, pilot checklist updated (app already deployed).
- [x] Config + migration `feedback_reports`, model, factory, enums (`FeedbackType`, `FeedbackStatus`, `FeedbackReporterRole`).
- [x] Request ID on every request (header + log context) + server trail middleware (session ring buffer, Livewire calls, redaction) + tests.
- [x] Floating button + form (Livewire, both layouts), browser trail (`feedback.js`), `SubmitFeedbackReport` (rate limit, private screenshot, context) + tests.
- [x] Filament "Segnalazioni" (badge, timeline, status + notes, delete, audited) + admin-only screenshot route + tests.
- [x] GDPR: privacy paragraph, export, account deletion unlinks/wipes, prune after 180 days + tests.

## Later (post-MVP, in rough priority)
1. [x] Maps (OpenStreetMap + Leaflet), geocoding of shop addresses, map on the shop page, "near me" search.
   *(Done 2026-12-04: Nominatim geocoding queued on address change, adjustable pin in settings, map on `/s/{slug}`,
   "Vicino a me" / "dintorni" on `/cerca` — see Decisions log.)*
2. [x] Inventory & product sales: products (e.g. shampoo) with SKU/barcode, cost, price incl. VAT, stock; stock movements
   (load, sale, adjustment, return) with history; low-stock alerts; sell products, optionally linked to an appointment
   or customer. **Paid feature** in the future plans, but **on by default** until plans exist: build it behind a
   per-shop feature switch so plan gating (item 7) only has to flip it. *(Done 2026-12-04: see
   the Decisions log 2026-12-04 "Inventory & product sales".)*
3. [x] Customer analytics for the shop: most frequent and most valuable customers, visit frequency, customers not seen for
   a while, new vs returning, no-show rate, busiest days/hours and services. **Done** (2026-12-04): owner-only page
   "Statistiche" `/gestione/{shop}/statistiche`, see `01-PRODUCT-SPEC.md` §4.7 and the Decisions log.
4. Deployment to IONOS VPS (Nginx, PHP-FPM, MySQL, supervisor, cron, HTTPS, backups) + domain + real email provider
   (e.g. Brevo). **The app is already live on the VPS** (Fonzi, 2026-12-05; date to confirm); the **real email provider
   is still missing** (one of the last tasks) and blocks the pilot (Phase 5). Includes the
   self-hosted map tiles: Protomaps Italy extract served by Nginx, `MAP_TILES_DRIVER=pmtiles` (`08-MAP-SEARCH.md` §7;
   free only, no paid tile provider).
5. PWA (manifest, service worker) + web push notifications.
6. Point of sale (till) and sales reports by period, product and staff member.
7. Plans & subscriptions (Stripe: card + SEPA), central feature gating, admin plan management.
8. Online deposits/prepayment.
9. SMS / WhatsApp reminders.
10. Google & Apple login.
11. Waiting list.
12. Multiple locations; English language; multi-service bookings.
