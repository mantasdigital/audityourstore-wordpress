<?php
/**
 * Settings: Connection, Plan and usage, Safety (cache plugin ticks, each undoable), Advanced, What we send.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

$audity_s     = AUDITY_Core_Settings::all();
$audity_post  = admin_url( 'admin-post.php' );
$audity_cache = AUDITY_Core_Cache::detected();
$audity_prefs = AUDITY_Core_Admin::prefs();
$audity_me    = AUDITY_Core_Api::me();
AUDITY_Core_Admin::view( 'header', array( 'audity_title' => __( 'Settings', 'audityourstore' ) ) );
?>
<div class="audity-settings">
	<section class="audity-set" id="audity-connection">
		<div class="audity-set-about">
			<h2><?php esc_html_e( 'Connection', 'audityourstore' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Your site and the email of the account it belongs to.', 'audityourstore' ); ?></p>
		</div>
		<div class="audity-card">
			<?php if ( AUDITY_Core_Settings::connected() ) : ?>
				<p>
					<?php
					/* translators: 1: site address, 2: email. */
					echo esc_html( sprintf( __( '%1$s is connected to the account of %2$s.', 'audityourstore' ), home_url( '/' ), $audity_s['email'] ) );
					?>
				</p>
				<form method="post" action="<?php echo esc_url( $audity_post ); ?>" data-audity-confirm="<?php esc_attr_e( 'Disconnect this site? Running tests stop showing on your site at once.', 'audityourstore' ); ?>">
					<input type="hidden" name="action" value="audity_disconnect">
					<?php wp_nonce_field( 'audity_disconnect' ); ?>
					<button type="submit" class="button audity-danger"><?php esc_html_e( 'Disconnect this site', 'audityourstore' ); ?></button>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'Not connected.', 'audityourstore' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=audity-home' ) ); ?>"><?php esc_html_e( 'Connect your site', 'audityourstore' ); ?></a></p>
			<?php endif; ?>
		</div>
	</section>

	<section class="audity-set" id="audity-plan">
		<div class="audity-set-about">
			<h2><?php esc_html_e( 'Plan and usage', 'audityourstore' ); ?></h2>
			<p class="description"><?php esc_html_e( 'The limits are kept by AuditYourStore. Nothing in this plugin is locked.', 'audityourstore' ); ?></p>
		</div>
		<div class="audity-card">
			<?php if ( $audity_me ) : ?>
				<table class="widefat striped audity-usage">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Running tests', 'audityourstore' ); ?></th>
							<td>
								<?php
								echo esc_html(
									null === $audity_me['testsAllowed']
										/* translators: %d: running tests. */
										? sprintf( __( '%d (your plan\'s limit)', 'audityourstore' ), (int) $audity_me['running'] )
										/* translators: 1: running tests, 2: limit. */
										: sprintf( __( '%1$d of %2$d. At the limit: start a new test after one ends.', 'audityourstore' ), (int) $audity_me['running'], (int) $audity_me['testsAllowed'] )
								);
								?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Tested visitors this month', 'audityourstore' ); ?></th>
							<td>
								<?php
								echo esc_html(
									null === $audity_me['visitorsCap']
										? number_format_i18n( (int) $audity_me['visitors'] )
										/* translators: 1: visitors, 2: limit. */
										: sprintf( __( '%1$s of %2$s. Above it, your tests pause and everyone sees your normal page until the 1st. Nothing breaks.', 'audityourstore' ), number_format_i18n( (int) $audity_me['visitors'] ), number_format_i18n( (int) $audity_me['visitorsCap'] ) )
								);
								?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Plan', 'audityourstore' ); ?></th>
							<td><?php echo 'free' === $audity_me['plan'] ? esc_html__( 'Free', 'audityourstore' ) : esc_html__( 'Your AuditYourStore plan', 'audityourstore' ); ?></td>
						</tr>
					</tbody>
				</table>
				<p><a data-audity-track="upgrade" href="<?php echo esc_url( AUDITY_API_BASE . '/dashboard' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See plans and your account on AuditYourStore', 'audityourstore' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Shown after you connect your site.', 'audityourstore' ); ?></p>
			<?php endif; ?>
		</div>
	</section>

	<section class="audity-set" id="audity-behaviour">
		<div class="audity-set-about">
			<h2><?php esc_html_e( 'Visitor behaviour', 'audityourstore' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Clarity shows why people leave: rage clicks, dead clicks, quick backs, scroll depth, session recordings. Free.', 'audityourstore' ); ?></p>
		</div>
		<div class="audity-card">
			<?php
			$audity_hist = AUDITY_Core_Settings::connected() ? AUDITY_Core_Funnel::history() : null;
			if ( $audity_hist ) :
				?>
				<?php if ( '' !== $audity_hist['clarity'] || '' !== $audity_hist['hotjar'] ) : ?>
					<?php if ( '' !== $audity_hist['clarity'] ) : ?>
						<p><?php echo esc_html( $audity_hist['clarity'] ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $audity_hist['hotjar'] ) : ?>
						<p><?php echo esc_html( $audity_hist['hotjar'] ); ?></p>
					<?php endif; ?>
				<?php else : ?>
					<p><?php esc_html_e( 'No Clarity or Hotjar data yet. Connect Clarity in your AuditYourStore dashboard: we save one day of it every day, up to 30 days.', 'audityourstore' ); ?></p>
				<?php endif; ?>
				<p><a href="<?php echo esc_url( $audity_hist['addOlder'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Add older Clarity data', 'audityourstore' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Shown after you connect your site.', 'audityourstore' ); ?></p>
			<?php endif; ?>
		</div>
	</section>

	<form method="post" action="<?php echo esc_url( $audity_post ); ?>" data-audity-leave-guard>
		<input type="hidden" name="action" value="audity_settings_save">
		<?php wp_nonce_field( 'audity_settings_save' ); ?>
		<?php if ( AUDITY_Core_Settings::connected() ) : ?>
			<section class="audity-set" id="audity-winner">
				<div class="audity-set-about">
					<h2><?php esc_html_e( 'When a test has a winner', 'audityourstore' ); ?></h2>
					<p class="description"><?php esc_html_e( 'A test has a clear winner after at least 14 days. We never show a new version to everyone without you.', 'audityourstore' ); ?></p>
				</div>
				<div class="audity-card">
					<p>
						<label for="audity-win-rule"><strong><?php esc_html_e( 'What should happen', 'audityourstore' ); ?></strong></label><br>
						<select id="audity-win-rule" name="audity_win_rule">
							<?php foreach ( AUDITY_Core_Tests::win_options() as $audity_v => $audity_label ) : ?>
								<option value="<?php echo esc_attr( $audity_v ); ?>" <?php selected( isset( $audity_me['winRule'] ) ? $audity_me['winRule'] : 'ask', $audity_v ); ?>><?php echo esc_html( $audity_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="description"><?php esc_html_e( 'Ask me: a pop-up on your next visit here. End the test: everyone sees your page as it is today, and we email you the result. With a set time, a test that already ran longer ends within the hour.', 'audityourstore' ); ?></p>
				</div>
			</section>
		<?php endif; ?>
		<section class="audity-set" id="audity-safety">
			<div class="audity-set-about">
				<h2><?php esc_html_e( 'Safety', 'audityourstore' ); ?></h2>
				<p class="description"><?php esc_html_e( 'What we changed in other plugins, each with its own undo: untick it and save.', 'audityourstore' ); ?></p>
			</div>
			<div class="audity-card">
				<?php if ( ! $audity_cache ) : ?>
					<p><?php esc_html_e( 'No cache plugin found. Nothing to change.', 'audityourstore' ); ?></p>
				<?php else : ?>
					<?php foreach ( $audity_cache as $audity_id => $audity_name ) : ?>
						<p class="audity-check">
							<input type="checkbox" id="audity-set-cache-<?php echo esc_attr( $audity_id ); ?>" name="audity_cache[]" value="<?php echo esc_attr( $audity_id ); ?>" <?php checked( AUDITY_Core_Cache::allowed( $audity_id ) ); ?>>
							<label for="audity-set-cache-<?php echo esc_attr( $audity_id ); ?>">
								<?php
								/* translators: %s: cache plugin name. */
								echo esc_html( sprintf( __( '%s: do not delay, combine or move our test script', 'audityourstore' ), $audity_name ) );
								?>
							</label>
						</p>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'We use each cache plugin\'s own settings hook. We never edit its saved settings. Preview links are never cached.', 'audityourstore' ); ?></p>
				<?php endif; ?>
			</div>
		</section>
		<section class="audity-set" id="audity-advanced">
			<div class="audity-set-about">
				<h2><?php esc_html_e( 'Advanced', 'audityourstore' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Only for you (each admin chooses).', 'audityourstore' ); ?></p>
			</div>
			<div class="audity-card">
				<p class="audity-check">
					<input type="checkbox" id="audity-advanced-mode" name="audity_advanced" value="1" <?php checked( ! empty( $audity_prefs['advanced'] ) ); ?>>
					<label for="audity-advanced-mode"><?php esc_html_e( 'Show more detail (the check behind each point, severity, keyboard shortcuts: j / k next and previous point, / search)', 'audityourstore' ); ?></label>
				</p>
			</div>
		</section>
		<?php if ( AUDITY_Core_Settings::connected() ) : ?>
			<section class="audity-set" id="audity-usage-data">
				<div class="audity-set-about">
					<h2><?php esc_html_e( 'Usage data', 'audityourstore' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Helps us see which parts of the plugin are used, so we can improve them.', 'audityourstore' ); ?></p>
				</div>
				<div class="audity-card">
					<input type="hidden" name="audity_usage_shown" value="1">
					<p class="audity-check">
						<input type="checkbox" id="audity-usage" name="audity_usage" value="1" <?php checked( 'on' === AUDITY_Core_Settings::get( 'usage' ) ); ?>>
						<label for="audity-usage"><?php esc_html_e( 'Send usage data: which screens of this plugin you open, which of its buttons you press, and test steps (made, started, previewed). Never what you type, your pages, orders or visitors.', 'audityourstore' ); ?></label>
					</p>
					<p class="description"><?php esc_html_e( 'Off unless you tick it. At most once a minute, to AuditYourStore only. Untick and save: nothing more is sent, and anything waiting is removed.', 'audityourstore' ); ?></p>
				</div>
			</section>
		<?php endif; ?>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'audityourstore' ); ?></button></p>
	</form>

	<?php if ( $audity_cache ) : ?>
		<form method="post" action="<?php echo esc_url( $audity_post ); ?>" class="audity-set-inline">
			<input type="hidden" name="action" value="audity_cache_purge">
			<?php wp_nonce_field( 'audity_cache_purge' ); ?>
			<p><?php esc_html_e( 'A page shows an old copy?', 'audityourstore' ); ?> <button type="submit" class="button"><?php esc_html_e( 'Clear the page cache for me', 'audityourstore' ); ?></button></p>
		</form>
	<?php endif; ?>

	<section class="audity-set" id="audity-data">
		<div class="audity-set-about">
			<h2><?php esc_html_e( 'What we send', 'audityourstore' ); ?></h2>
		</div>
		<div class="audity-card">
			<ul class="audity-bullets">
				<li><?php esc_html_e( 'At Connect: your site address, its name, its time zone, your email and your two ticks.', 'audityourstore' ); ?></li>
				<li><?php esc_html_e( 'Once an hour while connected: that the plugin is active, its version and the time zone.', 'audityourstore' ); ?></li>
				<li><?php esc_html_e( 'Only if you tick "Send usage data" above (off by default, after Connect only): the names of the plugin screens you open, the buttons you press and test steps, at most once a minute.', 'audityourstore' ); ?></li>
				<li><?php esc_html_e( 'While a test runs: your visitors load our test script; it keeps which version each visitor saw in their browser and counts visits and goals. No names, emails or form contents.', 'audityourstore' ); ?></li>
				<li><?php esc_html_e( 'While you show a winner to everyone: the same script shows that version. It counts nothing.', 'audityourstore' ); ?></li>
				<li><?php esc_html_e( 'While a test runs, for each paid WooCommerce order: its total, currency and a scrambled code of its number (never the number or the buyer).', 'audityourstore' ); ?></li>
				<?php if ( AUDITY_Core_Admin::bundle() ) : ?>
					<li><?php esc_html_e( 'When you ask for the audit: we visit your public pages like a normal visitor.', 'audityourstore' ); ?></li>
				<?php endif; ?>
			</ul>
			<p>
				<a href="<?php echo esc_url( AUDITY_API_BASE . '/privacy' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy Policy', 'audityourstore' ); ?></a> ·
				<a href="<?php echo esc_url( AUDITY_API_BASE . '/terms' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Terms', 'audityourstore' ); ?></a>
			</p>
		</div>
	</section>
</div>
</div>
