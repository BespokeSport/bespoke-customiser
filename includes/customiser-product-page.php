<?php
/**
 * BEspoke Sport — Product Detail Page content fields + shortcodes
 *
 * Adds a "BEspoke Page" tab to the WooCommerce Product Data box where the
 * site owner fills in the content specific to the redesigned product page:
 *
 *   - Eyebrow text          (e.g. "THE CUSTOMISER")
 *   - Subtitle              (the sentence under the title)
 *   - Price suffix          (e.g. "PER PAIR · INC. VAT")
 *   - Sizing chart rows     (size / age / height / dimensions, repeatable)
 *   - At-a-glance rows      (label / value, repeatable)
 *
 * Each piece of content is exposed via a shortcode that auto-detects the
 * current WooCommerce product. The site owner drops the shortcode into the
 * Elementor template once and the content updates per product:
 *
 *   [bespoke_eyebrow]
 *   [bespoke_subtitle]
 *   [bespoke_price_suffix]
 *   [bespoke_sizing_chart]
 *   [bespoke_at_a_glance]
 *
 * Markup uses .bs-* classes that the bespoke-product-page.css drop-in
 * stylesheet (enqueued in customiser-woocommerce.php) styles to match
 * the designer mockup.
 *
 * File location: /wp-content/plugins/bespoke-customiser/includes/customiser-product-page.php
 * Included by:   bespoke-customiser.php (main plugin bootstrap)
 */

defined( 'ABSPATH' ) || exit;


/* =========================================================================
   0. CUSTOM SINGLE-PRODUCT TEMPLATE
   ============================================================================
   When a WC product has _bespoke_product_type set, replace whatever
   template the theme / Elementor was going to render with our own
   templates/single-product-bespoke.php. Non-customisable products are
   untouched — they continue to use Astra / Elementor / whatever.
   Priority 999 so we beat Elementor's own template_include filter.
   ========================================================================= */

add_filter( 'template_include', 'bespoke_pdp_template_include', 999 );

function bespoke_pdp_template_include( $template ) {
    if ( ! function_exists( 'is_product' ) || ! is_product() ) {
        return $template;
    }
    global $post;
    if ( ! $post ) {
        return $template;
    }
    $type = get_post_meta( $post->ID, '_bespoke_product_type', true );
    if ( ! $type ) {
        return $template; // standard product — leave the theme template alone
    }
    $custom = BESPOKE_PLUGIN_DIR . 'templates/single-product-bespoke.php';
    return file_exists( $custom ) ? $custom : $template;
}

/*
 * Our template is designed full width (Astra's "Full Width / Stretched").
 * That's a per-product setting in Astra, and products made since — the
 * running tags, the remembrance armband — kept the boxed default, which caps
 * the page at 1240px and squeezes the customiser and its preview (Nick,
 * launch day 29 Oct 2026). Every customiser product gets the full width.
 */
add_filter( 'astra_get_content_layout', function ( $layout ) {
    if ( function_exists( 'is_product' ) && is_product() && get_post_meta( get_queried_object_id(), '_bespoke_product_type', true ) ) {
        return 'page-builder';
    }
    return $layout;
} );


/* =========================================================================
   1. PRODUCT DATA TAB
   Adds the "BEspoke Page" tab next to General / Inventory / Shipping in
   the WooCommerce Product Data box.
   ========================================================================= */

add_filter( 'woocommerce_product_data_tabs', 'bespoke_pdp_register_tab' );

function bespoke_pdp_register_tab( $tabs ) {
    $tabs['bespoke_pdp'] = [
        'label'    => 'BEspoke Page',
        'target'   => 'bespoke_pdp_data',
        // Show the tab for every product type. Without these classes
        // WooCommerce's jQuery hides the tab on page load based on the
        // selected product type (Simple / Variable / etc.) — the tab
        // would flash up briefly and then vanish.
        'class'    => [ 'show_if_simple', 'show_if_variable', 'show_if_grouped', 'show_if_external' ],
        'priority' => 25,
    ];
    return $tabs;
}


/* =========================================================================
   2. TAB CONTENT
   The fields the site owner fills in per product. Two parts:
     - Simple text fields (eyebrow, subtitle, price suffix)
     - Repeatable rows (sizing chart, at-a-glance)
   ========================================================================= */

add_action( 'woocommerce_product_data_panels', 'bespoke_pdp_render_panel' );

