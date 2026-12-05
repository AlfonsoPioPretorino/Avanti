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

export const toLocalDate = (date) => toWallClock(date).slice(0, 10);

/** Current shop wall-clock time as a floating ISO string (for the "now" indicator and "today"). */
export const shopNow = (timezone) => {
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

export const timeOfDay = (date) => date.getUTCHours() * 60 + date.getUTCMinutes();
export const toTime = (minutes) => `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}:00`;
export const toMinutes = (time) => {
    const [h, m] = time.split(':').map(Number);
    return h * 60 + m;
};

/** Background event greying the part of today that has already passed (past days are styled by CSS). */
const elapsedToday = (timezone) => (info, success) => {
    const now = shopNow(timezone).slice(0, 16);
    const today = now.slice(0, 10);
    const visible = today >= toLocalDate(info.start) && today < toLocalDate(info.end);

    success(visible ? [{ start: `${today}T00:00`, end: now, display: 'background', classNames: ['avanti-elapsed'] }] : []);
};

/** "2027-03-28T10:30" → "28/03/2027" / "10:30". */
const wallDate = (wall) => wall.slice(0, 10).split('-').reverse().join('/');
const wallTime = (wall) => wall.slice(11, 16);

/**
 * Shop wall-clock start / end of an event. The team view draws each member on a placeholder date
 * (calendar-team.js) and keeps the real times in `realStart` / `realEnd`.
 */
const wallRange = (event) => ({
    start: event.extendedProps.realStart ?? (event.start ? toWallClock(event.start) : null),
    end: event.extendedProps.realEnd ?? (event.end ? toWallClock(event.end) : null),
});

/**
 * Hover card with every detail of an appointment, whatever the size of its card (cards show fewer lines
 * when they are short). Mouse hover and keyboard focus; not on touch screens, where a tap opens the panel.
 * Visual only (aria-hidden): each card's aria-label already reads out the same details.
 */
export function createTooltip(labels) {
    const el = document.createElement('div');
    el.className = 'avanti-tooltip';
    el.setAttribute('aria-hidden', 'true');
    el.hidden = true;
    document.body.append(el);

    const line = (className, text) => {
        const node = document.createElement('div');
        node.className = className;
        node.textContent = text;
        return node;
    };

    const show = (event, anchor) => {
        if (!event.start || event.display === 'background') return;
        const p = event.extendedProps;
        const { start, end } = wallRange(event);

        const status = document.createElement('div');
        status.className = `avanti-tooltip-status avanti-status-${String(p.status ?? '').startsWith('cancelled') ? 'cancelled' : p.status}`;
        const dot = document.createElement('span');
        dot.className = 'avanti-event-dot';
        status.append(dot, document.createTextNode(p.statusLabel ?? ''));

        el.replaceChildren(
            line('avanti-tooltip-when', `${wallDate(start)} · ${wallTime(start)}${end ? `–${wallTime(end)}` : ''}`),
            line('avanti-tooltip-title', event.title),
            ...(p.service || p.member ? [line('avanti-tooltip-meta', [p.service, p.member].filter(Boolean).join(' · '))] : []),
            status,
            ...(p.unavailable ? [line('avanti-tooltip-unavailable', `⚠ ${labels.unavailable}`)] : []),
            line('avanti-tooltip-hint', labels.tooltipHint),
        );
        el.hidden = false;

        // Beside the card (right, else left), top-aligned, kept inside the viewport.
        const rect = anchor.getBoundingClientRect();
        const box = el.getBoundingClientRect();
        const gap = 8;
        const left = rect.right + gap + box.width <= window.innerWidth - gap
            ? rect.right + gap
            : Math.max(gap, rect.left - gap - box.width);
        const top = Math.min(Math.max(gap, rect.top), window.innerHeight - box.height - gap);
        el.style.left = `${Math.round(left)}px`;
        el.style.top = `${Math.round(top)}px`;
    };

    const hide = () => {
        el.hidden = true;
    };

    window.addEventListener('scroll', hide, { passive: true, capture: true });

    return {
        show,
        hide,
        destroy: () => {
            window.removeEventListener('scroll', hide, { capture: true });
            el.remove();
        },
    };
}

export const canHover = () => window.matchMedia('(hover: hover) and (pointer: fine)').matches;

export function eventContent(arg) {
    // Closures and time off (background events): just their label.
    if (arg.event.display === 'background') {
        if (!arg.event.title) return { domNodes: [] };
        const label = document.createElement('span');
        label.className = 'avanti-block-label';
        label.textContent = arg.event.title;
        label.title = arg.event.title;
        return { domNodes: [label] };
    }

    const props = arg.event.extendedProps;
    const body = document.createElement('div');
    body.className = 'avanti-event-body';

    const head = document.createElement('div');
    head.className = 'avanti-event-head';
    if (arg.timeText && arg.view.type !== 'listMonth') {
        const time = document.createElement('span');
        time.className = 'avanti-event-time';
        time.textContent = arg.timeText;
        // One-line cards show only the start: the card's height on the grid already says how long it is.
        const start = document.createElement('span');
        start.className = 'avanti-event-start';
        start.textContent = arg.timeText.split(' - ')[0];
        head.append(time, start);
    }
    const badge = document.createElement('span');
    badge.className = 'avanti-event-badge';
    badge.textContent = props.statusLabel;
    // Narrow cards show a coloured dot instead of a truncated label (the full status is in the aria-label).
    const dot = document.createElement('span');
    dot.className = 'avanti-event-dot';
    dot.title = props.statusLabel;
    dot.setAttribute('aria-hidden', 'true');
    head.append(badge, dot);

    const title = document.createElement('div');
    title.className = 'avanti-event-title';
    title.textContent = arg.event.title;

    const meta = document.createElement('div');
    meta.className = 'avanti-event-meta';
    meta.textContent = [props.service, props.member].filter(Boolean).join(' · ');

    body.append(head, title, meta);

    return { domNodes: [body] };
}

/** Shop wall-clock "now" without seconds ("2027-03-28T10:30"), comparable with wall-clock strings. */
const nowWall = (timezone) => shopNow(timezone).slice(0, 16);

/**
 * Options shared by the standard calendar and the team view: Italian locale, the floating wall clock,
 * time formats, appointment cards (content, colours, accessible label, hover card), crowded slots.
 *
 * @param {{timezone: string, labels: Object}} config
 * @param {ReturnType<typeof createTooltip>} tooltip
 */
export function sharedOptions(config, tooltip) {
    const labels = config.labels;

    return {
        locale: itLocale,
        timeZone: 'UTC',
        firstDay: 1,
        buttonText: { today: labels.today },
        // FullCalendar's Italian locale has no button hints: without these the icon-only prev/next
        // buttons would be announced in English.
        buttonHints: { prev: labels.previous, next: labels.next, today: labels.todayHint },
        viewHint: labels.viewHint,
        closeHint: labels.close,
        // Crowded time slots (e.g. many pending requests at once): cards sit side by side instead of
        // covering each other, at most `eventMaxStack` per slot; the rest goes behind a "+N" link that
        // opens a scrollable popover with the hidden appointments.
        slotEventOverlap: false,
        moreLinkClick: 'popover',
        moreLinkHint: (count) => (count === 1 ? labels.moreHintOne : labels.moreHint.replace('$0', String(count))),
        noEventsContent: labels.empty,
        height: 'auto',
        allDaySlot: false,
        slotDuration: '00:30:00',
        snapDuration: '00:05:00',
        slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        editable: true,
        eventInteractive: true,
        eventContent,
        // Appointments that are over are faded, like the past days behind them.
        eventClassNames: (arg) => {
            if (arg.event.display === 'background') return [];
            const { end } = wallRange(arg.event);
            return end && end.slice(0, 16) <= nowWall(config.timezone) ? ['avanti-event-past'] : [];
        },
        eventDidMount: (arg) => {
            if (arg.event.display === 'background') {
                // Absences in the "everyone" view are drawn in the member's colour.
                if (arg.event.extendedProps.color) arg.el.style.setProperty('--block-color', arg.event.extendedProps.color);
                return;
            }
            const p = arg.event.extendedProps;
            const { start } = wallRange(arg.event);
            // dd/MM/yyyy HH:mm, as everywhere else in the UI.
            const time = start ? start.replace(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2}).*$/, '$3/$2/$1 $4') : '';
            arg.el.setAttribute('aria-label', [time, arg.event.title, p.service, p.member, p.statusLabel, p.unavailable ? labels.unavailable : null].filter(Boolean).join(', '));
            arg.el.style.setProperty('--event-color', p.color);
            // Keyboard users get the same hover card while a card has focus.
            arg.el.addEventListener('focus', () => tooltip.show(arg.event, arg.el));
            arg.el.addEventListener('blur', () => tooltip.hide());
        },
        eventMouseEnter: (info) => {
            if (canHover()) tooltip.show(info.event, info.el);
        },
        eventMouseLeave: () => tooltip.hide(),
        eventDragStart: () => tooltip.hide(),
        eventResizeStart: () => tooltip.hide(),
    };
}

