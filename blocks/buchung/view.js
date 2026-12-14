/* HYPE:TECH Buchung – Reservierung auf der Website (SPEC 8), Plain-JS ohne Build.
 *
 * Ablauf: (Bootstyp/Tarif, nur wenn es eine Wahl gibt) → Datum → Uhrzeit und Dauer → Kontakt → Prüfen → Fertig.
 * Alles kommt über REST hypetech-buchung/v1; der Server prüft jede Wahl selbst, hier wird nur angezeigt.
 * Barrierearm: echte Buttons/Radios, Kalender mit Pfeiltasten, Status immer auch als Text,
 * Fokus auf die Überschrift jedes neuen Schritts, Meldungen in einer Live-Region.
 * Nichts wird im Browser gespeichert, keine Drittanbieter. */
( function () {
	'use strict';

	var TEXTE = {
		de: {
			laden: 'Lade …',
			ladeKalender: 'Lade freie Termine …',
			fehlerLaden: 'Die Reservierung konnte nicht geladen werden. Bitte die Seite neu laden oder direkt Kontakt aufnehmen.',
			nichtsBuchbar: 'Im Moment ist online nichts buchbar.',
			schritt: 'Schritt %1 von %2',
			zurueck: 'Zurück',
			weiter: 'Weiter',
			aendern: 'Ändern',
			tAngebot: 'Boot und Tarif',
			tDatum: 'Datum',
			tDatumMehrtag: 'Zeitraum',
			tZeit: 'Uhrzeit und Dauer',
			tKontakt: 'Ihre Angaben',
			tPruefen: 'Prüfen und anfragen',
			tFertig: 'Anfrage gesendet',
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
			gewaehlt: 'gewählt',
			legende: 'Fett: frei · Punkt: nur noch wenig frei · durchgestrichen: ausgebucht · grau: geschlossen oder nicht buchbar',
			spaeterFrei: 'Die nächsten freien Termine gibt es ab %1.',
			waehleTag: 'Bitte einen freien Tag wählen.',
			waehleAbholung: 'Bitte den Abholtag wählen.',
			waehleRueckgabe: 'Bitte den Rückgabetag wählen (%1 bis %2 Tage).',
			pruefeZeitraum: 'Prüfe den Zeitraum …',
			zeitraumFrei: 'Abholung %1, Rückgabe %2.',
			abholung: 'Abholung',
			rueckgabe: 'Rückgabe',
			dauer: 'Dauer',
			startzeit: 'Startzeit',
			zeitraum: 'Zeitraum',
			erstDauer: 'Bitte zuerst die Dauer wählen.',
			belegt: 'belegt',
			heuteVoll: 'an diesem Tag ausgebucht',
			keineZeiten: 'An diesem Tag ist keine Zeit mehr frei. Bitte einen anderen Tag wählen.',
			waehleZeit: 'Bitte eine freie Startzeit wählen.',
			stunde: '%1 Stunde',
			stunden: '%1 Stunden',
			minuten: '%1 Minuten',
			tage: '%1 Tage',
			personen: 'Personen',
			bitteWaehlen: 'Bitte wählen',
			name: 'Name',
			mail: 'E-Mail',
			telefon: 'Telefon',
			anmerkung: 'Anmerkung',
			optional: '(optional)',
			pflicht: 'Pflichtfeld',
			fehltName: 'Bitte geben Sie Ihren Namen an.',
			fehltMail: 'Bitte geben Sie eine gültige E-Mail-Adresse an.',
			fehltTelefon: 'Bitte geben Sie eine Telefonnummer an.',
			fehltPersonen: 'Bitte wählen Sie die Anzahl der Personen.',
			fehlerFelder: 'Bitte die markierten Felder prüfen.',
			datum: 'Datum',
			uhrzeit: 'Uhrzeit',
			preis: 'Preis',
			summe: 'Summe',
			hinweisAnfrage: 'Das ist eine Anfrage. Verbindlich wird die Reservierung erst, wenn der Verleih sie bestätigt. Darüber bekommen Sie eine Mail.',
			datenschutz: 'Mit dem Absenden werden Ihre Angaben zur Bearbeitung der Reservierung auf dieser Website gespeichert und per E-Mail an uns übermittelt. Name und Kontaktdaten werden %1 Monate nach dem Termin gelöscht. Mehr in der %2.',
			datenschutzLink: 'Datenschutzerklärung',
			senden: 'Reservierung anfragen',
			sendet: 'Wird gesendet …',
			fertigText: 'Ihre Anfrage %1 ist eingegangen. Eine Eingangsbestätigung ist unterwegs an %2. Sobald der Verleih entschieden hat, bekommen Sie eine weitere Mail.',
			ansehen: 'Anfrage ansehen',
			nochmal: 'Weitere Reservierung',
			inzwischen: 'Dieser Termin wurde gerade vergeben. Bitte eine andere Zeit wählen.',
		},
		en: {
			laden: 'Loading …',
			ladeKalender: 'Loading available dates …',
			fehlerLaden: 'Booking could not be loaded. Please reload the page or contact us directly.',
			nichtsBuchbar: 'Nothing can be booked online at the moment.',
			schritt: 'Step %1 of %2',
			zurueck: 'Back',
			weiter: 'Continue',
			aendern: 'Change',
			tAngebot: 'Boat and rate',
			tDatum: 'Date',
			tDatumMehrtag: 'Period',
			tZeit: 'Time and duration',
			tKontakt: 'Your details',
			tPruefen: 'Review and request',
			tFertig: 'Request sent',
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
			gewaehlt: 'selected',
			legende: 'Bold: available · dot: few left · struck through: fully booked · grey: closed or not bookable',
			spaeterFrei: 'The next available dates are from %1.',
			waehleTag: 'Please choose an available day.',
			waehleAbholung: 'Please choose the pick-up day.',
			waehleRueckgabe: 'Please choose the return day (%1 to %2 days).',
			pruefeZeitraum: 'Checking the period …',
			zeitraumFrei: 'Pick-up %1, return %2.',
			abholung: 'Pick-up',
			rueckgabe: 'Return',
			dauer: 'Duration',
			startzeit: 'Start time',
			zeitraum: 'Time slot',
			erstDauer: 'Please choose the duration first.',
			belegt: 'taken',
			heuteVoll: 'fully booked on this day',
			keineZeiten: 'No times are available on this day. Please choose another day.',
			waehleZeit: 'Please choose an available start time.',
			stunde: '%1 hour',
			stunden: '%1 hours',
			minuten: '%1 minutes',
			tage: '%1 days',
			personen: 'People',
			bitteWaehlen: 'Please choose',
			name: 'Name',
			mail: 'Email',
			telefon: 'Phone',
			anmerkung: 'Note',
			optional: '(optional)',
			pflicht: 'required',
			fehltName: 'Please enter your name.',
			fehltMail: 'Please enter a valid email address.',
			fehltTelefon: 'Please enter a phone number.',
			fehltPersonen: 'Please choose the number of people.',
			fehlerFelder: 'Please check the marked fields.',
			datum: 'Date',
			uhrzeit: 'Time',
			preis: 'Price',
			summe: 'Total',
			hinweisAnfrage: 'This is a request. The booking only becomes binding once it has been confirmed. You will receive an email about it.',
			datenschutz: 'When you send this request, your details are stored on this website to handle the booking and sent to us by email. Name and contact details are deleted %1 months after the date. More in the %2.',
			datenschutzLink: 'privacy policy',
			senden: 'Send booking request',
			sendet: 'Sending …',
			fertigText: 'Your request %1 has been received. A confirmation of receipt is on its way to %2. You will receive another email as soon as a decision has been made.',
			ansehen: 'View request',
			nochmal: 'Another booking',
			inzwischen: 'This slot has just been taken. Please choose another time.',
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
		en: {
			voll: 'Unfortunately no boat is available for this date.',
			belegt: 'Unfortunately no boat is available for this date.',
			vorlauf: 'This date is too soon or too far ahead.',
			geschlossen: 'We are closed on this day or at this time.',
			dauer: 'The rental period is outside the allowed number of days.',
			zeit: 'This start time or duration is not offered.',
			personen: 'This boat does not allow that many people.',
			kontakt: 'Please enter your name and a valid email address.',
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

	function init( root ) {
		var cfg = root.dataset;
		var sprache = cfg.sprache === 'en' ? 'en' : 'de';
		var T = TEXTE[ sprache ];
		var locale = sprache === 'en' ? 'en-GB' : 'de-DE';
		var fmtLang = new Intl.DateTimeFormat( locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' } );
		var fmtMonat = new Intl.DateTimeFormat( locale, { month: 'long', year: 'numeric', timeZone: 'UTC' } );
		var fmtWt = new Intl.DateTimeFormat( locale, { weekday: 'short', timeZone: 'UTC' } );
		var fmtWtLang = new Intl.DateTimeFormat( locale, { weekday: 'long', timeZone: 'UTC' } );

		var kat = null;
		var tokenZeit = 0;
		var typen = [];
		var w = {}; // Wahl des Besuchers
		var monate = {}; // Cache: typ|tarif|monat → Tage
		var schritt = '';
		var bedient = false; // Fokus erst nach der ersten Bedienung verschieben (kein Springen beim Laden)

		root.textContent = '';
		var kopf = el( 'p', { class: 'htb__fortschritt' } );
		var live = el( 'p', { class: 'htb__live', role: 'status', 'aria-live': 'polite' } );
		var inhalt = el( 'div', { class: 'htb__inhalt' } );
		root.appendChild( kopf );
		root.appendChild( inhalt );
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
		function codeText( code, serverText ) {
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
		function mehrtag() {
			return tarif() && tarif().art === 'mehrtag';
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
		function schritte() {
			var liste = [];
			var t = typ();
			if ( typen.length > 1 || ( t && t.tarife.length > 1 ) ) {
				liste.push( 'angebot' );
			}
			liste.push( 'datum' );
			if ( ! mehrtag() ) {
				liste.push( 'zeit' );
			}
			liste.push( 'kontakt', 'pruefen' );
			return liste;
		}
		function titel( s ) {
			return {
				angebot: T.tAngebot,
				datum: mehrtag() ? T.tDatumMehrtag : T.tDatum,
				zeit: T.tZeit,
				kontakt: T.tKontakt,
				pruefen: T.tPruefen,
				fertig: T.tFertig,
			}[ s ];
		}

		// --- Gerüst eines Schritts ---------------------------------------------------------------
		function zeigen( s, meldung ) {
			if ( schritt && schritt !== s ) {
				bedient = true;
			}
			schritt = s;
			var liste = schritte();
			var nr = liste.indexOf( s );
			kopf.textContent = nr >= 0 ? fuellen( T.schritt, nr + 1, liste.length ) + ' · ' + titel( s ) : '';
			kopf.hidden = nr < 0;
			inhalt.textContent = '';
			var h = el( 'h3', { class: 'htb__titel', tabindex: '-1', text: titel( s ) } );
			inhalt.appendChild( h );
			( { angebot: schrittAngebot, datum: schrittDatum, zeit: schrittZeit, kontakt: schrittKontakt, pruefen: schrittPruefen, fertig: schrittFertig } )[ s ]();
			if ( meldung ) {
				inhalt.insertBefore( el( 'p', { class: 'htb__fehler', role: 'alert', text: meldung } ), h.nextSibling );
			}
			if ( bedient ) {
				h.focus( { preventScroll: true } );
				if ( root.getBoundingClientRect().top < 0 ) {
					root.scrollIntoView( { block: 'start' } );
				}
			}
		}
		function navigation( weiterText, weiterFn, zurueckFn ) {
			var liste = schritte();
			var vorher = liste[ liste.indexOf( schritt ) - 1 ];
			var weiterBtn = weiterFn ? el( 'button', { type: 'button', class: 'htb__weiter wp-element-button', text: weiterText || T.weiter, onclick: weiterFn } ) : null;
			inhalt.appendChild(
				el( 'div', { class: 'htb__aktionen' }, [
					vorher
						? el( 'button', {
								type: 'button',
								class: 'htb__zurueck',
								text: T.zurueck,
								onclick: function () {
									( zurueckFn || zeigen )( vorher );
								},
						  } )
						: null,
					weiterBtn,
				] )
			);
			return weiterBtn;
		}
		function radio( name, wert, beschriftung, zusatz, an, aus, onchange ) {
			var id = 'htb-' + name + '-' + String( wert ).replace( /\W/g, '' );
			return el( 'div', { class: 'htb__wahl' + ( aus ? ' is-aus' : '' ) }, [
				el( 'input', { type: 'radio', id: id, name: 'htb-' + name, value: String( wert ), checked: !! an, disabled: !! aus, onchange: onchange } ),
				el( 'label', { for: id }, [ el( 'span', { class: 'htb__wahl-text', text: beschriftung } ), zusatz ? el( 'span', { class: 'htb__wahl-zusatz', text: zusatz } ) : null ] ),
			] );
		}

		// --- Schritt: Bootstyp und Tarif ---------------------------------------------------------
		function schrittAngebot() {
			if ( typen.length > 1 ) {
				var fs = el( 'fieldset', { class: 'htb__gruppe' }, [ el( 'legend', { text: T.bootstyp } ) ] );
				typen.forEach( function ( t ) {
					var info = [ fuellen( T.personenMax, t.personen_max ), t.fuehrerschein === 'nein' ? T.fsNein : T.fsJa ].join( ' · ' );
					fs.appendChild(
						radio( 'typ', t.id, t.name, info + ( t.beschreibung ? ' – ' + t.beschreibung : '' ), w.typ === t.id, false, function () {
							w.typ = t.id;
							w.tarif = t.tarife[ 0 ].id;
							zuruecksetzen( 'typ' );
							tarifGruppe();
						} )
					);
				} );
				inhalt.appendChild( fs );
			}
			var tarifBox = el( 'div' );
			inhalt.appendChild( tarifBox );
			function tarifGruppe() {
				tarifBox.textContent = '';
				var t = typ();
				if ( ! t || t.tarife.length < 2 ) {
					return;
				}
				var fs = el( 'fieldset', { class: 'htb__gruppe' }, [ el( 'legend', { text: T.tarif } ) ] );
				t.tarife.forEach( function ( x ) {
					var zusatz = x.art === 'slot' ? x.dauern.map( dauerText ).join( ', ' ) : x.art === 'mehrtag' ? fuellen( T.tage, x.tage_min + '–' + x.tage_max ) : '';
					fs.appendChild(
						radio( 'tarif', x.id, x.name, zusatz, w.tarif === x.id, false, function () {
							w.tarif = x.id;
							zuruecksetzen( 'typ' );
						} )
					);
				} );
				tarifBox.appendChild( fs );
			}
			tarifGruppe();
			navigation( T.weiter, function () {
				if ( typ() && tarif() ) {
					zeigen( 'datum' );
				} else {
					melden( T.bootstyp + ': ' + T.bitteWaehlen );
				}
			} );
		}

		// Spätere Wahl verwerfen, wenn sich etwas davor ändert.
		function zuruecksetzen( ab ) {
			if ( ab === 'typ' ) {
				w.monat = null;
				w.erster = null;
			}
			if ( ab === 'typ' || ab === 'datum' ) {
				w.datum = null;
				w.von = null;
				w.bis = null;
				w.zeitraum = null;
				w.dauer = null;
				w.angebot = null;
			}
			if ( typ() && w.personen > typ().personen_max ) {
				w.personen = '';
			}
		}

		// --- Schritt: Datum (Monatskalender) -----------------------------------------------------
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
		function hatFrei( tage ) {
			return Object.keys( tage ).some( function ( k ) {
				return tage[ k ] === 'frei' || tage[ k ] === 'knapp';
			} );
		}
		// Erster Monat mit freiem Tag (z. B. außerhalb der Saison bis April vorspulen).
		function ersterMonat() {
			var start = heute().slice( 0, 7 );
			var ende = letzterTag().slice( 0, 7 );
			function versuch( m ) {
				return monatLaden( m ).then( function ( tage ) {
					if ( hatFrei( tage ) || m >= ende ) {
						return hatFrei( tage ) ? m : start;
					}
					return versuch( plusMonate( m, 1 ) );
				} );
			}
			return versuch( start );
		}

		function schrittDatum() {
			var box = el( 'div', { class: 'htb__kalender', 'aria-busy': 'true' }, [ el( 'p', { class: 'htb__laden', text: T.ladeKalender } ) ] );
			inhalt.appendChild( box );
			var ergebnis = el( 'div', { class: 'htb__zeitraum' } );
			inhalt.appendChild( ergebnis );
			var weiterBtn = mehrtag() ? navigation( T.weiter, mehrtagWeiter ) : navigation( null, null );

			var p = w.monat ? Promise.resolve( w.monat ) : ersterMonat();
			p.then( function ( m ) {
				if ( ! w.monat ) {
					w.erster = m;
				}
				w.monat = w.monat || m;
				return kalender( box, ergebnis, weiterBtn );
			} ).catch( function ( f ) {
				box.removeAttribute( 'aria-busy' );
				box.textContent = '';
				box.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: codeText( f.code, f.message ) } ) );
			} );
			if ( weiterBtn ) {
				weiterBtn.disabled = ! w.zeitraum;
			}
		}

		function kalender( box, ergebnis, weiterBtn, fokusDatum ) {
			var monat = w.monat;
			box.setAttribute( 'aria-busy', 'true' );
			return monatLaden( monat ).then( function ( tage ) {
				box.removeAttribute( 'aria-busy' );
				box.textContent = '';
				var minMonat = heute().slice( 0, 7 );
				var maxMonat = letzterTag().slice( 0, 7 );
				var titelId = 'htb-monat-' + monat;
				var wechsel = function ( n ) {
					return function () {
						w.monat = plusMonate( monat, n );
						kalender( box, ergebnis, weiterBtn ).then( function () {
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
						el( 'h4', { id: titelId, class: 'htb__monat', 'aria-live': 'polite', text: fmtMonat.format( zuDate( monat + '-01' ) ) } ),
						el( 'button', { type: 'button', class: 'htb__nach', 'aria-label': T.naechsterMonat, disabled: monat >= maxMonat, onclick: wechsel( 1 ), text: '›' } ),
					] )
				);
				if ( w.erster && w.erster !== minMonat && monat === w.erster ) {
					box.appendChild( el( 'p', { class: 'htb__hinweis', text: fuellen( T.spaeterFrei, fmtMonat.format( zuDate( w.erster + '-01' ) ) ) } ) );
				}
				if ( mehrtag() ) {
					var x = tarif();
					box.appendChild( el( 'p', { class: 'htb__hinweis', text: w.von && ! w.bis ? fuellen( T.waehleRueckgabe, x.tage_min, x.tage_max ) : T.waehleAbholung } ) );
				}

				var tabelle = el( 'table', { class: 'htb__tabelle', role: 'grid', 'aria-labelledby': titelId } );
				var kopfzeile = el( 'tr' );
				for ( var i = 0; i < 7; i++ ) {
					var tag = zuDate( '2024-01-0' + ( i + 1 ) ); // 1. Januar 2024 war ein Montag.
					kopfzeile.appendChild( el( 'th', { scope: 'col', abbr: fmtWtLang.format( tag ) }, [ fmtWt.format( tag ) ] ) );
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
					var gewaehlt = datum === w.datum || datum === w.von || datum === w.bis || ( w.von && w.bis && datum > w.von && datum < w.bis );
					var b = el(
						'button',
						{
							type: 'button',
							class: 'htb__tag is-' + st + ( gewaehlt ? ' is-gewaehlt' : '' ),
							'data-datum': datum,
							tabindex: '-1',
							'aria-disabled': waehlbar ? null : 'true',
							'aria-pressed': gewaehlt ? 'true' : 'false',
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
				box.appendChild( el( 'p', { class: 'htb__legende', text: T.legende } ) );

				// Ein Tag ist per Tab erreichbar (gewählter, sonst erster wählbarer), die übrigen per Pfeiltasten.
				var ziel =
					knoepfe.filter( function ( b ) {
						return b.dataset.datum === ( fokusDatum || w.datum || w.bis || w.von );
					} )[ 0 ] ||
					knoepfe.filter( function ( b ) {
						return ! b.hasAttribute( 'aria-disabled' );
					} )[ 0 ] ||
					knoepfe[ 0 ];
				ziel.tabIndex = 0;
				if ( fokusDatum ) {
					ziel.focus();
				}
				if ( ! hatFrei( tage ) && monat === w.erster ) {
					box.appendChild( el( 'p', { class: 'htb__hinweis', text: T.nichtsBuchbar } ) );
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
						var n = e.key === 'PageUp' ? -1 : 1;
						var m = plusMonate( monat, n );
						if ( m >= minMonat && m <= maxMonat ) {
							w.monat = m;
							var tagNr = Math.min( idx + 1, 28 );
							kalender( box, ergebnis, weiterBtn, m + '-' + ( tagNr < 10 ? '0' : '' ) + tagNr );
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
					var b = e.currentTarget;
					if ( b.hasAttribute( 'aria-disabled' ) ) {
						melden( mehrtag() && w.von && ! w.bis ? fuellen( T.waehleRueckgabe, tarif().tage_min, tarif().tage_max ) : T.waehleTag );
						return;
					}
					var datum = b.dataset.datum;
					bedient = true;
					if ( ! mehrtag() ) {
						if ( datum !== w.datum ) {
							zuruecksetzen( 'datum' );
						}
						w.datum = datum;
						zeigen( 'zeit' );
						return;
					}
					// Mehrtag: erst Abholtag, dann Rückgabetag; ein Klick auf einen früheren Tag beginnt neu.
					if ( ! w.von || w.bis || datum < w.von ) {
						zuruecksetzen( 'datum' );
						w.von = datum;
					} else {
						w.bis = datum;
					}
					kalender( box, ergebnis, weiterBtn, datum );
					zeitraumPruefen( ergebnis, weiterBtn );
				}
			} );
		}

		function tagWaehlbar( datum, st ) {
			if ( ! mehrtag() || ! w.von || w.bis ) {
				return st === 'frei' || st === 'knapp';
			}
			// Rückgabetag: nicht geschlossen und innerhalb der erlaubten Mietdauer (beide Tage zählen).
			var tage = tageZwischen( w.von, datum ) + 1;
			return st !== 'zu' && datum >= w.von && tage >= tarif().tage_min && tage <= tarif().tage_max;
		}

		function zeitraumPruefen( ergebnis, weiterBtn ) {
			ergebnis.textContent = '';
			w.zeitraum = null;
			weiterBtn.disabled = true;
			if ( ! w.von || ! w.bis ) {
				return;
			}
			ergebnis.appendChild( el( 'p', { class: 'htb__laden', text: T.pruefeZeitraum } ) );
			holen( 'preis', { typ: w.typ, tarif: w.tarif, von: w.von, bis: w.bis } )
				.then( function ( d ) {
					ergebnis.textContent = '';
					if ( ! d.frei ) {
						var text = codeText( d.grund, CODES.de[ d.grund ] );
						ergebnis.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: text } ) );
						return;
					}
					w.zeitraum = d;
					var text2 = fuellen( T.zeitraumFrei, zeitpunkt( d.von ), zeitpunkt( d.bis ) ) + ' ' + T.preis + ': ' + d.preis.text;
					ergebnis.appendChild( el( 'p', { class: 'htb__ok', text: text2 } ) );
					melden( text2 );
					weiterBtn.disabled = false;
				} )
				.catch( function ( f ) {
					ergebnis.textContent = '';
					ergebnis.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: codeText( f.code, f.message ) } ) );
				} );
		}
		function zeitpunkt( o ) {
			return fmtLang.format( zuDate( o.datum ) ) + ', ' + o.zeit;
		}
		function mehrtagWeiter() {
			if ( w.zeitraum ) {
				zeigen( 'kontakt' );
			}
		}

		// --- Schritt: Uhrzeit und Dauer ----------------------------------------------------------
		function schrittZeit() {
			inhalt.appendChild( el( 'p', { class: 'htb__untertitel', text: fmtLang.format( zuDate( w.datum ) ) } ) );
			var box = el( 'div', { 'aria-busy': 'true' }, [ el( 'p', { class: 'htb__laden', text: T.laden } ) ] );
			inhalt.appendChild( box );
			var weiterBtn = navigation( T.weiter, function () {
				if ( w.angebot ) {
					zeigen( 'kontakt' );
				} else {
					melden( T.waehleZeit );
				}
			} );
			weiterBtn.disabled = ! w.angebot;
			holen( 'verfuegbarkeit', { typ: w.typ, tarif: w.tarif, datum: w.datum } )
				.then( function ( d ) {
					box.removeAttribute( 'aria-busy' );
					box.textContent = '';
					var angebote = d.angebote;
					if ( ! angebote.some( function ( a ) {
						return a.frei;
					} ) ) {
						box.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: T.keineZeiten } ) );
						return;
					}
					// Eine noch gültige frühere Wahl wiederfinden (gleiches Angebot, noch frei).
					if ( w.angebot ) {
						w.angebot =
							angebote.filter( function ( a ) {
								return a.frei && a.start === w.angebot.start && a.dauer === w.angebot.dauer;
							} )[ 0 ] || null;
						weiterBtn.disabled = ! w.angebot;
					}
					var dauern = [];
					angebote.forEach( function ( a ) {
						if ( dauern.indexOf( a.dauer ) < 0 ) {
							dauern.push( a.dauer );
						}
					} );
					var slot = tarif().art === 'slot';
					var zeitenBox = el( 'div' );
					if ( slot && dauern.length > 1 ) {
						var fs = el( 'fieldset', { class: 'htb__gruppe htb__gruppe--reihe' }, [ el( 'legend', { text: T.dauer } ) ] );
						dauern.forEach( function ( dauer ) {
							var mit = angebote.filter( function ( a ) {
								return a.dauer === dauer;
							} );
							var frei = mit.some( function ( a ) {
								return a.frei;
							} );
							fs.appendChild(
								radio( 'dauer', dauer, dauerText( dauer ), frei ? mit[ 0 ].preis.text : T.heuteVoll, w.dauer === dauer, ! frei, function () {
									w.dauer = dauer;
									w.angebot = null;
									weiterBtn.disabled = true;
									zeiten();
								} )
							);
						} );
						box.appendChild( fs );
					} else if ( slot ) {
						w.dauer = dauern[ 0 ];
					}
					box.appendChild( zeitenBox );
					zeiten();

					function zeiten() {
						zeitenBox.textContent = '';
						var liste = slot
							? angebote.filter( function ( a ) {
									return a.dauer === w.dauer;
							  } )
							: angebote;
						if ( slot && ! w.dauer ) {
							zeitenBox.appendChild( el( 'p', { class: 'htb__hinweis', text: T.erstDauer } ) );
							return;
						}
						var fs2 = el( 'fieldset', { class: 'htb__gruppe htb__gruppe--raster' }, [ el( 'legend', { text: slot ? T.startzeit : T.zeitraum } ) ] );
						liste.forEach( function ( a ) {
							var text = a.von + '–' + a.bis;
							var zusatz = a.frei ? ( slot && dauern.length > 1 ? '' : a.preis.text ) : T.belegt;
							fs2.appendChild(
								radio( 'zeit', a.start + '-' + a.dauer, text, zusatz, w.angebot && w.angebot.start === a.start, ! a.frei, function () {
									w.angebot = a;
									weiterBtn.disabled = false;
								} )
							);
						} );
						zeitenBox.appendChild( fs2 );
						// Nur ein Angebot frei (z. B. Tagesmiete): gleich wählen.
						var freie = liste.filter( function ( a ) {
							return a.frei;
						} );
						if ( ! w.angebot && freie.length === 1 && liste.length === 1 ) {
							w.angebot = freie[ 0 ];
							zeitenBox.querySelector( 'input:not([disabled])' ).checked = true;
							weiterBtn.disabled = false;
						}
					}
				} )
				.catch( function ( f ) {
					box.removeAttribute( 'aria-busy' );
					box.textContent = '';
					box.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: codeText( f.code, f.message ) } ) );
				} );
		}

		// --- Schritt: Kontakt --------------------------------------------------------------------
		function feld( name, label, eingabe, pflicht ) {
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
			return el( 'div', { class: 'htb__feld' }, [
				el( 'label', { for: id }, [ label + ' ', pflicht ? el( 'span', { 'aria-hidden': 'true', text: '*' } ) : el( 'span', { class: 'htb__optional', text: T.optional } ) ] ),
				eingabe,
				fehler,
			] );
		}
		function schrittKontakt() {
			var t = typ();
			var personen = el( 'select', {}, [ el( 'option', { value: '', text: T.bitteWaehlen } ) ] );
			for ( var i = 1; i <= t.personen_max; i++ ) {
				personen.appendChild( el( 'option', { value: String( i ), text: String( i ), selected: String( w.personen ) === String( i ) } ) );
			}
			var form = el( 'form', { class: 'htb__form', novalidate: true } );
			form.appendChild( feld( 'personen', T.personen, personen, true ) );
			form.appendChild( feld( 'name', T.name, el( 'input', { type: 'text', autocomplete: 'name', maxlength: '190', value: w.name || '' } ), true ) );
			form.appendChild( feld( 'mail', T.mail, el( 'input', { type: 'email', autocomplete: 'email', inputmode: 'email', maxlength: '190', value: w.mail || '' } ), true ) );
			form.appendChild( feld( 'telefon', T.telefon, el( 'input', { type: 'tel', autocomplete: 'tel', maxlength: '50', value: w.telefon || '' } ), !! kat.telefon_pflicht ) );
			var anm = el( 'textarea', { rows: '3', maxlength: '2000' } );
			anm.value = w.anmerkung || '';
			form.appendChild( feld( 'anmerkung', T.anmerkung, anm, false ) );
			// Honigtopf für Bots: unsichtbar, nicht per Tab erreichbar.
			var hp = el( 'input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off' } );
			form.appendChild( el( 'div', { class: 'htb__hp', 'aria-hidden': 'true' }, [ el( 'label', { text: 'Website' }, [ hp ] ) ] ) );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				pruefen();
			} );
			inhalt.appendChild( form );
			navigation( T.weiter, pruefen );

			function pruefen() {
				w.website = hp.value;
				var fehler = [];
				var regeln = [
					[ 'personen', ! w.personen, T.fehltPersonen ],
					[ 'name', ! ( w.name || '' ).trim(), T.fehltName ],
					[ 'mail', ! MAIL_RE.test( ( w.mail || '' ).trim() ), T.fehltMail ],
					[ 'telefon', !! kat.telefon_pflicht && ! ( w.telefon || '' ).trim(), T.fehltTelefon ],
				];
				regeln.forEach( function ( r ) {
					var f = form.querySelector( '#htb-' + r[ 0 ] );
					var p = form.querySelector( '#htb-' + r[ 0 ] + '-fehler' );
					if ( r[ 1 ] ) {
						f.setAttribute( 'aria-invalid', 'true' );
						p.textContent = r[ 2 ];
						fehler.push( f );
					} else {
						f.removeAttribute( 'aria-invalid' );
						p.textContent = '';
					}
				} );
				if ( fehler.length ) {
					melden( T.fehlerFelder );
					fehler[ 0 ].focus();
					return;
				}
				zeigen( 'pruefen' );
			}
		}

		// --- Schritt: Prüfen und absenden --------------------------------------------------------
		function schrittPruefen() {
			var preis = mehrtag() ? w.zeitraum.preis : w.angebot.preis;
			var zeilen = [ [ T.bootstyp, typ().name + ( typ().tarife.length > 1 ? ' · ' + tarif().name : '' ), 'angebot' ] ];
			if ( mehrtag() ) {
				zeilen.push( [ T.abholung, zeitpunkt( w.zeitraum.von ), 'datum' ], [ T.rueckgabe, zeitpunkt( w.zeitraum.bis ), 'datum' ] );
			} else {
				zeilen.push( [ T.datum, fmtLang.format( zuDate( w.datum ) ), 'datum' ], [ T.uhrzeit, w.angebot.von + '–' + w.angebot.bis + ' (' + dauerText( w.angebot.dauer ) + ')', 'zeit' ] );
			}
			zeilen.push(
				[ T.personen, String( w.personen ), 'kontakt' ],
				[ T.name, w.name.trim(), 'kontakt' ],
				[ T.mail, w.mail.trim(), 'kontakt' ]
			);
			if ( ( w.telefon || '' ).trim() ) {
				zeilen.push( [ T.telefon, w.telefon.trim(), 'kontakt' ] );
			}
			if ( ( w.anmerkung || '' ).trim() ) {
				zeilen.push( [ T.anmerkung, w.anmerkung.trim(), 'kontakt' ] );
			}
			var liste = schritte();
			var dl = el( 'dl', { class: 'htb__liste' } );
			zeilen.forEach( function ( z ) {
				var kann = liste.indexOf( z[ 2 ] ) >= 0;
				dl.appendChild(
					el( 'div', {}, [
						el( 'dt', { text: z[ 0 ] } ),
						el( 'dd', {}, [
							el( 'span', { text: z[ 1 ] } ),
							kann
								? el( 'button', {
										type: 'button',
										class: 'htb__aendern',
										'aria-label': T.aendern + ': ' + z[ 0 ],
										text: T.aendern,
										onclick: function () {
											zeigen( z[ 2 ] );
										},
								  } )
								: null,
						] ),
					] )
				);
			} );
			inhalt.appendChild( dl );

			var posten = el( 'table', { class: 'htb__preis' }, [ el( 'caption', { text: T.preis } ) ] );
			var tb = el( 'tbody' );
			( preis.posten || [] ).forEach( function ( p ) {
				tb.appendChild( el( 'tr', {}, [ el( 'th', { scope: 'row', text: p.text } ), el( 'td', { text: p.betrag_text } ) ] ) );
			} );
			tb.appendChild( el( 'tr', { class: 'htb__summe' }, [ el( 'th', { scope: 'row', text: T.summe } ), el( 'td', { text: preis.text } ) ] ) );
			posten.appendChild( tb );
			inhalt.appendChild( posten );

			inhalt.appendChild( el( 'p', { class: 'htb__hinweis', text: T.hinweisAnfrage } ) );
			var teile = T.datenschutz.split( '%2' );
			inhalt.appendChild(
				el( 'p', { class: 'htb__datenschutz' }, [
					fuellen( teile[ 0 ], cfg.loeschen || '12' ),
					el( 'a', { href: cfg.datenschutz, text: T.datenschutzLink } ),
					teile[ 1 ],
				] )
			);
			var btn = navigation( T.senden, senden );
			var versucht = false;

			function senden() {
				btn.disabled = true;
				btn.textContent = T.sendet;
				melden( T.sendet );
				var daten = {
					typ: w.typ,
					tarif: w.tarif,
					personen: +w.personen,
					name: w.name.trim(),
					mail: w.mail.trim(),
					telefon: ( w.telefon || '' ).trim(),
					anmerkung: ( w.anmerkung || '' ).trim(),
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
					holen( 'anfrage', null, daten )
						.then( function ( d ) {
							w.fertig = d;
							monate = {};
							zeigen( 'fertig' );
						} )
						.catch( fehlgeschlagen );
				}, warten );
			}
			function fehlgeschlagen( f ) {
				btn.disabled = false;
				btn.textContent = T.senden;
				if ( f.code === 'token' && ! versucht ) {
					// Seite war zu lange offen: neues Zeit-Token holen und einmal erneut senden.
					versucht = true;
					katalogLaden().then( senden, function () {
						zeigen( 'pruefen', T.fehlerLaden );
					} );
					return;
				}
				if ( f.code === 'voll' || f.code === 'belegt' || f.code === 'vorlauf' ) {
					monate = {};
					w.angebot = null;
					w.zeitraum = null;
					zeigen( mehrtag() ? 'datum' : 'zeit', T.inzwischen );
					return;
				}
				var p = el( 'p', { class: 'htb__fehler', role: 'alert', text: codeText( f.code, f.message ) } );
				var alt = inhalt.querySelector( '.htb__fehler' );
				if ( alt ) {
					alt.remove();
				}
				inhalt.insertBefore( p, inhalt.querySelector( '.htb__aktionen' ) );
			}
		}

		// --- Schritt: Fertig ---------------------------------------------------------------------
		function schrittFertig() {
			var d = w.fertig;
			inhalt.appendChild( el( 'p', { class: 'htb__ok', text: fuellen( T.fertigText, d.nummer, w.mail.trim() ) } ) );
			inhalt.appendChild(
				el( 'p', { class: 'htb__aktionen' }, [
					d.link ? el( 'a', { href: d.link, class: 'htb__link', text: T.ansehen } ) : null,
					el( 'button', {
						type: 'button',
						class: 'htb__zurueck',
						text: T.nochmal,
						onclick: function () {
							var behalten = { typ: w.typ, tarif: w.tarif, name: w.name, mail: w.mail, telefon: w.telefon };
							w = behalten;
							katalogLaden().then( function () {
								zeigen( schritte()[ 0 ] );
							} );
						},
					} ),
				] )
			);
		}

		// --- Start -------------------------------------------------------------------------------
		function katalogLaden() {
			return holen( 'katalog' ).then( function ( d ) {
				kat = d;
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

		inhalt.appendChild( el( 'p', { class: 'htb__laden', text: T.laden } ) );
		katalogLaden()
			.then( function () {
				if ( ! typen.length ) {
					inhalt.textContent = '';
					inhalt.appendChild( el( 'p', { class: 'htb__hinweis', text: T.nichtsBuchbar } ) );
					return;
				}
				if ( typen.length === 1 ) {
					w.typ = typen[ 0 ].id;
					w.tarif = typen[ 0 ].tarife[ 0 ].id;
				}
				zeigen( schritte()[ 0 ] );
			} )
			.catch( function () {
				inhalt.textContent = '';
				inhalt.appendChild( el( 'p', { class: 'htb__fehler', role: 'alert', text: T.fehlerLaden } ) );
			} );
	}

	function start() {
		Array.prototype.forEach.call( document.querySelectorAll( '.htb[data-rest]' ), function ( root ) {
			if ( ! root.dataset.bereit ) {
				root.dataset.bereit = '1';
				init( root );
			}
		} );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
