<?php
/**
 * BEspoke Sport — extra product details for Google (structured data)
 *
 * Rank Math (free) describes each product to Google, but Search Console's
 * Merchant listings report (29 Oct 2026) flagged three things it leaves
 * out on every product. This adds them to what Rank Math prints:
 *
 *   - brand    "BEspoke Sport" on every Product / ProductGroup. Made-to-order
 *              items have no barcode, so the brand is their identifier.
 *   - delivery on every Offer: the cheapest UK postage WooCommerce would
 *              charge a visitor for that product (First Class £2.85 / £4.85
 *              / £6.95 by shipping class today — read from the shipping
 *              settings, so it follows any postage change), 3–5 working days
 *              to make and 2–3 to arrive (Nick).
 *   - returns  on every Offer: not accepted. Everything is personalised and
 *              made to order (Returns & Refunds Policy page); faulty items
 *              are replaced, which Google has no field for.
 *
 * Postage is worked out only for logged-out visitors — what Google sees —
 * because the UK zone also holds Nick's test-only "Flat rate", and a rate
 * worked out while he's logged in could otherwise reach Google. It's cached
 * per product until the shipping settings or the product change.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-schema.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'rank_math/json_ld', function ( $data ) {
	if ( ! is_array( $data ) || ! function_exists( 'is_product' ) || ! is_product() ) {
		return $data;
	}
	$product = wc_get_product( get_queried_object_id() );
	if ( ! $product ) {
		return $data;
	}
	$postage = bespoke_schema_uk_postage( $product );
	return bespoke_schema_enrich( $data, [
		'brand'    => [ '@type' => 'Brand', 'name' => 'BEspoke Sport' ],
		'returns'  => [
			'@type'                => 'MerchantReturnPolicy',
			'applicableCountry'    => 'GB',
			'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted',
		],
		'shipping' => null === $postage ? null : bespoke_schema_shipping( $postage ),
	] );
}, 99 );

/**
 * Walk Rank Math's schema and add the brand to products, delivery and
 * returns to offers — only where Rank Math left them empty.
 */
function bespoke_schema_enrich( array $node, array $extra ) {
	foreach ( $node as $key => $value ) {
		if ( is_array( $value ) ) {
			$node[ $key ] = bespoke_schema_enrich( $value, $extra );
		}
	}
	$types = isset( $node['@type'] ) ? (array) $node['@type'] : [];
	if ( array_intersect( $types, [ 'Product', 'ProductGroup' ] ) && empty( $node['brand'] ) ) {
		$node['brand'] = $extra['brand'];
	}
	if ( array_intersect( $types, [ 'Offer', 'AggregateOffer' ] ) ) {
		if ( empty( $node['hasMerchantReturnPolicy'] ) ) {
			$node['hasMerchantReturnPolicy'] = $extra['returns'];
		}
		if ( empty( $node['shippingDetails'] ) && $extra['shipping'] ) {
			$node['shippingDetails'] = $extra['shipping'];
		}
	}
	return $node;
}

/** Google's delivery block for a UK postage cost. */
function bespoke_schema_shipping( $cost ) {
	$days = function ( $min, $max ) {
		return [ '@type' => 'QuantitativeValue', 'minValue' => $min, 'maxValue' => $max, 'unitCode' => 'DAY' ];
	};
	return [
		'@type'               => 'OfferShippingDetails',
		'shippingRate'        => [ '@type' => 'MonetaryAmount', 'value' => round( (float) $cost, 2 ), 'currency' => get_woocommerce_currency() ],
		'shippingDestination' => [ '@type' => 'DefinedRegion', 'addressCountry' => 'GB' ],
		'deliveryTime'        => [
			'@type'        => 'ShippingDeliveryTime',
			'businessDays' => [
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => [ 'https://schema.org/Monday', 'https://schema.org/Tuesday', 'https://schema.org/Wednesday', 'https://schema.org/Thursday', 'https://schema.org/Friday' ],
			],
			'handlingTime' => $days( 3, 5 ),
			'transitTime'  => $days( 2, 3 ),
		],
	];
}

/**
 * The cheapest UK postage a logged-out visitor would be charged for one of
 * this product, or null when it can't be told (no UK rate, or not yet
 * worked out and the viewer is logged in).
 */
function bespoke_schema_uk_postage( WC_Product $product ) {
	$changed = $product->get_date_modified();
	$key     = 'bespoke_ship_' . $product->get_id() . '_' . ( $changed ? $changed->getTimestamp() : 0 )
		. '_' . WC_Cache_Helper::get_transient_version( 'shipping' );
	$stored  = get_transient( $key );
	if ( false !== $stored ) {
		return '' === $stored ? null : (float) $stored;
	}
	if ( is_user_logged_in() ) {
		return null;
	}

	$item = $product;
	if ( $product->is_type( 'variable' ) ) {
		$children = $product->get_visible_children();
		$first    = $children ? wc_get_product( $children[0] ) : null;
		if ( $first ) {
			$item = $first;
		}
	}
	if ( ! $item->needs_shipping() ) {
		set_transient( $key, '', DAY_IN_SECONDS );
		return null;
	}

	$price   = (float) $item->get_price();
	$package = [
		'contents'        => [
			'bespoke_schema' => [
				'key'               => 'bespoke_schema',
				'product_id'        => $product->get_id(),
				'variation_id'      => $item->get_id() === $product->get_id() ? 0 : $item->get_id(),
				'variation'         => [],
				'quantity'          => 1,
				'data'              => $item,
				'line_total'        => $price,
				'line_tax'          => 0,
				'line_subtotal'     => $price,
				'line_subtotal_tax' => 0,
			],
		],
		'contents_cost'   => $price,
		'applied_coupons' => [],
		'user'            => [ 'ID' => 0 ],
		'destination'     => [ 'country' => 'GB', 'state' => '', 'postcode' => 'SW1A 1AA', 'city' => 'London', 'address' => '', 'address_1' => '', 'address_2' => '' ],
		'cart_subtotal'   => $price,
	];

	// The zone's methods directly, not WC()->shipping(): that stores its
	// answer in the visitor's basket session.
	$rates = [];
	foreach ( WC_Shipping_Zones::get_zone_matching_package( $package )->get_shipping_methods( true ) as $method ) {
		$rates += (array) $method->get_rates_for_package( $package );
	}
	$rates = apply_filters( 'woocommerce_package_rates', $rates, $package );

	$best = null;
	foreach ( (array) $rates as $rate ) {
		if ( ! $rate instanceof WC_Shipping_Rate || in_array( $rate->get_method_id(), [ 'local_pickup', 'pickup_location' ], true ) ) {
			continue;
		}
		$cost = (float) $rate->get_cost() + array_sum( array_map( 'floatval', (array) $rate->get_taxes() ) );
		if ( null === $best || $cost < $best ) {
			$best = $cost;
		}
	}
	set_transient( $key, null === $best ? '' : (string) $best, 12 * HOUR_IN_SECONDS );
	return $best;
}
