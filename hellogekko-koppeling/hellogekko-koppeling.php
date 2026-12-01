<?php
/**
 * Plugin Name: HelloWordPress
 * Plugin URI: https://hellogekko.nl
 * Description: De plugin van HelloGekko die ook je WordPress-website verder brengt dan verwacht. HelloGekko houdt hiermee je vindbaarheid en je teksten bij: titels en omschrijvingen voor Google, verbeteringen in de tekst en gegevens voor zoekmachines. Er verandert pas iets na akkoord van iemand bij HelloGekko, en elke wijziging kan terug.
 * Version: 2.2.0
 * Author: HelloGekko
 * Author URI: https://hellogekko.nl
 * Update URI: https://github.com/HelloGekko/HelloWordPress
 * License: GPL-2.0-or-later
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) { exit; }

define('HELLOGEKKO_KOPPELING_VERSIE', '2.2.0');

// Structured data (sinds 1.3): de regels en het bouwen in schema.php, het scherm in WordPress en de adressen in schema-beheer.php.
// Ontbreekt een van de twee (een pakket dat niet heel aankwam), dan laden we ze niet: de rest van de plugin en de site blijven werken.
if (is_readable(__DIR__ . '/schema.php') && is_readable(__DIR__ . '/schema-beheer.php')) {
    require_once __DIR__ . '/schema.php';
    require_once __DIR__ . '/schema-beheer.php';
}
if (is_readable(__DIR__ . '/functies.php')) { require_once __DIR__ . '/functies.php'; } // sinds 1.8: één register van wat de plugin kan, ook in de lijst van WordPress zelf (abilities)
if (is_readable(__DIR__ . '/bewerken.php')) { require_once __DIR__ . '/bewerken.php'; } // sinds 1.6: tekst op een pagina lezen en aanpassen op zijn plek
if (is_readable(__DIR__ . '/indexnow.php')) { require_once __DIR__ . '/indexnow.php'; } // sinds 1.9: een nieuwe of gewijzigde pagina direct doorgeven aan zoekmachines; staat uit tot iemand het aanzet
if (is_readable(__DIR__ . '/redirects.php')) { require_once __DIR__ . '/redirects.php'; } // sinds 2.0: tellen welke adressen niet bestaan, en een redirect zetten na een ja in HelloAI
if (is_readable(__DIR__ . '/updates.php')) { require_once __DIR__ . '/updates.php'; } // sinds 2.1: melden welke updates er klaarstaan; alleen lezen
if (is_readable(__DIR__ . '/markdown.php')) { require_once __DIR__ . '/markdown.php'; } // sinds 1.9: een pagina als kale tekst voor een AI die daarom vraagt; staat uit tot iemand het aanzet

/** De twee schakelaars van 1.9: IndexNow en een pagina als kale tekst voor AI. Beide staan uit tot iemand ze aanzet. */
function hellogekko_koppeling_optie($naam) {
    $o = get_option('hellogekko_koppeling_opties', array());
    return is_array($o) && !empty($o[$naam]);
}

