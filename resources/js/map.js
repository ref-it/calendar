import * as maplibregl from 'maplibre-gl';
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?url';
import 'maplibre-gl/dist/maplibre-gl.css';
import { mapsAllowed } from './consent';
import { component } from './alpine';

// MapLibre lädt seinen Web Worker relativ zum eigenen Modul; im Vite-Bundle
// muss die (von Vite ausgelieferte) Adresse ausdrücklich gesetzt werden.
maplibregl.setWorkerUrl(workerUrl);

const DEFAULT_CENTER = [10.45, 51.16]; // Deutschland
const DEFAULT_ZOOM = 5;

export function mapStyle() {
    return document.querySelector('meta[name="map-style"]')?.content
        || 'https://tiles.openfreemap.org/styles/liberty';
}

/**
 * Erstellt eine MapLibre-Karte, die sich an Größenänderungen ihres Containers
 * anpasst (z. B. in Modals, die erst nach dem Rendern sichtbar werden).
 */
export function createMap(container, options = {}) {
    const map = new maplibregl.Map({
        container,
        style: mapStyle(),
        center: DEFAULT_CENTER,
        zoom: DEFAULT_ZOOM,
        attributionControl: { compact: true },
        cooperativeGestures: options.cooperativeGestures ?? false,
        ...options,
    });

    map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');

    // MapLibre zeigt die kompakte Quellenangabe zuerst aufgeklappt: nur der (i)-Button
    map.once('load', () => {
        container.querySelector('.maplibregl-compact-show')?.classList.remove('maplibregl-compact-show');
    });

    const observer = new ResizeObserver(() => map.resize());
    observer.observe(container);
    map.once('remove', () => observer.disconnect());

    return map;
}

export function marker(color = '#2563eb', options = {}) {
    return new maplibregl.Marker({ color, ...options });
}

export function popup(element, map) {
    const instance = new maplibregl.Popup({ offset: 28, maxWidth: '320px', focusAfterOpen: false }).setDOMContent(element);

    instance.on('open', () => requestAnimationFrame(() => {
        if (document.activeElement?.matches('.maplibregl-marker:focus-visible')) {
            element.querySelector('a, button')?.focus();
        }

        const box = instance.getElement().getBoundingClientRect();
        const bounds = map.getContainer().getBoundingClientRect();
        const margin = 8;
        const dx = Math.min(0, box.left - bounds.left - margin) || Math.max(0, box.right - bounds.right + margin);
        const dy = Math.min(0, box.top - bounds.top - margin) || Math.max(0, box.bottom - bounds.bottom + margin);
        if (dx || dy) {
            map.panBy([dx, dy]);
        }
    }));

    return instance;
}

/**
 * Kopf eines Ort-Popups: Name (mit Link auf die Ortsseite, falls vorhanden)
 * und Adresse. Rechts bleibt Platz für den Schließen-Button.
 */
export function popupHeader(location, { newTab = false } = {}) {
    const name = location.page
        ? el('a', {
            href: location.page,
            class: 'rounded-sm transition-colors hover:text-accent-content focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent',
            target: newTab ? '_blank' : null,
            rel: newTab ? 'noopener' : null,
        }, location.name)
        : location.name;

    return el('div', { class: 'py-3 pr-10 pl-4' },
        el('div', { class: 'font-semibold text-zinc-900 dark:text-white' }, name),
        location.address ? el('div', { class: 'mt-0.5 text-zinc-500 dark:text-zinc-400' }, location.address) : null,
    );
}

// Höhe eines Markers über seinem Punkt (die Spitze zeigt auf den Ort)
const MARKER_HEIGHT = 41;

/**
 * Zeigt alle Punkte mit Abstand zum Rand. Oben kommt die Markerhöhe dazu,
 * auf kleinen Karten wird der Abstand begrenzt.
 */
