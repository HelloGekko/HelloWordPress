<?php
/**
 * Het scherm 'Structured data' onder HelloGekko in het menu van WordPress, en de adressen waar dat scherm (en later HelloAI) de
 * regels leest, bewaart en uitprobeert. Alleen voor een beheerder van de site. De regels zelf en het bouwen staan in schema.php.
 */

if (!defined('ABSPATH')) { exit; }

/** De woordenlijst van schema.org zoals hij met de plugin meekomt (scripts/schemaorg.js in de repo van HelloAI maakt hem). */
function hellogekko_schema_woordenlijst() {
    static $w = null;
    if ($w === null) {
        $j = json_decode((string) @file_get_contents(__DIR__ . '/schema-org.json'), true);
        $w = is_array($j) && isset($j['klassen']) ? $j : array('versie' => '', 'klassen' => array(), 'velden' => array(), 'keuzes' => array(), 'waarden' => array(), 'proef' => array());
    }
    return $w;
}

/** De soort zelf en alles waar hij onder valt: BlogPosting, SocialMediaPosting, Article, CreativeWork, Thing. */
function hellogekko_schema_keten($soort, $uit = array()) {
    $w = hellogekko_schema_woordenlijst();
    if (in_array($soort, $uit, true) || !isset($w['klassen'][$soort])) { return $uit; }
    $uit[] = $soort;
    foreach ($w['klassen'][$soort] as $ouder) { $uit = hellogekko_schema_keten($ouder, $uit); }
    return $uit;
}

/** Bij welk blok van Yoast een soort hoort: Article, WebPage of Organization; anders niets en wordt het een eigen blok. */
function hellogekko_schema_familie($soort) {
    $keten = hellogekko_schema_keten($soort);
    foreach (array('Article', 'WebPage', 'Organization') as $f) { if (in_array($f, $keten, true)) { return $f; } }
    return '';
}

/** Hoort dit veld bij deze soort (of bij iets waar de soort onder valt)? Alleen wat schema.org kent komt in de gegevens. */
function hellogekko_schema_veld_bij($veld, $soort) {
    $w = hellogekko_schema_woordenlijst();
    return isset($w['velden'][$veld]) && (bool) array_intersect($w['velden'][$veld][0], hellogekko_schema_keten($soort));
}

/** Eén veld van een regel, opgeschoond: alleen velden die schema.org bij deze soort kent, en niet dieper dan zes lagen. */
function hellogekko_schema_veld_schoon($v, $soort, $diep = 0) {
    if (!is_array($v) || $diep > 6) { return null; }
    $w = hellogekko_schema_woordenlijst();
    $bron = isset($v['bron']) ? sanitize_key($v['bron']) : '';
    $naam = isset($v['veld']) ? preg_replace('/[^A-Za-z0-9]/', '', (string) $v['veld']) : '';
    if ($naam === '' || !hellogekko_schema_veld_bij($naam, $soort) || !in_array($bron, array('wp', 'woo', 'acf', 'meta', 'vast', 'keuze', 'sub', 'herhaal', 'subveld'), true)) { return null; }
    $uit = array('veld' => $naam, 'bron' => $bron);
    $mag = $w['velden'][$naam][1];
    if (array_intersect($mag, array('Integer', 'Number', 'Float'))) { $uit['getal'] = true; } // schema.org kent hier een getal: '850' wordt 850; een postcode of een ISBN (alleen tekst) blijft tekst
    if ($mag === array('Boolean')) { $uit['janee'] = true; } // en hier ja of nee: 'ja' wordt true
    if ($bron === 'vast' && in_array('DateTime', $mag, true)) { $uit['tijdstip'] = true; } // een datum met tijd zonder tijdzone krijgt de tijdzone van de site
    if ($bron === 'keuze') { $keuzes = array(); foreach ($mag as $m) { if (isset($w['keuzes'][$m])) { $keuzes = array_merge($keuzes, $w['keuzes'][$m]); } } $gekozen = isset($v['waarde']) ? (string) $v['waarde'] : ''; if ($gekozen !== '' && !in_array($gekozen, $keuzes, true)) { return null; } } // nog niets gekozen mag: dan komt het veld er niet in
    if ($bron === 'vast') { $uit['waarde'] = sanitize_textarea_field(isset($v['waarde']) ? (string) $v['waarde'] : ''); }
    elseif ($bron !== 'sub') { $uit['waarde'] = preg_replace('/[^A-Za-z0-9_\-]/', '', isset($v['waarde']) ? (string) $v['waarde'] : ''); }
    if ($bron === 'woo' && !isset(hellogekko_schema_woo_lijst()[$uit['waarde']])) { return null; } // alleen een veld van WooCommerce dat de plugin kent; de regel blijft ook staan als WooCommerce even uit staat
    if ($bron === 'sub' || $bron === 'herhaal') {
        $uit['soort'] = preg_replace('/[^A-Za-z0-9]/', '', isset($v['soort']) ? (string) $v['soort'] : '');
        if ($uit['soort'] !== '' && !isset($w['klassen'][$uit['soort']])) { return null; }
        if ($bron === 'sub' && $uit['soort'] === '') { return null; }
        $uit['velden'] = array();
        foreach (isset($v['velden']) && is_array($v['velden']) ? $v['velden'] : array() as $sub) { $s = hellogekko_schema_veld_schoon($sub, $uit['soort'], $diep + 1); if ($s) { $uit['velden'][] = $s; } }
        if ($bron === 'herhaal') { $uit['subveld'] = preg_replace('/[^A-Za-z0-9_\-]/', '', isset($v['subveld']) ? (string) $v['subveld'] : ''); }
    }
    return $uit;
}

