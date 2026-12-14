/* HYPE:TECH Buchung – Editor ohne Build-Schritt. Der Kalender selbst läuft nur auf der Website
 * (er braucht Live-Daten); hier stehen ein Platzhalter und die optionale Vorauswahl. */
( function ( blocks, element, blockEditor, components ) {
	'use strict';
	var el = element.createElement;
	var daten = window.hypetechBuchungEditor || { standorte: [], bootstypen: [] };

	function optionen( liste, leer ) {
		return [ { label: leer, value: 0 } ].concat(
			liste.map( function ( x ) {
				return { label: x.name, value: x.id };
			} )
		);
	}

	blocks.registerBlockType( 'hypetech/buchung', {
		edit: function ( props ) {
			var a = props.attributes;
			var typen = daten.bootstypen.filter( function ( t ) {
				return ! a.standort || t.standort === a.standort;
			} );
			var gewaehlt = daten.bootstypen.filter( function ( t ) {
				return t.id === a.bootstyp;
			} )[ 0 ];
			var ort = daten.standorte.filter( function ( s ) {
				return s.id === a.standort;
			} )[ 0 ];

			return el(
				'div',
				blockEditor.useBlockProps( { className: 'htb htb--editor' } ),
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: 'Reservierung' },
						daten.standorte.length > 1
							? el( components.SelectControl, {
									label: 'Standort',
									value: a.standort,
									options: optionen( daten.standorte, '– alle –' ),
									onChange: function ( v ) {
										props.setAttributes( { standort: parseInt( v, 10 ) || 0, bootstyp: 0 } );
									},
							  } )
							: null,
						el( components.SelectControl, {
							label: 'Bootstyp vorwählen',
							value: a.bootstyp,
							options: optionen( typen, '– Besucher wählt –' ),
							onChange: function ( v ) {
								props.setAttributes( { bootstyp: parseInt( v, 10 ) || 0 } );
							},
						} ),
						el( components.TextControl, {
							label: 'Link zur Datenschutzerklärung (leer = automatisch)',
							value: a.privacyUrl,
							onChange: function ( v ) {
								props.setAttributes( { privacyUrl: v } );
							},
						} )
					)
				),
				el( 'p', { className: 'htb__editor-titel' }, 'Reservierung' ),
				el(
					'p',
					null,
					daten.bootstypen.length
						? 'Hier erscheint auf der Website der Buchungskalender' +
								( gewaehlt ? ' für „' + gewaehlt.name + '“' : ort ? ' für den Standort „' + ort.name + '“' : '' ) +
								'. Datum, Uhrzeit und Dauer wählen die Besucher selbst; jede Anfrage wird vom Verleih bestätigt.'
						: 'Noch keine buchbaren Bootstypen angelegt (site.json → buchung, dann npm run import).'
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components );
