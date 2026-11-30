<?php
/**
 * Wires everything together: assets, shortcodes, blocks and the widget.
 *
 * @package EigyoCalendar
 */

namespace TYStudio\EigyoCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
class Plugin {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ) );
		add_action( 'widgets_init', array( __CLASS__, 'register_widget' ) );
		Settings::init();
		Importer::init();
		Rest::init();
	}

	/**
	 * Registers the front-end stylesheet and script. They are enqueued only where a calendar is shown.
	 */
	public static function register_assets() {
		wp_register_style( 'bdcal-calendar', BDCAL_URL . 'assets/css/calendar.css', array(), BDCAL_VERSION );
		$colors = Colors::css( Settings::get()['colors'] );
		if ( '' !== $colors ) {
			wp_add_inline_style( 'bdcal-calendar', $colors );
		}
		wp_register_script(
			Renderer::SCRIPT,
			BDCAL_URL . 'assets/js/calendar.js',
			array(),
			BDCAL_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Registers the blocks from their block.json files.
	 */
	public static function register_blocks() {
		register_block_type( BDCAL_DIR . 'blocks/calendar' );
		register_block_type( BDCAL_DIR . 'blocks/status' );
	}

	/**
	 * Registers the shortcodes.
	 */
	public static function register_shortcodes() {
		add_shortcode( 'eigyo_calendar', array( __CLASS__, 'shortcode_calendar' ) );
		add_shortcode( 'eigyo_status', array( __CLASS__, 'shortcode_status' ) );
	}

	/**
	 * [eigyo_calendar months="2" nav="1"]
	 *
	 * Without nav, the "Previous and next month buttons" setting of the settings screen is used.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_calendar( $atts ) {
		$context  = is_array( $atts ) ? $atts : array();
		$settings = Settings::get();
		$atts     = shortcode_atts(
			array(
				'months' => $settings['months'],
				'nav'    => '',
			),
			$context,
			'eigyo_calendar'
		);
		$html     = Renderer::calendar(
			Settings::rules( $context ),
			array(
				'months'   => absint( $atts['months'] ),
				'nav'      => self::nav( $atts['nav'] ),
				'calendar' => isset( $context['calendar'] ) ? $context['calendar'] : '',
			)
		);
		return wp_kses( $html, Renderer::allowed_html() );
	}

	/**
	 * [eigyo_status]
	 *
	 * @param array|string $atts Attributes (passed to add-ons).
	 * @return string
	 */
	public static function shortcode_status( $atts = array() ) {
		$context = is_array( $atts ) ? $atts : array();
		return wp_kses( Renderer::status( Settings::rules( $context ), null, isset( $context['calendar'] ) ? $context['calendar'] : '' ), Renderer::allowed_html() );
	}

	/**
	 * Whether a calendar shows the previous / next month buttons.
	 *
	 * @param mixed $value Value set on the shortcode, block or widget: '' or null = use the
	 *                     setting of the settings screen; otherwise see is_on().
	 * @return bool
	 */
	public static function nav( $value ) {
		if ( null === $value || '' === $value ) {
			return (bool) Settings::get()['nav'];
		}
		return self::is_on( $value );
	}

	/**
	 * Whether a shortcode switch is on. "0", "no", "false", "off" and "hide" turn it off.
	 *
	 * @param mixed $value Attribute value.
	 * @return bool
	 */
	public static function is_on( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		return ! in_array( strtolower( trim( (string) $value ) ), array( '0', 'no', 'false', 'off', 'hide' ), true );
	}

	/**
	 * Registers the classic widget.
	 */
	public static function register_widget() {
		register_widget( Widget::class );
	}
}
