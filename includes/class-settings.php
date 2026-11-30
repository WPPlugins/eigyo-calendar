<?php
/**
 * Settings: storage, sanitizing and the admin screen.
 *
 * @package EigyoCalendar
 */

namespace TYStudio\EigyoCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings.
 */
class Settings {

	const OPTION     = 'bdcal_settings';
	const GROUP      = 'bdcal_settings_group';
	const PAGE       = 'eigyo-calendar';
	const MAX_MONTHS = 3;

	/** Months the date picker of the settings screen can go forward and back. */
	const PICKER_MONTHS_AHEAD = 24;
	const PICKER_MONTHS_BACK  = 12;

	/** Handle of the settings screen script. */
	const ADMIN_SCRIPT = 'bdcal-admin';

	/** Filter through which other plugins tell the date picker about days they close or open. */
	const PICKER_DAYS_FILTER = 'eigyo_calendar_picker_days';

	/** Most entries taken from that filter, and longest range (days) of one entry. */
	const PICKER_DAYS_MAX  = 500;
	const PICKER_DAYS_SPAN = 400;

	/** Page about the paid add-on (screenshots, prices, free trial). Only a link; nothing is requested from it. */
	const PRO_URL = 'https://tystudio-jp.github.io/eigyo-calendar/';

	/**
	 * Hook suffix of the settings page.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Whether the data for the settings screen script was added.
	 *
	 * @var bool
	 */
	private static $admin_data_added = false;

	/**
	 * Default values (rules + display).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array_merge(
			Rules::defaults(),
			array(
				'week_start'         => 0,
				'months'             => 2,
				'show_holiday_names' => true,
				// Previous / next month buttons, unless a block, shortcode or widget sets its own value.
				'nav'                => true,
				// Hex colors; '' = the default of assets/css/calendar.css.
				'colors'             => Colors::empty_values(),
			)
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved    = get_option( self::OPTION, array() );
		$settings = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		// Settings saved before 0.2.0 have no colors.
		$settings['colors'] = array_merge( Colors::empty_values(), is_array( $settings['colors'] ) ? $settings['colors'] : array() );
		return $settings;
	}

	/**
	 * Rules object built from the current settings.
	 *
	 * @param array $context Where the calendar is shown: shortcode attributes,
	 *                       block attributes or widget settings. Passed to add-ons.
	 * @return Rules
	 */
	public static function rules( array $context = array() ) {
		/**
		 * Filters the settings a calendar is built from.
		 *
		 * @param array $settings Saved settings merged with defaults.
		 * @param array $context  Shortcode attributes, block attributes or widget settings.
		 */
		$settings = apply_filters( 'eigyo_calendar_settings', self::get(), $context );
		return new Rules( is_array( $settings ) ? $settings : self::get() );
	}

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BDCAL_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Registers the option.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitizes the submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = self::defaults();

		$clean['closed_weekdays'] = array();
		if ( isset( $input['closed_weekdays'] ) && is_array( $input['closed_weekdays'] ) ) {
			foreach ( $input['closed_weekdays'] as $day ) {
				$day = absint( $day );
				if ( $day <= 6 ) {
					$clean['closed_weekdays'][] = $day;
				}
			}
			$clean['closed_weekdays'] = array_values( array_unique( $clean['closed_weekdays'] ) );
			sort( $clean['closed_weekdays'] );
		}

		$clean['closed_nth'] = array();
		if ( isset( $input['closed_nth'] ) && is_array( $input['closed_nth'] ) ) {
			foreach ( $input['closed_nth'] as $pair ) {
				// The form sends "2:3"; already-sanitized data (core may sanitize twice) is array( 2, 3 ).
				if ( is_array( $pair ) && 2 === count( $pair ) ) {
					$pair = implode( ':', array_map( 'intval', array_values( $pair ) ) );
				}
				if ( ! is_string( $pair ) || ! preg_match( '/^(-1|[1-5]):([0-6])$/', $pair, $m ) ) {
					continue;
				}
				$clean['closed_nth'][ $pair ] = array( (int) $m[1], (int) $m[2] );
			}
			$clean['closed_nth'] = array_values( $clean['closed_nth'] );
		}

		$clean['holidays_closed']    = ! empty( $input['holidays_closed'] );
		$clean['show_holiday_names'] = ! empty( $input['show_holiday_names'] );
		// The form sends a hidden "0" before the checkbox, so a missing key (data saved by code,
		// a backup from before 0.2.0, the rule fields of an add-on) keeps the default.
		$clean['nav'] = isset( $input['nav'] ) ? ! empty( $input['nav'] ) : true;
		$clean['week_start']         = ( isset( $input['week_start'] ) && 1 === absint( $input['week_start'] ) ) ? 1 : 0;
		$months                      = isset( $input['months'] ) ? absint( $input['months'] ) : 2;
		$clean['months']             = max( 1, min( self::MAX_MONTHS, $months ) );