/** Eén regel, opgeschoond. De familie rekenen we hier uit, zodat de voorkant de woordenlijst niet hoeft te laden. */
function hellogekko_schema_regel_schoon($r) {
    if (!is_array($r)) { return null; }
    $soort = preg_replace('/[^A-Za-z0-9]/', '', isset($r['soort']) ? (string) $r['soort'] : '');
    $w = hellogekko_schema_woordenlijst();
    if ($soort === '' || !isset($w['klassen'][$soort])) { return null; }
    $waar = isset($r['waar']) && is_array($r['waar']) ? $r['waar'] : array();
    $waar_soort = isset($waar['soort']) ? sanitize_key($waar['soort']) : '';
    if (!in_array($waar_soort, array('posttype', 'term', 'pagina', 'veld', 'site', 'indeling'), true)) { return null; }
    if ($waar_soort === 'indeling' && !taxonomy_exists(sanitize_key(isset($waar['taxonomie']) ? $waar['taxonomie'] : ''))) { return null; } // de pagina van een indeling: welke indeling moet bestaan
    $uit = array(
        'id' => preg_replace('/[^a-z0-9]/', '', isset($r['id']) ? strtolower((string) $r['id']) : '') ?: substr(md5(uniqid('', true)), 0, 10),
        'naam' => sanitize_text_field(isset($r['naam']) ? (string) $r['naam'] : '') ?: $soort,
        // Een regel heeft een status zoals een bericht (1.8.1): alleen wat gepubliceerd is staat op de site. 'aan' blijft bestaan voor wie het oude veld leest of stuurt.
        'status' => hellogekko_schema_status($r), 'aan' => hellogekko_schema_status($r) === 'gepubliceerd',
        'soort' => $soort,
        'familie' => hellogekko_schema_familie($soort),
        'waar' => array('soort' => $waar_soort, 'waarde' => preg_replace('/[^A-Za-z0-9_\-]/', '', isset($waar['waarde']) ? (string) $waar['waarde'] : ''), 'taxonomie' => sanitize_key(isset($waar['taxonomie']) ? $waar['taxonomie'] : '')),
        'velden' => array(),
    );
    foreach (isset($r['velden']) && is_array($r['velden']) ? $r['velden'] : array() as $v) { $s = hellogekko_schema_veld_schoon($v, $soort); if ($s) { $uit['velden'][] = $s; } }
    return $uit;
}

/** De pagina's die onder een regel vallen, de nieuwste eerst. */
function hellogekko_schema_paginas($regel, $aantal = 200) {
    $waar = isset($regel['waar']) ? $regel['waar'] : array();
    $soort = isset($waar['soort']) ? $waar['soort'] : ''; $waarde = isset($waar['waarde']) ? $waar['waarde'] : '';
    $vraag = array('post_status' => 'publish', 'posts_per_page' => $aantal, 'orderby' => 'date', 'order' => 'DESC', 'post_type' => 'any', 'no_found_rows' => true);
    if ($soort === 'posttype') { $vraag['post_type'] = $waarde; }
    elseif ($soort === 'pagina') { $vraag['post__in'] = array((int) $waarde); }
    elseif ($soort === 'term') { $vraag['tax_query'] = array(array('taxonomy' => isset($waar['taxonomie']) ? $waar['taxonomie'] : '', 'terms' => array((int) $waarde))); }
    elseif ($soort === 'veld') { $vraag['meta_query'] = array(array('key' => $waarde, 'value' => array('', '0'), 'compare' => 'NOT IN')); }
    else { return array(); }
    if ($waarde === '') { return array(); }
    return get_posts($vraag);
}

/** De status van een regel: gepubliceerd, beoordeling of concept. Een regel van vóór 1.8.1 heeft alleen aan of uit: aan is gepubliceerd, uit is concept. */
function hellogekko_schema_status($r) {
    $s = isset($r['status']) ? (string) $r['status'] : '';
    return in_array($s, array('gepubliceerd', 'beoordeling', 'concept'), true) ? $s : (!empty($r['aan']) ? 'gepubliceerd' : 'concept');
}
/** Hoe de statussen heten: de woorden die WordPress zelf bij een bericht gebruikt, in de taal van de site; op een site in het Engels de Nederlandse. */
function hellogekko_schema_statussen() {
    $uit = array();
    foreach (array('gepubliceerd' => array('Published', 'Gepubliceerd'), 'beoordeling' => array('Pending Review', 'Wachtend op review'), 'concept' => array('Draft', 'Concept')) as $s => $w) { $t = __($w[0]); $uit[$s] = ($t === $w[0]) ? $w[1] : $t; }
    return $uit;
}

