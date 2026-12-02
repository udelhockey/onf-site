<?php
/**
 * Tools → ONF Migration → "Rebuild the Sponsors page" (Bob, 2026-12-01).
 *
 * Every past sponsor whose logo was used on an event page, the Sponsors page or a player page, as a
 * linked logo grid (theme gallery style "Logo grid": every logo in the same-size tile, scaled to fit,
 * never stretched). Logos are found by their Media Library file, so the same click works on staging and
 * live. The page's previous content (Elementor) is kept and can be put back ("Undo").
 * Also retires the one-sentence "Open Net Foundation" page (draft + its address → About).
 */

defined( 'ABSPATH' ) || exit;

/**
 * Past sponsors: name, logo file (in uploads), website ('' = none known yet), true = light logo on a dark tile.
 * Beneficiaries (Skating Club of Wilmington, Tender Hearts, NAMI, Urban Promise, Arthritis Foundation …),
 * team and event logos are not sponsors and are left out.
 */
function onf_past_sponsors() {
	return array(
		array( 'Amazon', '2023/04/amazon.png', 'https://www.amazon.com/' ),
		array( 'American Airlines', '2023/04/american-airlines-logo.png', 'https://www.aa.com/' ),
		array( 'Assurance Media', '2015/10/logo_assurancemedia.png', 'https://assurancemedia.com/' ),
		array( 'BioSteel', '2021/03/biosteel.png', '' ),
		array( 'ChristianaCare', '2026/05/christinacare-logo-scaled.png', 'https://christianacare.org/' ),
		array( 'Covation Biomaterials', '2022/09/covation-bio.jpeg', '' ),
		array( 'Dun & Bradstreet', '2024/11/dnb-scaled.png', 'https://www.dnb.com/' ),
		array( 'DuHadaway Tool & Die', '2015/10/logo_duhadaway.png', 'https://duhadawaytool.com/', false, array( 'DTDLogo' ) ),
		array( 'Forensic Litigation Consultants', '2025/05/flcllc-scaled.jpg', 'https://www.flcllc.net/' ),
		array( 'Greenhill Car Wash', '2021/11/Greenhill-Carwash-Logo-NEW-1.png', 'https://greenhillcarwash.com/', false, array( 'greenhill-car-wash-logo' ) ),
		array( 'Hartefeld National', '2016/01/Hartefeld-logo.gif', '' ),
		array( 'Impex Beverages', '2024/03/impex.png', 'https://impexbev.com/', false, array( 'Impex-beverage-512-512' ) ),
		array( 'INFA Energy Brokers', '2015/10/logo_infa.png', '' ),
		array( 'Info Solutions', '2024/10/infosolutions-ccs-logo.webp', 'https://www.infosolutionsllc.com/', false, array( 'info_logo_services', 'info_logo2', 'infosolutions_jersey_sponsor' ) ),
		array( 'J. Nelson Rigby Funeral Home', '2026/05/rigby.png', 'https://www.jnelsonrigbyfh.com/', true ),
		array( 'Luxury Hardware', '2023/05/luxury-hardware-scaled-e1745806787859.jpg', 'https://www.luxuryhardware.shop/' ),
		array( 'Philadelphia Hockey Club', '2019/05/PHC_Logo_2-1.png', '' ),
		array( 'PwC', '2024/04/onf-pwc-scaled.png', 'https://www.pwc.com/' ),
		array( 'Quality Concepts', '2021/12/quality-concepts.png', 'https://www.qualityconcepts.com/' ),
		array( 'RE/MAX Elite – Pettit Real Estate', '2023/05/remax-elite.png', 'https://www.pettitrealestate.com/' ),
		array( 'RNR Roofing', '2019/10/rnr.png', 'https://www.rnrroofing.com/' ),
		array( 'Shore Commodity Brokers', '2017/04/Shore-Logo.png', '' ),
		array( 'Showorks Audio Visual', '2015/10/logo_showorks.png', 'https://www.showorksav.com/' ),
		array( 'Sweet 16 Apiary', '2021/12/sweet-16-apiary.webp', 'https://www.sweet16apiary.com/', false, array( 'sweet-16-apiary-512-512' ) ),
		array( 'Top Shelf Promotions', '2024/02/Top-Shelf-Promotions.jpg', 'https://tspromoevents.com/', false, array( 'top-shelf', 'top-shelf-promotions-512-512' ) ),
		array( 'Trikel', '2024/02/trikel.jpg', '', false, array( 'trikel-512-512' ) ),
		array( 'UD Hockey Alumni Association', '2024/10/UDHAA_on-white.jpg', '' ),
		array( 'United Energy Trading', '2021/12/united-energy-logo.png', '' ),
		array( 'Wohlsen Construction', '2015/10/logo_wohlsen.jpg', '' ),
	);
}

