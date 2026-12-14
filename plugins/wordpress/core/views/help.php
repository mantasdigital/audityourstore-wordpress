<?php
/**
 * Help: ask a question (our help articles and an answer first), then, only if that did not solve it, a ticket to a
 * person; your tickets with their answers; getting started links and common questions.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

$audity_post      = admin_url( 'admin-post.php' );
$audity_connected = AUDITY_Core_Settings::connected();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which ticket is open, nothing is changed.
$audity_ticket_id = isset( $_GET['ticket'] ) ? sanitize_key( wp_unslash( $_GET['ticket'] ) ) : '';
$audity_thread    = ( $audity_connected && AUDITY_Core_Support::is_id( $audity_ticket_id ) ) ? AUDITY_Core_Support::thread( $audity_ticket_id ) : null;

if ( $audity_thread ) :
	AUDITY_Core_Admin::view(
		'header',
		array(
			'audity_title' => $audity_thread['ok'] ? $audity_thread['ticket']['subject'] : __( 'Help', 'audityourstore' ),
			'audity_back'  => array( __( 'Help', 'audityourstore' ), admin_url( 'admin.php?page=audity-help' ) ),
		)
	);
	$audity_who = array(
		'customer' => __( 'You', 'audityourstore' ),
		'ai'       => __( 'Answer from our help articles', 'audityourstore' ),
		'staff'    => __( 'AuditYourStore support', 'audityourstore' ),
	);
	?>
	<?php if ( ! $audity_thread['ok'] ) : ?>
		<section class="audity-card"><p><?php echo esc_html( $audity_thread['error'] ); ?></p></section>
	<?php else : ?>
		<section class="audity-card" aria-labelledby="audity-thread-title">
			<h2 id="audity-thread-title"><?php echo esc_html( $audity_thread['ticket']['words'] ); ?></h2>
			<ol class="audity-thread">
				<?php foreach ( $audity_thread['messages'] as $audity_m ) : ?>
					<li class="audity-thread-item is-<?php echo esc_attr( $audity_m['author'] ); ?>">
						<p class="audity-thread-who"><strong><?php echo esc_html( isset( $audity_who[ $audity_m['author'] ] ) ? $audity_who[ $audity_m['author'] ] : $audity_m['author'] ); ?></strong> <span class="description"><?php echo esc_html( '' !== $audity_m['at'] ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $audity_m['at'] ) ) : '' ); ?></span></p>
						<?php echo wp_kses_post( wpautop( esc_html( $audity_m['body'] ) ) ); ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
		<?php if ( $audity_thread['ticket']['can_reply'] ) : ?>
			<section class="audity-card">
				<form method="post" action="<?php echo esc_url( $audity_post ); ?>">
					<input type="hidden" name="action" value="audity_support_reply">
					<input type="hidden" name="audity_ticket" value="<?php echo esc_attr( $audity_thread['ticket']['id'] ); ?>">
					<?php wp_nonce_field( 'audity_support_reply' ); ?>
					<p><label for="audity-reply"><strong><?php esc_html_e( 'Add a reply', 'audityourstore' ); ?></strong></label></p>
					<textarea id="audity-reply" name="audity_body" rows="5" maxlength="5000" class="large-text" required></textarea>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Send reply', 'audityourstore' ); ?></button></p>
				</form>
				<form method="post" action="<?php echo esc_url( $audity_post ); ?>">
					<input type="hidden" name="action" value="audity_support_close">
					<input type="hidden" name="audity_ticket" value="<?php echo esc_attr( $audity_thread['ticket']['id'] ); ?>">
					<?php wp_nonce_field( 'audity_support_close' ); ?>
					<p><button type="submit" class="button"><?php esc_html_e( 'Solved: close the ticket', 'audityourstore' ); ?></button></p>
				</form>
			</section>
		<?php else : ?>
			<section class="audity-card"><p><?php esc_html_e( 'This ticket is closed. Ask a new question on Help if you need anything else.', 'audityourstore' ); ?></p></section>
		<?php endif; ?>
	<?php endif; ?>
	</div>
	<?php
	return;
endif;

AUDITY_Core_Admin::view( 'header', array( 'audity_title' => __( 'Help', 'audityourstore' ) ) );
$audity_state = $audity_connected ? AUDITY_Core_Support::state() : array();
$audity_list  = $audity_connected ? AUDITY_Core_Support::tickets() : null;
?>
<section class="audity-card" aria-labelledby="audity-ask-title">
	<h2 id="audity-ask-title"><?php esc_html_e( 'Ask a question', 'audityourstore' ); ?></h2>
	<?php if ( ! $audity_connected ) : ?>
		<p><?php esc_html_e( 'Connect the plugin on the Home screen to ask us here. Until then, read the help pages below, or write to support@audityourstore.com.', 'audityourstore' ); ?></p>
	<?php else : ?>
		<p><?php esc_html_e( 'Write it in a sentence: what you did, and what you expected. We look in our help articles and write you an answer in a few seconds.', 'audityourstore' ); ?></p>
		<form method="post" action="<?php echo esc_url( $audity_post ); ?>">
			<input type="hidden" name="action" value="audity_support_ask">
			<?php wp_nonce_field( 'audity_support_ask' ); ?>
			<p><label for="audity-question" class="screen-reader-text"><?php esc_html_e( 'Your question', 'audityourstore' ); ?></label>
			<textarea id="audity-question" name="audity_question" rows="3" maxlength="2000" class="large-text" required placeholder="<?php esc_attr_e( 'For example: my test shows no visitors after two days', 'audityourstore' ); ?>"><?php echo esc_textarea( isset( $audity_state['q'] ) ? $audity_state['q'] : '' ); ?></textarea></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Find an answer', 'audityourstore' ); ?></button></p>
		</form>
	<?php endif; ?>
</section>

<?php if ( ! empty( $audity_state['help_id'] ) ) : ?>
	<section class="audity-card audity-answer" aria-labelledby="audity-answer-title">
		<h2 id="audity-answer-title"><?php echo esc_html( '' !== $audity_state['answer'] ? __( 'Answer from our help articles', 'audityourstore' ) : __( 'Help articles', 'audityourstore' ) ); ?></h2>
		<?php if ( '' !== $audity_state['answer'] ) : ?>
			<div class="audity-answer-text"><?php echo wp_kses_post( wpautop( esc_html( $audity_state['answer'] ) ) ); ?></div>
		<?php else : ?>
			<p><?php echo esc_html( $audity_state['words'] ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $audity_state['articles'] ) ) : ?>
			<?php if ( '' !== $audity_state['answer'] ) : ?>
				<p><strong><?php esc_html_e( 'Help articles', 'audityourstore' ); ?></strong></p>
			<?php endif; ?>
			<ul class="audity-links">
				<?php foreach ( $audity_state['articles'] as $audity_a ) : ?>
					<li><a href="<?php echo esc_url( $audity_a['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $audity_a['title'] ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p><strong><?php esc_html_e( 'Did this solve it?', 'audityourstore' ); ?></strong></p>
		<form method="post" action="<?php echo esc_url( $audity_post ); ?>" class="audity-inline-form">
			<input type="hidden" name="action" value="audity_support_clear">
			<?php wp_nonce_field( 'audity_support_clear' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Yes, thanks', 'audityourstore' ); ?></button>
		</form>
		<details class="audity-ticket-form">
			<summary><?php esc_html_e( 'Still need help? Open a ticket', 'audityourstore' ); ?></summary>
			<p><?php esc_html_e( 'A person reads it. We aim to answer within 2 business days (Monday to Friday, Lithuanian public holidays excepted) and email you a copy.', 'audityourstore' ); ?></p>
			<form method="post" action="<?php echo esc_url( $audity_post ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="audity_support_open">
				<?php wp_nonce_field( 'audity_support_open' ); ?>
				<p><label for="audity-subject"><strong><?php esc_html_e( 'Your question in a few words', 'audityourstore' ); ?></strong></label><br>
				<input type="text" id="audity-subject" name="audity_subject" maxlength="160" class="large-text" required value="<?php echo esc_attr( function_exists( 'mb_substr' ) ? mb_substr( $audity_state['q'], 0, 80 ) : substr( $audity_state['q'], 0, 80 ) ); ?>"></p>
				<p><label for="audity-body"><strong><?php esc_html_e( 'The details: what you did, what you expected, what you saw', 'audityourstore' ); ?></strong></label><br>
				<textarea id="audity-body" name="audity_body" rows="6" maxlength="5000" class="large-text" required><?php echo esc_textarea( $audity_state['q'] ); ?></textarea></p>
				<p><label for="audity-shot"><strong><?php esc_html_e( 'Add a screenshot (optional)', 'audityourstore' ); ?></strong></label><br>
				<input type="file" id="audity-shot" name="audity_shot" accept="image/png,image/jpeg,image/webp" aria-describedby="audity-shot-hint">
				<span id="audity-shot-hint" class="description"><?php esc_html_e( 'PNG, JPEG or WebP, up to 3 MB. Only our support team sees it.', 'audityourstore' ); ?></span></p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Send to a person', 'audityourstore' ); ?></button></p>
			</form>
		</details>
	</section>
<?php endif; ?>

<?php if ( is_array( $audity_list ) ) : ?>
	<section class="audity-card" aria-labelledby="audity-tickets-title">
		<h2 id="audity-tickets-title"><?php esc_html_e( 'Your tickets', 'audityourstore' ); ?>
			<?php if ( $audity_list['unread'] > 0 ) : ?>
				<span class="audity-chip is-first">
				<?php
				/* translators: %s: number of tickets with a new answer. */
				echo esc_html( sprintf( _n( '%s new answer', '%s new answers', $audity_list['unread'], 'audityourstore' ), number_format_i18n( $audity_list['unread'] ) ) );
				?>
				</span>
			<?php endif; ?>
		</h2>
		<?php if ( ! $audity_list['ok'] ) : ?>
			<p><?php echo esc_html( $audity_list['error'] ); ?></p>
		<?php elseif ( empty( $audity_list['tickets'] ) ) : ?>
			<p><?php esc_html_e( 'No tickets yet. Ask a question above first.', 'audityourstore' ); ?></p>
		<?php else : ?>
			<ul class="audity-tickets">
				<?php foreach ( $audity_list['tickets'] as $audity_t ) : ?>
					<li>
						<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'audity-help', 'ticket' => $audity_t['id'] ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $audity_t['subject'] ); ?></a>
						<?php if ( $audity_t['unread'] && 'closed' !== $audity_t['status'] ) : ?>
							<span class="audity-chip is-first"><?php esc_html_e( 'New answer', 'audityourstore' ); ?></span>
						<?php endif; ?>
						<span class="description"><?php echo esc_html( $audity_t['words'] . ( '' !== $audity_t['at'] ? ', ' . date_i18n( get_option( 'date_format' ), strtotime( $audity_t['at'] ) ) : '' ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
<?php endif; ?>

<section class="audity-card">
	<h2><?php esc_html_e( 'Getting started', 'audityourstore' ); ?></h2>
	<?php AUDITY_Core_Admin::help_links(); ?>
	<p><a href="<?php echo esc_url( AUDITY_API_BASE . '/docs' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'All help pages', 'audityourstore' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a></p>
</section>
<section class="audity-card">
	<h2><?php esc_html_e( 'Common questions', 'audityourstore' ); ?></h2>
	<details><summary><?php esc_html_e( 'Does it slow my site down?', 'audityourstore' ); ?></summary><p><?php esc_html_e( 'Nothing is added to your pages while no test runs and you keep no winner. While a test runs, or while you show a winner to everyone, one small script is loaded once per page.', 'audityourstore' ); ?></p></details>
	<details><summary><?php esc_html_e( 'My cache plugin shows the old page', 'audityourstore' ); ?></summary><p><?php esc_html_e( 'Open Settings > Safety, tick your cache plugin, save, and press "Clear the page cache for me".', 'audityourstore' ); ?></p></details>
	<details><summary><?php esc_html_e( 'How do I undo a test?', 'audityourstore' ); ?></summary><p><?php esc_html_e( 'Pause or end it on the Tests screen. All visitors see your page as it is today, at once.', 'audityourstore' ); ?></p></details>
	<details><summary><?php esc_html_e( 'What happens when I delete the plugin?', 'audityourstore' ); ?></summary><p><?php esc_html_e( 'Deactivating stops everything on your site. Deleting also removes the plugin\'s settings from your site and disconnects it from your account (if the other AuditYourStore plugin is still installed, the connection is kept for it).', 'audityourstore' ); ?></p></details>
</section>
</div>
