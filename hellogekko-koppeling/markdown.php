<?php
/**
 * Een pagina als kale tekst voor AI (sinds 1.9). Vraagt een AI-assistent uitdrukkelijk om markdown (de kop Accept: text/markdown), dan
 * krijgt hij de titel en de tekst van de pagina zonder menu, opmaak en scripts. Een browser vraagt daar nooit om, dus een bezoeker
 * merkt er niets van.
 *
 * Het staat uit tot iemand het aanzet (HelloGekko, Instellingen). Er verandert niets aan WordPress zelf: de plugin haakt aan op het
 * moment vlak voor het thema de pagina tekent. Is er geen tekst te maken (de inhoud staat in een sjabloon van het thema), dan komt
 * de gewone pagina. Het antwoord gaat nooit de cache in, zodat een bezoeker het niet te zien kan krijgen.
 */
if (!defined('ABSPATH') && !defined('HELLOGEKKO_SCHEMA_TEST')) { exit; }

/** Vraagt de aanvraag om markdown? Alleen als text/markdown er uitdrukkelijk in staat, en niet met q=0 (dan wil de aanvrager het juist niet). */
function hellogekko_markdown_gevraagd($accept) {
    foreach (explode(',', strtolower((string) $accept)) as $deel) {
        $stukken = array_map('trim', explode(';', $deel));
        if ($stukken[0] !== 'text/markdown') { continue; }
        foreach (array_slice($stukken, 1) as $p) { if (preg_match('/^q=0(\.0*)?$/', $p)) { return false; } }
        return true;
    }
    return false;
}

/** Van de opgemaakte pagina naar kale tekst in markdown: koppen, alinea's, lijsten, links, vet en cursief, afbeeldingen met een beschrijving en tabellen als regels. */
function hellogekko_markdown_van_html($html) {
    $t = (string) $html;
    $t = preg_replace('#<(script|style|noscript|svg|form|iframe|template|button|select|nav)\b[^>]*>.*?</\1\s*>#is', ' ', $t); // wat geen tekst is, met alles erin
    $t = preg_replace('#<!--.*?-->#s', '', $t);
    $kaal = function ($s) { return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $s), ENT_QUOTES | ENT_HTML5, 'UTF-8'))); };
    // afbeeldingen: alleen met een beschrijving en een adres (een sierbeeld zegt een lezer niets)
    $t = preg_replace_callback('#<img\b[^>]*>#i', function ($m) use ($kaal) {
        $alt = preg_match('#\balt\s*=\s*("([^"]*)"|\'([^\']*)\')#i', $m[0], $a) ? $kaal(isset($a[3]) && $a[3] !== '' ? $a[3] : $a[2]) : '';
        $src = preg_match('#\bsrc\s*=\s*("([^"]*)"|\'([^\']*)\')#i', $m[0], $s) ? trim(isset($s[3]) && $s[3] !== '' ? $s[3] : $s[2]) : '';
        return ($alt !== '' && preg_match('#^https?://#i', $src)) ? ' ![' . str_replace(array('[', ']'), '', $alt) . '](' . $src . ') ' : ' ';
    }, $t);
    // links: de tekst met het adres; een link zonder tekst of naar iets anders dan een pagina wordt alleen zijn tekst
    $t = preg_replace_callback('#<a\b([^>]*)>(.*?)</a\s*>#is', function ($m) use ($kaal) {
        $tekst = preg_match('#!\[[^\]]*\]\([^)]*\)#', $m[2]) ? trim(strip_tags($m[2])) : $kaal($m[2]);
        $adres = preg_match('#\bhref\s*=\s*("([^"]*)"|\'([^\']*)\')#i', $m[1], $h) ? trim(html_entity_decode(isset($h[3]) && $h[3] !== '' ? $h[3] : $h[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
        if ($tekst === '') { return ' '; }
        return preg_match('#^(https?://|/|mailto:|tel:)#i', $adres) ? '[' . $tekst . '](' . str_replace(array(' ', ')'), array('%20', '%29'), $adres) . ')' : $tekst;
    }, $t);
    $t = preg_replace_callback('#<h([1-6])\b[^>]*>(.*?)</h\1\s*>#is', function ($m) use ($kaal) { $k = $kaal($m[2]); return $k === '' ? "\n\n" : "\n\n" . str_repeat('#', (int) $m[1]) . ' ' . $k . "\n\n"; }, $t);
    $t = preg_replace_callback('#<(strong|b)\b[^>]*>(.*?)</\1\s*>#is', function ($m) { $k = trim(strip_tags($m[2])); return $k === '' ? ' ' : '**' . $k . '**'; }, $t);
    $t = preg_replace_callback('#<(em|i)\b[^>]*>(.*?)</\1\s*>#is', function ($m) { $k = trim(strip_tags($m[2])); return $k === '' ? ' ' : '*' . $k . '*'; }, $t);
    $t = preg_replace('#<li\b[^>]*>#i', "\n- ", $t);
    $t = preg_replace('#</(td|th)\s*>\s*<(td|th)\b[^>]*>#i', ' | ', $t);
    $t = preg_replace('#<br\s*/?>#i', "\n", $t);
    $t = preg_replace('#</(p|div|section|article|header|footer|main|aside|ul|ol|table|tr|blockquote|figure|figcaption|pre|dl|dd|dt|details|summary)\s*>#i', "\n\n", $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $regels = array();
    foreach (preg_split('/\R/u', $t) as $r) { $regels[] = trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $r)); }
    $t = preg_replace("/\n{3,}/", "\n\n", implode("\n", $regels));
    while (preg_match("/(\n- [^\n]*)\n\n(- )/", $t)) { $t = preg_replace("/(\n- [^\n]*)\n\n(- )/", "$1\n$2", $t); } // punten van één lijst onder elkaar
    return trim($t);
}

/** De hele pagina: de titel als kop en daaronder de tekst. */
function hellogekko_markdown_pagina($titel, $tekst) {
    $titel = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $titel), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    return ($titel !== '' ? '# ' . $titel . "\n\n" : '') . $tekst . "\n";
}

