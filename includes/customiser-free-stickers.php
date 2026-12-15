<?php
/**
 * BEspoke Sport — a free pair of home nation boot stickers with UK orders.
 *
 * Nick had England, Ireland, Scotland and Wales boot stickers printed to give
 * away (7 Dec 2026). At checkout, a UK order with anything other than boot
 * stickers in it asks the customer to choose one nation, and won't go on
 * without an answer. They get a pair: one sticker for each boot. Orders of
 * boot stickers only don't get them (boot stickers WITH other products do),
 * and nothing outside the UK sees it. Not advertised anywhere: it's a
 * thank-you at checkout, "whilst stock lasts" (Nick's call).
 *
 * Settings: WooCommerce → Settings → Shipping → Free boot stickers.
 *  - Off; Only me (testing): shop managers and admins only; On: every UK order.
 *  - The nations on offer.
 *  - Out of stock: shown greyed out, last, and can't be picked. Northern
 *    Ireland starts there: Nick has none printed yet (8 Dec 2026).
 *
 * The choice is saved on the order as `_bespoke_free_stickers` and shown in
 * the "Order summary" box and the Orders list's Items column (as a line to
 * pack), under the shipping address, and in the order emails.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-free-stickers.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** The nations on offer, in the order they're shown. */
function bespoke_free_stickers_choices() {
	$raw  = (string) get_option( 'bespoke_free_stickers_choices', '' );
	return bespoke_free_stickers_list( '' !== trim( $raw ) ? $raw : 'England, Ireland, Northern Ireland, Scotland, Wales' );
}

/** "England, Wales" → [ 'England', 'Wales' ]. */
function bespoke_free_stickers_list( $raw ) {
	$list = array_values( array_filter( array_map( 'trim', explode( ',', (string) $raw ) ), 'strlen' ) );
	return array_values( array_unique( array_map( 'sanitize_text_field', $list ) ) );
}

/** Is this nation marked out of stock? Northern Ireland until the setting is saved. */
function bespoke_free_stickers_is_out( $nation ) {
	$raw = get_option( 'bespoke_free_stickers_out', null );
	$out = array_map( 'strtolower', bespoke_free_stickers_list( null === $raw || false === $raw ? 'Northern Ireland' : $raw ) );
	return in_array( strtolower( (string) $nation ), $out, true );
}

/** The nations that can be picked: on offer and in stock. */
function bespoke_free_stickers_in_stock() {
	return array_values( array_filter( bespoke_free_stickers_choices(), function ( $c ) {
		return ! bespoke_free_stickers_is_out( $c );
	} ) );
}

/** Is the offer on for whoever is looking? */
function bespoke_free_stickers_on() {
	$mode = (string) get_option( 'bespoke_free_stickers_mode', 'off' );
	if ( 'on' === $mode ) {
		return true;
	}
	return 'test' === $mode && current_user_can( 'manage_woocommerce' );
}

/**
 * Does the basket hold anything other than boot stickers that gets posted?
 * A download (the team sheet, 1.5.40) doesn't count: free stickers in the
 * post with a free download would be a parcel for nothing.
 */
function bespoke_free_stickers_cart_qualifies() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return false;
	}
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( isset( $item['data'] ) && $item['data'] instanceof WC_Product && ! $item['data']->needs_shipping() ) {
			continue;
		}
		$id = (int) ( $item['product_id'] ?? 0 );
		if ( $id && 'boot_stickers' !== get_post_meta( $id, '_bespoke_product_type', true ) ) {
			return true;
		}
	}
	return false;
}

/** Should this checkout offer the stickers (the country aside)? */
function bespoke_free_stickers_offered() {
	return bespoke_free_stickers_on() && bespoke_free_stickers_in_stock() && bespoke_free_stickers_cart_qualifies();
}

/** The country the order goes to, from the posted checkout data. */
function bespoke_free_stickers_country( array $data ) {
	$ship = ! empty( $data['ship_to_different_address'] );
	return strtoupper( (string) ( $ship ? ( $data['shipping_country'] ?? '' ) : ( $data['billing_country'] ?? '' ) ) );
}

/*
 * The choice, inside the billing column under the address. Shown or hidden by
 * the country picked.
 *
 * Two things about Nick's checkout page (found live, 8 Dec 2026):
 *  - It floats the billing column left and the order summary right. 1.5.32
 *    put the box BETWEEN them (woocommerce_checkout_after_customer_details):
 *    its border wrapped round the billing details and the summary dropped to
 *    the bottom. Inside the billing column it can't do that.
 *  - The checkout is an Elementor text widget, which runs wpautop over
 *    everything: each line break becomes a <br> and loose inline content gets
 *    a <p>. A <br> between each radio and its label made extra grid cells
 *    (tiles all over the place) and broke "input:checked + label" (no
 *    highlight, so it looked unclickable). So the markup is ONE line, each
 *    tile has its own <div> (wpautop may slip a <p> in; the CSS allows for
 *    it), the radio sits INSIDE its label, and the CSS and script are printed
 *    in the footer, away from wpautop.
 */
