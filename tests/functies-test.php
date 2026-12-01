<?php
/**
 * Het register van functies van de plugin (wordpress/hellogekko-koppeling/functies.php) zonder WordPress: wat erin staat, wat in de lijst
 * van WordPress komt (alleen wat leest), hoe een functie een bestaande ingang van de plugin gebruikt, en dat een andere plugin er met
 * een filter een functie bij zet. Draait vanuit tests/schema.test.js als PHP op de machine staat. Een fout stopt met code 1.
 */
define('ABSPATH', '/');
$acties = array(); $filters = array(); $lijst = array(); $soorten = array(); $verzoeken = array(); $mag = true;
function add_action($naam, $fn) { global $acties; $acties[$naam][] = $fn; }
function apply_filters($naam, $waarde) { global $filters; foreach (isset($filters[$naam]) ? $filters[$naam] : array() as $fn) { $waarde = $fn($waarde); } return $waarde; }
function current_user_can($wat) { global $mag; return $mag; }
function wp_register_ability($naam, $args) { global $lijst; $lijst[$naam] = $args; return true; }
function wp_register_ability_category($slug, $args) { global $soorten; $soorten[$slug] = $args; return true; }
class WP_REST_Request { public $methode; public $adres; public $invoer = array(); function __construct($m, $a) { $this->methode = $m; $this->adres = $a; } function set_param($k, $v) { $this->invoer[$k] = $v; } }
class NepAntwoord { private $d; private $fout; function __construct($d, $fout = false) { $this->d = $d; $this->fout = $fout; } function is_error() { return $this->fout; } function as_error() { return 'FOUT: ' . $this->d; } function get_data() { return $this->d; } }
function rest_do_request($verzoek) { global $verzoeken; $verzoeken[] = $verzoek; return $verzoek->adres === '/hellogekko/v1/blokken' && empty($verzoek->invoer['id']) ? new NepAntwoord('mag niet', true) : new NepAntwoord(array('adres' => $verzoek->adres, 'invoer' => $verzoek->invoer)); }
require __DIR__ . '/../hellogekko-koppeling/functies.php';

