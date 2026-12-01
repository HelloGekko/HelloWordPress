<?php
/**
 * De site bewerken na een ja (sinds versie 1.6 van HelloGekko Koppeling): tekst op een bestaande pagina lezen en aanpassen op zijn plek.
 *
 * Tekst staat op drie plekken: in de widgets van Elementor, in WordPress zelf (de titel, en de inhoud van een pagina die niet met
 * Elementor is gebouwd) en in de tekstvelden van ACF, ook in een groep of een herhaalveld. Dit bestand maakt van al die plekken één
 * lijst met tekstblokken. Een wijziging is een stuk tekst dat precies één keer in die lijst staat, en wat ervoor in de plaats komt.
 * Klopt één wijziging niet, dan verandert er niets. Wat er stond gaat terug in het antwoord, zodat HelloAI het kan terugzetten.
 * HelloAI doet dit alleen na een ja van iemand van HelloGekko. De opbouw, de afbeeldingen en de adressen blijven zoals ze zijn.
 *
 *   GET  hellogekko/v1/blokken?id=12        de tekstblokken van een pagina (of ?adres=https://…, of ?optie=1: de optiepagina's van ACF)
 *   POST hellogekko/v1/wijzig               { id | optie, wijzigingen: [ { oud, nieuw } ] } of { id | optie, terug: <vorige> }
 *
 * Sinds 1.7 ook: de velden van ACF van een pagina vullen. Alleen velden die ACF zelf bij die pagina toont, en alleen als ze leeg zijn.
 *   GET  hellogekko/v1/paginavelden?id=12   de velden die te vullen zijn, met wat er nu in staat
 *   POST hellogekko/v1/paginavelden         { id, waarden: { naam: waarde }, overschrijf? } of { id, terug: <vorige> }
 */

if (!defined('ABSPATH')) { exit; }

/** De instellingen van een widget van Elementor waar tekst in staat die een bezoeker leest. */
function hellogekko_bewerken_tekstvelden() {
    return array('title', 'html', 'editor', 'blockquote_content', 'text', 'title_text', 'description_text', 'tab_title', 'tab_content', 'button_text');
}

/** De tekstblokken in de instellingen van één element; een lijst in de instellingen (de regels van een lijst, de vakken van een accordeon) gaat mee. */
function hellogekko_bewerken_instellingen(&$instellingen, $soort, &$blokken) {
    foreach ($instellingen as $sleutel => &$waarde) {
        if (is_string($waarde) && trim($waarde) !== '' && in_array($sleutel, hellogekko_bewerken_tekstvelden(), true)) {
            $blokken[] = array('bron' => 'elementor', 'soort' => $soort, 'html' => true, 'tekst' => &$waarde);
        } elseif (is_array($waarde) && isset($waarde[0]) && is_array($waarde[0])) {
            foreach ($waarde as &$rij) { if (is_array($rij)) { hellogekko_bewerken_instellingen($rij, $soort, $blokken); } }
            unset($rij);
        }
    }
    unset($waarde);
}

/** De tekstblokken van Elementor, in de volgorde van de pagina. */
function hellogekko_bewerken_elementor(&$elementen, &$blokken) {
    foreach ($elementen as &$element) {
        if (!is_array($element)) { continue; }
        if (isset($element['settings']) && is_array($element['settings'])) {
            hellogekko_bewerken_instellingen($element['settings'], isset($element['widgetType']) ? (string) $element['widgetType'] : 'opbouw', $blokken);
        }
        if (!empty($element['elements']) && is_array($element['elements'])) { hellogekko_bewerken_elementor($element['elements'], $blokken); }
    }
    unset($element);
}

/** De tekstblokken van één veld van ACF: tekst, lange tekst en opgemaakte tekst; een groep en een herhaalveld gaan we in. $waarde is de ruwe waarde. */
function hellogekko_bewerken_acf($veld, &$waarde, $label, &$blokken) {
    $type = isset($veld['type']) ? $veld['type'] : '';
    if (in_array($type, array('text', 'textarea', 'wysiwyg'), true)) {
        if (is_string($waarde) && trim($waarde) !== '') { $blokken[] = array('bron' => 'acf', 'soort' => $label, 'html' => $type !== 'text', 'tekst' => &$waarde); }
        return;
    }
    $subs = isset($veld['sub_fields']) && is_array($veld['sub_fields']) ? $veld['sub_fields'] : array();
    if (!is_array($waarde) || !$subs) { return; }
    if ($type === 'group') {
        foreach ($subs as $sub) { if (isset($waarde[$sub['key']])) { hellogekko_bewerken_acf($sub, $waarde[$sub['key']], $label . ' · ' . $sub['label'], $blokken); } }
    } elseif ($type === 'repeater') {
        $nr = 0;
        foreach ($waarde as &$rij) {
            $nr++;
            if (!is_array($rij)) { continue; }
            foreach ($subs as $sub) { if (isset($rij[$sub['key']])) { hellogekko_bewerken_acf($sub, $rij[$sub['key']], $label . ' · rij ' . $nr . ' · ' . $sub['label'], $blokken); } }
        }
        unset($rij);
    }
}

