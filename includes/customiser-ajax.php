<?php
/**
 * BEspoke Sport – Customiser AJAX Handlers
 *
 * Handles two requests fired by the customiser frontend:
 *   1. bespoke_upload_badge  – saves the club badge image to the WP media library
 *   2. bespoke_add_to_cart   – validates the design spec and adds the product to the WooCommerce cart
 *
 * Both actions work for logged-in AND guest (nopriv) users so that
 * customers don't need an account to place a bespoke order.
 *
 * File location: /wp-content/plugins/bespoke-sport/includes/customiser-ajax.php
 * This file is included by the main plugin bootstrap (bespoke-sport.php).
 */

defined( 'ABSPATH' ) || exit;


/* =========================================================================
   HELPERS
   ========================================================================= */

/**
 * Read the per-layer pattern colours sent by the frontend.
 *
 * The customiser posts:
 *   bespoke_colour_pat_count = N  (how many pattern layers)
 *   bespoke_colour_pat_0     = #rrggbb  (layer 1)
 *   bespoke_colour_pat_1     = #rrggbb  (layer 2)
 *   ...
 *
 * Returns a numerically-indexed array of sanitised hex colours.
 * Falls back to [ bespoke_colour_pat ] (the legacy single value) if no
 * count was sent — so older browsers / cached pages still work.
 *
 * @return array<int,string>
 */
function bespoke_collect_pattern_colours() {

    $count = isset( $_POST['bespoke_colour_pat_count'] )
        ? intval( $_POST['bespoke_colour_pat_count'] )
        : 0;

    // Legacy fallback — no count field means an older customiser build.
    if ( $count < 1 ) {
        $legacy = sanitize_hex_color( $_POST['bespoke_colour_pat'] ?? '' );
        return $legacy ? [ $legacy ] : [];
    }

    // Cap at a sane upper bound to defend against malicious clients.
    $count = min( $count, 12 );

    $out = [];
    for ( $i = 0; $i < $count; $i++ ) {
        $val = sanitize_hex_color( $_POST[ 'bespoke_colour_pat_' . $i ] ?? '' );
        if ( $val ) {
            $out[ $i ] = $val;
        }
    }

    return $out;
}

/**
 * Read a single gradient from POST.
 *
 * Expects two fields:
 *   bespoke_gradient_{prefix}_from = '#rrggbb'
 *   bespoke_gradient_{prefix}_to   = '#rrggbb'
 *
 * Returns [ 'from' => '#xxx', 'to' => '#xxx' ] when both are valid hex,
 * or null when either is missing / invalid (= solid mode for that zone).
 *
 * @param string $prefix Field-name suffix, e.g. 'bg' or 'pat_0'.
 * @return array{from:string,to:string}|null
 */
function bespoke_read_gradient( $prefix ) {
    $from_raw = $_POST[ 'bespoke_gradient_' . $prefix . '_from' ] ?? '';
    $to_raw   = $_POST[ 'bespoke_gradient_' . $prefix . '_to'   ] ?? '';
    $from = sanitize_hex_color( wp_unslash( $from_raw ) );
    $to   = sanitize_hex_color( wp_unslash( $to_raw ) );
    if ( $from && $to ) {
        return [ 'from' => $from, 'to' => $to ];
    }
    return null;
}

/**
 * Read per-pattern-layer gradients, indexed numerically. Uses the same
 * pattern count as bespoke_collect_pattern_colours() so indices line up.
 * Trims trailing nulls so storage stays compact.
 *
 * @return array<int, array{from:string,to:string}|null>
 */
function bespoke_collect_pattern_gradients() {
    $count = isset( $_POST['bespoke_colour_pat_count'] )
        ? intval( $_POST['bespoke_colour_pat_count'] )
        : 0;
    $count = min( max( 0, $count ), 12 );

    $out = [];
    for ( $i = 0; $i < $count; $i++ ) {
        $out[ $i ] = bespoke_read_gradient( 'pat_' . $i );
    }
    // Drop trailing nulls so [null, null, {...}] stays full but
    // [{...}, null, null] becomes [{...}].
    while ( count( $out ) > 0 && $out[ count( $out ) - 1 ] === null ) {
        array_pop( $out );
    }
    return $out;
}


/* =========================================================================
   SECURITY HELPERS
   Stored-XSS and origin-spoofing protection used by every upload + cart
   handler below. Centralised so a future endpoint can't bypass them.
   ========================================================================= */

/**
 * Make an SVG safe to store and serve from this site, or return '' when it
 * can't be.
 *
 * It KEEPS ONLY WHAT IS KNOWN TO BE SAFE (an allow-list) rather than
 * removing what is known to be dangerous. The block-list this replaced let
 * script through five ways (security review, 27 Oct 2026): a namespaced
 * xlink:href that removeAttribute() never removed, a tab hidden inside
 * "javascript:", <set>/<animate> rewriting a link, an <?xml-stylesheet?>
 * instruction, and an HTML page wrapped round an <svg>. Anonymous visitors
 * upload here (badges, previews), and an SVG opened from the order screen
 * runs in the site's own origin, so this has to hold against a hostile file.
 *
 *   - the document must be an <svg>; no DOCTYPE, so no external entities
 *   - elements: drawing, text, gradients, clipping, masks, patterns, filters
 *     and styles — nothing that runs script, links, animates or embeds
 *     another document
 *   - attributes: any name except event handlers, in no namespace or the
 *     xlink one; links may only point inside the file (#id), at an embedded
 *     picture or font (data:), or at this site's own uploads
 *   - CSS (style attributes and <style>): no @import, url() as for links
 *   - comments and processing instructions dropped
 *
 * @param string $svg Raw SVG markup.
 * @return string     Safe SVG markup, or '' if it can't be made safe.
 */
