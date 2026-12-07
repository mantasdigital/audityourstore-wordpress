<?php
/**
 * Approvals: Ready for you | Being prepared | History, and one change's preview (?change=<id>).
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

$audity_base = admin_url( 'admin.php?page=audity-approvals' );
// Read-only screen choice from the address.
$audity_seg    = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : 'ready'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$audity_change = isset( $_GET['change'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['change'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$audity_seg    = in_array( $audity_seg, array( 'ready', 'prepared', 'history' ), true ) ? $audity_seg : 'ready';

if ( ! AUDITY_Core_Settings::connected() ) {
	AUDITY_Core_Admin::view( 'header', array( 'audity_title' => __( 'Approvals', 'audityourstore' ) ) );
	echo '<div class="audity-card"><p>' . esc_html( AUDITY_Core_Copy::words( 'not_connected' ) ) . '</p></div></div>';
	return;
}

$audity_all = AUDITY_Core_Approvals::all();
$audity_by  = array(
	'ready'    => array(),
	'prepared' => array(),
	'history'  => array(),
);
foreach ( $audity_all['changes'] as $audity_c ) {
	$audity_by[ $audity_c['group'] ][] = $audity_c;
}

$audity_title_of = function ( $c ) {
	if ( '' !== $c['title'] ) {
		return $c['title'];
	}
	$path = (string) wp_parse_url( $c['page'], PHP_URL_PATH );
	/* translators: %s: a page address. */
	return sprintf( __( 'A change to %s', 'audityourstore' ), '' !== $path ? $path : '/' );
};

