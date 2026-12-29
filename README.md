# Kalender

Kalenderanzeige für Gruppen auf Basis von Laravel, Livewire, Flux UI und FullCalendar.

- **Gruppen** lassen sich jeweils mit einem CalDAV-Kalender aus Nextcloud verknüpfen: privat per App-Passwort oder über einen öffentlichen Freigabe-Link. Alternativ kommen die Veranstaltungen aus einer oder mehreren Sektionen in [Lara](https://github.com/ILSCeV/Lara) (`https://lara.example.org/api/events/<sektion>`).
- **Orte** haben Aliasse und Koordinaten. Veranstaltungen werden anhand ihrer Ortsangabe automatisch zugeordnet.
- **Tags** werden aus den Kategorien der Veranstaltungen (`CATEGORIES`) übernommen.
- **Frontend**: Kalender und Karte mit Filtern nach Gruppen, Orten, Tags und Volltext.
- **Veranstaltungen teilen**: eigene Seite für jede Veranstaltung mit Kalenderdatei (`.ics`), Gruppen und Orte lassen sich als Kalender abonnieren.
- **Seiten für Gruppen und Orte** mit Logo, Beschreibung, Links und den nächsten Veranstaltungen.
- **Impressum, Datenschutzerklärung und Erklärung zur Barrierefreiheit** werden im Backend in Markdown gepflegt.
- **Einbettung** per `<iframe>` mit Code-Generator im Backend.
- **Newsletter** mit den Veranstaltungen der nächsten Woche, Anmeldung mit Bestätigung per E-Mail.
- **Monitore**: Bildschirme mit wechselnden Folien für Veranstaltungen, Wetter, Mensa-Speisepläne, Bilder und Videos sowie amtliche Warnungen.
- **Deutsch und Englisch**: Die Sprache richtet sich nach dem Browser. Die Texte stehen in `lang/`.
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

Der Scheduler muss laufen. Er synchronisiert die Kalender alle 15 Minuten, ruft die Daten für die Monitore ab und räumt Sitzungsdaten auf:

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
OIDC_ALLOWED_GROUPS=kalender-admins,bar-team        # optional, kommagetrennt
OIDC_ADMIN_GROUPS=kalender-admins                   # optional, kommagetrennt, leer = alle sind Admins
OIDC_GROUPS_CLAIM=groups
OIDC_CREATE_USERS=true                              # unbekannte Benutzer beim ersten Login anlegen
```

Sind `OIDC_ADMIN_GROUPS` gesetzt, verwalten nur deren Mitglieder Gruppen, Orte, Tags, Mensen, Veranstaltungs-Icons, Newsletter und rechtliche Texte. Alle anderen sehen nur Monitore, Bilder und Videos, Getränkekarten und Veranstaltungen, die mit einer ihrer Gruppen beim Identity Provider verknüpft sind (Feld „OIDC-Gruppen“ bzw. „Verwaltet von“). Bei Veranstaltungen dürfen sie die Bar-Einstellungen ändern. Die Gruppen werden bei jeder Anmeldung übernommen.

Außerdem beim Client eintragen:

- *Post-Logout-Redirect-URI*: `https://<host>/auth/oidc/logged-out`
- *Backchannel Logout URL*: `https://<host>/auth/oidc/backchannel-logout` (in Keycloak mit „Backchannel logout session required“)

### Synchronisation

Manuell: `php artisan calendar:sync [gruppe]`. Wiederkehrende Veranstaltungen werden von `CALENDAR_SYNC_PAST_DAYS` Tagen zurück bis `CALENDAR_SYNC_FUTURE_DAYS` Tage voraus übernommen (Standard: 90 und 365).

Private Veranstaltungen (`CLASS:PRIVATE`) werden nicht übernommen, vertrauliche (`CLASS:CONFIDENTIAL`) erscheinen nur als „Belegt“.

### Karten

Standardmäßig werden [OpenFreeMap](https://openfreemap.org) für Karten und [Nominatim](https://nominatim.org) für die Adresssuche im Backend genutzt. Andere Dienste lassen sich mit `MAP_STYLE_URL`, `GEOCODER_URL` und `GEOCODER_NAME` eintragen.

Karten werden erst nach Zustimmung geladen. Der Hinweis nennt den Dienst aus `MAP_PROVIDER` und verlinkt `MAP_PRIVACY_URL`.

### Newsletter

Jeden Sonntag ab 17 Uhr gehen die Veranstaltungen der nächsten Woche an alle, die sich unter `/newsletter` angemeldet und ihre Adresse bestätigt haben. Ohne Veranstaltungen entfällt die Ausgabe. Einrichtung in der `.env`:

```dotenv
NEWSLETTER_ENABLED=true
NEWSLETTER_SIGNUP=true                         # false: Adressen nur über das Backend
NEWSLETTER_ORGANIZATION="Studierendenrat"      # Fußzeile, Standard: APP_NAME
NEWSLETTER_WEBSITE=https://www.example.org     # Fußzeile, Standard: APP_URL
MAIL_MAILER=smtp
MAIL_HOST=mail.example.org
MAIL_PORT=587
MAIL_USERNAME=kalender
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=kalender@example.org
```

Unter NixOS gehört `MAIL_PASSWORD` in `environmentFile`, alles andere in `settings`.

Unter **Newsletter** im Backend lassen sich Adressen hinzufügen und löschen. Für Verteiler lässt sich dort die Abmeldung abschalten, dann enthält die Ausgabe keinen Abmeldelink.

Vor automatischen Anmeldungen schützt [ALTCHA](https://altcha.org), selbst gehostet, ohne externen Dienst und ohne Cookies: Der Browser löst im Hintergrund eine kurze Rechenaufgabe. Dafür muss die Seite über HTTPS laufen.

Testausgabe verschicken: `php artisan newsletter:send --test=name@example.org`. Unbestätigte Anmeldungen werden nach sieben Tagen gelöscht, beim Abmelden wird die Adresse sofort gelöscht. Der Newsletter gehört in die Datenschutzerklärung.

### NixOS

Das Flake enthält Paket (`nix build`), Entwicklungsumgebung (`nix develop`, PHP 8.6, Composer, Node 24) und ein NixOS-Modul mit PostgreSQL, PHP-FPM, nginx, Reverb und Scheduler-Timer:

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
              allowedGroups = [ "kalender-admins" "bar-team" ];
              adminGroups = [ "kalender-admins" ];
            };
            # theme = ./theme.css;
            # publicFiles."logo.svg" = ./logo.svg;
            # settings.CALENDAR_SYNC_PAST_DAYS = 90;
            # monitors.maxUploadSize = 250;   # MiB für Bilder und Videos
            # monitors.websocket.enable = false;
          };
        }
      ];
    };
  };
}
```

Datenbank, `APP_KEY` und die Schlüssel für Reverb werden beim ersten Start angelegt, Migrationen laufen bei jedem Update. Artisan-Befehle: `calendar-artisan …`.

Nach Änderungen an `composer.lock` oder `package-lock.json` die Hashes mit `nix/update-hashes.sh` neu berechnen.

### Monitore

Monitore werden im Backend unter **Monitore** angelegt. Jeder Monitor hat eine geheime Adresse (`/display/…`), die im Vollbild-Browser des Bildschirms geöffnet wird. Er zeigt eine Auswahl dieser Folien, deren Reihenfolge sich unter **Inhalte** per Drag-and-drop festlegen lässt:

- **Veranstaltungen** einzeln mit QR-Code, wahlweise gefiltert nach Gruppen, Orten und Tags. Das große Icon bestimmen Stichwörter in Titel oder Tags (**Veranstaltungs-Icons**), sonst das Gruppenlogo.
- **Wetter** der nächsten Stunden und Tage einer Station des Deutschen Wetterdienstes.
- **Mensa**: Tagesspeiseplan von Mensen des Studierendenwerks Thüringen.
- **Happy Hours**: Unter **Veranstaltungen** lassen sich auf der Bearbeitungsseite jeder Veranstaltung beliebig viele Happy Hours mit Getränk, Preis, Hinweis und Zeitraum anlegen. Laufende Happy Hours erscheinen mit Countdown, wahlweise nur für bestimmte Gruppen und Orte.
- **Letzte Runde**: Auf derselben Seite lässt sie sich unter **Letzte Runde & Schließung** für Veranstaltungen mit Endzeit ankündigen. Die Folie erscheint 30 bis 15 Minuten vor Ende mit Countdown bis zum Bestellschluss. Für Happy Hours, letzte Runde und Schließung gilt dieselbe Auswahl an Gruppen und Orten.
- **Schließung**: Für Veranstaltungen mit Endzeit lässt sich dort auch die Schließung ankündigen. In den letzten 15 Minuten erscheint „Wir schließen in Kürze“ mit Countdown, danach 30 Minuten lang „Wir haben geschlossen“ mit einem zufälligen Spruch, die am Monitor hinterlegt werden.
- **Bilder und Videos**, auf Wunsch nur in einem Zeitraum, an bestimmten Wochentagen oder zu bestimmten Uhrzeiten. Für verschiedene Bildschirmformate lassen sich mehrere Dateien hochladen.
- **Warnungen** aus der Warn-App NINA für einen Landkreis (zwölfstelliger Regionalschlüssel, z. B. `160700000000` für den Ilm-Kreis). Sie erscheinen als eigene Folie und als Banner auf allen anderen.

Abgerufen werden Wetter alle 30 Minuten, Warnungen alle 5 Minuten und Speisepläne alle 30 Minuten, manuell mit `php artisan monitors:weather`, `monitors:warnings` und `monitors:canteens`.

Änderungen erreichen die Monitore sofort per WebSocket über [Laravel Reverb](https://reverb.laravel.com). Ohne Reverb fragen sie alle fünf Minuten nach. Einrichtung in der `.env` (siehe `.env.example`):

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=kalender
REVERB_APP_KEY=…       # zufällige Zeichenkette
REVERB_APP_SECRET=…    # zufällige Zeichenkette
REVERB_HOST=127.0.0.1  # so erreicht die Anwendung Reverb
REVERB_PORT=8080
REVERB_SCHEME=http
```