function bespoke_sanitise_svg( $svg ) {
    if ( ! is_string( $svg ) || $svg === '' ) return '';
    // Block DOCTYPE / external entities entirely — easier than trying to
    // parse them safely.
    if ( stripos( $svg, '<!DOCTYPE' ) !== false || stripos( $svg, '<!ENTITY' ) !== false ) {
        return '';
    }
    libxml_use_internal_errors( true );
    $doc    = new DOMDocument();
    $loaded = $doc->loadXML( $svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
    libxml_clear_errors();
    libxml_use_internal_errors( false );
    if ( ! $loaded || ! $doc->documentElement ) return '';

    $svg_ns   = 'http://www.w3.org/2000/svg';
    $xlink_ns = 'http://www.w3.org/1999/xlink';
    $root     = $doc->documentElement;
    if ( strtolower( $root->localName ) !== 'svg' || ! in_array( (string) $root->namespaceURI, [ '', $svg_ns ], true ) ) {
        return ''; // an HTML page (or anything else) with an <svg> somewhere inside
    }

    static $allowed = null;
    if ( $allowed === null ) {
        $allowed = array_flip( [
            'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'style',
            'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
            'text', 'tspan', 'textpath', 'image',
            'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'marker',
            'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite',
            'feconvolvematrix', 'fediffuselighting', 'fedisplacementmap', 'fedistantlight',
            'fedropshadow', 'feflood', 'fefunca', 'fefuncb', 'fefuncg', 'fefuncr',
            'fegaussianblur', 'femerge', 'femergenode', 'femorphology', 'feoffset',
            'fepointlight', 'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence',
        ] );
    }

    $xpath = new DOMXPath( $doc );

    // Comments, and processing instructions (an xml-stylesheet one runs XSLT).
    foreach ( iterator_to_array( $xpath->query( '//comment() | //processing-instruction()' ) ) as $n ) {
        if ( $n->parentNode ) $n->parentNode->removeChild( $n );
    }

    // Elements not on the list go, with everything inside them.
    foreach ( iterator_to_array( $xpath->query( '//*' ) ) as $el ) {
        $ns_ok = in_array( (string) $el->namespaceURI, [ '', $svg_ns ], true );
        if ( ( ! $ns_ok || ! isset( $allowed[ strtolower( $el->localName ) ] ) ) && $el->parentNode ) {
            $el->parentNode->removeChild( $el );
        }
    }

    foreach ( iterator_to_array( $xpath->query( '//*' ) ) as $el ) {
        foreach ( iterator_to_array( $el->attributes, false ) as $attr ) {
            $ns    = (string) $attr->namespaceURI;
            $local = strtolower( $attr->localName );
            $value = (string) $attr->value;
            $flat  = bespoke_svg_flatten( $value );
            $drop  = ! in_array( $ns, [ '', $xlink_ns ], true )            // xml:base, other namespaces' event handlers
                || strpos( $local, 'on' ) === 0                             // event handlers
                || in_array( $local, [ 'src', 'action', 'formaction' ], true )
                || preg_match( '/(java|vb)script:|data:text\/html/', $flat )
                || ( $local === 'href' && ! bespoke_svg_url_ok( $value ) );
            if ( ! $drop && $local === 'style' ) {
                $attr->value = bespoke_svg_clean_css( $value );
            } elseif ( ! $drop && strpos( $flat, 'url(' ) !== false && bespoke_svg_clean_css( $value ) !== $value ) {
                $drop = true; // fill="url(…)" and friends pointing off-site
            }
            if ( $drop ) {
                $el->removeAttributeNode( $attr );
            }
        }
        if ( strtolower( $el->localName ) === 'style' ) {
            $el->textContent = bespoke_svg_clean_css( $el->textContent );
        }
    }

    return $doc->saveXML() ?: '';
}

/**
 * A value as a browser reads a URL scheme: lower case, with the tabs,
 * newlines and spaces it ignores taken out ("java	script:" is javascript:).
 */
function bespoke_svg_flatten( $value ) {
    return strtolower( preg_replace( '/[\x00-\x20]+/', '', html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
}

/** May an SVG link or url() point here? Only inside the file, at embedded data, or at this site's uploads. */
function bespoke_svg_url_ok( $url ) {
    $flat = bespoke_svg_flatten( trim( (string) $url, " \t\n\r\"'" ) );
    if ( $flat === '' || $flat[0] === '#' ) return true;
    if ( preg_match( '#^data:(image/(png|jpe?g|gif|webp)|font/|application/(font|x-font))#', $flat ) ) return true;
    return bespoke_is_local_upload_url( trim( (string) $url, " \t\n\r\"'" ) );
}

/** CSS with @import removed and every url() that isn't allowed replaced with none. */
function bespoke_svg_clean_css( $css ) {
    $css = preg_replace( '/@import\b[^;]*;?/i', '', (string) $css );
    $css = preg_replace( '/expression\s*\(|-moz-binding|behavior\s*:/i', '', $css );
    return preg_replace_callback( '/url\(\s*([^)]*)\)/i', function ( $m ) {
        return bespoke_svg_url_ok( $m[1] ) ? $m[0] : 'none';
    }, $css );
}

/**
 * True when $url points inside the WP uploads directory of this site.
 * Used to gate any URL coming from a customer's cart blob — preview
 * thumbnails, badge URLs etc. — before storing or rendering, so an
 * attacker can't smuggle an external phishing / SSRF URL into the
 * admin order screen.
 */
function bespoke_is_local_upload_url( $url ) {
    $url = (string) $url;
    if ( $url === '' ) return false;
    $u = esc_url_raw( $url );
    if ( ! $u ) return false;
    $base = wp_upload_dir();
    if ( empty( $base['baseurl'] ) ) return false;
    return strpos( $u, $base['baseurl'] ) === 0;
}


/**
 * Rate-limit the two anonymous upload endpoints.
 *
 * Both cap a SINGLE file at 5 MB, but nothing stopped the same caller posting
 * one every second. On a shared SiteGround plan a full disk takes the whole
 * shop down, so a cap on one file was only ever half the control.
 *
 * -- Why this is deliberately generous --------------------------------------
 * Blocking a real customer mid-purchase is far worse than the disk risk it
 * prevents. A genuine order posts two uploads (badge + preview); somebody
 * kitting out a squad may place several in a row, and a whole club can sit
 * behind one office or school address. 60 per 10 minutes is therefore well
 * above anything a person does, and still caps one address at 300 MB.
 *
 * -- Why it can switch itself off -------------------------------------------
 * This site sits behind an nginx proxy. If PHP only ever sees the proxy
 * address then every visitor shares ONE bucket, and the 61st upload of the
 * day would turn away a paying customer. So when no distinct per-visitor
 * address can be established this does nothing at all, which is exactly the
 * behaviour that shipped before and is safe. The forwarded header is
 * spoofable, but a limiter an attacker can sidestep still beats one that
 * blocks real orders.
 *
 * @return bool True if this caller has had enough for now.
 */
function bespoke_upload_rate_limited() {

    $ip = bespoke_upload_client_ip();
    if ( $ip === '' ) {
        return false; // Cannot tell visitors apart - see above. Never block.
    }

    $key   = 'bespoke_ul_' . md5( $ip );
    $count = (int) get_transient( $key );

    if ( $count >= 60 ) {
        return true;
    }

    // set_transient() restarts the 10-minute window on every call, so a steady
    // trickle never expires the counter. That is intended: the window is meant
    // to close only once the caller stops.
    set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
    return false;
}

/**
 * A ceiling on what anonymous uploads may add to the disk in a day, across
 * every visitor. The per-address limit above can't tell visitors apart
 * behind some proxies, and a full disk takes the whole shop down (security
 * review, 27 Oct 2026). A badge is typically well under 1 MB and a preview
 * smaller still, so 1 GB a day is only ever met by a flood.
 *
 * @param int $bytes Size of the upload about to be stored.
 * @return bool False once today's allowance is used up.
 */
function bespoke_upload_budget_spend( $bytes ) {
    $key  = 'bespoke_ul_bytes_' . gmdate( 'Ymd' );
    $used = (int) get_transient( $key );
    if ( $used + (int) $bytes > GB_IN_BYTES ) {
        return false;
    }
    set_transient( $key, $used + (int) $bytes, DAY_IN_SECONDS );
    return true;
}

/**
 * The visitor's address, or an empty string when it cannot be established.
 *
 * Returns empty rather than guessing. The caller reads that as "do not
 * rate-limit", which is the safe direction.
 *
 * @return string
 */
function bespoke_upload_client_ip() {

    $remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) $_SERVER['REMOTE_ADDR'] ) : '';

    // A public REMOTE_ADDR is the visitor: the proxy passed it through.
    if ( $remote !== '' && filter_var( $remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
        return $remote;
    }

    // Otherwise PHP is seeing the proxy, so fall back to the forwarded header.
    // Leftmost entry is the original client; the rest are hops.
    foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ] as $header ) {
        if ( empty( $_SERVER[ $header ] ) ) {
            continue;
        }
        $parts = explode( ',', (string) $_SERVER[ $header ] );
        $first = trim( $parts[0] );
        if ( filter_var( $first, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
            return $first;
        }
    }

    return '';
}

/* =========================================================================
   1. BADGE UPLOAD
   ========================================================================= */

add_action( 'wp_ajax_bespoke_upload_badge',        'bespoke_handle_badge_upload' );
add_action( 'wp_ajax_nopriv_bespoke_upload_badge', 'bespoke_handle_badge_upload' );

/**
 * Receives the club badge image POSTed from the customiser,
 * validates it, and saves it to the WordPress uploads folder.
 *
 * Expected POST fields:
 *   nonce  – WordPress nonce (action: bespoke_add_to_cart)
 *   badge  – the image file
 *
 * Returns JSON:
 *   success + { url, filename }   on success
 *   error   + message string      on failure
 */
function bespoke_handle_badge_upload() {

    // ── Security ────────────────────────────────────────────────────────────
    check_ajax_referer( 'bespoke_add_to_cart', 'nonce' );
    if ( bespoke_upload_rate_limited() ) {
        wp_send_json_error( 'Too many uploads from this connection. Please wait a few minutes and try again.' );
    }

    // ── File presence ────────────────────────────────────────────────────────
    if ( empty( $_FILES['badge'] ) || $_FILES['badge']['error'] !== UPLOAD_ERR_OK ) {
        wp_send_json_error( 'No file received or upload error.' );
    }

    $file = $_FILES['badge'];

    // ── File size (max 5 MB) ─────────────────────────────────────────────────
    $max_bytes = 5 * 1024 * 1024;
    if ( $file['size'] > $max_bytes ) {
        wp_send_json_error( 'File too large. Maximum badge size is 5 MB.' );
    }
    if ( ! bespoke_upload_budget_spend( (int) $file['size'] ) ) {
        wp_send_json_error( 'Uploads are paused for today. Please contact us and we\'ll sort your order.' );
    }

    // ── MIME type validation (check actual file content, not just extension) ─
    $allowed_mimes = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/svg+xml',
    ];

    $finfo     = finfo_open( FILEINFO_MIME_TYPE );
    $real_mime = finfo_file( $finfo, $file['tmp_name'] );
    finfo_close( $finfo );

    if ( ! in_array( $real_mime, $allowed_mimes, true ) ) {
        wp_send_json_error( 'Invalid file type. Please upload a PNG, JPG, GIF, WebP, or SVG image.' );
    }

    /* ── Save to the dedicated bespoke-badges upload folder ─────────────────
     *
     * The EXTENSION IS DERIVED FROM THE VERIFIED CONTENT TYPE, never from the
     * uploaded filename. This used to be
     *
     *     'badge-' . time() . '-' . sanitize_file_name( $file['name'] )
     *
     * which let an anonymous caller choose it. sanitize_file_name() does not
     * strip a single trailing extension — "shell.php" survives it intact —
     * so a file whose bytes began "GIF89a;" followed by PHP passed the
     * content-type check above and was then written as a .php. The only
     * thing standing between that and code execution was an .htaccess
     * written once at activation, and only if the folder did not already
     * exist. (That is now self-healing too — see bespoke-customiser.php.)
     *
     * The preview handler below already did this correctly; the badge
     * handler now matches it. Note that this endpoint is nopriv: the nonce
     * on it is a CSRF token, not authentication. Every anonymous visitor
     * shares the same value and it is printed on the product page, so this
     * has to be safe against a caller who is simply hostile.
     *
     * The customer's original filename is still recorded — it is passed
     * separately as bespoke_badge_filename and shown on the admin order
     * card — it just never touches the path on disk.
     */
    $mime_ext = [
        'image/jpeg'    => 'jpg',
        'image/png'     => 'png',
        'image/gif'     => 'gif',
        'image/webp'    => 'webp',
        'image/svg+xml' => 'svg',
    ];
    if ( ! isset( $mime_ext[ $real_mime ] ) ) {
        // Unreachable: $real_mime already passed the allow-list above. Kept
        // so a future edit to that list cannot silently produce a file with
        // no extension at all.
        wp_send_json_error( 'Invalid file type.' );
    }
    $safe_name = 'badge-' . time() . '-' . wp_generate_uuid4() . '.' . $mime_ext[ $real_mime ];
    $dest_path = BESPOKE_UPLOAD_DIR . $safe_name;
    $dest_url  = BESPOKE_UPLOAD_URL . $safe_name;

    // SVG path — read the upload, strip executable content (XSS via
    // <script>/onload/javascript: hrefs/etc.), write the sanitised
    // output. NEVER copy raw SVG to disk — anonymous visitors can
    // upload here, so a malicious SVG would otherwise be served back
    // and execute in the site origin when later viewed.
    if ( $real_mime === 'image/svg+xml' ) {
        $raw   = file_get_contents( $file['tmp_name'] );
        $clean = bespoke_sanitise_svg( $raw );
        if ( $clean === '' ) {
            wp_send_json_error( 'Badge SVG could not be processed safely.' );
        }
        if ( file_put_contents( $dest_path, $clean ) === false ) {
            wp_send_json_error( 'Could not save the badge image. Please try again.' );
        }
    } else {
        if ( ! move_uploaded_file( $file['tmp_name'], $dest_path ) ) {
            wp_send_json_error( 'Could not save the badge image. Please try again.' );
        }
    }

    // ── Return the public URL and filename to the frontend ───────────────────
    wp_send_json_success( [
        'url'      => $dest_url,
        'filename' => $safe_name,
    ] );
}


/* =========================================================================
   1b. PREVIEW SVG UPLOAD
   ========================================================================= */

add_action( 'wp_ajax_bespoke_upload_preview',        'bespoke_handle_preview_upload' );
add_action( 'wp_ajax_nopriv_bespoke_upload_preview', 'bespoke_handle_preview_upload' );

/**
 * Receives the SVG preview snapshot uploaded during add-to-cart,
 * saves it, and returns the URL for use as the cart thumbnail.
 */
