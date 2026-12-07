<?php
/**
 * Customiser wording that JavaScript writes as the customer works.
 *
 * TranslatePress can only translate text that arrives in the page's HTML. The
 * customiser builds much of its interface while the customer clicks — the
 * font dropdown, the badge cards, the extra text boxes, the message when an
 * upload fails — and none of that wording reaches TranslatePress on its own.
 *
 * Every string here goes through __(), which TranslatePress does pick up
 * (Translate Site → String Translation, or automatically). The result is
 * handed to the page as window.BESPOKE_I18N, and bespokeT() in
 * customiser.html looks each string up by its English text, falling back to
 * the English already in the script when there's no translation.
 *
 * WHAT THIS MUST NEVER TOUCH: the values the ORDER takes. Sizes, band thickness,
 * print options and font names must reach WooCommerce in English, or the
 * variation matcher stops finding the right price and production gets a spec it
 * can't read. The script keeps those in S and BG_VARIANT_LABELS, and only the
 * wording on screen goes through bespokeT().
 *
 * @package BEspoke_Customiser
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * English wording => its translation for the current language, only the
 * strings a translation actually changed (the script's own English stands in
 * for the rest).
 *
 * @return array<string,string>
 */
function bespoke_customiser_ui_strings() {
	return array_filter(
		bespoke_customiser_ui_strings_all(),
		function ( $translated, $english ) {
			return is_string( $translated ) && $translated !== $english && $translated !== '';
		},
		ARRAY_FILTER_USE_BOTH
	);
}

/**
 * Every customiser string: English => __() of it (the English itself when
 * there's no translation yet).
 *
 * @return array<string,string>
 */