if ( '' !== $audity_change ) {
	$audity_found = null;
	$audity_list  = array_merge( $audity_by['ready'], $audity_by['prepared'], $audity_by['history'] );
	foreach ( $audity_list as $audity_i => $audity_c ) {
		if ( $audity_c['id'] === $audity_change ) {
			$audity_found = $audity_c;
			$audity_pos   = $audity_i;
		}
	}
	AUDITY_Core_Admin::view(
		'header',
		array(
			'audity_title' => $audity_found ? $audity_title_of( $audity_found ) : __( 'Change not found', 'audityourstore' ),
			'audity_back'  => array( __( 'Approvals', 'audityourstore' ), $audity_base ),
		)
	);
	if ( ! $audity_found ) {
		echo '<div class="audity-card"><p>' . esc_html__( 'This change was not found. It may have been removed.', 'audityourstore' ) . '</p></div></div>';
		return;
	}
	$audity_has_pics = ! empty( $audity_found['previews']['after'] );
	?>
	<div class="audity-preview-layout">
		<section class="audity-card audity-preview" aria-label="<?php esc_attr_e( 'Preview', 'audityourstore' ); ?>">
			<div class="audity-row audity-toggles">
				<div role="group" aria-label="<?php esc_attr_e( 'Device', 'audityourstore' ); ?>" class="audity-seg" data-audity-device>
					<?php foreach ( array( 'desktop' => __( 'Computer', 'audityourstore' ), 'tablet' => __( 'Tablet', 'audityourstore' ), 'phone' => __( 'Phone', 'audityourstore' ) ) as $audity_d => $audity_label ) : ?>
						<button type="button" class="button" data-device="<?php echo esc_attr( $audity_d ); ?>" aria-pressed="<?php echo esc_attr( 'desktop' === $audity_d ? 'true' : 'false' ); ?>"><?php echo esc_html( $audity_label ); ?></button>
					<?php endforeach; ?>
				</div>
			</div>
			<?php if ( $audity_has_pics ) : ?>
				<?php foreach ( array( 'desktop', 'tablet', 'phone' ) as $audity_d ) : ?>
					<div class="audity-shots" data-device-panel="<?php echo esc_attr( $audity_d ); ?>" <?php echo esc_attr( 'desktop' === $audity_d ? '' : 'hidden' ); ?>>
						<figure>
							<figcaption><?php esc_html_e( 'Your page today', 'audityourstore' ); ?></figcaption>
							<?php if ( ! empty( $audity_found['previews']['before'][ $audity_d ] ) ) : ?>
								<img src="<?php echo esc_url( $audity_found['previews']['before'][ $audity_d ] ); ?>" alt="<?php esc_attr_e( 'Your page today', 'audityourstore' ); ?>" loading="lazy">
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'No picture for this screen size.', 'audityourstore' ); ?></p>
							<?php endif; ?>
						</figure>
						<figure>
							<figcaption><?php esc_html_e( 'New version', 'audityourstore' ); ?></figcaption>
							<?php if ( ! empty( $audity_found['previews']['after'][ $audity_d ] ) ) : ?>
								<img src="<?php echo esc_url( $audity_found['previews']['after'][ $audity_d ] ); ?>" alt="<?php esc_attr_e( 'New version', 'audityourstore' ); ?>" loading="lazy">
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'No picture for this screen size.', 'audityourstore' ); ?></p>
							<?php endif; ?>
						</figure>
					</div>
				<?php endforeach; ?>
			<?php else : ?>
				<p class="audity-empty"><?php esc_html_e( 'The pictures of this change are still being made. Look again in a few minutes.', 'audityourstore' ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $audity_found['page'] ) : ?>
				<p><a href="<?php echo esc_url( $audity_found['page'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open this page on your site', 'audityourstore' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a></p>
			<?php endif; ?>
		</section>
		<aside class="audity-card audity-decide" aria-label="<?php esc_attr_e( 'Your decision', 'audityourstore' ); ?>">
			<h2><?php esc_html_e( 'What changes and why', 'audityourstore' ); ?></h2>
			<?php if ( '' !== $audity_found['summary'] ) : ?>
				<p><?php echo esc_html( $audity_found['summary'] ); ?></p>
			<?php endif; ?>
			<?php if ( $audity_found['lines'] ) : ?>
				<ul class="audity-bullets">
					<?php foreach ( $audity_found['lines'] as $audity_line ) : ?>
						<li><?php echo esc_html( $audity_line ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p class="description"><?php echo esc_html( AUDITY_Core_Approvals::source_words( $audity_found['source'] ) ); ?> · <?php echo esc_html( AUDITY_Core_Approvals::status_words( $audity_found['status'] ) ); ?></p>
			<?php if ( 'ready' === $audity_found['group'] && 'approved' !== $audity_found['status'] ) : ?>
				<p><?php esc_html_e( 'You approve it in your AuditYourStore account, signed in. That way only you can make a change live.', 'audityourstore' ); ?></p>
				<p><a class="button button-primary button-hero" data-audity-track="approve_open" href="<?php echo esc_url( AUDITY_Core_Approvals::approve_url( $audity_found['id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Approve on AuditYourStore', 'audityourstore' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="audity_refresh_changes">
					<?php wp_nonce_field( 'audity_refresh_changes' ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'I approved it: check again', 'audityourstore' ); ?></button>
				</form>
			<?php elseif ( '' !== $audity_found['approvedAt'] ) : ?>
				<p>
					<?php
					/* translators: 1: date, 2: email. */
					echo esc_html( sprintf( __( 'Approved on %1$s by %2$s.', 'audityourstore' ), AUDITY_Core_Copy::date( $audity_found['approvedAt'] ), $audity_found['approvedBy'] ) );
					?>
				</p>
			<?php endif; ?>
			<?php
			/**
			 * The all-in-one plugin's copy step (6 Dec d): make a copy, preview, publish, undo.
			 *
			 * @param array $audity_found The change.
			 */
			do_action( 'audity_core_change_decide', $audity_found );
			?>
			<?php
			$audity_prev = isset( $audity_pos ) && $audity_pos > 0 ? $audity_list[ $audity_pos - 1 ] : null;
			$audity_next = isset( $audity_pos ) && $audity_pos < count( $audity_list ) - 1 ? $audity_list[ $audity_pos + 1 ] : null;
			?>
			<nav class="audity-row audity-prevnext" aria-label="<?php esc_attr_e( 'Other changes', 'audityourstore' ); ?>">
				<?php if ( $audity_prev ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'change', $audity_prev['id'], $audity_base ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'audityourstore' ); ?></a>
				<?php endif; ?>
				<?php if ( $audity_next ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'change', $audity_next['id'], $audity_base ) ); ?>"><?php esc_html_e( 'Next', 'audityourstore' ); ?> &rarr;</a>
				<?php endif; ?>
			</nav>
		</aside>
	</div>
	</div>
	<?php
	return;
}

