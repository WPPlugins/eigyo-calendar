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
	}

	/**
	 * Registers the front-end stylesheet. It is enqueued only where a calendar is shown.
	 */
	public static function register_assets() {
		wp_register_style( 'bdcal-calendar', BDCAL_URL . 'assets/css/calendar.css', array(), BDCAL_VERSION );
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
	 * [eigyo_calendar months="2"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_calendar( $atts ) {
		$context  = is_array( $atts ) ? $atts : array();
		$settings = Settings::get();
		$atts     = shortcode_atts(
			array( 'months' => $settings['months'] ),
			is_array( $atts ) ? $atts : array(),
			'eigyo_calendar'
		);
		$html     = Renderer::calendar( Settings::rules( $context ), array( 'months' => absint( $atts['months'] ) ) );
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
		return wp_kses( Renderer::status( Settings::rules( $context ) ), Renderer::allowed_html() );
	}

	/**
	 * Registers the classic widget.
	 */
	public static function register_widget() {
		register_widget( Widget::class );
	}
}
