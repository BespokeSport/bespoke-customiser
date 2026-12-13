<?php
/**
 * BEspoke Sport — a pop-up notice on the boot stickers product page only.
 *
 * Made for Christmas 2026 (Nick, 13 Dec 2026): boot stickers were in such
 * demand that Monday 14 December was the last day to order them for
 * delivery before Christmas. Every other product page is left alone.
 *
 * Settings: WooCommerce → Settings → Shipping → Boot sticker notice.
 *  - Show it: Off; Only me (testing): shop managers and admins only; On.
 *  - Stop showing it after: a date. From the day after, it is gone even if
 *    the switch is left on (a cached page that still holds it checks the
 *    date in the visitor's browser too).
 *  - The heading and the message, so it can be reused (Easter, holidays).
 *
 * It shows once per visit (closing it keeps it closed until the browser is
 * closed); changing the wording shows it again. The words are in the page's
 * HTML, so TranslatePress translates them like any other text.
 *
 * Switching it Off: page caching may keep serving it for a while, so purge
 * the cache (SiteGround → Speed Optimizer → Purge cache) after saving.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-boot-notice.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** The wording it starts with. */
function bespoke_boot_notice_defaults() {
	return [
		'title'   => __( 'Last orders for Christmas', 'bespoke-customiser' ),
		'message' => __( 'Due to high demand, Monday 14 December is the last day to order boot stickers for delivery before Christmas. If you order after that, we may not be able to get them to you in time.', 'bespoke-customiser' ),
		'until'   => '2026-12-25',
	];
}

/** Is the notice on for whoever is looking, today? */
function bespoke_boot_notice_on() {
	$mode = (string) get_option( 'bespoke_boot_notice_mode', 'on' );
	if ( 'on' !== $mode && ! ( 'test' === $mode && current_user_can( 'manage_woocommerce' ) ) ) {
		return false;
	}
	$until = bespoke_boot_notice_until();
	return '' === $until || wp_date( 'Y-m-d' ) <= $until;
}

/** The last day it shows (Y-m-d), or '' for no end. */
function bespoke_boot_notice_until() {
	$raw = get_option( 'bespoke_boot_notice_until', null );
	$raw = ( null === $raw || false === $raw ) ? bespoke_boot_notice_defaults()['until'] : trim( (string) $raw );
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '';
}

/** Is this page the boot stickers product (or a type that behaves like it)? */
function bespoke_boot_notice_is_boot_page() {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return false;
	}
	$type = sanitize_key( (string) get_post_meta( get_queried_object_id(), '_bespoke_product_type', true ) );
	if ( 'boot_stickers' === $type ) {
		return true;
	}
	return function_exists( 'bespoke_inherit_product_type' ) && 'boot_stickers' === bespoke_inherit_product_type( $type );
}

