/*
 * Team view of the shop calendar: one day, one column per member (CalendarPage::team, App\Domain\Calendar\TeamDay).
 * Loaded on demand by the `shopCalendar` Alpine component, like calendar.js.
 *
 * FullCalendar's resource views (a column per person) are a paid plugin, so this uses the free time grid
 * with a trick: member N is drawn on the placeholder date BASE + N days, and the day headers show the
 * members' names. Real times travel in `realStart` / `realEnd`; every time sent to the server is converted
 * back to the real day first. Dropping a card on another column = reassigning it to that member.
 *
 * Because the placeholder dates are not real days, FullCalendar's own "today" / "past" / now indicator are
 * off; the elapsed part of the day is greyed per column with the same `avanti-elapsed` background.
 */
import { Calendar } from '@fullcalendar/core';
import interactionPlugin from '@fullcalendar/interaction';
import timeGridPlugin from '@fullcalendar/timegrid';
import {
    createTooltip,
    fullViewButton,
    quarterHour,
    sharedOptions,
    shopNow,
    toLocalDate,
    toMinutes,
    toTime,
    toWallClock,
} from './calendar.js';

/** Placeholder date of the first column (any date works: the time grid runs in UTC, no DST). */
const BASE = '2001-01-01';
const DAY_MS = 24 * 60 * 60 * 1000;
/** Narrowest column before the grid scrolls sideways (phones, big teams). */
const MIN_COLUMN_PX = 132;

const dayMs = (date) => Date.parse(`${date}T00:00:00Z`);
export const addDays = (date, days) => new Date(dayMs(date) + days * DAY_MS).toISOString().slice(0, 10);
const columnDate = (index) => addDays(BASE, index);
const columnOf = (date) => Math.round((dayMs(toLocalDate(date)) - dayMs(BASE)) / DAY_MS);
/** "2027-03-28T10:30:00" → "2027-03-28T10:30" (wall-clock strings compare as text). */
const short = (wall) => wall.slice(0, 16);

