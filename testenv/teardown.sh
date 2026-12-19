#!/usr/bin/env bash
# Stoppt die Testumgebung. Mit --volumes werden auch alle Daten gelöscht
# (Nextcloud, Datenbanken), sodass setup.sh wieder bei null beginnt.
set -euo pipefail
cd "$(dirname "$0")/.."

if docker compose version >/dev/null 2>&1; then
    docker compose -f testenv/compose.yaml down "$@"
else
    podman-compose -f testenv/compose.yaml down "$@"
fi
