#!/usr/bin/env bash
# Alle controles: elk PHP-bestand is geldig, de tests slagen, en een uitgave is te bouwen.
set -euo pipefail
cd "$(dirname "$0")/.."
for f in hellogekko-koppeling/*.php tests/*.php; do php -l "$f" > /dev/null; done
for t in tests/*-test.php; do printf '%s: ' "$t"; php "$t" | tail -1; done
tmp="$(mktemp -d)"; scripts/uitgave.sh "$tmp" > /dev/null
[ "$(unzip -Z1 "$tmp/hellogekko-koppeling.zip" | cut -d/ -f1 | sort -u)" = "hellogekko-koppeling" ] || { echo "Het pakket hoort precies één map te bevatten: hellogekko-koppeling" >&2; exit 1; }
unzip -Z1 "$tmp/hellogekko-koppeling.zip" | grep -qx 'hellogekko-koppeling/hellogekko-koppeling.php' || { echo "Het hoofdbestand ontbreekt in het pakket" >&2; exit 1; }
php -r '$j = json_decode(file_get_contents($argv[1]), true); exit(is_array($j) && preg_match("#^https://github\.com/HelloGekko/HelloWordPress/releases/download/v" . preg_quote($j["versie"], "#") . "/hellogekko-koppeling\.zip$#", $j["pakket"]) ? 0 : 1);' "$tmp/hellowordpress.json" || { echo "hellowordpress.json klopt niet" >&2; exit 1; }
rm -rf "$tmp"; echo "Alles goed"
