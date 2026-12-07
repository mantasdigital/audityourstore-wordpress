<?php
/**
 * Points: [ Summary | List ], filters, three dots per point, dismiss with Undo, "Needs your answer", and the
 * point page (?point=<id>) with Previous / Next in the current order.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

$audity_base  = admin_url( 'admin.php?page=audity-points' );
$audity_prefs = AUDITY_Core_Admin::prefs();
// Read-only view state from the address (filters, the open point). No action is taken from these.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$audity_view   = isset( $_GET['view'] ) && in_array( $_GET['view'], array( 'summary', 'list' ), true ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : $audity_prefs['view'];
$audity_status = isset( $_GET['status'] ) && in_array( $_GET['status'], array( 'todo', 'done', 'answer', 'dismissed', 'all' ), true ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'todo';
$audity_cat    = isset( $_GET['cat'] ) ? sanitize_text_field( wp_unslash( $_GET['cat'] ) ) : '';
$audity_q      = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
$audity_open   = isset( $_GET['point'] ) ? substr( sanitize_text_field( wp_unslash( $_GET['point'] ) ), 0, 200 ) : '';
$audity_fresh  = isset( $_GET['refresh'] );
// phpcs:enable WordPress.Security.NonceVerification.Recommended

if ( ! AUDITY_Core_Settings::connected() ) {
	AUDITY_Core_Admin::view( 'header', array( 'audity_title' => __( 'Points', 'audityourstore' ) ) );
	echo '<div class="audity-card audity-empty"><p>' . esc_html( AUDITY_Core_Copy::words( 'not_connected' ) ) . '</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=audity-home' ) ) . '">' . esc_html__( 'Connect your site', 'audityourstore' ) . '</a></p></div></div>';
	return;
}

$audity_data   = AUDITY_Bundle::points( $audity_fresh );
$audity_ai     = AUDITY_Bundle::ai_setup( $audity_fresh );
$audity_points = $audity_data['points'];
$audity_audit  = AUDITY_Bundle::audit_state();
$audity_can_run = isset( $audity_audit['status'] ) && 'available' === $audity_audit['status'];
$audity_run_url = admin_url( 'admin.php?page=audity-home' );

/**
 * The three dots menu of one point (actions depend on its state; Dismiss last, after a line).
 *
 * @param array  $p   Point.
 * @param string $key Report key.
 */
