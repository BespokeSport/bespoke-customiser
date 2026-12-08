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
 * Double-sided armbands (1.5.4): the order file also carries the inside face
 * as `inside`, built the same way, and the script stacks it in the row under
 * the outside on the same sheet (Nick, 4 Nov 2026: "we just stack them in the
 * same photoshop files"; his print settings flip it, so it is not mirrored).
 * Orders before 1.5.4 never saved where the inside's badges and "C" sat, so
 * those use the product's starting spots.
 *
 * Shin pads (1.5.3) and shin pad sleeves (1.5.35) get the button too; see
 * "Shin pads" below. Sleeves are built from the shin pad design files,
 * placed into Nick's Small / Medium / Large Sleeve sheets.
 *
 * Grip socks (1.5.36): Nick's template has every size side by side, each
 * a smart object with its own badge box, name and number. The script fills
 * in the ordered size with the customer's words, fonts, colours and badge
 * in the template's own places; the customer's drag positions are not used
 * (Nick, 8 Dec 2026: "use my template and just populate").
 *
 * Boot stickers (1.5.37) are built in Illustrator, not Photoshop, so their
 * lines get "Download for Illustrator" instead (button and Bulk action),
 * read by tools/illustrator/BEspoke Boot Stickers.jsx. The file carries each
 * sticker's height, the text's words / font / colour, the flag's country
 * and shape, and the badge trimmed to its artwork (as the customiser sizes
 * it), so the script can make each one exactly the height ordered (Nick,
 * 8 Dec 2026).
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
	if ( $type === '' ) {
		return false;
	}
	$base = function_exists( 'bespoke_inherit_product_type' ) ? bespoke_inherit_product_type( $type ) : $type;
	return $base === 'armbands';
}

/**
 * Which build an order line gets: 'armbands', 'shinpads', 'sleeves',
 * 'gripsocks', 'bootstickers' (Illustrator) or ''. Each only as its own
 * product type. Sleeves are the shin pad design files placed into Nick's
 * sleeve sheets (Nick, 8 Dec 2026); grip socks fill in Nick's grip sock
 * template.
 *
 * @param array $customisation Decoded _bespoke_customisation.
 * @return string
 */
function bespoke_ps_kind( $customisation ) {
	if ( bespoke_ps_is_armband( $customisation ) ) {
		return 'armbands';
	}
	$kinds = [ 'shinpads' => 'shinpads', 'shinpad_sleeves' => 'sleeves', 'gripsocks' => 'gripsocks', 'boot_stickers' => 'bootstickers' ];
	return $kinds[ (string) ( $customisation['type'] ?? '' ) ] ?? '';
}

/** Which program builds a kind: boot stickers are Illustrator, the rest Photoshop. */
function bespoke_ps_program( $kind ) {
	return $kind === 'bootstickers' ? 'illustrator' : 'photoshop';
}

/** The order file for one line, whichever product it is. */
function bespoke_ps_build_payload( $order, $item, $customisation ) {
	$kind = bespoke_ps_kind( $customisation );
	if ( $kind === 'gripsocks' ) {
		return bespoke_ps_payload_gripsocks( $order, $item, $customisation );
	}
	if ( $kind === 'bootstickers' ) {
		return bespoke_ps_payload_boot( $order, $item, $customisation );
	}
	return $kind === 'shinpads' || $kind === 'sleeves'
		? bespoke_ps_payload_shinpads( $order, $item, $customisation, $kind )
		: bespoke_ps_payload( $order, $item, $customisation );
}

/** The club name for the order's folder: the checkout's club, else the company, else the customer. */
function bespoke_ps_club( $order ) {
	$club = trim( (string) $order->get_meta( '_billing_club' ) );
	if ( $club === '' ) {
		$club = trim( (string) $order->get_billing_company() );
	}
	if ( $club === '' ) {
		$club = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	}
	return $club;
}

/* ── The button, under the order line's spec card ───────────────────────── */

add_action( 'woocommerce_after_order_itemmeta', 'bespoke_ps_button', 20, 3 );

