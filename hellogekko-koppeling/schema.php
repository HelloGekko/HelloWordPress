<?php
/**
 * Structured data (structured data), sinds versie 1.3 van HelloGekko Koppeling.
 *
 * Een regel zegt: welke soort gegevens (een soort van schema.org), voor welke pagina's, en welk veld waaruit komt. De regels staan in
 * WordPress zelf (het scherm HelloGekko, schema-beheer.php) in de optie hellogekko_schema_regels. Dit bestand bouwt de gegevens op het
 * moment dat een pagina geladen wordt, zodat een nieuwe pagina die onder een regel valt ze vanzelf krijgt.
 *
 * Een regel: { id, naam, aan, soort, familie, waar: { soort: posttype|term|pagina|veld|site|indeling, waarde, taxonomie }, velden: [ veld ] }
 *   indeling (sinds 1.4): de pagina van een categorie of andere indeling zelf; taxonomie = welke indeling, waarde = één term of leeg voor alle
 * Afwijken per pagina (sinds 1.4): het eigen veld _hellogekko_gegevens van een pagina, { regel-id: { uit, waarden: { pad: tekst } } }.
 *   uit = deze regel niet op deze pagina; waarden = een andere waarde voor één veld, met het pad als sleutel (name, location.address).
 * Een veld:  { veld, bron, waarde, soort, subveld, velden, getal, janee, tijdstip }
 *   bron wp       waarde = titel, samenvatting, inhoud, url, datum, gewijzigd, afbeelding, auteur, auteur_url, auteur_beeld, auteur_bio, tags, categorieen, site_naam, site_url, site_logo, taal
 *   bron acf      waarde = de naam van een veld van ACF; op de pagina zelf, en is het daar leeg: in de instellingen van de site (een optiepagina)
 *   bron meta     waarde = de naam van een eigen veld van WordPress
 *   bron vast     waarde = een vaste tekst
 *   bron keuze    waarde = een waarde van een opsomming van schema.org, zoals EventScheduled
 *   bron sub      soort = de onderliggende soort (Place, Offer, Organization), velden = de velden daarvan
 *   bron herhaal  waarde = een herhaalveld van ACF; per rij een onderliggende soort (soort + velden) of één subveld (subveld)
 *   bron subveld  waarde = een subveld van de rij, alleen binnen een herhaalveld
 *
 * Het bouwen zelf (hellogekko_schema_bouw, hellogekko_schema_mist, hellogekko_schema_acf_schoon) hangt niet aan WordPress en is los te
 * testen; zie tests/php in de repo van HelloAI.
 */

if (!defined('ABSPATH') && !defined('HELLOGEKKO_SCHEMA_TEST')) { exit; }

/** Niets: geen tekst, geen lijst. Een nul en een nee zijn wel een waarde. */
function hellogekko_schema_leeg($w) {
    return $w === null || $w === '' || $w === array();
}

/** Een waarde zoals hij in de gegevens hoort: tekst zonder opmaak en zonder dubbele spaties; een lijst zonder lege plekken. */
function hellogekko_schema_schoon($w) {
    if (is_bool($w) || is_int($w) || is_float($w)) { return $w; }
    if (is_array($w)) {
        $uit = array();
        foreach ($w as $een) { $een = hellogekko_schema_schoon($een); if (!hellogekko_schema_leeg($een)) { $uit[] = $een; } }
        return count($uit) === 1 ? $uit[0] : $uit;
    }
    if (!is_scalar($w)) { return ''; }
    $tekst = html_entity_decode(strip_tags((string) $w), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $tekst));
}

/**
 * Bouwt één blok gegevens van een soort uit de velden van een regel. $haal($bron, $waarde, $rij) geeft de waarde van één veld;
 * $rij is de rij van een herhaalveld waar we in zitten, of null. Een veld zonder waarde komt er niet in; een blok zonder velden is null.
 * $over: waarden die voor deze ene pagina anders zijn, met het pad van het veld als sleutel; $pad: waar we in de boom zitten.
 */
