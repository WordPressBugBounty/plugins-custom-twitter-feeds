/* Settings shell: tabs, Save Changes, revealers, schedules, translations and plugin actions. No dependencies. */
( function () {
	var root = document.getElementById( 'sb-settings' );
	if ( ! root || ! window.sb_settings ) {
		return;
	}
	var cfg = window.sb_settings;
	var t = cfg.i18n;
	var live = root.querySelector( '[data-sb-live]' );
	var save = root.querySelector( '[data-sb-save]' );
	var tabs = Array.prototype.slice.call( root.querySelectorAll( '[role=tab]' ) );
	// Hash-route host (Social Wall): the page shows only while #<route> is open, tabs live at #<route>/<tab>.
	var host = root.closest( '[data-sb-route]' );
	var route = host ? host.dataset.sbRoute + '/' : '';
	var each = function ( sel, fn, scope ) {
		Array.prototype.forEach.call( ( scope || root ).querySelectorAll( sel ), fn );
	};
	// Back and Forward: the browser may refill fields with values typed before leaving, never saved. Put every control back
	// to the value the server rendered (the stored one) before anything reads it, so the page and the Save baseline match
	// the database. A page restored whole from the back/forward cache is loaded again for the same reason.
	each( 'input:not([type=file]), select, textarea', function ( el ) {
		// Chrome refills formless fields when the page finishes parsing, after this script: autocomplete off opts out.
		if ( ! el.hasAttribute( 'autocomplete' ) ) {
			el.setAttribute( 'autocomplete', 'off' );
		}
		if ( 'checkbox' === el.type || 'radio' === el.type ) {
			el.checked = el.defaultChecked;
		} else if ( 'SELECT' === el.tagName ) {
			var picked = [].filter.call( el.options, function ( o ) {
				return o.defaultSelected;
			} );
			[].forEach.call( el.options, function ( o, i ) {
				o.selected = picked.length ? o.defaultSelected : ! el.multiple && 0 === i;
			} );
		} else {
			el.value = el.defaultValue;
		}
	} );
	// Temporary support login: the server refuses every save, so the page is view only. Fields, Save and every action
	// outside the allowed list (exports too: they return tokens, round 6) are disabled; tabs, links, Copy and the dialogs that only show stay usable.
	if ( cfg.viewonly ) {
		// Add source (starts the connect flow) and the personal account Save are writes too.
		each( 'input:not([data-sb-param]), select:not([data-sb-param]), textarea, [data-sb-save], [data-sb-license], [data-sb-reset], [data-sb-upload], [data-sb-clear], [data-sb-action], [data-sb-personal], .srcadd', function ( el ) {
			var act = el.dataset.sbAction;
			if ( act && cfg.viewonly.indexOf( act ) > -1 ) {
				return;
			}
			if ( 'A' === el.tagName ) {
				el.setAttribute( 'aria-disabled', 'true' );
			} else {
				el.disabled = true;
			}
		} );
		root.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( '[aria-disabled="true"]' ) ) {
				e.preventDefault();
				e.stopImmediatePropagation();
			}
		}, true );
	}
	window.addEventListener( 'pageshow', function ( e ) {
		if ( e.persisted ) {
			dirty = false; // no Leave prompt for a reload of what is already gone
			location.reload();
		}
	} );

	// WordPress 7.2 admin pages opt in to cross-document View Transitions (wp-admin/css/view-transitions.css). One the
	// browser skips (fast tab keys, Back/Forward, the reload above) rejects its promises, and nothing awaits them: mark
	// them handled so a skipped transition is not an uncaught "Transition was aborted" error. The animation is unchanged.
	function quietTransition( vt ) {
		if ( vt ) {
			[ 'ready', 'finished', 'updateCallbackDone' ].forEach( function ( k ) {
				if ( vt[ k ] && vt[ k ].catch ) {
					vt[ k ].catch( function () {} );
				}
			} );
		}
	}
	quietTransition( document.activeViewTransition ); // the inbound one, if it started before this script ran
	[ 'pageswap', 'pagereveal' ].forEach( function ( ev ) {
		window.addEventListener( ev, function ( e ) {
			quietTransition( e.viewTransition );
		} );
	} );

	function say( msg ) {
		live.textContent = '';
		window.setTimeout( function () {
			live.textContent = msg;
		}, 50 );
	}

	// Visible result next to the control that was used, besides the live region announcement.
	function failed( btn ) {
		// The idle label, never the busy one.
		var what = ( undefined !== btn.sbLabel ? btn.sbLabel : btn.textContent ).trim() || btn.getAttribute( 'aria-label' ) || '';
		// Only the verb starts lower case: a name in the label (a source, "Remove John's Page") keeps its case.
		return what ? t.actionfailed.replace( '%s', what.charAt( 0 ).toLowerCase() + what.slice( 1 ) ) : t.failed;
	}
	// Toast, bottom centre of the page content (Discord's place for it, clear of the help button): one at a time,
	// gone after four seconds (eight for an error, it carries a reason) or on its close button. say() announces it.
	var toastEl, toastTimer;
	function toast( msg, bad ) {
		if ( ! toastEl ) {
			toastEl = document.createElement( 'div' );
			toastEl.className = 'sb-toast';
			toastEl.popover = 'manual'; // top layer: above any open modal <dialog> and its backdrop
			toastEl.hidden = true;
			toastEl.innerHTML = '<svg class="sb-toast-ic" aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 20 20" fill="currentColor"><path></path></svg><span aria-hidden="true"></span><button type="button" class="sb-toast-x"><svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 20 20" fill="currentColor"><path d="M5.3 4.2 4.2 5.3 8.9 10l-4.7 4.7 1.1 1.1L10 11.1l4.7 4.7 1.1-1.1L11.1 10l4.7-4.7-1.1-1.1L10 8.9z"></path></svg></button>';
			toastEl.lastChild.setAttribute( 'aria-label', t.dismiss || 'Dismiss' );
			toastEl.lastChild.addEventListener( 'click', toastOut );
			toastEl.addEventListener( 'animationend', function ( e ) {
				if ( 'sb-toast-out' === e.animationName ) {
					toastEl.hidden = true;
					if ( toastEl.matches( ':popover-open' ) ) {
						toastEl.hidePopover();
					}
					toastEl.classList.remove( 'out' );
				}
			} );
			root.appendChild( toastEl );
		}
		var r = ( root.querySelector( '.section-header' ) || root ).getBoundingClientRect();
		toastEl.style.left = ( r.left + r.width / 2 ) + 'px'; // centred under the page content, not the window: the admin menu takes one side
		toastEl.classList.toggle( 'bad', !! bad );
		toastEl.querySelector( 'path' ).setAttribute( 'd', bad
			? 'M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16zm-.9 4h1.8v5.5H9.1V6zm.9 9.1a1.1 1.1 0 1 1 0-2.2 1.1 1.1 0 0 1 0 2.2z'
			: 'M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16zm-1.2 11.4L5.4 10l1.2-1.2 2.2 2.2 4.6-4.6 1.2 1.2-5.8 5.8z' );
		toastEl.children[ 1 ].textContent = msg;
		toastEl.classList.remove( 'out' );
		toastEl.hidden = true; // restart the slide-in for a second message
		void toastEl.offsetWidth;
		toastEl.hidden = false;
		if ( toastEl.showPopover ) {
			if ( toastEl.matches( ':popover-open' ) ) {
				toastEl.hidePopover();
			}
			toastEl.showPopover(); // re-shown each time: the newest top-layer item, so above a modal opened since
		}
		window.clearTimeout( toastTimer );
		toastTimer = window.setTimeout( toastOut, bad ? 8000 : 4000 );
		if ( bad ) {
			window.requestAnimationFrame( clearOfToast ); // after the caller focused the field the error points at
		}
	}
	// The focused field (and its error line) scrolls up clear of an error toast, which sits over the bottom of the screen.
	function clearOfToast() {
		var el = document.activeElement;
		if ( toastEl.hidden || ! el || ! root.contains( el ) || el.closest( 'dialog' ) || ! el.matches( 'input, textarea, select' ) ) {
			return;
		}
		var err = el.id && document.getElementById( el.id + '-err' );
		var bottom = Math.max( el.getBoundingClientRect().bottom, err ? err.getBoundingClientRect().bottom : 0 );
		// The layout box, not getBoundingClientRect: the slide-in transform would put the toast lower than it lands.
		var top = document.documentElement.clientHeight - ( parseFloat( getComputedStyle( toastEl ).bottom ) || 0 ) - toastEl.offsetHeight;
		if ( bottom + 12 > top ) {
			window.scrollBy( 0, bottom + 12 - top );
		}
	}
	function toastOut() {
		window.clearTimeout( toastTimer );
		toastEl.classList.add( 'out' ); // slides away, hidden when the animation ends
	}

	// Every result (Save, row actions, license, AI Agents) shows as a toast; say() announces it. No inline status lines.
	function report( btn, msg, bad ) {
		say( msg );
		toast( msg, bad );
		var lic = btn.closest( '.lrow, .lstate' );
		var stale = lic && lic.querySelector( 'p.err[id$="-err"]' );
		if ( stale && ! bad && 'test' !== btn.dataset.sbKind ) {
			// A good license answer ends the stored-key error line. A rejected one leaves it: the toast is gone in
			// seconds and the line is what stays on screen. A good connection test says nothing about the key.
			stale.hidden = true;
		}
		var field = lic && lic.querySelector( '[data-sb-license-key]' );
		if ( field && -1 === field.value.indexOf( '\u2022' ) && ! ( bad && 'activate' === btn.dataset.sbKind ) ) {
			// After the server answered a typed key gives way to the stored one (masked) or an empty field. A rejected
			// key stays, as on the released page, so it can be corrected; the password field keeps it masked.
			field.value = field.hasAttribute( 'data-sb-stored' ) ? '\u2022'.repeat( 20 ) : '';
			fitMasks();
		}
		var key = lic && 'activate' === btn.dataset.sbKind && field;
		if ( key && bad ) {
			key.setAttribute( 'aria-invalid', 'true' );
			key.addEventListener( 'input', function () {
				key.removeAttribute( 'aria-invalid' );
			}, { once: true } );
		} else if ( key ) {
			key.removeAttribute( 'aria-invalid' );
		}
	}

	// Tabs: WAI-ARIA tabs with roving tabindex, arrows, Home/End and #hash sync.
	function select( tab, focus ) {
		tabs.forEach( function ( x ) {
			var on = x === tab;
			x.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			x.tabIndex = on ? 0 : -1;
			x.classList.toggle( 'active', on );
			document.getElementById( x.getAttribute( 'aria-controls' ) ).hidden = ! on;
			document.getElementById( x.getAttribute( 'aria-controls' ) ).classList.toggle( 'active', on );
		} );
		if ( focus ) {
			tab.focus();
		}
		var row = tab.parentNode; // narrow screens: the tab row scrolls, keep the selected tab in view
		row.scrollLeft = Math.min( Math.max( row.scrollLeft, tab.offsetLeft + tab.offsetWidth - row.clientWidth + 40 ), Math.max( 0, tab.offsetLeft - 40 ) );
		if ( window.history.replaceState ) {
			window.history.replaceState( null, '', '#' + route + tab.dataset.sbTab );
		}
	}
	// Old settings app links (?view= or ?tab=) open the matching tab.
	var legacyTabs = { snippets: 'customization', 'code-snippets': 'customization', feeds: 'performance', translation: 'customization', debug: 'privacy', customize: 'privacy', 'customize-advanced': 'privacy', events: 'advanced', 'single-videos': 'advanced', 'data-controls': 'privacy', 'data-sharing': 'privacy' }; // customize*: the GDPR "Retest" link; single-videos, data-controls: old YouTube #/ routes
	function fromHash() {
		var id = location.hash.slice( 1 );
		if ( ! id && ! host ) {
			var q = new URLSearchParams( location.search );
			id = q.get( 'view' ) || q.get( 'tab' ) || '';
		}
		if ( host ) {
			var open = id + '/' === route || 0 === id.indexOf( route );
			var app = document.querySelector( host.dataset.sbApp );
			host.hidden = ! open;
			if ( app ) {
				app.hidden = open;
			}
			if ( ! open ) {
				return;
			}
			id = id.slice( route.length );
		}
		id = id.replace( /^\//, '' ); // old React hash routes: #/feeds
		// Old section anchors (Reviews #sbr-settings-apikeys): open the tab holding that card and scroll to it.
		var sec = /^sb[a-z]*-settings-(.+)$/.exec( id );
		var card = sec && [].filter.call( root.querySelectorAll( '[data-sb-card]' ), function ( c ) {
			return c.dataset.sbCard.replace( /-/g, '' ) === sec[ 1 ].replace( /-/g, '' );
		} )[ 0 ];
		if ( card ) {
			id = card.closest( '[role=tabpanel]' ).id.replace( /^view-/, '' );
		}
		id = id.replace( /^sb-(.+)-tab$/, '$1' ); // TikTok and Reviews app tabs: ?view=sb-feeds-tab
		// The old Advanced tab's content moved elsewhere on these plugins (Social Wall: Custom templates; TikTok, Reviews: images).
		var pluginTabs = { 'social-wall': { advanced: 'customization' }, reviews: { advanced: 'performance' }, tiktok: { advanced: 'performance' } }[ root.dataset.plugin ] || {};
		// An old tab name only redirects when the page has no tab of that name now (Social Wall has its own Advanced tab again).
		if ( ! tabs.some( function ( x ) {
			return x.dataset.sbTab === id;
		} ) ) {
			id = pluginTabs[ id ] || legacyTabs[ id ] || id;
		}
		select( tabs.filter( function ( x ) {
			return x.dataset.sbTab === id;
		} )[ 0 ] || tabs[ 0 ] );
		if ( card ) {
			card.scrollIntoView( { block: 'start' } );
		}
	}
	tabs.forEach( function ( tab, i ) {
		tab.addEventListener( 'click', function () {
			select( tab );
		} );
		tab.addEventListener( 'keydown', function ( e ) {
			var step = 'rtl' === getComputedStyle( tab.parentNode ).direction ? -1 : 1; // arrows follow the visual order
			var n = { ArrowRight: i + step, ArrowLeft: i - step, Home: 0, End: tabs.length - 1 }[ e.key ];
			if ( undefined === n ) {
				return;
			}
			e.preventDefault();
			select( tabs[ ( n + tabs.length ) % tabs.length ], true );
		} );
	} );
	// A tab row wider than the screen scrolls: fade the side that has more tabs, so a cut label reads as "more".
	var bar = tabs.length && tabs[ 0 ].parentNode;
	function edges() {
		var x = Math.abs( bar.scrollLeft ); // negative in RTL
		bar.classList.toggle( 'more-s', x > 1 );
		bar.classList.toggle( 'more-e', x + bar.clientWidth < bar.scrollWidth - 1 );
	}
	if ( bar ) {
		bar.addEventListener( 'scroll', edges, { passive: true } );
		window.addEventListener( 'resize', edges );
		window.setTimeout( edges );
	}
	// Old Reconnect links (Facebook's error notice: <settings>&connect_source=1) open the connect flow, now in the builder.
	var addSource = root.querySelector( '.srcadd[data-sb-href]' );
	if ( addSource && '1' === new URLSearchParams( location.search ).get( 'connect_source' ) ) {
		location.replace( addSource.dataset.sbHref );
	}
	window.addEventListener( 'hashchange', fromHash );
	fromHash();
	// License notices link `&focus=license` (or, on this page, their Activate License Key button):
	// open the tab holding the license card, scroll to it, flash it.
	var lic = root.querySelector( '.row.license' );
	function focusLicense() {
		var licCard = lic.closest( '.seccard' ) || lic;
		var licView = lic.closest( '.view' );
		select( tabs.filter( function ( x ) {
			return licView && x.getAttribute( 'aria-controls' ) === licView.id;
		} )[ 0 ] || tabs[ 0 ] );
		licCard.scrollIntoView( { block: 'center' } );
		licCard.classList.add( 'sb-focus' );
		var input = licCard.querySelector( '[data-sb-license-key]' );
		if ( input ) {
			input.focus( { preventScroll: true } );
		}
		window.setTimeout( function () {
			licCard.classList.remove( 'sb-focus' );
		}, 2000 );
	}
	try {
		var doneMsg = window.sessionStorage.getItem( 'sbDoneMsg' );
		window.sessionStorage.removeItem( 'sbDoneMsg' );
		if ( doneMsg ) {
			say( doneMsg ); // announced (role=status) as before the reload, not only the toast, whose text is aria-hidden
			toast( doneMsg );
		}
		var back = JSON.parse( window.sessionStorage.getItem( 'sbFocus' ) || 'null' );
		window.sessionStorage.removeItem( 'sbFocus' );
		var backCard = back && root.querySelectorAll( '.seccard' )[ back[ 1 ] ];
		if ( backCard ) {
			var backTo = ( back[ 0 ] && backCard.querySelector( '[data-sb-action="' + back[ 0 ].replace( /"/g, '' ) + '"]:not([disabled])' ) )
				|| backCard.querySelector( 'button:not([disabled]), a[href], input:not([disabled]):not([type=hidden]), select:not([disabled])' );
			if ( backTo ) {
				window.setTimeout( function () {
					backTo.focus();
				} );
			}
		}
	} catch ( e ) {}
	if ( lic && ! ( host && host.hidden ) ) {
		var carried = null, carriedBad = null;
		try {
			carried = window.sessionStorage.getItem( 'sbLicenseMsg' );
			carriedBad = window.sessionStorage.getItem( 'sbLicenseBad' );
			window.sessionStorage.removeItem( 'sbLicenseMsg' );
			window.sessionStorage.removeItem( 'sbLicenseBad' );
		} catch ( e ) {}
		if ( carried && lic.querySelector( 'button[data-sb-license]' ) ) {
			report( lic.querySelector( 'button[data-sb-license]' ), carried, !! carriedBad );
		}
		if ( 'license' === new URLSearchParams( location.search ).get( 'focus' ) ) {
			focusLicense();
		}
		var licBtn = root.querySelector( '.sb-legacy-notices #sbFocusLicenseSection' );
		if ( licBtn ) {
			licBtn.setAttribute( 'href', '#' );
			licBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				focusLicense();
			} );
		}
	}

	// Notice buttons that only drove the old Vue screen (Learn More popup: `@click`/`v-on:click`, no link) do nothing here.
	root.querySelectorAll( '.sb-legacy-notices :is(a,button):not([href]):not([id])' ).forEach( function ( b ) {
		b.hidden = [].some.call( b.attributes, function ( a ) {
			return /^(@|v-on:)/.test( a.name );
		} );
	} );

	// Deprecated card: frozen selects and inputs are disabled, as the mockups (switches and buttons already are).
	each( '.seccard.dep select[data-sb-readonly], .seccard.dep input[readonly]:not([type=checkbox])', function ( el ) {
		el.disabled = true;
	} );

	each( '.ctl select[data-sb-param]:disabled', function ( sel ) {
		each( 'button[data-sb-download]', function ( b ) {
			b.disabled = true; // nothing to export yet
		}, sel.closest( '.ctl' ) );
	} );

	// Masked license keys show as many dots as fit before the check mark (20 at desktop, fewer on phones).
	function fitMasks() {
		each( '.license .keywrap input', function ( i ) {
			if ( -1 === i.value.indexOf( '\u2022' ) || /[^\u2022]/.test( i.value ) ) {
				return; // a typed key, or empty
			}
			i.value = '\u2022'.repeat( 20 );
			while ( i.value.length > 4 && i.scrollWidth > i.clientWidth ) {
				i.value = i.value.slice( 1 );
			}
		} );
	}
	fitMasks();
	window.addEventListener( 'resize', fitMasks );
	tabs.forEach( function ( x ) {
		x.addEventListener( 'click', fitMasks ); // hidden tabs measure 0 until shown
	} );

	// A stored license key shows masked: focusing selects it so typing replaces it; editing clears the invalid mark.
	root.addEventListener( 'focusin', function ( e ) {
		if ( e.target.matches( '[data-sb-license-key][data-sb-stored]' ) && -1 !== e.target.value.indexOf( '\u2022' ) ) {
			e.target.select();
		}
	} );
	root.addEventListener( 'input', function ( e ) {
		if ( e.target.matches( '[data-sb-license-key]' ) ) {
			e.target.removeAttribute( 'aria-invalid' );
			if ( e.target.hasAttribute( 'data-sb-stored' ) && 0 === ( e.inputType || '' ).indexOf( 'insert' ) && -1 !== e.target.value.indexOf( '\u2022' ) ) {
				e.target.value = licenseTyped( e.target.value, true ); // typing or pasting onto the mask replaces it
			}
			e.target.nextElementSibling.hidden = '' === e.target.value || -1 !== e.target.value.indexOf( '\u2022' ); // Show / Hide only for a typed key
		}
	} );

	// A stored API key row offers Remove; typing a new key turns it into Update (the same save action, without
	// removeApiKey), clearing the field turns it back.
	root.addEventListener( 'input', function ( e ) {
		var i = e.target;
		var btn = i.matches( 'input[data-sb-param]' ) && i.closest( '.ctl' ).querySelector( 'button[data-sb-action][data-sb-args*="removeApiKey"], button[data-sb-was-remove]' );
		if ( ! btn || i.closest( '.ctl' ).querySelector( 'button[data-sb-action]:not([data-sb-was-remove]):not([data-sb-args*="removeApiKey"])' ) ) {
			return; // a row with its own Update button (YouTube) keeps Remove as Remove
		}
		if ( ! btn.sbRemove ) {
			btn.sbRemove = { text: btn.textContent, args: btn.dataset.sbArgs, confirm: btn.dataset.sbConfirm };
			btn.setAttribute( 'data-sb-was-remove', '' ); // still found once its args no longer say remove
		}
		var typed = i.value.trim() && -1 === i.value.indexOf( '\u2022' );
		var args = JSON.parse( btn.sbRemove.args );
		delete args.removeApiKey;
		if ( 'api_key' in args ) {
			delete args.api_key; // YouTube: the typed field supplies it
		}
		btn.textContent = typed ? t.update : btn.sbRemove.text;
		btn.dataset.sbArgs = typed ? JSON.stringify( args ) : btn.sbRemove.args;
		btn.classList.toggle( 'quiet', ! typed );
		if ( btn.sbRemove.confirm ) {
			typed ? delete btn.dataset.sbConfirm : btn.dataset.sbConfirm = btn.sbRemove.confirm; // Update saves, only Remove asks
		}
	} );

	// Field values, dirty state.
	// Deprecated controls are read-only: values stay visible and readable, changes are refused.
	root.addEventListener( 'click', function ( e ) {
		if ( e.target.matches( '[data-sb-readonly]' ) ) {
			e.preventDefault();
		}
	}, true );
	root.addEventListener( 'keydown', function ( e ) {
		// Enter in the license key field does what its button does (Activate, Install Pro), as a form would.
		if ( 'Enter' === e.key && e.target.matches( '[data-sb-license-key]' ) ) {
			var go = e.target.closest( '.keyrow' ).querySelector( 'button[data-sb-license]' );
			if ( go && ! go.disabled ) {
				e.preventDefault();
				go.click();
			}
		}
		// Enter in an API key field runs the row's Add (or Update), as its button does. A field with nothing typed
		// does nothing: its button may be Remove, which only a click should start.
		if ( 'Enter' === e.key && e.target.matches( 'input[data-sb-param]' ) && /api_?key/i.test( e.target.dataset.sbParam ) && e.target.value.trim() && -1 === e.target.value.indexOf( '\u2022' ) ) {
			var add = e.target.closest( '.ctl' ) && e.target.closest( '.ctl' ).querySelector( 'button[data-sb-action]' );
			if ( add && ! add.disabled ) {
				e.preventDefault();
				add.click();
			}
		}
		if ( e.target.matches( 'select[data-sb-readonly]' ) &&' ArrowUp ArrowDown Home End PageUp PageDown '.indexOf( ' ' + e.key + ' ' ) > -1 ) {
			e.preventDefault();
		}
	}, true );
	root.addEventListener( 'mousedown', function ( e ) {
		if ( e.target.matches( 'select[data-sb-readonly]' ) ) {
			e.preventDefault();
		}
	}, true );
	// A long list (Review language) has no room above or below mid-page, so Chrome lays its popup over the select and the
	// release of the opening click picks the option under the cursor: the list shuts at once on a value nobody chose.
	// A mouse opens the list on click instead, when the button is already up. Touch and keyboard keep the native path.
	if ( 'showPicker' in HTMLSelectElement.prototype ) {
		var pressed = null;
		root.addEventListener( 'pointerdown', function ( e ) {
			pressed = 'mouse' === e.pointerType && 0 === e.button && e.target.matches( 'select:not([data-sb-readonly]):not([multiple])' ) ? e.target : null;
		}, true );
		root.addEventListener( 'mousedown', function ( e ) {
			if ( pressed && pressed === e.target ) {
				e.preventDefault();
				pressed.focus();
			}
		}, true );
		root.addEventListener( 'click', function ( e ) {
			if ( pressed && pressed === e.target ) {
				try {
					pressed.showPicker();
				} catch ( x ) {}
			}
			pressed = null;
		}, true );
	}
	// Any other way in (type-ahead letters, autofill, scripts) is put back to the loaded option, so the shown value is what Save keeps.
	[ 'input', 'change' ].forEach( function ( type ) {
		root.addEventListener( type, function ( e ) {
			if ( e.target.matches( 'select[data-sb-readonly]' ) ) {
				e.stopImmediatePropagation();
				[].forEach.call( e.target.options, function ( o ) {
					o.selected = o.defaultSelected;
				} );
			}
		}, true );
	} );
	function value( el ) {
		return 'checkbox' === el.type ? ( el.checked ? 'on' : 'off' ) : el.value;
	}
	var base = {};
	function snapshot() {
		each( '[data-sb-field]:not([data-sb-readonly]):not([readonly])', function ( el ) {
			base[ el.dataset.sbField ] = value( el );
		} );
	}
	snapshot();
	var dirty = false;
	// Sticky bar: once the page scrolls, the tab row stays on top with Save at its end. Save is held (fixed) from the
	// moment its own scroll position reaches the bar's line, so it never jumps; without tabs the title row is the bar.
	var head = root.querySelector( '.section-header' );
	var bar = root.querySelector( '.sb-tabs' );
	var acts = head && head.querySelector( '.hd-actions' );
	var narrow = window.matchMedia( '(max-width: 782px)' );
	function stuck() {
		if ( narrow.matches ) {
			// Phones and tablets: the tabs scroll with the page and Save is a bar at the bottom (settings.css), nothing to hold.
			root.classList.remove( 'sb-stuck', 'sb-save-held', 'sb-nobar' );
			return;
		}
		var el = bar && bar.offsetParent ? bar : head;
		var top = parseFloat( getComputedStyle( el ).top ) || 0;
		root.classList.toggle( 'sb-nobar', el === head );
		root.classList.toggle( 'sb-stuck', window.scrollY > 0 && el.getBoundingClientRect().top <= top + 0.5 );
		if ( el === head || ! acts ) {
			root.classList.remove( 'sb-save-held' );
			return;
		}
		var h = head.getBoundingClientRect();
		var tab = bar.querySelector( '[role=tab]' );
		var mid = bar.offsetHeight / 2;
		if ( tab ) {
			// Centre of the label text: the tab has more padding under the text (room for its underline) than over it.
			var cs = getComputedStyle( tab );
			var pt = parseFloat( cs.paddingTop ) || 0;
			mid = tab.getBoundingClientRect().top - bar.getBoundingClientRect().top + pt + ( tab.offsetHeight - pt - ( parseFloat( cs.paddingBottom ) || 0 ) ) / 2;
		}
		var held = top + mid - acts.offsetHeight / 2; // Save centred on the tab labels
		var own = h.top + ( h.height - acts.offsetHeight ) / 2; // where Save sits in the title row right now
		var on = window.scrollY > 0 && own <= held;
		var rtl = 'rtl' === getComputedStyle( root ).direction;
		if ( on ) {
			root.style.setProperty( '--sb-save-top', held + 'px' );
			root.style.setProperty( '--sb-save-end', ( rtl ? h.left : document.documentElement.clientWidth - h.right ) + 'px' );
			root.style.setProperty( '--sb-save-w', acts.offsetWidth + 'px' );
		}
		root.classList.toggle( 'sb-save-held', on );
		if ( on ) {
			// Fixed boxes are placed against whatever block contains them (scrollbar gutter, an admin wrapper): measure
			// where Save landed and take out the difference, so it sits exactly where it was.
			var r = acts.getBoundingClientRect();
			var end = parseFloat( root.style.getPropertyValue( '--sb-save-end' ) );
			var off = rtl ? h.left - r.left : r.right - h.right;
			if ( Math.abs( off ) > 0.5 || Math.abs( r.top - held ) > 0.5 ) {
				root.style.setProperty( '--sb-save-end', ( end + off ) + 'px' );
				root.style.setProperty( '--sb-save-top', ( held + held - r.top ) + 'px' );
			}
		}
	}
	if ( head ) {
		window.addEventListener( 'scroll', stuck, { passive: true } );
		window.addEventListener( 'resize', stuck );
		stuck();
	}
	function setDirty( now ) {
		dirty = now;
		root.classList.toggle( 'sb-dirty', dirty ); // state marker (specs, styles)
	}
	// Picture and bio dialog: the chosen file's name and preview, the live bio count. A click on the backdrop closes it and the Used in list, as the styled confirm.
	root.addEventListener( 'input', function ( e ) {
		if ( e.target.matches( '[data-sb-bio]' ) ) {
			e.target.closest( 'dialog' ).querySelector( '[data-sb-count]' ).textContent = e.target.value.length + '/140';
		}
	} );
	root.addEventListener( 'change', function ( e ) {
		if ( ! e.target.matches( '[data-sb-avatar]' ) || ! e.target.files[ 0 ] ) {
			return;
		}
		var dlg = e.target.closest( 'dialog' );
		var file = e.target.files[ 0 ];
		dlg.querySelector( '[data-sb-upname]' ).textContent = file.name;
		var av = dlg.querySelector( '.sb-upload .av' );
		var img = av.querySelector( 'img' ) || av.appendChild( document.createElement( 'img' ) );
		img.alt = '';
		img.src = URL.createObjectURL( file );
	} );
	each( 'dialog.sb-personal, dialog.sb-usedin', function ( dlg ) {
		dlg.addEventListener( 'click', function ( e ) {
			var r = dlg.getBoundingClientRect();
			if ( e.target === dlg && ( e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom ) ) {
				dlg.close();
			}
		} );
	} );
	// Cancel, Escape, the X or the backdrop drop the draft: the next open shows the stored picture and bio. A save reloads the page.
	each( 'dialog.sb-personal', function ( dlg ) {
		var av = dlg.querySelector( '.sb-upload .av' );
		var up = dlg.querySelector( '[data-sb-upname]' );
		var pic = av.innerHTML;
		var name = up.textContent;
		dlg.addEventListener( 'close', function () {
			var bio = dlg.querySelector( '[data-sb-bio]' );
			bio.value = bio.defaultValue;
			dlg.querySelector( '[data-sb-count]' ).textContent = bio.value.length + '/140';
			dlg.querySelector( '[data-sb-avatar]' ).value = '';
			av.innerHTML = pic;
			up.textContent = name;
		} );
	} );
	// GDPR: the released help under the select follows the chosen option (Schema::gdpr_notice).
	root.addEventListener( 'change', function ( e ) {
		var row = e.target.matches( 'select' ) && e.target.closest( '.row' );
		if ( row ) {
			row.querySelectorAll( '[data-sb-gdpr]' ).forEach( function ( n ) {
				n.hidden = n.dataset.sbGdpr !== e.target.value;
			} );
		}
	} );
	root.addEventListener( 'change', onEdit );
	root.addEventListener( 'input', onEdit );
	root.addEventListener( 'compositionend', onEdit ); // IME text lands here, input events skip while composing
	function onEdit( e ) {
		var el = e.target;
		if ( e.isComposing ) {
			return;
		}
		if ( 'change' !== e.type && el.closest( '.sb-mask' ) && el.value.indexOf( '\u2022' ) > -1 ) {
			if ( 'compositionend' === e.type || 0 === ( e.inputType || '' ).indexOf( 'insert' ) ) {
				// Typing or pasting on a masked secret replaces the mask rather than appending to it.
				el.value = el.value.replace( /\u2022/g, '' );
			} else {
				// A stray Backspace or Delete keeps the stored secret; select all and delete clears it.
				el.value = el.defaultValue;
			}
		}
		if ( el.closest( '.sb-mask' ) ) {
			el.nextElementSibling.hidden = '' === el.value || el.value.indexOf( '\u2022' ) > -1;
		}
		if ( el.dataset.sbReveal ) {
			var revBand = document.getElementById( el.dataset.sbReveal );
			revBand.hidden = ! el.checked;
			el.setAttribute( 'aria-expanded', el.checked ? 'true' : 'false' );
			// A band a button inside this one opened is its sibling, not its child (YouTube "Choose details"): it closes too.
			if ( revBand.hidden ) {
				each( 'button[data-sb-reveal]', function ( b ) {
					document.getElementById( b.dataset.sbReveal ).hidden = true;
					b.setAttribute( 'aria-expanded', 'false' );
				}, revBand );
			}
		}
		if ( el.dataset.sbField ) {
			// A switch locked on until this field has its unlock value (Facebook image optimization / GDPR, notifications / data sharing).
			each( '[data-sb-lock]', function ( sw ) {
				var l = sw.dataset.sbLock.split( '=' );
				if ( l[ 0 ] === el.dataset.sbField ) {
					// A switch as the source stores '1' when on and '' when off (data sharing frees In-plugin notifications).
					var locked = ( 'checkbox' === el.type ? ( el.checked ? '1' : '' ) : el.value ) !== l[ 1 ];
					locked ? sw.setAttribute( 'data-sb-readonly', '1' ) : sw.removeAttribute( 'data-sb-readonly' );
					if ( ! locked && ! ( sw.dataset.sbField in base ) ) {
						base[ sw.dataset.sbField ] = value( sw ); // it loaded locked, so it had no starting value: now its changes count
					}
					sw.setAttribute( 'aria-readonly', locked ? 'true' : 'false' );
					locked ? sw.setAttribute( 'aria-disabled', 'true' ) : sw.removeAttribute( 'aria-disabled' );
					if ( locked ) {
						sw.checked = true;
					}
					lockWhy( sw, locked );
				}
			} );
		}
		if ( el.dataset.sbTimes ) {
			var has = el.dataset.sbTimes.split( ' ' ).indexOf( el.value ) > -1;
			var ctl = el.closest( '.ctl' );
			ctl.classList.toggle( 'hastime', has );
			ctl.querySelector( '.timeset' ).hidden = ! has;
		}
		previewNext( el );
		if ( el.closest( 'tr' ) && el.closest( '.trans' ) ) {
			var row = el.closest( 'tr' );
			row.classList.toggle( 'ovr', Array.prototype.some.call( row.querySelectorAll( 'input' ), function ( i ) {
				return '' !== i.value && i.value !== i.placeholder && i.value !== i.dataset.sbDefault && i.value !== i.dataset.sbDefaultRaw; // the default text, translated or not, is not an override
			} ) );
		}
		if ( el.dataset.sbField ) {
			clearError( el );
			var now = Object.keys( base ).some( function ( k ) {
				var f = root.querySelector( '[data-sb-field="' + k.replace( /"/g, '\\"' ) + '"]' );
				return f && value( f ) !== base[ k ];
			} );
			if ( now && ! dirty ) {
				say( t.dirty );
			}
			setDirty( now );
		}
	}
	// A locked switch says why, in its row and to assistive tech: "On while Data sharing is on." (F-02).
	function lockWhy( sw, locked ) {
		var l = sw.dataset.sbLock.split( '=' ), wid = 'sb-lockwhy-' + sw.dataset.sbField.replace( /[^\w-]/g, '_' );
		var why = document.getElementById( wid );
		if ( ! why ) {
			var src = root.querySelector( '[data-sb-field="' + l[ 0 ].replace( /"/g, '\\"' ) + '"]' );
			var lbl = src && src.closest( '.row' ) && src.closest( '.row' ).querySelector( '.lbl' );
			var opt = src && src.options && [].filter.call( src.options, function ( o ) {
				return o.value === l[ 1 ];
			} )[ 0 ];
			if ( ! lbl || ! sw.dataset.sbLockwhy ) {
				return;
			}
			var desc = document.getElementById( ( sw.getAttribute( 'aria-describedby' ) || '' ).split( ' ' )[ 0 ] );
			why = document.createElement( 'span' );
			why.id = wid;
			why.className = 'lockwhy';
			why.textContent = sw.dataset.sbLockwhy.replace( '%1$s', lbl.firstChild.nodeValue.trim() ).replace( '%2$s', opt ? opt.textContent.trim() : l[ 1 ] );
			( desc || sw.closest( '.row' ) ).appendChild( why );
			if ( ! desc ) {
				sw.setAttribute( 'aria-describedby', ( ( sw.getAttribute( 'aria-describedby' ) || '' ) + ' ' + wid ).trim() );
			}
		}
		why.hidden = ! locked;
	}
	each( '[data-sb-lock]', function ( sw ) {
		lockWhy( sw, sw.hasAttribute( 'data-sb-readonly' ) );
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	function clearError( el ) {
		var err = document.getElementById( el.id + '-err' );
		if ( err ) {
			err.remove();
			el.removeAttribute( 'aria-invalid' );
			el.setAttribute( 'aria-describedby', ( el.getAttribute( 'aria-describedby' ) || '' ).replace( ' ' + el.id + '-err', '' ) );
		}
	}
	var uid = 0;
	function showError( el, msg ) {
		if ( ! el.id ) {
			el.id = 'sb-f' + ( ++uid );
		}
		clearError( el );
		var err = document.createElement( 'span' );
		err.id = el.id + '-err';
		err.className = 'desc sb-err';
		err.textContent = msg;
		el.closest( '.row, td' ).appendChild( err );
		el.setAttribute( 'aria-invalid', 'true' );
		el.setAttribute( 'aria-describedby', ( ( el.getAttribute( 'aria-describedby' ) || '' ) + ' ' + err.id ).trim() );
	}

	// admin-ajax answers -1 to a failed nonce and 0 to a logged-out request: the session is gone, so retrying cannot work.
	function expired( text ) {
		return '-1' === text.trim() || '0' === text.trim();
	}
	// The reply's JSON. Hosts that print PHP notices put HTML in front of it, so it may follow other output,
	// but nothing may follow it (consent.js savedJson). A body with no JSON (a proxy's HTML error page) throws.
	function json( s ) {
		try {
			return JSON.parse( s );
		} catch ( e ) {
			// The first '{' or '[' from which the rest parses: the outer answer, never one nested inside it (licenseData).
			// Not only {"success": Reviews' update_api_key echoes {"apikey":...}.
			for ( var re = /[{[]/g, m; ( m = re.exec( s ) ); ) {
				try {
					return JSON.parse( s.slice( m.index ) );
				} catch ( x ) {}
			}
			throw e;
		}
	}
	// No time limit: license handlers can take minutes and still succeed (store calls wait up to 60 s, the TikTok and
	// Reviews relay up to 120 s, retried once), as the released pages' bare fetch waited for them.
	// noreply: 'ok' or 'fail', what a handler that answers nothing (admin-ajax's own 200 "0") meant on the released
	// page (YouTube Disconnect account removes and returns; Facebook Reset storage returns when it could not rebuild).
	// A logged-out "0" comes with a 400, so it still reads as an expired session.
	function post( data, noreply ) {
		var body = data instanceof FormData ? data : new URLSearchParams( data );
		return fetch( cfg.ajax_url, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.text().then( function ( s ) {
				if ( noreply && 200 === r.status && '0' === s.trim() ) {
					return { success: 'ok' === noreply };
				}
				if ( expired( s ) ) {
					throw { expired: true };
				}
				if ( 403 === r.status ) {
					// The temporary support login's refusal (TempLogin::fence), or a handler's own: its JSON message when it
					// sends one (Social Wall's "Invalid nonce"), else t.denied (a proxy's HTML 403 page).
					var said = '';
					try {
						var j = json( s );
						said = j && ( 'string' === typeof j.data ? j.data : j.data && j.data.message );
					} catch ( x ) {}
					said = 'string' === typeof said ? said.trim() : '';
					throw { denied: true, message: said !== t.denied ? said : '' }; // the fence sends t.denied's own words
				}
				return json( s );
			} );
		} );
	}
	// What a waiting control reads while its request runs ("Activating..."), from the kind of action it is.
	function busyText( btn ) {
		var kind = btn.dataset.sbKind || '';
		var act = btn.dataset.sbAction || '';
		if ( btn === save ) {
			return t.saving;
		}
		var byKind = { activate: t.activating, deactivate: t.deactivating, test: t.testing, check: t.checking };
		if ( byKind[ kind ] ) {
			return byKind[ kind ];
		}
		// License links carry no kind: "Recheck license" read "Working...".
		if ( /^\s*(re)?check/i.test( btn.textContent ) ) {
			return t.checking;
		}
		if ( /^\s*test/i.test( btn.textContent ) ) {
			return t.testing;
		}
		if ( btn.dataset.sbDownload || /export/.test( act ) ) {
			return t.exporting;
		}
		if ( /import/.test( act ) ) {
			return t.importing;
		}
		// By the label too: "Refresh now" and "Refresh previews" run clear_all_caches / clear_*_cache actions.
		if ( /refresh|clear_cache|cache_clear/.test( act ) || /^\s*refresh/i.test( btn.textContent ) ) {
			return t.refreshing;
		}
		if ( /reset|clear|delete|remove/.test( act ) ) {
			return t.resetting;
		}
		return t.working;
	}
	// The label is the button's last text with words in it (some buttons carry an icon before it).
	function labelNode( btn ) {
		var nodes = [].filter.call( btn.childNodes, function ( n ) {
			return 3 === n.nodeType && n.nodeValue.trim();
		} );
		return nodes[ nodes.length - 1 ] || null;
	}
	function busy( btn, on ) {
		if ( on ) {
			btn.sbHadFocus = document.activeElement === btn;
		}
		// Disabling a focused button drops focus to the page while the request runs: a focused one stays focusable,
		// aria-disabled, and its clicks are ignored while aria-busy (the click and Save handlers check it).
		if ( on && btn.sbHadFocus ) {
			btn.setAttribute( 'aria-disabled', 'true' );
		} else {
			btn.disabled = on;
		}
		if ( ! on ) {
			btn.removeAttribute( 'aria-disabled' );
		}
		if ( ! on && btn.sbHadFocus && ( ! document.activeElement || document.body === document.activeElement ) ) {
			btn.focus();
		}
		btn.setAttribute( 'aria-busy', on ? 'true' : 'false' );
		var label = labelNode( btn );
		if ( on && label && undefined === btn.sbLabel && busyText( btn ) ) {
			btn.sbLabel = label.nodeValue;
			label.nodeValue = busyText( btn );
		} else if ( ! on && undefined !== btn.sbLabel ) {
			if ( label ) {
				label.nodeValue = btn.sbLabel;
			}
			delete btn.sbLabel;
		}
		if ( on ) {
			say( t.busy );
		}
	}
	// Sized once, on its first layout (before paint), for the wider of its idle and busy look: the busy label
	// ("Activating...") and its spinner never resize the button or move its neighbours.
	// Layout size, not the painted one (a scaling animation would shrink it).
	function box( el, side ) {
		var cs = window.getComputedStyle( el );
		var ends = 'width' === side ? [ 'Left', 'Right' ] : [ 'Top', 'Bottom' ];
		return parseFloat( cs[ side ] ) + ( 'border-box' === cs.boxSizing ? 0 : ends.reduce( function ( sum, e ) {
			return sum + parseFloat( cs[ 'padding' + e ] ) + parseFloat( cs[ 'border' + e + 'Width' ] );
		}, 0 ) );
	}
	function hold( btn ) {
		var ro = new ResizeObserver( function () {
			if ( ! btn.offsetWidth ) {
				return; // in a hidden tab: measured when it shows
			}
			ro.disconnect();
			if ( 'inline' === window.getComputedStyle( btn ).display ) {
				btn.style.display = 'inline-block'; // a link (Recheck, Test Connection): min-width needs a box
			}
			var c = btn.cloneNode( true );
			c.removeAttribute( 'id' );
			c.style.cssText = 'position:absolute;visibility:hidden;width:auto;min-width:0;white-space:nowrap';
			btn.after( c );
			var idle = [ box( c, 'width' ), box( c, 'height' ) ];
			var label = labelNode( c );
			c.setAttribute( 'aria-busy', 'true' );
			if ( label && busyText( btn ) ) {
				label.nodeValue = busyText( btn );
			}
			var wait = [ box( c, 'width' ), box( c, 'height' ) ];
			c.remove();
			btn.style.minWidth = Math.ceil( Math.max( idle[ 0 ], wait[ 0 ] ) ) + 'px';
			btn.style.minHeight = Math.ceil( Math.max( idle[ 1 ], wait[ 1 ] ) ) + 'px';
			btn.style.justifyContent = 'center';
		} );
		ro.observe( btn );
	}
	each( '[data-sb-save], [data-sb-action], [data-sb-license], [data-sb-personal]', function ( el ) {
		if ( /^(BUTTON|A)$/.test( el.tagName ) ) {
			hold( el );
		}
	} );
	// Stored license keys that were emptied: Save removes them (see the click handler).
	function emptiedKeys() {
		return Array.prototype.filter.call( root.querySelectorAll( '[data-sb-license-key][data-sb-stored][data-sb-remove]' ), function ( el ) {
			return '' === el.value.trim();
		} );
	}

	save && save.addEventListener( 'click', function () { // no Save on a page with nothing to save (Feed Analytics)
		if ( 'true' === save.getAttribute( 'aria-busy' ) ) {
			return; // a save already running (busy() keeps a focused Save focusable)
		}
		// Emptied stored license keys: the old Save removed them (plugins whose map allows it mark the field; Facebook extension rows name themselves).
		// An API key typed but never added (Reviews, YouTube): the row's own button stores it, Save never does. Say so
		// and keep the key in the field, instead of "No changes to save." and a reload that loses it.
		var pending = [].filter.call( root.querySelectorAll( 'input[data-sb-param]' ), function ( p ) {
			return /api_?key/i.test( p.dataset.sbParam ) && p.value.trim() && -1 === p.value.indexOf( '\u2022' ) && p.value !== p.defaultValue;
		} )[ 0 ];
		if ( pending ) {
			var addBtn = pending.closest( '.ctl' ) && pending.closest( '.ctl' ).querySelector( 'button[data-sb-action]' ); // the button Enter runs: Add, or Update once a key is stored
			report( save, t.keypending.replace( '%s', addBtn ? addBtn.textContent.trim() : t.add ), true );
			select( document.getElementById( pending.closest( '[role=tabpanel]' ).getAttribute( 'aria-labelledby' ) ) ); // its tab may be hidden
			pending.focus();
			return;
		}
		var rmKeys = emptiedKeys();
		var removing = rmKeys.length > 0;
		if ( ! dirty && ! removing && ! root.dataset.sbAlways ) {
			report( save, t.unchanged ); // every field still holds what the page loaded with
			return;
		}
		if ( ! removing ) {
			saveFields( false );
			return;
		}
		busy( save, true );
		rmKeys.reduce( function ( prev, el ) {
			return prev.then( function ( res ) {
				return res && ! res.success ? res : post( { action: 'sb_settings_license_' + root.dataset.plugin, target: 'remove', nonce: cfg.nonce, extension_name: el.dataset.sbRemove || '' } ).then( function ( r ) {
					if ( r && r.success ) {
						el.removeAttribute( 'data-sb-stored' ); // gone: a later failure must not make the next Save remove it again
					}
					return r;
				} );
			} );
		}, Promise.resolve( null ) )
			.then( function ( res ) {
				if ( ! res || ! res.success ) {
					busy( save, false );
					report( save, unsaved( t.failed ), true );
					return;
				}
				try {
					window.sessionStorage.setItem( 'sbLicenseMsg', t.licenseremoved ); // shown in the license card after the reload
				} catch ( e ) {}
				if ( dirty ) {
					saveFields( true );
				} else {
					location.reload();
				}
			} )
			.catch( function ( e ) {
				busy( save, false );
				report( save, unsaved( e && e.expired ? t.expired : ( e && e.denied ? ( e.message || t.denied ) : t.failed ) ), true );
			} );
	} );
	// A failed Save keeps the unsaved-changes state (and the Leave prompt): its message says so, as only a saved answer clears it.
	function unsaved( msg ) {
		return dirty ? msg + ' ' + t.dirty : msg;
	}
	// Preview of the next check while the schedule selects change, before saving. The server prints the line from the
	// real event with the site timezone offset (data-sb-off, seconds), time format (data-sb-fmt) and wording (data-sb-tpl).
	// Every interval value a plugin stores (IG, FB, X, YT maps). X's 2hour runs hourly: its cron updater schedules every value but 12/24 hours and 30 minutes as hourly.
	var EVERY = { '30mins': 1800, '1hour': 3600, '2hour': 3600, '12hours': 43200, '24hours': 86400 };
	function phpTime( fmt, d ) {
		var h = d.getUTCHours(), m = d.getUTCMinutes(), p2 = function ( n ) {
			return ( n < 10 ? '0' : '' ) + n;
		};
		var map = { g: h % 12 || 12, G: h, h: p2( h % 12 || 12 ), H: p2( h ), i: p2( m ), s: '00', a: h < 12 ? 'am' : 'pm', A: h < 12 ? 'AM' : 'PM' };
		return fmt.replace( /\\(.)|(.)/g, function ( x, esc, c ) {
			return esc || ( c in map ? map[ c ] : c );
		} );
	}
	// every: seconds; hour/pm: the "at" time (null when the interval has none); now in ms.
	function nextCheck( every, hour, pm, off, now ) {
		var t = now / 1000;
		if ( null === hour ) {
			return Math.ceil( ( t + every ) / 60 ) * 60;
		}
		var day = Math.floor( ( t + off ) / 86400 ) * 86400 - off; // midnight of today in the site timezone
		var at = day + ( ( hour % 12 ) + ( pm ? 12 : 0 ) ) * 3600;
		while ( at <= t ) {
			at += every;
		}
		return at;
	}
	function previewNext( el ) {
		var row = el.closest( '.row' ), line = row && row.querySelector( '.nextcheck[data-sb-tpl]' );
		var sel = row && row.querySelector( 'select[data-sb-times]' );
		if ( ! line || ! sel || ! EVERY[ sel.value ] ) {
			return false;
		}
		var off = parseInt( line.dataset.sbOff, 10 ) || 0, hour = null, pm = false;
		if ( sel.dataset.sbTimes.split( ' ' ).indexOf( sel.value ) > -1 ) {
			each( '.timeset select', function ( s ) {
				if ( /^(am|pm)$/i.test( s.value ) ) {
					pm = 'pm' === s.value.toLowerCase();
				} else {
					hour = parseInt( s.value, 10 );
				}
			}, row );
			if ( null === hour || isNaN( hour ) ) {
				return false;
			}
		}
		var now = Date.now(), at = nextCheck( EVERY[ sel.value ], hour, pm, off, now );
		var same = Math.floor( ( at + off ) / 86400 ) === Math.floor( ( now / 1000 + off ) / 86400 );
		var text = line.dataset.sbTpl.replace( '%1$s', phpTime( line.dataset.sbFmt, new Date( ( at + off ) * 1000 ) ) ).replace( '%2$s', same ? line.dataset.sbToday : line.dataset.sbTomorrow );
		line.lastChild.textContent = ' ' + text; // the clock icon stays
		return line;
	}
	// "Next check at ..." is worked out on the server from the stored schedule: after the schedule changes, take the
	// line from a fresh copy of the page (each line sits in its row's description, same id on every render).
	// keep: lines worked out here from the saved schedule. Right after a save the server may still hold the old event
	// (a past time until cron runs it), so those stay as computed.
	function refreshNext( keep ) {
		fetch( location.href, { credentials: 'same-origin' } ).then( function ( r ) {
			return r.text();
		} ).then( function ( html ) {
			var fresh = new DOMParser().parseFromString( html, 'text/html' );
			each( '.nextcheck', function ( el ) {
				var desc = el.parentNode.id && fresh.getElementById( el.parentNode.id );
				var line = desc && desc.querySelector( '.nextcheck' );
				if ( line && ( ! keep || keep.indexOf( el ) < 0 ) ) {
					el.innerHTML = line.innerHTML;
				}
			} );
			each( '.rowstatus', function ( el ) {
				var lbl = el.parentNode.querySelector( '.lbl[id]' );
				var twin = lbl && fresh.getElementById( lbl.id );
				var line = twin && twin.parentNode.querySelector( '.rowstatus' );
				if ( line ) {
					el.innerHTML = line.innerHTML; // X Pro's "N daily updates left"
				}
			} );
		} ).catch( function () {} );
	}
	function saveFields( reloadAfter ) {
		var fields = {};
		var sent = {}; // every field as Save was pressed: an edit made while the save runs is not in this save
		each( '[data-sb-field]', function ( el ) {
			sent[ el.dataset.sbField ] = value( el );
			// Only what the user changed on this page is sent: a field left as loaded keeps whatever is stored now, so a
			// save from a second, older tab cannot undo a save made in another tab since (MCP write access relies on it too).
			if ( ! el.disabled && ! el.dataset.sbReadonly && ! el.readOnly && value( el ) !== base[ el.dataset.sbField ] ) {
				fields[ el.dataset.sbField ] = value( el );
				if ( el.closest( '.reveal[hidden], .timeset[hidden]' ) ) {
					// Hidden by its parent switch or select: still saved, as the released pages saved their whole model (Events sync
					// interval with sync off); a bad value nobody can see is dropped by the server instead of blocking the save.
					fields[ el.dataset.sbField + '@hidden' ] = '1';
				}
				if ( el.dataset.sbChangedOnly ) {
					fields[ el.dataset.sbField + '@loaded' ] = base[ el.dataset.sbField ]; // the server takes consent only as a change from this
				}
			}
		} );
		busy( save, true );
		say( t.saving );
		post( { action: cfg.action, nonce: cfg.nonce, fields: JSON.stringify( fields ) } )
			.then( function ( res ) {
				var errors = ( res.data && res.data.errors ) || {};
				var first = null;
				Object.keys( errors ).forEach( function ( k ) {
					var el = root.querySelector( '[data-sb-field="' + k.replace( /"/g, '\\"' ) + '"]' );
					if ( el ) {
						showError( el, errors[ k ] );
						first = first || el;
					}
				} );
				if ( first ) {
					select( document.getElementById( first.closest( '[role=tabpanel]' ).getAttribute( 'aria-labelledby' ) ) );
					first.focus();
					report( save, unsaved( t.invalid ), true );
				} else if ( res.success ) {
					// The server's values (cleaned, or kept as stored) replace what was typed, and become the new baseline.
					// A field edited while the save ran keeps the newer text and stays unsaved, against what is stored now.
					var shown = [];
					var vals = ( res.data && res.data.values ) || {};
					var edited = {};
					var left = false;
					each( '[data-sb-field]', function ( el ) {
						if ( value( el ) !== sent[ el.dataset.sbField ] ) {
							edited[ el.dataset.sbField ] = true;
						}
					} );
					Object.keys( vals ).forEach( function ( k ) {
						var el = root.querySelector( '[data-sb-field="' + k.replace( /"/g, '\\"' ) + '"]' );
						if ( el && ! edited[ k ] && value( el ) !== vals[ k ] ) {
							'checkbox' === el.type ? ( el.checked = 'on' === vals[ k ] ) : ( el.value = vals[ k ] );
							shown.push( el );
						}
					} );
					each( '[data-sb-field]:not([data-sb-readonly]):not([readonly])', function ( el ) {
						var k = el.dataset.sbField;
						if ( edited[ k ] ) {
							base[ k ] = k in vals ? vals[ k ] : ( k in fields ? fields[ k ] : base[ k ] );
							left = left || value( el ) !== base[ k ];
						} else {
							base[ k ] = value( el );
						}
					} );
					shown.forEach( function ( el ) {
						el.dispatchEvent( new Event( 'change', { bubbles: true } ) ); // reveals, locks and override marks follow
					} );
					setDirty( left );
					report( save, Object.keys( fields ).length ? t.saved : t.unchanged ); // X posts an untouched Save (always_effects): nothing changed still says so
					var moved = false, kept = [];
					Object.keys( fields ).forEach( function ( k ) {
						var el = root.querySelector( '[data-sb-field="' + k.replace( /"/g, '\\"' ) + '"]' );
						if ( el && el.closest( '.row' ) && el.closest( '.row' ).querySelector( '.nextcheck' ) ) {
							moved = true;
							kept.push( previewNext( el ) ); // ponytail: browser clock, not the cron event; a reload shows the event itself
						}
					} );
					if ( moved && ! reloadAfter ) {
						refreshNext( kept );
					}
					if ( reloadAfter ) {
						location.reload(); // the license card shows its new state
					}
				} else {
					report( save, unsaved( t.failed ), true );
				}
			} )
			.catch( function ( e ) {
				report( save, unsaved( e && e.expired ? t.expired : ( e && e.denied ? ( e.message || t.denied ) : t.failed ) ), true ); // unsaved values stay on screen
			} )
			.finally( function () {
				busy( save, false );
			} );
	}

	// Styled confirm on a native <dialog>: modal, focus kept inside, Escape cancels, focus returns to the opener.
	function ask( text, okLabel ) {
		return new Promise( function ( done ) {
			var opener = document.activeElement;
			var dlg = document.createElement( 'dialog' );
			dlg.className = 'sb-confirm';
			dlg.setAttribute( 'role', 'alertdialog' );
			dlg.setAttribute( 'aria-modal', 'true' );
			dlg.setAttribute( 'aria-labelledby', 'sb-confirm-text' );
			dlg.innerHTML = '<button type="button" class="sb-confirm-x" value="">&times;</button><p id="sb-confirm-text"></p><div class="sb-confirm-act"><button type="button" class="btn" value=""></button><button type="button" class="btn primary danger" value="yes"></button></div>';
			dlg.querySelector( 'p' ).textContent = text;
			dlg.querySelector( '.sb-confirm-x' ).setAttribute( 'aria-label', t.close );
			// A click on the backdrop (outside the dialog box) cancels, like the nav dialogs.
			dlg.addEventListener( 'click', function ( e ) {
				var r = dlg.getBoundingClientRect();
				if ( e.target === dlg && ( e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom ) ) {
					dlg.close( '' );
				}
			} );
			var all = dlg.querySelectorAll( 'button' );
			all[ 0 ].addEventListener( 'click', function () {
				dlg.close( '' );
			} );
			var btns = dlg.querySelectorAll( '.sb-confirm-act button' );
			btns[ 0 ].textContent = t.cancel;
			btns[ 1 ].textContent = okLabel;
			btns.forEach( function ( b ) {
				b.addEventListener( 'click', function () {
					dlg.close( b.value );
				} );
			} );
			dlg.addEventListener( 'close', function () {
				done( 'yes' === dlg.returnValue );
				setTimeout( function () {
					dlg.remove(); // after the close animation
				}, 250 );
				if ( opener && opener.focus ) {
					opener.focus();
				}
			} );
			root.appendChild( dlg );
			dlg.showModal();
			btns[ 0 ].focus(); // the safe answer is the default
		} );
	}

	// Plugin actions, links, copy, translations, license.
	root.addEventListener( 'click', function ( e ) {
		var el = e.target.closest( 'button, a' );
		if ( ! el || ! root.contains( el ) ) {
			return;
		}
		if ( 'true' === el.getAttribute( 'aria-busy' ) ) {
			e.preventDefault(); // busy() kept it focusable: one run at a time, as a disabled button gave
			return;
		}
		var d = el.dataset;
		if ( undefined !== d.sbUnmask ) {
			var input = el.previousElementSibling;
			var shown = 'password' === input.type;
			input.type = shown ? 'text' : 'password';
			el.textContent = shown ? t.hide : t.show;
			return;
		}
		if ( d.sbConfirm && ! el.sbConfirmed ) {
			e.preventDefault();
			ask( d.sbConfirm, d.sbConfirmOk || el.textContent.trim() || t.confirm ).then( function ( ok ) {
				if ( ok ) {
					el.sbConfirmed = true; // run the action as if clicked, past this question
					el.click();
					el.sbConfirmed = false;
				}
			} );
			return;
		}
		if ( d.sbReveal && 'BUTTON' === el.tagName && ! el.matches( '[role=switch]' ) ) {
			var band = document.getElementById( d.sbReveal );
			band.hidden = ! band.hidden;
			el.setAttribute( 'aria-expanded', band.hidden ? 'false' : 'true' );
		} else if ( d.sbHref ) {
			if ( el.classList.contains( 'srcadd' ) ) {
				// The builder's connect flow can take seconds to load: say so, as Facebook's builder does.
				var wait = document.createElement( 'dialog' );
				wait.className = 'sb-confirm sb-wait';
				wait.setAttribute( 'aria-live', 'polite' );
				wait.innerHTML = '<p></p>';
				wait.querySelector( 'p' ).textContent = t.redirecting;
				wait.addEventListener( 'cancel', function ( ev ) {
					ev.preventDefault();
				} );
				root.appendChild( wait );
				wait.showModal();
				window.addEventListener( 'pageshow', function () {
					wait.remove(); // Back restores this page from the cache with the dialog still open
				}, { once: true } );
			}
			location.href = d.sbHref;
		} else if ( d.sbClear ) {
			// Remove legacy code: empty the frozen box so Save sends '' (the only value the server takes for it).
			var code = root.querySelector( 'textarea[data-sb-field="' + d.sbClear + '"]' );
			if ( code ) {
				base[ code.dataset.sbField ] = code.value; // frozen fields are left out of the snapshot: give it the loaded value, so emptying it counts as a change
				code.readOnly = false;
				code.value = '';
				code.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				el.disabled = true;
				code.focus(); // disabling the button drops focus to the page: the emptied box it acted on takes it
				report( el, t.removed );
			}
		} else if ( d.sbCopy ) {
			// The editable legacy code box when shown (copies what is typed), else the hidden stored copy.
			var src = root.querySelector( 'textarea[data-sb-field="' + d.sbCopy + '"]' ) || root.querySelector( '[data-sb-copy-src="' + d.sbCopy + '"]' );
			var copied = function () {
				report( el, t.copied );
			};
			var legacy = function () {
				// No async clipboard (plain http, older browsers): the old textarea copy. The source is often a
				// hidden textarea, which cannot be selected, so copy from a new one; failing, say so (never silent).
				// Inside the open dialog: an open modal makes the rest of the page inert, where the copy takes nothing
				// yet still returns true, so a box that did not take the focus (nothing selected) is a failure too.
				var was = document.activeElement;
				var ta = document.createElement( 'textarea' );
				ta.value = src.value;
				ta.style.cssText = 'position:fixed;top:0;opacity:0';
				( el.closest( 'dialog' ) || document.body ).appendChild( ta );
				ta.select();
				var ok = false;
				try {
					ok = document.activeElement === ta && document.execCommand( 'copy' );
				} catch ( e ) {}
				ta.remove();
				if ( was && was.focus ) {
					was.focus();
				}
				if ( ok ) {
					copied();
				} else {
					report( el, t.copyfail, true );
				}
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( src.value ).then( copied, legacy );
			} else {
				legacy();
			}
		} else if ( undefined !== d.sbReset ) {
			each( 'input', function ( i ) {
				// The default text, so the feed prints it; a field emptied by hand still saves ''. The map default when it
				// differs from the placeholder (X Reposts: "Retweeted"), else the placeholder.
				i.value = undefined !== i.dataset.sbDefault ? i.dataset.sbDefault : i.placeholder;
				i.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}, el.closest( 'tr' ) );
			el.closest( 'tr' ).querySelector( 'input' ).focus(); // the button hides once the row is back to default
		} else if ( el.classList.contains( 'transtoggle' ) ) {
			var open = 'true' !== el.getAttribute( 'aria-expanded' );
			el.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			document.getElementById( el.getAttribute( 'aria-controls' ) ).hidden = ! open;
			el.closest( '.seccard' ).classList.toggle( 'transopen', open );
			el.querySelector( 'span' ).textContent = open ? t.fewer : t.more.replace( '%d', d.sbTotal );
		} else if ( d.sbDialog ) {
			document.getElementById( d.sbDialog ).showModal(); // native modal: focus trapped, Escape closes, focus returns
		} else if ( undefined !== d.sbDialogClose ) {
			el.closest( 'dialog' ).close();
		} else if ( d.sbPersonal ) {
			var pa = el.closest( 'dialog' );
			var form = new FormData();
			form.append( 'action', d.sbPersonal );
			form.append( root.dataset.sbNonceField, root.dataset.sbNonce );
			Object.entries( JSON.parse( d.sbArgs ) ).forEach( function ( kv ) {
				form.append( kv[ 0 ], kv[ 1 ] );
			} );
			form.append( 'bio', pa.querySelector( '[data-sb-bio]' ).value );
			if ( pa.querySelector( '[data-sb-avatar]' ).files[ 0 ] ) {
				form.append( 'avatar', pa.querySelector( '[data-sb-avatar]' ).files[ 0 ] );
			}
			run( el, form, true );
		} else if ( d.sbAction ) {
			var args = { action: d.sbAction };
			args[ root.dataset.sbNonceField ] = root.dataset.sbNonce;
			if ( d.sbArgs ) {
				Object.assign( args, JSON.parse( d.sbArgs ) );
			}
			if ( /^sb_settings_(export|deprecated)_/.test( d.sbAction ) ) {
				args.nonce = cfg.nonce; // the shared endpoints check the page nonce
			}
			var masked = false;
			each( '[data-sb-param]', function ( p ) {
				// Remove posts its own value for the field (an empty key), not the mask the field shows.
				if ( ! ( args.removeApiKey && p.dataset.sbParam in args ) ) {
					args[ p.dataset.sbParam ] = p.value;
				}
				masked = masked || p.value.indexOf( '\u2022' ) > -1;
			}, el.closest( '.ctl' ) || el.parentNode );
			if ( masked && ! args.removeApiKey ) { // Remove acts on the stored key, whatever the field shows
				report( el, t.same ); // the stored secret is unchanged; never post the mask as a value
				return;
			}
			var blank = null;
			each( 'input[data-sb-param]', function ( p ) {
				blank = blank || ( /api_?key/i.test( p.dataset.sbParam ) && ! p.value.trim() ? p : null );
			}, el.closest( '.ctl' ) || el.parentNode );
			if ( blank && ! args.removeApiKey ) { // Add with an empty key field: say so, send nothing
				report( el, t.apikey, true );
				blank.setAttribute( 'aria-invalid', 'true' );
				blank.addEventListener( 'input', function () {
					blank.removeAttribute( 'aria-invalid' );
				}, { once: true } );
				blank.focus();
				return;
			}
			if ( d.sbDownload ) {
				// POST like the old pages (some export handlers read $_POST only), then save the body as a file.
				var empty = false;
				each( '[data-sb-param]', function ( p ) {
					empty = empty || '' === p.value;
				}, el.closest( '.ctl' ) || el.parentNode );
				if ( empty ) {
					report( el, t.pick, true ); // nothing selected to export
					return;
				}
				busy( el, true );
				// A nonce refusal (a page open past the nonce's life): the handlers answer -1, {"success":false} (Instagram)
				// or nothing (Facebook). Take this page's nonces from a fresh copy of it and ask once more, so the file
				// still comes; no fresh page (the login screen) means the session itself is gone.
				var again = function () {
					return fetch( location.href, { credentials: 'same-origin' } ).then( function ( r ) {
						return r.text();
					} ).then( function ( html ) {
						var fresh = new DOMParser().parseFromString( html, 'text/html' );
						var page = fresh.getElementById( 'sb-settings' );
						var btn = fresh.querySelector( 'button[data-sb-download][data-sb-action="' + d.sbAction + '"]' );
						var c = /var sb_settings = (\{.*\});/.exec( html );
						if ( ! page || ! btn || ! c ) {
							return false;
						}
						root.dataset.sbNonce = page.dataset.sbNonce;
						cfg.nonce = JSON.parse( c[ 1 ] ).nonce; // Save and the license calls use it too
						args[ root.dataset.sbNonceField ] = root.dataset.sbNonce; // in the order the click built them
						if ( btn.dataset.sbArgs ) {
							el.dataset.sbArgs = btn.dataset.sbArgs; // Facebook Lite's own export nonce
							Object.assign( args, JSON.parse( btn.dataset.sbArgs ) );
						}
						if ( /^sb_settings_export_/.test( d.sbAction ) ) {
							args.nonce = cfg.nonce;
						}
						return get( true );
					} );
				};
				// Some plugin handlers read $_GET (Instagram, Facebook, X), the rest $_POST.
				var get = function ( retried ) {
					return fetch( 'get' === d.sbMethod ? cfg.ajax_url + '?' + new URLSearchParams( args ) : cfg.ajax_url, 'get' === d.sbMethod ? { credentials: 'same-origin' } : { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( args ) } )
						.then( function ( r ) {
							return r.text().then( function ( s ) {
								return { r: r, s: s, retried: retried };
							} );
						} );
				};
				get( false )
					.then( function ( a ) {
						var cd = a.r.headers.get( 'Content-Disposition' ) || '';
						var j = null;
						try {
							j = json( a.s );
						} catch ( e ) {}
						if ( ! a.retried && ! cd && ( expired( a.s ) || '' === a.s.trim() || ( a.r.ok && j && false === j.success ) ) ) {
							return again().then( function ( b ) {
								return b || { r: a.r, s: '-1', retried: true }; // no fresh page: the session is gone
							} );
						}
						return a;
					} )
					.then( function ( res ) {
						var r = res.r;
						var s = res.s;
						var j = null;
						try {
							j = json( s );
						} catch ( e ) {}
						if ( ! r.ok ) {
							report( el, expired( s ) ? t.expired : ( 403 === r.status ? t.denied : failed( el ) ), true ); // never save an error page as the export file
							return;
						}
						var cd = r.headers.get( 'Content-Disposition' ) || '';
						var m = cd.match( /filename\s*=\s*"?([^";]+)"?/ ); // Facebook and X send `filename = name`, with spaces
						var name = '1' !== d.sbDownload ? d.sbDownload.replace( /\{(\w+)\}/g, function ( x, k ) {
							return args[ k ] || '';
						} ) : 'export.json';
						// No file sent: a session gone, an empty answer or the handler's own {success:false} is a failure, never the export file.
						if ( ! cd && ( expired( s ) || '' === s.trim() || ( j && false === j.success ) ) ) {
							report( el, expired( s ) ? t.expired : failed( el ), true );
							return;
						}
						if ( d.sbUnwrap ) {
							j = j && j.data && undefined === j[ d.sbUnwrap ] ? j.data : j;
						}
						var b = new Blob( [ d.sbUnwrap ? JSON.stringify( j[ d.sbUnwrap ] ) : s ], { type: 'application/json' } );
						var a = document.createElement( 'a' );
						a.href = URL.createObjectURL( b );
						a.download = m && '1' === d.sbDownload ? m[ 1 ].trim() : name;
						document.body.appendChild( a );
						a.click();
						a.remove();
						report( el, t.exported );
					} )
					.catch( function () {
						report( el, failed( el ), true );
					} )
					.finally( function () {
						busy( el, false );
					} );
				return;
			}
			if ( d.sbUpload ) {
				var file = document.createElement( 'input' );
				file.type = 'file';
				file.accept = '.json,application/json';
				file.addEventListener( 'change', function () {
					var form = new FormData();
					Object.keys( args ).forEach( function ( k ) {
						form.append( k, args[ k ] );
					} );
					form.append( d.sbUpload, file.files[ 0 ] );
					run( el, form, false, t.importfailed );
				} );
				file.click();
				return;
			}
			// API key rows: after Add/Update/Remove the page reloads into the new stored state (masked key + Remove, or empty + Add).
			var keyRow = !! ( el.closest( '.ctl' ) && el.closest( '.ctl' ).querySelector( 'input[data-sb-param]' ) );
			if ( keyRow ) {
				el.dataset.sbDone = args.removeApiKey ? t.keyremoved : t.keysaved;
			}
			run( el, args, el.classList.contains( 'del' ) || !! d.sbReload || keyRow, d.sbFail );
		} else if ( d.sbLicense ) {
			e.preventDefault();
			var state = el.closest( '.lstate' );
			var key = state.querySelector( '[data-sb-license-key]' );
			// A typed key goes straight to the plugin; otherwise our endpoint runs the action with the stored key,
			// which the page never prints (recheck, test, deactivate).
			var typed = key ? licenseTyped( key.value, key.hasAttribute( 'data-sb-stored' ) ) : '';
			var stored = key && key.hasAttribute( 'data-sb-stored' ) && ! typed && -1 !== key.value.indexOf( '\u2022' );
			// Activate and Install Pro need the key the field asks for. Recheck license with no key has nothing to check:
			// Social Wall's handler would activate an empty key and the store answers "no activations left".
			if ( key && ! typed && ! stored && ( 'BUTTON' === el.tagName || 'recheck' === d.sbKind ) ) {
				report( el, t.licensekey, true );
				return;
			}
			var largs = typed ? { action: d.sbLicense, license_key: typed } : { action: 'sb_settings_license_' + root.dataset.plugin, target: d.sbLicense, nonce: cfg.nonce };
			if ( typed ) {
				largs[ root.dataset.sbNonceField ] = root.dataset.sbNonce;
			}
			if ( d.sbArgs ) {
				Object.assign( largs, JSON.parse( d.sbArgs ) );
			}
			run( el, largs, 'BUTTON' === el.tagName ); // Activate/Deactivate change the page state; Test and Recheck only report
		}
	} );
	// The key the user typed: the mask bullets never count, so a key typed onto the mask is used and the mask
	// alone means "the stored key" (empty here, our endpoint runs the action with it).
	function licenseTyped( value, stored ) {
		var v = ( value || '' ).trim();
		return stored ? v.replace( /\u2022/g, '' ).trim() : v;
	}
	// EDD error codes and license statuses, as every plugin's license handler passes them on.
	var licenseCodes = {
		missing: t.licenseinvalid,
		invalid: t.licenseinvalid,
		key_mismatch: t.licenseinvalid,
		license_not_activable: t.licenseinvalid,
		license_issue: t.licenseinvalid, // the X relay's code for a key it does not know ("Please make sure you have provided the right details.")
		invalid_item_id: t.licenseproduct,
		item_name_mismatch: t.licenseproduct,
		expired: t.licenseexpired,
		disabled: t.licensedisabled,
		revoked: t.licensedisabled,
		no_activations_left: t.licenselimit,
		site_inactive: t.licensesite
	};
	// License handlers answer in eight shapes: {success, data:{licenseStatus, licenseData}} (Instagram, Facebook, X,
	// YouTube, Social Wall), the relay's {success, data:{license}, license_status, license_info} (TikTok, Reviews),
	// {data:{license}} or {license} on recheck (X nests the EDD answer there), {data:{license_data}} (Feed Analytics)
	// and {data:{hasError}} or a bare {success} on test. Instagram even answers success with licenseStatus null.
	function license( res, btn ) {
		var d = res.data && 'object' === typeof res.data ? res.data : {};
		var card = btn.closest && btn.closest( '.lstate' );
		var said_ok = {};
		try {
			said_ok = JSON.parse( ( card && card.dataset.sbMsgs ) || '{}' ); // the plugin's released lines (map license.msgs)
		} catch ( e ) {}
		var info = d.licenseData || d.license_data || ( d.license && 'object' === typeof d.license ? d.license : null ) || res.license_info || {};
		var said = [ d.licenseStatus, res.license_status, d.license, res.license, info.license ];
		var status = said.filter( function ( s ) {
			return 'string' === typeof s && s;
		} )[ 0 ];
		// The TikTok/Reviews relay answers "already activated for this website" as success:false with
		// license valid, and the plugin stores it as active: that is a success, not a failure.
		// TikTok clears its license whatever the relay says, and answers {success:false, data:{license:"unknown"}} when the
		// store call failed: the key is gone here (reload to show it), but the store's failure is what the card says.
		var cleared = 'deactivate' === btn.dataset.sbKind && 'unknown' === status;
		// YouTube answers a recheck the store could not answer as success with the stored status and unreachable:true
		// (SMASH-2492): that is a failed check with the plugin's own sentence, not a fresh "License active".
		var bad = true === d.unreachable || ! res.local_state_cleared && 'valid' !== status && ( cleared || false === res.success || true === d.hasError || false === info.success ||
			( said.some( function ( s ) {
				return undefined !== s && ( null === s || 'object' !== typeof s ); // null or '' is a failed activation
			} ) && [ 'valid', 'deactivated', 'inactive' ].indexOf( status ) < 0 ) );
		if ( ! bad ) {
			// Reviews: nothing was active for this site's URL, so the plugin cleared its stale state (SMASH-1692).
			return res.local_state_cleared ? { status: status, stale: true, msg: t.licensestale } : { status: status, msg: said_ok[ btn.dataset.sbKind ] || { activate: t.licenseactive, deactivate: t.licenseoff, test: t.connected, recheck: t.licenseactive }[ btn.dataset.sbKind ] || t.done };
		}
		var text = d.message || res.message || info.message; // plugin copy only when it is a plain sentence (Reviews test, Feed Analytics, X recheck)
		// Lite Install Pro answers with its Upgrader's own lines (every plugin, same copy): say them as Pro's Activate does (F-03).
		// ponytail: matched on the English text; a translated plugin line still shows as the plugin wrote it.
		text = 'string' === typeof text && { 'This license is NOT valid.': t.licenseinvalid, 'This license is expired.': t.licenseexpired }[ text.trim() ] || text;
		var plain = 'string' === typeof text && text.indexOf( ' ' ) > 0 && text.indexOf( '<' ) < 0 && 'Server Error' !== text;
		// The server answered but named no reason: for Activate that is the key itself (TikTok's relay says "Server Error").
		// The Reviews relay puts the EDD code at the top level ({error: "missing"}), the others in license_info.
		// Feed Analytics passes the EDD code beside its own generic sentence, in data.error.
		var code = 'string' === typeof info.error ? info.error : ( 'string' === typeof res.error ? res.error : ( 'string' === typeof d.error && d.error ? d.error : status ) );
		// Lite Install Pro (*_maybe_upgrade_redirect): the released pages printed the upgrade check's own reason
		// (e.g. "Please install the PRO version manually."), not the Pro activate line.
		var own = /_maybe_upgrade_redirect$/.test( btn.dataset.sbLicense || '' ) ? undefined : said_ok[ btn.dataset.sbKind + '_fail' ]; // false: the released page said nothing, so not the plugin's text either
		return { bad: true, cleared: cleared, status: status, msg: licenseCodes[ code ] || licenseCodes[ status ] || ( false === own ? failed( btn ) : own ) ||
			( plain ? text : ( 'activate' === btn.dataset.sbKind ? t.licenseinvalid : failed( btn ) ) ) };
	}
	var lookTimer, lookGen = 0; // run()'s license poller, and the license run that owns it
	function run( btn, data, reload, fail ) {
		busy( btn, true );
		// A new license run stops the poller, also a look already in flight: a stale generation does nothing.
		var gen = btn.dataset.sbLicense ? ++lookGen : 0;
		if ( gen ) {
			window.clearTimeout( lookTimer );
		}
		post( data, btn.dataset.sbNoreply )
			.then( function ( res ) {
				var out = res && btn.dataset.sbLicense ? license( res, btn ) : null;
				// Other plugin handlers answer {success} or {data:{hasError}}, with their own message when they have one.
				// YouTube's API key check answers success with {data:{status:false, data:{error:{message}}}}.
				var rejected = res && res.data && false === res.data.status;
				var why = rejected && res.data.data && res.data.data.error && res.data.data.error.message;
				// YouTube stores a key Google could not judge (quota, 5xx, network) and says so with saved:true; a key Google
				// rejects is not stored (no saved flag), so it reports as rejected.
				var unverified = rejected && res.success && true === res.data.saved && t.keysaved === btn.dataset.sbDone;
				if ( unverified ) {
					btn.dataset.sbDone = t.keyunverified + ( why ? ' ' + why : '' );
					rejected = false;
				}
				// data-sb-ok "key=value": the handler answers 200 either way and only that key says it worked (Reviews API key Add: apikey valid).
				var ok = btn.dataset.sbOk && ! ( data instanceof FormData ) && 'true' !== data.removeApiKey ? btn.dataset.sbOk.split( '=' ) : null;
				// An import that answers success with its own data.success false (YouTube: the released page read that one).
				var unimported = btn.dataset.sbUpload && res && res.data && 'object' === typeof res.data && 'success' in res.data && true !== res.data.success;
				var bad = out ? out.bad : res && ( false === res.success || ( res.data && true === res.data.hasError ) || rejected || unimported || !! ( ok && String( res[ ok[ 0 ] ] ) !== ok[ 1 ] ) );
				// wp_send_json_error( 'text' ) puts the reason in data itself (TikTok's WPConsent installer).
				var msg = out ? out.msg : res && ( ( res.data && res.data.message ) || ( bad && 'string' === typeof res.data && res.data ) || res.message || ( rejected && why ) );
				var err = btn.closest( '.aihero' ) && btn.closest( '.aihero' ).querySelector( '[data-sb-error]' );
				if ( err && bad ) {
					say( err.textContent ); // AI Agents: its own "Couldn't install WPVibe" sentence, not one built from the label
					toast( err.textContent, true );
					return;
				}
				// A handler that answers a URL goes there (no "Done." toast first, the released pages showed none).
				var to = null;
				try {
					to = res && res.success && res.data && 'string' === typeof res.data.url ? new URL( res.data.url, location.href ) : null;
				} catch ( e ) {}
				if ( to && /^https?:$/.test( to.protocol ) ) { // never a javascript: or data: URL
					var go = function () {
						location.href = to.href; // e.g. TikTok Lite Install Pro, like the old page
					};
					if ( false === res.data.same_version ) {
						// Update Plugin to a newer version: the released pages asked first (Cancel / Update Anyway).
						ask( t.upgradeto + ' ' + ( res.data.remote_version || '' ) + '. ' + t.upgradebackup, t.upgradeanyway ).then( function ( ok ) {
							ok && go();
						} );
					} else {
						go();
					}
					return;
				}
				// A handler that did less than the button promises says so in data.doneMessage (X Pro with no daily updates left).
				var said = ! bad && res && res.data && 'string' === typeof res.data.doneMessage && res.data.doneMessage;
				report( btn, said || ( ! bad && btn.dataset.sbDone ) || ( 'string' === typeof msg && msg ? msg : ( bad ? fail || failed( btn ) : ( btn.dataset.sbUpload ? t.imported : t.done ) ) ), bad );
				if ( ! bad && /refresh|clear_cache|cache_clear/.test( btn.dataset.sbAction || '' ) && root.querySelector( '.nextcheck, .rowstatus' ) ) {
					refreshNext(); // Refresh now restarts the check schedule and spends X's daily updates (its meter)
				}
				if ( ! bad && btn.dataset.sbUpload ) {
					// An import added a feed or collection: refresh the export lists in place from a fresh copy of this page.
					// A list that was empty also gets its picker and Export button enabled again.
					fetch( location.href, { credentials: 'same-origin' } ).then( function ( r ) {
						return r.text();
					} ).then( function ( html ) {
						var fresh = new DOMParser().parseFromString( html, 'text/html' );
						each( 'select[data-sb-param="feed_id"], select[data-sb-param="collection_id"]', function ( sel ) {
							var next = fresh.querySelector( 'select[data-sb-param="' + sel.dataset.sbParam + '"]' );
							if ( next ) {
								sel.innerHTML = next.innerHTML;
								sel.disabled = next.disabled;
								each( 'button[data-sb-download]', function ( b ) {
									var nb = fresh.querySelector( 'button[data-sb-download][data-sb-action="' + b.dataset.sbAction + '"]' );
									b.disabled = next.disabled || !! ( nb && nb.disabled ); // still off for a user its handler refuses
								}, sel.closest( '.ctl' ) );
							}
						} );
					} ).catch( function () {} );
				}
				// Test/Recheck that activate as a side effect (Social Wall's old handlers do): show the new state.
				var shown = btn.closest( '.lstate' );
				// The released Recheck reloaded whenever the stored status changed (licenseChanged), an expired one too.
				// A Deactivate the plugin answered success to stored its new status even when the store said failed (X Pro): show it.
				var changed = res && res.success && res.data && ( true === res.data.licenseChanged || ( true === res.success && out && 'deactivate' === btn.dataset.sbKind && 'valid' !== out.status && shown && 'active' === shown.dataset.ls ) );
				if ( changed || ( reload || ( out && 'valid' === out.status && shown && 'active' !== shown.dataset.ls ) ) && ( ! bad || ( out && out.cleared ) ) ) {
					if ( out ) {
						try {
							window.sessionStorage.setItem( 'sbLicenseMsg', out.msg ); // the line stays readable after the reload
							bad && window.sessionStorage.setItem( 'sbLicenseBad', '1' );
						} catch ( e ) {}
					}
					else if ( btn.dataset.sbDone ) {
						try {
							window.sessionStorage.setItem( 'sbDoneMsg', btn.dataset.sbDone ); // toasted again after the reload
						} catch ( e ) {}
					}
					try {
						// Focus comes back to the same control after the reload, or to its card when that control is gone
						// (a removed source, WPVibe once installed), never to the page body.
						window.sessionStorage.setItem( 'sbFocus', JSON.stringify( [ btn.dataset.sbAction || '', [].indexOf.call( root.querySelectorAll( '.seccard' ), btn.closest( '.seccard' ) ) ] ) );
					} catch ( e ) {}
					window.setTimeout( function () {
						location.reload();
					}, btn.dataset.sbDone ? 1200 : 0 ); // let a specific success line be read first
				}
			} )
			.catch( function ( e ) {
				if ( e && ( e.expired || e.denied ) ) {
					report( btn, e.expired ? t.expired : ( e.message || t.denied ), true );
					return;
				}
				var card = btn.dataset.sbLicense && btn.closest( '.lstate' );
				if ( card ) {
					// No readable answer (a proxy's 504/524 page cuts the request at about 60 s) while the server goes on
					// and may still save the license: fresh copies of the page say what is stored, every 15 s for
					// 5 minutes (the slowest handler, Reviews, takes about 245 s), and a changed state reloads into it.
					// One poller per page: a later license run ends this one. Unsaved edits are not thrown away by a reload.
					var lid = card.dataset.sbLid;
					// The state and the relay line (PR 47's "Try again" on an active card): a relay step finished while the
					// card stays active changes only that line, and the fresh page shows it as the released reload did.
					var seen = function ( c ) {
						var relay = c.querySelector( '#' + lid + '-relay' );
						return c.dataset.ls + '|' + ( relay ? relay.textContent : '' );
					};
					var look = function ( left ) {
						if ( gen !== lookGen ) {
							return;
						}
						var next = function () {
							if ( gen !== lookGen ) {
								return;
							}
							if ( left > 0 ) {
								lookTimer = window.setTimeout( look, 15000, left - 1 );
							} else {
								report( btn, fail || failed( btn ), true ); // 5 minutes and nothing stored: now it failed
							}
						};
						fetch( location.href, { credentials: 'same-origin' } ).then( function ( r ) {
							return r.text();
						} ).then( function ( html ) {
							if ( gen !== lookGen ) {
								return;
							}
							var fresh = new DOMParser().parseFromString( html, 'text/html' ).querySelector( '.lstate[data-sb-lid="' + lid + '"]' );
							if ( ! fresh || seen( fresh ) === seen( card ) ) {
								return next();
							}
							if ( dirty ) {
								toast( t.licensereload, true );
							} else {
								location.reload();
							}
						} ).catch( next );
					};
					look( 20 );
					// The server may still store it: neutral until the poller knows, never a failure the next reload contradicts.
					report( btn, t.licensechecking );
					return;
				}
				var err = btn.closest( '.aihero' ) && btn.closest( '.aihero' ).querySelector( '[data-sb-error]' );
				if ( err ) {
					say( err.textContent );
					toast( err.textContent, true );
					return;
				}
				report( btn, fail || failed( btn ), true );
			} )
			.finally( function () {
				busy( btn, false );
			} );
	}
}() );
