<?php
/**
 * BEspoke Sport — "Club name" at checkout
 *
 * When anything in the basket carries an uploaded club badge, checkout asks
 * which club it is, and won't go on without an answer — so if the upload is
 * blurry, a sharper copy of the badge can be found (Nick, 29 Oct 2026).
 * Before this, the only place to say was WooCommerce's "Company name
 * (optional)", and most customers left it empty. Baskets without a badge
 * (mugs, running tags with no badge) aren't asked.
 *
 * "A badge" is any `badge` entry with a file anywhere in the customisation:
 * the outside face, the inside face of a double-sided armband, the left
 * running tag. Not `badge2`: that's a charity or sponsor logo.
 *
 * Saved by WooCommerce itself — it stores unknown billing_* fields on the
 * order as `_billing_club`, and on a logged-in customer as `billing_club`,
 * which also fills it in next time. Shown under the billing address on the
 * order screen and in the order emails (customer and shop).
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-checkout.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** Does this customisation (or anything inside it) hold an uploaded club badge? */
function bespoke_data_has_badge( $data ) {
	foreach ( (array) $data as $key => $value ) {
		if ( 'badge' === $key && is_array( $value ) && ! empty( $value['url'] ) ) {
			return true;
		}
		if ( is_array( $value ) && 'badge2' !== $key && bespoke_data_has_badge( $value ) ) {
			return true;
		}
	}
	return false;
}

/** Does the basket hold anything with an uploaded club badge? */
function bespoke_cart_has_club_badge() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return false;
	}
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( ! empty( $item['bespoke_customisation']['data'] ) && bespoke_data_has_badge( $item['bespoke_customisation']['data'] ) ) {
			return true;
		}
	}
	return false;
}

add_filter( 'woocommerce_checkout_fields', function ( $fields ) {
	if ( ! bespoke_cart_has_club_badge() ) {
		return $fields;
	}
	$fields['billing']['billing_club'] = [
		'type'         => 'text',
		'label'        => __( 'Club name', 'bespoke-customiser' ),
		'description'  => __( 'Which club is your badge for? If the badge you uploaded isn\'t sharp enough to print, this helps us find a better one.', 'bespoke-customiser' ),
		'required'     => true,
		'class'        => [ 'form-row-wide' ],
		'autocomplete' => 'organization',
		'priority'     => 25, // after last name, before company name
	];
	return $fields;
} );

/** The club, on the order screen under the billing address. */
add_action( 'woocommerce_admin_order_data_after_billing_address', function ( $order ) {
	$club = $order->get_meta( '_billing_club' );
	if ( '' !== (string) $club ) {
		echo '<p><strong>' . esc_html__( 'Club name', 'bespoke-customiser' ) . ':</strong> ' . esc_html( $club ) . '</p>';
	}
} );

/** The club, in the order emails (the shop's and the customer's). */
add_filter( 'woocommerce_email_order_meta_fields', function ( $fields, $sent_to_admin, $order ) {
	$club = $order instanceof WC_Order ? $order->get_meta( '_billing_club' ) : '';
	if ( '' !== (string) $club ) {
		$fields['bespoke_club'] = [
			'label' => __( 'Club name', 'bespoke-customiser' ),
			'value' => $club,
		];
	}
	return $fields;
}, 10, 3 );
