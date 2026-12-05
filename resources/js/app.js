// Pilot feedback: browser trail recorder + widget (docs/10-PILOT-FEEDBACK.md), idle unless the widget is on the page.
import './feedback';

/*
 * Alpine components (Alpine is bundled with Livewire and started after this module has run).
 */
document.addEventListener('alpine:init', () => {
    /*
     * Shop calendar (livewire/shop/calendar/calendar-page). FullCalendar lives in a separate chunk
     * loaded only here. Server calls go through the CalendarPage component ($wire).
     */
    window.Alpine.data('shopCalendar', (config) => ({
        ready: false,
        pending: null,
        doubleBook: false,
        instance: null,
        toWallClock: null,
        // Full view: the calendar covers the page with taller rows. Remembered per device.
        full: window.localStorage?.getItem('avanti.calendar.full') === '1',
        // 'calendar' (day / week / month, calendar.js) or 'team' (one column per member, calendar-team.js).
        // Remembered per device; the team view only exists for members who see every calendar.
        mode: config.teamView && window.localStorage?.getItem('avanti.calendar.mode') === 'team' ? 'team' : 'calendar',

        async init() {
            const { toWallClock } = await import('./calendar.js');
            this.toWallClock = toWallClock;
            this.lockScroll();
            await this.mount(this.mode, { date: config.initialDate ?? null, view: null });
            this.ready = true;
            this.$wire.$watch('showCancelled', () => this.refetch());
            this.startLiveUpdates();
        },

        /** (Re)creates the calendar in the given mode, on `date` (null = default) and, for the standard one, `view`. */
        async mount(mode, { date, view }) {
            const handlers = {
                toggleFull: () => this.setFull(! this.full),
                open: (ulid) => window.Livewire.dispatch('open-appointment', { ulid }),
                move: (info, resized, wall) => this.move(info, resized, wall),
            };
            this.instance?.destroy();
            this.instance = null;

            if (mode === 'team') {
                const { createTeamCalendar } = await import('./calendar-team.js');
                this.instance = createTeamCalendar(this.$refs.calendar, {
                    ...config,
                    full: this.full,
                    date: date ?? this.today(),
                }, {
                    ...handlers,
                    fetchTeam: (day) => this.$wire.team(day),
                    create: (start, memberId) => window.Livewire.dispatch('open-manual-booking', { start, memberId }),
                    showView: (name, day) => this.switchMode('calendar', { date: day, view: name }),
                });
            } else {
                const { createCalendar } = await import('./calendar.js');
                this.instance = createCalendar(this.$refs.calendar, {
                    ...config,
                    full: this.full,
                    initialDate: date,
                    initialView: view,
                }, {
                    ...handlers,
                    fetch: (start, end) => this.$wire.events(start, end),
                    fetchBlocks: (start, end) => this.$wire.blocks(start, end),
                    create: (start) => window.Livewire.dispatch('open-manual-booking', { start, memberId: this.$wire.member || null }),
                    showTeam: (day) => this.switchMode('team', { date: day, view: null }),
                });
            }

            this.mode = mode;
            this.$refs.calendar.classList.toggle('avanti-calendar--team', mode === 'team');
            window.dispatchEvent(new CustomEvent('calendar-mode', { detail: { team: mode === 'team' } }));
        },

        async switchMode(mode, target) {
            window.localStorage?.setItem('avanti.calendar.mode', mode);
            await this.mount(mode, target);
            this.$nextTick(() => this.$refs.calendar.querySelector(`.fc-${mode === 'team' ? 'teamDay' : target.view}-button`)?.focus());
        },

        /** Today in the shop timezone ("Y-m-d"). */
        today() {
            return new Intl.DateTimeFormat('en-CA', { timeZone: config.timezone }).format(new Date());
        },

        destroy() {
            document.documentElement.classList.remove('overflow-hidden');
            window.clearInterval(this.liveTimer);
            document.removeEventListener('visibilitychange', this.onVisible);
            this.instance?.destroy();
        },

        /*
         * Live updates (CalendarPage::version): a tiny request every `pollSeconds` while the tab is visible,
         * and right away when it becomes visible again. Only a changed fingerprint refetches the events.
         */
        liveTimer: null,
        liveVersion: null,
        liveLatestId: null,
        onVisible: null,

        startLiveUpdates() {
            const seconds = Number(config.pollSeconds) || 0;
            if (seconds <= 0) return;
            this.onVisible = () => {
                if (document.visibilityState === 'visible') this.checkForChanges();
            };
            document.addEventListener('visibilitychange', this.onVisible);
            this.liveTimer = window.setInterval(() => {
                if (document.visibilityState === 'visible') this.checkForChanges();
            }, seconds * 1000);
            this.checkForChanges();
        },

        // After a change made on this page (calendar-refresh): take the new fingerprint as known, so our
        // own manual booking is not announced as a "new booking". Never dispatches (no loop).
        async syncVersion() {
            if (this.liveVersion === null) return;
            try {
                const result = await this.$wire.version();
                if (result) {
                    this.liveVersion = result.version;
                    this.liveLatestId = result.latestId;
                }
            } catch (e) {
                // Next poll catches up.
            }
        },

        async checkForChanges() {
            let result = null;
            try {
                result = await this.$wire.version();
            } catch (e) {
                return;
            }
            if (! result) return;

            const first = this.liveVersion === null;
            const changed = ! first && result.version !== this.liveVersion;
            const newBooking = ! first && result.latestId > this.liveLatestId;
            this.liveVersion = result.version;
            this.liveLatestId = result.latestId;
            if (! changed) return;

            // Appointments + the pending requests banner (calendar-refresh), then closures and time off.
            window.Livewire.dispatch('calendar-refresh');
            this.instance?.refetchBlocks();
            if (newBooking) this.toast('info', config.labels.newBooking);
        },

        setFull(value) {
            this.full = value;
            window.localStorage?.setItem('avanti.calendar.full', value ? '1' : '0');
            this.lockScroll();
            // After Alpine has applied the classes, so FullCalendar measures the new size.
            this.$nextTick(() => this.instance?.setFull(value));
        },

        lockScroll() {
            document.documentElement.classList.toggle('overflow-hidden', this.full);
        },

        refetch() {
            this.instance?.refetch();
        },

        refreshed() {
            this.refetch();
            this.syncVersion();
        },

        setHours(detail) {
            this.instance?.setHours(Array.isArray(detail) ? detail[0] : detail);
        },

        toast(type, message) {
            if (message) window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));
        },

        /*
         * Drag & drop / resize. `wall` = shop wall-clock times already worked out by the team view, with the
         * member of the column the card was dropped on (null = same member).
         */
        async move(info, resized, wall = null) {
            const args = wall ? [info.event.id, wall.start, resized ? wall.end : null] : [
                info.event.id,
                this.toWallClock(info.event.start),
                resized && info.event.end ? this.toWallClock(info.event.end) : null,
            ];

            await this.send(info, args, false, false, wall?.member ?? null);
        },

        async send(info, args, confirmed, doubleBook, member = null) {
            let result = null;
            try {
                result = await this.$wire.move(...args, confirmed, doubleBook, member);
            } catch (e) {
                result = null;
            }

            if (result?.status === 'ok') {
                this.toast('success', result.message);
                this.refetch();
                return;
            }

            // Also after a confirmation: something new may have come up meanwhile (e.g. a concurrent booking).
            if (result?.status === 'conflicts') {
                this.doubleBook = false;
                this.pending = { info, args, result, member };
                return;
            }

            info.revert();
            this.toast('error', result?.message ?? config.labels.error);
        },

        async confirmMove() {
            const pending = this.pending;
            this.pending = null;
            if (pending) await this.send(pending.info, pending.args, true, this.doubleBook, pending.member);
        },

        cancelMove() {
            this.pending?.info.revert();
            this.pending = null;
        },
    }));

    /*
     * Maps (Leaflet chunk in map.js, loaded only when a map is shown). `shopMap` waits until the map
     * scrolls into view (x-intersect), so OSM tiles are requested only when actually seen.
     */
    window.Alpine.data('shopMap', (config) => ({
        map: null,

        async show() {
            if (this.map) return;
            const { createShopMap } = await import('./map.js');
            this.map = createShopMap(this.$refs.map, config);
        },

        destroy() {
            this.map?.remove();
        },
    }));

    // Shop settings: click/drag the pin, then "Salva posizione" ($wire.saveLocation).
    window.Alpine.data('locationPicker', (config) => ({
        map: null,
        lat: config.lat,
        lng: config.lng,
        dirty: false,

        async init() {
            const { createLocationPicker } = await import('./map.js');
            this.map = createLocationPicker(this.$refs.map, config, (lat, lng) => {
                this.lat = lat;
                this.lng = lng;
                this.dirty = true;
            });
        },

        async save() {
            if (! this.dirty) return;
            await this.$wire.saveLocation(this.lat, this.lng);
            this.dirty = false;
        },

        destroy() {
            this.map?.remove();
        },
    }));

    /*
     * Map of the search results (docs/08-MAP-SEARCH.md). Desktop: loaded after the list; phone: when
     * "Mappa" is tapped. Pins and cards come from the Search component's JSON methods (no re-render);
     * the component announces filter changes with the `search-map` event (`state.key` changes only
     * when the filters do, not with the page). The Leaflet controller stays outside Alpine's proxies.
     */
    window.Alpine.data('searchMap', (config) => {
        let controller = null;
        let pinsRequest = 0;
        const desktop = window.matchMedia('(min-width: 1024px)');

        return {
            view: 'list',
            state: config.state,
            loaded: false,
            loading: false,
            moved: false,
            zoomOk: true,
            capped: false,
            empty: false,
            notice: '',
            card: null,
            cardLoading: false,

            init() {
                this.$wire.$on('search-map', (event) => this.update(event.state ?? event[0]?.state));
                if (desktop.matches) this.load();
                this.onBreakpoint = (event) => {
                    if (event.matches) this.load().then(() => controller?.resize());
                };
                desktop.addEventListener('change', this.onBreakpoint);
            },

            show(view) {
                this.view = view;
                if (view === 'map') this.$nextTick(() => this.load().then(() => controller?.resize()));
            },

            async load() {
                if (controller || this.loading) return;
                this.loading = true;
                try {
                    const { createSearchMap } = await import('./map.js');
                    controller = await createSearchMap(this.$refs.map, config, {
                        onUserMove: (zoomOk) => {
                            this.moved = true;
                            this.zoomOk = zoomOk;
                        },
                        onPin: (slug) => this.openCard(slug),
                    });
                    this.loaded = true;
                    controller.place(this.state);
                    await this.fetchPins();
                } catch {
                    this.notice = config.labels.error;
                } finally {
                    this.loading = false;
                }
            },

            async update(state) {
                if (! state || state.key === this.state.key) return;
                this.state = state;
                this.card = null;
                this.moved = false;
                if (! controller) return;
                // After "Cerca in quest'area" the map is already where the visitor wants it.
                controller.place(state, state.mode === 'area');
                await this.fetchPins();
            },

            async fetchPins() {
                const request = ++pinsRequest;
                try {
                    const result = await this.$wire.mapPins();
                    if (request !== pinsRequest || ! controller) return;  // a newer search won
                    if (result?.limited) {
                        this.notice = config.labels.limited;
                        return;
                    }
                    this.notice = '';
                    this.capped = Boolean(result?.capped);
                    this.empty = (result?.pins ?? []).length === 0;
                    controller.setPins(result?.pins ?? [], this.state.mode === 'all');
                } catch {
                    if (request === pinsRequest) this.notice = config.labels.error;
                }
            },

            async searchHere() {
                if (! controller || ! this.zoomOk) return;
                const b = controller.bounds();
                this.moved = false;
                await this.$wire.searchArea(b.south, b.west, b.north, b.east);
            },

            async openCard(slug) {
                this.card = { slug };
                this.cardLoading = true;
                try {
                    const card = await this.$wire.mapCard(slug);
                    if (this.card?.slug !== slug) return;
                    this.card = card ? { ...card, slug } : { slug, missing: true };
                } catch {
                    if (this.card?.slug === slug) this.card = { slug, missing: true };
                }
                if (this.card?.slug !== slug) return;
                this.cardLoading = false;
                this.$nextTick(() => this.$refs.cardClose?.focus());
            },

            closeCard() {
                this.card = null;
            },

            destroy() {
                desktop.removeEventListener('change', this.onBreakpoint);
                controller?.destroy();
                controller = null;
            },
        };
    });

    /*
     * Search "Vicino a me": asks the browser for the position only on click, rounds it to ~100 m and
     * hands it to the Search component ($wire.locate). Nothing is stored: the position lives in the
     * component state of this page only.
     */
    window.Alpine.data('nearMe', (labels) => ({
        busy: false,
        error: '',

        locate() {
            this.error = '';
            if (! ('geolocation' in navigator)) {
                this.error = labels.unsupported;
                return;
            }
            this.busy = true;
            navigator.geolocation.getCurrentPosition(
                async (position) => {
                    const round = (n) => Math.round(n * 1000) / 1000;
                    try {
                        await this.$wire.locate(round(position.coords.latitude), round(position.coords.longitude));
                    } finally {
                        this.busy = false;
                    }
                },
                (failure) => {
                    this.busy = false;
                    this.error = failure.code === 1 ? labels.denied : labels.unavailable;
                },
                { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 },
            );
        },
    }));
});
