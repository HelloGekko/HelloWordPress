<?php
/**
 * Updates tonen (sinds 2.1).
 *
 * De plugin meldt wat WordPress zelf al weet: welke versie van een plugin er staat, welke klaarstaat, en of WordPress die vanzelf
 * bijwerkt. WordPress onthoudt niet sinds wanneer een update klaarstaat; dat houdt deze plugin bij vanaf de dag dat hij hem ziet.
 * Alleen lezen: bijwerken doet deze versie niet, en de plugin laat WordPress ook niet opnieuw zoeken. WordPress zelf en het thema
 * staan er alleen bij om te tonen.
 */
if (!defined('ABSPATH') && !defined('HELLOGEKKO_SCHEMA_TEST')) { exit; }

/** Sinds wanneer staat elke update klaar: wat er al stond houdt zijn dag, wat nieuw is krijgt nu, wat niet meer klaarstaat valt af. */
function hellogekko_updates_gezien($gezien, $klaar, $nu) {
    $uit = array();
    foreach ((array) $klaar as $bestand => $versie) {
        $sleutel = $bestand . '@' . $versie;
        $uit[$sleutel] = is_array($gezien) && isset($gezien[$sleutel]) && (int) $gezien[$sleutel] > 0 ? (int) $gezien[$sleutel] : (int) $nu;
    }
    return $uit;
}

/**
 * De plugins waar een update voor klaarstaat, de oudste eerst.
 * $plugins: wat er geïnstalleerd is (bestand => Name, Version); $klaar: bestand => de versie die klaarstaat; $gezien: sinds wanneer;
 * $vanzelf: de bestanden die WordPress zelf bijwerkt.
 */
function hellogekko_updates_lijst($plugins, $klaar, $gezien, $vanzelf, $nu) {
    $uit = array();
    foreach ((array) $klaar as $bestand => $versie) {
        $versie = (string) $versie;
        if (!isset($plugins[$bestand]) || $versie === '') { continue; } // staat er niet (meer) op
        $staat = isset($plugins[$bestand]['Version']) ? (string) $plugins[$bestand]['Version'] : '';
        if ($staat !== '' && version_compare($versie, $staat, '<=')) { continue; } // is al bijgewerkt
        $sinds = is_array($gezien) && isset($gezien[$bestand . '@' . $versie]) ? (int) $gezien[$bestand . '@' . $versie] : 0;
        $uit[] = array(
            'bestand' => (string) $bestand,
            'naam' => isset($plugins[$bestand]['Name']) && $plugins[$bestand]['Name'] !== '' ? (string) $plugins[$bestand]['Name'] : (string) $bestand,
            'versie' => $staat,
            'nieuw' => $versie,
            'sinds' => $sinds ? gmdate('Y-m-d', $sinds) : '',
            'dagen' => $sinds ? max(0, (int) floor(((int) $nu - $sinds) / 86400)) : null,
            'vanzelf' => in_array($bestand, (array) $vanzelf, true),
        );
    }
    usort($uit, function ($a, $b) { $d = (int) $b['dagen'] - (int) $a['dagen']; return $d !== 0 ? $d : strcasecmp($a['naam'], $b['naam']); });
    return $uit;
}

if (!defined('ABSPATH')) { return; }

/** Wat WordPress weet dat er klaarstaat: bestand => de nieuwe versie. */
function hellogekko_updates_klaar() {
    $t = get_site_transient('update_plugins'); $uit = array();
    if (is_object($t) && !empty($t->response) && is_array($t->response)) {
        foreach ($t->response as $bestand => $u) {
            $v = is_object($u) && isset($u->new_version) ? (string) $u->new_version : (is_array($u) && isset($u['new_version']) ? (string) $u['new_version'] : '');
            if ($v !== '') { $uit[(string) $bestand] = $v; }
        }
    }
    return $uit;
}

/** Bijhouden sinds wanneer een update klaarstaat; geeft de lijst terug. */
function hellogekko_updates_onthoud() {
    $gezien = get_option('hellogekko_updates_gezien', array());
    $nieuw = hellogekko_updates_gezien(is_array($gezien) ? $gezien : array(), hellogekko_updates_klaar(), time());
    if ($nieuw !== $gezien) { update_option('hellogekko_updates_gezien', $nieuw, false); }
    return $nieuw;
}
// Elke keer dat WordPress zelf naar updates heeft gekeken (twee keer per dag): noteren wat er nieuw klaarstaat
add_action('set_site_transient_update_plugins', function () { hellogekko_updates_onthoud(); }, 20, 0);

/** Het overzicht voor HelloAI. */
function hellogekko_updates_overzicht() {
    if (!function_exists('get_plugins')) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
    $plugins = get_plugins(); $t = get_site_transient('update_plugins');
    $kern = get_site_transient('update_core'); $nieuw = '';
    if (is_object($kern) && !empty($kern->updates) && is_array($kern->updates)) {
        foreach ($kern->updates as $u) {
            if (is_object($u) && isset($u->response) && $u->response === 'upgrade' && !empty($u->current) && version_compare((string) $u->current, get_bloginfo('version'), '>')) { $nieuw = (string) $u->current; break; }
        }
    }
    $themas = array(); $tt = get_site_transient('update_themes');
    if (is_object($tt) && !empty($tt->response) && is_array($tt->response)) {
        foreach ($tt->response as $map => $u) {
            $thema = wp_get_theme($map); if (!$thema->exists()) { continue; }
            $themas[] = array('naam' => (string) $thema->get('Name'), 'versie' => (string) $thema->get('Version'), 'nieuw' => is_array($u) && isset($u['new_version']) ? (string) $u['new_version'] : '', 'actief' => $map === get_stylesheet() || $map === get_template());
        }
    }
    return array(
        'wordpress' => array('versie' => get_bloginfo('version'), 'nieuw' => $nieuw),
        'php' => PHP_VERSION,
        'plugins' => hellogekko_updates_lijst($plugins, hellogekko_updates_klaar(), hellogekko_updates_onthoud(), (array) get_site_option('auto_update_plugins', array()), time()),
        'themas' => $themas,
        'geinstalleerd' => count($plugins),
        'gecontroleerd' => is_object($t) && !empty($t->last_checked) ? gmdate('c', (int) $t->last_checked) : '',
    );
}

add_action('rest_api_init', function () {
    register_rest_route('hellogekko/v1', '/updates', array(
        'methods' => 'GET',
        'permission_callback' => function () { return current_user_can('manage_options'); },
        'callback' => function () { return hellogekko_updates_overzicht(); },
    ));
});
