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

