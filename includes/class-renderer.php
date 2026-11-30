<?php
/**
 * HTML output for the calendar and the "today" status.
 *
 * The calendar is rendered on the server as plain HTML tables, so it works
 * without JavaScript. Closed days carry a visible text mark and screen reader
 * text, so the meaning never depends on color alone.
 *
 * A small optional script (assets/js/calendar.js, no jQuery) adds previous and
 * next month buttons and corrects "today" on cached pages. The data it needs is
 * printed here as data attributes and as one inline object per page; after the
 * printed days it asks the plugin's own REST route (class-rest.php) for fresh data.
 *
 * @package EigyoCalendar
 */

namespace TYStudio\EigyoCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Renders calendars.
 */
class Renderer {

	/** How far the previous / next month buttons may go, in months from the current month. */
	const NAV_RANGE = 24;

	/** Days of "today" data printed for the script, starting today. */
	const WINDOW_DAYS = 60;

	/** Handle of the front-end script. */
	const SCRIPT = 'bdcal-front';

	/**
	 * wp_json_encode() flags for data printed in a <script> element or an attribute:
	 * "<", ">" and "&" become \u003C etc., so no text (a translation, a label) can close the element.
	 */
	const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE;

	/**
	 * Whether the data for the front-end script was added on this page.
	 *
	 * @var bool
	 */
	private static $script_data_added = false;

	/**
	 * Calendar HTML.
	 *
	 * @param Rules $rules Rules.
	 * @param array $args  {
	 *     Optional.
	 *
	 *     @type int         $months             Number of months (1-3).
	 *     @type int         $week_start         0 = Sunday, 1 = Monday.
	 *     @type bool        $show_holiday_names Show holiday names.
	 *     @type string      $today              Y-m-d; defaults to today in the site's time zone.
	 *     @type string      $start              First month (Y-m); defaults to the month of $today.
	 *     @type string|null $calendar           Calendar ID for add-ons ('' = the main one). When it is
	 *                                           given, the script may load other months from the server.
	 *                                           Default null (the script only corrects "today").
	 *     @type bool        $nav                Show the previous / next month buttons. Needs $calendar.
	 *                                           Default false.
	 * }
	 * @return string
	 */
	public static function calendar( Rules $rules, array $args ) {
		$settings = Settings::get();
		$args     = array_merge(
			array(
				'months'             => $settings['months'],
				'week_start'         => $settings['week_start'],
				'show_holiday_names' => $settings['show_holiday_names'],
				'today'              => wp_date( 'Y-m-d' ),
				'start'              => '',
				'calendar'           => null,
				'nav'                => false,
			),
			$args
		);
		$months   = max( 1, min( Settings::MAX_MONTHS, (int) $args['months'] ) );
		$start    = self::valid_month( $args['start'] ) ? $args['start'] : substr( (string) $args['today'], 0, 7 );

		self::enqueue();

		$attrs = ' data-bdcal-start="' . esc_attr( $start ) . '" data-bdcal-months="' . esc_attr( (string) $months ) . '"';
		if ( null !== $args['calendar'] ) {
			$attrs .= ' data-bdcal-load="1"';
			$id     = self::calendar_id( $args['calendar'] );
			if ( '' !== $id ) {
				$attrs .= ' data-bdcal-calendar="' . esc_attr( $id ) . '"';
			}
			if ( $args['nav'] ) {
				$attrs .= ' data-bdcal-nav="1"';
			}
		}

		$html  = '<div class="bdcal"' . $attrs . '>';
		$html .= self::months_html(
			$rules,
			array(
				'start'              => $start,
				'months'             => $months,
				'week_start'         => $args['week_start'],
				'show_holiday_names' => $args['show_holiday_names'],
				'today'              => $args['today'],
			)
		);
		$html .= self::legend( $rules );
		$html .= '</div>';
		return $html;
	}

