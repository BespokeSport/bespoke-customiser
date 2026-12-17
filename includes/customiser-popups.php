<?php
/**
 * BEspoke Sport — Pop-ups: as many as you like, each with its own wording,
 * its own pages and its own start and stop times.
 *
 * Made 16 Dec 2026 (Nick): a pop-up on the home page and every product
 * except the boot stickers saying tomorrow is the last dispatch day, then,
 * once that has passed, different wording saying local orders are still
 * being taken. Two pop-ups with back-to-back times do exactly that.
 *
 * Admin: Pop-ups (left-hand menu). Each pop-up has
 *  - Show it: Off / Only me (testing) / On: everyone.
 *  - Heading, message, button wording and an optional button link.
 *  - A second button (1.5.47, Nick: for when he gives Facebook and
 *    Instagram links). It only shows when it has a link. Facebook and
 *    Instagram links get their logo on the button by themselves, and links
 *    to other websites open in a new tab and close the pop-up behind them.
 *  - Or a video instead (1.5.46, Nick: easier to make than GIFs): MP4,
 *    WebM or MOV, playing silently on a loop. It only downloads when its
 *    pop-up opens; people who ask for less motion get a still with a
 *    play button instead.
 *  - An optional picture from the Media Library, at the top (added 1.5.44,
 *    Nick: "Is it possible to have an image upload option too?"). With a
 *    button link, the picture links there too.
 *  - Start showing / Stop showing: a date and time each, both optional.
 *  - Where: every page, home page, product pages, shop and category pages,
 *    basket, checkout; plus "also on these" and "never on these" lists of
 *    products, pages and blog posts.
 *
 * Page caching: SiteGround hands logged-out visitors a saved copy of each
 * page. So every pop-up that hasn't ended goes into the page with its times,
 * and the visitor's browser decides which one is on right now: a saved copy
 * swaps wording at the right minute without anyone purging. Saving, binning
 * or restoring a pop-up empties the caches as well, because SiteGround
 * doesn't purge by itself for a hidden post type like this one.
 *
 * One pop-up per page view: the newest one that is on. Closing it keeps it
 * closed until the browser is closed; changing its wording shows it again.
 * "Show it again on a product page" (1.5.48, on unless unticked; Nick: people
 * close things without reading): closed on the page they arrived on, it
 * shows once more on the first product page they open. Arriving on a
 * product page counts as both, so they see it once.
 * "Only me" pop-ups show on every page load so they can be checked. On the
 * boot stickers page, if that page's own notice (customiser-boot-notice.php)
 * is showing, no pop-up is put on top of it.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-popups.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** The places a pop-up can be ticked to show. */
function bespoke_popup_places() {
	return [
		'all'      => __( 'Every page', 'bespoke-customiser' ),
		'home'     => __( 'Home page', 'bespoke-customiser' ),
		'products' => __( 'All product pages', 'bespoke-customiser' ),
		'shop'     => __( 'Shop and category pages', 'bespoke-customiser' ),
		'basket'   => __( 'Basket', 'bespoke-customiser' ),
		'checkout' => __( 'Checkout', 'bespoke-customiser' ),
	];
}

/* =========================================================================
   1. THE POP-UP POST TYPE (admin only)
   ========================================================================= */

add_action( 'init', function () {
	register_post_type( 'bespoke_popup', [
		'labels'          => [
			'name'               => 'Pop-ups',
			'singular_name'      => 'Pop-up',
			'add_new'            => 'Add new pop-up',
			'add_new_item'       => 'Add new pop-up',
			'edit_item'          => 'Edit pop-up',
			'new_item'           => 'New pop-up',
			'search_items'       => 'Search pop-ups',
			'not_found'          => 'No pop-ups yet',
			'not_found_in_trash' => 'No pop-ups in the bin',
			'all_items'          => 'All pop-ups',
			'menu_name'          => 'Pop-ups',
		],
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'show_in_rest'    => false,
		'supports'        => [ 'title' ],
		'menu_icon'       => 'dashicons-megaphone',
		'menu_position'   => 58,
		// Admins only: a pop-up's wording goes on every page it is set for.
		'capability_type' => 'post',
		'capabilities'    => array_fill_keys( [
			'edit_posts', 'edit_others_posts', 'edit_published_posts', 'edit_private_posts',
			'publish_posts', 'read_private_posts', 'create_posts',
			'delete_posts', 'delete_others_posts', 'delete_published_posts', 'delete_private_posts',
		], 'manage_options' ),
		'map_meta_cap'    => true,
	] );
} );

add_filter( 'enter_title_here', function ( $text, $post ) {
	return ( $post && 'bespoke_popup' === $post->post_type )
		? 'A name for you, e.g. Last dispatch day (visitors never see this)'
		: $text;
}, 10, 2 );

/* =========================================================================
   2. READING A POP-UP
   ========================================================================= */

/** Everything about one pop-up, tidied. */
function bespoke_popup_get( $id ) {
	$list = function ( $key ) use ( $id ) {
		$v = get_post_meta( $id, $key, true );
		return is_array( $v ) ? array_values( array_filter( array_map( 'absint', $v ) ) ) : [];
	};
	$where = get_post_meta( $id, '_bespoke_popup_where', true );
	$mode  = (string) get_post_meta( $id, '_bespoke_popup_mode', true );
	return [
		'id'      => (int) $id,
		'mode'    => in_array( $mode, [ 'off', 'test', 'on' ], true ) ? $mode : 'test',
		'heading' => (string) get_post_meta( $id, '_bespoke_popup_heading', true ),
		'message' => (string) get_post_meta( $id, '_bespoke_popup_message', true ),
		'button'  => (string) get_post_meta( $id, '_bespoke_popup_button', true ),
		'link'    => (string) get_post_meta( $id, '_bespoke_popup_link', true ),
		'button2' => (string) get_post_meta( $id, '_bespoke_popup_button2', true ),
		'link2'   => (string) get_post_meta( $id, '_bespoke_popup_link2', true ),
		'start'  => bespoke_popup_clean_time( get_post_meta( $id, '_bespoke_popup_start', true ) ),
		'end'     => bespoke_popup_clean_time( get_post_meta( $id, '_bespoke_popup_end', true ) ),
		'where'   => is_array( $where ) ? array_values( array_intersect( $where, array_keys( bespoke_popup_places() ) ) ) : [],
		'also'    => $list( '_bespoke_popup_also' ),
		'never'   => $list( '_bespoke_popup_never' ),
		'image'   => absint( get_post_meta( $id, '_bespoke_popup_image', true ) ),
		// On unless switched off: pop-ups saved before 1.5.48 have no setting yet.
		'again'   => '0' !== (string) get_post_meta( $id, '_bespoke_popup_again', true ),
	];
}

