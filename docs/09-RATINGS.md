# Avanti – Shop Ratings (Phase 7)

> Status: **built** 2026-12-05 (Phase 7), approved by Fonzi the same day. Deviations from the plan: §12.
> Customers who actually visited a shop rate it with 1–5 stars and an optional short text. Ratings are public on the
> shop page, in search results and on map cards (`08-MAP-SEARCH.md`).

## 1. Principles
- **Verified only**: only a customer with a **completed** appointment at the shop can rate it. No anonymous or
  drive-by reviews, so competitors can't attack a shop and nobody can buy fake reviews.
- **Always on**: every public shop shows ratings; a shop cannot turn them off, hide or delete reviews.
- **Fair numbers**: one rating per customer per shop; the average is shown only from 3 ratings.
- **GDPR first**: minimum data, no health data (health categories get stars only), the author's full name is never shown.

## 2. Who can rate, and when
- The user must be logged in, verified, not blocked, and have a `customers` profile in the shop (`user_id` set) with at
  least one `completed` appointment. Guests created by the shop (no account) cannot rate.
- **Window**: from the moment a visit is marked `completed` until **60 days after the start of the user's last
  completed visit** at that shop. A new completed visit reopens the window.
- **One rating per customer per shop** (unique `shop_id` + `user_id`). Inside the window the customer can edit it
  (stars and text); a later visit lets them update it again. The rating shows the date of the last visit it refers to.
- The customer can **delete** their rating at any time (inside or outside the window).
- The shop must be public (`active` + `is_published`) to receive new ratings or edits.
- Rate limit: 10 rating submissions per user per hour.

## 3. What a rating contains
| Part | Rule |
|---|---|
| Stars | integer 1–5, required |
| Text | optional, plain text, trimmed, max **1000** characters, newlines kept, never auto-linked, no HTML/Markdown |
| Visit date | date of the last completed visit the rating refers to (shown "Visita del 12/11/2026") |

