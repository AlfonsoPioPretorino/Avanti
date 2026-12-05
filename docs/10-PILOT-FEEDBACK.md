# Avanti – Pilot Feedback (Phase 8)

> Status: **built** 2026-12-05 (Phase 8), approved by Fonzi the same day (design agreed in a Q&A session; see the
> Decisions log). Deviations from the plan: §12.
> During the pilot, anyone using Avanti can report a bug or something confusing from any page through a floating
> button. The report automatically includes the user's last actions, so Fonzi can see what went wrong.

## 1. Principles
- **Pilot tool, switchable**: everything is behind `AVANTI_FEEDBACK_ENABLED` (default **off**). Off = no button,
  no trail recorded, no overhead. Existing reports stay visible in `/admin` and are pruned as usual.
- **Light**: no session replay, no third-party services, no new packages. Fits the 1 vCPU / 1 GB VPS.
- **GDPR first**: the trail holds no visible text and no typed values. It stays in the session/browser and is sent
  only when the user presses "Invia". The user can switch it off for one report and see what is sent.
- **Only Super Admins** see reports. Shops never see reports, not even the ones sent from their pages.

## 2. Who can report
- **Anyone**: guests and logged-in users (customers, owners, staff), on every page using the `public` or `shop`
  layout, error pages excluded. Not inside Filament `/admin`.
- Guests: **name required** (max 100), **email optional** ("se vuoi che ti ricontattiamo").
- Logged-in users: name and email are taken from the account (read-only in the form).
- **Rate limit** per IP: 5 reports per hour and 20 per day. Over the limit → validation error in the form.
- Future (not now): honeypot field and a minimum time between opening and sending (anti-bot).

## 3. The button
- Round floating action button (FAB), bottom-right, brand colour `#C2372E`, speech-bubble icon, accessible name
  "Segnala un problema". Desktop: 24 px from the edges.
- Phones: it moves up above anything fixed or sticky at the bottom of the screen marked `data-feedback-avoid`
  (shop bottom nav, booking wizard action bar), measured live.
- Hidden while any modal is open (`[data-modal-open]`), so it never covers dialogs.
- Opens a modal (bottom sheet on phones) with the form (§4).
- **First visit** (once per browser, `localStorage` `avanti.feedback.intro`): ~1 s after the page loads the page dims
  except a spotlight around the button, with a short card "Ci aiuti a migliorare Avanti?" explaining what it is and
  that the last actions never include what you type. "Ho capito" (focus returns to the button), Esc or a tap outside
  close it; "Segnala ora" opens the form. Not shown while a modal is open.

## 4. The form (Italian copy in `lang/it/feedback.php`)
| Field | Rule |
|---|---|
| Tipo | `bug` "Qualcosa non funziona" (default), `confusing` "Non capisco come fare", `idea` "Suggerimento" |
| Cosa è successo? | required, 10–2000 characters, plain text. Hint: "Non inserire dati sanitari o password." |
| Nome | guests: required, max 100. Logged in: from the account |
| Email | guests: optional, valid email, max 255. Logged in: from the account |
| Screenshot | optional, one JPG/PNG/WebP ≤ 5 MB (`ImageProcessor::uploadRules()`), re-encoded to WebP, long side ≤ 1600 px, EXIF stripped, stored on the **private** `local` disk under `feedback/` |
| Allega le ultime azioni | switch, **on** by default. "Cosa viene inviato?" shows the exact trail before sending |

After sending: the modal closes and a toast says "Grazie! Abbiamo ricevuto la tua segnalazione." No e-mail to the
reporter.

## 5. Context attached automatically
- Page URL (path + query, sensitive parameters removed, §6.3), as seen by the browser when sending.
- User (if logged in) and **role**: `guest`, `user`, `owner`, `staff`, `admin` (Super Admin). On a shop page
  (`/gestione/{shop}`) the shop is attached and the role is the user's role in that shop.
- Browser and OS (user agent, max 512), screen size (`390x844`), browser language.
- **App version**: `AVANTI_VERSION` if set, otherwise the short git commit read from `.git` (cached), else null.
- Time (UTC, shown in Rome time in the admin).