function bespoke_handle_preview_upload() {

    check_ajax_referer( 'bespoke_add_to_cart', 'nonce' );
    if ( bespoke_upload_rate_limited() ) {
        wp_send_json_error( 'Too many uploads from this connection. Please wait a few minutes and try again.' );
    }

    if ( empty( $_FILES['preview'] ) || $_FILES['preview']['error'] !== UPLOAD_ERR_OK ) {
        wp_send_json_error( 'No preview file received.' );
    }

    $file = $_FILES['preview'];

    // ── File size cap (5 MB) — same as the badge upload, prevents
    // anonymous-visitor disk-exhaustion DoS against this nopriv endpoint.
    $max_bytes = 5 * 1024 * 1024;
    if ( ! empty( $file['size'] ) && $file['size'] > $max_bytes ) {
        wp_send_json_error( 'Preview file too large. Maximum is 5 MB.' );
    }
    if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
        wp_send_json_error( 'Invalid upload.' );
    }
    if ( ! bespoke_upload_budget_spend( (int) $file['size'] ) ) {
        wp_send_json_error( 'Uploads are paused for today. Please contact us and we\'ll sort your order.' );
    }

    // Read the raw content
    $content = file_get_contents( $file['tmp_name'] );

    // ── PNG branch ──────────────────────────────────────────────────────────
    // Validate as a REAL PNG before writing — not just first 4 magic bytes.
    // getimagesize() will return false on anything that isn't a parseable
    // image, so an attacker can't smuggle arbitrary bytes by prefixing
    // \x89PNG. Also enforces the real MIME via finfo.
    $finfo     = finfo_open( FILEINFO_MIME_TYPE );
    $real_mime = $finfo ? finfo_file( $finfo, $file['tmp_name'] ) : '';
    if ( $finfo ) finfo_close( $finfo );

    if ( $real_mime === 'image/png' ) {
        $info = @getimagesize( $file['tmp_name'] );
        if ( ! $info || ( $info[2] ?? 0 ) !== IMAGETYPE_PNG ) {
            wp_send_json_error( 'Preview PNG failed validation.' );
        }
        $safe_name = 'preview-' . time() . '-' . wp_generate_uuid4() . '.png';
        $dest_path = BESPOKE_UPLOAD_DIR . $safe_name;
        $dest_url  = BESPOKE_UPLOAD_URL . $safe_name;
        if ( ! move_uploaded_file( $file['tmp_name'], $dest_path ) ) {
            wp_send_json_error( 'Could not save preview PNG.' );
        }
        wp_send_json_success( [ 'url' => $dest_url ] );
        return;
    }

    // ── SVG fallback ────────────────────────────────────────────────────────
    // If canvas conversion failed client-side, we still get an SVG blob.
    // Continue with the original SVG cleanup pipeline.
    if ( strpos( $content, '<svg' ) === false ) {
        wp_send_json_error( 'Invalid preview file.' );
    }

    // ── Normalise SVG so it renders standalone ───────────────────────────────
    // The customiser uses xlink:href on <image> elements. When the browser's
    // XMLSerializer captures the live SVG and we save it as a standalone file,
    // the xmlns:xlink declaration is sometimes lost. Also, the customiser sets
    // BOTH xlink:href AND href on the same element (legacy browser support),
    // so naive "convert xlink:href → href" produces duplicate attributes that
    // fail with "Attribute href redefined".
    //
    // Use DOMDocument for safe, attribute-aware parsing:
    //   1. Pre-declare the xlink namespace so the parser accepts the file
    //   2. For every element with xlink:href, drop xlink:href and keep
    //      plain href (set one if missing)
    //   3. Save back — no duplicates, no missing namespace

    // Pre-declare xmlns / xmlns:xlink so DOMDocument can parse legally
    if ( ! preg_match( '/<svg\b[^>]*\bxmlns:xlink\s*=/i', $content ) ) {
        $content = preg_replace(
            '/<svg\b/',
            '<svg xmlns:xlink="http://www.w3.org/1999/xlink"',
            $content,
            1
        );
    }
    if ( ! preg_match( '/<svg\b[^>]*\bxmlns\s*=\s*["\']http:\/\/www\.w3\.org\/2000\/svg["\']/i', $content ) ) {
        $content = preg_replace(
            '/<svg\b/',
            '<svg xmlns="http://www.w3.org/2000/svg"',
            $content,
            1
        );
    }

    // Primary fix: dedup duplicate href attributes. For every opening tag
    // containing BOTH xlink:href and a plain href, drop the xlink:href.
    // Match whole opening tags (up to first '>'). This works on real SVG —
    // the previous regex broke on URLs containing slashes inside attribute
    // values because [^>\/]+ stopped at the first "/" in "http://".
    $content = preg_replace_callback(
        '/<[^>]+>/',
        function( $m ) {
            $tag = $m[0];
            // Skip closing tags and comments
            if ( strpos( $tag, '</' ) === 0 || strpos( $tag, '<!' ) === 0 ) {
                return $tag;
            }
            $has_xlink_href = preg_match( '/\bxlink:href\s*=/', $tag );
            // (?<![\w:]) — "href" NOT preceded by a word char or colon
            // (so xlink:href won't match)
            $has_plain_href = preg_match( '/(?<![\w:])href\s*=/', $tag );

            if ( $has_xlink_href && $has_plain_href ) {
                $tag = preg_replace( '/\s*xlink:href\s*=\s*(?:"[^"]*"|\'[^\']*\')/', '', $tag );
            }
            return $tag;
        },
        $content
    );

    // Secondary: try DOMDocument cleanup for any remaining xlink:href elements
    // (those that had only xlink:href, no plain href — convert them).
    libxml_use_internal_errors( true );
    $doc    = new DOMDocument();
    $loaded = $doc->loadXML( $content );
    libxml_clear_errors();
    libxml_use_internal_errors( false );

    if ( $loaded ) {
        $xpath = new DOMXPath( $doc );
        $xpath->registerNamespace( 'x', 'http://www.w3.org/1999/xlink' );
        foreach ( $xpath->query( '//*[@x:href]' ) as $node ) {
            $xlink_value = $node->getAttributeNS( 'http://www.w3.org/1999/xlink', 'href' );
            $node->removeAttributeNS( 'http://www.w3.org/1999/xlink', 'href' );
            if ( ! $node->hasAttribute( 'href' ) ) {
                $node->setAttribute( 'href', $xlink_value );
            }
        }
        $content = $doc->saveXML();
    }

    $safe_name = 'preview-' . time() . '-' . wp_generate_uuid4() . '.svg';
    $dest_path = BESPOKE_UPLOAD_DIR . $safe_name;
    $dest_url  = BESPOKE_UPLOAD_URL . $safe_name;

    // Sanitise BEFORE writing — strips <script> / on* handlers /
    // javascript: hrefs / DOCTYPE entities, so even an attacker-crafted
    // SVG can't execute when later viewed.
    $clean = bespoke_sanitise_svg( $content );
    if ( $clean === '' ) {
        wp_send_json_error( 'Preview SVG could not be processed safely.' );
    }
    if ( file_put_contents( $dest_path, $clean ) === false ) {
        wp_send_json_error( 'Could not save preview image.' );
    }

    wp_send_json_success( [ 'url' => $dest_url ] );
}


/* =========================================================================
   2. ADD TO CART
   ========================================================================= */

add_action( 'wp_ajax_bespoke_add_to_cart',        'bespoke_handle_add_to_cart' );
add_action( 'wp_ajax_nopriv_bespoke_add_to_cart', 'bespoke_handle_add_to_cart' );

/**
 * Validates the design specification sent from the customiser,
 * packages it into a single JSON meta blob, and adds the product
 * to the WooCommerce cart.
 *
 * Using a single JSON blob (rather than many individual meta keys) means
 * adding new product types in future (armbands, bottles, grip socks…)
 * requires no changes to this handler or the database schema —
 * only the 'type' value and 'data' structure change.
 *
 * Expected POST fields: see inline comments below.
 *
 * Returns JSON:
 *   success + { cart_url }   on success
 *   error   + message string on failure
 */
/**
 * Turn the customer's removed-elements list ("badgeR,nameL") into the keys
 * the cart and admin renderers use.
 *
 * sanitize_key() lowercases, so its output ("badger") never matched the
 * camelCase list it was checked against. Until 21 Sep 2026 every removed
 * element was dropped right here, and no order recorded one. Matching on
 * the lowercased form and handing back the canonical key fixes that.
 *
 * @param  string $csv Comma-separated keys from the customiser.
 * @return string[]    e.g. [ 'badgeR', 'nameL' ]
 */
/**
 * Every element's position from the customiser, { key: { x, y } } in the
 * preview's 1200-unit space. Keys are short element ids; anything else, or
 * more than 40 of them, is dropped.
 *
 * @param string $json
 * @return array
 */
function bespoke_parse_positions_all( $json ) {
    $in = json_decode( (string) $json, true );
    if ( ! is_array( $in ) ) {
        return [];
    }
    $out = [];
    foreach ( $in as $key => $p ) {
        if ( count( $out ) >= 40 || ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_]{1,20}$/', $key ) || ! is_array( $p ) ) {
            continue;
        }
        $out[ $key ] = [
            'x' => round( (float) ( $p['x'] ?? 0 ), 1 ),
            'y' => round( (float) ( $p['y'] ?? 0 ), 1 ),
        ];
    }
    return $out;
}

function bespoke_parse_hidden_elements( $csv ) {
    $keys  = [ 'badgeL', 'badgeR', 'nameL', 'nameR', 'numL', 'numR' ];
    $known = array_combine( array_map( 'strtolower', $keys ), $keys );
    $out   = [];
    foreach ( explode( ',', (string) $csv ) as $k ) {
        $k = sanitize_key( $k );
        if ( isset( $known[ $k ] ) && ! in_array( $known[ $k ], $out, true ) ) {
            $out[] = $known[ $k ];
        }
    }
    return $out;
}

/**
 * Sanitise an armband's extra text boxes (the customiser's "+ Add text box").
 *
 * Each box arrives as { text, font, colour, size, x, y, rotation }: the font
 * as its name in the font list, the colour as hex, the rest as numbers in
 * the preview's 1200-unit space. Empty boxes are dropped, and at most 10 are
 * kept, matching the customiser's own limit.
 *
 * @param  mixed $boxes Decoded JSON list (anything else gives []).
 * @return array[]
 */
function bespoke_parse_text_boxes( $boxes ) {
    if ( ! is_array( $boxes ) ) {
        return [];
    }
    $out = [];
    foreach ( $boxes as $b ) {
        if ( count( $out ) >= 10 ) {
            break;
        }
        if ( ! is_array( $b ) ) {
            continue;
        }
        $text = mb_substr( sanitize_text_field( (string) ( $b['text'] ?? '' ) ), 0, 60 );
        if ( $text === '' ) {
            continue;
        }
        $out[] = [
            'text'     => $text,
            'font'     => mb_substr( sanitize_text_field( (string) ( $b['font'] ?? '' ) ), 0, 100 ),
            'colour'   => (string) sanitize_hex_color( is_string( $b['colour'] ?? null ) ? $b['colour'] : '' ),
            'size'     => max( 0, min( 1000, round( (float) ( $b['size'] ?? 0 ), 1 ) ) ),
            'x'        => round( (float) ( $b['x'] ?? 0 ), 1 ),
            'y'        => round( (float) ( $b['y'] ?? 0 ), 1 ),
            'rotation' => round( (float) ( $b['rotation'] ?? 0 ), 1 ),
        ];
    }
    return $out;
}

/**
 * The design as the customiser holds it, kept with the basket line so the
 * basket can reopen it (Amend / Duplicate). Plain data, read back only into
 * the same customer's customiser from their own basket, and capped so a
 * page can't fill the session.
 *
 * @return array|null
 */
function bespoke_read_basket_state() {
    $raw = isset( $_POST['bespoke_state'] ) ? (string) wp_unslash( $_POST['bespoke_state'] ) : '';
    if ( '' === $raw || strlen( $raw ) > 300000 ) {
        return null;
    }
    $state = json_decode( $raw, true );
    return is_array( $state ) ? $state : null;
}

