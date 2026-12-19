#!/usr/bin/env bash
#
# Richtet die Testumgebung ein:
#   - startet Keycloak, Nextcloud, MariaDB und PostgreSQL (testenv/compose.yaml)
#   - legt in Nextcloud Kalender mit Beispielterminen an
#   - schreibt .env.testenv, migriert die Datenbank und synchronisiert die Kalender
#
# Aufruf:  testenv/setup.sh [mariadb|pgsql]     (Standard: mariadb)
#
set -euo pipefail

cd "$(dirname "$0")/.."

DB="${1:-mariadb}"
case "$DB" in
    mariadb) DB_PORT=3307 ;;
    pgsql) DB_PORT=5433 ;;
    *) echo "Unbekannte Datenbank: $DB (erlaubt: mariadb, pgsql)" >&2; exit 1 ;;
esac

APP_URL="http://localhost:8000"
NC_URL="http://localhost:8081"
NC_USER="admin"
NC_PASSWORD="Kalender-Test-2026"
KC_URL="http://localhost:8080"

if docker compose version >/dev/null 2>&1; then
    compose() { docker compose -f testenv/compose.yaml "$@"; }
elif command -v podman-compose >/dev/null 2>&1; then
    compose() { podman-compose -f testenv/compose.yaml "$@"; }
else
    echo "docker compose oder podman-compose wird benötigt." >&2
    exit 1
fi

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }

wait_for() {
    local name="$1" check="$2" i
    printf '    warte auf %s ' "$name"
    for i in $(seq 1 120); do
        if eval "$check" >/dev/null 2>&1; then
            echo " bereit"
            return 0
        fi
        printf '.'
        sleep 3
    done
    echo " Zeitüberschreitung" >&2
    exit 1
}

step "Container starten"
compose up -d

wait_for "Keycloak" "curl -fsS $KC_URL/realms/kalender/.well-known/openid-configuration"
wait_for "Nextcloud" "curl -fsS $NC_URL/status.php | grep -q '\"installed\":true'"
if [ "$DB" = mariadb ]; then
    wait_for "MariaDB" "compose exec -T mariadb mariadb -ukalender -pkalender -e 'select 1' kalender"
else
    wait_for "PostgreSQL" "compose exec -T postgres pg_isready -U kalender -d kalender"
fi

# ---------------------------------------------------------------------------
step "Nextcloud: Kalender anlegen"

occ() { compose exec -T -u www-data nextcloud php occ "$@"; }

# Die Kalender-App ist nur für die Weboberfläche nötig (CalDAV funktioniert ohne).
occ app:install calendar >/dev/null 2>&1 || occ app:enable calendar >/dev/null 2>&1 \
    || echo "    Hinweis: Kalender-App nicht installiert (kein Internet?) – CalDAV funktioniert trotzdem."

for calendar in chor jugend sport vorstand; do
    occ dav:create-calendar "$NC_USER" "$calendar" >/dev/null 2>&1 || true
done

# ---------------------------------------------------------------------------
step "Nextcloud: Beispieltermine eintragen"

# Datum relativ zu heute, z. B. day "monday" 1 -> Montag der übernächsten Woche
day() { date -d "$1 + $2 weeks" +%Y%m%d; }
stamp=$(date -u +%Y%m%dT%H%M%SZ)

VTIMEZONE='BEGIN:VTIMEZONE
TZID:Europe/Berlin
BEGIN:DAYLIGHT
TZOFFSETFROM:+0100
TZOFFSETTO:+0200
TZNAME:CEST
DTSTART:19700329T020000
RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU
END:DAYLIGHT
BEGIN:STANDARD
TZOFFSETFROM:+0200
TZOFFSETTO:+0100
TZNAME:CET
DTSTART:19701025T030000
RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU
END:STANDARD
END:VTIMEZONE'

# put_event <kalender> <uid> <VEVENT-Eigenschaften (ohne UID/DTSTAMP)>
put_event() {
    local calendar="$1" uid="$2" body="$3"
    printf 'BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Kalender Testumgebung//DE\r\n%s\r\nBEGIN:VEVENT\r\nUID:%s\r\nDTSTAMP:%s\r\n%s\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n' \
        "${VTIMEZONE//$'\n'/$'\r\n'}" "$uid" "$stamp" "${body//$'\n'/$'\r\n'}" \
    | curl -fsS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X PUT \
        -H 'Content-Type: text/calendar; charset=utf-8' --data-binary @- \
        "$NC_URL/remote.php/dav/calendars/$NC_USER/$calendar/$uid.ics"
    echo "    $calendar: $uid"
}

