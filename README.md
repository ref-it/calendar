# Kalender

Kalenderanzeige für Gruppen auf Basis von Laravel 13, Livewire 4, Flux UI und FullCalendar.

- **Gruppen** lassen sich jeweils mit einem CalDAV-Kalender aus Nextcloud verknüpfen: privat per App-Passwort oder über einen öffentlichen Freigabe-Link.
- **Orte** haben Aliasse und Koordinaten. Termine werden anhand ihrer Ortsangabe automatisch zugeordnet. Ortsangaben ohne Zuordnung lassen sich im Backend mit einem Klick als neuer Ort anlegen oder einem bestehenden Ort als Alias zuweisen.
- **Tags** werden aus den Kategorien der Termine (`CATEGORIES`) übernommen und können zum Filtern genutzt werden.
- **Frontend**: Kalender mit Filtern nach Gruppen, Orten, Tags und Volltext. Die Filter und die Wahl der Kartenansicht (`?mode=map`) stehen in der URL, Links lassen sich also teilen. Dazu kommen eine Kartenansicht und Termindetails mit Karte.
- **Seiten für Gruppen und Orte** mit Logo, Beschreibung, Website, Social-Media-Links und den nächsten Terminen, bei Orten mit Karte. Übersichten unter `/groups` und `/locations`.
- **Info-Menü** wie in GISELA mit Impressum, Datenschutzerklärung und Erklärung zur Barrierefreiheit. Die Texte werden im Backend unter „Rechtliches“ in Markdown gepflegt. Einträge ohne Text erscheinen nicht, ohne Einträge entfällt das Menü.
- **Einbettung** per `<iframe>` mit Code-Generator im Backend und automatischer Höhenanpassung.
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
APP_DEBUG=false                       # sonst zeigen Fehlerseiten Code und Konfiguration
APP_URL=https://kalender.example.org
SESSION_SECURE_COOKIE=true            # Sitzungs-Cookie nur über HTTPS
OIDC_ALLOWED_GROUPS=kalender-admins   # leer = jedes Konto beim Identity Provider kommt ins Backend!
TRUSTED_PROXIES=10.0.0.1              # hinter einem Reverse Proxy, sonst leer
```

Der Scheduler (`php artisan schedule:work` bzw. Cron mit `schedule:run`) muss laufen: Er synchronisiert die Kalender und räumt Sitzungsdaten auf.

### Farbschema

Die Akzentfarbe (Schaltflächen, ausgewählte Filter, Links, heutiger Tag) steht in `resources/css/theme.css`, getrennt für hell und dunkel. Die Datei liegt nicht im Repository: Der erste `npm run build` bzw. `npm run dev` legt sie aus `resources/css/theme.css.example` an. Nach Änderungen neu bauen.

### OpenID Connect

Beim Identity Provider einen Client mit der Redirect-URI `https://<host>/auth/oidc/callback` anlegen und in der `.env` eintragen:

```dotenv
OIDC_BASE_URL=https://id.example.org/realms/main   # Issuer, /.well-known/openid-configuration wird angehängt
OIDC_CLIENT_ID=kalender
OIDC_CLIENT_SECRET=...
OIDC_ALLOWED_GROUPS=kalender-admins                 # optional, kommagetrennt
OIDC_GROUPS_CLAIM=groups
OIDC_CREATE_USERS=true                              # unbekannte Benutzer beim ersten Login anlegen
```

`/login` leitet direkt zum Identity Provider weiter. Benutzer werden über den `sub`-Claim erkannt. Bei der ersten Anmeldung wird ein vorhandenes Konto mit gleicher E-Mail-Adresse verknüpft.

**Abmelden** beendet auch die Sitzung beim Identity Provider (RP-initiated Logout, falls dieser einen `end_session_endpoint` anbietet). Danach geht es über `https://<host>/auth/oidc/logged-out` zurück zum Kalender; diese Adresse beim Client als *Post-Logout-Redirect-URI* erlauben.

**Back-Channel-Logout**: Meldet sich jemand beim Identity Provider ab (in einer anderen Anwendung oder durch einen Administrator), endet auch die Sitzung im Backend. Dafür beim Client `https://<host>/auth/oidc/backchannel-logout` als *Backchannel Logout URL* eintragen (in Keycloak mit „Backchannel logout session required“). Die Anmeldung setzt kein „Angemeldet bleiben“-Cookie, das diese Abmeldung umgehen könnte; eine neue Anmeldung läuft über das Single Sign-on des Identity Providers ohnehin ohne Eingabe. Zuordnungen zu abgelaufenen Sitzungen räumt der Scheduler täglich auf.

### Synchronisation

Der Scheduler ruft die Kalender alle 15 Minuten ab:

```cron
* * * * * cd /pfad/zum/projekt && php artisan schedule:run >> /dev/null 2>&1
```

Manuell: `php artisan calendar:sync [gruppe]`. Wiederkehrende Termine werden im Zeitfenster `CALENDAR_SYNC_PAST_DAYS` bis `CALENDAR_SYNC_FUTURE_DAYS` (Standard: 90 Tage zurück, 365 Tage voraus) in einzelne Vorkommen aufgelöst. Ältere Termine bleiben als Archiv erhalten.

Abgesagte Termine (`STATUS:CANCELLED`, auch einzelne Termine einer Serie) bleiben sichtbar und sind durchgestrichen und mit „Abgesagt“ markiert, bis sie vorbei sind. Auf der Karte und in der Zahl anstehender Termine fehlen sie.

Datenschutz: Private Termine (`CLASS:PRIVATE`) werden nicht übernommen. Vertrauliche Termine (`CLASS:CONFIDENTIAL`) erscheinen nur als „Belegt“, ohne Beschreibung, Ort und Tags.

