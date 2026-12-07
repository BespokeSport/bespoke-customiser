// Local test pages for the customiser — see HANDOVER.md §6.10.
//   node tools/customiser-harness.mjs [port]      (default 5178)
//   then open http://localhost:5178/armbands.html (any product type works:
//   /double_sided_armbands.html, /shinpads.html, /gripsocks.html …)
//
// Each request rebuilds the page from the CURRENT assets/customiser.html, the
// way customiser-frontend.php embeds it: head <style> blocks + <body> inside
// #bespoke-customiser-root, with a fake window.BespokeConfig before it and the
// real capturePreviewSVG override (PNG pipeline) lifted from
// customiser-frontend.php after it. No band artwork or registered designs —
// badges, text, steps and the add-to-basket payload are what it's for.
//
// admin-ajax is faked in the page: uploads are kept in memory and served back
// from /uploads/…, previews land in window.__previews, and the add-to-basket
// POST is captured in window.__cartPayload instead of being sent anywhere.
// alert() is logged (window.__lastAlert) so it can't block the page.
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import os from 'node:os';
import { fileURLToPath } from 'node:url';

const repo = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const port = +(process.argv[2] || 5178);

function capturePipeline() {
  const fe = fs.readFileSync(path.join(repo, 'includes/customiser-frontend.php'), 'utf8');
  const a = fe.indexOf('function urlToDataURI(url){');
  const b = fe.indexOf("if (document.readyState === 'loading')", a);
  if (a < 0 || b < 0) return '/* capture override not found — using customiser.html\'s own */';
  // Drop the closing brace of the init() function the helpers live in.
  return 'function applyRegisteredDesignSVG(){ return Promise.resolve(); }\n' + fe.slice(a, b).replace(/\}\s*$/, '');
}

const FETCH_STUB = `
(function(){
  var realFetch = window.fetch.bind(window);
  var store = {};
  window.__uploads = store; window.__previews = []; window.__cartPayload = null;
  window.alert = function(m){ console.log('ALERT: ' + m); window.__lastAlert = m; };
  var ok = function(data){
    return Promise.resolve(new Response(JSON.stringify({ success:true, data:data }),
      { headers:{ 'Content-Type':'application/json' } }));
  };
  window.fetch = function(url, opts){
    url = String(url);
    if (url.indexOf('/uploads/') !== -1 && store[url]) return Promise.resolve(new Response(store[url]));
    if (url.indexOf('/fake-ajax') !== -1 && opts && opts.body instanceof FormData) {
      var fd = opts.body, action = fd.get('action');
      if (action === 'bespoke_upload_badge' || action === 'bespoke_upload_preview') {
        var f = fd.get(action === 'bespoke_upload_badge' ? 'badge' : 'preview');
        var u = location.origin + '/uploads/' + Date.now() + '-' + Math.random().toString(36).slice(2) + '-' + f.name;
        store[u] = f;
        if (action === 'bespoke_upload_preview') window.__previews.push(u);
        return ok({ url:u, filename:f.name });
      }
      if (action === 'bespoke_add_to_cart') {
        var o = {};
        fd.forEach(function(v, k){ o[k] = (v instanceof Blob) ? '[blob]' : v; });
        window.__cartPayload = o;
        return ok({ cart_url:'#added' });
      }
    }
    return realFetch(url, opts);
  };
})();`;

// Pretend translation: every string customiser-i18n.php offers comes back
// marked, so a page shows at a glance which wording goes through bespokeT()
// and which is still hard-coded English. Add ?i18n to the page address.
function pseudoI18n() {
  const php = fs.readFileSync(path.join(repo, 'includes/customiser-i18n.php'), 'utf8');
  const map = {};
  for (const m of php.matchAll(/^\s*'((?:[^'\\]|\\.)*)'\s*=>\s*__\(/gm)) {
    const english = m[1].replace(/\\'/g, "'");
    map[english] = '«' + english + '»';
  }
  return map;
}