/** A date and time as "2026-12-17 23:59" (site time), or '' if empty or not a real time. */
function bespoke_popup_clean_time( $raw ) {
	$raw = trim( str_replace( 'T', ' ', (string) $raw ) );
	if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})(:\d{2})?$/', $raw, $m ) ) {
		return '';
	}
	$d = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $m[1] . ' ' . $m[2], wp_timezone() );
	return ( $d && $d->format( 'Y-m-d H:i' ) === $m[1] . ' ' . $m[2] ) ? $m[1] . ' ' . $m[2] : '';
}

/** A tidied time as a Unix timestamp, or 0. */
function bespoke_popup_ts( $time ) {
	if ( '' === $time ) {
		return 0;
	}
	$d = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $time, wp_timezone() );
	return $d ? $d->getTimestamp() : 0;
}

/** "Thu 17 Dec, 23:59" */
function bespoke_popup_nice_time( $time ) {
	$ts = bespoke_popup_ts( $time );
	return $ts ? wp_date( 'D j M, H:i', $ts ) : '';
}

/** Nothing to show: no heading, no message and no picture. */
function bespoke_popup_is_empty( $p ) {
	return '' === trim( $p['heading'] )
		&& '' === trim( wp_strip_all_tags( $p['message'] ) )
		&& ! bespoke_popup_media_ok( $p['image'] );
}

/** Is this Media Library item a video a browser can play? */
function bespoke_popup_is_video( $id ) {
	return $id && in_array( get_post_mime_type( $id ), [ 'video/mp4', 'video/webm', 'video/quicktime' ], true );
}

/** A picture or a video: something the pop-up can show. */
function bespoke_popup_media_ok( $id ) {
	return $id && ( wp_attachment_is_image( $id ) || bespoke_popup_is_video( $id ) );
}

/** A video's size in MB, or 0 if unknown. */
function bespoke_popup_video_mb( $id ) {
	$meta  = wp_get_attachment_metadata( $id );
	$bytes = is_array( $meta ) && ! empty( $meta['filesize'] ) ? (int) $meta['filesize'] : 0;
	if ( ! $bytes ) {
		$file  = get_attached_file( $id );
		$bytes = ( $file && file_exists( $file ) ) ? (int) filesize( $file ) : 0;
	}
	return $bytes ? round( $bytes / 1048576, 1 ) : 0;
}

/**
 * The picture or video as HTML. On the site the video waits (preload none)
 * until its pop-up opens; its shape goes in --r so the space is kept.
 */
function bespoke_popup_media_html( $id, $admin = false ) {
	if ( ! $id ) {
		return '';
	}
	if ( wp_attachment_is_image( $id ) ) {
		return $admin
			? wp_get_attachment_image( $id, 'medium' )
			: wp_get_attachment_image( $id, 'large', false, [
				'class'    => 'bespoke-popup__img',
				'loading'  => 'lazy',
				'decoding' => 'async',
				'sizes'    => '(max-width: 620px) 92vw, 560px',
			] );
	}
	if ( ! bespoke_popup_is_video( $id ) ) {
		return '';
	}
	$url = wp_get_attachment_url( $id );
	if ( ! $url ) {
		return '';
	}
	if ( $admin ) {
		return '<video src="' . esc_url( $url ) . '" muted loop autoplay playsinline></video>';
	}
	$meta  = wp_get_attachment_metadata( $id );
	$w     = is_array( $meta ) ? absint( $meta['width'] ?? 0 ) : 0;
	$h     = is_array( $meta ) ? absint( $meta['height'] ?? 0 ) : 0;
	$label = trim( (string) get_the_title( $id ) );
	return '<video class="bespoke-popup__video" src="' . esc_url( $url ) . '" muted loop playsinline preload="none" disablepictureinpicture disableremoteplayback'
		. ( $w && $h ? ' style="--r:' . esc_attr( (string) round( $w / $h, 4 ) ) . '"' : '' )
		. ( '' !== $label ? ' aria-label="' . esc_attr( $label ) . '"' : '' )
		. '></video>';
}

/** A link's website, without "www." or "m.", or '' for a link on this site's own pages. */
function bespoke_popup_host( $url ) {
	$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
	return preg_replace( '/^(www|m)\./', '', $host );
}

/** 'facebook' or 'instagram' for those links, otherwise ''. */
function bespoke_popup_social( $url ) {
	$host  = bespoke_popup_host( $url );
	$is_on = function ( $sites ) use ( $host ) {
		foreach ( $sites as $s ) {
			if ( $host === $s || substr( $host, -strlen( '.' . $s ) ) === '.' . $s ) {
				return true;
			}
		}
		return false;
	};
	if ( '' === $host ) {
		return '';
	}
	if ( $is_on( [ 'facebook.com', 'fb.com', 'fb.me' ] ) ) {
		return 'facebook';
	}
	if ( $is_on( [ 'instagram.com', 'instagr.am' ] ) ) {
		return 'instagram';
	}
	return '';
}

/** Does the link go to a different website from this one? */
function bespoke_popup_is_external( $url ) {
	$host = bespoke_popup_host( $url );
	return '' !== $host && bespoke_popup_host( home_url( '/' ) ) !== $host;
}

