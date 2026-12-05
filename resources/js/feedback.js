/*
 * Pilot feedback, browser side (docs/10-PILOT-FEEDBACK.md §3, §6.2–6.3).
 *
 * Trail recorder: started only when the feedback widget ([data-feedback-widget]) is on the page. Keeps the last
 * 30 events in sessionStorage (`avanti.feedback.trail`, per tab), consecutive identical events collapsed with a
 * counter `n`. Events: {at (ms), type, …, n}
 *   view  {path}                  page load, history.pushState, popstate
 *   click {tag, wire?, href?}     buttons and links only: element name, wire:click / wire:submit method (no
 *                                 parameters) or the link's path. Never visible text or field values.
 *   error {message, file?, line?} window errors and unhandled promise rejections (message ≤ 200 characters)
 *   http  {status, path}          failed fetch requests (Livewire included): status or "network", path only
 * Nothing leaves the browser until the user presses "Invia" (the server validates everything again:
 * App\Domain\Feedback\BrowserTrail).
 *
 * Redaction (same rules as App\Domain\Feedback\TrailRedactor): query parameters whose name contains token,
 * signature, email, password or hash → "…"; route parameters named token/hash → "…" using the route templates
 * the widget renders in data-redact-routes.
 */

const STORAGE_KEY = 'avanti.feedback.trail';
const MAX_EVENTS = 30;
const MASK = '…';
const SENSITIVE_QUERY = ['token', 'signature', 'email', 'password', 'hash'];
const SENSITIVE_PARAMS = ['token', 'hash'];
const METHOD_NAME = /^[A-Za-z_$][\w$.]{0,63}$/;
const CLICKABLE = 'button, a[href], [role="button"], input[type="submit"], input[type="button"], summary';

let templates = [];
let started = false;

function read() {
    try {
        const events = JSON.parse(window.sessionStorage.getItem(STORAGE_KEY) ?? '[]');
        return Array.isArray(events) ? events : [];
    } catch {
        return [];
    }
}

function write(events) {
    try {
        window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(events.slice(-MAX_EVENTS)));
    } catch {
        // Storage full or disabled: the trail is best effort.
    }
}

function same(a, b) {
    const keys = new Set([...Object.keys(a), ...Object.keys(b)]);
    for (const key of keys) {
        if (key === 'at' || key === 'n') continue;
        if (a[key] !== b[key]) return false;
    }
    return true;
}

function record(event) {
    const events = read();
    const entry = { at: Date.now(), ...event };
    const last = events[events.length - 1];

    if (last && same(last, entry)) {
        last.n = (Number(last.n) || 1) + 1;
        last.at = entry.at;
    } else {
        events.push({ ...entry, n: 1 });
    }

    write(events);
}

function redactQuery(search) {
    const query = search.startsWith('?') ? search.slice(1) : search;
    if (query === '') return '';

    return query.split('&').filter((pair) => pair !== '').map((pair) => {
        const index = pair.indexOf('=');
        const key = index === -1 ? pair : pair.slice(0, index);
        let name = key;
        try {
            name = decodeURIComponent(key.replace(/\+/g, ' '));
        } catch {
            // keep the raw key
        }
        name = name.toLowerCase();
        if (SENSITIVE_QUERY.some((word) => name.includes(word))) return `${key}=${MASK}`;
        return pair;
    }).join('&');
}

function isParam(segment) {
    return segment.startsWith('{') && segment.endsWith('}');
}

function redactPath(path) {
    const parts = path.replace(/^\/+|\/+$/g, '').split('/');

    for (const template of templates) {
        const segments = template.replace(/^\/+|\/+$/g, '').split('/');
        if (segments.length !== parts.length) continue;

        const matches = segments.every((segment, i) => isParam(segment)
            ? parts[i] !== ''
            : segment.toLowerCase() === parts[i].toLowerCase());
        if (! matches) continue;

        segments.forEach((segment, i) => {
            const name = segment.slice(1, -1).replace(/[:?].*$/, '').toLowerCase();
            if (isParam(segment) && SENSITIVE_PARAMS.includes(name)) parts[i] = MASK;
        });
        break;
    }

    return '/' + parts.join('/');
}

/** Same-origin "path?query", redacted; null for other origins or garbage. */
export function redactUrl(input, withQuery = true) {
    let url;
    try {
        url = new URL(input, window.location.href);
    } catch {
        return null;
    }
    if (url.origin !== window.location.origin) return null;

    const query = withQuery ? redactQuery(url.search) : '';
    return (redactPath(url.pathname) + (query ? `?${query}` : '')).slice(0, 2048);
}