/**
 * Alles van één pagina (of van de optiepagina's, met $id = 'option') waar tekst in staat, met de blokken als verwijzing naar de plek zelf:
 * wie een blok verandert, verandert wat straks bewaard wordt. { post, titel, inhoud, document, elementen, acf, blokken } of een fout.
 */
function hellogekko_bewerken_lees($id) {
    $s = array('post' => null, 'titel' => '', 'inhoud' => '', 'document' => null, 'elementen' => null, 'acf' => array(), 'blokken' => array());
    if ($id !== 'option') {
        $s['post'] = get_post((int) $id);
        if (!$s['post']) { return new WP_Error('hellogekko_niet_gevonden', 'Deze pagina bestaat niet.', array('status' => 404)); }
        $s['titel'] = (string) $s['post']->post_title;
        $s['inhoud'] = (string) $s['post']->post_content;
        $elementor = class_exists('\\Elementor\\Plugin') && get_post_meta($s['post']->ID, '_elementor_edit_mode', true) === 'builder';
        $s['document'] = $elementor ? \Elementor\Plugin::$instance->documents->get($s['post']->ID) : null;
    }
    if ($s['post'] && trim($s['titel']) !== '') { $s['blokken'][] = array('bron' => 'wordpress', 'soort' => 'titel', 'html' => false, 'tekst' => &$s['titel']); }
    if ($s['document']) {
        $s['elementen'] = $s['document']->get_elements_data();
        if (is_array($s['elementen'])) { hellogekko_bewerken_elementor($s['elementen'], $s['blokken']); }
    } elseif ($s['post'] && trim($s['inhoud']) !== '') {
        $s['blokken'][] = array('bron' => 'wordpress', 'soort' => 'inhoud', 'html' => true, 'tekst' => &$s['inhoud']); // een pagina van Elementor heeft hier alleen een kopie; die laten we met rust
    }
    if (function_exists('get_field_objects')) {
        $velden = get_field_objects($id === 'option' ? 'option' : (int) $id, false);
        $s['acf'] = is_array($velden) ? $velden : array();
        foreach ($s['acf'] as $naam => &$veld) { hellogekko_bewerken_acf($veld, $veld['value'], isset($veld['label']) && $veld['label'] !== '' ? $veld['label'] : $naam, $s['blokken']); }
        unset($veld);
    }
    return $s;
}

/** Wat er nu staat, per plek, om te vergelijken en om terug te zetten. De opbouw van Elementor als tekst (JSON). */
function hellogekko_bewerken_stand($s) {
    $acf = array();
    foreach ($s['acf'] as $veld) { if (isset($veld['key'])) { $acf[$veld['key']] = unserialize(serialize($veld['value'])); } } // een losse kopie: de blokken wijzen naar de waarde zelf, ook diep in een groep of een herhaalveld
    return array('titel' => $s['titel'], 'inhoud' => $s['inhoud'], 'elementor' => is_array($s['elementen']) ? wp_json_encode($s['elementen']) : null, 'acf' => $acf);
}

