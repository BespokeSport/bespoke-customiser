<?php
/**
 * BEspoke Sport — a free pair of home nation boot stickers with UK orders.
 *
 * Nick had England, Ireland, Scotland and Wales boot stickers printed to give
 * away (7 Dec 2026). At checkout, a UK order with anything other than boot
 * stickers in it asks the customer to choose one nation, and won't go on
 * without an answer. They get a pair: one sticker for each boot. Orders of
 * boot stickers only don't get them, and nothing outside the UK sees it.
 * Not advertised anywhere: it's a thank-you at checkout (Nick's call).
 *
 * Settings: WooCommerce → Settings → Shipping → Free boot stickers.
 *  - Off; Only me (testing): shop managers and admins only; On: every UK order.
 *  - The nations on offer, so one that runs out can be taken off.
 *
 * The choice is saved on the order as `_bespoke_free_stickers` and shown in
 * the "Order summary" box and the Orders list's Items column (as a line to
 * pack), under the shipping address, and in the order emails.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-free-stickers.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** The nations on offer, in the order they're shown. */
function bespoke_free_stickers_choices() {
	$raw  = (string) get_option( 'bespoke_free_stickers_choices', '' );
	$list = array_values( array_filter( array_map( 'trim', explode( ',', '' !== trim( $raw ) ? $raw : 'England, Ireland, Scotland, Wales' ) ), 'strlen' ) );
	return array_values( array_unique( array_map( 'sanitize_text_field', $list ) ) );
}

/** Is the offer on for whoever is looking? */
function bespoke_free_stickers_on() {
	$mode = (string) get_option( 'bespoke_free_stickers_mode', 'off' );
	if ( 'on' === $mode ) {
		return true;
	}
	return 'test' === $mode && current_user_can( 'manage_woocommerce' );
}

/** Does the basket hold anything other than boot stickers? */
function bespoke_free_stickers_cart_qualifies() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return false;
	}
	foreach ( WC()->cart->get_cart() as $item ) {
		$id = (int) ( $item['product_id'] ?? 0 );
		if ( $id && 'boot_stickers' !== get_post_meta( $id, '_bespoke_product_type', true ) ) {
			return true;
		}
	}
	return false;
}

/** Should this checkout offer the stickers (the country aside)? */
function bespoke_free_stickers_offered() {
	return bespoke_free_stickers_on() && bespoke_free_stickers_choices() && bespoke_free_stickers_cart_qualifies();
}

/** The country the order goes to, from the posted checkout data. */
function bespoke_free_stickers_country( array $data ) {
	$ship = ! empty( $data['ship_to_different_address'] );
	return strtoupper( (string) ( $ship ? ( $data['shipping_country'] ?? '' ) : ( $data['billing_country'] ?? '' ) ) );
}

