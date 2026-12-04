# Avanti – Project Context

## Product overview
Avanti is a multi-tenant SaaS platform for booking appointments with local businesses in Italy:
barber shops, hair & beauty salons, medical and dental practices, physiotherapists, and any
business that works by appointment. The name comes from the Italian "Avanti il prossimo!"
("Next, please!"). The brand tone is warm, simple and trustworthy.

The platform has three areas:
1. **Admin dashboard** – platform administrators create and manage shops and subscriptions.
2. **Shop dashboard** – businesses manage their calendar, services, staff and inventory.
3. **Customer app** – end users register, search for shops and book or manage appointments.

## Localization (Italy first)
- UI language: Italian (it-IT) by default. Every user-facing string must be translatable
  (no hardcoded text) so other languages can be added later.
- Timezone: Europe/Rome. Store all times in UTC and display them in local time.
  Handle the daylight-saving changes correctly (last Sunday of March and of October).
- Formats: dates as dd/MM/yyyy, 24-hour clock, currency EUR (€ 1.234,56), week starts on Monday.
- Phone numbers in international format with a +39 default.
- Business data: shops may have Ragione sociale, Partita IVA, Codice Fiscale, PEC and
  Codice SDI (for future electronic invoicing). Prices include IVA (default rate 22%,
  configurable per item/service).
- Italian public holidays should be pre-loaded as suggested closures (shops can override them).
- GDPR compliance: explicit consent for terms, privacy and marketing (stored separately and
  timestamped), the right to export and delete data, minimal data collection, data hosted in the EU.
  Health-related businesses (doctors) must not store clinical data in booking notes; warn about this in the UI.

## User roles
- **Super Admin** (platform staff): full access to all shops, plans and billing.
- **Shop Owner**: manages their own shop(s), staff, services, inventory and subscription.
- **Shop Staff**: sees and manages their own calendar and appointments; permissions are
  configurable by the owner.
- **Customer**: registers, searches for shops, and books, edits or cancels their appointments.

## Feature scope

### 1. Admin dashboard
- Create, edit, suspend and delete shops; assign owners; impersonate a shop for support (logged).
- Manage subscription plans and the features each plan unlocks (see Subscriptions).
- View shops, customers, appointments and revenue KPIs.
- Audit log of admin actions.

### 2. Shop
**Profile:** name, category, description, address with map location, photos, contacts,
opening hours, special closures and holidays.

**Services:** name, duration, price, buffer time before/after, which staff can perform it,
optional online prepayment or deposit (paid feature).

**Staff:** members with their own working hours, breaks and time off.

**Calendar & appointments:**
- Day / week / month views, per staff member or combined; drag & drop to move or resize.
- Available slots computed from opening hours, staff availability, service duration,
  buffers and existing bookings. Never double-book.
- Manual bookings by the shop (phone or walk-in), including for customers without an account.
- Statuses: pending, confirmed, completed, cancelled (by customer/shop), no-show.
- Cancellation policy: minimum notice in hours, configurable per shop.
- Notifications: confirmation, change and reminder (email by default; SMS/WhatsApp as a paid feature).
- Optional waiting list for fully booked slots (paid feature).

**Inventory & sales:**
- Products with SKU/barcode, category, purchase cost, selling price, IVA rate and stock quantity.
- Stock movements (load, sale, adjustment, return) with history; low-stock alerts.
- Simple point of sale: sell products, optionally linked to an appointment or customer.
- Sales reports by period, product and staff member.

**Customers (CRM-lite):** customer list, visit history, notes, no-show count.

### 3. Customers (end users)
- Register and log in (email + password, Google, Apple); verify email; reset password.
- Search shops by name, category, city or "near me", with filters for availability and price.
- Shop page: services, prices, staff, photos, hours and a map.
- Booking flow: choose service → staff (or "anyone") → slot → confirm.
- My appointments: upcoming and past; edit or cancel within the shop's policy; add to personal calendar.
- Favourite shops; notification preferences.

## Subscriptions (paid extension)
- Plans managed from the admin dashboard, e.g. **Free**, **Pro**, **Business**: monthly or
  yearly billing, with an optional free trial.
