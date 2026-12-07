// The badge fingerprint, exactly as the website measures it: the functions
// between BADGE-PRINT START and END in assets/customiser.html, run here, fed
// pixels decoded by sharp (capped at 1024 px, as the website caps its canvas).
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const here = fileURLToPath(new URL('.', import.meta.url));
const require = createRequire(here + '../package.json');
export const sharp = require('sharp');

const html = readFileSync(here + '../../assets/customiser.html', 'utf8');
const m = html.match(/\/\* BADGE-PRINT START \*\/([\s\S]*?)\/\* BADGE-PRINT END \*\//);
if (!m) throw new Error('BADGE-PRINT block not found in customiser.html');
const ctx = vm.createContext({});
vm.runInContext(m[1], ctx);
export const LIMIT = ctx.BESPOKE_BADGE_LIMIT;
export const printPixels = (px, w, h) => ctx.bespokeBadgePrint(new Uint8ClampedArray(px.buffer, px.byteOffset, px.length), w, h);
export const distance = (a, b) => ctx.bespokeBadgeDistance(a, b);
export const best = (p, refs) => ctx.bespokeBadgeBest(p, refs);

/**
 * The fingerprints a club picture goes into the list as: the picture itself,
 * and, when it reads differently, the picture saved onto white (how most
 * customers' copies arrive: a badge with a white rim loses the rim).
 */
export async function printsFor(file) {
  const out = [];
  const own = await printImage(file);
  if (own) out.push(own);
  const onWhite = await printImage(await sharp(file, { density: 150 }).flatten({ background: '#ffffff' })
    .extend({ top: 24, bottom: 24, left: 24, right: 24, background: '#ffffff' }).png().toBuffer());
  if (onWhite && (!own || distance(own, onWhite) > 0.04)) out.push(onWhite);
  return out;
}

/** Decode any picture sharp reads (or a sharp pipeline) and fingerprint it. */
export async function printImage(input) {
  const s = typeof input === 'string' || Buffer.isBuffer(input) ? sharp(input, { density: 150 }) : input;
  const { data, info } = await s
    .resize({ width: 1024, height: 1024, fit: 'inside', withoutEnlargement: true })
    .ensureAlpha().raw().toBuffer({ resolveWithObject: true });
  return printPixels(data, info.width, info.height);
}
