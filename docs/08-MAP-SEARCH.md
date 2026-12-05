# Avanti – Map Search (Phase 6)

> Status: **built** 2026-12-05 (Phase 6), approved by Fonzi the same day. Production tiles (§7) are set up with deployment.
> Builds on the maps work of roadmap "Later" #1 (`02-ARCHITECTURE.md` §9, Decisions log 2026-12-04 "Maps & near me"):
> geocoded shop pins, "Vicino a me" and city + radius on `/cerca`. This phase adds a **map of the results**.
> Ratings shown on map cards come from Phase 7 (`09-RATINGS.md`); until then the cards omit them.

## 1. Goal
A customer looking for "un barbiere qui vicino" sees the results as pins on a map, moves the map to the area they care
about and books from the pin card. Free and lean: **Leaflet only**, no paid map services, no new PHP packages.

## 2. Scope
In scope:
- Map view of the results on the search page `/cerca` and on category pages `/categorie/{slug}` (same `Public\Search`
  Livewire component).
- "Cerca in quest'area" (search the visible map area).
- Pin clustering, pin card with booking CTA.
- Self-hosted map tiles for production (set up during deployment, §7).

Out of scope (for now): a separate full-screen `/mappa` page, a map on the home page, routing/directions inside Avanti
(the "Indicazioni stradali" link on the shop page stays as it is), drawing custom areas, saving searches.

## 3. UX
### 3.1 Layout
- **Desktop (≥ `lg`)**: list on the left (as today, 12 per page), map on the right, sticky, full viewport height.
- **Phone / tablet**: a "Lista / Mappa" segmented toggle under the filters; default **Lista**. The choice is kept in
  the component state (not in the URL). The map is a full-width block of ~70 vh.
- The map chunk (`map.js`) is loaded only when the map is first shown (desktop: on page load after the list has
  rendered; phone: when the user taps "Mappa"). The list never waits for the map.

### 3.2 Pins and cards
- One pin per **located** result (shop with `latitude`/`longitude`). Shops without a pin stay in the list only, with
  no badge or warning.
- Pins use the Avanti terracotta (`#C2372E`), not the shop accent colour (one consistent map).
- **Clustering**: Leaflet.markercluster merges near pins into numbered bubbles; tapping a bubble zooms in.
- Tapping a pin (or Enter on a focused pin) opens a **card** laid over the bottom of the map on every screen size
  (plain DOM filled by Alpine with `x-text`, never HTML from the server): logo, name, category, distance
  ("a 2,3 km" when an origin exists), "Prossimo slot libero" (same `NextFreeSlot` rules: computed for the cards
  actually opened, cached 60 s), stars + count from Phase 7, buttons "Prenota" (→ `/prenota/{slug}`) and
  "Vedi scheda" (→ `/s/{slug}`).
- Hovering a list row highlights its pin and vice versa: nice-to-have, **not built**.

### 3.3 "Cerca in quest'area"
- When the user pans or zooms the map **by hand**, a floating button "Cerca in quest'area" appears.
  Results are **not** reloaded automatically on every move (keeps requests low on a 1 vCPU VPS).
- On tap, the visible bounding box becomes the area filter:
  - it **replaces** the city/radius filter and the "Vicino a me" origin (the city field is cleared, `raggio` dropped);
  - text (`q`) and category (`categoria`) filters still apply;
  - results inside the box are sorted by distance from the **map centre** and labelled with that distance;
  - the list resets to page 1.
- Minimum zoom for an area search: 9 (roughly a province). Zoomed out further, the button says
  "Avvicina la mappa per cercare in quest'area" and is disabled.

### 3.4 Interaction with the existing filters
| Filter state | List | Map |
|---|---|---|
| No place filter | as today (ordered by name) | fits all located results of the query (max 300 pins); centred on Italy if none |
| City only (`raggio` 0) | as today (city-name filter) | fits the located results |
| City + radius / "Vicino a me" | as today (nearest first) | centred on the origin, radius drawn as a light circle |
| Area (`area`) | located shops in the box, nearest to the map centre first | stays where the user left it |

Changing the city, radius, or pressing "Vicino a me" clears the area filter.

### 3.5 The area in the URL (privacy)
- `?area=south,west,north,east` (WGS 84, 4 decimals ≈ 11 m) is written **only after a manual "Cerca in quest'area"**,
  so a search can be shared and the browser Back button works.
- While the map is centred by "Vicino a me", **nothing** about the position goes to the URL, session, DB or logs
  (unchanged rule from the Decisions log). If the user then pans by hand and taps "Cerca in quest'area", the box they
  chose is an explicit choice and may go to the URL.
