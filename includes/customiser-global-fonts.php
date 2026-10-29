<?php
/**
 * BEspoke Sport — Global brand fonts, served from this site
 *
 * Declares the plugin's three web fonts on every front-end page — Anton
 * (headlines), Inter (body) and JetBrains Mono (small labels) — from the
 * plugin's own assets/fonts/ folder.
 *
 * Why our own copies (29 Oct 2026): fetching them from Google Fonts handed
 * every visitor's IP address to Google, which UK/EU privacy law treats as
 * personal data shared without consent (security review). The files are
 * the ones Google serves — Latin and Latin Extended, so French, German,
 * Spanish and other European accents are covered for translation — and the
 * unicode-range means the extended file only downloads on pages that need
 * it. Inter and JetBrains Mono are variable fonts: one file per range
 * covers every weight. All three are SIL Open Font Licence (assets/fonts/
 * README.txt).
 *
 * Why the plugin declares Anton at all, rather than leaving it to
 * Elementor: Elementor's font loader is deferred, and on slow first visits
 * the headline could lock to the fallback font. Declaring it at the top of
 * <head>, with the Latin file preloaded, keeps it among the page's earliest
 * requests; font-display: swap shows the fallback only while it loads.
 *
 * Printed inline, with full addresses, rather than as a .css file:
 * SiteGround Optimizer may combine stylesheets into one file elsewhere, and
 * relative font addresses inside a moved stylesheet would break.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-global-fonts.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;

/** family, weight(s), file in assets/fonts/, unicode-range — as Google serves them. */
function bespoke_brand_font_faces() {
    $latin     = 'U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD';
    $latin_ext = 'U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C4, U+2113, U+2C60-2C7F, U+A720-A7FF';
    return [
        [ 'Anton',          '400',     'anton-latin-ext.woff2',          $latin_ext ],
        [ 'Anton',          '400',     'anton-latin.woff2',              $latin ],
        [ 'Inter',          '400 800', 'inter-latin-ext.woff2',          $latin_ext ],
        [ 'Inter',          '400 800', 'inter-latin.woff2',              $latin ],
        [ 'JetBrains Mono', '400 500', 'jetbrains-mono-latin-ext.woff2', $latin_ext ],
        [ 'JetBrains Mono', '400 500', 'jetbrains-mono-latin.woff2',     $latin ],
    ];
}

/**
 * Priority 1 = as early in <head> as possible: preload the Latin Anton
 * (every page's headline), then the @font-face rules.
 */
add_action( 'wp_head', 'bespoke_global_fonts_print', 1 );

function bespoke_global_fonts_print() {
    if ( is_admin() || ! defined( 'BESPOKE_PLUGIN_URL' ) ) {
        return;
    }
    $base = BESPOKE_PLUGIN_URL . 'assets/fonts/';
    echo '<link rel="preload" href="' . esc_url( $base . 'anton-latin.woff2' ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
    $css = '';
    foreach ( bespoke_brand_font_faces() as $f ) {
        $css .= "@font-face{font-family:'{$f[0]}';font-style:normal;font-weight:{$f[1]};font-display:swap;"
            . 'src:url(' . esc_url( $base . $f[2] ) . ") format('woff2');unicode-range:{$f[3]};}\n";
    }
    echo '<style id="bespoke-brand-fonts">' . "\n" . $css . '</style>' . "\n";
}


/**
 * Global brand styles (mobile nav dropdown, etc.) — loaded site-wide,
 * not just on product pages. Cache-busted from the file's mtime.
 */
add_action( 'wp_enqueue_scripts', 'bespoke_global_fonts_enqueue', 1 );

function bespoke_global_fonts_enqueue() {
    if ( is_admin() || ! defined( 'BESPOKE_PLUGIN_URL' ) || ! defined( 'BESPOKE_PLUGIN_DIR' ) ) {
        return;
    }
    $global_css = BESPOKE_PLUGIN_DIR . 'assets/bespoke-global.css';
    wp_enqueue_style(
        'bespoke-global',
        BESPOKE_PLUGIN_URL . 'assets/bespoke-global.css',
        [],
        file_exists( $global_css ) ? filemtime( $global_css ) : '1.0'
    );
}