/**
 * Een regel voor de hele site kan zijn gegevens van de pagina zelf halen, zoals een FAQ uit een herhaalveld. De site voert zo'n regel uit op
 * elke pagina, met de velden van die pagina. Dit geeft de pagina's waar de regel iets oplevert dat van de pagina komt: [ array(post, uitkomst) ].
 * Een regel met alleen gegevens van de site (het bedrijf) levert op elke pagina hetzelfde op als zonder pagina, en geeft hier dus niets.
 * (1.8.1, 19 november: de stand keek alleen zonder pagina en zei bij een FAQ '0 van 1 compleet'.)
 */
function hellogekko_schema_site_paginas($regel, $aantal = 200) {
    $kaal = hellogekko_schema_voor($regel, null); $uit = array();
    foreach (get_posts(array('post_status' => 'publish', 'posts_per_page' => $aantal, 'orderby' => 'date', 'order' => 'DESC', 'post_type' => 'any', 'no_found_rows' => true)) as $post) {
        $een = hellogekko_schema_voor($regel, $post);
        if (!empty($een['uit']) || !$een['blok'] || $een['blok'] == $kaal['blok']) { continue; }
        $uit[] = array($post, $een);
    }
    return $uit;
}

/** De termen die onder een regel voor een indeling vallen: alle termen van die indeling, of die ene. */
function hellogekko_schema_termen($regel, $aantal = 200) {
    $waar = isset($regel['waar']) ? $regel['waar'] : array();
    if (!isset($waar['soort']) || $waar['soort'] !== 'indeling' || empty($waar['taxonomie'])) { return array(); }
    $vraag = array('taxonomy' => $waar['taxonomie'], 'hide_empty' => false, 'number' => $aantal);
    if (!empty($waar['waarde'])) { $vraag['include'] = array((int) $waar['waarde']); }
    $termen = get_terms($vraag);
    return is_array($termen) ? array_values(array_filter($termen, 'is_object')) : array();
}

/** De velden van een regel als platte rijen, voor het vak onder een pagina: het pad, hoe diep, en of het een onderliggende soort of herhaalveld is. */
function hellogekko_schema_rijen($velden, $pad = '', $diep = 0) {
    $uit = array();
    foreach ((array) $velden as $v) {
        $naam = isset($v['veld']) ? $v['veld'] : ''; if ($naam === '') { continue; }
        $plek = $pad === '' ? $naam : $pad . '.' . $naam;
        $bron = isset($v['bron']) ? $v['bron'] : '';
        if ($bron === 'sub') { $uit[] = array('pad' => $plek, 'diep' => $diep, 'veld' => $naam, 'kop' => isset($v['soort']) ? $v['soort'] : ''); $uit = array_merge($uit, hellogekko_schema_rijen(isset($v['velden']) ? $v['velden'] : array(), $plek, $diep + 1)); }
        elseif ($bron === 'herhaal') { $uit[] = array('pad' => $plek, 'diep' => $diep, 'veld' => $naam, 'herhaal' => isset($v['waarde']) ? $v['waarde'] : ''); }
        else { $uit[] = array('pad' => $plek, 'diep' => $diep, 'veld' => $naam); }
    }
    return $uit;
}

/** De waarde op een pad in een blok, als tekst om te tonen. */
function hellogekko_schema_op_pad($blok, $pad) {
    $nu = $blok;
    foreach (explode('.', $pad) as $deel) { if (!is_array($nu) || !isset($nu[$deel])) { return ''; } $nu = $nu[$deel]; }
    if (is_bool($nu)) { return $nu ? 'ja' : 'nee'; }
    return is_scalar($nu) ? (string) $nu : '';
}

/**
 * De velden van ACF bij een soort inhoud: naam, hoe het heet, het type, en bij een herhaalveld de subvelden. Een veld van een optiepagina
 * (de instellingen van de site) hoort bij elke soort inhoud en krijgt optie = true. De velden in een groep staan er los in, als groep_veld:
 * zo heten ze in de database en zo leest ACF ze.
 */
