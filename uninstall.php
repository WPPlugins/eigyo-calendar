<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * @package EigyoCalendar
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'bdcal_settings' );
delete_option( 'widget_bdcal_widget' );
delete_option( 'bdcal_settings_before_import' );
