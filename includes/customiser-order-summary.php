<?php
/**
 * BEspoke Sport — "Order summary" on the order screen.
 *
 * A box between the order details and the products (Nick, 17 Nov 2026): each
 * product with its size, options and quantity, identical lines added together,
 * and the number of items in all, so what to make can be read at a glance
 * before the long specification cards.
 *
 * Sizes come from the options the customer picked in WooCommerce ("Band
 * Width: 16cm Band", "Size: UK 4-6 (M)"); a product without one (shin pads)
 * uses the size saved by the customiser. Boot stickers keep their own option
 * only: their saved "size" isn't the sticker height. An armband length also
 * says who it fits, "16cm Band (U6–U8)" (Nick, 18 Nov 2026).
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-order-summary.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** Is this option a size (shown in the Size column)? Thickness is an option. */
function bespoke_summary_is_size_key( $key ) {
	$key = strtolower( wp_strip_all_tags( (string) $key ) );
	return (bool) preg_match( '/size|width|length|diameter/', $key ) && false === strpos( $key, 'thickness' );
}

/**
 * Plain text, without a long note in brackets at the end:
 * "16cm Band (Very Small – Approx U6-U8's)" → "16cm Band", but "UK 4-6 (M)" stays.
 */
function bespoke_summary_tidy( $value ) {
	$value = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );
	$value = trim( preg_replace( '/\s+/u', ' ', $value ) );
	return trim( preg_replace( '/\s*\([^()]{6,}\)$/u', '', $value ) );
}

/**
 * An armband length with who it fits, in Nick's wording for the size buttons
 * (24 Sep 2026), whatever the product's own option says:
 * "16cm Band" → "16cm Band (U6–U8)". Anything else is left as it is.
 */
function bespoke_summary_band_size( $size ) {
	$fits = [
		16 => 'U6–U8',
		20 => 'U8–U12',
		24 => 'U11–U15',
		28 => 'Young Adult / Smaller Build Adult',
		32 => '“Average” Build Adult',
		36 => 'Bigger Build Adult',
	];
	$size = trim( preg_replace( '/\s*\([^()]*\)$/u', '', (string) $size ) );
	if ( preg_match( '/^(\d+)\s?cm\b/i', $size, $m ) && isset( $fits[ (int) $m[1] ] ) ) {
		return $size . ' (' . $fits[ (int) $m[1] ] . ')';
	}
	return $size;
}

/**
 * The summary rows for an order, in item order:
 * [ 'product' => …, 'size' => …, 'options' => …, 'qty' => … ].
 *
 * @param WC_Order $order
 * @return array
 */
function bespoke_order_summary_rows( $order ) {
	$rows = [];
	foreach ( $order->get_items( 'line_item' ) as $item ) {
		$c    = json_decode( (string) $item->get_meta( '_bespoke_customisation' ), true );
		$type = is_array( $c ) ? (string) ( $c['type'] ?? '' ) : '';
		$d    = ( is_array( $c ) && isset( $c['data'] ) && is_array( $c['data'] ) ) ? $c['data'] : [];

		$size = [];
		$opts = [];
		foreach ( $item->get_formatted_meta_data() as $meta ) {
			$val = bespoke_summary_tidy( $meta->display_value );
			if ( '' === $val ) {
				continue;
			}
			$is_size = bespoke_summary_is_size_key( $meta->display_key );
			// Three armbands call the thickness "Width" (5cm / 8cm) and the length "Length".
			if ( $is_size && preg_match( '/^[58]\s?cm$/i', $val ) ) {
				$opts[] = $val . ' Band';
			} elseif ( $is_size && false !== stripos( $val, 'band' ) ) {
				$size[] = bespoke_summary_band_size( $val );
			} elseif ( $is_size ) {
				$size[] = $val;
			} else {
				$opts[] = $val;
			}
		}

		if ( ! $size && ! empty( $d['size'] ) && 'boot_stickers' !== $type ) {
			$fallback = bespoke_summary_tidy( $d['size'] );
			if ( 'armbands' === $type && preg_match( '/^\d+\s?cm$/i', $fallback ) ) {
				$fallback = bespoke_summary_band_size( $fallback . ' Band' );
			}
			$size[] = $fallback;
		}
		// The design, where it is one to choose (not grip socks or stickers).
		if ( ! empty( $d['design'] ) && ! in_array( $type, [ 'gripsocks', 'boot_stickers' ], true ) && function_exists( 'bespoke_design_label' ) ) {
			array_unshift( $opts, bespoke_design_label( $d['design'] ) );
		}

		// A variation's name carries its options ("… Stickers - Badge, 10mm"); they are in the columns.
		$name = explode( '<span> - </span>', (string) $item->get_name() )[0];
		$name = bespoke_summary_tidy( $name );

		$key = $name . '|' . implode( ',', $size ) . '|' . implode( ',', $opts );
		if ( ! isset( $rows[ $key ] ) ) {
			$rows[ $key ] = [
				'product' => $name,
				'size'    => implode( ' · ', $size ),
				'options' => implode( ' · ', $opts ),
				'qty'     => 0,
			];
		}
		$rows[ $key ]['qty'] += (int) $item->get_quantity();
	}
	// Extra lines to pack that aren't products, such as the free home
	// nation boot stickers (customiser-free-stickers.php).
	return apply_filters( 'bespoke_order_summary_rows', array_values( $rows ), $order );
}

