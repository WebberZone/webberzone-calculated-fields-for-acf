/**
 * Formula tester, site check and reference search.
 *
 * @package WebberZone_Calculated_Fields
 */
( function () {
	'use strict';

	const text = window.wzcfTools;
	const format = ( template, ...values ) => template.replace( /%(?:(\d)\$)?s/g, ( match, n ) => values[ n ? n - 1 : 0 ] );
	const post = ( path, data ) => window.wp.apiFetch( { path: `/wzcf/v1/${ path }`, method: 'POST', data } );
	const add = ( parent, tag, content ) => {
		const element = document.createElement( tag );
		element.textContent = content;
		return parent.appendChild( element );
	};

	document.getElementById( 'wzcf-search' ).addEventListener( 'input', ( event ) => {
		const term = event.target.value.toLowerCase();
		document.querySelectorAll( '.wzcf-reference tbody tr' ).forEach( ( row ) => {
			row.hidden = ! row.textContent.toLowerCase().includes( term );
		} );
	} );

	document.getElementById( 'wzcf-test' ).addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		const output = event.target.querySelector( '.wzcf-output' );
		post( 'test', {
			formula: document.getElementById( 'wzcf-formula' ).value,
			values: document.getElementById( 'wzcf-values' ).value,
		} ).then( ( result ) => {
			const where = result.position ? ` (${ format( text.position, result.position ) })` : '';
			output.textContent = result.valid ? `${ text.result } ${ result.result }` : result.message + where;
		} ).catch( () => {
			output.textContent = text.failed;
		} );
	} );

	const button = document.getElementById( 'wzcf-run-check' );
	button.addEventListener( 'click', async () => {
		const status = document.querySelector( '.wzcf-status' );
		const problems = document.querySelector( '.wzcf-problems' );
		const table = document.querySelector( '.wzcf-differences' );
		const body = table.querySelector( 'tbody' );
		button.disabled = true;
		problems.textContent = '';
		body.textContent = '';
		table.hidden = true;
		try {
			const lint = await post( 'check/lint' );
			lint.problems.forEach( ( problem ) => add( problems, 'li', problem ) );
			const summary = format( text.lint, lint.count, lint.problems.length );
			status.textContent = summary;
			let offset = 0;
			let differ = 0;
			while ( null !== offset ) {
				const batch = await post( 'check/batch', { offset } );
				batch.differences.forEach( ( item ) => {
					const row = add( body, 'tr', '' );
					[ item.object, item.field, JSON.stringify( item.old ), `${ JSON.stringify( item.new ) }${ item.noise ? ` ${ text.noise }` : '' }` ].forEach( ( value ) => add( row, 'td', value ) );
				} );
				batch.unavailable.forEach( ( item ) => add( problems, 'li', `${ text.unavailable } ${ item.object } ${ item.field }. ${ item.reason }` ) );
				differ += batch.differences.length;
				table.hidden = ! differ;
				offset = batch.next;
				status.textContent = `${ summary } ${ format( text.progress, null === offset ? batch.total : offset, batch.total, differ ) }`;
			}
			status.textContent += ` ${ text.done }`;
		} catch ( error ) {
			status.textContent = text.failed;
		}
		button.disabled = false;
	} );
}() );
