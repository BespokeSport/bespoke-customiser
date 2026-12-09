// BEspoke Boot Stickers: builds a boot sticker print file in Illustrator
// from website orders (Nick, 8 Dec 2026).
//
// In WordPress, click "Download for Illustrator" under a boot sticker line,
// or tick orders on the Orders list and choose Bulk actions > "Download for
// Illustrator". In Illustrator, run File > Scripts > BEspoke Boot Stickers
// (or File > Scripts > Other Script… and pick this file) and choose those
// files. For each order the script:
//   - files the order into its folder in Boot Stickers\Orders (a folder
//     named with the order number, else a new "8012 - Club" folder), with
//     the order file and the badge picture
//   - opens Nick's "Artwork Templates V1.ai" and saves it straight away as
//     "<order> Boot Stickers.ai" there, so the template is never touched
//   - makes one pair of every sticker ordered (one for each boot) times the
//     quantity; every boot sticker line of one order goes on one sheet
//   - text: the customer's words in their font and colour, turned into
//     outlines with the capitals the height ordered, and a black outline
//     round them (Nick: "always add a stroke"). Like his EWH file, the
//     outline counts in the height: 10mm text is 9mm capitals and a 0.5mm
//     outline all round
//   - flag: copied from Nick's Round Flags.ai / Rectangle Flags.ai, from the
//     artboard named after the country; the website's flag picture if there
//     is none (and the report says so)
//   - badge: the customer's picture, embedded and cropped to its artwork,
//     the same part the website sizes, at the height ordered
//   - lays them out in rows on the smallest of the template's artboards
//     that holds them all, and removes the other artboards
// Then it saves, leaves the file open, and lists anything it could not do.
//
// The order file comes from includes/customiser-photoshop.php
// (bespoke_ps_payload_boot).

#target illustrator

