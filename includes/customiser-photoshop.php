<?php
/**
 * BEspoke Customiser — "Download for Photoshop" on armband orders.
 *
 * Nick rebuilds every armband order by hand in his master PSDs (5cm and 8cm,
 * on the NAS). This puts a button under each single-sided armband line on
 * the order screen. It downloads one .json file holding everything the
 * customer chose — design, colours, size, thickness, text, both badge spots —
 * with the badge pictures inside it, and tools/photoshop/BEspoke Order.jsx
 * reads it into the right master (Nick, 3 Nov 2026).
 *
 * ── Positions ─────────────────────────────────────────────────────────────
 * The preview draws every armband on the same flat strip whatever the size
 * or thickness: x 44–1155 and y 137–436 of its 1200-unit canvas, measured
 * from armbands-mask.png on 3 Nov 2026. So positions go out as fractions of
 * that strip rather than preview units:
 *   fx   −1 … 1 across the strip, 0 in the middle
 *   fy   distance from the strip's middle, as a share of its height
 *   s    a badge's box, or text's size, as a share of the strip's height
 * The script lays them on the band length the customer ordered, so a badge
 * near the end of the strip lands near the end of a 16cm band too.
 *
 * Double-sided armbands are left for later (Nick: "fewer and far between").
 *
 * @package BEspoke_Customiser
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The preview's flat band strip, in its 1200-unit space. */
const BESPOKE_PS_STRIP = [ 'x0' => 44, 'x1' => 1155, 'y0' => 137, 'y1' => 436 ];

/**
 * Is this order line an armband the Photoshop script can build?
 *
 * @param array $customisation Decoded _bespoke_customisation.
 */
function bespoke_ps_is_armband( $customisation ) {
	$type = (string) ( $customisation['type'] ?? '' );
	if ( $type === '' || $type === 'double_sided_armbands' ) {
		return false;
	}
	$base = function_exists( 'bespoke_inherit_product_type' ) ? bespoke_inherit_product_type( $type ) : $type;
	return $base === 'armbands';
}

/* ── The button, under the order line's spec card ───────────────────────── */

add_action( 'woocommerce_after_order_itemmeta', 'bespoke_ps_button', 20, 3 );

function bespoke_ps_button( $item_id, $item, $product ) {
	if ( ! current_user_can( 'edit_shop_orders' ) || ! is_a( $item, 'WC_Order_Item_Product' ) ) {
		return;
	}
	$customisation = json_decode( (string) $item->get_meta( '_bespoke_customisation' ), true );
	if ( ! is_array( $customisation ) || ! bespoke_ps_is_armband( $customisation ) ) {
		return;
	}
	$url = wp_nonce_url(
		add_query_arg(
			[
				'action'   => 'bespoke_photoshop_export',
				'order_id' => $item->get_order_id(),
				'item_id'  => $item_id,
			],
			admin_url( 'admin-post.php' )
		),
		'bespoke_photoshop_' . $item_id
	);
	echo '<p style="margin:8px 0 0;"><a class="button" href="' . esc_url( $url ) . '">Download for Photoshop</a></p>';
}

/* ── The download ───────────────────────────────────────────────────────── */

add_action( 'admin_post_bespoke_photoshop_export', 'bespoke_ps_export' );

function bespoke_ps_export() {
	$item_id  = absint( $_GET['item_id'] ?? 0 );
	$order_id = absint( $_GET['order_id'] ?? 0 );

	if ( ! current_user_can( 'edit_shop_orders' ) ) {
		wp_die( 'You are not allowed to download this.', 403 );
	}
	check_admin_referer( 'bespoke_photoshop_' . $item_id );

	$order = wc_get_order( $order_id );
	$item  = $order ? $order->get_item( $item_id ) : null;
	if ( ! $order || ! $item || ! is_a( $item, 'WC_Order_Item_Product' ) ) {
		wp_die( 'That order line could not be found.', 404 );
	}

	$customisation = json_decode( (string) $item->get_meta( '_bespoke_customisation' ), true );
	if ( ! is_array( $customisation ) || ! bespoke_ps_is_armband( $customisation ) ) {
		wp_die( 'This order line is not a single-sided armband.', 400 );
	}

	$payload = bespoke_ps_payload( $order, $item, $customisation );

	$name = sanitize_file_name(
		$order->get_order_number() . ' ' . $payload['club'] . ' ' . $payload['design']['label'] . ' ' . $payload['size_cm'] . 'cm.json'
	);

	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	echo wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
	exit;
}

/* ── Many orders at once: Bulk actions on the Orders list ─────────────────
 * Tick orders, choose "Download armbands for Photoshop", and get ONE file
 * holding every single-sided armband line in them. The script files each
 * into its club's folder and builds them unattended (Nick, 3 Nov 2026).
 * Both order screens: HPOS (wc-orders) and the older posts list. */

add_filter( 'bulk_actions-woocommerce_page_wc-orders', 'bespoke_ps_bulk_action' );
add_filter( 'bulk_actions-edit-shop_order', 'bespoke_ps_bulk_action' );

