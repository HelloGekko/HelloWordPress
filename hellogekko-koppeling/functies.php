<?php
/**
 * HelloGekko Koppeling — het register van functies (sinds 1.8, 19 november 2026).
 *
 * Eén lijst van wat deze plugin kan. Uit die lijst vult de plugin de lijst van WordPress zelf (abilities, in WordPress sinds 6.9). HelloAI,
 * en elke AI die via MCP op de site aansluit, kan de site dan vragen: wat kun je? Zo hoeft er voor een nieuwe mogelijkheid niets meer in
 * HelloAI aangesloten te worden.
 *
 * Een nieuwe mogelijkheid is één regel in hellogekko_functies(). Een andere plugin of het thema zet er een bij met het filter
 * 'hellogekko_functies'.
 *
 * Een functie:
 *   naam    hellogekko/…  (kleine letters, cijfers en streepjes)
 *   label   hoe het heet voor een mens
 *   uitleg  voor de AI: wat het doet en wanneer je het gebruikt
 *   invoer  JSON-schema van wat erin gaat
 *   leest   true: verandert niets op de site
 *   route   array(methode, adres): een bestaande ingang van deze plugin. De functie gebruikt dan dezelfde controle en dezelfde code.
 *   doe     (in plaats van route) een eigen functie die de invoer krijgt, met
 *   mag     wie het mag: een functie die de invoer krijgt en true of false geeft
 *
 * Wat schrijft staat wel in het register maar nog niet in de lijst van WordPress. Schrijven loopt via HelloAI, met een kaart en een ja van
 * een mens; een AI die rechtstreeks op de site aansluit mag alleen lezen. Schrijvende functies komen in de lijst zodra de site een bewijs
 * van akkoord kan controleren (stap 2 van het ontwerp 'De plugin als MCP').
 */
if (!defined('ABSPATH')) { exit; }

