<?php
/**
 * Imports closing days from other calendar plugins (XO Event Calendar, Biz Calendar).
 *
 * Both plugins keep their settings in the options table even after they are deleted,
 * so the import also works once the old plugin has been removed.
 *
 * @package EigyoCalendar
 */

namespace TYStudio\EigyoCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Importer for other plugins' settings.
 */
class Importer {

	const XO_OPTION     = 'xo_event_calendar_holiday_settings';
	const BIZ_OPTION    = 'bizcalendar_options';
	const BACKUP_OPTION = 'bdcal_settings_before_import';
	const ACTION_IMPORT = 'bdcal_import';
	const ACTION_UNDO   = 'bdcal_undo_import';

	/**
	 * Weekday keys used by both plugins, in date('w') order.
	 *
	 * @var string[]
	 */
	const WEEKDAY_KEYS = array( 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' );

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_IMPORT, array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_' . self::ACTION_UNDO, array( __CLASS__, 'handle_undo' ) );
	}

	/**
	 * Converts XO Event Calendar holiday settings (one holiday type) to our rule fields.
	 *
	 * XO stores types such as "all" (regular holiday), "am" and "pm", each with
	 * weekday flags and newline-separated date lists.
	 *
	 * @param mixed  $xo   Value of the xo_event_calendar_holiday_settings option.
	 * @param string $type Holiday type key.
	 * @return array|null Rule fields, or null when the type does not exist.
	 */
	public static function convert_xo( $xo, $type ) {
		if ( ! is_array( $xo ) || ! isset( $xo[ $type ] ) || ! is_array( $xo[ $type ] ) ) {
			return null;
		}
		$item = $xo[ $type ];
		$days = isset( $item['dayofweek'] ) && is_array( $item['dayofweek'] ) ? $item['dayofweek'] : array();

		return array(
			'closed_weekdays' => self::weekdays_from_flags( $days ),
			'closed_dates'    => self::dates( isset( $item['special_holiday'] ) ? $item['special_holiday'] : '' ),
			'open_dates'      => self::dates( isset( $item['non_holiday'] ) ? $item['non_holiday'] : '' ),
		);
	}

	/**
	 * Converts Biz Calendar settings to our rule fields.
	 *
	 * @param mixed $biz Value of the bizcalendar_options option.
	 * @return array|null Rule fields, or null when the value is not usable.
	 */
	public static function convert_biz( $biz ) {
		if ( ! is_array( $biz ) ) {
			return null;
		}
		return array(
			'closed_weekdays' => self::weekdays_from_flags( $biz ),
			'holidays_closed' => ! empty( $biz['holiday'] ),
			'closed_dates'    => self::dates( isset( $biz['temp_holidays'] ) ? $biz['temp_holidays'] : '' ),
			'open_dates'      => self::dates( isset( $biz['temp_weekdays'] ) ? $biz['temp_weekdays'] : '' ),
		);
	}

	/**
	 * XO holiday types found in its settings.
	 *
	 * @param mixed $xo Value of the XO option.
	 * @return array<string, string> Type key => title.
	 */
	public static function xo_types( $xo ) {
		$types = array();
		if ( ! is_array( $xo ) ) {
			return $types;
		}
		foreach ( $xo as $key => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title                    = isset( $item['title'] ) && is_scalar( $item['title'] ) ? (string) $item['title'] : '';
			$types[ (string) $key ] = '' !== $title ? $title : (string) $key;
		}
		return $types;
	}

	/**
	 * Applies imported fields to the current settings.
	 *
	 * Weekly closing days and the holiday setting are replaced; dates are added
	 * to the existing lists. Nth-weekday rules and display settings are kept.
	 *
	 * @param array $current         Current settings.
	 * @param array $imported        Fields from convert_xo() or convert_biz().
	 * @param bool  $holidays_closed Whether national holidays are closed after the import.
	 * @return array Sanitized settings.
	 */
	public static function apply( array $current, array $imported, $holidays_closed ) {
		$new                    = $current;
		$new['closed_weekdays'] = $imported['closed_weekdays'];
		$new['holidays_closed'] = (bool) $holidays_closed;
		// Dates are added to the current lists. When a date is in both lists, the imported side wins:
		// a date imported as closed is removed from the current business days, and the other way round.
		$opposite = array(
			'closed_dates' => 'open_dates',
			'open_dates'   => 'closed_dates',
		);
		foreach ( $opposite as $key => $other ) {
			$old         = isset( $current[ $key ] ) && is_array( $current[ $key ] ) ? $current[ $key ] : array();
			$old         = array_diff( $old, $imported[ $other ] );
			$new[ $key ] = array_values( array_merge( $old, $imported[ $key ] ) );
		}
		return Settings::sanitize( $new );
	}