/**
 * How tall every boot sticker is made, in mm — the text (on its capitals),
 * the flag and the badge alike (Nick, 17 Oct 2026). Recorded here rather
 * than read from the page: like the price, it is what gets made.
 */
if ( ! defined( 'BESPOKE_BOOT_STICKER_MM' ) ) {
    define( 'BESPOKE_BOOT_STICKER_MM', 10 );
}
// The other heights: 5mm for any sticker (Nick, 29 Nov 2026), and 20mm for
// the badge and the flag (17 Oct 2026). See customiser-boot-sizes.php.
if ( ! defined( 'BESPOKE_BOOT_LARGE_MM' ) ) {
    define( 'BESPOKE_BOOT_LARGE_MM', 20 );
}
if ( ! defined( 'BESPOKE_BOOT_SMALL_MM' ) ) {
    define( 'BESPOKE_BOOT_SMALL_MM', 5 );
}

/**
 * Boot stickers: which stickers are in the set, and what each is made from.
 *
 * bespoke_boot is one JSON blob: the picks (text / flag / badge) and the
 * flag's country, shape, stock and any request; the size is recorded here.
 * The text itself and the badge file travel in the usual fields. The flag
 * picture is looked up here from the country and shape — never a URL from
 * the page — and only if that file is one of the plugin's own flags. Null
 * for every other product.
 *
 * @return array|null
 */
function bespoke_parse_boot() {
    if ( ! isset( $_POST['bespoke_boot'] ) ) {
        return null;
    }
    $raw = json_decode( wp_unslash( $_POST['bespoke_boot'] ), true );
    if ( ! is_array( $raw ) ) {
        return null;
    }
    $p     = ( isset( $raw['picks'] ) && is_array( $raw['picks'] ) ) ? $raw['picks'] : [];
    $picks = [
        'text'  => ! empty( $p['text'] ),
        'flag'  => ! empty( $p['flag'] ),
        'badge' => ! empty( $p['badge'] ),
    ];
    $f       = ( isset( $raw['flag'] ) && is_array( $raw['flag'] ) ) ? $raw['flag'] : [];
    $country = trim( preg_replace( "/[^A-Za-z0-9 '&().-]/", '', (string) ( $f['country'] ?? '' ) ) );
    $shape   = ( ( $f['shape'] ?? '' ) === 'rect' ) ? 'rect' : 'round';
    $flag_url = '';
    if ( $country !== '' && defined( 'BESPOKE_PLUGIN_DIR' ) && defined( 'BESPOKE_PLUGIN_URL' ) ) {
        // The shape asked for, or the one held if that is all there is —
        // the same picture the customer was shown.
        foreach ( [ $shape, $shape === 'round' ? 'rect' : 'round' ] as $try ) {
            $name = basename( ( $try === 'round' ? 'Round_' : '' ) . $country . '.png' );
            if ( file_exists( BESPOKE_PLUGIN_DIR . 'assets/flags/' . $name ) ) {
                $flag_url = BESPOKE_PLUGIN_URL . 'assets/flags/' . rawurlencode( $name );
                break;
            }
        }
    }
    $keys  = array_keys( array_filter( $picks ) );
    // Each sticker's height: text 5 or 10mm, flag and badge 5, 10 or 20mm.
    // An older page sends only "large" (20mm flag and badge).
    $asked = ( isset( $raw['sizes'] ) && is_array( $raw['sizes'] ) ) ? $raw['sizes'] : [];
    $sizes = [];
    foreach ( [ 'text', 'flag', 'badge' ] as $kind ) {
        $mm = (int) ( $asked[ $kind ] ?? 0 );
        if ( ! $mm && ! empty( $raw['large'] ) && 'text' !== $kind ) {
            $mm = BESPOKE_BOOT_LARGE_MM;
        }
        $allowed        = 'text' === $kind ? [ BESPOKE_BOOT_SMALL_MM, BESPOKE_BOOT_STICKER_MM ] : [ BESPOKE_BOOT_SMALL_MM, BESPOKE_BOOT_STICKER_MM, BESPOKE_BOOT_LARGE_MM ];
        $sizes[ $kind ] = in_array( $mm, $allowed, true ) ? $mm : BESPOKE_BOOT_STICKER_MM;
    }
    $large = ( $picks['badge'] && BESPOKE_BOOT_LARGE_MM === $sizes['badge'] ) || ( $picks['flag'] && BESPOKE_BOOT_LARGE_MM === $sizes['flag'] );
    return [
        'picks'          => $picks,
        'set'            => bespoke_boot_set_label( $keys ),
        'flag'           => [
            'country' => $country,
            'shape'   => $shape,
            'stocked' => ! empty( $f['stocked'] ),
            'request' => sanitize_textarea_field( mb_substr( (string) ( $f['request'] ?? '' ), 0, 200 ) ),
            'url'     => $flag_url,
        ],
        // The text's height. Orders from before 17 Oct 2026 carry
        // text_height_mm / badge_width_mm instead — see the order screen.
        'height_mm'       => $sizes['text'],
        'sizes'           => $sizes,
        // Is a badge or flag in the set at 20mm.
        'large'           => $large,
        'badge_height_mm' => $sizes['badge'],
        'flag_height_mm'  => $sizes['flag'],
    ];
}

/**
 * Which stickers a variation name stands for, as sorted keys.
 *
 * The same reading the customiser does (bespokeBootSetOf): "All three" or
 * "Set" is all of them; otherwise the words say which — text / name /
 * initials / number, flag / country, badge / club / logo. Works on a
 * variation's label or its slug ("text-flag").
 */
function bespoke_boot_set_of( $label ) {
    $s = strtolower( (string) $label );
    if ( preg_match( '/\ball\b|three|\bset\b/', $s ) ) {
        return [ 'badge', 'flag', 'text' ];
    }
    $out = [];
    if ( preg_match( '/badge|club|logo/', $s ) )          $out[] = 'badge';
    if ( preg_match( '/flag|country/', $s ) )             $out[] = 'flag';
    if ( preg_match( '/text|name|initial|number/', $s ) ) $out[] = 'text';
    return $out;
}

/** "Text + Flag", "All three" — the set as the workshop reads it. */
function bespoke_boot_set_label( $keys ) {
    $keys = array_values( array_intersect( [ 'text', 'flag', 'badge' ], (array) $keys ) );
    if ( count( $keys ) === 3 ) {
        return 'All three';
    }
    return implode( ' + ', array_map( 'ucfirst', $keys ) );
}

/**
 * A variation's sticker height, from its name: 20 when it says 20mm (or
 * large, or bigger), 5 when it says 5mm, otherwise 10 — a name that says
 * nothing about size included. As the customiser reads it (bespokeBootSizeOf).
 */
function bespoke_boot_size_of( $label ) {
    if ( preg_match( '/\b20\s*mm\b|\blarge\b|\bbigger\b/i', (string) $label ) ) {
        return BESPOKE_BOOT_LARGE_MM;
    }
    return preg_match( '/\b5\s*mm\b/i', (string) $label ) ? BESPOKE_BOOT_SMALL_MM : BESPOKE_BOOT_STICKER_MM;
}

/**
 * The boot-sticker variation for exactly this set of stickers at this size
 * (10mm unless given), or null.
 *
 * @return array|null [ 'id' => int, 'attributes' => array ]
 */
function bespoke_boot_match_variation( $product, $keys, $mm = 0 ) {
    $mm   = $mm ? (int) $mm : BESPOKE_BOOT_STICKER_MM;
    $want = array_values( array_intersect( [ 'badge', 'flag', 'text' ], (array) $keys ) );
    foreach ( $product->get_available_variations() as $bv ) {
        $label = implode( ' ', array_filter( (array) $bv['attributes'] ) );
        if ( bespoke_boot_set_of( $label ) === $want && bespoke_boot_size_of( $label ) === $mm ) {
            return [ 'id' => (int) $bv['variation_id'], 'attributes' => $bv['attributes'] ];
        }
    }
    return null;
}

/**
 * Running tags: the pair usually matches, but the left tag can carry its own
 * badges. bespoke_tags_match says which; when it is '0', bespoke_tag_left is
 * the left tag's badge arrangement as one JSON blob — its club badge and
 * second badge (uploaded through bespoke_upload_badge like the others),
 * what each of its two spots shows, and where they sit. The right tag is
 * in the usual badge fields. Null for every other product.
 *
 * @return array|null
 */
function bespoke_parse_tag_pair() {
    if ( ! isset( $_POST['bespoke_tags_match'] ) ) {
        return null;
    }
    $match = ( $_POST['bespoke_tags_match'] ?? '1' ) !== '0';
    if ( $match ) {
        return [ 'match' => true ];
    }
    $raw = json_decode( wp_unslash( $_POST['bespoke_tag_left'] ?? '' ), true );
    if ( ! is_array( $raw ) ) {
        $raw = [];
    }
    $b     = ( isset( $raw['badge'] )  && is_array( $raw['badge'] ) )  ? $raw['badge']  : [];
    $b2    = ( isset( $raw['badge2'] ) && is_array( $raw['badge2'] ) ) ? $raw['badge2'] : [];
    $mode  = sanitize_key( $b2['mode'] ?? 'none' );
    $spots = [];
    foreach ( [ 'badgeL', 'badgeR' ] as $k ) {
        $s = ( isset( $raw['spots'][ $k ] ) && is_array( $raw['spots'][ $k ] ) ) ? $raw['spots'][ $k ] : [];
        $spots[ $k ] = [
            'x'        => round( (float) ( $s['x'] ?? 0 ), 1 ),
            'y'        => round( (float) ( $s['y'] ?? 0 ), 1 ),
            'rotation' => round( (float) ( $s['rotation'] ?? 0 ), 1 ),
            'hidden'   => ! empty( $s['hidden'] ),
        ];
    }
    return [
        'match' => false,
        'left'  => [
            'badge'  => [
                'url'      => bespoke_is_local_upload_url( $b['url'] ?? '' ) ? esc_url_raw( $b['url'] ) : '',
                'filename' => sanitize_file_name( $b['filename'] ?? '' ),
                'size'     => floatval( $raw['size'] ?? 0 ),
            ],
            'badge2' => [
                'mode'     => in_array( $mode, [ 'same', 'different', 'none' ], true ) ? $mode : 'none',
                'url'      => bespoke_is_local_upload_url( $b2['url'] ?? '' ) ? esc_url_raw( $b2['url'] ) : '',
                'filename' => sanitize_file_name( $b2['filename'] ?? '' ),
                'swap'     => ! empty( $b2['swap'] ),
            ],
            'spots'  => $spots,
        ],
    ];
}

