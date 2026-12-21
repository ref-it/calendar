# Kalender

Kalenderanzeige für Gruppen auf Basis von Laravel, Livewire, Flux UI und FullCalendar.

- **Gruppen** lassen sich jeweils mit einem CalDAV-Kalender aus Nextcloud verknüpfen: privat per App-Passwort oder über einen öffentlichen Freigabe-Link.
- **Orte** haben Aliasse und Koordinaten. Termine werden anhand ihrer Ortsangabe automatisch zugeordnet.
- **Tags** werden aus den Kategorien der Termine (`CATEGORIES`) übernommen.
- **Frontend**: Kalender und Karte mit Filtern nach Gruppen, Orten, Tags und Volltext.
- **Seiten für Gruppen und Orte** mit Logo, Beschreibung, Links und den nächsten Terminen.
- **Impressum, Datenschutzerklärung und Erklärung zur Barrierefreiheit** werden im Backend in Markdown gepflegt.
- **Einbettung** per `<iframe>` mit Code-Generator im Backend.
- **Admin-Backend** mit Anmeldung ausschließlich per OpenID Connect.

## Einrichtung

Voraussetzungen: PHP ≥ 8.4 mit den Extensions `dom`, `libxml`, `mbstring`, `openssl` und `pdo` plus dem passenden PDO-Treiber (`pdo_sqlite`, `pdo_mysql` oder `pdo_pgsql`); dazu Node.js für den Build.

```bash
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link   # für hochgeladene Logos
php artisan db:seed --class=DemoSeeder   # optional: Beispieldaten
```

Für den Produktivbetrieb in der `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://kalender.example.org
SESSION_SECURE_COOKIE=true
OIDC_ALLOWED_GROUPS=kalender-admins   # leer = jedes Konto beim Identity Provider kommt ins Backend!
TRUSTED_PROXIES=10.0.0.1              # nur hinter einem Reverse Proxy
```

Der Scheduler muss laufen, er synchronisiert die Kalender alle 15 Minuten und räumt Sitzungsdaten auf:

```cron
* * * * * cd /pfad/zum/projekt && php artisan schedule:run >> /dev/null 2>&1
```

### Farbschema

Die Akzentfarbe steht in `resources/css/theme.css` (wird beim ersten Build aus `theme.css.example` angelegt). Nach Änderungen neu bauen.

### OpenID Connect

Beim Identity Provider einen Client mit der Redirect-URI `https://<host>/auth/oidc/callback` anlegen und in der `.env` eintragen:

```dotenv
OIDC_BASE_URL=https://id.example.org/realms/main   # Issuer
OIDC_CLIENT_ID=kalender
OIDC_CLIENT_SECRET=...
OIDC_ALLOWED_GROUPS=kalender-admins                 # optional, kommagetrennt
OIDC_GROUPS_CLAIM=groups
OIDC_CREATE_USERS=true                              # unbekannte Benutzer beim ersten Login anlegen
```

Außerdem beim Client eintragen:

- *Post-Logout-Redirect-URI*: `https://<host>/auth/oidc/logged-out`
- *Backchannel Logout URL*: `https://<host>/auth/oidc/backchannel-logout` (in Keycloak mit „Backchannel logout session required“)

### Synchronisation

Manuell: `php artisan calendar:sync [gruppe]`. Wiederkehrende Termine werden von `CALENDAR_SYNC_PAST_DAYS` Tagen zurück bis `CALENDAR_SYNC_FUTURE_DAYS` Tage voraus übernommen (Standard: 90 und 365).

Private Termine (`CLASS:PRIVATE`) werden nicht übernommen, vertrauliche (`CLASS:CONFIDENTIAL`) erscheinen nur als „Belegt“.

### Karten

Standardmäßig werden [OpenFreeMap](https://openfreemap.org) für Karten und [Nominatim](https://nominatim.org) für die Adresssuche im Backend genutzt. Andere Dienste lassen sich mit `MAP_STYLE_URL`, `GEOCODER_URL` und `GEOCODER_NAME` eintragen.

Karten werden erst nach Zustimmung geladen. Der Hinweis nennt den Dienst aus `MAP_PROVIDER` und verlinkt `MAP_PRIVACY_URL`.

### Content Security Policy

Externe Verbindungen sind nur zum Host von `MAP_STYLE_URL` erlaubt. Lädt ein anderer Kartenstil von weiteren Hosts, gehören diese kommagetrennt in `CSP_HOSTS`. Mit `CSP_ENABLED=false` lässt sich der Header abschalten, etwa wenn ein Proxy eine eigene Policy setzt.

Livewire läuft im CSP-sicheren Modus: In Alpine-Attributen nur einfache Ausdrücke, Logik in Komponenten aus `resources/js/alpine.js`. Inline-Skripte brauchen `nonce="{{ Vite::cspNonce() }}"`.

### NixOS

Das Flake enthält Paket (`nix build`), Entwicklungsumgebung (`nix develop`, PHP 8.6, Composer, Node 24) und ein NixOS-Modul mit PostgreSQL, PHP-FPM, nginx und Scheduler-Timer:

```nix
{
  inputs.calendar.url = "git+https://…/calendar.git";

  outputs = { nixpkgs, calendar, ... }: {
    nixosConfigurations.server = nixpkgs.lib.nixosSystem {
      modules = [
        calendar.nixosModules.default
        {
          services.calendar = {
            enable = true;
            hostName = "kalender.example.org";
            nginx = { forceSSL = true; enableACME = true; };
            oidc = {
              baseUrl = "https://id.example.org/realms/main";
              clientId = "kalender";
              clientSecretFile = "/run/secrets/kalender-oidc";
              allowedGroups = [ "kalender-admins" ];
            };
            # theme = ./theme.css;
            # publicFiles."logo.svg" = ./logo.svg;
            # settings.CALENDAR_SYNC_PAST_DAYS = 90;
          };
        }
      ];
    };
  };
}
```

Datenbank und `APP_KEY` werden beim ersten Start angelegt, Migrationen laufen bei jedem Update. Artisan-Befehle: `calendar-artisan …`.

Nach Änderungen an `composer.lock` oder `package-lock.json` die Hashes mit `nix/update-hashes.sh` neu berechnen.

## Einbettung

Den Code erzeugt das Backend unter **Einbetten**. Die Parameter von `/embed`:

| Parameter | Bedeutung |
|---|---|
| `groups[]`, `locations[]`, `tags[]` | Kurznamen zur Vorauswahl, z. B. `tags[0]=intern&tags[1]=konzert` |
| `view` | `listUpcoming` (Standard: Termine ab heute), `dayGridMonth`, `timeGridWeek`, `timeGridDay`, `listWeek`, `listMonth`, `listYear` |
| `filter=1` | Filter für Besucher anzeigen |
| `header=0` | Navigation ausblenden |
| `theme` | `light`, `dark` oder `auto` |

Der JSON-Feed `/events.json?start=…&end=…` (gleiche Filter, zusätzlich `q`) ist öffentlich und CORS-fähig.

## Testumgebung

Lokale Umgebung mit Keycloak, Nextcloud, MariaDB und PostgreSQL, siehe [testenv/README.md](testenv/README.md):

```bash
testenv/setup.sh && testenv/serve.sh
```

## Entwicklung

```bash
composer dev        # Server, Queue, Logs, Vite
composer test       # Pest
composer analyse    # PHPStan
vendor/bin/pint     # Code-Style
```