$n = 0;
function gelijk($wat, $verwacht, $naam) { global $n; if ($wat !== $verwacht) { fwrite(STDERR, "FOUT: $naam\n  verwacht: " . json_encode($verwacht, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n  kreeg:    " . json_encode($wat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"); exit(1); } $n++; echo "ok $naam\n"; }

// Het register: vijftien functies (twee erbij in 2.0, één in 2.1), acht die lezen en zeven die schrijven, elk met een naam, een label, een uitleg en een schema
$f = hellogekko_functies();
gelijk(array_map(function ($x) { return $x['naam']; }, array_values(array_filter($f, function ($x) { return $x['leest']; }))), array('hellogekko/stand', 'hellogekko/lees-tekst', 'hellogekko/lees-velden', 'hellogekko/lees-regels', 'hellogekko/stand-regels', 'hellogekko/proef-regel', 'hellogekko/lees-redirects', 'hellogekko/lees-updates'), 'acht functies die lezen');
gelijk(array_map(function ($x) { return $x['naam']; }, array_values(array_filter($f, function ($x) { return !$x['leest']; }))), array('hellogekko/zet-redirect', 'hellogekko/wijzig-tekst', 'hellogekko/vul-velden', 'hellogekko/vervang-link', 'hellogekko/ververs', 'hellogekko/zet-regel', 'hellogekko/maak-veld'), 'zeven functies die schrijven');
foreach ($f as $x) { if (strlen($x['uitleg']) < 40 || $x['invoer']['type'] !== 'object' || $x['invoer']['additionalProperties'] !== false || count($x['route']) !== 2) { fwrite(STDERR, "FOUT: {$x['naam']} is niet compleet\n"); exit(1); } }
gelijk(count($f), 15, 'elke functie heeft een uitleg voor de AI, een schema en een ingang');
gelijk(array(isset($f[0]['invoer']['default']), isset($f[0]['invoer']['required']), $f[5]['invoer']['required']), array(true, false, array('regel')), 'zonder verplichte invoer mag de aanroep leeg zijn; met verplichte invoer niet');
gelijk(hellogekko_functies_kort()[1], array('naam' => 'hellogekko/lees-tekst', 'label' => 'De tekst van een pagina lezen', 'leest' => true), 'voor HelloAI: de naam, het label en of de functie leest');

// De lijst van WordPress: alleen wat leest. Schrijven loopt via HelloAI, met een ja van een mens
foreach ($acties['wp_abilities_api_categories_init'] as $fn) { $fn(); }
foreach ($acties['wp_abilities_api_init'] as $fn) { $fn(); }
gelijk(array_keys($soorten), array('hellogekko'), 'een eigen groep in de lijst van WordPress');
gelijk(array_keys($lijst), array('hellogekko/stand', 'hellogekko/lees-tekst', 'hellogekko/lees-velden', 'hellogekko/lees-regels', 'hellogekko/stand-regels', 'hellogekko/proef-regel', 'hellogekko/lees-redirects', 'hellogekko/lees-updates'), 'in de lijst van WordPress staat alleen wat leest');
gelijk($lijst['hellogekko/lees-tekst']['meta'], array('annotations' => array('readonly' => true, 'destructive' => false, 'idempotent' => true), 'public' => true, 'show_in_rest' => true, 'mcp' => array('public' => true)), 'gemeld als alleen lezen, en te bereiken via MCP');
gelijk(array($lijst['hellogekko/lees-tekst']['category'], $lijst['hellogekko/lees-tekst']['label'], $lijst['hellogekko/lees-tekst']['description'] === $f[1]['uitleg']), array('hellogekko', 'De tekst van een pagina lezen', true), 'met het label en de uitleg uit het register');

// Uitvoeren: de functie gebruikt de bestaande ingang van de plugin, met dezelfde controle; een weigering komt terug als fout
$uit = $lijst['hellogekko/lees-tekst']['execute_callback'](array('id' => 42));
gelijk($uit, array('adres' => '/hellogekko/v1/blokken', 'invoer' => array('id' => 42)), 'lees-tekst gaat naar de ingang blokken, met de invoer');
gelijk(array($verzoeken[0]->methode, $lijst['hellogekko/proef-regel']['execute_callback'](array('regel' => array('soort' => 'Event')))['adres'], $verzoeken[1]->methode), array('GET', '/hellogekko/v1/regels/proef', 'POST'), 'elke functie met de methode van zijn ingang');
gelijk($lijst['hellogekko/lees-tekst']['execute_callback'](array()), 'FOUT: mag niet', 'wat de ingang weigert, weigert de functie ook');
gelijk($lijst['hellogekko/stand']['permission_callback'](), true, 'wie berichten mag bewerken mag vragen wat de site kan'); $mag = false;
gelijk($lijst['hellogekko/stand']['permission_callback'](), false, 'wie dat niet mag krijgt niets'); $mag = true;

// Uitbreiden: een andere plugin zet er met het filter een functie bij; een halve functie doet niet mee
$filters['hellogekko_functies'][] = function ($l) {
    $l[] = array('naam' => 'mijnthema/lees-menu', 'label' => 'Het menu lezen', 'uitleg' => 'Geeft de items van het hoofdmenu, in volgorde.', 'leest' => true, 'doe' => function ($in) { return array('items' => array('Home', 'Contact'), 'kreeg' => $in); }, 'mag' => function ($in) { return !empty($in['ok']); });
    $l[] = array('naam' => 'Mijn Thema/kapot', 'label' => 'Zonder uitleg');
    $l[] = array('naam' => 'mijnthema/zonder-code', 'label' => 'Half', 'uitleg' => 'Heeft geen ingang en geen eigen functie.');
    return $l;
};
$f = hellogekko_functies();
gelijk(array(count($f), $f[15]['naam'], isset($f[15]['invoer']['default'])), array(16, 'mijnthema/lees-menu', true), 'een functie erbij is één regel; wat niet compleet is doet niet mee');
$lijst = array(); foreach ($acties['wp_abilities_api_init'] as $fn) { $fn(); }
gelijk(array(isset($lijst['mijnthema/lees-menu']), $lijst['mijnthema/lees-menu']['execute_callback'](array('ok' => 1)), $lijst['mijnthema/lees-menu']['permission_callback'](array('ok' => 1)), $lijst['mijnthema/lees-menu']['permission_callback'](array())), array(true, array('items' => array('Home', 'Contact'), 'kreeg' => array('ok' => 1)), true, false), 'de nieuwe functie staat in de lijst van WordPress, met zijn eigen code en zijn eigen controle');
echo "$n controles goed\n";