/**
 * Media Library ID for an uploads path (exact, else same file name anywhere — e.g. a local copy).
 */
function onf_attachment_by_file( string $file ) {
	global $wpdb;
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", $file ) );
	if ( ! $id ) {
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s ORDER BY post_id DESC LIMIT 1", '%/' . $wpdb->esc_like( basename( $file ) ) ) );
	}
	return $id;
}

/**
 * @return array [ found => [ name, id, url ][], missing => name[] ]
 */
function onf_sponsor_logos() {
	$out = array(
		'found'   => array(),
		'missing' => array(),
	);
	foreach ( onf_past_sponsors() as $s ) {
		$id = onf_attachment_by_file( $s[1] );
		if ( $id && wp_attachment_is_image( $id ) ) {
			$out['found'][] = array(
				'name' => $s[0],
				'id'   => $id,
				'url'  => $s[2],
				'dark' => ! empty( $s[3] ),
			);
		} else {
			$out['missing'][] = $s[0];
		}
	}
	return $out;
}

/**
 * The Sponsors page as blocks (template "Page (wide, no title)").
 */
function onf_sponsors_page_content( array $logos ) {
	$tiles = '';
	foreach ( $logos as $logo ) {
		$src  = wp_get_attachment_image_url( $logo['id'], 'medium' );
		$img  = '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( $logo['name'] ) . '" class="wp-image-' . (int) $logo['id'] . '"/>';
		$attrs = array(
			'id'       => (int) $logo['id'],
			'sizeSlug' => 'medium',
		);
		$class = 'wp-block-image size-medium';
		if ( ! empty( $logo['dark'] ) ) {
			$attrs['className'] = 'is-style-logo-on-dark';
			$class             .= ' is-style-logo-on-dark';
		}
		if ( $logo['url'] ) {
			$attrs += array(
				'linkDestination' => 'custom',
				'linkTarget'      => '_blank',
				'rel'             => 'noreferrer noopener',
				'href'            => $logo['url'],
			);
			$img = '<a href="' . esc_url( $logo['url'] ) . '" target="_blank" rel="noreferrer noopener">' . $img . '</a>';
		} else {
			$attrs['linkDestination'] = 'none';
		}
		$tiles .= "\n<!-- wp:image " . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES ) . " -->\n<figure class=\"" . $class . "\">" . $img . "</figure>\n<!-- /wp:image -->\n";
	}
	$contact = esc_url( home_url( '/contact-us/' ) );
	return '<!-- wp:group {"align":"full","className":"is-style-section-navy","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull is-style-section-navy" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)"><!-- wp:paragraph {"className":"is-style-eyebrow"} -->
