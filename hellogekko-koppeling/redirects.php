<?php
/**
 * Redirects en pagina's die niet bestaan (sinds 2.0).
 *
 * 1. De plugin telt welke adressen bezoekers opvragen die niet bestaan: alleen het pad, hoe vaak en op welke dag. Geen IP-adres, geen
 *    bezoeker, geen cookie. Wat robots proberen telt niet mee. Hooguit tweehonderd adressen, dertig dagen.
 * 2. HelloAI stelt bij zo'n adres een doorverwijzing voor. Na een ja van een mens zet de plugin hem. Heeft de site al een plek voor
 *    redirects, dan komt hij daar: bij de plugin Redirection in een eigen groep HelloGekko. Bij Yoast Premium en Rank Math kan de plugin
 *    dat niet zelf; dan zegt het antwoord dat je hem daar zet. Zonder zo'n plugin houdt deze plugin een eigen kleine lijst bij.
 * Alleen binnen de eigen site, nooit de voorpagina, nooit een adres waar een pagina staat, en elke redirect kan weer weg.
 */
if (!defined('ABSPATH') && !defined('HELLOGEKKO_SCHEMA_TEST')) { exit; }

if (!defined('HELLOGEKKO_404_MAX')) { define('HELLOGEKKO_404_MAX', 200); define('HELLOGEKKO_404_DAGEN', 30); define('HELLOGEKKO_REDIRECT_MAX', 500); }

/**
 * Een adres als pad binnen de site: begint met /, kleine letters, zonder vraagteken of hekje en zonder schuine streep aan het eind.
 * Een volledig adres mag alleen van deze site zijn; staat WordPress in een map, dan valt die map eraf. Leeg als het geen pad van de site is.
 */
function hellogekko_pad_schoon($adres, $site = '') {
    $adres = trim((string) $adres);
    if ($adres === '' || preg_match('/[\x00-\x20\x7F"<>\\\\]/', $adres)) { return ''; }
    $map = $site !== '' ? rtrim((string) parse_url((string) $site, PHP_URL_PATH), '/') : '';
    if (preg_match('#^https?://#i', $adres)) {
        $host = parse_url($adres, PHP_URL_HOST); $eigen = $site !== '' ? parse_url((string) $site, PHP_URL_HOST) : '';
        if (!$host || !$eigen || strtolower($host) !== strtolower($eigen)) { return ''; }
        $pad = (string) parse_url($adres, PHP_URL_PATH);
        if ($map !== '') { if (stripos($pad . '/', $map . '/') !== 0) { return ''; } $pad = substr($pad, strlen($map)); }
        $adres = $pad === '' ? '/' : $pad;
    }
    if ($adres[0] !== '/' || (isset($adres[1]) && $adres[1] === '/')) { return ''; } // geen pad, of een adres van een andere site zonder http ervoor
    $pad = preg_replace('#/{2,}#', '/', (string) preg_replace('/[?#].*$/', '', $adres));
    $pad = strtolower($pad === '/' ? '/' : rtrim($pad, '/'));
    return strlen($pad) > 200 ? '' : $pad;
}

/** Telt deze aanvraag mee als pagina die niet bestaat? Alleen een pad dat een pagina kan zijn, opgevraagd door wat eruitziet als een browser. */
function hellogekko_404_telt($pad, $agent) {
    $pad = (string) $pad; $agent = (string) $agent;
    if ($pad === '' || $pad === '/') { return false; }
    if (preg_match('#\.(php\d?|aspx?|jsp|cgi|env|git|sql|bak|old|zip|gz|tar|rar|ini|log|ya?ml|json|xml|txt|js|css|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|eot|mp4)$#', $pad)) { return false; } // een bestand, of wat een robot probeert
    if (strpos($pad, '/.') !== false || preg_match('#^/(wp-|cgi-bin|phpmyadmin|vendor)#', $pad) || preg_match('#^/(admin|administrator|xmlrpc|backup|feed|login)(/|$)#', $pad)) { return false; }
    if ($agent === '' || !preg_match('#^Mozilla/#', $agent)) { return false; } // elke gewone browser begint zo
    return !preg_match('/bot|crawl|spider|slurp|scan|headless|monitor|check|preview|fetch|facebookexternalhit|lighthouse|pingdom|uptime/i', $agent);
}