function hellogekko_functies() {
    $pagina = array(
        'id' => array('type' => 'integer', 'description' => 'Het id van de pagina of het bericht.'),
        'adres' => array('type' => 'string', 'description' => 'Het volledige adres van de pagina; in plaats van het id.'),
    );
    $obj = function ($velden = array(), $verplicht = array()) { $s = array('type' => 'object', 'properties' => $velden ? $velden : new stdClass(), 'additionalProperties' => false); if ($verplicht) { $s['required'] = $verplicht; } else { $s['default'] = array(); } return $s; }; // zonder verplichte invoer mag de aanroep leeg zijn: WordPress vult dan de standaard in
    $lijst = array(
        // ── lezen ──
        array('naam' => 'hellogekko/stand', 'label' => 'De stand van de koppeling', 'leest' => true, 'route' => array('GET', '/hellogekko/v1/status'), 'invoer' => $obj(),
            'uitleg' => 'Geeft de versie van de plugin, of Yoast en Elementor actief zijn, en wat deze site kan. Gebruik dit eerst als je niet weet wat er op de site staat.'),
        array('naam' => 'hellogekko/lees-tekst', 'label' => 'De tekst van een pagina lezen', 'leest' => true, 'route' => array('GET', '/hellogekko/v1/blokken'),
            'invoer' => $obj($pagina + array('optie' => array('type' => 'boolean', 'description' => 'true: de tekstvelden van de optiepagina\'s van ACF in plaats van een pagina.'))),
            'uitleg' => 'Geeft de tekst van een pagina of bericht als losse blokken, uit WordPress zelf, Elementor en de tekstvelden van ACF, elk met waar het staat. Gebruik dit voor je iets over de tekst van een pagina zegt of een wijziging voorstelt.'),
        array('naam' => 'hellogekko/lees-velden', 'label' => 'De velden van een pagina lezen', 'leest' => true, 'route' => array('GET', '/hellogekko/v1/paginavelden'), 'invoer' => $obj($pagina),
            'uitleg' => 'Geeft de velden van ACF die bij deze pagina horen, met hun soort, hun waarde en of ze leeg zijn. Gebruik dit om te zien welke gegevens op een pagina ontbreken.'),
        array('naam' => 'hellogekko/lees-regels', 'label' => 'De regels voor structured data lezen', 'leest' => true, 'route' => array('GET', '/hellogekko/v1/regels'), 'invoer' => $obj(),
            'uitleg' => 'Geeft de regels voor structured data, de soorten inhoud en indelingen van de site met hun velden, en welke soorten Google toont.'),
        array('naam' => 'hellogekko/stand-regels', 'label' => 'Wat er per regel ontbreekt', 'leest' => true, 'route' => array('GET', '/hellogekko/v1/regels/stand'), 'invoer' => $obj(),
            'uitleg' => 'Geeft per regel voor structured data hoeveel pagina\'s compleet zijn en welke pagina\'s nog welk gegeven missen.'),
        array('naam' => 'hellogekko/proef-regel', 'label' => 'Een regel voor structured data proeven', 'leest' => true, 'route' => array('POST', '/hellogekko/v1/regels/proef'),
            'invoer' => $obj(array('regel' => array('type' => 'object', 'description' => 'De regel zoals lees-regels hem geeft.'), 'pagina' => array('type' => 'integer', 'description' => 'Het id van een pagina om de regel op te proeven.')), array('regel')),
            'uitleg' => 'Laat zien wat een regel voor structured data op een echte pagina oplevert en wat er leeg blijft, zonder iets te bewaren.'),
        array('naam' => 'hellogekko/lees-redirects', 'label' => 'Redirects en pagina\'s die niet bestaan', 'leest' => true, 'route' => array('GET', '/hellogekko/v1/redirects'), 'invoer' => $obj(),
            'uitleg' => 'Geeft de adressen die bezoekers opvroegen en die niet bestaan (hoe vaak en wanneer), de redirects die via HelloGekko zijn gezet, en waar deze site zijn redirects bewaart.'),
        array('naam' => 'hellogekko/lees-updates', 'label' => 'Updates die klaarstaan', 'leest' => true, 'route' => array('GET', '/hellogekko/v1/updates'), 'invoer' => $obj(),
            'uitleg' => 'Geeft de plugins waar een update voor klaarstaat (de versie die er staat, de nieuwe versie, sinds wanneer en of WordPress hem vanzelf bijwerkt), en de versie van WordPress, PHP en het thema. Alleen lezen: bijwerken gebeurt hier niet.'),
        // ── schrijven: in het register, nog niet in de lijst van WordPress ──
        array('naam' => 'hellogekko/zet-redirect', 'label' => 'Een redirect zetten of weghalen', 'leest' => false, 'route' => array('POST', '/hellogekko/v1/redirects'),
            'invoer' => $obj(array('van' => array('type' => 'string', 'description' => 'Het oude adres, als pad op deze site.'), 'naar' => array('type' => 'string', 'description' => 'Het nieuwe adres: een pagina van deze site.'), 'weg' => array('type' => 'boolean', 'description' => 'true: de redirect van dit adres weghalen.'), 'door' => array('type' => 'string')), array('van')),
            'uitleg' => 'Stuurt een adres dat niet bestaat door naar een pagina van dezelfde site, of haalt zo\'n redirect weer weg. Nooit de voorpagina en nooit een adres waar een pagina staat.'),
        array('naam' => 'hellogekko/wijzig-tekst', 'label' => 'Tekst op een pagina wijzigen', 'leest' => false, 'route' => array('POST', '/hellogekko/v1/wijzig'),
            'invoer' => $obj($pagina + array('optie' => array('type' => 'boolean'), 'wijzigingen' => array('type' => 'array', 'items' => array('type' => 'object'), 'description' => 'Per wijziging de tekst die er staat (oud) en de tekst die er komt (nieuw).'), 'terug' => array('type' => 'object', 'description' => 'Wat een eerdere wijziging teruggaf, om hem terug te zetten.'))),
            'uitleg' => 'Vervangt tekst op zijn plek in WordPress, Elementor of ACF. De opmaak blijft staan. Klopt één wijziging niet, dan verandert er niets. Geeft terug wat er stond.'),
        array('naam' => 'hellogekko/vul-velden', 'label' => 'Lege velden van een pagina vullen', 'leest' => false, 'route' => array('POST', '/hellogekko/v1/paginavelden'),
            'invoer' => $obj($pagina + array('waarden' => array('type' => 'object', 'description' => 'Per veldnaam de waarde.'), 'overschrijf' => array('type' => 'boolean'), 'terug' => array('type' => 'object'))),
            'uitleg' => 'Vult velden van ACF die bij de pagina horen. Een veld dat er niet bij hoort of al gevuld is weigert de hele aanroep. Geeft terug wat er stond.'),
        array('naam' => 'hellogekko/vervang-link', 'label' => 'Een adres in een pagina vervangen', 'leest' => false, 'route' => array('POST', '/hellogekko/v1/tekst'),
            'invoer' => $obj(array('id' => $pagina['id'], 'oud' => array('type' => 'string'), 'nieuw' => array('type' => 'string'), 'alle' => array('type' => 'boolean')), array('id', 'oud', 'nieuw')),
            'uitleg' => 'Vervangt een adres (een kapotte link) in de inhoud van één pagina door een ander adres.'),
        array('naam' => 'hellogekko/ververs', 'label' => 'De cache van Elementor verversen', 'leest' => false, 'route' => array('POST', '/hellogekko/v1/ververs'), 'invoer' => $obj(array('id' => $pagina['id'])),
            'uitleg' => 'Gooit de opgemaakte versie van één pagina weg, of van alle pagina\'s zonder id, zodat een wijziging meteen te zien is.'),
        array('naam' => 'hellogekko/zet-regel', 'label' => 'Een regel voor structured data zetten of weghalen', 'leest' => false, 'route' => array('POST', '/hellogekko/v1/regels/een'),
            'invoer' => $obj(array('regel' => array('type' => 'object'), 'weg' => array('type' => 'string', 'description' => 'Het id van een regel om weg te halen.'))),
            'uitleg' => 'Bewaart één regel voor structured data, of haalt er één weg. De andere regels blijven staan.'),
        array('naam' => 'hellogekko/maak-veld', 'label' => 'Een veld in ACF aanmaken', 'leest' => false, 'route' => array('POST', '/hellogekko/v1/velden'),
            'invoer' => $obj(array('label' => array('type' => 'string'), 'type' => array('type' => 'string'), 'waar' => array('type' => 'object'), 'pagina' => array('type' => 'integer')), array('label', 'type', 'waar')),
            'uitleg' => 'Maakt een veld aan in ACF voor een soort inhoud, een indeling of één pagina, zodat een regel voor structured data er een waarde uit kan halen.'),
    );
    $lijst = apply_filters('hellogekko_functies', $lijst);
    $uit = array();
    foreach (is_array($lijst) ? $lijst : array() as $f) { // wat niet compleet is doet niet mee: een halve functie in de lijst helpt niemand
        if (!is_array($f) || empty($f['naam']) || !preg_match('/^[a-z0-9-]+\/[a-z0-9-]+$/', (string) $f['naam']) || empty($f['label']) || empty($f['uitleg'])) { continue; }
        if (empty($f['route']) && (empty($f['doe']) || !is_callable($f['doe']) || empty($f['mag']) || !is_callable($f['mag']))) { continue; }
        $f['leest'] = !empty($f['leest']);
        if (empty($f['invoer']) || !is_array($f['invoer'])) { $f['invoer'] = $obj(); }
        $uit[$f['naam']] = $f;
    }
    return array_values($uit);
}