<p class="is-style-eyebrow">' . esc_html__( 'Thank you', 'onf-core' ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">' . esc_html__( 'Our sponsors', 'onf-core' ) . '</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"is-style-lead"} -->
<p class="is-style-lead">' . esc_html__( 'These businesses have backed Open Net Foundation events, teams and players over the years. Their support puts kids facing health problems, disabilities and illnesses first.', 'onf-core' ) . '</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:gallery {"imageCrop":false,"linkTo":"none","sizeSlug":"medium","align":"wide","className":"is-style-logo-grid"} -->
<figure class="wp-block-gallery alignwide has-nested-images columns-default is-style-logo-grid">' . $tiles . '</figure>
<!-- /wp:gallery --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","className":"is-style-section-cloud","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull is-style-section-cloud" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--70)"><!-- wp:heading -->
<h2 class="wp-block-heading">' . esc_html__( 'Become a sponsor', 'onf-core' ) . '</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>' . esc_html__( 'Sponsor an event, a team’s jerseys or a player. Your logo goes on the event pages and here, and every dollar goes to the kids and families we support.', 'onf-core' ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . $contact . '">' . esc_html__( 'Talk to us about sponsoring', 'onf-core' ) . '</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->';
}

/**
 * Put new block content on a page, keeping what was there (content, template, Elementor mode) for Undo.
 */
function onf_replace_page_content( int $page_id, string $content, string $template ) {
	if ( '' === (string) get_post_meta( $page_id, '_onf_backup_content', true ) ) {
		update_post_meta( $page_id, '_onf_backup_content', wp_slash( (string) get_post_field( 'post_content', $page_id ) ) );
		update_post_meta( $page_id, '_onf_backup_template', (string) get_post_meta( $page_id, '_wp_page_template', true ) );
		update_post_meta( $page_id, '_onf_backup_elementor', (string) get_post_meta( $page_id, '_elementor_edit_mode', true ) );
	}
	delete_post_meta( $page_id, '_elementor_edit_mode' ); // Elementor stops drawing this page; its data stays.
	update_post_meta( $page_id, '_wp_page_template', $template );
	wp_update_post(
		array(
			'ID'           => $page_id,
			'post_content' => wp_slash( $content ),
		)
	);
}

function onf_restore_page_content( int $page_id ) {
	$backup = get_post_meta( $page_id, '_onf_backup_content', true );
	if ( '' === (string) $backup ) {
		return false;
	}
	wp_update_post(
		array(
			'ID'           => $page_id,
			'post_content' => wp_slash( (string) $backup ),
		)
	);
	update_post_meta( $page_id, '_wp_page_template', (string) get_post_meta( $page_id, '_onf_backup_template', true ) );
	$mode = (string) get_post_meta( $page_id, '_onf_backup_elementor', true );
	if ( '' !== $mode ) {
		update_post_meta( $page_id, '_elementor_edit_mode', $mode );
	}
	delete_post_meta( $page_id, '_onf_backup_content' );
	delete_post_meta( $page_id, '_onf_backup_template' );
	delete_post_meta( $page_id, '_onf_backup_elementor' );
	return true;
}

/**
 * Add a line to Gifts → Settings → Old addresses unless that old address is already there.
 */
function onf_add_redirect( string $from, string $target ) {
	$saved = get_option( 'onf_settings', array() );
	$saved = is_array( $saved ) ? $saved : array();
	$text  = (string) ( $saved['redirects'] ?? '' );
	$path  = onf_redirect_path( $from );
	if ( in_array( $path, wp_list_pluck( onf_redirect_rules( $text ), 'from' ), true ) ) {
		return;
	}
	$saved['redirects'] = ltrim( $text . "\n/" . $path . '/ ' . $target, "\n" );
	update_option( 'onf_settings', $saved );
}

