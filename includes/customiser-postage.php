<?php
/**
 * BEspoke Sport — too many for one large letter? Then it goes as a Small Parcel.
 *
 * Postage is charged by each product's shipping class (Letter, Large Letter,
 * Small Parcel), whatever the quantity. A large letter can only be 25mm
 * thick, so one pair of grip socks goes as a large letter but four pairs
 * don't: order 7873 (12 Nov 2026) sent four pairs to Ireland, charged the
 * £5.95 large-letter price, and cost £12.05 as a small parcel.
 *
 * Each product can say how many fit in one large letter (Product data →
 * Shipping → "Fits in one large letter"). Every item fills its share of the
 * envelope (quantity ÷ that number), and when the shares come to more than
 * one envelope the whole order is priced as one Small Parcel, at the Small
 * Parcel rates already set in each shipping zone. Products with the box
 * empty don't count, so they work as before. Variations use the main
 * product's number.
 *
 * The order's shipping line then says "Sent as: Small Parcel", so the
 * parcel Nick charged for is the one he posts.
 *
 * Two or more armbands are priced as a Large Letter (one on its own keeps the
 * armband price).
 *
 * Also here: untracked is only offered when it is cheaper than tracked; in
 * the UK the untracked letter is only offered for what fits a letter (one
 * armband, or Letter-class items); and product pages don't show the weight.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-postage.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** The Small Parcel shipping class id: by slug (filterable), else by name; 0 = none. */
function bespoke_postage_small_parcel_class() {
	static $id = null;
	if ( null === $id ) {
		$id   = 0;
		$slug = (string) apply_filters( 'bespoke_postage_small_parcel_slug', 'shin-pads-bottles-tumblers' );
		$term = get_term_by( 'slug', $slug, 'product_shipping_class' );
		if ( ! $term ) {
			$term = get_term_by( 'name', 'Small Parcel', 'product_shipping_class' );
		}
		if ( $term && ! is_wp_error( $term ) ) {
			$id = (int) $term->term_id;
		}
	}
	return $id;
}

/** How many of this product fit in one large letter (0 = no limit). */
function bespoke_postage_per_letter( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return 0;
	}
	$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	return max( 0, (int) get_post_meta( $id, '_bespoke_per_large_letter', true ) );
}

/**
 * How full one large letter would be: each item's quantity ÷ how many fit.
 * 1 is exactly full; more than 1 needs a Small Parcel.
 *
 * @param array $contents A shipping package's contents.
 * @return float
 */
function bespoke_postage_fill( array $contents ) {
	$fill = 0.0;
	foreach ( $contents as $item ) {
		$per = isset( $item['data'] ) ? bespoke_postage_per_letter( $item['data'] ) : 0;
		if ( $per > 0 ) {
			$fill += max( 0, (int) ( $item['quantity'] ?? 0 ) ) / $per;
		}
	}
	return $fill;
}

/*
 * Basket and checkout: an over-full large letter is priced as a Small Parcel.
 * Only copies of the products in the shipping package change class, so the
 * basket itself (and the order's items) keep their own.
 */
add_filter( 'woocommerce_cart_shipping_packages', function ( $packages ) {
	$small = bespoke_postage_small_parcel_class();
	if ( ! $small || ! is_array( $packages ) ) {
		return $packages;
	}
	foreach ( $packages as $key => $package ) {
		if ( empty( $package['contents'] ) || ! is_array( $package['contents'] ) ) {
			continue;
		}
		$fill = bespoke_postage_fill( $package['contents'] );
		if ( $fill <= 1.0001 ) {   // three thirds can add up to 0.99999…
			continue;
		}
		foreach ( $package['contents'] as $item_key => $item ) {
			if ( empty( $item['data'] ) || ! $item['data'] instanceof WC_Product || ! $item['data']->needs_shipping() ) {
				continue;
			}
			$copy = clone $item['data'];
			$copy->set_shipping_class_id( $small );
			$packages[ $key ]['contents'][ $item_key ]['data'] = $copy;
		}
		// WooCommerce keeps a package's rates until the package changes; this
		// makes it change when the parcel size does.
		$packages[ $key ]['bespoke_postage'] = 'small-parcel ' . round( $fill, 3 );
	}
	return $packages;
}, 20 );