function hellogekko_schema_bouw($soort, $velden, $haal, $rij = null, $over = array(), $pad = '') {
    $uit = array();
    foreach ((array) $velden as $v) {
        $naam = isset($v['veld']) ? trim((string) $v['veld']) : '';
        $bron = isset($v['bron']) ? (string) $v['bron'] : '';
        if ($naam === '' || $naam[0] === '@' || $bron === '') { continue; }
        $waarde = isset($v['waarde']) ? $v['waarde'] : '';
        $plek = $pad === '' ? $naam : $pad . '.' . $naam;
        $anders = ($rij === null && isset($over[$plek]) && is_scalar($over[$plek])) ? trim((string) $over[$plek]) : '';
        if ($bron === 'sub') {
            $w = hellogekko_schema_bouw(isset($v['soort']) ? $v['soort'] : '', isset($v['velden']) ? $v['velden'] : array(), $haal, $rij, $rij === null ? $over : array(), $plek);
        } elseif ($anders !== '' && $bron !== 'herhaal') { // voor deze ene pagina een andere waarde
            $w = hellogekko_schema_schoon($bron === 'keuze' && strpos($anders, 'http') !== 0 ? 'https://schema.org/' . $anders : $anders);
        } elseif ($bron === 'herhaal') {
            $w = array();
            foreach ((array) call_user_func($haal, 'herhaal', $waarde, $rij) as $r) {
                if (!is_array($r)) { continue; }
                $een = !empty($v['soort'])
                    ? hellogekko_schema_bouw($v['soort'], isset($v['velden']) ? $v['velden'] : array(), $haal, $r)
                    : hellogekko_schema_schoon(call_user_func($haal, 'subveld', isset($v['subveld']) ? $v['subveld'] : '', $r));
                if (!hellogekko_schema_leeg($een)) { $w[] = $een; }
            }
        } else {
            $w = hellogekko_schema_schoon(call_user_func($haal, $bron, $waarde, $rij));
        }
        if (hellogekko_schema_leeg($w)) { continue; }
        if (!empty($v['getal']) && is_string($w) && is_numeric(str_replace(',', '.', $w))) { $w = str_replace(',', '.', $w) + 0; } // schema.org wil hier een getal
        if (!empty($v['tijdstip']) && is_string($w) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $w)) { $t = date_create($w, function_exists('wp_timezone') ? wp_timezone() : null); if ($t) { $w = $t->format('c'); } } // 2026-12-03T10:00 wordt 2026-12-03T10:00:00+01:00
        if (!empty($v['janee']) && is_string($w)) { $w = in_array(strtolower($w), array('ja', 'true', '1', 'yes', 'waar'), true) ? true : (in_array(strtolower($w), array('nee', 'false', '0', 'no', 'onwaar'), true) ? false : $w); } // en hier ja of nee
        if (isset($uit[$naam])) { // hetzelfde veld twee keer in de regel: een lijst met beide
            $oud = (is_array($uit[$naam]) && !isset($uit[$naam]['@type'])) ? $uit[$naam] : array($uit[$naam]);
            $bij = (is_array($w) && !isset($w['@type'])) ? $w : array($w);
            $uit[$naam] = array_merge($oud, $bij);
        } else {
            $uit[$naam] = $w;
        }
    }
    if (!$uit || (string) $soort === '') { return null; }
    return array_merge(array('@type' => (string) $soort), $uit);
}

/** Staat dit veld (ook met een punt: location.address) in het blok? */
function hellogekko_schema_heeft($blok, $pad) {
    $nu = $blok;
    foreach (explode('.', $pad) as $deel) {
        if (is_array($nu) && !isset($nu['@type']) && isset($nu[0])) { $nu = $nu[0]; } // een lijst: de eerste telt
        if (!is_array($nu) || !isset($nu[$deel]) || hellogekko_schema_leeg($nu[$deel])) { return false; }
        $nu = $nu[$deel];
    }
    return true;
}

/** Wat er ontbreekt om het blok te mogen tonen. $eisen: { nodig: [velden], een_van: [velden] } uit schema-google.json. */
function hellogekko_schema_mist($blok, $eisen) {
    $mist = array();
    if (!is_array($blok)) { $blok = array(); }
    foreach (isset($eisen['nodig']) ? (array) $eisen['nodig'] : array() as $veld) {
        if (!hellogekko_schema_heeft($blok, $veld)) { $mist[] = $veld; }
    }
    $een_van = isset($eisen['een_van']) ? (array) $eisen['een_van'] : array();
    if ($een_van) {
        $gevonden = false;
        foreach ($een_van as $veld) { if (hellogekko_schema_heeft($blok, $veld)) { $gevonden = true; } }
        if (!$gevonden) { $mist[] = implode(' of ', $een_van); }
    }
    return $mist;
}

