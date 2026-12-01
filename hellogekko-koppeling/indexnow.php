<?php
/**
 * IndexNow (sinds 1.9): een pagina die geplaatst of bijgewerkt wordt direct doorgeven aan de zoekmachines die IndexNow lezen (Bing,
 * Yandex, Seznam, Naver en een paar kleinere). Google doet niet mee: daar blijft de sitemap de weg.
 *
 * Het staat uit tot iemand het aanzet (HelloGekko, Instellingen). Aan betekent: de site krijgt een sleutel, het adres /<sleutel>.txt geeft
 * die sleutel terug (zo weet de zoekmachine dat de melding van deze site komt), en bij plaatsen of bijwerken gaat het adres van de pagina
 * naar api.indexnow.org. Er wordt geen bestand op de site gezet en er verandert niets aan WordPress zelf.
 */
if (!defined('ABSPATH') && !defined('HELLOGEKKO_SCHEMA_TEST')) { exit; }

/** Een sleutel zoals IndexNow hem vraagt: 8 tot 128 tekens, letters, cijfers en streepjes. */
function hellogekko_indexnow_sleutel_goed($sleutel) {
    return is_string($sleutel) && preg_match('/^[A-Za-z0-9-]{8,128}$/', $sleutel) === 1;
}

/** Vraagt dit adres om het bestand met de sleutel? Het staat in de map van de site: /<sleutel>.txt, of /map/<sleutel>.txt als WordPress in een map staat. */
function hellogekko_indexnow_is_sleutelpad($pad_verzoek, $pad_site, $sleutel) {
    if (!hellogekko_indexnow_sleutel_goed($sleutel)) { return false; }
    return (string) $pad_verzoek === rtrim((string) $pad_site, '/') . '/' . $sleutel . '.txt';
}

/** Het bericht voor IndexNow: de host, de sleutel, waar de sleutel staat en de adressen. Alleen adressen van deze site, elk één keer; zonder adres geen bericht. */
function hellogekko_indexnow_bericht($site, $sleutel, $adressen) {
    $host = parse_url((string) $site, PHP_URL_HOST);
    if (!$host || !hellogekko_indexnow_sleutel_goed($sleutel)) { return null; }
    $lijst = array();
    foreach ((array) $adressen as $a) {
        $a = (string) $a;
        if ($a !== '' && parse_url($a, PHP_URL_HOST) === $host && !in_array($a, $lijst, true)) { $lijst[] = $a; }
    }
    if (!$lijst) { return null; }
    return array('host' => $host, 'key' => $sleutel, 'keyLocation' => rtrim((string) $site, '/') . '/' . $sleutel . '.txt', 'urlList' => array_slice($lijst, 0, 10000));
}

// ───────────────────────────────── Vanaf hier: WordPress ─────────────────────────
if (!defined('ABSPATH')) { return; }

/** De sleutel van deze site. Bestaat hij nog niet, dan wordt hij hier gemaakt (alleen als IndexNow aan staat). */
function hellogekko_indexnow_sleutel($maak = false) {
    $sleutel = get_option('hellogekko_indexnow_sleutel', '');
    if (hellogekko_indexnow_sleutel_goed($sleutel)) { return $sleutel; }
    if (!$maak) { return ''; }
    $sleutel = bin2hex(random_bytes(16));
    update_option('hellogekko_indexnow_sleutel', $sleutel, false);
    return $sleutel;
}

/** Het adres /<sleutel>.txt: de sleutel als platte tekst. Alleen als IndexNow aan staat en precies dat adres gevraagd wordt; al het andere loopt gewoon door. */
add_action('init', function () {
    if (!function_exists('hellogekko_koppeling_optie') || !hellogekko_koppeling_optie('indexnow')) { return; }
    $pad = isset($_SERVER['REQUEST_URI']) ? (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
    if (substr($pad, -4) !== '.txt') { return; }
    $sleutel = hellogekko_indexnow_sleutel();
    if (!hellogekko_indexnow_is_sleutelpad($pad, (string) parse_url(home_url('/'), PHP_URL_PATH), $sleutel)) { return; }
    status_header(200);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex');
    echo $sleutel;
    exit;
}, 0);

/** Mag deze pagina doorgegeven worden? Alleen wat een bezoeker en een zoekmachine ook mogen zien. */
function hellogekko_indexnow_mag($post) {
    if (!($post instanceof WP_Post) || $post->post_status !== 'publish' || $post->post_password !== '') { return false; }
    if (wp_is_post_revision($post) || wp_is_post_autosave($post) || !is_post_type_viewable($post->post_type)) { return false; }
    if (!get_option('blog_public')) { return false; } // 'Zoekmachines ontmoedigen deze site te indexeren' staat aan
    if (function_exists('wp_get_environment_type') && wp_get_environment_type() !== 'production') { return false; } // een proefsite meldt niets
    if ((string) get_post_meta($post->ID, '_yoast_wpseo_meta-robots-noindex', true) === '1') { return false; } // in Yoast op 'niet indexeren' gezet
    return true;
}

/**
 * Bij plaatsen of bijwerken: het adres onthouden en aan het eind van de aanvraag één bericht sturen. Dezelfde pagina gaat hooguit één
 * keer per tien minuten: een editor bewaart vaak meer keren achter elkaar. Het bericht wacht niet op antwoord, dus bewaren wordt niet trager.
 */
add_action('transition_post_status', function ($nieuw, $oud, $post) {
    if ($nieuw !== 'publish' || !function_exists('hellogekko_koppeling_optie') || !hellogekko_koppeling_optie('indexnow') || !hellogekko_indexnow_mag($post)) { return; }
    if (get_transient('hellogekko_indexnow_' . $post->ID)) { return; }
    set_transient('hellogekko_indexnow_' . $post->ID, 1, 10 * MINUTE_IN_SECONDS);
    $adres = get_permalink($post);
    if (!$adres) { return; }
    if (empty($GLOBALS['hellogekko_indexnow_wacht'])) { $GLOBALS['hellogekko_indexnow_wacht'] = array(); add_action('shutdown', 'hellogekko_indexnow_stuur'); }
    $GLOBALS['hellogekko_indexnow_wacht'][] = $adres;
}, 10, 3);

function hellogekko_indexnow_stuur() {
    $adressen = isset($GLOBALS['hellogekko_indexnow_wacht']) ? (array) $GLOBALS['hellogekko_indexnow_wacht'] : array();
    $GLOBALS['hellogekko_indexnow_wacht'] = array();
    $bericht = hellogekko_indexnow_bericht(home_url('/'), hellogekko_indexnow_sleutel(true), $adressen);
    if (!$bericht) { return; }
    wp_remote_post('https://api.indexnow.org/indexnow', array('timeout' => 5, 'blocking' => false, 'headers' => array('Content-Type' => 'application/json; charset=utf-8'), 'body' => wp_json_encode($bericht)));
    update_option('hellogekko_indexnow_laatst', array('op' => time(), 'aantal' => count($bericht['urlList']), 'adres' => $bericht['urlList'][0]), false);
}
