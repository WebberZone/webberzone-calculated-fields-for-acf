/**
 * WebberZone Calculated Fields for ACF: browser port of the PHP engine, used for previews.
 *
 * It takes syntax trees from PHP; it has no parser and never evaluates code.
 *
 * @package WebberZone_Calculated_Fields
 */
( function ( root ) {
	'use strict';

	const LIST = new Set( ( 'and or xor in gcd lcm sum product average avg median mode min max count counta countblank countif sumif averageif minif maxif ' +
		'stdev stdevp var varp large small first last nth join unique sumproduct weighted_average concat npv' ).split( ' ' ) );
	const RAW = new Set( 'if ifs switch iferror coalesce choose row_number running_total label'.split( ' ' ) );
	const ALIASES = { arcsin: 'asin', arccos: 'acos', arctan: 'atan', arcsinh: 'asinh', arccosh: 'acosh', arctanh: 'atanh', arsinh: 'asinh', arcosh: 'acosh', artanh: 'atanh' };
	const MAX_TEXT = 100000;
	const DATE_TYPES = [ 'date_picker', 'date_time_picker', 'time_picker' ];
	const custom = {};

	class FormulaError extends Error {}
	class Unsupported extends Error {}

	const fail = ( message ) => {
		throw new FormulaError( message );
	};
	const has = ( object, key ) => Object.prototype.hasOwnProperty.call( object, key );
	const pad = ( n, width = 2 ) => String( n ).padStart( width, '0' );

	class DateValue {
		constructor( ts, kind = 'date' ) {
			if ( ! ( ts >= -62135596800 && ts <= 253402300799 ) ) {
				fail( 'Date out of range.' );
			}
			this.ts = ts;
			this.kind = kind;
		}

		static fromParts( year, month, day, hour = 0, minute = 0, second = 0, kind = 'date' ) {
			if ( [ year, month, day, hour, minute, second ].some( ( part ) => Math.abs( part ) > 1000000 ) ) {
				fail( 'Date out of range.' );
			}
			const date = new Date( 0 );
			date.setUTCFullYear( year, month - 1, day );
			date.setUTCHours( hour, minute, second, 0 );
			return new DateValue( date.getTime() / 1000, kind );
		}

		static parse( value ) {
			if ( value instanceof DateValue ) {
				return value;
			}
			const text = toText( value );
			const m = text.match( /^(\d{4})(\d{2})(\d{2})$/ ) || text.match( /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?$/ );
			if ( m ) {
				const [ year, month, day ] = [ +m[ 1 ], +m[ 2 ], +m[ 3 ] ];
				const check = DateValue.fromParts( year, month, day );
				if ( year < 1 || check.part( 'n' ) !== month || check.part( 'j' ) !== day ) {
					fail( 'Invalid date.' );
				}
				return DateValue.fromParts( year, month, day, +( m[ 4 ] || 0 ), +( m[ 5 ] || 0 ), +( m[ 6 ] || 0 ), undefined !== m[ 4 ] ? 'datetime' : 'date' );
			}
			const t = text.match( /^(\d{1,2}):(\d{2})(?::(\d{2}))?$/ );
			if ( t ) {
				return DateValue.fromParts( 1970, 1, 1, +t[ 1 ], +t[ 2 ], +( t[ 3 ] || 0 ), 'time' );
			}
			return fail( 'Not a date.' );
		}

		part( char ) {
			const d = new Date( this.ts * 1000 );
			const [ Y, n, j, G, w ] = [ d.getUTCFullYear(), d.getUTCMonth() + 1, d.getUTCDate(), d.getUTCHours(), d.getUTCDay() ];
			const months = [ 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ];
			const days = [ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ];
			const dayOfYear = () => ( Date.UTC( 2000, n - 1, j ) - Date.UTC( 2000, 0, 1 ) ) / 86400000 - ( n > 2 && ! leap() ? 1 : 0 );
			const leap = () => ( 0 === Y % 4 && 0 !== Y % 100 ) || 0 === Y % 400;
			switch ( char ) {
				case 'd': return pad( j );
				case 'D': return days[ w ].slice( 0, 3 );
				case 'j': return j;
				case 'l': return days[ w ];
				case 'N': return w || 7;
				case 'w': return w;
				case 'z': return dayOfYear();
				case 'W': {
					const thursday = this.ts + ( 4 - ( w || 7 ) ) * 86400;
					const year = new Date( thursday * 1000 ).getUTCFullYear();
					return pad( Math.floor( ( Math.floor( thursday / 86400 ) - Math.floor( DateValue.fromParts( year, 1, 1 ).ts / 86400 ) ) / 7 ) + 1 );
				}
				case 'F': return months[ n - 1 ];
				case 'm': return pad( n );
				case 'M': return months[ n - 1 ].slice( 0, 3 );
				case 'n': return n;
				case 't': return new Date( DateValue.fromParts( Y, n + 1, 0 ).ts * 1000 ).getUTCDate();
				case 'L': return leap() ? 1 : 0;
				case 'Y': return pad( Y, 4 );
				case 'y': return pad( Y % 100 );
				case 'a': return G < 12 ? 'am' : 'pm';
				case 'A': return G < 12 ? 'AM' : 'PM';
				case 'g': return G % 12 || 12;
				case 'G': return G;
				case 'h': return pad( G % 12 || 12 );
				case 'H': return pad( G );
				case 'i': return pad( d.getUTCMinutes() );
				case 's': return pad( d.getUTCSeconds() );
				default: return char;
			}
		}

		format( format ) {
			let out = '';
			for ( let i = 0; i < format.length; i++ ) {
				if ( '\\' === format[ i ] && i + 1 < format.length ) {
					out += format[ ++i ];
				} else {
					out += 'dDjlNwzWFmMntLYyaAgGhHis'.includes( format[ i ] ) ? this.part( format[ i ] ) : format[ i ];
				}
			}
			return out;
		}

		toString() {
			return this.format( { date: 'Y-m-d', datetime: 'Y-m-d H:i:s', time: 'H:i:s' }[ this.kind ] );
		}
	}

	class Cell {
		constructor( ast, type = 'number', decimals = null, meta = null ) {
			this.ast = ast;
			this.type = type;
			this.decimals = decimals;
			this.meta = meta;
			this.chain = [];
			this.done = false;
			this.value = null;
			this.error = '';
			this.server = false;
			this.current = '';
			this.kept = false;
		}
	}

	const isList = Array.isArray;
	const isRecord = ( v ) => null !== v && 'object' === typeof v && ! isList( v ) && ! ( v instanceof DateValue ) && ! ( v instanceof Cell );

	function single( value ) {
		while ( isList( value ) ) {
			if ( ! value.length ) {
				return null;
			}
			if ( 1 !== value.length ) {
				fail( 'A list cannot be used as a single value.' );
			}
			value = value[ 0 ];
		}
		if ( isRecord( value ) ) {
			fail( 'A list cannot be used as a single value.' );
		}
		return value;
	}

	const flatten = ( value ) => ( isList( value ) ? value.reduce( ( out, item ) => {
		if ( isList( item ) ) {
			for ( const leaf of flatten( item ) ) {
				out.push( leaf );
			}
		} else {
			out.push( item );
		}
		return out;
	}, [] ) : [ value ] );

	const isNumeric = ( v ) => 'number' === typeof v || 'boolean' === typeof v || ( 'string' === typeof v && /^[ \t\n\r\f\v]*[-+]?(\d+(\.\d*)?|\.\d+)([eE][-+]?\d+)?[ \t\n\r\f\v]*$/.test( v ) );
	const isBlank = ( v ) => null === v || undefined === v || '' === v || ( isList( v ) && ! v.length );

	function toNumber( value ) {
		value = single( value );
		if ( value instanceof DateValue ) {
			return value.ts / 86400;
		}
		return isNumeric( value ) ? Number( value ) : 0;
	}

	function formatNumber( n ) {
		if ( ! Number.isFinite( n ) ) {
			return '0';
		}
		if ( Number.isInteger( n ) && Math.abs( n ) <= 9007199254740992 ) {
			return String( n || 0 );
		}
		const [ mantissa, exponent ] = n.toExponential( 13 ).split( 'e' );
		const exp = Number( exponent );
		const trim = ( s ) => ( s.includes( '.' ) ? s.replace( /\.?0+$/, '' ) : s );
		if ( exp < -4 || exp >= 14 ) {
			let digits = trim( mantissa );
			digits = digits.includes( '.' ) ? digits : digits + '.0';
			return digits + 'E' + ( exp < 0 ? '-' : '+' ) + Math.abs( exp );
		}
		return trim( n.toFixed( Math.max( 0, 13 - exp ) ) );
	}

	function toText( value ) {
		value = single( value );
		if ( 'number' === typeof value ) {
			return formatNumber( value );
		}
		if ( 'boolean' === typeof value ) {
			return value ? '1' : '0';
		}
		return null === value || undefined === value ? '' : String( value );
	}

	function toBool( value ) {
		value = single( value );
		if ( value instanceof DateValue ) {
			return true;
		}
		if ( isNumeric( value ) ) {
			return 0 !== Number( value );
		}
		return ! isBlank( value ) && 'false' !== String( value ).toLowerCase();
	}

	const sign = ( n ) => ( n > 0 ? 1 : n < 0 ? -1 : 0 );

	function compare( a, b ) {
		a = single( a );
		b = single( b );
		if ( a instanceof DateValue || b instanceof DateValue ) {
			return sign( DateValue.parse( a ).ts - DateValue.parse( b ).ts );
		}
		if ( ( ! isBlank( a ) && ! isNumeric( a ) ) || ( ! isBlank( b ) && ! isNumeric( b ) ) ) {
			const x = toText( a );
			const y = toText( b );
			return x === y ? 0 : x < y ? -1 : 1;
		}
		return sign( toNumber( a ) - toNumber( b ) );
	}

	const snap = ( x ) => ( Number.isFinite( x ) ? Number( x.toPrecision( 15 ) ) : x );

	function round( x, places = 0, mode = 'half' ) {
		if ( ! Number.isFinite( x ) ) {
			return x;
		}
		places = Math.max( -15, Math.min( 15, Math.trunc( places ) ) );
		const factor = Number( '1e' + Math.abs( places ) );
		const scaled = snap( places >= 0 ? x * factor : x / factor );
		let abs = Math.abs( scaled );
		abs = 'up' === mode ? Math.ceil( abs ) : 'down' === mode ? Math.floor( abs ) : Math.floor( abs + 0.5 );
		let result = scaled < 0 ? -abs : abs;
		result = places >= 0 ? result / factor : result * factor;
		return result || 0;
	}

	function limit( text ) {
		if ( text.length > MAX_TEXT ) {
			fail( 'Text is too long.' );
		}
		return text;
	}

	function coerce( value, type, decimals = null ) {
		const formats = { date_picker: 'Ymd', date_time_picker: 'Y-m-d H:i:s', time_picker: 'H:i:s' };
		try {
			value = single( value );
			if ( formats[ type ] ) {
				return isBlank( value ) ? '' : DateValue.parse( value ).format( formats[ type ] );
			}
			if ( 'true_false' === type ) {
				return toBool( value ) ? 1 : 0;
			}
			if ( 'number' === type || 'range' === type || 'number' === typeof value || 'boolean' === typeof value ) {
				let number = toNumber( value );
				number = Number.isFinite( number ) ? number : 0;
				if ( null !== decimals ) {
					return round( number, decimals ).toFixed( Math.max( 0, Math.min( 15, decimals ) ) );
				}
				return number || 0;
			}
			return toText( value );
		} catch ( error ) {
			if ( error instanceof FormulaError ) {
				return formats[ type ] ? '' : 0;
			}
			throw error;
		}
	}

	function nonzero( value ) {
		return 0 === value ? fail( 'Division by zero.' ) : value;
	}

	function math( name, args ) {
		if ( 'pi' === name ) {
			return Math.PI;
		}
		if ( 'e' === name ) {
			return Math.E;
		}
		const x = toNumber( args[ 0 ] );
		const y = args.length > 1 ? toNumber( args[ 1 ] ) : null;
		const places = Math.trunc( y || 0 );
		switch ( name ) {
			case 'abs': return Math.abs( x );
			case 'sign': return sign( x );
			case 'sqrt': return Math.sqrt( x );
			case 'cbrt': return Math.cbrt( x );
			case 'exp': return Math.exp( x );
			case 'ln': return Math.log( x );
			case 'log': return null === y ? Math.log( x ) : Math.log( x ) / nonzero( Math.log( y ) );
			case 'log10': return Math.log10( x );
			case 'log2': return Math.log( x ) / Math.LN2;
			case 'pow': return x ** y;
			case 'mod': return x - nonzero( y ) * Math.floor( x / y );
			case 'int': return Math.floor( x );
			case 'trunc': return round( x, places, 'down' );
			case 'round': return round( x, places );
			case 'roundup': return round( x, places, 'up' );
			case 'rounddown': return round( x, places, 'down' );
			case 'ceil': return null === y ? Math.ceil( x ) : 0 === y ? 0 : Math.ceil( snap( x / y ) ) * y;
			case 'floor': return null === y ? Math.floor( x ) : 0 === y ? 0 : Math.floor( snap( x / y ) ) * y;
			case 'mround': return 0 === y ? 0 : round( x / y ) * y;
			case 'clamp': return Math.min( Math.max( x, y ), toNumber( args[ 2 ] ) );
			case 'fact': {
				if ( x < 0 || x > 170 ) {
					fail( 'Result is not a number.' );
				}
				let result = 1;
				for ( let i = 2; i <= x; i++ ) {
					result *= i;
				}
				return result;
			}
			case 'hypot': return Math.sqrt( x * x + y * y );
			case 'degrees': return ( x * 180 ) / Math.PI;
			case 'radians': return ( x * Math.PI ) / 180;
			case 'sin': return Math.sin( x );
			case 'cos': return Math.cos( x );
			case 'tan': return Math.tan( x );
			case 'cot': return 1 / nonzero( Math.tan( x ) );
			case 'sec': return 1 / nonzero( Math.cos( x ) );
			case 'csc': return 1 / nonzero( Math.sin( x ) );
			case 'asin': return Math.asin( x );
			case 'acos': return Math.acos( x );
			case 'atan': return Math.atan( x );
			case 'atan2': return Math.atan2( x, y );
			case 'acot': return Math.PI / 2 - Math.atan( x );
			case 'asec': return Math.acos( 1 / nonzero( x ) );
			case 'acsc': return Math.asin( 1 / nonzero( x ) );
			case 'sinh': return Math.sinh( x );
			case 'cosh': return Math.cosh( x );
			case 'tanh': return Math.tanh( x );
			case 'asinh': return Math.asinh( x );
			case 'acosh': return Math.acosh( x );
			case 'atanh': return Math.atanh( x );
			default: return fail( 'Unknown function.' );
		}
	}

	function money( name, args ) {
		const a = toNumber( args[ 0 ] );
		const b = toNumber( args[ 1 ] );
		switch ( name ) {
			case 'percent': return ( a * b ) / 100;
			case 'percent_of': return ( a / nonzero( b ) ) * 100;
			case 'percent_change': return ( ( b - a ) / nonzero( Math.abs( a ) ) ) * 100;
			case 'margin': return ( ( a - b ) / nonzero( a ) ) * 100;
			case 'markup': return ( ( a - b ) / nonzero( b ) ) * 100;
			case 'add_tax': return a * ( 1 + b / 100 );
			case 'remove_tax': return a / nonzero( 1 + b / 100 );
			case 'discount': return a * ( 1 - b / 100 );
		}
		const c = toNumber( args[ 2 ] );
		const d = args.length > 3 ? toNumber( args[ 3 ] ) : 0;
		const type = args.length > 4 && toBool( args[ 4 ] ) ? 1 : 0;
		const grow = ( 1 + a ) ** b;
		const due = 1 + a * type;
		switch ( name ) {
			case 'pmt': return 0 === a ? -( c + d ) / nonzero( b ) : ( -a * ( c * grow + d ) ) / nonzero( due * ( grow - 1 ) );
			case 'fv': return 0 === a ? -( d + c * b ) : -( d * grow + ( c * due * ( grow - 1 ) ) / a );
			case 'pv': return 0 === a ? -( d + c * b ) : -( d + ( c * due * ( grow - 1 ) ) / a ) / nonzero( grow );
			default: return fail( 'Unknown function.' );
		}
	}

	const chars = ( s ) => Array.from( s );
	const slice = ( s, start, length ) => chars( s ).slice( start, undefined === length ? undefined : start + length ).join( '' );
	const group = ( digits, separator ) => digits.replace( /\B(?=(?:\d{3})+$)/g, () => separator );

	function numberFormat( number, decimals, point, thousands ) {
		const rounded = round( number, decimals );
		const [ whole, fraction ] = Math.abs( rounded ).toFixed( decimals ).split( '.' );
		return ( rounded < 0 ? '-' : '' ) + group( whole, thousands ) + ( undefined === fraction ? '' : point + fraction );
	}

	function pattern( number, format ) {
		const m = format.match( /[#0][#0,]*(\.[#0]+)?|\.[#0]+/ );
		if ( ! m ) {
			return format;
		}
		const core = m[ 0 ];
		const prefix = format.slice( 0, m.index );
		const suffix = format.slice( m.index + core.length );
		if ( format.includes( '%' ) ) {
			number *= 100;
		}
		const point = core.indexOf( '.' );
		const integer = point < 0 ? core : core.slice( 0, point );
		const fraction = point < 0 ? '' : core.slice( point + 1 );
		const places = Math.min( 15, fraction.length );
		const required = Math.min( places, fraction.split( '0' ).length - 1 );
		const rounded = round( number, places );
		let [ whole, decimal = '' ] = Math.abs( rounded ).toFixed( places ).split( '.' );
		while ( decimal.length > required && decimal.endsWith( '0' ) ) {
			decimal = decimal.slice( 0, -1 );
		}
		const zeros = Math.min( 100, integer.split( '0' ).length - 1 );
		if ( 0 === zeros && '0' === whole ) {
			whole = '';
		}
		whole = whole.padStart( zeros, '0' );
		if ( integer.includes( ',' ) ) {
			whole = group( whole, ',' );
		}
		return ( rounded < 0 ? '-' : '' ) + prefix + whole + ( decimal ? '.' + decimal : '' ) + suffix;
	}

	function split( number ) {
		const rounded = round( number, 2 );
		const abs = Math.abs( rounded );
		if ( ! ( abs < 1e15 ) ) {
			fail( 'Number is too large to write in words.' );
		}
		const whole = Math.floor( abs );
		return [ rounded < 0, whole, Math.trunc( round( ( abs - whole ) * 100 ) ) ];
	}

	function words( number ) {
		if ( number < 1 ) {
			return 'zero';
		}
		const ones = [ '', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen' ];
		const tens = [ '', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety' ];
		const out = [];
		for ( const [ label, size ] of [ [ 'trillion', 1e12 ], [ 'billion', 1e9 ], [ 'million', 1e6 ], [ 'thousand', 1e3 ], [ '', 1 ] ] ) {
			let count = Math.floor( number / size );
			number %= size;
			if ( ! count ) {
				continue;
			}
			const part = [];
			if ( count >= 100 ) {
				part.push( ones[ Math.floor( count / 100 ) ] + ' hundred' );
				count %= 100;
			}
			if ( count >= 20 ) {
				part.push( tens[ Math.floor( count / 10 ) ] + ( count % 10 ? '-' + ones[ count % 10 ] : '' ) );
			} else if ( count ) {
				part.push( ones[ count ] );
			}
			if ( label ) {
				part.push( label );
			}
			out.push( part.join( ' ' ) );
		}
		return out.join( ' ' );
	}

	function textFunction( name, args ) {
		let text = toText( args[ 0 ] );
		const b = args.length > 1 ? toText( args[ 1 ] ) : '';
		let n = args.length > 1 ? Math.trunc( toNumber( args[ 1 ] ) ) : 0;
		switch ( name ) {
			case 'upper': return text.toUpperCase();
			case 'lower': return text.toLowerCase();
			case 'proper': return text.toLowerCase().replace( /(?<![\p{L}\p{N}'])\p{L}/gu, ( c ) => c.toUpperCase() );
			case 'trim': return text.replace( /^[ \t\n\r\0\f\v]+|[ \t\n\r\0\f\v]+$/g, '' );
			case 'left': return slice( text, 0, args.length > 1 ? Math.max( 0, n ) : 1 );
			case 'right':
				n = args.length > 1 ? Math.max( 0, n ) : 1;
				return slice( text, Math.max( 0, chars( text ).length - n ) );
			case 'mid': return slice( text, Math.max( 0, n - 1 ), args.length > 2 ? Math.max( 0, Math.trunc( toNumber( args[ 2 ] ) ) ) : undefined );
			case 'len': return chars( text ).length;
			case 'replace': {
				const start = Math.max( 0, n - 1 );
				const skip = Math.max( 0, Math.trunc( toNumber( args[ 2 ] ) ) );
				return limit( slice( text, 0, start ) + toText( args[ 3 ] ) + slice( text, start + skip ) );
			}
			case 'substitute': {
				const replacement = toText( args[ 2 ] );
				const instance = args.length > 3 ? Math.trunc( toNumber( args[ 3 ] ) ) : 0;
				if ( '' === b ) {
					return text;
				}
				const parts = text.split( b );
				if ( text.length + ( parts.length - 1 ) * replacement.length > MAX_TEXT ) {
					fail( 'Text is too long.' );
				}
				if ( instance < 1 ) {
					return parts.join( replacement );
				}
				return parts.reduce( ( out, part, i ) => ( i ? out + ( i === instance ? replacement : b ) + part : part ), '' );
			}
			case 'contains': return text.toLowerCase().includes( b.toLowerCase() );
			case 'startswith': return text.toLowerCase().startsWith( b.toLowerCase() );
			case 'endswith': return text.toLowerCase().endsWith( b.toLowerCase() );
			case 'find': {
				const start = args.length > 2 ? Math.max( 1, Math.trunc( toNumber( args[ 2 ] ) ) ) : 1;
				if ( '' === text || start > chars( b ).length ) {
					return 0;
				}
				const at = b.indexOf( text, slice( b, 0, start - 1 ).length );
				return at < 0 ? 0 : chars( b.slice( 0, at ) ).length + 1;
			}
			case 'repeat':
				if ( n > 0 && text.length * n > MAX_TEXT ) {
					fail( 'Text is too long.' );
				}
				return text.repeat( Math.max( 0, n ) );
			case 'pad_left':
			case 'pad_right': {
				const filler = args.length > 2 ? toText( args[ 2 ] ) : ' ';
				const need = n - chars( text ).length;
				if ( n > 10000 ) {
					fail( 'Text is too long.' );
				}
				if ( need <= 0 || '' === filler ) {
					return text;
				}
				const fill = slice( filler.repeat( Math.ceil( need / chars( filler ).length ) ), 0, need );
				return limit( 'pad_left' === name ? fill + text : text + fill );
			}
			case 'text': return pattern( toNumber( args[ 0 ] ), b );
			case 'number_format':
				return numberFormat( toNumber( args[ 0 ] ), args.length > 1 ? Math.max( 0, Math.min( 15, n ) ) : 2, args.length > 2 ? toText( args[ 2 ] ) : '.', args.length > 3 ? toText( args[ 3 ] ) : ',' );
			case 'value': {
				let clean = text.replace( /[^0-9.\-%]/g, '' );
				const percent = clean.includes( '%' );
				clean = clean.replace( /%/g, '' );
				const number = isNumeric( clean ) ? Number( clean ) : 0;
				return percent ? number / 100 : number;
			}
			case 'words': {
				const [ negative, whole, cents ] = split( toNumber( args[ 0 ] ) );
				const out = words( whole ) + ( cents ? ' and ' + pad( cents ) + '/100' : '' );
				return negative ? 'minus ' + out : out;
			}
			case 'spell_currency': {
				const [ negative, whole, cents ] = split( toNumber( args[ 0 ] ) );
				const minor = toText( args[ 2 ] );
				const majors = args.length > 3 ? toText( args[ 3 ] ) : b + 's';
				const minors = args.length > 4 ? toText( args[ 4 ] ) : minor + 's';
				let out = words( whole ) + ' ' + ( 1 === whole ? b : majors );
				if ( cents ) {
					out += ' and ' + words( cents ) + ' ' + ( 1 === cents ? minor : minors );
				}
				return negative ? 'minus ' + out : out;
			}
			default: return fail( 'Unknown function.' );
		}
	}

	const SECONDS = { week: 604800, day: 86400, hour: 3600, minute: 60, second: 1 };
	const UNITS = { d: 'day', day: 'day', w: 'week', week: 'week', m: 'month', month: 'month', y: 'year', year: 'year', h: 'hour', hour: 'hour', minute: 'minute', second: 'second' };
	const unitName = ( unit ) => {
		const key = unit.trim().toLowerCase().replace( /s+$/, '' );
		return has( UNITS, key ) ? UNITS[ key ] : fail( 'Unknown date unit.' );
	};
	const dayNumber = ( date ) => Math.floor( date.ts / 86400 );
	const num = ( date, char ) => Number( date.part( char ) );

	function addDate( date, amount, unit ) {
		unit = unitName( unit );
		if ( Math.abs( amount ) > 1000000000 ) {
			fail( 'Date out of range.' );
		}
		amount = Math.trunc( amount );
		if ( SECONDS[ unit ] ) {
			return new DateValue( date.ts + amount * SECONDS[ unit ], 'date' === date.kind && SECONDS[ unit ] < 86400 ? 'datetime' : date.kind );
		}
		const year = num( date, 'Y' );
		const month = num( date, 'n' ) + ( 'year' === unit ? amount * 12 : amount );
		const last = num( DateValue.fromParts( year, month + 1, 0 ), 'j' );
		return DateValue.fromParts( year, month, Math.min( last, num( date, 'j' ) ), num( date, 'G' ), num( date, 'i' ), num( date, 's' ), date.kind );
	}

	function diffDate( from, to, unit ) {
		unit = unitName( unit );
		if ( SECONDS[ unit ] ) {
			return Math.trunc( ( to.ts - from.ts ) / SECONDS[ unit ] ) || 0;
		}
		let direction = 1;
		if ( to.ts < from.ts ) {
			[ from, to ] = [ to, from ];
			direction = -1;
		}
		let months = ( num( to, 'Y' ) - num( from, 'Y' ) ) * 12 + num( to, 'n' ) - num( from, 'n' );
		if ( to.format( 'dHis' ) < from.format( 'dHis' ) ) {
			months--;
		}
		return direction * ( 'year' === unit ? Math.trunc( months / 12 ) : months ) || 0;
	}

	function holidaySet( args ) {
		return new Set( flatten( args ).filter( ( v ) => ! isBlank( v ) ).map( ( v ) => dayNumber( DateValue.parse( v ) ) ) );
	}

	const isWorking = ( day, holidays ) => num( new DateValue( day * 86400 ), 'N' ) < 6 && ! holidays.has( day );

	function dateFunction( name, args, now ) {
		switch ( name ) {
			case 'today': return DateValue.parse( now.slice( 0, 10 ) );
			case 'now': return DateValue.parse( now );
			case 'date': return DateValue.fromParts( ...args.map( ( v ) => Math.trunc( toNumber( v ) ) ) );
			case 'networkdays': {
				const start = dayNumber( DateValue.parse( args[ 0 ] ) );
				const end = dayNumber( DateValue.parse( args[ 1 ] ) );
				const holidays = holidaySet( args.slice( 2 ) );
				if ( Math.abs( end - start ) > 100000 ) {
					fail( 'Date out of range.' );
				}
				let count = 0;
				for ( let day = Math.min( start, end ); day <= Math.max( start, end ); day++ ) {
					count += isWorking( day, holidays ) ? 1 : 0;
				}
				return end < start ? -count || 0 : count;
			}
			case 'workday': {
				let day = dayNumber( DateValue.parse( args[ 0 ] ) );
				let left = Math.trunc( toNumber( args[ 1 ] ) );
				const holidays = holidaySet( args.slice( 2 ) );
				if ( Math.abs( left ) > 100000 ) {
					fail( 'Date out of range.' );
				}
				const step = left < 0 ? -1 : 1;
				left = Math.abs( left );
				for ( let guard = 0; left > 0 && guard < 200000; guard++ ) {
					day += step;
					left -= isWorking( day, holidays ) ? 1 : 0;
				}
				if ( left > 0 ) {
					fail( 'Date out of range.' );
				}
				return new DateValue( day * 86400 );
			}
		}
		const date = DateValue.parse( args[ 0 ] );
		const n = args.length > 1 && 'date_format' !== name ? Math.trunc( toNumber( args[ 1 ] ) ) : 0;
		switch ( name ) {
			case 'year': return num( date, 'Y' );
			case 'month': return num( date, 'n' );
			case 'day': return num( date, 'j' );
			case 'hour': return num( date, 'G' );
			case 'minute': return num( date, 'i' );
			case 'second': return num( date, 's' );
			case 'weekday': return num( date, 'N' );
			case 'weeknum': return num( date, 'W' );
			case 'quarter': return Math.floor( ( num( date, 'n' ) + 2 ) / 3 );
			case 'dayofyear': return num( date, 'z' ) + 1;
			case 'is_weekend': return num( date, 'N' ) > 5;
			case 'date_format': return date.format( toText( args[ 1 ] ) );
			case 'date_add': return addDate( date, toNumber( args[ 1 ] ), args.length > 2 ? toText( args[ 2 ] ) : 'days' );
			case 'date_diff': return diffDate( date, DateValue.parse( args[ 1 ] ), args.length > 2 ? toText( args[ 2 ] ) : 'days' );
			case 'days': return dayNumber( date ) - dayNumber( DateValue.parse( args[ 1 ] ) );
			case 'age': return diffDate( date, DateValue.parse( args.length > 1 && ! isBlank( args[ 1 ] ) ? args[ 1 ] : now.slice( 0, 10 ) ), 'years' );
			case 'eomonth': return DateValue.fromParts( num( date, 'Y' ), num( date, 'n' ) + n + 1, 0 );
			case 'start_of_month': return DateValue.fromParts( num( date, 'Y' ), num( date, 'n' ) + n, 1 );
			default: return fail( 'Unknown function.' );
		}
	}

	const numbers = ( items ) => items.map( toNumber );
	const total = ( list ) => list.reduce( ( a, b ) => a + b, 0 );
	const average = ( list ) => ( list.length ? total( list ) / list.length : 0 );
	const smallest = ( list ) => list.reduce( ( a, b ) => Math.min( a, b ) );
	const largest = ( list ) => list.reduce( ( a, b ) => Math.max( a, b ) );

	function variance( list, sample ) {
		if ( list.length <= sample ) {
			return 0;
		}
		const mean = average( list );
		return list.reduce( ( sum, n ) => sum + ( n - mean ) * ( n - mean ), 0 ) / ( list.length - sample );
	}

	function matching( args ) {
		const conditions = flatten( args[ 1 ] );
		return flatten( args[ 0 ] ).filter( ( v, i ) => toBool( conditions[ i ] ?? null ) );
	}

	function products( args ) {
		return args.map( ( a ) => numbers( flatten( a ) ) ).reduce( ( out, list ) => out.map( ( v, i ) => v * ( list[ i ] ?? 0 ) ) );
	}

	function at( items, position ) {
		const index = Math.trunc( toNumber( position ) ) - 1;
		return index >= 0 && index < items.length ? items[ index ] : fail( 'Position out of range.' );
	}

	function listFunction( name, args ) {
		switch ( name ) {
			case 'in': {
				const [ needle, ...rest ] = args;
				return flatten( rest ).some( ( item ) => 0 === compare( needle, item ) );
			}
			case 'gcd':
			case 'lcm': {
				let result = null;
				for ( let number of numbers( flatten( args ) ) ) {
					number = Math.abs( Math.trunc( number ) );
					if ( null === result ) {
						result = number;
						continue;
					}
					let a = result;
					let b = number;
					while ( b > 0 ) {
						[ a, b ] = [ b, a % b ];
					}
					result = 'gcd' === name ? a : 0 === a ? 0 : ( result / a ) * number;
					if ( result > 9007199254740992 ) {
						fail( 'Result is not a number.' );
					}
				}
				return result || 0;
			}
			case 'npv': {
				const rate = toNumber( args[ 0 ] );
				if ( -1 === rate ) {
					fail( 'Division by zero.' );
				}
				return numbers( flatten( args.slice( 1 ) ) ).reduce( ( sum, flow, i ) => sum + flow / ( 1 + rate ) ** ( i + 1 ), 0 );
			}
			case 'countif': return flatten( args ).filter( toBool ).length;
			case 'sumif': return total( numbers( matching( args ) ) );
			case 'averageif': return average( numbers( matching( args ) ) );
			case 'minif':
			case 'maxif': {
				const list = numbers( matching( args ) );
				return list.length ? ( 'minif' === name ? smallest( list ) : largest( list ) ) : 0;
			}
			case 'large':
			case 'small': {
				const list = numbers( flatten( args[ 0 ] ) ).sort( ( a, b ) => ( 'large' === name ? b - a : a - b ) );
				return at( list, args[ 1 ] );
			}
			case 'nth': return at( flatten( args[ 0 ] ), args[ 1 ] );
			case 'join': return limit( flatten( args[ 0 ] ).map( toText ).join( args.length > 1 ? toText( args[ 1 ] ) : ', ' ) );
			case 'sumproduct': return total( products( args ) );
			case 'weighted_average': {
				const weights = total( numbers( flatten( args[ 1 ] ) ) );
				return 0 === weights ? 0 : total( products( args ) ) / weights;
			}
		}
		const items = flatten( args );
		switch ( name ) {
			case 'and': return items.length > 0 && items.every( toBool );
			case 'or': return items.some( toBool );
			case 'xor': return 1 === items.filter( toBool ).length % 2;
			case 'concat': return items.reduce( ( out, item ) => limit( out + toText( item ) ), '' );
			case 'sum': return total( numbers( items ) );
			case 'product': return items.length ? numbers( items ).reduce( ( a, b ) => a * b, 1 ) : 0;
			case 'average':
			case 'avg': return average( numbers( items ) );
			case 'median': {
				const list = numbers( items ).sort( ( a, b ) => a - b );
				return list.length ? ( list[ Math.floor( ( list.length - 1 ) / 2 ) ] + list[ Math.floor( list.length / 2 ) ] ) / 2 : 0;
			}
			case 'mode': {
				const counts = new Map();
				for ( const n of numbers( items ) ) {
					const key = formatNumber( n );
					const entry = counts.get( key ) || { n, count: 0 };
					entry.count++;
					counts.set( key, entry );
				}
				let best = { n: 0, count: 0 };
				for ( const entry of counts.values() ) {
					best = entry.count > best.count ? entry : best;
				}
				return best.n;
			}
			case 'min': return items.length ? smallest( numbers( items ) ) : 0;
			case 'max': return items.length ? largest( numbers( items ) ) : 0;
			case 'count': return items.length;
			case 'counta': return items.filter( ( v ) => ! isBlank( v ) ).length;
			case 'countblank': return items.filter( isBlank ).length;
			case 'stdev': return Math.sqrt( variance( numbers( items ), 1 ) );
			case 'stdevp': return Math.sqrt( variance( numbers( items ), 0 ) );
			case 'var': return variance( numbers( items ), 1 );
			case 'varp': return variance( numbers( items ), 0 );
			case 'first': return items.length ? items[ 0 ] : '';
			case 'last': return items.length ? items[ items.length - 1 ] : '';
			case 'unique': {
				const seen = new Map();
				for ( const item of items ) {
					seen.set( toText( item ), item );
				}
				return Array.from( seen.values() );
			}
			default: return fail( 'Unknown function.' );
		}
	}

	const MATH = new Set( ( 'abs sign sqrt cbrt exp ln log log10 log2 pow mod int trunc round roundup rounddown ceil floor mround clamp fact hypot degrees radians pi e ' +
		'sin cos tan cot sec csc asin acos atan atan2 acot asec acsc sinh cosh tanh asinh acosh atanh' ).split( ' ' ) );
	const MONEY = new Set( 'percent percent_of percent_change margin markup add_tax remove_tax discount pmt fv pv'.split( ' ' ) );
	const DATES = new Set( 'today now date year month day hour minute second weekday weeknum quarter dayofyear date_add date_diff days age eomonth start_of_month date_format is_weekend'.split( ' ' ) );

	function scalar( name, args, now ) {
		if ( MATH.has( name ) ) {
			return math( name, args );
		}
		if ( MONEY.has( name ) ) {
			return money( name, args );
		}
		if ( DATES.has( name ) ) {
			return dateFunction( name, args, now );
		}
		switch ( name ) {
			case 'not': return ! toBool( args[ 0 ] );
			case 'isblank': return isBlank( args[ 0 ] );
			case 'isnumber': return isNumeric( args[ 0 ] );
			case 'between': return compare( args[ 0 ], args[ 1 ] ) >= 0 && compare( args[ 0 ], args[ 2 ] ) <= 0;
			default: return textFunction( name, args );
		}
	}

	function binary( op, a, b ) {
		switch ( op ) {
			case '==': return 0 === compare( a, b ) ? 1 : 0;
			case '!=': return 0 !== compare( a, b ) ? 1 : 0;
			case '>': return compare( a, b ) > 0 ? 1 : 0;
			case '<': return compare( a, b ) < 0 ? 1 : 0;
			case '>=': return compare( a, b ) >= 0 ? 1 : 0;
			case '<=': return compare( a, b ) <= 0 ? 1 : 0;
			case 'and': return toBool( a ) && toBool( b ) ? 1 : 0;
			case 'or': return toBool( a ) || toBool( b ) ? 1 : 0;
			case '&': return limit( toText( a ) + toText( b ) );
		}
		if ( ( '+' === op || '-' === op ) && ( a instanceof DateValue || b instanceof DateValue ) ) {
			if ( a instanceof DateValue && b instanceof DateValue ) {
				if ( '-' === op ) {
					return ( a.ts - b.ts ) / 86400;
				}
			} else if ( a instanceof DateValue ) {
				const shift = round( toNumber( b ) * 86400 );
				return new DateValue( '+' === op ? a.ts + shift : a.ts - shift, a.kind );
			} else if ( '+' === op ) {
				return new DateValue( b.ts + round( toNumber( a ) * 86400 ), b.kind );
			}
		}
		const x = toNumber( a );
		const y = toNumber( b );
		switch ( op ) {
			case '+': return x + y;
			case '-': return x - y;
			case '*': return x * y;
			case '/': return x / nonzero( y );
			case '%': return Math.trunc( x ) % nonzero( Math.trunc( y ) );
			case '^': return x ** y;
			default: return fail( 'Unknown operator.' );
		}
	}

	const CONSTANTS = { pi: Math.PI, e: Math.E, true: true, false: false };

	class Evaluator {
		/**
		 * @param {Object}  options        Options.
		 * @param {string}  options.now    Site time, Y-m-d H:i:s.
		 * @param {boolean} options.strict Treat unknown names as needing the server.
		 */
		constructor( options = {} ) {
			this.now = options.now || new Date().toISOString().slice( 0, 19 ).replace( 'T', ' ' );
			this.strict = !! options.strict;
			this.stack = [];
			this.cyclic = new Set();
			this.steps = 0;
		}

		unknown( name ) {
			const message = `Unknown name '${ name }'.`;
			if ( this.strict ) {
				throw new Unsupported( message );
			}
			return fail( message );
		}

		calculate( data ) {
			const cells = [];
			this.steps = 0;
			this.attach( [ { r: data, i: null, s: [] } ], cells );
			cells.forEach( ( cell ) => {
				try {
					this.cell( cell );
				} catch ( error ) {
					this.stack = [];
					cell.server = true;
				}
			} );
			return cells;
		}

		evaluate( node, data = {} ) {
			const chain = [ { r: data, i: null, s: [] } ];
			this.attach( chain, [] );
			this.steps = 0;
			return this.run( node, { chain, rows: [], alias: {} } );
		}

		attach( chain, cells ) {
			const record = chain[ chain.length - 1 ].r;
			for ( const value of Object.values( record ) ) {
				if ( value instanceof Cell ) {
					if ( ! cells.includes( value ) ) {
						value.chain = chain;
						value.done = false;
						cells.push( value );
					} else if ( chain.length < value.chain.length ) {
						value.chain = chain;
					}
					continue;
				}
				const rows = isList( value );
				( rows ? value : [ value ] ).forEach( ( row, i ) => {
					if ( isRecord( row ) ) {
						this.attach( chain.concat( { r: row, i: rows ? i : null, s: rows ? value : [] } ), cells );
					}
				} );
			}
		}

		cell( cell ) {
			if ( cell.done ) {
				if ( cell.server ) {
					throw new Unsupported( 'Needs the server.' );
				}
				return cell.value;
			}
			const position = this.stack.indexOf( cell );
			if ( position >= 0 ) {
				this.stack.slice( position ).forEach( ( member ) => this.cyclic.add( member ) );
				return 0;
			}
			this.stack.push( cell );
			cell.error = '';
			cell.kept = false;
			let result;
			try {
				if ( this.stack.length > 200 ) {
					fail( 'Too many dependent formulas.' );
				}
				if ( ! cell.ast ) {
					fail( 'Invalid formula.' );
				}
				const frame = { chain: cell.chain, rows: [], alias: {} };
				if ( this.blankInputs( cell.ast, frame ) ) {
					cell.kept = true;
					result = cell.current;
				} else {
					result = coerce( this.run( cell.ast, frame ), cell.type, cell.decimals );
				}
			} catch ( error ) {
				if ( error instanceof Unsupported ) {
					cell.done = true;
					cell.server = true;
					this.stack.pop();
					throw error;
				}
				cell.error = error.message;
				result = coerce( DATE_TYPES.includes( cell.type ) ? '' : 0, cell.type, cell.decimals );
			}
			this.stack.pop();
			if ( this.cyclic.delete( cell ) ) {
				cell.error = 'Circular reference.';
				result = coerce( 0, cell.type, cell.decimals );
			}
			cell.value = result;
			cell.done = true;
			return result;
		}

		blankInputs( node, frame ) {
			const inputs = [];
			if ( ! this.inputs( node, inputs ) ) {
				return false;
			}
			let blank = 0;
			const count = ( input ) => {
				const items = [ input ];
				while ( items.length ) {
					const item = items.pop();
					if ( isList( item ) ) {
						items.push( ...item );
					} else if ( null === item || undefined === item || '' === item ) {
						blank++;
					} else if ( 'boolean' !== typeof item && Math.PI !== item && Math.E !== item ) {
						return false;
					}
				}
				return true;
			};
			try {
				// Plain values first: one that is filled in settles it without calculating anything.
				const later = [];
				for ( const input of inputs ) {
					const item = 'r' === input[ 0 ] ? this.lookup( input[ 1 ], frame ) : null;
					if ( 'r' !== input[ 0 ] || item instanceof Cell || isList( item ) ) {
						later.push( input );
					} else if ( ! count( item ) ) {
						return false;
					}
				}
				if ( ! later.every( ( input ) => count( this.run( input, frame ) ) ) ) {
					return false;
				}
			} catch ( error ) {
				// It may sit in a branch never taken; calculating will tell.
				return false;
			}
			return blank > 0;
		}

		inputs( node, paths ) {
			const [ type, a, b, c ] = node;
			const empty = ( other ) => 's' === other[ 0 ] && '' === other[ 1 ];
			switch ( type ) {
				case 'r':
				case 'a':
				case 'm':
					paths.push( node );
					return true;
				case 'u':
					return this.inputs( b, paths );
				case 'b':
					if ( ( '==' === a || '!=' === a ) && ( empty( b ) || empty( c ) ) ) {
						return false;
					}
					return this.inputs( b, paths ) && this.inputs( c, paths );
				case 'c': {
					const name = has( ALIASES, a ) ? ALIASES[ a ] : a;
					if ( 'switch' === name && b.some( ( arg, i ) => i % 2 && i < b.length - 1 && empty( arg ) ) ) {
						return false;
					}
					if ( LIST.has( name ) || [ 'isblank', 'isnumber', 'coalesce', 'iferror', 'running_total' ].includes( name ) ) {
						return false;
					}
					return b.every( ( arg ) => this.inputs( arg, paths ) );
				}
				default:
					return true;
			}
		}

		run( node, frame ) {
			if ( ++this.steps > 2000000 ) {
				fail( 'Formula takes too long to calculate.' );
			}
			const [ type, a, b, c ] = node;
			switch ( type ) {
				case 'n':
				case 's':
					return a;
				case 'r':
					return this.value( this.lookup( a, frame ) );
				case 'u':
					return this.broadcast( ( x ) => ( 'not' === a ? ! toBool( x ) : -1 * toNumber( x ) ), [ this.run( b, frame ) ] );
				case 'b':
					return this.broadcast( ( x, y ) => binary( a, x, y ), [ this.run( b, frame ), this.run( c, frame ) ] );
				case 'c':
					return this.call( a, b, frame );
				default:
					throw new Unsupported( 'Needs the server.' );
			}
		}

		broadcast( operation, args ) {
			if ( ! args.some( isList ) ) {
				const result = operation( ...args );
				if ( 'number' === typeof result && ! Number.isFinite( result ) ) {
					fail( 'Result is not a number.' );
				}
				return result;
			}
			const length = Math.max( ...args.filter( isList ).map( ( list ) => list.length ) );
			return Array.from( { length }, ( unused, i ) => this.broadcast( operation, args.map( ( arg ) => ( isList( arg ) ? arg[ i ] ?? null : arg ) ) ) );
		}

		call( name, nodes, frame ) {
			name = has( ALIASES, name ) ? ALIASES[ name ] : name;
			if ( RAW.has( name ) ) {
				return this.lazy( name, nodes, frame );
			}
			const args = nodes.map( ( node ) => ( LIST.has( name ) ? this.map( node, frame, name ) : this.run( node, frame ) ) );
			if ( LIST.has( name ) ) {
				return listFunction( name, args );
			}
			if ( 'networkdays' === name || 'workday' === name ) {
				return dateFunction( name, args, this.now );
			}
			if ( MATH.has( name ) || MONEY.has( name ) || DATES.has( name ) || TEXT.has( name ) ) {
				return this.broadcast( ( ...values ) => scalar( name, values, this.now ), args );
			}
			if ( has( custom, name ) ) {
				const result = custom[ name ]( ...args.map( ( v ) => ( v instanceof DateValue ? String( v ) : v ) ) );
				return undefined === result ? null : result;
			}
			throw new Unsupported( 'Needs the server.' );
		}

		lazy( name, nodes, frame ) {
			switch ( name ) {
				case 'if':
					if ( toBool( this.run( nodes[ 0 ], frame ) ) ) {
						return this.run( nodes[ 1 ], frame );
					}
					return nodes[ 2 ] ? this.run( nodes[ 2 ], frame ) : '';
				case 'ifs':
					for ( let i = 0; i + 1 < nodes.length; i += 2 ) {
						if ( toBool( this.run( nodes[ i ], frame ) ) ) {
							return this.run( nodes[ i + 1 ], frame );
						}
					}
					return nodes.length % 2 ? this.run( nodes[ nodes.length - 1 ], frame ) : '';
				case 'switch': {
					const value = this.run( nodes[ 0 ], frame );
					for ( let i = 1; i + 1 < nodes.length; i += 2 ) {
						if ( 0 === compare( value, this.run( nodes[ i ], frame ) ) ) {
							return this.run( nodes[ i + 1 ], frame );
						}
					}
					return 0 === nodes.length % 2 ? this.run( nodes[ nodes.length - 1 ], frame ) : '';
				}
				case 'iferror':
					try {
						return this.run( nodes[ 0 ], frame );
					} catch ( error ) {
						if ( ! ( error instanceof FormulaError ) ) {
							throw error;
						}
						return this.run( nodes[ 1 ], frame );
					}
				case 'coalesce':
					for ( const node of nodes ) {
						const value = this.run( node, frame );
						if ( ! isBlank( value ) ) {
							return value;
						}
					}
					return '';
				case 'choose': {
					const index = Math.trunc( toNumber( this.run( nodes[ 0 ], frame ) ) );
					if ( index < 1 || index >= nodes.length ) {
						fail( 'Choose index out of range.' );
					}
					return this.run( nodes[ index ], frame );
				}
				case 'row_number':
					return this.rowScope( frame ).scope.i + 1;
				case 'running_total': {
					const { scope, key } = this.rowScope( frame );
					let sum = 0;
					for ( let i = 0; i <= scope.i; i++ ) {
						const scopes = frame[ key ].slice( 0, -1 ).concat( { r: scope.s[ i ], i, s: scope.s } );
						sum += toNumber( this.run( nodes[ 0 ], { ...frame, [ key ]: scopes } ) );
					}
					return sum;
				}
				default:
					throw new Unsupported( 'Needs the server.' );
			}
		}

		rowScope( frame ) {
			for ( const key of [ 'rows', 'chain' ] ) {
				const scope = frame[ key ][ frame[ key ].length - 1 ];
				if ( scope && null !== scope.i ) {
					return { scope, key };
				}
			}
			return fail( 'This only works inside a repeater row.' );
		}

		value( item ) {
			if ( item instanceof Cell ) {
				return this.cell( item );
			}
			return isList( item ) ? item.map( ( v ) => this.value( v ) ) : item;
		}

		member( item, name ) {
			if ( isBlank( item ) ) {
				return isList( item ) ? [] : null;
			}
			if ( isList( item ) ) {
				const out = [];
				for ( const row of item ) {
					const value = this.member( row, name );
					if ( isList( value ) ) {
						for ( const leaf of value ) {
							out.push( leaf );
						}
					} else {
						out.push( value );
					}
				}
				return out;
			}
			if ( isRecord( item ) && has( item, name ) ) {
				return item[ name ];
			}
			return this.unknown( name );
		}

		walk( item, path ) {
			return path.reduce( ( current, segment ) => this.member( current, segment ), item );
		}

		lookup( path, frame ) {
			for ( let length = path.length - 1; length > 0; length-- ) {
				const key = path.slice( 0, length ).join( '.' );
				if ( has( frame.alias, key ) ) {
					return this.walk( frame.alias[ key ], path.slice( length ) );
				}
			}
			for ( let i = frame.rows.length - 1; i >= 0; i-- ) {
				if ( has( frame.rows[ i ].r, path[ 0 ] ) ) {
					return this.walk( frame.rows[ i ].r[ path[ 0 ] ], path.slice( 1 ) );
				}
			}
			return this.inScope( path, frame.chain );
		}

		inScope( path, chain ) {
			const record = chain.length ? chain[ chain.length - 1 ].r : {};
			const [ name, ...rest ] = path;
			if ( has( record, name ) ) {
				return this.walk( record[ name ], rest );
			}
			if ( 'parent' === name && rest.length && chain.length > 1 ) {
				return this.inScope( rest, chain.slice( 0, -1 ) );
			}
			if ( name.startsWith( 'parent_' ) && chain.length > 1 ) {
				return this.inScope( [ name.slice( 7 ), ...rest ], chain.slice( 0, -1 ) );
			}
			for ( let cut = name.indexOf( '_' ); cut >= 0; cut = name.indexOf( '_', cut + 1 ) ) {
				const parent = name.slice( 0, cut );
				const field = name.slice( cut + 1 );
				if ( has( record, parent ) && isRecord( record[ parent ] ) && has( record[ parent ], field ) ) {
					return this.walk( record[ parent ][ field ], rest );
				}
			}
			if ( ( 'post' === name || 'option' === name ) && rest.length ) {
				throw new Unsupported( 'Needs the server.' );
			}
			if ( ! rest.length && has( CONSTANTS, name ) ) {
				return CONSTANTS[ name ];
			}
			return this.unknown( path.join( '.' ) );
		}

		map( node, frame, name = '' ) {
			const paths = [];
			this.references( node, paths );
			const containers = new Map();
			for ( const path of paths ) {
				for ( let length = path.length - 1; length > 0; length-- ) {
					const prefix = path.slice( 0, length );
					const scopes = this.rows( prefix, frame );
					if ( null !== scopes ) {
						containers.set( prefix.join( '.' ), scopes );
						break;
					}
				}
			}
			if ( ! containers.size ) {
				return this.run( node, frame );
			}
			const count = Math.max( ...Array.from( containers.values(), ( s ) => s.length ) );
			const legacy = [ 'sum', 'average', 'count', 'min', 'max' ].includes( name );
			const out = [];
			let failed = false;
			for ( let i = 0; i < count; i++ ) {
				const next = { chain: frame.chain, rows: frame.rows.slice(), alias: { ...frame.alias } };
				for ( const [ key, scopes ] of containers ) {
					if ( scopes[ i ] ) {
						next.rows.push( ...scopes[ i ] );
						next.alias[ key ] = scopes[ i ][ scopes[ i ].length - 1 ].r;
					}
				}
				try {
					out.push( this.run( node, next ) );
				} catch ( error ) {
					if ( ! legacy || ! ( error instanceof FormulaError ) || error instanceof Unsupported ) {
						throw error;
					}
					failed = true;
					if ( 'max' !== name ) {
						out.push( 0 );
					}
				}
			}
			return failed && 'min' === name ? [ 0 ] : out;
		}

		references( node, paths ) {
			const [ type, a, b, c ] = node;
			if ( 'r' === type ) {
				paths.push( a );
			} else if ( 'u' === type ) {
				this.references( b, paths );
			} else if ( 'b' === type ) {
				this.references( b, paths );
				this.references( c, paths );
			} else if ( 'a' === type || 'm' === type ) {
				this.references( a, paths );
			} else if ( 'c' === type && ! LIST.has( has( ALIASES, a ) ? ALIASES[ a ] : a ) ) {
				b.forEach( ( arg ) => this.references( arg, paths ) );
			}
		}

		rows( path, frame ) {
			let item;
			try {
				item = this.lookup( [ path[ 0 ] ], frame );
			} catch ( error ) {
				if ( ! ( error instanceof FormulaError ) ) {
					throw error;
				}
				return null;
			}
			let scopes = [ [] ];
			let items = [ item ];
			for ( let depth = 0; depth < path.length; depth++ ) {
				const nextScopes = [];
				const nextItems = [];
				for ( let k = 0; k < items.length; k++ ) {
					let current = items[ k ];
					if ( depth > 0 ) {
						if ( ! isRecord( current ) || ! has( current, path[ depth ] ) ) {
							return null;
						}
						current = current[ path[ depth ] ];
					}
					const isRows = isList( current );
					if ( ! isRows && ! isRecord( current ) ) {
						return null;
					}
					const list = isRows ? current : [ current ];
					for ( let i = 0; i < list.length; i++ ) {
						if ( ! isRecord( list[ i ] ) ) {
							return null;
						}
						nextScopes.push( scopes[ k ].concat( { r: list[ i ], i: isRows ? i : null, s: isRows ? current : [] } ) );
						nextItems.push( list[ i ] );
					}
				}
				scopes = nextScopes;
				items = nextItems;
			}
			return 1 === path.length && ! isList( item ) ? null : scopes;
		}
	}

	const TEXT = new Set( 'not isblank isnumber between upper lower proper trim left right mid len replace substitute contains startswith endswith find repeat pad_left pad_right text number_format value words spell_currency'.split( ' ' ) );

	const api = {
		Evaluator,
		Cell,
		DateValue,
		FormulaError,
		Unsupported,
		coerce,
		formatNumber,
		custom,
		supported: ( name ) => LIST.has( name ) || RAW.has( name ) || MATH.has( name ) || MONEY.has( name ) || DATES.has( name ) || TEXT.has( name ) || 'networkdays' === name || 'workday' === name,
		register( name, callback ) {
			custom[ String( name ).toLowerCase() ] = callback;
		},
	};

	if ( 'object' === typeof module && module.exports ) {
		module.exports = api;
	} else {
		root.wzcfEngine = api;
		root.wzcfRegisterFunction = api.register;
	}
} )( 'undefined' !== typeof window ? window : globalThis );