/** Wat Google per soort nodig heeft, uit schema-google.json; 'zoals' verwijst naar een andere soort. */
function hellogekko_schema_google($soort = null) {
    static $lijst = null;
    if ($lijst === null) {
        $j = json_decode((string) @file_get_contents(__DIR__ . '/schema-google.json'), true);
        $lijst = (is_array($j) && isset($j['soorten'])) ? $j : array('soorten' => array());
    }
    if ($soort === null) { return $lijst; }
    $een = isset($lijst['soorten'][$soort]) ? $lijst['soorten'][$soort] : array();
    if (isset($een['zoals']) && isset($lijst['soorten'][$een['zoals']])) { $een = $lijst['soorten'][$een['zoals']]; }
    return $een + array('toont' => false, 'nodig' => array(), 'aanbevolen' => array(), 'let_op' => '');
}

/**
 * De ruwe waarde van een veld van ACF naar een waarde voor de gegevens. $veld is het veld zoals ACF het beschrijft (type, sub_fields).
 * Ruw is voorspelbaar: een afbeelding is een nummer, een datum is 20261203, een schakelaar is 1 of 0.
 */
function hellogekko_schema_acf_schoon($veld, $ruw) {
    $type = isset($veld['type']) ? $veld['type'] : 'text';
    if ($ruw === null || $ruw === '' || $ruw === false && $type !== 'true_false') { return $type === 'true_false' ? false : ''; }
    switch ($type) {
        case 'image':
        case 'file':
            if (is_array($ruw)) { return isset($ruw['url']) ? $ruw['url'] : ''; }
            return is_numeric($ruw) ? (string) wp_get_attachment_url((int) $ruw) : (string) $ruw;
        case 'gallery':
            $uit = array();
            foreach ((array) $ruw as $id) { $u = is_numeric($id) ? wp_get_attachment_url((int) $id) : (is_array($id) && isset($id['url']) ? $id['url'] : ''); if ($u) { $uit[] = $u; } }
            return $uit;
        case 'date_picker':
            return preg_match('/^(\d{4})(\d{2})(\d{2})$/', (string) $ruw, $m) ? "$m[1]-$m[2]-$m[3]" : (string) $ruw;
        case 'date_time_picker':
            $t = date_create((string) $ruw, function_exists('wp_timezone') ? wp_timezone() : null);
            return $t ? $t->format('c') : (string) $ruw;
        case 'true_false':
            return (bool) $ruw;
        case 'number':
        case 'range':
            return is_numeric($ruw) ? $ruw + 0 : (string) $ruw;
        case 'link':
            return is_array($ruw) ? (isset($ruw['url']) ? $ruw['url'] : '') : (string) $ruw;
        case 'post_object':
        case 'page_link':
        case 'relationship':
            $uit = array();
            foreach ((array) $ruw as $id) { $u = is_numeric($id) ? get_permalink((int) $id) : (string) $id; if ($u) { $uit[] = $u; } }
            return $uit;
        case 'taxonomy':
            $uit = array();
            foreach ((array) $ruw as $id) { $t = get_term((int) $id); if ($t && !is_wp_error($t)) { $uit[] = $t->name; } }
            return $uit;
        case 'user':
            $uit = array();
            foreach ((array) $ruw as $id) { $u = get_userdata((int) $id); if ($u) { $uit[] = $u->display_name; } }
            return $uit;
        case 'google_map':
            return is_array($ruw) && isset($ruw['address']) ? $ruw['address'] : '';
        case 'repeater':
        case 'flexible_content':
        case 'group':
            return ''; // een herhaalveld kies je als herhaalveld; een groep heeft geen eigen waarde
        default:
            return $ruw;
    }
}

