<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Synchronisationsfenster
    |--------------------------------------------------------------------------
    |
    | Wiederkehrende Termine werden beim Abruf aus dem CalDAV-Kalender in
    | einzelne Vorkommen aufgelöst. Dafür wird ein Zeitfenster benötigt,
    | das hier relativ zum aktuellen Datum festgelegt wird.
    |
    */

    'sync_past_days' => (int) env('CALENDAR_SYNC_PAST_DAYS', 90),

    'sync_future_days' => (int) env('CALENDAR_SYNC_FUTURE_DAYS', 365),

    /*
    |--------------------------------------------------------------------------
    | Karten
    |--------------------------------------------------------------------------
    |
    | map_style        MapLibre-Stil (Standard: OpenFreeMap, ohne API-Schlüssel)
    | map_provider     Name des Kartendienstes in der Abfrage der Zustimmung
    |                  (Standard: Host des Stils)
    | map_privacy_url  Datenschutzerklärung des Kartendienstes, verlinkt in
    |                  der Abfrage der Zustimmung
    | geocoder_url     Nominatim-kompatibler Dienst zum Ermitteln von
    |                  Koordinaten aus Adressen im Admin-Backend
    | geocoder_name    Name dieses Dienstes im Quellenhinweis unter der
    |                  Adresssuche (die Daten stammen von OpenStreetMap)
    |
    */

    'map_style' => env('MAP_STYLE_URL', 'https://tiles.openfreemap.org/styles/liberty'),

    'map_provider' => env('MAP_PROVIDER', 'OpenFreeMap'),

    'map_privacy_url' => env('MAP_PRIVACY_URL', 'https://openfreemap.org/privacy/'),

    'geocoder_url' => env('GEOCODER_URL', 'https://nominatim.openstreetmap.org'),

    'geocoder_name' => env('GEOCODER_NAME', 'Nominatim'),

    /*
    | Timeout in Sekunden für CalDAV-Anfragen.
    */
    'http_timeout' => (int) env('CALENDAR_HTTP_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Anmeldung am Admin-Backend (ausschließlich OpenID Connect, siehe
    | services.openidconnect)
    |--------------------------------------------------------------------------
    |
    | oidc.allowed_groups  Nur Mitglieder dieser Gruppen dürfen sich anmelden
    |                      (kommagetrennt, leer = alle Benutzer des IdP)
    | oidc.groups_claim    Claim, der die Gruppen enthält
    | oidc.create_users    Unbekannte Benutzer beim ersten Login anlegen
    |
    */

    'auth' => [
        'oidc' => [
            'allowed_groups' => array_values(array_filter(array_map('trim', explode(',', (string) env('OIDC_ALLOWED_GROUPS', ''))))),
            'groups_claim' => env('OIDC_GROUPS_CLAIM', 'groups'),
            'create_users' => (bool) env('OIDC_CREATE_USERS', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reverse Proxy
    |--------------------------------------------------------------------------
    |
    | Adressen der Proxys, deren X-Forwarded-*-Header vertraut wird (kommagetrennt,
    | auch Netze wie 10.0.0.0/8, oder * für alle). Nötig, damit hinter einem
    | Proxy die IP der Besucher (Rate-Limits) und HTTPS erkannt werden.
    |
    */

    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | Jede HTML-Seite erhält eine Content Security Policy (App\Http\Middleware\
    | ContentSecurityPolicy). Der Host des Kartenstils ist automatisch erlaubt.
    |
    | csp.enabled  Header senden (z. B. abschalten, wenn ein Proxy ihn setzt)
    | csp.hosts    Weitere Quellen für Kartenkacheln, Schriften oder Bilder
    |              (kommagetrennt, z. B. https://tiles.example.org), falls der
    |              Kartenstil Dateien von anderen Hosts lädt
    |
    */

    'csp' => [
        'enabled' => (bool) env('CSP_ENABLED', true),
        'hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('CSP_HOSTS', ''))))),
    ],

];