export function fitTo(map, points, { maxZoom = 15, padding = 80 } = {}) {
    if (points.length === 0) {
        return;
    }

    if (points.length === 1) {
        map.jumpTo({ center: points[0], zoom: maxZoom });

        return;
    }

    const bounds = points.reduce((b, p) => b.extend(p), new maplibregl.LngLatBounds(points[0], points[0]));
    const { clientWidth: width, clientHeight: height } = map.getContainer();
    const x = Math.min(padding, width / 5);
    const y = Math.min(padding, (height - MARKER_HEIGHT) / 5);
    map.fitBounds(bounds, {
        padding: { top: y + MARKER_HEIGHT, bottom: y, left: x, right: x },
        maxZoom,
        duration: 0,
    });
}

/** Hilfsfunktion zum sicheren Erzeugen von DOM-Elementen (kein innerHTML). */
export function el(tag, attrs = {}, ...children) {
    const node = document.createElement(tag);

    for (const [key, value] of Object.entries(attrs)) {
        if (value === null || value === undefined || value === false) continue;
        if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
        else if (key === 'style') node.style.cssText = value;
        else node.setAttribute(key, value === true ? '' : value);
    }

    for (const child of children.flat()) {
        if (child === null || child === undefined || child === false) continue;
        node.append(child instanceof Node ? child : document.createTextNode(String(child)));
    }

    return node;
}

/**
 * Admin: Karte zum Festlegen der Koordinaten eines Orts. Ein Klick setzt den
 * Marker, der Marker lässt sich verschieben. lat/lng sind mit Livewire verknüpft.
 */
component('locationPicker', (lat, lng) => ({
    lat,
    lng,
    map: null,
    pin: null,

    init() {
        mapsAllowed().then(() => this.setup());
    },

    setup() {
        this.map = createMap(this.$refs.map, this.hasPoint() ? { center: this.point(), zoom: 16 } : {});

        this.map.on('click', (e) => {
            this.lat = round(e.lngLat.lat);
            this.lng = round(e.lngLat.lng);
        });

        this.$watch('lat', () => this.sync(true));
        this.$watch('lng', () => this.sync(true));
        this.sync(false);
    },

    destroy() {
        this.map?.remove();
    },

    hasPoint() {
        return isFinite(parseFloat(this.lat)) && isFinite(parseFloat(this.lng))
            && this.lat !== null && this.lat !== '' && this.lng !== null && this.lng !== '';
    },

    point() {
        return [parseFloat(this.lng), parseFloat(this.lat)];
    },

    sync(animate) {
        if (!this.map) {
            return;
        }

        if (!this.hasPoint()) {
            this.pin?.remove();
            this.pin = null;

            return;
        }

        const isNew = !this.pin;

        if (isNew) {
            this.pin = marker('#dc2626', { draggable: true }).setLngLat(this.point()).addTo(this.map);
            this.pin.on('dragend', () => {
                const p = this.pin.getLngLat();
                this.lat = round(p.lat);
                this.lng = round(p.lng);
            });
        } else {
            this.pin.setLngLat(this.point());
        }

        // Auf den Punkt zoomen, wenn er neu ist (Bearbeiten, Adresssuche) oder außerhalb liegt.
        if (isNew || !this.map.getBounds().contains(this.point())) {
            const view = { center: this.point(), zoom: Math.max(this.map.getZoom(), 16) };
            animate ? this.map.flyTo(view) : this.map.jumpTo(view);
        }
    },

    clear() {
        this.lat = null;
        this.lng = null;
    },
}));

/**
 * Admin: Übersichtskarte aller Orte mit Koordinaten.
 */
component('locationsOverview', (locations) => ({
    map: null,

    init() {
        mapsAllowed().then(() => this.setup());
    },

    setup() {
        this.map = createMap(this.$refs.map, { cooperativeGestures: true });
        const points = [];

        for (const location of locations) {
            const point = [location.lng, location.lat];
            points.push(point);
            marker('#2563eb')
                .setLngLat(point)
                .setPopup(popup(el('div', { class: 'text-sm' }, popupHeader(location)), this.map))
                .addTo(this.map);
        }

        this.map.once('load', () => fitTo(this.map, points));
    },

    destroy() {
        this.map?.remove();
    },
}));

function round(value) {
    return Math.round(value * 1e7) / 1e7;
}
