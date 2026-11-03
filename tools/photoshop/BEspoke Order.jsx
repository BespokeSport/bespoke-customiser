// BEspoke Order — builds an armband print file from a website order.
//
// In WordPress, open the order and click "Download for Photoshop" under the
// armband, saving the file into the club's folder. In Photoshop, run
// File > Scripts > Browse… and pick this script, then pick one or more of
// those order files. For each one the script opens the right master (5cm or
// 8cm), saves it straight away as a new file next to the order file (so the
// master is never touched, and the PSD lands in the club folder Nick already
// made — the club name typed at checkout often differs from his), then:
//   - shows the customer's design and hides the others
//   - sets the BG and Pattern colours (their Color Overlays)
//   - switches on the right size marker in each band row it fills
//   - sets the "C" text: words, font, colour, size, place, angle
//   - places each badge as a smart object where the customer put it
//   - fills a second (or third, on 5cm) row when the order is for more
//     than one band.
// Then it saves, leaves the file open for tidying, and lists anything it
// could not do.
//
// Written for Nick's "5cm Armband V5.psd" and "8cm Armband V5.psd", 3 Nov 2026.
// The order file comes from includes/customiser-photoshop.php.

#target photoshop
app.bringToFront();

(function () {
    var SCRIPT = 'BEspoke Order';
    var SETTINGS = new File(Folder.userData + '/BEspoke Order settings.txt');
    var DEFAULT_MASTERS = '//DS718/nld/BEspoke/BEspokesports Web/BEspoke Customiser';
    var MASTER_NAME = { 5: '5cm Armband V5.psd', 8: '8cm Armband V5.psd' };
    // Website design names that differ from the master's group names.
    var ALIASES = { retro: 'retropompey', side: 'teamside' };
    var A4_CM = 29.7;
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

    // Whichever copy Photoshop starts (one copied into its Scripts folder,
    // say), run the one on the NAS, so an update there always counts.
    var NAS_SCRIPT = new File(DEFAULT_MASTERS + '/BEspoke Order.jsx');
    if (NAS_SCRIPT.exists && !$.global.__bespokeFromNas &&
            new File($.fileName).fsName.toLowerCase() !== NAS_SCRIPT.fsName.toLowerCase()) {
        $.global.__bespokeFromNas = true;
        try { $.evalFile(NAS_SCRIPT); } finally { $.global.__bespokeFromNas = false; }
        return;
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
    var masters = new Folder(settings.masters || DEFAULT_MASTERS);
    if (!new File(masters.fsName + '/' + MASTER_NAME[8]).exists) {
        masters = Folder.selectDialog('Choose the folder with "5cm Armband V5.psd" and "8cm Armband V5.psd"');
        if (!masters) return;
    }
    settings.masters = masters.fsName;
    writeSettings(settings);

    var picked = File.openDialog('Choose the order files to build', 'Order files:*.json', true);
    if (!picked) return;
    if (!(picked instanceof Array)) picked = [picked];

    var report = [];
    var oldRuler = app.preferences.rulerUnits;
    var oldType = app.preferences.typeUnits;
    var oldDialogs = app.displayDialogs;
    app.preferences.rulerUnits = Units.PIXELS;
    // Text sizes are set in points (px × 72 ÷ resolution): a pixel size on a
    // 300 ppi file is not reliably read as pixels.
    app.preferences.typeUnits = TypeUnits.POINTS;
    // Photoshop's own error boxes would stop the run; the report says instead.
    app.displayDialogs = DialogModes.NO;
    try {
        for (var i = 0; i < picked.length; i++) {
            var notes = [];
            var saved = '';
            try {
                saved = build(picked[i], notes);
            } catch (e) {
                notes.push('Stopped: ' + e.message + (e.line ? ' (script line ' + e.line + ')' : ''));
            }
            report.push(decodeURI(picked[i].name) + (saved ? '\n  Saved as ' + saved : '') +
                (notes.length ? '\n  - ' + notes.join('\n  - ') : '\n  All done.'));
        }
    } finally {
        app.preferences.rulerUnits = oldRuler;
        app.preferences.typeUnits = oldType;
        app.displayDialogs = oldDialogs;
    }
    alert(SCRIPT + '\n\n' + report.join('\n\n'));

    // ── One order file ────────────────────────────────────────────────────────
    function build(file, notes) {
        var order = readOrder(file);
        var thick = order.thickness === 8 ? 8 : 5;
        var master = new File(masters.fsName + '/' + MASTER_NAME[thick]);
        if (!master.exists) throw new Error('Cannot find ' + MASTER_NAME[thick]);

        var doc = app.open(master);
        var out = outputFile(order, file.parent);
        doc.saveAs(out, new PhotoshopSaveOptions(), false, Extension.LOWERCASE);

        var band = findBandGroup(doc);
        if (!band) throw new Error('Cannot find the band group (the one holding the designs)');
        var tiers = findTiers(doc);
        if (!tiers.length) throw new Error('Cannot find the TIER ONE / TIER TWO groups');

        var row = rowBox(tiers[0], doc);
        var bandLen = Math.min(order.size_cm || A4_CM, A4_CM) / 2.54 * doc.resolution;
        var geo = { cx: doc.width.as('px') / 2, cy: row.top + row.height / 2, half: bandLen / 2, height: row.height, res: doc.resolution };

        // Each part on its own, so one that goes wrong is reported by name
        // and the rest of the order still gets built.
        function step(name, fn) {
            try { fn(); } catch (e) { notes.push(name + ' went wrong: ' + e.message + (e.line ? ' (script line ' + e.line + ')' : '')); }
        }

        // Design and colours
        var group = null;
        step('The design', function () {
            group = showDesign(band, order, notes);
            if (group) colourDesign(group, order, notes);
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
        var boxes = order.text_boxes || [];
        for (var t = 0; t < boxes.length; t++) {
            (function (piece) {
                step('The text "' + piece.text + '"', function () { makeText(band, cLayer, piece, geo, notes, null); });
            })(boxes[t]);
        }
        if (order.text) {
            step('The text "' + order.text.text + '"', function () {
                mainText = makeText(band, cLayer, order.text, geo, notes, { height: masterH, width: geo.half * 1.2 });
            });
        }
        if (cLayer) cLayer.visible = false;

        // Badges, above the design and under the text, moved out if they touch it
        var badgeLayers = placeBadges(doc, band, group, order, geo, notes, step);
        step('Spacing the badges', function () { spaceBadges(badgeLayers, mainText, geo, order, notes); });

        // Rows: one band per row, up to as many rows as the sheet has
        var qty = Math.max(1, order.quantity || 1);
        var rows = Math.min(qty, tiers.length);
        for (var r = 0; r < tiers.length; r++) {
            tiers[r].visible = r < rows;
            if (r < rows) showSize(tiers[r], order.size_cm, notes);
        }
        for (r = 1; r < rows; r++) {
            var next = rowBox(tiers[r], doc);
            var dup = band.duplicate();
            dup.translate(0, next.top - row.top);
        }
        if (qty > tiers.length) {
            notes.push('The order is for ' + qty + ' bands and this sheet holds ' + tiers.length + ': print it ' +
                Math.ceil(qty / tiers.length) + ' times, or untick rows on the last one');
        }
        if (order.notes) notes.push('Customer note: ' + order.notes);

        doc.save();
        return out.fsName;
    }

    function readOrder(file) {
        file.encoding = 'UTF-8';
        if (!file.open('r')) throw new Error('Cannot open the order file');
        var text = file.read();
        file.close();
        var order;
        try { order = eval('(' + text + ')'); } catch (e) { throw new Error('The order file is damaged'); }
        if (!order || order.format !== 'bespoke-photoshop-1') throw new Error('This is not a BEspoke order file');
        return order;
    }

    // <order file's folder>/<order> <design> <size>cm <thickness>cm band.psd,
    // never over an existing file
    function outputFile(order, folder) {
        var stem = order.order + ' ' + order.design.label + ' ' + order.size_cm + 'cm ' + order.thickness + 'cm band';
        stem = stem.replace(/[\\\/:*?"<>|]/g, ' ');
        var f = new File(folder.fsName + '/' + stem + '.psd');
        for (var n = 2; f.exists; n++) f = new File(folder.fsName + '/' + stem + ' (' + n + ').psd');
        return f;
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
            if (norm(l.name) === norm(name) && (kind !== 'text' || l.kind === LayerKind.TEXT)) return l;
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
            var n = norm(g.name);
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
        if (order.colours.background_gradient) {
            notes.push('The background was a gradient (' + order.colours.background_gradient.from + ' to ' +
                order.colours.background_gradient.to + '); it has been set to the first colour');
            bg = order.colours.background_gradient.from;
        }
        if (order.colours.pattern_gradient) {
            notes.push('The pattern was a gradient (' + order.colours.pattern_gradient.from + ' to ' +
                order.colours.pattern_gradient.to + '); it has been set to the first colour');
            pat = order.colours.pattern_gradient.from;
        }
        var layers = allLayers(group);
        for (var i = 0; i < layers.length; i++) {
            var l = layers[i];
            var n = norm(l.name);
            var colour = n === 'bg' ? bg : (n.indexOf('pattern') >= 0 ? pat : '');
            if (!colour || !l.visible) continue;
            if (!setOverlay(l, hexToRgb(colour))) notes.push('"' + l.name + '" in ' + group.name + ' has no Color Overlay, so it kept its colour');
        }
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
        var layer = band.artLayers.add();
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
        var px = t.s > 0 ? t.s * geo.height : geo.height / 2;
        ti.size = new UnitValue(px * 72 / geo.res, 'pt');
        var x = geo.cx + t.fx * geo.half, y = geo.cy + t.fy * geo.height;
        // Capitals sit about 0.7 of the size tall, so the baseline is ~0.35 below the middle.
        ti.position = [new UnitValue(x, 'px'), new UnitValue(y + px * 0.35, 'px')];
        if (fit && fit.height > 0 && !isBlank(layer)) {
            var nb = layer.boundsNoEffects || layer.bounds;
            var h = nb[3].as('px') - nb[1].as('px'), w = nb[2].as('px') - nb[0].as('px');
            if (h > 0 && w > 0) {
                var ratio = fit.height / h;
                if (fit.width > 0 && w * ratio > fit.width) ratio = fit.width / w;
                px = px * ratio;
                ti.size = new UnitValue(px * 72 / geo.res, 'pt');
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
        if (!label) return '';
        var want = norm(label);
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
    // Returns the badge layers it placed.
    function placeBadges(doc, band, group, order, geo, notes, step) {
        var badges = order.badges || [];
        var placed = [];
        var files = {};
        for (var key in order.images) {
            if (!order.images.hasOwnProperty(key)) continue;
            var img = order.images[key];
            if (!img.data) { notes.push('The ' + (key === 'club' ? 'club badge' : 'second badge') + ' picture could not be read from the website'); continue; }
            var ext = (String(img.filename).match(/\.[a-z0-9]+$/i) || ['.png'])[0];
            var f = new File(Folder.temp + '/bespoke-badge-' + order.order + '-' + key + ext);
            f.encoding = 'BINARY';
            f.open('w');
            f.write(base64Decode(img.data));
            f.close();
            files[key] = f;
        }
        for (var i = 0; i < badges.length; i++) {
            (function (b) {
                if (!files[b.image]) return;
                var label = b.spot === 'badgeL' ? 'Badge left' : 'Badge right';
                step('The ' + label.toLowerCase(), function () {
                    // Placed layers land above the selected one: the design group, so
                    // badges sit inside the band group, over the design, under the "C".
                    if (group) doc.activeLayer = group; else doc.activeLayer = band.layers[band.layers.length - 1];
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