function bespoke_pdp_render_panel() {
    global $post;
    if ( ! $post ) return;

    $eyebrow      = get_post_meta( $post->ID, '_bespoke_eyebrow',      true );
    $subtitle     = get_post_meta( $post->ID, '_bespoke_subtitle',     true );
    $price_suffix = get_post_meta( $post->ID, '_bespoke_price_suffix', true );
    $sizing       = get_post_meta( $post->ID, '_bespoke_sizing_chart', true );
    $glance       = get_post_meta( $post->ID, '_bespoke_at_a_glance',  true );
    $cust_sizes   = get_post_meta( $post->ID, '_bespoke_customiser_sizes', true );
    if ( ! is_array( $sizing ) ) $sizing = [];
    if ( ! is_array( $glance ) ) $glance = [];
    if ( ! is_array( $cust_sizes ) ) $cust_sizes = [];

    // Sizing-chart column headings (blank = column hidden on the front end).
    $sizing_headers = get_post_meta( $post->ID, '_bespoke_sizing_headers', true );
    if ( ! is_array( $sizing_headers ) ) $sizing_headers = [];
    $sh_defaults = [ 'size' => 'Size', 'age' => 'Age', 'height' => 'Height', 'dimensions' => 'Dimensions (W × H)' ];
    $sh = [];
    foreach ( $sh_defaults as $sh_k => $sh_def ) {
        $sh[ $sh_k ] = array_key_exists( $sh_k, $sizing_headers ) ? $sizing_headers[ $sh_k ] : $sh_def;
    }

    ?>
    <div id="bespoke_pdp_data" class="panel woocommerce_options_panel show_if_simple show_if_variable show_if_grouped show_if_external">

        <div class="options_group">
            <p style="padding:8px 12px;margin:0;background:#f0f6fc;border-left:3px solid #2271b1;">
                <strong>What this tab does:</strong> these fields populate the redesigned product page (above the customiser).
                Drop the matching shortcodes into your Elementor template — they pull from these fields automatically.
            </p>
            <p style="padding:8px 12px;margin:8px 0 0;">
                <strong>Photo strip:</strong> the moving row of photos under the customiser shows this product's
                <em>Product gallery</em> photos (the box under "Product image" in the right-hand column), in the order set there.
                Give each photo alt text in the Media Library. No gallery photos = no strip.
            </p>
        </div>

        <!-- ── Simple text fields ─────────────────────────────────────────── -->
        <div class="options_group">
            <?php
            woocommerce_wp_text_input( [
                'id'          => '_bespoke_eyebrow',
                'label'       => 'Eyebrow text',
                'placeholder' => 'THE CUSTOMISER',
                'description' => 'Small green label above the title. Shortcode: <code>[bespoke_eyebrow]</code>',
                'desc_tip'    => false,
                'value'       => $eyebrow,
            ] );
            woocommerce_wp_textarea_input( [
                'id'          => '_bespoke_subtitle',
                'label'       => 'Subtitle',
                'placeholder' => 'Add your club crest, name & number. Sizes to suit all and lightweight. Designed and made in Hampshire — 3-5 day turnaround.',
                'description' => 'Short paragraph under the title. Shortcode: <code>[bespoke_subtitle]</code>',
                'desc_tip'    => false,
                'value'       => $subtitle,
                'rows'        => 3,
            ] );
            woocommerce_wp_text_input( [
                'id'          => '_bespoke_price_suffix',
                'label'       => 'Price suffix',
                'placeholder' => 'PER PAIR · INC. VAT',
                'description' => 'Caption that sits below the price. Shortcode: <code>[bespoke_price_suffix]</code>',
                'desc_tip'    => false,
                'value'       => $price_suffix,
            ] );
            ?>
        </div>

        <!-- ── Customiser size buttons repeater ───────────────────────────── -->
        <div class="options_group">
            <p style="padding:0 12px;"><strong>Customiser size buttons</strong> — the size options shown <em>inside the customiser</em> (the S / M / L selector on the Badge step). Each row is one button: a short <strong>Size</strong> label plus two optional description lines. Leave all rows empty to fall back to the default S / M / L.</p>

            <table class="widefat striped bespoke-pdp-repeater" id="bespoke-pdp-sizes" style="margin:0 12px;width:calc(100% - 24px);">
                <thead>
                    <tr>
                        <th style="width:90px;">Size</th>
                        <th>Line 1</th>
                        <th>Line 2</th>
                        <th style="width:60px;"></th>
                    </tr>
                </thead>
                <tbody class="bespoke-pdp-rows" data-prefix="_bespoke_customiser_sizes">
                    <?php
                    if ( empty( $cust_sizes ) ) $cust_sizes = [ [], [], [] ]; // empty starter rows
                    foreach ( $cust_sizes as $i => $row ) {
                        bespoke_pdp_render_size_button_row( $i, $row );
                    }
                    ?>
                </tbody>
            </table>
            <p style="padding:6px 12px;">
                <button type="button" class="button bespoke-pdp-add" data-target="#bespoke-pdp-sizes .bespoke-pdp-rows" data-template="sizes">+ Add size</button>
            </p>
        </div>

        <!-- ── Sizing chart repeater ──────────────────────────────────────── -->
        <div class="options_group">
            <p style="padding:0 12px;"><strong>Sizing chart</strong> — rows shown in the "How they measure up" table.
                Shortcode: <code>[bespoke_sizing_chart]</code>. Leave empty rows to remove.</p>

            <p style="padding:0 12px;margin-bottom:2px;"><strong>Column headings</strong> — labels for the columns on the front-end table. <em>Leave a heading blank to hide that whole column.</em> The four columns in the rows below fill these in order.</p>
            <p style="padding:0 12px 4px;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
                <label style="flex:1;min-width:110px;font-size:11px;color:#666;">Column 1<br/><input type="text" style="width:100%;" name="_bespoke_sizing_headers[size]"       value="<?php echo esc_attr( $sh['size'] ); ?>"       placeholder="Size"/></label>
                <label style="flex:1;min-width:110px;font-size:11px;color:#666;">Column 2<br/><input type="text" style="width:100%;" name="_bespoke_sizing_headers[age]"        value="<?php echo esc_attr( $sh['age'] ); ?>"        placeholder="Age"/></label>
                <label style="flex:1;min-width:110px;font-size:11px;color:#666;">Column 3<br/><input type="text" style="width:100%;" name="_bespoke_sizing_headers[height]"     value="<?php echo esc_attr( $sh['height'] ); ?>"     placeholder="Height"/></label>
                <label style="flex:1;min-width:130px;font-size:11px;color:#666;">Column 4<br/><input type="text" style="width:100%;" name="_bespoke_sizing_headers[dimensions]" value="<?php echo esc_attr( $sh['dimensions'] ); ?>" placeholder="Dimensions (W × H)"/></label>
            </p>

            <table class="widefat striped bespoke-pdp-repeater" id="bespoke-pdp-sizing" style="margin:0 12px;width:calc(100% - 24px);">
                <thead>
                    <tr>
                        <th style="width:80px;">Size</th>
                        <th>Age</th>
                        <th>Height</th>
                        <th>Dimensions</th>
                        <th style="width:60px;"></th>
                    </tr>
                </thead>
                <tbody class="bespoke-pdp-rows" data-prefix="_bespoke_sizing_chart">
                    <?php
                    if ( empty( $sizing ) ) $sizing = [ [], [], [] ]; // 3 starter rows
                    foreach ( $sizing as $i => $row ) {
                        bespoke_pdp_render_sizing_row( $i, $row );
                    }
                    ?>
                </tbody>
            </table>
            <p style="padding:6px 12px;">
                <button type="button" class="button bespoke-pdp-add" data-target="#bespoke-pdp-sizing .bespoke-pdp-rows" data-template="sizing">+ Add row</button>
            </p>
        </div>

        <!-- ── At a glance repeater ───────────────────────────────────────── -->
        <div class="options_group">
            <p style="padding:0 12px;"><strong>At a glance</strong> — rows shown in the sidebar of the description tab.
                Shortcode: <code>[bespoke_at_a_glance]</code>. Leave empty rows to remove.</p>

            <table class="widefat striped bespoke-pdp-repeater" id="bespoke-pdp-glance" style="margin:0 12px;width:calc(100% - 24px);">
                <thead>
                    <tr>
                        <th style="width:30%;">Label</th>
                        <th>Value</th>
                        <th style="width:60px;"></th>
                    </tr>
                </thead>
                <tbody class="bespoke-pdp-rows" data-prefix="_bespoke_at_a_glance">
                    <?php
                    if ( empty( $glance ) ) {
                        // Empty starter rows, with grey hints to show the shape.
                        //
                        // These used to be filled in with real text ("FA-safety
                        // approved", "Sold as a pair"), and that text saved as
                        // the product's own the first time Update was pressed.
                        // Found on 12 products in the 13 Sep 2026 copy audit,
                        // mugs and trophies included. Placeholders never
                        // submit, and the save handler drops empty rows, so an
                        // untouched box now stays empty.
                        $glance_hints = [
                            [ 'Print',     'e.g. Full colour, dyed into the fabric' ],
                            [ 'Quantity',  'e.g. Sold individually - No MOQ' ],
                            [ 'Lead time', 'e.g. 3-5 working days' ],
                            [ 'Made in',   'e.g. Hampshire, UK' ],
                        ];
                        foreach ( $glance_hints as $i => $hint ) {
                            bespoke_pdp_render_glance_row( $i, [], $hint );
                        }
                    } else {
                        foreach ( $glance as $i => $row ) {
                            bespoke_pdp_render_glance_row( $i, $row );
                        }
                    }
                    ?>
                </tbody>
            </table>
            <p style="padding:6px 12px;">
                <button type="button" class="button bespoke-pdp-add" data-target="#bespoke-pdp-glance .bespoke-pdp-rows" data-template="glance">+ Add row</button>
            </p>
        </div>

        <!-- Templates used by the JS to spawn new empty rows -->
        <script type="text/template" id="bespoke-pdp-tmpl-sizing">
            <?php bespoke_pdp_render_sizing_row( '__INDEX__', [] ); ?>
        </script>
        <script type="text/template" id="bespoke-pdp-tmpl-glance">
            <?php bespoke_pdp_render_glance_row( '__INDEX__', [] ); ?>
        </script>
        <script type="text/template" id="bespoke-pdp-tmpl-sizes">
            <?php bespoke_pdp_render_size_button_row( '__INDEX__', [] ); ?>
        </script>

        <script>
        jQuery(function($){
            // Renumber inputs so saved POST keys stay 0..n contiguous.
            function renumber( $tbody, prefix ){
                $tbody.find('tr').each(function(i){
                    $(this).find('input,textarea').each(function(){
                        var name = $(this).attr('data-key');
                        if (name) {
                            $(this).attr('name', prefix + '[' + i + '][' + name + ']');
                        }
                    });
                });
            }

            // Add row
            $(document).on('click', '.bespoke-pdp-add', function(e){
                e.preventDefault();
                var sel  = $(this).data('target');
                var tmpl = $('#bespoke-pdp-tmpl-' + $(this).data('template')).html();
                var $tbody = $(sel);
                var idx = $tbody.find('tr').length;
                var html = tmpl.replace(/__INDEX__/g, idx);
                $tbody.append(html);
                renumber( $tbody, $tbody.data('prefix') );
            });

            // Remove row
            $(document).on('click', '.bespoke-pdp-remove', function(e){
                e.preventDefault();
                var $tbody = $(this).closest('tbody');
                $(this).closest('tr').remove();
                renumber( $tbody, $tbody.data('prefix') );
            });
        });
        </script>
    </div>
    <?php
}

