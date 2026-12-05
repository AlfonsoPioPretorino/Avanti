# Avanti – Product Specification (MVP)

> Status: approved for build · Last updated: 2026-12-02
> Source of truth for *what* we build. For *how*, see `02-ARCHITECTURE.md`, `03-DATA-MODEL.md`, `04-BOOKING-ENGINE.md`.
> Background and long-term vision: `../context.md`.

## 1. Vision

Avanti ("Avanti il prossimo!") is a web platform where customers in Italy find local businesses that work by
appointment (barbers, hair & beauty salons, medical and dental practices, physiotherapists, …) and book them
online. Businesses get a simple calendar to manage services, staff and appointments.

The product is **generic by design**: no category gets special logic in the MVP. Each shop personalises its own
public page (logo, cover, accent colour, social links).

Tone: warm, simple, trustworthy. UI in Italian ("tu" with customers, slightly more formal with shops).

## 2. Users and roles

| Role | Who | MVP capabilities |
|---|---|---|
| **Super Admin** | Platform staff (Fonzi) | Manage shops, owners, users; view basic KPIs; audit log; impersonate a shop (logged). |
| **Shop Owner** | Business owner | Everything in their shop: profile, branding, hours, closures, services, staff, calendar, customers, QR code. |
| **Shop Staff** | Employee of a shop | See and manage their own calendar; permissions toggled by the owner (see 2.1). |
| **Customer** | End user | Register, search shops, book / reschedule / cancel, favourites, profile & data export/deletion. |

A single user account can hold several roles (e.g. a barber who is also a customer elsewhere). Roles on a shop are
held through **shop memberships**; Super Admin is a platform-level flag.

### 2.1 Staff permissions (owner-configurable, MVP set)
- `view_all_calendars` – see colleagues' calendars (default: off)
- `manage_all_appointments` – create/move/cancel colleagues' appointments (default: off)
- `manage_customers` – edit customer notes (default: on)
- `manage_services` – edit services and prices (default: off)

## 3. MVP scope

### In scope (Phase 1–4, see `05-ROADMAP.md`)
1. **Auth:** email + password registration, email verification, password reset, logout. Required to book.
2. **Customer area:** search, shop page, booking flow, my appointments, favourites, profile, GDPR export/delete.
3. **Shop dashboard:** onboarding wizard, profile & branding, opening hours, closures (with Italian holidays
   suggested), services, staff with working hours/breaks/time off, calendar (day/week, per staff or combined,
   drag & drop), manual bookings, appointment statuses, cancellation policy, customer list (CRM-lite), printable QR code.
4. **Notifications (email only):** booking confirmation, change, cancellation, reminder (24h before).
   Email transport is a **placeholder** in the MVP (log driver / local Mailpit); real provider later.
5. **Super Admin:** Filament panel to manage shops, users, categories; basic KPIs; audit log; impersonation.
6. **i18n:** Italian only, but every string goes through Laravel translation files.

### Explicitly out of scope (later phases)
- Payments of any kind (deposits, prepayment, subscriptions) and plans/feature gating UI.
  *(The data model keeps a `plan` hook so it can be added without migrations of core tables — see 03.)*
