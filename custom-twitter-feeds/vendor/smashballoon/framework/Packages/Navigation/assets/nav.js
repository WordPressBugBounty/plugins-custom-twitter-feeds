/* Shared Smash Balloon nav: tab overflow, dialogs, platforms, Support page, pointer. */
( function ( $ ) {
	var cfg = window.sb_nav || {};
	var t = cfg.i18n || {};
	var speak = function ( msg ) {
		if ( window.wp && wp.a11y ) {
			wp.a11y.speak( msg, 'polite' );
		}
	};
	// A failed Support tool action: announced, and shown under the tool, as the modal shows a failed add.
	var oops = function ( near, msg ) {
		speak( msg );
		var row = near.closest( '.sbn-tb-row' ) || near.parentNode;
		var err = row.querySelector( '.sbn-pl-err' ) || row.appendChild( document.createElement( 'p' ) );
		err.className = 'sbn-pl-err';
		err.textContent = msg;
	};
	var fmt = function ( s, v ) {
		return String( s ).replace( /%[sd]/, v );
	};
	var esc = function ( s ) {
		return String( s ).replace( /[&<>"]/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ c ];
		} );
	};
	// Layout size, not the painted one: a modal opening scales its content (.95 to 1).
	var box = function ( el, side ) {
		var cs = window.getComputedStyle( el );
		var ends = 'width' === side ? [ 'Left', 'Right' ] : [ 'Top', 'Bottom' ];
		return parseFloat( cs[ side ] ) + ( 'border-box' === cs.boxSizing ? 0 : ends.reduce( function ( sum, e ) {
			return sum + parseFloat( cs[ 'padding' + e ] ) + parseFloat( cs[ 'border' + e + 'Width' ] );
		}, 0 ) );
	};
	// A button whose words change while it works ("Installing...", "Copied") is sized once, on its first layout
	// (before paint), for the widest of its states: it never resizes and its neighbours never move.
	var hold = function ( btn, states ) {
		var ro = new ResizeObserver( function () {
			if ( ! btn.offsetWidth ) {
				return; // hidden (a closed modal): measured when it shows
			}
			ro.disconnect();
			var w = 0;
			var h = 0;
			[ btn.innerHTML ].concat( states ).forEach( function ( html ) {
				var c = btn.cloneNode( false );
				c.removeAttribute( 'id' );
				c.style.cssText = 'position:absolute;visibility:hidden;width:auto;min-width:0;white-space:nowrap';
				c.innerHTML = html;
				btn.after( c );
				w = Math.max( w, box( c, 'width' ) );
				h = Math.max( h, box( c, 'height' ) );
				c.remove();
			} );
			btn.style.minWidth = Math.ceil( w ) + 'px';
			btn.style.minHeight = Math.ceil( h ) + 'px';
			btn.style.justifyContent = 'center';
		} );
		ro.observe( btn );
	};
	// A button at work: a focused one stays focusable (aria-disabled), so focus never drops to the page, and its clicks
	// are ignored while aria-busy; an unfocused one is simply disabled.
	var busy = function ( btn, on ) {
		if ( on ) {
			btn.sbFocus = document.activeElement === btn;
		}
		if ( on && btn.sbFocus ) {
			btn.setAttribute( 'aria-disabled', 'true' );
		} else {
			btn.disabled = on;
			btn.removeAttribute( 'aria-disabled' );
		}
		if ( on ) {
			btn.setAttribute( 'aria-busy', 'true' );
		} else {
			btn.removeAttribute( 'aria-busy' );
		}
	};
	var working = function ( btn ) {
		return 'true' === btn.getAttribute( 'aria-busy' );
	};
	var SPIN = '<span class="sbn-pl-spinner" aria-hidden="true"></span>';
	var DONE = '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M13.5 4.5 6.2 12 2.5 8.3" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>';

	/* ---------- one-time pointer: no focus steal, announced once, Esc closes ---------- */
	// The standard WordPress pointer beside the menu, its top level with the Social Feeds link. Anchored to the link, not its li:
	// on a Social Feeds screen the li also holds the open submenu, which centred the pointer on "Instagram". With the menu
	// folded or hidden (narrow screens) it stays closed.
	var $item = cfg.pointer && $.fn.pointer ? $( '#toplevel_page_sb-social-feeds > a' ) : null;
	if ( $item && $item.is( ':visible' ) && ! $( document.body ).hasClass( 'folded' ) && ! window.matchMedia( '(max-width: 960px)' ).matches ) {
		$item.pointer( {
			content: '<h3>' + esc( cfg.pointer.title ) + '</h3><p>' + esc( cfg.pointer.text ) + '</p>',
			position: { edge: 'left', align: 'top' }
		} ).pointer( 'open' );
		// After wp.a11y has added its live regions, or the message is lost.
		wp.domReady( function () {
			speak( cfg.pointer.title + '. ' + cfg.pointer.text );
		} );
		$( document ).one( 'keydown.sbnpointer', function ( e ) {
			if ( 'Escape' === e.key ) {
				$item.pointer( 'close' );
			}
		} );
	}

	/* ---------- tab bar: tabs that do not fit move into More ---------- */
	var header = document.querySelector( '.sbn-header:not(.sbn-brand-only)' );
	if ( header ) {
		var tabBox = header.querySelector( '.sbn-tabs' );
		var more = header.querySelector( '.sbn-more' );
		var menu = header.querySelector( '.sbn-more-menu' );
		var moreBtn = more.querySelector( 'button' );
		var tabs = [].slice.call( tabBox.querySelectorAll( 'a[data-tab]' ) );
		var probe = document.createElement( 'div' );
		probe.style.cssText = 'position:absolute;top:-99px;width:50px;height:50px;overflow:scroll';
		document.body.appendChild( probe );
		var gutter = probe.offsetWidth - probe.clientWidth; // classic scrollbar width, 0 with overlay scrollbars
		probe.remove();
		// Measure everything in one pass, then write: no reflow per tab.
		var layout = function () {
			tabs.forEach( function ( a ) {
				a.hidden = false;
			} );
			menu.innerHTML = '';
			header.classList.add( 'sbn-overflowing' );
			// Fractional widths: rounded ones can add up to a row that overflows by a pixel.
			var widths = tabs.map( function ( a ) {
				return a.getBoundingClientRect().width;
			} );
			// Keep room for a page scrollbar that is not there yet: a page that grows tall later narrows
			// the box by exactly that, so the row stays as it was folded. Capped at the scrollbar width: on a
			// phone innerWidth - clientWidth is how far the page is zoomed out, not a scrollbar.
			var room = tabBox.getBoundingClientRect().width - gutter + Math.min( gutter, window.innerWidth - document.documentElement.clientWidth );
			var fit = tabs.length;
			var used = widths.reduce( function ( a, b ) {
				return a + b;
			}, 0 );
			if ( used > room ) {
				// More measured bold, as it shows once it holds the active tab: measured plain, the next
				// layout saw it wider and folded one more tab (a frame of the wider row, then the shift).
				moreBtn.classList.add( 'sbn-holds-active' );
				room -= more.getBoundingClientRect().width;
				for ( fit = 1, used = widths[ 0 ]; fit < tabs.length && used + widths[ fit ] <= room; fit++ ) {
					used += widths[ fit ];
				}
			}
			header.classList.toggle( 'sbn-overflowing', fit < tabs.length );
			tabs.slice( fit ).forEach( function ( a ) {
				menu.appendChild( a.cloneNode( true ) );
				a.hidden = true;
			} );
			moreBtn.classList.toggle( 'sbn-holds-active', !! menu.querySelector( '.sbn-active' ) );
			header.classList.remove( 'sbn-pending' );
		};
		var queued = 0;
		moreBtn.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			moreBtn.setAttribute( 'aria-expanded', more.classList.toggle( 'sbn-open' ) );
			// Under its button, opening rightward; leftward only when that would run past the screen.
			menu.classList.toggle( 'sbn-more-left', more.getBoundingClientRect().left + menu.offsetWidth > document.documentElement.clientWidth - 8 );
		} );
		document.addEventListener( 'click', function () {
			more.classList.remove( 'sbn-open' );
			moreBtn.setAttribute( 'aria-expanded', 'false' );
		} );
		more.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && more.classList.contains( 'sbn-open' ) ) {
				more.classList.remove( 'sbn-open' );
				moreBtn.setAttribute( 'aria-expanded', 'false' );
				moreBtn.focus();
			}
		} );
		// Watch the tab box, not the window: the header buttons shrink with a CSS transition at
		// narrow widths, so the room settles frames after the resize event.
		new ResizeObserver( function () {
			queued = queued || requestAnimationFrame( function () {
				queued = 0;
				layout();
			} );
		} ).observe( tabBox );
		// Hash-routed apps (Social Wall): the server cannot see the route.
		var hashed = tabs.some( function ( a ) {
			return -1 !== a.getAttribute( 'href' ).indexOf( '#' );
		} );
		var byHash = function () {
			// Exact route, else the tab sharing most leading segments (#/settings/x); a tie goes to the
			// later tab, so Social Wall's shared Settings tabs (#/settings/privacy, ...) mark Settings, not Customize.
			// Social Wall's Create page (#/create-feed) is no tab: none is marked, as on the released header.
			var hash = location.hash || '#/';
			var seg = function ( h ) {
				return h.replace( /\/$/, '' ).split( '/' );
			};
			var best = null;
			var score = 1;
			var page = new URLSearchParams( location.search ).get( 'page' );
			tabs.forEach( function ( a ) {
				// Only the app's own page routes by hash (Social Wall's About Us page has no route).
				if ( new URLSearchParams( a.search ).get( 'page' ) !== page ) {
					return;
				}
				var n = 0;
				var x = seg( a.hash );
				var y = seg( hash );
				while ( n < x.length && x[ n ] === y[ n ] ) {
					n++;
				}
				n = a.hash === hash ? 99 : ( n === x.length || n > 1 ? n : 0 );
				if ( n >= score && n > 1 ) {
					best = a;
					score = n;
				}
			} );
			tabs.forEach( function ( a ) {
				var on = a === best;
				a.classList.toggle( 'sbn-active', on );
				on ? a.setAttribute( 'aria-current', 'page' ) : a.removeAttribute( 'aria-current' );
			} );
		};
		var onRoute = function () {
			byHash();
			layout();
		};
		if ( hashed ) {
			// React's HashRouter moves by pushState/replaceState, which fire no hashchange.
			[ 'pushState', 'replaceState' ].forEach( function ( m ) {
				var orig = history[ m ];
				history[ m ] = function () {
					var r = orig.apply( this, arguments );
					onRoute();
					return r;
				};
			} );
			window.addEventListener( 'hashchange', onRoute );
			window.addEventListener( 'popstate', onRoute );
			byHash();
		}
		layout();
	}

	/* ---------- menus (More, Support tools): Up and Down move through the items, Home and End jump ---------- */
	document.addEventListener( 'keydown', function ( e ) {
		var step = { ArrowDown: 1, ArrowUp: -1, Home: 0, End: 0 }[ e.key ];
		var t = e.target;
		// From the open menu's button, Down enters the menu.
		var m = t.closest && ( t.closest( '.sbn-tb-menu, .sbn-more-menu' ) || ( 'ArrowDown' === e.key && 'true' === t.getAttribute( 'aria-expanded' ) && document.getElementById( t.getAttribute( 'aria-controls' ) ) ) );
		if ( undefined === step || ! m || ! m.classList.contains( 'sbn-tb-menu' ) && ! m.classList.contains( 'sbn-more-menu' ) ) {
			return;
		}
		var items = [].filter.call( m.querySelectorAll( 'a[href], button:not([disabled])' ), function ( x ) {
			return x.getClientRects().length;
		} );
		var i = items.indexOf( document.activeElement );
		e.preventDefault();
		var n = 'Home' === e.key ? 0 : 'End' === e.key ? items.length - 1 : ( i + step + items.length ) % items.length;
		if ( items[ n ] ) {
			items[ n ].focus();
		}
	} );

	/* ---------- dialogs: focus in, Tab trapped, Esc closes, focus returns ---------- */
	var openDialog = null;
	var dialog = function ( overlay, onClose ) {
		var opener = null;
		var hide = 0;
		var close = function () {
			if ( overlay.hidden || overlay.classList.contains( 'sbn-closing' ) ) {
				return;
			}
			if ( onClose && onClose() ) {
				return;
			}
			// Play the close, then hide; reopening meanwhile cancels the hide.
			var done = function () {
				clearTimeout( hide );
				overlay.removeEventListener( 'animationend', onEnd );
				if ( overlay.classList.contains( 'sbn-closing' ) ) {
					overlay.classList.remove( 'sbn-closing', 'sbn-open' );
					overlay.hidden = true;
				}
			};
			var onEnd = function ( e ) {
				if ( e.target === overlay ) {
					done();
				}
			};
			overlay.classList.add( 'sbn-closing' );
			overlay.addEventListener( 'animationend', onEnd );
			hide = setTimeout( done, 250 );
			if ( window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
				done();
			}
			document.body.style.overflow = '';
			document.body.style.paddingRight = '';
			document.body.classList.remove( 'sbn-dialog-open' );
			openDialog = null;
			if ( opener ) {
				// Narrow screens: the click that closes the dialog also shuts the mobile menu (core's document handler runs
				// after this one), hiding the opener. Pick the target once that settles; the admin bar Menu toggle leads back.
				var from = opener;
				setTimeout( function () {
					( from.getClientRects().length ? from : document.querySelector( '#wp-admin-bar-menu-toggle .ab-item' ) || from ).focus();
				} );
			}
		};
		overlay.addEventListener( 'click', function ( e ) {
			if ( e.target === overlay || e.target.closest( '[data-close]' ) ) {
				close();
			}
		} );
		// On the document, not the overlay: Activate swaps its button out, so focus
		// can drop to the body while the dialog is still open.
		document.addEventListener( 'keydown', function ( e ) {
			if ( openDialog !== overlay ) {
				return;
			}
			if ( 'Escape' === e.key ) {
				e.stopPropagation();
				close();
			}
			if ( 'Tab' !== e.key ) {
				return;
			}
			var f = [].filter.call( overlay.querySelectorAll( 'a[href], button:not([disabled]), input' ), function ( el ) {
				return el.offsetParent;
			} );
			if ( ! overlay.contains( document.activeElement ) ) {
				e.preventDefault();
				f[ 0 ].focus();
			} else if ( e.shiftKey && document.activeElement === f[ 0 ] ) {
				e.preventDefault();
				f[ f.length - 1 ].focus();
			} else if ( ! e.shiftKey && document.activeElement === f[ f.length - 1 ] ) {
				e.preventDefault();
				f[ 0 ].focus();
			}
		} );
		return function ( from, target ) {
			var consent = document.getElementById( 'sbc-consent-reprompt-overlay' );
			if ( openDialog || ( consent && ! consent.hidden ) ) {
				return; // one dialog at a time: the consent re-prompt is answered first
			}
			opener = from;
			clearTimeout( hide );
			overlay.classList.remove( 'sbn-closing' );
			overlay.hidden = false;
			overlay.classList.add( 'sbn-open' );
			// The lock takes the scrollbar away: pad its width back so the page behind does not shift.
			document.body.style.paddingRight = ( window.innerWidth - document.documentElement.clientWidth ) + 'px';
			document.body.style.overflow = 'hidden';
			document.body.classList.add( 'sbn-dialog-open' ); // hides the floating help button over the dialog
			openDialog = overlay;
			( target || overlay.querySelector( '[data-close]' ) ).focus();
		};
	};

	/* ---------- install / activate (modal and Support page) ---------- */
	var platforms = document.getElementById( 'sbn-platforms' );
	var navLinks = '#adminmenu a[href*="sb_platform="]';

	// A newly added plugin belongs with the ones already on the site. When that
	// empties "Free to add", the group goes. More Platforms stays.
	var promote = function ( row ) {
		var groups = platforms.querySelectorAll( '.sbn-pl3-group' );
		var free = groups[ 1 ];
		if ( ! free || ! free.contains( row ) ) {
			return;
		}
		var had = row.contains( document.activeElement ); // moving the row takes focus with it
		groups[ 0 ].insertBefore( row, groups[ 0 ].querySelector( '.sbn-pl3-row:has([data-state])' ) );
		if ( had ) {
			row.focus();
		}
		row.classList.add( 'sbn-just-added' );
		if ( ! free.querySelector( '.sbn-pl3-row' ) ) {
			free.remove();
		}
	};

	// A plugin just added joins the sidebar below the divider, in the design's
	// order, as the server renders it on the next load.
	var menuAdd = function ( key ) {
		var m = cfg.menu;
		var sub = document.querySelector( '#toplevel_page_sb-social-feeds .wp-submenu' );
		if ( ! m || ! m.items[ key ] || ! sub ) {
			return;
		}
		var find = function ( k ) {
			return [].filter.call( sub.querySelectorAll( 'a' ), function ( a ) {
				return a.href === m.items[ k ].link;
			} )[ 0 ];
		};
		if ( find( key ) ) {
			return;
		}
		var keys = Object.keys( m.items );
		var after = sub.querySelector( 'li:has(.sbn-support-item)' );
		keys.slice( 0, keys.indexOf( key ) ).forEach( function ( k ) {
			var a = find( k );
			if ( a && a.querySelector( '.sbn-add' ) ) {
				after = a.closest( 'li' );
			}
		} );
		if ( ! after ) {
			return;
		}
		var li = document.createElement( 'li' );
		li.innerHTML = '<a href="' + esc( m.items[ key ].link ) + '"><span class="sbn-add">' + esc( m.items[ key ].short ) + '</span></a>';
		after.parentNode.insertBefore( li, after.nextSibling );
	};

	[].forEach.call( document.querySelectorAll( '[data-state][data-target]' ), function ( btn ) {
		var states = [ SPIN + esc( 'available' === btn.dataset.state ? t.installing : t.activating ), esc( t.retry ) ];
		hold( btn, btn.closest( '.sbn-pl3-row' ) ? states : states.concat( DONE + esc( t.activated ) ) ); // a Support card ends as "Activated"
	} );
	$( document ).on( 'click', '[data-state][data-target]', function () {
		var btn = this;
		if ( working( btn ) ) {
			return;
		}
		var fresh = 'available' === btn.dataset.state;
		var name = btn.dataset.name;
		var label = btn.innerHTML;

		busy( btn, true );
		btn.innerHTML = SPIN + esc( fresh ? t.installing : t.activating );
		speak( ( fresh ? t.installing : t.activating ) + ' ' + name );

		var fail = function ( res ) {
			// wp_send_json_error( 'text' ) too, and About Us's "Plugin installed." (data.msg) when it could not activate.
			var said = res && res.data && ( 'string' === typeof res.data ? res.data : res.data.message || res.data.msg );
			var msg = 'string' === typeof said && said ? said : fmt( t.failed, name );
			busy( btn, false );
			btn.textContent = t.retry;
			speak( msg );
			// Shown too, not only announced: the reason sits under the platform's name.
			var box = btn.closest( '.sbn-pl3-row' ) ? btn.closest( '.sbn-pl3-row' ).querySelector( '.sbn-pl3-info' ) : btn.parentNode;
			var err = box.querySelector( '.sbn-pl-err' ) || box.appendChild( document.createElement( 'p' ) );
			err.className = 'sbn-pl-err';
			err.textContent = msg;
		};

		var tries = 0;
		var send = function () {
			return $.post( cfg.ajax_url, {
				action: fresh ? 'sb_nav_install_plugin' : 'sb_nav_activate_plugin',
				nonce: cfg.nonce,
				plugin: btn.dataset.target
			} );
		};
		// A plugin activated a moment ago may redirect the next admin request to
		// its welcome screen, AJAX included (Facebook Feed does). That spends its
		// one-time flag, so a single retry goes through.
		var retry = function () {
			return ++tries < 2 ? send().done( done ).fail( retry ) : fail();
		};
		var done = function ( res ) {
			if ( ! res || 'object' !== typeof res ) {
				return retry();
			}
			if ( fresh && res.success && ! res.data.is_activated && res.data.basename ) {
				// Installed but not activated: Retry activates it, not install again (as About Us does), and still moves the row when it works.
				btn.dataset.state = 'inactive';
				btn.dataset.target = res.data.basename;
				btn.dataset.installed = '1';
			}
			if ( ! res.success || ( fresh && ! res.data.is_activated ) ) {
				return fail( res );
			}
			btn.removeAttribute( 'aria-busy' );
			$( btn.closest( '.sbn-pl3-row' ) || btn.parentNode ).find( '.sbn-pl-err' ).remove();
			speak( fmt( t.added, name ) );
			menuAdd( btn.closest( '[data-platform]' ).dataset.platform );
			var row = btn.closest( '.sbn-pl3-row' );
			if ( row ) {
				var slot = row.querySelector( '.sbn-pl3-end' );
				var had = document.activeElement === btn;
				slot.innerHTML = slot.querySelector( '.sbn-flow-done' ).innerHTML;
				if ( had ) {
					// The button is gone: focus stays in the modal, on its row.
					row.tabIndex = -1;
					row.focus();
				}
				if ( fresh || btn.dataset.installed ) {
					setTimeout( promote, 350, row );
				}
				return;
			}
			// Support page card: becomes the receded "Activated" button (still focused if it was), and its line the active copy.
			var sub = btn.closest( 'li' ).querySelector( '.sbn-sub[data-done]' );
			if ( sub ) {
				sub.textContent = sub.dataset.done;
			}
			btn.removeAttribute( 'data-state' );
			btn.classList.add( 'sbn-is-done' );
			btn.innerHTML = DONE + esc( t.activated );
		};
		send().done( done ).fail( retry );
	} );

	if ( platforms ) {
		var openPlatforms = dialog( platforms );
		// More Platforms opens the modal on its close button.
		$( document ).on( 'click', navLinks, function ( e ) {
			var key = this.href.split( 'sb_platform=' )[ 1 ];
			var btn = platforms.querySelector( '[data-platform="' + key + '"] [data-state]' );
			e.preventDefault();
			openPlatforms( this, btn );
			if ( btn ) {
				btn.scrollIntoView( { block: 'nearest' } );
			}
		} );
	}

	/* ---------- Unified Support ---------- */
	var s = cfg.support;
	if ( ! s ) {
		return;
	}
	var st = s.i18n;

	// Doc search over the bundled index: no request leaves the site.
	var q = document.getElementById( 'sbn-q' );
	var results = document.getElementById( 'sbn-results' );
	var count = document.getElementById( 'sbn-results-count' );
	var chips = [].slice.call( document.querySelectorAll( '.sbn-ub-topics [data-q]' ) );
	// The pressed topic chip (aria-pressed, one at a time) and where its list opens: under the chip row, so every
	// other chip stays in sight and clickable. A typed search opens under the field, as the design.
	var press = function ( chip ) {
		chips.forEach( function ( c ) {
			c.setAttribute( 'aria-pressed', c === chip ? 'true' : 'false' );
		} );
		results.style.top = chip ? ( chip.parentNode.getBoundingClientRect().bottom - results.parentNode.getBoundingClientRect().top + 6 ) + 'px' : '';
	};
	// British and US spellings find each other ("licence" finds License docs): both sides fold to the US form.
	var UK = [ [ /licenc/g, 'licens' ], [ /(col|fav|behavi|hon|harb|neighb)our/g, '$1or' ], [ /(custom|optim|organ|author|recogn|real|minim|maxim|personal|initial|normal|priorit|summar|standard|util|synchron|visual|categor|apolog)is/g, '$1iz' ], [ /analys/g, 'analyz' ], [ /cancell/g, 'cancel' ], [ /(cent|met|lit|fib)re/g, '$1er' ], [ /(catalog|dialog)ue/g, '$1' ], [ /grey/g, 'gray' ] ];
	var fold = function ( str ) {
		return UK.reduce( function ( v, r ) {
			return v.replace( r[ 0 ], r[ 1 ] );
		}, String( str ).toLowerCase() );
	};
	// `shown`: what the field reads (a chip's label), for the footer link; `term` may be the chip's wider word list.
	var search = function ( term, shown ) {
		var words = fold( term ).split( /\s+/ ).filter( Boolean );
		shown = ( shown || term ).trim();
		if ( ! words.length ) {
			results.classList.remove( 'sbn-open' );
			q.setAttribute( 'aria-expanded', 'false' );
			results.innerHTML = count.textContent = '';
			return;
		}
		var hits = s.docs.filter( function ( d ) {
			return words.some( function ( w ) {
				return -1 !== fold( d[ 0 ] ).indexOf( w );
			} );
		} ).slice( 0, 8 );
		// The page's own docs first, then the full doc search on smashballoon.com (also what Enter opens).
		results.innerHTML = ( hits.length ? hits.map( function ( d ) {
			return '<a role="option" href="' + esc( d[ 1 ] ) + '" target="_blank" rel="noopener"><img src="' + esc( d[ 2 ] ) + '" alt="">' + esc( d[ 0 ] ) + '</a>';
		} ).join( '' ) : '<div class="sbn-empty">' + esc( st.none ) + '</div>' )
			+ '<a role="option" class="sbn-all" href="' + esc( s.find + encodeURIComponent( shown ) ) + '" target="_blank" rel="noopener">' + esc( fmt( st.all, shown ) ) + '<span class="screen-reader-text"> ' + esc( st.newtab ) + '</span></a>';
		results.classList.add( 'sbn-open' );
		q.setAttribute( 'aria-expanded', 'true' );
		count.textContent = 1 === hits.length ? st.result : hits.length ? fmt( st.results, hits.length ) : st.none;
	};
	q.addEventListener( 'input', function () {
		press( null );
		search( q.value );
	} );
	var close = function () {
		results.classList.remove( 'sbn-open' );
		q.setAttribute( 'aria-expanded', 'false' );
		press( null );
	};
	// Listbox keys: ArrowDown from the field enters the results, Up and Down move through them, Up from the first
	// and Escape return to the field. Each result stays a link, so Enter opens it.
	results.addEventListener( 'keydown', function ( e ) {
		var opts = [].slice.call( results.querySelectorAll( '[role=option]' ) );
		var i = opts.indexOf( document.activeElement );
		if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
			e.preventDefault();
			var n = i + ( 'ArrowDown' === e.key ? 1 : -1 );
			( n < 0 ? q : opts[ Math.min( n, opts.length - 1 ) ] ).focus();
		} else if ( 'Escape' === e.key ) {
			close();
			q.focus();
		}
	} );
	// Focus moving out of the search and its results (Tab on to the chips) closes the list, so it never covers them. A
	// chip's list sits under the chips: focus on a chip leaves it to that chip's click (another topic, or off).
	// No target (a click on a link Safari does not focus, the window losing focus): left to the click handlers.
	results.parentNode.addEventListener( 'focusout', function ( e ) {
		var toChip = e.relatedTarget && chips.indexOf( e.relatedTarget ) > -1 && results.style.top;
		if ( e.relatedTarget && ! results.parentNode.contains( e.relatedTarget ) && ! toChip ) {
			close();
		}
	} );
	q.addEventListener( 'keydown', function ( e ) {
		if ( 'ArrowDown' === e.key && results.classList.contains( 'sbn-open' ) && results.querySelector( '[role=option]' ) ) {
			e.preventDefault();
			results.querySelector( '[role=option]' ).focus();
		}
		if ( 'Escape' === e.key ) {
			q.value = '';
			search( '' );
		}
		if ( 'Enter' === e.key && q.value.trim() ) {
			e.preventDefault();
			window.open( s.find + encodeURIComponent( q.value.trim() ), '_blank', 'noopener' );
		}
	} );
	$( '.sbn-ub-topics [data-q]' ).on( 'click', function () {
		if ( 'true' === this.getAttribute( 'aria-pressed' ) ) { // pressed again: the topic is turned off
			q.value = '';
			search( '' );
			return press( null );
		}
		q.value = this.textContent;
		search( this.dataset.q, this.textContent );
		press( this );
		q.focus();
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target.closest( '.sbn-ub-searchwrap, .sbn-ub-topics' ) ) {
			close();
		}
	} );

	// Menus: disclosure buttons, one open at a time, Esc closes and returns focus.
	var closeMenus = function () {
		$( '.sbn-tb-menu.sbn-open' ).removeClass( 'sbn-open' ).each( function () {
			$( '[aria-controls="' + this.id + '"]' ).attr( 'aria-expanded', 'false' );
		} );
	};
	$( document ).on( 'click', '.sbn-tb-drop > button', function () {
		var m = document.getElementById( this.getAttribute( 'aria-controls' ) );
		if ( ! m ) {
			return; // Create while it works: no menu
		}
		var open = ! m.classList.contains( 'sbn-open' );
		closeMenus();
		m.classList.toggle( 'sbn-open', open );
		this.setAttribute( 'aria-expanded', open );
		if ( open && m.querySelector( 'button:not([disabled])' ) ) {
			m.querySelector( 'button:not([disabled])' ).focus();
		}
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target.closest( '.sbn-tb-drop' ) ) {
			closeMenus();
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		var m = document.querySelector( '.sbn-tb-menu.sbn-open' );
		if ( 'Escape' === e.key && m && ! openDialog ) {
			closeMenus();
			document.querySelector( '[aria-controls="' + m.id + '"]' ).focus();
		}
	} );
	var pick = function ( keys, attr, extra ) {
		return keys.map( function ( k ) {
			var p = s.tools[ k ];
			var off = extra && extra( k );
			return '<button type="button" ' + attr + '="' + k + '"' + ( off ? ' disabled' : '' ) + '><img src="' + esc( p.icon ) + '" alt=""' + ( off ? ' data-off' : '' ) + '><span class="sbn-m-nm">' + esc( p.name ) + '</span>' + ( off ? '<span class="sbn-m-tag">' + esc( st.linkon ) + '</span>' : '' ) + '</button>';
		} ).join( '' );
	};
	var flash = function ( btn, word ) {
		var label = btn.querySelector( 'span' );
		// The resting label, kept from the first flash: a second one inside the window would save the flashed word.
		var was = label.dataset.rest || ( label.dataset.rest = label.textContent );
		label.textContent = word;
		clearTimeout( label.sbFlash );
		label.sbFlash = setTimeout( function () {
			label.textContent = was;
		}, 1400 );
	};
	// Copies text, or a promise of it (System Info, built server side after the click). Browsers take a clipboard
	// write only inside the click (Safari, Firefox) or within about 5 s of it (Chrome), so the write starts here, at
	// once: ClipboardItem holds the promise and fills in when the report arrives. Missing or refused: writeText,
	// then the old textarea copy; all failing, the text in a dialog to copy by hand (never silent). Resolves true
	// once copied, false when the dialog showed; rejects only when the text itself failed (the caller says so).
	var legacy = function ( text ) {
		var was = document.activeElement; // select() takes focus: give it back
		var ta = document.createElement( 'textarea' );
		ta.value = text;
		document.body.appendChild( ta );
		ta.select();
		var ok = false;
		try {
			ok = document.execCommand( 'copy' );
		} catch ( e ) {}
		ta.remove();
		if ( was && was.focus ) {
			was.focus();
		}
		return ok;
	};
	var copy = function ( text, btn ) {
		var get = Promise.resolve( text );
		var secure = navigator.clipboard && window.isSecureContext;
		var byHand = function ( str ) {
			flash( btn, st.copyfail );
			speak( st.nocopy );
			ask( st.nocopy, st.close, str );
			return false;
		};
		var rest = function () {
			return get.then( function ( str ) {
				return secure ? navigator.clipboard.writeText( str ).then( function () {
					return true;
				}, function () {
					return legacy( str ) || byHand( str );
				} ) : legacy( str ) || byHand( str );
			} );
		};
		if ( 'string' === typeof text && ! secure ) {
			return Promise.resolve( legacy( text ) || byHand( text ) ); // in the click itself: Safari takes it no later
		}
		if ( secure && window.ClipboardItem && navigator.clipboard.write ) {
			return navigator.clipboard.write( [ new ClipboardItem( { 'text/plain': get.then( function ( str ) {
				return new Blob( [ str ], { type: 'text/plain' } );
			} ) } ) ] ).then( function () {
				return true;
			}, rest );
		}
		return rest();
	};
	var keys = Object.keys( s.tools );

	// System Info: the plugin's own report, built server side by its class.
	var sysMenu = document.getElementById( 'sbn-sys-menu' );
	var sysBtn = document.querySelector( '[aria-controls="sbn-sys-menu"]' );
	sysMenu.innerHTML = pick( keys.filter( function ( k ) {
		return s.tools[ k ].info;
	} ), 'data-sys' );
	sysBtn.disabled = ! sysMenu.innerHTML;
	if ( ! s.admin ) {
		// The report is admins only (SupportPage::system_info()): say so beside the disabled button.
		var sysNote = sysBtn.closest( '.sbn-tb-row' ).querySelector( '.sbn-tb-sub' );
		sysNote.id = 'sbn-sys-note';
		sysNote.appendChild( document.createTextNode( ' ' + st.adminsonly + '.' ) );
		sysBtn.title = st.adminsonly;
		sysBtn.setAttribute( 'aria-describedby', sysNote.id );
	}
	hold( sysBtn, [ st.copying, st.copied, st.copyfail ].map( function ( w ) {
		return sysBtn.querySelector( 'svg' ).outerHTML + '<span>' + esc( w ) + '</span>' + sysBtn.querySelector( '.sbn-tb-caret' ).outerHTML;
	} ) );
	var report = function ( k ) {
		return new Promise( function ( done, fail ) {
			$.post( cfg.ajax_url, { action: 'sb_nav_system_info', nonce: s.nonce, plugin: k } ).done( function ( res ) {
				return res && res.success ? done( String( res.data ) ) : fail();
			} ).fail( fail );
		} );
	};
	// No ClipboardItem (Firefox before 127, plain http): the reports load when the menu opens, so the click copies
	// a string while the browser still allows it. A fresh set on every open.
	var ready = {};
	if ( ! ( navigator.clipboard && window.isSecureContext && window.ClipboardItem ) ) {
		sysBtn.addEventListener( 'click', function () {
			if ( sysMenu.classList.contains( 'sbn-open' ) ) {
				return; // this click closes it
			}
			ready = {};
			keys.forEach( function ( k ) {
				if ( s.tools[ k ].info ) {
					var got = ready[ k ] = report( k );
					got.then( function ( str ) {
						got.text = str;
					}, function () {} );
				}
			} );
		} );
	}
	$( sysMenu ).on( 'click', '[data-sys]', function () {
		var k = this.dataset.sys;
		var got = ready[ k ] || report( k );
		delete ready[ k ]; // a second copy fetches again
		closeMenus();
		sysBtn.focus();
		// Seen at once, not only when the report arrives: "Copying..." until "Copied" (or the error) takes over.
		var label = sysBtn.querySelector( 'span' );
		var rest = label.dataset.rest || ( label.dataset.rest = label.textContent );
		clearTimeout( label.sbFlash );
		label.textContent = st.copying;
		copy( undefined !== got.text ? got.text : got, sysBtn ).then( function ( ok ) {
			$( sysBtn ).closest( '.sbn-tb-row' ).find( '.sbn-pl-err' ).remove();
			if ( ok ) {
				flash( sysBtn, st.copied );
				speak( fmt( st.sysok, s.tools[ k ].name ) );
			}
		}, function () {
			label.textContent = rest;
			oops( sysBtn, st.error );
		} );
	} );

	// Styled confirm on a native <dialog>: modal, focus kept inside, Escape cancels, focus returns to the opener.
	// With byHand: the text in a selected box to copy, and one button that closes.
	var ask = function ( text, okLabel, byHand ) {
		return new Promise( function ( done ) {
			var opener = document.activeElement;
			var dlg = document.createElement( 'dialog' );
			dlg.className = 'sbn-confirm';
			dlg.setAttribute( 'role', 'alertdialog' );
			dlg.setAttribute( 'aria-modal', 'true' );
			dlg.setAttribute( 'aria-labelledby', 'sbn-confirm-text' );
			dlg.innerHTML = '<p id="sbn-confirm-text"></p><div class="sbn-confirm-act"><button type="button" class="sbn-btn" value=""></button><button type="button" class="sbn-btn sbn-btn-orange" value="yes"></button></div>';
			dlg.querySelector( 'p' ).textContent = text;
			var b = dlg.querySelectorAll( 'button' );
			b[ 0 ].textContent = st.cancel;
			b[ 1 ].textContent = okLabel;
			if ( undefined !== byHand ) {
				var area = document.createElement( 'textarea' );
				area.className = 'sbn-copy-box';
				area.readOnly = true;
				area.value = byHand;
				area.setAttribute( 'aria-labelledby', 'sbn-confirm-text' );
				dlg.insertBefore( area, dlg.lastChild );
				b[ 0 ].remove(); // nothing to cancel
			}
			[].forEach.call( b, function ( x ) {
				x.addEventListener( 'click', function () {
					dlg.close( x.value );
				} );
			} );
			dlg.addEventListener( 'close', function () {
				done( 'yes' === dlg.returnValue );
				setTimeout( function () {
					dlg.remove(); // after the close animation
				}, 250 );
				if ( opener && opener.isConnected && opener.focus ) {
					opener.focus();
				}
			} );
			document.querySelector( '.sbn-support' ).appendChild( dlg );
			dlg.showModal();
			if ( area ) {
				area.select();
				area.focus();
				area.scrollTop = 0; // select() scrolls to the end
			} else {
				b[ 0 ].focus(); // the safe answer is the default
			}
		} );
	};

	// Temporary Login: one model, every state drawn by render().
	var act = document.getElementById( 'sbn-tl-act' );
	var panel = document.getElementById( 'sbn-tl-panel' );
	var tl = { busy: false, links: s.links };
	var temps = keys.filter( function ( k ) {
		return s.tools[ k ].temp;
	} );
	var ICO = {
		key: '<svg class="sbn-is-fill" viewBox="0 0 19 11" aria-hidden="true"><path d="M5.83 8c.7 0 1.29-.24 1.77-.73.49-.48.73-1.07.73-1.77 0-.69-.24-1.28-.73-1.77A2.4 2.4 0 0 0 5.83 3c-.69 0-1.28.24-1.77.73-.48.49-.73 1.08-.73 1.77 0 .7.25 1.29.73 1.77.49.49 1.08.73 1.77.73Zm0 2.5c-1.39 0-2.57-.49-3.54-1.46A4.82 4.82 0 0 1 .83 5.5c0-1.39.49-2.57 1.46-3.54A4.82 4.82 0 0 1 5.83.5c1.13 0 2.11.32 2.95.96.84.64 1.43 1.43 1.76 2.37h6.63c.11 0 .22.02.32.06.1.04.19.1.26.17l.81.81a.8.8 0 0 1 .25.58.8.8 0 0 1-.25.58l-2.16 2.17a.8.8 0 0 1-.58.24.8.8 0 0 1-.58-.25l-1.09-1.08-1.08 1.08a.8.8 0 0 1-.58.25.8.8 0 0 1-.58-.25l-1.09-1.08h-.29a4.88 4.88 0 0 1-1.81 2.42c-.86.61-1.83.91-2.9.91Z"/></svg>',
		copy: sysBtn.querySelector( 'svg' ).outerHTML,
		caret: sysBtn.querySelector( '.sbn-tb-caret' ).outerHTML,
		warn: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 7h2v6h-2V7Zm0 8h2v2h-2v-2Zm1-13C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2Zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8Z"/></svg>'
	};
	// Calendar days from today to the date shown next to it, so "8 Nov" always reads "in 14 days" on 25 Oct.
	var days = function ( l ) {
		var day = function ( t ) {
			var d = new Date( t );
			return Date.UTC( d.getFullYear(), d.getMonth(), d.getDate() );
		};
		return Math.round( ( day( l.exp * 1000 ) - day( Date.now() ) ) / 864e5 );
	};
	var rel = function ( d ) {
		return d > 1 ? fmt( st.days, d ) : ( 1 === d ? st.tomorrow : st.today );
	};
	var learn = '<button type="button" class="sbn-btn sbn-btn-sm" data-act="learn">' + esc( st.learn ) + '</button>';
	var render = function () {
		$( act ).closest( '.sbn-tb-row' ).find( '.sbn-pl-err' ).remove();
		if ( tl.busy ) {
			// The same parts as at rest, the spinner in the key's place: the button keeps its size.
			act.innerHTML = '<div class="sbn-tb-drop"><button type="button" class="sbn-btn sbn-btn-sm sbn-btn-blue" aria-disabled="true" aria-busy="true"><span class="sbn-tb-spin" aria-hidden="true"></span><span>' + esc( st.create ) + '</span>' + ICO.caret + '</button></div>' + learn;
		} else {
			act.innerHTML = ( temps.length ? '<div class="sbn-tb-drop"><button type="button" class="sbn-btn sbn-btn-sm sbn-btn-blue" aria-expanded="false" aria-controls="sbn-tl-menu">' + ICO.key + '<span>' + esc( st.create ) + '</span>' + ICO.caret + '</button><div class="sbn-tb-menu" id="sbn-tl-menu">' + pick( temps, 'data-make', function ( k ) {
				return tl.links.some( function ( l ) {
					return l.key === k && ! l.gone && l.exp * 1000 > Date.now(); // an expired link never blocks a new one
				} );
			} ) + '</div></div>' : '' ) + learn;
		}
		panel.hidden = tl.busy || ! tl.links.length;
		panel.innerHTML = panel.hidden ? '' : '<div class="sbn-tb-tablecard"><table class="sbn-tb-table"><thead><tr><th scope="col">' + esc( st.plugin ) + '</th><th scope="col">' + esc( st.link ) + '</th><th scope="col">' + esc( st.expires ) + '</th><th scope="col"><span class="screen-reader-text">' + esc( st.actions ) + '</span></th></tr></thead><tbody>' + tl.links.map( function ( l ) {
			var p = s.tools[ l.key ];
			var d = days( l );
			var gone = l.gone || l.exp * 1000 <= Date.now(); // expired: the link is refused, so no "today" and nothing to copy
			var warn = d <= 3;
			return '<tr><td><span class="sbn-tb-plug"><img src="' + esc( p.icon ) + '" alt="">' + esc( p.name ) + '</span></td>'
				+ '<td>' + ( l.url ? '<code class="sbn-tb-url" title="' + esc( l.url ) + '">' + esc( l.url ) + '</code>' : '<span class="sbn-tb-rel">' + esc( l.gone ? st.dead : st.hidden ) + '</span>' ) + '</td>'
				+ '<td><span class="sbn-tb-exp">' + new Date( l.exp * 1000 ).toLocaleDateString( undefined, { day: 'numeric', month: 'short' } ) + '</span><span class="sbn-tb-rel' + ( warn ? ' sbn-is-warn' : '' ) + '">' + ( warn ? ICO.warn : '' ) + esc( l.gone ? st.reaped : gone ? st.expired : rel( d ) ) + '</span></td>'
				+ '<td><div class="sbn-tb-rowbtns">' + ( l.url && ! gone ? '<button type="button" class="sbn-btn sbn-btn-sm" data-act="copy" data-id="' + esc( l.id ) + '" aria-label="' + esc( st.copylink + ': ' + p.name ) + '">' + ICO.copy + '<span>' + esc( st.copylink ) + '</span></button>' : '' )
				// Its account is already deleted (SupportPage): nothing to delete, a new link for the same plugin instead.
				+ ( l.gone ? '<button type="button" class="sbn-btn sbn-btn-sm sbn-btn-blue" data-make="' + esc( l.key ) + '" aria-label="' + esc( st.recreate + ': ' + p.name ) + '">' + esc( st.recreate ) + '</button>'
					: '<button type="button" class="sbn-btn sbn-btn-sm sbn-btn-orange" data-act="del" data-id="' + esc( l.id ) + '" aria-label="' + esc( st.delete + ': ' + p.name ) + '">' + esc( st.delete ) + '</button>' ) + '</div></td></tr>';
		} ).join( '' ) + '</tbody></table></div>';
		[].forEach.call( panel.querySelectorAll( '[data-act="copy"]' ), function ( b ) {
			hold( b, [ st.copied, st.copyfail ].map( function ( w ) {
				return ICO.copy + '<span>' + esc( w ) + '</span>';
			} ) );
		} );
	};
	var openAbout = dialog( document.getElementById( 'sbn-tl-about' ) );
	// A plugin's own backend may answer with a non-JSON string (an error page, a notice): treat it as a failure.
	var json = function ( res ) {
		try {
			return 'string' === typeof res ? JSON.parse( res ) : res;
		} catch ( e ) {
			return null;
		}
	};
	// A link's own backend when it has one (a shared link of a plugin that now has its own, SupportPage), else the plugin's.
	var call = function ( k, what, extra, link ) {
		var by = link && link.temp ? link : s.tools[ k ];
		return $.post( cfg.ajax_url, $.extend( { action: by.temp + '_' + what + '_temp_user', nonce: by.tnon, plugin: k }, extra ) );
	};

	$( '#sbn-tl' ).on( 'click', '[data-make]', function () {
		var k = this.dataset.make;
		closeMenus();
		tl.busy = true;
		render();
		act.querySelector( 'button' ).focus(); // the menu item is gone: focus waits on the working Create
		speak( st.creating );
		call( k, 'create' ).done( function ( res ) {
			res = json( res );
			tl.busy = false;
			if ( ! res || ! res.success || ! res.user ) {
				render();
				act.querySelector( 'button' ).focus();
				return oops( act, res && res.message ? res.message : st.error );
			}
			tl.links = tl.links.filter( function ( l ) {
				return l.key !== k || ( ! l.gone && l.exp * 1000 > Date.now() ); // the new link replaces an expired one
			} ).concat( [ { key: k, id: res.user.id, url: res.user.url, exp: +res.user.expires + ( s.tools[ k ].utc || 0 ) } ] ); // UTC, as SupportPage lists it
			render();
			speak( fmt( st.created, s.tools[ k ].name ) );
			act.querySelector( '[aria-controls]' ).focus();
		} ).fail( function () {
			tl.busy = false;
			render();
			act.querySelector( 'button' ).focus();
			oops( act, st.error );
		} );
	} ).on( 'click', '[data-act]', function () {
		var btn = this;
		var what = btn.dataset.act;
		if ( working( btn ) ) {
			return;
		}
		var link = tl.links.filter( function ( l ) {
			return String( l.id ) === btn.dataset.id;
		} )[ 0 ];
		if ( 'learn' === what ) {
			return openAbout( btn );
		}
		if ( 'copy' === what ) {
			return copy( link.url, btn ).then( function ( ok ) {
				if ( ok ) {
					flash( btn, st.copied );
					speak( st.copied );
				}
			} );
		}
		if ( ! btn.sbConfirmed ) { // revokes support access: ask first
			ask( fmt( st.delask, s.tools[ link.key ].name ), st.delete ).then( function ( ok ) {
				if ( ok ) {
					btn.sbConfirmed = true;
					btn.click();
				}
			} );
			return;
		}
		busy( btn, true );
		call( link.key, 'delete', { userId: link.id }, link ).done( function ( res ) {
			res = json( res );
			if ( ! res || ! res.success ) {
				busy( btn, false );
				btn.sbConfirmed = false;
				return oops( act, res && res.message ? res.message : st.error );
			}
			tl.links = tl.links.filter( function ( l ) {
				return l !== link;
			} );
			render();
			speak( st.deleted );
			act.querySelector( 'button' ).focus();
		} ).fail( function () {
			busy( btn, false );
			btn.sbConfirmed = false; // a retry asks again
			oops( act, st.error );
		} );
	} );
	render();
}( jQuery ) );
// Feed builder confirm dialogs (sb-customizer's modal, Reviews and TikTok) leave focus on <body> when they close.
// Give it back to the control that opened the dialog, or, when that row is gone, to the same control on the next row.
// Only steps in when focus really is lost: a dialog that restores focus itself is left alone.
( function () {
	var last = null, opener = null, peers = [], at = -1, watch = 0;
	var open = function () {
		return document.querySelector( '.sb-modal-ctn [role=dialog]' );
	};
	var lost = function () {
		return ! document.activeElement || document.body === document.activeElement;
	};
	var back = function () {
		var shown = function ( list ) {
			return [].filter.call( list, function ( x ) {
				return x.getClientRects().length && ! x.disabled;
			} );
		};
		var el = opener && shown( [ opener ] ).length ? opener : null;
		if ( ! el && peers ) {
			var now = shown( document.querySelectorAll( peers ) );
			el = now[ Math.max( 0, Math.min( at, now.length - 1 ) ) ] || null;
		}
		el = el || shown( document.querySelectorAll( '#wpbody-content button, #wpbody-content a[href]' ) )[ 0 ];
		if ( el ) {
			el.focus();
		}
	};
	document.addEventListener( 'focusin', function ( e ) {
		if ( e.target.closest && ! e.target.closest( '.sb-modal-ctn' ) ) {
			last = e.target;
		}
	}, true );
	new MutationObserver( function () {
		if ( open() ) {
			if ( last && last !== opener ) {
				opener = last;
				peers = opener.classList.length ? opener.tagName.toLowerCase() + '.' + [].slice.call( opener.classList ).join( '.' ) : '';
				at = peers ? [].indexOf.call( document.querySelectorAll( peers ), opener ) : -1;
			}
			return;
		}
		if ( ! opener ) {
			return;
		}
		window.clearInterval( watch );
		var ticks = 0;
		// The row a confirmed delete removes goes a moment later, taking focus with it: keep watching briefly.
		watch = window.setInterval( function () {
			if ( lost() && ! open() ) {
				back();
			}
			if ( ++ticks > 15 || open() ) {
				window.clearInterval( watch );
				opener = open() ? opener : null;
			}
		}, 200 );
		window.setTimeout( function () {
			if ( lost() ) {
				back();
			}
		}, 0 );
	} ).observe( document.body, { childList: true } );
}() );

