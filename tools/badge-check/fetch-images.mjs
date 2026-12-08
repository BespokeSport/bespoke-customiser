// Step 2 of the badge list: two published pictures of each club's badge.
//   <folder>/wiki/<slug>.png   Wikipedia's infobox crest (400 px)
//   <folder>/tsdb/<slug>.png   TheSportsDB's badge (free test key)
//
//   node tools/badge-check/fetch-images.mjs "<folder>"
//
// Run it again to carry on: pictures already there are kept. TheSportsDB
// limits how fast it answers, so its half is slow (minutes, not seconds).
// clubs.json is updated with each club's name, slug and pictures as it goes.
import { readFileSync, writeFileSync, mkdirSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
const dir = (process.argv[2] || '').replace(/\\/g, '/').replace(/\/$/, '');
if (!dir || !existsSync(dir + '/clubs.json')) { console.error('Usage: node tools/badge-check/fetch-images.mjs "<folder with clubs.json>"'); process.exit(1); }
const UA = { 'User-Agent': 'badge-reference-builder/1.0' };
const sleep = (ms) => new Promise(r => setTimeout(r, ms));
async function getText(u) {
  for (let i = 0; i < 8; i++) {
    const r = await fetch(u, { headers: UA });
    const t = await r.text();
    if (r.ok && !/^You are making too many/.test(t)) return t;
    console.log('  waiting', r.status);
    await sleep(20000 * (i + 1));
  }
  throw new Error('gave up ' + u);
}
async function getFile(u, to) {
  if (existsSync(to)) return true;
  for (let i = 0; i < 6; i++) {
    const r = await fetch(u, { headers: UA });
    if (r.ok) { writeFileSync(to, Buffer.from(await r.arrayBuffer())); return true; }
    if (r.status === 404) return false;
    console.log('  waiting', r.status);
    await sleep(15000 * (i + 1));
  }
  return false;
}
const slug = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/&/g, 'and').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const clubs = JSON.parse(readFileSync(dir + '/clubs.json', 'utf8'));
// Clubs outside the five leagues (the big European ones, and the national
// teams: Nick 8 Dec 2026): extra-clubs.json, added here so a new season's
// fetch-clubs.mjs keeps them. Each gives its own name, slug, TheSportsDB
// spellings and country.
const extraFile = fileURLToPath(new URL('./extra-clubs.json', import.meta.url));
for (const x of JSON.parse(readFileSync(extraFile, 'utf8'))) {
  const had = clubs.find(c => c.title === x.title);
  if (had) Object.assign(had, x); else clubs.push({ ...x, leagues: ['Europe'] });
}
const save = () => writeFileSync(dir + '/clubs.json', JSON.stringify(clubs, null, 1));
for (const c of clubs) {
  c.slug = c.slug || slug(c.title.replace(/\s+(A\.)?F\.C\.$/, ''));
  // How a customer knows it: "Liverpool FC", "AFC Bournemouth", "Hull City AFC".
  c.name = c.name || c.title.replace(/ A\.F\.C\.$/, ' AFC').replace(/ F\.C\.$/, ' FC');
  const w = 'wiki/' + c.slug + '.png', t = 'tsdb/' + c.slug + '.png';
  if (existsSync(dir + '/' + w)) c.wiki = w;
  if (existsSync(dir + '/' + t)) c.tsdb = t;
}
mkdirSync(dir + '/wiki', { recursive: true });
mkdirSync(dir + '/tsdb', { recursive: true });

// Wikipedia: the infobox picture of each club article, 40 a call.
const needWiki = clubs.filter(c => !c.wiki);
for (let i = 0; i < needWiki.length; i += 40) {
  const batch = needWiki.slice(i, i + 40);
  const j = JSON.parse(await getText('https://en.wikipedia.org/w/api.php?format=json&formatversion=2&action=query&prop=pageimages&piprop=thumbnail&pithumbsize=400&pilicense=any&redirects=1&titles=' + encodeURIComponent(batch.map(c => c.title).join('|'))));
  const back = {};
  for (const n of [...(j.query.normalized || []), ...(j.query.redirects || [])]) back[n.to] = back[n.from] || n.from;
  for (const p of j.query.pages) {
    const c = batch.find(x => x.title === p.title || x.title === back[p.title] || x.title === back[back[p.title]]);
    if (c && p.thumbnail) c.wikiImage = p.thumbnail.source;
  }
  for (const c of batch) {
    if (c.wikiImage && await getFile(c.wikiImage, dir + '/wiki/' + c.slug + '.png')) c.wiki = 'wiki/' + c.slug + '.png';
    else console.log('  no Wikipedia picture:', c.title);
    await sleep(1000);
  }
  save();
}

// TheSportsDB: search by name, a few spellings, about one call every 8 s.
const ALIASES = { 'Brighton & Hove Albion F.C.': ['Brighton and Hove Albion', 'Brighton'], 'Nottingham Forest F.C.': ["Nott'm Forest", 'Nottingham'], 'AFC Wimbledon': ['AFC Wimbledon'], 'Milton Keynes Dons F.C.': ['MK Dons'] };
for (const c of clubs.filter(x => !x.tsdb)) {
  const plain = c.title.replace(/\s+(A\.)?F\.C\.$/, '');
  const tries = [...new Set([...(c.search || ALIASES[c.title] || []), plain, plain.replace(/^AFC /, ''), c.name])];
  const home = new RegExp('^(' + (c.country || 'England|Scotland|Wales') + ')$');
  let found = null;
  for (const q of tries) {
    const j = JSON.parse(await getText('https://www.thesportsdb.com/api/v1/json/123/searchteams.php?t=' + encodeURIComponent(q)));
    await sleep(8000);
    const teams = ((j && j.teams) || []).filter(t => t.strSport === 'Soccer' && (t.strGender || 'Male') === 'Male' && t.strBadge);
    // Only a team whose own name shares a word with the club: the free search
    // answers "Paris SG" with Torcy. The exact name first.
    const words = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').split(/[^a-z0-9]+/).filter(w => w.length > 2 && !/^(the|club|football|afc|fc|cf|sc|united|city|town|rovers|athletic|county|real)$/.test(w));
    const ours = new Set(words([c.title, c.name, ...tries].join(' ')));
    const local = teams.filter(t => home.test(t.strCountry || '') && words(t.strTeam).some(w => ours.has(w)));
    found = local.find(t => String(t.strTeam).toLowerCase() === q.toLowerCase()) || local[0] || null;
    if (found) break;
  }
  if (found && await getFile(found.strBadge, dir + '/tsdb/' + c.slug + '.png')) { c.tsdb = 'tsdb/' + c.slug + '.png'; c.tsdbTeam = found.strTeam; }
  else console.log('  no TheSportsDB badge:', c.title);
  save();
}
console.log('clubs', clubs.length, '| Wikipedia', clubs.filter(c => c.wiki).length, '| TheSportsDB', clubs.filter(c => c.tsdb).length);
