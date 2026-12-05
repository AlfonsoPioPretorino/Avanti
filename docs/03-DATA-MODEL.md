# Avanti – Data Model (MVP)

> MySQL 8, `utf8mb4_unicode_ci`. All tables have `id` (bigint unsigned, auto-increment) and `created_at`/`updated_at`
> unless noted. Times: `*_at` = UTC DATETIME; `TIME` columns = shop local wall-clock. Money = integer cents.
> 🏷 = tenant-owned (has `shop_id`, uses `BelongsToShop`).
> Public-facing identifiers use `ulid` columns (never expose sequential IDs in URLs for appointments/customers).

## Entity overview

```
User ─┬─< ShopMember >─ Shop ─┬─< OpeningHour
      │                       ├─< Closure
      │                       ├─< ServiceCategory ─< Service >─< StaffService >─ ShopMember
      │                       ├─< ShopPhoto
      │                       ├─< Customer (per-shop profile, optional user_id)
      │                       ├─< Appointment ─< AppointmentStatusChange
      │                       ├─< Product ─< StockMovement
      │                       └─< Sale ─< SaleItem (>─ Product; Sale >─ Customer?, Appointment?, ShopMember?)
      ├─< Consent
      ├─< Favourite >─ Shop
      └─< AuditLog (as actor)
ShopMember ─< WorkingHour, ─< TimeOff
Category ─< Shop
```

## Tables

### users
| column | type | notes |
|---|---|---|
| first_name, last_name | string | |
| email | string unique | |
| email_verified_at | datetime null | |
| phone | string(20) null | E.164 |
| avatar_path | string null | profile picture on the `public` disk (`avatars/{random}.webp`, 512×512); not fillable, set by `UpdateAvatar`; cleared + file deleted on GDPR deletion |
| password | string | |
| is_super_admin | bool default false | |
| locale | string(5) default `it` | |
| notify_reminders | bool default true | |
| blocked_at | datetime null | |
| remember_token, deleted_at | | soft delete; GDPR deletion anonymises |

### consents
`user_id`, `type` enum(`terms`,`privacy`,`marketing`), `granted` bool, `document_version` string, `ip` string,
`user_agent` string, `created_at`. Append-only (a withdrawal is a new row with `granted=false`).
`document_version` comes from `config/avanti.php` → `legal.terms_version` / `privacy_version` / `marketing_version`.

### categories
`name`, `slug` unique, `icon` string null, `is_health` bool default false, `sort_order` int.
Seed: Barbiere, Parrucchiere, Centro estetico, Unghie, Medico, Dentista, Fisioterapista, Psicologo, Veterinario, Altro.

### shops
| column | type | notes |
|---|---|---|
| ulid | ulid unique | |
| category_id | FK | |
| name | string | |
| slug | string unique | used in `/s/{slug}` and `/gestione/{slug}` |
| description | text null | |
| status | enum `draft`,`active`,`suspended` | |
| is_published | bool | visible in search |
| address_line, postal_code, city, province (2 chars), country (`IT`) | string | |
| latitude, longitude | decimal(10,7) null | map pin (WGS 84); index (`latitude`, `longitude`) for the "near me" bounding box. Cleared and re-geocoded (queued) when the address changes |
| location_source | enum `geocoded`,`manual` null | where the pin comes from (`LocationSource`); a `manual` pin is never overwritten by the geocoder. Not fillable |
| phone, email, website | string null | |
| social_links | json null | `{instagram, facebook, tiktok, whatsapp}` |
| logo_path, cover_path | string null | |
| accent_color | char(7) null | hex |
| timezone | string default `Europe/Rome` | |
| legal_name (Ragione sociale), vat_number (P.IVA, 11 digits), tax_code (CF), pec, sdi_code (7 chars) | string null | validated formats |
| booking_settings | json | see below |
| plan_code | string default `free` | future subscriptions hook |
| deleted_at | | soft delete |

