<?php
/**
 * HTML output for the calendar and the "today" status.
 *
 * The calendar is rendered on the server as plain HTML tables: no JavaScript,
 * no jQuery. Closed days carry a visible text mark and screen reader text,
 * so the meaning never depends on color alone.
 *
 * @package EigyoCalendar
 */

namespace TYStudio\EigyoCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Renders calendars.
 */
class Renderer {

	/**
	 * Calendar HTML.
	 *
	 * @param Rules $rules Rules.
	 * @param array $args  {
	 *     Optional.
	 *
	 *     @type int    $months             Number of months (1-3).
	 *     @type int    $week_start         0 = Sunday, 1 = Monday.
	 *     @type bool   $show_holiday_names Show holiday names.
	 *     @type string $today              Y-m-d; defaults to today in the site's time zone.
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
			),
			$args
		);
		$months   = max( 1, min( Settings::MAX_MONTHS, (int) $args['months'] ) );

		self::enqueue();

		list( $year, $month ) = array_map( 'intval', explode( '-', $args['today'] ) );

		$html = '<div class="bdcal">';
		for ( $i = 0; $i < $months; $i++ ) {
			$html .= self::month( $rules, $year, $month + $i, (int) $args['week_start'], (bool) $args['show_holiday_names'], $args['today'] );
		}
		$html .= self::legend( $rules );
		$html .= '</div>';
		return $html;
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
		$utc        = new \DateTimeZone( 'UTC' );
		$names      = self::weekday_names();
		$initials   = self::weekday_initials();
		/* translators: Calendar caption. PHP date format, see https://www.php.net/manual/datetime.format.php */
		$caption    = wp_date( __( 'F Y', 'eigyo-calendar' ), $first, $utc );

		$html  = '<table class="bdcal-month">';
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
	 * Enqueues the front-end stylesheet, and lets add-ons enqueue theirs.
	 */
	private static function enqueue() {
		wp_enqueue_style( 'bdcal-calendar' );

		/**
		 * Fires when a calendar or a status message is printed.
		 */
		do_action( 'eigyo_calendar_enqueue' );
	}

	/**
	 * "Open today" / "Closed today, next business day is ..." text.
	 *
	 * @param Rules       $rules Rules.
	 * @param string|null $today Y-m-d; defaults to today in the site's time zone.
	 * @return string
	 */
	public static function status( Rules $rules, $today = null ) {
		self::enqueue();

		$today  = $today ? $today : wp_date( 'Y-m-d' );
		$status = $rules->status( $today );

		if ( $status['open'] ) {
			if ( ! empty( $status['label'] ) ) {
				$text = sprintf(
					/* translators: 1: today's date, 2: kind of business day set by an add-on, for example "Morning only". */
					__( 'Today, %1$s: %2$s.', 'eigyo-calendar' ),
					self::format_date( $today ),
					$status['label']
				);
			} else {
				$text = sprintf(
					/* translators: %s: today's date, for example "November 10 (Tue)". */
					__( 'Today, %s, we are open.', 'eigyo-calendar' ),
					self::format_date( $today )
				);
			}
			return self::status_html( true, $text, $status, $today, $rules );
		}

		$next = $rules->next_open_day( $today );
		if ( null === $next ) {
			$text = sprintf(
				/* translators: %s: today's date. */
				__( 'Today, %s, we are closed.', 'eigyo-calendar' ),
				self::format_date( $today )
			);
		} else {
			$text = sprintf(
				/* translators: 1: today's date, 2: date of the next business day. */
				__( 'Today, %1$s, we are closed. Our next business day is %2$s.', 'eigyo-calendar' ),
				self::format_date( $today ),
				self::format_date( $next )
			);
		}
		return self::status_html( false, $text, $status, $today, $rules );
	}

	/**
	 * Wraps the "today" text in its paragraph.
	 *
	 * @param bool   $open   Whether today is a business day.
	 * @param string $text   Message.
	 * @param array  $status Today's status.
	 * @param string $today  Y-m-d.
	 * @param Rules  $rules  Rules.
	 * @return string
	 */
	private static function status_html( $open, $text, array $status, $today, Rules $rules ) {
		/**
		 * Filters the "today" message.
		 *
		 * @param string $text     Message (plain text).
		 * @param array  $status   Today's status.
		 * @param string $today    Y-m-d.
		 * @param array  $settings Settings of the calendar.
		 */
		$text    = (string) apply_filters( 'eigyo_calendar_status_text', $text, $status, $today, $rules->settings() );
		$classes = array( 'bdcal-status', $open ? 'is-open' : 'is-closed' );
		if ( ! empty( $status['type'] ) ) {
			$classes[] = 'is-type-' . sanitize_html_class( $status['type'] );
		}
		return '<p class="' . esc_attr( implode( ' ', $classes ) ) . '">' . esc_html( $text ) . '</p>';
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
			'div'     => array( 'class' => true ),
			'p'       => array( 'class' => true ),
			'table'   => array( 'class' => true ),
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
