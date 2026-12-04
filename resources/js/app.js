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

        async init() {
            const { createCalendar, toWallClock } = await import('./calendar.js');
            this.toWallClock = toWallClock;
            this.lockScroll();
            this.instance = createCalendar(this.$refs.calendar, { ...config, full: this.full }, {
                toggleFull: () => this.setFull(! this.full),
                fetch: (start, end) => this.$wire.events(start, end),
                fetchBlocks: (start, end) => this.$wire.blocks(start, end),
                open: (ulid) => window.Livewire.dispatch('open-appointment', { ulid }),
                create: (start) => window.Livewire.dispatch('open-manual-booking', { start, memberId: this.$wire.member || null }),
                move: (info, resized) => this.move(info, resized),
            });
            this.ready = true;
            this.$wire.$watch('showCancelled', () => this.refetch());
            this.startLiveUpdates();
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
            this.instance?.calendar.getEventSourceById('blocks')?.refetch();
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

        async move(info, resized) {
            const args = [
                info.event.id,
                this.toWallClock(info.event.start),
                resized && info.event.end ? this.toWallClock(info.event.end) : null,
            ];

            await this.send(info, args, false, false);
        },

        async send(info, args, confirmed, doubleBook) {
            let result = null;
            try {
                result = await this.$wire.move(...args, confirmed, doubleBook);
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
                this.pending = { info, args, result };
                return;
            }

            info.revert();
            this.toast('error', result?.message ?? config.labels.error);
        },

        async confirmMove() {
            const pending = this.pending;
            this.pending = null;
            if (pending) await this.send(pending.info, pending.args, true, this.doubleBook);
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
