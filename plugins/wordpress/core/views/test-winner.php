<?php
/**
 * "Your test has a winner": one card per test that waits for an answer, on Home and Tests. The admin script opens the
 * first one as a pop-up once per visit; without the script the card works by itself.
 *
 * @package AuditYourStore
 *
 * @var array $audity_tests The tests of AUDITY_Core_Tests::summary().
 */

defined( 'ABSPATH' ) || exit;

$audity_w_post = admin_url( 'admin-post.php' );
$audity_w_me   = AUDITY_Core_Api::me();
$audity_w_rule = isset( $audity_w_me['winRule'] ) ? $audity_w_me['winRule'] : 'ask';
$audity_w_form = function ( $win_do, $id ) use ( $audity_w_post ) {
	echo '<form method="post" action="' . esc_url( $audity_w_post ) . '" class="audity-win-form">';
	echo '<input type="hidden" name="action" value="audity_test_win"><input type="hidden" name="win_do" value="' . esc_attr( $win_do ) . '">';
	echo '<input type="hidden" name="test_id" value="' . esc_attr( $id ) . '">';
	wp_nonce_field( 'audity_test_win', '_wpnonce', false );
};
foreach ( (array) $audity_tests as $audity_w ) :
	if ( empty( $audity_w['ask'] ) || ! is_array( $audity_w['ask'] ) || empty( $audity_w['id'] ) ) {
		continue;
	}
	$audity_w_id  = (string) $audity_w['id'];
	$audity_w_arm = isset( $audity_w['ask']['arm'] ) ? $audity_w['ask']['arm'] : '';
	?>
	<section class="audity-card audity-win" data-audity-win="<?php echo esc_attr( $audity_w_id ); ?>" aria-label="<?php esc_attr_e( 'Your test has a winner', 'audityourstore' ); ?>">
		<div class="audity-win-in">
			<h2><?php esc_html_e( 'Your test has a winner', 'audityourstore' ); ?></h2>
			<p><strong><?php echo esc_html( isset( $audity_w['name'] ) ? $audity_w['name'] : '' ); ?></strong><br><?php echo esc_html( isset( $audity_w['sentence'] ) ? $audity_w['sentence'] : '' ); ?></p>
			<p class="description"><?php esc_html_e( 'It can still be luck now and then. A longer test is surer.', 'audityourstore' ); ?></p>
			<?php if ( 'B' === $audity_w_arm || 'C' === $audity_w_arm ) : ?>
				<?php $audity_w_form( 'keep', $audity_w_id ); ?>
					<input type="hidden" name="arm" value="<?php echo esc_attr( $audity_w_arm ); ?>">
					<button type="submit" class="button button-primary" data-audity-once><?php esc_html_e( 'End it and show the new version to everyone', 'audityourstore' ); ?></button>
					<p class="description"><?php esc_html_e( 'It shows while this plugin is connected. To keep it for good, make the same change on your page. You can undo it any time.', 'audityourstore' ); ?></p>
				</form>
			<?php endif; ?>
			<?php $audity_w_form( 'stop', $audity_w_id ); ?>
				<button type="submit" class="button" data-audity-once><?php esc_html_e( 'End it, everyone sees my page as it is today', 'audityourstore' ); ?></button>
			</form>
			<?php $audity_w_form( 'later', $audity_w_id ); ?>
				<span class="audity-row">
					<button type="submit" class="button" data-audity-once><?php esc_html_e( 'Keep it running', 'audityourstore' ); ?></button>
					<label><?php esc_html_e( 'and ask me again in', 'audityourstore' ); ?>
						<select name="weeks">
							<?php foreach ( array( 1, 2, 4 ) as $audity_w_n ) : ?>
								<option value="<?php echo esc_attr( $audity_w_n ); ?>">
									<?php
									/* translators: %d: number of weeks. */
									echo esc_html( sprintf( _n( '%d week', '%d weeks', $audity_w_n, 'audityourstore' ), $audity_w_n ) );
									?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>
				</span>
			</form>
			<?php $audity_w_form( 'never', $audity_w_id ); ?>
				<button type="submit" class="button" data-audity-once><?php esc_html_e( 'Keep it running, do not ask about this test', 'audityourstore' ); ?></button>
			</form>
			<?php $audity_w_form( 'rule', '' ); ?>
				<span class="audity-row">
					<label><?php esc_html_e( 'For all tests, when one has a winner:', 'audityourstore' ); ?>
						<select name="win_rule">
							<?php foreach ( AUDITY_Core_Tests::win_options() as $audity_w_v => $audity_w_label ) : ?>
								<option value="<?php echo esc_attr( $audity_w_v ); ?>" <?php selected( $audity_w_rule, $audity_w_v ); ?>><?php echo esc_html( $audity_w_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<button type="submit" class="button"><?php esc_html_e( 'Save', 'audityourstore' ); ?></button>
				</span>
			</form>
		</div>
	</section>
<?php endforeach; ?>
