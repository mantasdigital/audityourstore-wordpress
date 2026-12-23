<?php
/**
 * One test per country, device, screen, browser and source, and who sees which version (Tests, ?visitors=<id>).
 *
 * @package AuditYourStore
 *
 * @var string $audity_id Test id, already checked.
 */

defined( 'ABSPATH' ) || exit;

$audity_dates = AUDITY_Core_Tests::range();
$audity_who   = AUDITY_Core_Tests::who();
$audity_query = AUDITY_Core_Tests::range_query( $audity_dates, $audity_who );
$audity_res   = AUDITY_Core_Api::request( 'GET', '/tests/' . rawurlencode( $audity_id ) . '/visitors' . ( '' !== $audity_query ? '?' . $audity_query : '' ) );
$audity_v     = $audity_res['ok'] && is_array( $audity_res['data'] ) ? $audity_res['data'] : array();
$audity_post  = admin_url( 'admin-post.php' );
AUDITY_Core_Admin::view(
	'header',
	array(
		'audity_title' => isset( $audity_v['name'] ) ? $audity_v['name'] : __( 'Countries and devices', 'audityourstore' ),
		'audity_back'  => array( __( 'Tests', 'audityourstore' ), AUDITY_Core_Admin::screen_url( 'audity-tests', array_merge( $audity_dates, '' !== $audity_who ? array( 'who' => $audity_who ) : array() ) ) ),
	)
);
if ( ! $audity_v ) {
	echo '<div class="notice notice-warning"><p>' . esc_html( $audity_res['error'] ) . '</p></div></div>';
	return;
}
$audity_arms   = isset( $audity_v['arms'] ) && is_array( $audity_v['arms'] ) ? $audity_v['arms'] : array();
$audity_groups = isset( $audity_v['groups'] ) && is_array( $audity_v['groups'] ) ? $audity_v['groups'] : array();
$audity_kinds  = isset( $audity_v['kinds'] ) && is_array( $audity_v['kinds'] ) ? $audity_v['kinds'] : array();
$audity_locked = ! empty( $audity_v['locked'] );
AUDITY_Core_Admin::view(
	'test-range',
	array(
		'audity_range' => $audity_dates,
		'audity_args'  => array( 'visitors' => $audity_id ),
		'audity_who'   => $audity_who,
		'audity_kinds' => isset( $audity_v['whoOptions'] ) && is_array( $audity_v['whoOptions'] ) ? $audity_v['whoOptions'] : array(),
	)
);
?>
<?php if ( ! empty( $audity_v['range'] ) ) : ?>
	<div class="audity-card">
		<?php AUDITY_Core_Admin::view( 'test-range', array( 'audity_result' => $audity_v['range'] ) ); ?>
	</div>
