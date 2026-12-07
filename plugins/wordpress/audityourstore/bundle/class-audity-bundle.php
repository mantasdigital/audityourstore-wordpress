<?php
/**
 * The all-in-one plugin's own parts: the free audit of this site (after the site check), Points (summary, list,
 * three dots, dismiss and undo, "Needs your answer", point detail) and Designs (only this site's designs).
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bundle features.
 */
class AUDITY_Bundle {

	const SEVERITY_ORDER = array(
		'critical' => 0,
		'high'     => 1,
		'medium'   => 2,
		'low'      => 3,
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'audity_core_screens', array( __CLASS__, 'screens' ) );
		add_filter( 'audity_core_state', array( __CLASS__, 'state' ) );
		add_filter( 'audity_core_next_step', array( __CLASS__, 'next_step' ), 10, 3 );
		add_action( 'audity_core_home_middle', array( __CLASS__, 'home_middle' ) );
		add_action( 'audity_core_hourly_more', array( __CLASS__, 'hourly' ) );
		add_action( 'admin_post_audity_run_audit', array( __CLASS__, 'handle_run_audit' ) );
		add_action( 'admin_post_audity_point_set', array( __CLASS__, 'handle_point_set' ) );
		add_action( 'admin_post_audity_points_view', array( __CLASS__, 'handle_view' ) );
		add_action( 'wp_ajax_audity_point', array( __CLASS__, 'ajax_point' ) );
		add_action( 'wp_ajax_audity_audit_status', array( __CLASS__, 'ajax_audit_status' ) );
		add_action( 'wp_ajax_audity_point_shot', array( __CLASS__, 'ajax_shot' ) );
	}

	/**
	 * Points and Designs join the menu.
	 *
	 * @param array $screens Screens.
	 * @return array
	 */
	public static function screens( $screens ) {
		$screens['audity-points']  = array( __( 'Points', 'audityourstore' ), array( __CLASS__, 'render_points' ), 20 );
		$screens['audity-designs'] = array( __( 'Designs', 'audityourstore' ), array( __CLASS__, 'render_designs' ), 50 );
		return $screens;
	}

	/**
	 * The points of this site (cached 5 minutes): the latest paid report of this site when there is one, else the
	 * free audit made from this plugin.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array
	 */
	public static function points( $fresh = false ) {
		$empty = array(
			'ok'        => false,
			'error'     => '',
			'source'    => null,
			'reportKey' => '',
			'points'    => array(),
			'stats'     => array(),
		);
		if ( ! AUDITY_Core_Settings::connected() ) {
			return $empty;
		}
		$res = AUDITY_Core_Api::cached( 'audity_cache_points', '/points', 5 * MINUTE_IN_SECONDS, $fresh );
		if ( ! $res['ok'] && empty( $res['stale'] ) ) {
			$empty['error'] = $res['error'];
			return $empty;
		}
		$d      = $res['data'];
		$points = array();
		foreach ( isset( $d['points'] ) && is_array( $d['points'] ) ? $d['points'] : array() as $p ) {
			$c = self::clean_point( $p );
			if ( $c ) {
				$points[] = $c;
			}
		}
		usort(
			$points,
			function ( $a, $b ) {
				return self::rank( $a ) - self::rank( $b );
			}
		);
		return array(
			'ok'         => true,
			'stale'      => ! empty( $res['stale'] ),
			'error'      => isset( $res['error'] ) ? $res['error'] : '',
			'source'     => isset( $d['source'] ) && in_array( $d['source'], array( 'paid', 'free' ), true ) ? $d['source'] : null,
			'reportKey'  => isset( $d['reportKey'] ) ? sanitize_text_field( (string) $d['reportKey'] ) : '',
			'reportUrl'  => isset( $d['reportUrl'] ) && 0 === strpos( (string) $d['reportUrl'], AUDITY_API_BASE . '/' ) ? esc_url_raw( (string) $d['reportUrl'] ) : '',
			'measuredAt' => isset( $d['measuredAt'] ) ? (string) $d['measuredAt'] : '',
			'score'      => isset( $d['score'] ) && is_numeric( $d['score'] ) ? (int) $d['score'] : null,
			'grade'      => isset( $d['grade'] ) ? sanitize_text_field( (string) $d['grade'] ) : '',
			'passed'     => isset( $d['passed'] ) ? (int) $d['passed'] : 0,
			'total'      => isset( $d['total'] ) ? (int) $d['total'] : 0,
			'hasShot'    => ! empty( $d['hasScreenshot'] ),
			'points'     => $points,
			'stats'      => self::stats( $points ),
		);
	}

	/**
	 * Done for you (cached 5 minutes): what the AI can do for each point, the prices of the setup (from the service:
	 * this plugin never carries a price), the address of the pick page and the setups already bought. Paying and
	 * approving happen on AuditYourStore, signed in, never here.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array { ok, tiers, tiersLine, maxPoints, pickUrl, can: id => 'ai'|'steps'|'answer', words: id => string, why: id => string, orders }
	 */
	public static function ai_setup( $fresh = false ) {
		$out = array(
			'ok'        => false,
			'tiers'     => array(),
			'tiersLine' => '',
			'maxPoints' => 0,
			'pickUrl'   => '',
			'can'       => array(),
			'words'     => array(),
			'why'       => array(),
			'orders'    => array(),
		);
		if ( ! AUDITY_Core_Settings::connected() ) {
			return $out;
		}
		$res = AUDITY_Core_Api::cached( 'audity_cache_ai_setup', '/ai-setup', 5 * MINUTE_IN_SECONDS, $fresh );
		if ( empty( $res['data'] ) || ! is_array( $res['data'] ) ) {
			return $out;
		}
		$d      = $res['data'];
		$prices = isset( $d['prices'] ) && is_array( $d['prices'] ) ? $d['prices'] : array();
		foreach ( isset( $prices['tiers'] ) && is_array( $prices['tiers'] ) ? $prices['tiers'] : array() as $t ) {
			if ( ! is_array( $t ) || ! isset( $t['maxPoints'], $t['price'] ) || ! preg_match( '/^\$\d{1,5}(\.\d\d)?$/', (string) $t['price'] ) ) {
				continue;
			}
			// What the tier includes and the next tier's line are the service's words (plain text, shown as text).
			$out['tiers'][] = array(
				'maxPoints' => max( 1, (int) $t['maxPoints'] ),
				'price'     => (string) $t['price'],
				'includes'  => isset( $t['includes'] ) ? sanitize_text_field( (string) $t['includes'] ) : '',
				'next'      => isset( $t['next'] ) ? sanitize_text_field( (string) $t['next'] ) : '',
			);
		}
		usort(
			$out['tiers'],
			function ( $a, $b ) {
				return $a['maxPoints'] - $b['maxPoints'];
			}
		);
		$out['tiersLine'] = isset( $prices['tiersLine'] ) ? sanitize_text_field( (string) $prices['tiersLine'] ) : '';
		$out['maxPoints'] = isset( $prices['maxPoints'] ) ? max( 0, (int) $prices['maxPoints'] ) : 0;
		$pick             = isset( $d['pickUrl'] ) ? (string) $d['pickUrl'] : '';
		$out['pickUrl']   = 0 === strpos( $pick, AUDITY_API_BASE . '/ai-setup/' ) ? esc_url_raw( $pick ) : '';
		foreach ( isset( $d['points'] ) && is_array( $d['points'] ) ? $d['points'] : array() as $p ) {
			if ( ! is_array( $p ) || empty( $p['id'] ) ) {
				continue;
			}
			$id                  = substr( sanitize_text_field( (string) $p['id'] ), 0, 200 );
			$out['can'][ $id ]   = isset( $p['capability'] ) && in_array( $p['capability'], array( 'ai', 'steps', 'answer' ), true ) ? $p['capability'] : 'steps';
			$out['words'][ $id ] = isset( $p['words'] ) ? sanitize_text_field( (string) $p['words'] ) : '';
			$out['why'][ $id ]   = isset( $p['stepsWhy'] ) ? sanitize_text_field( (string) $p['stepsWhy'] ) : '';
		}
		foreach ( isset( $d['orders'] ) && is_array( $d['orders'] ) ? $d['orders'] : array() as $o ) {
			$url = is_array( $o ) && isset( $o['url'] ) ? (string) $o['url'] : '';
			if ( 0 !== strpos( $url, AUDITY_API_BASE . '/ai-setup/order/' ) ) {
				continue;
			}
			$out['orders'][] = array(
				'url'    => esc_url_raw( $url ),
				'status' => isset( $o['status'] ) ? sanitize_key( (string) $o['status'] ) : '',
				'ready'  => isset( $o['ready'] ) ? max( 0, (int) $o['ready'] ) : 0,
			);
		}
		$out['ok'] = ! empty( $out['tiers'] ) && '' !== $out['pickUrl'];
		return $out;
	}

	/**
	 * The pick page on AuditYourStore with these points ticked.
	 *
	 * @param string $pick_url The pick page.
	 * @param array  $ids      Point ids.
	 * @return string
	 */
	public static function pick_url( $pick_url, array $ids ) {
		return $pick_url . '?points=' . rawurlencode( implode( ',', $ids ) );
	}

	/**
	 * One point made safe to show.
	 *
	 * @param mixed $p Raw point.
	 * @return array|null
	 */
	public static function clean_point( $p ) {
		if ( ! is_array( $p ) || empty( $p['id'] ) ) {
			return null;
		}
		$kind  = isset( $p['kind'] ) && in_array( $p['kind'], array( 'rule', 'finding', 'check' ), true ) ? $p['kind'] : 'rule';
		$state = isset( $p['state'] ) && in_array( $p['state'], array( 'active', 'done', 'dismissed' ), true ) ? $p['state'] : 'active';
		$sev   = isset( $p['severity'] ) ? strtolower( (string) $p['severity'] ) : 'medium';
		return array(
			'id'             => substr( sanitize_text_field( (string) $p['id'] ), 0, 200 ),
			'kind'           => $kind,
			'title'          => isset( $p['title'] ) ? sanitize_text_field( (string) $p['title'] ) : '',
			'category'       => isset( $p['category'] ) ? sanitize_text_field( (string) $p['category'] ) : '',
			'severity'       => isset( self::SEVERITY_ORDER[ $sev ] ) ? $sev : 'medium',
			'description'    => isset( $p['description'] ) ? sanitize_textarea_field( (string) $p['description'] ) : '',
			'recommendation' => isset( $p['recommendation'] ) ? sanitize_textarea_field( (string) $p['recommendation'] ) : '',
			'state'          => $state,
			'reason'         => isset( $p['reason'] ) ? sanitize_key( (string) $p['reason'] ) : '',
			'answer'         => isset( $p['answer'] ) ? sanitize_key( (string) $p['answer'] ) : '',
		);
	}

	/**
	 * Sort order: issues before checks, then by severity.
	 *
	 * @param array $p Point.
	 * @return int
	 */
	private static function rank( $p ) {
		return ( 'check' === $p['kind'] ? 10 : 0 ) + self::SEVERITY_ORDER[ $p['severity'] ];
	}

	/**
	 * The counts, from the same list the rows come from. A "Needs your answer" point is never an issue
	 * (it never counts in open / done / handled), the same rule as the web report.
	 *
	 * @param array $points Points.
	 * @return array
	 */
	public static function stats( array $points ) {
		$s = array(
			'total'      => 0,
			'open'       => 0,
			'done'       => 0,
			'dismissed'  => 0,
			'handled'    => 0,
			'checksOpen' => 0,
			'checks'     => 0,
		);
		foreach ( $points as $p ) {
			if ( 'check' === $p['kind'] ) {
				++$s['checks'];
				if ( 'active' === $p['state'] && '' === $p['answer'] ) {
					++$s['checksOpen'];
				}
				continue;
			}
			++$s['total'];
			if ( 'done' === $p['state'] ) {
				++$s['done'];
			} elseif ( 'dismissed' === $p['state'] ) {
				++$s['dismissed'];
			} else {
				++$s['open'];
			}
		}
		$s['handled'] = $s['done'] + $s['dismissed'];
		return $s;
	}

	/**
	 * Which list a point is in (the 4 plain statuses of the list, plus "Needs your answer").
	 *
	 * @param array $p Point.
	 * @return string todo | done | dismissed | answer
	 */
	public static function bucket( $p ) {
		if ( 'dismissed' === $p['state'] ) {
			return 'dismissed';
		}
		if ( 'check' === $p['kind'] && 'active' === $p['state'] && '' === $p['answer'] ) {
			return 'answer';
		}
		return 'done' === $p['state'] ? 'done' : 'todo';
	}

	/**
	 * A category name in words.
	 *
	 * @param string $cat Category.
	 * @return string
	 */
	public static function category_words( $cat ) {
		$cat = trim( str_replace( array( '_', '-' ), ' ', (string) $cat ) );
		return '' === $cat ? __( 'Other', 'audityourstore' ) : ucfirst( $cat );
	}

	/**
	 * The audit's state for Home: running | queued | failed | used | available | busy | none.
	 *
	 * @return array
	 */
	public static function audit_state() {
		$a = (array) AUDITY_Core_Settings::get( 'audit' );
		if ( ! empty( $a['status'] ) && in_array( $a['status'], array( 'running', 'queued', 'failed' ), true ) ) {
			return $a;
		}
		if ( ! AUDITY_Core_Settings::connected() ) {
			return array( 'status' => 'none' );
		}
		$hit = get_transient( 'audity_cache_allowance' );
		if ( ! is_array( $hit ) ) {
			$res = AUDITY_Core_Api::request( 'GET', '/audit' );
			$hit = array( 'status' => 'none' );
			if ( $res['ok'] && isset( $res['data']['freeAudit']['status'] ) ) {
				$f   = $res['data']['freeAudit'];
				$map = array(
					'available'  => 'available',
					'used'       => 'used',
					'busy_today' => 'busy',
				);
				$hit = array(
					'status' => isset( $map[ $f['status'] ] ) ? $map[ $f['status'] ] : 'none',
					'nextAt' => isset( $f['nextAt'] ) ? (string) $f['nextAt'] : ( isset( $f['readyAt'] ) ? (string) $f['readyAt'] : '' ),
				);
			}
			set_transient( 'audity_cache_allowance', $hit, 10 * MINUTE_IN_SECONDS );
		}
		return $hit;
	}

	/**
	 * Adds the audit and the points to Home's state.
	 *
	 * @param array $st State.
	 * @return array
	 */
	public static function state( $st ) {
		if ( 'connected' !== $st['status'] ) {
			return $st;
		}
		$pts          = self::points();
		$st['audit']  = self::audit_state();
		$st['points'] = array_merge(
			$pts['stats'],
			array(
				'measuredAt' => isset( $pts['measuredAt'] ) ? $pts['measuredAt'] : '',
				'score'      => isset( $pts['score'] ) ? $pts['score'] : null,
				'source'     => $pts['source'],
			)
		);
		if ( ! $pts['ok'] && '' !== $pts['error'] && '' === $st['error'] ) {
			$st['error'] = $pts['error'];
		}
		return $st;
	}

	/**
	 * The words of the bundle's next-step kinds.
	 *
	 * @param array  $next Already set.
	 * @param string $kind Kind.
	 * @param array  $st   State.
	 * @return array
	 */
	public static function next_step( $next, $kind, $st ) {
		$audit = isset( $st['audit'] ) ? (array) $st['audit'] : array();
		switch ( $kind ) {
			case 'run_audit':
				if ( isset( $audit['status'] ) && 'busy' === $audit['status'] ) {
					return array(
						'title' => __( 'Your free audit can start tomorrow.', 'audityourstore' ),
						'why'   => __( 'Many sites asked for an audit today. Press the button tomorrow morning; nothing is used up.', 'audityourstore' ),
					);
				}
				return array(
					'title'  => __( 'Get your free audit.', 'audityourstore' ),
					'why'    => __( 'First we check that this plugin runs on your site (a few seconds). Then our AI opens your site like a visitor, takes pictures and checks the points that cost sales.', 'audityourstore' ),
					'label'  => __( 'Check my site and start the audit', 'audityourstore' ),
					'action' => 'audity_run_audit',
					'note'   => __( 'One free audit per site every 30 days.', 'audityourstore' ),
				);
			case 'site_check_failed':
				$proof = (array) $st['proof'];
				return array(
					'title'  => __( 'We could not check your site yet.', 'audityourstore' ),
					'why'    => ! empty( $proof['words'] ) ? (string) $proof['words'] : __( 'Your site did not answer our check. Make sure the plugin is active and your site is public, then try again.', 'audityourstore' ),
					'label'  => __( 'Try again', 'audityourstore' ),
					'action' => 'audity_run_audit',
				);
			case 'audit_running':
				$stage  = isset( $audit['stage'] ) ? $audit['stage'] : 'opening';
				$order  = array( 'opening', 'checking', 'writing' );
				$now    = array_search( $stage, $order, true );
				$now    = false === $now ? 0 : $now;
				$names  = array( __( 'Opening your site', 'audityourstore' ), __( 'Checking the points', 'audityourstore' ), __( 'Writing your findings', 'audityourstore' ) );
				$stages = array();
				foreach ( $names as $i => $n ) {
					$stages[ $n ] = $i < $now ? 'done' : ( $i === $now ? 'now' : 'todo' );
				}
				return array(
					'title'  => __( 'Your audit is running.', 'audityourstore' ),
					'why'    => __( 'It takes about 2 to 4 minutes.', 'audityourstore' ),
					'stages' => $stages,
				);
			case 'audit_queued':
				return array(
					'title' => __( 'Your audit is queued.', 'audityourstore' ),
					'why'   => __( 'Many sites asked for an audit today. Yours starts by itself tomorrow morning. Nothing is used up.', 'audityourstore' ),
				);
			case 'audit_failed':
				return array(
					'title'  => __( 'The audit could not open your site.', 'audityourstore' ),
					'why'    => ! empty( $audit['words'] ) ? (string) $audit['words'] : __( 'A security check or a slow answer stopped our visit. Your free audit is not used up.', 'audityourstore' ),
					'label'  => __( 'Try again', 'audityourstore' ),
					'action' => 'audity_run_audit',
				);
			case 'answer_points':
				return array(
					/* translators: %d: number of questions. */
					'title' => sprintf( _n( '%d point needs your answer.', '%d points need your answer.', (int) $st['points']['checksOpen'], 'audityourstore' ), (int) $st['points']['checksOpen'] ),
					'why'   => __( 'We could not confirm these on your site. Yes, No or Not sure is enough.', 'audityourstore' ),
					'label' => __( 'Answer them', 'audityourstore' ),
					'url'   => admin_url( 'admin.php?page=audity-points&view=list&status=answer' ),
				);
			case 'read_points':
				return array(
					/* translators: %d: number of points. */
					'title' => sprintf( _n( '%d point to fix on your site.', '%d points to fix on your site.', (int) $st['points']['open'], 'audityourstore' ), (int) $st['points']['open'] ),
					'why'   => __( 'Start with the 3 that cost the most. Mark each one done, or dismiss it if it is not true for your site.', 'audityourstore' ),
					'label' => __( 'See your points', 'audityourstore' ),
					'url'   => admin_url( 'admin.php?page=audity-points' ),
				);
		}
		return $next;
	}

	/**
	 * Progress and score on Home.
	 *
	 * @param array $st State.
	 */
	public static function home_middle( $st ) {
		if ( 'connected' !== $st['status'] || empty( $st['points']['total'] ) ) {
			return;
		}
		$p   = $st['points'];
		$pct = $p['total'] > 0 ? (int) round( 100 * $p['handled'] / $p['total'] ) : 0;
		?>
		<section class="audity-card audity-progress" aria-labelledby="audity-progress-title">
			<h2 id="audity-progress-title" class="screen-reader-text"><?php esc_html_e( 'Progress', 'audityourstore' ); ?></h2>
			<p>
				<?php
				/* translators: 1: handled points, 2: all points. */
				echo esc_html( sprintf( __( 'You have handled %1$d of %2$d points.', 'audityourstore' ), (int) $p['handled'], (int) $p['total'] ) );
				?>
			</p>
			<div class="audity-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $pct ); ?>" aria-label="<?php esc_attr_e( 'Points handled', 'audityourstore' ); ?>"><span style="width:<?php echo esc_attr( (string) $pct ); ?>%"></span></div>
			<?php if ( null !== $p['score'] ) : ?>
				<p class="audity-score"><span class="audity-score-num"><?php echo esc_html( (string) $p['score'] ); ?></span>
					<span>
						<?php
						/* translators: %s: a date. */
						echo esc_html( sprintf( __( 'out of 100, measured on %s', 'audityourstore' ), AUDITY_Core_Copy::date( $p['measuredAt'] ) ) );
						?>
					</span>
				</p>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Hourly: a queued audit whose day has come starts by itself (the person asked for it already).
	 */
	public static function hourly() {
		$a = (array) AUDITY_Core_Settings::get( 'audit' );
		if ( isset( $a['status'] ) && 'queued' === $a['status'] && ! empty( $a['readyAt'] ) && strtotime( (string) $a['readyAt'] ) <= time() ) {
			self::run_audit();
		}
	}

	/**
	 * Site check, then the audit. Returns plain words for the person.
	 *
	 * @return array { type, text }
	 */
	public static function run_audit() {
		$proof = AUDITY_Core_Proof::run();
		if ( ! $proof['ok'] ) {
			return array(
				'type' => 'error',
				'text' => $proof['words'],
			);
		}
		$res = AUDITY_Core_Api::request( 'POST', '/audit/run', array() );
		delete_transient( 'audity_cache_allowance' );
		if ( ! $res['ok'] ) {
			return array(
				'type' => 'error',
				'text' => $res['error'],
			);
		}
		$d      = $res['data'];
		$status = isset( $d['status'] ) ? sanitize_key( (string) $d['status'] ) : '';
		if ( 'running' === $status ) {
			AUDITY_Core_Settings::update(
				array(
					'audit' => array(
						'status' => 'running',
						'stage'  => 'opening',
						'id'     => isset( $d['auditId'] ) ? sanitize_text_field( (string) $d['auditId'] ) : '',
						'at'     => time(),
					),
				)
			);
			AUDITY_Core_Settings::activity( __( 'Free audit started', 'audityourstore' ), 'audity-home' );
			return array(
				'type' => 'success',
				'text' => __( 'Your site is checked. The audit is running.', 'audityourstore' ),
			);
		}
		if ( 'queued' === $status ) {
			AUDITY_Core_Settings::update(
				array(
					'audit' => array(
						'status'  => 'queued',
						'readyAt' => isset( $d['readyAt'] ) ? (string) $d['readyAt'] : '',
						'at'      => time(),
					),
				)
			);
			return array(
				'type' => 'info',
				'text' => __( 'Many sites asked for an audit today. Yours starts by itself tomorrow morning.', 'audityourstore' ),
			);
		}
		AUDITY_Core_Settings::update( array( 'audit' => array() ) );
		$next = isset( $d['nextAt'] ) ? AUDITY_Core_Copy::date( (string) $d['nextAt'] ) : '';
		return array(
			'type' => 'info',
			/* translators: %s: a date. */
			'text' => '' !== $next ? sprintf( __( 'This site had its free audit in the last 30 days. The next one can start on %s.', 'audityourstore' ), $next ) : __( 'This site had its free audit in the last 30 days.', 'audityourstore' ),
		);
	}

	/**
	 * "Check my site and start the audit".
	 */
	public static function handle_run_audit() {
		AUDITY_Core_Connect::check_post( 'audity_run_audit' );
		check_admin_referer( 'audity_run_audit' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		AUDITY_Core_Usage::record( 'audit_requested' );
		$r = self::run_audit();
		AUDITY_Core_Connect::flash( $r['type'], $r['text'] );
		AUDITY_Core_Connect::back( 'audity-home' );
	}

	/**
	 * Asks how the audit is doing; keeps the answer.
	 *
	 * @return array { status, stage }
	 */
	public static function poll_audit() {
		$res = AUDITY_Core_Api::request( 'GET', '/audit/status' );
		if ( ! $res['ok'] ) {
			return array(
				'status' => 'running',
				'stage'  => 'opening',
			);
		}
		$a = isset( $res['data']['audit'] ) && is_array( $res['data']['audit'] ) ? $res['data']['audit'] : array();
		$s = isset( $a['status'] ) ? sanitize_key( (string) $a['status'] ) : 'none';
		if ( 'done' === $s ) {
			AUDITY_Core_Settings::update( array( 'audit' => array() ) );
			delete_transient( 'audity_cache_points' );
			delete_transient( 'audity_cache_allowance' );
			AUDITY_Core_Settings::activity( __( 'Your audit is ready', 'audityourstore' ), 'audity-points' );
		} elseif ( 'failed' === $s ) {
			AUDITY_Core_Settings::update(
				array(
					'audit' => array(
						'status' => 'failed',
						'words'  => isset( $a['errorWords'] ) && is_string( $a['errorWords'] ) && strlen( $a['errorWords'] ) < 300 ? sanitize_text_field( $a['errorWords'] ) : '',
						'at'     => time(),
					),
				)
			);
			delete_transient( 'audity_cache_allowance' );
		} elseif ( 'running' === $s ) {
			$cur          = (array) AUDITY_Core_Settings::get( 'audit' );
			$cur['stage'] = isset( $a['stage'] ) ? sanitize_key( (string) $a['stage'] ) : 'opening';
			$cur['status'] = 'running';
			AUDITY_Core_Settings::update( array( 'audit' => $cur ) );
		}
		return array(
			'status' => $s,
			'stage'  => isset( $a['stage'] ) ? sanitize_key( (string) $a['stage'] ) : '',
		);
	}

	/**
	 * AJAX: the audit's stage (Home polls it while it runs).
	 */
	public static function ajax_audit_status() {
		AUDITY_Core_Connect::check_ajax( 'audity_audit_status' );
		check_ajax_referer( 'audity_audit_status', 'nonce' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		wp_send_json_success( self::poll_audit() );
	}

	/**
	 * Saves a point's state, reason or answer at AuditYourStore (the same store as the web report).
	 *
	 * @param array $in Unslashed input.
	 * @return array { ok, error, point }
	 */
	public static function set_point( $in ) {
		$body = array(
			'reportKey' => isset( $in['reportKey'] ) ? sanitize_text_field( (string) $in['reportKey'] ) : '',
			'id'        => isset( $in['id'] ) ? substr( sanitize_text_field( (string) $in['id'] ), 0, 200 ) : '',
		);
		if ( isset( $in['state'] ) && in_array( $in['state'], array( 'active', 'done', 'dismissed' ), true ) ) {
			$body['state'] = $in['state'];
		}
		if ( isset( $in['reason'] ) && in_array( $in['reason'], array( 'not_relevant', 'already_done', 'not_true', 'other' ), true ) ) {
			$body['reason'] = $in['reason'];
		}
		if ( isset( $in['answer'] ) && in_array( $in['answer'], array( 'yes', 'no', 'not_sure' ), true ) ) {
			$body['answer'] = $in['answer'];
		}
		if ( '' === $body['reportKey'] || '' === $body['id'] || count( $body ) < 3 ) {
			return array(
				'ok'    => false,
				'error' => AUDITY_Core_Copy::words( 'try_again' ),
			);
		}
		$res = AUDITY_Core_Api::request( 'POST', '/points', $body );
		delete_transient( 'audity_cache_points' );
		if ( ! $res['ok'] ) {
			return array(
				'ok'    => false,
				'error' => $res['error'],
			);
		}
		$point = isset( $res['data']['point'] ) ? self::clean_point( $res['data']['point'] ) : null;
		$audity_t = isset( $body['answer'] ) ? 'point_answer' : ( isset( $body['state'] ) ? array( 'done' => 'point_done', 'dismissed' => 'point_dismiss', 'active' => 'point_undo' )[ $body['state'] ] : '' );
		if ( '' !== $audity_t ) {
			AUDITY_Core_Usage::record( 'click', array( 'target' => $audity_t ) );
		}
		if ( isset( $body['state'] ) && 'dismissed' === $body['state'] ) {
			AUDITY_Core_Settings::activity( __( 'Point dismissed', 'audityourstore' ) . ( $point ? ': ' . $point['title'] : '' ), 'audity-points&view=list&status=dismissed' );
		}
		return array(
			'ok'    => true,
			'error' => '',
			'point' => $point,
		);
	}

	/**
	 * AJAX: a point changed (three dots, Undo, an answer).
	 */
	public static function ajax_point() {
		AUDITY_Core_Connect::check_ajax( 'audity_point' );
		check_ajax_referer( 'audity_point', 'nonce' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$r = self::set_point( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized and allow-listed in set_point().
		if ( ! $r['ok'] ) {
			wp_send_json_error( array( 'message' => $r['error'] ) );
		}
		wp_send_json_success( array( 'point' => $r['point'] ) );
	}

	/**
	 * The same, without JavaScript (buttons on the point page).
	 */
	public static function handle_point_set() {
		AUDITY_Core_Connect::check_post( 'audity_point_set' );
		check_admin_referer( 'audity_point_set' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in set_point().
		$r  = self::set_point( $in );
		AUDITY_Core_Connect::flash( $r['ok'] ? 'success' : 'error', $r['ok'] ? AUDITY_Core_Copy::words( 'saved' ) : $r['error'] );
		$back = array();
		if ( ! empty( $in['return_point'] ) ) {
			$back['point'] = substr( sanitize_text_field( (string) $in['return_point'] ), 0, 200 );
		}
		AUDITY_Core_Connect::back( 'audity-points', $back );
	}

	/**
	 * Remembers the Points view (Summary or List) for this admin.
	 */
	public static function handle_view() {
		AUDITY_Core_Connect::check_post( 'audity_points_view' );
		check_admin_referer( 'audity_points_view' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$view = isset( $_POST['view'] ) && 'list' === $_POST['view'] ? 'list' : 'summary';
		AUDITY_Core_Admin::save_prefs( array( 'view' => $view ) );
		AUDITY_Core_Connect::back( 'audity-points', array( 'view' => $view ) );
	}

	/**
	 * AJAX (an image request): the picture of the page the free audit took, through this site (the key stays here).
	 */
	public static function ajax_shot() {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), 'audity_point_shot' ) ) {
			status_header( 403 );
			exit;
		}
		$key = isset( $_GET['report'] ) ? sanitize_text_field( wp_unslash( $_GET['report'] ) ) : '';
		if ( ! preg_match( '/^free:[0-9a-f-]{36}$/i', $key ) ) {
			status_header( 404 );
			exit;
		}
		$cache = 'audity_shot_' . md5( $key );
		$img   = get_transient( $cache );
		if ( ! is_string( $img ) ) {
			$res = wp_remote_get(
				esc_url_raw( AUDITY_API_BASE . '/api/v1/plugin/points/screenshot?reportKey=' . rawurlencode( $key ) ),
				array(
					'timeout' => 20,
					'headers' => array( 'Authorization' => 'Bearer ' . AUDITY_Core_Settings::key() ),
				)
			);
			$type = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_header( $res, 'content-type' );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) || 0 !== strpos( $type, 'image/jpeg' ) ) {
				status_header( 404 );
				exit;
			}
			$img = (string) wp_remote_retrieve_body( $res );
			set_transient( $cache, $img, HOUR_IN_SECONDS );
		}
		// A JPEG from our service (checked above), sent as an image with no sniffing: never markup.
		header( 'Content-Type: image/jpeg' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, max-age=3600' );
		echo $img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary image bytes with an image content type.
		exit;
	}

	/**
	 * The picture's address (admin only).
	 *
	 * @param string $report_key Report key.
	 * @return string
	 */
	public static function shot_url( $report_key ) {
		return add_query_arg(
			array(
				'action' => 'audity_point_shot',
				'report' => rawurlencode( $report_key ),
				'nonce'  => wp_create_nonce( 'audity_point_shot' ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Points screen.
	 */
	public static function render_points() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which screen is open, nothing is changed.
		AUDITY_Core_Usage::view( isset( $_GET['point'] ) ? 'point' : 'points' );
		include __DIR__ . '/views/points.php';
	}

	/**
	 * Designs screen.
	 */
	public static function render_designs() {
		AUDITY_Core_Usage::view( 'designs' );
		include __DIR__ . '/views/designs.php';
	}
}
