// Gemeinsame Skripte. Kalender und Karten werden nur auf den Seiten geladen,
// die sie benötigen (siehe resources/js/calendar.js und resources/js/map.js).
import './captcha';
import './consent';
import { component } from './alpine';

/**
 * Text aus x-ref="source" in die Zwischenablage kopieren (Code zum Einbinden).
 */
component('copyText', () => ({
    copied: false,

    async copy() {
        await navigator.clipboard.writeText(this.$refs.source.textContent);
        this.copied = true;
        setTimeout(() => {
            this.copied = false;
        }, 2000);
    },
}));

/**
 * Durchsuchbare Filterliste (Gruppen, Orte, Tags). key: Livewire-Eigenschaft mit den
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
