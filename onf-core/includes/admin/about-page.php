<?php
/**
 * Tools → ONF Migration → "Staff profiles, About and Staff pages" (Bob, 2026-12-01).
 *
 * 1. Staff profiles: everyone on the old About and Staff pages gets a profile (/staff/name/) — photo,
 *    role, group, LinkedIn, and the bio from the About page (read from the page itself, word for word).
 * 2. Staff page (/staff/): everyone, by group, as photo cards linking to the profiles.
 * 3. About page: the story, the causes we've supported, the board (linking to profiles), get in touch.
 * Pages keep their old version for Undo. Safe to run again: existing profiles are left alone.
 */

defined( 'ABSPATH' ) || exit;

/**
 * name, role, group, order, photo file, LinkedIn, email shown on the profile.
 */
function onf_staff_people() {
	return array(
		array( 'Richard Roux', 'President', 'board', 1, '2015/09/staff_roux.jpg', 'https://www.linkedin.com/pub/richard-roux/a/921/186', 'rouxr@comcast.net' ),
		array( 'Mark Olazagasti', 'Vice President', 'board', 2, '2015/09/olazagasti.jpg', 'https://www.linkedin.com/pub/mark-olazagasti/2/228/51a', '' ),
		array( 'Al Gallo', 'Treasurer', 'board', 3, '2021/12/gallo.jpeg', 'https://www.linkedin.com/pub/al-gallo/5/96b/100', '' ),
		array( 'Lynne Walsh', 'Board member', 'board', 4, '', '', '' ),
		array( 'June Roux', 'Committee member', 'committee', 10, '', '', '' ),
		array( 'Lorraine Serva', 'Committee member', 'committee', 11, '', '', '' ),
		array( 'David Brodie', 'Honorary board member', 'honorary', 20, '', '', '' ),
		array( 'Dave Cardillo', 'Honorary board member', 'honorary', 21, '', '', '' ),
		array( 'Frank Golembroski', 'Honorary board member', 'honorary', 22, '', '', '' ),
		array( 'Steve Kramarck', 'Honorary board member', 'honorary', 23, '', '', '' ),
		array( 'Lindsay Roux', 'Honorary board member', 'honorary', 24, '', '', '' ),
		array( 'Mark S. Stellini', 'Honorary board member', 'honorary', 25, '', '', '' ),
	);
}

/**
 * The About page's original HTML (its kept copy if it has already been rebuilt).
 */
function onf_about_source() {
	$page = get_page_by_path( 'about' );
	if ( ! $page ) {
		return '';
	}
	$backup = (string) get_post_meta( $page->ID, '_onf_backup_content', true );
	return '' !== $backup ? $backup : (string) $page->post_content;
}

/**
 * A person's bio from the About page: the paragraphs under <h2>Name</h2><h4>Role</h4>, as paragraph blocks.
 */
function onf_about_bio( string $name, string $html ) {
	if ( ! preg_match( '#<h2[^>]*>\s*' . preg_quote( $name, '#' ) . '\s*</h2>\s*(?:<h4[^>]*>.*?</h4>\s*)?((?:<p[^>]*>.*?</p>\s*)+)#is', $html, $m ) ) {
		return '';
	}
	preg_match_all( '#<p[^>]*>(.*?)</p>#is', $m[1], $ps );
	$out = '';
	foreach ( $ps[1] as $p ) {
		$p = trim( wp_kses( $p, array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ), 'em' => array(), 'strong' => array(), 'b' => array(), 'i' => array() ) ) );
		if ( '' !== $p ) {
			$out .= "<!-- wp:paragraph -->\n<p>" . $p . "</p>\n<!-- /wp:paragraph -->\n\n";
		}
	}
	return trim( $out );
}

/**
 * @return array [ created => names, existing => names ]
 */