function bespoke_customiser_ui_strings_all() {
	$strings = [

		// ── Badge step: the Left / Right badge cards ──────────────────────
		'Left'                              => __( 'Left', 'bespoke-customiser' ),
		'Right'                             => __( 'Right', 'bespoke-customiser' ),
		'Empty'                             => __( 'Empty', 'bespoke-customiser' ),
		'Your club badge'                   => __( 'Your club badge', 'bespoke-customiser' ),
		'Your second badge'                 => __( 'Your second badge', 'bespoke-customiser' ),
		'Leave the left side empty'         => __( 'Leave the left side empty', 'bespoke-customiser' ),
		'Leave the right side empty'        => __( 'Leave the right side empty', 'bespoke-customiser' ),
		'Change'                            => __( 'Change', 'bespoke-customiser' ),
		'Change club badge'                 => __( 'Change club badge', 'bespoke-customiser' ),
		'Change this badge'                 => __( 'Change this badge', 'bespoke-customiser' ),

		// ── Text step: the font dropdown ──────────────────────────────────
		'Choose a font'                     => __( 'Choose a font', 'bespoke-customiser' ),
		'Font style'                        => __( 'Font style', 'bespoke-customiser' ),

		// ── Text step: extra text boxes ───────────────────────────────────
		'Text box %d'                       => __( 'Text box %d', 'bespoke-customiser' ),
		'Text box %d text'                  => __( 'Text box %d text', 'bespoke-customiser' ),
		'Text box %d size'                  => __( 'Text box %d size', 'bespoke-customiser' ),
		'Remove text box %d'                => __( 'Remove text box %d', 'bespoke-customiser' ),
		'e.g. VICE CAPTAIN or initials'     => __( 'e.g. VICE CAPTAIN or initials', 'bespoke-customiser' ),
		'Colour'                            => __( 'Colour', 'bespoke-customiser' ),
		'Small'                             => __( 'Small', 'bespoke-customiser' ),
		'Large'                             => __( 'Large', 'bespoke-customiser' ),

		// ── Put a deleted badge, name or number back ──────────────────────
		'+ Add left badge'                  => __( '+ Add left badge', 'bespoke-customiser' ),
		'+ Add right badge'                 => __( '+ Add right badge', 'bespoke-customiser' ),
		'+ Add left name'                   => __( '+ Add left name', 'bespoke-customiser' ),
		'+ Add right name'                  => __( '+ Add right name', 'bespoke-customiser' ),
		'+ Add left number'                 => __( '+ Add left number', 'bespoke-customiser' ),
		'+ Add right number'                => __( '+ Add right number', 'bespoke-customiser' ),

		// ── Double-sided armbands: the face switcher ──────────────────────
		'Which side are you designing?'     => __( 'Which side are you designing?', 'bespoke-customiser' ),
		'Outside'                           => __( 'Outside', 'bespoke-customiser' ),
		'Inside'                            => __( 'Inside', 'bespoke-customiser' ),
		'Faces out'                         => __( 'Faces out', 'bespoke-customiser' ),
		'Against the arm'                   => __( 'Against the arm', 'bespoke-customiser' ),
		'Outside face'                      => __( 'Outside face', 'bespoke-customiser' ),
		'Inside face'                       => __( 'Inside face', 'bespoke-customiser' ),

		// ── Review step ───────────────────────────────────────────────────
		'Not added'                         => __( 'Not added', 'bespoke-customiser' ),
		'%s (both sides)'                   => __( '%s (both sides)', 'bespoke-customiser' ),
		'Left: %s · Right: %s'              => __( 'Left: %s · Right: %s', 'bespoke-customiser' ),
		'empty'                             => __( 'empty', 'bespoke-customiser' ),
		'second badge'                      => __( 'second badge', 'bespoke-customiser' ),

		// ── The steps themselves ──────────────────────────────────────────
		'Badge'                             => __( 'Badge', 'bespoke-customiser' ),
		'Name'                              => __( 'Name', 'bespoke-customiser' ),
		// Step names the Next button puts into "Next: add %s →".
		'Text'                              => __( 'Text', 'bespoke-customiser' ),
		'Bottom text'                       => __( 'Bottom text', 'bespoke-customiser' ),
		'Top text'                          => __( 'Top text', 'bespoke-customiser' ),
		'Flag'                              => __( 'Flag', 'bespoke-customiser' ),
		'Details'                           => __( 'Details', 'bespoke-customiser' ),
		'Number'                            => __( 'Number', 'bespoke-customiser' ),
		'Design'                            => __( 'Design', 'bespoke-customiser' ),
		'Colours'                           => __( 'Colours', 'bespoke-customiser' ),
		'Review'                            => __( 'Review', 'bespoke-customiser' ),
		'Done'                              => __( 'Done', 'bespoke-customiser' ),
		'Drag badge · Slider to resize'     => __( 'Drag badge · Slider to resize', 'bespoke-customiser' ),
		'Drag name · Slider to resize'      => __( 'Drag name · Slider to resize', 'bespoke-customiser' ),
		'Drag number · Slider to resize'    => __( 'Drag number · Slider to resize', 'bespoke-customiser' ),
		'Click a design to select'          => __( 'Click a design to select', 'bespoke-customiser' ),
		'Use colour pickers to customise'   => __( 'Use colour pickers to customise', 'bespoke-customiser' ),
		'Review your order'                 => __( 'Review your order', 'bespoke-customiser' ),
		'Add to basket'                     => __( 'Add to basket', 'bespoke-customiser' ),
		'Upload badge or photo'             => __( 'Upload badge or photo', 'bespoke-customiser' ),
		// The small "Step 1…5" above each tab name (CSS reads it from --bcp-step-word).
		'Step'                              => __( 'Step', 'bespoke-customiser' ),

		// ── The button that moves to the next step ────────────────────────
		'Review my design →'                => __( 'Review my design →', 'bespoke-customiser' ),
		'Next: add %s →'                    => __( 'Next: add %s →', 'bespoke-customiser' ),
		'Next: choose design →'             => __( 'Next: choose design →', 'bespoke-customiser' ),
		'Next: choose colours →'            => __( 'Next: choose colours →', 'bespoke-customiser' ),
		'Next →'                            => __( 'Next →', 'bespoke-customiser' ),

		// ── The heading above the band thickness / print / frill buttons ──
		// The order takes the buttons' labels from BG_VARIANT_LABELS in English.
		'Style'                             => __( 'Style', 'bespoke-customiser' ),
		'Band thickness'                    => __( 'Band thickness', 'bespoke-customiser' ),
		'Print'                             => __( 'Print', 'bespoke-customiser' ),
		'Pennant style'                     => __( 'Pennant style', 'bespoke-customiser' ),

		// ── Step labels the script rewrites on every refresh ──
		'Same on both'                       => __( 'Same on both', 'bespoke-customiser' ),
		'Turn off to set each separately'    => __( 'Turn off to set each separately', 'bespoke-customiser' ),
		'LEFT'                               => __( 'LEFT', 'bespoke-customiser' ),
		'RIGHT'                              => __( 'RIGHT', 'bespoke-customiser' ),
		'Text size'                          => __( 'Text size', 'bespoke-customiser' ),
		'Text colour'                        => __( 'Text colour', 'bespoke-customiser' ),
		'Background'                         => __( 'Background', 'bespoke-customiser' ),
		'Main colour'                        => __( 'Main colour', 'bespoke-customiser' ),
		'Leave blank for no text.'           => __( 'Leave blank for no text.', 'bespoke-customiser' ),
		'Leave blank for no number.'         => __( 'Leave blank for no number.', 'bespoke-customiser' ),
		'Drag text to reposition'            => __( 'Drag text to reposition', 'bespoke-customiser' ),
		'Drag number to reposition'          => __( 'Drag number to reposition', 'bespoke-customiser' ),
		'Player name'                        => __( 'Player name', 'bespoke-customiser' ),
		'Squad number'                       => __( 'Squad number', 'bespoke-customiser' ),
		'Same name on both pads'             => __( 'Same name on both pads', 'bespoke-customiser' ),
		'Same number on both pads'           => __( 'Same number on both pads', 'bespoke-customiser' ),
		'Turn off to set each pad separately' => __( 'Turn off to set each pad separately', 'bespoke-customiser' ),
		'Drag name to reposition on each pad' => __( 'Drag name to reposition on each pad', 'bespoke-customiser' ),
		'Drag number to reposition on each pad' => __( 'Drag number to reposition on each pad', 'bespoke-customiser' ),
		'Leave blank for no name on your pads.' => __( 'Leave blank for no name on your pads.', 'bespoke-customiser' ),
		'Leave blank for no number on your pads.' => __( 'Leave blank for no number on your pads.', 'bespoke-customiser' ),
		'Same name on both socks'            => __( 'Same name on both socks', 'bespoke-customiser' ),
		'Same number on both socks'          => __( 'Same number on both socks', 'bespoke-customiser' ),
		'Drag name to reposition'            => __( 'Drag name to reposition', 'bespoke-customiser' ),
		'Leave blank for no name.'           => __( 'Leave blank for no name.', 'bespoke-customiser' ),
		'TEXT'                               => __( 'TEXT', 'bespoke-customiser' ),
		'Your text'                          => __( 'Your text', 'bespoke-customiser' ),
		'Same text on both tags'             => __( 'Same text on both tags', 'bespoke-customiser' ),
		'Name and emergency number'          => __( 'Name and emergency number', 'bespoke-customiser' ),
		'Same details on both tags'          => __( 'Same details on both tags', 'bespoke-customiser' ),
		'Same name on both sleeves'          => __( 'Same name on both sleeves', 'bespoke-customiser' ),
		'Same number on both sleeves'        => __( 'Same number on both sleeves', 'bespoke-customiser' ),

		'Pattern'                            => __( 'Pattern', 'bespoke-customiser' ),
		'Pattern %d'                         => __( 'Pattern %d', 'bespoke-customiser' ),
		'Background Colour'                  => __( 'Background Colour', 'bespoke-customiser' ),
		'Pad background'                     => __( 'Pad background', 'bespoke-customiser' ),

		// ── Band thickness / frill / print buttons (on screen only) ──
		'With Frill'                         => __( 'With Frill', 'bespoke-customiser' ),
		'No Frill'                           => __( 'No Frill', 'bespoke-customiser' ),
		'5cm band'                           => __( '5cm band', 'bespoke-customiser' ),
		'8cm band'                           => __( '8cm band', 'bespoke-customiser' ),
		'Outside Facing'                     => __( 'Outside Facing', 'bespoke-customiser' ),
		'Inside & Outside'                   => __( 'Inside & Outside', 'bespoke-customiser' ),
		'Show me on a'                       => __( 'Show me on a', 'bespoke-customiser' ),
		'Black boot'                         => __( 'Black boot', 'bespoke-customiser' ),
		'White boot'                         => __( 'White boot', 'bespoke-customiser' ),

		// ── Size buttons (on screen only) ──
		'Young Adult / Smaller Build Adult'  => __( 'Young Adult / Smaller Build Adult', 'bespoke-customiser' ),
		'"Average" Build Adult'              => __( '"Average" Build Adult', 'bespoke-customiser' ),
		'Bigger Build Adult'                 => __( 'Bigger Build Adult', 'bespoke-customiser' ),
		'Larger Placement Area'              => __( 'Larger Placement Area', 'bespoke-customiser' ),
		'Smaller Placement Area'             => __( 'Smaller Placement Area', 'bespoke-customiser' ),
		'Max 10mm tall'                      => __( 'Max 10mm tall', 'bespoke-customiser' ),
		'Side / Rear heel'                   => __( 'Side / Rear heel', 'bespoke-customiser' ),
		'Side, under ankle'                  => __( 'Side, under ankle', 'bespoke-customiser' ),
		'Medium'                             => __( 'Medium', 'bespoke-customiser' ),

		// ── Colours step: a design's layers, when it doesn't name them ────
		'Layer %d'                          => __( 'Layer %d', 'bespoke-customiser' ),

		// ── Team mug ──────────────────────────────────────────────────────
		'Squad'                             => __( 'Squad', 'bespoke-customiser' ),
		'Keeper'                            => __( 'Keeper', 'bespoke-customiser' ),
		'Outfield'                          => __( 'Outfield', 'bespoke-customiser' ),
		'%d players'                        => __( '%d players', 'bespoke-customiser' ),
		'No players listed'                 => __( 'No players listed', 'bespoke-customiser' ),
		'No players listed yet.'            => __( 'No players listed yet.', 'bespoke-customiser' ),
		'%d player listed.'                 => __( '%d player listed.', 'bespoke-customiser' ),
		'%d players listed.'                => __( '%d players listed.', 'bespoke-customiser' ),
		'Choose a style above and its colours will appear here.'
			=> __( 'Choose a style above and its colours will appear here.', 'bespoke-customiser' ),
		"Open this tab to set the keeper shirt's colours."
			=> __( "Open this tab to set the keeper shirt's colours.", 'bespoke-customiser' ),
		"Open this tab to set the outfield shirt's colours."
			=> __( "Open this tab to set the outfield shirt's colours.", 'bespoke-customiser' ),

		// ── Player card stats ─────────────────────────────────────────────
		// These are PRINTED on the card, so they follow the language the
		// customer orders in (French cards read VIT / TIR / …). The order
		// carries the English stat beside each one, so production can always
		// tell which number is which. Outfield first, then goalkeeper.
		'PAC'                               => __( 'PAC', 'bespoke-customiser' ),
		'DRI'                               => __( 'DRI', 'bespoke-customiser' ),
		'SHO'                               => __( 'SHO', 'bespoke-customiser' ),
		'DEF'                               => __( 'DEF', 'bespoke-customiser' ),
		'PAS'                               => __( 'PAS', 'bespoke-customiser' ),
		'PHY'                               => __( 'PHY', 'bespoke-customiser' ),
		'DIV'                               => __( 'DIV', 'bespoke-customiser' ),
		'REF'                               => __( 'REF', 'bespoke-customiser' ),
		'HAN'                               => __( 'HAN', 'bespoke-customiser' ),
		'SPE'                               => __( 'SPE', 'bespoke-customiser' ),
		'KIC'                               => __( 'KIC', 'bespoke-customiser' ),
		'POS'                               => __( 'POS', 'bespoke-customiser' ),

		// ── Adding to the basket, and when it goes wrong ──────────────────
		'Adding...'                         => __( 'Adding...', 'bespoke-customiser' ),
		'Add to cart'                       => __( 'Add to cart', 'bespoke-customiser' ),
		'club badge'                        => __( 'club badge', 'bespoke-customiser' ),
		'preview image'                     => __( 'preview image', 'bespoke-customiser' ),
		'Your %s could not be uploaded, so we\'ve not added this to your basket. Please check your connection and try again — your design is still here.'
			=> __( 'Your %s could not be uploaded, so we\'ve not added this to your basket. Please check your connection and try again — your design is still here.', 'bespoke-customiser' ),
		'Sorry, there was a problem adding to cart: %s'
			=> __( 'Sorry, there was a problem adding to cart: %s', 'bespoke-customiser' ),
		'Please try again.'                 => __( 'Please try again.', 'bespoke-customiser' ),
		'Sorry, there was a connection problem. Please try again.'
			=> __( 'Sorry, there was a connection problem. Please try again.', 'bespoke-customiser' ),

		// ── Running tags: the pair, and what they are for ─────────────────
		'Same badges on both tags'
			=> __( 'Same badges on both tags', 'bespoke-customiser' ),
		'Turn off to give each tag its own badges'
			=> __( 'Turn off to give each tag its own badges', 'bespoke-customiser' ),
		'Right tag'
			=> __( 'Right tag', 'bespoke-customiser' ),
		'Left tag'
			=> __( 'Left tag', 'bespoke-customiser' ),
		'Design'
			=> __( 'Design', 'bespoke-customiser' ),
		'Made for running, walking and everyday trainers. Not for football, rugby or other team sports — match rules don\'t allow metal on footwear.'
			=> __( 'Made for running, walking and everyday trainers. Not for football, rugby or other team sports — match rules don\'t allow metal on footwear.', 'bespoke-customiser' ),

		// ── Reopened from the basket (Amend / Duplicate) ──────────────────
		'You\'re amending a design in your basket. Adding it replaces the one there.'
			=> __( 'You\'re amending a design in your basket. Adding it replaces the one there.', 'bespoke-customiser' ),
		'This is a copy of a design in your basket. Change what you like, then add it as another.'
			=> __( 'This is a copy of a design in your basket. Change what you like, then add it as another.', 'bespoke-customiser' ),

		// ── Boot stickers: before anything goes in the basket ─────────────
		'Choose at least one sticker.'
			=> __( 'Choose at least one sticker.', 'bespoke-customiser' ),
		'Upload your club badge, or untick the badge sticker.'
			=> __( 'Upload your club badge, or untick the badge sticker.', 'bespoke-customiser' ),
		'Add the text for your name sticker, or untick it.'
			=> __( 'Add the text for your name sticker, or untick it.', 'bespoke-customiser' ),
		'Choose a flag, or tell us the one you need.'
			=> __( 'Choose a flag, or tell us the one you need.', 'bespoke-customiser' ),

		// ── Boot stickers: under the text box ────────────────────────────
		'Your sticker will be about %dmm long and %dmm tall.'
			=> __( 'Your sticker will be about %dmm long and %dmm tall.', 'bespoke-customiser' ),
		'That may be too long for a smaller boot, so measure yours, or try initials.'
			=> __( 'That may be too long for a smaller boot, so measure yours, or try initials.', 'bespoke-customiser' ),
		'That would take it past %dmm, the longest a sticker can be.'
			=> __( 'That would take it past %dmm, the longest a sticker can be.', 'bespoke-customiser' ),
		'Your sticker would be about %dmm long. The longest we make is %dmm, so try fewer letters or a narrower font.'
			=> __( 'Your sticker would be about %dmm long. The longest we make is %dmm, so try fewer letters or a narrower font.', 'bespoke-customiser' ),
		'Your text sticker would be longer than %dmm. Try fewer letters or a narrower font.'
			=> __( 'Your text sticker would be longer than %dmm. Try fewer letters or a narrower font.', 'bespoke-customiser' ),
		'e.g. SMITH'
			=> __( 'e.g. SMITH', 'bespoke-customiser' ),

		// ── Every badge upload: the copyright notice ─────────────────────
		'Before you upload your badge'
			=> __( 'Before you upload your badge', 'bespoke-customiser' ),
		'Badges protected by copyright, such as Premier League club badges (Liverpool, Man Utd, Chelsea and others), cannot be included. They can only be ordered from an official club email address.'
			=> __( 'Badges protected by copyright, such as Premier League club badges (Liverpool, Man Utd, Chelsea and others), cannot be included. They can only be ordered from an official club email address.', 'bespoke-customiser' ),
		'Grassroots club badges are allowed.'
			=> __( 'Grassroots club badges are allowed.', 'bespoke-customiser' ),
		'Upload my badge'
			=> __( 'Upload my badge', 'bespoke-customiser' ),
		'Cancel'
			=> __( 'Cancel', 'bespoke-customiser' ),

		// ── The professional club badge check (after an upload) ──────────
		"We've detected a copyright-protected badge"
			=> __( "We've detected a copyright-protected badge", 'bespoke-customiser' ),
		'This looks like the %s badge. Orders with copyright-protected badges will be rejected.'
			=> __( 'This looks like the %s badge. Orders with copyright-protected badges will be rejected.', 'bespoke-customiser' ),
		"If this is a mistake and you'd like to continue, click below."
			=> __( "If this is a mistake and you'd like to continue, click below.", 'bespoke-customiser' ),
		'Choose a different badge'
			=> __( 'Choose a different badge', 'bespoke-customiser' ),
		'This is a mistake, continue'
			=> __( 'This is a mistake, continue', 'bespoke-customiser' ),

		// ── Boot stickers: the 20mm upgrade in the sticker menu ──────────
		'Size'
			=> __( 'Size', 'bespoke-customiser' ),
		'Make my badge and flag %dmm tall'
			=> __( 'Make my badge and flag %dmm tall', 'bespoke-customiser' ),
		'Make my badge %dmm tall'
			=> __( 'Make my badge %dmm tall', 'bespoke-customiser' ),
		'Make my flag %dmm tall'
			=> __( 'Make my flag %dmm tall', 'bespoke-customiser' ),
		'Instead of the standard %dmm'
			=> __( 'Instead of the standard %dmm', 'bespoke-customiser' ),

		// ── Boot stickers: under the badge upload ────────────────────────
		'Your badge sticker will be about %dmm wide and %dmm tall.'
			=> __( 'Your badge sticker will be about %dmm wide and %dmm tall.', 'bespoke-customiser' ),
		'At %dmm tall your badge would be about %dmm wide. The widest we make is %dmm, so upload a squarer version.'
			=> __( 'At %dmm tall your badge would be about %dmm wide. The widest we make is %dmm, so upload a squarer version.', 'bespoke-customiser' ),
		'Your badge would be wider than %dmm at %dmm tall. Upload a squarer version, or untick the badge sticker.'
			=> __( 'Your badge would be wider than %dmm at %dmm tall. Upload a squarer version, or untick the badge sticker.', 'bespoke-customiser' ),

		// ── Boot stickers: the sticker menu ("what do you want on your boots") ──
		// On screen only: the order is built from the picks, not these words.
		'Name, initials or number'
			=> __( 'Name, initials or number', 'bespoke-customiser' ),
		'One line, up to 90mm long'
			=> __( 'One line, up to 90mm long', 'bespoke-customiser' ),
		'Country flag'
			=> __( 'Country flag', 'bespoke-customiser' ),
		'Pick one, or tell us what you need'
			=> __( 'Pick one, or tell us what you need', 'bespoke-customiser' ),
		'Upload it, in full colour'
			=> __( 'Upload it, in full colour', 'bespoke-customiser' ),
		'All three'
			=> __( 'All three', 'bespoke-customiser' ),
		'Text, flag and badge together'
			=> __( 'Text, flag and badge together', 'bespoke-customiser' ),
		'save £%s'
			=> __( 'save £%s', 'bespoke-customiser' ),
		'Next'
			=> __( 'Next', 'bespoke-customiser' ),
		'Pick at least one'
			=> __( 'Pick at least one', 'bespoke-customiser' ),

		// ── Boot stickers: the flag step ──────────────────────────────────
		// The country names stay English: they go on the order as they are.
		'Every flag can be made in either shape.'
			=> __( 'Every flag can be made in either shape.', 'bespoke-customiser' ),
		'We make this one to order, so allow a couple of extra days. The picture shows the rectangle version — yours will be round.'
			=> __( 'We make this one to order, so allow a couple of extra days. The picture shows the rectangle version — yours will be round.', 'bespoke-customiser' ),
		'We make this one to order, so allow a couple of extra days. The picture shows the round version — yours will be rectangular.'
			=> __( 'We make this one to order, so allow a couple of extra days. The picture shows the round version — yours will be rectangular.', 'bespoke-customiser' ),
		'Home nations'
			=> __( 'Home nations', 'bespoke-customiser' ),
		'Everywhere else'
			=> __( 'Everywhere else', 'bespoke-customiser' ),
	];

	return $strings;
}