function bespoke_ps_button( $item_id, $item, $product ) {
	if ( ! current_user_can( 'edit_shop_orders' ) || ! is_a( $item, 'WC_Order_Item_Product' ) ) {
		return;
	}
	$customisation = json_decode( (string) $item->get_meta( '_bespoke_customisation' ), true );
	$kind          = is_array( $customisation ) ? bespoke_ps_kind( $customisation ) : '';
	if ( $kind === '' ) {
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
	$label = bespoke_ps_program( $kind ) === 'illustrator' ? 'Download for Illustrator' : 'Download for Photoshop';
	echo '<p style="margin:8px 0 0;"><a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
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
	if ( ! is_array( $customisation ) || bespoke_ps_kind( $customisation ) === '' ) {
		wp_die( 'This order line is not an armband, shin pads, sleeves, grip socks or boot stickers.', 400 );
	}

	$payload = bespoke_ps_build_payload( $order, $item, $customisation );

	$size = isset( $payload['size_cm'] ) ? $payload['size_cm'] . 'cm' : (string) ( $payload['size'] ?? '' );
	$name = sanitize_file_name(
		trim( $order->get_order_number() . ' ' . $payload['club'] . ' ' . $payload['design']['label'] . ' ' . $size ) . '.json'
	);

	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	echo wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
	exit;
}

/* ── Many orders at once: Bulk actions on the Orders list ─────────────────
 * Tick orders, choose "Download for Photoshop", and get ONE file holding
 * every armband, shin pad, sleeve and grip sock line in them. The script
 * files each into its club's folder and builds them unattended (Nick,
 * 3 Nov 2026). "Download for Illustrator" does the same for boot sticker
 * lines (Nick, 8 Dec 2026), so each program gets only what it builds.
 * Both order screens: HPOS (wc-orders) and the older posts list. */

add_filter( 'bulk_actions-woocommerce_page_wc-orders', 'bespoke_ps_bulk_action' );
add_filter( 'bulk_actions-edit-shop_order', 'bespoke_ps_bulk_action' );

function bespoke_ps_bulk_action( $actions ) {
	$actions['bespoke_photoshop']   = 'Download for Photoshop';
	$actions['bespoke_illustrator'] = 'Download for Illustrator';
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
	$programs = [ 'bespoke_photoshop' => 'photoshop', 'bespoke_illustrator' => 'illustrator' ];
	if ( ! isset( $programs[ $action ] ) || ! current_user_can( 'edit_shop_orders' ) ) {
		return $redirect;
	}
	$program = $programs[ $action ];
	$orders  = [];
	$numbers = [];
	foreach ( (array) $ids as $id ) {
		$order = wc_get_order( absint( $id ) );
		if ( ! $order ) {
			continue;
		}
		foreach ( $order->get_items() as $item ) {
			$customisation = json_decode( (string) $item->get_meta( '_bespoke_customisation' ), true );
			$kind          = is_array( $customisation ) ? bespoke_ps_kind( $customisation ) : '';
			if ( $kind !== '' && bespoke_ps_program( $kind ) === $program ) {
				$orders[]  = bespoke_ps_build_payload( $order, $item, $customisation );
				$numbers[] = $order->get_order_number();
			}
		}
	}
	if ( ! $orders ) {
		return add_query_arg( 'bespoke_ps_none', $program, $redirect );
	}

	$numbers = array_values( array_unique( $numbers ) );
	$name    = sanitize_file_name( 'BEspoke ' . ( $program === 'illustrator' ? 'Illustrator' : 'Photoshop' ) . ' ' . gmdate( 'Y-m-d Hi' ) . ' (' . count( $orders ) . ').json' );
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	echo wp_json_encode(
		[
			'format'  => 'bespoke-' . $program . '-batch-1',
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
	$text = $_GET['bespoke_ps_none'] === 'illustrator'
		? 'None of the chosen orders has boot stickers to download for Illustrator.'
		: 'None of the chosen orders has an armband, shin pads, sleeves or grip socks to download for Photoshop.';
	echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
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
	$d    = (array) ( $customisation['data'] ?? [] );
	$type = (string) ( $customisation['type'] ?? '' );

	$club = bespoke_ps_club( $order );

	// "28cm" → 28. Thickness: the alt background is the 8cm band.
	$size_cm   = (int) preg_replace( '/[^0-9]/', '', (string) ( $d['size'] ?? '' ) );
	$thickness = ( ( $d['bg_variant'] ?? '' ) === 'alt' || stripos( (string) ( $d['bg_variant_label'] ?? '' ), '8cm' ) !== false ) ? 8 : 5;

	// The outside face: the only face of a single-sided band.
	$outside = bespoke_ps_armband_face( [
		'design'     => (string) ( $d['design'] ?? '' ),
		'colours'    => (array) ( $d['colours'] ?? [] ),
		'font'       => (string) ( $d['fonts']['name'] ?? '' ),
		'words'      => (string) ( $d['left']['name'] ?? '' ),
		'hidden'     => (array) ( $d['hidden_elements'] ?? [] ),
		'rotation'   => (array) ( $d['rotation'] ?? [] ),
		'badge'      => (array) ( $d['badge'] ?? [] ),
		'badge2'     => (array) ( $d['badge2'] ?? [] ),
		'name'       => (array) ( $d['positions']['name'] ?? [] ),
		'text_boxes' => (array) ( $d['text_boxes'] ?? [] ),
	] );

	// The inside face of a double-sided band. Its badges and "C" go where
	// the customer put them (saved from 1.5.4), else on the starting spots.
	$inside = null;
	$in     = $d['face_inside'] ?? null;
	if ( is_array( $in ) ) {
		$pos   = (array) ( $in['positions_all'] ?? [] );
		$exact = ! empty( $pos );
		$start = bespoke_ps_armband_start( $type );
		foreach ( $start as $k => $p ) {
			if ( ! isset( $pos[ $k ]['x'], $pos[ $k ]['y'] ) ) {
				$pos[ $k ] = $p;
			}
		}
		$in_badge2 = (array) ( $in['badge2'] ?? [] );
		$swap      = ! empty( $in_badge2['swap'] );
		$club_key  = $swap ? 'badgeR' : 'badgeL';
		$other_key = $swap ? 'badgeL' : 'badgeR';
		$sizes     = (array) ( $in['sizes'] ?? [] );
		$in_badge  = (array) ( $in['badge'] ?? [] );

		$inside = bespoke_ps_armband_face( [
			'design'     => (string) ( $in['design'] ?? '' ),
			'colours'    => (array) ( $in['colours'] ?? [] ),
			'font'       => (string) ( $in['fonts']['name'] ?? '' ),
			'words'      => (string) ( $in['left']['name'] ?? '' ),
			'hidden'     => (array) ( $in['hidden_elements'] ?? [] ),
			'rotation'   => (array) ( $in['rotation'] ?? [] ),
			'badge'      => array_merge( $in_badge, [
				'x'    => (float) $pos[ $club_key ]['x'],
				'y'    => (float) $pos[ $club_key ]['y'],
				'size' => (float) ( $sizes['badge'] ?? ( $in_badge['size'] ?? 0 ) ),
			] ),
			'badge2'     => array_merge( $in_badge2, [
				'x' => (float) $pos[ $other_key ]['x'],
				'y' => (float) $pos[ $other_key ]['y'],
			] ),
			'name'       => [
				'x'    => (float) $pos['nameL']['x'],
				'y'    => (float) $pos['nameL']['y'],
				'size' => (float) ( $sizes['name'] ?? 0 ),
			],
			'text_boxes' => (array) ( $in['text_boxes'] ?? [] ),
		] );
		$inside['positions'] = $exact ? 'exact' : 'starting spots';
		$inside['preview']   = (string) ( $in['preview_url'] ?? '' );
	}

	return array_merge(
		[
			'format'    => 'bespoke-photoshop-1',
			'made'      => gmdate( 'c' ),
			'order'     => (string) $order->get_order_number(),
			'item_id'   => (int) $item->get_id(),
			'club'      => $club,
			'customer'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'product'   => $item->get_name(),
			'type'      => $type,
			'quantity'  => (int) $item->get_quantity(),
			'size_cm'   => $size_cm,
			'thickness' => $thickness,
		],
		$outside,
		[
			'double_sided' => $type === 'double_sided_armbands' || $inside !== null,
			'inside'       => $inside,
			'notes'        => (string) ( $d['notes'] ?? '' ),
			'preview'      => (string) ( $d['preview_url'] ?? '' ),
		]
	);
}

/**
 * Where an armband's badges and "C" start in the customiser: the armband
 * defaults (customiser.html, "Per-product DEF overrides"), with any
 * placement saved for the product type on top.
 *
 * @param string $type Product type.
 * @return array { badgeL, badgeR, nameL } each { x, y } in preview units.
 */
function bespoke_ps_armband_start( $type ) {
	$start = [
		'badgeL' => [ 'x' => 330, 'y' => 290 ],
		'badgeR' => [ 'x' => 870, 'y' => 290 ],
		'nameL'  => [ 'x' => 600, 'y' => 290 ],
	];
	$saved = function_exists( 'bespoke_get_product_geometry' ) ? (array) bespoke_get_product_geometry( $type ) : [];
	foreach ( $start as $k => $p ) {
		if ( isset( $saved[ $k ]['x'], $saved[ $k ]['y'] ) ) {
			$start[ $k ] = [ 'x' => (float) $saved[ $k ]['x'], 'y' => (float) $saved[ $k ]['y'] ];
		}
	}
	return $start;
}

/**
 * One face of an armband: design, colours, main text, text boxes, badges
 * and their pictures.
 *
 * @param array $f { design, colours, font, words, hidden, rotation, badge,
 *                   badge2, name, text_boxes }, as the order stores them.
 * @return array
 */
function bespoke_ps_armband_face( $f ) {
	$colours = (array) $f['colours'];
	$hidden  = (array) $f['hidden'];
	$rot     = (array) $f['rotation'];

	$slug   = (string) $f['design'];
	$label  = function_exists( 'bespoke_design_label' ) ? bespoke_design_label( $slug ) : $slug;
	$pats   = (array) ( $colours['patterns'] ?? [] );
	$pgrads = (array) ( $colours['pattern_gradients'] ?? [] );

	// Badge spots: the club badge's own spot is the left one unless the
	// customer swapped sides. The other spot shows the club badge again,
	// a second picture, or nothing.
	$badge  = (array) $f['badge'];
	$badge2 = (array) $f['badge2'];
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
	$name_pos = (array) $f['name'];
	$text     = null;
	$words    = (string) $f['words'];
	if ( $words !== '' && ! in_array( 'nameL', $hidden, true ) ) {
		$text = bespoke_ps_text(
			$words,
			(string) $f['font'],
			(string) ( $colours['name_text'] ?? '' ),
			(float) ( $name_pos['x'] ?? 600 ),
			(float) ( $name_pos['y'] ?? 290 ),
			(float) ( $name_pos['size'] ?? 0 ),
			(float) ( $rot['nameL'] ?? 0 )
		);
	}
	$boxes = [];
	foreach ( (array) $f['text_boxes'] as $b ) {
		$boxes[] = bespoke_ps_text( (string) $b['text'], (string) $b['font'], (string) $b['colour'], (float) $b['x'], (float) $b['y'], (float) $b['size'], (float) $b['rotation'] );
	}

	return [
		'design'     => [ 'slug' => $slug, 'label' => $label ],
		'colours'    => [
			'background'          => (string) ( $colours['background'] ?? '' ),
			'pattern'             => (string) ( $pats[0] ?? ( $colours['pattern'] ?? '' ) ),
			'background_gradient' => $colours['bg_gradient'] ?? null,
			'pattern_gradient'    => $pgrads[0] ?? null,
			// 'shape': the fade ran over the band itself (orders from 1.5.14).
			'gradient_fit'        => (string) ( $colours['gradient_fit'] ?? '' ),
		],
		'text'       => $text,
		'text_boxes' => $boxes,
		'badges'     => $badges,
		'images'     => $images,
	];
}

/* ── Shin pads ────────────────────────────────────────────────────────────
 * Nick keeps one PSD per design (both pads, Large) and places the finished
 * sheet into his Small / Medium files (Nick, 4 Nov 2026). The preview draws
 * each pad as the design's pad-base SVG centred on (603.5, 593): left pad
 * x 114.5–553.5, right 655.5–1092.5, both y 181.5–1004.5 of 1200 (measured
 * from the live site's Pads-Base-V6 files, 4 Nov 2026). The print pads are a
 * different shape, so a spot goes out as fractions of its own pad:
 *   fx, fy  0 … 1 across and down the pad
 *   s       a badge's box, or text's size, as a share of the pad's width
 * The left pad's spots also came from the old single fields, so orders from
 * before positions_all (1.5.2) fill the right pad by moving the left one over. */

const BESPOKE_PS_PADS = [
	'L' => [ 'x0' => 114.5, 'y0' => 181.5, 'x1' => 553.5,  'y1' => 1004.5 ],
	'R' => [ 'x0' => 655.5, 'y0' => 181.5, 'x1' => 1092.5, 'y1' => 1004.5 ],
];

/* Shin pad sleeves (8 Dec 2026): the preview draws both sleeves from one
 * base picture that every sleeve design shares, ShinSleeves-Traditional.png;
 * its coloured part (between the white cuffs) is the printed part. Measured
 * from the live file's see-through edges, 8 Dec 2026. A spot goes out as
 * fractions of its own sleeve, the same way as a pad; the script works out
 * where that lands on the design file once it knows the sleeve sheet. */
const BESPOKE_PS_SLEEVES = [
	'L' => [ 'x0' => 111.2, 'y0' => 184.7, 'x1' => 591.8,  'y1' => 937.8 ],
	'R' => [ 'x0' => 611.7, 'y0' => 183.2, 'x1' => 1095.5, 'y1' => 939.3 ],
];

/**
 * Everything the script needs for one pair of shin pads, or of sleeves.
 *
 * @param WC_Order              $order
 * @param WC_Order_Item_Product $item
 * @param array                 $customisation
 * @param string                $kind 'shinpads' or 'sleeves'.
 * @return array
 */
function bespoke_ps_payload_shinpads( $order, $item, $customisation, $kind = 'shinpads' ) {
	$sleeves = $kind === 'sleeves';
	$boxes   = $sleeves ? BESPOKE_PS_SLEEVES : BESPOKE_PS_PADS;
	// Sizes when the order has none: each product's own starting sizes.
	$def_size = $sleeves ? [ 'badge' => 290, 'name' => 90, 'number' => 155 ] : [ 'badge' => 210, 'name' => 90, 'number' => 155 ];
	$d       = (array) ( $customisation['data'] ?? [] );
	$colours = (array) ( $d['colours'] ?? [] );
	$hidden  = (array) ( $d['hidden_elements'] ?? [] );
	$rot     = (array) ( $d['rotation'] ?? [] );
	$all     = (array) ( $d['positions_all'] ?? [] );
	$pos     = (array) ( $d['positions'] ?? [] );
	$badge   = (array) ( $d['badge'] ?? [] );

	$club = bespoke_ps_club( $order );

	// "SMALL" / "Medium" / "L" … → Small, Medium or Large.
	$raw_size = trim( (string) ( $d['size'] ?? '' ) );
	$first    = strtolower( substr( $raw_size, 0, 1 ) );
	$size     = $first === 's' ? 'Small' : ( $first === 'm' ? 'Medium' : 'Large' );

	$slug  = (string) ( $d['design'] ?? '' );
	$label = function_exists( 'bespoke_design_label' ) ? bespoke_design_label( $slug ) : $slug;

	// Where each element sits: the full set when the order has it, else the
	// left ones from the old fields and the right ones moved across a pad.
	$left_spot = [
		'badgeL' => [ 'x' => (float) ( $badge['x'] ?? 330 ), 'y' => (float) ( $badge['y'] ?? 400 ) ],
		'nameL'  => [ 'x' => (float) ( $pos['name']['x'] ?? 330 ), 'y' => (float) ( $pos['name']['y'] ?? 700 ) ],
		'numL'   => [ 'x' => (float) ( $pos['number']['x'] ?? 330 ), 'y' => (float) ( $pos['number']['y'] ?? 820 ) ],
	];
	$spot = function ( $key ) use ( $all, $left_spot, $boxes ) {
		if ( isset( $all[ $key ]['x'], $all[ $key ]['y'] ) ) {
			return [ 'x' => (float) $all[ $key ]['x'], 'y' => (float) $all[ $key ]['y'] ];
		}
		$l    = $left_spot[ substr( $key, 0, -1 ) . 'L' ];
		$move = substr( $key, -1 ) === 'R' ? $boxes['R']['x0'] - $boxes['L']['x0'] : 0;
		return [ 'x' => $l['x'] + $move, 'y' => $l['y'] ];
	};

	$images = [];
	if ( ! empty( $badge['url'] ) ) {
		$images['club'] = bespoke_ps_image( (string) $badge['url'] );
	}

	$pads = [];
	foreach ( [ 'L' => 'left', 'R' => 'right' ] as $side => $word ) {
		$pad   = [ 'name' => null, 'number' => null, 'badge' => null ];
		$words = (string) ( $d[ $word ]['name'] ?? '' );
		if ( $words !== '' && ! in_array( 'name' . $side, $hidden, true ) ) {
			$p           = $spot( 'name' . $side );
			$pad['name'] = array_merge(
				[ 'text' => $words, 'font' => (string) ( $d['fonts']['name'] ?? '' ), 'colour' => (string) ( $colours['name_text'] ?? '' ), 'rotation' => round( (float) ( $rot[ 'name' . $side ] ?? 0 ), 1 ) ],
				bespoke_ps_pad_place( $side, $p['x'], $p['y'], (float) ( $pos['name']['size'] ?? $def_size['name'] ), $boxes )
			);
		}
		$number = (string) ( $d[ $word ]['number'] ?? '' );
		if ( $number !== '' && ! in_array( 'num' . $side, $hidden, true ) ) {
			$p             = $spot( 'num' . $side );
			$pad['number'] = array_merge(
				[ 'text' => $number, 'font' => (string) ( $d['fonts']['number'] ?? '' ), 'colour' => (string) ( $colours['number_text'] ?? '' ), 'rotation' => round( (float) ( $rot[ 'num' . $side ] ?? 0 ), 1 ) ],
				bespoke_ps_pad_place( $side, $p['x'], $p['y'], (float) ( $pos['number']['size'] ?? $def_size['number'] ), $boxes )
			);
		}
		if ( isset( $images['club'] ) && ! in_array( 'badge' . $side, $hidden, true ) ) {
			$p            = $spot( 'badge' . $side );
			$pad['badge'] = array_merge(
				[ 'image' => 'club', 'rotation' => round( (float) ( $rot[ 'badge' . $side ] ?? 0 ), 1 ) ],
				bespoke_ps_pad_place( $side, $p['x'], $p['y'], (float) ( $badge['size'] ?? $def_size['badge'] ), $boxes )
			);
		}
		$pads[ $side ] = $pad;
	}

	return [
		'format'    => 'bespoke-photoshop-1',
		'kind'      => $sleeves ? 'sleeves' : 'shinpads',
		// Sleeves: spots are fractions of the preview's sleeve, not a pad.
		'boxes'     => $sleeves ? 'sleeve' : 'pad',
		'made'      => gmdate( 'c' ),
		'order'     => (string) $order->get_order_number(),
		'item_id'   => (int) $item->get_id(),
		'club'      => $club,
		'customer'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
		'product'   => $item->get_name(),
		'type'      => (string) ( $customisation['type'] ?? '' ),
		'quantity'  => (int) $item->get_quantity(),
		'size'      => $size,
		'size_raw'  => $raw_size,
		'design'    => [ 'slug' => $slug, 'label' => $label ],
		'zones'     => bespoke_ps_design_zones( $slug, $colours, (string) ( $customisation['type'] ?? '' ) ),
		'pads'      => $pads,
		'images'    => $images,
		'notes'     => (string) ( $d['notes'] ?? '' ),
		'preview'   => (string) ( $d['preview_url'] ?? '' ),
		'positions' => $all ? 'exact' : 'left pad copied across',
	];
}

/* ── Grip socks ─────────────────────────────────────────────────────────────
 * Everything comes from the customer's choices except where things sit:
 * the script uses the places in Nick's template (see the header). Each sock
 * carries its own name and number, since the customer can make them
 * differ; a removed name, number or badge goes out as nothing. */

/**
 * Everything the script needs for one line of grip socks.
 *
 * @param WC_Order              $order
 * @param WC_Order_Item_Product $item
 * @param array                 $customisation
 * @return array
 */
function bespoke_ps_payload_gripsocks( $order, $item, $customisation ) {
	$d       = (array) ( $customisation['data'] ?? [] );
	$colours = (array) ( $d['colours'] ?? [] );
	$fonts   = (array) ( $d['fonts'] ?? [] );
	$hidden  = (array) ( $d['hidden_elements'] ?? [] );
	$badge   = (array) ( $d['badge'] ?? [] );

	// The line's own options: "UK 7-9 (L)" and "Outside Facing" /
	// "Inside & Outside Facing (extra £2)", on the line or its variation.
	$options = [];
	$variation = $item->get_variation_id() ? wc_get_product( $item->get_variation_id() ) : null;
	if ( $variation ) {
		foreach ( (array) $variation->get_attributes() as $key => $value ) {
			$options[ strtolower( (string) $key ) ] = is_scalar( $value ) ? (string) $value : '';
		}
	}
	foreach ( $item->get_meta_data() as $meta ) {
		if ( is_scalar( $meta->value ) && strpos( (string) $meta->key, '_' ) !== 0 ) {
			$options[ strtolower( (string) $meta->key ) ] = (string) $meta->value;
		}
	}
	$print_label = '';
	$size_option = '';
	foreach ( $options as $key => $value ) {
		if ( strpos( $key, 'outside' ) !== false || strpos( $key, 'facing' ) !== false ) {
			$print_label = $value;
		} elseif ( $key === 'size' || $key === 'pa_size' ) {
			$size_option = $value;
		}
	}
	$both = $print_label !== '' ? stripos( $print_label, 'inside' ) !== false : ( $d['bg_variant'] ?? '' ) === 'alt';

	$raw_size = trim( (string) ( $d['size'] ?? '' ) );
	$size     = bespoke_ps_sock_size( $raw_size );
	if ( $size === '' ) {
		$size = bespoke_ps_sock_size( $size_option );
	}

	$images = [];
	if ( ! empty( $badge['url'] ) ) {
		$images['club'] = bespoke_ps_image( (string) $badge['url'] );
	}

	$socks = [];
	foreach ( [ 'L' => 'left', 'R' => 'right' ] as $side => $word ) {
		$sock  = [ 'name' => null, 'number' => null, 'badge' => false ];
		$words = trim( (string) ( $d[ $word ]['name'] ?? '' ) );
		if ( $words !== '' && ! in_array( 'name' . $side, $hidden, true ) ) {
			$sock['name'] = [ 'text' => $words, 'font' => (string) ( $fonts['name'] ?? '' ), 'colour' => (string) ( $colours['name_text'] ?? '' ) ];
		}
		$number = trim( (string) ( $d[ $word ]['number'] ?? '' ) );
		if ( $number !== '' && ! in_array( 'num' . $side, $hidden, true ) ) {
			$sock['number'] = [ 'text' => $number, 'font' => (string) ( $fonts['number'] ?? '' ), 'colour' => (string) ( $colours['number_text'] ?? '' ) ];
		}
		$sock['badge']  = isset( $images['club'] ) && ! in_array( 'badge' . $side, $hidden, true );
		$socks[ $side ] = $sock;
	}

	return [
		'format'   => 'bespoke-photoshop-1',
		'kind'     => 'gripsocks',
		'made'     => gmdate( 'c' ),
		'order'    => (string) $order->get_order_number(),
		'item_id'  => (int) $item->get_id(),
		'club'     => bespoke_ps_club( $order ),
		'customer' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
		'product'  => $item->get_name(),
		'type'     => (string) ( $customisation['type'] ?? '' ),
		'quantity' => (int) $item->get_quantity(),
		'size'     => $size,
		'size_raw' => $raw_size !== '' ? $raw_size : $size_option,
		'print'    => $both ? 'both' : 'outside',
		'print_label' => $print_label,
		// No design to choose: the label names the product in file names.
		'design'   => [ 'slug' => '', 'label' => 'Grip socks' ],
		'socks'    => $socks,
		'images'   => $images,
		'notes'    => (string) ( $d['notes'] ?? '' ),
		'preview'  => (string) ( $d['preview_url'] ?? '' ),
	];
}

/**
 * A boot sticker line, for the Illustrator script (Nick, 8 Dec 2026). One
 * pair is always made: one of each sticker for each boot, times the
 * quantity. Each sticker carries the height it is made at, in mm:
 *  - text: the words, font and colour; the height is the capitals'.
 *  - flag: the country and shape, and the website's own flag picture as a
 *    stand-in (the script uses Nick's flag files first).
 *  - badge: the picture, and the part of it that is artwork. The customiser
 *    sizes a badge on that part, not the whole picture (bespokeImageArt), so
 *    the script crops to it and makes that part the height ordered.
 * Orders from before 17 Oct 2026 carry text_height_mm / badge_width_mm.
 *
 * @param WC_Order              $order
 * @param WC_Order_Item_Product $item
 * @param array                 $customisation
 * @return array
 */
function bespoke_ps_payload_boot( $order, $item, $customisation ) {
	$d     = (array) ( $customisation['data'] ?? [] );
	$boot  = (array) ( $d['boot'] ?? [] );
	$picks = (array) ( $boot['picks'] ?? [] );
	$sizes = (array) ( $boot['sizes'] ?? [] );
	$mm    = defined( 'BESPOKE_BOOT_STICKER_MM' ) ? BESPOKE_BOOT_STICKER_MM : 10;
	$old   = empty( $boot['height_mm'] ) && empty( $sizes );
	$tall  = function ( $kind, $fallback ) use ( $sizes, $mm ) {
		$v = (float) ( $sizes[ $kind ] ?? $fallback );
		return $v > 0 ? $v : $mm;
	};
	$stickers = [ 'text' => null, 'flag' => null, 'badge' => null ];

	$words = trim( (string) ( $d['left']['name'] ?? '' ) );
	if ( ! empty( $picks['text'] ) ) {
		$stickers['text'] = [
			'text'   => $words,
			'font'   => (string) ( $d['fonts']['name'] ?? '' ),
			'colour' => (string) ( $d['colours']['name_text'] ?? '' ),
			'mm'     => $old && ! empty( $boot['text_height_mm'] ) ? (float) $boot['text_height_mm'] : $tall( 'text', $boot['height_mm'] ?? $mm ),
		];
	}

	$f = (array) ( $boot['flag'] ?? [] );
	if ( ! empty( $picks['flag'] ) ) {
		$country = (string) ( $f['country'] ?? '' );
		$shape   = ( $f['shape'] ?? '' ) === 'rect' ? 'rect' : 'round';
		$picture = [ 'filename' => '', 'data' => '' ];
		if ( $country !== '' && defined( 'BESPOKE_PLUGIN_DIR' ) ) {
			foreach ( [ $shape, $shape === 'round' ? 'rect' : 'round' ] as $try ) {
				$name = basename( ( $try === 'round' ? 'Round_' : '' ) . $country . '.png' );
				$path = BESPOKE_PLUGIN_DIR . 'assets/flags/' . $name;
				if ( is_file( $path ) ) {
					$picture = [ 'filename' => $name, 'data' => base64_encode( (string) file_get_contents( $path ) ) ];
					break;
				}
			}
		}
		$stickers['flag'] = [
			'country' => $country,
			'shape'   => $shape,
			'stocked' => ! empty( $f['stocked'] ),
			'request' => (string) ( $f['request'] ?? '' ),
			'mm'      => $tall( 'flag', $boot['flag_height_mm'] ?? ( $boot['height_mm'] ?? $mm ) ),
			'picture' => $picture,
		];
	}

	$badge = (array) ( $d['badge'] ?? [] );
	if ( ! empty( $picks['badge'] ) ) {
		$image = ! empty( $badge['url'] ) ? bespoke_ps_image( (string) $badge['url'] ) : [ 'url' => '', 'filename' => '', 'data' => '' ];
		// Illustrator may not place a WebP picture: send it as a PNG.
		if ( $image['data'] !== '' && preg_match( '/\.webp$/i', $image['filename'] ) && function_exists( 'imagecreatefromstring' ) ) {
			$im = @imagecreatefromstring( base64_decode( $image['data'] ) );
			if ( $im ) {
				imagesavealpha( $im, true );
				ob_start();
				imagepng( $im );
				$image['data']     = base64_encode( (string) ob_get_clean() );
				$image['filename'] = preg_replace( '/\.webp$/i', '.png', $image['filename'] );
				imagedestroy( $im );
			}
		}
		$stickers['badge'] = [
			'mm'       => $tall( 'badge', $boot['badge_height_mm'] ?? ( $boot['height_mm'] ?? $mm ) ),
			// Before 17 Oct 2026 a badge was ordered by its width.
			'width_mm' => $old && ! empty( $boot['badge_width_mm'] ) ? (float) $boot['badge_width_mm'] : 0,
			'art'      => $image['data'] !== '' ? bespoke_ps_image_art( base64_decode( $image['data'] ) ) : null,
			'image'    => $image,
		];
	}

	return [
		'format'   => 'bespoke-illustrator-1',
		'kind'     => 'bootstickers',
		'made'     => gmdate( 'c' ),
		'order'    => (string) $order->get_order_number(),
		'item_id'  => (int) $item->get_id(),
		'club'     => bespoke_ps_club( $order ),
		'customer' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
		'product'  => $item->get_name(),
		'type'     => (string) ( $customisation['type'] ?? '' ),
		'quantity' => max( 1, (int) $item->get_quantity() ),
		'set'      => (string) ( $boot['set'] ?? '' ),
		'design'   => [ 'slug' => '', 'label' => 'Boot stickers' ],
		'stickers' => $stickers,
		'notes'    => (string) ( $d['notes'] ?? '' ),
		'preview'  => (string) ( $d['preview_url'] ?? '' ),
	];
}

/**
 * The part of a picture that is artwork, as fractions of it: the same
 * measure as the customiser's bespokeImageArt. On a copy at most 400px
 * across: a picture with any see-through pixel is trimmed to the pixels
 * that aren't see-through, any other to the pixels that aren't white. A
 * box under 2% either way is a speck, so the whole picture counts. Null
 * when it can't be measured (an SVG, or no GD), and the script then uses
 * the whole picture, as the customiser does for an SVG.
 *
 * @param string $bytes The picture file.
 * @return array|null { x, y, w, h } from 0 to 1, from the top left.
 */
function bespoke_ps_image_art( $bytes ) {
	if ( ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'getimagesizefromstring' ) ) {
		return null;
	}
	$info = @getimagesizefromstring( $bytes );
	if ( ! $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40000000 ) {
		return null;
	}
	$src = @imagecreatefromstring( $bytes );
	if ( ! $src ) {
		return null;
	}
	$w  = imagesx( $src );
	$h  = imagesy( $src );
	$k  = min( 1, 400 / max( $w, $h ) );
	$cw = max( 1, (int) round( $w * $k ) );
	$ch = max( 1, (int) round( $h * $k ) );
	$cv = imagecreatetruecolor( $cw, $ch );
	imagealphablending( $cv, false );
	imagesavealpha( $cv, true );
	imagefill( $cv, 0, 0, imagecolorallocatealpha( $cv, 0, 0, 0, 127 ) );
	imagecopyresampled( $cv, $src, 0, 0, 0, 0, $cw, $ch, $w, $h );
	imagedestroy( $src );

	// GD's alpha runs 0 (solid) to 127 (clear); the browser's 255 to 0.
	$alpha = function ( $c ) {
		return 255 - (int) round( ( ( $c >> 24 ) & 0x7F ) * 255 / 127 );
	};
	$clear = false;
	for ( $y = 0; $y < $ch && ! $clear; $y++ ) {
		for ( $x = 0; $x < $cw; $x++ ) {
			if ( $alpha( imagecolorat( $cv, $x, $y ) ) < 16 ) {
				$clear = true;
				break;
			}
		}
	}
	$x0 = $cw;
	$y0 = $ch;
	$x1 = -1;
	$y1 = -1;
	for ( $y = 0; $y < $ch; $y++ ) {
		for ( $x = 0; $x < $cw; $x++ ) {
			$c   = imagecolorat( $cv, $x, $y );
			$ink = $clear ? $alpha( $c ) >= 16 : min( ( $c >> 16 ) & 0xFF, ( $c >> 8 ) & 0xFF, $c & 0xFF ) < 245;
			if ( ! $ink ) {
				continue;
			}
			$x0 = min( $x0, $x );
			$x1 = max( $x1, $x );
			$y0 = min( $y0, $y );
			$y1 = max( $y1, $y );
		}
	}
	imagedestroy( $cv );
	if ( $x1 < $x0 || $y1 < $y0 || ( $x1 - $x0 + 1 ) <= $cw * 0.02 || ( $y1 - $y0 + 1 ) <= $ch * 0.02 ) {
		return [ 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1 ];
	}
	return [
		'x' => round( $x0 / $cw, 5 ),
		'y' => round( $y0 / $ch, 5 ),
		'w' => round( ( $x1 - $x0 + 1 ) / $cw, 5 ),
		'h' => round( ( $y1 - $y0 + 1 ) / $ch, 5 ),
	];
}

/**
 * A grip sock size as the template names it: "S", "XL", "UK 7-9 (L)",
 * "Medium"… → S, M, L or XL; '' when it can't be told.
 *
 * @param string $raw
 * @return string
 */
function bespoke_ps_sock_size( $raw ) {
	$s = strtoupper( trim( (string) $raw ) );
	if ( preg_match( '/\((XL|L|M|S)\)/', $s, $m ) ) {
		return $m[1];
	}
	if ( strpos( $s, 'XL' ) === 0 || strpos( $s, 'EXTRA' ) === 0 ) {
		return 'XL';
	}
	$first = substr( $s, 0, 1 );
	return in_array( $first, [ 'S', 'M', 'L' ], true ) ? $first : '';
}

/** A spot on pad (or sleeve) L or R → fractions of that pad (see above). */
function bespoke_ps_pad_place( $side, $x, $y, $size, $boxes = BESPOKE_PS_PADS ) {
	$p = $boxes[ $side ];
	$w = $p['x1'] - $p['x0'];
	$h = $p['y1'] - $p['y0'];
	return [
		'fx'  => round( ( $x - $p['x0'] ) / $w, 4 ),
		'fy'  => round( ( $y - $p['y0'] ) / $h, 4 ),
		's'   => round( $size / $w, 4 ),
		'raw' => [ 'x' => $x, 'y' => $y, 'size' => $size ],
	];
}

/**
 * The design's colours under the names Nick's design files use: the first
 * layer is "BG", the rest keep the design's own layer names ("Pattern",
 * "Pattern 2" …) in the design's order — Tramline lists Pattern 2 first.
 *
 * @param string $slug
 * @param array  $colours The order's colours.
 * @param string $type    The product type, to pick the shin pad design among namesakes.
 * @return array[] [ { name, colour, gradient } ]
 */
function bespoke_ps_design_zones( $slug, $colours, $type = '' ) {
	$pats   = (array) ( $colours['patterns'] ?? [] );
	$grads  = (array) ( $colours['pattern_gradients'] ?? [] );
	$layers = [];
	$post   = function_exists( 'bespoke_find_design_post' ) ? bespoke_find_design_post( $slug, $type ) : null;
	if ( $post ) {
		$layers = array_values( (array) get_post_meta( $post->ID, '_bespoke_layers', true ) );
	}
	$zones = [ [ 'name' => 'BG', 'colour' => (string) ( $colours['background'] ?? '' ), 'gradient' => $colours['bg_gradient'] ?? null ] ];
	$count = max( count( $layers ) - 1, count( $pats ) );
	for ( $i = 0; $i < $count; $i++ ) {
		$name    = isset( $layers[ $i + 1 ]['label'] ) && $layers[ $i + 1 ]['label'] !== '' ? (string) $layers[ $i + 1 ]['label'] : ( $i === 0 ? 'Pattern' : 'Pattern ' . ( $i + 1 ) );
		$zones[] = [ 'name' => $name, 'colour' => (string) ( $pats[ $i ] ?? '' ), 'gradient' => $grads[ $i ] ?? null ];
	}
	return $zones;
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
