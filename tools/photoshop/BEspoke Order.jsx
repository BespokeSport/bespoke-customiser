// BEspoke Order — builds an armband print file from a website order.
//
// In WordPress, open the order and click "Download for Photoshop" under the
// armband. In Photoshop, run File > Scripts > BEspoke Order and pick one or
// more of those order files. An order file saved in a club's folder is built
// there (the club name typed at checkout often differs from Nick's folder,
// so he can choose). One saved anywhere else, such as the Orders folder
// itself, is filed into its club's folder like a bulk one (below) and the
// order file moves there too (8 Dec 2026). For each order the script opens
// the right master (5cm or 8cm), saves it straight away as a new file in
// that folder (so the master is never touched), then:
//   - shows the customer's design and hides the others
//   - sets the BG and Pattern colours (their Color Overlays), or a Gradient
//     Overlay where the customer chose a gradient
//   - switches on the right size marker in each band row it fills
//   - sets the "C" text: words, font, colour, size, place, angle
//   - places each badge as a smart object where the customer put it
//   - fills a second (or third, on 5cm) row when the order is for more
//     than one band
//   - double-sided: builds the inside in the row under the outside, on the
//     same sheet, from its own design, colours, text and badges (4 Nov 2026).
// Then it saves, leaves the file open for tidying, and lists anything it
// could not do.
//
// Many orders at once: tick them on the Orders list and choose Bulk actions >
// "Download armbands for Photoshop". Pick that one file and the script files
// each order into its club's folder under the Orders folder (making one if no
// folder matches), saves the order and badge there, builds it, saves it and
// leaves it open, skips any already built, and reports at the end.
//
// Shin pads (4 Nov 2026) and shin pad sleeves (8 Dec 2026) build from the
// shin pad design files in Shin Pads\00 Designs; sleeves then go into Nick's
// Small / Medium / Large Sleeve sheets in Shin Sleeves (see buildSleeves).
// Grip socks (8 Dec 2026) fill in Nick's grip sock template (see
// buildGripSocks).
//
// Written for Nick's "5cm Armband V5.psd" and "8cm Armband V5.psd", 3 Nov 2026.
// The order file comes from includes/customiser-photoshop.php.

#target photoshop
app.bringToFront();

