<?php
/**
 * Team Sheet maker (product type team_sheet, 1.5.40).
 *
 * An A4 team sheet the customer designs on the product page and downloads
 * as a print-quality JPG once the order is complete. Nothing is posted.
 * Nick's brief (15 Dec 2026): club badge, coaches' shirts with initials and
 * the badge, keeper and outfield kits coloured and patterned, any number of
 * coaches / keepers / players, a sponsor, A4 download, free before
 * Christmas and a small fee after, still through the checkout.
 *
 * How it fits together:
 *   1. The page is assets/team-sheet.html, printed in place of the usual
 *      customiser by bespoke_render_customiser() for this product type.
 *   2. "Add to basket" draws the A4 at 2480 x 3508 in the browser, posts it
 *      here (bespoke_upload_team_sheet), and gets back a token. The token
 *      rides on the basket line with the usual add-to-cart call.
 *   3. At checkout the file is copied into the orders folder and the order
 *      line remembers it (_bespoke_team_sheet).
 *   4. Once the order is paid (a free order counts straight away) the
 *      thank-you page, My Account and the order emails show a Download
 *      button. The link carries the order key, which only the customer has.
 *
 * The product is treated as virtual (no postage), one per basket line, and
 * an order of only team sheets completes itself, so it never sits in the
 * workshop's Processing list.
 *
 * The files live in uploads/bespoke-team-sheets/, never listed, never
 * served directly: file names are derived from the token with a server
 * secret, so knowing your own token doesn't give you the file's address.
 * That matters once the sheet costs money.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-team-sheet.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/* =========================================================================
   Which products are team sheets
   ========================================================================= */

/**
 * Is this product (or the product behind this variation) a team sheet?
 *
 * @param WC_Product|int|null $product
 * @return bool
 */
function bespoke_is_team_sheet_product( $product ) {
	static $seen = [];
	if ( $product instanceof WC_Product ) {
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	} else {
		$id = (int) $product;
	}
	if ( ! $id ) {
		return false;
	}
	if ( ! isset( $seen[ $id ] ) ) {
		$seen[ $id ] = ( 'team_sheet' === get_post_meta( $id, '_bespoke_product_type', true ) );
	}
	return $seen[ $id ];
}

/** No postage: nothing is posted. */
add_filter( 'woocommerce_is_virtual', function ( $virtual, $product ) {
	return bespoke_is_team_sheet_product( $product ) ? true : $virtual;
}, 10, 2 );

/** One of each design: a second copy of the same download is money for nothing. */
add_filter( 'woocommerce_is_sold_individually', function ( $one, $product ) {
	return bespoke_is_team_sheet_product( $product ) ? true : $one;
}, 10, 2 );

/** An order of only team sheets has nothing to make, so it completes itself. */
add_filter( 'woocommerce_order_item_needs_processing', function ( $needs, $product ) {
	return ( $product && bespoke_is_team_sheet_product( $product ) ) ? false : $needs;
}, 10, 2 );

/** "FREE" rather than £0.00 on the product page and the shop tiles. */
add_filter( 'woocommerce_get_price_html', function ( $html, $product ) {
	if ( bespoke_is_team_sheet_product( $product ) && '' !== $product->get_price() && 0.0 === (float) $product->get_price() ) {
		return '<span class="woocommerce-Price-amount amount">' . esc_html__( 'FREE', 'bespoke-customiser' ) . '</span>';
	}
	return $html;
}, 20, 2 );

/** The product page's moving strip: no "dispatch" or "UK made" on a download. */
add_filter( 'bespoke_product_ticker_items', function ( $items, $product ) {
	if ( ! bespoke_is_team_sheet_product( $product ) ) {
		return $items;
	}
	return [ 'A4 PRINT-READY JPG', 'DOWNLOAD AFTER CHECKOUT', 'YOUR CREST YOUR COLOURS', 'THE PERFECT COACH GIFT', 'GRASSROOTS TO ELITE' ];
}, 10, 2 );

/* =========================================================================
   Where the files go
   ========================================================================= */

/**
 * The team sheet folder (with a trailing slash), made and locked on first use.
 *
 * @param string $sub 'pending' (made, not yet ordered) or 'orders'.
 * @return string Empty if it can't be made.
 */