/*
 * Two or more armbands are too thick for an ordinary letter, so they are
 * priced as a Large Letter (Nick, 18 Nov 2026: "single – normal letter /
 * multiple – large letter"); one armband on its own keeps the armband
 * (letter) price. A package already made a Small Parcel is left alone.
 */
add_filter( 'woocommerce_cart_shipping_packages', function ( $packages ) {
	$armband = bespoke_postage_class_id( 'bespoke_postage_armband_slug', 'captains-armbands-shipping' );
	$large   = bespoke_postage_class_id( 'bespoke_postage_large_letter_slug', 'armbands-sleeves-pennants' );
	if ( ! $armband || ! $large || ! is_array( $packages ) ) {
		return $packages;
	}
	$is_armband = function ( $item ) use ( $armband ) {
		return ! empty( $item['data'] ) && $item['data'] instanceof WC_Product && $item['data']->needs_shipping()
			&& (int) $item['data']->get_shipping_class_id() === $armband;
	};
	foreach ( $packages as $key => $package ) {
		if ( ! empty( $package['bespoke_postage'] ) || empty( $package['contents'] ) || ! is_array( $package['contents'] ) ) {
			continue;
		}
		$count = 0;
		foreach ( $package['contents'] as $item ) {
			if ( $is_armband( $item ) ) {
				$count += max( 0, (int) ( $item['quantity'] ?? 0 ) );
			}
		}
		if ( $count < 2 ) {
			continue;
		}
		foreach ( $package['contents'] as $item_key => $item ) {
			if ( $is_armband( $item ) ) {
				$copy = clone $item['data'];
				$copy->set_shipping_class_id( $large );
				$packages[ $key ]['contents'][ $item_key ]['data'] = $copy;
			}
		}
		$packages[ $key ]['bespoke_postage_armbands'] = 'large-letter ' . $count;
	}
	return $packages;
}, 21 );

/*
 * Untracked is only offered when it is cheaper than tracked. Royal Mail
 * charges more for an untracked small parcel to the USA than a tracked one
 * (Oct 2026: £27.45 against £23.15 at the counter, up to 500g), and World
 * Zone 2 comes out the same, so a customer would only ever lose by picking
 * it. Tells them apart by the method names ("Tracked – …", "Standard –
 * untracked, …").
 */
function bespoke_postage_is_untracked( $rate ) {
	return $rate instanceof WC_Shipping_Rate && false !== stripos( $rate->get_label(), 'untracked' );
}

function bespoke_postage_is_tracked( $rate ) {
	return $rate instanceof WC_Shipping_Rate && ! bespoke_postage_is_untracked( $rate )
		&& false !== stripos( $rate->get_label(), 'tracked' );
}

add_filter( 'woocommerce_package_rates', function ( $rates, $package ) {
	if ( ! is_array( $rates ) ) {
		return $rates;
	}
	$tracked = null;
	foreach ( $rates as $rate ) {
		if ( bespoke_postage_is_tracked( $rate ) ) {
			$cost    = (float) $rate->get_cost();
			$tracked = null === $tracked ? $cost : min( $tracked, $cost );
		}
	}
	if ( null === $tracked ) {
		return $rates;
	}
	foreach ( $rates as $id => $rate ) {
		if ( bespoke_postage_is_untracked( $rate ) && (float) $rate->get_cost() >= $tracked - 0.001 ) {
			unset( $rates[ $id ] );
		}
	}
	return $rates;
}, 20, 2 );

/*
 * UK: the untracked 1st Class letter (£3.85) is only for what fits in an
 * ordinary letter: one armband on its own, or Letter-class items such as
 * running tags and boot stickers. Anything bigger goes tracked (Nick, 18 Nov
 * 2026: "single – normal letter / multiple – large letter"; overseas
 * everything is tracked).
 */