function hellogekko_schema_acf_velden($posttype = null) {
    $uit = array();
    if (!function_exists('acf_get_field_groups') || !function_exists('acf_get_fields')) { return $uit; }
    $plat = function ($f) { return array('naam' => $f['name'], 'label' => $f['label'], 'type' => $f['type']); };
    $voeg = function ($f, $voor, $kop, $optie) use (&$voeg, &$uit, $plat) {
        if (empty($f['name'])) { return; }
        $subs = isset($f['sub_fields']) && is_array($f['sub_fields']) ? $f['sub_fields'] : array();
        $een = $plat($f); $een['naam'] = $voor . $f['name']; $een['label'] = ($kop === '' ? '' : $kop . ' · ') . $f['label'];
        if ($f['type'] === 'group') { foreach ($subs as $s) { $voeg($s, $een['naam'] . '_', $een['label'], $optie); } return; }
        if (isset($uit[$een['naam']])) { return; }
        if ($optie) { $een['optie'] = true; }
        if ($f['type'] === 'repeater') { $een['subvelden'] = array(); foreach ($subs as $s) { if (!empty($s['name'])) { $een['subvelden'][] = $plat($s); } } }
        $uit[$een['naam']] = $een;
    };
    $optie = function ($groep) { // hangt de groep aan een optiepagina?
        foreach (isset($groep['location']) && is_array($groep['location']) ? $groep['location'] : array() as $of) { foreach ((array) $of as $regel) { if (isset($regel['param']) && $regel['param'] === 'options_page') { return true; } } }
        return false;
    };
    $alle = acf_get_field_groups(); // zonder soort inhoud: alle groepen, ook die aan een sjabloon of een andere voorwaarde hangen
    $groepen = $posttype === null ? $alle : array_merge(acf_get_field_groups(array('post_type' => $posttype)), array_filter($alle, $optie));
    foreach ($groepen as $groep) { foreach ((array) acf_get_fields($groep) as $f) { $voeg($f, '', '', $optie($groep)); } }
    return array_values($uit);
}

/** De soorten velden die de plugin in ACF kan aanmaken, met hoe ze in het scherm heten. */
function hellogekko_schema_veldsoorten() {
    return array('text' => 'tekst', 'textarea' => 'lange tekst', 'number' => 'getal', 'url' => 'adres van een pagina', 'email' => 'e-mailadres', 'date_picker' => 'datum', 'date_time_picker' => 'datum en tijd', 'time_picker' => 'tijd', 'true_false' => 'ja of nee', 'image' => 'afbeelding');
}

/**
 * Een veld aanmaken in ACF (sinds 1.5), in een eigen groep van HelloGekko op de plek waar de regel voor geldt: een soort inhoud, een
 * indeling, of de instellingen van de site (een optiepagina van ACF Pro; die moet er al zijn). $pagina: de pagina van de proef, voor een
 * regel die niet zelf zegt welke soort inhoud het is. Bestaande velden en groepen blijven zoals ze zijn. { naam, label, type, groep } of een fout.
 */
function hellogekko_schema_maak_veld($label, $type, $waar, $pagina = 0) {
    $fout = function ($tekst, $status = 400) { return new WP_Error('hellogekko_veld', $tekst, array('status' => $status)); };
    if (!function_exists('acf_update_field_group') || !function_exists('acf_update_field')) { return $fout('ACF staat niet aan op deze site.'); }
    $label = sanitize_text_field((string) $label); $naam = str_replace('-', '_', sanitize_title($label));
    if ($label === '' || $naam === '' || strlen($naam) > 60) { return $fout('Geef het veld een naam van hooguit zestig tekens.'); }
    if (!isset(hellogekko_schema_veldsoorten()[$type])) { return $fout('Deze soort veld maakt de plugin niet aan.'); }
    foreach (hellogekko_schema_acf_velden() as $f) { if ($f['naam'] === $naam) { return $fout("Er is al een veld dat $naam heet. Kies dat veld, of geef het nieuwe een andere naam.", 409); } }
    $soort = isset($waar['soort']) ? (string) $waar['soort'] : ''; $waarde = isset($waar['waarde']) ? (string) $waar['waarde'] : '';
    if ($soort === 'site') {
        $paginas = function_exists('acf_get_options_pages') ? (array) acf_get_options_pages() : array();
        if (!$paginas) { return $fout('Voor een veld voor de hele site is een optiepagina van ACF Pro nodig, en die is er niet.'); }
        $slug = (string) array_keys($paginas)[0]; $plek = array('options_page', $slug); $titel = isset($paginas[$slug]['page_title']) ? $paginas[$slug]['page_title'] : $slug;
    } elseif ($soort === 'indeling') {
        $tax = get_taxonomy(isset($waar['taxonomie']) ? (string) $waar['taxonomie'] : '');
        if (!$tax) { return $fout('Kies eerst voor welke indeling de regel geldt.'); }
        $plek = array('taxonomy', $tax->name); $titel = $tax->labels->name;
    } else {
        $pt = $soort === 'posttype' ? $waarde : get_post_type($soort === 'pagina' ? (int) $waarde : (int) $pagina);
        $o = $pt ? get_post_type_object($pt) : null;
        if (!$o) { return $fout('Kies eerst waar de regel voor geldt.'); }
        $plek = array('post_type', $o->name); $titel = $o->labels->name;
    }
    $sleutel = 'group_hellogekko_' . sanitize_key($plek[0] . '_' . $plek[1]);
    $groep = acf_get_field_group($sleutel);
    if (!$groep) { $groep = acf_update_field_group(array('key' => $sleutel, 'title' => 'HelloGekko: ' . $titel, 'location' => array(array(array('param' => $plek[0], 'operator' => '==', 'value' => $plek[1]))), 'active' => true)); }
    if (empty($groep['ID'])) { return $fout('De groep in ACF kon niet gemaakt worden.', 500); }
    $veld = acf_update_field(array('key' => 'field_' . substr(md5(uniqid('', true)), 0, 13), 'label' => $label, 'name' => $naam, 'type' => $type, 'parent' => $groep['ID']));
    if (empty($veld['ID'])) { return $fout('Het veld kon niet gemaakt worden.', 500); }
    return array('naam' => $veld['name'], 'label' => $veld['label'], 'type' => $veld['type'], 'groep' => $groep['title']);
}

