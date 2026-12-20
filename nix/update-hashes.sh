#!/usr/bin/env bash
# Berechnet vendorHash (composer.lock) und npmDeps.hash (package-lock.json)
# in nix/package.nix neu. Aufruf nach `composer update` bzw. `npm update`:
#
#   nix/update-hashes.sh
set -euo pipefail

cd "$(dirname "$0")/.."
file=nix/package.nix
backup=$(mktemp)
cp "$file" "$backup"
trap 'cp "$backup" "$file"; rm -f "$backup"; echo "Abgebrochen, $file unverändert." >&2' ERR INT

replace() { # Muster der Zeile, neuer Hash
  sed -i -E "s|^(\s*$1 = \")[^\"]*(\";)|\1$2\2|" "$file"
}

echo "npm: Hash aus package-lock.json berechnen …"
npm_hash=$(nix shell --inputs-from . nixpkgs#prefetch-npm-deps -c prefetch-npm-deps package-lock.json 2>/dev/null)
replace hash "$npm_hash"

echo "Composer: Vendor-Verzeichnis bauen …"
replace vendorHash ""
if output=$(nix build .#calendar.composerVendor --no-link 2>&1); then
  echo "Composer-Vendor ließ sich ohne Hash bauen, das sollte nicht passieren:" >&2
  echo "$output" >&2
  false
fi
vendor_hash=$(grep -oP '^\s*got:\s*\Ksha256-\S+' <<<"$output" | head -1)
if [[ -z $vendor_hash ]]; then
  echo "$output" >&2
  false
fi
replace vendorHash "$vendor_hash"

echo "Prüfen: Paket bauen …"
nix build .#calendar --no-link

trap - ERR INT

if cmp -s "$backup" "$file"; then
  echo "Hashes sind aktuell."
else
  echo "Aktualisiert:"
  diff -U0 "$backup" "$file" | grep '^[-+] ' || true
fi
rm -f "$backup"