/** Bewaren wat anders is dan $was; geeft terug wat er stond, alleen van de plekken die veranderden. */
function hellogekko_bewerken_bewaar($id, $s, $was) {
    $nu = hellogekko_bewerken_stand($s);
    $vorige = array(); $plekken = array();
    if ($s['post']) {
        $post = array();
        if ($nu['titel'] !== $was['titel']) { $post['post_title'] = $nu['titel']; $vorige['titel'] = $was['titel']; }
        if ($nu['inhoud'] !== $was['inhoud']) { $post['post_content'] = $nu['inhoud']; $vorige['inhoud'] = $was['inhoud']; }
        if ($post) { $post['ID'] = $s['post']->ID; wp_update_post(wp_slash($post)); $plekken[] = 'wordpress'; }
    }
    if ($s['document'] && $nu['elementor'] !== $was['elementor']) {
        $s['document']->save(array('elements' => $s['elementen'])); // via Elementor zelf: de revisie, de cache en de stijl kloppen dan
        $vorige['elementor'] = $was['elementor']; $plekken[] = 'elementor';
    }
    foreach ($nu['acf'] as $sleutel => $waarde) {
        if (!array_key_exists($sleutel, $was['acf']) || $waarde === $was['acf'][$sleutel]) { continue; }
        update_field($sleutel, $waarde, $id === 'option' ? 'option' : (int) $id);
        $vorige['acf'][$sleutel] = $was['acf'][$sleutel];
        if (!in_array('acf', $plekken, true)) { $plekken[] = 'acf'; }
    }
    return array('vorige' => $vorige, 'plekken' => $plekken);
}

/** De wijzigingen doorvoeren, alles of niets. { gewijzigd, plekken, vorige } of een fout die zegt welke wijziging niet klopt. */
function hellogekko_bewerken_wijzig($id, $wijzigingen) {
    $s = hellogekko_bewerken_lees($id);
    if (is_wp_error($s)) { return $s; }
    $was = hellogekko_bewerken_stand($s);
    $n = 0;
    foreach (is_array($wijzigingen) ? $wijzigingen : array() as $w) {
        $oud = isset($w['oud']) ? (string) $w['oud'] : ''; $nieuw = isset($w['nieuw']) ? (string) $w['nieuw'] : '';
        if ($oud === '' || $oud === $nieuw) { return new WP_Error('hellogekko_geen_tekst', 'Geef per wijziging de tekst die er staat en een andere tekst die ervoor in de plaats komt.', array('status' => 400)); }
        $aantal = 0; $plek = -1;
        foreach ($s['blokken'] as $i => $blok) { $keer = substr_count($blok['tekst'], $oud); if ($keer) { $aantal += $keer; $plek = $i; } }
        $kort = function_exists('mb_substr') ? mb_substr($oud, 0, 60) : substr($oud, 0, 60);
        if ($aantal === 0) { return new WP_Error('hellogekko_niet_gevonden', sprintf('"%s" staat niet letterlijk op de pagina; er is niets veranderd.', $kort), array('status' => 409)); }
        if ($aantal > 1) { return new WP_Error('hellogekko_vaker', sprintf('"%s" staat %d keer op de pagina; er is niets veranderd.', $kort, $aantal), array('status' => 409)); }
        $schoon = $s['blokken'][$plek]['html'] ? wp_kses_post($nieuw) : sanitize_text_field($nieuw); // geen script of opmaak waar die niet hoort
        $s['blokken'][$plek]['tekst'] = str_replace($oud, $schoon, $s['blokken'][$plek]['tekst']);
        $n++;
    }
    if (!$n) { return new WP_Error('hellogekko_geen_tekst', 'Er is geen wijziging meegegeven.', array('status' => 400)); }
    $uit = hellogekko_bewerken_bewaar($id, $s, $was);
    return array('gewijzigd' => $n, 'plekken' => $uit['plekken'], 'vorige' => $uit['vorige']);
}

/** Terugzetten wat er stond: precies de plekken die bij het wijzigen veranderden. */
function hellogekko_bewerken_terug($id, $vorige) {
    $s = hellogekko_bewerken_lees($id);
    if (is_wp_error($s)) { return $s; }
    $plekken = array();
    if ($s['post']) {
        $post = array();
        if (isset($vorige['titel']) && is_string($vorige['titel'])) { $post['post_title'] = $vorige['titel']; }
        if (isset($vorige['inhoud']) && is_string($vorige['inhoud'])) { $post['post_content'] = $vorige['inhoud']; }
        if ($post) { $post['ID'] = $s['post']->ID; wp_update_post(wp_slash($post)); $plekken[] = 'wordpress'; }
    }
    if ($s['document'] && !empty($vorige['elementor']) && is_string($vorige['elementor'])) {
        $elementen = json_decode($vorige['elementor'], true);
        if (is_array($elementen)) { $s['document']->save(array('elements' => $elementen)); $plekken[] = 'elementor'; }
    }
    if (!empty($vorige['acf']) && is_array($vorige['acf']) && function_exists('update_field')) {
        $eigen = array(); foreach ($s['acf'] as $veld) { if (isset($veld['key'])) { $eigen[] = $veld['key']; } }
        foreach ($vorige['acf'] as $sleutel => $waarde) { if (in_array($sleutel, $eigen, true)) { update_field($sleutel, $waarde, $id === 'option' ? 'option' : (int) $id); $plekken['acf'] = 'acf'; } } // alleen een veld dat bij deze pagina hoort
    }
    if (!$plekken) { return new WP_Error('hellogekko_geen_tekst', 'Er is niets om terug te zetten.', array('status' => 400)); }
    return array('teruggezet' => array_values($plekken));
}