function bespoke_team_sheet_dir( $sub ) {
	$base = trailingslashit( wp_upload_dir()['basedir'] ) . 'bespoke-team-sheets/';
	$dir  = $base . ( 'orders' === $sub ? 'orders/' : 'pending/' );
	if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
		return '';
	}
	foreach ( [ $base, $base . 'pending/', $base . 'orders/' ] as $d ) {
		if ( is_dir( $d ) ) {
			if ( ! file_exists( $d . '.htaccess' ) ) {
				@file_put_contents( $d . '.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			}
			if ( ! file_exists( $d . 'index.php' ) ) {
				@file_put_contents( $d . 'index.php', "<?php\n// Silence is golden.\n" );
			}
		}
	}
	return $dir;
}

/** A token as the page sends it: a version 4 UUID, nothing else. */
function bespoke_team_sheet_token_ok( $token ) {
	return is_string( $token ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $token );
}

/** The made-but-not-ordered file for a token. Named with a server secret. */
function bespoke_team_sheet_pending_path( $token ) {
	$dir = bespoke_team_sheet_dir( 'pending' );
	if ( '' === $dir || ! bespoke_team_sheet_token_ok( $token ) ) {
		return '';
	}
	return $dir . 'ts-' . substr( hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ), 0, 40 ) . '.jpg';
}

/* =========================================================================
   1. The page
   ========================================================================= */

/**
 * The team sheet maker, printed by bespoke_render_customiser() in place of
 * the usual customiser for this product type.
 *
 * @param WC_Product  $product
 * @param array|null  $restore Amend / Duplicate from the basket, if any.
 * @return string
 */
function bespoke_render_team_sheet( $product, $restore ) {
	$file = BESPOKE_PLUGIN_DIR . 'assets/team-sheet.html';
	if ( ! file_exists( $file ) ) {
		return '<p>Team sheet maker not found. Please make sure team-sheet.html is in the plugin assets folder.</p>';
	}
	$raw = file_get_contents( $file );

	$styles = '';
	if ( preg_match( '/<head[^>]*>(.*?)<\/head>/si', $raw, $head ) ) {
		preg_match_all( '/<style[^>]*>.*?<\/style>/si', $head[1], $m );
		$styles = implode( "\n", $m[0] );
	}
	$body = preg_match( '/<body[^>]*>(.*)<\/body>/si', $raw, $b ) ? $b[1] : $raw;

	// The site's own customiser fonts (Customiser Fonts admin page).
	$fonts = [];
	if ( function_exists( 'bespoke_get_custom_fonts' ) ) {
		foreach ( (array) bespoke_get_custom_fonts() as $idx => $f ) {
			if ( empty( $f['url'] ) ) {
				continue;
			}
			$fonts[] = [
				'id'    => 'bespoke-font-' . (int) $idx,
				'label' => (string) ( $f['name'] ?? ( 'Font ' . ( (int) $idx + 1 ) ) ),
				'url'   => esc_url_raw( $f['url'] ),
			];
		}
	}

	$price  = (float) $product->get_price();
	$config = [
		'productId'   => (int) $product->get_id(),
		'productType' => 'team_sheet',
		'price'       => $price,
		// Free: a clean preview. Paid: "PREVIEW" across it until they've paid.
		'watermark'   => $price > 0,
		'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
		'nonce'       => wp_create_nonce( 'bespoke_add_to_cart' ),
		'assets'      => BESPOKE_PLUGIN_URL . 'assets/',
		'fonts'       => $fonts,
		'restore'     => $restore,
	];

	$out  = '<script>window.BespokeTeamSheet = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';</script>' . "\n";
	$out .= '<link rel="preload" as="image" href="' . esc_url( BESPOKE_PLUGIN_URL . 'assets/team-sheet/shirt-back.webp' ) . '">' . "\n";
	$out .= $styles . $body;
	return $out;
}

/* =========================================================================
   2. The print file arrives
   ========================================================================= */

add_action( 'wp_ajax_bespoke_upload_team_sheet',        'bespoke_handle_team_sheet_upload' );
add_action( 'wp_ajax_nopriv_bespoke_upload_team_sheet', 'bespoke_handle_team_sheet_upload' );

/**
 * The finished A4 JPG from the page. Answers with a token for the basket.
 *
 * POST: nonce (bespoke_add_to_cart), sheet (the JPG).
 */
