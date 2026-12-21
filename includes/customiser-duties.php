<?php
/**
 * BEspoke Sport — "Import duties & taxes" at checkout
 *
 * Some parcels go duties-paid (Royal Mail PDDP): BEspoke pays the import
 * charges before posting, so the customer has nothing to pay on delivery. This
 * recovers that cost as a checkout fee.
 *   USA: always duties-paid.
 *   Germany, Denmark, Luxembourg (1.5.50): since 1 July 2026 Royal Mail only
 *     takes PDDP for these three, so BEspoke is billed for their VAT and duty.
 *   France: could be duties-paid, but Nick left its boxes empty on 31 Oct
 *     2026, so it pays on delivery like the rest of Europe.
 * Any amount in a country's boxes makes the "paid by us" line show, so only
 * fill them for a country whose customs really are paid before posting.
 *
 * The amounts are Nick's to set, under WooCommerce → Settings → Shipping →
 * Import duties. The country list is a setting too (1.5.50): add a country,
 * save, and its boxes appear. For each country:
 *   - a percentage of the goods plus postage (the VAT part),
 *   - a fixed amount per order,
 *   - an amount per item: every one in the basket (4 pairs of socks = 4),
 *   - an amount per type of product (1.5.50): once for each different
 *     product, however many of it (4 pairs of socks = 1). The EU charges its
 *     duty (€3 from 1 July 2026) and handling fee (€2 from 1 Nov 2026) per
 *     type of goods (customs code), not per item. WooCommerce has no customs
 *     codes, so each different product counts as one type.
 * All empty = no fee. Check the amounts against a Royal Mail invoice.
 *
 * The fee line's wording is a setting too; TranslatePress translates it like
 * any other text on the page.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-duties.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** The country list before Nick has saved one (1.5.50 added DE, DK, LU). */
function bespoke_duties_default_countries() {
	return [ 'FR', 'US', 'DE', 'DK', 'LU' ];
}

/** Countries the shop can pay duties for: code => name (a setting, then filterable). */
function bespoke_duties_countries() {
	$codes = get_option( 'bespoke_duties_countries', bespoke_duties_default_countries() );
	$names = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : [];
	$out   = [];
	foreach ( is_array( $codes ) ? $codes : [] as $code ) {
		$code = strtoupper( trim( (string) $code ) );
		if ( preg_match( '/^[A-Z]{2}$/', $code ) ) {
			$out[ $code ] = isset( $names[ $code ] ) ? html_entity_decode( (string) $names[ $code ], ENT_QUOTES, 'UTF-8' ) : $code;
		}
	}
	return (array) apply_filters( 'bespoke_duties_countries', $out );
}

/** The fee for this country, or null: [ pct, fixed, per item, per type of product ]. */
function bespoke_duties_rule( $country ) {
	$country = strtoupper( (string) $country );
	if ( ! isset( bespoke_duties_countries()[ $country ] ) ) {
		return null;
	}
	$num  = function ( $key ) use ( $country ) {
		return max( 0.0, (float) get_option( 'bespoke_duties_' . strtolower( $country ) . '_' . $key, 0 ) );
	};
	$rule = [ 'pct' => $num( 'pct' ), 'fixed' => $num( 'fixed' ), 'item' => $num( 'item' ), 'type' => $num( 'type' ) ];
	return ( $rule['pct'] > 0 || $rule['fixed'] > 0 || $rule['item'] > 0 || $rule['type'] > 0 ) ? $rule : null;
}

/** Work out the fee for goods + postage, a number of items, a number of types of product and a rule. */
function bespoke_duties_amount( $goods, $postage, $items, array $rule, $types = 0 ) {
	return round( ( max( 0, (float) $goods ) + max( 0, (float) $postage ) ) * $rule['pct'] / 100
		+ $rule['fixed'] + $rule['item'] * max( 0, (int) $items )
		+ ( isset( $rule['type'] ) ? (float) $rule['type'] : 0 ) * max( 0, (int) $types ), 2 );
}

/** Which "type of product" a basket line is, for the per-type amount: its product (a variation counts as its main product). Filterable, e.g. to group by customs code. */
function bespoke_duties_type_key( array $line ) {
	$id = ! empty( $line['product_id'] ) ? (int) $line['product_id'] : 0;
	if ( ! $id && isset( $line['data'] ) && $line['data'] instanceof WC_Product ) {
		$id = $line['data']->get_parent_id() ? $line['data']->get_parent_id() : $line['data']->get_id();
	}
	return (string) apply_filters( 'bespoke_duties_type_key', 'product-' . $id, $line );
}

