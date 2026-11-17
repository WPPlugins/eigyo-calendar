<?php
/**
 * Decides whether a date is a business day.
 *
 * Priority (highest first):
 * 1. Special open dates (臨時営業日)
 * 2. Special closed dates (臨時休業日)
 * 3. National holidays, when "closed on holidays" is enabled
 * 4. N-th weekday of the month (for example the 2nd and 4th Wednesday)
 * 5. Regular weekly closing days
 *
 * No WordPress dependency, so it can be unit tested in plain PHP.
 *
 * @package EigyoCalendar
 */

namespace TYStudio\EigyoCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Business day rules.
 */
class Rules {

	const REASON_NONE           = '';
	const REASON_WEEKLY         = 'weekly';
	const REASON_NTH_WEEKDAY    = 'nth_weekday';
	const REASON_HOLIDAY        = 'holiday';
	const REASON_SPECIAL_CLOSED = 'special_closed';
	const REASON_SPECIAL_OPEN   = 'special_open';

	/** Value of "nth" meaning "the last one of the month". */
	const LAST = -1;

	/**
	 * Normalized settings.
	 *
	 * @var array
	 */
	private $settings;

	/**
	 * Lookup tables built from the settings.
	 *
	 * @var array
	 */
	private $closed_dates = array();

	/**
	 * Lookup table of special open dates.
	 *
	 * @var array
	 */
	private $open_dates = array();

	/**
	 * Constructor.
	 *
	 * @param array $settings See Rules::defaults().
	 */
	public function __construct( array $settings ) {
		$this->settings     = array_merge( self::defaults(), $settings );
		$this->closed_dates = array_fill_keys( (array) $this->settings['closed_dates'], true );
		$this->open_dates   = array_fill_keys( (array) $this->settings['open_dates'], true );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// 0 = Sunday ... 6 = Saturday.
			'closed_weekdays' => array( 0 ),
			// List of array( nth, weekday ). nth is 1-5 or Rules::LAST.
			'closed_nth'      => array(),
			'holidays_closed' => true,
			// Y-m-d strings.
			'closed_dates'    => array(),
			'open_dates'      => array(),
		);
	}

	/**
	 * Status of a date.
	 *
	 * @param string $ymd Date in Y-m-d format.
	 * @return array{open: bool, reason: string, holiday: string|null}
	 */
	public function status( $ymd ) {
		$status = $this->base_status( $ymd );

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the status of one date.
			 *
			 * Add-ons may change 'open' or add optional display keys that the
			 * calendar prints as they are:
			 * 'type' (CSS class suffix), 'mark' (short text in the cell) and
			 * 'label' (text for screen readers and the "today" message).
			 *
			 * @param array  $status   {open: bool, reason: string, holiday: string|null}.
			 * @param string $ymd      Date in Y-m-d format.
			 * @param array  $settings Settings this Rules object was built from.
			 */
			$filtered = apply_filters( 'eigyo_calendar_day_status', $status, $ymd, $this->settings );
			if ( is_array( $filtered ) && isset( $filtered['open'] ) ) {
				$status         = array_merge( $status, $filtered );
				$status['open'] = (bool) $status['open'];
			}
		}
		return $status;
	}

	/**
	 * Settings this object was built from (defaults merged in).
	 *
	 * @return array
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Status from the built-in rules only.
	 *
	 * @param string $ymd Date in Y-m-d format.
	 * @return array
	 */
	private function base_status( $ymd ) {
		$holiday = Holidays::get( $ymd );
		$result  = static function ( $open, $reason ) use ( $holiday ) {
			return array(
				'open'    => $open,
				'reason'  => $reason,
				'holiday' => $holiday,
			);
		};

		if ( isset( $this->open_dates[ $ymd ] ) ) {
			return $result( true, self::REASON_SPECIAL_OPEN );
		}
		if ( isset( $this->closed_dates[ $ymd ] ) ) {
			return $result( false, self::REASON_SPECIAL_CLOSED );
		}
		if ( null !== $holiday && $this->settings['holidays_closed'] ) {
			return $result( false, self::REASON_HOLIDAY );
		}

		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );
		$weekday           = (int) gmdate( 'w', gmmktime( 0, 0, 0, $m, $d, $y ) );

		foreach ( (array) $this->settings['closed_nth'] as $rule ) {
			if ( (int) $rule[1] !== $weekday ) {
				continue;
			}
			if ( self::is_nth( $y, $m, $d, (int) $rule[0] ) ) {
				return $result( false, self::REASON_NTH_WEEKDAY );
			}
		}
		if ( in_array( $weekday, array_map( 'intval', (array) $this->settings['closed_weekdays'] ), true ) ) {
			return $result( false, self::REASON_WEEKLY );
		}
		return $result( true, self::REASON_NONE );
	}

	/**
	 * Whether the date is a business day.
	 *
	 * @param string $ymd Date.
	 * @return bool
	 */
	public function is_open( $ymd ) {
		$status = $this->status( $ymd );
		return $status['open'];
	}

	/**
	 * Next business day after $ymd (not including $ymd itself).
	 *
	 * @param string $ymd   Date.
	 * @param int    $limit Maximum number of days to look ahead.
	 * @return string|null Y-m-d, or null when none is found within the limit.
	 */
	public function next_open_day( $ymd, $limit = 370 ) {
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );
		for ( $i = 1; $i <= $limit; $i++ ) {
			$candidate = gmdate( 'Y-m-d', gmmktime( 0, 0, 0, $m, $d + $i, $y ) );
			if ( $this->is_open( $candidate ) ) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * Whether day $d is the n-th (or last) occurrence of its weekday in the month.
	 *
	 * @param int $y   Year.
	 * @param int $m   Month.
	 * @param int $d   Day.
	 * @param int $nth 1-5 or Rules::LAST.
	 * @return bool
	 */
	private static function is_nth( $y, $m, $d, $nth ) {
		if ( self::LAST === $nth ) {
			$days_in_month = (int) gmdate( 't', gmmktime( 0, 0, 0, $m, 1, $y ) );
			return $d + 7 > $days_in_month;
		}
		return (int) ceil( $d / 7 ) === $nth;
	}
}