function bespoke_handle_team_sheet_upload() {
	check_ajax_referer( 'bespoke_add_to_cart', 'nonce' );
	if ( function_exists( 'bespoke_upload_rate_limited' ) && bespoke_upload_rate_limited() ) {
		wp_send_json_error( 'Too many uploads from this connection. Please wait a few minutes and try again.' );
	}
	if ( empty( $_FILES['sheet'] ) || ! empty( $_FILES['sheet']['error'] ) || empty( $_FILES['sheet']['tmp_name'] ) || ! is_uploaded_file( $_FILES['sheet']['tmp_name'] ) ) {
		wp_send_json_error( 'The team sheet didn\'t arrive.' );
	}
	$tmp  = $_FILES['sheet']['tmp_name'];
	$size = (int) filesize( $tmp );
	if ( $size <= 0 || $size > 15 * MB_IN_BYTES ) {
		wp_send_json_error( 'The team sheet file is too large.' );
	}

	// A real JPEG, the size the page makes and nothing else.
	$mime = function_exists( 'finfo_open' ) ? finfo_file( finfo_open( FILEINFO_MIME_TYPE ), $tmp ) : 'image/jpeg';
	$info = @getimagesize( $tmp );
	if ( 'image/jpeg' !== $mime || ! $info || IMAGETYPE_JPEG !== $info[2] || 2480 !== (int) $info[0] || 3508 !== (int) $info[1] ) {
		wp_send_json_error( 'The team sheet file wasn\'t right.' );
	}
	if ( function_exists( 'bespoke_upload_budget_spend' ) && ! bespoke_upload_budget_spend( $size ) ) {
		wp_send_json_error( 'Uploads are paused for today. Please contact us and we\'ll sort your order.' );
	}

	$token = wp_generate_uuid4();
	$path  = bespoke_team_sheet_pending_path( $token );
	if ( '' === $path || ! @move_uploaded_file( $tmp, $path ) ) {
		wp_send_json_error( 'Could not save your team sheet. Please try again.' );
	}
	@chmod( $path, 0644 );
	wp_send_json_success( [ 'token' => $token ] );
}

/* =========================================================================
   3. The basket line
   ========================================================================= */

/**
 * What the add-to-cart call carries for a team sheet, checked. The file
 * must exist: a basket line with no sheet behind it would be an order for
 * nothing. Null for every other product.
 *
 * @return array|null
 */
function bespoke_parse_team_sheet() {
	if ( 'team_sheet' !== sanitize_key( $_POST['bespoke_type'] ?? '' ) ) {
		return null;
	}
	$raw = isset( $_POST['bespoke_team_sheet'] ) ? (string) wp_unslash( $_POST['bespoke_team_sheet'] ) : '';
	$in  = ( '' !== $raw && strlen( $raw ) < 20000 ) ? json_decode( $raw, true ) : null;
	if ( ! is_array( $in ) ) {
		return null;
	}
	$token = (string) ( $in['token'] ?? '' );
	$path  = bespoke_team_sheet_pending_path( $token );
	if ( '' === $path || ! file_exists( $path ) ) {
		return null;
	}
	$title = [];
	foreach ( array_slice( (array) ( $in['title'] ?? [] ), 0, 3 ) as $line ) {
		$line = sanitize_text_field( (string) $line );
		if ( '' !== $line ) {
			$title[] = mb_substr( $line, 0, 60 );
		}
	}
	return [
		'token'    => $token,
		'title'    => $title,
		'keepers'  => max( 0, min( 3, (int) ( $in['keepers'] ?? 0 ) ) ),
		'outfield' => max( 0, min( 30, (int) ( $in['outfield'] ?? 0 ) ) ),
		'coaches'  => max( 0, min( 4, (int) ( $in['coaches'] ?? 0 ) ) ),
	];
}

/** Basket, checkout, thank-you page and emails: what's on the sheet. */
function bespoke_render_cart_team_sheet( $item_data, $d ) {
	$ts = $d['team_sheet'] ?? null;
	if ( ! is_array( $ts ) ) {
		return $item_data;
	}
	if ( ! empty( $ts['title'] ) ) {
		$item_data[] = [ 'name' => 'Title', 'value' => esc_html( implode( ' · ', (array) $ts['title'] ) ) ];
	}
	$parts = [];
	if ( ! empty( $ts['coaches'] ) ) {
		$parts[] = (int) $ts['coaches'] . ' ' . ( 1 === (int) $ts['coaches'] ? 'coach' : 'coaches' );
	}
	if ( ! empty( $ts['keepers'] ) ) {
		$parts[] = (int) $ts['keepers'] . ' ' . ( 1 === (int) $ts['keepers'] ? 'keeper' : 'keepers' );
	}
	$parts[]     = (int) ( $ts['outfield'] ?? 0 ) . ' ' . ( 1 === (int) ( $ts['outfield'] ?? 0 ) ? 'player' : 'players' );
	$item_data[] = [ 'name' => 'On the sheet', 'value' => esc_html( implode( ', ', $parts ) ) ];
	$item_data[] = [ 'name' => 'Format', 'value' => 'A4 JPG download' ];
	return $item_data;
}