function wireMethod(element) {
    const fromAttributes = (el) => {
        for (const attribute of el?.attributes ?? []) {
            if (attribute.name.startsWith('wire:click') || attribute.name.startsWith('wire:submit')) {
                const method = attribute.value.split('(')[0].trim();
                return METHOD_NAME.test(method) ? method : null;
            }
        }
        return null;
    };

    const own = fromAttributes(element);
    if (own) return own;

    // A submit button: the form's wire:submit.
    const isSubmit = (element.tagName === 'BUTTON' && (element.getAttribute('type') ?? 'submit') === 'submit')
        || (element.tagName === 'INPUT' && element.type === 'submit');
    return isSubmit ? fromAttributes(element.form) : null;
}

function onClick(event) {
    const target = event.target instanceof Element ? event.target : null;
    const element = target?.closest(CLICKABLE);
    if (! element || element.closest('[data-feedback-widget]')) return;

    const click = { type: 'click', tag: element.tagName.toLowerCase() };
    const wire = wireMethod(element);
    if (wire) click.wire = wire;
    if (element.tagName === 'A') {
        const href = redactUrl(element.getAttribute('href') ?? '', false);
        if (href) click.href = href;
    }

    record(click);
}

function message(value) {
    const text = value instanceof Error ? value.message : (typeof value === 'string' ? value : String(value?.message ?? value ?? ''));
    return text.replace(/[\u0000-\u001F\u007F]+/g, ' ').trim().slice(0, 200);
}

function scriptPath(file) {
    if (! file) return undefined;
    try {
        return new URL(file, window.location.href).pathname.slice(0, 200);
    } catch {
        return undefined;
    }
}

function onError(event) {
    // Resource load errors (img, script) bubble here without a message: ignored.
    if (! event.message) return;
    const error = { type: 'error', message: message(event.message) };
    const file = scriptPath(event.filename);
    if (file) error.file = file;
    if (Number.isInteger(event.lineno)) error.line = event.lineno;
    record(error);
}

function onRejection(event) {
    const text = message(event.reason);
    if (text) record({ type: 'error', message: text });
}

function requestUrl(input) {
    if (typeof input === 'string') return input;
    if (input instanceof URL) return input.href;
    return input?.url ?? '';
}

function wrapFetch() {
    const original = window.fetch;
    if (typeof original !== 'function' || original.avantiFeedback) return;

    const wrapped = async function (input, init) {
        let response;
        try {
            response = await original.call(this, input, init);
        } catch (error) {
            if (error?.name !== 'AbortError') {
                const path = redactUrl(requestUrl(input), false);
                if (path) record({ type: 'http', status: 'network', path });
            }
            throw error;
        }

        if (! response.ok) {
            const path = redactUrl(requestUrl(input), false);
            if (path) record({ type: 'http', status: response.status, path });
        }

        return response;
    };
    wrapped.avantiFeedback = true;
    window.fetch = wrapped;
}

function recordView() {
    const path = redactUrl(window.location.href);
    if (path) record({ type: 'view', path });
}

function start() {
    const widget = document.querySelector('[data-feedback-widget]');
    if (! widget || started) return;
    started = true;

    try {
        templates = JSON.parse(widget.dataset.redactRoutes ?? '[]');
    } catch {
        templates = [];
    }

    recordView();
    document.addEventListener('click', onClick, { capture: true });
    window.addEventListener('error', onError);
    window.addEventListener('unhandledrejection', onRejection);
    window.addEventListener('popstate', recordView);
    wrapFetch();

    const pushState = window.history.pushState;
    window.history.pushState = function (...args) {
        const result = pushState.apply(this, args);
        recordView();
        return result;
    };
}

/** Current page context sent with a report. */
function context() {
    return {
        url: redactUrl(window.location.href) ?? '',
        viewport: `${Math.round(window.innerWidth)}x${Math.round(window.innerHeight)}`,
        language: (navigator.language ?? '').slice(0, 20),
    };
}

