<?php
/**
 * The admin: one top menu "AuditYourStore" (both plugins share it), its screens, the shared state of Home, notices,
 * Settings and Help. Every action checks the capability (manage_options) and a nonce; every output is escaped.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
class AUDITY_Core_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_audity_settings_save', array( __CLASS__, 'handle_settings' ) );
		add_action( 'admin_post_audity_cache_purge', array( __CLASS__, 'handle_purge' ) );
		add_action( 'wp_ajax_audity_dismiss_notice', array( __CLASS__, 'ajax_dismiss_notice' ) );
		add_filter( 'plugin_action_links_' . AUDITY_Core_Connect::BASENAME_ALL, array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_action_links_' . AUDITY_Core_Connect::BASENAME_AB, array( __CLASS__, 'action_links' ) );
	}

	/**
	 * A link to one of our screens. It carries a nonce, so the screen can trust what the address asks it to show.
	 *
	 * @param string $page Screen slug (audity-…).
	 * @param array  $args What the screen shows (view, status, ticket, …).
	 * @return string
	 */
	public static function screen_url( $page, $args = array() ) {
		return add_query_arg( array_map( 'rawurlencode', array_merge( array( 'page' => $page ), $args, array( '_audity' => wp_create_nonce( 'audity_view' ) ) ) ), admin_url( 'admin.php' ) );
	}

	/**
	 * One value from the screen's address (?status=…), or '' when it is missing, the link did not come from our screens
	 * (no valid nonce) or the user may not manage the plugin. The screen then shows its default.
	 *
	 * @param string $key Query argument.
	 * @return string
	 */
	public static function arg( $key ) {
		if ( ! isset( $_GET[ $key ], $_GET['_audity'] ) || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_audity'] ) ), 'audity_view' ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
	}

	/**
	 * The same for a list (?key[]=a&key[]=b, or one ?key=a), at most 60 values.
	 *
	 * @param string $key Query argument.
	 * @return array
	 */
	public static function arg_list( $key ) {
		if ( ! isset( $_GET[ $key ], $_GET['_audity'] ) || ! current_user_can( 'manage_options' ) ) {
			return array();
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_audity'] ) ), 'audity_view' ) ) {
			return array();
		}
		return array_slice( array_map( 'sanitize_text_field', array_filter( (array) wp_unslash( $_GET[ $key ] ), 'is_string' ) ), 0, 60 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is cleaned here.
	}

	/**
	 * Is the all-in-one plugin running (Points, Designs, the free audit)?
	 *
	 * @return bool
	 */
	public static function bundle() {
		return 'all' === AUDITY_Core_Connect::plugin_kind() && class_exists( 'AUDITY_Bundle' );
	}

	/**
	 * The screens: slug => [ menu title, callback, order ]. The all-in-one plugin adds Points and Designs.
	 *
	 * @return array
	 */
	public static function screens() {
		$ab      = ! self::bundle();
		$screens = array(
			'audity-home'      => array( __( 'Home', 'audityourstore' ), array( __CLASS__, 'render_home' ), 10 ),
			'audity-approvals' => array( __( 'Approvals', 'audityourstore' ), array( __CLASS__, 'render_approvals' ), 30 ),
			'audity-tests'     => array( __( 'Tests', 'audityourstore' ), array( __CLASS__, 'render_tests' ), $ab ? 20 : 40 ),
			'audity-settings'  => array( __( 'Settings', 'audityourstore' ), array( __CLASS__, 'render_settings' ), 60 ),
			'audity-help'      => array( __( 'Help', 'audityourstore' ), array( __CLASS__, 'render_help' ), 70 ),
		);
		$screens = (array) apply_filters( 'audity_core_screens', $screens );
		uasort(
			$screens,
			function ( $a, $b ) {
				return $a[2] - $b[2];
			}
		);
		return $screens;
	}

	/**
	 * The menu.
	 */
	public static function menu() {
		add_menu_page( 'AuditYourStore', 'AuditYourStore', 'manage_options', 'audity-home', array( __CLASS__, 'render_home' ), 'dashicons-chart-line', 58 );
		$ready  = AUDITY_Core_Approvals::ready_count();
		$unread = (int) AUDITY_Core_Settings::get( 'support_unread' ); // Stored (hourly, and when Help opens): no call here.
		foreach ( self::screens() as $slug => $s ) {
			$label = $s[0];
			if ( 'audity-approvals' === $slug && $ready > 0 ) {
				$label .= ' <span class="awaiting-mod">' . esc_html( number_format_i18n( $ready ) ) . '</span>';
			}
			if ( 'audity-help' === $slug && $unread > 0 && AUDITY_Core_Settings::connected() ) {
				/* translators: %s: number of support tickets with a new answer. */
				$label .= ' <span class="awaiting-mod" title="' . esc_attr( sprintf( _n( '%s ticket with a new answer', '%s tickets with a new answer', $unread, 'audityourstore' ), number_format_i18n( $unread ) ) ) . '">' . esc_html( number_format_i18n( $unread ) ) . '</span>';
			}
			$hook = add_submenu_page( 'audity-home', $s[0] . ' - AuditYourStore', $label, 'manage_options', $slug, $s[1] );
			if ( $hook ) {
				add_action( 'load-' . $hook, array( __CLASS__, 'help_tabs' ) );
			}
		}
	}

	/**
	 * Our styles and script, on our screens only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'audity-' ) ) {
			return;
		}
		$prefs = self::prefs();
		wp_enqueue_style( 'audity-admin', AUDITY_CORE_URL . 'assets/admin.css', array(), AUDITY_CORE_VERSION );
		wp_enqueue_script( 'audity-admin', AUDITY_CORE_URL . 'assets/admin.js', array(), AUDITY_CORE_VERSION, true );
		wp_localize_script(
			'audity-admin',
			'audityAdmin',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonces'   => array(
					'poll'   => wp_create_nonce( 'audity_poll_connect' ),
					'point'  => wp_create_nonce( 'audity_point' ),
					'audit'  => wp_create_nonce( 'audity_audit_status' ),
					'notice' => wp_create_nonce( 'audity_dismiss_notice' ),
					'usage'  => wp_create_nonce( 'audity_usage' ),
				),
				'status'   => (string) AUDITY_Core_Settings::get( 'status' ),
				'siteHost' => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				'advanced' => ! empty( $prefs['advanced'] ),
				'usage'    => AUDITY_Core_Usage::enabled(),
				'reasons'  => array(
					'not_relevant' => __( 'Not relevant', 'audityourstore' ),
					'already_done' => __( 'Already done', 'audityourstore' ),
					'not_true'     => __( 'Not true for my store', 'audityourstore' ),
					'other'        => __( 'Other', 'audityourstore' ),
				),
				'words'    => array(
					'cancel'    => __( 'Cancel', 'audityourstore' ),
					'close'     => __( 'Close', 'audityourstore' ),
					'dismissed' => __( 'Dismissed. It is in Dismissed.', 'audityourstore' ),
					'restored'  => __( 'Back in your list.', 'audityourstore' ),
					'done'      => __( 'Marked as done.', 'audityourstore' ),
					'todo'      => __( 'Marked as to do.', 'audityourstore' ),
					'undo'      => __( 'Undo', 'audityourstore' ),
					'failed'    => __( 'That did not save. Your list is as it was. Try again.', 'audityourstore' ),
					'justDis'   => __( 'Just dismissed:', 'audityourstore' ),
					'picked'    => __( 'Picked from your page', 'audityourstore' ),
					'noMatch'   => __( 'No point matches. Try another word or clear the filters.', 'audityourstore' ),
					'keysHint'  => __( 'Press Ctrl+Z to undo.', 'audityourstore' ),
					'answered'  => __( 'Thank you. Saved.', 'audityourstore' ),
				),
			)
		);
	}

	/**
	 * The help tab on each of our screens (the same Getting started links as the Help screen).
	 */
	public static function help_tabs() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		ob_start();
		self::help_links();
		$screen->add_help_tab(
			array(
				'id'      => 'audity-help',
				'title'   => __( 'Getting started', 'audityourstore' ),
				'content' => (string) ob_get_clean(),
			)
		);
	}

	/**
	 * Our documentation pages (opened on our site in a new tab).
	 *
	 * @return array title => url
	 */
	public static function docs() {
		$base = AUDITY_API_BASE . '/docs/';
		return array(
			__( 'Install the plugin', 'audityourstore' )         => $base . 'wordpress-plugin-install',
			__( 'Connect your site', 'audityourstore' )          => $base . 'wordpress-plugin-connect',
			__( 'Your first test', 'audityourstore' )            => $base . 'wordpress-plugin-first-test',
			__( 'Undo, pause and uninstall', 'audityourstore' )  => $base . 'wordpress-plugin-undo',
		);
	}

	/**
	 * Prints the documentation links.
	 */
	public static function help_links() {
		echo '<ul class="audity-links">';
		foreach ( self::docs() as $title => $url ) {
			printf( '<li><a href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a></li>', esc_url( $url ), esc_html( $title ), esc_html__( '(opens in a new tab)', 'audityourstore' ) );
		}
		echo '</ul>';
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=audity-home' ) ) . '">' . esc_html__( 'Open', 'audityourstore' ) . '</a>' );
		return $links;
	}

	/**
	 * Notices: one on the Plugins screen until connected; one on our screens when both plugins are active.
	 * Both standard, both dismissible, never anywhere else.
	 */
	public static function notices() {
		$screen = get_current_screen();
		if ( ! $screen || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$gone = (array) get_user_meta( get_current_user_id(), 'audity_core_notices', true );
		if ( 'plugins' === $screen->id && 'none' === AUDITY_Core_Settings::get( 'status' ) && ! in_array( 'connect', $gone, true ) ) {
			printf(
				'<div class="notice notice-info is-dismissible" data-audity-notice="connect"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html( self::bundle() ? __( 'AuditYourStore is installed. Connect it to get your free site audit.', 'audityourstore' ) : __( 'AuditYourStore A/B Testing is installed. Connect it to start your free test.', 'audityourstore' ) ),
				esc_url( admin_url( 'admin.php?page=audity-home' ) ),
				esc_html__( 'Connect', 'audityourstore' )
			);
			self::inline_dismiss();
		}
		if ( false !== strpos( (string) $screen->id, 'audity-' ) && self::bundle() && AUDITY_Core_Connect::other_active( 'all' ) && ! in_array( 'both', $gone, true ) ) {
			printf(
				'<div class="notice notice-info is-dismissible" data-audity-notice="both"><p>%s</p></div>',
				esc_html__( 'A/B testing now runs inside AuditYourStore. Your tests keep running. You can deactivate the A/B Testing plugin, or keep it.', 'audityourstore' )
			);
		}
	}

	/**
	 * On the Plugins screen our admin script is not loaded: a tiny inline handler remembers the dismiss.
	 */
	private static function inline_dismiss() {
		$js = '(function(){document.addEventListener("click",function(e){var b=e.target.closest(".notice[data-audity-notice] .notice-dismiss");if(!b)return;var n=b.closest(".notice").getAttribute("data-audity-notice");var f=new FormData();f.append("action","audity_dismiss_notice");f.append("notice",n);f.append("nonce",' . wp_json_encode( wp_create_nonce( 'audity_dismiss_notice' ) ) . ');fetch(' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',{method:"POST",credentials:"same-origin",body:f})})})();';
		wp_print_inline_script_tag( $js );
	}

	/**
	 * AJAX: a notice was dismissed (kept per user, for good).
	 */
	public static function ajax_dismiss_notice() {
		AUDITY_Core_Connect::check_ajax( 'audity_dismiss_notice' );
		check_ajax_referer( 'audity_dismiss_notice', 'nonce' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$n = isset( $_POST['notice'] ) ? sanitize_key( wp_unslash( $_POST['notice'] ) ) : '';
		if ( in_array( $n, array( 'connect', 'both', 'promo' ), true ) ) {
			$gone   = (array) get_user_meta( get_current_user_id(), 'audity_core_notices', true );
			$gone[] = $n;
			update_user_meta( get_current_user_id(), 'audity_core_notices', array_values( array_unique( array_filter( $gone ) ) ) );
		}
		wp_send_json_success();
	}

	/**
	 * Per-user preferences (Advanced mode, last Points view).
	 *
	 * @return array
	 */
	public static function prefs() {
		$p = get_user_meta( get_current_user_id(), 'audity_core_prefs', true );
		return array_merge(
			array(
				'advanced' => false,
				'view'     => 'summary',
			),
			is_array( $p ) ? $p : array()
		);
	}

	/**
	 * Saves per-user preferences.
	 *
	 * @param array $values Values.
	 */
	public static function save_prefs( array $values ) {
		update_user_meta( get_current_user_id(), 'audity_core_prefs', array_merge( self::prefs(), $values ) );
	}

	/**
	 * Settings form: cache plugin ticks (each one its own undo) and Advanced mode.
	 */
	public static function handle_settings() {
		AUDITY_Core_Connect::check_post( 'audity_settings_save' );
		check_admin_referer( 'audity_settings_save' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$found = array_keys( AUDITY_Core_Cache::detected() );
		$ok    = array();
		if ( isset( $_POST['audity_cache'] ) && is_array( $_POST['audity_cache'] ) ) {
			foreach ( array_map( 'sanitize_key', wp_unslash( $_POST['audity_cache'] ) ) as $id ) {
				if ( in_array( $id, $found, true ) ) {
					$ok[] = $id;
				}
			}
		}
		// Ticks of cache plugins that are no longer installed are kept as they were (nothing to undo there).
		$keep = array_diff( (array) AUDITY_Core_Settings::get( 'cache_ok' ), $found );
		AUDITY_Core_Settings::update( array( 'cache_ok' => array_values( array_unique( array_merge( $keep, $ok ) ) ) ) );
		self::save_prefs( array( 'advanced' => ! empty( $_POST['audity_advanced'] ) ) );
		if ( isset( $_POST['audity_usage_shown'] ) && AUDITY_Core_Settings::connected() ) {
			// Send usage data: off by default, on only by this tick. Off = nothing more is kept or sent, and the waiting list goes.
			$audity_on = ! empty( $_POST['audity_usage'] );
			AUDITY_Core_Settings::update( array( 'usage' => $audity_on ? 'on' : 'off' ) );
			if ( ! $audity_on ) {
				AUDITY_Core_Usage::forget();
			}
		}
		$audity_error = '';
		if ( isset( $_POST['audity_win_rule'] ) && AUDITY_Core_Settings::connected() ) {
			$audity_error = AUDITY_Core_Tests::save_rule( AUDITY_Core_Tests::clean_rule( sanitize_text_field( wp_unslash( $_POST['audity_win_rule'] ) ) ) );
		}
		AUDITY_Core_Connect::flash( '' === $audity_error ? 'success' : 'error', '' === $audity_error ? AUDITY_Core_Copy::words( 'saved' ) : $audity_error );
		AUDITY_Core_Connect::back( 'audity-settings' );
	}

	/**
	 * "Clear it for me": the cache plugins' own purge functions, on this click only.
	 */
	public static function handle_purge() {
		AUDITY_Core_Connect::check_post( 'audity_cache_purge' );
		check_admin_referer( 'audity_cache_purge' ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		$done = AUDITY_Core_Cache::purge();
		AUDITY_Core_Connect::flash(
			$done ? 'success' : 'info',
			$done
				/* translators: %s: names of cache plugins. */
				? sprintf( __( 'Cleared the page cache of: %s.', 'audityourstore' ), implode( ', ', $done ) )
				: __( 'We found no cache plugin we know how to clear. Clear it in your cache plugin or host panel.', 'audityourstore' )
		);
		AUDITY_Core_Connect::back( 'audity-settings' );
	}

	/**
	 * Everything Home shows, gathered once. The all-in-one plugin adds its parts (audit, points) by the filter.
	 *
	 * @return array
	 */
	public static function state() {
		$s     = AUDITY_Core_Settings::all();
		$state = array(
			'status'     => $s['status'],
			'email'      => $s['email'],
			'signup_at'  => (int) $s['signup_at'],
			'bundle'     => self::bundle(),
			'live'       => (bool) $s['live'],
			'me'         => array(),
			'tests'      => array(),
			'tests_ok'   => true,
			'ready'      => 0,
			'approved'   => 0,
			'proof'      => (array) $s['proof'],
			'audit'      => array(),
			'points'     => array(),
			'error'      => '',
		);
		if ( AUDITY_Core_Settings::connected() ) {
			$state['me']       = AUDITY_Core_Api::me();
			$t                 = AUDITY_Core_Tests::summary();
			$state['tests']    = $t['tests'];
			$state['tests_ok'] = $t['ok'];
			$state['error']    = $t['ok'] ? '' : $t['error'];
			$ch                = AUDITY_Core_Approvals::all();
			foreach ( $ch['changes'] as $c ) {
				if ( 'ready' === $c['group'] ) {
					++$state['ready'];
				}
				if ( in_array( $c['status'], array( 'approved', 'published', 'kept', 'reverted', 'rolled_back' ), true ) ) {
					++$state['approved'];
				}
			}
			$state['live'] = (bool) AUDITY_Core_Settings::get( 'live' );
		}
		return (array) apply_filters( 'audity_core_state', $state );
	}

	/**
	 * The ONE next step on Home: a kind, by priority. Pure (no I/O), so it is tested on fixtures.
	 *
	 * @param array $st State (see state()).
	 * @return string
	 */
	public static function next_kind( array $st ) {
		$status = isset( $st['status'] ) ? $st['status'] : 'none';
		if ( 'waiting' === $status ) {
			return 'confirm_email';
		}
		if ( 'reconnect' === $status ) {
			return 'reconnect';
		}
		if ( 'connected' !== $status ) {
			return 'connect';
		}
		$bundle = ! empty( $st['bundle'] );
		$audit  = isset( $st['audit']['status'] ) ? $st['audit']['status'] : 'none';
		if ( $bundle && isset( $st['proof']['ok'] ) && false === $st['proof']['ok'] && in_array( $audit, array( 'none', 'available' ), true ) ) {
			return 'site_check_failed';
		}
		if ( ! empty( $st['ready'] ) ) {
			return 'review_changes';
		}
		if ( $bundle ) {
			if ( 'running' === $audit ) {
				return 'audit_running';
			}
			if ( 'queued' === $audit ) {
				return 'audit_queued';
			}
			if ( 'failed' === $audit ) {
				return 'audit_failed';
			}
			if ( in_array( $audit, array( 'none', 'available' ), true ) && empty( $st['points']['total'] ) ) {
				return 'run_audit';
			}
			if ( ! empty( $st['points']['checksOpen'] ) ) {
				return 'answer_points';
			}
		}
		$running = 0;
		$drafts  = 0;
		foreach ( (array) $st['tests'] as $t ) {
			$tstatus = isset( $t['status'] ) ? $t['status'] : '';
			if ( 'running' === $tstatus ) {
				++$running;
			} elseif ( 'draft' === $tstatus || 'paused' === $tstatus ) {
				++$drafts;
			}
		}
		if ( $bundle && ! empty( $st['points']['open'] ) && 0 === $running ) {
			return 'read_points';
		}
		if ( 0 === $running ) {
			return $drafts > 0 ? 'start_test' : 'first_test';
		}
		return 'all_good';
	}

	/**
	 * The setup steps (done or not), in order.
	 *
	 * @param array $st State.
	 * @return array label => done
	 */
	public static function setup_steps( array $st ) {
		$connected = 'connected' === ( isset( $st['status'] ) ? $st['status'] : '' );
		$tested    = false;
		$made      = false;
		foreach ( (array) $st['tests'] as $t ) {
			$made = true;
			if ( isset( $t['status'] ) && in_array( $t['status'], array( 'running', 'paused', 'done', 'kept' ), true ) ) {
				$tested = true;
			}
		}
		if ( empty( $st['bundle'] ) ) {
			return array(
				__( 'Connect your site', 'audityourstore' )      => $connected,
				__( 'Make your first test', 'audityourstore' )   => $made,
				__( 'Start your first test', 'audityourstore' )  => $tested,
			);
		}
		$handled = isset( $st['points']['handled'] ) ? (int) $st['points']['handled'] : 0;
		return array(
			__( 'Connect your site', 'audityourstore' )              => $connected,
			__( 'Get your free audit', 'audityourstore' )            => ! empty( $st['points']['total'] ) || ( isset( $st['audit']['status'] ) && 'used' === $st['audit']['status'] ),
			__( 'Handle your first point', 'audityourstore' )        => $handled > 0,
			__( 'Approve your first change', 'audityourstore' )      => ! empty( $st['approved'] ),
			__( 'Start your first test', 'audityourstore' )          => $tested,
		);
	}

	/**
	 * Is the "Is it working?" line all good? Returns the first problem, or ''.
	 *
	 * @param array $st State.
	 * @return string
	 */
	public static function first_problem( array $st ) {
		if ( 'reconnect' === $st['status'] ) {
			return AUDITY_Core_Copy::words( 'reconnect' );
		}
		if ( ! empty( $st['error'] ) ) {
			return (string) $st['error'];
		}
		$running = false;
		foreach ( (array) $st['tests'] as $t ) {
			if ( isset( $t['status'] ) && 'running' === $t['status'] ) {
				$running = true;
			}
		}
		if ( $running && empty( $st['live'] ) ) {
			return __( 'A test is running, but the test script is not on your site yet. Open this page again in a minute.', 'audityourstore' );
		}
		return '';
	}

	/**
	 * Renders a view file of the core with variables.
	 *
	 * @param string $view File name (no .php).
	 * @param array  $vars Variables.
	 */
	public static function view( $view, array $vars = array() ) {
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- local view variables only.
		include AUDITY_CORE_DIR . 'views/' . $view . '.php';
	}

	/**
	 * Home.
	 */
	public static function render_home() {
		AUDITY_Core_Usage::view( 'home' );
		self::view( 'home', array( 'st' => self::state() ) );
	}

	/**
	 * Tests.
	 */
	public static function render_tests() {
		$audity_screen = '' !== self::arg( 'edit' ) ? 'test_editor' : ( '' !== self::arg( 'end' ) ? 'test_end' : 'tests' );
		AUDITY_Core_Usage::view( $audity_screen );
		if ( 'test_editor' === $audity_screen ) {
			AUDITY_Core_Usage::record( 'editor_opened' );
		}
		self::view( 'tests' );
	}

	/**
	 * Approvals.
	 */
	public static function render_approvals() {
		AUDITY_Core_Usage::view( '' !== self::arg( 'change' ) ? 'change_preview' : 'approvals' );
		self::view( 'approvals' );
	}

	/**
	 * Settings.
	 */
	public static function render_settings() {
		AUDITY_Core_Usage::view( 'settings' );
		self::view( 'settings' );
	}

	/**
	 * Help.
	 */
	public static function render_help() {
		AUDITY_Core_Usage::view( 'help' );
		self::view( 'help' );
	}
}
