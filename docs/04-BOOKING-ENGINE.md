# Avanti – Booking Engine Rules

> The most critical part of Avanti. Every rule here must have automated tests (`tests/Unit/Booking`,
> `tests/Feature/Booking`). When in doubt, be conservative: never offer a slot that cannot be booked.

## 1. Inputs
- Shop (timezone, opening hours, closures, booking settings)
- Service (duration, buffer before/after, eligible staff)
- Staff member (working hours, time off, existing active appointments) or "anyone"
- Date range requested (shop-local days)
- "Now" (injectable clock — use `Carbon::now()` only through a `Clock` abstraction or `Carbon::setTestNow` in tests)

## 2. Availability for one staff member on one local day
1. If the day is inside a whole-day **closure** → no availability. A time-range closure (`from_time`–`to_time`)
   removes only that local range of the day (converted to UTC DST-safely like the hours), online and manual alike;
   a booking touching it reports the `Closure` conflict.
2. Base windows = staff **working hours** for that ISO weekday; if the member has none configured,
   use the shop **opening hours**.
3. Intersect with shop **opening hours** (staff cannot work when the shop is closed — online bookings only).
4. Convert each local window `[date + start, date + end]` in the shop timezone **to UTC** (DST-safe: build
   with `Carbon::create(..., $shop->timezone)` then `->utc()`).
5. Subtract **time off** intervals.
6. Subtract **busy intervals** = active appointments' `[blocked_starts_at, blocked_ends_at)` for that member.
7. Result: a list of free UTC intervals (half-open `[start, end)`).

## 3. Generating slots
- Needed block = `buffer_before + duration + buffer_after`.
- Candidate start times are aligned to `slot_interval_minutes` **in local time** (e.g. 09:00, 09:15, …)
  measured from the start of each free window rounded up to the interval.
- A candidate is valid if `[start − buffer_before, start + duration + buffer_after)` fits fully inside a free interval.
  (Displayed start = service start; `blocked_*` include buffers.)
- Discard candidates earlier than `now + min_lead_time_minutes` or later than `today + booking_horizon_days`.
- **"Anyone"**: union of slots across all eligible, active, bookable staff. Each slot keeps the list of staff who can
  take it. On confirm, assign using a fair strategy: the staff member with the fewest appointments that day,
  tie-break by `sort_order`.

## 4. Creating an appointment (concurrency-safe)
Implemented in `App\Actions\Booking\CreateAppointment`, used by both online and manual flows.

```
DB::transaction(function () {
    // 1. lock the staff row to serialise bookings for that staff member
    ShopMember::whereKey($staffId)->lockForUpdate()->first();
    // 2. re-check overlap against active appointments
    $overlap = Appointment::where('shop_member_id', $staffId)
        ->whereIn('status', ['pending','confirmed'])
        ->where('blocked_starts_at', '<', $blockedEnd)
        ->where('blocked_ends_at',   '>', $blockedStart)
        ->exists();
    // 3. re-run availability rules for this exact slot (hours, closures, time off, lead time, horizon)
    // 4. if invalid → throw SlotNoLongerAvailable
    // 5. insert appointment + status change row
});
// after commit: dispatch notifications
```
- For "anyone", try candidate staff in order inside the flow; if all fail, throw `SlotNoLongerAvailable`.
- Manual (shop) bookings may pass `$overrideAvailability = true` to skip hours/closure checks, **but never the overlap
  check** unless the user explicitly confirms a double booking (permission `manage_all_appointments` or owner).
- Rescheduling = same algorithm, excluding the appointment being moved from the busy intervals.

### 4.1 Implementation notes (Phase 3)
- Code map: pure pieces in `App\Domain\Booking` (`Interval`/`IntervalSet`, `DayAvailability`, `SlotFinder`,
  `ConflictChecker`), DB loading in `AvailabilityLoader` (≤ 5 queries), entry point `Availability`
  (`slotsForDay`, `daysWithAvailability`, `conflictsFor`/`conflictsForBooking`); shared locking in
  `App\Actions\Booking\BookingGuard`.
- **Lock order** is always customer → staff member → appointment (prevents deadlocks); the customer lock also
  serialises the max-future-bookings check.
- "Anyone": each candidate is tried in **its own** transaction (never holding one member's lock while locking the next).
- **Never call the booking actions inside an outer transaction.** MySQL (REPEATABLE READ) fixes a transaction's
  snapshot at its first plain read; if a caller's transaction has already read anything, the overlap re-check under
  the member lock reads that old snapshot and misses appointments committed meanwhile (double booking). Inside the
  actions the first statements are the locking reads. Regression test: `tests/Concurrency/BookingSnapshotTest.php`.
- Rescheduling keeps the appointment's own duration and buffers (`ServiceTiming::ofAppointment`); the customer
  reschedule picker sizes its slots the same way (`ignoreAppointmentId` on `Availability`).
- Manual bookings are checked against the member's working hours only (not opening hours) and skip lead time and
  horizon; see the Decisions log (2026-12-05) for the full override rules.
- Events `App\Events\Appointment*` implement `ShouldDispatchAfterCommit`.
- Concurrency tests with two real MySQL connections live in `tests/Concurrency` (DatabaseTruncation).

## 5. Customer rules
- Must be authenticated and email-verified.
- Max `max_future_bookings_per_customer` active future appointments per shop.
- Cancel/reschedule allowed while `now <= starts_at − cancellation_notice_hours`. Exception: a **pending** request
  (not confirmed by the shop yet) can be cancelled by the customer until `starts_at`.
- Cancelling sets `cancelled_by_customer`, frees the slot immediately.

## 6. Status transitions
```
pending ──confirm──▶ confirmed ──complete──▶ completed
   │                     │  └──no_show──▶ no_show (customer.no_show_count++)
   └──cancel──▶ cancelled_by_customer | cancelled_by_shop ◀──cancel──┘
```
- `completed` / `no_show` only after `starts_at`.
- Every transition writes `appointment_status_changes` and may notify (see spec 4.8).
- `no_show` can be reverted to `completed` by the shop (decrement counter).

## 7. DST & time edge cases (must be tested)
- **Spring forward** (last Sunday of March, 02:00 → 03:00 Europe/Rome): a window 01:00–04:00 local is only 2 real hours;
  no slot at 02:xx is offered.
- **Fall back** (last Sunday of October, 03:00 → 02:00): 02:xx happens twice; slots are generated from UTC intervals
  so no duplicates or overlaps; display both with correct times.
- Appointment spanning midnight is not allowed in MVP (windows are per-day).
- Opening hours with multiple ranges per day; break gaps.
- Closure on a single day, a range, and overlapping a holiday.
- Time off partially overlapping a working window.
- Buffers at the beginning/end of a window (buffer must fit inside the window).
- Lead time crossing the current window; horizon boundary day.
- Two concurrent requests for the same slot → exactly one succeeds (test with two DB connections or by simulating the lock).

## 8. Performance
- Compute slots per day on demand (Livewire, one day at a time, plus a light "has availability" check for the
  calendar strip of ~14 days).
- Load all needed rows for the range in ≤ 5 queries (hours, closures, time off, appointments, staff).
- Optional short cache (60 s) keyed by shop+service+staff+date, invalidated on any appointment change for that shop.
