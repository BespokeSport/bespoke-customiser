// Step 1 of the badge list: every club in the five leagues, this season and
// last, from Wikipedia's season articles -> <folder>/clubs.json
//
//   node tools/badge-check/fetch-clubs.mjs "<folder>" [2026–27 2025–26]
//
// Then fetch-images.mjs, build.mjs and test.mjs (see build.mjs).
import { writeFileSync, mkdirSync } from 'node:fs';
const dir = (process.argv[2] || '').replace(/\\/g, '/').replace(/\/$/, '');
if (!dir) { console.error('Usage: node tools/badge-check/fetch-clubs.mjs "<folder>" [season season]'); process.exit(1); }
const seasons = process.argv.slice(3).length ? process.argv.slice(3) : ['2026–27', '2025–26'];
const UA = { 'User-Agent': 'badge-reference-builder/1.0' };
const API = 'https://en.wikipedia.org/w/api.php?format=json&formatversion=2&';
const sleep = (ms) => new Promise(r => setTimeout(r, ms));
async function getJSON(u) {
  for (let i = 0; i < 6; i++) {
    const t = await (await fetch(u, { headers: UA })).text();
    try { return JSON.parse(t); } catch { console.log('  waiting (rate limit)'); await sleep(15000 * (i + 1)); }
  }
  throw new Error('gave up ' + u);
}
mkdirSync(dir, { recursive: true });
const clubs = new Map();
for (const season of seasons) {
  for (const league of ['Premier League', 'EFL Championship', 'EFL League One', 'EFL League Two', 'Scottish Premiership']) {
    const page = season + ' ' + league;
    const toc = ((await getJSON(API + 'action=parse&prop=tocdata&page=' + encodeURIComponent(page))).parse?.tocdata?.sections) || [];
    const s = toc.find(x => /stadia|stadiums|locations|teams/i.test(x.line));
    if (!s) { console.log('NO TEAMS SECTION in', page); continue; }
    const text = (await getJSON(API + 'action=parse&prop=wikitext&section=' + s.index + '&page=' + encodeURIComponent(page))).parse.wikitext;
    let n = 0;
    // Table rows: the first wikilink of each row is the club.
    for (const row of text.split(/\n\|-[^\n]*/).slice(1)) {
      const m = row.match(/\[\[([^\]|#]+)(?:\|[^\]]*)?\]\]/);
      if (!m) continue;
      const title = m[1].trim();
      if (!/F\.C\.|A\.F\.C\.|FC\b|Football Club|United|City|Town|Rovers|Athletic|Albion|Wanderers|County|Stanley|Celtic|Rangers|Hibernian|Heart of Midlothian|Aberdeen|Kilmarnock|Motherwell|Dundee|St Mirren|Livingston|Falkirk|Ross County/i.test(title)) continue;
      n++;
      if (!clubs.has(title)) clubs.set(title, { title, leagues: [] });
      clubs.get(title).leagues.push(page);
    }
    console.log(page, '->', n, 'clubs');
    await sleep(4000);
  }
}
const list = [...clubs.values()];
writeFileSync(dir + '/clubs.json', JSON.stringify(list, null, 1));
console.log('clubs', list.length, '->', dir + '/clubs.json');
