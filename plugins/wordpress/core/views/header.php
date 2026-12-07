<?php
/**
 * The top of each screen: title, optional back link, primary action, the one-time message.
 *
 * @package AuditYourStore
 *
 * @var string $audity_title  Screen title.
 * @var array  $audity_back   Optional [ label, url ].
 * @var array  $audity_action Optional [ label, url ] (the screen's primary action).
 */

defined( 'ABSPATH' ) || exit;

$audity_flash = get_transient( 'audity_flash_' . get_current_user_id() );
if ( $audity_flash ) {
	delete_transient( 'audity_flash_' . get_current_user_id() );
}
?>
<div class="wrap audity-wrap">
	<?php if ( ! empty( $audity_back ) ) : ?>
		<p class="audity-back"><a href="<?php echo esc_url( $audity_back[1] ); ?>">&larr; <?php echo esc_html( $audity_back[0] ); ?></a></p>
	<?php endif; ?>
	<div class="audity-head">
		<h1 class="wp-heading-inline"><?php echo esc_html( $audity_title ); ?></h1>
		<?php if ( ! empty( $audity_action ) ) : ?>
			<a class="page-title-action" href="<?php echo esc_url( $audity_action[1] ); ?>"><?php echo esc_html( $audity_action[0] ); ?></a>
		<?php endif; ?>
	</div>
	<hr class="wp-header-end">
	<?php if ( is_array( $audity_flash ) && ! empty( $audity_flash['text'] ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( 'error' === $audity_flash['type'] ? 'error' : ( 'success' === $audity_flash['type'] ? 'success' : 'info' ) ); ?> is-dismissible" role="<?php echo esc_attr( 'error' === $audity_flash['type'] ? 'alert' : 'status' ); ?>"><p><?php echo esc_html( $audity_flash['text'] ); ?></p></div>
	<?php endif; ?>
	<div class="audity-live" role="status" aria-live="polite" id="audity-live"></div>
