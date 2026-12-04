# HelloWordPress

De WordPress-plugin van HelloGekko. Hij houdt de vindbaarheid en de teksten van een site bij, en laat een AI zoals Claude de site lezen en, na een ja van een mens, bijwerken.

In WordPress heet de plugin HelloWordPress. De map heet `hellogekko-koppeling`; dat blijft zo, zie `CLAUDE.md`.

## Wat hij doet

- Titels en omschrijvingen voor Google, naast Yoast.
- Gegevens voor Google en AI (structured data) met regels per soort pagina.
- Tekst en velden van een pagina lezen en wijzigen, ook in Elementor en ACF, met een weg terug.
- Redirects, en tellen welke adressen niet bestaan.
- Melden welke updates er klaarstaan.
- IndexNow, en een pagina als kale tekst voor AI. Beide staan uit tot een beheerder ze aanzet.

## Installeren

Download `hellogekko-koppeling.zip` bij de nieuwste uitgave, en zet hem in WordPress onder Plugins, Nieuwe plugin, Plugin uploaden. Daarna werkt de plugin zichzelf bij.

## Bijwerken

Elke site vraagt twee keer per dag op of er een nieuwe versie is, en zet die er zelf op. Onder HelloGekko, Bijwerken in WordPress kan het ook met een knop.

Tot en met 2.2.0 vraagt een site dat bij de nieuwste uitgave in deze repository. Vanaf 2.2.1 vraagt hij het bij `mcp.hellogekko.nl`. Versie 2.2.1 is de laatste uitgave hier: hij zet elke site over naar dat adres.

## Ontwikkelen

```bash
scripts/test.sh
```

Dat controleert elk PHP-bestand, draait de tests en bouwt een uitgave op proef. Er is alleen PHP en `zip` voor nodig.

Een uitgave maken: hoog de versie op in `hellogekko-koppeling/hellogekko-koppeling.php` (twee plekken) en zet het op `main`. GitHub maakt dan de uitgave, en de sites zetten hem er zelf op.

## Licentie

GPL-2.0-or-later.
