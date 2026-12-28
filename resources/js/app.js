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