<?php endif; ?>
<div class="audity-card">
	<h2><?php esc_html_e( 'Who sees which version', 'audityourstore' ); ?></h2>
	<?php if ( $audity_locked ) : ?>
		<p><?php echo esc_html( $audity_v['locked'] ); ?></p>
	<?php endif; ?>
	<?php if ( ! $audity_groups ) : ?>
		<p><?php esc_html_e( 'Everyone is in the test, with the same split. You can leave it like this. Add a group only if visitors from a country or on a device should see something else.', 'audityourstore' ); ?></p>
	<?php else : ?>
		<ul class="audity-mini-list">
			<?php foreach ( $audity_groups as $audity_g ) : ?>
				<li class="audity-row">
					<span><strong><?php echo esc_html( $audity_g['who'] ); ?></strong>: <?php echo esc_html( $audity_g['sees'] ); ?></span>
					<?php if ( ! $audity_locked ) : ?>
						<form method="post" action="<?php echo esc_url( $audity_post ); ?>" class="audity-inline-form">
							<input type="hidden" name="action" value="audity_test_visitors">
							<input type="hidden" name="vis_do" value="remove">
							<input type="hidden" name="vis_key" value="<?php echo esc_attr( $audity_g['key'] ); ?>">
							<input type="hidden" name="test_id" value="<?php echo esc_attr( $audity_id ); ?>">
							<?php wp_nonce_field( 'audity_test_visitors', '_wpnonce', false ); ?>
							<button type="submit" class="button-link audity-danger-link" data-audity-once><?php esc_html_e( 'Remove', 'audityourstore' ); ?><span class="screen-reader-text"> <?php echo esc_html( $audity_g['who'] ); ?></span></button>
						</form>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( ! $audity_locked ) : ?>
			<form method="post" action="<?php echo esc_url( $audity_post ); ?>" class="audity-row">
				<input type="hidden" name="action" value="audity_test_visitors">
				<input type="hidden" name="vis_do" value="rest">
				<input type="hidden" name="test_id" value="<?php echo esc_attr( $audity_id ); ?>">
				<?php wp_nonce_field( 'audity_test_visitors', '_wpnonce', false ); ?>
				<label for="audity-vis-rest"><?php esc_html_e( 'Everyone else', 'audityourstore' ); ?></label>
				<select id="audity-vis-rest" name="vis_show">
					<option value="test"><?php esc_html_e( 'In the test', 'audityourstore' ); ?></option>
					<?php foreach ( $audity_arms as $audity_a ) : ?>
						<option value="<?php echo esc_attr( $audity_a['arm'] ); ?>" <?php selected( isset( $audity_v['rest'] ) ? $audity_v['rest'] : '', $audity_a['arm'] ); ?>>
							<?php
							/* translators: %s: a version of the page, for example "The new version". */
							echo esc_html( sprintf( __( 'Always: %s', 'audityourstore' ), $audity_a['label'] ) );
							?>
						</option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button" data-audity-once><?php esc_html_e( 'Save', 'audityourstore' ); ?></button>
			</form>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( ! empty( $audity_v['mixed'] ) ) : ?>
		<p class="description"><?php echo esc_html( $audity_v['mixed'] ); ?></p>
	<?php endif; ?>
</div>