/**
 * Render one row of the sizing chart repeater.
 */
function bespoke_pdp_render_sizing_row( $i, $row ) {
    $size = esc_attr( $row['size'] ?? '' );
    $age  = esc_attr( $row['age']  ?? '' );
    $hgt  = esc_attr( $row['height'] ?? '' );
    $dim  = esc_attr( $row['dimensions'] ?? '' );
    ?>
    <tr>
        <td><input type="text" data-key="size"       name="_bespoke_sizing_chart[<?php echo esc_attr( $i ); ?>][size]"       value="<?php echo $size; ?>" placeholder="S"/></td>
        <td><input type="text" data-key="age"        name="_bespoke_sizing_chart[<?php echo esc_attr( $i ); ?>][age]"        value="<?php echo $age;  ?>" placeholder="Age 5–8"/></td>
        <td><input type="text" data-key="height"     name="_bespoke_sizing_chart[<?php echo esc_attr( $i ); ?>][height]"     value="<?php echo $hgt;  ?>" placeholder='Up to 4&apos;5"'/></td>
        <td><input type="text" data-key="dimensions" name="_bespoke_sizing_chart[<?php echo esc_attr( $i ); ?>][dimensions]" value="<?php echo $dim;  ?>" placeholder='9.0 × 14.0 cm'/></td>
        <td><button type="button" class="button-link bespoke-pdp-remove" style="color:#a00;">Remove</button></td>
    </tr>
    <?php
}

