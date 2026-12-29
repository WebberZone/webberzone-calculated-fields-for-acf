/**
 * Recalculate formula fields as a form is edited. The server recalculates on save.
 *
 * @package WebberZone_Calculated_Fields
 */
( function ( $ ) {
	'use strict';

	const engine = window.wzcfEngine;
	const config = window.wzcfPreview || {};
	let timer = 0;
	let request = 0;

	const own = ( elements, owner ) => Array.from( elements ).filter( ( el ) => el.parentElement.closest( '.acf-field' ) === owner && ! el.closest( '.acf-clone, .clones' ) );

	function rootOf( element ) {
		const block = element.closest( '.acf-block-fields, .acf-block-panel' );
		if ( block ) {
			return block;
		}
		const form = element.closest( 'form' );
		return ! form || /metabox-location-/.test( form.className ) ? document.body : form;
	}

	function input( field, selector ) {
		return Array.from( field.querySelectorAll( selector ) ).find( ( el ) => el.closest( '.acf-field' ) === field ) || null;
	}

	function inputs( field, selector ) {
		return Array.from( field.querySelectorAll( selector ) ).filter( ( el ) => el.closest( '.acf-field' ) === field );
	}

	function read( field ) {
		const type = field.dataset.type;
		if ( 'true_false' === type ) {
			const box = input( field, 'input[type="checkbox"]' );
			return box && box.checked ? '1' : '0';
		}
		if ( 'checkbox' === type ) {
			return inputs( field, 'input[type="checkbox"]:checked' ).map( ( el ) => el.value );
		}
		if ( 'radio' === type || 'button_group' === type ) {
			const checked = input( field, 'input[type="radio"]:checked' );
			return checked ? checked.value : '';
		}
		if ( 'relationship' === type ) {
			return inputs( field, '.values-list input[type="hidden"]' ).map( ( el ) => el.value );
		}
		if ( 'date_picker' === type || 'date_time_picker' === type || 'time_picker' === type ) {
			const hidden = input( field, '.acf-input input[type="hidden"]' );
			return hidden ? hidden.value : '';
		}
		const select = input( field, 'select' );
		if ( select ) {
			return select.multiple ? Array.from( select.selectedOptions, ( option ) => option.value ) : select.value;
		}
		const control = input( field, 'textarea, input:not([type="hidden"]):not([type="button"]):not([type="submit"])' ) || input( field, 'input[type="hidden"]' );
		return control ? control.value : '';
	}

	function build( fields, prefix, state ) {
		const record = {};
		fields.forEach( ( field ) => {
			const name = field.dataset.name;
			const type = field.dataset.type;
			if ( ! name || [ 'tab', 'message', 'accordion', 'password' ].includes( type ) ) {
				return;
			}
			const meta = prefix + name;
			if ( field.dataset.wzcf ) {
				let spec;
				try {
					spec = JSON.parse( field.dataset.wzcf );
				} catch ( error ) {
					return;
				}
				const cell = new engine.Cell( spec.ast, spec.type, spec.decimals, meta );
				cell.element = field;
				// What the field held before any preview wrote into it.
				cell.current = undefined === field.wzcfOriginal ? read( field ) : field.wzcfOriginal;
				record[ name ] = cell;
			} else if ( 'group' === type || 'clone' === type ) {
				record[ name ] = build( own( field.querySelectorAll( '.acf-field' ), field ), 'clone' === type ? prefix : meta + '_', state );
				JSON.parse( field.dataset.wzcfBare || '[]' ).forEach( ( bare ) => {
					if ( bare in record[ name ] && ! Object.prototype.hasOwnProperty.call( record, bare ) ) {
						record[ bare ] = record[ name ][ bare ];
					}
				} );
			} else if ( 'repeater' === type ) {
				if ( field.querySelector( '.acf-repeater[data-pagination="1"], .acf-repeater[data-pagination="true"]' ) ) {
					state.partial = true;
				}
				const rows = Array.from( field.querySelectorAll( '.acf-row' ) ).filter( ( row ) => row.closest( '.acf-field' ) === field && ! row.classList.contains( 'acf-clone' ) && ! row.classList.contains( '-deleted' ) );
				record[ name ] = rows.map( ( row, i ) => build( own( row.querySelectorAll( '.acf-field' ), field ), `${ meta }_${ i }_`, state ) );
			} else if ( 'flexible_content' === type ) {
				const layouts = Array.from( field.querySelectorAll( '.layout' ) ).filter( ( row ) => row.closest( '.acf-field' ) === field && ! row.closest( '.clones' ) );
				record[ name ] = layouts.map( ( row, i ) => Object.assign( build( own( row.querySelectorAll( '.acf-field' ), field ), `${ meta }_${ i }_`, state ), { acf_fc_layout: row.dataset.layout } ) );
			} else {
				record[ name ] = read( field );
			}
		} );
		return record;
	}

	function show( cell, value ) {
		const field = cell.element;
		const text = null === value || undefined === value ? '' : 'number' === typeof value ? engine.formatNumber( value ) : String( value );
		if ( 'true_false' === cell.type ) {
			const box = input( field, 'input[type="checkbox"]' );
			if ( box && box.checked !== ( '1' === text ) ) {
				field.wzcfOriginal = field.wzcfOriginal ?? ( box.checked ? '1' : '0' );
				box.checked = '1' === text;
				$( box ).trigger( 'change' );
			}
			return;
		}
		const dated = 'date_picker' === cell.type || 'date_time_picker' === cell.type || 'time_picker' === cell.type;
		const control = dated ? input( field, '.acf-input input[type="hidden"]' ) : input( field, 'textarea, select, input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"])' );
		if ( ! control ) {
			return;
		}
		const before = control.value;
		const original = field.wzcfOriginal ?? before;
		control.value = text;
		// The browser may normalise the value; only a real change may trigger another pass.
		if ( control.value === before ) {
			return;
		}
		field.wzcfOriginal = original;
		field.wzcfControl = control;
		if ( dated ) {
			const visible = input( field, 'input[type="text"]' );
			if ( visible ) {
				visible.value = 'date_picker' === cell.type ? text.replace( /^(\d{4})(\d{2})(\d{2})$/, '$1-$2-$3' ) : text;
			}
		}
		$( control ).trigger( 'change' );
	}

	function pending( cell ) {
		const control = input( cell.element, 'textarea, input:not([type="hidden"])' );
		if ( control ) {
			control.placeholder = config.pending;
		}
	}

	function formValues( root ) {
		const values = {};
		root.querySelectorAll( '[name^="acf["]' ).forEach( ( el ) => {
			if ( el.disabled || el.closest( '.acf-clone, .clones' ) || ( ( 'checkbox' === el.type || 'radio' === el.type ) && ! el.checked ) ) {
				return;
			}
			// Post what a formula field held, not an earlier preview of it.
			const owner = el.closest( '.acf-field' );
			const value = owner && owner.wzcfControl === el && undefined !== owner.wzcfOriginal ? owner.wzcfOriginal : el.value;
			const keys = Array.from( el.name.matchAll( /\[([^\]]*)\]/g ), ( m ) => m[ 1 ] );
			if ( keys.some( ( key ) => [ '__proto__', 'constructor', 'prototype', 'acfcloneindex' ].includes( key ) ) ) {
				return;
			}
			let target = values;
			keys.forEach( ( key, i ) => {
				const slot = '' === key ? Object.keys( target ).length : key;
				if ( i === keys.length - 1 ) {
					target[ slot ] = el.multiple ? Array.from( el.selectedOptions, ( option ) => option.value ) : value;
					return;
				}
				if ( 'object' !== typeof target[ slot ] ) {
					target[ slot ] = {};
				}
				target = target[ slot ];
			} );
		} );
		return values;
	}

	function fromServer( root, cells, partial ) {
		const postId = window.acf.get( 'post_id' );
		// Block inputs are named per block, so the route cannot read them.
		if ( ! config.url || ! postId || root.matches( '.acf-block-fields, .acf-block-panel' ) || ! /^(\d+|(user|term)_\d+|options.*)$/.test( String( postId ) ) ) {
			cells.forEach( pending );
			return;
		}
		const current = ++request;
		window.fetch( config.url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
			body: JSON.stringify( { post_id: postId, acf: formValues( root ) } ),
		} ).then( ( response ) => ( response.ok ? response.json() : Promise.reject( response ) ) ).then( ( result ) => {
			if ( current !== request ) {
				return;
			}
			cells.forEach( ( cell ) => {
				// Input names carry the real row keys; a paginated page's positions do not.
				const control = input( cell.element, '[name^="acf["]' );
				const path = control ? Array.from( control.name.matchAll( /\[([^\]]*)\]/g ), ( m ) => m[ 1 ] ).filter( Boolean ).join( '/' ) : '';
				if ( Object.prototype.hasOwnProperty.call( result.inputs, path ) ) {
					show( cell, result.inputs[ path ] );
				} else if ( ! partial && Object.prototype.hasOwnProperty.call( result.values, cell.meta ) ) {
					show( cell, result.values[ cell.meta ] );
				} else {
					pending( cell );
				}
			} );
		} ).catch( () => cells.forEach( pending ) );
	}

	function calculate( root ) {
		const top = Array.from( root.querySelectorAll( '.acf-field' ) ).filter( ( el ) => {
			const parent = el.parentElement.closest( '.acf-field' );
			return ( ! parent || ! root.contains( parent ) ) && ! el.closest( '.acf-clone, .clones' );
		} );
		const state = { partial: false };
		const data = build( top, '', state );
		const now = new Date( Date.now() + ( config.offset || 0 ) * 1000 ).toISOString().slice( 0, 19 ).replace( 'T', ' ' );
		const cells = new engine.Evaluator( { now, strict: true } ).calculate( data );

		cells.filter( ( cell ) => ! state.partial && ! cell.server ).forEach( ( cell ) => {
			// With every input blank, only undo what an earlier preview wrote.
			if ( ! cell.kept || undefined !== cell.element.wzcfOriginal ) {
				show( cell, cell.value );
			}
		} );
		const remote = cells.filter( ( cell ) => state.partial || cell.server );
		if ( remote.length ) {
			fromServer( root, remote, state.partial );
		}
	}

	function schedule( element ) {
		if ( ! element || ! element.closest ) {
			return;
		}
		const root = rootOf( element );
		if ( ! root.querySelector( '.acf-field[data-wzcf]' ) ) {
			return;
		}
		clearTimeout( timer );
		timer = setTimeout( () => calculate( root ), 150 );
	}

	// ACF renders the attribute on text-like inputs; cover the rest.
	function lock( $el ) {
		// ACF's ready action has no element; append provides a scope.
		$el = $el || $( document );
		$el.find( '.wzcf-readonly' ).addBack( '.wzcf-readonly' ).find( 'input:not([type="hidden"]), textarea' ).prop( 'readOnly', true );
	}

	$( document ).on( 'keydown mousedown click', '.wzcf-readonly select, .wzcf-readonly input[type="checkbox"], .wzcf-readonly input[type="radio"], .wzcf-readonly input[type="range"]', ( event ) => {
		if ( 'Tab' !== event.key ) {
			event.preventDefault();
		}
	} );

	window.acf.addAction( 'ready', lock );
	window.acf.addAction( 'append', lock );

	$( document ).on( 'input change', '.acf-field :input', function ( event ) {
		const field = this.closest( '.acf-field' );
		// Typed by the user, so this is now the value to keep.
		if ( field.dataset.wzcf && event.originalEvent && event.originalEvent.isTrusted ) {
			delete field.wzcfOriginal;
		}
		schedule( this );
	} );

	[ 'append', 'remove', 'sortstop' ].forEach( ( action ) => {
		window.acf.addAction( action, ( $el ) => {
			const element = $el && $el[ 0 ];
			const root = element ? rootOf( element ) : document.body;
			setTimeout( () => schedule( root.querySelector( '.acf-field' ) ), 'remove' === action ? 500 : 0 );
		} );
	} );
}( window.jQuery ) );
