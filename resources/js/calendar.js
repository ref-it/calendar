import { Calendar } from 'fullcalendar';
import dayGridPlugin from 'fullcalendar/daygrid';
import timeGridPlugin from 'fullcalendar/timegrid';
import listPlugin from 'fullcalendar/list';
import deLocale from 'fullcalendar/locales/de';
import enLocale from 'fullcalendar/locales/en-gb';
import calendarTheme from './calendar-theme';
import { svgIcon } from './icons';
// MapLibre wird erst geladen, wenn eine Karte angezeigt wird.
let mapLib = null;
const loadMap = async () => (mapLib ??= await import('./map'));
import { mapsAllowed } from './consent';
import { component } from './alpine';

const FILTER_KEYS = ['groups', 'locations', 'tags', 'q'];
const UPCOMING_STEP = 14;
// Wochenansicht auf schmalen Bildschirmen: so viele Tage nach der Woche laden, so viele „Nächste Termine“ zeigen
const AGENDA_DAYS = 14;
const AGENDA_NEXT = 5;
// Veranstaltungen, die nachts bis zu dieser Stunde enden, zählen nur zum Vortag
const NIGHT_END = 4;

// Sprache der Seite; Texte aus lang/…/calendar.php (partials/calendar-texts)
// Titel und Beschreibungen sind deutsch, auch auf englischen Seiten (Silbentrennung, Vorlesen)
const CONTENT_LANG = 'de';
const german = document.documentElement.lang !== 'en';
const intl = german ? 'de-DE' : 'en-GB';
const texts = JSON.parse(document.getElementById('calendar-texts')?.textContent ?? '{}');
const text = (key, values = {}) => (texts[key] ?? key).replace(/:(\w+)/g, (match, name) => values[name] ?? match);

