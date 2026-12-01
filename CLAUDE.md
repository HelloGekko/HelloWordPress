# HelloWordPress

De WordPress-plugin van HelloGekko. Deze repository is openbaar. Lees ook `README.md`.

## De naam: voor altijd zo

Besluit van 1 december 2026. De plugin heette HelloGekko Koppeling en heet nu HelloWordPress. **Alleen de naam die een mens ziet is veranderd.** Alles eronder blijft `hellogekko`, voor altijd:

| Wat | Blijft |
|---|---|
| De map van de plugin | `hellogekko-koppeling` |
| Het hoofdbestand | `hellogekko-koppeling/hellogekko-koppeling.php` |
| De slug voor WordPress | `hellogekko-koppeling` |
| De adressen in de REST API | `/wp-json/hellogekko/v1/…` |
| Functies en constanten in PHP | `hellogekko_…`, `HELLOGEKKO_…` |
| Opties, velden en tijdelijke waarden | `hellogekko_…`, `_hellogekko_…` |
| De namen in het register van functies | `hellogekko/…` |
| Het menu in WordPress | HelloGekko |
| Het pakket van een uitgave | `hellogekko-koppeling.zip` |

Waarom: voor WordPress is een andere map een andere plugin. Dan werkt geen site zichzelf meer bij en zijn alle instellingen, regels en redirects weg.

Wat wel HelloWordPress heet: de naam in de kop van het hoofdbestand, de titels van schermen, meldingen aan een mens, de repository en `hellowordpress.json`.

Schrijf dus nooit `hellowordpress` in een map, een slug, een adres, een optie of een functienaam. De test `tests/bijwerken-test.php` bewaakt de map en de adressen.

## Werkafspraken

- De repository is openbaar. Geen namen van klanten, geen adressen van hun sites, geen sleutels of wachtwoorden. Ook niet in tests of commentaar.
- Elke wijziging krijgt een test. `scripts/test.sh` moet slagen voor je iets op `main` zet.
- De versie staat op twee plekken in het hoofdbestand: in de kop (`Version:`) en in `HELLOGEKKO_KOPPELING_VERSIE`. Altijd samen ophogen.
- Een uitgave ontstaat vanzelf zodra de versie op `main` omhoog gaat: GitHub maakt dan de uitgave `v<versie>`. De sites van klanten zetten hem er daarna vanzelf op. De versie ophogen op `main` is dus meteen live bij klanten: eerst testen, en de versie pas ophogen als het af is.
- Het bijwerken zelf, in het hoofdbestand, mag nooit stukgaan. Een site met een kapotte versie krijgt geen volgende meer.
- De plugin blijft werken op PHP 7.4 en WordPress 6.0.
- Alles in het Nederlands: commentaar, schermen en commits.
