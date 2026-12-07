<?php
/**
 * Designs: the page designs made for THIS site only (a design of another site in the same account is never listed).
 * Each opens on AuditYourStore, where you compare versions, comment and ask for a redraw.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

AUDITY_Core_Admin::view( 'header', array( 'audity_title' => __( 'Designs', 'audityourstore' ) ) );

if ( ! AUDITY_Core_Settings::connected() ) {
	echo '<div class="audity-card audity-empty"><p>' . esc_html( AUDITY_Core_Copy::words( 'not_connected' ) ) . '</p></div></div>';
	return;
}

$audity_res     = AUDITY_Core_Api::cached( 'audity_cache_designs', '/designs', 5 * MINUTE_IN_SECONDS, isset( $_GET['refresh'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only skips the cache.
$audity_designs = isset( $audity_res['data']['designs'] ) && is_array( $audity_res['data']['designs'] ) ? $audity_res['data']['designs'] : array();
if ( ! $audity_res['ok'] || ! empty( $audity_res['stale'] ) ) {
	echo '<div class="notice notice-warning"><p>' . esc_html( $audity_res['error'] ) . '</p></div>';
}
$audity_pages = array(
	'home'    => __( 'Home page', 'audityourstore' ),
	'product' => __( 'Product page', 'audityourstore' ),
);
?>
<?php if ( empty( $audity_designs ) ) : ?>
	<div class="audity-card audity-empty">
		<p><?php esc_html_e( 'No page designs for this site yet.', 'audityourstore' ); ?></p>
		<p class="description"><?php esc_html_e( 'A page design is a new look for your home or product page, drawn by our AI from your audit. When you have one for this site, it shows here.', 'audityourstore' ); ?></p>
	</div>
<?php else : ?>
	<ul class="audity-designs">
		<?php foreach ( $audity_designs as $audity_d ) : ?>
			<?php
			if ( ! is_array( $audity_d ) || empty( $audity_d['id'] ) ) {
				continue;
			}
			$audity_url   = isset( $audity_d['viewUrl'] ) && 0 === strpos( (string) $audity_d['viewUrl'], AUDITY_API_BASE . '/' ) ? (string) $audity_d['viewUrl'] : '';
			$audity_names = array();
			foreach ( isset( $audity_d['pages'] ) && is_array( $audity_d['pages'] ) ? $audity_d['pages'] : array() as $audity_pg ) {
				$audity_names[] = isset( $audity_pages[ $audity_pg ] ) ? $audity_pages[ $audity_pg ] : ucfirst( sanitize_text_field( (string) $audity_pg ) );
			}
			?>
			<li class="audity-card audity-design">
				<h2><?php echo esc_html( $audity_names ? implode( ' + ', $audity_names ) : __( 'Page design', 'audityourstore' ) ); ?></h2>
				<p>
					<span class="audity-pill"><?php echo esc_html( isset( $audity_d['statusWords'] ) ? sanitize_text_field( (string) $audity_d['statusWords'] ) : '' ); ?></span>
				</p>
				<p class="description">
					<?php
					$audity_bits = array();
					if ( ! empty( $audity_d['version'] ) ) {
						/* translators: %d: version number. */
						$audity_bits[] = sprintf( __( 'Version %d', 'audityourstore' ), (int) $audity_d['version'] );
					}
					if ( isset( $audity_d['changesLeft'] ) ) {
						/* translators: %d: redraws left. */
						$audity_bits[] = sprintf( _n( '%d redraw left', '%d redraws left', (int) $audity_d['changesLeft'], 'audityourstore' ), (int) $audity_d['changesLeft'] );
					}
					if ( ! empty( $audity_d['createdAt'] ) ) {
						$audity_bits[] = AUDITY_Core_Copy::date( (string) $audity_d['createdAt'] );
					}
					echo esc_html( implode( ' · ', $audity_bits ) );
					?>
				</p>
				<?php if ( '' !== $audity_url ) : ?>
					<p><a class="button button-primary" href="<?php echo esc_url( $audity_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the design', 'audityourstore' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens on AuditYourStore in a new tab)', 'audityourstore' ); ?></span></a></p>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
</div>