/** De pagina's van een soort inhoud om uit te kiezen bij 'Eén pagina': nummer en titel, op titel, hooguit 200. */
function hellogekko_schema_kieslijst($posttype) {
    $uit = array();
    foreach (get_posts(array('post_type' => $posttype, 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true)) as $p) {
        $uit[] = array('id' => $p->ID, 'titel' => html_entity_decode(wp_strip_all_tags(get_the_title($p)), ENT_QUOTES, 'UTF-8'));
    }
    return $uit;
}

/** De eigen velden van WordPress die op de site in gebruik zijn (niet de verborgen velden met een streepje ervoor), om uit te kiezen. */
function hellogekko_schema_meta_sleutels() {
    global $wpdb;
    $rijen = $wpdb->get_col("SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key NOT LIKE '\\_%' ORDER BY meta_key LIMIT 300");
    return array_values(array_filter((array) $rijen, function ($k) { return $k !== '' && !preg_match('/_\d+_/', $k); })); // faq_0_vraag is een rij van een herhaalveld, geen eigen veld
}

/** Hulp bij een vaste tekst: per veld een voorbeeld, een regel uitleg, en soms keuzes of een patroon (schema-hulp.json). */
function hellogekko_schema_hulp() {
    $j = json_decode((string) @file_get_contents(__DIR__ . '/schema-hulp.json'), true);
    return is_array($j) ? $j : array();
}