## 6. The trail ("ultime azioni")
### 6.1 Server trail
- **Request ID** on every request (always on, even with the feature off): 16 random characters, response header
  `X-Request-Id`, added to every log line via `Log::shareContext(['request_id' => …])`. To find a report's errors:
  `grep <request id> storage/logs/laravel.log`.
- Middleware on the `web` group (no-op when the feature is off) keeps the **last 30 events** in the session
  (`feedback.trail`; sessions are already stored in the database, so no extra writes). One event:
  `{at, method, path, route, status, rid, calls[], n}`:
  - `path`: for Livewire update requests the page the component lives on (`Livewire::originalPath()`), else the
    request path; `calls`: the Livewire methods called in that request as `component.method` (never parameters).
  - Consecutive identical events (same method, path, route, status and calls, e.g. the calendar's 20-second poll)
    are collapsed into one with a counter `n`.
- Not recorded: `/admin` (Filament), Livewire file upload/preview endpoints, `/up`, the feedback component's own calls.

### 6.2 Browser trail
- Plain JS in `resources/js/feedback.js`, started only when the button is on the page. Last **30 events** in
  `sessionStorage` (`avanti.feedback.trail`; per tab, gone when the tab closes). One event: `{at, type, …}`:
  - `view`: page load / history change (path);
  - `click`: buttons and links only, recorded as element type + `wire:click` / `wire:submit` method name
    (parameters stripped) or the link's path. **Never** visible text or field values;
  - `error`: `window.onerror` / unhandled promise rejections (message ≤ 200 chars, file name, line);
  - `http`: failed `fetch` requests (Livewire included): status or "network", path.
- Consecutive identical events are collapsed with a counter. Clicks inside the feedback form are not recorded.

### 6.3 Redaction
Query parameters whose name contains `token`, `signature`, `email`, `password` or `hash` are replaced by `…`;
route parameters named `token` or `hash` (password reset, email verification, invitations) are replaced in the path.
Same rules in PHP (`App\Domain\Feedback\TrailRedactor`) and JS.

### 6.4 Validation of what the browser sends
The browser trail and the context are untrusted: at most 30 events, known keys and types only, strings truncated,
anything else dropped. The page URL must be a same-origin path.

## 7. Admin (`/admin`, Super Admins only)
- Filament resource **"Segnalazioni"** (`FeedbackReportResource`), navigation badge = number of `new` reports.
- List: date, type, status, description (excerpt), reporter (name or "Ospite"), role, page path, screenshot yes/no.
  Filters: status, type. Newest first.
- View: report, reporter, context, screenshot (served by an admin-only route, never public), and the **trail as one
  timeline** (server and browser events merged by time, request IDs shown). Opening a `new` report marks it `seen`.
- Actions: change status (`new`, `seen`, `fixed`, `not_a_bug`) with private notes; delete (file included).
  Status changes and deletions are audited (`feedback.status_changed`, `feedback.deleted`, no personal data).
- No notification e-mail (no mail provider in production yet): the badge is the signal. Future: e-mail to Super
  Admins once a provider exists.

## 8. GDPR
- Legal basis: legitimate interest (fixing the service), transparency through the form and a paragraph on the
  Privacy page. The trail switch lets the user send a report without it.
- **Retention**: reports (and screenshots) are deleted **180 days** after creation (`model:prune`, daily).
- **Account deletion** (`DeleteAccount`): reports stay but are unlinked from the user; name and email are wiped.
- **Data export** (`ExportUserData`): includes the user's reports (type, description, page, date; not the trail).
- No health data: the form says so; the trail never contains typed text.

## 9. Data model (see `03-DATA-MODEL.md`)
`feedback_reports` (platform table, no `BelongsToShop`): `id`, `ulid` unique, `type` string (`FeedbackType`),
`status` string (`FeedbackStatus`, default `new`), `description` text, `reporter_name` string(100) null,
`reporter_email` string(255) null, `user_id` FK null (null on delete), `reporter_role` string(10)
(`FeedbackReporterRole`), `shop_id` FK null (null on delete), `page_url` string(2048) null, `user_agent` string(512)
null, `viewport` string(20) null, `language` string(20) null, `app_version` string(40) null, `include_trail` bool,
`server_trail` json null, `browser_trail` json null, `screenshot_path` string null, `admin_notes` text null,
`status_changed_at` null, timestamps. Indexes (`status`,`created_at`), (`created_at`), (`user_id`).

## 10. Code layout
- `config/avanti.php` → `feedback` (enabled, trail size, retention days, rate limits).
- `app/Domain/Feedback`: `TrailRedactor`, `ServerTrail` (session ring buffer + Livewire call collector),
  `BrowserTrail` (validation of the browser payload), `AppVersion`.
- `app/Http/Middleware`: `AssignRequestId` (global), `RecordFeedbackTrail` (`web` group).
- `app/Actions/Feedback`: `SubmitFeedbackReport` (rate limit, screenshot, context), `ChangeFeedbackStatus`,
  `DeleteFeedbackReport`.
- `app/Livewire/Feedback/ReportWidget` + `resources/views/livewire/feedback/report-widget.blade.php` (FAB + modal),
  included by both layouts when enabled; `resources/js/feedback.js` imported by `app.js`.
- `app/Filament/Resources/FeedbackReports/*`; screenshot route `admin.feedback.screenshot`.

## 11. Tests
- Flag off: no button, no session trail, Livewire component refuses to send.
- Server trail: ring buffer of 30, collapse with counter, Livewire calls recorded as `component.method`, admin and
  feedback calls skipped, redaction of query and route parameters, request ID header and log context.
- Browser payload validation (unknown keys/types dropped, truncation, max 30).
- Submit: guest name required, email optional, logged-in data from the account, role/shop detection
  (owner/staff/admin/user/guest), trail switch off → no trails stored, screenshot stored privately as WebP,
  rate limit per IP.
- Admin: only Super Admins (others 403), badge count, opening marks `seen`, status change + audit, delete removes the
  file, screenshot route denied to everyone else.
- GDPR: account deletion unlinks and wipes, export includes reports, prune after 180 days removes the file.

## 12. As built (2026-12-05)
- **Server trail**: Livewire requests are recorded as method `LW`, path = the page (`Livewire::originalPath()`, no
  query), route null; at most 20 calls per request; Livewire magic methods (`$refresh`, `__dispatch`) keep their names.
  A request touching only the feedback widget is skipped entirely. URLs with no route never reach the `web` group, so
  they leave no event (a 404 from a real route is recorded).
- **Redaction** of route parameters matches the URI templates of routes with a `token`/`hash` parameter
  (`reimposta-password/{token}`, `email/verifica/{id}/{hash}`, `invito/{member}/{token}`) segment by segment; the
  widget passes the same templates to the JS (`data-redact-routes`), so PHP and JS redact identically.
- **Browser trail**: click `href` and error `file` are paths only; only `pushState`/`popstate` count as page views
  (not `replaceState`, which search filters use); aborted fetches are ignored. With the switch off the browser trail
  is not even sent. JS API `window.avantiFeedback = { trail(), context(), clear() }`; Alpine `feedbackWidget`.
- **Context**: screen size is the viewport (`innerWidth x innerHeight`); language must look like a BCP-47 tag (else null).
- **Rate limit** counts successful reports only (keys `feedback-report:hour|day:{ip}`); the error is shown above the form.
- **Role**: a Super Admin is `admin` even on a shop page; the shop is attached only after re-checking an active
  membership (or the Super Admin's impersonation) at send time.
- **Preview**: the server trail is loaded on demand (`#[Renderless] preview()`), not rendered into every page.
  Feature off → `send()` / `preview()` answer 404.
- **Admin**: `FeedbackReportPolicy` (active Super Admins only) used by the resource, the actions and the screenshot
  route (`/admin/feedback/{ulid}/screenshot`; a blocked admin is logged out by the existing middleware before it).
  Only real status changes are audited (`{status: [from, to]}`), notes-only edits are not; opening a `new` report
  audits `new → seen`. `feedback.deleted` stores `{type, status, had_screenshot}`. The screenshot is deleted after the
  commit. Timeline: problems (status ≥ 400, JS errors, failed requests) in red, server row first on equal times.
- **Export** format version 3 (adds `feedback_reports`: ulid, type + label, description, page, date).
- **Not verified by hand yet**: the button lift above the bottom bars on a real phone, the bottom sheet and the preview.