/** De rijen van een herhaalveld van ACF: per rij de subvelden op naam, met schone waarden. ACF geeft ruwe rijen op sleutel (field_…). */
function hellogekko_schema_acf_rijen($veld, $ruw) {
    $rijen = array();
    $subs = isset($veld['sub_fields']) && is_array($veld['sub_fields']) ? $veld['sub_fields'] : array();
    foreach ((array) $ruw as $r) {
        if (!is_array($r)) { continue; }
        $rij = array();
        foreach ($subs as $sub) {
            $naam = isset($sub['name']) ? $sub['name'] : '';
            $sleutel = isset($sub['key']) ? $sub['key'] : '';
            if ($naam === '') { continue; }
            $w = array_key_exists($sleutel, $r) ? $r[$sleutel] : (array_key_exists($naam, $r) ? $r[$naam] : null);
            $rij[$naam] = hellogekko_schema_acf_schoon($sub, $w);
        }
        $rijen[] = $rij;
    }
    return $rijen;
}

/**
 * Een veld van ACF met zijn ruwe waarde. Eerst op de pagina (of de term) zelf; is het daar leeg, dan in de instellingen van de site:
 * een optiepagina van ACF, waar bedrijfsgegevens als het telefoonnummer en het adres meestal staan (sinds 1.4.1). $van: het nummer van
 * de pagina, een term, of niets voor een regel voor de hele site.
 */
function hellogekko_schema_acf_veld($naam, $van) {
    if ((string) $naam === '' || !function_exists('get_field_object')) { return null; }
    $gevuld = function ($veld) { return is_array($veld) && isset($veld['value']) && !hellogekko_schema_leeg($veld['value']) && $veld['value'] !== false; };
    $veld = $van ? get_field_object($naam, $van, false) : null;
    if ($gevuld($veld)) { return $veld; }
    $optie = get_field_object($naam, 'option', false);
    return $gevuld($optie) ? $optie : (is_array($veld) ? $veld : null);
}

/** Wat WooCommerce over een product weet (sinds 1.9): de sleutel en hoe het in het scherm heet. */
function hellogekko_schema_woo_lijst() {
    return array(
        'prijs' => 'Prijs (wat de klant nu betaalt)', 'gewone_prijs' => 'Gewone prijs (zonder actie)', 'actieprijs' => 'Actieprijs', 'actie_tot' => 'Actie geldig tot', 'valuta' => 'Valuta',
        'voorraad' => 'Voorraad (op voorraad, uitverkocht of nabestelling)', 'sku' => 'Artikelnummer (SKU)', 'ean' => 'EAN of GTIN', 'merk' => 'Merk',
        'beoordeling' => 'Gemiddelde beoordeling', 'aantal_reviews' => 'Aantal reviews', 'afbeeldingen' => 'Afbeeldingen (uitgelicht en galerij)',
    );
}

/** Wat er nu te kiezen is: de lijst hierboven als WooCommerce op de site aan staat, anders niets. */
function hellogekko_schema_woo_bronnen() {
    return function_exists('wc_get_product') ? hellogekko_schema_woo_lijst() : array();
}

/** Een bedrag zoals de winkel het toont (met of zonder btw, naar de instelling van de winkel), als getal met een punt. Leeg blijft leeg. */
function hellogekko_schema_woo_bedrag($product, $bedrag) {
    if ($bedrag === '' || $bedrag === null) { return ''; }
    $toon = function_exists('wc_get_price_to_display') ? wc_get_price_to_display($product, array('price' => $bedrag)) : $bedrag;
    return function_exists('wc_format_decimal') ? (string) wc_format_decimal($toon, function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 2) : (string) $toon;
}

/**
 * De waarde van één veld van WooCommerce voor een product (het object van WooCommerce). WooCommerce bewaart prijs, voorraad en
 * artikelnummer in verborgen velden; via het product zelf komen ze zoals de winkel ze toont. Wat er niet is blijft leeg, zodat het
 * veld uit de gegevens valt.
 */
