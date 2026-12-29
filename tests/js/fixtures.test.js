/**
 * Runs the shared fixtures against the JavaScript engine: node tests/js/fixtures.test.js
 *
 * @package WebberZone_Calculated_Fields
 */
'use strict';

const assert = require( 'assert' );
const fs = require( 'fs' );
const path = require( 'path' );
const engine = require( '../../assets/js/engine.js' );

const doc = JSON.parse( fs.readFileSync( path.join( __dirname, '../fixtures/engine.json' ), 'utf8' ) );
const SERVER = [ 'label' ];
let failures = 0;
let ran = 0;

function same( expected, actual ) {
	if ( actual instanceof engine.DateValue ) {
		actual = String( actual );
	}
	if ( Array.isArray( expected ) ) {
		assert.strictEqual( actual.length, expected.length );
		expected.forEach( ( value, i ) => same( value, actual[ i ] ) );
	} else if ( 'number' === typeof expected ) {
		assert.notStrictEqual( typeof actual, 'string' );
		assert.ok( Math.abs( expected - Number( actual ) ) <= 1e-9 * Math.max( 1, Math.abs( expected ) ), `${ actual } !== ${ expected }` );
	} else {
		assert.strictEqual( actual, expected );
	}
}

function check( name, run ) {
	ran++;
	try {
		run();
	} catch ( error ) {
		failures++;
		console.error( `FAIL ${ name }: ${ error.message }` );
	}
}

for ( const [ name, spec ] of Object.entries( doc.functions ) ) {
	if ( ! SERVER.includes( name ) ) {
		check( `${ name } is implemented`, () => assert.ok( engine.supported( name ), 'missing' ) );
	}
	assert.strictEqual( typeof spec.list, 'boolean' );
}

for ( const item of doc.cases ) {
	if ( ! item.ast || /\blabel\s*\(/.test( item.f ) ) {
		continue;
	}
	check( item.f, () => {
		const evaluator = new engine.Evaluator( { now: doc.now } );
		let result;
		try {
			result = evaluator.evaluate( item.ast, JSON.parse( JSON.stringify( doc.data ) ) );
		} catch ( error ) {
			assert.ok( item.error && error instanceof engine.FormulaError, error.message );
			return;
		}
		assert.ok( ! item.error, `expected an error, got ${ result }` );
		same( item.expected, result );
	} );
}

function build( value ) {
	if ( Array.isArray( value ) ) {
		return value.map( build );
	}
	if ( null !== value && 'object' === typeof value ) {
		if ( undefined !== value.$f ) {
			const cell = new engine.Cell( doc.asts[ value.$f ], value.$t, value.$d ?? null );
			cell.current = value.$c ?? '';
			return cell;
		}
		return Object.fromEntries( Object.entries( value ).map( ( [ key, child ] ) => [ key, build( child ) ] ) );
	}
	return value;
}

doc.trees.forEach( ( tree, index ) => {
	check( `tree ${ index }`, () => {
		const cells = new engine.Evaluator( { now: doc.now } ).calculate( build( tree.data ) );
		assert.strictEqual( cells.length, tree.expected.length );
		tree.expected.forEach( ( expected, i ) => same( expected, cells[ i ].value ) );
	} );
} );

check( 'number formatting matches PHP', () => {
	const samples = { 0.30000000000000004: '0.3', 1e-7: '1.0E-7', 1e15: '1000000000000000', 1.5e-10: '1.5E-10', 83333.333333333333: '83333.333333333', 1.5e20: '1.5E+20' };
	for ( const [ number, text ] of Object.entries( samples ) ) {
		assert.strictEqual( engine.formatNumber( Number( number ) ), text );
	}
} );

// ACF's initial ready action has no scope. A thrown callback stops all later field initialization.
check( 'ACF ready initializes read-only fields without an element', () => {
	const actions = {};
	const document = {};
	const locked = [];
	const scope = ( root ) => ( {
		find() { return this; },
		addBack() { return this; },
		prop( key, value ) { assert.strictEqual( key, 'readOnly' ); assert.strictEqual( value, true ); locked.push( root ); },
		on() { return this; },
	} );
	const window = { jQuery: scope, acf: { addAction( name, callback ) { ( actions[ name ] ??= [] ).push( callback ); } } };
	require( 'vm' ).runInNewContext( fs.readFileSync( path.join( __dirname, '../../assets/js/editor-preview.js' ), 'utf8' ), { window, document, setTimeout() {} } );
	actions.ready.forEach( ( callback ) => callback() );
	const appended = {};
	actions.append.forEach( ( callback ) => callback( scope( appended ) ) );
	assert.deepStrictEqual( locked, [ document, appended ] );
} );

console.log( `${ ran - failures }/${ ran } JavaScript checks passed` );
process.exit( failures ? 1 : 0 );
