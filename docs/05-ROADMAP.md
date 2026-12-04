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

## Later (post-MVP, in rough priority)
1. Deployment to IONOS VPS (Nginx, PHP-FPM, MySQL, supervisor, cron, HTTPS, backups) + domain + real email provider (e.g. Brevo).
2. PWA (manifest, service worker) + web push notifications.
3. Maps (OpenStreetMap + Leaflet), geocoding, "near me".
4. Plans & subscriptions (Stripe: card + SEPA), central feature gating, admin plan management.
5. Online deposits/prepayment.
6. SMS / WhatsApp reminders.
7. Google & Apple login.
8. Waiting list.
9. Inventory, POS, sales reports.
10. Multiple locations; English language; multi-service bookings.
