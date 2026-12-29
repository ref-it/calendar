import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import QRCode from 'qrcode';
import '../css/fontawesome.css';
import { component } from './alpine';

const MEALS_PAGE = 4;
const MENU_PAGE = 6.2;
const MENU_SIZES = 8;
const WARNINGS_PAGE = 4;
const WEATHER_HOURS = 6;
const POLL_INTERVAL = 5 * 60 * 1000;
const RETRY_INTERVAL = 30 * 1000;

let translations = {};
let clockFormat;
let dayFormat;
let shortDayFormat;
let longDayFormat;
let shortDateFormat;
let timeFormat;
let numberFormat;
let priceFormat;
let decimalFormat;
const PRICE_LABELS = ['students', 'staff', 'guests'];

function setLanguage(lines) {
    translations = lines;
    const locale = lines.intl || 'de-DE';

    const twelveHours = new Intl.DateTimeFormat(locale, { hour: 'numeric' }).resolvedOptions().hour12;
    clockFormat = new Intl.DateTimeFormat(locale, { hour: twelveHours ? 'numeric' : '2-digit', minute: '2-digit' });
    dayFormat = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long' });
    shortDayFormat = new Intl.DateTimeFormat(locale, { weekday: 'short' });
    longDayFormat = new Intl.DateTimeFormat(locale, { weekday: 'long' });
    shortDateFormat = new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit' });
    timeFormat = clockFormat;
    numberFormat = new Intl.NumberFormat(locale, { maximumFractionDigits: 0 });
    priceFormat = new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR' });
    decimalFormat = new Intl.NumberFormat(locale);
}

function t(key, params = {}) {
    return Object.entries(params).reduce(
        (text, [name, value]) => text.replaceAll(`:${name}`, value),
        translations[key] ?? key,
    );
}

function time(date) {
    return t('time', { time: timeFormat.format(date) });
}

function dayKey(date) {
    return `${date.getFullYear()}-${date.getMonth() + 1}-${date.getDate()}`;
}

function parseDate(value, allDay) {
    return allDay ? new Date(`${value}T00:00:00`) : new Date(value);
}

function dayLabel(date, now) {
    const tomorrow = new Date(now);
    tomorrow.setDate(now.getDate() + 1);

    if (dayKey(date) === dayKey(now)) {
        return t('today');
    }

    return dayKey(date) === dayKey(tomorrow) ? t('tomorrow') : dayFormat.format(date);
}

function until(value, now) {
    if (!value) {
        return null;
    }

    const date = new Date(value);
    const day = dayLabel(date, now);

    return {
        day: [t('today'), t('tomorrow')].includes(day) ? day.toLowerCase() : day,
        time: time(date),
    };
}

function hourDayLabel(date, hours) {
    if (hours >= 3) {
        return dayFormat.format(date);
    }

    return hours === 2 ? `${longDayFormat.format(date)}, ${shortDateFormat.format(date)}` : shortDayFormat.format(date);
}

function eventTime(event) {
    return event.allDay ? t('all_day') : time(new Date(event.start));
}

function countdown(milliseconds) {
    const total = Math.max(0, Math.ceil(milliseconds / 1000));
    const hours = Math.floor(total / 3600);
    const parts = [
        { value: Math.floor(total / 60) % 60, label: t('minutes') },
        { value: total % 60, label: t('seconds') },
    ];

    if (hours) {
        parts.unshift({ value: hours, label: t(hours === 1 ? 'hour' : 'hours') });
    }

    return parts.map((part) => ({ ...part, value: String(part.value).padStart(2, '0') }));
}

const TIMED_SLIDES = { last_round: 'lastRound', closing: 'closing', closed: 'closed', happy_hours: 'happyHour' };
const TIMED = Object.values(TIMED_SLIDES);

function running(items, now) {
    return items.filter((item) => new Date(item.start) <= now && now < new Date(item.end));
}

