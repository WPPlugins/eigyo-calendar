/**
 * Eigyo Calendar: settings screen. Plain JavaScript, no dependencies.
 *
 * 1. Date picker: a month grid next to "Special closing days" and "Special business
 *    days". Clicking a day writes it into those text boxes, which stay the saved data
 *    (the screen works the same without JavaScript). Each set of rule fields on the
 *    page has its own picker, also on add-on screens. Days that other plugins close or
 *    open come from the PHP filter "eigyo_calendar_picker_days" (data-bdcal-days).
 * 2. Colors: live preview, "reset to default" and a contrast warning.
 */
( function () {
	'use strict';

	var DAY = 86400000;

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function utc( ymd ) {
		var p = ymd.split( '-' );
		return Date.UTC( +p[ 0 ], +p[ 1 ] - 1, p[ 2 ] ? +p[ 2 ] : 1 );
	}

	function ymdOf( ms ) {
		var d = new Date( ms );
		return d.getUTCFullYear() + '-' + pad( d.getUTCMonth() + 1 ) + '-' + pad( d.getUTCDate() );
	}

	function addDays( ymd, n ) {
		return ymdOf( utc( ymd ) + n * DAY );
	}

	function addMonths( ym, n ) {
		var p = ym.split( '-' );
		var t = +p[ 0 ] * 12 + ( +p[ 1 ] - 1 ) + n;
		return Math.floor( t / 12 ) + '-' + pad( ( t % 12 ) + 1 );
	}

	function daysInMonth( ym ) {
		var p = ym.split( '-' );
		return new Date( Date.UTC( +p[ 0 ], +p[ 1 ], 0 ) ).getUTCDate();
	}

	// PHP sprintf() for %s, %1$s, %2$s and %%.
	function format( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var next = 0;
		return String( template ).replace( /%(?:(\d)\$)?s|%%/g, function ( match, n ) {
			if ( '%%' === match ) {
				return '%';
			}
			var value = args[ n ? n - 1 : next++ ];
			return undefined === value ? '' : String( value );
		} );
	}

	/**
	 * Same rules as Settings::parse_dates(): one date per line, 2026-12-29, 2026/12/29 or 2026.1.3.
	 *
	 * @param {string} text Text box value.
	 * @return {{dates: string[], invalid: string[]}} Dates normalized, sorted, without duplicates.
	 */
	function parseDates( text ) {
		var dates = [];
		var invalid = [];
		String( text ).split( /\r\n|\r|\n/ ).forEach( function ( line ) {
			var m, d, ymd;
			line = line.trim();
			if ( '' === line ) {
				return;
			}
			m = /^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/.exec( line );
			if ( m ) {
				d = new Date( Date.UTC( +m[ 1 ], +m[ 2 ] - 1, +m[ 3 ] ) );
				ymd = m[ 1 ] + '-' + pad( +m[ 2 ] ) + '-' + pad( +m[ 3 ] );
				if ( d.getUTCMonth() === +m[ 2 ] - 1 && d.getUTCDate() === +m[ 3 ] ) {
					if ( dates.indexOf( ymd ) < 0 ) {
						dates.push( ymd );
					}
					return;
				}
			}
			invalid.push( line );
		} );
		dates.sort();
		return { dates: dates, invalid: invalid };
	}

	// Text box value: the dates, then the lines that are not dates (left for the owner to fix).
	function joinDates( parsed ) {
		return parsed.dates.concat( parsed.invalid ).join( '\n' );
	}

	/**
	 * A date written with a PHP date format, like wp_date() (used for Renderer::format_date()
	 * and Renderer::month_caption(), so the picker writes dates the same way as the calendar).
	 *
	 * @param {string} fmt    PHP date format, for example "F j (D)" or "n月j日 (D)".
	 * @param {string} ymd    Date (Y-m-d).
	 * @param {Object} locale months, monthsShort, weekdays, weekdaysShort (from WordPress).
	 * @return {string}
	 */
	function phpDate( fmt, ymd, locale ) {
		var y = +ymd.slice( 0, 4 );
		var m = +ymd.slice( 5, 7 );
		var d = +ymd.slice( 8, 10 );
		var w = new Date( utc( ymd ) ).getUTCDay();
		var out = '';
		var i, c;
		var parts = {
			d: pad( d ),
			j: String( d ),
			D: locale.weekdaysShort[ w ],
			l: locale.weekdays[ w ],
			N: String( 0 === w ? 7 : w ),
			w: String( w ),
			F: locale.months[ m - 1 ],
			M: locale.monthsShort[ m - 1 ],
			m: pad( m ),
			n: String( m ),
			t: String( new Date( Date.UTC( y, m, 0 ) ).getUTCDate() ),
			Y: String( y ),
			y: String( y ).slice( -2 ),
		};
		for ( i = 0; i < fmt.length; i++ ) {
			c = fmt.charAt( i );
			if ( '\\' === c && i + 1 < fmt.length ) {
				out += fmt.charAt( ++i );
			} else {
				out += Object.prototype.hasOwnProperty.call( parts, c ) ? parts[ c ] : c;
			}
		}
		return out;
	}

	/**
	 * Why a date is closed by the regular rules (special dates not included), like Rules::base_status().
	 *
	 * @param {Object} rules    weekdays (0-6), nth ([nth, weekday], nth -1 = last), holidays (bool).
	 * @param {string} ymd      Date.
	 * @param {Object} holidays Map of Y-m-d => holiday name.
	 * @return {string} 'holiday', 'nth', 'weekly' or '' (open).
	 */
	function regularReason( rules, ymd, holidays ) {
		var weekday = new Date( utc( ymd ) ).getUTCDay();
		var d = +ymd.slice( 8 );
		var i, rule, hit;
		if ( rules.holidays && Object.prototype.hasOwnProperty.call( holidays, ymd ) ) {
			return 'holiday';
		}
		for ( i = 0; i < rules.nth.length; i++ ) {
			rule = rules.nth[ i ];
			if ( rule[ 1 ] !== weekday ) {
				continue;
			}
			hit = -1 === rule[ 0 ] ? d + 7 > daysInMonth( ymd.slice( 0, 7 ) ) : Math.ceil( d / 7 ) === rule[ 0 ];
			if ( hit ) {
				return 'nth';
			}
		}
		return rules.weekdays.indexOf( weekday ) >= 0 ? 'weekly' : '';
	}

	/**
	 * A date before the special days: closed or open, and why. Days from other plugins
	 * (the "eigyo_calendar_picker_days" filter; the last entry that covers the date wins)
	 * come before the rules of the fields.
	 *
	 * @param {Object}   rules    See regularReason().
	 * @param {string}   ymd      Date.
	 * @param {Object}   holidays Map of Y-m-d => holiday name.
	 * @param {Object[]} [extra]  Entries { s: first date, e: last date, c: 1 closed / 0 open, l: name }.
	 * @return {{closed: boolean, reason: string, label: string}} reason: 'holiday', 'nth', 'weekly', 'other' or ''.
	 */
	function baseState( rules, ymd, holidays, extra ) {
		var i, reason;
		for ( i = ( extra || [] ).length - 1; i >= 0; i-- ) {
			if ( extra[ i ].s <= ymd && ymd <= extra[ i ].e ) {
				return { closed: !! extra[ i ].c, reason: 'other', label: extra[ i ].l || '' };
			}
		}
		reason = regularReason( rules, ymd, holidays );
		return { closed: '' !== reason, reason: reason, label: '' };
	}

	/**
	 * State of a date in the picker.
	 *
	 * @return {string} 'special-open', 'special-closed', 'closed' or 'open'.
	 */
	function dayState( rules, lists, ymd, holidays, extra ) {
		if ( lists.open.indexOf( ymd ) >= 0 ) {
			return 'special-open'; // Wins over a special closing day, as in Rules.
		}
		if ( lists.closed.indexOf( ymd ) >= 0 ) {
			return 'special-closed';
		}
		return baseState( rules, ymd, holidays, extra ).closed ? 'closed' : 'open';
	}

	/**
	 * Toggles a date: a special date goes back to normal; a normal business day becomes a
	 * special closing day; a normal closing day becomes a special business day.
	 *
	 * @return {{closed: string[], open: string[]}} New lists (sorted).
	 */
	function toggle( rules, lists, ymd, holidays, extra ) {
		var closed = lists.closed.filter( function ( d ) {
			return d !== ymd;
		} );
		var open = lists.open.filter( function ( d ) {
			return d !== ymd;
		} );
		var wasSpecial = closed.length !== lists.closed.length || open.length !== lists.open.length;
		if ( ! wasSpecial ) {
			if ( baseState( rules, ymd, holidays, extra ).closed ) {
				open.push( ymd );
			} else {
				closed.push( ymd );
			}
		}
		closed.sort();
		open.sort();
		return { closed: closed, open: open };
	}

	// ---------------------------------------------------------------------
	// Colors.
	// ---------------------------------------------------------------------

	function luminance( hex ) {
		var h = hex.replace( '#', '' );
		var out = 0;
		if ( 3 === h.length ) {
			h = h[ 0 ] + h[ 0 ] + h[ 1 ] + h[ 1 ] + h[ 2 ] + h[ 2 ];
		}
		[ 0.2126, 0.7152, 0.0722 ].forEach( function ( weight, i ) {
			var c = parseInt( h.substr( i * 2, 2 ), 16 ) / 255;
			c = c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
			out += weight * c;
		} );
		return out;
	}

	// Same as Colors::contrast() in PHP.
	function contrast( a, b ) {
		var la = luminance( a );
		var lb = luminance( b );
		return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
	}

	// Same as Colors::format_ratio(): cut to two decimals.
	function formatRatio( ratio ) {
		return ( Math.floor( ratio * 100 ) / 100 ).toFixed( 2 );
	}

	/**
	 * Same as Colors::contrast_issues() and Settings::contrast_message().
	 *
	 * @param {Object} values Key => hex color in effect.
	 * @param {Object} data   pairs, white, minContrast and msg.contrast (message, item, separator, names, backgrounds).
	 * @return {string} Warning, or '' when every pair is readable.
	 */
	function contrastMessage( values, data ) {
		var texts = data.msg.contrast;
		var order = [];
		var groups = {};
		data.pairs.forEach( function ( pair ) {
			var ratio = contrast( values[ pair[ 0 ] ], 'white' === pair[ 1 ] ? data.white : values[ pair[ 1 ] ] );
			if ( ratio < data.minContrast ) {
				if ( ! groups[ pair[ 0 ] ] ) {
					groups[ pair[ 0 ] ] = [];
					order.push( pair[ 0 ] );
				}
				groups[ pair[ 0 ] ].push( format( texts.pair, texts.backgrounds[ pair[ 1 ] ], formatRatio( ratio ) ) );
			}
		} );
		return order.length
			? format(
				texts.message,
				order.map( function ( text ) {
					return format( texts.item, texts.texts[ text ], groups[ text ].join( texts.separator ) );
				} ).join( texts.groups )
			)
			: '';
	}

	// ---------------------------------------------------------------------
	// Screen.
	// ---------------------------------------------------------------------

	function setupPicker( box, data ) {
		var msg = data.msg;
		var name = box.getAttribute( 'data-bdcal-picker' );
		var closedBox = document.getElementById( box.getAttribute( 'data-closed' ) );
		var openBox = document.getElementById( box.getAttribute( 'data-open' ) );
		var form = box.closest( 'form' );
		var extra = [];
		var month = data.today.slice( 0, 7 );
		var focusDate = data.today;
		var row = box.closest( 'tr' );
		var head, caption, prev, next, table, headRow, tbody, live, legend;

		if ( ! closedBox || ! openBox || ! name ) {
			return;
		}
		try {
			extra = JSON.parse( box.getAttribute( 'data-bdcal-days' ) || '[]' ) || [];
		} catch ( e ) {
			extra = [];
		}

		function fields( suffix ) {
			var list = form ? form.elements.namedItem( name + suffix ) : null;
			if ( ! list ) {
				return [];
			}
			return 'length' in list && ! list.tagName ? Array.prototype.slice.call( list ) : [ list ];
		}

		function rules() {
			var out = { weekdays: [], nth: [], holidays: false };
			fields( '[closed_weekdays][]' ).forEach( function ( input ) {
				if ( input.checked ) {
					out.weekdays.push( +input.value );
				}
			} );
			fields( '[closed_nth][]' ).forEach( function ( input ) {
				var m = /^(-1|[1-5]):([0-6])$/.exec( input.value );
				if ( input.checked && m ) {
					out.nth.push( [ +m[ 1 ], +m[ 2 ] ] );
				}
			} );
			fields( '[holidays_closed]' ).forEach( function ( input ) {
				out.holidays = out.holidays || input.checked;
			} );
			return out;
		}

		function lists() {
			return { closed: parseDates( closedBox.value ).dates, open: parseDates( openBox.value ).dates };
		}

		// "Week starts on" of the same form when there is one (it may change before saving).
		function weekStart() {
			var select = form ? form.elements.namedItem( name + '[week_start]' ) : null;
			return select && 'value' in select && '' !== select.value ? ( 1 === +select.value ? 1 : 0 ) : data.weekStart;
		}

		function stateLabel( state, ymd, r ) {
			var base;
			if ( 'special-open' === state ) {
				return msg.specialOpen;
			}
			if ( 'special-closed' === state ) {
				return msg.specialClosed;
			}
			base = baseState( r, ymd, data.holidays, extra );
			if ( 'other' === base.reason && base.label ) {
				return format( base.closed ? msg.closedOther : msg.openOther, base.label );
			}
			if ( 'closed' === state ) {
				return 'holiday' === base.reason ? msg.closedHoliday : msg.closed;
			}
			return msg.open;
		}

		function dateLabel( ymd ) {
			var label = phpDate( data.locale.date, ymd, data.locale );
			return data.holidays[ ymd ] ? format( msg.holiday, label, data.holidays[ ymd ] ) : label;
		}

		function renderHead() {
			var ws = weekStart();
			var i, w, th;
			while ( headRow.firstChild ) {
				headRow.removeChild( headRow.firstChild );
			}
			for ( i = 0; i < 7; i++ ) {
				th = document.createElement( 'th' );
				w = ( i + ws ) % 7;
				th.scope = 'col';
				th.textContent = data.initials[ w ];
				th.className = 0 === w ? 'is-sun' : ( 6 === w ? 'is-sat' : '' );
				headRow.appendChild( th );
			}
		}

		function say( text ) {
			live.textContent = '';
			window.setTimeout( function () {
				live.textContent = text;
			}, 50 );
		}

		function render() {
			var r = rules();
			var l = lists();
			var days = daysInMonth( month );
			var offset = ( new Date( utc( month ) ).getUTCDay() - weekStart() + 7 ) % 7;
			var hadFocus = box.contains( document.activeElement ) && document.activeElement.hasAttribute( 'data-date' );
			var tr = document.createElement( 'tr' );
			var cell = 0;
			var d, ymd, state, td, button, num, mark, sr, focusButton;

			if ( focusDate.slice( 0, 7 ) !== month ) {
				focusDate = month + '-01';
			}
			renderHead();
			caption.textContent = phpDate( data.locale.month, month + '-01', data.locale );
			while ( tbody.firstChild ) {
				tbody.removeChild( tbody.firstChild );
			}
			for ( ; cell < offset; cell++ ) {
				tr.appendChild( document.createElement( 'td' ) );
			}
			for ( d = 1; d <= days; d++ ) {
				if ( cell > 0 && 0 === cell % 7 ) {
					tbody.appendChild( tr );
					tr = document.createElement( 'tr' );
				}
				ymd = month + '-' + pad( d );
				state = dayState( r, l, ymd, data.holidays, extra );
				td = document.createElement( 'td' );
				button = document.createElement( 'button' );
				button.type = 'button';
				button.className = 'bdcal-picker-day is-' + state + ( data.holidays[ ymd ] ? ' is-holiday' : '' ) + ( ymd === data.today ? ' is-today' : '' );
				button.setAttribute( 'data-date', ymd );
				button.tabIndex = ymd === focusDate ? 0 : -1;
				num = document.createElement( 'span' );
				num.className = 'bdcal-picker-num';
				num.setAttribute( 'aria-hidden', 'true' );
				num.textContent = String( d );
				button.appendChild( num );
				mark = document.createElement( 'span' );
				mark.className = 'bdcal-picker-mark';
				mark.setAttribute( 'aria-hidden', 'true' );
				mark.textContent = { 'special-open': msg.markSpOpen, 'special-closed': msg.markSpClosed, closed: msg.markClosed, open: '' }[ state ];
				button.appendChild( mark );
				sr = document.createElement( 'span' );
				sr.className = 'screen-reader-text';
				sr.textContent = format( msg.day, dateLabel( ymd ), stateLabel( state, ymd, r ) );
				button.appendChild( sr );
				if ( ymd === data.today ) {
					button.setAttribute( 'aria-current', 'date' );
				}
				td.appendChild( button );
				tr.appendChild( td );
				if ( ymd === focusDate ) {
					focusButton = button;
				}
				cell++;
			}
			while ( 0 !== cell % 7 ) {
				tr.appendChild( document.createElement( 'td' ) );
				cell++;
			}
			tbody.appendChild( tr );
			prev.setAttribute( 'aria-disabled', month <= data.min ? 'true' : 'false' );
			next.setAttribute( 'aria-disabled', month >= data.max ? 'true' : 'false' );
			if ( hadFocus && focusButton ) {
				focusButton.focus();
			}
		}

		function setMonth( ym ) {
			if ( ym < data.min || ym > data.max ) {
				return false;
			}
			month = ym;
			return true;
		}

		function moveFocus( ymd ) {
			if ( ymd.slice( 0, 7 ) !== month && ! setMonth( ymd.slice( 0, 7 ) ) ) {
				return;
			}
			focusDate = ymd;
			render();
			var button = tbody.querySelector( '[data-date="' + ymd + '"]' );
			if ( button ) {
				button.focus();
			}
		}

		function makeNavButton( className, label, arrow, arrowFirst, step ) {
			var button = document.createElement( 'button' );
			var a = document.createElement( 'span' );
			button.type = 'button';
			button.className = 'button ' + className;
			a.setAttribute( 'aria-hidden', 'true' );
			a.textContent = arrow;
			if ( arrowFirst ) {
				button.appendChild( a );
				button.appendChild( document.createTextNode( ' ' + label ) );
			} else {
				button.appendChild( document.createTextNode( label + ' ' ) );
				button.appendChild( a );
			}
			button.addEventListener( 'click', function () {
				if ( 'true' !== button.getAttribute( 'aria-disabled' ) && setMonth( addMonths( month, step ) ) ) {
					render();
					say( caption.textContent );
				}
			} );
			return button;
		}

		// Build the picker.
		head = document.createElement( 'div' );
		head.className = 'bdcal-picker-head';
		prev = makeNavButton( 'bdcal-picker-prev', msg.prev, '‹', true, -1 );
		next = makeNavButton( 'bdcal-picker-next', msg.next, '›', false, 1 );
		head.appendChild( prev );
		head.appendChild( next );

		table = document.createElement( 'table' );
		table.className = 'bdcal-picker-grid';
		caption = document.createElement( 'caption' );
		table.appendChild( caption );
		var thead = document.createElement( 'thead' );
		headRow = document.createElement( 'tr' );
		thead.appendChild( headRow );
		table.appendChild( thead );
		tbody = document.createElement( 'tbody' );
		table.appendChild( tbody );

		live = document.createElement( 'p' );
		live.className = 'screen-reader-text';
		live.setAttribute( 'aria-live', 'polite' );

		legend = document.createElement( 'ul' );
		legend.className = 'bdcal-picker-legend';
		[ [ 'closed', msg.markClosed, msg.closed ], [ 'special-closed', msg.markSpClosed, msg.specialClosed ], [ 'special-open', msg.markSpOpen, msg.specialOpen ] ].forEach( function ( item ) {
			var li = document.createElement( 'li' );
			var sample = document.createElement( 'span' );
			sample.className = 'bdcal-picker-sample is-' + item[ 0 ];
			sample.setAttribute( 'aria-hidden', 'true' );
			sample.textContent = item[ 1 ];
			li.appendChild( sample );
			li.appendChild( document.createTextNode( ' ' + item[ 2 ] ) );
			legend.appendChild( li );
		} );

		box.appendChild( head );
		box.appendChild( table );
		box.appendChild( legend );
		box.appendChild( live );

		tbody.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-date]' );
			var ymd, next, r;
			if ( ! button ) {
				return;
			}
			ymd = button.getAttribute( 'data-date' );
			r = rules();
			next = toggle( r, lists(), ymd, data.holidays, extra );
			closedBox.value = joinDates( { dates: next.closed, invalid: parseDates( closedBox.value ).invalid } );
			openBox.value = joinDates( { dates: next.open, invalid: parseDates( openBox.value ).invalid } );
			focusDate = ymd;
			render();
			say( format( msg.changed, dateLabel( ymd ), stateLabel( dayState( r, next, ymd, data.holidays, extra ), ymd, r ) ) );
		} );

		tbody.addEventListener( 'keydown', function ( event ) {
			var button = event.target.closest( '[data-date]' );
			var steps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
			var ymd;
			if ( ! button ) {
				return;
			}
			ymd = button.getAttribute( 'data-date' );
			if ( Object.prototype.hasOwnProperty.call( steps, event.key ) ) {
				moveFocus( addDays( ymd, steps[ event.key ] ) );
			} else if ( 'PageUp' === event.key || 'PageDown' === event.key ) {
				var target = addMonths( ymd.slice( 0, 7 ), 'PageUp' === event.key ? -1 : 1 );
				moveFocus( target + '-' + pad( Math.min( +ymd.slice( 8 ), daysInMonth( target ) ) ) );
			} else if ( 'Home' === event.key || 'End' === event.key ) {
				// Start or end of the week row (it may be in the next or previous month).
				var back = ( new Date( utc( ymd ) ).getUTCDay() - weekStart() + 7 ) % 7;
				moveFocus( addDays( ymd, 'Home' === event.key ? -back : 6 - back ) );
			} else {
				return;
			}
			event.preventDefault();
		} );

		// The text boxes and the rule checkboxes stay editable: follow them.
		[ closedBox, openBox ].forEach( function ( el ) {
			el.addEventListener( 'input', render );
		} );
		if ( form ) {
			form.addEventListener( 'change', function ( event ) {
				var n = event.target && event.target.name ? event.target.name : '';
				if ( 0 === n.indexOf( name + '[' ) ) {
					render(); // Rules or "Week starts on" changed.
				}
			} );
		}

		if ( row ) {
			row.hidden = false;
		}
		render();
	}

	function setupColors( data ) {
		var inputs = document.querySelectorAll( 'input[data-bdcal-color]' );
		var resetAll = document.querySelector( 'input[data-bdcal-colors-reset]' );
		var status = document.querySelector( '.bdcal-contrast' );
		if ( ! inputs.length ) {
			return;
		}

		function values() {
			var out = {};
			Array.prototype.forEach.call( inputs, function ( input ) {
				var key = input.getAttribute( 'data-bdcal-color' );
				out[ key ] = resetAll && resetAll.checked ? data.colors[ key ][ 'default' ] : input.value;
			} );
			return out;
		}

		function update() {
			var v = values();
			Array.prototype.forEach.call( document.querySelectorAll( '.bdcal-preview .bdcal' ), function ( cal ) {
				Object.keys( v ).forEach( function ( key ) {
					cal.style.setProperty( data.colors[ key ][ 'var' ], v[ key ] );
				} );
			} );
			Array.prototype.forEach.call( inputs, function ( input ) {
				var reset = document.querySelector( '[data-bdcal-reset="' + input.id + '"]' );
				if ( reset ) {
					reset.hidden = input.value.toLowerCase() === data.colors[ input.getAttribute( 'data-bdcal-color' ) ][ 'default' ];
				}
			} );
			if ( status ) {
				var text = contrastMessage( v, data );
				var p = status.querySelector( 'p' );
				if ( ! text && p ) {
					status.removeChild( p );
				} else if ( text ) {
					if ( ! p ) {
						p = document.createElement( 'p' );
						p.className = 'bdcal-contrast-warning';
						status.appendChild( p );
					}
					if ( p.textContent !== text ) {
						p.textContent = text;
					}
				}
			}
		}

		Array.prototype.forEach.call( inputs, function ( input ) {
			input.addEventListener( 'input', update );
			input.addEventListener( 'change', update );
		} );
		Array.prototype.forEach.call( document.querySelectorAll( '[data-bdcal-reset]' ), function ( button ) {
			button.addEventListener( 'click', function () {
				var input = document.getElementById( button.getAttribute( 'data-bdcal-reset' ) );
				if ( input ) {
					input.value = data.colors[ input.getAttribute( 'data-bdcal-color' ) ][ 'default' ];
					update();
					input.focus();
				}
			} );
		} );
		if ( resetAll ) {
			resetAll.addEventListener( 'change', update );
		}
		update();
	}

	function start() {
		var data = window.bdcalAdminData;
		if ( ! data || ! data.msg ) {
			return;
		}
		Array.prototype.forEach.call( document.querySelectorAll( '[data-bdcal-picker]' ), function ( box ) {
			setupPicker( box, data );
		} );
		setupColors( data );
	}

	// Used by the tests (tests/calendar-js-test.cjs).
	window.bdcalAdminLib = {
		parseDates: parseDates,
		joinDates: joinDates,
		regularReason: regularReason,
		baseState: baseState,
		dayState: dayState,
		toggle: toggle,
		phpDate: phpDate,
		contrast: contrast,
		formatRatio: formatRatio,
		contrastMessage: contrastMessage,
		format: format,
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
