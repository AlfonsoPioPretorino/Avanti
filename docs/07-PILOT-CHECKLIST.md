# Avanti – Pilot Checklist (one real shop, 2 weeks)

> Goal (01-PRODUCT-SPEC §6): one real shop uses Avanti for 2 weeks, its customers book online, and we learn what
> breaks or confuses. Owner of this checklist: Fonzi. Tick items as they happen; note dates and findings inline.

## 0. Prerequisites
The app is **already live on the VPS** (go-live date to confirm). Still missing: a **real email provider**, which
Fonzi will add among the last tasks. Without it, customers get no verification, confirmation or reminder emails in
production, so it **blocks the pilot**. Before starting, also build Phase 8 (pilot feedback, `10-PILOT-FEEDBACK.md`)
and set `AVANTI_FEEDBACK_ENABLED=true` on the server.

- [x] App deployed on the VPS (date to confirm).
- [ ] Pilot feedback button (Phase 8) deployed and `AVANTI_FEEDBACK_ENABLED=true`.
- [ ] Domain chosen and DNS pointing to the server (01-PRODUCT-SPEC §7 open question).
- [ ] Server per 02-ARCHITECTURE (1 vCPU / 1 GB VPS): Nginx, PHP-FPM 8.4, MySQL 8, HTTPS.
- [ ] Cron `* * * * * php artisan schedule:run` and a supervised `php artisan queue:work` (reminders, emails).
- [ ] Real email provider (e.g. Brevo) with SPF/DKIM/DMARC; send a test of every template to a real inbox
      (Gmail + Outlook + iPhone Mail), check spam folder.
- [ ] Nightly database backup + one restore tested; `storage/app/public` (logos, photos) backed up too.
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, error pages show in Italian, logs rotate.
- [ ] Legal: real Terms and Privacy texts (placeholders today), data controller details, `legal.*_version` bumped.
- [ ] A Super Admin account for Fonzi on production (`php artisan avanti:make-super-admin`).

## 1. Choose the pilot shop
- [ ] Small shop with appointments every day (barber or beauty centre ideal; avoid health categories for the
      first pilot unless the owner understands the "no clinical data" rule).
- [ ] 1–3 staff, owner comfortable with a smartphone, customers who already book by phone/WhatsApp.
- [ ] Owner agrees to: 2 weeks, a short weekly call, reporting problems the same day.
- [ ] Agree what happens after the pilot (free use continues? data export/deletion if they stop).

## 2. Setup with the owner (target: under 15 minutes, spec §6) — time it
- [ ] Owner registers on their own phone/PC (don't do it for them; note where they hesitate).
- [ ] Onboarding wizard: profile, address, opening hours, services with prices, staff, booking rules, branding.
- [ ] Measured time to publish: ____ min. Questions asked: ____
- [ ] Staff invited and accepted (or added "without login").
- [ ] Holidays accepted, upcoming closures entered, existing time off entered.
- [ ] **Existing appointments** for the next 2 weeks entered as manual bookings (so online slots are correct).
- [ ] Booking settings reviewed with the owner: auto-confirm vs manual approval, notice hours, lead time,
      horizon, slot interval, max future bookings.
- [ ] QR poster (A5 PDF) printed and placed at the counter; link added to Instagram bio / WhatsApp Business.

## 3. Smoke test before going live (Fonzi, on production)
- [ ] Book as a new customer on a phone: search → shop page → wizard → register → verify email → confirm.
      Time from shop page to confirmed: ____ (target < 1 minute without registration).
- [ ] Owner receives the shop notification; customer receives confirmation with .ics; reminder arrives ~24 h before.
- [ ] Reschedule and cancel from "I miei appuntamenti"; the shop gets notified.
- [ ] Shop: move an appointment in the calendar, mark completed / no-show, add an internal note.
- [ ] Try booking a slot that is just taken from two phones at once → only one succeeds.
- [ ] Tenant isolation: a staff member cannot see the owner settings; another account cannot open `/gestione/{slug}`.

## 4. During the 2 weeks
- [ ] Day 1: check every booking, email and the queue/failed jobs (`php artisan queue:failed`).
- [ ] Daily (5 min): Filament "Segnalazioni" (pilot feedback, badge = new reports), KPIs, failed jobs, `storage/logs`
      (search a report's request ID), audit log for anything odd.
- [ ] Weekly call with the owner: what was confusing, what they still do on paper/phone, missing features.
- [ ] Every issue lives in Filament "Segnalazioni" (reports from the button, with the user's last actions); add the ones
      heard by phone/at the weekly call by hand in your notes, with date, who, steps, severity (blocker / annoying / idea).
- [ ] Watch the DST change only if the pilot spans the last Sunday of March or October.

## 5. Success criteria and exit
- [ ] ≥ 1 online booking per working day by real customers (or note why not).
- [ ] Zero double bookings; zero lost or wrong-time appointments.
- [ ] No emails in spam for the main providers.
- [ ] Owner would keep using it (yes / no / with changes: ____).
- [ ] Findings summarised in `context.md` Decisions log + next roadmap priorities updated in `05-ROADMAP.md`.