		$invalid = array();
		foreach ( array( 'closed_dates', 'open_dates' ) as $key ) {
			$raw = isset( $input[ $key ] ) ? $input[ $key ] : '';
			if ( is_array( $raw ) ) {
				// Already a list (for example when saved by code instead of the form).
				$raw = implode( "\n", array_map( 'strval', $raw ) );
			}
			$parsed        = self::parse_dates( (string) $raw );
			$clean[ $key ] = $parsed['dates'];
			$invalid       = array_merge( $invalid, $parsed['invalid'] );
		}

		$clean['colors'] = Colors::sanitize( isset( $input['colors'] ) ? $input['colors'] : array(), ! empty( $input['colors_reset'] ) );
		$issues          = Colors::contrast_issues( $clean['colors'] );
		if ( $issues && function_exists( 'add_settings_error' ) && ! self::has_settings_error( 'bdcal_low_contrast' ) ) {
			add_settings_error(
				self::OPTION,
				'bdcal_low_contrast',
				self::contrast_message( $issues ),
				'warning'
			);
		}

		// add_settings_error() exists only in the admin; sanitizing may also run elsewhere.
		if ( $invalid && function_exists( 'add_settings_error' ) ) {
			add_settings_error(
				self::OPTION,
				'bdcal_invalid_dates',
				sprintf(
					/* translators: %s: list of lines that could not be read as dates. */
					__( 'These lines were ignored because they are not valid dates (use YYYY-MM-DD): %s', 'eigyo-calendar' ),
					implode( ', ', array_map( 'sanitize_text_field', array_slice( $invalid, 0, 10 ) ) )
				),
				'warning'
			);
		}

