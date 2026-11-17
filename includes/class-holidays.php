<?php
/**
 * Japanese national holidays, computed from the rules of the
 * "Act on National Holidays" (国民の祝日に関する法律).
 *
 * No external data is bundled. Supported years: 2000-2099.
 * This class has no WordPress dependency so it can be unit tested in plain PHP.
 *
 * @package EigyoCalendar
 */

namespace TYStudio\EigyoCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Computes Japanese national holidays for a given year.
 */
class Holidays {

	const MIN_YEAR = 2000;
	const MAX_YEAR = 2099;

	/**
	 * Per-request cache: year => array( 'Y-m-d' => holiday key ).
	 *
	 * @var array<int, array<string, string>>
	 */
	private static $cache = array();

	/**
	 * Returns the holiday key for a date, or null when it is not a holiday.
	 *
	 * @param string $ymd Date in Y-m-d format.
	 * @return string|null
	 */
	public static function get( $ymd ) {
		$year = (int) substr( $ymd, 0, 4 );
		$list = self::for_year( $year );
		return isset( $list[ $ymd ] ) ? $list[ $ymd ] : null;
	}

	/**
	 * Returns all holidays of a year, sorted by date.
	 *
	 * Keys are machine names (for example "new_years_day"); use
	 * Holidays::label() or the plugin's translated names for display.
	 *
	 * @param int $year Year.
	 * @return array<string, string> 'Y-m-d' => holiday key.
	 */
	public static function for_year( $year ) {
		$year = (int) $year;
		if ( $year < self::MIN_YEAR || $year > self::MAX_YEAR ) {
			return array();
		}
		if ( isset( self::$cache[ $year ] ) ) {
			return self::$cache[ $year ];
		}

		$days = array();
		$add  = static function ( $month, $day, $key ) use ( &$days, $year ) {
			$days[ sprintf( '%04d-%02d-%02d', $year, $month, $day ) ] = $key;
		};

		$add( 1, 1, 'new_years_day' );
		$add( 1, self::nth_monday( $year, 1, 2 ), 'coming_of_age_day' );
		$add( 2, 11, 'national_foundation_day' );
		if ( $year >= 2020 ) {
			$add( 2, 23, 'emperors_birthday' );
		}
		$add( 3, self::vernal_equinox( $year ), 'vernal_equinox_day' );
		if ( $year >= 2007 ) {
			$add( 4, 29, 'showa_day' );
			$add( 5, 4, 'greenery_day' );
		} else {
			$add( 4, 29, 'greenery_day' );
		}
		$add( 5, 3, 'constitution_day' );
		$add( 5, 5, 'childrens_day' );

		// Marine Day.
		if ( 2020 === $year ) {
			$add( 7, 23, 'marine_day' );
		} elseif ( 2021 === $year ) {
			$add( 7, 22, 'marine_day' );
		} elseif ( $year >= 2003 ) {
			$add( 7, self::nth_monday( $year, 7, 3 ), 'marine_day' );
		} else {
			$add( 7, 20, 'marine_day' );
		}

		// Mountain Day (from 2016).
		if ( 2020 === $year ) {
			$add( 8, 10, 'mountain_day' );
		} elseif ( 2021 === $year ) {
			$add( 8, 8, 'mountain_day' );
		} elseif ( $year >= 2016 ) {
			$add( 8, 11, 'mountain_day' );
		}

		// Respect for the Aged Day.
		if ( $year >= 2003 ) {
			$add( 9, self::nth_monday( $year, 9, 3 ), 'respect_for_the_aged_day' );
		} else {
			$add( 9, 15, 'respect_for_the_aged_day' );
		}
		$add( 9, self::autumnal_equinox( $year ), 'autumnal_equinox_day' );

		// Health and Sports Day / Sports Day.
		if ( 2020 === $year ) {
			$add( 7, 24, 'sports_day' );
		} elseif ( 2021 === $year ) {
			$add( 7, 23, 'sports_day' );
		} elseif ( $year >= 2020 ) {
			$add( 10, self::nth_monday( $year, 10, 2 ), 'sports_day' );
		} else {
			$add( 10, self::nth_monday( $year, 10, 2 ), 'health_and_sports_day' );
		}

		$add( 11, 3, 'culture_day' );
		$add( 11, 23, 'labor_thanksgiving_day' );
		if ( $year <= 2018 ) {
			$add( 12, 23, 'emperors_birthday' );
		}

		// One-off holidays for the 2019 imperial succession.
		if ( 2019 === $year ) {
			$add( 5, 1, 'enthronement_day' );
			$add( 10, 22, 'enthronement_ceremony_day' );
		}

		ksort( $days );

		// Citizens' Holiday: a non-holiday weekday between two holidays.
		$citizens = array();
		foreach ( array_keys( $days ) as $ymd ) {
			$next  = self::shift( $ymd, 1 );
			$after = self::shift( $ymd, 2 );
			if ( ! isset( $days[ $next ] ) && isset( $days[ $after ] ) && 0 !== self::weekday( $next ) ) {
				$citizens[ $next ] = 'citizens_holiday';
			}
		}
		$days = array_merge( $days, $citizens );

		// Substitute Holiday: a holiday on Sunday moves to the next non-holiday day
		// (2007 rule). Before 2007 only the following Monday could become one.
		$substitutes = array();
		foreach ( array_keys( $days ) as $ymd ) {
			if ( 0 !== self::weekday( $ymd ) ) {
				continue;
			}
			$next = self::shift( $ymd, 1 );
			if ( $year < 2007 ) {
				if ( ! isset( $days[ $next ] ) ) {
					$substitutes[ $next ] = 'substitute_holiday';
				}
				continue;
			}
			while ( isset( $days[ $next ] ) || isset( $substitutes[ $next ] ) ) {
				$next = self::shift( $next, 1 );
			}
			$substitutes[ $next ] = 'substitute_holiday';
		}
		$days = array_merge( $days, $substitutes );

		ksort( $days );
		self::$cache[ $year ] = $days;
		return $days;
	}

