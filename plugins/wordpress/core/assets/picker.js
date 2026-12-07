/**
 * AuditYourStore element picker. Runs only on the site's own front end, only for a signed-in admin who opened it
 * from the Tests screen (checked on the server with a nonce). It sends the picked part's CSS selector back to the
 * admin tab that opened it, and nothing else. Nothing is sent to any server.
 */
( function () {
	'use strict';
	var cfg = window.audityPicker || {};
	var on = true;
	var last = null;

	var bar = document.createElement( 'div' );
	bar.setAttribute( 'role', 'status' );
	bar.style.cssText = 'position:fixed;left:12px;right:12px;bottom:12px;z-index:2147483647;background:#1d2327;color:#fff;font:15px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;padding:12px 16px;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.3)';
	bar.textContent = cfg.hint || 'Click the part of the page you want to test. Press Esc to stop.';
	document.body.appendChild( bar );

	var box = document.createElement( 'div' );
	box.style.cssText = 'position:fixed;pointer-events:none;z-index:2147483646;outline:3px solid #2271b1;outline-offset:2px;background:rgba(34,113,177,.08);display:none';
	document.body.appendChild( box );

	function cssEscape( s ) {
		return window.CSS && CSS.escape ? CSS.escape( s ) : String( s ).replace( /[^a-zA-Z0-9_-]/g, '\\$&' );
	}

	function unique( sel ) {
		try {
			return document.querySelectorAll( sel ).length === 1;
		} catch ( e ) {
			return false;
		}
	}

	function part( el ) {
		var tag = el.tagName.toLowerCase();
		var classes = Array.prototype.slice.call( el.classList || [] ).filter( function ( c ) {
			return /^[a-zA-Z][\w-]{1,40}$/.test( c ) && ! /\d{3,}/.test( c ) && c.indexOf( 'ays-' ) !== 0;
		} ).slice( 0, 2 );
		var s = tag + classes.map( function ( c ) {
			return '.' + cssEscape( c );
		} ).join( '' );
		var parent = el.parentElement;
		if ( parent ) {
			var same = Array.prototype.filter.call( parent.children, function ( c ) {
				return c.tagName === el.tagName;
			} );
			if ( same.length > 1 ) {
				s += ':nth-of-type(' + ( same.indexOf( el ) + 1 ) + ')';
			}
		}
		return s;
	}

	function selectorOf( el ) {
		if ( el.id && /^[a-zA-Z][\w-]{0,60}$/.test( el.id ) && ! /\d{4,}/.test( el.id ) && unique( '#' + cssEscape( el.id ) ) ) {
			return '#' + cssEscape( el.id );
		}
		var parts = [];
		var cur = el;
		for ( var i = 0; cur && cur.nodeType === 1 && cur !== document.body && i < 6; i++ ) {
			if ( cur.id && /^[a-zA-Z][\w-]{0,60}$/.test( cur.id ) && ! /\d{4,}/.test( cur.id ) ) {
				parts.unshift( '#' + cssEscape( cur.id ) );
				break;
			}
			parts.unshift( part( cur ) );
			var sel = parts.join( ' > ' );
			if ( unique( sel ) ) {
				return sel;
			}
			cur = cur.parentElement;
		}
		var full = parts.join( ' > ' );
		return full.length <= 300 ? full : '';
	}

	function stop() {
		on = false;
		box.style.display = 'none';
		document.removeEventListener( 'mouseover', over, true );
		document.removeEventListener( 'click', click, true );
	}

	function over( e ) {
		if ( ! on || e.target === bar ) {
			return;
		}
		last = e.target;
		var r = last.getBoundingClientRect();
		box.style.display = 'block';
		box.style.left = r.left + 'px';
		box.style.top = r.top + 'px';
		box.style.width = r.width + 'px';
		box.style.height = r.height + 'px';
	}

	function click( e ) {
		if ( ! on || e.target === bar ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		var sel = selectorOf( e.target );
		if ( ! sel ) {
			return;
		}
		if ( window.opener && cfg.adminOrigin ) {
			window.opener.postMessage( { type: 'audity-pick', selector: sel, text: ( e.target.textContent || '' ).trim().slice( 0, 80 ) }, cfg.adminOrigin );
		}
		bar.textContent = ( cfg.picked || 'Picked. You can close this tab.' ) + ' ' + sel;
		stop();
	}

	document.addEventListener( 'mouseover', over, true );
	document.addEventListener( 'click', click, true );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' ) {
			stop();
			bar.remove();
		}
	} );
} )();