function hellogekko_schema_woo_waarde($p, $waarde) {
    $variabel = method_exists($p, 'get_variation_regular_price') && $p->is_type('variable'); // een product met varianten: de laagste prijs
    switch ((string) $waarde) {
        case 'prijs': return hellogekko_schema_woo_bedrag($p, $p->get_price());
        case 'gewone_prijs': return hellogekko_schema_woo_bedrag($p, $variabel ? $p->get_variation_regular_price('min') : $p->get_regular_price());
        case 'actieprijs': return $p->is_on_sale() ? hellogekko_schema_woo_bedrag($p, $variabel ? $p->get_variation_sale_price('min') : $p->get_sale_price()) : '';
        case 'actie_tot': $tot = $p->is_on_sale() ? $p->get_date_on_sale_to() : null; return is_object($tot) && method_exists($tot, 'date') ? (string) $tot->date('Y-m-d') : '';
        case 'valuta': return function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : '';
        case 'voorraad':
            $stand = (string) $p->get_stock_status();
            return 'https://schema.org/' . ($stand === 'outofstock' ? 'OutOfStock' : ($stand === 'onbackorder' ? 'BackOrder' : 'InStock'));
        case 'sku': return (string) $p->get_sku();
        case 'ean': return method_exists($p, 'get_global_unique_id') ? (string) $p->get_global_unique_id() : ''; // WooCommerce 9.2 en nieuwer
        case 'merk':
            if (function_exists('taxonomy_exists') && taxonomy_exists('product_brand')) { $namen = wp_get_post_terms($p->get_id(), 'product_brand', array('fields' => 'names')); if (is_array($namen) && $namen) { return (string) reset($namen); } }
            foreach (array('merk', 'brand') as $eigenschap) { $w = trim((string) $p->get_attribute($eigenschap)); if ($w !== '') { return $w; } }
            return '';
        case 'beoordeling': return (int) $p->get_review_count() > 0 ? (string) $p->get_average_rating() : ''; // zonder reviews geen cijfer: een 0 is geen beoordeling
        case 'aantal_reviews': return (int) $p->get_review_count() > 0 ? (string) (int) $p->get_review_count() : '';
        case 'afbeeldingen':
            $uit = array();
            foreach (array_merge(array((int) $p->get_image_id()), array_map('intval', (array) $p->get_gallery_image_ids())) as $id) { $adres = $id ? wp_get_attachment_url($id) : ''; if ($adres && !in_array($adres, $uit, true)) { $uit[] = (string) $adres; } }
            return $uit;
    }
    return '';
}

// ───────────────────────────────── Vanaf hier: WordPress ─────────────────────────────────
if (!defined('ABSPATH')) { return; }

/** De regels zoals ze bewaard zijn. */
function hellogekko_schema_regels() {
    $regels = get_option('hellogekko_schema_regels', array());
    return is_array($regels) ? array_values($regels) : array();
}

/** Wat een pagina zelf kan leveren: de sleutel en hoe het in het scherm heet. */
function hellogekko_schema_wp_bronnen() {
    return array(
        'titel' => 'Titel', 'samenvatting' => 'Samenvatting', 'inhoud' => 'De hele tekst', 'url' => 'Adres van de pagina', 'datum' => 'Datum van plaatsen', 'gewijzigd' => 'Laatst gewijzigd',
        'afbeelding' => 'Uitgelichte afbeelding', 'auteur' => 'Naam van de auteur', 'auteur_url' => 'Pagina van de auteur', 'auteur_beeld' => 'Profielfoto van de auteur', 'auteur_bio' => 'Biografie van de auteur', 'tags' => 'Tags (namen)', 'categorieen' => 'Categorieën (namen)',
        'site_naam' => 'Naam van de site', 'site_url' => 'Adres van de site', 'site_logo' => 'Logo van de site', 'taal' => 'Taal van de site',
    );
}

/** Voor de pagina van een indeling (een categorie, een eigen indeling): de naam, de omschrijving, het adres en de velden van die term. */
function hellogekko_schema_haal_term($term) {
    $site = hellogekko_schema_haal(null);
    return function ($bron, $waarde, $rij) use ($term, $site) {
        $waarde = (string) $waarde;
        if ($bron === 'meta') { return $waarde !== '' ? get_term_meta($term->term_id, $waarde, true) : ''; }
        if ($bron === 'acf' || $bron === 'herhaal') {
            $veld = hellogekko_schema_acf_veld($waarde, $term);
            if (!$veld) { return $bron === 'herhaal' ? array() : ''; }
            return $bron === 'herhaal' ? hellogekko_schema_acf_rijen($veld, $veld['value']) : hellogekko_schema_acf_schoon($veld, $veld['value']);
        }
        if ($bron === 'wp') {
            if ($waarde === 'titel') { return $term->name; }
            if ($waarde === 'samenvatting' || $waarde === 'inhoud') { return wp_strip_all_tags(term_description($term)); }
            if ($waarde === 'url') { $adres = get_term_link($term); return is_wp_error($adres) ? '' : $adres; }
        }
        return call_user_func($site, $bron, $waarde, $rij); // vaste tekst, een keuze, een subveld en alles van de site
    };
}