add_action('rest_api_init', function () {
    $mag = function () { return current_user_can('manage_options'); };
    // Alles wat het scherm nodig heeft: de regels, wat Google vraagt, en waar een regel voor kan gelden.
    register_rest_route('hellogekko/v1', '/regels', array(
        array('methods' => 'GET', 'permission_callback' => $mag, 'callback' => function () {
            $soorten = array();
            foreach (get_post_types(array('public' => true), 'objects') as $pt) { if ($pt->name !== 'attachment') { $soorten[] = array('naam' => $pt->name, 'label' => $pt->labels->name, 'acf' => hellogekko_schema_acf_velden($pt->name), 'paginas' => hellogekko_schema_kieslijst($pt->name)); } }
            $indelingen = array();
            foreach (get_taxonomies(array('public' => true), 'objects') as $tax) {
                $termen = array();
                foreach ((array) get_terms(array('taxonomy' => $tax->name, 'hide_empty' => false, 'number' => 200)) as $t) { if (is_object($t)) { $termen[] = array('id' => $t->term_id, 'naam' => $t->name); } }
                if ($termen) { $indelingen[] = array('naam' => $tax->name, 'label' => $tax->labels->name, 'termen' => $termen); }
            }
            return array('regels' => hellogekko_schema_regels(), 'statussen' => hellogekko_schema_statussen(), 'google' => hellogekko_schema_google(), 'soorten' => $soorten, 'indelingen' => $indelingen, 'voorpagina' => get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0, 'wp' => hellogekko_schema_wp_bronnen(), 'woo' => (object) hellogekko_schema_woo_bronnen(), 'acf_alle' => hellogekko_schema_acf_velden(), 'meta' => hellogekko_schema_meta_sleutels(), 'hulp' => hellogekko_schema_hulp(), 'veldsoorten' => hellogekko_schema_veldsoorten(), 'acf' => function_exists('get_field_object'), 'yoast' => defined('WPSEO_VERSION'), 'versie' => hellogekko_schema_woordenlijst()['versie']);
        }),
        // Alle regels in één keer bewaren; wat niet klopt valt eruit en komt terug in 'geweigerd'.
        array('methods' => 'POST', 'permission_callback' => $mag, 'callback' => function ($verzoek) {
            $in = $verzoek->get_param('regels'); $uit = array(); $geweigerd = 0;
            foreach (is_array($in) ? $in : array() as $r) { $s = hellogekko_schema_regel_schoon($r); if ($s) { $uit[] = $s; } else { $geweigerd++; } }
            update_option('hellogekko_schema_regels', $uit, false);
            return array('regels' => $uit, 'geweigerd' => $geweigerd);
        }),
    ));
    // Eén regel bewaren of weghalen, de andere blijven zoals ze zijn (sinds 1.5; zo zet HelloAI een regel na een ja, en haalt hem weer weg).
    register_rest_route('hellogekko/v1', '/regels/een', array('methods' => 'POST', 'permission_callback' => $mag, 'callback' => function ($verzoek) {
        $regels = hellogekko_schema_regels(); $weg = preg_replace('/[^a-z0-9]/', '', (string) $verzoek->get_param('weg'));
        if ($weg !== '') {
            $over = array_values(array_filter($regels, function ($r) use ($weg) { return $r['id'] !== $weg; }));
            update_option('hellogekko_schema_regels', $over, false);
            return array('weg' => count($regels) - count($over));
        }
        $regel = hellogekko_schema_regel_schoon($verzoek->get_param('regel'));
        if (!$regel) { return new WP_Error('hellogekko_regel', 'Deze regel klopt niet: kies een soort en waar hij voor geldt.', array('status' => 400)); }
        $plek = -1; foreach ($regels as $i => $r) { if ($r['id'] === $regel['id']) { $plek = $i; } }
        if ($plek < 0) { $regels[] = $regel; } else { $regels[$plek] = $regel; }
        update_option('hellogekko_schema_regels', $regels, false);
        return array('regel' => $regel);
    }));
    // Een veld aanmaken in ACF, op de plek waar de regel voor geldt.
    register_rest_route('hellogekko/v1', '/velden', array('methods' => 'POST', 'permission_callback' => $mag, 'callback' => function ($verzoek) {
        return hellogekko_schema_maak_veld($verzoek->get_param('label'), (string) $verzoek->get_param('type'), (array) $verzoek->get_param('waar'), (int) $verzoek->get_param('pagina'));
    }));
    // Een regel uitproberen op een echte pagina, zonder hem te bewaren: wat komt eruit en wat ontbreekt.
    register_rest_route('hellogekko/v1', '/regels/proef', array('methods' => 'POST', 'permission_callback' => $mag, 'callback' => function ($verzoek) {
        $regel = hellogekko_schema_regel_schoon($verzoek->get_param('regel'));
        if (!$regel) { return new WP_Error('hellogekko_regel', 'Deze regel klopt niet: kies een soort en waar hij voor geldt.', array('status' => 400)); }
        $post = null; $id = (int) $verzoek->get_param('pagina');
        if ($regel['waar']['soort'] === 'indeling') { // de pagina van een indeling: de eerste term waar iets in staat, anders de eerste
            $termen = hellogekko_schema_termen($regel, 50); $term = null;
            foreach ($termen as $t) { if ($t->count > 0) { $term = $t; break; } }
            if (!$term && $termen) { $term = $termen[0]; }
            if (!$term) { return array('pagina' => null, 'blok' => null, 'mist' => array()); }
            $een = hellogekko_schema_voor($regel, $term); $adres = get_term_link($term);
            return array('pagina' => array('id' => $term->term_id, 'titel' => $term->name, 'adres' => is_wp_error($adres) ? '' : $adres), 'blok' => $een['blok'], 'mist' => $een['mist']);
        }
        $elders = array(); // een regel voor de hele site die op de site zelf niet compleet is: de pagina's waar hij wel iets oplevert, om op te proeven
        if ($regel['waar']['soort'] === 'site') { $kaal = hellogekko_schema_voor($regel, null); if (!$kaal['blok'] || $kaal['mist']) { foreach (array_slice(hellogekko_schema_site_paginas($regel), 0, 25) as $p) { $elders[] = array('id' => $p[0]->ID, 'titel' => get_the_title($p[0])); } } }
        if ($id) { $post = get_post($id); } elseif ($regel['waar']['soort'] !== 'site') { $lijst = hellogekko_schema_paginas($regel, 1); $post = $lijst ? $lijst[0] : null; } elseif ($elders) { $post = get_post($elders[0]['id']); }
        if (!$post && $regel['waar']['soort'] !== 'site') { return array('pagina' => null, 'blok' => null, 'mist' => array(), 'aantal' => 0); }
        $een = hellogekko_schema_voor($regel, $post);
        return array('pagina' => $post ? array('id' => $post->ID, 'titel' => get_the_title($post), 'adres' => get_permalink($post)) : array('id' => 0, 'titel' => get_bloginfo('name'), 'adres' => home_url('/')), 'blok' => $een['blok'], 'mist' => $een['mist'], 'paginas' => $elders);
    }));
    // De stand van een bewaarde regel: hoeveel pagina's compleet zijn, en welke iets missen.
    register_rest_route('hellogekko/v1', '/regels/stand', array('methods' => 'GET', 'permission_callback' => $mag, 'callback' => function ($verzoek) {
        $uit = array();
        foreach (hellogekko_schema_regels() as $regel) {
            if ($regel['waar']['soort'] === 'site') {
                $een = hellogekko_schema_voor($regel, null);
                $per = ($een['blok'] && !$een['mist']) ? array() : hellogekko_schema_site_paginas($regel); // niet compleet op de site zelf: haalt de regel zijn gegevens van de pagina?
                if ($per) { // per pagina waar de regel iets oplevert; een pagina zonder die gegevens (geen FAQ) telt niet mee
                    $compleet = 0; $mist = array();
                    foreach ($per as $p) { if (!$p[1]['mist']) { $compleet++; } elseif (count($mist) < 25) { $mist[] = array('titel' => get_the_title($p[0]), 'adres' => get_permalink($p[0]), 'bewerk' => get_edit_post_link($p[0]->ID, 'raw'), 'mist' => $p[1]['mist']); } }
                    $uit[$regel['id']] = array('totaal' => count($per), 'compleet' => $compleet, 'mist' => $mist, 'perPagina' => true); continue;
                }
                $uit[$regel['id']] = array('totaal' => 1, 'compleet' => ($een['blok'] && !$een['mist']) ? 1 : 0, 'mist' => $een['mist'] && $een['blok'] ? array(array('titel' => get_bloginfo('name'), 'adres' => home_url('/'), 'mist' => $een['mist'])) : array(), 'nergens' => !$een['blok']); continue;
            }
            $totaal = 0; $compleet = 0; $uitgezet = 0; $mist = array();
            if ($regel['waar']['soort'] === 'indeling') {
                foreach (hellogekko_schema_termen($regel) as $term) {
                    $totaal++; $een = hellogekko_schema_voor($regel, $term); $adres = get_term_link($term);
                    if ($een['blok'] && !$een['mist']) { $compleet++; } elseif (count($mist) < 25) { $mist[] = array('titel' => $term->name, 'adres' => is_wp_error($adres) ? '' : $adres, 'bewerk' => get_edit_term_link($term->term_id, $term->taxonomy), 'mist' => $een['blok'] ? $een['mist'] : array('alle velden zijn leeg')); }
                }
            }
            foreach (hellogekko_schema_paginas($regel) as $post) {
                $een = hellogekko_schema_voor($regel, $post);
                if (!empty($een['uit'])) { $uitgezet++; continue; } // op deze pagina uitgezet: telt niet mee
                $totaal++;
                if ($een['blok'] && !$een['mist']) { $compleet++; } elseif (count($mist) < 25) { $mist[] = array('titel' => get_the_title($post), 'adres' => get_permalink($post), 'bewerk' => get_edit_post_link($post->ID, 'raw'), 'mist' => $een['blok'] ? $een['mist'] : array('alle velden zijn leeg')); }
            }
            $uit[$regel['id']] = array('totaal' => $totaal, 'compleet' => $compleet, 'uitgezet' => $uitgezet, 'mist' => $mist);
        }
        return $uit;
    }));
});

