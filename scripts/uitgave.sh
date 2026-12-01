#!/usr/bin/env bash
# Bouwt een uitgave: het pakket (een zip met alleen de map hellogekko-koppeling erin) en hellowordpress.json, het bestand dat elke site
# opvraagt om te zien welke versie de nieuwste is. Gebruik: scripts/uitgave.sh <map voor de uitvoer>
set -euo pipefail
cd "$(dirname "$0")/.."
uit="${1:?Geef de map voor de uitvoer}"
versie="$(sed -n 's/^ \* Version: \([0-9.]*\)$/\1/p' hellogekko-koppeling/hellogekko-koppeling.php)"
code="$(sed -n "s/^define('HELLOGEKKO_KOPPELING_VERSIE', '\([0-9.]*\)');$/\1/p" hellogekko-koppeling/hellogekko-koppeling.php)"
[ -n "$versie" ] || { echo "De versie in de kop is niet te lezen" >&2; exit 1; }
[ "$versie" = "$code" ] || { echo "De versie in de kop ($versie) is niet de versie in de code ($code)" >&2; exit 1; }
if [ "${GITHUB_REF_TYPE:-}" = "tag" ] && [ "${GITHUB_REF_NAME:-}" != "v$versie" ]; then echo "De tag ($GITHUB_REF_NAME) hoort v$versie te zijn" >&2; exit 1; fi
mkdir -p "$uit"; rm -f "$uit/hellogekko-koppeling.zip" "$uit/hellowordpress.json"
zip -q -r -X "$uit/hellogekko-koppeling.zip" hellogekko-koppeling -x '*/.*'
printf '{"naam":"HelloWordPress","versie":"%s","pakket":"https://github.com/HelloGekko/HelloWordPress/releases/download/v%s/hellogekko-koppeling.zip"}\n' "$versie" "$versie" > "$uit/hellowordpress.json"
echo "Uitgave $versie in $uit"
