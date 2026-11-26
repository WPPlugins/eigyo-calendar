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

	/** Page about the paid add-on (screenshots, prices, free trial). Only a link; nothing is requested from it. */
	const PRO_URL = 'https://tystudio-jp.github.io/eigyo-calendar/';

	/**
	 * Hook suffix of the settings page.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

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
			)
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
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
		if ( $hook_suffix !== self::$hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'bdcal-calendar' );
		wp_enqueue_style( 'bdcal-admin', BDCAL_URL . 'assets/css/admin.css', array(), BDCAL_VERSION );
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
						<th scope="row"><?php esc_html_e( 'Holiday names', 'eigyo-calendar' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_holiday_names]" value="1" <?php checked( $s['show_holiday_names'] ); ?>>
								<?php esc_html_e( 'Show holiday names in the calendar', 'eigyo-calendar' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'How to display', 'eigyo-calendar' ); ?></h2>
			<ul class="bdcal-howto">
				<li><?php esc_html_e( 'Block editor: add the "Eigyo Calendar" or "Eigyo Status" block.', 'eigyo-calendar' ); ?></li>
				<li>
					<?php esc_html_e( 'Shortcode (calendar):', 'eigyo-calendar' ); ?>
					<code>[eigyo_calendar]</code> <code>[eigyo_calendar months="1"]</code>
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
				echo wp_kses( Renderer::status( $rules ), Renderer::allowed_html() );
				echo wp_kses( Renderer::calendar( $rules, array() ), Renderer::allowed_html() );
				?>
			</div>

			<?php Importer::render_section(); ?>

			<?php self::render_pro_section(); ?>
		</div>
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
