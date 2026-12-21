<?php
/**
 * Tests: list with plain verdicts, the editor (?edit=new | <id>), and the "End this test?" screen (?end=<id>).
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

$audity_post = admin_url( 'admin-post.php' );
$audity_list = AUDITY_Core_Admin::screen_url( 'audity-tests' );
// Screen choice from the address, only from our own links (nonce + capability, see arg()).
$audity_edit = AUDITY_Core_Admin::arg( 'edit' );
$audity_end  = AUDITY_Core_Tests::clean_id( AUDITY_Core_Admin::arg( 'end' ) );

if ( ! AUDITY_Core_Settings::connected() ) {
	AUDITY_Core_Admin::view( 'header', array( 'audity_title' => __( 'Tests', 'audityourstore' ) ) );
	echo '<div class="audity-card"><p>' . esc_html( AUDITY_Core_Copy::words( 'not_connected' ) ) . '</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=audity-home' ) ) . '">' . esc_html__( 'Connect your site', 'audityourstore' ) . '</a></p></div></div>';
	return;
}

if ( '' !== $audity_end ) {
	AUDITY_Core_Admin::view(
		'header',
		array(
			'audity_title' => __( 'End this test?', 'audityourstore' ),
			'audity_back'  => array( __( 'Tests', 'audityourstore' ), $audity_list ),
		)
	);
	?>
	<div class="audity-card">
		<p><?php esc_html_e( 'All visitors see your page as it is today, at once. The numbers are kept. An ended test cannot start again; you can make a new one.', 'audityourstore' ); ?></p>
		<form method="post" action="<?php echo esc_url( $audity_post ); ?>" class="audity-row">
			<input type="hidden" name="action" value="audity_test_action">
			<input type="hidden" name="test_do" value="finish">
			<input type="hidden" name="confirmed" value="1">
			<input type="hidden" name="test_id" value="<?php echo esc_attr( $audity_end ); ?>">
			<?php wp_nonce_field( 'audity_test_action' ); ?>
			<a class="button button-primary" href="<?php echo esc_url( $audity_list ); ?>" autofocus><?php esc_html_e( 'Cancel', 'audityourstore' ); ?></a>
			<button type="submit" class="button audity-danger" data-audity-once><?php esc_html_e( 'End the test', 'audityourstore' ); ?></button>
		</form>
	</div>
	</div>
	<?php
	return;
}

$audity_vid = AUDITY_Core_Tests::clean_id( AUDITY_Core_Admin::arg( 'visitors' ) );
if ( '' !== $audity_vid ) {
	AUDITY_Core_Admin::view( 'test-visitors', array( 'audity_id' => $audity_vid ) );
	return;
}

if ( '' !== $audity_edit ) {
	$audity_id   = 'new' === $audity_edit ? '' : AUDITY_Core_Tests::clean_id( $audity_edit );
	$audity_test = $audity_id ? AUDITY_Core_Tests::one( $audity_id ) : null;
	$audity_ch   = isset( $audity_test['changes'][0] ) && is_array( $audity_test['changes'][0] ) ? $audity_test['changes'][0] : array();
	$audity_kind = isset( $audity_ch['kind'] ) ? $audity_ch['kind'] : 'text';
	$audity_col  = '';
	if ( 'style' === $audity_kind && isset( $audity_ch['value'] ) && is_array( $audity_ch['value'] ) ) {
		$audity_kind = isset( $audity_ch['value']['background-color'] ) ? 'background-color' : 'color';
		$audity_col  = (string) reset( $audity_ch['value'] );
	}
	$audity_goal  = isset( $audity_test['goal']['kind'] ) ? $audity_test['goal']['kind'] : ( class_exists( 'WooCommerce' ) ? 'purchase' : 'url' );
	$audity_gval  = isset( $audity_test['goal']['value'] ) ? $audity_test['goal']['value'] : '';
	$audity_pick  = add_query_arg( 'audity_pick', wp_create_nonce( 'audity_pick' ), home_url( '/' ) );
	AUDITY_Core_Admin::view(
		'header',
		array(
			'audity_title' => $audity_id ? __( 'Edit test', 'audityourstore' ) : __( 'New test', 'audityourstore' ),
			'audity_back'  => array( __( 'Tests', 'audityourstore' ), $audity_list ),
		)
	);
	?>
	<form method="post" action="<?php echo esc_url( $audity_post ); ?>" class="audity-card audity-editor" data-audity-editor>
		<input type="hidden" name="action" value="audity_test_save">
		<input type="hidden" name="test_id" value="<?php echo esc_attr( $audity_id ); ?>">
		<?php wp_nonce_field( 'audity_test_save' ); ?>
		<p>
			<label for="audity-name"><strong><?php esc_html_e( 'Name of the test', 'audityourstore' ); ?></strong></label><br>
			<input id="audity-name" name="name" class="regular-text" required maxlength="80" value="<?php echo esc_attr( isset( $audity_test['name'] ) ? $audity_test['name'] : '' ); ?>" placeholder="<?php esc_attr_e( 'For example: Shorter button words', 'audityourstore' ); ?>">
		</p>
		<p>
			<label for="audity-page"><strong><?php esc_html_e( 'On which pages?', 'audityourstore' ); ?></strong></label><br>
			<input id="audity-page" name="page" class="regular-text" maxlength="300" value="<?php echo esc_attr( isset( $audity_test['pageMatch'] ) ? $audity_test['pageMatch'] : '' ); ?>" aria-describedby="audity-page-help" placeholder="/product/">
			<br><span id="audity-page-help" class="description"><?php esc_html_e( 'Pages whose address contains these letters. Leave it empty for every page.', 'audityourstore' ); ?></span>
		</p>
		<fieldset>
			<legend><strong><?php esc_html_e( 'Which part of the page?', 'audityourstore' ); ?></strong></legend>
			<p>
				<a class="button" href="<?php echo esc_url( $audity_pick ); ?>" target="_blank" rel="opener" data-audity-pick="selector"><?php esc_html_e( 'Pick it on your page', 'audityourstore' ); ?></a>
				<span class="description"><?php esc_html_e( 'Your site opens in a new tab. Click the part you want to change.', 'audityourstore' ); ?></span>
			</p>
			<p>
				<label for="audity-selector"><?php esc_html_e( 'The part you picked', 'audityourstore' ); ?></label><br>
				<input id="audity-selector" name="selector" class="regular-text code" maxlength="300" value="<?php echo esc_attr( isset( $audity_ch['selector'] ) ? $audity_ch['selector'] : '' ); ?>" aria-describedby="audity-selector-help">
				<br><span id="audity-selector-help" class="description"><?php esc_html_e( 'Filled in when you pick. You can also type it, if you know how.', 'audityourstore' ); ?></span>
			</p>
		</fieldset>
		<fieldset>
			<legend><strong><?php esc_html_e( 'What does the new version change?', 'audityourstore' ); ?></strong></legend>
			<?php
			$audity_kinds = array(
				'text'             => __( 'Its words', 'audityourstore' ),
				'hide'             => __( 'Hide it', 'audityourstore' ),
				'color'            => __( 'Its text colour', 'audityourstore' ),
				'background-color' => __( 'Its background colour', 'audityourstore' ),
			);
			foreach ( $audity_kinds as $audity_k => $audity_label ) :
				?>
				<label class="audity-radio"><input type="radio" name="change" value="<?php echo esc_attr( $audity_k ); ?>" <?php checked( $audity_kind, $audity_k ); ?>> <?php echo esc_html( $audity_label ); ?></label>
			<?php endforeach; ?>
			<p data-audity-show="text">
				<label for="audity-text"><?php esc_html_e( 'The new words', 'audityourstore' ); ?></label><br>
				<textarea id="audity-text" name="text" rows="2" class="large-text" maxlength="500"><?php echo esc_textarea( 'text' === $audity_kind && isset( $audity_ch['value'] ) && is_string( $audity_ch['value'] ) ? $audity_ch['value'] : '' ); ?></textarea>
			</p>
			<p data-audity-show="color background-color">
				<label for="audity-colour"><?php esc_html_e( 'The new colour', 'audityourstore' ); ?></label><br>
				<input type="color" id="audity-colour" name="colour" value="<?php echo esc_attr( $audity_col ? $audity_col : '#1a7f37' ); ?>">
			</p>
		</fieldset>
		<fieldset>
			<legend><strong><?php esc_html_e( 'What counts as a win?', 'audityourstore' ); ?></strong></legend>
			<?php
			$audity_goals = array(
				'purchase' => __( 'A purchase (WooCommerce orders are counted by your store)', 'audityourstore' ),
				'url'      => __( 'A visit to a page (for example a thank-you page)', 'audityourstore' ),
				'click'    => __( 'A click on a button or link', 'audityourstore' ),
				'submit'   => __( 'A form sent', 'audityourstore' ),
				'booking'  => __( 'A call booked with Calendly', 'audityourstore' ),
			);
			foreach ( $audity_goals as $audity_g => $audity_label ) :
				?>
				<label class="audity-radio"><input type="radio" name="goal" value="<?php echo esc_attr( $audity_g ); ?>" <?php checked( $audity_goal, $audity_g ); ?>> <?php echo esc_html( $audity_label ); ?></label>
			<?php endforeach; ?>
			<p data-audity-show-goal="url click submit">
				<label for="audity-goal-value"><?php esc_html_e( 'The page address, or the button or form', 'audityourstore' ); ?></label><br>
				<input id="audity-goal-value" name="goal_value" class="regular-text" maxlength="300" value="<?php echo esc_attr( $audity_gval ); ?>">
				<a class="button" href="<?php echo esc_url( $audity_pick ); ?>" target="_blank" rel="opener" data-audity-pick="goal_value"><?php esc_html_e( 'Pick it on your page', 'audityourstore' ); ?></a>
			</p>
		</fieldset>
		<?php
		$audity_simple = AUDITY_Core_Tests::simple_groups( $audity_test );
		$audity_share  = isset( $audity_test['weightB'] ) && empty( $audity_test['changesC'] ) ? (int) $audity_test['weightB'] : 50;
		$audity_opts   = AUDITY_Core_Tests::visitor_options();
		?>
		<details class="audity-more"<?php echo 50 !== $audity_share || ( $audity_simple && array_filter( $audity_simple ) ) ? ' open' : ''; ?>>
			<summary><strong><?php esc_html_e( 'More options (you can skip this)', 'audityourstore' ); ?></strong></summary>
			<p>
				<label for="audity-share"><?php esc_html_e( 'How many visitors see the new version, in %', 'audityourstore' ); ?></label><br>
				<input id="audity-share" type="number" name="new_share" min="1" max="99" value="<?php echo esc_attr( $audity_share ); ?>" class="small-text">
			</p>
			<?php if ( null === $audity_simple ) : ?>
				<p class="description"><?php esc_html_e( 'This test has groups of visitors. Change them with "Countries and devices" in the list of tests.', 'audityourstore' ); ?></p>
			<?php elseif ( $audity_opts['countries'] ) : ?>
				<input type="hidden" name="groups_shown" value="1">
				<p>
					<label for="audity-countries"><?php esc_html_e( 'Only for visitors from these countries', 'audityourstore' ); ?></label><br>
					<select id="audity-countries" name="only_countries[]" multiple size="6" aria-describedby="audity-countries-help">
						<?php foreach ( $audity_opts['countries'] as $audity_o ) : ?>
							<option value="<?php echo esc_attr( $audity_o['value'] ); ?>" <?php selected( in_array( $audity_o['value'], $audity_simple['countries'], true ) ); ?>><?php echo esc_html( $audity_o['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<br><span id="audity-countries-help" class="description"><?php esc_html_e( 'Pick nothing for every country. Hold Ctrl (Cmd on a Mac) to pick more than one, or to take one away.', 'audityourstore' ); ?></span>
				</p>
				<fieldset>
					<legend><?php esc_html_e( 'Only on these devices (tick nothing for all)', 'audityourstore' ); ?></legend>
					<?php foreach ( $audity_opts['devices'] as $audity_o ) : ?>
						<label class="audity-radio"><input type="checkbox" name="only_devices[]" value="<?php echo esc_attr( $audity_o['value'] ); ?>" <?php checked( in_array( $audity_o['value'], $audity_simple['devices'], true ) ); ?>> <?php echo esc_html( $audity_o['label'] ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<p class="description"><?php esc_html_e( 'Everyone else sees your page as it is today and is not counted. After you save, "Countries and devices" in the list of tests can do more: another share, or always one version, per country or device.', 'audityourstore' ); ?></p>
			<?php endif; ?>
		</details>
		<p class="description"><?php esc_html_e( 'If you leave "More options" alone, half your visitors see your page today and half see the new version. Nothing changes on your site until you press Start.', 'audityourstore' ); ?></p>
		<p><button type="submit" class="button button-primary button-large" data-audity-once><?php esc_html_e( 'Save the test', 'audityourstore' ); ?></button></p>
	</form>
	</div>
	<?php
	return;
}

$audity_dates = AUDITY_Core_Tests::range();
$audity_who   = AUDITY_Core_Tests::who();
$audity_sum   = AUDITY_Core_Tests::summary( '' !== AUDITY_Core_Admin::arg( 'refresh' ), AUDITY_Core_Tests::range_query( $audity_dates, $audity_who ) );
AUDITY_Core_Admin::view(
	'header',
	array(
		'audity_title'  => __( 'Tests', 'audityourstore' ),
		'audity_action' => array( __( 'New test', 'audityourstore' ), AUDITY_Core_Admin::screen_url( 'audity-tests', array( 'edit' => 'new' ) ) ),
	)
);
if ( ! $audity_sum['ok'] || ! empty( $audity_sum['stale'] ) ) {
	echo '<div class="notice notice-warning"><p>' . esc_html( $audity_sum['error'] ) . '</p></div>';
}
$audity_me = AUDITY_Core_Api::me( true ); // Also turns the script on or off on the site at once.
if ( isset( $audity_me['testsAllowed'] ) && null !== $audity_me['testsAllowed'] && 'free' === $audity_me['plan'] ) {
	echo '<p class="description">' . esc_html__( 'Free: 3 running tests, up to 2,000 tested visitors a month. Above it, your tests pause and everyone sees your normal page until the 1st. Nothing breaks.', 'audityourstore' ) . '</p>';
}
echo wp_kses_post( AUDITY_Core_Api::limit_notice( $audity_me ) );
AUDITY_Core_Admin::view( 'test-winner', array( 'audity_tests' => $audity_sum['tests'] ) );
?>
<?php if ( empty( $audity_sum['tests'] ) ) : ?>
	<div class="audity-card audity-empty">
		<p><?php esc_html_e( 'No tests yet.', 'audityourstore' ); ?></p>
		<p><a class="button button-primary" data-audity-track="test_new" href="<?php echo esc_url( AUDITY_Core_Admin::screen_url( 'audity-tests', array( 'edit' => 'new' ) ) ); ?>"><?php esc_html_e( 'Pick a part of a page to test', 'audityourstore' ); ?></a></p>
	</div>
<?php else : ?>
	<?php
	AUDITY_Core_Admin::view(
		'test-range',
		array(
			'audity_range' => $audity_dates,
			'audity_who'   => $audity_who,
			'audity_kinds' => $audity_sum['kinds'],
		)
	);
	?>
	<ul class="audity-tests">
		<?php foreach ( $audity_sum['tests'] as $audity_t ) : ?>
			<?php
			$audity_tid    = isset( $audity_t['id'] ) ? AUDITY_Core_Tests::clean_id( $audity_t['id'] ) : '';
			$audity_status = isset( $audity_t['status'] ) ? (string) $audity_t['status'] : '';
			if ( '' === $audity_tid ) {
				continue;
			}
			$audity_vis = isset( $audity_t['visitors'] ) && is_array( $audity_t['visitors'] ) ? $audity_t['visitors'] : array();
			?>
			<li class="audity-card audity-test">
				<div class="audity-test-head">
					<h2><?php echo esc_html( isset( $audity_t['name'] ) ? $audity_t['name'] : '' ); ?></h2>
					<span class="audity-pill is-<?php echo esc_attr( isset( $audity_t['stage'] ) ? $audity_t['stage'] : 'draft' ); ?>"><?php echo esc_html( isset( $audity_t['words'] ) ? $audity_t['words'] : '' ); ?></span>
				</div>
				<?php
				if ( ! empty( $audity_t['range'] ) ) {
					AUDITY_Core_Admin::view( 'test-range', array( 'audity_result' => $audity_t['range'] ) );
				}
				?>
				<?php if ( ! empty( $audity_t['sentence'] ) ) : ?>
					<p class="audity-verdict"><?php echo esc_html( $audity_t['sentence'] ); ?></p>
				<?php endif; ?>
				<p class="description">
					<?php
					$audity_bits = array();
					if ( ! empty( $audity_t['pageMatch'] ) ) {
						/* translators: %s: part of a page address. */
						$audity_bits[] = sprintf( __( 'Pages with "%s"', 'audityourstore' ), $audity_t['pageMatch'] );
					} else {
						$audity_bits[] = __( 'Every page', 'audityourstore' );
					}
					if ( ! empty( $audity_t['goalWords'] ) ) {
						/* translators: %s: the goal in words. */
						$audity_bits[] = sprintf( __( 'counts %s', 'audityourstore' ), $audity_t['goalWords'] );
					}
					if ( isset( $audity_t['daysRunning'] ) && (int) $audity_t['daysRunning'] > 0 ) {
						/* translators: %d: days. */
						$audity_bits[] = sprintf( _n( 'day %d', 'day %d', (int) $audity_t['daysRunning'], 'audityourstore' ), (int) $audity_t['daysRunning'] );
					}
					if ( $audity_vis ) {
						/* translators: 1: visitors on today's page, 2: visitors on the new version. */
						$audity_bits[] = sprintf( __( 'visitors: %1$s on your page today, %2$s on the new version', 'audityourstore' ), number_format_i18n( isset( $audity_vis['A'] ) ? (int) $audity_vis['A'] : 0 ), number_format_i18n( isset( $audity_vis['B'] ) ? (int) $audity_vis['B'] : 0 ) );
					}
					echo esc_html( implode( ' · ', $audity_bits ) );
					?>
				</p>
				<?php if ( ! empty( $audity_t['needVisitors'] ) ) : ?>
					<p class="description">
						<?php
						/* translators: %s: number of visitors. */
						echo esc_html( sprintf( __( 'About %s more visitors before it can tell (an estimate).', 'audityourstore' ), number_format_i18n( (int) $audity_t['needVisitors'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<div class="audity-row">
					<?php
					// Keep the winner of a test that ended, or undo a kept one. A running test is asked about in its own card.
					$audity_keep = isset( $audity_t['keepArm'] ) && in_array( $audity_t['keepArm'], array( 'B', 'C' ), true ) && 'done' === $audity_status ? $audity_t['keepArm'] : '';
					$audity_win  = 'kept' === $audity_status ? array( 'unkeep', __( 'Undo: show my page as it is today', 'audityourstore' ), 'button' ) : ( $audity_keep ? array( 'keep', __( 'Keep: show the new version to everyone', 'audityourstore' ), 'button button-primary' ) : ( ! empty( $audity_t['quiet'] ) ? array( 'reset', __( 'Ask me about this test again', 'audityourstore' ), 'button-link' ) : array() ) );
					if ( $audity_win ) :
						?>
						<form method="post" action="<?php echo esc_url( $audity_post ); ?>" class="audity-inline-form">
							<input type="hidden" name="action" value="audity_test_win">
							<input type="hidden" name="win_do" value="<?php echo esc_attr( $audity_win[0] ); ?>">
							<input type="hidden" name="test_id" value="<?php echo esc_attr( $audity_tid ); ?>">
							<input type="hidden" name="arm" value="<?php echo esc_attr( $audity_keep ); ?>">
							<?php wp_nonce_field( 'audity_test_win', '_wpnonce', false ); ?>
							<button type="submit" class="<?php echo esc_attr( $audity_win[2] ); ?>" data-audity-once><?php echo esc_html( $audity_win[1] ); ?></button>
						</form>
					<?php endif; ?>
					<?php if ( 'done' !== $audity_status && 'kept' !== $audity_status ) : ?>
						<?php foreach ( array( 'A' => __( 'See your page today', 'audityourstore' ), 'B' => __( 'See the new version', 'audityourstore' ) ) as $audity_arm => $audity_label ) : ?>
							<form method="post" action="<?php echo esc_url( $audity_post ); ?>" target="_blank" class="audity-inline-form">
								<input type="hidden" name="action" value="audity_test_preview">
								<input type="hidden" name="test_id" value="<?php echo esc_attr( $audity_tid ); ?>">
								<input type="hidden" name="arm" value="<?php echo esc_attr( $audity_arm ); ?>">
								<?php wp_nonce_field( 'audity_test_preview' ); ?>
								<button type="submit" class="button"><?php echo esc_html( $audity_label ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens a private preview in a new tab)', 'audityourstore' ); ?></span></button>
							</form>
						<?php endforeach; ?>
					<?php endif; ?>
					<?php
					$audity_do = array();
					if ( in_array( $audity_status, array( 'draft', 'paused' ), true ) ) {
						$audity_do['start'] = array( 'draft' === $audity_status ? __( 'Start', 'audityourstore' ) : __( 'Start again', 'audityourstore' ), 'button button-primary' );
					}
					if ( 'running' === $audity_status ) {
						$audity_do['pause'] = array( __( 'Pause', 'audityourstore' ), 'button' );
					}
					if ( ! in_array( $audity_status, array( 'done', 'draft', 'kept' ), true ) ) {
						$audity_do['finish'] = array( __( 'End test', 'audityourstore' ), 'button-link audity-danger-link' );
					}
					foreach ( $audity_do as $audity_action => $audity_b ) :
						?>
						<form method="post" action="<?php echo esc_url( $audity_post ); ?>" class="audity-inline-form">
							<input type="hidden" name="action" value="audity_test_action">
							<input type="hidden" name="test_id" value="<?php echo esc_attr( $audity_tid ); ?>">
							<input type="hidden" name="test_do" value="<?php echo esc_attr( $audity_action ); ?>">
							<?php wp_nonce_field( 'audity_test_action' ); ?>
							<button type="submit" class="<?php echo esc_attr( $audity_b[1] ); ?>" data-audity-once><?php echo esc_html( $audity_b[0] ); ?></button>
						</form>
					<?php endforeach; ?>
					<a class="button" data-audity-track="test_visitors" href="<?php echo esc_url( AUDITY_Core_Admin::screen_url( 'audity-tests', array_merge( array( 'visitors' => $audity_tid ), $audity_dates, '' !== $audity_who ? array( 'who' => $audity_who ) : array() ) ) ); ?>"><?php esc_html_e( 'Countries and devices', 'audityourstore' ); ?></a>
					<?php if ( in_array( $audity_status, array( 'draft', 'paused' ), true ) ) : ?>
						<a class="button-link" href="<?php echo esc_url( AUDITY_Core_Admin::screen_url( 'audity-tests', array( 'edit' => $audity_tid ) ) ); ?>"><?php esc_html_e( 'Edit', 'audityourstore' ); ?></a>
					<?php endif; ?>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<p><a href="<?php echo esc_url( add_query_arg( 'refresh', '1', $audity_list ) ); ?>"><?php esc_html_e( 'Check for new results', 'audityourstore' ); ?></a></p>
<?php endif; ?>
<p class="description"><?php esc_html_e( 'How we decide: a version wins only when the numbers are clear enough. Until then we say "Too early to tell". Tests started in your AuditYourStore account reach your site within an hour, or at once when you open this page.', 'audityourstore' ); ?></p>
</div>