/**
 * Render one row of the at-a-glance repeater.
 *
 * $hint is the [ label, value ] pair of grey placeholders. The default suits
 * a row added with "+ Add row"; the empty-box starter rows pass their own.
 */
function bespoke_pdp_render_glance_row( $i, $row, $hint = [ 'Lead time', 'e.g. 3-5 working days' ] ) {
    $label = esc_attr( $row['label'] ?? '' );
    $value = esc_attr( $row['value'] ?? '' );
    ?>
    <tr>
        <td><input type="text" data-key="label" name="_bespoke_at_a_glance[<?php echo esc_attr( $i ); ?>][label]" value="<?php echo $label; ?>" placeholder="<?php echo esc_attr( $hint[0] ); ?>"/></td>
        <td><input type="text" data-key="value" name="_bespoke_at_a_glance[<?php echo esc_attr( $i ); ?>][value]" value="<?php echo $value; ?>" placeholder="<?php echo esc_attr( $hint[1] ); ?>"/></td>
        <td><button type="button" class="button-link bespoke-pdp-remove" style="color:#a00;">Remove</button></td>
    </tr>
    <?php
}

/**
 * Render one row of the customiser size-buttons repeater.
 */
function bespoke_pdp_render_size_button_row( $i, $row ) {
    $label = esc_attr( $row['label'] ?? '' );
    $line1 = esc_attr( $row['line1'] ?? '' );
    $line2 = esc_attr( $row['line2'] ?? '' );
    ?>
    <tr>
        <td><input type="text" data-key="label" name="_bespoke_customiser_sizes[<?php echo esc_attr( $i ); ?>][label]" value="<?php echo $label; ?>" placeholder="S"/></td>
        <td><input type="text" data-key="line1" name="_bespoke_customiser_sizes[<?php echo esc_attr( $i ); ?>][line1]" value="<?php echo $line1; ?>" placeholder="Age 5–8"/></td>
        <td><input type="text" data-key="line2" name="_bespoke_customiser_sizes[<?php echo esc_attr( $i ); ?>][line2]" value="<?php echo $line2; ?>" placeholder='Up to 4&apos;5"'/></td>
        <td><button type="button" class="button-link bespoke-pdp-remove" style="color:#a00;">Remove</button></td>
    </tr>
    <?php
}


/* =========================================================================
   3. SAVE
   Stores all the BEspoke Page fields when the product is saved.
   ========================================================================= */

add_action( 'woocommerce_process_product_meta', 'bespoke_pdp_save_panel' );