/** Welke pagina het verzoek bedoelt: 'option' voor de optiepagina's, anders het nummer; op adres vindt WordPress elke soort inhoud, en de voorpagina. */
function hellogekko_bewerken_id($verzoek) {
    if ($verzoek->get_param('optie')) { return 'option'; }
    $id = absint($verzoek->get_param('id'));
    if ($id) { return $id; }
    $adres = esc_url_raw((string) $verzoek->get_param('adres'));
    if ($adres === '') { return 0; }
    $id = url_to_postid($adres);
    if (!$id && untrailingslashit($adres) === untrailingslashit(home_url('/')) && get_option('show_on_front') === 'page') { $id = (int) get_option('page_on_front'); }
    return (int) $id;
}

// ───────────────────────── Velden van ACF vullen (sinds 1.7) ─────────────────────────

/** De soorten veld die HelloAI mag vullen: wat er als tekst, getal, datum of adres in past. */
function hellogekko_bewerken_vulbaar() {
    return array('text', 'textarea', 'wysiwyg', 'number', 'url', 'email', 'date_picker', 'date_time_picker', 'time_picker');
}

/**
 * De velden van ACF die bij deze pagina horen en die te vullen zijn, met wat er nu in staat. Alleen wat ACF zelf bij deze pagina toont:
 * zo vult HelloAI nooit een veld dat de site niet heeft. De velden in een groep staan er los in, als groep_veld; van een herhaalveld
 * de subvelden die te vullen zijn. [ naam => { naam, label, type, groep, uitleg, waarde, leeg, subvelden?, rijen?, def, ouders } ]; def is het veld
 * zoals ACF het kent, met de naam waaronder de waarde bewaard wordt: zo komt een veld in een groep op de goede plek terecht.
 */
function hellogekko_bewerken_velden($id) {
    $uit = array();
    if (!function_exists('acf_get_field_groups') || !function_exists('acf_get_fields') || !function_exists('acf_get_value') || !function_exists('acf_update_value')) { return $uit; }
    $vulbaar = hellogekko_bewerken_vulbaar();
    $voeg = function ($f, $voor, $kop, $groep, $ouders = array()) use (&$voeg, &$uit, $vulbaar, $id) {
        if (empty($f['name'])) { return; }
        $naam = $voor . $f['name']; $label = ($kop === '' ? '' : $kop . ' · ') . $f['label'];
        $subs = isset($f['sub_fields']) && is_array($f['sub_fields']) ? $f['sub_fields'] : array();
        if ($f['type'] === 'group') { foreach ($subs as $sub) { $voeg($sub, $naam . '_', $label, $groep, array_merge($ouders, array(array($naam, $f['key'])))); } return; }
        if (isset($uit[$naam])) { return; }
        $def = $f; $def['name'] = $naam;
        $een = array('def' => $def, 'ouders' => $ouders, 'naam' => $naam, 'label' => $label, 'type' => $f['type'], 'groep' => $groep, 'uitleg' => isset($f['instructions']) ? wp_strip_all_tags((string) $f['instructions']) : '');
        $ruw = acf_get_value((int) $id, $def);
        if ($f['type'] === 'repeater') {
            $een['subvelden'] = array();
            foreach ($subs as $sub) { if (!empty($sub['name']) && in_array($sub['type'], $vulbaar, true)) { $een['subvelden'][] = array('naam' => $sub['name'], 'label' => $sub['label'], 'type' => $sub['type']); } }
            if (!$een['subvelden']) { return; }
            $een['rijen'] = is_array($ruw) ? count($ruw) : 0; $een['waarde'] = ''; $een['leeg'] = $een['rijen'] === 0;
        } elseif (in_array($f['type'], $vulbaar, true)) {
            $een['waarde'] = is_scalar($ruw) ? (string) $ruw : ''; $een['leeg'] = trim($een['waarde']) === '';
        } else { return; }
        $uit[$naam] = $een;
    };
    foreach (acf_get_field_groups(array('post_id' => (int) $id)) as $groep) { foreach ((array) acf_get_fields($groep) as $f) { $voeg($f, '', '', $groep['title']); } }
    return $uit;
}