// Reviews Collections, Add Review side panel (sb-customizer bundle): Escape closes it like its back button, and the
// "Showing N of M Sources" line counts the source cards it shows (the bundle counts the open collection too).
( function () {
	var panel = function () {
		var s = document.querySelector( 'section.sb-collection-form-fs' );
		return s && s.getClientRects().length ? s : null;
	};
	document.addEventListener( 'keydown', function ( e ) {
		var s = panel();
		if ( 'Escape' !== e.key || ! s || document.querySelector( '.sb-modal-ctn [role=dialog]' ) ) {
			return;
		}
		var back = s.querySelector( '.sb-collection-form-heading' );
		if ( back ) {
			e.preventDefault();
			back.click();
		}
	} );
	var fix = function () {
		var s = panel(), line = s && s.querySelector( '.sb-load-source-number' ), list = s && s.querySelector( '.sb-collection-sr-list' );
		var m = line && list && line.textContent.match( /^(\D*)(\d+)(\D+)(\d+)(\D*)$/ );
		if ( ! m ) {
			return;
		}
		var shown = list.children.length;
		// ponytail: the bundle's total includes the open collection only once it reloads; never show fewer than shown.
		var text = m[ 1 ] + shown + m[ 3 ] + Math.max( shown, +m[ 4 ] - ( +m[ 2 ] > shown ? +m[ 2 ] - shown : 0 ) ) + m[ 5 ];
		// Edit React's own text node, so its next update still lands on the node shown here.
		if ( line.textContent !== text && 1 === line.childNodes.length && 3 === line.firstChild.nodeType ) {
			line.firstChild.nodeValue = text;
		}
	};
	if ( document.getElementById( 'sb-app' ) ) {
		new MutationObserver( fix ).observe( document.getElementById( 'sb-app' ), { childList: true, subtree: true, characterData: true } );
	}
}() );
