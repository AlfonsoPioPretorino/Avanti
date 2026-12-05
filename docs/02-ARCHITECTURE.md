# Avanti – Architecture & Tech Stack

> Last updated: 2026-12-02. Decisions here are binding for Claude Code; propose changes in `context.md` → Decisions log first.

## 1. Stack

| Layer | Choice | Why |
|---|---|---|
| Language | **PHP 8.4+** | Fonzi's strongest language. |
| Framework | **Laravel (latest stable)** | Batteries included: auth, queues, notifications, i18n, scheduler. |
| UI (customer + shop) | **Blade + Livewire (latest stable) + Alpine.js** | Server-rendered, no SPA, light on a 1 GB VPS, all PHP. |
| Styling | **Tailwind CSS** (built with Vite at build time only) | Fast, consistent design tokens from the brand. |
| Calendar widget | **FullCalendar** (standard/free plugins) wrapped in a Livewire component | Mature drag & drop calendar. |
| Super Admin panel | **Filament (latest stable)** at `/admin` | CRUD + dashboards with little code. |
| Database | **MySQL 8** | Requested; well supported; `SELECT … FOR UPDATE` for booking locks. |
| Queue | `database` driver | No Redis needed on a small VPS. |
| Cache / sessions | `database` (or `file`) | Same reason. |
| Mail | `log` driver in dev + **Mailpit** locally; real provider later (placeholder). The app is live on the VPS without one yet (2026-12-05) | Deferred decision, one of the last tasks. |
| Auth scaffolding | **Laravel Breeze (Livewire stack)** or Fortify + own views | Email/password, verification, reset. |
| Roles/permissions | Own small implementation on `shop_members` (role + JSON permissions) + Policies | Roles are per-shop; packages like spatie/permission are global-first and add weight. |
| Images | `intervention/image` for resizing, stored on `public` disk | Logos, covers, gallery, staff photos. |
| QR code | `simplesoftwareio/simple-qrcode` (or `endroid/qr-code`) | PNG/SVG generation. |
| PDF (QR poster) | `barryvdh/laravel-dompdf` | A5 printable poster. |
| Testing | **Pest** + Laravel testing helpers; Livewire testing | Fast to write. |
| Code quality | Laravel Pint, Larastan (level 6+) | Consistency, early bugs. |
| CI | GitHub Actions (private repo) | Tests + Pint + Larastan on every PR. |
| Local dev | Laravel Sail (Docker) **or** Herd/Valet + local MySQL | Fonzi's choice. |

Before installing, Claude Code must check the latest stable versions and their compatibility (Laravel ↔ Livewire ↔ Filament ↔ PHP).

## 2. Application areas & routing

| Area | URL prefix | Guard / middleware | Layout |
|---|---|---|---|
| Public & customer | `/`, `/cerca`, `/s/{slug}`, `/prenota/…`, `/account/…` | `web`, `auth`+`verified` for booking & account | `layouts.public` |
| Shop dashboard | `/gestione/{shop:slug}/…` | `auth`, `verified`, `shop.member` (resolves tenant), Policies | `layouts.shop` |
| Super Admin | `/admin` | Filament panel, `is_super_admin` | Filament |

Route names in English (`shop.calendar.index`), URL segments in Italian for users (`/gestione`, `/prenota`).

## 3. Multi-tenancy (single database)

- Every tenant-owned table has a `shop_id` column (indexed, FK).
- A `CurrentShop` service (singleton per request) is set by the `shop.member` middleware from the route parameter,
  after verifying the authenticated user has an active membership (or is Super Admin impersonating).
- Tenant-owned models use a `BelongsToShop` trait that:
  - adds a global scope `where shop_id = CurrentShop::id()` **when a current shop is set**;
  - fills `shop_id` automatically on create;
  - throws if a model is created without a shop in a shop context.
- Customer-facing queries (public page, booking) explicitly scope by the shop being viewed — never rely on the
  global scope in public controllers.
- **Policies** on every model check both membership and permission. Livewire components must re-authorise in
  every action (never trust IDs coming from the client).
- **Impersonation** (Super Admin support access): session-based, one shop at a time, 60 min fixed TTL, started from Filament. The admin gets an in-memory "virtual owner" membership for that shop only (never persisted); other shops stay 404. Every Eloquent write during an impersonated request is audited (`impersonation.record_*`, with `impersonated_shop_id`); a banner in the shop layout ends it.
- Tests: a dedicated `TenantIsolationTest` suite tries to read/update other shops' data through every route and
  Livewire action and expects 403/404.

## 4. Time & locale

- `config/app.php`: `timezone = 'UTC'`, `locale = 'it'`, `fallback_locale = 'it'`, Faker `it_IT`.
- **Store** all instants as UTC `DATETIME` (`starts_at`, `ends_at`). **Store** recurring local rules
  (opening hours, working hours) as local wall-clock `TIME` + `day_of_week` interpreted in the shop's
  `timezone` (default `Europe/Rome`).
- Convert with Carbon (`->setTimezone($shop->timezone)`) only at the edges (UI, emails, .ics).
- Formatting helpers: dates `dd/MM/yyyy`, 24h time, money `€ 1.234,56` (store money as **integer cents**),
  week starts Monday. Use `Carbon::setLocale('it')` and PHP `NumberFormatter('it_IT')`.