put_event chor chorprobe "SUMMARY:Chorprobe
DTSTART;TZID=Europe/Berlin:$(day monday -2)T193000
DTEND;TZID=Europe/Berlin:$(day monday -2)T213000
RRULE:FREQ=WEEKLY;COUNT=26
EXDATE;TZID=Europe/Berlin:$(day monday 1)T193000
LOCATION:Gemeindesaal, Kirchplatz 1
CATEGORIES:Probe
DESCRIPTION:Wöchentliche Probe. Bitte Noten mitbringen.\nIn der Woche ab dem $(date -d 'monday + 1 weeks' +%d.%m.) fällt die Probe aus."

put_event chor konzert "SUMMARY:Konzert
DTSTART;TZID=Europe/Berlin:$(day saturday 2)T170000
DTEND;TZID=Europe/Berlin:$(day saturday 2)T190000
LOCATION:Stadtkirche St. Marien, Marktplatz 3
CATEGORIES:Konzert,Offen für alle
URL:https://example.org/konzert
DESCRIPTION:Eintritt frei, um Spenden wird gebeten."

put_event jugend gruppenstunde "SUMMARY:Gruppenstunde
DTSTART;TZID=Europe/Berlin:$(day wednesday -1)T170000
DTEND;TZID=Europe/Berlin:$(day wednesday -1)T183000
RRULE:FREQ=WEEKLY;COUNT=20
LOCATION:JuZ
CATEGORIES:Offen für alle"

put_event jugend freizeit "SUMMARY:Wochenendfreizeit
DTSTART;VALUE=DATE:$(day friday 3)
DTEND;VALUE=DATE:$(date -d "$(day friday 3) + 3 days" +%Y%m%d)
LOCATION:Jugendherberge am See
CATEGORIES:Ausflug"

put_event jugend abgesagt "SUMMARY:Kinoabend (abgesagt)
DTSTART;TZID=Europe/Berlin:$(day friday 1)T190000
DTEND;TZID=Europe/Berlin:$(day friday 1)T220000
STATUS:CANCELLED"

put_event sport training "SUMMARY:Training
DTSTART;TZID=Europe/Berlin:$(day tuesday -1)T180000
DTEND;TZID=Europe/Berlin:$(day tuesday -1)T193000
RRULE:FREQ=WEEKLY;BYDAY=TU,TH;COUNT=40
LOCATION:Halle Nord, Eingang B
CATEGORIES:Training"

put_event sport turnier "SUMMARY:Vereinsturnier
DTSTART;VALUE=DATE:$(day saturday 4)
DTEND;VALUE=DATE:$(date -d "$(day saturday 4) + 1 day" +%Y%m%d)
LOCATION:Sporthalle Nord
CATEGORIES:Turnier,Offen für alle"

put_event sport privat "SUMMARY:Trainerbesprechung (privat)
DTSTART;TZID=Europe/Berlin:$(day monday 1)T200000
DTEND;TZID=Europe/Berlin:$(day monday 1)T210000
CLASS:PRIVATE"

put_event vorstand sitzung "SUMMARY:Vorstandssitzung
DTSTART;TZID=Europe/Berlin:$(day thursday 1)T200000
DTEND;TZID=Europe/Berlin:$(day thursday 1)T220000
LOCATION:Stadtbibliothek
CATEGORIES:Intern"

put_event vorstand vertraulich "SUMMARY:Personalgespräch
DTSTART;TZID=Europe/Berlin:$(day thursday 2)T180000
DTEND;TZID=Europe/Berlin:$(day thursday 2)T190000
LOCATION:Gemeindesaal
DESCRIPTION:Vertraulich
CLASS:CONFIDENTIAL"

# ---------------------------------------------------------------------------
step "Nextcloud: Sport-Kalender öffentlich freigeben"

