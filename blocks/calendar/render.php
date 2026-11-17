<?php
/**
 * Server-side render of the "Eigyo Calendar" block.
 *
 * @package EigyoCalendar
 *
 * @var array $attributes Block attributes.
 */

use TYStudio\EigyoCalendar\Renderer;
use TYStudio\EigyoCalendar\Settings;

defined( 'ABSPATH' ) || exit;

$bdcal_months = isset( $attributes['months'] ) ? absint( $attributes['months'] ) : 2;
$bdcal_html   = Renderer::calendar( Settings::rules( (array) $attributes ), array( 'months' => $bdcal_months ) );
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php echo wp_kses( $bdcal_html, Renderer::allowed_html() ); ?>
</div>