// ───────────────────────────────── Vanaf hier: WordPress ─────────────────────────
if (!defined('ABSPATH')) { return; }

/**
 * Laat in de rij (9999): een plugin die een pagina afschermt of doorstuurt (een ledenomgeving, een onderhoudsscherm) is dan al geweest.
 * Alleen een geplaatste pagina zonder wachtwoord, alleen bij een gewone aanvraag (GET), alleen als er om markdown gevraagd is.
 */
add_action('template_redirect', function () {
    if (!function_exists('hellogekko_koppeling_optie') || !hellogekko_koppeling_optie('markdown')) { return; }
    if (!is_singular() || is_preview() || !isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'GET') { return; }
    if (!hellogekko_markdown_gevraagd(isset($_SERVER['HTTP_ACCEPT']) ? (string) $_SERVER['HTTP_ACCEPT'] : '')) { return; }
    $post = get_queried_object();
    if (!($post instanceof WP_Post) || $post->post_status !== 'publish' || post_password_required($post) || !is_post_type_viewable($post->post_type)) { return; }
    $tekst = hellogekko_markdown_van_html((string) apply_filters('the_content', $post->post_content));
    if ($tekst === '') { return; } // de tekst staat niet in de inhoud van de pagina: dan de gewone pagina
    if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); } // WP Rocket, W3 Total Cache, WP Super Cache en andere slaan dit antwoord dan niet op
    do_action('litespeed_control_set_nocache', 'HelloGekko: markdown voor AI');
    nocache_headers();
    header('Content-Type: text/markdown; charset=utf-8');
    header('Vary: Accept');
    header('X-Content-Type-Options: nosniff');
    echo hellogekko_markdown_pagina(get_the_title($post), $tekst);
    exit;
}, 9999);
