// Klicktest des Backends „Buchungen“ in einer lokalen Umgebung (nie gegen eine Live-Seite: legt eine Buchung an).
// Aus einem Kundenprojekt aufrufen (nutzt dessen puppeteer-core):
//   node ../../hypetech-buchung/tests/browser/backend.mjs http://localhost:8896 [benutzer] [passwort]
// Ablauf über die echten Formulare (Nonce, admin-post.php, Redirect, Meldung): Buchung von Hand anlegen →
// Zeit ändern → im Kalender sehen → Sperrzeit darüber (Warnung) und wieder löschen → in der Liste suchen →
// stornieren. Dazu jedes Stammdaten-Formular unverändert speichern: danach müssen alle Felder gleich sein.
// PHP-Hinweise landen bei wp-env im debug.log (WP_DEBUG_DISPLAY aus) – dort danach nachsehen.
// Bild der Zeitleiste: Umgebungsvariable HTB_SCREENSHOT=<pfad.png>.
import { createRequire } from 'node:module';
import { existsSync } from 'node:fs';

const require = createRequire(process.cwd() + '/package.json');
const puppeteer = require('puppeteer-core');
const [basis, benutzer = 'admin', passwort = 'password'] = process.argv.slice(2);
if (!basis || !/^http:\/\/(localhost|127\.0\.0\.1)[:/]/.test(basis)) {
	console.error('Aufruf: node backend.mjs http://localhost:<port> [benutzer] [passwort] (nur lokal)');
	process.exit(2);
}
const chrome = ['C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', '/usr/bin/google-chrome', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'].find((p) => existsSync(p));
const admin = (seite, args = {}) => `${basis.replace(/\/$/, '')}/wp-admin/admin.php?${new URLSearchParams({ page: seite, ...args })}`;

let fehler = 0;
let anzahl = 0;
const pruefe = (ist, soll, titel) => {
	anzahl++;
	if (JSON.stringify(ist) !== JSON.stringify(soll)) {
		fehler++;
		console.log(`FEHLER ${titel}:\n  ist      ${JSON.stringify(ist)}\n  erwartet ${JSON.stringify(soll)}`);
	}
};

const b = await puppeteer.launch({ executablePath: chrome, headless: true });
const p = await b.newPage();
await p.setViewport({ width: 1280, height: 1000 });
const js = [];
p.on('pageerror', (e) => js.push(String(e)));
p.on('dialog', (d) => d.accept());
const meldung = () => p.$$eval('.notice p', (x) => x.map((e) => e.textContent.trim()).join(' | '));
const absenden = (knopf) => Promise.all([p.waitForNavigation({ waitUntil: 'networkidle0' }), p.click(knopf)]);
const setze = (sel, wert) => p.$eval(sel, (e, w) => { e.value = w; e.dispatchEvent(new Event('change', { bubbles: true })); }, wert);

// Anmelden.
await p.goto(`${basis}/wp-login.php`, { waitUntil: 'networkidle0' });
await p.type('#user_login', benutzer);
await p.type('#user_pass', passwort);
await absenden('#wp-submit');

// Testtag: erster Freitag ab 1. Mai des nächsten Saisonjahres (Konstanz Fr 10–21 Uhr).
const jahr = new Date().getMonth() > 8 ? new Date().getFullYear() + 1 : new Date().getFullYear();
const tag = new Date(Date.UTC(jahr, 4, 1));
while (tag.getUTCDay() !== 5) tag.setUTCDate(tag.getUTCDate() + 1);
const datum = tag.toISOString().slice(0, 10);

// Neue Buchung.
await p.goto(admin('hypetech-buchung-neu'), { waitUntil: 'networkidle0' });
pruefe(await p.$eval('.htb-zeitfelder', (e) => e.dataset.art), 'slot', 'Neue Buchung: Felder für Stundentarif');
await setze('#htb-datum', datum);
await setze('#htb-zeit', '10:00');
await setze('#htb-dauer', '2');
await p.type('#htb-name', 'Klicktest Backend');
await p.$eval('input[name="mail_kunde"]', (e) => { e.checked = false; });
await absenden('.htb-formular [type="submit"]');
const nummer = (await p.$eval('h1', (e) => e.textContent)).match(/B-\d{4}-\d{4}/)?.[0];
pruefe([!!nummer, /angelegt/.test(await meldung())], [true, true], 'Buchung angelegt, Einzelansicht mit Meldung');
pruefe(await p.$eval('h1 .htb-status', (e) => e.textContent), 'Bestätigt', 'sofort bestätigt');
const detail = p.url();

// Zeit ändern (ohne Mail).
await setze('form input[name="action"][value="hypetech_buchung_verschieben"] ~ .htb-zeitfelder #htb-zeit', '12:00');
await setze('form input[name="action"][value="hypetech_buchung_verschieben"] ~ .htb-zeitfelder #htb-dauer', '3');
await p.$eval('form input[name="action"][value="hypetech_buchung_verschieben"]', (e) => { e.form.querySelector('input[name="mail"]').checked = false; });
await absenden('form input[name="action"][value="hypetech_buchung_verschieben"] ~ p > button');
pruefe(/Zeit geändert: .* 12:00–15:00/.test(await meldung()), true, 'Zeit geändert auf 12–15 Uhr');
pruefe(await p.$$eval('.htb-protokoll td', (x) => x.some((e) => e.textContent === 'Zeit geändert')), true, 'Verlauf zeigt die Änderung');

// Nicht angebotene Dauer: Fehlermeldung vom Server, Eingaben bleiben stehen. (Startzeiten außerhalb des
// Rasters lässt schon der Browser nicht zu: step am Zeitfeld.)
pruefe(await p.$eval('#htb-zeit', (e) => e.step), '3600', 'Zeitfeld im Raster des Tarifs');
await setze('form input[name="action"][value="hypetech_buchung_verschieben"] ~ .htb-zeitfelder #htb-dauer', '1');
await absenden('form input[name="action"][value="hypetech_buchung_verschieben"] ~ p > button');
pruefe([/nicht angeboten/.test(await meldung()), await p.$eval('form input[name="action"][value="hypetech_buchung_verschieben"] ~ .htb-zeitfelder #htb-dauer', (e) => e.value)], [true, '1'], 'nicht angebotene Dauer: Meldung, Eingabe bleibt');

// Kalender.
await p.goto(admin('hypetech-buchung-kalender', { datum }), { waitUntil: 'networkidle0' });
pruefe(await p.$$eval('a.htb-balken--bestaetigt', (x, n) => x.some((e) => e.title.includes(n)), nummer), true, 'Kalender: Balken der Buchung');
pruefe(await p.$$eval('.htb-balken--puffer', (x) => x.length > 0), true, 'Kalender: Puffer sichtbar');
pruefe(await p.$$eval('.htb-tagesliste a', (x) => x.some((e) => e.textContent === '12:00–15:00')), true, 'Kalender: Termin auch als Liste');
if (process.env.HTB_SCREENSHOT) {
	await p.screenshot({ path: process.env.HTB_SCREENSHOT, fullPage: true });
}
await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle0' }), p.click('a[aria-label="Nächster Tag"]')]);
pruefe(new URL(p.url()).searchParams.get('datum') > datum, true, 'Kalender: nächster Tag');

// Sperrzeit über die Buchung: Warnung mit Link, dann löschen.
await p.goto(admin('hypetech-buchung-sperrzeiten'), { waitUntil: 'networkidle0' });
await setze('#htb-von-datum', datum);
await setze('#htb-von-zeit', '14:00');
await setze('#htb-bis-datum', datum);
await setze('#htb-bis-zeit', '15:00');
await p.type('#htb-grund', 'Klicktest');
await absenden('.htb-formular [type="submit"]');
const m = await meldung();
pruefe([/Sperrzeit gespeichert/.test(m), m.includes(nummer)], [true, true], 'Sperrzeit gespeichert, betroffene Buchung genannt');
const zeilen = await p.$$('tbody tr');
let geloescht = false;
for (const z of zeilen) {
	if ((await z.evaluate((e) => e.textContent)).includes('Klicktest')) {
		await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle0' }), (await z.$('button')).click()]);
		geloescht = /gelöscht/.test(await meldung());
		break;
	}
}
pruefe(geloescht, true, 'Sperrzeit gelöscht (mit Rückfrage)');

// Liste.
await p.goto(admin('hypetech-buchung', { s: 'Klicktest Backend', zeit: 'alle' }), { waitUntil: 'networkidle0' });
pruefe(await p.$$eval('.htb-liste tbody tr', (x, n) => x.some((e) => e.textContent.includes(n)), nummer), true, 'Liste: Suche findet die Buchung');
pruefe(await p.$eval('.htb-filter a.button-link', (e) => e.href.includes('action=hypetech_buchung_csv') && e.href.includes('_wpnonce=')), true, 'Liste: CSV-Link mit Nonce');
// Rohe Bytes prüfen: text() würde das BOM beim Dekodieren entfernen.
const csv = await p.evaluate(async (url) => { const r = await fetch(url); const roh = new Uint8Array(await r.arrayBuffer()); return { bom: roh[0] === 0xef && roh[1] === 0xbb && roh[2] === 0xbf, typ: r.headers.get('content-type'), text: new TextDecoder().decode(roh) }; }, await p.$eval('.htb-filter a.button-link', (e) => e.href));
pruefe([csv.bom, csv.typ, csv.text.startsWith('Nummer;Status;'), csv.text.includes(nummer)], [true, 'text/csv; charset=UTF-8', true, true], 'CSV: BOM, Typ, Kopfzeile und Buchung');

// Stammdaten: jedes Formular unverändert speichern → gleiche Werte.
const formularWerte = () => p.$$eval('form[action$="admin-post.php"] [name]', (x) => x.filter((e) => !['_wpnonce', '_wp_http_referer'].includes(e.name)).map((e) => [e.name, e.type === 'checkbox' ? e.checked : e.value]));
for (const reiter of ['standorte', 'bootstypen', 'tarife']) {
	await p.goto(admin('hypetech-buchung-stammdaten', { reiter }), { waitUntil: 'networkidle0' });
	const links = await p.$$eval('table.widefat tbody a', (x) => x.map((e) => e.href));
	for (const link of links) {
		await p.goto(link, { waitUntil: 'networkidle0' });
		const vorher = await formularWerte();
		await absenden('form[action$="admin-post.php"] .submit .button-primary');
		const nachher = await formularWerte();
		pruefe([/Gespeichert/.test(await meldung()), nachher], [true, vorher], `Stammdaten ${reiter} ${new URL(link).searchParams.get('id')}: unverändert gespeichert`);
	}
}
for (const reiter of ['mails', 'einstellungen']) {
	await p.goto(admin('hypetech-buchung-stammdaten', { reiter }), { waitUntil: 'networkidle0' });
	const vorher = await formularWerte();
	await absenden('form[action$="admin-post.php"] [type="submit"]');
	pruefe([/gespeichert/.test(await meldung()), await formularWerte()], [true, vorher], `Stammdaten ${reiter}: unverändert gespeichert`);
}

// Stornieren (aufräumen).
await p.goto(detail, { waitUntil: 'networkidle0' });
await p.$eval('.htb-kasten--gefahr input[name="mail"]', (e) => { e.checked = false; });
await absenden('.htb-kasten--gefahr button[value="storniert"]');
pruefe(await p.$eval('h1 .htb-status', (e) => e.textContent), 'Storniert', 'storniert');

pruefe(js, [], 'keine JavaScript-Fehler');
await b.close();
console.log(fehler ? `${fehler} von ${anzahl} Backend-Klickprüfungen fehlgeschlagen.` : `${anzahl} Backend-Klickprüfungen bestanden (${nummer}, ${datum}).`);
process.exit(fehler ? 1 : 0);