// customiser-frontend.php splits customiser.html with regexes, and the first
// <body ...> it meets starts the markup. A second one anywhere — even in a
// comment in the stylesheet — prints the rest of the CSS as text on every
// product page (17 Oct 2026). Exactly one of each, or a red bar says so here.
function tagWarning(raw) {
  const counts = {
    '<head': (raw.match(/<head[\s>]/gi) || []).length,
    '</head>': (raw.match(/<\/head>/gi) || []).length,
    '<body': (raw.match(/<body[\s>]/gi) || []).length,
    '</body>': (raw.match(/<\/body>/gi) || []).length,
  };
  const wrong = Object.keys(counts).filter(k => counts[k] !== 1);
  if (!wrong.length) return '';
  const what = wrong.map(k => counts[k] + ' x ' + k.replace('<', '&lt;')).join(', ');
  console.error('customiser.html: ' + what.replace(/&lt;/g, '<') + ' - must be exactly one of each (HANDOVER 6.27)');
  return '<div style="background:#b00020;color:#fff;padding:14px 18px;font:600 14px/1.4 sans-serif;">customiser.html has ' + what +
    ' &mdash; there must be exactly one of each, or the real page prints its own CSS as text. See HANDOVER 6.27.</div>';
}

function page(type, i18n) {
  const raw = fs.readFileSync(path.join(repo, 'assets/customiser.html'), 'utf8');
  const head = (raw.match(/<head[^>]*>([\s\S]*?)<\/head>/i) || [, ''])[1];
  const styles = (head.match(/<style[^>]*>[\s\S]*?<\/style>/gi) || []).join('\n');
  const body = (raw.match(/<body[^>]*>([\s\S]*)<\/body>/i) || [, raw])[1];
  const config = {
    productId: 1, productType: type,
    inheritMap: { referee_armbands: 'armbands', double_sided_armbands: 'armbands', armbands_predesign: 'armbands', remembrance_armbands: 'armbands', running_tags_themed: 'running_tags', running_tags_id: 'running_tags' },
    price: '£12.00', ajaxUrl: '/fake-ajax', nonce: 'x', uploadUrl: '', pluginAssetsUrl: '/', badgeCheckUrl: '/badge-check.json',
    sizes: [], geometry: {}, geometryIsOwn: false, canEditGeometry: false,
    adminAjaxUrl: '', geometryNonce: '', variations: []
  };
  return `<!DOCTYPE html>
<html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Harness: ${type}</title>
<script>window.BespokeConfig = ${JSON.stringify(config)};</script>
${i18n ? '<script>window.BESPOKE_I18N = ' + JSON.stringify(pseudoI18n()) + ';</script>' : ''}
<script>${FETCH_STUB}</script>
</head><body style="margin:0;background:#0D0D0D;">
${tagWarning(raw)}
<div id="bespoke-customiser-root" data-product-type="${type}">
${styles}
${body}
</div>
<script>${capturePipeline()}</script>
</body></html>`;
}

http.createServer((req, res) => {
  const [pathname, query = ''] = req.url.split('?');
  // The professional club badge list, and pictures to upload in tests (HARNESS_FILES, or the temp folder's bespoke-harness-files).
  if (pathname === '/badge-check.json' || (pathname.startsWith('/test-files/'))) {
    const file = pathname === '/badge-check.json' ? path.join(repo, 'assets/badge-check.json')
      : path.join(process.env.HARNESS_FILES || path.join(os.tmpdir(), 'bespoke-harness-files'), path.basename(decodeURIComponent(pathname)));
    if (!fs.existsSync(file)) { res.writeHead(404); return res.end(); }
    res.writeHead(200, { 'Cache-Control': 'no-store' });
    return res.end(fs.readFileSync(file));
  }
  const m = decodeURIComponent(pathname).match(/^\/([a-z0-9_]+)\.html$/i);
  if (!m) { res.writeHead(404); return res.end('try /armbands.html'); }
  res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' });
  res.end(page(m[1], /(^|&)i18n(=|$)/.test(query)));
}).listen(port, () => console.log('customiser harness on http://localhost:' + port + '/armbands.html'));