$audity_dots = function ( $p, $key ) use ( $audity_base, $audity_ai ) {
	$items = array();
	// Done for you: only for a point the AI can do (the service says which), opened on AuditYourStore in a new tab.
	if ( $audity_ai['ok'] && 'active' === $p['state'] && isset( $audity_ai['can'][ $p['id'] ] ) && 'ai' === $audity_ai['can'][ $p['id'] ] ) {
		$items[] = array( 'ai', __( 'Let the AI do it', 'audityourstore' ), AUDITY_Bundle::pick_url( $audity_ai['pickUrl'], array( $p['id'] ) ) );
	}
	if ( 'check' === $p['kind'] && 'active' === $p['state'] && '' === $p['answer'] ) {
		$items[] = array( 'answer', __( 'Answer the question', 'audityourstore' ), add_query_arg( 'point', $p['id'], $audity_base ) );
	} elseif ( 'done' === $p['state'] ) {
		$items[] = array( 'active', __( 'Mark as to do', 'audityourstore' ), '' );
	} elseif ( 'active' === $p['state'] ) {
		$items[] = array( 'done', __( 'Mark as done', 'audityourstore' ), '' );
	}
	$items[] = array( 'open', __( 'Open the point', 'audityourstore' ), add_query_arg( 'point', $p['id'], $audity_base ) );
	$items[] = array( 'ask', __( 'Ask a person about this point', 'audityourstore' ), 'mailto:hi@audityourstore.com?subject=' . rawurlencode( 'Point: ' . $p['title'] ) );
	if ( 'dismissed' === $p['state'] ) {
		$items[] = array( 'restore', __( 'Restore', 'audityourstore' ), '' );
	} else {
		$items[] = array( 'sep', '', '' );
		$items[] = array( 'dismissed', __( 'Dismiss', 'audityourstore' ), '' );
	}
	$menu_id = 'audity-menu-' . md5( $p['id'] );
	?>
	<div class="audity-dots" data-audity-dots>
		<button type="button" class="button-link audity-dots-btn" aria-haspopup="menu" aria-expanded="false" aria-controls="<?php echo esc_attr( $menu_id ); ?>">
			<span class="dashicons dashicons-ellipsis" aria-hidden="true"></span>
			<span class="screen-reader-text">
				<?php
				/* translators: %s: point title. */
				echo esc_html( sprintf( __( 'More actions: %s', 'audityourstore' ), $p['title'] ) );
				?>
			</span>
		</button>
		<ul class="audity-menu" id="<?php echo esc_attr( $menu_id ); ?>" role="menu" hidden>
			<?php foreach ( $items as $it ) : ?>
				<?php if ( 'sep' === $it[0] ) : ?>
					<li role="separator" class="audity-menu-sep"></li>
				<?php elseif ( 'ai' === $it[0] ) : ?>
					<li role="none"><a role="menuitem" tabindex="-1" href="<?php echo esc_url( $it[2] ); ?>" target="_blank" rel="noopener" data-audity-ai-one><?php echo esc_html( $it[1] ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a></li>
				<?php elseif ( '' !== $it[2] ) : ?>
					<li role="none"><a role="menuitem" tabindex="-1" href="<?php echo esc_url( $it[2] ); ?>"><?php echo esc_html( $it[1] ); ?></a></li>
				<?php else : ?>
					<li role="none"><button type="button" role="menuitem" tabindex="-1" data-audity-set="<?php echo esc_attr( 'restore' === $it[0] ? 'active' : $it[0] ); ?>" data-report="<?php echo esc_attr( $key ); ?>" data-id="<?php echo esc_attr( $p['id'] ); ?>" data-title="<?php echo esc_attr( $p['title'] ); ?>" data-was="<?php echo esc_attr( $p['state'] ); ?>"><?php echo esc_html( $it[1] ); ?></button></li>
				<?php endif; ?>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
};

/**
 * Yes / No / Not sure for a point that needs an answer.
 *
 * @param array  $p   Point.
 * @param string $key Report key.
 */
$audity_answer = function ( $p, $key ) {
	?>
	<div class="audity-answer" role="group" aria-label="<?php esc_attr_e( 'Your answer', 'audityourstore' ); ?>">
		<?php foreach ( array( 'yes' => __( 'Yes, it is a problem', 'audityourstore' ), 'no' => __( 'No', 'audityourstore' ), 'not_sure' => __( 'Not sure', 'audityourstore' ) ) as $a => $label ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="audity-inline-form">
				<input type="hidden" name="action" value="audity_point_set">
				<input type="hidden" name="reportKey" value="<?php echo esc_attr( $key ); ?>">
				<input type="hidden" name="id" value="<?php echo esc_attr( $p['id'] ); ?>">
				<input type="hidden" name="answer" value="<?php echo esc_attr( $a ); ?>">
				<input type="hidden" name="return_point" value="<?php echo esc_attr( $p['id'] ); ?>">
				<?php wp_nonce_field( 'audity_point_set' ); ?>
				<button type="submit" class="button" data-audity-answer="<?php echo esc_attr( $a ); ?>" data-report="<?php echo esc_attr( $key ); ?>" data-id="<?php echo esc_attr( $p['id'] ); ?>"><?php echo esc_html( $label ); ?></button>
			</form>
		<?php endforeach; ?>
	</div>
	<?php
};

/**
 * Done for you: the tick box of one point (44 px, a real label). A point the AI cannot do is shown greyed with the
 * reason, and cannot be ticked or counted.
 *
 * @param array $p Point.
 */
$audity_pick_box = function ( $p ) use ( $audity_ai ) {
	if ( ! $audity_ai['ok'] || 'active' !== $p['state'] || 'check' === $p['kind'] ) {
		return;
	}
	$can = isset( $audity_ai['can'][ $p['id'] ] ) ? $audity_ai['can'][ $p['id'] ] : 'steps';
	if ( 'ai' !== $can ) {
		$words = isset( $audity_ai['words'][ $p['id'] ] ) && '' !== $audity_ai['words'][ $p['id'] ] ? $audity_ai['words'][ $p['id'] ] : __( 'Steps only', 'audityourstore' );
		$why   = isset( $audity_ai['why'][ $p['id'] ] ) ? $audity_ai['why'][ $p['id'] ] : '';
		?>
		<span class="audity-pick is-off" data-audity-pick-off="<?php echo esc_attr( $p['id'] ); ?>"><span class="audity-chip"><?php echo esc_html( $words ); ?></span><?php if ( '' !== $why ) : ?> <span class="description"><?php echo esc_html( $why ); ?></span><?php endif; ?></span>
		<?php
		return;
	}
	$box_id = 'audity-pick-' . md5( $p['id'] );
	?>
	<label class="audity-pick" for="<?php echo esc_attr( $box_id ); ?>">
		<input type="checkbox" id="<?php echo esc_attr( $box_id ); ?>" value="<?php echo esc_attr( $p['id'] ); ?>" data-audity-pick>
		<span class="screen-reader-text">
			<?php
			/* translators: %s: point title. */
			echo esc_html( sprintf( __( 'Let the AI do it: %s', 'audityourstore' ), $p['title'] ) );
			?>
		</span>
	</label>
	<?php
};

$audity_status_words = array(
	'todo'      => __( 'To do', 'audityourstore' ),
	'done'      => __( 'Done', 'audityourstore' ),
	'answer'    => __( 'Needs your answer', 'audityourstore' ),
	'dismissed' => __( 'Dismissed', 'audityourstore' ),
);

// ---------------------------------------------------------------------------------------------------------------
// One point.
// ---------------------------------------------------------------------------------------------------------------
if ( '' !== $audity_open ) {
	$audity_found = null;
	foreach ( $audity_points as $audity_i => $audity_p ) {
		if ( $audity_p['id'] === $audity_open ) {
			$audity_found = $audity_p;
			$audity_pos   = $audity_i;
		}
	}
	AUDITY_Core_Admin::view(
		'header',
		array(
			'audity_title' => $audity_found ? $audity_found['title'] : __( 'Point not found', 'audityourstore' ),
			'audity_back'  => array( __( 'Points', 'audityourstore' ), add_query_arg( 'view', 'list', $audity_base ) ),
		)
	);
	if ( ! $audity_found ) {
		echo '<div class="audity-card"><p>' . esc_html__( 'This point is not in your latest audit.', 'audityourstore' ) . '</p></div></div>';
		return;
	}
	$audity_key    = $audity_data['reportKey'];
	$audity_bucket = AUDITY_Bundle::bucket( $audity_found );
	?>
	<p class="audity-crumb"><?php echo esc_html( __( 'Points', 'audityourstore' ) . ' > ' . AUDITY_Bundle::category_words( $audity_found['category'] ) ); ?></p>
	<div class="audity-card audity-point" data-audity-point="<?php echo esc_attr( $audity_found['id'] ); ?>">
		<div class="audity-row">
			<span class="audity-pill is-<?php echo esc_attr( $audity_bucket ); ?>"><?php echo esc_html( $audity_status_words[ $audity_bucket ] ); ?></span>
			<span class="audity-chip"><?php echo esc_html( AUDITY_Core_Copy::severity( $audity_found['severity'] ) ); ?></span>
			<?php $audity_dots( $audity_found, $audity_key ); ?>
		</div>
		<?php if ( 'answer' === $audity_bucket ) : ?>
			<h2><?php esc_html_e( 'We could not confirm this on your site. Is it a problem?', 'audityourstore' ); ?></h2>
			<?php $audity_answer( $audity_found, $audity_key ); ?>
		<?php endif; ?>
		<?php if ( 'free' === $audity_data['source'] && $audity_data['hasShot'] ) : ?>
			<h2><?php esc_html_e( 'Your page when we checked it', 'audityourstore' ); ?></h2>
			<button type="button" class="audity-shot" data-audity-lightbox aria-label="<?php esc_attr_e( 'Open the picture larger', 'audityourstore' ); ?>">
				<img src="<?php echo esc_url( AUDITY_Bundle::shot_url( $audity_key ) ); ?>" alt="<?php esc_attr_e( 'Your home page when the audit checked it', 'audityourstore' ); ?>" loading="lazy">
			</button>
		<?php elseif ( '' !== $audity_data['reportUrl'] ) : ?>
			<p><a href="<?php echo esc_url( $audity_data['reportUrl'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See this point with its marked picture in your full report', 'audityourstore' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a></p>
		<?php endif; ?>
		<?php if ( '' !== $audity_found['description'] ) : ?>
			<h2><?php esc_html_e( 'Why it matters', 'audityourstore' ); ?></h2>
			<p><?php echo nl2br( esc_html( $audity_found['description'] ) ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $audity_found['recommendation'] ) : ?>
			<h2><?php esc_html_e( 'What to do', 'audityourstore' ); ?></h2>
			<p><?php echo nl2br( esc_html( $audity_found['recommendation'] ) ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $audity_prefs['advanced'] ) ) : ?>
			<p class="description"><?php echo esc_html( __( 'Check:', 'audityourstore' ) . ' ' . $audity_found['id'] ); ?></p>
		<?php endif; ?>
		<div class="audity-row">
			<?php
			$audity_acts = array();
			if ( 'active' === $audity_found['state'] && 'answer' !== $audity_bucket ) {
				$audity_acts['done'] = __( 'Mark as done', 'audityourstore' );
			}
			if ( 'active' !== $audity_found['state'] ) {
				$audity_acts['active'] = 'dismissed' === $audity_found['state'] ? __( 'Restore', 'audityourstore' ) : __( 'Mark as to do', 'audityourstore' );
			}
			if ( 'dismissed' !== $audity_found['state'] ) {
				$audity_acts['dismissed'] = __( 'Dismiss', 'audityourstore' );
			}
			foreach ( $audity_acts as $audity_state => $audity_label ) :
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="audity-inline-form">
					<input type="hidden" name="action" value="audity_point_set">
					<input type="hidden" name="reportKey" value="<?php echo esc_attr( $audity_key ); ?>">
					<input type="hidden" name="id" value="<?php echo esc_attr( $audity_found['id'] ); ?>">
					<input type="hidden" name="state" value="<?php echo esc_attr( $audity_state ); ?>">
					<input type="hidden" name="return_point" value="<?php echo esc_attr( $audity_found['id'] ); ?>">
					<?php wp_nonce_field( 'audity_point_set' ); ?>
					<button type="submit" class="<?php echo esc_attr( 'done' === $audity_state ? 'button button-primary' : 'button' ); ?>" data-audity-once><?php echo esc_html( $audity_label ); ?></button>
				</form>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
	$audity_prev = $audity_pos > 0 ? $audity_points[ $audity_pos - 1 ] : null;
	$audity_next = $audity_pos < count( $audity_points ) - 1 ? $audity_points[ $audity_pos + 1 ] : null;
	?>
	<nav class="audity-row audity-prevnext" aria-label="<?php esc_attr_e( 'Other points', 'audityourstore' ); ?>">
		<?php if ( $audity_prev ) : ?>
			<a href="<?php echo esc_url( add_query_arg( 'point', $audity_prev['id'], $audity_base ) ); ?>" data-audity-key="k">&larr; <?php echo esc_html( $audity_prev['title'] ); ?></a>
		<?php endif; ?>
		<?php if ( $audity_next ) : ?>
			<a href="<?php echo esc_url( add_query_arg( 'point', $audity_next['id'], $audity_base ) ); ?>" data-audity-key="j"><?php echo esc_html( $audity_next['title'] ); ?> &rarr;</a>
		<?php endif; ?>
	</nav>
	</div>
	<?php
	return;
}

// ---------------------------------------------------------------------------------------------------------------
// Summary or List.
// ---------------------------------------------------------------------------------------------------------------
AUDITY_Core_Admin::view(
	'header',
	array(
		'audity_title'  => __( 'Points', 'audityourstore' ),
		'audity_action' => $audity_can_run ? array( __( 'Run a new audit', 'audityourstore' ), $audity_run_url ) : array(),
	)
);
if ( ! empty( $audity_data['stale'] ) || ( ! $audity_data['ok'] && '' !== $audity_data['error'] ) ) {
	echo '<div class="notice notice-warning"><p>' . esc_html( $audity_data['error'] ) . '</p></div>';
}
if ( empty( $audity_points ) ) {
	?>
	<div class="audity-card audity-empty">
		<?php if ( null === $audity_data['source'] ) : ?>
			<p><?php esc_html_e( 'No audit yet.', 'audityourstore' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( $audity_run_url ); ?>"><?php esc_html_e( 'Get my free audit', 'audityourstore' ); ?></a></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Your audit found nothing to fix. Well done.', 'audityourstore' ); ?></p>
		<?php endif; ?>
	</div>
	</div>
	<?php
	return;
}

$audity_key    = $audity_data['reportKey'];
$audity_counts = array(
	'todo'      => 0,
	'done'      => 0,
	'answer'    => 0,
	'dismissed' => 0,
	'all'       => count( $audity_points ),
);
foreach ( $audity_points as $audity_p ) {
	++$audity_counts[ AUDITY_Bundle::bucket( $audity_p ) ];
}
// The top 3 open issues are the "Fix first" ones (severity order, the list's own order).
$audity_first = array();
foreach ( $audity_points as $audity_p ) {
	if ( 'todo' === AUDITY_Bundle::bucket( $audity_p ) && 'check' !== $audity_p['kind'] && count( $audity_first ) < 3 ) {
		$audity_first[] = $audity_p['id'];
	}
}
?>
<div class="audity-seg audity-views" role="group" aria-label="<?php esc_attr_e( 'View', 'audityourstore' ); ?>">
	<?php foreach ( array( 'summary' => __( 'Summary', 'audityourstore' ), 'list' => __( 'List', 'audityourstore' ) ) as $audity_v => $audity_label ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="audity-inline-form">
			<input type="hidden" name="action" value="audity_points_view">
			<input type="hidden" name="view" value="<?php echo esc_attr( $audity_v ); ?>">
			<?php wp_nonce_field( 'audity_points_view' ); ?>
			<button type="submit" class="button<?php echo $audity_v === $audity_view ? ' is-current' : ''; ?>" aria-pressed="<?php echo $audity_v === $audity_view ? 'true' : 'false'; ?>"><?php echo esc_html( $audity_label ); ?></button>
		</form>
	<?php endforeach; ?>
</div>
<div class="audity-just" data-audity-just hidden></div>

<?php if ( 'summary' === $audity_view ) : ?>
	<div class="audity-summary">
		<section class="audity-card audity-scorecard">
			<?php if ( null !== $audity_data['score'] ) : ?>
				<p class="audity-score"><span class="audity-score-num"><?php echo esc_html( (string) $audity_data['score'] ); ?></span>
					<span>
						<?php
						/* translators: %s: a date. */
						echo esc_html( sprintf( __( 'out of 100, measured on %s', 'audityourstore' ), AUDITY_Core_Copy::date( $audity_data['measuredAt'] ) ) );
						?>
					</span>
				</p>
			<?php endif; ?>
			<p>
				<?php
				/* translators: 1: open points, 2: points passed. */
				echo esc_html( sprintf( __( '%1$d points to fix. %2$d checks passed.', 'audityourstore' ), (int) $audity_counts['todo'], (int) $audity_data['passed'] ) );
				?>
				<?php if ( 'free' === $audity_data['source'] ) : ?>
					<?php esc_html_e( 'This is the free audit of your home page.', 'audityourstore' ); ?>
					<a href="<?php echo esc_url( AUDITY_API_BASE . '/pricing' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'A full audit checks every page type', 'audityourstore' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a>
				<?php elseif ( '' !== $audity_data['reportUrl'] ) : ?>
					<a href="<?php echo esc_url( $audity_data['reportUrl'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open your full report', 'audityourstore' ); ?></a>
				<?php endif; ?>
			</p>
		</section>

		<?php if ( $audity_first ) : ?>
			<section class="audity-card">
				<h2><?php esc_html_e( 'Do these 3 first', 'audityourstore' ); ?></h2>
				<ol class="audity-first">
					<?php foreach ( $audity_points as $audity_p ) : ?>
						<?php
						if ( ! in_array( $audity_p['id'], $audity_first, true ) ) {
							continue;
						}
						?>
						<li data-audity-row="<?php echo esc_attr( $audity_p['id'] ); ?>">
							<?php $audity_pick_box( $audity_p ); ?>
							<a href="<?php echo esc_url( add_query_arg( 'point', $audity_p['id'], $audity_base ) ); ?>"><strong><?php echo esc_html( $audity_p['title'] ); ?></strong></a>
							<?php if ( '' !== $audity_p['description'] ) : ?>
								<br><span class="description"><?php echo esc_html( wp_trim_words( $audity_p['description'], 24 ) ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			</section>
		<?php endif; ?>

		<?php
		$audity_cats = array();
		foreach ( $audity_points as $audity_p ) {
			$audity_c = $audity_p['category'];
			if ( ! isset( $audity_cats[ $audity_c ] ) ) {
				$audity_cats[ $audity_c ] = array(
					'todo'   => 0,
					'answer' => 0,
					'all'    => 0,
				);
			}
			$audity_b = AUDITY_Bundle::bucket( $audity_p );
			++$audity_cats[ $audity_c ]['all'];
			if ( isset( $audity_cats[ $audity_c ][ $audity_b ] ) ) {
				++$audity_cats[ $audity_c ][ $audity_b ];
			}
		}
		?>
		<section class="audity-card">
			<h2><?php esc_html_e( 'By part of your site', 'audityourstore' ); ?></h2>
			<ul class="audity-tiles">
				<?php foreach ( $audity_cats as $audity_c => $audity_n ) : ?>
					<li><a href="<?php echo esc_url( add_query_arg( array( 'view' => 'list', 'cat' => $audity_c, 'status' => 'all' ), $audity_base ) ); ?>">
						<strong><?php echo esc_html( AUDITY_Bundle::category_words( $audity_c ) ); ?></strong>
						<span>
							<?php
							/* translators: %d: number of points to fix. */
							echo esc_html( sprintf( _n( '%d to fix', '%d to fix', $audity_n['todo'], 'audityourstore' ), $audity_n['todo'] ) );
							if ( $audity_n['answer'] ) {
								/* translators: %d: number of questions. */
								echo esc_html( ' · ' . sprintf( _n( '%d needs your answer', '%d need your answer', $audity_n['answer'], 'audityourstore' ), $audity_n['answer'] ) );
							}
							?>
						</span>
					</a></li>
				<?php endforeach; ?>
			</ul>
		</section>

		<?php if ( $audity_counts['answer'] ) : ?>
			<section class="audity-card">
				<h2>
					<?php
					/* translators: %d: number of questions. */
					echo esc_html( sprintf( __( 'Needs your answer (%d)', 'audityourstore' ), $audity_counts['answer'] ) );
					?>
				</h2>
				<p class="description"><?php esc_html_e( 'We could not confirm these on your site. They never count in your score until you answer.', 'audityourstore' ); ?></p>
				<ul class="audity-questions">
					<?php foreach ( $audity_points as $audity_p ) : ?>
						<?php
						if ( 'answer' !== AUDITY_Bundle::bucket( $audity_p ) ) {
							continue;
						}
						?>
						<li data-audity-row="<?php echo esc_attr( $audity_p['id'] ); ?>"><p><a href="<?php echo esc_url( add_query_arg( 'point', $audity_p['id'], $audity_base ) ); ?>"><?php echo esc_html( $audity_p['title'] ); ?></a></p><?php $audity_answer( $audity_p, $audity_key ); ?></li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>

		<?php if ( $audity_counts['dismissed'] ) : ?>
			<details class="audity-card audity-dismissed">
				<summary>
					<?php
					/* translators: %d: number of dismissed points. */
					echo esc_html( sprintf( __( 'Dismissed (%d)', 'audityourstore' ), $audity_counts['dismissed'] ) );
					?>
				</summary>
				<ul>
					<?php foreach ( $audity_points as $audity_p ) : ?>
						<?php
						if ( 'dismissed' !== $audity_p['state'] ) {
							continue;
						}
						?>
						<li data-audity-row="<?php echo esc_attr( $audity_p['id'] ); ?>"><s><?php echo esc_html( $audity_p['title'] ); ?></s> <button type="button" class="button-link" data-audity-set="active" data-report="<?php echo esc_attr( $audity_key ); ?>" data-id="<?php echo esc_attr( $audity_p['id'] ); ?>" data-title="<?php echo esc_attr( $audity_p['title'] ); ?>" data-was="dismissed"><?php esc_html_e( 'Restore', 'audityourstore' ); ?></button></li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>
	</div>
<?php else : ?>
	<?php
	$audity_shown = array();
	foreach ( $audity_points as $audity_p ) {
		$audity_b = AUDITY_Bundle::bucket( $audity_p );
		if ( 'all' !== $audity_status && $audity_b !== $audity_status ) {
			continue;
		}
		if ( '' !== $audity_cat && $audity_p['category'] !== $audity_cat ) {
			continue;
		}
		if ( '' !== $audity_q && false === stripos( $audity_p['title'] . ' ' . $audity_p['description'], $audity_q ) ) {
			continue;
		}
		$audity_shown[ $audity_p['category'] ][] = $audity_p;
	}
	$audity_filter_url = function ( $args ) use ( $audity_base, $audity_status, $audity_cat, $audity_q ) {
		return add_query_arg(
			array_merge(
				array(
					'view'   => 'list',
					'status' => $audity_status,
					'cat'    => $audity_cat,
					'q'      => $audity_q,
				),
				$args
			),
			$audity_base
		);
	};
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="audity-filters" role="search">
		<input type="hidden" name="page" value="audity-points">
		<input type="hidden" name="view" value="list">
		<input type="hidden" name="status" value="<?php echo esc_attr( $audity_status ); ?>">
		<input type="hidden" name="cat" value="<?php echo esc_attr( $audity_cat ); ?>">
		<label for="audity-q" class="screen-reader-text"><?php esc_html_e( 'Search points', 'audityourstore' ); ?></label>
		<input type="search" id="audity-q" name="q" value="<?php echo esc_attr( $audity_q ); ?>" placeholder="<?php esc_attr_e( 'Search points...', 'audityourstore' ); ?>" data-audity-search>
		<button type="submit" class="button"><?php esc_html_e( 'Search', 'audityourstore' ); ?></button>
	</form>
	<nav class="audity-chips" aria-label="<?php esc_attr_e( 'Filter by status', 'audityourstore' ); ?>">
		<?php foreach ( array( 'todo', 'answer', 'done', 'dismissed', 'all' ) as $audity_s ) : ?>
			<?php
			if ( 'answer' === $audity_s && ! $audity_counts['answer'] ) {
				continue;
			}
			$audity_label = 'all' === $audity_s ? __( 'All', 'audityourstore' ) : $audity_status_words[ $audity_s ];
			?>
			<a class="audity-chip-link<?php echo $audity_s === $audity_status ? ' is-current' : ''; ?>" href="<?php echo esc_url( $audity_filter_url( array( 'status' => $audity_s ) ) ); ?>" <?php echo $audity_s === $audity_status ? 'aria-current="true"' : ''; ?>><?php echo esc_html( $audity_label ); ?> <span data-audity-count="<?php echo esc_attr( $audity_s ); ?>">(<?php echo esc_html( (string) $audity_counts[ $audity_s ] ); ?>)</span></a>
		<?php endforeach; ?>
		<?php if ( '' !== $audity_cat || '' !== $audity_q ) : ?>
			<a class="audity-chip-link" href="<?php echo esc_url( $audity_filter_url( array( 'cat' => '', 'q' => '' ) ) ); ?>"><?php esc_html_e( 'Clear filters', 'audityourstore' ); ?></a>
		<?php endif; ?>
	</nav>
	<?php if ( empty( $audity_shown ) ) : ?>
		<div class="audity-card audity-empty"><p><?php esc_html_e( 'No point matches. Try another word, or clear the filters.', 'audityourstore' ); ?></p></div>
	<?php else : ?>
		<div class="audity-list" data-audity-list>
			<?php foreach ( $audity_shown as $audity_c => $audity_rows ) : ?>
				<?php $audity_gid = 'audity-g-' . md5( $audity_c ); ?>
				<section class="audity-group">
					<div class="audity-group-head">
						<button type="button" class="button-link audity-group-toggle" aria-expanded="true" aria-controls="<?php echo esc_attr( $audity_gid ); ?>"><?php echo esc_html( AUDITY_Bundle::category_words( $audity_c ) ); ?></button>
						<span class="audity-chip"><?php echo esc_html( (string) count( $audity_rows ) ); ?></span>
					</div>
					<ul id="<?php echo esc_attr( $audity_gid ); ?>" class="audity-rows">
						<?php foreach ( $audity_rows as $audity_p ) : ?>
							<?php $audity_b = AUDITY_Bundle::bucket( $audity_p ); ?>
							<li class="audity-prow" data-audity-row="<?php echo esc_attr( $audity_p['id'] ); ?>" data-bucket="<?php echo esc_attr( $audity_b ); ?>">
								<?php $audity_pick_box( $audity_p ); ?>
								<a class="audity-prow-title" href="<?php echo esc_url( add_query_arg( 'point', $audity_p['id'], $audity_base ) ); ?>"><?php echo 'dismissed' === $audity_b ? '<s>' . esc_html( $audity_p['title'] ) . '</s>' : esc_html( $audity_p['title'] ); ?></a>
								<?php if ( in_array( $audity_p['id'], $audity_first, true ) ) : ?>
									<span class="audity-chip is-first"><?php esc_html_e( 'Fix first', 'audityourstore' ); ?></span>
								<?php endif; ?>
								<?php if ( ! empty( $audity_prefs['advanced'] ) ) : ?>
									<span class="audity-chip"><?php echo esc_html( AUDITY_Core_Copy::severity( $audity_p['severity'] ) ); ?></span>
								<?php endif; ?>
								<span class="audity-pill is-<?php echo esc_attr( $audity_b ); ?>" data-audity-pill><?php echo esc_html( $audity_status_words[ $audity_b ] ); ?></span>
								<?php $audity_dots( $audity_p, $audity_key ); ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
<?php endif; ?>
<?php if ( $audity_ai['ok'] ) : ?>
	<?php
	// The live price bar (PLUGINS-UX-PLAN 3.4): every price comes from the service (data-tiers), never from this plugin.
	$audity_bar_words = array(
		'one'       => __( '1 point selected', 'audityourstore' ),
		/* translators: %d: number of points. */
		'many'      => __( '%d points selected', 'audityourstore' ),
		/* translators: %s: a price. */
		'price'     => __( 'Done for you: %s', 'audityourstore' ),
		'live'      => __( 'Nothing goes live until you approve.', 'audityourstore' ),
		'none'      => __( 'Tick the points you want the AI to do.', 'audityourstore' ),
		/* translators: %d: the most points one setup holds. */
		'over'      => __( 'One setup holds up to %d points.', 'audityourstore' ),
		'doIt'      => __( 'Let the AI do it', 'audityourstore' ),
		'doThese'   => __( 'Let the AI do these', 'audityourstore' ),
	);
	?>
	<div class="audity-card audity-aibar" data-audity-aibar data-tiers="<?php echo esc_attr( wp_json_encode( $audity_ai['tiers'] ) ); ?>" data-max="<?php echo esc_attr( (string) $audity_ai['maxPoints'] ); ?>" data-pick="<?php echo esc_url( $audity_ai['pickUrl'] ); ?>" data-words="<?php echo esc_attr( wp_json_encode( $audity_bar_words ) ); ?>">
		<p class="audity-aibar-line" aria-live="polite" data-audity-aibar-line><?php echo esc_html( $audity_bar_words['none'] ); ?></p>
		<p class="audity-aibar-includes" data-audity-aibar-includes hidden></p>
		<p class="description audity-aibar-next" data-audity-aibar-next hidden></p>
		<?php if ( '' !== $audity_ai['tiersLine'] ) : ?>
			<p class="description" data-audity-aibar-tiers><?php echo esc_html( $audity_ai['tiersLine'] ); ?></p>
		<?php endif; ?>
		<p><a class="button button-primary audity-aibar-go" href="<?php echo esc_url( $audity_ai['pickUrl'] ); ?>" target="_blank" rel="noopener" aria-disabled="true" data-audity-aibar-go><span data-audity-aibar-label><?php echo esc_html( $audity_bar_words['doThese'] ); ?></span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'audityourstore' ); ?></span></a>
			<?php esc_html_e( 'You see a preview and approve every change on AuditYourStore before anyone sees it.', 'audityourstore' ); ?></p>
	</div>
<?php endif; ?>
<div class="audity-snack" role="status" aria-live="polite" data-audity-snack hidden></div>
</div>