/** De functie die voor één pagina (of voor de site, zonder pagina) de waarde van een veld ophaalt. */
function hellogekko_schema_haal($post) {
    if ($post instanceof WP_Term) { return hellogekko_schema_haal_term($post); }
    return function ($bron, $waarde, $rij) use ($post) {
        $waarde = (string) $waarde;
        switch ($bron) {
            case 'vast':
                return $waarde;
            case 'keuze':
                return $waarde === '' ? '' : 'https://schema.org/' . $waarde;
            case 'subveld':
                return is_array($rij) && isset($rij[$waarde]) ? $rij[$waarde] : '';
            case 'meta':
                return $post && $waarde !== '' ? get_post_meta($post->ID, $waarde, true) : '';
            case 'woo': // een veld van WooCommerce (sinds 1.9): alleen bij een product, en alleen als WooCommerce aan staat
                $product = ($post && function_exists('wc_get_product')) ? wc_get_product($post->ID) : null;
                return $product ? hellogekko_schema_woo_waarde($product, $waarde) : '';
            case 'acf':
            case 'herhaal':
                $veld = hellogekko_schema_acf_veld($waarde, $post ? $post->ID : null); // zonder pagina (een regel voor de hele site): alleen de instellingen van de site
                if (!$veld) { return $bron === 'herhaal' ? array() : ''; }
                return $bron === 'herhaal' ? hellogekko_schema_acf_rijen($veld, $veld['value']) : hellogekko_schema_acf_schoon($veld, $veld['value']);
            case 'wp':
                switch ($waarde) {
                    case 'site_naam': return get_bloginfo('name');
                    case 'site_url': return home_url('/');
                    case 'taal': return str_replace('_', '-', get_locale());
                    case 'site_logo':
                        $logo = get_theme_mod('custom_logo');
                        return $logo ? (string) wp_get_attachment_url((int) $logo) : (string) get_site_icon_url(512);
                }
                if (!$post) { return ''; }
                switch ($waarde) {
                    case 'titel': return get_the_title($post);
                    case 'samenvatting': return has_excerpt($post) ? get_the_excerpt($post) : wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 40, '…');
                    case 'inhoud': return wp_strip_all_tags(strip_shortcodes($post->post_content));
                    case 'url': return get_permalink($post);
                    case 'datum': return get_post_time('c', false, $post);
                    case 'gewijzigd': return get_post_modified_time('c', false, $post);
                    case 'afbeelding': return (string) get_the_post_thumbnail_url($post, 'full');
                    case 'auteur': return get_the_author_meta('display_name', $post->post_author);
                    case 'auteur_url': return get_author_posts_url($post->post_author);
                    case 'auteur_beeld': return $post->post_author ? (string) get_avatar_url($post->post_author, array('size' => 512)) : ''; // de profielfoto zoals WordPress hem toont (Gravatar, of een eigen foto via een plugin)
                    case 'auteur_bio': return get_the_author_meta('description', $post->post_author); // 'Biografische info' in het profiel van de gebruiker
                    case 'tags': $namen = wp_get_post_tags($post->ID, array('fields' => 'names')); return is_array($namen) ? $namen : array(); // een lijst: elke tag apart in de gegevens
                    case 'categorieen': $namen = wp_get_post_categories($post->ID, array('fields' => 'names')); return is_array($namen) ? $namen : array();
                }
                return '';
        }
        return '';
    };
}