curl -fsS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X POST \
    -H 'Content-Type: application/xml; charset=utf-8' \
    --data '<?xml version="1.0"?><cs:publish-calendar xmlns:cs="http://calendarserver.org/ns/"/>' \
    "$NC_URL/remote.php/dav/calendars/$NC_USER/sport/" || true

PUBLIC_URL=$(curl -fsS -u "$NC_USER:$NC_PASSWORD" -X PROPFIND -H 'Depth: 0' \
    -H 'Content-Type: application/xml; charset=utf-8' \
    --data '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:cs="http://calendarserver.org/ns/"><d:prop><cs:publish-url/></d:prop></d:propfind>' \
    "$NC_URL/remote.php/dav/calendars/$NC_USER/sport/" \
    | grep -o 'public-calendars/[A-Za-z0-9]*' | head -1 || true)

if [ -z "$PUBLIC_URL" ]; then
    echo "Freigabe-Link für den Sport-Kalender konnte nicht ermittelt werden." >&2
    exit 1
fi
PUBLIC_URL="$NC_URL/remote.php/dav/$PUBLIC_URL/"
echo "    $PUBLIC_URL"

# ---------------------------------------------------------------------------
step "App konfigurieren (.env.testenv)"

if [ "$DB" = mariadb ]; then DB_CONNECTION=mariadb; else DB_CONNECTION=pgsql; fi
APP_KEY=$(grep -s '^APP_KEY=base64:' .env.testenv | cut -d= -f2- || true)
[ -n "$APP_KEY" ] || APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"

cat > .env.testenv <<ENV
# Erzeugt von testenv/setup.sh – wird beim nächsten Aufruf überschrieben.
APP_NAME=Kalender
APP_ENV=testenv
APP_KEY=$APP_KEY
APP_DEBUG=true
APP_URL=$APP_URL
APP_TIMEZONE=Europe/Berlin
APP_LOCALE=de
APP_FALLBACK_LOCALE=en

LOG_CHANNEL=stack
LOG_LEVEL=debug

DB_CONNECTION=$DB_CONNECTION
DB_HOST=127.0.0.1
DB_PORT=$DB_PORT
DB_DATABASE=kalender
DB_USERNAME=kalender
DB_PASSWORD=kalender

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database

OIDC_BASE_URL=$KC_URL/realms/kalender
OIDC_CLIENT_ID=kalender
OIDC_CLIENT_SECRET=kalender-secret
OIDC_REDIRECT_URI=$APP_URL/auth/oidc/callback
OIDC_ALLOWED_GROUPS=kalender-admins
OIDC_GROUPS_CLAIM=groups

CALENDAR_SYNC_PAST_DAYS=90
CALENDAR_SYNC_FUTURE_DAYS=365
ENV
echo "    .env.testenv geschrieben ($DB_CONNECTION)"

# ---------------------------------------------------------------------------
step "Datenbank einrichten und Kalender synchronisieren"

[ -f public/build/manifest.json ] || npm run build
[ -e public/storage ] || php artisan storage:link

export APP_ENV=testenv
TESTENV_NEXTCLOUD_URL="$NC_URL" TESTENV_NEXTCLOUD_USER="$NC_USER" \
TESTENV_NEXTCLOUD_PASSWORD="$NC_PASSWORD" TESTENV_PUBLIC_CALENDAR_URL="$PUBLIC_URL" \
    php artisan migrate:fresh --force --seed --seeder=TestEnvironmentSeeder
php artisan calendar:sync

cat <<INFO

$(printf '\033[1;32m')Testumgebung bereit.$(printf '\033[0m')

  App starten:      testenv/serve.sh
  Kalender:         $APP_URL
  Admin-Backend:    $APP_URL/admin
                      Keycloak-Login admin / admin   (Gruppe kalender-admins)
                      Keycloak-Login gast / gast     (ohne Berechtigung -> abgewiesen)
  Nextcloud:        $NC_URL    ($NC_USER / $NC_PASSWORD)
  Keycloak-Admin:   $KC_URL    (admin / admin)

  Termine in Nextcloud ändern und mit "APP_ENV=testenv php artisan calendar:sync"
  oder dem Button im Backend übernehmen. Beenden: testenv/teardown.sh
INFO