add_action('admin_menu', function () {
    add_menu_page('Structured data', 'HelloGekko', 'manage_options', 'hellogekko', function () {
        echo '<div class="wrap hellogekko"><h1>Structured data</h1><p class="hg-intro">Een regel zegt welke soort gegevens een pagina meekrijgt, voor welke pagina’s dat geldt en waar de waarden vandaan komen. Een nieuwe pagina die onder een regel valt krijgt de gegevens vanzelf.</p><div id="hellogekko-schema"><p>Laden…</p></div></div>';
    }, 'dashicons-chart-line', 81);
});

add_action('admin_enqueue_scripts', function ($haak) {
    if ($haak !== 'toplevel_page_hellogekko') { return; }
    wp_enqueue_style('hellogekko-schema', plugins_url('schema-beheer.css', __FILE__), array(), HELLOGEKKO_KOPPELING_VERSIE);
    wp_enqueue_script('hellogekko-schema', plugins_url('schema-beheer.js', __FILE__), array(), HELLOGEKKO_KOPPELING_VERSIE, true);
    wp_localize_script('hellogekko-schema', 'HelloGekkoSchema', array('rest' => esc_url_raw(rest_url('hellogekko/v1/')), 'nonce' => wp_create_nonce('wp_rest'), 'woordenlijst' => plugins_url('schema-org.json', __FILE__) . '?v=' . HELLOGEKKO_KOPPELING_VERSIE));
});

/**
 * Het vak onder een pagina (sinds 1.4): welke regels voor deze pagina gelden, wat ze opleveren, en waar je voor deze ene pagina van kunt
 * afwijken: een regel uitzetten, of bij een veld een andere waarde geven. Het vak staat er alleen als er een regel voor de pagina geldt.
 */
add_action('add_meta_boxes', function ($type, $post) {
    if (!($post instanceof WP_Post) || !current_user_can('edit_post', $post->ID)) { return; }
    foreach (hellogekko_schema_regels() as $regel) {
        if (hellogekko_schema_past($regel, $post)) { add_meta_box('hellogekko-gegevens', 'Structured data (HelloGekko)', 'hellogekko_schema_vak', null, 'normal', 'default'); return; }
    }
}, 10, 2);

