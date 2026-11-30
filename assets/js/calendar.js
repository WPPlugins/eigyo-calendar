/**
 * Eigyo Calendar: small optional front-end script. Plain JavaScript, no dependencies.
 *
 * 1. Previous / next month buttons. The months are rendered on the server (REST route
 *    eigyo-calendar/v1/months), so they look exactly like the first view, add-ons included.
 * 2. "Today" on cached pages. The highlighted day and the "Open today" message are
 *    corrected from the visitor's clock, converted to the site's time zone with the
 *    offsets printed by the server for the next 60 days; no request is needed for that.
 *    When a page is older than those days, fresh data is asked from the REST route
 *    eigyo-calendar/v1/today. If that fails, the message is hidden rather than show a
 *    day that is not today.
 *
 * Without this script the calendar is plain HTML and works as before.
 */
( function () {
	'use strict';

	var DAY = 86400000;

	/** Wait after a click before asking for a month, while another request is under way. */
	var NAV_DELAY = 200;

	/** Wait before asking again for fresh "today" data after an answer or a failure. */
	var TODAY_RETRY = 3600000;

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	// Y-m-d (or Y-m) to a UTC timestamp at midnight.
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

	function daysBetween( from, to ) {
		return Math.round( ( utc( to ) - utc( from ) ) / DAY );
	}

	function addMonths( ym, n ) {
		var p = ym.split( '-' );
		var t = +p[ 0 ] * 12 + ( +p[ 1 ] - 1 ) + n;
		return Math.floor( t / 12 ) + '-' + pad( ( t % 12 ) + 1 );
	}

	function monthDiff( from, to ) {
		var a = from.split( '-' );
		var b = to.split( '-' );
		return ( +b[ 0 ] * 12 + +b[ 1 ] ) - ( +a[ 0 ] * 12 + +a[ 1 ] );
	}

	/**
	 * Today's date in the site's time zone, or null when the visitor's clock is outside the
	 * printed days (the offsets after them are not known: daylight saving time may change).
	 *
	 * @param {string}   f   First date printed by the server (Y-m-d, site time zone).
	 * @param {number[]} o   UTC offset in minutes at the start of each day from f (one more than the days).
	 * @param {number}   now Visitor's clock (ms).
	 * @return {?string} Y-m-d.
	 */
	function siteDate( f, o, now ) {
		var i, start, end;
		if ( ! f || ! o || o.length < 2 ) {
			return null;
		}
		for ( i = 0; i + 1 < o.length; i++ ) {
			start = utc( addDays( f, i ) ) - o[ i ] * 60000;
			end = utc( addDays( f, i + 1 ) ) - o[ i + 1 ] * 60000;
			if ( now >= start && now < end ) {
				return addDays( f, i );
			}
		}
		return null;
	}

	/**
	 * Best guess of the site's date outside the printed days, with the nearest known offset.
	 * Used only for the highlighted day while fresh data is on its way (or could not be had).
	 *
	 * @param {string}   f   First printed date.
	 * @param {number[]} o   Offsets.
	 * @param {number}   now Visitor's clock (ms).
	 * @return {string} Y-m-d.
	 */
	function guessDate( f, o, now ) {
		var off;
		if ( ! f || ! o || ! o.length ) {
			return ymdOf( now );
		}
		off = now < utc( f ) - o[ 0 ] * 60000 ? o[ 0 ] : o[ o.length - 1 ];
		return ymdOf( now + off * 60000 );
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
	 * Message and classes of the status paragraph on a date, or null when the date is
	 * outside the days of the data.
	 *
	 * @param {Object} s    Data of the paragraph: f (first date), n (formatted dates), d (days).
	 * @param {Object} msg  Templates.
	 * @param {string} date Y-m-d.
	 * @return {?{text: string, open: boolean, type: string}}
	 */
	function statusFor( s, msg, date ) {
		var i, day, name, text;
		if ( ! s || ! s.f || ! s.d || ! s.n || ! date ) {
			return null;
		}
		i = daysBetween( s.f, date );
		if ( i < 0 || i >= s.d.length ) {
			return null;
		}
		day = s.d[ i ];
		name = s.n[ i ];
		if ( undefined !== day.t ) {
			text = day.t; // Changed by an add-on on the server.
		} else if ( day.o ) {
			text = day.l ? format( msg.openLabel, name, day.l ) : format( msg.open, name );
		} else if ( undefined !== day.x ) {
			text = format( msg.closedNext, name, 'number' === typeof day.x ? s.n[ day.x ] : day.x );
		} else {
			text = format( msg.closed, name );
		}
		return { text: text, open: !! day.o, type: day.y || '' };
	}

	/**
	 * Keeps "today" right: the site's date from the visitor's clock, and fresh data from the
	 * server once the printed days are over. No DOM; the page part is in start().
	 *
	 * A visitor's clock that is earlier than the server's clock when the data was made ("r"),
	 * on an earlier day, is wrong: a page cannot be from the future. The page then stays as
	 * the server made it (text and highlighted day) and nothing is asked.
	 *
	 * @param {Object}   opts
	 * @param {number}   [opts.r]       Server's clock when the data was made (Unix seconds).
	 * @param {string}   opts.f         First printed date.
	 * @param {number[]} opts.o         Offsets.
	 * @param {Object[]} opts.items     Status paragraphs: { s: data, key: calendar ID or null (no reload) }.
	 * @param {Function} opts.now       Returns the visitor's clock (ms).
	 * @param {Function} opts.request   ( calendar ) => Promise of { f, o, s } from the server.
	 * @param {Function} opts.render    ( date, guessed ) => void; called after every change.
	 * @return {{tick: Function, date: Function, pending: Function, held: Function}}
	 */
	function createToday( opts ) {
		var r = 'number' === typeof opts.r ? opts.r * 1000 : 0;
		var f = opts.f;
		var o = opts.o;
		var items = opts.items;
		var tried = {}; // Calendar ID => time of the last request.
		var busy = {};
		var current = null;
		var held = false;

		function date() {
			var now = opts.now();
			var exact;
			// Before the server's clock and before the first printed day: the visitor's clock is
			// behind. (Behind, but still on the first day, gives that day: nothing to fix.)
			if ( f && o && o.length && ( r ? now < r : true ) && now < utc( f ) - o[ 0 ] * 60000 ) {
				return { date: f, exact: true, held: true };
			}
			exact = siteDate( f, o, now );
			return { date: exact || guessDate( f, o, now ), exact: !! exact, held: false };
		}

		function due( key ) {
			return ! busy[ key ] && ( undefined === tried[ key ] || opts.now() - tried[ key ] >= TODAY_RETRY );
		}

		function ask( key ) {
			busy[ key ] = true;
			tried[ key ] = opts.now();
			opts.request( key )
				.then( function ( json ) {
					if ( ! json || ! /^\d{4}-\d{2}-\d{2}$/.test( json.f ) || ! Array.isArray( json.o ) || ! json.s || ! Array.isArray( json.s.d ) || ! Array.isArray( json.s.n ) || ( undefined !== json.r && 'number' !== typeof json.r ) ) {
						throw new Error( 'bad response' );
					}
					return json;
				} )
				.then(
					function ( json ) {
						busy[ key ] = false;
						f = json.f;
						o = json.o;
						if ( 'number' === typeof json.r ) {
							r = json.r * 1000;
						}
						items.forEach( function ( item ) {
							if ( item.key === key ) {
								item.s = json.s;
								item.failed = false;
							}
						} );
						tick();
					},
					function () {
						busy[ key ] = false;
						items.forEach( function ( item ) {
							if ( item.key === key ) {
								item.failed = true;
							}
						} );
						tick();
					}
				);
		}

		// Works out today, asks for fresh data where needed, and shows the result.
		function tick() {
			var d = date();
			var wanted = {};
			held = d.held;
			if ( d.held ) {
				// Wrong clock: leave what the server printed; undo only what this script changed.
				if ( null !== current && current !== d.date ) {
					current = d.date;
					opts.render( d.date, false );
				}
				current = d.date;
				return;
			}
			if ( ! d.exact ) {
				// The printed offsets are over: any calendar's answer brings new ones.
				wanted[ items.length ? firstKey() : '' ] = true;
			}
			items.forEach( function ( item ) {
				if ( null !== item.key && ! statusFor( item.s, {}, d.date ) ) {
					wanted[ item.key ] = true;
				}
			} );
			Object.keys( wanted ).forEach( function ( key ) {
				if ( due( key ) ) {
					ask( key );
				}
			} );
			current = d.date;
			opts.render( d.date, ! d.exact );
		}

		function firstKey() {
			var i;
			for ( i = 0; i < items.length; i++ ) {
				if ( null !== items[ i ].key ) {
					return items[ i ].key;
				}
			}
			return '';
		}

		return {
			tick: tick,
			date: function () {
				return current || date().date;
			},
			pending: function () {
				return Object.keys( busy ).some( function ( key ) {
					return busy[ key ];
				} );
			},
			held: function () {
				return held;
			},
		};
	}

	/**
	 * Previous / next month logic of one calendar. No DOM; the page part is in setupCalendar().
	 * Clicks move a target month at once; one request at a time is sent for it, older ones are
	 * aborted, and quick clicks while a request is under way are gathered into one.
	 *
	 * @param {Object}   opts
	 * @param {string}   opts.start    Month shown (Y-m).
	 * @param {string}   opts.base     Current month (Y-m); the buttons go opts.range months each way.
	 * @param {number}   opts.range    Months.
	 * @param {Function} opts.request  ( month ) => { promise: Promise of the JSON, abort: Function }.
	 * @param {Function} opts.show     ( json, announce ) => void.
	 * @param {Function} opts.fail     ( announce ) => void.
	 * @param {Function} opts.busy     ( bool ) => void.
	 * @param {Function} opts.buttons  ( canPrev, canNext ) => void.
	 * @param {Function} [opts.later]  setTimeout replacement (tests).
	 * @param {Function} [opts.cancel] clearTimeout replacement (tests).
	 * @return {Object}
	 */
	function createNav( opts ) {
		var later = opts.later || function ( fn, ms ) {
			return window.setTimeout( fn, ms );
		};
		var cancel = opts.cancel || function ( id ) {
			window.clearTimeout( id );
		};
		var state = {
			shown: opts.start,
			target: null, // Month asked for and not shown yet.
			announce: false,
			base: opts.base,
			timer: null,
			inflight: null,
			cache: {},
			requests: 0,
		};

		function inRange( ym ) {
			return Math.abs( monthDiff( state.base, ym ) ) <= opts.range;
		}

		function aim() {
			return state.target || state.shown;
		}

		function updateButtons() {
			opts.buttons( inRange( addMonths( aim(), -1 ) ), inRange( addMonths( aim(), 1 ) ) );
		}

		function stop() {
			var call = state.inflight;
			if ( null !== state.timer ) {
				cancel( state.timer );
				state.timer = null;
			}
			state.inflight = null;
			if ( call ) {
				call.abort();
			}
		}

		function display( json ) {
			state.shown = json.start;
			state.target = null;
			opts.busy( false );
			opts.show( json, state.announce );
			updateButtons();
		}

		function send() {
			var target = state.target;
			var call;
			state.timer = null;
			if ( ! target ) {
				return;
			}
			if ( state.inflight ) {
				if ( state.inflight.target === target ) {
					return; // Already asking for it.
				}
				call = state.inflight;
				state.inflight = null;
				call.abort();
			}
			opts.busy( true );
			state.requests++;
			call = opts.request( target );
			call.target = target;
			state.inflight = call;
			call.promise
				.then( function ( json ) {
					if ( ! json || 'string' !== typeof json.html || json.start !== target ) {
						throw new Error( 'bad response' );
					}
					state.cache[ target ] = json;
					if ( state.inflight === call ) {
						state.inflight = null;
					}
					if ( state.target === target ) {
						display( json );
					}
				} )
				.catch( function () {
					if ( state.inflight !== call ) {
						return; // Aborted or replaced by a newer request.
					}
					state.inflight = null;
					if ( state.target !== target ) {
						return;
					}
					state.target = null;
					opts.busy( false );
					updateButtons();
					opts.fail( state.announce );
				} );
		}

		/**
		 * Shows a month.
		 *
		 * @param {string}  target   Y-m.
		 * @param {boolean} announce Whether the visitor asked (announce the result, show errors).
		 * @return {boolean} False when the month is out of range.
		 */
		function goTo( target, announce ) {
			if ( ! inRange( target ) ) {
				return false;
			}
			state.announce = announce;
			if ( target === state.shown ) {
				stop();
				state.target = null;
				opts.busy( false );
				updateButtons();
				return true;
			}
			state.target = target;
			updateButtons();
			if ( state.cache[ target ] ) {
				stop();
				display( state.cache[ target ] );
				return true;
			}
			if ( null !== state.timer ) {
				cancel( state.timer );
				state.timer = null;
			}
			if ( ! state.inflight ) {
				send(); // The first click asks at once.
			} else if ( state.inflight.target !== target ) {
				// Clicks while a request is under way are gathered into one request.
				state.timer = later( send, NAV_DELAY );
			}
			return true;
		}

		updateButtons();

		return {
			go: function ( step ) {
				return goTo( addMonths( aim(), step ), true );
			},
			goTo: goTo,
			setBase: function ( ym ) {
				state.base = ym;
				updateButtons();
			},
			shown: function () {
				return state.shown;
			},
			target: aim,
			requests: function () {
				return state.requests;
			},
		};
	}

	// Moves the "today" highlight (class, aria-current and screen reader text) to date.
	function markToday( box, date, msg ) {
		var prefix = msg.today + ' ';
		var tables = box.querySelectorAll( 'table.bdcal-month' );
		Array.prototype.forEach.call( tables, function ( table ) {
			var inMonth = table.getAttribute( 'data-bdcal-month' ) === date.slice( 0, 7 );
			var cells = table.querySelectorAll( 'td.bdcal-day' );
			Array.prototype.forEach.call( cells, function ( td ) {
				var num = td.querySelector( '.bdcal-num' );
				var sr = td.querySelector( '.bdcal-sr' );
				var want = inMonth && !! num && +num.textContent === +date.slice( 8 );
				if ( want === td.classList.contains( 'is-today' ) ) {
					return;
				}
				td.classList.toggle( 'is-today', want );
				if ( want ) {
					td.setAttribute( 'aria-current', 'date' );
				} else {
					td.removeAttribute( 'aria-current' );
				}
				if ( sr ) {
					if ( want && 0 !== sr.textContent.indexOf( prefix ) ) {
						sr.textContent = prefix + sr.textContent;
					} else if ( ! want && 0 === sr.textContent.indexOf( prefix ) ) {
						sr.textContent = sr.textContent.slice( prefix.length );
					}
				}
			} );
		} );
	}

	function updateStatus( p, s, msg, date ) {
		var r = statusFor( s, msg, date );
		var keep;
		if ( ! r ) {
			p.hidden = true; // Never show a day that is not today.
			return;
		}
		p.hidden = false;
		if ( p.textContent !== r.text ) {
			p.textContent = r.text;
		}
		keep = p.className.split( /\s+/ ).filter( function ( c ) {
			return c && 'is-open' !== c && 'is-closed' !== c && 0 !== c.indexOf( 'is-type-' );
		} );
		keep.push( r.open ? 'is-open' : 'is-closed' );
		if ( r.type ) {
			keep.push( 'is-type-' + r.type );
		}
		if ( p.className !== keep.join( ' ' ) ) {
			p.className = keep.join( ' ' );
		}
	}

	function makeButton( className, label, arrow, arrowFirst ) {
		var button = document.createElement( 'button' );
		var mark = document.createElement( 'span' );
		button.type = 'button';
		button.className = className;
		mark.setAttribute( 'aria-hidden', 'true' );
		mark.textContent = arrow;
		if ( arrowFirst ) {
			button.appendChild( mark );
			button.appendChild( document.createTextNode( ' ' + label ) );
		} else {
			button.appendChild( document.createTextNode( label + ' ' ) );
			button.appendChild( mark );
		}
		return button;
	}

	function getJson( url, signal ) {
		return window.fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: signal } ).then( function ( response ) {
			if ( ! response.ok ) {
				throw new Error( String( response.status ) );
			}
			return response.json();
		} );
	}

	/**
	 * Buttons and month loading of one calendar.
	 *
	 * @return {?{setToday: Function}}
	 */
	function setupCalendar( box, data, today ) {
		var msg = data.msg;
		var start = box.getAttribute( 'data-bdcal-start' ) || '';
		var months = Math.max( 1, Math.min( 3, parseInt( box.getAttribute( 'data-bdcal-months' ), 10 ) || 1 ) );
		var calendar = box.getAttribute( 'data-bdcal-calendar' ) || '';
		var current = today;
		var moved = false;
		var autoMonth = '';
		var prev, next, live, error, nav, wrap;

		markToday( box, today, msg );
		if ( ! /^\d{4}-\d{2}$/.test( start ) || '1' !== box.getAttribute( 'data-bdcal-load' ) || ! data.rest || ! window.fetch ) {
			return {
				setToday: function ( date ) {
					markToday( box, date, msg );
				},
			};
		}

		function say( text ) {
			if ( ! live ) {
				return;
			}
			live.textContent = '';
			window.setTimeout( function () {
				live.textContent = text;
			}, 50 );
		}

		function showError( text ) {
			if ( error ) {
				error.textContent = text;
				error.hidden = '' === text;
			}
		}

		nav = createNav( {
			start: start,
			base: today.slice( 0, 7 ),
			range: data.range || 24,
			request: function ( target ) {
				var controller = window.AbortController ? new window.AbortController() : null;
				var url = new URL( data.rest, window.location.href );
				url.searchParams.set( 'start', target );
				url.searchParams.set( 'months', String( months ) );
				if ( calendar ) {
					url.searchParams.set( 'calendar', calendar );
				}
				return {
					promise: getJson( url.toString(), controller ? controller.signal : undefined ),
					abort: function () {
						if ( controller ) {
							controller.abort();
						}
					},
				};
			},
			show: function ( json, announce ) {
				var tpl = document.createElement( 'template' );
				var old = box.querySelectorAll( 'table.bdcal-month' );
				var tables, caps;
				tpl.innerHTML = json.html;
				tables = tpl.content.querySelectorAll( 'table.bdcal-month' );
				if ( ! tables.length || ! old.length ) {
					return;
				}
				Array.prototype.forEach.call( tables, function ( table ) {
					box.insertBefore( table, old[ 0 ] );
				} );
				Array.prototype.forEach.call( old, function ( table ) {
					table.parentNode.removeChild( table );
				} );
				box.setAttribute( 'data-bdcal-start', json.start );
				markToday( box, current, msg );
				showError( '' );
				caps = json.captions || [];
				if ( announce && caps.length ) {
					say( caps.length > 1 ? format( msg.showingRange, caps[ 0 ], caps[ caps.length - 1 ] ) : format( msg.showing, caps[ 0 ] ) );
				}
			},
			fail: function ( announce ) {
				// The month on screen stays and the buttons keep working; only a visitor's
				// own click gets a message (a failed automatic load stays quiet).
				if ( announce ) {
					showError( msg.error );
					say( msg.error );
				}
			},
			busy: function ( on ) {
				if ( on ) {
					box.setAttribute( 'aria-busy', 'true' );
				} else {
					box.removeAttribute( 'aria-busy' );
				}
			},
			buttons: function ( canPrev, canNext ) {
				if ( prev ) {
					prev.setAttribute( 'aria-disabled', canPrev ? 'false' : 'true' );
					next.setAttribute( 'aria-disabled', canNext ? 'false' : 'true' );
				}
			},
		} );

		if ( '1' === box.getAttribute( 'data-bdcal-nav' ) ) {
			wrap = document.createElement( 'div' );
			wrap.className = 'bdcal-nav';
			prev = makeButton( 'bdcal-nav-prev', msg.prev, '‹', true );
			next = makeButton( 'bdcal-nav-next', msg.next, '›', false );
			live = document.createElement( 'span' );
			live.className = 'bdcal-sr';
			live.setAttribute( 'aria-live', 'polite' );
			error = document.createElement( 'p' );
			error.className = 'bdcal-nav-error';
			error.hidden = true;
			prev.addEventListener( 'click', function () {
				if ( 'true' !== prev.getAttribute( 'aria-disabled' ) ) {
					moved = true;
					nav.go( -1 );
				}
			} );
			next.addEventListener( 'click', function () {
				if ( 'true' !== next.getAttribute( 'aria-disabled' ) ) {
					moved = true;
					nav.go( 1 );
				}
			} );
			wrap.appendChild( prev );
			wrap.appendChild( next );
			wrap.appendChild( error );
			wrap.appendChild( live );
			box.insertBefore( wrap, box.firstChild );
			nav.setBase( today.slice( 0, 7 ) );
		}

		function setToday( date ) {
			current = date;
			nav.setBase( date.slice( 0, 7 ) );
			markToday( box, date, msg );
			// A cached page from an earlier month: show the current month first, quietly and
			// once per month (after a failure the calendar simply stays as it is).
			if ( ! moved && autoMonth !== date.slice( 0, 7 ) && monthDiff( nav.target(), date.slice( 0, 7 ) ) > 0 ) {
				autoMonth = date.slice( 0, 7 );
				nav.goTo( autoMonth, false );
			}
		}

		setToday( today );
		return { setToday: setToday };
	}

	function start() {
		var data = window.bdcalFrontData;
		var calendars = [];
		var paragraphs = [];
		var today;
		if ( ! data || ! data.msg || ! data.f ) {
			return;
		}

		Array.prototype.forEach.call( document.querySelectorAll( 'p.bdcal-status[data-bdcal-status]' ), function ( p ) {
			var s;
			try {
				s = JSON.parse( p.getAttribute( 'data-bdcal-status' ) );
			} catch ( e ) {
				return;
			}
			if ( s && s.f && s.n && s.d ) {
				paragraphs.push( {
					p: p,
					s: s,
					key: '1' === p.getAttribute( 'data-bdcal-load' ) && data.today && window.fetch ? p.getAttribute( 'data-bdcal-calendar' ) || '' : null,
					failed: false,
				} );
			}
		} );

		today = createToday( {
			r: data.r,
			f: data.f,
			o: data.o,
			items: paragraphs,
			now: function () {
				return Date.now();
			},
			request: function ( calendar ) {
				var url;
				if ( ! data.today || ! window.fetch ) {
					return Promise.reject( new Error( 'no route' ) );
				}
				url = new URL( data.today, window.location.href );
				if ( calendar ) {
					url.searchParams.set( 'calendar', calendar );
				}
				return getJson( url.toString() );
			},
			render: function ( date ) {
				calendars.forEach( function ( cal ) {
					cal.setToday( date );
				} );
				paragraphs.forEach( function ( item ) {
					updateStatus( item.p, item.failed ? null : item.s, data.msg, date );
				} );
			},
		} );

		// First the paragraphs (so no old date stays visible), then the calendars.
		today.tick();
		Array.prototype.forEach.call( document.querySelectorAll( '.bdcal[data-bdcal-start]' ), function ( box ) {
			calendars.push( setupCalendar( box, data, today.date() ) );
		} );

		// Keep "today" right when the page stays open past midnight.
		window.setInterval( today.tick, 60000 );
		document.addEventListener( 'visibilitychange', function () {
			if ( 'visible' === document.visibilityState ) {
				today.tick();
			}
		} );
	}

	// Used by the tests (tests/calendar-js-test.cjs).
	window.bdcalFrontLib = {
		siteDate: siteDate,
		guessDate: guessDate,
		statusFor: statusFor,
		createToday: createToday,
		createNav: createNav,
		format: format,
		addDays: addDays,
		addMonths: addMonths,
		monthDiff: monthDiff,
		daysBetween: daysBetween,
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
