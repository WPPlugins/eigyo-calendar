<?php
/**
 * Read-only REST routes used by assets/js/calendar.js. Only public calendar data is returned.
 *
 * GET /wp-json/eigyo-calendar/v1/months?start=2026-12&months=2&calendar=
 *     The month tables rendered on the server, exactly as on the page (add-ons included).
 *     Used by the previous / next month buttons.
 * GET /wp-json/eigyo-calendar/v1/today?calendar=
 *     Today's date data and the "today" message of the next days. Used when a cached page
 *     is older than the days printed on it.
 *
 * @package EigyoCalendar
 */

namespace TYStudio\EigyoCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * REST route for other months.
 */
class Rest {

	const NAMESPACE_V1 = 'eigyo-calendar/v1';
	const ROUTE        = '/months';
	const ROUTE_TODAY  = '/today';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'cache_headers' ), 10, 3 );
	}

	/**
	 * Registers the route.
	 */
	public static function register() {
		register_rest_route(
			self::NAMESPACE_V1,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'months' ),
				// The calendar is public information shown on the site; nothing is changed.
				'permission_callback' => '__return_true',
				'args'                => self::args(),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			self::ROUTE_TODAY,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'today' ),
				// Public information shown on the site; nothing is changed.
				'permission_callback' => '__return_true',
				'args'                => array(
					'calendar' => self::args()['calendar'],
				),
			)
		);
	}

	/**
	 * Keeps answers that depend on the current day, and errors, out of caches.
	 *
	 * @param \WP_HTTP_Response $response Response.
	 * @param \WP_REST_Server   $server   Server.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_HTTP_Response
	 */
	public static function cache_headers( $response, $server, $request ) {
		$route = $request instanceof \WP_REST_Request ? (string) $request->get_route() : '';
		if ( 0 !== strpos( $route, '/' . self::NAMESPACE_V1 . '/' ) || ! $response instanceof \WP_HTTP_Response ) {
			return $response;
		}
		if ( '/' . self::NAMESPACE_V1 . self::ROUTE_TODAY === $route || $response->get_status() >= 400 ) {
			$response->header( 'Cache-Control', 'no-store, max-age=0' );
		}
		return $response;
	}

	/**
	 * Arguments of the route.
	 *
	 * @return array
	 */
	public static function args() {
		return array(
			'start'    => array(
				'description'       => 'First month to show (YYYY-MM).',
				'type'              => 'string',
				'required'          => true,
				'pattern'           => '^20[0-9]{2}-(0[1-9]|1[0-2])$',
				'validate_callback' => array( __CLASS__, 'validate_start' ),
			),
			'months'   => array(
				'description' => 'Number of months.',
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => Settings::MAX_MONTHS,
				'default'     => 1,
			),
			'calendar' => array(
				'description'       => 'Calendar ID used by add-ons. Empty for the main calendar.',
				'type'              => 'string',
				'pattern'           => '^[a-z0-9_-]{0,40}$',
				'default'           => '',
				'validate_callback' => array( __CLASS__, 'validate_calendar' ),
			),
		);
	}

	/**
	 * Checks the calendar ID (the schema pattern alone would allow a trailing line break).
	 *
	 * @param mixed            $value   Value.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $param   Name.
	 * @return true|\WP_Error
	 */
	public static function validate_calendar( $value, $request, $param ) {
		$valid = rest_validate_request_arg( $value, $request, $param );
		if ( true !== $valid ) {
			return $valid;
		}
		if ( 1 !== preg_match( '/^[a-z0-9_-]{0,40}$/D', (string) $value ) ) {
			return new \WP_Error( 'rest_invalid_param', __( 'The calendar ID is not valid.', 'eigyo-calendar' ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * Checks the format, then that the month is within the range of the buttons.
	 *
	 * @param mixed            $value   Value.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $param   Name.
	 * @return true|\WP_Error
	 */
	public static function validate_start( $value, $request, $param ) {
		$valid = rest_validate_request_arg( $value, $request, $param );
		if ( true !== $valid ) {
			return $valid;
		}
		if ( ! self::in_range( (string) $value, wp_date( 'Y-m' ) ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				sprintf(
					/* translators: %d: number of months, for example 24. */
					__( 'The month must be within %d months of the current month.', 'eigyo-calendar' ),
					Renderer::NAV_RANGE
				),
				array( 'status' => 400 )
			);
		}
		return true;
	}

	/**
	 * Whether a month is within Renderer::NAV_RANGE months of the current month.
	 *
	 * @param string $start   Y-m.
	 * @param string $current Y-m.
	 * @return bool
	 */
	public static function in_range( $start, $current ) {
		return Renderer::valid_month( $start ) && abs( Renderer::month_diff( $current, $start ) ) <= Renderer::NAV_RANGE;
	}

	/**
	 * Returns the month tables.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function months( $request ) {
		$start    = (string) $request['start'];
		$months   = (int) $request['months'];
		$calendar = Renderer::calendar_id( $request['calendar'] );
		$rules    = Settings::rules( '' === $calendar ? array() : array( 'calendar' => $calendar ) );

		list( $year, $month ) = array_map( 'intval', explode( '-', $start ) );
		$captions             = array();
		for ( $i = 0; $i < $months; $i++ ) {
			$captions[] = Renderer::month_caption( $year, $month + $i );
		}

		return rest_ensure_response(
			array(
				'start'    => $start,
				'captions' => $captions,
				'html'     => wp_kses(
					Renderer::months_html(
						$rules,
						array(
							'start'  => $start,
							'months' => $months,
						)
					),
					Renderer::allowed_html()
				),
			)
		);
	}

	/**
	 * Returns today's date data and the "today" message of the next days.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function today( $request ) {
		$calendar = Renderer::calendar_id( $request['calendar'] );
		$rules    = Settings::rules( '' === $calendar ? array() : array( 'calendar' => $calendar ) );
		return rest_ensure_response( Renderer::today_data( $rules ) );
	}
}
