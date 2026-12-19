// Zustimmung zum Laden von Karten: Stil und Kacheln kommen von einem externen
// Kartendienst. Bis zur Zustimmung wird von dort nichts geladen. Die Zustimmung
// gilt für die aktuelle Seite oder, mit „Karten immer anzeigen“, dauerhaft in
// diesem Browser (localStorage). Siehe resources/views/components/map-consent.blade.php.
const KEY = 'calendar.maps';

function stored() {
    try {
        return localStorage.getItem(KEY) === 'always';
    } catch (e) {
        return false; // kein Speicher: jedes Mal fragen
    }
}

const waiting = [];

const store = {
    granted: stored(),
    always: stored(),

    grant() {
        if (this.always) {
            try {
                localStorage.setItem(KEY, 'always');
            } catch (e) {
                // kein Speicher: jedes Mal fragen
            }
        }
        this.granted = true;
        waiting.splice(0).forEach((resolve) => resolve());
    },

    forget() {
        this.always = false;
        try {
            localStorage.removeItem(KEY);
        } catch (e) {
            // nichts gespeichert
        }
    },
};

const register = () => window.Alpine.store('maps') ?? window.Alpine.store('maps', store);

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}

/**
 * Wird erfüllt, sobald Karten geladen werden dürfen.
 */
export function mapsAllowed() {
    const current = window.Alpine?.store('maps') ?? store;

    return current.granted ? Promise.resolve() : new Promise((resolve) => waiting.push(resolve));
}