/** Eén waarde naar wat ACF bewaart, of een fout in gewone woorden. Een datum komt binnen als 2026-12-03, een tijdstip als 2026-12-03 10:00. */
function hellogekko_bewerken_waarde($type, $w, $label) {
    $w = is_scalar($w) ? trim((string) $w) : '';
    if ($w === '') { return new WP_Error('hellogekko_veld', sprintf('Het veld %s krijgt geen waarde.', $label), array('status' => 400)); }
    $mis = function ($wat) use ($label, $w) { return new WP_Error('hellogekko_veld', sprintf('Het veld %s verwacht %s; "%s" is dat niet.', $label, $wat, $w), array('status' => 400)); };
    switch ($type) {
        case 'number': $g = str_replace(',', '.', $w); return is_numeric($g) ? $g : $mis('een getal');
        case 'url': return preg_match('#^https?://\S+$#', $w) ? esc_url_raw($w) : $mis('een volledig adres met https://');
        case 'email': return is_email($w) ? sanitize_email($w) : $mis('een e-mailadres');
        case 'date_picker': return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $w, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]$m[2]$m[3]" : $mis('een datum als 2026-12-03');
        case 'date_time_picker': return preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/', $w, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5], isset($m[6]) ? $m[6] : '00') : $mis('een datum en tijd als 2026-12-03 10:00');
        case 'time_picker': return preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $w, $m) ? sprintf('%s:%s:%s', $m[1], $m[2], isset($m[3]) ? $m[3] : '00') : $mis('een tijd als 09:00');
        case 'textarea': return sanitize_textarea_field($w);
        case 'wysiwyg': return wp_kses_post($w);
    }
    return sanitize_text_field($w);
}

/**
 * Velden vullen, alles of niets. $waarden: { naam: waarde } of, bij een herhaalveld, { naam: [ { subveld: waarde } ] }. Een veld dat niet
 * bij de pagina hoort wordt geweigerd; een veld waar al iets in staat ook, tenzij $overschrijf. { gevuld, vorige } of een fout.
 */
function hellogekko_bewerken_vul($id, $waarden, $overschrijf = false) {
    if (!get_post((int) $id)) { return new WP_Error('hellogekko_niet_gevonden', 'Deze pagina bestaat niet.', array('status' => 404)); }
    $velden = hellogekko_bewerken_velden($id);
    $klaar = array();
    foreach (is_array($waarden) ? $waarden : array() as $naam => $w) {
        if (!isset($velden[$naam])) { return new WP_Error('hellogekko_veld', sprintf('Het veld %s hoort niet bij deze pagina; er is niets veranderd.', sanitize_key($naam)), array('status' => 400)); }
        $v = $velden[$naam];
        if (!$v['leeg'] && !$overschrijf) { return new WP_Error('hellogekko_gevuld', sprintf('In het veld %s staat al iets; er is niets veranderd.', $v['label']), array('status' => 409)); }
        if ($v['type'] === 'repeater') {
            $rijen = array();
            foreach (is_array($w) ? $w : array() as $rij) {
                $een = array();
                foreach ($v['subvelden'] as $sub) {
                    if (!is_array($rij) || !isset($rij[$sub['naam']]) || trim((string) $rij[$sub['naam']]) === '') { continue; }
                    $schoon = hellogekko_bewerken_waarde($sub['type'], $rij[$sub['naam']], $v['label'] . ' · ' . $sub['label']);
                    if (is_wp_error($schoon)) { return $schoon; }
                    $een[$sub['naam']] = $schoon;
                }
                if ($een) { $rijen[] = $een; }
            }
            if (!$rijen) { return new WP_Error('hellogekko_veld', sprintf('Het veld %s krijgt geen rijen.', $v['label']), array('status' => 400)); }
            $klaar[$naam] = $rijen;
        } else {
            $schoon = hellogekko_bewerken_waarde($v['type'], $w, $v['label']);
            if (is_wp_error($schoon)) { return $schoon; }
            $klaar[$naam] = $schoon;
        }
    }
    if (!$klaar) { return new WP_Error('hellogekko_veld', 'Er is geen veld meegegeven.', array('status' => 400)); }
    $vorige = array();
    foreach ($klaar as $naam => $schoon) { $vorige[$naam] = acf_get_value((int) $id, $velden[$naam]['def']); acf_update_value($schoon, (int) $id, $velden[$naam]['def']);
        foreach ($velden[$naam]['ouders'] as $ouder) { // een groep die nog nooit bewaard is: ACF moet weten dat hij er is, anders vindt een sjabloon het veld niet via de groep
            if (!metadata_exists('post', (int) $id, '_' . $ouder[0])) { update_post_meta((int) $id, $ouder[0], ''); update_post_meta((int) $id, '_' . $ouder[0], $ouder[1]); }
        }
    }
    return array('gevuld' => count($klaar), 'vorige' => $vorige);
}