/**
 * Hand the translated wording to the page, before customiser.html's script
 * runs, as window.BESPOKE_I18N. Prints nothing when the page is in English.
 *
 * Two routes, because TranslatePress only machine-translates wording it
 * finds in the page's HTML — a __() string that appears only inside a
 * <script> is never sent for automatic translation (found on the first
 * French pass, 29 Oct 2026: "Step", "Add to basket" stayed English):
 *
 *   1. window.BESPOKE_I18N from __(), for strings already translated.
 *   2. Every string again as hidden page text (#bespoke-i18n-src), which
 *      TranslatePress does translate, automatically or in its editor. The
 *      script beside it reads each span back by position against the
 *      English list and fills in whatever route 1 didn't have.
 */
function bespoke_customiser_print_ui_strings() {
	$lang = isset( $GLOBALS['TRP_LANGUAGE'] ) ? (string) $GLOBALS['TRP_LANGUAGE'] : determine_locale();
	if ( 0 === strpos( strtolower( $lang ), 'en' ) ) {
		return;
	}
	$all = bespoke_customiser_ui_strings_all();
	$map = array_filter(
		$all,
		function ( $translated, $english ) {
			return is_string( $translated ) && $translated !== $english && $translated !== '';
		},
		ARRAY_FILTER_USE_BOTH
	);

	echo '<div id="bespoke-i18n-src" hidden aria-hidden="true" style="display:none">';
	foreach ( $all as $translated ) {
		echo '<span>' . esc_html( $translated ) . '</span>';
	}
	echo "</div>\n";
	echo '<script id="bespoke-customiser-i18n">(function(){'
		. 'var m=' . wp_json_encode( (object) $map, JSON_UNESCAPED_UNICODE ) . ',k=' . wp_json_encode( array_keys( $all ), JSON_UNESCAPED_UNICODE ) . ','
		. 's=document.querySelectorAll("#bespoke-i18n-src > span");'
		. 'for(var i=0;i<k.length&&i<s.length;i++){var t=s[i].textContent.trim();if(t&&t!==k[i]&&!m[k[i]]){m[k[i]]=t;}}'
		. 'window.BESPOKE_I18N=m;})();'
		. "</script>\n";
}