/** The order screen: the same summary, the preview and the file itself. */
function bespoke_render_admin_team_sheet( $d, $item ) {
	echo '<div style="margin:8px 0;padding:12px 14px;border:1px solid #c3c4c7;border-left:4px solid #5DCAA5;background:#fff;">';
	echo '<strong style="display:block;margin-bottom:6px;">Team Sheet (download, nothing to make)</strong>';
	foreach ( bespoke_render_cart_team_sheet( [], $d ) as $row ) {
		echo '<div><span style="color:#646970;">' . esc_html( $row['name'] ) . ':</span> ' . wp_kses_post( $row['value'] ) . '</div>';
	}
	if ( ! empty( $d['preview_url'] ) ) {
		echo '<img src="' . esc_url( $d['preview_url'] ) . '" alt="" style="display:block;margin-top:8px;width:140px;height:auto;border:1px solid #dcdcde;">';
	}
	if ( $item instanceof WC_Order_Item_Product ) {
		$url = bespoke_team_sheet_download_url( $item );
		if ( $url ) {
			echo '<p style="margin:10px 0 0;"><a class="button" href="' . esc_url( $url ) . '">Download the team sheet (JPG)</a></p>';
		} else {
			echo '<p style="margin:10px 0 0;color:#b32d2e;">The team sheet file is missing from this order.</p>';
		}
	}
	echo '</div>';
}

/* =========================================================================
   4. Checkout: the file joins the order
   ========================================================================= */

add_action( 'woocommerce_checkout_create_order_line_item', 'bespoke_team_sheet_to_order', 20, 4 );

/**
 * Copies the sheet into the orders folder and remembers it on the line.
 * Copied rather than moved: if payment fails, the customer tries again
 * from the same basket and the line is made again from the same token.
 * The pending copy is cleared by the daily tidy.
 */
function bespoke_team_sheet_to_order( $item, $cart_item_key, $values, $order ) {
	$ts = $values['bespoke_customisation']['data']['team_sheet'] ?? null;
	if ( ! is_array( $ts ) || empty( $ts['token'] ) ) {
		return;
	}
	$from = bespoke_team_sheet_pending_path( $ts['token'] );
	$dir  = bespoke_team_sheet_dir( 'orders' );
	if ( '' === $from || '' === $dir || ! file_exists( $from ) ) {
		return;
	}
	$name = 'ts-' . gmdate( 'Ymd' ) . '-' . wp_generate_password( 32, false, false ) . '.jpg';
	if ( @copy( $from, $dir . $name ) ) {
		@chmod( $dir . $name, 0644 );
		$item->update_meta_data( '_bespoke_team_sheet', $name );
	}
}

add_filter( 'woocommerce_hidden_order_itemmeta', function ( $hidden ) {
	$hidden[] = '_bespoke_team_sheet';
	return $hidden;
} );

/* =========================================================================
   5. The download
   ========================================================================= */

/**
 * The link to an order line's team sheet, or '' if it has none.
 *
 * @param WC_Order_Item_Product $item
 * @return string
 */
function bespoke_team_sheet_download_url( $item ) {
	$name  = (string) $item->get_meta( '_bespoke_team_sheet' );
	$order = $item->get_order();
	if ( '' === $name || ! $order ) {
		return '';
	}
	return add_query_arg(
		[
			'action' => 'bespoke_team_sheet',
			'order'  => $order->get_id(),
			'item'   => $item->get_id(),
			'key'    => $order->get_order_key(),
		],
		admin_url( 'admin-post.php' )
	);
}