/** A shipping class id by slug (filterable through $filter); 0 = none. */
function bespoke_postage_class_id( $filter, $slug ) {
	static $ids = [];
	$slug = (string) apply_filters( $filter, $slug );
	if ( ! isset( $ids[ $slug ] ) ) {
		$term          = get_term_by( 'slug', $slug, 'product_shipping_class' );
		$ids[ $slug ]  = ( $term && ! is_wp_error( $term ) ) ? (int) $term->term_id : 0;
	}
	return $ids[ $slug ];
}

/** Does this package fit an ordinary letter? Letter-class items and at most one armband. */
function bespoke_postage_fits_letter( array $package ) {
	$letter   = bespoke_postage_class_id( 'bespoke_postage_letter_slug', 'letter' );
	$armband  = bespoke_postage_class_id( 'bespoke_postage_armband_slug', 'captains-armbands-shipping' );
	$armbands = 0;
	$any      = false;
	foreach ( (array) ( $package['contents'] ?? [] ) as $item ) {
		$product = $item['data'] ?? null;
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		if ( ! $product->needs_shipping() ) {
			continue;
		}
		$any   = true;
		$class = (int) $product->get_shipping_class_id();
		if ( $armband && $class === $armband ) {
			$armbands += max( 0, (int) ( $item['quantity'] ?? 0 ) );
		} elseif ( ! $letter || $class !== $letter ) {
			return false;
		}
	}
	return $any && $armbands <= 1;
}

/** Countries where the untracked letter is offered (filterable). */
function bespoke_postage_letter_countries() {
	return (array) apply_filters( 'bespoke_postage_letter_countries', [ 'GB' ] );
}

add_filter( 'woocommerce_package_rates', function ( $rates, $package ) {
	if ( ! is_array( $rates ) || ! is_array( $package ) ) {
		return $rates;
	}
	$country = strtoupper( (string) ( $package['destination']['country'] ?? '' ) );
	if ( ! in_array( $country, bespoke_postage_letter_countries(), true ) || bespoke_postage_fits_letter( $package ) ) {
		return $rates;
	}
	foreach ( $rates as $id => $rate ) {
		if ( bespoke_postage_is_untracked( $rate ) ) {
			unset( $rates[ $id ] );
		}
	}
	return $rates;
}, 21, 2 );

/* Weights are for postage, not for customers (Nick, 18 Nov 2026): no Weight row under "Additional information". */
add_filter( 'wc_product_enable_dimensions_display', '__return_false' );

/* The order says which parcel the postage paid for. */
add_action( 'woocommerce_checkout_create_order_shipping_item', function ( $item, $package_key, $package, $order ) {
	if ( ! empty( $package['bespoke_postage'] ) && is_object( $item ) && method_exists( $item, 'add_meta_data' ) ) {
		$item->add_meta_data( 'Sent as', 'Small Parcel (too many for one large letter)', true );
	}
}, 10, 4 );

/* Product data → Shipping: "Fits in one large letter". */
add_action( 'woocommerce_product_options_shipping', function () {
	if ( ! function_exists( 'woocommerce_wp_text_input' ) ) {
		return;
	}
	woocommerce_wp_text_input( [
		'id'                => '_bespoke_per_large_letter',
		'label'             => __( 'Fits in one large letter', 'bespoke-customiser' ),
		'type'              => 'number',
		'placeholder'       => __( 'No limit', 'bespoke-customiser' ),
		'custom_attributes' => [ 'min' => '1', 'step' => '1' ],
		'desc_tip'          => true,
		'description'       => __( 'How many of this product fit in one large letter. An order with more than that (other products with a number here take their share too) is charged as a Small Parcel. Leave empty for no limit.', 'bespoke-customiser' ),
	] );
} );

add_action( 'woocommerce_admin_process_product_object', function ( $product ) {
	if ( ! isset( $_POST['_bespoke_per_large_letter'] ) ) {   // phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce checked its nonce before this runs
		return;
	}
	$n = absint( wp_unslash( $_POST['_bespoke_per_large_letter'] ) );   // phpcs:ignore WordPress.Security.NonceVerification
	if ( $n > 0 ) {
		$product->update_meta_data( '_bespoke_per_large_letter', $n );
	} else {
		$product->delete_meta_data( '_bespoke_per_large_letter' );
	}
} );
