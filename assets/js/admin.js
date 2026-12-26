/**
 * Live formula validation in the ACF field group editor.
 *
 * @package WebberZone_Calculated_Fields
 */
( function () {
	'use strict';

	const timers = new WeakMap();

	document.addEventListener( 'input', ( event ) => {
		const input = event.target;
		const setting = input.closest ? input.closest( '.acf-field-setting-formula' ) : null;
		if ( ! setting ) {
			return;
		}
		clearTimeout( timers.get( input ) );
		timers.set( input, setTimeout( () => validate( input, setting ), 400 ) );
	} );

	function show( input, message ) {
		let note = input.parentNode.querySelector( '.wzcf-validation' );
		if ( ! note ) {
			note = document.createElement( 'p' );
			note.className = 'wzcf-validation';
			note.setAttribute( 'role', 'alert' );
			input.parentNode.appendChild( note );
		}
		note.textContent = message;
	}

	function validate( input ) {
		const formula = input.value;
		if ( ! formula.trim() ) {
			show( input, '' );
			return;
		}
		window.wp.apiFetch( { path: '/wzcf/v1/validate', method: 'POST', data: { formula } } ).then( ( result ) => {
			if ( input.value === formula ) {
				show( input, result.message );
			}
		} ).catch( () => show( input, '' ) );
	}
}() );
