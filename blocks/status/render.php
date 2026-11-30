<?php
/**
 * Server-side render of the "Eigyo Status" block.
 *
 * @package EigyoCalendar
 *
 * @var array $attributes Block attributes.
 */

use TYStudio\EigyoCalendar\Renderer;
use TYStudio\EigyoCalendar\Settings;

defined( 'ABSPATH' ) || exit;

$bdcal_attrs = isset( $attributes ) ? (array) $attributes : array();
$bdcal_html  = Renderer::status( Settings::rules( $bdcal_attrs ), null, isset( $bdcal_attrs['calendar'] ) ? $bdcal_attrs['calendar'] : '' );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php echo wp_kses( $bdcal_html, Renderer::allowed_html() ); ?>
</div>
