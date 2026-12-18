<?php
/**
 * Changes go through a COPY first (6 Dec 2026 d): the all-in-one plugin never writes a prepared change straight into a
 * live page.
 *
 * Page or post text: "Make a copy" makes a DRAFT copy of that page (the original is not touched; the draft links back
 * to it), with the change made on the draft. The preview is WordPress's own draft preview: only people who may edit
 * that page can open it, and it is never cached. "Publish" (only after the site owner approved the change, signed in to
 * their AuditYourStore account: the service refuses otherwise) first saves a WordPress revision of the page as it is,
 * then copies the draft into the page and removes the draft. "Undo" restores that revision.
 *
 * Styles: the CSS is held as a new version that only the owner sees, through a signed preview link (it works only for a
 * signed-in user who may change the theme, and is never cached). The live styles are EVERY published, not undone
 * change's CSS together, in the order they were published (6 Dec h: before, each Publish replaced the one before while
 * that change still showed "published"); the preview shows exactly that plus the held change, so what the owner saw is
 * what goes live. "Publish" adds the change at the end (printed last, in one style tag); "Undo" takes out only that
 * change's CSS.
 *
 * Both are refused when the page (or the live CSS) changed after the copy was made, so a copy never overwrites newer
 * edits. A change can also be published as an A/B test instead (the service runs it: half the visitors see it).
 * A test copy of the whole site from the host (WP Engine, Kinsta, SiteGround, Cloudways) or the WP Staging plugin is
 * only mentioned as a tip: we never copy the site or its database.
 *
 * @package AuditYourStore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Copies of changes.
 */
class AUDITY_Staging {