/** Het scherm Instellingen onder HelloGekko: de twee schakelaars, met wat ze doen en wat er het laatst is doorgegeven. */
function hellogekko_koppeling_instellingen() {
    $indexnow = hellogekko_koppeling_optie('indexnow'); $markdown = hellogekko_koppeling_optie('markdown');
    $bewaard = get_transient('hellogekko_instellingen_bewaard'); delete_transient('hellogekko_instellingen_bewaard');
    echo '<div class="wrap"><h1>Instellingen van HelloWordPress</h1>';
    if ($bewaard) { echo '<div class="notice notice-success inline"><p>Bewaard.</p></div>'; }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="hellogekko_instellingen">' . wp_nonce_field('hellogekko_instellingen', '_wpnonce', true, false);
    echo '<table class="form-table" role="presentation"><tr><th scope="row">Zoekmachines</th><td><label><input type="checkbox" name="indexnow" id="hellogekko-indexnow" value="1"' . checked($indexnow, true, false) . '> Geef een nieuwe of gewijzigde pagina direct door (IndexNow)</label>';
    echo '<p class="description">Bing, Yandex en een paar kleinere zoekmachines horen het meteen als een pagina geplaatst of bijgewerkt wordt. Google doet hier niet aan mee; daar blijft de sitemap de weg.</p>';
    if ($indexnow && function_exists('hellogekko_indexnow_sleutel')) {
        $sleutel = hellogekko_indexnow_sleutel(true); $laatst = get_option('hellogekko_indexnow_laatst', array());
        echo '<p class="description">De sleutel van deze site staat op <a href="' . esc_url(home_url('/' . $sleutel . '.txt')) . '" target="_blank" rel="noopener">' . esc_html(home_url('/' . $sleutel . '.txt')) . '</a>. Opent dat adres niet met de sleutel als tekst, dan komt de melding niet aan.</p>';
        echo '<p class="description">' . (is_array($laatst) && !empty($laatst['op']) ? 'Laatst doorgegeven op ' . esc_html(wp_date('j F Y \o\m H:i', (int) $laatst['op'])) . ': ' . esc_html((string) $laatst['adres']) . '.' : 'Er is nog niets doorgegeven.') . '</p>';
    }
    echo '</td></tr><tr><th scope="row">AI-assistenten</th><td><label><input type="checkbox" name="markdown" id="hellogekko-markdown" value="1"' . checked($markdown, true, false) . '> Geef een pagina als kale tekst als een AI daarom vraagt</label>';
    echo '<p class="description">Vraagt een AI-assistent uitdrukkelijk om markdown, dan krijgt hij de titel en de tekst van de pagina zonder menu en opmaak. Een bezoeker merkt hier niets van.</p></td></tr></table>';
    submit_button('Bewaar');
    echo '</form></div>';
}

add_action('admin_post_hellogekko_instellingen', function () {
    if (!current_user_can('manage_options')) { wp_die('Je mag de instellingen van deze site niet wijzigen.'); }
    check_admin_referer('hellogekko_instellingen');
    update_option('hellogekko_koppeling_opties', array('indexnow' => !empty($_POST['indexnow']), 'markdown' => !empty($_POST['markdown'])));
    if (!empty($_POST['indexnow']) && function_exists('hellogekko_indexnow_sleutel')) { hellogekko_indexnow_sleutel(true); } // de sleutel staat er voor de eerste melding
    set_transient('hellogekko_instellingen_bewaard', 1, 60);
    wp_safe_redirect(admin_url('admin.php?page=hellogekko-instellingen'));
    exit;
});

/**
 * Bijwerken zonder zip (sinds 1.2): WordPress vraagt de nieuwste versie op, toont hem bij Plugins en zet hem er zelf op.
 * Sinds 2.2 komt de nieuwste versie van GitHub, uit de openbare repository HelloGekko/HelloWordPress: elke uitgave daar heeft een
 * bestand hellowordpress.json met { versie, pakket } en het pakket zelf. Tot en met 2.1 kwam hij van HelloAI.
 * WordPress roept dit filter aan voor een plugin met een Update URI op github.com (de kop van dit bestand). Het pakket moet uit de
 * uitgaven van die repository komen, anders gebeurt er niets. Lukt het ophalen niet, dan gebeurt er ook niets.
 * De twee adressen zijn alleen voor een proefopstelling te overschrijven, in wp-config.php.
 */
if (!defined('HELLOGEKKO_KOPPELING_BRON')) { define('HELLOGEKKO_KOPPELING_BRON', 'https://github.com/HelloGekko/HelloWordPress/releases/latest/download/hellowordpress.json'); }
if (!defined('HELLOGEKKO_KOPPELING_PAKKET')) { define('HELLOGEKKO_KOPPELING_PAKKET', 'https://github.com/HelloGekko/HelloWordPress/releases/download/'); } // hier moet het adres van het pakket mee beginnen

