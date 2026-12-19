// Alpine-Komponenten registrieren. Livewire läuft im CSP-sicheren Modus
// (config/livewire.php: csp_safe): Ausdrücke in x-data, x-on usw. werden ohne
// eval ausgewertet und dürfen weder auf window zugreifen noch Arrow-Funktionen,
// ?. oder ?? enthalten. Logik gehört deshalb in registrierte Komponenten.
export function component(name, factory) {
    const register = () => window.Alpine.data(name, factory);

    if (window.Alpine) {
        register();
    } else {
        document.addEventListener('alpine:init', register);
    }
}