function bespoke_pdp_save_panel( $post_id ) {
    // Defence-in-depth gate. WC's save flow capability-checks before
    // firing woocommerce_process_product_meta, but explicit checks
    // protect us if this is ever called from another code path.
    if ( ! current_user_can( 'edit_post', $post_id ) ) return;
    if ( get_post_type( $post_id ) !== 'product' )    return;
    // Simple text fields
    update_post_meta( $post_id, '_bespoke_eyebrow',
        sanitize_text_field( wp_unslash( $_POST['_bespoke_eyebrow'] ?? '' ) )
    );
    update_post_meta( $post_id, '_bespoke_subtitle',
        sanitize_textarea_field( wp_unslash( $_POST['_bespoke_subtitle'] ?? '' ) )
    );
    update_post_meta( $post_id, '_bespoke_price_suffix',
        sanitize_text_field( wp_unslash( $_POST['_bespoke_price_suffix'] ?? '' ) )
    );

    // Sizing chart — drop fully-empty rows so the saved array stays clean
    $sizing_raw = isset( $_POST['_bespoke_sizing_chart'] ) ? (array) $_POST['_bespoke_sizing_chart'] : [];
    $sizing = [];
    foreach ( $sizing_raw as $row ) {
        $entry = [
            'size'       => sanitize_text_field( wp_unslash( $row['size']       ?? '' ) ),
            'age'        => sanitize_text_field( wp_unslash( $row['age']        ?? '' ) ),
            'height'     => sanitize_text_field( wp_unslash( $row['height']     ?? '' ) ),
            'dimensions' => sanitize_text_field( wp_unslash( $row['dimensions'] ?? '' ) ),
        ];
        if ( $entry['size'] || $entry['age'] || $entry['height'] || $entry['dimensions'] ) {
            $sizing[] = $entry;
        }
    }
    update_post_meta( $post_id, '_bespoke_sizing_chart', $sizing );

    // Sizing-chart column headings (blank heading = column hidden on the front end)
    $sh_raw = isset( $_POST['_bespoke_sizing_headers'] ) ? (array) $_POST['_bespoke_sizing_headers'] : [];
    $sizing_headers = [];
    foreach ( [ 'size', 'age', 'height', 'dimensions' ] as $sh_k ) {
        $sizing_headers[ $sh_k ] = sanitize_text_field( wp_unslash( $sh_raw[ $sh_k ] ?? '' ) );
    }
    update_post_meta( $post_id, '_bespoke_sizing_headers', $sizing_headers );

    // At a glance — same cleanup
    $glance_raw = isset( $_POST['_bespoke_at_a_glance'] ) ? (array) $_POST['_bespoke_at_a_glance'] : [];
    $glance = [];
    foreach ( $glance_raw as $row ) {
        $entry = [
            'label' => sanitize_text_field( wp_unslash( $row['label'] ?? '' ) ),
            'value' => sanitize_text_field( wp_unslash( $row['value'] ?? '' ) ),
        ];
        if ( $entry['label'] || $entry['value'] ) {
            $glance[] = $entry;
        }
    }
    update_post_meta( $post_id, '_bespoke_at_a_glance', $glance );

    // Customiser size buttons — keep only rows that have a Size label
    $sizes_raw  = isset( $_POST['_bespoke_customiser_sizes'] ) ? (array) $_POST['_bespoke_customiser_sizes'] : [];
    $cust_sizes = [];
    foreach ( $sizes_raw as $row ) {
        $entry = [
            'label' => sanitize_text_field( wp_unslash( $row['label'] ?? '' ) ),
            'line1' => sanitize_text_field( wp_unslash( $row['line1'] ?? '' ) ),
            'line2' => sanitize_text_field( wp_unslash( $row['line2'] ?? '' ) ),
        ];
        if ( $entry['label'] !== '' ) {
            $cust_sizes[] = $entry;
        }
    }
    update_post_meta( $post_id, '_bespoke_customiser_sizes', $cust_sizes );
}


/* =========================================================================
   4. SHORTCODES
   All five auto-detect the current product (via global $product or $post),
   so the site owner only needs to drop the bare shortcode into Elementor —
   no per-product parameters required.
   ========================================================================= */

/**
 * Internal helper — resolve the WooCommerce product ID this shortcode is
 * being rendered for. Order of preference:
 *   1. Explicit product_id attribute (for manual placement)
 *   2. Current WC product (global)
 *   3. Current post (if it's a product type)
 */
function bespoke_pdp_get_product_id( $atts ) {
    if ( ! empty( $atts['product_id'] ) ) {
        return intval( $atts['product_id'] );
    }
    global $product, $post;
    if ( $product instanceof WC_Product ) {
        return $product->get_id();
    }
    if ( $post instanceof WP_Post && $post->post_type === 'product' ) {
        return $post->ID;
    }
    return 0;
}

/* --------- [bespoke_eyebrow] -------------------------------------------- */
add_shortcode( 'bespoke_eyebrow', function( $atts ) {
    $atts = shortcode_atts( [ 'product_id' => '' ], $atts );
    $pid = bespoke_pdp_get_product_id( $atts );
    if ( ! $pid ) return '';
    $value = get_post_meta( $pid, '_bespoke_eyebrow', true );
    if ( ! $value ) return '';
    return '<div class="bs-eyebrow">' . esc_html( $value ) . '</div>';
} );

/* --------- [bespoke_subtitle] ------------------------------------------- */
add_shortcode( 'bespoke_subtitle', function( $atts ) {
    $atts = shortcode_atts( [ 'product_id' => '' ], $atts );
    $pid = bespoke_pdp_get_product_id( $atts );
    if ( ! $pid ) return '';
    $value = get_post_meta( $pid, '_bespoke_subtitle', true );
    if ( ! $value ) return '';
    // Convert line breaks to <br> so the user can lay out 2-line subtitles.
    return '<div class="bs-subtitle">' . nl2br( esc_html( $value ) ) . '</div>';
} );

/* --------- [bespoke_price_suffix] --------------------------------------- */
add_shortcode( 'bespoke_price_suffix', function( $atts ) {
    $atts = shortcode_atts( [ 'product_id' => '' ], $atts );
    $pid = bespoke_pdp_get_product_id( $atts );
    if ( ! $pid ) return '';
    $value = get_post_meta( $pid, '_bespoke_price_suffix', true );
    // BEspoke isn't VAT-registered (Nick, 29 Oct 2026), so "· inc. VAT" comes
    // off every caption ("Per pair · inc. VAT" → "Per pair"). The saved
    // wording is left as it is; if the shop ever registers, delete this line.
    $value = trim( preg_replace( '/\s*[·•|,\-–—]?\s*inc(?:l(?:uding)?)?\.?\s*VAT\b\.?/iu', '', (string) $value ) );
    if ( ! $value ) return '';
    return '<div class="bs-price-suffix">' . esc_html( $value ) . '</div>';
} );