	/**
	 * Number of dates in the list that are Japanese national holidays.
	 *
	 * @param string[] $dates Dates (YYYY-MM-DD).
	 * @return int
	 */
	public static function count_holidays( array $dates ) {
		$count = 0;
		foreach ( $dates as $ymd ) {
			if ( null !== Holidays::get( $ymd ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Import sources that have data on this site.
	 *
	 * @return array<string, array> Source key => details for the screen.
	 */
	public static function sources() {
		$sources = array();

		$xo    = get_option( self::XO_OPTION );
		$types = self::xo_types( $xo );
		if ( $types ) {
			$items = array();
			foreach ( $types as $key => $title ) {
				$fields          = self::convert_xo( $xo, $key );
				$items[ $key ]   = array(
					'title'    => $title,
					'fields'   => $fields,
					'holidays' => self::count_holidays( $fields['closed_dates'] ),
				);
			}
			$sources['xo'] = array(
				'name'  => 'XO Event Calendar',
				'types' => $items,
			);
		}

		$biz = self::convert_biz( get_option( self::BIZ_OPTION ) );
		if ( $biz ) {
			$sources['biz'] = array(
				'name'   => 'Biz Calendar',
				'fields' => $biz,
			);
		}

		return $sources;
	}

	/**
	 * Handles the import form (admin-post.php).
	 */
	public static function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'eigyo-calendar' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION_IMPORT );

		$source = isset( $_POST['bdcal_source'] ) ? sanitize_key( wp_unslash( $_POST['bdcal_source'] ) ) : '';
		$type   = isset( $_POST['bdcal_xo_type'] ) ? sanitize_text_field( wp_unslash( $_POST['bdcal_xo_type'] ) ) : '';
		$closed = ! empty( $_POST['bdcal_holidays_closed'] );

		self::redirect( array( 'bdcal_import' => self::import( $source, $type, $closed ) ? $source : 'error' ) );
	}

	/**
	 * Imports from a source, saving the current settings first so the import can be undone.
	 *
	 * @param string $source          "xo" or "biz".
	 * @param string $type            XO holiday type key (ignored for Biz Calendar).
	 * @param bool   $holidays_closed Whether national holidays are closed after the import.
	 * @return bool False when the source or type was not found.
	 */
	public static function import( $source, $type, $holidays_closed ) {
		$sources = self::sources();
		$fields  = null;
		if ( 'xo' === $source && isset( $sources['xo']['types'][ $type ] ) ) {
			$fields = $sources['xo']['types'][ $type ]['fields'];
		} elseif ( 'biz' === $source && isset( $sources['biz'] ) ) {
			$fields = $sources['biz']['fields'];
		}
		if ( null === $fields ) {
			return false;
		}
		update_option( self::BACKUP_OPTION, array( 'settings' => get_option( Settings::OPTION, null ) ), false );
		update_option( Settings::OPTION, self::apply( Settings::get(), $fields, $holidays_closed ) );
		return true;
	}

	/**
	 * Handles "restore the settings from before the import".
	 */
	public static function handle_undo() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'eigyo-calendar' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION_UNDO );

		self::redirect( array( 'bdcal_import' => self::undo() ? 'undone' : 'error' ) );
	}

	/**
	 * Restores the settings saved by the last import.
	 *
	 * @return bool False when there is nothing to restore.
	 */
	public static function undo() {
		$backup = get_option( self::BACKUP_OPTION );
		if ( ! is_array( $backup ) || ! array_key_exists( 'settings', $backup ) ) {
			return false;
		}
		// The import changes only the closing day rules, so only those are put back. Settings
		// it does not touch (colors and the month buttons) always stay as they are now, also
		// when they were changed after the import or the backup has other values.
		$current = Settings::get();
		$restore = is_array( $backup['settings'] ) ? $backup['settings'] : null;
		$newer   = array();
		foreach ( array( 'colors', 'nav' ) as $key ) {
			$newer[ $key ] = $current[ $key ];
		}
		if ( null === $restore && $newer === array(
			'colors' => Colors::empty_values(),
			'nav'    => true,
		) ) {
			delete_option( Settings::OPTION );
		} else {
			update_option( Settings::OPTION, Settings::sanitize( array_merge( null === $restore ? Settings::defaults() : $restore, $newer ) ) );
		}
		delete_option( self::BACKUP_OPTION );
		return true;
	}