function hellogekko_koppeling_nieuwste() {
    $antwoord = wp_remote_get(HELLOGEKKO_KOPPELING_BRON, array('timeout' => 10, 'headers' => array('Accept' => 'application/json')));
    if (is_wp_error($antwoord) || (int) wp_remote_retrieve_response_code($antwoord) !== 200) { return null; }
    $j = json_decode(wp_remote_retrieve_body($antwoord), true);
    if (!is_array($j) || empty($j['versie']) || empty($j['pakket']) || !is_string($j['versie']) || !is_string($j['pakket'])) { return null; }
    if (!preg_match('/^\\d+(\\.\\d+){1,3}$/', $j['versie'])) { return null; }
    if (strpos($j['pakket'], HELLOGEKKO_KOPPELING_PAKKET) !== 0 || strpos($j['pakket'], '..') !== false) { return null; } // het pakket komt uit de uitgaven van HelloGekko/HelloWordPress, of er gebeurt niets
    return $j;
}

add_filter('update_plugins_github.com', function ($update, $plugin_data, $plugin_file) {
    if ($plugin_file !== plugin_basename(__FILE__)) { return $update; }
    $j = hellogekko_koppeling_nieuwste();
    if (!$j) { return $update; }
    return array(
        'slug' => 'hellogekko-koppeling',
        'version' => $j['versie'],
        'url' => 'https://hellogekko.nl',
        'package' => $j['pakket'],
        'requires_php' => '7.4',
    );
}, 10, 3);

/** WordPress zet een nieuwe versie van deze plugin er zelf op, tenzij automatisch bijwerken op de site helemaal uit staat. */
add_filter('auto_update_plugin', function ($bijwerken, $item) {
    return (is_object($item) && isset($item->plugin) && $item->plugin === plugin_basename(__FILE__)) ? true : $bijwerken;
}, 10, 2);

/**
 * Bijwerken met een knop (sinds 1.3.2). WordPress kijkt zelf maar twee keer per dag. Onder HelloGekko in het menu staat Bijwerken,
 * en bij Plugins de link Controleer op update. Die vragen op dat moment op welke versie de nieuwste is. Staat er een klaar, dan zet één klik hem erop.
 */
function hellogekko_koppeling_controleer() {
    $bestand = plugin_basename(__FILE__);
    delete_site_transient('update_plugins'); // niet wachten op de volgende ronde van WordPress
    wp_update_plugins();
    $stand = get_site_transient('update_plugins');
    return (is_object($stand) && isset($stand->response[$bestand]) && !empty($stand->response[$bestand]->new_version)) ? (string) $stand->response[$bestand]->new_version : null;
}

add_action('admin_menu', function () {
    add_submenu_page('hellogekko', 'Structured data', 'Structured data', 'manage_options', 'hellogekko'); // de eerste regel onder HelloGekko heet naar wat hij is
    add_submenu_page('hellogekko', 'Instellingen van HelloWordPress', 'Instellingen', 'manage_options', 'hellogekko-instellingen', 'hellogekko_koppeling_instellingen'); // sinds 1.9
    add_submenu_page('hellogekko', 'HelloWordPress bijwerken', 'Bijwerken', 'update_plugins', 'hellogekko-bijwerken', function () {
        $nieuw = hellogekko_koppeling_controleer();
        $melding = get_transient('hellogekko_bijwerk_melding'); delete_transient('hellogekko_bijwerk_melding');
        echo '<div class="wrap"><h1>HelloWordPress bijwerken</h1>';
        if ($melding) { echo '<div class="notice ' . (strpos($melding, 'Bijgewerkt') === 0 ? 'notice-success' : 'notice-error') . ' inline"><p>' . esc_html($melding) . '</p></div>'; }
        echo '<p>Op deze site staat versie <strong>' . esc_html(HELLOGEKKO_KOPPELING_VERSIE) . '</strong>.</p>';
        if ($nieuw) {
            echo '<p>Versie <strong>' . esc_html($nieuw) . '</strong> staat klaar.</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="hellogekko_bijwerken">' . wp_nonce_field('hellogekko_bijwerken', '_wpnonce', true, false) . '<p><button type="submit" class="button button-primary" id="hellogekko-nu-bijwerken">Nu bijwerken naar ' . esc_html($nieuw) . '</button></p></form>';
        } else {
            echo hellogekko_koppeling_nieuwste() ? '<p>Dat is de nieuwste versie.</p>' : '<p>De nieuwste versie is nu niet op te halen. Probeer het zo nog eens.</p>';
            echo '<p><a class="button" href="' . esc_url(admin_url('admin.php?page=hellogekko-bijwerken')) . '">Kijk opnieuw</a></p>';
        }
        echo '<p class="description">WordPress kijkt zelf twee keer per dag en zet een nieuwe versie er dan vanzelf op. Met deze knop hoef je daar niet op te wachten. De plugin blijft aan tijdens het bijwerken.</p></div>';
    });
}, 20);