window.avantiFeedback = {
    trail: () => read(),
    context,
    clear: () => write([]),
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
// Pages reached with wire:navigate may bring the widget along later.
document.addEventListener('livewire:navigated', start);

/*
 * Alpine component of the widget (resources/views/livewire/feedback/report-widget.blade.php).
 */
/* First-visit explanation of the button (docs/10-PILOT-FEEDBACK.md §3). */
const INTRO_KEY = 'avanti.feedback.intro';

function introSeen() {
    try {
        return window.localStorage?.getItem(INTRO_KEY) === '1';
    } catch {
        return false;
    }
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('feedbackWidget', (config) => ({
        lift: 0,
        // First-visit explanation: spotlight on the button + a short card, once per browser.
        intro: false,
        spot: { x: 0, y: 0, r: 0, bottom: 0, right: 0 },
        introTimer: null,
        sending: false,
        serverEvents: null,
        browserEvents: [],
        context: context(),
        frame: null,
        observer: null,

        init() {
            this.measure = () => {
                if (this.frame) return;
                this.frame = window.requestAnimationFrame(() => {
                    this.frame = null;
                    this.lift = this.avoidance();
                    if (this.intro) this.$nextTick(() => this.placeSpot());
                });
            };
            window.addEventListener('scroll', this.measure, { passive: true });
            window.addEventListener('resize', this.measure);
            if ('ResizeObserver' in window) {
                this.observer = new ResizeObserver(this.measure);
                this.observer.observe(document.body);
            }
            this.mutations = new MutationObserver(this.measure);
            // Livewire morphs (e.g. the booking wizard changing step) add or remove the bars.
            this.mutations.observe(document.body, { childList: true, subtree: true });
            this.measure();
            this.scheduleIntro();
        },

        destroy() {
            window.clearTimeout(this.introTimer);
            window.removeEventListener('scroll', this.measure);
            window.removeEventListener('resize', this.measure);
            this.observer?.disconnect();
            this.mutations?.disconnect();
            if (this.frame) window.cancelAnimationFrame(this.frame);
        },

        /* Pixels to lift the button: the tallest visible [data-feedback-avoid] touching the bottom of the screen. */
        avoidance() {
            const height = window.innerHeight;
            let lift = 0;
            document.querySelectorAll('[data-feedback-avoid]').forEach((element) => {
                if (element.closest('[data-feedback-widget]')) return;
                const rect = element.getBoundingClientRect();
                if (rect.width === 0 || rect.height === 0) return;
                const style = window.getComputedStyle(element);
                if (style.visibility === 'hidden' || style.display === 'none') return;
                if (rect.bottom >= height - 2 && rect.top < height) {
                    lift = Math.max(lift, Math.ceil(height - rect.top));
                }
            });
            return lift;
        },

        /* Shown once per browser, a moment after the first page load, never over an open dialog. */
        scheduleIntro() {
            if (introSeen()) return;
            this.introTimer = window.setTimeout(() => {
                if (introSeen() || document.querySelector('[data-modal-open]')) return;
                if (! this.placeSpot()) return;
                this.intro = true;
                this.$nextTick(() => this.$refs.introOk?.focus());
            }, 1200);
        },

        /* Centres the spotlight on the button; false when the button is not visible. */
        placeSpot() {
            const fab = this.$refs.fab;
            const rect = fab?.getBoundingClientRect();
            if (! rect || rect.width === 0) return false;
            this.spot = {
                x: rect.left + rect.width / 2,
                y: rect.top + rect.height / 2,
                r: rect.width / 2 + 10,
                bottom: Math.round(window.innerHeight - rect.top + 18),
                right: Math.max(12, Math.round(window.innerWidth - rect.right)),
            };
            return true;
        },

        dismissIntro(openForm = false) {
            if (! this.intro) return;
            this.intro = false;
            try {
                window.localStorage?.setItem(INTRO_KEY, '1');
            } catch {
                // Private mode: the explanation may show again, nothing else breaks.
            }
            if (openForm) {
                this.openForm();
            } else {
                // After Alpine has removed the card (which held the focus), so keyboard users land on the button.
                const fab = this.$refs.fab;
                window.setTimeout(() => fab?.focus(), 0);
            }
        },

        openForm() {
            this.context = context();
            this.browserEvents = read();
            this.serverEvents = null;
            this.$dispatch('open-modal', config.modal);
        },

        async loadPreview() {
            this.context = context();
            this.browserEvents = read();
            try {
                this.serverEvents = await this.$wire.preview();
            } catch {
                this.serverEvents = [];
            }
        },

        async submit() {
            if (this.sending) return;
            this.sending = true;
            try {
                const trail = this.$wire.includeTrail ? read() : [];
                await this.$wire.send(trail, context());
            } finally {
                this.sending = false;
            }
        },

        time(at) {
            return new Date(at).toLocaleTimeString('it-IT', { hour12: false });
        },

        times(n) {
            return n > 1 ? ' ' + config.labels.times.replace(':n', n) : '';
        },

        describeServer(event) {
            const calls = (event.calls ?? []).length ? ` · ${event.calls.join(', ')}` : '';
            return `${this.time(event.at * 1000)} ${event.method} ${event.path} → ${event.status}${calls}${this.times(event.n)}`;
        },

        describeBrowser(event) {
            const label = config.labels.events[event.type] ?? event.type;
            let detail = '';
            switch (event.type) {
                case 'view':
                    detail = event.path;
                    break;
                case 'click':
                    detail = [event.tag, event.wire, event.href].filter(Boolean).join(' ');
                    break;
                case 'error':
                    detail = [event.message, event.file ? `${event.file}${event.line ? ':' + event.line : ''}` : ''].filter(Boolean).join(' – ');
                    break;
                case 'http':
                    detail = `${event.status === 'network' ? config.labels.events.network : event.status} ${event.path}`;
                    break;
            }
            return `${this.time(event.at)} ${label}: ${detail}${this.times(event.n)}`;
        },
    }));
});