	/**
	 * The month tables only. Used by calendar() and by the REST route that loads other months.
	 *
	 * @param Rules $rules Rules.
	 * @param array $args  start (Y-m), months, week_start, show_holiday_names, today (Y-m-d).
	 * @return string
	 */
	public static function months_html( Rules $rules, array $args ) {
		$settings = Settings::get();
		$args     = array_merge(
			array(
				'start'              => '',
				'months'             => $settings['months'],
				'week_start'         => $settings['week_start'],
				'show_holiday_names' => $settings['show_holiday_names'],
				'today'              => wp_date( 'Y-m-d' ),
			),
			$args
		);
		$start    = self::valid_month( $args['start'] ) ? $args['start'] : substr( (string) $args['today'], 0, 7 );
		$months   = max( 1, min( Settings::MAX_MONTHS, (int) $args['months'] ) );

		list( $year, $month ) = array_map( 'intval', explode( '-', $start ) );

		$html = '';
		for ( $i = 0; $i < $months; $i++ ) {
			$html .= self::month( $rules, $year, $month + $i, (int) $args['week_start'], (bool) $args['show_holiday_names'], (string) $args['today'] );
		}
		return $html;
	}

	/**
	 * Caption of a month, for example "November 2026".
	 *
	 * @param int $year  Year.
	 * @param int $month Month (may exceed 12; normalized here).
	 * @return string
	 */
	public static function month_caption( $year, $month ) {
		/* translators: Calendar caption. PHP date format, see https://www.php.net/manual/datetime.format.php */
		return wp_date( __( 'F Y', 'eigyo-calendar' ), gmmktime( 12, 0, 0, $month, 1, $year ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Whether a value is a month in Y-m format between 2000-01 and 2099-12.
	 *
	 * @param mixed $ym Value.
	 * @return bool
	 */
	public static function valid_month( $ym ) {
		return is_string( $ym ) && 1 === preg_match( '/^20[0-9]{2}-(0[1-9]|1[0-2])$/D', $ym );
	}

	/**
	 * Number of months from $from to $to (Y-m each).
	 *
	 * @param string $from Y-m.
	 * @param string $to   Y-m.
	 * @return int
	 */
	public static function month_diff( $from, $to ) {
		list( $fy, $fm ) = array_map( 'intval', explode( '-', $from ) );
		list( $ty, $tm ) = array_map( 'intval', explode( '-', $to ) );
		return ( $ty * 12 + $tm ) - ( $fy * 12 + $fm );
	}

	/**
	 * Calendar ID from a shortcode, block or widget context (the "calendar" key used by add-ons).
	 *
	 * @param mixed $value Raw value.
	 * @return string Lower-case letters, digits, "_" and "-"; at most 40 characters.
	 */
	public static function calendar_id( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return substr( sanitize_key( (string) $value ), 0, 40 );
	}

	/**
	 * One month as a table.
	 *
	 * @param Rules  $rules       Rules.
	 * @param int    $year        Year.
	 * @param int    $month       Month (may exceed 12; normalized here).
	 * @param int    $week_start  0 or 1.
	 * @param bool   $show_names  Show holiday names.
	 * @param string $today       Y-m-d.
	 * @return string
	 */
	private static function month( Rules $rules, $year, $month, $week_start, $show_names, $today ) {
		$first      = gmmktime( 12, 0, 0, $month, 1, $year );
		$year       = (int) gmdate( 'Y', $first );
		$month      = (int) gmdate( 'n', $first );
		$days       = (int) gmdate( 't', $first );
		$offset     = ( (int) gmdate( 'w', $first ) - $week_start + 7 ) % 7;
		$names      = self::weekday_names();
		$initials   = self::weekday_initials();
		$caption    = self::month_caption( $year, $month );

		$html  = '<table class="bdcal-month" data-bdcal-month="' . esc_attr( sprintf( '%04d-%02d', $year, $month ) ) . '">';
		$html .= '<caption>' . esc_html( $caption ) . '</caption>';
		$html .= '<thead><tr>';
		for ( $i = 0; $i < 7; $i++ ) {
			$w     = ( $i + $week_start ) % 7;
			$class = 0 === $w ? ' class="is-sun"' : ( 6 === $w ? ' class="is-sat"' : '' );
			$html .= '<th scope="col" abbr="' . esc_attr( $names[ $w ] ) . '"' . $class . '>' . esc_html( $initials[ $w ] ) . '</th>';
		}
		$html .= '</tr></thead><tbody><tr>';

		for ( $i = 0; $i < $offset; $i++ ) {
			$html .= '<td class="bdcal-empty"></td>';
		}

		$cell = $offset;
		for ( $d = 1; $d <= $days; $d++ ) {
			if ( $cell > 0 && 0 === $cell % 7 ) {
				$html .= '</tr><tr>';
			}
			$html .= self::day( $rules, sprintf( '%04d-%02d-%02d', $year, $month, $d ), $d, $show_names, $today );
			$cell++;
		}
		while ( 0 !== $cell % 7 ) {
			$html .= '<td class="bdcal-empty"></td>';
			$cell++;
		}

		$html .= '</tr></tbody></table>';
		return $html;
	}

	/**
	 * One day cell.
	 *
	 * @param Rules  $rules      Rules.
	 * @param string $ymd        Date.
	 * @param int    $day        Day of month.
	 * @param bool   $show_names Show holiday names.
	 * @param string $today      Y-m-d.
	 * @return string
	 */
	private static function day( Rules $rules, $ymd, $day, $show_names, $today ) {
		$status  = $rules->status( $ymd );
		$weekday = (int) gmdate( 'w', strtotime( $ymd . ' 12:00:00 UTC' ) );

		$classes = array( 'bdcal-day', $status['open'] ? 'is-open' : 'is-closed' );
		if ( 0 === $weekday ) {
			$classes[] = 'is-sun';
		} elseif ( 6 === $weekday ) {
			$classes[] = 'is-sat';
		}
		if ( null !== $status['holiday'] ) {
			$classes[] = 'is-holiday';
		}
		if ( Rules::REASON_SPECIAL_OPEN === $status['reason'] ) {
			$classes[] = 'is-special-open';
		}
		if ( ! empty( $status['type'] ) ) {
			$classes[] = 'is-type-' . sanitize_html_class( $status['type'] );
		}
		$is_today = ( $ymd === $today );
		if ( $is_today ) {
			$classes[] = 'is-today';
		}

		$html  = '<td class="' . esc_attr( implode( ' ', $classes ) ) . '"' . ( $is_today ? ' aria-current="date"' : '' ) . '>';
		$html .= '<span class="bdcal-num">' . esc_html( (string) $day ) . '</span>';

		if ( isset( $status['mark'] ) && '' !== (string) $status['mark'] ) {
			$html .= '<span class="bdcal-mark" aria-hidden="true">' . esc_html( $status['mark'] ) . '</span>';
		} elseif ( ! $status['open'] ) {
			/* translators: Mark in a closed day's cell. Keep it very short (1-3 letters): the cells are narrow. */
			$html .= '<span class="bdcal-mark" aria-hidden="true">' . esc_html_x( 'Off', 'calendar cell mark', 'eigyo-calendar' ) . '</span>';
		}
		if ( null !== $status['holiday'] && $show_names ) {
			$html .= '<span class="bdcal-holiday-name">' . esc_html( self::holiday_name( $status['holiday'] ) ) . '</span>';
		}

		$sr = array();
		if ( $is_today ) {
			$sr[] = __( 'Today', 'eigyo-calendar' );
		}
		if ( null !== $status['holiday'] && ! $show_names ) {
			$sr[] = self::holiday_name( $status['holiday'] );
		}
		if ( ! empty( $status['label'] ) ) {
			$sr[] = (string) $status['label'];
		} else {
			$sr[] = $status['open'] ? __( 'Open', 'eigyo-calendar' ) : __( 'Closed', 'eigyo-calendar' );
		}
		$html .= '<span class="bdcal-sr">' . esc_html( implode( ' ', $sr ) ) . '</span>';

		$html .= '</td>';
		return $html;
	}

	/**
	 * Legend explaining the marks.
	 *
	 * @return string
	 */
	private static function legend( Rules $rules ) {
		$items = array(
			array(
				'class' => 'is-closed',
				/* translators: Mark in a closed day's cell. Keep it very short (1-3 letters): the cells are narrow. */
				'mark'  => _x( 'Off', 'calendar cell mark', 'eigyo-calendar' ),
				'label' => __( 'Closed', 'eigyo-calendar' ),
			),
			array(
				'class' => 'is-today',
				'mark'  => '',
				'label' => __( 'Today', 'eigyo-calendar' ),
			),
		);

		/**
		 * Filters the legend under the calendar.
		 *
		 * @param array $items    List of array( 'class' => string, 'mark' => string, 'label' => string ).
		 * @param array $settings Settings of the calendar being shown.
		 */
		$items = apply_filters( 'eigyo_calendar_legend_items', $items, $rules->settings() );

		$html = '<ul class="bdcal-legend">';
		foreach ( (array) $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['label'] ) ) {
				continue;
			}
			$classes = array( 'bdcal-swatch' );
			foreach ( preg_split( '/\s+/', isset( $item['class'] ) ? (string) $item['class'] : '', -1, PREG_SPLIT_NO_EMPTY ) as $class ) {
				$classes[] = sanitize_html_class( $class );
			}
			$mark  = isset( $item['mark'] ) ? (string) $item['mark'] : '';
			$html .= '<li><span class="' . esc_attr( implode( ' ', $classes ) ) . '" aria-hidden="true">' . esc_html( $mark ) . '</span>' . esc_html( $item['label'] ) . '</li>';
		}
		$html .= '</ul>';
		return $html;
	}

	/**
	 * Enqueues the front-end stylesheet and script, and lets add-ons enqueue theirs.
	 */
	private static function enqueue() {
		wp_enqueue_style( 'bdcal-calendar' );

		if ( wp_script_is( self::SCRIPT, 'registered' ) && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			wp_enqueue_script( self::SCRIPT );
			if ( ! self::$script_data_added ) {
				self::$script_data_added = true;
				wp_add_inline_script( self::SCRIPT, self::inline_script(), 'before' );
			}
		}

		/**
		 * Fires when a calendar or a status message is printed.
		 */
		do_action( 'eigyo_calendar_enqueue' );
	}

	/**
	 * The inline script that hands script_data() to assets/js/calendar.js.
	 *
	 * @return string
	 */
	public static function inline_script() {
		return 'window.bdcalFrontData = ' . wp_json_encode( self::script_data(), self::JSON_FLAGS ) . ';';
	}

	/**
	 * Data for the front-end script, printed once per page.
	 *
	 * "f" is today in the site's time zone and "o" the UTC offset (minutes) at the start
	 * of each of the next days, so the browser can tell the site's date from its own clock
	 * without knowing time zone rules (daylight saving time included). After those days the
	 * script asks the "today" route for fresh data instead of guessing. "r" is the server's
	 * clock when the page was made (Unix seconds): a visitor's clock before it is wrong (a
	 * page cannot be from the future), and the script then leaves the page as it is.
	 *
	 * @return array
	 */
	public static function script_data() {
		$now   = time();
		$today = wp_date( 'Y-m-d', $now );
		return array(
			'rest'  => rest_url( Rest::NAMESPACE_V1 . Rest::ROUTE ),
			'today' => rest_url( Rest::NAMESPACE_V1 . Rest::ROUTE_TODAY ),
			'range' => self::NAV_RANGE,
			'r'     => $now,
			'f'     => $today,
			'o'     => self::day_offsets( $today, self::WINDOW_DAYS + 1, wp_timezone() ),
			'msg'   => array_merge(
				self::status_templates(),
				array(
					'today'        => __( 'Today', 'eigyo-calendar' ),
					'prev'         => __( 'Previous month', 'eigyo-calendar' ),
					'next'         => __( 'Next month', 'eigyo-calendar' ),
					/* translators: %s: month shown, for example "December 2026". */
					'showing'      => __( 'Showing %s.', 'eigyo-calendar' ),
					/* translators: 1: first month shown, 2: last month shown, for example "December 2026" and "January 2027". */
					'showingRange' => __( 'Showing %1$s to %2$s.', 'eigyo-calendar' ),
					'error'        => __( 'The calendar could not be loaded. Please try again later.', 'eigyo-calendar' ),
				)
			),
		);
	}

	/**
	 * Fresh data for a page whose printed days are over (REST route "today"): the same
	 * "r", "f" and "o" as script_data() and the "today" message data of the next days ("s").
	 *
	 * @param Rules $rules Rules of the calendar.
	 * @return array{r: int, f: string, o: int[], s: array}
	 */
	public static function today_data( Rules $rules ) {
		$now   = time();
		$today = wp_date( 'Y-m-d', $now );
		return array(
			'r' => $now,
			'f' => $today,
			'o' => self::day_offsets( $today, self::WINDOW_DAYS + 1, wp_timezone() ),
			's' => self::status_window( $rules, $today, self::WINDOW_DAYS )['data'],
		);
	}

	/**
	 * UTC offset in minutes at the start (local midnight) of each day.
	 *
	 * @param string        $first Y-m-d.
	 * @param int           $count Number of days.
	 * @param \DateTimeZone $tz    Site time zone.
	 * @return int[]
	 */
	public static function day_offsets( $first, $count, \DateTimeZone $tz ) {
		$out = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$ymd               = self::add_days( $first, $i );
			list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );
			$start             = new \DateTimeImmutable( $ymd . ' 00:00:00', $tz );
			$out[]             = (int) round( ( gmmktime( 0, 0, 0, $m, $d, $y ) - $start->getTimestamp() ) / 60 );
		}
		return $out;
	}

	/**
	 * Date $days days after $ymd.
	 *
	 * @param string $ymd  Y-m-d.
	 * @param int    $days Days (may be negative).
	 * @return string
	 */
	public static function add_days( $ymd, $days ) {
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );
		return gmdate( 'Y-m-d', gmmktime( 0, 0, 0, $m, $d + $days, $y ) );
	}

	/**
	 * "Open today" / "Closed today, next business day is ..." text.
	 *
	 * Without $today, the paragraph also carries the status of the next days, so that
	 * the front-end script can show the right day on a page that was cached earlier.
	 * With $calendar, the script may also ask the server for fresh data after those days;
	 * without it, the paragraph is hidden after those days rather than show an old date.
	 *
	 * @param Rules       $rules    Rules.
	 * @param string|null $today    Y-m-d; defaults to today in the site's time zone.
	 * @param string|null $calendar Calendar ID for add-ons ('' = the main one), or null.
	 * @return string
	 */
	public static function status( Rules $rules, $today = null, $calendar = null ) {
		self::enqueue();

		if ( empty( $today ) ) {
			$window = self::status_window( $rules, wp_date( 'Y-m-d' ), self::WINDOW_DAYS );
			$first  = $window['first'];
			return self::status_html( $first['status'], $first['text'], $window['data'], $calendar );
		}

		$day = self::status_window( $rules, (string) $today, 1 )['first'];
		return self::status_html( $day['status'], $day['text'], null, null );
	}

	/**
	 * Status messages of several days, starting with $first.
	 *
	 * @param Rules  $rules Rules.
	 * @param string $first Y-m-d.
	 * @param int    $count Number of days.
	 * @return array{first: array, data: array} "first": status and final text of $first;
	 *               "data": compact form for the script (see assets/js/calendar.js).
	 */
	public static function status_window( Rules $rules, $first, $count ) {
		$msg      = self::status_templates();
		$settings = $rules->settings();
		$dates    = array();
		$statuses = array();
		$names    = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$dates[ $i ]    = self::add_days( $first, $i );
			$statuses[ $i ] = $rules->status( $dates[ $i ] );
			$names[ $i ]    = self::format_date( $dates[ $i ] );
		}

		// Index of the next business day after each day, within the window.
		$next_index = array();
		$after      = null;
		for ( $i = $count - 1; $i >= 0; $i-- ) {
			$next_index[ $i ] = $after;
			if ( $statuses[ $i ]['open'] ) {
				$after = $i;
			}
		}
		$beyond = false; // Next business day after the window; looked up only when needed.

		$days       = array();
		$first_text = '';
		for ( $i = 0; $i < $count; $i++ ) {
			$status = $statuses[ $i ];
			$day    = array( 'o' => $status['open'] ? 1 : 0 );
			$next   = null;
			if ( ! $status['open'] ) {
				if ( null !== $next_index[ $i ] ) {
					$day['x'] = $next_index[ $i ];
					$next     = $names[ $next_index[ $i ] ];
				} else {
					if ( false === $beyond ) {
						$beyond = $rules->next_open_day( $dates[ $count - 1 ] );
						$beyond = null === $beyond ? null : self::format_date( $beyond );
					}
					if ( null !== $beyond ) {
						$day['x'] = $beyond;
						$next     = $beyond;
					}
				}
			}
			$label = $status['open'] && ! empty( $status['label'] ) ? (string) $status['label'] : '';
			if ( '' !== $label ) {
				$day['l'] = $label;
			}
			if ( ! empty( $status['type'] ) ) {
				$day['y'] = sanitize_html_class( $status['type'] );
			}

			$text = self::status_message( $msg, $status['open'], $label, $names[ $i ], $next );
			/**
			 * Filters the "today" message.
			 *
			 * @param string $text     Message (plain text).
			 * @param array  $status   Today's status.
			 * @param string $today    Y-m-d.
			 * @param array  $settings Settings of the calendar.
			 */
			$final = (string) apply_filters( 'eigyo_calendar_status_text', $text, $status, $dates[ $i ], $settings );
			if ( $final !== $text ) {
				$day['t'] = $final;
			}
			if ( 0 === $i ) {
				$first_text = $final;
			}
			$days[] = $day;
		}

		return array(
			'first' => array(
				'status' => $statuses[0],
				'text'   => $first_text,
			),
			'data'  => array(
				'f' => $first,
				'n' => $names,
				'd' => $days,
			),
		);
	}

	/**
	 * Templates of the "today" message. Placeholders are %s or %1$s and %2$s.
	 *
	 * @return array<string, string>
	 */
	private static function status_templates() {
		return array(
			/* translators: 1: today's date, 2: kind of business day set by an add-on, for example "Morning only". */
			'openLabel'  => __( 'Today, %1$s: %2$s.', 'eigyo-calendar' ),
			/* translators: %s: today's date, for example "November 10 (Tue)". */
			'open'       => __( 'Today, %s, we are open.', 'eigyo-calendar' ),
			/* translators: %s: today's date. */
			'closed'     => __( 'Today, %s, we are closed.', 'eigyo-calendar' ),
			/* translators: 1: today's date, 2: date of the next business day. */
			'closedNext' => __( 'Today, %1$s, we are closed. Our next business day is %2$s.', 'eigyo-calendar' ),
		);
	}

	/**
	 * The "today" message of one day, before add-ons change it.
	 * assets/js/calendar.js builds the same text from the same templates.
	 *
	 * @param array       $msg   Templates from status_templates().
	 * @param bool        $open  Whether the day is a business day.
	 * @param string      $label Kind of business day ('' for none).
	 * @param string      $date  Formatted date.
	 * @param string|null $next  Formatted next business day (closed days only).
	 * @return string
	 */
	private static function status_message( array $msg, $open, $label, $date, $next ) {
		if ( $open ) {
			return '' !== $label ? sprintf( $msg['openLabel'], $date, $label ) : sprintf( $msg['open'], $date );
		}
		return null === $next ? sprintf( $msg['closed'], $date ) : sprintf( $msg['closedNext'], $date, $next );
	}

	/**
	 * Wraps the "today" text in its paragraph.
	 *
	 * @param array       $status   Today's status.
	 * @param string      $text     Message (already filtered).
	 * @param array|null  $data     Data of the next days for the script, or null.
	 * @param string|null $calendar Calendar ID the script may reload the data for, or null.
	 * @return string
	 */
	private static function status_html( array $status, $text, $data, $calendar ) {
		$classes = array( 'bdcal-status', $status['open'] ? 'is-open' : 'is-closed' );
		if ( ! empty( $status['type'] ) ) {
			$classes[] = 'is-type-' . sanitize_html_class( $status['type'] );
		}
		$attr = '';
		if ( null !== $data ) {
			$attr = ' data-bdcal-status="' . esc_attr( (string) wp_json_encode( $data, self::JSON_FLAGS ) ) . '"';
			if ( null !== $calendar ) {
				$attr .= ' data-bdcal-load="1"';
				$id    = self::calendar_id( $calendar );
				if ( '' !== $id ) {
					$attr .= ' data-bdcal-calendar="' . esc_attr( $id ) . '"';
				}
			}
		}
		return '<p class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $attr . '>' . esc_html( $text ) . '</p>';
	}

	/**
	 * Formats a Y-m-d date for display.
	 *
	 * @param string $ymd Date.
	 * @return string
	 */
	public static function format_date( $ymd ) {
		/* translators: Date format for the status text. PHP date format, see https://www.php.net/manual/datetime.format.php */
		$format = __( 'F j (D)', 'eigyo-calendar' );
		return wp_date( $format, strtotime( $ymd . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Full weekday names, 0 = Sunday (translated by WordPress core).
	 *
	 * @return string[]
	 */
	public static function weekday_names() {
		global $wp_locale;
		$names = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$names[ $i ] = $wp_locale->get_weekday( $i );
		}
		return $names;
	}

	/**
	 * One-letter weekday names, 0 = Sunday (translated by WordPress core).
	 *
	 * @return string[]
	 */
	public static function weekday_initials() {
		global $wp_locale;
		$names = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$names[ $i ] = $wp_locale->get_weekday_initial( $wp_locale->get_weekday( $i ) );
		}
		return $names;
	}

	/**
	 * Translated holiday name.
	 *
	 * @param string $key Holiday key from Holidays::for_year().
	 * @return string
	 */
	public static function holiday_name( $key ) {
		switch ( $key ) {
			case 'new_years_day':
				return __( 'New Year\'s Day', 'eigyo-calendar' );
			case 'coming_of_age_day':
				return __( 'Coming of Age Day', 'eigyo-calendar' );
			case 'national_foundation_day':
				return __( 'National Foundation Day', 'eigyo-calendar' );
			case 'emperors_birthday':
				return __( 'Emperor\'s Birthday', 'eigyo-calendar' );
			case 'vernal_equinox_day':
				return __( 'Vernal Equinox Day', 'eigyo-calendar' );
			case 'showa_day':
				return __( 'Showa Day', 'eigyo-calendar' );
			case 'constitution_day':
				return __( 'Constitution Memorial Day', 'eigyo-calendar' );
			case 'greenery_day':
				return __( 'Greenery Day', 'eigyo-calendar' );
			case 'childrens_day':
				return __( 'Children\'s Day', 'eigyo-calendar' );
			case 'marine_day':
				return __( 'Marine Day', 'eigyo-calendar' );
			case 'mountain_day':
				return __( 'Mountain Day', 'eigyo-calendar' );
			case 'respect_for_the_aged_day':
				return __( 'Respect for the Aged Day', 'eigyo-calendar' );
			case 'autumnal_equinox_day':
				return __( 'Autumnal Equinox Day', 'eigyo-calendar' );
			case 'health_and_sports_day':
				return __( 'Health and Sports Day', 'eigyo-calendar' );
			case 'sports_day':
				return __( 'Sports Day', 'eigyo-calendar' );
			case 'culture_day':
				return __( 'Culture Day', 'eigyo-calendar' );
			case 'labor_thanksgiving_day':
				return __( 'Labor Thanksgiving Day', 'eigyo-calendar' );
			case 'enthronement_day':
			case 'enthronement_ceremony_day':
			case 'citizens_holiday':
				return __( 'National Holiday', 'eigyo-calendar' );
			case 'substitute_holiday':
				return __( 'Substitute Holiday', 'eigyo-calendar' );
		}
		return (string) $key;
	}

	/**
	 * Allowed HTML for wp_kses() when printing the calendar.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		return array(
			'div'     => array(
				'class'               => true,
				'data-bdcal-start'    => true,
				'data-bdcal-months'   => true,
				'data-bdcal-load'     => true,
				'data-bdcal-calendar' => true,
				'data-bdcal-nav'      => true,
			),
			'p'       => array(
				'class'               => true,
				'data-bdcal-status'   => true,
				'data-bdcal-load'     => true,
				'data-bdcal-calendar' => true,
			),
			'table'   => array(
				'class'            => true,
				'data-bdcal-month' => true,
			),
			'caption' => array(),
			'thead'   => array(),
			'tbody'   => array(),
			'tr'      => array(),
			'th'      => array(
				'scope' => true,
				'abbr'  => true,
				'class' => true,
			),
			'td'      => array(
				'class'        => true,
				'aria-current' => true,
			),
			'span'    => array(
				'class'       => true,
				'aria-hidden' => true,
			),
			'ul'      => array( 'class' => true ),
			'li'      => array(),
		);
	}
}