/** De knop zelf: bijwerken zoals 'Nu bijwerken' in de pluginlijst dat doet. De plugin blijft aan; mislukt het, dan staat de oude versie er nog. */
add_action('admin_post_hellogekko_bijwerken', function () {
    if (!current_user_can('update_plugins')) { wp_die('Je mag op deze site geen plugins bijwerken.'); }
    check_admin_referer('hellogekko_bijwerken');
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    $bestand = plugin_basename(__FILE__);
    $nieuw = hellogekko_koppeling_controleer();
    $melding = 'Er staat geen nieuwe versie klaar.';
    if ($nieuw) {
        $huid = new Automatic_Upgrader_Skin();
        $werker = new Plugin_Upgrader($huid);
        $uit = $werker->bulk_upgrade(array($bestand));
        $een = is_array($uit) && isset($uit[$bestand]) ? $uit[$bestand] : null;
        $kop = get_file_data(__FILE__, array('versie' => 'Version'));
        if ($een && !is_wp_error($een) && $kop['versie'] === $nieuw) { $melding = 'Bijgewerkt naar versie ' . $nieuw . '.'; }
        else { $melding = 'Het bijwerken lukte niet' . (is_wp_error($een) ? ': ' . $een->get_error_message() : '. ' . implode(' ', array_slice((array) $huid->get_upgrade_messages(), -2))) . ' De vorige versie staat er nog.'; }
    }
    set_transient('hellogekko_bijwerk_melding', $melding, 120);
    wp_safe_redirect(admin_url('admin.php?page=hellogekko-bijwerken'));
    exit;
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    if (current_user_can('update_plugins')) { $links[] = '<a href="' . esc_url(admin_url('admin.php?page=hellogekko-bijwerken')) . '">Controleer op update</a>'; }
    return $links;
});

/** Het venster Details bekijken bij Plugins: wie de plugin maakt en wat hij doet. */
add_filter('plugins_api', function ($uit, $actie, $vraag) {
    if ($actie !== 'plugin_information' || empty($vraag->slug) || $vraag->slug !== 'hellogekko-koppeling') { return $uit; }
    $j = hellogekko_koppeling_nieuwste();
    return (object) array(
        'name' => 'HelloWordPress',
        'slug' => 'hellogekko-koppeling',
        'version' => $j ? $j['versie'] : HELLOGEKKO_KOPPELING_VERSIE,
        'author' => '<a href="https://hellogekko.nl">HelloGekko</a>',
        'homepage' => 'https://hellogekko.nl',
        'download_link' => $j ? $j['pakket'] : '',
        'sections' => array('description' => 'De plugin van HelloGekko die ook je WordPress-website verder brengt dan verwacht. HelloGekko houdt hiermee je vindbaarheid en je teksten bij. Er verandert pas iets na akkoord van iemand bij HelloGekko, en elke wijziging kan terug.'),
    );
}, 10, 3);

/** De velden die HelloAI mag lezen en schrijven: de titel en omschrijving van Yoast, en de eigen gestructureerde data. */
function hellogekko_koppeling_velden() {
    return array('_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_hellogekko_schema');
}

/**
 * De velden aanmelden bij de REST API, voor berichten en pagina's. Alleen wie het bericht mag bewerken (redacteur of beheerder,
 * dus het applicatiewachtwoord van HelloGekko) mag ze lezen en schrijven; bezoekers zien ze niet.
 */