/** Een functie uitvoeren zoals een ingang van de plugin dat doet: dezelfde controle (wie mag dit) en dezelfde code. */
function hellogekko_functie_verzoek($f, $invoer) {
    $verzoek = new WP_REST_Request($f['route'][0], $f['route'][1]);
    foreach (is_array($invoer) ? $invoer : array() as $sleutel => $waarde) { $verzoek->set_param($sleutel, $waarde); }
    return $verzoek;
}
function hellogekko_functie_mag($f, $invoer) {
    if (empty($f['route'])) { return (bool) call_user_func($f['mag'], $invoer); }
    return true; // de ingang controleert zelf wie het mag, bij het uitvoeren; hier alleen: is er iemand aangemeld die iets mag bewerken
}
function hellogekko_functie_doe($f, $invoer) {
    if (empty($f['route'])) { return call_user_func($f['doe'], $invoer); }
    $antwoord = rest_do_request(hellogekko_functie_verzoek($f, $invoer));
    if ($antwoord->is_error()) { return $antwoord->as_error(); }
    return $antwoord->get_data();
}

/** Wat HelloAI over het register te zien krijgt (in de stand van de koppeling): de naam, het label en of de functie leest. */
function hellogekko_functies_kort() {
    return array_map(function ($f) { return array('naam' => $f['naam'], 'label' => $f['label'], 'leest' => $f['leest']); }, hellogekko_functies());
}

// De lijst van WordPress (abilities, sinds 6.9): alleen wat leest. Op een oudere WordPress bestaan deze acties niet en gebeurt er niets.
add_action('wp_abilities_api_categories_init', function () {
    if (function_exists('wp_register_ability_category')) { wp_register_ability_category('hellogekko', array('label' => 'HelloGekko', 'description' => 'De site lezen en bewerken met HelloAI van HelloGekko.')); }
});
add_action('wp_abilities_api_init', function () {
    if (!function_exists('wp_register_ability')) { return; }
    foreach (hellogekko_functies() as $f) {
        if (!$f['leest']) { continue; }
        wp_register_ability($f['naam'], array(
            'label' => $f['label'], 'description' => $f['uitleg'], 'category' => 'hellogekko', 'input_schema' => $f['invoer'],
            'execute_callback' => function ($invoer = array()) use ($f) { return hellogekko_functie_doe($f, $invoer); },
            'permission_callback' => function ($invoer = array()) use ($f) { return current_user_can('edit_posts') && hellogekko_functie_mag($f, $invoer); },
            'meta' => array('annotations' => array('readonly' => true, 'destructive' => false, 'idempotent' => true), 'public' => true, 'show_in_rest' => true, 'mcp' => array('public' => true)),
        ));
    }
});
