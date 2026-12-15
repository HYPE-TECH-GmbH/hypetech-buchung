// Klicktest des Blocks hypetech/buchung in einer lokalen Umgebung (nie gegen eine Live-Seite: legt eine Anfrage an).
// Aus einem Kundenprojekt aufrufen (nutzt dessen puppeteer-core):
//   node ../../hypetech-buchung/tests/browser/block.mjs http://localhost:8896/<seite-mit-block>/ [breite]
// Ablauf: Tastatur im Kalender → vorgewählter erster freier Tag → Hinweis „Auf N Stunden erhöhen“ → erste freie
// Startzeit → Pflichtfelder leer absenden → ausfüllen → reservieren → über den Kundenlink wieder zurückziehen.
import { createRequire } from 'node:module';
import { existsSync } from 'node:fs';

const require = createRequire(process.cwd() + '/package.json');
const puppeteer = require('puppeteer-core');
const [url, breite = '390'] = process.argv.slice(2);
if (!url || !/^http:\/\/(localhost|127\.0\.0\.1)[:/]/.test(url)) {
	console.error('Aufruf: node block.mjs http://localhost:<port>/<seite>/ [breite] (nur lokal)');
	process.exit(2);
}
const chrome = ['C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', '/usr/bin/google-chrome', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'].find((p) => existsSync(p));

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
await p.setViewport({ width: +breite, height: 900 });
const js = [];
p.on('pageerror', (e) => js.push(String(e)));
const aktiv = () => p.evaluate(() => document.activeElement.getAttribute('aria-label') || document.activeElement.id || document.activeElement.tagName);

await p.goto(url, { waitUntil: 'networkidle0' });
await p.waitForSelector('.htb__tabelle', { timeout: 20000 });
pruefe(await p.$$eval('.htb__tag[tabindex="0"]', (x) => x.length), 1, 'genau ein Tag per Tab erreichbar');
const ziel = await p.$eval('.htb__tag[tabindex="0"]', (e) => e.dataset.datum);
await p.focus('.htb__tag[tabindex="0"]');
await p.keyboard.press('ArrowDown');
pruefe(await p.evaluate(() => document.activeElement.dataset.datum), (() => { const d = new Date(ziel + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + 7); return d.toISOString().slice(0, 10); })(), 'Pfeil runter = eine Woche');
pruefe(await p.$$eval('.htb__tag', (x) => x.every((e) => /, \S/.test(e.getAttribute('aria-label')))), true, 'jeder Tag mit Status als Text');

// Beim Laden ist der erste freie Tag schon gewählt; Dauer, Startzeit und Leiste sind sichtbar.
await p.waitForSelector('input[name="htb-dauer"], input[name="htb-block"]', { timeout: 15000 });
pruefe(await p.$$eval('.htb__tag.is-gewaehlt', (x) => x.length), 1, 'erster freier Tag vorgewählt');
pruefe(await p.$$eval('.htb__karte .htb__titel', (x) => x.map((h) => h.textContent.replace(/^\d+\. /, '')).length >= 4), true, 'Karten Tag, Dauer, Belegung, Daten');
pruefe(await p.$eval('.htb__senden', (e) => e.getAttribute('aria-disabled')), 'true', 'Reservieren erst nach Wahl');
await p.click('.htb__senden');
pruefe(await p.evaluate(() => document.activeElement.tagName), 'H3', 'ohne Wahl: Fokus auf die fehlende Karte');
pruefe(await p.$eval('.htb__leiste', (e) => e.children.length > 0), true, 'Belegung als Leiste');
pruefe(await p.$eval('.htb__karte--belegung .htb__unsichtbar', (e) => /\d\d:\d\d–\d\d:\d\d/.test(e.textContent)), true, 'Belegung auch als Text');
pruefe(/Boot \d/.test(await p.$eval('.htb', (e) => e.textContent)), false, 'keine Bootsanzahl sichtbar');
if (await p.$('input[name="htb-dauer"]')) {
	pruefe(await p.$eval('input[name="htb-dauer"]:checked', (e) => !e.disabled), true, 'kürzeste freie Dauer vorgewählt');
	pruefe(await p.$$eval('.htb__kachel-titel .htb__nowrap', (x) => x.length > 0 && x.every((e) => e.getClientRects().length === 1)), true, 'Dauer und Preis in den Kacheln ohne Umbruch');
	if (await p.$('.htb__tipp')) {
		const vorher = await p.$eval('input[name="htb-dauer"]:checked', (e) => +e.value);
		await p.click('.htb__tipp button');
		await new Promise((r) => setTimeout(r, 300));
		pruefe(await p.$eval('input[name="htb-dauer"]:checked', (e) => +e.value) > vorher, true, 'Hinweis erhöht die Dauer');
		pruefe(await aktiv(), 'htb-dauer-' + (await p.$eval('input[name="htb-dauer"]:checked', (e) => e.value)), 'Fokus auf der neuen Dauer');
	}
	await p.waitForSelector('input[name="htb-start"]');
	await p.click('input[name="htb-start"] + label');
} else {
	await p.click('input[name="htb-block"]:not([disabled]) + label');
}
await new Promise((r) => setTimeout(r, 300));
pruefe(await p.$$eval('.htb__auswahl', (x) => x.length), 1, 'Auswahl in der Leiste');
pruefe(await p.$eval('.htb__summe', (e) => /\d/.test(e.textContent)), true, 'Preis in der Zusammenfassung');

await p.click('.htb__senden');
const pflicht = await p.$$eval('[aria-invalid="true"]', (x) => x.map((e) => e.id));
pruefe(pflicht.slice(0, 2), ['htb-vorname', 'htb-nachname'], 'Pflichtfelder markiert');
pruefe(await aktiv(), 'htb-vorname', 'Fokus auf dem ersten fehlerhaften Feld');
await p.type('#htb-vorname', 'Klick');
await p.type('#htb-nachname', 'Test');
for (const [id, wert] of [['htb-strasse', 'Teststraße 1'], ['htb-plz', '78462'], ['htb-ort', 'Konstanz'], ['htb-telefon', '07531 0000']]) {
	if (await p.$('#' + id)) await p.type('#' + id, wert);
}
await p.type('#htb-mail', 'klicktest@example.org');
await p.select('#htb-personen', '2');
if (await p.$('#htb-agb')) await p.click('#htb-agb');
await p.click('.htb__senden');
await p.waitForSelector('.htb__ok', { timeout: 20000 });
const fertig = await p.$eval('.htb__ok', (e) => e.textContent);
pruefe(/B-\d{4}-\d{4}/.test(fertig), true, 'Buchungsnummer angezeigt');
const link = await p.$eval('.htb__link', (e) => e.href);

// Aufräumen: Anfrage über den Kundenlink zurückziehen.
await p.goto(link, { waitUntil: 'networkidle0' });
await Promise.all([p.waitForNavigation(), p.click('form button[type="submit"]')]);
pruefe(/storniert|zurückgezogen|cancel/i.test(await p.$eval('body', (e) => e.textContent)), true, 'Anfrage über den Link zurückgezogen');
pruefe(js, [], 'keine JavaScript-Fehler');
await b.close();

console.log(fehler ? `${fehler} von ${anzahl} Klick-Prüfungen fehlgeschlagen.` : `${anzahl} Klick-Prüfungen bestanden (${fertig.match(/B-\d{4}-\d{4}/)[0]}, Breite ${breite}).`);
process.exit(fehler ? 1 : 0);