- SMS / WhatsApp / push notifications; PWA install.
- Google / Apple login.
- Maps, geolocation and "near me" (MVP search = text + city + category). *(Built post-MVP on 2026-12-04, Later #1: see §4.2/§4.3.)*
- Point of sale (till) and sales reports. *(Inventory & basic product sales were added post-MVP, see §4.7.)*
- Waiting list.
- Multiple locations per shop, custom domains/subdomains.
- Languages other than Italian.
- Deployment / production hosting setup (target: small IONOS VPS). *(Done after the MVP: already live on the VPS, date to confirm.)*
- Real email provider (placeholder driver only). *(Still missing in production.)*
- Map view of search results and shop ratings. *(Built post-MVP as Phase 6 and Phase 7: `08-MAP-SEARCH.md`,
  `09-RATINGS.md`.)*

## 4. Functional requirements

### 4.1 Authentication
- Register with first name, last name, email, phone (+39 default), password; accept Terms + Privacy (required,
  stored as separate timestamped consents); marketing consent optional and unticked.
- Email must be verified before the first booking.
- Login, logout, "forgot password", change password, change email (re-verify).
- Shop owners register as normal users, then create a shop through the onboarding wizard.
- Rate-limit login, register and password-reset endpoints.

### 4.2 Shop discovery (customer)
- **Search page** `/cerca`: free-text (shop name, service name), city, category filter. Results show logo, name,
  category, city, short description, "prossimo slot libero" (next free slot, best effort).
  *Post-MVP:* "Vicino a me" (browser position, opt-in, never stored) or a typed city + radius (`?raggio=5|10|25|50` km):
  only located shops within the radius, nearest first, with "a 2,3 km".
  *Built (Phase 6, `08-MAP-SEARCH.md`):* map of the results (desktop list + map, phone "Lista / Mappa"), clustered
  pins with a card and "Prenota", "Cerca in quest'area". *Built (Phase 7, `09-RATINGS.md`):* stars on result
  cards and a "Più votati" sort.
- **Category pages** `/categorie/{slug}` and **city pages** `/{city}` are nice-to-have (SEO) – Phase 4.
- Only shops with `status = active` and `is_published = true` appear.

### 4.3 Shop public page `/s/{shop-slug}`
- Cover image, logo, name, category, description, address (text), phone, email, social links (Instagram,
  Facebook, TikTok, WhatsApp link, website), opening hours, photo gallery (max 10 in MVP), services grouped by
  service category with duration and price, staff list (photo, name, role).
  *Post-MVP:* map "Dove siamo" (OpenStreetMap + Leaflet) with directions, when the shop has a pin.
  *Built (Phase 7, `09-RATINGS.md`):* "Valutazioni" section: verified ratings (1–5 stars + optional text, stars
  only for health categories), average shown from 3 ratings, otherwise "Nuovo su Avanti"; owner replies.
- Accent colour from shop branding applied to buttons/headers of this page only (with contrast check; fall back
  to Avanti terracotta `#C2372E` if contrast is insufficient).
- "Prenota" CTA → booking flow. Favourite toggle (heart). Logged-in users see their bookable favourites
  (latest 6, "Prenota" on each, link to all) on the home page under the search box.
- The **QR code** encodes this URL with `?utm_source=qr`.

### 4.4 Booking flow (customer)
1. Choose **service** (one service per booking in MVP).
2. Choose **staff** or "Chiunque" (anyone available).
3. Choose **day** (calendar strip, next N days per shop setting, default 60) and **slot** (computed, see `04-BOOKING-ENGINE.md`).
4. **Review** & optional note to the shop (max 500 chars; for health categories show the warning "Non inserire
   informazioni sanitarie o cliniche"). Confirm.
5. Result: appointment created as `confirmed` (or `pending` if the shop enabled manual approval). Email sent.
   "Aggiungi al calendario" (.ics download).

Rules:
- Must be logged in and verified; if not, the chosen slot is kept in session through login/registration.
- A slot is re-validated atomically at confirmation; if taken, show a friendly message and refresh slots.
- Limit: a customer can hold at most N future appointments per shop (shop setting, default 3).

### 4.5 My appointments (customer)
- Upcoming and past lists. Detail page with shop, service, staff, time, status, price.
- **Reschedule** and **cancel** allowed only until `cancellation_notice_hours` before start (shop setting, default 24).
  After that, show the shop's phone to call. A **request not confirmed yet** (pending) can always be cancelled
  ("Annulla richiesta") until it starts.
- The booking wizard has an "Indietro" button on every step after the first, and the browser Back button goes to
  the previous step (each step is a browser history entry).
- Download .ics.

### 4.6 Shop onboarding wizard
Steps: business basics (name, category, description) → address & contacts → opening hours → first service(s)
→ staff (owner is staff #1 by default) → branding (logo, cover, colour) → publish.
Optional Italian business fields: Ragione sociale, Partita IVA, Codice Fiscale, PEC, Codice SDI (validated format).

### 4.7 Shop dashboard
- **Home:** today's appointments (first 8, then "Vedi tutti nel calendario"), next appointment, counts for the
  week, quick "Nuovo appuntamento".
- **Requests to confirm** (shops with manual approval): compact banner on the home and the calendar (first 3
  requests with a quick "Conferma", "Vedi tutte (N)", collapsible when longer, state remembered on the device) and
  a page "Richieste da confermare" `/gestione/{shop}/richieste` in the navigation with the count as badge:
  20 per page, soonest first, filters member / period (all, today, this week), per row "Conferma" and "Rifiuta"
  (= cancelled by the shop, optional reason sent to the customer), "Conferma selezionate" for the ticked rows
  of the page (each checked and confirmed on its own, one summary message) and "Rifiuta selezionate" (one optional
  reason for all, same per-row checks). Lists never load unbounded rows.
- **Appointments during an absence or a closure:** an upcoming appointment overlapping its collaborator's time off
  or a shop closure added **after** it was booked is flagged until it is moved or cancelled: a warning right when
  the absence / closure is saved, a red banner on every shop page (first 5, each opening the appointment in the
  calendar), a red outline on the calendar card. Next 90 days only.
- **Calendar:** day and week views (month = list view), per staff column or combined; drag & drop to move,
  resize to change duration; click empty slot → manual booking; colour by status. Live: the open calendar checks
  every 20 s (tab visible) for changes and refetches, announcing new bookings. In the combined view every
  member's absence is a light strip "{name} assente" in their colour; a single member's view shades it.
  **Team view** ("Team" next to Giorno / Settimana / Mese, members who see every calendar, shops with 2+
  bookable members): one day, one column per member (photo or initial above the name) with their own working hours shaded, closures in every
  column and each absence in its member's column; dropping a card on another column reassigns it (same checks
  as the detail panel). Chosen view remembered per device.
  Library: FullCalendar (free/standard plugins only; the resource view needs premium, so the team view draws
  each member on a placeholder date of the free `timeGrid`, see `resources/js/calendar-team.js`).
- **Manual booking:** pick existing customer or create a **guest customer** (name + phone/email, no account).
  Shop may override availability (book outside hours) with an explicit warning.
- **Appointment actions:** confirm (if pending), complete, no-show, cancel (with reason), reschedule, edit note.
  Every change recorded in status history.
- **Services:** CRUD, service categories, duration (5-min steps), price (EUR, IVA included, IVA rate default 22%),
  buffer before/after, staff who can perform it, active toggle, sort order.
- **Staff:** invite by email (creates membership; user registers or links existing account), role (owner/staff),
  permissions, weekly working hours with breaks, time off (date ranges), services they perform, photo,
  calendar colour. Owner can also add a "staff without login" (a resource, e.g. a chair or a part-timer).
- **Hours & closures:** weekly opening hours (multiple ranges per day), closures (date range + reason, whole days or
  only a time range on each of those days, e.g. closed 14:00–16:00).
  Italian public holidays suggested each year (one-click accept/override).
- **Customers:** list with search, detail with visit history, no-show count, private notes (with health warning).
- **Statistiche** `/gestione/{shop}/statistiche` (owners only; sidebar on desktop, link on the home on every
  screen): period last 30 / 90 days / 12 months or custom (local days, ≤ 366, not after today), optional member
  filter. A **visit** = a completed appointment starting in the period; only visits count for value, customers,
  frequency, busiest times and services. Tiles: visits; revenue (snapshotted prices, VAT incl.; "price on request"
  visits add nothing); average ticket (revenue / priced visits); customers, split **new** (first visit ever at the
  shop is in the period) / **returning**; frequency (visits per customer, and average days between visits for
  customers with ≥ 2 visits: (last − first) / (visits − 1), averaged); **no-show rate** = no-shows / (completed +
  no-shows) in the period (cancellations excluded). Lists: top 10 customers by visits and by value; visits per local
  weekday and start hour (shop timezone, DST-correct) as CSS bars; top 10 services. **"Clienti da richiamare"**:
  customers whose last visit is more than 30 / 60 (default) / 90 / 180 days ago with no upcoming pending/confirmed
  appointment, most valuable first (first 20 + total), shop-wide (ignores period and member). Names link to the
  customer page; no export. Empty states for a period without visits and for no lapsed customers. Cached 10 minutes.
- **Inventory & product sales** (post-MVP, roadmap "Later" 2; paid feature later, **on by default** until plans
  exist, behind the per-shop `inventory` feature switch): "Magazzino" `/gestione/{shop}/magazzino` with products
  (name, category, SKU, barcode, purchase cost, price incl. IVA + IVA rate, stock, low-stock threshold, on sale
  toggle), search and "solo scorte basse" filter; product page (owners) with "Registra carico" (goods received,
  optional unit cost), "Rettifica giacenza" (recount with a reason) and the stock movement history (load, sale,
  adjustment, return). "Vendite" `/gestione/{shop}/vendite`: record a sale (products picked from a list or by
  typing/scanning a SKU/barcode, optional customer and appointment of the same shop, payment method as a label,
  note; no payment processing), sales list (owners all, staff their own) and sale detail with returns per line
  (owners). Stock never goes below zero: selling more than the stock is refused. Low stock: alert on the home and
  the product list, daily e-mail digest to the owners (08:00) while something is low. Staff can sell and see
  prices/stock but never purchase costs; only owners manage products and stock. The appointment panel links to
  "Registra una vendita di prodotti" prefilled with the appointment and its customer. Not built yet: till, receipts,
  reports (roadmap "Later" 6).
- **Settings:** booking settings (auto-confirm vs manual approval, cancellation notice, booking horizon days,
  minimum lead time minutes, slot granularity 5/10/15/30 min, max future bookings per customer), branding,
  social links, business data, QR code (PNG/SVG/PDF A5 poster led by the shop: its accent colour, logo or monogram, name, category and city, big QR,
  "Prenota il tuo appuntamento"; Avanti's logo only in a small footer).

### 4.8 Notifications (email, MVP)
| Event | To | Template |
|---|---|---|
| Appointment booked (confirmed) | Customer, shop (owner + assigned staff) | `appointment.confirmed` |
| Appointment pending approval | Customer, shop | `appointment.pending` |
| Rescheduled | Customer / shop (the other party) | `appointment.rescheduled` |
| Cancelled | The other party | `appointment.cancelled` |
| Reminder 24h before | Customer | `appointment.reminder` |
| Staff invitation | Invitee | `staff.invitation` |
| *Built (Phase 7):* rating invitation (day after a visit) / owner replied | Customer | `rating.invitation`, `rating.replied` |

All notifications go through Laravel Notifications (queued) so SMS/WhatsApp/push channels can be added later.
Customer notification preferences: reminders on/off; marketing (opt-in) not used in MVP.

### 4.9 Super Admin (Filament at `/admin`)
- Shops: list/filter, view, edit, suspend/reactivate, delete (soft), assign owner, impersonate (logged).
- Users: list, view, block, delete (GDPR), resend verification.
- Categories: CRUD (name, slug, icon, `is_health` flag that enables health-data warnings).
- KPIs: shops (active/total), customers, appointments this week/month, no-show rate.
- Audit log: who, what, when, target, IP.
- *Built (Phase 7):* ratings moderation: reported reviews, hide/restore with a reason (audited).

### 4.10 GDPR (MVP)
- Separate, timestamped consents (terms, privacy, marketing) with document version.
- Customer can export their data (JSON download) and delete their account (anonymise appointments, keep shop
  records with "Cliente eliminato"). *Built (Phase 7):* the user's ratings, owner replies and reports are deleted.
- Minimal data collection; no clinical data; warnings for `is_health` categories.
- Cookie banner only if non-essential cookies are added (none in MVP).

## 5. Non-functional requirements
- **Performance:** must run on 1 vCPU / 1 GB RAM. Server-rendered pages, minimal JS, no Node at runtime;
  queues on the `database` driver; cache on `file`/`database`.
- **Security:** strict tenant isolation (see 02), authorisation via Policies, CSRF, rate limits, hashed passwords,
  signed URLs for invitations, no secrets in repo.
- **Correctness:** no double booking under concurrency; correct DST handling (Europe/Rome).
- **Accessibility:** WCAG 2.1 AA on customer pages (contrast, keyboard, labels).
- **Responsive:** mobile-first for customer pages; shop dashboard usable on tablet and desktop, readable on phone.
- **Quality:** automated tests (Pest) for booking engine, tenancy, policies; CI on GitHub Actions.

## 6. Success criteria for MVP
- A shop can sign up, configure itself and publish in under 15 minutes without help.
- A customer can find a shop and book in under 1 minute on a phone.
- Zero double bookings in concurrency tests; all DST tests green.
- One real pilot shop using it for 2 weeks.

## 7. Open questions (to revisit)
- Domain name and production email provider.
- Plans/pricing and when to introduce payments (Stripe is the likely choice: cards + SEPA).
- Whether customers may book multiple services in a single visit (Phase 5+).
