/*
 * Shop calendar (FullCalendar, free plugins only). Loaded on demand by the `shopCalendar` Alpine
 * component in app.js, so other pages never download it.
 *
 * Timezone: the calendar runs in FullCalendar's UTC mode as a "floating" wall clock. The server sends
 * shop-local wall-clock strings without offset ("2027-03-28T10:30:00") and receives the same format
 * back; it converts to/from UTC with App\Domain\Calendar\WallClock (DST-safe). The browser timezone
 * never matters, and "now" is computed in the shop timezone with Intl.
 */
import { Calendar } from '@fullcalendar/core';
import itLocale from '@fullcalendar/core/locales/it';
import interactionPlugin from '@fullcalendar/interaction';
import listPlugin from '@fullcalendar/list';
import timeGridPlugin from '@fullcalendar/timegrid';
import '../css/calendar.css';

const pad = (n) => String(n).padStart(2, '0');

/** Floating Date → "YYYY-MM-DDTHH:mm" (shop wall clock). */
export const toWallClock = (date) =>
    `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}T${pad(date.getUTCHours())}:${pad(date.getUTCMinutes())}`;

const toLocalDate = (date) => toWallClock(date).slice(0, 10);

/** Current shop wall-clock time as a floating ISO string (for the "now" indicator and "today"). */
const shopNow = (timezone) => {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-CA', {
            timeZone: timezone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(new Date())
            .map((part) => [part.type, part.value]),
    );

    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}Z`;
};

const timeOfDay = (date) => date.getUTCHours() * 60 + date.getUTCMinutes();
const toTime = (minutes) => `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}:00`;
const toMinutes = (time) => {
    const [h, m] = time.split(':').map(Number);
    return h * 60 + m;
};

function eventContent(arg) {
    const props = arg.event.extendedProps;
    const body = document.createElement('div');
    body.className = 'avanti-event-body';

    const head = document.createElement('div');
    head.className = 'avanti-event-head';
    if (arg.timeText && arg.view.type !== 'listMonth') {
        const time = document.createElement('span');
        time.className = 'avanti-event-time';
        time.textContent = arg.timeText;
        head.append(time);
    }
    const badge = document.createElement('span');
    badge.className = 'avanti-event-badge';
    badge.textContent = props.statusLabel;
    head.append(badge);

    const title = document.createElement('div');
    title.className = 'avanti-event-title';
    title.textContent = arg.event.title;

    const meta = document.createElement('div');
    meta.className = 'avanti-event-meta';
    meta.textContent = [props.service, props.member].filter(Boolean).join(' · ');

    body.append(head, title, meta);

    return { domNodes: [body] };
}

/**
 * @param {HTMLElement} el
 * @param {{timezone: string, initialDate: ?string, businessHours: Array, slotMinTime: string, slotMaxTime: string, labels: Object}} config
 * @param {{fetch: Function, open: Function, create: Function, move: Function}} handlers
 */
export function createCalendar(el, config, handlers) {
    const labels = config.labels;
    let hours = { slotMinTime: config.slotMinTime, slotMaxTime: config.slotMaxTime };
    const narrow = window.matchMedia('(max-width: 639px)').matches;

    const calendar = new Calendar(el, {
        plugins: [timeGridPlugin, listPlugin, interactionPlugin],
        locale: itLocale,
        timeZone: 'UTC',
        now: () => shopNow(config.timezone),
        firstDay: 1,
        initialView: narrow ? 'timeGridDay' : 'timeGridWeek',
        initialDate: config.initialDate ?? undefined,
        headerToolbar: narrow
            ? { left: 'prev,next', center: 'title', right: 'today' }
            : { left: 'prev,next today', center: 'title', right: 'timeGridDay,timeGridWeek,listMonth' },
        footerToolbar: narrow ? { center: 'timeGridDay,timeGridWeek,listMonth' } : false,
        buttonText: { today: labels.today },
        // FullCalendar's Italian locale has no button hints: without these the icon-only prev/next
        // buttons would be announced in English.
        buttonHints: { prev: labels.previous, next: labels.next, today: labels.todayHint },
        viewHint: labels.viewHint,
        views: {
            timeGridDay: { buttonText: labels.day },
            timeGridWeek: { buttonText: labels.week },
            listMonth: { buttonText: labels.month },
        },
        noEventsContent: labels.empty,
        height: 'auto',
        allDaySlot: false,
        nowIndicator: true,
        slotDuration: '00:30:00',
        snapDuration: '00:05:00',
        slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        businessHours: config.businessHours,
        slotMinTime: hours.slotMinTime,
        slotMaxTime: hours.slotMaxTime,
        editable: true,
        eventInteractive: true,
        eventContent,
        eventDidMount: (arg) => {
            const p = arg.event.extendedProps;
            // dd/MM/yyyy HH:mm, as everywhere else in the UI.
            const time = arg.event.start ? toWallClock(arg.event.start).replace(/^(\d{4})-(\d{2})-(\d{2})T/, '$3/$2/$1 ') : '';
            arg.el.setAttribute('aria-label', [time, arg.event.title, p.service, p.member, p.statusLabel].filter(Boolean).join(', '));
            arg.el.style.setProperty('--event-color', p.color);
        },
        events: (info, success, failure) => {
            handlers.fetch(toLocalDate(info.start), toLocalDate(info.end)).then(success, failure);
        },
        // Appointments booked outside the usual hours (manual override) must stay visible.
        eventsSet: (events) => {
            if (!calendar.view.type.startsWith('timeGrid')) {
                return;
            }
            let min = toMinutes(hours.slotMinTime);
            let max = toMinutes(hours.slotMaxTime);
            for (const event of events) {
                if (!event.start || !event.end) continue;
                min = Math.min(min, Math.floor(timeOfDay(event.start) / 60) * 60);
                const end = toLocalDate(event.end) !== toLocalDate(event.start) ? 24 * 60 : timeOfDay(event.end);
                max = Math.max(max, Math.ceil(end / 60) * 60);
            }
            if (toTime(min) !== calendar.getOption('slotMinTime')) calendar.setOption('slotMinTime', toTime(min));
            if (toTime(max) !== calendar.getOption('slotMaxTime')) calendar.setOption('slotMaxTime', toTime(max));
        },
        dateClick: (info) => {
            if (info.view.type.startsWith('timeGrid')) {
                // Clicks snap to 5 minutes; start the new booking on the quarter hour that was clicked.
                const date = new Date(info.date.getTime());
                date.setUTCMinutes(date.getUTCMinutes() - (date.getUTCMinutes() % 15));
                handlers.create(toWallClock(date));
            }
        },
        eventClick: (info) => {
            info.jsEvent.preventDefault();
            handlers.open(info.event.id);
        },
        eventDrop: (info) => handlers.move(info, false),
        eventResize: (info) => handlers.move(info, true),
    });

    calendar.render();

    return {
        calendar,
        refetch: () => calendar.refetchEvents(),
        setHours: (detail) => {
            hours = { slotMinTime: detail.slotMinTime, slotMaxTime: detail.slotMaxTime };
            calendar.setOption('businessHours', detail.businessHours);
            calendar.setOption('slotMinTime', detail.slotMinTime);
            calendar.setOption('slotMaxTime', detail.slotMaxTime);
            calendar.refetchEvents();
        },
        destroy: () => calendar.destroy(),
    };
}
