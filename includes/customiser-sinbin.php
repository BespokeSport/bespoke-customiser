<?php
/**
 * BEspoke Sport – SIN:Bin advert section
 *
 * A dark section advertising the free SIN:Bin fines app, with a phone on the
 * right that turns gently as the visitor scrolls. Added 1.5.49 (21 Dec 2026).
 *
 * Where it shows:
 *   - Home page: automatically, in place of the old "Proud sponsor of
 *     grassroots football" heading (Elementor section 55a3be5). The club
 *     badges row under it (1f26883) is no longer printed. Nick no longer
 *     sponsors those clubs. Both sections are still saved in Elementor, so
 *     they come back if this file is removed or the filter below returns false:
 *         add_filter( 'bespoke_sinbin_on_home', '__return_false' );
 *   - Anywhere else: the [bespoke_sinbin] shortcode.
 *
 * The phone frames are pre-rendered (Nick's Cinema 4D render, 61 frames,
 * frame 30 = front-on), the same approach as [bespoke_hero_world]:
 *     assets/sinbin-phone/d/00.avif … 60.avif   680 × 1420, computers
 *     assets/sinbin-phone/m/00.avif … 60.avif   500 × 1044, phones
 * The look lives in assets/bespoke-sinbin.css, the turning in
 * assets/bespoke-sinbin.js.
 *
 * Wording: Nick asked (21 Dec 2026) for no "adults" / 18+ line. It made the
 * app read as adult content.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-sinbin.php
 * Included by:   bespoke-customiser.php
 */

defined( 'ABSPATH' ) || exit;

define( 'BESPOKE_SINBIN_FRAMES', 61 );
define( 'BESPOKE_SINBIN_APPLE', 'https://apps.apple.com/app/id6827725121' );
define( 'BESPOKE_SINBIN_GOOGLE', 'https://play.google.com/store/apps/details?id=uk.bespokesport.sinbin' );

/** Elementor ids of the old sponsor heading and the club badges row under it. */
function bespoke_sinbin_sponsor_ids() {
    return [ 'heading' => '55a3be5', 'badges' => '1f26883' ];
}

/** Should the home page swap the sponsor strip for SIN:Bin? */
function bespoke_sinbin_on_home() {
    return ! is_admin() && is_front_page() && apply_filters( 'bespoke_sinbin_on_home', true );
}

/** The section's HTML. */
function bespoke_sinbin_section_html() {
    $base   = BESPOKE_PLUGIN_URL . 'assets/sinbin-phone';
    $ver    = (string) ( @filemtime( BESPOKE_PLUGIN_DIR . 'assets/sinbin-phone/d/30.avif' ) ?: BESPOKE_VERSION );
    $poster = $base . '/d/30.avif?v=' . rawurlencode( $ver );
    $more   = home_url( '/football-fines-app/' );

    $apple  = '<svg viewBox="0 0 384 512" aria-hidden="true"><path d="M318.7 268.7c-.2-36.7 16.4-64.4 50-84.8-18.8-26.9-47.2-41.7-84.7-44.6-35.5-2.8-74.3 20.7-88.5 20.7-15 0-49.4-19.7-76.4-19.7C63.3 141.2 4 184.8 4 273.5q0 39.3 14.4 81.2c12.8 36.7 59 126.7 107.2 125.2 25.2-.6 43-17.9 75.8-17.9 31.8 0 48.3 17.9 76.4 17.9 48.6-.7 90.4-82.5 102.6-119.3-65.2-30.7-61.7-90-61.7-91.9zm-56.6-164.2c27.3-32.4 24.8-61.9 24-72.5-24.1 1.4-52 16.4-67.9 34.9-17.5 19.8-27.8 44.3-25.6 71.9 26.1 2 49.9-11.4 69.5-34.3z"/></svg>';
    $google = '<svg viewBox="0 0 512 512" aria-hidden="true"><path d="M325.3 234.3L104.6 13l280.8 161.2-60.1 60.1zM47 0C34 6.8 25.3 19.2 25.3 35.3v441.3c0 16.1 8.7 28.5 21.7 35.3l256.6-256L47 0zm425.2 225.6l-58.9-34.1-65.7 64.5 65.7 64.5 60.1-34.1c18-14.3 18-46.5-1.2-60.8zM104.6 499l280.8-161.2-60.1-60.1L104.6 499z"/></svg>';

    ob_start();
    ?>
<section class="bsb" aria-label="SIN:Bin, the free club fines app by BEspoke" data-bsb="<?php echo esc_url( $base ); ?>" data-v="<?php echo esc_attr( $ver ); ?>" data-frames="<?php echo (int) BESPOKE_SINBIN_FRAMES; ?>">
  <div class="bsb__glow" aria-hidden="true"></div>
  <div class="bsb__in">
    <div class="bsb__text">
      <?php /* Brand names: never translated. */ ?>
      <p class="bsb__lockup" data-no-translation><span class="bsb__name">SIN<span class="bsb__colon">:</span>BIN</span><span class="bsb__by">By BE:spoke</span></p>
      <?php /* translation-block: TranslatePress treats the headline as one sentence, as in the hero. */ ?>
      <h2 class="bsb__head translation-block">Club fines.<br><em>Proper</em> banter.</h2>
      <p class="bsb__line">Fine your mates. Fill the end-of-season pot.</p>
      <div class="bsb__btns">
        <a class="bsb__btn" href="<?php echo esc_url( BESPOKE_SINBIN_APPLE ); ?>" target="_blank" rel="noopener"><?php echo $apple; // phpcs:ignore -- fixed SVG ?><span data-no-translation>App Store</span></a>
        <a class="bsb__btn" href="<?php echo esc_url( BESPOKE_SINBIN_GOOGLE ); ?>" target="_blank" rel="noopener"><?php echo $google; // phpcs:ignore -- fixed SVG ?><span data-no-translation>Google Play</span></a>
      </div>
      <p class="bsb__small translation-block">Free to download. <a class="bsb__more" href="<?php echo esc_url( $more ); ?>">See how it works</a></p>
    </div>
    <div class="bsb__phone"><img src="<?php echo esc_url( $poster ); ?>" width="680" height="1420" loading="lazy" decoding="async" alt="The SIN:Bin app on a phone, showing the end-of-season pot and the Table of Sin"><canvas aria-hidden="true"></canvas></div>
  </div>
</section>
    <?php
    return ob_get_clean();
}

