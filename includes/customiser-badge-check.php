<?php
/**
 * BEspoke Sport — the professional club badge check: the order's side.
 *
 * The customiser compares every badge upload with the badges of the Premier
 * League, Championship, League One, League Two and Scottish Premiership clubs,
 * plus the big European clubs and national teams in
 * tools/badge-check/extra-clubs.json (assets/badge-check.json; see "THE PROFESSIONAL CLUB BADGE CHECK" in
 * customiser.html, and tools/badge-check/ for how the list is built). A
 * match warns the customer; if they carry on ("This is a mistake,
 * continue"), the order line keeps `badge_flag`: the club it looked like
 * (Nick, 7 Dec 2026).
 *
 * Here that flag is made hard to miss:
 *  - a warning box on the order line (order screen),
 *  - a note on the order when it is placed,
 *  - a line at the top of the order's entry in the Orders list Items column,
 *  - a line in the shop's new-order email (not the customer's).
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-badge-check.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** The flag on one order line ('' for none). */
function bespoke_badge_flag_of_item( $item ) {
	if ( ! $item instanceof WC_Order_Item_Product ) {
		return '';
	}
	$c = json_decode( (string) $item->get_meta( '_bespoke_customisation' ), true );
	return is_array( $c ) && ! empty( $c['data']['badge_flag'] ) ? (string) $c['data']['badge_flag'] : '';
}

/** Every flagged club on an order, once each. */
function bespoke_badge_flags_of_order( $order ) {
	$clubs = [];
	if ( $order instanceof WC_Order ) {
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			foreach ( array_map( 'trim', explode( ',', bespoke_badge_flag_of_item( $item ) ) ) as $club ) {
				if ( '' !== $club && ! in_array( $club, $clubs, true ) ) {
					$clubs[] = $club;
				}
			}
		}
	}
	return $clubs;
}

/* The order line: a warning above its specification. */
add_action( 'woocommerce_after_order_itemmeta', function ( $item_id, $item ) {
	$flag = bespoke_badge_flag_of_item( $item );
	if ( '' === $flag ) {
		return;
	}
	echo '<div class="bespoke-badge-flag" style="margin:8px 0;padding:10px 12px;border:2px solid #d63638;border-radius:6px;background:#fcf0f1;color:#1d2327;font-size:13px;line-height:1.5;">'
		. '<strong style="color:#d63638;">' . esc_html__( 'Check the badge before making this.', 'bespoke-customiser' ) . '</strong> '
		. esc_html( sprintf( __( 'It looks like the %s badge. The customer was warned and chose "This is a mistake, continue".', 'bespoke-customiser' ), $flag ) )
		. '</div>';
}, 5, 2 );

/* A note on the order when it's placed. */
add_action( 'woocommerce_checkout_order_created', function ( $order ) {
	$clubs = bespoke_badge_flags_of_order( $order );
	if ( $clubs ) {
		$order->add_order_note( sprintf( 'Badge check: an uploaded badge looks like the %s badge. The customer was warned it would be rejected and chose "This is a mistake, continue". Check it before making the order.', implode( ', ', $clubs ) ) );
	}
} );

/* The Orders list: a red line above the items. */
add_filter( 'bespoke_orders_list_items_html', function ( $html, $order ) {
	$clubs = bespoke_badge_flags_of_order( $order );
	if ( ! $clubs ) {
		return $html;
	}
	return '<div class="bsp-badge-flag" style="color:#d63638;font-weight:700;margin-bottom:2px;">'
		. esc_html( sprintf( 'Check badge: looks like %s', implode( ', ', $clubs ) ) ) . '</div>' . $html;
}, 10, 2 );

/* The shop's new-order email. */
add_filter( 'woocommerce_email_order_meta_fields', function ( $fields, $sent_to_admin, $order ) {
	if ( ! $sent_to_admin ) {
		return $fields;
	}
	$clubs = bespoke_badge_flags_of_order( $order );
	if ( $clubs ) {
		$fields['bespoke_badge_flag'] = [
			'label' => 'Check the badge',
			'value' => sprintf( 'looks like the %s badge (customer chose "This is a mistake, continue")', implode( ', ', $clubs ) ),
		];
	}
	return $fields;
}, 10, 3 );