**Health categories** (`categories.is_health`): **stars only**: the text field is not offered and any text sent is
rejected; the author is shown as **"Paziente verificato"**, never by name; the owner cannot reply (a reply could
disclose the patient's care). If a shop changes category to a health one, existing texts and replies are **no longer
shown** (and cleared by the same action that changes the category), and authors become "Paziente verificato".

## 4. Public display
- **Shop page `/s/{slug}`**, section "Valutazioni":
  - with **≥ 3** published ratings: average with one decimal ("4,6"), stars, count ("128 valutazioni"), distribution
    bars 5→1;
  - with fewer than 3: badge **"Nuovo su Avanti"**, no average (the individual reviews are still listed);
  - list newest first, 10 at a time ("Mostra altre"); each review: stars, author **"Giulia B."** (first name + last
    initial) or "Paziente verificato", label **"Cliente verificato"**, visit date, "Modificata" if edited, text, and
    the owner reply ("Risposta del titolare", with its date) underneath;
  - "Segnala" link on each review (logged-in users, §6).
- **Search results and map cards**: stars + average + count when ≥ 3, otherwise "Nuovo su Avanti".
- **"Più votati"** sort on `/cerca` (`?ordine=voto`): shops with ≥ 3 ratings first, ranked by a **weighted
  (Bayesian) average** `score = (C × m + sum of stars) / (C + count)` with `C = 5` and `m` = the platform-wide average of
  published ratings (cached 1 hour, 4.0 when there are none); ties by count, then name. Shops with fewer than 3
  ratings follow, ordered by name. So 5,0 from 3 ratings does not beat 4,8 from 200. No "minimum stars" filter for now.
- **SEO**: JSON-LD `aggregateRating` on the shop page only when ≥ 3 ratings (Avanti is a third party, so these are not
  self-serving reviews). Reviews are not in the sitemap.
- Hidden ratings (§6) are never shown and never counted.

## 5. Customer side
- **Where to rate**: a "Valuta" button on a completed appointment in `/account/appuntamenti/{ulid}` and a
  "Lascia una valutazione" button on the shop page when eligible. Both open the rating form
  (`/s/{slug}/valuta`, auth + verified). If a rating exists the form is prefilled ("Modifica la tua valutazione").
- **My ratings** `/account/valutazioni`: the user's ratings with edit (inside the window) and delete; a rating hidden
  by moderation shows "Nascosta dalla moderazione" with the reason.
- **Invitation email** (`rating.invitation`, queued): sent **once, the day after** a completed visit, by a daily
  scheduled command (`avanti:rating-invitations`, 10:00 Europe/Rome), only if all hold:
  - the appointment is `completed`, started on the previous local day, has a linked verified user and
    `rating_invited_at` is null;
  - the shop is public;
  - the user has not rated this shop in the last 60 days and has not been invited for this shop in the last 60 days
    (a regular customer is not emailed every week);
  - the user's preference `notify_rating_invitations` is on (new toggle in "Notifiche", default on, one-click link in the email).
  The appointment's `rating_invited_at` is set either way so it is never re-evaluated.

## 6. Shop side, reports and moderation
- **Owner page "Valutazioni"** `/gestione/{shop}/valutazioni` (`shop.ratings.index`, **owners only**, like
  Statistiche): summary, list newest first (20 per page, filter "senza risposta"), reply, report.
  Staff see ratings only on the public page.
- **Reply**: one public reply per review (max 1000 chars, plain text), editable and removable by an owner;
  not available for health categories. The customer gets an email "Il titolare ha risposto alla tua valutazione"
  (respects the same preference).
- **Report ("Segnala")**: owners (from their page) and any logged-in user (from the public page) can report a review
  once each, with a reason: `offensive` (linguaggio offensivo), `false` (non riguarda questo negozio / falsa),
  `personal_data` (contiene dati personali o sanitari), `spam`, `other` + optional note (≤ 255). Max 10 reports per
  user per day. A report does **not** hide the review by itself.
- **Moderation (Super Admin, Filament)**: resource "Valutazioni" with filters (reported, hidden, shop, stars).
  Actions **Nascondi** / **Ripristina** with a required reason, each written to the audit log (`rating.hidden`,
  `rating.restored`); resolving a report marks all open reports of that review resolved. Reviews go live
  **immediately**: there is no pre-moderation. A hidden review that the author edits stays hidden until restored.
- The shop **cannot** delete or edit reviews. Deleting a customer profile in the shop does not delete the rating
  (it belongs to the user's account).

## 7. GDPR
- Data stored: stars, optional text, link to the user and the shop, visit date, timestamps. Displayed name is derived
  at render time (first name + last initial) — never stored as a copy.
- Privacy notice update: ratings are public with first name + initial; health categories show no name and no text.
- The rating form shows the warning "Non inserire dati personali o informazioni sanitarie" under the text field.
- **Data export** (JSON) includes the user's ratings, replies received and reports filed.
- **Account deletion** (`DeleteAccount`): the user's ratings (with the owner's replies) and reports are **deleted**,
  not anonymised; the shops' aggregates are recalculated.
- The invitation email is a service message tied to the visit, with an opt-out; no marketing consent needed.

## 8. Data model (see `03-DATA-MODEL.md`)
- **`shop_ratings`** 🏷: `ulid` unique, `shop_id` FK, `user_id` FK, `customer_id` FK null (null on delete),
  `appointment_id` FK null (the last completed visit it refers to, null on delete), `visited_at` datetime UTC,
  `stars` tinyint unsigned (1–5), `body` text null (≤ 1000; always null for health categories),
  `edited_at` datetime null, `status` enum(`published`,`hidden`), `hidden_reason` string(255) null,
  `hidden_by_user_id` FK null, `hidden_at` datetime null, `reply_body` text null, `reply_by_user_id` FK null,
  `replied_at` / `reply_edited_at` datetime null, timestamps.
  Unique (`shop_id`,`user_id`); indexes (`shop_id`,`status`,`created_at`), (`user_id`).
- **`rating_reports`** (platform, not tenant-owned): `shop_rating_id` FK cascade, `reporter_user_id` FK cascade,
  `reason` enum `RatingReportReason`, `note` string(255) null, `resolved_at` null, `resolved_by_user_id` null,
  `created_at`. Unique (`shop_rating_id`,`reporter_user_id`).
- **`shops`**: `rating_count` unsigned int default 0, `rating_avg` decimal(3,2) null — published ratings only,
  denormalised for search sorting and cards; index (`rating_count`, `rating_avg`) if the sort needs it.
- **`users`**: `notify_rating_invitations` bool default true.
- **`appointments`**: `rating_invited_at` datetime null.
- Enums: `RatingStatus`, `RatingReportReason` (labels in `lang/it/ratings.php`).

## 9. Code layout
- Actions `App\Actions\Rating\{SubmitRating, DeleteRating, ReplyToRating, DeleteRatingReply, ReportRating,
  HideRating, RestoreRating}`; each one that changes what is published recalculates the shop aggregate in the same
  transaction after `lockForUpdate` on the shop row (`Domain\Ratings\ShopRatingAggregate`), so concurrent
  ratings can't leave a wrong count.
- `Domain\Ratings\RatingEligibility` (window, completed visit, health rules — pure, unit-tested with a mocked clock),
  `Domain\Ratings\RatingScore` (Bayesian score), `Domain\Ratings\AuthorName`.
- Policies: `ShopRatingPolicy` (create/update/delete by the author; reply/report by an owner of the rating's shop;
  hide/restore Super Admin only). Never trust a rating or shop id from the client.
- Notifications: `RatingInvitation`, `RatingReplied` (mail, queued, branded Italian templates, user text through
  `MailText::inline`).

## 10. Tests
- Eligibility: no completed visit, guest customer, unverified/blocked user, window edges (day 60 vs 61 after the last
  visit, local-day boundaries across DST), new visit reopens the window, shop not public.
- One rating per user per shop (unique + update path); edit outside the window refused; delete always allowed.
- Health categories: text rejected, "Paziente verificato", no reply, category switch clears texts/replies.
- Aggregates: threshold 3, hidden ratings excluded, recalculation on submit/edit/delete/hide/restore/account deletion,
  concurrent submissions on the same shop (two connections, `tests/Concurrency`).
- "Più votati" ordering with the Bayesian score (3 × 5,0 below 200 × 4,8; under-3 shops last).
- Invitations: day-after selection in Europe/Rome, 60-day throttle per user + shop, preference off, idempotent rerun.
- Reports: once per user per review, rate limit, owner vs other shop's owner.
- **Tenant isolation**: `shop.ratings.*` routes and reply/report actions for another shop's ratings → 404 (added to
  `TenantIsolationTest`).
