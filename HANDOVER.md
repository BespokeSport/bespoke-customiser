# BEspoke Customiser — Project Handover

**Written:** 28 July 2026 · **Repo state at handover:** `main` @ `dfe867e`, clean, pushed.

This document is written for **a fresh Claude session on a different machine**. Read it
end-to-end before touching anything. It contains the context, the workflow, and — most
importantly — the **hard-won gotchas** that cost real hours to discover.

---

## 1. Who you're working with

**Nick — a designer, not a web developer.** This matters more than anything else here.

- Explain in **plain language**. No unexplained jargon. When something technical must be
  named, say what it does in the same breath.
- He makes **excellent design judgements** — trust his eye. When he says something "looks
  wrong", he's usually right even if he can't articulate why. Your job is to find the
  mechanism.
- He renders his own 3D product artwork in **Cinema 4D**, and it's genuinely good. Don't
  propose solutions that waste it or ask for re-renders you can avoid — check first
  whether the problem can be solved in code. (This has already saved ~9 hours once.)
- **He cannot run PHP, Node, or a terminal comfortably.** Don't hand him command-line
  tasks. Give him files to upload and buttons to click.
- He is direct and will tell you plainly when something doesn't work. Don't be defensive —
  diagnose. Several times the real cause was NOT what either of us first assumed.

---

## 2. What the project is

A **custom WordPress/WooCommerce plugin** (`bespoke-customiser`) that lets grassroots
football clubs design personalised kit and equipment on-screen — shin pads, captain's
armbands, grip socks, trophies, player cards, flags and more — then order them, with the
design spec flowing through to the cart, the confirmation email, and a printable admin
order screen.

**BEspoke Sport** is the business. Brand: black `#0D0D0D`, white, mint `#5DCAA5`;
fonts Anton (headings) + Inter/Roboto (body).

### The customiser in one paragraph
Each product has a **product type** (`shinpads`, `armbands`, `player_cards`…). That type
drives which steps show, where the badge/text sit, which artwork loads, and how the order
is rendered. The customer moves through steps (Badge → Text → Number → Design → Colours →
Review), dragging elements on an SVG preview, and the finished spec is POSTed to
`admin-ajax.php`, matched to a WooCommerce variation, and stored on the cart item.

---

## 3. Where everything lives

| Thing | Location |
|---|---|
| **Code (git)** | `C:\Users\nickl\Documents\GitHub\bespoke-customiser` |
| **GitHub** | `https://github.com/BespokeSport/bespoke-customiser` (branch `main`) |
| **Staging site** | `https://staging2.bespokesport.uk` (WP admin at `/wp-admin`) |
| **Hosting** | SiteGround — files uploaded via **Site Tools → File Manager** |
| **Plugin path on server** | `/wp-content/plugins/bespoke-customiser/` |
| **Non-git working files** | NAS: `\\DS718\nld\BEspoke\BEspokesports Web\BEspoke Customiser` |
| **Hero animation source** | `C:\Users\nickl\Documents\GitHub\World Animation` (C4D frames + prototypes) |

> **Save rule:** anything that isn't code — exports, downloads, screenshots, renders —
> goes to the **NAS path**, not the repo.

---

## 4. THE WORKFLOW (critical — do not deviate)

There is **no automated deployment**. The cycle is:

1. **You** edit files locally in the git repo.
2. **You** commit and push to GitHub (this is the backup).
3. **Nick** manually uploads the changed files to SiteGround via File Manager.
4. **Nick** clicks **Purge SG Cache**.
5. **You** verify on staging.

**Therefore:** after every change, tell him **exactly which files to upload** — full paths,
nothing extra. He can't diff; he relies on you being precise. If you changed four files,
list four files.

### Uploading a folder of files (the zip trap)
When a change ships a whole FOLDER (the hero frame sequences), zip it and have Nick upload
the zip and use File Manager's Extract. **SiteGround extracts into a new folder named after
the zip**, so a zip that already contains `hero-world-m/` lands as
`assets/hero-world-m/hero-world-m/` — one level too deep. This happened on 4 Sep 2026 and
the symptom was subtle: the site looked fine, just wrong, because the hero's
`file_exists()` check quietly fell back to the widescreen frames.

**So:** after any folder upload, curl a file at the path the code expects before saying it
is done. Zip the folder's CONTENTS rather than the folder itself, or tell him to move the
inner folder up a level afterwards.

### Verification discipline
- **Always verify on staging after he uploads.** Don't assume.
- Use a **cache-busting query string** (`?v=123`) when re-checking, or you'll read a stale
  page and draw the wrong conclusion. *This has misled us before.*
- **Never blame cache without evidence.** Early on I repeatedly blamed cache when the real
  cause was a CSS specificity/source-order problem. He proved me wrong with an incognito
  test. Investigate first.

---

## 5. Architecture map

### Bootstrap
`bespoke-customiser.php` → loads modules from `includes/` in order (each wrapped in
`file_exists()` so a partial upload degrades instead of white-screening).

### Modules (`includes/`)
| File | Responsibility |
|---|---|
| `customiser-designs.php` | Design CPT, **the product-type registry** (`bespoke_get_product_types()`) |
| `customiser-products.php` | Product Setup admin page (artwork uploads), placement geometry, **type inheritance** |
| `customiser-frontend.php` | Emits `window.BespokeConfig`, renders the customiser, layer compositing |
| `customiser-ajax.php` | Add-to-cart handler, **variation matching**, file uploads |
| `customiser-woocommerce.php` | Cart/email/admin **order display renderers** |
| `customiser-hero-world.php` | `[bespoke_hero_world]` scroll-driven homepage hero |
| `customiser-{shop,cart,blog,contact,homepage,master}.php` | Page styling |
| `customiser-shortcodes.php` | `[bespoke_ticker]`, `[bespoke_promise]`, `[bespoke_clubs_say]` |
| `customiser-fonts.php` / `-global-fonts.php` | Custom font upload; force-load Anton |

### Front-end
`assets/customiser.html` — **~4.2MB single file**, the entire customiser UI (HTML + CSS +
JS). Yes it's huge. Use `Grep` to navigate it; never read it whole.

### Key concepts you must understand

**Product type vs BASE type.** Some types *inherit* another's behaviour:
- `double_sided_armbands` → `armbands`
- `referee_armbands` → `armbands`
- any admin-added type → its chosen base

`bespokeProductType()` = the raw type. `bespokeBaseType()` = collapsed to the base.
**Getting this wrong is the single most common bug in this codebase** — see §6.

**Self-serve product types.** Product Setup has an "Add a product type" tool. Nick can add
simple products (name + "behaves like") without code. Stored in option
`bespoke_customiser_custom_product_types`.

---

## 6. ⚠️ Hard-won gotchas (read this section twice)

### 6.1 Raw type vs base type — the recurring bug class
Three separate production bugs came from looking up something by the **raw** product type
when it should have been the **base** type. Symptoms varied wildly:

- **Undercharging.** `BG_VARIANT_LABELS[bespokeProductType()]` was undefined for referee /
  double-sided armbands, so the band-thickness choice never reached the variation matcher.
  8cm bands were sold at the 5cm price (**£8 instead of £10**, and **£15 instead of £18**)
  *and the cart said the wrong size*.
- **Blank orders.** Display renderers are found by building a function name
  (`bespoke_render_cart_{type}`). No function existed for `referee_armbands`, so the cart
  line, confirmation email **and admin order screen showed nothing** — an unprintable
  order. Fixed with `bespoke_resolve_display_renderer()` (type → base → standard).
- **Wrong heading.** Borrowed renderers announced "CAPTAIN ARMBAND SPECIFICATION" on
  referee orders.

**Rule:** when adding *anything* keyed by product type, ask "should a child type match
this?" Almost always yes → use `bespokeBaseType()` / `bespoke_inherit_product_type()`.

### 6.2 The drag "phantom" bug (customiser.html)
Badges appearing to delete themselves, jump to the cursor, or vanish — **all one bug**:

`selectDraggable()` calls `syncAll()`, which rebuilds the badge DOM node. On touch, that
happens *before the finger lifts*, so `touchend` fires on an orphaned node and the
`dragging` flag stays stuck. Then any synthesized **button-less `mousemove`** (which fires
when you tap anything) is treated as a drag and teleports the element.

Fixed by ignoring mousemoves without a held button:
`if ((dragging||resizing||rotating) && !(e.buttons & 1)) { clear; return; }`

**Also:** the armband **mask layer paints ON TOP of badges**. An element dragged off the
band isn't deleted — it's hidden under the mask. Armband badges are now locked to
horizontal movement and clamped to the band cut-out.

### 6.3 WooCommerce variation matching
`bespoke_match_variation()` runs strict then loose. In the loose pass, an **"Any"
attribute will happily swallow a real choice** — a customer's "8cm band" was satisfied by
an unrelated Any-Length attribute, returning the wrong variation. Loose matches are now
**scored** by how many customer values hit a *specific* (non-Any) attribute; best wins.

**Shared words — fixed 13 Sep 2026.** A match used to mean "shares any whole word", and
the strict pass returned the FIRST matching variation. Captains and double-sided
thickness terms are `5cm-band` / `8cm-band`, and the customer's "8cm band" shares "band"
with both — so the band choice was decided by list order. Reproduced through the real
add-to-cart handler on staging before fixing: on captains both choices landed as "Band
Thickness=5cm Band" at £10.00; on double-sided (8cm listed first) both landed as "8cm
Band" at £18.00, so 5cm orders were overcharged. Matches now score 2 (same label ignoring case and punctuation) or 1
(shared word), and both passes keep the best score. **Rule for product setup:** name
variation options so the customiser's label matches exactly one option EXACTLY. The
pennant's variations must be "With Frill" / "No Frill" — the toggle's own labels.
(76cc42f: a non-exact match now scores the number of shared words, exact = 1000, so
"6 Flags" picks "6 Corner Flags" over "4 Corner Flags" instead of tying.)

**Empty size buttons trap.** If a variable product has no customiser size buttons
(`_bespoke_customiser_sizes` empty), the size selector is hidden, `bespoke_size` is
sent empty, and the handler silently takes the FIRST variation — every order is that
size at that price. Shin pad sleeves and player cards were in this state on 13 Sep.

### 6.4 SiteGround
- SiteGround **minifies/combines CSS**. Plugin stylesheets are excluded (see
  `customiser-master.php`) because stale `.min.css` caused hours of confusion.
- Always append `?ver=filemtime()` when enqueuing.

### 6.5 There are TWO code-injector plugins
- **Code Snippets** — held only inactive PHP.
- **Simple Custom CSS and JS** (post type `custom-css-js`, admin menu "Custom Code") —
  **this is where the site's inline CSS/JS actually lives.**

When hunting a stray `<script>`, check both. Simple Custom CSS and JS wraps its output in
`<!-- start/end Simple Custom CSS and JS -->` comments — that's how to trace the source.
On 2026-07-20 I deactivated **"BEspoke Customise Button Fix"** (post 6622), a broken
"Read more"→"View Options" script with 4 extra `}` that threw a SyntaxError on every page.

**13 Sep 2026, checked from the rendered pages (homepage, shop, cart, a product, a
collection page):** nothing from Simple Custom CSS and JS runs on staging's front end,
so nothing in Custom Code needs to travel at launch. Live runs exactly one entry on every
page: **4910 "FPD Inside/Outside Button Fix"** (copy in `custom-css-js/`), which makes
Fancy Product Designer's inside/outside buttons work on phones. FPD itself is still
active on live. Both are switched off on launch day — see §9, step 5 of the runbook.

### 6.6 Load-order trap
`customiser-frontend.php` echoes `customiser.html` at ~line 182 but only defines
`window.BESPOKE_PRODUCT_ASSETS` at ~line 352. **Anything in customiser.html that runs at
parse time cannot rely on that global.** This silently hid the pennant Frill toggle for
weeks (its `requireAlt` check read an undefined value).


### 6.7 Fancy Product Designer — REMOVED 6 Sep 2026

*(Kept for context. Deactivated on 6 Sep 2026 after every product was moved off it; see
6.7b. Nothing below is current — it describes the situation that led to the removal.)*

### Historic: Fancy Product Designer was installed AND ACTIVE

Easy to assume otherwise, because Nick's own customiser handles everything he talks
about. It does not handle everything on the site. As of 5 Sep 2026 FPD still loads its
full designer — `FancyProductDesigner-all.min.js` and friends, 400+ `fpd-` elements — on
at least three products:

- **Remembrance Day Armband** (id 4852) — the one described elsewhere as "pre-designed,
  no customiser". It has a customiser; it is just a different plugin's.
- **Grassroots Football Mug** (id 5861)
- **Aston Villa Inspired Mug** (id 5540)

`customiser-woocommerce.php` (~line 185) carries a small script whose whole job is to
rewrite FPD's American "Customize" label to "Customise" on those buttons. If FPD ever
goes, that script goes with it.

**Before go-live, decide what happens to FPD.** Three products depending on a second,
heavyweight customiser plugin is a real cost per page load, and it is the kind of thing
that gets forgotten until a product page is mysteriously slow.


### 6.8 There are TWO design-lookup paths, and only one is live

- **`customiser-frontend.php` (~line 300)** builds `BESPOKE_REGISTERED_DESIGNS` server-side
  and patches it into `ALL_DESIGNS`. **This is what actually fills the picker.** It
  deliberately ORs in the PARENT type's designs, so a design registered once against
  Captain Armbands also appears for double-sided and referee bands.
- **`bespoke_ajax_get_designs()` in `customiser-designs.php`** answers
  `admin-ajax.php?action=bespoke_get_designs`. It does an EXACT type match with no
  inheritance — and **nothing on the front end calls it.** Grep confirms zero references
  outside its own file.

The two therefore disagree for any child type, and on 5 Sep 2026 that cost real time: a
Remembrance band was showing all 34 captain armband designs, I queried the AJAX endpoint,
got the correct single design back, and told Nick the filter was fine and his ticking was
at fault. It wasn't. I had tested a code path the page never runs.

**If you are debugging the design picker, read `customiser-frontend.php`.** Verify against
the rendered page (`window.BESPOKE_REGISTERED_DESIGNS`), never against admin-ajax.

Types that must keep their own curated list — the pre-designed bands — are named in
`bespoke_type_has_exclusive_designs()` in `customiser-products.php`, filterable via
`bespoke_exclusive_design_types`. They still inherit armband geometry, just not its
designs.


### 6.7b Fancy Product Designer can now be switched off

Superseding §6.7. Swept every product on 6 Sep 2026 and **nothing loads the FPD designer
any more** — not one of the 15 Premier League mugs, not the Grassroots mug (moved to our
Team Mug type), not the Remembrance armband (moved to Remembrance Armbands).

The Premier League mugs never needed it. Their artwork is a fixed illustrated shirt, and
the surnames are collected by a **themecomplete Extra Product Options textarea**
(`tmcp_textarea_0`), which is a different plugin entirely and unaffected by FPD. The only
FPD file still enqueued anywhere is `frontend-woo-variations.js`, its WooCommerce
variations shim, which has nothing to shim once the designer is gone.

So FPD can be **deactivated without building anything**. After it is off and the mugs are
verified, the `Customize`→`Customise` patch script in `customiser-woocommerce.php`
(~line 178) can probably go too — its `.fpd-catalog-customize` selector dies with FPD,
and the related/up-sell selectors alongside it only ever mattered because FPD renamed
those buttons. Check the buttons read correctly before deleting it.

⚠ One caution: FPD stores its design data on historic ORDERS. Deactivating may make old
FPD orders unreadable in the admin. Irrelevant on staging pre-launch, but worth knowing
before doing the same on production.

### 6.9 NEVER inline an image into customiser.html

On 6 Sep 2026 this file was **4.10MB**, of which **3.8MB (92.5%) was three base64
JPEGs** — `APEX_SRC`, `FALSE_NINE_SRC`, `FORTRESS_SRC`. Placeholder design photographs
from before designs were managed in WP admin. Each name appeared exactly ONCE in the
whole file, its own assignment: no other reference, no `window[...]` lookups, no `eval`.
Completely dead, and the registered designs replace `ALL_DESIGNS` at runtime anyway.

The file is **inlined into every product page**, so those three dead images were blocking
the first paint of the customiser on every product on the site. Removing them took it to
**0.31MB** and product pages from 4.5MB+ to about 740KB.

**If placeholder artwork is ever wanted again, reference it by URL.** Anything inlined
here is downloaded and parsed before a customer sees anything, on every product, forever.

Worth re-measuring occasionally:

```
node -e "const h=require('fs').readFileSync('assets/customiser.html','utf8');
console.log((h.length/1048576).toFixed(2)+'MB');
console.log('base64:', (h.match(/data:image\/[a-z]+;base64,/g)||[]).length)"
```

### 6.10 Test the customiser LOCALLY before asking Nick to upload

The Team Mug took far more rounds than it should have because I kept changing code and
asking Nick to check it. Almost every bug lived in state that only exists once real
designs are loaded, which no amount of reading the source will reveal.

The fix is a local harness: take `assets/customiser.html`, inject the globals
`customiser-frontend.php` would emit (`BespokeConfig`, `BESPOKE_REGISTERED_DESIGNS`,
`BESPOKE_PRODUCT_ASSETS` — copy the real values straight out of a live product page), and
serve it. The whole flow can then be driven with `goTo()` / the product's own functions
and the state inspected directly. That found in one pass what several upload-and-ask
rounds had not.

Two traps while doing this, both already noted above: the Browser pane is usually
`document.hidden`, which suspends `requestAnimationFrame` — shim it. And check the file
actually on the server before debugging, since a stale upload wastes the whole exercise.

**There is now a ready-made one:** `node tools/customiser-harness.mjs`, then open
`http://localhost:5178/armbands.html` (any product type as the page name). It rebuilds the
page from the current files on every load, fakes admin-ajax in the page, and captures the
add-to-basket POST in `window.__cartPayload` and each preview PNG in `window.__previews`,
so a whole order can be checked without touching staging. It has no band artwork or
registered designs, so add those globals by hand when a bug depends on them. Uploads are
simulated by building a `File` in the page and calling `handleBadge({target:{files:[f]}})`.

---

### 6.11 The site-wide link colour swallows custom buttons

`bespoke-master.css` paints every link mint:

```
body.bespoke-themed:not(.bs-light) a:not([class*="elementor-"]):not(.button):not(.add_to_cart_button):not(.checkout-button)
```

Anything that is an `<a>` styled as a button but does not carry one of those classes
gets mint text, and pure white on hover. That selector is far more specific than a plain
`.my-btn { color: ... }`, so the button loses its own colour silently.

It caught `.bs-world-btn`. The hero CTA was rendering pale mint on mint at **1.40:1** —
effectively invisible — while the hero stylesheet plainly said `#04342C`. Nick spotted it
by eye on 12 Sep 2026. Reading the stylesheet would never have found it; what found it was
measuring `getComputedStyle` on the live button and then walking `document.styleSheets`
for every rule matching that element.

**Adding a custom button? Add its class to that exclusion list — both the base rule and
the `:hover`.** Otherwise this recurs.

Hero button text is now `#0D0D0D`: 9.7:1 on mint, and 5.1:1 under the scroll-cue scrim,
which dims it. White was considered and rejected: on mint it is 4.0:1, under the AA
threshold of 4.5:1 for normal text.

### 6.12 A full-bleed rule has to be undone ALL AT ONCE

`bespoke-product-page.css` section 6 makes the description tabs full-bleed with four
properties that only work as a set: `position: relative`, `left: 50%` (push right by half
the parent), `width: 100vw`, and a `-50vw` margin (pull back).

When the tabs were moved into `.bs-tabs-grid` beside the At a glance sidebar, the override
reset only the margins. That removed the pull-back while keeping the push and the width, so
on **every product page with that grid** the tabs were a whole viewport wide and shoved
right by half their column. Desktop: the `2fr` column blew out to the full screen width and
the sidebar sat off-screen. Phone: the right half of every line of the description was cut
off. Found 12 Sep 2026 when Nick looked at the mug page after editing its table — it was
never caused by the edit and affected shin pads identically.

Fixed by resetting `width`, `max-width`, `left` and `right` in the grid override, and by
making the grid `minmax(0, 2fr) minmax(0, 1fr)` rather than bare `fr` — a bare `fr` column
will not shrink below its content, so one over-wide child blows out the whole grid.

Verified against a local reproduction (`World Animation/PP-TEST.html`, same element chain
as the live page) loading the old and new stylesheet in turn, at 1600px and 375px.

### 6.13 `sanitize_key()` lowercases — never compare its output to camelCase

The add-to-cart handler read the customer's removed elements ("badgeR,nameL") by running
each through `sanitize_key()` and keeping those `in_array( …, [ 'badgeL', 'badgeR', … ],
true )`. `sanitize_key()` lowercases, so "badgeR" became "badger" and nothing ever
matched. From Stage 2 (commit 88131e9) until 21 Sep 2026, **no order recorded a removed
element** on any product — the cart's "Removed" row and the admin's "Removed elements"
section could never appear, even when a customer deleted a shin pad name.

Found on 21 Sep when a real staging basket for a one-badge armband read "Club badge on
both sides". Fixed with `bespoke_parse_hidden_elements()` in customiser-ajax.php, which
matches on the lowercased key and returns the canonical camelCase one. Orders placed
before that still have an empty `hidden_elements`; `bespoke_badge_sides()` works out an
empty armband side from `badge2.mode` so they read correctly anyway.

### 6.14 A product with no price takes its own page down

`$product->get_price()` returns an **empty string** when no price is set — a
draft being built, or a variable product whose prices live on the variations.
PHP 8 refuses that: `number_format("")` throws
`TypeError: Argument #1 ($num) must be of type int|float, string given`, and
the product page dies with "There has been a critical error on this website".

Found 29 Sep 2026 on the new Boot Stickers draft, which had no price yet. The
page rendered as far as `price: '£` in `window.BespokeConfig` and stopped.
Fixed by casting at source in customiser-frontend.php, so an unpriced product
shows £0.00 instead of a white screen.

**Rule:** never hand `get_price()` straight to `number_format()`. Cast it.

---

### 6.15 The harness does not carry the frontend PHP's CSS overrides

`tools/customiser-harness.mjs` serves customiser.html on its own. The real page
also gets a block of CSS injected by customiser-frontend.php (~line 1743),
including:

```css
#bespoke-customiser-root .screen.active { display: flex !important; }
```

That is specificity (1,2,0) **with** !important, and it sits after everything in
customiser.html. Any rule that needs to hide or restyle a screen has to beat
it — `.bcp-choosing .screen` (0,2,0) loses, and even
`#bespoke-customiser-root .bcp-choosing .screen` only ties and then loses on
source order. Name `.screen.active` as well to get to (1,3,0).

Cost 29 Sep 2026: the boot sticker chooser worked perfectly in the harness and
was invisible on staging, twice.