$GLOBALS['bespoke_free_stickers_shown'] = false;

add_action( 'woocommerce_after_checkout_billing_form', function () {
	if ( ! bespoke_free_stickers_offered() ) {
		return;
	}
	$GLOBALS['bespoke_free_stickers_shown'] = true;
	// In stock first, then the ones out of stock (greyed out, can't be picked).
	$in      = bespoke_free_stickers_in_stock();
	$choices = array_merge( $in, array_values( array_diff( bespoke_free_stickers_choices(), $in ) ) );
	$n       = count( $choices );
	$cols    = $n <= 4 ? $n : 3;
	$phone   = 4 === $n ? 2 : min( 3, $n );
	$picked  = isset( $_POST['bespoke_free_stickers'] ) ? sanitize_text_field( wp_unslash( $_POST['bespoke_free_stickers'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

	$h = '<div id="bespoke-free-stickers" class="bespoke-free-stickers" style="display:none;">'
		. '<h3>' . esc_html__( 'Your free gift', 'bespoke-customiser' ) . '</h3>'
		. '<div class="bfs-intro">' . esc_html__( 'Thank you for your order. Choose a free pair of boot stickers, whilst stock lasts.', 'bespoke-customiser' ) . '</div>'
		. '<div class="bfs-label" id="bfs-label">' . esc_html__( 'Your home nation', 'bespoke-customiser' ) . '&nbsp;<abbr class="required" title="' . esc_attr__( 'required', 'bespoke-customiser' ) . '">*</abbr></div>'
		. '<div class="bfs-tiles bfs-cols-' . (int) $cols . ' bfs-phone-' . (int) $phone . '" id="bespoke_free_stickers_field" role="radiogroup" aria-labelledby="bfs-label">';
	foreach ( $choices as $c ) {
		$out  = ! in_array( $c, $in, true );
		$on   = ! $out && $picked === $c;
		$flag = file_exists( BESPOKE_PLUGIN_DIR . 'assets/flags/' . $c . '.png' ) ? BESPOKE_PLUGIN_URL . 'assets/flags/' . rawurlencode( $c ) . '.png' : '';
		$h   .= '<div class="bfs-cell"><label class="bfs-tile' . ( $out ? ' bfs-out' : '' ) . ( $on ? ' is-picked' : '' ) . '">'
			. '<input type="radio" class="bfs-radio" name="bespoke_free_stickers" value="' . esc_attr( $c ) . '"' . ( $on ? ' checked="checked"' : '' ) . ( $out ? ' disabled="disabled"' : '' ) . '>'
			. '<span class="bfs-flag"' . ( $flag ? ' style="background-image:url(' . esc_url( $flag ) . ');"' : '' ) . '></span>'
			. '<span class="bfs-name">' . esc_html( $c ) . '</span>'
			. ( $out ? '<span class="bfs-stock">' . esc_html__( 'Out of stock', 'bespoke-customiser' ) . '</span>' : '' )
			. '</label></div>';
	}
	$h .= '</div></div>';
	echo $h; // phpcs:ignore WordPress.Security.EscapeOutput -- every part escaped above
} );

/* The box's look and behaviour, in the footer (out of reach of wpautop). */
add_action( 'wp_footer', function () {
	if ( empty( $GLOBALS['bespoke_free_stickers_shown'] ) ) {
		return;
	}
	?>
<style id="bespoke-free-stickers-css">
#bespoke-free-stickers{clear:both;margin:24px 0 8px;padding:18px 20px;border:1px solid rgba(93,202,165,.55);border-radius:12px;background:rgba(93,202,165,.06);}
#bespoke-free-stickers br{display:none;}
#bespoke-free-stickers p{margin:0;padding:0;}
#bespoke-free-stickers p:empty{display:none;}
#bespoke-free-stickers h3{margin:0 0 4px;}
#bespoke-free-stickers .bfs-intro{margin:0 0 14px;opacity:.85;}
#bespoke-free-stickers .bfs-label{margin:0 0 8px;font-weight:600;}
#bespoke-free-stickers .bfs-tiles{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;}
#bespoke-free-stickers .bfs-tiles.bfs-cols-1{grid-template-columns:minmax(0,1fr);}
#bespoke-free-stickers .bfs-tiles.bfs-cols-2{grid-template-columns:repeat(2,minmax(0,1fr));}
#bespoke-free-stickers .bfs-tiles.bfs-cols-4{grid-template-columns:repeat(4,minmax(0,1fr));}
@media (max-width:600px){
#bespoke-free-stickers .bfs-tiles.bfs-phone-1{grid-template-columns:minmax(0,1fr);}
#bespoke-free-stickers .bfs-tiles.bfs-phone-2{grid-template-columns:repeat(2,minmax(0,1fr));}
#bespoke-free-stickers .bfs-tiles.bfs-phone-3{grid-template-columns:repeat(3,minmax(0,1fr));}
}
#bespoke-free-stickers .bfs-cell,#bespoke-free-stickers .bfs-cell>p{height:100%;margin:0;padding:0;}
#bespoke-free-stickers label.bfs-tile{position:relative;box-sizing:border-box;height:100%;display:flex;flex-direction:column;align-items:center;gap:8px;margin:0;padding:12px 6px;border:2px solid rgba(255,255,255,.18);border-radius:10px;cursor:pointer;text-align:center;font-weight:600;line-height:1.2;}
#bespoke-free-stickers input.bfs-radio{position:absolute;top:0;left:0;width:1px;height:1px;margin:0;opacity:0;pointer-events:none;}
#bespoke-free-stickers .bfs-flag{display:block;flex:none;width:64px;height:40px;border-radius:4px;background:rgba(255,255,255,.12) center/cover no-repeat;box-shadow:0 0 0 1px rgba(0,0,0,.15);}
#bespoke-free-stickers label.bfs-tile.is-picked,#bespoke-free-stickers label.bfs-tile:has(input:checked){border-color:#5dcaa5;background:rgba(93,202,165,.14);}
#bespoke-free-stickers label.bfs-tile:has(input:focus-visible){outline:2px solid #5dcaa5;outline-offset:2px;}
#bespoke-free-stickers label.bfs-tile.bfs-out{cursor:not-allowed;border-style:dashed;border-color:rgba(255,255,255,.14);background:none;}
#bespoke-free-stickers .bfs-out .bfs-flag{filter:grayscale(1);opacity:.4;}
#bespoke-free-stickers .bfs-out .bfs-name{opacity:.5;}
#bespoke-free-stickers .bfs-stock{margin-top:-2px;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;opacity:.85;}
</style>
<script id="bespoke-free-stickers-js">
(function () {
	var box = document.getElementById('bespoke-free-stickers');
	if (!box) return;
	function country() {
		var ship = document.getElementById('ship-to-different-address-checkbox');
		var el = document.getElementById(ship && ship.checked ? 'shipping_country' : 'billing_country');
		return el ? String(el.value || '').toUpperCase() : '';
	}
	function sync() {
		box.style.display = country() === 'GB' ? '' : 'none';
	}
	function mark() {
		var tiles = box.querySelectorAll('label.bfs-tile');
		for (var i = 0; i < tiles.length; i++) {
			var r = tiles[i].querySelector('input.bfs-radio');
			tiles[i].classList.toggle('is-picked', !!(r && r.checked));
		}
	}
	box.addEventListener('change', mark);
	document.addEventListener('change', function (e) {
		var id = e.target && e.target.id;
		if (id === 'billing_country' || id === 'shipping_country' || id === 'ship-to-different-address-checkbox') sync();
	});
	if (window.jQuery) {
		jQuery(document.body).on('updated_checkout', sync);
		jQuery(document).on('change', '#billing_country, #shipping_country', sync);
	}
	sync();
	mark();
})();
</script>
	<?php
} );

/* UK orders must choose one. */
add_action( 'woocommerce_after_checkout_validation', function ( $data, $errors ) {
	if ( ! bespoke_free_stickers_offered() || 'GB' !== bespoke_free_stickers_country( (array) $data ) ) {
		return;
	}
	$picked = isset( $_POST['bespoke_free_stickers'] ) ? sanitize_text_field( wp_unslash( $_POST['bespoke_free_stickers'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! in_array( $picked, bespoke_free_stickers_in_stock(), true ) ) {
		$errors->add( 'bespoke_free_stickers', __( 'Please choose your free pair of boot stickers.', 'bespoke-customiser' ), [ 'id' => 'bespoke_free_stickers' ] );
	}
}, 10, 2 );

/* Saved on the order. */
add_action( 'woocommerce_checkout_create_order', function ( $order, $data ) {
	if ( ! bespoke_free_stickers_offered() || 'GB' !== bespoke_free_stickers_country( (array) $data ) ) {
		return;
	}
	$picked = isset( $_POST['bespoke_free_stickers'] ) ? sanitize_text_field( wp_unslash( $_POST['bespoke_free_stickers'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( in_array( $picked, bespoke_free_stickers_in_stock(), true ) ) {
		$order->update_meta_data( '_bespoke_free_stickers', $picked );
	}
}, 10, 2 );

/** "England (a pair)", or '' when the order has none. */
function bespoke_free_stickers_label( $order ) {
	$c = $order instanceof WC_Order ? (string) $order->get_meta( '_bespoke_free_stickers' ) : '';
	return '' === $c ? '' : sprintf( __( '%s (a pair)', 'bespoke-customiser' ), $c );
}

/* A line to pack, in the Order summary box and the Orders list. */
add_filter( 'bespoke_order_summary_rows', function ( $rows, $order ) {
	$c = $order instanceof WC_Order ? (string) $order->get_meta( '_bespoke_free_stickers' ) : '';
	if ( '' !== $c ) {
		$rows[] = [
			'product' => 'FREE boot stickers (a pair)',
			'size'    => '',
			'options' => $c,
			'qty'     => 1,
		];
	}
	return $rows;
}, 10, 2 );

/* Under the shipping address on the order screen. */
add_action( 'woocommerce_admin_order_data_after_shipping_address', function ( $order ) {
	$label = bespoke_free_stickers_label( $order );
	if ( '' !== $label ) {
		echo '<p><strong>' . esc_html__( 'Free boot stickers', 'bespoke-customiser' ) . ':</strong> ' . esc_html( $label ) . '</p>';
	}
}, 5 );

/* In the order emails (the shop's and the customer's). */
add_filter( 'woocommerce_email_order_meta_fields', function ( $fields, $sent_to_admin, $order ) {
	$label = bespoke_free_stickers_label( $order );
	if ( '' !== $label ) {
		$fields['bespoke_free_stickers'] = [
			'label' => __( 'Free boot stickers', 'bespoke-customiser' ),
			'value' => $label,
		];
	}
	return $fields;
}, 10, 3 );

/* On the customer's order page (thank-you page and My account). */
add_action( 'woocommerce_order_details_after_order_table', function ( $order ) {
	$label = bespoke_free_stickers_label( $order );
	if ( '' !== $label ) {
		echo '<p class="bespoke-free-stickers-done"><strong>' . esc_html__( 'Free boot stickers', 'bespoke-customiser' ) . ':</strong> ' . esc_html( $label ) . '</p>';
	}
} );

/* Settings: WooCommerce → Settings → Shipping → Free boot stickers. */
add_filter( 'woocommerce_get_sections_shipping', function ( $sections ) {
	$sections['bespoke_free_stickers'] = __( 'Free boot stickers', 'bespoke-customiser' );
	return $sections;
} );

add_filter( 'woocommerce_get_settings_shipping', function ( $settings, $section ) {
	if ( 'bespoke_free_stickers' !== $section ) {
		return $settings;
	}
	return [
		[
			'id'    => 'bespoke_free_stickers',
			'type'  => 'title',
			'title' => __( 'Free home nation boot stickers', 'bespoke-customiser' ),
			'desc'  => __( 'UK orders with anything other than boot stickers in them choose a free pair at checkout (boot stickers with other products count). Orders of boot stickers only, and orders going outside the UK, are not offered them.', 'bespoke-customiser' ),
		],
		[
			'id'      => 'bespoke_free_stickers_mode',
			'type'    => 'select',
			'title'   => __( 'Offer them', 'bespoke-customiser' ),
			'default' => 'off',
			'options' => [
				'off'  => __( 'Off', 'bespoke-customiser' ),
				'test' => __( 'Only me (testing): shop managers and admins only', 'bespoke-customiser' ),
				'on'   => __( 'On: every UK order', 'bespoke-customiser' ),
			],
		],
		[
			'id'          => 'bespoke_free_stickers_choices',
			'type'        => 'text',
			'title'       => __( 'Nations on offer', 'bespoke-customiser' ),
			'desc'        => __( 'Separated by commas, in the order shown.', 'bespoke-customiser' ),
			'placeholder' => 'England, Ireland, Northern Ireland, Scotland, Wales',
			'css'         => 'min-width:420px;',
		],
		[
			'id'          => 'bespoke_free_stickers_out',
			'type'        => 'text',
			'title'       => __( 'Out of stock', 'bespoke-customiser' ),
			'desc'        => __( 'Shown greyed out with "Out of stock", and can\'t be picked. Separated by commas. Clear it when they\'re back in.', 'bespoke-customiser' ),
			'default'     => 'Northern Ireland',
			'css'         => 'min-width:420px;',
		],
		[ 'id' => 'bespoke_free_stickers', 'type' => 'sectionend' ],
	];
}, 10, 2 );