/** The box itself. Gets a WP_Post (old order screen) or the WC_Order (HPOS). */
function bespoke_render_order_summary_box( $post_or_order ) {
	$order = $post_or_order instanceof WC_Order ? $post_or_order
		: ( is_object( $post_or_order ) && isset( $post_or_order->ID ) ? wc_get_order( $post_or_order->ID ) : null );
	if ( ! $order ) {
		return;
	}
	$rows = bespoke_order_summary_rows( $order );
	if ( ! $rows ) {
		echo '<p style="margin:0;color:#777;">No products on this order yet.</p>';
		return;
	}
	$total = array_sum( array_map( function ( $r ) { return $r['qty']; }, $rows ) );
	$th    = 'text-align:left;padding:6px 10px;font-size:11px;font-weight:700;color:#777;text-transform:uppercase;letter-spacing:.5px;border-bottom:1px solid #e5e5e5;';
	$td    = 'padding:8px 10px;border-bottom:1px solid #f0f0f0;vertical-align:top;';
	?>
	<table style="width:100%;border-collapse:collapse;font-size:14px;">
		<thead><tr>
			<th style="<?php echo esc_attr( $th ); ?>">Product</th>
			<th style="<?php echo esc_attr( $th ); ?>">Size</th>
			<th style="<?php echo esc_attr( $th ); ?>">Options</th>
			<th style="<?php echo esc_attr( $th ); ?>text-align:right;">Qty</th>
		</tr></thead>
		<tbody>
		<?php foreach ( $rows as $r ) : ?>
			<tr>
				<td style="<?php echo esc_attr( $td ); ?>"><?php echo esc_html( $r['product'] ); ?></td>
				<td style="<?php echo esc_attr( $td ); ?>font-weight:700;"><?php echo esc_html( '' !== $r['size'] ? $r['size'] : '—' ); ?></td>
				<td style="<?php echo esc_attr( $td ); ?>color:#555;"><?php echo esc_html( $r['options'] ); ?></td>
				<td style="<?php echo esc_attr( $td ); ?>text-align:right;font-weight:700;font-size:16px;"><?php echo (int) $r['qty']; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
		<tfoot><tr>
			<td colspan="3" style="padding:8px 10px;text-align:right;font-weight:700;">Total items</td>
			<td style="padding:8px 10px;text-align:right;font-weight:700;font-size:16px;color:#2E7D32;"><?php echo (int) $total; ?></td>
		</tr></tfoot>
	</table>
	<script>
	/* Keep the box just above the products, even if the boxes were rearranged. */
	(function () {
		var box = document.getElementById('bespoke-order-summary'), items = document.getElementById('woocommerce-order-items');
		if (box && items && items.parentNode && box.nextElementSibling !== items) { items.parentNode.insertBefore(box, items); }
	})();
	</script>
	<?php
}

/* Register it on the order screen, straight after the order details box. */
add_action( 'add_meta_boxes', function () {
	$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
	add_meta_box( 'bespoke-order-summary', __( 'Order summary', 'bespoke-customiser' ), 'bespoke_render_order_summary_box', $screen, 'normal', 'high' );

	global $wp_meta_boxes;
	$high = $wp_meta_boxes[ $screen ]['normal']['high'] ?? null;
	if ( is_array( $high ) && isset( $high['woocommerce-order-data'], $high['bespoke-order-summary'] ) ) {
		$mine = $high['bespoke-order-summary'];
		unset( $high['bespoke-order-summary'] );
		$out = [];
		foreach ( $high as $id => $box ) {
			$out[ $id ] = $box;
			if ( 'woocommerce-order-data' === $id ) {
				$out['bespoke-order-summary'] = $mine;
			}
		}
		$wp_meta_boxes[ $screen ]['normal']['high'] = $out;
	}
}, 99 );