/**
 * Keep TranslatePress's floating language button off the customiser's
 * buttons on phones. It is fixed to the screen, so as the customer scrolls,
 * the active step's button row (price, Add to basket, Back / Next) can pass
 * underneath it (Nick, 29 Oct 2026). Only while the row is actually under the
 * button does it slide out of sight; it comes back as soon as the row has
 * moved on. Works wherever the button is set to float (top or bottom, under
 * TranslatePress → Settings → Language Switcher), every language included.
 *
 * 1.4.3 hid it whenever the row was in the bottom strip of the screen. Once
 * Nick moved the flag to the top that was wrong: on a phone the row starts
 * near the bottom, so the flag was missing until the customer had scrolled.
 */
function bespoke_customiser_print_switcher_dodge() {
	?>
<style id="bespoke-ls-dodge">
@media (max-width: 767px) {
	.trp-floating-switcher { transition: transform .2s ease, opacity .2s ease; }
	body.bespoke-ls-tucked .trp-floating-switcher { transform: translateY(120%); opacity: 0; pointer-events: none; }
	body.bespoke-ls-tucked .trp-floating-switcher.trp-switcher-position-top { transform: translateY(-120%); }
}
</style>
<script id="bespoke-ls-dodge-js">
(function () {
	var phone = window.matchMedia('(max-width: 767px)');
	var queued = false;
	function check() {
		queued = false;
		var sw = document.querySelector('.trp-floating-switcher');
		if (!sw) return;
		var tuck = false;
		if (phone.matches) {
			// Where the button sits when showing: take off any slide already applied.
			var s = sw.getBoundingClientRect();
			var t = window.getComputedStyle(sw).transform;
			var shift = (t && t !== 'none' && window.DOMMatrixReadOnly) ? new DOMMatrixReadOnly(t).m42 : 0;
			var top = s.top - shift, bottom = s.bottom - shift;
			var rows = document.querySelectorAll('#bespoke-customiser-root .screen.active > .nav-row');
			for (var i = 0; i < rows.length; i++) {
				var r = rows[i].getBoundingClientRect();
				if (r.height && r.bottom > top && r.top < bottom && r.right > s.left && r.left < s.right) { tuck = true; break; }
			}
		}
		document.body.classList.toggle('bespoke-ls-tucked', tuck);
	}
	function soon() {
		if (!queued) { queued = true; window.requestAnimationFrame(check); }
	}
	window.addEventListener('scroll', soon, { passive: true });
	window.addEventListener('resize', soon);
	// Changing step swaps which button row is showing.
	document.addEventListener('click', function () { setTimeout(soon, 60); }, true);
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', soon);
	} else {
		soon();
	}
})();
</script>
	<?php
}