- Phone numbers: store E.164 (`+393331234567`), validate with `propaganistas/laravel-phone`, default region IT.

## 5. Folder structure (inside the Laravel app)

```
app/
  Actions/            # single-purpose use cases, e.g. Booking/CreateAppointment.php
  Domain/
    Booking/          # SlotFinder, AvailabilityResolver, value objects (TimeRange, Slot)
    Tenancy/          # CurrentShop, BelongsToShop trait, middleware
  Enums/              # AppointmentStatus, ShopRole, StaffPermission, ...
  Http/Controllers/   # thin; prefer Livewire components for interactive pages
  Livewire/
    Public/           # Search, ShopPage, Booking/Wizard
    Account/          # MyAppointments, Profile
    Shop/             # Calendar, Services, Staff, Customers, Settings, Onboarding
  Models/
  Notifications/
  Policies/
  Support/            # Formatting helpers, ItalianHolidays, Ics generator
  Filament/           # Admin resources
lang/it/              # all strings (php files + it.json)
resources/views/      # Blade layouts & components (x-ui.button, ...)
tests/
  Unit/Booking/       # slot engine, DST
  Feature/            # flows, policies, tenancy
```

Conventions: business logic lives in `Actions` and `Domain`, not in Livewire components or controllers.

## 6. Background jobs & scheduler
- `php artisan schedule:run` every minute (cron) and one `queue:work` process (supervisor) — later on the VPS.
- Scheduled tasks: send 24h reminders (every 15 min, idempotent via `reminder_sent_at`), mark past
  `confirmed` appointments as `completed` after end + 12h (shop setting, optional), prune old notifications,
  generate next year's holiday suggestions (yearly), low-stock digest to owners (`avanti:low-stock-digest`, daily
  08:00 Rome, only shops with the inventory feature and something low), prune pilot feedback reports older than
  180 days (`model:prune`, daily).
- Every request gets a request ID (`X-Request-Id` header, `request_id` in every log line), see `10-PILOT-FEEDBACK.md` §6.

## 7. Security checklist
- Policies for every model; `authorize()` in every Livewire action.
- Mass-assignment protection (`$fillable`), Form Requests / Livewire validation rules.
- Rate limiting: login, register, password reset, booking creation (per user, e.g. 10/hour).
- Uploaded images: validate mime + size (≤ 5 MB), re-encode, strip EXIF, random file names.
- Impersonation and admin actions written to `audit_logs`.
- `.env` never committed; `APP_DEBUG=false` outside local.

## 8. Future-proofing hooks (do not build yet, but don't block)
- `shops.plan_code` (default `free`) + a `Features` service with `Features::for($shop)->enabled('sms')`
  returning hard-coded MVP values → later backed by plans/subscriptions. `inventory` is already **on** for the
  `free` plan (paid later); gated routes use the `shop.feature:{feature}` middleware (404 when off, also re-run on
  Livewire updates), and the feature's policies deny every ability when off. Unknown plans enable nothing.
- Notifications via channels → add SMS/WhatsApp/WebPush later.
- ~~`shops.latitude/longitude` nullable → maps & "near me" later.~~ Built: see §9.
- Translation files → English later.
- PWA manifest/service worker later (icons already in `branding/avanti-logo/png`).

## 9. Maps & geocoding
- **Geocoder** behind `App\Domain\Geo\Geocoder` (bound in `AppServiceProvider` from `config/geo.php`):
  `NominatimGeocoder` (OSM Nominatim, Laravel Http client) or `NullGeocoder` (`GEOCODER=null`, used by tests).
  Nominatim policy: ≤ 1 request/s app-wide (`RequestThrottle`, RateLimiter on the cache store, waits ≤ 1.5 s),
  User-Agent `Avanti/1.0` + optional `NOMINATIM_CONTACT` (site URL or role mailbox, never a personal address),
  results limited to Italy, no bulk geocoding.
- **Shop pin**: `Domain\Geo\ShopLocation` hooks the Shop model's `saving`/`saved` events, so every path (settings,
  onboarding, admin, seeders) is covered: an address change without explicit coordinates clears the pin and queues
  `App\Jobs\GeocodeShop` (database queue, after commit). The job skips stale addresses (fingerprint) and manual pins,
  retries temporary failures (60 s, 10 min) and never throws, so saving never breaks. Owners can place/drag the pin
  in Impostazioni → Profilo (`UpdateShopLocation`), or recompute it from the address.
- **Near search**: Haversine in SQL (`Domain\Geo\Distance::within`) behind a bounding-box prefilter on the indexed
  lat/lng; sorted by distance, labelled "a 2,3 km". Origin = browser position (opt-in, rounded to 3 decimals, kept only
  in the Livewire component state, never in URL/session/DB/logs) or a typed city geocoded once and cached 30 days
  (`CityLocator`; on failure the search falls back to the city-name filter).
- **Maps in the browser**: Leaflet (npm, bundled by Vite into a lazy `map.js` chunk, ~44 kB gzip), OSM standard tiles
  with attribution; tile URL/attribution configurable (`MAP_TILES_URL`, `MAP_TILES_ATTRIBUTION`). On the public page
  the map loads only when scrolled into view. For real traffic, OSM's tile policy asks for a dedicated tile provider:
  switch `MAP_TILES_URL` before launch.