(function () {
    var SCRIPT = 'BEspoke Boot Stickers';
    var TEST = $.global.__bespokeTest || null;   // test runs: files, folders, no dialogs
    var SETTINGS = new File(Folder.userData + '/BEspoke Boot Stickers settings.txt');
    var HOME = '//DS718/nld/BEspoke/BEspokesports Web/BEspoke Customiser';
    var DEFAULT_ORDERS = '//DS718/nld/BEspoke/Boot Stickers/Orders';
    var DEFAULT_TEMPLATE = '//DS718/nld/BEspoke/Boot Stickers/Orders/Artwork Templates V1.ai';
    var DEFAULT_FLAGS = {
        round: '//DS718/nld/BEspoke/Boot Stickers/Round Flags/Round Flags.ai',
        rect: '//DS718/nld/BEspoke/Boot Stickers/Rectangle Flags/Rectangle Flags.ai'
    };
    var MM = 72 / 25.4;          // points in a millimetre
    var MARGIN = 3 * MM;         // from the artboard's edge
    var GAP = 3 * MM;            // between stickers
    // The black outline round the text: 0.5mm, as on Nick's EWH sheet,
    // inside the height ordered (10mm text: 9mm letters + 0.5mm each side).
    var OUTLINE = 0.5 * MM;
    var OUTLINE_IN_HEIGHT = true;
    // The customiser's font names, where they differ from the installed
    // font's family (as in BEspoke Order.jsx).
    var FONT_ALIASES = {
        boldblock: 'arialblack',
        serifclassic: 'georgia',
        typewriter: 'couriernew',
        trebuchet: 'trebuchetms',
        jersey: 'jerseym54',
        darkknight: 'darknight'
    };
    // Website country → another name the flag files may use for it.
    var FLAG_ALIASES = {
        czechrepublic: ['czechia'],
        unitedkingdom: ['uk', 'greatbritain', 'unionjack'],
        usa: ['unitedstates', 'unitedstatesofamerica', 'america'],
        northernireland: ['ulster'],
        macedonia: ['northmacedonia'],
        vaticancity: ['vatican'],
        turkey: ['turkiye']
    };

    var BESPOKE_ROOTS = [
        '//DS718/nld/BEspoke',
        String($.getenv('USERPROFILE') || '').replace(/\\/g, '/') + '/SynologyDrive/BEspoke'
    ];
    var rootReachable = {};

    // Whichever copy Illustrator starts, run the one on the NAS (or in
    // Synology Drive), so an update there always counts.
    var NAS_SCRIPT = new File(onThisPC(HOME + '/BEspoke Boot Stickers.jsx'));
    if (!TEST && NAS_SCRIPT.exists && !$.global.__bespokeBootFromNas &&
            new File($.fileName).fsName.toLowerCase() !== NAS_SCRIPT.fsName.toLowerCase()) {
        $.global.__bespokeBootFromNas = true;
        try { $.evalFile(NAS_SCRIPT); } finally { $.global.__bespokeBootFromNas = false; }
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
    // Test runs only: how long each step takes.
    var traceStart = new Date().getTime();
    function trace(what) {
        if (!TEST || !TEST.trace) return;
        var f = new File(TEST.trace);
        f.encoding = 'UTF-8';
        f.open('a');
        f.writeln(((new Date().getTime() - traceStart) / 1000).toFixed(1) + 's ' + what);
        f.close();
    }
    function trim(s) { return String(s).replace(/^\s+|\s+$/g, ''); }
    function norm(s) { return String(s).toLowerCase().replace(/[^a-z0-9]/g, ''); }

    // ── Settings: where the orders, template and flag files are ─────────────
    function readSettings() {
        var out = {};
        if (TEST) {
            for (var tk in TEST.settings) if (TEST.settings.hasOwnProperty(tk)) out[tk] = TEST.settings[tk];
            return out;
        }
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
        if (TEST) return;
        SETTINGS.encoding = 'UTF-8';
        if (!SETTINGS.open('w')) return;
        for (var k in s) if (s.hasOwnProperty(k)) SETTINGS.writeln(k + '=' + s[k]);
        SETTINGS.close();
    }

    var settings = readSettings();
    var template = new File(onThisPC(settings.template || DEFAULT_TEMPLATE));
    if (!template.exists) {
        template = File.openDialog('Choose the boot sticker template ("Artwork Templates V1.ai")', 'Illustrator:*.ai', false);
        if (!template) return;
    }
    settings.template = template.fsName;
    writeSettings(settings);

    var picked = TEST ? TEST.files : File.openDialog('Choose the boot sticker order files to build', 'Order files:*.json', true);
    if (!picked) return;
    if (!(picked instanceof Array)) picked = [picked];
    for (var pf = 0; pf < picked.length; pf++) if (!(picked[pf] instanceof File)) picked[pf] = new File(picked[pf]);

    // Each file is one order line ("Download for Illustrator" under it) or
    // many (Bulk actions). The lines of one order go on one sheet: the
    // order's first line carries the others in `more`.
    var jobs = [];
    var report = [];
    for (var p = 0; p < picked.length; p++) {
        try {
            var data = readOrderFile(picked[p]);
            if (data.format === 'bespoke-illustrator-batch-1') {
                for (var q = 0; q < data.orders.length; q++) jobs.push({ order: data.orders[q], file: null, src: picked[p] });
            } else {
                jobs.push({ order: data, file: picked[p], src: picked[p] });
            }
        } catch (e) {
            report.push(decodeURI(picked[p].name) + '\n  - ' + e.message);
        }
    }
    var allJobs = jobs.slice(0);
    var firstOf = {};
    for (var g = 0; g < jobs.length; g++) {
        var key = String(jobs[g].order.order);
        if (firstOf[key] === undefined) { firstOf[key] = g; jobs[g].more = []; continue; }
        jobs[firstOf[key]].more.push(jobs[g]);
        jobs.splice(g, 1);
        g--;
    }

    var ordersRoot = null;
    function ordersFolder() {
        if (ordersRoot) return ordersRoot;
        var f = new Folder(onThisPC(settings.orders || DEFAULT_ORDERS));
        if (!f.exists) {
            f = Folder.selectDialog('Choose your boot sticker orders folder (the one holding a folder per order)');
            if (!f) throw new Error('No orders folder was chosen');
        }
        settings.orders = f.fsName;
        writeSettings(settings);
        return (ordersRoot = f);
    }

    var flagDocs = {};     // 'round' / 'rect' → the open flag file (or false)
    var fontCache = {};
    var capCache = {};     // font → height of its capitals per point
    var madeThisRun = {};
    var oldLevel = app.userInteractionLevel;
    app.userInteractionLevel = UserInteractionLevel.DONTDISPLAYALERTS;
    try {
        for (var i = 0; i < jobs.length; i++) {
            var job = jobs[i];
            var o = job.order;
            var notes = [];
            var saved = '';
            var group = [job].concat(job.more || []);
            try {
                if (!o || o.format !== 'bespoke-illustrator-1') throw new Error('This is not a BEspoke boot sticker order');
                // An order file already in an order folder is built there.
                var folder = null;
                if (job.src && inOrderFolder(job.src.parent)) folder = job.src.parent;
                var filed = !folder;
                if (filed) {
                    folder = orderFolder(ordersFolder(), o, notes);
                    fileOrder(group, folder, notes);
                }
                var lines = [];
                for (var gj = 0; gj < group.length; gj++) lines.push(group[gj].order);
                var out = new File(folder.fsName + '/' + stem(o) + '.ai');
                if (filed && out.exists) {
                    notes.push('Already built in ' + decodeURI(folder.name) + ', so skipped');
                } else {
                    saved = buildSheet(o, lines, folder, notes);
                }
            } catch (e) {
                notes.push('Stopped: ' + e.message + (e.line ? ' (script line ' + e.line + ')' : ''));
            }
            var title = o ? o.order + ' ' + o.club + ': boot stickers' + (group.length > 1 ? ', ' + group.length + ' lines' : '') : 'Order';
            notes = tally(notes);
            report.push(title + (saved ? '\n  Saved as ' + saved : '') +
                (notes.length ? '\n  - ' + notes.join('\n  - ') : '\n  All done.'));
        }
        // A Bulk actions download is removed once every order in it is
        // filed, as a single line's download is (Nick, 9 Dec 2026: order
        // 8019's download stayed in the Orders folder).
        var batches = {}, batchList = [];
        for (var bj = 0; bj < allJobs.length; bj++) {
            var b = allJobs[bj];
            if (b.file || !b.src) continue;
            var bk = b.src.fsName.toLowerCase();
            if (!batches[bk]) { batches[bk] = { file: b.src, all: true }; batchList.push(bk); }
            if (!b.filed) batches[bk].all = false;
        }
        for (bj = 0; bj < batchList.length; bj++) {
            var bf = batches[batchList[bj]];
            if (bf.all && bf.file.exists && !bf.file.remove()) {
                report.push('Could not remove the download "' + decodeURI(bf.file.name) + '" (its orders are filed in their folders)');
            }
        }
    } finally {
        for (var fk in flagDocs) {
            if (flagDocs.hasOwnProperty(fk) && flagDocs[fk] && flagDocs[fk].mine) {
                try { flagDocs[fk].doc.close(SaveOptions.DONOTSAVECHANGES); } catch (e) {}
            }
        }
        app.userInteractionLevel = oldLevel;
    }

    // A long run's list won't fit on screen, so it is also saved as a file.
    var full = report.join('\n\n');
    var reportFile = TEST ? new File(TEST.report) : (ordersRoot ? new File(ordersRoot.fsName + '/BEspoke Boot Stickers - last run.txt') : null);
    if (reportFile) { try { writeText(reportFile, full.replace(/\n/g, '\r\n')); } catch (e) {} }
    var shown = full.split('\n');
    if (shown.length > 35) {
        full = shown.slice(0, 35).join('\n') + '\n\n…and more: the full list is in "BEspoke Boot Stickers - last run.txt" in the Orders folder.';
    }
    if (!TEST) alert(SCRIPT + '\n\n' + full);

    // ── One order's sheet ────────────────────────────────────────────────────
    function buildSheet(order, lines, folder, notes) {
        var outFile = freeFile(folder, stem(order), '.ai');
        trace('sheet ' + order.order);
        var doc = app.open(template);
        doc.saveAs(outFile, new IllustratorSaveOptions());
        trace('template open + saved');
        var layer = doc.layers[0];
        // The template's TEXT placeholder: its font stands in for a missing one.
        var fallbackFont = null;
        for (var t = doc.textFrames.length - 1; t >= 0; t--) {
            var tf = doc.textFrames[t];
            if (norm(tf.contents) !== 'text') continue;
            try { if (!fallbackFont) fallbackFont = tf.textRange.characterAttributes.textFont; } catch (e) {}
            tf.remove();
        }

        // One made sticker of each kind on each line, then copies of it.
        var pieces = [];
        var badgeCount = 0;
        for (var l = 0; l < lines.length; l++) {
            var line = lines[l];
            var st = line.stickers || {};
            var copies = 2 * Math.max(1, Number(line.quantity) || 1);   // one pair: one per boot
            var made = [];
            if (st.text) {
                var text = makeText(doc, layer, st.text, fallbackFont, notes);
                if (text) made.push(text);
                trace('text made');
            }
            if (st.flag) {
                var flag = makeFlag(doc, layer, st.flag, notes);
                if (flag) made.push(flag);
                trace('flag made');
            }
            if (st.badge) {
                var badge = makeBadge(doc, layer, st.badge, line, folder, badgeCount++, notes);
                if (badge) made.push(badge);
                trace('badge made');
            }
            if (!st.text && !st.flag && !st.badge) notes.push('Line ' + (l + 1) + ' has no stickers in it');
            for (var m = 0; m < made.length; m++) {
                pieces.push(made[m]);
                for (var c = 1; c < copies; c++) pieces.push(made[m].duplicate(layer, ElementPlacement.PLACEATEND));
            }
            if (line.notes) notes.push('Customer\'s note: ' + line.notes);
        }
        if (!pieces.length) throw new Error('Nothing to make');

        trace('copies made');
        app.activeDocument = doc;
        layOut(doc, pieces, notes);
        trace('laid out');
        var counted = {};
        for (var k = 0; k < pieces.length; k++) counted[pieces[k].name] = (counted[pieces[k].name] || 0) + 1;
        var list = [];
        for (var n in counted) if (counted.hasOwnProperty(n)) list.push(counted[n] + ' x ' + n);
        notes.push(pieces.length + ' stickers on the "' + doc.artboards[0].name + '" artboard: ' + list.join(', '));
        doc.save();
        trace('saved');
        return decodeURI(outFile.name);
    }

    // ── Text: outlined letters with a black outline behind ───────────────────
    function makeText(doc, layer, t, fallbackFont, notes) {
        var words = trim(t.text || '');
        if (!words) { notes.push('The text sticker has no words: none made'); return null; }
        var font = findFont(t.font);
        trace('font found: ' + (font ? font.name : 'none'));
        if (!font) {
            font = fallbackFont;
            notes.push('Font "' + t.font + '" is not installed: used ' + (font ? font.name : 'Illustrator\'s default') + ' for "' + words + '"');
        }
        var mm = Number(t.mm) || 10;
        var letters = mm * MM - (OUTLINE_IN_HEIGHT ? 2 * OUTLINE : 0);
        var frame = layer.textFrames.add();
        frame.contents = words;
        var ca = frame.textRange.characterAttributes;
        if (font) ca.textFont = font;
        ca.size = letters / capHeight(layer, font);
        ca.fillColor = colourOf(t.colour, notes);
        var outlined = frame.createOutline();
        var back = outlined.duplicate(outlined, ElementPlacement.PLACEAFTER);
        paintOutline(back, blackInk());
        var g = layer.groupItems.add();
        back.move(g, ElementPlacement.PLACEATEND);
        outlined.move(g, ElementPlacement.PLACEATBEGINNING);
        outlined.name = 'Letters';
        back.name = 'Outline';
        g.name = 'Text ' + words;
        return g;
    }
    // The height of a capital H per point of type, so the capitals can be
    // made exactly the height ordered, as the website sizes them.
    function capHeight(layer, font) {
        var k = font ? font.name : '';
        if (capCache[k]) return capCache[k];
        var h = layer.textFrames.add();
        h.contents = 'H';
        if (font) h.textRange.characterAttributes.textFont = font;
        h.textRange.characterAttributes.size = 100;
        var o = h.createOutline();
        var b = o.geometricBounds;
        o.remove();
        return (capCache[k] = ((b[1] - b[3]) / 100) || 0.7);
    }
    function paintOutline(item, ink) {
        if (item.typename === 'GroupItem') {
            for (var k = 0; k < item.pageItems.length; k++) paintOutline(item.pageItems[k], ink);
        } else if (item.typename === 'CompoundPathItem') {
            if (item.pathItems.length) paintOutline(item.pathItems[0], ink);
        } else if (item.typename === 'PathItem') {
            item.filled = true;
            item.fillColor = ink;
            item.stroked = true;
            item.strokeColor = ink;
            item.strokeWidth = 2 * OUTLINE;   // half of it falls outside the letters
            item.strokeJoin = StrokeJoin.ROUNDENDJOIN;
            item.strokeCap = StrokeCap.ROUNDENDCAP;
        }
    }
    function blackInk() {
        var k = new CMYKColor();
        k.cyan = 0; k.magenta = 0; k.yellow = 0; k.black = 100;
        return k;
    }
    // "#da2727" (or "#d22") → a colour; the CMYK document converts it.
    function colourOf(hex, notes) {
        var h = String(hex || '').replace(/[^0-9a-f]/gi, '');
        if (h.length === 3) h = h.charAt(0) + h.charAt(0) + h.charAt(1) + h.charAt(1) + h.charAt(2) + h.charAt(2);
        if (h.length !== 6) {
            notes.push('No text colour in the order: made it black');
            return blackInk();
        }
        var c = new RGBColor();
        c.red = parseInt(h.slice(0, 2), 16);
        c.green = parseInt(h.slice(2, 4), 16);
        c.blue = parseInt(h.slice(4, 6), 16);
        return c;
    }
    function findFont(label) {
        // A web font list ('"Arial Black", Arial, sans-serif') means its first font.
        label = trim(String(label || '').split(',')[0].replace(/["']/g, ''));
        var want = norm(label);
        if (!want) return null;
        if (fontCache[want] !== undefined) return fontCache[want];
        // Quick tries by PostScript name, then every installed font.
        var tries = [label, label.replace(/\s+/g, ''), label.replace(/\s+/g, '') + '-Regular', label.replace(/\s+/g, '') + 'Regular'];
        for (var t = 0; t < tries.length; t++) {
            try { return (fontCache[want] = app.textFonts.getByName(tries[t])); } catch (e) {}
        }
        var exact = [want];
        if (FONT_ALIASES[want]) exact.unshift(FONT_ALIASES[want]);
        var best = pickFont(function (n) {
            for (var e = 0; e < exact.length; e++) if (n === exact[e]) return true;
            return false;
        });
        // A font added later under a shorter name ("Jersey" for "Jersey M54").
        if (!best) best = pickFont(function (n) { return n.indexOf(want) === 0; });
        return (fontCache[want] = best);
    }
    // The matching font with the shortest family name, its Regular style if it has one.
    function pickFont(test) {
        var best = null, bestLen = 1e9, bestRegular = false;
        var all = app.textFonts;
        for (var i = 0; i < all.length; i++) {
            var f = all[i];
            var fam = norm(f.family);
            if (!(test(fam) || test(norm(f.name)))) continue;
            var regular = /regular/i.test(f.style);
            if (fam.length < bestLen || (fam.length === bestLen && regular && !bestRegular)) {
                best = f; bestLen = fam.length; bestRegular = regular;
            }
        }
        return best;
    }

    // ── Flag: from Nick's flag file, else the website's picture ──────────────
    function makeFlag(doc, layer, f, notes) {
        var country = trim(f.country || '');
        if (f.request) notes.push('Flag request: "' + f.request + '". Email the customer a picture of it before printing');
        if (!country) { notes.push('No flag country in the order: no flag made'); return null; }
        var shape = f.shape === 'rect' ? 'rect' : 'round';
        var file = shape === 'rect' ? 'Rectangle Flags.ai' : 'Round Flags.ai';
        var mm = Number(f.mm) || 10;
        var got = copyFlag(doc, layer, shape, country, notes);
        trace('flag copied');
        var g = got.group;
        if (!g) {
            g = placePicture(layer, f.picture, 'bespoke-flag-' + safeName(country), notes);
            if (!g) { notes.push('No flag picture for ' + country + ': no flag made'); return null; }
            var picName = String((f.picture && f.picture.filename) || '');
            var otherShape = shape === 'rect' ? /^round/i.test(picName) : /^rect/i.test(picName);
            notes.push(country + ' flag: used the website\'s picture (low resolution), as ' +
                (got.empty ? 'the "' + got.empty + '" artboard in ' + file + ' is empty' : file + ' has no "' + country + '" artboard') +
                (otherShape ? '. The website only has a ' + (shape === 'rect' ? 'ROUND' : 'RECTANGLE') + ' picture of it, so swap in a ' + (shape === 'rect' ? 'rectangle' : 'round') + ' one' : ''));
        } else if (got.near) {
            notes.push(country + ' flag: from the "' + got.near + '" artboard in ' + file);
        }
        heightTo(g, mm * MM);
        g.name = 'Flag ' + country;
        return g;
    }
    // A copy of the flag on the artboard named after the country:
    // { group }, plus `near` if the artboard's name was spelt differently,
    // or `empty` (the artboard's name) if there is nothing on it.
    // Illustrator reads a file about 200 times slower when it isn't the
    // front one, so the flag file comes to the front while it is looked in,
    // and the sheet always goes back to the front after.
    function copyFlag(doc, layer, shape, country, notes) {
        var got = {};
        try {
            var fdoc = flagDoc(shape, notes);
            if (!fdoc) return got;
            app.activeDocument = fdoc;
            var a = flagBoard(shape, country);
            if (a < 0) return got;
            var name = trim(flagDocs[shape].names[a]);
            if (flagName(name) !== flagName(country)) got.near = name;
            fdoc.artboards.setActiveArtboardIndex(a);
            fdoc.selection = null;
            fdoc.selectObjectsOnActiveArtboard();
            var sel = [];
            for (var s = 0; s < fdoc.selection.length; s++) sel.push(fdoc.selection[s]);
            if (sel.length) {
                got.group = layer.groupItems.add();
                // Into the layer first: straight into a group in another file fails.
                for (s = 0; s < sel.length; s++) sel[s].duplicate(layer, ElementPlacement.PLACEATBEGINNING).move(got.group, ElementPlacement.PLACEATEND);
            } else {
                got.empty = name;
            }
            fdoc.selection = null;
        } finally {
            app.activeDocument = doc;
        }
        return got;
    }
    // The flag file, opened once a run and closed at the end, unread changes
    // and all. One Nick already has open is used as it is and left open.
    function flagDoc(shape, notes) {
        if (flagDocs[shape] !== undefined) return flagDocs[shape] ? flagDocs[shape].doc : null;
        var key = shape === 'rect' ? 'flagsRect' : 'flagsRound';
        var f = new File(onThisPC(settings[key] || DEFAULT_FLAGS[shape]));
        flagDocs[shape] = false;
        if (!f.exists) {
            notes.push('Cannot find ' + decodeURI(f.name) + ': used the website\'s flag pictures');
            return null;
        }
        for (var d = 0; d < app.documents.length; d++) {
            try {
                if (app.documents[d].fullName.fsName.toLowerCase() === f.fsName.toLowerCase()) {
                    flagDocs[shape] = { doc: app.documents[d], mine: false };
                    return app.documents[d];
                }
            } catch (e) {}
        }
        try {
            flagDocs[shape] = { doc: app.open(f), mine: true };
        } catch (e) {
            notes.push('Could not open ' + decodeURI(f.name) + ': ' + e.message);
            return null;
        }
        return flagDocs[shape].doc;
    }
    // The artboard named after the country: the same name, another name for
    // it ("UK"), or one letter out ("Swizerland", "New Zealnad"). Only one
    // letter, so "Austria" never finds "Australia". -1 if none.
    function flagBoard(shape, country) {
        var entry = flagDocs[shape];
        if (!entry.names) {
            // Read once a run, with the flag file at the front.
            entry.names = [];
            var boards = entry.doc.artboards;
            for (var b = 0; b < boards.length; b++) entry.names.push(String(boards[b].name));
        }
        var want = flagName(country);
        var names = [want].concat(FLAG_ALIASES[want] || []);
        var near = -1;
        for (var a = 0; a < entry.names.length; a++) {
            var n = flagName(entry.names[a]);
            for (var k = 0; k < names.length; k++) if (n === names[k]) return a;
            if (near < 0 && want.length >= 5 && n.charAt(0) === want.charAt(0) && editCost(n, want) <= 1) near = a;
        }
        return near;
    }
    function flagName(s) { return String(s).toLowerCase().replace(/&/g, 'and').replace(/[^a-z]/g, ''); }
    // How many letters must change to turn a into b (two swapped round count as one).
    function editCost(a, b) {
        var d = [], i, j;
        for (i = 0; i <= a.length; i++) { d[i] = []; d[i][0] = i; }
        for (j = 0; j <= b.length; j++) d[0][j] = j;
        for (i = 1; i <= a.length; i++) {
            for (j = 1; j <= b.length; j++) {
                var same = a.charAt(i - 1) === b.charAt(j - 1) ? 0 : 1;
                d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + same);
                if (i > 1 && j > 1 && a.charAt(i - 1) === b.charAt(j - 2) && a.charAt(i - 2) === b.charAt(j - 1)) {
                    d[i][j] = Math.min(d[i][j], d[i - 2][j - 2] + 1);
                }
            }
        }
        return d[a.length][b.length];
    }

    // ── Badge: embedded, cropped to its artwork ──────────────────────────────
    function makeBadge(doc, layer, b, line, folder, nth, notes) {
        var img = b.image || {};
        if (!img.data) { notes.push('The badge picture could not be read from the website: no badge made'); return null; }
        var ext = (String(img.filename).match(/\.[a-z0-9]+$/i) || ['.png'])[0].toLowerCase();
        var bytes = base64Decode(img.data);
        trace('badge decoded');
        var stems = [line.order + ' badge'];
        if (nth) stems = [line.order + ' badge ' + (nth + 1)];
        var file = badgeFile(folder, stems, ext, bytes) || tempFile('bespoke-badge-' + line.order + '-' + nth + ext, bytes);
        trace('badge file saved');
        var g = layer.groupItems.add();
        var art = b.art;
        if (ext === '.svg') {
            // A drawing: brought in as shapes, sized on the shapes themselves.
            try {
                g.remove();
                g = layer.groupItems.createFromFile(file);
            } catch (e) {
                notes.push('Could not bring in the SVG badge: ' + e.message);
                return null;
            }
            art = null;
        } else {
            var placed = g.placedItems.add();
            try {
                placed.file = file;
                placed.embed();
            } catch (e) {
                g.remove();
                notes.push('Could not place the badge picture (' + ext + '): save it as a PNG and place it by hand');
                return null;
            }
            var pic = g.pageItems[0];
            var pb = pic.geometricBounds;
            var W = pb[2] - pb[0], H = pb[1] - pb[3];
            if (art && (art.x > 0 || art.y > 0 || art.w < 1 || art.h < 1)) {
                // Crop to the artwork, as the website sizes it.
                var clip = g.pathItems.rectangle(pb[1] - art.y * H, pb[0] + art.x * W, art.w * W, art.h * H);
                clip.move(g, ElementPlacement.PLACEATBEGINNING);
                clip.filled = false;
                clip.stroked = false;
                g.clipped = true;
            }
        }
        // Before 17 Oct 2026 a badge was ordered by its width.
        if (Number(b.width_mm) > 0) widthTo(g, Number(b.width_mm) * MM);
        else heightTo(g, (Number(b.mm) || 10) * MM);
        g.name = 'Badge';
        return g;
    }
    // A picture from the order file (the website's flag), embedded.
    function placePicture(layer, pic, name, notes) {
        if (!pic || !pic.data) return null;
        var ext = (String(pic.filename).match(/\.[a-z0-9]+$/i) || ['.png'])[0].toLowerCase();
        var file = tempFile(name + ext, base64Decode(pic.data));
        var g = layer.groupItems.add();
        try {
            var placed = g.placedItems.add();
            placed.file = file;
            placed.embed();
        } catch (e) {
            g.remove();
            notes.push('Could not place ' + decodeURI(file.name) + ': ' + e.message);
            return null;
        }
        return g;
    }

    // ── Sizes and layout ─────────────────────────────────────────────────────
    // What can be seen of an item: Illustrator's own bounds of a masked
    // group take in the hidden part too, so a mask's shape counts instead.
    // [left, top, right, bottom] in points.
    function artBounds(item) {
        if (item.typename === 'GroupItem') {
            var kids = item.pageItems, k;
            if (item.clipped) {
                for (k = 0; k < kids.length; k++) {
                    var kid = kids[k];
                    if ((kid.typename === 'PathItem' && kid.clipping) ||
                            (kid.typename === 'CompoundPathItem' && kid.pathItems.length && kid.pathItems[0].clipping)) {
                        return kid.geometricBounds;
                    }
                }
            }
            var out = null;
            for (k = 0; k < kids.length; k++) {
                if (kids[k].hidden) continue;
                var b = artBounds(kids[k]);
                if (!out) out = [b[0], b[1], b[2], b[3]];
                else out = [Math.min(out[0], b[0]), Math.max(out[1], b[1]), Math.max(out[2], b[2]), Math.min(out[3], b[3])];
            }
            if (out) return out;
        }
        return item.visibleBounds;
    }
    function sizeOf(item) {
        var b = artBounds(item);
        return { w: b[2] - b[0], h: b[1] - b[3] };
    }
    function heightTo(item, pts) {
        var pct = pts / sizeOf(item).h * 100;
        item.resize(pct, pct, true, true, true, true, pct, Transformation.TOPLEFT);
    }
    function widthTo(item, pts) {
        var pct = pts / sizeOf(item).w * 100;
        item.resize(pct, pct, true, true, true, true, pct, Transformation.TOPLEFT);
    }
    // Tallest first, in rows, from the top left of the smallest of the
    // template's artboards that holds them all; the other artboards go.
    function layOut(doc, pieces, notes) {
        var list = [];
        for (var i = 0; i < pieces.length; i++) {
            var s = sizeOf(pieces[i]);
            list.push({ item: pieces[i], w: s.w, h: s.h, at: i });
        }
        // A steady sort: the same sizes keep their order (text, flag, badge).
        for (i = 1; i < list.length; i++) {
            var cur = list[i], j = i - 1;
            while (j >= 0 && (list[j].h < cur.h - 0.01)) { list[j + 1] = list[j]; j--; }
            list[j + 1] = cur;
        }
        var boards = [];
        for (var a = 0; a < doc.artboards.length; a++) {
            var r = doc.artboards[a].artboardRect;
            boards.push({ index: a, w: r[2] - r[0], h: r[1] - r[3] });
        }
        boards.sort(function (x, y) { return x.w * x.h - y.w * y.h; });
        var chosen = null, spots = null;
        for (var c = 0; c < boards.length && !chosen; c++) {
            var tryRows = rows(list, boards[c].w - 2 * MARGIN);
            if (tryRows && tryRows.height <= boards[c].h - 2 * MARGIN) { chosen = boards[c]; spots = tryRows; }
        }
        if (!chosen) {
            // Too many for the biggest: make it taller.
            chosen = boards[boards.length - 1];
            spots = rows(list, chosen.w - 2 * MARGIN);
            if (!spots) throw new Error('A sticker is wider than the biggest artboard');
            var big = doc.artboards[chosen.index].artboardRect;
            doc.artboards[chosen.index].artboardRect = [big[0], big[1], big[2], big[1] - spots.height - 2 * MARGIN];
            notes.push('Too many for the biggest artboard: made "' + doc.artboards[chosen.index].name + '" taller');
        }
        var keep = doc.artboards[chosen.index];
        var box = keep.artboardRect;
        for (i = 0; i < list.length; i++) {
            var vb = artBounds(list[i].item);
            list[i].item.translate(box[0] + MARGIN + spots.at[i].x - vb[0], box[1] - MARGIN - spots.at[i].y - vb[1]);
        }
        for (a = doc.artboards.length - 1; a >= 0; a--) if (a !== chosen.index) doc.artboards[a].remove();
        doc.artboards.setActiveArtboardIndex(0);
    }
    // Where each goes in rows across `width`; null if one is too wide.
    function rows(list, width) {
        var at = [], x = 0, y = 0, rowH = 0;
        for (var i = 0; i < list.length; i++) {
            var p = list[i];
            if (p.w > width + 0.01) return null;
            if (x > 0 && x + p.w > width + 0.01) { y += rowH + GAP; x = 0; rowH = 0; }
            at.push({ x: x, y: y });
            x += p.w + GAP;
            if (p.h > rowH) rowH = p.h;
        }
        return { at: at, height: y + rowH };
    }

    // ── Files and folders ────────────────────────────────────────────────────
    function readOrderFile(file) {
        file.encoding = 'UTF-8';
        if (!file.open('r')) throw new Error('Cannot open the file');
        var text = file.read();
        file.close();
        var data;
        try { data = eval('(' + text + ')'); } catch (e) { throw new Error('The file is damaged'); }
        if (data && /^bespoke-photoshop/.test(data.format)) {
            throw new Error('This is a Photoshop order file (armbands, shin pads, sleeves or grip socks): run BEspoke Order in Photoshop');
        }
        if (!data || (data.format !== 'bespoke-illustrator-1' && data.format !== 'bespoke-illustrator-batch-1')) {
            throw new Error('This is not a BEspoke boot sticker order file');
        }
        return data;
    }
    function stem(order) { return safeName(order.order + ' Boot Stickers'); }
    function safeName(s) {
        return trim(String(s).replace(/[\\\/:*?"<>|]/g, ' ').replace(/\s+/g, ' '));
    }
    function freeFile(folder, name, ext) {
        var f = new File(folder.fsName + '/' + name + ext);
        for (var n = 2; f.exists; n++) f = new File(folder.fsName + '/' + name + ' (' + n + ')' + ext);
        return f;
    }
    // The order's folder in the Orders folder: Nick names them by order
    // number ("7955", "7876 - Jonathan Pennington", "Order #7939"). None: a
    // new "8012 - Club" folder.
    function orderFolder(root, order, notes) {
        var num = String(order.order);
        var all = root.getFiles();
        var re = new RegExp('(^|[^0-9])' + num.replace(/[^0-9a-z]/gi, '') + '([^0-9]|$)', 'i');
        for (var i = 0; i < all.length; i++) {
            if (all[i] instanceof Folder && re.test(decodeURI(all[i].name))) {
                notes.push('Filed in "' + decodeURI(all[i].name) + '"');
                return all[i];
            }
        }
        var name = safeName(num + (order.club ? ' - ' + order.club : ''));
        var made = new Folder(root.fsName + '/' + name);
        made.create();
        notes.push('Filed in a NEW folder "' + name + '"');
        return made;
    }
    // Is this folder inside the boot sticker orders folder (an order's
    // folder, or one inside it)? Compared from the BEspoke folder down, so
    // the NAS and Synology Drive count as the same place.
    function inOrderFolder(dir) {
        var root;
        try { root = ordersFolder(); } catch (e) { return true; }
        var d = fromBespoke(dir.fsName), r = fromBespoke(root.fsName);
        return d.length > r.length + 1 && d.indexOf(r + '/') === 0;
    }
    function fromBespoke(path) {
        var s = String(path).replace(/\\/g, '/').replace(/\/+$/, '').toLowerCase();
        var i = s.indexOf('/bespoke/');
        return i < 0 ? s : s.slice(i + 9);
    }
    // One file per order saved into its folder, holding all the order's
    // lines (Nick, 9 Dec 2026: order 8019's 9 lines made 9 files); the
    // downloaded one-line files removed.
    function fileOrder(group, folder, notes) {
        var o = group[0].order;
        var name = folder.fsName + '/' + safeName(o.order + ' ' + o.club + ' Boot stickers');
        var f = new File(name + '.json');
        for (var n = 2; madeThisRun[f.fsName]; n++) f = new File(name + ' (' + n + ').json');
        madeThisRun[f.fsName] = true;
        var data = o;
        if (group.length > 1) {
            data = { format: 'bespoke-illustrator-batch-1', made: o.made, numbers: [String(o.order)], orders: [] };
            for (var k = 0; k < group.length; k++) data.orders.push(group[k].order);
        }
        writeText(f, toJson(data));
        for (k = 0; k < group.length; k++) {
            var job = group[k];
            job.filed = true;
            if (job.file && job.file.exists && job.file.fsName.toLowerCase() !== f.fsName.toLowerCase() && !job.file.remove()) {
                notes.push('Could not remove "' + decodeURI(job.file.name) + '" from ' + decodeURI(job.file.parent.name) + ' (a copy is in the order folder)');
            }
        }
    }
    // The same note for many lines shown once, with how many times.
    function tally(list) {
        var seen = {}, out = [], counts = [];
        for (var i = 0; i < list.length; i++) {
            var key = '#' + list[i];
            if (seen.hasOwnProperty(key)) { counts[seen[key]]++; continue; }
            seen[key] = out.length;
            out.push(list[i]);
            counts.push(1);
        }
        for (i = 0; i < out.length; i++) if (counts[i] > 1) out[i] += ' (' + counts[i] + ' times)';
        return out;
    }
    // The first of the names that is free (the picture is saved there) or
    // already holds this same picture. Null if the folder can't be written to.
    function badgeFile(folder, stems, ext, bytes) {
        for (var n = 0; n < stems.length + 20; n++) {
            var s = n < stems.length ? stems[n] : stems[stems.length - 1] + ' ' + (n - stems.length + 2);
            var f = new File(folder.fsName + '/' + safeName(s) + ext);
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
    function tempFile(name, bytes) {
        var f = new File(Folder.temp + '/' + name);
        f.encoding = 'BINARY';
        f.open('w');
        f.write(bytes);
        f.close();
        return f;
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
