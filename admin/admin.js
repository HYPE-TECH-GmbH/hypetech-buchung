/**
 * HYPE:TECH Buchung – Backend (Plain-JS, ohne Build). Alles funktioniert auch ohne JS; hier nur Komfort:
 * Rückfragen vor Stornieren/Löschen, Felder je Tarifart, Boote je Bootstyp, Bild aus der Mediathek.
 */
( function () {
	'use strict';

	// Rückfrage vor folgenreichen Knöpfen.
	document.addEventListener( 'click', function ( e ) {
		var knopf = e.target.closest( '[data-htb-frage]' );
		if ( knopf && ! window.confirm( knopf.getAttribute( 'data-htb-frage' ) ) ) {
			e.preventDefault();
		}
	} );

	// Datum/Standort im Kalender: sofort anzeigen.
	document.querySelectorAll( '[data-htb-absenden]' ).forEach( function ( feld ) {
		feld.addEventListener( 'change', function () {
			feld.form.submit();
		} );
	} );

	// Neue Buchung: Felder passend zu Bootstyp und Tarif.
	var angebot = document.querySelector( '[data-htb-angebot]' );
	if ( angebot ) {
		var zeitfelder = document.querySelector( '.htb-zeitfelder' );
		var boote = document.querySelector( '[data-htb-boote]' );
		var personen = document.querySelector( '[data-htb-personen]' );
		var anpassen = function () {
			var o = angebot.options[ angebot.selectedIndex ];
			zeitfelder.setAttribute( 'data-art', o.dataset.art );
			var zeit = zeitfelder.querySelector( 'input[name="zeit"]' );
			zeit.step = o.dataset.raster;
			zeit.required = o.dataset.art !== 'mehrtag';
			zeitfelder.querySelector( 'input[name="bis"]' ).required = o.dataset.art === 'mehrtag';
			zeitfelder.querySelector( 'input[name="dauer"]' ).required = o.dataset.art === 'slot';
			var hinweis = zeitfelder.querySelector( '.htb-dauern' );
			if ( hinweis ) {
				hinweis.textContent = o.dataset.dauern ? 'angeboten: ' + o.dataset.dauern + ' h' : '';
			}
			personen.max = o.dataset.personen;
			Array.prototype.forEach.call( boote.options, function ( b ) {
				var passt = ! b.dataset.typ || b.dataset.typ === o.dataset.typ;
				b.hidden = ! passt;
				b.disabled = ! passt;
				if ( ! passt && b.selected ) {
					boote.value = '0';
				}
			} );
		};
		angebot.addEventListener( 'change', anpassen );
		anpassen();
	}

	// Tarif: nur die Felder der gewählten Art zeigen.
	var art = document.querySelector( '.htb-tarif select[name="art"]' );
	if ( art ) {
		var zeigen = function () {
			document.querySelectorAll( '.htb-tarif .htb-nur-art' ).forEach( function ( t ) {
				t.hidden = t.dataset.art.split( ' ' ).indexOf( art.value ) < 0;
			} );
		};
		art.addEventListener( 'change', zeigen );
		zeigen();
	}

	// Bild des Bootstyps aus der Mediathek.
	var waehlen = document.querySelector( '[data-htb-bild-waehlen]' );
	if ( waehlen && window.wp && wp.media ) {
		var id = document.querySelector( '[data-htb-bild-id]' );
		var vorschau = document.querySelector( '[data-htb-bild-vorschau]' );
		var entfernen = document.querySelector( '[data-htb-bild-entfernen]' );
		var rahmen;
		waehlen.addEventListener( 'click', function () {
			rahmen = rahmen || wp.media( { title: waehlen.textContent, library: { type: 'image' }, multiple: false } );
			rahmen.off( 'select' ).on( 'select', function () {
				var bild = rahmen.state().get( 'selection' ).first().toJSON();
				id.value = bild.id;
				var url = ( bild.sizes && bild.sizes.thumbnail ? bild.sizes.thumbnail : bild ).url;
				vorschau.innerHTML = '';
				var img = document.createElement( 'img' );
				img.src = url;
				img.alt = '';
				vorschau.appendChild( img );
				entfernen.hidden = false;
			} );
			rahmen.open();
		} );
		entfernen.addEventListener( 'click', function () {
			id.value = '0';
			vorschau.innerHTML = '';
			entfernen.hidden = true;
		} );
	} else if ( waehlen ) {
		waehlen.hidden = true;
	}
} )();
