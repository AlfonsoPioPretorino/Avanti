/*
 * Leaflet maps. Loaded on demand by the `shopMap`, `locationPicker` and `searchMap` Alpine components in
 * app.js, so pages without a map never download Leaflet. Tiles come from config/geo.php
 * (App\Domain\Geo\MapTiles): `osm` raster tiles, or a self-hosted Protomaps file (`pmtiles`) drawn by
 * protomaps-leaflet, loaded only when that driver is on. Free only (docs/08-MAP-SEARCH.md §7).
 */
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import '../css/map.css';

// Brand pin as an inline SVG: no marker image files to resolve through the bundler.
const pinIcon = (color) =>
    L.divIcon({
        className: 'avanti-map-pin',
        html: `<svg viewBox="0 0 32 42" width="32" height="42" aria-hidden="true"><path d="M16 1C7.7 1 1 7.6 1 15.8 1 27 16 41 16 41s15-14 15-25.2C31 7.6 24.3 1 16 1z" fill="${color}" stroke="#fff" stroke-width="2"/><circle cx="16" cy="16" r="5.5" fill="#fff"/></svg>`,
        iconSize: [32, 42],
        iconAnchor: [16, 41],
    });

const addTiles = (map, tiles) => {
    if (tiles.driver === 'pmtiles') {
        // protomaps-leaflet extends the global `L.GridLayer`.
        window.L = L;
        import('protomaps-leaflet').then(({ leafletLayer }) => {
            leafletLayer({ url: tiles.url, flavor: tiles.flavor, lang: 'it', attribution: tiles.attribution, maxZoom: tiles.maxZoom }).addTo(map);
        });
        return;
    }

    L.tileLayer(tiles.url, { attribution: tiles.attribution, maxZoom: tiles.maxZoom }).addTo(map);
};

const baseMap = (el, config, options = {}) => {
    const map = L.map(el, { scrollWheelZoom: false, ...options });
    addTiles(map, config.tiles);
    map.attributionControl.setPrefix(false);

    return map;
};

/** Read-only map with the shop pin (public shop page). */
export function createShopMap(el, config) {
    const map = baseMap(el, config);
    const position = [config.lat, config.lng];
    map.setView(position, 16);
    L.marker(position, { icon: pinIcon(config.color || '#C2372E'), keyboard: false, title: config.label, alt: config.label }).addTo(map);

    return map;
}

/**
 * Draggable pin (shop settings). Click on the map to place it, drag it to adjust; `onChange(lat, lng)`
 * receives every new position (7 decimals).
 */
export function createLocationPicker(el, config, onChange) {
    const hasPin = config.lat !== null && config.lng !== null;
    const map = baseMap(el, config);
    map.setView(hasPin ? [config.lat, config.lng] : [config.fallback.lat, config.fallback.lng], hasPin ? 17 : config.fallback.zoom);

    let marker = null;
    const round = (n) => Math.round(n * 1e7) / 1e7;
    const emit = (latlng) => onChange(round(latlng.lat), round(latlng.lng));
    const place = (latlng) => {
        if (marker) {
            marker.setLatLng(latlng);
            return;
        }
        marker = L.marker(latlng, { icon: pinIcon('#C2372E'), draggable: true, autoPan: true, title: config.label, alt: config.label }).addTo(map);
        marker.on('dragend', () => emit(marker.getLatLng()));
    };

    if (hasPin) place([config.lat, config.lng]);

    map.on('click', (event) => {
        place(event.latlng);
        emit(event.latlng);
    });

    return map;
}

/**
 * Map of the search results (docs/08-MAP-SEARCH.md). Clustered pins; `callbacks.onPin(slug)` when a pin
 * is chosen, `callbacks.onUserMove(zoomOk)` after the visitor (not the code) moved or zoomed the map.
 * Programmatic moves run without animation, so their events fire synchronously inside `quietly()`.
 */
export async function createSearchMap(el, config, callbacks) {
    const { MarkerClusterGroup } = await import('leaflet.markercluster');
    const map = baseMap(el, config, { scrollWheelZoom: true });
    const italy = [config.italy.lat, config.italy.lng];
    const pin = pinIcon('#C2372E');
    const padding = [24, 24];

    let programmatic = false;
    let userMoving = false;
    const quietly = (move) => {
        programmatic = true;
        try {
            move();
        } finally {
            programmatic = false;
        }
    };

    map.setView(italy, config.italy.zoom);
    map.on('movestart zoomstart', () => {
        if (! programmatic) userMoving = true;
    });
    map.on('moveend', () => {
        if (! userMoving) return;
        userMoving = false;
        callbacks.onUserMove(map.getZoom() >= config.minZoom);
    });

    const cluster = new MarkerClusterGroup({
        showCoverageOnHover: false,
        maxClusterRadius: 50,
        iconCreateFunction: (group) => {
            const count = Number(group.getChildCount());
            const size = count < 10 ? 36 : count < 100 ? 42 : 48;
            const label = config.labels.cluster.replace(':count', String(count));
            return L.divIcon({
                className: 'avanti-map-cluster',
                html: `<span aria-label="${label}">${count}</span>`,
                iconSize: [size, size],
            });
        },
    });
    map.addLayer(cluster);

    let circle = null;

    return {
        /** Draws the place filter; moves the map unless `keepView` (an area the visitor chose). */
        place(state, keepView = false) {
            circle?.remove();
            circle = null;

            if (state.mode === 'near') {
                circle = L.circle([state.origin.lat, state.origin.lng], {
                    radius: state.radiusKm * 1000,
                    color: '#C2372E',
                    weight: 1,
                    fillOpacity: 0.04,
                    interactive: false,
                }).addTo(map);
                if (! keepView) quietly(() => map.fitBounds(circle.getBounds(), { animate: false, padding }));
            }

            if (state.mode === 'area' && ! keepView) {
                const b = state.bounds;
                quietly(() => map.fitBounds([[b.south, b.west], [b.north, b.east]], { animate: false }));
            }
        },

        /** Replaces the pins; `fit` = zoom to them (searches without a place). */
        setPins(pins, fit) {
            cluster.clearLayers();
            const markers = pins.map((p) => {
                const marker = L.marker([p.lat, p.lng], { icon: pin, keyboard: true, title: p.name, alt: p.name });
                marker.on('click keypress', (event) => {
                    if (event.type === 'keypress' && ! ['Enter', ' '].includes(event.originalEvent?.key)) return;
                    callbacks.onPin(p.slug);
                });
                return marker;
            });
            cluster.addLayers(markers);

            if (! fit) return;
            quietly(() => {
                if (markers.length) {
                    map.fitBounds(L.latLngBounds(pins.map((p) => [p.lat, p.lng])), { animate: false, padding, maxZoom: 15 });
                } else {
                    map.setView(italy, config.italy.zoom, { animate: false });
                }
            });
        },

        /** The visible area, 4 decimals (~11 m). */
        bounds() {
            const b = map.getBounds();
            const round = (n) => Math.round(n * 1e4) / 1e4;
            return { south: round(b.getSouth()), west: round(b.getWest()), north: round(b.getNorth()), east: round(b.getEast()) };
        },

        /** After the container was hidden (phone "Lista"), Leaflet must measure it again. */
        resize() {
            quietly(() => map.invalidateSize({ animate: false }));
        },

        destroy() {
            map.remove();
        },
    };
}