/** Valt deze pagina onder deze regel? Een regel voor de hele site hoort niet bij één pagina. Een term valt alleen onder een regel voor zijn indeling. */
function hellogekko_schema_past($regel, $post) {
    $waar = isset($regel['waar']) && is_array($regel['waar']) ? $regel['waar'] : array();
    $soort = isset($waar['soort']) ? $waar['soort'] : '';
    $waarde = isset($waar['waarde']) ? (string) $waar['waarde'] : '';
    if ($post instanceof WP_Term) { return $soort === 'indeling' && !empty($waar['taxonomie']) && $waar['taxonomie'] === $post->taxonomy && ($waarde === '' || (int) $waarde === (int) $post->term_id); }
    if (!$post || $waarde === '' || $soort === 'indeling') { return false; }
    switch ($soort) {
        case 'posttype': return $post->post_type === $waarde;
        case 'pagina': return (int) $post->ID === (int) $waarde;
        case 'term': return !empty($waar['taxonomie']) && has_term((int) $waarde, $waar['taxonomie'], $post);
        case 'veld':
            $w = function_exists('get_field') ? get_field($waarde, $post->ID, false) : get_post_meta($post->ID, $waarde, true);
            return !hellogekko_schema_leeg($w) && $w !== '0' && $w !== 0 && $w !== false;
    }
    return false;
}

/** Wat er voor deze ene pagina anders is: { regel-id: { uit, waarden } }. */
function hellogekko_schema_afwijking($post) {
    $a = ($post instanceof WP_Post) ? get_post_meta($post->ID, '_hellogekko_gegevens', true) : array();
    return is_array($a) ? $a : array();
}

/**
 * Eén regel op één pagina: { blok, mist, uit }. Mist er iets wat verplicht is, dan tonen we het blok niet. uit: de regel is op deze pagina
 * uitgezet. $zonder: de afwijkingen van de pagina niet meetellen (om te laten zien wat de regel zelf oplevert).
 */
function hellogekko_schema_voor($regel, $post, $zonder = false) {
    $soort = isset($regel['soort']) ? $regel['soort'] : '';
    $id = isset($regel['id']) ? $regel['id'] : '';
    $afw = $zonder ? array() : hellogekko_schema_afwijking($post);
    $een = isset($afw[$id]) && is_array($afw[$id]) ? $afw[$id] : array();
    if (!empty($een['uit'])) { return array('blok' => null, 'mist' => array(), 'uit' => true); }
    $blok = hellogekko_schema_bouw($soort, isset($regel['velden']) ? $regel['velden'] : array(), hellogekko_schema_haal($post), null, isset($een['waarden']) && is_array($een['waarden']) ? $een['waarden'] : array());
    return array('blok' => $blok, 'mist' => hellogekko_schema_mist($blok, hellogekko_schema_google($soort)), 'uit' => false);
}

/** De blokken voor de pagina die nu getoond wordt: [ { regel, blok } ], alleen wat aan staat, past en compleet is. */
function hellogekko_schema_blokken() {
    static $uit = null;
    if ($uit !== null) { return $uit; }
    $uit = array();
    $post = is_singular() ? get_queried_object() : null;
    if ($post && !($post instanceof WP_Post)) { $post = null; }
    $term = (is_category() || is_tag() || is_tax()) ? get_queried_object() : null; // de pagina van een categorie of andere indeling zelf
    if ($term && !($term instanceof WP_Term)) { $term = null; }
    foreach (hellogekko_schema_regels() as $regel) {
        if (empty($regel['aan'])) { continue; }
        $site = isset($regel['waar']['soort']) && $regel['waar']['soort'] === 'site';
        if ($site ? !(is_front_page() || defined('WPSEO_VERSION')) : !hellogekko_schema_past($regel, $term ? $term : $post)) { continue; } // met Yoast staat het bedrijf op elke pagina, zonder alleen op de voorpagina
        $een = hellogekko_schema_voor($regel, $site ? (is_singular() ? $post : null) : ($term ? $term : $post));
        if ($een['blok'] && !$een['mist']) { $uit[] = array('regel' => $regel, 'blok' => $een['blok']); }
    }
    return $uit;
}

/**
 * Met Yoast: één geheel. Yoast stuurt zelf het artikel, de pagina en het bedrijf uit. Een regel van dezelfde familie vult dat blok aan
 * (wat de regel zegt wint); een andere soort komt er als eigen blok bij, gekoppeld aan de pagina. Zo staat er niets dubbel.
 */