`php artisan reverb:start` dauerhaft laufen lassen und `/app/` per Reverse Proxy mit WebSocket-Upgrade an `127.0.0.1:8080` weiterleiten. Die Monitore verbinden sich mit Host und Protokoll aus `APP_URL`, abweichend mit `REVERB_PUBLIC_HOST`, `REVERB_PUBLIC_PORT` und `REVERB_PUBLIC_SCHEME`.

Bilder und Videos dürfen bis zu `MONITOR_MEDIA_MAX_SIZE` KiB groß sein (Standard: 100 MiB). `upload_max_filesize` und `post_max_size` von PHP sowie die Grenze des Webservers müssen dazu passen.

## Einbettung

Den Code erzeugt das Backend unter **Einbetten**. Die Parameter von `/embed`:

| Parameter | Bedeutung |
|---|---|
| `groups[]`, `locations[]`, `tags[]` | Kurznamen zur Vorauswahl, z. B. `tags[0]=intern&tags[1]=konzert` |
| `view` | `listUpcoming` (Standard: Veranstaltungen ab heute), `dayGridMonth`, `timeGridWeek`, `timeGridDay`, `listWeek`, `listMonth`, `listYear` |
| `filter=1` | Filter für Besucher anzeigen |
| `header=0` | Navigation ausblenden |
| `theme` | `light`, `dark` oder `auto` |
| `lang` | `de` (Standard) oder `en` |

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