function timedSlides(data, now) {
    const closings = (type) => data.slides.includes(type)
        ? running(data.closings.map((item) => ({ ...item, ...item[type] })), now).map((item) => ({ type, key: `${type}${item.id}`, item }))
        : [];

    return [
        ...(data.slides.includes('last_round') ? running(data.lastRounds, now).map((item) => ({ type: 'lastRound', key: `l${item.id}`, item })) : []),
        ...closings('closing'),
        ...closings('closed'),
        ...(data.slides.includes('happy_hours') ? running(data.happyHours, now).map((item) => ({ type: 'happyHour', key: `h${item.id}`, item })) : []),
    ];
}

function runningMenus(data, now) {
    if (!data.slides.includes('menus')) {
        return [];
    }

    const seen = new Set();

    return running(data.menus, now).filter((menu) => !seen.has(menu.id) && seen.add(menu.id));
}

function splitSizes(product) {
    const parts = [];

    for (let i = 0; i < product.sizes.length; i += MENU_SIZES) {
        parts.push({ ...product, sizes: product.sizes.slice(i, i + MENU_SIZES) });
    }

    return parts;
}

function menuPages(products) {
    const pages = [[]];
    let weight = 0;

    for (const product of products.flatMap(splitSizes)) {
        const size = 1 + (product.sizes.length - 1) * 0.65;

        if (weight + size > MENU_PAGE && pages[pages.length - 1].length) {
            pages.push([]);
            weight = 0;
        }

        pages[pages.length - 1].push(product);
        weight += size;
    }

    return pages;
}

function minutes(value) {
    const [hours, mins] = value.split(':').map(Number);

    return hours * 60 + mins;
}

function mediaVisible(media, now) {
    const weekday = now.getDay() === 0 ? 7 : now.getDay();

    if (media.weekdays && media.weekdays.length && !media.weekdays.includes(weekday)) {
        return false;
    }

    const current = now.getHours() * 60 + now.getMinutes();

    return (!media.start || current >= minutes(media.start)) && (!media.end || current < minutes(media.end));
}

function bestSource(sources) {
    const ratio = window.innerWidth / window.innerHeight;

    return sources.reduce((best, source) => {
        if (!best) {
            return source;
        }

        const distance = (candidate) => candidate.width && candidate.height
            ? Math.abs(Math.log(candidate.width / candidate.height / ratio))
            : Infinity;

        return distance(source) < distance(best) ? source : best;
    }, null);
}