/** De lijst met één aanvraag erbij: [ pad => [ n, eerst, laatst ] ]. Wat dertig dagen niet gezien is valt eraf; is de lijst vol, dan gaat het minst gevraagde adres eruit. */
function hellogekko_404_tel($lijst, $pad, $vandaag) {
    $lijst = is_array($lijst) ? $lijst : array();
    $grens = gmdate('Y-m-d', strtotime($vandaag . ' 00:00:00 UTC') - HELLOGEKKO_404_DAGEN * 86400);
    foreach ($lijst as $p => $r) { if (!is_array($r) || empty($r['laatst']) || $r['laatst'] < $grens) { unset($lijst[$p]); } }
    if (isset($lijst[$pad])) { $lijst[$pad]['n'] = (int) $lijst[$pad]['n'] + 1; $lijst[$pad]['laatst'] = $vandaag; return $lijst; }
    if (count($lijst) >= HELLOGEKKO_404_MAX) {
        $weg = null;
        foreach ($lijst as $p => $r) { if ($weg === null || $r['n'] < $lijst[$weg]['n'] || ($r['n'] === $lijst[$weg]['n'] && $r['laatst'] < $lijst[$weg]['laatst'])) { $weg = $p; } }
        unset($lijst[$weg]);
    }
    $lijst[$pad] = array('n' => 1, 'eerst' => $vandaag, 'laatst' => $vandaag);
    return $lijst;
}

/** Mag deze redirect erbij? Leeg = ja; anders de reden in gewone woorden. $lijst is wat er al staat: [ van => [ naar, … ] ]. */
function hellogekko_redirect_mag($van, $naar, $lijst) {
    $lijst = is_array($lijst) ? $lijst : array();
    if ($van === '') { return 'Geef het oude adres als pad op deze site, bijvoorbeeld /oude-pagina.'; }
    if ($van === '/') { return 'De voorpagina kan niet worden doorgestuurd.'; }
    if ($naar === '') { return 'Geef het nieuwe adres: een pagina van deze site.'; }
    if ($van === $naar) { return 'Het oude en het nieuwe adres zijn hetzelfde.'; }
    if (preg_match('#^/(wp-admin|wp-login\.php|wp-json|wp-content|wp-includes)(/|$)#', $van)) { return 'Dit adres hoort bij WordPress zelf en kan niet worden doorgestuurd.'; }
    if (isset($lijst[$naar])) { return 'Het nieuwe adres wordt zelf al doorgestuurd. Kies de pagina waar de bezoeker uiteindelijk moet uitkomen.'; }
    foreach ($lijst as $v => $r) { if ($v !== $van && isset($r['naar']) && $r['naar'] === $van) { return 'Er wijst al een redirect naar dit adres (' . $v . '). Pas die eerst aan, anders ontstaat er een omweg.'; } }
    if (!isset($lijst[$van]) && count($lijst) >= HELLOGEKKO_REDIRECT_MAX) { return 'De lijst met redirects is vol.'; }
    return '';
}

/** De pagina's die niet bestaan, de meest gevraagde eerst, voor HelloAI en het scherm: [ { pad, aantal, sinds, laatst } ]. Wat al doorgestuurd wordt staat er niet bij. */
function hellogekko_404_overzicht($lijst, $redirects, $max = 50) {
    $uit = array();
    foreach (is_array($lijst) ? $lijst : array() as $pad => $r) { if (is_array($r) && !isset($redirects[$pad])) { $uit[] = array('pad' => (string) $pad, 'aantal' => (int) $r['n'], 'sinds' => (string) $r['eerst'], 'laatst' => (string) $r['laatst']); } }
    usort($uit, function ($a, $b) { return $b['aantal'] === $a['aantal'] ? strcmp($b['laatst'], $a['laatst']) : $b['aantal'] - $a['aantal']; });
    return array_slice($uit, 0, $max);
}