## Lizenz und Urheberrecht

Der Kalender steht unter der [EUPL 1.2](LICENSE).

Die Monitor-Funktionen (Folien, Wetter, Mensa, NINA-Warnungen und Veranstaltungs-Icons) beruhen auf [ads-slider](https://github.com/bedo2991/ads-slider) von Francesco Bedini, ebenfalls unter der EUPL 1.2.

Weitere Bestandteile:

- Captcha: [ALTCHA](https://github.com/altcha-org/altcha) von Daniel Regeci und BAU Software s.r.o., MIT
- Wetter-Icons: [Meteocons](https://github.com/basmilius/weather-icons) von Bas Milius, MIT
- Veranstaltungs-Icons: [Font Awesome Free](https://fontawesome.com/license/free), Icons unter CC BY 4.0, Schriften unter SIL OFL 1.1, Code unter MIT
- Übrige Icons: [Lucide](https://lucide.dev), ISC
- Schriften: [Adwaita Sans](https://gitlab.gnome.org/GNOME/adwaita-fonts) und [Inria Sans](https://github.com/BlackFoundryCom/InriaFonts), SIL OFL 1.1

Datenquellen der Monitore: Wetter vom [Deutschen Wetterdienst](https://www.dwd.de), Speisepläne vom [Studierendenwerk Thüringen](https://www.stw-thueringen.de), Warnungen aus [NINA](https://warnung.bund.de) des Bundesamts für Bevölkerungsschutz und Katastrophenhilfe. Die Folien nennen die Quellen. Alle Angaben ohne Gewähr.
