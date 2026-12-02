/**
 * Event edit screen: pick or remove a reward picture from the Media Library.
 */
jQuery( function ( $ ) {
	'use strict';
	var pickers = '#onf_event_rewards, #onf_event_sponsors, .onf-media-field';
	$( document ).on( 'click', '.onf-reward-pick', function () {
		if ( ! $( this ).closest( pickers ).length ) {
			return;
		}
		var cell = $( this ).closest( '.onf-reward-image' );
		var wide = cell.hasClass( 'onf-media-field' );
		var title = $( this ).closest( '#onf_event_sponsors' ).length ? 'Sponsor logo' : ( wide ? 'Player page background' : 'Reward picture' );
		var frame = wp.media( { title: title, library: { type: 'image' }, multiple: false } );
		frame.on( 'select', function () {
			var img = frame.state().get( 'selection' ).first().toJSON();
			var src = ( img.sizes && img.sizes.thumbnail ? img.sizes.thumbnail.url : img.url );
			if ( wide ) {
				src = img.sizes && img.sizes.medium ? img.sizes.medium.url : img.url;
				cell.find( 'input[type=hidden]' ).val( img.id );
				cell.find( '.onf-reward-thumb' ).empty().append( $( '<img alt="">' ).attr( 'src', src ).css( { display: 'block', maxWidth: '100%', height: 'auto', marginBottom: '6px' } ) );
				cell.find( '.onf-reward-clear' ).prop( 'hidden', false );
				return;
			}
			cell.find( 'input[type=hidden]' ).val( img.id );
			cell.find( '.onf-reward-thumb' ).empty().append( $( '<img width="40" height="40" alt="">' ).attr( 'src', src ).css( cell.closest( '#onf_event_sponsors' ).length ? { display: 'block', width: 'auto', maxWidth: '180px', marginBottom: '4px' } : {} ) );
			cell.find( '.onf-reward-clear' ).prop( 'hidden', false );
		} );
		frame.open();
	} );
	$( document ).on( 'click', '.onf-reward-clear', function () {
		if ( ! $( this ).closest( pickers ).length ) {
			return;
		}
		var cell = $( this ).closest( '.onf-reward-image' );
		cell.find( 'input[type=hidden]' ).val( 0 );
		cell.find( '.onf-reward-thumb' ).empty();
		$( this ).prop( 'hidden', true );
	} );
	// Event sponsors: take a sponsor off (empty rows aren't saved) and change the order (rows save in page order).
	$( '#onf_event_sponsors' ).on( 'click', '.onf-sponsor-remove', function () {
		var row = $( this ).closest( 'tr' );
		row.find( 'input[type=text], input[type=url]' ).val( '' );
		row.find( 'input[type=hidden]' ).val( 0 );
		row.find( 'input[type=checkbox]' ).prop( 'checked', false );
		row.find( '.onf-reward-thumb' ).empty();
		row.find( '.onf-reward-clear' ).prop( 'hidden', true );
		row.appendTo( row.parent() );
	} );
	$( '#onf_event_sponsors' ).on( 'click', '.onf-sponsor-up', function () {
		var row = $( this ).closest( 'tr' );
		row.prev().before( row );
	} );
	$( '#onf_event_sponsors' ).on( 'click', '.onf-sponsor-down', function () {
		var row = $( this ).closest( 'tr' );
		row.next().after( row );
	} );
} );
