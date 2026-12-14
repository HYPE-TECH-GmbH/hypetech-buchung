// Klicktest des Blocks hypetech/buchung in einer lokalen Umgebung (nie gegen eine Live-Seite: legt eine Anfrage an).
// Aus einem Kundenprojekt aufrufen (nutzt dessen puppeteer-core):
//   node ../../hypetech-buchung/tests/browser/block.mjs http://localhost:8896/<seite-mit-block>/ [breite]
// Ablauf: erster freier Tag per Tastatur → 3 h (sonst erste Dauer) → erste freie Startzeit → Pflichtfelder leer
// absenden → ausfüllen → prüfen → anfragen → über den Kundenlink wieder zurückziehen.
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

await p.focus('.htb__tag.is-frei, .htb__tag.is-knapp');
await p.keyboard.press('Enter');
await p.waitForSelector('input[name="htb-zeit"], input[name="htb-dauer"]', { timeout: 15000 });
pruefe(await p.evaluate(() => document.activeElement.tagName), 'H3', 'Fokus auf der Überschrift des neuen Schritts');
pruefe(await p.$eval('.htb__weiter', (e) => e.disabled), true, 'Weiter erst nach Wahl');
if (await p.$('input[name="htb-dauer"]')) {
	const dauer = (await p.$('input[name="htb-dauer"][value="180"]:not([disabled])')) ? '180' : await p.$eval('input[name="htb-dauer"]:not([disabled])', (e) => e.value);
	await p.click(`input[name="htb-dauer"][value="${dauer}"] + label`);
}
await p.click('input[name="htb-zeit"]:not([disabled]) + label');
await p.click('.htb__weiter');

await p.waitForSelector('#htb-name');
await p.click('.htb__weiter');
pruefe(await p.$$eval('[aria-invalid="true"]', (x) => x.map((e) => e.id)), ['htb-personen', 'htb-name', 'htb-mail'], 'Pflichtfelder markiert');
pruefe(await aktiv(), 'htb-personen', 'Fokus auf dem ersten fehlerhaften Feld');
await p.select('#htb-personen', '2');
await p.type('#htb-name', 'Klicktest');
await p.type('#htb-mail', 'klicktest@example.org');
await p.click('.htb__weiter');

await p.waitForSelector('.htb__liste');
pruefe(await p.$eval('.htb__summe td', (e) => /\d/.test(e.textContent)), true, 'Summe in der Zusammenfassung');
await p.click('.htb__weiter');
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