<?php if ( ! $audity_locked ) : ?>
	<form method="post" action="<?php echo esc_url( $audity_post ); ?>" class="audity-card">
		<h2><?php esc_html_e( 'Add a group', 'audityourstore' ); ?></h2>
		<input type="hidden" name="action" value="audity_test_visitors">
		<input type="hidden" name="vis_do" value="add">
		<input type="hidden" name="test_id" value="<?php echo esc_attr( $audity_id ); ?>">
		<?php wp_nonce_field( 'audity_test_visitors', '_wpnonce', false ); ?>
		<?php
		$audity_fields = array(
			'countries' => array( __( 'Country', 'audityourstore' ), __( 'Any country', 'audityourstore' ) ),
			'devices'   => array( __( 'Device', 'audityourstore' ), __( 'Any device', 'audityourstore' ) ),
			'browsers'  => array( __( 'Browser', 'audityourstore' ), __( 'Any browser', 'audityourstore' ) ),
			'systems'   => array( __( 'System', 'audityourstore' ), __( 'Any system', 'audityourstore' ) ),
		);
		foreach ( $audity_fields as $audity_f => $audity_words ) :
			$audity_list = isset( $audity_v['options'][ $audity_f ] ) && is_array( $audity_v['options'][ $audity_f ] ) ? $audity_v['options'][ $audity_f ] : array();
			?>
			<p>
				<label for="audity-vis-<?php echo esc_attr( $audity_f ); ?>"><?php echo esc_html( $audity_words[0] ); ?></label><br>
				<select id="audity-vis-<?php echo esc_attr( $audity_f ); ?>" name="vis_<?php echo esc_attr( $audity_f ); ?>[]">
					<option value=""><?php echo esc_html( $audity_words[1] ); ?></option>
					<?php foreach ( $audity_list as $audity_o ) : ?>
						<option value="<?php echo esc_attr( $audity_o['value'] ); ?>"><?php echo esc_html( $audity_o['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endforeach; ?>
		<p>
			<label for="audity-vis-show"><?php esc_html_e( 'These visitors see', 'audityourstore' ); ?></label><br>
			<select id="audity-vis-show" name="vis_show">
				<option value="test"><?php esc_html_e( 'In the test', 'audityourstore' ); ?></option>
				<?php if ( 2 === count( $audity_arms ) ) : ?>
					<option value="own"><?php esc_html_e( 'In the test, with their own share', 'audityourstore' ); ?></option>
				<?php endif; ?>
				<?php foreach ( $audity_arms as $audity_a ) : ?>
					<option value="<?php echo esc_attr( $audity_a['arm'] ); ?>">
						<?php
						/* translators: %s: a version of the page, for example "The new version". */
						echo esc_html( sprintf( __( 'Always: %s', 'audityourstore' ), $audity_a['label'] ) );
						?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php if ( 2 === count( $audity_arms ) ) : ?>
			<p>
				<label for="audity-vis-share"><?php esc_html_e( 'With their own share: how many of them see the new version, in %', 'audityourstore' ); ?></label><br>
				<input id="audity-vis-share" type="number" name="vis_share" min="1" max="99" value="50" class="small-text">
			</p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Everything you pick must fit: a country and a phone means phones in that country. The newest group comes first. Visitors who always see one version are not counted.', 'audityourstore' ); ?></p>
		<p><button type="submit" class="button button-primary" data-audity-once><?php esc_html_e( 'Save this group', 'audityourstore' ); ?></button></p>
	</form>
<?php endif; ?>

<div class="audity-card">
	<h2><?php esc_html_e( 'Results per kind of visitor', 'audityourstore' ); ?></h2>
	<?php if ( ! $audity_kinds && $audity_dates ) : ?>
		<p><?php esc_html_e( 'No visitors were counted by country, device and so on in these dates. Pick other dates or all time.', 'audityourstore' ); ?></p>
	<?php elseif ( ! $audity_kinds ) : ?>
		<p><?php esc_html_e( 'Nothing counted yet. From now on each visitor of this test is also counted by country, device, screen and browser.', 'audityourstore' ); ?></p>
	<?php else : ?>
		<p><?php echo esc_html( $audity_v['measure'] . '. ' . $audity_v['note'] ); ?></p>
		<?php if ( ! empty( $audity_v['since'] ) ) : ?>
			<p class="description">
				<?php
				/* translators: %s: a date. */
				echo esc_html( sprintf( __( 'Counted like this since %s.', 'audityourstore' ), $audity_v['since'] ) );
				?>
			</p>
		<?php endif; ?>
		<?php foreach ( $audity_kinds as $audity_i => $audity_k ) : ?>
			<details class="audity-more"<?php echo 0 === $audity_i ? ' open' : ''; ?>>
				<summary><strong><?php echo esc_html( $audity_k['label'] ); ?></strong></summary>
				<div class="audity-scroll">
					<table class="widefat striped">
						<thead>
							<tr>
								<th scope="col"><?php echo esc_html( $audity_k['label'] ); ?></th>
								<?php foreach ( $audity_arms as $audity_a ) : ?>
									<th scope="col"><?php echo esc_html( $audity_a['label'] ); ?></th>
								<?php endforeach; ?>
								<th scope="col"><?php esc_html_e( 'What it says', 'audityourstore' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $audity_k['rows'] as $audity_r ) : ?>
								<tr>
									<th scope="row"><?php echo esc_html( $audity_r['label'] ); ?></th>
									<?php foreach ( $audity_r['arms'] as $audity_a ) : ?>
										<td>
											<strong><?php echo esc_html( $audity_a['result'] ); ?></strong><br>
											<?php
											/* translators: 1: how many did it, 2: visitors. */
											echo esc_html( sprintf( __( '%1$s of %2$s', 'audityourstore' ), number_format_i18n( (int) $audity_a['wins'] ), number_format_i18n( (int) $audity_a['visitors'] ) ) );
											?>
										</td>
									<?php endforeach; ?>
									<td><?php echo esc_html( $audity_r['words'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</details>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
<?php if ( ! empty( $audity_v['history'] ) && is_array( $audity_v['history'] ) ) : ?>
	<div class="audity-card">
		<h2><?php esc_html_e( 'Change history', 'audityourstore' ); ?></h2>
		<ul class="audity-mini-list">
			<?php foreach ( $audity_v['history'] as $audity_h ) : ?>
				<li><strong><?php echo esc_html( $audity_h['day'] ); ?>:</strong> <?php echo esc_html( $audity_h['text'] ); ?></li>
			<?php endforeach; ?>
		</ul>
		<p class="description"><?php esc_html_e( 'Every change is kept since 20 December 2026. Earlier ones are known only in part.', 'audityourstore' ); ?></p>
	</div>
<?php endif; ?>
</div>
