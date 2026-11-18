<?php
/**
 * BEspoke Sport — the Orders list keeps the orders still to do at the top.
 *
 * Nick (18 Nov 2026): "Processing" and "In Progress" (WooCommerce's On hold,
 * renamed) should always sit at the top of WooCommerce → Orders, above the
 * completed ones. The list is sorted by status first — Processing, then In
 * Progress, then everything else — and then as usual (newest first, or by
 * whichever column was clicked).
 *
 * Works on the classic orders screen (edit.php?post_type=shop_order, which
 * the shop uses: HPOS is off) and on the newer one (admin.php?page=wc-orders).
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-orders-list.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** The statuses that go first, in this order (filterable). */
function bespoke_orders_first_statuses() {
	return (array) apply_filters( 'bespoke_orders_first_statuses', [ 'wc-processing', 'wc-on-hold' ] );
}

/** "CASE column WHEN 'wc-processing' THEN 0 WHEN 'wc-on-hold' THEN 1 ELSE 2 END" for ORDER BY. */
function bespoke_orders_first_sql( $column ) {
	global $wpdb;
	$sql = 'CASE ' . $column;
	$n   = 0;
	foreach ( bespoke_orders_first_statuses() as $status ) {
		$sql .= $wpdb->prepare( ' WHEN %s THEN %d', (string) $status, $n++ );
	}
	return $sql . ' ELSE ' . $n . ' END';
}

/* Classic orders screen: the list's own query only. */
add_filter( 'posts_clauses', function ( $clauses, $query ) {
	global $wpdb, $pagenow;
	if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
		return $clauses;
	}
	$type = $query->get( 'post_type' );
	if ( 'shop_order' !== ( is_array( $type ) ? reset( $type ) : $type ) ) {
		return $clauses;
	}
	$first              = bespoke_orders_first_sql( "{$wpdb->posts}.post_status" );
	$clauses['orderby'] = $first . ( ! empty( $clauses['orderby'] ) ? ', ' . $clauses['orderby'] : '' );
	return $clauses;
}, 10, 2 );

/* Newer orders screen (HPOS): flag the list's query, then sort it the same way. */
add_filter( 'woocommerce_order_list_table_prepare_items_query_args', function ( $args ) {
	$args['bespoke_status_first'] = true;
	return $args;
} );

add_filter( 'woocommerce_orders_table_query_clauses', function ( $clauses, $query, $args ) {
	if ( empty( $args['bespoke_status_first'] ) || ! class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore' ) ) {
		return $clauses;
	}
	$table              = \Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore::get_orders_table_name();
	$first              = bespoke_orders_first_sql( "{$table}.status" );
	$clauses['orderby'] = $first . ( ! empty( $clauses['orderby'] ) ? ', ' . $clauses['orderby'] : '' );
	return $clauses;
}, 10, 3 );