// ───────────────────────────────── Vanaf hier: WordPress ─────────────────────────
if (!defined('ABSPATH')) { return; }

function hellogekko_redirect_lijst() { $l = get_option('hellogekko_redirects', array()); return is_array($l) ? $l : array(); }

/** Waar deze site zijn redirects bewaart: in een plugin die dat al doet, of anders in de eigen lijst van deze plugin. */
function hellogekko_redirect_waar() {
    if (class_exists('Red_Item') && class_exists('Red_Group')) { return 'redirection'; }
    if (defined('WPSEO_PREMIUM_VERSION') || class_exists('WPSEO_Redirect_Manager')) { return 'yoast-premium'; }
    if (class_exists('RankMath') && class_exists('RankMath\\Helper') && \RankMath\Helper::is_module_active('redirections')) { return 'rank-math'; }
    return 'eigen';
}
function hellogekko_redirect_plek($waar) {
    $namen = array('redirection' => 'de plugin Redirection', 'yoast-premium' => 'Yoast SEO Premium', 'rank-math' => 'Rank Math', 'eigen' => 'de lijst van HelloWordPress');
    return isset($namen[$waar]) ? $namen[$waar] : $namen['eigen'];
}

/** Het pad van de aanvraag binnen de site (zonder de map waarin WordPress staat). */
function hellogekko_pad_verzoek() {
    $pad = isset($_SERVER['REQUEST_URI']) ? (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
    $map = rtrim((string) parse_url(home_url('/'), PHP_URL_PATH), '/');
    if ($map !== '') { if (stripos($pad . '/', $map . '/') !== 0) { return ''; } $pad = substr($pad, strlen($map)); }
    return hellogekko_pad_schoon($pad === '' ? '/' : $pad);
}

/** De eigen lijst: een adres dat erin staat gaat door naar zijn nieuwe adres. Vroeg in de rij, voor de pagina getekend wordt. */
add_action('template_redirect', function () {
    $lijst = hellogekko_redirect_lijst(); if (!$lijst) { return; }
    $pad = hellogekko_pad_verzoek();
    if ($pad === '' || !isset($lijst[$pad]) || !is_array($lijst[$pad]) || (isset($lijst[$pad]['waar']) && $lijst[$pad]['waar'] !== 'eigen') || empty($lijst[$pad]['naar'])) { return; }
    wp_safe_redirect(home_url($lijst[$pad]['naar'] === '/' ? '/' : user_trailingslashit($lijst[$pad]['naar'])), 301, 'HelloWordPress');
    exit;
}, 1);

/** Tellen wat niet bestaat. Laat in de rij: WordPress en andere plugins hebben dan hun eigen doorverwijzingen al gedaan. */
add_action('template_redirect', function () {
    if (!is_404() || is_user_logged_in() || !isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'GET') { return; }
    $pad = hellogekko_pad_verzoek();
    if (!hellogekko_404_telt($pad, isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '')) { return; }
    update_option('hellogekko_404', hellogekko_404_tel(get_option('hellogekko_404', array()), $pad, gmdate('Y-m-d')), false);
}, 9998);

/** Een redirect zetten. Geeft [ 'van', 'naar', 'waar' ] of een WP_Error met de reden. */
function hellogekko_redirect_zet($van, $naar, $door) {
    $lijst = hellogekko_redirect_lijst();
    $fout = hellogekko_redirect_mag($van, $naar, $lijst);
    if ($fout !== '') { return new WP_Error('hellogekko_redirect', $fout, array('status' => 400)); }
    if (url_to_postid(home_url($van)) > 0) { return new WP_Error('hellogekko_redirect_bestaat', 'Op dit adres staat een pagina die bestaat. Haal die eerst weg of geef hem een ander adres.', array('status' => 409)); }
    $waar = hellogekko_redirect_waar(); $id = 0;
    if ($waar === 'yoast-premium' || $waar === 'rank-math') { return new WP_Error('hellogekko_redirect_elders', 'Deze site beheert zijn redirects in ' . hellogekko_redirect_plek($waar) . '. Zet hem daar: van ' . $van . ' naar ' . $naar . '.', array('status' => 409)); }
    if ($waar === 'redirection') {
        if (isset($lijst[$van]['id'])) { $oud = Red_Item::get_by_id((int) $lijst[$van]['id']); if ($oud) { $oud->delete(); } } // een nieuw doel voor hetzelfde adres: de vorige weg
        $groep = 0;
        foreach ((array) Red_Group::get_all() as $g) { if (is_array($g) && isset($g['name'], $g['id']) && $g['name'] === 'HelloGekko') { $groep = (int) $g['id']; } }
        if (!$groep) { $nieuw = Red_Group::create('HelloGekko', 1); $groep = is_object($nieuw) && method_exists($nieuw, 'get_id') ? (int) $nieuw->get_id() : 0; }
        if (!$groep) { return new WP_Error('hellogekko_redirect', 'De plugin Redirection is nog niet ingericht op deze site. Rond daar eerst de installatie af.', array('status' => 409)); }
        $map = rtrim((string) parse_url(home_url('/'), PHP_URL_PATH), '/'); // Redirection rekent vanaf het domein: staat WordPress in een map, dan hoort die map erbij
        $item = Red_Item::create(array('url' => $map . $van, 'action_data' => array('url' => $map . ($naar === '/' ? '/' : user_trailingslashit($naar))), 'action_type' => 'url', 'action_code' => 301, 'match_type' => 'url', 'group_id' => $groep));
        if (is_wp_error($item) || !is_object($item)) { return new WP_Error('hellogekko_redirect', 'Redirection nam de redirect niet aan' . (is_wp_error($item) ? ': ' . $item->get_error_message() : '.'), array('status' => 400)); }
        $id = (int) $item->get_id();
    }
    $lijst[$van] = array('naar' => $naar, 'op' => gmdate('Y-m-d'), 'door' => sanitize_text_field((string) $door), 'waar' => $waar, 'id' => $id);
    update_option('hellogekko_redirects', $lijst);
    $n = get_option('hellogekko_404', array()); if (is_array($n) && isset($n[$van])) { unset($n[$van]); update_option('hellogekko_404', $n, false); }
    return array('van' => $van, 'naar' => $naar, 'waar' => $waar);
}

/** Een redirect weghalen die via HelloAI is gezet. */
function hellogekko_redirect_weg($van) {
    $lijst = hellogekko_redirect_lijst();
    if (!isset($lijst[$van])) { return new WP_Error('hellogekko_redirect_onbekend', 'Deze redirect is niet via HelloGekko gezet, of hij is al weg.', array('status' => 404)); }
    if (isset($lijst[$van]['waar']) && $lijst[$van]['waar'] === 'redirection' && class_exists('Red_Item')) { $item = Red_Item::get_by_id((int) $lijst[$van]['id']); if ($item) { $item->delete(); } }
    unset($lijst[$van]);
    update_option('hellogekko_redirects', $lijst);
    return array('weg' => $van);
}

add_action('rest_api_init', function () {
    $mag = function () { return current_user_can('manage_options'); };
    register_rest_route('hellogekko/v1', '/redirects', array(
        array('methods' => 'GET', 'permission_callback' => $mag, 'callback' => function () {
            $lijst = hellogekko_redirect_lijst(); $waar = hellogekko_redirect_waar(); $uit = array();
            foreach ($lijst as $van => $r) { $uit[] = array('van' => (string) $van, 'naar' => (string) $r['naar'], 'op' => (string) $r['op'], 'door' => (string) $r['door'], 'waar' => isset($r['waar']) ? (string) $r['waar'] : 'eigen'); }
            return array('waar' => $waar, 'plek' => hellogekko_redirect_plek($waar), 'kan' => $waar === 'eigen' || $waar === 'redirection', 'lijst' => $uit, 'nietgevonden' => hellogekko_404_overzicht(get_option('hellogekko_404', array()), $lijst));
        }),
        array('methods' => 'POST', 'permission_callback' => $mag, 'callback' => function ($verzoek) {
            $site = home_url('/'); $van = hellogekko_pad_schoon($verzoek->get_param('van'), $site);
            if ($verzoek->get_param('weg')) { return hellogekko_redirect_weg($van); }
            return hellogekko_redirect_zet($van, hellogekko_pad_schoon($verzoek->get_param('naar'), $site), (string) $verzoek->get_param('door'));
        }),
    ));
});

/** Het scherm Redirects onder HelloGekko: wat er via HelloGekko is gezet (met Haal weg) en de pagina's die niet bestaan waar bezoekers op komen. */
function hellogekko_redirect_scherm() {
    $lijst = hellogekko_redirect_lijst(); $waar = hellogekko_redirect_waar();
    $melding = get_transient('hellogekko_redirect_melding'); delete_transient('hellogekko_redirect_melding');
    echo '<div class="wrap"><h1>Redirects</h1>';
    if ($melding) { echo '<div class="notice notice-success inline"><p>' . esc_html($melding) . '</p></div>'; }
    echo '<p>HelloGekko stelt een redirect voor als bezoekers op een adres komen dat niet bestaat. Hij komt er pas na akkoord van iemand bij HelloGekko. Op deze site staan redirects in ' . esc_html(hellogekko_redirect_plek($waar)) . '.</p>';
    echo '<h2>Gezet via HelloGekko</h2>';
    if (!$lijst) { echo '<p>Nog geen.</p>'; }
    else {
        echo '<table class="widefat striped" style="max-width: 900px"><thead><tr><th>Van</th><th>Naar</th><th>Sinds</th><th></th></tr></thead><tbody>';
        foreach ($lijst as $van => $r) {
            echo '<tr><td><code>' . esc_html($van) . '</code></td><td><code>' . esc_html((string) $r['naar']) . '</code></td><td>' . esc_html((string) $r['op']) . '</td><td><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="hellogekko_redirect_weg"><input type="hidden" name="van" value="' . esc_attr($van) . '">' . wp_nonce_field('hellogekko_redirect_weg', '_wpnonce', true, false) . '<button type="submit" class="button-link-delete">Haal weg</button></form></td></tr>';
        }
        echo '</tbody></table>';
    }
    $niet = hellogekko_404_overzicht(get_option('hellogekko_404', array()), $lijst, 25);
    echo '<h2>Pagina’s die niet bestaan</h2><p class="description">Adressen die bezoekers opvroegen en die niet bestaan. Alleen het adres, hoe vaak en wanneer; geen gegevens van de bezoeker. Wat robots proberen telt niet mee.</p>';
    if (!$niet) { echo '<p>Nog niets gezien.</p>'; }
    else {
        echo '<table class="widefat striped" style="max-width: 900px"><thead><tr><th>Adres</th><th>Hoe vaak</th><th>Sinds</th><th>Het laatst</th></tr></thead><tbody>';
        foreach ($niet as $r) { echo '<tr><td><code>' . esc_html($r['pad']) . '</code></td><td>' . (int) $r['aantal'] . '</td><td>' . esc_html($r['sinds']) . '</td><td>' . esc_html($r['laatst']) . '</td></tr>'; }
        echo '</tbody></table>';
    }
    echo '</div>';
}

add_action('admin_menu', function () {
    add_submenu_page('hellogekko', 'Redirects', 'Redirects', 'manage_options', 'hellogekko-redirects', 'hellogekko_redirect_scherm');
}, 21);

add_action('admin_post_hellogekko_redirect_weg', function () {
    if (!current_user_can('manage_options')) { wp_die('Je mag de redirects van deze site niet wijzigen.'); }
    check_admin_referer('hellogekko_redirect_weg');
    $van = hellogekko_pad_schoon(isset($_POST['van']) ? wp_unslash($_POST['van']) : '');
    $uit = hellogekko_redirect_weg($van);
    set_transient('hellogekko_redirect_melding', is_wp_error($uit) ? $uit->get_error_message() : 'De redirect van ' . $van . ' is weg.', 60);
    wp_safe_redirect(admin_url('admin.php?page=hellogekko-redirects'));
    exit;
});