add_action('init', function () {
    foreach (array('post', 'page') as $type) {
        foreach (hellogekko_koppeling_velden() as $veld) {
            register_post_meta($type, $veld, array(
                'type' => 'string',
                'single' => true,
                'show_in_rest' => true,
                'sanitize_callback' => $veld === '_hellogekko_schema' ? 'hellogekko_koppeling_schema_schoon' : 'sanitize_text_field',
                'auth_callback' => function ($toegestaan, $sleutel, $post_id) {
                    return current_user_can('edit_post', $post_id);
                },
            ));
        }
    }
}, 20);

/** Gestructureerde data moet geldige JSON zijn; anders wordt er niets bewaard. */
function hellogekko_koppeling_schema_schoon($waarde) {
    $waarde = trim((string) $waarde);
    if ($waarde === '') { return ''; }
    $json = json_decode($waarde, true);
    return is_array($json) ? wp_json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
}

/** De eigen gestructureerde data van een pagina in de kop, naast wat Yoast zelf uitstuurt. */
add_action('wp_head', function () {
    if (!is_singular()) { return; }
    $schema = get_post_meta(get_queried_object_id(), '_hellogekko_schema', true);
    if (!$schema) { return; }
    $json = json_decode($schema, true);
    if (!is_array($json)) { return; }
    echo "\n<script type=\"application/ld+json\" class=\"hellogekko-schema\">" . wp_json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
}, 30);

/** Zo ziet HelloAI dat de plugin er staat en of Yoast actief is: GET /wp-json/hellogekko/v1/status (alleen voor wie berichten mag bewerken). */
add_action('rest_api_init', function () {
    register_rest_route('hellogekko/v1', '/status', array(
        'methods' => 'GET',
        'permission_callback' => function () { return current_user_can('edit_posts'); },
        'callback' => function () {
            return array('versie' => HELLOGEKKO_KOPPELING_VERSIE, 'yoast' => defined('WPSEO_VERSION'), 'elementor' => defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : false, 'velden' => hellogekko_koppeling_velden(), 'woocommerce' => function_exists('wc_get_product'), 'indexnow' => hellogekko_koppeling_optie('indexnow'), 'markdown' => hellogekko_koppeling_optie('markdown'), 'updates' => function_exists('hellogekko_updates_overzicht'), 'redirects' => function_exists('hellogekko_redirect_zet'), 'kan' => array('seo', 'schema', 'ververs', 'tekst', 'gegevens', 'regels', 'wijzig', 'vul'), 'functies' => function_exists('hellogekko_functies_kort') ? hellogekko_functies_kort() : array(), 'lijst' => function_exists('wp_register_ability'));
        },
    ));

    /**
     * Versie 1.1: de cache van Elementor weggooien. Elementor bewaart de opgemaakte pagina 24 uur (_elementor_element_cache); een
     * beschrijving bij een afbeelding of een tekst die via de API is aangepast, is anders pas na een dag te zien. Met id: die ene
     * pagina; zonder id: alle pagina's (voor een afbeelding weet je niet op welke pagina's hij staat). Alleen de opgemaakte inhoud,
     * niet de stijlbestanden. Een cacheplugin of de server kan de oude pagina daarna nog even tonen; daar gaat deze plugin niet over.
     */
    register_rest_route('hellogekko/v1', '/ververs', array(
        'methods' => 'POST',
        'permission_callback' => function () { return current_user_can('edit_pages'); },
        'callback' => function ($verzoek) {
            $id = absint($verzoek->get_param('id'));
            if ($id) {
                if (!current_user_can('edit_post', $id)) { return new WP_Error('hellogekko_geen_toegang', 'Je mag deze pagina niet bewerken.', array('status' => 403)); }
                delete_post_meta($id, '_elementor_element_cache');
                clean_post_cache($id);
                return array('ververst' => 'pagina', 'id' => $id);
            }
            delete_post_meta_by_key('_elementor_element_cache');
            return array('ververst' => 'site');
        },
    ));

    /**
     * Versie 1.1: één tekst op een bestaande pagina vervangen, zonder de opmaak aan te raken. HelloAI doet dit alleen na een ja van
     * iemand van HelloGekko. De tekst moet precies één keer voorkomen (of met alle = true: elke keer, voor een link die vaker staat);
     * anders verandert er niets en zegt het antwoord waarom. Bij een pagina van Elementor loopt het opslaan via Elementor zelf, zodat
     * de revisie, de cache en de stijl kloppen; bij een gewone pagina via WordPress. Terugzetten is dezelfde aanroep, omgekeerd.
     */
    register_rest_route('hellogekko/v1', '/tekst', array(
        'methods' => 'POST',
        'permission_callback' => function ($verzoek) { $id = absint($verzoek->get_param('id')); return $id && current_user_can('edit_post', $id); },
        'callback' => function ($verzoek) {
            $id = absint($verzoek->get_param('id'));
            $oud = (string) $verzoek->get_param('oud');
            $nieuw = (string) $verzoek->get_param('nieuw');
            $alle = (bool) $verzoek->get_param('alle');
            $post = get_post($id);
            if (!$post) { return new WP_Error('hellogekko_niet_gevonden', 'Deze pagina bestaat niet.', array('status' => 404)); }
            if ($oud === '' || $oud === $nieuw) { return new WP_Error('hellogekko_geen_tekst', 'Geef de tekst die er staat en een andere tekst die ervoor in de plaats komt.', array('status' => 400)); }
            $elementor = class_exists('\\Elementor\\Plugin') && get_post_meta($id, '_elementor_edit_mode', true) === 'builder';
            $document = $elementor ? \Elementor\Plugin::$instance->documents->get($id) : null;
            if ($elementor && $document) {
                $elementen = $document->get_elements_data();
                $aantal = 0;
                $elementen = hellogekko_koppeling_vervang($elementen, $oud, $nieuw, $aantal);
                $fout = hellogekko_koppeling_aantal_fout($aantal, $alle);
                if ($fout) { return $fout; }
                $document->save(array('elements' => $elementen));
                return array('vervangen' => $aantal, 'elementor' => true, 'id' => $id);
            }
            $aantal = substr_count($post->post_content, $oud);
            $fout = hellogekko_koppeling_aantal_fout($aantal, $alle);
            if ($fout) { return $fout; }
            wp_update_post(wp_slash(array('ID' => $id, 'post_content' => str_replace($oud, $nieuw, $post->post_content))));
            return array('vervangen' => $aantal, 'elementor' => false, 'id' => $id);
        },
    ));
});