- Features are unlocked by plan through one central mechanism (not checks scattered everywhere).
  Example limits and features: number of staff, SMS/WhatsApp reminders, online deposits,
  waiting list, advanced reports, multiple locations, inventory module, custom branding.
- Online payments by card and SEPA direct debit. Handle renewals, failed payments,
  grace periods and downgrades without losing data.

## Core entities (draft)
User, Role, Shop, Shop Member (staff), Opening Hours, Closure, Service, Staff–Service link,
Staff Availability, Appointment, Appointment Status History, Customer (per-shop profile),
Product, Stock Movement, Sale, Sale Item, Plan, Subscription, Feature, Notification,
Consent, Audit Log.

## How to help me in this project
- I'm building Avanti step by step; use this context as the source of truth and point out
  when a request conflicts with it or when the context should be updated.
- Technical choices (languages, frameworks, infrastructure) are not decided yet: don't assume
  any; when they matter, propose options with their trade-offs.
- Treat booking logic (slot calculation, simultaneous bookings, timezones) with extra care.
- Make sure every shop can only see and change its own data.
- UI copy in Italian, with natural, friendly wording (use "tu" with customers;
  shop-facing text can be slightly more formal).
- Keep the MVP focused: suggest what can be deferred to later phases.
## Decisions log
- 2026-12-02: Avanti will be a **web app** (confirmed by Fonzi). Logo chosen: "La freccia · Slancio" (leaning A with arrow crossbar, terracotta-to-coral tile, Inter Display Bold wordmark). Colours: terracotta gradient #F47B45 to #D9433A, buttons #C2372E, ink #1E2340, cream #FBF5EE. Final files in `branding/avanti-logo/`.
- 2026-12-02: **MVP plan approved** (see `CLAUDE.md` and `docs/`). Stack: PHP 8.4+ / Laravel / Livewire + Alpine / Tailwind / Filament (admin) / MySQL 8 / Pest. Solo developer (Fonzi) with Claude Code. Target hosting later: small IONOS VPS (1 vCPU, 1 GB) — keep the stack lean (database queue/cache, no Redis).
- 2026-12-02: MVP scope: shop setup, services, staff, calendar, online booking, email notifications (placeholder mail driver), basic Filament admin. Deferred: payments/subscriptions, SMS/WhatsApp, push/PWA, maps & "near me", Google/Apple login, inventory/POS, waiting list, deployment, real email provider, domain.
- 2026-12-02: Customers must register (email + password) to book. Discovery via Avanti search (text, city, category) plus a printable QR code per shop. Product stays generic across categories; shops personalise logo, cover, accent colour and social links (Instagram, Facebook, TikTok, WhatsApp). Italian only for now, all strings translatable. Code repository: private GitHub (not created yet).
- 2026-12-03: **Phase 0 versions**: Laravel 13.45, Livewire 4.4 (bundled Alpine), Tailwind 4 (CSS-first `@theme`, no tailwind.config.js), Pest 4.7, Larastan 3.15 (level 6), PHP `^8.4`. Formatting: money as `€ 1.234,56` with a regular space, negatives `-€ 1.234,56`, implemented without ICU currency patterns (deterministic across environments). Extra colour tokens `brand-50/100/800`. Local dev uses Homebrew MySQL (9.x locally, 8.4 in CI) + `php artisan serve`.
- 2026-12-03: **Phase 1 decisions.** Auth = Laravel Fortify (headless) + own Blade views (Breeze no longer exists for Laravel 13); 2FA and passkeys disabled. Italian auth URLs (`/accedi`, `/registrati`, `/esci`, `/password-dimenticata`, `/reimposta-password/{token}`, `/email/verifica`, `/account/profilo`, `/account/password`), English route names. Rate limits 5/min (login per email+IP; register and password reset per IP). Email is unique across soft-deleted users too (GDPR anonymisation frees it). Legal document versions live in `config/avanti.php` (`legal.*_version`). Blocked users: login refused (message only after a correct password) and existing sessions logged out on the next request.
- 2026-12-03: **Tenancy rules.** `/gestione/{shop}`: non-members, inactive members, other shops' owners and Super Admins get **404** (same as a missing shop, no slug probing); members of a **suspended** shop get **403** with a message. Super Admin has **no implicit access** to shop routes (impersonation in Phase 2). A user's own memberships ignore the shop scope. Creating a tenant record for a different shop than the current one throws. `TenantIsolationTest` auto-covers every `shop.*` route and fails on unknown route parameters until a resolver is added.
- 2026-12-03: **Admin & audit.** Filament 5 serves Inter locally (never call `->font()`, it switches to the Bunny CDN). Category changes are audited from Filament hooks (not model observers) so seeders/console stay quiet; a category used by any shop (incl. soft-deleted) cannot be deleted. Audit rows are append-only and strip password/token/secret keys. First admin: `php artisan avanti:make-super-admin <email>`.
- 2026-12-04: **Phase 2 – settings & branding.** Settings pages are owner-only; QR page/downloads for any member (staff nav links there). Images re-encoded to WebP q82 (EXIF stripped), random names under `shops/{ulid}/…` on the public disk, ≤ 5 MB and ≤ 6000×6000 px (decompression-bomb guard for the 1 GB VPS); logo fits 512², cover cropped 1600×600, gallery long side 1600, max 10 photos. Accent colour is stored as chosen; `AccentColor::effective()` falls back to `#C2372E` at render time when contrast on white < 4.5. Social links stored as canonical URLs (WhatsApp → `wa.me/<E164>`). Slug not editable (QR codes). QR encodes `/s/{slug}?utm_source=qr`, ECC Q; A5 PDF poster via dompdf with data-URI images. Shop self-edits are not audited (audit = admin actions). Tests run with `memory_limit=512M` (dompdf).
- 2026-12-04: **Phase 2 – services & staff.** Price typed in euros (`Money::parse`), empty = "Prezzo su richiesta", max € 100.000; VAT 22/10/5/4/0; duration 5–480 and buffers 0–120 in 5-min steps; category names unique per shop; deleting a category un-categorises its services. Staff invitations: inactive `shop_members` row, SHA-256-hashed token (constant-time compare), 7-day signed URL `/invito/{member}/{token}`, resend ≤ 1/min (rotates token), ≤ 20 invites/shop/hour; accept requires login + verified + matching email. Members are deactivated, never deleted; the last active owner can't be demoted/deactivated; only members with a login can be owners.
- 2026-12-04: **Phase 2 – hours.** Ranges are local wall-clock, start inclusive/end exclusive, no overnight ranges in MVP, overlaps rejected, 5-min steps in the editor. A member with **no** working-hour rows inherits the shop opening hours; with any rows, days without rows are days off (`EffectiveSchedule::resolve()`). Working hours outside opening hours: warning only (online booking is still limited by opening hours, see 04 §2.3). DST: non-existent local times move forward by the gap; ambiguous local times use the first (summer-time) occurrence. Time off defaults to whole days. Closures are shop-local inclusive dates; holiday suggestions cover the rest of this year + next year, accepted ones = closures with `source=holiday`.
- 2026-12-04: **Phase 2 – onboarding.** "Crea il tuo negozio" at `/gestione/nuovo` (auth+verified, max 5 shops/user/day): draft shop, creator = owner and staff #1 (bookable). Slug = `Str::slug(name)` + `-2`, `-3`… (soft-deleted shops keep theirs; reserved words like `nuovo`, `gestione`, `admin`, `cerca`, `prenota` never used). Wizard `/gestione/{shop}/configurazione?passo=1..8`; progress derived from data (no new column). Publishing requires name + category, full address, opening hours, ≥ 1 active service and ≥ 1 active bookable member (description and branding optional); suspended shops can't publish; unpublish only clears `is_published`. Profile validation rules shared in `App\Actions\Shop\ShopProfileRules` (wizard requires the address).
- 2026-12-04: **Phase 2 – admin shops & impersonation.** Filament shops resource (Super Admins only, not `ShopPolicy`): edit profile, suspend (optional reason) / reactivate to the status held before the suspension, assign owner (verified, non-blocked users; existing membership promoted, else new non-bookable owner row), soft delete/restore; every action audited, no bulk actions. Impersonation: see `02-ARCHITECTURE.md` §3 — virtual owner membership, 60-min fixed TTL, ends on stop/logout/demotion/block, writes audited. `AuditLogger::diff()` ignores attributes whose content didn't change (JSON key order).
- 2026-12-05: **Phase 3 – booking engine.** Slot starts are multiples of `slot_interval_minutes` from local midnight (window starts round up, e.g. 09:10 → 09:15); on spring-forward days non-existent local times are skipped, on fall-back days the repeated 02:xx hour yields distinct UTC slots. Horizon: last bookable local date = today + `booking_horizon_days` (inclusive); lead time applies online only, measured on the service start (not buffers); a past time is reported as `past` only. Online = opening ∩ working hours, active + bookable members assigned to the service (no assigned staff = no online slots). Manual = working hours only, any active member, no lead time/horizon; `overrideAvailability` skips past/closure/working hours/time off, overlap only with an explicit double booking (owner or `manage_all_appointments`), spanning midnight never. "Anyone": fewest active appointments that local day → `sort_order` → id, each candidate in its own transaction. Lock order customer → member → appointment; max future bookings (active, `starts_at > now`, online only) re-checked under the customer lock. Online bookings and customer changes need a verified user; customers may change/cancel while `now <= starts_at − notice` (shop: no limit). Reschedule keeps the appointment's own buffers; shop may resize (5–480, step 5); history row from = to = current status with old/new start. Cancellation only via `CancelAppointment`; `completed`/`no_show` from `starts_at`; no-show counter never below 0. Notes trimmed (customer note ≤ 500, reasons ≤ 255). Loader ≤ 5 queries, each filtered by `shop_id`. Events (`AppointmentBooked/Rescheduled/Cancelled/StatusChanged`) dispatch after commit; no listeners until Phase 5. Real two-connection concurrency tests live in `tests/Concurrency` (DatabaseTruncation).
- 2026-12-05: **Phase 3 – customers & dashboard.** Any active member may view customers, create guests and edit guest contact data; notes need `manage_customers` (≤ 2000 chars, health warning for `is_health` categories). Customers linked to an account show read-only contact data from the user. "Visits" = completed appointments; visit count/last visit are shop-wide, detail history (latest 100) is filtered by `Appointment::visibleTo()`. Soft-deleted customers: hidden/404, "Cliente eliminato" on the dashboard. Dashboard week = Mon–Sun shop-local; booked = pending + confirmed + completed, cancellations and no-shows counted separately.
- 2026-12-05: **Phase 3 – calendar.** FullCalendar 6 free plugins only (core, daygrid, timegrid, interaction, list), lazy-loaded chunk on `/gestione/{shop}/calendario` only. No luxon: the calendar runs as a floating wall clock (`timeZone: 'UTC'`, shop-local times without offset); `App\Domain\Calendar\WallClock` is the only converter (local → UTC via `LocalDateTime` rules); on the two DST nights an event may *look* an hour off in height (shops are closed at 02:00). Events: white card with a stripe in the member's `calendar_color`; status by badge/style (pending amber dashed, confirmed brand, completed emerald, no-show red, cancelled stone strikethrough, hidden by default). Staff without `view_all_calendars` are pinned to their own calendar. No drag between members (free timeGrid has no resource columns): reassign from the detail panel (`AppointmentPolicy::reassign`). Any conflict needs an explicit "conferma comunque"; overlaps need a separate double-booking confirmation (owner or `manage_all_appointments`; always `Gate::allows('doubleBook', [Appointment::class, $shop])`); spanning midnight always refused. Resize snaps to 5 min (5–480). Manual-booking guests are created in the same transaction as the booking. Internal note ≤ 2000 chars, editable by whoever can update the appointment, no history row.
- 2026-12-06: **Phase 4 – discovery.** Home `/`, search `/cerca` (Livewire, `q`/`citta`/`categoria`, 12 per page, ordered by name; text matches shop name, description and active service names; case/accent-insensitive via `utf8mb4_unicode_ci`), category pages `/categorie/{slug}` (same component), public shop page `/s/{slug}` (404 unless active + published + not deleted, same as a missing slug; JSON-LD LocalBusiness; accent colour only on this page). "Prossimo slot libero" = first online "anyone" slot of the shop's shortest bookable service within 7 local days, only for the current results page, cached 60 s per shop. SEO: title/description/canonical (query string dropped, so `utm_source` is never canonical)/Open Graph (cover → logo → `public/images/brand/avanti-og.png`); `/sitemap.xml` (home, search, categories, public shops; cached 1 h) and `/robots.txt` served by Laravel (disallow `/gestione`, `/account`, `/admin`, `/livewire`); `/account/*` and shop pages are `noindex`.
- 2026-12-06: **Phase 4 – booking wizard & my appointments.** Wizard `/prenota/{slug}?servizio=` (service → member or "Chiunque" → 14-day strip up to the horizon + slots → review → confirm); browsing needs no login. Wizard state is `#[Locked]`; a slot is identified only by its UTC start and always re-matched against the engine's slot list. Guests/unverified users keep the selection in session (`booking_flow.pending`, 120 min, used once) through login, registration and verification and land back on the review step (lost if verification is opened in another browser). Booking attempts limited to 10/user/hour. A customer profile created for a failed online booking is force-deleted. Result page is a separate route `/prenota/{slug}/fatto/{ulid}`. Fall-back night shows the repeated hour as "(ora legale)/(ora solare)". My appointments `/account/appuntamenti`: upcoming = active and not started; history newest first, 20 per page. Customer reschedule only while the shop is public and the service active (cancel always, within the notice period); the picker treats the appointment being moved as free (`ignoreAppointmentId` on `Availability::slotsForDay`/`daysWithAvailability`); with "anyone" the current member is kept when free. `.ics` hand-written (RFC 5545, UTC, folding, UID `{ulid}@avanti`).
- 2026-12-06: **Phase 4 – account & GDPR.** Favourites `/account/preferiti` (no-longer-public shops listed separately, still removable); only public shops can be added. Notification preferences stay in the profile (reminders + marketing consent, appended consent rows). `/account/privacy`: JSON export (password re-entered, 3/hour) and deletion (password + typing `ELIMINA`, 5 attempts/hour). Export excludes the shops' own records (customer `notes`, `internal_note`, `no_show_count`). Deletion refused while the user is the last active owner of a non-deleted shop. On deletion: memberships become inactive staff rows without login (`display_name` kept); user anonymised ("Utente eliminato", `deleted-{id}@anonymised.invalid` frees the email, phone/verification/password reset) and soft-deleted; consents kept unchanged incl. IP/user agent (legal proof); every linked customer profile unlinked and anonymised ("Cliente eliminato", contact data and the shop's private `notes` cleared, `no_show_count` kept, not soft-deleted); appointments kept with snapshots, `customer_note` cleared; future active ones cancelled as `cancelled_by_customer` bypassing the notice period (history + `AppointmentCancelled`), already-started ones left to the shop; favourites, reset tokens and sessions deleted; one `account.deleted` audit row with counts only.
- 2026-12-06: **Demo data.** Seeder adds `utente@avanti.test` (plain customer). Never use `--env=testing` for artisan DB commands (no `.env.testing`: it wipes the dev DB `avanti`; happened once, restored from the MySQL binlog).
- 2026-12-04: **Phase 5 – notifications.** Appointment e-mails are queued notifications sent by a listener on the Phase 3 booking events (after commit); the appointment is re-read when the worker sends, so stale mails are dropped. Routing (`AppointmentNotifier`): online booking → customer + shop (owners + assigned member); manual booking → customer only; pending → confirmed → customer; reschedule/cancel → the other party; a pure resize, completed/no-show and appointments already started → nothing. Guests get mail on their own e-mail (on-demand route); deleted, blocked, anonymised or soft-deleted customers never. Branded Markdown theme `avanti` in `resources/views/vendor/mail` (logo, cream background, Italian footer stating why the mail was sent); staff invitation uses the same layout.
- 2026-12-04: **Phase 5 – scheduler.** Cron `* * * * * php artisan schedule:run` + one `queue:work`. `avanti:send-reminders` every 15 min: confirmed appointments starting within 24 h, booked ≥ 24 h before the start, customer reachable and `notify_reminders` on (guests with an e-mail always); each row claimed atomically via `reminder_sent_at` (at most once). A confirmation or a move to a new start inside the 24 h window sets `reminder_sent_at` (the customer just got the details, no reminder follows); a move made earlier clears it. `avanti:auto-complete` hourly: confirmed → completed once `ends_at + auto_complete_after_hours` has passed (null = off; pending untouched). `avanti:holiday-reminders` on 1 December 09:00 Rome: owners of active shops get next year's holidays not yet accepted as closures.
- 2026-12-04: **Phase 5 – admin & polish.** Admin home KPIs cached 5 min, no polling. Filament users resource: list/view, block/unblock, resend verification, GDPR delete (same `DeleteAccount` action); every action audited, no bulk actions, no editing. Standalone Italian error pages (403/404/419/429/500/503) that don't depend on Vite/DB. A11y: form borders stone-500 (contrast ≥ 3:1), 44 px touch targets on phones, `x-ui.empty-state` with a next action, wizard focus moves to the new step heading; static HTML audit in `tests/Feature/Ui/AccessibilityTest.php`. Demo data: `php artisan db:seed --class=DemoSeeder` (not in `DatabaseSeeder`), 3 shops (Milano barber, Bologna beauty centre with manual approval, Roma physiotherapy), logins `*@demo.avanti.test` / `password`, idempotent, rebuilds appointments around "now", sends no mail.
- 2026-12-04: **Phase 5 – review fixes.** Manual bookings from the calendar no longer run inside an outer transaction (it let two concurrent bookings of the same slot both succeed): a guest created for the booking is created first and force-deleted if the booking fails (supersedes "guests are created in the same transaction as the booking", Phase 3 calendar). User-supplied text in e-mails (names, notes, reasons, shop name) goes through `App\Support\MailText::inline`: newlines collapsed and Markdown punctuation as numeric character references, so it never becomes links, images or headings. The customer reschedule picker uses the appointment's own duration and buffers, like `RescheduleAppointment`. Holiday reminder lists both names when two holidays share a date.
- 2026-12-04: **Seeders reorganised.** `DatabaseSeeder` = production-safe defaults only: `CategorySeeder` + `SuperAdminSeeder` (idempotent; config `avanti.super_admin` from `AVANTI_ADMIN_*`; local password fallback `password`, refused in production, where 12+ characters are required; an existing account is only promoted, never re-passworded or unblocked). The `cliente@`/`utente@avanti.test` accounts are gone. `DemoSeeder` (local only) = 2 customers without a shop (`giulia.bianchi@`, `luca.verdi@demo.avanti.test`) + 2 owners with one published shop each (barber auto-confirm, beauty centre manual approval), owner as the only member, 2 guests per shop, bookings Monday of this week → Sunday of next week, next holiday as a closure; replaces the earlier 3-shop demo.
- 2026-12-04: **Post-MVP priorities (Fonzi).** Order: 1) maps, 2) inventory & product sales, 3) customer analytics (new: most frequent/valuable customers, lapsed customers, new vs returning, no-show rate, busiest times), then deployment, PWA, POS & sales reports, plans, … (`docs/05-ROADMAP.md`). Inventory will be a paid feature but is **on by default** until plans exist: it sits behind a per-shop feature switch that plan gating will control later. The pilot waits for deployment (item 4).
- 2026-12-04: **Switching between customer and shop (AccountArea).** Users with a shop move between two sides: the customer area and each shop's management. Shop area has an account menu (sidebar bottom / mobile top bar): "Area clienti", the user's shops (current marked), profile, logout; its logo goes to the shop overview, no longer to the public home. The last side used is remembered on the device in the encrypted cookie `avanti_area` (shop slug on page views of a shop the user is a member of, not while impersonating; "cliente" after `/account/area-clienti`); it only chooses a landing page and is re-checked against current memberships. After login: `url.intended` (e.g. a booking in progress) → remembered side → the only shop → home.
