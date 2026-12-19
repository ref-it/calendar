#!/usr/bin/env bash
# Startet die App gegen die Testumgebung: Webserver auf http://localhost:8000
# und den Scheduler (Kalender-Synchronisation alle 15 Minuten).
set -euo pipefail
cd "$(dirname "$0")/.."

if [ ! -f .env.testenv ]; then
    echo "Bitte zuerst testenv/setup.sh ausführen." >&2
    exit 1
fi

export APP_ENV=testenv
exec npx concurrently -k -n server,scheduler -c "#93c5fd,#86efac" \
    "php artisan serve --host=localhost --port=8000" \
    "php artisan schedule:work"
