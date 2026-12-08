( () => {
	const config = window.twinpost || {};

	/* One-click Duplicate (list rows and classic editor). */
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-twinpost-copy]' );
		if ( ! button ) {
			return;
		}

		button.disabled = true;
		const form = document.createElement( 'form' );
		form.method = 'post';
		form.action = config.adminPost || new URL( 'admin-post.php', window.location.href );
		const fields = {
			action: 'twinpost_copy',
			post: button.dataset.twinpostCopy,
			_wpnonce: button.dataset.nonce,
		};

		Object.entries( fields ).forEach( ( [ name, value ] ) => {
			const input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = name;
			input.value = value;
			form.append( input );
		} );

		document.body.append( form );
		form.submit();
	} );

	/* Settings screen. */
	const settings = document.getElementById( 'twinpost-settings-form' );
	if ( settings ) {
		document.documentElement.classList.add( 'twinpost-js' );

		const tabs = settings.querySelectorAll( '.twinpost-tab' );
		const referer = settings.querySelector( 'input[name="_wp_http_referer"]' );
		const activate = ( name, focus ) => {
			tabs.forEach( ( tab ) => {
				const active = tab.dataset.tab === name;
				tab.setAttribute( 'aria-selected', active ? 'true' : 'false' );
				tab.tabIndex = active ? 0 : -1;
				if ( active && focus ) {
					tab.focus();
				}
				const panel = document.getElementById( tab.getAttribute( 'aria-controls' ) );
				if ( panel ) {
					panel.toggleAttribute( 'data-inactive', ! active );
				}
			} );
			const url = new URL( window.location.href );
			url.searchParams.set( 'tab', name );
			url.searchParams.delete( 'settings-updated' );
			window.history.replaceState( null, '', url );
			if ( referer ) {
				referer.value = url.pathname + url.search;
			}
		};

		tabs.forEach( ( tab, index ) => {
			tab.tabIndex = tab.getAttribute( 'aria-selected' ) === 'true' ? 0 : -1;
			tab.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				activate( tab.dataset.tab, false );
			} );
			tab.addEventListener( 'keydown', ( event ) => {
				const step = { ArrowRight: 1, ArrowLeft: -1 }[ event.key ];
				if ( step ) {
					event.preventDefault();
					const next = tabs[ ( index + step + tabs.length ) % tabs.length ];
					activate( next.dataset.tab, true );
				}
			} );
		} );

		/* Post type search. */
		const search = document.getElementById( 'twinpost-type-search' );
		const empty = document.getElementById( 'twinpost-type-empty' );
		if ( search ) {
			const types = settings.querySelectorAll( '[data-twinpost-type]' );
			search.addEventListener( 'input', () => {
				const query = search.value.trim().toLowerCase();
				let shown = 0;
				types.forEach( ( type ) => {
					type.hidden = ! type.textContent.toLowerCase().includes( query );
					shown += type.hidden ? 0 : 1;
				} );
				if ( empty ) {
					empty.hidden = shown > 0;
				}
			} );
		}

		/* Unsaved-changes indicator. */
		const dirty = document.getElementById( 'twinpost-dirty' );
		let changed = false;
		const markDirty = () => {
			changed = true;
			if ( dirty ) {
				dirty.hidden = false;
			}
		};
		settings.addEventListener( 'input', ( event ) => {
			if ( event.target !== search ) {
				markDirty();
			}
		} );
		settings.addEventListener( 'change', ( event ) => {
			if ( event.target !== search ) {
				markDirty();
			}
		} );
		settings.addEventListener( 'submit', () => {
			changed = false;
		} );
		window.addEventListener( 'beforeunload', ( event ) => {
			if ( changed ) {
				event.preventDefault();
				event.returnValue = config.unsaved || '';
			}
		} );

		/* Select all / none (only visible tiles). */
		settings.querySelectorAll( '[data-twinpost-toggle-all]' ).forEach( ( button ) => {
			button.addEventListener( 'click', () => {
				const group = settings.querySelector( `[data-twinpost-group="${ button.dataset.twinpostToggleAll }"]` );
				group.querySelectorAll( '.twinpost-tile:not([hidden]) input[type="checkbox"]' ).forEach( ( input ) => {
					input.checked = button.dataset.value === '1';
				} );
				markDirty();
			} );
		} );

		/* Live title preview. */
		const prefix = document.getElementById( 'twinpost-prefix' );
		const suffix = document.getElementById( 'twinpost-suffix' );
		const preview = document.getElementById( 'twinpost-title-preview' );
		if ( prefix && suffix && preview ) {
			const update = () => {
				preview.textContent = prefix.value + preview.dataset.sample + suffix.value;
			};
			prefix.addEventListener( 'input', update );
			suffix.addEventListener( 'input', update );
		}
	}

	/* Bulk duplicate progress. */
	const bulk = document.getElementById( 'twinpost-bulk' );
	if ( ! bulk ) {
		return;
	}

	const start = document.getElementById( 'twinpost-start' );
	const progress = document.getElementById( 'twinpost-progress' );
	const bar = document.getElementById( 'twinpost-bar' );
	const errors = document.getElementById( 'twinpost-errors' );
	const success = document.getElementById( 'twinpost-count-success' );
	const failed = document.getElementById( 'twinpost-count-failed' );

	start.addEventListener( 'click', async () => {
		start.disabled = true;
		bulk.classList.add( 'is-running' );
		const body = new URLSearchParams( {
			action: 'twinpost_batch',
			job: bulk.dataset.job,
			nonce: bulk.dataset.nonce,
		} );

		try {
			let done = false;
			while ( ! done ) {
				const response = await fetch( window.ajaxurl, { method: 'POST', body, credentials: 'same-origin' } );
				const result = await response.json();

				if ( ! response.ok || ! result.success ) {
					throw new Error();
				}

				const data = result.data;
				progress.textContent = data.message;
				bar.value = data.processed;
				success.textContent = data.success;
				failed.textContent = data.errors.length;
				errors.replaceChildren(
					...data.errors.map( ( message ) => {
						const item = document.createElement( 'li' );
						item.textContent = message;
						return item;
					} )
				);
				done = data.done;
			}
			bulk.classList.remove( 'is-running' );
			bulk.classList.add( 'is-done' );
			start.hidden = true;
			document.getElementById( 'twinpost-back' ).classList.add( 'button-primary' );
		} catch {
			bulk.classList.remove( 'is-running' );
			progress.textContent = bulk.dataset.error;
			start.disabled = false;
		}
	} );
} )();