function bespoke_ps_bulk_action( $actions ) {
	$actions['bespoke_photoshop'] = 'Download armbands for Photoshop';
	return $actions;
}

add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', 'bespoke_ps_bulk_download', 10, 3 );
add_filter( 'handle_bulk_actions-edit-shop_order', 'bespoke_ps_bulk_download', 10, 3 );

/**
 * WordPress has already checked the list's nonce before calling this.
 *
 * @param string $redirect
 * @param string $action
 * @param array  $ids Order IDs.
 * @return string
 */
function bespoke_ps_bulk_download( $redirect, $action, $ids ) {
	if ( $action !== 'bespoke_photoshop' || ! current_user_can( 'edit_shop_orders' ) ) {
		return $redirect;
	}
	$orders = [];
	$numbers = [];
	foreach ( (array) $ids as $id ) {
		$order = wc_get_order( absint( $id ) );
		if ( ! $order ) {
			continue;
		}
		foreach ( $order->get_items() as $item ) {
			$customisation = json_decode( (string) $item->get_meta( '_bespoke_customisation' ), true );
			if ( is_array( $customisation ) && bespoke_ps_is_armband( $customisation ) ) {
				$orders[]  = bespoke_ps_payload( $order, $item, $customisation );
				$numbers[] = $order->get_order_number();
			}
		}
	}
	if ( ! $orders ) {
		return add_query_arg( 'bespoke_ps_none', 1, $redirect );
	}

	$numbers = array_values( array_unique( $numbers ) );
	$name    = sanitize_file_name( 'BEspoke armbands ' . gmdate( 'Y-m-d Hi' ) . ' (' . count( $orders ) . ').json' );
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	echo wp_json_encode(
		[
			'format'  => 'bespoke-photoshop-batch-1',
			'made'    => gmdate( 'c' ),
			'numbers' => $numbers,
			'orders'  => $orders,
		],
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	);
	exit;
}

/** Nothing to download: say why, rather than silently reloading the list. */
add_action( 'admin_notices', function () {
	if ( empty( $_GET['bespoke_ps_none'] ) ) {
		return;
	}
	echo '<div class="notice notice-warning is-dismissible"><p>None of the chosen orders has a single-sided armband to download for Photoshop.</p></div>';
} );

/**
 * Everything the script needs for one armband line.
 *
 * @param WC_Order              $order
 * @param WC_Order_Item_Product $item
 * @param array                 $customisation
 * @return array
 */