function onf_create_staff_profiles() {
	$html = onf_about_source();
	$out  = array(
		'created'  => array(),
		'existing' => array(),
	);
	foreach ( onf_staff_people() as $p ) {
		list( $name, $role, $group, $order, $photo, $linkedin, $email ) = $p;
		$exists = get_posts(
			array(
				'post_type'      => 'onf_person',
				'post_status'    => array( 'publish', 'draft' ),
				'title'          => $name,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $exists ) {
			$out['existing'][] = $name;
			continue;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'onf_person',
				'post_status'  => 'publish',
				'post_title'   => $name,
				'post_content' => wp_slash( onf_about_bio( $name, $html ) ),
				'menu_order'   => $order,
				'meta_input'   => array(
					'role'       => $role,
					'group'      => $group,
					'linkedin'   => $linkedin,
					'email'      => $email,
					'show_email' => '' !== $email ? 1 : 0,
				),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			continue;
		}
		$img = '' !== $photo ? onf_attachment_by_file( $photo ) : 0;
		if ( $img ) {
			set_post_thumbnail( $id, $img );
		}
		$out['created'][] = $name;
	}
	return $out;
}

function onf_staff_page_content() {
	return '<!-- wp:group {"align":"full","className":"is-style-section-navy","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull is-style-section-navy" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)"><!-- wp:paragraph {"className":"is-style-eyebrow"} -->
<p class="is-style-eyebrow">' . esc_html__( 'Who we are', 'onf-core' ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">' . esc_html__( 'Staff', 'onf-core' ) . '</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"is-style-lead"} -->
<p class="is-style-lead">' . esc_html__( 'The Open Net Foundation is run by volunteers. Meet the board, the committee and our honorary board.', 'onf-core' ) . '</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--70)"><!-- wp:onf/people {"align":"wide"} /--></div>
<!-- /wp:group -->';
}

