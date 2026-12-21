import { Calendar } from '@fullcalendar/core';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import listPlugin from '@fullcalendar/list';
import deLocale from '@fullcalendar/core/locales/de';
// MapLibre wird erst geladen, wenn eine Karte angezeigt wird.
let mapLib = null;
const loadMap = async () => (mapLib ??= await import('./map'));
import { mapsAllowed } from './consent';
import { component } from './alpine';

const FILTER_KEYS = ['groups', 'locations', 'tags', 'q'];
const UPCOMING_STEP = 14;
const VIEW_HINTS = { Tag: 'Tagesansicht', Woche: 'Wochenansicht', Monat: 'Monatsansicht', Liste: 'Listenansicht' };

const dateFormat = new Intl.DateTimeFormat('de-DE', { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' });
const dateTimeFormat = new Intl.DateTimeFormat('de-DE', {
    weekday: 'short', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit',
});
const dayFormat = new Intl.DateTimeFormat('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit' });
const timeFormat = new Intl.DateTimeFormat('de-DE', { hour: '2-digit', minute: '2-digit' });

/**
 * Zeitraum eines Termins in lesbarer Form, z. B.
 * "Fr., 18. Dezember 2026, 19:00–21:00" oder "18.–20. Dezember 2026".
 */
export function formatRange(start, end, allDay) {
    if (allDay) {
        // FullCalendar liefert bei ganztägigen Terminen ein exklusives Ende.
        const last = end ? new Date(end.getTime() - 86400000) : start;

        return last > start ? dateFormat.formatRange(start, last) : dateFormat.format(start);
    }

    return end && end > start ? dateTimeFormat.formatRange(start, end) : dateTimeFormat.format(start);
}

function node(tag, attrs = {}, ...children) {
    const element = document.createElement(tag);
    for (const [key, value] of Object.entries(attrs)) {
        element.setAttribute(key, value);
    }
    element.append(...children.filter((child) => child != null && child !== ''));

    return element;
}

/**
 * Inhalt eines Termins in Listenansichten: Titel und eine Zeile mit Ort, Gruppe
 * und Tags, jeweils mit Icon. Ort und Gruppe verlinken auf ihre Seiten, Tags auf
 * den nach ihnen gefilterten Kalender.
 */
const META_ICONS = {
    // Lucide: map-pin, users, tags
    Wo: '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
    Wer: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><path d="M16 3.128a4 4 0 0 1 0 7.744"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><circle cx="9" cy="7" r="4"/>',
    Was: '<path d="M13.172 2a2 2 0 0 1 1.414.586l6.71 6.71a2.4 2.4 0 0 1 0 3.408l-4.592 4.592a2.4 2.4 0 0 1-3.408 0l-6.71-6.71A2 2 0 0 1 6 9.172V3a1 1 0 0 1 1-1z"/><path d="M2 7v6.172a2 2 0 0 0 .586 1.414l6.71 6.71a2.4 2.4 0 0 0 3.191.193"/><circle cx="10.5" cy="6.5" r=".5" fill="currentColor"/>',
};

const ICONS = {
    ...META_ICONS,
    clock: '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
    chevron: '<path d="m6 9 6 6 6-6"/>',
    // Lucide: map-pin-house (Adresse)
    address: '<path d="M15 22a1 1 0 0 1-1-1v-4a1 1 0 0 1 .445-.832l3-2a1 1 0 0 1 1.11 0l3 2A1 1 0 0 1 22 17v4a1 1 0 0 1-1 1z"/><path d="M18 10a8 8 0 0 0-16 0c0 4.993 5.539 10.193 7.399 11.799a1 1 0 0 0 .601.2"/><path d="M18 22v-3"/><circle cx="10" cy="10" r="3"/>',
    // Lucide: text
    text: '<path d="M15 18H3"/><path d="M17 6H3"/><path d="M21 12H3"/>',
};

/** Lucide-Icon als SVG-Element (Pfade aus ICONS, nur feste Zeichenketten) */
function svgIcon(name, className = 'mt-0.5 size-4 shrink-0 text-zinc-400 dark:text-zinc-500') {
    const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    for (const [key, value] of Object.entries({
        viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2',
        'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true', class: className,
    })) {
        icon.setAttribute(key, value);
    }
    icon.innerHTML = ICONS[name];

    return icon;
}

const metaIcon = (label) => svgIcon(label);

function listEventContent(event, config) {
    const props = event.extendedProps;
    const anchor = (href, text) => {
        if (!href) {
            return text;
        }
        const attrs = { href, class: 'fc-list-meta-link transition-colors hover:text-accent-content' };
        if (config.embed) {
            Object.assign(attrs, { target: '_blank', rel: 'noopener' });
        }

        return node('a', attrs, text);
    };
    const filtered = (key, slug) => {
        if (!config.homeUrl || !slug) return null;
        const url = new URL(config.homeUrl, window.location.href);
        url.searchParams.set(`${key}[0]`, slug);

        return url.toString();
    };

    const meta = [];
    const where = props.location ? anchor(props.location.page, props.location.name) : props.locationRaw;
    if (where) meta.push(['Wo', [where]]);
    if (props.group) meta.push(['Wer', [anchor(props.group.page, props.group.name)]]);
    if (props.tags?.length) meta.push(['Was', props.tags.map((tag) => anchor(filtered('tags', tag.slug), tag.name))]);

    const line = node('div', { class: 'flex flex-wrap gap-x-4 gap-y-0.5 text-sm text-zinc-600 dark:text-zinc-300' });
    meta.forEach(([label, values]) => {
        const item = node('span', { class: 'inline-flex items-start gap-1.5' },
            metaIcon(label),
            node('span', { class: 'sr-only' }, `${label}: `),
        );
        const text = node('span');
        values.forEach((value, i) => text.append(...(i > 0 ? [', ', value] : [value])));
        item.append(text);
        line.append(item);
    });

    // In der Einbettung klappen die Details unter dem Termin auf (statt Modal)
    const inline = config.embed;
    const heading = props.cancelled
        ? node('span', { class: 'flex flex-wrap items-center gap-2' },
            node('span', { class: 'line-through decoration-1' }, event.title), cancelledBadge())
        : event.title;
    const title = node('div', { class: 'font-semibold text-zinc-900 dark:text-white' }, heading);
    if (inline) {
        // Pfeil rechts zeigt, dass sich der Termin aufklappen lässt
        title.classList.add('flex', 'items-center', 'justify-between', 'gap-3');
        title.append(svgIcon('chevron', `size-4 shrink-0 text-zinc-400 transition-transform dark:text-zinc-500 ${props.expanded ? 'rotate-180' : ''}`));
    }

    return {
        domNodes: [node('div', { class: 'space-y-0.5' },
            title,
            meta.length ? line : null,
            inline && props.expanded ? inlineDetails(event) : null,
        )],
    };
}

/** Kennzeichnung abgesagter Termine (Text, nicht nur Durchstreichen) */
const cancelledBadge = () => node('span', { class: 'inline-flex items-center rounded-md bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-700 dark:bg-red-400/20 dark:text-red-300' }, 'Abgesagt');


/**
 * Aufgeklappte Details eines Termins in der Einbettung: Zeitraum, Adresse und
 * Beschreibung.
 */
function inlineDetails(event) {
    const props = event.extendedProps;
    const row = (icon, ...content) => node('div', { class: 'flex items-start gap-2.5' },
        svgIcon(icon), node('div', { class: 'min-w-0' }, ...content));

    return node('div', { class: 'fc-inline-details mt-3 cursor-auto space-y-3 border-t border-zinc-200 pt-3 text-sm text-zinc-700 dark:border-white/15 dark:text-zinc-300' },
        row('clock', formatRange(event.start, event.end, event.allDay)),
        props.location?.address ? row('address', props.location.address) : null,
        props.description ? row('text', node('div', { class: 'whitespace-pre-line' }, props.description)) : null,
    );
}

/**
 * Parameter in der URL setzen (null entfernt ihn), ohne neuen Verlaufseintrag.
 * history.state bleibt erhalten, Livewire legt dort seinen Zustand ab.
 */
function setUrlParam(key, value) {
    const url = new URL(window.location.href);
    if (value == null) {
        url.searchParams.delete(key);
    } else {
        url.searchParams.set(key, value);
    }
    history.replaceState(history.state, '', url);
}

/**
 * Ende eines Termins aus dem Feed; ohne Ende: ganztägig bis Tagesende, sonst der Beginn.
 */
function endOf(event) {
    if (event.end) {
        return new Date(event.end);
    }
    const start = new Date(event.start);

    return event.allDay ? new Date(start.getFullYear(), start.getMonth(), start.getDate() + 1) : start;
}

/**
 * Versatz der aufgeklappten Details bis zum Anfang der Zeile (Text der Uhrzeit).
 * Auf schmalen Bildschirmen beginnen die Details dort (app.css), statt nur die
 * schmale Titelspalte zu nutzen. Die Breite der Zeitspalte hängt vom Inhalt ab.
 */
function alignInlineDetails(row) {
    const details = row?.querySelector('.fc-inline-details');
    const first = row?.firstElementChild;
    if (!details || !first) {
        return;
    }
    const start = first.getBoundingClientRect().left + (parseFloat(getComputedStyle(first).paddingLeft) || 0);
    const offset = Math.max(0, details.getBoundingClientRect().left - start);
    details.style.setProperty('--details-offset', `${offset}px`);
}

/**
 * Durchsuchbare Filterliste (Gruppen, Orte). key: Livewire-Eigenschaft mit den
 * ausgewählten Slugs, items: [{ name, slug }]; ausgewählte Einträge bleiben bei jeder Suche sichtbar.
 */
component('filterList', (key, items) => ({
    term: '',
    normalize: (text) => text.toLocaleLowerCase('de').normalize('NFD').replace(/[\u0300-\u036f]/g, ''),
    visible(name, slug) {
        return this.term.trim() === ''
            || this.normalize(name).includes(this.normalize(this.term.trim()))
            || (this.$wire[key] ?? []).includes(slug);
    },
    get empty() {
        return items.every(({ name, slug }) => !this.visible(name, slug));
    },
}));

/**
 * Alpine-Komponente für die öffentliche Kalenderansicht und die Einbettung.
 *
 * config:
 *  feedUrl     URL des JSON-Feeds
 *  view        Startansicht (listUpcoming: Termine ab heute, ohne Navigation, mit „Weitere Termine“)
 *  upcomingDays  größter Zeitraum der Ansicht listUpcoming in Tagen
 *  homeUrl     öffentlicher Kalender; Ziel der Links auf Ort, Gruppe und Tags in Listen
 *  header      Navigationsleiste anzeigen
 *  groups/locations/tags  feste Vorauswahl (Einbettung)
 *  livewire    Filter aus den Livewire-Eigenschaften übernehmen
 *  embed       Höhe an die einbettende Seite melden
 */
const EMPTY_DETAIL = { group: {}, tags: [], location: null, cancelled: false };

const eventDetails = (config) => ({
    embedded: !!config.embed,
    selected: null,
    detailMap: null,

    // Für die Termindetails: der gewählte Termin, ohne Auswahl ein leerer, damit
    // die Ausdrücke in der Vorlage ohne ?. auskommen (CSP-sicheres Alpine).
    get detail() {
        return this.selected ?? EMPTY_DETAIL;
    },

    get detailHasMap() {
        return this.detail.location != null && this.detail.location.lat != null;
    },

    closeDetails() {
        this.detailMap?.remove();
        this.detailMap = null;
    },

    openDetails(event) {
        const props = event.extendedProps;

        this.selected = {
            title: event.title,
            when: formatRange(event.start, event.end, event.allDay),
            group: props.group ?? {},
            location: props.location,
            locationRaw: props.locationRaw,
            description: props.description,
            link: props.link,
            cancelled: !!props.cancelled,
            tags: props.tags ?? [],
        };

        this.$flux.modal('event-details').show();
        this.$nextTick(() => this.renderDetailMap());
    },

    async renderDetailMap() {
        this.detailMap?.remove();
        this.detailMap = null;

        // Das Flux-Modal hat ein eigenes Alpine-Scope, daher kein x-ref.
        const container = document.getElementById('event-detail-map');
        const location = this.selected?.location;
        if (!location || location.lat == null || location.lng == null || !container) {
            return;
        }

        // Erst nach Zustimmung laden; inzwischen kann ein anderer Termin gewählt sein.
        const token = (this.detailToken = (this.detailToken ?? 0) + 1);
        await mapsAllowed();
        if (token !== this.detailToken) {
            return;
        }

        const { createMap, marker } = await loadMap();
        const point = [location.lng, location.lat];
        this.detailMap = createMap(container, { center: point, zoom: 15, cooperativeGestures: true });
        marker(this.selected.group?.color).setLngLat(point).addTo(this.detailMap);
    },
});

function withEventDetails(config, data) {
    return Object.defineProperties(eventDetails(config), Object.getOwnPropertyDescriptors(data));
}

component('calendarView', (config) => withEventDetails(config, {
    filters: {
        groups: [...(config.groups ?? [])],
        locations: [...(config.locations ?? [])],
        tags: [...(config.tags ?? [])],
        q: '',
    },
    fixed: {
        groups: [...(config.groups ?? [])],
        locations: [...(config.locations ?? [])],
        tags: [...(config.tags ?? [])],
    },
    // Kalender oder Karte; die Karte steht als ?mode=map in der URL (teilbare Links)
    mode: config.livewire && new URLSearchParams(window.location.search).get('mode') === 'map' ? 'map' : 'calendar',
    overviewFitted: false,
    loading: false,
    failed: false,
    events: [],
    calendar: null,
    overview: null,
    overviewMarkers: [],
    refetchTimer: null,
    upcomingShown: 0,

    get canLoadMore() {
        return this.upcomingShown > 0 && this.upcomingShown < (config.upcomingDays ?? 365);
    },

    upcomingRange() {
        const now = new Date();
        const start = new Date(now.getFullYear(), now.getMonth(), now.getDate());
        const end = new Date(start);
        end.setDate(end.getDate() + this.upcomingShown);

        return { start, end };
    },

    loadMore(days = UPCOMING_STEP) {
        this.upcomingShown = Math.min(this.upcomingShown + days, config.upcomingDays ?? 365);
        this.calendar.changeView('listUpcoming', this.upcomingRange());
    },

    init() {
        const mobile = window.matchMedia('(max-width: 767px)').matches;
        const view = mobile && config.view === 'dayGridMonth' ? 'listMonth' : config.view;
        // Die Liste ab heute hat keinen Zeitraum zum Blättern.
        const upcoming = view === 'listUpcoming';
        if (upcoming) {
            this.upcomingShown = Math.min(UPCOMING_STEP, config.upcomingDays ?? 365);
        }

        this.calendar = new Calendar(this.$refs.calendar, {
            plugins: [dayGridPlugin, timeGridPlugin, listPlugin],
            locale: deLocale,
            initialView: view || 'dayGridMonth',
            headerToolbar: config.header === false || upcoming ? false : {
                left: 'prev,next today',
                center: 'title',
                right: mobile ? 'dayGridMonth,listMonth' : 'dayGridMonth,timeGridWeek,listMonth',
            },
            buttonText: { listMonth: 'Liste' },
            // FullCalendars deutsche Übersetzung macht aus „Liste“ „Listeesansicht“
            viewHint: (text) => VIEW_HINTS[text] ?? `Ansicht ${text}`,
            // Pfeile der Blätter-Knöpfe sind Schmuck (Name kommt aus dem Titel des Knopfs)
            datesSet: () => {
                this.hideToolbarIcons();
                this.overviewFitted = false;
                setTimeout(() => this.loading || this.renderOverview(true));
            },
            views: {
                listUpcoming: {
                    type: 'list',
                    visibleRange: () => this.upcomingRange(),
                    noEventsText: 'Keine anstehenden Termine',
                    displayEventEnd: false,
                },
                list: {
                    listDayFormat: { weekday: 'long', day: 'numeric', month: 'long' },
                    listDaySideFormat: { year: 'numeric' },
                    eventContent: (arg) => listEventContent(arg.event, config),
                },
            },
            height: 'auto',
            firstDay: 1,
            nowIndicator: true,
            dayMaxEvents: 4,
            // Datum als Link zur Tagesansicht, nicht in der Einbettung
            navLinks: !config.embed,
            eventTimeFormat: { hour: '2-digit', minute: '2-digit' },
            noEventsText: 'Keine Termine in diesem Zeitraum',
            events: (info, success, failure) => this.fetchEvents(info).then(success, failure),
            loading: (state) => (this.loading = state),
            eventClick: (info) => {
                info.jsEvent.preventDefault();

                this.activate(info.event, info.view);
            },
            eventDidMount: (info) => {
                // Listenzeilen per Tastatur bedienbar (Enter/Leertaste)
                if (info.view.type.startsWith('list')) {
                    info.el.tabIndex = 0;
                    info.el.dataset.eventId = info.event.id;
                    if (config.embed) {
                        info.el.setAttribute('aria-expanded', String(!!info.event.extendedProps.expanded));
                        alignInlineDetails(info.el);
                    }
                    info.el.addEventListener('keydown', (event) => {
                        if (event.target === info.el && (event.key === 'Enter' || event.key === ' ')) {
                            event.preventDefault();
                            // info.event ist nach dem Neuzeichnen veraltet
                            this.activate(this.calendar.getEventById(info.event.id) ?? info.event, info.view, true);
                        }
                    });
                }
                const location = info.event.extendedProps.location?.name ?? info.event.extendedProps.locationRaw;
                const cancelled = info.event.extendedProps.cancelled ? 'Abgesagt: ' : '';
                info.el.setAttribute('title', cancelled + [info.event.title, location].filter(Boolean).join(' – '));
            },
        });

        // Links in Listenzeilen (Ort, Gruppe, Tags) normal öffnen.
        // FullCalendar würde sonst den ersten Link der Zeile aufrufen.
        this.$refs.calendar.addEventListener('click', (event) => {
            if (event.target.closest('.fc-list-meta-link')) {
                event.stopPropagation();
            }
        }, true);

        this.calendar.render();
        this.hideToolbarIcons();
        this.$watch('mode', (mode) => {
            this.showMode(mode);
            if (config.livewire) {
                setUrlParam('mode', mode === 'map' ? 'map' : null);
            }
        });
        if (this.mode === 'map') {
            this.showMode('map');
        }

        if (config.livewire) {
            for (const key of FILTER_KEYS) {
                this.filters[key] = this.$wire[key] ?? this.filters[key];
                this.$wire.$watch(key, (value) => {
                    this.filters[key] = value;
                    this.refetch();
                });
            }
            this.calendar.refetchEvents();
        }

        if (config.embed && window.parent !== window) {
            const report = () => window.parent.postMessage(
                { type: 'calendar-embed:height', height: document.documentElement.scrollHeight },
                '*',
            );
            new ResizeObserver(report).observe(document.body);
        }
    },

    destroy() {
        this.calendar?.destroy();
        this.overview?.remove();
        this.detailMap?.remove();
    },

    async fetchEvents(info) {
        const params = new URLSearchParams({ start: info.startStr, end: info.endStr });

        for (const key of ['groups', 'locations', 'tags']) {
            if (this.filters[key]?.length) {
                this.filters[key].forEach((slug, index) => params.set(`${key}[${index}]`, slug));
            }
        }

        if (this.filters.q?.trim()) {
            params.set('q', this.filters.q.trim());
        }

        try {
            const response = await fetch(`${config.feedUrl}?${params}`, { headers: { Accept: 'application/json' } });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            this.events = await response.json();
            this.failed = false;
            if (this.events.length === 0 && this.canLoadMore) {
                setTimeout(() => this.loadMore(Infinity));
            }
            // Beim Aufruf mit ?mode=map steht die Karte vor den Terminen bereit
            this.renderOverview(!this.overviewFitted);

            return this.events;
        } catch (error) {
            this.failed = true;
            throw error;
        }
    },

    refetch() {
        clearTimeout(this.refetchTimer);
        this.refetchTimer = setTimeout(() => this.calendar.refetchEvents(), 150);
    },

    // Filter-Pills der Einbettung
    isActive(key, slug) {
        return this.filters[key].includes(slug);
    },

    toggle(key, slug) {
        const list = this.filters[key];
        this.filters[key] = list.includes(slug) ? list.filter((s) => s !== slug) : [...list, slug];

        // Leere Auswahl = Ausgangsauswahl der Einbettung
        if (this.filters[key].length === 0) {
            this.filters[key] = [...this.fixed[key]];
        }

        this.refetch();
    },

    reset(key) {
        this.filters[key] = [...this.fixed[key]];
        this.refetch();
    },

    hideToolbarIcons() {
        this.$refs.calendar.querySelectorAll('.fc-icon[role="img"]').forEach((icon) => icon.setAttribute('aria-hidden', 'true'));
    },

    /**
     * Termin anzeigen: in Listen der Einbettung aufklappen, sonst Modal. Ein
     * Modal läge in hohen iframes (automatische Höhe) oft außerhalb des
     * sichtbaren Bereichs.
     */
    activate(event, view, keyboard = false) {
        if (!(config.embed && view.type.startsWith('list'))) {
            this.open(event);

            return;
        }

        event.setExtendedProp('expanded', !event.extendedProps.expanded);
        // FullCalendar zeichnet die Zeile neu: Zustand setzen, Fokus behalten
        this.$nextTick(() => {
            const row = this.calendar.el.querySelector(`[data-event-id="${CSS.escape(event.id)}"]`);
            row?.setAttribute('aria-expanded', String(!!event.extendedProps.expanded));
            alignInlineDetails(row);
            if (keyboard) {
                row?.focus();
            }
        });
    },

    open(event) {
        this.overviewMarkers.forEach((m) => m.getPopup()?.remove());
        this.openDetails(event);
    },

    // Kartenansicht: alle Orte mit Terminen im angezeigten Zeitraum
    async showMode(mode) {
        if (mode === 'calendar') {
            this.$nextTick(() => this.calendar.updateSize());
        }
        if (mode === 'map') {
            await mapsAllowed();
            const { createMap } = await loadMap();
            this.$nextTick(() => {
                this.overview ??= createMap(this.$refs.overview);
                this.renderOverview(true);
            });
        }
    },

    mapLocations() {
        const byLocation = new Map();
        const view = this.calendar?.view;

        for (const event of this.events) {
            const location = event.extendedProps.location;
            // abgesagte Termine nicht auf der Karte
            if (event.extendedProps.cancelled || !location || location.lat == null || location.lng == null) continue;
            if (view && (new Date(event.start) >= view.currentEnd || endOf(event) <= view.currentStart)) continue;

            if (!byLocation.has(location.slug)) {
                byLocation.set(location.slug, { location, events: [] });
            }
            byLocation.get(location.slug).events.push(event);
        }

        return [...byLocation.values()];
    },

    renderOverview(fit = false) {
        if (!this.overview || !mapLib) return;

        const { el, fitTo, marker, popup, popupHeader } = mapLib;
        const muted = 'tabular-nums text-zinc-500 dark:text-zinc-400';
        this.overviewMarkers.forEach((m) => m.remove());
        const entries = this.mapLocations();

        this.overviewMarkers = entries.map(({ location, events }) => {
            // Datum, Uhrzeit und Titel in Spalten (Subgrid), die ganze Zeile öffnet den Termin
            const items = events.slice(0, 8).map((event) => {
                const start = new Date(event.start);

                return el('li', { class: 'col-span-3 grid grid-cols-subgrid' },
                    el('button', {
                        type: 'button',
                        class: 'col-span-3 grid cursor-pointer grid-cols-subgrid items-baseline rounded-md px-2 py-1 text-left transition-colors hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-accent dark:hover:bg-white/10',
                        onclick: () => this.open(this.calendar.getEventById(event.id) ?? toCalendarEvent(event)),
                    },
                    el('span', { class: muted }, dayFormat.format(start)),
                    el('span', { class: muted }, event.allDay ? 'ganztägig' : timeFormat.format(start)),
                    el('span', { class: 'flex min-w-0 items-baseline gap-2 font-medium text-zinc-800 dark:text-zinc-100' },
                        el('span', {
                            class: 'size-2 shrink-0 translate-y-[-1px] rounded-full',
                            style: `background-color: ${event.backgroundColor}`,
                            'aria-hidden': 'true',
                        }),
                        el('span', { class: 'hyphens-auto [overflow-wrap:anywhere]' }, event.title),
                    ),
                ));
            });

            const content = el('div', { class: 'min-w-64 text-sm' },
                popupHeader(location, { newTab: config.embed }),
                el('ul', { class: 'grid grid-cols-[auto_auto_1fr] gap-x-3 gap-y-0.5 border-t border-zinc-200 p-2 dark:border-white/10' }, items),
                events.length > 8
                    ? el('div', { class: 'px-4 pb-3 text-zinc-500 dark:text-zinc-400' }, `… und ${events.length - 8} weitere`)
                    : null,
            );

            const pin = marker(events[0].backgroundColor)
                .setLngLat([location.lng, location.lat])
                .setPopup(popup(content, this.overview))
                .addTo(this.overview);
            pin.getElement().setAttribute('aria-label', location.name);

            return pin;
        });

        if (fit && entries.length) {
            this.overviewFitted = true;
            const points = entries.map(({ location }) => [location.lng, location.lat]);
            const apply = () => fitTo(this.overview, points);
            this.overview.loaded() ? apply() : this.overview.once('load', apply);
        }
    },

    get mappedCount() {
        return this.mapLocations().length;
    },
}));

component('eventList', (events) => withEventDetails({}, {
    show(id) {
        const event = events.find((candidate) => candidate.id === id);
        if (event) {
            this.openDetails(toCalendarEvent(event));
        }
    },

    destroy() {
        this.detailMap?.remove();
    },
}));

function toCalendarEvent(raw) {
    return {
        ...raw,
        start: new Date(raw.start),
        end: raw.end ? new Date(raw.end) : null,
        extendedProps: raw.extendedProps,
    };
}

/**
 * Karte mit einem Ort (Seite eines Orts); lädt erst nach Zustimmung.
 */
component('locationMap', (lat, lng) => ({
    map: null,

    init() {
        mapsAllowed().then(async () => {
            const { createMap, marker } = await loadMap();
            this.map = createMap(this.$refs.map, { center: [lng, lat], zoom: 15, cooperativeGestures: true });
            marker('#dc2626').setLngLat([lng, lat]).addTo(this.map);
        });
    },

    destroy() {
        this.map?.remove();
    },
}));

component('locationsMap', (locations) => ({
    map: null,

    init() {
        mapsAllowed().then(async () => {
            const { createMap, el, fitTo, marker, popup, popupHeader } = await loadMap();
            this.map = createMap(this.$refs.map, { cooperativeGestures: true });

            for (const location of locations) {
                const content = el('div', { class: 'text-sm' },
                    popupHeader(location),
                    el('div', { class: 'border-t border-zinc-200 px-4 py-3 text-zinc-500 dark:border-white/10 dark:text-zinc-400' }, location.upcoming),
                );
                const pin = marker('#dc2626').setLngLat([location.lng, location.lat]).setPopup(popup(content, this.map)).addTo(this.map);
                pin.getElement().setAttribute('aria-label', location.name);
            }

            const points = locations.map((location) => [location.lng, location.lat]);
            this.map.loaded() ? fitTo(this.map, points) : this.map.once('load', () => fitTo(this.map, points));
        });
    },

    destroy() {
        this.map?.remove();
    },
}));

/**
 * Filterspalte: auf großen Bildschirmen offen, sonst über „Filter“ aufklappbar.
 */
component('filterPanel', () => ({
    open: window.matchMedia('(min-width: 1024px)').matches,

    toggle() {
        this.open = !this.open;
    },
}));
