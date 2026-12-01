/* Het scherm 'Structured data' van HelloGekko Koppeling: de regels, één regel met zijn velden, en de proef op een echte pagina. */
(function () {
  'use strict';
  const C = window.HelloGekkoSchema, wortel = document.getElementById('hellogekko-schema');
  if (!C || !wortel) return;
  const SOORTEN = ['Article', 'BlogPosting', 'NewsArticle', 'WebPage', 'ItemPage', 'Book', 'FAQPage', 'Event', 'LocalBusiness', 'Product', 'Service', 'JobPosting', 'Person', 'Organization'];
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const api = (pad, body) => fetch(C.rest + pad, { method: body ? 'POST' : 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })
    .then(async r => { const j = await r.json().catch(() => ({})); if (!r.ok) throw new Error(j.message || 'Het lukte niet.'); return j; });

  let W = null, D = null, regels = [], open = null, stand = null, proef = null, proefPagina = null, melding = '', gelukt = '', proefKlok = null;

  // ── De woordenlijst van schema.org ──
  const ketens = {}, nazaten = {};
  const keten = s => ketens[s] || (ketens[s] = (function loop(k, uit) { if (uit.includes(k) || !W.klassen[k]) return uit; uit.push(k); W.klassen[k].forEach(o => loop(o, uit)); return uit; })(s, []));
  const veldenVan = soort => { const k = keten(soort); return Object.keys(W.velden).filter(n => W.velden[n][0].some(o => k.includes(o))); };
  const bereik = veld => (W.velden[veld] || [[], []])[1];
  const isWaarde = s => W.waarden.includes(s);
  const onder = soort => nazaten[soort] || (nazaten[soort] = Object.keys(W.klassen).filter(k => keten(k).includes(soort)));
  const soortenVoor = veld => { const uit = []; bereik(veld).filter(s => !isWaarde(s) && !W.keuzes[s]).forEach(s => onder(s).forEach(k => { if (!uit.includes(k)) uit.push(k); })); return uit; };
  const keuzesVoor = veld => bereik(veld).filter(s => W.keuzes[s]).flatMap(s => W.keuzes[s]);
  const google = soort => { let g = D.google.soorten[soort] || {}; if (g.zoals) g = D.google.soorten[g.zoals] || {}; return Object.assign({ toont: false, nodig: [], aanbevolen: [], let_op: '' }, g); };

  // ── Waar een regel voor geldt ──
  const soortInhoud = naam => D.soorten.find(s => s.naam === naam);
  function geldtVoor(r) {
    const w = r.waar || {};
    if (w.soort === 'site') return 'de hele site';
    if (w.soort === 'indeling') { const t = D.indelingen.find(i => i.naam === w.taxonomie), term = t && t.termen.find(x => String(x.id) === String(w.waarde)); return t ? (term ? `de pagina van ${term.naam} (${t.label.toLowerCase()})` : `de pagina van elke indeling onder ${t.label.toLowerCase()}`) : 'de pagina van een indeling'; }
    if (w.soort === 'posttype') { const s = soortInhoud(w.waarde); return s ? `alle ${s.label.toLowerCase()}` : `soort inhoud ${w.waarde}`; }
    if (w.soort === 'term') { const t = D.indelingen.find(i => i.naam === w.taxonomie), term = t && t.termen.find(x => String(x.id) === String(w.waarde)); return term ? `${t.label.toLowerCase()}: ${term.naam}` : 'een indeling'; }
    if (w.soort === 'pagina') { const een = D.soorten.flatMap(s => s.paginas || []).find(x => String(x.id) === String(w.waarde)); return een ? `de pagina ${een.titel}${een.id === D.voorpagina ? ' (voorpagina)' : ''}` : `één pagina (nummer ${w.waarde})`; }
    if (w.soort === 'veld') { const f = D.acf_alle.find(x => x.naam === w.waarde); return f ? `pagina’s waar ${f.label || f.naam} ${f.type === 'true_false' ? 'aan staat' : 'gevuld is'}` : `pagina’s waar het veld ${w.waarde} gevuld is`; }
    return 'nog niet gekozen';
  }
  const acfVelden = r => { const w = r.waar || {}; return w.soort === 'posttype' && soortInhoud(w.waarde) && soortInhoud(w.waarde).acf.some(f => !f.optie) ? soortInhoud(w.waarde).acf : D.acf_alle; }; // optie: een veld van de instellingen van de site, dat hoort bij elke soort inhoud
  const kiesOptie = (waarde, tekst, nu) => `<option value="${esc(waarde)}"${waarde === nu ? ' selected' : ''}>${esc(tekst)}</option>`;
  /** Eén pagina kiezen uit de pagina's van de site, per soort inhoud; de voorpagina staat bovenaan. Een pagina buiten de lijst kan op nummer. */
  function paginaKiezer(nu) {
    const alle = D.soorten.flatMap(s => s.paginas || []), voor = alle.find(x => x.id === D.voorpagina), gekozen = String(nu || '');
    const groepen = D.soorten.filter(s => (s.paginas || []).some(x => x.id !== D.voorpagina)).map(s => `<optgroup label="${esc(s.label)}">${s.paginas.filter(x => x.id !== D.voorpagina).map(x => kiesOptie(String(x.id), x.titel, gekozen)).join('')}</optgroup>`).join('');
    return `<select data-regel="waarde"><option value="">Kies een pagina…</option>${voor ? kiesOptie(String(voor.id), `Voorpagina: ${voor.titel}`, gekozen) : ''}${groepen}${gekozen && !alle.some(x => String(x.id) === gekozen) ? kiesOptie(gekozen, `Pagina nummer ${gekozen} (staat niet in de lijst)`, gekozen) : ''}<option value="__nummer">Een andere pagina, op nummer…</option></select>`;
  }
  /** Een veld van de site kiezen in plaats van typen: de velden van ACF met hun naam erbij, dan de eigen velden van WordPress. */
  function veldKiezer(kenmerk, nu, alleen) {
    const acf = D.acf_alle.filter(f => !alleen || alleen(f)), eigen = D.meta.filter(m => !D.acf_alle.some(f => f.naam === m)), bekend = acf.some(f => f.naam === nu) || eigen.includes(nu);
    return `<select ${kenmerk}><option value="">Kies een veld…</option>${acf.length ? `<optgroup label="Velden van ACF">${acf.map(f => kiesOptie(f.naam, `${f.label || f.naam} (${f.naam})`, nu)).join('')}</optgroup>` : ''}${eigen.length ? `<optgroup label="Eigen velden van WordPress">${eigen.map(m => kiesOptie(m, m, nu)).join('')}</optgroup>` : ''}${nu && !bekend ? kiesOptie(nu, `${nu} (staat niet in de lijst)`, nu) : ''}<option value="__ander">Een ander veld…</option></select>`;
  }
  /** Het veld van schema.org kiezen: wat Google gebruikt bovenaan, daaronder alles wat de soort kent. */
  function schemaVeldKiezer(soort, nu, g) {
    const alle = veldenVan(soort).sort(), top = g.nodig.concat(g.aanbevolen).filter(n => alle.includes(n));
    return `<select data-zet="veld"><option value="">Kies een veld…</option>${top.length ? `<optgroup label="Google gebruikt">${top.map(n => kiesOptie(n, n, nu)).join('')}</optgroup>` : ''}<optgroup label="Alle velden van ${esc(soort)}">${alle.map(n => kiesOptie(n, n, top.includes(nu) ? '' : nu)).join('')}</optgroup>${nu && !alle.includes(nu) ? kiesOptie(nu, `${nu} (hoort niet bij ${soort})`, nu) : ''}</select>`;
  }
  /** Een vaste tekst invullen met hulp: het juiste soort invoerveld, een voorbeeld, een regel uitleg, en een seintje als het niet lijkt te kloppen. */
  function vasteTekst(v) {
    const mag = bereik(v.veld), w = v.waarde || '', h = D.hulp[v.veld];
    const alleen = (...s) => mag.length > 0 && mag.every(m => s.includes(m));
    if (alleen('Boolean')) return { invoer: `<select data-zet="waarde"><option value="">Kies…</option>${kiesOptie('ja', 'Ja', w)}${kiesOptie('nee', 'Nee', w)}</select>`, hulp: '' };
    if (mag.includes('DateTime')) return { invoer: `<input type="datetime-local" data-zet="waarde" value="${esc(w.slice(0, 16))}">`, hulp: 'Datum en tijd. De tijdzone van de site komt er vanzelf bij.' };
    if (mag.includes('Date')) return { invoer: `<input type="date" data-zet="waarde" value="${esc(w.slice(0, 10))}">`, hulp: 'Een datum.' };
    if (alleen('Time')) return { invoer: `<input type="time" data-zet="waarde" value="${esc(w.slice(0, 5))}">`, hulp: 'Een tijd, bijvoorbeeld 09:00.' };
    if (alleen('Integer', 'Number', 'Float')) return { invoer: `<input type="number" step="any" data-zet="waarde" value="${esc(w)}" placeholder="${esc((h && h.voorbeeld) || 'een getal')}">`, hulp: (h && h.uitleg) || 'Een getal, zonder eenheid erachter.' };
    if (alleen('URL')) return { invoer: `<input type="url" data-zet="waarde" value="${esc(w)}" placeholder="https://…">`, hulp: (h && h.uitleg) || 'Een volledig adres, met https:// ervoor.', fout: w && !/^https?:\/\//.test(w) };
    if (!h) return { invoer: `<input type="text" data-zet="waarde" value="${esc(w)}" placeholder="de tekst">`, hulp: '' };
    const lijst = h.keuzes ? ` list="hg-hulp-${esc(v.veld)}"` : '';
    return { invoer: `<input type="text" data-zet="waarde" value="${esc(w)}" placeholder="${esc(h.voorbeeld || '')}"${lijst}>${h.keuzes ? `<datalist id="hg-hulp-${esc(v.veld)}">${h.keuzes.map(k => `<option value="${esc(k)}">`).join('')}</datalist>` : ''}`,
      hulp: `${h.uitleg || ''}${h.voorbeeld ? ` Bijvoorbeeld: ${h.voorbeeld}` : ''}`.trim(), fout: !!(w && h.patroon && !new RegExp(h.patroon).test(w)) };
  }

  // ── Eén veld in een regel ──
  const opPad = (r, pad) => String(pad).split('.').reduce((lijst, i, n, alle) => (n === alle.length - 1 ? lijst[Number(i)] : lijst[Number(i)].velden), r.velden);
  const lijstOpPad = (r, pad) => (pad === '' ? r.velden : opPad(r, pad).velden);
  // Welke onderliggende soort het meest voor de hand ligt bij een veld, en welke velden daar dan meteen onder klaarstaan.
  const VOORKEUR = { author: 'Person', address: 'PostalAddress', location: 'Place', jobLocation: 'Place', baseSalary: 'MonetaryAmount', offers: 'Offer', publisher: 'Organization', provider: 'Organization', organizer: 'Organization', hiringOrganization: 'Organization', worksFor: 'Organization', performer: 'Person', mainEntity: 'Question', acceptedAnswer: 'Answer', aggregateRating: 'AggregateRating', review: 'Review', geo: 'GeoCoordinates', brand: 'Brand', contactPoint: 'ContactPoint', openingHoursSpecification: 'OpeningHoursSpecification' };
  const STARTVELDEN = { PostalAddress: ['streetAddress', 'postalCode', 'addressLocality', 'addressCountry'], Place: ['name', 'address'], Offer: ['price', 'priceCurrency'], MonetaryAmount: ['currency', 'value'], GeoCoordinates: ['latitude', 'longitude'], Question: ['name', 'acceptedAnswer'], Answer: ['text'], OpeningHoursSpecification: ['dayOfWeek', 'opens', 'closes'], Organization: ['name', 'url'], Person: ['name'], Brand: ['name'], AggregateRating: ['ratingValue', 'reviewCount'], ContactPoint: ['telephone', 'email', 'contactType'], Review: ['reviewBody', 'author'] };
  const onderliggend = (naam, soort) => ({ veld: naam, bron: 'sub', soort, velden: (STARTVELDEN[soort] || []).filter(n => veldenVan(soort).includes(n)).map(n => nieuwVeld(n, soort, true)) });
  function nieuwVeld(naam, soort, binnen) {
    const vast = binnen ? null : { name: 'titel', headline: 'titel', title: 'titel', description: 'samenvatting', image: 'afbeelding', url: 'url', datePublished: 'datum', datePosted: 'datum', dateModified: 'gewijzigd' }[naam];
    if (vast) return { veld: naam, bron: 'wp', waarde: vast };
    if (naam === 'author' && !binnen) return { veld: naam, bron: 'sub', soort: 'Person', velden: [{ veld: 'name', bron: 'wp', waarde: 'auteur' }] };
    if (VOORKEUR[naam] && soortenVoor(naam).includes(VOORKEUR[naam])) return onderliggend(naam, VOORKEUR[naam]);
    const k = keuzesVoor(naam); if (k.length) return { veld: naam, bron: 'keuze', waarde: '' };
    const s = bereik(naam).filter(x => !isWaarde(x) && !W.keuzes[x]);
    if (s.length && !bereik(naam).some(isWaarde)) return onderliggend(naam, s[0]);
    return { veld: naam, bron: 'vast', waarde: '' };
  }
  function bronKeuzes(r, v, rijVelden) {
    const uit = []; const kies = (waarde, tekst) => `<option value="${esc(waarde)}"${waarde === bronWaarde(v) ? ' selected' : ''}>${esc(tekst)}</option>`;
    if (rijVelden) uit.push(`<optgroup label="Deze rij">${rijVelden.map(s => kies(`subveld:${s.naam}`, `Subveld · ${s.label || s.naam}`)).join('')}</optgroup>`);
    uit.push(`<optgroup label="De pagina">${Object.keys(D.wp).map(k => kies(`wp:${k}`, D.wp[k])).join('')}</optgroup>`);
    const woo = D.woo || {}; // de velden van WooCommerce (1.9): alleen als WooCommerce op de site aan staat
    if (Object.keys(woo).length) uit.push(`<optgroup label="WooCommerce (bij een product)">${Object.keys(woo).map(k => kies(`woo:${k}`, `WooCommerce · ${woo[k]}`)).join('')}</optgroup>`);
    if (v.bron === 'woo' && !woo[v.waarde]) uit.push(kies(bronWaarde(v), `WooCommerce · ${v.waarde} (WooCommerce staat niet aan)`));
    const acf = acfVelden(r), gewoon = acf.filter(f => !f.subvelden && !f.optie), site = acf.filter(f => !f.subvelden && f.optie), herhaal = acf.filter(f => f.subvelden);
    if (gewoon.length) uit.push(`<optgroup label="Velden van ACF">${gewoon.map(f => kies(`acf:${f.naam}`, `ACF · ${f.label || f.naam}`)).join('')}</optgroup>`);
    if (site.length) uit.push(`<optgroup label="Velden van ACF voor de hele site">${site.map(f => kies(`acf:${f.naam}`, `ACF · ${f.label || f.naam}`)).join('')}</optgroup>`);
    if (herhaal.length && !rijVelden) uit.push(`<optgroup label="Herhaalvelden van ACF">${herhaal.map(f => kies(`herhaal:${f.naam}`, `ACF herhaalveld · ${f.label || f.naam}${f.optie ? ' (hele site)' : ''}`)).join('')}</optgroup>`);
    if ((v.bron === 'acf' || v.bron === 'herhaal') && v.waarde && !acf.some(f => f.naam === v.waarde)) uit.push(kies(bronWaarde(v), `ACF · ${v.waarde} (staat niet in de lijst)`)); // een veld dat weg is of anders heet: laat zien wat de regel vraagt
    const anders = [kies('vast', 'Vaste tekst'), kies('meta', 'Eigen veld van WordPress')];
    if (D.acf && !rijVelden) anders.push(kies('nieuwacf', 'Een nieuw veld in ACF…'));
    if (keuzesVoor(v.veld).length) anders.push(kies('keuze', 'Keuze uit schema.org'));
    if (soortenVoor(v.veld).length) anders.push(kies('sub', 'Onderliggende soort'));
    uit.push(`<optgroup label="Anders">${anders.join('')}</optgroup>`);
    return uit.join('');
  }
  /** Welke soort veld van ACF past bij een veld van schema.org: een datum wordt een datumkiezer, een getal een getal. */
  const acfSoort = veld => { const mag = bereik(veld), alleen = (...s) => mag.length > 0 && mag.every(m => s.includes(m)); return mag.includes('DateTime') ? 'date_time_picker' : mag.includes('Date') ? 'date_picker' : alleen('Time') ? 'time_picker' : alleen('Boolean') ? 'true_false' : alleen('Integer', 'Number', 'Float') ? 'number' : alleen('URL') ? 'url' : mag.includes('ImageObject') ? 'image' : veld === 'email' ? 'email' : ['description', 'text', 'articleBody', 'abstract'].includes(veld) ? 'textarea' : 'text'; };
  /** Een nieuw veld in ACF met één klik (1.5): de plugin maakt het aan op de plek waar de regel voor geldt, en dit veld haalt er daarna zijn waarde uit. */
  function maakVeld(r, v) {
    const type = acfSoort(v.veld), label = (prompt(`Hoe heet het nieuwe veld? Het wordt een veld van de soort ${D.veldsoorten[type]} in ACF, op de plek waar deze regel voor geldt.`, '') || '').trim();
    if (!label) { teken(); return; }
    api('velden', { label, type, waar: r.waar, pagina: proef && proef.pagina ? proef.pagina.id : 0 })
      .then(nieuw => api('regels').then(j => { D = j; v.bron = 'acf'; v.waarde = nieuw.naam; gelukt = `Het veld ${nieuw.label} staat in ACF, in de groep ${nieuw.groep}. Het is nog leeg: vul het op de pagina’s waar het bij hoort.`; }), e => { melding = e.message; })
      .then(() => { teken(); vraagProef(); });
  }
  const bronWaarde = v => (['wp', 'woo', 'acf', 'herhaal', 'subveld'].includes(v.bron) ? `${v.bron}:${v.waarde || ''}` : v.bron);
  const kort = w => { const s = typeof w === 'string' ? w : JSON.stringify(w); return s == null ? '' : s.length > 70 ? `${s.slice(0, 70)}…` : s; };
  /** Waar een veld zijn waarde vandaan haalt, in woorden. */
  function bronNaam(v) {
    if (v.bron === 'wp') return D.wp[v.waarde] || 'nog niets gekozen';
    if (v.bron === 'woo') return (D.woo || {})[v.waarde] ? `${D.woo[v.waarde]}, uit WooCommerce` : 'een veld van WooCommerce, maar WooCommerce staat niet aan';
    if (v.bron === 'acf' || v.bron === 'herhaal') { const f = D.acf_alle.find(x => x.naam === v.waarde); return !v.waarde ? 'nog geen veld gekozen' : `het veld ${f ? f.label || f.naam : v.waarde} van ACF${f && f.optie ? ', in de instellingen van de site' : ''}`; }
    if (v.bron === 'meta') return v.waarde ? `het eigen veld ${v.waarde}` : 'nog geen veld gekozen';
    return v.bron === 'keuze' ? 'nog niets gekozen' : 'de vaste tekst is leeg';
  }
  /** Welke velden van de regel op de pagina van de proef niets opleveren: [ { pad, bron } ]. In de rijen van een herhaalveld kijken we niet. */
  function leegOp(velden, blok, pad) {
    const een = Array.isArray(blok) ? blok[0] : blok;
    return velden.filter(v => v.veld).flatMap(v => {
      const p = pad ? `${pad}.${v.veld}` : v.veld, w = een ? een[v.veld] : undefined;
      return v.bron === 'sub' ? leegOp(v.velden || [], w, p) : w === undefined ? [{ pad: p, bron: bronNaam(v) }] : [];
    });
  }
  /** Staat een veld dat ontbreekt wel dieper in de regel? Dan waar: Google zoekt het direct onder de soort. */
  const dieper = (velden, naam, pad) => velden.filter(v => v.bron === 'sub' && v.velden).reduce((uit, v) => uit || (v.velden.some(x => x.veld === naam) ? `${pad}${v.veld}` : dieper(v.velden, naam, `${pad}${v.veld}.`)), '');

  function veldRijen(r, velden, soort, pad, blok, rijVelden) {
    const g = pad === '' ? google(soort) : { nodig: [], aanbevolen: [] };
    return velden.map((v, i) => {
      const p = pad === '' ? String(i) : `${pad}.${i}`, waarde = blok && !Array.isArray(blok) ? blok[v.veld] : (Array.isArray(blok) && blok[0] ? blok[0][v.veld] : undefined);
      const leeg = waarde === undefined && v.veld && v.bron !== 'sub' && !rijVelden && proef && proef.voor === open && proef.pagina; // de proef is er, en dit veld levert op die pagina niets op
      let extra = '', hulp = '';
      if (v.bron === 'vast') { const t = vasteTekst(v); extra = t.invoer; hulp = t.hulp ? `<small class="hg-hulp${t.fout ? ' fout' : ''}">${t.fout ? 'Dit lijkt niet te kloppen. ' : ''}${esc(t.hulp)}</small>` : ''; }
      else if (v.bron === 'meta') extra = veldKiezer('data-zet="waarde"', v.waarde);
      else if (v.bron === 'keuze') extra = `<select data-zet="waarde"><option value="">Kies…</option>${keuzesVoor(v.veld).map(k => kiesOptie(k, k, v.waarde)).join('')}</select>`;
      else if (v.bron === 'sub') extra = soortKiezer(v);
      else if (v.bron === 'herhaal') {
        const f = acfVelden(r).find(x => x.naam === v.waarde), subs = (f && f.subvelden) || [];
        extra = `<select data-zet="rijvorm"><option value="">Per rij: een onderliggende soort</option>${subs.map(s => `<option value="${esc(s.naam)}"${!v.soort && v.subveld === s.naam ? ' selected' : ''}>Per rij: subveld ${esc(s.label || s.naam)}</option>`).join('')}</select>${v.soort || !v.subveld ? soortKiezer(v) : ''}`;
      }
      const chip = g.nodig.includes(v.veld) ? '<span class="hg-chip nodig">nodig voor Google</span>' : g.aanbevolen.includes(v.veld) ? '<span class="hg-chip">aanbevolen</span>' : W.proef.includes(v.veld) ? '<span class="hg-chip proef">in proef bij schema.org</span>' : '';
      const diep = (v.bron === 'sub' || (v.bron === 'herhaal' && v.soort)) && v.soort && W.klassen[v.soort];
      const f = v.bron === 'herhaal' ? acfVelden(r).find(x => x.naam === v.waarde) : null;
      return `<div class="hg-veld" data-pad="${p}"><div class="hg-rij">
        <span class="hg-naam">${schemaVeldKiezer(soort, v.veld, g)}${chip}</span>
        <span class="hg-bronvak"><span class="hg-bron"><select data-zet="bron">${bronKeuzes(r, v, rijVelden)}</select>${extra}</span>${hulp}</span>
        <span class="hg-voorbeeld${leeg ? ' leeg' : ''}" title="${esc(leeg ? `Leeg op deze pagina: ${bronNaam(v)}` : kort(waarde))}">${leeg ? 'leeg' : esc(kort(waarde))}</span>
        <button type="button" class="button-link hg-weg" data-actie="veld-weg" aria-label="Haal dit veld weg">×</button></div>
        ${diep ? `<div class="hg-onder"><div class="hg-onder-kop">${esc(v.soort)}${v.bron === 'herhaal' ? ', per rij' : ''}</div>${veldRijen(r, v.velden || (v.velden = []), v.soort, p, waarde, v.bron === 'herhaal' ? ((f && f.subvelden) || []) : rijVelden)}<button type="button" class="button button-small" data-actie="veld-bij" data-pad="${p}">Veld toevoegen</button></div>` : ''}
      </div>`;
    }).join('');
  }
  /** De onderliggende soort kiezen: een lijst als die te overzien is, anders typen met suggesties (bij 'about' mag bijna alles). */
  function soortKiezer(v) {
    const s = soortenVoor(v.veld);
    if (s.length <= 80) return `<select data-zet="soort">${s.map(x => kiesOptie(x, x, v.soort)).join('')}${v.soort && !s.includes(v.soort) ? kiesOptie(v.soort, v.soort, v.soort) : ''}</select>`;
    return `<input type="text" data-zet="soort" list="hg-soorten-${esc(v.veld)}" value="${esc(v.soort)}" placeholder="typ een soort"><datalist id="hg-soorten-${esc(v.veld)}">${s.slice(0, 400).map(x => `<option value="${esc(x)}">`).join('')}</datalist>`;
  }

  // De status van een regel, zoals bij een bericht (1.8.1): alleen wat gepubliceerd is staat op de site. Een regel van vóór 1.8.1 heeft alleen aan of uit.
  const STATUSSEN = ['gepubliceerd', 'beoordeling', 'concept'];
  const statusVan = r => (STATUSSEN.includes(r.status) ? r.status : r.aan ? 'gepubliceerd' : 'concept');
  const statusNaam = s => ((D && D.statussen) || { gepubliceerd: 'Gepubliceerd', beoordeling: 'Wachtend op review', concept: 'Concept' })[s];
  let toon = 'alle'; // het filter boven de lijst, zoals bij berichten
  // ── Het overzicht ──
  function tekenOverzicht() {
    const rij = (r, i) => {
      const s = stand && stand[r.id], g = google(r.soort);
      const uitgezet = s && s.uitgezet ? ` <span class="hg-zacht">${s.uitgezet} uitgezet</span>` : '';
      const st = !s ? '<span class="hg-chip">…</span>' : s.nergens ? '<span class="hg-chip let" title="Op geen enkele pagina zijn de velden van deze regel gevuld.">nog nergens gevuld</span>' : s.perPagina ? `<span class="hg-chip ${s.compleet === s.totaal ? 'goed' : 'let'}" title="Deze regel haalt zijn gegevens van de pagina zelf. Geteld zijn de pagina’s waar ze gevuld zijn.">${s.compleet === s.totaal ? `compleet op ${s.totaal} ${s.totaal === 1 ? 'pagina' : 'pagina’s'}` : `${s.compleet} van ${s.totaal} pagina’s compleet`}</span>` : !s.totaal ? '<span class="hg-chip let">geen pagina’s</span>' : s.compleet === s.totaal ? `<span class="hg-chip goed">${s.totaal === 1 ? 'compleet' : `${s.compleet} van ${s.totaal} compleet`}</span>` : `<span class="hg-chip let">${s.compleet} van ${s.totaal} compleet</span>`;
      const staat = statusVan(r) === 'gepubliceerd' ? '' : ` — <span class="post-state">${esc(statusNaam(statusVan(r)))}</span>`; // zoals WordPress het bij een bericht doet: de status achter de titel, behalve bij gepubliceerd
      return `<tr><td><strong><a href="#" data-actie="bewerk" data-i="${i}">${esc(r.naam)}</a>${staat}</strong></td><td>${esc(geldtVoor(r))}</td><td><code>${esc(r.soort)}</code>${g.toont ? '' : ' <span class="hg-zacht">niet in Google</span>'}</td><td>${st}${uitgezet}</td>
        <td><a href="#" data-actie="bewerk" data-i="${i}">Bewerk</a> · <a href="#" class="hg-rood" data-actie="weg" data-i="${i}">Verwijder</a></td></tr>`;
    };
    const mist = regels.filter(r => stand && stand[r.id] && stand[r.id].mist.length).map(r => `<details class="hg-mist"><summary>${esc(r.naam)}: ${stand[r.id].mist.length} ${stand[r.id].mist.length === 1 ? 'pagina mist' : 'pagina’s missen'} iets</summary><ul>${stand[r.id].mist.map(m => `<li><a href="${esc(m.bewerk || m.adres)}">${esc(m.titel)}</a>: ${esc(m.mist.join(', '))}</li>`).join('')}</ul></details>`).join('');
    wortel.innerHTML = `${melding ? `<div class="notice notice-success inline"><p>${esc(melding)}</p></div>` : ''}
      <p class="hg-zacht">schema.org ${esc(D.versie)}. ${D.yoast ? 'Yoast staat aan: de regels vullen aan wat Yoast uitstuurt, er komt geen dubbele set.' : 'Yoast staat niet aan: de plugin zet de gegevens zelf in de pagina.'} ${D.acf ? 'ACF staat aan.' : 'ACF staat niet aan: velden van ACF zijn niet te kiezen.'}</p>
      <ul class="subsubsub hg-filter">${[['alle', 'Alle', regels.length]].concat(STATUSSEN.map(x => [x, statusNaam(x), regels.filter(r => statusVan(r) === x).length]).filter(x => x[2])).map(([id, naam, n]) => `<li><a href="#" data-actie="toon" data-toon="${id}"${toon === id ? ' class="current"' : ''}>${esc(naam)} <span class="count">(${n})</span></a></li>`).join(' | ')}</ul>
      <table class="widefat striped hg-tabel"><thead><tr><th>Regel</th><th>Geldt voor</th><th>Soort</th><th>Stand</th><th></th></tr></thead><tbody>${regels.length ? regels.map((r, i) => (toon === 'alle' || statusVan(r) === toon ? rij(r, i) : '')).join('') : '<tr><td colspan="5">Er zijn nog geen regels.</td></tr>'}</tbody></table>
      <p><button type="button" class="button button-primary" data-actie="nieuw">Nieuwe regel</button></p>${mist ? `<h2>Wat ontbreekt</h2><p class="hg-zacht">Mist een pagina een veld dat verplicht is, dan toont de plugin daar niets. Vul het veld op de pagina, of pas de regel aan.</p>${mist}` : ''}`;
  }

  // ── Eén regel ──
  function tekenRegel() {
    const r = regels[open], w = r.waar, g = google(r.soort);
    const soortKeuze = `<select data-regel="soort">${SOORTEN.map(s => `<option${s === r.soort ? ' selected' : ''}>${s}</option>`).join('')}${SOORTEN.includes(r.soort) ? '' : `<option selected>${esc(r.soort)}</option>`}<option value="__ander">Een andere soort…</option></select>`;
    const waarKeuze = `<select data-regel="waar"><option value="posttype"${w.soort === 'posttype' ? ' selected' : ''}>Alle pagina’s van een soort inhoud</option><option value="term"${w.soort === 'term' ? ' selected' : ''}>Pagina’s in een categorie of andere indeling</option><option value="pagina"${w.soort === 'pagina' ? ' selected' : ''}>Eén pagina</option><option value="veld"${w.soort === 'veld' ? ' selected' : ''}>Pagina’s waar een eigen veld aan staat</option><option value="indeling"${w.soort === 'indeling' ? ' selected' : ''}>De pagina van een categorie of andere indeling zelf</option><option value="site"${w.soort === 'site' ? ' selected' : ''}>De hele site</option></select>`;
    const waarde = w.soort === 'posttype' ? `<select data-regel="waarde">${D.soorten.map(s => `<option value="${esc(s.naam)}"${s.naam === w.waarde ? ' selected' : ''}>${esc(s.label)}</option>`).join('')}</select>`
      : w.soort === 'term' ? `<select data-regel="term"><option value="">Kies…</option>${D.indelingen.map(t => `<optgroup label="${esc(t.label)}">${t.termen.map(x => `<option value="${esc(t.naam)}|${x.id}"${t.naam === w.taxonomie && String(x.id) === String(w.waarde) ? ' selected' : ''}>${esc(x.naam)}</option>`).join('')}</optgroup>`).join('')}</select>`
      : w.soort === 'indeling' ? `<select data-regel="term"><option value="">Kies…</option>${D.indelingen.map(t => `<optgroup label="${esc(t.label)}">${kiesOptie(`${t.naam}|`, `Elke pagina onder ${t.label.toLowerCase()}`, t.naam === w.taxonomie && !w.waarde ? `${t.naam}|` : '')}${t.termen.map(x => kiesOptie(`${t.naam}|${x.id}`, `Alleen ${x.naam}`, t.naam === w.taxonomie ? `${t.naam}|${w.waarde}` : '')).join('')}</optgroup>`).join('')}</select>`
      : w.soort === 'pagina' ? paginaKiezer(w.waarde)
      : w.soort === 'veld' ? veldKiezer('data-regel="waarde"', w.waarde, f => !f.optie) : ''; // een veld van de instellingen van de site staat niet op een pagina aan of uit
    const alle = veldenVan(r.soort).sort(), ontbreekt = g.nodig.concat(g.aanbevolen).filter(n => W.velden[n] && !r.velden.some(v => v.veld === n));
    const p = proef && proef.voor === open ? proef : null;
    wortel.innerHTML = `<p><a href="#" data-actie="terug">← Alle regels</a></p>${melding ? `<div class="notice notice-error inline"><p>${esc(melding)}</p></div>` : ''}${gelukt ? `<div class="notice notice-success inline"><p>${esc(gelukt)}</p></div>` : ''}
      <div class="hg-twee"><div class="hg-links">
        <div class="hg-kaart"><div class="hg-kop3"><label>Naam<input type="text" data-regel="naam" value="${esc(r.naam)}"></label><label>Soort gegevens${soortKeuze}</label><label>Geldt voor${waarKeuze}${waarde}</label></div>
          ${g.let_op ? `<p class="hg-letop">${esc(g.let_op)}</p>` : ''}</div>
        <div class="hg-kaart"><div class="hg-tabelkop"><span>Veld van schema.org</span><span>Komt uit</span><span>Op een echte pagina</span><span></span></div>
          ${veldRijen(r, r.velden, r.soort, '', p && p.blok, null) || '<p class="hg-zacht">Nog geen velden.</p>'}
          <p class="hg-knoppen"><button type="button" class="button" data-actie="veld-bij" data-pad="">Veld toevoegen</button>${ontbreekt.length ? ` <button type="button" class="button" data-actie="google-bij">Zet de velden die Google gebruikt erbij (${ontbreekt.length})</button>` : ''}</p>
          <details class="hg-alle"><summary>Toon alle ${alle.length} velden van ${esc(r.soort)}</summary><div>${alle.map(n => `<button type="button" class="button-link" data-actie="veld-kies" data-naam="${esc(n)}">${esc(n)}</button>`).join(' ')}</div></details></div>
        <p><label>Status <select data-regel="status">${STATUSSEN.map(x => `<option value="${x}"${statusVan(r) === x ? ' selected' : ''}>${esc(statusNaam(x))}</option>`).join('')}</select></label> <button type="button" class="button button-primary" data-actie="bewaar">Bewaar de regel</button></p><p class="hg-zacht">Alleen een gepubliceerde regel staat op de site.</p>
      </div><div class="hg-rechts"><div class="hg-kaart"><h2>De proef</h2>${tekenProef(p, g, r)}</div></div></div>`;
  }
  function tekenProef(p, g, r) {
    if (!p) return '<p class="hg-zacht">Bezig…</p>';
    if (p.fout) return `<p class="hg-rood">${esc(p.fout)}</p>`;
    if (!p.pagina) return '<p class="hg-zacht">Er is nog geen pagina die onder deze regel valt.</p>';
    const leeg = leegOp(r.velden, p.blok, '');
    const misplaatst = p.mist.filter(n => !r.velden.some(v => v.veld === n)).map(n => [n, dieper(r.velden, n, '')]).filter(x => x[1]).map(([n, waar]) => `<p class="hg-letop"><code>${esc(n)}</code> staat in deze regel onder <code>${esc(waar)}</code>. Google zoekt het direct onder ${esc(r.soort)}: voeg het veld <code>${esc(n)}</code> daar toe, naast <code>${esc(waar.split('.')[0])}</code>.</p>`).join('');
    const test = p.pagina.adres ? `<a class="button button-small" target="_blank" rel="noopener" href="https://search.google.com/test/rich-results?url=${encodeURIComponent(p.pagina.adres)}">Test bij Google</a> <a class="button button-small" target="_blank" rel="noopener" href="https://validator.schema.org/#url=${encodeURIComponent(p.pagina.adres)}">Test bij schema.org</a>` : '';
    const kies = (p.paginas || []).length > 1 ? `<p class="hg-zacht"><label>Deze regel levert op ${p.paginas.length}${p.paginas.length === 25 ? ' of meer' : ''} pagina’s iets op. Proef op <select data-proef-pagina>${p.paginas.map(x => `<option value="${x.id}"${x.id === p.pagina.id ? ' selected' : ''}>${esc(x.titel)}</option>`).join('')}</select></label></p>` : '';
    const nergens = r.waar.soort === 'site' && !p.pagina.id && !p.blok ? '<p class="hg-zacht">Deze regel geldt voor de hele site, maar op geen enkele pagina zijn zijn velden gevuld. Vul ze op een pagina, dan staat die pagina hier.</p>' : '';
    return `${kies}${nergens}<p class="hg-zacht">Op de pagina <a href="${esc(p.pagina.adres)}" target="_blank" rel="noopener">${esc(p.pagina.titel)}</a>:</p>
      ${p.blok ? `<pre class="hg-json">${esc(JSON.stringify(p.blok, null, 2))}</pre>` : '<p class="hg-zacht">Alle velden zijn leeg op deze pagina.</p>'}
      <p>${p.mist.length ? `<span class="hg-chip let">Mist: ${esc(p.mist.join(', '))}</span>` : p.blok ? `<span class="hg-chip goed">${g.toont ? 'Compleet voor Google' : 'Compleet'}</span>` : ''}</p>
      ${p.mist.length ? '<p class="hg-zacht">Zolang dit ontbreekt toont de plugin op deze pagina niets van deze regel.</p>' : ''}${misplaatst}${leeg.length ? `<details class="hg-leeg" open><summary>Leeg op deze pagina (${leeg.length})</summary><ul>${leeg.map(l => `<li><code>${esc(l.pad)}</code>: ${esc(l.bron)}</li>`).join('')}</ul><p class="hg-zacht">Een leeg veld komt niet in de gegevens. De plugin kijkt eerst op de pagina zelf en dan in de instellingen van de site.</p></details>` : ''}<p>${test}</p><p class="hg-zacht">De testen bij Google en schema.org kijken naar de pagina zoals hij nu op de site staat, dus naar de regel zoals hij bewaard is.</p>`;
  }
  function vraagProef() {
    clearTimeout(proefKlok); const voor = open;
    proefKlok = setTimeout(() => api('regels/proef', { regel: regels[voor], pagina: proefPagina && proefPagina.voor === voor ? proefPagina.id : 0 }).then(j => { proef = Object.assign({ voor }, j); }, e => { proef = { voor, fout: e.message }; }).then(() => { if (open === voor && !wortel.contains(document.activeElement)) tekenRegel(); else if (open === voor) werkProefBij(); }), 350);
  }
  function werkProefBij() { const el = wortel.querySelector('.hg-rechts .hg-kaart'); if (el && proef) el.innerHTML = `<h2>De proef</h2>${tekenProef(proef, google(regels[open].soort), regels[open])}`; }

  const teken = () => (open === null ? tekenOverzicht() : tekenRegel());
  const haalStand = () => api('regels/stand').then(j => { stand = j; if (open === null) tekenOverzicht(); }).catch(() => {});
  const bewaar = () => api('regels', { regels }).then(j => { regels = j.regels; });

  // ── Wat de mens doet ──
  wortel.addEventListener('click', e => {
    const el = e.target.closest('[data-actie]'); if (!el) return; e.preventDefault(); melding = ''; gelukt = '';
    const actie = el.dataset.actie, i = Number(el.dataset.i), r = open === null ? null : regels[open];
    if (actie === 'toon') { toon = e.target.closest('[data-toon]').dataset.toon; teken(); }
    else if (actie === 'nieuw') { regels.push({ id: '', naam: 'Nieuwe regel', status: 'concept', aan: false, soort: 'Article', waar: { soort: 'posttype', waarde: (D.soorten[0] || {}).naam || 'post', taxonomie: '' }, velden: [] }); open = regels.length - 1; proef = null; teken(); vraagProef(); }
    else if (actie === 'bewerk') { open = i; proef = null; teken(); vraagProef(); }
    else if (actie === 'terug') { api('regels').then(j => { D = j; regels = j.regels; open = null; teken(); haalStand(); }); }
    else if (actie === 'weg') { if (confirm(`De regel "${regels[i].naam}" verwijderen?`)) { regels.splice(i, 1); bewaar().then(() => { melding = 'De regel is verwijderd.'; teken(); haalStand(); }); } }
    else if (actie === 'bewaar') { bewaar().then(() => { melding = 'De regel is bewaard.'; open = null; stand = null; teken(); haalStand(); }, err => { melding = err.message; teken(); }); }
    else if (actie === 'veld-bij') { lijstOpPad(r, el.dataset.pad).push({ veld: '', bron: 'vast', waarde: '' }); teken(); }
    else if (actie === 'veld-kies') { r.velden.push(nieuwVeld(el.dataset.naam, r.soort)); teken(); vraagProef(); }
    else if (actie === 'google-bij') { const g = google(r.soort); g.nodig.concat(g.aanbevolen).filter(n => W.velden[n] && !r.velden.some(v => v.veld === n)).forEach(n => r.velden.push(nieuwVeld(n, r.soort))); teken(); vraagProef(); }
    else if (actie === 'veld-weg') { const pad = el.closest('.hg-veld').dataset.pad, delen = pad.split('.'), nr = Number(delen.pop()); lijstOpPad(r, delen.join('.')).splice(nr, 1); teken(); vraagProef(); }
  });
  wortel.addEventListener('change', e => {
    const el = e.target;
    if (el.dataset.proefPagina !== undefined && open !== null) { proefPagina = { voor: open, id: Number(el.value) }; vraagProef(); return; } // bij een regel voor de hele site: proeven op een andere pagina waar hij iets oplevert
    if (open === null) return; const r = regels[open];
    if (el.dataset.regel) {
      const wat = el.dataset.regel;
      if (wat === 'naam') r.naam = el.value;
      else if (wat === 'status') { r.status = el.value; r.aan = el.value === 'gepubliceerd'; }
      else if (wat === 'soort') { let s = el.value; if (s === '__ander') s = (prompt('Welke soort van schema.org? Bijvoorbeeld Course, Recipe of Review.') || '').trim(); if (W.klassen[s]) r.soort = s; else if (s) melding = `schema.org kent de soort "${s}" niet.`; }
      else if (wat === 'waar') { r.waar = { soort: el.value, waarde: el.value === 'posttype' ? ((D.soorten[0] || {}).naam || '') : '', taxonomie: '' }; if (el.value === 'indeling' && r.soort === 'Article' && !r.velden.length) r.soort = 'CollectionPage'; } // de pagina van een indeling is een verzamelpagina
      else if (wat === 'waarde' && el.value === '__nummer') r.waar.waarde = (prompt('Het nummer van de pagina, zoals het in het adres staat als je de pagina bewerkt (post=…).') || '').replace(/\D/g, '');
      else if (wat === 'waarde') r.waar.waarde = el.value === '__ander' ? (prompt('De naam van het veld, zoals hij in de database staat (bijvoorbeeld is_regio).') || '').trim().replace(/[^A-Za-z0-9_-]/g, '') : el.value;
      else if (wat === 'term') { const [tax, id] = el.value.split('|'); r.waar.taxonomie = tax || ''; r.waar.waarde = id || ''; }
      teken(); vraagProef(); return;
    }
    const rij = el.closest('.hg-veld'); if (!rij || !el.dataset.zet) return;
    const v = opPad(r, rij.dataset.pad), zet = el.dataset.zet; melding = ''; gelukt = '';
    if (zet === 'bron' && el.value === 'nieuwacf') { maakVeld(r, v); return; }
    if (zet === 'veld') { const naam = el.value.trim(); if (!v.veld && W.velden[naam]) Object.assign(v, nieuwVeld(naam, r.soort)); else v.veld = naam; }
    else if (zet === 'bron') { const [bron, ...rest] = el.value.split(':'); v.bron = bron; v.waarde = rest.join(':'); if (bron === 'sub') { const klaar = onderliggend(v.veld, v.soort || VOORKEUR[v.veld] || soortenVoor(v.veld)[0] || ''); v.soort = klaar.soort; v.velden = v.velden && v.velden.length ? v.velden : klaar.velden; } if (bron === 'herhaal') { v.velden = v.velden || []; v.soort = v.soort || VOORKEUR[v.veld] || bereik(v.veld).filter(x => !isWaarde(x) && !W.keuzes[x])[0] || ''; v.subveld = ''; } if (bron === 'keuze') v.waarde = ''; }
    else if (zet === 'rijvorm') { v.subveld = el.value; if (el.value) v.soort = ''; else v.soort = bereik(v.veld).filter(x => !isWaarde(x) && !W.keuzes[x])[0] || ''; }
    else if (zet === 'waarde' && el.value === '__ander') v.waarde = (prompt('De naam van het veld, zoals hij in de database staat.') || '').trim().replace(/[^A-Za-z0-9_-]/g, '');
    else v[zet] = el.value.trim();
    teken(); vraagProef();
  });

  Promise.all([fetch(C.woordenlijst).then(r => r.json()), api('regels')]).then(([w, d]) => { W = w; D = d; regels = d.regels; teken(); haalStand(); })
    .catch(e => { wortel.innerHTML = `<div class="notice notice-error inline"><p>Het scherm kon niet laden: ${esc(e.message)}</p></div>`; });
})();
