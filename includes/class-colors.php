<?php
/**
 * Calendar colors chosen on the settings screen.
 *
 * Saved as hex colors; an empty value means "use the default". They are printed as
 * CSS custom properties with zero specificity (:where), so a rule such as
 * ".bdcal { --bdcal-closed-bg: ... }" in Additional CSS always wins.
 *
 * No WordPress dependency, so it can be unit tested in plain PHP.
 *
 * @package EigyoCalendar
 */

namespace TYStudio\EigyoCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Color settings.
 */
class Colors {

	/** Contrast that WCAG AA asks for normal text. */
	const MIN_CONTRAST = 4.5;

	/**
	 * Setting key => array( CSS custom property, default color ).
	 * The defaults are the same as in assets/css/calendar.css.
	 *
	 * @var array<string, string[]>
	 */
	const PROPERTIES = array(
		'closed_bg'    => array( '--bdcal-closed-bg', '#fdecea' ),
		'closed_color' => array( '--bdcal-closed-color', '#b3261e' ),
		'today_ring'   => array( '--bdcal-today-ring', '#1a56db' ),
		'sun_color'    => array( '--bdcal-sun-color', '#b3261e' ),
		'sat_color'    => array( '--bdcal-sat-color', '#1a56db' ),
		'border'       => array( '--bdcal-border', '#d9d9d9' ),
		'header_bg'    => array( '--bdcal-header-bg', '#f5f5f5' ),
	);

	/**
	 * Empty values for every color (= all defaults).
	 *
	 * @return array<string, string>
	 */
	public static function empty_values() {
		return array_fill_keys( array_keys( self::PROPERTIES ), '' );
	}

	/**
	 * Default color of a key.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function default_color( $key ) {
		return isset( self::PROPERTIES[ $key ] ) ? self::PROPERTIES[ $key ][1] : '';
	}

	/**
	 * A hex color (#abc or #aabbcc) in lower case, or '' when the value is not one.
	 * Same rule as WordPress' sanitize_hex_color().
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function hex( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = strtolower( trim( $value ) );
		return preg_match( '/^#([a-f0-9]{3}){1,2}$/', $value ) ? $value : '';
	}

	/**
	 * Sanitizes the submitted colors. Invalid values and the default color become ''.
	 *
	 * @param mixed $input Raw array of key => color.
	 * @param bool  $reset Whether "use the default colors" was checked.
	 * @return array<string, string>
	 */
	public static function sanitize( $input, $reset = false ) {
		$clean = self::empty_values();
		if ( $reset || ! is_array( $input ) ) {
			return $clean;
		}
		foreach ( self::PROPERTIES as $key => $property ) {
			$color = isset( $input[ $key ] ) ? self::hex( $input[ $key ] ) : '';
			if ( '' !== $color && self::expand( $color ) !== $property[1] ) {
				$clean[ $key ] = $color;
			}
		}
		return $clean;
	}

	/**
	 * The colors in effect: saved values with the defaults filled in.
	 *
	 * @param mixed $saved Saved colors.
	 * @return array<string, string>
	 */
	public static function effective( $saved ) {
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( self::PROPERTIES as $key => $property ) {
			$color       = isset( $saved[ $key ] ) ? self::hex( $saved[ $key ] ) : '';
			$out[ $key ] = '' !== $color ? self::expand( $color ) : $property[1];
		}
		return $out;
	}

	/**
	 * CSS for the saved colors, or '' when all are defaults.
	 *
	 * @param mixed $saved Saved colors.
	 * @return string
	 */
	public static function css( $saved ) {
		$saved = is_array( $saved ) ? $saved : array();
		$decl  = '';
		foreach ( self::PROPERTIES as $key => $property ) {
			$color = isset( $saved[ $key ] ) ? self::hex( $saved[ $key ] ) : '';
			if ( '' !== $color ) {
				$decl .= $property[0] . ':' . $color . ';';
			}
		}
		return '' === $decl ? '' : ':where(.bdcal){' . $decl . '}';
	}

	/**
	 * Contrast ratio of two colors (1 to 21), as defined by WCAG 2.
	 *
	 * @param string $a Hex color.
	 * @param string $b Hex color.
	 * @return float
	 */
	public static function contrast( $a, $b ) {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Text colors and the backgrounds they appear on in the calendar (see assets/css/calendar.css):
	 * the "Off" mark and holiday names use closed_color, on closed days and (holiday names) on
	 * business days; day numbers of Sundays, holidays and Saturdays use sun_color / sat_color on
	 * business days, closed days and in the weekday row. "white" stands for a page background,
	 * which the plugin does not set.
	 *
	 * @var array<int, string[]> List of array( text key, background key or "white" ).
	 */
	const PAIRS = array(
		array( 'closed_color', 'closed_bg' ),
		array( 'closed_color', 'white' ),
		array( 'sun_color', 'white' ),
		array( 'sun_color', 'closed_bg' ),
		array( 'sun_color', 'header_bg' ),
		array( 'sat_color', 'white' ),
		array( 'sat_color', 'closed_bg' ),
		array( 'sat_color', 'header_bg' ),
	);

	/** Background used for "white" in PAIRS. */
	const WHITE = '#ffffff';

	/**
	 * Text and background pairs whose contrast is below MIN_CONTRAST.
	 *
	 * @param mixed $saved Saved colors.
	 * @return array<int, array{text: string, background: string, ratio: float}>
	 */
	public static function contrast_issues( $saved ) {
		$colors = self::effective( $saved );
		$issues = array();
		foreach ( self::PAIRS as $pair ) {
			$background = 'white' === $pair[1] ? self::WHITE : $colors[ $pair[1] ];
			$ratio      = self::contrast( $colors[ $pair[0] ], $background );
			if ( $ratio < self::MIN_CONTRAST ) {
				$issues[] = array(
					'text'       => $pair[0],
					'background' => $pair[1],
					'ratio'      => $ratio,
				);
			}
		}
		return $issues;
	}

	/**
	 * Ratio for display, cut (not rounded) to two decimals so that 4.499 never shows as 4.5.
	 *
	 * @param float $ratio Ratio.
	 * @return string
	 */
	public static function format_ratio( $ratio ) {
		return sprintf( '%.2f', floor( $ratio * 100 ) / 100 );
	}

	/**
	 * Relative luminance of a hex color.
	 *
	 * @param string $hex Color.
	 * @return float
	 */
	private static function luminance( $hex ) {
		$hex = self::expand( self::hex( $hex ) );
		if ( '' === $hex ) {
			return 0.0;
		}
		$out = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$out += $weight * $c;
		}
		return $out;
	}

	/**
	 * #abc => #aabbcc.
	 *
	 * @param string $hex Valid hex color or ''.
	 * @return string
	 */
	private static function expand( $hex ) {
		if ( 4 === strlen( $hex ) ) {
			return '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
		}
		return $hex;
	}
}
