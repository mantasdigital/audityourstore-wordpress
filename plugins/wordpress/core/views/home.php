<?php
/**
 * Home: "Is it working?", the ONE next step (with the setup steps), progress, score, results, recent activity.
 *
 * @package AuditYourStore
 *
 * @var array $st State from AUDITY_Core_Admin::state().
 */

defined( 'ABSPATH' ) || exit;

$audity_kind   = AUDITY_Core_Admin::next_kind( $st );
$audity_steps  = AUDITY_Core_Admin::setup_steps( $st );
$audity_done_n = count( array_filter( $audity_steps ) );
$audity_post   = admin_url( 'admin-post.php' );
$audity_name   = $st['bundle'] ? 'AuditYourStore' : 'AuditYourStore A/B Testing';

AUDITY_Core_Admin::view( 'header', array( 'audity_title' => $audity_name ) );

/**
 * A form button that posts one admin action.
 *
 * @param string $action Action (also the nonce action).
 * @param string $label  Button words.
 * @param string $class  Button class.
 * @param array  $fields Hidden fields.
 */
$audity_button = function ( $action, $label, $class = 'button button-primary button-hero', $fields = array() ) use ( $audity_post ) {
	echo '<form method="post" action="' . esc_url( $audity_post ) . '" class="audity-inline-form">';
	echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( $action );
	foreach ( $fields as $k => $v ) {
		echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	echo '<button type="submit" class="' . esc_attr( $class ) . '" data-audity-once>' . esc_html( $label ) . '</button></form>';
};
?>
<?php AUDITY_Core_Admin::view( 'test-winner', array( 'audity_tests' => $st['tests'] ) ); ?>
<?php if ( 'connected' === $st['status'] || 'reconnect' === $st['status'] ) : ?>
	<?php $audity_problem = AUDITY_Core_Admin::first_problem( $st ); ?>
	<section class="audity-card audity-status <?php echo esc_attr( $audity_problem ? 'is-bad' : 'is-good' ); ?>" aria-label="<?php esc_attr_e( 'Is it working?', 'audityourstore' ); ?>">
		<p class="audity-status-line">
			<span class="dashicons <?php echo esc_attr( $audity_problem ? 'dashicons-warning' : 'dashicons-yes-alt' ); ?>" aria-hidden="true"></span>
			<strong><?php echo $audity_problem ? esc_html__( 'Needs a look:', 'audityourstore' ) : esc_html__( 'Everything is working', 'audityourstore' ); ?></strong>
			<?php echo esc_html( $audity_problem ); ?>
		</p>
		<details class="audity-status-details">
			<summary><?php esc_html_e( 'Details', 'audityourstore' ); ?></summary>
			<?php
			$audity_running = 0;
			foreach ( (array) $st['tests'] as $audity_t ) {
				if ( isset( $audity_t['status'] ) && 'running' === $audity_t['status'] ) {
					++$audity_running;
				}
			}
			$audity_facts = array(
				array( __( 'Test script on your site', 'audityourstore' ), $st['live'] ? ( empty( $st['me']['running'] ) ? __( 'On (it shows the version you keep)', 'audityourstore' ) : __( 'On (a test is running)', 'audityourstore' ) ) : __( 'Off (no test is running, so nothing is added to your pages)', 'audityourstore' ), true ),
				/* translators: %d: number of running tests. */
				array( __( 'Tests running', 'audityourstore' ), sprintf( _n( '%d test', '%d tests', $audity_running, 'audityourstore' ), $audity_running ), true ),
				array( __( 'Orders counted', 'audityourstore' ), class_exists( 'WooCommerce' ) ? __( 'Yes, by WooCommerce, while a test runs', 'audityourstore' ) : __( 'No shop found (WooCommerce is not active)', 'audityourstore' ), true ),
			);
			if ( $st['bundle'] ) {
				$audity_facts[] = array( __( 'Last audit', 'audityourstore' ), ! empty( $st['points']['measuredAt'] ) ? AUDITY_Core_Copy::date( $st['points']['measuredAt'] ) : __( 'None yet', 'audityourstore' ), true );
			}
			?>
			<dl class="audity-facts">
				<?php foreach ( $audity_facts as $audity_f ) : ?>
					<div><dt><?php echo esc_html( $audity_f[0] ); ?></dt><dd><?php echo esc_html( $audity_f[1] ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
		</details>
	</section>
<?php endif; ?>

<section class="audity-card audity-next" aria-labelledby="audity-next-title" data-audity-kind="<?php echo esc_attr( $audity_kind ); ?>">
	<?php if ( 'connected' === $st['status'] && $audity_done_n < count( $audity_steps ) ) : ?>
		<div class="audity-steps">
			<p class="audity-eyebrow">
				<?php
				/* translators: 1: step number, 2: number of steps. */
				echo esc_html( sprintf( __( 'Next step (%1$d of %2$d)', 'audityourstore' ), min( $audity_done_n + 1, count( $audity_steps ) ), count( $audity_steps ) ) );
				?>
			</p>
			<ol class="audity-dots" aria-label="<?php esc_attr_e( 'Setup steps', 'audityourstore' ); ?>">
				<?php foreach ( $audity_steps as $audity_label => $audity_ok ) : ?>
					<li class="<?php echo esc_attr( $audity_ok ? 'is-done' : '' ); ?>"><span class="screen-reader-text"><?php echo esc_html( $audity_label . ': ' . ( $audity_ok ? __( 'done', 'audityourstore' ) : __( 'not done yet', 'audityourstore' ) ) ); ?></span><span aria-hidden="true" title="<?php echo esc_attr( $audity_label ); ?>"></span></li>
				<?php endforeach; ?>
			</ol>
		</div>
	<?php else : ?>
		<p class="audity-eyebrow"><?php esc_html_e( 'Next step', 'audityourstore' ); ?></p>
	<?php endif; ?>

	<?php if ( 'connect' === $audity_kind ) : ?>
		<?php
		$audity_cache = AUDITY_Core_Cache::detected();
		$audity_email = $st['email'] ? $st['email'] : get_option( 'admin_email' );
		?>
		<h2 id="audity-next-title"><?php echo $st['bundle'] ? esc_html__( 'Connect your site to get your free audit', 'audityourstore' ) : esc_html__( 'Connect your site to start your free test', 'audityourstore' ); ?></h2>
		<?php if ( 'expired' === $st['status'] ) : ?>
			<p class="audity-warn"><?php esc_html_e( 'The confirm link expired. Connect again and we send a new one.', 'audityourstore' ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( $audity_post ); ?>" class="audity-connect" novalidate>
			<input type="hidden" name="action" value="audity_connect">
			<?php wp_nonce_field( 'audity_connect' ); ?>
			<p>
				<label for="audity-email"><strong><?php esc_html_e( 'Your email', 'audityourstore' ); ?></strong></label><br>
				<input type="email" id="audity-email" name="audity_email" class="regular-text" required autocomplete="email" value="<?php echo esc_attr( $audity_email ); ?>" aria-describedby="audity-email-help">
				<br><span id="audity-email-help" class="description"><?php esc_html_e( 'Results and previews go to this email. The account belongs to whoever confirms this email. You can change it.', 'audityourstore' ); ?></span>
			</p>
			<p><strong><?php esc_html_e( 'Your site', 'audityourstore' ); ?></strong><br><code><?php echo esc_html( home_url( '/' ) ); ?></code></p>
			<p class="audity-check">
				<input type="checkbox" id="audity-terms" name="audity_terms" value="1" required>
				<label for="audity-terms">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: 1: Terms link, 2: Privacy Policy link. */
							esc_html__( 'I agree to the %1$s and the %2$s', 'audityourstore' ),
							'<a href="' . esc_url( AUDITY_API_BASE . '/terms' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Terms', 'audityourstore' ) . '</a>',
							'<a href="' . esc_url( AUDITY_API_BASE . '/privacy' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy Policy', 'audityourstore' ) . '</a>'
						),
						array(
							'a' => array(
								'href'   => array(),
								'target' => array(),
								'rel'    => array(),
							),
						)
					);
					?>
				</label>
			</p>
			<p class="audity-check">
				<input type="checkbox" id="audity-marketing" name="audity_marketing" value="1">
				<label for="audity-marketing"><?php esc_html_e( 'Send me tips and offers by email', 'audityourstore' ); ?></label>
			</p>
			<?php foreach ( $audity_cache as $audity_id => $audity_cname ) : ?>
				<p class="audity-check">
					<input type="checkbox" id="audity-cache-<?php echo esc_attr( $audity_id ); ?>" name="audity_cache[]" value="<?php echo esc_attr( $audity_id ); ?>" checked>
					<label for="audity-cache-<?php echo esc_attr( $audity_id ); ?>">
						<?php
						/* translators: %s: a cache plugin name. */
						echo esc_html( sprintf( __( 'Tell %s not to delay or combine our test script (recommended). You can undo this in Settings.', 'audityourstore' ), $audity_cname ) );
						?>
					</label>
				</p>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'What we send now: your site address, its name, its time zone and this email. Why: to make your account and send you the confirm link. Nothing is sent before you press the button.', 'audityourstore' ); ?></p>
			<p><button type="submit" class="button button-primary button-hero" data-audity-once><?php echo $st['bundle'] ? esc_html__( 'Connect and get my free audit', 'audityourstore' ) : esc_html__( 'Connect my site', 'audityourstore' ); ?></button></p>
		</form>

	<?php elseif ( 'confirm_email' === $audity_kind ) : ?>
		<h2 id="audity-next-title"><?php esc_html_e( 'Check your email', 'audityourstore' ); ?></h2>
		<p>
			<?php
			/* translators: %s: email address. */
			echo esc_html( sprintf( __( 'We sent a link to %s. Open it and press Confirm. This page updates by itself.', 'audityourstore' ), $st['email'] ) );
			?>
		</p>
		<p class="audity-waiting" data-audity-poll="connect"><span class="spinner is-active" aria-hidden="true"></span> <?php esc_html_e( 'Waiting for your confirm...', 'audityourstore' ); ?></p>
		<div class="audity-row">
			<?php $audity_button( 'audity_check_email', __( 'I pressed Confirm', 'audityourstore' ), 'button button-primary' ); ?>
			<?php if ( time() - (int) $st['signup_at'] >= 60 ) : ?>
				<?php
				$audity_button(
					'audity_connect',
					__( 'Send the email again', 'audityourstore' ),
					'button',
					array(
						'audity_email'     => $st['email'],
						'audity_terms'     => '1',
						'audity_marketing' => AUDITY_Core_Settings::get( 'marketing' ) ? '1' : '',
					)
				);
				?>
			<?php else : ?>
				<span class="description"><?php esc_html_e( 'You can send it again in a minute.', 'audityourstore' ); ?></span>
			<?php endif; ?>
			<?php $audity_button( 'audity_restart_connect', __( 'Change email', 'audityourstore' ), 'button-link' ); ?>
		</div>
		<p class="description"><?php esc_html_e( 'No email? Look in spam or promotions. The link works for 7 days.', 'audityourstore' ); ?></p>

	<?php elseif ( 'reconnect' === $audity_kind ) : ?>
		<h2 id="audity-next-title"><?php esc_html_e( 'Connect your site again', 'audityourstore' ); ?></h2>
		<p><?php esc_html_e( 'This site was disconnected from your account. Your tests do not show on your site until you connect again.', 'audityourstore' ); ?></p>
		<?php $audity_button( 'audity_disconnect', __( 'Start again', 'audityourstore' ) ); ?>

	<?php else : ?>
		<?php
		$audity_next = (array) apply_filters( 'audity_core_next_step', array(), $audity_kind, $st );
		if ( empty( $audity_next ) ) {
			switch ( $audity_kind ) {
				case 'review_changes':
					$audity_next = array(
						/* translators: %d: number of changes. */
						'title' => sprintf( _n( '%d change is ready for you to check.', '%d changes are ready for you to check.', (int) $st['ready'], 'audityourstore' ), (int) $st['ready'] ),
						'why'   => _n( 'It was prepared on a copy. Nothing is live until you approve it.', 'They were prepared on a copy. Nothing is live until you approve.', (int) $st['ready'], 'audityourstore' ),
						'label' => __( 'Review the changes', 'audityourstore' ),
						'url'   => admin_url( 'admin.php?page=audity-approvals' ),
					);
					break;
				case 'start_test':
					$audity_next = array(
						'title' => __( 'Your test is ready to start.', 'audityourstore' ),
						'why'   => __( 'Check its preview first. Then half your visitors see the new version.', 'audityourstore' ),
						'label' => __( 'Go to your tests', 'audityourstore' ),
						'url'   => admin_url( 'admin.php?page=audity-tests' ),
					);
					break;
				case 'first_test':
					$audity_next = array(
						'title' => __( 'Make your first test.', 'audityourstore' ),
						'why'   => __( 'Pick a part of a page, change it for half your visitors, and see which version gets more sales or sign-ups.', 'audityourstore' ),
						'label' => __( 'Make a test', 'audityourstore' ),
						'url'   => AUDITY_Core_Admin::screen_url( 'audity-tests', array( 'edit' => 'new' ) ),
					);
					break;
				default:
					$audity_next = array(
						'title' => __( 'Everything is set up.', 'audityourstore' ),
						'why'   => __( 'Your test is running. We show the result here when it is clear.', 'audityourstore' ),
						'label' => __( 'See your tests', 'audityourstore' ),
						'url'   => admin_url( 'admin.php?page=audity-tests' ),
					);
			}
		}
		?>
		<h2 id="audity-next-title"><?php echo esc_html( $audity_next['title'] ); ?></h2>
		<?php if ( ! empty( $audity_next['why'] ) ) : ?>
			<p><?php echo esc_html( $audity_next['why'] ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $audity_next['stages'] ) ) : ?>
			<ol class="audity-stages" data-audity-poll="audit">
				<?php foreach ( $audity_next['stages'] as $audity_stage => $audity_state ) : ?>
					<li class="is-<?php echo esc_attr( $audity_state ); ?>"><?php echo esc_html( $audity_stage ); ?></li>
				<?php endforeach; ?>
			</ol>
			<p class="description"><?php esc_html_e( 'You can leave this page. The result shows here and in Points when it is ready.', 'audityourstore' ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $audity_next['action'] ) ) : ?>
			<?php $audity_button( $audity_next['action'], $audity_next['label'] ); ?>
		<?php elseif ( ! empty( $audity_next['url'] ) ) : ?>
			<p><a class="button button-primary button-hero" data-audity-track="next_step" href="<?php echo esc_url( $audity_next['url'] ); ?>"><?php echo esc_html( $audity_next['label'] ); ?></a></p>
		<?php endif; ?>
		<?php if ( ! empty( $audity_next['note'] ) ) : ?>
			<p class="description"><?php echo esc_html( $audity_next['note'] ); ?></p>
		<?php endif; ?>
	<?php endif; ?>