### Karten

Standardmäßig werden die freien Vektorkarten von [OpenFreeMap](https://openfreemap.org) und für die Adresssuche im Backend [Nominatim](https://nominatim.org) genutzt. Beides lässt sich über `MAP_STYLE_URL` und `GEOCODER_URL` ändern, zum Beispiel auf eigene Dienste. Unter der Adresssuche steht der von Nominatim verlangte Quellenhinweis (Daten © OpenStreetMap-Mitwirkende, ODbL). Bei einem anderen Dienst dessen Namen in `GEOCODER_NAME` eintragen.

Karten werden erst geladen, wenn der Besuch zustimmt: Statt der Karte erscheint zunächst ein Hinweis auf den Kartendienst mit Link zu dessen Datenschutzerklärung und dem Button „Karte laden“. Mit „Karten immer anzeigen“ merkt sich der Browser die Zustimmung (localStorage), bis sie unter einer Karte wieder zurückgenommen wird. Name und Datenschutzerklärung des Dienstes stehen in `MAP_PROVIDER` und `MAP_PRIVACY_URL`.

### Content Security Policy

Alle Seiten werden mit einer Content Security Policy ausgeliefert (`app/Http/Middleware/ContentSecurityPolicy.php`). Skripte laufen nur vom eigenen Host oder mit der Nonce der jeweiligen Anfrage; Vite, Livewire und Flux setzen sie selbst. Eigene Inline-Skripte in Blade brauchen `nonce="{{ Vite::cspNonce() }}"`. Nur für Inline-Styles (Flux, Livewire, FullCalendar) ist `'unsafe-inline'` erlaubt.

Livewire läuft im CSP-sicheren Modus (`csp_safe` in `config/livewire.php`), daher ohne `'unsafe-eval'`. Ausdrücke in `x-data`, `x-on`, `x-show` usw. werden ohne `eval` ausgewertet: ein Ausdruck pro Attribut, keine Arrow-Funktionen, kein `?.`/`??`, kein Zugriff auf `window` oder `document`. Logik gehört in Komponenten, die mit `component()` aus `resources/js/alpine.js` registriert werden. Daten an Komponenten mit `{{ Js::encode(...) }}` übergeben, nicht mit `@js(...)` (das erzeugt `JSON.parse(...)`).

Externe Verbindungen sind nur zum Host des Kartenstils (`MAP_STYLE_URL`) erlaubt. Lädt ein anderer Kartenstil Kacheln, Schriften oder Bilder von weiteren Hosts, gehören diese kommagetrennt in `CSP_HOSTS`. `/embed` darf auf beliebigen Websites eingebettet werden, alle anderen Seiten gar nicht (`frame-ancestors 'none'`). Setzt ein Proxy bereits eine eigene Policy, lässt sich der Header mit `CSP_ENABLED=false` abschalten.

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

Datenbank und `APP_KEY` werden beim ersten Start angelegt, Migrationen laufen bei jedem Update automatisch. Artisan-Befehle als Dienstbenutzer: `calendar-artisan calendar:sync`. Test in einer VM: `nix build .#checks.x86_64-linux.nixos`.

Nach Änderungen an `composer.lock` oder `package-lock.json` die Hashes in `nix/package.nix` mit `nix/update-hashes.sh` neu berechnen; sonst schlägt der Nix-Build (und der CI-Job `nix`) mit „hash mismatch“ fehl.

## Einbettung

Den Code erzeugt das Backend unter **Einbetten**. Die Parameter von `/embed`:

| Parameter | Bedeutung |
|---|---|
| `groups[]`, `locations[]`, `tags[]` | Kurznamen zur Vorauswahl, je einer pro Parameter, z. B. `tags[0]=intern&tags[1]=konzert` (`tags[]=…` und kommagetrennte Listen wie `tags=intern,konzert` gehen ebenfalls) |
| `view` | `listUpcoming` (Standard: alle Termine ab heute als Liste, ohne Navigation), `dayGridMonth`, `timeGridWeek`, `timeGridDay`, `listWeek`, `listMonth`, `listYear` |
| `filter=1` | Filter für Besucher anzeigen |
| `header=0` | Navigation ausblenden |
| `theme` | `light`, `dark` oder `auto` (nach Systemeinstellung); die Einbettung bringt einen passenden Hintergrund mit (weiß bzw. dunkel) |

In den Listenansichten der Einbettung klappen die Details eines Termins unter dem Eintrag auf (per Klick oder Enter/Leertaste). In Monats- und Wochenansicht öffnet sich wie im Kalender ein Dialog. Ein Dialog läge in hohen iframes mit automatischer Höhe sonst oft außerhalb des sichtbaren Bereichs.

Der JSON-Feed `/events.json?start=…&end=…` (gleiche Filterparameter, zusätzlich `q`) ist öffentlich und CORS-fähig.

## Testumgebung

Eine vollständige lokale Umgebung mit Keycloak, Nextcloud, MariaDB und PostgreSQL beschreibt [testenv/README.md](testenv/README.md):

```bash
testenv/setup.sh && testenv/serve.sh
```

## Entwicklung

```bash
composer dev        # Server, Queue, Logs, Vite
composer test       # Pest (SQLite im Speicher)
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=kalender DB_USERNAME=kalender DB_PASSWORD=kalender \
  vendor/bin/pest   # gegen PostgreSQL bzw. MariaDB (Port 3307) der Testumgebung
composer analyse    # PHPStan (Larastan, Level 8)
vendor/bin/pint     # Code-Style
```
