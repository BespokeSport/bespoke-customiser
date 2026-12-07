// How well the badge check works, and where its limit should sit.
//
//   node tools/badge-check/test.mjs "<badge folder>" ["<list of grassroots badge files>"]
//
//  1. Copies: each club picture saved the ways customers send them (JPEG on
//     white with a border, small, on black, low-quality JPEG, on grey). Should
//     all be caught as that club.
//  2. Other versions: each club's Wikipedia picture checked against the list
//     WITHOUT that picture (so only the TheSportsDB one can catch it), and the
//     other way round. Catching these is a bonus, not a promise.
//  3. Grassroots badges (real customer uploads): none should be caught.
import { readFileSync, existsSync } from 'node:fs';
import { sharp, printImage, printsFor, distance, LIMIT } from './print.mjs';

const dir = (process.argv[2] || '').replace(/\\/g, '/').replace(/\/$/, '');
const listFile = process.argv[3];
const clubs = JSON.parse(readFileSync(dir + '/clubs.json', 'utf8'));
const refs = [];
for (const c of clubs) for (const f of [c.wiki, c.tsdb, ...(c.extra || [])].filter(Boolean)) {
  for (const p of await printsFor(dir + '/' + f).catch(() => [])) refs.push({ n: c.name, src: f, ...p });
}
const nearest = (p, skip) => {
  let same = null, other = null;
  return (club) => {
    for (const r of refs) {
      if (skip && r.src === skip) continue;
      const d = distance(p, r);
      if (r.n === club) { if (!same || d < same) same = d; } else if (!other || d < other.d) other = { d, n: r.n };
    }
    return { same, other };
  };
};
const pct = (a, q) => { const s = [...a].sort((x, y) => x - y); return s.length ? s[Math.min(s.length - 1, Math.floor(q * s.length))] : NaN; };
const f3 = (x) => (x == null || isNaN(x)) ? '  -  ' : x.toFixed(3);

// 1. Copies
const variants = {
  'jpeg on white, border': (s) => s.flatten({ background: '#ffffff' }).extend({ top: 40, bottom: 40, left: 40, right: 40, background: '#ffffff' }).jpeg({ quality: 70 }),
  'small (120 px)':        (s) => s.resize({ width: 120 }).png(),
  'on black':              (s) => s.flatten({ background: '#000000' }).extend({ top: 30, bottom: 30, left: 30, right: 30, background: '#000000' }).png(),
  'jpeg 50, 300 px':       (s) => s.resize({ width: 300 }).flatten({ background: '#ffffff' }).jpeg({ quality: 50 }),
  'on light grey':         (s) => s.flatten({ background: '#e6e6e6' }).extend({ top: 60, bottom: 60, left: 60, right: 60, background: '#e6e6e6' }).png(),
};
const copySame = [], copyOther = [], copyMiss = [];
for (const r of refs) {
  for (const [name, make] of Object.entries(variants)) {
    const buf = await make(sharp(dir + '/' + r.src)).toBuffer();
    const p = await printImage(buf);
    if (!p) { copyMiss.push(r.src + ' / ' + name + ': unreadable'); continue; }
    const { same, other } = nearest(p)(r.n);
    copySame.push(same); copyOther.push(other.d);
    if (!(same <= LIMIT && same < other.d)) copyMiss.push(`${r.n} (${r.src}) / ${name}: own ${f3(same)}, nearest other ${other.n} ${f3(other.d)}`);
  }
}
// 2. Other versions
const verSame = [], verMiss = [];
let verTotal = 0;
for (const c of clubs) {
  if (!c.wiki || !c.tsdb) continue;
  for (const f of [c.wiki, c.tsdb]) {
    const p = await printImage(dir + '/' + f).catch(() => null);
    if (!p) continue;
    verTotal++;
    const { same, other } = nearest(p, f)(c.name);
    verSame.push(same);
    if (!(same <= LIMIT && same < other.d)) verMiss.push(`${c.name} ${f}: other version ${f3(same)}, nearest other club ${other.n} ${f3(other.d)}`);
  }
}
// 3. Grassroots
const grass = [];
if (listFile && existsSync(listFile)) {
  const files = readFileSync(listFile, 'utf8').split(/\r?\n/).filter(Boolean);
  for (const f of files) {
    const p = await printImage(f).catch(() => null);
    if (!p) continue;
    let b = null;
    for (const r of refs) { const d = distance(p, r); if (!b || d < b.d) b = { d, n: r.n }; }
    grass.push({ f, ...b });
  }
}

console.log(`\nLIMIT ${LIMIT} | ${refs.length} fingerprints of ${clubs.length} clubs\n`);
console.log(`1. Copies: ${copySame.length} tried, caught ${copySame.filter(d => d <= LIMIT).length}. Own club distance: median ${f3(pct(copySame, .5))}, 95% ${f3(pct(copySame, .95))}, worst ${f3(Math.max(...copySame))}. Nearest other club: 5% ${f3(pct(copyOther, .05))}`);
copyMiss.slice(0, 25).forEach(s => console.log('   missed: ' + s));
console.log(`2. Other versions: ${verTotal} tried, caught ${verSame.filter(d => d <= LIMIT).length}. Distance median ${f3(pct(verSame, .5))}`);
verMiss.slice(0, 12).forEach(s => console.log('   missed: ' + s));
if (grass.length) {
  const ds = grass.map(g => g.d);
  console.log(`3. Grassroots: ${grass.length} badges, caught (wrongly, unless it IS a pro badge) ${grass.filter(g => g.d <= LIMIT).length}. Nearest: 1% ${f3(pct(ds, .01))}, 5% ${f3(pct(ds, .05))}, median ${f3(pct(ds, .5))}`);
  grass.sort((a, b) => a.d - b.d).slice(0, 15).forEach(g => console.log(`   ${f3(g.d)} ${g.n}  <- ${g.f.replace(/^.*[\\/](Armbands|Shin Pads|ARCHIVE)[\\/]/, '$1/')}`));
}
console.log('\nLimit options:');
for (const L of [0.08, 0.10, 0.12, 0.14, 0.16, 0.18, 0.20, 0.22]) {
  console.log(`  ${L.toFixed(2)}: copies ${Math.round(100 * copySame.filter(d => d <= L).length / copySame.length)}%, other versions ${Math.round(100 * verSame.filter(d => d <= L).length / Math.max(1, verSame.length))}%, grassroots caught ${grass.filter(g => g.d <= L).length}`);
}