function onf_about_page_content() {
	$logos = '';
	foreach ( array(
		array( 'Arthritis Foundation – Kids Get Arthritis Too', '2019/04/kgat-fb-og-image.png' ),
		array( 'NAMI', '2022/04/nami.png' ),
		array( 'Autism Delaware', '2015/08/autism.jpeg' ),
		array( 'BHCU for Kids Foundation', '2022/04/bhcu-for-kids.png' ),
		array( 'Delaware Sled Snipers', '2015/09/SnipersLogo.jpg' ),
		array( 'Ronald McDonald House', '2022/04/rmhc.png' ),
		array( 'Nemours Children’s Health', '2015/08/nemours-hospital.jpg', 'https://www.nemours.org/' ),
		array( 'Tender Hearts', '2025/10/Tender-Hearts-LOGO.png', 'https://tenderheartsde.org/' ),
	) as $logo ) {
		$id = onf_attachment_by_file( $logo[1] );
		if ( ! $id ) {
			continue;
		}
		$img    = '<img src="' . esc_url( wp_get_attachment_image_url( $id, 'medium' ) ) . '" alt="' . esc_attr( $logo[0] ) . '" class="wp-image-' . (int) $id . '"/>';
		$img    = empty( $logo[2] ) ? $img : '<a href="' . esc_url( $logo[2] ) . '">' . $img . '</a>';
		$logos .= "\n<!-- wp:image " . wp_json_encode( array( 'id' => $id, 'sizeSlug' => 'medium', 'linkDestination' => empty( $logo[2] ) ? 'none' : 'custom' ) ) . " -->\n<figure class=\"wp-block-image size-medium\">" . $img . "</figure>\n<!-- /wp:image -->\n";
	}
	$p = static fn( $text ) => "<!-- wp:paragraph -->\n<p>" . $text . "</p>\n<!-- /wp:paragraph -->\n\n";
	$staff = onf_staff_page_url() ? onf_staff_page_url() : home_url( '/staff/' );

	return '<!-- wp:group {"align":"full","className":"is-style-section-navy","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull is-style-section-navy" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)"><!-- wp:paragraph {"className":"is-style-eyebrow"} -->
<p class="is-style-eyebrow">' . esc_html__( 'About us', 'onf-core' ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">' . esc_html__( 'Hockey for kids who need it most', 'onf-core' ) . '</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"is-style-lead"} -->
<p class="is-style-lead">The Open Net Foundation leads events that generate funding for non-profit organizations and facilities that provide treatment, counseling, education or assistance for childhood health problems, disabilities, or illnesses.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:heading -->
<h2 class="wp-block-heading">' . esc_html__( 'Our story', 'onf-core' ) . '</h2>
<!-- /wp:heading -->

' . $p( 'Richard Roux was inspired to establish The Open Net Ice Hockey Tournament in April 2000 after he learned that his daughter Lindsay was diagnosed with Juvenile Arthritis at the age of three. Lindsay’s symptoms began with difficulty walking and the feeling that her leg “was asleep.” Arthritis also affects Lindsay’s eyes. Through continuous monitoring and treatment, the Roux’s are able to stay on top of the disease and Lindsay lives a fairly normal lifestyle.' )
	. $p( 'Board Members Al Gallo and Mark Olazagasti joined Roux to establish The Open Net Foundation as a volunteer run 501c non profit in 2004 as a way to give back to the community and do their part in the fight against childhood illnesses and diseases.' )
	. $p( 'Childhood illnesses and diseases are sometimes the most difficult to accept. When health complications place limitations on a child’s life there is a sense of fairness that is violated. Many times the child is prevented from experiencing some of life’s enjoyments that many people take for granted. The Open Net Foundation was formed for the purpose of raising funds for non-profit organizations and facilities that provide treatment, counseling, education, and/or assistance for childhood health problems, disabilities or illnesses. To carry out this purpose, it shall be the policy of the Open Net Foundation to do all things necessary or appropriate to maintain the highest quality of programs and events for those served.' )
	. '</div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","className":"is-style-section-cloud","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull is-style-section-cloud" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:heading -->
<h2 class="wp-block-heading">' . esc_html__( 'Who we support', 'onf-core' ) . '</h2>
<!-- /wp:heading -->

' . $p( 'We started our journey by raising money to support Juvenile Arthritis research at AI DuPont Nemours. We continue to support the fight against Juvenile Arthritis and over the years we have done many other events to support the funding needed to help other childhood related illness and disease. Our efforts have raised hundreds of thousands of dollars to support Juvenile Arthritis (Arthritis Foundation), Teen Mental illness (NAMI), Autism (Autism Delaware), At Risk Youth (BHCU for Kids Foundation), Disabled Youth (Delaware Sled Snipers), Youth Social Skills Deficits (Collage), Ronald McDonald House, Tender Hearts.' )
	. $p( 'The Open Net Foundation allocates a significant portion of funds raised to help fight Juvenile Arthritis. Funds are also allocated to various other causes based on review by the Foundation’s Board of Directors. Over the years these other organizations and individuals supported have included, Arthritis Foundation, AI DuPont Nemours, Autism Delaware, SLED Hockey, Zachery Malmstrom (Adaptive Bike), Collage, American Lung Association and others.' )
	. ( '' !== $logos ? '<!-- wp:gallery {"imageCrop":false,"linkTo":"none","sizeSlug":"medium","align":"wide","className":"is-style-logo-grid"} -->
<figure class="wp-block-gallery alignwide has-nested-images columns-default is-style-logo-grid">' . $logos . '</figure>
<!-- /wp:gallery -->' : '' ) . '</div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:heading -->
<h2 class="wp-block-heading">' . esc_html__( 'Our board', 'onf-core' ) . '</h2>
<!-- /wp:heading -->

<!-- wp:onf/people {"group":"board","align":"wide"} /-->

<!-- wp:paragraph -->
<p><a href="' . esc_url( $staff ) . '">' . esc_html__( 'Meet the whole team, including our committee and honorary board →', 'onf-core' ) . '</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","className":"is-style-section-ice","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull is-style-section-ice" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--70)"><!-- wp:heading -->
<h2 class="wp-block-heading">' . esc_html__( 'Get in touch', 'onf-core' ) . '</h2>
<!-- /wp:heading -->

' . $p( esc_html__( 'Want to play, volunteer, sponsor or suggest a cause? We’d love to hear from you.', 'onf-core' ) ) . '<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( home_url( '/contact-us/' ) ) . '">' . esc_html__( 'Contact us', 'onf-core' ) . '</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->';
}

function onf_render_about_staff_tool() {
	$about  = get_page_by_path( 'about' );
	$staff  = get_page_by_path( 'staff' );
	$notice = '';
	if ( isset( $_POST['onf_about_mode'] ) && check_admin_referer( 'onf_about_staff' ) ) {
		$mode = sanitize_key( wp_unslash( $_POST['onf_about_mode'] ) );
		if ( 'profiles' === $mode ) {
			$r = onf_create_staff_profiles();
			/* translators: 1: created count, 2: already there count */
			$notice = sprintf( __( 'Staff profiles: %1$d created, %2$d already there.', 'onf-core' ), count( $r['created'] ), count( $r['existing'] ) );
		} elseif ( 'staff' === $mode && $staff ) {
			onf_replace_page_content( $staff->ID, onf_staff_page_content(), 'page-wide' );
			$notice = __( 'Staff page rebuilt.', 'onf-core' );
		} elseif ( 'about' === $mode && $about ) {
			onf_replace_page_content( $about->ID, onf_about_page_content(), 'page-wide' );
			$notice = __( 'About page rebuilt.', 'onf-core' );
		} elseif ( 'undo-staff' === $mode && $staff ) {
			$notice = onf_restore_page_content( $staff->ID ) ? __( 'Staff page put back.', 'onf-core' ) : __( 'Nothing to put back.', 'onf-core' );
		} elseif ( 'undo-about' === $mode && $about ) {
			$notice = onf_restore_page_content( $about->ID ) ? __( 'About page put back.', 'onf-core' ) : __( 'Nothing to put back.', 'onf-core' );
		}
	}
	$count = (int) wp_count_posts( 'onf_person' )->publish;
	echo '<hr><h2>' . esc_html__( 'Staff profiles, About and Staff pages', 'onf-core' ) . '</h2>';
	echo '<p>' . esc_html__( '1. Creates a profile for everyone on the old About and Staff pages (photo, role, group, LinkedIn, and the bio from About, word for word). 2. Rebuilds the Staff page: everyone by group, each linking to their profile. 3. Rebuilds the About page: our story, who we support, the board (linking to profiles), get in touch. The old pages are kept: Undo puts them back.', 'onf-core' ) . '</p>';
	if ( $notice ) {
		echo '<div class="notice notice-success inline"><p>' . esc_html( $notice ) . '</p></div>';
	}
	/* translators: %d: number of published staff profiles */
	echo '<p>' . esc_html( sprintf( __( '%d staff profiles published (Staff in the admin menu).', 'onf-core' ), $count ) ) . '</p>';
	echo '<form method="post">';
	wp_nonce_field( 'onf_about_staff' );
	echo '<button class="button button-primary" name="onf_about_mode" value="profiles">' . esc_html__( '1. Create staff profiles', 'onf-core' ) . '</button> ';
	if ( $staff ) {
		echo '<button class="button" name="onf_about_mode" value="staff">' . esc_html__( '2. Rebuild Staff page', 'onf-core' ) . '</button> ';
	}
	if ( $about ) {
		echo '<button class="button" name="onf_about_mode" value="about">' . esc_html__( '3. Rebuild About page', 'onf-core' ) . '</button> ';
	}
	foreach ( array(
		'undo-staff' => array( $staff, __( 'Undo Staff page', 'onf-core' ) ),
		'undo-about' => array( $about, __( 'Undo About page', 'onf-core' ) ),
	) as $mode => $pair ) {
		if ( $pair[0] && '' !== (string) get_post_meta( $pair[0]->ID, '_onf_backup_content', true ) ) {
			echo '<button class="button-link" name="onf_about_mode" value="' . esc_attr( $mode ) . '">' . esc_html( $pair[1] ) . '</button> ';
		}
	}
	echo '</form>';
}