add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	$country = WC()->customer ? WC()->customer->get_shipping_country() : '';
	$rule    = bespoke_duties_rule( $country );
	if ( ! $rule || ! $cart->needs_shipping() ) {
		return;
	}
	// Only what's posted pays duty: a download in the same basket (the team
	// sheet, 1.5.40) never crosses a border.
	$goods = 0.0;
	$count = 0;
	$types = [];
	foreach ( $cart->get_cart() as $line ) {
		if ( isset( $line['data'] ) && $line['data'] instanceof WC_Product && ! $line['data']->needs_shipping() ) {
			continue;
		}
		$goods += (float) ( $line['line_total'] ?? 0 );
		$count += (int) ( $line['quantity'] ?? 0 );
		$types[ bespoke_duties_type_key( (array) $line ) ] = true;
	}
	$fee = bespoke_duties_amount( $goods, $cart->get_shipping_total(), $count, $rule, count( $types ) );
	if ( $fee <= 0 ) {
		return;
	}
	$label = trim( (string) get_option( 'bespoke_duties_label', '' ) );
	if ( '' === $label ) {
		$label = __( 'Import duties & taxes (paid by us, so nothing to pay on delivery)', 'bespoke-customiser' );
	}
	$cart->add_fee( $label, $fee, false );
} );

/* Settings: WooCommerce → Settings → Shipping → Import duties. */
add_filter( 'woocommerce_get_sections_shipping', function ( $sections ) {
	$sections['bespoke_duties'] = __( 'Import duties', 'bespoke-customiser' );
	return $sections;
} );

add_filter( 'woocommerce_get_settings_shipping', function ( $settings, $section ) {
	if ( 'bespoke_duties' !== $section ) {
		return $settings;
	}
	$out = [
		[
			'id'    => 'bespoke_duties',
			'type'  => 'title',
			'title' => __( 'Import duties & taxes', 'bespoke-customiser' ),
			'desc'  => __( 'For countries where you pay the customs charges before posting, add them to the order at checkout. Leave a country\'s boxes empty (or 0) for no fee. The fee is: the percentage of goods + postage, plus the fixed amount, plus the amount per item, plus the amount per type of product.', 'bespoke-customiser' ),
		],
		[
			'id'      => 'bespoke_duties_countries',
			'type'    => 'multi_select_countries',
			'title'   => __( 'Countries', 'bespoke-customiser' ),
			'desc'    => __( 'To add a country, pick it here and save: its boxes then appear below.', 'bespoke-customiser' ),
			'default' => bespoke_duties_default_countries(),
		],
		[
			'id'          => 'bespoke_duties_label',
			'type'        => 'text',
			'title'       => __( 'Wording at checkout', 'bespoke-customiser' ),
			'placeholder' => __( 'Import duties & taxes (paid by us, so nothing to pay on delivery)', 'bespoke-customiser' ),
			'css'         => 'min-width:420px;',
		],
	];
	foreach ( bespoke_duties_countries() as $code => $name ) {
		$c     = strtolower( $code );
		$out[] = [ 'id' => "bespoke_duties_{$c}_pct", 'type' => 'number', 'title' => sprintf( __( '%s: percentage of goods + postage', 'bespoke-customiser' ), $name ), 'custom_attributes' => [ 'min' => 0, 'step' => '0.1' ], 'desc' => '%' ];
		$out[] = [ 'id' => "bespoke_duties_{$c}_fixed", 'type' => 'number', 'title' => sprintf( __( '%s: fixed amount per order', 'bespoke-customiser' ), $name ), 'custom_attributes' => [ 'min' => 0, 'step' => '0.01' ], 'desc' => '£' ];
		$out[] = [ 'id' => "bespoke_duties_{$c}_item", 'type' => 'number', 'title' => sprintf( __( '%s: amount per item', 'bespoke-customiser' ), $name ), 'custom_attributes' => [ 'min' => 0, 'step' => '0.01' ], 'desc' => __( '£ for every item (4 pairs of socks = 4)', 'bespoke-customiser' ) ];
		$out[] = [ 'id' => "bespoke_duties_{$c}_type", 'type' => 'number', 'title' => sprintf( __( '%s: amount per type of product', 'bespoke-customiser' ), $name ), 'custom_attributes' => [ 'min' => 0, 'step' => '0.01' ], 'desc' => __( '£ once for each different product (4 pairs of socks = 1)', 'bespoke-customiser' ) ];
	}
	$out[] = [ 'id' => 'bespoke_duties', 'type' => 'sectionend' ];
	return $out;
}, 10, 2 );