function luminance(hex) {
    const value = hex.replace('#', '');
    const full = value.length === 3 ? value.split('').map((c) => c + c).join('') : value;
    const [r, g, b] = [0, 2, 4].map((i) => {
        const channel = parseInt(full.slice(i, i + 2), 16) / 255;

        return channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a, b) {
    const [light, dark] = [luminance(a), luminance(b)].sort((x, y) => y - x);

    return (light + 0.05) / (dark + 0.05);
}

const RAIN_COLORS = { '#4286ee': '#6ea8f7', '#0950bc': '#4f90f2' };

function boldRaindrops(svg) {
    const doc = new DOMParser().parseFromString(svg, 'image/svg+xml');
    const gradients = [...doc.querySelectorAll('linearGradient')];
    const drops = new Set(gradients
        .filter((gradient) => [...gradient.querySelectorAll('stop')].some((stop) => stop.getAttribute('stop-color') in RAIN_COLORS))
        .map((gradient) => gradient.id));

    for (const gradient of gradients) {
        if (drops.has((gradient.getAttribute('xlink:href') || '').slice(1))) {
            drops.add(gradient.id);
        }
    }

    for (const stop of doc.querySelectorAll('stop')) {
        const color = RAIN_COLORS[stop.getAttribute('stop-color')];

        if (color) {
            stop.setAttribute('stop-color', color);
        }
    }

    for (const element of doc.querySelectorAll('[stroke-width="2"]')) {
        if (drops.has((element.getAttribute('stroke') || '').replace(/^url\(#|\)$/g, ''))) {
            element.setAttribute('stroke-width', '4');
        }
    }

    return `data:image/svg+xml,${encodeURIComponent(new XMLSerializer().serializeToString(doc))}`;
}

const WEATHER_ICONS = Object.fromEntries(Object.entries(import.meta.glob(
    '/node_modules/@bybas/weather-icons/production/fill/all/{clear-day,clear-night,drizzle,fog-day,fog-night,hail,not-available,overcast,overcast-day,overcast-night,partly-cloudy-day,partly-cloudy-day-drizzle,partly-cloudy-day-hail,partly-cloudy-day-rain,partly-cloudy-day-sleet,partly-cloudy-day-snow,partly-cloudy-night,partly-cloudy-night-drizzle,partly-cloudy-night-hail,partly-cloudy-night-rain,partly-cloudy-night-sleet,partly-cloudy-night-snow,rain,sleet,snow,thunderstorms-day,thunderstorms-day-rain,thunderstorms-night,thunderstorms-night-rain,thunderstorms-rain,wind}.svg',
    { eager: true, query: '?raw', import: 'default' },
)).map(([path, svg]) => [path.split('/').pop().replace('.svg', ''), boldRaindrops(svg)]));

function weatherIcon(icon) {
    return WEATHER_ICONS[icon] || WEATHER_ICONS['not-available'];
}

const TEMPERATURE_COLORS = [
    [38, '#c00001'], [32, '#cc0001'], [27, '#fe0002'], [21, '#f79649'], [16, '#ffc100'], [10, '#92d14f'],
    [4, '#00af50'], [-1, '#0199fe'], [-7, '#3432ff'], [-12, '#7030a1'], [-18, '#980299'],
];

function hex(channels) {
    return `#${channels.map((channel) => Math.round(channel).toString(16).padStart(2, '0')).join('')}`;
}

function readable(color, background, minimum) {
    const target = luminance(background) > 0.5 ? 0 : 255;
    let channels = [1, 3, 5].map((i) => parseInt(color.slice(i, i + 2), 16));

    for (let step = 0; step < 20 && contrast(hex(channels), background) < minimum; step++) {
        channels = channels.map((channel) => channel + (target - channel) * 0.15);
    }

    return hex(channels);
}

let background = '#000000';

function temperature(value) {
    if (value === null || value === undefined) {
        return { value: '–', style: '' };
    }

    const rounded = Math.round(value);
    const match = TEMPERATURE_COLORS.find(([limit]) => rounded > limit);

    return {
        value: numberFormat.format(rounded),
        style: `color: ${readable(match ? match[1] : '#cb0298', background, 3)}`,
    };
}

component('monitorDisplay', (config) => ({
    data: null,
    slides: [],
    index: 0,
    current: null,
    banner: null,
    clock: '',
    now: Date.now(),
    timedKey: '',
    menuKey: '',
    failed: false,
    shown: 0,
    timer: null,
    pollTimer: null,

    init() {
        setLanguage(config.translations);
        background = config.theme === 'light' ? '#ffffff' : '#000000';
        this.tick();
        setInterval(() => this.tick(), 1000);

        this.listen();
        this.load();
    },

    tick() {
        const now = new Date();
        this.now = now.getTime();
        this.clock = clockFormat.format(now);

        if (this.data && (
            this.timedKey !== timedSlides(this.data, now).map((slide) => slide.key).join()
            || this.menuKey !== runningMenus(this.data, now).map((menu) => menu.id).join()
        )) {
            this.build();
        }
    },

    listen() {
        if (!config.websocket) {
            return;
        }

        window.Pusher = Pusher;

        const echo = new Echo({
            broadcaster: 'reverb',
            key: config.websocket.key,
            wsHost: config.websocket.host,
            wsPort: config.websocket.port,
            wssPort: config.websocket.port,
            forceTLS: config.websocket.tls,
            enabledTransports: ['ws', 'wss'],
        });

        echo.channel(config.channel).listen('.updated', () => this.load());

        echo.connector.pusher.connection.bind('connected', () => this.load());
    },

    async load() {
        clearTimeout(this.pollTimer);

        try {
            const response = await fetch(config.dataUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });

            if (!response.ok) {
                throw new Error(response.statusText);
            }

            const data = await response.json();

            if (data.version !== config.version) {
                window.location.reload();

                return;
            }

            this.data = data;
            this.failed = false;
            await this.build();
        } catch {
            this.failed = true;
        }

        this.pollTimer = setTimeout(() => this.load(), this.failed ? RETRY_INTERVAL : POLL_INTERVAL);
    },

    async build() {
        const data = this.data;
        const now = new Date();
        const slides = [];
        const add = (type, content, duration) => slides.push({ type, content, duration: duration || data.duration });

        const warnings = data.warnings.map((warning) => this.warning(warning, now));

        if (warnings.length > 1) {
            add('warnings', {
                heading: t('warnings', { count: warnings.length }),
                items: warnings.slice(0, WARNINGS_PAGE),
                more: Math.max(0, warnings.length - WARNINGS_PAGE),
            });
        }

        for (const warning of warnings) {
            add('warning', warning);
        }

        const timed = timedSlides(data, now);
        const previous = this.timedKey.split(',');
        const started = timed.find((slide) => !previous.includes(slide.key));
        this.timedKey = timed.map((slide) => slide.key).join();

        const menus = runningMenus(data, now);
        this.menuKey = menus.map((menu) => menu.id).join();

        for (const type of data.slides) {
            if (type in TIMED_SLIDES) {
                for (const slide of timed.filter((item) => item.type === TIMED_SLIDES[type])) {
                    add(slide.type, this[slide.type](slide.item));
                }
            } else if (type === 'events') {
                for (const [position, event] of data.events.entries()) {
                    add('event', {
                        ...this.event(event, now),
                        qr: await this.qr(event.link),
                        segments: data.events.map((item, i) => ({ number: i + 1, active: i === position, done: i < position })),
                    });
                }
            } else if (type === 'weather' && data.weather) {
                add('weather', this.weather(data.weather));
            } else if (type === 'forecast' && data.weather) {
                add('forecast', this.forecast(data.weather));
            } else if (type === 'canteen') {
                for (const canteen of data.canteens) {
                    const pages = [];

                    for (const group of canteen.groups) {
                        const meals = this.meals(group.meals);

                        for (let i = 0; i < meals.length; i += MEALS_PAGE) {
                            const page = meals.slice(i, i + MEALS_PAGE);

                            pages.push({
                                name: canteen.name,
                                kicker: [dayFormat.format(now), group.title].filter(Boolean).join(' · '),
                                meals: page,
                                prices: page.some((meal) => meal.priced),
                                legend: page.some((meal) => meal.vegan || meal.vegetarian),
                            });
                        }
                    }

                    for (const [i, page] of pages.entries()) {
                        add('canteen', { ...page, counter: pages.length > 1 ? `${i + 1}/${pages.length}` : null });
                    }
                }
            } else if (type === 'menus') {
                for (const menu of menus) {
                    const pages = menuPages(menu.products);

                    for (const [i, products] of pages.entries()) {
                        add('menu', {
                            name: menu.name,
                            icon: menu.icon || 'table-list',
                            color: menu.color,
                            counter: pages.length > 1 ? `${i + 1}/${pages.length}` : null,
                            products: products.map((product) => this.product(product, menu.currency)),
                        });
                    }
                }
            } else if (type === 'media') {
                for (const media of data.media.filter((item) => mediaVisible(item, now))) {
                    const source = bestSource(media.sources);

                    if (source) {
                        add(media.type, { ...source, background: media.background }, media.duration);
                    }
                }
            }
        }

        this.banner = data.warnings.length ? data.warnings[0] : null;

        const newWarning = data.warnings.some((warning) => !this.slides.some(
            (slide) => slide.type === 'warning' && slide.content.title === warning.title,
        ));
        this.slides = slides;

        if (!this.current || newWarning) {
            this.show(0);
        } else if (started) {
            this.show(slides.findIndex((slide) => slide.type === started.type));
        }
    },

    warning(warning, now) {
        const end = until(warning.expires, now);

        return {
            ...warning,
            description: warning.description && warning.description.replace(/(\d) (?=\S)|(Bft) (?=\d)/g, '$1$2\u00a0'),
            label: t(warning.severe ? 'severe_warning' : 'warning'),
            until: end,
            kicker: end ? t('until', { time: `${end.day}, ${end.time}` }) : null,
        };
    },

    closing(event) {
        return {
            icon: 'door-open',
            title: t('closing'),
            highlight: null,
            info: null,
            color: event.color,
            kicker: t('closing_at', { time: time(new Date(event.end)) }),
            timer: true,
            start: new Date(event.start).getTime(),
            end: new Date(event.end).getTime(),
        };
    },

    closed(event) {
        const messages = this.data.closedMessages;

        return {
            icon: 'door-closed',
            title: t('closed'),
            highlight: null,
            info: messages.length ? messages[Math.floor(Math.random() * messages.length)] : null,
            color: event.color,
            kicker: t('closed_since', { time: time(new Date(event.start)) }),
            timer: false,
        };
    },

    lastRound(event) {
        return {
            icon: 'bell',
            timer: true,
            title: t('last_round'),
            highlight: null,
            info: null,
            color: event.color,
            kicker: t('orders_until', { time: time(new Date(event.end)) }),
            start: new Date(event.start).getTime(),
            end: new Date(event.end).getTime(),
        };
    },

    happyHour(happyHour) {
        return {
            timer: true,
            title: happyHour.drink,
            highlight: happyHour.price,
            info: happyHour.info,
            icon: happyHour.icon,
            color: happyHour.color,
            kicker: t('happy_hour', { time: time(new Date(happyHour.end)) }),
            start: new Date(happyHour.start).getTime(),
            end: new Date(happyHour.end).getTime(),
        };
    },

    event(event, now) {
        const start = parseDate(event.start, event.allDay);

        return {
            id: event.id,
            title: event.title,
            dayLabel: dayLabel(start, now),
            time: eventTime(event),
            location: event.location,
            description: event.description,
            cancelled: event.cancelled,
            group: event.group.name,
            color: event.group.color,
            logo: event.group.logo,
            icon: event.icon,
            link: event.link,
        };
    },

    async qr(link) {
        if (!link) {
            return null;
        }

        try {
            return await QRCode.toDataURL(link, { margin: 1.5, width: 400, errorCorrectionLevel: 'L' });
        } catch {
            return null;
        }
    },

    weather(weather) {
        const now = Date.now() - 3600 * 1000;
        const hours = weather.hours.filter((hour) => new Date(hour.time).getTime() >= now);
        const current = hours[0] || weather.hours[weather.hours.length - 1];

        const shown = [current, ...hours.slice(1)].slice(0, WEATHER_HOURS);
        const days = [];

        for (const hour of shown) {
            const date = new Date(hour.time);
            const last = days[days.length - 1];

            if (last && last.key === dayKey(date)) {
                last.hours++;
            } else {
                days.push({ key: dayKey(date), date, hours: 1 });
            }
        }

        return {
            station: weather.station,
            sunrise: weather.sunrise,
            sunset: weather.sunset,
            gridStyle: `grid-template-columns: repeat(${shown.length + 1}, minmax(0, 1fr))`,
            days: days.map((day) => ({
                key: day.key,
                label: hourDayLabel(day.date, day.hours),
                style: `grid-column: span ${day.hours}`,
            })),
            hours: shown.map((hour) => ({
                time: timeFormat.format(new Date(hour.time)),
                temperature: temperature(hour.temperature),
                icon: weatherIcon(hour.icon),
                description: hour.description,
            })),
        };
    },

    forecast(weather) {
        const today = dayKey(new Date());

        return {
            station: weather.station,
            days: weather.days.map((day) => {
                const date = new Date(`${day.date}T00:00:00`);

                return {
                    key: day.date,
                    label: dayKey(date) === today ? t('today') : shortDayFormat.format(date),
                    min: temperature(day.min),
                    max: temperature(day.max),
                    precipitation: day.precipitation === null ? null : decimalFormat.format(day.precipitation),
                    sunshine: day.sunshine === null ? null : decimalFormat.format(day.sunshine),
                    icon: weatherIcon(day.icon),
                    description: day.description,
                };
            }),
        };
    },

    product(product, currency) {
        return {
            name: product.name,
            special: product.special,
            options: product.sizes.map(({ size, price }) => ({ size: size || '', price: `${price} ${currency}` })),
        };
    },

    meals(meals) {
        return meals.map((meal) => ({
            name: meal.name,
            vegan: meal.vegan,
            vegetarian: meal.vegetarian && !meal.vegan,
            priced: meal.prices.some(Boolean),
            prices: PRICE_LABELS.map((label, i) => ({
                label,
                value: meal.prices[i] ? priceFormat.format(meal.prices[i]) : '–',
                primary: i === 0,
            })),
        }));
    },

    show(index) {
        clearTimeout(this.timer);

        if (!this.slides.length) {
            this.index = 0;
            this.current = null;

            return;
        }

        this.index = index % this.slides.length;
        this.shown++;
        this.current = { ...this.slides[this.index], key: this.shown };

        if (this.current.type === 'video') {
            this.$nextTick(() => this.playVideo());
        } else {
            this.timer = setTimeout(() => this.next(), this.current.duration * 1000);
        }
    },

    playVideo() {
        const video = this.$root.querySelector('video');

        if (!video) {
            this.next();

            return;
        }

        video.currentTime = 0;
        video.play().catch(() => this.next());
        this.timer = setTimeout(() => this.next(), 10 * 60 * 1000);
    },

    videoEnded() {
        this.next();
    },

    next() {
        if (this.index + 1 >= this.slides.length && this.data) {
            this.build().then(() => this.show(0));

            return;
        }

        this.show(this.index + 1);
    },

    get visible() {
        return this.current ? [this.current] : [];
    },

    get progressStyle() {
        return `animation-duration: ${this.current ? this.current.duration : 0}s`;
    },

    get countdown() {
        return this.current && this.current.content.timer ? countdown(this.current.content.end - this.now) : [];
    },

    get timedStyle() {
        if (!this.current || !this.current.content.timer) {
            return '';
        }

        const { start, end } = this.current.content;
        const elapsed = Math.min(1, Math.max(0, (this.now - start) / (end - start || 1)));

        return `width: ${(elapsed * 100).toFixed(2)}%`;
    },

    get mainStyle() {
        const color = this.current && ['event', 'menu', ...TIMED].includes(this.current.type) ? this.current.content.color : null;

        if (!color || !/^#[0-9a-f]{3}([0-9a-f]{3})?$/i.test(color)) {
            return '';
        }

        const full = color.length === 4 ? `#${color.slice(1).split('').map((c) => c + c).join('')}` : color;
        const onColor = contrast(full, '#000000') >= contrast(full, '#ffffff') ? '#000000' : '#ffffff';

        return `--monitor-main: ${full}; --monitor-on-main: ${onColor}; --monitor-title: ${readable(full, background, 3)}`;
    },

    get name() {
        return config.name;
    },

    t(key, params) {
        return t(key, params);
    },

    get fullscreen() {
        return this.current && ['image', 'video', 'warning'].includes(this.current.type);
    },

    get showClock() {
        return !this.current || !['image', 'video'].includes(this.current.type);
    },

    get clockOnColor() {
        return this.showBanner || (this.current && this.current.type === 'warning');
    },

    get showBanner() {
        return this.banner && !(this.current && ['warning', 'warnings'].includes(this.current.type));
    },

    get idle() {
        return this.data && !this.slides.length;
    },
}));