/* The choice, below the address boxes. Shown or hidden by the country picked. */
add_action( 'woocommerce_checkout_after_customer_details', function () {
	if ( ! bespoke_free_stickers_offered() ) {
		return;
	}
	$choices = bespoke_free_stickers_choices();
	$flags   = [];
	foreach ( $choices as $c ) {
		$file = 'assets/flags/' . $c . '.png';
		if ( file_exists( BESPOKE_PLUGIN_DIR . $file ) ) {
			$flags[ $c ] = BESPOKE_PLUGIN_URL . 'assets/flags/' . rawurlencode( $c ) . '.png';
		}
	}
	$picked = isset( $_POST['bespoke_free_stickers'] ) ? sanitize_text_field( wp_unslash( $_POST['bespoke_free_stickers'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	?>
	<div id="bespoke-free-stickers" class="bespoke-free-stickers" style="display:none;">
		<h3><?php esc_html_e( 'Your free gift', 'bespoke-customiser' ); ?></h3>
		<p class="bfs-intro"><?php esc_html_e( 'Thank you for your order. Choose a free pair of boot stickers, one for each boot.', 'bespoke-customiser' ); ?></p>
		<?php
		woocommerce_form_field( 'bespoke_free_stickers', [
			'type'    => 'radio',
			'label'   => __( 'Your home nation', 'bespoke-customiser' ) . '&nbsp;<abbr class="required" title="' . esc_attr__( 'required', 'bespoke-customiser' ) . '">*</abbr>',
			'options' => array_combine( $choices, $choices ),
			'class'   => [ 'form-row-wide', 'bfs-row' ],
		], $picked );
		?>
	</div>
	<style>
	#bespoke-free-stickers{margin:24px 0 8px;padding:18px 20px;border:1px solid rgba(93,202,165,.55);border-radius:12px;background:rgba(93,202,165,.06);}
	#bespoke-free-stickers h3{margin:0 0 4px;}
	#bespoke-free-stickers .bfs-intro{margin:0 0 12px;opacity:.85;}
	#bespoke-free-stickers .bfs-row{margin:0;padding:0;}
	#bespoke-free-stickers .bfs-row > label{display:block;margin-bottom:8px;}
	#bespoke-free-stickers .bfs-row .woocommerce-input-wrapper{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;}
	@media (max-width:600px){#bespoke-free-stickers .bfs-row .woocommerce-input-wrapper{grid-template-columns:repeat(2,minmax(0,1fr));}}
	#bespoke-free-stickers .bfs-row input.input-radio{position:absolute;opacity:0;width:1px;height:1px;}
	#bespoke-free-stickers .bfs-row label.radio{display:flex;flex-direction:column;align-items:center;gap:8px;margin:0;padding:12px 8px;border:2px solid rgba(255,255,255,.18);border-radius:10px;cursor:pointer;text-align:center;font-weight:600;line-height:1.2;}
	#bespoke-free-stickers .bfs-row label.radio::before{content:"";display:block;width:64px;height:40px;border-radius:4px;background:center/cover no-repeat;box-shadow:0 0 0 1px rgba(0,0,0,.15);}
	#bespoke-free-stickers .bfs-row input.input-radio:checked + label.radio{border-color:#5dcaa5;background:rgba(93,202,165,.14);}
	#bespoke-free-stickers .bfs-row input.input-radio:focus-visible + label.radio{outline:2px solid #5dcaa5;outline-offset:2px;}
	<?php foreach ( $flags as $c => $url ) : ?>
	#bespoke-free-stickers label.radio[for="<?php echo esc_attr( 'bespoke_free_stickers_' . $c ); ?>"]::before{background-image:url("<?php echo esc_url( $url ); ?>");}
	<?php endforeach; ?>
	</style>
	<script>
	(function () {
		function country() {
			var ship = document.getElementById('ship-to-different-address-checkbox');
			var el = document.getElementById(ship && ship.checked ? 'shipping_country' : 'billing_country');
			return el ? String(el.value || '').toUpperCase() : '';
		}
		function sync() {
			var box = document.getElementById('bespoke-free-stickers');
			if (box) box.style.display = country() === 'GB' ? '' : 'none';
		}
		document.addEventListener('change', function (e) {
			var id = e.target && e.target.id;
			if (id === 'billing_country' || id === 'shipping_country' || id === 'ship-to-different-address-checkbox') sync();
		});
		if (window.jQuery) {
			jQuery(document.body).on('updated_checkout', sync);
			jQuery(document).on('change', '#billing_country, #shipping_country', sync);
		}
		sync();
	})();
	</script>
	<?php
} );

/* UK orders must choose one. */
add_action( 'woocommerce_after_checkout_validation', function ( $data, $errors ) {
	if ( ! bespoke_free_stickers_offered() || 'GB' !== bespoke_free_stickers_country( (array) $data ) ) {
		return;
	}
	$picked = isset( $_POST['bespoke_free_stickers'] ) ? sanitize_text_field( wp_unslash( $_POST['bespoke_free_stickers'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! in_array( $picked, bespoke_free_stickers_choices(), true ) ) {
		$errors->add( 'bespoke_free_stickers', __( 'Please choose your free pair of boot stickers.', 'bespoke-customiser' ), [ 'id' => 'bespoke_free_stickers' ] );
	}
}, 10, 2 );

/* Saved on the order. */
add_action( 'woocommerce_checkout_create_order', function ( $order, $data ) {
	if ( ! bespoke_free_stickers_offered() || 'GB' !== bespoke_free_stickers_country( (array) $data ) ) {
		return;
	}
	$picked = isset( $_POST['bespoke_free_stickers'] ) ? sanitize_text_field( wp_unslash( $_POST['bespoke_free_stickers'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( in_array( $picked, bespoke_free_stickers_choices(), true ) ) {
		$order->update_meta_data( '_bespoke_free_stickers', $picked );
	}
}, 10, 2 );

/** "England (a pair)", or '' when the order has none. */
function bespoke_free_stickers_label( $order ) {
	$c = $order instanceof WC_Order ? (string) $order->get_meta( '_bespoke_free_stickers' ) : '';
	return '' === $c ? '' : sprintf( __( '%s (a pair)', 'bespoke-customiser' ), $c );
}

/* A line to pack, in the Order summary box and the Orders list. */
add_filter( 'bespoke_order_summary_rows', function ( $rows, $order ) {
	$c = $order instanceof WC_Order ? (string) $order->get_meta( '_bespoke_free_stickers' ) : '';
	if ( '' !== $c ) {
		$rows[] = [
			'product' => 'FREE boot stickers (a pair)',
			'size'    => '',
			'options' => $c,
			'qty'     => 1,
		];
	}
	return $rows;
}, 10, 2 );

/* Under the shipping address on the order screen. */
add_action( 'woocommerce_admin_order_data_after_shipping_address', function ( $order ) {
	$label = bespoke_free_stickers_label( $order );
	if ( '' !== $label ) {
		echo '<p><strong>' . esc_html__( 'Free boot stickers', 'bespoke-customiser' ) . ':</strong> ' . esc_html( $label ) . '</p>';
	}
}, 5 );

/* In the order emails (the shop's and the customer's). */
add_filter( 'woocommerce_email_order_meta_fields', function ( $fields, $sent_to_admin, $order ) {
	$label = bespoke_free_stickers_label( $order );
	if ( '' !== $label ) {
		$fields['bespoke_free_stickers'] = [
			'label' => __( 'Free boot stickers', 'bespoke-customiser' ),
			'value' => $label,
		];
	}
	return $fields;
}, 10, 3 );

/* On the customer's order page (thank-you page and My account). */
add_action( 'woocommerce_order_details_after_order_table', function ( $order ) {
	$label = bespoke_free_stickers_label( $order );
	if ( '' !== $label ) {
		echo '<p class="bespoke-free-stickers-done"><strong>' . esc_html__( 'Free boot stickers', 'bespoke-customiser' ) . ':</strong> ' . esc_html( $label ) . '</p>';
	}
} );

/* Settings: WooCommerce → Settings → Shipping → Free boot stickers. */
add_filter( 'woocommerce_get_sections_shipping', function ( $sections ) {
	$sections['bespoke_free_stickers'] = __( 'Free boot stickers', 'bespoke-customiser' );
	return $sections;
} );

add_filter( 'woocommerce_get_settings_shipping', function ( $settings, $section ) {
	if ( 'bespoke_free_stickers' !== $section ) {
		return $settings;
	}
	return [
		[
			'id'    => 'bespoke_free_stickers',
			'type'  => 'title',
			'title' => __( 'Free home nation boot stickers', 'bespoke-customiser' ),
			'desc'  => __( 'UK orders with anything other than boot stickers in them choose a free pair at checkout. Orders of boot stickers only, and orders going outside the UK, are not offered them.', 'bespoke-customiser' ),
		],
		[
			'id'      => 'bespoke_free_stickers_mode',
			'type'    => 'select',
			'title'   => __( 'Offer them', 'bespoke-customiser' ),
			'default' => 'off',
			'options' => [
				'off'  => __( 'Off', 'bespoke-customiser' ),
				'test' => __( 'Only me (testing): shop managers and admins only', 'bespoke-customiser' ),
				'on'   => __( 'On: every UK order', 'bespoke-customiser' ),
			],
		],
		[
			'id'          => 'bespoke_free_stickers_choices',
			'type'        => 'text',
			'title'       => __( 'Nations on offer', 'bespoke-customiser' ),
			'desc'        => __( 'Separated by commas. Take one off when it runs out.', 'bespoke-customiser' ),
			'placeholder' => 'England, Ireland, Scotland, Wales',
			'css'         => 'min-width:420px;',
		],
		[ 'id' => 'bespoke_free_stickers', 'type' => 'sectionend' ],
	];
}, 10, 2 );