AUDITY_Core_Admin::view( 'header', array( 'audity_title' => __( 'Approvals', 'audityourstore' ) ) );
if ( ! $audity_all['ok'] && '' !== $audity_all['error'] ) {
	echo '<div class="notice notice-warning"><p>' . esc_html( $audity_all['error'] ) . '</p></div>';
}
$audity_segs = array(
	'ready'    => __( 'Ready for you', 'audityourstore' ),
	'prepared' => __( 'Being prepared', 'audityourstore' ),
	'history'  => __( 'History', 'audityourstore' ),
);
?>
<?php
// Done for you (the all-in-one plugin only): the setups bought on AuditYourStore. Each change is reviewed and
// approved there, signed in; this screen only links to it.
$audity_dfy = class_exists( 'AUDITY_Bundle' ) ? AUDITY_Bundle::ai_setup() : array( 'orders' => array() );
if ( ! empty( $audity_dfy['orders'] ) ) :
	?>
	<section class="audity-card audity-dfy" aria-labelledby="audity-dfy-h">
		<h2 id="audity-dfy-h"><?php esc_html_e( 'Done for you', 'audityourstore' ); ?></h2>
		<p class="description"><?php esc_html_e( 'The AI prepares each change on a copy and checks it. You see a preview and approve it on AuditYourStore. Nothing goes live until you approve, and you can undo it any time.', 'audityourstore' ); ?></p>
		<ul class="audity-dfy-list">
			<?php foreach ( $audity_dfy['orders'] as $audity_o ) : ?>
				<li class="audity-row" data-audity-dfy>
					<span>
						<?php
						if ( $audity_o['ready'] > 0 ) {
							/* translators: %d: number of changes ready to look at. */
							echo esc_html( sprintf( _n( 'Ready for you: %d change', 'Ready for you: %d changes', $audity_o['ready'], 'audityourstore' ), $audity_o['ready'] ) );
						} elseif ( 'paid' === $audity_o['status'] ) {
							esc_html_e( 'Being prepared, or live as a test', 'audityourstore' );
						} else {
							esc_html_e( 'Finished', 'audityourstore' );
						}
						?>
					</span>
					<a class="button<?php echo esc_attr( $audity_o['ready'] > 0 ? ' button-primary' : '' ); ?>" data-audity-track="ai_setup_open" href="<?php echo esc_url( $audity_o['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Review on AuditYourStore', 'audityourstore' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>
<nav class="audity-seg" aria-label="<?php esc_attr_e( 'Show', 'audityourstore' ); ?>">
	<?php foreach ( $audity_segs as $audity_k => $audity_label ) : ?>
		<a class="button<?php echo $audity_k === $audity_seg ? ' is-current' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'show', $audity_k, $audity_base ) ); ?>" <?php echo $audity_k === $audity_seg ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $audity_label . ' (' . count( $audity_by[ $audity_k ] ) . ')' ); ?></a>
	<?php endforeach; ?>
</nav>
<?php if ( empty( $audity_by[ $audity_seg ] ) ) : ?>
	<div class="audity-card audity-empty">
		<p>
			<?php
			echo 'ready' === $audity_seg
				? esc_html__( 'Nothing waiting for you. When a change is prepared for your site, it shows here first, and nothing goes live before you approve it.', 'audityourstore' )
				: ( 'prepared' === $audity_seg ? esc_html__( 'Nothing is being prepared right now.', 'audityourstore' ) : esc_html__( 'No changes yet.', 'audityourstore' ) );
			?>
		</p>
	</div>
<?php else : ?>
	<ul class="audity-changes">
		<?php foreach ( $audity_by[ $audity_seg ] as $audity_c ) : ?>
			<li class="audity-card audity-change">
				<h2><a href="<?php echo esc_url( add_query_arg( 'change', $audity_c['id'], $audity_base ) ); ?>"><?php echo esc_html( $audity_title_of( $audity_c ) ); ?></a></h2>
				<p class="description">
					<?php echo esc_html( AUDITY_Core_Approvals::source_words( $audity_c['source'] ) ); ?> ·
					<?php echo esc_html( AUDITY_Core_Approvals::status_words( $audity_c['status'] ) ); ?> ·
					<?php echo esc_html( AUDITY_Core_Copy::ago( $audity_c['created'] ) ); ?>
				</p>
				<?php if ( '' !== $audity_c['summary'] ) : ?>
					<p><?php echo esc_html( $audity_c['summary'] ); ?></p>
				<?php endif; ?>
				<?php do_action( 'audity_core_change_card', $audity_c ); ?>
				<?php if ( 'ready' === $audity_c['group'] ) : ?>
					<p><a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'change', $audity_c['id'], $audity_base ) ); ?>"><?php esc_html_e( 'Review', 'audityourstore' ); ?></a></p>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
</div>