/**
 * One button. With no link it closes the pop-up. A link to another website
 * opens in a new tab and closes the pop-up, so the shop is left tidy behind it.
 */
function bespoke_popup_button_html( $wording, $link, $fallback ) {
	$social = bespoke_popup_social( $link );
	$names  = [ 'facebook' => 'Facebook', 'instagram' => 'Instagram' ];
	$words  = '' !== trim( $wording ) ? $wording : ( $social ? $names[ $social ] : $fallback );
	$icons  = [
		'facebook'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>',
		'instagram' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2.5" y="2.5" width="19" height="19" rx="5.5"/><circle cx="12" cy="12" r="4.2"/><circle cx="17.6" cy="6.4" r="1.2" fill="currentColor" stroke="none"/></svg>',
	];
	$icon = $social ? '<span class="bespoke-popup__icon" aria-hidden="true">' . $icons[ $social ] . '</span>' : '';
	if ( '' === $link ) {
		return '<button type="button" class="bespoke-popup__ok" data-close>' . esc_html( $words ) . '</button>';
	}
	$away = bespoke_popup_is_external( $link ) ? ' target="_blank" rel="noopener" data-close' : ' data-go';
	return '<a class="bespoke-popup__ok" href="' . esc_url( $link ) . '"' . $away . '>' . $icon . '<span>' . esc_html( $words ) . '</span></a>';
}

/** Where it is right now, in words: for the list and the top of the edit screen. */
function bespoke_popup_status( $p ) {
	if ( 'off' === $p['mode'] ) {
		return 'Off';
	}
	$who   = 'test' === $p['mode'] ? 'Only you (testing)' : 'Everyone';
	$now   = time();
	$start = bespoke_popup_ts( $p['start'] );
	$end   = bespoke_popup_ts( $p['end'] );
	if ( $end && $now >= $end ) {
		return 'Finished ' . bespoke_popup_nice_time( $p['end'] );
	}
	if ( $start && $now < $start ) {
		return $who . ': starts ' . bespoke_popup_nice_time( $p['start'] ) . ( $end ? ', stops ' . bespoke_popup_nice_time( $p['end'] ) : '' );
	}
	return $who . ': showing now' . ( $end ? ', stops ' . bespoke_popup_nice_time( $p['end'] ) : '' );
}

/** Where it shows, in words. */
function bespoke_popup_where_words( $p ) {
	$places = bespoke_popup_places();
	$bits   = [];
	foreach ( $p['where'] as $w ) {
		$bits[] = $places[ $w ];
	}
	$name = function ( $id ) {
		$t = get_the_title( $id );
		return '' !== $t ? $t : '#' . $id;
	};
	if ( $p['also'] ) {
		$bits[] = 'also ' . implode( ', ', array_map( $name, $p['also'] ) );
	}
	$out = $bits ? implode( '; ', $bits ) : 'Nowhere yet';
	if ( $p['never'] ) {
		$out .= ' (never on ' . implode( ', ', array_map( $name, $p['never'] ) ) . ')';
	}
	return $out;
}

/* =========================================================================
   3. THE EDIT SCREEN
   ========================================================================= */

add_action( 'add_meta_boxes_bespoke_popup', function () {
	add_meta_box( 'bespoke_popup_box', 'Pop-up', 'bespoke_popup_box', 'bespoke_popup', 'normal', 'high' );
} );

/* The Media Library window for the picture, on the pop-up edit screen only. */
add_action( 'admin_enqueue_scripts', function () {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'post' === $screen->base && 'bespoke_popup' === $screen->post_type ) {
		wp_enqueue_media();
	}
} );

/** Products, pages and blog posts for the "also" and "never" lists. */
function bespoke_popup_pickable() {
	$groups = [ 'product' => 'Products', 'page' => 'Pages', 'post' => 'Blog posts' ];
	$out    = [];
	foreach ( $groups as $type => $label ) {
		$posts = get_posts( [
			'post_type'        => $type,
			'post_status'      => [ 'publish', 'private' ],
			'numberposts'      => 500,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'no_found_rows'    => true,
			'suppress_filters' => true,
		] );
		if ( $posts ) {
			$out[ $label ] = $posts;
		}
	}
	return $out;
}

function bespoke_popup_picker( $name, $chosen, $groups ) {
	echo '<div class="bspu-pick">';
	echo '<input type="search" class="bspu-filter" placeholder="Type to find a product, page or post">';
	echo '<div class="bspu-chosen"></div>';
	echo '<div class="bspu-list">';
	foreach ( $groups as $label => $posts ) {
		// Ticked ones first, so they are easy to see.
		usort( $posts, function ( $a, $b ) use ( $chosen ) {
			return (int) in_array( $b->ID, $chosen, true ) - (int) in_array( $a->ID, $chosen, true );
		} );
		echo '<p class="bspu-group">' . esc_html( $label ) . '</p>';
		foreach ( $posts as $post ) {
			$title = '' !== $post->post_title ? $post->post_title : '(no title) #' . $post->ID;
			printf(
				'<label><input type="checkbox" name="%1$s[]" value="%2$d"%3$s> %4$s%5$s</label>',
				esc_attr( $name ),
				(int) $post->ID,
				checked( in_array( (int) $post->ID, $chosen, true ), true, false ),
				esc_html( $title ),
				'private' === $post->post_status ? ' <em>(private)</em>' : ''
			);
		}
	}
	echo '</div></div>';
}

