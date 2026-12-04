<?php
/**
 * Bijwerken vanaf mcp.hellogekko.nl (sinds 2.2.1), zonder WordPress: het hoofdbestand van de plugin geladen met nagemaakte functies van WordPress.
 * Wat WordPress te horen krijgt als er een nieuwe versie is, en dat een pakket van een ander adres niets doet.
 * Een fout stopt met code 1.
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['filters'] = array(); $GLOBALS['antwoord'] = null; $GLOBALS['gevraagd'] = array();
function add_filter($naam, $f, $p = 10, $n = 1) { $GLOBALS['filters'][$naam][] = $f; return true; }
function add_action($naam, $f, $p = 10, $n = 1) { return add_filter($naam, $f, $p, $n); }
function plugin_basename($f) { return 'hellogekko-koppeling/' . basename($f); }
function register_activation_hook($f, $c) {} function register_deactivation_hook($f, $c) {}
function is_wp_error($x) { return $x instanceof Exception; }
function wp_remote_get($adres, $o = array()) { $GLOBALS['gevraagd'][] = $adres; return $GLOBALS['antwoord']; }
function wp_remote_retrieve_response_code($a) { return is_array($a) ? $a['code'] : 0; }
function wp_remote_retrieve_body($a) { return is_array($a) ? $a['body'] : ''; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
require __DIR__ . '/../hellogekko-koppeling/hellogekko-koppeling.php';

$n = 0;
function gelijk($wat, $verwacht, $naam) { global $n; if ($wat !== $verwacht) { fwrite(STDERR, "FOUT: $naam\n  verwacht: " . json_encode($verwacht, JSON_UNESCAPED_SLASHES) . "\n  kreeg:    " . json_encode($wat, JSON_UNESCAPED_SLASHES) . "\n"); exit(1); } $n++; }
$geef = function ($j, $code = 200) { $GLOBALS['antwoord'] = array('code' => $code, 'body' => is_string($j) ? $j : json_encode($j)); };
$bestand = 'hellogekko-koppeling/hellogekko-koppeling.php';
$kop = file_get_contents(__DIR__ . '/../hellogekko-koppeling/hellogekko-koppeling.php');

// De kop: de naam die je ziet, de map en de bron
gelijk(preg_match('/^ \* Plugin Name: HelloWordPress$/m', $kop), 1, 'de plugin heet HelloWordPress');
gelijk(preg_match('/^ \* Update URI: https:\/\/mcp\.hellogekko\.nl\/wordpress$/m', $kop), 1, 'WordPress vraagt updates op mcp.hellogekko.nl, niet bij wordpress.org');
preg_match('/^ \* Version: ([\d.]+)$/m', $kop, $v);
gelijk($v[1], HELLOGEKKO_KOPPELING_VERSIE, 'de versie in de kop is de versie in de code');
gelijk(HELLOGEKKO_KOPPELING_BRON, 'https://mcp.hellogekko.nl/wordpress/plugin.json', 'de nieuwste versie op het eigen adres');
gelijk(isset($GLOBALS['filters']['update_plugins_mcp.hellogekko.nl']), true, 'het filter hoort bij het adres in de kop');
gelijk(array(isset($GLOBALS['filters']['update_plugins_ai.hellogekko.nl']), isset($GLOBALS['filters']['update_plugins_github.com'])), array(false, false), 'HelloAI en GitHub zijn de bron niet meer');

// Een nieuwe versie van het eigen adres
$goed = array('naam' => 'HelloWordPress', 'versie' => '2.3.0', 'pakket' => 'https://mcp.hellogekko.nl/wordpress/hellogekko-koppeling.zip');
$geef($goed);
gelijk(hellogekko_koppeling_nieuwste(), $goed, 'de nieuwste versie met zijn pakket');
gelijk($GLOBALS['gevraagd'][0], HELLOGEKKO_KOPPELING_BRON, 'gevraagd bij de bron');
$f = $GLOBALS['filters']['update_plugins_mcp.hellogekko.nl'][0];
$u = $f(false, array(), $bestand);
gelijk(array($u['slug'], $u['version'], $u['package']), array('hellogekko-koppeling', '2.3.0', $goed['pakket']), 'WordPress krijgt de map van altijd, de versie en het pakket');
gelijk($f(false, array(), 'andere-plugin/andere-plugin.php'), false, 'een andere plugin blijft zoals hij is');

// Wat niets doet
foreach (array(
    'een pakket van een ander adres' => array('versie' => '9.9.9', 'pakket' => 'https://voorbeeld.nl/hellogekko-koppeling.zip'),
    'een pakket van GitHub, de bron van 2.2.0' => array('versie' => '9.9.9', 'pakket' => 'https://github.com/HelloGekko/HelloWordPress/releases/download/v9.9.9/hellogekko-koppeling.zip'),
    'een pakket van een adres dat erop lijkt' => array('versie' => '9.9.9', 'pakket' => 'https://mcp.hellogekko.nl.voorbeeld.nl/wordpress/hellogekko-koppeling.zip'),
    'een pakket van een andere ingang op hetzelfde adres' => array('versie' => '9.9.9', 'pakket' => 'https://mcp.hellogekko.nl/iets-anders/hellogekko-koppeling.zip'),
    'een pakket dat via puntjes de map verlaat' => array('versie' => '9.9.9', 'pakket' => 'https://mcp.hellogekko.nl/wordpress/../iets-anders/x.zip'),
    'het oude adres van HelloAI' => array('versie' => '9.9.9', 'pakket' => 'https://ai.hellogekko.nl/api/plugins/wordpress/hellogekko-koppeling.zip'),
    'een versie die geen versie is' => array('versie' => '2.3.0<script>', 'pakket' => $goed['pakket']),
    'geen pakket' => array('versie' => '2.3.0'),
) as $naam => $j) { $geef($j); gelijk(hellogekko_koppeling_nieuwste(), null, $naam); gelijk($f('stond er', array(), $bestand), 'stond er', "$naam: WordPress houdt wat het had"); }
$geef('geen json'); gelijk(hellogekko_koppeling_nieuwste(), null, 'een antwoord dat geen json is');
$geef($goed, 404); gelijk(hellogekko_koppeling_nieuwste(), null, 'de bron bestaat niet');
$GLOBALS['antwoord'] = new Exception('geen verbinding'); gelijk(hellogekko_koppeling_nieuwste(), null, 'geen verbinding');

// Vanzelf bijwerken: alleen deze plugin
$auto = $GLOBALS['filters']['auto_update_plugin'][0];
gelijk(array($auto(false, (object) array('plugin' => $bestand)), $auto(false, (object) array('plugin' => 'andere/andere.php')), $auto(true, (object) array('plugin' => 'andere/andere.php'))), array(true, false, true), 'WordPress zet een nieuwe versie van deze plugin er zelf op, en laat de rest zoals ingesteld');

// De namen die nooit veranderen (besluit 1 december 2026): alleen de zichtbare naam is HelloWordPress
gelijk(basename(dirname(__DIR__ . '/../hellogekko-koppeling/hellogekko-koppeling.php')), 'hellogekko-koppeling', 'de map blijft hellogekko-koppeling');
foreach (glob(__DIR__ . '/../hellogekko-koppeling/*.php') as $php) { gelijk(preg_match('/register_rest_route\(\s*\'(?!hellogekko\/v1\')/', file_get_contents($php)), 0, basename($php) . ': de adressen blijven onder hellogekko/v1'); }
echo "$n controles goed\n";
