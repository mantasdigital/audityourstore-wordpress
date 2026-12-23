<?php
/**
 * The date filter of test results, and one test's numbers in the picked dates.
 *
 * @package AuditYourStore
 *
 * @var array  $audity_range  The picked dates ({ from, to }), or an empty array for the whole test.
 * @var array  $audity_args   Address parts to keep (the open test), for the filter.
 * @var string $audity_who    The picked visitors ("country:DE,FR"), or ''.
 * @var array  $audity_kinds  What can be picked: lists of { kind, label, values: [ { value, label } ] }.
 * @var array  $audity_result One test's numbers in those dates; when given, only these are shown.
 */

defined( 'ABSPATH' ) || exit;

$audity_args  = isset( $audity_args ) && is_array( $audity_args ) ? $audity_args : array();
$audity_who   = isset( $audity_who ) ? (string) $audity_who : '';
$audity_kinds = isset( $audity_kinds ) && is_array( $audity_kinds ) ? $audity_kinds : array();
$audity_keep  = '' !== $audity_who ? array_merge( $audity_args, array( 'who' => $audity_who ) ) : $audity_args;
$audity_at    = explode( ':', $audity_who, 2 );
$audity_on    = 2 === count( $audity_at ) ? explode( ',', $audity_at[1] ) : array();
if ( isset( $audity_result ) ) :
	if ( ! is_array( $audity_result ) || empty( $audity_result['arms'] ) ) {
		return;
	}
	?>
	<div class="audity-in-range">
		<p><strong><?php echo esc_html( $audity_result['text'] ); ?></strong>: <?php echo esc_html( $audity_result['words'] ); ?></p>
		<ul class="audity-mini-list">
			<?php foreach ( $audity_result['arms'] as $audity_a ) : ?>
				<li>
					<?php
					/* translators: 1: a version of the page, 2: its result, 3: how many did it, 4: visitors. */
					echo esc_html( sprintf( __( '%1$s: %2$s (%3$s of %4$s)', 'audityourstore' ), $audity_a['label'], $audity_a['result'], number_format_i18n( (int) $audity_a['wins'] ), number_format_i18n( (int) $audity_a['visitors'] ) ) );
					?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
	return;
endif;
?>
<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="audity-card audity-range">
	<?php foreach ( array_merge( array( 'page' => 'audity-tests' ), $audity_args ) as $audity_k => $audity_val ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $audity_k ); ?>" value="<?php echo esc_attr( $audity_val ); ?>">
	<?php endforeach; ?>
	<?php wp_nonce_field( 'audity_view', '_audity', false ); ?>
	<div class="audity-row">
		<label for="audity-range-from"><?php esc_html_e( 'Results from', 'audityourstore' ); ?></label>
		<input id="audity-range-from" type="date" name="from" value="<?php echo esc_attr( $audity_range ? $audity_range['from'] : '' ); ?>">
		<label for="audity-range-to"><?php esc_html_e( 'to', 'audityourstore' ); ?></label>
		<input id="audity-range-to" type="date" name="to" value="<?php echo esc_attr( $audity_range ? $audity_range['to'] : '' ); ?>">
		<button type="submit" class="button" data-audity-track="test_dates"><?php esc_html_e( 'Show these dates', 'audityourstore' ); ?></button>
		<?php
		foreach ( array( 7, 30, 90 ) as $audity_days ) :
			$audity_last = array(
				'from' => gmdate( 'Y-m-d', time() - ( $audity_days - 1 ) * DAY_IN_SECONDS ),
				'to'   => gmdate( 'Y-m-d' ),
			);
			?>
			<a data-audity-track="test_dates" href="<?php echo esc_url( AUDITY_Core_Admin::screen_url( 'audity-tests', array_merge( $audity_keep, $audity_last ) ) ); ?>">
				<?php
				/* translators: %d: number of days. */
				echo esc_html( sprintf( __( 'Last %d days', 'audityourstore' ), $audity_days ) );
				?>
			</a>
		<?php endforeach; ?>
		<?php if ( $audity_range ) : ?>
			<a data-audity-track="test_dates" href="<?php echo esc_url( AUDITY_Core_Admin::screen_url( 'audity-tests', $audity_keep ) ); ?>"><?php esc_html_e( 'All time', 'audityourstore' ); ?></a>
		<?php endif; ?>
	</div>
	<?php if ( $audity_kinds || '' !== $audity_who ) : ?>
		<details class="audity-more"<?php echo esc_attr( '' !== $audity_who ? ' open' : '' ); ?>>
			<summary><strong><?php esc_html_e( 'Results only for some visitors (countries, devices and more)', 'audityourstore' ); ?></strong></summary>
			<p>
				<label for="audity-who"><?php esc_html_e( 'Show results for', 'audityourstore' ); ?></label><br>
				<select id="audity-who" name="who[]" multiple size="10" aria-describedby="audity-who-help">
					<?php foreach ( $audity_kinds as $audity_g ) : ?>
						<optgroup label="<?php echo esc_attr( $audity_g['label'] ); ?>">
							<?php foreach ( $audity_g['values'] as $audity_o ) : ?>
								<option value="<?php echo esc_attr( $audity_g['kind'] . ':' . $audity_o['value'] ); ?>" <?php selected( $audity_at[0] === $audity_g['kind'] && in_array( (string) $audity_o['value'], $audity_on, true ) ); ?>><?php echo esc_html( $audity_o['label'] ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select>
				<br><span id="audity-who-help" class="description"><?php esc_html_e( 'Hold Ctrl (Cmd on a Mac) to pick more than one, or to take one away. Pick from one list at a time, for example several countries. A country and a device together is not possible: we keep only totals, never a list of visitors.', 'audityourstore' ); ?></span>
			</p>
			<p class="audity-row">
				<button type="submit" class="button" data-audity-track="test_who"><?php esc_html_e( 'Show these visitors', 'audityourstore' ); ?></button>
				<?php if ( '' !== $audity_who ) : ?>
					<a data-audity-track="test_who" href="<?php echo esc_url( AUDITY_Core_Admin::screen_url( 'audity-tests', array_merge( $audity_args, $audity_range ) ) ); ?>"><?php esc_html_e( 'All visitors', 'audityourstore' ); ?></a>
				<?php endif; ?>
			</p>
			<?php if ( '' !== $audity_who ) : ?>
				<p class="description"><?php esc_html_e( 'Only visitors whose country, device and so on we know are counted here, since 20 December 2026 at the earliest. The winner is always decided on the whole test.', 'audityourstore' ); ?></p>
			<?php endif; ?>
		</details>
	<?php endif; ?>
	<?php if ( $audity_range ) : ?>
		<p class="description"><?php esc_html_e( 'A visit, a result and an order each count on the day they happened (UTC), so a short range can show more results than visitors. The winner is always decided on the whole test.', 'audityourstore' ); ?></p>
	<?php endif; ?>
</form>
