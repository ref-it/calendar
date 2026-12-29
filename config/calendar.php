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
    | oidc.admin_groups    Mitglieder dieser Gruppen verwalten alles; alle anderen
    |                      nur, was mit einer ihrer Gruppen verknüpft ist
    |                      (kommagetrennt, leer = alle angemeldeten Benutzer)
    | oidc.groups_claim    Claim, der die Gruppen enthält
    | oidc.create_users    Unbekannte Benutzer beim ersten Login anlegen
    |
    */

    'auth' => [
        'oidc' => [
            'allowed_groups' => array_values(array_filter(array_map('trim', explode(',', (string) env('OIDC_ALLOWED_GROUPS', ''))))),
            'admin_groups' => array_values(array_filter(array_map('trim', explode(',', (string) env('OIDC_ADMIN_GROUPS', ''))))),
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
    | Monitore
    |--------------------------------------------------------------------------
    |
    | Über Reverb (BROADCAST_CONNECTION=reverb) erfahren Monitore sofort von
    | Änderungen, sonst fragen sie regelmäßig nach. Die öffentliche Adresse des
    | WebSocket-Servers ist standardmäßig die von APP_URL (Reverb hinter dem
    | Webserver unter /app).
    |
    | media_max_size  Größte Bild- oder Videodatei in Kilobyte
    |
    */

    'monitors' => [
        'websocket' => [
            'key' => env('REVERB_APP_KEY'),
            'host' => env('REVERB_PUBLIC_HOST'),
            'port' => env('REVERB_PUBLIC_PORT'),
            'scheme' => env('REVERB_PUBLIC_SCHEME'),
        ],
        'media_max_size' => (int) env('MONITOR_MEDIA_MAX_SIZE', 102400),
    ],

    /*
    |--------------------------------------------------------------------------
    | Newsletter
    |--------------------------------------------------------------------------
    |
    | enabled       Anmeldung und Versand einschalten (braucht MAIL_*)
    | signup        Öffentliche Anmeldung, sonst nur Adressen aus dem Backend
    | organization  Absender in der Fußzeile (Standard: APP_NAME)
    | website       Website in der Fußzeile (Standard: APP_URL)
    |
    */

    'newsletter' => [
        'enabled' => (bool) env('NEWSLETTER_ENABLED', false),
        'signup' => (bool) env('NEWSLETTER_SIGNUP', true),
        'organization' => env('NEWSLETTER_ORGANIZATION'),
        'website' => env('NEWSLETTER_WEBSITE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | Der Host des Kartenstils ist automatisch erlaubt. Lädt der Kartenstil
    | Kacheln, Schriften oder Bilder von weiteren Hosts, gehören diese
    | kommagetrennt in CSP_HOSTS (z. B. https://tiles.example.org).
    | Abschalten mit CSP_ENABLED=false, siehe config/csp.php.
    |
    */

    'csp_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('CSP_HOSTS', ''))))),

];