add_filter('wpseo_schema_graph', function ($graaf) {
    $GLOBALS['hellogekko_schema_in_yoast'] = true;
    if (!is_array($graaf)) { return $graaf; }
    $heeft = function ($stuk, $soort) { $t = isset($stuk['@type']) ? (array) $stuk['@type'] : array(); return in_array($soort, $t, true); };
    $pagina_id = '';
    $is_pagina = function ($stuk) use ($heeft) { return $heeft($stuk, 'WebPage') || $heeft($stuk, 'CollectionPage'); }; // de pagina van een indeling heet bij Yoast CollectionPage
    foreach ($graaf as $stuk) { if (is_array($stuk) && $is_pagina($stuk) && isset($stuk['@id'])) { $pagina_id = $stuk['@id']; } }
    foreach (hellogekko_schema_blokken() as $een) {
        $blok = $een['blok']; $regel = $een['regel'];
        $familie = isset($regel['familie']) ? $regel['familie'] : '';
        $site = isset($regel['waar']['soort']) && $regel['waar']['soort'] === 'site';
        $doel = null;
        foreach ($graaf as $i => $stuk) {
            if (!is_array($stuk)) { continue; }
            if ($familie === 'Article' && ($heeft($stuk, 'Article') || $heeft($stuk, 'BlogPosting') || $heeft($stuk, 'NewsArticle'))) { $doel = $i; }
            if ($familie === 'WebPage' && $is_pagina($stuk)) { $doel = $i; }
            if ($familie === 'Organization' && $site && $heeft($stuk, 'Organization') && isset($stuk['@id']) && substr($stuk['@id'], -13) === '#organization') { $doel = $i; }
        }
        if ($doel !== null) {
            $soort = $blok['@type']; unset($blok['@type']);
            $graaf[$doel] = array_merge($graaf[$doel], $blok);
            $had = isset($graaf[$doel]['@type']) ? (array) $graaf[$doel]['@type'] : array('WebPage');
            if ($familie === 'WebPage') { $samen = array_values(array_unique(array_merge($had, array($soort)))); $graaf[$doel]['@type'] = count($samen) === 1 ? $samen[0] : $samen; } // wat Yoast zei blijft staan, de soort van de regel komt erbij
            elseif ($familie === 'Article') { $graaf[$doel]['@type'] = $soort; }
            elseif ($soort !== 'Organization') { $graaf[$doel]['@type'] = array('Organization', $soort); }
        } else {
            $blok['@id'] = ($pagina_id && !$site ? preg_replace('/#.*$/', '', $pagina_id) : home_url('/')) . '#/schema/hellogekko/' . (isset($regel['id']) ? $regel['id'] : 'regel'); // het bedrijf heeft op elke pagina hetzelfde adres
            if ($pagina_id && !isset($blok['mainEntityOfPage']) && !$site) { $blok['mainEntityOfPage'] = array('@id' => $pagina_id); }
            $graaf[] = $blok;
        }
    }
    return $graaf;
}, 20);

/** Zonder Yoast (of als Yoast op deze pagina niets uitstuurt): een eigen blok in de kop van de pagina. */
add_action('wp_head', function () {
    if (!empty($GLOBALS['hellogekko_schema_in_yoast'])) { return; }
    $blokken = array();
    foreach (hellogekko_schema_blokken() as $een) { $blokken[] = $een['blok']; }
    if (!$blokken) { return; }
    echo "\n<script type=\"application/ld+json\" class=\"hellogekko-gegevens\">" . wp_json_encode(array('@context' => 'https://schema.org', '@graph' => $blokken), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
}, 99);

/**
 * WooCommerce stuurt bij een product zelf ook gegevens uit (sinds 1.9). Maakt een regel van ons voor dit product een blok Product, dan
 * laat WooCommerce het zijne weg: anders staat het product er twee keer, met kans op twee prijzen. Zonder zo'n regel verandert er niets.
 */
add_filter('woocommerce_structured_data_product', function ($gegevens, $product = null) {
    if (!is_singular('product') || !is_object($product) || !method_exists($product, 'get_id') || (int) $product->get_id() !== (int) get_queried_object_id()) { return $gegevens; }
    foreach (hellogekko_schema_blokken() as $een) {
        foreach ((array) (isset($een['blok']['@type']) ? $een['blok']['@type'] : array()) as $soort) {
            if ($soort === 'Product' || (function_exists('hellogekko_schema_keten') && in_array('Product', hellogekko_schema_keten($soort), true))) { return array(); }
        }
    }
    return $gegevens;
}, 99, 2);