function hellogekko_schema_vak($post) {
    $afw = hellogekko_schema_afwijking($post);
    wp_nonce_field('hellogekko_gegevens_' . $post->ID, 'hellogekko_gegevens_nonce');
    echo '<p class="description">Deze pagina krijgt structured data uit de regels hieronder. Laat een vak leeg om de regel te volgen. Vul iets in om voor deze ene pagina af te wijken. Regels aanpassen doe je onder <a href="' . esc_url(admin_url('admin.php?page=hellogekko')) . '">HelloGekko</a>.</p>';
    foreach (hellogekko_schema_regels() as $regel) {
        if (!hellogekko_schema_past($regel, $post)) { continue; }
        $id = $regel['id']; $mijn = isset($afw[$id]) && is_array($afw[$id]) ? $afw[$id] : array();
        $waarden = isset($mijn['waarden']) && is_array($mijn['waarden']) ? $mijn['waarden'] : array();
        $zelf = hellogekko_schema_voor($regel, $post, true); $nu = hellogekko_schema_voor($regel, $post);
        $stand = empty($regel['aan']) ? 'de regel is nog niet gepubliceerd' : (!empty($nu['uit']) ? 'uitgezet op deze pagina' : (!$nu['blok'] ? 'alle velden zijn leeg: niets getoond' : ($nu['mist'] ? 'mist ' . implode(', ', $nu['mist']) . ': niets getoond' : 'compleet')));
        echo '<div class="hellogekko-vak" style="border-top:1px solid #dcdcde;margin-top:12px;padding-top:12px"><p><strong>' . esc_html($regel['naam']) . '</strong> <code>' . esc_html($regel['soort']) . '</code> <span class="hellogekko-stand" style="color:#646970">' . esc_html($stand) . '</span></p>';
        echo '<p><label><input type="checkbox" name="hellogekko_gegevens[' . esc_attr($id) . '][uit]" value="1"' . checked(!empty($mijn['uit']), true, false) . '> Deze regel niet op deze pagina</label></p>';
        echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th style="width:28%">Veld</th><th style="width:36%">Uit de regel</th><th>Op deze pagina anders</th></tr></thead><tbody>';
        foreach (hellogekko_schema_rijen($regel['velden']) as $rij) {
            $naam = str_repeat('&nbsp;&nbsp;&nbsp;', $rij['diep']) . '<code>' . esc_html($rij['veld']) . '</code>';
            if (isset($rij['kop'])) { echo '<tr><td>' . $naam . '</td><td colspan="2" style="color:#646970">' . esc_html($rij['kop']) . '</td></tr>'; continue; }
            if (isset($rij['herhaal'])) { echo '<tr><td>' . $naam . '</td><td colspan="2" style="color:#646970">Komt uit het herhaalveld ' . esc_html($rij['herhaal']) . '. Pas de rijen aan in dat veld.</td></tr>'; continue; }
            $uit_regel = hellogekko_schema_op_pad($zelf['blok'], $rij['pad']);
            echo '<tr><td>' . $naam . '</td><td>' . ($uit_regel !== '' ? esc_html(wp_html_excerpt($uit_regel, 90, '…')) : '<span style="color:#a7aaad">leeg</span>') . '</td><td><input type="text" class="widefat" name="hellogekko_gegevens[' . esc_attr($id) . '][waarden][' . esc_attr($rij['pad']) . ']" value="' . esc_attr(isset($waarden[$rij['pad']]) ? $waarden[$rij['pad']] : '') . '"></td></tr>';
        }
        echo '</tbody></table></div>';
    }
}

add_action('save_post', function ($id) {
    if (!isset($_POST['hellogekko_gegevens_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hellogekko_gegevens_nonce'])), 'hellogekko_gegevens_' . $id)) { return; }
    if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($id) || !current_user_can('edit_post', $id)) { return; }
    $in = isset($_POST['hellogekko_gegevens']) && is_array($_POST['hellogekko_gegevens']) ? wp_unslash($_POST['hellogekko_gegevens']) : array();
    $bekend = array(); foreach (hellogekko_schema_regels() as $regel) { $bekend[] = (string) $regel['id']; }
    $bewaar = array();
    foreach ($in as $regel_id => $een) {
        if (!in_array((string) $regel_id, $bekend, true) || !is_array($een)) { continue; }
        $waarden = array();
        foreach (isset($een['waarden']) && is_array($een['waarden']) ? $een['waarden'] : array() as $pad => $tekst) {
            $tekst = is_scalar($tekst) ? sanitize_textarea_field((string) $tekst) : '';
            if ($tekst !== '' && preg_match('/^[A-Za-z0-9.]+$/', (string) $pad)) { $waarden[(string) $pad] = $tekst; }
        }
        $rij = array(); if (!empty($een['uit'])) { $rij['uit'] = true; } if ($waarden) { $rij['waarden'] = $waarden; }
        if ($rij) { $bewaar[(string) $regel_id] = $rij; }
    }
    if ($bewaar) { update_post_meta($id, '_hellogekko_gegevens', $bewaar); } else { delete_post_meta($id, '_hellogekko_gegevens'); }
});