/** Thank-you page, My Account and the order emails: the Download button. */
add_action( 'woocommerce_order_item_meta_end', function ( $item_id, $item, $order, $plain_text = false ) {
	if ( ! $item instanceof WC_Order_Item_Product || '' === (string) $item->get_meta( '_bespoke_team_sheet' ) ) {
		return;
	}
	if ( ! $order || ! $order->is_paid() ) {
		$msg = __( 'Your team sheet will be ready to download here as soon as payment has gone through.', 'bespoke-customiser' );
		echo $plain_text ? "\n" . esc_html( $msg ) : '<p style="margin:10px 0 0;font-size:13px;">' . esc_html( $msg ) . '</p>';
		return;
	}
	$url = bespoke_team_sheet_download_url( $item );
	if ( $plain_text ) {
		echo "\n" . esc_html__( 'Download your team sheet:', 'bespoke-customiser' ) . ' ' . esc_url_raw( $url );
		return;
	}
	echo '<p style="margin:12px 0 0;"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#5DCAA5;color:#0d0d0f;font-weight:700;text-decoration:none;padding:10px 18px;border-radius:999px;">'
		. esc_html__( 'Download your team sheet (A4 JPG)', 'bespoke-customiser' ) . '</a></p>';
}, 20, 4 );

add_action( 'admin_post_bespoke_team_sheet',        'bespoke_team_sheet_download' );
add_action( 'admin_post_nopriv_bespoke_team_sheet', 'bespoke_team_sheet_download' );

/**
 * Sends the JPG. Allowed for the customer (the order key from their
 * emails / thank-you page, or logged in as the order's customer) once the
 * order is paid, and for shop staff at any time.
 */
function bespoke_team_sheet_download() {
	$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
	$item_id  = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
	$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
	$order    = $order_id ? wc_get_order( $order_id ) : null;
	$item     = $order ? $order->get_item( $item_id ) : null;
	$deny     = function ( $msg, $code = 403 ) {
		wp_die( esc_html( $msg ), esc_html__( 'Team sheet', 'bespoke-customiser' ), [ 'response' => $code, 'back_link' => true ] );
	};
	if ( ! $order || ! $item instanceof WC_Order_Item_Product ) {
		$deny( __( 'That team sheet couldn\'t be found.', 'bespoke-customiser' ), 404 );
	}

	$staff    = current_user_can( 'manage_woocommerce' );
	$is_owner = ( '' !== $key && hash_equals( (string) $order->get_order_key(), $key ) )
		|| ( get_current_user_id() && (int) $order->get_customer_id() === get_current_user_id() );
	if ( ! $staff && ! $is_owner ) {
		$deny( __( 'Please use the download link from your order email.', 'bespoke-customiser' ) );
	}
	if ( ! $staff && ! $order->is_paid() ) {
		$deny( __( 'Your team sheet will be ready to download as soon as payment has gone through.', 'bespoke-customiser' ) );
	}

	$name = basename( (string) $item->get_meta( '_bespoke_team_sheet' ) );
	$dir  = bespoke_team_sheet_dir( 'orders' );
	$path = ( '' !== $name && '' !== $dir ) ? $dir . $name : '';
	if ( '' === $path || ! preg_match( '/^ts-[0-9]{8}-[A-Za-z0-9]{32}\.jpg$/', $name ) || ! is_file( $path ) ) {
		$deny( __( 'Sorry, this team sheet file is missing. Please contact us and we\'ll send it to you.', 'bespoke-customiser' ), 404 );
	}

	// "<first title line> Team Sheet.jpg", or the order number.
	$data  = json_decode( (string) $item->get_meta( '_bespoke_customisation' ), true );
	$title = $data['data']['team_sheet']['title'][0] ?? '';
	$title = trim( preg_replace( '/[^A-Za-z0-9 &\'()-]+/', ' ', remove_accents( (string) $title ) ) );
	$file  = ( '' !== $title ? mb_substr( $title, 0, 60 ) : 'Order ' . $order->get_order_number() ) . ' Team Sheet.jpg';

	nocache_headers();
	header( 'Content-Type: image/jpeg' );
	header( 'Content-Length: ' . filesize( $path ) );
	header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $file ) . '"' );
	header( 'X-Content-Type-Options: nosniff' );
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	readfile( $path );
	exit;
}

/* =========================================================================
   6. Daily tidy: sheets made but never ordered, after 14 days
   ========================================================================= */

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'bespoke_team_sheet_tidy' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'bespoke_team_sheet_tidy' );
	}
} );

add_action( 'bespoke_team_sheet_tidy', function () {
	$dir = bespoke_team_sheet_dir( 'pending' );
	if ( '' === $dir ) {
		return;
	}
	$cut = time() - 14 * DAY_IN_SECONDS;
	foreach ( (array) glob( $dir . 'ts-*.jpg' ) as $f ) {
		if ( is_file( $f ) && filemtime( $f ) < $cut ) {
			@unlink( $f );
		}
	}
} );