/** Style and script. Script in the footer: the section is already on the page by then. */
function bespoke_sinbin_enqueue() {
    wp_enqueue_style( 'bespoke-sinbin', BESPOKE_PLUGIN_URL . 'assets/bespoke-sinbin.css', [],
        @filemtime( BESPOKE_PLUGIN_DIR . 'assets/bespoke-sinbin.css' ) ?: BESPOKE_VERSION );
    wp_enqueue_script( 'bespoke-sinbin', BESPOKE_PLUGIN_URL . 'assets/bespoke-sinbin.js', [],
        @filemtime( BESPOKE_PLUGIN_DIR . 'assets/bespoke-sinbin.js' ) ?: BESPOKE_VERSION, true );
}

add_action( 'wp_enqueue_scripts', function () {
    if ( bespoke_sinbin_on_home() ) {
        bespoke_sinbin_enqueue();
    }
} );

add_shortcode( 'bespoke_sinbin', function () {
    bespoke_sinbin_enqueue(); // late enqueue: WordPress prints it in the footer
    return bespoke_sinbin_section_html();
} );

/**
 * Home page swap. Elementor asks this filter, section by section, whether to
 * print it. For the sponsor heading we print SIN:Bin in its place and say no;
 * for the badges row we just say no.
 */
add_filter( 'elementor/frontend/section/should_render', 'bespoke_sinbin_swap_sponsor', 10, 2 );
function bespoke_sinbin_swap_sponsor( $should_render, $element ) {
    if ( ! is_object( $element ) || ! method_exists( $element, 'get_id' ) || ! bespoke_sinbin_on_home() ) {
        return $should_render;
    }
    $ids = bespoke_sinbin_sponsor_ids();
    $id  = (string) $element->get_id();
    if ( $id === $ids['heading'] ) {
        /* No "only once" guard: another plugin can render the page content
           early (to build a description, say) and throw it away. A guard would
           spend itself there and leave the real page without the section. */
        echo bespoke_sinbin_section_html(); // phpcs:ignore -- escaped inside
        return false;
    }
    if ( $id === $ids['badges'] ) {
        return false;
    }
    return $should_render;
}

/**
 * Belt and braces: if Elementor ever prints those two sections anyway (a cache,
 * or a future Elementor change to the filter above), hide them on the home page.
 */
add_action( 'wp_head', function () {
    if ( ! bespoke_sinbin_on_home() ) {
        return;
    }
    $ids = bespoke_sinbin_sponsor_ids();
    echo '<style id="bespoke-sinbin-hide-sponsors">.elementor-element-' . esc_attr( $ids['heading'] ) . ',.elementor-element-' . esc_attr( $ids['badges'] ) . '{display:none!important}</style>' . "\n";
}, 20 );
