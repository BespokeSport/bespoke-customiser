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

/*
 * "Items": what each order is, without opening it (Nick, 30 Nov 2026, checking
 * orders on his phone). The same lines as the order screen's Order summary box
 * (bespoke_order_summary_rows), one short line each: "3× Captains Armband —
 * 16cm Band (U6–U8) · Strike · 8cm Band". On a computer it is a column after
 * Total; on a phone it sits under the Total line, in smaller type. Orders with
 * more than three lines show two and fold the rest into "+ N more". The column
 * can be hidden under Screen Options like any other.
 */

/** Put "Items" straight after "Total". */
function bespoke_orders_list_add_items_column( $columns ) {
	$out = [];
	foreach ( (array) $columns as $key => $label ) {
		$out[ $key ] = $label;
		if ( 'order_total' === $key ) {
			$out['bespoke_items'] = __( 'Items', 'bespoke-customiser' );
		}
	}
	if ( ! isset( $out['bespoke_items'] ) ) {
		$out['bespoke_items'] = __( 'Items', 'bespoke-customiser' );
	}
	return $out;
}
add_filter( 'manage_edit-shop_order_columns', 'bespoke_orders_list_add_items_column', 20 );
add_filter( 'manage_woocommerce_page_wc-orders_columns', 'bespoke_orders_list_add_items_column', 20 );

/** The list for one order: short lines, the fourth onwards folded away. */
function bespoke_orders_list_items_html( $order ) {
	if ( ! $order instanceof WC_Order || ! function_exists( 'bespoke_order_summary_rows' ) ) {
		return '';
	}
	$rows = bespoke_order_summary_rows( $order );
	if ( ! $rows ) {
		return '<span class="bsp-items-none">—</span>';
	}
	$line = function ( $r ) {
		// Nearly every product is "Personalised …"; the word only makes lines longer here.
		$name = preg_replace( '/^Personalised\s+/i', '', (string) $r['product'] );
		$opts = (string) $r['options'];
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $opts ) > 70 ) {
			$opts = rtrim( mb_substr( $opts, 0, 68 ) ) . '…';
		}
		return '<li><span class="q">' . (int) $r['qty'] . '×</span> ' . esc_html( $name )
			. ( '' !== (string) $r['size'] ? ' — <span class="s">' . esc_html( $r['size'] ) . '</span>' : '' )
			. ( '' !== $opts ? ' <span class="o">· ' . esc_html( $opts ) . '</span>' : '' )
			. '</li>';
	};
	if ( count( $rows ) <= 3 ) {
		return '<ul class="bsp-items">' . implode( '', array_map( $line, $rows ) ) . '</ul>';
	}
	$shown = array_slice( $rows, 0, 2 );
	$rest  = array_slice( $rows, 2 );
	return '<ul class="bsp-items">' . implode( '', array_map( $line, $shown ) ) . '</ul>'
		. '<details class="bsp-more"><summary>' . esc_html( sprintf( '+ %d more', count( $rest ) ) ) . '</summary>'
		. '<ul class="bsp-items">' . implode( '', array_map( $line, $rest ) ) . '</ul></details>';
}

/* Classic orders screen: the column gets the order's ID. */
add_action( 'manage_shop_order_posts_custom_column', function ( $column, $post_id ) {
	if ( 'bespoke_items' === $column ) {
		$o = wc_get_order( $post_id );
		// Other files add warnings above the items (the badge check).
		echo apply_filters( 'bespoke_orders_list_items_html', bespoke_orders_list_items_html( $o ), $o ); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above.
	}
}, 20, 2 );

/* Newer orders screen (HPOS): the column gets the order. */
add_action( 'manage_woocommerce_page_wc-orders_custom_column', function ( $column, $order ) {
	if ( 'bespoke_items' === $column ) {
		$o = $order instanceof WC_Order ? $order : wc_get_order( $order );
		echo apply_filters( 'bespoke_orders_list_items_html', bespoke_orders_list_items_html( $o ), $o ); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped above.
	}
}, 20, 2 );

/* Its look, on the orders list only. WordPress hides extra columns on phones; this one stays, full width. */
add_action( 'admin_head', function () {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! in_array( $screen->id, [ 'edit-shop_order', 'woocommerce_page_wc-orders' ], true ) ) {
		return;
	}
	?>
<style id="bespoke-orders-items">
.bsp-items{margin:0;padding:0;list-style:none;font-size:12px;line-height:1.35;color:#3c434a;}
.bsp-items li{margin:0 0 3px;}
.bsp-items .q{display:inline-block;min-width:22px;font-weight:700;color:#1d2327;}
.bsp-items .s{font-weight:600;color:#1d2327;}
.bsp-items .o{color:#787c82;}
.bsp-more summary{cursor:pointer;color:#2271b1;font-size:12px;margin-top:2px;}
.bsp-items-none{color:#a7aaad;}
@media screen and (min-width:783px){
	.post-type-shop_order .wp-list-table .column-bespoke_items,
	.woocommerce_page_wc-orders .wp-list-table .column-bespoke_items{width:32ch !important;}
}
@media screen and (max-width:782px){
	.wp-list-table tr:not(.inline-edit-row):not(.no-items) td.column-bespoke_items{display:block !important;padding:2px 12px 12px 12px !important;}
	.wp-list-table tr:not(.inline-edit-row):not(.no-items) td.column-bespoke_items::before{display:none !important;}
}
</style>
	<?php
} );