(function () {
    var SCRIPT = 'BEspoke Order';
    var SETTINGS = new File(Folder.userData + '/BEspoke Order settings.txt');
    var DEFAULT_MASTERS = '//DS718/nld/BEspoke/BEspokesports Web/BEspoke Customiser';
    var DEFAULT_ORDERS = '//DS718/nld/BEspoke/Armbands/Orders';   // holds a folder per club
    // Shin pads: one design file per design (both pads, Large), and Nick's
    // Small / Medium files, which each hold the finished design as a smart
    // object called "Design" in both pads (Nick, 4 Nov 2026).
    var SHIN_DESIGNS = '//DS718/nld/BEspoke/Shin Pads/00 Designs';
    var SHIN_SIZE_FILES = {
        Small: '//DS718/nld/BEspoke/Shin Pads/ShinPads Small 15cm.psd',
        Medium: '//DS718/nld/BEspoke/Shin Pads/ShinPads Medium 17cm.psd'
    };
    var SHIN_SIZE_NAMES = { Small: 'Small 15cm', Medium: 'Medium 17cm', Large: 'Large' };
    var DEFAULT_SHIN_ORDERS = '//DS718/nld/BEspoke/Shin Pads/0 ORDERS';
    // Website design names that differ from the design file's name.
    // Sniper is the sleeves' old name for Banana, and Stripe (now "Chevron
    // Stripe") prints from "00 Chevron Stripes" (Nick, 8 Dec 2026).
    var SHIN_ALIASES = {
        grungearrow: 'arrowgrunge', splat: 'paintsplat', sniper: 'banana',
        stripe: 'chevronstripes', chevronstripe: 'chevronstripes'
    };
    // Shin pad sleeves print from the shin pad design files, placed into
    // Nick's sleeve sheets: two groups whose layer masks are the sleeves
    // (Nick, 8 Dec 2026).
    var SLEEVE_FILES = {
        Small: '//DS718/nld/BEspoke/Shin Sleeves/Small Sleeve.psd',
        Medium: '//DS718/nld/BEspoke/Shin Sleeves/Medium Sleeve.psd',
        Large: '//DS718/nld/BEspoke/Shin Sleeves/Large Sleeve.psd'
    };
    var DEFAULT_SLEEVE_ORDERS = '//DS718/nld/BEspoke/Shin Sleeves/Orders';
    // Grip socks: Nick's template, "Grip Socks Main 26 V3.psd" in the grip
    // sock orders folder, holds every size side by side as a smart object
    // ("Small", "Medium", "Large", "EXTRA LARGE"), each with a badge box
    // called "Badge", a name and a number in it (Nick, 8 Dec 2026). The
    // newest "Grip Socks Main…" file there is used, so a V4 counts.
    var DEFAULT_GRIP_ORDERS = '//DS718/nld/BEspoke/Grip Socks/Orders';
    var GRIP_SIZES = { S: ['small'], M: ['medium', 'med'], L: ['large'], XL: ['extralarge', 'xl'] };
    var GRIP_SIZE_WORDS = { S: 'Small', M: 'Medium', L: 'Large', XL: 'Extra Large' };
    // Each size's badge box [left, top, right, bottom] inside its smart
    // object, measured from those "Badge" shapes, for when one can't be read.
    var GRIP_BADGE_DEFAULT = { S: [203, 83, 537, 417], M: [169, 84, 629, 544], L: [129, 97, 700, 668], XL: [115, 97, 771, 753] };
    // The template's gap between one size and the next.
    var GRIP_GAP = 50;
    // Each sleeve (its group's mask) in those sheets, measured 8 Dec 2026,
    // for when a mask can't be read.
    var SLEEVE_DEFAULT = {
        Small: { L: { x0: 440, y0: 295, w: 1358, h: 1890 }, R: { x0: 1796, y0: 295, w: 1358, h: 1890 } },
        Medium: { L: { x0: 337, y0: 148, w: 1417, h: 2185 }, R: { x0: 1795, y0: 148, w: 1417, h: 2185 } },
        Large: { L: { x0: 139, y0: 76, w: 1583, h: 2329 }, R: { x0: 1779, y0: 76, w: 1583, h: 2329 } }
    };
    // Each pad's box in the design files, used when the pad's mask can't be
    // read (measured from "00 Relentless.psd", 4 Nov 2026).
    var PAD_DEFAULT = { L: { x0: 160, y0: 74, w: 1599, h: 2341 }, R: { x0: 1757, y0: 74, w: 1599, h: 2341 } };
    var MASTER_NAME = { 5: '5cm Armband V5.psd', 8: '8cm Armband V5.psd' };
    // Website design names that differ from the master's group names.
    var ALIASES = { retro: 'retropompey', side: 'teamside' };
    var A4_CM = 29.7;
    // The website stretches an armband gradient over its whole 1200-unit
    // picture, top to bottom, and the band only fills y 137–436 of it. So the
    // band shows the part from 11% to 36% of the way from the first colour to
    // the second: order 7799 picked #b42e2e to #ff0000 and its band showed
    // #bd2929 at the top to #cf1d1d at the bottom (measured, 12 Nov 2026).
    var BAND_TOP = 137 / 1200, BAND_BOTTOM = 436 / 1200;
    var fontCache = {};   // font name → PostScript name, filled as fonts are looked up
    // The customiser's font names, where they differ from the installed
    // font's family (checked against Nick's PC, 3 Nov 2026). The first four
    // are the customiser's built-in fonts.
    var FONT_ALIASES = {
        boldblock: 'arialblack',
        serifclassic: 'georgia',
        typewriter: 'couriernew',
        trebuchet: 'trebuchetms',
        jersey: 'jerseym54',
        darkknight: 'darknight'
    };

    // Away from the office \\DS718 can't be reached, but Synology Drive keeps
    // the same BEspoke folder on this PC. So every folder, built in or saved
    // in the settings, is looked for on the NAS first, then in Synology Drive
    // (Nick, 6 Dec 2026: working remotely, no shin pad design was found).
    var BESPOKE_ROOTS = [
        '//DS718/nld/BEspoke',
        String($.getenv('USERPROFILE') || '').replace(/\\/g, '/') + '/SynologyDrive/BEspoke'
    ];
    var rootReachable = {};   // root → true/false, so an offline NAS is only waited on once

    // Whichever copy Photoshop starts (one copied into its Scripts folder,
    // say), run the one on the NAS (or in Synology Drive), so an update
    // there always counts.
    var NAS_SCRIPT = new File(onThisPC(DEFAULT_MASTERS + '/BEspoke Order.jsx'));
    if (NAS_SCRIPT.exists && !$.global.__bespokeFromNas &&
            new File($.fileName).fsName.toLowerCase() !== NAS_SCRIPT.fsName.toLowerCase()) {
        $.global.__bespokeFromNas = true;
        try { $.evalFile(NAS_SCRIPT); } finally { $.global.__bespokeFromNas = false; }
        return;
    }

    // The same place on whichever copy of the BEspoke folder this PC can
    // reach: the NAS, else Synology Drive. A path outside them is kept.
    function onThisPC(path) {
        var s = String(path).replace(/\\/g, '/');
        var low = s.toLowerCase();
        for (var r = 0; r < BESPOKE_ROOTS.length; r++) {
            var root = BESPOKE_ROOTS[r].toLowerCase();
            if (low !== root && low.indexOf(root + '/') !== 0) continue;
            var rest = s.slice(root.length);
            for (var t = 0; t < BESPOKE_ROOTS.length; t++) {
                var other = BESPOKE_ROOTS[t];
                if (rootReachable[other] === undefined) rootReachable[other] = new Folder(other).exists;
                if (!rootReachable[other]) continue;
                var p = other + rest;
                if (new Folder(p).exists || new File(p).exists) return p;
            }
            return s;
        }
        return s;
    }

    function cTID(s) { return charIDToTypeID(s); }
    function sTID(s) { return stringIDToTypeID(s); }
    function trim(s) { return String(s).replace(/^\s+|\s+$/g, ''); }
    function norm(s) { return String(s).toLowerCase().replace(/[^a-z0-9]/g, ''); }

    // ── Settings: where the masters live ─────────────────────────────────────
    function readSettings() {
        var out = {};
        if (SETTINGS.exists && SETTINGS.open('r')) {
            SETTINGS.encoding = 'UTF-8';
            while (!SETTINGS.eof) {
                var line = SETTINGS.readln();
                var i = line.indexOf('=');
                if (i > 0) out[trim(line.slice(0, i))] = trim(line.slice(i + 1));
            }
            SETTINGS.close();
        }
        return out;
    }
    function writeSettings(s) {
        SETTINGS.encoding = 'UTF-8';
        if (!SETTINGS.open('w')) return;
        for (var k in s) if (s.hasOwnProperty(k)) SETTINGS.writeln(k + '=' + s[k]);
        SETTINGS.close();
    }

    var settings = readSettings();
    var masters = new Folder(onThisPC(settings.masters || DEFAULT_MASTERS));
    if (!new File(masters.fsName + '/' + MASTER_NAME[8]).exists) {
        masters = Folder.selectDialog('Choose the folder with "5cm Armband V5.psd" and "8cm Armband V5.psd"');
        if (!masters) return;
    }
    settings.masters = masters.fsName;
    writeSettings(settings);

    var picked = File.openDialog('Choose the order files to build', 'Order files:*.json', true);
    if (!picked) return;
    if (!(picked instanceof Array)) picked = [picked];

    // Each file is one order (the order's own "Download for Photoshop"
    // button) or many (Bulk actions on the Orders list). A many-order file
    // gets each order filed into its club's folder. A one-order file is
    // built where it is if it was saved in a club folder; saved anywhere
    // else (the Orders folder itself, Downloads…) it is filed just like a
    // bulk one, and the order file moves into the club folder too (Nick,
    // 8 Dec 2026: single downloads all landed in the Orders folder).
    var jobs = [];
    var report = [];
    for (var p = 0; p < picked.length; p++) {
        try {
            var data = readOrderFile(picked[p]);
            if (data.format === 'bespoke-photoshop-batch-1') {
                for (var q = 0; q < data.orders.length; q++) jobs.push({ order: data.orders[q], file: null });
            } else {
                jobs.push({ order: data, file: picked[p] });
            }
        } catch (e) {
            report.push(decodeURI(picked[p].name) + '\n  - Could not read it: ' + e.message);
        }
    }
    // Grip socks: all the lines of one order are built together, on one
    // sheet with one print per design (Nick, 8 Dec 2026: order 8009 had
    // three pairs with three names, and each was built in its own file).
    // The order's first line carries the others in `more`.
    var gripAt = {};
    for (var g = 0; g < jobs.length; g++) {
        var go = jobs[g].order;
        if (!go || go.kind !== 'gripsocks') continue;
        var gk = String(go.order);
        if (gripAt[gk] === undefined) { gripAt[gk] = g; jobs[g].more = []; continue; }
        jobs[gripAt[gk]].more.push(jobs[g]);
        jobs.splice(g, 1);
        g--;
    }
    // Each product files into its own orders folder: armbands into
    // Armbands\Orders, shin pads into Shin Pads\0 ORDERS, sleeves into
    // Shin Sleeves\Orders, grip socks into Grip Socks\Orders.
    var roots = {};
    function ordersRootFor(kind) {
        var rootKey = kind || 'armbands';
        if (roots[rootKey]) return roots[rootKey];
        var key = 'orders', fallback = DEFAULT_ORDERS, word = 'armband';
        if (kind === 'shinpads') { key = 'ordersShin'; fallback = DEFAULT_SHIN_ORDERS; word = 'shin pad'; }
        if (kind === 'sleeves') { key = 'ordersSleeves'; fallback = DEFAULT_SLEEVE_ORDERS; word = 'shin pad sleeve'; }
        if (kind === 'gripsocks') { key = 'ordersGrip'; fallback = DEFAULT_GRIP_ORDERS; word = 'grip sock'; }
        var f = new Folder(onThisPC(settings[key] || fallback));
        if (!f.exists) {
            f = Folder.selectDialog('Choose your ' + word + ' orders folder (the one holding the club folders)');
            if (!f) throw new Error('No orders folder was chosen');
        }
        settings[key] = f.fsName;
        writeSettings(settings);
        return (roots[rootKey] = f);
    }
    // Every built file stays open, ready to print (Nick, 3 Nov 2026: closing
    // them in a batch meant finding and opening each one again).
    var closeEach = false;

    var oldRuler = app.preferences.rulerUnits;
    var oldType = app.preferences.typeUnits;
    var oldDialogs = app.displayDialogs;
    app.preferences.rulerUnits = Units.PIXELS;
    // Text sizes are set in points (px × 72 ÷ resolution): a pixel size on a
    // 300 ppi file is not reliably read as pixels.
    app.preferences.typeUnits = TypeUnits.POINTS;
    // Photoshop's own error boxes would stop the run; the report says instead.
    app.displayDialogs = DialogModes.NO;
    // Files this run has made, so a second line of the same order with the
    // same design and size is saved beside the first, not skipped over it.
    var madeThisRun = {};
    try {
        for (var i = 0; i < jobs.length; i++) {
            var job = jobs[i];
            var o = job.order;
            var notes = [];
            var saved = '';
            try {
                if (!o || o.format !== 'bespoke-photoshop-1') throw new Error('This is not a BEspoke order');
                // A one-order file already in a club folder is built there.
                var folder = null;
                if (job.file && inClubFolder(job.file.parent, o.kind)) folder = job.file.parent;
                var filed = !folder;
                var group = [job].concat(job.more || []);
                if (filed) {
                    folder = clubFolder(ordersRootFor(o.kind), o.club, notes);
                    for (var gj = 0; gj < group.length; gj++) fileOrder(group[gj], folder, notes);
                }
                if (group.length > 1) {
                    o.lines = [];
                    for (gj = 0; gj < group.length; gj++) o.lines.push(group[gj].order);
                }
                var builtFile = new File(folder.fsName + '/' + psdStem(o) + '.psd');
                if (filed && builtFile.exists && !madeThisRun[builtFile.fsName]) {
                    notes.push('Already built in ' + decodeURI(folder.name) + ', so skipped');
                } else {
                    if (o.kind === 'shinpads') saved = buildShinPads(o, folder, notes);
                    else if (o.kind === 'sleeves') saved = buildSleeves(o, folder, notes);
                    else if (o.kind === 'gripsocks') saved = buildGripSocks(o, folder, notes);
                    else saved = build(o, folder, notes);
                    madeThisRun[builtFile.fsName] = true;
                }
            } catch (e) {
                notes.push('Stopped: ' + e.message + (e.line ? ' (script line ' + e.line + ')' : ''));
            }
            var title = o ? (o.order + ' ' + o.club + ': ' + (o.design ? o.design.label : '') + ' ' + sizeText(o) +
                (o.kind === 'shinpads' ? ' shin pads' : o.kind === 'sleeves' ? ' sleeves' : '') +
                (o.lines ? ', ' + o.lines.length + ' lines' : '')) : 'Order';
            report.push(title + (saved ? '\n  Saved as ' + saved : '') +
                (notes.length ? '\n  - ' + notes.join('\n  - ') : '\n  All done.'));
        }
    } finally {
        app.preferences.rulerUnits = oldRuler;
        app.preferences.typeUnits = oldType;
        app.displayDialogs = oldDialogs;
    }
    // A long run's list won't fit on screen, so it is also saved as a file.
    var full = report.join('\n\n');
    var lines = full.split('\n');
    for (var rk in roots) {
        if (!roots.hasOwnProperty(rk)) continue;
        try { writeText(new File(roots[rk].fsName + '/BEspoke Order - last run.txt'), full.replace(/\n/g, '\r\n')); } catch (e) {}
    }
    if (lines.length > 35) {
        full = lines.slice(0, 35).join('\n') + '\n\n…and more: the full list is in "BEspoke Order - last run.txt" in the Orders folder.';
    }
    alert(SCRIPT + '\n\n' + full);

    // An order line's file saved into its club folder ("7731 Club Strike
    // 20cm.json"); the downloaded file it came from is removed.
    function fileOrder(job, folder, notes) {
        var o = job.order;
        var stem = folder.fsName + '/' + safeName(o.order + ' ' + o.club + ' ' + o.design.label + ' ' + sizeText(o));
        var f = new File(stem + '.json');
        for (var n = 2; madeThisRun[f.fsName]; n++) f = new File(stem + ' (' + n + ').json');
        madeThisRun[f.fsName] = true;
        writeText(f, toJson(o));
        if (job.file && job.file.fsName.toLowerCase() !== f.fsName.toLowerCase() && !job.file.remove()) {
            notes.push('Could not remove "' + decodeURI(job.file.name) + '" from ' + decodeURI(job.file.parent.name) + ' (a copy is in the club folder)');
        }
    }

    // ── One order ─────────────────────────────────────────────────────────────
    function build(order, folder, notes) {
        var thick = order.thickness === 8 ? 8 : 5;
        var master = new File(masters.fsName + '/' + MASTER_NAME[thick]);
        if (!master.exists) throw new Error('Cannot find ' + MASTER_NAME[thick]);

        var doc = app.open(master);
        var out = outputFile(order, folder);
        doc.saveAs(out, new PhotoshopSaveOptions(), false, Extension.LOWERCASE);

        var band = findBandGroup(doc);
        if (!band) throw new Error('Cannot find the band group (the one holding the designs)');
        var tiers = findTiers(doc);
        if (!tiers.length) throw new Error('Cannot find the TIER ONE / TIER TWO groups');

        var row = rowBox(tiers[0], doc);
        var bandLen = Math.min(order.size_cm || A4_CM, A4_CM) / 2.54 * doc.resolution;
        var geo = { cx: doc.width.as('px') / 2, cy: row.top + row.height / 2, half: bandLen / 2, height: row.height, res: doc.resolution };
        var qty = Math.max(1, order.quantity || 1);

        // Double-sided: the inside goes in the row under the outside, on the
        // same sheet (Nick, 4 Nov 2026). Its band is a copy of the master's,
        // taken before the outside is filled in, so it still has every design.
        var inside = null;
        if (order.inside) {
            if (tiers.length < 2) throw new Error('This master has only one row, so there is nowhere for the inside');
            var row2 = rowBox(tiers[1], doc);
            var inBand = band.duplicate();
            inBand.translate(0, row2.top - row.top);
            uncopyNames(inBand);
            inBand.name = band.name + ' INSIDE';
            band.name = band.name + ' OUTSIDE';
            inside = {
                band: inBand,
                geo: { cx: geo.cx, cy: row2.top + row2.height / 2, half: geo.half, height: row2.height, res: geo.res },
                face: insideFace(order)
            };
        } else if (order.double_sided) {
            notes.push('This double-sided order has no inside saved with it: only the outside is built');
        }

        fillBand(doc, band, order, geo, notes, folder);
        if (inside) {
            var inNotes = [];
            fillBand(doc, inside.band, inside.face, inside.geo, inNotes, folder);
            for (var n = 0; n < inNotes.length; n++) notes.push('Inside: ' + inNotes[n]);
            if (order.inside.positions && order.inside.positions !== 'exact') {
                notes.push('Inside: an older order, so its badges and text are on the website\'s starting spots: check them against the inside preview');
            }
        }

        // Rows. Double-sided: outside then inside, one band per sheet; more
        // bands of the same design are the same sheet printed again (Nick).
        // Otherwise one band per row, up to as many rows as the sheet has.
        var rows = inside ? 2 : Math.min(qty, tiers.length);
        for (var r = 0; r < tiers.length; r++) {
            tiers[r].visible = r < rows;
            if (r < rows) showSize(tiers[r], order.size_cm, notes);
        }
        if (!inside) {
            for (r = 1; r < rows; r++) {
                var next = rowBox(tiers[r], doc);
                var dup = band.duplicate();
                dup.translate(0, next.top - row.top);
            }
        }
        if (inside && qty > 1) {
            notes.push('The order is for ' + qty + ' double-sided bands: print this sheet ' + qty + ' times');
        } else if (qty > tiers.length) {
            notes.push('The order is for ' + qty + ' bands and this sheet holds ' + tiers.length + ': print it ' +
                Math.ceil(qty / tiers.length) + ' times, or untick rows on the last one');
        }
        if (order.notes) notes.push('Customer note: ' + order.notes);

        doc.save();
        var path = out.fsName;
        if (closeEach) doc.close(SaveOptions.DONOTSAVECHANGES);
        return path;
    }

    // One face on one band row: design, colours, text, badges. `face` has
    // the order's design, colours, text, text_boxes, badges and images, plus
    // `order`, `size_cm` and, for the inside, side: 'inside'.
    function fillBand(doc, band, face, geo, notes, folder) {
        // Each part on its own, so one that goes wrong is reported by name
        // and the rest of the order still gets built.
        function step(name, fn) {
            try { fn(); } catch (e) { notes.push(name + ' went wrong: ' + e.message + (e.line ? ' (script line ' + e.line + ')' : '')); }
        }

        // Design and colours
        var group = null;
        step('The design', function () {
            group = showDesign(band, face, notes);
            if (group) colourDesign(group, face, notes);
        });

        // Text: a fresh text layer per piece, styled like the master's "C".
        // Changing the "C" itself left it blank in Photoshop (order 7731,
        // 3 Nov 2026), even back in its own font and size.
        var cLayer = findChild(band, 'C', 'text');
        // The main text keeps the height of the master's "C", which already
        // allows for the bleed: the customer's bigger "C" ran too close to the
        // band's edge (Nick, 3 Nov 2026). Only its place comes from the order.
        var masterH = 0;
        if (cLayer) {
            var cb = cLayer.boundsNoEffects || cLayer.bounds;
            masterH = cb[3].as('px') - cb[1].as('px');
        }
        var mainText = null;
        var boxes = face.text_boxes || [];
        for (var t = 0; t < boxes.length; t++) {
            (function (piece) {
                step('The text "' + piece.text + '"', function () { makeText(band, cLayer, piece, geo, notes, null); });
            })(boxes[t]);
        }
        if (face.text) {
            step('The text "' + face.text.text + '"', function () {
                mainText = makeText(band, cLayer, face.text, geo, notes, { height: masterH, width: geo.half * 1.2 });
            });
        }
        if (cLayer) cLayer.visible = false;

        // Badges, above the design and under the text, moved out if they touch it
        var badgeLayers = placeBadges(doc, band, group, face, geo, notes, step, folder);
        step('Spacing the badges', function () { spaceBadges(badgeLayers, mainText, geo, face, notes); });
    }

    // Photoshop names everything inside a copied group "<name> copy" or
    // "<name> copy 2" ("Strike copy", "BG copy 13", "C copy"), so on the first
    // double-sided test the inside's design, colours and "C" weren't found
    // (4 Nov 2026). Put the names back.
    function uncopyNames(set) {
        for (var i = 0; i < set.layers.length; i++) {
            var l = set.layers[i];
            var plain = String(l.name).replace(/\s+copy(\s+\d+)?\s*$/i, '');
            if (plain !== l.name) l.name = plain;
            if (l.typename === 'LayerSet') uncopyNames(l);
        }
    }

    // The inside face as fillBand wants it: its own design, colours, text and
    // badges, with the order's number and band length.
    function insideFace(order) {
        var f = order.inside;
        return {
            side: 'inside',
            order: order.order,
            size_cm: order.size_cm,
            design: f.design || { slug: '', label: '' },
            colours: f.colours || {},
            text: f.text || null,
            text_boxes: f.text_boxes || [],
            badges: f.badges || [],
            images: f.images || {},
            outsideImages: order.images || {}
        };
    }

    // ── One pair of shin pads ─────────────────────────────────────────────────
    // The design file (both pads, Large) is filled in and saved; for Small or
    // Medium it then goes into Nick's size file in place of "Design". The
    // design file's own example names, numbers and badges are its style
    // guide: each new name copies the look of the one it replaces, then the
    // examples are hidden.
    function buildShinPads(order, folder, notes) {
        var designFile = findShinDesign(order.design);
        if (!designFile) throw new Error('No design file for "' + order.design.label + '" in ' + onThisPC(SHIN_DESIGNS));
        var sizeName = SHIN_SIZE_NAMES[order.size] || 'Large';
        var large = order.size === 'Large' || !SHIN_SIZE_FILES[order.size];

        var doc = app.open(designFile);
        var out = large ? outputFile(order, folder)
            : freeFile(folder, safeName(order.order + ' ' + order.design.label + ' shin pads Large (for ' + sizeName + ')'));
        doc.saveAs(out, new PhotoshopSaveOptions(), false, Extension.LOWERCASE);

        function step(name, fn) {
            try { fn(); } catch (e) { notes.push(name + ' went wrong: ' + e.message + (e.line ? ' (script line ' + e.line + ')' : '')); }
        }
        var res = doc.resolution;
        step('The colours', function () { colourZones(doc, order, notes); });

        var tpl = findPadTemplates(doc);
        var boxes = padBoxes(doc);
        var files = badgeFiles(order, folder, notes);
        var sides = ['L', 'R'];
        for (var s = 0; s < sides.length; s++) {
            (function (side) {
                var pad = (order.pads && order.pads[side]) || {};
                var box = boxes[side];
                var word = side === 'L' ? 'left' : 'right';
                step('The ' + word + ' name', function () { padText(doc, tpl.names[side], pad.name, box, res, notes); });
                step('The ' + word + ' number', function () { padText(doc, tpl.numbers[side], pad.number, box, res, notes); });
                step('The ' + word + ' badge', function () { padBadge(doc, tpl.badges[side], pad.badge, box, files, notes, word); });
            })(sides[s]);
        }
        // The examples go once everything has copied their look.
        var all = [].concat(tpl.names.L, tpl.names.R, tpl.numbers.L, tpl.numbers.R, tpl.badges.L, tpl.badges.R);
        for (var a = 0; a < all.length; a++) all[a].visible = false;

        if (order.quantity > 1) notes.push('The order is for ' + order.quantity + ' pairs: print this ' + order.quantity + ' times');
        if (order.positions && order.positions !== 'exact') notes.push('An older order: the right pad copies the left pad\'s layout, so check it');
        if (order.notes) notes.push('Customer note: ' + order.notes);
        doc.save();
        if (large) return out.fsName;

        // Small or Medium: Nick's size file, with this design in "Design".
        var sizeFile = new File(onThisPC(SHIN_SIZE_FILES[order.size]));
        if (!sizeFile.exists) throw new Error('Cannot find ' + decodeURI(sizeFile.name));
        var sdoc = app.open(sizeFile);
        // ("final" is a reserved word in Photoshop's older JavaScript.)
        var printFile = outputFile(order, folder);
        sdoc.saveAs(printFile, new PhotoshopSaveOptions(), false, Extension.LOWERCASE);
        var target = findNamed(sdoc, 'Design');
        if (!target) throw new Error('No "Design" smart object in ' + decodeURI(sizeFile.name));
        sdoc.activeLayer = target;
        var d = new ActionDescriptor();
        d.putPath(cTID('null'), out);
        executeAction(sTID('placedLayerReplaceContents'), d, DialogModes.NO);
        sdoc.save();
        // The size file is the one to print; the Large one stays saved beside it.
        doc.close(SaveOptions.DONOTSAVECHANGES);
        app.activeDocument = sdoc;
        return printFile.fsName;
    }

    // ── One pair of shin pad sleeves ─────────────────────────────────────────
    // Sleeves print from the shin pad design files (Nick, 8 Dec 2026). The
    // design file is filled in as for shin pads and saved beside the order,
    // then placed into Nick's sleeve sheet for the size, once in each
    // sleeve's group: the group's mask is the sleeve. Each pad is scaled
    // until it fills its sleeve and is centred on it, as in his own sheets
    // (Small at 85%, Medium at about 93%). The customer placed things on the
    // preview's sleeve, so each spot is moved onto the part of the pad that
    // shows in the sleeve.
    function buildSleeves(order, folder, notes) {
        var designFile = findShinDesign(order.design);
        if (!designFile) throw new Error('No design file for "' + order.design.label + '" in ' + onThisPC(SHIN_DESIGNS) + ' (sleeves use the shin pad design files)');
        var size = SLEEVE_FILES[order.size] ? order.size : 'Large';
        var sheetFile = new File(onThisPC(SLEEVE_FILES[size]));
        if (!sheetFile.exists) throw new Error('Cannot find ' + decodeURI(sheetFile.name));

        function step(name, fn) {
            try { fn(); } catch (e) { notes.push(name + ' went wrong: ' + e.message + (e.line ? ' (script line ' + e.line + ')' : '')); }
        }

        // The sleeve sheet first: its sleeves say how much of each pad shows.
        var sdoc = app.open(sheetFile);
        var printFile = outputFile(order, folder);
        sdoc.saveAs(printFile, new PhotoshopSaveOptions(), false, Extension.LOWERCASE);
        var sleeves = sleeveGroups(sdoc, size, notes);

        // The design, filled in as for shin pads.
        var doc = app.open(designFile);
        var designOut = freeFile(folder, safeName(order.order + ' ' + order.design.label + ' sleeves design (for ' + size + ')'));
        doc.saveAs(designOut, new PhotoshopSaveOptions(), false, Extension.LOWERCASE);
        var res = doc.resolution;
        step('The colours', function () { colourZones(doc, order, notes); });
        step('Patterns the sleeve leaves out', function () { hideUnusedPatterns(doc, order, notes); });
        var tpl = findPadTemplates(doc);
        var boxes = padBoxes(doc);
        var files = badgeFiles(order, folder, notes);
        var sides = ['L', 'R'];
        for (var s = 0; s < sides.length; s++) {
            (function (side) {
                var box = boxes[side];
                var pad = sleeveToPad((order.pads && order.pads[side]) || {}, box, sleeves[side].box);
                var word = side === 'L' ? 'left' : 'right';
                step('The ' + word + ' name', function () { padText(doc, tpl.names[side], pad.name, box, res, notes); });
                step('The ' + word + ' number', function () { padText(doc, tpl.numbers[side], pad.number, box, res, notes); });
                step('The ' + word + ' badge', function () { padBadge(doc, tpl.badges[side], pad.badge, box, files, notes, word); });
            })(sides[s]);
        }
        var all = [].concat(tpl.names.L, tpl.names.R, tpl.numbers.L, tpl.numbers.R, tpl.badges.L, tpl.badges.R);
        for (var a = 0; a < all.length; a++) all[a].visible = false;
        doc.save();
        var dW = doc.width.as('px'), dH = doc.height.as('px');

        // Into the sleeve sheet: the left pad in the left sleeve, the right
        // pad in the right one.
        app.activeDocument = sdoc;
        for (var t = 0; t < sides.length; t++) {
            (function (side) {
                var word = side === 'L' ? 'left' : 'right';
                step('The ' + word + ' sleeve', function () { putInSleeve(sdoc, sleeves[side], designOut, boxes[side], dW, dH, notes, word); });
            })(sides[t]);
        }
        if (order.quantity > 1) notes.push('The order is for ' + order.quantity + ' pairs: print this ' + order.quantity + ' times');
        if (order.positions && order.positions !== 'exact') notes.push('An older order: the right sleeve copies the left sleeve\'s layout, so check it');
        if (order.notes) notes.push('Customer note: ' + order.notes);
        sdoc.save();
        doc.close(SaveOptions.DONOTSAVECHANGES);
        app.activeDocument = sdoc;
        return printFile.fsName;
    }

    // The sheet's two sleeves: the groups whose layer mask is sleeve-sized,
    // left one first. If the masks can't be read, the groups that hold a
    // smart object, top first, with the sizes measured on 8 Dec 2026.
    function sleeveGroups(doc, size, notes) {
        var found = [], held = [];
        for (var i = 0; i < doc.layers.length; i++) {
            var g = doc.layers[i];
            if (g.typename !== 'LayerSet') continue;
            var was = g.visible;
            var b = maskBounds(doc, g);
            g.visible = was;
            if (holdsSmart(g)) held.push(g);
            if (!b) continue;
            var w = b[2] - b[0], h = b[3] - b[1];
            if (w > 900 && w < 2200 && h > 1400 && h < 2600) found.push({ group: g, box: { x0: b[0], y0: b[1], w: w, h: h } });
        }
        if (found.length < 2) {
            if (held.length < 2) throw new Error('Cannot find the two sleeves (groups with a sleeve-shaped mask) in this sheet');
            notes.push('Could not read the sleeve masks, so the usual ' + size + ' sleeve sizes were used: check the fit');
            return { L: { group: held[0], box: SLEEVE_DEFAULT[size].L }, R: { group: held[1], box: SLEEVE_DEFAULT[size].R } };
        }
        found.sort(function (p, q) { return p.box.x0 - q.box.x0; });
        return { L: found[0], R: found[found.length - 1] };
    }
    function holdsSmart(set) {
        for (var i = 0; i < set.layers.length; i++) {
            if (set.layers[i].typename !== 'LayerSet' && set.layers[i].kind === LayerKind.SMARTOBJECT) return true;
        }
        return false;
    }

    // How big the pad is in the sleeve: big enough to fill it.
    function sleeveScale(pad, sleeve) {
        return Math.max(sleeve.w / pad.w, sleeve.h / pad.h);
    }
    // A pad's name, number and badge, moved from fractions of the preview's
    // sleeve to fractions of the pad: the sleeve shows the middle of the pad.
    function sleeveToPad(pad, padBox, sleeve) {
        var k = sleeveScale(padBox, sleeve);
        var showW = sleeve.w / k / padBox.w, showH = sleeve.h / k / padBox.h;
        var out = {};
        var parts = ['name', 'number', 'badge'];
        for (var i = 0; i < parts.length; i++) {
            var p = pad[parts[i]];
            if (!p) { out[parts[i]] = null; continue; }
            var c = {};
            for (var key in p) if (p.hasOwnProperty(key)) c[key] = p[key];
            c.fx = 0.5 + (p.fx - 0.5) * showW;
            c.fy = 0.5 + (p.fy - 0.5) * showH;
            c.s = p.s * showW;
            out[parts[i]] = c;
        }
        return out;
    }
    // The filled-in design into one sleeve's group, in place of the design
    // that was there, scaled to fill the sleeve with the pad in the middle.
    function putInSleeve(doc, sleeve, file, pad, dW, dH, notes, word) {
        var g = sleeve.group;
        var old = [];
        for (var i = 0; i < g.layers.length; i++) {
            var l = g.layers[i];
            if (l.typename !== 'LayerSet' && l.visible && l.kind === LayerKind.SMARTOBJECT) old.push(l);
        }
        var layer;
        if (g.layers.length) {
            var anchor = old.length ? old[0] : g.layers[0];
            var wasVisible = anchor.visible;
            doc.activeLayer = anchor;
            layer = placeFile(file);
            anchor.visible = wasVisible;
        } else {
            doc.activeLayer = g;
            layer = placeFile(file);
            layer.move(g, ElementPlacement.INSIDE);
        }
        layer.name = decodeURI(file.name).replace(/\.psd$/i, '');
        for (var o = 0; o < old.length; o++) old[o].remove();
        if (isBlank(layer)) throw new Error('the design placed as an empty layer');

        // Photoshop places it in the middle of the sheet; its box gives the
        // size it was placed at (1 for a design file the size of the sheet).
        var b = pxBounds(layer.bounds);
        var f = (b[2] - b[0]) / dW;
        if (Math.abs((b[3] - b[1]) / dH - f) > 0.01) notes.push('The ' + word + ' sleeve: the design file has see-through edges, so check its size and place');
        var k = sleeveScale(pad, sleeve.box);
        layer.resize(k / f * 100, k / f * 100, AnchorPosition.MIDDLECENTER);
        // The pad's middle onto the sleeve's middle.
        var cx = (b[0] + b[2]) / 2, cy = (b[1] + b[3]) / 2;
        var px = cx + k * (pad.x0 + pad.w / 2 - dW / 2);
        var py = cy + k * (pad.y0 + pad.h / 2 - dH / 2);
        var box = sleeve.box;
        layer.translate(new UnitValue(box.x0 + box.w / 2 - px, 'px'), new UnitValue(box.y0 + box.h / 2 - py, 'px'));
    }

    // ── Grip socks ──────────────────────────────────────────────────────────
    // Each print is a copy of its size's smart object in Nick's template,
    // filled in with the customer's name, number, fonts, colours and badge,
    // each in the template's own place (Nick, 8 Dec 2026: "use my template
    // and just populate"). The template's own sizes are hidden. One print
    // per design: Nick duplicates it for the other sock and the insides. A
    // right sock that differs from the left gets its own print, and every
    // line of the order goes on the same sheet (order 8009: three pairs
    // with three names). Prints sit side by side from the top left, as on
    // Nick's own sheets, in rows, and a full sheet carries on in another.
    function buildGripSocks(order, folder, notes) {
        var master = gripMaster();
        if (!master) throw new Error('No "Grip Socks Main" template in ' + decodeURI(ordersRootFor('gripsocks').name));
        var lines = order.lines || [order];
        var many = lines.length > 1;

        // The prints. Lines that come out the same share one, and add up.
        var prints = [], seen = {};
        for (var i = 0; i < lines.length; i++) {
            var line = lines[i];
            var tag = many ? 'Line ' + (i + 1) + ': ' : '';
            if (!GRIP_SIZES[line.size]) {
                var why = 'The order\'s size ("' + (line.size_raw || line.size || 'none') + '") is not one the template has';
                if (!many) throw new Error(why);
                notes.push(tag + why + ', so it is left out');
                continue;
            }
            var socks = line.socks || {};
            var sides = [{ sock: socks.L || {}, word: '' }];
            if (sockKey(sides[0].sock) !== sockKey(socks.R || {})) {
                sides[0].word = ' LEFT';
                sides.push({ sock: socks.R || {}, word: ' RIGHT' });
            }
            // One print per sock, twice that for inside and outside.
            var each = Math.max(1, line.quantity || 1) * (line.print === 'both' ? 2 : 1) * (sides.length > 1 ? 1 : 2);
            for (var s = 0; s < sides.length; s++) {
                var key = line.size + '|' + designKey(line, sides[s].sock);
                if (seen[key] !== undefined) { prints[seen[key]].count += each; continue; }
                seen[key] = prints.length;
                prints.push({ line: line, n: i, sock: sides[s].sock, word: sides[s].word, count: each });
            }
            if (sockKey(socks.L || {}) === '||0' && sockKey(socks.R || {}) === '||0') notes.push(tag + 'The socks have no name, number or badge');
        }
        if (!prints.length) throw new Error('No line has a size the template has');
        // Biggest size first, so tall prints share a row; otherwise in order.
        var rank = { XL: 4, L: 3, M: 2, S: 1 };
        for (var r = 0; r < prints.length; r++) prints[r].at = r;
        prints.sort(function (a, b) { return (rank[b.line.size] - rank[a.line.size]) || (a.at - b.at); });

        var sheets = [], sheet = null, x = 0, y = 0, rowH = 0;
        // A fresh copy of the template. Its sizes are the smart objects named
        // after them; they mark out the room: from their top left, as far
        // right as they go, and as far from the bottom as from the top.
        function newSheet() {
            if (sheet) sheet.doc.save();
            var d = app.open(master);
            var out = sheets.length ? freeFile(folder, psdStem(order) + ' sheet ' + (sheets.length + 1)) : outputFile(order, folder);
            d.saveAs(out, new PhotoshopSaveOptions(), false, Extension.LOWERCASE);
            var found = {}, room = [1e9, 1e9, 0, 0];
            for (var j = 0; j < d.layers.length; j++) {
                var l = d.layers[j];
                if (l.typename === 'LayerSet' || l.kind !== LayerKind.SMARTOBJECT) continue;
                var size = gripSizeOf(l.name);
                if (!size) continue;
                var lb = pxBounds(l.bounds);
                room[0] = Math.min(room[0], lb[0]);
                room[1] = Math.min(room[1], lb[1]);
                room[2] = Math.max(room[2], lb[2]);
                if (!found[size]) found[size] = l;
                l.visible = false;
            }
            room[3] = d.height.as('px') - room[1];
            sheet = { doc: d, out: out, sizes: found, room: room };
            sheets.push(sheet);
            x = room[0]; y = room[1]; rowH = 0;
        }

        var files = {}, said = [], total = 0;
        for (var p = 0; p < prints.length; p++) {
            var pr = prints[p];
            if (!sheet) newSheet();
            var src = sheet.sizes[pr.line.size];
            if (!src) throw new Error('No "' + GRIP_SIZE_WORDS[pr.line.size] + '" smart object in ' + decodeURI(master.name));
            var b = pxBounds(src.bounds), w = b[2] - b[0], h = b[3] - b[1];
            if (x > sheet.room[0] && x + w > sheet.room[2]) { x = sheet.room[0]; y += rowH + GRIP_GAP; rowH = 0; }
            if (y > sheet.room[1] && y + h > sheet.room[3]) {
                newSheet();
                src = sheet.sizes[pr.line.size];
                b = pxBounds(src.bounds);
            }
            // "New Smart Object via Copy", so changing one doesn't change the others.
            sheet.doc.activeLayer = src;
            executeAction(sTID('placedLayerMakeCopy'), undefined, DialogModes.NO);
            var layer = sheet.doc.activeLayer;
            src.visible = false;
            layer.visible = true;
            layer.translate(new UnitValue(x - b[0], 'px'), new UnitValue(y - b[1], 'px'));
            // The layer's name says what is on it and how many to print.
            layer.name = GRIP_SIZE_WORDS[pr.line.size] + pr.word + ' - ' + printLabel(pr.sock) + ' - ' + pr.count + (pr.count > 1 ? ' prints' : ' print');
            if (!files[pr.n]) files[pr.n] = badgeFiles(pr.line, folder, said);
            var mine = [];
            fillSock(sheet.doc, layer, pr.sock, pr.line.size, files[pr.n], mine, '');
            for (var m = 0; m < mine.length; m++) {
                // A missing font is said once, not for every print.
                var font = /^Font "(.*)" is not installed/.exec(mine[m]);
                if (font && prints.length > 1) addOnce(notes, 'Font "' + font[1] + '" is not installed, so the template\'s font is used');
                else addOnce(notes, (prints.length > 1 ? '"' + layer.name + '": ' : '') + mine[m]);
            }
            total += pr.count;
            x += w + GRIP_GAP;
            if (h > rowH) rowH = h;
        }
        sheet.doc.save();
        for (var k = 0; k < said.length; k++) addOnce(notes, said[k]);

        if (many) {
            notes.push(prints.length + ' designs, ' + total + ' prints needed in all: each print\'s layer name says how many of it');
        } else {
            var qty = Math.max(1, order.quantity || 1), both = order.print === 'both';
            notes.push(total + ' prints needed (' + qty + (qty > 1 ? ' pairs, ' : ' pair, ') +
                (both ? 'inside and outside' : 'outside only') + ')' + (prints.length > 1 ? ': half of them left, half right' : ''));
        }
        if (sheets.length > 1) {
            var more = [];
            for (var t = 1; t < sheets.length; t++) more.push(decodeURI(sheets[t].out.name));
            notes.push('It takes ' + sheets.length + ' sheets: the rest are ' + more.join(', '));
        }
        for (var c = 0; c < lines.length; c++) if (lines[c].notes) addOnce(notes, 'Customer note: ' + lines[c].notes);
        return sheets[0].out.fsName;
    }
    // Everything that shows on a print, to tell designs apart.
    function designKey(line, sock) {
        var parts = [sockKey(sock)], t = [sock.name, sock.number];
        for (var i = 0; i < t.length; i++) if (t[i]) parts.push(t[i].font, t[i].colour);
        var img = sock.badge && line.images ? line.images.club : null;
        parts.push(img ? img.data : '');
        return parts.join('|');
    }
    // "SMITH 10", for a print's layer name.
    function printLabel(sock) {
        var t = [];
        if (sock.name) t.push(sock.name.text);
        if (sock.number) t.push(sock.number.text);
        return t.join(' ') || (sock.badge ? 'badge only' : 'blank');
    }
    function addOnce(list, s) {
        for (var i = 0; i < list.length; i++) if (list[i] === s) return;
        list.push(s);
    }
    // The newest "Grip Socks Main…" file in the grip sock orders folder.
    function gripMaster() {
        var all = ordersRootFor('gripsocks').getFiles();
        var best = null, bestTime = -1;
        for (var i = 0; i < all.length; i++) {
            var f = all[i];
            if (f instanceof Folder || !/^grip socks main.*\.psd$/i.test(decodeURI(f.name))) continue;
            var t = f.modified ? f.modified.getTime() : 0;
            if (t > bestTime) { best = f; bestTime = t; }
        }
        return best;
    }
    function gripSizeOf(name) {
        var n = norm(name);
        for (var k in GRIP_SIZES) {
            if (!GRIP_SIZES.hasOwnProperty(k)) continue;
            for (var j = 0; j < GRIP_SIZES[k].length; j++) if (n === GRIP_SIZES[k][j]) return k;
        }
        return '';
    }
    // What goes on a sock, to tell whether the two differ.
    function sockKey(s) {
        return (s.name ? s.name.text : '') + '|' + (s.number ? s.number.text : '') + '|' + (s.badge ? 1 : 0);
    }
    // One print: its smart object opened, filled in, saved and closed.
    function fillSock(doc, layer, sock, size, files, notes, prefix) {
        doc.activeLayer = layer;
        executeAction(sTID('placedLayerEditContents'), new ActionDescriptor(), DialogModes.NO);
        var inner = app.activeDocument;
        if (inner.name === doc.name) throw new Error('Photoshop did not open the inside of "' + layer.name + '"');
        var said = [];
        try {
            fillSockInside(inner, sock, size, files, said);
        } finally {
            inner.close(SaveOptions.SAVECHANGES);
            app.activeDocument = doc;
        }
        for (var i = 0; i < said.length; i++) notes.push(prefix + said[i]);
    }
    // Inside one size: the number is the text that is only digits, the name
    // the tallest other text (the small "MED" is the size label), and the
    // badge box the layer called "Badge". Each new name and number copies
    // its example's look and place, standing as tall as it does but kept
    // between the corner marks; then the examples and the box are hidden
    // (the box would print black).
    function fillSockInside(inner, sock, size, files, notes) {
        function step(name, fn) {
            try { fn(); } catch (e) { notes.push(name + ' went wrong: ' + e.message + (e.line ? ' (script line ' + e.line + ')' : '')); }
        }
        var res = inner.resolution;
        var w = inner.width.as('px');
        var nameEx = null, numberEx = null, badgeBox = null, tallest = 0, marks = 0;
        for (var i = 0; i < inner.layers.length; i++) {
            var l = inner.layers[i];
            if (l.typename === 'LayerSet') continue;
            var b = pxBounds(l.bounds);
            if (l.kind === LayerKind.TEXT) {
                var words = trim(l.textItem.contents);
                if (/^\d+$/.test(words)) { if (!numberEx) numberEx = l; }
                else if (words && b[3] - b[1] > tallest) { nameEx = l; tallest = b[3] - b[1]; }
                continue;
            }
            if (norm(l.name) === 'badge') { if (!badgeBox) badgeBox = l; continue; }
            // A corner mark: small, against the left edge.
            if (b[0] <= 2 && b[2] - b[0] > 0 && b[2] - b[0] < w * 0.15 && b[2] > marks) marks = b[2];
        }
        var room = w - 2 * (marks || w * 0.1);
        step('The name', function () { sockText(inner, nameEx, sock.name, room, res, notes, 'name'); });
        step('The number', function () { sockText(inner, numberEx, sock.number, room, res, notes, 'number'); });
        step('The badge', function () { sockBadge(inner, badgeBox, sock.badge ? files.club : null, size, notes); });
        if (nameEx) nameEx.visible = false;
        if (numberEx) numberEx.visible = false;
        if (badgeBox) badgeBox.visible = false;
    }
    function sockText(inner, example, t, room, res, notes, word) {
        if (!t) return;
        if (!example) { notes.push('No example ' + word + ' in the template, so "' + t.text + '" is left off'); return; }
        var b = pxBounds(example.bounds);
        var h = b[3] - b[1];
        makeTextAt(inner, example, t, (b[0] + b[2]) / 2, (b[1] + b[3]) / 2, h, res, notes, { height: h, width: room }, example);
    }
    // The badge fills its box (whichever way is tighter), centred on it.
    function sockBadge(inner, boxLayer, file, size, notes) {
        if (!file) return;
        var box = boxLayer ? pxBounds(boxLayer.bounds) : null;
        var bw = box ? box[2] - box[0] : 0, bh = box ? box[3] - box[1] : 0;
        if (!box || bw < 10 || bh < 10 || bw > inner.width.as('px') * 0.98) box = GRIP_BADGE_DEFAULT[size];
        if (!boxLayer) notes.push('No "Badge" box in the template, so the badge went in the usual place: check it');
        inner.activeLayer = boxLayer || inner.layers[0];
        var pic = placeFile(file);
        pic.name = 'Club badge';
        if (isBlank(pic)) throw new Error('the picture placed as an empty layer');
        var p = pxBounds(pic.bounds);
        var pct = Math.min((box[2] - box[0]) / (p[2] - p[0]), (box[3] - box[1]) / (p[3] - p[1])) * 100;
        pic.resize(pct, pct, AnchorPosition.MIDDLECENTER);
        moveCentre(pic, (box[0] + box[2]) / 2, (box[1] + box[3]) / 2);
    }

    // "00 Relentless.psd" for Relentless. A file that starts with a number
    // wins over one that doesn't ("00 Viper" over an older "Viper").
    function findShinDesign(design) {
        var want = [norm(design.label), norm(design.slug)];
        if (SHIN_ALIASES[want[0]]) want.push(SHIN_ALIASES[want[0]]);
        if (SHIN_ALIASES[want[1]]) want.push(SHIN_ALIASES[want[1]]);
        var files = new Folder(onThisPC(SHIN_DESIGNS)).getFiles('*.psd');
        var best = null, bestNumbered = false;
        for (var i = 0; i < files.length; i++) {
            var stem = decodeURI(files[i].name).replace(/\.psd$/i, '');
            var numbered = /^\d+\s/.test(stem);
            var key = norm(stem.replace(/^\d+\s+/, ''));
            var hit = false;
            for (var w = 0; w < want.length; w++) if (want[w] && key === want[w]) hit = true;
            if (hit && (!best || (numbered && !bestNumbered))) { best = files[i]; bestNumbered = numbered; }
        }
        return best;
    }

    // A colour layer's name without Photoshop's " copy" / " copy 2" ending:
    // Tramline, Overload, Pivot and Touchline name the left pad's background
    // "BG copy", which once left that pad in the master's colour (4 Nov).
    // "Pattern" and "Pattern 1" are the same layer: the sleeve designs on the
    // website say "Pattern" where some design files say "Pattern 1" (8 Dec).
    function zoneKey(s) {
        var k = norm(String(s).replace(/\s+copy(\s+\d+)?\s*$/i, ''));
        return k === 'pattern1' ? 'pattern' : k;
    }

    // Each website colour onto every visible layer of that name ("BG",
    // "Pattern 2" …). A colour with no layer is left for Nick, and said so.
    function colourZones(doc, order, notes) {
        var layers = visibleLayers(doc);
        var zones = order.zones || [];
        for (var z = 0; z < zones.length; z++) {
            var zone = zones[z];
            var colour = zone.colour;
            if (zone.gradient) {
                notes.push(zone.name + ' was a gradient (' + zone.gradient.from + ' to ' + zone.gradient.to + '); it has been set to the first colour');
                colour = zone.gradient.from;
            }
            if (!colour) continue;
            var hits = 0;
            for (var i = 0; i < layers.length; i++) {
                if (layers[i].typename === 'LayerSet' || zoneKey(layers[i].name) !== zoneKey(zone.name)) continue;
                if (setOverlay(layers[i], hexToRgb(colour))) hits++;
                else notes.push('"' + layers[i].name + '" has no Color Overlay, so it kept its colour');
            }
            if (!hits) notes.push('No "' + zone.name + '" layer in ' + order.design.label + ': set it to ' + colour + ' by hand');
        }
    }

    // Sleeves only: a pattern layer the sleeve page has no colour for isn't on
    // the sleeve, so it is hidden rather than printed in the file's own colour
    // (Ice's fade is on the shin pads but not the sleeves; Nick, 8 Dec 2026).
    function hideUnusedPatterns(doc, order, notes) {
        var used = {}, zones = order.zones || [];
        for (var z = 0; z < zones.length; z++) used[zoneKey(zones[z].name)] = true;
        var layers = visibleLayers(doc), hidden = [], seen = {};
        for (var i = 0; i < layers.length; i++) {
            var l = layers[i];
            if (l.typename === 'LayerSet') continue;
            var k = zoneKey(l.name);
            if (k.indexOf('pattern') !== 0 || used[k]) continue;
            l.visible = false;
            if (!seen[k]) { seen[k] = true; hidden.push('"' + l.name + '"'); }
        }
        if (hidden.length) notes.push('Hidden ' + hidden.join(', ') + ': the sleeve page has no colour for ' + (hidden.length > 1 ? 'them' : 'it'));
    }
    // Every layer and group that shows (not inside a hidden group), top first.
    function visibleLayers(parent) {
        var out = [];
        for (var i = 0; i < parent.layers.length; i++) {
            var l = parent.layers[i];
            if (!l.visible) continue;
            out.push(l);
            if (l.typename === 'LayerSet') out = out.concat(visibleLayers(l));
        }
        return out;
    }
    function findNamed(parent, name) {
        for (var i = 0; i < parent.layers.length; i++) {
            var l = parent.layers[i];
            if (l.typename === 'LayerSet') {
                var inner = findNamed(l, name);
                if (inner) return inner;
            } else if (norm(l.name) === norm(name)) {
                return l;
            }
        }
        return null;
    }

    // The design file's examples, by pad: text that is only digits is a
    // number, other text a name, and a badge-sized picture near the top of a
    // pad a badge. Listed bottom first, so copies stack the same way.
    function findPadTemplates(doc) {
        var t = { names: { L: [], R: [] }, numbers: { L: [], R: [] }, badges: { L: [], R: [] } };
        var mid = doc.width.as('px') / 2;
        var layers = visibleLayers(doc).reverse();
        for (var i = 0; i < layers.length; i++) {
            var l = layers[i];
            if (l.typename === 'LayerSet') continue;
            var b = pxBounds(l.bounds);
            var side = (b[0] + b[2]) / 2 < mid ? 'L' : 'R';
            if (l.kind === LayerKind.TEXT) {
                var words = trim(l.textItem.contents);
                if (!words) continue;
                (/^\d+$/.test(words) ? t.numbers : t.names)[side].push(l);
                continue;
            }
            var n = norm(l.name);
            if (n === 'bg' || n.indexOf('pattern') === 0 || n === 'design' || n === 'background') continue;
            var w = b[2] - b[0], h = b[3] - b[1];
            if (w > 450 && w < 1250 && h > 450 && h < 1350 && b[1] < 900) t.badges[side].push(l);
        }
        return t;
    }

    // Each pad's box from its group's mask; the usual boxes if they can't be read.
    function padBoxes(doc) {
        var found = [];
        var sets = visibleLayers(doc);
        for (var i = 0; i < sets.length; i++) {
            var g = sets[i];
            if (g.typename !== 'LayerSet' || !holdsColour(g)) continue;
            var b = maskBounds(doc, g);
            if (!b) continue;
            var w = b[2] - b[0], h = b[3] - b[1];
            if (w > 1200 && w < 2100 && h > 1800) found.push({ x0: b[0], y0: b[1], w: w, h: h });
        }
        if (found.length < 2) return PAD_DEFAULT;
        found.sort(function (a, b) { return a.x0 - b.x0; });
        return { L: found[0], R: found[found.length - 1] };
    }
    function holdsColour(set) {
        for (var i = 0; i < set.layers.length; i++) {
            var l = set.layers[i];
            var n = norm(l.name);
            if (n === 'bg' || n.indexOf('pattern') === 0) return true;
            if (l.typename === 'LayerSet' && holdsColour(l)) return true;
        }
        return false;
    }
    function maskBounds(doc, set) {
        try {
            doc.activeLayer = set;
            var d = new ActionDescriptor();
            var sel = new ActionReference();
            sel.putProperty(cTID('Chnl'), cTID('fsel'));
            d.putReference(cTID('null'), sel);
            var mask = new ActionReference();
            mask.putEnumerated(cTID('Chnl'), cTID('Chnl'), cTID('Msk '));
            d.putReference(cTID('T   '), mask);
            executeAction(cTID('setd'), d, DialogModes.NO);
            var b = doc.selection.bounds;
            doc.selection.deselect();
            return [b[0].as('px'), b[1].as('px'), b[2].as('px'), b[3].as('px')];
        } catch (e) {
            try { doc.selection.deselect(); } catch (e2) {}
            return null;
        }
    }

    // A name or number on one pad: a copy of each example layer (fill and
    // outline stack the same way), or plain text if the file has none.
    function padText(doc, examples, t, box, res, notes) {
        if (!t || !box) return;
        var x = box.x0 + t.fx * box.w, y = box.y0 + t.fy * box.h, px = t.s * box.w;
        if (!examples.length) {
            makeTextAt(doc, null, t, x, y, px, res, notes, null, null);
            return;
        }
        for (var i = 0; i < examples.length; i++) {
            makeTextAt(examples[i].parent, examples[i], t, x, y, px, res, notes, null, examples[i]);
        }
    }
    // A badge on one pad, where the example badge sits in the layer order.
    function padBadge(doc, examples, b, box, files, notes, word) {
        if (!b || !box || !files[b.image]) return;
        var anchor = examples.length ? examples[examples.length - 1] : doc.layers[0];
        var wasVisible = anchor.visible;
        doc.activeLayer = anchor;
        var layer = placeFile(files[b.image]);
        anchor.visible = wasVisible;
        layer.name = 'Badge ' + word;
        if (isBlank(layer)) throw new Error('the picture placed as an empty layer');
        var bounds = pxBounds(layer.bounds);
        var want = b.s * box.w;
        if (want > 0) {
            var pct = want / Math.max(bounds[2] - bounds[0], bounds[3] - bounds[1]) * 100;
            layer.resize(pct, pct, AnchorPosition.MIDDLECENTER);
        }
        moveCentre(layer, box.x0 + b.fx * box.w, box.y0 + b.fy * box.h);
        if (b.rotation) layer.rotate(b.rotation, AnchorPosition.MIDDLECENTER);
    }
    // A file name not yet used in the folder.
    function freeFile(folder, stem) {
        var f = new File(folder.fsName + '/' + stem + '.psd');
        for (var n = 2; f.exists; n++) f = new File(folder.fsName + '/' + stem + ' (' + n + ').psd');
        return f;
    }

    // One order, or a Bulk actions file of many.
    function readOrderFile(file) {
        file.encoding = 'UTF-8';
        if (!file.open('r')) throw new Error('Cannot open the file');
        var text = file.read();
        file.close();
        var data;
        try { data = eval('(' + text + ')'); } catch (e) { throw new Error('The file is damaged'); }
        // Boot stickers are built in Illustrator (8 Dec 2026).
        if (data && /^bespoke-illustrator/.test(data.format)) {
            throw new Error('This is a boot sticker file for Illustrator: run BEspoke Boot Stickers in Illustrator');
        }
        if (!data || (data.format !== 'bespoke-photoshop-1' && data.format !== 'bespoke-photoshop-batch-1')) {
            throw new Error('This is not a BEspoke order file');
        }
        return data;
    }

    function safeName(s) {
        return trim(String(s).replace(/[\\\/:*?"<>|]/g, ' ').replace(/\s+/g, ' '));
    }
    function psdStem(order) {
        if (order.kind === 'shinpads') return safeName(order.order + ' ' + order.design.label + ' shin pads ' + SHIN_SIZE_NAMES[order.size]);
        if (order.kind === 'sleeves') return safeName(order.order + ' ' + order.design.label + ' sleeves ' + order.size);
        if (order.kind === 'gripsocks') {
            var words = [], sizes = gripSizes(order);
            for (var s = 0; s < sizes.length; s++) words.push(GRIP_SIZE_WORDS[sizes[s]]);
            return safeName(order.order + ' grip socks ' + (words.join(' + ') || order.size));
        }
        return safeName(order.order + ' ' + order.design.label + ' ' + order.size_cm + 'cm ' + order.thickness + 'cm band' + (order.inside ? ' double-sided' : ''));
    }
    function sizeText(order) {
        if (order.kind === 'gripsocks') return gripSizes(order).join(' + ') || String(order.size);
        return order.kind === 'shinpads' || order.kind === 'sleeves' ? String(order.size) : order.size_cm + 'cm';
    }
    // The sizes in a grip sock order (all its lines), smallest first.
    function gripSizes(order) {
        var lines = order.lines || [order], out = [], keys = ['S', 'M', 'L', 'XL'];
        for (var k = 0; k < keys.length; k++) {
            for (var i = 0; i < lines.length; i++) {
                if (lines[i].size === keys[k]) { out.push(keys[k]); break; }
            }
        }
        return out;
    }
    // <folder>/<order> <design> <size>cm <thickness>cm band.psd, never over an existing file
    function outputFile(order, folder) {
        var stem = psdStem(order);
        var f = new File(folder.fsName + '/' + stem + '.psd');
        for (var n = 2; f.exists; n++) f = new File(folder.fsName + '/' + stem + ' (' + n + ').psd');
        return f;
    }

    // The club's folder in the Orders folder. The club name typed at checkout
    // often has more on it than Nick's folder ("Ardrossan Winton Rovers 2019"
    // for "Ardrossan Winton Rovers"), so a folder whose name the club starts
    // with (or that starts with the club) counts, the longest such one first.
    // No match: a new folder named as the customer typed it.
    function clubFolder(root, club, notes) {
        var name = safeName(club) || 'No club';
        var want = norm(name);
        var best = null, bestLen = 0;
        var all = root.getFiles();
        for (var i = 0; i < all.length; i++) {
            if (!(all[i] instanceof Folder)) continue;
            var n = norm(decodeURI(all[i].name));
            if (n === want) { best = all[i]; break; }
            if (n.length >= 5 && (want.indexOf(n) === 0 || n.indexOf(want) === 0) && n.length > bestLen) {
                best = all[i]; bestLen = n.length;
            }
        }
        if (best) {
            notes.push('Filed in "' + decodeURI(best.name) + '"');
            return best;
        }
        var made = new Folder(root.fsName + '/' + name);
        made.create();
        notes.push('Filed in a NEW folder "' + name + '": no club folder matched');
        return made;
    }

    // Is this folder inside the product's orders folder: a club folder, or
    // one inside it? Paths are compared from the BEspoke folder down, so the
    // NAS, the N: drive and Synology Drive all count as the same place. If
    // there is no orders folder to compare with, the file stays where it is.
    function inClubFolder(dir, kind) {
        var root;
        try { root = ordersRootFor(kind); } catch (e) { return true; }
        var d = fromBespoke(dir.fsName), r = fromBespoke(root.fsName);
        return d.length > r.length + 1 && d.indexOf(r + '/') === 0;
    }
    function fromBespoke(path) {
        var s = String(path).replace(/\\/g, '/').replace(/\/+$/, '').toLowerCase();
        var i = s.indexOf('/bespoke/');
        return i < 0 ? s : s.slice(i + 9);
    }

    function writeText(file, text) {
        file.encoding = 'UTF-8';
        if (!file.open('w')) throw new Error('Cannot write ' + decodeURI(file.name));
        file.write(text);
        file.close();
    }
    // ExtendScript has no JSON, so a small one for the order files it saves.
    function toJson(v) {
        if (v === null || v === undefined) return 'null';
        if (typeof v === 'number' || typeof v === 'boolean') return String(v);
        if (typeof v === 'string') {
            return '"' + v.replace(/[\\"]/g, '\\$&').replace(/\n/g, '\\n').replace(/\r/g, '\\r').replace(/\t/g, '\\t') + '"';
        }
        var parts = [];
        if (v instanceof Array) {
            for (var i = 0; i < v.length; i++) parts.push(toJson(v[i]));
            return '[' + parts.join(',') + ']';
        }
        for (var k in v) if (v.hasOwnProperty(k)) parts.push(toJson(k) + ':' + toJson(v[k]));
        return '{' + parts.join(',') + '}';
    }

    // ── Finding things in the master ─────────────────────────────────────────
    // The band group is the one whose children are mostly design groups.
    function findBandGroup(parent) {
        for (var i = 0; i < parent.layerSets.length; i++) {
            var g = parent.layerSets[i];
            if (g.layerSets.length > 10) return g;
            var deeper = findBandGroup(g);
            if (deeper) return deeper;
        }
        return null;
    }
    function findTiers(doc) {
        var names = ['TIER ONE', 'TIER TWO', 'TIER THREE'];
        var out = [];
        for (var n = 0; n < names.length; n++) {
            for (var i = 0; i < doc.layerSets.length; i++) {
                if (norm(doc.layerSets[i].name) === norm(names[n])) { out.push(doc.layerSets[i]); break; }
            }
        }
        return out;
    }
    // A row's band area: the bounds of its size markers (the 16/20/24 smart objects)
    function rowBox(tier, doc) {
        for (var i = 0; i < tier.artLayers.length; i++) {
            var l = tier.artLayers[i];
            if (l.kind === LayerKind.SMARTOBJECT) {
                var b = l.bounds;
                return { top: b[1].as('px'), height: b[3].as('px') - b[1].as('px') };
            }
        }
        throw new Error('Cannot find the 16/20/24 markers in ' + tier.name);
    }
    function findChild(parent, name, kind) {
        for (var i = 0; i < parent.artLayers.length; i++) {
            var l = parent.artLayers[i];
            if (zoneKey(l.name) === zoneKey(name) && (kind !== 'text' || l.kind === LayerKind.TEXT)) return l;
        }
        return null;
    }

    // ── Design and colours ────────────────────────────────────────────────────
    function showDesign(band, order, notes) {
        var want = [norm(order.design.label), norm(order.design.slug)];
        if (ALIASES[want[0]]) want.push(ALIASES[want[0]]);
        if (ALIASES[want[1]]) want.push(ALIASES[want[1]]);
        var found = null;
        var others = [];
        for (var i = 0; i < band.layerSets.length; i++) {
            var g = band.layerSets[i];
            var n = zoneKey(g.name);
            var hit = false;
            for (var w = 0; w < want.length; w++) if (want[w] && n === want[w]) hit = true;
            if (hit && !found) found = g;
            else others.push(g);
            g.visible = false;
        }
        if (!found) {
            // Leave them all in, so the right one can be switched on by hand.
            notes.push('Design "' + order.design.label + '" is not in this master, so no design is showing');
            return null;
        }
        found.visible = true;
        // The order's file only needs its own design (Nick, 3 Nov 2026).
        for (var o = 0; o < others.length; o++) others[o].remove();
        return found;
    }
    function colourDesign(group, order, notes) {
        var bg = order.colours.background, pat = order.colours.pattern;
        // A gradient is built as the band showed it, top to bottom (order
        // 7799 got its first colour only, darker than anything on the band).
        var fit = order.colours.gradient_fit;
        var bgGrad = order.colours.background_gradient, patGrad = order.colours.pattern_gradient;
        if (!(bgGrad && bgGrad.from && bgGrad.to)) bgGrad = null;
        if (!(patGrad && patGrad.from && patGrad.to)) patGrad = null;
        var said = {};
        var layers = allLayers(group);
        // The band's top and bottom: the BG layer. A fade is placed on each
        // layer by where that layer sits in the band.
        var band = null;
        for (var b = 0; b < layers.length && !band; b++) {
            if (layers[b].visible && zoneKey(layers[b].name) === 'bg') band = topBottom(layers[b]);
        }
        for (var i = 0; i < layers.length; i++) {
            var l = layers[i];
            var n = zoneKey(l.name);
            var isBg = n === 'bg', isPat = n.indexOf('pattern') >= 0;
            var colour = isBg ? bg : (isPat ? pat : '');
            var grad = isBg ? bgGrad : (isPat ? patGrad : null);
            var what = isBg ? 'background' : 'pattern';
            if (!l.visible || (!colour && !grad)) continue;
            if (grad) {
                var tb = topBottom(l), r0 = 0, r1 = 1;
                if (band && tb && band.bottom > band.top) {
                    r0 = Math.max(0, Math.min(1, (tb.top - band.top) / (band.bottom - band.top)));
                    r1 = Math.max(0, Math.min(1, (tb.bottom - band.top) / (band.bottom - band.top)));
                }
                var top = fadeAt(grad, fit, r0), bottom = fadeAt(grad, fit, r1);
                if (setGradientOverlay(l, hexToRgb(top), hexToRgb(bottom))) {
                    if (!said[what]) {
                        var bandTop = fadeAt(grad, fit, 0), bandBottom = fadeAt(grad, fit, 1);
                        notes.push('The ' + what + ' is a gradient: ' + bandTop + ' at the top of the band to ' + bandBottom + ' at the bottom' +
                            (fit === 'shape' ? '' : ', as the band showed it (the customer picked ' + grad.from + ' to ' + grad.to + ')'));
                    }
                    said[what] = true;
                    continue;
                }
                notes.push('"' + l.name + '" in ' + group.name + ': the gradient could not be made, so it is ' + top +
                    '. Make it ' + top + ' at the top to ' + bottom + ' at the bottom by hand');
                colour = top;
            }
            if (!setOverlay(l, hexToRgb(colour))) notes.push('"' + l.name + '" in ' + group.name + ' has no Color Overlay, so it kept its colour');
        }
    }
    // The colour a website gradient showed r of the way down the band (0 top,
    // 1 bottom). From plugin 1.5.14 the website runs it down the band itself
    // (the order says gradient_fit "shape"); older orders ran it down the whole
    // picture, so the band showed only part of it (BAND_TOP).
    function fadeAt(g, fit, r) {
        var t = fit === 'shape' ? r : BAND_TOP + r * (BAND_BOTTOM - BAND_TOP);
        return mixHex(g.from, g.to, t);
    }
    // A layer's top and bottom on the sheet, in pixels.
    function topBottom(layer) {
        try {
            var bb = layer.bounds;
            var t = bb[1].as('px'), btm = bb[3].as('px');
            return btm > t ? { top: t, bottom: btm } : null;
        } catch (e) {
            return null;
        }
    }
    function mixHex(a, b, t) {
        var x = hexToRgb(a), y = hexToRgb(b), out = '#';
        for (var i = 0; i < 3; i++) {
            var v = Math.round(x[i] + (y[i] - x[i]) * t);
            out += (v < 16 ? '0' : '') + v.toString(16);
        }
        return out;
    }
    function allLayers(set) {
        var out = [];
        for (var i = 0; i < set.layers.length; i++) {
            var l = set.layers[i];
            if (l.typename === 'LayerSet') out = out.concat(allLayers(l));
            else out.push(l);
        }
        return out;
    }
    function hexToRgb(hex) {
        hex = String(hex).replace('#', '');
        if (hex.length === 3) hex = hex.charAt(0) + hex.charAt(0) + hex.charAt(1) + hex.charAt(1) + hex.charAt(2) + hex.charAt(2);
        return [parseInt(hex.slice(0, 2), 16), parseInt(hex.slice(2, 4), 16), parseInt(hex.slice(4, 6), 16)];
    }
    // Give the layer a Gradient Overlay running from top (rgb) to bottom (rgb),
    // across the layer's own bounds, keeping its other effects. Its Color
    // Overlay is switched off, as it would sit on top and hide the gradient.
    function setGradientOverlay(layer, top, bottom) {
        var wasVisible = layer.visible;
        app.activeDocument.activeLayer = layer;
        layer.visible = wasVisible;
        var ref = new ActionReference();
        ref.putEnumerated(cTID('Lyr '), cTID('Ordn'), cTID('Trgt'));
        var desc = executeActionGet(ref);
        var fx;
        if (desc.hasKey(sTID('layerEffects'))) {
            fx = desc.getObjectValue(sTID('layerEffects'));
        } else {
            fx = new ActionDescriptor();
            fx.putUnitDouble(cTID('Scl '), cTID('#Prc'), 100);
        }
        var multi = fx.hasKey(sTID('solidFillMulti')) || fx.hasKey(sTID('gradientFillMulti'));
        if (fx.hasKey(sTID('solidFillMulti'))) {
            var list = fx.getList(sTID('solidFillMulti'));
            var fresh = new ActionList();
            for (var i = 0; i < list.count; i++) {
                var one = list.getObjectValue(i);
                one.putBoolean(sTID('enabled'), false);
                fresh.putObject(sTID('solidFill'), one);
            }
            fx.putList(sTID('solidFillMulti'), fresh);
        } else if (fx.hasKey(sTID('solidFill'))) {
            var so = fx.getObjectValue(sTID('solidFill'));
            so.putBoolean(sTID('enabled'), false);
            fx.putObject(sTID('solidFill'), sTID('solidFill'), so);
        }
        var gf = gradientFill(top, bottom);
        if (multi) {
            var gl = new ActionList();
            gl.putObject(sTID('gradientFill'), gf);
            fx.putList(sTID('gradientFillMulti'), gl);
        } else {
            fx.putObject(sTID('gradientFill'), sTID('gradientFill'), gf);
        }
        var set = new ActionDescriptor();
        var target = new ActionReference();
        target.putProperty(cTID('Prpr'), cTID('Lefx'));
        target.putEnumerated(cTID('Lyr '), cTID('Ordn'), cTID('Trgt'));
        set.putReference(cTID('null'), target);
        set.putObject(cTID('T   '), cTID('Lefx'), fx);
        try {
            executeAction(cTID('setd'), set, DialogModes.NO);
        } catch (e) {
            return false;
        }
        return true;
    }
    // A Gradient Overlay: two colour stops, solid all the way, pointing down
    // (-90°), so the first stop is at the top of the layer.
    function gradientFill(top, bottom) {
        var g = new ActionDescriptor();
        g.putString(cTID('Nm  '), 'BEspoke order');
        g.putEnumerated(cTID('GrdF'), cTID('GrdF'), cTID('CstS'));
        g.putDouble(cTID('Intr'), 4096);
        var cols = new ActionList();
        cols.putObject(cTID('Clrt'), colourStop(top, 0));
        cols.putObject(cTID('Clrt'), colourStop(bottom, 4096));
        g.putList(cTID('Clrs'), cols);
        var trans = new ActionList();
        trans.putObject(cTID('TrnS'), opacityStop(0));
        trans.putObject(cTID('TrnS'), opacityStop(4096));
        g.putList(cTID('Trns'), trans);
        var gf = new ActionDescriptor();
        gf.putBoolean(cTID('enab'), true);
        gf.putBoolean(sTID('present'), true);
        gf.putBoolean(sTID('showInDialog'), true);
        gf.putEnumerated(cTID('Md  '), cTID('BlnM'), cTID('Nrml'));
        gf.putUnitDouble(cTID('Opct'), cTID('#Prc'), 100);
        gf.putObject(cTID('Grad'), cTID('Grdn'), g);
        gf.putUnitDouble(cTID('Angl'), cTID('#Ang'), -90);
        gf.putEnumerated(cTID('Type'), cTID('GrdT'), cTID('Lnr '));
        gf.putBoolean(cTID('Rvrs'), false);
        gf.putBoolean(cTID('Dthr'), false);
        gf.putBoolean(cTID('Algn'), true);
        gf.putUnitDouble(cTID('Scl '), cTID('#Prc'), 100);
        var off = new ActionDescriptor();
        off.putUnitDouble(cTID('Hrzn'), cTID('#Prc'), 0);
        off.putUnitDouble(cTID('Vrtc'), cTID('#Prc'), 0);
        gf.putObject(cTID('Ofst'), cTID('Pnt '), off);
        return gf;
    }
    function colourStop(rgb, at) {
        var c = new ActionDescriptor();
        c.putDouble(cTID('Rd  '), rgb[0]);
        c.putDouble(cTID('Grn '), rgb[1]);
        c.putDouble(cTID('Bl  '), rgb[2]);
        var s = new ActionDescriptor();
        s.putObject(cTID('Clr '), cTID('RGBC'), c);
        s.putEnumerated(cTID('Type'), cTID('Clry'), cTID('UsrS'));
        s.putInteger(cTID('Lctn'), at);
        s.putInteger(cTID('Mdpn'), 50);
        return s;
    }
    function opacityStop(at) {
        var s = new ActionDescriptor();
        s.putUnitDouble(cTID('Opct'), cTID('#Prc'), 100);
        s.putInteger(cTID('Lctn'), at);
        s.putInteger(cTID('Mdpn'), 50);
        return s;
    }
    // Change the colour of the layer's Color Overlay, keeping its other effects.
    function setOverlay(layer, rgb) {
        var wasVisible = layer.visible;
        app.activeDocument.activeLayer = layer;
        layer.visible = wasVisible;
        var ref = new ActionReference();
        ref.putEnumerated(cTID('Lyr '), cTID('Ordn'), cTID('Trgt'));
        var desc = executeActionGet(ref);
        if (!desc.hasKey(sTID('layerEffects'))) return false;
        var fx = desc.getObjectValue(sTID('layerEffects'));
        var col = new ActionDescriptor();
        col.putDouble(cTID('Rd  '), rgb[0]);
        col.putDouble(cTID('Grn '), rgb[1]);
        col.putDouble(cTID('Bl  '), rgb[2]);
        var done = false;
        if (fx.hasKey(sTID('solidFillMulti'))) {
            var list = fx.getList(sTID('solidFillMulti'));
            var fresh = new ActionList();
            for (var i = 0; i < list.count; i++) {
                var one = list.getObjectValue(i);
                if (!done && one.getBoolean(sTID('enabled'))) { one.putObject(sTID('color'), sTID('RGBColor'), col); done = true; }
                fresh.putObject(sTID('solidFill'), one);
            }
            fx.putList(sTID('solidFillMulti'), fresh);
        } else if (fx.hasKey(sTID('solidFill'))) {
            var so = fx.getObjectValue(sTID('solidFill'));
            if (so.getBoolean(sTID('enabled'))) {
                so.putObject(sTID('color'), sTID('RGBColor'), col);
                fx.putObject(sTID('solidFill'), sTID('solidFill'), so);
                done = true;
            }
        }
        if (!done) return false;
        var set = new ActionDescriptor();
        var target = new ActionReference();
        target.putProperty(cTID('Prpr'), cTID('Lefx'));
        target.putEnumerated(cTID('Lyr '), cTID('Ordn'), cTID('Trgt'));
        set.putReference(cTID('null'), target);
        set.putObject(cTID('T   '), cTID('Lefx'), fx);
        executeAction(cTID('setd'), set, DialogModes.NO);
        return true;
    }

    // ── Size markers: 16/20/24 are smart objects, 28/32/36 are text ─────────
    function showSize(tier, size, notes) {
        var hit = false;
        for (var i = 0; i < tier.artLayers.length; i++) {
            var l = tier.artLayers[i];
            var on = trim(l.name) === String(size);
            l.visible = on;
            if (on) hit = true;
        }
        if (!hit) notes.push('No ' + size + 'cm marker in ' + tier.name);
    }

    // ── Text ────────────────────────────────────────────────────────────────
    // One piece of text as a new point-text layer at the top of the band
    // group, centred on its spot. Placed by its baseline first, which needs
    // no measuring; then, if Photoshop can measure it, centred exactly.
    // fit (main text only): { height, width } in px — scale the text so its
    // letters stand that tall, but no wider than width.
    function makeText(band, style, t, geo, notes, fit) {
        var px = t.s > 0 ? t.s * geo.height : geo.height / 2;
        return makeTextAt(band, style, t, geo.cx + t.fx * geo.half, geo.cy + t.fy * geo.height, px, geo.res, notes, fit, null);
    }
    // The same, centred on (x, y) at px pixels tall-ish, in any group; with
    // `above`, the new layer goes straight above that one.
    function makeTextAt(parent, style, t, x, y, px, res, notes, fit, above) {
        var layer = parent.artLayers.add();
        if (above) layer.move(above, ElementPlacement.PLACEBEFORE);
        layer.kind = LayerKind.TEXT;
        layer.name = t.text;
        var ti = layer.textItem;
        ti.kind = TextType.POINTTEXT;
        ti.contents = t.text;
        ti.justification = Justification.CENTER;
        var font = findFont(t.font);
        var fallback = style ? style.textItem.font : '';
        if (font) ti.font = font;
        else {
            if (fallback) ti.font = fallback;
            if (t.font) notes.push('Font "' + t.font + '" is not installed, so "' + t.text + '" uses the master\'s font');
        }
        ti.size = new UnitValue(px * 72 / res, 'pt');
        // Capitals sit about 0.7 of the size tall, so the baseline is ~0.35 below the middle.
        ti.position = [new UnitValue(x, 'px'), new UnitValue(y + px * 0.35, 'px')];
        if (fit && fit.height > 0 && !isBlank(layer)) {
            var nb = layer.boundsNoEffects || layer.bounds;
            var h = nb[3].as('px') - nb[1].as('px'), w = nb[2].as('px') - nb[0].as('px');
            if (h > 0 && w > 0) {
                var ratio = fit.height / h;
                if (fit.width > 0 && w * ratio > fit.width) ratio = fit.width / w;
                px = px * ratio;
                ti.size = new UnitValue(px * 72 / res, 'pt');
            }
        }
        if (style) copyStyle(style, layer);
        if (t.colour && !setOverlay(layer, hexToRgb(t.colour))) {
            var c = new SolidColor();
            var rgb = hexToRgb(t.colour);
            c.rgb.red = rgb[0]; c.rgb.green = rgb[1]; c.rgb.blue = rgb[2];
            ti.color = c;
        }
        if (!isBlank(layer)) moveCentre(layer, x, y);
        else notes.push('Photoshop could not measure "' + t.text + '", so it is placed by its baseline: check it sits in the middle');
        if (t.rotation) layer.rotate(t.rotation, AnchorPosition.MIDDLECENTER);
        return layer;
    }
    // The master "C"'s layer style (fill and strokes) onto a new text layer.
    function copyStyle(from, to) {
        var doc = app.activeDocument;
        var wasVisible = from.visible;
        try {
            doc.activeLayer = from;
            from.visible = wasVisible;
            executeAction(sTID('copyEffects'), undefined, DialogModes.NO);
            doc.activeLayer = to;
            executeAction(sTID('pasteEffects'), undefined, DialogModes.NO);
            return true;
        } catch (e) {
            doc.activeLayer = to;
            return false;
        }
    }
    function findFont(label) {
        // A web font list ('"Arial Black", Arial, sans-serif') means its first font.
        label = String(label || '').split(',')[0];
        var want = norm(label);
        if (!want) return '';
        if (fontCache[want] !== undefined) return fontCache[want];
        var exact = [want];
        if (FONT_ALIASES[want]) exact.unshift(FONT_ALIASES[want]);
        var best = pickFont(function (n) {
            for (var e = 0; e < exact.length; e++) if (n === exact[e]) return true;
            return false;
        });
        // A font added later under a shorter name ("Jersey" for "Jersey M54").
        if (!best) best = pickFont(function (n) { return n.indexOf(want) === 0; });
        fontCache[want] = best;
        return best;
    }
    // The matching font with the shortest family name, its Regular style if it has one.
    function pickFont(test) {
        var best = '', bestLen = 1e9, bestRegular = false;
        for (var i = 0; i < app.fonts.length; i++) {
            var f = app.fonts[i];
            var fam = norm(f.family);
            if (!(test(fam) || test(norm(f.name)) || test(norm(f.postScriptName)))) continue;
            var regular = /regular/i.test(f.style);
            if (fam.length < bestLen || (fam.length === bestLen && regular && !bestRegular)) {
                best = f.postScriptName; bestLen = fam.length; bestRegular = regular;
            }
        }
        return best;
    }

    // ── Badges ──────────────────────────────────────────────────────────────
    // Each badge picture saved in the club folder ("7732 badge.png"), where
    // Nick keeps them; returns { club: File, second: File }.
    function badgeFiles(order, folder, notes) {
        var files = {};
        for (var key in order.images) {
            if (!order.images.hasOwnProperty(key)) continue;
            var img = order.images[key];
            if (!img.data) { notes.push('The ' + (key === 'club' ? 'club badge' : 'second badge') + ' picture could not be read from the website'); continue; }
            var ext = (String(img.filename).match(/\.[a-z0-9]+$/i) || ['.png'])[0];
            var what = key === 'club' ? ' badge' : ' second badge';
            var side = order.side === 'inside' ? ' inside' : '';
            if (side) {
                // The same picture as one on the outside: use that file's name.
                var outs = order.outsideImages || {};
                for (var ok in outs) {
                    if (outs.hasOwnProperty(ok) && outs[ok] && outs[ok].data === img.data) {
                        side = '';
                        what = ok === 'club' ? ' badge' : ' second badge';
                        ext = (String(outs[ok].filename).match(/\.[a-z0-9]+$/i) || ['.png'])[0];
                    }
                }
            }
            var label = order.design && order.design.label ? ' ' + order.design.label : '';
            var bytes = base64Decode(img.data);
            var f = badgeFile(folder, [order.order + side + what, order.order + label + side + what], ext, bytes);
            if (!f) {
                f = new File(Folder.temp + '/bespoke-badge-' + order.order + '-' + (order.side || '') + key + ext);
                f.encoding = 'BINARY';
                f.open('w');
                f.write(bytes);
                f.close();
            }
            files[key] = f;
        }
        return files;
    }
    // The first of the names that is free (the picture is saved there) or
    // already holds this same picture. An order with two armbands for two
    // clubs had both built with the first club's badge, because the second
    // found "7906 badge.png" there and used it (Nick, 18 Nov 2026): a
    // different picture now goes to "7906 Strike badge.png", then
    // "7906 Strike badge 2.png" … Null if the folder can't be written to.
    function badgeFile(folder, stems, ext, bytes) {
        for (var n = 0; n < stems.length + 20; n++) {
            var stem = n < stems.length ? stems[n] : stems[stems.length - 1] + ' ' + (n - stems.length + 2);
            var f = new File(folder.fsName + '/' + safeName(stem) + ext);
            if (f.exists) {
                if (sameBytes(f, bytes)) return f;
                continue;
            }
            f.encoding = 'BINARY';
            if (!f.open('w')) return null;
            f.write(bytes);
            f.close();
            return f;
        }
        return null;
    }
    function sameBytes(f, bytes) {
        if (f.length !== bytes.length) return false;
        f.encoding = 'BINARY';
        if (!f.open('r')) return false;
        var s = f.read();
        f.close();
        return s === bytes;
    }
    // Returns the badge layers it placed.
    function placeBadges(doc, band, group, order, geo, notes, step, folder) {
        var badges = order.badges || [];
        var placed = [];
        var files = badgeFiles(order, folder, notes);
        for (var i = 0; i < badges.length; i++) {
            (function (b) {
                if (!files[b.image]) return;
                var label = b.spot === 'badgeL' ? 'Badge left' : 'Badge right';
                step('The ' + label.toLowerCase(), function () {
                    // Placed layers land above the selected one: the design group, so
                    // badges sit inside the band group, over the design, under the "C".
                    // Choosing a hidden layer switches it on in Photoshop, which once
                    // showed the master's Zig Zag under the inside (4 Nov 2026).
                    var under = group || band.layers[band.layers.length - 1];
                    var wasVisible = under.visible;
                    doc.activeLayer = under;
                    under.visible = wasVisible;
                    var layer = placeFile(files[b.image]);
                    layer.name = label + (b.image === 'second' ? ' (second picture)' : '');
                    if (isBlank(layer)) throw new Error('the picture placed as an empty layer');
                    var bounds = layer.bounds;
                    var w = bounds[2].as('px') - bounds[0].as('px');
                    var h = bounds[3].as('px') - bounds[1].as('px');
                    var want = b.s * geo.height;
                    if (want > 0) {
                        var pct = want / Math.max(w, h) * 100;
                        layer.resize(pct, pct, AnchorPosition.MIDDLECENTER);
                    }
                    moveCentre(layer, geo.cx + b.fx * geo.half, geo.cy + b.fy * geo.height);
                    if (b.rotation) layer.rotate(b.rotation, AnchorPosition.MIDDLECENTER);
                    if (Math.abs(b.fx) > 0.97) notes.push(layer.name + ' sits right at the end of the band: check it');
                    placed.push(layer);
                });
            })(badges[i]);
        }
        return placed;
    }
    // A badge that touches the main text moves out to leave a 3mm gap, but
    // no nearer than 3mm to the band's end (Nick, 3 Nov 2026: on short bands
    // the customer's spacing squeezes the badges onto the "C").
    function spaceBadges(layers, text, geo, order, notes) {
        if (!text || !layers.length || isBlank(text)) return;
        var mm = geo.res / 25.4, gap = 3 * mm, edge = 3 * mm;
        var tb = pxBounds(text.bounds);
        var bandL = geo.cx - geo.half + edge, bandR = geo.cx + geo.half - edge;
        for (var i = 0; i < layers.length; i++) {
            var layer = layers[i];
            var b = pxBounds(layer.bounds);
            if (b[3] <= tb[1] || b[1] >= tb[3]) continue;            // above or below the text
            if (b[2] <= tb[0] - gap || b[0] >= tb[2] + gap) continue; // already clear
            var left = (b[0] + b[2]) / 2 < (tb[0] + tb[2]) / 2;
            var dx = left ? (tb[0] - gap) - b[2] : (tb[2] + gap) - b[0];
            if (left) dx = Math.max(dx, Math.min(0, bandL - b[0]));
            else dx = Math.min(dx, Math.max(0, bandR - b[2]));
            if (dx) layer.translate(new UnitValue(dx, 'px'), new UnitValue(0, 'px'));
            var nb = pxBounds(layer.bounds);
            if (left ? nb[2] > tb[0] : nb[0] < tb[2]) {
                notes.push(layer.name + ' still touches the "' + text.name + '": there is no more room on a ' + order.size_cm + 'cm band');
            } else if (dx) {
                notes.push(layer.name + ' moved out ' + Math.round(Math.abs(dx) / mm) + 'mm to clear the "' + text.name + '"');
            }
        }
    }
    function pxBounds(b) {
        return [b[0].as('px'), b[1].as('px'), b[2].as('px'), b[3].as('px')];
    }
    function placeFile(file) {
        var d = new ActionDescriptor();
        d.putPath(cTID('null'), file);
        d.putEnumerated(cTID('FTcs'), cTID('QCSt'), cTID('Qcsa'));
        var o = new ActionDescriptor();
        o.putUnitDouble(cTID('Hrzn'), cTID('#Pxl'), 0);
        o.putUnitDouble(cTID('Vrtc'), cTID('#Pxl'), 0);
        d.putObject(cTID('Ofst'), cTID('Ofst'), o);
        executeAction(cTID('Plc '), d, DialogModes.NO);
        return app.activeDocument.activeLayer;
    }
    function isBlank(layer) {
        var b = layer.bounds;
        return b[2].as('px') - b[0].as('px') <= 0 || b[3].as('px') - b[1].as('px') <= 0;
    }
    function moveCentre(layer, x, y) {
        if (isBlank(layer)) throw new Error('"' + layer.name + '" is blank, so it could not be moved');
        var b = layer.boundsNoEffects || layer.bounds;
        var cx = (b[0].as('px') + b[2].as('px')) / 2;
        var cy = (b[1].as('px') + b[3].as('px')) / 2;
        layer.translate(new UnitValue(x - cx, 'px'), new UnitValue(y - cy, 'px'));
    }
    function base64Decode(s) {
        var chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
        var map = {};
        for (var i = 0; i < 64; i++) map[chars.charAt(i)] = i;
        s = String(s).replace(/[^A-Za-z0-9+\/]/g, '');
        var out = [], chunk = [];
        for (var p = 0; p + 3 < s.length + 3; p += 4) {
            var a = map[s.charAt(p)], b = map[s.charAt(p + 1)], c = map[s.charAt(p + 2)], d = map[s.charAt(p + 3)];
            if (a === undefined || b === undefined) break;
            chunk.push(String.fromCharCode((a << 2) | (b >> 4)));
            if (c !== undefined) chunk.push(String.fromCharCode(((b & 15) << 4) | (c >> 2)));
            if (d !== undefined) chunk.push(String.fromCharCode(((c & 3) << 6) | d));
            if (chunk.length > 8000) { out.push(chunk.join('')); chunk = []; }
        }
        out.push(chunk.join(''));
        return out.join('');
    }
})();
