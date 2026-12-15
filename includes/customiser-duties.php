<?php
/**
 * BEspoke Sport — "Import duties & taxes" at checkout
 *
 * Parcels to the USA go duties-paid: BEspoke pays the duty (plus Royal Mail's
 * handling) before posting, so the customer has nothing to pay on delivery. This
 * recovers that cost as a checkout fee. France can do the same, but Nick chose to
 * leave its boxes empty on 31 Oct 2026, so it pays on delivery like the rest of
 * Europe. Any amount in a country's boxes makes the "paid by us" line show, so
 * only fill them for a country whose customs really are paid before posting.
 *
 * The amounts are Nick's to set, under WooCommerce → Settings → Shipping →
 * Import duties: for each country a percentage of the goods plus postage
 * (the VAT/duty part), a fixed amount per order, and an amount per item
 * (Royal Mail's per-item handling). All empty = no fee. What they cost in
 * fact (Oct 2026): France — French VAT 20% on goods + postage, the EU's €3
 * duty per type of item (from 1 July 2026) and France's €2 small-parcel tax
 * (Mar–Dec 2026); USA — the duty for each item's customs code plus the 10%
 * tariff on UK goods, and 50p per item through Royal Mail PDDP. Check them
 * against a Royal Mail invoice.
 *
 * The fee line's wording is a setting too; TranslatePress translates it like
 * any other text on the page.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-duties.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** Countries the shop pays duties for: code => name (filterable to add more). */
function bespoke_duties_countries() {
	return (array) apply_filters( 'bespoke_duties_countries', [
		'FR' => 'France',
		'US' => 'United States',
	] );
}

/** The fee for this country, or null: [ pct, fixed, per item ]. */
function bespoke_duties_rule( $country ) {
	$country = strtoupper( (string) $country );
	if ( ! isset( bespoke_duties_countries()[ $country ] ) ) {
		return null;
	}
	$num  = function ( $key ) use ( $country ) {
		return max( 0.0, (float) get_option( 'bespoke_duties_' . strtolower( $country ) . '_' . $key, 0 ) );
	};
	$rule = [ 'pct' => $num( 'pct' ), 'fixed' => $num( 'fixed' ), 'item' => $num( 'item' ) ];
	return ( $rule['pct'] > 0 || $rule['fixed'] > 0 || $rule['item'] > 0 ) ? $rule : null;
}

/** Work out the fee for goods + postage, a number of items and a rule. */
function bespoke_duties_amount( $goods, $postage, $items, array $rule ) {
	return round( ( max( 0, (float) $goods ) + max( 0, (float) $postage ) ) * $rule['pct'] / 100
		+ $rule['fixed'] + $rule['item'] * max( 0, (int) $items ), 2 );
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
	foreach ( $cart->get_cart() as $line ) {
		if ( isset( $line['data'] ) && $line['data'] instanceof WC_Product && ! $line['data']->needs_shipping() ) {
			continue;
		}
		$goods += (float) ( $line['line_total'] ?? 0 );
		$count += (int) ( $line['quantity'] ?? 0 );
	}
	$fee = bespoke_duties_amount( $goods, $cart->get_shipping_total(), $count, $rule );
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
			'desc'  => __( 'For countries where you pay the customs charges before posting, add them to the order at checkout. Leave a country\'s boxes empty (or 0) for no fee. The fee is: the percentage of goods + postage, plus the fixed amount, plus the amount per item.', 'bespoke-customiser' ),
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
		$out[] = [ 'id' => "bespoke_duties_{$c}_item", 'type' => 'number', 'title' => sprintf( __( '%s: amount per item', 'bespoke-customiser' ), $name ), 'custom_attributes' => [ 'min' => 0, 'step' => '0.01' ], 'desc' => '£' ];
	}
	$out[] = [ 'id' => 'bespoke_duties', 'type' => 'sectionend' ];
	return $out;
}, 10, 2 );