		return $clean;
	}

	/**
	 * Whether a settings error with this code was already added (core may sanitize twice).
	 *
	 * @param string $code Error code.
	 * @return bool
	 */
	private static function has_settings_error( $code ) {
		if ( ! function_exists( 'get_settings_errors' ) ) {
			return false;
		}
		foreach ( (array) get_settings_errors( self::OPTION ) as $error ) {
			if ( isset( $error['code'] ) && $code === $error['code'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Warning shown when some calendar text is hard to read on a background it can appear on.
	 *
	 * @param array $issues From Colors::contrast_issues().
	 * @return string '' when there is nothing to warn about.
	 */
	public static function contrast_message( array $issues ) {
		if ( ! $issues ) {
			return '';
		}
		$texts  = self::contrast_texts();
		$groups = array(); // One item per text color, with each background it is hard to read on.
		foreach ( $issues as $issue ) {
			$groups[ $issue['text'] ][] = sprintf( $texts['pair'], $texts['backgrounds'][ $issue['background'] ], Colors::format_ratio( $issue['ratio'] ) );
		}
		$items = array();
		foreach ( $groups as $text => $pairs ) {
			$items[] = sprintf( $texts['item'], $texts['texts'][ $text ], implode( $texts['separator'], $pairs ) );
		}
		return sprintf( $texts['message'], implode( $texts['groups'], $items ) );
	}

	/**
	 * Words of the contrast warning (also used by assets/js/admin.js).
	 *
	 * @return array{message: string, item: string, pair: string, separator: string, groups: string, texts: array<string, string>, backgrounds: array<string, string>}
	 */
	private static function contrast_texts() {
		return array(
			/* translators: %s: list of text colors that are hard to read, for example "Saturday text (2.42:1 on a white background, 2.12:1 on the closed day background)". */
			'message'     => __( 'Some text may be hard to read: %s. A contrast ratio of at least 4.5:1 is recommended. You can still save these colors.', 'eigyo-calendar' ),
			/* translators: 1: text color, for example "Saturday text", 2: list of backgrounds with their contrast ratio, for example "2.42:1 on a white background, 2.12:1 on the closed day background". */
			'item'        => __( '%1$s (%2$s)', 'eigyo-calendar' ),
			/* translators: 1: background, for example "a white background", 2: contrast ratio, for example "2.42". */
			'pair'        => __( '%2$s:1 on %1$s', 'eigyo-calendar' ),
			/* translators: Separator between the items of a list. */
			'separator'   => _x( ', ', 'list separator', 'eigyo-calendar' ),
			/* translators: Separator between groups of a list whose items already contain the normal list separator. */
			'groups'      => _x( '; ', 'separator between groups of a list', 'eigyo-calendar' ),
			'texts'       => array(
				'closed_color' => __( 'closed day text', 'eigyo-calendar' ),
				'sun_color'    => __( 'Sunday and holiday text', 'eigyo-calendar' ),
				'sat_color'    => __( 'Saturday text', 'eigyo-calendar' ),
			),
			'backgrounds' => array(
				'white'     => __( 'a white background', 'eigyo-calendar' ),
				'closed_bg' => __( 'the closed day background', 'eigyo-calendar' ),
				'header_bg' => __( 'the weekday row background', 'eigyo-calendar' ),
			),
		);
	}

	/**
	 * Names of the color settings.
	 *
	 * @return array<string, string>
	 */
	private static function color_labels() {
		return array(
			'closed_bg'    => __( 'Closed day background', 'eigyo-calendar' ),
			'closed_color' => __( 'Closed day text', 'eigyo-calendar' ),
			'today_ring'   => __( 'Outline of today', 'eigyo-calendar' ),
			'sun_color'    => __( 'Sundays and holidays', 'eigyo-calendar' ),
			'sat_color'    => __( 'Saturdays', 'eigyo-calendar' ),
			'border'       => __( 'Grid lines', 'eigyo-calendar' ),
			'header_bg'    => __( 'Weekday row background', 'eigyo-calendar' ),
		);
	}

	/**
	 * Parses one date per line. Accepts 2026-12-29, 2026/12/29 and 2026/1/3.
	 *
	 * @param string $raw Textarea value.
	 * @return array{dates: string[], invalid: string[]}
	 */
	public static function parse_dates( $raw ) {
		$dates   = array();
		$invalid = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $line, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				$dates[] = sprintf( '%04d-%02d-%02d', $m[1], $m[2], $m[3] );
			} else {
				$invalid[] = $line;
			}
		}
		$dates = array_values( array_unique( $dates ) );
		sort( $dates );
		return array(
			'dates'   => $dates,
			'invalid' => $invalid,
		);
	}

	/**
	 * Adds the settings page under Settings.
	 */
	public static function add_page() {
		self::$hook_suffix = (string) add_options_page(
			__( 'Eigyo Calendar', 'eigyo-calendar' ),
			__( 'Eigyo Calendar', 'eigyo-calendar' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Loads CSS on the settings page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue( $hook_suffix ) {
		// Registered on every admin page: render_rule_fields() enqueues it, also on add-on screens.
		wp_register_script( self::ADMIN_SCRIPT, BDCAL_URL . 'assets/js/admin.js', array(), BDCAL_VERSION, array( 'in_footer' => true ) );
		if ( $hook_suffix !== self::$hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'bdcal-calendar' );
		wp_enqueue_style( 'bdcal-admin', BDCAL_URL . 'assets/css/admin.css', array(), BDCAL_VERSION );
		self::enqueue_admin_script();
	}

	/**
	 * Enqueues the settings screen script (date picker, colors) with its data, once.
	 */
	private static function enqueue_admin_script() {
		if ( ! wp_script_is( self::ADMIN_SCRIPT, 'registered' ) ) {
			wp_register_script( self::ADMIN_SCRIPT, BDCAL_URL . 'assets/js/admin.js', array(), BDCAL_VERSION, array( 'in_footer' => true ) );
		}
		wp_enqueue_script( self::ADMIN_SCRIPT );
		if ( self::$admin_data_added ) {
			return;
		}
		self::$admin_data_added = true;
		wp_add_inline_script( self::ADMIN_SCRIPT, self::admin_inline_script(), 'before' );
	}

	/**
	 * The inline script that hands admin_data() to assets/js/admin.js.
	 *
	 * @return string
	 */
	public static function admin_inline_script() {
		return 'window.bdcalAdminData = ' . wp_json_encode( self::admin_data(), Renderer::JSON_FLAGS ) . ';';
	}

	/**
	 * Data for the settings screen script.
	 *
	 * @return array
	 */
	public static function admin_data() {
		$today    = wp_date( 'Y-m-d' );
		$year     = (int) substr( $today, 0, 4 );
		$holidays = array();
		for ( $y = $year - 1; $y <= $year + 3; $y++ ) {
			foreach ( Holidays::for_year( $y ) as $ymd => $key ) {
				$holidays[ $ymd ] = Renderer::holiday_name( $key );
			}
		}
		$colors = array();
		foreach ( Colors::PROPERTIES as $key => $property ) {
			$colors[ $key ] = array(
				'var'     => $property[0],
				'default' => $property[1],
			);
		}
		global $wp_locale;
		$months = array();
		$abbrev = array();
		for ( $m = 1; $m <= 12; $m++ ) {
			$months[] = $wp_locale->get_month( $m );
			$abbrev[] = $wp_locale->get_month_abbrev( $wp_locale->get_month( $m ) );
		}
		$weekdays = Renderer::weekday_names();
		return array(
			'today'       => $today,
			'min'         => self::add_months( substr( $today, 0, 7 ), -self::PICKER_MONTHS_BACK ),
			'max'         => self::add_months( substr( $today, 0, 7 ), self::PICKER_MONTHS_AHEAD ),
			'weekStart'   => (int) self::get()['week_start'],
			'initials'    => array_values( Renderer::weekday_initials() ),
			'holidays'    => $holidays,
			'colors'      => $colors,
			'minContrast' => Colors::MIN_CONTRAST,
			'pairs'       => Colors::PAIRS,
			'white'       => Colors::WHITE,
			// For dates written like the rest of the plugin (Renderer::format_date(), Renderer::month_caption()).
			'locale'      => array(
				'months'        => $months,
				'monthsShort'   => $abbrev,
				'weekdays'      => array_values( $weekdays ),
				'weekdaysShort' => array_values(
					array_map(
						function ( $name ) use ( $wp_locale ) {
							return $wp_locale->get_weekday_abbrev( $name );
						},
						$weekdays
					)
				),
				/* translators: Date format for the status text. PHP date format, see https://www.php.net/manual/datetime.format.php */
				'date'          => __( 'F j (D)', 'eigyo-calendar' ),
				/* translators: Calendar caption. PHP date format, see https://www.php.net/manual/datetime.format.php */
				'month'         => __( 'F Y', 'eigyo-calendar' ),
			),
			'msg'         => array(
				'prev'           => __( 'Previous month', 'eigyo-calendar' ),
				'next'           => __( 'Next month', 'eigyo-calendar' ),
				'open'           => __( 'Business day', 'eigyo-calendar' ),
				'closed'         => __( 'Regular closing day', 'eigyo-calendar' ),
				'closedHoliday'  => __( 'Closed for the national holiday', 'eigyo-calendar' ),
				/* translators: %s: name given by another plugin, for example "New Year holidays". */
				'closedOther'    => __( 'Closed (%s)', 'eigyo-calendar' ),
				/* translators: %s: name given by another plugin. */
				'openOther'      => __( 'Business day (%s)', 'eigyo-calendar' ),
				'specialClosed'  => __( 'Special closing day', 'eigyo-calendar' ),
				'specialOpen'    => __( 'Special business day', 'eigyo-calendar' ),
				/* translators: Mark in a closed day's cell. Keep it very short (1-3 letters): the cells are narrow. */
				'markClosed'     => _x( 'Off', 'calendar cell mark', 'eigyo-calendar' ),
				/* translators: Mark for a special closing day in the date picker of the settings screen. Shown in a small cell, explained by a legend under the grid. */
				'markSpClosed'   => _x( 'Sp. off', 'date picker mark', 'eigyo-calendar' ),
				/* translators: Mark for a special business day in the date picker of the settings screen. Shown in a small cell, explained by a legend under the grid. */
				'markSpOpen'     => _x( 'Sp. open', 'date picker mark', 'eigyo-calendar' ),
				/* translators: 1: date, for example "December 29 (Tue)", 2: kind of day, for example "Special closing day". */
				'day'            => __( '%1$s: %2$s', 'eigyo-calendar' ),
				/* translators: 1: date, 2: name of the national holiday. */
				'holiday'        => __( '%1$s (%2$s)', 'eigyo-calendar' ),
				/* translators: 1: date, 2: kind of day, for example "Special closing day". */
				'changed'        => __( '%1$s is now: %2$s.', 'eigyo-calendar' ),
				'contrast'       => self::contrast_texts(),
			),
		);
	}

	/**
	 * Days that other plugins close or open, for the date picker of one set of rule fields.
	 *
	 * @param array  $s         Settings shown in the fields.
	 * @param string $name      Base of the field names.
	 * @param string $id_prefix Prefix of the element IDs.
	 * @return array<int, array{s: string, e: string, c: int, l: string}> s/e: first and last date,
	 *               c: 1 = closed, 0 = open, l: name.
	 */
	public static function picker_days( array $s, $name, $id_prefix ) {
		/**
		 * Filters the days that another plugin closes (or opens) on top of the rules of these
		 * fields, so that the date picker of the settings screen shows them and clicking such
		 * a day makes the right kind of special day: a day closed by an entry becomes a special
		 * business day, a day opened by one becomes a special closing day.
		 *
		 * Called once for each set of rule fields (Settings::render_rule_fields()), also on
		 * add-on screens; use $context to tell them apart. Entries are checked in order and the
		 * last one that covers a date wins. Special days typed in the fields still come first.
		 *
		 * @since 0.2.0
		 *
		 * @param array $days    List of entries, each an array:
		 *                       'start'  (string, required) First date, Y-m-d.
		 *                       'end'    (string)           Last date, Y-m-d; default 'start'. At most 400 days.
		 *                       'closed' (bool)             true (default) = closed, false = open. Use a
		 *                                                   real boolean: of the strings, only 'false', '0'
		 *                                                   and '' mean open ('no' or 'off' mean closed).
		 *                       'label'  (string)           Short name, for example "New Year holidays".
		 * @param array $context 'name' (base of the field names, for example "bdcal_settings"),
		 *                       'id_prefix' (prefix of the element IDs) and 'settings' (the rules shown).
		 */
		$raw  = apply_filters(
			'eigyo_calendar_picker_days', // Same as self::PICKER_DAYS_FILTER (a literal, so code scanners find the hook).
			array(),
			array(
				'name'      => (string) $name,
				'id_prefix' => (string) $id_prefix,
				'settings'  => $s,
			)
		);
		$days = array();
		foreach ( is_array( $raw ) ? $raw : array() as $entry ) {
			if ( count( $days ) >= self::PICKER_DAYS_MAX ) {
				break;
			}
			if ( ! is_array( $entry ) || ! isset( $entry['start'] ) ) {
				continue;
			}
			$start = self::valid_date( $entry['start'] );
			$end   = isset( $entry['end'] ) && '' !== $entry['end'] ? self::valid_date( $entry['end'] ) : $start;
			if ( '' === $start || '' === $end ) {
				continue;
			}
			if ( $end < $start ) {
				list( $start, $end ) = array( $end, $start );
			}
			if ( ( strtotime( $end . ' 00:00:00 UTC' ) - strtotime( $start . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS >= self::PICKER_DAYS_SPAN ) {
				continue;
			}
			$label  = isset( $entry['label'] ) && is_scalar( $entry['label'] ) ? sanitize_text_field( (string) $entry['label'] ) : '';
			$days[] = array(
				's' => $start,
				'e' => $end,
				'c' => self::closed_value( $entry ) ? 1 : 0,
				'l' => function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 80 ) : substr( $label, 0, 80 ),
			);
		}
		return $days;
	}

	/**
	 * Whether a picker_days() entry closes its days: a real boolean, or the strings 'false' / '0'
	 * (as an option or a form value may give them) for false. Missing means closed.
	 *
	 * @param array $entry Entry.
	 * @return bool
	 */
	private static function closed_value( array $entry ) {
		if ( ! isset( $entry['closed'] ) ) {
			return true;
		}
		if ( is_string( $entry['closed'] ) ) {
			return ! in_array( strtolower( trim( $entry['closed'] ) ), array( 'false', '0', '' ), true );
		}
		return (bool) $entry['closed'];
	}

	/**
	 * A Y-m-d date that exists, or ''.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Month $n months after $ym.
	 *
	 * @param string $ym Y-m.
	 * @param int    $n  Months.
	 * @return string
	 */
	private static function add_months( $ym, $n ) {
		list( $y, $m ) = array_map( 'intval', explode( '-', $ym ) );
		return gmdate( 'Y-m', gmmktime( 12, 0, 0, $m + $n, 1, $y ) );
	}

	/**
	 * Adds a "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'eigyo-calendar' ) . '</a>' );
		return $links;
	}

	/**
	 * Table rows for the closing-day rules. Also used by add-ons for extra calendars.
	 *
	 * @param array  $s         Settings (see defaults()).
	 * @param string $name      Base of the field names, for example "bdcal_settings".
	 * @param string $id_prefix Prefix of the element IDs.
	 */
	public static function render_rule_fields( array $s, $name, $id_prefix = 'bdcal' ) {
		$s        = array_merge( self::defaults(), $s );
		$weekdays = Renderer::weekday_names();
		$nths     = array(
			1           => __( '1st', 'eigyo-calendar' ),
			2           => __( '2nd', 'eigyo-calendar' ),
			3           => __( '3rd', 'eigyo-calendar' ),
			4           => __( '4th', 'eigyo-calendar' ),
			5           => __( '5th', 'eigyo-calendar' ),
			Rules::LAST => __( 'Last', 'eigyo-calendar' ),
		);
		self::enqueue_admin_script();
		$nth_on   = array();
		foreach ( (array) $s['closed_nth'] as $pair ) {
			$nth_on[ $pair[0] . ':' . $pair[1] ] = true;
		}
		?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Regular closing days', 'eigyo-calendar' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Regular closing days', 'eigyo-calendar' ); ?></legend>
						<?php foreach ( $weekdays as $i => $label ) : ?>
							<label class="bdcal-inline">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[closed_weekdays][]" value="<?php echo esc_attr( (string) $i ); ?>" <?php checked( in_array( $i, $s['closed_weekdays'], true ) ); ?>>
								<?php echo esc_html( $label ); ?>
							</label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Closed every week on these days.', 'eigyo-calendar' ); ?></p>
					</fieldset>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Closed on specific weeks', 'eigyo-calendar' ); ?></th>
				<td>
					<table class="bdcal-nth-grid">
						<caption class="screen-reader-text"><?php esc_html_e( 'Closed on specific weeks', 'eigyo-calendar' ); ?></caption>
						<thead>
							<tr>
								<td></td>
								<?php foreach ( $weekdays as $label ) : ?>
									<th scope="col"><?php echo esc_html( $label ); ?></th>
								<?php endforeach; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $nths as $n => $n_label ) : ?>
								<tr>
									<th scope="row"><?php echo esc_html( $n_label ); ?></th>
									<?php foreach ( $weekdays as $w => $w_label ) : ?>
										<?php $key = $n . ':' . $w; ?>
										<td>
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[closed_nth][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( isset( $nth_on[ $key ] ) ); ?> aria-label="<?php echo esc_attr( $n_label . ' ' . $w_label ); ?>">
										</td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p class="description"><?php esc_html_e( 'For example, check "2nd" and "4th" under Wednesday to close on the 2nd and 4th Wednesday of each month.', 'eigyo-calendar' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'National holidays', 'eigyo-calendar' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[holidays_closed]" value="1" <?php checked( $s['holidays_closed'] ); ?>>
						<?php esc_html_e( 'Closed on Japanese national holidays', 'eigyo-calendar' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Holidays are calculated automatically from the Japanese holiday law, including substitute holidays.', 'eigyo-calendar' ); ?></p>
				</td>
			</tr>

			<?php // Shown by assets/js/admin.js. It reads and writes the two lists below, which stay the saved data. ?>
			<tr class="bdcal-picker-row" hidden>
				<th scope="row"><span id="<?php echo esc_attr( $id_prefix ); ?>-picker-title"><?php esc_html_e( 'Pick special days', 'eigyo-calendar' ); ?></span></th>
				<td>
					<div class="bdcal-picker" role="group" aria-labelledby="<?php echo esc_attr( $id_prefix ); ?>-picker-title" aria-describedby="<?php echo esc_attr( $id_prefix ); ?>-picker-help" data-bdcal-picker="<?php echo esc_attr( $name ); ?>" data-closed="<?php echo esc_attr( $id_prefix ); ?>-closed-dates" data-open="<?php echo esc_attr( $id_prefix ); ?>-open-dates" data-bdcal-days="<?php echo esc_attr( (string) wp_json_encode( self::picker_days( $s, $name, $id_prefix ), Renderer::JSON_FLAGS ) ); ?>"></div>
					<p class="description" id="<?php echo esc_attr( $id_prefix ); ?>-picker-help"><?php esc_html_e( 'Click a day (or press Enter) to make it a special closing day. On a day you are normally closed, it becomes a special business day. Click again to undo. Use the arrow keys to move between days, Home and End for the start and end of the week. The lists below change with it; press "Save Changes" to keep them.', 'eigyo-calendar' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $id_prefix ); ?>-closed-dates"><?php esc_html_e( 'Special closing days', 'eigyo-calendar' ); ?></label></th>
				<td>
					<textarea id="<?php echo esc_attr( $id_prefix ); ?>-closed-dates" class="bdcal-dates" name="<?php echo esc_attr( $name ); ?>[closed_dates]" rows="6" aria-describedby="<?php echo esc_attr( $id_prefix ); ?>-closed-dates-desc"><?php echo esc_textarea( implode( "\n", $s['closed_dates'] ) ); ?></textarea>
					<p class="description" id="<?php echo esc_attr( $id_prefix ); ?>-closed-dates-desc"><?php esc_html_e( 'One date per line, for example 2026-12-29.', 'eigyo-calendar' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $id_prefix ); ?>-open-dates"><?php esc_html_e( 'Special business days', 'eigyo-calendar' ); ?></label></th>
				<td>
					<textarea id="<?php echo esc_attr( $id_prefix ); ?>-open-dates" class="bdcal-dates" name="<?php echo esc_attr( $name ); ?>[open_dates]" rows="4" aria-describedby="<?php echo esc_attr( $id_prefix ); ?>-open-dates-desc"><?php echo esc_textarea( implode( "\n", $s['open_dates'] ) ); ?></textarea>
					<p class="description" id="<?php echo esc_attr( $id_prefix ); ?>-open-dates-desc"><?php esc_html_e( 'Open on these dates even if they would normally be closed. One date per line.', 'eigyo-calendar' ); ?></p>
				</td>
			</tr>
		<?php
	}

	/**
	 * Renders the settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s        = self::get();
		$name     = self::OPTION;
		$weekdays = Renderer::weekday_names();
		?>
		<div class="wrap bdcal-admin">
			<h1><?php esc_html_e( 'Eigyo Calendar', 'eigyo-calendar' ); ?></h1>
			<?php // Notices for the settings form are printed by core (options-head.php) on pages under Settings. ?>
			<?php Importer::render_notice(); ?>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<table class="form-table" role="presentation">
					<?php self::render_rule_fields( $s, $name ); ?>

					<tr>
						<th scope="row"><label for="bdcal-week-start"><?php esc_html_e( 'Week starts on', 'eigyo-calendar' ); ?></label></th>
						<td>
							<select id="bdcal-week-start" name="<?php echo esc_attr( $name ); ?>[week_start]">
								<option value="0" <?php selected( 0, $s['week_start'] ); ?>><?php echo esc_html( $weekdays[0] ); ?></option>
								<option value="1" <?php selected( 1, $s['week_start'] ); ?>><?php echo esc_html( $weekdays[1] ); ?></option>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="bdcal-months"><?php esc_html_e( 'Months to show', 'eigyo-calendar' ); ?></label></th>
						<td>
							<select id="bdcal-months" name="<?php echo esc_attr( $name ); ?>[months]">
								<?php for ( $i = 1; $i <= self::MAX_MONTHS; $i++ ) : ?>
									<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( $i, $s['months'] ); ?>><?php echo esc_html( (string) $i ); ?></option>
								<?php endfor; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Default for the shortcode and the widget. The block has its own setting.', 'eigyo-calendar' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Previous and next month buttons', 'eigyo-calendar' ); ?></th>
						<td>
							<input type="hidden" name="<?php echo esc_attr( $name ); ?>[nav]" value="0">
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[nav]" value="1" aria-describedby="bdcal-nav-desc" <?php checked( $s['nav'] ); ?>>
								<?php esc_html_e( 'Show previous and next month buttons', 'eigyo-calendar' ); ?>
							</label>
							<p class="description" id="bdcal-nav-desc"><?php esc_html_e( 'For every calendar on the site, unless a block, a widget or the shortcode (nav="1" or nav="0") sets its own value.', 'eigyo-calendar' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Holiday names', 'eigyo-calendar' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_holiday_names]" value="1" <?php checked( $s['show_holiday_names'] ); ?>>
								<?php esc_html_e( 'Show holiday names in the calendar', 'eigyo-calendar' ); ?>
							</label>
						</td>
					</tr>

					<?php self::render_color_fields( $s, $name ); ?>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'How to display', 'eigyo-calendar' ); ?></h2>
			<ul class="bdcal-howto">
				<li><?php esc_html_e( 'Block editor: add the "Eigyo Calendar" or "Eigyo Status" block.', 'eigyo-calendar' ); ?></li>
				<li>
					<?php esc_html_e( 'Shortcode (calendar):', 'eigyo-calendar' ); ?>
					<code>[eigyo_calendar]</code> <code>[eigyo_calendar months="1"]</code> <code>[eigyo_calendar nav="0"]</code>
				</li>
				<li>
					<?php esc_html_e( 'Shortcode (today\'s status):', 'eigyo-calendar' ); ?>
					<code>[eigyo_status]</code>
				</li>
				<li><?php esc_html_e( 'Widget: "Eigyo Calendar" in Appearance > Widgets.', 'eigyo-calendar' ); ?></li>
			</ul>

			<h2><?php esc_html_e( 'Preview', 'eigyo-calendar' ); ?></h2>
			<div class="bdcal-preview">
				<?php
				$rules = self::rules();
				echo wp_kses( Renderer::status( $rules, null, '' ), Renderer::allowed_html() );
				echo wp_kses(
					Renderer::calendar(
						$rules,
						array(
							'calendar' => '',
							'nav'      => (bool) $s['nav'],
						)
					),
					Renderer::allowed_html()
				);
				?>
			</div>

			<?php Importer::render_section(); ?>

			<?php self::render_pro_section(); ?>
		</div>
		<?php
	}

	/**
	 * Color inputs of the calendar.
	 *
	 * @param array  $s    Settings.
	 * @param string $name Base of the field names.
	 */
	private static function render_color_fields( array $s, $name ) {
		$labels    = self::color_labels();
		$effective = Colors::effective( $s['colors'] );
		$warning   = self::contrast_message( Colors::contrast_issues( $s['colors'] ) );
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Colors', 'eigyo-calendar' ); ?></th>
			<td>
				<fieldset class="bdcal-colors">
					<legend class="screen-reader-text"><?php esc_html_e( 'Colors', 'eigyo-calendar' ); ?></legend>
					<?php foreach ( array_keys( Colors::PROPERTIES ) as $key ) : ?>
						<?php
						$id          = 'bdcal-color-' . str_replace( '_', '-', $key );
						$reset_label = sprintf(
							/* translators: %s: name of a color setting, for example "Closed day background". */
							__( 'Reset to default: %s', 'eigyo-calendar' ),
							$labels[ $key ]
						);
						?>
						<div class="bdcal-color">
							<input type="color" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>[colors][<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $effective[ $key ] ); ?>" data-bdcal-color="<?php echo esc_attr( $key ); ?>">
							<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $labels[ $key ] ); ?></label>
							<button type="button" class="button-link bdcal-color-reset" data-bdcal-reset="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $reset_label ); ?>" hidden><?php esc_html_e( 'Reset to default', 'eigyo-calendar' ); ?></button>
						</div>
					<?php endforeach; ?>
				</fieldset>
				<div class="bdcal-contrast" role="status">
					<?php if ( '' !== $warning ) : ?>
						<p class="bdcal-contrast-warning"><?php echo esc_html( $warning ); ?></p>
					<?php endif; ?>
				</div>
				<p>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[colors_reset]" value="1" data-bdcal-colors-reset>
						<?php esc_html_e( 'Go back to the default colors when I save', 'eigyo-calendar' ); ?>
					</label>
				</p>
				<p class="description"><?php esc_html_e( 'The preview below shows the colors as you change them. Colors written in Additional CSS, such as .bdcal { --bdcal-closed-bg: #fff4e5; }, take priority over these.', 'eigyo-calendar' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * A short note about the paid add-on, at the bottom of the page.
	 * Hidden once the add-on is active.
	 */
	private static function render_pro_section() {
		if ( defined( 'ECPRO_VERSION' ) ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Eigyo Calendar Pro', 'eigyo-calendar' ); ?></h2>
		<div class="bdcal-pro-note">
			<div>
				<p><?php esc_html_e( 'A paid add-on for shops that need a little more:', 'eigyo-calendar' ); ?></p>
				<ul class="bdcal-howto">
					<li><?php esc_html_e( 'Business day types such as "Morning only" or "Short hours", each in its own color.', 'eigyo-calendar' ); ?></li>
					<li><?php esc_html_e( 'Business hours with a lunch break and last order, and an "Open now" line that stays right on cached pages.', 'eigyo-calendar' ); ?></li>
					<li><?php esc_html_e( 'Opening hours and closing days written for Google as structured data.', 'eigyo-calendar' ); ?></li>
					<li><?php esc_html_e( 'Long breaks such as the New Year holidays, repeated every year.', 'eigyo-calendar' ); ?></li>
					<li><?php esc_html_e( 'A notice bar at the top of the site before a closing day, with the day you reopen.', 'eigyo-calendar' ); ?></li>
					<li><?php esc_html_e( 'Separate calendars for each shop or department.', 'eigyo-calendar' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'You can try it free for 14 days, without a card.', 'eigyo-calendar' ); ?></p>
				<p>
					<a href="<?php echo esc_url( self::PRO_URL ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'See screenshots, prices and the free trial (in Japanese, opens in a new tab)', 'eigyo-calendar' ); ?>
					</a>
				</p>
			</div>
			<img src="<?php echo esc_url( BDCAL_URL . 'assets/images/pro-sample.webp' ); ?>" width="300" height="222" alt="<?php esc_attr_e( 'Sample calendar made with Eigyo Calendar Pro: Thursdays and Saturdays marked "morning only", December 30 and 31 closed.', 'eigyo-calendar' ); ?>">
		</div>
		<?php
	}
}