</section>

<?php do_action( 'audity_core_home_middle', $st ); ?>

<?php AUDITY_Core_Funnel::card( $st ); ?>

<?php if ( 'connected' === $st['status'] ) : ?>
	<?php $audity_me = (array) $st['me']; ?>
	<section class="audity-card" aria-labelledby="audity-results-title">
		<h2 id="audity-results-title"><?php esc_html_e( 'Your A/B testing', 'audityourstore' ); ?></h2>
		<?php echo wp_kses_post( AUDITY_Core_Api::limit_notice( $audity_me ) ); ?>
		<?php if ( isset( $audity_me['visitors'] ) ) : ?>
			<p>
				<?php
				if ( null !== $audity_me['visitorsCap'] && '' !== $audity_me['visitorsCap'] ) {
					/* translators: 1: visitors this month, 2: monthly limit. */
					echo esc_html( sprintf( __( 'Tested visitors this month: %1$s of %2$s.', 'audityourstore' ), number_format_i18n( (int) $audity_me['visitors'] ), number_format_i18n( (int) $audity_me['visitorsCap'] ) ) );
				} else {
					/* translators: %s: visitors this month. */
					echo esc_html( sprintf( __( 'Tested visitors this month: %s.', 'audityourstore' ), number_format_i18n( (int) $audity_me['visitors'] ) ) );
				}
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=audity-settings#audity-plan' ) ); ?>"><?php esc_html_e( 'Plan and usage', 'audityourstore' ); ?></a>
			</p>
		<?php endif; ?>
		<?php if ( empty( $st['tests'] ) ) : ?>
			<p><?php esc_html_e( 'No tests yet.', 'audityourstore' ); ?> <a data-audity-track="test_new" href="<?php echo esc_url( AUDITY_Core_Admin::screen_url( 'audity-tests', array( 'edit' => 'new' ) ) ); ?>"><?php esc_html_e( 'Make a test', 'audityourstore' ); ?></a></p>
		<?php else : ?>
			<ul class="audity-mini-list">
				<?php foreach ( array_slice( (array) $st['tests'], 0, 3 ) as $audity_t ) : ?>
					<li><strong><?php echo esc_html( isset( $audity_t['name'] ) ? $audity_t['name'] : '' ); ?></strong> <span class="audity-pill is-<?php echo esc_attr( isset( $audity_t['stage'] ) ? $audity_t['stage'] : 'draft' ); ?>"><?php echo esc_html( isset( $audity_t['words'] ) ? $audity_t['words'] : '' ); ?></span></li>
				<?php endforeach; ?>
			</ul>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=audity-tests' ) ); ?>"><?php esc_html_e( 'All tests', 'audityourstore' ); ?></a></p>
		<?php endif; ?>
	</section>

	<?php $audity_recent = AUDITY_Core_Settings::recent( 5 ); ?>
	<?php if ( $audity_recent ) : ?>
		<section class="audity-card" aria-labelledby="audity-activity-title">
			<h2 id="audity-activity-title"><?php esc_html_e( 'Recent activity', 'audityourstore' ); ?></h2>
			<ul class="audity-activity">
				<?php foreach ( $audity_recent as $audity_a ) : ?>
					<li>
						<?php if ( ! empty( $audity_a['link'] ) ) : ?>
							<?php
							// Stored as "<screen>&<view args>": rebuilt with the screen nonce so the screen keeps the view.
							$audity_parts = explode( '&', (string) $audity_a['link'], 2 );
							$audity_largs = array();
							wp_parse_str( isset( $audity_parts[1] ) ? $audity_parts[1] : '', $audity_largs );
							?>
							<a href="<?php echo esc_url( AUDITY_Core_Admin::screen_url( $audity_parts[0], $audity_largs ) ); ?>"><?php echo esc_html( $audity_a['text'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $audity_a['text'] ); ?>
						<?php endif; ?>
						<span class="description"><?php echo esc_html( AUDITY_Core_Copy::ago( $audity_a['t'] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>
<?php endif; ?>
</div>
