/* Tools → Convert from Elementor: turns a page's plain HTML into blocks with WordPress's own converter
   (the editor's "Convert to blocks"), then saves it through admin-ajax. */
( function () {
	const status = ( msg ) => {
		const el = document.getElementById( 'onf-el-status' );
		if ( el ) {
			el.textContent = msg;
		}
	};
	const post = ( action, data ) => {
		const body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', window.onfElementor.nonce );
		Object.keys( data ).forEach( ( k ) => body.append( k, data[ k ] ) );
		return fetch( window.onfElementor.ajax, { method: 'POST', body, credentials: 'same-origin' } ).then( ( r ) => r.json() );
	};
	const ensureBlocks = () => {
		if ( ! wp.blocks.getBlockType( 'core/paragraph' ) && wp.blockLibrary ) {
			wp.blockLibrary.registerCoreBlocks();
		}
	};
	// Elementor sized its images (logos ~300px wide); the converter drops that, so images would fill the column.
	// Keep each image's own width (when narrower than the column) so nothing is blown up.
	const sizeImages = ( blocks, widths ) =>
		blocks.map( ( b ) => {
			if ( 'core/image' === b.name && b.attributes.url ) {
				const key = b.attributes.url.replace( /-\d+x\d+(?=\.\w+$)/, '' );
				const w = widths[ b.attributes.url ] || widths[ key ];
				const now = parseInt( b.attributes.width || '0', 10 );
				if ( w && w < 700 && ( ! now || w < now ) ) {
					b.attributes.width = w + 'px';
				} else if ( now >= 700 ) {
					// Full-width photos: let the column decide.
					delete b.attributes.width;
					delete b.attributes.height;
				}
			}
			if ( b.innerBlocks && b.innerBlocks.length ) {
				b.innerBlocks = sizeImages( b.innerBlocks, widths );
			}
			return b;
		} );
	// The width Elementor gave each image, but never more than the file itself (so nothing is enlarged).
	const naturalWidth = ( src ) =>
		new Promise( ( resolve ) => {
			const img = new Image();
			const done = () => resolve( img.naturalWidth || 0 );
			img.onload = done;
			img.onerror = done;
			setTimeout( done, 4000 );
			img.src = src;
		} );
	const imageWidths = async ( html ) => {
		const widths = {};
		const doc = new DOMParser().parseFromString( html, 'text/html' );
		for ( const img of doc.querySelectorAll( 'img[src]' ) ) {
			const src = img.getAttribute( 'src' );
			const given = parseInt( img.getAttribute( 'width' ) || '0', 10 );
			const natural = await naturalWidth( src );
			const w = given && natural ? Math.min( given, natural ) : given || natural;
			if ( w ) {
				widths[ src ] = w;
				widths[ src.replace( /-\d+x\d+(?=\.\w+$)/, '' ) ] = w;
			}
		}
		return widths;
	};
	const toBlocks = async ( html ) => {
		ensureBlocks();
		const blocks = sizeImages( wp.blocks.rawHandler( { HTML: html } ), await imageWidths( html ) );
		// Drop empty paragraphs/headings left by layout wrappers.
		const keep = blocks.filter( ( b ) => ! ( [ 'core/paragraph', 'core/heading' ].includes( b.name ) && ! String( b.attributes.content || '' ).replace( /<[^>]+>|&nbsp;|\s/g, '' ) ) );
		return wp.blocks.serialize( keep );
	};

	// Convert one row with its chosen action. Resolves true on success.
	const runRow = async ( row ) => {
		const id = row.dataset.id;
		const mode = row.querySelector( '.onf-el-mode' );
		const event = row.querySelector( '.onf-el-event' );
		let content = '';
		if ( 'retire' !== mode.value ) {
			const src = await post( 'onf_el_source', { id, mode: mode.value } );
			if ( ! src.success ) {
				throw new Error( src.data || 'Could not read the page.' );
			}
			content = await toBlocks( src.data.html );
		}
		const res = await post( 'onf_el_save', { id, mode: mode.value, event: event ? event.value : 0, content } );
		if ( ! res.success ) {
			throw new Error( res.data || 'Could not save.' );
		}
		return true;
	};

	wp.domReady( () => {
		const all = document.getElementById( 'onf-el-all' );
		if ( all ) {
			all.addEventListener( 'change', () => document.querySelectorAll( '.onf-el-pick' ).forEach( ( c ) => ( c.checked = all.checked ) ) );
		}
		const runSelected = document.getElementById( 'onf-el-run-selected' );
		if ( runSelected ) {
			runSelected.addEventListener( 'click', async () => {
				const rows = [ ...document.querySelectorAll( '.onf-el-pick:checked' ) ].map( ( c ) => c.closest( 'tr' ) );
				if ( ! rows.length ) {
					status( 'Tick at least one row.' );
					return;
				}
				runSelected.disabled = true;
				const failed = [];
				for ( let i = 0; i < rows.length; i++ ) {
					const title = rows[ i ].querySelector( 'td a' ).textContent;
					status( 'Working ' + ( i + 1 ) + ' of ' + rows.length + ': ' + title );
					try {
						await runRow( rows[ i ] );
					} catch ( e ) {
						failed.push( title + ' (' + e.message + ')' );
					}
				}
				window.sessionStorage && sessionStorage.setItem( 'onfElDone', failed.length ? 'Done, except: ' + failed.join( '; ' ) : 'Done: ' + rows.length + ' converted.' );
				window.location.reload();
			} );
		}
		try {
			const msg = window.sessionStorage && sessionStorage.getItem( 'onfElDone' );
			if ( msg ) {
				status( msg );
				sessionStorage.removeItem( 'onfElDone' );
			}
		} catch ( e ) {}

		document.querySelectorAll( 'tr[data-id]' ).forEach( ( row ) => {
			const id = row.dataset.id;
			const go = row.querySelector( '.onf-el-go' );
			const undo = row.querySelector( '.onf-el-undo' );
			const mode = row.querySelector( '.onf-el-mode' );
			const event = row.querySelector( '.onf-el-event' );
			if ( mode && event ) {
				const sync = () => ( event.style.display = 'event' === mode.value ? '' : 'none' );
				mode.addEventListener( 'change', sync );
				sync();
			}
			if ( go ) {
				go.addEventListener( 'click', async () => {
					go.disabled = true;
					status( 'Working…' );
					try {
						await runRow( row );
						status( 'Done.' );
						window.location.reload();
					} catch ( e ) {
						status( e.message );
						go.disabled = false;
					}
				} );
			}
			if ( undo ) {
				undo.addEventListener( 'click', async () => {
					undo.disabled = true;
					const res = await post( 'onf_el_undo', { id } );
					if ( res.success ) {
						window.location.reload();
					} else {
						status( res.data || 'Could not undo.' );
						undo.disabled = false;
					}
				} );
			}
		} );
	} );
}() );
