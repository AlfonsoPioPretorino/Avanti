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
        },

        destroy() {
            document.documentElement.classList.remove('overflow-hidden');
            this.instance?.destroy();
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
});
