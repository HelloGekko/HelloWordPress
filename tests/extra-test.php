<?php
/**
 * IndexNow en een pagina als kale tekst voor AI (wordpress/hellogekko-koppeling/indexnow.php en markdown.php, sinds 1.9) zonder
 * WordPress: de sleutel, het adres van de sleutel, het bericht, wanneer er om markdown gevraagd is en hoe een pagina kale tekst wordt.
 * Draait vanuit tests/schema.test.js als PHP op de machine staat. Een fout stopt met code 1.
 */
define('HELLOGEKKO_SCHEMA_TEST', true);
require __DIR__ . '/../hellogekko-koppeling/indexnow.php';
require __DIR__ . '/../hellogekko-koppeling/markdown.php';
require __DIR__ . '/../hellogekko-koppeling/redirects.php';
require __DIR__ . '/../hellogekko-koppeling/updates.php';

$n = 0;
function gelijk($wat, $verwacht, $naam) { global $n; if ($wat !== $verwacht) { fwrite(STDERR, "FOUT: $naam\n  verwacht: " . json_encode($verwacht, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n  kreeg:    " . json_encode($wat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"); exit(1); } $n++; }

// ── IndexNow ──
$k = '6af369701ee8b333203d5d2bd5fd664a';
gelijk(array(hellogekko_indexnow_sleutel_goed($k), hellogekko_indexnow_sleutel_goed('kort'), hellogekko_indexnow_sleutel_goed('met spatie erin'), hellogekko_indexnow_sleutel_goed('../../wp-config'), hellogekko_indexnow_sleutel_goed(null)), array(true, false, false, false, false), 'een sleutel is 8 tot 128 letters, cijfers en streepjes');
gelijk(hellogekko_indexnow_is_sleutelpad("/$k.txt", '/', $k), true, 'het adres van de sleutel in de map van de site');
gelijk(hellogekko_indexnow_is_sleutelpad("/site/$k.txt", '/site/', $k), true, 'ook als WordPress in een map staat');
gelijk(array(hellogekko_indexnow_is_sleutelpad("/$k.txt", '/site/', $k), hellogekko_indexnow_is_sleutelpad('/robots.txt', '/', $k), hellogekko_indexnow_is_sleutelpad("/x/$k.txt", '/', $k), hellogekko_indexnow_is_sleutelpad('/.txt', '/', '')), array(false, false, false, false), 'elk ander adres loopt gewoon door');
gelijk(hellogekko_indexnow_bericht('https://voorbeeld.nl/', $k, array('https://voorbeeld.nl/blog/nieuw/', 'https://voorbeeld.nl/blog/nieuw/', 'https://anders.nl/x/', '')),
    array('host' => 'voorbeeld.nl', 'key' => $k, 'keyLocation' => "https://voorbeeld.nl/$k.txt", 'urlList' => array('https://voorbeeld.nl/blog/nieuw/')), 'het bericht: alleen adressen van deze site, elk één keer');
gelijk(array(hellogekko_indexnow_bericht('https://voorbeeld.nl/', $k, array()), hellogekko_indexnow_bericht('https://voorbeeld.nl/', 'kort', array('https://voorbeeld.nl/a/')), hellogekko_indexnow_bericht('https://voorbeeld.nl/', $k, array('https://anders.nl/a/'))), array(null, null, null), 'zonder adres of zonder goede sleutel geen bericht');

// ── Markdown voor AI ──
gelijk(array(hellogekko_markdown_gevraagd('text/markdown'), hellogekko_markdown_gevraagd('text/markdown, text/html;q=0.8'), hellogekko_markdown_gevraagd('text/html, Text/Markdown;q=0.9')), array(true, true, true), 'er is om markdown gevraagd');
gelijk(array(hellogekko_markdown_gevraagd('text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8'), hellogekko_markdown_gevraagd('*/*'), hellogekko_markdown_gevraagd(''), hellogekko_markdown_gevraagd('text/markdown;q=0, text/html'), hellogekko_markdown_gevraagd('text/markdownx')), array(false, false, false, false, false), 'een browser vraagt er nooit om, en q=0 is nee');
$html = '<style>.x{color:red}</style><script>alert("x")</script><h2 class="kop">Waarom <em>deze</em> boor</h2><p>Hij boort <strong>recht</strong> &amp; snel. Lees de <a href="https://voorbeeld.nl/handleiding">handleiding</a> of <a href="javascript:alert(1)">klik hier</a>.</p>'
    . '<ul><li>18 volt</li><li><p>Twee accu&rsquo;s</p></li></ul><p><img src="https://voorbeeld.nl/boor.jpg" alt="De boor in de koffer"><img src="https://voorbeeld.nl/sier.png" alt=""></p>'
    . '<table><tr><th>Maat</th><th>Prijs</th></tr><tr><td>Klein</td><td>10</td></tr></table><form><input name="x"><button>Stuur</button></form><!-- weg --><div>Slot<br>regel</div>';
gelijk(hellogekko_markdown_van_html($html),
    "## Waarom deze boor\n\nHij boort **recht** & snel. Lees de [handleiding](https://voorbeeld.nl/handleiding) of klik hier.\n\n- 18 volt\n- Twee accu’s\n\n![De boor in de koffer](https://voorbeeld.nl/boor.jpg)\n\nMaat | Prijs\n\nKlein | 10\n\nSlot\nregel",
    'koppen, vet, links, een lijst, een afbeelding met beschrijving en een tabel; scripts, stijl en een formulier vallen weg');
gelijk(array(hellogekko_markdown_van_html(''), hellogekko_markdown_van_html('<script>x()</script><div class="leeg"> </div>')), array('', ''), 'geen tekst is geen tekst: dan komt de gewone pagina');
gelijk(hellogekko_markdown_pagina('Proefboor &amp; <b>meer</b>', 'Tekst.'), "# Proefboor & meer\n\nTekst.\n", 'de titel als kop boven de tekst');

// ── Redirects en pagina's die niet bestaan (2.0) ──
$site = 'https://voorbeeld.nl/'; $map = 'https://voorbeeld.nl/site/';
gelijk(array(hellogekko_pad_schoon('/Diensten/SEO-advies/?utm=x#top'), hellogekko_pad_schoon('https://voorbeeld.nl/seo/', $site), hellogekko_pad_schoon('https://voorbeeld.nl/site/seo/', $map), hellogekko_pad_schoon('https://voorbeeld.nl', $site), hellogekko_pad_schoon('/')), array('/diensten/seo-advies', '/seo', '/seo', '/', '/'), 'een adres wordt een pad binnen de site: kleine letters, zonder vraagteken, zonder de map van WordPress');
gelijk(array(hellogekko_pad_schoon('https://anders.nl/seo/', $site), hellogekko_pad_schoon('https://voorbeeld.nl/sitex/seo/', $map), hellogekko_pad_schoon('//anders.nl/x'), hellogekko_pad_schoon('seo'), hellogekko_pad_schoon(''), hellogekko_pad_schoon("/a\nb"), hellogekko_pad_schoon('/' . str_repeat('a', 201)), hellogekko_pad_schoon('https://voorbeeld.nl/seo/')), array('', '', '', '', '', '', '', ''), 'een ander domein, een adres buiten de map, of iets wat geen pad is: leeg');
$browser = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';
gelijk(array(hellogekko_404_telt('/diensten/seo-advies', $browser), hellogekko_404_telt('/administratie', $browser), hellogekko_404_telt('/brochure.pdf', $browser)), array(true, true, true), 'een bezoeker op een pagina die niet bestaat telt');
gelijk(array(hellogekko_404_telt('/', $browser), hellogekko_404_telt('/wp-login.php', $browser), hellogekko_404_telt('/.env', $browser), hellogekko_404_telt('/map/.git/config', $browser), hellogekko_404_telt('/wp-content/x', $browser), hellogekko_404_telt('/admin', $browser), hellogekko_404_telt('/beeld.png', $browser), hellogekko_404_telt('/oud', ''), hellogekko_404_telt('/oud', 'curl/8.4'), hellogekko_404_telt('/oud', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'), hellogekko_404_telt('/oud', 'Mozilla/5.0 (X11) HeadlessChrome/120')),
    array(false, false, false, false, false, false, false, false, false, false, false), 'wat robots proberen, een bestand en een zoekmachine tellen niet');
$l = hellogekko_404_tel(array(), '/oud', '2026-11-01'); $l = hellogekko_404_tel($l, '/oud', '2026-11-20'); $l = hellogekko_404_tel($l, '/anders', '2026-11-20');
gelijk($l, array('/oud' => array('n' => 2, 'eerst' => '2026-11-01', 'laatst' => '2026-11-20'), '/anders' => array('n' => 1, 'eerst' => '2026-11-20', 'laatst' => '2026-11-20')), 'per adres hoe vaak, sinds wanneer en het laatst; verder niets');
gelijk(array_keys(hellogekko_404_tel($l, '/nieuw', '2026-12-25')), array('/nieuw'), 'wat dertig dagen niet gezien is valt eraf');
$vol = array(); for ($i = 0; $i < HELLOGEKKO_404_MAX; $i++) { $vol["/p$i"] = array('n' => $i === 7 ? 1 : 5, 'eerst' => '2026-11-10', 'laatst' => '2026-11-20'); }
$vol = hellogekko_404_tel($vol, '/erbij', '2026-11-21');
gelijk(array(count($vol), isset($vol['/p7']), isset($vol['/erbij'])), array(HELLOGEKKO_404_MAX, false, true), 'is de lijst vol, dan gaat het minst gevraagde adres eruit');
gelijk(hellogekko_404_overzicht($l, array('/anders' => array('naar' => '/x'))), array(array('pad' => '/oud', 'aantal' => 2, 'sinds' => '2026-11-01', 'laatst' => '2026-11-20')), 'het overzicht: de meest gevraagde eerst, zonder wat al doorgestuurd wordt');
$staat = array('/a' => array('naar' => '/b'));
gelijk(array(hellogekko_redirect_mag('/oud', '/nieuw', $staat), hellogekko_redirect_mag('/a', '/c', $staat)), array('', ''), 'een redirect die mag, ook een nieuw doel voor een adres dat al doorgestuurd wordt');
gelijk(array(hellogekko_redirect_mag('', '/x', $staat) !== '', hellogekko_redirect_mag('/', '/x', $staat), hellogekko_redirect_mag('/x', '', $staat) !== '', hellogekko_redirect_mag('/x', '/x', $staat) !== '', hellogekko_redirect_mag('/wp-admin/x', '/y', $staat) !== '', hellogekko_redirect_mag('/wp-login.php', '/y', $staat) !== ''),
    array(true, 'De voorpagina kan niet worden doorgestuurd.', true, true, true, true), 'niet de voorpagina, niet naar zichzelf, niet wat bij WordPress hoort, en nooit zonder doel');
gelijk(array(strpos(hellogekko_redirect_mag('/x', '/a', $staat), 'wordt zelf al doorgestuurd') !== false, strpos(hellogekko_redirect_mag('/b', '/c', $staat), 'Er wijst al een redirect naar dit adres (/a)') !== false), array(true, true), 'geen omweg: niet naar een adres dat zelf doorstuurt, en niet vanaf een adres waar al naar verwezen wordt');

// ── Updates tonen (2.1) ──
$dag = 86400; $nu = 1795000000;
$gezien = hellogekko_updates_gezien(array('elementor/elementor.php@4.5.0' => $nu - 9 * $dag, 'weg/weg.php@1.1' => $nu - 40 * $dag), array('elementor/elementor.php' => '4.5.0', 'wordpress-seo/wp-seo.php' => '29.0'), $nu);
gelijk($gezien, array('elementor/elementor.php@4.5.0' => $nu - 9 * $dag, 'wordpress-seo/wp-seo.php@29.0' => $nu), 'wat al klaarstond houdt zijn dag, wat nieuw is krijgt vandaag, wat niet meer klaarstaat valt af');
gelijk(hellogekko_updates_gezien(array('elementor/elementor.php@4.5.0' => $nu - 9 * $dag), array('elementor/elementor.php' => '4.5.1'), $nu), array('elementor/elementor.php@4.5.1' => $nu), 'een nieuwere versie van dezelfde plugin telt opnieuw vanaf vandaag');
gelijk(array(hellogekko_updates_gezien('kapot', array('a/a.php' => '2'), $nu), hellogekko_updates_gezien(array(), array(), $nu)), array(array('a/a.php@2' => $nu), array()), 'een kapotte lijst begint opnieuw; niets klaar is een lege lijst');
$staat = array('elementor/elementor.php' => array('Name' => 'Elementor', 'Version' => '4.4.1'), 'wordpress-seo/wp-seo.php' => array('Name' => 'Yoast SEO', 'Version' => '28.9'), 'contact-form-7/wp-contact-form-7.php' => array('Name' => 'Contact Form 7', 'Version' => '6.1'), 'bij/bij.php' => array('Name' => 'Al bij', 'Version' => '2.0'));
$klaar = array('wordpress-seo/wp-seo.php' => '29.0', 'elementor/elementor.php' => '4.5.0', 'contact-form-7/wp-contact-form-7.php' => '6.1.2', 'bij/bij.php' => '2.0', 'weg/weg.php' => '9.9');
$lijst = hellogekko_updates_lijst($staat, $klaar, array('elementor/elementor.php@4.5.0' => $nu - 9 * $dag, 'contact-form-7/wp-contact-form-7.php@6.1.2' => $nu - 31 * $dag - 3600, 'wordpress-seo/wp-seo.php@29.0' => $nu - 2 * $dag), array('wordpress-seo/wp-seo.php'), $nu);
gelijk(array_map(function ($x) { return array($x['naam'], $x['versie'], $x['nieuw'], $x['dagen'], $x['vanzelf']); }, $lijst), array(array('Contact Form 7', '6.1', '6.1.2', 31, false), array('Elementor', '4.4.1', '4.5.0', 9, false), array('Yoast SEO', '28.9', '29.0', 2, true)), 'de oudste eerst; wat al bij is of er niet meer op staat doet niet mee; erbij of WordPress hem vanzelf bijwerkt');
gelijk(array($lijst[0]['bestand'], $lijst[0]['sinds']), array('contact-form-7/wp-contact-form-7.php', gmdate('Y-m-d', $nu - 31 * $dag - 3600)), 'het bestand en de dag sinds wanneer');
$zonder = hellogekko_updates_lijst(array('a/a.php' => array('Name' => '', 'Version' => '1.0')), array('a/a.php' => '1.1'), array(), array(), $nu);
gelijk(array($zonder[0]['naam'], $zonder[0]['sinds'], $zonder[0]['dagen']), array('a/a.php', '', null), 'zonder naam het bestand; nog niet eerder gezien: geen dag en geen aantal dagen');
gelijk(hellogekko_updates_lijst($staat, array(), array(), array(), $nu), array(), 'niets klaar: een lege lijst');

echo "$n controles goed\n";