const dateFormat = new Intl.DateTimeFormat(intl, { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' });
const dateTimeFormat = new Intl.DateTimeFormat(intl, {
    weekday: 'short', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit',
});
const longDateFormat = new Intl.DateTimeFormat(intl, { day: 'numeric', month: 'long', year: 'numeric' });
const monthFormat = new Intl.DateTimeFormat(intl, { month: 'long', year: 'numeric' });
const longDayFormat = new Intl.DateTimeFormat(intl, { weekday: 'long', day: 'numeric', month: 'long' });
const weekdayFormat = new Intl.DateTimeFormat(intl, { weekday: 'short' });
const dayFormat = new Intl.DateTimeFormat(intl, { weekday: 'short', day: '2-digit', month: '2-digit' });
const clockTime = ({ array: [, , , hour, minute] }) => [hour, minute].map((part) => String(part).padStart(2, '0')).join(':');
const timeFormat = new Intl.DateTimeFormat(intl, { hour: '2-digit', minute: '2-digit' });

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

const addDays = (date, days) => new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
const dayKey = (date) => [date.getFullYear(), date.getMonth() + 1, date.getDate()].map((part) => String(part).padStart(2, '0')).join('-');

/** Datum aus dem Feed; ganztägige Termine (nur Datum) beginnen um 0 Uhr Ortszeit. */
const feedDate = (value) => new Date(value.length === 10 ? `${value}T00:00:00` : value);

/** Kalenderwoche nach ISO 8601 */
function isoWeek(date) {
    const thursday = new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()));
    thursday.setUTCDate(thursday.getUTCDate() + 4 - (thursday.getUTCDay() || 7));

    return Math.ceil(((thursday - Date.UTC(thursday.getUTCFullYear(), 0, 1)) / 86400000 + 1) / 7);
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
function listEventContent(event, config, expanded) {
    const props = event.extendedProps;
    const anchor = (href, text) => {
        if (!href) {
            return text;
        }
        const attrs = { href, class: 'calendar-meta-link text-link' };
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
    if (where) meta.push([text('where'), 'mapPin', [where]]);
    if (props.group) meta.push([text('who'), 'users', [anchor(props.group.page, props.group.name)]]);
    if (props.tags?.length) meta.push([text('what'), 'tags', props.tags.map((tag) => anchor(filtered('tags', tag.slug), tag.name))]);

    const line = node('div', { class: 'flex flex-wrap gap-x-4 gap-y-0.5 text-sm text-zinc-600 dark:text-zinc-300' });
    meta.forEach(([label, icon, values]) => {
        const item = node('span', { class: 'inline-flex items-start gap-1.5' },
            svgIcon(icon),
            node('span', { class: 'sr-only' }, `${label}: `),
        );
        const target = node('span');
        values.forEach((value, i) => target.append(...(i > 0 ? [', ', value] : [value])));
        item.append(target);
        line.append(item);
    });

    const title = node('button', { type: 'button', class: 'group flex w-full cursor-pointer items-center justify-between gap-3 text-left font-semibold text-zinc-900 outline-none dark:text-white' },
        props.cancelled
            ? node('span', { class: 'flex min-w-0 flex-wrap items-center gap-2' },
                node('span', { class: 'min-w-0 line-through decoration-1' }, event.title), cancelledBadge())
            : node('span', { class: 'min-w-0' }, event.title));
    const content = node('div', { class: 'min-w-0 grow space-y-0.5 [overflow-wrap:anywhere] hyphens-auto', 'data-event-id': event.id }, title, meta.length ? line : null);

    // In der Einbettung klappen die Details unter dem Termin auf (statt Modal)
    if (config.embed) {
        title.append(svgIcon('chevronDown', 'size-4 shrink-0 text-zinc-400 transition-transform group-aria-expanded:rotate-180 dark:text-zinc-500'));
        content.append(inlineDetails(event));
        setExpanded(content, expanded);
    }

    return content;
}

function setExpanded(content, expanded) {
    content.firstElementChild.setAttribute('aria-expanded', String(expanded));
    content.lastElementChild.hidden = !expanded;
}

/** Kopf eines Tages in der Wochenansicht: Wochentag und Datum */
const weekDayHeader = ({ date, isToday }) => ({
    domNodes: [node('span', { class: 'flex items-center gap-1.5 px-1' }, weekdayFormat.format(date),
        node('span', { class: `flex h-6 min-w-6 items-center justify-center rounded-md px-1 font-semibold tabular-nums ${isToday ? 'bg-accent text-accent-foreground' : 'text-zinc-800 dark:text-white'}` }, String(date.getDate())))],
});

/** Karte eines Termins in der Wochenansicht; Balken (ganz- und mehrtägig) bleiben unverändert. */
function weekEventContent({ event, timeText }) {
    const { cancelled, location, locationRaw } = event.extendedProps;
    if (event.allDay || !timeText) {
        return true;
    }

    return {
        domNodes: [node('div', { class: 'min-w-0 [overflow-wrap:anywhere] hyphens-auto' },
            node('div', { class: 'event-ink flex items-center gap-1.5 text-xs font-medium tabular-nums' },
                node('span', { class: 'size-2 shrink-0 rounded-full bg-(--event-color)' }), timeText),
            node('div', { class: `text-sm leading-snug font-semibold text-zinc-900 dark:text-white ${cancelled ? 'line-through decoration-1' : ''}` }, event.title),
            node('div', { class: 'text-xs text-zinc-600 dark:text-zinc-300' }, location?.name ?? locationRaw),
            cancelled ? cancelledBadge() : null,
        )],
    };
}

/** Kennzeichnung abgesagter Termine (Text, nicht nur Durchstreichen) */
const cancelledBadge = () => node('span', { class: 'inline-flex items-center rounded-md bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-700 dark:bg-red-400/20 dark:text-red-300' }, text('cancelled'));

/**
 * Aufgeklappte Details eines Termins in der Einbettung: Zeitraum, Adresse und
 * Beschreibung.
 */
function inlineDetails(event) {
    const props = event.extendedProps;
    const row = (icon, ...content) => node('div', { class: 'flex items-start gap-2.5' },
        svgIcon(icon), node('div', { class: 'min-w-0' }, ...content));

    return node('div', { class: 'mt-3 cursor-auto space-y-3 max-sm:-ms-26.5 border-t border-zinc-200 pt-3 text-sm text-zinc-700 dark:border-white/15 dark:text-zinc-300' },
        row('clock', formatRange(event.start, event.end, event.allDay)),
        props.location?.address ? row('mapPinHouse', props.location.address) : null,
        props.description ? row('text', node('div', { class: 'whitespace-pre-line' }, ...props.description.map((part) => (part.url
            ? node('a', { href: part.url, target: '_blank', rel: 'noopener noreferrer', class: 'calendar-meta-link text-link' }, part.text)
            : part.text)))) : null,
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
        return feedDate(event.end);
    }
    const start = feedDate(event.start);

    return event.allDay ? addDays(start, 1) : start;
}

/** Ende für die Zuordnung zu Tagen: nächtliches Ende (NIGHT_END) gilt als Mitternacht */
function lastDayEnd(event) {
    const end = endOf(event);
    const midnight = addDays(end, 0);
    const night = !event.allDay && feedDate(event.start) < midnight && end - midnight <= NIGHT_END * 3600000;

    return night ? midnight : end;
}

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
const EMPTY_DETAIL = { group: {}, tags: [], location: null, cancelled: false, page: null, description: null };

const eventDetails = (config) => ({
    embedded: !!config.embed,
    selected: null,
    detailMap: null,
    descriptionOpen: false,
    descriptionLong: false,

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
            page: props.page,
            cancelled: !!props.cancelled,
            tags: props.tags ?? [],
        };

        this.descriptionOpen = false;
        this.descriptionLong = false;
        this.$flux.modal('event-details').show();
        this.$nextTick(() => {
            const description = document.getElementById('event-detail-description');
            this.descriptionLong = description.scrollHeight > description.clientHeight + 1;
            this.renderDetailMap();
        });
    },

    toggleDescription() {
        this.descriptionOpen = !this.descriptionOpen;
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
    expanded: new Set(),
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
    // Reiter der Kalenderseite: FullCalendar-Ansicht oder 'map', leer in der Tagesliste
    tab: '',
    title: '',
    weekNumber: '',
    isCurrent: true,
    rangeStart: null,
    day: '',
    mobile: false,
    filtersOpen: false,
    touch: { x: 0, y: 0 },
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
    listeners: new AbortController(),
    upcomingShown: 0,

    get canLoadMore() {
        return this.upcomingShown > 0 && this.upcomingShown < (config.upcomingDays ?? 365);
    },

    // Schmale Bildschirme: Tagesauswahl mit Liste statt sieben Spalten
    get agenda() {
        return this.mobile && this.tab === 'dayGridWeek';
    },

    get weekDays() {
        if (!this.agenda || !this.rangeStart) return [];
        const today = dayKey(new Date());

        return Array.from({ length: 7 }, (_, i) => {
            const date = addDays(this.rangeStart, i);
            const count = this.eventsOn(date).length;

            return {
                key: dayKey(date),
                weekday: weekdayFormat.format(date),
                number: date.getDate(),
                today: dayKey(date) === today,
                dots: Array.from({ length: Math.min(count, 3) }, (_, dot) => dot),
                label: `${longDayFormat.format(date)}, ${count === 1 ? text('one_event') : text('events', { count })}`,
            };
        });
    },

    /** In der Woche der Monat des gewählten Tages, sonst der Zeitraum */
    get mobileTitle() {
        return this.weekNumber && this.day ? monthFormat.format(feedDate(this.day)) : this.title;
    },

    get isToday() {
        return this.day === dayKey(new Date());
    },

    get filterCount() {
        const { groups, locations, tags, q } = this.filters;

        return groups.length + locations.length + tags.length + (q.trim() ? 1 : 0);
    },

    get dayTitle() {
        if (!this.day) return '';
        const date = feedDate(this.day);

        return this.isToday
            ? text('today', { date: date.toLocaleDateString(intl, { day: 'numeric', month: 'long' }) })
            : longDayFormat.format(date);
    },

    get dayEvents() {
        return this.agenda && this.day ? this.eventsOn(feedDate(this.day)).map(agendaItem) : [];
    },

    get nextEvents() {
        if (!this.agenda || !this.day) return [];
        const from = addDays(feedDate(this.day), 1);

        return this.events.filter((event) => feedDate(event.start) >= from).slice(0, AGENDA_NEXT).map(agendaItem);
    },

    eventsOn(date) {
        const next = addDays(date, 1);

        return this.events.filter((event) => {
            const start = feedDate(event.start);

            return start < next && (start >= date || lastDayEnd(event) > date);
        });
    },

    openById(id) {
        const event = this.events.find((candidate) => candidate.id === id);
        if (event) {
            this.open(toCalendarEvent(event));
        }
    },

    move(direction) {
        this.calendar[direction]();
        if (direction === 'today') {
            this.day = dayKey(new Date());
        }
    },

    /** Pfeile auf schmalen Bildschirmen: in der Tagesauswahl ein Tag, sonst ein Zeitraum */
    step(direction) {
        if (!this.agenda) {
            this.move(direction > 0 ? 'next' : 'prev');

            return;
        }
        const date = addDays(feedDate(this.day), direction);
        this.day = dayKey(date);
        if (date < this.rangeStart || date >= addDays(this.rangeStart, 7)) {
            this.calendar.gotoDate(date);
        }
    },

    swipeStart({ changedTouches: [touch] }) {
        this.touch = { x: touch.clientX, y: touch.clientY };
    },

    /** Über die Tage wischen: Woche wechseln */
    swipeEnd({ changedTouches: [touch] }) {
        const x = touch.clientX - this.touch.x;
        if (Math.abs(x) > 50 && Math.abs(x) > 2 * Math.abs(touch.clientY - this.touch.y)) {
            this.move(x < 0 ? 'next' : 'prev');
        }
    },

    showTab(tab) {
        this.mode = tab === 'map' ? 'map' : 'calendar';
        if (tab && tab !== 'map' && this.calendar.view.type !== tab) {
            this.calendar.changeView(tab);
        }
    },

    /** Überschrift, Kalenderwoche und gewählter Tag zum angezeigten Zeitraum */
    rangeChanged(view) {
        const { currentStart, currentEnd } = view;
        const now = new Date();
        const week = view.type === 'dayGridWeek';

        this.rangeStart = currentStart;
        this.isCurrent = currentStart <= now && now < currentEnd;
        this.title = week ? longDateFormat.formatRange(currentStart, addDays(currentEnd, -1)) : view.title;
        this.weekNumber = week ? text('week', { week: isoWeek(currentStart) }) : '';

        if (!this.day || feedDate(this.day) < currentStart || feedDate(this.day) >= currentEnd) {
            this.day = dayKey(this.isCurrent ? now : currentStart);
        }
        if (this.tab !== 'map') {
            this.tab = ['dayGridMonth', 'dayGridWeek', 'listMonth'].includes(view.type) ? view.type : '';
        }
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
        const narrow = window.matchMedia('(max-width: 767px)');
        const mobile = narrow.matches;
        this.mobile = mobile;
        this.tab = this.mode === 'map' ? 'map' : (config.livewire ? config.view : '');
        const view = mobile && config.view === 'dayGridMonth' ? 'listMonth' : config.view;
        // Die Liste ab heute hat keinen Zeitraum zum Blättern.
        const upcoming = view === 'listUpcoming';
        if (upcoming) {
            this.upcomingShown = Math.min(UPCOMING_STEP, config.upcomingDays ?? 365);
        }

        this.calendar = new Calendar(this.$refs.calendar, {
            plugins: [calendarTheme, dayGridPlugin, timeGridPlugin, listPlugin],
            locale: german ? deLocale : enLocale,
            initialView: view || 'dayGridMonth',
            headerToolbar: config.livewire || config.header === false || upcoming ? false : {
                start: 'prev,next today',
                center: 'title',
                end: mobile ? 'dayGridMonth,listMonth' : 'dayGridMonth,timeGridWeek,listMonth',
            },
            buttons: { listMonth: { text: text('list'), hint: text('list_view') } },
            datesSet: ({ view }) => {
                if (config.livewire) {
                    this.rangeChanged(view);
                }
                this.overviewFitted = false;
                setTimeout(() => this.loading || this.renderOverview(true));
            },
            views: {
                timeGrid: {
                    slotMinTime: { hours: NIGHT_END },
                    slotMaxTime: { hours: 24 + NIGHT_END },
                },
                timeGridWeek: {
                    titleFormat: { day: 'numeric', month: 'short', year: 'numeric' },
                    dayHeaderFormat: { weekday: 'short', day: 'numeric', month: 'numeric', omitCommas: true },
                },
                dayGridWeek: {
                    weekNumbers: false,
                    dayMaxEvents: false,
                    displayEventEnd: false,
                    dayHeaderContent: weekDayHeader,
                    eventContent: weekEventContent,
                },
                listMonth: { listItemEventTimeClass: 'w-18 sm:w-26' },
                listDay: { listItemEventTimeClass: 'w-18 sm:w-26' },
                listUpcoming: {
                    type: 'list',
                    listItemEventTimeClass: 'w-18',
                    visibleRange: () => this.upcomingRange(),
                    noEventsText: text('none_upcoming'),
                    displayEventEnd: false,
                },
                list: {
                    listDayFormat: { weekday: 'long', day: 'numeric', month: 'long' },
                    listDayAltFormat: { year: 'numeric' },
                    eventInteractive: false,
                    eventContent: ({ event, timeText, timeClass }) => ({
                        domNodes: [
                            node('div', { class: timeClass }, timeText),
                            listEventContent(event, config, this.expanded.has(event.id)),
                        ],
                    }),
                },
            },
            height: 'auto',
            firstDay: 1,
            // erst ab diesem Ende auch am Folgetag anzeigen, daher eine Sekunde später
            nextDayThreshold: { hours: NIGHT_END, seconds: 1 },
            nowIndicator: true,
            slotEventOverlap: false,
            dayMaxEvents: 4,
            // Datum als Link zur Tagesliste, nicht in der Einbettung
            navLinks: !config.embed,
            navLinkDayClick: 'listDay',
            navLinkWeekClick: 'dayGridWeek',
            lazyFetching: !config.livewire,
            weekNumbers: true,
            weekNumberFormat: { week: 'short' },
            eventTimeFormat: ({ start, end }) => [start, end].filter(Boolean).map(clockTime).join('–'),
            noEventsText: text('none'),
            events: (info, success, failure) => this.fetchEvents(info).then(success, failure),
            eventDataTransform: ({ backgroundColor, ...event }) => ({ ...event, color: backgroundColor }),
            loading: (state) => (this.loading = state),
            eventClick: (info) => {
                info.jsEvent.preventDefault();

                this.activate(info.event, info.view);
            },
            eventDidMount: (info) => {
                const location = info.event.extendedProps.location?.name ?? info.event.extendedProps.locationRaw;
                const cancelled = info.event.extendedProps.cancelled ? `${text('cancelled')}: ` : '';
                info.el.style.setProperty('--event-color', info.event.color);
                info.el.lang = CONTENT_LANG;
                info.el.setAttribute('title', cancelled + [info.event.title, location].filter(Boolean).join(' – '));
            },
        });

        // Links in Listenzeilen (Ort, Gruppe, Tags) normal öffnen.
        // FullCalendar würde sonst den ersten Link der Zeile aufrufen.
        this.$refs.calendar.addEventListener('click', (event) => {
            if (event.target.closest('.calendar-meta-link')) {
                event.stopPropagation();
            }
        }, true);

        this.calendar.render();
        if (config.livewire) {
            this.$watch('tab', (tab) => this.showTab(tab));
            narrow.addEventListener('change', () => {
                this.mobile = narrow.matches;
                this.refetch();
            }, { signal: this.listeners.signal });
        }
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
        this.listeners.abort();
        this.calendar?.destroy();
        this.overview?.remove();
        this.detailMap?.remove();
    },

    async fetchEvents(info) {
        const end = this.agenda ? addDays(info.end, AGENDA_DAYS).toISOString() : info.endStr;
        const params = new URLSearchParams({ start: info.startStr, end });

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

    /**
     * Termin anzeigen: in Listen der Einbettung aufklappen, sonst Modal. Ein
     * Modal läge in hohen iframes (automatische Höhe) oft außerhalb des
     * sichtbaren Bereichs.
     */
    activate(event, view) {
        if (!(config.embed && view.type.startsWith('list'))) {
            this.open(event);

            return;
        }

        const expanded = !this.expanded.has(event.id);
        this.expanded[expanded ? 'add' : 'delete'](event.id);
        this.$refs.calendar.querySelectorAll(`[data-event-id="${CSS.escape(event.id)}"]`)
            .forEach((content) => setExpanded(content, expanded));
    },

    open(event) {
        this.overviewMarkers.forEach((m) => m.getPopup()?.remove());
        this.openDetails(event);
    },

    // Kartenansicht: alle Orte mit Terminen im angezeigten Zeitraum
    async showMode(mode) {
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
            if (view && (new Date(event.start) >= view.currentEnd || lastDayEnd(event) <= view.currentStart)) continue;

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
                    el('span', { class: muted }, event.allDay ? text('all_day') : timeFormat.format(start)),
                    el('span', { class: 'flex min-w-0 items-baseline gap-2 font-medium text-zinc-800 dark:text-zinc-100' },
                        el('span', {
                            class: 'size-2 shrink-0 translate-y-[-1px] rounded-full',
                            style: `background-color: ${event.backgroundColor}`,
                            'aria-hidden': 'true',
                        }),
                        el('span', { lang: CONTENT_LANG, class: 'hyphens-auto [overflow-wrap:anywhere]' }, event.title),
                    ),
                ));
            });

            const content = el('div', { class: 'min-w-64 text-sm' },
                popupHeader(location, { newTab: config.embed }),
                el('ul', { class: 'grid grid-cols-[auto_auto_1fr] gap-x-3 gap-y-0.5 border-t border-zinc-200 p-2 dark:border-white/10' }, items),
                events.length > 8
                    ? el('div', { class: 'px-4 pb-3 text-zinc-500 dark:text-zinc-400' }, text('more', { count: events.length - 8 }))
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

function toCalendarEvent(raw) {
    return {
        ...raw,
        start: feedDate(raw.start),
        end: raw.end ? feedDate(raw.end) : null,
        extendedProps: raw.extendedProps,
    };
}

/** Termin für die Tagesliste auf schmalen Bildschirmen */
function agendaItem(raw) {
    const start = feedDate(raw.start);
    const { group, location, locationRaw, cancelled } = raw.extendedProps;
    const time = raw.allDay ? text('all_day') : text('time', { time: timeFormat.format(start) });
    const place = location?.name ?? locationRaw;

    return {
        id: raw.id,
        title: raw.title,
        color: raw.backgroundColor,
        cancelled,
        time,
        meta: [place, group.name].filter(Boolean).join(', '),
        when: [longDayFormat.format(start), time, place].filter(Boolean).join(', '),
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