/* --------- [bespoke_sizing_chart] --------------------------------------- */
add_shortcode( 'bespoke_sizing_chart', function( $atts ) {
    $atts = shortcode_atts( [
        'product_id' => '',
        'eyebrow'    => 'SPEC / SIZING',
        'title'      => 'How they measure up.',
        // No caption by default. The old one ("...against a pair you already
        // own") only suited pairs, and Nick dropped it on 13 Sep 2026. A caption
        // can still be passed in the shortcode if a product ever needs one.
        'caption'    => '',
    ], $atts );
    $pid = bespoke_pdp_get_product_id( $atts );
    if ( ! $pid ) return '';
    $rows = get_post_meta( $pid, '_bespoke_sizing_chart', true );
    if ( ! is_array( $rows ) || empty( $rows ) ) return '';

    // Column headings (admin "Column headings" fields). A blank heading hides
    // that whole column. Fall back to the shin-pad defaults when unset.
    $headers = get_post_meta( $pid, '_bespoke_sizing_headers', true );
    if ( ! is_array( $headers ) ) $headers = [];
    $defaults = [ 'size' => 'Size', 'age' => 'Age', 'height' => 'Height', 'dimensions' => 'Dimensions (W × H)' ];
    $cols = [];
    foreach ( $defaults as $key => $def ) {
        $label = array_key_exists( $key, $headers ) ? $headers[ $key ] : $def;
        if ( $label !== '' ) $cols[ $key ] = $label;
    }
    if ( empty( $cols ) ) return '';

    ob_start();
    ?>
    <section class="bs-sizing-chart">
        <div class="bs-sizing-chart__head"><?php echo esc_html( $atts['eyebrow'] ); ?></div>
        <div class="bs-sizing-chart__topline">
            <h2 class="bs-sizing-chart__title"><?php echo esc_html( $atts['title'] ); ?></h2>
            <?php if ( $atts['caption'] !== '' ) : ?>
                <p class="bs-sizing-chart__caption"><?php echo esc_html( $atts['caption'] ); ?></p>
            <?php endif; ?>
        </div>
        <div class="bs-sizing-chart__scroll">
        <table class="bs-sizing-chart__table">
            <thead>
                <tr>
                    <?php foreach ( $cols as $col_key => $col_label ) : ?>
                        <th><?php echo esc_html( $col_label ); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $rows as $row ) : ?>
                    <tr>
                        <?php foreach ( $cols as $col_key => $col_label ) : ?>
                            <td><?php if ( $col_key === 'size' ) : ?><span class="bs-size-pill"><?php echo esc_html( $row['size'] ?? '' ); ?></span><?php else : ?><?php echo esc_html( $row[ $col_key ] ?? '' ); ?><?php endif; ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>
    <?php
    return ob_get_clean();
} );

/* --------- [bespoke_at_a_glance] ---------------------------------------- */
add_shortcode( 'bespoke_at_a_glance', function( $atts ) {
    $atts = shortcode_atts( [
        'product_id' => '',
        'label'      => 'At a glance',
    ], $atts );
    $pid = bespoke_pdp_get_product_id( $atts );
    if ( ! $pid ) return '';
    $rows = get_post_meta( $pid, '_bespoke_at_a_glance', true );
    if ( ! is_array( $rows ) || empty( $rows ) ) return '';

    ob_start();
    ?>
    <aside class="bs-sidebar">
        <div class="bs-sidebar__label"><?php echo esc_html( $atts['label'] ); ?></div>
        <?php foreach ( $rows as $row ) : ?>
            <div class="bs-sidebar__row">
                <span class="k"><?php echo esc_html( $row['label'] ?? '' ); ?></span>
                <span class="v"><?php echo esc_html( $row['value'] ?? '' ); ?></span>
            </div>
        <?php endforeach; ?>
    </aside>
    <?php
    return ob_get_clean();
} );

/* --------- [bespoke_photos] ----------------------------------------------
 * The moving photo strip directly under the customiser (Nick, 10 Nov 2026,
 * boot stickers first). It shows the product's "Product gallery" photos:
 * the WooCommerce box under the main product image, in the order set there,
 * so any product gets a strip by adding photos to that box. Customiser
 * pages hide WooCommerce's own gallery (the customiser takes its place), so
 * this is the only place those photos show on the page. The main product
 * image stays the picture for the shop, Google and social links and is not
 * repeated here. A product with no gallery photos prints nothing.
 *
 * The strip drifts slowly left on its own, like the green ticker. It stops
 * while a mouse is over it, while a button has keyboard focus, and for a
 * few seconds after a drag or a swipe. It can be dragged either way, the
 * arrows step one photo at a time, and the pause button stops it for good.
 * People whose device asks for less motion get a still strip they can drag
 * or step through. Without JavaScript it is a row that scrolls sideways.
 *
 * Only the first set of photos is printed. The script copies the set until
 * the strip is wider than the screen, so it never shows a gap; the copies
 * are hidden from screen readers and have empty alt text, so each photo is
 * read out once.
 */
