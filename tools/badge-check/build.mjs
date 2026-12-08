// Builds assets/badge-check.json, the professional club badges every upload
// on the website is compared with (see customiser-badge-check.php).
//
//   node tools/badge-check/build.mjs "<badge folder>"
//
// The badge folder holds clubs.json and the pictures it names (wiki/…,
// tsdb/…): two published pictures of each club's badge, fetched by
// fetch-clubs.mjs and fetch-images.mjs. Nick's copy lives in the NAS folder
// "BEspokesports Web\BEspoke Customiser\Badge check". The pictures stay
// there; only their fingerprints go into the plugin.
import { readFileSync, writeFileSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { printsFor } from './print.mjs';

const dir = (process.argv[2] || '').replace(/\\/g, '/').replace(/\/$/, '');
if (!dir || !existsSync(dir + '/clubs.json')) { console.error('Usage: node tools/badge-check/build.mjs "<folder with clubs.json>"'); process.exit(1); }
const clubs = JSON.parse(readFileSync(dir + '/clubs.json', 'utf8'));
const refs = [];
const missing = [];
for (const c of clubs) {
  let n = 0;
  for (const f of [c.wiki, c.tsdb, ...(c.extra || [])].filter(Boolean)) {
    try {
      const ps = await printsFor(dir + '/' + f);
      for (const p of ps) refs.push({ n: c.name, ...p });
      if (ps.length) n++; else console.log('  unreadable badge:', f);
    } catch (e) { console.log('  failed:', f, e.message); }
  }
  if (!n) missing.push(c.name);
}
const out = fileURLToPath(new URL('../../assets/badge-check.json', import.meta.url));
writeFileSync(out, JSON.stringify({
  about: 'Fingerprints of professional club badges (Premier League, Championship, League One, League Two, Scottish Premiership, and the big European clubs and national teams in tools/badge-check/extra-clubs.json). See includes/customiser-badge-check.php.',
  built: new Date().toISOString().slice(0, 10),
  clubs: clubs.length,
  refs,
}));
console.log('clubs', clubs.length, '| fingerprints', refs.length, '| file', Math.round(readFileSync(out).length / 1024) + ' KB');
if (missing.length) console.log('NO badge for:', missing.join(', '));
