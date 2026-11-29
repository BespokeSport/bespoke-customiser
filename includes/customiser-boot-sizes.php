<?php
/**
 * BEspoke Sport — boot sticker heights: price, basket and order.
 *
 * Each sticker is made at its own height (Nick, 29 Nov 2026): the text 5mm or
 * 10mm, the flag and badge 5, 10 or 20mm. On the product every set (Text,
 * Flag … All three) has a variation price at 10mm, at 5mm (every sticker
 * 5mm) and, with a flag or badge, at 20mm (those 20mm, the text 10mm). A mix
 * costs the 10mm price plus, for each sticker at another height, its share of
 * that difference: All three at 5mm is £19 against £22, so a 5mm sticker in
 * that set takes off £1. The prices stay editable in WooCommerce.
 *
 * The basket recalculates that price from the variations each time, never
 * from the page, and shows "Size: Name 5mm · Badge 10mm"; the order line
 * keeps the same words, so the order screen says what to cut.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-boot-sizes.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/**
 * The price of this set with each sticker at its height, from the set's
 * variations; null if a variation it needs is missing.
 *
 * @param WC_Product $product The boot stickers product (variable).
 * @param array      $keys    Picked stickers: 'text', 'flag', 'badge'.
 * @param array      $sizes   [ 'text' => mm, 'flag' => mm, 'badge' => mm ].
 */
function bespoke_boot_price( $product, $keys, array $sizes ) {
	$keys = array_values( array_intersect( [ 'badge', 'flag', 'text' ], (array) $keys ) );
	if ( ! $product || ! $keys ) {
		return null;
	}
	static $prices = [];
	$at = function ( $mm ) use ( $product, $keys, &$prices ) {
		$id = $product->get_id() . '|' . implode( '+', $keys ) . '|' . $mm;
		if ( ! array_key_exists( $id, $prices ) ) {
			$match         = bespoke_boot_match_variation( $product, $keys, $mm );
			$variation     = $match ? wc_get_product( $match['id'] ) : null;
			$prices[ $id ] = $variation ? (float) $variation->get_price() : null;
		}
		return $prices[ $id ];
	};
	$base = $at( BESPOKE_BOOT_STICKER_MM );
	if ( null === $base ) {
		return null;
	}
	$total = $base;
	foreach ( [ BESPOKE_BOOT_SMALL_MM => $keys, BESPOKE_BOOT_LARGE_MM => array_values( array_diff( $keys, [ 'text' ] ) ) ] as $mm => $among ) {
		$changed = 0;
		foreach ( $among as $k ) {
			$changed += ( (int) ( $sizes[ $k ] ?? 0 ) === $mm ) ? 1 : 0;
		}
		if ( ! $changed ) {
			continue;
		}
		$price = $at( $mm );
		if ( null === $price ) {
			return null;
		}
		$total += $changed * ( $price - $base ) / count( $among );
	}
	return round( $total, 2 );
}

/**
 * The variation a set is added under: the set's 5mm one when every sticker is
 * 5mm, its 20mm one when the flag and badge are 20mm (text 10mm), else 10mm.
 */
function bespoke_boot_variation_mm( $keys, array $sizes ) {
	$keys = (array) $keys;
	$mm   = [];
	foreach ( $keys as $k ) {
		$mm[ $k ] = (int) ( $sizes[ $k ] ?? BESPOKE_BOOT_STICKER_MM );
	}
	if ( $mm && array_unique( array_values( $mm ) ) === [ BESPOKE_BOOT_SMALL_MM ] ) {
		return BESPOKE_BOOT_SMALL_MM;
	}
	$big = array_diff_key( $mm, [ 'text' => 1 ] );
	if ( $big && array_unique( array_values( $big ) ) === [ BESPOKE_BOOT_LARGE_MM ] && BESPOKE_BOOT_STICKER_MM === ( $mm['text'] ?? BESPOKE_BOOT_STICKER_MM ) ) {
		return BESPOKE_BOOT_LARGE_MM;
	}
	return BESPOKE_BOOT_STICKER_MM;
}

/** "Name 5mm · Flag 10mm · Badge 20mm", the picked stickers only. */
function bespoke_boot_size_label( array $boot ) {
	$names = [ 'text' => 'Name', 'flag' => 'Flag', 'badge' => 'Badge' ];
	$out   = [];
	foreach ( $names as $k => $name ) {
		if ( ! empty( $boot['picks'][ $k ] ) && ! empty( $boot['sizes'][ $k ] ) ) {
			$out[] = $name . ' ' . (int) $boot['sizes'][ $k ] . 'mm';
		}
	}
	return implode( ' · ', $out );
}

/** The boot choices of a basket line that has its own sizes, or null. */
function bespoke_boot_line( $values ) {
	$boot = $values['bespoke_customisation']['data']['boot'] ?? null;
	return ( is_array( $boot ) && ! empty( $boot['sizes'] ) && ! empty( $boot['picks'] ) ) ? $boot : null;
}

/*
 * Basket and checkout: the price for the heights chosen, and the product's own
 * name, so "Size" is listed under it (a variation's name would say "10mm").
 */
add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
		return;
	}
	foreach ( $cart->get_cart() as $line ) {
		$boot = bespoke_boot_line( $line );
		if ( ! $boot || empty( $line['data'] ) || ! is_object( $line['data'] ) ) {
			continue;
		}
		$product = wc_get_product( $line['product_id'] );
		if ( ! $product ) {
			continue;
		}
		$price = bespoke_boot_price( $product, array_keys( array_filter( $boot['picks'] ) ), $boot['sizes'] );
		if ( null !== $price ) {
			$line['data']->set_price( $price );
		}
		$line['data']->set_name( $product->get_name() );
	}
}, 20 );

/*
 * The basket page's title. Something else on the site adds the variation's
 * options to the name there ("… – Text + Flag, 10mm"), which would argue with
 * the Size row when the stickers are mixed; checkout doesn't. So a boot line
 * with its own sizes is titled with the product's name alone. Added once
 * everything has loaded, so it runs after that other filter.
 */
add_action( 'wp_loaded', function () {
	add_filter( 'woocommerce_cart_item_name', function ( $name, $line ) {
		if ( ! bespoke_boot_line( $line ) ) {
			return $name;
		}
		$product = wc_get_product( $line['product_id'] ?? 0 );
		return $product ? esc_html( $product->get_name() ) : $name;
	}, PHP_INT_MAX, 2 );
} );

/* The basket's "Size" row says each sticker's height. */
add_filter( 'woocommerce_get_item_data', function ( $item_data, $line ) {
	$boot = bespoke_boot_line( $line );
	if ( ! $boot ) {
		return $item_data;
	}
	$label = bespoke_boot_size_label( $boot );
	$found = false;
	foreach ( $item_data as $i => $row ) {
		if ( 'size' === strtolower( (string) ( $row['key'] ?? $row['name'] ?? '' ) ) ) {
			$item_data[ $i ]['value']   = $label;
			$item_data[ $i ]['display'] = $label;
			$found                      = true;
		}
	}
	if ( ! $found && '' !== $label ) {
		$item_data[] = [ 'key' => 'Size', 'value' => $label ];
	}
	return $item_data;
}, 20, 2 );

/* The order line keeps the same words (it otherwise copies the variation's "10mm"). */
add_action( 'woocommerce_checkout_create_order_line_item', function ( $item, $cart_item_key, $values ) {
	$boot = bespoke_boot_line( $values );
	if ( $boot ) {
		$item->update_meta_data( 'size', bespoke_boot_size_label( $boot ) );
	}
}, 20, 3 );