function onf_render_sponsors_page_tool() {
	$page   = get_page_by_path( 'sponsors' );
	$stub   = get_page_by_path( 'open-net-foundation' );
	$notice = '';
	if ( isset( $_POST['onf_sponsors_mode'] ) && check_admin_referer( 'onf_sponsors_page' ) ) {
		$mode = sanitize_key( wp_unslash( $_POST['onf_sponsors_mode'] ) );
		if ( 'run' === $mode && $page ) {
			onf_replace_page_content( $page->ID, onf_sponsors_page_content( onf_sponsor_logos()['found'] ), 'page-wide' );
			$notice = __( 'Sponsors page rebuilt.', 'onf-core' );
		} elseif ( 'undo' === $mode && $page ) {
			$notice = onf_restore_page_content( $page->ID ) ? __( 'Sponsors page put back as it was.', 'onf-core' ) : __( 'Nothing to put back.', 'onf-core' );
		} elseif ( 'stub' === $mode && $stub && 'publish' === $stub->post_status ) {
			wp_update_post(
				array(
					'ID'          => $stub->ID,
					'post_status' => 'draft',
				)
			);
			onf_add_redirect( '/open-net-foundation/', '/about/' );
			$notice = __( 'The "Open Net Foundation" page is now a draft; its address goes to About.', 'onf-core' );
		}
		$page = $page ? get_post( $page->ID ) : null;
		$stub = $stub ? get_post( $stub->ID ) : null;
	}
	$logos = onf_sponsor_logos();
	echo '<hr><h2>' . esc_html__( 'Rebuild the Sponsors page', 'onf-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'Replaces the old Sponsors page (Elementor) with every past sponsor’s logo in a linked logo grid, plus a “Become a sponsor” section. The old version is kept: “Undo” puts it back.', 'onf-core' ) . '</p>';
	if ( $notice ) {
		echo '<div class="notice notice-success inline"><p>' . esc_html( $notice ) . '</p></div>';
	}
	if ( ! $page ) {
		echo '<p>' . esc_html__( 'No page at /sponsors/ found.', 'onf-core' ) . '</p>';
	} else {
		/* translators: 1: logos found, 2: total sponsors */
		echo '<p>' . esc_html( sprintf( __( '%1$d of %2$d sponsor logos found in the Media Library.', 'onf-core' ), count( $logos['found'] ), count( onf_past_sponsors() ) ) ) . '</p>';
		if ( $logos['missing'] ) {
			echo '<p>' . esc_html__( 'Not found (left out):', 'onf-core' ) . ' ' . esc_html( implode( ', ', $logos['missing'] ) ) . '</p>';
		}
		$no_link = wp_list_pluck( array_filter( $logos['found'], static fn( $l ) => '' === $l['url'] ), 'name' );
		if ( $no_link ) {
			echo '<p>' . esc_html__( 'No website known yet (logo shown without a link; add one in the editor):', 'onf-core' ) . ' ' . esc_html( implode( ', ', $no_link ) ) . '</p>';
		}
		echo '<form method="post">';
		wp_nonce_field( 'onf_sponsors_page' );
		echo '<button class="button button-primary" name="onf_sponsors_mode" value="run">' . esc_html__( 'Rebuild Sponsors page', 'onf-core' ) . '</button> ';
		if ( '' !== (string) get_post_meta( $page->ID, '_onf_backup_content', true ) ) {
			echo '<button class="button" name="onf_sponsors_mode" value="undo">' . esc_html__( 'Undo (put the old page back)', 'onf-core' ) . '</button> ';
		}
		echo ' <a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html__( 'View page', 'onf-core' ) . '</a>';
		echo '</form>';
	}
	if ( $stub && 'publish' === $stub->post_status ) {
		echo '<h3>' . esc_html__( 'Retire the “Open Net Foundation” page', 'onf-core' ) . '</h3>';
		echo '<p>' . esc_html__( 'A one-sentence page left over from the old site. Makes it a draft and sends its address to About.', 'onf-core' ) . '</p>';
		echo '<form method="post">';
		wp_nonce_field( 'onf_sponsors_page' );
		echo '<button class="button" name="onf_sponsors_mode" value="stub">' . esc_html__( 'Retire it', 'onf-core' ) . '</button>';
		echo '</form>';
	}
}