/** Niets vervangen als de tekst er niet staat, of vaker dan één keer terwijl dat niet de bedoeling was. */
function hellogekko_koppeling_aantal_fout($aantal, $alle) {
    if ($aantal === 0) { return new WP_Error('hellogekko_niet_gevonden', 'Deze tekst staat niet op de pagina; er is niets veranderd.', array('status' => 409)); }
    if ($aantal > 1 && !$alle) { return new WP_Error('hellogekko_vaker', sprintf('Deze tekst staat %d keer op de pagina; er is niets veranderd.', $aantal), array('status' => 409)); }
    return null;
}

/** De tekst vervangen in de instellingen van elk element (koppen, tekst, knoppen, links), ook in de elementen daarbinnen; de opbouw zelf blijft zoals hij is. */
function hellogekko_koppeling_vervang($elementen, $oud, $nieuw, &$aantal) {
    foreach ($elementen as $i => $element) {
        if (isset($element['settings']) && is_array($element['settings'])) {
            $elementen[$i]['settings'] = hellogekko_koppeling_vervang_waarde($element['settings'], $oud, $nieuw, $aantal);
        }
        if (!empty($element['elements']) && is_array($element['elements'])) {
            $elementen[$i]['elements'] = hellogekko_koppeling_vervang($element['elements'], $oud, $nieuw, $aantal);
        }
    }
    return $elementen;
}
function hellogekko_koppeling_vervang_waarde($waarde, $oud, $nieuw, &$aantal) {
    if (is_string($waarde)) {
        $keer = substr_count($waarde, $oud);
        if ($keer) { $aantal += $keer; return str_replace($oud, $nieuw, $waarde); }
        return $waarde;
    }
    if (is_array($waarde)) {
        foreach ($waarde as $sleutel => $deel) { $waarde[$sleutel] = hellogekko_koppeling_vervang_waarde($deel, $oud, $nieuw, $aantal); }
    }
    return $waarde;
}