function bespoke_popup_box( $post ) {
	wp_nonce_field( 'bespoke_popup_save', 'bespoke_popup_nonce' );
	$p      = bespoke_popup_get( $post->ID );
	$fresh  = 'auto-draft' === $post->post_status;
	$groups = bespoke_popup_pickable();
	$zone   = wp_timezone_string();
	$zone   = 'Europe/London' === $zone ? 'UK time' : $zone;
	$warn   = [];
	if ( ! $p['where'] && ! $p['also'] && ! $fresh ) {
		$warn[] = 'This pop-up won’t show anywhere yet: tick at least one place under “Show it on”.';
	}
	if ( $p['start'] && $p['end'] && bespoke_popup_ts( $p['end'] ) <= bespoke_popup_ts( $p['start'] ) ) {
		$warn[] = 'The stop time is before the start time, so it will never show.';
	}
	if ( ! $fresh && bespoke_popup_is_empty( $p ) ) {
		$warn[] = 'It has no heading, message, picture or video yet, so it won’t show.';
	}
	if ( '' !== trim( $p['button2'] ) && '' === $p['link2'] ) {
		$warn[] = 'Button 2 has wording but no link, so it won’t show. Add the link under “Button 2 goes to”.';
	}
	if ( bespoke_popup_is_video( $p['image'] ) ) {
		$mb =bespoke_popup_video_mb( $p['image'] );
		if ( $mb > 8 ) {
			$warn[] = 'The video is ' . $mb . ' MB, so it will be slow to start on phones. Try exporting it shorter or smaller, aiming for under 5 MB.';
		}
		if ( 'video/quicktime' === get_post_mime_type( $p['image'] ) ) {
			$warn[] = 'The video is a MOV file, which some browsers won’t play. Export it as MP4 to be safe.';
		}
	}
	?>
	<style>
		#bespoke_popup_box .form-table th{width:170px;}
		.bspu-now{margin:4px 0 14px;padding:10px 12px;background:#f0f6f3;border-left:4px solid #5DCAA5;font-size:14px;}
		.bspu-warn{margin:4px 0 10px;padding:10px 12px;background:#fcf0f1;border-left:4px solid #d63638;}
		.bspu-places label{display:inline-block;margin:0 18px 8px 0;}
		.bspu-pick{max-width:560px;}
		.bspu-filter{width:100%;margin-bottom:6px;}
		.bspu-chosen{margin:0 0 6px;color:#2c3338;}
		.bspu-chosen:empty{display:none;}
		.bspu-list{max-height:230px;overflow:auto;border:1px solid #c3c4c7;background:#fff;padding:4px 10px;}
		.bspu-list label{display:block;padding:3px 0;}
		.bspu-group{margin:8px 0 2px;font-weight:600;color:#50575e;}
		#bespoke_popup_box .description{max-width:560px;}
		.bspu-image-preview img,.bspu-image-preview video{display:block;max-width:300px;max-height:220px;width:auto;height:auto;margin:0 0 10px;border:1px solid #c3c4c7;border-radius:4px;}
	</style>
	<?php if ( ! $fresh ) : ?>
		<p class="bspu-now"><strong>Right now:</strong> <?php echo esc_html( bespoke_popup_status( $p ) ); ?>.<br>
		<strong>Where:</strong> <?php echo esc_html( bespoke_popup_where_words( $p ) ); ?>.</p>
	<?php endif; ?>
	<?php foreach ( $warn as $w ) : ?>
		<p class="bspu-warn"><?php echo esc_html( $w ); ?></p>
	<?php endforeach; ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row">Show it</th>
			<td>
				<?php
				$modes = [
					'off'  => 'Off',
					'test' => 'Only me (testing): admins and shop managers only',
					'on'   => 'On: everyone',
				];
				foreach ( $modes as $v => $label ) {
					printf(
						'<label style="display:block;margin-bottom:6px;"><input type="radio" name="bespoke_popup_mode" value="%1$s"%2$s> %3$s</label>',
						esc_attr( $v ),
						checked( $p['mode'], $v, false ),
						esc_html( $label )
					);
				}
				?>
				<p class="description">Use “Only me” to check how it looks on the site first (log in, then visit a page it’s set for). Saving here also empties the site’s page cache, so you don’t need to purge it yourself.</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="bspu-heading">Heading</label></th>
			<td><input type="text" id="bspu-heading" name="bespoke_popup_heading" class="large-text" value="<?php echo esc_attr( $p['heading'] ); ?>" placeholder="e.g. Last orders for Christmas"></td>
		</tr>
		<tr>
			<th scope="row">Message</th>
			<td>
				<?php
				wp_editor( $p['message'], 'bespokepopupmessage', [
					'textarea_name' => 'bespoke_popup_message',
					'textarea_rows' => 6,
					'teeny'         => true,
					'media_buttons' => false,
				] );
				?>
			</td>
		</tr>
		<tr>
			<th scope="row">Picture or video</th>
			<td>
				<?php $has_media = bespoke_popup_media_ok( $p['image'] ); ?>
				<input type="hidden" id="bspu-image" name="bespoke_popup_image" value="<?php echo $has_media ? (int) $p['image'] : ''; ?>">
				<div id="bspu-image-preview" class="bspu-image-preview"><?php echo $has_media ? bespoke_popup_media_html( $p['image'], true ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
				<button type="button" class="button" id="bspu-image-choose"><?php echo $has_media ? 'Change' : 'Choose or upload a picture or video'; ?></button>
				<button type="button" class="button-link" id="bspu-image-remove" style="margin-left:10px;color:#b32d2e;<?php echo $has_media ? '' : 'display:none;'; ?>">Remove</button>
				<p class="description">Optional. It goes at the top of the pop-up, above the heading. Any shape works: tall ones are shrunk to fit the screen. If you fill in “Button 1 goes to”, it links there too.</p>
				<p class="description"><strong>Pictures:</strong> people using screen readers hear the picture’s Alternative Text from the Media Library.</p>
				<p class="description"><strong>Videos:</strong> MP4 works everywhere. It plays straight away, on a loop, with no sound. Keep it short and under about 5 MB so it starts quickly on phones. Screen readers read out the video’s Title from the Media Library.</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="bspu-button">Button 1 wording</label></th>
			<td><input type="text" id="bspu-button" name="bespoke_popup_button" class="regular-text" value="<?php echo esc_attr( $p['button'] ); ?>" placeholder="OK, got it">
				<p class="description">Leave empty for “OK, got it”.</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="bspu-link">Button 1 goes to</label></th>
			<td><input type="url" id="bspu-link" name="bespoke_popup_link" class="large-text" value="<?php echo esc_attr( $p['link'] ); ?>" placeholder="https://bespokesport.uk/contact/">
				<p class="description">Optional. Leave empty and the button just closes the pop-up.</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="bspu-button2">Button 2 wording</label></th>
			<td><input type="text" id="bspu-button2" name="bespoke_popup_button2" class="regular-text" value="<?php echo esc_attr( $p['button2'] ); ?>" placeholder="e.g. Instagram">
				<p class="description">Optional: a second button, next to the first one.</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="bspu-link2">Button 2 goes to</label></th>
			<td><input type="url" id="bspu-link2" name="bespoke_popup_link2" class="large-text" value="<?php echo esc_attr( $p['link2'] ); ?>" placeholder="https://www.instagram.com/…">
				<p class="description">Button 2 only shows when it has a link here.</p>
				<p class="description"><strong>Facebook and Instagram links</strong> (on either button) get the Facebook or Instagram logo on the button by themselves. Leave the wording empty and it says “Facebook” or “Instagram”. Links to other websites open in a new tab, so the shop stays open behind them.</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="bspu-start">Start showing</label></th>
			<td><input type="datetime-local" id="bspu-start" name="bespoke_popup_start" value="<?php echo esc_attr( str_replace( ' ', 'T', $p['start'] ) ); ?>">
				<p class="description">Leave empty to start straight away. <?php echo esc_html( $zone ); ?>.</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="bspu-end">Stop showing</label></th>
			<td><input type="datetime-local" id="bspu-end" name="bespoke_popup_end" value="<?php echo esc_attr( str_replace( ' ', 'T', $p['end'] ) ); ?>">
				<p class="description">It disappears by itself at this time, even if left on. Leave empty to keep it until you switch it off. To swap one pop-up for another, give the second one the same start time as the first one’s stop time.</p></td>
		</tr>
		<tr>
			<th scope="row">Show it on</th>
			<td class="bspu-places">
				<?php
				foreach ( bespoke_popup_places() as $v => $label ) {
					printf(
						'<label><input type="checkbox" name="bespoke_popup_where[]" value="%1$s"%2$s> %3$s</label>',
						esc_attr( $v ),
						checked( in_array( $v, $p['where'], true ), true, false ),
						esc_html( $label )
					);
				}
				?>
			</td>
		</tr>
		<tr>
			<th scope="row">Show it again</th>
			<td><label><input type="checkbox" name="bespoke_popup_again" value="1"<?php checked( $p['again'] ); ?>> Show it once more on the first product page they open</label>
				<p class="description">People often close pop-ups without reading them. With this ticked, it shows when they arrive, and once more when they open a product page. If they arrive on a product page, they see it once. Only works if it’s set to show on product pages.</p></td>
		</tr>
		<tr>
			<th scope="row">Also on these</th>
			<td><?php bespoke_popup_picker( 'bespoke_popup_also', $p['also'], $groups ); ?>
				<p class="description">Optional: single products, pages or blog posts to add.</p></td>
		</tr>
		<tr>
			<th scope="row">Never on these</th>
			<td><?php bespoke_popup_picker( 'bespoke_popup_never', $p['never'], $groups ); ?>
				<p class="description">Optional: for example the boot stickers page, which has its own pop-up.</p></td>
		</tr>
	</table>
	<script>
	(function () {
		// The picture: WordPress's own Media Library window.
		var input = document.getElementById('bspu-image');
		var preview = document.getElementById('bspu-image-preview');
		var choose = document.getElementById('bspu-image-choose');
		var remove = document.getElementById('bspu-image-remove');
		var frame = null;
		choose.addEventListener('click', function (e) {
			e.preventDefault();
			if (!window.wp || !wp.media) return;
			if (!frame) {
				frame = wp.media({ title: 'Choose a picture or video for the pop-up', button: { text: 'Use this' }, library: { type: ['image', 'video'] }, multiple: false });
				frame.on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					var el;
					if (a.type === 'video') {
						el = document.createElement('video');
						el.src = a.url;
						el.muted = true; el.loop = true; el.autoplay = true;
						el.setAttribute('playsinline', '');
					} else {
						var s = a.sizes || {};
						el = document.createElement('img');
						el.src = (s.medium || s.large || s.full || a).url;
						el.alt = '';
					}
					preview.innerHTML = '';
					preview.appendChild(el);
					input.value = a.id;
					choose.textContent = 'Change';
					remove.style.display = '';
				});
			}
			frame.open();
		});
		remove.addEventListener('click', function (e) {
			e.preventDefault();
			input.value = '';
			preview.innerHTML = '';
			choose.textContent = 'Choose or upload a picture or video';
			remove.style.display = 'none';
		});

		var picks = document.querySelectorAll('#bespoke_popup_box .bspu-pick');
		Array.prototype.forEach.call(picks, function (box) {
			var filter = box.querySelector('.bspu-filter');
			var chosen = box.querySelector('.bspu-chosen');
			var labels = box.querySelectorAll('.bspu-list label');
			function showChosen() {
				var names = [];
				Array.prototype.forEach.call(labels, function (l) {
					if (l.querySelector('input').checked) names.push(l.textContent.trim());
				});
				chosen.textContent = names.length ? 'Ticked: ' + names.join(', ') : '';
			}
			filter.addEventListener('input', function () {
				var q = filter.value.trim().toLowerCase();
				Array.prototype.forEach.call(labels, function (l) {
					l.style.display = !q || l.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none';
				});
			});
			// Enter in the search box would save the whole pop-up.
			filter.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
			box.addEventListener('change', showChosen);
			showChosen();
		});
	})();
	</script>
	<?php
}

add_action( 'save_post_bespoke_popup', function ( $post_id ) {
	if ( ! isset( $_POST['bespoke_popup_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bespoke_popup_nonce'] ) ), 'bespoke_popup_save' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$in   = wp_unslash( $_POST );
	$ids  = function ( $key ) use ( $in ) {
		$v = isset( $in[ $key ] ) && is_array( $in[ $key ] ) ? $in[ $key ] : [];
		$v = array_filter( array_map( 'strval', $v ), 'ctype_digit' ); // whole numbers only
		return array_values( array_unique( array_filter( array_map( 'absint', $v ) ) ) );
	};
	$mode  = isset( $in['bespoke_popup_mode'] ) ? (string) $in['bespoke_popup_mode'] : '';
	$where = isset( $in['bespoke_popup_where'] ) && is_array( $in['bespoke_popup_where'] ) ? $in['bespoke_popup_where'] : [];
	update_post_meta( $post_id, '_bespoke_popup_mode', in_array( $mode, [ 'off', 'test', 'on' ], true ) ? $mode : 'test' );
	update_post_meta( $post_id, '_bespoke_popup_heading', sanitize_text_field( $in['bespoke_popup_heading'] ?? '' ) );
	update_post_meta( $post_id, '_bespoke_popup_message', wp_kses_post( trim( (string) ( $in['bespoke_popup_message'] ?? '' ) ) ) );
	update_post_meta( $post_id, '_bespoke_popup_button', sanitize_text_field( $in['bespoke_popup_button'] ?? '' ) );
	update_post_meta( $post_id, '_bespoke_popup_link', esc_url_raw( trim( (string) ( $in['bespoke_popup_link'] ?? '' ) ) ) );
	update_post_meta( $post_id, '_bespoke_popup_button2', sanitize_text_field( $in['bespoke_popup_button2'] ?? '' ) );
	update_post_meta( $post_id, '_bespoke_popup_link2', esc_url_raw( trim( (string) ( $in['bespoke_popup_link2'] ?? '' ) ) ) );
	update_post_meta( $post_id, '_bespoke_popup_start', bespoke_popup_clean_time( $in['bespoke_popup_start'] ?? '' ) );
	update_post_meta( $post_id, '_bespoke_popup_end', bespoke_popup_clean_time( $in['bespoke_popup_end'] ?? '' ) );
	update_post_meta( $post_id, '_bespoke_popup_where', array_values( array_intersect( array_map( 'strval', $where ), array_keys( bespoke_popup_places() ) ) ) );
	update_post_meta( $post_id, '_bespoke_popup_also', $ids( 'bespoke_popup_also' ) );
	update_post_meta( $post_id, '_bespoke_popup_never', $ids( 'bespoke_popup_never' ) );
	update_post_meta( $post_id, '_bespoke_popup_again', empty( $in['bespoke_popup_again'] ) ? '0' : '1' );
	$image = absint( $in['bespoke_popup_image'] ?? 0 );
	update_post_meta( $post_id, '_bespoke_popup_image', bespoke_popup_media_ok( $image ) ? $image : 0 );
} );

/* Empty the page caches after a published pop-up changes, is binned or comes back. */
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'bespoke_popup' !== $post->post_type || ( 'publish' !== $new && 'publish' !== $old ) ) {
		return;
	}
	static $queued = false;
	if ( $queued ) {
		return;
	}
	$queued = true;
	// At the very end, after the pop-up's settings are saved.
	add_action( 'shutdown', function () {
		if ( function_exists( 'bespoke_launch_purge_caches' ) ) {
			bespoke_launch_purge_caches();
		} elseif ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
	} );
}, 10, 3 );

/* The list of pop-ups: what each one is doing. */
add_filter( 'manage_bespoke_popup_posts_columns', function ( $cols ) {
	return [
		'cb'         => $cols['cb'] ?? '',
		'title'      => 'Name',
		'bspu_now'   => 'Right now',
		'bspu_where' => 'Where',
	];
} );

add_action( 'manage_bespoke_popup_posts_custom_column', function ( $col, $id ) {
	$p = bespoke_popup_get( $id );
	if ( 'bspu_now' === $col ) {
		echo esc_html( bespoke_popup_status( $p ) );
	} elseif ( 'bspu_where' === $col ) {
		echo esc_html( bespoke_popup_where_words( $p ) );
	}
}, 10, 2 );

/* =========================================================================
   4. ON THE SITE
   ========================================================================= */

/** Does this page match a pop-up's places and lists? */
function bespoke_popup_on_this_page( $p ) {
	$obj = get_queried_object();
	$id  = ( $obj instanceof WP_Post ) ? (int) $obj->ID : 0;
	$wc  = function_exists( 'is_woocommerce' );
	if ( $wc && is_shop() && function_exists( 'wc_get_page_id' ) ) {
		$id = (int) wc_get_page_id( 'shop' );
	}
	if ( $id && in_array( $id, $p['never'], true ) ) {
		return false;
	}
	if ( $id && in_array( $id, $p['also'], true ) ) {
		return true;
	}
	foreach ( $p['where'] as $w ) {
		if ( 'all' === $w
			|| ( 'home' === $w && is_front_page() )
			|| ( 'products' === $w && $wc && is_product() )
			|| ( 'shop' === $w && $wc && ( is_shop() || is_product_taxonomy() ) )
			|| ( 'basket' === $w && $wc && is_cart() )
			|| ( 'checkout' === $w && $wc && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) ) ) {
			return true;
		}
	}
	return false;
}

/** The pop-ups that could show on this page, newest first, not yet finished. */
function bespoke_popups_for_this_page() {
	$posts = get_posts( [
		'post_type'        => 'bespoke_popup',
		'post_status'      => 'publish',
		'numberposts'      => 50,
		'orderby'          => 'date',
		'order'            => 'DESC',
		'no_found_rows'    => true,
		'suppress_filters' => true,
	] );
	$staff = current_user_can( 'manage_woocommerce' );
	$now   = time();
	$out   = [];
	foreach ( $posts as $post ) {
		$p = bespoke_popup_get( $post->ID );
		if ( 'off' === $p['mode'] || ( 'test' === $p['mode'] && ! $staff ) ) {
			continue;
		}
		$end = bespoke_popup_ts( $p['end'] );
		if ( $end && $now >= $end ) {
			continue;
		}
		if ( bespoke_popup_is_empty( $p ) ) {
			continue;
		}
		if ( bespoke_popup_on_this_page( $p ) ) {
			$out[] = $p;
		}
	}
	return $out;
}

add_action( 'wp_footer', function () {
	// Not inside the Elementor editor or the Customizer.
	if ( is_admin() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$list = bespoke_popups_for_this_page();
	if ( ! $list ) {
		return;
	}
	$is_product = function_exists( 'is_product' ) && is_product();
	foreach ( $list as $p ) {
		// The second button only joins the key when it is there, so pop-ups
		// already closed before 1.5.47 stay closed.
		$key    = 'bespokePopup-' . $p['id'] . '-' . substr( md5( $p['heading'] . '|' . $p['message'] . '|' . $p['button'] . '|' . $p['link'] . '|' . $p['image'] . ( '' !== $p['link2'] ? '|' . $p['button2'] . '|' . $p['link2'] : '' ) ), 0, 10 );
		// Lazy: a pop-up that never opens never downloads its picture or
		// video. The size each carries keeps the space while it arrives.
		$img    = bespoke_popup_media_html( $p['image'] );
		$start  = bespoke_popup_ts( $p['start'] );
		$end    = bespoke_popup_ts( $p['end'] );
		$two    = '' !== $p['link2'];
		$tid  = 'bespoke-popup-title-' . $p['id'];
		$xid    = 'bespoke-popup-text-' . $p['id'];
		?>
		<div class="bespoke-popup" hidden data-key="<?php echo esc_attr( $key ); ?>" data-start="<?php echo esc_attr( $start ? $start * 1000 : '' ); ?>" data-end="<?php echo esc_attr( $end ? $end * 1000 : '' ); ?>"<?php echo 'test' === $p['mode'] ? ' data-test="1"' : ''; ?><?php echo $p['again'] ? ' data-again="1"' : ''; ?><?php echo $is_product ? ' data-product="1"' : ''; ?>>
			<div class="bespoke-popup__backdrop" data-close></div>
			<?php
			$words = '' !== trim( $p['heading'] ) || '' !== trim( wp_strip_all_tags( $p['message'] ) );
			$card  = 'bespoke-popup__card' . ( $img ? ' bespoke-popup__card--pic' . ( $words ? '' : ' bespoke-popup__card--pic-only' ) : '' );
			?>
			<div class="<?php echo esc_attr( $card ); ?>" role="dialog" aria-modal="true"<?php echo '' !== trim( $p['heading'] ) ? ' aria-labelledby="' . esc_attr( $tid ) . '"' : ''; ?> aria-describedby="<?php echo esc_attr( $xid ); ?>">
				<button type="button" class="bespoke-popup__x" data-close aria-label="<?php esc_attr_e( 'Close', 'bespoke-customiser' ); ?>">&times;</button>
				<?php if ( 'test' === $p['mode'] ) : ?>
					<p class="bespoke-popup__test">Only you can see this (testing)</p>
				<?php endif; ?>
				<?php if ( $img ) : ?>
					<?php if ( '' !== $p['link'] ) : ?>
						<a class="bespoke-popup__imglink" href="<?php echo esc_url( $p['link'] ); ?>"<?php echo bespoke_popup_is_external( $p['link'] ) ? ' target="_blank" rel="noopener" data-close' : ' data-go'; ?>><?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput -- built by bespoke_popup_media_html ?></a>
					<?php else : ?>
						<?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput -- built by bespoke_popup_media_html ?>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( '' !== trim( $p['heading'] ) ) : ?>
					<h2 id="<?php echo esc_attr( $tid ); ?>" class="bespoke-popup__title"><?php echo esc_html( $p['heading'] ); ?></h2>
				<?php endif; ?>
				<div id="<?php echo esc_attr( $xid ); ?>" class="bespoke-popup__text"><?php echo wp_kses_post( wpautop( $p['message'] ) ); ?></div>
				<div class="bespoke-popup__buttons<?php echo $two ? ' bespoke-popup__buttons--two' : ''; ?>">
					<?php
					// phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by bespoke_popup_button_html
					echo bespoke_popup_button_html( $p['button'], $p['link'], __( 'OK, got it', 'bespoke-customiser' ) );
					if ( $two ) {
						// phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by bespoke_popup_button_html
						echo bespoke_popup_button_html( $p['button2'], $p['link2'], __( 'Take a look', 'bespoke-customiser' ) );
					}
					?>
				</div>
			</div>
		</div>
		<?php
	}
	?>
	<style>
		.bespoke-popup{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:20px;}
		.bespoke-popup[hidden]{display:none !important;}
		.bespoke-popup__backdrop{position:absolute;inset:0;background:rgba(0,0,0,.72);}
		.bespoke-popup__card{position:relative;box-sizing:border-box;max-width:440px;width:100%;max-height:calc(100vh - 40px);overflow:auto;background:#0E0E10;color:#F5F5F0;border:1px solid #5DCAA5;border-radius:14px;padding:30px 26px 24px;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.6);}
		.bespoke-popup__test{margin:-12px 0 10px;font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#F5C451;}
		.bespoke-popup__title{font-family:'Anton',Impact,sans-serif;font-weight:400;font-size:30px;line-height:1.1;letter-spacing:.02em;text-transform:uppercase;color:#5DCAA5;margin:0 0 14px;}
		.bespoke-popup__text{font-size:16px;line-height:1.55;color:#F5F5F0;}
		.bespoke-popup__text p{margin:0 0 12px;color:inherit;}
		.bespoke-popup__text a{color:#5DCAA5;text-decoration:underline;}
		.bespoke-popup__imglink{display:block;}
		.bespoke-popup__img{display:block;width:auto;height:auto;max-width:100%;max-height:45vh;margin:0 auto 18px;border-radius:8px;}
		.bespoke-popup__text:empty{display:none;}
		.bespoke-popup__buttons{display:flex;flex-wrap:wrap;justify-content:center;gap:10px;margin-top:10px;}
		.bespoke-popup__buttons--two .bespoke-popup__ok{flex:1 1 150px;max-width:240px;min-width:0;}
		.bespoke-popup__icon{display:inline-flex;flex:none;width:18px;height:18px;}
		.bespoke-popup__icon svg{display:block;width:100%;height:100%;}
		.bespoke-popup__ok{box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;gap:8px;margin:0;min-width:160px;padding:13px 26px;border:0;border-radius:999px;background:#5DCAA5;color:#0E0E10 !important;font-weight:700;font-size:15px;line-height:1.2;letter-spacing:.04em;text-transform:uppercase;text-decoration:none !important;cursor:pointer;}
		.bespoke-popup__ok:hover,.bespoke-popup__ok:focus-visible{background:#7DDCBB;outline:2px solid #F5F5F0;outline-offset:2px;}
		.bespoke-popup__x{position:absolute;top:8px;right:10px;width:36px;height:36px;padding:0;border:0;background:none;color:#F5F5F0;font-size:28px;line-height:36px;cursor:pointer;opacity:.75;}
		.bespoke-popup__x:hover,.bespoke-popup__x:focus-visible{opacity:1;color:#5DCAA5;background:none;}
		/* With a picture: wider, and the picture close to the outline (Nick, 16 Dec 2026). */
		.bespoke-popup__card--pic{max-width:580px;padding:10px 10px 22px;}
		.bespoke-popup__card--pic .bespoke-popup__img{max-height:50vh;margin-bottom:16px;border-radius:10px;}
		.bespoke-popup__card--pic-only .bespoke-popup__img{max-height:calc(100vh - 170px);}
		.bespoke-popup__card--pic .bespoke-popup__title,.bespoke-popup__card--pic .bespoke-popup__text,.bespoke-popup__card--pic .bespoke-popup__buttons{padding:0 14px;}
		.bespoke-popup__card--pic .bespoke-popup__test{margin:6px 44px 8px;}
		/* Videos: --r is the video's shape, --maxh the tallest it may be. */
		.bespoke-popup__video{display:block;width:100%;height:auto;margin:0 auto 18px;border-radius:8px;background:transparent;}
		.bespoke-popup__video[style]{aspect-ratio:var(--r);width:min(100%, calc(var(--maxh) * var(--r)));}
		.bespoke-popup__card{--maxh:45vh;}
		.bespoke-popup__card--pic{--maxh:50vh;}
		.bespoke-popup__card--pic-only{--maxh:calc(100vh - 170px);}
		.bespoke-popup__card--pic .bespoke-popup__video{margin-bottom:16px;border-radius:10px;}
		.bespoke-popup__card--pic .bespoke-popup__x,.bespoke-popup__card--pic .bespoke-popup__x:hover,.bespoke-popup__card--pic .bespoke-popup__x:focus-visible{top:14px;right:14px;z-index:2;width:34px;height:34px;line-height:34px;font-size:24px;border-radius:50%;background:rgba(14,14,16,.75);opacity:1;}
	</style>
	<script>
	(function () {
		// The boot stickers page's own notice comes first.
		var boot = document.getElementById('bespoke-boot-notice');
		if (boot && !boot.hidden) return;
		var boxes = document.querySelectorAll('.bespoke-popup');
		var now = Date.now();
		for (var i = 0; i < boxes.length; i++) {
			var box = boxes[i];
			var start = +box.getAttribute('data-start') || 0;
			var end = +box.getAttribute('data-end') || 0;
			// A saved copy of the page holds every pop-up that hadn't finished: pick by the clock now.
			if ((start && now < start) || (end && now >= end)) continue;
			var test = box.getAttribute('data-test') === '1';
			var key = box.getAttribute('data-key');
			// Closed once ('1'): show again on a product page if it's set to. Done ('2'): not again.
			var again = box.getAttribute('data-again') === '1';
			var product = box.getAttribute('data-product') === '1';
			if (!test) {
				var seen = '';
				try { seen = sessionStorage.getItem(key) || ''; } catch (e) {}
				if (seen === '2' || (seen && !(again && product))) continue;
			}
			show(box, key, test, (product || !again) ? '2' : '1');
			return;
		}
		function show(box, key, test, done) {
			var before = document.activeElement;
			function remember() { if (!test) { try { sessionStorage.setItem(key, done); } catch (e) {} } }
			var vids = box.querySelectorAll('video');
			function close() {
				box.hidden = true;
				for (var v = 0; v < vids.length; v++) { try { vids[v].pause(); } catch (e) {} }
				remember();
				document.removeEventListener('keydown', onKey);
				if (before && before.focus) before.focus();
			}
			function onKey(e) { if (e.key === 'Escape' || e.key === 'Esc') close(); }
			var closers = box.querySelectorAll('[data-close]');
			for (var j = 0; j < closers.length; j++) closers[j].addEventListener('click', close);
			var goes = box.querySelectorAll('[data-go]');
			for (var k = 0; k < goes.length; k++) goes[k].addEventListener('click', remember);
			box.hidden = false;
			// Videos start now, silently (browsers only autoplay muted video). People who
			// ask for less motion, or whose phone blocks autoplay, get a play button.
			var still = false;
			try { still = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
			Array.prototype.forEach.call(vids, function (vid) {
				vid.muted = true;
				if (still) { vid.controls = true; vid.preload = 'metadata'; return; }
				vid.preload = 'auto';
				var playing = vid.play();
				if (playing && playing.catch) playing.catch(function () { vid.controls = true; });
			});
			document.addEventListener('keydown', onKey);
			var ok = box.querySelector('.bespoke-popup__ok');
			if (ok) ok.focus();
		}
	})();
	</script>
	<?php
}, 60 );