/** Terugzetten wat er in de velden stond (meestal: niets). Alleen velden die bij de pagina horen. */
function hellogekko_bewerken_vul_terug($id, $vorige) {
    $velden = hellogekko_bewerken_velden($id); $n = 0;
    foreach (is_array($vorige) ? $vorige : array() as $naam => $w) { if (isset($velden[$naam])) { acf_update_value($w === null ? '' : $w, (int) $id, $velden[$naam]['def']); $n++; } }
    if (!$n) { return new WP_Error('hellogekko_veld', 'Er is niets om terug te zetten.', array('status' => 400)); }
    return array('teruggezet' => $n);
}

add_action('rest_api_init', function () {
    // Wie de pagina mag bewerken mag de tekst lezen en wijzigen; de optiepagina's alleen een beheerder.
    $mag = function ($verzoek) {
        $id = hellogekko_bewerken_id($verzoek);
        return $id === 'option' ? current_user_can('manage_options') : ($id && current_user_can('edit_post', $id));
    };
    register_rest_route('hellogekko/v1', '/blokken', array('methods' => 'GET', 'permission_callback' => $mag, 'callback' => function ($verzoek) {
        $id = hellogekko_bewerken_id($verzoek);
        $s = hellogekko_bewerken_lees($id);
        if (is_wp_error($s)) { return $s; }
        $blokken = array();
        foreach ($s['blokken'] as $blok) { $blokken[] = array('bron' => $blok['bron'], 'soort' => $blok['soort'], 'html' => $blok['html'], 'tekst' => $blok['tekst']); }
        return array('id' => $s['post'] ? $s['post']->ID : 0, 'titel' => $s['post'] ? $s['titel'] : 'Instellingen van de site', 'adres' => $s['post'] ? get_permalink($s['post']) : home_url('/'), 'soort' => $s['post'] ? $s['post']->post_type : 'optie', 'elementor' => (bool) $s['document'], 'blokken' => $blokken);
    }));
    // De velden van ACF bij een pagina, en ze vullen (sinds 1.7). Niet voor de optiepagina's.
    $magPagina = function ($verzoek) { $id = hellogekko_bewerken_id($verzoek); return is_int($id) && $id && current_user_can('edit_post', $id); };
    register_rest_route('hellogekko/v1', '/paginavelden', array('methods' => 'GET', 'permission_callback' => $magPagina, 'callback' => function ($verzoek) {
        $id = hellogekko_bewerken_id($verzoek); $post = get_post($id);
        return array('id' => $id, 'titel' => $post ? $post->post_title : '', 'adres' => $post ? get_permalink($post) : '', 'soort' => $post ? $post->post_type : '', 'velden' => array_values(array_map(function ($v) { unset($v['def'], $v['ouders']); return $v; }, hellogekko_bewerken_velden($id))));
    }));
    register_rest_route('hellogekko/v1', '/paginavelden', array('methods' => 'POST', 'permission_callback' => $magPagina, 'callback' => function ($verzoek) {
        $id = hellogekko_bewerken_id($verzoek); $terug = $verzoek->get_param('terug');
        return is_array($terug) ? hellogekko_bewerken_vul_terug($id, $terug) : hellogekko_bewerken_vul($id, $verzoek->get_param('waarden'), (bool) $verzoek->get_param('overschrijf'));
    }));
    register_rest_route('hellogekko/v1', '/wijzig', array('methods' => 'POST', 'permission_callback' => $mag, 'callback' => function ($verzoek) {
        $id = hellogekko_bewerken_id($verzoek);
        $terug = $verzoek->get_param('terug');
        return is_array($terug) ? hellogekko_bewerken_terug($id, $terug) : hellogekko_bewerken_wijzig($id, $verzoek->get_param('wijzigingen'));
    }));
});