	/**
	 * Japanese names of the holidays (used by tests and as a fallback).
	 *
	 * @param string $key Holiday key.
	 * @return string
	 */
	public static function label( $key ) {
		$labels = array(
			'new_years_day'             => '元日',
			'coming_of_age_day'         => '成人の日',
			'national_foundation_day'   => '建国記念の日',
			'emperors_birthday'         => '天皇誕生日',
			'vernal_equinox_day'        => '春分の日',
			'showa_day'                 => '昭和の日',
			'constitution_day'          => '憲法記念日',
			'greenery_day'              => 'みどりの日',
			'childrens_day'             => 'こどもの日',
			'marine_day'                => '海の日',
			'mountain_day'              => '山の日',
			'respect_for_the_aged_day'  => '敬老の日',
			'autumnal_equinox_day'      => '秋分の日',
			'health_and_sports_day'     => '体育の日',
			'sports_day'                => 'スポーツの日',
			'culture_day'               => '文化の日',
			'labor_thanksgiving_day'    => '勤労感謝の日',
			'enthronement_day'          => '休日（祝日扱い）',
			'enthronement_ceremony_day' => '休日（祝日扱い）',
			'citizens_holiday'          => '休日',
			'substitute_holiday'        => '休日',
		);
		return isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
	}

	/**
	 * Day of the month of the n-th Monday.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @param int $nth   1-5.
	 * @return int
	 */
	private static function nth_monday( $year, $month, $nth ) {
		$first = (int) gmdate( 'w', gmmktime( 0, 0, 0, $month, 1, $year ) );
		$day   = 1 + ( ( 8 - $first ) % 7 );
		return $day + 7 * ( $nth - 1 );
	}

	/**
	 * Day of March of the vernal equinox (valid for 1980-2099).
	 *
	 * @param int $year Year.
	 * @return int
	 */
	private static function vernal_equinox( $year ) {
		return (int) floor( 20.8431 + 0.242194 * ( $year - 1980 ) - floor( ( $year - 1980 ) / 4 ) );
	}

	/**
	 * Day of September of the autumnal equinox (valid for 1980-2099).
	 *
	 * @param int $year Year.
	 * @return int
	 */
	private static function autumnal_equinox( $year ) {
		return (int) floor( 23.2488 + 0.242194 * ( $year - 1980 ) - floor( ( $year - 1980 ) / 4 ) );
	}

	/**
	 * Adds days to a Y-m-d date.
	 *
	 * @param string $ymd  Date.
	 * @param int    $days Days to add.
	 * @return string
	 */
	private static function shift( $ymd, $days ) {
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );
		return gmdate( 'Y-m-d', gmmktime( 0, 0, 0, $m, $d + $days, $y ) );
	}

	/**
	 * Day of the week (0 = Sunday).
	 *
	 * @param string $ymd Date.
	 * @return int
	 */
	private static function weekday( $ymd ) {
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );
		return (int) gmdate( 'w', gmmktime( 0, 0, 0, $m, $d, $y ) );
	}
}