	/**
	 * Redirects back to the top of the settings page (where the result notice is) and stops.
	 *
	 * @param array $args Query arguments.
	 */
	private static function redirect( array $args ) {
		wp_safe_redirect( add_query_arg( $args, admin_url( 'options-general.php?page=' . Settings::PAGE ) ) );
		exit;
	}

	/**
	 * Prints the result notice after an import or undo.
	 */
	public static function render_notice() {
		// Display only: the value just selects which message to show.
		$result = isset( $_GET['bdcal_import'] ) ? sanitize_key( wp_unslash( $_GET['bdcal_import'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$names  = array(
			'xo'  => 'XO Event Calendar',
			'biz' => 'Biz Calendar',
		);
		if ( isset( $names[ $result ] ) ) {
			wp_admin_notice(
				sprintf(
					/* translators: %s: plugin name. */
					esc_html__( 'Imported the closing days from %s. Please check the calendar below.', 'eigyo-calendar' ),
					esc_html( $names[ $result ] )
				),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		} elseif ( 'undone' === $result ) {
			wp_admin_notice(
				esc_html__( 'Restored the settings from before the import.', 'eigyo-calendar' ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		} elseif ( 'error' === $result ) {
			wp_admin_notice(
				esc_html__( 'Nothing was imported. Please try again.', 'eigyo-calendar' ),
				array( 'type' => 'error' )
			);
		}
	}

	/**
	 * Renders the import section of the settings page.
	 */
	public static function render_section() {
		$sources  = self::sources();
		$weekdays = Renderer::weekday_names();
		?>
		<h2 id="bdcal-import"><?php esc_html_e( 'Import from another plugin', 'eigyo-calendar' ); ?></h2>
		<p><?php esc_html_e( 'Copies the closing days from XO Event Calendar or Biz Calendar. Works even after the old plugin has been deleted, as long as its settings remain.', 'eigyo-calendar' ); ?></p>

		<?php if ( ! $sources ) : ?>
			<p><em><?php esc_html_e( 'No settings from XO Event Calendar or Biz Calendar were found on this site.', 'eigyo-calendar' ); ?></em></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Regular closing days and the national holiday setting are replaced. Special closing days and special business days are added to the current lists (if a date is in both, the imported one wins). Specific-week rules and display settings are kept.', 'eigyo-calendar' ); ?></p>

			<?php foreach ( $sources as $key => $source ) : ?>
				<?php
				if ( 'xo' === $key ) {
					$types         = $source['types'];
					$selected      = isset( $types['all'] ) ? 'all' : (string) key( $types );
					$default_close = $types[ $selected ]['holidays'] > 0;
				} else {
					$types         = array(
						'' => array(
							'title'  => '',
							'fields' => $source['fields'],
						),
					);
					$default_close = $source['fields']['holidays_closed'];
				}
				?>
				<div class="bdcal-import-source">
					<h3><?php echo esc_html( $source['name'] ); ?></h3>
					<table class="widefat striped bdcal-import-table">
						<thead>
							<tr>
								<?php if ( 'xo' === $key ) : ?>
									<th scope="col"><?php esc_html_e( 'Holiday type', 'eigyo-calendar' ); ?></th>
								<?php endif; ?>
								<th scope="col"><?php esc_html_e( 'Regular closing days', 'eigyo-calendar' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Special closing days', 'eigyo-calendar' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Special business days', 'eigyo-calendar' ); ?></th>
								<?php if ( 'biz' === $key ) : ?>
									<th scope="col"><?php esc_html_e( 'National holidays', 'eigyo-calendar' ); ?></th>
								<?php endif; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $types as $type_key => $type ) : ?>
								<?php $f = $type['fields']; ?>
								<tr>
									<?php if ( 'xo' === $key ) : ?>
										<th scope="row"><?php echo esc_html( $type['title'] ); ?></th>
									<?php endif; ?>
									<td>
										<?php
										$names = array();
										foreach ( $f['closed_weekdays'] as $w ) {
											$names[] = $weekdays[ $w ];
										}
										echo $names ? esc_html( implode( wp_get_list_item_separator(), $names ) ) : esc_html__( 'None', 'eigyo-calendar' );
										?>
									</td>
									<td><?php echo esc_html( self::count_label( $f['closed_dates'] ) ); ?></td>
									<td><?php echo esc_html( self::count_label( $f['open_dates'] ) ); ?></td>
									<?php if ( 'biz' === $key ) : ?>
										<td><?php echo $f['holidays_closed'] ? esc_html__( 'Closed', 'eigyo-calendar' ) : esc_html__( 'Open', 'eigyo-calendar' ); ?></td>
									<?php endif; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_IMPORT ); ?>">
						<input type="hidden" name="bdcal_source" value="<?php echo esc_attr( $key ); ?>">
						<?php wp_nonce_field( self::ACTION_IMPORT ); ?>
						<?php if ( 'xo' === $key ) : ?>
							<p>
								<label for="bdcal-xo-type"><?php esc_html_e( 'Holiday type to import as closed days:', 'eigyo-calendar' ); ?></label>
								<select id="bdcal-xo-type" name="bdcal_xo_type">
									<?php foreach ( $types as $type_key => $type ) : ?>
										<option value="<?php echo esc_attr( $type_key ); ?>" <?php selected( $type_key, $selected ); ?>><?php echo esc_html( $type['title'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
							<p class="description"><?php esc_html_e( 'XO Event Calendar does not mark national holidays by itself. If your special closing days include holidays, closing on holidays is checked for you.', 'eigyo-calendar' ); ?></p>
						<?php endif; ?>
						<p>
							<label>
								<input type="checkbox" name="bdcal_holidays_closed" value="1" <?php checked( $default_close ); ?>>
								<?php esc_html_e( 'Closed on Japanese national holidays', 'eigyo-calendar' ); ?>
							</label>
						</p>
						<?php
						submit_button(
							/* translators: %s: plugin name. */
							sprintf( __( 'Import from %s', 'eigyo-calendar' ), $source['name'] ),
							'secondary',
							'submit',
							false
						);
						?>
					</form>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>

		<?php if ( false !== get_option( self::BACKUP_OPTION ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bdcal-import-undo">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_UNDO ); ?>">
				<?php wp_nonce_field( self::ACTION_UNDO ); ?>
				<p><?php esc_html_e( 'The settings from before the last import are saved.', 'eigyo-calendar' ); ?></p>
				<?php submit_button( __( 'Restore the settings from before the import', 'eigyo-calendar' ), 'secondary', 'submit', false ); ?>
			</form>
		<?php endif; ?>
		<?php
	}

	/**
	 * "N days" label, or "None".
	 *
	 * @param string[] $dates Dates.
	 * @return string
	 */
	private static function count_label( array $dates ) {
		if ( ! $dates ) {
			return __( 'None', 'eigyo-calendar' );
		}
		/* translators: %d: number of days. */
		return sprintf( _n( '%d day', '%d days', count( $dates ), 'eigyo-calendar' ), count( $dates ) );
	}

	/**
	 * Weekday numbers from sun..sat flags.
	 *
	 * @param array $flags Array with keys sun..sat.
	 * @return int[]
	 */
	private static function weekdays_from_flags( array $flags ) {
		$days = array();
		foreach ( self::WEEKDAY_KEYS as $i => $key ) {
			if ( ! empty( $flags[ $key ] ) ) {
				$days[] = $i;
			}
		}
		return $days;
	}

	/**
	 * Dates from a newline-separated list (invalid lines are dropped).
	 *
	 * @param mixed $raw List.
	 * @return string[]
	 */
	private static function dates( $raw ) {
		if ( is_array( $raw ) ) {
			$raw = implode( "\n", array_filter( $raw, 'is_scalar' ) );
		}
		if ( ! is_scalar( $raw ) ) {
			return array();
		}
		$parsed = Settings::parse_dates( (string) $raw );
		return $parsed['dates'];
	}
}