	const COPIES = 'audity_copies';
	const CSS    = 'audity_css_versions';
	/** Meta keys never copied into a draft (WordPress's own edit locks and old addresses, our own links). */
	const SKIP_META = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_audity_copy_of', '_audity_change' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_audity_copy_make', array( __CLASS__, 'handle_make' ) );
		add_action( 'admin_post_audity_copy_publish', array( __CLASS__, 'handle_publish' ) );
		add_action( 'admin_post_audity_copy_undo', array( __CLASS__, 'handle_undo' ) );
		add_action( 'audity_core_change_decide', array( __CLASS__, 'render_decide' ) );
		add_action( 'audity_core_change_card', array( __CLASS__, 'render_card' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'print_css' ), 999 );
		add_action( 'template_redirect', array( __CLASS__, 'no_cache_draft_preview' ) );
	}

	// ------------------------------------------------------------------------------------------------ pure parts

	/**
	 * The live state a copy is made from: the page's id and a hash of its text.
	 *
	 * @param WP_Post|null $post Page.
	 * @return string
	 */
	public static function post_fingerprint( $post ) {
		return $post ? 'wp-post:' . (int) $post->ID . ':' . md5( (string) $post->post_content ) : 'wp-post:none';
	}

	/**
	 * The live CSS state: the last published change, and a hash of ALL the live CSS (every published change, in order).
	 * With one change live this is the same as before 6 Dec h, so copies made before still match.
	 *
	 * @return string
	 */
	public static function css_fingerprint() {
		$v    = self::css_store();
		$last = $v['stack'] ? (string) end( $v['stack'] ) : '';
		return 'wp-css:' . ( '' !== $last ? $last : 'none' ) . ':' . md5( self::live_css( $v ) );
	}

	/**
	 * One published change's own CSS state (what Undo checks): still live, and the same CSS. Another change published
	 * or undone later does not change it, so each change can be undone on its own.
	 *
	 * @param array  $v  CSS store.
	 * @param string $id Change id.
	 * @return string
	 */
	public static function change_css_fingerprint( $v, $id ) {
		if ( ! in_array( $id, $v['stack'], true ) || ! isset( $v['versions'][ $id ]['css'] ) ) {
			return 'wp-css:gone:' . $id;
		}
		return 'wp-css:' . $id . ':' . md5( (string) $v['versions'][ $id ]['css'] );
	}

	/**
	 * The live CSS: every published, not undone change's CSS, in the order published, one after the other.
	 *
	 * @param array $v CSS store.
	 * @return string
	 */
	public static function live_css( $v ) {
		$out = array();
		foreach ( $v['stack'] as $id ) {
			$css = isset( $v['versions'][ $id ]['css'] ) ? self::clean_css( $v['versions'][ $id ]['css'] ) : '';
			if ( '' !== $css ) {
				$out[] = $css;
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * Each edit must find its words EXACTLY once in the text (else nothing is changed: the page is not what the change
	 * was made for). The new words go through wp_kses_post.
	 *
	 * @param string $content Page text.
	 * @param array  $edits   [ { find, replace } ].
	 * @return string|null The new text, or null.
	 */
	public static function apply_edits( $content, $edits ) {
		$content = (string) $content;
		if ( ! is_array( $edits ) || ! $edits || count( $edits ) > 10 ) {
			return null;
		}
		foreach ( $edits as $e ) {
			$find    = is_array( $e ) && isset( $e['find'] ) && is_string( $e['find'] ) ? $e['find'] : '';
			$replace = is_array( $e ) && isset( $e['replace'] ) && is_string( $e['replace'] ) ? wp_kses_post( $e['replace'] ) : null;
			if ( '' === $find || null === $replace || 1 !== substr_count( $content, $find ) ) {
				return null;
			}
			$pos     = strpos( $content, $find );
			$content = substr( $content, 0, $pos ) . $replace . substr( $content, $pos + strlen( $find ) );
		}
		return $content;
	}

	/**
	 * CSS we print: plain style rules only. Refused: tags, imports, script links, old IE expressions, more than 20 KB.
	 *
	 * @param mixed $css CSS.
	 * @return string '' when refused.
	 */
	public static function clean_css( $css ) {
		$css = is_string( $css ) ? trim( $css ) : '';
		if ( '' === $css || strlen( $css ) > 20000 || preg_match( '/<|@import|javascript:|expression\s*\(|behavior\s*:|-moz-binding|\\\\/i', $css ) ) {
			return '';
		}
		return wp_strip_all_tags( $css );
	}

	/**
	 * What a change asks for on this site (payload.wp): a page with edits, or CSS.
	 *
	 * @param array $c A change from AUDITY_Core_Approvals::clean().
	 * @return array { kind: post|css|'' , post_id, edits, css }
	 */
	public static function spec( $c ) {
		$w   = isset( $c['wp'] ) && is_array( $c['wp'] ) ? $c['wp'] : array();
		$css = isset( $w['css'] ) ? self::clean_css( $w['css'] ) : '';
		if ( '' !== $css ) {
			return array( 'kind' => 'css', 'post_id' => 0, 'edits' => array(), 'css' => $css );
		}
		$pid = isset( $w['postId'] ) ? absint( $w['postId'] ) : 0;
		if ( $pid > 0 && isset( $w['edits'] ) && is_array( $w['edits'] ) && $w['edits'] ) {
			return array( 'kind' => 'post', 'post_id' => $pid, 'edits' => array_slice( $w['edits'], 0, 10 ), 'css' => '' );
		}
		return array( 'kind' => '', 'post_id' => 0, 'edits' => array(), 'css' => '' );
	}

	/**
	 * A test copy of the whole site offered by the host or a plugin (only a tip, never automated).
	 *
	 * @return string The name to show, or ''.
	 */
	public static function host_copy_name() {
		if ( defined( 'WPSTG_PLUGIN_FILE' ) || is_plugin_active( 'wp-staging/wp-staging.php' ) || is_plugin_active( 'wp-staging-pro/wp-staging-pro.php' ) ) {
			return 'WP Staging';
		}
		if ( defined( 'WPE_APIKEY' ) || function_exists( 'is_wpe' ) ) {
			return 'WP Engine';
		}
		if ( defined( 'KINSTAMU_VERSION' ) ) {
			return 'Kinsta';
		}
		if ( is_plugin_active( 'sg-cachepress/sg-cachepress.php' ) ) {
			return 'SiteGround';
		}
		if ( isset( $_SERVER['cw_allowed_ip'] ) ) {
			return 'Cloudways';
		}
		return '';
	}

	// ------------------------------------------------------------------------------------------------ stored state

	/**
	 * Our copies, by change id.
	 *
	 * @return array
	 */
	public static function copies() {
		$c = get_option( self::COPIES, array() );
		return is_array( $c ) ? $c : array();
	}

	/**
	 * One copy.
	 *
	 * @param string $id Change id.
	 * @return array|null
	 */
	public static function copy_of( $id ) {
		$all = self::copies();
		return isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Saves one copy (null removes it).
	 *
	 * @param string     $id   Change id.
	 * @param array|null $copy Copy.
	 */
	private static function save_copy( $id, $copy ) {
		$all = self::copies();
		if ( null === $copy ) {
			unset( $all[ $id ] );
		} else {
			$all[ $id ] = $copy;
		}
		update_option( self::COPIES, $all, false );
	}

	/**
	 * The CSS versions: stack (the live changes' ids, in the order published), live (the last one published, or ''),
	 * versions (id => { css, at }), held (change id => css).
	 *
	 * Saved before 6 Dec h (no stack): every change our copies still call live (published, not undone), oldest first,
	 * plus the one version that was printed, so each "published" change is live again.
	 *
	 * @return array
	 */
	public static function css_store() {
		$v        = get_option( self::CSS, array() );
		$v        = is_array( $v ) ? $v : array();
		$live     = isset( $v['live'] ) && is_string( $v['live'] ) ? $v['live'] : '';
		$versions = isset( $v['versions'] ) && is_array( $v['versions'] ) ? $v['versions'] : array();
		if ( isset( $v['stack'] ) && is_array( $v['stack'] ) ) {
			$stack = array();
			foreach ( $v['stack'] as $id ) {
				if ( is_string( $id ) && isset( $versions[ $id ] ) && ! in_array( $id, $stack, true ) ) {
					$stack[] = $id;
				}
			}
		} else {
			$at = array();
			foreach ( self::copies() as $id => $copy ) {
				if ( is_array( $copy ) && isset( $copy['kind'], $copy['state'] ) && 'css' === $copy['kind'] && 'live' === $copy['state'] && isset( $versions[ $id ] ) ) {
					$at[ (string) $id ] = isset( $versions[ $id ]['at'] ) ? (int) $versions[ $id ]['at'] : 0;
				}
			}
			if ( '' !== $live && isset( $versions[ $live ] ) && ! isset( $at[ $live ] ) ) {
				$at[ $live ] = PHP_INT_MAX;
			}
			asort( $at, SORT_NUMERIC );
			$stack = array_map( 'strval', array_keys( $at ) );
		}
		return array(
			'stack'    => $stack,
			'live'     => $stack ? (string) end( $stack ) : '',
			'versions' => $versions,
			'held'     => isset( $v['held'] ) && is_array( $v['held'] ) ? $v['held'] : array(),
		);
	}

	/**
	 * Tells the service the live state after a write ("published"), once more if the first call fails (6 Dec h). Without
	 * it the service has no live state and would refuse Undo, so a copy that could not tell it keeps 'confirm' and Undo
	 * sends it first.
	 *
	 * @param string $id   Change id.
	 * @param string $live Live fingerprint.
	 * @return bool Told.
	 */
	private static function tell_published( $id, $live ) {
		for ( $i = 0; $i < 2; $i++ ) {
			$res = AUDITY_Core_Api::request( 'POST', '/changes/' . rawurlencode( $id ), array( 'action' => 'published', 'liveFingerprint' => $live ) );
			if ( $res['ok'] || 409 === (int) $res['status'] ) {
				return true; // 409: the service already has a live state (an earlier answer was lost)
			}
		}
		return false;
	}

	/**
	 * Before an Undo: a copy whose "published" never reached the service sends it now. A 409 means the service already
	 * has it (the first answer was lost); anything else stops the Undo with plain words, nothing changed.
	 *
	 * @param string $id   Change id.
	 * @param array  $copy The copy.
	 * @return array The copy (confirm cleared).
	 */
	private static function confirm_before_undo( $id, $copy ) {
		if ( empty( $copy['confirm'] ) || empty( $copy['live'] ) ) {
			return $copy;
		}
		$res = AUDITY_Core_Api::request( 'POST', '/changes/' . rawurlencode( $id ), array( 'action' => 'published', 'liveFingerprint' => (string) $copy['live'] ) );
		if ( ! $res['ok'] && 409 !== (int) $res['status'] ) {
			self::done( $id, 'error', __( 'We could not reach AuditYourStore to undo this change. Nothing changed. Try again in a minute.', 'audityourstore' ) );
		}
		unset( $copy['confirm'] );
		self::save_copy( $id, $copy );
		return $copy;
	}

	// ------------------------------------------------------------------------------------------------ the site

	/**
	 * Prints the live CSS (every published change, in order) last, in one style tag; the owner's signed preview link adds
	 * the held change at the end, exactly where Publish puts it.
	 */
	public static function print_css() {
		$v   = self::css_store();
		$css = self::live_css( $v );
		$pid = isset( $_GET['audity_css_preview'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['audity_css_preview'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below with its own nonce.
		$key = isset( $_GET['audity_k'] ) ? sanitize_text_field( wp_unslash( $_GET['audity_k'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce itself.
		if ( preg_match( '/^[0-9a-f-]{36}$/', $pid ) && isset( $v['held'][ $pid ] ) && current_user_can( 'edit_theme_options' ) && wp_verify_nonce( $key, 'audity_css_preview_' . $pid ) ) {
			AUDITY_Core_Cache::no_cache_this_request();
			$css = trim( $css . "\n" . self::clean_css( $v['held'][ $pid ] ) );
		}
		if ( '' === $css ) {
			return;
		}
		wp_register_style( 'audity-style', false, array(), AUDITY_CORE_VERSION );
		wp_enqueue_style( 'audity-style' );
		wp_add_inline_style( 'audity-style', $css );
	}

	/**
	 * A draft copy's preview (WordPress's own preview, for people who may edit it) is never cached.
	 */
	public static function no_cache_draft_preview() {
		if ( is_preview() && get_the_ID() && get_post_meta( get_the_ID(), '_audity_copy_of', true ) ) {
			AUDITY_Core_Cache::no_cache_this_request();
		}
	}

	// ------------------------------------------------------------------------------------------------ admin actions

	/**
	 * The change from the service (fresh) and its id from the form; stops with a message when either is wrong.
	 *
	 * @param string $nonce Nonce action.
	 * @return array The change.
	 */
	private static function change_from_form( $nonce ) {
		AUDITY_Core_Connect::check_post( $nonce );
		check_admin_referer( $nonce ); // Same nonce, checked again with WordPress's own function so it is visible in this function.
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html( AUDITY_Core_Copy::words( 'no_permission' ) ), '', array( 'response' => 403 ) );
		}
		$id = isset( $_POST['audity_change'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['audity_change'] ) ) ) : '';
		if ( ! preg_match( '/^[0-9a-f-]{36}$/', $id ) ) {
			self::done( '', 'error', __( 'This change was not found.', 'audityourstore' ) );
		}
		foreach ( AUDITY_Core_Approvals::all( true )['changes'] as $c ) {
			if ( $c['id'] === $id ) {
				return $c;
			}
		}
		self::done( '', 'error', __( 'This change was not found. It may have been removed.', 'audityourstore' ) );
		return array();
	}

	/**
	 * Back to the change, with a message.
	 *
	 * @param string $id   Change id.
	 * @param string $type success | error.
	 * @param string $text Message.
	 */
	private static function done( $id, $type, $text ) {
		AUDITY_Core_Connect::flash( $type, $text );
		delete_transient( 'audity_cache_changes' );
		AUDITY_Core_Connect::back( 'audity-approvals', '' !== $id ? array( 'change' => $id ) : array() );
	}

	/**
	 * The person pressing the button (the service records it next to the approval).
	 *
	 * @return string
	 */
	private static function who() {
		$u = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$e = $u && ! empty( $u->user_email ) ? sanitize_email( $u->user_email ) : '';
		return '' !== $e ? $e : 'WordPress admin';
	}

	/**
	 * "Make a copy": a draft copy of the page with the change, or a held CSS version. Nothing live changes.
	 */
	public static function handle_make() {
		$c    = self::change_from_form( 'audity_copy_make' );
		check_admin_referer( 'audity_copy_make' ); // Checked in change_from_form(); repeated here so it is visible in this function.
		$id   = $c['id'];
		$spec = self::spec( $c );
		if ( ! in_array( $c['status'], array( 'staged', 'verified', 'previewed', 'approved' ), true ) ) {
			self::done( $id, 'error', __( 'This change cannot be copied now.', 'audityourstore' ) );
		}
		$old = self::copy_of( $id );
		if ( 'post' === $spec['kind'] ) {
			$post = get_post( $spec['post_id'] );
			if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) || in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
				self::done( $id, 'error', __( 'The page of this change was not found, or you may not edit it.', 'audityourstore' ) );
			}
			$text = self::apply_edits( $post->post_content, $spec['edits'] );
			if ( null === $text ) {
				self::done( $id, 'error', __( 'The page is not what this change was made for (it was edited since). Ask for the change again.', 'audityourstore' ) );
			}
			$draft = wp_insert_post(
				array(
					'post_type'      => $post->post_type,
					'post_status'    => 'draft',
					'post_title'     => $post->post_title,
					'post_content'   => $text,
					'post_excerpt'   => $post->post_excerpt,
					'post_parent'    => $post->post_parent,
					'menu_order'     => $post->menu_order,
					'post_author'    => get_current_user_id(),
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				),
				true
			);
			if ( is_wp_error( $draft ) || ! $draft ) {
				self::done( $id, 'error', __( 'WordPress could not make the copy. Nothing changed. Try again.', 'audityourstore' ) );
			}
			foreach ( (array) get_post_meta( $post->ID ) as $key => $vals ) {
				if ( in_array( $key, self::SKIP_META, true ) ) {
					continue;
				}
				foreach ( (array) $vals as $val ) {
					add_post_meta( $draft, $key, wp_slash( maybe_unserialize( $val ) ) );
				}
			}
			foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
				$terms = wp_get_object_terms( $post->ID, $tax, array( 'fields' => 'ids' ) );
				if ( ! is_wp_error( $terms ) && $terms ) {
					wp_set_object_terms( $draft, $terms, $tax );
				}
			}
			update_post_meta( $draft, '_audity_copy_of', $post->ID );
			update_post_meta( $draft, '_audity_change', $id );
			$copy = array(
				'kind'  => 'post',
				'post'  => (int) $post->ID,
				'draft' => (int) $draft,
				'base'  => self::post_fingerprint( $post ),
				'at'    => time(),
				'state' => 'staged',
			);
			$res  = AUDITY_Core_Api::request(
				'POST',
				'/changes/' . rawurlencode( $id ),
				array(
					'action'          => 'copy',
					'kind'            => 'wp_draft',
					'ref'             => 'post:' . (int) $draft,
					'previewUrl'      => admin_url( 'admin.php?page=audity-approvals' ), // Opened from the AuditYourStore site: it cannot carry our screen nonce, so it opens Approvals itself.
					'baseFingerprint' => $copy['base'],
				)
			);
			if ( ! $res['ok'] ) {
				wp_delete_post( $draft, true );
				self::done( $id, 'error', $res['error'] );
			}
			if ( $old && 'post' === $old['kind'] && ! empty( $old['draft'] ) && 'staged' === $old['state'] ) {
				wp_delete_post( (int) $old['draft'], true ); // the older copy of the same change
			}
			self::save_copy( $id, $copy );
			self::done( $id, 'success', __( 'Your copy is ready. Open the preview to see it. Your live page has not changed.', 'audityourstore' ) );
		}
		if ( 'css' === $spec['kind'] ) {
			$copy = array(
				'kind'  => 'css',
				'base'  => self::css_fingerprint(),
				'at'    => time(),
				'state' => 'staged',
			);
			$res  = AUDITY_Core_Api::request(
				'POST',
				'/changes/' . rawurlencode( $id ),
				array(
					'action'          => 'copy',
					'kind'            => 'wp_css',
					'ref'             => 'css:' . $id,
					'previewUrl'      => admin_url( 'admin.php?page=audity-approvals' ), // Opened from the AuditYourStore site: it cannot carry our screen nonce, so it opens Approvals itself.
					'baseFingerprint' => $copy['base'],
				)
			);
			if ( ! $res['ok'] ) {
				self::done( $id, 'error', $res['error'] );
			}
			$v                = self::css_store();
			$v['held'][ $id ] = $spec['css'];
			update_option( self::CSS, $v, false );
			self::save_copy( $id, $copy );
			self::done( $id, 'success', __( 'Your copy is ready. Open the preview to see it. Your live site has not changed.', 'audityourstore' ) );
		}
		self::done( $id, 'error', __( 'This change is not made on a copy here. It goes live through a test.', 'audityourstore' ) );
	}

	/**
	 * "Publish" (to everyone) or "Publish as a test". Only an approved change: the service checks the approval.
	 */
	public static function handle_publish() {
		$c    = self::change_from_form( 'audity_copy_publish' );
		check_admin_referer( 'audity_copy_publish' ); // Checked in change_from_form(); repeated here so it is visible in this function.
		$id   = $c['id'];
		$mode = isset( $_POST['audity_mode'] ) && 'test' === sanitize_key( wp_unslash( $_POST['audity_mode'] ) ) ? 'test' : 'live';
		if ( 'approved' !== $c['status'] ) {
			self::done( $id, 'error', __( 'Approve this change first, signed in to your AuditYourStore account. Then you can publish it.', 'audityourstore' ) );
		}
		if ( 'test' === $mode ) {
			$res = AUDITY_Core_Api::request( 'POST', '/changes/' . rawurlencode( $id ), array( 'action' => 'publish_test', 'by' => self::who() ) );
			if ( ! $res['ok'] ) {
				self::done( $id, 'error', $res['error'] );
			}
			$copy = self::copy_of( $id );
			if ( $copy ) {
				$copy['state'] = 'test';
				self::save_copy( $id, $copy );
			}
			self::done( $id, 'success', __( 'Started as a test: half your visitors see the new version. You can stop it any time.', 'audityourstore' ) );
		}
		$copy = self::copy_of( $id );
		if ( ! $copy || 'staged' !== $copy['state'] ) {
			self::done( $id, 'error', __( 'Make the copy first, then check the preview.', 'audityourstore' ) );
		}
		if ( 'post' === $copy['kind'] ) {
			$post  = get_post( (int) $copy['post'] );
			$draft = get_post( (int) $copy['draft'] );
			if ( ! $post || ! $draft || ! current_user_can( 'edit_post', $post->ID ) ) {
				self::done( $id, 'error', __( 'The page or its copy was removed. Make a fresh copy.', 'audityourstore' ) );
			}
			$now = self::post_fingerprint( $post );
			if ( $now !== $copy['base'] ) {
				self::done( $id, 'error', __( 'This page was edited after the copy was made. Make a fresh copy, then check the preview again.', 'audityourstore' ) );
			}
			// A revision of the page as it is now: Undo goes back to it (plus our own copy of the text, for a site that
			// keeps no revisions).
			$rev = wp_save_post_revision( $post->ID );
			if ( ! $rev ) {
				$revs = wp_get_post_revisions( $post->ID, array( 'numberposts' => 1 ) );
				$rev  = $revs ? (int) key( $revs ) : 0;
			}
			$res = AUDITY_Core_Api::request(
				'POST',
				'/changes/' . rawurlencode( $id ),
				array(
					'action'             => 'publish',
					'currentFingerprint' => $now,
					'by'                 => self::who(),
					'snapshot'           => array(
						'kind'        => 'wp_revision',
						'postId'      => (int) $post->ID,
						'revisionId'  => (int) $rev,
						'contentHash' => md5( (string) $post->post_content ),
					),
				)
			);
			if ( ! $res['ok'] ) {
				self::done( $id, 'error', $res['error'] );
			}
			$saved = wp_update_post(
				array(
					'ID'           => $post->ID,
					'post_content' => wp_slash( $draft->post_content ),
				),
				true
			);
			if ( is_wp_error( $saved ) || ! $saved ) {
				AUDITY_Core_Api::request( 'POST', '/changes/' . rawurlencode( $id ), array( 'action' => 'publish_failed' ) );
				self::done( $id, 'error', __( 'WordPress did not save the page. Nothing changed. Try again.', 'audityourstore' ) );
			}
			$live = self::post_fingerprint( get_post( $post->ID ) );
			$told = self::tell_published( $id, $live );
			wp_delete_post( $draft->ID, true );
			$copy['state']    = 'live';
			$copy['revision'] = (int) $rev;
			$copy['before']   = (string) $post->post_content;
			$copy['live']     = $live;
			if ( ! $told ) {
				$copy['confirm'] = true;
			}
			self::save_copy( $id, $copy );
			AUDITY_Core_Cache::purge();
			self::done( $id, 'success', $told ? __( 'Published. The page shows the change now. Undo puts the page back as it was.', 'audityourstore' ) : self::not_told_words() );
		}
		// CSS
		$now = self::css_fingerprint();
		if ( $now !== $copy['base'] ) {
			self::done( $id, 'error', __( 'Your site styles changed after the copy was made. Make a fresh copy, then check the preview again.', 'audityourstore' ) );
		}
		$v = self::css_store();
		if ( ! isset( $v['held'][ $id ] ) ) {
			self::done( $id, 'error', __( 'The copy was removed. Make a fresh copy.', 'audityourstore' ) );
		}
		$res = AUDITY_Core_Api::request(
			'POST',
			'/changes/' . rawurlencode( $id ),
			array(
				'action'             => 'publish',
				'currentFingerprint' => $now,
				'by'                 => self::who(),
				'snapshot'           => array(
					'kind'            => 'wp_css',
					'previousVersion' => $v['live'],
					'previousStack'   => $v['stack'],
				),
			)
		);
		if ( ! $res['ok'] ) {
			self::done( $id, 'error', $res['error'] );
		}
		$prev                 = $v['live'];
		$v['versions'][ $id ] = array(
			'css' => $v['held'][ $id ],
			'at'  => time(),
		);
		// Added at the END of the live styles, after the changes already live: the same place the preview showed it.
		$v['stack']   = array_values( array_diff( $v['stack'], array( $id ) ) );
		$v['stack'][] = $id;
		$v['live']    = $id;
		unset( $v['held'][ $id ] );
		update_option( self::CSS, $v, false );
		$live          = self::change_css_fingerprint( $v, $id );
		$told          = self::tell_published( $id, $live );
		$copy['state'] = 'live';
		$copy['prev']  = $prev;
		$copy['live']  = $live;
		if ( ! $told ) {
			$copy['confirm'] = true;
		}
		self::save_copy( $id, $copy );
		AUDITY_Core_Cache::purge();
		self::done( $id, 'success', $told ? __( 'Published. Your site uses the new styles now, together with the changes published before. Undo takes out only this change.', 'audityourstore' ) : self::not_told_words() );
	}

	/**
	 * "Undo": the page (or the styles) back to how it was; a test ends. Refused when it changed again since.
	 */
	public static function handle_undo() {
		$c    = self::change_from_form( 'audity_copy_undo' );
		check_admin_referer( 'audity_copy_undo' ); // Checked in change_from_form(); repeated here so it is visible in this function.
		$id   = $c['id'];
		$copy = self::copy_of( $id );
		if ( 'test' === $c['publishMode'] ) {
			$res = AUDITY_Core_Api::request( 'POST', '/changes/' . rawurlencode( $id ), array( 'action' => 'rollback', 'currentFingerprint' => 'abtest' ) );
			if ( ! $res['ok'] ) {
				self::done( $id, 'error', $res['error'] );
			}
			if ( $copy ) {
				$copy['state'] = 'staged';
				self::save_copy( $id, $copy );
			}
			self::done( $id, 'success', __( 'Undone. The test ended and everyone sees the page as it was.', 'audityourstore' ) );
		}
		if ( ! $copy || 'live' !== $copy['state'] ) {
			self::done( $id, 'error', __( 'This change cannot be undone here.', 'audityourstore' ) );
		}
		$copy = self::confirm_before_undo( $id, $copy );
		if ( 'post' === $copy['kind'] ) {
			$post = get_post( (int) $copy['post'] );
			if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
				self::done( $id, 'error', __( 'The page was not found, or you may not edit it.', 'audityourstore' ) );
			}
			$now = self::post_fingerprint( $post );
			$res = AUDITY_Core_Api::request( 'POST', '/changes/' . rawurlencode( $id ), array( 'action' => 'rollback', 'currentFingerprint' => $now ) );
			if ( ! $res['ok'] ) {
				self::done( $id, 'error', $res['error'] );
			}
			$rev = ! empty( $copy['revision'] ) ? get_post( (int) $copy['revision'] ) : null;
			if ( $rev && (int) $rev->post_parent === (int) $post->ID && md5( (string) $rev->post_content ) === md5( (string) $copy['before'] ) ) {
				wp_restore_post_revision( $rev->ID );
			} else {
				wp_update_post(
					array(
						'ID'           => $post->ID,
						'post_content' => wp_slash( (string) $copy['before'] ),
					)
				);
			}
			$copy['state'] = 'undone';
			self::save_copy( $id, $copy );
			AUDITY_Core_Cache::purge();
			self::done( $id, 'success', __( 'Undone. The page is back to how it was.', 'audityourstore' ) );
		}
		// This change's own CSS (still live, unchanged): changes published or undone after it do not block its Undo.
		$v   = self::css_store();
		$res = AUDITY_Core_Api::request( 'POST', '/changes/' . rawurlencode( $id ), array( 'action' => 'rollback', 'currentFingerprint' => self::change_css_fingerprint( $v, $id ) ) );
		if ( ! $res['ok'] ) {
			self::done( $id, 'error', $res['error'] );
		}
		$v['stack'] = array_values( array_diff( $v['stack'], array( $id ) ) );
		$v['live']  = $v['stack'] ? (string) end( $v['stack'] ) : '';
		update_option( self::CSS, $v, false );
		$copy['state'] = 'undone';
		self::save_copy( $id, $copy );
		AUDITY_Core_Cache::purge();
		self::done( $id, 'success', __( 'Undone. This change is taken out of your site styles; the other published changes stay.', 'audityourstore' ) );
	}

	/**
	 * Published, but the service did not get the news (twice): plain words, and Undo still works.
	 *
	 * @return string
	 */
	private static function not_told_words() {
		return __( 'Published. Your site shows the change now. We could not tell your AuditYourStore account yet, so it may still show the change as not live for a while. Undo still works: it tells your account first.', 'audityourstore' );
	}

	// ------------------------------------------------------------------------------------------------ screens

	/**
	 * The badge on a change in the list.
	 *
	 * @param array $c Change.
	 */
	public static function render_card( $c ) {
		$copy = self::copy_of( $c['id'] );
		if ( ! $copy && empty( $c['copy'] ) ) {
			return;
		}
		echo '<p><span class="audity-badge">' . esc_html( self::words( $c, $copy ) ) . '</span></p>';
	}

	/**
	 * The plain status words of a change and its copy.
	 *
	 * @param array      $c    Change.
	 * @param array|null $copy Copy here.
	 * @return string
	 */
	public static function words( $c, $copy ) {
		if ( in_array( $c['status'], array( 'published', 'kept' ), true ) ) {
			return 'test' === $c['publishMode'] ? __( 'Live as a test for half your visitors', 'audityourstore' ) : __( 'Live: the copy was published', 'audityourstore' );
		}
		if ( in_array( $c['status'], array( 'rolled_back', 'reverted' ), true ) ) {
			return __( 'Undone: the page is back to how it was', 'audityourstore' );
		}
		return __( 'Staged on a copy', 'audityourstore' );
	}

	/**
	 * One button in a small form (nonce + the change id).
	 *
	 * @param string $action Admin action.
	 * @param string $id     Change id.
	 * @param string $label  Button words.
	 * @param string $class  Button class.
	 * @param array  $extra  More hidden fields.
	 */
	private static function button( $action, $id, $label, $class = 'button', $extra = array() ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="audity-inline">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="audity_change" value="' . esc_attr( $id ) . '">';
		foreach ( $extra as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		wp_nonce_field( $action );
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * The copy part of one change's screen: make a copy, preview, publish (or as a test), undo; who approved.
	 *
	 * @param array $c Change.
	 */
	public static function render_decide( $c ) {
		$id    = $c['id'];
		$spec  = self::spec( $c );
		$copy  = self::copy_of( $id );
		$ready = in_array( $c['status'], array( 'staged', 'verified', 'previewed', 'approved' ), true );
		$live  = in_array( $c['status'], array( 'published', 'kept' ), true );
		if ( '' === $spec['kind'] && ! $copy && ! ( $live && 'test' === $c['publishMode'] ) && ! ( 'approved' === $c['status'] && $c['canTest'] ) ) {
			return;
		}
		// Which confirm step is open, only from our own links (nonce + capability, see AUDITY_Core_Admin::arg()).
		$ask  = sanitize_key( AUDITY_Core_Admin::arg( 'audity_ask' ) );
		$base = AUDITY_Core_Admin::screen_url( 'audity-approvals', array( 'change' => $id ) );
		echo '<section class="audity-copy" aria-labelledby="audity-copy-h"><h3 id="audity-copy-h">' . esc_html__( 'Try it on a copy first', 'audityourstore' ) . '</h3>';
		if ( $copy || ! empty( $c['copy'] ) ) {
			echo '<p><span class="audity-badge">' . esc_html( self::words( $c, $copy ) ) . '</span></p>';
		}
		if ( $ready && $copy && 'staged' === $copy['state'] ) {
			$url = '';
			if ( 'post' === $copy['kind'] ) {
				$url = (string) get_preview_post_link( (int) $copy['draft'] );
			} elseif ( 'css' === $copy['kind'] ) {
				$url = add_query_arg(
					array(
						'audity_css_preview' => $id,
						'audity_k'           => wp_create_nonce( 'audity_css_preview_' . $id ),
					),
					'' !== $c['page'] ? $c['page'] : home_url( '/' )
				);
			}
			if ( '' !== $url ) {
				echo '<p><a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview the copy', 'audityourstore' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'audityourstore' ) . '</span></a></p>';
				echo '<p class="description">' . esc_html__( 'Only you see the copy. Your visitors still see your live site.', 'audityourstore' ) . '</p>';
			}
		} elseif ( $ready && '' !== $spec['kind'] ) {
			echo '<p>' . esc_html__( 'We make this change on a copy first. Your live site does not change until you publish it, and you can undo it.', 'audityourstore' ) . '</p>';
		}
		if ( $ready && '' !== $spec['kind'] ) {
			self::button( 'audity_copy_make', $id, $copy && 'staged' === $copy['state'] ? __( 'Make a fresh copy', 'audityourstore' ) : __( 'Make a copy', 'audityourstore' ), $copy ? 'button' : 'button button-primary' );
		}
		if ( 'approved' === $c['status'] ) {
			if ( '' !== $c['approvedAt'] ) {
				/* translators: 1: date, 2: email. */
				echo '<p class="description">' . esc_html( sprintf( __( 'Approved on %1$s by %2$s.', 'audityourstore' ), AUDITY_Core_Copy::date( $c['approvedAt'] ), $c['approvedBy'] ) ) . '</p>';
			}
			$can_live = $copy && 'staged' === $copy['state'];
			if ( 'publish' === $ask && $can_live ) {
				echo '<div class="audity-confirm" role="group" aria-label="' . esc_attr__( 'Publish', 'audityourstore' ) . '"><p>' . esc_html__( 'Publish this change? Your visitors see it within a few minutes. Undo puts it back as it was.', 'audityourstore' ) . '</p>';
				echo '<a class="button" autofocus href="' . esc_url( $base ) . '">' . esc_html__( 'Cancel', 'audityourstore' ) . '</a> ';
				self::button( 'audity_copy_publish', $id, __( 'Publish', 'audityourstore' ), 'button button-primary', array( 'audity_mode' => 'live' ) );
				echo '</div>';
			} elseif ( 'test' === $ask && $c['canTest'] ) {
				echo '<div class="audity-confirm" role="group" aria-label="' . esc_attr__( 'Publish as a test', 'audityourstore' ) . '"><p>' . esc_html__( 'Start a test? Half your visitors see the new version. You can stop it any time.', 'audityourstore' ) . '</p>';
				echo '<a class="button" autofocus href="' . esc_url( $base ) . '">' . esc_html__( 'Cancel', 'audityourstore' ) . '</a> ';
				self::button( 'audity_copy_publish', $id, __( 'Publish as a test', 'audityourstore' ), 'button button-primary', array( 'audity_mode' => 'test' ) );
				echo '</div>';
			} else {
				if ( $can_live ) {
					echo '<p><a class="button button-primary" href="' . esc_url( add_query_arg( 'audity_ask', 'publish', $base ) ) . '">' . esc_html__( 'Publish', 'audityourstore' ) . '</a></p>';
				}
				if ( $c['canTest'] ) {
					echo '<p><a class="button" href="' . esc_url( add_query_arg( 'audity_ask', 'test', $base ) ) . '">' . esc_html__( 'Publish as a test', 'audityourstore' ) . '</a></p>';
				}
			}
		}
		if ( $live && ( ( $copy && 'live' === $copy['state'] ) || 'test' === $c['publishMode'] ) ) {
			if ( '' !== $c['publishedBy'] ) {
				/* translators: %s: who published the change. */
				echo '<p class="description">' . esc_html( sprintf( __( 'Published by %s.', 'audityourstore' ), $c['publishedBy'] ) ) . '</p>';
			}
			if ( 'undo' === $ask ) {
				echo '<div class="audity-confirm" role="group" aria-label="' . esc_attr__( 'Undo', 'audityourstore' ) . '"><p>' . esc_html__( 'Undo this change? Your site goes back to how it was before.', 'audityourstore' ) . '</p>';
				echo '<a class="button" autofocus href="' . esc_url( $base ) . '">' . esc_html__( 'Cancel', 'audityourstore' ) . '</a> ';
				self::button( 'audity_copy_undo', $id, __( 'Undo', 'audityourstore' ), 'button' );
				echo '</div>';
			} else {
				echo '<p><a class="button" href="' . esc_url( add_query_arg( 'audity_ask', 'undo', $base ) ) . '">' . esc_html__( 'Undo', 'audityourstore' ) . '</a></p>';
			}
		}
		$host = self::host_copy_name();
		if ( '' !== $host && $ready ) {
			/* translators: %s: a host or plugin name, for example WP Engine. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Tip: %s can make a test copy of your whole site. For bigger changes you can try them there first. We never copy your site or its database.', 'audityourstore' ), $host ) ) . '</p>';
		}
		echo '</section>';
	}
}