/**
 * Parse + sanitise the INSIDE face of a double-sided armband from POST.
 *
 * The customiser sends the outside face as the usual flat bespoke_* fields
 * (captured elsewhere in the $customisation array) and the inside face as a
 * single JSON blob in bespoke_face_inside, plus its own uploaded badge +
 * preview URLs. This mirrors the outside face's structure so the admin +
 * cart renderers can treat both faces the same way.
 *
 * Returns null unless bespoke_face_mode === 'double', so it's a no-op for
 * every other product and for single-face orders.
 *
 * @return array|null
 */
function bespoke_parse_inside_face() {
    if ( ( $_POST['bespoke_face_mode'] ?? '' ) !== 'double' ) {
        return null;
    }

    // $_POST is slashed by WP; unslash before json_decode so quotes/backslashes
    // inside the blob survive.
    $raw = json_decode( wp_unslash( $_POST['bespoke_face_inside'] ?? '' ), true );
    if ( ! is_array( $raw ) ) {
        $raw = [];
    }

    $hex = function( $v ) {
        return sanitize_hex_color( is_string( $v ) ? $v : '' );
    };
    $grad = function( $g ) use ( $hex ) {
        if ( is_array( $g ) && ! empty( $g['from'] ) && ! empty( $g['to'] ) ) {
            $f = $hex( $g['from'] );
            $t = $hex( $g['to'] );
            if ( $f && $t ) {
                return [ 'from' => $f, 'to' => $t ];
            }
        }
        return null;
    };

    $text = ( isset( $raw['text'] )    && is_array( $raw['text'] ) )    ? $raw['text']    : [];
    $col  = ( isset( $raw['colours'] ) && is_array( $raw['colours'] ) ) ? $raw['colours'] : [];
    $fon  = ( isset( $raw['fonts'] )   && is_array( $raw['fonts'] ) )   ? $raw['fonts']   : [];
    $siz  = ( isset( $raw['sizes'] )   && is_array( $raw['sizes'] ) )   ? $raw['sizes']   : [];

    $patterns = [];
    if ( isset( $col['patterns'] ) && is_array( $col['patterns'] ) ) {
        foreach ( $col['patterns'] as $c ) {
            $patterns[] = $hex( $c );
        }
    }
    $pattern_gradients = [];
    if ( isset( $col['pattern_gradients'] ) && is_array( $col['pattern_gradients'] ) ) {
        foreach ( $col['pattern_gradients'] as $g ) {
            $pattern_gradients[] = $grad( $g );
        }
    }
    $hidden = bespoke_parse_hidden_elements( $raw['hidden_elements'] ?? '' );

    return [
        // Mirrors the outside face's $d['left'] so shared renderers can read
        // $inside['left']['name'] the same way.
        'left' => [
            'name'   => sanitize_text_field( $text['name_left']   ?? '' ),
            'number' => sanitize_text_field( $text['number_left'] ?? '' ),
        ],
        'right' => [
            'name'   => sanitize_text_field( $text['name_right']   ?? '' ),
            'number' => sanitize_text_field( $text['number_right'] ?? '' ),
        ],
        'design'  => sanitize_text_field( $raw['design'] ?? '' ),
        'colours' => [
            'background'        => $hex( $col['background']  ?? '' ),
            'pattern'           => $hex( $col['pattern']     ?? '' ),
            'patterns'          => $patterns,
            'name_text'         => $hex( $col['name_text']   ?? '' ),
            'number_text'       => $hex( $col['number_text'] ?? '' ),
            'bg_gradient'       => $grad( $col['bg_gradient'] ?? null ),
            'pattern_gradients' => $pattern_gradients,
            // 'shape': fades ran over each shape on the page (1.5.14).
            'gradient_fit'      => ( ( $col['gradient_fit'] ?? '' ) === 'shape' ) ? 'shape' : '',
        ],
        'fonts' => [
            'name'   => sanitize_text_field( $fon['name']   ?? '' ),
            'number' => sanitize_text_field( $fon['number'] ?? '' ),
        ],
        'badge' => [
            'url'      => bespoke_is_local_upload_url( $_POST['bespoke_face_inside_badge_url'] ?? '' )
                            ? esc_url_raw( $_POST['bespoke_face_inside_badge_url'] )
                            : '',
            'filename' => sanitize_file_name( $_POST['bespoke_face_inside_badge_filename'] ?? '' ),
            // Badge sizing so the admin spec card's "Size" row isn't 0. Both
            // faces share the same default placement, so x/y stay at 0.
            'size'     => floatval( $siz['badge'] ?? 0 ),
            'x'        => 0,
            'y'        => 0,
        ],
        // Second badge spot for THIS face — mode rides in the JSON blob,
        // the uploaded file's URL in its own gated POST fields.
        'badge2' => [
            'mode'     => in_array( sanitize_key( $raw['badge2_mode'] ?? 'same' ), [ 'same', 'different', 'none' ], true )
                            ? sanitize_key( $raw['badge2_mode'] ?? 'same' )
                            : 'same',
            'url'      => bespoke_is_local_upload_url( $_POST['bespoke_face_inside_badge2_url'] ?? '' )
                            ? esc_url_raw( $_POST['bespoke_face_inside_badge2_url'] )
                            : '',
            'filename' => sanitize_file_name( $_POST['bespoke_face_inside_badge2_filename'] ?? '' ),
            // "Swap sides": this face's second spot is on the LEFT.
            'swap'     => ! empty( $raw['badge2_swap'] ),
        ],
        'hidden_elements' => $hidden,
        // This face's extra text boxes (armbands).
        'text_boxes' => bespoke_parse_text_boxes( $raw['text_boxes'] ?? [] ),
        'sizes' => [
            'badge' => floatval( $siz['badge'] ?? 0 ),
            'name'  => floatval( $siz['name']  ?? 0 ),
            'num'   => floatval( $siz['num']   ?? 0 ),
        ],
        'preview_url' => bespoke_is_local_upload_url( $_POST['bespoke_face_inside_preview'] ?? '' )
                            ? esc_url_raw( $_POST['bespoke_face_inside_preview'] )
                            : '',
        // Where this face's badges, "C" and text boxes sit, and their
        // angles, for the Photoshop export (1.5.4). Orders before then have
        // neither, and the export uses the starting spots.
        'positions_all' => bespoke_parse_positions_all( wp_json_encode( $raw['positions_all'] ?? [] ) ),
        'rotation'      => bespoke_parse_face_rotation( $raw['rotation'] ?? [] ),
    ];
}

/**
 * One face's element angles, { key: degrees } to 1dp, for the six element
 * keys only; angles under 0.1° are left out, as for the outside face.
 *
 * @param mixed $in
 * @return array
 */
function bespoke_parse_face_rotation( $in ) {
    $out = [];
    if ( ! is_array( $in ) ) {
        return $out;
    }
    foreach ( [ 'badgeL', 'badgeR', 'nameL', 'nameR', 'numL', 'numR' ] as $k ) {
        $v = isset( $in[ $k ] ) ? round( (float) $in[ $k ], 1 ) : 0;
        if ( abs( $v ) >= 0.1 ) {
            $out[ $k ] = $v;
        }
    }
    return $out;
}

