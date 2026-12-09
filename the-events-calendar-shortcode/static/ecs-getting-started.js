/**
 * Welcome page: editor tabs, shortcode builder, copy button and preview.
 *
 * @since 4.2.0
 */
( function() {
	var settings = window.tecsGettingStarted || {};

	document.querySelectorAll( '.tecs-gs-tab' ).forEach( function( tab ) {
		tab.addEventListener( 'click', function() {
			document.querySelectorAll( '.tecs-gs-tab' ).forEach( function( other ) {
				var active = other === tab;
				other.setAttribute( 'aria-selected', active ? 'true' : 'false' );
				other.classList.toggle( 'border-[#EB6924]', active );
				other.classList.toggle( 'text-[#EB6924]', active );
				other.classList.toggle( 'border-transparent', ! active );
				other.classList.toggle( 'text-gray-500', ! active );
				other.classList.toggle( 'hover:text-gray-700', ! active );
			} );
			document.querySelectorAll( '.tecs-gs-panel' ).forEach( function( panel ) {
				panel.classList.toggle( 'hidden', panel.id !== 'tecs-gs-panel-' + tab.dataset.tab );
			} );
		} );
	} );

	var output = document.getElementById( 'tecs-gs-shortcode' );
	var preview = document.getElementById( 'tecs-gs-preview' );
	var fields = document.querySelectorAll( '.tecs-gs-att' );
	if ( ! output ) {
		return;
	}

	function values() {
		var atts = {};
		fields.forEach( function( field ) {
			var value = 'checkbox' === field.type ? ( field.checked ? ( field.dataset.on || 'true' ) : '' ) : field.value.trim();
			if ( value && value !== field.dataset.default ) {
				atts[ field.dataset.att ] = value;
			}
		} );
		return atts;
	}

	var timer;
	function update() {
		var atts = values();
		output.textContent = '[ecs-list-events' + Object.keys( atts ).map( function( key ) {
			return ' ' + key + '="' + atts[ key ].replace( /"/g, '' ) + '"';
		} ).join( '' ) + ']';

		clearTimeout( timer );
		timer = setTimeout( function() {
			var body = new FormData();
			body.append( 'action', 'tecs_getting_started_preview' );
			body.append( 'nonce', settings.nonce );
			Object.keys( atts ).forEach( function( key ) {
				body.append( key, atts[ key ] );
			} );
			fetch( settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function( response ) {
					return response.json();
				} )
				.then( function( response ) {
					if ( response && response.success ) {
						preview.innerHTML = response.data.html;
					}
				} );
		}, 300 );
	}

	fields.forEach( function( field ) {
		field.addEventListener( 'input', update );
		field.addEventListener( 'change', update );
	} );
	update();

	document.getElementById( 'tecs-gs-copy' ).addEventListener( 'click', function() {
		var button = this;
		var label = button.textContent;
		var done = function() {
			button.textContent = settings.copied;
			setTimeout( function() {
				button.textContent = label;
			}, 2000 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( output.textContent ).then( done );
		} else {
			var range = document.createRange();
			range.selectNodeContents( output );
			window.getSelection().removeAllRanges();
			window.getSelection().addRange( range );
			document.execCommand( 'copy' );
			done();
		}
	} );
} )();