**Rule:** anything touching `.screen` visibility gets tested on the real page,
not just the harness. Injecting the candidate CSS into the live page from the
browser console proves it in seconds without an upload.

---

### 6.16 Nobody could find the basket

Found 30 Sep 2026, the hard way: Nick asked someone to order from the site as
a test and they could not work out how to add to the basket. Add to cart only
existed on the review screen, and nothing told a customer the tabs were a
sequence with an end to reach.

Fixed 8 Oct 2026 for every product: the price and an **Add to basket** button
now sit in every step's nav row, and the tabs carry **Step 1 / Step 2** above
their names, numbering only the steps that product shows.

**Rule:** never let the only route to the basket be the last screen of a
multi-step flow. A customer who is happy after step one should be able to buy
from step one.

---

### 6.17 A media query carries no extra weight

bespoke-product-page.css sets `white-space: nowrap !important` on the sizing
chart cells. A phone override written **above** that rule, inside
`@media (max-width: 600px)`, loses: the two selectors are identical, a media
query adds nothing to specificity, and the later rule wins.

Cost 12 Oct 2026: the fix was written, committed, uploaded and still did
nothing. The file contained the rule and the browser ignored it.

**Rule:** a phone override goes **below** the rule it overrides, or into the
`@media (max-width: 600px)` block that already exists near the end of that
file. And check `getComputedStyle` on the real page rather than trusting that
the rule is in the file — the third time this project has lost to source order
(see 6.15).

---

### 6.18 The design renderer is private — watch for its work, don't wrap it

`applyRegisteredDesignSVG()` lives inside the script customiser-frontend.php
injects. It is **not** on `window`; the PHP calls it by its own local name,
on an animation frame, after `updateDesignLayers()` and `makeSVG()`. So a
wrapper around `window.applyRegisteredDesignSVG` never fires on the real
page — and `tools/customiser-harness.mjs` stubs that name as a global, which
made the wrapper look as if it worked.

Cost 13 Oct 2026: three commits that "reapplied the tags after a design
rebuild" reapplied nothing. The running-tag preview with a design chosen was
a black slab over the shoes the whole time.

**Rule:** to run something after the renderer has rebuilt an overlay, watch
the DOM for a `[data-bespoke-design-overlay]` node being added
(`bespokeTagWatchDesigns()` is the pattern — a MutationObserver on
`#bespoke-customiser-root`, once per batch). And prove any hook on the
staging page, in the console, before trusting the harness.

### 6.19 A tag design is a crop, and the first layer is the body

Every product's design goes through the same renderer: **layer 0 is the
shape that takes the body colour** (`S.bgColor`, the "Pad background" row),
**layers 1+ are patterns** tinted with their own colour, and every layer PNG
is drawn stretched over the whole 1200 canvas. That is the finished picture
for an armband. A running-tag design is exported as one tag, cropped —
**734 × 201**, the tag's extent in the Body stencil — so `applyTagPlates()`
draws each layer again into the two large plates, removes the stretched
original, and holds the layer to the stencil; `applyTagShoeOverlay()` carries
the plate copies down to the shoes with the badge and text.

What follows from the "first layer is the body" rule: a one-file design is
its own body, tinted the body colour — so the pattern vanishes into the tag.
Each tag design needs **two files**: the body crop (same file every time)
and the pattern, in that order. With the bulk importer that is
`Name--Body-#000000.png` + `Name--Pattern-#HEX.png` (+ `Name--thumb.png`);
"Body" sorts before "Pattern", which is the order the import reads them in.

The plates themselves (`BESPOKE_TAG_PLATES`) are the stencil's bounding
boxes, measured from the file's alpha: 734 × 201 at (383,117) and (383,359)
in the 1500px template. Earlier figures taken from an inner shape sat 9px
inside the edge and left a ring of body colour round every design.

Related: the bulk importer now files a `--thumb` as a Media Library
attachment and stores `_bespoke_thumb_id`, because that is the only key the
admin list, the edit screen and the picker read. Its first version stored a
URL under `_bespoke_thumb_url`, which nothing reads — 16 of the 17 imported
tag designs had no thumbnail.
### 6.20 Running tags: the two badge keys are two spots on ONE tag

On a running tag `badgeL` / `badgeR` are the **left end and right end of
the upper tag** — what the Left / Right badge cards describe — and the lower
tag repeats them through `BAND_MIRRORS.running_tags` (scale 1, one plate
pitch down), the same mechanism as the armbands' 3D mirror. So a pair of
tags always matches, and `+ Add another badge` / `Swap sides` / an empty
side all mean what they say on each tag. Text is per tag: `nameR` on the
upper plate, `nameL` on the lower.