add_shortcode( 'bespoke_photos', function( $atts ) {
    $atts    = shortcode_atts( [ 'product_id' => '' ], $atts );
    $pid     = bespoke_pdp_get_product_id( $atts );
    $product = $pid ? wc_get_product( $pid ) : null;
    if ( ! $product ) return '';

    $ids = array_values( array_filter(
        array_map( 'intval', (array) $product->get_gallery_image_ids() ),
        'wp_attachment_is_image'
    ) );
    if ( ! $ids ) return '';

    $name = $product->get_name();
    // Inline icons, so the buttons need no icon font.
    $svg = function( $path ) {
        return '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="' . $path . '" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    };

    ob_start();
    ?>
    <section class="bs-photos" data-bs-photos aria-label="<?php echo esc_attr( 'Photos of ' . $name ); ?>">
        <div class="bs-photos__viewport">
            <ul class="bs-photos__track">
                <?php foreach ( $ids as $id ) :
                    $alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
                    ?>
                    <li class="bs-photos__item"><?php
                        echo wp_get_attachment_image( $id, 'woocommerce_single', false, [
                            // no-lazyload / skip-lazy: lazy-load plugins (Smush here)
                            // leave these alone; the strip script loads them itself.
                            'class'     => 'bs-photos__img no-lazyload skip-lazy',
                            'alt'       => $alt !== '' ? $alt : $name,
                            'loading'   => 'lazy',
                            'decoding'  => 'async',
                            // Tiles are 320px wide (220px on phones), see bespoke-product-page.css §16.
                            'sizes'     => '(max-width: 900px) 220px, 320px',
                            'draggable' => 'false',
                        ] );
                    ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="bs-photos__controls">
            <button type="button" class="bs-photos__btn" data-bs-photos-step="-1" aria-label="Previous photo"><?php echo $svg( 'M15 5l-7 7 7 7' ); ?></button>
            <?php /* The button's name is hidden text, not an aria-label the script swaps,
                     so TranslatePress translates both the pause and the play wording. */ ?>
            <button type="button" class="bs-photos__btn" data-bs-photos-pause><span class="bs-photos__icon-pause"><?php echo $svg( 'M9 6v12M15 6v12' ); ?><span class="bs-photos__sr">Pause the photos</span></span><span class="bs-photos__icon-play"><?php echo $svg( 'M8 5.5v13l10-6.5z' ); ?><span class="bs-photos__sr">Play the photos</span></span></button>
            <button type="button" class="bs-photos__btn" data-bs-photos-step="1" aria-label="Next photo"><?php echo $svg( 'M9 5l7 7-7 7' ); ?></button>
        </div>
    </section>
    <?php
    static $script_done = false;
    if ( ! $script_done ) {
        $script_done = true;
        bespoke_pdp_photos_script();
    }
    return ob_get_clean();
} );

/**
 * The strip's script, printed once after the first strip. No jQuery.
 */
function bespoke_pdp_photos_script() {
    ?>
    <script>
    (function () {
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var SPEED = 28; // pixels a second, a slow drift

        function setUp(root) {
            if (root.bsPhotos) return;
            root.bsPhotos = true;
            var vp = root.querySelector('.bs-photos__viewport');
            var track = root.querySelector('.bs-photos__track');
            var originals = Array.prototype.slice.call(track.children);
            if (!vp || !originals.length) return;
            root.classList.add('is-live');

            var setW = 0, step = 0, pos = 0, edge = 0, started = false;
            var userPaused = reduce, hover = false, focused = false, holdUntil = 0, onScreen = true;
            var drag = null, glide = null, last = 0;
            var pauseBtn = root.querySelector('[data-bs-photos-pause]');

            function wrap(p) { return setW ? ((p % setW) + setW) % setW : 0; }
            function render() { track.style.transform = 'translate3d(' + (-pos).toFixed(2) + 'px,0,0)'; }

            // Measure one set, then copy it until the window can never run out.
            function layout() {
                Array.prototype.slice.call(track.querySelectorAll('[data-bs-copy]')).forEach(function (n) { n.remove(); });
                var gap = parseFloat(getComputedStyle(track).columnGap) || 0;
                var first = originals[0], lastItem = originals[originals.length - 1];
                var ratio = setW ? pos / setW : 0;
                setW = lastItem.offsetLeft + lastItem.offsetWidth + gap - first.offsetLeft;
                step = first.offsetWidth + gap;
                if (!setW) return;
                var copies = 1 + Math.ceil(vp.clientWidth / setW);
                for (var c = 0; c < copies; c++) {
                    originals.forEach(function (li) {
                        var k = li.cloneNode(true);
                        k.setAttribute('data-bs-copy', '');
                        k.setAttribute('aria-hidden', 'true');
                        var im = k.querySelector('img');
                        if (im) im.setAttribute('alt', '');
                        track.appendChild(k);
                    });
                }
                // Where the page's content starts, measured from the strip's left
                // edge (the strip runs the full width of the screen).
                var shell = root.closest('.bs-shell');
                edge = shell ? Math.max(0, shell.getBoundingClientRect().left + (parseFloat(getComputedStyle(shell).paddingLeft) || 0) - vp.getBoundingClientRect().left) : 0;
                if (!started) {
                    // Line the first photo up with the content edge, with the
                    // last photos of the set already waiting to its left.
                    pos = wrap(-edge);
                    started = true;
                } else {
                    pos = wrap(ratio * setW);
                }
                render();
            }

            function moving() {
                return !userPaused && !hover && !focused && !drag && onScreen && Date.now() > holdUntil && !document.hidden;
            }

            function frame(t) {
                requestAnimationFrame(frame);
                // Capped so a long gap between frames (a busy phone, a tab
                // switch) can't make the strip jump.
                var dt = last ? Math.min(t - last, 250) : 0;
                last = t;
                if (glide) {
                    var k = Math.min(1, (t - glide.t0) / glide.dur);
                    var e = 1 - Math.pow(1 - k, 3);
                    pos = wrap(glide.from + (glide.to - glide.from) * e);
                    if (k >= 1) glide = null;
                    render();
                    return;
                }
                if (moving()) {
                    pos = wrap(pos + SPEED * dt / 1000);
                    render();
                }
            }

            // Drag and swipe. touch-action: pan-y (CSS) leaves up-and-down to
            // the page, so a sideways swipe moves the strip and a scroll still
            // scrolls. A drag only starts after 5px, so a tap stays a tap.
            vp.addEventListener('pointerdown', function (e) {
                if (e.pointerType === 'mouse' && e.button !== 0) return;
                glide = null;
                drag = { id: e.pointerId, x: e.clientX, from: pos, moved: false };
            });
            vp.addEventListener('pointermove', function (e) {
                if (!drag || e.pointerId !== drag.id) return;
                if (e.pointerType === 'mouse' && !e.buttons) { endDrag(); return; }
                var dx = e.clientX - drag.x;
                if (!drag.moved) {
                    if (Math.abs(dx) < 5) return;
                    drag.moved = true;
                    root.classList.add('is-dragging');
                    try { vp.setPointerCapture(e.pointerId); } catch (err) {}
                }
                pos = wrap(drag.from - dx);
                render();
            });
            function endDrag() {
                if (!drag) return;
                drag = null;
                holdUntil = Date.now() + 3000;
                root.classList.remove('is-dragging');
            }
            // Ends on the window, not the strip: a press that never moved 5px
            // has no pointer capture, and letting go outside the strip must
            // still end it, or the strip would stay stopped.
            window.addEventListener('pointerup', function (e) { if (drag && e.pointerId === drag.id) endDrag(); });
            window.addEventListener('pointercancel', function (e) { if (drag && e.pointerId === drag.id) endDrag(); });
            window.addEventListener('blur', endDrag);
            vp.addEventListener('lostpointercapture', endDrag);

            root.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') hover = true; });
            root.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') hover = false; });
            // Keyboard focus only: a click or a tap on a button also focuses it,
            // and that would leave the strip stopped until the next click.
            root.addEventListener('focusin', function (e) {
                try { focused = e.target.matches(':focus-visible'); } catch (err) { focused = false; }
            });
            root.addEventListener('focusout', function (e) { if (!root.contains(e.relatedTarget)) focused = false; });

            Array.prototype.forEach.call(root.querySelectorAll('[data-bs-photos-step]'), function (b) {
                b.addEventListener('click', function () {
                    var dir = parseFloat(b.getAttribute('data-bs-photos-step')) || 1;
                    var from = glide ? glide.to : pos;
                    // Move to the next whole photo that way, lined up with the
                    // content edge.
                    var base = (from + edge) / step;
                    var to = (dir > 0 ? Math.floor(base + 0.001) + 1 : Math.ceil(base - 0.001) - 1) * step - edge;
                    glide = { from: from, to: to, t0: performance.now(), dur: 450 };
                    holdUntil = Date.now() + 3000;
                });
            });

            function showPause() {
                // The CSS shows the pause or the play icon, and its hidden wording.
                root.classList.toggle('is-paused', userPaused);
            }
            if (pauseBtn) pauseBtn.addEventListener('click', function () { userPaused = !userPaused; showPause(); });
            showPause();

            // Load every photo once the strip is near the screen: copies sit
            // outside the clipped strip and would otherwise load late and blank.
            // Smush's lazy load (lazysizes) also swaps each photo for a blank
            // placeholder until it judges the photo on screen, which it does late
            // inside the sliding strip, so a photo could show blank for a moment
            // after an arrow press. Load those ones now too.
            // Smush also rewrites sizes to "auto, ...", which only works on lazy
            // images, so an eager one fell back to the full 1500px original.
            // Keep the tile sizes in step with bespoke-product-page.css §16.
            var SIZES = '(max-width: 900px) 220px, 320px';
            function loadAll() {
                Array.prototype.forEach.call(track.querySelectorAll('img'), function (im) {
                    im.loading = 'eager';
                    im.setAttribute('sizes', SIZES);
                    var set = im.getAttribute('data-srcset'), src = im.getAttribute('data-src');
                    if (!set && !src) return;
                    if (set) { im.setAttribute('srcset', set); im.removeAttribute('data-srcset'); }
                    if (src) { im.setAttribute('src', src); im.removeAttribute('data-src'); }
                    im.removeAttribute('data-sizes');
                    // Done by hand, so lazysizes leaves it alone from now on.
                    im.classList.remove('lazyload');
                    im.classList.add('lazyloaded');
                });
            }
            if ('IntersectionObserver' in window) {
                var loaded = false;
                new IntersectionObserver(function (entries) {
                    entries.forEach(function (en) {
                        onScreen = en.isIntersecting;
                    });
                    if (onScreen && !loaded) {
                        loaded = true;
                        loadAll();
                    }
                }, { rootMargin: '400px 0px' }).observe(root);
            } else {
                loadAll();
            }

            var resizeTimer = 0;
            window.addEventListener('resize', function () {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(layout, 150);
            });

            layout();
            requestAnimationFrame(frame);
        }

        function init() {
            Array.prototype.forEach.call(document.querySelectorAll('[data-bs-photos]'), setUp);
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
        else init();
    })();
    </script>
    <?php
}
