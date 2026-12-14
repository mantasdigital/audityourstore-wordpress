/**
 * AuditYourStore admin screens. Everything works without this file (plain forms); it adds: waiting for the email
 * confirm and the audit without reloading, the three-dots menus with keyboard support, dismiss with Undo (a message
 * AND a "Just dismissed" row; Ctrl/Cmd+Z), answers, folds, the picture viewer, the device switch, the element
 * picker hand-over, confirm dialogs (no browser pop-ups) and a guard against leaving unsaved settings.
 */
( function () {
	'use strict';
	var A = window.audityAdmin || { words: {}, nonces: {} };
	var W = A.words || {};

	function $( sel, root ) {
		return ( root || document ).querySelector( sel );
	}
	function $$( sel, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) );
	}
	function say( text ) {
		var live = $( '#audity-live' );
		if ( live ) {
			live.textContent = '';
			window.setTimeout( function () {
				live.textContent = text;
			}, 50 );
		}
	}
	function post( action, nonce, data ) {
		var f = new FormData();
		f.append( 'action', action );
		f.append( 'nonce', nonce );
		Object.keys( data || {} ).forEach( function ( k ) {
			f.append( k, data[ k ] );
		} );
		return fetch( A.ajax, { method: 'POST', credentials: 'same-origin', body: f } ).then( function ( r ) {
			return r.json();
		} );
	}

	// ---- one submit per click (settle guard) -------------------------------------------------------------
	document.addEventListener( 'submit', function ( e ) {
		var b = e.target.querySelector( '[data-audity-once]' );
		if ( b && ! e.defaultPrevented ) {
			window.setTimeout( function () {
				b.disabled = true;
				b.setAttribute( 'aria-disabled', 'true' );
			}, 0 );
		}
	} );

	// ---- waiting for the email confirm / the audit ---------------------------------------------------------
	function poll( kind ) {
		var started = Date.now();
		var timer = window.setInterval( function () {
			if ( document.hidden ) {
				return;
			}
			if ( Date.now() - started > 15 * 60 * 1000 ) {
				window.clearInterval( timer );
				return;
			}
			var req = kind === 'connect' ? post( 'audity_poll_connect', A.nonces.poll ) : post( 'audity_audit_status', A.nonces.audit );
			req.then( function ( r ) {
				if ( ! r || ! r.success ) {
					return;
				}
				var s = r.data.status;
				if ( ( kind === 'connect' && ( s === 'connected' || s === 'expired' ) ) || ( kind === 'audit' && ( s === 'done' || s === 'failed' || s === 'none' ) ) ) {
					window.clearInterval( timer );
					window.location.reload();
				} else if ( kind === 'audit' && r.data.stage ) {
					var order = [ 'opening', 'checking', 'writing' ];
					var now = order.indexOf( r.data.stage );
					$$( '.audity-stages li' ).forEach( function ( li, i ) {
						li.className = i < now ? 'is-done' : i === now ? 'is-now' : 'is-todo';
					} );
				}
			} ).catch( function () {} );
		}, kind === 'connect' ? 5000 : 6000 );
	}
	if ( $( '[data-audity-poll="connect"]' ) ) {
		poll( 'connect' );
	}
	if ( $( '[data-audity-poll="audit"]' ) ) {
		poll( 'audit' );
	}

	// ---- three-dots menus ------------------------------------------------------------------------------------
	var openMenu = null;
	function closeMenu( focusBtn ) {
		if ( ! openMenu ) {
			return;
		}
		var btn = openMenu.btn;
		openMenu.menu.hidden = true;
		openMenu.menu.classList.remove( 'is-up' );
		btn.setAttribute( 'aria-expanded', 'false' );
		openMenu = null;
		if ( focusBtn ) {
			btn.focus();
		}
	}
	function items( menu ) {
		return $$( '[role="menuitem"]', menu );
	}
	function openFor( btn, focusLast ) {
		closeMenu( false );
		var menu = document.getElementById( btn.getAttribute( 'aria-controls' ) );
		if ( ! menu ) {
			return;
		}
		menu.hidden = false;
		btn.setAttribute( 'aria-expanded', 'true' );
		var r = menu.getBoundingClientRect();
		if ( r.bottom > window.innerHeight - 8 ) {
			menu.classList.add( 'is-up' );
		}
		openMenu = { btn: btn, menu: menu };
		var list = items( menu );
		if ( list.length ) {
			list[ focusLast ? list.length - 1 : 0 ].focus();
		}
	}
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.audity-dots-btn' );
		if ( btn ) {
			e.preventDefault();
			if ( openMenu && openMenu.btn === btn ) {
				closeMenu( true );
			} else {
				openFor( btn, false );
			}
			return;
		}
		if ( openMenu && ! e.target.closest( '.audity-menu' ) ) {
			closeMenu( false );
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		var btn = e.target.closest && e.target.closest( '.audity-dots-btn' );
		if ( btn && ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) ) {
			e.preventDefault();
			openFor( btn, e.key === 'ArrowUp' );
			return;
		}
		if ( ! openMenu ) {
			return;
		}
		var list = items( openMenu.menu );
		var i = list.indexOf( document.activeElement );
		if ( e.key === 'Escape' ) {
			e.preventDefault();
			closeMenu( true );
		} else if ( e.key === 'ArrowDown' ) {
			e.preventDefault();
			list[ ( i + 1 ) % list.length ].focus();
		} else if ( e.key === 'ArrowUp' ) {
			e.preventDefault();
			list[ ( i - 1 + list.length ) % list.length ].focus();
		} else if ( e.key === 'Home' ) {
			e.preventDefault();
			list[ 0 ].focus();
		} else if ( e.key === 'End' ) {
			e.preventDefault();
			list[ list.length - 1 ].focus();
		} else if ( e.key === 'Tab' ) {
			closeMenu( false );
		}
	} );

	// ---- point states: optimistic, rolled back on failure, Undo ------------------------------------------------
	var snack = $( '[data-audity-snack]' );
	var just = $( '[data-audity-just]' );
	var lastUndo = null;
	var snackTimer = null;
	var hover = false;

	function bucketOf( state ) {
		return state === 'dismissed' ? 'dismissed' : state === 'done' ? 'done' : 'todo';
	}
	function bump( bucket, by ) {
		$$( '[data-audity-count="' + bucket + '"]' ).forEach( function ( el ) {
			var n = parseInt( el.textContent.replace( /\D/g, '' ), 10 ) || 0;
			el.textContent = '(' + Math.max( 0, n + by ) + ')';
		} );
	}
	function rowsOf( id ) {
		return $$( '[data-audity-row]' ).filter( function ( r ) {
			return r.getAttribute( 'data-audity-row' ) === id;
		} );
	}
	function showSnack( text, undo, withReasons, report, id ) {
		if ( ! snack ) {
			return;
		}
		snack.innerHTML = '';
		var p = document.createElement( 'span' );
		p.textContent = text + ' ' + ( undo ? W.keysHint || '' : '' );
		snack.appendChild( p );
		if ( undo ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'button button-small';
			b.textContent = W.undo || 'Undo';
			b.addEventListener( 'click', undo );
			snack.appendChild( b );
		}
		if ( withReasons ) {
			[ [ 'not_relevant', 'Not relevant' ], [ 'already_done', 'Already done' ], [ 'not_true', 'Not true for my store' ], [ 'other', 'Other' ] ].forEach( function ( r ) {
				var c = document.createElement( 'button' );
				c.type = 'button';
				c.className = 'button-link audity-reason';
				c.textContent = ( A.reasons || {} )[ r[ 0 ] ] || r[ 1 ];
				c.addEventListener( 'click', function () {
					post( 'audity_point', A.nonces.point, { reportKey: report, id: id, reason: r[ 0 ] } );
					say( W.answered || 'Saved.' );
					c.setAttribute( 'aria-pressed', 'true' );
				} );
				snack.appendChild( c );
			} );
		}
		snack.hidden = false;
		window.clearTimeout( snackTimer );
		var hide = function () {
			if ( hover || snack.contains( document.activeElement ) ) {
				snackTimer = window.setTimeout( hide, 2000 );
				return;
			}
			snack.hidden = true;
		};
		snackTimer = window.setTimeout( hide, 10000 );
	}
	if ( snack ) {
		snack.addEventListener( 'mouseenter', function () {
			hover = true;
		} );
		snack.addEventListener( 'mouseleave', function () {
			hover = false;
		} );
	}

	function setPoint( btn, state, was ) {
		var report = btn.getAttribute( 'data-report' );
		var id = btn.getAttribute( 'data-id' );
		var title = btn.getAttribute( 'data-title' ) || '';
		var rows = rowsOf( id );
		var list = $( '[data-audity-list]' );
		var leaves = !! list && state === 'dismissed';
		// optimistic
		rows.forEach( function ( r ) {
			if ( leaves || ( state === 'active' && was === 'dismissed' ) ) {
				r.hidden = true;
			}
			var pill = $( '[data-audity-pill]', r );
			if ( pill && ! leaves ) {
				pill.textContent = state === 'done' ? W.done.replace( /\.$/, '' ) : pill.textContent;
			}
		} );
		bump( bucketOf( was ), -1 );
		bump( bucketOf( state ), 1 );
		closeMenu( false );
		return post( 'audity_point', A.nonces.point, { reportKey: report, id: id, state: state } ).then( function ( r ) {
			if ( ! r || ! r.success ) {
				throw new Error( 'save' );
			}
			var undo = function () {
				setPoint( btn, was, state ).then( function () {
					rows.forEach( function ( row ) {
						row.hidden = false;
					} );
					if ( just ) {
						just.hidden = true;
					}
					say( W.restored );
				} );
			};
			lastUndo = undo;
			if ( state === 'dismissed' ) {
				if ( just ) {
					just.innerHTML = '';
					var t = document.createElement( 'span' );
					t.textContent = ( W.justDis || 'Just dismissed:' ) + ' "' + title + '" ';
					var u = document.createElement( 'button' );
					u.type = 'button';
					u.className = 'button button-small';
					u.textContent = W.undo || 'Undo';
					u.addEventListener( 'click', undo );
					just.appendChild( t );
					just.appendChild( u );
					just.hidden = false;
				}
				showSnack( W.dismissed, undo, true, report, id );
			} else if ( was !== 'dismissed' ) {
				showSnack( state === 'done' ? W.done : W.todo, undo, false );
				window.setTimeout( function () {
					window.location.reload();
				}, 1200 );
			} else {
				showSnack( W.restored, null, false );
				window.setTimeout( function () {
					window.location.reload();
				}, 1200 );
			}
		} ).catch( function () {
			rows.forEach( function ( row ) {
				row.hidden = false;
			} );
			bump( bucketOf( state ), -1 );
			bump( bucketOf( was ), 1 );
			showSnack( W.failed, null, false );
		} );
	}
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-audity-set]' );
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		var state = b.getAttribute( 'data-audity-set' );
		var was = b.getAttribute( 'data-was' ) || 'active';
		setPoint( b, state, was );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		var typing = /^(INPUT|TEXTAREA|SELECT)$/.test( ( document.activeElement || {} ).tagName || '' );
		if ( ! typing && lastUndo && ( e.ctrlKey || e.metaKey ) && ( e.key === 'z' || e.key === 'Z' ) ) {
			e.preventDefault();
			var u = lastUndo;
			lastUndo = null;
			u();
		}
		if ( ! typing && A.advanced && ! e.ctrlKey && ! e.metaKey && ! e.altKey ) {
			if ( e.key === 'j' || e.key === 'k' ) {
				var link = $( '[data-audity-key="' + e.key + '"]' );
				if ( link ) {
					window.location.href = link.href;
				}
			} else if ( e.key === '/' ) {
				var s = $( '[data-audity-search]' );
				if ( s ) {
					e.preventDefault();
					s.focus();
				}
			}
		}
	} );

	// ---- answers (Yes / No / Not sure) ------------------------------------------------------------------------
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-audity-answer]' );
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		var answer = b.getAttribute( 'data-audity-answer' );
		var group = b.closest( '.audity-answer' );
		$$( 'button', group ).forEach( function ( x ) {
			x.disabled = true;
		} );
		post( 'audity_point', A.nonces.point, { reportKey: b.getAttribute( 'data-report' ), id: b.getAttribute( 'data-id' ), answer: answer } ).then( function ( r ) {
			if ( ! r || ! r.success ) {
				throw new Error( 'save' );
			}
			var p = document.createElement( 'p' );
			p.className = 'description';
			p.textContent = W.answered;
			group.replaceWith( p );
			say( W.answered );
		} ).catch( function () {
			$$( 'button', group ).forEach( function ( x ) {
				x.disabled = false;
			} );
			say( W.failed );
		} );
	} );

	// ---- folds (category groups) --------------------------------------------------------------------------------
	document.addEventListener( 'click', function ( e ) {
		var t = e.target.closest( '.audity-group-toggle' );
		if ( ! t ) {
			return;
		}
		var open = t.getAttribute( 'aria-expanded' ) === 'true';
		t.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
		var list = document.getElementById( t.getAttribute( 'aria-controls' ) );
		if ( list ) {
			list.hidden = open;
		}
	} );

	// ---- dialogs: picture viewer and confirm (focus kept inside, Esc closes, focus returns) -----------------------
	function dialog( content, label, onClose ) {
		var back = document.createElement( 'div' );
		back.className = 'audity-modal-back';
		var box = document.createElement( 'div' );
		box.className = 'audity-modal';
		box.setAttribute( 'role', 'dialog' );
		box.setAttribute( 'aria-modal', 'true' );
		box.setAttribute( 'aria-label', label );
		box.appendChild( content );
		back.appendChild( box );
		document.body.appendChild( back );
		var before = document.activeElement;
		function close( result ) {
			back.remove();
			document.removeEventListener( 'keydown', keys, true );
			if ( before && before.focus ) {
				before.focus();
			}
			if ( onClose ) {
				onClose( result );
			}
		}
		function keys( e ) {
			if ( e.key === 'Escape' ) {
				e.preventDefault();
				close( false );
			} else if ( e.key === 'Tab' ) {
				var f = $$( 'button, a[href], input:not([type="hidden"]), select', box );
				if ( ! f.length ) {
					return;
				}
				if ( e.shiftKey && document.activeElement === f[ 0 ] ) {
					e.preventDefault();
					f[ f.length - 1 ].focus();
				} else if ( ! e.shiftKey && document.activeElement === f[ f.length - 1 ] ) {
					e.preventDefault();
					f[ 0 ].focus();
				}
			}
		}
		document.addEventListener( 'keydown', keys, true );
		back.addEventListener( 'click', function ( e ) {
			if ( e.target === back ) {
				close( false );
			}
		} );
		return { box: box, close: close };
	}
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-audity-lightbox]' );
		if ( ! b ) {
			return;
		}
		var img = $( 'img', b );
		var wrap = document.createElement( 'div' );
		var close = document.createElement( 'button' );
		close.type = 'button';
		close.className = 'button audity-modal-close';
		close.textContent = '×';
		close.setAttribute( 'aria-label', W.close || 'Close' );
		var big = document.createElement( 'img' );
		big.src = img.src;
		big.alt = img.alt;
		wrap.appendChild( close );
		wrap.appendChild( big );
		var d = dialog( wrap, img.alt );
		close.addEventListener( 'click', function () {
			d.close( false );
		} );
		close.focus();
	} );
	document.addEventListener( 'submit', function ( e ) {
		var form = e.target.closest( '[data-audity-confirm]' );
		if ( ! form || form.getAttribute( 'data-confirmed' ) === '1' ) {
			return;
		}
		e.preventDefault();
		var wrap = document.createElement( 'div' );
		var p = document.createElement( 'p' );
		p.textContent = form.getAttribute( 'data-audity-confirm' );
		var cancel = document.createElement( 'button' );
		cancel.type = 'button';
		cancel.className = 'button button-primary';
		cancel.textContent = W.cancel || 'Cancel';
		var ok = document.createElement( 'button' );
		ok.type = 'button';
		ok.className = 'button audity-danger';
		ok.textContent = ( form.querySelector( 'button[type="submit"]' ) || {} ).textContent || 'OK';
		var row = document.createElement( 'p' );
		row.className = 'audity-row';
		row.appendChild( cancel );
		row.appendChild( ok );
		wrap.appendChild( p );
		wrap.appendChild( row );
		var d = dialog( wrap, p.textContent, function ( yes ) {
			if ( yes ) {
				form.setAttribute( 'data-confirmed', '1' );
				form.submit();
			}
		} );
		cancel.addEventListener( 'click', function () {
			d.close( false );
		} );
		ok.addEventListener( 'click', function () {
			d.close( true );
		} );
		cancel.focus();
	} );

	// ---- "your test has a winner": the first card opens as a pop-up once per visit; closed, it stays on the page ----
	$$( '[data-audity-win]' ).some( function ( card ) {
		var key = 'audity_win_' + card.getAttribute( 'data-audity-win' );
		try {
			if ( window.sessionStorage.getItem( key ) ) {
				return false;
			}
			window.sessionStorage.setItem( key, '1' );
		} catch ( err ) {
			return true;
		}
		var inner = $( '.audity-win-in', card );
		var close = document.createElement( 'button' );
		close.type = 'button';
		close.className = 'button audity-modal-close';
		close.textContent = '×';
		close.setAttribute( 'aria-label', W.close || 'Close' );
		inner.insertBefore( close, inner.firstChild );
		var d = dialog( inner, card.getAttribute( 'aria-label' ), function () {
			close.remove();
			card.appendChild( inner );
		} );
		d.box.classList.add( 'audity-wrap', 'audity-win' );
		close.addEventListener( 'click', function () {
			d.close( false );
		} );
		close.focus();
		return true;
	} );

	// ---- device switch (approvals) ------------------------------------------------------------------------------
	$$( '[data-audity-device] [data-device]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var dev = b.getAttribute( 'data-device' );
			$$( '[data-audity-device] [data-device]' ).forEach( function ( x ) {
				x.setAttribute( 'aria-pressed', x === b ? 'true' : 'false' );
			} );
			$$( '[data-device-panel]' ).forEach( function ( p ) {
				p.hidden = p.getAttribute( 'data-device-panel' ) !== dev;
			} );
		} );
	} );

	// ---- test editor: show the fields that matter, and the picker hand-over ----------------------------------------
	var editor = $( '[data-audity-editor]' );
	if ( editor ) {
		var sync = function () {
			var change = ( $( 'input[name="change"]:checked', editor ) || {} ).value;
			var goal = ( $( 'input[name="goal"]:checked', editor ) || {} ).value;
			$$( '[data-audity-show]', editor ).forEach( function ( el ) {
				el.hidden = el.getAttribute( 'data-audity-show' ).split( ' ' ).indexOf( change ) < 0;
			} );
			$$( '[data-audity-show-goal]', editor ).forEach( function ( el ) {
				el.hidden = el.getAttribute( 'data-audity-show-goal' ).split( ' ' ).indexOf( goal ) < 0;
			} );
		};
		editor.addEventListener( 'change', sync );
		sync();
		var target = null;
		$$( '[data-audity-pick]', editor ).forEach( function ( a ) {
			a.addEventListener( 'click', function () {
				target = a.getAttribute( 'data-audity-pick' );
			} );
		} );
		window.addEventListener( 'message', function ( e ) {
			var host = '';
			try {
				host = new URL( e.origin ).hostname;
			} catch ( err ) {
				return;
			}
			if ( e.origin !== window.location.origin && host !== A.siteHost ) {
				return;
			}
			if ( ! e.data || e.data.type !== 'audity-pick' || typeof e.data.selector !== 'string' || e.data.selector.length > 300 ) {
				return;
			}
			var field = editor.querySelector( '[name="' + ( target === 'goal_value' ? 'goal_value' : 'selector' ) + '"]' );
			if ( field ) {
				field.value = e.data.selector;
				field.focus();
				say( ( W.picked || 'Picked from your page' ) + ': ' + ( e.data.text || e.data.selector ) );
			}
		} );
	}

	// ---- unsaved settings ---------------------------------------------------------------------------------------------
	$$( '[data-audity-leave-guard]' ).forEach( function ( form ) {
		var dirty = false;
		form.addEventListener( 'change', function () {
			dirty = true;
		} );
		form.addEventListener( 'submit', function () {
			dirty = false;
		} );
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
	} );

	// ---- our notices: remember a dismiss ----------------------------------------------------------------------------
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.notice[data-audity-notice] .notice-dismiss' );
		if ( b ) {
			post( 'audity_dismiss_notice', A.nonces.notice, { notice: b.closest( '.notice' ).getAttribute( 'data-audity-notice' ) } );
		}
	} );

	// ---- Done for you: the live price bar ---------------------------------------------------------------------------
	// The prices come from the service (data-tiers on the bar, read from AuditYourStore); this file holds none.
	// "3 points selected · Done for you: <the tier price> · Nothing goes live until you approve." The button opens our pick page
	// with the ticked points (a new tab); paying and approving happen there, signed in.
	function aiBarJson( el, name, fallback ) {
		try {
			return JSON.parse( el.getAttribute( name ) || '' ) || fallback;
		} catch ( err ) {
			return fallback;
		}
	}
	function aiBarTier( tiers, n ) {
		for ( var i = 0; i < tiers.length; i++ ) {
			if ( n <= tiers[ i ].maxPoints ) {
				return tiers[ i ];
			}
		}
		return null;
	}
	function aiBarUpdate() {
		var bar = $( '[data-audity-aibar]' );
		if ( ! bar ) {
			return;
		}
		var tiers = aiBarJson( bar, 'data-tiers', [] );
		var w = aiBarJson( bar, 'data-words', {} );
		var max = parseInt( bar.getAttribute( 'data-max' ) || '0', 10 );
		var seen = {};
		var ids = [];
		$$( 'input[data-audity-pick]:checked' ).forEach( function ( c ) {
			if ( ! seen[ c.value ] ) {
				seen[ c.value ] = true;
				ids.push( c.value );
			}
		} );
		var n = ids.length;
		var tier = n ? aiBarTier( tiers, n ) : null;
		var line;
		if ( ! n ) {
			line = w.none || '';
		} else if ( ( max && n > max ) || ! tier ) {
			line = ( 1 === n ? w.one : ( w.many || '' ).replace( '%d', String( n ) ) ) + ' · ' + ( w.over || '' ).replace( '%d', String( max ) );
		} else {
			line = ( 1 === n ? w.one : ( w.many || '' ).replace( '%d', String( n ) ) ) + ' · ' + ( w.price || '' ).replace( '%s', tier.price ) + ' · ' + ( w.live || '' );
		}
		var lineEl = $( '[data-audity-aibar-line]', bar );
		if ( lineEl && lineEl.textContent !== line ) {
			lineEl.textContent = line;
		}
		// What the tier includes, and the next tier once the selection fills this one (the service's words).
		var fits = n > 0 && !! tier && ! ( max && n > max );
		var inc = $( '[data-audity-aibar-includes]', bar );
		if ( inc ) {
			inc.textContent = fits && tier.includes ? tier.includes : '';
			inc.hidden = ! inc.textContent;
		}
		var nx = $( '[data-audity-aibar-next]', bar );
		if ( nx ) {
			nx.textContent = fits && tier.next && n >= tier.maxPoints ? tier.next : '';
			nx.hidden = ! nx.textContent;
		}
		var go = $( '[data-audity-aibar-go]', bar );
		var label = $( '[data-audity-aibar-label]', bar );
		var ok = n > 0 && !! tier && ! ( max && n > max );
		if ( label ) {
			label.textContent = 1 === n ? ( w.doIt || '' ) : ( w.doThese || '' );
		}
		if ( go ) {
			go.setAttribute( 'aria-disabled', ok ? 'false' : 'true' );
			go.classList.toggle( 'disabled', ! ok );
			go.setAttribute( 'href', bar.getAttribute( 'data-pick' ) + ( ok ? '?points=' + encodeURIComponent( ids.join( ',' ) ) : '' ) );
		}
		bar.classList.toggle( 'is-active', n > 0 );
	}
	document.addEventListener( 'change', function ( e ) {
		if ( e.target && e.target.matches && e.target.matches( 'input[data-audity-pick]' ) ) {
			// The same point can show twice (Do these 3 first + the list): keep both boxes alike.
			$$( 'input[data-audity-pick]' ).forEach( function ( c ) {
				if ( c !== e.target && c.value === e.target.value ) {
					c.checked = e.target.checked;
				}
			} );
			aiBarUpdate();
		}
	} );
	document.addEventListener( 'click', function ( e ) {
		var go = e.target.closest && e.target.closest( '[data-audity-aibar-go]' );
		if ( go && 'true' === go.getAttribute( 'aria-disabled' ) ) {
			e.preventDefault();
		}
	} );
	aiBarUpdate();

	// ---- usage data (only after Connect, only while "Send usage data" is on) ---------------------------------------
	// The NAME of the button, kept on this site (admin-ajax); the plugin sends the list at most once a minute.
	function usageTarget( el ) {
		var t = el.closest( '[data-audity-track]' );
		if ( t ) {
			return t.getAttribute( 'data-audity-track' );
		}
		if ( el.closest( '[data-audity-ai-one]' ) ) {
			return 'ai_setup_one';
		}
		if ( el.closest( '[data-audity-aibar-go]' ) ) {
			return 'ai_setup_open';
		}
		if ( el.closest( 'a[data-audity-pick]' ) ) {
			return 'element_pick';
		}
		if ( el.closest( '[data-device]' ) ) {
			return 'device';
		}
		return '';
	}
	if ( A.usage && A.nonces && A.nonces.usage ) {
		document.addEventListener( 'click', function ( e ) {
			var t = e.target && e.target.closest ? usageTarget( e.target ) : '';
			if ( t && /^[a-z0-9_]{1,40}$/.test( t ) ) {
				post( 'audity_usage', A.nonces.usage, { target: t } ).catch( function () {} );
			}
		} );
	}
} )();
