<?php
/**
 * Classic widget (for themes that use the classic widgets screen).
 *
 * @package EigyoCalendar
 */

namespace TYStudio\EigyoCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Eigyo Calendar widget.
 */
class Widget extends \WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'bdcal_widget',
			__( 'Eigyo Calendar', 'eigyo-calendar' ),
			array(
				'description'                 => __( 'Monthly calendar of business days and closed days.', 'eigyo-calendar' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Front-end output.
	 *
	 * @param array $args     Display arguments.
	 * @param array $instance Settings for this widget.
	 */
	public function widget( $args, $instance ) {
		$context  = is_array( $instance ) ? $instance : array();
		$instance = $this->normalize( $instance );
		$rules    = Settings::rules( $context );

		echo wp_kses_post( $args['before_widget'] );
		if ( '' !== $instance['title'] ) {
			$title = apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base );
			echo wp_kses_post( $args['before_title'] ) . esc_html( $title ) . wp_kses_post( $args['after_title'] );
		}
		if ( $instance['show_status'] ) {
			echo wp_kses( Renderer::status( $rules, null, isset( $context['calendar'] ) ? $context['calendar'] : '' ), Renderer::allowed_html() );
		}
		$html = Renderer::calendar(
			$rules,
			array(
				'months'   => $instance['months'],
				'nav'      => Plugin::nav( $instance['nav'] ),
				'calendar' => isset( $context['calendar'] ) ? $context['calendar'] : '',
			)
		);
		echo wp_kses( $html, Renderer::allowed_html() );
		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Widget form in the admin.
	 *
	 * @param array $instance Current settings.
	 * @return string
	 */
	public function form( $instance ) {
		$instance = $this->normalize( $instance );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'eigyo-calendar' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['title'] ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'months' ) ); ?>"><?php esc_html_e( 'Months to show', 'eigyo-calendar' ); ?></label>
			<select id="<?php echo esc_attr( $this->get_field_id( 'months' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'months' ) ); ?>">
				<?php for ( $i = 1; $i <= Settings::MAX_MONTHS; $i++ ) : ?>
					<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( $i, $instance['months'] ); ?>><?php echo esc_html( (string) $i ); ?></option>
				<?php endfor; ?>
			</select>
		</p>
		<p>
			<input type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'show_status' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'show_status' ) ); ?>" value="1" <?php checked( $instance['show_status'] ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'show_status' ) ); ?>"><?php esc_html_e( 'Show today\'s status above the calendar', 'eigyo-calendar' ); ?></label>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'nav' ) ); ?>"><?php esc_html_e( 'Previous and next month buttons', 'eigyo-calendar' ); ?></label>
			<select id="<?php echo esc_attr( $this->get_field_id( 'nav' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'nav' ) ); ?>">
				<option value="" <?php selected( '', $instance['nav'] ); ?>><?php esc_html_e( 'Same as the settings screen', 'eigyo-calendar' ); ?></option>
				<option value="1" <?php selected( '1', $instance['nav'] ); ?>><?php esc_html_e( 'Show', 'eigyo-calendar' ); ?></option>
				<option value="0" <?php selected( '0', $instance['nav'] ); ?>><?php esc_html_e( 'Hide', 'eigyo-calendar' ); ?></option>
			</select>
		</p>
		<?php
		return '';
	}

	/**
	 * Sanitizes the widget settings.
	 *
	 * @param array $new_instance New settings.
	 * @param array $old_instance Old settings.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		return array(
			'title'       => isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '',
			'months'      => isset( $new_instance['months'] ) ? max( 1, min( Settings::MAX_MONTHS, absint( $new_instance['months'] ) ) ) : 1,
			'show_status' => ! empty( $new_instance['show_status'] ),
			'nav'         => self::nav_value( isset( $new_instance['nav'] ) ? $new_instance['nav'] : '' ),
		);
	}

	/**
	 * Fills in defaults.
	 *
	 * @param array $instance Settings.
	 * @return array
	 */
	private function normalize( $instance ) {
		$instance = is_array( $instance ) ? $instance : array();
		return array(
			'title'       => isset( $instance['title'] ) ? (string) $instance['title'] : __( 'Business days', 'eigyo-calendar' ),
			'months'      => isset( $instance['months'] ) ? max( 1, min( Settings::MAX_MONTHS, absint( $instance['months'] ) ) ) : 1,
			'show_status' => isset( $instance['show_status'] ) ? (bool) $instance['show_status'] : true,
			'nav'         => self::nav_value( isset( $instance['nav'] ) ? $instance['nav'] : '' ),
		);
	}

	/**
	 * The buttons setting of a widget: '' (same as the settings screen), '1' (show) or '0' (hide).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function nav_value( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		return in_array( $value, array( '1', '0' ), true ) ? $value : '';
	}
}
