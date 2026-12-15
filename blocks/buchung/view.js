/* HYPE:TECH Buchung – Reservierung auf der Website (SPEC 8), Plain-JS ohne Build.
 *
 * Eine Seite mit Karten statt Schritt-Assistent: Tag → Dauer (mit Preis je Stunde, Ersparnis,
 * „Beliebt“/„Bestpreis“, Hinweis auf die nächstlängere Dauer) → Startzeit → Belegung des Tages als
 * Leiste → Ihre Daten. Jede Wahl aktualisiert die Karten darunter sofort; beim Laden ist schon der
 * erste freie Tag gewählt, damit die Seite nie leer wirkt.
 *
 * Alles kommt über REST hypetech-buchung/v1; der Server prüft jede Wahl selbst, hier wird nur angezeigt.
 * Die Belegung zeigt nur Stufen (frei, wenig frei, ausgebucht), nie die Anzahl der Boote.
 * Barrierearm: echte Radios und Buttons, Kalender mit Pfeiltasten, Status immer auch als Text,
 * Fokus bleibt beim Neuzeichnen erhalten, Meldungen in einer Live-Region.
 * Nichts wird im Browser gespeichert, keine Drittanbieter. */
( function () {
	'use strict';

	var TEXTE = {
		de: {
			laden: 'Lade …',
			ladeKalender: 'Lade freie Termine …',
			fehlerLaden: 'Die Reservierung konnte nicht geladen werden. Bitte die Seite neu laden oder direkt Kontakt aufnehmen.',
			nichtsBuchbar: 'Im Moment ist online nichts buchbar.',
			kAngebot: 'Boot wählen',
			kTag: 'Tag wählen',
			kZeitraumMehrtag: 'Zeitraum wählen',
			kDauer: 'Wie lange möchten Sie aufs Wasser?',
			kBlock: 'Zeitraum wählen',
			kStart: 'Startzeit',
			kBelegung: 'Belegung dieses Tages',
			kDaten: 'Ihre Daten',
			kFertig: 'Vielen Dank!',
			bootstyp: 'Boot',
			tarif: 'Tarif',
			personenMax: 'bis %1 Personen',
			fsNein: 'ohne Führerschein',
			fsJa: 'Führerschein nötig',
			vorMonat: 'Vorheriger Monat',
			naechsterMonat: 'Nächster Monat',
			frei: 'frei',
			knapp: 'nur noch wenig frei',
			voll: 'ausgebucht',
			zu: 'geschlossen',
			vorbei: 'nicht buchbar',
			legendeKalender: 'Punkt: nur noch wenig frei · durchgestrichen: ausgebucht · blass: geschlossen',
			spaeterFrei: 'Die nächsten freien Termine gibt es ab %1.',
			waehleTag: 'Bitte einen freien Tag wählen.',
			waehleAbholung: 'Bitte den Abholtag wählen.',
			waehleRueckgabe: 'Bitte den Rückgabetag wählen (%1 bis %2 Tage).',
			pruefeZeitraum: 'Prüfe den Zeitraum …',
			zeitraumFrei: 'Abholung %1, Rückgabe %2.',
			abholung: 'Abholung',
			rueckgabe: 'Rückgabe',
			std: '%1 Std.',
			min: '%1 Min.',
			stunde: '%1 Stunde',
			stunden: '%1 Stunden',
			minuten: '%1 Minuten',
			tage: '%1 Tage',
			proStunde: '%1 pro Stunde',
			guenstiger: '%1 % günstiger pro Stunde',
			beliebt: 'Beliebt',
			bestpreis: 'Bestpreis',
			nichtFrei: 'an diesem Tag nicht frei',
			aufAnfrage: 'Preis auf Anfrage',
			upsell1: 'Nur %1 mehr für eine zusätzliche Stunde. Dann kostet Sie die Stunde nur noch %2.',
			upsellN: 'Nur %1 mehr für %2 länger. Dann kostet Sie die Stunde nur noch %3.',
			erhoehen: 'Auf %1 erhöhen',
			bis: 'bis %1',
			keineZeiten: 'Für diese Dauer ist an diesem Tag keine Startzeit mehr frei. Bitte eine kürzere Dauer oder einen anderen Tag wählen.',
			keinTagFrei: 'An diesem Tag ist nichts mehr frei. Bitte einen anderen Tag wählen.',
			erstTag: 'Bitte zuerst einen Tag wählen.',
			lFrei: 'frei',
			lKnapp: 'wenig frei',
			lVoll: 'ausgebucht',
			lAuswahl: 'Ihre Auswahl',
			belegungText: 'Belegung am %1:',
			vorname: 'Vorname',
			nachname: 'Nachname',
			strasse: 'Straße und Hausnummer',
			plz: 'PLZ',
			ort: 'Ort',
			mail: 'E-Mail',
			telefon: 'Telefon',
			personen: 'Personen',
			anmerkung: 'Anmerkung',
			optional: '(optional)',
			bitteWaehlen: 'Bitte wählen',
			agb: 'Ich habe die %1 gelesen und akzeptiere sie.',
			agbLink: 'Allgemeinen Geschäftsbedingungen (AGB)',
			fehlt: 'Bitte ausfüllen.',
			fehltMail: 'Bitte geben Sie eine gültige E-Mail-Adresse an.',
			fehltPersonen: 'Bitte wählen Sie die Anzahl der Personen.',
			fehltAgb: 'Bitte bestätigen Sie die AGB.',
			fehlerFelder: 'Bitte die markierten Felder prüfen.',
			waehleDauerStart: 'Bitte Dauer und Startzeit wählen.',
			waehleStart: 'Bitte eine Startzeit wählen.',
			waehleBlock: 'Bitte einen Zeitraum wählen.',
			waehleZeitraum: 'Bitte Abhol- und Rückgabetag wählen.',
			ihreWahl: 'Ihre Wahl',
			hinweisAnfrage: 'Mit „Jetzt reservieren“ senden Sie eine Reservierungsanfrage. Verbindlich wird sie, sobald der Verleih sie per Mail bestätigt.',
			datenschutz: 'Ihre Angaben werden zur Bearbeitung der Reservierung auf dieser Website gespeichert und per E-Mail an uns übermittelt. Name und Kontaktdaten werden %1 Monate nach dem Termin gelöscht. Mehr in der %2.',
			datenschutzLink: 'Datenschutzerklärung',
			senden: 'Jetzt reservieren',
			sendet: 'Wird gesendet …',
			fertigText: 'Ihre Anfrage %1 ist eingegangen. Eine Eingangsbestätigung ist unterwegs an %2. Sobald der Verleih bestätigt hat, bekommen Sie eine weitere Mail.',
			ansehen: 'Anfrage ansehen',
			nochmal: 'Weitere Reservierung',
			inzwischen: 'Diese Startzeit wurde gerade vergeben. Bitte eine andere wählen.',
			tagGewaehlt: '%1 gewählt.',
		},
		// Anrede „du“ (Einstellung anrede, nur Deutsch): nur die Texte, die sich unterscheiden.
		du: {
			kDauer: 'Wie lange möchtest du aufs Wasser?',
			kDaten: 'Deine Daten',
			upsell1: 'Nur %1 mehr für eine zusätzliche Stunde. Dann kostet dich die Stunde nur noch %2.',
			upsellN: 'Nur %1 mehr für %2 länger. Dann kostet dich die Stunde nur noch %3.',
			lAuswahl: 'deine Auswahl',
			fehltMail: 'Bitte gib eine gültige E-Mail-Adresse an.',
			fehltPersonen: 'Bitte wähle die Anzahl der Personen.',
			fehltAgb: 'Bitte bestätige die AGB.',
			ihreWahl: 'Deine Wahl',
			hinweisAnfrage: 'Mit „Jetzt reservieren“ sendest du eine Reservierungsanfrage. Verbindlich wird sie, sobald der Verleih sie per Mail bestätigt.',
			datenschutz: 'Deine Angaben werden zur Bearbeitung der Reservierung auf dieser Website gespeichert und per E-Mail an uns übermittelt. Name und Kontaktdaten werden %1 Monate nach dem Termin gelöscht. Mehr in der %2.',
			fertigText: 'Deine Anfrage %1 ist eingegangen. Eine Eingangsbestätigung ist unterwegs an %2. Sobald der Verleih bestätigt hat, bekommst du eine weitere Mail.',
			fehlerLaden: 'Die Reservierung konnte nicht geladen werden. Bitte lade die Seite neu oder melde dich direkt bei uns.',
		},
		en: {
			laden: 'Loading …',
			ladeKalender: 'Loading available dates …',
			fehlerLaden: 'Booking could not be loaded. Please reload the page or contact us directly.',
			nichtsBuchbar: 'Nothing can be booked online at the moment.',
			kAngebot: 'Choose a boat',
			kTag: 'Choose a day',
			kZeitraumMehrtag: 'Choose your dates',
			kDauer: 'How long would you like to be out on the water?',
			kBlock: 'Choose a time slot',
			kStart: 'Start time',
			kBelegung: 'Availability on this day',
			kDaten: 'Your details',
			kFertig: 'Thank you!',
			bootstyp: 'Boat',
			tarif: 'Rate',
			personenMax: 'up to %1 people',
			fsNein: 'no licence needed',
			fsJa: 'licence required',
			vorMonat: 'Previous month',
			naechsterMonat: 'Next month',
			frei: 'available',
			knapp: 'few left',
			voll: 'fully booked',
			zu: 'closed',
			vorbei: 'not bookable',
			legendeKalender: 'Dot: few left · struck through: fully booked · faded: closed',
			spaeterFrei: 'The next available dates are from %1.',
			waehleTag: 'Please choose an available day.',
			waehleAbholung: 'Please choose the pick-up day.',
			waehleRueckgabe: 'Please choose the return day (%1 to %2 days).',
			pruefeZeitraum: 'Checking the period …',
			zeitraumFrei: 'Pick-up %1, return %2.',
			abholung: 'Pick-up',
			rueckgabe: 'Return',
			std: '%1 hrs',
			min: '%1 min',
			stunde: '%1 hour',
			stunden: '%1 hours',
			minuten: '%1 minutes',
			tage: '%1 days',
			proStunde: '%1 per hour',
			guenstiger: '%1 % cheaper per hour',
			beliebt: 'Popular',
			bestpreis: 'Best price',
			nichtFrei: 'not available on this day',
			aufAnfrage: 'Price on request',
			upsell1: 'Only %1 more for an extra hour. Then each hour costs just %2.',
			upsellN: 'Only %1 more for %2 longer. Then each hour costs just %3.',
			erhoehen: 'Extend to %1',
			bis: 'until %1',
			keineZeiten: 'No start time is available for this duration on this day. Please choose a shorter duration or another day.',
			keinTagFrei: 'Nothing is available on this day. Please choose another day.',
			erstTag: 'Please choose a day first.',
			lFrei: 'available',
			lKnapp: 'few left',
			lVoll: 'fully booked',
			lAuswahl: 'your choice',
			belegungText: 'Availability on %1:',
			vorname: 'First name',
			nachname: 'Last name',
			strasse: 'Street and number',
			plz: 'Postcode',
			ort: 'Town',
			mail: 'Email',
			telefon: 'Phone',
			personen: 'People',
			anmerkung: 'Note',
			optional: '(optional)',
			bitteWaehlen: 'Please choose',
			agb: 'I have read and accept the %1.',
			agbLink: 'terms and conditions',
			fehlt: 'Please fill in.',
			fehltMail: 'Please enter a valid email address.',
			fehltPersonen: 'Please choose the number of people.',
			fehltAgb: 'Please accept the terms and conditions.',
			fehlerFelder: 'Please check the marked fields.',
			waehleDauerStart: 'Please choose duration and start time.',
			waehleStart: 'Please choose a start time.',
			waehleBlock: 'Please choose a time slot.',
			waehleZeitraum: 'Please choose pick-up and return day.',
			ihreWahl: 'Your choice',
			hinweisAnfrage: '“Book now” sends a booking request. It becomes binding once we confirm it by email.',
			datenschutz: 'Your details are stored on this website to handle the booking and sent to us by email. Name and contact details are deleted %1 months after the date. More in the %2.',
			datenschutzLink: 'privacy policy',
			senden: 'Book now',
			sendet: 'Sending …',
			fertigText: 'Your request %1 has been received. A confirmation of receipt is on its way to %2. You will receive another email as soon as it has been confirmed.',
			ansehen: 'View request',
			nochmal: 'Another booking',
			inzwischen: 'This start time has just been taken. Please choose another one.',
			tagGewaehlt: '%1 selected.',
		},
	};

	// Texte zu Fehlercodes des Servers (Deutsch kommt sonst direkt vom Server).
	var CODES = {
		de: {
			voll: 'Für diesen Termin ist leider kein Boot mehr frei.',
			vorlauf: 'Dieser Termin ist zu kurzfristig oder zu weit im Voraus.',
			geschlossen: 'An diesem Tag oder zu dieser Uhrzeit ist geschlossen.',
			dauer: 'Die Mietdauer liegt außerhalb der erlaubten Tage.',
			zeit: 'Diese Startzeit oder Dauer wird nicht angeboten.',
			personen: 'So viele Personen sind auf diesem Boot nicht erlaubt.',
		},
		du: {
			agb: 'Bitte bestätige, dass du die AGB akzeptierst.',
			adresse: 'Bitte gib Straße, PLZ und Ort an.',
			telefon: 'Bitte gib eine Telefonnummer an.',
			kontakt: 'Bitte gib deinen Namen und eine gültige Mailadresse an.',
			zu_viele: 'Gerade kommen zu viele Anfragen. Bitte versuch es später noch einmal oder ruf uns an.',
			token: 'Die Seite war zu lange offen. Bitte sende die Anfrage noch einmal.',
		},
		en: {
			voll: 'Unfortunately no boat is available for this date.',
			belegt: 'Unfortunately no boat is available for this date.',
			vorlauf: 'This date is too soon or too far ahead.',
			geschlossen: 'We are closed on this day or at this time.',
			dauer: 'The rental period is outside the allowed number of days.',
			zeit: 'This start time or duration is not offered.',
			personen: 'This boat does not allow that many people.',
			kontakt: 'Please enter your name and a valid email address.',
			telefon: 'Please enter a phone number.',
			adresse: 'Please enter street, postcode and town.',
			agb: 'Please accept the terms and conditions.',
			stammdaten: 'This offer can no longer be booked.',
			sperre: 'Many bookings are happening right now. Please try again in a moment.',
			zu_viele: 'Too many requests. Please try again later or call us.',
			token: 'The page was open for too long. Please send the request again.',
			speichern: 'The booking could not be saved.',
		},
	};

	var MAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

	function el( tag, attr, kinder ) {
		var e = document.createElement( tag );
		Object.keys( attr || {} ).forEach( function ( k ) {
			var v = attr[ k ];
			if ( v === null || v === undefined || v === false ) {
				return;
			}
			if ( k === 'text' ) {
				e.textContent = v;
			} else if ( k === 'class' ) {
				e.className = v;
			} else if ( k === 'style' ) {
				e.style.cssText = v;
			} else if ( k.slice( 0, 2 ) === 'on' ) {
				e.addEventListener( k.slice( 2 ), v );
			} else {
				e.setAttribute( k, v === true ? '' : v );
			}
		} );
		( kinder || [] ).forEach( function ( k ) {
			if ( k !== null && k !== undefined && k !== false ) {
				e.appendChild( typeof k === 'string' ? document.createTextNode( k ) : k );
			}
		} );
		return e;
	}

	function fuellen( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return text.replace( /%(\d)/g, function ( _, n ) {
			return args[ n - 1 ];
		} );
	}

	// Text mit einem Platzhalter, der durch ein Element (z. B. Link) ersetzt wird.
	function mitElement( text, platz, element ) {
		var teile = text.split( platz );
		return [ teile[ 0 ], element, teile[ 1 ] || '' ];
	}

	// --- Datum als Text „JJJJ-MM-TT“, gerechnet in UTC (keine Zeitzonen-Verschiebung) -------------
	function zuDate( datum ) {
		var t = datum.split( '-' );
		return new Date( Date.UTC( +t[ 0 ], +t[ 1 ] - 1, +( t[ 2 ] || 1 ) ) );
	}
	function zuText( d ) {
		return d.toISOString().slice( 0, 10 );
	}
	function plusTage( datum, n ) {
		var d = zuDate( datum );
		d.setUTCDate( d.getUTCDate() + n );
		return zuText( d );
	}
	function plusMonate( monat, n ) {
		var d = zuDate( monat + '-01' );
		d.setUTCMonth( d.getUTCMonth() + n );
		return zuText( d ).slice( 0, 7 );
	}
	function tageZwischen( a, b ) {
		return Math.round( ( zuDate( b ) - zuDate( a ) ) / 86400000 );
	}
	function uhr( minuten ) {
		var h = Math.floor( minuten / 60 );
		var m = minuten % 60;
		return ( h < 10 ? '0' : '' ) + h + ':' + ( m < 10 ? '0' : '' ) + m;
	}

	function init( root ) {
		var cfg = root.dataset;
		var sprache = cfg.sprache === 'en' ? 'en' : 'de';
		var T = TEXTE[ sprache ];
		var locale = sprache === 'en' ? 'en-GB' : 'de-DE';
		var fmtLang = new Intl.DateTimeFormat( locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' } );
		var fmtKurz = new Intl.DateTimeFormat( locale, { weekday: 'short', day: 'numeric', month: 'long', timeZone: 'UTC' } );
		var fmtMonat = new Intl.DateTimeFormat( locale, { month: 'long', year: 'numeric', timeZone: 'UTC' } );
		var fmtWt = new Intl.DateTimeFormat( locale, { weekday: 'short', timeZone: 'UTC' } );
		var fmtWtLang = new Intl.DateTimeFormat( locale, { weekday: 'long', timeZone: 'UTC' } );

		var kat = null;
		var tokenZeit = 0;
		var typen = [];
		var w = {}; // Wahl des Besuchers
		var monate = {}; // Cache: typ|tarif|monat → Tage
		var tag = null; // Daten des gewählten Tages: { datum, angebote, belegung }
		var tagFehler = '';
		var vorschau = null; // Startzeit unter Maus/Fokus (nur Anzeige in der Leiste)
		var sendet = false;

		root.textContent = '';
		var live = el( 'p', { class: 'htb__live', role: 'status', 'aria-live': 'polite' } );
		var karten = el( 'div', { class: 'htb__karten' } );
		root.appendChild( karten );
		root.appendChild( live );

		function melden( text ) {
			live.textContent = '';
			// Kurz leeren, damit Screenreader dieselbe Meldung erneut vorlesen.
			window.setTimeout( function () {
				live.textContent = text || '';
			}, 30 );
		}

		// --- REST ---------------------------------------------------------------------------------
		function url( pfad, params ) {
			var u = new URL( cfg.rest, window.location.href );
			if ( u.searchParams.has( 'rest_route' ) ) {
				u.searchParams.set( 'rest_route', u.searchParams.get( 'rest_route' ).replace( /\/?$/, '/' ) + pfad );
			} else {
				u.pathname = u.pathname.replace( /\/?$/, '/' ) + pfad;
			}
			Object.keys( params || {} ).forEach( function ( k ) {
				u.searchParams.set( k, params[ k ] );
			} );
			return u.toString();
		}
		function holen( pfad, params, body ) {
			var opt = { headers: { Accept: 'application/json' }, credentials: 'same-origin' };
			if ( body ) {
				opt.method = 'POST';
				opt.headers[ 'Content-Type' ] = 'application/json';
				opt.body = JSON.stringify( body );
			}
			return fetch( url( pfad, params ), opt ).then( function ( r ) {
				return r
					.json()
					.catch( function () {
						return {};
					} )
					.then( function ( d ) {
						if ( ! r.ok || d.ok === false ) {
							var f = new Error( d.message || 'HTTP ' + r.status );
							f.code = d.code || 'netz';
							f.status = r.status;
							throw f;
						}
						return d;
					} );
			} );
		}
		// Wortwahl „buchen“ (Einstellung begriff): dieselben Ersetzungen wie hypetech_buchung_begriff() in PHP.
		function begriffBuchen( texte ) {
			var aus = {};
			Object.keys( texte ).forEach( function ( k ) {
				var v = texte[ k ];
				aus[ k ] = typeof v !== 'string' ? v : v
					.replace( /Online-Reservierung/g, 'Online-Buchung' )
					.replace( /Jetzt reservieren/g, 'Jetzt buchen' )
					.replace( /Reservierungsanfrage/g, 'Buchungsanfrage' )
					.replace( /Reservierung/g, 'Buchung' )
					.replace( /reservieren/g, 'buchen' );
			} );
			return aus;
		}

		function du() {
			return sprache === 'de' && kat && kat.anrede === 'du';
		}
		function codeText( code, serverText ) {
			// Der Server formuliert mit „Sie“; bei „du“ eigene Texte, soweit es sie gibt.
			if ( du() && CODES.du[ code ] ) {
				return CODES.du[ code ];
			}
			if ( sprache === 'de' && serverText ) {
				return serverText;
			}
			return CODES[ sprache ][ code ] || serverText || T.fehlerLaden;
		}

		// --- Hilfen zur Wahl ---------------------------------------------------------------------
		function typ() {
			return typen.filter( function ( t ) {
				return t.id === w.typ;
			} )[ 0 ];
		}
		function tarif() {
			var t = typ();
			return t
				? t.tarife.filter( function ( x ) {
						return x.id === w.tarif;
				  } )[ 0 ]
				: null;
		}
		function standort() {
			var t = typ();
			return (
				kat.standorte.filter( function ( s ) {
					return t && s.id === t.standort;
				} )[ 0 ] || kat.standorte[ 0 ]
			);
		}
		function art() {
			return tarif() ? tarif().art : '';
		}
		function mehrtag() {
			return art() === 'mehrtag';
		}
		function heute() {
			return new Intl.DateTimeFormat( 'en-CA', { timeZone: standort().zeitzone, year: 'numeric', month: '2-digit', day: '2-digit' } ).format( new Date() );
		}
		function letzterTag() {
			return plusTage( heute(), standort().vorlauf_max || 365 );
		}
		function dauerText( min ) {
			if ( min % 60 ) {
				return min < 60 ? fuellen( T.minuten, min ) : fuellen( T.stunden, ( min / 60 ).toLocaleString( locale ) );
			}
			return fuellen( min === 60 ? T.stunde : T.stunden, min / 60 );
		}
		function dauerKurz( min ) {
			return min < 60 ? fuellen( T.min, min ) : fuellen( T.std, ( min / 60 ).toLocaleString( locale ) );
		}
		function euro( cent ) {
			var ganz = cent % 100 === 0;
			return new Intl.NumberFormat( locale, { style: 'currency', currency: 'EUR', minimumFractionDigits: ganz ? 0 : 2, maximumFractionDigits: ganz ? 0 : 2 } ).format( cent / 100 );
		}

		// Preise je Dauer für den gewählten Tag (gleicher Tag = gleiche Aufschläge, also ein Preis je Dauer).
		function dauerListe() {
			if ( ! tag ) {
				return [];
			}
			var liste = ( tarif().dauern || [] ).map( function ( d ) {
				var mit = tag.angebote.filter( function ( a ) {
					return a.dauer === d;
				} );
				var summe = mit.length ? mit[ 0 ].preis.summe : null;
				return {
					dauer: d,
					frei: mit.some( function ( a ) {
						return a.frei;
					} ),
					summe: summe,
					text: mit.length ? mit[ 0 ].preis.text : T.aufAnfrage,
					jeStunde: summe === null ? null : summe / ( d / 60 ),
				};
			} );
			var basis = liste.filter( function ( x ) {
				return x.jeStunde !== null;
			} )[ 0 ];
			var best = null;
			liste.forEach( function ( x ) {
				x.ersparnis = basis && x.jeStunde !== null ? Math.round( ( 1 - x.jeStunde / basis.jeStunde ) * 100 ) : 0;
				if ( x.jeStunde !== null && x.ersparnis > 0 && ( ! best || x.jeStunde < best.jeStunde ) ) {
					best = x;
				}
			} );
			liste.forEach( function ( x ) {
				x.bestpreis = x === best;
				x.beliebt = x.dauer === tarif().beliebt;
			} );
			return liste;
		}
		function angebotFrei( start, dauer ) {
			return (
				tag &&
				tag.angebote.filter( function ( a ) {
					return a.frei && a.start === start && a.dauer === dauer;
				} )[ 0 ]
			);
		}

		// --- Karten -------------------------------------------------------------------------------
		var K = {};
		function karte( schluessel ) {
			var id = 'htb-k-' + schluessel;
			var h = el( 'h3', { class: 'htb__titel', id: id, tabindex: '-1' } );
			var body = el( 'div', { class: 'htb__karte-inhalt' } );
			var sec = el( 'section', { class: 'htb__karte htb__karte--' + schluessel, 'aria-labelledby': id }, [ h, body ] );
			K[ schluessel ] = { sec: sec, h: h, body: body };
			karten.appendChild( sec );
			return K[ schluessel ];
		}
		function aufbauen() {
			karten.textContent = '';
			K = {};
			if ( typen.length > 1 || typ().tarife.length > 1 ) {
				karte( 'angebot' );
			}
			karte( 'tag' );
			if ( ! mehrtag() ) {
				karte( 'dauer' );
				if ( art() === 'slot' ) {
					karte( 'start' );
				}
				karte( 'belegung' );
			}
			karte( 'daten' );
			titelSetzen();
		}
		function titelSetzen() {
			var nr = 0;
			var titel = {
				angebot: T.kAngebot,
				tag: mehrtag() ? T.kZeitraumMehrtag : T.kTag,
				dauer: art() === 'slot' ? T.kDauer : T.kBlock,
				start: T.kStart,
				belegung: T.kBelegung,
				daten: T.kDaten,
			};
			Object.keys( K ).forEach( function ( k ) {
				// Die Belegung ist eine Anzeige, kein Schritt: ohne Nummer.
				K[ k ].h.textContent = k === 'belegung' ? titel[ k ] : ++nr + '. ' + titel[ k ];
			} );
		}

		// Neu zeichnen, ohne den Fokus zu verlieren (Radios werden ersetzt, IDs bleiben gleich).
		function zeichnen( teile ) {
			var aktiv = document.activeElement;
			var fokusId = aktiv && root.contains( aktiv ) ? aktiv.id : '';
			teile.forEach( function ( k ) {
				if ( K[ k ] && RENDER[ k ] ) {
					RENDER[ k ]();
				}
			} );
			if ( fokusId && document.activeElement !== aktiv ) {
				var neu = document.getElementById( fokusId );
				if ( neu ) {
					neu.focus( { preventScroll: true } );
				}
			}
		}
		function nachTag() {
			zeichnen( [ 'dauer', 'start', 'belegung', 'daten' ] );
		}

		function hinweis( text, klasse ) {
			return el( 'p', { class: klasse || 'htb__hinweis', text: text } );
		}
		function radio( name, wert, inhalt, an, aus, onchange, extra ) {
			var id = 'htb-' + name + '-' + String( wert ).replace( /\W/g, '' );
			var input = el( 'input', { type: 'radio', id: id, name: 'htb-' + name, value: String( wert ), checked: !! an, disabled: !! aus, onchange: onchange } );
			var label = el( 'label', { for: id, class: 'htb__kachel' }, inhalt );
			if ( extra ) {
				extra( input, label );
			}
			return el( 'div', { class: 'htb__wahl' + ( aus ? ' is-aus' : '' ) + ( an ? ' is-an' : '' ) }, [ input, label ] );
		}

		// --- Karte: Bootstyp und Tarif -----------------------------------------------------------
		function renderAngebot() {
			var body = K.angebot.body;
			body.textContent = '';
			if ( typen.length > 1 ) {
				var fs = el( 'fieldset', { class: 'htb__gruppe htb__gruppe--breit' }, [ el( 'legend', { class: 'htb__unsichtbar', text: T.bootstyp } ) ] );
				typen.forEach( function ( t ) {
					var info = [ fuellen( T.personenMax, t.personen_max ), t.fuehrerschein === 'nein' ? T.fsNein : T.fsJa ].join( ' · ' );
					fs.appendChild(
						radio(
							'typ',
							t.id,
							[ el( 'span', { class: 'htb__kachel-titel', text: t.name } ), el( 'span', { class: 'htb__kachel-zusatz', text: info } ), t.beschreibung ? el( 'span', { class: 'htb__kachel-zusatz', text: t.beschreibung } ) : null ],
							w.typ === t.id,
							false,
							function () {
								w.typ = t.id;
								w.tarif = t.tarife[ 0 ].id;
								angebotGewechselt();
							}
						)
					);
				} );
				body.appendChild( fs );
			}
			var t = typ();
			if ( t && t.tarife.length > 1 ) {
				var fs2 = el( 'fieldset', { class: 'htb__gruppe htb__gruppe--breit' }, [ el( 'legend', { class: typen.length > 1 ? 'htb__legende-titel' : 'htb__unsichtbar', text: T.tarif } ) ] );
				t.tarife.forEach( function ( x ) {
					var zusatz = x.art === 'slot' ? x.dauern.map( dauerKurz ).join( ', ' ) : x.art === 'mehrtag' ? fuellen( T.tage, x.tage_min + '–' + x.tage_max ) : '';
					fs2.appendChild(
						radio( 'tarif', x.id, [ el( 'span', { class: 'htb__kachel-titel', text: x.name || x.art } ), zusatz ? el( 'span', { class: 'htb__kachel-zusatz', text: zusatz } ) : null ], w.tarif === x.id, false, function () {
							w.tarif = x.id;
							angebotGewechselt();
						} )
					);
				} );
				body.appendChild( fs2 );
			}
		}
		function angebotGewechselt() {
			w.monat = null;
			w.erster = null;
			w.datum = null;
			w.von = null;
			w.bis = null;
			w.zeitraum = null;
			w.dauer = null;
			w.angebot = null;
			tag = null;
			if ( typ() && w.personen > typ().personen_max ) {
				w.personen = '';
			}
			var fokus = document.activeElement && document.activeElement.id;
			start();
			if ( fokus && document.getElementById( fokus ) ) {
				document.getElementById( fokus ).focus( { preventScroll: true } );
			}
		}

		// --- Karte: Tag (Monatskalender) ---------------------------------------------------------
		function monatLaden( monat ) {
			var key = w.typ + '|' + w.tarif + '|' + monat;
			if ( monate[ key ] ) {
				return Promise.resolve( monate[ key ] );
			}
			return holen( 'verfuegbarkeit', { typ: w.typ, tarif: w.tarif, monat: monat } ).then( function ( d ) {
				monate[ key ] = d.tage;
				return d.tage;
			} );
		}
		function istFrei( st ) {
			return st === 'frei' || st === 'knapp';
		}
		function hatFrei( tage ) {
			return Object.keys( tage ).some( function ( k ) {
				return istFrei( tage[ k ] );
			} );
		}
		// Erster Monat mit freiem Tag (z. B. außerhalb der Saison bis April vorspulen).
		function ersterMonat() {
			var anfang = heute().slice( 0, 7 );
			var ende = letzterTag().slice( 0, 7 );
			function versuch( m ) {
				return monatLaden( m ).then( function ( tage ) {
					if ( hatFrei( tage ) || m >= ende ) {
						return hatFrei( tage ) ? m : anfang;
					}
					return versuch( plusMonate( m, 1 ) );
				} );
			}
			return versuch( anfang );
		}

		function renderTag( fokusDatum ) {
			var box = K.tag.body;
			var monat = w.monat;
			box.setAttribute( 'aria-busy', 'true' );
			return monatLaden( monat ).then( function ( tage ) {
				box.removeAttribute( 'aria-busy' );
				box.textContent = '';
				var minMonat = heute().slice( 0, 7 );
				var maxMonat = letzterTag().slice( 0, 7 );
				var titelId = 'htb-monat';
				var wechsel = function ( n ) {
					return function () {
						w.monat = plusMonate( monat, n );
						renderTag().then( function () {
							// Fokus bleibt auf demselben Pfeil, außer er ist jetzt am Ende des Zeitraums.
							var gleich = box.querySelector( n < 0 ? '.htb__vor' : '.htb__nach' );
							var anders = box.querySelector( n < 0 ? '.htb__nach' : '.htb__vor' );
							( gleich.disabled ? anders : gleich ).focus();
						} );
					};
				};
				box.appendChild(
					el( 'div', { class: 'htb__monat-nav' }, [
						el( 'button', { type: 'button', class: 'htb__vor', 'aria-label': T.vorMonat, disabled: monat <= minMonat, onclick: wechsel( -1 ), text: '‹' } ),
						el( 'p', { id: titelId, class: 'htb__monat', 'aria-live': 'polite', text: fmtMonat.format( zuDate( monat + '-01' ) ) } ),
						el( 'button', { type: 'button', class: 'htb__nach', 'aria-label': T.naechsterMonat, disabled: monat >= maxMonat, onclick: wechsel( 1 ), text: '›' } ),
					] )
				);
				if ( w.erster && w.erster !== minMonat && monat === w.erster ) {
					box.appendChild( hinweis( fuellen( T.spaeterFrei, fmtMonat.format( zuDate( w.erster + '-01' ) ) ) ) );
				}
				if ( mehrtag() ) {
					var x = tarif();
					box.appendChild( hinweis( w.von && ! w.bis ? fuellen( T.waehleRueckgabe, x.tage_min, x.tage_max ) : T.waehleAbholung ) );
				}

				var tabelle = el( 'table', { class: 'htb__tabelle', role: 'grid', 'aria-labelledby': titelId } );
				var kopfzeile = el( 'tr' );
				for ( var i = 0; i < 7; i++ ) {
					var wt = zuDate( '2024-01-0' + ( i + 1 ) ); // 1. Januar 2024 war ein Montag.
					kopfzeile.appendChild( el( 'th', { scope: 'col', abbr: fmtWtLang.format( wt ) }, [ fmtWt.format( wt ).replace( /\.$/, '' ) ] ) );
				}
				tabelle.appendChild( el( 'thead', {}, [ kopfzeile ] ) );
				var koerper = el( 'tbody' );
				var erster = zuDate( monat + '-01' );
				var versatz = ( erster.getUTCDay() + 6 ) % 7;
				var anzahl = new Date( Date.UTC( erster.getUTCFullYear(), erster.getUTCMonth() + 1, 0 ) ).getUTCDate();
				var zeile = el( 'tr' );
				for ( var v = 0; v < versatz; v++ ) {
					zeile.appendChild( el( 'td', { role: 'gridcell' } ) );
				}
				var knoepfe = [];
				for ( var d = 1; d <= anzahl; d++ ) {
					var datum = monat + '-' + ( d < 10 ? '0' : '' ) + d;
					var st = tage[ datum ] || 'zu';
					var waehlbar = tagWaehlbar( datum, st );
					var gewaehlt = datum === w.datum || datum === w.von || datum === w.bis;
					var dazwischen = w.von && w.bis && datum > w.von && datum < w.bis;
					var b = el(
						'button',
						{
							type: 'button',
							class: 'htb__tag is-' + st + ( gewaehlt ? ' is-gewaehlt' : '' ) + ( dazwischen ? ' is-dazwischen' : '' ) + ( datum === heute() ? ' is-heute' : '' ),
							'data-datum': datum,
							tabindex: '-1',
							'aria-disabled': waehlbar ? null : 'true',
							'aria-pressed': gewaehlt || dazwischen ? 'true' : 'false',
							'aria-label': fmtLang.format( zuDate( datum ) ) + ', ' + T[ st ],
							onclick: tagGeklickt,
							onkeydown: tasten,
						},
						[ el( 'span', { 'aria-hidden': 'true', text: String( d ) } ) ]
					);
					knoepfe.push( b );
					zeile.appendChild( el( 'td', { role: 'gridcell' }, [ b ] ) );
					if ( zeile.children.length === 7 ) {
						koerper.appendChild( zeile );
						zeile = el( 'tr' );
					}
				}
				if ( zeile.children.length ) {
					while ( zeile.children.length < 7 ) {
						zeile.appendChild( el( 'td', { role: 'gridcell' } ) );
					}
					koerper.appendChild( zeile );
				}
				tabelle.appendChild( koerper );
				box.appendChild( tabelle );
				box.appendChild( el( 'p', { class: 'htb__legende', text: T.legendeKalender } ) );
				if ( mehrtag() ) {
					box.appendChild( el( 'div', { class: 'htb__zeitraum', 'aria-live': 'polite' } ) );
					zeitraumZeigen();
				}

				// Ein Tag ist per Tab erreichbar (gewählter, sonst erster wählbarer), die übrigen per Pfeiltasten.
				var ziel =
					knoepfe.filter( function ( k ) {
						return k.dataset.datum === ( fokusDatum || w.datum || w.bis || w.von );
					} )[ 0 ] ||
					knoepfe.filter( function ( k ) {
						return ! k.hasAttribute( 'aria-disabled' );
					} )[ 0 ] ||
					knoepfe[ 0 ];
				ziel.tabIndex = 0;
				if ( fokusDatum ) {
					ziel.focus( { preventScroll: true } );
				}
				if ( ! hatFrei( tage ) && monat === w.erster ) {
					box.appendChild( hinweis( T.nichtsBuchbar ) );
				}

				function tasten( e ) {
					var schritte = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
					var idx = knoepfe.indexOf( e.currentTarget );
					var neu = null;
					if ( schritte[ e.key ] ) {
						neu = idx + schritte[ e.key ];
					} else if ( e.key === 'Home' ) {
						neu = idx - ( ( versatz + idx ) % 7 );
					} else if ( e.key === 'End' ) {
						neu = idx + 6 - ( ( versatz + idx ) % 7 );
					} else if ( e.key === 'PageUp' || e.key === 'PageDown' ) {
						e.preventDefault();
						var m = plusMonate( monat, e.key === 'PageUp' ? -1 : 1 );
						if ( m >= minMonat && m <= maxMonat ) {
							w.monat = m;
							var tagNr = Math.min( idx + 1, 28 );
							renderTag( m + '-' + ( tagNr < 10 ? '0' : '' ) + tagNr );
						}
						return;
					} else {
						return;
					}
					e.preventDefault();
					neu = Math.max( 0, Math.min( knoepfe.length - 1, neu ) );
					knoepfe[ idx ].tabIndex = -1;
					knoepfe[ neu ].tabIndex = 0;
					knoepfe[ neu ].focus();
				}

				function tagGeklickt( e ) {
					var k = e.currentTarget;
					if ( k.hasAttribute( 'aria-disabled' ) ) {
						melden( mehrtag() && w.von && ! w.bis ? fuellen( T.waehleRueckgabe, tarif().tage_min, tarif().tage_max ) : T.waehleTag );
						return;
					}
					var datum = k.dataset.datum;
					if ( ! mehrtag() ) {
						tagWaehlen( datum );
						renderTag( datum );
						melden( fuellen( T.tagGewaehlt, fmtLang.format( zuDate( datum ) ) ) );
						return;
					}
					// Mehrtag: erst Abholtag, dann Rückgabetag; ein Klick auf einen früheren Tag beginnt neu.
					if ( ! w.von || w.bis || datum < w.von ) {
						w.von = datum;
						w.bis = null;
					} else {
						w.bis = datum;
					}
					w.zeitraum = null;
					renderTag( datum );
					zeitraumPruefen();
				}
			} );
		}

		function tagWaehlbar( datum, st ) {
			if ( ! mehrtag() || ! w.von || w.bis ) {
				return istFrei( st );
			}
			// Rückgabetag: nicht geschlossen und innerhalb der erlaubten Mietdauer (beide Tage zählen).
			var n = tageZwischen( w.von, datum ) + 1;
			return st !== 'zu' && datum >= w.von && n >= tarif().tage_min && n <= tarif().tage_max;
		}

		// Tag wählen und dessen Angebote laden. Dauer und Startzeit bleiben, wenn sie dort frei sind.
		function tagWaehlen( datum ) {
			w.datum = datum;
			tag = null;
			tagFehler = '';
			vorschau = null;
			nachTag();
			[ 'dauer', 'start', 'belegung' ].forEach( function ( k ) {
				if ( K[ k ] ) {
					K[ k ].body.setAttribute( 'aria-busy', 'true' );
				}
			} );
			return holen( 'verfuegbarkeit', { typ: w.typ, tarif: w.tarif, datum: datum } )
				.then( function ( d ) {
					if ( w.datum !== datum ) {
						return; // inzwischen anderer Tag gewählt
					}
					tag = d;
					var liste = dauerListe();
					if ( art() === 'slot' ) {
						var gewaehlt = liste.filter( function ( x ) {
							return x.dauer === w.dauer && x.frei;
						} )[ 0 ];
						if ( ! gewaehlt ) {
							var erste = liste.filter( function ( x ) {
								return x.frei;
							} )[ 0 ];
							w.dauer = erste ? erste.dauer : null;
						}
					}
					if ( w.angebot ) {
						w.angebot = angebotFrei( w.angebot.start, w.angebot.dauer ) || null;
					}
					// Nur ein Block frei (z. B. Tagesmiete): gleich wählen.
					if ( art() !== 'slot' && ! w.angebot ) {
						var freie = tag.angebote.filter( function ( a ) {
							return a.frei;
						} );
						if ( freie.length === 1 && tag.angebote.length === 1 ) {
							w.angebot = freie[ 0 ];
						}
					}
				} )
				.catch( function ( f ) {
					tagFehler = codeText( f.code, f.message );
				} )
				.then( function () {
					[ 'dauer', 'start', 'belegung' ].forEach( function ( k ) {
						if ( K[ k ] ) {
							K[ k ].body.removeAttribute( 'aria-busy' );
						}
					} );
					nachTag();
				} );
		}

		function zeitraumZeigen() {
			var box = K.tag.body.querySelector( '.htb__zeitraum' );
			if ( ! box ) {
				return;
			}
			box.textContent = '';
			if ( w.zeitraumLaedt ) {
				box.appendChild( hinweis( T.pruefeZeitraum, 'htb__laden' ) );
			} else if ( w.zeitraumFehler ) {
				box.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: w.zeitraumFehler } ) );
			} else if ( w.zeitraum ) {
				var d = w.zeitraum;
				box.appendChild( el( 'p', { class: 'htb__ok', text: fuellen( T.zeitraumFrei, zeitpunkt( d.von ), zeitpunkt( d.bis ) ) + ' · ' + d.preis.text } ) );
			}
		}
		function zeitraumPruefen() {
			w.zeitraum = null;
			w.zeitraumFehler = '';
			w.zeitraumLaedt = false;
			if ( ! w.von || ! w.bis ) {
				zeitraumZeigen();
				zeichnen( [ 'daten' ] );
				return;
			}
			w.zeitraumLaedt = true;
			zeitraumZeigen();
			var von = w.von;
			var bis = w.bis;
			holen( 'preis', { typ: w.typ, tarif: w.tarif, von: von, bis: bis } )
				.then( function ( d ) {
					if ( von !== w.von || bis !== w.bis ) {
						return;
					}
					if ( ! d.frei ) {
						w.zeitraumFehler = codeText( d.grund, CODES.de[ d.grund ] );
						return;
					}
					w.zeitraum = d;
					melden( fuellen( T.zeitraumFrei, zeitpunkt( d.von ), zeitpunkt( d.bis ) ) + ' ' + d.preis.text );
				} )
				.catch( function ( f ) {
					w.zeitraumFehler = codeText( f.code, f.message );
				} )
				.then( function () {
					w.zeitraumLaedt = false;
					zeitraumZeigen();
					zeichnen( [ 'daten' ] );
				} );
		}
		function zeitpunkt( o ) {
			return fmtKurz.format( zuDate( o.datum ) ) + ', ' + o.zeit;
		}

		// --- Karte: Dauer (Slot) bzw. Zeitraum (Halbtag/Tag) -------------------------------------
		function renderDauer() {
			var body = K.dauer.body;
			body.textContent = '';
			if ( ! w.datum ) {
				body.appendChild( hinweis( T.erstTag ) );
				return;
			}
			if ( tagFehler ) {
				body.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: tagFehler } ) );
				return;
			}
			if ( ! tag ) {
				body.appendChild( hinweis( T.laden, 'htb__laden' ) );
				return;
			}
			if ( ! tag.angebote.some( function ( a ) {
				return a.frei;
			} ) ) {
				body.appendChild( el( 'p', { class: 'htb__fehler', text: T.keinTagFrei } ) );
				return;
			}
			if ( art() !== 'slot' ) {
				renderBloecke( body );
				return;
			}
			var liste = dauerListe();
			var fs = el( 'fieldset', { class: 'htb__gruppe htb__gruppe--dauer' }, [ el( 'legend', { class: 'htb__unsichtbar', text: T.kDauer } ) ] );
			liste.forEach( function ( x ) {
				var schild = x.beliebt ? T.beliebt : x.bestpreis ? T.bestpreis : '';
				fs.appendChild(
					radio(
						'dauer',
						x.dauer,
						[
							schild ? el( 'span', { class: 'htb__schild' + ( x.beliebt ? '' : ' htb__schild--best' ), text: schild } ) : null,
							el( 'span', { class: 'htb__kachel-titel' }, [ el( 'span', { class: 'htb__nowrap', text: dauerKurz( x.dauer ) } ), el( 'span', { class: 'htb__punkt', 'aria-hidden': 'true', text: ' · ' } ), el( 'span', { class: 'htb__nowrap', text: x.text } ) ] ),
							x.jeStunde !== null && x.dauer !== 60 ? el( 'span', { class: 'htb__kachel-zusatz', text: fuellen( T.proStunde, euro( Math.round( x.jeStunde ) ) ) } ) : null,
							x.ersparnis > 0 ? el( 'span', { class: 'htb__ersparnis', text: fuellen( T.guenstiger, x.ersparnis ) } ) : null,
							x.frei ? null : el( 'span', { class: 'htb__kachel-zusatz', text: T.nichtFrei } ),
						],
						w.dauer === x.dauer,
						! x.frei,
						function () {
							dauerWaehlen( x.dauer );
						}
					)
				);
			} );
			body.appendChild( fs );

			// Hinweis auf die nächstlängere Dauer, wenn die Stunde dann günstiger wird.
			var jetzt = liste.filter( function ( x ) {
				return x.dauer === w.dauer;
			} )[ 0 ];
			var naechste = jetzt && liste[ liste.indexOf( jetzt ) + 1 ];
			var passt = naechste && naechste.frei && ( ! w.angebot || angebotFrei( w.angebot.start, naechste.dauer ) );
			if ( passt && jetzt.summe !== null && naechste.summe !== null && naechste.jeStunde < jetzt.jeStunde ) {
				var mehr = euro( naechste.summe - jetzt.summe );
				var je = euro( Math.round( naechste.jeStunde ) );
				var text = naechste.dauer - jetzt.dauer === 60 ? fuellen( T.upsell1, '%M', je ) : fuellen( T.upsellN, '%M', dauerText( naechste.dauer - jetzt.dauer ), je );
				body.appendChild(
					el( 'div', { class: 'htb__tipp' }, [
						el( 'p', {}, mitElement( text, '%M', el( 'strong', { text: mehr } ) ) ),
						el( 'button', {
							type: 'button',
							class: 'htb__textknopf',
							id: 'htb-erhoehen',
							text: fuellen( T.erhoehen, dauerText( naechste.dauer ) ),
							onclick: function () {
								dauerWaehlen( naechste.dauer );
								var neu = document.getElementById( 'htb-dauer-' + naechste.dauer );
								if ( neu ) {
									neu.focus( { preventScroll: true } );
								}
								melden( dauerText( naechste.dauer ) + ', ' + naechste.text );
							},
						} ),
					] )
				);
			}
		}
		function dauerWaehlen( dauer ) {
			w.dauer = dauer;
			if ( w.angebot ) {
				w.angebot = angebotFrei( w.angebot.start, dauer ) || null;
			}
			vorschau = null;
			zeichnen( [ 'dauer', 'start', 'belegung', 'daten' ] );
		}

		function renderBloecke( body ) {
			var fs = el( 'fieldset', { class: 'htb__gruppe htb__gruppe--dauer' }, [ el( 'legend', { class: 'htb__unsichtbar', text: T.kBlock } ) ] );
			tag.angebote.forEach( function ( a ) {
				fs.appendChild(
					radio(
						'block',
						a.start,
						[ el( 'span', { class: 'htb__kachel-titel', text: a.von + '–' + a.bis } ), el( 'span', { class: 'htb__kachel-zusatz', text: a.frei ? a.preis.text : T.lVoll } ) ],
						w.angebot && w.angebot.start === a.start,
						! a.frei,
						function () {
							w.angebot = a;
							vorschau = null;
							zeichnen( [ 'dauer', 'belegung', 'daten' ] );
						},
						vorschauEreignisse( a )
					)
				);
			} );
			body.appendChild( fs );
		}

		// Maus oder Fokus auf einer Zeit zeigt sie probehalber in der Leiste.
		function vorschauEreignisse( a ) {
			return function ( input, label ) {
				var an = function () {
					vorschau = a;
					zeichnen( [ 'belegung' ] );
				};
				var aus = function () {
					if ( vorschau === a ) {
						vorschau = null;
						zeichnen( [ 'belegung' ] );
					}
				};
				label.addEventListener( 'mouseenter', an );
				label.addEventListener( 'mouseleave', aus );
				input.addEventListener( 'focus', an );
				input.addEventListener( 'blur', aus );
			};
		}

		// --- Karte: Startzeit ----------------------------------------------------------------------
		function renderStart() {
			var body = K.start.body;
			body.textContent = '';
			if ( ! tag || ! w.dauer ) {
				body.appendChild( hinweis( w.datum && ! tag && ! tagFehler ? T.laden : T.erstTag, w.datum && ! tag ? 'htb__laden' : 'htb__hinweis' ) );
				return;
			}
			var freie = tag.angebote.filter( function ( a ) {
				return a.dauer === w.dauer && a.frei;
			} );
			if ( ! freie.length ) {
				body.appendChild( el( 'p', { class: 'htb__fehler', text: T.keineZeiten } ) );
				return;
			}
			if ( w.startMeldung ) {
				body.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: w.startMeldung } ) );
				w.startMeldung = '';
			}
			var fs = el( 'fieldset', { class: 'htb__gruppe htb__gruppe--zeiten' }, [ el( 'legend', { class: 'htb__unsichtbar', text: T.kStart } ) ] );
			freie.forEach( function ( a ) {
				fs.appendChild(
					radio(
						'start',
						a.start,
						[ el( 'span', { class: 'htb__zeit', text: a.von } ), el( 'span', { class: 'htb__kachel-zusatz', text: fuellen( T.bis, a.bis ) } ) ],
						w.angebot && w.angebot.start === a.start,
						false,
						function () {
							w.angebot = a;
							vorschau = null;
							zeichnen( [ 'dauer', 'start', 'belegung', 'daten' ] );
						},
						vorschauEreignisse( a )
					)
				);
			} );
			body.appendChild( fs );
		}

		// --- Karte: Belegung des Tages (eine Leiste, keine Bootsanzahl) --------------------------
		function renderBelegung() {
			var body = K.belegung.body;
			body.textContent = '';
			var b = tag && tag.belegung;
			if ( ! b || ! b.abschnitte.length ) {
				body.appendChild( hinweis( w.datum && ! tag && ! tagFehler ? T.laden : T.erstTag, w.datum && ! tag ? 'htb__laden' : 'htb__hinweis' ) );
				return;
			}
			var spanne = b.bis - b.von;
			var pos = function ( m ) {
				return ( Math.max( 0, Math.min( spanne, m - b.von ) ) / spanne ) * 100;
			};
			var leiste = el( 'div', { class: 'htb__leiste', 'aria-hidden': 'true' } );
			b.abschnitte.forEach( function ( a ) {
				leiste.appendChild( el( 'span', { class: 'htb__abschnitt is-' + a.stufe, style: 'left:' + pos( a.von ) + '%;width:' + ( pos( a.bis ) - pos( a.von ) ) + '%' } ) );
			} );
			var zeige = vorschau || w.angebot;
			if ( zeige ) {
				var von = minuteVon( zeige.von );
				var bis = minuteVon( zeige.bis ) || b.bis;
				var nurVorschau = zeige === vorschau && ! ( w.angebot && w.angebot.start === vorschau.start && w.angebot.dauer === vorschau.dauer );
				leiste.appendChild( el( 'span', { class: 'htb__auswahl' + ( nurVorschau ? ' is-vorschau' : '' ), style: 'left:' + pos( von ) + '%;width:' + ( pos( bis ) - pos( von ) ) + '%' } ) );
			}
			// Achse: volle Stunden, bei langen Tagen alle 2 Stunden.
			var achse = el( 'div', { class: 'htb__achse', 'aria-hidden': 'true' } );
			var schritt = spanne > 600 ? 120 : 60;
			for ( var m = Math.ceil( b.von / schritt ) * schritt; m <= b.bis; m += schritt ) {
				achse.appendChild( el( 'span', { style: 'left:' + pos( m ) + '%', text: String( m / 60 ) } ) );
			}
			body.appendChild( el( 'div', { class: 'htb__leiste-rahmen' }, [ leiste, achse ] ) );
			body.appendChild(
				el( 'ul', { class: 'htb__legende htb__legende--leiste', 'aria-hidden': 'true' }, [
					el( 'li', {}, [ el( 'span', { class: 'htb__muster is-frei' } ), T.lFrei ] ),
					el( 'li', {}, [ el( 'span', { class: 'htb__muster is-knapp' } ), T.lKnapp ] ),
					el( 'li', {}, [ el( 'span', { class: 'htb__muster is-voll' } ), T.lVoll ] ),
					el( 'li', {}, [ el( 'span', { class: 'htb__muster is-auswahl' } ), T.lAuswahl ] ),
				] )
			);
			// Dasselbe als Text für Screenreader.
			var namen = { frei: T.lFrei, knapp: T.lKnapp, voll: T.lVoll, zu: T.zu, vorbei: T.vorbei };
			body.appendChild(
				el(
					'p',
					{ class: 'htb__unsichtbar' },
					[
						fuellen( T.belegungText, fmtKurz.format( zuDate( w.datum ) ) ) +
							' ' +
							b.abschnitte
								.map( function ( a ) {
									return uhr( a.von ) + '–' + uhr( a.bis ) + ' ' + namen[ a.stufe ];
								} )
								.join( ', ' ) +
							'.',
					]
				)
			);
		}
		function minuteVon( hhmm ) {
			var t = String( hhmm ).split( ':' );
			return +t[ 0 ] * 60 + +t[ 1 ];
		}

		// --- Karte: Ihre Daten ---------------------------------------------------------------------
		var form = null;
		var zusammenfassung = null;
		var sendenBtn = null;
		var formFehler = null;
		function feld( name, label, eingabe, pflicht, breit ) {
			var id = 'htb-' + name;
			eingabe.id = id;
			eingabe.name = name;
			var fehler = el( 'p', { class: 'htb__feld-fehler', id: id + '-fehler' } );
			eingabe.setAttribute( 'aria-describedby', id + '-fehler' );
			if ( pflicht ) {
				eingabe.required = true;
			}
			eingabe.addEventListener( 'input', function () {
				w[ name ] = eingabe.value;
				if ( eingabe.getAttribute( 'aria-invalid' ) ) {
					eingabe.removeAttribute( 'aria-invalid' );
					fehler.textContent = '';
				}
			} );
			eingabe.addEventListener( 'change', function () {
				w[ name ] = eingabe.value;
			} );
			return el( 'div', { class: 'htb__feld' + ( breit ? ' htb__feld--breit' : '' ) }, [
				el( 'label', { for: id }, [ label + ' ', pflicht ? el( 'span', { 'aria-hidden': 'true', text: '*' } ) : el( 'span', { class: 'htb__optional', text: T.optional } ) ] ),
				eingabe,
				fehler,
			] );
		}
		function eingabe( typ, auto, max, extra ) {
			var e = el( 'input', Object.assign( { type: typ, autocomplete: auto, maxlength: String( max ) }, extra || {} ) );
			return e;
		}
		function renderDaten() {
			var body = K.daten.body;
			if ( form ) {
				// Formular nur einmal bauen (Eingaben bleiben), danach nur die Zusammenfassung erneuern.
				zusammenfassungZeigen();
				return;
			}
			body.textContent = '';
			var t = typ();
			form = el( 'form', { class: 'htb__form', novalidate: true } );
			var raster = el( 'div', { class: 'htb__felder' } );
			raster.appendChild( feld( 'vorname', T.vorname, eingabe( 'text', 'given-name', 95 ), true ) );
			raster.appendChild( feld( 'nachname', T.nachname, eingabe( 'text', 'family-name', 95 ), true ) );
			if ( kat.adresse_pflicht ) {
				raster.appendChild( feld( 'strasse', T.strasse, eingabe( 'text', 'street-address', 190 ), true, true ) );
				raster.appendChild( feld( 'plz', T.plz, eingabe( 'text', 'postal-code', 16, { inputmode: 'numeric' } ), true ) );
				raster.appendChild( feld( 'ort', T.ort, eingabe( 'text', 'address-level2', 190 ), true ) );
			}
			raster.appendChild( feld( 'telefon', T.telefon, eingabe( 'tel', 'tel', 50 ), !! kat.telefon_pflicht ) );
			raster.appendChild( feld( 'mail', T.mail, eingabe( 'email', 'email', 190, { inputmode: 'email' } ), true ) );
			var personen = el( 'select', {}, [ el( 'option', { value: '', text: T.bitteWaehlen } ) ] );
			for ( var i = 1; i <= t.personen_max; i++ ) {
				personen.appendChild( el( 'option', { value: String( i ), text: String( i ) } ) );
			}
			raster.appendChild( feld( 'personen', T.personen, personen, true ) );
			raster.appendChild( feld( 'anmerkung', T.anmerkung, el( 'textarea', { rows: '2', maxlength: '2000' } ), false, true ) );
			// Werte aus einer früheren Buchung in dieser Sitzung übernehmen.
			Array.prototype.forEach.call( raster.querySelectorAll( 'input, select, textarea' ), function ( f ) {
				if ( w[ f.name ] ) {
					f.value = w[ f.name ];
				}
			} );
			form.appendChild( raster );
			if ( kat.agb_url ) {
				var agb = el( 'input', { type: 'checkbox', id: 'htb-agb', name: 'agb', 'aria-describedby': 'htb-agb-fehler', required: true } );
				agb.checked = !! w.agb;
				agb.addEventListener( 'change', function () {
					w.agb = agb.checked;
					agb.removeAttribute( 'aria-invalid' );
					form.querySelector( '#htb-agb-fehler' ).textContent = '';
				} );
				form.appendChild(
					el( 'div', { class: 'htb__haken' }, [
						agb,
						el( 'label', { for: 'htb-agb' }, mitElement( T.agb, '%1', el( 'a', { href: kat.agb_url, target: '_blank', rel: 'noopener', text: T.agbLink } ) ).concat( [ ' ', el( 'span', { 'aria-hidden': 'true', text: '*' } ) ] ) ),
						el( 'p', { class: 'htb__feld-fehler', id: 'htb-agb-fehler' } ),
					] )
				);
			}
			// Honigtopf für Bots: unsichtbar, nicht per Tab erreichbar.
			var hp = el( 'input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off' } );
			form.appendChild( el( 'div', { class: 'htb__hp', 'aria-hidden': 'true' }, [ el( 'label', { text: 'Website' }, [ hp ] ) ] ) );

			zusammenfassung = el( 'div', { class: 'htb__zusammenfassung', 'aria-live': 'polite' } );
			sendenBtn = el( 'button', { type: 'submit', class: 'htb__senden wp-element-button', text: T.senden } );
			formFehler = el( 'div', { class: 'htb__form-fehler' } );
			form.appendChild( formFehler );
			form.appendChild( el( 'div', { class: 'htb__abschluss' }, [ zusammenfassung, sendenBtn ] ) );
			form.appendChild( hinweis( T.hinweisAnfrage, 'htb__klein' ) );
			form.appendChild( el( 'p', { class: 'htb__klein' }, [ fuellen( T.datenschutz.split( '%2' )[ 0 ], cfg.loeschen || '12' ), el( 'a', { href: cfg.datenschutz, text: T.datenschutzLink } ), T.datenschutz.split( '%2' )[ 1 ] ] ) );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				w.website = hp.value;
				absenden();
			} );
			body.appendChild( form );
			zusammenfassungZeigen();
		}

		function wahlFertig() {
			return mehrtag() ? !! w.zeitraum : !! w.angebot;
		}
		function fehlendeWahl() {
			if ( mehrtag() ) {
				return T.waehleZeitraum;
			}
			if ( ! w.datum ) {
				return T.waehleTag;
			}
			return art() === 'slot' ? ( w.dauer ? T.waehleStart : T.waehleDauerStart ) : T.waehleBlock;
		}
		function zusammenfassungZeigen() {
			if ( ! zusammenfassung ) {
				return;
			}
			zusammenfassung.textContent = '';
			sendenBtn.setAttribute( 'aria-disabled', wahlFertig() && ! sendet ? 'false' : 'true' );
			if ( ! wahlFertig() ) {
				zusammenfassung.appendChild( el( 'p', { class: 'htb__offen', text: fehlendeWahl() } ) );
				return;
			}
			var preis = mehrtag() ? w.zeitraum.preis : w.angebot.preis;
			var zeile = mehrtag()
				? [ zeitpunkt( w.zeitraum.von ) + ' – ' + zeitpunkt( w.zeitraum.bis ) ]
				: [ fmtKurz.format( zuDate( w.datum ) ), w.angebot.von + '–' + w.angebot.bis, dauerKurz( w.angebot.dauer ) ];
			var typText = typen.length > 1 ? typ().name + ' · ' : '';
			zusammenfassung.appendChild( el( 'p', { class: 'htb__wahl-zeile' }, [ el( 'span', { class: 'htb__unsichtbar', text: T.ihreWahl + ': ' } ), typText + zeile.join( ' · ' ) ] ) );
			zusammenfassung.appendChild( el( 'p', { class: 'htb__summe', text: preis.text } ) );
			if ( ( preis.posten || [] ).length > 1 ) {
				zusammenfassung.appendChild(
					el(
						'p',
						{ class: 'htb__posten' },
						[
							preis.posten
								.map( function ( p ) {
									return p.text + ' ' + p.betrag_text;
								} )
								.join( ' · ' ),
						]
					)
				);
			}
		}

		function absenden() {
			if ( sendet ) {
				return;
			}
			if ( ! wahlFertig() ) {
				// Zur fehlenden Wahl springen.
				var ziel = mehrtag() || ! w.datum ? K.tag : art() === 'slot' && w.dauer ? K.start : K.dauer;
				melden( fehlendeWahl() );
				ziel.h.focus();
				ziel.sec.scrollIntoView( { behavior: 'smooth', block: 'start' } );
				return;
			}
			var fehler = [];
			var pruefe = function ( name, falsch, text ) {
				var f = form.querySelector( '#htb-' + name );
				if ( ! f ) {
					return;
				}
				var p = form.querySelector( '#htb-' + name + '-fehler' );
				if ( falsch ) {
					f.setAttribute( 'aria-invalid', 'true' );
					p.textContent = text;
					fehler.push( f );
				} else {
					f.removeAttribute( 'aria-invalid' );
					p.textContent = '';
				}
			};
			var leer = function ( n ) {
				return ! ( w[ n ] || '' ).trim();
			};
			pruefe( 'vorname', leer( 'vorname' ), T.fehlt );
			pruefe( 'nachname', leer( 'nachname' ), T.fehlt );
			pruefe( 'strasse', kat.adresse_pflicht && leer( 'strasse' ), T.fehlt );
			pruefe( 'plz', kat.adresse_pflicht && leer( 'plz' ), T.fehlt );
			pruefe( 'ort', kat.adresse_pflicht && leer( 'ort' ), T.fehlt );
			pruefe( 'telefon', !! kat.telefon_pflicht && leer( 'telefon' ), T.fehlt );
			pruefe( 'mail', ! MAIL_RE.test( ( w.mail || '' ).trim() ), T.fehltMail );
			pruefe( 'personen', ! w.personen, T.fehltPersonen );
			pruefe( 'agb', !! kat.agb_url && ! w.agb, T.fehltAgb );
			if ( fehler.length ) {
				melden( T.fehlerFelder );
				fehler[ 0 ].focus();
				return;
			}
			senden( false );
		}

		function senden( zweiterVersuch ) {
			sendet = true;
			formFehler.textContent = '';
			sendenBtn.setAttribute( 'aria-disabled', 'true' );
			sendenBtn.textContent = T.sendet;
			melden( T.sendet );
			var t = function ( n ) {
				return ( w[ n ] || '' ).trim();
			};
			var daten = {
				typ: w.typ,
				tarif: w.tarif,
				personen: +w.personen,
				name: ( t( 'vorname' ) + ' ' + t( 'nachname' ) ).trim(),
				mail: t( 'mail' ),
				telefon: t( 'telefon' ),
				strasse: t( 'strasse' ),
				plz: t( 'plz' ),
				ort: t( 'ort' ),
				agb: !! w.agb,
				anmerkung: t( 'anmerkung' ),
				sprache: sprache,
				website: w.website || '',
				_ht: kat.token,
			};
			if ( mehrtag() ) {
				daten.von = w.von;
				daten.bis = w.bis;
			} else {
				daten.start = w.angebot.start;
				daten.dauer = w.angebot.dauer;
			}
			// Das Zeit-Token gilt frühestens 3 s nach dem Laden (Bot-Bremse).
			var warten = Math.max( 0, tokenZeit + 3500 - Date.now() );
			window.setTimeout( function () {
				holen( 'anfrage', null, daten ).then( fertig ).catch( function ( f ) {
					sendet = false;
					sendenBtn.textContent = T.senden;
					sendenBtn.setAttribute( 'aria-disabled', 'false' );
					fehlgeschlagen( f, zweiterVersuch );
				} );
			}, warten );
		}
		function fehlgeschlagen( f, zweiterVersuch ) {
			if ( f.code === 'token' && ! zweiterVersuch ) {
				// Seite war zu lange offen: neues Zeit-Token holen und einmal erneut senden.
				katalogLaden().then(
					function () {
						senden( true );
					},
					function () {
						formFehlerZeigen( T.fehlerLaden );
					}
				);
				return;
			}
			if ( f.code === 'voll' || f.code === 'belegt' || f.code === 'vorlauf' ) {
				monate = {};
				if ( mehrtag() ) {
					w.zeitraum = null;
					w.zeitraumFehler = T.inzwischen;
					zeitraumZeigen();
					zeichnen( [ 'daten' ] );
					K.tag.h.focus();
					return;
				}
				w.angebot = null;
				w.startMeldung = T.inzwischen;
				tagWaehlen( w.datum ).then( function () {
					var ziel = K.start || K.dauer;
					ziel.h.focus();
					ziel.sec.scrollIntoView( { behavior: 'smooth', block: 'start' } );
				} );
				renderTag();
				return;
			}
			formFehlerZeigen( codeText( f.code, f.message ) );
		}
		function formFehlerZeigen( text ) {
			formFehler.textContent = '';
			formFehler.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: text } ) );
		}

		function fertig( d ) {
			monate = {};
			karten.textContent = '';
			K = {};
			var k = karte( 'fertig' );
			k.h.textContent = T.kFertig;
			k.body.appendChild( el( 'p', { class: 'htb__ok', text: fuellen( T.fertigText, d.nummer || '', ( w.mail || '' ).trim() ) } ) );
			k.body.appendChild(
				el( 'p', { class: 'htb__aktionen' }, [
					d.link ? el( 'a', { href: d.link, class: 'htb__link', text: T.ansehen } ) : null,
					el( 'button', {
						type: 'button',
						class: 'htb__textknopf',
						text: T.nochmal,
						onclick: function () {
							var behalten = { typ: w.typ, tarif: w.tarif };
							[ 'vorname', 'nachname', 'strasse', 'plz', 'ort', 'telefon', 'mail' ].forEach( function ( n ) {
								behalten[ n ] = w[ n ];
							} );
							w = behalten;
							sendet = false;
							katalogLaden().then( start );
						},
					} ),
				] )
			);
			k.h.focus( { preventScroll: true } );
			if ( root.getBoundingClientRect().top < 0 ) {
				root.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			}
		}

		var RENDER = {
			angebot: renderAngebot,
			dauer: renderDauer,
			start: renderStart,
			belegung: renderBelegung,
			daten: renderDaten,
		};

		// --- Start -------------------------------------------------------------------------------
		function katalogLaden() {
			return holen( 'katalog' ).then( function ( d ) {
				kat = d;
				T = du() ? Object.assign( {}, TEXTE.de, TEXTE.du ) : TEXTE[ sprache ];
				if ( sprache === 'de' && d.begriff === 'buchen' ) {
					T = begriffBuchen( T );
				}
				tokenZeit = Date.now();
				var ort = parseInt( cfg.standort, 10 ) || 0;
				var fest = parseInt( cfg.bootstyp, 10 ) || 0;
				typen = d.bootstypen.filter( function ( t ) {
					return ( ! ort || t.standort === ort ) && ( ! fest || t.id === fest );
				} );
				if ( ! typen.length && fest ) {
					typen = d.bootstypen.filter( function ( t ) {
						return ! ort || t.standort === ort;
					} );
				}
				return d;
			} );
		}

		// Karten aufbauen, ersten Monat mit freiem Tag zeigen und dort den ersten freien Tag wählen.
		function start() {
			form = null;
			zusammenfassung = null;
			tag = null;
			if ( ! typ() ) {
				w.typ = typen[ 0 ].id;
				w.tarif = typen[ 0 ].tarife[ 0 ].id;
			}
			aufbauen();
			if ( K.angebot ) {
				renderAngebot();
			}
			K.tag.body.appendChild( hinweis( T.ladeKalender, 'htb__laden' ) );
			nachTag();
			ersterMonat()
				.then( function ( m ) {
					w.erster = m;
					w.monat = m;
					if ( ! mehrtag() ) {
						var tage = monate[ w.typ + '|' + w.tarif + '|' + m ] || {};
						var frei = Object.keys( tage )
							.sort()
							.filter( function ( k ) {
								return istFrei( tage[ k ] );
							} )[ 0 ];
						if ( frei ) {
							tagWaehlen( frei );
						}
					}
					return renderTag();
				} )
				.catch( function ( f ) {
					K.tag.body.textContent = '';
					K.tag.body.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: codeText( f.code, f.message ) } ) );
				} );
		}

		karten.appendChild( hinweis( T.laden, 'htb__laden' ) );
		katalogLaden()
			.then( function () {
				if ( ! typen.length ) {
					karten.textContent = '';
					karten.appendChild( hinweis( T.nichtsBuchbar ) );
					return;
				}
				start();
			} )
			.catch( function () {
				karten.textContent = '';
				karten.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: T.fehlerLaden } ) );
			} );
	}

	function starten() {
		Array.prototype.forEach.call( document.querySelectorAll( '.htb[data-rest]' ), function ( root ) {
			if ( ! root.dataset.bereit ) {
				root.dataset.bereit = '1';
				init( root );
			}
		} );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', starten );
	} else {
		starten();
	}
} )();