add_action( 'wp_footer', function () {
	if ( ! bespoke_boot_notice_is_boot_page() || ! bespoke_boot_notice_on() ) {
		return;
	}
	$d       = bespoke_boot_notice_defaults();
	$title   = trim( (string) get_option( 'bespoke_boot_notice_title', '' ) );
	$message = trim( (string) get_option( 'bespoke_boot_notice_message', '' ) );
	$title   = '' !== $title ? $title : $d['title'];
	$message = '' !== $message ? $message : $d['message'];
	// A new message shows again to people who closed the old one.
	$key   = 'bespokeBootNotice-' . substr( md5( $title . '|' . $message ), 0, 10 );
	$until = bespoke_boot_notice_until();
	?>
	<div id="bespoke-boot-notice" class="bespoke-boot-notice" hidden data-key="<?php echo esc_attr( $key ); ?>" data-until="<?php echo esc_attr( $until ); ?>">
		<div class="bespoke-boot-notice__backdrop" data-close></div>
		<div class="bespoke-boot-notice__card" role="dialog" aria-modal="true" aria-labelledby="bespoke-boot-notice-title" aria-describedby="bespoke-boot-notice-text">
			<button type="button" class="bespoke-boot-notice__x" data-close aria-label="<?php esc_attr_e( 'Close', 'bespoke-customiser' ); ?>">&times;</button>
			<h2 id="bespoke-boot-notice-title" class="bespoke-boot-notice__title"><?php echo esc_html( $title ); ?></h2>
			<div id="bespoke-boot-notice-text" class="bespoke-boot-notice__text"><?php echo wp_kses_post( wpautop( $message ) ); ?></div>
			<button type="button" class="bespoke-boot-notice__ok" data-close><?php esc_html_e( 'OK, got it', 'bespoke-customiser' ); ?></button>
		</div>
	</div>
	<style>
		.bespoke-boot-notice{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:20px;}
		.bespoke-boot-notice[hidden]{display:none !important;}
		.bespoke-boot-notice__backdrop{position:absolute;inset:0;background:rgba(0,0,0,.72);}
		.bespoke-boot-notice__card{position:relative;max-width:440px;width:100%;background:#0E0E10;color:#F5F5F0;border:1px solid #5DCAA5;border-radius:14px;padding:30px 26px 24px;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.6);}
		.bespoke-boot-notice__title{font-family:'Anton',Impact,sans-serif;font-weight:400;font-size:30px;line-height:1.1;letter-spacing:.02em;text-transform:uppercase;color:#5DCAA5;margin:0 0 14px;}
		.bespoke-boot-notice__text{font-size:16px;line-height:1.55;color:#F5F5F0;}
		.bespoke-boot-notice__text p{margin:0 0 12px;color:inherit;}
		.bespoke-boot-notice__ok{margin-top:10px;min-width:160px;padding:13px 26px;border:0;border-radius:999px;background:#5DCAA5;color:#0E0E10;font-weight:700;font-size:15px;letter-spacing:.04em;text-transform:uppercase;cursor:pointer;}
		.bespoke-boot-notice__ok:hover,.bespoke-boot-notice__ok:focus-visible{background:#7DDCBB;outline:2px solid #F5F5F0;outline-offset:2px;}
		.bespoke-boot-notice__x{position:absolute;top:8px;right:10px;width:36px;height:36px;padding:0;border:0;background:none;color:#F5F5F0;font-size:28px;line-height:36px;cursor:pointer;opacity:.75;}
		.bespoke-boot-notice__x:hover,.bespoke-boot-notice__x:focus-visible{opacity:1;color:#5DCAA5;background:none;}
	</style>
	<script>
	(function () {
		var box = document.getElementById('bespoke-boot-notice');
		if (!box) return;
		var key = box.getAttribute('data-key');
		var until = box.getAttribute('data-until');
		// A cached copy of the page can outlive the end date: check it here too.
		if (until) {
			var n = new Date();
			var today = n.getFullYear() + '-' + ('0' + (n.getMonth() + 1)).slice(-2) + '-' + ('0' + n.getDate()).slice(-2);
			if (today > until) return;
		}
		try { if (sessionStorage.getItem(key)) return; } catch (e) {}
		var before = null;
		function close() {
			box.hidden = true;
			try { sessionStorage.setItem(key, '1'); } catch (e) {}
			document.removeEventListener('keydown', onKey);
			if (before && before.focus) before.focus();
		}
		function onKey(e) { if (e.key === 'Escape' || e.key === 'Esc') close(); }
		var closers = box.querySelectorAll('[data-close]');
		for (var i = 0; i < closers.length; i++) closers[i].addEventListener('click', close);
		before = document.activeElement;
		box.hidden = false;
		document.addEventListener('keydown', onKey);
		var ok = box.querySelector('.bespoke-boot-notice__ok');
		if (ok) ok.focus();
	})();
	</script>
	<?php
}, 50 );

/* Settings: WooCommerce → Settings → Shipping → Boot sticker notice. */
add_filter( 'woocommerce_get_sections_shipping', function ( $sections ) {
	$sections['bespoke_boot_notice'] = __( 'Boot sticker notice', 'bespoke-customiser' );
	return $sections;
} );

add_filter( 'woocommerce_get_settings_shipping', function ( $settings, $section ) {
	if ( 'bespoke_boot_notice' !== $section ) {
		return $settings;
	}
	$d = bespoke_boot_notice_defaults();
	return [
		[
			'id'    => 'bespoke_boot_notice',
			'type'  => 'title',
			'title' => __( 'Boot sticker notice', 'bespoke-customiser' ),
			'desc'  => __( 'A pop-up on the boot stickers product page only, shown once per visit. After switching it off, purge the cache (SiteGround → Speed Optimizer → Purge cache) so visitors stop seeing it straight away.', 'bespoke-customiser' ),
		],
		[
			'id'      => 'bespoke_boot_notice_mode',
			'type'    => 'select',
			'title'   => __( 'Show it', 'bespoke-customiser' ),
			'default' => 'on',
			'options' => [
				'off'  => __( 'Off', 'bespoke-customiser' ),
				'test' => __( 'Only me (testing): shop managers and admins only', 'bespoke-customiser' ),
				'on'   => __( 'On: everyone', 'bespoke-customiser' ),
			],
		],
		[
			'id'      => 'bespoke_boot_notice_until',
			'type'    => 'date',
			'title'   => __( 'Stop showing it after', 'bespoke-customiser' ),
			'desc'    => __( 'It disappears by itself from the next day, even if left on. Leave empty for no end date.', 'bespoke-customiser' ),
			'default' => $d['until'],
		],
		[
			'id'          => 'bespoke_boot_notice_title',
			'type'        => 'text',
			'title'       => __( 'Heading', 'bespoke-customiser' ),
			'placeholder' => $d['title'],
			'desc'        => __( 'Leave empty to use the wording shown.', 'bespoke-customiser' ),
			'css'         => 'min-width:420px;',
		],
		[
			'id'          => 'bespoke_boot_notice_message',
			'type'        => 'textarea',
			'title'       => __( 'Message', 'bespoke-customiser' ),
			'placeholder' => $d['message'],
			'desc'        => __( 'Leave empty to use the wording shown.', 'bespoke-customiser' ),
			'css'         => 'min-width:420px;height:110px;',
		],
		[ 'id' => 'bespoke_boot_notice', 'type' => 'sectionend' ],
	];
}, 10, 2 );
