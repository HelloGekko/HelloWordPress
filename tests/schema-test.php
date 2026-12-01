<?php
/**
 * De motor van 'Structured data' (wordpress/hellogekko-koppeling/schema.php) zonder WordPress: het bouwen van een blok uit de velden
 * van een regel, wat er ontbreekt, en de waarden van ACF. Draait vanuit tests/schema.test.js als PHP op de machine staat.
 * Elke regel 'ok …' is een geslaagde controle; een fout stopt met code 1.
 */
define('HELLOGEKKO_SCHEMA_TEST', true);
function wp_get_attachment_url($id) { return $id ? "https://voorbeeld.nl/wp-content/uploads/beeld-$id.jpg" : false; }
function get_permalink($id) { return "https://voorbeeld.nl/?p=$id"; }
function get_term($id) { return (object) array('name' => "Term $id"); }
function is_wp_error($x) { return false; }
function get_userdata($id) { return (object) array('display_name' => "Gebruiker $id"); }
function wp_timezone() { return new DateTimeZone('Europe/Amsterdam'); }
require __DIR__ . '/../hellogekko-koppeling/schema.php';

$n = 0;
function gelijk($wat, $verwacht, $naam) { global $n; if ($wat !== $verwacht) { fwrite(STDERR, "FOUT: $naam\n  verwacht: " . json_encode($verwacht, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n  kreeg:    " . json_encode($wat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"); exit(1); } $n++; echo "ok $naam\n"; }

// Een pagina met velden, en een herhaalveld met drie rijen waarvan één leeg
$pagina = array('wp:titel' => 'Meer <b>aanvragen</b> &amp; meer   omzet', 'acf:datum' => '2026-12-03T10:00:00+01:00', 'acf:zaal' => 'De Vasim', 'acf:adres' => '', 'acf:prijs' => '0', 'acf:woorden' => '850', 'acf:gratis' => false, 'meta:leeg' => '');
$rijen = array('faq' => array(array('vraag' => 'Hoe lang duurt SEO?', 'antwoord' => '<p>Reken op vier tot zes maanden.</p>'), array('vraag' => '', 'antwoord' => ''), array('vraag' => 'Wat kost het?', 'antwoord' => 'Dat hangt af van je markt.')), 'sprekers' => array(array('naam' => 'Sanne'), array('naam' => 'Noor')));
$haal = function ($bron, $waarde, $rij) use ($pagina, $rijen) {
    if ($bron === 'vast') { return $waarde; }
    if ($bron === 'keuze') { return 'https://schema.org/' . $waarde; }
    if ($bron === 'subveld') { return is_array($rij) && isset($rij[$waarde]) ? $rij[$waarde] : ''; }
    if ($bron === 'herhaal') { return isset($rijen[$waarde]) ? $rijen[$waarde] : array(); }
    return isset($pagina["$bron:$waarde"]) ? $pagina["$bron:$waarde"] : '';
};

$event = hellogekko_schema_bouw('Event', array(
    array('veld' => 'name', 'bron' => 'wp', 'waarde' => 'titel'),
    array('veld' => 'startDate', 'bron' => 'acf', 'waarde' => 'datum'),
    array('veld' => 'location', 'bron' => 'sub', 'soort' => 'Place', 'velden' => array(array('veld' => 'name', 'bron' => 'acf', 'waarde' => 'zaal'), array('veld' => 'address', 'bron' => 'acf', 'waarde' => 'adres'))),
    array('veld' => 'organizer', 'bron' => 'sub', 'soort' => 'Organization', 'velden' => array(array('veld' => 'name', 'bron' => 'meta', 'waarde' => 'leeg'))),
    array('veld' => 'eventStatus', 'bron' => 'keuze', 'waarde' => 'EventScheduled'),
    array('veld' => 'offers', 'bron' => 'sub', 'soort' => 'Offer', 'velden' => array(array('veld' => 'price', 'bron' => 'acf', 'waarde' => 'prijs', 'getal' => true))),
    array('veld' => 'isAccessibleForFree', 'bron' => 'acf', 'waarde' => 'gratis'),
    array('veld' => 'performer', 'bron' => 'herhaal', 'waarde' => 'sprekers', 'soort' => 'Person', 'velden' => array(array('veld' => 'name', 'bron' => 'subveld', 'waarde' => 'naam'))),
    array('veld' => 'keywords', 'bron' => 'vast', 'waarde' => 'seo'), array('veld' => 'keywords', 'bron' => 'vast', 'waarde' => 'website'),
    array('veld' => '@id', 'bron' => 'vast', 'waarde' => 'mag niet'), array('veld' => 'description', 'bron' => '', 'waarde' => 'x'),
), $haal);
gelijk($event, array('@type' => 'Event', 'name' => 'Meer aanvragen & meer omzet', 'startDate' => '2026-12-03T10:00:00+01:00',
    'location' => array('@type' => 'Place', 'name' => 'De Vasim'), 'eventStatus' => 'https://schema.org/EventScheduled', 'offers' => array('@type' => 'Offer', 'price' => 0),
    'isAccessibleForFree' => false, 'performer' => array(array('@type' => 'Person', 'name' => 'Sanne'), array('@type' => 'Person', 'name' => 'Noor')), 'keywords' => array('seo', 'website')),
    'een blok: tekst zonder opmaak, lege velden en lege onderliggende soorten weg, een getal als getal, nee blijft staan, een herhaalveld wordt een lijst, tweemaal hetzelfde veld ook');

$faq = hellogekko_schema_bouw('FAQPage', array(array('veld' => 'mainEntity', 'bron' => 'herhaal', 'waarde' => 'faq', 'soort' => 'Question', 'velden' => array(
    array('veld' => 'name', 'bron' => 'subveld', 'waarde' => 'vraag'),
    array('veld' => 'acceptedAnswer', 'bron' => 'sub', 'soort' => 'Answer', 'velden' => array(array('veld' => 'text', 'bron' => 'subveld', 'waarde' => 'antwoord'))),
))), $haal);
gelijk(count($faq['mainEntity']), 2, 'veelgestelde vragen uit een herhaalveld: de lege rij telt niet mee');
gelijk($faq['mainEntity'][0], array('@type' => 'Question', 'name' => 'Hoe lang duurt SEO?', 'acceptedAnswer' => array('@type' => 'Answer', 'text' => 'Reken op vier tot zes maanden.')), 'per rij een vraag met het antwoord eronder, het subveld uit de rij');
gelijk(hellogekko_schema_bouw('Event', array(array('veld' => 'performer', 'bron' => 'herhaal', 'waarde' => 'sprekers', 'subveld' => 'naam')), $haal), array('@type' => 'Event', 'performer' => array('Sanne', 'Noor')), 'een herhaalveld met één subveld per rij wordt een lijst met waarden');
gelijk(hellogekko_schema_bouw('Event', array(array('veld' => 'name', 'bron' => 'meta', 'waarde' => 'leeg')), $haal), null, 'alles leeg: geen blok');
gelijk(hellogekko_schema_bouw('Event', array(array('veld' => 'startDate', 'bron' => 'vast', 'waarde' => '2026-12-03T10:00', 'tijdstip' => true), array('veld' => 'endDate', 'bron' => 'vast', 'waarde' => '2026-12-03', 'tijdstip' => true), array('veld' => 'isAccessibleForFree', 'bron' => 'vast', 'waarde' => 'Ja', 'janee' => true), array('veld' => 'maximumAttendeeCapacity', 'bron' => 'vast', 'waarde' => '40', 'getal' => true), array('veld' => 'name', 'bron' => 'vast', 'waarde' => '6541', 'getal' => false)), $haal),
    array('@type' => 'Event', 'startDate' => '2026-12-03T10:00:00+01:00', 'endDate' => '2026-12-03', 'isAccessibleForFree' => true, 'maximumAttendeeCapacity' => 40, 'name' => '6541'),
    'een vaste tekst: een datum met tijd krijgt de tijdzone van de site, een losse datum blijft, ja wordt waar, een getal wordt een getal, tekst blijft tekst');
gelijk(hellogekko_schema_bouw('Event', array(array('veld' => 'performer', 'bron' => 'herhaal', 'waarde' => 'bestaat-niet', 'subveld' => 'naam')), $haal), null, 'een herhaalveld zonder rijen: geen blok');

// Afwijken per pagina (stap 2): een andere waarde op het pad van een veld, ook in een onderliggende soort; binnen een herhaalveld niet
$regel = array(
    array('veld' => 'name', 'bron' => 'wp', 'waarde' => 'titel'),
    array('veld' => 'location', 'bron' => 'sub', 'soort' => 'Place', 'velden' => array(array('veld' => 'name', 'bron' => 'acf', 'waarde' => 'zaal'), array('veld' => 'address', 'bron' => 'acf', 'waarde' => 'adres'))),
    array('veld' => 'offers', 'bron' => 'sub', 'soort' => 'Offer', 'velden' => array(array('veld' => 'price', 'bron' => 'acf', 'waarde' => 'prijs', 'getal' => true))),
    array('veld' => 'eventStatus', 'bron' => 'keuze', 'waarde' => 'EventScheduled'),
    array('veld' => 'isAccessibleForFree', 'bron' => 'acf', 'waarde' => 'gratis', 'janee' => true),
    array('veld' => 'performer', 'bron' => 'herhaal', 'waarde' => 'sprekers', 'soort' => 'Person', 'velden' => array(array('veld' => 'name', 'bron' => 'subveld', 'waarde' => 'naam'))),
);
gelijk(hellogekko_schema_bouw('Event', $regel, $haal, null, array('name' => 'Een <i>andere</i> naam', 'location.name' => 'Zaal 2', 'location.address' => 'Stationsplein 1', 'offers.price' => '25', 'eventStatus' => 'EventPostponed', 'isAccessibleForFree' => 'ja', 'performer.name' => 'Iemand anders', 'bestaat.niet' => 'x')),
    array('@type' => 'Event', 'name' => 'Een andere naam', 'location' => array('@type' => 'Place', 'name' => 'Zaal 2', 'address' => 'Stationsplein 1'), 'offers' => array('@type' => 'Offer', 'price' => 25), 'eventStatus' => 'https://schema.org/EventPostponed', 'isAccessibleForFree' => true, 'performer' => array(array('@type' => 'Person', 'name' => 'Sanne'), array('@type' => 'Person', 'name' => 'Noor'))),
    'afwijken: de naam, een veld dat in de regel leeg was (het adres), een getal, een keuze en ja of nee; een herhaalveld en een pad dat niet bestaat blijven zoals ze zijn');
gelijk(hellogekko_schema_bouw('Event', $regel, $haal, null, array('name' => '   ', 'location.name' => '')), hellogekko_schema_bouw('Event', $regel, $haal), 'een leeg vak is geen afwijking: de regel geldt');

// Wat er ontbreekt
gelijk(hellogekko_schema_mist($event, array('nodig' => array('name', 'startDate', 'location'))), array(), 'compleet');
gelijk(hellogekko_schema_mist($event, array('nodig' => array('name', 'endDate', 'location.address', 'location.name'))), array('endDate', 'location.address'), 'wat mist, ook een veld in een onderliggende soort');
gelijk(hellogekko_schema_mist(array('@type' => 'Product', 'name' => 'x'), array('nodig' => array('name'), 'een_van' => array('offers', 'review', 'aggregateRating'))), array('offers of review of aggregateRating'), 'een van de drie is nodig');
gelijk(hellogekko_schema_mist(array('@type' => 'Product', 'name' => 'x', 'review' => array('@type' => 'Review', 'reviewBody' => 'top')), array('nodig' => array('name'), 'een_van' => array('offers', 'review'))), array(), 'een van de drie is er');
gelijk(hellogekko_schema_mist(null, array('nodig' => array('name'))), array('name'), 'geen blok mist alles');
gelijk(hellogekko_schema_heeft($faq, 'mainEntity.acceptedAnswer.text'), true, 'door een lijst heen kijken');

// Wat Google vraagt, uit het bestand
$g = hellogekko_schema_google('BlogPosting'); gelijk(array($g['toont'], $g['nodig']), array(true, array()), 'een blog telt als artikel');
$g = hellogekko_schema_google('Event'); gelijk($g['nodig'], array('name', 'startDate', 'location'), 'een evenement');
gelijk(hellogekko_schema_google('FAQPage')['toont'], false, 'veelgestelde vragen toont Google niet meer');
gelijk(hellogekko_schema_google('Recipe'), array('toont' => false, 'nodig' => array(), 'aanbevolen' => array(), 'let_op' => ''), 'een soort die niet in de lijst staat heeft geen eisen');

// De ruwe waarden van ACF
gelijk(hellogekko_schema_acf_schoon(array('type' => 'date_picker'), '20261203'), '2026-12-03', 'een datum');
gelijk(hellogekko_schema_acf_schoon(array('type' => 'date_time_picker'), '2026-12-03 10:00:00'), '2026-12-03T10:00:00+01:00', 'een datum met tijd, in de tijdzone van de site');
gelijk(hellogekko_schema_acf_schoon(array('type' => 'image'), 12), 'https://voorbeeld.nl/wp-content/uploads/beeld-12.jpg', 'een afbeelding is het adres');
gelijk(hellogekko_schema_acf_schoon(array('type' => 'image'), array('url' => 'https://voorbeeld.nl/a.png')), 'https://voorbeeld.nl/a.png', 'ook als ACF de afbeelding als lijst geeft');
gelijk(array(hellogekko_schema_acf_schoon(array('type' => 'true_false'), '1'), hellogekko_schema_acf_schoon(array('type' => 'true_false'), '0'), hellogekko_schema_acf_schoon(array('type' => 'true_false'), '')), array(true, false, false), 'een schakelaar');
gelijk(array(hellogekko_schema_acf_schoon(array('type' => 'number'), '12.50'), hellogekko_schema_acf_schoon(array('type' => 'number'), '0'), hellogekko_schema_acf_schoon(array('type' => 'number'), '')), array(12.5, 0, ''), 'een getal; nul is een waarde, leeg niet');
gelijk(hellogekko_schema_acf_schoon(array('type' => 'link'), array('title' => 'Meld je aan', 'url' => 'https://voorbeeld.nl/aanmelden')), 'https://voorbeeld.nl/aanmelden', 'een link is het adres');
gelijk(hellogekko_schema_acf_schoon(array('type' => 'relationship'), array(4, 9)), array('https://voorbeeld.nl/?p=4', 'https://voorbeeld.nl/?p=9'), 'gekoppelde pagina’s zijn hun adressen');
gelijk(hellogekko_schema_acf_schoon(array('type' => 'taxonomy'), array(3)), array('Term 3'), 'een indeling is de naam');
gelijk(hellogekko_schema_acf_schoon(array('type' => 'repeater'), array(array('a' => 1))), '', 'een herhaalveld heeft zelf geen waarde');
gelijk(hellogekko_schema_acf_schoon(array('type' => 'text'), 'Gewoon'), 'Gewoon', 'tekst blijft tekst');
$herhaal = array('type' => 'repeater', 'sub_fields' => array(array('key' => 'field_v', 'name' => 'vraag', 'type' => 'text'), array('key' => 'field_a', 'name' => 'antwoord', 'type' => 'wysiwyg'), array('key' => 'field_d', 'name' => 'datum', 'type' => 'date_picker'), array('key' => 'field_b', 'name' => 'beeld', 'type' => 'image')));
gelijk(hellogekko_schema_acf_rijen($herhaal, array(array('field_v' => 'Hoe?', 'field_a' => '<p>Zo.</p>', 'field_d' => '20260105', 'field_b' => 7), array('vraag' => 'Op naam?', 'antwoord' => 'Ook goed.'))),
    array(array('vraag' => 'Hoe?', 'antwoord' => '<p>Zo.</p>', 'datum' => '2026-01-05', 'beeld' => 'https://voorbeeld.nl/wp-content/uploads/beeld-7.jpg'), array('vraag' => 'Op naam?', 'antwoord' => 'Ook goed.', 'datum' => '', 'beeld' => '')),
    'de rijen van een herhaalveld: ACF geeft ze op sleutel, wij op naam, elk subveld naar zijn soort');
gelijk(hellogekko_schema_acf_rijen($herhaal, ''), array(), 'een leeg herhaalveld');

// Een veld van ACF (1.4.1): eerst op de pagina, en is het daar leeg dan in de instellingen van de site (een optiepagina van ACF)
$ACF = array(
    '41' => array('regio_plaats' => array('type' => 'text', 'value' => 'Nijmegen'), 'algemeen_telefoonnummer' => array('type' => 'text', 'value' => ''), 'is_regio' => array('type' => 'true_false', 'value' => '0'), 'kantoor_tijden' => array('type' => 'repeater', 'value' => false), 'alleen_hier' => array('type' => 'text', 'value' => '')),
    'option' => array('regio_plaats' => array('type' => 'text', 'value' => 'Elders'), 'algemeen_telefoonnummer' => array('type' => 'text', 'value' => '+31 24 123 45 67'), 'is_regio' => array('type' => 'true_false', 'value' => '1'), 'kantoor_tijden' => array('type' => 'repeater', 'sub_fields' => array(array('key' => 'field_dag', 'name' => 'dag', 'type' => 'text')), 'value' => array(array('field_dag' => 'Monday')))),
);
function get_field_object($naam, $van, $opmaak = true) { global $ACF; return isset($ACF[(string) $van][$naam]) ? $ACF[(string) $van][$naam] : false; }
$waarde = function ($naam, $van) { $v = hellogekko_schema_acf_veld($naam, $van); return $v ? $v['value'] : null; };
gelijk($waarde('regio_plaats', 41), 'Nijmegen', 'een veld dat op de pagina gevuld is komt van de pagina');
gelijk($waarde('algemeen_telefoonnummer', 41), '+31 24 123 45 67', 'leeg op de pagina: de waarde uit de instellingen van de site');
gelijk($waarde('is_regio', 41), '0', 'een schakelaar die op de pagina uit staat is een waarde, geen leeg veld');
$tijden = hellogekko_schema_acf_veld('kantoor_tijden', 41);
gelijk(hellogekko_schema_acf_rijen($tijden, $tijden['value']), array(array('dag' => 'Monday')), 'een herhaalveld uit de instellingen van de site, met zijn eigen subvelden');
gelijk($waarde('algemeen_telefoonnummer', null), '+31 24 123 45 67', 'een regel voor de hele site leest de instellingen van de site');
gelijk($waarde('alleen_hier', 41), '', 'nergens gevuld: het veld van de pagina, leeg');
gelijk(hellogekko_schema_acf_veld('bestaat_niet', 41), null, 'een veld dat nergens bestaat');
gelijk(hellogekko_schema_acf_veld('', 41), null, 'geen naam, geen veld');

// ── WooCommerce als bron (1.9): de waarden komen van het product zelf, zoals de winkel ze toont ──
function wc_get_price_to_display($p, $a) { return (float) $a['price'] * 1.21; } // een winkel die prijzen zonder btw invoert en met btw toont
function wc_format_decimal($n, $dp) { return number_format((float) $n, $dp, '.', ''); }
function wc_get_price_decimals() { return 2; }
function get_woocommerce_currency() { return 'EUR'; }
class NepDatum { public $d; function __construct($d) { $this->d = $d; } function date($f) { return $this->d; } }
class NepProduct {
    public $d;
    function __construct($d) { $this->d = $d + array('type' => 'simple', 'prijs' => '', 'gewoon' => '', 'actie' => '', 'tot' => '', 'voorraad' => 'instock', 'sku' => '', 'ean' => '', 'eig' => array(), 'reviews' => 0, 'cijfer' => '0', 'beeld' => 0, 'galerij' => array()); }
    function get_id() { return 82; }
    function is_type($t) { return $this->d['type'] === $t; }
    function get_price() { return $this->d['prijs']; }
    function get_regular_price() { return $this->d['gewoon']; }
    function get_sale_price() { return $this->d['actie']; }
    function is_on_sale() { return $this->d['actie'] !== ''; }
    function get_date_on_sale_to() { return $this->d['tot'] ? new NepDatum($this->d['tot']) : null; }
    function get_stock_status() { return $this->d['voorraad']; }
    function get_sku() { return $this->d['sku']; }
    function get_global_unique_id() { return $this->d['ean']; }
    function get_attribute($naam) { return isset($this->d['eig'][$naam]) ? $this->d['eig'][$naam] : ''; }
    function get_review_count() { return $this->d['reviews']; }
    function get_average_rating() { return $this->d['cijfer']; }
    function get_image_id() { return $this->d['beeld']; }
    function get_gallery_image_ids() { return $this->d['galerij']; }
}
class NepVariabel extends NepProduct { function get_variation_regular_price($welke) { return '20'; } function get_variation_sale_price($welke) { return '15'; } }
$w = function ($p, $veld) { return hellogekko_schema_woo_waarde($p, $veld); };
$boor = new NepProduct(array('prijs' => '10', 'gewoon' => '12.5', 'actie' => '10', 'tot' => '2027-01-31', 'sku' => 'PB-18V', 'ean' => '8712345678906', 'eig' => array('merk' => 'Proefmerk'), 'reviews' => 7, 'cijfer' => '4.57', 'beeld' => 5, 'galerij' => array(6, 5, 0, 7)));
gelijk(array($w($boor, 'prijs'), $w($boor, 'gewone_prijs'), $w($boor, 'actieprijs'), $w($boor, 'actie_tot'), $w($boor, 'valuta')), array('12.10', '15.13', '12.10', '2027-01-31', 'EUR'), 'de prijs zoals de winkel hem toont, met de gewone prijs, de actieprijs en tot wanneer');
gelijk(array($w($boor, 'sku'), $w($boor, 'ean'), $w($boor, 'merk'), $w($boor, 'beoordeling'), $w($boor, 'aantal_reviews')), array('PB-18V', '8712345678906', 'Proefmerk', '4.57', '7'), 'artikelnummer, EAN, merk en beoordeling');
gelijk($w($boor, 'afbeeldingen'), array('https://voorbeeld.nl/wp-content/uploads/beeld-5.jpg', 'https://voorbeeld.nl/wp-content/uploads/beeld-6.jpg', 'https://voorbeeld.nl/wp-content/uploads/beeld-7.jpg'), 'de uitgelichte afbeelding en de galerij, elk één keer');
gelijk(array($w($boor, 'voorraad'), $w(new NepProduct(array('voorraad' => 'outofstock')), 'voorraad'), $w(new NepProduct(array('voorraad' => 'onbackorder')), 'voorraad')), array('https://schema.org/InStock', 'https://schema.org/OutOfStock', 'https://schema.org/BackOrder'), 'de voorraad in de woorden van schema.org');
$kaal = new NepProduct(array('prijs' => '25', 'gewoon' => '25', 'eig' => array('brand' => 'Bosch')));
gelijk(array($w($kaal, 'actieprijs'), $w($kaal, 'actie_tot'), $w($kaal, 'beoordeling'), $w($kaal, 'aantal_reviews'), $w($kaal, 'sku'), $w($kaal, 'afbeeldingen'), $w($kaal, 'merk'), $w($kaal, 'bestaatniet')), array('', '', '', '', '', array(), 'Bosch', ''), 'wat er niet is blijft leeg: geen actie, geen beoordeling zonder reviews, geen onbekend veld');
gelijk($w(new NepProduct(array()), 'prijs'), '', 'een product zonder prijs geeft geen prijs');
$var = new NepVariabel(array('type' => 'variable', 'prijs' => '15', 'actie' => '15'));
gelijk(array($w($var, 'prijs'), $w($var, 'gewone_prijs'), $w($var, 'actieprijs')), array('18.15', '24.20', '18.15'), 'een product met varianten: de laagste prijs');
gelijk(array(count(hellogekko_schema_woo_lijst()), hellogekko_schema_woo_bronnen()), array(12, array()), 'twaalf velden; zonder WooCommerce is er niets te kiezen');
$product = hellogekko_schema_bouw('Product', array(array('veld' => 'name', 'bron' => 'vast', 'waarde' => 'Proefboor'), array('veld' => 'sku', 'bron' => 'woo', 'waarde' => 'sku'),
    array('veld' => 'aggregateRating', 'bron' => 'sub', 'soort' => 'AggregateRating', 'velden' => array(array('veld' => 'ratingValue', 'bron' => 'woo', 'waarde' => 'beoordeling', 'getal' => true), array('veld' => 'reviewCount', 'bron' => 'woo', 'waarde' => 'aantal_reviews', 'getal' => true))),
    array('veld' => 'offers', 'bron' => 'sub', 'soort' => 'Offer', 'velden' => array(array('veld' => 'price', 'bron' => 'woo', 'waarde' => 'prijs', 'getal' => true), array('veld' => 'priceCurrency', 'bron' => 'woo', 'waarde' => 'valuta'), array('veld' => 'availability', 'bron' => 'woo', 'waarde' => 'voorraad')))),
    function ($bron, $waarde, $rij) use ($kaal) { return $bron === 'woo' ? hellogekko_schema_woo_waarde($kaal, $waarde) : $waarde; });
gelijk($product, array('@type' => 'Product', 'name' => 'Proefboor', 'offers' => array('@type' => 'Offer', 'price' => 30.25, 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock')), 'in een regel: de aanbieding komt uit WooCommerce, en een beoordeling zonder reviews valt weg');

echo "klaar: $n controles\n";
