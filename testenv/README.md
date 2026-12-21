# Testumgebung

Komplette lokale Umgebung zum Ausprobieren der App von Ende zu Ende:

| Dienst | Adresse | Zugang |
|---|---|---|
| App | http://localhost:8000 | Login über Keycloak (siehe unten) |
| Keycloak (OIDC) | http://localhost:8080 | Admin-Konsole: `admin` / `admin` |
| Nextcloud (CalDAV) | http://localhost:8081 | `admin` / `Kalender-Test-2026` |
| MariaDB | 127.0.0.1:3307 | `kalender` / `kalender` |
| PostgreSQL | 127.0.0.1:5433 | `kalender` / `kalender` |

Benötigt: Docker mit Compose-Plugin (oder `podman-compose`), PHP, Composer und Node.js.

## Starten

```bash
testenv/setup.sh            # MariaDB (Standard)
testenv/setup.sh pgsql      # oder PostgreSQL
testenv/serve.sh            # App und Scheduler starten
```

`setup.sh` startet die Container, legt in Nextcloud die Kalender `chor`, `jugend`, `sport` und `vorstand` mit Beispielterminen an, gibt `sport` öffentlich frei, schreibt `.env.testenv`, migriert die Datenbank und synchronisiert die Kalender. Das Skript lässt sich jederzeit erneut ausführen, auch zum Wechsel der Datenbank. Die normale `.env` bleibt dabei unangetastet; die App nutzt die Testkonfiguration nur mit `APP_ENV=testenv`.

## Was sich testen lässt

- **Anmeldung:** `admin` / `admin` ist in der Keycloak-Gruppe `kalender-admins` und kommt ins Backend. `gast` / `gast` wird abgewiesen.
- **Abmelden:** „Abmelden“ im Backend meldet auch bei Keycloak ab. Umgekehrt beendet eine Abmeldung direkt bei Keycloak (http://localhost:8080/realms/kalender/protocol/openid-connect/logout oder in der Admin-Konsole unter *Sessions*) per Back-Channel-Logout auch die Sitzung im Backend. Keycloak läuft dafür im Netz des Hosts, damit es die App unter `localhost:8000` erreicht.
- **Gruppen:** Chor und Jugendgruppe sind private Kalender mit Zugangsdaten. Der Sportverein hängt am öffentlichen Freigabe-Link. Der Vorstand ist eine nicht öffentliche Gruppe und erscheint nur im Backend.
- **Termine:** Serien mit Ausnahme (eine Chorprobe fällt aus), Termine über mehrere Tage, Tags aus Kategorien. Ein abgesagter Termin erscheint durchgestrichen und als „Abgesagt“ markiert, ein privater wird nicht übernommen, ein vertraulicher erscheint nur als „Belegt“.
- **Orte:** „Gemeindesaal, Kirchplatz 1“, „JuZ“ und „Halle Nord, Eingang B“ werden automatisch zugeordnet. „Stadtkirche St. Marien“ und „Jugendherberge am See“ bleiben offen und lassen sich im Backend unter **Orte** zuordnen.
- **Synchronisation:** Termine in Nextcloud ändern (Weboberfläche oder CalDAV-Client), dann im Backend auf „Synchronisieren“ klicken, `APP_ENV=testenv php artisan calendar:sync` ausführen oder auf den Scheduler warten (alle 15 Minuten).

## Beenden

```bash
testenv/teardown.sh             # Container stoppen, Daten bleiben erhalten
testenv/teardown.sh --volumes   # zusätzlich alle Daten löschen
```

Die Zugangsdaten sind absichtlich einfach und nur für den lokalen Test gedacht; alle Ports sind ausschließlich an 127.0.0.1 gebunden.

## Tests gegen MariaDB oder PostgreSQL

```bash
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=kalender DB_USERNAME=kalender DB_PASSWORD=kalender vendor/bin/pest
```

Für MariaDB `DB_CONNECTION=mariadb` und `DB_PORT=3307`.