function bespoke_handle_add_to_cart() {

    // ── Security ─────────────────────────────────────────────────────────────
    check_ajax_referer( 'bespoke_add_to_cart', 'nonce' );

    // Closed while the launch's holding page is up (staff excepted).
    if ( function_exists( 'bespoke_launch_shop_closed' ) && bespoke_launch_shop_closed() ) {
        wp_send_json_error( 'We\'re updating our shop. Please try again shortly.' );
    }

    /* ── Per-IP rate limit ──────────────────────────────────────────────────
     * Anonymous endpoint, so a naïve attacker could flood the session and
     * postmeta tables. 30 attempts per minute is generous for a genuine
     * "tweak it and add it again" customer and still stops a flood.
     *
     * The address comes from bespoke_upload_client_ip() rather than straight
     * from REMOTE_ADDR. This site sits behind an nginx proxy: if PHP only
     * ever sees the proxy then a bare REMOTE_ADDR puts EVERY visitor in one
     * bucket, and the 31st add-to-cart on the whole site turns away a paying
     * customer. The helper falls back to the forwarded header, and returns
     * an empty string when it genuinely cannot tell visitors apart — in
     * which case no limit is applied at all, which is the safe direction.
     */
    $ip = bespoke_upload_client_ip();
    if ( $ip !== '' ) {
        $ip_key   = 'bespoke_atc_' . md5( $ip );
        $attempts = (int) get_transient( $ip_key );
        if ( $attempts >= 30 ) {
            wp_send_json_error( 'Too many add-to-cart attempts — please wait a minute and try again.' );
        }
        set_transient( $ip_key, $attempts + 1, MINUTE_IN_SECONDS );
    }

    // ── Ensure WooCommerce session and cart are ready ─────────────────────────
    //
    // On some page loads the WC session hasn't started by the time this AJAX
    // request arrives (particularly on pages that don't normally load cart JS).
    // Forcing the session here prevents an intermittent "could not add to cart"
    // error on first use.
    //
    if ( ! WC()->session->has_session() ) {
        WC()->session->set_customer_session_cookie( true );
    }

    if ( null === WC()->cart ) {
        wc_load_cart();
    }

    // ── Product validation ────────────────────────────────────────────────────
    $product_id = intval( $_POST['product_id'] ?? 0 );

    if ( ! $product_id ) {
        wp_send_json_error( 'No product specified.' );
    }

    $product = wc_get_product( $product_id );

    if ( ! $product || ! $product->is_purchasable() ) {
        wp_send_json_error( 'This product is not available.' );
    }

    // ── Build the customisation data structure ────────────────────────────────
    //
    // Everything lives under a single 'bespoke_customisation' key.
    // The 'type' field tells the display and print handlers which product
    // this is, so they can render it correctly.
    //
    // Product type drives which admin / cart renderer handles the
    // saved data. Comes from the customiser frontend (mirrors the
    // shortcode's product_type attribute). Sanitised to a key so an
    // attacker can't slip arbitrary strings into our renderer lookup.
    $product_type = sanitize_key( $_POST['bespoke_type'] ?? 'shinpads' );
    // Allow-list against the registered product types so a typo or
    // tampered POST doesn't end up creating an unknown 'type' value
    // that no renderer handles.
    $valid_types = function_exists( 'bespoke_get_product_types' )
        ? array_keys( bespoke_get_product_types() )
        : [ 'shinpads' ];
    if ( ! in_array( $product_type, $valid_types, true ) ) {
        $product_type = 'shinpads';
    }

    $customisation = [

        'type' => $product_type,

        'data' => [

            // ── Size ──────────────────────────────────────────────────────────
            'size'   => sanitize_text_field( $_POST['bespoke_size']   ?? '' ),

            // ── Design pattern ────────────────────────────────────────────────
            'design' => sanitize_text_field( $_POST['bespoke_design'] ?? '' ),

            // ── Per-pad personalisation ───────────────────────────────────────
            'left'  => [
                'name'   => sanitize_text_field( $_POST['bespoke_name_left']   ?? '' ),
                'number' => sanitize_text_field( $_POST['bespoke_number_left'] ?? '' ),
            ],
            'right' => [
                'name'   => sanitize_text_field( $_POST['bespoke_name_right']   ?? '' ),
                'number' => sanitize_text_field( $_POST['bespoke_number_right'] ?? '' ),
            ],

            // ── Colours ───────────────────────────────────────────────────────
            //
            // 'pattern'           — legacy single pattern colour (= layer 1).
            //                       Kept for backward compatibility with old
            //                       code that only knows about a single
            //                       pattern colour.
            // 'patterns'          — full per-layer solid array. Index 0 =
            //                       pattern layer 1, index 1 = layer 2, ...
            //                       For multi-pattern designs (e.g. Tramline)
            //                       every layer the customer tinted is stored
            //                       here so production can reproduce the
            //                       exact colour scheme.
            // 'bg_gradient'       — null when the pad background is solid;
            //                       { from, to } when the customer enabled
            //                       gradient mode on Pad Background.
            // 'pattern_gradients' — per-layer array (same indexing as
            //                       patterns). null at each index = solid;
            //                       { from, to } = gradient.
            'colours' => [
                'background'        => sanitize_hex_color( $_POST['bespoke_colour_bg']   ?? '' ),
                'pattern'           => sanitize_hex_color( $_POST['bespoke_colour_pat']  ?? '' ),
                'patterns'          => bespoke_collect_pattern_colours(),
                'name_text'         => sanitize_hex_color( $_POST['bespoke_colour_name'] ?? '' ),
                'number_text'       => sanitize_hex_color( $_POST['bespoke_colour_num']  ?? '' ),
                'bg_gradient'       => bespoke_read_gradient( 'bg' ),
                'pattern_gradients' => bespoke_collect_pattern_gradients(),
                // 'shape' when the page ran each fade over its own shape
                // (1.5.14); '' on older orders, where a fade ran down the
                // whole picture (see bespoke_gradient_part()).
                'gradient_fit'      => ( ( $_POST['bespoke_gradient_fit'] ?? '' ) === 'shape' ) ? 'shape' : '',
            ],

            // ── Fonts ─────────────────────────────────────────────────────────
            // wp_unslash strips the backslashes WordPress adds to $_POST data,
            // so font strings containing quotes (e.g. '"Arial Black", Arial,
            // sans-serif') don't end up displayed as '\"Arial Black\"' in
            // the admin spec.
            'fonts' => [
                'name'   => sanitize_text_field( wp_unslash( $_POST['bespoke_font_name']   ?? '' ) ),
                'number' => sanitize_text_field( wp_unslash( $_POST['bespoke_font_number'] ?? '' ) ),
            ],

            // ── Club badge ────────────────────────────────────────────────────
            // The URL was returned by the bespoke_upload_badge call earlier.
            // We gate it to the site's own uploads directory so a malicious
            // customer can't smuggle an external URL into the order — the
            // admin order screen renders this as a clickable <a><img>, so
            // an off-site URL would let them phish the admin on click /
            // exfiltrate the admin's session cookie via the Referer header.
            'badge' => [
                'url'      => bespoke_is_local_upload_url( $_POST['bespoke_badge_url'] ?? '' )
                                ? esc_url_raw( $_POST['bespoke_badge_url'] )
                                : '',
                'filename' => sanitize_file_name( $_POST['bespoke_badge_filename'] ?? '' ),
                'x'        => floatval( $_POST['bespoke_badge_x']    ?? 0 ),
                'y'        => floatval( $_POST['bespoke_badge_y']    ?? 0 ),
                'size'     => floatval( $_POST['bespoke_badge_size'] ?? 0 ),
            ],

            // ── Badge check: a badge kept past the "copyright-protected badge"
            // warning, and which club it looked like (customiser-badge-check.php).
            'badge_flag' => mb_substr( sanitize_text_field( wp_unslash( $_POST['bespoke_badge_flag'] ?? '' ) ), 0, 200 ),

            // ── Second badge spot (armbands) ─────────────────────────────────
            // 'mode' says what the second badge position shows: another copy
            // of the club badge ('same', default), its own uploaded image
            // ('different' — e.g. a charity or sponsor logo), or nothing
            // ('none' — that side also lands in hidden_elements). Same
            // local-upload gating as the main badge.
            'badge2' => [
                'mode'     => in_array( sanitize_key( $_POST['bespoke_badge2_mode'] ?? 'same' ), [ 'same', 'different', 'none' ], true )
                                ? sanitize_key( $_POST['bespoke_badge2_mode'] ?? 'same' )
                                : 'same',
                'url'      => bespoke_is_local_upload_url( $_POST['bespoke_badge2_url'] ?? '' )
                                ? esc_url_raw( $_POST['bespoke_badge2_url'] )
                                : '',
                'filename' => sanitize_file_name( $_POST['bespoke_badge2_filename'] ?? '' ),
                // "Swap sides": the second spot is on the LEFT and the club
                // badge on the right. Orders from before 21 Sep 2026 have no
                // swap, which is what they meant.
                'swap'     => ( $_POST['bespoke_badge2_swap'] ?? '' ) === '1',
                // Where the second spot sits, in the preview's 1200-unit
                // space. Orders from before 3 Nov 2026 have none, and the
                // Photoshop export mirrors the club badge for them.
                'x'        => isset( $_POST['bespoke_badge2_x'] ) ? floatval( $_POST['bespoke_badge2_x'] ) : null,
                'y'        => isset( $_POST['bespoke_badge2_y'] ) ? floatval( $_POST['bespoke_badge2_y'] ) : null,
            ],

            // ── Running tags: does the pair match, and the left tag if not ────
            'tags' => bespoke_parse_tag_pair(),

            // ── Boot stickers: the set, the flag and the sizes ──────────────
            'boot' => bespoke_parse_boot(),

            // ── Element positions on the pad (SVG coordinate space) ───────────
            // Stored so a production SVG can be regenerated server-side later.
            // Every element's spot by key (badgeL, nameR, numR, tb2 …), for
            // the Photoshop export. Orders before 4 Nov 2026 have none.
            'positions_all' => bespoke_parse_positions_all( wp_unslash( $_POST['bespoke_positions_all'] ?? '' ) ),

            'positions' => [
                'name' => [
                    'x'    => floatval( $_POST['bespoke_name_x']    ?? 0 ),
                    'y'    => floatval( $_POST['bespoke_name_y']    ?? 0 ),
                    'size' => floatval( $_POST['bespoke_name_size'] ?? 0 ),
                ],
                'number' => [
                    'x'    => floatval( $_POST['bespoke_number_x']    ?? 0 ),
                    'y'    => floatval( $_POST['bespoke_number_y']    ?? 0 ),
                    'size' => floatval( $_POST['bespoke_number_size'] ?? 0 ),
                ],
            ],

            // ── Order notes ───────────────────────────────────────────────────
            // Server-side hard cap at 2k chars so a malicious customer
            // can't bloat session / postmeta with a megabyte of "notes".
            'notes' => mb_substr( sanitize_textarea_field( $_POST['bespoke_notes'] ?? '' ), 0, 2000 ),

            // ── Extra text boxes (armbands, "+ Add text box") ─────────────────
            // Each: text, font name, colour, size, position, rotation. JSON in
            // one field, slashed by WP like the rest of $_POST.
            'text_boxes' => bespoke_parse_text_boxes(
                json_decode( wp_unslash( $_POST['bespoke_text_boxes'] ?? '' ), true )
            ),

            // ── Background variant ────────────────────────────────────────────
            // Customer's pick from a per-product variant toggle:
            //   Pennant  → "With Frill" / "No Frill"
            //   Armband  → "5cm band"   / "8cm band"
            // 'default' = primary Background, 'alt' = Background (Alt). The
            // _label is the human-readable string shown in the order email
            // and admin order screen so production sees real units, not flags.
            'bg_variant'       => ( ( $_POST['bespoke_bg_variant'] ?? '' ) === 'alt' ) ? 'alt' : 'default',
            'bg_variant_label' => sanitize_text_field( $_POST['bespoke_bg_variant_label'] ?? '' ),

            // ── Hidden elements ──────────────────────────────────────────────
            // CSV of badge / name / number positions the customer chose to
            // remove via the in-preview X (e.g. "badgeR,nameR"). Production
            // reads this so e.g. a single-badge armband design knows which
            // side to leave blank.
            'hidden_elements' => bespoke_parse_hidden_elements( wp_unslash( $_POST['bespoke_hidden_elements'] ?? '' ) ),

            // ── Per-element rotation (Stage 3) ────────────────────────────────
            // Degrees, 1dp. JS only sends a field when the rotation is
            // non-zero (≥0.1), so missing keys stay at 0 for production.
            'rotation' => array_filter( [
                'badgeL' => isset( $_POST['bespoke_rot_badgeL'] ) ? (float) $_POST['bespoke_rot_badgeL'] : 0,
                'badgeR' => isset( $_POST['bespoke_rot_badgeR'] ) ? (float) $_POST['bespoke_rot_badgeR'] : 0,
                'nameL'  => isset( $_POST['bespoke_rot_nameL']  ) ? (float) $_POST['bespoke_rot_nameL']  : 0,
                'nameR'  => isset( $_POST['bespoke_rot_nameR']  ) ? (float) $_POST['bespoke_rot_nameR']  : 0,
                'numL'   => isset( $_POST['bespoke_rot_numL']   ) ? (float) $_POST['bespoke_rot_numL']   : 0,
                'numR'   => isset( $_POST['bespoke_rot_numR']   ) ? (float) $_POST['bespoke_rot_numR']   : 0,
            ], function( $v ) { return abs( $v ) >= 0.1; } ),

            // ── Cart thumbnail ────────────────────────────────────────────────
            // SVG preview uploaded just before add-to-cart. Shown in cart
            // instead of the default product image so the customer can see
            // exactly what they designed. Same origin-gating as badge.url
            // above — only accept URLs that live in our own uploads dir.
            'preview_url' => bespoke_is_local_upload_url( $_POST['bespoke_preview_url'] ?? '' )
                                ? esc_url_raw( $_POST['bespoke_preview_url'] )
                                : '',

            // ── Team Mug squad list ─────────────────────────────────────────
            // Free text the customer types on the squad step: one player per
            // line, number first. Never rendered onto the artwork — the shirt
            // backs are millimetres tall on the finished mug — so this is the
            // ONLY record of it, and the workshop prints from it. Blank on
            // every other product type.
            'squad' => sanitize_textarea_field( wp_unslash( $_POST['bespoke_squad'] ?? '' ) ),

            // Team Mug: the KEEPER shirt style, chosen separately from the
            // outfield one. `design` above is the outfield choice.
            'gk_design' => sanitize_text_field( $_POST['bespoke_gk_design'] ?? '' ),

            // How many players are going on the mug. Not a priced option —
            // every squad size costs the same — so it is recorded here
            // rather than as a variation.
            'player_count' => max( 0, min( 30, (int) ( $_POST['bespoke_player_count'] ?? 0 ) ) ),

            // ── Player card fields (Stage 1) ─────────────────────────────────
            // Only meaningful when type === 'player_cards'; null/blank on
            // every other product type. Sanitised through the same
            // local-upload gate as the club badge so a malicious customer
            // can't smuggle an off-site URL into the admin order screen.
            // Stat labels follow the active set chosen by position:
            //   outfield → PAC / DRI / SHO / DEF / PAS / PHY
            //   GK       → DIV / REF / HAN / SPE / KIC / POS
            // Sent verbatim from JS so production knows which attribute
            // each numeric value maps to without re-deriving from position.
            'player_card' => [
                'photo' => [
                    'url'      => bespoke_is_local_upload_url( $_POST['bespoke_player_photo_url'] ?? '' )
                                    ? esc_url_raw( $_POST['bespoke_player_photo_url'] )
                                    : '',
                    'filename' => sanitize_file_name( $_POST['bespoke_player_photo_filename'] ?? '' ),
                ],
                'flag'           => sanitize_text_field( $_POST['bespoke_player_flag']           ?? '' ),
                'position'       => sanitize_text_field( $_POST['bespoke_player_position']       ?? '' ),
                'position_label' => sanitize_text_field( $_POST['bespoke_player_position_label'] ?? '' ),
                'ovr'            => max( 0, min( 99, (int) ( $_POST['bespoke_player_ovr'] ?? 0 ) ) ),
                // 'label' is what's printed on the card, in the language the
                // customer ordered in. 'key' is the English stat it stands
                // for (PAC, DIV …), so production can read a French or German
                // order without translating it back.
                'stats'          => array_map( function( $i ) {
                    return [
                        'label' => sanitize_text_field( $_POST[ 'bespoke_player_stat_' . $i . '_label' ] ?? '' ),
                        'key'   => sanitize_text_field( $_POST[ 'bespoke_player_stat_' . $i . '_key' ]   ?? '' ),
                        'value' => max( 0, min( 99, (int) ( $_POST[ 'bespoke_player_stat_' . $i . '_value' ] ?? 0 ) ) ),
                    ];
                }, [ 1, 2, 3, 4, 5, 6 ] ),
            ],

            // ── Double-sided armband INSIDE face ─────────────────────────────
            // The fields above describe the OUTSIDE face (primary design). For
            // double-sided armbands the customer also designs a fully separate
            // INSIDE face — its design arrives as one JSON blob plus its own
            // uploaded badge + preview. null on every other product / when the
            // customer didn't design a second face. See bespoke_parse_inside_face().
            'face_inside' => bespoke_parse_inside_face(),

            // ── Team sheet (1.5.40) ─────────────────────────────────────────
            // The A4 the customer made: a token for the JPG already saved by
            // bespoke_upload_team_sheet, plus the title and head-counts for
            // the basket. null on every other product. See
            // customiser-team-sheet.php.
            'team_sheet' => function_exists( 'bespoke_parse_team_sheet' ) ? bespoke_parse_team_sheet() : null,

        ],
    ];

    // A team sheet line with no sheet behind it would be an order for nothing.
    if ( 'team_sheet' === $product_type && empty( $customisation['data']['team_sheet'] ) ) {
        wp_send_json_error( 'Your team sheet didn\'t save. Please try Add to basket again.' );
    }

    // ── Resolve variation (if the product is variable) ──────────────────────
    // Match the customer's chosen size + (when set) bg_variant_label
    // against the product's variation attributes. Simple products skip
    // this entirely and fall through with variation_id 0.
    $variation_id    = 0;
    $variation_attrs = [];

    // Boot stickers are sold by the SET of stickers, not a size: the
    // variation is the one for exactly what was picked, and its price is
    // what the basket charges.
    $boot          = $customisation['data']['boot'] ?? null;
    $boot_resolved = false;
    if ( is_array( $boot ) ) {
        $boot_keys = array_keys( array_filter( (array) ( $boot['picks'] ?? [] ) ) );
        if ( ! $boot_keys ) {
            wp_send_json_error( 'Choose at least one sticker.' );
        }
        if ( $product->is_type( 'variable' ) ) {
            $boot_sizes = (array) ( $boot['sizes'] ?? [] );
            $boot_mm    = bespoke_boot_variation_mm( $boot_keys, $boot_sizes );
            $boot_match = bespoke_boot_match_variation( $product, $boot_keys, $boot_mm );
            // Every size picked needs a price (see customiser-boot-sizes.php).
            if ( $boot_match && null === bespoke_boot_price( $product, $boot_keys, $boot_sizes ) ) {
                $boot_match = null;
            }
            if ( ! $boot_match ) {
                wp_send_json_error(
                    'There is no variation for "' . esc_html( bespoke_boot_set_label( $boot_keys ) ) . '" at ' . $boot_mm . 'mm. ' .
                    'Boot stickers need one variation for each set (Text, Flag, Badge, Text + Flag, Text + Badge, Flag + Badge and All three) at 10mm and at 5mm, and each set with a flag or badge at 20mm.'
                );
            }
            $variation_id    = $boot_match['id'];
            $variation_attrs = $boot_match['attributes'];
            $boot_resolved   = true;
        }
    }

    if ( ! $boot_resolved && $product->is_type( 'variable' ) ) {
        $customer_values = array_filter( [
            $customisation['data']['size']             ?? '',
            $customisation['data']['bg_variant_label'] ?? '',
        ] );

        if ( empty( $customer_values ) ) {
            // No customiser choices to match against. Common for
            // single-zone products (corner flags, pennants etc.) where
            // the WC product is variable purely for stock/SKU reasons
            // but the customiser doesn't expose any of the variation
            // axes. Fall back to the first available variation so the
            // add-to-cart still succeeds. If the admin wants a specific
            // variation to be the default, putting it first in WC's
            // variations list controls that.
            $variations = $product->get_available_variations();
            if ( empty( $variations ) ) {
                wp_send_json_error( 'This product has no available variations. Please add one in WooCommerce.' );
            }
            $variation_id    = (int) $variations[0]['variation_id'];
            $variation_attrs = bespoke_resolve_variation_attributes(
                $product,
                $variations[0]['attributes'],
                $customer_values
            );
        } else {
            $match = bespoke_match_variation( $product, $customer_values );
            if ( ! $match ) {
                // Self-diagnosing error — list which variation values
                // the product actually has, so the admin can immediately
                // see whether the customiser button label ("L") disagrees
                // with the WC variation term ("Large") or vice versa.
                // Without this, the admin has to open the product edit
                // screen and hunt through the Variations tab.
                $available = [];
                foreach ( $product->get_available_variations() as $bv ) {
                    foreach ( $bv['attributes'] as $av ) {
                        if ( $av !== '' && ! in_array( $av, $available, true ) ) {
                            $available[] = $av;
                        }
                    }
                }
                $avail_msg = ! empty( $available )
                    ? ' Available variation values: ' . esc_html( implode( ', ', $available ) ) . '.'
                    : ' This product has no variation values defined.';
                wp_send_json_error(
                    'No matching product variation for "' .
                    esc_html( implode( ' / ', $customer_values ) ) .
                    '".' . $avail_msg .
                    ' Fix by either (a) matching the customiser size button label to a variation value, or (b) renaming the WC variation attribute value.'
                );
            }
            $variation_id    = $match['id'];
            $variation_attrs = $match['attributes'];
        }
    }

    // ── Add to WooCommerce cart ────────────────────────────────────────────────
    //
    // The customisation array is passed as cart item data.
    // WooCommerce stores this in the session and carries it through to
    // the order when the customer checks out.
    //
    // The design itself, so the basket line can be reopened (Amend /
    // Duplicate). Kept with the line in the session only — never on the
    // order.
    $cart_item_data = [ 'bespoke_customisation' => $customisation ];
    $basket_state   = bespoke_read_basket_state();
    if ( $basket_state ) {
        $cart_item_data['bespoke_state'] = $basket_state;
    }

    // Amend: the line this design replaces — this customer's own, for this
    // product.
    $replace  = isset( $_POST['bespoke_replace_key'] ) ? sanitize_key( wp_unslash( $_POST['bespoke_replace_key'] ) ) : '';
    $old_line = $replace ? WC()->cart->get_cart_item( $replace ) : null;
    if ( $old_line && (int) ( $old_line['product_id'] ?? 0 ) !== $product_id ) {
        $old_line = null;
    }

    $cart_item_key = WC()->cart->add_to_cart(
        $product_id,
        1,                // Quantity – always 1 pair
        $variation_id,    // Variation ID – 0 for simple products
        $variation_attrs, // Variation attribute map
        $cart_item_data
    );

    if ( ! $cart_item_key ) {
        $notices = wc_get_notices( 'error' );
        $message = ! empty( $notices ) ? implode( ' | ', array_column( $notices, 'notice' ) ) : 'add_to_cart returned false — no WC error captured.';
        wp_send_json_error( wp_strip_all_tags( $message ) );
    }

    // The amended design takes the old line's place, at the quantity it had.
    if ( $old_line ) {
        $qty = max( 1, (int) ( $old_line['quantity'] ?? 1 ) );
        if ( $replace !== $cart_item_key ) {
            WC()->cart->remove_cart_item( $replace );
        }
        WC()->cart->set_quantity( $cart_item_key, $qty );
    }

    wp_send_json_success( [
        'cart_url' => wc_get_cart_url(),
    ] );
}