/**
 * Tell TranslatePress to leave the customiser's live text alone.
 *
 * On a translated page TranslatePress watches for text that changes and blanks
 * it until its server replies, so the name on the preview vanished for most of
 * a second on every click and keystroke. It also sent whatever the customer
 * typed, letter by letter, off for machine translation.
 *
 * Anything on this list is the customer's own wording, or a name that isn't
 * meant to be translated (fonts and designs), or wording bespokeT() has already
 * translated. Other customiser labels still rely on TranslatePress, so don't
 * widen this to the whole customiser: "Background" and "Text size" turn English.
 *
 * @param array $selectors Elements TranslatePress skips on the live page.
 * @return array
 */
function bespoke_customiser_skip_dynamic_translation( $selectors ) {
	return array_merge(
		(array) $selectors,
		[
			// Preview. "text" as well as the svg because the preview can be
			// rebuilt before TranslatePress looks, leaving it no svg parent.
			'text',
			'#bespoke-customiser-root svg',
			// Font and design names.
			'.bcp-fs-current',
			'.bcp-fs-opt',
			'.design-thumb',
			'#sum-design',
			'#sum-name-font',
			'#sum-num-font',
			'#sum-mug-keeper',
			'#sum-mug-outfield',
			// What the customer typed, and the colour codes they chose.
			'#sum-nL',
			'#sum-nR',
			'#sum-nuL',
			'#sum-nuR',
			'#sum-tb',
			'#sum-notes',
			'#sum-mug-squad',
			'.sum-v > span',
			// Heading and hint beside the desktop preview.
			'#dt-label',
			'#dt-hint',
			// Wording bespokeT() now translates, rewritten on every refresh.
			'#lbl-1',
			'#lbl-2',
			'#label-name-title',
			'#label-num-title',
			'#label-same-name',
			'#label-same-name-sub',
			'#label-same-num',
			'#label-same-num-sub',
			'#ntL',
			'#ntR',
			'#nt2L',
			'#nt2R',
			'#label-name-size',
			'#label-num-size',
			'#label-name-colour',
			'#label-num-colour',
			'#label-bg',
			'#label-bg-sub',
			'#label-pat',
			'[data-bcp-dynamic-pat] .zone-lbl',
			'#drag-hint-name-text',
			'#drag-hint-num-text',
			'#hint-no-name',
			'#hint-no-num',
			'#sum-head-left',
			'#sum-head-right',
			'#sum-k-bg',
			'#bg-variant-label',
			'.bg-variant-btn',
			'.size-btn',
			'#sum-size',
			'#sum-variant',
			'#sum-variant-k',
			'#sum-badge',
			'.font-preview',
			'.font-name',
			// Boot stickers (1.5.25): the sticker menu, its total line and
			// button, and the flag shape note, all through bespokeT().
			'#boot-chooser-opts',
			'#boot-chooser-save',
			'#boot-chooser-next',
			'#boot-flag-shape-note',
			// The product page photo strip (1.5.8). Its script copies the
			// photos and moves the row every frame; the copies have no text
			// (alt=""), and the real photos' alt text is translated with the
			// page, so there is nothing here for the live translator to do.
			'.bs-photos__track',
		]
	);
}
add_filter( 'trp_skip_selectors_from_dynamic_translation', 'bespoke_customiser_skip_dynamic_translation' );

/**
 * Keep design names in English in the basket and at checkout, matching the
 * customiser. The machine translations weren't usable (Strike became "Streik").
 *
 * @param array $selectors Elements TranslatePress leaves alone when building a page.
 * @return array
 */
function bespoke_customiser_no_translate_selectors( $selectors ) {
	$selectors[] = 'dd.variation-Design';
	return $selectors;
}
add_filter( 'trp_no_translate_selectors', 'bespoke_customiser_no_translate_selectors' );
