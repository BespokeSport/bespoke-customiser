<?php
/**
 * BEspoke Sport — Facebook tracking waits for cookie consent
 *
 * Facebook for WooCommerce set its _fbp cookie from the server on every
 * first page view, and sent server-side (Conversions API) events for every
 * visitor, before the cookie banner (Complianz, opt-in, UK) had been
 * answered. That's a marketing cookie without consent (PECR), and
 * SiteGround won't cache a page that sets a cookie, so every visitor's first
 * page was built fresh instead of served from the cache (found 29 Oct 2026).
 *
 * The plugin has its own switch for this, the `facebook_signals_held`
 * filter: while held it sets no cookies and sends nothing to Meta. Hold
 * until the visitor has allowed marketing cookies in Complianz (cookie
 * cmplz_marketing = allow); from their next page on, tracking runs as
 * before. The browser pixel itself is already held back by Complianz.
 *
 * Facebook for WooCommerce builds its tracker on `init`, after this file is
 * loaded on `plugins_loaded`, so the filter is in place in time.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-consent.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** Has this visitor allowed marketing cookies in the Complianz banner? */
function bespoke_has_marketing_consent() {
	return isset( $_COOKIE['cmplz_marketing'] ) && 'allow' === $_COOKIE['cmplz_marketing'];
}

add_filter( 'facebook_signals_held', function ( $held ) {
	return $held || ! bespoke_has_marketing_consent();
} );