/* =========================================================================
   VARIATION MATCHING — used by bespoke_handle_add_to_cart for variable
   WC products. Finds the variation whose attribute values match the
   customer's choices in the customiser (size + bg_variant_label).
   ========================================================================= */

/**
 * True when a customer's choice matches a variation value at all. WC
 * variation values often look slightly different from what the
 * customiser sends ("5cm" vs "5cm band", "small" vs "Small"), so an exact
 * label or a shared whole word both count. Anything choosing BETWEEN
 * options should compare bespoke_attr_match_quality() instead, which
 * tells those two apart.
 *
 * @param string $customer_value  e.g. "24cm" or "5cm band"
 * @param string $variation_value e.g. "24cm" or "5cm"
 * @return bool
 */
function bespoke_attr_values_match( $customer_value, $variation_value ) {
    return bespoke_attr_match_quality( $customer_value, $variation_value ) > 0;
}

/**
 * How well a customer's choice matches a variation value:
 *   1000 — the same label once case and punctuation are ignored ("No Frill" ↔ "no-frill")
 *   1..n — how many whole words they share ("6 Flags" ↔ "6 Corner Flags" = 2)
 *   0    — no match
 *
 * Callers keep the best-scoring option rather than the first that matches
 * at all. Options often share a word — "With Frill" / "No Frill", "5cm band"
 * / "8cm band", "4 Corner Flags" / "6 Corner Flags" — so "any shared word"
 * alone lets whichever variation is listed first win: an 8cm captains
 * armband went in the basket as 5cm at the 5cm price. An exact label always
 * wins; otherwise the option sharing the most words does.
 *
 * @return int 0 = no match; higher = closer
 */