`booking_settings` (cast to a DTO with defaults): `auto_confirm` (true), `cancellation_notice_hours` (24),
`booking_horizon_days` (60), `min_lead_time_minutes` (60), `slot_interval_minutes` (15),
`max_future_bookings_per_customer` (3), `auto_complete_after_hours` (12, null = off).

### shop_members 🏷
`shop_id`, `user_id` null (null = staff without login), `display_name`, `role` enum(`owner`,`staff`),
`permissions` json (list of StaffPermission), `photo_path` null (set by the owner; when null the linked user's `avatar_path` is shown), `calendar_color` char(7),
`is_bookable` bool default true, `is_active` bool, `sort_order`, `invited_email` null, `invitation_token` null,
`invitation_accepted_at` null. Unique (`shop_id`,`user_id`).

### opening_hours 🏷
`shop_id`, `day_of_week` tinyint (1=Mon … 7=Sun, ISO), `opens_at` TIME, `closes_at` TIME.
Multiple rows per day allowed (e.g. 09:00–13:00, 15:00–19:30). No row = closed.

### working_hours 🏷
`shop_id`, `shop_member_id`, `day_of_week`, `starts_at` TIME, `ends_at` TIME. Multiple rows per day (breaks = gaps).
If a member has **no** working hours at all, they inherit the shop opening hours.

### time_offs 🏷
`shop_id`, `shop_member_id`, `starts_at` datetime UTC, `ends_at` datetime UTC, `reason` string null.

### closures 🏷
`shop_id`, `starts_on` date, `ends_on` date (inclusive, shop-local dates), `from_time` time null, `to_time` time null
(shop-local wall clock, half-open, applied on each day of the range; both null = closed all day), `reason` string null,
`source` enum(`manual`,`holiday`). Holiday closures are always whole days.
Holiday suggestions: generated by `Support\ItalianHolidays` (Capodanno, Epifania, Pasqua, Pasquetta, 25 aprile,
1 maggio, 2 giugno, Ferragosto, 1 novembre, 8 dicembre, Natale, Santo Stefano) — shown as suggestions; accepted ones become `closures` rows with `source=holiday`.

### service_categories 🏷
`shop_id`, `name`, `sort_order`.

### services 🏷
| column | type | notes |
|---|---|---|
| shop_id, service_category_id null | FK | |
| name, description null | string/text | |
| duration_minutes | smallint | multiple of 5 |
| buffer_before_minutes, buffer_after_minutes | smallint default 0 | |
| price_cents | int null | null = "prezzo su richiesta" |
| vat_rate | decimal(4,2) default 22.00 | price includes VAT |
| is_active | bool | |
| sort_order | int | |
| deleted_at | | soft delete (appointments keep references) |

### staff_service 🏷 (pivot)
`shop_id`, `shop_member_id`, `service_id`. Unique (`shop_member_id`,`service_id`).

### customers 🏷 (per-shop profile)
`shop_id`, `ulid`, `user_id` null (null = guest created by shop), `first_name`, `last_name`, `email` null,
`phone` null, `notes` text null (private to shop; health warning), `no_show_count` int default 0,
`deleted_at`. Unique (`shop_id`,`user_id`). On first booking a user gets a `customers` row in that shop.

### appointments 🏷
| column | type | notes |
|---|---|---|
| ulid | ulid unique | used in URLs and emails |
| shop_id, customer_id, service_id, shop_member_id | FK | staff is always resolved (even when customer chose "anyone") |
| starts_at, ends_at | datetime UTC | service time only (no buffers) |
| blocked_starts_at, blocked_ends_at | datetime UTC | including buffers; used for overlap checks |
| status | enum `pending`,`confirmed`,`completed`,`cancelled_by_customer`,`cancelled_by_shop`,`no_show` | |
| source | enum `online`,`manual` | |
| customer_note | text null | max 500 |
| internal_note | text null | shop-only |
| price_cents, vat_rate | snapshot at booking time | |
| service_name, duration_minutes | snapshot | |
| cancellation_reason | string null | |
| reminder_sent_at | datetime null | idempotent reminders |
| created_by_user_id | FK null | |

Indexes: (`shop_member_id`,`blocked_starts_at`,`blocked_ends_at`), (`shop_id`,`starts_at`),
(`customer_id`,`starts_at`), (`status`,`starts_at`) for reminders, (`shop_id`,`status`,`customer_id`,`starts_at`)
for the statistics (first/last visit per customer read from the index alone).
"Active" statuses (block the calendar): `pending`, `confirmed`.

### appointment_status_changes 🏷
`shop_id`, `appointment_id`, `from_status` null, `to_status`, `changed_by_user_id` null, `reason` null,
`old_starts_at`/`new_starts_at` null (reschedules), `old_shop_member_id`/`new_shop_member_id` null (FK
`shop_members`, null on delete; set only when a reschedule changed the member), `created_at`.

### shop_photos 🏷
`shop_id`, `path`, `caption` null, `sort_order`. Max 10 per shop (MVP).

### products 🏷 (inventory, feature `inventory`)
| column | type | notes |
|---|---|---|
| ulid | ulid unique | used in URLs (`/magazzino/{product}`) |
| shop_id | FK | |
| name | string(120) | |
| category | string(80) null | free text, suggested from the shop's existing ones |
| sku, barcode | string(64) null | unique per shop (`(shop_id, sku)`, `(shop_id, barcode)`); cleared when archived |
| cost_cents | unsigned int null | purchase cost, **owners only** (never shown to staff) |
| price_cents | unsigned int | selling price, VAT included (max € 10.000) |
| vat_rate | decimal(4,2) default 22.00 | 22/10/5/4/0 |
| stock_quantity | unsigned int default 0 | written **only** by `Domain\Inventory\StockLedger`; = SUM(stock_movements.quantity); never negative |
| low_stock_threshold | unsigned int null | alert when `stock_quantity <= threshold`; null = no alert |
| is_active | bool | "in vendita" |
| deleted_at | | soft delete ("archivia"): sale lines and movements keep the reference |

Index (`shop_id`,`is_active`,`name`).

### stock_movements 🏷 (append-only ledger)
`shop_id`, `product_id` (FK restrict), `type` enum(`load`,`sale`,`adjustment`,`return`), `quantity` signed int
(delta), `stock_after` unsigned int (stock right after the movement), `unit_cost_cents` null (loads; owners only),
`sale_item_id` null (FK, sale/return rows), `note` string(255) null (adjustment reason, delivery note…),
`created_by_user_id` null, `created_at` (no `updated_at`). Rows are never updated or deleted (model guards);
a mistake is fixed with a new adjustment. Written under `SELECT … FOR UPDATE` on the product row inside a
transaction; several products are locked in id order. Indexes (`product_id`,`id`), (`shop_id`,`created_at`).

### sales 🏷
`ulid` unique (URLs), `shop_id`, `customer_id` null (FK, null on delete), `appointment_id` null (FK, null on
delete), `shop_member_id` null (seller; null for an impersonating Super Admin), `created_by_user_id` null,
`payment_method` enum(`cash`,`card`,`other`) null (label only, no payment processing), `total_cents` unsigned
int (sum of the lines at sale time; returns do not change it), `note` string(255) null, `sold_at` datetime UTC.
Customer and appointment must belong to the same shop (appointment also visible to the seller); with an
appointment the sale takes its customer. Indexes (`shop_id`,`sold_at`), (`shop_member_id`,`sold_at`), (`customer_id`,`sold_at`).

### sale_items 🏷
`shop_id`, `sale_id` (FK cascade), `product_id` (FK restrict), snapshot `product_name`, `sku`, `unit_price_cents`,
`vat_rate`; `quantity` (1–999), `returned_quantity` (≤ quantity, grows with returns), `line_total_cents`.

### favourites
`user_id`, `shop_id`, `created_at`. Unique pair.

### audit_logs
`actor_user_id` null, `impersonated_shop_id` null, `action` string (e.g. `shop.suspended`), `subject_type`,
`subject_id`, `changes` json null, `ip`, `user_agent`, `created_at`.

### Laravel defaults
`password_reset_tokens`, `sessions`, `cache`, `jobs`, `failed_jobs`, `notifications` (database channel for in-app list later).

## Enums (app/Enums)
`AppointmentStatus`, `AppointmentSource`, `ShopRole`, `StaffPermission`, `ShopStatus`, `ConsentType`, `ClosureSource`,
`StockMovementType`, `PaymentMethod` (labels for the last two in `lang/it/inventory.php`), `RatingStatus`,
`RatingReportReason`.
Each enum has a `label()` returning a translated Italian string.

## Ratings (Phase 7)
Full rules in `09-RATINGS.md`.
- **`shop_ratings`** 🏷: `id`, `ulid` unique, `shop_id` FK cascade, `user_id` FK cascade, `customer_id` FK null (null on
  delete), `appointment_id` FK null (last completed visit, null on delete), `visited_at` datetime UTC, `stars` tinyint
  unsigned (1–5), `body` text null (≤ 1000, null for health categories), `edited_at` null, `status` string
  (`published`,`hidden`; `RatingStatus`), `hidden_reason` string(255) null, `hidden_by_user_id` FK null, `hidden_at`
  null, `reply_body` text null, `reply_by_user_id` FK null, `replied_at` / `reply_edited_at` null, timestamps.
  Unique (`shop_id`,`user_id`); indexes (`shop_id`,`status`,`created_at`), (`user_id`).
- **`rating_reports`** (platform): `id`, `shop_rating_id` FK cascade, `reporter_user_id` FK cascade, `reason` string
  (`RatingReportReason`: offensive, fake, personal_data, spam, other), `note` string(255) null, `resolved_at` null,
  `resolved_by_user_id` FK null, `created_at`. Unique (`shop_rating_id`,`reporter_user_id`); indexes
  (`reporter_user_id`,`created_at`), (`resolved_at`,`shop_rating_id`).
- **`shops`**: `rating_count` unsigned int default 0, `rating_avg` decimal(3,2) null — published ratings only, kept by
  `ShopRatingAggregate` under a shop row lock (no index: the "Più votati" sort orders by an expression).
- **`users`**: `notify_rating_invitations` bool default true (invitation + reply e-mails).
- **`appointments`**: `rating_invited_at` datetime null — when the rating invitation was sent.
- Phase 6 (map search) needs **no** schema change: it uses the existing (`latitude`,`longitude`) index.

## Pilot feedback (Phase 8)
- **`feedback_reports`** (platform, no `BelongsToShop`; Super Admin only — `10-PILOT-FEEDBACK.md` §9): `id`, `ulid`
  unique, `type` string (`FeedbackType`: bug, confusing, idea), `status` string (`FeedbackStatus`: new, seen, fixed,
  not_a_bug; default `new`), `description` text, `reporter_name` string(100) null, `reporter_email` string(255) null,
  `user_id` FK null (null on delete), `reporter_role` string(10) (`FeedbackReporterRole`: guest, user, owner, staff,
  admin), `shop_id` FK null (null on delete), `page_url` string(2048) null, `user_agent` string(512) null, `viewport`
  string(20) null, `language` string(20) null, `app_version` string(40) null, `include_trail` bool default true,
  `server_trail` json null, `browser_trail` json null, `screenshot_path` string null (private `local` disk),
  `admin_notes` text null, `status_changed_at` null, timestamps. Indexes (`status`,`created_at`), (`created_at`),
  (`user_id`). Pruned 180 days after `created_at`.

## Future tables (not in MVP)
`plans`, `subscriptions`, `features`, `payments`,
`waiting_list_entries`, `push_subscriptions`, `shop_locations`.
