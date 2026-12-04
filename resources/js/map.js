/*
 * Leaflet maps (OpenStreetMap tiles). Loaded on demand by the `shopMap` and `locationPicker` Alpine
 * components in app.js, so pages without a map never download Leaflet. Tile URL and attribution come
 * from config/geo.php (App\Domain\Geo\MapTiles).
 */
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

// Brand pin as an inline SVG: no marker image files to resolve through the bundler.
const pinIcon = (color) =>
    L.divIcon({
        className: 'avanti-map-pin',
        html: `<svg viewBox="0 0 32 42" width="32" height="42" aria-hidden="true"><path d="M16 1C7.7 1 1 7.6 1 15.8 1 27 16 41 16 41s15-14 15-25.2C31 7.6 24.3 1 16 1z" fill="${color}" stroke="#fff" stroke-width="2"/><circle cx="16" cy="16" r="5.5" fill="#fff"/></svg>`,
        iconSize: [32, 42],
        iconAnchor: [16, 41],
    });

const baseMap = (el, config, options = {}) => {
    const map = L.map(el, { scrollWheelZoom: false, ...options });
    L.tileLayer(config.tiles.url, {
        attribution: config.tiles.attribution,
        maxZoom: config.tiles.maxZoom,
    }).addTo(map);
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
