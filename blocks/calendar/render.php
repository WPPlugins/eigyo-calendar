<?php
/**
 * Server-side render of the "Eigyo Calendar" block.
 *
 * @package EigyoCalendar
 *
 * @var array $attributes Block attributes.
 */

use TYStudio\EigyoCalendar\Plugin;
use TYStudio\EigyoCalendar\Renderer;
use TYStudio\EigyoCalendar\Settings;

defined( 'ABSPATH' ) || exit;

$bdcal_attrs  = isset( $attributes ) ? (array) $attributes : array();
$bdcal_months = isset( $bdcal_attrs['months'] ) ? absint( $bdcal_attrs['months'] ) : 2;
$bdcal_html   = Renderer::calendar(
	Settings::rules( $bdcal_attrs ),
	array(
		'months'   => $bdcal_months,
		// '' = the setting of the settings screen.
		'nav'      => Plugin::nav( isset( $bdcal_attrs['nav'] ) ? (string) $bdcal_attrs['nav'] : '' ),
		'calendar' => isset( $bdcal_attrs['calendar'] ) ? $bdcal_attrs['calendar'] : '',
	)
);
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php echo wp_kses( $bdcal_html, Renderer::allowed_html() ); ?>
</div>