- `area` is validated server-side: 4 floats, inside Italy's bounding box (lat 35.4–47.1, lng 6.6–18.6), south < north,
  west < east, box diagonal ≤ 400 km (`geo.search_map.max_area_km`: zoom 9 on a wide desktop screen is already
  ~250 km across); a box crossing the border is clamped to Italy; otherwise it is ignored silently. A valid `area`
  also clears `citta`/`raggio` (a shared link carrying both shows the area only).
- Canonical URL of `/cerca` drops the query string as today, so `area` is never indexed.

## 4. Server side
- `Domain\Discovery\ShopSearch` gains an **area** constraint: `latitude BETWEEN south AND north AND longitude BETWEEN
  west AND east` (uses the existing (`latitude`, `longitude`) index), ordered by `Distance` from the box centre.
- **Map pins endpoint**: the map does not reuse the paginated list. The Livewire `#[Json]` method `Search::mapPins()`
  (no re-render; note: `#[Json]` methods get no dependency injection) returns, for the current filters, the located results as compact rows
  `{slug, name, lat, lng, category}` — **max 300**, nearest to the centre first; when capped, the map shows
  "Ci sono altri risultati: avvicina la mappa". Card details (logo, next slot, rating) are fetched when a pin is opened.
- Same visibility rules as the list: only `active` + `is_published` + not deleted shops.
- Rate limit: pins and card requests (`Search::mapCard()`) share a per-IP limiter (`geo.search_map.requests_per_minute`,
  60) so the map cannot be used to scrape; over the limit the map shows a notice.
- The component dispatches `search-map` on every render with a `key` that changes only with the filters (not the
  page), so the map reloads pins only when needed.
- No new tables, no migrations.

## 5. Front end
- **Leaflet** (already installed) stays the only map library. New npm package: **leaflet.markercluster** (~10 kB gzip,
  approved 2026-12-05), bundled in the same lazy `map.js` chunk.
- Alpine component `searchMap` (Livewire ↔ Leaflet bridge, `resources/js/app.js`; Leaflet code in `createSearchMap`
  of `resources/js/map.js`): listens to `search-map`, calls `$wire.mapPins()`, `$wire.searchArea(...)`,
  `$wire.mapCard(slug)`; never sends the browser position to the server except the rounded origin
  already allowed for "Vicino a me".
- Accessibility: the list remains the primary, keyboard-accessible way to browse; the map has `aria-label`,
  the toggle is a real button group, the pin card is reachable by keyboard (Leaflet markers with `keyboard: true`),
  the "Cerca in quest'area" button is focusable and announced.
- Italian strings in `lang/it/search.php` (e.g. "Lista", "Mappa", "Cerca in quest'area",
  "Avvicina la mappa per cercare in quest'area", "Ci sono altri risultati: avvicina la mappa").

## 6. Tests
- `ShopSearch` area filter: inside/outside the box, edge longitudes, combined with `q` and category, ordering by
  distance from the centre, shops without a pin excluded from pins but kept in the list (when no area filter).
- `area` validation: malformed, outside Italy, inverted, too large → ignored.
- Privacy: after "Vicino a me" the URL has no `area`, `lat`, `lng`; the rounded origin is still never persisted/logged.
- Pins endpoint: cap at 300, only public shops, rate limited.
- Livewire: toggling Lista/Mappa, area search resets city/radius and page.
- Browser smoke (manual or Dusk-free check in the pilot): map loads lazily, clusters, card "Prenota" link.

## 7. Map tiles: free, self-hosted (production)
OSM's standard tile servers forbid heavy production use, and a results map multiplies tile requests. Decision
(Fonzi, 2026-12-05): **no paid map services**. Plan:
- **Protomaps**: one **Italy extract** in PMTiles format (vector tiles, built from OpenStreetMap data, roughly
  1–2 GB) stored on the VPS and served as a static file by **Nginx** (HTTP range requests, long cache headers).
- **protomaps-leaflet** (npm, BSD) draws those vector tiles inside Leaflet, so Leaflet stays the map library.
- Configuration: `MAP_TILES_DRIVER=osm|pmtiles` (+ `MAP_TILES_URL` / `MAP_TILES_ATTRIBUTION`, already present).
  Local/dev and tests keep `osm` (standard tiles, low traffic); production uses `pmtiles`.
- Attribution "© OpenStreetMap contributors" (and Protomaps) always visible.
- Refresh the extract a few times a year (manual step in the deployment runbook).
- To check during deployment: disk space on the VPS for the extract, Nginx range requests, bundle size
  (protomaps-leaflet adds JS to the lazy chunk only). If the VPS cannot host it, the fallback is decided then and
  must still be free.

This is a **deployment task** (roadmap, after Phase 7), but `MapTiles` should be made driver-aware in Phase 6 so the
switch is configuration only.

## 8. Open points
- Exact cluster styling and the zoom at which clusters break apart (tune with demo data).
- Whether category pages default to the map on desktop or keep the list wider (decide after a quick look).