function bespoke_ps_payload( $order, $item, $customisation ) {
	$d       = (array) ( $customisation['data'] ?? [] );
	$colours = (array) ( $d['colours'] ?? [] );
	$hidden  = (array) ( $d['hidden_elements'] ?? [] );
	$rot     = (array) ( $d['rotation'] ?? [] );

	$club = trim( (string) $order->get_meta( '_billing_club' ) );
	if ( $club === '' ) {
		$club = trim( (string) $order->get_billing_company() );
	}
	if ( $club === '' ) {
		$club = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	}

	// "28cm" → 28. Thickness: the alt background is the 8cm band.
	$size_cm   = (int) preg_replace( '/[^0-9]/', '', (string) ( $d['size'] ?? '' ) );
	$thickness = ( ( $d['bg_variant'] ?? '' ) === 'alt' || stripos( (string) ( $d['bg_variant_label'] ?? '' ), '8cm' ) !== false ) ? 8 : 5;

	$slug   = (string) ( $d['design'] ?? '' );
	$label  = function_exists( 'bespoke_design_label' ) ? bespoke_design_label( $slug ) : $slug;
	$pats   = (array) ( $colours['patterns'] ?? [] );
	$pgrads = (array) ( $colours['pattern_gradients'] ?? [] );

	// Badge spots: the club badge's own spot is the left one unless the
	// customer swapped sides. The other spot shows the club badge again,
	// a second picture, or nothing.
	$badge  = (array) ( $d['badge'] ?? [] );
	$badge2 = (array) ( $d['badge2'] ?? [] );
	$mode   = (string) ( $badge2['mode'] ?? 'same' );
	$swap   = ! empty( $badge2['swap'] );
	$club_key  = $swap ? 'badgeR' : 'badgeL';
	$other_key = $swap ? 'badgeL' : 'badgeR';
	$size      = (float) ( $badge['size'] ?? 0 );

	$images = [];
	$badges = [];
	if ( ! empty( $badge['url'] ) ) {
		$images['club'] = bespoke_ps_image( (string) $badge['url'] );
		if ( ! in_array( $club_key, $hidden, true ) ) {
			$badges[] = bespoke_ps_badge( $club_key, 'club', (float) ( $badge['x'] ?? 0 ), (float) ( $badge['y'] ?? 0 ), $size, (float) ( $rot[ $club_key ] ?? 0 ) );
		}
		if ( $mode !== 'none' && ! in_array( $other_key, $hidden, true ) ) {
			$use = 'club';
			if ( $mode === 'different' && ! empty( $badge2['url'] ) ) {
				$images['second'] = bespoke_ps_image( (string) $badge2['url'] );
				$use              = 'second';
			}
			// Orders before 3 Nov 2026 never saved this spot: the starting
			// spots mirror each other about the middle, so mirror it.
			$ox = isset( $badge2['x'] ) && $badge2['x'] !== null ? (float) $badge2['x'] : 1200 - (float) ( $badge['x'] ?? 0 );
			$oy = isset( $badge2['y'] ) && $badge2['y'] !== null ? (float) $badge2['y'] : (float) ( $badge['y'] ?? 0 );
			$badges[] = bespoke_ps_badge( $other_key, $use, $ox, $oy, $size, (float) ( $rot[ $other_key ] ?? 0 ) );
		}
	}

	// The main text ("C", "CAPTAIN" …) is the armband's single text field.
	$name_pos = (array) ( $d['positions']['name'] ?? [] );
	$text     = null;
	$words    = (string) ( $d['left']['name'] ?? '' );
	if ( $words !== '' && ! in_array( 'nameL', $hidden, true ) ) {
		$text = bespoke_ps_text(
			$words,
			(string) ( $d['fonts']['name'] ?? '' ),
			(string) ( $colours['name_text'] ?? '' ),
			(float) ( $name_pos['x'] ?? 600 ),
			(float) ( $name_pos['y'] ?? 290 ),
			(float) ( $name_pos['size'] ?? 0 ),
			(float) ( $rot['nameL'] ?? 0 )
		);
	}
	$boxes = [];
	foreach ( (array) ( $d['text_boxes'] ?? [] ) as $b ) {
		$boxes[] = bespoke_ps_text( (string) $b['text'], (string) $b['font'], (string) $b['colour'], (float) $b['x'], (float) $b['y'], (float) $b['size'], (float) $b['rotation'] );
	}

	return [
		'format'     => 'bespoke-photoshop-1',
		'made'       => gmdate( 'c' ),
		'order'      => (string) $order->get_order_number(),
		'item_id'    => (int) $item->get_id(),
		'club'       => $club,
		'customer'   => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
		'product'    => $item->get_name(),
		'type'       => (string) ( $customisation['type'] ?? '' ),
		'quantity'   => (int) $item->get_quantity(),
		'size_cm'    => $size_cm,
		'thickness'  => $thickness,
		'design'     => [ 'slug' => $slug, 'label' => $label ],
		'colours'    => [
			'background'          => (string) ( $colours['background'] ?? '' ),
			'pattern'             => (string) ( $pats[0] ?? ( $colours['pattern'] ?? '' ) ),
			'background_gradient' => $colours['bg_gradient'] ?? null,
			'pattern_gradient'    => $pgrads[0] ?? null,
		],
		'text'       => $text,
		'text_boxes' => $boxes,
		'badges'     => $badges,
		'images'     => $images,
		'notes'      => (string) ( $d['notes'] ?? '' ),
		'preview'    => (string) ( $d['preview_url'] ?? '' ),
	];
}

/** One badge spot, its position as fractions of the preview strip. */
function bespoke_ps_badge( $spot, $image, $x, $y, $size, $rotation ) {
	return array_merge( [ 'spot' => $spot, 'image' => $image, 'rotation' => round( $rotation, 1 ) ], bespoke_ps_place( $x, $y, $size ) );
}

/** One piece of text, its position and size as fractions of the preview strip. */
function bespoke_ps_text( $words, $font, $colour, $x, $y, $size, $rotation ) {
	return array_merge(
		[ 'text' => $words, 'font' => $font, 'colour' => $colour, 'rotation' => round( $rotation, 1 ) ],
		bespoke_ps_place( $x, $y, $size )
	);
}

/** Preview units → fractions of the strip (see the header). */
function bespoke_ps_place( $x, $y, $size ) {
	$s  = BESPOKE_PS_STRIP;
	$cx = ( $s['x0'] + $s['x1'] ) / 2;
	$hw = ( $s['x1'] - $s['x0'] ) / 2;
	$cy = ( $s['y0'] + $s['y1'] ) / 2;
	$h  = $s['y1'] - $s['y0'] + 1;
	return [
		'fx' => round( ( $x - $cx ) / $hw, 4 ),
		'fy' => round( ( $y - $cy ) / $h, 4 ),
		's'  => round( $size / $h, 4 ),
		'raw' => [ 'x' => $x, 'y' => $y, 'size' => $size ],
	];
}

/**
 * A badge picture from our own uploads, as base64 for the script. Anything
 * outside the uploads folder, or missing, comes back without data and the
 * script says so.
 *
 * @param string $url
 * @return array
 */
function bespoke_ps_image( $url ) {
	$out  = [ 'url' => $url, 'filename' => wp_basename( strtok( $url, '?' ) ), 'data' => '' ];
	$up   = wp_upload_dir();
	$path = str_replace( $up['baseurl'], $up['basedir'], strtok( $url, '?' ) );
	$real = realpath( $path );
	$root = realpath( $up['basedir'] );
	if ( $real && $root && strpos( $real, $root ) === 0 && is_file( $real ) && filesize( $real ) <= 15 * MB_IN_BYTES ) {
		$out['data'] = base64_encode( (string) file_get_contents( $real ) );
	}
	return $out;
}