- GDPR: export contains ratings; `DeleteAccount` removes ratings + replies + reports and fixes the aggregates.
- Rendering: no auto-linking, HTML escaped, name shown as first name + initial.

## 11. Open points
- Whether owners get an email for each new rating (v1: no; a "nuove valutazioni" count on the shop home instead).
- Whether the author is notified when the Super Admin hides their review (v1: shown in "Le mie valutazioni" only).
- Demo seeder: a handful of ratings per demo shop (one with a reply, one reported) — to add in Phase 7.

## 12. As built (2026-12-05)
- Code: actions `App\Actions\Rating\{SubmitRating, DeleteRating, ReplyToRating, DeleteRatingReply, ReportRating,
  HideRating, RestoreRating, ResolveRatingReports, ClearHealthRatingTexts}`; rules in `App\Domain\Ratings`
  (`RatingRules` constants, `RatingWindow`, `RatingEligibility`, `RatingScore`, `AuthorName`, `ShopRatingAggregate`,
  `RatingSummary`); pages `Public\RateShop`, `Public\ShopRatings`, `Account\Ratings`, `Shop\Ratings\RatingIndex`;
  Filament `RatingResource`; `avanti:rating-invitations` (`SendRatingInvitations`).
- **Window**: until the end of the 60th local day (shop timezone) after the day of the last completed visit.
- **Report reason** value `fake` (label "Non riguarda questo negozio o è falsa") instead of `false`.
- **`appointments.rating_invited_at`** records the invitations actually **sent** (claimed atomically before the mail
  is queued), not "set either way": marking skipped visits would let every weekly visit restart the 60-day throttle,
  so a regular customer would never be invited again. Only the previous local day's visits are ever looked at, so a
  skipped visit is never re-evaluated anyway and reruns stay idempotent.
- **Opt-out**: the footer link of both rating e-mails is a signed, non-expiring URL; GET only asks, the POST switches
  `notify_rating_invitations` off (mail scanners that open links change nothing). The toggle is also in the profile.
- The reply e-mail is sent for the **first** reply only, and does not copy the reply text.
- The owner page lists **published** ratings only (hidden ones are neither shown nor counted anywhere public).
- Super Admin can also close the open reports without hiding ("Segnalazioni gestite", audited
  `rating.reports_dismissed`); the navigation badge counts ratings with open reports.
- A category switched to health in the admin panel clears the texts/replies of all its shops, like a shop moving to
  a health category. Rendering never shows texts/replies/names in a health category whatever the columns hold.
- Demo seeder: 5 reviewer accounts (`DemoSeeder::RATERS`) + Giulia/Luca; most shops show an average, Parrucchiera
  Stella and Hair Lab Apricena stay "Nuovo su Avanti"; 3 replies, 1 report (Centro Estetico Varano).
- Open points (§11) unchanged: no e-mail to owners per new rating, no e-mail to the author when hidden.