const longDate = new Intl.DateTimeFormat('it-IT', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
const dateTitle = (date) => {
    const text = longDate.format(new Date(dayMs(date)));
    return text.charAt(0).toUpperCase() + text.slice(1);
};

/**
 * Day header = the member's photo (or initial) ringed in their calendar colour, with the name below. The
 * picture is decorative: the name is written right under it.
 */
const headerContent = (data, emptyLabel) => (arg) => {
    const column = data?.columns[columnOf(arg.date)];
    const wrap = document.createElement('span');
    wrap.className = 'avanti-team-header';
    if (column) {
        const avatar = document.createElement('span');
        avatar.className = 'avanti-team-avatar';
        avatar.style.setProperty('--event-color', column.color);
        avatar.setAttribute('aria-hidden', 'true');
        if (column.photo) {
            const img = document.createElement('img');
            img.src = column.photo;
            img.alt = '';
            img.width = 36;
            img.height = 36;
            img.loading = 'lazy';
            avatar.append(img);
        } else {
            avatar.textContent = column.name.trim().charAt(0).toUpperCase();
        }
        const name = document.createElement('span');
        name.className = 'avanti-team-name';
        name.textContent = column.name;
        name.title = column.name;
        wrap.append(avatar, name);
    } else if (data) {
        wrap.textContent = emptyLabel;
    }
    return { domNodes: [wrap] };
};

/**
 * @param {HTMLElement} el
 * @param {{timezone: string, date: string, full: boolean, labels: Object}} config
 * @param {{fetchTeam: Function, open: Function, create: Function, move: Function, toggleFull: Function, showView: Function}} handlers
 */
export function createTeamCalendar(el, config, handlers) {
    const labels = config.labels;
    const narrow = window.matchMedia('(max-width: 639px)').matches;
    const tooltip = createTooltip(labels);
    let full = Boolean(config.full);
    let date = config.date;
    /** Last CalendarPage::team payload; null while the first one loads. */
    let data = null;
    let loading = 0;

    const dayStart = () => `${date}T00:00`;
    const dayEnd = () => `${addDays(date, 1)}T00:00`;
    /** Real wall-clock string of `date` → the same time in column `index`. */
    const toColumn = (wall, index) => toWallClock(new Date(Date.parse(`${short(wall)}:00Z`) + dayMs(columnDate(index)) - dayMs(date)));
    /** Floating Date in a column → real wall-clock string on `date`. */
    const toReal = (value) => `${date}T${toWallClock(value).slice(11, 16)}`;

    const go = (target) => {
        date = target;
        load();
    };

    const customButtons = () => ({
        prev: { icon: 'chevron-left', hint: labels.previous, click: () => go(addDays(date, -1)) },
        next: { icon: 'chevron-right', hint: labels.next, click: () => go(addDays(date, 1)) },
        today: { text: labels.today, hint: labels.todayHint, click: () => go(nowDate()) },
        fullView: fullViewButton(labels, full, () => handlers.toggleFull()),
        // The other views live in the standard calendar (calendar.js): switch back on the day shown here.
        timeGridDay: { text: labels.day, hint: labels.viewHint.replace('$0', labels.day), click: () => handlers.showView('timeGridDay', date) },
        timeGridWeek: { text: labels.week, hint: labels.viewHint.replace('$0', labels.week), click: () => handlers.showView('timeGridWeek', date) },
        listMonth: { text: labels.month, hint: labels.viewHint.replace('$0', labels.month), click: () => handlers.showView('listMonth', date) },
    });
    const nowDate = () => shopNow(config.timezone).slice(0, 10);
    const views = 'timeGridDay,timeGridWeek,listMonth,teamDay';

    /** Every event of the day, moved into its member's column and clipped to the day. */
    const buildEvents = () => {
        if (!data) return [];
        const columns = data.columns;
        const index = new Map(columns.map((column, i) => [column.id, i]));
        const from = dayStart();
        const to = dayEnd();
        const now = short(shopNow(config.timezone));
        const events = [];

        const place = (event, i) => {
            const start = short(event.start);
            const end = short(event.end);
            if (end <= from || start >= to) return;
            const clipped = start < from || end > to;
            events.push({
                ...event,
                id: event.display === 'background' ? `${event.id}-${i}` : event.id,
                start: toColumn(clipped && start < from ? from : start, i),
                end: toColumn(clipped && end > to ? to : end, i),
                // A card cut at midnight would be moved with the wrong length: open it to change it instead.
                editable: Boolean(event.editable) && !clipped,
                extendedProps: { ...(event.extendedProps ?? {}), realStart: start, realEnd: end },
            });
        };

        for (const event of data.events) {
            const i = index.get(event.extendedProps.memberId);
            if (i !== undefined) place(event, i);
        }

        for (const block of data.blocks) {
            const member = block.extendedProps?.memberId;
            if (member === undefined) {
                columns.forEach((_, i) => place(block, i)); // closures: every column
            } else if (index.has(member)) {
                place(block, index.get(member));
            }
        }

        columns.forEach((column, i) => {
            // Outside the member's working hours: shaded like the business hours of the other views.
            let cursor = 0;
            for (const range of [...column.hours, { start: '24:00', end: '24:00' }]) {
                const start = toMinutes(range.start);
                if (start > cursor) {
                    events.push({
                        id: `off-${column.id}-${cursor}`,
                        start: `${columnDate(i)}T${toTime(cursor).slice(0, 5)}`,
                        end: start >= 24 * 60 ? `${columnDate(i + 1)}T00:00` : `${columnDate(i)}T${range.start.slice(0, 5)}`,
                        display: 'background',
                        classNames: ['avanti-off-hours'],
                    });
                }
                cursor = Math.max(cursor, toMinutes(range.end));
            }

            // The past: the whole column on an earlier day, the elapsed part of today.
            const until = date < now.slice(0, 10) ? to : (date === now.slice(0, 10) ? now : null);
            if (until) {
                events.push({
                    id: `elapsed-${column.id}`,
                    start: `${columnDate(i)}T00:00`,
                    end: toColumn(until, i),
                    display: 'background',
                    classNames: ['avanti-elapsed'],
                });
            }
        });

        return events;
    };

    /** Visible hours: the members' hours, widened to any appointment outside them (manual override). */
    const visibleHours = () => {
        let min = toMinutes(data.slotMinTime);
        let max = toMinutes(data.slotMaxTime);
        for (const event of data.events) {
            const start = short(event.start) < dayStart() ? dayStart() : short(event.start);
            const end = short(event.end) > dayEnd() ? null : short(event.end);
            min = Math.min(min, Math.floor(toMinutes(start.slice(11)) / 60) * 60);
            max = Math.max(max, end === null || end.slice(0, 10) !== date ? 24 * 60 : Math.ceil(toMinutes(end.slice(11)) / 60) * 60);
        }
        return { slotMinTime: toTime(min), slotMaxTime: toTime(Math.min(max, 24 * 60)) };
    };

    const calendar = new Calendar(el, {
        ...sharedOptions(config, tooltip),
        plugins: [timeGridPlugin, interactionPlugin],
        // No real day is on screen: nothing is "today" or "past" for FullCalendar (handled per column above).
        now: '1990-01-01T00:00:00Z',
        nowIndicator: false,
        initialView: 'teamDay',
        initialDate: BASE,
        visibleRange: { start: BASE, end: columnDate(1) },
        views: {
            teamDay: { type: 'timeGrid', buttonText: labels.team, eventMaxStack: 2 },
        },
        titleFormat: () => dateTitle(date),
        headerToolbar: narrow
            ? { left: 'prev,next', center: 'title', right: 'today fullView' }
            : { left: 'prev,next today', center: 'title', right: `fullView ${views}` },
        footerToolbar: narrow ? { center: views } : false,
        customButtons: customButtons(),
        dayHeaderContent: headerContent(null),
        events: (info, success) => success(buildEvents()),
        dateClick: (info) => {
            const column = data?.columns[columnOf(info.date)];
            if (column) handlers.create(toReal(quarterHour(info.date)), column.id);
        },
        eventClick: (info) => {
            info.jsEvent.preventDefault();
            tooltip.hide();
            handlers.open(info.event.id);
        },
        eventDrop: (info) => {
            const column = data?.columns[columnOf(info.event.start)];
            const moved = column && column.id !== info.event.extendedProps.memberId ? column.id : null;
            handlers.move(info, false, { start: toReal(info.event.start), end: null, member: moved });
        },
        eventResize: (info) => handlers.move(info, true, { start: toReal(info.event.start), end: info.event.end ? toReal(info.event.end) : null, member: null }),
    });

    calendar.render();

    /** Fetches the day and redraws; only the latest request wins when navigating quickly. */
    async function load() {
        const request = ++loading;
        const shown = date;
        let result = null;
        try {
            result = await handlers.fetchTeam(shown);
        } catch (e) {
            result = null;
        }
        if (request !== loading || !result) return;

        data = result;
        const count = Math.max(1, data.columns.length);
        el.style.setProperty('--team-min-width', `${3.5 * 16 + count * MIN_COLUMN_PX}px`);
        calendar.batchRendering(() => {
            calendar.setOption('titleFormat', () => dateTitle(shown));
            // New functions each time: FullCalendar only redraws the title and headers when they change.
            calendar.setOption('dayHeaderContent', headerContent(data, labels.teamEmpty));
            calendar.setOption('visibleRange', { start: BASE, end: columnDate(count) });
            const hours = visibleHours();
            calendar.setOption('slotMinTime', hours.slotMinTime);
            calendar.setOption('slotMaxTime', hours.slotMaxTime);
            calendar.refetchEvents();
        });
    }

    load();

    // Keep the greyed-out part of today in step with the clock.
    const tick = window.setInterval(() => calendar.refetchEvents(), 5 * 60 * 1000);

    return {
        calendar,
        get date() {
            return date;
        },
        refetch: () => load(),
        // One request brings appointments and blocks together: refetch() already covers both.
        refetchBlocks: () => {},
        setFull: (value) => {
            full = value;
            calendar.setOption('customButtons', customButtons());
            calendar.updateSize();
        },
        setHours: () => {},
        destroy: () => {
            window.clearInterval(tick);
            tooltip.destroy();
            calendar.destroy();
        },
    };
}