/** "Schermo intero" / "Esci" toolbar button. */
export const fullViewButton = (labels, full, toggle) => ({
    text: full ? labels.exitFullView : labels.fullView,
    hint: full ? labels.exitFullViewHint : labels.fullViewHint,
    click: toggle,
});

/** Clicks snap to 5 minutes; a new booking starts on the quarter hour that was clicked. */
export const quarterHour = (date) => {
    const copy = new Date(date.getTime());
    copy.setUTCMinutes(copy.getUTCMinutes() - (copy.getUTCMinutes() % 15));
    return copy;
};

/**
 * @param {HTMLElement} el
 * @param {{timezone: string, initialDate: ?string, initialView: ?string, full: boolean, teamView: boolean, businessHours: Array, slotMinTime: string, slotMaxTime: string, labels: Object}} config
 * @param {{fetch: Function, fetchBlocks: Function, open: Function, create: Function, move: Function, toggleFull: Function, showTeam: Function}} handlers
 */
export function createCalendar(el, config, handlers) {
    const labels = config.labels;
    let hours = { slotMinTime: config.slotMinTime, slotMaxTime: config.slotMaxTime };
    const narrow = window.matchMedia('(max-width: 639px)').matches;
    let full = Boolean(config.full);
    const tooltip = createTooltip(labels);
    const views = `timeGridDay,timeGridWeek,listMonth${config.teamView ? ',teamDay' : ''}`;
    const customButtons = () => ({
        fullView: fullViewButton(labels, full, () => handlers.toggleFull()),
        // Team view (calendar-team.js): opens on the day shown here (today when it is in the visible range).
        ...(config.teamView ? {
            teamDay: { text: labels.team, hint: labels.teamHint, click: () => handlers.showTeam(focusDate()) },
        } : {}),
    });
    const focusDate = () => {
        const today = nowWall(config.timezone).slice(0, 10);
        const { activeStart, activeEnd } = calendar.view;
        return today >= toLocalDate(activeStart) && today < toLocalDate(activeEnd) ? today : toLocalDate(calendar.getDate());
    };

    const calendar = new Calendar(el, {
        ...sharedOptions(config, tooltip),
        plugins: [timeGridPlugin, listPlugin, interactionPlugin],
        now: () => shopNow(config.timezone),
        initialView: config.initialView ?? (narrow ? 'timeGridDay' : 'timeGridWeek'),
        initialDate: config.initialDate ?? undefined,
        headerToolbar: narrow
            ? { left: 'prev,next', center: 'title', right: 'today fullView' }
            : { left: 'prev,next today', center: 'title', right: `fullView ${views}` },
        customButtons: customButtons(),
        footerToolbar: narrow ? { center: views } : false,
        views: {
            timeGridDay: { buttonText: labels.day, eventMaxStack: narrow ? 2 : 4 },
            timeGridWeek: { buttonText: labels.week, eventMaxStack: 2 },
            listMonth: { buttonText: labels.month },
        },
        nowIndicator: true,
        businessHours: config.businessHours,
        slotMinTime: hours.slotMinTime,
        slotMaxTime: hours.slotMaxTime,
        eventSources: [
            {
                id: 'appointments',
                events: (info, success, failure) => {
                    handlers.fetch(toLocalDate(info.start), toLocalDate(info.end)).then(success, failure);
                },
            },
            {
                // Closures and time off (CalendarBlocks), drawn behind the appointments.
                id: 'blocks',
                events: (info, success, failure) => {
                    handlers.fetchBlocks(toLocalDate(info.start), toLocalDate(info.end)).then(success, failure);
                },
            },
            { id: 'elapsed', events: elapsedToday(config.timezone) },
        ],
        // Appointments booked outside the usual hours (manual override) must stay visible.
        eventsSet: (events) => {
            if (!calendar.view.type.startsWith('timeGrid')) {
                return;
            }
            let min = toMinutes(hours.slotMinTime);
            let max = toMinutes(hours.slotMaxTime);
            for (const event of events) {
                if (!event.start || !event.end || event.display === 'background') continue;
                min = Math.min(min, Math.floor(timeOfDay(event.start) / 60) * 60);
                const end = toLocalDate(event.end) !== toLocalDate(event.start) ? 24 * 60 : timeOfDay(event.end);
                max = Math.max(max, Math.ceil(end / 60) * 60);
            }
            if (toTime(min) !== calendar.getOption('slotMinTime')) calendar.setOption('slotMinTime', toTime(min));
            if (toTime(max) !== calendar.getOption('slotMaxTime')) calendar.setOption('slotMaxTime', toTime(max));
        },
        dateClick: (info) => {
            if (info.view.type.startsWith('timeGrid')) {
                handlers.create(toWallClock(quarterHour(info.date)));
            }
        },
        eventClick: (info) => {
            info.jsEvent.preventDefault();
            tooltip.hide();
            handlers.open(info.event.id);
        },
        eventDrop: (info) => handlers.move(info, false),
        eventResize: (info) => handlers.move(info, true),
    });

    calendar.render();

    // Keep the greyed-out part of today in step with the clock.
    const tick = window.setInterval(() => calendar.getEventSourceById('elapsed')?.refetch(), 5 * 60 * 1000);

    return {
        calendar,
        refetch: () => calendar.getEventSourceById('appointments')?.refetch(),
        refetchBlocks: () => calendar.getEventSourceById('blocks')?.refetch(),
        setFull: (value) => {
            full = value;
            calendar.setOption('customButtons', customButtons());
            calendar.updateSize();
        },
        setHours: (detail) => {
            hours = { slotMinTime: detail.slotMinTime, slotMaxTime: detail.slotMaxTime };
            calendar.setOption('businessHours', detail.businessHours);
            calendar.setOption('slotMinTime', detail.slotMinTime);
            calendar.setOption('slotMaxTime', detail.slotMaxTime);
            calendar.refetchEvents();
        },
        destroy: () => {
            window.clearInterval(tick);
            tooltip.destroy();
            calendar.destroy();
        },
    };
}