function bespoke_attr_match_quality( $customer_value, $variation_value ) {
    if ( $customer_value === '' || $variation_value === '' ) return 0;

    // Fast path — case + non-alphanumeric normalised exact match.
    // Handles label-case + separator mismatches like:
    //   "5cm Band"   ↔ "5cm band"   (case)
    //   "5cm-band"   ↔ "5cm band"   (slug vs label)
    //   "24cm"       ↔ "24 cm"      (whitespace inside the value)
    $normalize = function( $v ) {
        return strtolower( preg_replace( '/[^a-z0-9]/i', '', (string) $v ) );
    };
    $c_norm = $normalize( $customer_value );
    $v_norm = $normalize( $variation_value );
    if ( $c_norm === '' || $v_norm === '' ) return 0;
    if ( $c_norm === $v_norm ) return 1000;

    // Word-boundary match — split each value into alphanumeric words
    // and count the words that appear verbatim in BOTH lists.
    //
    //   customer "5cm"          ↔ variation "5cm band"       → word "5cm" in both  ✓
    //   customer "XL"           ↔ variation "UK 10-12 (XL)"  → word "xl"  in both  ✓
    //   customer "With Frill"   ↔ variation "with-frill"     → words {with,frill} in both ✓
    //
    // AND rejects the pathological substring cases the previous
    // strpos-based logic accepted:
    //
    //   customer "L"            ↔ variation "UK 10-12 (XL)"  → "l" not in words   ✗
    //   customer "S"            ↔ variation "Silver"         → "s" not in words   ✗
    $words = function( $v ) {
        $parts = preg_split( '/[^a-z0-9]+/i', (string) $v );
        return array_values( array_filter( array_map( 'strtolower', $parts ), function( $x ) { return $x !== ''; } ) );
    };
    $wc = array_unique( $words( $customer_value ) );
    $wv = array_unique( $words( $variation_value ) );
    return count( array_intersect( $wc, $wv ) );
}

/**
 * Find the variation whose attribute values all match one of the
 * customer's chosen values (size, bg_variant_label, etc.).
 *
 * WC variation attribute arrays look like:
 *   [ 'attribute_pa_size' => '24cm', 'attribute_pa_thickness' => '5cm' ]
 * An empty value means "Any …" — matches anything. We resolve those
 * empties to the customer's actual choice before returning so the
 * add_to_cart call satisfies WC's "required field" check.
 *
 * @param WC_Product_Variable $product
 * @param string[]            $customer_values  e.g. [ '24cm', '5cm band' ]
 * @return array|null  [ 'id' => int, 'attributes' => [] ]
 */
function bespoke_match_variation( $product, $customer_values ) {
    if ( ! $product instanceof WC_Product_Variable ) return null;
    $variations = $product->get_available_variations();

    // Small helper — returns the matched variation array in the
    // format bespoke_match_variation returns, or null if not matched.
    // $allow_any: when true, an "Any" (empty) attribute value counts
    // as a match for the current customer value. When false, only
    // specific non-empty attributes can match.
    $try = function( $variation ) use ( $customer_values, $product, &$allow_any ) {
        foreach ( $customer_values as $cust ) {
            $found = false;
            foreach ( $variation['attributes'] as $attr_value ) {
                if ( $attr_value === '' ) {
                    if ( $allow_any ) { $found = true; break; }
                    continue;
                }
                if ( bespoke_attr_values_match( $cust, $attr_value ) ) {
                    $found = true;
                    break;
                }
            }
            if ( ! $found ) return null;
        }
        return [
            'id'         => (int) $variation['variation_id'],
            'attributes' => bespoke_resolve_variation_attributes(
                $product, $variation['attributes'], $customer_values
            ),
        ];
    };

    // How closely a variation's SPECIFIC (non-Any) values fit the
    // customer's choices: for each choice, its best match quality
    // (exact label, else number of shared words), summed. Both passes keep the
    // highest-scoring variation, so an exact "No Frill" beats a
    // "With Frill" that merely shares the word "frill".
    $quality = function( $variation ) use ( $customer_values ) {
        $total = 0;
        foreach ( $customer_values as $cust ) {
            $best_q = 0;
            foreach ( $variation['attributes'] as $attr_value ) {
                if ( $attr_value === '' ) continue;
                $best_q = max( $best_q, bespoke_attr_match_quality( $cust, $attr_value ) );
            }
            $total += $best_q;
        }
        return $total;
    };

    // Pass 1 — STRICT: every customer value must match a SPECIFIC
    // (non-Any) attribute. Prefers concrete variations over
    // fallback "Any/Any" catch-alls, so a product that DOES have
    // specific size + thickness variations returns the right one
    // instead of the first Any/Any it stumbles on. It used to return
    // the first strict match; it now keeps the best (see $quality).
    $allow_any  = false;
    $best       = null;
    $best_score = -1;
    foreach ( $variations as $v ) {
        $match = $try( $v );
        if ( ! $match ) continue;
        $score = $quality( $v );
        if ( $score > $best_score ) {
            $best_score = $score;
            $best       = $match;
        }
    }
    if ( $best ) return $best;

    // Pass 2 — LOOSE: "Any" attributes count as an implicit match
    // for anything. Kicks in when the admin has configured the
    // product as variable but every variation is Any/Any (armbands
    // on staging today) — WC's "Any" semantic says the customer's
    // value is valid, so the customiser accepts and stores it via
    // resolve_variation_attributes() when it commits.
    // Returning the FIRST loose match is wrong when SEVERAL variations match
    // loosely: an "Any" attribute happily swallows a value that should have
    // matched a specific one. On referee bands (Length is "Any" on every
    // variation, so pass 1 can never succeed) the customer's "8cm band" was
    // absorbed by the Any-Length of the 5cm variation — so an 8cm order
    // silently became a 5cm one, at the 5cm price. Instead, score each loose
    // match by how many customer values matched a SPECIFIC (non-Any)
    // attribute and keep the best, so the variation that genuinely carries
    // the customer's choice wins. With only one loose match this is
    // identical to the old behaviour.
    $allow_any  = true;
    $best       = null;
    $best_score = -1;
    foreach ( $variations as $v ) {
        $match = $try( $v );
        if ( ! $match ) continue;
        $score = $quality( $v );
        if ( $score > $best_score ) {
            $best_score = $score;
            $best       = $match;
        }
    }

    return $best;
}

/**
 * Fill in any "Any …" attribute values in a matched variation with the
 * customer's actual choice. WC's add_to_cart refuses to accept an empty
 * value for an attribute that's used for variations — even when the
 * matched variation explicitly allows Any — so we have to pick a
 * concrete value out of the attribute's options list.
 *
 * For each empty attribute we look up the product's attribute definition,
 * build the list of values THAT PRODUCT actually offers, and pick the one
 * matching a customer choice — falling back to the product's first valid
 * option for attributes the customiser never asks about (e.g. Pattern).
 *
 * Taxonomy attributes post the term SLUG but are matched against the slug
 * OR name, and only terms assigned to this product count as valid. See the
 * inline notes for why both of those matter.
 */
function bespoke_resolve_variation_attributes( $product, $variation_attrs, $customer_values ) {
    $resolved = $variation_attrs;
    $product_attrs = $product->get_attributes();
    foreach ( $resolved as $attr_key => $attr_value ) {
        if ( $attr_value !== '' ) continue;
        $slug = str_replace( 'attribute_', '', $attr_key );
        $matched_def = null;
        foreach ( $product_attrs as $name => $obj ) {
            if ( ! $obj instanceof WC_Product_Attribute ) continue;
            $obj_key = $obj->is_taxonomy()
                ? $obj->get_name()
                : sanitize_title( $obj->get_name() );
            if ( $obj_key === $slug || sanitize_title( $name ) === $slug ) {
                $matched_def = $obj;
                break;
            }
        }
        // Build the candidate list. Each candidate carries BOTH:
        //   'post'  — the exact value WC will accept for this attribute
        //   'match' — the string(s) a customer value may look like
        //
        // These differ for taxonomy attributes: WC validates the posted
        // value against the TERM SLUG, but a customer value ("Large")
        // usually looks like the term NAME. Posting the name there fails
        // with "Invalid value posted for <Attribute>", so we always post
        // 'post' while comparing against 'match'.
        //
        // Equally important: only the terms ASSIGNED TO THIS PRODUCT are
        // valid. WC checks against the product's own attribute options,
        // NOT every term in the global taxonomy — so we read term IDs
        // from get_options() rather than calling get_terms() on the whole
        // taxonomy. (Picking a globally-valid but product-invalid term is
        // exactly what produced "Invalid value posted for Pattern".)
        $candidates = [];
        if ( $matched_def ) {
            if ( $matched_def->is_taxonomy() ) {
                $taxonomy = $matched_def->get_name();
                foreach ( (array) $matched_def->get_options() as $term_id ) {
                    $term = get_term( (int) $term_id, $taxonomy );
                    if ( $term && ! is_wp_error( $term ) ) {
                        $candidates[] = [
                            'post'  => $term->slug,
                            'match' => [ $term->slug, $term->name ],
                        ];
                    }
                }
            } else {
                foreach ( (array) $matched_def->get_options() as $opt ) {
                    $opt = (string) $opt;
                    if ( $opt === '' ) continue;
                    $candidates[] = [ 'post' => $opt, 'match' => [ $opt ] ];
                }
            }
        }
        // Customer values are tried in order (size first), and for each
        // one the best-quality option wins, so an exact label beats an
        // option that only shares a word with it.
        $picked = '';
        foreach ( $customer_values as $cv ) {
            $best_q = 0;
            foreach ( $candidates as $cand ) {
                foreach ( $cand['match'] as $m ) {
                    $q = bespoke_attr_match_quality( $cv, $m );
                    if ( $q > $best_q ) {
                        $best_q = $q;
                        $picked = $cand['post'];
                    }
                }
            }
            if ( $best_q > 0 ) break;
        }
        if ( $picked === '' ) {
            // Last-ditch fallback so the cart call doesn't bail with
            // "required field". Preferences:
            //
            //   1. This product's first valid option for the attribute.
            //      Covers attributes UNRELATED to any customer choice —
            //      e.g. a Pattern attribute (Cross / Stripes / Solid) on
            //      a product where the customiser only collects size.
            //      Falling back to a customer value here would post
            //      "24cm" as the Pattern and WC would reject it.
            //
            //   2. First customer value. Only reached when the attribute
            //      has NO options defined on the product at all, in which
            //      case nothing we post can be valid — the customer value
            //      at least makes WC's error name the real problem.
            if ( ! empty( $candidates ) ) {
                $picked = $candidates[0]['post'];
            } elseif ( ! empty( $customer_values ) ) {
                $picked = $customer_values[0];
            }
        }
        $resolved[ $attr_key ] = $picked;
    }
    return $resolved;
}