Nick's spec, 14 Oct 2026: one badge, the same badge at both ends, or two
different badges — "full flexibility". A tag starts with one badge
(`bespokeBadgeSpotsStartMode()` answers `none` for tags, `same` for
armbands; `bespokeResetBadgeSpots()` takes a mode so "Put the club badge on
both sides" still asks for `same`). `bespokeUseBadgeSpots()` is the one
switch for which products run their badges through the cards and lose the
× on the preview; badges on those products lock to the strip
(`bespokeLockBadgeY`) and `bespokeClampArmbandBadgeX` clamps a tag badge to
its plate.

The first version of this (13 Oct) had the two keys meaning "a badge on the
upper tag" and "a badge on the lower tag", so a second badge could only
replace one of them.

**A pair that differs** (16 Oct 2026, "they can match but they can be
completely different too"): the RUNNING TAGS — THE PAIR section in
customiser.html. `S.tagsMatch` (default on) is the "Same badges on both
tags" switch above the cards; off, Right tag / Left tag tabs say which tag
the cards edit. The tag being edited lives in `S.*` as always, so the cards
and every handler are untouched; the other tag's arrangement (badge,
badge2, mode, swap, the two spots' hidden/pos/rot) is parked in
`S.tagStore`, its File objects in `S.tagFiles`, and `bespokeBandMirror()`
answers null so the lower plate is drawn from that snapshot instead
(`bespokeTagDrawOther()`, not draggable until picked). When the LEFT tag is
live its draggables sit in a `g.bcp-tag-live` wrapper translated one plate
pitch down — drags work in deltas, so positions stay in upper-plate terms,
exactly as the band-mirror clones do. At add-to-cart the right tag is made
live first; the left goes as `bespoke_tag_left` (its own uploads through
`bespoke_upload_badge`), parsed by `bespoke_parse_tag_pair()` into
`$d['tags']`, and shown by the running-tag renderers as "Right tag badges /
Left tag badges" with a second "Badge sides — left tag" section on the order
screen.
### 6.21 A saved placement outlives a change to what a key means

The admin "Save placement" editor stores a product's positions
(`BespokeConfig.geometry`, merged over `DEF` at load, `geometryIsOwn`
true). Change what a key MEANS in the code — as 6.20 did, `badgeL` from
"a badge on the lower tag" to "the left spot on the upper tag" — and the
saved placement quietly keeps the old meaning: on staging, Running Tags had
`badgeL` saved at (420,367), so the club badge landed on one tag, the
second badge on the other, and the lower tag went off the canvas when it
was being edited. The harness never shows this (its config has no
geometry).

**Rule:** when a key's meaning changes, go and look at what each product
has saved (`window.BespokeConfig.geometry` in the console on the real
page) before trusting the defaults — and guard the merge, as the running
tags do, when old saved values can be told apart.
### 6.22 Awareness tags: one product per theme, no product type per theme

Designs are registered against a product TYPE, so every product of a type
shows the type's whole list — fine for a picker, wrong for "Autism
Awareness Tags" as its own page for the search engines. Rather than a
self-serve type per theme (which would also need the inheritance chain
walked everywhere), a product can tick which of its type's designs it
shows: `_bespoke_design_allow` (design post IDs), the tick-list in the
product's BEspoke customiser box, read as `post__in` where
customiser-frontend.php builds `BESPOKE_REGISTERED_DESIGNS`.

So an awareness tag is: a WooCommerce product of type **Running Tags —
Themed** (steps: text + design; inherits the tags' assets and placement),
with ONE design ticked. `bespokeActiveSteps()` drops the design step for a
tag product with a single design, and the PHP calls `applyStepConfig()`
again once the design list is known, since the steps were first worked out
before it existed. A product with nothing ticked shows every themed design
(an "Awareness Tags" picker product); the Emergency ID tag is type
**Running Tags — Emergency ID**, with its own single design, and keeps its
own list (`bespoke_type_has_exclusive_designs`).

Artwork rule for themed designs (the renderer's, not ours): a layer PNG is
TINTED flat to one colour, so a full-colour flag or multi-colour logo must
be a **.jpg** (`isPhotoUrl`) — no transparency needed, the stencil cuts the
tag — while flat-colour artwork is PNG layers with "Customer editable"
unticked so the colours stay the charity's.

Country flags are ONE product ("Country Flag Running Tags", every flag
ticked), not one per country — Nick's call, 17 Oct 2026, for a single strong
page. That product has **Show the designs as a dropdown** ticked in its
BEspoke customiser box (`_bespoke_design_dropdown`, carried by Copy to
Live), so its picker is a dropdown (`.player-select`, as the boot stickers'
country list) instead of the thumbnail strip, in the admin's design order —
so the home nations go first by dragging them to the top of Customiser
Designs. It used to switch on by itself past twelve designs, which took the
pictures away from the plain running tags when they reached twenty; every
other product keeps the pictures.

The themed and ID tag types should carry **no artwork of their own** on
Product Setup: they then use the Running Tags background and Body stencil.
`bespoke_get_product_assets()` treats an entry with no files left (every
asset deleted) as none and falls back to the parent; before 17 Oct 2026 an
emptied entry left the type with no artwork at all. The first themed
product had the tag OUTLINE uploaded as its mask, so the design showed only
round the edges and the holes.

First paint: the renderer's hook paints at once, while `S.design` is still
the customiser's built-in 'vanguard' — not a registered design — so it
paints none; `patchDesigns()` then switches to the first registered design
and now calls `updateDesignLayers()` to paint it. Unseen where the customer
picks a design; fatal on a single-design product with no design step.
### 6.23 Launch moves files, never the database — so the copy tool carries the rest

Live takes orders all day; its database is never replaced (§ the 28 Sept
warning). Everything else crosses with **Copy to Live**
(`includes/customiser-copy.php`, export file format 2; format 1 still read):

- **Products already on live** — wording, BEspoke Page fields, customiser
  type, Rank Math, and *Designs shown*. Never prices, stock, options,
  variations, images or categories.
- **Products not on live** — made as **drafts** from `bespoke_copy_product_shape()`:
  simple/variable, prices, attributes + variations (a shared `pa_` attribute
  missing on live becomes the product's own; the customiser matches options
  by their words, so nothing breaks), postage class and categories by slug
  (made if missing — a new class has no rates, and the notice says so),
  tags, pictures sideloaded once from the source URL (tagged
  `_bespoke_copy_source`, so a re-run reuses them). Matching includes
  drafts, so running the same file twice never makes a product twice.
- **Designs shown** (`_bespoke_design_allow`) travels by design slug/title —
  design IDs differ after the WP design import. A list with any name
  missing is never written: short would offer fewer designs, empty would
  offer all of them.
- **Settings** — Product Setup artwork by *file name*, rebuilt at live's
  `BESPOKE_PRODUCT_ASSETS_URL` and only for files present there (never left
  pointing at staging); saved placements (cleaned to the Save placement
  ranges); self-serve product types. Artwork only adds/replaces the files it
  names for a type.
- **Undo** restores wording and settings and trashes the drafts it made.

Proved end to end in a throwaway WordPress + WooCommerce 11.2 with
WordPress Playground (`npx @wp-playground/cli server --blueprint …`, plugin
mounted, test script mounted beside it — 41 checks: export, renumbered
designs, missing class/categories, import, re-run, undo). On Windows Git
Bash, run it with `MSYS_NO_PATHCONV=1` or the `/wordpress/...` mount paths
get rewritten to `C:/Program Files/Git/...`, and mount a folder, not a
single file.
### 6.24 Boot stickers: 10mm tall, and the flag is a draggable of its own

The flag used to be drawn at the badge's LIVE position (`S.pos.badgeL`,
150 lower when a badge sticker is picked) on a layer that ignored the
pointer — so it couldn't be dragged, and dragging the badge carried it
along. It now has its own key, `S.pos.flag`, and `applyBootStickerOverlay()`
draws it as a `.draggable` with `data-drag="flag"`, so `setupDrag()` moves
it like the badge and the text with no drag code of its own, and it turns
with the same handle (`S.rot.flag`).

Until the customer moves it, it follows `bespokeBootFlagHome()`: a saved
spot if Save placement has one, otherwise under where the badge STARTS
(`DEF.badgeL`), or in that spot when there's no badge sticker.
`S._bootFlagHome` remembers the last home it was put at; once `S.pos.flag`
differs, it stays where the customer put it. Save placement only stores
`flag` once it has been moved by hand — saving the followed spot would pin
it under an empty badge spot on a flag-only set. `flag` is in the merge
list in customiser.html and the key lists in `customiser-products.php`
(save) and `customiser-copy.php` (Copy to Live).

**Every sticker — text, flag and badge — is made 10mm tall** (Nick, 17 Oct
2026), so nothing on this product is sized by the customer.
`bespokeBootSizes()` turns 10mm into canvas units in the view each starts
in — the badge 44 on the rear view (4.37 units/mm), the text a font size of
48 on the side (3.46, capitals 0.72 of the font size) — and
`bespokeBootStickerUI()` holds `S` to those, whatever a saved placement or
basket line says. The size sliders carry `data-boot-hide`;
`bespokeFixedSizes()` drops the resize corners and makes pinch and the
wheel do nothing (the page scrolls/zooms as normal). A badge keeps its own
shape at 10mm tall (`bespokeImageAspect()`, so a wide logo shows wider);
a rectangle flag is 1.6:1, measured off `assets/flags` (all 208 x 130).
The order records the size itself — `height_mm` from
`BESPOKE_BOOT_STICKER_MM` in `bespoke_parse_boot()`, not from the page —
and the order screen shows "Height: 10mm — every sticker"; orders from
before carry `text_height_mm` / `badge_width_mm` and still show those.

The text sticker is as long as the name needs. `bespokeBootTextSize()`
(every redraw) says under the text box how long it comes out — measured in
the customer's font with the capitals 10mm tall (`bespokeBootTextLengthMm()`,
canvas `measureText`, ink width over the font's own "H" height) — and,
past `BESPOKE_BOOT_ROOM_MM` (48, the side space on Nick's old size
buttons), that it may be too long for a smaller boot. It is ONE line and
at most `BESPOKE_BOOT_MAX_MM` (90): a wrapper on `onNameBoth()` drops line
breaks and refuses a letter that would take it past 90mm in the chosen
font (deleting always works); a font change that takes it past is said
under the box and stopped at the basket by `bespokeBootMissing()`.
A badge is made 10mm tall from its ARTWORK: `bespokeImageArt()` trims
see-through edges (or plain white ones on a picture with no transparency)
on a small canvas, once per picture, and the badge is drawn so that box is
10mm tall on its position — empty space round an upload neither shrinks it
nor gets a padded wide picture of text past the cap. Under the upload
`bespokeBootBadgeSize()` says how wide it comes out; past 90mm it's said
and stopped at the basket, as the text is.
**The 20mm upgrade** (Nick, 17 Oct 2026; flag £7 → £8, badge £10 → £11):
one tick in the sticker menu (`bespokeBootLargeRow()`, `S.bootLarge`)
makes the badge and the flag 20mm tall; the text stays 10mm. The product
has a second attribute, Size: 10mm | 20mm — 14 variations — and both
sides read a variation's size from its name (`bespokeBootSizeOf()` /
`bespoke_boot_size_of()`: "20mm", large or bigger; anything else is
10mm). The tick only shows when the product has a 20mm variation, and
shows the set's 20mm price less its 10mm one. `bespoke_boot` carries
`large`; the server matches the set at that size, and records
`badge_height_mm` / `flag_height_mm` for the order screen's Height row.
Boot stickers start in Jersey: `BESPOKE_START_FONTS` (by base type, with
armbands' Villain), applied by `bespokeStartFont()` whenever the main
font picker is drawn.

The "Change what goes on your stickers" link is now the full-width
**Main menu** button (`.bcp-main-menu`, inside `#boot-rechoose` in the
step bar).
### 6.25 The card fields at checkout are WooPayments' — styled through its event

The card number / expiry / security code are drawn by WooPayments (11.1) in
Stripe's own frame: no stylesheet reaches them. WooPayments works their
colours out from the page — labels from the billing form's labels (white on
the dark theme), the box from the payment box (light grey) — so the labels
vanished. It then keeps that in the BROWSER, in localStorage
(`wcpay_appearance_<where>`, with a `stylesCacheVersion`), and reuses it, so
a fix in CSS alone never reaches someone who has visited before.

`bespoke_checkout_card_fields_ink()` (customiser-master.php, wp_head on
checkout) listens for `wcpay_elements_appearance` — dispatched with the
freshly worked-out appearance before it is used and cached — and sets
`.Label`, `.Text` and `colorText` to #0D0D0D; it also forgets a saved
appearance whose `.Label` is not that ink. The rest of the box (test-mode
note, "save payment information", other gateways' text) is dark by
bespoke-master.css. The PayPal "Pay in 30 days" message is PayPal's frame:
its text colour is a PayPal Payments setting, not ours.

### 6.26 Every badge upload asks about copyright first

Before the file window opens for a badge, `bespokeBadgeNotice()` shows a
pop-up: badges protected by copyright (Premier League clubs) can't be
included and can only be ordered from an official club email address
(Nick, 17 Oct 2026). A capture-phase click listener on the document stops
the click on any input in `BESPOKE_BADGE_INPUTS` (`badge-file`,
`badge2-file`) — whether it came from the input, a label for it or a
script — and the notice's "Upload my badge" button clicks the input again
(a real user click, which browsers need before opening a file window).
It asks every time a badge is uploaded: `_bespokeBadgeNoticePass` lets
just that one click through. **A new badge upload input must be added to
`BESPOKE_BADGE_INPUTS`**, or it will skip the notice, **and its change
handler must go through `bespokeBadgeCheck()`** (§6.32), or it will skip the
professional club check.

### 6.27 Never write the page's own tags in customiser.html — not even in a comment

`customiser-frontend.php` doesn't parse customiser.html: it splits it with
regexes — `/<head[^>]*>(.*?)<\/head>/` for the styles and
`/<body[^>]*>(.*)<\/body>/` for the markup. The FIRST `<body …>` it meets
starts the markup, wherever it is. On 17 Oct 2026 a CSS comment said the
badge notice is "added to the page's <body>": the split started there, and
every product page printed the rest of the stylesheet as text (commit
affbaf1 fixed it). The same goes for `<head`, `</head>` and `</body>` — and
`</style>` / `</script>` inside a block end that block early.

**Rule:** customiser.html has exactly one each of `<head`, `</head>`,
`<body` and `</body>`. Write "the page's body", never the tag. The harness
(`tools/customiser-harness.mjs`) shows a red bar and logs an error when the
count is wrong — look at a harness page after every customiser.html edit,
not only at what the scripts do.
### 6.28 SEO packs: a group of products' names, wording and SEO in one go

`includes/customiser-seo-pack.php` (**Designs → SEO Packs**, `manage_options`)
applies a pack from `includes/seo-packs/*.php`: per product its name, web
address, both descriptions, Rank Math title / description / focus keyword
(`rank_math_*` post meta), categories (made if missing, parents first),
catalog visibility, menu order, the featured picture's alt text and the
BEspoke Page fields; per page only the Rank Math fields — a page's words
live in Elementor, so the review screen shows them with a Copy button each
(`'elementor'` in the pack). Review first; Apply keeps each post's original
values in `_bespoke_seo_backup` (written once, so applying again doesn't
overwrite them) and the run in `bespoke_seo_last_run`; Undo puts them back
and removes categories it made that are empty.

Products are matched by web address — the pack's new one first, then the
old ones in `match` — never by ID, so the same pack runs on staging and on
live. Product fields go through WooCommerce's CRUD, so a changed web address
leaves `_wp_old_slug` for WordPress's redirect. A pack file is `include`d
in a closure of its own and may load twice in one request: closures only,
no named functions.

**Running tags pack (17 Oct 2026):** the 16 tag products become "… Running
Tags" at "…-running-tags"; categories Running Tags › Awareness Running Tags;
the 15 awareness tags stay **visible** and get menu order 101–115, above
Personalised Running Tags', so the range page's grid (category Running
Tags, **Menu Order ASC**) lists Personalised first, then the 15 A–Z —
checked against the Store API with `orderby=menu_order`. The shop is an
Elementor Theme Builder product archive (#1882) whose Products widget runs
its **own query**, not Current Query (`/shop/page/2/` shows the same
products as page 1, and `?orderby=price` changes nothing), and leaves
products out **one by one**: Query → Exclude → Manual Selection lists each
mug and themed armband by name (the shop has a tile for each range
instead), and Nick added the 15 awareness tags there on 17 Oct 2026 —
not by category, so **every new mug, themed armband or awareness tag must
be added to that list by hand** or it lands in the shop. Three already
slipped through, on live and staging alike: Remembrance Day armband,
Grassroots Football mug, Aston Villa mug (asked Nick whether they're meant
to be there). Don't hide products from the catalogue instead: an Elementor
products grid skips such products, so the range page showed Personalised
alone when the pack set them to *search only*. That widget sorts by
**Menu Order DESC** and shows at most **28** products with no page 2:
until the awareness tags were excluded, they (101–115) sat at the top of
the shop and pushed the lowest six products, Personalised Running Tags
among them, off the end. Anything past 28 drops off silently, so watch the
count as products are added (19 in the staging shop, 21 in live's, on
17 Oct 2026). Every description is 600+ words (Rank Math's content-length
threshold) with the keyword early, in an H2 and ~1% density; each awareness
tag is written around its own cause, with one link to its main charity —
Nick: no money goes to them, so the copy never says it does.

**At launch — the running tags on live, in this order** (each step
learned on staging, 17 Oct 2026):
1. Copy to Live makes the products on live as drafts (names, addresses,
   wording, Rank Math, categories, pictures with alt text) but not their
   menu order — so apply the running tags pack on live (Designs → SEO
   Packs) for menu order 101–115 and anything else that differs.
2. Shop template #1882 → product grid → Query → Exclude → Manual
   Selection: add the 15 awareness tags by name (live's products get new
   IDs, so staging's list doesn't carry over). The shop must not list
   them; it shows 28 at most.
3. Duplicate the pre-designed armbands page (its canonical is clean on
   live now). Close every editor tab, then set the copy's slug to
   `awareness-running-tags` with Quick Edit.
4. In ONE fresh Elementor tab: the pack's words (SEO Packs screen, Copy
   buttons) — H1, intro, H2, button text, button link
   `/product/personalised-running-tags/`, the causes list (Text Editor,
   Text tab, between the grid and the questions), the questions; the grid
   **Source Latest Products**, Include → Term Running Tags + Awareness
   Running Tags, **Order By Menu Order, ASC**; SEO tab → Advanced →
   **Canonical URL empty**. Update, close the tab.
5. Apply the pack again: the page gets its Rank Math title, description
   and keywords (the duplicate arrives with the armbands page's).
6. Shop tile: duplicate the armbands tile product (6060), title Awareness
   Running Tags, permalink `awareness-running-tags`, Links to
   `https://bespokesport.uk/awareness-running-tags/`, picture
   `Awareness-Tags` with alt text. It lands beside the armbands tile.
7. Check from outside: the page lists Personalised then the 15 A–Z, the
   shop doesn't list the awareness tags, and `page-sitemap.xml` has the
   page; in Elementor, Rank Math should read 90.

**Launch holding page (Nick, 19 Oct 2026).** During the visible part of
launch the shop shows a holding page: Elementor → Tools → Maintenance
Mode, mode **Maintenance** (503 + `Retry-After: 600`, so Google treats it
as temporary), Who Can Access **Logged In**, template **Holding page**
(Saved Templates, page 7414 on staging): "We're updating our shop", with
links to facebook.com/BEspokeSportUK and instagram.com/bespokesportuk for
orders meanwhile. **The template must use Page Layout "Elementor
Canvas".** Without it, checked from outside: the holding page sat inside
the Theme Builder header (6607) and Astra's post meta ("By BEspoke",
"Previous Template"), the shop rendered its own archive template (1882)
with products, and products on the single product template (1284 —
shin pads, captains armbands, grip socks) said "Product not found". With
Canvas every page tested (home, gallery, shop, all product kinds,
categories, range page, cart) serves only the holding page, 503. My
Account stays reachable (200), which is harmless. Templates live in each
database: export it from staging and import it on live before launch day,
and keep Maintenance Mode disabled until the switch-over.

**Duplicating a page copies its web address and its Rank Math fields.**
Nick made the range page by duplicating the pre-designed armbands page, so
on staging it came out at `/pre-designed-custom-captains-armbands-2/` with
the armbands page's Rank Math title, description and **Canonical URL**.
The pack finds a page only by its web address, so it reported "Not here
yet" until the slug became `awareness-running-tags` (Pages → Quick Edit).
The canonical was a fault on the armbands page itself, on **live** too
(found 17 Oct 2026): Rank Math → Advanced → Canonical URL held the words
"Pre-Designed Custom Captains Armbands", so the page declared
`/Pre-Designed%20Custom%20Captains%20Armbands` as its real address (it
serves the same page, spaces and all) and Rank Math left the page out of
the sitemap. Clearing that box fixes both. Every other live page and
product canonicalises to itself (all 88 sitemap addresses and all 20
pages checked).

**An Elementor tab can save an old web address back.** Same day: after
the slug was changed with Quick Edit and the pack applied (it found the
page, so the slug was right then), a save from Elementor put
`…-armbands-2` back, along with an older button link and intro — most
likely a tab opened before the Quick Edit. The pack can't have done it: it
writes only the three Rank Math meta fields to a page. So close every
editor tab, make all the Elementor edits in one fresh tab, Update and
close it, and change the web address with Quick Edit last.

**Rank Math on the page:** 70/100 after the pack, at 350 words (Rank Math
counts the grid's product names and prices) with the keyword missing from
the old web address. The pack's "Causes list" block (Elementor copy, a
Text Editor's Text tab) adds the words and two charity links, and leaves
the focus keyword alone — the 15 product names already repeat it. With the
first 315 words in and the address fixed it scored **83** (green): 651
words, the remaining reds being keyword density 2.61% (17 uses, 15 of them
product names; Rank Math wants ≤ 2.5%), no sentiment word in the title,
and "use Content AI" (Rank Math's paid add-on — ignored). So the block
gained two paragraphs without the keyword (381 words in all) and the SEO
title became "Awareness Running Tags – Personalised for 15 Good Causes"
("Good" for the sentiment check).

**The range page's grid:** Source **Latest Products**, Include → Term:
Running Tags and Awareness Running Tags, Order By **Menu Order**, **ASC**.
It was made with Source "Manual Selection" (no products picked, the same
terms included), which kept date order whatever Order By said — switching
the Source fixed it (verified 17 Oct 2026).

**Not in the header menu** (Nick, 17 Oct 2026): the page is reached from
the shop, through its tile (a copy of the pre-designed armbands tile,
product 6060, with Page Links To → the page). The footer menus weren't
asked for.

**Shop strays:** the Remembrance Day armband and the Aston Villa mug were
added to the shop template's excluded products on staging and live (Nick,
17 Oct 2026); the Grassroots Football mug stays in the shop on purpose.

**Range page score:** 90/100 with the extra paragraphs and the new title
(728 words); the one red left is "use Content AI".

**Product scores after the pack (staging, Rank Math → Status & Tools →
Update SEO Scores, 17 Oct 2026):** all 16 running tags green, 82–87
(Personalised 86). Tiles (Page Links To products) are No Index, as
intended. Orange elsewhere (74–79): Holocaust Memorial Day, International
Women's Day, Professional League Inspired, Pride Captains, Mental Health
Awareness, Football vs Homophobia, Made for this Game, Love is Love and
World Cancer Day captain armbands, Personalised Double Sided Captain's
Armbands, and the Wolverhampton and Arsenal mugs. Checked from outside:
descriptions of 141–208 words (Rank Math's product minimum is 200) with
no subheadings and no links; the keyword used once, or never (Made for
this Game — quote marks split it — and Double Sided don't use theirs); a
few miss it in the meta description (Professional League's was the Baby
Loss armband's, pasted in), the picture's alt text (Women's Day, Mental
Health, Double Sided) or the title's start (Double Sided: "Lead Your Team
with …"). Personalised Football Boot Stickers has no Rank Math fields at
all, no category and no picture. The Hull City mug (5737) is named
"… Fan-Made Gift (Copy)" on live and staging alike.

**Trap: a variation can share its product's web address.** The Store
API's `?slug=pride-captains-armband` returns variation 4982 (empty, no
categories, £10), not product 4967 — so a check by slug reported the
Pride armband's description as one word, and Nick was told so before it
was caught. Read products by ID (`/wc/store/v1/products/<id>`). The SEO
pack's search looks at products only, so it finds 4967.

**Armbands and mugs pack** (`includes/seo-packs/armbands-mugs.php`):
those twelve, plus the Hull City name. Nick's wording is kept — tidied,
not rewritten — and gains a keyword subheading, the cause's day with one
link to the organisation behind it (HMD Trust, internationalwomensday.com,
Stonewall, Mind, Kick It Out, Cancer Research UK), the official sizes,
care from his washing guide with a link to it, and links to the range
pages; Rank Math titles (keyword first, a number) and descriptions
(≤ 160) where they missed, alt text where it lacked the keyword. Measured
before upload: 290–434 words, keyword ~1%, in the first 10% and in a
subheading. Entries find their product by `match` and name their row by
`label` (new in `customiser-seo-pack.php`), so names, web addresses, focus
keywords and short descriptions aren't touched — only the Hull City
`title`. The washing guide (`/captains-armband-washing-care/`) is on live
only — made after staging was copied — so that link 404s on staging until
launch.

**Boot stickers pack** (`includes/seo-packs/boot-stickers.php`): the
whole product page — description (476 words), short description, Rank
Math, BEspoke category, BEspoke Page fields. Facts from Nick (17 Oct
2026): pairs, waterproof, self-applied with no heat, MUST go on a clean
smooth surface, 1cm or 2cm high, posted 1st Class Royal Mail; the
material is not to be named. Lead time: up to 5 working days (Nick
wrote "> 5 day", then confirmed). It scored 78 at first (no link out, no
sentiment word in the title); with a Royal Mail link and the title
"Personalised Football Boot Stickers – 2 Sizes, Perfect Pair" it scores
**82** (staging, 17 Oct 2026).

**Scores after the armbands and mugs pack** (staging, 17 Oct 2026):
Professional League 77→82, Mental Health 77→82, Love is Love 79→82,
Women's Day 76→81, Football vs Homophobia 78→81, Made for this Game
78→81, World Cancer Day 79→84, Double Sided 79→86; Holocaust Memorial
Day 74→78 and Pride Captains 77→80 still orange. Their panels: every
product fails "Reviews are disabled on this Product" (product reviews are
off — live's product pages show only Description and Additional
information tabs; asked Nick whether to turn them on) and "Use Content
AI" (paid add-on); Holocaust also had no power word in its title (fixed:
"… – A Powerful Tribute"; products get no number or sentiment check);
Pride's density read 2.93% from 11 matches where the phrase appears 6
times — Rank Math counts every focus keyword saved, and the list screen
shows only the first — so the pack sets its focus keyword to the one
phrase. Result: **Pride 87**, **Holocaust 79** (the power word counted;
its remaining staging-only miss is the 80-character address — 71 on
live). Nick (19 Oct 2026): yes to product reviews, as long as each is
approved first — WooCommerce "Enable product reviews" (verified owners
only, star ratings on), WordPress Discussion "Comment must be manually
approved", and every product's Comments set to Allow by bulk edit
(Products → 200 per page → select all → Bulk actions → **Bulk edit** →
Comments: Allow → Update; 113 products take a minute or two). Both are
needed: with only the WooCommerce setting on, no product showed the tab.
Done on staging 19 Oct 2026 — the Reviews tab checked from outside on ten
products across armbands, mugs, tags, boot stickers and grip socks. Live
next, once Nick has seen the tab in his design. Note that Rank Math's URL-length check counts the whole
address (the range page read "The URL is 56 characters long" for
`https://staging2.bespokesport.uk/awareness-running-tags/`), and its
limit is 75 characters: a product slug of 34–42 characters fails on
staging (domain 9 characters longer) but passes on live, and 43+ fails
on both — so scores on live can come out a little higher.

**Undo covers the last pack applied only** (`bespoke_seo_last_run` holds
one run): apply one pack, check it, then the next. Earlier packs' posts
keep their `_bespoke_seo_backup`, so a per-pack undo could be built from
those if it's ever needed. **At launch** apply both packs on live too
(after Copy to Live has made the boot stickers product).

**The shop tile** on staging is a duplicate of the armbands tile (product
6060): title Awareness Running Tags, web address `awareness-running-tags`
(the tile's address matches its page, as 6060's does), Links to → the
page, its own picture. Everything else stays as copied — the tile only
forwards visitors to the page.

**Live page sitemap is stale (found 17 Oct 2026).** With its canonical
fixed, the pre-designed armbands page (live #6061) was still missing from
`page-sitemap.xml`, and Exclude Posts in Rank Math's sitemap settings is
empty. Comparing every page's REST `modified_gmt` with the sitemap showed
why: the page sitemap is a cached copy built between 22 Nov 2025 and
27 Jan 2026 — every page created since is missing (cookie-policy-uk,
captains-armband-washing-care, grip-socks-wash-acre,
grip-socks-washing-care, pre-designed-custom-captains-armbands) and pages
edited since (home, the-locker-room) keep their old lastmod. Post and
product sitemaps are current. Likely because the pages are all saved from
Elementor, which isn't clearing Rank Math's page sitemap cache. **Fixed
the same day** with a Code Snippet on live, "Rank Math – always build
fresh sitemaps":
`add_filter( 'rank_math/sitemap/enable_caching', '__return_false' );` —
Rank Math builds sitemaps on request (a hundred-odd links, cheap). Checked
from outside straight after: `page-sitemap.xml` lists all 19 published
pages with their real lastmod; posts and products unchanged. The empty
leftover `/grip-socks-wash-acre/` (title only, beside the real
`/grip-socks-washing-care/`) is now a draft. If that snippet is ever
removed, new and edited pages stop reaching the sitemap again.
### 6.29 One-file launch (built and tested 19 Oct 2026)

Nick, 19 Oct 2026, after seeing the launch checklist: "I would like it as
simple and quick and easy as possible" — and no rehearsal site (no room on
SiteGround for another copy). Copying staging's database over live stays
out (it would lose live's orders, customers, the pages made on live since
the copy, and live's payment and Meta connections). So the launch tool does
the work instead of Nick, and launch day becomes:

1. Back up live (SiteGround).
2. Upload the plugin zip (Plugins → Add New → Upload) and activate it.
   Live has no copy of the plugin today (its files 404 there).
3. Designs → Launch → **Holding page: on.** Built into the plugin — Nick's
   wording and look, 503 + Retry-After for everyone not logged in, admin,
   REST, AJAX, cron and payment webhooks untouched — so it is there the
   moment the plugin is, and needs no Elementor template on live.
4. Upload the launch file made on staging (Designs → Launch → Make the
   launch file), read the preview, click Apply. A progress bar works through
   it in small steps (no time-outs), in this order:
   files (design artwork, product assets, fonts — fetched from staging),
   fonts list, customiser settings, the design library (addresses and
   thumbnails remapped), products (existing ones updated; new ones made as
   drafts), Elementor pages and templates (homepage, header with its
   conditions, Awareness Running Tags page, shop template — image, product
   and category IDs remapped by web address), the SEO packs, reviews on,
   the four dropped products to the bin, Fancy Product Designer off,
   caches cleared. Every step keeps what it replaced; Undo puts it back.
5. Look round the real site while logged in (visitors see the holding page).
6. **Publish** — the new products, page and tile go live together.
7. **Holding page: off.**
8. A test order and refund; the outside comparison of every product and page.

Still by hand on the day: the backup and the plugin upload. The three option
changes from the runbook (shin pads made simple at £20, the pennant's option
names, the armband length labels) are in the tool since 19 Oct — see
"Options" below.

**As built** — `includes/customiser-launch.php`, Designs → Launch
(`edit.php?post_type=bespoke_design&page=bespoke-launch`, admins only):

- **The file** (`kind: bespoke-launch`, `format: 1`, `site`, `uploads`):
  `copy` (the Copy to Live product list, every published product, plus
  `_links_to`, `_links_to_target`, `rank_math_robots`, and the settings),
  `files` (path, size, md5 of everything in the three upload folders —
  listed, not packed), `fonts`, `designs` (slug-keyed, `_bespoke_*` meta,
  thumbnail as a picture reference), `elementor` (every published page and
  `elementor_library` post with `_elementor_data`, plus the kit: data, page
  settings, conditions, library type, page template, Rank Math title /
  description / focus keyword / robots — **never the canonical** — and
  `refs` naming each product, page, template and category ID by slug),
  `reviews`. A file made on the same site is refused.
- **Uploading writes nothing** but the waiting file (option
  `bespoke_launch_file`, autoload off). The preview lists every row by
  section; rows where live's copy was edited after staging's are unticked.
  New things the run will make are planned as `to-come:<slug>` so a template
  pointing at them is still listed.
- **The run** (option `bespoke_launch_run`) is a list of small jobs, one
  per admin-ajax request: files in eights, fonts, settings, designs in
  fives, each new product, products in tens, each Elementor doc, then
  Elementor's conditions cache and CSS, each SEO pack, reviews, the bin, FPD
  off, caches. Each job stores what it replaced; Undo runs them backwards.
  A failed job stops the run with its message; **Carry on** retries from it.
  New products and pages are made as drafts; templates are published (they
  only show where their conditions say). **Publish** publishes the drafts
  the run made, once.
- **Holding page** (option `bespoke_launch_holding`): `template_redirect`
  at priority 0, 503 + `Retry-After: 3600`, no-cache; anyone who can
  `edit_posts` sees the real site; robots.txt, feeds, REST, admin-ajax, cron
  and wp-admin are untouched. Admins can see it with `?bespoke_holding=preview`.
  Facebook `BEspokeSportUK`, Instagram `bespokesportuk`, the site logo.

- **Options** (built 19 Oct, Nick: yes): Copy to Live never touches options,
  prices or variations, so a separate step brings an existing product's
  option lists in line with staging's, before its wording. Two shapes only:
  *variable here, simple on staging* (shin pads) — made simple at staging's
  price; WooCommerce would force-delete the variations on the type change
  (`WC_Post_Data::product_type_changed`), so
  `woocommerce_delete_variations_on_product_type_change` is turned off for
  the save and the variations go to the bin instead (same IDs back on
  Undo; old orders keep pointing at them); and *variable on both* (pennant,
  armbands) — the lists are replaced with staging's and each variation is
  pointed at its new words, keeping its ID and price. Words are matched
  exactly, then by `BESPOKE_LAUNCH_RENAMED_OPTIONS` (Frilled → With Frill,
  Non Frilled → No Frill), then by the leading size ("24cm …"). Anything
  without a single answer — a value with no match, a list only one side
  has, an option staging sells that live hasn't got, two options becoming
  one — is shown in red with no tick box, for doing by hand. Undo stores
  each variation's `attribute_*` meta **before** the parent's lists change
  (WooCommerce reads a variation's choices through the parent's lists, so
  afterwards the old ones read as blank — caught by the test). Prices are
  never changed. The pennant moves from live's shared `pa_pennant-type`
  to its own "Pennant Type", as on staging; the shared attribute and its
  terms are left alone. Option-list differences checked against live's
  Store API on 19 Oct: exactly shin pads, pennant, and the Length lists on
  remembrance, Black History Month and referee armbands.
  `bespoke_copy_make_attributes()` (customiser-copy.php) is shared by this
  and Copy to Live's product making.

**Tested** on a throwaway WordPress (WooCommerce 11.2, Elementor 4.3, PHP
8.3) standing in for both sites — artwork served from a second address,
the new things removed and renumbered on "live", older copies of the
rest: 76 checks pass (plan, run, publish, every picture, ID and template
condition remapped, undo back to exactly what was there). Then the whole
thing through the screen: holding page on (503 to visitors on home, shop
and a product; robots.txt and REST 200), Start → 18 steps → Publish →
Undo → holding page off (200 again).

**Designs are matched by web address only — never by name.** Nick's first
real launch file (19 Oct, 106 products, 541 files / 77MB, 12 fonts, 272
designs, 23 Elementor docs) showed 52 design names shared by two to four
designs (four "Apex": `apex`, `apex-2`, `apex-4`, `apex-6`, one per
product; "Bolt" is `apex-3`), plus five unnamed drafts. Copy to Live's
`bespoke_copy_find_design()` falls back to the title when the slug isn't
found, so on an empty live each namesake would have been written over the
first one made — and a draft "Apex" could have taken over the real one.
Fixed: the file carries published designs only, and the launch finds
designs with `bespoke_launch_find_design()` (slug only). The test now
covers namesakes and a draft (104 checks pass with the options step). That real file's preview,
built on the test site: 2.9s, 260 steps, nothing written.

**What the preview will untick on live** (pages compared by REST
`modified_gmt`, 19 Oct): only Pre-Designed Custom Captains Armbands, edited
on live 17 Oct (its canonical fix) — leave it. The homepage (staging 5 Sep,
live 13 Feb) and every product are newer on staging, so they're ticked.

**Every product compared** (launch file vs live's Store API, 19 Oct): type,
price range and options match on all 88 shared products except the three
known ones — shin pads (variable S/M/L on live, simple £20 on staging),
the pennant (live's global `pa_pennant-type` Frilled / Non Frilled, staging's
custom "Pennant Type" With Frill / No Frill), and the Length labels on
remembrance, Black History Month and referee armbands (variations there
are "any length", so only the labels change) — and the glass trophy price,
which keeps live's £13–23 (Nick, 13 Sep).

**Dress rehearsal with the real file (19 Oct, file `bespoke-launch-2026-10-19-1541`).**
Nick's real launch file, run in full on the throwaway site — files and
pictures fetched from the real staging (read-only), 311 steps in all, about
45 minutes there (each request boots PHP in WebAssembly; a real server is
far quicker). All 541 files, 12 fonts, 267 designs, 103 products, the
options step and every page and template went through. What it found,
all fixed and covered by the test (104 checks):
- **The Gallery page fetched 129 pictures inside one step and ran past the
  300-second limit.** Pictures now come in their own "Pictures for …"
  steps, three at a time, before the page (`bespoke_launch_el_pictures()`).
  On live most pictures are already in the Media Library at the same path
  (shared history), so few are fetched.
- **Fetched pictures land in this month's folder**, so the preview didn't
  recognise them afterwards and showed finished pages as still changing.
  Pictures are now also found by where they came from
  (`bespoke_launch_copied_picture()`, the `BESPOKE_COPY_SOURCE` meta). The
  test's picture now sits in an older month folder so this can't hide again.
- **The SEO packs ran last and put pack wording back over later staging
  tweaks** (a focus keyword's spacing, an apostrophe). They now run before
  the wording and pages, and each pack step gives the products it touched
  staging's latest wording again — only fields the pack backs up, so its
  Undo still restores them. Packs still matter: they carry product names,
  categories and picture alt text, which Copy to Live doesn't.
- **A step that dies** (time limit, dropped connection) is retried by the
  screen up to three times, 5 seconds apart. One step at a time: the
  `bespoke_launch_busy` option (released at shutdown, 330 s at most) makes
  the screen wait if the server is still on the last step. New products and
  pages carry `_bespoke_launch_made` = the run's start time (pages via
  `meta_input`, products via `woocommerce_new_product`), so a retry finishes
  its own half-made page, or bins and remakes its half-made product, and
  never mistakes something from an earlier launch for its own. Files
  already fetched are skipped; a kept original is never overwritten.
  Tested on screen by killing the step straight after it made its first
  page: the run carried on by itself, finished that page, Publish published
  it, Undo binned it.

**Prep found on 20 Oct (launch moved to the week of 26 Oct — Nick away the
weekend before).** Compared from outside what the launch does NOT carry:
- **Versions:** live has auto-updated past staging — Elementor 4.3.4 (staging
  4.2.4), Astra 4.14.1 (4.13.11), WooCommerce 11.2.1 (11.1.0), Smush,
  products filter, consent API. Update staging to match and recheck before
  launch (Astra Pro stays unlicensed on staging). The rehearsal ran on
  Elementor 4.3.5 / WooCommerce 11.2.1, so the data side is fine.
- **The homepage carries an old four-box section** (shin pads, armbands,
  sleeves, water bottles, each "Explore Now"); the bottles box links to
  `/product/personalised-bottles/`, which the launch bins → a dead button
  on live. It's the only broken link in any travelling page (all 23 docs'
  links checked on staging). Fix it on staging (home is #1193 on both).
- **Postage class "letter"** ("Letter") is used by all 17 new products
  (running tags, boot stickers) and by no product live has. Shipping
  classes and their zone costs live in each database; if live lacks it,
  the launch makes it with no costs. Set it up on live beforehand
  (invisible: nothing uses it until launch).
- Menus match (live's footer adds Cookie Policy (UK), from Complianz,
  which only live runs — it stays). Live's only Custom Code output is the
  FPD Inside/Outside Button Fix script; with FPD off it finds nothing and
  returns, so switching it off can wait until after launch.
- **The plugin zip** (`git -c core.autocrlf=false archive --prefix=bespoke-customiser/
  HEAD bespoke-customiser.php includes assets templates`, 27.6MB, 542 files)
  matches what staging serves file for file (only two comment lines in
  `bespoke-brand-base.css` differ). Not pre-installed on live: WordPress
  offers "Activate" straight after upload, and activating early restyles
  live with no holding page.

**Before launch day, on staging:** bin Nick's Elementor "Holding page"
(superseded by the plugin's) so it doesn't travel in the file, and check
Elementor's own Maintenance Mode is Disabled.

### 6.30 Security review before launch (27 Oct 2026)

Nick asked for a full check of what goes live. Three read-only reviews
(customer-facing PHP; admin tools; customiser.html JS + site-wide modules),
then every finding verified here before fixing. Fixed and tested:

- **HIGH — SVG cleaning was a block-list and leaked.** `bespoke_sanitise_svg()`
  (customiser-ajax.php) let script through five ways, confirmed by running it:
  namespaced `xlink:href="javascript:"` (removeAttribute never removed it), a
  tab/newline inside "javascript:", `<set>`/`<animate>` rewriting a link,
  `<?xml-stylesheet?>`, and an HTML page wrapped round an `<svg>`. Both
  anonymous upload endpoints (badge, preview) use it, and the order screen
  links to the stored .svg, so an admin clicking it ran the attacker's script
  in the site origin. Now an **allow-list**: root must be `<svg>`; only
  drawing/text/gradient/clip/mask/pattern/filter/style elements; attributes
  in no namespace or xlink only, no `on*`; links and CSS `url()` only to `#id`,
  `data:image|font`, or this site's uploads (`bespoke_svg_url_ok`); no
  `@import`; comments and PIs dropped. Tested: 23 attack vectors blocked, all
  29 SVGs on staging come through with **no element or attribute removed**
  (`scratchpad/wp-test/www/svg-test.php`, `svg-attrs.php`).
- **MEDIUM — design artwork was inlined unfiltered.** The customiser fetches a
  design layer's SVG and clones it into the page (customiser-frontend.php
  `fetchSvgText`/`parseSvg`). Now: same-origin URLs only, and the parsed SVG
  goes through a JS copy of the same allow-list (`sanitiseSvgEl`). Tested in a
  browser: attacks blocked, 29 real files unchanged. `www.` and http both 301
  to `https://bespokesport.uk`, so same-origin holds on live.
- **Designs: admins only.** `bespoke_design` was `capability_type => 'post'`
  (any Author could publish one); its caps now map to `manage_options`, the
  reorder AJAX too. The save handler keeps `_bespoke_svg_url` / layer
  `file_url` only if they're this site's uploads. The edit screen renumbers
  layers (`array_values`) — keys from a crafted file were echoed unescaped.
- **Bulk Import never cleaned SVGs** (passed the path, ignored the result).
  Fixed; an SVG that can't be made safe is deleted with a message.
- **Upload folders:** `bespoke_protect_upload_dirs()` (main file) writes a
  versioned `.htaccess` ("# bespoke-protect 2") into all four plugin folders
  whenever it's missing or old — the three non-badge ones only got one on
  creation. Blocks `x.php.png` style names, adds `nosniff`, and sends SVGs
  with `Content-Security-Policy: sandbox` (inside IfModule mod_headers).
- **Launch file trust.** It's only accepted from `bespoke_launch_sources()`
  (filter; default staging2 → its uploads URL) — checked on upload and again
  in the files step. Files are fetched with `wp_safe_remote_get`, capped at
  their declared size; SVGs are cleaned before writing, with `came`/`kept`
  md5s kept in option `bespoke_launch_svg_md5` so a second look still finds
  them "already here" (`bespoke_launch_have_file`). `bespoke_launch_safe_path`
  rejects hidden files and any script-like extension in any segment.
  `el_match` only matches pages and templates. Design meta: only the plugin's
  seven keys, each cleaned as the design screen does (start text keeps its
  line breaks — 12 awareness tags are two-line; checked all 267 real designs
  come through identical). New products: pictures only from staging's
  uploads; `_links_to` only to this site.
- **Holding page now closes the shop to non-staff** — Store API writes
  (`rest_pre_dispatch`, `/wc/store*` non-GET), classic checkout, add-to-cart
  validation and the customiser's own add-to-cart. Reads stay open.
- **Disk:** a site-wide 1 GB/day ceiling on anonymous uploads
  (`bespoke_upload_budget_spend`), on top of the per-address limit.
- **Backslashes:** `_elementor_page_settings` (launch, and its Undo) and Copy
  to Live's product writes weren't slashed, so `\f101` in CSS lost its
  backslash. Fixed.
- **Debug snippet:** `snippets/snippet-26-read-files-ajax-ACTIVE.php` (Code
  Snippets #26, untitled) returns plugin source to ANY logged-in user — and
  WooCommerce lets anyone register. Removed from the repo and the export;
  **Nick must delete #26 in Snippets on staging and live** (it isn't plugin
  code, so the zip doesn't touch it).

Checked and fine: every admin handler has capability + nonce; prices are
never taken from the browser (variation matched server-side; the band-width
"label vs variant" note is harmless — label, recorded variation and price
agree); customer text is escaped everywhere it's shown; no unserialize of
input; flag lookup has no traversal; launch options/reviews limited to named
keys.

Left for later (Low): translated wording inserted with innerHTML in a few
customiser.html labels (admin/translator-controlled; TranslatePress isn't on
live yet); no script-blocking CSP (would break the inline customiser — a
`frame-ancestors`/`object-src` one is safe if wanted); orphan badge/preview
files are never cleaned up; Google Fonts (Anton) sends visitors' IPs to
Google — self-host or mention in the privacy notice.

**Verified on staging after Nick's upload (27 Oct):** the product page carries
the new cleaner; the Ice design (SVG base + PNG patterns) draws; a PNG badge
uploads; an SVG badge with onload, a javascript: xlink link and a `<set>` was
stored with all three gone and its drawing kept; an HTML-wrapped "preview"
was refused; `x.php.png` / `.phtml` under the upload folders → 403 (the
`.htaccess` is live; SVGs get no CSP header because nginx serves static
files — expected, the cleaning is the real control). Snippet #26 isn't on
live at all and is in the bin on staging (binned snippets don't run).
Staging now matches live's versions except Astra Pro (unlicensed). Both run
PHP 8.2.35 (Ultrafast PHP: staging inherits the main site's PHP and its
variables). SiteGround support couldn't confirm `session.upload_progress`;
Nick sets it in Site Tools → Devs → PHP Manager → PHP Variables.

PHP "php2shell" (CVE-2026-109618/-109619, patched 21 Oct in 8.2.35/8.3.36/
8.4.27/8.5.12): SiteGround mitigated before release and patched all servers
the same day, no customer action. CVE-2026-115560 (23 Oct, unpatched,
"unusual configurations"): mitigation `session.upload_progress.enabled=0`;
the plugin uses no PHP sessions, so it's safe to set — Nick asked SiteGround.
Staging's WooCommerce 11.1.0 has CVE-2026-106608 (shop-manager privilege
escalation, fixed 11.2.0): update staging. Staging holds a copy of live's
customer accounts — protect or delete it after launch (not before: live
fetches files from it).

### 6.31 LAUNCHED — 29 Oct 2026

Live runs the new shop. Launch file `bespoke-launch-2026-10-29-0722.json`
(staging, 07:22): 162 steps, no errors, holding page up about 3½ hours
(most of it fixing what Nick found looking round). In order:

- **Preview:** two templates came unticked as "live's copy newer": the Shop
  archive (ticked by hand — staging's version hides 88 products from the
  grid, incl. 15 awareness tags) and Customized products MAIN (left: staging
  only added customiser shortcodes, which our own PDP template covers).
- **Nick published the new products by hand**, so Publish had nothing to
  record and "Clear this page" never appeared → fix: Clear shows whenever a
  run has finished (7474b15).
- **Grip socks missed its customiser:** live's copy was edited 22 Oct, after
  staging's, so its row was left unticked. Second pass with the same file,
  only that row ticked. Also learned: after a run, a second preview lists
  ~20 products as "Description, Short description" changed with "live
  newer" — false alarms (what customers read is identical; the stored HTML
  differs invisibly, and today's run made live "newer"). Worth normalising
  the comparison (line endings / kses entity changes) before the next launch.
- **Fixes from Nick's look round, all now live:** Surprise Me keeps to
  "Allowed colours" (trophy base/cap); full-width Astra layout forced for
  every customiser product (`astra_get_content_layout` → `page-builder`;
  running tags + remembrance armband were boxed at 1240px); Add to basket
  mint on non-customiser products; Proceed to checkout one line (wpautop
  `<br>`); old FPD orders: design shown large + Download, and every picture
  listed with the customer's upload first; grip socks name down to size 16
  (outline thins below 40); double-sided inside starts blank (sameBadge
  default false, and turning it on copies from the face that has a badge);
  badge cards clickable to change their badge. Nick uploaded the first batch
  to live by mistake instead of staging — harmless (holding page up).
- **Checked from outside after opening:** 120/122 pages clean (cart and
  checkout noindex, correct); dropped products 404; security headers on;
  postage for "letter" items £2.85 UK / £11.85 international, mugs £4.85;
  Nick's test "Flat rate" isn't offered to guests; shin pad customiser draws
  with 22 designs, no console errors.
- **Sitemaps 404 after launch** (they worked before): only Rank Math's
  rewrite rules went — product URLs work. Most likely FPD's deactivation
  flushed rewrite rules inside our admin-ajax step, where Rank Math doesn't
  add its sitemap rules. Fix: re-save Settings → Permalinks. (Next launch:
  flush rewrite rules in a normal admin request after deactivating plugins.)

**Same day, after opening:**
- Permalinks re-saved → sitemaps back. Launch page cleared. Custom Code "FPD
  Inside/Outside Button Fix" switched off (double-sided armbands checked: no
  errors). Nick keeps the launch JSONs (only public page content in them).
- Water-bottles box left on the homepage: the product comes back soon — give
  it the slug `personalised-bottles` or relink the box.
- **Staging is gone.** Archived first to the NAS, `…\BEspoke Customiser\OLD
  STAGING SITE\`: `staging-wp-content-2026-10-29.zip` (12.4 GB, 102,492
  files, 8.8 GB of it old FPD customer uploads) and `dbnkedx3iwu0sx.sql`
  (290 MB, 157 tables, siteurl staging2) — both checked complete; they hold
  customer data. Then Destroyed in Site Tools (its label read
  "staging.bespokesport.uk"; the site was staging2). Live loaded nothing from
  staging (123 pages + 140 CSS/JS checked first). **To try a change now, make
  a fresh staging copy of live (WordPress → Staging → Create) and destroy it
  after** — and still never Full/Custom Deploy.
- **Canonicals:** 27 pre-designed armbands on live carried a Rank Math
  Canonical URL of `https://bespokesport.uk/pride-captains-armband/` (copied
  when they were duplicated from Pride, long before launch — the launch never
  writes canonicals), so Rank Math left them out of the sitemap. Nick cleared
  them by hand; the product sitemap went 77 → 103. World Autism Day (5166)
  still didn't list: its Catalog visibility was "Search results only" (from
  staging, by mistake), which also kept it off the pre-designed armbands page.
  Set to Shop and search → 104 products, all 29 themed armbands on the page.
  Only the three shop tiles stay out of the product sitemap, which is right:
  their landing pages are in page-sitemap.xml. The Football Legends mug
  (5494) is a shop tile that redirects to `/custom-shirt-mugs/`, so its
  canonical there is right.
- **Homepage cards (`bespoke-homepage.css`):** on phones the title now scales
  with its card so PERSONALISED / GAMECHANGER never split mid-word; the
  "Uncategorised" label is hidden on the three shop tiles (Player of the
  Match Trophy 3413 and Double-Sided Armbands 4885 had Uncategorised as well
  as BEspoke — untick it, or their BEspoke label hides too).

- **Product data for Google (`includes/customiser-schema.php`, live 29 Oct):**
  Search Console's Merchant listings flagged all 58 products for missing
  brand, shippingDetails and hasMerchantReturnPolicy (plus validFrom, left
  alone). A `rank_math/json_ld` filter now adds brand "BEspoke Sport"; the
  cheapest UK rate a logged-out visitor pays (worked out from the shipping
  zones — £2.85 / £4.85 / £6.95 by class — cached per product until the
  shipping settings or the product change; never while logged in, because
  the UK zone holds Nick's test-only Flat rate); 3–5 working days to make
  and 2–3 to arrive (really 1–3; Nick quotes 2–3 to be safe); returns not
  permitted. Tested on Playground with Rank Math (needs
  `rank_math_is_configured` or it prints nothing) and checked on 8 live
  products. Nick then asks Google to Validate fix on each warning.

- **Club name at checkout (`includes/customiser-checkout.php`):** Nick wants
  the club on every badge order, to find a sharper badge when an upload is
  poor. The only place was WooCommerce's "Company name (optional)" (snippet
  #5's rename to "Club Name" was never active), and most left it empty. Now
  a required **Club name** field (billing, priority 25 — after last name)
  appears only when a basket line has `badge.url` anywhere in its
  customisation (outside, inside face, left running tag; not `badge2`).
  WooCommerce saves it as order meta `_billing_club` (and customer meta
  `billing_club`, so it prefills); shown under the billing address on the
  order screen and in the order emails. Classic checkout (live is classic —
  checked). Note `WC_Checkout` caches its fields per request: tests must
  reset `fields` between baskets. 20/20 on Playground.
- **Starter CSP** (main plugin file, `send_headers`): `object-src 'none';
  base-uri 'self'; frame-ancestors 'self'; upgrade-insecure-requests` —
  nothing that can block scripts/styles/fonts/payment frames. Live pages
  checked for <object>/<embed>/<base>/http:// assets first: none.
- **Translated labels:** `bespokeT()` strips `<` and `>` from translations
  (not from the English); callers building HTML were the face tabs, tag
  toggle, colour zone and boot size row; attribute callers use setAttribute.
- **Custom Code on live: nothing prints.** Checked 11 pages + every combined
  CSS file: no Simple Custom CSS and JS output at all; the 66xx entries in
  `custom-css-js/` only ever existed on staging, and 4910 (FPD fix) is off.
  The other inline 28px homepage title rule is `bespoke-brand-base.css`.
- **Plugin backup** on the NAS: `bespoke-customiser-plugin-2026-10-29.zip`
  (git archive of HEAD: main file, assets, includes, templates). SiteGround's
  daily backups cover live's files and database too; GitHub has every version.

- **Fonts served from the plugin (`assets/fonts/`, `customiser-global-fonts.php`):**
  Anton was the only font reaching Google (every page). Inter and JetBrains
  Mono had NEVER loaded for customers: the page CSS `@import`s sat below
  `:root{}` (ignored) and customiser.html's `<link>` is dropped when
  customiser-frontend.php prints only its styles and body — customers saw
  system fonts. Nick's PC has Inter installed, so it looked right to him.
  Now all three are declared inline in <head> (latin + latin-ext woff2 from
  Google, OFL; Inter/JetBrains Mono variable), Latin Anton preloaded. Elementor
  (Roboto) and Astra (Montserrat, Racing Sans One) already serve locally. Left:
  the launch holding page still links Google; Poptin's script loads on every
  page but its account answers "Client restricted"; the contact page's Google
  Map isn't held back by Complianz.

- **Translation (TranslatePress on live, 29 Oct):** free + Personal, licence active,
  AI words topped up. French added with Active OFF (admins only), floating switcher
  off, brand strings excluded from auto, `.bcp-fs-name`/`.bcp-fs-current` (font
  names) excluded from translation, whole site translated (no path limits). First
  French pass: basket/checkout/prices fine (sizes are sent from JS state, never
  DOM text); AI got product nouns wrong (Shin Pads → "Chaussettes", armbands →
  "bracelets", From → "D'après") — Nick fixes those in the Translation Editor.
  Plugin text that TranslatePress can't reach was made translatable (commit
  cc0e2f2): CSS `content` labels (Step, basket eyebrow), missing i18n keys, and
  `translation-block` on hero headlines so a <span> doesn't split the sentence.
  WooCommerce's own strings need its French language pack (Updates → Update
  Translations). Before going live: Activate French, switcher on, crawl every
  /fr/ URL twice to translate + cache, then GSC.

- **French clean-up (29 Oct, Nick approved, done in wp-admin via TranslatePress's own
  tools):** 27 Glossary terms (armband→brassard, shin pads→protège-tibias, grip
  socks→chaussettes antidérapantes, shirt→maillot, Man of the Match→Homme du match,
  The Locker Room→Le Vestiaire, grassroots→amateur …); ~700 strings fixed with the
  Glossary "replace in dictionary" tool (whole phrases, so gender agreement comes
  along); single labels saved through the editor API (From→À partir de, hero
  "À partir de <b>10 £</b>", Skip for now, First Class). AI howlers worth knowing:
  "soutien-gorge" (bra) for support/shin pads, protège-cheveux, prothèses de cheville,
  golf, antistatique. Product slugs that were built from bad translations fixed
  (protege-tibias-personnalises, brassards-de-capitaine-personnalises,
  drapeaux-de-corner-personnalises, fanion-de-football-personnalise, …). The 9 blog
  articles are EXCLUDED from French (machine translation of long text stayed
  ungrammatical even with the Glossary). "Personalised Player Cards" 3356 is the
  Small variation of 3352, not a duplicate; 3352's French slug is now the clean
  cartes-de-joueur-personnalisees. Plugin 1.4.1 (no "inc. VAT"), 1.4.2
  (step name in Next button), 1.4.0 duties fee, 1.3.0 Facebook consent hold.
- **1.4.3 — product pages cut off on phones.** customiser-frontend.php prints
  customiser.html's head `<style>` blocks into the page verbatim, so ANY bare
  `body` rule in customiser.html styles the whole site. Its standalone-preview
  `body{display:flex;justify-content:center;padding:20px}` turned the site's body
  into a flex box: #page shrink-wrapped to 480px on a 412px phone. Both body rules
  are now `body.bespoke-customiser-standalone` (the class is on customiser.html's
  own body tag, never printed). Never write `<body` inside a comment in
  customiser.html: the plugin takes the body content from the first `<body`.
  Same release: on phones the TranslatePress floating language button slides
  out of the way while the active step's button row is in the bottom strip
  (`bespoke_customiser_print_switcher_dodge()` in customiser-i18n.php).
- **1.4.4 — flag missing on page open.** Nick then moved the floating flag to the
  TOP of the screen, but the 1.4.3 rule still hid it while the button row was in
  the bottom strip — which on a phone is where the row starts, so the flag only
  appeared after scrolling. The rule now hides it only while the row truly
  overlaps the flag, wherever TranslatePress floats it (slides up if top, down if
  bottom). Test note: the in-app pane freezes CSS transitions, so read the
  end state with `transition:none`, not mid-animation values.
- **French second clean-up (29 Oct, evening).** ~400 more French strings fixed by
  hand (themed armbands were "Collier/Cravate/Bande", mugs "Cafetière/Bouilloire/
  Moule", Bournemouth "Boulogne", running tags "Chapeaux/Chants", MS as "SLA") and
  100 French slugs rewritten (`brassard-de-capitaine-*`, `mug-inspire-*`,
  `etiquettes-de-course-*`). TranslatePress keeps ONE slug translation per English
  slug, so a page and a product sharing a slug share the French one too.
- **Product pages were never cached** (English and French): an unused "Recently
  Viewed Products" widget in Astra's hidden "WooCommerce Sidebar" made WooCommerce
  set `woocommerce_recently_viewed` on every product view → SiteGround
  `SKIP_CACHE_SET_COOKIE`. Nick deleted the widget; product pages now HIT (~0.1 s).
- **Rank Math "site URL has changed" notice is a false alarm**: it is raised during
  French page loads, where TranslatePress makes `home_url()` end in `/fr`. Never
  click its reconnect (it would register the licence to `/fr`); dismissing it
  stops the check for good.
- **German (30 Oct), 1.4.6.** No glossary for German: TranslatePress drops glossary
  terms in verbatim and lowercases them when the English is lowercase, which
  breaks German grammar and capitals. Its "Informal" setting is ignored, so German
  uses "Sie" (Formality = Formal). About 1,100 strings and 114 slugs were fixed by hand.
  Customiser messages printed through `__()` are in TranslatePress's gettext
  dictionary, not the regular one. After machine-translating a language, check
  printf placeholders (it wrote "1 %dmm") and invented brand names (it added
  "adidas"). `nextLabel()` in customiser.html no longer lowercases the step name
  on German pages.
- **1.5.35 — shin pad sleeves download for Photoshop (8 Dec).** Nick: sleeves print from the shin pad design
  files, placed into his sleeve sheets. `bespoke_ps_kind()` gives `shinpad_sleeves` the kind `sleeves`, so the
  button and Bulk action cover them. The order file is the shin pad one (`bespoke_ps_payload_shinpads( …, 'sleeves' )`)
  with `kind: sleeves`, `boxes: sleeve`, and each spot as fractions of the preview's SLEEVE: every sleeve design's
  base is ShinSleeves-Traditional.png, whose coloured part is L x 111.2–591.8 y 184.7–937.8, R x 611.7–1095.5
  y 183.2–939.3 of 1200 (measured from the live file's alpha, 8 Dec). Zones come from the sleeve design posts
  ("Pad background" → BG, "Pattern", "Pattern 2" …). The script's buildSleeves() opens
  `\\DS718\nld\BEspoke\Shin Sleeves\<Small|Medium|Large> Sleeve.psd`, saves it as the print file, reads the two
  sleeve groups' masks (Small 1358×1890 at x 440 / 1796, y 295; Medium 1417×2185 at x 337 / 1795, y 148; Large
  1583×2329 at x 139 / 1779, y 76; these are also the fallback), fills in the shin pad design file as for shin pads
  (saved as "<order> <design> sleeves design (for <size>).psd"), then places that file into each sleeve group in
  place of the visible smart objects there, scaled so the pad FILLS the sleeve (max of the two ratios: Small 0.849,
  Medium 0.933, Large 0.995, matching Nick's own sheets) and centred on it. Spots move from sleeve fractions to the
  part of the pad that shows (sleeveToPad). Filed under `Shin Sleeves\Orders\<club>` (setting `ordersSleeves`).
  zoneKey() now treats "Pattern 1" as "Pattern"; alias splat → "01 Paint Splat". Six sleeve designs have NO shin pad
  design file (Stripe, Sniper, Hunter, Finisher, Camo, Arrows): the script stops with "No design file". Paint Splat's
  layers aren't named BG / Pattern yet. Tested in the stand-in (scratchpad mock-ps-sleeves.mjs / run-sleeves.mjs,
  PHP in php-wasm sleeve-php-test.mjs), not yet in real Photoshop.
- **Photoshop script — single downloads filed like bulk ones (8 Dec, script only, plugin unchanged).** Nick
  saves each order's own "Download for Photoshop" file into the Orders folder, so the script built the PSD there.
  Now a one-order file is built where it is only if it sits inside a club folder (inClubFolder(): any folder below
  the product's orders folder, compared from "BEspoke/" down so \\DS718, N: and Synology Drive agree). Anywhere
  else (the Orders folder itself, Downloads…) it goes through the bulk route: clubFolder(), the order .json written
  there under the bulk name and the downloaded file removed, badge saved there, "Already built" PSDs skipped.
  Tested in the stand-in (scratchpad mock-ps-single.mjs / run-single.mjs / test-inclub.mjs), not yet in real Photoshop.
- **1.5.34 — national teams in the badge check (8 Dec).** See §6.32. 14 national team crests
  (the home nations, Republic of Ireland, and the big football nations) added to
  tools/badge-check/extra-clubs.json; assets/badge-check.json rebuilt (159 clubs). Includes 1.5.33.
- **1.5.33 — sticker box fixed on the live checkout (8 Dec).** See §6.32. On live, 1.5.32's box broke
  the page: tiles scattered, the box's border wrapped round the billing details, the order summary
  dropped to the bottom, and picks didn't highlight. Cause: the checkout floats billing left and the
  summary right (the box sat between them), and the checkout is an Elementor text widget that runs
  wpautop (a <br> between every radio and label). Box now inside the billing column, one-line
  markup, radio inside its label, CSS/JS in the footer. Checked on the live page in Chrome.
- **1.5.32 — big European clubs in the badge check; sticker box tweaks (8 Dec).** See §6.32. Nick's
  answers before installing 1.5.31: the badge list adds 38 big European clubs (Real Madrid,
  Barcelona, Bayern, PSG, Juventus…, listed in tools/badge-check/extra-clubs.json). Sticker box:
  "one for each boot" → "whilst stock lasts"; Northern Ireland added as a tile marked "Out of stock"
  (new setting; Nick has none printed yet). Mixed baskets with boot stickers still get the freebie.
- **1.5.31 — professional club badge check; free home nation boot stickers (7 Dec).** See §6.32. Both are
  new files (customiser-badge-check.php, customiser-free-stickers.php) plus assets/badge-check.json. The
  stickers start switched OFF: WooCommerce → Settings → Shipping → Free boot stickers.
- **1.5.30 — banner second line (4 Dec).** Nick: add, on a new line, that we will try to remove backgrounds from
  uploaded badges. Own element (.bcp-note-line, display:block) so TranslatePress gets it as one whole sentence.
- **1.5.29 — armband badges bend round the band; banner centred, no icon (4 Dec).** Nick on 1.5.28: "SO much more
  accurate", but one scale per badge looked squashed, not in perspective. bespokeWrapStrips() draws each lower
  badge as 24 upright strips clipped from the same picture, each placed by bespokeBandWrapAt() at its own spot,
  so the side toward the middle is wider, the far side narrower, and the top/bottom follow the band. The
  band-mirror copy stays as the drag target (hit area, outline, handles) with its picture hidden; strips have
  no pointer events and are rebuilt by fastDragTransform (badge keys) and after fastPinchSize('badge'). A
  rotated badge keeps the plain copy. Banner: icon removed, text centred (Nick).
- **1.5.28 — armband lower band = the flat band wrapped; banner louder (4 Dec).** Nick on 1.5.27: dip near the
  middle not deep enough, and badges should sit like the design does (the red between badge and black). The
  old mirror used one 1.222 scale about the centre, which put the lower badges ~25–40 units too far in (the right
  one touched the black) and too small. Now BAND_MIRRORS.armbands.wrap: x = 608 + 487·sin((xf−600)/330) (fitted
  to the Vanguard stripe in both views, r 0.999; a = half the 3D band width 112–1087); y = same fraction of the
  band height as on the flat band (137–436) between the 3D top/bottom edges, ellipses 587+30k and 989+99k,
  k = √(1−((x−600)/487)²) (fit within 1px from Armband-Band-BG-Col.png); scale(sx, sy) = (487/330·cos θ, local
  band height/299), so copies are narrower toward the sides and dip toward the middle. bespokeBandWrapAt() +
  bespokeMirrorPlace() (replaces bespokeMirrorTransform; also gives each copy its own data-drag-scale), and a
  resize on a copy uses that copy's scale. Running tags still use positions. Banner: 16px, first sentence bold,
  two separate sentences for TranslatePress, slow mint glow (none with reduced motion). Proven on the live page
  in Chrome by injection with real artwork before building; harness checks for all three band products.
- **1.5.27 — armband views line up; "for design and visual purposes only" banner (4 Dec).** Customers told Nick
  the badges on the flat and 3D views don't line up. Measured the 3D band from Armband-Band-BG-Col.png (same
  shape 5cm/8cm): front face y 618–1088 at the centre, 610–1068 at x=300, so its middle line is 853 at the
  centre, ~835 at the badges. BAND_MIRRORS.armbands now: badges y 835 (was 830), "C" y 853 (was 892, too low),
  plus curve {cx 600, a 460, b 57}: a lower-band copy drops by b·√(1−((x−cx)/a)²) relative to its default as it
  nears the centre (a badge slid in toward the "C" slides down the band). bespokeMirrorTransform() builds every
  mirror wrapper's transform (badge + text layers), and fastDragTransform() updates the wrapper during a drag.
  Running tags (no curve) unchanged. New .bcp-visual-note banner before .frame on every product: "The BEspoke
  customiser is for design and visual purposes only. We tidy up and recreate ALL designs before we make them."
  (Nick's wording, tidied). Static page text: hand-translate in 5 languages after install.
- **1.5.26 — Orders list "Items" column (30 Nov).** Nick checks orders on his phone and wanted what each order is
  without opening it. customiser-orders-list.php adds an "Items" column after Total (classic screen and HPOS), one
  short line per Order summary row (bespoke_order_summary_rows, so it matches the order screen box):
  "3× Captains Armband — 16cm Band (U6–U8) · Strike · 8cm Band"; "Personalised" dropped, options cut at 70
  characters, more than three lines = two plus a "+ N more" <details>. 12px type. On phones (≤782px) WordPress
  hides extra columns; this one is forced to show full width under the Total line, its data-colname label hidden.
  32ch wide on a computer (needs !important: another rule held it at 110px). Hideable in Screen Options. Layout
  tried on the live list in a 390px iframe and at 1480px before building; php-wasm scratchpad test-1526.mjs.
- **1.5.25 — boot sticker menu in every language (29 Nov).** The sticker menu ("Name, initials or number",
  "One line, up to 90mm long", "save £x", Next / "Pick at least one"), the Text / Flag step names, the flag shape
  notes and the country list's two group names were written by the script in English, so every language showed
  English (Nick: translate them). They now go through bespokeT(), with keys in customiser-i18n.php, and the menu
  ids are on the dynamic-translation skip list. Country names stay English (they go on the order as they are).
  After install: open each language's boot sticker page so the gettext rows appear, then save hand wording.
  Same day, on live: free UK sticker delivery (method 23) now from £16 (was £15), and Code Snippet 28's notice
  says "£16 or more" (Nick: "£16 maybe?"); the method title "over £15" still holds, all prices being whole pounds.
- **1.5.24 — boot stickers: basket title and first price (29 Nov).** After 1.5.23 went live and the 5mm
  variations were added (7944-7950), a visitor basket of a 5mm name + 10mm flag was right (£15, "Size: Name 5mm ·
  Flag 10mm", checkout titled with the product name), but the basket PAGE title still read "… – Text + Flag, 10mm":
  another filter on woocommerce_cart_item_name (not ours, not a Code Snippet; likely Extra Product Options or Astra)
  appends the variation's options. customiser-boot-sizes.php now adds its own woocommerce_cart_item_name filter on
  wp_loaded at PHP_INT_MAX for lines with sizes (product name only). Also the buy bar showed the product's lowest
  price (£5, a 5mm flag) on page open while the ticked name costs £10: bespokeBootChooserInit() now reprices it.
- **1.5.23 — boot stickers: 5mm, and each sticker picks its own height (29 Nov).** Nick wanted a smaller 5mm option
  (10mm "can be quite big"; he has tested 5mm prints), mix and match: 5mm Name £8, Flag £5, Badge £8, All three
  £19. The sticker menu has a 5mm / 10mm (/ 20mm for flag and badge) switch inside each picked row (S.bootSize; it
  replaces the 20mm tick box, and old saved designs' S.bootLarge still reads as 20mm). Prices come from variations:
  each set at 10mm, at 5mm (all 5mm) and, with flag/badge, at 20mm (those 20, text 10); a mix = 10mm price + each
  changed sticker's share of the difference (bespokeBootSetPrice() and bespoke_boot_price(), same rule). New
  includes/customiser-boot-sizes.php recalculates the price in woocommerce_before_calculate_totals, sets the line's
  name to the product's, and shows/saves "Size: Name 5mm · Badge 10mm" (basket and order line meta "size").
  The 5mm variations are added on live AFTER 1.5.23 is installed: older code reads "5mm" as 10mm and would sell
  at the 5mm price. 5mm only appears once those variations exist. Tested: harness (18 price mixes, preview, payload)
  and php-wasm (scratchpad test-boot5.mjs).
- **1.5.22 — boot stickers: they grip on first contact and are made to stay on (26 Nov).** Nick tested taking one
  off a boot: it needed hot water and shaving off with a sharp knife. He wanted a disclaimer on the product page,
  in his words. The notice above the sticker options (customiser.html, .bcp-boot-surface) now reads: "Boot stickers
  must go on a smooth, clean surface and will not stick to cloth or suede. They grip on first contact and are made
  to stay on, so line them up carefully: they can't be moved once applied, and removing one can (if not careful)
  damage the boot." Also 26 Nov, on live (product 7648 description, through the REST API): a new "Please read
  before you apply" h2 section between "How to apply your boot stickers" and "Looking after your boot stickers".
  The live description has hand-added sections that seo-packs/boot-stickers.php doesn't have (How to apply,
  Looking after, Please read): applying that pack again would wipe them. Competitors checked 22 Nov: Boot DNA
  (the one direct sticker seller found) has no first-contact or damage warning, only surfaces to avoid.
- **1.5.21 — Processing and In Progress orders at the top of the Orders list (18 Nov).** Nick asked for them to
  "always sit at the top". "In Progress" is WooCommerce's on-hold status renamed (reports/orders/totals: on-hold →
  In Progress); "Thank You Sent" (wc-thank-you-sent) is another custom status. HPOS is off (system_status), so the
  list is edit.php?post_type=shop_order: includes/customiser-orders-list.php prepends "CASE post_status WHEN
  'wc-processing' THEN 0 WHEN 'wc-on-hold' THEN 1 ELSE 2 END" to the main query's ORDER BY (posts_clauses, only
  is_admin + edit.php + shop_order + main query). Same for HPOS through woocommerce_orders_table_query_clauses,
  flagged by woocommerce_order_list_table_prepare_items_query_args. Any column sort still applies within each group.
  Tested on php-wasm (scratchpad test-orders-list.mjs); check on live after install.
- **1.5.20 — two or more armbands are a Large Letter (18 Nov).** Nick: "2 or more armbands … fall into Large letter
  due to thickness". A woocommerce_cart_shipping_packages filter at 21 gives copies of the armband items (class 201)
  the Large Letter class (39) when a package holds 2+ armbands and isn't already a Small Parcel, so the zone's
  Large Letter price applies and the UK untracked letter no longer fits. One armband keeps class 201. Also 18 Nov
  on live: grip socks (4777) "Fits in one large letter" 1 → 3 (Nick: up to 3 pairs, then a parcel), so 1 pair +
  1 armband is a large letter.
- **1.5.19 — postage from Click & Drop prices; UK untracked letter only for a letter; weights hidden (18 Nov).**
  Nick buys postage on Click & Drop now (Royal Mail online price guide Oct 2026). His rules (18 Nov): customer pays
  the Click & Drop price at 500g + £3, rounded up to .95; Europe gets "launch" prices (+£1) until 31 Mar 2027, then
  review; overseas everything tracked; UK Tracked 48 £4.85 (large letter) / £6.95 (parcel), Tracked 24 £5.85 / £7.95,
  and an untracked 1st Class letter at £3.85 for one armband (or Letter-class items). Done on live 18 Nov through
  the REST API (backup: NAS shipping-settings-backup-2026-11-18.json): tracked prices by class (armband = Letter
  = tracked large letter 100g price; Large Letter at 500g; Small Parcel at 500g by the zone's dearest country);
  every overseas untracked method switched off (not deleted); Romania moved from Europe Zone 2 to 3 (£15.00 at 500g);
  all 33 armbands in Large Letter (and their 66 variations, which had their own class) moved to class 201
  "Captains Armbands Shipping", which costs the same as Large Letter in the UK. Code here: woocommerce_package_rates
  at 21 removes any "untracked" rate for GB unless bespoke_postage_fits_letter() (Letter-class items and at most
  one armband); wc_product_enable_dimensions_display false hides Weight under Additional information. The UK
  methods are changed only once 1.5.19 is installed, or the £3.85 letter would show for every UK basket.
- **1.5.18 — the order summary's armband sizes say who they fit (18 Nov).** Nick asked for size and age:
  bespoke_summary_band_size() gives "16cm Band (U6–U8)", "32cm Band (“Average” Build Adult)" … in his size-button
  wording (16 U6–U8, 20 U8–U12, 24 U11–U15, 28 Young Adult / Smaller Build Adult, 32 “Average” Build Adult, 36
  Bigger Build Adult), not each product's own bracket. Live wording checked 18 Nov through the Store API: all 29
  captains armbands (Band Width) and the 3 with Width/Length (4852, 4842, 3549) give the right ages. On those 3,
  "Width" is the thickness (5cm / 8cm), so it goes to Options as "8cm Band", not Size.
- **Photoshop script — one badge file per picture (18 Nov, script only, plugin unchanged).** Order 7906 had two
  armbands for two clubs (Relentless, Strike). badgeFiles() named the file "<order> badge.png" and used any file of
  that name already there, so the Strike band got the Relentless badge. badgeFile() now uses a name only if it is
  free or holds the very same bytes (File.length, then a BINARY read); otherwise "<order> <design> badge.png", then
  "… badge 2.png". Shin pads use the same code. Also in a Bulk actions run, a second line with the same design and
  size is no longer skipped as "Already built" by the first one's PSD, and its order .json gets " (2)" instead of
  overwriting the first (madeThisRun). Tested in the stand-in on 7906's real order files (scratchpad
  mock-ps-1518.mjs / run-1518.mjs), not yet in real Photoshop.
- **1.5.17 — "Order summary" box on the order screen (17 Nov).** Nick asked for the order's products and sizes at
  a glance, just above the products. includes/customiser-order-summary.php adds a meta box (bespoke-order-summary)
  on wc_get_page_screen_id('shop-order'), moved straight after woocommerce-order-data in $wp_meta_boxes, plus a
  tiny script that puts it before #woocommerce-order-items if the boxes were rearranged. Columns: Product, Size,
  Options, Qty; identical lines added together; Total items. Size = the item's visible options whose name has
  size/width/length/diameter (not thickness), with long bracketed notes cut ("16cm Band (Very Small – …)" → "16cm
  Band"); without one, the customiser's data.size, except boot stickers (their data.size says 20mm while the
  option and the heights say 10mm). Options = the other visible options, with the design first (not grip socks or
  stickers). A variation's name is cut at "<span> - </span>". Tested on php-wasm with real live order lines
  (scratchpad test-summary.mjs).
- **1.5.16 — untracked only when it is cheaper than tracked; postage zones by Royal Mail zone (15 Nov).** Nick
  wants customers to pay what posting really costs plus a £2–3 margin. Settings changed on live by REST (backup
  of the old ones: NAS `BEspoke Customiser\shipping-settings-backup-2026-11-15.json`): new zones Europe Zone 1 (#4),
  Europe Zone 2 (#5), Europe Zone 3 (#6), World Zone 2 (#7, Australia/NZ/Pacific), from Royal Mail's world-zones
  page; "International Delivery" (#2) is now "Rest of the world (World Zone 1)", last. Every international method
  is now "per order" with a full price per class (Letter 273, Large Letter 39, Captains 201 = Large Letter, Small
  Parcel 40, and no-class = Small Parcel), no base cost. Price = Post Office counter price (Oct 2026) + £1.50
  admin + £2, rounded up to the next .95; letters at 100g, large letters at 250g, small parcels at 500g until
  products have weights. USA (#3) untouched for now. customiser-postage.php: a woocommerce_package_rates filter
  hides any rate named "untracked" that costs the same or more than the cheapest "tracked" one (USA and World Zone
  2 parcels, Europe Zone 2 parcels).
- **1.5.15 — too many for one large letter is priced as a Small Parcel (13 Nov).** Order 7873 (12 Nov): 4 pairs of
  grip socks to Ireland, untracked, charged £5.95 (Large Letter class) but posted as a small parcel for £12.05. New
  includes/customiser-postage.php: Product data → Shipping → "Fits in one large letter" (meta
  `_bespoke_per_large_letter`, variations use the parent). Each item fills quantity ÷ that number of one envelope;
  over 1, a `woocommerce_cart_shipping_packages` filter gives COPIES of every product in the package the Small
  Parcel class (slug shin-pads-bottles-tumblers, filter bespoke_postage_small_parcel_slug, else the name), and sets
  `bespoke_postage` on the package so its rate hash changes. The basket and order items keep their own class. The
  order's shipping line gets "Sent as: Small Parcel (too many for one large letter)". Empty box = no limit, as
  before. It only charges more where a zone method HAS a Small Parcel cost: on 13 Nov both untracked methods
  (International [9] £5.95, USA [8] £5.45, per class) had none, so shin pads went untracked at the letter price too.
  Tested on php-wasm with stand-in WooCommerce classes (scratchpad test-postage.mjs).
- **1.5.14 — fades run down the band itself; Copy buttons for address and club (12 Nov).** Nick said yes to
  making a gradient show the two colours a customer picks. The raster branch of buildLayer() (customiser-
  frontend.php) ran the fade down the whole 1200 picture. Now alphaRuns() reads the design's base picture
  (layer 1, passed as `shape` in the stack) and fitGradient() gives each separate piece its own fade: an armband
  picture holds the flat band (y 135–438) and the 3D band (582–1092). Patterns follow the base shape (their own
  pictures have gaps); with no readable base a layer uses its own top and bottom. Checked on live's band picture
  in a test drawing. New orders save colours.gradient_fit = "shape" (sent as bespoke_gradient_fit; inside face
  in its colours JSON); the order card only shows "On the band" for older orders, and the Photoshop script uses
  the picked ends for "shape" orders, placing each layer's fade by where it sits in the BG layer (fadeAt,
  topBottom). Copy buttons: club name (after billing) and shipping address (after shipping; billing when there
  is none), as WooCommerce lays it out, one line per line; bespoke_admin_copy_button() takes a tooltip.
  Default form values set to 8cm on England (5212) only; the other 27 pre-designed armbands still to do.
- **1.5.13 — design names and gradients on orders (12 Nov).** Nick found two orders built wrong in Photoshop.
  (1) 7864 said "Club" but the customer chose Bolt. The customiser saves a design as sanitize_title(title), but
  bespoke_design_label() looked keys up by post address, and on live the armband "Club" (7172) has the address
  "bolt" while "Bolt" (7136) is "apex-3". So every Bolt order read "Club" in the basket, emails, order card and
  Photoshop file (which then showed the Club design): 7727 and 7864 since launch. "Design 4" read "Sniper" the
  same way (no orders yet). New bespoke_find_design_post($key, $type): title first (published first, $type picks
  among namesakes), address only as a fallback. Used by the label and by bespoke_ps_design_zones (shin pads).
  (2) 7799 printed #b42e2e: the customer set a background gradient #b42e2e → #ff0000. The order card showed only
  #ff0000 and the script used the first colour. Raster layers get their gradient over the WHOLE 1200 picture
  (customiser-frontend.php buildLayer), and the band is y 137–436 of it, so the band really showed #bd2929 →
  #cf1d1d (matches the preview PNG pixel for pixel). The armband card now shows the picked ends AND "On the band"
  (bespoke_gradient_part(), opt gradient_band); every generic card shows gradients. The script builds a real
  Gradient Overlay (-90°, align with layer) from the band colours and switches the Color Overlay off; tested in
  the stand-in (solidFill and solidFillMulti) on 7799 and 7864, NOT yet in real Photoshop. Shin pads still get
  the first colour of a gradient (their layers mix SVG and PNG). Open question for Nick: make the website run a
  gradient over the band itself, so what a customer picks is what they see.
- **1.5.12 — armbands open on 8cm (11 Nov).** Nick asked for 8cm bands to be selected when a customer first lands.
  BG_VARIANT_LABELS.armbands gets `startAlt: true`; initBgVariantToggle() sets S.useBgAlt = true for it unless the
  page was reopened from the basket (bespokeRestoreInfo(); the restore step runs after and brings back the saved
  choice). Applies to every type whose base is armbands: captains, double-sided, referee, awareness and country
  bands (33 products on 11 Nov, all selling 8cm in every length; 8cm is +£2, +£3 double-sided, so the price a
  customer first sees goes up by that). The DOMContentLoaded price seed wrote the base (5cm) price over the header
  after init, so it now calls bespokeRefreshPriceDisplay() when S.useBgAlt is on: that also fixes a basket Amend of
  an 8cm / No Frill / Inside & Outside design showing the cheaper price until something changed. Simulated on live
  1424: header and buy bar £12.00, 8cm button selected, 8cm variation found, 8cm preview art uploaded.
- **1.5.11 — blog post featured image under the title, 3:2 (10 Nov).** Nick: the four new blog posts "look very
  strange with big block imagery at the top". Astra prints the featured image as `.post-thumb-img-content` FIRST in
  `.entry-header`, above the title, at its "large" size and pushed left (a 576x1024 portrait block on boxing and
  running tags). bespoke-blog-page.css §4b only styled `.post-thumbnail`, which Astra never prints. New §4b2: the
  header is a flex column, title then meta (now centred) then the image, max 900px wide (title width), cropped 3:2
  from the centre, 14px radius. customiser-blog.php 1b sets `sizes` on the post's own featured image only
  (begin/end_fetch_post_thumbnail_html) so the browser fetches a file big enough for 900px. Prototyped on live in
  Chrome (1707px) and the pane (375px: image 331x220, no sideways scroll). Older Elementor posts mostly have the
  featured image switched off in Astra; 5305 shows one and gets the same treatment. Christmas (7759) uses a square
  advert card, so the crop cuts its top text: suggested Nick picks a photo or a landscape version.
- **1.5.10 — photo strip loads its own photos, at tile size (10 Nov).** Smush lazy load (lazysizes) rewrites the
  strip images to a blank placeholder + data-src/data-srcset and sizes to "auto, (max-width: 900px) 220px, 320px".
  Two problems on live: (1) lazysizes judges visibility late inside the sliding, clipped strip, so a tile could show
  blank for a moment after fast arrow presses; (2) our script set loading=eager, and "auto" sizes only work on lazy
  images, so browsers fell back to 100vw and downloaded the 1500px originals (~1 MB each). Now the images carry
  `no-lazyload skip-lazy` (lazy-load plugins skip them), and when the strip comes within 400px of the screen the
  script sets sizes explicitly and copies any data-src/data-srcset itself, then marks them lazyloaded so lazysizes
  leaves them alone. Tested by injection on live shin pads: all 30 tiles loaded before the strip was on screen, and
  uncached photos came down as the 600x600 copies. Photo strips now on 7 products (see the BEspoke memory).
- **1.5.9 — photo strip buttons line up with the content edge (10 Nov).** Checked 1.5.8 on the live boot stickers
  page after install: on a computer with a normal scrollbar the prev/pause/next buttons sat ~7px right of the
  content edge, because the whole `.bs-photos` section was 100vw wide (100vw includes the scrollbar). Now only
  `.bs-photos__viewport` runs full width (`margin-left: calc(50% - 50vw)`); the section and its buttons stay in the
  `.bs-shell` content column. Measured on live by injection: buttons end at the content edge (1368.67 at 1440,
  355.33 at 375), arrows still land a photo on 56px, no sideways scroll.
  Also: the pause button used to get its name from an aria-label the script swapped to English "Play the photos" /
  "Pause the photos", so translated pages went back to English after one press. Its name is now two hidden
  `.bs-photos__sr` texts inside the pause and play icon spans (CSS shows one), which TranslatePress translates.
- **1.5.8 — moving photo strip under the customiser (10 Nov).** Nick asked for photos on the boot stickers page,
  "directly under the customiser on a moving carousel". New `[bespoke_photos]` shortcode (customiser-product-page.php),
  printed by templates/single-product-bespoke.php between the customiser and the green ticker. It shows the
  product's WooCommerce **Product gallery** photos in their gallery order; customiser pages hide WooCommerce's own
  gallery, so this is the only place they show. No gallery photos = nothing printed (no other product had any on
  10 Nov). The main product image is not repeated. Square tiles, 320px (220px under 900px), full screen width,
  drifting left at 28px/s; stops on mouse hover, keyboard focus, 3s after a drag/swipe or arrow press, and for good
  with the pause button; drag/swipe either way (touch-action pan-y keeps page scrolling); prev/next step one photo
  lined up with the content edge. Reduced-motion devices start paused. The script copies the printed set until it
  covers the screen (copies aria-hidden, alt=""), so a product with only 2 photos still has no gap. Inline script
  (printed once, no jQuery), CSS in bespoke-product-page.css §16. Boot stickers (7648) got 8 photos (media
  7790-7797, alt text set). Prototyped by injecting into the live page in the pane at 687px and 1440px: tiles,
  alignment, copies, arrows, pause and a mouse drag measured. `.bs-photos__track` is on the TranslatePress
  dynamic-translation skip list (customiser-i18n.php): the copies have no text and the track moves every frame.
- **1.5.7 — header search icon stays on screen (8 Nov).** The Elementor header (template 7682, section 643ba606)
  has three columns; the right one (6e95c8c3) is set to about 4.6% on tablet and phone (~45px), but holds our
  injected basket button (40px + margins) and the search toggle (40px). The icons overflowed it, so the search
  icon poked past the screen edge: pages scrolled sideways ~12px on phones and ~25px at 1009px wide, and at
  1440px it sat 36px outside the content edge. `bespoke-master.css` now lets the column holding
  `.bcp-header-cart` take its icons' width (`:has()`), the menu column (`.elementor-widget-nav-menu`) takes the
  rest, and the basket button no longer shrinks to 22px. Measured on the homepage, a blog post and the shin pad
  page at 375, 1009, 1040, 1280 and 1440px (previewed in the pane): no sideways scroll, logo unchanged, the menu
  moves ~50px left on desktop. Same day Nick asked for the two in-article H1s to become H2, "Young Baller" with a
  capital, and the shin pad size table's Small column to read "Up to" (it said ">12" etc.). Those are post edits
  in Elementor, not plugin changes.
- **1.5.6 — blog posts read properly (7 Nov).** All nine posts are Elementor-built, so two site-wide rules in
  `bespoke-brand-base.css` reached into them: the hero rule made any H1 in an Elementor section 72–140px Anton caps
  (shin pad size guide, youth kit checklist), and the "eyebrow" rule (`.elementor-widget-text-editor p:first-child`)
  put the first paragraph of every text block in caps with wide spacing. Astra also capitalised every heading.
  `bespoke-blog-page.css` §4g2 now sets, inside `body.bespoke-blog-styled.single-post .entry-content` only: H1 34px
  (28px under 768px) Inter, H2–H6 Inter without caps (H4–H6 19px), text-editor paragraphs without caps or spacing.
  The Locker Room's intro (a paragraph typed into an H3 heading widget) reads as an 18px muted paragraph. Measured
  on all nine posts before and after (previewed in the pane). Left for Nick: the two in-article H1s should be H2
  (one H1 per page), the orange size-table header (#ff6600, inline) and orange button, and the Small column of the
  shin pad size table reads ">12" / ">140CM" (more than). Site-wide: the header search widget sticks out ~10px on
  phones and ~26px at desktop width, so the page can scroll sideways.
- **1.5.5 — 32cm / 36cm armband note (5 Nov).** Under the size buttons, every armband-base product (captains,
  double-sided, referee, remembrance …) shows `#size-note-white` when 32cm or 36cm is picked: "On 32cm and 36cm
  bands, the design fades into white at each end. This white part sits under the arm, so it isn't seen when worn."
  (Nick's wording, made plainer). Static HTML, so TranslatePress translates it; `bespokeSizeNote()` shows or hides
  it from `selectSize()` and `renderSizes()`. Nick is adding the same sentence to each armband product description.
- **1.5.4 — double-sided armbands download for Photoshop (4 Nov).** The button and Bulk action now cover
  `double_sided_armbands`. The order file is the outside as before, plus `inside` (design, colours, text, text
  boxes, badges, images, `positions`: exact / starting spots) and `double_sided`. The customiser now sends the inside
  face's `positions_all` and `rotation` in `bespoke_face_inside`; orders before 1.5.4 lack them, so the inside's
  badges and "C" go on the armband starting spots (330/870/600, y 290, or the saved placement). The script copies the
  master band before filling the outside and builds the inside in row 2 of the same sheet, not mirrored (Nick: the
  print settings flip it); row 3 on 5cm is hidden; quantity > 1 → "print this sheet N times". The file name ends
  "double-sided"; an inside badge that is the same picture as the outside one reuses "<order> badge.png".
- **1.5.3 — shin pads download for Photoshop (4 Nov).** The button and the Bulk action ("Download for Photoshop")
  now cover shin pads too (type `shinpads` only). The order file has `kind: shinpads`, the Small/Medium/Large size,
  the design's colours under its own layer names (`zones`: BG first, then "Pattern", "Pattern 2" … in the design's
  order — Tramline lists Pattern 2 first), and each pad's name, number and badge as fractions of that pad. The
  preview pads are x 114.5–553.5 and 655.5–1092.5, y 181.5–1004.5 of 1200 (pad-base SVG centred on 603.5, 593).
  The script opens the design's file in `\\DS718\nld\BEspoke\Shin Pads\00 Designs`, colours it, copies each example
  name/number's style onto new text (digits-only text is a number), places the badges, hides the examples, saves it
  Large, and for Small/Medium puts it into the "Design" smart object of Nick's size file with Replace Contents.
- **1.5.2 — every element's position saved (4 Nov).** Orders now carry `positions_all`: each element's spot by key
  (badgeL/R, nameL/R, numL/R, text boxes), so the coming shin pad Photoshop export can place both pads' name, number
  and badge where the customer did. The older `positions` fields only held the left ones.
- **1.5.1 — many armband orders at once (3 Nov).** Orders list → Bulk actions → "Download armbands for Photoshop"
  gives one `bespoke-photoshop-batch-1` file with every single-sided armband line in the ticked orders. The script
  files each into its club folder under `\\DS718\nld\BEspoke\Armbands\Orders` (a folder whose name the club starts
  with counts; otherwise a new one), saves the order and badge there, builds, saves, closes, and skips any already built.
- **1.5.0 — armband orders download for Photoshop (3 Nov).** `includes/customiser-photoshop.php` adds a
  "Download for Photoshop" button under each single-sided armband line on the order screen. It saves one
  `.json` file holding the design, colours, size, thickness, text and both badge spots, with the badge pictures
  inside it. Positions go out as fractions of the preview's flat band strip (x 44–1155, y 137–436 of 1200,
  measured from `armbands-mask.png`), so the script can lay them on any band length. `tools/photoshop/BEspoke Order.jsx`
  reads that file into Nick's 5cm / 8cm master PSDs on the NAS. The second badge spot's position is now saved
  (`badge2.x` / `badge2.y`); older orders mirror the club badge.
- **1.4.10 — size names translate (31 Oct).** The size button's big label and the review line go through `bespokeSizeName()`, which reuses the Small / Medium / Large wording;
  `data-size` and `S.padSize` stay English, so orders are unchanged. 1.4.9's new labels were then saved by hand in all
  five languages: a new gettext row is English on first load, then machine translated badly, and no value may hold `&`
  (it shows as `&amp;`). Shipping, 31 Oct: USA has its own zone (£11.25, Small Parcel +£6.60) and 13.5% + £1.50 duties fee;
  International is £13.35 including the £1.50 Post Office admin, Small Parcel +£1; France pays customs on delivery. Mugs
  and trophies moved to Small Parcel. SiteGround's Antibot AI challenges admin AJAX in bursts: keep requests 20s apart.
- **1.4.9 — remaining blinks and step-1 English (30 Oct).** The customiser's labels (`applyProductLabels`), size
  buttons and band / frill / print buttons now go through `bespokeT()`, and are on the skip list. They were written
  in English on every refresh for TranslatePress to re-translate, which blinked, and anything written before its
  observer started stayed English ("Band thickness" and adult sizes on the first step). On-screen only: orders still
  take English from `S` and `BG_VARIANT_LABELS`. Button labels split at the first space (`_setVariantBtnLabel`), so
  translations start with the number ("5cm brassard"). Design names stay English in the basket and at checkout
  (`dd.variation-Design`). Over 300 machine-translated customiser and basket rows were corrected by hand.
- **1.4.8 — preview letters vanish on translated pages (live bug, 30 Oct).** TranslatePress's
  `trp-translate-dom-changes.js` blanks any text that changes until `trp_get_translations_domchanges`
  replies, so the name on the preview went blank for about 0.7s on every click and keystroke, and the
  customer's typing went off for machine translation one letter at a time (S, SM, SMI…). Fixed with the
  `trp_skip_selectors_from_dynamic_translation` filter in `customiser-i18n.php`: preview text, font and
  design names, typed values on the review step, colour codes, and the desktop heading and hint. Do NOT
  put `data-no-dynamic-translation` on the whole customiser root: tried it, and "Background", "Text size"
  and others turn English because they still rely on TranslatePress. Design names now stay English
  everywhere, like font names. Tile labels were being machine translated (Strike became "Streik").
- **1.4.7 — no colour changes on Firefox phones (live bug, 30 Oct).** The picker
  moved and `S.bgColor` updated, but the armband never changed. Every preview got
  a copy of the layers with the SAME tint filter ids. Firefox takes the first
  `url(#id)` match in the document, which sat in a hidden step, and it cannot use
  a filter inside `display:none`, so it painted the raw artwork. Desktop was fine
  because its first match was showing. `bcpUniqueSvgIds()` now gives each copy its
  own ids. Reproduced and proved in real Firefox 132 against the live page.
- Basket/checkout/account (1190/1191/1192) excluded from Rank Math's sitemap;
  Speed Optimizer lazy load off (Smush does it).

**Still to do:** orphan badge/preview cleanup (report first); translation on
live (TranslatePress); the contact-page Google Map behind a "Show map" button
(next release); Nick removes the Poptin plugin.

**Meta tracking is healthy (checked 29 Oct, so §10 item 10 is out of date):**
pixel "BEspoke Sports - Meta Pixel" 6438976462798898 (BE:spoke portfolio;
the two other BEspoke pixels are empty spares), Conversions API + browser,
27.1K events in 28 days, no Diagnostics errors. After launch: PageView,
ViewContent, AddToCart and InitiateCheckout all arriving (the customiser's
AJAX add-to-cart is counted). Purchase last came 13 h before launch — confirm
it updates on the first real post-launch order.

### 6.32 Professional club badge check, and free home nation boot stickers (1.5.31, 7 Dec 2026)

**Badge check.** People still uploaded Liverpool, Arsenal and so on past the
copyright notice (§6.26), and refunding them still costs the card fee. Nick
wanted it automated and free. Every badge upload (`handleBadge`,
`handleBadge2`) now goes through `bespokeBadgeCheck()` in customiser.html
before it's used: the picture is fingerprinted in the customer's browser and
compared with `assets/badge-check.json`. Nothing is sent anywhere.

- The list: Premier League, Championship, League One, League Two and Scottish
  Premiership clubs of 2025–26 and 2026–27 (107 clubs), two published
  pictures each (Wikipedia's crest and TheSportsDB's badge), each also read as
  "saved onto white". The pictures are kept in the NAS folder
  `BEspokesports Web\BEspoke Customiser\Badge check`, never in the plugin.
  New season: `node tools/badge-check/fetch-clubs.mjs "<folder>"`, then
  `fetch-images.mjs "<folder>"` (slow: both sites rate-limit), then
  `build.mjs "<folder>"`, then `test.mjs "<folder>" [list of grassroots
  badge files]`.
- The fingerprint (between `BADGE-PRINT START` / `END`, which the Node tools
  run too, so keep it plain ES5): background off (see-through pixels, or the
  edge colour of an opaque picture, flood-filled from the edge), trimmed,
  then 8×8 colours (4 bits a channel) and a 64-bit hash of 32×32 brightness,
  plus the aspect. Distance = colour + 0.25 × hash + aspect penalty.
  `BESPOKE_BADGE_LIMIT` is the cut-off. A shape mask was tried and dropped:
  nearly every badge is round or a shield, so it matched look-alikes.
- Tested (test.mjs) against ~440 real badges from Nick's order folders: it
  caught the professional ones customers had sent (Man City, Arsenal,
  Tottenham, Liverpool, Portsmouth, Aston Villa, Leeds) and no grassroots
  badge. Copies of the list's pictures (JPEG on white, small, low quality, on
  grey) are caught ~99%; a different version of a club's badge often is, not
  always. A badge on a black background, a photo of a shirt, or a redrawn
  badge isn't.
- A match shows the amber box (#bcp-badge-notice.bcp-bn-stop): "Choose a
  different badge" (clears the input and opens the file window) or "This is
  a mistake, continue" (Nick's wording). Continuing keeps the badge and
  records it in `_bespokeBadgeFlags`; at add-to-basket
  `bespokeBadgeFlagsInUse()` sends the clubs of flagged badges still on the
  design as `bespoke_badge_flag`, saved as `data.badge_flag`.
  customiser-badge-check.php shows it as a red box on the order line, an order
  note, a red line in the Orders list Items column, and a line in the shop's
  new-order email. If the check can't run (no list, odd file, over 4 s), the
  badge goes through as before.

**Free boot stickers** (customiser-free-stickers.php). Nick had England,
Ireland, Scotland and Wales stickers printed to give away. UK orders (the
shipping country, or billing if not shipping elsewhere) with anything other
than boot stickers in the basket must choose one nation at checkout ("Your
free gift"): a pair, one per boot. Orders of boot stickers only, and non-UK
orders, don't see it (the box is shown or hidden by the country fields, and
the server checks again). Not advertised (Nick). Saved as
`_bespoke_free_stickers`; shown as a "FREE boot stickers (a pair)" line in
the Order summary box and Orders list (via the new `bespoke_order_summary_rows`
filter), under the shipping address, in both order emails and on the
customer's order page. Settings: WooCommerce → Settings → Shipping → Free boot
stickers: Off / Only me (testing: shop managers and admins) / On, and the
nations on offer (take one off when it runs out). Flags come from
assets/flags/<Nation>.png.

**1.5.32 changes (8 Dec 2026).**
- Badge list: big European clubs from `tools/badge-check/extra-clubs.json`
  (each with its own customer-facing name, slug, TheSportsDB spellings and
  country). fetch-images.mjs merges that file into clubs.json on every run, so
  a new season's fetch-clubs.mjs doesn't lose them. Add or remove clubs there.
- Stickers: the intro now says "whilst stock lasts". Nick's Ireland stickers
  are the tricolour; he has no Northern Ireland ones yet, so Northern Ireland
  is on offer but in the new "Out of stock" setting
  (`bespoke_free_stickers_out`, default "Northern Ireland"): shown last, greyed,
  dashed, "Out of stock", its radio disabled, and refused by the server if
  posted anyway. If every nation is out of stock the box doesn't appear.
  The tiles are now the plugin's own markup (not woocommerce_form_field), so a
  single option can be disabled.

**1.5.33 (8 Dec 2026): the live checkout's two traps.** Anything printed on
the checkout must allow for both:
- `#customer_details` floats left and `#order_review_heading` / `#order_review`
  float right. Output from `woocommerce_checkout_after_customer_details` (or
  any hook between them) lands between the floats: its border/background
  wraps round the billing column and the summary drops below it. The box now
  uses `woocommerce_after_checkout_billing_form` (inside the billing column).
- The checkout page is an Elementor text widget, so the whole checkout goes
  through wpautop: every newline in our HTML becomes `<br>`, loose inline
  content gets `<p>`, and `<style>`/`<script>` get wrapped too (WooCommerce's
  own "ship to a different address" label already carries a `<br>`). So:
  print markup as one line, give grid items their own `<div>`, never rely on
  `input + label` (the radio is inside its label; picked state is a JS class
  plus `:has()`), hide stray `br`/empty `p` inside the box, and print CSS/JS
  in `wp_footer` (flagged by `$GLOBALS['bespoke_free_stickers_shown']`).
  3 tiles across (3 + 2) in the billing column and on phones; 4 nations = 4
  across, 2 on phones.

**1.5.34 (8 Dec 2026): national teams in the badge check.** Nick said yes to
adding national team badges. extra-clubs.json now ends with 14 national
teams: England, Scotland, Wales, Republic of Ireland, Northern Ireland,
Brazil, Argentina, France, Germany, Spain, Portugal, Italy, Netherlands,
Belgium (slugs `nt-…`, names "England national team" etc., so the warning
reads "This looks like the England national team badge"). Wikipedia's
picture for each team article is its crest. TheSportsDB's senior Ireland team
isn't found by the free search, so Ireland's second picture is the U21 badge
(the older FAI crest; Wikipedia's is the 2024 one). Test (159 clubs, 464
fingerprints): copies 98%, other versions 88%, grassroots + all 127 readable
flags in assets/flags: 8 caught, every one a real professional or national
badge (the new one is a past order's Northern Ireland FA crest). No flag came
closer than 0.203 (limit 0.13).

## 7. Tooling notes (for you, on the new machine)

- **There is no PHP locally.** `tools/` in the repo has what you need — run `npm install`
  in that folder once:
  - `node tools/phprun.mjs lint <file.php>` — a real PHP 8.3 parse check (php-wasm).
    `php-parser` is installed too for a second opinion. **Always lint PHP before telling
    Nick to upload — a syntax error white-screens his site.**
  - `node tools/phprun.mjs render includes/customiser-hero-world.php out.html` — renders
    the hero shortcode with the WordPress functions stubbed, so its markup and script can
    be tested in a local page without a WordPress install.
  - `node tools/serve.js <folder> <port>` — zero-dependency static server. The Browser
    pane shows `file://` pages outside the project as static snapshots (no CSS, no
    images), so anything with relative assets has to be served. `.claude/launch.json`
    has a `hero-test` entry serving `C:\Users\nickl\Documents\GitHub` on port 8765.
- **`sharp`** (Node) converts frames to AVIF; **`ffmpeg-static`** pulls frames out of an
  MP4 losslessly (the portrait hero render arrived as a video).
- **Browser tooling:** the in-app browser tools work well against staging. Two traps:
  - `javascript_tool` **does await Promises** now — verified 10 Sep 2026: an async IIFE with
    awaited timeouts returns its result. (An older note said it did not; if a call ever comes
    back empty, fall back to kick-and-poll through `window.__x`.)
  - The MCP content filter **blocks returning raw page HTML/URLs** — return booleans,
    measurements and short strings only, never page content.
- **A collapsed Browser pane renders the page at 0×0.** `document.hidden` is true, `innerWidth`
  and `innerHeight` are 0, `(orientation: portrait)` MATCHES (0 is not less than 0), screenshots
  come back blank and rAF is suspended — so a desktop test run like that silently exercises the
  portrait code. `resize_window` gives a real viewport even while collapsed; shim rAF with
  `setTimeout`; and verify a canvas by pixel-matching rather than by eye: draw each candidate
  frame with the same cover-fit into an offscreen canvas, shrink both to 48×48 and compare.
  That proved every hero stop pixel-exact at phone and desktop sizes on 10 Sep 2026.
- **Write scripts with the Write tool, not shell heredocs.** On 10 Sep 2026 a heredoc dropped
  one of a pair of backslashes on the way to node (a regex meant to match an optional
  backslash matched nothing, twice), and a later heredoc was never terminated at all, so the
  git commit chained after it silently never ran. Where a backslash must be built in code,
  use `String.fromCharCode(92)`. Check a chained command printed every step it should.
- **Watch for MIXED line endings in the hero files.** On 12 Sep 2026
  `customiser-hero-world.php` held 554 CRLF lines and 32 LF ones, because successive
  patch scripts each detected the ending differently and wrote their own. Multi-line
  string anchors then matched NOTHING while single-line ones worked, which reads exactly
  like a missing anchor even though the text is there in front of you. Both hero files
  are normalised to CRLF now. If a multi-line anchor misses on text you can see, check
  the line endings before you doubt the text, or join anchor lines with a `?
` regex.
- **Programmatic scrolling looks broken in the pane, and is not.** The site sets
  `html { scroll-behavior: smooth }`, and the hero passes `behavior: smooth` explicitly
  when a dot or Skip is clicked. A smooth scroll is an ANIMATION, and a hidden pane
  produces no frames, so `scrollY` simply stays where it was — for direct calls and for
  clicks alike. Three attempts were burned on this before it was spotted, each looking
  exactly like a dead click handler. To observe a jump in the pane you need BOTH:
  `document.documentElement.style.scrollBehavior = auto` and a `window.scrollTo` patched
  to drop the options object. Real browsers are unaffected — verified on staging that all
  four dots land pixel-exact on their stop frames.
- **Testing mobile:** the Browser pane's `resize_window` (preset `mobile`, or an explicit
  width/height) genuinely changes the viewport, so `@media` and `(orientation: portrait)`
  rules apply. Trap: preset `desktop` only restores the pane's own size, which is itself
  taller than wide — use an explicit 1280×720 for a landscape check. On a page you can't
  resize, an `<iframe style="width:390px">` at the same URL still works (its
  `contentWindow` is scriptable); that's how the mobile cart and armband bugs were found.

---

## 8. Current state — what's DONE

**Products live and verified end-to-end** (customise → cart → checkout → admin order):
Shin Pads · Grip Socks · Shin Pad Sleeves · Captain Armbands · **Double-Sided Armbands** ·
**Referee Armbands** · Player Cards · Football Pennant · Corner Flags · Man of the Match
(GameChanger) · Plate Trophy · Player of the Match · Water Bottles.

**Recent completed work:**
- Full QA sweep of all 20 shop products; full order-flow test of all 12 customisable ones.
- Five real bugs found and fixed (see §6) — two were **losing money**.
- Self-serve "Add a product type" admin tool.
- Referee Armbands built (inherits armbands; defaults to two-line "U15 / REF", black,
  size 110, on the yellow `pro-ref` design).
- Pennant Frill/No-Frill toggle now shows and records on the order.
- **Scroll-driven "World" hero** — see §9.
- **Order totals on a phone** (commit 4022c4d, customiser-woocommerce.php, end of file):
  WordPress hides every column after the first below 782px, so the orders screen showed
  order/customer/date/status but no value. One rule inside the mobile media query, printed
  only on the orders screen, un-hides `td.column-order_total`. Verified by rebuilding the
  screen at 375px from the real wp-admin + WooCommerce stylesheets.

---

## 9. The homepage hero (most recent work)

`[bespoke_hero_world]` — a pinned hero where a rendered world of products on a floodlit
pitch rotates as you scroll, holding at each of four products with an info card.

**Journey:** Armbands (frame 0) → Shin Pads (60) → Grip Socks (120) → GameChanger (180), in
both sets — 60 frames per 90° turn since 10 Sep 2026.

**Delivery decision — important.** Video was tried and **rejected**: browsers seek video by
keyframe so scrubbing arrived in ~6-frame lumps, and H.264 visibly softened the night sky
and grass. It uses **pre-rendered AVIF frames** (the same frames as WebP were ~21MB).
Frames load by priority — the first stop first, then the other three stops, then outward
from each stop.

**Two renders, picked by orientation** (`matchMedia('(orientation: portrait)')`, and it
swaps live if the phone is turned):
- `assets/hero-world/` — widescreen 1920×1080, **181 frames** (0–180), 10.5MB.
- `assets/hero-world-m/` — portrait 1080×1920, **181 frames** (0–180), 13.6MB.
  Both went from 30 to **60 frames per 90° turn** on 10 Sep 2026 (they were 4.8MB / 4.9MB).
  Stop frames are full size, q80 4:4:4; the in-betweens are 80% size (1536×864 / 864×1536),
  q40 4:2:0 — see the encoding recipe below.
- The portrait set is only offered if `hero-world-m/f0000.avif` exists on the server, so
  phones fall back to the widescreen set (cover-cropped) rather than a blank canvas when
  the folder hasn't been uploaded.
- Portrait layout: copy sits at the **bottom** over the grass, wash runs upward and clears
  at 44%. Bottom, not top, because the products' tops are ~27% down the portrait frame and
  a copy block is ~35% of a phone's height — at the top it would land across the socks and
  trophies. The dots sit up in the sky at 32% (mid-height crossed the right floodlight).
- The copy block is a CSS grid (eyebrow on row 1, all four cards stacked on row 2). It
  used to be absolutely positioned cards, which gave the block a 34px height — the eyebrow
  sat across the headline and the button hung off the bottom of short windows.

**The scroll cue (12 Sep 2026).** Nick handed his phone to his 14-year-old, whose first
instinct was to TAP THE DOTS — it never occurred to him to scroll. Two quiet versions
failed before this one: grey `#5a5a5a` on `#0D0D0D` is about 2.6:1 contrast at 11px, and
even a bright corner label was still missed. What works is dimming the whole hero — a
scrim at `rgba(13,13,13,.55)` over the sticky window with the animated mouse Nick supplied
centred in it (`assets/bespoke-scroll-cue.gif`, 198×500, 75 frames, 3s, transparent
background). **It carries the words SCROLL DOWN itself, so do not add a label** — the
first attempt did and showed it twice. A GIF cannot be paused, so
`assets/bespoke-scroll-cue.png`, a still of frame one, is swapped in under
`prefers-reduced-motion`. Opacity is driven per frame from scroll progress: full at rest,
gone by 3.5%, so it lifts AS you scroll rather than snapping off at a threshold — which is
why there is no CSS transition on it, it would fight the per-frame updates.
`pointer-events: none` keeps the CTA underneath clickable.

**The opening card needs a lead-in (12 Sep 2026).** `FIRST_HOLD` was 0.18 — about 2% of
the journey — so the headline left almost the instant you started scrolling, while the cue
was still fading: you never got a clean look at it. That was a sound call when the hero sat
there undimmed and you read it before touching the wheel; the scrim overturned it. At 0.85
the opening card holds for about 9%. Measured on the real output: cue gone by 3.5%, card 0
still up at 9%, world turning by 11%. Raising it changes the share of the scroll the turns
get (4.8 of 9.4, not 4.8 of 8.73), which alone would speed the rotation up 7% per wheel
click, so `scroll` went 1600 → 1720 to keep the pacing Nick signed off on:
(1720−92) × 0.5106 = 831px of turning against (1600−92) × 0.5498 = 829px before.

**The dots jump to their product (12 Sep 2026).** That tap was the real signal, so rather
than make them look less like controls they became controls. They are real `<button>`s now
instead of `<span>`s, each with an aria-label ("Show shin pads", derived from the CTA text),
so they are keyboard reachable too. A click scrolls to the MIDDLE of that product hold, so
you arrive with the card up and the world still.

`scrollToCard()` is the exact inverse of the mapping in `onScroll`, run-up allowance
included — not an approximation. Verified by clicking all four out of order and
pixel-matching the canvas against the expected stop frames: every one landed exactly, diff
0.0. A `::before` widens the touch target to roughly 37x21px without changing anything
drawn; the dots sit 23px apart centre to centre, so targets stop just short of touching.
They are hidden in the reduced-motion layout, where every card is stacked as ordinary
content and there is no journey to jump to.

- Full-bleed width subtracts the scrollbar (`--bs-world-sbw`, set by the script) — plain
  `100vw` includes it and pushed the hero 8px off the left edge on desktop.

**Re-rendering the artwork.** Nick renders in C4D and saves an image sequence; the site
needs AVIF, so he cannot drop his files straight in. The cycle is: he saves the sequence
and tells you the folder → you convert and number them `f0000.avif`… (`sharp`, see
`tools/`) and zip them → he uploads and extracts. Keep 60 frames per 90° turn; if a frame
count changes, update `BESPOKE_HERO_FRAMES` / `BESPOKE_HERO_FRAMES_M` and the `frame` /
`mframe` stops. **Zip the files FLAT, with no containing folder** — SiteGround creates a
folder named after the zip, so `hero-world-m.zip` full of bare `.avif` files lands exactly
right (see the zip trap in §4).

**Frame URLs are versioned automatically.** Every render reuses the filenames `f0000…`, so
without a version a returning visitor's browser mixes cached frames from the old render with
new ones — two animations with different timing, spliced together. The shortcode appends
`?v=` plus the upload time of `f0000.avif` to every frame and poster URL, so replacing the
sequence busts the cache by itself. Nothing to bump by hand.

**⚠ Never accept the animation as a video file.** The first portrait sequence arrived as
`World Mobile V1.mp4` — H.264, 90 frames, 2.14MB, about **6 Mbps / 24KB per frame**, while
the desktop sequence was rendered as **652KB JPG stills**. Extracting the frames from that
video is lossless, but the damage is already baked in: at 3x zoom on comparable grass the
video frames show smeared, waxy blades where the stills resolve individual ones. The AVIF
stop frames encoded from it are *larger* than the video frames they came from, so the
encoder is faithfully preserving H.264 artefacts. If a sequence turns up as a video, ask
for stills before spending any time on it.

**Render spec to give Nick** (he can output any pixel size from C4D):

| | Size | Frames | Notes |
|---|---|---|---|
| Portrait (phones) | **1440 × 2560** | 181 (0–180) | 9:16. Covers every phone at 3x density. |
| Widescreen (desktop) | **2560 × 1440** | 181 (0–180) | 16:9. Only helps retina/4K; lower priority. |

Image sequence, **JPEG at maximum quality or PNG — never a video**. DPI/PPI in the render
settings is irrelevant to the web and can be ignored; only pixel dimensions matter. Keep
60 frames per 90° turn and the same four product stops (0, 60, 120, 180).

**The 10 Sep 2026 renders — which files are which.** The NAS folder
`Hero Animation/World Animation/Mobile` holds THREE sequences, mixed together:
- `Grass_World_Mobile_V2_…` — 91 frames, 30fps stills, 1080×1920 (3–4 Sep).
- `World 1_####` — 181 frames, 60fps, 1080×1920 (9 Sep). **This is the one that is live.**
- `World 1_i1_####` — **do not use.** 1440×2560, but only 124 of 181 frames, framed by a
  different camera, and the shin pad artwork and sock crests rendered solid black (missing
  textures). It cannot be topped up by rendering the last 57 frames: the scene has changed.

So the portrait set is still 1080×1920. For the sharper phone hero, re-render all 181 frames
at 1440×2560 from the current scene, then change `w: 1080, h: 1920` in the shortcode's
`SETS` to match — the pixel-density cap works from those numbers, and leaving them at 1080
would throw the extra resolution away. `Desktop/desktop World 1_####` (181, 1920×1080) is
complete. **Check a delivered folder with a contact sheet before converting it:** the
texture fault above is invisible in a frame count and obvious at a glance.

Bigger sources barely cost file size, because only the **four stop frames** are encoded at
full resolution — the 177 in-between frames are downscaled regardless, and downscaling
from a larger original is cleaner than encoding a small one. Measured totals are under
the encoding recipe.

**Encoding recipe** (`sharp`, effort 6): stop frames q80 at full size with `4:4:4` chroma;
the in-between frames **q40 at 80% size** with `4:2:0`. Weighting it this way matters — the
eye only ever rests on the four stops. At 60fps each in-between is on screen half as long as
at 30, which is what pays for the lighter setting. Measured on 10 Sep 2026 against the source
JPGs: 85%/q45 gave 14.3MB desktop + 18.3MB portrait; 80%/q40 gives **10.5MB + 13.6MB** with
no visible difference mid-turn; 75%/q36 starts smearing the sock crest and losing stars.
Raising effort to 8 saved nothing. Stop frames are indistinguishable from the source at 1:1.
(An older note here said 85%/q45 and 6-7MB per set; the frames actually live until 10 Sep
were lighter than that, with 75% in-betweens.)

**Pre-sharpening the stop frames (12 Sep 2026).** Nick reported the desktop hero looking
soft, and crucially said his source JPGs look fine on the same screen. That is the tell.
The files are faithful — source JPG and served AVIF are indistinguishable at 1:1, checked
on a crop of the crest lettering — but the page stretches a 1920-wide frame across a wider
screen, and stretching is where the detail goes. A photo viewer does not stretch it, which
is why the JPGs look better. Without a re-render the fix is `sharpen({ sigma: 0.8 })`
before encoding, pre-compensating for that stretch; measured against the source stretched
to 2560 it gets most of the way back, with no halos at 1:1.

Applied to the **four stop frames only**. Sharpening the in-betweens as well adds
high-frequency detail the encoder then has to pay for: it took desktop from 10.5MB to
14.4MB and portrait from 13.6MB to 19.0MB, all spent on frames that are only ever seen
while moving. Stops-only costs about 4%.

A canvas `imageSmoothingQuality` theory was tested first and is a DEAD END — Chrome
returns byte-identical pixels for `low`, `high` and the default at these scales. Do not
spend time on it again.

**Resolution ceiling.** At a 3x pixel-density cap a phone canvas reaches roughly 1300px
wide, so 1080×1920 is marginally under and 1440×2560 clears it. The widescreen render at
1920×1080 is well short on high-density laptops and 4K monitors. See the render spec table
above.

**Pixel density.** The canvas renders at the screen's real `devicePixelRatio` (capped at
3), not a flat 2x — that flat cap was the single biggest cause of a soft-looking hero on
phones, worth far more than any compression setting. It is also capped to the frames' own
resolution so a big monitor can't allocate a canvas of pure upscale.

**Frame rate and smoothness.** (Both sets moved to 60fps on 10 Sep 2026, 1.5° per frame;
what follows is why.) At 30 frames per 90° the world turns 3° per frame, and the
artwork travels about **64px across a 1080px-wide frame between adjacent frames** (measured
by correlating frames 10 and 11). One turn spans roughly 1300px of scroll, so a frame
changes about every 45px of finger movement — the picture moves faster than the finger,
which is why a slow scroll shows a visible step. Doubling to 60fps (181 frames, 1.5° each)
halves that jump and is the only lever that genuinely helps; changing the `scroll` length
alters how often the jumps arrive, not how big they are.

**Cross-fading between frames was tried and rejected.** Blending frame N with N+1 at
partial alpha sounded like free smoothness, but at 64px of travel it produces an obvious
double image, not motion blur — the armband's "C" simply appears twice. `BLEND-TEST.html`
in the World Animation folder reproduces it, and `BLEND-COMPARISON.png` shows it. Don't
re-propose this without re-checking that comparison.

If a 60fps sequence is delivered, ship every frame only if the set stays near 7MB;
otherwise encode every second frame and keep the rest in reserve — that needs no re-render,
just a different encode pass and the matching `BESPOKE_HERO_FRAMES` / stop values.

**Local test page:** `World Animation\MOBILE-TEST.html` is generated from the real
shortcode (`tools/phprun.mjs render`) with the frame paths pointed at `web/` and `web-m/`;
serve the GitHub folder (`hero-test` in launch.json) and open it at phone and 1280×720
sizes. Regenerate it after editing the PHP — it's a copy, not a link.

**Current settings (dialled in on the real site, don't change casually):**
```
[bespoke_hero_world]          → height 92, focus 27, veil 1, scroll 1000
```
- `height` — vh of the pinned window. Frames are **cropped, never squashed**, so this
  needs **no re-render**.
- `focus` — 0–100, which slice survives the crop. 27 protects the floodlights.
- `veil` — 0–1, strength of the dark wash behind the copy. It clears by 46% of the width
  so it never dulls the products.
- `scroll` — vh of scroll journey. Higher = gentler.

**Tooling left behind** in `C:\Users\nickl\Documents\GitHub\World Animation`:
- `FRAMING-TOOL.html` — live sliders for height/focus; outputs the shortcode. **Use this
  instead of guessing** whenever framing changes.
- `PROTOTYPE-V2.html` — the standalone frames prototype.

---

## 10. Outstanding work

*Reviewed against the live site on 5 Sep 2026. Everything in the plugin is uploaded and
live — nothing is sitting in git waiting.*

### The copy tool — built 25 Sep 2026 (commit ee5aa26)

`includes/customiser-copy.php`, admin page **Designs → Copy to Live** (capability
`manage_options`). Staging exports ticked products as JSON; live uploads that file, sees a
per-field plan, and only writes what's ticked. Each written product keeps its previous values
in `_bespoke_copy_backup`, and `bespoke_copy_last_import` drives a one-click undo.

It carries the whitelist in `bespoke_copy_fields()` and nothing else: `post_content`,
`post_excerpt`, `_bespoke_product_type`, `_bespoke_eyebrow`, `_bespoke_subtitle`,
`_bespoke_price_suffix`, `_bespoke_at_a_glance`, `_bespoke_customiser_sizes`,
`_bespoke_sizing_headers`, `_bespoke_sizing_chart`, and Rank Math's title, description and
focus keyword. Price, stock, attributes, variations, images and categories are never touched
— that's the whole point, so don't "helpfully" add them.

Products match on slug first, then on id **only when the title also matches**; anything else
is skipped rather than guessed. Adding a field to the BEspoke Page tab means adding it to
`bespoke_copy_fields()` too, or it won't travel.

Tested in php-wasm against a stand-in WordPress (`scratchpad/copy-tool-test.mjs` pattern):
identical fields don't appear in the plan, an unmatched product is skipped, applying writes
only the changed fields, price and stock survive, a second run is a no-op, and undo restores.
**Not yet run against a real WordPress** — do the dry run first: export from staging, upload
that same file back into staging, and every product should read "already the same".

### Translation (TranslatePress) — started 25 Sep 2026

Nick is adding French, then German and Spanish (maybe Italian), for European customers.
TranslatePress + Personal licence is installed **on staging only**, French configured but
not active; the SEO Pack is on, automatic translation is on, and 50,000 AI words are
unused. Live has no TranslatePress at all.

**The order of work: launch first, translate after.** Two reasons. Translations are keyed
to the exact English string, and launch replaces live's English wholesale, so anything
translated beforehand orphans itself. And TranslatePress keeps its translations in its own
`wp_trp_*` tables, which the launch never copies — his project notes said "push DB with
files", which would destroy live's orders and must not happen. Redoing the (small) French
setup on live is quicker and safer than moving tables.

**Done (commit 856f614):** `includes/customiser-i18n.php` holds every phrase the customiser's
script writes at runtime as literal `__()` calls — TranslatePress reads gettext, but never
sees text that JavaScript creates. It prints `window.BESPOKE_I18N` before customiser.html,
and `bespokeT()` looks phrases up by their English text, falling back to the English in the
script. Order-critical values (sizes, band thickness, print options, font names) are
deliberately NOT translated — WooCommerce matches variations on those strings.
`tools/customiser-harness.mjs?i18n` marks every known string «like this» so you can see at a
glance what still writes hard-coded English.

**Second pass done (commit 6eaffa7):** the team mug (step tabs, squad count, player-count
options, both tab hints), design layer names (`Layer N`), and the heading above the band
thickness / print / frill buttons. Player positions never needed it — they're `<option>`s in
the page's HTML. **Player-card stats too (commit 7df70f4):** Nick asked for the six labels to
follow the language the card is bought in, so a French card prints VIT / TIR / … Each stat now
reaches the order as BOTH the printed label and its English key (`bespoke_player_stat_N_key`),
and the admin card reads "VIT (PAC) 92" when they differ — production never has to translate
back. Orders placed before the key existed are unaffected. Admin-only Save-placement messages
don't need translating. Design names, size
button labels and product step labels come from admin data, so they'd be translated as data,
not here.

**Fonts:** Athletic and Jersey have no accented characters at all; Borg lacks ç ñ Ç Ñ ß;
Villain, Bespoke Libero and BEspoke Mezzala lack Æ Œ (and ß where they have lowercase). Nick
drew the fonts in Illustrator and will add the missing glyphs. Full per-font list on the NAS:
`BEspoke Customiser/Font accent gaps - 25 Sep 2026.md`. Re-check after any re-upload by
reading the font's cmap, not by eye.

### Needs a decision from Nick
1. ~~Hero `veil` value~~ — **DECIDED 5 Sep 2026: keep it at `1`.** Nick: "lets keep, I
   think it looks stylish." Already the default in both the shortcode and the CSS, so
   nothing to change.
2. ~~The old Elementor hero ("BUILT FOR YOUR BADGE")~~ — **DONE 6 Sep 2026.** Replaced by
   the three-step `[bespoke_how]` "how it works" section (pick → design → we make it).
   Nothing on the homepage had explained the process, and its old copy duplicated both
   the new hero's eyebrow and the "Why Choose BEspoke" bullets further down.
3. **The mugs.** Grassroots Football and the club-inspired mugs (Aston Villa and the
   rest). Grassroots Football was moved onto our customiser on 6 Sep 2026 and Nick
   confirmed "the mugs are good", so they ARE going on the new site — an earlier note
   here saying otherwise was out of date. One thing still open: the Aston Villa mug
   names a real club, while the homepage small print says designs using
   copyright-protected badges such as Premier League clubs cannot be used.
   "Football Legends Mug – Choose Your Team" is NOT a mug to sell: it is the umbrella
   tile for the club mugs (see 4e). The £0 / "Read more" it shows is by design.
4. ~~Player Cards position dropdown~~ — **DONE 5 Sep 2026: now required.** Leaving it
   blank used to produce a card with an empty position box AND the outfield stat labels,
   so a goalkeeper got PAC/SHO/PAS instead of DIV/HAN/KIC.

### Ready to action

**PRODUCT COPY AUDIT — 9 Sep 2026, re-checked and updated 13 Sep 2026.** Findings and
paste-ready copy: <https://claude.ai/code/artifact/6680476b-51b8-4db5-ab7e-15826158bf72>

4a. ~~The "At a glance" sidebar is copy-pasted and factually WRONG on 12 products~~ —
    **DONE 13 Sep 2026.** Nick rewrote all 12; nothing claims FA-safety approval and
    only shin pads, sleeves and grip socks say "sold as a pair". Almost certainly not
    a copy-paste: the product editor pre-filled an EMPTY box with exactly that armband
    set as real input values, and they saved with the product on its first Update. The
    starter rows are now placeholders only (`bespoke_pdp_render_glance_row()` takes a
    `$hint` pair), so an untouched box saves nothing. Returns rows were removed on
    purpose — everything is personalised, so returns are not accepted.

4b. ~~The lead time contradicts itself~~ — **DONE 13 Sep 2026.** All 14 boxes say 3-5
    working days, the capitals "allow up to 7 days" notice is gone from all three
    pages, and the shin pads subtitle says "3-5 day turnaround".

4c. ~~Typos~~ — **DONE 13 Sep 2026.** The re-check read every customiser product's full
    copy (the 9 Sep pass had not) and found 23 fixes across 13 products, all made and
    verified on staging. The worst was corner flags saying "full sets of four" when
    they sell 1, 4 or 6. The "36 descriptions with a space before punctuation" figure
    did not reproduce: a check that keeps paragraph breaks found 2, both fixed. The
    other 74 products have not been proofread word by word.

4d. ~~Only 2 of 16 products have the full page treatment~~ — **DONE 13 Sep 2026** for
    eyebrow, subtitle and price suffix on all 14 customiser products. The eyebrow is
    now **"THE CUSTOMISER"** everywhere — Nick's call; "SERIES 03 ·" was dropped, and
    the admin placeholder follows. The hero price now reads "FROM £10.00", not
    "FROM £10.00 – £12.00": the template collapses WooCommerce's range to the lowest
    price whenever the FROM caption shows, via a `woocommerce_format_price_range`
    filter added and removed around that one call. **Still open:** sizing charts
    exist only on shin pads and grip socks. Shin pad sleeves and the glass trophy
    already list measurements in their descriptions, so those two are ready.

4e. ~~Two products are unfinished and unbuyable~~ — **WRONG, corrected 13 Sep 2026.**
    `football-legends-mug-choose-your-team` (product 5494) and
    `pre-designed-custom-captains-armbands` (product 6060) are deliberate umbrella
    tiles, confirmed by Nick. Each is a £0 product whose permalink opens a collection
    page: "Custom Shirt Mugs" (page 5495, `/custom-shirt-mugs/`, 45 club mugs) and
    "Pre-Designed Custom Captains Armbands" (page 6061, 29 armbands). That is how the
    two ranges get a tile in the shop grid and on the homepage. Set up identically on
    live. **Leave them published** — Draft would remove the only tiles leading into
    those two ranges. Detection tip: their Store API `permalink` is not under
    `/product/`.

4f. ~~Basket test passed~~ — **TOO SHALLOW, corrected 13 Sep 2026.** The 9 Sep test
    checked that each add-to-cart SUCCEEDED, not WHICH variation and price it landed on.
    Re-tested through the real handler, reading the Store API cart line back: captains
    8cm went in as 5cm at £10, double-sided 5cm as 8cm at £18 (both fixed, commit
    5341713, verified on staging); corner flags "6 Flags" as 4 flags at £60 (fixed in
    76cc42f, needs uploading and re-testing); shin pad sleeves and player cards ALWAYS
    go in as Small at £15, because neither has customiser size buttons, so no size is
    sent and the handler falls back to the first variation (needs size buttons whose
    labels equal the variation names). Grip socks can never select "Inside & Outside
    Facing (extra £2)" — the customiser has no control for it. Correct: referee,
    remembrance, grip socks sizes, glass trophy sizes, 1 and 4 flags, shin pads.
    **Any future basket test must read the cart line's variation and price back.**
    Original note: all 14 customiser products add to basket via the real server path,
    recording design, size, colours, names and numbers. Detection
    tip: a product has the customiser if its page contains `BespokeConfig`.
    `bespoke-customiser-root` is NOT a valid test — it appears in the CSS on every
    product page, and `productType` matches WooCommerce's own "variable" on many.

4g. **Security scan clean.** No exposed config/backups/logs/.git, no directory
    listings, XML-RPC blocked, user enumeration blocked, and the badge folder's PHP
    deny rule verified LIVE (a non-existent .php returns 403, not 404). Missing:
    X-Frame-Options, Strict-Transport-Security, Referrer-Policy, CSP — none urgent,
    the first two worth adding in SiteGround before launch. (All four still missing
    13 Sep 2026. The removed `bespoke_get_designs` endpoint confirmed gone: 400 "0".)

    NB: heavy automated testing trips SiteGround's bot protection (sgcaptcha) and
    then returns a 249-byte challenge page instead of the file. **Always assert the
    response size before trusting a grep count** — it silently produced a wrong
    "0 references" result during this audit.

4h. **Armband ages — DECIDED 13 Sep 2026: the captains scale everywhere** (16cm U6–U8,
    20cm U8–U12, 24cm U11–U15, 28cm Young Adult/Smaller Build, 32cm "Average" build,
    36cm Bigger Build). Two more places carry ages and must follow: (1) the CUSTOMISER
    size buttons (`_bespoke_customiser_sizes`, Line 1) on all four customiser armbands
    show a third scale — 16cm U6/U10, 20cm U10/U13, 24cm U12/U16 — and that is what
    customers actually pick from; (2) referee armbands offer 16cm and 20cm buttons
    although the product only has 24–36cm lengths (such an order resolves to 24cm).
    The three custom Length attributes use "Any" length on every variation (verified in
    the Store API), so renaming their values is safe without re-picking variations.
    Original finding: The 29 armbands on the global
    `pa_band-width` attribute say 20cm = U8–U12 and 24cm = U11–U15. Remembrance,
    referee and Black History Month use a CUSTOM "Length" attribute saying 20cm =
    U9–U13/14 and 24cm = U14–U16, so an U13 player is sent to different bands. The
    option names clash too: "Band Width" is the size round the arm on the 29, but
    "Width" is 5cm/8cm on the other three. If the remembrance ages are right, rename
    the six `pa_band-width` term NAMES (never the slugs — variations store slugs) and
    all 29 update safely. If the captains ages are right, the custom values must
    change AND every variation of those three products be re-picked, because
    variations of a custom attribute store the literal text. A 13 Sep check found all
    261 variation attribute values still matching their options.

5. ~~Fancy Product Designer~~ — **REMOVED 6 Sep 2026.** Every product is off it, it is
   deactivated, and the `Customize`→`Customise` patch script it required has been deleted
   from `customiser-woocommerce.php`. The plugin folder is still on the server and can be
   deleted whenever. NB: it stored design data on historic orders, so expect old FPD
   orders to read oddly in the admin.
6a. **Uploaded 6 Sep 2026:** the Review step's "Design" row read `DESIGN_CATALOGUE`, an
    array declared empty and never filled, so it showed an em dash on EVERY product and
    every order. It now reads `window.BESPOKE_REGISTERED_DESIGNS`, which is what
    `fillMugSummary()` in the same file already used. Two lookup paths existed; only one
    worked (see §6.8).

6b. **Uploaded 6 Sep 2026:** the two anonymous upload endpoints are now rate-limited
    (`bespoke_upload_rate_limited()` in `customiser-ajax.php`). Each already capped one
    file at 5MB but nothing stopped repeated posts, and a full disk on shared hosting
    takes the shop down. 60 per 10 minutes — deliberately generous, since a real order
    uses two and a club can share one address. **It disables itself when it cannot tell
    visitors apart**, so an nginx proxy hiding the visitor address can never put every
    customer in one bucket and block a sale.

6. **Delete `assets/hero-world-m.zip` from the server** — 5.1MB of dead weight left over
   from the portrait hero upload.
7. ~~"BESPOKE: Read plugin files (AJAX debug)"~~ — **DELETED 6 Sep 2026 by Nick.** It
   served plugin file contents over a web request and must never have reached live.
8. **Remembrance band attributes** — it uses one-off `width` / `length` attributes while
   the other 27 themed bands use the global `pa_band_thickness` / `pa_band-width`. It
   works (the matcher compares values, not names) but it is the only band set up that way.
   Its size guidance also disagrees: 24cm is "U11-U15" on standard bands, "U14-U16" here.

### Bigger pieces
9. ~~Go-live plan~~ — **WRITTEN 6 Sep 2026, then rewritten twice the same day; updated
   13 Sep 2026.** Full runbook: <https://claude.ai/code/artifact/756410b7-3776-41ce-9c00-0a6516718707>

   **Do NOT use SiteGround Full Deploy.** It copies the staging database over the live
   one, destroying every order taken since the staging copy. It is also unnecessary.

   **The route (Nick's idea, and the right one): upload files, import four things,
   never touch the orders.** The live orders and customer accounts are never moved,
   copied, exported or replaced — they just stay where they are. Everything else is
   either a file upload or an ADDITIVE import.

   Travels as files: the plugin folder, all design artwork, product assets, fonts, hero
   frames, and the site-wide styling (which is why `customiser-brand-base.php` was
   worth migrating out of the Custom Code plugin — it is now a file, not a DB record).

   Must be moved as data — four things only:
   1. The design library, ~70 `bespoke_design` posts (Tools → Export/Import)
   2. The font list — a single option, `bespoke_customiser_fonts`
   3. Customiser setup on **14 products** (not 88 — verified 6 Sep 2026)
   4. The homepage Elementor layout. (There is no separate How It Works page — checked
      13 Sep 2026. How It Works is the `[bespoke_how]` section on the homepage, rendered
      by the plugin, so it travels as a file.)

   The 14: shin pads, shin pad sleeves, captains armbands, double-sided armbands,
   referee armbands, remembrance armbands, grip socks, corner flags, pennant, player
   cards, grassroots mug, and the three trophies (traditional, player-of-the-match,
   plate). Detect them with the presence of `BespokeConfig` in the page source —
   `bespoke-customiser-root` is NOT a reliable test, it appears in the CSS on every
   product.

   **⚠ Two traps, both verified 6 Sep 2026:**
   - `_bespoke_layers` stores artwork as an **absolute URL** containing
     `staging2.bespokesport.uk`, not an attachment ID. After importing designs to live,
     run a find-and-replace to `www.bespokesport.uk` **before** the products go live,
     or every design quietly loads its images from staging and breaks the day staging
     is refreshed.
   - `_bespoke_thumb_id` IS an attachment ID. Product IDs match across the two sites
     (checked five, all matched — staging inherited them from live), but images
     uploaded to staging since the copy have IDs that mean something else on live, so
     expect a few wrong design thumbnails. Visible immediately in the design picker.

   **⚠ Three more, found 13 Sep 2026:**
   - **WooCommerce's CSV export cannot carry the BEspoke Page content.**
     `WC_Product_CSV_Exporter::prepare_meta_for_export()` skips any meta value that is
     not scalar (unless `woocommerce_product_export_meta_value` converts it), and
     `_bespoke_at_a_glance`, `_bespoke_sizing_chart`, `_bespoke_sizing_headers` and
     `_bespoke_customiser_sizes` are all arrays. The importer then writes every column
     the file has (`set_meta_data()` → `update_meta_data()`), so a full export would
     also reset live prices and stock to staging's. Plan: a small copy tool in the
     plugin that exports only `_bespoke_*` meta plus description and short description
     for chosen product IDs, and imports them on live after a preview. NOT BUILT YET.
   - **Live and staging differ structurally on three products** (Store API on both
     shops): shin pads are variable on live (Size S/M/L, all £20) but simple on staging;
     the pennant is variable on live (Frilled / Non Frilled, £10–12) but simple £12 on
     staging; the glass Player of the Match trophy is £13–23 on live, £15–25 on staging.
     Shin pads must be made simple on live before its customiser appears; the other two
     are Nick's decisions. The other 13 of the 16 compared match on type, options and
     price range; player cards, the grassroots mug and the Man of the Match trophy are
     identical.
   - **The copy fixes exist on staging only.** Descriptions changed on 13 products,
     including the Manchester City and Nottingham Forest mugs, which are outside the
     14, so the copy tool has to cover 16. Copy edited on live before launch would be
     overwritten.

   Also found 13 Sep: both 60fps hero zips (`assets/hero-world.zip` 11.4MB,
   `assets/hero-world-m.zip` 14.9MB) were still on the staging server and publicly
   downloadable (Nick deleted both the same day; both now 404). And **Fancy Product Designer is still active on live** (its assets
   load on shin pads and the armbands), along with Custom Code entry 4910 that exists
   only to fix its phone buttons. The runbook's step 5 now deactivates both on live,
   immediately before the product content is brought across.

   Sequence matters: everything invisible happens first. Uploading and activating the
   plugin changes nothing a customer sees, because the customiser only appears once a
   product has its setup. Only the product import and the Elementor pages are visible,
   so those two wait for a quiet hour.

   Also verified 6 Sep 2026: staging carries 88 products, live 92. The four extras are
   Boys/Girls Creator Packs, Thermal Cups and Water Bottles, all deliberately dropped.
   **No product exists on staging that is missing from live**, so every product change
   is an edit. On this route the four survive the move and must be removed by hand.

   Both sites run the same Astra theme and the same 18 plugins. The only differences:
   staging has our plugin + `woocommerce-services`, live has `official-facebook-pixel`.

   **But not the same versions (read from asset `?ver=` strings, 13 Sep 2026).** Live
   auto-updates; staging doesn't. Live: WooCommerce 11.1.0, Elementor 4.2.3, Elementor
   Pro 4.2.2, Astra 4.13.11, Astra Pro 4.13.8. Staging: WooCommerce 10.7.0, Elementor
   3.35.8, Elementor Pro 3.35.1, Astra 4.13.1, Astra Pro 4.12.4. Elementor 4 is a major
   version. Bring staging up to date and retest the customiser, basket, checkout and
   homepage BEFORE launch. PHP is not exposed (no `X-Powered-By`) and doesn't need
   checking: the plugin needs 7.4+ (arrow functions, no PHP 8-only syntax), and live
   already runs WooCommerce 11.1.

   **SEO (13 Sep 2026).** Both sites run Rank Math PRO. On the homepage and the 14
   customiser products, SEO titles and descriptions are identical on staging and live
   (14 of 15; the pennant differs only because it has no custom description and falls
   back to its short description). So nothing was ever edited on staging, and the
   problems are live in Google now: player cards carries the captains armbands
   description; "BESpoke" is misspelt in five descriptions; sleeves (296 chars),
   captains and player cards (256) are far too long, six more slightly over; titles mix
   "BEspoke Sport"/"BEspoke Sports"; the homepage title names only shin pads and
   captains armbands; the Man of the Match title says "GameChanger Award". Rank Math
   fields are post meta (`rank_math_title`, `rank_math_description`, …), so SEO edits
   made on staging must travel in the copy tool. Staging pages are `noindex, nofollow`
   (correct for staging, must never reach live); live pages are `index, follow` with
   canonicals. Product schema (ProductGroup, or Product with offers) comes from Rank
   Math on both and is unaffected by our template.

   **Theme settings (compared from the page code, 13 Sep 2026).** Astra global colours,
   fonts, container widths, the Elementor kit, the header menu items and the footer are
   identical. Two things are not: (1) staging's header is an **Elementor Theme Builder
   header, template 6607**, while live renders Astra's own `#masthead` — so the header
   template must be exported and imported at launch (runbook step 6), or live keeps the
   old header; (2) on BOTH sites eight footer menu links point at `#` (menus "Usefull
   Links" and the collection menu: Home, Shop, Design Studio, Contact Us, three
   products, and Personalised Water Bottles, a dropped product). Menus and the Site Title
   ("BEspoke Sports", which feeds the footer copyright and Rank Math's `%sitename%`;
   Nick chose "BEspoke Sport") live in each database, so they're fixed on both sites.
   Nick confirmed nothing else was changed on staging.

   **Decisions from Nick, 13 Sep 2026:** pennant keeps both options — With Frill £12,
   No Frill £10 (names must equal the customiser toggle labels, see §6.3); glass trophy
   keeps live's £13–23; launch on a Wednesday or Thursday; Aston Villa mug stays;
   umbrella tiles stay as they are; build the copy tool the week before launch.

   **More decisions, 21 Sep 2026:** security headers added (commit b5a4579, in
   `customiser-master.php`); pennant options named exactly "With Frill" / "No Frill";
   referee armbands come in all six lengths (16–36cm) in 5cm and 8cm, so 16cm and 20cm
   are added to its Length options; the footer's "Design Studio" link goes to /shop/;
   staging's Astra Pro stays unlicensed (the licence is on live); grip socks' "Inside &
   Outside" printing is still sold, so the customiser now offers it (commit 6433d97).
   **Facebook:** both sites run "Meta pixel for WordPress" AND "Facebook for
   WooCommerce" on one pixel (643897…), double-counting, and staging sends its test
   traffic to that real pixel. Plan: live keeps Facebook for WooCommerce only
   (reconnect under Marketing → Facebook with Nick's Meta Business Suite login);
   staging deactivates both. Nick asked for three customiser features, armbands
   first: a clearer badge section (upload, "+ Add another badge", "Swap sides"), a
   Photoshop-style font dropdown, and "Add text box" with no fixed limit.

   **Verified on staging 21 Sep 2026, after Nick's uploads** (real add-to-cart, cart
   line read back): corner flags 1 / 4 / 6 → £20 / £60 / £90; grip socks XL outside
   £12, XL inside and outside £14, S inside and outside £12; X-Frame-Options and
   Strict-Transport-Security sent on every page. **Tracking:** live now runs Meta for
   WooCommerce only (the plugin Meta renamed from Facebook for WooCommerce; folder still
   `facebook-for-woocommerce`), one pixel per page. On staging, Meta pixel for
   WordPress, Meta for WooCommerce, Google for WooCommerce, Site Kit and "Google
   Analytics for WooCommerce" (`woocommerce-google-analytics-integration`) are all off;
   checked 21 Sep, staging pages send nothing to Facebook or GA4.

   **Armband badge section rebuilt, 21 Sep 2026** (from the mockup Nick approved). After
   the club badge is uploaded, the upload box gives way to a Left and a Right card. The
   club badge starts on both sides; "+ Add another badge" is a `<label for="badge2-file">`,
   so it opens the file picker straight away and the new badge goes on the right; "Swap
   sides" appears once the sides differ; the × on the second spot leaves that side empty;
   "Put the club badge on both sides" undoes that; "Change club badge" / "Remove badges"
   sit under the cards. The old "Badge on the left" and "Same badge left & right" toggles
   are gone, and the double-sided share toggle now reads "Same club badge inside and
   outside" (it lives inside `#badge2-wrap` now). Data: `S.badge2Mode` ('same' /
   'different' / 'none') as before, plus `S.badgeSwap`, which puts the second spot on the
   LEFT (per face, in `BESPOKE_FACE_FIELDS`; sent as `bespoke_badge2_swap` and
   `badge2_swap` in the inside-face JSON; stored as `badge2.swap`). An empty side still
   rides in `hidden_elements`. `bespoke_badge_sides()` in customiser-woocommerce.php turns
   that into Left / Right: the basket and email show one "Badges" row (e.g. "Club badge
   left, second badge right"), the admin card a "Badge sides" section with the second
   badge's file linked. **Bug fixed on the way:** the preview capture in
   customiser-frontend.php swapped EVERY badge image to the club badge's server URL, so an
   order with a second badge had the club badge on both sides of its preview picture; it
   now swaps only the club badge's own images.

   **Verified on staging 21 Sep 2026** (Nick uploaded all four files; real add-to-cart,
   basket read back through the Store API, then emptied): captains with a second badge →
   "Club badge left, second badge right"; swapped → "Second badge left, club badge
   right"; double-sided with the inside swapped → outside "Club badge on both sides",
   "Inside badges: Second badge left, club badge right"; referee → "Club badge left,
   second badge right". The one-badge basket read "Club badge on both sides", which
   exposed the removed-elements bug in §6.13. Fixed the same day, uploaded and
   retested: one badge only → "Club badge left, right side empty" (swapped: "Club
   badge right, left side empty"), and a shin pad basket with the right name removed
   → "Removed: Right name". That exposed one more display gap: the typed text of a
   removed name still showed as "Right pad: …". Commit 89ccf16 leaves removed shin pad /
   grip sock text out of the basket line and shows "Removed by customer" on the admin
   card (not yet uploaded).

   **Font dropdown, 21 Sep 2026** (commit 1453170, not yet uploaded): on armbands
   (base type, so captains, double-sided, referee and remembrance) the Text step's
   card strip becomes one field that opens into a list, each font's name set in that
   font. Every other product keeps the cards. It reads "Choose a font" until one is
   picked, because armband text starts in Arial Black, which isn't in Nick's
   uploaded list (12 fonts, "Villain" first). The uploaded-fonts script in
   customiser-frontend.php used to wait for `.font-card` elements, which armbands no
   longer have. It now waits for `FONTS` / `buildFontGrid()` and redraws both pickers
   through it. Previewed on the staging page (code loaded into Claude's browser only):
   all 12 fonts load in the list, none clipped. **Uploaded and verified 21 Sep:** real
   baskets carry the picked font on captains (Sporten), double-sided (Villain outside,
   Borg inside), referee (RaceSport) and remembrance (Archive); the shin pad basket no
   longer lists a removed name (89ccf16 live).

   **Extra text boxes, 21 Sep 2026** (commit bb7a9cb, not yet uploaded): armbands'
   Text step has "+ Add text box" (max 10). `S.textBoxes` = [{id, text, font, color,
   size}], positions/rotation in `S.pos` / `S.rot` under the id ('tb1'…), so the drag
   code moves them; `textBoxes` is in `BESPOKE_FACE_FIELDS`. On the band-mirror view
   they borrow nameL's mirror mapping. Resizing (handles, pinch, wheel) has a 'tb'
   branch; `fastPinchSize` matches a box's id exactly. The font dropdown became
   `bespokeFontSelect(host, current, onPick)` so each box has one. Sent as
   `bespoke_text_boxes` JSON (and `text_boxes` in the inside-face blob), sanitised by
   `bespoke_parse_text_boxes()`; basket/email "Extra text", admin "Extra text" section
   with font, size, position, rotation and a colour swatch. **Uploaded and verified 21
   Sep** with real baskets on captains, double-sided (inside boxes → "Inside extra
   text"), referee and remembrance.

   **Armbands start in Villain** (Nick, 21 Sep; commit c1c0b81, not yet uploaded):
   now `BESPOKE_START_FONTS` in customiser.html (boot stickers start in Jersey),
   applied by `bespokeStartFont()` whenever the font picker is drawn. It only moves text still in a font the
   customer can't pick (the built-in Arial Black), matched by label because uploaded
   fonts' family ids are just `bespoke-font-N`.

   **Fixes 3–6 checked on staging 21 Sep: none done yet.** Armband Line 1 labels are
   still the old ages, referee's Length still lacks 16/20cm, the pennant is still a
   simple £12 product, the footer links still point at "#" with "© 2026 BEspoke
   Sports", and sleeves / player cards still have no size buttons.

10. **Meta tracking is failing.** Every page POSTs to Facebook's conversions endpoint and
    gets a 500 back. Unrelated to any of our work and invisible to visitors, but if
    conversion data is expected at launch it currently will not arrive.

### Known non-issues (don't re-investigate)
- Boys/Girls Creator Packs — **being removed** from the site.
- Nick has verified sizes come through correctly on armband orders.
- The Remembrance band DOES have a customiser now (ours). Earlier notes saying it has none
  are out of date.

---

## 11. How to pick up

1. `git clone https://github.com/BespokeSport/bespoke-customiser.git`
2. Read this file, then skim `includes/customiser-frontend.php` and
   `includes/customiser-woocommerce.php` for the two main flows.
3. Ask Nick what he wants to tackle — don't assume from the backlog order.
4. Before any PHP change ships: **lint it**. Before saying "it's fixed": **verify on
   staging with a cache-bust**.

**One last piece of advice:** the biggest wins on this project came from *not* accepting
the first explanation. "The badge is deleting" was actually a mask layer. "It's the sale
price" was actually the wrong variation. "It needs a re-render" was actually a crop
setting. Reproduce before you fix.
