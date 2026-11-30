<?php
/**
 * Plugin Name:       Eigyo Calendar
 * Description:       Show business days and closed days on a monthly calendar, with Japanese national holidays built in. Works as a block, a shortcode and a widget.
 * Version:           0.2.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            TYStudio
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eigyo-calendar
 *
 * @package EigyoCalendar
 */

defined( 'ABSPATH' ) || exit;

define( 'BDCAL_VERSION', '0.2.0' );
define( 'BDCAL_FILE', __FILE__ );
define( 'BDCAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'BDCAL_URL', plugin_dir_url( __FILE__ ) );

require_once BDCAL_DIR . 'includes/class-holidays.php';
require_once BDCAL_DIR . 'includes/class-rules.php';
require_once BDCAL_DIR . 'includes/class-colors.php';
require_once BDCAL_DIR . 'includes/class-settings.php';
require_once BDCAL_DIR . 'includes/class-renderer.php';
require_once BDCAL_DIR . 'includes/class-widget.php';
require_once BDCAL_DIR . 'includes/class-importer.php';
require_once BDCAL_DIR . 'includes/class-rest.php';
require_once BDCAL_DIR . 'includes/class-plugin.php';

TYStudio\EigyoCalendar\Plugin::init();
